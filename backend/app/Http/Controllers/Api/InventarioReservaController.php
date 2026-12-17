<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ReservaInventarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventarioReservaController extends Controller
{
    public function __construct(private readonly ReservaInventarioService $reservas) {}

    public function index(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('inventario.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresa($request);
        $disponibilidades = $this->reservas->disponibilidadesPedido($empresa, (int) $pedido);
        $porLineaAlmacen = collect($disponibilidades)->keyBy(fn (array $fila): string => $fila['detalle_id'].':'.$fila['almacen_id']);
        $rows = $empresa->reservasInventario()->where('pedido_venta_id', $pedido)
            ->with(['eventos', 'almacen', 'detallePedido'])->orderBy('id')->paginate(50);
        $rows->getCollection()->transform(function ($reserva) use ($porLineaAlmacen) {
            $disponibilidad = $porLineaAlmacen->get($reserva->pedido_venta_detalle_id.':'.$reserva->almacen_id);
            $reserva->setAttribute('almacen_nombre', $reserva->almacen?->nombre);
            $reserva->setAttribute('cantidad_disponible', $disponibilidad['cantidad_disponible'] ?? '0.000000');
            $reserva->setAttribute('reservable', $disponibilidad['reservable'] ?? false);

            return $reserva;
        });

        return response()->json(['reservas' => $rows, 'disponibilidades' => $disponibilidades]);
    }

    public function store(Request $request, string $pedido, string $detalle): JsonResponse
    {
        $this->authorize('inventario.reservas.crear');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_id' => ['required', 'integer', 'min:1'],
            'cantidad' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'clave_idempotencia' => ['required', 'string', 'max:100'],
        ]);
        $result = $this->reservas->reservar($this->empresa($request), $this->usuario($request), (int) $pedido, (int) $detalle, $datos);

        return response()->json(['reserva' => $result['reserva'], 'repetida' => $result['repetida']], $result['repetida'] ? 200 : 201);
    }

    public function liberar(Request $request, string $pedido, string $reserva): JsonResponse
    {
        $this->authorize('inventario.reservas.liberar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'cantidad' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'max:100'],
        ]);
        $result = $this->reservas->liberar($this->empresa($request), $this->usuario($request), (int) $pedido, (int) $reserva, $datos);

        return response()->json(['reserva' => $result['reserva'], 'repetida' => $result['repetida']]);
    }

    private function empresa(Request $request): Empresa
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
