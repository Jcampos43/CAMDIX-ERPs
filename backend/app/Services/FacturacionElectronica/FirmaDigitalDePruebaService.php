<?php

namespace App\Services\FacturacionElectronica;

use DOMDocument;
use InvalidArgumentException;

class FirmaDigitalDePruebaService
{
    public function firmar(string $xml, string $clavePrivadaPem, string $certificadoPem): array
    {
        $this->validarXmlSeguro($xml);

        $clave = openssl_pkey_get_private($clavePrivadaPem);
        $certificado = openssl_x509_read($certificadoPem);
        if ($clave === false || $certificado === false) {
            throw new InvalidArgumentException('La clave o el certificado de prueba no se pudo analizar.');
        }

        $detallesClave = openssl_pkey_get_details($clave);
        $clavePublicaCertificado = openssl_pkey_get_public($certificado);
        $detallesCertificado = $clavePublicaCertificado === false
            ? false
            : openssl_pkey_get_details($clavePublicaCertificado);

        if (! is_array($detallesClave)
            || ! is_array($detallesCertificado)
            || ($detallesClave['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || ($detallesCertificado['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || ! is_string($detallesClave['key'] ?? null)
            || ! is_string($detallesCertificado['key'] ?? null)
            || ! hash_equals(trim($detallesClave['key']), trim($detallesCertificado['key']))) {
            throw new InvalidArgumentException('La clave privada no corresponde al certificado de prueba o no es RSA.');
        }

        $firma = '';
        if (! openssl_sign($xml, $firma, $clave, OPENSSL_ALGO_SHA256)) {
            throw new InvalidArgumentException('No se pudo generar la firma RSA de prueba.');
        }

        $huella = openssl_x509_fingerprint($certificado, 'sha256');
        if (! is_string($huella)) {
            throw new InvalidArgumentException('No se pudo calcular la huella del certificado de prueba.');
        }

        return [
            'es_simulacion' => true,
            'formato' => 'firma_detached_de_prueba_no_xmldsig_ni_xades',
            'algoritmo' => 'sha256WithRSAEncryption',
            'digest_sha256' => hash('sha256', $xml),
            'firma_base64' => base64_encode($firma),
            'huella_certificado_sha256' => strtolower($huella),
            'certificado_confiable' => false,
        ];
    }

    public function verificar(string $xml, string $firmaBase64, string $certificadoPem): bool
    {
        $this->validarXmlSeguro($xml);

        $firma = base64_decode($firmaBase64, true);
        $certificado = openssl_x509_read($certificadoPem);
        if (! is_string($firma) || $certificado === false) {
            return false;
        }

        $clavePublica = openssl_pkey_get_public($certificado);
        if ($clavePublica === false) {
            return false;
        }

        return openssl_verify($xml, $firma, $clavePublica, OPENSSL_ALGO_SHA256) === 1;
    }

    private function validarXmlSeguro(string $xml): void
    {
        $maximo = (int) config('cpe_prueba.tamano_maximo_xml_bytes', 5 * 1024 * 1024);
        if ($xml === '' || strlen($xml) > $maximo) {
            throw new InvalidArgumentException('El XML está vacío o supera el límite configurado para la prueba.');
        }

        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            throw new InvalidArgumentException('El XML de prueba no puede contener DTD ni ENTITY.');
        }

        $documento = new DOMDocument('1.0', 'UTF-8');
        $documento->resolveExternals = false;
        $documento->substituteEntities = false;
        $erroresAnteriores = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            if (! $documento->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS) || $documento->doctype !== null) {
                throw new InvalidArgumentException('El XML de prueba no es XML seguro y bien formado.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresAnteriores);
        }
    }
}
