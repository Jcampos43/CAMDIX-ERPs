<?php

namespace App\Services;

use App\Models\DocumentoSeguimientoImportacion;
use App\Models\Empresa;
use App\Models\SeguimientoImportacion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Throwable;

class DocumentoSeguimientoImportacionService
{
    /** @var list<string> */
    public const TIPOS = [
        'conocimiento_embarque', 'factura_comercial', 'lista_empaque', 'declaracion_aduanera',
        'seguro', 'certificado_origen', 'otro',
    ];

    public function __construct(private readonly AdjuntoImportacionPrivadoService $adjuntos) {}

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function listar(Empresa $empresa, int $embarqueId, int $porPagina = 20): LengthAwarePaginator
    {
        $this->embarque($empresa, $embarqueId);

        return DocumentoSeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->with('usuario:id,name')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->through(fn (DocumentoSeguimientoImportacion $documento): array => $this->representar($documento));
    }

    /** @return array{documento:DocumentoSeguimientoImportacion,repetido:bool} */
    public function subir(Empresa $empresa, User $usuario, int $embarqueId, string $tipo, UploadedFile $archivo): array
    {
        $archivoInspeccionado = $this->adjuntos->inspeccionar($archivo);
        $rutaGuardada = null;

        try {
            return DB::transaction(function () use ($empresa, $usuario, $embarqueId, $tipo, $archivo, $archivoInspeccionado, &$rutaGuardada): array {
                $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
                $embarque = $this->embarque($empresaBloqueada, $embarqueId, true);
                $existente = DocumentoSeguimientoImportacion::query()
                    ->where('empresa_id', $empresaBloqueada->getKey())
                    ->where('seguimiento_importacion_id', $embarque->getKey())
                    ->where('sha256', $archivoInspeccionado['sha256'])
                    ->lockForUpdate()
                    ->first();
                if ($existente !== null) {
                    return ['documento' => $existente->load('usuario:id,name'), 'repetido' => true];
                }

                $rutaGuardada = $this->adjuntos->guardar(
                    $archivo,
                    sprintf('documentos-seguimiento-importacion/%d/%d', $empresaBloqueada->getKey(), $embarque->getKey()),
                    $archivoInspeccionado['extension'],
                );

                $documento = DocumentoSeguimientoImportacion::query()->create([
                    'empresa_id' => $empresaBloqueada->getKey(),
                    'seguimiento_importacion_id' => $embarque->getKey(),
                    'usuario_id' => $usuario->getKey(),
                    'tipo_documento' => $tipo,
                    'nombre_original' => $archivoInspeccionado['nombre_original'],
                    'tipo_mime' => $archivoInspeccionado['mime'],
                    'tamano_bytes' => $archivoInspeccionado['tamano_bytes'],
                    'sha256' => $archivoInspeccionado['sha256'],
                    'ruta_privada' => $rutaGuardada,
                ]);

                return ['documento' => $documento->load('usuario:id,name'), 'repetido' => false];
            }, 3);
        } catch (Throwable $error) {
            if ($rutaGuardada !== null) {
                $this->adjuntos->eliminar($rutaGuardada);
            }

            throw $error;
        }
    }

    public function buscar(Empresa $empresa, int $embarqueId, int $documentoId): DocumentoSeguimientoImportacion
    {
        $this->embarque($empresa, $embarqueId);

        return DocumentoSeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->whereKey($documentoId)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function representar(DocumentoSeguimientoImportacion $documento): array
    {
        return [
            'id' => (int) $documento->getKey(),
            'seguimiento_importacion_id' => (int) $documento->seguimiento_importacion_id,
            'tipo_documento' => $documento->tipo_documento,
            'nombre_original' => $documento->nombre_original,
            'tipo_mime' => $documento->tipo_mime,
            'tamano_bytes' => (int) $documento->tamano_bytes,
            'creado_en' => $documento->created_at?->toISOString(),
            'usuario' => $documento->usuario === null ? null : [
                'id' => (int) $documento->usuario->getKey(),
                'name' => $documento->usuario->name,
            ],
            'descarga_url' => route('importaciones.expedientes.documentos.descargar', [
                'embarque' => $documento->seguimiento_importacion_id,
                'documento' => $documento->getKey(),
            ]),
        ];
    }

    private function embarque(Empresa $empresa, int $embarqueId, bool $bloquear = false): SeguimientoImportacion
    {
        $consulta = SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($embarqueId);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->firstOrFail();
    }
}
