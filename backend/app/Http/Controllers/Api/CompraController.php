<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\OrdenCompra;
use App\Services\CompraService;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompraController extends Controller
{
    public function __construct(private readonly CompraService $compras) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('compras.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', Rule::in($this->estados())],
            'tercero_id' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->ordenesCompra()
            ->with('proveedor')
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('numero', 'like', '%'.$termino.'%')
                    ->orWhereHas('proveedor', fn ($proveedor) => $proveedor->where('razon_social', 'like', '%'.$termino.'%'));
            });
        }

        foreach (['estado', 'tercero_id'] as $filtro) {
            if (isset($filtros[$filtro])) {
                $consulta->where($filtro, $filtros[$filtro]);
            }
        }

        return response()->json(['compras' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('compras.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasOrden($empresa));

        try {
            $orden = $this->compras->crear($empresa, $request->user(), $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Orden de compra creada en borrador.', 'compra' => $orden], 201);
    }

    public function show(Request $request, string $compra): JsonResponse
    {
        $this->authorize('compras.ver');

        return response()->json([
            'compra' => $this->empresaDelContexto($request)->ordenesCompra()
                ->with([
                    'proveedor',
                    'solicitante',
                    'aprobador',
                    'anulador',
                    'detalles.producto',
                    'recepciones.almacen',
                    'recepciones.detalles.operacionInventario.movimientos',
                    'devoluciones.serie',
                    'devoluciones.usuario',
                    'devoluciones.detalles.operacionInventario.movimientos',
                ])
                ->whereKey($compra)
                ->firstOrFail(),
        ]);
    }

    public function update(Request $request, string $compra): JsonResponse
    {
        $this->authorize('compras.editar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->ordenesCompra()->whereKey($compra)->firstOrFail();
        $datos = $request->validate($this->reglasOrden($empresa, $actual));

        try {
            $orden = $this->compras->actualizar($empresa, $request->user(), (int) $compra, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Orden de compra actualizada.', 'compra' => $orden]);
    }

    public function aprobar(Request $request, string $compra): JsonResponse
    {
        $this->authorize('compras.aprobar');
        $request->validate(['empresa_id' => ['prohibited']]);
        $orden = $this->compras->aprobar($this->empresaDelContexto($request), $request->user(), (int) $compra);

        return response()->json(['message' => 'Orden de compra aprobada.', 'compra' => $orden]);
    }

    public function recepciones(Request $request, string $compra): JsonResponse
    {
        $this->authorize('compras.ver');
        $orden = $this->empresaDelContexto($request)->ordenesCompra()->whereKey($compra)->firstOrFail();

        return response()->json([
            'recepciones' => $orden->recepciones()
                ->with(['almacen', 'usuario', 'detalles.detalleCompra', 'detalles.operacionInventario.movimientos'])
                ->orderByDesc('fecha')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function storeRecepcion(Request $request, string $compra): JsonResponse
    {
        $this->authorize('compras.recibir');
        $empresa = $this->empresaDelContexto($request);
        $orden = $empresa->ordenesCompra()->whereKey($compra)->firstOrFail();
        $datos = $request->validate($this->reglasRecepcion($empresa, $orden));

        try {
            $recepcion = $this->compras->registrarRecepcion($empresa, $request->user(), (int) $compra, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número de recepción ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Recepción registrada y vinculada al inventario.', 'recepcion' => $recepcion], 201);
    }

    public function anular(Request $request, string $compra): JsonResponse
    {
        $this->authorize('compras.anular');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'usuario_anula_id' => ['prohibited'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $orden = $this->compras->anular(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $compra,
            trim($datos['motivo']),
        );

        return response()->json(['message' => 'Orden de compra anulada.', 'compra' => $orden]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasOrden(Empresa $empresa, ?OrdenCompra $actual = null): array
    {
        $numeroUnico = Rule::unique('ordenes_compra', 'numero')->where('empresa_id', $empresa->getKey());

        if ($actual !== null) {
            $numeroUnico->ignore($actual->getKey());
        }

        $reglas = [
            'empresa_id' => ['prohibited'],
            'moneda' => ['prohibited'],
            'estado' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'numero' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:40', $numeroUnico],
            'tercero_id' => [$actual === null ? 'required' : 'sometimes', 'integer', 'min:1', $this->proveedorActivoEn($empresa)],
            'fecha' => [$actual === null ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => [$actual === null ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'detalles.*.producto_id' => ['required_with:detalles', 'integer', 'min:1', 'distinct', $this->productoInventariableEn($empresa)],
            'detalles.*.cantidad' => ['required_with:detalles', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.precio_unitario' => ['required_with:detalles', 'string', 'regex:/^\d{1,14}(?:\.\d{1,10})?$/'],
            'detalles.*.cantidad_recibida' => ['prohibited'],
            'detalles.*.subtotal' => ['prohibited'],
        ];

        return $reglas;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasRecepcion(Empresa $empresa, OrdenCompra $orden): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'numero' => [
                'required', 'string', 'max:40',
                Rule::unique('recepciones_compra', 'numero')->where('empresa_id', $empresa->getKey()),
            ],
            'almacen_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'documento_tipo_proveedor' => ['sometimes', 'nullable', 'string', 'size:2'],
            'documento_serie_proveedor' => ['sometimes', 'nullable', 'string', 'max:20'],
            'documento_numero_proveedor' => ['sometimes', 'nullable', 'string', 'max:30'],
            'fecha_documento_proveedor' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*.detalle_id' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('compra_detalles', 'id')->where(fn (Builder $consulta): Builder => $consulta
                    ->where('empresa_id', $empresa->getKey())
                    ->where('orden_compra_id', $orden->getKey())),
            ],
            'detalles.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.costo_unitario' => ['required', 'string', 'regex:/^\d{1,14}(?:\.\d{1,10})?$/'],
            'detalles.*.lotes' => ['sometimes', 'array', 'max:100'],
            'detalles.*.lotes.*' => ['required', 'array:codigo_lote,cantidad,fecha_vencimiento,series'],
            'detalles.*.lotes.*.codigo_lote' => ['required', 'string', 'max:100'],
            'detalles.*.lotes.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.lotes.*.fecha_vencimiento' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'detalles.*.lotes.*.fecha_ingreso' => ['prohibited'],
            'detalles.*.lotes.*.lote_id' => ['prohibited'],
            'detalles.*.lotes.*.series' => ['sometimes', 'array', 'max:1000'],
            'detalles.*.lotes.*.series.*' => ['required', 'string', 'max:120', 'distinct'],
            'detalles.*.series' => ['sometimes', 'array', 'max:1000'],
            'detalles.*.series.*' => ['required', 'string', 'max:120', 'distinct'],
            'detalles.*.producto_id' => ['prohibited'],
            'detalles.*.cantidad_recibida' => ['prohibited'],
            'detalles.*.costo_total' => ['prohibited'],
        ];
    }

    private function proveedorActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('terceros', 'id')->where(fn (Builder $consulta): Builder => $consulta
            ->where('empresa_id', $empresa->getKey())
            ->where('es_proveedor', true)
            ->where('activo', true)
            ->whereNull('deleted_at'));
    }

    private function productoInventariableEn(Empresa $empresa): mixed
    {
        return Rule::exists('productos', 'id')->where(fn (Builder $consulta): Builder => $consulta
            ->where('empresa_id', $empresa->getKey())
            ->where('tipo', 'producto')
            ->where('controla_existencias', true)
            ->where('activo', true)
            ->whereNull('deleted_at'));
    }

    private function almacenActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('almacenes', 'id')->where(fn (Builder $consulta): Builder => $consulta
            ->where('empresa_id', $empresa->getKey())
            ->where('activo', true)
            ->whereNull('deleted_at'));
    }

    /** @return list<string> */
    private function estados(): array
    {
        return [
            OrdenCompra::ESTADO_BORRADOR,
            OrdenCompra::ESTADO_APROBADA,
            OrdenCompra::ESTADO_RECEPCION_PARCIAL,
            OrdenCompra::ESTADO_RECIBIDA,
            OrdenCompra::ESTADO_ANULADA,
        ];
    }
}
