<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IndicadoresSaasPlataformaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $corte = CarbonImmutable::now('UTC');
        $corteUtc = $corte->format('Y-m-d H:i:s');

        $tieneCancelacion = Schema::hasColumn('suscripciones_empresa', 'cancelacion_efectiva_en');
        $columnas = [
            'plan_nombre',
            'estado',
            'fecha_inicio',
            'fecha_fin',
        ];
        if ($tieneCancelacion) {
            $columnas[] = 'cancelacion_efectiva_en';
        }

        $suscripciones = $this->suscripcionesActuales($corteUtc, $tieneCancelacion)->get($columnas);

        $porEstado = [
            'prueba' => 0,
            'activa' => 0,
            'cancelacion_pendiente' => 0,
            'vencida' => 0,
            'cancelada' => 0,
            'programada' => 0,
            'otro' => 0,
        ];
        $porPlan = [];
        $vencenEnSieteDias = 0;
        $vencenEnTreintaDias = 0;

        foreach ($suscripciones as $suscripcion) {
            $estado = $this->estadoEfectivo($suscripcion, $corteUtc);
            $porEstado[$estado]++;
            $plan = trim((string) $suscripcion->plan_nombre) ?: 'Sin nombre';
            $porPlan[$plan] ??= ['plan' => $plan, 'total' => 0, 'por_estado' => []];
            $porPlan[$plan]['total']++;
            $porPlan[$plan]['por_estado'][$estado] = ($porPlan[$plan]['por_estado'][$estado] ?? 0) + 1;

            if (in_array($estado, ['prueba', 'activa', 'cancelacion_pendiente'], true)) {
                $fin = CarbonImmutable::parse($suscripcion->fecha_fin, 'UTC');
                if ($fin->greaterThan($corte) && $fin->lessThanOrEqualTo($corte->addDays(7))) {
                    $vencenEnSieteDias++;
                }
                if ($fin->greaterThan($corte) && $fin->lessThanOrEqualTo($corte->addDays(30))) {
                    $vencenEnTreintaDias++;
                }
            }
        }

        $empresas = DB::table('empresas');
        $totalEmpresas = (clone $empresas)->count();
        $empresasActivas = (clone $empresas)->where('activo', true)->count();
        $empresasSuspendidas = max(0, $totalEmpresas - $empresasActivas);

        ksort($porPlan, SORT_NATURAL | SORT_FLAG_CASE);

        return response()->json([
            'indicadores' => [
                'corte_utc' => $corteUtc,
                'zona_horaria' => 'UTC',
                'empresas' => [
                    'total' => $totalEmpresas,
                    'activas' => $empresasActivas,
                    'suspendidas' => $empresasSuspendidas,
                    'sin_suscripcion' => max(0, $totalEmpresas - $suscripciones->count()),
                ],
                'suscripciones' => [
                    'con_registro_actual' => $suscripciones->count(),
                    'por_estado' => $porEstado,
                    'por_plan' => array_values($porPlan),
                    'vencen_en_7_dias' => $vencenEnSieteDias,
                    'vencen_en_30_dias' => $vencenEnTreintaDias,
                ],
                'definiciones' => [
                    'suscripcion_actual' => 'Suscripción más reciente que ya inició, ordenada por fecha_inicio e ID descendentes; si no existe, la próxima suscripción futura más reciente.',
                    'estado' => 'Derivado al corte UTC: cancelada por estado/fecha efectiva; vencida si fecha_fin ya pasó; prueba o activa solo dentro de su vigencia; cancelación pendiente conserva su estado mientras siga vigente.',
                    'vencimientos' => 'Cuenta suscripciones vigentes con fecha_fin posterior al corte y dentro de los próximos 7 o 30 días.',
                    'moneda' => 'No se suman precios ni se infieren ingresos; los registros de planes pueden tener monedas distintas y el simulador no representa cobros reales.',
                ],
                'fuentes' => ['empresas', 'suscripciones_empresa'],
                'naturaleza' => 'Indicadores operativos agregados de administración de plataforma; no son ingresos, facturación ni métricas contables.',
            ],
        ]);
    }

    private function suscripcionesActuales(string $corteUtc, bool $tieneCancelacion): Builder
    {
        $ordenadas = DB::table('suscripciones_empresa')
            ->select([
                'id',
                'empresa_id',
                'plan_nombre',
                'estado',
                'fecha_inicio',
                'fecha_fin',
            ])
            ->selectRaw($tieneCancelacion ? 'cancelacion_efectiva_en' : 'NULL AS cancelacion_efectiva_en')
            ->selectRaw(
                'ROW_NUMBER() OVER (PARTITION BY empresa_id ORDER BY CASE WHEN fecha_inicio <= ? THEN 0 ELSE 1 END, fecha_inicio DESC, id DESC) AS fila',
                [$corteUtc],
            );

        return DB::query()->fromSub($ordenadas, 'suscripcion_actual')->where('fila', 1);
    }

    private function estadoEfectivo(object $suscripcion, string $corteUtc): string
    {
        if ($suscripcion->estado === 'cancelada'
            || (isset($suscripcion->cancelacion_efectiva_en) && $suscripcion->cancelacion_efectiva_en !== null
                && $suscripcion->cancelacion_efectiva_en <= $corteUtc)) {
            return 'cancelada';
        }

        if ($suscripcion->fecha_inicio > $corteUtc) {
            return 'programada';
        }

        if ($suscripcion->fecha_fin <= $corteUtc) {
            return 'vencida';
        }

        return match ($suscripcion->estado) {
            'prueba' => 'prueba',
            'activa' => 'activa',
            'cancelacion_pendiente' => 'cancelacion_pendiente',
            default => 'otro',
        };
    }
}
