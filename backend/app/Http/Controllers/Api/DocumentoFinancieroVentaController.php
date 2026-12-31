<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\CpeBetaSunatNoDisponibleException;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\DocumentoFinancieroVentaService;
use App\Services\FacturacionElectronica\CpeBetaSunatGuard;
use App\Services\FacturacionElectronica\CpePruebaLocalGuard;
use App\Services\FacturacionElectronica\EnviarXmlCpeBetaSunatService;
use App\Services\PreparacionElectronicaVentaService;
use App\Services\ValidacionXmlUblVentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentoFinancieroVentaController extends Controller
{
    public function __construct(private readonly DocumentoFinancieroVentaService $documentos) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('ventas.documentos_financieros.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pedido_venta_id' => ['sometimes', 'integer', 'min:1'],
            'tercero_id' => ['sometimes', 'integer', 'min:1'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'moneda' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->documentosFinancierosVenta()
            ->with(['cliente', 'pedido', 'serieDocumento', 'usuarioConfirma', 'detalles', 'cuentaPorCobrar.cuotas'])
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        foreach (['pedido_venta_id', 'tercero_id', 'moneda'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['desde'])) {
            $consulta->whereDate('fecha', '>=', $filtros['desde']);
        }
        if (isset($filtros['hasta'])) {
            $consulta->whereDate('fecha', '<=', $filtros['hasta']);
        }

        return response()->json(['documentos' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.documentos_financieros.confirmar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'condicion_pago' => ['required', Rule::in(['contado', 'credito'])],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*.pedido_venta_detalle_id' => ['required', 'integer', 'min:1', 'distinct'],
            'detalles.*.cantidad' => ['required', 'numeric', 'decimal:0,6', 'gt:0', 'max:9999999999999999.999999'],
            'cuotas' => ['required_if:condicion_pago,credito', 'prohibited_if:condicion_pago,contado', 'array', 'min:1', 'max:60'],
            'cuotas.*.fecha_vencimiento' => ['required', 'date_format:Y-m-d'],
            'cuotas.*.porcentaje' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'lte:100'],
        ]);

        $documento = $this->documentos->emitir(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $pedido,
            $datos,
        );

        return response()->json([
            'message' => 'Documento comercial no fiscal confirmado y cuenta por cobrar generada.',
            'documento' => $documento,
        ], $documento->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $documento): JsonResponse
    {
        $this->authorize('ventas.documentos_financieros.ver');

        return response()->json([
            'documento' => $this->empresaDelContexto($request)->documentosFinancierosVenta()
                ->with(['cliente', 'pedido', 'serieDocumento', 'usuarioConfirma', 'detalles', 'cuentaPorCobrar.cuotas'])
                ->whereKey($documento)
                ->firstOrFail(),
        ]);
    }

    public function preparacionElectronica(
        Request $request,
        string $documento,
        PreparacionElectronicaVentaService $preparacion,
        CpePruebaLocalGuard $guardiaCpe,
    ): JsonResponse {
        $this->authorize('ventas.documentos_financieros.ver');
        $empresa = $this->empresaDelContexto($request);
        $registro = $empresa->documentosFinancierosVenta()->whereKey($documento)->firstOrFail();
        $resultado = $preparacion->evaluar($empresa, $registro);
        $resultado['simulacion_prueba_habilitada'] = $guardiaCpe->habilitadaPara($empresa);
        $resultado['validacion_sunat_beta_habilitada'] = app(CpeBetaSunatGuard::class)->habilitadaPara($empresa);

        return response()->json([
            'preparacion' => $resultado,
        ]);
    }

    public function validarXmlUbl(
        Request $request,
        string $documento,
        ValidacionXmlUblVentaService $validacion,
    ): JsonResponse {
        $this->authorize('ventas.documentos_financieros.ver');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'archivo_xml' => ['required', 'file', 'extensions:xml', 'max:5120'],
        ]);
        $registro = $empresa->documentosFinancierosVenta()->whereKey($documento)->firstOrFail();

        return response()->json([
            'validacion_estructural' => $validacion->validar($empresa, $registro, $datos['archivo_xml']),
        ]);
    }

    public function validarSunatBeta(
        Request $request,
        string $documento,
        CpeBetaSunatGuard $guardia,
        EnviarXmlCpeBetaSunatService $validacion,
    ): JsonResponse {
        $this->authorize('ventas.documentos_financieros.confirmar');
        $empresa = $this->empresaDelContexto($request);
        $guardia->exigirHabilitadaPara($empresa);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'archivo_xml' => ['required', 'file', 'extensions:xml', 'max:5120'],
        ]);
        $empresa->documentosFinancierosVenta()->whereKey($documento)->firstOrFail();

        try {
            return response()->json([
                'validacion_beta' => $validacion->validar($empresa, $datos['archivo_xml']),
            ]);
        } catch (CpeBetaSunatNoDisponibleException) {
            return response()->json([
                'code' => 'sunat_beta_no_disponible',
                'message' => 'No se pudo completar la validación con SUNAT Beta. El XML no se considera validado.',
            ], 503);
        }
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
