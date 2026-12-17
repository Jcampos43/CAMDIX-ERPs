<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ReservaInventarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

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
            ->with($this->relacionesReserva())->orderBy('id')->paginate(50);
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
            'seleccion_manual' => ['sometimes', 'boolean'],
            'motivo_seleccion' => ['required_if:seleccion_manual,true', 'nullable', 'string', 'min:3', 'max:500'],
            'lotes' => ['sometimes', 'array', 'max:100'],
            'lotes.*.lote_id' => ['required_with:lotes', 'integer', 'min:1'],
            'lotes.*.cantidad' => ['required_with:lotes', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'lotes.*.series' => ['sometimes', 'array', 'max:10000'],
            'lotes.*.series.*.serie_id' => ['required_with:lotes.*.series', 'integer', 'min:1'],
            'series' => ['sometimes', 'array', 'max:10000'],
            'series.*.serie_id' => ['required_with:series', 'integer', 'min:1'],
        ]);
        $result = $this->reservas->reservar($this->empresa($request), $this->usuario($request), (int) $pedido, (int) $detalle, $datos);
        $result['reserva']->load($this->relacionesReserva());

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
        $result['reserva']->load($this->relacionesReserva());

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

    /** Omite las relaciones físicas mientras su migración no exista en el destino actual. */
    private function relacionesReserva(): array
    {
        $relaciones = ['eventos', 'almacen', 'detallePedido'];
        $asignacionesExiste = Schema::hasTable('inventario_reserva_asignaciones');
        $eventosAsignacionesExiste = Schema::hasTable('inventario_reserva_evento_asignaciones');
        if ($asignacionesExiste !== $eventosAsignacionesExiste) {
            abort(503, 'El esquema de asignaciones físicas de inventario está incompleto.');
        }

        if ($asignacionesExiste) {
            array_unshift(
                $relaciones,
                'asignaciones.lote',
                'asignaciones.serie',
                'eventos.asignaciones.lote',
                'eventos.asignaciones.serie',
            );
        }

        return $relaciones;
    }
}
