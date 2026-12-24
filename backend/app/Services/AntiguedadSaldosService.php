<?php

namespace App\Services;

use App\Models\Empresa;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AntiguedadSaldosService
{
    /** @return array<string, mixed> */
    public function generar(Empresa $empresa, string $tipo, string $fechaCorte, int $pagina = 1, int $porPagina = 50): array
    {
        $consulta = $this->consultaBase($empresa, $tipo, $fechaCorte);

        $total = (clone $consulta)->count();
        $sumaPorMoneda = [];
        foreach ((clone $consulta)->cursor() as $fila) {
            $dias = $this->diasVencidos($fila->fecha_vencimiento, $fechaCorte);
            $tramo = $this->tramoAntiguedad($dias);
            $sumaPorMoneda[$fila->moneda] ??= ['no_vencido' => '0.00', '1_30_dias' => '0.00', '31_60_dias' => '0.00', '61_90_dias' => '0.00', 'mas_90_dias' => '0.00', 'total' => '0.00'];
            $sumaPorMoneda[$fila->moneda][$tramo] = (string) BigDecimal::of($sumaPorMoneda[$fila->moneda][$tramo])->plus((string) $fila->saldo_pendiente)->toScale(2);
            $sumaPorMoneda[$fila->moneda]['total'] = (string) BigDecimal::of($sumaPorMoneda[$fila->moneda]['total'])->plus((string) $fila->saldo_pendiente)->toScale(2);
        }

        $filas = (clone $consulta)->offset(($pagina - 1) * $porPagina)->limit($porPagina)->get()->map(function (object $fila) use ($fechaCorte): object {
            $this->agregarAntiguedad($fila, $fechaCorte);

            return $fila;
        });

        return [
            'tipo' => $tipo,
            'fecha_corte' => $fechaCorte,
            'filas' => $filas,
            'totales_por_moneda' => $sumaPorMoneda,
            'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total, 'ultima_pagina' => (int) max(1, ceil($total / $porPagina))],
        ];
    }

    /** @return iterable<object> Filas completas para exportar sin acumular toda la cartera en memoria. */
    public function filasExportacion(Empresa $empresa, string $tipo, string $fechaCorte): iterable
    {
        foreach ($this->consultaBase($empresa, $tipo, $fechaCorte)->cursor() as $fila) {
            $this->agregarAntiguedad($fila, $fechaCorte);
            yield $fila;
        }
    }

    /** @return array<string, mixed> */
    public function vencimientos(
        Empresa $empresa,
        string $tipo,
        string $desde,
        string $hasta,
        string $fechaCorte,
        int $pagina = 1,
        int $porPagina = 50,
    ): array {
        $consulta = $this->consultaVencimientos($empresa, $tipo, $desde, $hasta, $fechaCorte);
        $total = (clone $consulta)->count();
        $totalesPorMoneda = [];
        $totalesPorVencimiento = [];

        foreach ((clone $consulta)->cursor() as $fila) {
            $this->normalizarFechas($fila);
            $moneda = (string) $fila->moneda;
            $saldo = BigDecimal::of((string) $fila->saldo_pendiente);
            $totalesPorMoneda[$moneda] ??= ['cantidad_cuotas' => 0, 'saldo_pendiente' => BigDecimal::zero()->toScale(2)];
            $totalesPorMoneda[$moneda]['cantidad_cuotas']++;
            $totalesPorMoneda[$moneda]['saldo_pendiente'] = $totalesPorMoneda[$moneda]['saldo_pendiente']->plus($saldo);

            $clave = $fila->fecha_vencimiento.'|'.$moneda;
            $totalesPorVencimiento[$clave] ??= [
                'fecha_vencimiento' => $fila->fecha_vencimiento,
                'moneda' => $moneda,
                'cantidad_cuotas' => 0,
                'saldo_pendiente' => BigDecimal::zero()->toScale(2),
            ];
            $totalesPorVencimiento[$clave]['cantidad_cuotas']++;
            $totalesPorVencimiento[$clave]['saldo_pendiente'] = $totalesPorVencimiento[$clave]['saldo_pendiente']->plus($saldo);
        }

        $filas = (clone $consulta)
            ->offset(($pagina - 1) * $porPagina)
            ->limit($porPagina)
            ->get()
            ->map(function (object $fila): object {
                $this->normalizarFechas($fila);

                return $fila;
            });

        return [
            'tipo' => $tipo,
            'fecha_corte' => $fechaCorte,
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'totales_por_moneda' => collect($totalesPorMoneda)->map(fn (array $total): array => [
                'cantidad_cuotas' => $total['cantidad_cuotas'],
                'saldo_pendiente' => (string) $total['saldo_pendiente']->toScale(2, RoundingMode::HalfUp),
            ])->all(),
            'totales_por_vencimiento' => collect($totalesPorVencimiento)->sortBy(['fecha_vencimiento', 'moneda'])->map(fn (array $total): array => [
                ...$total,
                'saldo_pendiente' => (string) $total['saldo_pendiente']->toScale(2, RoundingMode::HalfUp),
            ])->values(),
            'filas' => $filas,
            'paginacion' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'ultima_pagina' => (int) max(1, ceil($total / $porPagina)),
            ],
        ];
    }

    /** @return iterable<object> Filas completas para exportar sin acumular toda la cartera en memoria. */
    public function filasVencimientosExportacion(Empresa $empresa, string $tipo, string $desde, string $hasta, string $fechaCorte): iterable
    {
        foreach ($this->consultaVencimientos($empresa, $tipo, $desde, $hasta, $fechaCorte)->cursor() as $fila) {
            $this->normalizarFechas($fila);
            yield $fila;
        }
    }

    private function consultaBase(Empresa $empresa, string $tipo, string $fechaCorte): Builder
    {
        abort_unless(in_array($tipo, ['cobrar', 'pagar'], true), 422, 'El tipo debe ser cobrar o pagar.');
        $limiteExclusivoUtc = CarbonImmutable::createFromFormat('!Y-m-d', $fechaCorte, $empresa->zona_horaria)
            ->addDay()
            ->utc()
            ->format('Y-m-d H:i:s');
        $config = $tipo === 'cobrar' ? [
            'tabla_cuotas' => 'cuentas_por_cobrar_cuotas',
            'tabla_cuentas' => 'cuentas_por_cobrar',
            'cuota_cuenta' => 'cuenta_por_cobrar_id',
            'id_cuota_aplicacion' => 'cuenta_por_cobrar_cuota_id',
            'tabla_aplicaciones' => 'cobro_aplicaciones',
            'tabla_operaciones' => 'cobros',
            'id_operacion_aplicacion' => 'cobro_id',
            'tabla_reversiones' => 'reversiones_cobros',
            'id_operacion_reversion' => 'cobro_id',
            'tabla_reversiones_aplicaciones' => 'reversiones_aplicaciones_cobros',
            'id_reversion_aplicacion' => 'cobro_aplicacion_id',
            'id_tercero_cuenta' => 'tercero_id',
            'fecha_cuenta' => 'fecha_emision',
            'fecha_cuenta_es_timestamp' => false,
        ] : [
            'tabla_cuotas' => 'cuenta_por_pagar_cuotas',
            'tabla_cuentas' => 'cuentas_por_pagar',
            'cuota_cuenta' => 'cuenta_por_pagar_id',
            'id_cuota_aplicacion' => 'cuenta_por_pagar_cuota_id',
            'tabla_aplicaciones' => 'pago_aplicaciones',
            'tabla_operaciones' => 'pagos',
            'id_operacion_aplicacion' => 'pago_id',
            'tabla_reversiones' => 'reversiones_pagos',
            'id_operacion_reversion' => 'pago_id',
            'tabla_reversiones_aplicaciones' => 'reversiones_aplicaciones_pagos',
            'id_reversion_aplicacion' => 'pago_aplicacion_id',
            'id_tercero_cuenta' => 'proveedor_id',
            'fecha_cuenta' => 'reconocida_at',
            'fecha_cuenta_es_timestamp' => true,
        ];

        $reversionesAplicaciones = DB::table($config['tabla_reversiones_aplicaciones'].' as reversion_aplicacion')
            ->where('reversion_aplicacion.empresa_id', $empresa->getKey())
            ->whereDate('reversion_aplicacion.fecha', '<=', $fechaCorte)
            ->select([
                'reversion_aplicacion.empresa_id',
                'reversion_aplicacion.'.$config['id_reversion_aplicacion'].' as aplicacion_id',
            ])
            ->selectRaw('SUM(reversion_aplicacion.importe_cuenta) as importe_revertido')
            ->groupBy('reversion_aplicacion.empresa_id', 'reversion_aplicacion.'.$config['id_reversion_aplicacion']);

        $aplicadoCobros = DB::table($config['tabla_aplicaciones'].' as aplicacion')
            ->join($config['tabla_operaciones'].' as operacion', function ($join) use ($config): void {
                $join->on('operacion.id', '=', 'aplicacion.'.$config['id_operacion_aplicacion'])
                    ->on('operacion.empresa_id', '=', 'aplicacion.empresa_id');
            })
            ->leftJoin($config['tabla_reversiones'].' as reversion', function ($join) use ($config): void {
                $join->on('reversion.'.$config['id_operacion_reversion'], '=', 'operacion.id')
                    ->on('reversion.empresa_id', '=', 'operacion.empresa_id');
            })
            ->leftJoinSub($reversionesAplicaciones, 'reversion_aplicacion', function ($join): void {
                $join->on('reversion_aplicacion.empresa_id', '=', 'aplicacion.empresa_id')
                    ->on('reversion_aplicacion.aplicacion_id', '=', 'aplicacion.id');
            })
            ->where('aplicacion.empresa_id', $empresa->getKey())
            ->where('aplicacion.created_at', '<', $limiteExclusivoUtc)
            ->whereDate('operacion.fecha', '<=', $fechaCorte)
            ->where(function (Builder $consulta) use ($fechaCorte): void {
                $consulta->whereNull('reversion.id')->orWhereDate('reversion.fecha', '>', $fechaCorte);
            })
            ->select('aplicacion.'.$config['id_cuota_aplicacion'].' as cuota_id')
            ->selectRaw('SUM(CASE WHEN aplicacion.importe_cuenta > COALESCE(reversion_aplicacion.importe_revertido, 0) THEN aplicacion.importe_cuenta - COALESCE(reversion_aplicacion.importe_revertido, 0) ELSE 0 END) as importe_aplicado')
            ->groupBy('aplicacion.'.$config['id_cuota_aplicacion']);

        $aplicado = $aplicadoCobros;
        if ($tipo === 'cobrar') {
            $aplicadoCreditos = DB::table('nota_credito_venta_aplicaciones as aplicacion')
                ->join('notas_credito_venta as nota', function ($join): void {
                    $join->on('nota.id', '=', 'aplicacion.nota_credito_venta_id')
                        ->on('nota.empresa_id', '=', 'aplicacion.empresa_id');
                })
                ->leftJoin('reversiones_notas_credito_venta as reversion', function ($join): void {
                    $join->on('reversion.nota_credito_venta_id', '=', 'nota.id')
                        ->on('reversion.empresa_id', '=', 'nota.empresa_id');
                })
                ->where('aplicacion.empresa_id', $empresa->getKey())
                ->where('aplicacion.created_at', '<', $limiteExclusivoUtc)
                ->whereDate('nota.fecha', '<=', $fechaCorte)
                ->where(function (Builder $consulta) use ($fechaCorte): void {
                    $consulta->whereNull('reversion.id')->orWhereDate('reversion.fecha', '>', $fechaCorte);
                })
                ->select('aplicacion.cuenta_por_cobrar_cuota_id as cuota_id')
                ->selectRaw('SUM(aplicacion.importe_cuenta) as importe_aplicado')
                ->groupBy('aplicacion.cuenta_por_cobrar_cuota_id');

            $aplicado = DB::query()->fromSub(
                $aplicadoCobros->unionAll($aplicadoCreditos),
                'aplicaciones_cxc',
            )->select('cuota_id')
                ->selectRaw('SUM(importe_aplicado) as importe_aplicado')
                ->groupBy('cuota_id');
        }

        $consulta = DB::table($config['tabla_cuotas'].' as cuota')
            ->join($config['tabla_cuentas'].' as cuenta', function ($join) use ($config): void {
                $join->on('cuenta.id', '=', 'cuota.'.$config['cuota_cuenta'])
                    ->on('cuenta.empresa_id', '=', 'cuota.empresa_id');
            })
            ->join('terceros as tercero', function ($join) use ($config): void {
                $join->on('tercero.id', '=', 'cuenta.'.$config['id_tercero_cuenta'])
                    ->on('tercero.empresa_id', '=', 'cuenta.empresa_id');
            })
            ->leftJoinSub($aplicado, 'saldo_aplicado', fn ($join) => $join->on('saldo_aplicado.cuota_id', '=', 'cuota.id'))
            ->where('cuota.empresa_id', $empresa->getKey())
            ->whereRaw('cuota.importe > COALESCE(saldo_aplicado.importe_aplicado, 0)')
            ->select([
                'cuenta.id as cuenta_id',
                'cuenta.'.$config['id_tercero_cuenta'].' as tercero_id',
                'tercero.razon_social as tercero',
                'cuenta.moneda',
                'cuenta.'.$config['fecha_cuenta'].' as fecha_emision',
                'cuota.id as cuota_id',
                'cuota.numero as numero_cuota',
                'cuota.fecha_vencimiento',
                'cuota.importe',
            ])
            ->selectRaw('COALESCE(saldo_aplicado.importe_aplicado, 0) as importe_aplicado')
            ->selectRaw('(cuota.importe - COALESCE(saldo_aplicado.importe_aplicado, 0)) as saldo_pendiente')
            ->orderBy('cuenta.id')
            ->orderBy('cuota.numero');

        if ($tipo === 'cobrar') {
            $consulta->where(function (Builder $consulta) use ($limiteExclusivoUtc, $fechaCorte): void {
                $consulta->whereNull('cuota.nota_debito_venta_id')
                    ->orWhere(function (Builder $consultaNota) use ($limiteExclusivoUtc, $fechaCorte): void {
                        $consultaNota->whereExists(function ($notas) use ($limiteExclusivoUtc, $fechaCorte): void {
                            $notas->selectRaw('1')
                                ->from('notas_debito_venta as nota_debito')
                                ->whereColumn('nota_debito.empresa_id', 'cuota.empresa_id')
                                ->whereColumn('nota_debito.id', 'cuota.nota_debito_venta_id')
                                ->whereDate('nota_debito.fecha', '<=', $fechaCorte)
                                ->where('nota_debito.confirmado_at', '<', $limiteExclusivoUtc);
                        })->whereNotExists(function ($reversiones) use ($fechaCorte): void {
                            $reversiones->selectRaw('1')
                                ->from('reversiones_notas_debito_venta as reversion_nota')
                                ->whereColumn('reversion_nota.empresa_id', 'cuota.empresa_id')
                                ->whereColumn('reversion_nota.nota_debito_venta_id', 'cuota.nota_debito_venta_id')
                                ->whereDate('reversion_nota.fecha', '<=', $fechaCorte);
                        });
                    });
            });
        }

        if ($config['fecha_cuenta_es_timestamp']) {
            $consulta->where('cuenta.'.$config['fecha_cuenta'], '<', $limiteExclusivoUtc);
        } else {
            $consulta->whereDate('cuenta.'.$config['fecha_cuenta'], '<=', $fechaCorte);
        }

        return $consulta;
    }

    private function consultaVencimientos(Empresa $empresa, string $tipo, string $desde, string $hasta, string $fechaCorte): Builder
    {
        return $this->consultaBase($empresa, $tipo, $fechaCorte)
            ->whereBetween('cuota.fecha_vencimiento', [$desde, $hasta])
            ->reorder('cuota.fecha_vencimiento')
            ->orderBy('cuenta.id')
            ->orderBy('cuota.numero');
    }

    private function agregarAntiguedad(object $fila, string $fechaCorte): void
    {
        $dias = $this->diasVencidos($fila->fecha_vencimiento, $fechaCorte);
        $fila->dias_vencidos = $dias;
        $fila->tramo_antiguedad = $this->tramoAntiguedad($dias);
    }

    private function normalizarFechas(object $fila): void
    {
        $fila->fecha_emision = CarbonImmutable::parse($fila->fecha_emision)->toDateString();
        $fila->fecha_vencimiento = CarbonImmutable::parse($fila->fecha_vencimiento)->toDateString();
    }

    private function diasVencidos(string $fechaVencimiento, string $fechaCorte): int
    {
        return (int) max(0, CarbonImmutable::parse($fechaVencimiento)->startOfDay()->diffInDays(CarbonImmutable::parse($fechaCorte)->startOfDay(), false));
    }

    private function tramoAntiguedad(int $dias): string
    {
        return $dias === 0 ? 'no_vencido' : match (true) {
            $dias <= 30 => '1_30_dias',
            $dias <= 60 => '31_60_dias',
            $dias <= 90 => '61_90_dias',
            default => 'mas_90_dias',
        };
    }
}
