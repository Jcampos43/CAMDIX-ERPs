<?php

namespace App\Services;

use App\Exceptions\ConsultaRucSunatNoDisponibleException;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ConsultarRucSunatService
{
    private const ENDPOINT = 'https://ww1.sunat.gob.pe/cl-ti-iaconsultaruc-ws/ServicioRucAdmColService.htm';

    private const MAX_RESPUESTA_BYTES = 512 * 1024;

    /**
     * Consulta datos públicos del RUC en el servicio web oficial de SUNAT.
     * Solo retorna los datos que el servicio publica; el llamador decide si los
     * propone en un formulario. No guarda información en la base de datos.
     *
     * @return array{tipo_documento:string,numero_documento:string,razon_social:string,estado_ruc:string,fuente:string,consultado_en:string}|null
     */
    public function consultar(string $ruc): ?array
    {
        if (preg_match('/^\d{11}$/D', $ruc) !== 1) {
            return null;
        }

        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" '
            .'xmlns:ser="http://service.consultarucws.registro.servicio2.sunat.gob.pe/">'
            .'<soapenv:Header/><soapenv:Body><ser:buscarRuc><arg0>'.$ruc.'</arg0></ser:buscarRuc>'
            .'</soapenv:Body></soapenv:Envelope>';

        $opciones = ['allow_redirects' => false, 'verify' => true];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            // PHP's OpenSSL build may not have a PEM bundle configured on Windows.
            // Use the Windows trusted root store while keeping TLS verification on.
            $opciones['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }

        try {
            $respuesta = Http::connectTimeout(4)
                ->timeout(10)
                ->withOptions($opciones)
                ->withHeaders(['SOAPAction' => '', 'Accept' => 'text/xml'])
                ->withBody($envelope, 'text/xml; charset=utf-8')
                ->post(self::ENDPOINT);
        } catch (ConnectionException $exception) {
            throw new ConsultaRucSunatNoDisponibleException('El servicio de consulta RUC de SUNAT no está disponible.', previous: $exception);
        }

        if (! $respuesta->successful() || strlen($respuesta->body()) > self::MAX_RESPUESTA_BYTES) {
            throw new ConsultaRucSunatNoDisponibleException('El servicio de consulta RUC de SUNAT no devolvió una respuesta utilizable.');
        }

        $contenido = $respuesta->body();
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $contenido) === 1) {
            throw new ConsultaRucSunatNoDisponibleException('La respuesta de SUNAT no superó la validación XML segura.');
        }

        $documento = new DOMDocument('1.0', 'UTF-8');
        $documento->resolveExternals = false;
        $documento->substituteEntities = false;
        $erroresPrevios = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            if (! $documento->loadXML($contenido, LIBXML_NONET | LIBXML_NOBLANKS) || $documento->doctype !== null) {
                throw new ConsultaRucSunatNoDisponibleException('La respuesta de SUNAT no superó la validación XML segura.');
            }

            $xpath = new DOMXPath($documento);
            $resultado = $xpath->query('//*[local-name()="buscarRucResponse"]/*[local-name()="return"]')?->item(0);
            if ($resultado === null) {
                if ($xpath->query('//*[local-name()="Fault"]')->length > 0) {
                    throw new ConsultaRucSunatNoDisponibleException('SUNAT respondió con un error de consulta RUC.');
                }

                return null;
            }

            $campo = static function (string $nombre) use ($xpath, $resultado): string {
                return trim((string) $xpath->evaluate('string(./*[local-name()="'.$nombre.'"])', $resultado));
            };

            $rucDevuelto = $campo('numRuc');
            $razonSocial = $campo('nombre');
            if ($rucDevuelto !== $ruc || $razonSocial === '') {
                return null;
            }

            return [
                'tipo_documento' => '6',
                'numero_documento' => $rucDevuelto,
                'razon_social' => $razonSocial,
                'estado_ruc' => $campo('estadoDesc'),
                'fuente' => 'SUNAT · Servicio oficial de consulta RUC',
                'consultado_en' => now('UTC')->toIso8601String(),
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresPrevios);
        }
    }
}
