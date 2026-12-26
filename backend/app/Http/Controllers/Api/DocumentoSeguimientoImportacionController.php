<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\DocumentoSeguimientoImportacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentoSeguimientoImportacionController extends Controller
{
    public function index(Request $request, string $embarque, DocumentoSeguimientoImportacionService $documentos): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'documentos_seguimiento_importacion' => $documentos->listar(
                $this->empresaActual($request),
                (int) $embarque,
                (int) ($filtros['por_pagina'] ?? 20),
            ),
        ]);
    }

    public function store(Request $request, string $embarque, DocumentoSeguimientoImportacionService $documentos): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'seguimiento_importacion_id' => ['prohibited'],
            'usuario_id' => ['prohibited'],
            'ruta_privada' => ['prohibited'],
            'sha256' => ['prohibited'],
            'tipo_mime' => ['prohibited'],
            'tamano_bytes' => ['prohibited'],
            'tipo_documento' => ['required', 'string', Rule::in(DocumentoSeguimientoImportacionService::TIPOS)],
            'archivo' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $resultado = $documentos->subir(
            $this->empresaActual($request),
            $request->user(),
            (int) $embarque,
            $datos['tipo_documento'],
            $datos['archivo'],
        );

        return response()->json([
            'message' => $resultado['repetido'] ? 'El documento ya estaba registrado en este expediente.' : 'Documento del expediente registrado.',
            'repetido' => $resultado['repetido'],
            'documento' => $resultado['documento'],
        ], $resultado['repetido'] ? 200 : 201);
    }

    public function descargar(Request $request, string $embarque, string $documento, DocumentoSeguimientoImportacionService $documentos): StreamedResponse
    {
        $this->authorize('compras.importaciones.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $archivo = $documentos->buscar($this->empresaActual($request), (int) $embarque, (int) $documento);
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
