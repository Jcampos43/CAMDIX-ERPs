<?php

namespace App\Services;

use App\Models\CotizacionVenta;
use App\Models\Empresa;
use App\Models\PedidoVenta;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ProgramacionPagosVentaService
{
    private const CONDICION_CONTADO = 'contado';

    private const CONDICION_CREDITO = 'credito';

    /**
     * Replace the schedule inside the caller's transaction. The schedule stores amounts
     * derived from the document total; callers must never accept installment amounts.
     *
     * @param  list<array{fecha_vencimiento: string, porcentaje: string}>|null  $solicitadas
     */
    public function sincronizar(
        Empresa $empresa,
        Model $documento,
        string $condicionPago,
        string $fechaDocumento,
        string $totalDocumento,
        ?array $solicitadas,
        bool $nuevo = false,
    ): void {
        if ((int) $documento->getAttribute('empresa_id') !== (int) $empresa->getKey()) {
            throw ValidationException::withMessages(['documento' => 'El documento no pertenece a la empresa activa.']);
        }

        if (! in_array($condicionPago, [self::CONDICION_CONTADO, self::CONDICION_CREDITO], true)) {
            throw ValidationException::withMessages(['condicion_pago' => 'La condición de pago no es válida.']);
        }

        if ($condicionPago === self::CONDICION_CONTADO) {
            if ($solicitadas !== null && $solicitadas !== []) {
                throw ValidationException::withMessages(['cuotas' => 'El pago al contado no admite cuotas enviadas por separado.']);
            }

            $cuotas = [['fecha_vencimiento' => $fechaDocumento, 'porcentaje' => '100.0000']];
        } else {
            $cuotas = $this->resolverCuotasCredito($documento, $solicitadas, $fechaDocumento, $nuevo);
        }

        $cuotasCalculadas = $this->calcularImportes($cuotas, $totalDocumento);
        $relacion = $documento->cuotas();
        $relacion->delete();

        foreach ($cuotasCalculadas as $cuota) {
            $registro = $relacion->make($cuota);
            $registro->forceFill(['empresa_id' => $empresa->getKey()]);
            $relacion->save($registro);
        }
    }

    public function copiar(CotizacionVenta $cotizacion, PedidoVenta $pedido): void
    {
        if ((int) $cotizacion->empresa_id !== (int) $pedido->empresa_id) {
            throw ValidationException::withMessages(['documento' => 'La cotización no pertenece a la empresa del pedido.']);
        }

        foreach ($cotizacion->cuotas()->orderBy('numero')->get() as $cuota) {
            $registro = $pedido->cuotas()->make([
                'numero' => $cuota->numero,
                'fecha_vencimiento' => $cuota->fecha_vencimiento->format('Y-m-d'),
                'porcentaje' => $cuota->porcentaje,
                'importe' => $cuota->importe,
            ]);
            $registro->forceFill(['empresa_id' => $pedido->empresa_id]);
            $pedido->cuotas()->save($registro);
        }
    }

    /** @param list<array{fecha_vencimiento: string, porcentaje: string}>|null $solicitadas
     * @return list<array{fecha_vencimiento: string, porcentaje: string}>
     */
    private function resolverCuotasCredito(Model $documento, ?array $solicitadas, string $fechaDocumento, bool $nuevo): array
    {
        if ($solicitadas === null) {
            if ($nuevo) {
                throw ValidationException::withMessages(['cuotas' => 'El crédito requiere indicar sus cuotas y vencimientos.']);
            }

            $solicitadas = $documento->cuotas()
                ->orderBy('numero')
                ->get(['fecha_vencimiento', 'porcentaje'])
                ->map(fn (Model $cuota): array => [
                    'fecha_vencimiento' => $cuota->fecha_vencimiento->format('Y-m-d'),
                    'porcentaje' => (string) $cuota->porcentaje,
                ])
                ->all();
        }

        if ($solicitadas === [] || count($solicitadas) > 60) {
            throw ValidationException::withMessages(['cuotas' => 'El crédito requiere entre una y sesenta cuotas.']);
        }

        $porcentajes = BigDecimal::zero()->toScale(4);
        $fechaAnterior = null;
        $normalizadas = [];

        foreach ($solicitadas as $indice => $cuota) {
            $fecha = $cuota['fecha_vencimiento'] ?? '';
            $porcentajeTexto = $cuota['porcentaje'] ?? '';

            if (! is_string($fecha) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1 || $fecha <= $fechaDocumento) {
                throw ValidationException::withMessages(["cuotas.{$indice}.fecha_vencimiento" => 'Cada vencimiento de crédito debe ser posterior a la fecha del documento.']);
            }

            if ($fechaAnterior !== null && $fecha <= $fechaAnterior) {
                throw ValidationException::withMessages(["cuotas.{$indice}.fecha_vencimiento" => 'Los vencimientos deben ser únicos y estar en orden cronológico.']);
            }

            if (! is_string($porcentajeTexto) || preg_match('/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/', $porcentajeTexto) !== 1) {
                throw ValidationException::withMessages(["cuotas.{$indice}.porcentaje" => 'El porcentaje de cada cuota debe ser mayor que cero y no superar 100.']);
            }

            $porcentaje = BigDecimal::of($porcentajeTexto)->toScale(4, RoundingMode::HalfUp);
            if (! $porcentaje->isGreaterThan('0') || $porcentaje->isGreaterThan('100')) {
                throw ValidationException::withMessages(["cuotas.{$indice}.porcentaje" => 'El porcentaje de cada cuota debe ser mayor que cero y no superar 100.']);
            }

            $porcentajes = $porcentajes->plus($porcentaje)->toScale(4, RoundingMode::HalfUp);
            $normalizadas[] = [
                'fecha_vencimiento' => $fecha,
                'porcentaje' => (string) $porcentaje,
            ];
            $fechaAnterior = $fecha;
        }

        if (! $porcentajes->isEqualTo('100.0000')) {
            throw ValidationException::withMessages(['cuotas' => 'La suma de los porcentajes de las cuotas debe ser exactamente 100.']);
        }

        return $normalizadas;
    }

    /**
     * @param  list<array{fecha_vencimiento: string, porcentaje: string}>  $cuotas
     * @return list<array{numero: int, fecha_vencimiento: string, porcentaje: string, importe: string}>
     */
    private function calcularImportes(array $cuotas, string $totalDocumento): array
    {
        $total = BigDecimal::of($totalDocumento)->toScale(2, RoundingMode::HalfUp);
        $pendiente = $total;
        $resultado = [];
        $ultima = count($cuotas) - 1;

        foreach ($cuotas as $indice => $cuota) {
            if ($indice === $ultima) {
                $importe = $pendiente;
            } else {
                $importe = $total
                    ->multipliedBy($cuota['porcentaje'])
                    ->dividedBy('100', 10, RoundingMode::HalfUp)
                    ->toScale(2, RoundingMode::HalfUp);
                $importe = BigDecimal::min($importe, $pendiente);
            }

            $importe = $importe->toScale(2, RoundingMode::HalfUp);
            $pendiente = $pendiente->minus($importe)->toScale(2, RoundingMode::HalfUp);
            $resultado[] = [
                'numero' => $indice + 1,
                'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                'porcentaje' => $cuota['porcentaje'],
                'importe' => (string) $importe,
            ];
        }

        return $resultado;
    }
}
