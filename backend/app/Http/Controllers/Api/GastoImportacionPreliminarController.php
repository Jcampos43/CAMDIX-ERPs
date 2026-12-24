<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\GastoImportacionPreliminarService;
use App\Support\CsvSeguro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GastoImportacionPreliminarController extends Controller
{
    public function resumen(Request $request, string $embarque, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json([
            'resumen_gastos_importacion_preliminares' => $gastos->resumen($this->empresaActual($request), (int) $embarque),
        ]);
    }

    public function exportarResumen(Request $request, string $embarque, GastoImportacionPreliminarService $gastos): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('compras.importaciones.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $resumen = $gastos->resumen($this->empresaActual($request), (int) $embarque);

        return response()->streamDownload(static function () use ($resumen): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'referencia_transporte', 'estado', 'moneda', 'cantidad_referencias', 'importe_referencial',
                'importe_distribuido', 'diferencia_referencial', 'lineas_distribuidas', 'cantidad_recepciones',
                'distribucion_completa', 'costo_capitalizado',
            ]);
            foreach ($resumen['monedas'] as $moneda) {
                fputcsv($salida, [
                    CsvSeguro::texto($resumen['referencia_transporte']), CsvSeguro::texto($resumen['estado']),
                    CsvSeguro::texto($moneda['moneda']), $moneda['cantidad_referencias'], $moneda['importe_referencial'],
                    $moneda['importe_distribuido'], $moneda['diferencia_referencial'], $moneda['lineas_distribuidas'],
                    $moneda['cantidad_recepciones'], $moneda['distribucion_completa'] ? 'si' : 'no', 'no',
                ]);
            }

            fclose($salida);
        }, sprintf('gastos_importacion_preliminares_%d.csv', (int) $embarque), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function index(Request $request, string $embarque, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'gastos_importacion_preliminares' => $gastos->listar(
                $this->empresaActual($request),
                (int) $embarque,
                (int) ($filtros['por_pagina'] ?? 20),
            ),
        ]);
    }

    public function store(Request $request, string $embarque, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'usuario_id' => ['prohibited'],
            'seguimiento_importacion_id' => ['prohibited'],
            'base_distribucion' => ['sometimes', 'string', 'in:cantidad,valor,peso,volumen'],
            'clave_idempotencia' => ['required', 'uuid'],
            'concepto' => ['required', 'string', 'max:200'],
            'referencia_documental' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fecha_referencia' => ['required', 'date_format:Y-m-d'],
            'moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'importe_referencial' => ['required', 'string', 'regex:/^\d{1,38}(?:\.\d{1,2})?$/'],
        ]);

        $resultado = $gastos->registrar(
            $this->empresaActual($request),
            $request->user(),
            (int) $embarque,
            $datos,
        );

        return response()->json([
            'message' => $resultado['creado']
                ? 'Gasto preliminar y distribución referencial registrados.'
                : 'La solicitud ya había sido procesada.',
            'gasto_importacion_preliminar' => $gastos->representar($resultado['gasto']),
        ], $resultado['creado'] ? 201 : 200);
    }

    public function documentos(Request $request, string $embarque, string $gasto, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'documentos' => $gastos->listarDocumentos(
                $this->empresaActual($request),
                (int) $embarque,
                (int) $gasto,
                (int) ($filtros['por_pagina'] ?? 20),
            ),
        ]);
    }

    public function subirDocumento(Request $request, string $embarque, string $gasto, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'usuario_id' => ['prohibited'],
            'ruta_privada' => ['prohibited'],
            'sha256' => ['prohibited'],
            'tipo_mime' => ['prohibited'],
            'tamano_bytes' => ['prohibited'],
            'archivo' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $resultado = $gastos->subirDocumento(
            $this->empresaActual($request),
            $request->user(),
            (int) $embarque,
            (int) $gasto,
            $datos['archivo'],
        );

        return response()->json([
            'message' => $resultado['repetido'] ? 'El documento ya estaba registrado.' : 'Documento privado registrado.',
            'repetido' => $resultado['repetido'],
            'documento' => $resultado['documento'],
        ], $resultado['repetido'] ? 200 : 201);
    }

    public function descargarDocumento(Request $request, string $embarque, string $gasto, string $documento, GastoImportacionPreliminarService $gastos)
    {
        $this->authorize('compras.importaciones.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $archivo = $gastos->buscarDocumento($this->empresaActual($request), (int) $embarque, (int) $gasto, (int) $documento);
        abort_unless(Storage::disk('local')->exists($archivo->ruta_privada), 404);

        return Storage::disk('local')->download($archivo->ruta_privada, $archivo->nombre_original, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
