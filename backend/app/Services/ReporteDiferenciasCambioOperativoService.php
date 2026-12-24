<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReporteDiferenciasCambioOperativoService
{
    /**
     * @param  array{cuentas_por_cobrar: bool, cuentas_por_pagar: bool, caja: bool, bancos: bool}  $visibilidad
     */
    public function pagina(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina, array $visibilidad): array
    {
        $consulta = $this->consulta($empresa, $desde, $hasta, $visibilidad);
        $eventos = $consulta->paginate($porPagina, ['*'], 'pagina', $pagina);

        return [
            'clasificacion' => 'operativa_no_contable',
            'moneda_referencia_empresa' => $empresa->codigo_moneda,
            'desde' => $desde,
            'hasta' => $hasta,
            'resumen_por_fuente' => $this->resumenPorFuente($empresa, $desde, $hasta, $visibilidad),
            'eventos' => $eventos,
        ];
    }

    /** @param array{cuentas_por_cobrar: bool, cuentas_por_pagar: bool, caja: bool, bancos: bool} $visibilidad */
    public function filas(Empresa $empresa, string $desde, string $hasta, array $visibilidad): Builder
    {
        return $this->consulta($empresa, $desde, $hasta, $visibilidad);
    }

    /** @param array{cuentas_por_cobrar: bool, cuentas_por_pagar: bool, caja: bool, bancos: bool} $visibilidad */
    private function consulta(Empresa $empresa, string $desde, string $hasta, array $visibilidad): Builder
    {
        $fuentes = [];

        if ($visibilidad['cuentas_por_cobrar']) {
            $fuentes[] = $this->aplicaciones('cobro_aplicaciones', 'cobros', 'cobro_id', 'aplicacion_cobro', $empresa, $desde, $hasta);
            $fuentes[] = $this->reversionesAplicaciones('reversiones_aplicaciones_cobros', 'cobro_aplicacion_id', 'reversion_aplicacion_cobro', $empresa, $desde, $hasta);
        }

        if ($visibilidad['cuentas_por_pagar']) {
            $fuentes[] = $this->aplicaciones('pago_aplicaciones', 'pagos', 'pago_id', 'aplicacion_pago', $empresa, $desde, $hasta);
            $fuentes[] = $this->reversionesAplicaciones('reversiones_aplicaciones_pagos', 'pago_aplicacion_id', 'reversion_aplicacion_pago', $empresa, $desde, $hasta);
        }

        if ($visibilidad['caja'] || $visibilidad['bancos']) {
            $fuentes[] = $this->transferencias('transferencias_tesoreria', 'transferencia', $empresa, $desde, $hasta, $visibilidad);
            $fuentes[] = $this->transferencias('reversiones_transferencias_tesoreria', 'reversion_transferencia', $empresa, $desde, $hasta, $visibilidad);
        }

        if ($fuentes === []) {
            return DB::query()->fromSub(DB::table('empresas')->whereRaw('1 = 0')->selectRaw(
                'NULL as fecha, NULL as fuente, NULL as id, NULL as origen_id, NULL as moneda, NULL as diferencia_cambio'
            ), 'eventos_diferencia_cambio');
        }

        $union = array_shift($fuentes);
        foreach ($fuentes as $fuente) {
            $union->unionAll($fuente);
        }

        return DB::query()->fromSub($union, 'eventos_diferencia_cambio')
            ->where('diferencia_cambio', '<>', '0.00')
            ->orderByDesc('fecha')
            ->orderBy('fuente')
            ->orderByDesc('id');
    }

    private function aplicaciones(string $tablaAplicaciones, string $tablaOperaciones, string $fkOperacion, string $fuente, Empresa $empresa, string $desde, string $hasta): Builder
    {
        return DB::table($tablaAplicaciones.' as aplicacion')
            ->join($tablaOperaciones.' as operacion', function ($join) use ($fkOperacion): void {
                $join->on('operacion.empresa_id', '=', 'aplicacion.empresa_id')
                    ->on('operacion.id', '=', 'aplicacion.'.$fkOperacion);
            })
            ->where('aplicacion.empresa_id', $empresa->getKey())
            ->whereDate('operacion.fecha', '>=', $desde)
            ->whereDate('operacion.fecha', '<=', $hasta)
            ->where('aplicacion.diferencia_cambio', '<>', '0.00')
            ->selectRaw(
                'operacion.fecha as fecha, ? as fuente, aplicacion.id as id, operacion.id as origen_id, operacion.moneda as moneda, CAST(aplicacion.diferencia_cambio AS CHAR) as diferencia_cambio',
                [$fuente],
            );
    }

    private function reversionesAplicaciones(string $tabla, string $fkAplicacion, string $fuente, Empresa $empresa, string $desde, string $hasta): Builder
    {
        return DB::table($tabla.' as reversion')
            ->join('reembolsos_financieros as reembolso', function ($join): void {
                $join->on('reembolso.empresa_id', '=', 'reversion.empresa_id')
                    ->on('reembolso.id', '=', 'reversion.reembolso_id');
            })
            ->where('reversion.empresa_id', $empresa->getKey())
            ->whereDate('reversion.fecha', '>=', $desde)
            ->whereDate('reversion.fecha', '<=', $hasta)
            ->where('reversion.diferencia_cambio', '<>', '0.00')
            ->selectRaw(
                "reversion.fecha as fecha, ? as fuente, reversion.id as id, reversion.{$fkAplicacion} as origen_id, reembolso.moneda as moneda, CAST(reversion.diferencia_cambio AS CHAR) as diferencia_cambio",
                [$fuente],
            );
    }

    /** @param array{cuentas_por_cobrar: bool, cuentas_por_pagar: bool, caja: bool, bancos: bool} $visibilidad */
    private function transferencias(string $tabla, string $fuente, Empresa $empresa, string $desde, string $hasta, array $visibilidad): Builder
    {
        $consulta = DB::table($tabla.' as transferencia')
            ->where('transferencia.empresa_id', $empresa->getKey())
            ->whereDate('transferencia.fecha', '>=', $desde)
            ->whereDate('transferencia.fecha', '<=', $hasta)
            ->whereNotNull('transferencia.diferencia_cambio')
            ->where('transferencia.diferencia_cambio', '<>', '0.00');

        foreach (['caja_origen_id', 'caja_destino_id'] as $columnaCaja) {
            if (! $visibilidad['caja']) {
                $consulta->whereNull('transferencia.'.$columnaCaja);
            }
        }
        foreach (['cuenta_bancaria_origen_id', 'cuenta_bancaria_destino_id'] as $columnaBanco) {
            if (! $visibilidad['bancos']) {
                $consulta->whereNull('transferencia.'.$columnaBanco);
            }
        }

        $moneda = $tabla === 'transferencias_tesoreria' ? 'transferencia.moneda' : 'transferencia.moneda_destino';
        $origenId = $tabla === 'transferencias_tesoreria' ? 'transferencia.id' : 'transferencia.transferencia_id';

        return $consulta->selectRaw(
            "transferencia.fecha as fecha, ? as fuente, transferencia.id as id, {$origenId} as origen_id, {$moneda} as moneda, CAST(transferencia.diferencia_cambio AS CHAR) as diferencia_cambio",
            [$fuente],
        );
    }

    /** @param array{cuentas_por_cobrar: bool, cuentas_por_pagar: bool, caja: bool, bancos: bool} $visibilidad */
    private function resumenPorFuente(Empresa $empresa, string $desde, string $hasta, array $visibilidad): array
    {
        $filas = DB::query()->fromSub($this->consulta($empresa, $desde, $hasta, $visibilidad), 'eventos')
            ->selectRaw('fuente, moneda, COUNT(*) as eventos')
            ->groupBy('fuente', 'moneda')
            ->orderBy('fuente')
            ->get();

        return $filas->map(fn (object $fila): array => [
            'fuente' => $fila->fuente,
            'moneda' => $fila->moneda,
            'eventos' => (int) $fila->eventos,
        ])->all();
    }
}
