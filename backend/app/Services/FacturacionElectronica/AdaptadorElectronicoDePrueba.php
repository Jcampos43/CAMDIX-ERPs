<?php

namespace App\Services\FacturacionElectronica;

interface AdaptadorElectronicoDePrueba
{
    /**
     * Simulate a provider request. Implementations must never perform network I/O.
     * The returned envelope is a CAMDIX test response, not a SUNAT CDR.
     */
    public function enviar(string $xml, string $firmaBase64, string $claveIdempotencia): string;

    /** Return a deterministic, synthetic response for one recorded attempt. */
    public function responderIntentoPorHash(string $hashEntrada, string $hashFirma, string $hashClaveIdempotencia, int $numeroIntento): string;
}
