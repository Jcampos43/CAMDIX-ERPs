<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\PedidoVenta;
use App\Services\AutorizacionDescuentosVentaService;
use App\Services\VentaService;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VentaController extends Controller
{
    public function __construct(
        private readonly VentaService $ventas,
        private readonly AutorizacionDescuentosVentaService $autorizacionDescuentos,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('ventas.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', Rule::in($this->estados())],
            'tercero_id' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->pedidosVenta()
            ->with('cliente')
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('numero', 'like', '%'.$termino.'%')
                    ->orWhereHas('cliente', fn ($cliente) => $cliente->where('razon_social', 'like', '%'.$termino.'%'));
            });
        }

        foreach (['estado', 'tercero_id'] as $filtro) {
            if (isset($filtros[$filtro])) {
                $consulta->where($filtro, $filtros[$filtro]);
            }
        }

        return response()->json(['pedidos' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('ventas.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasPedido($empresa));
        $this->autorizacionDescuentos->verificar($request->user(), $datos);

        try {
            $pedido = $this->ventas->crear($empresa, $request->user(), $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Pedido creado en borrador.', 'pedido' => $pedido], 201);
    }

    public function show(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.ver');

        return response()->json([
            'pedido' => $this->empresaDelContexto($request)->pedidosVenta()
                ->with([
                    'cliente',
                    'solicitante',
                    'aprobador',
                    'detalles.producto',
                    'notaVenta',
                    'documentosFinancieros.cuentaPorCobrar',
                    'despachos.almacen',
                    'despachos.detalles.operacionInventario.movimientos',
                    'devoluciones.serie',
                    'devoluciones.usuario',
                    'devoluciones.reversion',
                    'devoluciones.detalles.detalleDespacho',
                    'devoluciones.detalles.operacionInventario.movimientos',
                    'entregasServicio.usuario',
                    'entregasServicio.detalles.detallePedido',
                    'cuotas',
                ])
                ->whereKey($pedido)
                ->firstOrFail(),
        ]);
    }

    public function update(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.editar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->pedidosVenta()->whereKey($pedido)->firstOrFail();
        $datos = $request->validate($this->reglasPedido($empresa, $actual));
        $this->autorizacionDescuentos->verificar(
            $request->user(),
            $datos,
            $actual->detalles,
            (string) $actual->descuento_documento_porcentaje,
        );

        try {
            $resultado = $this->ventas->actualizar($empresa, $request->user(), (int) $pedido, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Pedido actualizado.', 'pedido' => $resultado]);
    }

    public function aprobar(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.aprobar');
        $request->validate(['empresa_id' => ['prohibited']]);
        $resultado = $this->ventas->aprobar($this->empresaDelContexto($request), $request->user(), (int) $pedido);

        return response()->json(['message' => 'Pedido aprobado.', 'pedido' => $resultado]);
    }

    public function despachar(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.despachar');
        $empresa = $this->empresaDelContexto($request);
        $pedidoActual = $empresa->pedidosVenta()->whereKey($pedido)->firstOrFail();
        $datos = $request->validate($this->reglasDespacho($empresa, $pedidoActual));

        try {
            $despacho = $this->ventas->despachar($empresa, $request->user(), (int) $pedido, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número de despacho ya está registrado en esta empresa.']);
        }

        $nota = $empresa->notasVenta()
            ->with(['serieDocumento', 'pedido.cliente', 'pedido.detalles', 'pedido.cuotas'])
            ->where('pedido_venta_id', $pedido)
            ->first();

        return response()->json([
            'message' => 'Despacho registrado y vinculado al inventario.',
            'despacho' => $despacho,
            'nota_venta' => $nota,
        ], 201);
    }

    public function despachos(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.ver');
        $pedidoActual = $this->empresaDelContexto($request)->pedidosVenta()->whereKey($pedido)->firstOrFail();

        return response()->json([
            'despachos' => $pedidoActual->despachos()
                ->with(['almacen', 'usuario', 'detalles.detallePedido', 'detalles.operacionInventario.movimientos'])
                ->orderByDesc('fecha')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function servicios(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.ver');
        $pedidoActual = $this->empresaDelContexto($request)->pedidosVenta()->whereKey($pedido)->firstOrFail();

        return response()->json([
            'entregas_servicio' => $pedidoActual->entregasServicio()
                ->with(['usuario', 'detalles.detallePedido'])
                ->orderByDesc('fecha')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function registrarServicio(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.servicios.registrar');
        $empresa = $this->empresaDelContexto($request);
        $pedidoActual = $empresa->pedidosVenta()->whereKey($pedido)->firstOrFail();
        $datos = $request->validate($this->reglasEntregaServicio($empresa, $pedidoActual));

        try {
            $entrega = $this->ventas->registrarEntregaServicio($empresa, $request->user(), (int) $pedido, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número de entrega ya está registrado en esta empresa.']);
        }

        $nota = $empresa->notasVenta()
            ->with(['serieDocumento', 'pedido.cliente', 'pedido.detalles', 'pedido.cuotas'])
            ->where('pedido_venta_id', $pedido)
            ->first();

        return response()->json([
            'message' => 'Cumplimiento de servicio registrado.',
            'entrega_servicio' => $entrega,
            'nota_venta' => $nota,
        ], 201);
    }

    public function anular(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.anular');
        $request->validate(['empresa_id' => ['prohibited']]);
        $resultado = $this->ventas->anular($this->empresaDelContexto($request), $request->user(), (int) $pedido);

        return response()->json(['message' => 'Pedido anulado.', 'pedido' => $resultado]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasPedido(Empresa $empresa, ?PedidoVenta $actual = null): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'cotizacion_venta_id' => ['prohibited'],
            'moneda' => ['prohibited'],
            'estado' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total_descuento' => ['prohibited'],
            'base_imponible' => ['prohibited'],
            'total_impuesto' => ['prohibited'],
            'total' => ['prohibited'],
            'descuento_documento_porcentaje' => ['sometimes', 'string', 'regex:/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/'],
            'condicion_pago' => ['sometimes', 'string', Rule::in(['contado', 'credito'])],
            'cuotas' => ['sometimes', 'array', 'min:1', 'max:60'],
            'cuotas.*' => ['required', 'array:fecha_vencimiento,porcentaje'],
            'cuotas.*.fecha_vencimiento' => ['required', 'date_format:Y-m-d', 'distinct'],
            'cuotas.*.porcentaje' => ['required', 'string', 'regex:/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/'],
            'cuotas.*.importe' => ['prohibited'],
            'numero' => $actual === null ? ['sometimes', 'string', 'max:40'] : ['prohibited'],
            'tercero_id' => [$actual === null ? 'required' : 'sometimes', 'integer', 'min:1', $this->clienteActivoEn($empresa)],
            'fecha' => [$actual === null ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'lista_precio_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('listas_precios', 'id')
                ->where('empresa_id', $empresa->getKey())->where('activo', true)->whereNull('deleted_at')],
            'tipo_cambio' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,14}(?:\.\d{1,6})?$/'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => [$actual === null ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'detalles.*.producto_id' => ['required_with:detalles', 'integer', 'min:1', 'distinct', $this->productoComercialEn($empresa)],
            'detalles.*.cantidad' => ['required_with:detalles', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.cantidad_bonificada' => ['sometimes', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.porcentaje_descuento' => ['sometimes', 'string', 'regex:/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/'],
            'detalles.*.precio_unitario' => ['prohibited'],
            'detalles.*.tipo_producto' => ['prohibited'],
            'detalles.*.tipo_afectacion_tributaria' => ['prohibited'],
            'detalles.*.cantidad_despachada' => ['prohibited'],
            'detalles.*.cantidad_atendida' => ['prohibited'],
            'detalles.*.cantidad_cobrable_despachada' => ['prohibited'],
            'detalles.*.cantidad_bonificada_despachada' => ['prohibited'],
            'detalles.*.cantidad_cobrable_atendida' => ['prohibited'],
            'detalles.*.cantidad_bonificada_atendida' => ['prohibited'],
            'detalles.*.subtotal' => ['prohibited'],
            'detalles.*.descuento' => ['prohibited'],
            'detalles.*.descuento_documento' => ['prohibited'],
            'detalles.*.base_imponible' => ['prohibited'],
            'detalles.*.porcentaje_impuesto' => ['prohibited'],
            'detalles.*.impuesto' => ['prohibited'],
            'detalles.*.total' => ['prohibited'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasDespacho(Empresa $empresa, PedidoVenta $pedido): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'lista_precio_id' => ['prohibited'],
            'tipo_cambio' => ['prohibited'],
            'numero' => [
                'required', 'string', 'max:40',
                Rule::unique('despachos_venta', 'numero')->where('empresa_id', $empresa->getKey()),
            ],
            'almacen_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*.detalle_id' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('pedido_venta_detalles', 'id')->where(fn (Builder $consulta): Builder => $consulta
                    ->where('empresa_id', $empresa->getKey())
                    ->where('pedido_venta_id', $pedido->getKey())
                    ->where('tipo_producto', 'producto')),
            ],
            'detalles.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.lotes' => ['sometimes', 'array', 'max:100'],
            'detalles.*.lotes.*' => ['required', 'array:lote_id,cantidad'],
            'detalles.*.lotes.*.lote_id' => [
                'required', 'integer', 'min:1',
                Rule::exists('inventario_lotes', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'detalles.*.lotes.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.lotes.*.codigo_lote' => ['prohibited'],
            'detalles.*.lotes.*.fecha_vencimiento' => ['prohibited'],
            'detalles.*.motivo_seleccion_lote' => ['required_with:detalles.*.lotes', 'nullable', 'string', 'max:500'],
            'detalles.*.tipo_movimiento' => ['prohibited'],
            'detalles.*.producto_id' => ['prohibited'],
            'detalles.*.cantidad_despachada' => ['prohibited'],
            'detalles.*.cantidad_bonificada' => ['prohibited'],
            'detalles.*.cantidad_cobrable' => ['prohibited'],
            'detalles.*.cantidad_cobrable_despachada' => ['prohibited'],
            'detalles.*.cantidad_bonificada_despachada' => ['prohibited'],
            'detalles.*.cantidad_cobrable_atendida' => ['prohibited'],
            'detalles.*.cantidad_bonificada_atendida' => ['prohibited'],
            'detalles.*.costo_unitario' => ['prohibited'],
            'detalles.*.tipo_producto' => ['prohibited'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasEntregaServicio(Empresa $empresa, PedidoVenta $pedido): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'numero' => [
                'required', 'string', 'max:40',
                Rule::unique('entregas_servicio_venta', 'numero')->where('empresa_id', $empresa->getKey()),
            ],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*.detalle_id' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('pedido_venta_detalles', 'id')->where(fn (Builder $consulta): Builder => $consulta
                    ->where('empresa_id', $empresa->getKey())
                    ->where('pedido_venta_id', $pedido->getKey())
                    ->where('tipo_producto', 'servicio')),
            ],
            'detalles.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.producto_id' => ['prohibited'],
            'detalles.*.cantidad_atendida' => ['prohibited'],
            'detalles.*.cantidad_bonificada' => ['prohibited'],
            'detalles.*.cantidad_cobrable' => ['prohibited'],
            'detalles.*.cantidad_cobrable_atendida' => ['prohibited'],
            'detalles.*.cantidad_bonificada_atendida' => ['prohibited'],
            'detalles.*.precio_unitario' => ['prohibited'],
        ];
    }

    private function clienteActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('terceros', 'id')->where(fn (Builder $consulta): Builder => $consulta
            ->where('empresa_id', $empresa->getKey())
            ->where('es_cliente', true)
            ->where('activo', true)
            ->whereNull('deleted_at'));
    }

    private function productoComercialEn(Empresa $empresa): mixed
    {
        return Rule::exists('productos', 'id')->where(fn (Builder $consulta): Builder => $consulta
            ->where('empresa_id', $empresa->getKey())
            ->where('activo', true)
            ->whereNull('deleted_at')
            ->where(fn (Builder $tipo): Builder => $tipo
                ->where(fn (Builder $producto): Builder => $producto->where('tipo', 'producto')->where('controla_existencias', true))
                ->orWhere(fn (Builder $servicio): Builder => $servicio->where('tipo', 'servicio')->where('controla_existencias', false))));
    }

    private function almacenActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('almacenes', 'id')->where(fn (Builder $consulta): Builder => $consulta
            ->where('empresa_id', $empresa->getKey())
            ->where('activo', true)
            ->whereNull('deleted_at'));
    }

    /** @return list<string> */
    private function estados(): array
    {
        return [
            PedidoVenta::ESTADO_BORRADOR,
            PedidoVenta::ESTADO_APROBADO,
            PedidoVenta::ESTADO_DESPACHO_PARCIAL,
            PedidoVenta::ESTADO_DESPACHADO,
            PedidoVenta::ESTADO_ANULADO,
        ];
    }
}
