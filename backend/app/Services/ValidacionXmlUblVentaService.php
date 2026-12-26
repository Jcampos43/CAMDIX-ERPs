<?php

namespace App\Services;

use App\Models\DocumentoFinancieroVenta;
use App\Models\Empresa;
use DOMDocument;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class ValidacionXmlUblVentaService
{
    private const ARCHIVE_SHA256 = '21B4B1E25E20C976021191BA332A3DA9723967597DFA1ACD7C628F0C97F9975D';

    private const ROOT_XSD = 'maindoc/UBL-Invoice-2.1.xsd';

    private const UBL_INVOICE_NAMESPACE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

    private const MAX_XML_BYTES = 5 * 1024 * 1024;

    public function __construct(private readonly ?string $directorioEsquemas = null) {}

    /**
     * Validate only the local UBL Invoice 2.1 XML structure. The upload stays in
     * memory; no fiscal state or financial record is created or changed.
     *
     * @return array{valido:bool,tipo_documento:string,esquema:string,emision_fiscal_habilitada:false,xml_persistido:false,documento_financiero_id:int,hallazgos:list<array{codigo:string,mensaje:string,linea:?int,columna:?int}>}
     */
    public function validar(Empresa $empresa, DocumentoFinancieroVenta $documento, UploadedFile $archivo): array
    {
        abort_unless((int) $documento->empresa_id === (int) $empresa->getKey(), 404);

        $xml = file_get_contents($archivo->getRealPath());
        if (! is_string($xml)) {
            throw new RuntimeException('No se pudo leer el XML cargado.');
        }
        if (strlen($xml) > self::MAX_XML_BYTES) {
            abort(413, 'El XML supera el tamaño máximo permitido de 5 MB.');
        }

        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            return $this->resultado($documento, false, [[
                'codigo' => 'declaracion_dtd_no_permitida',
                'mensaje' => 'El XML contiene una declaración DTD o ENTITY. No se permite validar documentos con entidades externas.',
                'linea' => null,
                'columna' => null,
            ]]);
        }

        $esquema = $this->rutaEsquemaConfiable();
        $dominio = new DOMDocument('1.0', 'UTF-8');
        $dominio->preserveWhiteSpace = false;
        $dominio->resolveExternals = false;
        $dominio->substituteEntities = false;
        $dominio->validateOnParse = false;

        $erroresInternosPrevios = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $cargado = $dominio->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
            if (! $cargado || $dominio->doctype !== null || $dominio->documentElement === null) {
                return $this->resultado($documento, false, $this->hallazgosLibxml('xml_malformado'));
            }

            $raiz = $dominio->documentElement;
            if ($raiz->localName !== 'Invoice' || $raiz->namespaceURI !== self::UBL_INVOICE_NAMESPACE) {
                return $this->resultado($documento, false, [[
                    'codigo' => 'raiz_ubl_no_admitida',
                    'mensaje' => 'Para este documento financiero solo se admite la raíz Invoice del espacio de nombres UBL 2.1.',
                    'linea' => null,
                    'columna' => null,
                ]]);
            }

            libxml_clear_errors();
            $valido = $dominio->schemaValidate($esquema, LIBXML_NONET);
            $hallazgos = $valido ? [] : $this->hallazgosLibxml('estructura_xsd_invalida');

            return $this->resultado($documento, $valido, $hallazgos);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresInternosPrevios);
        }
    }

    private function rutaEsquemaConfiable(): string
    {
        $directorio = $this->directorioEsquemas ?? resource_path('sunat/ubl21');
        $rutaManifiesto = $directorio.DIRECTORY_SEPARATOR.'manifest.json';
        $contenido = file_get_contents($rutaManifiesto);
        abort_unless(is_string($contenido), 503, 'El manifiesto del XSD UBL local no está disponible.');
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        $manifiesto = json_decode($contenido, true);
        abort_unless(is_array($manifiesto)
            && ($manifiesto['ubl_version'] ?? null) === '2.1'
            && ($manifiesto['document_type'] ?? null) === 'Invoice'
            && ($manifiesto['source_archive']['sha256'] ?? null) === self::ARCHIVE_SHA256
            && ($manifiesto['root_schema'] ?? null) === self::ROOT_XSD
            && is_array($manifiesto['schema_files'] ?? null)
            && count($manifiesto['schema_files']) === 14,
            503,
            'El manifiesto del XSD UBL local no coincide con el paquete SUNAT esperado.');

        $rutasPermitidas = [];
        foreach ($manifiesto['schema_files'] as $asset) {
            $relativa = $asset['path'] ?? null;
            $hashEsperado = $asset['sha256'] ?? null;
            if (! is_string($relativa)
                || preg_match('~\A(?:common|maindoc)/[A-Za-z0-9_.-]+\.xsd\z~', $relativa) !== 1
                || ! is_string($hashEsperado)
                || preg_match('/\A[a-f0-9]{64}\z/i', $hashEsperado) !== 1) {
                abort(503, 'El manifiesto del XSD UBL local contiene una ruta o checksum inválido.');
            }

            $ruta = $directorio.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativa);
            $hashActual = is_file($ruta) ? hash_file('sha256', $ruta) : false;
            abort_unless(is_string($hashActual) && hash_equals(strtolower($hashEsperado), $hashActual),
                503,
                'Un archivo del XSD UBL local falta o no coincide con su checksum.');
            $rutasPermitidas[$relativa] = true;
        }

        abort_unless(isset($rutasPermitidas[self::ROOT_XSD]), 503, 'El XSD local de Invoice UBL 2.1 no está en el manifiesto.');

        return $directorio.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, self::ROOT_XSD);
    }

    /** @return list<array{codigo:string,mensaje:string,linea:?int,columna:?int}> */
    private function hallazgosLibxml(string $codigo): array
    {
        $errores = libxml_get_errors();
        if ($errores === []) {
            return [[
                'codigo' => $codigo,
                'mensaje' => 'El XML no pudo analizarse con la estructura UBL Invoice 2.1.',
                'linea' => null,
                'columna' => null,
            ]];
        }

        return array_map(fn (\LibXMLError $error): array => [
            'codigo' => $codigo,
            'mensaje' => 'El XML no coincide con la estructura UBL Invoice 2.1.',
            'linea' => $error->line > 0 ? $error->line : null,
            'columna' => $error->column > 0 ? $error->column : null,
        ], array_slice($errores, 0, 100));
    }

    /** @param list<array{codigo:string,mensaje:string,linea:?int,columna:?int}> $hallazgos */
    private function resultado(DocumentoFinancieroVenta $documento, bool $valido, array $hallazgos): array
    {
        return [
            'valido' => $valido,
            'tipo_documento' => 'Invoice',
            'esquema' => 'UBL 2.1 Invoice · esquema local del paquete SUNAT SFS 2.8',
            'emision_fiscal_habilitada' => false,
            'xml_persistido' => false,
            'documento_financiero_id' => (int) $documento->getKey(),
            'hallazgos' => $hallazgos,
        ];
    }
}
