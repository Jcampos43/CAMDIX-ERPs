<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FuenteTipoCambioNoDisponibleException;
use App\Exceptions\TipoCambioSunatNoDisponibleException;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\FuenteTipoCambioBcrpDataService;
use App\Services\TipoCambioService;
use App\Services\TipoCambioSunatService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class TipoCambioController extends Controller
{
    public function __construct(
        private readonly TipoCambioSunatService $tiposCambio,
        private readonly TipoCambioService $tipoCambioService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny([
            'configuracion.ver',
            'ventas.ver', 'ventas.crear', 'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear',
            'compras.ver', 'compras.crear', 'compras.facturas.ver', 'compras.facturas.registrar', 'compras.importaciones.ver',
            'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'caja.ver', 'bancos.ver',
            'contabilidad.comprobantes.ver', 'contabilidad.reglas_integracion.ver', 'activos_fijos.ver', 'reportes.ver',
        ]), 403);
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'fecha' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'desde' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'moneda_origen' => ['sometimes', 'string', Rule::in(['USD'])],
            'moneda_destino' => ['sometimes', 'string', Rule::in(['PEN'])],
        ]);

        if (! $this->historialDisponible()) {
            return $this->respuestaHistorialNoDisponible();
        }

        $monedaOrigen = $datos['moneda_origen'] ?? 'USD';
        $monedaDestino = $datos['moneda_destino'] ?? 'PEN';
        $fecha = $datos['fecha'] ?? null;
        if ($fecha !== null && $fecha > now($empresa->zona_horaria)->toDateString()) {
            return response()->json([
                'message' => 'No se puede consultar una cotización oficial de una fecha futura.',
                'code' => 'tipo_cambio_fecha_futura',
            ], 422);
        }

        $hasta = $datos['hasta'] ?? ($fecha ?? now($empresa->zona_horaria)->toDateString());
        $desde = $datos['desde'] ?? ($fecha ? CarbonImmutable::parse($fecha)->startOfMonth()->toDateString() : CarbonImmutable::parse($hasta)->subDays(30)->toDateString());
        if ($desde > $hasta) {
            return response()->json([
                'message' => 'La fecha inicial no puede superar la fecha final.',
                'errors' => ['desde' => ['La fecha inicial no puede superar la fecha final.']],
            ], 422);
        }

        try {
            $consulta = null;
            if ($fecha !== null) {
                $consulta = $this->tipoCambioService->consultar($fecha, $monedaOrigen, $monedaDestino);
            }

            $historial = $this->tipoCambioService->historial($desde, $hasta, $monedaOrigen, $monedaDestino);
        } catch (FuenteTipoCambioNoDisponibleException) {
            return response()->json([
                'message' => 'No se pudo conectar con la fuente oficial BCRPData. No se aplicó una tasa anterior como si estuviera vigente.',
                'code' => 'fuente_tipo_cambio_no_disponible',
            ], 503);
        } catch (QueryException) {
            return $this->respuestaHistorialNoDisponible();
        }

        return response()->json([
            'consulta' => $consulta,
            'historial' => $historial,
            'fuente' => [
                'nombre' => TipoCambioService::FUENTE,
                'descripcion' => 'BCRPData, series oficiales del sistema bancario SBS.',
                'url' => FuenteTipoCambioBcrpDataService::URL_FUENTE,
            ],
        ]);
    }

    public function actualizar(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('configuracion.gestionar'), 403);
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'mes' => ['required', 'integer', 'between:1,12'],
            'anio' => ['required', 'integer', 'min:1997', 'max:'.now($empresa->zona_horaria)->year],
            'tasa_compra' => ['prohibited'],
            'tasa_venta' => ['prohibited'],
        ]);

        if (! $this->historialDisponible()) {
            return $this->respuestaHistorialNoDisponible();
        }

        if ((int) $datos['anio'] === (int) now($empresa->zona_horaria)->year
            && (int) $datos['mes'] > (int) now($empresa->zona_horaria)->month) {
            return response()->json([
                'message' => 'No se puede actualizar un periodo futuro.',
                'code' => 'tipo_cambio_periodo_futuro',
            ], 422);
        }

        try {
            $actualizacion = $this->tipoCambioService->actualizarPeriodo((int) $datos['anio'], (int) $datos['mes']);
        } catch (FuenteTipoCambioNoDisponibleException) {
            return response()->json([
                'message' => 'No se pudo conectar con BCRPData. El historial guardado no se modificó.',
                'code' => 'fuente_tipo_cambio_no_disponible',
            ], 503);
        } catch (\InvalidArgumentException) {
            return response()->json([
                'message' => 'El periodo solicitado no es válido o todavía no ha ocurrido.',
                'code' => 'tipo_cambio_periodo_invalido',
            ], 422);
        } catch (QueryException) {
            return $this->respuestaHistorialNoDisponible();
        }

        return response()->json([
            'message' => 'Se actualizó el historial con las observaciones publicadas por BCRPData.',
            'actualizacion' => $actualizacion,
        ]);
    }

    public function sunat(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['ventas.crear', 'ventas.cotizaciones.crear']), 403);
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'moneda' => ['required', 'string', Rule::in(['USD'])],
        ]);

        if (! $this->historialDisponible()) {
            return $this->respuestaHistorialNoDisponible();
        }

        try {
            return response()->json([
                'tipo_cambio' => $this->tiposCambio->consultar(
                    $datos['fecha'],
                    $datos['moneda'],
                    (string) $empresa->codigo_moneda,
                ),
            ]);
        } catch (TipoCambioSunatNoDisponibleException) {
            return response()->json([
                'message' => 'No se pudo verificar la tasa oficial publicada por SUNAT/BCRPData. Reintenta la consulta; no se usó una tasa manual ni una publicación anterior no verificada.',
                'code' => 'tipo_cambio_sunat_no_disponible',
            ], 503);
        } catch (QueryException) {
            return $this->respuestaHistorialNoDisponible();
        }
    }

    private function historialDisponible(): bool
    {
        try {
            return Schema::hasTable('tipos_cambio_oficiales');
        } catch (QueryException) {
            return false;
        }
    }

    private function respuestaHistorialNoDisponible(): JsonResponse
    {
        return response()->json([
            'message' => 'El historial de tipos de cambio no está instalado en esta base de datos. Solicita al administrador completar la instalación del sistema; no se usará una tasa manual ni una publicación anterior como si fuera oficial.',
            'code' => 'tipo_cambio_esquema_no_disponible',
        ], 503);
    }
}
