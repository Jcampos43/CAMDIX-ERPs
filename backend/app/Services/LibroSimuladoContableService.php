<?php

namespace App\Services;

use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\SimulacionIntegracionContablePreliminar;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class LibroSimuladoContableService
{
    /**
     * Build read-only journal, ledger and trial-balance views from explicitly
     * selected immutable hypothetical snapshots. These rows never represent
     * posted entries and are not an official account balance.
     *
     * @param  list<int>  $simulacionIds
     * @return array<string, mixed>
     */
    public function generar(
        Empresa $empresa,
        string $tipo,
        array $simulacionIds,
        ?int $cuentaContableId = null,
    ): array {
        $simulaciones = SimulacionIntegracionContablePreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', $simulacionIds)
            ->orderBy('fecha_supuesto')
            ->orderBy('id')
            ->get();

        if ($simulaciones->count() !== count(array_unique($simulacionIds))) {
            throw (new ModelNotFoundException)->setModel(SimulacionIntegracionContablePreliminar::class);
        }

        if ($tipo === 'mayor') {
            CuentaContable::query()
                ->where('empresa_id', $empresa->getKey())
                ->whereKey($cuentaContableId)
                ->firstOrFail();
        }

        $lineas = [];
        $totales = [];
        $balanza = [];

        foreach ($simulaciones as $simulacion) {
            $snapshot = $simulacion->lineas_snapshot;
            if (! is_array($snapshot) || count($snapshot) !== 2) {
                throw ValidationException::withMessages([
                    'simulacion_ids' => 'Una simulación seleccionada no contiene el par de líneas hipotéticas esperado.',
                ]);
            }

            $sumaDebe = BigDecimal::zero()->toScale(2);
            $sumaHaber = BigDecimal::zero()->toScale(2);
            foreach ($snapshot as $indice => $linea) {
                if (! is_array($linea)
                    || ! isset($linea['cuenta_contable_id'], $linea['cuenta_codigo'], $linea['cuenta_nombre'], $linea['debe'], $linea['haber'], $linea['codigo_moneda'])) {
                    throw ValidationException::withMessages([
                        'simulacion_ids' => 'Una simulación seleccionada contiene una línea incompleta.',
                    ]);
                }

                $debe = BigDecimal::of((string) $linea['debe'])->toScale(2);
                $haber = BigDecimal::of((string) $linea['haber'])->toScale(2);
                $sumaDebe = $sumaDebe->plus($debe);
                $sumaHaber = $sumaHaber->plus($haber);
                $cuentaId = (int) $linea['cuenta_contable_id'];
                $moneda = (string) $linea['codigo_moneda'];

                $entraEnTotal = $tipo !== 'mayor' || $cuentaId === $cuentaContableId;
                if ($entraEnTotal) {
                    $totales[$moneda] ??= ['debe' => BigDecimal::zero()->toScale(2), 'haber' => BigDecimal::zero()->toScale(2)];
                    $totales[$moneda]['debe'] = $totales[$moneda]['debe']->plus($debe);
                    $totales[$moneda]['haber'] = $totales[$moneda]['haber']->plus($haber);
                }

                $clave = $moneda.'|'.$cuentaId;
                $balanza[$clave] ??= [
                    'cuenta_contable_id' => $cuentaId,
                    'cuenta_codigo' => (string) $linea['cuenta_codigo'],
                    'cuenta_nombre' => (string) $linea['cuenta_nombre'],
                    'codigo_moneda' => $moneda,
                    'debe' => BigDecimal::zero()->toScale(2),
                    'haber' => BigDecimal::zero()->toScale(2),
                ];
                $balanza[$clave]['debe'] = $balanza[$clave]['debe']->plus($debe);
                $balanza[$clave]['haber'] = $balanza[$clave]['haber']->plus($haber);

                if ($entraEnTotal) {
                    $lineas[] = [
                        'simulacion_id' => (int) $simulacion->getKey(),
                        'fecha_supuesto' => $simulacion->fecha_supuesto?->format('Y-m-d'),
                        'regla_codigo' => (string) data_get($simulacion->snapshot_regla, 'codigo', ''),
                        'regla_nombre' => (string) data_get($simulacion->snapshot_regla, 'nombre', ''),
                        'version_simulacion' => (int) $simulacion->version,
                        'version_politica' => data_get($simulacion->snapshot_regla, 'politica_contable.version'),
                        'linea' => $indice + 1,
                        'cuenta_contable_id' => $cuentaId,
                        'cuenta_codigo' => (string) $linea['cuenta_codigo'],
                        'cuenta_nombre' => (string) $linea['cuenta_nombre'],
                        'codigo_moneda' => $moneda,
                        'debe' => $debe->__toString(),
                        'haber' => $haber->__toString(),
                        'descripcion_hipotetica' => $simulacion->descripcion_hipotetica,
                    ];
                }
            }

            if (! $sumaDebe->isEqualTo($sumaHaber)) {
                throw ValidationException::withMessages([
                    'simulacion_ids' => 'Una simulación seleccionada no está balanceada; no se puede construir el reporte.',
                ]);
            }
        }

        $totalesPresentados = [];
        foreach ($totales as $moneda => $total) {
            $totalesPresentados[] = [
                'codigo_moneda' => $moneda,
                'debe' => $total['debe']->__toString(),
                'haber' => $total['haber']->__toString(),
                'balanceado' => $total['debe']->isEqualTo($total['haber']),
            ];
        }

        $cuentasPresentadas = array_values(array_map(static function (array $fila): array {
            $neto = $fila['debe']->minus($fila['haber']);

            return [
                'cuenta_contable_id' => $fila['cuenta_contable_id'],
                'cuenta_codigo' => $fila['cuenta_codigo'],
                'cuenta_nombre' => $fila['cuenta_nombre'],
                'codigo_moneda' => $fila['codigo_moneda'],
                'debe' => $fila['debe']->__toString(),
                'haber' => $fila['haber']->__toString(),
                'movimiento_neto_debe_menos_haber' => $neto->__toString(),
            ];
        }, $balanza));

        return [
            'tipo' => $tipo,
            'es_simulacion' => true,
            'oficial' => false,
            'contabilizable' => false,
            'publicado' => false,
            'politicas_contables_definitivas_habilitadas' => false,
            'simulaciones_seleccionadas' => $simulaciones->count(),
            'lineas' => $lineas,
            'balanza_por_cuenta_y_moneda' => $tipo === 'balanza' ? $cuentasPresentadas : [],
            'totales_por_moneda' => $totalesPresentados,
            'advertencia' => 'Informe hipotético construido únicamente con los snapshots seleccionados. No es libro oficial, no incorpora saldos de apertura ni presenta estados financieros; combinar escenarios es responsabilidad explícita del usuario.',
        ];
    }
}
