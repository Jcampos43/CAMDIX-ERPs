<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\ReporteDiferenciasCambioOperativoService;
use App\Support\CsvSeguro;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteDiferenciasCambioOperativoController extends Controller
{
    public function index(Request $request, ReporteDiferenciasCambioOperativoService $servicio): JsonResponse
    {
        $this->authorize('reportes.ver');
        $filtros = $this->validarFiltros($request, false);

        return response()->json([
            'reporte' => $servicio->pagina(
                $this->empresaActual($request),
                $filtros['desde'],
                $filtros['hasta'],
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
                $this->visibilidad($request),
            ),
        ]);
    }

    public function exportar(Request $request, ReporteDiferenciasCambioOperativoService $servicio): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $filtros = $this->validarFiltros($request, true);
        $filas = $servicio->filas(
            $this->empresaActual($request),
            $filtros['desde'],
            $filtros['hasta'],
            $this->visibilidad($request),
        );
        $nombre = 'diferencias-cambio-operativas-'.$filtros['desde'].'-'.$filtros['hasta'].'.csv';

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Fecha', 'Fuente', 'ID del evento', 'ID de origen', 'Moneda operativa', 'Diferencia registrada por operación'], ',', '"', '\\');

            foreach ($filas->cursor() as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto((string) $fila->fecha),
                    CsvSeguro::texto((string) $fila->fuente),
                    CsvSeguro::texto((string) $fila->id),
                    CsvSeguro::texto((string) $fila->origen_id),
                    CsvSeguro::texto((string) ($fila->moneda ?? '')),
                    (string) $fila->diferencia_cambio,
                ], ',', '"', '\\');
            }

            fclose($salida);
        }, $nombre, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Report-Classification' => 'operativa-no-contable',
        ]);
    }

    private function validarFiltros(Request $request, bool $exportacion): array
    {
        $validacion = [
            'empresa_id' => ['prohibited'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];

        if ($exportacion) {
            $validacion['pagina'] = ['prohibited'];
            $validacion['por_pagina'] = ['prohibited'];
        } else {
            $validacion['pagina'] = ['sometimes', 'integer', 'min:1'];
            $validacion['por_pagina'] = ['sometimes', 'integer', 'between:1,100'];
        }

        $filtros = $request->validate($validacion);
        $desde = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde']);
        $hasta = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta']);

        if ($desde->diffInDays($hasta) > 365) {
            abort(422, 'El período no puede superar 366 días inclusivos.');
        }

        return $filtros;
    }

    private function visibilidad(Request $request): array
    {
        $usuario = $request->user();
        $visibilidad = [
            'cuentas_por_cobrar' => $usuario->can('cuentas_por_cobrar.ver'),
            'cuentas_por_pagar' => $usuario->can('cuentas_por_pagar.ver'),
            'caja' => $usuario->can('caja.ver'),
            'bancos' => $usuario->can('bancos.ver'),
        ];

        abort_unless(in_array(true, $visibilidad, true), 403, 'No tienes lectura autorizada para las fuentes de este reporte.');

        return $visibilidad;
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
