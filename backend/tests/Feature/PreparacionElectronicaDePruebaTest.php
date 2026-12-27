<?php

namespace Tests\Feature;

use App\Exceptions\ConflictoIdempotenciaElectronicaDePruebaException;
use App\Services\FacturacionElectronica\AdaptadorMemoriaElectronicaDePrueba;
use App\Services\FacturacionElectronica\CpePruebaLocalGuard;
use App\Services\FacturacionElectronica\FirmaDigitalDePruebaService;
use App\Services\FacturacionElectronica\ProcesadorRespuestaElectronicaDePruebaService;
use App\Services\FacturacionElectronica\SimulacionElectronicaDePruebaService;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PreparacionElectronicaDePruebaTest extends TestCase
{
    public function test_firma_detached_efimera_se_verifica_y_no_declara_confianza_ni_emision(): void
    {
        [$clavePrivada, $certificado] = $this->credencialesEfimeras();
        $xml = '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID>PRUEBA-1</ID></Invoice>';
        $firmador = new FirmaDigitalDePruebaService;

        $firma = $firmador->firmar($xml, $clavePrivada, $certificado);

        $this->assertTrue($firmador->verificar($xml, $firma['firma_base64'], $certificado));
        $this->assertTrue($firma['es_simulacion']);
        $this->assertSame('firma_detached_de_prueba_no_xmldsig_ni_xades', $firma['formato']);
        $this->assertFalse($firma['certificado_confiable']);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $firma['huella_certificado_sha256']);
    }

    public function test_firma_rechaza_clave_que_no_corresponde_al_certificado(): void
    {
        [$clavePrivada] = $this->credencialesEfimeras();
        [, $certificadoAjeno] = $this->credencialesEfimeras();

        $this->expectException(InvalidArgumentException::class);
        (new FirmaDigitalDePruebaService)->firmar('<Documento/>', $clavePrivada, $certificadoAjeno);
    }

    public function test_firma_rechaza_dtd_y_documentos_mayores_al_limite(): void
    {
        [$clavePrivada, $certificado] = $this->credencialesEfimeras();
        $firmador = new FirmaDigitalDePruebaService;

        try {
            $firmador->firmar('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///c:/secret">]><x>&e;</x>', $clavePrivada, $certificado);
            $this->fail('Una declaración externa no debe entrar al firmador de prueba.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('DTD', $exception->getMessage());
        }

        config()->set('cpe_prueba.tamano_maximo_xml_bytes', 8);
        $this->expectException(InvalidArgumentException::class);
        $firmador->firmar('<Documento/>', $clavePrivada, $certificado);
    }

    public function test_simulacion_local_reintenta_con_la_misma_clave_y_no_repite_un_resultado_final(): void
    {
        config()->set('cpe_prueba.habilitada', true);
        [$clavePrivada, $certificado] = $this->credencialesEfimeras();
        $adaptador = new AdaptadorMemoriaElectronicaDePrueba(['reintento_simulado', 'aceptado_simulado']);
        $servicio = new SimulacionElectronicaDePruebaService(
            new FirmaDigitalDePruebaService,
            $adaptador,
            new ProcesadorRespuestaElectronicaDePruebaService,
        );
        $xml = '<Documento><ID>SIMULADO-2</ID></Documento>';

        $primerIntento = $servicio->ejecutar($xml, $clavePrivada, $certificado, 'cpe-test-2');
        $segundoIntento = $servicio->ejecutar($xml, $clavePrivada, $certificado, 'cpe-test-2');
        $repeticionFinal = $servicio->ejecutar($xml, $clavePrivada, $certificado, 'cpe-test-2');

        $this->assertSame('reintento_simulado', $primerIntento['respuesta']['estado']);
        $this->assertSame('aceptado_simulado', $segundoIntento['respuesta']['estado']);
        $this->assertSame($segundoIntento['respuesta'], $repeticionFinal['respuesta']);
        $this->assertSame($segundoIntento['respuesta']['referencia'], $primerIntento['respuesta']['referencia']);
        $this->assertSame(2, $adaptador->cantidadLlamadas());
        $this->assertSame(2, $adaptador->intentosPara('cpe-test-2'));
        $this->assertFalse($segundoIntento['emision_fiscal_habilitada']);
        $this->assertFalse($segundoIntento['xml_persistido']);
        $this->assertFalse($segundoIntento['historial_persistido']);
        $this->assertFalse($segundoIntento['respuesta']['cdr_fiscal']);
    }

    public function test_clave_idempotente_no_se_puede_reutilizar_con_otro_xml(): void
    {
        config()->set('cpe_prueba.habilitada', true);
        [$clavePrivada, $certificado] = $this->credencialesEfimeras();
        $adaptador = new AdaptadorMemoriaElectronicaDePrueba;
        $servicio = new SimulacionElectronicaDePruebaService(
            new FirmaDigitalDePruebaService,
            $adaptador,
            new ProcesadorRespuestaElectronicaDePruebaService,
        );
        $servicio->ejecutar('<Documento><ID>UNO</ID></Documento>', $clavePrivada, $certificado, 'cpe-conflicto');

        $this->expectException(ConflictoIdempotenciaElectronicaDePruebaException::class);
        $servicio->ejecutar('<Documento><ID>DOS</ID></Documento>', $clavePrivada, $certificado, 'cpe-conflicto');
    }

    public function test_simulacion_permanece_apagada_por_defecto(): void
    {
        config()->set('cpe_prueba.habilitada', false);
        $servicio = new SimulacionElectronicaDePruebaService(
            new FirmaDigitalDePruebaService,
            new AdaptadorMemoriaElectronicaDePrueba,
            new ProcesadorRespuestaElectronicaDePruebaService,
        );

        $this->expectException(RuntimeException::class);
        $servicio->ejecutar('<Documento/>', 'no-se-usa', 'no-se-usa', 'apagado');
    }

    public function test_guard_rechaza_la_base_principal_aunque_el_flag_este_habilitado(): void
    {
        config()->set('cpe_prueba.habilitada', true);
        $conexion = (string) config('database.default');
        config()->set("database.connections.{$conexion}.database", 'camdix_erp');

        try {
            (new CpePruebaLocalGuard)->exigirHabilitado();
            $this->fail('La simulación de historial no debe habilitarse contra camdix_erp.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_procesador_no_acepta_cdr_ni_respuestas_que_no_sean_del_adaptador_de_prueba(): void
    {
        $procesador = new ProcesadorRespuestaElectronicaDePruebaService;

        $this->expectException(InvalidArgumentException::class);
        $procesador->procesar(json_encode([
            'tipo' => 'cdr_sunat',
            'version' => 1,
            'es_simulacion' => true,
            'estado' => 'aceptado_simulado',
            'referencia' => 'PRUEBA-0011223344556677',
            'numero_intento' => 1,
            'codigo' => 'OK',
            'mensaje' => 'respuesta ficticia',
            'cdr_fiscal' => false,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array{string,string} */
    private function credencialesEfimeras(): array
    {
        $configuracionOpenssl = getenv('OPENSSL_CONF');
        if (! is_string($configuracionOpenssl) || ! is_file($configuracionOpenssl)) {
            $configuracionJuntoAlPhp = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
            $configuracionOpenssl = is_file($configuracionJuntoAlPhp) ? $configuracionJuntoAlPhp : null;
        }
        $opcionesCertificado = ['digest_alg' => 'sha256'];
        if (is_string($configuracionOpenssl)) {
            $opcionesCertificado['config'] = $configuracionOpenssl;
        }

        $opcionesClave = [
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ];
        if (is_string($configuracionOpenssl)) {
            $opcionesClave['config'] = $configuracionOpenssl;
        }
        $clave = openssl_pkey_new($opcionesClave);
        $this->assertNotFalse($clave);

        $solicitud = openssl_csr_new(['commonName' => 'CAMDIX-ERP local test only'], $clave, $opcionesCertificado);
        $this->assertNotFalse($solicitud);
        $certificado = openssl_csr_sign($solicitud, null, $clave, 1, $opcionesCertificado);
        $this->assertNotFalse($certificado);

        $clavePrivada = '';
        $certificadoPem = '';
        $opcionesExportacion = is_string($configuracionOpenssl) ? ['config' => $configuracionOpenssl] : [];
        $this->assertTrue(openssl_pkey_export($clave, $clavePrivada, null, $opcionesExportacion));
        $this->assertTrue(openssl_x509_export($certificado, $certificadoPem));

        return [$clavePrivada, $certificadoPem];
    }
}
