<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\VisibilidadOrigenTesoreriaService;
use App\Support\CsvSeguro;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MovimientoTesoreriaController extends Controller
{
    public function __construct(private readonly VisibilidadOrigenTesoreriaService $visibilidadOrigen) {}

    public function index(Request $request): JsonResponse
    {
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'origen_tipo' => ['sometimes', Rule::in(['caja', 'banco'])],
            'caja_id' => ['sometimes', 'integer', 'min:1'],
            'cuenta_bancaria_id' => ['sometimes', 'integer', 'min:1'],
            'tipo' => ['sometimes', 'string', 'max:24'],
            'sentido' => ['sometimes', Rule::in(['ingreso', 'egreso'])],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $this->validarFiltrosDeOrigen($filtros);
        $visibilidad = $this->visibilidadPorOrigen($request, $filtros);
        $puedeVerCajas = $visibilidad['puede_ver_cajas'];
        $puedeVerBancos = $visibilidad['puede_ver_bancos'];
        $puedeVerCuentasPorCobrar = $request->user()->can('cuentas_por_cobrar.ver');
        $puedeVerCuentasPorPagar = $request->user()->can('cuentas_por_pagar.ver');
        $relaciones = [
            'caja', 'sesionCaja', 'cuentaBancaria', 'reembolso', 'movimientoManual.reversion',
            'transferencia.reversion', 'reversionMovimientoManual', 'reversionTransferencia',
        ];
        if ($puedeVerCuentasPorCobrar) {
            $relaciones[] = 'cobro.cliente';
            $relaciones[] = 'reembolso.cobro.cliente';
        }
        if ($puedeVerCuentasPorPagar) {
            $relaciones[] = 'pago.proveedor';
            $relaciones[] = 'reembolso.pago.proveedor';
        }

        $consulta = $empresa->movimientosTesoreria()
            ->with($relaciones)
            ->orderByDesc('fecha')
            ->orderByDesc('id');
        foreach (['caja_id', 'cuenta_bancaria_id', 'tipo', 'sentido'] as $campo) {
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
        if ($visibilidad['solo_caja']) {
            $consulta->whereNotNull('caja_id');
        } elseif ($visibilidad['solo_banco']) {
            $consulta->whereNotNull('cuenta_bancaria_id');
        }

        $movimientos = $consulta->paginate($filtros['por_pagina'] ?? 50);
        $movimientos->getCollection()->each(function ($movimiento) use (
            $puedeVerCajas,
            $puedeVerBancos,
            $puedeVerCuentasPorCobrar,
            $puedeVerCuentasPorPagar,
            $request,
        ): void {
            if (! $puedeVerCuentasPorCobrar) {
                $movimiento->makeHidden(['cobro_id', 'reversion_cobro_id'])->unsetRelation('cobro');
            }
            if (! $puedeVerCuentasPorPagar) {
                $movimiento->makeHidden(['pago_id', 'reversion_pago_id'])->unsetRelation('pago');
            }

            $reembolso = $movimiento->reembolso;
            if ($reembolso !== null) {
                $puedeVerOrigen = $reembolso->operacion_tipo === 'cobro'
                    ? $puedeVerCuentasPorCobrar
                    : $puedeVerCuentasPorPagar;
                if (! $puedeVerOrigen) {
                    $movimiento->setAttribute('tipo', 'reembolso');
                    $movimiento->makeHidden('reembolso_id')->unsetRelation('reembolso');
                }
            } else {
                $movimiento->makeHidden('reembolso_id');
            }

            $transferencia = $movimiento->transferencia;
            if ($transferencia !== null && ! $this->puedeVerAmbosLadosDeTransferencia($transferencia, $puedeVerCajas, $puedeVerBancos)) {
                $movimiento->unsetRelation('transferencia');
            }

            $reversion = $movimiento->reversionTransferencia;
            if ($reversion !== null && ! $this->puedeVerAmbosLadosDeTransferencia($reversion, $puedeVerCajas, $puedeVerBancos)) {
                $movimiento->unsetRelation('reversionTransferencia');
            }

            $this->visibilidadOrigen->aplicar($movimiento, $request->user());
        });

        return response()->json(['movimientos_tesoreria' => $movimientos]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'origen_tipo' => ['sometimes', Rule::in(['caja', 'banco'])],
            'caja_id' => ['sometimes', 'integer', 'min:1'],
            'cuenta_bancaria_id' => ['sometimes', 'integer', 'min:1'],
            'tipo' => ['sometimes', 'string', 'max:24'],
            'sentido' => ['sometimes', Rule::in(['ingreso', 'egreso'])],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'page' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        $this->validarFiltrosDeOrigen($filtros);

        $desde = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde'], 'UTC');
        $hasta = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'], 'UTC');
        $diasInclusivos = (int) $desde->diffInDays($hasta) + 1;

        if ($diasInclusivos > 366) {
            throw ValidationException::withMessages(['hasta' => 'El periodo inclusivo de exportación no puede superar 366 días.']);
        }

        $visibilidad = $this->visibilidadPorOrigen($request, $filtros);
        $consulta = DB::table('movimientos_tesoreria as mt')
            ->leftJoin('cajas as c', function ($join): void {
                $join->on('c.id', '=', 'mt.caja_id')->on('c.empresa_id', '=', 'mt.empresa_id');
            })
            ->leftJoin('cuentas_bancarias as cb', function ($join): void {
                $join->on('cb.id', '=', 'mt.cuenta_bancaria_id')->on('cb.empresa_id', '=', 'mt.empresa_id');
            })
            ->leftJoin('transferencias_tesoreria as tr', function ($join): void {
                $join->on('tr.id', '=', 'mt.transferencia_id')->on('tr.empresa_id', '=', 'mt.empresa_id');
            })
            ->leftJoin('reversiones_transferencias_tesoreria as rtr', function ($join): void {
                $join->on('rtr.id', '=', 'mt.reversion_transferencia_id')->on('rtr.empresa_id', '=', 'mt.empresa_id');
            })
            ->where('mt.empresa_id', $empresa->getKey())
            ->where('mt.fecha', '>=', $desde->startOfDay()->toDateTimeString())
            ->where('mt.fecha', '<', $hasta->addDay()->startOfDay()->toDateTimeString())
            ->select([
                'mt.fecha', 'mt.tipo', 'mt.sentido', 'mt.caja_id', 'mt.cuenta_bancaria_id',
                'mt.moneda', 'mt.importe', 'mt.tipo_cambio', 'mt.importe_moneda_base', 'mt.descripcion',
                'c.nombre as nombre_caja', 'cb.nombre as nombre_cuenta_bancaria',
                'mt.transferencia_id', 'mt.reversion_transferencia_id', 'mt.transferencia_lado',
                'tr.id as datos_transferencia_id', 'tr.caja_origen_id as transferencia_caja_origen_id',
                'tr.cuenta_bancaria_origen_id as transferencia_banco_origen_id',
                'tr.caja_destino_id as transferencia_caja_destino_id',
                'tr.cuenta_bancaria_destino_id as transferencia_banco_destino_id',
                'tr.moneda_destino as transferencia_moneda_destino', 'tr.importe_destino as transferencia_importe_destino',
                'tr.tipo_cambio_destino as transferencia_tipo_cambio_destino',
                'tr.importe_destino_moneda_base as transferencia_importe_destino_moneda_base',
                'tr.tipo_cambio_conversion as transferencia_tipo_cambio_conversion',
                'tr.diferencia_cambio as transferencia_diferencia_cambio',
                'rtr.id as datos_reversion_transferencia_id', 'rtr.transferencia_id as reversion_transferencia_origen_id',
                'rtr.caja_origen_id as reversion_caja_origen_id',
                'rtr.cuenta_bancaria_origen_id as reversion_banco_origen_id',
                'rtr.caja_destino_id as reversion_caja_destino_id',
                'rtr.cuenta_bancaria_destino_id as reversion_banco_destino_id',
                'rtr.moneda_destino as reversion_moneda_destino', 'rtr.importe_destino as reversion_importe_destino',
                'rtr.tipo_cambio_destino as reversion_tipo_cambio_destino',
                'rtr.importe_destino_moneda_base as reversion_importe_destino_moneda_base',
                'rtr.tipo_cambio_conversion as reversion_tipo_cambio_conversion',
                'rtr.diferencia_cambio as reversion_diferencia_cambio',
            ])
            ->orderBy('mt.fecha')
            ->orderBy('mt.id');

        foreach (['caja_id', 'cuenta_bancaria_id', 'tipo', 'sentido'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where('mt.'.$campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['origen_tipo'])) {
            $consulta->whereNotNull($filtros['origen_tipo'] === 'caja' ? 'mt.caja_id' : 'mt.cuenta_bancaria_id');
        }
        if ($visibilidad['solo_caja']) {
            $consulta->whereNotNull('mt.caja_id');
        } elseif ($visibilidad['solo_banco']) {
            $consulta->whereNotNull('mt.cuenta_bancaria_id');
        }

        $monedaBase = (string) ($empresa->codigo_moneda ?? '');

        return response()->streamDownload(function () use ($consulta, $visibilidad, $monedaBase): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'fecha', 'tipo', 'sentido', 'origen_tipo', 'origen', 'moneda', 'importe',
                'tipo_cambio', 'moneda_base', 'importe_moneda_base', 'descripcion', 'operacion_transferencia',
                'referencia_transferencia_id', 'lado_transferencia', 'moneda_destino', 'importe_destino',
                'tipo_cambio_destino', 'importe_destino_moneda_base', 'tipo_cambio_conversion', 'diferencia_cambio',
            ], ',', '"', '');

            $consulta->chunk(500, function ($filas) use ($salida, $visibilidad, $monedaBase): void {
                foreach ($filas as $fila) {
                    $origenTipo = $fila->caja_id !== null ? 'caja' : 'banco';
                    $origen = $fila->caja_id !== null ? $fila->nombre_caja : $fila->nombre_cuenta_bancaria;
                    $esTransferencia = $fila->transferencia_id !== null;
                    $esReversionTransferencia = $fila->reversion_transferencia_id !== null;
                    $prefijo = $esTransferencia ? 'transferencia' : ($esReversionTransferencia ? 'reversion' : null);
                    $detalleVisible = $prefijo !== null && $this->puedeExportarDetalleTransferencia(
                        $fila,
                        $prefijo,
                        $visibilidad['puede_ver_cajas'],
                        $visibilidad['puede_ver_bancos'],
                    );
                    $prefijoDatos = $esTransferencia ? 'transferencia' : 'reversion';
                    $operacionTransferencia = $detalleVisible ? ($esTransferencia ? 'transferencia' : 'reversion') : '';
                    $referenciaTransferenciaId = $detalleVisible
                        ? ($esTransferencia ? $fila->transferencia_id : $fila->reversion_transferencia_origen_id)
                        : '';
                    fputcsv($salida, [
                        CsvSeguro::texto($fila->fecha),
                        CsvSeguro::texto($fila->tipo),
                        CsvSeguro::texto($fila->sentido),
                        CsvSeguro::texto($origenTipo),
                        CsvSeguro::texto($origen ?? ''),
                        CsvSeguro::texto($fila->moneda),
                        $fila->importe,
                        $fila->tipo_cambio,
                        CsvSeguro::texto($monedaBase),
                        $fila->importe_moneda_base,
                        CsvSeguro::texto($fila->descripcion ?? ''),
                        CsvSeguro::texto($operacionTransferencia),
                        $referenciaTransferenciaId,
                        CsvSeguro::texto($detalleVisible ? (string) $fila->transferencia_lado : ''),
                        CsvSeguro::texto($detalleVisible ? (string) ($fila->{$prefijoDatos.'_moneda_destino'} ?? '') : ''),
                        $detalleVisible ? $this->decimalCsv($fila->{$prefijoDatos.'_importe_destino'} ?? null, 2) : '',
                        $detalleVisible ? $this->decimalCsv($fila->{$prefijoDatos.'_tipo_cambio_destino'} ?? null, 10) : '',
                        $detalleVisible ? $this->decimalCsv($fila->{$prefijoDatos.'_importe_destino_moneda_base'} ?? null, 2) : '',
                        $detalleVisible ? $this->decimalCsv($fila->{$prefijoDatos.'_tipo_cambio_conversion'} ?? null, 10) : '',
                        $detalleVisible ? $this->decimalCsv($fila->{$prefijoDatos.'_diferencia_cambio'} ?? null, 2) : '',
                    ], ',', '"', '');
                }
            });

            fclose($salida);
        }, 'movimientos-tesoreria_'.$filtros['desde'].'_'.$filtros['hasta'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** @param array<string, mixed> $filtros */
    private function validarFiltrosDeOrigen(array $filtros): void
    {
        if (isset($filtros['caja_id'], $filtros['cuenta_bancaria_id'])) {
            throw ValidationException::withMessages(['origen_tipo' => 'Filtre una caja o una cuenta bancaria por consulta, no ambas.']);
        }
        if (($filtros['origen_tipo'] ?? null) === 'caja' && isset($filtros['cuenta_bancaria_id'])) {
            throw ValidationException::withMessages(['cuenta_bancaria_id' => 'El filtro de banco contradice origen_tipo=caja.']);
        }
        if (($filtros['origen_tipo'] ?? null) === 'banco' && isset($filtros['caja_id'])) {
            throw ValidationException::withMessages(['caja_id' => 'El filtro de caja contradice origen_tipo=banco.']);
        }
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{puede_ver_cajas: bool, puede_ver_bancos: bool, solo_caja: bool, solo_banco: bool}
     */
    private function visibilidadPorOrigen(Request $request, array $filtros): array
    {
        $consultaCaja = ($filtros['origen_tipo'] ?? null) === 'caja' || isset($filtros['caja_id']);
        $consultaBanco = ($filtros['origen_tipo'] ?? null) === 'banco' || isset($filtros['cuenta_bancaria_id']);
        if ($consultaCaja) {
            $this->authorize('caja.ver');
        }
        if ($consultaBanco) {
            $this->authorize('bancos.ver');
        }

        $puedeVerCajas = $request->user()->can('caja.ver');
        $puedeVerBancos = $request->user()->can('bancos.ver');
        if (! $consultaCaja && ! $consultaBanco) {
            abort_unless($puedeVerCajas || $puedeVerBancos, 403);
        }

        return [
            'puede_ver_cajas' => $puedeVerCajas,
            'puede_ver_bancos' => $puedeVerBancos,
            'solo_caja' => ! $consultaCaja && ! $consultaBanco && $puedeVerCajas && ! $puedeVerBancos,
            'solo_banco' => ! $consultaCaja && ! $consultaBanco && $puedeVerBancos && ! $puedeVerCajas,
        ];
    }

    private function puedeVerAmbosLadosDeTransferencia(object $transferencia, bool $puedeVerCajas, bool $puedeVerBancos): bool
    {
        $requiereCaja = $transferencia->caja_origen_id !== null || $transferencia->caja_destino_id !== null;
        $requiereBanco = $transferencia->cuenta_bancaria_origen_id !== null || $transferencia->cuenta_bancaria_destino_id !== null;

        return (! $requiereCaja || $puedeVerCajas) && (! $requiereBanco || $puedeVerBancos);
    }

    private function puedeExportarDetalleTransferencia(object $fila, string $prefijo, bool $puedeVerCajas, bool $puedeVerBancos): bool
    {
        if (($prefijo === 'transferencia' && $fila->datos_transferencia_id === null)
            || ($prefijo === 'reversion' && $fila->datos_reversion_transferencia_id === null)) {
            return false;
        }

        $transferencia = (object) [
            'caja_origen_id' => $fila->{$prefijo.'_caja_origen_id'},
            'cuenta_bancaria_origen_id' => $fila->{$prefijo.'_banco_origen_id'},
            'caja_destino_id' => $fila->{$prefijo.'_caja_destino_id'},
            'cuenta_bancaria_destino_id' => $fila->{$prefijo.'_banco_destino_id'},
        ];

        return $this->puedeVerAmbosLadosDeTransferencia($transferencia, $puedeVerCajas, $puedeVerBancos);
    }

    private function decimalCsv(mixed $valor, int $escala): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return (string) BigDecimal::of((string) $valor)->toScale($escala, RoundingMode::Unnecessary);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
