<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\MovimientoManualTesoreria;
use App\Models\TransferenciaTesoreria;
use App\Services\OperacionTesoreriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperacionTesoreriaController extends Controller
{
    public function __construct(private readonly OperacionTesoreriaService $operaciones) {}

    public function saldos(Request $request): JsonResponse
    {
        $this->autorizarConsultaSaldos($request);
        $saldos = $this->operaciones->saldos($this->empresaDelContexto($request));
        if (! $request->user()->can('caja.ver')) {
            $saldos['cajas'] = [];
        }
        if (! $request->user()->can('bancos.ver')) {
            $saldos['cuentas_bancarias'] = [];
        }

        return response()->json(['saldos_tesoreria' => $saldos]);
    }

    public function ingreso(Request $request): JsonResponse
    {
        $this->authorizeOrigenMovimiento($request, 'ingreso');
        $movimiento = $this->operaciones->registrarMovimientoManual($this->empresaDelContexto($request), $request->user(), 'ingreso', $request->all());

        return response()->json(
            ['message' => 'Ingreso registrado en el libro de tesorería.', 'movimiento' => $movimiento],
            $movimiento->wasRecentlyCreated ? 201 : 200
        );
    }

    public function egreso(Request $request): JsonResponse
    {
        $this->authorizeOrigenMovimiento($request, 'egreso');
        $movimiento = $this->operaciones->registrarMovimientoManual($this->empresaDelContexto($request), $request->user(), 'egreso', $request->all());

        return response()->json(
            ['message' => 'Egreso registrado en el libro de tesorería.', 'movimiento' => $movimiento],
            $movimiento->wasRecentlyCreated ? 201 : 200
        );
    }

    public function transferencia(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'destino_tipo' => ['required', Rule::in(['caja', 'banco'])],
        ]);
        if ($datos['origen_tipo'] === 'caja') {
            $this->authorize('caja.registrar_egresos');
        } else {
            $this->authorize('bancos.registrar_movimientos');
        }
        if ($datos['destino_tipo'] === 'caja') {
            $this->authorize('caja.registrar_ingresos');
        } else {
            $this->authorize('bancos.registrar_movimientos');
        }

        $transferencia = $this->operaciones->transferir($this->empresaDelContexto($request), $request->user(), $request->all());

        return response()->json(
            ['message' => 'Transferencia registrada con movimientos compensados de origen y destino.', 'transferencia' => $transferencia],
            $transferencia->wasRecentlyCreated ? 201 : 200
        );
    }

    public function revertirMovimientoManual(Request $request, string $movimiento): JsonResponse
    {
        $empresa = $this->empresaDelContexto($request);
        $original = MovimientoManualTesoreria::query()->where('empresa_id', $empresa->getKey())->whereKey($movimiento)->firstOrFail();
        if ($original->caja_id !== null) {
            $this->authorize($original->tipo === 'ingreso' ? 'caja.registrar_egresos' : 'caja.registrar_ingresos');
        } else {
            $this->authorize('bancos.registrar_movimientos');
        }
        $reversion = $this->operaciones->revertirMovimientoManual($empresa, $request->user(), (int) $movimiento, $request->all());

        return response()->json(
            ['message' => 'Movimiento manual revertido mediante un asiento compensatorio.', 'reversion' => $reversion],
            $reversion->wasRecentlyCreated ? 201 : 200
        );
    }

    public function revertirTransferencia(Request $request, string $transferencia): JsonResponse
    {
        $empresa = $this->empresaDelContexto($request);
        $original = TransferenciaTesoreria::query()->where('empresa_id', $empresa->getKey())->whereKey($transferencia)->firstOrFail();
        if ($original->caja_destino_id !== null) {
            $this->authorize('caja.registrar_egresos');
        } else {
            $this->authorize('bancos.registrar_movimientos');
        }
        if ($original->caja_origen_id !== null) {
            $this->authorize('caja.registrar_ingresos');
        } else {
            $this->authorize('bancos.registrar_movimientos');
        }
        $reversion = $this->operaciones->revertirTransferencia($empresa, $request->user(), (int) $transferencia, $request->all());

        return response()->json(
            ['message' => 'Transferencia revertida mediante asientos compensatorios.', 'reversion' => $reversion],
            $reversion->wasRecentlyCreated ? 201 : 200
        );
    }

    private function authorizeOrigenMovimiento(Request $request, string $tipo): void
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
        ]);
        $permiso = $datos['origen_tipo'] === 'caja'
            ? 'caja.registrar_'.($tipo === 'ingreso' ? 'ingresos' : 'egresos')
            : 'bancos.registrar_movimientos';
        $this->authorize($permiso);
    }

    private function autorizarConsultaSaldos(Request $request): void
    {
        abort_unless($request->user()->can('caja.ver') || $request->user()->can('bancos.ver'), 403);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
