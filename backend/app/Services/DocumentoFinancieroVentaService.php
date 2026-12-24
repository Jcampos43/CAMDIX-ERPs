<?php

namespace App\Services;

use App\Models\DevolucionVentaDetalle;
use App\Models\DocumentoFinancieroVenta;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\PedidoVenta;
use App\Models\PedidoVentaDetalle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentoFinancieroVentaService
{
    private const COMPONENTES = [
        'subtotal',
        'descuento',
        'descuento_documento',
        'base_imponible',
        'impuesto',
        'total',
    ];

    public function __construct(private readonly NumeracionDocumentoVentaService $numeracion) {}

    /**
     * Confirma un documento comercial expresamente no fiscal y crea su obligación CxC
     * y vencimientos en la misma transacción. Solo factura cantidades ya despachadas
     * o servicios ya atendidos. Requiere una clave idempotente estable por solicitud.
     *
     * @param  array<string, mixed>  $datos
     */
    public function emitir(Empresa $empresa, User $usuario, int $pedidoId, array $datos): DocumentoFinancieroVenta
    {
        $solicitud = $this->normalizarSolicitud($pedidoId, $datos);

        return DB::transaction(function () use ($empresa, $usuario, $pedidoId, $solicitud): DocumentoFinancieroVenta {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($empresaBloqueada->activo, 409, 'La empresa no admite operaciones financieras.');
            $this->validarMembresiaActiva($empresaBloqueada, $usuario);

            $existente = $empresaBloqueada->documentosFinancierosVenta()
                ->where('idempotency_key', $solicitud['idempotency_key'])
                ->first();

            if ($existente !== null) {
                if (! hash_equals((string) $existente->solicitud_hash, $solicitud['solicitud_hash'])) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'La clave ya fue utilizada con datos diferentes.',
                    ]);
                }

                return $this->cargarDocumento($empresaBloqueada, (int) $existente->getKey());
            }

            $pedido = $empresaBloqueada->pedidosVenta()
                ->whereKey($pedidoId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($pedido->estado, [
                PedidoVenta::ESTADO_APROBADO,
                PedidoVenta::ESTADO_DESPACHO_PARCIAL,
                PedidoVenta::ESTADO_DESPACHADO,
            ], true)) {
                throw ValidationException::withMessages([
                    'pedido' => 'Solo se puede facturar un pedido aprobado que tenga entregas registradas.',
                ]);
            }

            $lineasSolicitadas = $solicitud['detalles'];
            $ids = array_column($lineasSolicitadas, 'pedido_venta_detalle_id');
            $detallesPedido = $pedido->detalles()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (PedidoVentaDetalle $detalle): int => (int) $detalle->getKey());

            if ($detallesPedido->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'detalles' => 'Una o más líneas no pertenecen al pedido de la empresa activa.',
                ]);
            }

            $detallesCalculados = [];
            foreach ($lineasSolicitadas as $lineaSolicitada) {
                $detallePedido = $detallesPedido->get($lineaSolicitada['pedido_venta_detalle_id']);
                $cantidad = BigDecimal::of($lineaSolicitada['cantidad'])->toScale(6, RoundingMode::Unnecessary);
                $cantidadOrdenada = BigDecimal::of((string) $detallePedido->cantidad)
                    ->minus((string) $detallePedido->cantidad_bonificada)
                    ->toScale(6, RoundingMode::Unnecessary);
                $cantidadEntregada = BigDecimal::of((string) ($detallePedido->tipo_producto === 'servicio'
                    ? $detallePedido->cantidad_cobrable_atendida
                    : $detallePedido->cantidad_cobrable_despachada))->toScale(6, RoundingMode::Unnecessary);
                if ($detallePedido->tipo_producto === 'producto') {
                    $cantidadEntregada = BigDecimal::max(
                        BigDecimal::zero()->toScale(6),
                        $cantidadEntregada->minus($this->cantidadDevueltaVigente($empresaBloqueada, (int) $detallePedido->getKey()))->toScale(6),
                    );
                }

                if (! $cantidad->isGreaterThan('0')) {
                    throw ValidationException::withMessages([
                        'detalles' => 'Las cantidades facturadas deben ser mayores que cero.',
                    ]);
                }

                $anteriores = $this->importesFacturados($empresaBloqueada, (int) $detallePedido->getKey());
                $cantidadPendienteFacturar = $cantidadEntregada->minus($anteriores['cantidad'])->toScale(6);
                if ($cantidad->isGreaterThan($cantidadPendienteFacturar)) {
                    throw ValidationException::withMessages([
                        'detalles' => 'La cantidad solicitada supera las cantidades netas entregadas o atendidas que aún no se han facturado.',
                    ]);
                }

                $restantePedido = $cantidadOrdenada->minus($anteriores['cantidad'])->toScale(6);
                $esUltimaCantidad = $cantidad->isEqualTo($restantePedido)
                    && $cantidadEntregada->isGreaterThanOrEqualTo($cantidadOrdenada);
                $importes = [];
                foreach (self::COMPONENTES as $componente) {
                    $columnaOrigen = match ($componente) {
                        'subtotal' => 'subtotal',
                        'descuento' => 'descuento',
                        'descuento_documento' => 'descuento_documento',
                        'base_imponible' => 'base_imponible',
                        'impuesto' => 'impuesto',
                        'total' => 'total',
                    };
                    $importeOrigen = BigDecimal::of((string) $detallePedido->{$columnaOrigen})->toScale(2, RoundingMode::HalfUp);
                    $importeRestante = $importeOrigen->minus($anteriores[$componente])->toScale(2, RoundingMode::HalfUp);

                    if ($esUltimaCantidad) {
                        $importe = $importeRestante;
                    } else {
                        $importe = $importeOrigen
                            ->multipliedBy($cantidad)
                            ->dividedBy($cantidadOrdenada, 2, RoundingMode::HalfUp)
                            ->toScale(2, RoundingMode::HalfUp);
                        $importe = BigDecimal::min($importe, $importeRestante);
                    }

                    if ($importe->isNegative()) {
                        throw ValidationException::withMessages([
                            'detalles' => 'La suma facturada supera el importe del pedido.',
                        ]);
                    }
                    $importes[$componente] = $importe;
                }

                if (! $esUltimaCantidad) {
                    $importes['base_imponible'] = $importes['subtotal']
                        ->minus($importes['descuento'])
                        ->minus($importes['descuento_documento'])
                        ->toScale(2, RoundingMode::HalfUp);
                    $importes['total'] = $importes['base_imponible']
                        ->plus($importes['impuesto'])
                        ->toScale(2, RoundingMode::HalfUp);

                    $totalRestante = BigDecimal::of((string) $detallePedido->total)
                        ->toScale(2, RoundingMode::HalfUp)
                        ->minus($anteriores['total'])
                        ->toScale(2, RoundingMode::HalfUp);
                    if ($importes['base_imponible']->isNegative() || $importes['total']->isGreaterThan($totalRestante)) {
                        throw ValidationException::withMessages([
                            'detalles' => 'El prorrateo del detalle no puede superar el saldo monetario pendiente del pedido.',
                        ]);
                    }
                }

                $detallesCalculados[] = [
                    'detalle_pedido' => $detallePedido,
                    'cantidad' => (string) $cantidad,
                    'importes' => $importes,
                ];
            }

            $totales = array_fill_keys(self::COMPONENTES, BigDecimal::zero()->toScale(2));
            foreach ($detallesCalculados as $detalleCalculado) {
                foreach (self::COMPONENTES as $componente) {
                    $totales[$componente] = $totales[$componente]
                        ->plus($detalleCalculado['importes'][$componente])
                        ->toScale(2, RoundingMode::HalfUp);
                }
            }

            if (! $totales['total']->isGreaterThan('0')) {
                throw ValidationException::withMessages(['detalles' => 'El documento debe tener un total mayor que cero.']);
            }

            $numeracion = $this->numeracion->reservar($empresaBloqueada, 'documento_financiero_venta');
            $tipoCambio = BigDecimal::of((string) ($pedido->tipo_cambio ?? '1'))->toScale(10, RoundingMode::HalfUp);
            if (! $tipoCambio->isGreaterThan('0')) {
                throw ValidationException::withMessages(['tipo_cambio' => 'El tipo de cambio del pedido no es válido.']);
            }

            $receptor = $empresaBloqueada->terceros()
                ->withTrashed()
                ->whereKey($pedido->tercero_id)
                ->lockForUpdate()
                ->firstOrFail();

            $documento = $empresaBloqueada->documentosFinancierosVenta()->create([
                'pedido_venta_id' => $pedido->getKey(),
                'tercero_id' => $pedido->tercero_id,
                'emisor_tipo_documento' => $empresaBloqueada->tipo_documento,
                'emisor_numero_documento' => $empresaBloqueada->numero_documento,
                'emisor_razon_social' => $empresaBloqueada->razon_social,
                'emisor_direccion' => $empresaBloqueada->direccion,
                'receptor_tipo_documento' => $receptor->tipo_documento,
                'receptor_numero_documento' => $receptor->numero_documento,
                'receptor_razon_social' => $receptor->razon_social,
                'receptor_direccion' => $receptor->direccion,
                'serie_documento_id' => $numeracion['serie_documento_id'],
                'correlativo' => $numeracion['correlativo'],
                'usuario_confirma_id' => $usuario->getKey(),
                'naturaleza' => 'comercial_no_fiscal',
                'numero' => $numeracion['numero'],
                'fecha' => $solicitud['fecha'],
                'condicion_pago' => $solicitud['condicion_pago'],
                'moneda' => $pedido->moneda,
                'tipo_cambio' => (string) $tipoCambio,
                'subtotal' => (string) $totales['subtotal'],
                'total_descuento' => (string) $totales['descuento']->plus($totales['descuento_documento'])->toScale(2),
                'base_imponible' => (string) $totales['base_imponible'],
                'total_impuesto' => (string) $totales['impuesto'],
                'total' => (string) $totales['total'],
                'idempotency_key' => $solicitud['idempotency_key'],
                'solicitud_hash' => $solicitud['solicitud_hash'],
                'confirmado_at' => now(),
            ]);

            foreach ($detallesCalculados as $detalleCalculado) {
                /** @var PedidoVentaDetalle $origen */
                $origen = $detalleCalculado['detalle_pedido'];
                $detalleDocumento = $documento->detalles()->make([
                    'pedido_venta_detalle_id' => $origen->getKey(),
                    'codigo_producto' => $origen->codigo_producto,
                    'nombre_producto' => $origen->nombre_producto,
                    'simbolo_unidad' => $origen->simbolo_unidad,
                    'codigo_unidad_sunat' => $origen->codigo_unidad_sunat,
                    'cantidad' => $detalleCalculado['cantidad'],
                    'precio_unitario' => $origen->precio_unitario,
                    'subtotal' => (string) $detalleCalculado['importes']['subtotal'],
                    'descuento' => (string) $detalleCalculado['importes']['descuento'],
                    'descuento_documento' => (string) $detalleCalculado['importes']['descuento_documento'],
                    'base_imponible' => (string) $detalleCalculado['importes']['base_imponible'],
                    'tipo_afectacion_tributaria' => $origen->tipo_afectacion_tributaria,
                    'nombre_afectacion_tributaria' => $origen->nombre_afectacion_tributaria,
                    'porcentaje_impuesto' => $origen->porcentaje_impuesto,
                    'impuesto' => (string) $detalleCalculado['importes']['impuesto'],
                    'total' => (string) $detalleCalculado['importes']['total'],
                ]);
                $detalleDocumento->forceFill(['empresa_id' => $empresaBloqueada->getKey()])->save();
            }

            $totalBase = $totales['total']->multipliedBy($tipoCambio)->toScale(2, RoundingMode::HalfUp);
            $cuenta = $empresaBloqueada->cuentasPorCobrar()->create([
                'documento_financiero_venta_id' => $documento->getKey(),
                'tercero_id' => $pedido->tercero_id,
                'fecha_emision' => $solicitud['fecha'],
                'moneda' => $pedido->moneda,
                'tipo_cambio' => (string) $tipoCambio,
                'importe_total' => (string) $totales['total'],
                'importe_total_moneda_base' => (string) $totalBase,
            ]);

            $this->crearVencimientos(
                $empresaBloqueada,
                $cuenta->getKey(),
                $solicitud['condicion_pago'],
                $solicitud['fecha'],
                $solicitud['cuotas'],
                $totales['total'],
                $totalBase,
                $tipoCambio,
            );

            $documentoCargado = $this->cargarDocumento($empresaBloqueada, (int) $documento->getKey());
            $documentoCargado->wasRecentlyCreated = true;

            return $documentoCargado;
        });
    }

    private function validarMembresiaActiva(Empresa $empresa, User $usuario): void
    {
        $membresia = EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())
            ->lockForUpdate()
            ->first();

        abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');
    }

    /** @return array<string, mixed> */
    private function normalizarSolicitud(int $pedidoId, array $datos): array
    {
        $detalles = collect($datos['detalles'] ?? [])
            ->map(fn (array $linea): array => [
                'pedido_venta_detalle_id' => (int) $linea['pedido_venta_detalle_id'],
                'cantidad' => (string) BigDecimal::of((string) $linea['cantidad'])->toScale(6, RoundingMode::HalfUp),
            ])
            ->sortBy('pedido_venta_detalle_id')
            ->values()
            ->all();

        $ids = array_column($detalles, 'pedido_venta_detalle_id');
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['detalles' => 'No repita líneas del pedido en el documento.']);
        }

        $cuotas = collect($datos['cuotas'] ?? [])
            ->map(fn (array $cuota): array => [
                'fecha_vencimiento' => (string) $cuota['fecha_vencimiento'],
                'porcentaje' => (string) BigDecimal::of((string) $cuota['porcentaje'])->toScale(4, RoundingMode::HalfUp),
            ])
            ->values()
            ->all();

        $base = [
            'pedido_venta_id' => $pedidoId,
            'fecha' => (string) $datos['fecha'],
            'condicion_pago' => (string) $datos['condicion_pago'],
            'detalles' => $detalles,
            'cuotas' => $cuotas,
        ];

        return $base + [
            'idempotency_key' => (string) $datos['idempotency_key'],
            'solicitud_hash' => hash('sha256', json_encode($base, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ];
    }

    /** @return array{cantidad: BigDecimal, subtotal: BigDecimal, descuento: BigDecimal, descuento_documento: BigDecimal, base_imponible: BigDecimal, impuesto: BigDecimal, total: BigDecimal} */
    private function importesFacturados(Empresa $empresa, int $pedidoDetalleId): array
    {
        $resultado = ['cantidad' => BigDecimal::zero()->toScale(6)];
        foreach (self::COMPONENTES as $componente) {
            $resultado[$componente] = BigDecimal::zero()->toScale(2);
        }

        $detalles = $empresa->documentosFinancierosVenta()
            ->whereHas('detalles', fn ($consulta) => $consulta->where('pedido_venta_detalle_id', $pedidoDetalleId))
            ->with(['detalles' => fn ($consulta) => $consulta->where('pedido_venta_detalle_id', $pedidoDetalleId)])
            ->get()
            ->pluck('detalles')
            ->flatten();

        foreach ($detalles as $detalle) {
            $resultado['cantidad'] = $resultado['cantidad']->plus((string) $detalle->cantidad)->toScale(6);
            foreach (self::COMPONENTES as $componente) {
                $columna = $componente === 'descuento' ? 'descuento' : $componente;
                $resultado[$componente] = $resultado[$componente]
                    ->plus((string) $detalle->{$columna})
                    ->toScale(2);
            }
        }

        return $resultado;
    }

    private function cantidadDevueltaVigente(Empresa $empresa, int $pedidoDetalleId): BigDecimal
    {
        $cantidad = DevolucionVentaDetalle::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereHas('detalleDespacho', fn ($consulta) => $consulta->where('pedido_venta_detalle_id', $pedidoDetalleId))
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->sum(DB::raw('cantidad - cantidad_bonificada'));

        return BigDecimal::of((string) $cantidad)->toScale(6, RoundingMode::Unnecessary);
    }

    /** @param list<array{fecha_vencimiento: string, porcentaje: string}> $cuotas */
    private function crearVencimientos(
        Empresa $empresa,
        int $cuentaId,
        string $condicion,
        string $fechaDocumento,
        array $cuotas,
        BigDecimal $total,
        BigDecimal $totalBase,
        BigDecimal $tipoCambio,
    ): void {
        if ($condicion === 'contado') {
            if ($cuotas !== []) {
                throw ValidationException::withMessages(['cuotas' => 'Una venta al contado no admite cuotas enviadas por separado.']);
            }
            $cuotas = [['fecha_vencimiento' => $fechaDocumento, 'porcentaje' => '100.0000']];
        } elseif ($condicion !== 'credito') {
            throw ValidationException::withMessages(['condicion_pago' => 'La condición de pago debe ser contado o crédito.']);
        } elseif ($cuotas === [] || count($cuotas) > 60) {
            throw ValidationException::withMessages(['cuotas' => 'El crédito requiere entre una y sesenta cuotas.']);
        }

        $sumaPorcentaje = BigDecimal::zero()->toScale(4);
        $fechaAnterior = null;
        foreach ($cuotas as $indice => $vencimiento) {
            $fecha = $vencimiento['fecha_vencimiento'];
            $porcentaje = BigDecimal::of($vencimiento['porcentaje'])->toScale(4, RoundingMode::HalfUp);
            if ($condicion === 'credito' && $fecha <= $fechaDocumento) {
                throw ValidationException::withMessages(["cuotas.{$indice}.fecha_vencimiento" => 'Cada vencimiento de crédito debe ser posterior a la fecha del documento.']);
            }
            if ($fechaAnterior !== null && $fecha <= $fechaAnterior) {
                throw ValidationException::withMessages(['cuotas' => 'Los vencimientos deben ser únicos y estar ordenados cronológicamente.']);
            }
            if (! $porcentaje->isGreaterThan('0') || $porcentaje->isGreaterThan('100')) {
                throw ValidationException::withMessages(["cuotas.{$indice}.porcentaje" => 'El porcentaje debe ser mayor que cero y no superar 100.']);
            }
            $sumaPorcentaje = $sumaPorcentaje->plus($porcentaje)->toScale(4);
            $fechaAnterior = $fecha;
        }

        if (! $sumaPorcentaje->isEqualTo('100.0000')) {
            throw ValidationException::withMessages(['cuotas' => 'La suma de los porcentajes de vencimiento debe ser 100.']);
        }

        $pendiente = $total->toScale(2);
        $pendienteBase = $totalBase->toScale(2);
        $ultima = count($cuotas) - 1;
        foreach ($cuotas as $indice => $vencimiento) {
            if ($indice === $ultima) {
                $importe = $pendiente;
                $importeBase = $pendienteBase;
            } else {
                $importe = $total
                    ->multipliedBy($vencimiento['porcentaje'])
                    ->dividedBy('100', 10, RoundingMode::HalfUp)
                    ->toScale(2, RoundingMode::HalfUp);
                $importe = BigDecimal::min($importe, $pendiente);
                $importeBase = $importe->multipliedBy($tipoCambio)->toScale(2, RoundingMode::HalfUp);
                $importeBase = BigDecimal::min($importeBase, $pendienteBase);
            }

            $registro = $empresa->cuentasPorCobrar()->findOrFail($cuentaId)->cuotas()->make([
                'numero' => $indice + 1,
                'fecha_vencimiento' => $vencimiento['fecha_vencimiento'],
                'porcentaje' => $vencimiento['porcentaje'],
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
            ]);
            $registro->forceFill(['empresa_id' => $empresa->getKey()])->save();
            $pendiente = $pendiente->minus($importe)->toScale(2);
            $pendienteBase = $pendienteBase->minus($importeBase)->toScale(2);
        }
    }

    private function cargarDocumento(Empresa $empresa, int $documentoId): DocumentoFinancieroVenta
    {
        return $empresa->documentosFinancierosVenta()
            ->with(['cliente', 'pedido', 'serieDocumento', 'usuarioConfirma', 'detalles', 'cuentaPorCobrar.cuotas'])
            ->whereKey($documentoId)
            ->firstOrFail();
    }
}
