<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\OrdenProduccion;
use App\Services\ReporteFabricacionOperativaService;
use App\Support\CsvSeguro;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteFabricacionController extends Controller
{
    public function __construct(private readonly ReporteFabricacionOperativaService $reporte) {}

    public function ordenes(Request $request): JsonResponse
    {
        $this->autorizarConsulta($request, false);
        $filtros = $this->validarFiltros($request, true);

        return response()->json([
            'reporte' => $this->reporte->consultar($this->empresaDelContexto($request), $filtros),
        ]);
    }

    public function exportarOrdenes(Request $request): StreamedResponse
    {
        $this->autorizarConsulta($request, true);
        $filtros = $this->validarFiltros($request, false);
        $filas = $this->reporte->exportar($this->empresaDelContexto($request), $filtros);
        $nombre = 'reporte_fabricacion_operativa_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(static function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'orden', 'estado', 'fecha_programada', 'codigo_producto', 'producto', 'unidad',
                'cantidad_objetivo', 'avance_preliminar_vigente', 'pendiente_preliminar',
                'reserva_material_pendiente', 'material_consumido', 'merma_material',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto($fila['codigo']),
                    CsvSeguro::texto($fila['estado']),
                    CsvSeguro::texto($fila['fecha_programada'] ?? ''),
                    CsvSeguro::texto($fila['producto_codigo']),
                    CsvSeguro::texto($fila['producto_nombre']),
                    CsvSeguro::texto($fila['unidad']),
                    $fila['cantidad_objetivo'],
                    $fila['cantidad_reportada_preliminar'],
                    $fila['cantidad_pendiente_preliminar'],
                    $fila['cantidad_reserva_pendiente'],
                    $fila['cantidad_consumida_material'],
                    $fila['cantidad_mermada_material'],
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function autorizarConsulta(Request $request, bool $exportar): void
    {
        $this->authorize('reportes.ver');
        $this->authorize('fabricacion.ordenes.ver');
        if ($exportar) {
            $this->authorize('reportes.exportar');
        }
    }

    /** @return array{desde:string,hasta:string,estado?:string,pagina?:int,por_pagina?:int} */
    private function validarFiltros(Request $request, bool $paginado): array
    {
        $reglas = [
            'empresa_id' => ['prohibited'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'estado' => ['sometimes', 'nullable', Rule::in([
                OrdenProduccion::ESTADO_PLANIFICADA,
                OrdenProduccion::ESTADO_EN_PROCESO,
                OrdenProduccion::ESTADO_CANCELADA,
            ])],
        ];
        if ($paginado) {
            $reglas['pagina'] = ['sometimes', 'integer', 'min:1'];
            $reglas['por_pagina'] = ['sometimes', 'integer', 'between:1,100'];
        }

        $datos = $request->validate($reglas);
        $desde = CarbonImmutable::createFromFormat('!Y-m-d', $datos['desde'], 'UTC');
        $hasta = CarbonImmutable::createFromFormat('!Y-m-d', $datos['hasta'], 'UTC');
        if ((int) $desde->diffInDays($hasta) + 1 > 366) {
            throw ValidationException::withMessages(['hasta' => 'El periodo inclusivo del reporte no puede superar 366 dias.']);
        }

        return $datos;
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial valido.');

        return $empresa;
    }
}
