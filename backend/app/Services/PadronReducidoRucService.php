<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\Http;
use PDO;
use PDOException;
use RuntimeException;
use ZipArchive;

class PadronReducidoRucService
{
    private const FUENTE = 'https://www.sunat.gob.pe/descargaPRR/mrc137_padron_reducido.html';

    private const CAMPOS = [
        'RUC',
        'NOMBRE O RAZÓN SOCIAL',
        'ESTADO DEL CONTRIBUYENTE',
        'CONDICIÓN DE DOMICILIO',
        'UBIGEO',
        'TIPO DE VÍA',
        'NOMBRE DE VÍA',
        'CÓDIGO DE ZONA',
        'TIPO DE ZONA',
        'NÚMERO',
        'INTERIOR',
        'LOTE',
        'DEPARTAMENTO',
        'MANZANA',
        'KILÓMETRO',
    ];

    /** @return array{disponible:bool,encontrado:bool,razon_social:?string,estado_contribuyente:?string,condicion_domicilio:?string,ubigeo:?string,direccion_fiscal:?string,fecha_corte:?string,actualizado_en:?string,fuente:?string} */
    public function buscar(string $ruc): array
    {
        $vacio = [
            'disponible' => false,
            'encontrado' => false,
            'razon_social' => null,
            'estado_contribuyente' => null,
            'condicion_domicilio' => null,
            'ubigeo' => null,
            'direccion_fiscal' => null,
            'fecha_corte' => null,
            'actualizado_en' => null,
            'fuente' => null,
        ];

        if (preg_match('/^\d{11}$/D', $ruc) !== 1) {
            return $vacio;
        }

        $ruta = (string) config('sunat.padron_reducido_ruc.database_path');
        if ($ruta === '' || ! is_file($ruta)) {
            return $vacio;
        }

        try {
            $pdo = new PDO('sqlite:'.$ruta, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
            $pdo->exec('PRAGMA query_only = ON');
            $metadatos = $pdo->query('SELECT fecha_corte, importado_en, fuente FROM metadatos WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
            if (! is_array($metadatos)) {
                return $vacio;
            }

            $consulta = $pdo->prepare('SELECT razon_social, estado_contribuyente, condicion_domicilio, ubigeo, direccion_fiscal FROM padron_ruc WHERE numero_documento = :ruc LIMIT 1');
            $consulta->execute(['ruc' => $ruc]);
            $fila = $consulta->fetch(PDO::FETCH_ASSOC);

            return [
                'disponible' => true,
                'encontrado' => is_array($fila),
                'razon_social' => $fila['razon_social'] ?? null,
                'estado_contribuyente' => $fila['estado_contribuyente'] ?? null,
                'condicion_domicilio' => $fila['condicion_domicilio'] ?? null,
                'ubigeo' => $fila['ubigeo'] ?? null,
                'direccion_fiscal' => $fila['direccion_fiscal'] ?? null,
                'fecha_corte' => $metadatos['fecha_corte'],
                'actualizado_en' => $metadatos['importado_en'],
                'fuente' => $metadatos['fuente'],
            ];
        } catch (PDOException) {
            return $vacio;
        }
    }

    /**
     * Reemplaza el snapshot de forma atómica. El ZIP no se extrae al disco y
     * cada fila se inserta en SQLite dentro de la misma transacción.
     *
     * @param  null|callable(int):void  $progreso
     * @return array{registros:int,filas_omitidas:int,fecha_corte:string,sha256:string}
     */
    public function importarArchivo(string $rutaZip, string $fechaCorte, ?callable $progreso = null): array
    {
        if (! extension_loaded('pdo_sqlite') || ! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP requiere las extensiones pdo_sqlite y zip para indexar el padrón SUNAT.');
        }

        $fecha = DateTimeImmutable::createFromFormat('!d/m/Y', $fechaCorte);
        if (! $fecha || $fecha->format('d/m/Y') !== $fechaCorte) {
            throw new RuntimeException('La fecha de corte del padrón no tiene un formato válido.');
        }

        $limite = (int) config('sunat.padron_reducido_ruc.max_archive_bytes', 650 * 1024 * 1024);
        if (! is_file($rutaZip) || filesize($rutaZip) === false || filesize($rutaZip) > $limite) {
            throw new RuntimeException('El archivo del padrón no existe o supera el tamaño permitido.');
        }

        $hash = hash_file('sha256', $rutaZip);
        if (! is_string($hash)) {
            throw new RuntimeException('No se pudo verificar el archivo descargado del padrón.');
        }

        $zip = new ZipArchive;
        if ($zip->open($rutaZip) !== true || $zip->numFiles !== 1) {
            throw new RuntimeException('El archivo descargado no contiene la estructura ZIP esperada.');
        }

        $nombreEntrada = $zip->getNameIndex(0);
        $estadoEntrada = $zip->statIndex(0);
        $maximoDescomprimido = (int) config('sunat.padron_reducido_ruc.max_uncompressed_bytes', 3 * 1024 * 1024 * 1024);
        if (! is_string($nombreEntrada)
            || strtolower(basename($nombreEntrada)) !== 'padron_reducido_ruc.txt'
            || ! is_array($estadoEntrada)
            || (int) ($estadoEntrada['size'] ?? PHP_INT_MAX) > $maximoDescomprimido) {
            $zip->close();
            throw new RuntimeException('El archivo ZIP no coincide con el padrón reducido RUC esperado.');
        }

        $flujo = $zip->getStream($nombreEntrada);
        if (! is_resource($flujo)) {
            $zip->close();
            throw new RuntimeException('No se pudo leer el contenido comprimido del padrón.');
        }

        $rutaBase = (string) config('sunat.padron_reducido_ruc.database_path');
        $directorio = dirname($rutaBase);
        if (! is_dir($directorio) && ! mkdir($directorio, 0700, true) && ! is_dir($directorio)) {
            fclose($flujo);
            $zip->close();
            throw new RuntimeException('No se pudo preparar el directorio privado del padrón.');
        }

        $pdo = new PDO('sqlite:'.$rutaBase, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('PRAGMA busy_timeout = 30000');
        $pdo->exec('PRAGMA cache_size = -65536');
        $pdo->exec('PRAGMA temp_store = MEMORY');
        $pdo->exec('CREATE TABLE IF NOT EXISTS metadatos (id INTEGER PRIMARY KEY CHECK (id = 1), fecha_corte TEXT NOT NULL, importado_en TEXT NOT NULL, fuente TEXT NOT NULL, sha256 TEXT NOT NULL)');

        $fechaCorteDb = $fecha->format('Y-m-d');
        $registros = 0;
        $filasOmitidas = 0;
        $transaccion = false;

        try {
            $primeraLinea = fgets($flujo);
            $encabezado = is_string($primeraLinea)
                ? rtrim($this->decodificar(rtrim($primeraLinea, "\r\n")), '|')
                : '';
            if ($encabezado !== implode('|', self::CAMPOS)) {
                throw new RuntimeException('La estructura de columnas del padrón SUNAT cambió; se conservó el snapshot anterior.');
            }
            $bytesLeidos = strlen($primeraLinea);

            $pdo->beginTransaction();
            $transaccion = true;
            $pdo->exec('DROP TABLE IF EXISTS padron_ruc');
            $pdo->exec('CREATE TABLE padron_ruc (numero_documento TEXT NOT NULL, razon_social TEXT NOT NULL, estado_contribuyente TEXT NULL, condicion_domicilio TEXT NULL, ubigeo TEXT NULL, direccion_fiscal TEXT NULL)');
            $insertar = $pdo->prepare('INSERT INTO padron_ruc (numero_documento, razon_social, estado_contribuyente, condicion_domicilio, ubigeo, direccion_fiscal) VALUES (:ruc, :razon, :estado, :condicion, :ubigeo, :direccion)');

            while (($linea = fgets($flujo)) !== false) {
                $bytesLeidos += strlen($linea);
                $linea = rtrim($linea, "\r\n");
                if ($linea === '') {
                    continue;
                }

                $campos = str_getcsv($this->decodificar($linea), '|', '"', '\\');
                while (count($campos) > 15 && end($campos) === '') {
                    array_pop($campos);
                }
                if (count($campos) !== 15) {
                    $filasOmitidas++;
                    if ($filasOmitidas > 1000) {
                        throw new RuntimeException('Demasiadas filas ambiguas en el padrón; se conservó el snapshot anterior.');
                    }

                    continue;
                }

                $valores = array_map(static fn ($valor): string => trim((string) $valor), $campos);
                if (preg_match('/^\d{11}$/D', $valores[0]) !== 1 || $valores[1] === '') {
                    $filasOmitidas++;
                    if ($filasOmitidas > 1000) {
                        throw new RuntimeException('Demasiadas filas inválidas en el padrón; se conservó el snapshot anterior.');
                    }

                    continue;
                }

                $insertar->execute([
                    'ruc' => $valores[0],
                    'razon' => $valores[1],
                    'estado' => $this->valorPadron($valores[2]),
                    'condicion' => $this->valorPadron($valores[3]),
                    'ubigeo' => $this->valorPadron($valores[4]),
                    'direccion' => $this->construirDireccion($valores),
                ]);

                $registros++;
                if ($progreso !== null && $registros % 100000 === 0) {
                    $progreso($registros);
                }
            }

            if ($registros === 0) {
                throw new RuntimeException('El padrón está vacío; se conservó el snapshot anterior.');
            }
            if ($bytesLeidos !== (int) $estadoEntrada['size']) {
                throw new RuntimeException('La lectura del padrón quedó incompleta; se conservó el snapshot anterior.');
            }

            $pdo->exec('CREATE UNIQUE INDEX padron_ruc_numero_documento_unico ON padron_ruc (numero_documento)');

            $metadatos = $pdo->prepare('INSERT INTO metadatos (id, fecha_corte, importado_en, fuente, sha256) VALUES (1, :fecha, :importado, :fuente, :hash) ON CONFLICT(id) DO UPDATE SET fecha_corte = excluded.fecha_corte, importado_en = excluded.importado_en, fuente = excluded.fuente, sha256 = excluded.sha256');
            $metadatos->execute([
                'fecha' => $fechaCorteDb,
                'importado' => now('UTC')->toIso8601String(),
                'fuente' => self::FUENTE,
                'hash' => $hash,
            ]);

            $pdo->commit();
            $transaccion = false;
        } catch (\Throwable $exception) {
            if ($transaccion && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        } finally {
            fclose($flujo);
            $zip->close();
        }

        return ['registros' => $registros, 'filas_omitidas' => $filasOmitidas, 'fecha_corte' => $fechaCorteDb, 'sha256' => $hash];
    }

    /** @return array{fecha_corte:string,ruta_zip:string} */
    public function descargarFuente(?callable $progreso = null): array
    {
        $opciones = ['allow_redirects' => false, 'verify' => true];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $opciones['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }

        $pagina = Http::connectTimeout(10)->timeout(30)->withOptions($opciones)->get(self::FUENTE);
        if (! $pagina->successful() || strlen($pagina->body()) > 1024 * 1024) {
            throw new RuntimeException('SUNAT no entregó una página de publicación utilizable.');
        }

        $documento = new \DOMDocument('1.0', 'UTF-8');
        $anterior = libxml_use_internal_errors(true);
        try {
            if (! $documento->loadHTML('<?xml encoding="UTF-8">'.$pagina->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('No se pudo leer la fecha de publicación del padrón SUNAT.');
            }
            $texto = preg_replace('/\s+/u', ' ', $documento->textContent ?? '') ?? '';
            if (preg_match('/Actualizado\s+al\s+(\d{2}\/\d{2}\/\d{4})/iu', $texto, $coincidencia) !== 1) {
                throw new RuntimeException('SUNAT no publicó una fecha de corte reconocible; no se descargó el padrón.');
            }

            $fecha = DateTimeImmutable::createFromFormat('!d/m/Y', $coincidencia[1]);
            if (! $fecha || $fecha->format('d/m/Y') !== $coincidencia[1]) {
                throw new RuntimeException('La fecha de corte publicada por SUNAT no es válida.');
            }

            $rutaDescarga = null;
            foreach ($documento->getElementsByTagName('a') as $enlace) {
                $href = trim($enlace->getAttribute('href'));
                if ($href === '') {
                    continue;
                }
                $absoluta = str_starts_with($href, 'http') ? $href : 'https://www2.sunat.gob.pe/'.ltrim($href, '/');
                $partes = parse_url($absoluta);
                $host = strtolower((string) ($partes['host'] ?? ''));
                $ruta = rawurldecode((string) ($partes['path'] ?? ''));
                if (in_array($host, ['www2.sunat.gob.pe', 'sunat.gob.pe', 'www.sunat.gob.pe'], true)
                    && preg_match('/padron_reducido_ruc\.zip$/i', basename($ruta)) === 1) {
                    $rutaDescarga = 'https://'.$host.$ruta;
                    break;
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }

        if (! is_string($rutaDescarga ?? null)) {
            throw new RuntimeException('No se encontró el enlace oficial esperado del padrón reducido RUC.');
        }

        $directorio = storage_path('app/private/sunat/descargas');
        if (! is_dir($directorio) && ! mkdir($directorio, 0700, true) && ! is_dir($directorio)) {
            throw new RuntimeException('No se pudo preparar el directorio privado de descargas SUNAT.');
        }
        $rutaZip = $directorio.DIRECTORY_SEPARATOR.'padron-reducido-'.bin2hex(random_bytes(8)).'.zip';

        try {
            $respuesta = Http::connectTimeout(15)->timeout(600)->withOptions($opciones + ['sink' => $rutaZip])->get($rutaDescarga);
            if (! $respuesta->successful()) {
                throw new RuntimeException('No se pudo descargar el padrón reducido desde SUNAT.');
            }

            $limite = (int) config('sunat.padron_reducido_ruc.max_archive_bytes', 650 * 1024 * 1024);
            if (! is_file($rutaZip) || filesize($rutaZip) === false || filesize($rutaZip) < 1 || filesize($rutaZip) > $limite) {
                throw new RuntimeException('La descarga del padrón SUNAT no superó la validación de tamaño.');
            }
        } catch (\Throwable $exception) {
            if (is_file($rutaZip)) {
                @unlink($rutaZip);
            }
            throw $exception;
        }

        return ['fecha_corte' => $fecha->format('d/m/Y'), 'ruta_zip' => $rutaZip];
    }

    /** @param array<int,string> $campos */
    private function construirDireccion(array $campos): ?string
    {
        $partes = [];
        $via = trim($campos[5].' '.$campos[6]);
        if ($via !== '') {
            $partes[] = $via;
        }

        foreach ([9 => 'NRO.', 10 => 'INT.', 11 => 'LOTE', 12 => 'DPTO.', 13 => 'MZA.', 14 => 'KM'] as $indice => $etiqueta) {
            $valor = $this->valorPadron($campos[$indice]);
            if ($valor !== null) {
                $partes[] = $etiqueta.' '.$valor;
            }
        }

        $zona = trim($campos[8].' '.$campos[7]);
        $direccion = trim(implode(' ', $partes));
        if ($zona !== '') {
            $direccion .= ($direccion === '' ? '' : ', ').$zona;
        }
        if ($direccion === '') {
            return null;
        }

        return function_exists('mb_substr') ? mb_substr($direccion, 0, 255) : substr($direccion, 0, 255);
    }

    private function valorPadron(string $valor): ?string
    {
        $valor = trim($valor);

        return $valor === '' || $valor === '-' ? null : $valor;
    }

    private function decodificar(string $texto): string
    {
        $texto = iconv('Windows-1252', 'UTF-8//IGNORE', $texto);
        if (! is_string($texto)) {
            throw new RuntimeException('No se pudo interpretar la codificación publicada del padrón SUNAT.');
        }

        return ltrim($texto, "\xEF\xBB\xBF");
    }
}
