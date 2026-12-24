<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\LetraFinanciera;
use App\Models\LetraPorCobrar;
use App\Models\LetraPorPagar;
use App\Services\LetrasCambioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LetraCambioController extends Controller
{
    public function __construct(private readonly LetrasCambioService $letras) {}

    public function indexPorCobrar(Request $request): JsonResponse
    {
        return $this->index($request, 'cobrar');
    }

    public function crearPorCobrar(Request $request): JsonResponse
    {
        return $this->crear($request, 'cobrar');
    }

    public function mostrarPorCobrar(Request $request, string $letra): JsonResponse
    {
        return $this->mostrar($request, 'cobrar', $letra);
    }

    public function aceptarPorCobrar(Request $request, string $letra): JsonResponse
    {
        return $this->transicionar($request, 'cobrar', $letra, 'aceptada');
    }

    public function protestarPorCobrar(Request $request, string $letra): JsonResponse
    {
        return $this->transicionar($request, 'cobrar', $letra, 'protestada');
    }

    public function anularPorCobrar(Request $request, string $letra): JsonResponse
    {
        return $this->transicionar($request, 'cobrar', $letra, 'anulada');
    }

    public function indexPorPagar(Request $request): JsonResponse
    {
        return $this->index($request, 'pagar');
    }

    public function crearPorPagar(Request $request): JsonResponse
    {
        return $this->crear($request, 'pagar');
    }

    public function mostrarPorPagar(Request $request, string $letra): JsonResponse
    {
        return $this->mostrar($request, 'pagar', $letra);
    }

    public function aceptarPorPagar(Request $request, string $letra): JsonResponse
    {
        return $this->transicionar($request, 'pagar', $letra, 'aceptada');
    }

    public function protestarPorPagar(Request $request, string $letra): JsonResponse
    {
        return $this->transicionar($request, 'pagar', $letra, 'protestada');
    }

    public function anularPorPagar(Request $request, string $letra): JsonResponse
    {
        return $this->transicionar($request, 'pagar', $letra, 'anulada');
    }

    private function index(Request $request, string $tipo): JsonResponse
    {
        $config = $this->configuracion($tipo);
        $request->user()->can($config['permiso_ver']) || abort(403);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'numero' => ['sometimes', 'string', 'max:50'],
            'estado' => ['sometimes', Rule::in(['registrada', 'aceptada', 'protestada', 'anulada'])],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $empresa = $this->empresaDelContexto($request);
        $consulta = $config['modelo']::query()
            ->where('empresa_id', $empresa->getKey())
            ->with(['cuenta', 'cuota'])
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id');
        foreach (['numero', 'estado'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $campo === 'numero' ? 'like' : '=', $campo === 'numero' ? '%'.$filtros[$campo].'%' : $filtros[$campo]);
            }
        }
        if (isset($filtros['desde'])) {
            $consulta->whereDate('fecha_emision', '>=', $filtros['desde']);
        }
        if (isset($filtros['hasta'])) {
            $consulta->whereDate('fecha_emision', '<=', $filtros['hasta']);
        }

        $paginado = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $paginado->getCollection()->transform(fn (LetraFinanciera $letra): LetraFinanciera => $this->letras->anexarEstado($letra));

        return response()->json([$config['coleccion'] => $paginado]);
    }

    private function crear(Request $request, string $tipo): JsonResponse
    {
        $config = $this->configuracion($tipo);
        $request->user()->can($config['permiso_registrar']) || abort(403);
        $letra = $this->letras->registrar($this->empresaDelContexto($request), $request->user(), $tipo, $request->all());

        return response()->json([$config['recurso'] => $this->letras->anexarEstado($letra)], 201);
    }

    private function mostrar(Request $request, string $tipo, string $id): JsonResponse
    {
        $config = $this->configuracion($tipo);
        $request->user()->can($config['permiso_ver']) || abort(403);
        $letra = $config['modelo']::query()
            ->where('empresa_id', $this->empresaDelContexto($request)->getKey())
            ->with(['cuenta', 'cuota'])
            ->whereKey($id)
            ->firstOrFail();

        return response()->json([$config['recurso'] => $this->letras->anexarEstado($letra)]);
    }

    private function transicionar(Request $request, string $tipo, string $id, string $evento): JsonResponse
    {
        $config = $this->configuracion($tipo);
        $permiso = $evento === 'anulada' ? $config['permiso_anular'] : $config['permiso_registrar'];
        $request->user()->can($permiso) || abort(403);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo' => [$evento === 'anulada' ? 'required' : 'sometimes', 'string', 'min:'.($evento === 'anulada' ? 10 : 1), 'max:500'],
        ]);
        $letra = $this->letras->transicionar(
            $this->empresaDelContexto($request),
            $request->user(),
            $tipo,
            (int) $id,
            $evento,
            isset($datos['motivo']) ? trim($datos['motivo']) : null,
        );

        return response()->json([$config['recurso'] => $this->letras->anexarEstado($letra)]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array{modelo: class-string<LetraFinanciera>, permiso_ver: string, permiso_registrar: string, permiso_anular: string, coleccion: string, recurso: string} */
    private function configuracion(string $tipo): array
    {
        return match ($tipo) {
            'cobrar' => [
                'modelo' => LetraPorCobrar::class,
                'permiso_ver' => 'cuentas_por_cobrar.ver',
                'permiso_registrar' => 'cuentas_por_cobrar.registrar_letras',
                'permiso_anular' => 'cuentas_por_cobrar.anular_letras',
                'coleccion' => 'letras_por_cobrar',
                'recurso' => 'letra_por_cobrar',
            ],
            'pagar' => [
                'modelo' => LetraPorPagar::class,
                'permiso_ver' => 'cuentas_por_pagar.ver',
                'permiso_registrar' => 'cuentas_por_pagar.registrar_letras',
                'permiso_anular' => 'cuentas_por_pagar.anular_letras',
                'coleccion' => 'letras_por_pagar',
                'recurso' => 'letra_por_pagar',
            ],
            default => throw new \InvalidArgumentException('Tipo de letra financiera no válido.'),
        };
    }
}
