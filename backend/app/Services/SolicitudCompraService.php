<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\OrdenCompra;
use App\Models\SolicitudCompra;
use App\Models\SolicitudCompraDetalle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SolicitudCompraService
{
    public function __construct(private readonly CompraService $compras) {}

    /** @param array<string, mixed> $datos */
    public function crear(Empresa $empresa, User $usuario, array $datos): SolicitudCompra
    {
        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $datos): SolicitudCompra {
            $solicitud = new SolicitudCompra;
            $solicitud->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'usuario_solicita_id' => $usuario->getKey(),
                'estado' => SolicitudCompra::ESTADO_BORRADOR,
                'motivo' => trim($datos['motivo']),
            ]);
            $solicitud->save();

            $this->reemplazarDetalles($bloqueada, $solicitud, $datos['detalles']);

            return $this->cargar($bloqueada, (int) $solicitud->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(Empresa $empresa, User $usuario, int $solicitudId, array $datos): SolicitudCompra
    {
        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($solicitudId, $datos): SolicitudCompra {
            $solicitud = $this->solicitudBloqueada($bloqueada, $solicitudId);
            abort_unless($solicitud->estado === SolicitudCompra::ESTADO_BORRADOR, 409, 'Solo se puede editar una solicitud en borrador.');

            if (array_key_exists('motivo', $datos)) {
                $solicitud->forceFill(['motivo' => trim($datos['motivo'])])->save();
            }

            if (array_key_exists('detalles', $datos)) {
                $solicitud->detalles()->delete();
                $this->reemplazarDetalles($bloqueada, $solicitud, $datos['detalles']);
            }

            return $this->cargar($bloqueada, $solicitudId);
        });
    }

    public function enviar(Empresa $empresa, User $usuario, int $solicitudId): SolicitudCompra
    {
        return $this->cambiarEstado($empresa, $usuario, $solicitudId, function (SolicitudCompra $solicitud): void {
            abort_unless($solicitud->estado === SolicitudCompra::ESTADO_BORRADOR, 409, 'Solo se envían solicitudes en borrador.');
            abort_unless($solicitud->detalles()->exists(), 409, 'Agregue al menos un producto antes de enviar la solicitud.');
            $solicitud->forceFill(['estado' => SolicitudCompra::ESTADO_PENDIENTE, 'enviado_at' => now()])->save();
        });
    }

    public function aprobar(Empresa $empresa, User $usuario, int $solicitudId): SolicitudCompra
    {
        return $this->cambiarEstado($empresa, $usuario, $solicitudId, function (SolicitudCompra $solicitud) use ($usuario): void {
            abort_unless($solicitud->estado === SolicitudCompra::ESTADO_PENDIENTE, 409, 'Solo se aprueban solicitudes pendientes.');
            abort_unless($solicitud->detalles()->exists(), 409, 'La solicitud no contiene productos.');
            $solicitud->forceFill([
                'estado' => SolicitudCompra::ESTADO_APROBADA,
                'usuario_aprueba_id' => $usuario->getKey(),
                'aprobado_at' => now(),
            ])->save();
        });
    }

    public function rechazar(Empresa $empresa, User $usuario, int $solicitudId, string $motivo): SolicitudCompra
    {
        return $this->cambiarEstado($empresa, $usuario, $solicitudId, function (SolicitudCompra $solicitud) use ($usuario, $motivo): void {
            abort_unless($solicitud->estado === SolicitudCompra::ESTADO_PENDIENTE, 409, 'Solo se rechazan solicitudes pendientes.');
            $solicitud->forceFill([
                'estado' => SolicitudCompra::ESTADO_RECHAZADA,
                'usuario_rechaza_id' => $usuario->getKey(),
                'motivo_rechazo' => trim($motivo),
                'rechazado_at' => now(),
            ])->save();
        });
    }

    public function eliminarBorrador(Empresa $empresa, User $usuario, int $solicitudId): void
    {
        $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($solicitudId): void {
            $solicitud = $this->solicitudBloqueada($bloqueada, $solicitudId);
            abort_unless($solicitud->estado === SolicitudCompra::ESTADO_BORRADOR, 409, 'Solo se puede retirar una solicitud en borrador.');
            $solicitud->delete();
        });
    }

    /** @param array<string, mixed> $datos */
    public function convertir(Empresa $empresa, User $usuario, int $solicitudId, array $datos): OrdenCompra
    {
        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $solicitudId, $datos): OrdenCompra {
            $solicitud = $this->solicitudBloqueada($bloqueada, $solicitudId);

            if ($solicitud->estado === SolicitudCompra::ESTADO_CONVERTIDA) {
                return $solicitud->ordenCompra()->firstOrFail();
            }

            abort_unless($solicitud->estado === SolicitudCompra::ESTADO_APROBADA, 409, 'Solo se convierten solicitudes aprobadas.');
            $lineasSolicitud = $solicitud->detalles()->lockForUpdate()->orderBy('id')->get();
            abort_unless($lineasSolicitud->isNotEmpty(), 409, 'La solicitud no contiene productos.');

            $precios = collect($datos['detalles'])->keyBy('solicitud_detalle_id');
            abort_unless($precios->count() === $lineasSolicitud->count(), 422, 'Debe indicar un precio para cada línea solicitada.');

            $detallesOrden = $lineasSolicitud->map(function (SolicitudCompraDetalle $detalle) use ($precios): array {
                $precio = $precios->get($detalle->getKey());
                abort_unless($precio !== null, 422, 'Los precios deben corresponder a todas las líneas de la solicitud.');

                return [
                    'producto_id' => (int) $detalle->producto_id,
                    'cantidad' => (string) $detalle->cantidad_requerida,
                    'precio_unitario' => (string) $precio['precio_unitario'],
                ];
            })->all();

            $orden = $this->compras->crear($bloqueada, $usuario, [
                'tercero_id' => (int) $datos['tercero_id'],
                'numero' => $datos['numero'],
                'fecha' => $datos['fecha'],
                'observacion' => $datos['observacion'] ?? 'Generada desde solicitud de compra #'.$solicitud->getKey(),
                'detalles' => $detallesOrden,
            ]);

            $solicitud->forceFill([
                'estado' => SolicitudCompra::ESTADO_CONVERTIDA,
                'orden_compra_id' => $orden->getKey(),
                'convertido_at' => now(),
            ])->save();

            return $orden;
        });
    }

    private function cambiarEstado(Empresa $empresa, User $usuario, int $solicitudId, callable $cambio): SolicitudCompra
    {
        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($solicitudId, $cambio): SolicitudCompra {
            $solicitud = $this->solicitudBloqueada($bloqueada, $solicitudId);
            $cambio($solicitud);

            return $this->cargar($bloqueada, $solicitudId);
        });
    }

    /** @param list<array<string, mixed>> $detalles */
    private function reemplazarDetalles(Empresa $empresa, SolicitudCompra $solicitud, array $detalles): void
    {
        foreach ($detalles as $linea) {
            $producto = $empresa->productos()
                ->with('unidadMedida')
                ->whereKey($linea['producto_id'])
                ->where('tipo', 'producto')
                ->where('controla_existencias', true)
                ->where('activo', true)
                ->lockForUpdate()
                ->first();
            abort_unless($producto !== null, 404, 'Producto no disponible en la empresa activa.');

            $unidadId = (int) $linea['unidad_medida_id'];
            abort_unless(
                $producto->unidad_medida_id === $unidadId
                    && $producto->unidadMedida !== null
                    && $producto->unidadMedida->activo,
                422,
                'La unidad debe ser la unidad de medida activa configurada en el producto.',
            );

            $cantidad = BigDecimal::of((string) $linea['cantidad_requerida']);
            if (! $cantidad->isGreaterThan(BigDecimal::zero())) {
                throw ValidationException::withMessages(['detalles' => 'La cantidad requerida debe ser mayor que cero.']);
            }

            $detalle = new SolicitudCompraDetalle([
                'producto_id' => $producto->getKey(),
                'unidad_medida_id' => $unidadId,
                'cantidad_requerida' => (string) $cantidad,
                'observacion' => $linea['observacion'] ?? null,
            ]);
            $detalle->forceFill(['empresa_id' => $empresa->getKey()]);
            $solicitud->detalles()->save($detalle);
        }
    }

    private function solicitudBloqueada(Empresa $empresa, int $solicitudId): SolicitudCompra
    {
        return SolicitudCompra::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($solicitudId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function cargar(Empresa $empresa, int $solicitudId): SolicitudCompra
    {
        return SolicitudCompra::query()
            ->where('empresa_id', $empresa->getKey())
            ->with(['solicitante:id,name,email', 'aprobador:id,name,email', 'rechazador:id,name,email', 'ordenCompra', 'detalles.producto', 'detalles.unidadMedida'])
            ->whereKey($solicitudId)
            ->firstOrFail();
    }

    private function transaccion(Empresa $empresa, User $usuario, callable $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($bloqueada);
        });
    }
}
