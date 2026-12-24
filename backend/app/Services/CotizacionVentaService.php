<?php

namespace App\Services;

use App\Models\CotizacionVenta;
use App\Models\CotizacionVentaDetalle;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\ListaPrecio;
use App\Models\PedidoVenta;
use App\Models\PedidoVentaDetalle;
use App\Models\Tercero;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CotizacionVentaService
{
    private const MAX_SUBTOTAL = '999999999999999999999999999999.9999999999';

    public function __construct(
        private readonly PoliticaPreciosVentaService $politicaPrecios,
        private readonly CalculoTotalesVentaService $calculoTotales,
        private readonly ProgramacionPagosVentaService $programacionPagos,
        private readonly NumeracionDocumentoVentaService $numeracionDocumentos,
    ) {}

    /** @param array<string, mixed> $datos */
    public function crear(Empresa $empresa, User $usuario, array $datos): CotizacionVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $datos): CotizacionVenta {
            $this->clienteActivo($bloqueada, (int) $datos['tercero_id']);
            if ($datos['vigente_hasta'] < $datos['fecha']) {
                throw ValidationException::withMessages(['vigente_hasta' => 'La vigencia no puede terminar antes de la fecha de la cotización.']);
            }

            $lista = $this->politicaPrecios->resolverLista($bloqueada, $datos['lista_precio_id'] ?? null, $datos['fecha']);
            $moneda = $lista?->moneda ?? $bloqueada->codigo_moneda;
            $tipoCambio = $this->politicaPrecios->resolverTipoCambio($bloqueada, $moneda, $datos['tipo_cambio'] ?? null);
            $numeracion = $this->numeracionDocumentos->reservar($bloqueada, 'cotizacion_venta');

            $cotizacion = $bloqueada->cotizacionesVenta()->create([
                'tercero_id' => $datos['tercero_id'],
                'lista_precio_id' => $lista?->getKey(),
                'serie_documento_id' => $numeracion['serie_documento_id'],
                'correlativo' => $numeracion['correlativo'],
                'usuario_solicita_id' => $usuario->getKey(),
                'numero' => $numeracion['numero'],
                'fecha' => $datos['fecha'],
                'condicion_pago' => $datos['condicion_pago'] ?? 'contado',
                'vigente_hasta' => $datos['vigente_hasta'],
                'moneda' => $moneda,
                'tipo_cambio' => $tipoCambio,
                'estado' => CotizacionVenta::ESTADO_BORRADOR,
                'subtotal' => '0.0000000000',
                'descuento_documento_porcentaje' => $datos['descuento_documento_porcentaje'] ?? '0',
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $totales = $this->guardarDetalles(
                $bloqueada,
                $cotizacion,
                $datos['detalles'],
                $lista,
                $datos['descuento_documento_porcentaje'] ?? '0',
            );
            $cotizacion->forceFill($totales)->save();
            $this->programacionPagos->sincronizar(
                $bloqueada,
                $cotizacion,
                $cotizacion->condicion_pago,
                $cotizacion->fecha->format('Y-m-d'),
                (string) $cotizacion->total,
                $datos['cuotas'] ?? null,
                true,
            );

            return $this->cargar($bloqueada, (int) $cotizacion->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(Empresa $empresa, User $usuario, int $cotizacionId, array $datos): CotizacionVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($cotizacionId, $datos): CotizacionVenta {
            $cotizacion = $bloqueada->cotizacionesVenta()->whereKey($cotizacionId)->lockForUpdate()->firstOrFail();
            abort_unless($cotizacion->estado === CotizacionVenta::ESTADO_BORRADOR, 409, 'Solo se puede editar una cotización en borrador.');

            $terceroId = (int) ($datos['tercero_id'] ?? $cotizacion->tercero_id);
            $this->clienteActivo($bloqueada, $terceroId);
            $fecha = $datos['fecha'] ?? $cotizacion->fecha->format('Y-m-d');
            $vigenteHasta = $datos['vigente_hasta'] ?? $cotizacion->vigente_hasta->format('Y-m-d');
            $listaId = array_key_exists('lista_precio_id', $datos) ? $datos['lista_precio_id'] : $cotizacion->lista_precio_id;
            $listaCambiada = (string) ($listaId ?? '') !== (string) ($cotizacion->lista_precio_id ?? '');

            if ($vigenteHasta < $fecha) {
                throw ValidationException::withMessages(['vigente_hasta' => 'La vigencia no puede terminar antes de la fecha de la cotización.']);
            }

            if ($listaCambiada && ! array_key_exists('detalles', $datos)) {
                throw ValidationException::withMessages(['detalles' => 'Debe enviar los detalles al cambiar la lista de precios.']);
            }

            if (array_key_exists('descuento_documento_porcentaje', $datos) && ! array_key_exists('detalles', $datos)) {
                throw ValidationException::withMessages(['detalles' => 'Debe enviar las líneas al modificar el descuento del documento.']);
            }

            $lista = $this->politicaPrecios->resolverLista($bloqueada, $listaId, $fecha);
            $moneda = $lista?->moneda ?? $bloqueada->codigo_moneda;
            $tipoCambio = $this->politicaPrecios->resolverTipoCambio(
                $bloqueada,
                $moneda,
                $datos['tipo_cambio'] ?? null,
                $listaCambiada ? null : $cotizacion->tipo_cambio,
            );
            $condicionPago = $datos['condicion_pago'] ?? $cotizacion->condicion_pago;

            $cotizacion->forceFill([
                'tercero_id' => $terceroId,
                'lista_precio_id' => $lista?->getKey(),
                'fecha' => $fecha,
                'condicion_pago' => $condicionPago,
                'vigente_hasta' => $vigenteHasta,
                'moneda' => $moneda,
                'tipo_cambio' => $tipoCambio,
                'descuento_documento_porcentaje' => $datos['descuento_documento_porcentaje'] ?? $cotizacion->descuento_documento_porcentaje,
                'observacion' => array_key_exists('observacion', $datos) ? $datos['observacion'] : $cotizacion->observacion,
            ])->save();

            if (array_key_exists('detalles', $datos)) {
                $cotizacion->detalles()->delete();
                $totales = $this->guardarDetalles(
                    $bloqueada,
                    $cotizacion,
                    $datos['detalles'],
                    $lista,
                    (string) ($datos['descuento_documento_porcentaje'] ?? $cotizacion->descuento_documento_porcentaje),
                );
                $cotizacion->forceFill($totales)->save();
            }

            $this->programacionPagos->sincronizar(
                $bloqueada,
                $cotizacion,
                $condicionPago,
                $fecha,
                (string) $cotizacion->total,
                $datos['cuotas'] ?? null,
            );

            return $this->cargar($bloqueada, $cotizacionId);
        });
    }

    public function aceptar(Empresa $empresa, User $usuario, int $cotizacionId): CotizacionVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $cotizacionId): CotizacionVenta {
            $cotizacion = $bloqueada->cotizacionesVenta()->whereKey($cotizacionId)->lockForUpdate()->firstOrFail();

            if (in_array($cotizacion->estado, [CotizacionVenta::ESTADO_ACEPTADA, CotizacionVenta::ESTADO_CONVERTIDA], true)) {
                return $this->cargar($bloqueada, $cotizacionId);
            }

            abort_unless($cotizacion->estado === CotizacionVenta::ESTADO_BORRADOR, 409, 'Solo se acepta una cotización en borrador.');
            $this->validarVigencia($bloqueada, $cotizacion);
            abort_unless($cotizacion->detalles()->exists(), 409, 'La cotización debe tener detalles para aceptarse.');

            $cotizacion->forceFill([
                'estado' => CotizacionVenta::ESTADO_ACEPTADA,
                'usuario_acepta_id' => $usuario->getKey(),
                'aceptada_at' => now(),
            ])->save();

            return $this->cargar($bloqueada, $cotizacionId);
        });
    }

    public function rechazar(Empresa $empresa, User $usuario, int $cotizacionId): CotizacionVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($cotizacionId): CotizacionVenta {
            $cotizacion = $bloqueada->cotizacionesVenta()->whereKey($cotizacionId)->lockForUpdate()->firstOrFail();

            if ($cotizacion->estado === CotizacionVenta::ESTADO_RECHAZADA) {
                return $this->cargar($bloqueada, $cotizacionId);
            }

            abort_unless($cotizacion->estado === CotizacionVenta::ESTADO_BORRADOR, 409, 'Solo se rechaza una cotización en borrador.');
            $cotizacion->forceFill([
                'estado' => CotizacionVenta::ESTADO_RECHAZADA,
                'rechazada_at' => now(),
            ])->save();

            return $this->cargar($bloqueada, $cotizacionId);
        });
    }

    public function anular(Empresa $empresa, User $usuario, int $cotizacionId): CotizacionVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($cotizacionId): CotizacionVenta {
            $cotizacion = $bloqueada->cotizacionesVenta()->whereKey($cotizacionId)->lockForUpdate()->firstOrFail();

            if ($cotizacion->estado === CotizacionVenta::ESTADO_ANULADA) {
                return $this->cargar($bloqueada, $cotizacionId);
            }

            abort_unless($cotizacion->estado !== CotizacionVenta::ESTADO_CONVERTIDA, 409, 'No se puede anular una cotización convertida en pedido.');
            $cotizacion->forceFill([
                'estado' => CotizacionVenta::ESTADO_ANULADA,
                'anulada_at' => now(),
            ])->save();

            return $this->cargar($bloqueada, $cotizacionId);
        });
    }

    public function convertir(Empresa $empresa, User $usuario, int $cotizacionId): PedidoVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $cotizacionId): PedidoVenta {
            $cotizacion = $bloqueada->cotizacionesVenta()
                ->with('detalles')
                ->whereKey($cotizacionId)
                ->lockForUpdate()
                ->firstOrFail();

            $pedidoExistente = $bloqueada->pedidosVenta()->where('cotizacion_venta_id', $cotizacion->getKey())->first();

            if ($pedidoExistente !== null) {
                return $this->cargarPedido($bloqueada, (int) $pedidoExistente->getKey());
            }

            abort_unless($cotizacion->estado === CotizacionVenta::ESTADO_ACEPTADA, 409, 'Solo se puede convertir una cotización aceptada.');
            $this->validarVigencia($bloqueada, $cotizacion);
            abort_unless($cotizacion->detalles->isNotEmpty(), 409, 'La cotización no contiene detalles.');

            $this->clienteActivo($bloqueada, (int) $cotizacion->tercero_id);

            foreach ($cotizacion->detalles as $detalle) {
                $producto = $bloqueada->productos()
                    ->whereKey($detalle->producto_id)
                    ->where('tipo', $detalle->tipo_producto)
                    ->where('activo', true)
                    ->lockForUpdate()
                    ->first();
                abort_unless($producto !== null, 409, 'Un producto de la cotización ya no está disponible para generar un pedido.');
                abort_unless(
                    ($detalle->tipo_producto === 'producto' && $producto->controla_existencias)
                        || ($detalle->tipo_producto === 'servicio' && ! $producto->controla_existencias),
                    409,
                    'El tipo o control de existencias del artículo de la cotización cambió.',
                );
            }

            $numeracion = $this->numeracionDocumentos->reservar($bloqueada, 'pedido_venta');
            $pedido = $bloqueada->pedidosVenta()->create([
                'tercero_id' => $cotizacion->tercero_id,
                'cotizacion_venta_id' => $cotizacion->getKey(),
                'lista_precio_id' => $cotizacion->lista_precio_id,
                'serie_documento_id' => $numeracion['serie_documento_id'],
                'correlativo' => $numeracion['correlativo'],
                'usuario_solicita_id' => $usuario->getKey(),
                'numero' => $numeracion['numero'],
                'fecha' => $cotizacion->fecha,
                'condicion_pago' => $cotizacion->condicion_pago,
                'moneda' => $cotizacion->moneda,
                'tipo_cambio' => $cotizacion->tipo_cambio,
                'estado' => PedidoVenta::ESTADO_BORRADOR,
                'subtotal' => $cotizacion->subtotal,
                'descuento_documento_porcentaje' => $cotizacion->descuento_documento_porcentaje,
                'total_descuento' => $cotizacion->total_descuento,
                'base_imponible' => $cotizacion->base_imponible,
                'total_impuesto' => $cotizacion->total_impuesto,
                'total' => $cotizacion->total,
                'observacion' => $cotizacion->observacion,
            ]);

            foreach ($cotizacion->detalles as $detalleCotizado) {
                $detallePedido = new PedidoVentaDetalle([
                    'producto_id' => $detalleCotizado->producto_id,
                    'tipo_producto' => $detalleCotizado->tipo_producto,
                    'tipo_afectacion_tributaria' => $detalleCotizado->tipo_afectacion_tributaria,
                    'codigo_producto' => $detalleCotizado->codigo_producto,
                    'nombre_producto' => $detalleCotizado->nombre_producto,
                    'simbolo_unidad' => $detalleCotizado->simbolo_unidad,
                    'codigo_unidad_sunat' => $detalleCotizado->codigo_unidad_sunat,
                    'cantidad' => $detalleCotizado->cantidad,
                    'cantidad_bonificada' => $detalleCotizado->cantidad_bonificada,
                    'cantidad_despachada' => '0.000000',
                    'cantidad_cobrable_despachada' => '0.000000',
                    'cantidad_bonificada_despachada' => '0.000000',
                    'cantidad_atendida' => '0.000000',
                    'cantidad_cobrable_atendida' => '0.000000',
                    'cantidad_bonificada_atendida' => '0.000000',
                    'precio_unitario' => $detalleCotizado->precio_unitario,
                    'subtotal' => $detalleCotizado->subtotal,
                    'porcentaje_descuento' => $detalleCotizado->porcentaje_descuento,
                    'descuento' => $detalleCotizado->descuento,
                    'descuento_documento' => $detalleCotizado->descuento_documento,
                    'base_imponible' => $detalleCotizado->base_imponible,
                    'nombre_afectacion_tributaria' => $detalleCotizado->nombre_afectacion_tributaria,
                    'porcentaje_impuesto' => $detalleCotizado->porcentaje_impuesto,
                    'impuesto' => $detalleCotizado->impuesto,
                    'total' => $detalleCotizado->total,
                ]);
                $detallePedido->forceFill(['empresa_id' => $bloqueada->getKey()]);
                $pedido->detalles()->save($detallePedido);
            }

            $this->programacionPagos->copiar($cotizacion, $pedido);

            $cotizacion->forceFill(['estado' => CotizacionVenta::ESTADO_CONVERTIDA])->save();

            return $this->cargarPedido($bloqueada, (int) $pedido->getKey());
        });
    }

    /**
     * @param  list<array{producto_id: int|string, cantidad: string, porcentaje_descuento?: string}>  $lineas
     * @return array{subtotal: string, descuento_documento_porcentaje: string, total_descuento: string, base_imponible: string, total_impuesto: string, total: string}
     */
    private function guardarDetalles(Empresa $empresa, CotizacionVenta $cotizacion, array $lineas, ?ListaPrecio $lista, string $descuentoDocumentoPorcentaje): array
    {
        $subtotal = BigDecimal::zero();
        $lineasCalculables = [];

        foreach ($lineas as $indice => $linea) {
            $producto = $empresa->productos()
                ->with('unidadMedida')
                ->whereKey($linea['producto_id'])
                ->where(function ($consulta): void {
                    $consulta->where(fn ($q) => $q->where('tipo', 'producto')->where('controla_existencias', true))
                        ->orWhere(fn ($q) => $q->where('tipo', 'servicio')->where('controla_existencias', false));
                })
                ->where('activo', true)
                ->lockForUpdate()
                ->first();

            abort_unless($producto !== null, 404, 'Producto inventariable no disponible en la empresa activa.');

            if ($producto->unidadMedida === null || ! $producto->unidadMedida->activo) {
                throw ValidationException::withMessages(['detalles' => 'Cada producto debe tener una unidad de medida activa.']);
            }

            $cantidad = BigDecimal::of((string) $linea['cantidad'])->toScale(6, RoundingMode::HalfUp);
            $cantidadBonificada = BigDecimal::of((string) ($linea['cantidad_bonificada'] ?? '0'))->toScale(6, RoundingMode::HalfUp);

            if (! $cantidad->isGreaterThan('0')) {
                throw ValidationException::withMessages(['detalles' => 'Las cantidades cotizadas deben ser mayores que cero.']);
            }
            if ($cantidadBonificada->isNegative() || $cantidadBonificada->isGreaterThan($cantidad)) {
                throw ValidationException::withMessages(["detalles.{$indice}.cantidad_bonificada" => 'La cantidad bonificada debe estar entre cero y la cantidad total de la línea.']);
            }

            $precio = $this->politicaPrecios->precioUnitario($empresa, $producto, $lista, "detalles.{$indice}.producto_id");
            $cantidadCobrable = $cantidad->minus($cantidadBonificada)->toScale(6, RoundingMode::HalfUp);
            $importe = $cantidadCobrable->multipliedBy($precio)->toScale(2, RoundingMode::HalfUp);
            $subtotal = $subtotal->plus($importe);

            if ($subtotal->isGreaterThan(self::MAX_SUBTOTAL)) {
                throw ValidationException::withMessages(['detalles' => 'El subtotal excede la capacidad numérica permitida para una cotización.']);
            }

            $lineasCalculables[] = [
                'producto_id' => $producto->getKey(),
                'tipo_producto' => $producto->tipo,
                'tipo_afectacion_tributaria' => $producto->tipo_afectacion_tributaria,
                'codigo_producto' => $producto->codigo,
                'nombre_producto' => $producto->nombre,
                'simbolo_unidad' => $producto->unidadMedida->simbolo,
                'codigo_unidad_sunat' => $producto->unidadMedida->codigo_sunat,
                'cantidad' => (string) $cantidad,
                'cantidad_bonificada' => (string) $cantidadBonificada,
                'precio_unitario' => (string) $precio,
                'subtotal' => (string) $importe,
                'porcentaje_descuento' => $linea['porcentaje_descuento'] ?? '0',
            ];
        }

        $totales = $this->calculoTotales->calcular($empresa, $lineasCalculables, $descuentoDocumentoPorcentaje);
        foreach ($totales['detalles'] as $lineaCalculada) {
            $detalle = new CotizacionVentaDetalle($lineaCalculada);
            $detalle->forceFill(['empresa_id' => $empresa->getKey()]);
            $cotizacion->detalles()->save($detalle);
        }

        unset($totales['detalles']);

        return $totales;
    }

    private function validarVigencia(Empresa $empresa, CotizacionVenta $cotizacion): void
    {
        $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone');
        $hoy = CarbonImmutable::today($zonaHoraria)->toDateString();

        abort_if($cotizacion->vigente_hasta->format('Y-m-d') < $hoy, 409, 'La cotización está vencida.');
    }

    private function clienteActivo(Empresa $empresa, int $terceroId): Tercero
    {
        $cliente = $empresa->terceros()
            ->whereKey($terceroId)
            ->where('es_cliente', true)
            ->where('activo', true)
            ->lockForUpdate()
            ->first();

        abort_unless($cliente !== null, 404, 'Cliente no disponible en la empresa activa.');

        return $cliente;
    }

    private function cargar(Empresa $empresa, int $cotizacionId): CotizacionVenta
    {
        return $empresa->cotizacionesVenta()
            ->with(['cliente', 'listaPrecio', 'solicitante', 'aceptante', 'detalles.producto', 'pedidoVenta', 'cuotas'])
            ->whereKey($cotizacionId)
            ->firstOrFail();
    }

    private function cargarPedido(Empresa $empresa, int $pedidoId): PedidoVenta
    {
        return $empresa->pedidosVenta()
            ->with(['cliente', 'listaPrecio', 'cotizacion', 'solicitante', 'aprobador', 'detalles.producto', 'cuotas'])
            ->whereKey($pedidoId)
            ->firstOrFail();
    }

    /**
     * @template T
     *
     * @param  Closure(Empresa): T  $operacion
     * @return T
     */
    private function transaccionDeEmpresa(Empresa $empresa, User $usuario, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios comerciales.');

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
