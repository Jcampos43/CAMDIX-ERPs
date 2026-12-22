<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\ResultadoPreliminarProduccion;
use App\Models\ReversionResultadoPreliminarProduccion;
use App\Models\User;
use App\Services\ResultadoPreliminarProduccionService;
use App\Support\CsvSeguro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultadoPreliminarProduccionController extends Controller
{
    public function index(Request $request, string $orden, ResultadoPreliminarProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaDelContexto($request);
        $listado = $servicio->listar($empresa, (int) $orden);

        return response()->json([
            'resultados' => array_map(fn (ResultadoPreliminarProduccion $resultado): array => $this->representar($resultado), $listado['resultados']),
            'resumen' => $listado['resumen'],
            'alcance' => 'Avance preliminar operativo. No registra existencias, kardex, costo de producto terminado, WIP ni asientos; tampoco cierra la orden.',
        ]);
    }

    public function exportar(Request $request, string $orden, ResultadoPreliminarProduccionService $servicio): StreamedResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $this->authorize('reportes.exportar');
        $request->headers->set('Accept', 'application/json');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaDelContexto($request);
        $filas = $servicio->exportar($empresa, (int) $orden);

        return response()->streamDownload(static function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'orden', 'fecha_produccion', 'cantidad', 'estado', 'observacion', 'registrado_por',
                'registrado_at', 'motivo_reversion', 'revertido_por', 'revertido_at',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto($fila['orden_codigo']),
                    $fila['fecha_produccion'],
                    $fila['cantidad'],
                    CsvSeguro::texto($fila['estado']),
                    CsvSeguro::texto($fila['observacion'] ?? ''),
                    CsvSeguro::texto($fila['registrado_por']),
                    CsvSeguro::texto($fila['registrado_at']),
                    CsvSeguro::texto($fila['motivo_reversion'] ?? ''),
                    CsvSeguro::texto($fila['revertido_por'] ?? ''),
                    CsvSeguro::texto($fila['revertido_at'] ?? ''),
                ]);
            }

            fclose($salida);
        }, 'resultados_preliminares_orden_'.$orden.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, string $orden, ResultadoPreliminarProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.registrar_resultados');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'fecha_produccion' => ['required', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'clave_idempotencia' => ['required', 'string', 'min:1', 'max:90'],
        ]);

        $resultado = $servicio->registrar($empresa, $actor, (int) $orden, $datos);

        return response()->json([
            'message' => $resultado['repetida'] ? 'El resultado preliminar ya habia sido registrado.' : 'Resultado preliminar de produccion registrado sin efecto en existencias ni costos.',
            'repetida' => $resultado['repetida'],
            'resultado' => $this->representar($resultado['resultado']),
            'resumen' => $resultado['resumen'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function revertir(Request $request, string $orden, string $resultado, ResultadoPreliminarProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.revertir_resultados');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'min:1', 'max:90'],
        ]);
        $datos['motivo'] = trim($datos['motivo']);

        $reversion = $servicio->revertir($empresa, $actor, (int) $orden, (int) $resultado, $datos['motivo'], $datos['clave_idempotencia']);

        return response()->json([
            'message' => $reversion['repetida'] ? 'La reversion ya habia sido registrada.' : 'Resultado preliminar revertido; el historial se conserva.',
            'repetida' => $reversion['repetida'],
            'resultado' => $this->representar($reversion['resultado']),
            'reversion' => $this->representarReversion($reversion['reversion']),
            'resumen' => $reversion['resumen'],
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function representar(ResultadoPreliminarProduccion $resultado): array
    {
        return [
            'id' => (int) $resultado->getKey(),
            'orden_produccion_id' => (int) $resultado->orden_produccion_id,
            'cantidad' => (string) $resultado->cantidad,
            'fecha_produccion' => $resultado->fecha_produccion?->format('Y-m-d'),
            'observacion' => $resultado->observacion,
            'estado' => $resultado->reversion === null ? 'vigente' : 'revertido',
            'registrado_at' => $resultado->created_at?->toISOString(),
            'reversion' => $resultado->reversion === null ? null : $this->representarReversion($resultado->reversion),
        ];
    }

    /** @return array<string, mixed> */
    private function representarReversion(ReversionResultadoPreliminarProduccion $reversion): array
    {
        return [
            'id' => (int) $reversion->getKey(),
            'motivo' => $reversion->motivo,
            'revertido_at' => $reversion->created_at?->toISOString(),
        ];
    }
}
