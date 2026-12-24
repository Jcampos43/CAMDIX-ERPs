<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CierreInventario;
use App\Models\Empresa;
use App\Models\User;
use App\Services\CierreInventarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CierreInventarioController extends Controller
{
    public function __construct(private readonly CierreInventarioService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('inventario.cierres.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'periodo_desde' => ['sometimes', 'date_format:Y-m-d'],
            'periodo_hasta' => ['sometimes', 'date_format:Y-m-d'],
            'estado' => ['sometimes', Rule::in(['cerrado', 'reabierto'])],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = CierreInventario::query()
            ->where('empresa_id', $empresa->getKey())
            ->with('eventos')
            ->orderByDesc('periodo_fin')
            ->orderByDesc('id');
        if (isset($filtros['periodo_desde'])) {
            $consulta->whereDate('periodo_fin', '>=', $filtros['periodo_desde']);
        }
        if (isset($filtros['periodo_hasta'])) {
            $consulta->whereDate('periodo_fin', '<=', $filtros['periodo_hasta']);
        }
        if (isset($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        return response()->json(['cierres' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function show(Request $request, int $cierre): JsonResponse
    {
        $this->authorize('inventario.cierres.ver');
        $empresa = $this->empresaDelContexto($request);
        $registro = CierreInventario::query()
            ->where('empresa_id', $empresa->getKey())
            ->with('eventos')
            ->findOrFail($cierre);

        return response()->json(['cierre' => $registro]);
    }

    public function detalles(Request $request, int $cierre): JsonResponse
    {
        $this->authorize('inventario.cierres.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $registro = CierreInventario::query()
            ->where('empresa_id', $empresa->getKey())
            ->findOrFail($cierre);
        $version = $filtros['version'] ?? $registro->version;
        abort_if($version > $registro->version, 404, 'No se encontró la versión del cierre.');

        $detalles = $registro->detalles()
            ->where('version', $version)
            ->orderBy('almacen_id')
            ->orderBy('producto_id')
            ->paginate($filtros['por_pagina'] ?? 50);

        return response()->json(['cierre_id' => $registro->getKey(), 'version' => $version, 'detalles' => $detalles]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('inventario.cierres.cerrar');
        $empresa = $this->empresaDelContexto($request);
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'periodo_inicio' => ['required', 'date_format:Y-m-d'],
            'periodo_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:periodo_inicio'],
        ]);

        $resultado = $this->servicio->cerrar($empresa, $usuario, $datos['periodo_inicio'], $datos['periodo_fin']);

        return response()->json([
            'message' => $resultado['repetida'] ? 'El periodo ya estaba cerrado.' : 'Periodo de inventario cerrado.',
            'cierre' => $resultado['cierre'],
            'repetida' => $resultado['repetida'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function reabrir(Request $request, int $cierre): JsonResponse
    {
        $this->authorize('inventario.cierres.reabrir');
        $empresa = $this->empresaDelContexto($request);
        $usuario = $this->usuario($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $registro = $this->servicio->reabrir($empresa, $usuario, $cierre, $datos['motivo']);

        return response()->json(['message' => 'Periodo de inventario reabierto.', 'cierre' => $registro]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
