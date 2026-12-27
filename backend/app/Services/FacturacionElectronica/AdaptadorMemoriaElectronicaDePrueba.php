<?php

namespace App\Services\FacturacionElectronica;

use App\Exceptions\ConflictoIdempotenciaElectronicaDePruebaException;
use InvalidArgumentException;
use JsonException;

/** In-memory provider double. It intentionally has no HTTP client or persistence. */
class AdaptadorMemoriaElectronicaDePrueba implements AdaptadorElectronicoDePrueba
{
    private array $operaciones = [];

    private int $llamadas = 0;

    /**
     * @param  list<'aceptado_simulado'|'rechazado_simulado'|'reintento_simulado'>  $secuenciaEstados
     */
    public function __construct(private readonly array $secuenciaEstados = ['aceptado_simulado'])
    {
        if ($secuenciaEstados === []) {
            throw new InvalidArgumentException('La secuencia simulada debe incluir al menos un resultado.');
        }

        foreach ($secuenciaEstados as $estado) {
            if (! in_array($estado, ['aceptado_simulado', 'rechazado_simulado', 'reintento_simulado'], true)) {
                throw new InvalidArgumentException('La secuencia contiene un estado de prueba no admitido.');
            }
        }
    }

    public function enviar(string $xml, string $firmaBase64, string $claveIdempotencia): string
    {
        if (preg_match('/\A[A-Za-z0-9._:-]{1,100}\z/', $claveIdempotencia) !== 1) {
            throw new InvalidArgumentException('La clave de idempotencia de prueba tiene un formato no admitido.');
        }
        if ($xml === '' || base64_decode($firmaBase64, true) === false) {
            throw new InvalidArgumentException('El XML o la firma de prueba no son válidos.');
        }

        $hashSolicitud = hash('sha256', $xml."\0".$firmaBase64);
        if (isset($this->operaciones[$claveIdempotencia])
            && ! hash_equals($this->operaciones[$claveIdempotencia]['hash'], $hashSolicitud)) {
            throw new ConflictoIdempotenciaElectronicaDePruebaException('La clave de prueba ya se usó con otro contenido.');
        }

        if (isset($this->operaciones[$claveIdempotencia]['respuesta_final'])) {
            return $this->operaciones[$claveIdempotencia]['respuesta_final'];
        }

        $this->operaciones[$claveIdempotencia] ??= [
            'hash' => $hashSolicitud,
            'intentos' => 0,
            'respuesta_final' => null,
        ];
        $this->operaciones[$claveIdempotencia]['intentos']++;
        $this->llamadas++;

        $indiceEstado = min($this->operaciones[$claveIdempotencia]['intentos'] - 1, count($this->secuenciaEstados) - 1);
        $estado = $this->secuenciaEstados[$indiceEstado];
        $referencia = 'PRUEBA-'.strtoupper(substr(hash('sha256', $claveIdempotencia), 0, 16));
        $respuesta = $this->crearRespuesta($estado, $referencia);

        if ($estado !== 'reintento_simulado') {
            $this->operaciones[$claveIdempotencia]['respuesta_final'] = $respuesta;
        }

        return $respuesta;
    }

    public function cantidadLlamadas(): int
    {
        return $this->llamadas;
    }

    public function intentosPara(string $claveIdempotencia): int
    {
        return (int) ($this->operaciones[$claveIdempotencia]['intentos'] ?? 0);
    }

    public function responderIntentoPorHash(string $hashEntrada, string $hashFirma, string $hashClaveIdempotencia, int $numeroIntento): string
    {
        foreach ([$hashEntrada, $hashFirma, $hashClaveIdempotencia] as $hash) {
            if (preg_match('/\A[a-f0-9]{64}\z/i', $hash) !== 1) {
                throw new InvalidArgumentException('La solicitud sintética requiere huellas SHA-256.');
            }
        }
        if ($numeroIntento < 1) {
            throw new InvalidArgumentException('El número de intento de prueba debe ser positivo.');
        }

        $indiceEstado = min($numeroIntento - 1, count($this->secuenciaEstados) - 1);
        $estado = $this->secuenciaEstados[$indiceEstado];
        $referencia = 'PRUEBA-'.strtoupper(substr(hash('sha256', $hashClaveIdempotencia.'|'.$hashEntrada), 0, 16));

        return $this->crearRespuesta($estado, $referencia, $numeroIntento);
    }

    /** @throws JsonException */
    private function crearRespuesta(string $estado, string $referencia, int $numeroIntento = 1): string
    {
        return json_encode([
            'tipo' => 'respuesta_proveedor_cpe_prueba',
            'version' => 1,
            'es_simulacion' => true,
            'estado' => $estado,
            'referencia' => $referencia,
            'numero_intento' => $numeroIntento,
            'codigo' => match ($estado) {
                'aceptado_simulado' => 'PRUEBA-ACEPTADO',
                'rechazado_simulado' => 'PRUEBA-RECHAZADO',
                default => 'PRUEBA-REINTENTO',
            },
            'mensaje' => 'Respuesta sintética local; no es una respuesta ni CDR de SUNAT.',
            'cdr_fiscal' => false,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
