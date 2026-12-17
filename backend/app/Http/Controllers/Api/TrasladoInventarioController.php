<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\TrasladoInventario;
use App\Services\InventarioService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TrasladoInventarioController extends Controller
{
    public function __construct(private readonly InventarioService $inventario) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['sometimes', Rule::in([
                TrasladoInventario::ESTADO_EN_TRANSITO,
                TrasladoInventario::ESTADO_RECIBIDO_PARCIAL,
                TrasladoInventario::ESTADO_RECIBIDO,
            ])],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->trasladosInventario()
            ->with([
                'usuario:id,name',
                'almacenOrigen:id,codigo,nombre',
                'almacenDestino:id,codigo,nombre',
                'producto:id,codigo,nombre',
                'movimientoSalida.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
                'movimientoSalida.asignacionesSeries.serie:id,numero_serie,lote_id',
                'recepciones.usuario:id,name',
                'recepciones.movimiento.almacen:id,codigo,nombre',
                'recepciones.movimiento.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
                'recepciones.movimiento.asignacionesSeries.serie:id,numero_serie,lote_id',
            ])
            ->orderByDesc('id');

        if (isset($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        if (isset($filtros['almacen_id'])) {
            $consulta->where(function ($consulta) use ($filtros): void {
                $consulta->where('almacen_origen_id', $filtros['almacen_id'])
                    ->orWhere('almacen_destino_id', $filtros['almacen_id']);
            });
        }

        if (isset($filtros['producto_id'])) {
            $consulta->where('producto_id', $filtros['producto_id']);
        }

        if (isset($filtros['buscar'])) {
            $buscar = '%'.addcslashes(trim($filtros['buscar']), '%_\\').'%';
            $consulta->where(function ($consulta) use ($buscar): void {
                $consulta->where('referencia', 'like', $buscar)
                    ->orWhere('observacion', 'like', $buscar)
                    ->orWhereHas('producto', fn ($producto) => $producto
                        ->where('codigo', 'like', $buscar)
                        ->orWhere('nombre', 'like', $buscar))
                    ->orWhereHas('almacenOrigen', fn ($almacen) => $almacen
                        ->where('codigo', 'like', $buscar)
                        ->orWhere('nombre', 'like', $buscar))
                    ->orWhereHas('almacenDestino', fn ($almacen) => $almacen
                        ->where('codigo', 'like', $buscar)
                        ->orWhere('nombre', 'like', $buscar));
            });
        }

        return response()->json(['traslados' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function show(Request $request, int $traslado): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $request->validate(['empresa_id' => ['prohibited']]);

        $registro = $empresa->trasladosInventario()->whereKey($traslado)->firstOrFail();

        return response()->json(['traslado' => $registro->load([
            'usuario:id,name',
            'almacenOrigen:id,codigo,nombre',
            'almacenDestino:id,codigo,nombre',
            'producto:id,codigo,nombre',
            'movimientoSalida.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
            'movimientoSalida.asignacionesSeries.serie:id,numero_serie,lote_id',
            'recepciones.usuario:id,name',
            'recepciones.movimiento.almacen:id,codigo,nombre',
            'recepciones.movimiento.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
            'recepciones.movimiento.asignacionesSeries.serie:id,numero_serie,lote_id',
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('inventario.trasladar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_origen_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa)],
            'almacen_destino_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa), 'different:almacen_origen_id'],
            'producto_id' => ['required', 'integer', 'min:1', $this->productoActivoEn($empresa)],
            'cantidad' => ['required', 'numeric', 'decimal:0,6', 'gt:0', 'max:9999999999999999.999999'],
            'clave_idempotencia' => ['required', 'string', 'uuid', 'max:100'],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        $resultado = $this->inventario->transferirEnTransito($empresa, $request->user(), $datos);

        return response()->json([
            'message' => $resultado['repetida'] ? 'El traslado ya había sido registrado.' : 'Existencias enviadas a tránsito correctamente.',
            'traslado' => $resultado['traslado'],
            'repetida' => $resultado['repetida'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function recibir(Request $request, int $traslado): JsonResponse
    {
        $this->authorize('inventario.trasladar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'cantidad' => ['required', 'numeric', 'decimal:0,6', 'gt:0', 'max:9999999999999999.999999'],
            'clave_idempotencia' => ['required', 'string', 'uuid', 'max:100'],
        ]);
        $resultado = $this->inventario->recibirTrasladoEnTransito(
            $empresa,
            $request->user(),
            $traslado,
            (string) $datos['cantidad'],
            $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => $resultado['repetida'] ? 'La recepción ya había sido registrada.' : 'Recepción del traslado registrada correctamente.',
            'traslado' => $resultado['traslado'],
            'recepcion' => $resultado['recepcion'],
            'repetida' => $resultado['repetida'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function almacenActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('almacenes', 'id')->where(
            fn (Builder $consulta): Builder => $consulta
                ->where('empresa_id', $empresa->getKey())
                ->where('activo', true)
                ->whereNull('deleted_at')
        );
    }

    private function productoActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('productos', 'id')->where(
            fn (Builder $consulta): Builder => $consulta
                ->where('empresa_id', $empresa->getKey())
                ->where('tipo', 'producto')
                ->where('controla_existencias', true)
                ->where('activo', true)
                ->whereNull('deleted_at')
        );
    }
}
