<?php

namespace App\Services\FacturacionElectronica;

use RuntimeException;

class CredencialesEfimerasDePruebaService
{
    /** @return array{clave_privada_pem:string,certificado_pem:string} */
    public function generar(): array
    {
        $configuracionOpenssl = getenv('OPENSSL_CONF');
        if (! is_string($configuracionOpenssl) || ! is_file($configuracionOpenssl)) {
            $candidato = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
            $configuracionOpenssl = is_file($candidato) ? $candidato : null;
        }

        $opciones = ['digest_alg' => 'sha256'];
        if (is_string($configuracionOpenssl)) {
            $opciones['config'] = $configuracionOpenssl;
        }

        $opcionesClave = [
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ];
        if (is_string($configuracionOpenssl)) {
            $opcionesClave['config'] = $configuracionOpenssl;
        }

        $clave = openssl_pkey_new($opcionesClave);
        if ($clave === false) {
            throw new RuntimeException('No se pudo crear la clave RSA efímera de prueba.');
        }

        $solicitud = openssl_csr_new(['commonName' => 'CAMDIX CPE local simulation only'], $clave, $opciones);
        $certificado = $solicitud === false ? false : openssl_csr_sign($solicitud, null, $clave, 1, $opciones);
        if ($certificado === false) {
            throw new RuntimeException('No se pudo crear el certificado efímero de prueba.');
        }

        $clavePrivadaPem = '';
        $certificadoPem = '';
        $opcionesExportacion = is_string($configuracionOpenssl) ? ['config' => $configuracionOpenssl] : [];
        if (! openssl_pkey_export($clave, $clavePrivadaPem, null, $opcionesExportacion)
            || ! openssl_x509_export($certificado, $certificadoPem)) {
            throw new RuntimeException('No se pudieron obtener las credenciales efímeras en memoria.');
        }

        return ['clave_privada_pem' => $clavePrivadaPem, 'certificado_pem' => $certificadoPem];
    }
}
