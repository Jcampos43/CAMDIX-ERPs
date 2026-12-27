<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\SimulacionDocumentoElectronico;
use App\Services\FacturacionElectronica\CpePruebaLocalGuard;
use App\Services\FacturacionElectronica\HistorialSimulacionElectronicaDePruebaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class SimulacionElectronicaDePruebaController extends Controller
{
    public function index(Request $request, string $documento, CpePruebaLocalGuard $guardia): JsonResponse
    {
        $guardia->exigirHabilitado();
        $this->authorize('ventas.documentos_financieros.ver');
        $empresa = $this->empresaActual($request);
        $guardia->exigirEmpresaPermitida($empresa);
        $empresa->documentosFinancierosVenta()->whereKey($documento)->firstOrFail();

        $simulaciones = SimulacionDocumentoElectronico::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('documento_financiero_venta_id', $documento)
            ->with('intentos')
            ->orderByDesc('version')
            ->get();

        return response()->json([
            'es_simulacion' => true,
            'emision_fiscal_habilitada' => false,
            'xml_persistido' => false,
            'simulaciones' => $simulaciones->map(fn (SimulacionDocumentoElectronico $simulacion): array => $this->representar($simulacion))->all(),
        ]);
    }

    public function store(
        Request $request,
        string $documento,
        CpePruebaLocalGuard $guardia,
        HistorialSimulacionElectronicaDePruebaService $servicio,
    ): JsonResponse {
        $guardia->exigirHabilitado();
        $this->authorize('ventas.documentos_financieros.confirmar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'archivo_xml' => ['required', 'file', 'extensions:xml', 'max:5120'],
        ]);
        $empresa = $this->empresaActual($request);
        $guardia->exigirEmpresaPermitida($empresa);
        $empresa->documentosFinancierosVenta()->whereKey($documento)->firstOrFail();
        /** @var UploadedFile $archivo */
        $archivo = $datos['archivo_xml'];
        $xml = $archivo->get();
        abort_unless(is_string($xml), 422, 'No se pudo leer el XML temporal.');

        $simulacion = $servicio->simular(
            $empresa,
            (int) $documento,
            $request->user(),
            $xml,
            $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => 'Trabajo de simulación local en cola; no es emisión fiscal ni contiene CDR.',
            'simulacion' => $this->representar($simulacion),
        ]);
    }

    public function reintentar(
        Request $request,
        string $documento,
        string $simulacion,
        CpePruebaLocalGuard $guardia,
        HistorialSimulacionElectronicaDePruebaService $servicio,
    ): JsonResponse {
        $guardia->exigirHabilitado();
        $this->authorize('ventas.documentos_financieros.confirmar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $simulacionActualizada = $servicio->reintentar(
            $this->empresaPermitida($request, $guardia),
            (int) $documento,
            (int) $simulacion,
            $request->user(),
            $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => 'Reintento de simulación local en cola; no se contactó proveedor ni SUNAT.',
            'simulacion' => $this->representar($simulacionActualizada),
        ]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }

    private function empresaPermitida(Request $request, CpePruebaLocalGuard $guardia): Empresa
    {
        $empresa = $this->empresaActual($request);
        $guardia->exigirEmpresaPermitida($empresa);

        return $empresa;
    }

    private function representar(SimulacionDocumentoElectronico $simulacion): array
    {
        return [
            'id' => $simulacion->getKey(),
            'documento_financiero_venta_id' => $simulacion->documento_financiero_venta_id,
            'version' => $simulacion->version,
            'estado' => $simulacion->estado,
            'hash_entrada' => $simulacion->hash_entrada,
            'referencia_simulada' => $simulacion->referencia_simulada,
            'cantidad_intentos' => $simulacion->cantidad_intentos,
            'es_simulacion' => true,
            'emision_fiscal_habilitada' => false,
            'cdr_fiscal' => false,
            'intentos' => $simulacion->intentos->map(fn ($intento): array => [
                'numero_intento' => $intento->numero_intento,
                'estado' => $intento->estado,
                'referencia_simulada' => $intento->referencia_simulada,
                'codigo_simulado' => $intento->codigo_simulado,
                'mensaje_simulado' => $intento->mensaje_simulado,
                'hash_respuesta_sintetica' => $intento->hash_respuesta_sintetica,
                'creado_en' => $intento->created_at?->toISOString(),
                'cdr_fiscal' => false,
            ])->all(),
            'creado_en' => $simulacion->created_at?->toISOString(),
        ];
    }
}
