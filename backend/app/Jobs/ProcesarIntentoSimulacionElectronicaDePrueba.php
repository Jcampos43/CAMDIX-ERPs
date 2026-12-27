<?php

namespace App\Jobs;

use App\Models\Empresa;
use App\Models\IntentoSimulacionDocumentoElectronico;
use App\Models\SimulacionDocumentoElectronico;
use App\Services\FacturacionElectronica\AdaptadorElectronicoDePrueba;
use App\Services\FacturacionElectronica\CpePruebaLocalGuard;
use App\Services\FacturacionElectronica\ProcesadorRespuestaElectronicaDePruebaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcesarIntentoSimulacionElectronicaDePrueba implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 15];

    public function __construct(
        public readonly int $empresaId,
        public readonly int $documentoId,
        public readonly int $simulacionId,
        public readonly int $intentoId,
    ) {}

    public function handle(
        CpePruebaLocalGuard $guardia,
        AdaptadorElectronicoDePrueba $adaptador,
        ProcesadorRespuestaElectronicaDePruebaService $procesador,
    ): void {
        $guardia->exigirHabilitado();
        $empresa = Empresa::query()->whereKey($this->empresaId)->firstOrFail();
        $guardia->exigirEmpresaPermitida($empresa);

        DB::transaction(function () use ($empresa, $adaptador, $procesador): void {
            $empresa->documentosFinancierosVenta()
                ->whereKey($this->documentoId)
                ->lockForUpdate()
                ->firstOrFail();

            $simulacion = SimulacionDocumentoElectronico::query()
                ->where('empresa_id', $this->empresaId)
                ->where('documento_financiero_venta_id', $this->documentoId)
                ->whereKey($this->simulacionId)
                ->lockForUpdate()
                ->firstOrFail();

            $intento = $simulacion->intentos()
                ->where('empresa_id', $this->empresaId)
                ->whereKey($this->intentoId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($intento->estado !== 'pendiente_simulado') {
                return;
            }

            if ($simulacion->estado !== 'procesando_simulado'
                || $simulacion->cantidad_intentos !== $intento->numero_intento) {
                $this->marcarError($simulacion, $intento);

                return;
            }

            $membresiaActiva = DB::table('empresa_usuario')
                ->where('empresa_id', $this->empresaId)
                ->where('user_id', $intento->usuario_id)
                ->where('activo', true)
                ->exists();

            if (! $membresiaActiva) {
                $this->marcarError($simulacion, $intento);

                return;
            }

            $respuestaCruda = $adaptador->responderIntentoPorHash(
                $simulacion->hash_entrada,
                $simulacion->hash_firma_prueba,
                $simulacion->clave_idempotencia_hash,
                $intento->numero_intento,
            );
            $respuesta = $procesador->procesar($respuestaCruda);

            $intento->forceFill([
                'estado' => $respuesta['estado'],
                'referencia_simulada' => $respuesta['referencia'],
                'codigo_simulado' => $respuesta['codigo'],
                'mensaje_simulado' => $respuesta['mensaje'],
                'hash_respuesta_sintetica' => hash('sha256', $respuestaCruda),
            ])->save();

            $simulacion->forceFill([
                'estado' => $respuesta['estado'],
                'referencia_simulada' => $respuesta['referencia'],
            ])->save();
        });
    }

    public function failed(?Throwable $exception): void
    {
        try {
            $guardia = app(CpePruebaLocalGuard::class);
            $guardia->exigirHabilitado();
            $empresa = Empresa::query()->whereKey($this->empresaId)->first();
            if ($empresa === null) {
                return;
            }
            $guardia->exigirEmpresaPermitida($empresa);

            DB::transaction(function (): void {
                $simulacion = SimulacionDocumentoElectronico::query()
                    ->where('empresa_id', $this->empresaId)
                    ->where('documento_financiero_venta_id', $this->documentoId)
                    ->whereKey($this->simulacionId)
                    ->lockForUpdate()
                    ->first();

                if ($simulacion === null) {
                    return;
                }

                $intento = $simulacion->intentos()
                    ->where('empresa_id', $this->empresaId)
                    ->whereKey($this->intentoId)
                    ->lockForUpdate()
                    ->first();

                if ($intento === null || $intento->estado !== 'pendiente_simulado') {
                    return;
                }

                $this->marcarError($simulacion, $intento);
            });
        } catch (Throwable) {
            // Failure bookkeeping is best-effort and must not leak queue payload details.
        }
    }

    private function marcarError(
        SimulacionDocumentoElectronico $simulacion,
        IntentoSimulacionDocumentoElectronico $intento,
    ): void {
        $intento->forceFill([
            'estado' => 'error_simulado',
            'referencia_simulada' => 'PRUEBA-ERROR-'.strtoupper(substr(hash('sha256', (string) $intento->clave_reintento_hash), 0, 8)),
            'codigo_simulado' => 'ERROR_TRABAJO_PRUEBA',
            'mensaje_simulado' => 'El trabajo local de simulación falló; puede reintentarse de forma manual.',
            'hash_respuesta_sintetica' => hash('sha256', 'error_trabajo_prueba|'.$intento->clave_reintento_hash),
        ])->save();

        if ($simulacion->cantidad_intentos === $intento->numero_intento) {
            $simulacion->forceFill([
                'estado' => 'error_simulado',
                'referencia_simulada' => $intento->referencia_simulada,
            ])->save();
        }
    }
}
