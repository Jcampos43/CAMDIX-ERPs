<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioSerie;
use App\Services\InventarioService;
use App\Services\TransicionTrazabilidadInventarioService;
use App\Services\TrazabilidadInventarioService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventarioTrazabilidadController extends Controller
{
    public function __construct(
        private readonly TrazabilidadInventarioService $trazabilidad,
        private readonly TransicionTrazabilidadInventarioService $transiciones,
        private readonly InventarioService $inventario,
    ) {}

    public function lotes(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'producto_id' => ['sometimes', 'integer', 'min:1', Rule::exists('productos', 'id')->where('empresa_id', $empresa->getKey())],
            'almacen_id' => ['sometimes', 'integer', 'min:1', Rule::exists('almacenes', 'id')->where('empresa_id', $empresa->getKey())],
            'estado' => ['sometimes', Rule::in([InventarioLote::ESTADO_DISPONIBLE, InventarioLote::ESTADO_CUARENTENA, InventarioLote::ESTADO_BAJA])],
            'vence_en_dias' => ['sometimes', 'integer', 'between:0,365'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->lotesInventario()->with(['producto', 'saldos.almacen'])
            ->orderBy('producto_id')->orderBy('fecha_vencimiento')->orderBy('fecha_ingreso')->orderBy('id');

        if (isset($filtros['producto_id'])) {
            $consulta->where('producto_id', $filtros['producto_id']);
        }
        if (isset($filtros['almacen_id'])) {
            $consulta->whereHas('saldos', fn ($query) => $query->where('almacen_id', $filtros['almacen_id']));
        }
        if (isset($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }
        if (isset($filtros['vence_en_dias'])) {
            $hoy = now($empresa->zona_horaria ?: 'UTC')->toDateString();
            $consulta->whereNotNull('fecha_vencimiento')
                ->whereDate('fecha_vencimiento', '>=', $hoy)
                ->whereDate('fecha_vencimiento', '<=', now($empresa->zona_horaria ?: 'UTC')->addDays($filtros['vence_en_dias'])->toDateString());
        }

        $lotes = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $lotes->getCollection()->transform(function (InventarioLote $lote) use ($filtros): InventarioLote {
            if (isset($filtros['almacen_id'])) {
                $lote->setRelation('saldos', $lote->saldos->where('almacen_id', (int) $filtros['almacen_id'])->values());
            }
            $lote->setAttribute('saldo_total', $this->sumarSaldos($lote->saldos));

            return $lote;
        });

        return response()->json(['lotes' => $lotes]);
    }

    public function verLote(Request $request, string $lote): JsonResponse
    {
        $this->authorize('inventario.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaDelContexto($request);
        $loteActual = $empresa->lotesInventario()->with(['producto', 'saldos.almacen'])->whereKey($lote)->firstOrFail();

        return response()->json([
            'lote' => $loteActual,
            'eventos' => $loteActual->eventos()->with(['usuario', 'movimiento'])->orderByDesc('created_at')->orderByDesc('id')->paginate(50),
            'movimientos' => $loteActual->movimientos()->with(['movimiento.almacen', 'movimiento.operacion.usuario'])->orderByDesc('created_at')->orderByDesc('id')->paginate(50),
        ]);
    }

    public function series(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'producto_id' => ['sometimes', 'integer', 'min:1', Rule::exists('productos', 'id')->where('empresa_id', $empresa->getKey())],
            'almacen_id' => ['sometimes', 'integer', 'min:1', Rule::exists('almacenes', 'id')->where('empresa_id', $empresa->getKey())],
            'lote_id' => ['sometimes', 'integer', 'min:1', Rule::exists('inventario_lotes', 'id')->where('empresa_id', $empresa->getKey())],
            'estado' => ['sometimes', Rule::in([
                InventarioSerie::ESTADO_DISPONIBLE,
                InventarioSerie::ESTADO_DESPACHADA,
                InventarioSerie::ESTADO_DEVUELTA_PROVEEDOR,
                InventarioSerie::ESTADO_CUARENTENA,
                InventarioSerie::ESTADO_BAJA,
                InventarioSerie::ESTADO_FALTANTE,
            ])],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->seriesInventario()->with(['producto', 'lote', 'almacen'])
            ->orderBy('producto_id')->orderBy('numero_serie');
        foreach (['producto_id', 'almacen_id', 'lote_id', 'estado'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }

        return response()->json(['series' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function trazabilidadMovimiento(Request $request, string $movimiento): JsonResponse
    {
        $this->authorize('inventario.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaDelContexto($request);
        $movimientoActual = $empresa->movimientosInventario()->whereKey($movimiento)->firstOrFail();

        return response()->json([
            'movimiento' => $movimientoActual->load(['almacen', 'producto']),
            'lotes' => $movimientoActual->asignacionesLotes()->with('lote')->orderBy('id')->get(),
            'series' => $movimientoActual->asignacionesSeries()->with('serie.lote')->orderBy('id')->get(),
        ]);
    }

    public function vencimientos(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $request->validate(['empresa_id' => ['prohibited']]);
        $dias = $empresa->alertasVencimientoInventario()->where('activo', true)->orderBy('dias_anticipacion')
            ->pluck('dias_anticipacion')->map(fn ($valor): int => (int) $valor)->all();
        if ($dias === []) {
            $dias = [30, 60, 90];
        }

        $hoy = now($empresa->zona_horaria ?: 'UTC')->toDateString();
        $maximo = max($dias);
        $lotes = $empresa->lotesInventario()->with(['producto', 'saldos.almacen'])
            ->whereNotNull('fecha_vencimiento')->whereDate('fecha_vencimiento', '>=', $hoy)
            ->whereDate('fecha_vencimiento', '<=', now($empresa->zona_horaria ?: 'UTC')->addDays($maximo)->toDateString())
            ->whereHas('saldos', fn ($query) => $query->where('cantidad', '>', 0))
            ->orderBy('fecha_vencimiento')->orderBy('id')->paginate(100);
        $lotes->getCollection()->transform(function (InventarioLote $lote) use ($dias, $hoy, $empresa): array {
            $fecha = $lote->fecha_vencimiento->format('Y-m-d');
            $restantes = (int) CarbonImmutable::parse($hoy, $empresa->zona_horaria ?: 'UTC')
                ->diffInDays(CarbonImmutable::parse($fecha, $empresa->zona_horaria ?: 'UTC'), false);

            return [
                'lote' => $lote,
                'dias_para_vencer' => $restantes,
                'alertas_dias' => array_values(array_filter($dias, fn (int $anticipacion): bool => $restantes <= $anticipacion)),
                'saldo_total' => $this->sumarSaldos($lote->saldos),
            ];
        });

        return response()->json(['dias_anticipacion' => $dias, 'vencimientos' => $lotes]);
    }

    public function actualizarAlertas(Request $request): JsonResponse
    {
        $this->authorize('inventario.vencimientos.configurar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'dias_anticipacion' => ['required', 'array', 'min:1', 'max:12'],
            'dias_anticipacion.*' => ['required', 'integer', 'between:1,365', 'distinct:strict'],
        ]);
        $dias = $this->trazabilidad->actualizarAlertasVencimiento($empresa, $request->user(), $datos['dias_anticipacion']);

        return response()->json(['message' => 'Alertas de vencimiento actualizadas.', 'dias_anticipacion' => $dias]);
    }

    public function cambiarEstado(Request $request, string $lote): JsonResponse
    {
        $this->authorize('inventario.lotes.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['required', Rule::in([InventarioLote::ESTADO_DISPONIBLE, InventarioLote::ESTADO_CUARENTENA])],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $loteActualizado = $this->trazabilidad->cambiarEstadoLote($empresa, $request->user(), (int) $lote, $datos['estado'], $datos['motivo']);

        return response()->json(['message' => 'Estado del lote actualizado.', 'lote' => $loteActualizado->load('saldos.almacen')]);
    }

    public function darBaja(Request $request, string $lote): JsonResponse
    {
        $this->authorize('inventario.lotes.dar_baja');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_id' => ['required', 'integer', 'min:1', Rule::exists('almacenes', 'id')->where('empresa_id', $empresa->getKey())],
            'cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => ['required', 'uuid'],
            'series' => ['sometimes', 'array', 'max:1000'],
            'series.*' => ['required', 'integer', 'min:1', 'distinct:strict', Rule::exists('inventario_series', 'id')->where('empresa_id', $empresa->getKey())],
        ]);

        try {
            $resultado = $this->inventario->darBajaLote(
                $empresa,
                $request->user(),
                (int) $lote,
                (int) $datos['almacen_id'],
                $datos['cantidad'],
                $datos['motivo'],
                $datos['clave_idempotencia'],
                $datos['series'] ?? [],
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (! $this->esConflictoIdempotencia($exception, 'op_inv_idempotencia_empresa_key_unq', 'operaciones_inventario_idempotencias')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['clave_idempotencia' => 'La solicitud ya fue procesada o coincide con otra baja.']);
        }

        return response()->json([
            'message' => $resultado['repetida'] ? 'La baja ya había sido registrada.' : 'Baja de inventario registrada con trazabilidad.',
            'operacion' => $resultado['operacion'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function transicionar(Request $request): JsonResponse
    {
        $this->authorize('inventario.trazabilidad.transicionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'producto_id' => ['required', 'integer', 'min:1', Rule::exists('productos', 'id')->where('empresa_id', $empresa->getKey())],
            'controla_lotes' => ['required', 'boolean'],
            'controla_vencimientos' => ['required', 'boolean'],
            'controla_series' => ['required', 'boolean'],
            'clave_idempotencia' => ['required', 'uuid'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*' => ['required', 'array:almacen_id,cantidad_contada,lotes,series'],
            'detalles.*.almacen_id' => ['required', 'integer', 'min:1', 'distinct:strict', Rule::exists('almacenes', 'id')->where('empresa_id', $empresa->getKey())],
            'detalles.*.cantidad_contada' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'detalles.*.lotes' => ['sometimes', 'array', 'max:1000'],
            'detalles.*.lotes.*' => ['required', 'array:codigo_lote,cantidad,fecha_ingreso,fecha_vencimiento,series'],
            'detalles.*.lotes.*.codigo_lote' => ['required', 'string', 'max:100'],
            'detalles.*.lotes.*.cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'detalles.*.lotes.*.fecha_ingreso' => ['required', 'date_format:Y-m-d'],
            'detalles.*.lotes.*.fecha_vencimiento' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'detalles.*.lotes.*.series' => ['sometimes', 'array', 'max:1000'],
            'detalles.*.lotes.*.series.*' => ['required', 'string', 'max:120', 'distinct:strict'],
            'detalles.*.series' => ['sometimes', 'array', 'max:1000'],
            'detalles.*.series.*' => ['required', 'string', 'max:120', 'distinct:strict'],
        ]);

        try {
            $resultado = $this->transiciones->ejecutar($empresa, $request->user(), $datos);
        } catch (UniqueConstraintViolationException $exception) {
            if (! $this->esConflictoIdempotencia($exception, 'inv_traza_transicion_idem_unq', 'transiciones_trazabilidad_inventario')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['clave_idempotencia' => 'La transición contiene lotes o series duplicados.']);
        }

        return response()->json([
            'message' => $resultado['repetida'] ? 'La transición ya había sido registrada.' : 'Transición de trazabilidad registrada.',
            'transicion' => $resultado,
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function esConflictoIdempotencia(UniqueConstraintViolationException $exception, string $indice, string $tabla): bool
    {
        $mensaje = strtolower($exception->getMessage());

        return str_contains($mensaje, strtolower($indice))
            || (str_contains($mensaje, strtolower($tabla.'.empresa_id'))
                && str_contains($mensaje, strtolower($tabla.'.clave_idempotencia')));
    }

    private function sumarSaldos(iterable $saldos): string
    {
        $total = BigDecimal::zero()->toScale(6);
        foreach ($saldos as $saldo) {
            $total = $total->plus(BigDecimal::of((string) $saldo->cantidad)->toScale(6, RoundingMode::Unnecessary));
        }

        return (string) $total;
    }
}
