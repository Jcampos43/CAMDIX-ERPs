<?php

namespace App\Services;

use App\Models\Empresa;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;

class ReporteFabricacionOperativaService
{
    /** @return array<string, mixed> */
    public function consultar(Empresa $empresa, array $filtros): array
    {
        $this->validarEsquema();

        $pagina = (int) ($filtros['pagina'] ?? 1);
        $porPagina = (int) ($filtros['por_pagina'] ?? 25);
        $paginador = $this->consultaBase($empresa, $filtros)
            ->orderByDesc('orden.fecha_programada')
            ->orderByDesc('orden.id')
            ->paginate($porPagina, ['*'], 'pagina', $pagina);

        $paginador->getCollection()->transform(fn (object $fila): array => $this->representar($fila));

        return [
            'periodo' => ['desde' => $filtros['desde'], 'hasta' => $filtros['hasta']],
            'filtros' => ['estado' => $filtros['estado'] ?? null],
            'ordenes' => $paginador,
            'alcance' => 'Avance operativo preliminar. Las cantidades reportadas no representan producto recibido ni saldo de inventario; las reservas, consumos y mermas se muestran por separado. No calcula WIP ni costo de producto terminado.',
        ];
    }

    /** @return LazyCollection<int, array<string, int|string|null>> */
    public function exportar(Empresa $empresa, array $filtros): LazyCollection
    {
        $this->validarEsquema();

        return $this->consultaBase($empresa, $filtros)
            ->reorder('orden.id', 'desc')
            ->lazyByIdDesc(250, 'orden.id', 'id')
            ->map(fn (object $fila): array => $this->representar($fila));
    }

    private function consultaBase(Empresa $empresa, array $filtros): Builder
    {
        $consulta = DB::table('ordenes_produccion as orden')
            ->where('orden.empresa_id', $empresa->getKey())
            ->whereBetween('orden.fecha_programada', [$filtros['desde'], $filtros['hasta']])
            ->select([
                'orden.id', 'orden.codigo', 'orden.estado', 'orden.fecha_programada',
                'orden.producto_codigo_snapshot', 'orden.producto_nombre_snapshot',
                'orden.unidad_codigo_snapshot', 'orden.unidad_simbolo_snapshot', 'orden.cantidad_objetivo',
            ])
            ->selectSub($this->sumatoriaResultadosPreliminares(), 'cantidad_reportada')
            ->selectSub($this->sumatoria('consumos_materiales_produccion', 'cantidad'), 'cantidad_consumida_material')
            ->selectSub($this->sumatoria('mermas_materiales_produccion', 'cantidad'), 'cantidad_mermada_material')
            ->selectSub($this->sumatoriaReservadaPendiente(), 'cantidad_reserva_pendiente');

        if (! empty($filtros['estado'])) {
            $consulta->where('orden.estado', $filtros['estado']);
        }

        return $consulta;
    }

    private function sumatoriaResultadosPreliminares(): Builder
    {
        return DB::table('resultados_preliminares_produccion as resultado')
            ->leftJoin('reversiones_resultados_preliminares_produccion as reversion', function ($join): void {
                $join->on('reversion.empresa_id', '=', 'resultado.empresa_id')
                    ->on('reversion.resultado_id', '=', 'resultado.id');
            })
            ->whereColumn('resultado.empresa_id', 'orden.empresa_id')
            ->whereColumn('resultado.orden_produccion_id', 'orden.id')
            ->whereNull('reversion.id')
            ->selectRaw('COALESCE(SUM(resultado.cantidad), 0)');
    }

    private function sumatoria(string $tabla, string $columna): Builder
    {
        return DB::table($tabla.' as detalle')
            ->whereColumn('detalle.empresa_id', 'orden.empresa_id')
            ->whereColumn('detalle.orden_produccion_id', 'orden.id')
            ->selectRaw('COALESCE(SUM(detalle.'.$columna.'), 0)');
    }

    private function sumatoriaReservadaPendiente(): Builder
    {
        return DB::table('reservas_materiales_produccion as reserva')
            ->whereColumn('reserva.empresa_id', 'orden.empresa_id')
            ->whereColumn('reserva.orden_produccion_id', 'orden.id')
            ->selectRaw('COALESCE(SUM(reserva.cantidad_reservada - reserva.cantidad_liberada - reserva.cantidad_consumida - reserva.cantidad_mermada), 0)');
    }

    /** @return array<string, int|string|null> */
    private function representar(object $fila): array
    {
        $objetivo = $this->cantidad((string) $fila->cantidad_objetivo);
        $reportada = $this->cantidad((string) $fila->cantidad_reportada);
        $pendiente = $objetivo->minus($reportada);
        $reservada = $this->cantidad((string) $fila->cantidad_reserva_pendiente);

        return [
            'id' => (int) $fila->id,
            'codigo' => (string) $fila->codigo,
            'estado' => (string) $fila->estado,
            'fecha_programada' => $fila->fecha_programada,
            'producto_codigo' => (string) $fila->producto_codigo_snapshot,
            'producto_nombre' => (string) $fila->producto_nombre_snapshot,
            'unidad' => trim((string) $fila->unidad_codigo_snapshot.' '.($fila->unidad_simbolo_snapshot ?? '')),
            'cantidad_objetivo' => (string) $objetivo,
            'cantidad_reportada_preliminar' => (string) $reportada,
            'cantidad_pendiente_preliminar' => (string) ($pendiente->isNegative() ? BigDecimal::zero()->toScale(6) : $pendiente),
            'cantidad_reserva_pendiente' => (string) ($reservada->isNegative() ? BigDecimal::zero()->toScale(6) : $reservada),
            'cantidad_consumida_material' => (string) $this->cantidad((string) $fila->cantidad_consumida_material),
            'cantidad_mermada_material' => (string) $this->cantidad((string) $fila->cantidad_mermada_material),
        ];
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::Unnecessary);
    }

    private function validarEsquema(): void
    {
        foreach ([
            'ordenes_produccion', 'reservas_materiales_produccion',
            'consumos_materiales_produccion', 'mermas_materiales_produccion',
            'resultados_preliminares_produccion', 'reversiones_resultados_preliminares_produccion',
        ] as $tabla) {
            abort_unless(Schema::hasTable($tabla), 503, 'El reporte operativo de fabricacion no esta disponible en este esquema.');
        }
    }
}
