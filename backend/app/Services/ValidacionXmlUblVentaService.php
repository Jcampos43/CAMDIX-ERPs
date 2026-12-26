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

    /** @var array<string, string> */
    private const UBL_NAMESPACES = [
        'Invoice' => self::UBL_INVOICE_NAMESPACE,
        'CreditNote' => 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2',
        'DebitNote' => 'urn:oasis:names:specification:ubl:schema:xsd:DebitNote-2',
    ];

    /** @var array<string, array{path:string,sha256:string}> */
    private const OASIS_ROOT_SCHEMAS = [
        'CreditNote' => [
            'path' => 'maindoc/UBL-CreditNote-2.1.xsd',
            'sha256' => 'a54651b1225052f811bf2ba01346f13f2454e7cc3e0be290c91dd680dc7b7b1a',
        ],
        'DebitNote' => [
            'path' => 'maindoc/UBL-DebitNote-2.1.xsd',
            'sha256' => '295d142102a2a0cd8b223a79b8314c0fe1b55055478221dd2f0ed7603fecf920',
        ],
    ];

    private const MAX_XML_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly ?string $directorioEsquemas = null,
        private readonly ?string $directorioEsquemasOasis = null,
    ) {}

    /**
     * Validate only the local UBL 2.1 XSD structure. Invoice uses the pinned
     * SUNAT SFS asset; CreditNote and DebitNote use the pinned OASIS schemas.
     * The upload stays in memory; no fiscal state or financial record changes.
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
            ]], 'No identificado');
        }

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
                return $this->resultado($documento, false, $this->hallazgosLibxml('xml_malformado', 'UBL'), 'No identificado');
            }

            $raiz = $dominio->documentElement;
            $tipoDocumento = $raiz->localName;
            if (! isset(self::UBL_NAMESPACES[$tipoDocumento]) || $raiz->namespaceURI !== self::UBL_NAMESPACES[$tipoDocumento]) {
                return $this->resultado($documento, false, [[
                    'codigo' => 'raiz_ubl_no_admitida',
                    'mensaje' => 'Solo se admiten las raíces Invoice, CreditNote o DebitNote con su espacio de nombres UBL 2.1 correspondiente.',
                    'linea' => null,
                    'columna' => null,
                ]], in_array($tipoDocumento, ['Invoice', 'CreditNote', 'DebitNote'], true) ? $tipoDocumento : 'No admitido');
            }

            $esquema = $this->rutaEsquemaConfiable($tipoDocumento);
            libxml_clear_errors();
            $valido = $dominio->schemaValidate($esquema, LIBXML_NONET);
            $hallazgos = $valido ? [] : $this->hallazgosLibxml('estructura_xsd_invalida', $tipoDocumento);

            return $this->resultado($documento, $valido, $hallazgos, $tipoDocumento);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresInternosPrevios);
        }
    }

    private function rutaEsquemaConfiable(string $tipoDocumento): string
    {
        if ($tipoDocumento !== 'Invoice') {
            return $this->rutaEsquemaOasisConfiable($tipoDocumento);
        }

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

    private function rutaEsquemaOasisConfiable(string $tipoDocumento): string
    {
        $directorio = $this->directorioEsquemasOasis ?? resource_path('ubl21/oasis');
        $rutaManifiesto = $directorio.DIRECTORY_SEPARATOR.'manifest.json';
        $contenido = file_get_contents($rutaManifiesto);
        abort_unless(is_string($contenido), 503, 'El manifiesto UBL 2.1 local no está disponible.');
        $manifiesto = json_decode($contenido, true);
        abort_unless(is_array($manifiesto)
            && ($manifiesto['ubl_version'] ?? null) === '2.1'
            && ($manifiesto['source']['publisher'] ?? null) === 'OASIS'
            && ($manifiesto['source']['normative_specification'] ?? null) === 'https://docs.oasis-open.org/ubl/os-UBL-2.1/UBL-2.1.html'
            && is_array($manifiesto['root_schemas'] ?? null)
            && is_array($manifiesto['schema_files'] ?? null)
            && count($manifiesto['schema_files']) === 15,
            503,
            'El manifiesto de los XSD UBL 2.1 de OASIS no coincide con la versión esperada.');

        $schema = $manifiesto['root_schemas'][$tipoDocumento] ?? null;
        $raizEsperada = self::OASIS_ROOT_SCHEMAS[$tipoDocumento] ?? null;
        abort_unless(is_array($schema)
            && is_array($raizEsperada)
            && ($schema['path'] ?? null) === $raizEsperada['path']
            && is_string($schema['sha256'] ?? null)
            && hash_equals($raizEsperada['sha256'], strtolower($schema['sha256']))
            && is_string($schema['path'] ?? null)
            && preg_match('~\Amaindoc/[A-Za-z0-9_.-]+\.xsd\z~', $schema['path']) === 1
            && is_string($schema['sha256'] ?? null)
            && preg_match('/\A[a-f0-9]{64}\z/i', $schema['sha256']) === 1,
            503,
            'El esquema UBL 2.1 solicitado no está disponible en el manifiesto.');

        $rutasPermitidas = [];
        foreach ($manifiesto['schema_files'] as $asset) {
            $relativa = $asset['path'] ?? null;
            $hashEsperado = $asset['sha256'] ?? null;
            if (! is_string($relativa)
                || preg_match('~\A(?:common|maindoc)/[A-Za-z0-9_.-]+\.xsd\z~', $relativa) !== 1
                || ! is_string($hashEsperado)
                || preg_match('/\A[a-f0-9]{64}\z/i', $hashEsperado) !== 1) {
                abort(503, 'El manifiesto UBL 2.1 contiene una ruta o checksum inválido.');
            }

            $ruta = $directorio.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativa);
            $hashActual = is_file($ruta) ? hash_file('sha256', $ruta) : false;
            abort_unless(is_string($hashActual) && hash_equals(strtolower($hashEsperado), $hashActual),
                503,
                'Un archivo del esquema UBL 2.1 falta o no coincide con su checksum.');
            $rutasPermitidas[$relativa] = true;
        }

        abort_unless(isset($rutasPermitidas[$schema['path']]), 503, 'El esquema raíz UBL 2.1 no está en el manifiesto.');
        $rutaRaiz = $directorio.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $schema['path']);
        $hashRaiz = hash_file('sha256', $rutaRaiz);
        abort_unless(is_string($hashRaiz) && hash_equals(strtolower($schema['sha256']), $hashRaiz), 503, 'El checksum del esquema raíz UBL 2.1 no coincide.');

        return $rutaRaiz;
    }

    /** @return list<array{codigo:string,mensaje:string,linea:?int,columna:?int}> */
    private function hallazgosLibxml(string $codigo, string $tipoDocumento): array
    {
        $errores = libxml_get_errors();
        if ($errores === []) {
            return [[
                'codigo' => $codigo,
                'mensaje' => 'El XML no pudo analizarse con la estructura UBL 2.1 declarada.',
                'linea' => null,
                'columna' => null,
            ]];
        }

        return array_map(fn (\LibXMLError $error): array => [
            'codigo' => $codigo,
            'mensaje' => 'El XML no coincide con la estructura UBL '.$tipoDocumento.' 2.1.',
            'linea' => $error->line > 0 ? $error->line : null,
            'columna' => $error->column > 0 ? $error->column : null,
        ], array_slice($errores, 0, 100));
    }

    /** @param list<array{codigo:string,mensaje:string,linea:?int,columna:?int}> $hallazgos */
    private function resultado(DocumentoFinancieroVenta $documento, bool $valido, array $hallazgos, string $tipoDocumento = 'No identificado'): array
    {
        return [
            'valido' => $valido,
            'tipo_documento' => $tipoDocumento,
            'esquema' => match ($tipoDocumento) {
                'Invoice' => 'UBL 2.1 Invoice · esquema local del paquete SUNAT SFS 2.8',
                'CreditNote', 'DebitNote' => 'UBL 2.1 '.$tipoDocumento.' · XSD normativo local OASIS',
                default => 'UBL 2.1 · no se identificó un esquema admitido',
            },
            'emision_fiscal_habilitada' => false,
            'xml_persistido' => false,
            'documento_financiero_id' => (int) $documento->getKey(),
            'hallazgos' => $hallazgos,
        ];
    }
}
