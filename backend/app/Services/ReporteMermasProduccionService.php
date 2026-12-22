<?php

namespace App\Services;

use App\Models\Empresa;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

class ReporteMermasProduccionService
{
    /** @return array<string, mixed> */
    public function consultar(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina): array
    {
        $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $consulta = $this->consultaBase($empresa, $desde, $hasta);

        $total = (clone $consulta)->count('merma.id');
        $datos = (clone $consulta)
            ->orderByDesc('merma.created_at')
            ->orderByDesc('merma.id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => $this->representar($fila, $zonaHoraria))
            ->values();

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'paginacion' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'ultima_pagina' => (int) max(1, ceil($total / $porPagina)),
            ],
            'datos' => $datos,
        ];
    }

    /** @return LazyCollection<int, array<string, mixed>> */
    public function exportar(Empresa $empresa, string $desde, string $hasta): LazyCollection
    {
        $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');

        return $this->consultaBase($empresa, $desde, $hasta)
            ->reorder('merma.id', 'desc')
            ->lazyByIdDesc(250, 'merma.id', 'id')
            ->map(fn (object $fila): array => $this->representar($fila, $zonaHoraria));
    }

    public function validarPeriodo(string $desde, string $hasta): void
    {
        $inicio = CarbonImmutable::createFromFormat('!Y-m-d', $desde, 'UTC');
        $fin = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, 'UTC');
        if ((int) $inicio->diffInDays($fin) + 1 > 366) {
            throw ValidationException::withMessages(['hasta' => 'El periodo inclusivo del reporte no puede superar 366 dias.']);
        }
    }

    private function consultaBase(Empresa $empresa, string $desde, string $hasta): Builder
    {
        abort_unless(Schema::hasTable('mermas_materiales_produccion'), 503, 'El historial de mermas aun no esta disponible en esta base de datos.');

        $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $inicioUtc = CarbonImmutable::createFromFormat('!Y-m-d', $desde, $zonaHoraria)
            ->utc()
            ->format('Y-m-d H:i:s');
        $finExclusivoUtc = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, $zonaHoraria)
            ->addDay()
            ->utc()
            ->format('Y-m-d H:i:s');

        return DB::table('mermas_materiales_produccion as merma')
            ->join('ordenes_produccion as orden', function ($join): void {
                $join->on('orden.empresa_id', '=', 'merma.empresa_id')
                    ->on('orden.id', '=', 'merma.orden_produccion_id');
            })
            ->join('orden_produccion_componentes as componente', function ($join): void {
                $join->on('componente.empresa_id', '=', 'merma.empresa_id')
                    ->on('componente.orden_produccion_id', '=', 'merma.orden_produccion_id')
                    ->on('componente.id', '=', 'merma.componente_id')
                    ->on('componente.producto_id', '=', 'merma.producto_id');
            })
            ->join('almacenes as almacen', function ($join): void {
                $join->on('almacen.empresa_id', '=', 'merma.empresa_id')
                    ->on('almacen.id', '=', 'merma.almacen_id');
            })
            ->join('empresa_usuario as membresia', function ($join): void {
                $join->on('membresia.empresa_id', '=', 'merma.empresa_id')
                    ->on('membresia.user_id', '=', 'merma.usuario_id');
            })
            ->join('users as usuario', 'usuario.id', '=', 'membresia.user_id')
            ->join('movimientos_inventario as movimiento', function ($join): void {
                $join->on('movimiento.empresa_id', '=', 'merma.empresa_id')
                    ->on('movimiento.id', '=', 'merma.movimiento_id');
            })
            ->where('merma.empresa_id', $empresa->getKey())
            ->where('merma.created_at', '>=', $inicioUtc)
            ->where('merma.created_at', '<', $finExclusivoUtc)
            ->select([
                'merma.id',
                'orden.codigo as orden_codigo',
                'componente.producto_codigo_snapshot as producto_codigo',
                'componente.producto_nombre_snapshot as producto_nombre',
                'almacen.codigo as almacen_codigo',
                'almacen.nombre as almacen_nombre',
                'merma.cantidad',
                'merma.motivo',
                'usuario.name as usuario_nombre',
                'merma.movimiento_id',
                'movimiento.tipo as tipo_movimiento',
                'merma.created_at as registrada_at_utc',
            ]);
    }

    /** @return array<string, mixed> */
    private function representar(object $fila, string $zonaHoraria): array
    {
        return [
            'id' => (int) $fila->id,
            'orden_codigo' => $fila->orden_codigo,
            'producto_codigo' => $fila->producto_codigo,
            'producto_nombre' => $fila->producto_nombre,
            'almacen_codigo' => $fila->almacen_codigo,
            'almacen_nombre' => $fila->almacen_nombre,
            'cantidad' => (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::Unnecessary),
            'motivo' => $fila->motivo,
            'usuario_nombre' => $fila->usuario_nombre,
            'movimiento_id' => (int) $fila->movimiento_id,
            'tipo_movimiento' => $fila->tipo_movimiento,
            'registrada_at' => CarbonImmutable::parse($fila->registrada_at_utc, 'UTC')
                ->setTimezone($zonaHoraria)
                ->toIso8601String(),
        ];
    }
}
