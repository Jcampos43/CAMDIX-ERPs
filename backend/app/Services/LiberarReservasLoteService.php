<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Libera de forma auditable asignaciones cuando su lote deja de ser utilizable. */
class LiberarReservasLoteService
{
    public function liberarPorCambioEstado(
        Empresa $empresa,
        User $usuario,
        int $loteId,
        int $eventoLoteId,
        string $estadoBloqueado,
        string $motivo,
    ): void {
        // Antes de la migración no hay asignaciones físicas que puedan quedar retenidas.
        $hayAsignaciones = Schema::hasTable('inventario_reserva_asignaciones');
        $hayDetalleEventos = Schema::hasTable('inventario_reserva_evento_asignaciones');
        if (! $hayAsignaciones && ! $hayDetalleEventos) {
            return;
        }
        abort_unless($hayAsignaciones && $hayDetalleEventos, 503, 'El esquema de reservas trazables está incompleto; se bloqueó el cambio de estado del lote.');

        $asignaciones = DB::table('inventario_reserva_asignaciones')
            ->where('empresa_id', $empresa->getKey())
            ->where('lote_id', $loteId)
            ->orderBy('reserva_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->groupBy('reserva_id');

        foreach ($asignaciones as $reservaId => $filas) {
            $reserva = DB::table('inventario_reservas')
                ->where('empresa_id', $empresa->getKey())
                ->where('id', $reservaId)
                ->lockForUpdate()
                ->first();

            if ($reserva === null || ! in_array($reserva->estado, ['activa', 'parcial'], true)) {
                continue;
            }

            $pendientes = [];
            $cantidadLiberada = BigDecimal::zero();
            foreach ($filas as $fila) {
                $restante = BigDecimal::of((string) $fila->cantidad_reservada)
                    ->minus(BigDecimal::of((string) $fila->cantidad_consumida))
                    ->minus(BigDecimal::of((string) $fila->cantidad_liberada));
                if (! $restante->isGreaterThan('0')) {
                    continue;
                }

                $cantidadLiberada = $cantidadLiberada->plus($restante);
                $pendientes[] = ['fila' => $fila, 'cantidad' => (string) $restante];
            }

            if (! $cantidadLiberada->isGreaterThan('0')) {
                continue;
            }
            $saldoReserva = BigDecimal::of((string) $reserva->cantidad_reservada)
                ->minus(BigDecimal::of((string) $reserva->cantidad_consumida))
                ->minus(BigDecimal::of((string) $reserva->cantidad_liberada));
            abort_if($cantidadLiberada->isGreaterThan($saldoReserva), 409, 'Las asignaciones físicas superan el saldo liberable de la reserva.');

            $tipoEvento = $estadoBloqueado === 'baja' ? 'liberada_baja' : 'liberada_cuarentena';
            $clave = 'lote-estado:'.$eventoLoteId.':'.$reservaId;
            $hash = hash('sha256', json_encode([
                'lote_id' => $loteId,
                'evento_lote_id' => $eventoLoteId,
                'reserva_id' => (int) $reservaId,
                'estado' => $estadoBloqueado,
                'motivo' => trim($motivo),
                'asignaciones' => array_map(fn (array $pendiente): array => [
                    (int) $pendiente['fila']->id,
                    $pendiente['cantidad'],
                ], $pendientes),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $eventoExistente = DB::table('inventario_reserva_eventos')
                ->where('empresa_id', $empresa->getKey())
                ->where('clave_idempotencia', $clave)
                ->lockForUpdate()
                ->first();
            if ($eventoExistente !== null) {
                abort_unless(hash_equals((string) $eventoExistente->hash_solicitud, $hash), 409, 'La liberación de una reserva ya fue registrada con otro detalle.');

                continue;
            }

            $eventoId = DB::table('inventario_reserva_eventos')->insertGetId([
                'empresa_id' => $empresa->getKey(),
                'reserva_id' => $reservaId,
                'operacion_inventario_id' => null,
                'usuario_id' => $usuario->getKey(),
                'tipo' => $tipoEvento,
                'cantidad' => (string) $cantidadLiberada->toScale(6, RoundingMode::Unnecessary),
                'clave_idempotencia' => $clave,
                'hash_solicitud' => $hash,
                'motivo' => trim($motivo),
                'created_at' => now(),
            ]);

            foreach ($pendientes as $pendiente) {
                $fila = $pendiente['fila'];
                DB::table('inventario_reserva_asignaciones')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('id', $fila->id)
                    ->update([
                        'cantidad_liberada' => (string) BigDecimal::of((string) $fila->cantidad_liberada)
                            ->plus(BigDecimal::of($pendiente['cantidad']))->toScale(6, RoundingMode::Unnecessary),
                        'updated_at' => now(),
                    ]);

                DB::table('inventario_reserva_evento_asignaciones')->insert([
                    'empresa_id' => $empresa->getKey(),
                    'evento_id' => $eventoId,
                    'asignacion_id' => $fila->id,
                    'producto_id' => $fila->producto_id,
                    'lote_id' => $fila->lote_id,
                    'serie_id' => $fila->serie_id,
                    'cantidad' => $pendiente['cantidad'],
                    'created_at' => now(),
                ]);
            }

            $cantidadLiberadaTotal = BigDecimal::of((string) $reserva->cantidad_liberada)->plus($cantidadLiberada);
            $cantidadRestante = BigDecimal::of((string) $reserva->cantidad_reservada)
                ->minus(BigDecimal::of((string) $reserva->cantidad_consumida))
                ->minus($cantidadLiberadaTotal);
            DB::table('inventario_reservas')
                ->where('empresa_id', $empresa->getKey())
                ->where('id', $reservaId)
                ->update([
                    'cantidad_liberada' => (string) $cantidadLiberadaTotal->toScale(6, RoundingMode::Unnecessary),
                    'estado' => $cantidadRestante->isGreaterThan('0') ? 'parcial' : 'liberada',
                    'updated_at' => now(),
                ]);
        }
    }
}
