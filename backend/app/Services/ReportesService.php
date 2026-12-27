<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\TrasladoInventario;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportesService
{
    public function __construct(private readonly VersionKardexInventarioQuery $versionKardex) {}

    /** @return array<string, mixed> */
    public function resumen(
        Empresa $empresa,
        string $desde,
        string $hasta,
        bool $incluirVentas = true,
        bool $incluirCompras = true,
        bool $incluirInventario = true,
        bool $incluirCostosInventario = true,
    ): array {
        return DB::transaction(function () use ($empresa, $desde, $hasta, $incluirVentas, $incluirCompras, $incluirInventario, $incluirCostosInventario): array {
            $reporte = [
                'periodo' => ['desde' => $desde, 'hasta' => $hasta],
                'moneda_base' => $empresa->codigo_moneda,
            ];

            if ($incluirVentas) {
                $reporte['ventas_despachadas'] = $this->resumirDespachos($empresa, $desde, $hasta, $incluirCostosInventario);
            }

            if ($incluirCompras) {
                $reporte['compras_recibidas'] = $this->resumirRecepciones($empresa, $desde, $hasta);
            }

            if ($incluirInventario) {
                $reporte['inventario_actual'] = $this->resumenExistencias($empresa);
            }

            return $reporte;
        }, 3);
    }

    /** @return array<string, mixed> */
    public function ventas(Empresa $empresa, string $desde, string $hasta, bool $incluirCostosInventario = true): array
    {
        return DB::transaction(function () use ($empresa, $desde, $hasta, $incluirCostosInventario): array {
            $porMoneda = [];
            $porDia = [];
            $productos = [];
            $despachos = [];

            foreach ($this->consultaLineasDespachadas($empresa, $desde, $hasta, $incluirCostosInventario)->cursor() as $fila) {
                $moneda = (string) $fila->moneda;
                $cantidad = BigDecimal::of((string) $fila->cantidad);
                $importe = $cantidad->multipliedBy((string) $fila->precio_unitario)->toScale(10, RoundingMode::HalfUp);
                $tipoCambio = $fila->tipo_cambio === null ? '1' : (string) $fila->tipo_cambio;
                $importeBase = $importe->multipliedBy($tipoCambio)->toScale(10, RoundingMode::HalfUp);
                $costo = $incluirCostosInventario
                    ? BigDecimal::of((string) $fila->costo_total)->toScale(10, RoundingMode::HalfUp)
                    : BigDecimal::zero()->toScale(10);

                $porMoneda[$moneda] ??= $this->acumuladorMoneda();
                $porMoneda[$moneda]['importe'] = $porMoneda[$moneda]['importe']->plus($importe);
                $porMoneda[$moneda]['importe_base'] = $porMoneda[$moneda]['importe_base']->plus($importeBase);
                if ($incluirCostosInventario) {
                    $porMoneda[$moneda]['costo_base'] = $porMoneda[$moneda]['costo_base']->plus($costo);
                }
                $porMoneda[$moneda]['cantidad'] = $porMoneda[$moneda]['cantidad']->plus($cantidad);

                $claveDia = $fila->fecha.'|'.$moneda;
                $porDia[$claveDia] ??= [
                    'fecha' => $fila->fecha,
                    'moneda' => $moneda,
                    'importe' => BigDecimal::zero(),
                    'importe_base' => BigDecimal::zero(),
                ];
                $porDia[$claveDia]['importe'] = $porDia[$claveDia]['importe']->plus($importe);
                $porDia[$claveDia]['importe_base'] = $porDia[$claveDia]['importe_base']->plus($importeBase);

                $claveProducto = $fila->producto_id.'|'.$moneda;
                $productos[$claveProducto] ??= [
                    'producto_id' => (int) $fila->producto_id,
                    'codigo' => $fila->codigo_producto,
                    'nombre' => $fila->nombre_producto,
                    'moneda' => $moneda,
                    'cantidad' => BigDecimal::zero(),
                    'importe' => BigDecimal::zero(),
                    'importe_base' => BigDecimal::zero(),
                ];
                $productos[$claveProducto]['cantidad'] = $productos[$claveProducto]['cantidad']->plus($cantidad);
                $productos[$claveProducto]['importe'] = $productos[$claveProducto]['importe']->plus($importe);
                $productos[$claveProducto]['importe_base'] = $productos[$claveProducto]['importe_base']->plus($importeBase);
                $despachos[(int) $fila->despacho_id] = true;
            }

            $monedas = collect($porMoneda)->map(function (array $valor, string $moneda) use ($incluirCostosInventario): array {
                $utilidad = $valor['importe_base']->minus($valor['costo_base']);

                $resumen = [
                    'moneda' => $moneda,
                    'importe' => (string) $valor['importe']->toScale(10, RoundingMode::HalfUp),
                    'importe_moneda_base' => (string) $valor['importe_base']->toScale(10, RoundingMode::HalfUp),
                    'cantidad' => (string) $valor['cantidad']->toScale(6, RoundingMode::HalfUp),
                ];

                if ($incluirCostosInventario) {
                    $resumen['costo_moneda_base'] = (string) $valor['costo_base']->toScale(10, RoundingMode::HalfUp);
                    $resumen['utilidad_bruta_estimada_moneda_base'] = (string) $utilidad->toScale(10, RoundingMode::HalfUp);
                }

                return $resumen;
            })->values();

            $porDia = collect($porDia)->map(fn (array $valor): array => [
                'fecha' => $valor['fecha'],
                'moneda' => $valor['moneda'],
                'importe' => (string) $valor['importe']->toScale(10, RoundingMode::HalfUp),
                'importe_moneda_base' => (string) $valor['importe_base']->toScale(10, RoundingMode::HalfUp),
            ])->sortBy(['fecha', 'moneda'])->values();

            $productos = collect($productos)->sort(function (array $izquierda, array $derecha): int {
                return $derecha['importe_base']->compareTo($izquierda['importe_base']);
            })->take(10)->map(fn (array $valor): array => [
                'producto_id' => $valor['producto_id'],
                'codigo' => $valor['codigo'],
                'nombre' => $valor['nombre'],
                'moneda' => $valor['moneda'],
                'cantidad' => (string) $valor['cantidad']->toScale(6, RoundingMode::HalfUp),
                'importe' => (string) $valor['importe']->toScale(10, RoundingMode::HalfUp),
                'importe_moneda_base' => (string) $valor['importe_base']->toScale(10, RoundingMode::HalfUp),
            ])->values();

            return [
                'cantidad_despachos' => count($despachos),
                'por_moneda' => $monedas,
                'por_dia' => $porDia,
                'productos_mas_vendidos' => $productos,
            ];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function documentosFinancierosVenta(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina): array
    {
        $consulta = $this->consultaDocumentosFinancierosVenta($empresa, $desde, $hasta);
        $total = (clone $consulta)->count('dfv.id');
        $porMoneda = (clone $consulta)
            ->select('dfv.moneda')
            ->selectRaw('COUNT(dfv.id) as cantidad_documentos')
            ->selectRaw('SUM(dfv.subtotal) as subtotal')
            ->selectRaw('SUM(dfv.total_descuento) as total_descuento')
            ->selectRaw('SUM(dfv.base_imponible) as base_imponible')
            ->selectRaw('SUM(dfv.total_impuesto) as total_impuesto')
            ->selectRaw('SUM(dfv.total) as total')
            ->groupBy('dfv.moneda')
            ->orderBy('dfv.moneda')
            ->get()
            ->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'cantidad_documentos' => (int) $fila->cantidad_documentos,
                'subtotal' => (string) BigDecimal::of((string) $fila->subtotal)->toScale(2, RoundingMode::HalfUp),
                'total_descuento' => (string) BigDecimal::of((string) $fila->total_descuento)->toScale(2, RoundingMode::HalfUp),
                'base_imponible' => (string) BigDecimal::of((string) $fila->base_imponible)->toScale(2, RoundingMode::HalfUp),
                'total_impuesto' => (string) BigDecimal::of((string) $fila->total_impuesto)->toScale(2, RoundingMode::HalfUp),
                'total' => (string) BigDecimal::of((string) $fila->total)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        $datos = (clone $consulta)
            ->select([
                'dfv.numero', 'dfv.fecha', 'dfv.naturaleza', 'dfv.condicion_pago', 'dfv.moneda',
                'dfv.subtotal', 'dfv.total_descuento', 'dfv.base_imponible', 'dfv.total_impuesto', 'dfv.total',
                't.razon_social as cliente',
            ])
            ->orderByDesc('dfv.fecha')
            ->orderByDesc('dfv.id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => [
                'numero' => $fila->numero,
                'fecha' => $fila->fecha,
                'naturaleza' => $fila->naturaleza,
                'condicion_pago' => $fila->condicion_pago,
                'moneda' => $fila->moneda,
                'cliente' => $fila->cliente,
                'subtotal' => (string) BigDecimal::of((string) $fila->subtotal)->toScale(2, RoundingMode::HalfUp),
                'total_descuento' => (string) BigDecimal::of((string) $fila->total_descuento)->toScale(2, RoundingMode::HalfUp),
                'base_imponible' => (string) BigDecimal::of((string) $fila->base_imponible)->toScale(2, RoundingMode::HalfUp),
                'total_impuesto' => (string) BigDecimal::of((string) $fila->total_impuesto)->toScale(2, RoundingMode::HalfUp),
                'total' => (string) BigDecimal::of((string) $fila->total)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'cantidad_documentos' => $total,
            'por_moneda' => $porMoneda,
            'detalle' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'datos' => $datos,
            ],
            'naturaleza_informativa' => 'Documentos comerciales no fiscales confirmados; el total origina cuentas por cobrar y no representa emisión fiscal.',
        ];
    }

    /** @return array<string, mixed> */
    public function facturasProveedorConfirmadas(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina): array
    {
        $consulta = $this->consultaFacturasProveedorConfirmadas($empresa, $desde, $hasta);
        $total = (clone $consulta)->count('cpp.id');
        $porMoneda = (clone $consulta)
            ->select('cpp.moneda')
            ->selectRaw('COUNT(cpp.id) as cantidad_facturas')
            ->selectRaw('SUM(cpp.total) as importe_total')
            ->selectRaw('SUM(cpp.total_moneda_base) as importe_total_moneda_base')
            ->groupBy('cpp.moneda')
            ->orderBy('cpp.moneda')
            ->get()
            ->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'cantidad_facturas' => (int) $fila->cantidad_facturas,
                'importe_total' => (string) BigDecimal::of((string) $fila->importe_total)->toScale(2, RoundingMode::HalfUp),
                'importe_total_moneda_base' => (string) BigDecimal::of((string) $fila->importe_total_moneda_base)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        $datos = (clone $consulta)
            ->select([
                'fp.documento_tipo', 'fp.documento_serie', 'fp.documento_numero', 'fp.fecha_documento',
                'fp.condicion_pago', 'fp.moneda', 'fp.tipo_cambio', 'cpp.total', 'cpp.total_moneda_base',
                't.razon_social as proveedor', 'oc.numero as orden_compra_numero', 'cpp.reconocida_at as fecha_reconocimiento_utc',
            ])
            ->orderByDesc('cpp.reconocida_at')
            ->orderByDesc('cpp.id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => [
                'documento_tipo' => $fila->documento_tipo,
                'documento_serie' => $fila->documento_serie,
                'documento_numero' => $fila->documento_numero,
                'fecha_documento' => $fila->fecha_documento,
                'fecha_reconocimiento' => $this->fechaReconocimientoLocal($fila->fecha_reconocimiento_utc, $empresa),
                'condicion_pago' => $fila->condicion_pago,
                'moneda' => $fila->moneda,
                'tipo_cambio' => (string) BigDecimal::of((string) $fila->tipo_cambio)->toScale(8, RoundingMode::HalfUp),
                'proveedor' => $fila->proveedor,
                'orden_compra_numero' => $fila->orden_compra_numero,
                'importe_total' => (string) BigDecimal::of((string) $fila->total)->toScale(2, RoundingMode::HalfUp),
                'importe_total_moneda_base' => (string) BigDecimal::of((string) $fila->total_moneda_base)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        return [
            'periodo_reconocimiento' => ['desde' => $desde, 'hasta' => $hasta],
            'cantidad_facturas' => $total,
            'por_moneda' => $porMoneda,
            'detalle' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'datos' => $datos,
            ],
            'naturaleza_informativa' => 'Facturas proveedor confirmadas; cada factura reconocida origina una sola cuenta por pagar.',
        ];
    }

    /** @return iterable<object> */
    public function filasFacturasProveedorConfirmadasExportacion(Empresa $empresa, string $desde, string $hasta): iterable
    {
        $filas = $this->consultaFacturasProveedorConfirmadas($empresa, $desde, $hasta)
            ->select([
                'fp.documento_tipo', 'fp.documento_serie', 'fp.documento_numero', 'fp.fecha_documento',
                'fp.condicion_pago', 'fp.moneda', 'fp.tipo_cambio', 'cpp.total', 'cpp.total_moneda_base',
                't.razon_social as proveedor', 'oc.numero as orden_compra_numero', 'cpp.reconocida_at as fecha_reconocimiento_utc',
            ])
            ->orderBy('cpp.reconocida_at')
            ->orderBy('cpp.id')
            ->cursor();

        foreach ($filas as $fila) {
            $fila->fecha_reconocimiento = $this->fechaReconocimientoLocal($fila->fecha_reconocimiento_utc, $empresa);
            yield $fila;
        }
    }

    /** @return iterable<object> */
    public function filasDocumentosFinancierosVentaExportacion(Empresa $empresa, string $desde, string $hasta): iterable
    {
        return $this->consultaDocumentosFinancierosVenta($empresa, $desde, $hasta)
            ->select([
                'dfv.numero', 'dfv.fecha', 'dfv.naturaleza', 'dfv.condicion_pago', 'dfv.moneda',
                'dfv.subtotal', 'dfv.total_descuento', 'dfv.base_imponible', 'dfv.total_impuesto', 'dfv.total',
                't.razon_social as cliente',
            ])
            ->orderBy('dfv.fecha')
            ->orderBy('dfv.id')
            ->cursor();
    }

    /** @return array<string, mixed> */
    public function saldosFavor(
        Empresa $empresa,
        bool $incluirAnticiposClientes,
        bool $incluirAnticiposProveedores,
        bool $incluirNotasCredito,
        int $pagina,
        int $porPagina,
    ): array {
        $consulta = DB::query()->fromSub($this->consultaSaldosFavor(
            $empresa,
            $incluirAnticiposClientes,
            $incluirAnticiposProveedores,
            $incluirNotasCredito,
        ), 'saldos');

        $total = (clone $consulta)->count();
        $porTipoYMoneda = (clone $consulta)
            ->select(['tipo_saldo', 'moneda'])
            ->selectRaw('COUNT(*) as cantidad_operaciones')
            ->selectRaw('SUM(importe_original) as importe_original')
            ->selectRaw('SUM(importe_aplicado) as importe_aplicado')
            ->selectRaw('SUM(saldo_disponible) as saldo_disponible')
            ->groupBy('tipo_saldo', 'moneda')
            ->orderBy('tipo_saldo')
            ->orderBy('moneda')
            ->get()
            ->map(fn (object $fila): array => [
                'tipo_saldo' => (string) $fila->tipo_saldo,
                'moneda' => (string) $fila->moneda,
                'cantidad_operaciones' => (int) $fila->cantidad_operaciones,
                'importe_original' => (string) BigDecimal::of((string) $fila->importe_original)->toScale(2, RoundingMode::HalfUp),
                'importe_aplicado' => (string) BigDecimal::of((string) $fila->importe_aplicado)->toScale(2, RoundingMode::HalfUp),
                'saldo_disponible' => (string) BigDecimal::of((string) $fila->saldo_disponible)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        $datos = (clone $consulta)
            ->select([
                'tipo_saldo', 'referencia_id', 'numero_documento', 'fecha', 'tercero_id', 'tercero',
                'moneda', 'importe_original', 'importe_aplicado', 'saldo_disponible',
            ])
            ->orderByDesc('fecha')
            ->orderBy('tipo_saldo')
            ->orderBy('referencia_id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => [
                'tipo_saldo' => (string) $fila->tipo_saldo,
                'referencia_id' => (int) $fila->referencia_id,
                'numero_documento' => $fila->numero_documento,
                'fecha' => (string) $fila->fecha,
                'tercero_id' => (int) $fila->tercero_id,
                'tercero' => (string) $fila->tercero,
                'moneda' => (string) $fila->moneda,
                'importe_original' => (string) BigDecimal::of((string) $fila->importe_original)->toScale(2, RoundingMode::HalfUp),
                'importe_aplicado' => (string) BigDecimal::of((string) $fila->importe_aplicado)->toScale(2, RoundingMode::HalfUp),
                'saldo_disponible' => (string) BigDecimal::of((string) $fila->saldo_disponible)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        return [
            'corte' => 'actual',
            'cantidad_operaciones' => $total,
            'por_tipo_y_moneda' => $porTipoYMoneda,
            'detalle' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'datos' => $datos,
            ],
            'naturaleza_informativa' => 'Saldos disponibles al momento de consulta; se muestran por origen y moneda original, no son saldos bancarios ni un estado contable. Los anticipos provienen de cobros o pagos sin aplicar; las notas de crédito son comerciales no fiscales.',
        ];
    }

    /** @return iterable<object> */
    public function filasSaldosFavorExportacion(
        Empresa $empresa,
        bool $incluirAnticiposClientes,
        bool $incluirAnticiposProveedores,
        bool $incluirNotasCredito,
    ): iterable {
        return DB::query()
            ->fromSub($this->consultaSaldosFavor(
                $empresa,
                $incluirAnticiposClientes,
                $incluirAnticiposProveedores,
                $incluirNotasCredito,
            ), 'saldos')
            ->select([
                'tipo_saldo', 'referencia_id', 'numero_documento', 'fecha', 'tercero_id', 'tercero',
                'moneda', 'importe_original', 'importe_aplicado', 'saldo_disponible',
            ])
            ->orderByDesc('fecha')
            ->orderBy('tipo_saldo')
            ->orderBy('referencia_id')
            ->cursor();
    }

    /** @return array<string, mixed> */
    public function notasCreditoVenta(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina): array
    {
        $consulta = $this->consultaNotasCreditoVenta($empresa, $desde, $hasta);
        $total = (clone $consulta)->count('ncv.id');
        $porMoneda = (clone $consulta)
            ->select('ncv.moneda')
            ->selectRaw('COUNT(ncv.id) as cantidad_notas')
            ->selectRaw('SUM(ncv.importe_total) as importe_emitido')
            ->selectRaw('SUM(CASE WHEN reversion.id IS NULL THEN 1 ELSE 0 END) as cantidad_vigentes')
            ->selectRaw('SUM(CASE WHEN reversion.id IS NOT NULL THEN 1 ELSE 0 END) as cantidad_revertidas')
            ->selectRaw('SUM(CASE WHEN reversion.id IS NULL THEN ncv.importe_total ELSE 0 END) as importe_emitido_vigente')
            ->selectRaw('SUM(CASE WHEN reversion.id IS NOT NULL THEN ncv.importe_total ELSE 0 END) as importe_emitido_revertido')
            ->groupBy('ncv.moneda')
            ->orderBy('ncv.moneda')
            ->get()
            ->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'cantidad_notas' => (int) $fila->cantidad_notas,
                'importe_emitido' => (string) BigDecimal::of((string) $fila->importe_emitido)->toScale(2, RoundingMode::HalfUp),
                'cantidad_vigentes' => (int) $fila->cantidad_vigentes,
                'importe_emitido_vigente' => (string) BigDecimal::of((string) $fila->importe_emitido_vigente)->toScale(2, RoundingMode::HalfUp),
                'cantidad_revertidas' => (int) $fila->cantidad_revertidas,
                'importe_emitido_revertido' => (string) BigDecimal::of((string) $fila->importe_emitido_revertido)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        $datos = (clone $consulta)
            ->select([
                'ncv.numero', 'ncv.fecha', 'ncv.naturaleza', 'ncv.moneda', 'ncv.importe_total',
                'cliente.razon_social as cliente', 'reversion.fecha as fecha_reversion',
            ])
            ->selectRaw("CASE WHEN reversion.id IS NULL THEN 'vigente' ELSE 'revertida' END as estado")
            ->orderByDesc('ncv.fecha')
            ->orderByDesc('ncv.id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => [
                'numero' => $fila->numero,
                'fecha' => $fila->fecha,
                'naturaleza' => $fila->naturaleza,
                'cliente' => $fila->cliente,
                'moneda' => $fila->moneda,
                'importe_total' => (string) BigDecimal::of((string) $fila->importe_total)->toScale(2, RoundingMode::HalfUp),
                'estado' => $fila->estado,
                'fecha_reversion' => $fila->fecha_reversion,
            ])
            ->values();

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'cantidad_notas' => $total,
            'por_moneda' => $porMoneda,
            'detalle' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'datos' => $datos,
            ],
            'naturaleza_informativa' => 'Notas de crédito comerciales no fiscales; importes emitidos y estado actual, no representan resultado contable ni emisión fiscal.',
        ];
    }

    /** @return iterable<object> */
    public function filasNotasCreditoVentaExportacion(Empresa $empresa, string $desde, string $hasta): iterable
    {
        return $this->consultaNotasCreditoVenta($empresa, $desde, $hasta)
            ->select([
                'ncv.numero', 'ncv.fecha', 'ncv.naturaleza', 'ncv.moneda', 'ncv.importe_total',
                'cliente.razon_social as cliente', 'reversion.fecha as fecha_reversion',
            ])
            ->selectRaw("CASE WHEN reversion.id IS NULL THEN 'vigente' ELSE 'revertida' END as estado")
            ->orderBy('ncv.fecha')
            ->orderBy('ncv.id')
            ->cursor();
    }

    /** @return array<string, mixed> */
    public function serviciosAtendidos(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina): array
    {
        $consulta = $this->consultaServiciosAtendidos($empresa, $desde, $hasta);
        $totalLineas = (clone $consulta)->count('esvd.id');
        $cantidadEntregas = (clone $consulta)->distinct()->count('esv.id');
        $porUnidad = (clone $consulta)
            ->select('pvd.simbolo_unidad')
            ->selectRaw('SUM(esvd.cantidad) as cantidad')
            ->groupBy('pvd.simbolo_unidad')
            ->orderBy('pvd.simbolo_unidad')
            ->get()
            ->map(fn (object $fila): array => [
                'simbolo_unidad' => $fila->simbolo_unidad,
                'cantidad' => (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
            ])
            ->values();

        $datos = (clone $consulta)
            ->select([
                'esv.id as entrega_id', 'esv.numero as numero_entrega', 'esv.fecha',
                'pv.numero as pedido_numero', 'pvd.producto_id as servicio_id',
                'pvd.codigo_producto as codigo_servicio', 'pvd.nombre_producto as servicio',
                'pvd.simbolo_unidad', 'esvd.cantidad',
            ])
            ->orderByDesc('esv.fecha')
            ->orderByDesc('esv.id')
            ->orderBy('esvd.id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => [
                'entrega_id' => (int) $fila->entrega_id,
                'numero_entrega' => $fila->numero_entrega,
                'fecha' => $fila->fecha,
                'pedido_numero' => $fila->pedido_numero,
                'servicio_id' => (int) $fila->servicio_id,
                'codigo_servicio' => $fila->codigo_servicio,
                'servicio' => $fila->servicio,
                'simbolo_unidad' => $fila->simbolo_unidad,
                'cantidad' => (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
            ])
            ->values();

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'resumen' => [
                'cantidad_entregas' => $cantidadEntregas,
                'cantidad_lineas' => $totalLineas,
                'por_unidad' => $porUnidad,
            ],
            'detalle' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $totalLineas,
                'datos' => $datos,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function compras(Empresa $empresa, string $desde, string $hasta, int $pagina, int $porPagina): array
    {
        $consulta = $this->consultaRecepcionesCompra($empresa, $desde, $hasta);

        $porMoneda = (clone $consulta)
            ->select('oc.moneda')
            ->selectRaw('COUNT(DISTINCT rc.id) as cantidad_recepciones')
            ->selectRaw('SUM(rcd.costo_total) as importe_recibido')
            ->groupBy('oc.moneda')
            ->orderBy('oc.moneda')
            ->get()
            ->map(fn (object $fila): array => [
                'moneda' => (string) $fila->moneda,
                'cantidad_recepciones' => (int) $fila->cantidad_recepciones,
                'importe_recibido' => (string) BigDecimal::of((string) $fila->importe_recibido)->toScale(10, RoundingMode::HalfUp),
            ])
            ->values();

        $total = (clone $consulta)->count('rcd.id');
        $datos = (clone $consulta)
            ->select([
                'rc.id as recepcion_id', 'rc.numero as numero_recepcion', 'rc.fecha',
                'oc.numero as numero_orden', 'oc.moneda', 't.razon_social as proveedor',
                't.tipo_documento as proveedor_tipo_documento', 't.numero_documento as proveedor_numero_documento',
                'a.nombre as almacen', 'cd.codigo_producto', 'cd.nombre_producto', 'cd.simbolo_unidad',
                'rcd.cantidad', 'rcd.costo_unitario', 'rcd.costo_total',
            ])
            ->orderByDesc('rc.fecha')
            ->orderByDesc('rc.id')
            ->orderBy('rcd.id')
            ->forPage($pagina, $porPagina)
            ->get()
            ->map(fn (object $fila): array => [
                'recepcion_id' => (int) $fila->recepcion_id,
                'numero_recepcion' => $fila->numero_recepcion,
                'fecha' => $fila->fecha,
                'numero_orden' => $fila->numero_orden,
                'moneda' => $fila->moneda,
                'proveedor' => $fila->proveedor,
                'proveedor_tipo_documento' => $fila->proveedor_tipo_documento,
                'proveedor_numero_documento' => $fila->proveedor_numero_documento,
                'almacen' => $fila->almacen,
                'codigo_producto' => $fila->codigo_producto,
                'producto' => $fila->nombre_producto,
                'unidad' => $fila->simbolo_unidad,
                'cantidad' => (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
                'costo_unitario' => (string) BigDecimal::of((string) $fila->costo_unitario)->toScale(10, RoundingMode::HalfUp),
                'costo_total' => (string) BigDecimal::of((string) $fila->costo_total)->toScale(10, RoundingMode::HalfUp),
            ])
            ->values();

        return [
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'por_moneda' => $porMoneda,
            'detalle' => [
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total' => $total,
                'datos' => $datos,
            ],
        ];
    }

    /** @return iterable<object> */
    public function filasComprasExportacion(Empresa $empresa, string $desde, string $hasta): iterable
    {
        return $this->consultaRecepcionesCompra($empresa, $desde, $hasta)
            ->select([
                'rc.numero as numero_recepcion', 'rc.fecha', 'oc.numero as numero_orden', 'oc.moneda',
                't.razon_social as proveedor', 't.tipo_documento as proveedor_tipo_documento',
                't.numero_documento as proveedor_numero_documento', 'a.nombre as almacen',
                'cd.codigo_producto', 'cd.nombre_producto', 'cd.simbolo_unidad',
                'rcd.cantidad', 'rcd.costo_unitario', 'rcd.costo_total',
            ])
            ->orderBy('rc.fecha')
            ->orderBy('rc.id')
            ->orderBy('rcd.id')
            ->cursor();
    }

    /** @return array<string, mixed> */
    public function inventario(Empresa $empresa, int $pagina, int $porPagina, int $paginaTransito = 1): array
    {
        return DB::transaction(function () use ($empresa, $pagina, $porPagina, $paginaTransito): array {
            $consulta = $this->consultaExistencias($empresa);
            $resumen = $this->resumenExistencias($empresa);
            $filas = (clone $consulta)->orderBy('a.nombre')->orderBy('p.nombre')
                ->forPage($pagina, $porPagina)->get();
            $items = $filas->map(function (object $fila): array {
                $cantidad = BigDecimal::of((string) $fila->cantidad);
                $costo = BigDecimal::of((string) $fila->costo_promedio);

                return [
                    'almacen_id' => (int) $fila->almacen_id,
                    'almacen' => $fila->almacen,
                    'producto_id' => (int) $fila->producto_id,
                    'codigo' => $fila->codigo,
                    'producto' => $fila->producto,
                    'cantidad' => (string) $cantidad->toScale(6, RoundingMode::HalfUp),
                    'costo_promedio' => (string) $costo->toScale(10, RoundingMode::HalfUp),
                    'valoracion' => (string) $cantidad->multipliedBy($costo)->toScale(10, RoundingMode::HalfUp),
                ];
            });
            $consultaTransitos = $this->consultaTrasladosEnTransito($empresa);
            $totalTransitos = $consultaTransitos === null ? 0 : (clone $consultaTransitos)->count('traslado.id');
            $resumenTransitos = ['valoracion_moneda_base' => '0.0000000000'];
            $datosTransitos = collect();

            if ($consultaTransitos !== null) {
                $totales = (clone $consultaTransitos)
                    ->select([])
                    ->selectRaw('COALESCE(SUM((traslado.cantidad_enviada - traslado.cantidad_recibida) * COALESCE(kardex_transito_detalle.costo_unitario, salida.costo_unitario)), 0) as valoracion')
                    ->first();
                $resumenTransitos['valoracion_moneda_base'] = (string) BigDecimal::of((string) ($totales->valoracion ?? '0'))
                    ->toScale(10, RoundingMode::HalfUp);
                $datosTransitos = (clone $consultaTransitos)
                    ->select([
                        'traslado.id as traslado_id',
                        'traslado.referencia',
                        'origen.id as almacen_origen_id',
                        'origen.nombre as almacen_origen',
                        'destino.id as almacen_destino_id',
                        'destino.nombre as almacen_destino',
                        'producto.id as producto_id',
                        'producto.codigo',
                        'producto.nombre as producto',
                        'unidad.simbolo',
                    ])
                    ->selectRaw('COALESCE(kardex_transito_detalle.costo_unitario, salida.costo_unitario) as costo_unitario')
                    ->selectRaw('(traslado.cantidad_enviada - traslado.cantidad_recibida) as cantidad_pendiente')
                    ->orderBy('destino.nombre')
                    ->orderBy('producto.nombre')
                    ->orderBy('traslado.id')
                    ->forPage($paginaTransito, $porPagina)
                    ->get()
                    ->map(function (object $fila): array {
                        $cantidadPendiente = BigDecimal::of((string) $fila->cantidad_pendiente)->toScale(6, RoundingMode::HalfUp);
                        $costoUnitario = BigDecimal::of((string) $fila->costo_unitario)->toScale(10, RoundingMode::HalfUp);

                        return [
                            'traslado_id' => (int) $fila->traslado_id,
                            'referencia' => $fila->referencia,
                            'almacen_origen_id' => (int) $fila->almacen_origen_id,
                            'almacen_origen' => $fila->almacen_origen,
                            'almacen_destino_id' => (int) $fila->almacen_destino_id,
                            'almacen_destino' => $fila->almacen_destino,
                            'producto_id' => (int) $fila->producto_id,
                            'codigo' => $fila->codigo,
                            'producto' => $fila->producto,
                            'simbolo' => $fila->simbolo,
                            'cantidad_pendiente' => (string) $cantidadPendiente,
                            'costo_unitario' => (string) $costoUnitario,
                            'valoracion_moneda_base' => (string) $cantidadPendiente
                                ->multipliedBy($costoUnitario)
                                ->toScale(10, RoundingMode::HalfUp),
                        ];
                    });
            }

            return [
                'resumen' => $resumen,
                'existencias' => [
                    'pagina' => $pagina,
                    'por_pagina' => $porPagina,
                    'total' => $consulta->count(),
                    'datos' => $items,
                ],
                'transito' => [
                    'moneda_base' => $empresa->codigo_moneda,
                    'cantidad_traslados_pendientes' => $totalTransitos,
                    'valoracion_moneda_base' => $resumenTransitos['valoracion_moneda_base'],
                    'pagina' => $paginaTransito,
                    'por_pagina' => $porPagina,
                    'total' => $totalTransitos,
                    'datos' => $datosTransitos,
                ],
            ];
        }, 3);
    }

    /** @return iterable<object> */
    public function filasInventarioExportacion(Empresa $empresa): iterable
    {
        return $this->consultaExistencias($empresa)
            ->orderBy('a.nombre')
            ->orderBy('p.nombre')
            ->orderBy('ea.id')
            ->cursor();
    }

    /** @return iterable<object> */
    public function filasVentasExportacion(Empresa $empresa, string $desde, string $hasta, bool $incluirCostosInventario = true): iterable
    {
        return $this->consultaLineasDespachadas($empresa, $desde, $hasta, $incluirCostosInventario)->cursor();
    }

    /** @return iterable<object> */
    public function filasServiciosAtendidosExportacion(Empresa $empresa, string $desde, string $hasta): iterable
    {
        return $this->consultaServiciosAtendidos($empresa, $desde, $hasta)
            ->select([
                'esv.numero as numero_entrega', 'esv.fecha', 'pv.numero as pedido_numero',
                'pvd.codigo_producto as codigo_servicio', 'pvd.nombre_producto as servicio',
                'pvd.simbolo_unidad', 'esvd.cantidad',
            ])
            ->orderBy('esv.fecha')
            ->orderBy('esv.id')
            ->orderBy('esvd.id')
            ->cursor();
    }

    /** @return array<string, mixed> */
    public function resumenExistencias(Empresa $empresa): array
    {
        $cantidad = BigDecimal::zero();
        $valoracion = BigDecimal::zero();
        $productos = [];

        foreach ($this->consultaExistencias($empresa)->where('ea.cantidad', '>', 0)->cursor() as $fila) {
            $existencia = BigDecimal::of((string) $fila->cantidad);
            $cantidad = $cantidad->plus($existencia);
            $valoracion = $valoracion->plus(
                $existencia->multipliedBy((string) $fila->costo_promedio)->toScale(10, RoundingMode::HalfUp)
            );
            $productos[(int) $fila->producto_id] = true;
        }

        return [
            'productos_con_stock' => count($productos),
            'cantidad_unidades' => (string) $cantidad->toScale(6, RoundingMode::HalfUp),
            'valoracion_moneda_base' => (string) $valoracion->toScale(10, RoundingMode::HalfUp),
        ];
    }

    /** @return array<string, mixed> */
    private function resumirDespachos(Empresa $empresa, string $desde, string $hasta, bool $incluirCostosInventario): array
    {
        $detalle = $this->ventas($empresa, $desde, $hasta, $incluirCostosInventario);
        $costo = BigDecimal::zero();
        $ingresosBase = BigDecimal::zero();
        $unidades = BigDecimal::zero();

        foreach ($detalle['por_moneda'] as $moneda) {
            $ingresosBase = $ingresosBase->plus($moneda['importe_moneda_base']);
            $unidades = $unidades->plus($moneda['cantidad']);
            if ($incluirCostosInventario) {
                $costo = $costo->plus($moneda['costo_moneda_base']);
            }
        }

        $resumen = [
            'cantidad_despachos' => $detalle['cantidad_despachos'],
            'por_moneda' => $detalle['por_moneda'],
            'ingresos_moneda_base' => (string) $ingresosBase->toScale(10, RoundingMode::HalfUp),
            'cantidad_unidades' => (string) $unidades->toScale(6, RoundingMode::HalfUp),
        ];

        if ($incluirCostosInventario) {
            $resumen['costo_moneda_base'] = (string) $costo->toScale(10, RoundingMode::HalfUp);
            $resumen['utilidad_bruta_estimada_moneda_base'] = (string) $ingresosBase->minus($costo)->toScale(10, RoundingMode::HalfUp);
        }

        return $resumen;
    }

    /** @return array<string, mixed> */
    private function resumirRecepciones(Empresa $empresa, string $desde, string $hasta): array
    {
        $porMoneda = [];
        $recepciones = [];
        $lineas = DB::table('recepciones_compra as rc')
            ->join('recepcion_compra_detalles as rcd', function ($join): void {
                $join->on('rcd.empresa_id', '=', 'rc.empresa_id')
                    ->on('rcd.recepcion_compra_id', '=', 'rc.id');
            })
            ->join('ordenes_compra as oc', function ($join): void {
                $join->on('oc.empresa_id', '=', 'rc.empresa_id')
                    ->on('oc.id', '=', 'rc.orden_compra_id');
            })
            ->where('rc.empresa_id', $empresa->getKey())
            ->whereBetween('rc.fecha', [$desde, $hasta])
            ->select(['rc.id as recepcion_id', 'oc.moneda', 'rcd.costo_total']);

        foreach ($lineas->cursor() as $fila) {
            $moneda = (string) $fila->moneda;
            $porMoneda[$moneda] ??= BigDecimal::zero();
            $porMoneda[$moneda] = $porMoneda[$moneda]->plus((string) $fila->costo_total);
            $recepciones[(int) $fila->recepcion_id] = true;
        }

        return [
            'cantidad_recepciones' => count($recepciones),
            'por_moneda' => collect($porMoneda)->map(fn (BigDecimal $total, string $moneda): array => [
                'moneda' => $moneda,
                'importe' => (string) $total->toScale(10, RoundingMode::HalfUp),
            ])->values(),
        ];
    }

    private function consultaLineasDespachadas(Empresa $empresa, string $desde, string $hasta, bool $incluirCostosInventario = true): Builder
    {
        $consulta = DB::table('despacho_venta_detalles as dvd')
            ->join('despachos_venta as dv', function ($join): void {
                $join->on('dv.empresa_id', '=', 'dvd.empresa_id')
                    ->on('dv.id', '=', 'dvd.despacho_venta_id');
            })
            ->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'dv.empresa_id')
                    ->on('pv.id', '=', 'dv.pedido_venta_id');
            })
            ->join('pedido_venta_detalles as pvd', function ($join): void {
                $join->on('pvd.empresa_id', '=', 'dvd.empresa_id')
                    ->on('pvd.id', '=', 'dvd.pedido_venta_detalle_id');
            })
            ->join('movimientos_inventario as mi', function ($join): void {
                $join->on('mi.empresa_id', '=', 'dvd.empresa_id')
                    ->on('mi.operacion_id', '=', 'dvd.operacion_inventario_id')
                    ->on('mi.producto_id', '=', 'pvd.producto_id')
                    ->where('mi.tipo', '=', 'salida');
            })
            ->join('operaciones_inventario as oi', function ($join): void {
                $join->on('oi.empresa_id', '=', 'mi.empresa_id')->on('oi.id', '=', 'mi.operacion_id');
            })
            ->where('dvd.empresa_id', $empresa->getKey())
            ->whereBetween('dv.fecha', [$desde, $hasta]);

        $columnas = [
            'dv.id as despacho_id', 'dv.numero as despacho_numero', 'dv.fecha',
            'pv.numero as pedido_numero', 'pv.moneda', 'pv.tipo_cambio',
            'dvd.cantidad', 'pvd.producto_id', 'pvd.codigo_producto', 'pvd.nombre_producto',
            'pvd.precio_unitario',
        ];

        $consulta->select($columnas);
        if ($incluirCostosInventario) {
            $this->versionKardex->agregarVersionActual($consulta, 'mi', 'oi', 'kardex_despacho');
            $consulta->selectRaw('COALESCE(kardex_despacho_detalle.costo_unitario, mi.costo_unitario) as costo_unitario')
                ->selectRaw('COALESCE(kardex_despacho_detalle.costo_total, mi.costo_total) as costo_total');
        }

        return $consulta;
    }

    private function consultaDocumentosFinancierosVenta(Empresa $empresa, string $desde, string $hasta): Builder
    {
        return DB::table('documentos_financieros_venta as dfv')
            ->join('terceros as t', function ($join): void {
                $join->on('t.empresa_id', '=', 'dfv.empresa_id')
                    ->on('t.id', '=', 'dfv.tercero_id');
            })
            ->where('dfv.empresa_id', $empresa->getKey())
            ->whereBetween('dfv.fecha', [$desde, $hasta]);
    }

    private function consultaNotasCreditoVenta(Empresa $empresa, string $desde, string $hasta): Builder
    {
        return DB::table('notas_credito_venta as ncv')
            ->join('terceros as cliente', function ($join): void {
                $join->on('cliente.empresa_id', '=', 'ncv.empresa_id')
                    ->on('cliente.id', '=', 'ncv.tercero_id');
            })
            ->leftJoin('reversiones_notas_credito_venta as reversion', function ($join): void {
                $join->on('reversion.empresa_id', '=', 'ncv.empresa_id')
                    ->on('reversion.nota_credito_venta_id', '=', 'ncv.id');
            })
            ->where('ncv.empresa_id', $empresa->getKey())
            ->whereBetween('ncv.fecha', [$desde, $hasta]);
    }

    private function consultaSaldosFavor(
        Empresa $empresa,
        bool $incluirAnticiposClientes,
        bool $incluirAnticiposProveedores,
        bool $incluirNotasCredito,
    ): Builder {
        $consultas = [];
        $empresaId = (int) $empresa->getKey();

        if ($incluirAnticiposClientes) {
            $reversionesAplicaciones = DB::table('reversiones_aplicaciones_cobros')
                ->where('empresa_id', $empresaId)
                ->select(['empresa_id', 'cobro_aplicacion_id'])
                ->selectRaw('SUM(importe_operacion) as importe_revertido')
                ->groupBy('empresa_id', 'cobro_aplicacion_id');
            $aplicaciones = DB::table('cobro_aplicaciones as aplicacion')
                ->leftJoinSub($reversionesAplicaciones, 'reversiones_aplicacion', function ($join): void {
                    $join->on('reversiones_aplicacion.empresa_id', '=', 'aplicacion.empresa_id')
                        ->on('reversiones_aplicacion.cobro_aplicacion_id', '=', 'aplicacion.id');
                })
                ->where('aplicacion.empresa_id', $empresaId)
                ->select(['aplicacion.empresa_id', 'aplicacion.cobro_id'])
                ->selectRaw('SUM(aplicacion.importe_operacion - COALESCE(reversiones_aplicacion.importe_revertido, 0)) as importe_aplicado')
                ->groupBy('aplicacion.empresa_id', 'aplicacion.cobro_id');
            $reembolsos = DB::table('reembolsos_financieros')
                ->where('empresa_id', $empresaId)
                ->where('operacion_tipo', 'cobro')
                ->select(['empresa_id', 'cobro_id'])
                ->selectRaw('SUM(importe) as importe_reembolsado')
                ->groupBy('empresa_id', 'cobro_id');

            $consultas[] = DB::table('cobros as c')
                ->join('terceros as t', function ($join): void {
                    $join->on('t.empresa_id', '=', 'c.empresa_id')
                        ->on('t.id', '=', 'c.cliente_id');
                })
                ->leftJoinSub($aplicaciones, 'aplicaciones', function ($join): void {
                    $join->on('aplicaciones.empresa_id', '=', 'c.empresa_id')
                        ->on('aplicaciones.cobro_id', '=', 'c.id');
                })
                ->leftJoinSub($reembolsos, 'reembolsos', function ($join): void {
                    $join->on('reembolsos.empresa_id', '=', 'c.empresa_id')
                        ->on('reembolsos.cobro_id', '=', 'c.id');
                })
                ->leftJoin('reversiones_cobros as reversion', function ($join): void {
                    $join->on('reversion.empresa_id', '=', 'c.empresa_id')
                        ->on('reversion.cobro_id', '=', 'c.id');
                })
                ->where('c.empresa_id', $empresaId)
                ->whereNull('reversion.id')
                ->whereRaw('c.importe_total > COALESCE(aplicaciones.importe_aplicado, 0) + COALESCE(reembolsos.importe_reembolsado, 0)')
                ->selectRaw("'anticipo_cliente' as tipo_saldo")
                ->selectRaw('c.id as referencia_id, NULL as numero_documento, c.fecha')
                ->selectRaw('c.cliente_id as tercero_id, t.razon_social as tercero, c.moneda')
                ->selectRaw('c.importe_total as importe_original, COALESCE(aplicaciones.importe_aplicado, 0) as importe_aplicado')
                ->selectRaw('c.importe_total - COALESCE(aplicaciones.importe_aplicado, 0) - COALESCE(reembolsos.importe_reembolsado, 0) as saldo_disponible');
        }

        if ($incluirAnticiposProveedores) {
            $reversionesAplicaciones = DB::table('reversiones_aplicaciones_pagos')
                ->where('empresa_id', $empresaId)
                ->select(['empresa_id', 'pago_aplicacion_id'])
                ->selectRaw('SUM(importe_operacion) as importe_revertido')
                ->groupBy('empresa_id', 'pago_aplicacion_id');
            $aplicaciones = DB::table('pago_aplicaciones as aplicacion')
                ->leftJoinSub($reversionesAplicaciones, 'reversiones_aplicacion', function ($join): void {
                    $join->on('reversiones_aplicacion.empresa_id', '=', 'aplicacion.empresa_id')
                        ->on('reversiones_aplicacion.pago_aplicacion_id', '=', 'aplicacion.id');
                })
                ->where('aplicacion.empresa_id', $empresaId)
                ->select(['aplicacion.empresa_id', 'aplicacion.pago_id'])
                ->selectRaw('SUM(aplicacion.importe_operacion - COALESCE(reversiones_aplicacion.importe_revertido, 0)) as importe_aplicado')
                ->groupBy('aplicacion.empresa_id', 'aplicacion.pago_id');
            $reembolsos = DB::table('reembolsos_financieros')
                ->where('empresa_id', $empresaId)
                ->where('operacion_tipo', 'pago')
                ->select(['empresa_id', 'pago_id'])
                ->selectRaw('SUM(importe) as importe_reembolsado')
                ->groupBy('empresa_id', 'pago_id');

            $consultas[] = DB::table('pagos as p')
                ->join('terceros as t', function ($join): void {
                    $join->on('t.empresa_id', '=', 'p.empresa_id')
                        ->on('t.id', '=', 'p.proveedor_id');
                })
                ->leftJoinSub($aplicaciones, 'aplicaciones', function ($join): void {
                    $join->on('aplicaciones.empresa_id', '=', 'p.empresa_id')
                        ->on('aplicaciones.pago_id', '=', 'p.id');
                })
                ->leftJoinSub($reembolsos, 'reembolsos', function ($join): void {
                    $join->on('reembolsos.empresa_id', '=', 'p.empresa_id')
                        ->on('reembolsos.pago_id', '=', 'p.id');
                })
                ->leftJoin('reversiones_pagos as reversion', function ($join): void {
                    $join->on('reversion.empresa_id', '=', 'p.empresa_id')
                        ->on('reversion.pago_id', '=', 'p.id');
                })
                ->where('p.empresa_id', $empresaId)
                ->whereNull('reversion.id')
                ->whereRaw('p.importe_total > COALESCE(aplicaciones.importe_aplicado, 0) + COALESCE(reembolsos.importe_reembolsado, 0)')
                ->selectRaw("'anticipo_proveedor' as tipo_saldo")
                ->selectRaw('p.id as referencia_id, NULL as numero_documento, p.fecha')
                ->selectRaw('p.proveedor_id as tercero_id, t.razon_social as tercero, p.moneda')
                ->selectRaw('p.importe_total as importe_original, COALESCE(aplicaciones.importe_aplicado, 0) as importe_aplicado')
                ->selectRaw('p.importe_total - COALESCE(aplicaciones.importe_aplicado, 0) - COALESCE(reembolsos.importe_reembolsado, 0) as saldo_disponible');
        }

        if ($incluirNotasCredito) {
            $aplicaciones = DB::table('nota_credito_venta_aplicaciones')
                ->where('empresa_id', $empresaId)
                ->select(['empresa_id', 'nota_credito_venta_id'])
                ->selectRaw('SUM(importe_cuenta) as importe_aplicado')
                ->groupBy('empresa_id', 'nota_credito_venta_id');

            $consultas[] = DB::table('notas_credito_venta as ncv')
                ->join('terceros as t', function ($join): void {
                    $join->on('t.empresa_id', '=', 'ncv.empresa_id')
                        ->on('t.id', '=', 'ncv.tercero_id');
                })
                ->leftJoinSub($aplicaciones, 'aplicaciones', function ($join): void {
                    $join->on('aplicaciones.empresa_id', '=', 'ncv.empresa_id')
                        ->on('aplicaciones.nota_credito_venta_id', '=', 'ncv.id');
                })
                ->leftJoin('reversiones_notas_credito_venta as reversion', function ($join): void {
                    $join->on('reversion.empresa_id', '=', 'ncv.empresa_id')
                        ->on('reversion.nota_credito_venta_id', '=', 'ncv.id');
                })
                ->where('ncv.empresa_id', $empresaId)
                ->whereNull('reversion.id')
                ->whereRaw('ncv.importe_total > COALESCE(aplicaciones.importe_aplicado, 0)')
                ->selectRaw("'nota_credito_venta' as tipo_saldo")
                ->selectRaw('ncv.id as referencia_id, ncv.numero as numero_documento, ncv.fecha')
                ->selectRaw('ncv.tercero_id, t.razon_social as tercero, ncv.moneda')
                ->selectRaw('ncv.importe_total as importe_original, COALESCE(aplicaciones.importe_aplicado, 0) as importe_aplicado')
                ->selectRaw('ncv.importe_total - COALESCE(aplicaciones.importe_aplicado, 0) as saldo_disponible');
        }

        $consulta = array_shift($consultas);
        foreach ($consultas as $otraConsulta) {
            $consulta->unionAll($otraConsulta);
        }

        return $consulta;
    }

    private function consultaFacturasProveedorConfirmadas(Empresa $empresa, string $desde, string $hasta): Builder
    {
        $inicioUtc = CarbonImmutable::createFromFormat('!Y-m-d', $desde, $empresa->zona_horaria)
            ->utc()
            ->format('Y-m-d H:i:s');
        $finExclusivoUtc = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, $empresa->zona_horaria)
            ->addDay()
            ->utc()
            ->format('Y-m-d H:i:s');

        return DB::table('cuentas_por_pagar as cpp')
            ->join('facturas_proveedor as fp', function ($join): void {
                $join->on('fp.empresa_id', '=', 'cpp.empresa_id')
                    ->on('fp.id', '=', 'cpp.factura_proveedor_id');
            })
            ->join('terceros as t', function ($join): void {
                $join->on('t.empresa_id', '=', 'cpp.empresa_id')
                    ->on('t.id', '=', 'cpp.proveedor_id');
            })
            ->join('ordenes_compra as oc', function ($join): void {
                $join->on('oc.empresa_id', '=', 'fp.empresa_id')
                    ->on('oc.id', '=', 'fp.orden_compra_id');
            })
            ->where('cpp.empresa_id', $empresa->getKey())
            ->where('fp.estado', 'confirmada')
            ->where('cpp.reconocida_at', '>=', $inicioUtc)
            ->where('cpp.reconocida_at', '<', $finExclusivoUtc);
    }

    private function fechaReconocimientoLocal(string $reconocidaAt, Empresa $empresa): string
    {
        return CarbonImmutable::parse($reconocidaAt, 'UTC')
            ->setTimezone($empresa->zona_horaria)
            ->toDateString();
    }

    private function consultaServiciosAtendidos(Empresa $empresa, string $desde, string $hasta): Builder
    {
        return DB::table('entrega_servicio_venta_detalles as esvd')
            ->join('entregas_servicio_venta as esv', function ($join): void {
                $join->on('esv.empresa_id', '=', 'esvd.empresa_id')
                    ->on('esv.id', '=', 'esvd.entrega_servicio_venta_id');
            })
            ->join('pedido_venta_detalles as pvd', function ($join): void {
                $join->on('pvd.empresa_id', '=', 'esvd.empresa_id')
                    ->on('pvd.id', '=', 'esvd.pedido_venta_detalle_id')
                    ->where('pvd.tipo_producto', '=', 'servicio');
            })
            ->join('pedidos_venta as pv', function ($join): void {
                $join->on('pv.empresa_id', '=', 'pvd.empresa_id')
                    ->on('pv.id', '=', 'pvd.pedido_venta_id');
            })
            ->where('esvd.empresa_id', $empresa->getKey())
            ->whereBetween('esv.fecha', [$desde, $hasta]);
    }

    private function consultaRecepcionesCompra(Empresa $empresa, string $desde, string $hasta): Builder
    {
        return DB::table('recepcion_compra_detalles as rcd')
            ->join('recepciones_compra as rc', function ($join): void {
                $join->on('rc.empresa_id', '=', 'rcd.empresa_id')
                    ->on('rc.id', '=', 'rcd.recepcion_compra_id');
            })
            ->join('ordenes_compra as oc', function ($join): void {
                $join->on('oc.empresa_id', '=', 'rc.empresa_id')
                    ->on('oc.id', '=', 'rc.orden_compra_id');
            })
            ->join('terceros as t', function ($join): void {
                $join->on('t.empresa_id', '=', 'oc.empresa_id')
                    ->on('t.id', '=', 'oc.tercero_id');
            })
            ->join('almacenes as a', function ($join): void {
                $join->on('a.empresa_id', '=', 'rc.empresa_id')
                    ->on('a.id', '=', 'rc.almacen_id');
            })
            ->join('compra_detalles as cd', function ($join): void {
                $join->on('cd.empresa_id', '=', 'rcd.empresa_id')
                    ->on('cd.id', '=', 'rcd.compra_detalle_id');
            })
            ->where('rc.empresa_id', $empresa->getKey())
            ->whereBetween('rc.fecha', [$desde, $hasta]);
    }

    private function consultaExistencias(Empresa $empresa): Builder
    {
        return DB::table('existencias_almacen as ea')
            ->join('almacenes as a', function ($join): void {
                $join->on('a.empresa_id', '=', 'ea.empresa_id')->on('a.id', '=', 'ea.almacen_id');
            })
            ->join('productos as p', function ($join): void {
                $join->on('p.empresa_id', '=', 'ea.empresa_id')->on('p.id', '=', 'ea.producto_id');
            })
            ->where('ea.empresa_id', $empresa->getKey())
            ->select([
                'ea.almacen_id', 'a.nombre as almacen', 'ea.producto_id', 'p.codigo',
                'p.nombre as producto', 'ea.cantidad', 'ea.costo_promedio',
            ]);
    }

    private function consultaTrasladosEnTransito(Empresa $empresa): ?Builder
    {
        if (! Schema::hasTable('traslados_inventario')) {
            return null;
        }

        $consulta = DB::table('traslados_inventario as traslado')
            ->join('movimientos_inventario as salida', function ($join): void {
                $join->on('salida.empresa_id', '=', 'traslado.empresa_id')
                    ->on('salida.id', '=', 'traslado.movimiento_salida_id');
            })
            ->join('operaciones_inventario as operacion_salida', function ($join): void {
                $join->on('operacion_salida.empresa_id', '=', 'salida.empresa_id')
                    ->on('operacion_salida.id', '=', 'salida.operacion_id');
            })
            ->join('almacenes as origen', function ($join): void {
                $join->on('origen.empresa_id', '=', 'traslado.empresa_id')
                    ->on('origen.id', '=', 'traslado.almacen_origen_id');
            })
            ->join('almacenes as destino', function ($join): void {
                $join->on('destino.empresa_id', '=', 'traslado.empresa_id')
                    ->on('destino.id', '=', 'traslado.almacen_destino_id');
            })
            ->join('productos as producto', function ($join): void {
                $join->on('producto.empresa_id', '=', 'traslado.empresa_id')
                    ->on('producto.id', '=', 'traslado.producto_id');
            })
            ->join('unidades_medida as unidad', function ($join): void {
                $join->on('unidad.empresa_id', '=', 'producto.empresa_id')
                    ->on('unidad.id', '=', 'producto.unidad_medida_id');
            })
            ->where('traslado.empresa_id', $empresa->getKey())
            ->whereIn('traslado.estado', [
                TrasladoInventario::ESTADO_EN_TRANSITO,
                TrasladoInventario::ESTADO_RECIBIDO_PARCIAL,
            ])
            ->whereColumn('traslado.cantidad_recibida', '<', 'traslado.cantidad_enviada');

        $this->versionKardex->agregarVersionActual($consulta, 'salida', 'operacion_salida', 'kardex_transito');

        return $consulta;
    }

    /** @return array{importe: BigDecimal, importe_base: BigDecimal, costo_base: BigDecimal, cantidad: BigDecimal} */
    private function acumuladorMoneda(): array
    {
        return [
            'importe' => BigDecimal::zero(),
            'importe_base' => BigDecimal::zero(),
            'costo_base' => BigDecimal::zero(),
            'cantidad' => BigDecimal::zero(),
        ];
    }
}
