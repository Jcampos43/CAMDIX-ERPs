<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\MermaMaterialProduccion;
use App\Models\OrdenProduccion;
use App\Models\ReservaMaterialProduccion;
use App\Models\User;
use App\Support\EstadoReservaMaterialProduccion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MermaMaterialProduccionService
{
    public function __construct(private readonly InventarioService $inventario) {}

    /**
     * Retira del stock un material reservado y registra su merma con costo histórico.
     * El callback de inventario participa en esta misma transacción; no se publican eventos externos.
     *
     * @param  array{cantidad:string,motivo:string,clave_idempotencia:string}  $datos
     * @return array{merma:MermaMaterialProduccion,repetida:bool}
     */
    public function registrar(Empresa $empresa, User $usuario, int $ordenId, int $reservaId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        if (! $cantidad->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad mermada debe ser mayor que cero.']);
        }

        $motivo = trim($datos['motivo']);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo de la merma.']);
        }
        if (mb_strlen($motivo) > 500) {
            throw ValidationException::withMessages(['motivo' => 'El motivo no puede superar 500 caracteres.']);
        }

        $clave = trim($datos['clave_idempotencia']);
        if ($clave === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacia.']);
        }
        if (mb_strlen($clave) > 90) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede superar 90 caracteres.']);
        }
        $hash = hash('sha256', json_encode([
            $ordenId, $reservaId, (string) $cantidad, $motivo,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $reservaId, $cantidad, $motivo, $clave, $hash): array {
            abort_unless(
                Schema::hasTable('mermas_materiales_produccion')
                    && Schema::hasColumn('reservas_materiales_produccion', 'cantidad_mermada'),
                503,
                'La migracion de mermas de fabricacion aun no esta aplicada.',
            );

            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite registrar mermas de fabricacion.');
            $this->validarMembresia($bloqueada, $usuario);

            $existente = MermaMaterialProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->lockForUpdate()->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se uso para otra merma.');

                return ['merma' => $existente->load('movimiento'), 'repetida' => true];
            }

            $claveEvento = 'merma:'.$clave;
            abort_if(DB::table('reservas_materiales_produccion_eventos')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $claveEvento)
                ->exists(), 409, 'La clave de idempotencia ya se uso para otro evento de reserva.');
            abort_if(ReservaMaterialProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->exists(), 409, 'La clave de idempotencia ya se uso para crear una reserva.');
            abort_if(DB::table('consumos_materiales_produccion')->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->exists(), 409, 'La clave de idempotencia ya se uso para registrar un consumo.');

            $orden = OrdenProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->whereKey($ordenId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($orden->estado, [OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO], true), 409, 'La orden no admite registrar mermas de materiales.');

            $reserva = ReservaMaterialProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $orden->getKey())->whereKey($reservaId)->lockForUpdate()->firstOrFail();
            $reservada = $this->cantidad((string) $reserva->cantidad_reservada);
            $consumida = $this->cantidad((string) $reserva->cantidad_consumida);
            $mermada = $this->cantidad((string) $reserva->cantidad_mermada);
            $liberada = $this->cantidad((string) $reserva->cantidad_liberada);
            $restante = $reservada->minus($consumida)->minus($mermada)->minus($liberada);
            abort_unless(in_array($reserva->estado, ['activa', 'parcial'], true) && $restante->isGreaterThan('0'), 409, 'La reserva ya no tiene una cantidad activa.');
            abort_if($cantidad->isGreaterThan($restante), 409, 'La merma supera la cantidad activa reservada.');

            $mermaPosterior = $mermada->plus($cantidad);
            DB::table('reservas_materiales_produccion')->where('empresa_id', $bloqueada->getKey())
                ->where('id', $reserva->getKey())->update([
                    'cantidad_mermada' => (string) $mermaPosterior,
                    'estado' => EstadoReservaMaterialProduccion::calcular(
                        (string) $reservada,
                        (string) $consumida,
                        (string) $mermaPosterior,
                        (string) $liberada,
                    ),
                    'updated_at' => now(),
                ]);

            $operacion = $this->inventario->registrarSalida($bloqueada, $usuario, [
                'almacen_id' => (int) $reserva->almacen_id,
                'producto_id' => (int) $reserva->producto_id,
                'cantidad' => (string) $cantidad,
                'tipo_movimiento' => 'merma_produccion',
                'referencia' => 'Merma de orden de produccion '.$orden->codigo,
                'observacion' => $motivo,
            ]);
            $movimiento = $operacion->movimientos->firstOrFail();

            $merma = new MermaMaterialProduccion;
            $merma->forceFill([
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
                'motivo' => $motivo,
                'clave_idempotencia' => $clave,
                'hash_solicitud' => $hash,
                'created_at' => now(),
            ])->save();

            DB::table('reservas_materiales_produccion_eventos')->insert([
                'empresa_id' => $bloqueada->getKey(),
                'reserva_material_id' => $reserva->getKey(),
                'usuario_id' => $usuario->getKey(),
                'tipo' => 'mermada',
                'cantidad' => (string) $cantidad,
                'clave_idempotencia' => $claveEvento,
                'hash_solicitud' => $hash,
                'motivo' => $motivo,
                'created_at' => now(),
            ]);

            if ($orden->estado === OrdenProduccion::ESTADO_PLANIFICADA) {
                $orden->forceFill(['estado' => OrdenProduccion::ESTADO_EN_PROCESO])->save();
            }

            return ['merma' => $merma->load('movimiento'), 'repetida' => false];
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
