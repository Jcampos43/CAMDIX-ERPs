<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdjuntoImportacionPrivadoService
{
    private const MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    /** @return array{sha256:string,mime:string,extension:string,nombre_original:string,tamano_bytes:int} */
    public function inspeccionar(UploadedFile $archivo): array
    {
        $sha256 = hash_file('sha256', $archivo->getRealPath());
        if (! is_string($sha256)) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo verificar el archivo cargado.']);
        }

        $mime = (string) $archivo->getMimeType();
        $extension = self::MIME_EXTENSIONS[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['archivo' => 'El documento debe ser PDF, JPEG o PNG.']);
        }

        $nombreOriginal = trim(str_replace(["\r", "\n", '\\', '/'], '', basename($archivo->getClientOriginalName())));

        return [
            'sha256' => $sha256,
            'mime' => $mime,
            'extension' => $extension,
            'nombre_original' => mb_substr($nombreOriginal !== '' ? $nombreOriginal : 'documento.'.$extension, 0, 200),
            'tamano_bytes' => (int) $archivo->getSize(),
        ];
    }

    public function guardar(UploadedFile $archivo, string $directorio, string $extension): string
    {
        $ruta = trim($directorio, '/').'/'.(string) Str::uuid().'.'.$extension;
        if (! Storage::disk('local')->putFileAs(dirname($ruta), $archivo, basename($ruta))) {
            throw new \RuntimeException('No se pudo almacenar el documento privado.');
        }

        return $ruta;
    }

    public function eliminar(string $ruta): void
    {
        Storage::disk('local')->delete($ruta);
    }
}
