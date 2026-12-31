<?php

namespace App\Services\FacturacionElectronica;

use App\Exceptions\CpeBetaSunatNoDisponibleException;
use App\Models\Empresa;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class EnviarXmlCpeBetaSunatService
{
    private const ENDPOINT = 'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService';

    private const MAX_XML_BYTES = 5 * 1024 * 1024;

    public function __construct(private readonly CpeBetaSunatGuard $guardia) {}

    /**
     * Sends a fictitious test XML to SUNAT's official Beta service only.
     * Production endpoints, real-emitter RUCs, XML persistence, and fiscal status updates are excluded.
     *
     * @return array{modo:string,es_prueba_beta:true,emision_fiscal_habilitada:false,xml_persistido:false,cdr_fiscal:false,nombre_archivo:string,codigo_respuesta:string,descripcion:string,resultado:string}
     */
    public function validar(Empresa $empresa, UploadedFile $archivo): array
    {
        $rucPrueba = $this->guardia->exigirHabilitadaPara($empresa);
        $xml = file_get_contents($archivo->getRealPath());
        if (! is_string($xml) || $xml === '' || strlen($xml) > self::MAX_XML_BYTES) {
            throw ValidationException::withMessages(['archivo_xml' => 'El XML está vacío o supera 5 MB.']);
        }

        [$tipo, $serie, $correlativo] = $this->identificarDocumento($xml, $rucPrueba);
        $nombreArchivo = sprintf('%s-%s-%s-%s.zip', $rucPrueba, $tipo, $serie, $correlativo);
        $zip = $this->comprimirXml($xml, $nombreArchivo);

        try {
            $respuesta = Http::timeout((int) config('cpe_prueba.beta.timeout_segundos', 25))
                ->connectTimeout(10)
                ->withHeaders([
                    'SOAPAction' => 'urn:sendBill',
                    'Accept' => 'text/xml, application/soap+xml',
                ])
                ->withBody($this->solicitudSoap($nombreArchivo, base64_encode($zip), $rucPrueba), 'text/xml; charset=utf-8')
                ->post(self::ENDPOINT);
        } catch (ConnectionException) {
            throw new CpeBetaSunatNoDisponibleException('No se pudo conectar con SUNAT Beta. El XML no fue validado.');
        }

        if (! $respuesta->successful()) {
            throw new CpeBetaSunatNoDisponibleException('SUNAT Beta respondió con un estado HTTP no exitoso. El XML no fue validado.');
        }

        return $this->procesarRespuesta($respuesta, $nombreArchivo);
    }

    /** @return array{string,string,string} */
    private function identificarDocumento(string $xml, string $rucPrueba): array
    {
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            throw ValidationException::withMessages(['archivo_xml' => 'El XML no puede contener DTD ni entidades externas.']);
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->resolveExternals = false;
        $dom->substituteEntities = false;
        $erroresPrevios = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS) || $dom->doctype !== null || $dom->documentElement === null) {
                throw ValidationException::withMessages(['archivo_xml' => 'El XML no se pudo analizar de forma segura.']);
            }

            $xpath = new DOMXPath($dom);
            $raiz = $dom->documentElement->localName;
            $nodoId = $xpath->query('/*[local-name()="'.$raiz.'"]/*[local-name()="ID"]')?->item(0);
            $nodoRuc = $xpath->query('//*[local-name()="AccountingSupplierParty"]//*[local-name()="PartyIdentification"]/*[local-name()="ID"]')?->item(0);

            if ($nodoRuc === null || trim($nodoRuc->textContent) !== $rucPrueba) {
                throw ValidationException::withMessages(['archivo_xml' => 'El emisor XML no coincide con el RUC ficticio autorizado para SUNAT Beta.']);
            }

            $id = trim((string) $nodoId?->textContent);
            if (preg_match('/\A([A-Z0-9]{1,4})-([0-9]{1,8})\z/', $id, $coincidencias) !== 1) {
                throw ValidationException::withMessages(['archivo_xml' => 'El ID del comprobante debe tener formato serie-correlativo para crear el archivo de prueba.']);
            }

            $tipo = match ($raiz) {
                'Invoice' => $this->tipoInvoice($xpath),
                'CreditNote' => '07',
                'DebitNote' => '08',
                default => null,
            };
            if ($tipo === null) {
                throw ValidationException::withMessages(['archivo_xml' => 'SUNAT Beta solo admite Invoice, CreditNote y DebitNote en esta validación.']);
            }

            return [$tipo, $coincidencias[1], $coincidencias[2]];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresPrevios);
        }
    }

    private function tipoInvoice(DOMXPath $xpath): ?string
    {
        $codigo = trim((string) $xpath->query('//*[local-name()="InvoiceTypeCode"]')?->item(0)?->textContent);

        return in_array($codigo, ['01', '03'], true) ? $codigo : null;
    }

    private function comprimirXml(string $xml, string $nombreArchivo): string
    {
        $rutaTemporal = tempnam(sys_get_temp_dir(), 'camdix-cpe-beta-');
        if ($rutaTemporal === false) {
            throw new RuntimeException('No se pudo crear un archivo temporal para el envío de prueba.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($rutaTemporal, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo comprimir el XML para SUNAT Beta.');
            }

            $zip->addFromString(str_replace('.zip', '.xml', $nombreArchivo), $xml);
            $zip->close();
            $contenido = file_get_contents($rutaTemporal);
            if (! is_string($contenido) || $contenido === '') {
                throw new RuntimeException('No se pudo leer el paquete temporal de prueba.');
            }

            return $contenido;
        } finally {
            @unlink($rutaTemporal);
        }
    }

    private function solicitudSoap(string $nombreArchivo, string $contenidoZip, string $rucPrueba): string
    {
        $nombreEscapado = htmlspecialchars($nombreArchivo, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $usuarioEscapado = htmlspecialchars($rucPrueba.'MODDATOS', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $passwordEscapado = htmlspecialchars((string) config('cpe_prueba.beta.password_prueba', 'MODDATOS'), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" '
            .'xmlns:ser="http://service.sunat.gob.pe" '
            .'xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">'
            .'<soapenv:Header><wsse:Security><wsse:UsernameToken><wsse:Username>'.$usuarioEscapado.'</wsse:Username>'
            .'<wsse:Password>'.$passwordEscapado.'</wsse:Password></wsse:UsernameToken></wsse:Security></soapenv:Header>'
            .'<soapenv:Body><ser:sendBill><fileName>'.$nombreEscapado.'</fileName><contentFile>'.$contenidoZip.'</contentFile>'
            .'</ser:sendBill></soapenv:Body></soapenv:Envelope>';
    }

    private function procesarRespuesta(Response $respuesta, string $nombreArchivo): array
    {
        $cuerpo = $respuesta->body();
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->resolveExternals = false;
        $dom->substituteEntities = false;
        $erroresPrevios = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            if (! $dom->loadXML($cuerpo, LIBXML_NONET | LIBXML_NOBLANKS) || $dom->doctype !== null) {
                throw new CpeBetaSunatNoDisponibleException('La respuesta de SUNAT Beta no se pudo leer de forma segura.');
            }

            $xpath = new DOMXPath($dom);
            $falloSoap = trim((string) $xpath->query('//*[local-name()="Fault"]/*[local-name()="faultstring"]')?->item(0)?->textContent);
            if ($falloSoap !== '') {
                throw new CpeBetaSunatNoDisponibleException('SUNAT Beta rechazó la solicitud de prueba: '.mb_substr($falloSoap, 0, 240));
            }

            $respuestaBase64 = trim((string) $xpath->query('//*[local-name()="sendBillResponse"]/*[local-name()="applicationResponse"]')?->item(0)?->textContent);
            $zip = base64_decode($respuestaBase64, true);
            if ($zip === false || $zip === '') {
                throw new CpeBetaSunatNoDisponibleException('SUNAT Beta no devolvió un paquete de respuesta reconocible.');
            }

            [$codigo, $descripcion] = $this->leerRespuestaZip($zip);

            return [
                'modo' => 'sunat_beta_estructural',
                'es_prueba_beta' => true,
                'emision_fiscal_habilitada' => false,
                'xml_persistido' => false,
                'cdr_fiscal' => false,
                'nombre_archivo' => $nombreArchivo,
                'codigo_respuesta' => $codigo,
                'descripcion' => $descripcion,
                'resultado' => $codigo === '0' ? 'aceptado_en_beta' : 'no_aceptado_en_beta',
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresPrevios);
        }
    }

    /** @return array{string,string} */
    private function leerRespuestaZip(string $contenido): array
    {
        $rutaTemporal = tempnam(sys_get_temp_dir(), 'camdix-cpe-beta-respuesta-');
        if ($rutaTemporal === false) {
            throw new CpeBetaSunatNoDisponibleException('No se pudo revisar la respuesta temporal de SUNAT Beta.');
        }

        try {
            if (file_put_contents($rutaTemporal, $contenido) === false) {
                throw new CpeBetaSunatNoDisponibleException('No se pudo revisar el paquete de respuesta de SUNAT Beta.');
            }

            $zip = new ZipArchive;
            if ($zip->open($rutaTemporal) !== true) {
                throw new CpeBetaSunatNoDisponibleException('SUNAT Beta devolvió una respuesta comprimida no reconocida.');
            }

            try {
                $xml = null;
                for ($indice = 0; $indice < $zip->numFiles; $indice++) {
                    if (str_ends_with(strtolower((string) $zip->getNameIndex($indice)), '.xml')) {
                        $xml = $zip->getFromIndex($indice);
                        break;
                    }
                }
            } finally {
                $zip->close();
            }

            if (! is_string($xml) || $xml === '') {
                throw new CpeBetaSunatNoDisponibleException('SUNAT Beta no incluyó XML de respuesta dentro del paquete.');
            }

            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;
            if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS) || $dom->doctype !== null) {
                throw new CpeBetaSunatNoDisponibleException('El XML de respuesta de SUNAT Beta no es seguro o válido.');
            }

            $xpath = new DOMXPath($dom);
            $codigo = trim((string) $xpath->query('//*[local-name()="DocumentResponse"]/*[local-name()="Response"]/*[local-name()="ResponseCode"]')?->item(0)?->textContent);
            $descripcion = trim((string) $xpath->query('//*[local-name()="DocumentResponse"]/*[local-name()="Response"]/*[local-name()="Description"]')?->item(0)?->textContent);
            if ($codigo === '') {
                throw new CpeBetaSunatNoDisponibleException('La respuesta no contiene un código de validación Beta identificable.');
            }

            return [$codigo, mb_substr($descripcion, 0, 1000)];
        } finally {
            @unlink($rutaTemporal);
        }
    }
}
