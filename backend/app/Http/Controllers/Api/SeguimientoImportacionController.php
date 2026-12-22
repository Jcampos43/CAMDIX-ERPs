<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\SeguimientoImportacion;
use App\Services\SeguimientoImportacionService;
use App\Support\CsvSeguro;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SeguimientoImportacionController extends Controller
{
    public function __construct(private readonly SeguimientoImportacionService $seguimientos) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', Rule::in(SeguimientoImportacion::estados())],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'seguimientos_importacion' => $this->seguimientos->listar($this->empresaDelContexto($request), $filtros),
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('compras.importaciones.ver');
        $request->headers->set('Accept', 'application/json');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', Rule::in(SeguimientoImportacion::estados())],
        ]);
        $filas = $this->seguimientos->exportar($this->empresaDelContexto($request), $filtros);
        $nombre = 'seguimientos_importacion_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(static function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'referencia_transporte', 'proveedor', 'ordenes_compra', 'transportista',
                'fecha_estimada_arribo', 'estado', 'cantidad_recepciones', 'cantidad_eventos',
            ]);

            foreach ($filas as $fila) {
                $ordenes = implode(', ', array_column($fila['ordenes'], 'numero'));
                fputcsv($salida, [
                    CsvSeguro::texto($fila['referencia_transporte']),
                    CsvSeguro::texto($fila['proveedor']['razon_social']),
                    CsvSeguro::texto($ordenes),
                    CsvSeguro::texto($fila['transportista'] ?? ''),
                    CsvSeguro::texto($fila['fecha_estimada_arribo'] ?? ''),
                    CsvSeguro::texto($fila['estado_actual']),
                    $fila['cantidad_recepciones'],
                    $fila['cantidad_eventos'],
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'proveedor_id' => ['prohibited'],
            'usuario_crea_id' => ['prohibited'],
            'estado_actual' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid'],
            'referencia_transporte' => ['required', 'string', 'max:100'],
            'transportista' => ['sometimes', 'nullable', 'string', 'max:150'],
            'fecha_estimada_arribo' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'ordenes_compra_ids' => ['required', 'array', 'min:1', 'max:50'],
            'ordenes_compra_ids.*' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('ordenes_compra', 'id')->where(fn (Builder $query): Builder => $query
                    ->where('empresa_id', $empresa->getKey())),
            ],
        ]);

        $resultado = $this->seguimientos->crear($empresa, $request->user(), $datos);

        return response()->json([
            'message' => $resultado['creado'] ? 'Seguimiento de importación creado.' : 'La solicitud ya había sido procesada.',
            'seguimiento_importacion' => $this->seguimientos->representar($resultado['seguimiento']),
        ], $resultado['creado'] ? 201 : 200);
    }

    public function show(Request $request, string $embarque): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $seguimiento = $this->seguimientos->buscar($this->empresaDelContexto($request), (int) $embarque);

        return response()->json([
            'seguimiento_importacion' => $this->seguimientos->representar($seguimiento),
        ]);
    }

    public function registrarEvento(Request $request, string $embarque): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'usuario_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid'],
            'estado' => ['sometimes', 'nullable', Rule::in(SeguimientoImportacion::estados())],
            'nota' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $resultado = $this->seguimientos->registrarEvento(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $embarque,
            $datos,
        );

        return response()->json([
            'message' => $resultado['creado'] ? 'Evento operativo registrado.' : 'La solicitud ya había sido procesada.',
            'seguimiento_importacion' => $this->seguimientos->representar($resultado['seguimiento']),
        ], $resultado['creado'] ? 201 : 200);
    }

    public function asociarRecepciones(Request $request, string $embarque): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid'],
            'recepcion_compra_ids' => ['required', 'array', 'min:1', 'max:100'],
            'recepcion_compra_ids.*' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('recepciones_compra', 'id')->where(fn (Builder $query): Builder => $query
                    ->where('empresa_id', $empresa->getKey())),
            ],
        ]);
        $resultado = $this->seguimientos->asociarRecepciones(
            $empresa,
            $request->user(),
            (int) $embarque,
            $datos,
        );

        return response()->json([
            'message' => $resultado['creado'] ? 'Recepciones asociadas al seguimiento.' : 'La solicitud ya había sido procesada.',
            'seguimiento_importacion' => $this->seguimientos->representar($resultado['seguimiento']),
        ], $resultado['creado'] ? 201 : 200);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
