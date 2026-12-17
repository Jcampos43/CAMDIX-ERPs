<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\AntiguedadSaldosService;
use App\Services\ReportesService;
use App\Support\CsvSeguro;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportesController extends Controller
{
    public function __construct(
        private readonly ReportesService $reportes,
        private readonly AntiguedadSaldosService $antiguedad
    ) {}

    public function resumen(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        [$desde, $hasta] = $this->periodo($request);
        $usuario = $request->user();
        $verVentas = $usuario->can('ventas.ver');
        $verCompras = $usuario->can('compras.ver');
        $verInventario = $usuario->can('inventario.ver');

        return response()->json([
            'reporte' => $this->reportes->resumen(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $verVentas,
                $verCompras,
                $verInventario,
                $verInventario,
            ),
        ]);
    }

    public function ventas(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('ventas.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        [$desde, $hasta] = $this->periodo($request);

        return response()->json([
            'reporte' => $this->reportes->ventas(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $request->user()->can('inventario.ver'),
            ),
        ]);
    }

    public function saldosFavor(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $visibilidad = $this->visibilidadSaldosFavor($request);

        return response()->json([
            'reporte' => $this->reportes->saldosFavor(
                $this->empresaDelContexto($request),
                $visibilidad['clientes'],
                $visibilidad['proveedores'],
                $visibilidad['notas_credito'],
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarSaldosFavor(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        $visibilidad = $this->visibilidadSaldosFavor($request);
        $filas = $this->reportes->filasSaldosFavorExportacion(
            $this->empresaDelContexto($request),
            $visibilidad['clientes'],
            $visibilidad['proveedores'],
            $visibilidad['notas_credito'],
        );

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'tipo_saldo', 'referencia', 'fecha', 'tercero', 'tercero_id', 'moneda',
                'importe_original', 'importe_aplicado', 'saldo_disponible',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto($fila->tipo_saldo),
                    CsvSeguro::texto($fila->numero_documento ?? ($fila->tipo_saldo.' #'.$fila->referencia_id)),
                    CsvSeguro::texto($fila->fecha),
                    CsvSeguro::texto($fila->tercero),
                    (string) $fila->tercero_id,
                    CsvSeguro::texto($fila->moneda),
                    (string) BigDecimal::of((string) $fila->importe_original)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->importe_aplicado)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->saldo_disponible)->toScale(2, RoundingMode::HalfUp),
                ]);
            }

            fclose($salida);
        }, 'saldos-a-favor-actuales.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function documentosFinancierosVenta(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('ventas.documentos_financieros.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$desde, $hasta] = $this->periodo($request);

        return response()->json([
            'reporte' => $this->reportes->documentosFinancierosVenta(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarDocumentosFinancierosVenta(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('ventas.documentos_financieros.ver');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        [$desde, $hasta] = $this->periodo($request);
        $filas = $this->reportes->filasDocumentosFinancierosVentaExportacion(
            $this->empresaDelContexto($request),
            $desde,
            $hasta,
        );
        $nombre = "documentos-venta-confirmados_{$desde}_{$hasta}.csv";

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'fecha', 'numero', 'naturaleza', 'condicion_pago', 'moneda', 'cliente',
                'subtotal', 'total_descuento', 'base_imponible', 'total_impuesto', 'total',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $fila->fecha,
                    CsvSeguro::texto($fila->numero),
                    CsvSeguro::texto($fila->naturaleza),
                    CsvSeguro::texto($fila->condicion_pago),
                    CsvSeguro::texto($fila->moneda),
                    CsvSeguro::texto($fila->cliente),
                    (string) BigDecimal::of((string) $fila->subtotal)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->total_descuento)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->base_imponible)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->total_impuesto)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->total)->toScale(2, RoundingMode::HalfUp),
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function notasCreditoVenta(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('ventas.devoluciones.ver');
        $this->authorize('cuentas_por_cobrar.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$desde, $hasta] = $this->periodo($request);

        return response()->json([
            'reporte' => $this->reportes->notasCreditoVenta(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarNotasCreditoVenta(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('ventas.devoluciones.ver');
        $this->authorize('cuentas_por_cobrar.ver');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        [$desde, $hasta] = $this->periodo($request);
        $filas = $this->reportes->filasNotasCreditoVentaExportacion(
            $this->empresaDelContexto($request),
            $desde,
            $hasta,
        );
        $nombre = "notas-credito-venta_{$desde}_{$hasta}.csv";

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'fecha', 'numero', 'naturaleza', 'cliente', 'moneda', 'importe_total', 'estado', 'fecha_reversion',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $fila->fecha,
                    CsvSeguro::texto($fila->numero),
                    CsvSeguro::texto($fila->naturaleza),
                    CsvSeguro::texto($fila->cliente),
                    CsvSeguro::texto($fila->moneda),
                    (string) BigDecimal::of((string) $fila->importe_total)->toScale(2, RoundingMode::HalfUp),
                    CsvSeguro::texto($fila->estado),
                    $fila->fecha_reversion,
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function facturasProveedorConfirmadas(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('compras.facturas.ver');
        $this->authorize('cuentas_por_pagar.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$desde, $hasta] = $this->periodo($request);

        return response()->json([
            'reporte' => $this->reportes->facturasProveedorConfirmadas(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarFacturasProveedorConfirmadas(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('compras.facturas.ver');
        $this->authorize('cuentas_por_pagar.ver');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        [$desde, $hasta] = $this->periodo($request);
        $filas = $this->reportes->filasFacturasProveedorConfirmadasExportacion(
            $this->empresaDelContexto($request),
            $desde,
            $hasta,
        );
        $nombre = "facturas-proveedor-confirmadas_{$desde}_{$hasta}.csv";

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'fecha_reconocimiento', 'fecha_documento', 'documento_tipo', 'documento_serie',
                'documento_numero', 'proveedor', 'orden_compra', 'condicion_pago', 'moneda', 'tipo_cambio',
                'importe_total', 'importe_total_moneda_base',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $fila->fecha_reconocimiento,
                    $fila->fecha_documento,
                    CsvSeguro::texto($fila->documento_tipo),
                    CsvSeguro::texto($fila->documento_serie),
                    CsvSeguro::texto($fila->documento_numero),
                    CsvSeguro::texto($fila->proveedor),
                    CsvSeguro::texto($fila->orden_compra_numero),
                    CsvSeguro::texto($fila->condicion_pago),
                    CsvSeguro::texto($fila->moneda),
                    (string) BigDecimal::of((string) $fila->tipo_cambio)->toScale(8, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->total)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->total_moneda_base)->toScale(2, RoundingMode::HalfUp),
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function serviciosAtendidos(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('ventas.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$desde, $hasta] = $this->periodo($request);

        return response()->json([
            'reporte' => $this->reportes->serviciosAtendidos(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarServiciosAtendidos(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('ventas.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        [$desde, $hasta] = $this->periodo($request);
        $filas = $this->reportes->filasServiciosAtendidosExportacion($this->empresaDelContexto($request), $desde, $hasta);
        $nombre = "servicios-atendidos_{$desde}_{$hasta}.csv";

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['fecha', 'entrega_servicio', 'pedido', 'servicio_codigo', 'servicio', 'cantidad', 'unidad']);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $fila->fecha,
                    CsvSeguro::texto($fila->numero_entrega),
                    CsvSeguro::texto($fila->pedido_numero),
                    CsvSeguro::texto($fila->codigo_servicio),
                    CsvSeguro::texto($fila->servicio),
                    (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
                    CsvSeguro::texto($fila->simbolo_unidad ?? ''),
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function compras(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('compras.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$desde, $hasta] = $this->periodo($request);

        return response()->json([
            'reporte' => $this->reportes->compras(
                $this->empresaDelContexto($request),
                $desde,
                $hasta,
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarCompras(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('compras.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        [$desde, $hasta] = $this->periodo($request);
        $filas = $this->reportes->filasComprasExportacion($this->empresaDelContexto($request), $desde, $hasta);
        $nombre = "recepciones-compra_{$desde}_{$hasta}.csv";

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'recepcion', 'fecha', 'orden_compra', 'moneda', 'proveedor', 'tipo_documento_proveedor',
                'documento_proveedor', 'almacen', 'producto_codigo', 'producto', 'unidad', 'cantidad',
                'costo_unitario', 'costo_total',
            ]);

            foreach ($filas as $fila) {
                $campos = [
                    $fila->numero_recepcion,
                    $fila->fecha,
                    $fila->numero_orden,
                    $fila->moneda,
                    $fila->proveedor,
                    $fila->proveedor_tipo_documento,
                    $fila->proveedor_numero_documento,
                    $fila->almacen,
                    $fila->codigo_producto,
                    $fila->nombre_producto,
                    $fila->simbolo_unidad,
                    (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->costo_unitario)->toScale(10, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->costo_total)->toScale(10, RoundingMode::HalfUp),
                ];

                foreach ([0, 2, 4, 5, 6, 7, 8, 9, 10] as $indiceTexto) {
                    $campos[$indiceTexto] = CsvSeguro::texto($campos[$indiceTexto]);
                }

                fputcsv($salida, $campos);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function inventario(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('inventario.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'pagina_transito' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'reporte' => $this->reportes->inventario(
                $this->empresaDelContexto($request),
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
                $filtros['pagina_transito'] ?? 1,
            ),
        ]);
    }

    public function exportarInventario(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('inventario.ver');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);

        $filas = $this->reportes->filasInventarioExportacion($this->empresaDelContexto($request));

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['almacen', 'producto_codigo', 'producto', 'cantidad', 'costo_promedio', 'valoracion']);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto($fila->almacen),
                    CsvSeguro::texto($fila->codigo),
                    CsvSeguro::texto($fila->producto),
                    (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->costo_promedio)->toScale(10, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->cantidad)
                        ->multipliedBy((string) $fila->costo_promedio)
                        ->toScale(10, RoundingMode::HalfUp),
                ]);
            }

            fclose($salida);
        }, 'existencias-actuales.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function antiguedadSaldos(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'tipo' => ['required', 'in:cobrar,pagar'],
            'fecha_corte' => ['sometimes', 'date_format:Y-m-d'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $this->authorize($filtros['tipo'] === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'reporte' => $this->antiguedad->generar(
                $empresa,
                $filtros['tipo'],
                $filtros['fecha_corte'] ?? $this->fechaActualEmpresa($empresa),
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 50
            ),
        ]);
    }

    public function exportarAntiguedadSaldos(Request $request): StreamedResponse
    {
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'tipo' => ['required', 'in:cobrar,pagar'],
            'fecha_corte' => ['sometimes', 'date_format:Y-m-d'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        $this->authorize('reportes.exportar');
        $this->authorize($filtros['tipo'] === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver');

        $tipo = $filtros['tipo'];
        $empresa = $this->empresaDelContexto($request);
        $fechaCorte = $filtros['fecha_corte'] ?? $this->fechaActualEmpresa($empresa);
        $filas = $this->antiguedad->filasExportacion($empresa, $tipo, $fechaCorte);
        $nombre = "antiguedad-{$tipo}_{$fechaCorte}.csv";

        return response()->streamDownload(function () use ($filas, $tipo, $fechaCorte): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'tipo_cartera', 'fecha_corte', 'tercero', 'cuenta_id', 'cuota', 'fecha_emision',
                'fecha_vencimiento', 'moneda', 'importe', 'importe_aplicado', 'saldo_pendiente',
                'dias_vencidos', 'tramo_antiguedad',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $tipo,
                    $fechaCorte,
                    CsvSeguro::texto($fila->tercero),
                    $fila->cuenta_id,
                    $fila->numero_cuota,
                    $fila->fecha_emision,
                    $fila->fecha_vencimiento,
                    $fila->moneda,
                    (string) BigDecimal::of((string) $fila->importe)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->importe_aplicado)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->saldo_pendiente)->toScale(2, RoundingMode::HalfUp),
                    $fila->dias_vencidos,
                    $fila->tramo_antiguedad,
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function vencimientos(Request $request): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'tipo' => ['required', 'in:cobrar,pagar'],
            'fecha_corte' => ['sometimes', 'date_format:Y-m-d'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$desde, $hasta] = $this->periodo($request);
        $this->authorize($filtros['tipo'] === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'reporte' => $this->antiguedad->vencimientos(
                $empresa,
                $filtros['tipo'],
                $desde,
                $hasta,
                $filtros['fecha_corte'] ?? $this->fechaActualEmpresa($empresa),
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 50,
            ),
        ]);
    }

    public function exportarVencimientos(Request $request): StreamedResponse
    {
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'tipo' => ['required', 'in:cobrar,pagar'],
            'fecha_corte' => ['sometimes', 'date_format:Y-m-d'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        $this->authorize('reportes.exportar');
        $this->authorize($filtros['tipo'] === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver');
        [$desde, $hasta] = $this->periodo($request);
        $empresa = $this->empresaDelContexto($request);
        $fechaCorte = $filtros['fecha_corte'] ?? $this->fechaActualEmpresa($empresa);
        $tipo = $filtros['tipo'];
        $filas = $this->antiguedad->filasVencimientosExportacion(
            $empresa,
            $tipo,
            $desde,
            $hasta,
            $fechaCorte,
        );
        $nombre = "vencimientos-{$tipo}_{$desde}_{$hasta}_corte-{$fechaCorte}.csv";

        return response()->streamDownload(function () use ($filas, $tipo, $fechaCorte): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'tipo_cartera', 'fecha_corte', 'tercero', 'cuenta_id', 'numero_cuota',
                'fecha_emision', 'fecha_vencimiento', 'moneda', 'importe', 'importe_aplicado', 'saldo_pendiente',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $tipo,
                    $fechaCorte,
                    CsvSeguro::texto($fila->tercero),
                    $fila->cuenta_id,
                    $fila->numero_cuota,
                    $fila->fecha_emision,
                    $fila->fecha_vencimiento,
                    $fila->moneda,
                    (string) BigDecimal::of((string) $fila->importe)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->importe_aplicado)->toScale(2, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->saldo_pendiente)->toScale(2, RoundingMode::HalfUp),
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportarVentas(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('ventas.ver');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        [$desde, $hasta] = $this->periodo($request);
        $empresa = $this->empresaDelContexto($request);
        $incluirCostosInventario = $request->user()->can('inventario.ver');
        $filas = $this->reportes->filasVentasExportacion($empresa, $desde, $hasta, $incluirCostosInventario);
        $nombre = "ventas-despachadas_{$desde}_{$hasta}.csv";

        return response()->streamDownload(function () use ($filas, $incluirCostosInventario): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            $encabezados = [
                'fecha', 'despacho', 'pedido', 'moneda', 'producto_codigo', 'producto',
                'cantidad', 'precio_unitario', 'importe',
            ];
            if ($incluirCostosInventario) {
                array_push($encabezados, 'costo_unitario_base', 'costo_total_base', 'utilidad_estimada_base');
            }
            fputcsv($salida, $encabezados);

            foreach ($filas as $fila) {
                $importe = BigDecimal::of((string) $fila->cantidad)
                    ->multipliedBy((string) $fila->precio_unitario)
                    ->toScale(10, RoundingMode::HalfUp);
                $importeBase = $importe->multipliedBy($fila->tipo_cambio === null ? '1' : (string) $fila->tipo_cambio)
                    ->toScale(10, RoundingMode::HalfUp);
                $campos = [
                    $fila->fecha,
                    $fila->despacho_numero,
                    $fila->pedido_numero,
                    $fila->moneda,
                    $fila->codigo_producto,
                    $fila->nombre_producto,
                    (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::HalfUp),
                    (string) BigDecimal::of((string) $fila->precio_unitario)->toScale(10, RoundingMode::HalfUp),
                    (string) $importe,
                ];

                foreach ([1, 2, 4, 5] as $indiceTexto) {
                    $campos[$indiceTexto] = CsvSeguro::texto($campos[$indiceTexto]);
                }

                if ($incluirCostosInventario) {
                    $costo = BigDecimal::of((string) $fila->costo_total)->toScale(10, RoundingMode::HalfUp);
                    $campos[] = (string) BigDecimal::of((string) $fila->costo_unitario)->toScale(10, RoundingMode::HalfUp);
                    $campos[] = (string) $costo;
                    $campos[] = (string) $importeBase->minus($costo)->toScale(10, RoundingMode::HalfUp);
                }

                fputcsv($salida, $campos);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{string, string} */
    private function periodo(Request $request): array
    {
        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $desdeUtc = CarbonImmutable::createFromFormat('!Y-m-d', $datos['desde'], 'UTC');
        $hastaUtc = CarbonImmutable::createFromFormat('!Y-m-d', $datos['hasta'], 'UTC');
        $diasInclusivos = (int) $desdeUtc->diffInDays($hastaUtc) + 1;

        if ($diasInclusivos > 366) {
            throw ValidationException::withMessages(['hasta' => 'El periodo inclusivo del reporte no puede superar 366 días.']);
        }

        return [$datos['desde'], $datos['hasta']];
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function fechaActualEmpresa(Empresa $empresa): string
    {
        $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');

        return CarbonImmutable::now($zonaHoraria)->toDateString();
    }

    /** @return array{clientes: bool, proveedores: bool, notas_credito: bool} */
    private function visibilidadSaldosFavor(Request $request): array
    {
        $usuario = $request->user();
        $clientes = $usuario->can('cuentas_por_cobrar.ver');
        $proveedores = $usuario->can('cuentas_por_pagar.ver');
        abort_unless($clientes || $proveedores, 403);

        return [
            'clientes' => $clientes,
            'proveedores' => $proveedores,
            'notas_credito' => $clientes,
        ];
    }
}
