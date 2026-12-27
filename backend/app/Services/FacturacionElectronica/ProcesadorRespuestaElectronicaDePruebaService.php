<?php

namespace App\Services\FacturacionElectronica;

use InvalidArgumentException;
use JsonException;

class ProcesadorRespuestaElectronicaDePruebaService
{
    public function procesar(string $contenido): array
    {
        $maximo = (int) config('cpe_prueba.tamano_maximo_respuesta_bytes', 1024 * 1024);
        if ($contenido === '' || strlen($contenido) > $maximo) {
            throw new InvalidArgumentException('La respuesta de prueba está vacía o supera su límite.');
        }

        try {
            $datos = json_decode($contenido, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('La respuesta sintética de prueba no es JSON válido.');
        }

        if (! is_array($datos)
            || ($datos['tipo'] ?? null) !== 'respuesta_proveedor_cpe_prueba'
            || ($datos['version'] ?? null) !== 1
            || ($datos['es_simulacion'] ?? null) !== true
            || ($datos['cdr_fiscal'] ?? null) !== false
            || ! in_array($datos['estado'] ?? null, ['aceptado_simulado', 'rechazado_simulado', 'reintento_simulado'], true)
            || ! is_string($datos['referencia'] ?? null)
            || preg_match('/\APRUEBA-[A-F0-9]{16}\z/', $datos['referencia']) !== 1
            || ! is_int($datos['numero_intento'] ?? null)
            || $datos['numero_intento'] < 1
            || ! is_string($datos['codigo'] ?? null)
            || ! is_string($datos['mensaje'] ?? null)) {
            throw new InvalidArgumentException('La respuesta no coincide con el contrato de simulación CAMDIX.');
        }

        return [
            'es_simulacion' => true,
            'cdr_fiscal' => false,
            'estado' => $datos['estado'],
            'referencia' => $datos['referencia'],
            'numero_intento' => $datos['numero_intento'],
            'codigo' => $datos['codigo'],
            'mensaje' => $datos['mensaje'],
        ];
    }
}
