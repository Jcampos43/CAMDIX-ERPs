<?php

namespace App\Services;

use App\Models\AdministradorPlataforma;
use App\Models\AuditoriaSuscripcion;
use App\Models\ConfiguracionSaas;
use App\Models\Empresa;
use App\Models\PlanSuscripcion;
use App\Models\SuscripcionEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SuscripcionSaasService
{
    public function iniciarPrueba(Empresa $empresa): SuscripcionEmpresa
    {
        return DB::transaction(function () use ($empresa): SuscripcionEmpresa {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $existente = $bloqueada->suscripciones()->orderByDesc('id')->first();

            if ($existente !== null) {
                return $existente;
            }

            $configuracion = ConfiguracionSaas::query()->find(1);
            $dias = $configuracion?->dias_prueba ?? (int) config('suscripciones.dias_prueba_predeterminados', 15);
            $inicio = CarbonImmutable::now();

            return $bloqueada->suscripciones()->create([
                'tipo' => 'prueba',
                'estado' => 'prueba',
                'plan_nombre' => 'Periodo de prueba',
                'precio' => '0.00',
                'moneda' => $bloqueada->codigo_moneda ?: 'PEN',
                'fecha_inicio' => $inicio,
                'fecha_fin' => $inicio->addDays($dias),
            ]);
        });
    }

    public function suscripcionActual(Empresa $empresa): ?SuscripcionEmpresa
    {
        $ahora = CarbonImmutable::now();

        return $empresa->suscripciones()
            ->where('fecha_inicio', '<=', $ahora)
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id')
            ->first()
            ?? $empresa->suscripciones()->orderByDesc('fecha_inicio')->orderByDesc('id')->first();
    }

    /** @return array<string, mixed> */
    public function estado(Empresa $empresa): array
    {
        $suscripcion = $this->suscripcionActual($empresa);
        $ahora = CarbonImmutable::now();
        $cancelada = $suscripcion !== null && (
            $suscripcion->estado === 'cancelada'
            || ($suscripcion->estado === 'cancelacion_pendiente'
                && $suscripcion->cancelacion_efectiva_en !== null
                && $suscripcion->cancelacion_efectiva_en->lessThanOrEqualTo($ahora))
        );
        $vigente = $suscripcion !== null
            && $suscripcion->fecha_inicio->lessThanOrEqualTo($ahora)
            && $suscripcion->fecha_fin->greaterThan($ahora)
            && in_array($suscripcion->estado, ['prueba', 'activa', 'cancelacion_pendiente'], true)
            && ! $cancelada;

        return [
            'estado' => $suscripcion === null ? 'sin_suscripcion' : ($cancelada ? 'cancelada' : ($vigente ? $suscripcion->estado : 'vencida')),
            'puede_escribir' => $vigente && (bool) $empresa->activo,
            'solo_lectura' => ! $vigente || ! (bool) $empresa->activo,
            'limites' => $suscripcion?->limites ?? [],
            'modulos_habilitados' => $suscripcion !== null && array_key_exists('modulos', $suscripcion->limites ?? [])
                ? $suscripcion->limites['modulos']
                : null,
            'suscripcion' => $suscripcion === null ? null : [
                'id' => $suscripcion->getKey(),
                'tipo' => $suscripcion->tipo,
                'plan' => $suscripcion->plan_nombre,
                'periodicidad' => $suscripcion->periodicidad,
                'precio' => $suscripcion->precio,
                'moneda' => $suscripcion->moneda,
                'fecha_inicio' => $suscripcion->fecha_inicio,
                'fecha_fin' => $suscripcion->fecha_fin,
                'cancelacion_modo' => $suscripcion->cancelacion_modo,
                'cancelacion_solicitada_en' => $suscripcion->cancelacion_solicitada_en,
                'cancelacion_efectiva_en' => $suscripcion->cancelacion_efectiva_en,
            ],
        ];
    }

    public function exigirEscritura(Empresa $empresa): void
    {
        if (! $this->estado($empresa)['puede_escribir']) {
            throw new HttpException(403, 'La suscripción no está vigente. La empresa conserva acceso de solo lectura; contacta a la administración de plataforma para renovarla.');
        }
    }

    /** @param array<string, mixed> $datos */
    public function actualizarPlan(PlanSuscripcion $plan, array $datos, AdministradorPlataforma $administrador, string $motivo): PlanSuscripcion
    {
        return DB::transaction(function () use ($plan, $datos, $administrador, $motivo): PlanSuscripcion {
            $bloqueado = PlanSuscripcion::query()->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
            $anteriores = $bloqueado->only(['nombre', 'descripcion', 'precio_mensual', 'precio_anual', 'moneda', 'limites', 'activo']);
            $bloqueado->fill($datos)->save();

            AuditoriaSuscripcion::query()->create([
                'administrador_plataforma_id' => $administrador->getKey(),
                'accion' => 'actualizar_plan',
                'motivo' => $motivo,
                'datos_anteriores' => $anteriores,
                'datos_nuevos' => $bloqueado->only(['nombre', 'descripcion', 'precio_mensual', 'precio_anual', 'moneda', 'limites', 'activo']),
            ]);

            return $bloqueado->refresh();
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizarConfiguracion(array $datos, AdministradorPlataforma $administrador, string $motivo): ConfiguracionSaas
    {
        return DB::transaction(function () use ($datos, $administrador, $motivo): ConfiguracionSaas {
            $configuracion = ConfiguracionSaas::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $anterior = ['dias_prueba' => $configuracion->dias_prueba];
            $configuracion->forceFill([
                'dias_prueba' => $datos['dias_prueba'],
                'actualizado_por' => $administrador->getKey(),
            ])->save();

            AuditoriaSuscripcion::query()->create([
                'administrador_plataforma_id' => $administrador->getKey(),
                'accion' => 'actualizar_configuracion',
                'motivo' => $motivo,
                'datos_anteriores' => $anterior,
                'datos_nuevos' => ['dias_prueba' => $configuracion->dias_prueba],
            ]);

            return $configuracion->refresh();
        });
    }

    public function activar(
        Empresa $empresa,
        PlanSuscripcion $plan,
        string $periodicidad,
        string $claveIdempotencia,
        string $motivo,
        AdministradorPlataforma $administrador,
        bool $renovar = false,
    ): SuscripcionEmpresa {
        return DB::transaction(function () use ($empresa, $plan, $periodicidad, $claveIdempotencia, $motivo, $administrador, $renovar): SuscripcionEmpresa {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $planBloqueado = PlanSuscripcion::query()->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
            $precioCampo = $periodicidad === 'mensual' ? 'precio_mensual' : 'precio_anual';
            $precio = $planBloqueado->{$precioCampo};

            if (! $planBloqueado->activo || $precio === null) {
                throw new HttpException(409, 'El plan debe estar activo y tener un precio configurado para esa periodicidad.');
            }

            $hash = hash('sha256', json_encode([
                'plan_id' => $planBloqueado->getKey(),
                'periodicidad' => $periodicidad,
                'motivo' => trim($motivo),
                'renovar' => $renovar,
            ], JSON_THROW_ON_ERROR));
            $previa = $empresaBloqueada->suscripciones()->where('clave_idempotencia', $claveIdempotencia)->first();

            if ($previa !== null) {
                if (! hash_equals((string) $previa->solicitud_hash, $hash)) {
                    throw new HttpException(409, 'La clave de idempotencia ya se utilizó para otra operación.');
                }

                return $previa;
            }

            $actual = $this->suscripcionActual($empresaBloqueada);
            $ahora = CarbonImmutable::now();
            $vigente = $actual !== null && $actual->fecha_fin->greaterThan($ahora)
                && in_array($actual->estado, ['prueba', 'activa', 'cancelacion_pendiente'], true)
                && ! ($actual->estado === 'cancelacion_pendiente'
                    && $actual->cancelacion_efectiva_en !== null
                    && $actual->cancelacion_efectiva_en->lessThanOrEqualTo($ahora));

            if (! $renovar && $vigente && $actual->estado === 'activa') {
                throw new HttpException(409, 'La empresa ya tiene una suscripción vigente. Usa la operación de renovación.');
            }

            $inicio = $renovar && $vigente ? $actual->fecha_fin : $ahora;
            $fin = $periodicidad === 'mensual' ? $inicio->addMonthNoOverflow() : $inicio->addYearNoOverflow();
            $suscripcion = $empresaBloqueada->suscripciones()->create([
                'plan_id' => $planBloqueado->getKey(),
                'administrador_plataforma_id' => $administrador->getKey(),
                'tipo' => 'plan',
                'estado' => 'activa',
                'plan_nombre' => $planBloqueado->nombre,
                'periodicidad' => $periodicidad,
                'precio' => $precio,
                'moneda' => $planBloqueado->moneda,
                'limites' => $planBloqueado->limites,
                'fecha_inicio' => $inicio,
                'fecha_fin' => $fin,
                'clave_idempotencia' => $claveIdempotencia,
                'solicitud_hash' => $hash,
            ]);

            AuditoriaSuscripcion::query()->create([
                'administrador_plataforma_id' => $administrador->getKey(),
                'empresa_id' => $empresaBloqueada->getKey(),
                'suscripcion_empresa_id' => $suscripcion->getKey(),
                'accion' => $renovar ? 'renovar_suscripcion' : 'activar_suscripcion',
                'motivo' => trim($motivo),
                'datos_anteriores' => $actual === null ? null : [
                    'estado' => $actual->estado,
                    'fecha_fin' => $actual->fecha_fin,
                    'plan' => $actual->plan_nombre,
                ],
                'datos_nuevos' => [
                    'estado' => $suscripcion->estado,
                    'fecha_inicio' => $suscripcion->fecha_inicio,
                    'fecha_fin' => $suscripcion->fecha_fin,
                    'plan' => $suscripcion->plan_nombre,
                    'precio' => $suscripcion->precio,
                    'moneda' => $suscripcion->moneda,
                    'periodicidad' => $suscripcion->periodicidad,
                ],
            ]);

            return $suscripcion;
        });
    }
}
