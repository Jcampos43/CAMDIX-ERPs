<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cobro;
use App\Models\Empresa;
use App\Services\LiquidacionFinancieraService;
use App\Services\ReembolsoFinancieroService;
use App\Services\VisibilidadOrigenTesoreriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CobroController extends Controller
{
    public function __construct(
        private readonly LiquidacionFinancieraService $liquidaciones,
        private readonly ReembolsoFinancieroService $reembolsos,
        private readonly VisibilidadOrigenTesoreriaService $visibilidadOrigen,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'cliente_id' => ['sometimes', 'integer', 'min:1'],
            'moneda' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'origen_tipo' => ['sometimes', Rule::in(['caja', 'banco'])],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        if (isset($filtros['origen_tipo'])) {
            $this->authorize($filtros['origen_tipo'] === 'caja' ? 'caja.ver' : 'bancos.ver');
        }

        $consulta = Cobro::query()
            ->where('empresa_id', $empresa->getKey())
            ->with(['cliente', 'caja', 'sesionCaja', 'cuentaBancaria', 'medioPago', 'reversion', 'reembolsos.movimiento', 'aplicaciones.cuenta', 'aplicaciones.cuota', 'aplicaciones.reversiones'])
            ->orderByDesc('fecha')
            ->orderByDesc('id');
        foreach (['cliente_id', 'moneda'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['origen_tipo'])) {
            $consulta->whereNotNull($filtros['origen_tipo'] === 'caja' ? 'caja_id' : 'cuenta_bancaria_id');
        }
        if (isset($filtros['desde'])) {
            $consulta->whereDate('fecha', '>=', $filtros['desde']);
        }
        if (isset($filtros['hasta'])) {
            $consulta->whereDate('fecha', '<=', $filtros['hasta']);
        }
        $paginado = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $paginado->getCollection()->each(function (Cobro $cobro) use ($request): void {
            $cobro->setAttribute('saldo_no_aplicado', $this->liquidaciones->saldoDisponible($cobro));
            $cobro->setAttribute('saldo_reembolsable', $this->reembolsos->saldoReembolsable($cobro));
            $this->visibilidadOrigen->aplicar($cobro, $request->user());
        });

        return response()->json(['cobros' => $paginado]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.registrar_cobros');
        $origen = $request->validate(['empresa_id' => ['prohibited'], 'origen_tipo' => ['required', Rule::in(['caja', 'banco'])]])['origen_tipo'];
        $this->authorize($origen === 'caja' ? 'caja.registrar_ingresos' : 'bancos.registrar_movimientos');
        $cobro = $this->liquidaciones->registrarCobro($this->empresaDelContexto($request), $request->user(), $request->all());
        $this->visibilidadOrigen->aplicar($cobro, $request->user());

        return response()->json(
            ['message' => 'Cobro registrado y movimiento de tesorería creado.', 'cobro' => $cobro],
            $cobro->wasRecentlyCreated ? 201 : 200
        );
    }

    public function show(Request $request, string $cobro): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.ver');
        $registro = Cobro::query()
            ->where('empresa_id', $this->empresaDelContexto($request)->getKey())
            ->with(['cliente', 'caja', 'sesionCaja', 'cuentaBancaria', 'medioPago', 'usuarioRegistra', 'aplicaciones.cuenta', 'aplicaciones.cuota', 'aplicaciones.reversiones', 'reversion', 'reembolsos.movimiento', 'reembolsos.reversionesAplicacionesCobros.aplicacion.cuenta', 'reembolsos.reversionesAplicacionesCobros.aplicacion.cuota', 'movimientos'])
            ->whereKey($cobro)
            ->firstOrFail();
        $registro->setAttribute('saldo_no_aplicado', $this->liquidaciones->saldoDisponible($registro));
        $registro->setAttribute('saldo_reembolsable', $this->reembolsos->saldoReembolsable($registro));
        $this->visibilidadOrigen->aplicar($registro, $request->user());

        return response()->json(['cobro' => $registro]);
    }

    public function aplicar(Request $request, string $cobro): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.registrar_cobros');
        $aplicaciones = $this->liquidaciones->aplicarCobro($this->empresaDelContexto($request), $request->user(), (int) $cobro, $request->all());

        return response()->json(['message' => 'Saldo de cobro aplicado a los vencimientos seleccionados.', 'aplicaciones' => $aplicaciones]);
    }

    public function revertir(Request $request, string $cobro): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.anular_cobros');
        $origen = $request->validate(['empresa_id' => ['prohibited'], 'origen_tipo' => ['required', Rule::in(['caja', 'banco'])]])['origen_tipo'];
        $this->authorize($origen === 'caja' ? 'caja.anular_movimientos' : 'bancos.registrar_movimientos');
        $reversion = $this->liquidaciones->revertirCobro($this->empresaDelContexto($request), $request->user(), (int) $cobro, $request->all());
        $this->visibilidadOrigen->aplicar($reversion, $request->user());

        return response()->json(
            ['message' => 'Cobro revertido mediante un movimiento compensatorio.', 'reversion' => $reversion],
            $reversion->wasRecentlyCreated ? 201 : 200
        );
    }

    public function reembolsar(Request $request, string $cobro): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.anular_cobros');
        $origen = $request->validate(['empresa_id' => ['prohibited'], 'origen_tipo' => ['required', Rule::in(['caja', 'banco'])]])['origen_tipo'];
        $this->authorize($origen === 'caja' ? 'caja.anular_movimientos' : 'bancos.registrar_movimientos');
        $reembolso = $this->reembolsos->registrar($this->empresaDelContexto($request), $request->user(), 'cobro', (int) $cobro, $request->all());
        $this->visibilidadOrigen->aplicar($reembolso, $request->user());

        return response()->json(
            ['message' => 'Reembolso financiero del cobro registrado como movimiento compensatorio.', 'reembolso' => $reembolso],
            $reembolso->wasRecentlyCreated ? 201 : 200
        );
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
