<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\ConciliacionBancariaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConciliacionBancariaController extends Controller
{
    public function __construct(private readonly ConciliacionBancariaService $conciliaciones) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('bancos.conciliar');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'extractos_bancarios' => $this->conciliaciones->listar($this->empresaDelContexto($request), (int) ($filtros['por_pagina'] ?? 20)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('bancos.conciliar');
        $extracto = $this->conciliaciones->importar($this->empresaDelContexto($request), $request->user(), $request->all());

        return response()->json(
            ['extracto_bancario' => $extracto],
            $extracto->wasRecentlyCreated ? 201 : 200
        );
    }

    public function show(Request $request, string $extracto): JsonResponse
    {
        $this->authorize('bancos.conciliar');

        return response()->json([
            'extracto_bancario' => $this->conciliaciones->obtener($this->empresaDelContexto($request), (int) $extracto),
        ]);
    }

    public function candidatos(Request $request, string $extracto, string $linea): JsonResponse
    {
        $this->authorize('bancos.conciliar');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'movimientos_tesoreria' => $this->conciliaciones->candidatos(
                $this->empresaDelContexto($request),
                (int) $extracto,
                (int) $linea,
                (int) ($filtros['por_pagina'] ?? 20)
            ),
        ]);
    }

    public function conciliar(Request $request, string $extracto, string $linea): JsonResponse
    {
        $this->authorize('bancos.conciliar');
        $conciliacion = $this->conciliaciones->conciliar(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $extracto,
            (int) $linea,
            $request->all()
        );

        return response()->json(
            ['conciliacion_bancaria' => $conciliacion],
            $conciliacion->wasRecentlyCreated ? 201 : 200
        );
    }

    public function desconciliar(Request $request, string $extracto, string $linea): JsonResponse
    {
        $this->authorize('bancos.conciliar');
        $this->conciliaciones->desconciliar(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $extracto,
            (int) $linea,
            $request->all()
        );

        return response()->json([], 204);
    }

    public function cerrar(Request $request, string $extracto): JsonResponse
    {
        $this->authorize('bancos.conciliar');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json([
            'extracto_bancario' => $this->conciliaciones->cerrar($this->empresaDelContexto($request), $request->user(), (int) $extracto),
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay un contexto empresarial válido.');

        return $empresa;
    }
}
