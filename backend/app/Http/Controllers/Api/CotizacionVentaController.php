<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TipoCambioSunatNoDisponibleException;
use App\Http\Controllers\Controller;
use App\Models\CotizacionVenta;
use App\Models\Empresa;
use App\Services\AutorizacionDescuentosVentaService;
use App\Services\CotizacionVentaService;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CotizacionVentaController extends Controller
{
    public function __construct(
        private readonly CotizacionVentaService $cotizaciones,
        private readonly AutorizacionDescuentosVentaService $autorizacionDescuentos,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', Rule::in($this->estados())],
            'tercero_id' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->cotizacionesVenta()
            ->with('cliente')
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($q) => $q->where('numero', 'like', '%'.$termino.'%')
                ->orWhereHas('cliente', fn ($cliente) => $cliente->where('razon_social', 'like', '%'.$termino.'%')));
        }

        foreach (['estado', 'tercero_id'] as $filtro) {
            if (isset($filtros[$filtro])) {
                $consulta->where($filtro, $filtros[$filtro]);
            }
        }

        return response()->json(['cotizaciones' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasCotizacion($empresa));
        $this->autorizacionDescuentos->verificar($request->user(), $datos);

        try {
            $cotizacion = $this->cotizaciones->crear($empresa, $request->user(), $datos);
        } catch (TipoCambioSunatNoDisponibleException) {
            return $this->respuestaTipoCambioNoDisponible();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Cotización creada en borrador.', 'cotizacion' => $cotizacion], 201);
    }

    public function previsualizar(Request $request): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasCotizacion($empresa));
        $this->autorizacionDescuentos->verificar($request->user(), $datos);

        try {
            return response()->json([
                'previsualizacion' => $this->cotizaciones->previsualizar($empresa, $request->user(), $datos),
            ]);
        } catch (TipoCambioSunatNoDisponibleException) {
            return $this->respuestaTipoCambioNoDisponible();
        }
    }

    public function show(Request $request, string $cotizacion): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.ver');

        return response()->json([
            'cotizacion' => $this->empresaDelContexto($request)->cotizacionesVenta()
                ->with(['cliente', 'listaPrecio', 'solicitante', 'aceptante', 'detalles.producto', 'pedidoVenta', 'cuotas'])
                ->whereKey($cotizacion)
                ->firstOrFail(),
        ]);
    }

    public function update(Request $request, string $cotizacion): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.editar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->cotizacionesVenta()->whereKey($cotizacion)->firstOrFail();
        $datos = $request->validate($this->reglasCotizacion($empresa, $actual));
        $this->autorizacionDescuentos->verificar(
            $request->user(),
            $datos,
            $actual->detalles,
            (string) $actual->descuento_documento_porcentaje,
        );

        try {
            $resultado = $this->cotizaciones->actualizar($empresa, $request->user(), (int) $cotizacion, $datos);
        } catch (TipoCambioSunatNoDisponibleException) {
            return $this->respuestaTipoCambioNoDisponible();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Cotización actualizada.', 'cotizacion' => $resultado]);
    }

    public function aceptar(Request $request, string $cotizacion): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.registrar_respuesta');
        $this->validarAccion($request);
        $resultado = $this->cotizaciones->aceptar($this->empresaDelContexto($request), $request->user(), (int) $cotizacion);

        return response()->json(['message' => 'Aceptación registrada.', 'cotizacion' => $resultado]);
    }

    public function rechazar(Request $request, string $cotizacion): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.registrar_respuesta');
        $this->validarAccion($request);
        $resultado = $this->cotizaciones->rechazar($this->empresaDelContexto($request), $request->user(), (int) $cotizacion);

        return response()->json(['message' => 'Rechazo registrado.', 'cotizacion' => $resultado]);
    }

    public function anular(Request $request, string $cotizacion): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.anular');
        $this->validarAccion($request);
        $resultado = $this->cotizaciones->anular($this->empresaDelContexto($request), $request->user(), (int) $cotizacion);

        return response()->json(['message' => 'Cotización anulada.', 'cotizacion' => $resultado]);
    }

    public function convertir(Request $request, string $cotizacion): JsonResponse
    {
        $this->authorize('ventas.cotizaciones.convertir');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total_descuento' => ['prohibited'],
            'base_imponible' => ['prohibited'],
            'total_impuesto' => ['prohibited'],
            'total' => ['prohibited'],
            'descuento_documento_porcentaje' => ['prohibited'],
            'condicion_pago' => ['prohibited'],
            'cuotas' => ['prohibited'],
            'moneda' => ['prohibited'],
            'tipo_cambio' => ['prohibited'],
            'detalles' => ['prohibited'],
            'numero_pedido' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        $pedido = $this->cotizaciones->convertir(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $cotizacion,
        );

        return response()->json(['message' => 'Cotización convertida en pedido.', 'pedido' => $pedido]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function validarAccion(Request $request): void
    {
        $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'moneda' => ['prohibited'],
            'tipo_cambio' => ['prohibited'],
            'detalles' => ['prohibited'],
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasCotizacion(Empresa $empresa, ?CotizacionVenta $actual = null): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'moneda' => ['sometimes', 'string', Rule::in(['PEN', 'USD'])],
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
            'usuario_solicita_id' => ['prohibited'],
            'usuario_acepta_id' => ['prohibited'],
            'aceptada_at' => ['prohibited'],
            'lista_precio_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('listas_precios', 'id')
                ->where('empresa_id', $empresa->getKey())->where('activo', true)->whereNull('deleted_at')],
            'tipo_cambio' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,14}(?:\.\d{1,6})?$/'],
            'numero' => $actual === null ? ['sometimes', 'string', 'max:40'] : ['prohibited'],
            'tercero_id' => [$actual === null ? 'required' : 'sometimes', 'integer', 'min:1', $this->clienteActivoEn($empresa)],
            'fecha' => [$actual === null ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'vigente_hasta' => [$actual === null ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => [$actual === null ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'detalles.*.producto_id' => ['required_with:detalles', 'integer', 'min:1', 'distinct', $this->productoComercialEn($empresa)],
            'detalles.*.cantidad' => ['required_with:detalles', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.cantidad_bonificada' => ['sometimes', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.porcentaje_descuento' => ['sometimes', 'string', 'regex:/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/'],
            'detalles.*.codigo_producto' => ['prohibited'],
            'detalles.*.nombre_producto' => ['prohibited'],
            'detalles.*.tipo_producto' => ['prohibited'],
            'detalles.*.tipo_afectacion_tributaria' => ['prohibited'],
            'detalles.*.precio_unitario' => ['prohibited'],
            'detalles.*.cantidad_atendida' => ['prohibited'],
            'detalles.*.cantidad_despachada' => ['prohibited'],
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

    private function clienteActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('terceros', 'id')->where(fn (Builder $query): Builder => $query
            ->where('empresa_id', $empresa->getKey())->where('es_cliente', true)->where('activo', true)->whereNull('deleted_at'));
    }

    private function respuestaTipoCambioNoDisponible(): JsonResponse
    {
        return response()->json([
            'message' => 'No se pudo consultar el tipo de cambio publicado por SUNAT para esa fecha. Reintenta cuando el portal vuelva a estar disponible.',
            'code' => 'tipo_cambio_sunat_no_disponible',
        ], 503);
    }

    private function productoComercialEn(Empresa $empresa): mixed
    {
        return Rule::exists('productos', 'id')->where(fn (Builder $query): Builder => $query
            ->where('empresa_id', $empresa->getKey())
            ->where('activo', true)
            ->whereNull('deleted_at')
            ->where(fn (Builder $tipo): Builder => $tipo
                ->where(fn (Builder $producto): Builder => $producto->where('tipo', 'producto')->where('controla_existencias', true))
                ->orWhere(fn (Builder $servicio): Builder => $servicio->where('tipo', 'servicio')->where('controla_existencias', false))));
    }

    /** @return list<string> */
    private function estados(): array
    {
        return [
            CotizacionVenta::ESTADO_BORRADOR,
            CotizacionVenta::ESTADO_ACEPTADA,
            CotizacionVenta::ESTADO_RECHAZADA,
            CotizacionVenta::ESTADO_CONVERTIDA,
            CotizacionVenta::ESTADO_ANULADA,
        ];
    }
}
