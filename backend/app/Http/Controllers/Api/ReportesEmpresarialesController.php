<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\ReportesEmpresarialesService;
use App\Support\CsvSeguro;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportesEmpresarialesController extends Controller
{
    public function ventasPorDimension(Request $request, ReportesEmpresarialesService $reportes): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $this->validarFiltros($request, ['dimension' => ['required', 'in:cliente,vendedor,producto,sucursal']]);
        $this->authorize('ventas.ver');
        if ($filtros['dimension'] !== 'sucursal') {
            $this->authorize('ventas.documentos_financieros.ver');
        }

        return response()->json(['reporte' => $reportes->ventasPorDimension(
            $this->empresaActual($request),
            $filtros['dimension'],
            $filtros['desde'],
            $filtros['hasta'],
            $filtros['moneda'] ?? null,
            $filtros['pagina'] ?? 1,
            $filtros['por_pagina'] ?? 20,
            $request->user()->can('cuentas_por_cobrar.ver'),
        )]);
    }

    public function exportarVentasPorDimension(Request $request, ReportesEmpresarialesService $reportes): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $filtros = $this->validarFiltros($request, ['dimension' => ['required', 'in:cliente,vendedor,producto,sucursal']]);
        $this->authorize('ventas.ver');
        if ($filtros['dimension'] !== 'sucursal') {
            $this->authorize('ventas.documentos_financieros.ver');
        }

        $empresa = $this->empresaActual($request);
        $dimension = $filtros['dimension'];
        $desde = $filtros['desde'];
        $hasta = $filtros['hasta'];
        $moneda = $filtros['moneda'] ?? null;
        $incluirAjustesCxc = $request->user()->can('cuentas_por_cobrar.ver');

        return $this->descargaCsv('ventas_'.$dimension, function ($salida) use ($reportes, $empresa, $dimension, $desde, $hasta, $moneda, $incluirAjustesCxc): void {
            fputcsv($salida, [
                'tipo_registro', 'dimension_id', 'dimension', 'moneda', 'cantidad_documentos', 'subtotal', 'descuento',
                'base_imponible', 'impuesto_registrado', 'importe_total_confirmado', 'notas_credito', 'notas_debito',
                'venta_neta_operativa', 'cantidad_despachada', 'cantidad_cobrable', 'cantidad_bonificada',
                'importe_referencial_sin_impuestos', 'detalle',
            ]);

            for ($pagina = 1; ; $pagina++) {
                $reporte = $reportes->ventasPorDimension($empresa, $dimension, $desde, $hasta, $moneda, $pagina, 100, $incluirAjustesCxc);
                foreach ($reporte['datos'] as $fila) {
                    if ($dimension === 'sucursal') {
                        $valores = [
                            'despacho_sucursal', $fila['sucursal_id'] ?? '', CsvSeguro::texto($fila['sucursal']), CsvSeguro::texto($fila['moneda']),
                            $fila['cantidad_despachos'], '', '', '', '', '', '', '', '', $fila['cantidad_despachada'],
                            $fila['cantidad_cobrable'], $fila['cantidad_bonificada'], $fila['importe_referencial_sin_impuestos'],
                            'Referencia operativa sin descuentos globales ni impuestos; no es venta neta.',
                        ];
                    } else {
                        $valores = [
                            $dimension, $fila['dimension_id'], CsvSeguro::texto($fila['dimension']), CsvSeguro::texto($fila['moneda']),
                            $fila['cantidad_documentos'], $fila['subtotal'], $fila['descuento'], $fila['base_imponible'],
                            $fila['impuesto_registrado'], $fila['importe_total_confirmado'], $fila['importe_notas_credito_no_revertidas'] ?? '',
                            $fila['importe_notas_debito_no_revertidas'] ?? '', $fila['venta_neta_operativa'] ?? '', '', '', '', '',
                            $dimension === 'producto' ? 'Nota de debito sin desglose por producto: no prorrateada.' : '',
                        ];
                    }
                    fputcsv($salida, $valores);
                }

                if ($pagina === 1) {
                    foreach ($reporte['servicios_sin_sucursal'] ?? [] as $fila) {
                        fputcsv($salida, [
                            'servicio_sin_sucursal', '', CsvSeguro::texto('Sin sucursal'), CsvSeguro::texto($fila['moneda']),
                            $fila['entregas_servicio'], '', '', '', '', '', '', '', '', '', '', $fila['cantidad_atendida'], '',
                            'Atencion de servicio; no corresponde a despacho fisico.',
                        ]);
                    }
                    foreach ($reporte['notas_debito_sin_desglose_por_moneda'] ?? [] as $fila) {
                        fputcsv($salida, [
                            'nota_debito_sin_desglose', '', '', CsvSeguro::texto($fila['moneda']), '', '', '', '', '', '', '',
                            $fila['importe_debito_no_asignado'], '', '', '', '', '', 'No asignada ni prorrateada por producto o sucursal.',
                        ]);
                    }
                }

                $total = (int) ($reporte['paginacion']['total'] ?? 0);
                if ($pagina >= max(1, (int) ceil($total / 100))) {
                    break;
                }
            }
        });
    }

    public function pendientesOperativos(Request $request, ReportesEmpresarialesService $reportes): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $this->validarFiltros($request);
        $ventas = $request->user()->can('ventas.ver');
        $compras = $request->user()->can('compras.ver');
        abort_unless($ventas || $compras, 403, 'No tienes lectura de ventas ni compras para consultar pendientes.');

        return response()->json(['reporte' => $reportes->pendientesOperativos(
            $this->empresaActual($request),
            $filtros['desde'],
            $filtros['hasta'],
            $filtros['moneda'] ?? null,
            $filtros['pagina'] ?? 1,
            $filtros['por_pagina'] ?? 20,
            $ventas,
            $compras,
        )]);
    }

    public function exportarPendientesOperativos(Request $request, ReportesEmpresarialesService $reportes): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $filtros = $this->validarFiltros($request);
        $ventas = $request->user()->can('ventas.ver');
        $compras = $request->user()->can('compras.ver');
        abort_unless($ventas || $compras, 403, 'No tienes lectura de ventas ni compras para exportar pendientes.');
        $empresa = $this->empresaActual($request);

        return $this->descargaCsv('pendientes_operativos', function ($salida) use ($reportes, $empresa, $filtros, $ventas, $compras): void {
            fputcsv($salida, [
                'tipo_registro', 'documento', 'fecha_orden', 'estado', 'tercero', 'moneda', 'codigo', 'descripcion',
                'unidad', 'cantidad_ordenada', 'cantidad_cumplida', 'cantidad_pendiente',
            ]);

            for ($pagina = 1; ; $pagina++) {
                $reporte = $reportes->pendientesOperativos(
                    $empresa,
                    $filtros['desde'],
                    $filtros['hasta'],
                    $filtros['moneda'] ?? null,
                    $pagina,
                    100,
                    $ventas,
                    $compras,
                );
                $total = 0;
                foreach ([
                    'despachos_pendientes' => ['pedido', 'cliente', 'despacho'],
                    'servicios_pendientes' => ['pedido', 'cliente', 'servicio'],
                    'recepciones_pendientes' => ['orden_compra', 'proveedor', 'recepcion'],
                ] as $clave => [$campoDocumento, $campoTercero, $tipo]) {
                    if (! isset($reporte[$clave])) {
                        continue;
                    }
                    $seccion = $reporte[$clave];
                    $total = max($total, (int) ($seccion['paginacion']['total'] ?? 0));
                    foreach ($seccion['datos'] as $fila) {
                        $cumplida = $tipo === 'recepcion' ? $fila['cantidad_recibida'] : ($tipo === 'servicio' ? $fila['cantidad_atendida'] : $fila['cantidad_despachada']);
                        fputcsv($salida, [
                            $tipo,
                            CsvSeguro::texto((string) ($fila[$campoDocumento] ?? '')),
                            CsvSeguro::texto((string) ($fila['fecha'] ?? '')),
                            CsvSeguro::texto((string) ($fila['estado'] ?? '')),
                            CsvSeguro::texto((string) ($fila[$campoTercero] ?? '')),
                            CsvSeguro::texto((string) ($fila['moneda'] ?? '')),
                            CsvSeguro::texto((string) ($fila['codigo_producto'] ?? '')),
                            CsvSeguro::texto((string) ($fila['nombre_producto'] ?? '')),
                            CsvSeguro::texto((string) ($fila['simbolo_unidad'] ?? '')),
                            (string) ($fila['cantidad'] ?? ''),
                            (string) ($cumplida ?? ''),
                            (string) ($fila['cantidad_pendiente'] ?? ''),
                        ]);
                    }
                }
                if ($pagina >= max(1, (int) ceil($total / 100))) {
                    break;
                }
            }
        });
    }

    public function flujoTesoreria(Request $request, ReportesEmpresarialesService $reportes): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $this->validarFiltros($request);
        $visibilidad = [
            'caja' => $request->user()->can('caja.ver'),
            'bancos' => $request->user()->can('bancos.ver'),
        ];
        abort_unless($visibilidad['caja'] || $visibilidad['bancos'], 403, 'No tienes lectura de caja ni bancos para consultar el flujo.');

        return response()->json(['reporte' => $reportes->flujoTesoreria(
            $this->empresaActual($request),
            $filtros['desde'],
            $filtros['hasta'],
            $filtros['moneda'] ?? null,
            $visibilidad,
        )]);
    }

    public function exportarFlujoTesoreria(Request $request, ReportesEmpresarialesService $reportes): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $filtros = $this->validarFiltros($request);
        $visibilidad = [
            'caja' => $request->user()->can('caja.ver'),
            'bancos' => $request->user()->can('bancos.ver'),
        ];
        abort_unless($visibilidad['caja'] || $visibilidad['bancos'], 403, 'No tienes lectura de caja ni bancos para exportar el flujo.');
        $reporte = $reportes->flujoTesoreria(
            $this->empresaActual($request),
            $filtros['desde'],
            $filtros['hasta'],
            $filtros['moneda'] ?? null,
            $visibilidad,
        );

        return $this->descargaCsv('flujo_tesoreria_operativo', function ($salida) use ($reporte): void {
            fputcsv($salida, ['tipo_registro', 'moneda', 'tipo', 'sentido', 'cantidad_movimientos', 'entradas', 'salidas', 'neto', 'importe', 'importe_moneda_base']);
            foreach ($reporte['por_moneda'] as $fila) {
                fputcsv($salida, [
                    'resumen_moneda', CsvSeguro::texto($fila['moneda']), '', '', '', $fila['entradas'], $fila['salidas'],
                    $fila['movimiento_neto_registrado'], '', '',
                ]);
            }
            foreach ($reporte['por_tipo_y_sentido'] as $fila) {
                fputcsv($salida, [
                    'movimiento_operativo', CsvSeguro::texto($fila['moneda']), CsvSeguro::texto($fila['tipo']),
                    CsvSeguro::texto($fila['sentido']), $fila['cantidad_movimientos'], '', '', '', $fila['importe'], $fila['importe_moneda_base'],
                ]);
            }
        });
    }

    public function comprasPorDimension(Request $request, ReportesEmpresarialesService $reportes): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $this->validarFiltros($request, ['dimension' => ['required', 'in:proveedor,producto']]);
        $this->authorize('compras.ver');

        return response()->json(['reporte' => $reportes->comprasPorDimension(
            $this->empresaActual($request),
            $filtros['dimension'],
            $filtros['desde'],
            $filtros['hasta'],
            $filtros['moneda'] ?? null,
            $filtros['pagina'] ?? 1,
            $filtros['por_pagina'] ?? 20,
        )]);
    }

    public function exportarComprasPorDimension(Request $request, ReportesEmpresarialesService $reportes): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $filtros = $this->validarFiltros($request, ['dimension' => ['required', 'in:proveedor,producto']]);
        $this->authorize('compras.ver');
        $empresa = $this->empresaActual($request);

        return $this->descargaCsv('compras_'.$filtros['dimension'], function ($salida) use ($reportes, $empresa, $filtros): void {
            fputcsv($salida, ['dimension', 'dimension_id', 'dimension_nombre', 'codigo_producto', 'unidad', 'moneda', 'cantidad_recepciones', 'cantidad_lineas', 'cantidad_recibida', 'importe_recibido_operativo']);
            for ($pagina = 1; ; $pagina++) {
                $reporte = $reportes->comprasPorDimension(
                    $empresa, $filtros['dimension'], $filtros['desde'], $filtros['hasta'], $filtros['moneda'] ?? null, $pagina, 100,
                );
                foreach ($reporte['datos'] as $fila) {
                    fputcsv($salida, [
                        $filtros['dimension'], $fila['dimension_id'], CsvSeguro::texto($fila['dimension']),
                        isset($fila['codigo_producto']) ? CsvSeguro::texto($fila['codigo_producto']) : '',
                        isset($fila['unidad']) ? CsvSeguro::texto($fila['unidad']) : '', CsvSeguro::texto($fila['moneda']),
                        $fila['cantidad_recepciones'], $fila['cantidad_lineas'], $fila['cantidad_recibida'] ?? '', $fila['importe_recibido_operativo'],
                    ]);
                }
                if ($pagina >= max(1, (int) ceil(($reporte['paginacion']['total'] ?? 0) / 100))) {
                    break;
                }
            }
        });
    }

    public function rotacionYReposicion(Request $request, ReportesEmpresarialesService $reportes): JsonResponse
    {
        $this->authorize('reportes.ver');
        $this->authorize('inventario.ver');
        $filtros = $this->validarFiltros($request, [
            'fecha_corte' => ['sometimes', 'date_format:Y-m-d'],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $empresa = $this->empresaActual($request);
        $fechaCorte = $filtros['fecha_corte'] ?? now($empresa->zona_horaria ?: 'UTC')->toDateString();
        $this->validarCorteReposicionActual($empresa, $fechaCorte);

        return response()->json(['reporte' => $reportes->rotacionYReposicion(
            $empresa,
            $filtros['desde'],
            $filtros['hasta'],
            $fechaCorte,
            array_intersect_key($filtros, array_flip(['almacen_id', 'producto_id'])),
            $filtros['pagina'] ?? 1,
            $filtros['por_pagina'] ?? 20,
        )]);
    }

    public function exportarRotacionYReposicion(Request $request, ReportesEmpresarialesService $reportes): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('inventario.ver');
        $filtros = $this->validarFiltros($request, [
            'fecha_corte' => ['sometimes', 'date_format:Y-m-d'],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $empresa = $this->empresaActual($request);
        $fechaCorte = $filtros['fecha_corte'] ?? now($empresa->zona_horaria ?: 'UTC')->toDateString();
        $this->validarCorteReposicionActual($empresa, $fechaCorte);
        $filtrosInventario = array_intersect_key($filtros, array_flip(['almacen_id', 'producto_id']));

        return $this->descargaCsv('rotacion_reposicion', function ($salida) use ($reportes, $empresa, $filtros, $fechaCorte, $filtrosInventario): void {
            fputcsv($salida, ['almacen_id', 'almacen_codigo', 'almacen', 'producto_id', 'producto_codigo', 'producto', 'fecha_corte_reposicion', 'salidas_rotacion_operativa', 'cantidad_inicial_periodo', 'cantidad_final_periodo', 'cantidad_promedio_periodo', 'rotacion_operativa_por_cantidad', 'cantidad_minima', 'cantidad_maxima', 'cantidad_fisica_corte', 'cantidad_reservada_corte', 'cantidad_disponible_corte', 'estado_reposicion', 'cantidad_reposicion_sugerida']);
            for ($pagina = 1; ; $pagina++) {
                $reporte = $reportes->rotacionYReposicion(
                    $empresa, $filtros['desde'], $filtros['hasta'], $fechaCorte, $filtrosInventario, $pagina, 100,
                );
                foreach ($reporte['datos'] as $fila) {
                    fputcsv($salida, [
                        $fila['almacen_id'], CsvSeguro::texto($fila['almacen_codigo']), CsvSeguro::texto($fila['almacen']),
                        $fila['producto_id'], CsvSeguro::texto($fila['producto_codigo']), CsvSeguro::texto($fila['producto']),
                        $reporte['fecha_corte_reposicion'], $fila['salidas_rotacion_operativa'], $fila['cantidad_inicial_periodo'],
                        $fila['cantidad_final_periodo'], $fila['cantidad_promedio_periodo'], $fila['rotacion_operativa_por_cantidad'] ?? '',
                        $fila['cantidad_minima'] ?? '', $fila['cantidad_maxima'] ?? '', $fila['cantidad_fisica_corte'] ?? '',
                        $fila['cantidad_reservada_corte'] ?? '', $fila['cantidad_disponible_corte'] ?? '',
                        CsvSeguro::texto($fila['estado_reposicion']), $fila['cantidad_reposicion_sugerida'],
                    ]);
                }
                if ($pagina >= max(1, (int) ceil(($reporte['paginacion']['total'] ?? 0) / 100))) {
                    break;
                }
            }
        });
    }

    /** @param array<string, array<int, mixed>> $extra @return array<string, mixed> */
    private function validarFiltros(Request $request, array $extra = []): array
    {
        $filtros = $request->validate(array_merge([
            'empresa_id' => ['prohibited'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'moneda' => ['sometimes', 'nullable', 'in:PEN,USD'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ], $extra));
        $dias = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde'])
            ->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'])) + 1;

        if ($dias > 366) {
            throw ValidationException::withMessages(['hasta' => 'El periodo inclusivo no puede superar 366 días.']);
        }

        return $filtros;
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }

    private function validarCorteReposicionActual(Empresa $empresa, string $fechaCorte): void
    {
        $hoy = now($empresa->zona_horaria ?: 'UTC')->toDateString();
        if ($fechaCorte !== $hoy) {
            throw ValidationException::withMessages([
                'fecha_corte' => 'La reposición usa reservas activas actuales, que no tienen historial temporal. Consulta únicamente con el corte local de hoy.',
            ]);
        }
    }

    private function descargaCsv(string $nombre, Closure $escribir): StreamedResponse
    {
        return response()->streamDownload(function () use ($escribir): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }
            fwrite($salida, "\xEF\xBB\xBF");
            $escribir($salida);
            fclose($salida);
        }, $nombre.'_'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
