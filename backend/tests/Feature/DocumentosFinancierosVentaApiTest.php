<?php

namespace Tests\Feature;

use App\Jobs\ProcesarIntentoSimulacionElectronicaDePrueba;
use App\Models\DocumentoFinancieroVenta;
use App\Models\Empresa;
use App\Models\PedidoVenta;
use App\Models\Producto;
use App\Models\SimulacionDocumentoElectronico;
use App\Models\User;
use App\Services\FacturacionElectronica\AdaptadorElectronicoDePrueba;
use App\Services\FacturacionElectronica\CpePruebaLocalGuard;
use App\Services\FacturacionElectronica\ProcesadorRespuestaElectronicaDePruebaService;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\ValidacionXmlUblVentaService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DocumentosFinancierosVentaApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 96000000000;

    private PermissionRegistrar $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_validacion_local_acepta_invoice_ubl_y_no_persiste_xml_ni_habilita_emision(): void
    {
        [$empresa, $token, $documento] = $this->prepararDocumentoXml();
        $documentosAntes = DB::table('documentos_financieros_venta')->count();
        $cuentasAntes = DB::table('cuentas_por_cobrar')->count();
        $cuotasAntes = DB::table('cuentas_por_cobrar_cuotas')->count();

        $respuesta = $this->subirXml($token, (int) $documento->getKey(), $this->invoiceUblMinima())
            ->assertOk()
            ->assertJsonPath('validacion_estructural.valido', true)
            ->assertJsonPath('validacion_estructural.tipo_documento', 'Invoice')
            ->assertJsonPath('validacion_estructural.emision_fiscal_habilitada', false)
            ->assertJsonPath('validacion_estructural.xml_persistido', false)
            ->assertJsonPath('validacion_estructural.documento_financiero_id', $documento->getKey());

        $this->assertSame([], $respuesta->json('validacion_estructural.hallazgos'));
        $this->assertSame($documentosAntes, DB::table('documentos_financieros_venta')->count());
        $this->assertSame($cuentasAntes, DB::table('cuentas_por_cobrar')->count());
        $this->assertSame($cuotasAntes, DB::table('cuentas_por_cobrar_cuotas')->count());
        $this->assertSame((int) $empresa->getKey(), (int) $documento->empresa_id);
    }

    public function test_sunat_beta_oficial_devuelve_resultado_de_prueba_sin_persistir_xml_ni_habilitar_emision(): void
    {
        [$empresa, $token, $documento] = $this->prepararDocumentoXml('BETA');
        $rucPrueba = '20100066603';
        config()->set('cpe_prueba.beta.habilitada', true);
        config()->set('cpe_prueba.beta.empresas_permitidas', [(int) $empresa->getKey()]);
        config()->set('cpe_prueba.beta.ruc_emisor_prueba', $rucPrueba);
        Http::fake([
            'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService' => Http::response($this->respuestaBetaConCdr('0', 'Prueba recibida.')),
        ]);

        $respuesta = $this->solicitudConToken($token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/documentos-financieros-venta/'.$documento->getKey().'/validacion-sunat-beta', [
                'archivo_xml' => UploadedFile::fake()->createWithContent('invoice.xml', $this->invoiceBetaConRuc($rucPrueba)),
            ])
            ->assertOk()
            ->assertJsonPath('validacion_beta.modo', 'sunat_beta_estructural')
            ->assertJsonPath('validacion_beta.es_prueba_beta', true)
            ->assertJsonPath('validacion_beta.emision_fiscal_habilitada', false)
            ->assertJsonPath('validacion_beta.xml_persistido', false)
            ->assertJsonPath('validacion_beta.cdr_fiscal', false)
            ->assertJsonPath('validacion_beta.codigo_respuesta', '0')
            ->assertJsonPath('validacion_beta.resultado', 'aceptado_en_beta');

        $this->assertSame('20100066603-01-F001-1.zip', $respuesta->json('validacion_beta.nombre_archivo'));
        Http::assertSent(fn (HttpRequest $solicitud): bool => $solicitud->method() === 'POST'
            && $solicitud->url() === 'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService'
            && str_contains($solicitud->body(), '<wsse:Username>20100066603MODDATOS</wsse:Username>')
            && str_contains($solicitud->body(), '<wsse:Password>MODDATOS</wsse:Password>')
            && str_contains($solicitud->body(), '<fileName>20100066603-01-F001-1.zip</fileName>'));
        $this->assertDatabaseCount('documentos_financieros_venta', 1);
        $this->assertDatabaseCount('simulaciones_documentos_electronicos', 0);
    }

    public function test_sunat_beta_solo_acepta_xml_con_ruc_de_prueba_autorizado_y_no_contacta_produccion(): void
    {
        [$empresa, $token, $documento] = $this->prepararDocumentoXml('BETA-RUC');
        config()->set('cpe_prueba.beta.habilitada', true);
        config()->set('cpe_prueba.beta.empresas_permitidas', [(int) $empresa->getKey()]);
        config()->set('cpe_prueba.beta.ruc_emisor_prueba', '20100066603');
        Http::fake();

        $this->solicitudConToken($token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/documentos-financieros-venta/'.$documento->getKey().'/validacion-sunat-beta', [
                'archivo_xml' => UploadedFile::fake()->createWithContent('invoice.xml', $this->invoiceBetaConRuc('20111111111')),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('archivo_xml');

        Http::assertNothingSent();
    }

    public function test_validacion_sunat_beta_permanece_cerrada_por_defecto(): void
    {
        [$empresa, $token, $documento] = $this->prepararDocumentoXml('BETA-CERRADO');
        config()->set('cpe_prueba.beta.habilitada', false);
        config()->set('cpe_prueba.beta.empresas_permitidas', [(int) $empresa->getKey()]);
        config()->set('cpe_prueba.beta.ruc_emisor_prueba', '20100066603');
        Http::fake();

        $this->solicitudConToken($token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/documentos-financieros-venta/'.$documento->getKey().'/validacion-sunat-beta', [
                'archivo_xml' => UploadedFile::fake()->createWithContent('invoice.xml', $this->invoiceBetaConRuc('20100066603')),
            ])
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_validacion_local_acepta_credit_note_y_debit_note_ubl_21_con_xsd_oasis(): void
    {
        [, $token, $documento] = $this->prepararDocumentoXml();

        foreach ([
            ['CreditNote', $this->creditNoteUblMinima()],
            ['DebitNote', $this->debitNoteUblMinima()],
        ] as [$tipo, $xml]) {
            $respuesta = $this->subirXml($token, (int) $documento->getKey(), $xml)
                ->assertOk()
                ->assertJsonPath('validacion_estructural.valido', true)
                ->assertJsonPath('validacion_estructural.tipo_documento', $tipo)
                ->assertJsonPath('validacion_estructural.emision_fiscal_habilitada', false)
                ->assertJsonPath('validacion_estructural.xml_persistido', false)
                ->assertJsonPath('validacion_estructural.esquema', 'UBL 2.1 '.$tipo.' · XSD normativo local OASIS');

            $this->assertSame([], $respuesta->json('validacion_estructural.hallazgos'));
        }

        $this->assertDatabaseCount('documentos_financieros_venta', 1);
    }

    public function test_validacion_ubl_21_rechaza_credit_note_y_debit_note_incompletas(): void
    {
        [, $token, $documento] = $this->prepararDocumentoXml();

        foreach ([
            ['CreditNote', '<CreditNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2"/>'],
            ['DebitNote', '<DebitNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:DebitNote-2"/>'],
        ] as [$tipo, $xml]) {
            $this->subirXml($token, (int) $documento->getKey(), $xml)
                ->assertOk()
                ->assertJsonPath('validacion_estructural.valido', false)
                ->assertJsonPath('validacion_estructural.tipo_documento', $tipo)
                ->assertJsonPath('validacion_estructural.hallazgos.0.codigo', 'estructura_xsd_invalida')
                ->assertJsonPath('validacion_estructural.emision_fiscal_habilitada', false);
        }
    }

    public function test_validacion_oasis_falla_cerrado_si_una_dependencia_xsd_no_coincide(): void
    {
        [, $token, $documento] = $this->prepararDocumentoXml();
        $directorioTemporal = storage_path('framework/testing/ubl21-oasis-'.Str::uuid());
        $this->assertTrue(File::copyDirectory(resource_path('ubl21/oasis'), $directorioTemporal));

        try {
            $ruta = $directorioTemporal.DIRECTORY_SEPARATOR.'common'.DIRECTORY_SEPARATOR.'UBL-CommonBasicComponents-2.1.xsd';
            $original = file_get_contents($ruta);
            $this->assertIsString($original);
            $this->assertNotFalse(file_put_contents($ruta, $original."\n<!-- checksum test -->\n"));
            $this->app->instance(ValidacionXmlUblVentaService::class, new ValidacionXmlUblVentaService(null, $directorioTemporal));

            $this->subirXml($token, (int) $documento->getKey(), $this->creditNoteUblMinima())
                ->assertServiceUnavailable();
        } finally {
            File::deleteDirectory($directorioTemporal);
        }
    }

    public function test_validacion_local_reporta_xml_malformado_raiz_invalida_y_rechaza_doctype_xxe(): void
    {
        [, $token, $documento] = $this->prepararDocumentoXml();
        $urlId = (int) $documento->getKey();

        $this->subirXml($token, $urlId, '<Invoice><cbc:ID>F001-1</Invoice>')
            ->assertOk()
            ->assertJsonPath('validacion_estructural.valido', false)
            ->assertJsonFragment(['codigo' => 'xml_malformado']);

        $this->subirXml($token, $urlId, '<Invoice xmlns="urn:incorrecto"><ID>F001-1</ID></Invoice>')
            ->assertOk()
            ->assertJsonPath('validacion_estructural.valido', false)
            ->assertJsonFragment(['codigo' => 'raiz_ubl_no_admitida']);

        $xxe = '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY xxe SYSTEM "file:///C:/Windows/win.ini">]><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><cbc:ID>&xxe;</cbc:ID></Invoice>';
        $this->subirXml($token, $urlId, $xxe)
            ->assertOk()
            ->assertJsonPath('validacion_estructural.valido', false)
            ->assertJsonFragment(['codigo' => 'declaracion_dtd_no_permitida'])
            ->assertDontSee('for 16-bit app support');
    }

    public function test_validacion_local_rechaza_archivos_superiores_a_cinco_megabytes_antes_de_analizar(): void
    {
        [, $token, $documento] = $this->prepararDocumentoXml();
        $archivo = UploadedFile::fake()->createWithContent('grande.xml', str_repeat('x', 5 * 1024 * 1024 + 1));

        $this->solicitudXml($token, (int) $documento->getKey(), $archivo)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['archivo_xml']);
    }

    public function test_validacion_local_falla_cerrado_si_un_xsd_local_no_coincide_con_su_checksum(): void
    {
        [, $token, $documento] = $this->prepararDocumentoXml();
        $directorioTemporal = storage_path('framework/testing/sunat-ubl21-'.Str::uuid());
        $this->assertTrue(File::copyDirectory(resource_path('sunat/ubl21'), $directorioTemporal));

        try {
            $ruta = $directorioTemporal.DIRECTORY_SEPARATOR.'common'.DIRECTORY_SEPARATOR.'UBL-CommonBasicComponents-2.1.xsd';
            $original = file_get_contents($ruta);
            $this->assertIsString($original);
            $this->assertNotFalse(file_put_contents($ruta, $original."\n<!-- test checksum mismatch -->\n"));
            $this->app->instance(ValidacionXmlUblVentaService::class, new ValidacionXmlUblVentaService($directorioTemporal));

            $this->subirXml($token, (int) $documento->getKey(), $this->invoiceUblMinima())
                ->assertServiceUnavailable();
        } finally {
            File::deleteDirectory($directorioTemporal);
        }
    }

    public function test_validacion_local_respeta_autenticacion_permiso_y_aislamiento_del_documento(): void
    {
        [$empresaA, $tokenA, $documentoA] = $this->prepararDocumentoXml();
        [$empresaB, $tokenB, $documentoB] = $this->prepararDocumentoXml('XML-OTRA');
        $archivo = UploadedFile::fake()->createWithContent('invoice.xml', $this->invoiceUblMinima());

        Auth::forgetGuards();
        $this->withHeader('Authorization', '')
            ->withHeader('Accept', 'application/json')
            ->post('/api/documentos-financieros-venta/'.$documentoA->getKey().'/preparacion-electronica/validar-xml', ['archivo_xml' => $archivo])
            ->assertUnauthorized();

        $this->solicitudXml($tokenA, (int) $documentoB->getKey(), UploadedFile::fake()->createWithContent('invoice.xml', $this->invoiceUblMinima()))
            ->assertNotFound();

        $usuario = User::factory()->create();
        $empresaA->usuarios()->attach($usuario->getKey(), ['rol' => 'consulta', 'activo' => true]);
        $tokenSinPermiso = $this->crearToken($usuario, $empresaA, 'xml-sin-permiso');
        $this->solicitudXml($tokenSinPermiso, (int) $documentoA->getKey(), UploadedFile::fake()->createWithContent('invoice.xml', $this->invoiceUblMinima()))
            ->assertForbidden();

        $this->assertSame((int) $empresaB->getKey(), (int) $documentoB->empresa_id);
        $this->assertNotSame((int) $empresaA->getKey(), (int) $empresaB->getKey());
        $this->assertDatabaseCount('documentos_financieros_venta', 2);
    }

    public function test_simulacion_electronica_guarda_solo_metadatos_sinteticos_y_no_guarda_xml_clave_ni_certificado(): void
    {
        Queue::fake();
        $this->assertTrue(Schema::hasTable(config('queue.connections.database.table', 'jobs')));
        config()->set('cpe_prueba.habilitada', true);
        [$empresa, $token, $documento] = $this->prepararDocumentoXml('SIM-META');
        $this->permitirEmpresaPrueba($empresa);
        $xml = '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID>SIM-META-1</ID></Invoice>';
        $claveIdempotencia = 'simulacion-cpe-metadatos-1';
        $ruta = '/api/documentos-financieros-venta/'.$documento->getKey().'/simulaciones-cpe-prueba';

        $respuesta = $this->solicitudConToken($token)
            ->withHeader('Accept', 'application/json')
            ->post($ruta, [
                'clave_idempotencia' => $claveIdempotencia,
                'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', $xml),
            ])
            ->assertOk()
            ->assertJsonPath('simulacion.es_simulacion', true)
            ->assertJsonPath('simulacion.emision_fiscal_habilitada', false)
            ->assertJsonPath('simulacion.cdr_fiscal', false)
            ->assertJsonPath('simulacion.estado', 'procesando_simulado')
            ->assertJsonPath('simulacion.version', 1)
            ->assertJsonPath('simulacion.intentos.0.numero_intento', 1)
            ->assertJsonMissing(['clave_idempotencia' => $claveIdempotencia]);

        $this->assertDatabaseCount('simulaciones_documentos_electronicos', 1);
        $this->assertDatabaseCount('intentos_simulacion_documentos_electronicos', 1);
        $simulacion = DB::table('simulaciones_documentos_electronicos')->first();
        $this->assertSame(hash('sha256', $xml), $simulacion->hash_entrada);
        $this->assertSame(hash('sha256', $claveIdempotencia), $simulacion->clave_idempotencia_hash);
        $this->assertNotSame($xml, $simulacion->hash_entrada);
        $this->assertTrue((bool) $simulacion->es_simulacion);

        $columnas = array_merge(
            Schema::getColumnListing('simulaciones_documentos_electronicos'),
            Schema::getColumnListing('intentos_simulacion_documentos_electronicos'),
        );
        foreach (['xml', 'archivo_xml', 'clave_privada', 'certificado_pem', 'firma_base64', 'cdr'] as $nombreProhibido) {
            $this->assertFalse(collect($columnas)->contains(fn (string $columna): bool => str_contains($columna, $nombreProhibido)));
        }
        $this->assertStringNotContainsString($xml, $respuesta->getContent());
        $this->assertStringNotContainsString($claveIdempotencia, $respuesta->getContent());

        $repetida = $this->solicitudConToken($token)->withHeader('Accept', 'application/json')->post($ruta, [
            'clave_idempotencia' => $claveIdempotencia,
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', $xml),
        ])->assertOk();
        $this->assertSame($respuesta->json('simulacion.id'), $repetida->json('simulacion.id'));
        $this->assertDatabaseCount('simulaciones_documentos_electronicos', 1);
        $this->assertDatabaseCount('intentos_simulacion_documentos_electronicos', 1);
        Queue::assertPushed(ProcesarIntentoSimulacionElectronicaDePrueba::class, 2);
        Queue::assertPushed(ProcesarIntentoSimulacionElectronicaDePrueba::class, fn (ProcesarIntentoSimulacionElectronicaDePrueba $trabajo): bool => $trabajo->afterCommit === true);

        foreach (Queue::pushed(ProcesarIntentoSimulacionElectronicaDePrueba::class) as $trabajo) {
            $this->ejecutarTrabajoCpe($trabajo);
        }
        $this->assertDatabaseHas('simulaciones_documentos_electronicos', [
            'id' => $respuesta->json('simulacion.id'),
            'estado' => 'aceptado_simulado',
            'cantidad_intentos' => 1,
        ]);
        $this->assertDatabaseHas('intentos_simulacion_documentos_electronicos', [
            'simulacion_documento_electronico_id' => $respuesta->json('simulacion.id'),
            'numero_intento' => 1,
            'estado' => 'aceptado_simulado',
        ]);
    }

    public function test_reintento_de_simulacion_es_idempotente_por_clave_y_usa_versiones_separadas(): void
    {
        Queue::fake();
        config()->set('cpe_prueba.habilitada', true);
        config()->set('cpe_prueba.secuencia_estados', ['reintento_simulado', 'aceptado_simulado']);
        [$empresa, $token, $documento] = $this->prepararDocumentoXml('SIM-RETRY');
        $this->permitirEmpresaPrueba($empresa);
        $ruta = '/api/documentos-financieros-venta/'.$documento->getKey().'/simulaciones-cpe-prueba';
        $xmlInicial = '<Invoice><ID>SIM-RETRY-1</ID></Invoice>';
        $primera = $this->solicitudConToken($token)->withHeader('Accept', 'application/json')->post($ruta, [
            'clave_idempotencia' => 'simulacion-cpe-reintento-1',
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', $xmlInicial),
        ])->assertOk()->assertJsonPath('simulacion.estado', 'procesando_simulado');
        $trabajos = Queue::pushed(ProcesarIntentoSimulacionElectronicaDePrueba::class)->values();
        $this->ejecutarTrabajoCpe($trabajos[0]);
        $simulacionId = $primera->json('simulacion.id');
        $rutaReintento = $ruta.'/'.$simulacionId.'/reintentar';
        $claveReintento = 'simulacion-cpe-retry-2';

        $this->solicitudConToken($token)
            ->getJson($ruta)
            ->assertOk()
            ->assertJsonPath('simulaciones.0.estado', 'reintento_simulado');

        $segundo = $this->solicitudConToken($token)->postJson($rutaReintento, [
            'clave_idempotencia' => $claveReintento,
        ])->assertOk()->assertJsonPath('simulacion.estado', 'procesando_simulado')
            ->assertJsonPath('simulacion.cantidad_intentos', 2);
        $trabajos = Queue::pushed(ProcesarIntentoSimulacionElectronicaDePrueba::class)->values();
        $this->ejecutarTrabajoCpe($trabajos[1]);
        $repetido = $this->solicitudConToken($token)->postJson($rutaReintento, [
            'clave_idempotencia' => $claveReintento,
        ])->assertOk()->assertJsonPath('simulacion.cantidad_intentos', 2);

        $this->assertSame('aceptado_simulado', $repetido->json('simulacion.estado'));

        $repeticionFinal = $this->solicitudConToken($token)->postJson($rutaReintento, [
            'clave_idempotencia' => $claveReintento,
        ])->assertOk();
        $this->assertSame($repetido->json('simulacion.intentos'), $repeticionFinal->json('simulacion.intentos'));
        Queue::assertPushed(ProcesarIntentoSimulacionElectronicaDePrueba::class, 2);
        $this->assertDatabaseCount('intentos_simulacion_documentos_electronicos', 2);

        $versionDos = $this->solicitudConToken($token)->post($ruta, [
            'clave_idempotencia' => 'simulacion-cpe-nueva-version',
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', '<Invoice><ID>SIM-RETRY-2</ID></Invoice>'),
        ])->assertOk()->assertJsonPath('simulacion.version', 2);
        $this->assertNotSame($simulacionId, $versionDos->json('simulacion.id'));
        $this->assertDatabaseCount('simulaciones_documentos_electronicos', 2);
    }

    public function test_simulacion_rechaza_clave_reutilizada_con_xml_distinto_y_no_cruza_empresas(): void
    {
        config()->set('cpe_prueba.habilitada', true);
        [$empresaA, $tokenA, $documentoA] = $this->prepararDocumentoXml('SIM-A');
        [$empresaB, , $documentoB] = $this->prepararDocumentoXml('SIM-B');
        $this->permitirEmpresaPrueba($empresaA);
        $rutaA = '/api/documentos-financieros-venta/'.$documentoA->getKey().'/simulaciones-cpe-prueba';
        $rutaB = '/api/documentos-financieros-venta/'.$documentoB->getKey().'/simulaciones-cpe-prueba';
        $clave = 'simulacion-cpe-tenant-a';

        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'clave_idempotencia' => $clave,
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', '<Invoice><ID>A</ID></Invoice>'),
        ])->assertOk();
        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'clave_idempotencia' => $clave,
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', '<Invoice><ID>OTRO</ID></Invoice>'),
        ])->assertConflict();
        $this->solicitudConToken($tokenA)->getJson($rutaB)->assertNotFound();
        $this->assertSame((int) $empresaA->getKey(), (int) DB::table('simulaciones_documentos_electronicos')->value('empresa_id'));
    }

    public function test_trabajo_cpe_revierte_actualizacion_parcial_y_registra_error_seguro(): void
    {
        Queue::fake();
        config()->set('cpe_prueba.habilitada', true);
        [$empresa, $token, $documento] = $this->prepararDocumentoXml('SIM-ROLLBACK');
        $this->permitirEmpresaPrueba($empresa);
        $ruta = '/api/documentos-financieros-venta/'.$documento->getKey().'/simulaciones-cpe-prueba';

        $respuesta = $this->solicitudConToken($token)->post($ruta, [
            'clave_idempotencia' => 'simulacion-cpe-rollback',
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', '<Invoice><ID>ROLLBACK</ID></Invoice>'),
        ])->assertOk()->assertJsonPath('simulacion.estado', 'procesando_simulado');
        $trabajo = Queue::pushed(ProcesarIntentoSimulacionElectronicaDePrueba::class)->first();
        $simulacionId = (int) $respuesta->json('simulacion.id');
        $error = new RuntimeException('Fallo controlado de persistencia en prueba.');

        Event::listen('eloquent.saving: '.SimulacionDocumentoElectronico::class, function (SimulacionDocumentoElectronico $simulacion) use ($simulacionId, $error): void {
            if ((int) $simulacion->getKey() === $simulacionId && $simulacion->estado === 'aceptado_simulado') {
                throw $error;
            }
        });

        try {
            $this->ejecutarTrabajoCpe($trabajo);
            $this->fail('El fallo simulado debía propagarse y revertir la transacción del trabajo.');
        } catch (RuntimeException $excepcion) {
            $this->assertSame($error, $excepcion);
        } finally {
            Event::forget('eloquent.saving: '.SimulacionDocumentoElectronico::class);
        }

        $this->assertDatabaseHas('simulaciones_documentos_electronicos', [
            'id' => $simulacionId,
            'estado' => 'procesando_simulado',
        ]);
        $this->assertDatabaseHas('intentos_simulacion_documentos_electronicos', [
            'simulacion_documento_electronico_id' => $simulacionId,
            'numero_intento' => 1,
            'estado' => 'pendiente_simulado',
        ]);

        $trabajo->failed($error);
        $this->assertDatabaseHas('simulaciones_documentos_electronicos', [
            'id' => $simulacionId,
            'estado' => 'error_simulado',
        ]);
        $this->assertDatabaseHas('intentos_simulacion_documentos_electronicos', [
            'simulacion_documento_electronico_id' => $simulacionId,
            'numero_intento' => 1,
            'estado' => 'error_simulado',
            'codigo_simulado' => 'ERROR_TRABAJO_PRUEBA',
        ]);
    }

    public function test_queue_worker_database_once_procesa_intento_cpe_en_sqlite(): void
    {
        $this->assertTrue(Schema::hasTable('jobs'));
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.connection', config('database.default'));
        config()->set('queue.connections.database.table', 'jobs');
        config()->set('cpe_prueba.habilitada', true);

        [$empresa, $token, $documento] = $this->prepararDocumentoXml('SIM-WORKER');
        $this->permitirEmpresaPrueba($empresa);
        $ruta = '/api/documentos-financieros-venta/'.$documento->getKey().'/simulaciones-cpe-prueba';
        $respuesta = $this->solicitudConToken($token)->post($ruta, [
            'clave_idempotencia' => 'simulacion-cpe-worker',
            'archivo_xml' => UploadedFile::fake()->createWithContent('prueba.xml', '<Invoice><ID>WORKER</ID></Invoice>'),
        ])->assertOk()->assertJsonPath('simulacion.estado', 'procesando_simulado');

        $simulacionId = (int) $respuesta->json('simulacion.id');
        $intento = DB::table('intentos_simulacion_documentos_electronicos')
            ->where('simulacion_documento_electronico_id', $simulacionId)
            ->firstOrFail();
        $this->assertDatabaseCount('jobs', 1);

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--once' => true,
            '--tries' => 1,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('simulaciones_documentos_electronicos', [
            'id' => $simulacionId,
            'estado' => 'aceptado_simulado',
        ]);
        $this->assertDatabaseHas('intentos_simulacion_documentos_electronicos', [
            'id' => $intento->id,
            'estado' => 'aceptado_simulado',
        ]);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_simulacion_cpe_permanece_apagada_si_no_se_habilita_el_flag(): void
    {
        config()->set('cpe_prueba.habilitada', false);
        [, $token, $documento] = $this->prepararDocumentoXml('SIM-OFF');

        $this->solicitudConToken($token)
            ->getJson('/api/documentos-financieros-venta/'.$documento->getKey().'/simulaciones-cpe-prueba')
            ->assertNotFound();
        $this->assertDatabaseCount('simulaciones_documentos_electronicos', 0);
    }

    public function test_simulacion_cpe_rechaza_empresas_que_no_estan_en_la_lista_explicita(): void
    {
        config()->set('cpe_prueba.habilitada', true);
        config()->set('cpe_prueba.empresas_permitidas', []);
        [, $token, $documento] = $this->prepararDocumentoXml('SIM-NO-ALLOWLIST');

        $this->solicitudConToken($token)
            ->getJson('/api/documentos-financieros-venta/'.$documento->getKey().'/simulaciones-cpe-prueba')
            ->assertNotFound();
        $this->assertDatabaseCount('simulaciones_documentos_electronicos', 0);
    }

    public function test_solo_confirmar_el_documento_financiero_crea_cxc_y_el_reintento_es_idempotente(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'CXC');
        $razonSocialEmisor = $empresa->razon_social;
        $razonSocialReceptor = $cliente->razon_social;
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '1']]);
        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-CXC');

        $this->assertDatabaseCount('documentos_financieros_venta', 0);
        $this->assertDatabaseCount('cuentas_por_cobrar', 0);

        $datos = $this->datosDocumento($pedido, 'venta-cxc-1');
        $respuesta = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $datos)
            ->assertCreated()
            ->assertJsonPath('documento.naturaleza', 'comercial_no_fiscal')
            ->assertJsonPath('documento.numero', 'DFV-000001')
            ->assertJsonPath('documento.cuenta_por_cobrar.cuotas.0.fecha_vencimiento', '2026-12-07');

        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $datos)
            ->assertOk()
            ->assertJsonPath('documento.id', $respuesta->json('documento.id'));

        $conflictoIdempotencia = $datos;
        $conflictoIdempotencia['fecha'] = '2026-12-08';
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $conflictoIdempotencia)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->assertDatabaseCount('documentos_financieros_venta', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar_cuotas', 1);

        $this->solicitudConToken($token)
            ->getJson('/api/documentos-financieros-venta/'.$respuesta->json('documento.id').'/preparacion-electronica')
            ->assertOk()
            ->assertJsonPath('preparacion.modo', 'solo_lectura')
            ->assertJsonPath('preparacion.emision_fiscal_habilitada', false)
            ->assertJsonPath('preparacion.simulacion_prueba_habilitada', false)
            ->assertJsonPath('preparacion.estandar_referencial', 'UBL 2.1')
            ->assertJsonPath('preparacion.fuente_financiera.cuenta_por_cobrar_id', $respuesta->json('documento.cuenta_por_cobrar.id'))
            ->assertJsonPath('preparacion.fuente_financiera.naturaleza', 'comercial_no_fiscal')
            ->assertJsonPath('preparacion.emisor.razon_social', $razonSocialEmisor)
            ->assertJsonPath('preparacion.receptor.razon_social', $razonSocialReceptor)
            ->assertJsonPath('preparacion.lineas.0.unidad_codigo_sunat', 'NIU')
            ->assertJsonMissing(['codigo' => 'identidades_sin_snapshot_fiscal'])
            ->assertJsonMissing(['codigo' => 'unidad_sunat_sin_snapshot'])
            ->assertJsonFragment(['codigo' => 'catalogo_unidades_sunat_no_verificado'])
            ->assertJsonFragment(['codigo' => 'reglas_cpe_2027_pendientes_de_validacion']);

        $empresa->forceFill(['razon_social' => 'Emisor modificado después'])->save();
        $cliente->forceFill(['razon_social' => 'Receptor modificado después'])->save();
        $producto->unidadMedida()->firstOrFail()->forceFill(['codigo_sunat' => 'KGM'])->save();

        $this->solicitudConToken($token)
            ->getJson('/api/documentos-financieros-venta/'.$respuesta->json('documento.id').'/preparacion-electronica')
            ->assertOk()
            ->assertJsonPath('preparacion.emisor.razon_social', $razonSocialEmisor)
            ->assertJsonPath('preparacion.receptor.razon_social', $razonSocialReceptor)
            ->assertJsonPath('preparacion.lineas.0.unidad_codigo_sunat', 'NIU');

        $this->assertDatabaseCount('documentos_financieros_venta', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar_cuotas', 1);
        $this->assertDatabaseHas('documentos_financieros_venta', [
            'id' => $respuesta->json('documento.id'),
            'empresa_id' => $empresa->getKey(),
            'pedido_venta_id' => $pedido->getKey(),
            'naturaleza' => 'comercial_no_fiscal',
            'emisor_razon_social' => $razonSocialEmisor,
            'receptor_razon_social' => $razonSocialReceptor,
        ]);
        $this->assertDatabaseHas('documento_financiero_venta_detalles', [
            'documento_financiero_venta_id' => $respuesta->json('documento.id'),
            'codigo_unidad_sunat' => 'NIU',
        ]);
    }

    public function test_facturacion_parcial_no_supera_entregas_ni_duplica_cantidades_o_importes(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'PARCIAL');
        $this->registrarStock($token, $almacen, $producto, '2');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '2']]);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();

        $sinEntrega = $this->datosDocumento($pedido, 'venta-parcial-0', $detalle->getKey(), '1');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $sinEntrega)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['detalles']);
        $this->assertDatabaseCount('documentos_financieros_venta', 0);

        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-PARCIAL-1');
        $primero = $this->datosDocumento($pedido, 'venta-parcial-1', $detalle->getKey(), '1');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $primero)
            ->assertCreated();

        $segundoAntesDeEntrega = $this->datosDocumento($pedido, 'venta-parcial-2', $detalle->getKey(), '1');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $segundoAntesDeEntrega)
            ->assertUnprocessable();
        $this->assertDatabaseCount('documentos_financieros_venta', 1);

        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-PARCIAL-2');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $segundoAntesDeEntrega)
            ->assertCreated();

        $documentos = DocumentoFinancieroVenta::query()->where('empresa_id', $empresa->getKey())->with('detalles')->get();
        $cantidadFacturada = $documentos->flatMap->detalles->reduce(
            fn (BigDecimal $suma, $linea): BigDecimal => $suma->plus((string) $linea->cantidad),
            BigDecimal::zero()->toScale(6),
        );
        $importeFacturado = $documentos->reduce(
            fn (BigDecimal $suma, DocumentoFinancieroVenta $documento): BigDecimal => $suma->plus((string) $documento->total),
            BigDecimal::zero()->toScale(2),
        );

        $this->assertTrue($cantidadFacturada->isEqualTo((string) $detalle->cantidad));
        $this->assertTrue($importeFacturado->isEqualTo((string) $pedido->total));
        $this->assertDatabaseCount('cuentas_por_cobrar', 2);
    }

    public function test_bonificacion_parcial_se_asigna_a_despachos_factura_solo_cobrable_y_nc_no_acredita_gratis(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'BONIF-MIXTA');
        $this->registrarStock($token, $almacen, $producto, '5');

        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [[
            'producto_id' => $producto->getKey(),
            'cantidad' => '5',
            'cantidad_bonificada' => '2',
        ]]);
        $detalle = $pedido->detalles()->firstOrFail();
        $this->assertSame('30.0000000000', $pedido->total);
        $this->assertSame('2.000000', $detalle->cantidad_bonificada);

        $this->despachar($token, $pedido, $producto, $almacen, '2', 'DESP-BONIF-COBRABLE');
        $primero = $pedido->fresh()->despachos()->with('detalles')->latest('id')->firstOrFail()->detalles->firstOrFail();
        $this->assertSame('2.000000', $primero->cantidad_cobrable);
        $this->assertSame('0.000000', $primero->cantidad_bonificada);
        $primeraFactura = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'bonif-factura-primera', (int) $detalle->getKey(), '2'))
            ->assertCreated()
            ->assertJsonPath('documento.total', '20.00')
            ->json('documento');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'bonif-factura-primera', (int) $detalle->getKey(), '2'))
            ->assertOk()
            ->assertJsonPath('documento.id', $primeraFactura['id']);

        $this->despachar($token, $pedido, $producto, $almacen, '3', 'DESP-BONIF-MIXTA');
        $segundo = $pedido->fresh()->despachos()->with('detalles')->latest('id')->firstOrFail()->detalles->firstOrFail();
        $this->assertSame('1.000000', $segundo->cantidad_cobrable);
        $this->assertSame('2.000000', $segundo->cantidad_bonificada);
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'bonif-factura-segunda', (int) $detalle->getKey(), '1'))
            ->assertCreated()
            ->assertJsonPath('documento.total', '10.00');

        $this->assertDatabaseCount('documentos_financieros_venta', 2);
        $this->assertDatabaseCount('cuentas_por_cobrar', 2);
        $importeCxc = DB::table('cuentas_por_cobrar')
            ->where('empresa_id', $empresa->getKey())
            ->sum('importe_total');
        $this->assertSame('30.00', number_format((float) $importeCxc, 2, '.', ''));
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'bonif-factura-exceso', (int) $detalle->getKey(), '0.000001'))
            ->assertUnprocessable();
        $this->assertDatabaseCount('documentos_financieros_venta', 2);

        $urlDevolucion = '/api/ventas/'.$pedido->getKey().'/despachos/'.$segundo->despacho_venta_id.'/devoluciones';
        $this->solicitudConToken($token)->postJson($urlDevolucion, [
            'clave_idempotencia' => '5cc71274-c154-4feb-b7ad-3c9abf0e1e01',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $segundo->getKey(), 'cantidad' => '2']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles']);

        $this->solicitudConToken($token)->postJson($urlDevolucion, [
            'clave_idempotencia' => '5cc71274-c154-4feb-b7ad-3c9abf0e1e02',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $segundo->getKey(), 'cantidad' => '2', 'cantidad_bonificada' => '0']],
        ])->assertStatus(409);

        $datosDevolucion = [
            'clave_idempotencia' => '5cc71274-c154-4feb-b7ad-3c9abf0e1e03',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $segundo->getKey(), 'cantidad' => '2', 'cantidad_bonificada' => '1']],
        ];
        $devolucion = $this->solicitudConToken($token)->postJson($urlDevolucion, $datosDevolucion)->assertCreated()->json('devolucion');
        $this->solicitudConToken($token)->postJson($urlDevolucion, $datosDevolucion)
            ->assertOk()
            ->assertJsonPath('devolucion.id', $devolucion['id']);
        $this->assertDatabaseCount('devoluciones_venta', 1);

        $this->assertDatabaseHas('devolucion_venta_detalles', [
            'devolucion_venta_id' => $devolucion['id'],
            'cantidad' => '2.000000',
            'cantidad_bonificada' => '1.000000',
            'cantidad_facturada_disponible' => '1.000000',
        ]);
        $nota = $this->solicitudConToken($token)->postJson('/api/devoluciones-venta/'.$devolucion['id'].'/nota-credito', [
            'clave_idempotencia' => 'bonif-nota-credito-cobrable-01',
            'fecha' => '2026-12-08',
            'motivo' => 'Reversión interna de una unidad cobrable devuelta',
        ])->assertCreated()
            ->assertJsonPath('nota_credito.naturaleza', 'comercial_no_fiscal')
            ->assertJsonPath('nota_credito.detalles.0.cantidad', '1.000000')
            ->assertJsonPath('nota_credito.importe_total', '10.00');

        $this->assertDatabaseCount('cuentas_por_cobrar', 2);
        $this->assertDatabaseCount('notas_credito_venta', 1);
    }

    public function test_pedido_totalmente_bonificado_se_puede_despachar_pero_no_crea_documento_ni_cxc(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'BONIF-TOTAL');
        $this->registrarStock($token, $almacen, $producto, '3');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [[
            'producto_id' => $producto->getKey(),
            'cantidad' => '3',
            'cantidad_bonificada' => '3',
        ]]);

        $this->assertSame('0.0000000000', $pedido->fresh()->total);
        $this->despachar($token, $pedido, $producto, $almacen, '3', 'DESP-BONIF-TOTAL');
        $despacho = $pedido->fresh()->despachos()->with('detalles')->firstOrFail();
        $this->assertSame('0.000000', $despacho->detalles->firstOrFail()->cantidad_cobrable);
        $this->assertSame('3.000000', $despacho->detalles->firstOrFail()->cantidad_bonificada);

        $detalle = $pedido->detalles()->firstOrFail();
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'bonif-total-no-facturable', (int) $detalle->getKey(), '1'))
            ->assertUnprocessable();
        $this->assertDatabaseCount('documentos_financieros_venta', 0);
        $this->assertDatabaseCount('cuentas_por_cobrar', 0);
    }

    public function test_reversion_idempotente_conserva_clasificacion_bonificada_y_restaura_facturacion_cobrable(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'BONIF-REVERSION');
        $this->registrarStock($token, $almacen, $producto, '3');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [[
            'producto_id' => $producto->getKey(),
            'cantidad' => '3',
            'cantidad_bonificada' => '1',
        ]]);
        $this->despachar($token, $pedido, $producto, $almacen, '3', 'DESP-BONIF-REVERSION');
        $despacho = $pedido->fresh()->despachos()->with('detalles')->firstOrFail();
        $detalleDespacho = $despacho->detalles->firstOrFail();
        $urlDevolucion = '/api/ventas/'.$pedido->getKey().'/despachos/'.$despacho->getKey().'/devoluciones';
        $devolucion = $this->solicitudConToken($token)->postJson($urlDevolucion, [
            'clave_idempotencia' => 'b1a71050-d22a-4e8e-aa40-1f403b146101',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->getKey(), 'cantidad' => '2', 'cantidad_bonificada' => '1']],
        ])->assertCreated()->json('devolucion');
        $urlReversion = $urlDevolucion.'/'.$devolucion['id'].'/revertir';
        $payloadReversion = ['clave_idempotencia' => 'b1a71050-d22a-4e8e-aa40-1f403b146102'];
        $reversion = $this->solicitudConToken($token)->postJson($urlReversion, $payloadReversion)
            ->assertCreated()->json('reversion');
        $this->solicitudConToken($token)->postJson($urlReversion, $payloadReversion)
            ->assertOk()
            ->assertJsonPath('reversion.id', $reversion['id']);

        $this->assertDatabaseHas('reversion_devolucion_venta_detalles', [
            'reversion_devolucion_venta_id' => $reversion['id'],
            'devolucion_venta_detalle_id' => $devolucion['detalles'][0]['id'],
            'cantidad' => '2.000000',
            'cantidad_bonificada' => '1.000000',
        ]);
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'bonif-reversion-factura-cobrable', (int) $pedido->detalles()->firstOrFail()->getKey(), '2'))
            ->assertCreated()
            ->assertJsonPath('documento.total', '20.00');
        $this->assertDatabaseCount('devoluciones_venta', 1);
        $this->assertDatabaseCount('reversiones_devolucion_venta', 1);
        $this->assertDatabaseCount('documentos_financieros_venta', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar', 1);
    }

    public function test_devolucion_vigente_reduce_facturacion_y_reversion_restaura_el_pendiente(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'DEV-FACT');
        $this->registrarStock($token, $almacen, $producto, '2');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '2']]);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/aprobar')->assertOk();
        $this->despachar($token, $pedido, $producto, $almacen, '2', 'DESP-DEV-FACT');
        $despacho = $pedido->despachos()->with('detalles')->firstOrFail();
        $detallePedido = $pedido->detalles()->firstOrFail();
        $detalleDespacho = $despacho->detalles()->firstOrFail();
        $urlDevolucion = '/api/ventas/'.$pedido->getKey().'/despachos/'.$despacho->getKey().'/devoluciones';

        $devolucion = $this->solicitudConToken($token)->postJson($urlDevolucion, [
            'clave_idempotencia' => 'a9f5e0d7-4979-4a03-a5a6-48290b8a13a0',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->getKey(), 'cantidad' => '1']],
        ])->assertCreated()->json('devolucion');

        $facturarDos = $this->datosDocumento($pedido, 'factura-no-incluye-devuelta', $detallePedido->getKey(), '2');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $facturarDos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['detalles']);
        $this->assertDatabaseCount('documentos_financieros_venta', 0);

        $facturarUna = $this->datosDocumento($pedido, 'factura-neta-activa', $detallePedido->getKey(), '1');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $facturarUna)
            ->assertCreated();

        $this->solicitudConToken($token)->postJson($urlDevolucion.'/'.$devolucion['id'].'/revertir', [
            'clave_idempotencia' => 'b89a7c5b-07d5-4870-b640-3c243a12b9a1',
        ])->assertCreated();

        $facturarRestante = $this->datosDocumento($pedido, 'factura-neto-revertida', $detallePedido->getKey(), '1');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $facturarRestante)
            ->assertCreated();
        $this->assertDatabaseCount('documentos_financieros_venta', 2);
        $this->assertDatabaseCount('cuentas_por_cobrar', 2);
    }

    public function test_nota_credito_aplica_a_deuda_facturada_y_debe_revertirse_antes_de_revertir_devolucion(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'NCV-APLICA');
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '1']]);
        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-NCV-APLICA');
        $documento = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'venta-ncv-aplica'))
            ->assertCreated()
            ->json('documento');
        $devolucion = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/despachos/'.$pedido->despachos()->firstOrFail()->getKey().'/devoluciones', [
            'clave_idempotencia' => 'a73f5b20-ec08-4963-adef-1370f43f01a1',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $pedido->despachos()->firstOrFail()->detalles()->firstOrFail()->getKey(), 'cantidad' => '0.5']],
        ])->assertCreated()->json('devolucion');

        $payload = [
            'clave_idempotencia' => 'nota-credito-devolucion-0001',
            'fecha' => '2026-12-08',
            'motivo' => 'Devolución parcial confirmada',
        ];
        $respuesta = $this->solicitudConToken($token)
            ->postJson('/api/devoluciones-venta/'.$devolucion['id'].'/nota-credito', $payload)
            ->assertCreated()
            ->assertJsonPath('nota_credito.naturaleza', 'comercial_no_fiscal')
            ->assertJsonPath('nota_credito.importe_total', '5.00')
            ->assertJsonPath('nota_credito.importe_aplicado', '5.00')
            ->assertJsonPath('nota_credito.saldo_favor_disponible', '0.00');
        $notaId = $respuesta->json('nota_credito.id');

        [$empresaB, $tokenB] = $this->prepararAdministrador();
        [$clienteB, $productoB, $almacenB] = $this->prepararCatalogo($empresaB, 'NCV-OTRA-EMPRESA');
        $this->registrarStock($tokenB, $almacenB, $productoB, '1');
        $pedidoB = $this->crearPedido($tokenB, (int) $clienteB->getKey(), [['producto_id' => $productoB->getKey(), 'cantidad' => '1']]);
        $this->despachar($tokenB, $pedidoB, $productoB, $almacenB, '1', 'DESP-NCV-OTRA-EMPRESA');
        $this->solicitudConToken($tokenB)
            ->postJson('/api/ventas/'.$pedidoB->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedidoB, 'venta-ncv-otra-empresa'))
            ->assertCreated();
        $despachoB = $pedidoB->despachos()->firstOrFail();
        $devolucionB = $this->solicitudConToken($tokenB)->postJson('/api/ventas/'.$pedidoB->getKey().'/despachos/'.$despachoB->getKey().'/devoluciones', [
            'clave_idempotencia' => 'b73f5b20-ec08-4963-adef-1370f43f01a1',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $despachoB->detalles()->firstOrFail()->getKey(), 'cantidad' => '0.5']],
        ])->assertCreated()->json('devolucion');
        $this->solicitudConToken($tokenB)->postJson('/api/devoluciones-venta/'.$devolucionB['id'].'/nota-credito', [
            'clave_idempotencia' => 'nota-credito-otra-empresa-0001',
            'fecha' => '2026-12-08',
            'motivo' => 'Devolución parcial confirmada',
        ])->assertCreated();

        $reporteNotas = $this->solicitudConToken($token)
            ->getJson('/api/reportes/notas-credito-venta?desde=2026-12-01&hasta=2026-12-31&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_notas', 1)
            ->assertJsonPath('reporte.por_moneda.0.importe_emitido', '5.00')
            ->assertJsonPath('reporte.por_moneda.0.importe_emitido_vigente', '5.00')
            ->assertJsonPath('reporte.por_moneda.0.importe_emitido_revertido', '0.00')
            ->assertJsonPath('reporte.detalle.datos.0.cliente', 'Cliente NCV-APLICA')
            ->assertJsonPath('reporte.detalle.datos.0.estado', 'vigente')
            ->assertJsonPath('reporte.detalle.datos.0.naturaleza', 'comercial_no_fiscal')
            ->assertJsonMissingPath('reporte.detalle.datos.0.empresa_id');
        $this->assertStringNotContainsString('Cliente NCV-OTRA-EMPRESA', $reporteNotas->getContent());
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/notas-credito-venta?desde=2026-12-01&hasta=2026-12-31&empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        $this->solicitudConToken($tokenB)
            ->getJson('/api/reportes/notas-credito-venta?desde=2026-12-01&hasta=2026-12-31')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_notas', 1)
            ->assertJsonPath('reporte.detalle.datos.0.cliente', 'Cliente NCV-OTRA-EMPRESA');

        $cliente->update(['razon_social' => '=HYPERLINK("https://example.invalid")']);
        $csvNotas = $this->solicitudConToken($token)
            ->get('/api/reportes/notas-credito-venta/exportar?desde=2026-12-01&hasta=2026-12-31')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csvNotas);
        $this->assertStringNotContainsString('Cliente NCV-OTRA-EMPRESA', $csvNotas);

        $this->solicitudConToken($token)
            ->getJson('/api/ventas/'.$pedido->getKey().'/despachos/'.$pedido->despachos()->firstOrFail()->getKey().'/devoluciones')
            ->assertOk()
            ->assertJsonPath('devoluciones.data.0.nota_credito_venta.importe_aplicado', '5.00')
            ->assertJsonPath('devoluciones.data.0.nota_credito_venta.saldo_favor_disponible', '0.00');
        $urlReversion = '/api/ventas/'.$pedido->getKey().'/despachos/'.$pedido->despachos()->firstOrFail()->getKey().'/devoluciones/'.$devolucion['id'].'/revertir';
        $this->solicitudConToken($token)->postJson($urlReversion, [
            'clave_idempotencia' => '8c527851-2659-4b8c-a54a-254f34601e17',
        ])->assertStatus(409);

        $this->solicitudConToken($token)
            ->getJson('/api/cuentas-por-cobrar/'.$documento['cuenta_por_cobrar']['id'])
            ->assertOk()
            ->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '5.00')
            ->assertJsonPath('cuenta_por_cobrar.cuotas.0.importe_ajustado_por_creditos', '5.00');
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('reporte.totales_por_moneda.PEN.total', '5.00');
        $this->solicitudConToken($token)->postJson('/api/devoluciones-venta/'.$devolucion['id'].'/nota-credito', $payload)
            ->assertOk()->assertJsonPath('nota_credito.id', $notaId);

        $this->solicitudConToken($token)->postJson('/api/notas-credito-venta/'.$notaId.'/revertir', [
            'clave_idempotencia' => 'reversion-nota-credito-0001',
            'fecha' => '2026-12-08',
            'motivo' => 'Se cancela por error documental',
        ])->assertCreated();
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/notas-credito-venta?desde=2026-12-01&hasta=2026-12-31')
            ->assertOk()
            ->assertJsonPath('reporte.por_moneda.0.importe_emitido', '5.00')
            ->assertJsonPath('reporte.por_moneda.0.importe_emitido_vigente', '0.00')
            ->assertJsonPath('reporte.por_moneda.0.importe_emitido_revertido', '5.00')
            ->assertJsonPath('reporte.detalle.datos.0.estado', 'revertida');
        $this->solicitudConToken($token)
            ->getJson('/api/cuentas-por-cobrar/'.$documento['cuenta_por_cobrar']['id'])
            ->assertOk()
            ->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '10.00');
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertOk()
            ->assertJsonPath('reporte.totales_por_moneda.PEN.total', '10.00');
        $this->solicitudConToken($token)->postJson($urlReversion, [
            'clave_idempotencia' => '8c527851-2659-4b8c-a54a-254f34601e18',
        ])->assertCreated();

        $this->assertDatabaseCount('notas_credito_venta', 2);
        $this->assertDatabaseCount('nota_credito_venta_detalles', 2);
        $this->assertDatabaseCount('nota_credito_venta_aplicaciones', 2);
        $this->assertDatabaseCount('reversiones_notas_credito_venta', 1);
    }

    public function test_devolucion_anterior_a_factura_no_puede_acreditar_un_documento_emitido_despues(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'NCV-ANTERIOR');
        $this->registrarStock($token, $almacen, $producto, '2');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '2']]);
        $this->despachar($token, $pedido, $producto, $almacen, '2', 'DESP-NCV-ANTERIOR');
        $despacho = $pedido->despachos()->firstOrFail();
        $devolucion = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/despachos/'.$despacho->getKey().'/devoluciones', [
            'clave_idempotencia' => '6471a28f-f6fd-4576-99dc-646a85fafac1',
            'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $despacho->detalles()->firstOrFail()->getKey(), 'cantidad' => '1']],
        ])->assertCreated()->json('devolucion');
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'venta-posterior-devolucion', null, '1'))
            ->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/devoluciones-venta/'.$devolucion['id'].'/nota-credito', [
            'clave_idempotencia' => 'nota-credito-sin-factura-0001',
            'fecha' => '2026-12-08',
            'motivo' => 'No debe reconocer importe posterior',
        ])->assertUnprocessable()->assertJsonValidationErrors(['devolucion']);
        $this->assertDatabaseCount('notas_credito_venta', 0);
        $this->assertDatabaseHas('devolucion_venta_detalles', [
            'devolucion_venta_id' => $devolucion['id'],
            'cantidad_facturada_disponible' => '0.000000',
        ]);
    }

    public function test_saldo_a_favor_de_nota_se_aplica_a_otra_cuenta_del_mismo_cliente_y_empresa(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'NCV-SALDO');
        $this->registrarStock($token, $almacen, $producto, '2');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '1']]);
        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-NCV-SALDO-1');
        $documento = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'venta-ncv-saldo-1'))
            ->assertCreated()->json('documento');
        $cuentaOriginal = $documento['cuenta_por_cobrar'];
        $cuotaOriginal = $cuentaOriginal['cuotas'][0];

        $caja = $empresa->cajas()->create(['codigo' => 'CJ-NCV-SALDO', 'nombre' => 'Caja notas de crédito', 'moneda' => 'PEN', 'activo' => true]);
        $medio = $empresa->mediosPago()->create(['codigo' => 'EF-NCV-SALDO', 'nombre' => 'Efectivo', 'tipo' => 'efectivo', 'activo' => true]);
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $this->solicitudConToken($token)->postJson('/api/cobros', [
            'cliente_id' => $cliente->getKey(), 'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(),
            'sesion_caja_id' => $sesion['id'], 'medio_pago_id' => $medio->getKey(), 'fecha' => '2026-12-08',
            'moneda' => 'PEN', 'tipo_cambio' => '1', 'importe_total' => '10.00', 'clave_idempotencia' => 'cobro-ncv-completo-0001',
            'aplicaciones' => [['cuenta_id' => $cuentaOriginal['id'], 'cuota_id' => $cuotaOriginal['id'], 'importe_operacion' => '10.00', 'importe_cuenta' => '10.00']],
        ])->assertCreated();

        $despacho = $pedido->despachos()->firstOrFail();
        $devolucion = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/despachos/'.$despacho->getKey().'/devoluciones', [
            'clave_idempotencia' => '3d4dfb6b-2a6e-4b1c-a96e-32002a760b67', 'fecha' => '2026-12-08',
            'detalles' => [['detalle_origen_id' => $despacho->detalles()->firstOrFail()->getKey(), 'cantidad' => '0.5']],
        ])->assertCreated()->json('devolucion');
        $nota = $this->solicitudConToken($token)->postJson('/api/devoluciones-venta/'.$devolucion['id'].'/nota-credito', [
            'clave_idempotencia' => 'nota-ncv-saldo-0001', 'fecha' => '2026-12-08', 'motivo' => 'Saldo a favor por pago previo',
        ])->assertCreated()->assertJsonPath('nota_credito.importe_aplicado', '0.00')->assertJsonPath('nota_credito.saldo_favor_disponible', '5.00')->json('nota_credito');
        $this->solicitudConToken($token)->getJson('/api/notas-credito-venta?tercero_id='.$cliente->getKey())
            ->assertOk()->assertJsonPath('notas_credito.data.0.saldo_favor_disponible', '5.00');

        $this->solicitudConToken($token)->getJson('/api/reportes/saldos-favor')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_operaciones', 1)
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.tipo_saldo', 'nota_credito_venta')
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.saldo_disponible', '5.00')
            ->assertJsonPath('reporte.detalle.datos.0.numero_documento', $nota['numero'])
            ->assertJsonPath('reporte.detalle.datos.0.tercero', 'Cliente NCV-SALDO');

        $this->solicitudConToken($tokenB)->getJson('/api/notas-credito-venta/'.$nota['id'])->assertNotFound();
        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(), 'cantidad' => '1', 'costo_unitario' => '5.00',
        ])->assertCreated();
        $pedidoSiguiente = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '1']]);
        $this->despachar($token, $pedidoSiguiente, $producto, $almacen, '1', 'DESP-NCV-SALDO-2');
        $documentoSiguiente = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedidoSiguiente->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedidoSiguiente, 'venta-ncv-saldo-2'))
            ->assertCreated()->json('documento');
        $cuentaSiguiente = $documentoSiguiente['cuenta_por_cobrar'];
        $this->solicitudConToken($token)->postJson('/api/notas-credito-venta/'.$nota['id'].'/aplicaciones', [
            'clave_idempotencia' => 'aplicar-nota-ncv-saldo-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaSiguiente['id'], 'cuota_id' => $cuentaSiguiente['cuotas'][0]['id'], 'importe' => '5.00',
            ]],
        ])->assertCreated();
        $this->solicitudConToken($token)
            ->getJson('/api/cuentas-por-cobrar/'.$cuentaSiguiente['id'])
            ->assertOk()->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '5.00');
        $this->solicitudConToken($token)
            ->getJson('/api/notas-credito-venta/'.$nota['id'])
            ->assertOk()->assertJsonPath('nota_credito.saldo_favor_disponible', '0.00');
        $this->solicitudConToken($token)->getJson('/api/reportes/saldos-favor')
            ->assertOk()->assertJsonPath('reporte.cantidad_operaciones', 0);
        $this->solicitudConToken($token)->postJson('/api/notas-credito-venta/'.$nota['id'].'/aplicaciones', [
            'clave_idempotencia' => 'aplicar-nota-ncv-saldo-exceso-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaSiguiente['id'], 'cuota_id' => $cuentaSiguiente['cuotas'][0]['id'], 'importe' => '0.01',
            ]],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('nota_credito_venta_aplicaciones', 1);
    }

    public function test_credito_guarda_cuotas_y_rechaza_un_cronograma_que_no_suma_cien_por_ciento(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'CREDITO');
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '1']]);
        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-CREDITO');

        $invalido = $this->datosDocumento($pedido, 'venta-credito-invalido');
        $invalido['condicion_pago'] = 'credito';
        $invalido['cuotas'] = [
            ['fecha_vencimiento' => '2026-12-17', 'porcentaje' => '40'],
            ['fecha_vencimiento' => '2027-01-17', 'porcentaje' => '50'],
        ];
        $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $invalido)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cuotas']);
        $this->assertDatabaseCount('cuentas_por_cobrar', 0);

        $valido = $this->datosDocumento($pedido, 'venta-credito-valido');
        $valido['condicion_pago'] = 'credito';
        $valido['cuotas'] = [
            ['fecha_vencimiento' => '2026-12-17', 'porcentaje' => '40'],
            ['fecha_vencimiento' => '2027-01-17', 'porcentaje' => '60'],
        ];
        $respuesta = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $valido)
            ->assertCreated();

        $this->assertDatabaseCount('cuentas_por_cobrar_cuotas', 2);
        $this->assertSame(2, count($respuesta->json('documento.cuenta_por_cobrar.cuotas')));
        $this->assertSame('40.0000', $respuesta->json('documento.cuenta_por_cobrar.cuotas.0.porcentaje'));
    }

    public function test_empresa_no_puede_consultar_documentos_ajenos_y_no_se_acepta_empresa_id(): void
    {
        [, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        [$clienteB, $productoB, $almacenB] = $this->prepararCatalogo($empresaB, 'OTRA');
        $this->registrarStock($tokenB, $almacenB, $productoB, '1');
        $pedidoB = $this->crearPedido($tokenB, (int) $clienteB->getKey(), [['producto_id' => $productoB->getKey(), 'cantidad' => '1']]);
        $this->despachar($tokenB, $pedidoB, $productoB, $almacenB, '1', 'DESP-OTRA');
        $respuesta = $this->solicitudConToken($tokenB)
            ->postJson('/api/ventas/'.$pedidoB->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedidoB, 'venta-otra'))
            ->assertCreated();

        $documentoId = $respuesta->json('documento.id');
        $this->solicitudConToken($tokenA)->getJson('/api/documentos-financieros-venta/'.$documentoId)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/documentos-financieros-venta/'.$documentoId.'/preparacion-electronica')->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/cuentas-por-cobrar/'.$respuesta->json('documento.cuenta_por_cobrar.id'))->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/cuentas-por-cobrar')->assertOk()->assertJsonCount(0, 'cuentas_por_cobrar.data');

        $solicitudConEmpresa = $this->datosDocumento($pedidoB, 'venta-empresa-client');
        $solicitudConEmpresa['empresa_id'] = $empresaB->getKey();
        $this->solicitudConToken($tokenA)
            ->postJson('/api/ventas/'.$pedidoB->getKey().'/documentos-financieros/confirmar', $solicitudConEmpresa)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
    }

    public function test_usuario_sin_permiso_de_confirmacion_no_puede_generar_deuda(): void
    {
        [$empresa] = $this->prepararAdministrador();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'supervisor', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresa->getKey());
        $rol = Role::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('codigo_sistema', 'supervisor')
            ->firstOrFail();
        $usuario->assignRole($rol);
        $this->assertTrue($usuario->can('ventas.documentos_financieros.ver'));
        $this->assertFalse($usuario->can('ventas.documentos_financieros.confirmar'));
        $token = $this->crearToken($usuario, $empresa, 'supervisor-finanzas');

        $this->solicitudConToken($token)
            ->postJson('/api/ventas/999/documentos-financieros/confirmar', [])
            ->assertForbidden();
        $this->assertDatabaseCount('documentos_financieros_venta', 0);
        $this->assertDatabaseCount('cuentas_por_cobrar', 0);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa financiera '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$empresa, $this->crearToken($usuario, $empresa, 'admin-finanzas')];
    }

    private function prepararCatalogo(Empresa $empresa, string $prefijo): array
    {
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo.'-'.$this->documento++,
            'razon_social' => 'Cliente '.$prefijo,
            'es_cliente' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo,
            'codigo_sunat' => 'NIU',
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Artículo '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacén '.$prefijo,
            'activo' => true,
        ]);

        return [$cliente, $producto, $almacen];
    }

    private function registrarStock(string $token, $almacen, Producto $producto, string $cantidad): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->getKey(),
            'producto_id' => $producto->getKey(),
            'cantidad' => $cantidad,
            'costo_unitario' => '5.00',
        ])->assertCreated();
    }

    private function crearPedido(string $token, int $clienteId, array $detalles): PedidoVenta
    {
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $clienteId,
            'fecha' => '2026-12-07',
            'detalles' => $detalles,
        ])->assertCreated();

        return PedidoVenta::query()->findOrFail($respuesta->json('pedido.id'));
    }

    private function despachar(string $token, PedidoVenta $pedido, Producto $producto, $almacen, string $cantidad, string $numero): void
    {
        if ($pedido->fresh()->estado === PedidoVenta::ESTADO_BORRADOR) {
            $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/aprobar')->assertOk();
        }
        $detalle = $pedido->detalles()->where('producto_id', $producto->getKey())->firstOrFail();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->getKey().'/despachos', [
            'numero' => $numero,
            'almacen_id' => $almacen->getKey(),
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->getKey(), 'cantidad' => $cantidad]],
        ])->assertCreated();
    }

    private function datosDocumento(PedidoVenta $pedido, string $idempotencyKey, ?int $detalleId = null, string $cantidad = '1'): array
    {
        $detalle = $detalleId === null ? $pedido->detalles()->firstOrFail() : $pedido->detalles()->findOrFail($detalleId);

        return [
            'idempotency_key' => $idempotencyKey,
            'fecha' => '2026-12-07',
            'condicion_pago' => 'contado',
            'detalles' => [[
                'pedido_venta_detalle_id' => $detalle->getKey(),
                'cantidad' => $cantidad,
            ]],
        ];
    }

    private function prepararDocumentoXml(string $prefijo = 'XML'): array
    {
        [$empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, $prefijo);
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, (int) $cliente->getKey(), [['producto_id' => $producto->getKey(), 'cantidad' => '1']]);
        $this->despachar($token, $pedido, $producto, $almacen, '1', 'DESP-'.$prefijo);
        $respuesta = $this->solicitudConToken($token)
            ->postJson('/api/ventas/'.$pedido->getKey().'/documentos-financieros/confirmar', $this->datosDocumento($pedido, 'xml-'.$prefijo))
            ->assertCreated();

        return [$empresa, $token, DocumentoFinancieroVenta::query()->findOrFail($respuesta->json('documento.id'))];
    }

    private function invoiceUblMinima(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
  <cbc:ID>F001-1</cbc:ID>
  <cbc:IssueDate>2026-12-25</cbc:IssueDate>
  <cac:AccountingSupplierParty><cac:Party/></cac:AccountingSupplierParty>
  <cac:AccountingCustomerParty><cac:Party/></cac:AccountingCustomerParty>
  <cac:LegalMonetaryTotal><cbc:LineExtensionAmount currencyID="PEN">1.00</cbc:LineExtensionAmount><cbc:TaxExclusiveAmount currencyID="PEN">1.00</cbc:TaxExclusiveAmount><cbc:TaxInclusiveAmount currencyID="PEN">1.00</cbc:TaxInclusiveAmount><cbc:PayableAmount currencyID="PEN">1.00</cbc:PayableAmount></cac:LegalMonetaryTotal>
  <cac:InvoiceLine><cbc:ID>1</cbc:ID><cbc:InvoicedQuantity unitCode="NIU">1</cbc:InvoicedQuantity><cbc:LineExtensionAmount currencyID="PEN">1.00</cbc:LineExtensionAmount><cac:Item><cbc:Description>Artículo de prueba</cbc:Description></cac:Item><cac:Price><cbc:PriceAmount currencyID="PEN">1.00</cbc:PriceAmount></cac:Price></cac:InvoiceLine>
</Invoice>
XML;
    }

    private function invoiceBetaConRuc(string $ruc): string
    {
        return '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" '
            .'xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" '
            .'xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            .'<cbc:ID>F001-1</cbc:ID><cbc:InvoiceTypeCode>01</cbc:InvoiceTypeCode>'
            .'<cac:AccountingSupplierParty><cac:Party><cac:PartyIdentification><cbc:ID schemeID="6">'.$ruc.'</cbc:ID>'
            .'</cac:PartyIdentification></cac:Party></cac:AccountingSupplierParty></Invoice>';
    }

    private function respuestaBetaConCdr(string $codigo, string $descripcion): string
    {
        $cdr = '<ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2" '
            .'xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" '
            .'xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            .'<cac:DocumentResponse><cac:Response><cbc:ResponseCode>'.$codigo.'</cbc:ResponseCode>'
            .'<cbc:Description>'.$descripcion.'</cbc:Description></cac:Response></cac:DocumentResponse></ApplicationResponse>';
        $rutaTemporal = tempnam(sys_get_temp_dir(), 'camdix-beta-test-');
        $this->assertIsString($rutaTemporal);

        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($rutaTemporal, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
            $zip->addFromString('R-20100066603-01-F001-1.xml', $cdr);
            $zip->close();
            $contenido = file_get_contents($rutaTemporal);
            $this->assertIsString($contenido);

            return '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" '
                .'xmlns:ser="http://service.sunat.gob.pe"><soapenv:Body><ser:sendBillResponse>'
                .'<applicationResponse>'.base64_encode($contenido).'</applicationResponse>'
                .'</ser:sendBillResponse></soapenv:Body></soapenv:Envelope>';
        } finally {
            @unlink($rutaTemporal);
        }
    }

    private function creditNoteUblMinima(): string
    {
        return <<<'XML'
<CreditNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"><cbc:ID>CN-TEST-1</cbc:ID><cbc:IssueDate>2026-12-26</cbc:IssueDate><cac:AccountingSupplierParty><cac:Party/></cac:AccountingSupplierParty><cac:AccountingCustomerParty><cac:Party/></cac:AccountingCustomerParty><cac:LegalMonetaryTotal><cbc:PayableAmount currencyID="PEN">1.00</cbc:PayableAmount></cac:LegalMonetaryTotal><cac:CreditNoteLine><cbc:ID>1</cbc:ID></cac:CreditNoteLine></CreditNote>
XML;
    }

    private function debitNoteUblMinima(): string
    {
        return <<<'XML'
<DebitNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:DebitNote-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"><cbc:ID>DN-TEST-1</cbc:ID><cbc:IssueDate>2026-12-26</cbc:IssueDate><cac:AccountingSupplierParty><cac:Party/></cac:AccountingSupplierParty><cac:AccountingCustomerParty><cac:Party/></cac:AccountingCustomerParty><cac:RequestedMonetaryTotal><cbc:PayableAmount currencyID="PEN">1.00</cbc:PayableAmount></cac:RequestedMonetaryTotal><cac:DebitNoteLine><cbc:ID>1</cbc:ID><cbc:DebitedQuantity unitCode="NIU">1</cbc:DebitedQuantity><cbc:LineExtensionAmount currencyID="PEN">1.00</cbc:LineExtensionAmount></cac:DebitNoteLine></DebitNote>
XML;
    }

    private function subirXml(string $token, int $documentoId, string $xml)
    {
        return $this->solicitudXml($token, $documentoId, UploadedFile::fake()->createWithContent('invoice.xml', $xml));
    }

    private function solicitudXml(string $token, int $documentoId, UploadedFile $archivo)
    {
        Auth::forgetGuards();

        return $this->withToken($token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/documentos-financieros-venta/'.$documentoId.'/preparacion-electronica/validar-xml', [
                'archivo_xml' => $archivo,
            ]);
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function permitirEmpresaPrueba(Empresa $empresa): void
    {
        config()->set('cpe_prueba.empresas_permitidas', [(int) $empresa->getKey()]);
    }

    private function ejecutarTrabajoCpe(ProcesarIntentoSimulacionElectronicaDePrueba $trabajo): void
    {
        $trabajo->handle(
            app(CpePruebaLocalGuard::class),
            app(AdaptadorElectronicoDePrueba::class),
            app(ProcesadorRespuestaElectronicaDePruebaService::class),
        );
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
