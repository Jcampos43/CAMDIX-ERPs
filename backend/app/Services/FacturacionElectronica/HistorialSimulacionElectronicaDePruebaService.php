<?php

namespace App\Services\FacturacionElectronica;

use App\Jobs\ProcesarIntentoSimulacionElectronicaDePrueba;
use App\Models\DocumentoFinancieroVenta;
use App\Models\Empresa;
use App\Models\IntentoSimulacionDocumentoElectronico;
use App\Models\SimulacionDocumentoElectronico;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class HistorialSimulacionElectronicaDePruebaService
{
    public function __construct(
        private readonly CpePruebaLocalGuard $guardia,
        private readonly CredencialesEfimerasDePruebaService $credenciales,
        private readonly FirmaDigitalDePruebaService $firmador,
    ) {}

    public function simular(Empresa $empresa, int $documentoId, User $usuario, string $xml, string $claveIdempotencia): SimulacionDocumentoElectronico
    {
        $this->guardia->exigirEmpresaPermitida($empresa);
        $this->validarClaveIdempotencia($claveIdempotencia);
        if ($xml === '' || strlen($xml) > (int) config('cpe_prueba.tamano_maximo_xml_bytes', 5 * 1024 * 1024)) {
            throw new InvalidArgumentException('El XML de simulación está vacío o supera el límite de 5 MB.');
        }

        $hashEntrada = hash('sha256', $xml);
        $hashClave = hash('sha256', $claveIdempotencia);

        return DB::transaction(function () use ($empresa, $documentoId, $usuario, $xml, $hashEntrada, $hashClave): SimulacionDocumentoElectronico {
            /** @var DocumentoFinancieroVenta $documento */
            $documento = $empresa->documentosFinancierosVenta()
                ->whereKey($documentoId)
                ->lockForUpdate()
                ->firstOrFail();

            $existente = SimulacionDocumentoElectronico::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('documento_financiero_venta_id', $documento->getKey())
                ->where('clave_idempotencia_hash', $hashClave)
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                if (! hash_equals($existente->hash_entrada, $hashEntrada)) {
                    abort(409, 'La clave de idempotencia ya se usó con otro XML.');
                }

                $intentoPendiente = $existente->intentos()
                    ->where('estado', 'pendiente_simulado')
                    ->latest('numero_intento')
                    ->first();
                if ($intentoPendiente !== null) {
                    dispatch(new ProcesarIntentoSimulacionElectronicaDePrueba(
                        (int) $empresa->getKey(),
                        $documentoId,
                        (int) $existente->getKey(),
                        (int) $intentoPendiente->getKey(),
                    ))->afterCommit();
                }

                return $existente->load('intentos');
            }

            $credenciales = $this->credenciales->generar();
            $firma = $this->firmador->firmar($xml, $credenciales['clave_privada_pem'], $credenciales['certificado_pem']);
            $hashFirma = hash('sha256', $firma['firma_base64']);
            $huellaCertificado = $firma['huella_certificado_sha256'];
            $version = (int) SimulacionDocumentoElectronico::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('documento_financiero_venta_id', $documento->getKey())
                ->max('version') + 1;

            $simulacion = SimulacionDocumentoElectronico::query()->create([
                'empresa_id' => $empresa->getKey(),
                'documento_financiero_venta_id' => $documento->getKey(),
                'usuario_id' => $usuario->getKey(),
                'version' => $version,
                'clave_idempotencia_hash' => $hashClave,
                'hash_entrada' => $hashEntrada,
                'hash_firma_prueba' => $hashFirma,
                'huella_certificado_prueba' => $huellaCertificado,
                'estado' => 'procesando_simulado',
                'referencia_simulada' => null,
                'cantidad_intentos' => 1,
                'es_simulacion' => true,
            ]);

            $claveIntento = hash('sha256', 'inicio|'.$hashClave);
            $intento = $this->registrarIntentoPendiente($empresa, $simulacion, $usuario, 1, $claveIntento);
            dispatch(new ProcesarIntentoSimulacionElectronicaDePrueba(
                (int) $empresa->getKey(),
                (int) $documento->getKey(),
                (int) $simulacion->getKey(),
                (int) $intento->getKey(),
            ))->afterCommit();

            return $simulacion->fresh('intentos');
        });
    }

    public function reintentar(Empresa $empresa, int $documentoId, int $simulacionId, User $usuario, string $claveIdempotencia): SimulacionDocumentoElectronico
    {
        $this->guardia->exigirEmpresaPermitida($empresa);
        $this->validarClaveIdempotencia($claveIdempotencia);
        $hashClaveIntento = hash('sha256', $claveIdempotencia);

        return DB::transaction(function () use ($empresa, $documentoId, $simulacionId, $usuario, $hashClaveIntento): SimulacionDocumentoElectronico {
            $documentoExiste = $empresa->documentosFinancierosVenta()->whereKey($documentoId)->exists();
            abort_unless($documentoExiste, 404);

            $simulacion = SimulacionDocumentoElectronico::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('documento_financiero_venta_id', $documentoId)
                ->whereKey($simulacionId)
                ->lockForUpdate()
                ->firstOrFail();

            $intentoExistente = $simulacion->intentos()
                ->where('clave_reintento_hash', $hashClaveIntento)
                ->first();
            if ($intentoExistente !== null) {
                if ($intentoExistente->estado === 'pendiente_simulado') {
                    dispatch(new ProcesarIntentoSimulacionElectronicaDePrueba(
                        (int) $empresa->getKey(),
                        $documentoId,
                        (int) $simulacion->getKey(),
                        (int) $intentoExistente->getKey(),
                    ))->afterCommit();
                }

                return $simulacion->load('intentos');
            }

            if (! in_array($simulacion->estado, ['reintento_simulado', 'error_simulado'], true)) {
                return $simulacion->load('intentos');
            }

            $maximo = max(1, (int) config('cpe_prueba.intentos_maximos', 5));
            if ($simulacion->cantidad_intentos >= $maximo) {
                return $simulacion->load('intentos');
            }

            $numeroIntento = $simulacion->cantidad_intentos + 1;
            $intento = $this->registrarIntentoPendiente(
                $empresa,
                $simulacion,
                $usuario,
                $numeroIntento,
                $hashClaveIntento,
            );
            $simulacion->forceFill([
                'usuario_id' => $usuario->getKey(),
                'estado' => 'procesando_simulado',
                'referencia_simulada' => null,
                'cantidad_intentos' => $numeroIntento,
            ])->save();
            dispatch(new ProcesarIntentoSimulacionElectronicaDePrueba(
                (int) $empresa->getKey(),
                $documentoId,
                (int) $simulacion->getKey(),
                (int) $intento->getKey(),
            ))->afterCommit();

            return $simulacion->fresh('intentos');
        });
    }

    private function registrarIntentoPendiente(
        Empresa $empresa,
        SimulacionDocumentoElectronico $simulacion,
        User $usuario,
        int $numeroIntento,
        string $hashClaveIntento,
    ): IntentoSimulacionDocumentoElectronico {
        return $simulacion->intentos()->create([
            'empresa_id' => $empresa->getKey(),
            'usuario_id' => $usuario->getKey(),
            'numero_intento' => $numeroIntento,
            'clave_reintento_hash' => $hashClaveIntento,
            'estado' => 'pendiente_simulado',
            'referencia_simulada' => 'PENDIENTE',
            'codigo_simulado' => 'SIMULACION_PENDIENTE',
            'mensaje_simulado' => 'Trabajo local en cola; todavía no hay respuesta sintética.',
            'hash_respuesta_sintetica' => hash('sha256', 'pendiente|'.$hashClaveIntento),
            'es_simulacion' => true,
        ]);
    }

    private function validarClaveIdempotencia(string $clave): void
    {
        if (preg_match('/\A[A-Za-z0-9._:-]{1,100}\z/', $clave) !== 1) {
            throw new InvalidArgumentException('La clave de idempotencia tiene un formato no admitido.');
        }
    }
}
