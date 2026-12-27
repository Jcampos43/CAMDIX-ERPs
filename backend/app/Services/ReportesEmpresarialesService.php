<?php

namespace App\Services;

use App\Models\Empresa;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportesEmpresarialesService
{
    public function __construct(private readonly VersionKardexInventarioQuery $versionKardex) {}

    /** @return array<string, mixed> */
    public function ventasPorDimension(
        Empresa $empresa,
        string $dimension,
        string $desde,
        string $hasta,
        ?string $moneda,
        int $pagina,
        int $porPagina,
        bool $incluirAjustesCxc,
    ): array {
        if ($dimension === 'sucursal') {
            return $this->ventasPorSucursal($empresa, $desde, $hasta, $moneda, $pagina, $porPagina, $incluirAjustesCxc);
        }

        $consulta = $this->consultaDimensionalVentas($empresa, $dimension, $desde, $hasta, $moneda);
        $total = DB::query()->fromSub(clone $consulta, 'resumen_dimension')->count();
        $filas = (clone $consulta)
            ->orderBy('dimension_nombre')
            ->orderBy('dfv.moneda')
            ->forPage($pagina, $porPagina)
            ->get();

        $devoluciones = ($incluirAjustesCxc ? $this->devolucionesPorDimension($empresa, $dimension, $desde, $hasta, $moneda) : collect())
            ->keyBy(fn (object $fila): string => $this->clave((string) $fila->dimension_id, (string) $fila->moneda));
        $debitos = ($incluirAjustesCxc && $dimension !== 'producto'
            ? $this->debitosPorDimension($empresa, $dimension, $desde, $hasta, $moneda)
            : collect())
            ->keyBy(fn (object $fila): string => $this->clave((string) $fila->dimension_id, (string) $fila->moneda));
        $bonificaciones = $this->bonificacionesPorDimension($empresa, $dimension, $desde, $hasta, $moneda)
            ->keyBy(fn (object $fila): string => $this->clave((string) $fila->dimension_id, (string) $fila->moneda));

        $datos = $filas->map(function (object $fila) use ($devoluciones, $debitos, $bonificaciones, $incluirAjustesCxc, $dimension): array {
            $clave = $this->clave((string) $fila->dimension_id, (string) $fila->moneda);
            $devolucion = $devoluciones->get($clave);
            $debito = $debitos->get($clave);
            $bonificacion = $bonificaciones->get($clave);
            $total = BigDecimal::of((string) $fila->importe_total);
            $importeDevuelto = BigDecimal::of((string) ($devolucion->importe_devuelto ?? '0'))->toScale(2, RoundingMode::HalfUp);
            $importeDebito = BigDecimal::of((string) ($debito->importe_debito ?? '0'))->toScale(2, RoundingMode::HalfUp);
            $netoCalculable = $incluirAjustesCxc && $dimension !== 'producto';

            return [
                'dimension_id' => (int) $fila->dimension_id,
                'dimension' => (string) $fila->dimension_nombre,
                'moneda' => (string) $fila->moneda,
                'cantidad_documentos' => (int) $fila->cantidad_documentos,
                'subtotal' => $this->dinero((string) $fila->subtotal),
                'descuento' => $this->dinero((string) $fila->descuento),
                'base_imponible' => $this->dinero((string) $fila->base_imponible),
                'impuesto_registrado' => $this->dinero((string) $fila->impuesto_registrado),
                'importe_total_confirmado' => $this->dinero((string) $fila->importe_total),
                'importe_notas_credito_no_revertidas' => $incluirAjustesCxc ? (string) $importeDevuelto : null,
                'importe_notas_debito_no_revertidas' => $netoCalculable ? (string) $importeDebito : null,
                'venta_neta_operativa' => $netoCalculable
                    ? (string) $total->minus($importeDevuelto)->plus($importeDebito)->toScale(2, RoundingMode::HalfUp)
                    : null,
                'cantidad_bonificada_despachada' => (string) BigDecimal::of((string) ($bonificacion->cantidad_bonificada ?? '0'))
                    ->toScale(6, RoundingMode::HalfUp),
            ];
        })->values();

        return [
            'dimension' => $dimension,
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'moneda_filtro' => $moneda,
            'naturaleza' => 'Documentos comerciales no fiscales confirmados. Importes separados por moneda. El neto de cliente/solicitante resta notas de crédito comerciales y suma notas de débito vigentes no revertidas cuando se incluye CxC. Las notas de débito no tienen desglose por producto o sucursal y no se prorratean. No es un reporte contable ni fiscal.',
            'atribucion_vendedor' => $dimension === 'vendedor'
                ? 'Se agrupa por pedidos_venta.usuario_solicita_id (solicitante operativo). No representa comisión, vendedor fiscal ni atribución legal de venta.'
                : null,
            'ajustes_cxc_incluidos' => $incluirAjustesCxc,
            'notas_debito_sin_desglose_por_moneda' => $incluirAjustesCxc && $dimension === 'producto'
                ? $this->debitosSinDesglosePorMoneda($empresa, $desde, $hasta, $moneda)
                : [],
            'fuente' => $dimension === 'producto'
                ? 'documentos_financieros_venta y documento_financiero_venta_detalles; bonificación física desde despacho_venta_detalles.'
                : 'documentos_financieros_venta; solicitante tomado del pedido asociado cuando la dimensión es vendedor.',
            'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
            'datos' => $datos,
        ];
    }

    /** @return array<string, mixed> */
    public function pendientesOperativos(
        Empresa $empresa,
        string $desde,
        string $hasta,
        ?string $moneda,
        int $pagina,
        int $porPagina,
        bool $ventas,
        bool $compras,
    ): array {
        $salida = [
            'periodo_ordenes' => ['desde' => $desde, 'hasta' => $hasta],
            'moneda_filtro' => $moneda,
            'naturaleza' => 'Cantidades pendientes a la fecha de consulta. No son obligaciones, ingresos, costos ni valorización contable.',
        ];

        if ($ventas) {
            $consulta = DB::table('pedido_venta_detalles as pvd')
                ->join('pedidos_venta as pv', function ($join): void {
                    $join->on('pv.empresa_id', '=', 'pvd.empresa_id')->on('pv.id', '=', 'pvd.pedido_venta_id');
                })
                ->join('terceros as t', function ($join): void {
                    $join->on('t.empresa_id', '=', 'pv.empresa_id')->on('t.id', '=', 'pv.tercero_id');
                })
                ->where('pv.empresa_id', $empresa->getKey())
                ->whereIn('pv.estado', ['aprobado', 'despacho_parcial'])
                ->where('pvd.tipo_producto', 'producto')
                ->whereBetween('pv.fecha', [$desde, $hasta])
                ->whereColumn('pvd.cantidad', '>', 'pvd.cantidad_despachada')
                ->when($moneda !== null, fn (Builder $query): Builder => $query->where('pv.moneda', $moneda));
            $total = (clone $consulta)->count('pvd.id');
            $datos = (clone $consulta)
                ->select([
                    'pv.id as pedido_id', 'pv.numero as pedido', 'pv.fecha', 'pv.moneda', 'pv.estado',
                    't.razon_social as cliente', 'pv.usuario_solicita_id',
                    'pvd.codigo_producto', 'pvd.nombre_producto', 'pvd.simbolo_unidad', 'pvd.cantidad', 'pvd.cantidad_despachada',
                ])
                ->selectRaw('(pvd.cantidad - pvd.cantidad_despachada) as cantidad_pendiente')
                ->orderBy('pv.fecha')->orderBy('pv.id')->orderBy('pvd.id')
                ->forPage($pagina, $porPagina)->get()
                ->map(fn (object $fila): array => array_merge((array) $fila, [
                    'cantidad' => $this->cantidad((string) $fila->cantidad),
                    'cantidad_despachada' => $this->cantidad((string) $fila->cantidad_despachada),
                    'cantidad_pendiente' => $this->cantidad((string) $fila->cantidad_pendiente),
                ]));
            $salida['despachos_pendientes'] = [
                'fuente' => 'pedidos_venta y pedido_venta_detalles; se excluyen borradores, despachados y anulados.',
                'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
                'datos' => $datos,
            ];

            $servicios = DB::table('pedido_venta_detalles as pvd')
                ->join('pedidos_venta as pv', function ($join): void {
                    $join->on('pv.empresa_id', '=', 'pvd.empresa_id')->on('pv.id', '=', 'pvd.pedido_venta_id');
                })
                ->join('terceros as t', function ($join): void {
                    $join->on('t.empresa_id', '=', 'pv.empresa_id')->on('t.id', '=', 'pv.tercero_id');
                })
                ->where('pv.empresa_id', $empresa->getKey())
                ->whereIn('pv.estado', ['aprobado', 'despacho_parcial'])
                ->where('pvd.tipo_producto', 'servicio')
                ->whereBetween('pv.fecha', [$desde, $hasta])
                ->whereColumn('pvd.cantidad', '>', 'pvd.cantidad_atendida')
                ->when($moneda !== null, fn (Builder $query): Builder => $query->where('pv.moneda', $moneda));
            $totalServicios = (clone $servicios)->count('pvd.id');
            $salida['servicios_pendientes'] = [
                'fuente' => 'pedido_venta_detalles; cumplimiento de servicios separado de despachos físicos y sin sucursal.',
                'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $totalServicios],
                'datos' => (clone $servicios)
                    ->select([
                        'pv.id as pedido_id', 'pv.numero as pedido', 'pv.fecha', 'pv.moneda', 't.razon_social as cliente',
                        'pvd.codigo_producto', 'pvd.nombre_producto', 'pvd.simbolo_unidad', 'pvd.cantidad', 'pvd.cantidad_atendida',
                    ])
                    ->selectRaw('(pvd.cantidad - pvd.cantidad_atendida) as cantidad_pendiente')
                    ->orderBy('pv.fecha')->orderBy('pv.id')->orderBy('pvd.id')
                    ->forPage($pagina, $porPagina)->get()
                    ->map(fn (object $fila): array => array_merge((array) $fila, [
                        'cantidad' => $this->cantidad((string) $fila->cantidad),
                        'cantidad_atendida' => $this->cantidad((string) $fila->cantidad_atendida),
                        'cantidad_pendiente' => $this->cantidad((string) $fila->cantidad_pendiente),
                    ])),
            ];
        }

        if ($compras) {
            $consulta = DB::table('compra_detalles as cd')
                ->join('ordenes_compra as oc', function ($join): void {
                    $join->on('oc.empresa_id', '=', 'cd.empresa_id')->on('oc.id', '=', 'cd.orden_compra_id');
                })
                ->join('terceros as t', function ($join): void {
                    $join->on('t.empresa_id', '=', 'oc.empresa_id')->on('t.id', '=', 'oc.tercero_id');
                })
                ->where('oc.empresa_id', $empresa->getKey())
                ->whereIn('oc.estado', ['aprobada', 'recepcion_parcial'])
                ->whereBetween('oc.fecha', [$desde, $hasta])
                ->whereColumn('cd.cantidad', '>', 'cd.cantidad_recibida')
                ->when($moneda !== null, fn (Builder $query): Builder => $query->where('oc.moneda', $moneda));
            $total = (clone $consulta)->count('cd.id');
            $datos = (clone $consulta)
                ->select([
                    'oc.id as orden_compra_id', 'oc.numero as orden_compra', 'oc.fecha', 'oc.moneda', 'oc.estado',
                    't.razon_social as proveedor', 'cd.codigo_producto', 'cd.nombre_producto', 'cd.simbolo_unidad',
                    'cd.cantidad', 'cd.cantidad_recibida',
                ])
                ->selectRaw('(cd.cantidad - cd.cantidad_recibida) as cantidad_pendiente')
                ->orderBy('oc.fecha')->orderBy('oc.id')->orderBy('cd.id')
                ->forPage($pagina, $porPagina)->get()
                ->map(fn (object $fila): array => array_merge((array) $fila, [
                    'cantidad' => $this->cantidad((string) $fila->cantidad),
                    'cantidad_recibida' => $this->cantidad((string) $fila->cantidad_recibida),
                    'cantidad_pendiente' => $this->cantidad((string) $fila->cantidad_pendiente),
                ]));
            $salida['recepciones_pendientes'] = [
                'fuente' => 'ordenes_compra y compra_detalles; las recepciones no generan por sí solas cuentas por pagar.',
                'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
                'datos' => $datos,
            ];
        }

        return $salida;
    }

    /** @return array<string, mixed> */
    public function comprasPorDimension(
        Empresa $empresa,
        string $dimension,
        string $desde,
        string $hasta,
        ?string $moneda,
        int $pagina,
        int $porPagina,
    ): array {
        $consulta = DB::table('recepcion_compra_detalles as rcd')
            ->join('recepciones_compra as rc', function ($join): void {
                $join->on('rc.empresa_id', '=', 'rcd.empresa_id')->on('rc.id', '=', 'rcd.recepcion_compra_id');
            })
            ->join('ordenes_compra as oc', function ($join): void {
                $join->on('oc.empresa_id', '=', 'rc.empresa_id')->on('oc.id', '=', 'rc.orden_compra_id');
            })
            ->join('terceros as t', function ($join): void {
                $join->on('t.empresa_id', '=', 'oc.empresa_id')->on('t.id', '=', 'oc.tercero_id');
            })
            ->join('compra_detalles as cd', function ($join): void {
                $join->on('cd.empresa_id', '=', 'rcd.empresa_id')->on('cd.id', '=', 'rcd.compra_detalle_id');
            })
            ->where('rc.empresa_id', $empresa->getKey())
            ->whereBetween('rc.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('oc.moneda', $moneda));

        if ($dimension === 'proveedor') {
            $consulta->selectRaw('t.id as dimension_id, t.razon_social as dimension_nombre, oc.moneda')
                ->selectRaw('COUNT(DISTINCT rc.id) as cantidad_recepciones, COUNT(rcd.id) as cantidad_lineas, SUM(rcd.costo_total) as importe_recibido')
                ->groupBy('t.id', 't.razon_social', 'oc.moneda');
        } else {
            $consulta->join('productos as p', function ($join): void {
                $join->on('p.empresa_id', '=', 'cd.empresa_id')->on('p.id', '=', 'cd.producto_id');
            })
                ->selectRaw('cd.producto_id as dimension_id, cd.codigo_producto as dimension_codigo, cd.nombre_producto as dimension_nombre, cd.simbolo_unidad, oc.moneda')
                ->selectRaw('COUNT(DISTINCT rc.id) as cantidad_recepciones, COUNT(rcd.id) as cantidad_lineas, SUM(rcd.cantidad) as cantidad_recibida, SUM(rcd.costo_total) as importe_recibido')
                ->groupBy('cd.producto_id', 'cd.codigo_producto', 'cd.nombre_producto', 'cd.simbolo_unidad', 'oc.moneda');
        }

        $total = DB::query()->fromSub(clone $consulta, 'resumen_compras')->count();
        $datos = (clone $consulta)
            ->orderBy('dimension_nombre')->orderBy('oc.moneda')
            ->forPage($pagina, $porPagina)->get()
            ->map(function (object $fila) use ($dimension): array {
                $dato = [
                    'dimension_id' => (int) $fila->dimension_id,
                    'dimension' => (string) $fila->dimension_nombre,
                    'moneda' => (string) $fila->moneda,
                    'cantidad_recepciones' => (int) $fila->cantidad_recepciones,
                    'cantidad_lineas' => (int) $fila->cantidad_lineas,
                    'importe_recibido_operativo' => $this->dinero((string) $fila->importe_recibido),
                ];
                if ($dimension === 'producto') {
                    $dato['codigo_producto'] = (string) $fila->dimension_codigo;
                    $dato['unidad'] = (string) $fila->simbolo_unidad;
                    $dato['cantidad_recibida'] = $this->cantidad((string) $fila->cantidad_recibida);
                }

                return $dato;
            })->values();

        return [
            'dimension' => $dimension,
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'moneda_filtro' => $moneda,
            'naturaleza' => 'Recepciones de compra registradas por fecha de recepción; importe en moneda de la orden, separado por moneda. Es una consulta operativa bruta, no una cuenta por pagar ni un resultado contable. No descuenta devoluciones y no incluye impuestos de factura.',
            'fuente' => 'recepcion_compra_detalles.cantidad/costo_total, recepciones_compra.fecha y ordenes_compra.moneda/tercero_id.',
            'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
            'datos' => $datos,
        ];
    }

    /** @param array{almacen_id?: int, producto_id?: int} $filtros @return array<string, mixed> */
    public function rotacionYReposicion(Empresa $empresa, string $desde, string $hasta, string $fechaCorte, array $filtros, int $pagina, int $porPagina): array
    {
        $zona = $empresa->zona_horaria ?: 'UTC';
        $inicioLocal = CarbonImmutable::createFromFormat('!Y-m-d', $desde, $zona);
        $finLocal = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, $zona);
        $inicioUtc = $inicioLocal->utc()->format('Y-m-d H:i:s');
        $finExclusivoUtc = $finLocal->addDay()->utc()->format('Y-m-d H:i:s');
        $corteReposicion = CarbonImmutable::createFromFormat('!Y-m-d', $fechaCorte, $zona)->toDateString();
        $corteReposicionUtc = CarbonImmutable::createFromFormat('!Y-m-d', $fechaCorte, $zona)->endOfDay()->utc()->format('Y-m-d H:i:s');

        $baseMovimientos = DB::table('movimientos_inventario as mi')
            ->join('operaciones_inventario as oi', function ($join): void {
                $join->on('oi.empresa_id', '=', 'mi.empresa_id')->on('oi.id', '=', 'mi.operacion_id');
            })
            ->where('mi.empresa_id', $empresa->getKey())
            ->select(['mi.empresa_id', 'mi.almacen_id', 'mi.producto_id', 'mi.tipo']);
        $this->versionKardex->agregarVersionActual($baseMovimientos, 'mi', 'oi', 'kardex');

        $salidasPeriodo = DB::query()->fromSub($baseMovimientos, 'movimientos_versionados')
            ->join('almacenes as a', function ($join): void {
                $join->on('a.empresa_id', '=', 'movimientos_versionados.empresa_id')->on('a.id', '=', 'movimientos_versionados.almacen_id');
            })
            ->join('productos as p', function ($join): void {
                $join->on('p.empresa_id', '=', 'movimientos_versionados.empresa_id')->on('p.id', '=', 'movimientos_versionados.producto_id');
            })
            ->where('movimientos_versionados.kardex_fecha_efectiva', '>=', $inicioUtc)
            ->where('movimientos_versionados.kardex_fecha_efectiva', '<', $finExclusivoUtc)
            ->when(isset($filtros['almacen_id']), fn (Builder $query): Builder => $query->where('movimientos_versionados.almacen_id', $filtros['almacen_id']))
            ->when(isset($filtros['producto_id']), fn (Builder $query): Builder => $query->where('movimientos_versionados.producto_id', $filtros['producto_id']))
            ->select([
                'movimientos_versionados.almacen_id', 'a.codigo as almacen_codigo', 'a.nombre as almacen',
                'movimientos_versionados.producto_id', 'p.codigo as producto_codigo', 'p.nombre as producto',
            ])
            ->selectRaw("SUM(CASE WHEN movimientos_versionados.tipo IN ('salida', 'consumo_produccion') THEN ABS(movimientos_versionados.kardex_cantidad_anterior - movimientos_versionados.kardex_cantidad_posterior) ELSE 0 END) as salidas_rotacion")
            ->groupBy('movimientos_versionados.almacen_id', 'a.codigo', 'a.nombre', 'movimientos_versionados.producto_id', 'p.codigo', 'p.nombre')
            ->get();

        $inicioCorte = CarbonImmutable::createFromFormat('!Y-m-d', $desde, $zona)->utc()->subSecond()->format('Y-m-d H:i:s');
        $finCorte = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, $zona)->endOfDay()->utc()->format('Y-m-d H:i:s');
        $existenciasAlInicio = $this->existenciasKardexConMetadata($empresa, $inicioCorte, $filtros)
            ->get()->keyBy(fn (object $fila): string => $fila->almacen_id.'|'.$fila->producto_id);
        $existenciasAlCierre = $this->existenciasKardexConMetadata($empresa, $finCorte, $filtros)
            ->get()->keyBy(fn (object $fila): string => $fila->almacen_id.'|'.$fila->producto_id);
        $existenciasAlCorte = $this->existenciasKardexConMetadata($empresa, $corteReposicionUtc, $filtros)
            ->get()->keyBy(fn (object $fila): string => $fila->almacen_id.'|'.$fila->producto_id);

        $pares = [];
        foreach ($salidasPeriodo as $fila) {
            $clave = $fila->almacen_id.'|'.$fila->producto_id;
            $pares[$clave] = [
                'almacen_id' => (int) $fila->almacen_id,
                'almacen_codigo' => (string) $fila->almacen_codigo,
                'almacen' => (string) $fila->almacen,
                'producto_id' => (int) $fila->producto_id,
                'producto_codigo' => (string) $fila->producto_codigo,
                'producto' => (string) $fila->producto,
                'salidas_rotacion_operativa' => $this->cantidad((string) $fila->salidas_rotacion),
                'cantidad_inicial_periodo' => $this->cantidad((string) ($existenciasAlInicio->get($clave)->cantidad ?? '0')),
                'cantidad_final_periodo' => $this->cantidad((string) ($existenciasAlCierre->get($clave)->cantidad ?? ($existenciasAlInicio->get($clave)->cantidad ?? '0'))),
                'cantidad_promedio_periodo' => '0.000000',
                'rotacion_operativa_por_cantidad' => null,
                'cantidad_minima' => null,
                'cantidad_maxima' => null,
                'cantidad_actual_corte' => null,
                'estado_reposicion' => 'sin_nivel_configurado',
                'cantidad_reposicion_sugerida' => '0.000000',
            ];
        }

        foreach ($existenciasAlInicio as $clave => $fila) {
            if (! isset($pares[$clave])) {
                $existenciaCierre = $existenciasAlCierre->get($clave);
                $pares[$clave] = [
                    'almacen_id' => (int) $fila->almacen_id, 'almacen_codigo' => (string) $fila->almacen_codigo, 'almacen' => (string) $fila->almacen,
                    'producto_id' => (int) $fila->producto_id, 'producto_codigo' => (string) $fila->producto_codigo, 'producto' => (string) $fila->producto,
                    'salidas_rotacion_operativa' => '0.000000', 'cantidad_inicial_periodo' => $this->cantidad((string) $fila->cantidad),
                    'cantidad_final_periodo' => $this->cantidad((string) ($existenciaCierre->cantidad ?? $fila->cantidad)),
                    'cantidad_promedio_periodo' => '0.000000', 'rotacion_operativa_por_cantidad' => null,
                    'cantidad_minima' => null, 'cantidad_maxima' => null, 'cantidad_actual_corte' => null,
                    'estado_reposicion' => 'sin_nivel_configurado', 'cantidad_reposicion_sugerida' => '0.000000',
                ];
            }
        }

        foreach ($existenciasAlCierre as $clave => $fila) {
            if (! isset($pares[$clave])) {
                $pares[$clave] = [
                    'almacen_id' => (int) $fila->almacen_id, 'almacen_codigo' => (string) $fila->almacen_codigo, 'almacen' => (string) $fila->almacen,
                    'producto_id' => (int) $fila->producto_id, 'producto_codigo' => (string) $fila->producto_codigo, 'producto' => (string) $fila->producto,
                    'salidas_rotacion_operativa' => '0.000000', 'cantidad_inicial_periodo' => '0.000000',
                    'cantidad_final_periodo' => $this->cantidad((string) $fila->cantidad), 'cantidad_promedio_periodo' => '0.000000',
                    'rotacion_operativa_por_cantidad' => null, 'cantidad_minima' => null, 'cantidad_maxima' => null,
                    'cantidad_actual_corte' => null, 'estado_reposicion' => 'sin_nivel_configurado', 'cantidad_reposicion_sugerida' => '0.000000',
                ];
            }
        }

        $niveles = DB::table('inventario_niveles_stock as ns')
            ->join('almacenes as a', function ($join): void {
                $join->on('a.empresa_id', '=', 'ns.empresa_id')->on('a.id', '=', 'ns.almacen_id');
            })
            ->join('productos as p', function ($join): void {
                $join->on('p.empresa_id', '=', 'ns.empresa_id')->on('p.id', '=', 'ns.producto_id');
            })
            ->leftJoinSub($this->versionKardex->ultimosMovimientosAlCorte($empresa, $corteReposicionUtc), 'saldo_corte', function ($join): void {
                $join->on('saldo_corte.empresa_id', '=', 'ns.empresa_id')->on('saldo_corte.almacen_id', '=', 'ns.almacen_id')->on('saldo_corte.producto_id', '=', 'ns.producto_id');
            })
            ->where('ns.empresa_id', $empresa->getKey())
            ->whereNull('a.deleted_at')->whereNull('p.deleted_at')
            ->when(isset($filtros['almacen_id']), fn (Builder $query): Builder => $query->where('ns.almacen_id', $filtros['almacen_id']))
            ->when(isset($filtros['producto_id']), fn (Builder $query): Builder => $query->where('ns.producto_id', $filtros['producto_id']))
            ->select([
                'ns.almacen_id', 'a.codigo as almacen_codigo', 'a.nombre as almacen', 'ns.producto_id', 'p.codigo as producto_codigo',
                'p.nombre as producto', 'ns.cantidad_minima', 'ns.cantidad_maxima', DB::raw('COALESCE(saldo_corte.cantidad, 0) as cantidad_actual'),
            ])->get();

        $reservasPendientes = $this->reservasPendientesPorAlmacenProducto($empresa);

        foreach ($niveles as $nivel) {
            $clave = $nivel->almacen_id.'|'.$nivel->producto_id;
            $actual = BigDecimal::of((string) $nivel->cantidad_actual)->toScale(6, RoundingMode::HalfUp);
            $minimo = $nivel->cantidad_minima === null ? null : BigDecimal::of((string) $nivel->cantidad_minima)->toScale(6, RoundingMode::HalfUp);
            $maximo = $nivel->cantidad_maxima === null ? null : BigDecimal::of((string) $nivel->cantidad_maxima)->toScale(6, RoundingMode::HalfUp);
            $pares[$clave] ??= [
                'almacen_id' => (int) $nivel->almacen_id, 'almacen_codigo' => (string) $nivel->almacen_codigo, 'almacen' => (string) $nivel->almacen,
                'producto_id' => (int) $nivel->producto_id, 'producto_codigo' => (string) $nivel->producto_codigo, 'producto' => (string) $nivel->producto,
                'salidas_rotacion_operativa' => '0.000000', 'cantidad_inicial_periodo' => '0.000000', 'cantidad_final_periodo' => '0.000000',
                'cantidad_promedio_periodo' => '0.000000', 'rotacion_operativa_por_cantidad' => null,
            ];
            $pares[$clave]['cantidad_minima'] = $minimo === null ? null : (string) $minimo;
            $pares[$clave]['cantidad_maxima'] = $maximo === null ? null : (string) $maximo;
        }

        foreach ($pares as &$fila) {
            $apertura = BigDecimal::of((string) $fila['cantidad_inicial_periodo']);
            $cierre = BigDecimal::of((string) $fila['cantidad_final_periodo']);
            $salidas = BigDecimal::of((string) $fila['salidas_rotacion_operativa']);
            $promedio = $apertura->plus($cierre)->dividedBy(2, 6, RoundingMode::HalfUp);
            $fila['cantidad_promedio_periodo'] = (string) $promedio;
            $fila['rotacion_operativa_por_cantidad'] = $promedio->isZero()
                ? null
                : (string) $salidas->dividedBy($promedio, 4, RoundingMode::HalfUp);
            $clave = $fila['almacen_id'].'|'.$fila['producto_id'];
            $existenciaCorte = $existenciasAlCorte->get($clave);
            $fisico = BigDecimal::of((string) ($existenciaCorte->cantidad ?? '0'))->toScale(6, RoundingMode::HalfUp);
            $reservado = $reservasPendientes[$clave] ?? BigDecimal::zero()->toScale(6);
            $disponible = $fisico->minus($reservado)->toScale(6, RoundingMode::HalfUp);
            if ($disponible->isLessThan(BigDecimal::zero())) {
                $disponible = BigDecimal::zero()->toScale(6);
            }
            $fila['cantidad_actual_corte'] = (string) $fisico;
            $fila['cantidad_fisica_corte'] = (string) $fisico;
            $fila['cantidad_reservada_corte'] = (string) $reservado;
            $fila['cantidad_disponible_corte'] = (string) $disponible;
            $minimo = $fila['cantidad_minima'] === null ? null : BigDecimal::of((string) $fila['cantidad_minima']);
            $maximo = $fila['cantidad_maxima'] === null ? null : BigDecimal::of((string) $fila['cantidad_maxima']);
            if ($minimo === null && $maximo === null) {
                $fila['estado_reposicion'] = 'sin_nivel_configurado';
                $fila['cantidad_reposicion_sugerida'] = '0.000000';

                continue;
            }
            $bajo = $minimo !== null && $disponible->isLessThan($minimo);
            $sobre = $maximo !== null && $disponible->isGreaterThan($maximo);
            $objetivo = $maximo ?? $minimo;
            $reposicion = $bajo ? $objetivo->minus($disponible)->toScale(6, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(6);
            $fila['estado_reposicion'] = $bajo ? 'bajo' : ($sobre ? 'sobre' : 'normal');
            $fila['cantidad_reposicion_sugerida'] = (string) $reposicion;
        }
        unset($fila);

        $lista = array_values($pares);
        usort($lista, fn (array $a, array $b): int => [$a['almacen'], $a['producto']] <=> [$b['almacen'], $b['producto']]);
        $total = count($lista);
        $datos = array_slice($lista, ($pagina - 1) * $porPagina, $porPagina);

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta, 'zona_horaria' => $zona],
            'fecha_corte_reposicion' => $corteReposicion,
            'reservas_snapshot' => 'Estado activo actual al momento de la consulta; sin historial temporal.',
            'consultado_en' => now($zona)->toIso8601String(),
            'moneda' => null,
            'naturaleza' => 'Rotacion operativa por cantidad = salidas tipo salida y consumo_produccion / promedio simple de existencias fisicas iniciales y finales del periodo. Excluye transferencias, ajustes, devoluciones y mermas; no es rotacion financiera ni valorizacion. Reposicion usa el disponible fisico menos reservas activas actuales de venta y fabricacion; no reconstruye reservas historicas, por eso el corte de disponibilidad debe ser hoy. No crea ordenes de compra.',
            'fuente' => 'movimientos_inventario y VersionKardexInventarioQuery para fechas efectivas/saldos historicos; inventario_niveles_stock para umbrales; reservas activas de venta/fabricacion consultadas al momento de la solicitud para disponibilidad.',
            'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
            'datos' => $datos,
        ];
    }

    /** @return array<string, BigDecimal> */
    private function reservasPendientesPorAlmacenProducto(Empresa $empresa): array
    {
        $sumas = [];
        if (Schema::hasTable('inventario_reservas')) {
            $filas = DB::table('inventario_reservas')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('estado', ['activa', 'parcial'])
                ->select('almacen_id', 'producto_id')
                ->selectRaw('SUM(cantidad_reservada - cantidad_consumida - cantidad_liberada) as cantidad_pendiente')
                ->groupBy('almacen_id', 'producto_id')->get();
            foreach ($filas as $fila) {
                $clave = $fila->almacen_id.'|'.$fila->producto_id;
                $sumas[$clave] = BigDecimal::of((string) $fila->cantidad_pendiente)->toScale(6, RoundingMode::HalfUp);
            }
        }

        if (Schema::hasTable('reservas_materiales_produccion')) {
            $consumida = Schema::hasColumn('reservas_materiales_produccion', 'cantidad_consumida')
                ? 'cantidad_consumida' : '0';
            $mermada = Schema::hasColumn('reservas_materiales_produccion', 'cantidad_mermada')
                ? 'cantidad_mermada' : '0';
            $filas = DB::table('reservas_materiales_produccion')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('estado', ['activa', 'parcial'])
                ->select('almacen_id', 'producto_id')
                ->selectRaw("SUM(cantidad_reservada - {$consumida} - {$mermada} - cantidad_liberada) as cantidad_pendiente")
                ->groupBy('almacen_id', 'producto_id')->get();
            foreach ($filas as $fila) {
                $clave = $fila->almacen_id.'|'.$fila->producto_id;
                $sumas[$clave] = ($sumas[$clave] ?? BigDecimal::zero()->toScale(6))
                    ->plus((string) $fila->cantidad_pendiente)->toScale(6, RoundingMode::HalfUp);
            }
        }

        return $sumas;
    }

    /** @param array{almacen_id?: int, producto_id?: int} $filtros */
    private function existenciasKardexConMetadata(Empresa $empresa, string $corteUtc, array $filtros): Builder
    {
        return $this->versionKardex->ultimosMovimientosAlCorte($empresa, $corteUtc)
            ->join('almacenes as reporte_almacen', function ($join): void {
                $join->on('reporte_almacen.empresa_id', '=', 'ultimo_movimiento.empresa_id')
                    ->on('reporte_almacen.id', '=', 'ultimo_movimiento.almacen_id');
            })
            ->join('productos as reporte_producto', function ($join): void {
                $join->on('reporte_producto.empresa_id', '=', 'ultimo_movimiento.empresa_id')
                    ->on('reporte_producto.id', '=', 'ultimo_movimiento.producto_id');
            })
            ->whereNull('reporte_almacen.deleted_at')
            ->whereNull('reporte_producto.deleted_at')
            ->when(isset($filtros['almacen_id']), fn (Builder $query): Builder => $query->where('ultimo_movimiento.almacen_id', $filtros['almacen_id']))
            ->when(isset($filtros['producto_id']), fn (Builder $query): Builder => $query->where('ultimo_movimiento.producto_id', $filtros['producto_id']))
            ->addSelect([
                'reporte_almacen.codigo as almacen_codigo', 'reporte_almacen.nombre as almacen',
                'reporte_producto.codigo as producto_codigo', 'reporte_producto.nombre as producto',
            ]);
    }

    /** @param array{caja: bool, bancos: bool} $visibilidad @return array<string, mixed> */
    public function flujoTesoreria(Empresa $empresa, string $desde, string $hasta, ?string $moneda, array $visibilidad): array
    {
        $consulta = DB::table('movimientos_tesoreria as mt')
            ->where('mt.empresa_id', $empresa->getKey())
            ->whereBetween('mt.fecha', [$desde.' 00:00:00', $hasta.' 23:59:59'])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('mt.moneda', $moneda));

        if ($visibilidad['caja'] && ! $visibilidad['bancos']) {
            $consulta->whereNotNull('mt.caja_id');
        } elseif ($visibilidad['bancos'] && ! $visibilidad['caja']) {
            $consulta->whereNotNull('mt.cuenta_bancaria_id');
        }

        $filas = $consulta
            ->selectRaw('mt.moneda, mt.tipo, mt.sentido, COUNT(mt.id) as cantidad_movimientos, SUM(mt.importe) as importe, SUM(mt.importe_moneda_base) as importe_moneda_base')
            ->groupBy('mt.moneda', 'mt.tipo', 'mt.sentido')
            ->orderBy('mt.moneda')->orderBy('mt.tipo')->orderBy('mt.sentido')
            ->get();
        $porMoneda = $filas->groupBy('moneda')->map(function (Collection $monedaFilas, string $codigo): array {
            $entradas = BigDecimal::zero()->toScale(2);
            $salidas = BigDecimal::zero()->toScale(2);
            $entradasBase = BigDecimal::zero()->toScale(2);
            $salidasBase = BigDecimal::zero()->toScale(2);
            foreach ($monedaFilas as $fila) {
                $importe = BigDecimal::of((string) $fila->importe)->toScale(2, RoundingMode::HalfUp);
                $base = BigDecimal::of((string) $fila->importe_moneda_base)->toScale(2, RoundingMode::HalfUp);
                if ($fila->sentido === 'entrada') {
                    $entradas = $entradas->plus($importe);
                    $entradasBase = $entradasBase->plus($base);
                } else {
                    $salidas = $salidas->plus($importe);
                    $salidasBase = $salidasBase->plus($base);
                }
            }

            return [
                'moneda' => (string) $codigo,
                'entradas' => (string) $entradas,
                'salidas' => (string) $salidas,
                'movimiento_neto_registrado' => (string) $entradas->minus($salidas)->toScale(2, RoundingMode::HalfUp),
                'entradas_moneda_base_registrada' => (string) $entradasBase,
                'salidas_moneda_base_registrada' => (string) $salidasBase,
                'neto_moneda_base_registrado' => (string) $entradasBase->minus($salidasBase)->toScale(2, RoundingMode::HalfUp),
            ];
        })->values();

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'moneda_filtro' => $moneda,
            'naturaleza' => 'Movimiento operativo de tesorería según el libro de movimientos, incluidas reversión y transferencias. No es flujo de efectivo contable ni estado financiero oficial; las diferencias por moneda se mantienen separadas.',
            'fuente' => 'movimientos_tesoreria, usando importe y tipo de cambio/importe base persistidos en cada movimiento.',
            'por_moneda' => $porMoneda,
            'por_tipo_y_sentido' => $filas->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'tipo' => (string) $fila->tipo,
                'sentido' => (string) $fila->sentido,
                'cantidad_movimientos' => (int) $fila->cantidad_movimientos,
                'importe' => $this->dinero((string) $fila->importe),
                'importe_moneda_base' => $this->dinero((string) $fila->importe_moneda_base),
            ])->values(),
        ];
    }

    private function consultaDimensionalVentas(Empresa $empresa, string $dimension, string $desde, string $hasta, ?string $moneda): Builder
    {
        $consulta = DB::table('documentos_financieros_venta as dfv')
            ->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'dfv.empresa_id')->on('pv.id', '=', 'dfv.pedido_venta_id');
            })
            ->where('dfv.empresa_id', $empresa->getKey())
            ->whereBetween('dfv.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('dfv.moneda', $moneda));

        if ($dimension === 'cliente') {
            $consulta->join('terceros as t', function ($join): void {
                $join->on('t.empresa_id', '=', 'dfv.empresa_id')->on('t.id', '=', 'dfv.tercero_id');
            })
                ->selectRaw('dfv.tercero_id as dimension_id, t.razon_social as dimension_nombre, dfv.moneda')
                ->addSelect(DB::raw('COUNT(dfv.id) as cantidad_documentos'))
                ->addSelect(DB::raw('SUM(dfv.subtotal) as subtotal, SUM(dfv.total_descuento) as descuento, SUM(dfv.base_imponible) as base_imponible, SUM(dfv.total_impuesto) as impuesto_registrado, SUM(dfv.total) as importe_total'))
                ->groupBy('dfv.tercero_id', 't.razon_social', 'dfv.moneda');
        } elseif ($dimension === 'vendedor') {
            $consulta->join('users as u', 'u.id', '=', 'pv.usuario_solicita_id')
                ->selectRaw('pv.usuario_solicita_id as dimension_id, u.name as dimension_nombre, dfv.moneda')
                ->addSelect(DB::raw('COUNT(dfv.id) as cantidad_documentos'))
                ->addSelect(DB::raw('SUM(dfv.subtotal) as subtotal, SUM(dfv.total_descuento) as descuento, SUM(dfv.base_imponible) as base_imponible, SUM(dfv.total_impuesto) as impuesto_registrado, SUM(dfv.total) as importe_total'))
                ->groupBy('pv.usuario_solicita_id', 'u.name', 'dfv.moneda');
        } else {
            $consulta->join('documento_financiero_venta_detalles as dfd', function ($join): void {
                $join->on('dfd.empresa_id', '=', 'dfv.empresa_id')->on('dfd.documento_financiero_venta_id', '=', 'dfv.id');
            })
                ->selectRaw('pvd.producto_id as dimension_id, dfd.codigo_producto as dimension_nombre, dfv.moneda')
                ->addSelect(DB::raw('COUNT(DISTINCT dfv.id) as cantidad_documentos'))
                ->addSelect(DB::raw('SUM(dfd.subtotal) as subtotal, SUM(dfd.descuento + dfd.descuento_documento) as descuento, SUM(dfd.base_imponible) as base_imponible, SUM(dfd.impuesto) as impuesto_registrado, SUM(dfd.total) as importe_total'))
                ->join('pedido_venta_detalles as pvd', function ($join): void {
                    $join->on('pvd.empresa_id', '=', 'dfd.empresa_id')->on('pvd.id', '=', 'dfd.pedido_venta_detalle_id');
                })
                ->groupBy('pvd.producto_id', 'dfd.codigo_producto', 'dfv.moneda');
        }

        return $consulta;
    }

    /** @return Collection<int, object> */
    private function devolucionesPorDimension(Empresa $empresa, string $dimension, string $desde, string $hasta, ?string $moneda): Collection
    {
        $consulta = DB::table('notas_credito_venta as ncv')
            ->leftJoin('reversiones_notas_credito_venta as rnc', function ($join): void {
                $join->on('rnc.empresa_id', '=', 'ncv.empresa_id')->on('rnc.nota_credito_venta_id', '=', 'ncv.id');
            })
            ->where('ncv.empresa_id', $empresa->getKey())
            ->whereNull('rnc.id')
            ->whereBetween('ncv.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('ncv.moneda', $moneda));

        if ($dimension === 'cliente') {
            $consulta->selectRaw('ncv.tercero_id as dimension_id, ncv.moneda, SUM(ncv.importe_total) as importe_devuelto')
                ->groupBy('ncv.tercero_id', 'ncv.moneda');
        } elseif ($dimension === 'vendedor') {
            $consulta->join('devoluciones_venta as dv', function ($join): void {
                $join->on('dv.empresa_id', '=', 'ncv.empresa_id')->on('dv.id', '=', 'ncv.devolucion_venta_id');
            })->join('despachos_venta as d', function ($join): void {
                $join->on('d.empresa_id', '=', 'dv.empresa_id')->on('d.id', '=', 'dv.despacho_venta_id');
            })->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'd.empresa_id')->on('pv.id', '=', 'd.pedido_venta_id');
            })
                ->selectRaw('pv.usuario_solicita_id as dimension_id, ncv.moneda, SUM(ncv.importe_total) as importe_devuelto')
                ->groupBy('pv.usuario_solicita_id', 'ncv.moneda');
        } else {
            $consulta->join('nota_credito_venta_detalles as ncd', function ($join): void {
                $join->on('ncd.empresa_id', '=', 'ncv.empresa_id')->on('ncd.nota_credito_venta_id', '=', 'ncv.id');
            })->join('documento_financiero_venta_detalles as dfd', function ($join): void {
                $join->on('dfd.empresa_id', '=', 'ncd.empresa_id')
                    ->on('dfd.documento_financiero_venta_id', '=', 'ncd.documento_financiero_venta_id')
                    ->on('dfd.id', '=', 'ncd.documento_financiero_venta_detalle_id');
            })->join('pedido_venta_detalles as pvd', function ($join): void {
                $join->on('pvd.empresa_id', '=', 'dfd.empresa_id')->on('pvd.id', '=', 'dfd.pedido_venta_detalle_id');
            })
                ->selectRaw('pvd.producto_id as dimension_id, ncv.moneda, SUM(ncd.importe_total) as importe_devuelto')
                ->groupBy('pvd.producto_id', 'ncv.moneda');
        }

        return $consulta->get();
    }

    /** @return Collection<int, object> */
    private function debitosPorDimension(Empresa $empresa, string $dimension, string $desde, string $hasta, ?string $moneda): Collection
    {
        $consulta = DB::table('notas_debito_venta as ndv')
            ->leftJoin('reversiones_notas_debito_venta as rnd', function ($join): void {
                $join->on('rnd.empresa_id', '=', 'ndv.empresa_id')->on('rnd.nota_debito_venta_id', '=', 'ndv.id');
            })
            ->join('documentos_financieros_venta as dfv', function ($join): void {
                $join->on('dfv.empresa_id', '=', 'ndv.empresa_id')->on('dfv.id', '=', 'ndv.documento_financiero_venta_id');
            })
            ->where('ndv.empresa_id', $empresa->getKey())
            ->whereNull('rnd.id')
            ->whereBetween('ndv.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('ndv.moneda', $moneda));

        if ($dimension === 'cliente') {
            $consulta->selectRaw('dfv.tercero_id as dimension_id, ndv.moneda, SUM(ndv.importe_total) as importe_debito')
                ->groupBy('dfv.tercero_id', 'ndv.moneda');
        } else {
            $consulta->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'dfv.empresa_id')->on('pv.id', '=', 'dfv.pedido_venta_id');
            })
                ->selectRaw('pv.usuario_solicita_id as dimension_id, ndv.moneda, SUM(ndv.importe_total) as importe_debito')
                ->groupBy('pv.usuario_solicita_id', 'ndv.moneda');
        }

        return $consulta->get();
    }

    /** @return list<array{moneda: string, importe_debito_no_asignado: string}> */
    private function debitosSinDesglosePorMoneda(Empresa $empresa, string $desde, string $hasta, ?string $moneda): array
    {
        return DB::table('notas_debito_venta as ndv')
            ->leftJoin('reversiones_notas_debito_venta as rnd', function ($join): void {
                $join->on('rnd.empresa_id', '=', 'ndv.empresa_id')->on('rnd.nota_debito_venta_id', '=', 'ndv.id');
            })
            ->where('ndv.empresa_id', $empresa->getKey())
            ->whereNull('rnd.id')
            ->whereBetween('ndv.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('ndv.moneda', $moneda))
            ->selectRaw('ndv.moneda, SUM(ndv.importe_total) as importe_debito_no_asignado')
            ->groupBy('ndv.moneda')
            ->orderBy('ndv.moneda')
            ->get()
            ->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'importe_debito_no_asignado' => $this->dinero((string) $fila->importe_debito_no_asignado),
            ])->all();
    }

    /** @return Collection<int, object> */
    private function bonificacionesPorDimension(Empresa $empresa, string $dimension, string $desde, string $hasta, ?string $moneda): Collection
    {
        $consulta = DB::table('despacho_venta_detalles as dvd')
            ->join('despachos_venta as d', function ($join): void {
                $join->on('d.empresa_id', '=', 'dvd.empresa_id')->on('d.id', '=', 'dvd.despacho_venta_id');
            })
            ->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'd.empresa_id')->on('pv.id', '=', 'd.pedido_venta_id');
            })
            ->where('dvd.empresa_id', $empresa->getKey())
            ->whereBetween('d.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('pv.moneda', $moneda));

        if ($dimension === 'cliente') {
            $consulta->selectRaw('pv.tercero_id as dimension_id, pv.moneda, SUM(dvd.cantidad_bonificada) as cantidad_bonificada')
                ->groupBy('pv.tercero_id', 'pv.moneda');
        } elseif ($dimension === 'vendedor') {
            $consulta->selectRaw('pv.usuario_solicita_id as dimension_id, pv.moneda, SUM(dvd.cantidad_bonificada) as cantidad_bonificada')
                ->groupBy('pv.usuario_solicita_id', 'pv.moneda');
        } else {
            $consulta->join('pedido_venta_detalles as pvd', function ($join): void {
                $join->on('pvd.empresa_id', '=', 'dvd.empresa_id')->on('pvd.id', '=', 'dvd.pedido_venta_detalle_id');
            })
                ->selectRaw('pvd.producto_id as dimension_id, pv.moneda, SUM(dvd.cantidad_bonificada) as cantidad_bonificada')
                ->groupBy('pvd.producto_id', 'pv.moneda');
        }

        return $consulta->get();
    }

    /** @return array<string, mixed> */
    private function ventasPorSucursal(
        Empresa $empresa,
        string $desde,
        string $hasta,
        ?string $moneda,
        int $pagina,
        int $porPagina,
        bool $incluirAjustesCxc,
    ): array {
        $consulta = DB::table('despacho_venta_detalles as dvd')
            ->join('despachos_venta as d', function ($join): void {
                $join->on('d.empresa_id', '=', 'dvd.empresa_id')->on('d.id', '=', 'dvd.despacho_venta_id');
            })
            ->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'd.empresa_id')->on('pv.id', '=', 'd.pedido_venta_id');
            })
            ->join('pedido_venta_detalles as pvd', function ($join): void {
                $join->on('pvd.empresa_id', '=', 'dvd.empresa_id')->on('pvd.id', '=', 'dvd.pedido_venta_detalle_id');
            })
            ->leftJoin('sucursales as s', function ($join): void {
                $join->on('s.empresa_id', '=', 'd.empresa_id')->on('s.id', '=', 'd.sucursal_id');
            })
            ->where('d.empresa_id', $empresa->getKey())
            ->whereBetween('d.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('pv.moneda', $moneda))
            ->selectRaw('d.sucursal_id as dimension_id, COALESCE(s.nombre, ?) as dimension_nombre, pv.moneda', ['Sin sucursal'])
            ->addSelect(DB::raw('COUNT(DISTINCT d.id) as cantidad_despachos'))
            ->selectRaw('SUM(dvd.cantidad) as cantidad_despachada, SUM(dvd.cantidad_cobrable) as cantidad_cobrable, SUM(dvd.cantidad_bonificada) as cantidad_bonificada')
            ->selectRaw('SUM(dvd.cantidad_cobrable * pvd.precio_unitario) as importe_referencial_sin_impuestos')
            ->groupBy('d.sucursal_id', 's.nombre', 'pv.moneda');
        $total = DB::query()->fromSub(clone $consulta, 'resumen_sucursal')->count();
        $datos = (clone $consulta)
            ->orderBy('dimension_nombre')->orderBy('pv.moneda')->forPage($pagina, $porPagina)->get()
            ->map(function (object $fila): array {
                return [
                    'sucursal_id' => $fila->dimension_id === null ? null : (int) $fila->dimension_id,
                    'sucursal' => (string) $fila->dimension_nombre,
                    'moneda' => (string) $fila->moneda,
                    'cantidad_despachos' => (int) $fila->cantidad_despachos,
                    'cantidad_despachada' => (string) BigDecimal::of((string) $fila->cantidad_despachada)->toScale(6, RoundingMode::HalfUp),
                    'cantidad_cobrable' => (string) BigDecimal::of((string) $fila->cantidad_cobrable)->toScale(6, RoundingMode::HalfUp),
                    'cantidad_bonificada' => (string) BigDecimal::of((string) $fila->cantidad_bonificada)->toScale(6, RoundingMode::HalfUp),
                    'importe_referencial_sin_impuestos' => $this->dinero((string) $fila->importe_referencial_sin_impuestos),
                ];
            })->values();
        $servicios = DB::table('entregas_servicio_venta as esv')
            ->join('entrega_servicio_venta_detalles as esvd', function ($join): void {
                $join->on('esvd.empresa_id', '=', 'esv.empresa_id')->on('esvd.entrega_servicio_venta_id', '=', 'esv.id');
            })
            ->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'esv.empresa_id')->on('pv.id', '=', 'esv.pedido_venta_id');
            })
            ->where('esv.empresa_id', $empresa->getKey())
            ->whereBetween('esv.fecha', [$desde, $hasta])
            ->when($moneda !== null, fn (Builder $query): Builder => $query->where('pv.moneda', $moneda))
            ->selectRaw('pv.moneda, COUNT(DISTINCT esv.id) as entregas, SUM(esvd.cantidad) as cantidad_atendida')
            ->groupBy('pv.moneda')->get()
            ->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'entregas_servicio' => (int) $fila->entregas,
                'cantidad_atendida' => (string) BigDecimal::of((string) $fila->cantidad_atendida)->toScale(6, RoundingMode::HalfUp),
            ])->values();

        return [
            'dimension' => 'sucursal',
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'moneda_filtro' => $moneda,
            'naturaleza' => 'Reporte operativo de despachos físicos por sucursal fotografiada al despacho. El importe es referencial (cantidad cobrable por precio del pedido), sin descuentos globales ni impuestos; no es venta neta ni ingreso contable. Las líneas de servicio no tienen sucursal física y se informan aparte.',
            'fuente' => 'despachos_venta.sucursal_id (snapshot), despacho_venta_detalles, pedido_venta_detalles y pedidos_venta.',
            'ajustes_cxc_incluidos' => $incluirAjustesCxc,
            'notas_debito_sin_desglose_por_moneda' => $incluirAjustesCxc
                ? $this->debitosSinDesglosePorMoneda($empresa, $desde, $hasta, $moneda)
                : [],
            'paginacion' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
            'datos' => $datos,
            'servicios_sin_sucursal' => $servicios,
        ];
    }

    private function clave(string $id, string $moneda): string
    {
        return $id.'|'.$moneda;
    }

    private function dinero(string $valor): string
    {
        return (string) BigDecimal::of($valor)->toScale(2, RoundingMode::HalfUp);
    }

    private function cantidad(string $valor): string
    {
        return (string) BigDecimal::of($valor)->toScale(6, RoundingMode::HalfUp);
    }
}
