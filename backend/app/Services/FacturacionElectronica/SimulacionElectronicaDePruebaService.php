<?php

namespace App\Services\FacturacionElectronica;

use RuntimeException;

class SimulacionElectronicaDePruebaService
{
    public function __construct(
        private readonly FirmaDigitalDePruebaService $firmador,
        private readonly AdaptadorElectronicoDePrueba $adaptador,
        private readonly ProcesadorRespuestaElectronicaDePruebaService $procesador,
    ) {}

    public function ejecutar(string $xml, string $clavePrivadaPem, string $certificadoPem, string $claveIdempotencia): array
    {
        if (! app()->environment(['local', 'testing']) || config('cpe_prueba.habilitada') !== true) {
            throw new RuntimeException('La simulación electrónica está deshabilitada fuera de una habilitación local explícita.');
        }

        $firma = $this->firmador->firmar($xml, $clavePrivadaPem, $certificadoPem);
        $contenidoRespuesta = $this->adaptador->enviar($xml, $firma['firma_base64'], $claveIdempotencia);

        return [
            'modo' => 'simulacion_local_en_memoria',
            'es_simulacion' => true,
            'emision_fiscal_habilitada' => false,
            'xml_persistido' => false,
            'historial_persistido' => false,
            'firma' => $firma,
            'respuesta' => $this->procesador->procesar($contenidoRespuesta),
        ];
    }
}
