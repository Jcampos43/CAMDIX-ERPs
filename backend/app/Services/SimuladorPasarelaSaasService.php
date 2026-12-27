<?php

namespace App\Services;

use App\Contracts\PasarelaSaasPruebaAdapter;
use App\Models\AdministradorPlataforma;
use App\Models\Empresa;
use App\Models\EventoPasarelaSaasPrueba;
use App\Models\PlanSuscripcion;
use App\Models\SuscripcionEmpresa;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SimuladorPasarelaSaasService
{
    public function __construct(
        private readonly PasarelaSaasPruebaAdapter $adapter,
        private readonly SuscripcionSaasService $suscripciones,
    ) {}

    /** @param array<string, mixed> $datos @return array<string, mixed> */
    public function simular(array $datos, AdministradorPlataforma $administrador): array
    {
        $this->exigirDisponible();
        $mensaje = $this->normalizarMensaje([
            'proveedor' => 'simulador_local',
            'evento_id' => $datos['evento_id'] ?? null,
            'tipo_evento' => $datos['tipo_evento'] ?? null,
            'empresa_id' => $datos['empresa_id'] ?? null,
            ...array_filter([
                'plan_id' => $datos['plan_id'] ?? null,
                'periodicidad' => $datos['periodicidad'] ?? null,
                'suscripcion_empresa_id' => $datos['suscripcion_empresa_id'] ?? null,
                'modo_cancelacion' => $datos['modo_cancelacion'] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
        ]);
        $this->exigirEmpresaPermitida((int) $mensaje['empresa_id']);
        $contenido = $this->adapter->serializar($mensaje);

        // The UI asks the trusted platform backend to sign; the signing key never reaches the browser.
        return $this->procesarWebhook($contenido, $this->adapter->firmar($contenido), $administrador);
    }

    /** @return array<string, mixed> */
    public function procesarWebhook(string $contenido, string $firma, AdministradorPlataforma $administrador): array
    {
        $this->exigirDisponible();

        if (! $this->adapter->verificar($contenido, $firma)) {
            throw new HttpException(401, 'La firma del evento del simulador no es válida.');
        }

        try {
            $decodificado = json_decode($contenido, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpException(422, 'El mensaje firmado del simulador no contiene JSON válido.');
        }

        if (! is_array($decodificado)) {
            throw new HttpException(422, 'El mensaje firmado del simulador no tiene una estructura válida.');
        }

        $mensaje = $this->normalizarMensaje($decodificado);
        $this->exigirEmpresaPermitida((int) $mensaje['empresa_id']);
        $hashPayload = hash('sha256', $this->adapter->serializar($mensaje));

        try {
            return DB::transaction(function () use ($mensaje, $hashPayload, $administrador): array {
                $previo = EventoPasarelaSaasPrueba::query()
                    ->where('proveedor', $mensaje['proveedor'])
                    ->where('evento_id', $mensaje['evento_id'])
                    ->first();

                if ($previo !== null) {
                    return $this->resultadoRepetido($previo, $hashPayload);
                }

                $empresa = Empresa::query()->whereKey($mensaje['empresa_id'])->lockForUpdate()->firstOrFail();
                $previo = EventoPasarelaSaasPrueba::query()
                    ->where('proveedor', $mensaje['proveedor'])
                    ->where('evento_id', $mensaje['evento_id'])
                    ->first();

                if ($previo !== null) {
                    return $this->resultadoRepetido($previo, $hashPayload);
                }

                [$suscripcion, $resultado] = $mensaje['tipo_evento'] === 'suscripcion.renovada'
                    ? $this->renovar($empresa, $mensaje, $administrador)
                    : $this->cancelar($empresa, $mensaje, $administrador);

                EventoPasarelaSaasPrueba::query()->create([
                    'proveedor' => $mensaje['proveedor'],
                    'evento_id' => $mensaje['evento_id'],
                    'tipo_evento' => $mensaje['tipo_evento'],
                    'empresa_id' => $empresa->getKey(),
                    'suscripcion_empresa_id' => $suscripcion->getKey(),
                    'administrador_plataforma_id' => $administrador->getKey(),
                    'hash_payload' => $hashPayload,
                    'resultado' => $resultado,
                    'procesado_en' => now(),
                    'created_at' => now(),
                ]);

                return [...$resultado, 'repetido' => false];
            }, attempts: 3);
        } catch (QueryException $error) {
            // A competing request may win the provider/event unique index. Its committed result is authoritative.
            $previo = EventoPasarelaSaasPrueba::query()
                ->where('proveedor', $mensaje['proveedor'])
                ->where('evento_id', $mensaje['evento_id'])
                ->first();

            if ($previo === null) {
                throw $error;
            }

            return $this->resultadoRepetido($previo, $hashPayload);
        }
    }

    /** @param array<string, mixed> $entrada @return array<string, mixed> */
    private function normalizarMensaje(array $entrada): array
    {
        $datos = Validator::make($entrada, [
            'proveedor' => ['required', Rule::in(['simulador_local'])],
            'evento_id' => ['required', 'uuid'],
            'tipo_evento' => ['required', Rule::in(['suscripcion.renovada', 'suscripcion.cancelada'])],
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'plan_id' => ['required_if:tipo_evento,suscripcion.renovada', 'prohibited_unless:tipo_evento,suscripcion.renovada', 'integer', 'exists:planes_suscripcion,id'],
            'periodicidad' => ['required_if:tipo_evento,suscripcion.renovada', 'prohibited_unless:tipo_evento,suscripcion.renovada', Rule::in(['mensual', 'anual'])],
            'suscripcion_empresa_id' => ['required_if:tipo_evento,suscripcion.cancelada', 'prohibited_unless:tipo_evento,suscripcion.cancelada', 'integer'],
            'modo_cancelacion' => ['required_if:tipo_evento,suscripcion.cancelada', 'prohibited_unless:tipo_evento,suscripcion.cancelada', Rule::in(['fin_periodo', 'inmediata'])],
        ])->validate();

        $esperadas = ['proveedor', 'evento_id', 'tipo_evento', 'empresa_id'];
        $esperadas = $datos['tipo_evento'] === 'suscripcion.renovada'
            ? [...$esperadas, 'plan_id', 'periodicidad']
            : [...$esperadas, 'suscripcion_empresa_id', 'modo_cancelacion'];
        $inesperadas = array_diff(array_keys($entrada), $esperadas);

        if ($inesperadas !== []) {
            throw new HttpException(422, 'El evento contiene campos que el simulador no admite.');
        }

        $normalizado = [
            'proveedor' => 'simulador_local',
            'evento_id' => strtolower((string) $datos['evento_id']),
            'tipo_evento' => $datos['tipo_evento'],
            'empresa_id' => (int) $datos['empresa_id'],
        ];

        if ($datos['tipo_evento'] === 'suscripcion.renovada') {
            $normalizado['plan_id'] = (int) $datos['plan_id'];
            $normalizado['periodicidad'] = $datos['periodicidad'];
        } else {
            $normalizado['suscripcion_empresa_id'] = (int) $datos['suscripcion_empresa_id'];
            $normalizado['modo_cancelacion'] = $datos['modo_cancelacion'];
        }

        return $normalizado;
    }

    /** @param array<string, mixed> $mensaje @return array{SuscripcionEmpresa, array<string, mixed>} */
    private function renovar(Empresa $empresa, array $mensaje, AdministradorPlataforma $administrador): array
    {
        $plan = PlanSuscripcion::query()->whereKey($mensaje['plan_id'])->lockForUpdate()->firstOrFail();
        $suscripcion = $this->suscripciones->activar(
            $empresa,
            $plan,
            $mensaje['periodicidad'],
            $mensaje['evento_id'],
            'Simulación local de renovación; no se realizó ningún cobro.',
            $administrador,
            renovar: true,
        );
        $resultado = [
            'simulacion' => true,
            'mensaje' => 'Renovación simulada y registrada sin procesar pagos.',
            'evento_id' => $mensaje['evento_id'],
            'tipo_evento' => $mensaje['tipo_evento'],
            'suscripcion' => $this->resumen($suscripcion),
        ];

        return [$suscripcion, $resultado];
    }

    /** @param array<string, mixed> $mensaje @return array{SuscripcionEmpresa, array<string, mixed>} */
    private function cancelar(Empresa $empresa, array $mensaje, AdministradorPlataforma $administrador): array
    {
        $suscripcion = SuscripcionEmpresa::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($mensaje['suscripcion_empresa_id'])
            ->lockForUpdate()
            ->firstOrFail();
        $ahora = now();
        $estadoAnterior = $suscripcion->estado;
        $efectivaAnterior = $suscripcion->cancelacion_efectiva_en;

        if ($suscripcion->estado === 'cancelada') {
            $cambio = false;
        } elseif (! in_array($suscripcion->estado, ['prueba', 'activa', 'cancelacion_pendiente'], true)
            || $suscripcion->fecha_inicio->isAfter($ahora)
            || $suscripcion->fecha_fin->lessThanOrEqualTo($ahora)) {
            throw new HttpException(409, 'Solo se puede cancelar una suscripción vigente en la empresa seleccionada.');
        } elseif ($mensaje['modo_cancelacion'] === 'fin_periodo') {
            $cambio = $suscripcion->estado !== 'cancelacion_pendiente';

            if ($cambio) {
                $suscripcion->forceFill([
                    'estado' => 'cancelacion_pendiente',
                    'cancelacion_modo' => 'fin_periodo',
                    'cancelacion_solicitada_en' => $ahora,
                    'cancelacion_efectiva_en' => $suscripcion->fecha_fin,
                ])->save();
            }
        } else {
            $cambio = true;
            $suscripcion->forceFill([
                'estado' => 'cancelada',
                'cancelacion_modo' => 'inmediata',
                'cancelacion_solicitada_en' => $ahora,
                'cancelacion_efectiva_en' => $ahora,
            ])->save();
        }

        if ($cambio) {
            $suscripcion->refresh();
            $suscripcion->auditorias()->create([
                'administrador_plataforma_id' => $administrador->getKey(),
                'empresa_id' => $empresa->getKey(),
                'accion' => $mensaje['modo_cancelacion'] === 'inmediata'
                    ? 'simular_cancelacion_inmediata'
                    : 'simular_cancelacion_fin_periodo',
                'motivo' => 'Cancelación simulada localmente; no se realizó ningún cobro ni reembolso.',
                'datos_anteriores' => ['estado' => $estadoAnterior, 'cancelacion_efectiva_en' => $efectivaAnterior],
                'datos_nuevos' => [
                    'estado' => $suscripcion->estado,
                    'cancelacion_modo' => $suscripcion->cancelacion_modo,
                    'cancelacion_efectiva_en' => $suscripcion->cancelacion_efectiva_en,
                    'fecha_fin_original' => $suscripcion->fecha_fin,
                ],
            ]);
        }

        return [$suscripcion, [
            'simulacion' => true,
            'mensaje' => $cambio ? 'Cancelación simulada y auditada.' : 'La suscripción ya estaba cancelada o programada.',
            'evento_id' => $mensaje['evento_id'],
            'tipo_evento' => $mensaje['tipo_evento'],
            'suscripcion' => $this->resumen($suscripcion),
        ]];
    }

    /** @return array<string, mixed> */
    private function resumen(SuscripcionEmpresa $suscripcion): array
    {
        return [
            'id' => $suscripcion->getKey(),
            'plan_nombre' => $suscripcion->plan_nombre,
            'estado' => $suscripcion->estado,
            'moneda' => $suscripcion->moneda,
            'precio' => $suscripcion->precio,
            'fecha_inicio' => $suscripcion->fecha_inicio,
            'fecha_fin' => $suscripcion->fecha_fin,
            'cancelacion_modo' => $suscripcion->cancelacion_modo,
            'cancelacion_efectiva_en' => $suscripcion->cancelacion_efectiva_en,
        ];
    }

    /** @return array<string, mixed> */
    private function resultadoRepetido(EventoPasarelaSaasPrueba $evento, string $hashPayload): array
    {
        if (! hash_equals($evento->hash_payload, $hashPayload)) {
            throw new HttpException(409, 'El identificador del evento ya fue usado con otro contenido.');
        }

        return [...$evento->resultado, 'repetido' => true];
    }

    public function exigirDisponible(): void
    {
        if (! app()->environment(['local', 'testing'])
            || ! (bool) config('saas_simulador.habilitado', false)
            || strlen((string) config('saas_simulador.clave_firma', '')) < 32
            || $this->empresasPermitidas() === []
            || ! $this->baseDatosPermitida()) {
            throw new HttpException(404, 'El simulador local de pagos SaaS no está habilitado.');
        }
    }

    public function exigirEmpresaPermitida(int $empresaId): void
    {
        $this->exigirDisponible();

        if (! in_array($empresaId, $this->empresasPermitidas(), true)) {
            throw new HttpException(404, 'El simulador solo puede operar sobre una empresa ficticia configurada para pruebas.');
        }
    }

    /** @return list<int> */
    private function empresasPermitidas(): array
    {
        return array_values(array_unique(array_map('intval', config('saas_simulador.empresas_permitidas', []))));
    }

    private function baseDatosPermitida(): bool
    {
        $conexion = (string) config('database.default');
        $nombre = strtolower((string) config('database.connections.'.$conexion.'.database', ''));

        return $nombre !== 'camdix_erp';
    }
}
