<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\RecepcionCompra;
use App\Services\DevolucionService;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DevolucionCompraController extends Controller
{
    public function __construct(private readonly DevolucionService $devoluciones) {}

    public function index(Request $request, string $compra, string $recepcion): JsonResponse
    {
        $this->authorize('compras.devoluciones.ver');
        $empresa = $this->empresaDelContexto($request);
        $orden = $empresa->ordenesCompra()->whereKey($compra)->firstOrFail();
        $recepcionActual = $orden->recepciones()->whereKey($recepcion)->firstOrFail();

        return response()->json([
            'devoluciones' => $recepcionActual->devoluciones()
                ->with(['serie', 'usuario', 'reversion.serie', 'reversion.usuario', 'detalles.detalleRecepcion', 'detalles.operacionInventario.movimientos'])
                ->orderByDesc('fecha')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function store(Request $request, string $compra, string $recepcion): JsonResponse
    {
        $this->authorize('compras.devoluciones.registrar');
        $empresa = $this->empresaDelContexto($request);
        $orden = $empresa->ordenesCompra()->whereKey($compra)->firstOrFail();
        $recepcionActual = $orden->recepciones()->whereKey($recepcion)->firstOrFail();
        $datos = $request->validate($this->reglas($empresa, $recepcionActual));

        try {
            $resultado = $this->devoluciones->registrarCompra(
                $empresa,
                $request->user(),
                (int) $orden->getKey(),
                (int) $recepcionActual->getKey(),
                $datos,
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La solicitud ya fue procesada o colisionó con otra devolución.']);
        }

        return response()->json([
            'message' => $resultado['repetida'] ? 'La devolución ya había sido registrada.' : 'Devolución a proveedor registrada y vinculada al inventario.',
            'devolucion' => $resultado['devolucion'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, RecepcionCompra $recepcion): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'numero' => ['prohibited'],
            'almacen_id' => ['prohibited'],
            'operacion_inventario_id' => ['prohibited'],
            'costo_unitario' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*' => ['required', 'array:detalle_origen_id,cantidad,lotes,series,motivo_seleccion_lote'],
            'detalles.*.detalle_origen_id' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('recepcion_compra_detalles', 'id')->where(fn (Builder $query): Builder => $query
                    ->where('empresa_id', $empresa->getKey())
                    ->where('recepcion_compra_id', $recepcion->getKey())),
            ],
            'detalles.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.lotes' => ['sometimes', 'array', 'max:100'],
            'detalles.*.lotes.*' => ['required', 'array:lote_id,cantidad'],
            'detalles.*.lotes.*.lote_id' => [
                'required', 'integer', 'min:1',
                Rule::exists('inventario_lotes', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'detalles.*.lotes.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'detalles.*.series' => ['sometimes', 'array', 'max:1000'],
            'detalles.*.series.*' => [
                'required', 'integer', 'min:1', 'distinct',
                Rule::exists('inventario_series', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'detalles.*.motivo_seleccion_lote' => ['required_with:detalles.*.lotes', 'nullable', 'string', 'max:500'],
            'detalles.*.producto_id' => ['prohibited'],
            'detalles.*.importe' => ['prohibited'],
        ];
    }
}
