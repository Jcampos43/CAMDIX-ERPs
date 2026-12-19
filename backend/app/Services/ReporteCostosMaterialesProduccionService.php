<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\OrdenProduccion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReporteCostosMaterialesProduccionService
{
    /**
     * Devuelve snapshots operativos de costos de materiales ya consumidos y mermados.
     * No calcula costo de producto terminado, WIP, indirectos ni asientos contables.
     *
     * @return array<string, mixed>
     */
    public function consultar(Empresa $empresa, int $ordenId): array
    {
        abort_unless(
            Schema::hasTable('consumos_materiales_produccion') && Schema::hasTable('mermas_materiales_produccion'),
            503,
            'El historial de costos operativos de fabricacion no esta disponible en este esquema.'
        );

        $orden = OrdenProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($ordenId)
            ->with('componentes')
            ->firstOrFail();

        $componentes = $orden->componentes->mapWithKeys(fn ($componente): array => [
            (int) $componente->getKey() => [
                'componente_id' => (int) $componente->getKey(),
                'producto_id' => (int) $componente->producto_id,
                'codigo_producto' => $componente->producto_codigo_snapshot,
                'producto' => $componente->producto_nombre_snapshot,
                'unidad' => trim($componente->unidad_codigo_snapshot.' '.($componente->unidad_simbolo_snapshot ?? '')),
                'cantidad_consumida' => BigDecimal::zero()->toScale(6)->__toString(),
                'costo_snapshot_consumido' => BigDecimal::zero()->toScale(10)->__toString(),
                'cantidad_mermada' => BigDecimal::zero()->toScale(6)->__toString(),
                'costo_snapshot_merma' => BigDecimal::zero()->toScale(10)->__toString(),
            ],
        ])->all();

        $consumos = DB::table('consumos_materiales_produccion')
            ->where('empresa_id', $empresa->getKey())
            ->where('orden_produccion_id', $orden->getKey())
            ->orderBy('id')
            ->get(['componente_id', 'cantidad', 'costo_total_snapshot']);

        foreach ($consumos as $consumo) {
            $componenteId = (int) $consumo->componente_id;
            if (! array_key_exists($componenteId, $componentes)) {
                continue;
            }
            $componentes[$componenteId]['cantidad_consumida'] = $this->cantidad($componentes[$componenteId]['cantidad_consumida'])
                ->plus($this->cantidad((string) $consumo->cantidad))
                ->toScale(6, RoundingMode::Unnecessary)
                ->__toString();
            $componentes[$componenteId]['costo_snapshot_consumido'] = $this->importe($componentes[$componenteId]['costo_snapshot_consumido'])
                ->plus($this->importe((string) $consumo->costo_total_snapshot))
                ->toScale(10, RoundingMode::Unnecessary)
                ->__toString();
        }

        $mermas = DB::table('mermas_materiales_produccion')
            ->where('empresa_id', $empresa->getKey())
            ->where('orden_produccion_id', $orden->getKey())
            ->orderBy('id')
            ->get(['componente_id', 'cantidad', 'costo_total_snapshot']);

        foreach ($mermas as $merma) {
            $componenteId = (int) $merma->componente_id;
            if (! array_key_exists($componenteId, $componentes)) {
                continue;
            }
            $componentes[$componenteId]['cantidad_mermada'] = $this->cantidad($componentes[$componenteId]['cantidad_mermada'])
                ->plus($this->cantidad((string) $merma->cantidad))
                ->toScale(6, RoundingMode::Unnecessary)
                ->__toString();
            $componentes[$componenteId]['costo_snapshot_merma'] = $this->importe($componentes[$componenteId]['costo_snapshot_merma'])
                ->plus($this->importe((string) $merma->costo_total_snapshot))
                ->toScale(10, RoundingMode::Unnecessary)
                ->__toString();
        }

        $componentes = array_values($componentes);

        return [
            'orden' => [
                'id' => (int) $orden->getKey(),
                'codigo' => $orden->codigo,
                'estado' => $orden->estado,
                'producto_codigo' => $orden->producto_codigo_snapshot,
                'producto' => $orden->producto_nombre_snapshot,
                'cantidad_objetivo' => (string) $orden->cantidad_objetivo,
                'unidad' => trim($orden->unidad_codigo_snapshot.' '.($orden->unidad_simbolo_snapshot ?? '')),
            ],
            'moneda' => $empresa->codigo_moneda,
            'cantidad_consumida' => $this->sumarCantidades($componentes, 'cantidad_consumida'),
            'costo_snapshot_consumido' => $this->sumarImportes($componentes, 'costo_snapshot_consumido'),
            'cantidad_mermada' => $this->sumarCantidades($componentes, 'cantidad_mermada'),
            'costo_snapshot_merma' => $this->sumarImportes($componentes, 'costo_snapshot_merma'),
            'componentes' => $componentes,
            'alcance' => 'Snapshots operativos de costos de materiales efectivamente consumidos y mermados. No son costo de producto terminado ni resultado contable; no incluyen WIP, mano de obra, costos indirectos, variaciones o asientos.',
        ];
    }

    private function sumarCantidades(array $componentes, string $campo): string
    {
        return array_reduce(
            $componentes,
            fn (BigDecimal $total, array $componente): BigDecimal => $total->plus($this->cantidad($componente[$campo])),
            BigDecimal::zero()->toScale(6)
        )->toScale(6, RoundingMode::Unnecessary)->__toString();
    }

    private function sumarImportes(array $componentes, string $campo): string
    {
        return array_reduce(
            $componentes,
            fn (BigDecimal $total, array $componente): BigDecimal => $total->plus($this->importe($componente[$campo])),
            BigDecimal::zero()->toScale(10)
        )->toScale(10, RoundingMode::Unnecessary)->__toString();
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::Unnecessary);
    }

    private function importe(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(10, RoundingMode::Unnecessary);
    }
}
