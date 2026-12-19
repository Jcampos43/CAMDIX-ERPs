<?php

namespace App\Services;

use App\Models\ConsumoMaterialProduccion;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\OrdenProduccion;
use App\Models\ReservaMaterialProduccion;
use App\Models\User;
use App\Support\EstadoReservaMaterialProduccion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ConsumoMaterialProduccionService
{
    public function __construct(private readonly InventarioService $inventario) {}

    /**
     * Registra un consumo operativo mediante el kardex existente. No contabiliza WIP ni
     * producto terminado. Todas las escrituras comparten la transaccion exterior.
     *
     * @param  array{cantidad:string,clave_idempotencia:string}  $datos
     * @return array{consumo:ConsumoMaterialProduccion,repetida:bool}
     */
    public function consumir(Empresa $empresa, User $usuario, int $ordenId, int $reservaId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        if (! $cantidad->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad consumida debe ser mayor que cero.']);
        }

        $clave = trim($datos['clave_idempotencia']);
        if ($clave === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacia.']);
        }
        $hash = hash('sha256', json_encode([$ordenId, $reservaId, (string) $cantidad], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $reservaId, $cantidad, $clave, $hash): array {
            abort_unless(Schema::hasTable('consumos_materiales_produccion'), 503, 'La migracion de consumos de fabricacion aun no esta aplicada.');
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite consumos de fabricacion.');
            $this->validarMembresia($bloqueada, $usuario);

            $existente = ConsumoMaterialProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->lockForUpdate()->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se uso para otro consumo.');

                return ['consumo' => $existente->load('movimiento'), 'repetida' => true];
            }

            abort_if(DB::table('reservas_materiales_produccion_eventos')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', 'consumo:'.$clave)
                ->exists(), 409, 'La clave de idempotencia ya se uso en otro evento de reserva.');
            if (Schema::hasTable('mermas_materiales_produccion')) {
                abort_if(DB::table('mermas_materiales_produccion')->where('empresa_id', $bloqueada->getKey())
                    ->where('clave_idempotencia', $clave)->exists(), 409, 'La clave de idempotencia ya se uso para registrar una merma.');
            }

            $orden = OrdenProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->whereKey($ordenId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($orden->estado, [OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO], true), 409, 'La orden no admite consumo de materiales.');

            $reserva = ReservaMaterialProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $orden->getKey())->whereKey($reservaId)->lockForUpdate()->firstOrFail();
            $restante = $this->cantidad((string) $reserva->cantidad_reservada)
                ->minus($this->cantidad((string) $reserva->cantidad_consumida))
                ->minus($this->cantidad((string) ($reserva->cantidad_mermada ?? '0')))
                ->minus($this->cantidad((string) $reserva->cantidad_liberada));
            abort_unless(in_array($reserva->estado, ['activa', 'parcial'], true) && $restante->isGreaterThan('0'), 409, 'La reserva ya no tiene una cantidad activa.');
            abort_if($cantidad->isGreaterThan($restante), 409, 'El consumo supera la cantidad activa reservada.');

            // Retirar primero la cantidad comprometida permite que InventarioService valide
            // la disponibilidad libre sin exponer existencias a otra transaccion: la empresa
            // sigue bloqueada y cualquier error revierte ambos cambios.
            $consumida = $this->cantidad((string) $reserva->cantidad_consumida)->plus($cantidad);
            DB::table('reservas_materiales_produccion')->where('empresa_id', $bloqueada->getKey())
                ->where('id', $reserva->getKey())->update([
                    'cantidad_consumida' => (string) $consumida,
                    'estado' => EstadoReservaMaterialProduccion::calcular(
                        (string) $reserva->cantidad_reservada,
                        (string) $consumida,
                        (string) ($reserva->cantidad_mermada ?? '0'),
                        (string) $reserva->cantidad_liberada,
                    ),
                    'updated_at' => now(),
                ]);

            $operacion = $this->inventario->registrarSalida($bloqueada, $usuario, [
                'almacen_id' => (int) $reserva->almacen_id,
                'producto_id' => (int) $reserva->producto_id,
                'cantidad' => (string) $cantidad,
                'tipo_movimiento' => 'consumo_produccion',
                'referencia' => 'Orden de produccion '.$orden->codigo,
                'observacion' => 'Consumo real de material reservado para '.$orden->codigo,
            ]);
            $movimiento = $operacion->movimientos->firstOrFail();

            $consumo = new ConsumoMaterialProduccion;
            $consumo->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'orden_produccion_id' => $orden->getKey(),
                'componente_id' => $reserva->componente_id,
                'reserva_material_id' => $reserva->getKey(),
                'producto_id' => $reserva->producto_id,
                'almacen_id' => $reserva->almacen_id,
                'usuario_id' => $usuario->getKey(),
                'movimiento_id' => $movimiento->getKey(),
                'cantidad' => (string) $cantidad,
                'costo_unitario_snapshot' => (string) $movimiento->costo_unitario,
                'costo_total_snapshot' => (string) $movimiento->costo_total,
                'clave_idempotencia' => $clave,
                'hash_solicitud' => $hash,
                'created_at' => now(),
            ])->save();

            DB::table('reservas_materiales_produccion_eventos')->insert([
                'empresa_id' => $bloqueada->getKey(),
                'reserva_material_id' => $reserva->getKey(),
                'usuario_id' => $usuario->getKey(),
                'tipo' => 'consumida',
                'cantidad' => (string) $cantidad,
                'clave_idempotencia' => 'consumo:'.$clave,
                'hash_solicitud' => $hash,
                'motivo' => 'Movimiento de inventario '.$movimiento->getKey(),
                'created_at' => now(),
            ]);

            if ($orden->estado === OrdenProduccion::ESTADO_PLANIFICADA) {
                $orden->forceFill(['estado' => OrdenProduccion::ESTADO_EN_PROCESO])->save();
            }

            return ['consumo' => $consumo->load('movimiento'), 'repetida' => false];
        });
    }

    private function validarMembresia(Empresa $empresa, User $usuario): void
    {
        $membresia = EmpresaUsuario::query()->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())->lockForUpdate()->first();
        abort_unless($membresia?->activo, 403, 'Se requiere una membresia activa en la empresa.');
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::Unnecessary);
    }
}
