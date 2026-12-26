<?php

namespace App\Services;

use App\Models\AnulacionFacturaProveedor;
use App\Models\CuentaPorPagar;
use App\Models\CuentaPorPagarCuota;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\FacturaProveedor;
use App\Models\FacturaProveedorCuota;
use App\Models\FacturaProveedorDetalle;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompraDetalle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacturaProveedorService
{
    private const MAX_DETALLES = 200;

    private const MAX_CUOTAS = 60;

    /** @param array<string, mixed> $datos */
    public function crearBorrador(Empresa $empresa, User $usuario, array $datos): FacturaProveedor
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): FacturaProveedor {
            $datos = $this->validarDatos($datos, $empresaBloqueada);
            $ordenes = $this->buscarOrdenes($empresaBloqueada, $datos);
            $orden = $ordenes->firstWhere('id', (int) $datos['orden_compra_id']);
            $this->validarProveedorOrdenes($ordenes, (int) $datos['proveedor_id']);
            $this->validarTipoCambio($empresaBloqueada, $orden->moneda, $datos);
            $this->validarComprobanteUnico($empresaBloqueada, $datos);

            $factura = new FacturaProveedor;
            $factura->forceFill($this->datosEncabezado($datos, $usuario, FacturaProveedor::ESTADO_BORRADOR));
            $factura->empresa_id = $empresaBloqueada->getKey();
            $factura->total = $datos['total'];
            $factura->total_moneda_base = '0.00';
            $factura->save();

            $totales = $this->sincronizarDetalles($empresaBloqueada, $ordenes->modelKeys(), $factura, $datos);
            $this->validarTotalExacto($datos['total'], $totales['total']);
            $factura->forceFill([
                'total' => $totales['total'],
                'total_moneda_base' => $totales['total_moneda_base'],
            ])->save();
            $this->sincronizarCuotasBorrador($factura, $datos, $totales);

            return $factura->load(['proveedor', 'ordenCompra', 'detalles.recepcion.ordenCompra', 'cuotas']);
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizarBorrador(Empresa $empresa, User $usuario, int $facturaId, array $datos): FacturaProveedor
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($facturaId, $datos): FacturaProveedor {
            $factura = FacturaProveedor::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($facturaId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($factura->estado === FacturaProveedor::ESTADO_BORRADOR, 409, 'Solo se pueden modificar facturas en borrador.');

            $datos = $this->validarDatos($datos, $empresaBloqueada);
            $ordenes = $this->buscarOrdenes($empresaBloqueada, $datos);
            $orden = $ordenes->firstWhere('id', (int) $datos['orden_compra_id']);
            $this->validarProveedorOrdenes($ordenes, (int) $datos['proveedor_id']);
            $this->validarTipoCambio($empresaBloqueada, $orden->moneda, $datos);
            $this->validarComprobanteUnico($empresaBloqueada, $datos, $facturaId);

            $factura->forceFill($this->datosEncabezado($datos, $factura->usuarioRegistra, FacturaProveedor::ESTADO_BORRADOR));
            $factura->total = $datos['total'];
            $factura->total_moneda_base = '0.00';
            $factura->save();
            $factura->detalles()->delete();
            $factura->cuotas()->delete();

            $totales = $this->sincronizarDetalles($empresaBloqueada, $ordenes->modelKeys(), $factura, $datos);
            $this->validarTotalExacto($datos['total'], $totales['total']);
            $factura->forceFill([
                'total' => $totales['total'],
                'total_moneda_base' => $totales['total_moneda_base'],
            ])->save();
            $this->sincronizarCuotasBorrador($factura, $datos, $totales);

            return $factura->load(['proveedor', 'ordenCompra', 'detalles.recepcion.ordenCompra', 'cuotas']);
        });
    }

    public function confirmar(Empresa $empresa, User $usuario, int $facturaId): CuentaPorPagar
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $facturaId): CuentaPorPagar {
            $factura = FacturaProveedor::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($facturaId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($factura->estado === FacturaProveedor::ESTADO_CONFIRMADA) {
                $cuentaExistente = $factura->cuentaPorPagar()->lockForUpdate()->first();
                if ($cuentaExistente !== null) {
                    return $cuentaExistente->load('cuotas');
                }
            } else {
                abort_unless($factura->estado === FacturaProveedor::ESTADO_BORRADOR, 409, 'La factura no se encuentra en un estado confirmable.');
            }

            $lineas = $factura->detalles()->orderBy('id')->get();
            abort_if($lineas->isEmpty(), 409, 'La factura requiere al menos una línea vinculada a una recepción.');

            $idsOrdenesDeLineas = DB::table('recepciones_compra')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereIn('id', $lineas->pluck('recepcion_compra_id')->unique())
                ->orderBy('orden_compra_id')
                ->pluck('orden_compra_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
            $datosOrdenes = [
                'orden_compra_id' => (int) $factura->orden_compra_id,
                'ordenes_compra_ids' => $idsOrdenesDeLineas,
            ];
            $ordenes = $this->buscarOrdenes($empresaBloqueada, $datosOrdenes);
            $this->validarProveedorOrdenes($ordenes, (int) $factura->proveedor_id);
            $datosTipoCambio = [
                'moneda' => $factura->moneda,
                'tipo_cambio' => (string) $factura->tipo_cambio,
            ];
            $this->validarTipoCambio($empresaBloqueada, $ordenes->first()->moneda, $datosTipoCambio);

            $datosLineas = $lineas->map(fn ($linea): array => [
                'recepcion_compra_id' => (int) $linea->recepcion_compra_id,
                'compra_detalle_id' => (int) $linea->compra_detalle_id,
                'cantidad' => (string) $linea->cantidad,
                'importe' => (string) $linea->importe,
            ])->all();
            $datos = [
                'moneda' => $factura->moneda,
                'tipo_cambio' => (string) $factura->tipo_cambio,
                'detalles' => $datosLineas,
            ];
            $datos['orden_compra_id'] = (int) $factura->orden_compra_id;
            $datos['ordenes_compra_ids'] = $idsOrdenesDeLineas;
            $totales = $this->validarCapacidadDeRecepciones($empresaBloqueada, $ordenes->modelKeys(), $datos, (int) $factura->getKey());
            $this->validarTotalExacto((string) $factura->total, $totales['total']);
            $cuotasFactura = $factura->cuotas()->orderBy('numero')->get();
            $this->validarCronogramaPersistido($factura, $cuotasFactura, $totales);

            if ($factura->estado !== FacturaProveedor::ESTADO_CONFIRMADA) {
                $proveedor = $empresaBloqueada->terceros()
                    ->withTrashed()
                    ->whereKey($factura->proveedor_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $factura->forceFill([
                    'usuario_confirma_id' => $usuario->getKey(),
                    'estado' => FacturaProveedor::ESTADO_CONFIRMADA,
                    'confirmada_at' => now(),
                    'total' => $totales['total'],
                    'total_moneda_base' => $totales['total_moneda_base'],
                    'proveedor_tipo_documento' => $proveedor->tipo_documento,
                    'proveedor_numero_documento' => $proveedor->numero_documento,
                    'proveedor_razon_social' => $proveedor->razon_social,
                    'proveedor_direccion' => $proveedor->direccion,
                ])->save();
            }

            $cuenta = $factura->cuentaPorPagar()->lockForUpdate()->first();
            if ($cuenta === null) {
                $cuenta = new CuentaPorPagar;
                $cuenta->forceFill([
                    'empresa_id' => $empresaBloqueada->getKey(),
                    'factura_proveedor_id' => $factura->getKey(),
                    'proveedor_id' => $factura->proveedor_id,
                    'moneda' => $factura->moneda,
                    'tipo_cambio' => $factura->tipo_cambio,
                    'total' => $totales['total'],
                    'total_moneda_base' => $totales['total_moneda_base'],
                    'reconocida_at' => $factura->confirmada_at,
                ])->save();

                foreach ($cuotasFactura as $cuotaFactura) {
                    $cuotaCuenta = new CuentaPorPagarCuota;
                    $cuotaCuenta->forceFill([
                        'empresa_id' => $empresaBloqueada->getKey(),
                        'cuenta_por_pagar_id' => $cuenta->getKey(),
                        'numero' => $cuotaFactura->numero,
                        'fecha_vencimiento' => $cuotaFactura->fecha_vencimiento,
                        'porcentaje' => $cuotaFactura->porcentaje,
                        'importe' => $cuotaFactura->importe,
                        'importe_moneda_base' => $cuotaFactura->importe_moneda_base,
                    ])->save();
                }
            }

            return $cuenta->load('cuotas');
        });
    }

    /**
     * Anula un borrador sin crear deuda ni borrar sus líneas; la huella y el evento
     * append-only permiten reintentar la misma solicitud con la misma clave.
     *
     * @return array{anulacion: AnulacionFacturaProveedor, repetida: bool}
     */
    public function anularBorrador(Empresa $empresa, User $usuario, int $facturaId, string $motivo, string $claveIdempotencia): array
    {
        $motivo = trim($motivo);
        $huella = hash('sha256', json_encode([
            'factura_proveedor_id' => $facturaId,
            'motivo' => $motivo,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $facturaId, $motivo, $claveIdempotencia, $huella): array {
            $factura = FacturaProveedor::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($facturaId)
                ->lockForUpdate()
                ->firstOrFail();

            $porClave = AnulacionFacturaProveedor::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->first();
            if ($porClave !== null) {
                abort_unless(
                    (int) $porClave->factura_proveedor_id === $facturaId && hash_equals($porClave->huella_solicitud, $huella),
                    409,
                    'La clave de idempotencia ya se utilizó con otra solicitud.'
                );

                return ['anulacion' => $porClave->load(['factura', 'usuario']), 'repetida' => true];
            }

            $existente = $factura->anulacion()->first();
            abort_if($existente !== null || $factura->estado === FacturaProveedor::ESTADO_ANULADA, 409, 'La factura ya fue anulada con otra solicitud.');
            abort_unless($factura->estado === FacturaProveedor::ESTADO_BORRADOR, 409, 'Solo se pueden anular facturas de proveedor en borrador.');

            $anulacion = new AnulacionFacturaProveedor;
            $anulacion->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'factura_proveedor_id' => $factura->getKey(),
                'usuario_id' => $usuario->getKey(),
                'motivo' => $motivo,
                'clave_idempotencia' => $claveIdempotencia,
                'huella_solicitud' => $huella,
            ])->save();

            $factura->forceFill(['estado' => FacturaProveedor::ESTADO_ANULADA])->save();

            return ['anulacion' => $anulacion->load(['factura', 'usuario']), 'repetida' => false];
        });
    }

    /** @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function validarDatos(array $datos, Empresa $empresa): array
    {
        foreach (['documento_tipo', 'documento_serie', 'documento_numero', 'moneda'] as $campo) {
            if (isset($datos[$campo]) && is_string($datos[$campo])) {
                $datos[$campo] = strtoupper((string) preg_replace('/\s+/', '', trim($datos[$campo])));
            }
        }

        $reglas = [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'usuario_registra_id' => ['prohibited'],
            'usuario_confirma_id' => ['prohibited'],
            'proveedor_id' => ['required', 'integer', 'min:1'],
            'orden_compra_id' => ['required', 'integer', 'min:1'],
            'ordenes_compra_ids' => ['sometimes', 'array', 'min:1', 'max:50'],
            'ordenes_compra_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'documento_tipo' => ['required', 'string', 'min:1', 'max:2', 'regex:/^[A-Z0-9]{1,2}$/'],
            'documento_serie' => ['required', 'string', 'min:1', 'max:20', 'regex:/^[A-Z0-9-]{1,20}$/'],
            'documento_numero' => ['required', 'string', 'min:1', 'max:30', 'regex:/^[A-Z0-9-]{1,30}$/'],
            'fecha_documento' => ['required', 'date_format:Y-m-d'],
            'moneda' => ['required', Rule::in(['PEN', 'USD'])],
            'tipo_cambio' => [Rule::requiredIf(($datos['moneda'] ?? null) !== $empresa->codigo_moneda), 'nullable', 'string', 'regex:/^\d{1,10}(?:\.\d{1,8})?$/'],
            'condicion_pago' => ['required', Rule::in(['contado', 'credito'])],
            'total' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'detalles' => ['required', 'array', 'min:1', 'max:'.self::MAX_DETALLES],
            'detalles.*.recepcion_compra_id' => ['required', 'integer', 'min:1'],
            'detalles.*.compra_detalle_id' => ['required', 'integer', 'min:1'],
            'detalles.*.cantidad' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,15})(?:\.\d{1,6})?$/'],
            'detalles.*.importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'cuotas' => ['nullable', 'array', 'max:'.self::MAX_CUOTAS],
            'cuotas.*.fecha_vencimiento' => ['required', 'date_format:Y-m-d'],
            'cuotas.*.porcentaje' => ['required', 'string', 'regex:/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/'],
        ];

        $validado = Validator::make($datos, $reglas)->validate();
        $validado['tipo_cambio'] = isset($validado['tipo_cambio']) && $validado['tipo_cambio'] !== ''
            ? (string) BigDecimal::of($validado['tipo_cambio'])->toScale(8, RoundingMode::HalfUp)
            : '1.00000000';
        $validado['total'] = (string) BigDecimal::of($validado['total'])->toScale(2, RoundingMode::Unnecessary);
        $validado['ordenes_compra_ids'] = array_values(array_unique(array_map(
            'intval',
            [...($validado['ordenes_compra_ids'] ?? []), (int) $validado['orden_compra_id']],
        )));

        return $validado;
    }

    /** @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function datosEncabezado(array $datos, User $usuario, string $estado): array
    {
        return [
            'proveedor_id' => $datos['proveedor_id'],
            'orden_compra_id' => $datos['orden_compra_id'],
            'usuario_registra_id' => $usuario->getKey(),
            'documento_tipo' => $datos['documento_tipo'],
            'documento_serie' => $datos['documento_serie'],
            'documento_numero' => $datos['documento_numero'],
            'fecha_documento' => $datos['fecha_documento'],
            'moneda' => $datos['moneda'],
            'tipo_cambio' => $datos['tipo_cambio'],
            'condicion_pago' => $datos['condicion_pago'],
            'estado' => $estado,
        ];
    }

    /** @param array<string, mixed> $datos
     * @return Collection<int, OrdenCompra>
     */
    private function buscarOrdenes(Empresa $empresa, array $datos): Collection
    {
        $ids = array_values(array_unique(array_map(
            'intval',
            [...($datos['ordenes_compra_ids'] ?? []), (int) $datos['orden_compra_id']],
        )));
        sort($ids, SORT_NUMERIC);
        $ordenes = $empresa->ordenesCompra()
            ->with('proveedor')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        abort_unless($ordenes->count() === count($ids), 404, 'Una o más órdenes no están disponibles en la empresa activa.');
        foreach ($ordenes as $orden) {
            abort_unless(
                in_array($orden->estado, [OrdenCompra::ESTADO_RECEPCION_PARCIAL, OrdenCompra::ESTADO_RECIBIDA], true),
                409,
                'Cada orden facturada debe tener recepciones registradas.'
            );
        }

        return $ordenes;
    }

    /** @param Collection<int, OrdenCompra> $ordenes */
    private function validarProveedorOrdenes(Collection $ordenes, int $proveedorId): void
    {
        $moneda = null;
        foreach ($ordenes as $orden) {
            abort_unless(
                (int) $orden->tercero_id === $proveedorId
                    && $orden->proveedor !== null
                    && $orden->proveedor->es_proveedor,
                404,
                'Proveedor u orden no disponible en la empresa activa.'
            );
            if ($moneda !== null && $orden->moneda !== $moneda) {
                throw ValidationException::withMessages([
                    'ordenes_compra_ids' => 'Una factura consolidada solo puede incluir órdenes con la misma moneda.',
                ]);
            }
            $moneda = $orden->moneda;
        }
    }

    /** @param array<string, mixed> $datos */
    private function validarTipoCambio(Empresa $empresa, string $monedaOrden, array &$datos): void
    {
        $tipoCambio = BigDecimal::of($datos['tipo_cambio']);
        if ($datos['moneda'] === $monedaOrden) {
            if (! $tipoCambio->isEqualTo('1')) {
                throw ValidationException::withMessages(['tipo_cambio' => 'La tasa debe ser 1 cuando la factura utiliza la moneda de la orden.']);
            }

            return;
        }

        if (! $tipoCambio->isGreaterThan('0')) {
            throw ValidationException::withMessages(['tipo_cambio' => 'Debe registrar una tasa histórica positiva para la moneda de la factura.']);
        }
    }

    /** @param array<string, mixed> $datos */
    private function validarComprobanteUnico(Empresa $empresa, array $datos, ?int $excluirId = null): void
    {
        $consulta = FacturaProveedor::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('proveedor_id', $datos['proveedor_id'])
            ->where('documento_tipo', $datos['documento_tipo'])
            ->where('documento_serie', $datos['documento_serie'])
            ->where('documento_numero', $datos['documento_numero']);

        if ($excluirId !== null) {
            $consulta->whereKeyNot($excluirId);
        }

        if ($consulta->exists()) {
            throw ValidationException::withMessages(['documento_numero' => 'El proveedor ya tiene registrada una factura con ese tipo, serie y número.']);
        }
    }

    /** @param array<string, mixed> $datos
     * @return array{total: string, total_moneda_base: string}
     */
    private function sincronizarDetalles(Empresa $empresa, array $ordenIds, FacturaProveedor $factura, array $datos): array
    {
        $lineas = $this->validarCapacidadDeRecepciones($empresa, $ordenIds, $datos);
        $ordenesConLineas = collect($lineas['lineas'])->pluck('orden_compra_id')->unique()->sort()->values()->all();
        $ordenesSolicitadas = collect($ordenIds)->unique()->sort()->values()->all();
        if ($ordenesConLineas !== $ordenesSolicitadas) {
            throw ValidationException::withMessages([
                'ordenes_compra_ids' => 'Cada orden seleccionada debe tener al menos una línea recibida incluida en la factura.',
            ]);
        }
        foreach ($lineas['lineas'] as $linea) {
            $detalle = new FacturaProveedorDetalle;
            $detalle->forceFill([
                'empresa_id' => $empresa->getKey(),
                'factura_proveedor_id' => $factura->getKey(),
                'recepcion_compra_id' => $linea['recepcion_compra_id'],
                'compra_detalle_id' => $linea['compra_detalle_id'],
                'cantidad' => $linea['cantidad'],
                'importe' => $linea['importe'],
                'importe_moneda_base' => $linea['importe_moneda_base'],
            ])->save();
        }

        return ['total' => $lineas['total'], 'total_moneda_base' => $lineas['total_moneda_base']];
    }

    /** @param array<string, mixed> $datos
     * @return array{lineas: list<array{orden_compra_id: int, recepcion_compra_id: int, compra_detalle_id: int, cantidad: string, importe: string, importe_moneda_base: string}>, total: string, total_moneda_base: string}
     */
    private function validarCapacidadDeRecepciones(Empresa $empresa, array $ordenIds, array $datos, ?int $excluirFacturaId = null): array
    {
        $lineas = [];
        $total = BigDecimal::zero()->toScale(2);
        $totalBase = BigDecimal::zero()->toScale(2);
        $duplicados = [];
        $tasa = BigDecimal::of($datos['tipo_cambio'])->toScale(8, RoundingMode::HalfUp);

        foreach ($datos['detalles'] as $indice => $solicitada) {
            $recepcionId = (int) $solicitada['recepcion_compra_id'];
            $compraDetalleId = (int) $solicitada['compra_detalle_id'];
            $llave = $recepcionId.':'.$compraDetalleId;
            if (isset($duplicados[$llave])) {
                throw ValidationException::withMessages(["detalles.{$indice}" => 'No repita una línea de recepción dentro de la misma factura.']);
            }
            $duplicados[$llave] = true;

            $recepcion = $empresa->recepcionesCompra()
                ->whereIn('orden_compra_id', $ordenIds)
                ->whereKey($recepcionId)
                ->with('ordenCompra')
                ->lockForUpdate()
                ->first();
            if ($recepcion === null) {
                throw ValidationException::withMessages(["detalles.{$indice}.recepcion_compra_id" => 'La recepción no pertenece a una de las órdenes y empresas activas.']);
            }

            $origen = RecepcionCompraDetalle::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('recepcion_compra_id', $recepcion->getKey())
                ->where('compra_detalle_id', $compraDetalleId)
                ->lockForUpdate()
                ->first();
            if ($origen === null) {
                throw ValidationException::withMessages(["detalles.{$indice}.compra_detalle_id" => 'La línea de compra no pertenece a la recepción seleccionada.']);
            }

            $cantidad = BigDecimal::of($solicitada['cantidad'])->toScale(6, RoundingMode::Unnecessary);
            $importe = BigDecimal::of($solicitada['importe'])->toScale(2, RoundingMode::Unnecessary);
            if (! $cantidad->isGreaterThan('0') || ! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(["detalles.{$indice}" => 'La cantidad y el importe facturados deben ser mayores que cero.']);
            }

            $importeBase = $importe->multipliedBy($tasa)->toScale(2, RoundingMode::HalfUp);
            $facturado = DB::table('factura_proveedor_detalles as linea')
                ->join('facturas_proveedor as factura', function ($join): void {
                    $join->on('factura.empresa_id', '=', 'linea.empresa_id')
                        ->on('factura.id', '=', 'linea.factura_proveedor_id');
                })
                ->where('linea.empresa_id', $empresa->getKey())
                ->where('linea.recepcion_compra_id', $recepcion->getKey())
                ->where('linea.compra_detalle_id', $compraDetalleId)
                ->where('factura.estado', FacturaProveedor::ESTADO_CONFIRMADA)
                ->when($excluirFacturaId !== null, fn ($consulta) => $consulta->where('factura.id', '!=', $excluirFacturaId))
                ->selectRaw('COALESCE(SUM(linea.cantidad), 0) AS cantidad, COALESCE(SUM(linea.importe_moneda_base), 0) AS importe')
                ->first();

            $cantidadOrigen = BigDecimal::of((string) $origen->cantidad)->toScale(6, RoundingMode::Unnecessary);
            $cantidadYaFacturada = BigDecimal::of((string) $facturado->cantidad)->toScale(6, RoundingMode::HalfUp);
            $cantidadPendiente = $cantidadOrigen->minus($cantidadYaFacturada)->toScale(6, RoundingMode::HalfUp);
            if ($cantidad->isGreaterThan($cantidadPendiente)) {
                throw ValidationException::withMessages(["detalles.{$indice}.cantidad" => 'La cantidad excede el saldo recibido pendiente de facturar.']);
            }

            $importeOrigenBase = BigDecimal::of((string) $origen->costo_total)->toScale(2, RoundingMode::HalfUp);
            $importeYaFacturado = BigDecimal::of((string) $facturado->importe)->toScale(2, RoundingMode::HalfUp);
            $importePendienteBase = $importeOrigenBase->minus($importeYaFacturado)->toScale(2, RoundingMode::HalfUp);
            if (! $importePendienteBase->isGreaterThan('0')) {
                throw ValidationException::withMessages(["detalles.{$indice}.importe" => 'La recepción ya tiene facturado todo su importe.']);
            }

            $maximoBase = $cantidad->isEqualTo($cantidadPendiente)
                ? $importePendienteBase
                : $importePendienteBase
                    ->multipliedBy($cantidad)
                    ->dividedBy($cantidadPendiente, 12, RoundingMode::HalfUp)
                    ->toScale(2, RoundingMode::HalfUp);
            if ($importeBase->isGreaterThan($maximoBase)) {
                throw ValidationException::withMessages(["detalles.{$indice}.importe" => 'El importe excede el valor pendiente de facturar de la recepción.']);
            }

            $lineas[] = [
                'orden_compra_id' => (int) $recepcion->orden_compra_id,
                'recepcion_compra_id' => $recepcion->getKey(),
                'compra_detalle_id' => $compraDetalleId,
                'cantidad' => (string) $cantidad,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
            ];
            $total = $total->plus($importe)->toScale(2, RoundingMode::HalfUp);
            $totalBase = $totalBase->plus($importeBase)->toScale(2, RoundingMode::HalfUp);
        }

        return [
            'lineas' => $lineas,
            'total' => (string) $total,
            'total_moneda_base' => (string) $totalBase,
        ];
    }

    private function validarTotalExacto(string $totalSolicitado, string $totalCalculado): void
    {
        if (! BigDecimal::of($totalSolicitado)->toScale(2, RoundingMode::Unnecessary)->isEqualTo($totalCalculado)) {
            throw ValidationException::withMessages(['total' => 'El total debe coincidir exactamente con la suma de los importes de sus líneas.']);
        }
    }

    /**
     * @param  Collection<int, FacturaProveedorCuota>  $cuotas
     * @param  array{total: string, total_moneda_base: string}  $totales
     */
    private function validarCronogramaPersistido(FacturaProveedor $factura, $cuotas, array $totales): void
    {
        if ($cuotas->isEmpty() || $cuotas->count() > self::MAX_CUOTAS) {
            throw ValidationException::withMessages(['cuotas' => 'La factura debe tener un cronograma de vencimientos válido.']);
        }

        $porcentajeTotal = BigDecimal::zero()->toScale(4);
        $importeTotal = BigDecimal::zero()->toScale(2);
        $importeBaseTotal = BigDecimal::zero()->toScale(2);
        $fechaAnterior = null;

        foreach ($cuotas as $indice => $cuota) {
            $fecha = $cuota->fecha_vencimiento->format('Y-m-d');
            if (($factura->condicion_pago === 'contado' && $fecha !== $factura->fecha_documento->format('Y-m-d'))
                || ($factura->condicion_pago === 'credito' && $fecha <= $factura->fecha_documento->format('Y-m-d'))
                || ($fechaAnterior !== null && $fecha <= $fechaAnterior)
                || (int) $cuota->numero !== $indice + 1) {
                throw ValidationException::withMessages(['cuotas' => 'El cronograma de vencimientos de la factura no es válido.']);
            }

            $porcentajeTotal = $porcentajeTotal->plus((string) $cuota->porcentaje)->toScale(4, RoundingMode::HalfUp);
            $importeTotal = $importeTotal->plus((string) $cuota->importe)->toScale(2, RoundingMode::HalfUp);
            $importeBaseTotal = $importeBaseTotal->plus((string) $cuota->importe_moneda_base)->toScale(2, RoundingMode::HalfUp);
            $fechaAnterior = $fecha;
        }

        if (! $porcentajeTotal->isEqualTo('100.0000')
            || ! $importeTotal->isEqualTo($totales['total'])
            || ! $importeBaseTotal->isEqualTo($totales['total_moneda_base'])
            || ($factura->condicion_pago === 'contado' && $cuotas->count() !== 1)) {
            throw ValidationException::withMessages(['cuotas' => 'Los vencimientos deben distribuir exactamente el total financiero de la factura.']);
        }
    }

    /** @param array<string, mixed> $datos
     * @param  array{total: string, total_moneda_base: string}  $totales
     */
    private function sincronizarCuotasBorrador(FacturaProveedor $factura, array $datos, array $totales): void
    {
        $solicitadas = $datos['cuotas'] ?? [];
        if ($datos['condicion_pago'] === 'contado') {
            if ($solicitadas !== []) {
                throw ValidationException::withMessages(['cuotas' => 'Una factura al contado genera un solo vencimiento en la fecha del documento.']);
            }
            $solicitadas = [[
                'fecha_vencimiento' => $datos['fecha_documento'],
                'porcentaje' => '100.0000',
            ]];
        }

        $normalizadas = $this->validarCronograma($solicitadas, $datos['condicion_pago'], $datos['fecha_documento']);
        $this->persistirCuotasFactura($factura, $normalizadas, $totales);
    }

    /** @param list<array<string, mixed>> $cuotas
     * @return list<array{fecha_vencimiento: string, porcentaje: string}>
     */
    private function validarCronograma(array $cuotas, string $condicionPago, string $fechaDocumento): array
    {
        if ($condicionPago === 'credito' && ($cuotas === [] || count($cuotas) > self::MAX_CUOTAS)) {
            throw ValidationException::withMessages(['cuotas' => 'El crédito requiere entre una y sesenta cuotas.']);
        }

        $normalizadas = [];
        $suma = BigDecimal::zero()->toScale(4);
        $fechaAnterior = null;
        foreach ($cuotas as $indice => $cuota) {
            $fecha = (string) $cuota['fecha_vencimiento'];
            if (($condicionPago === 'credito' && $fecha <= $fechaDocumento)
                || ($fechaAnterior !== null && $fecha <= $fechaAnterior)) {
                throw ValidationException::withMessages(["cuotas.{$indice}.fecha_vencimiento" => 'Los vencimientos deben ser posteriores a la factura, únicos y cronológicos.']);
            }

            $porcentaje = BigDecimal::of((string) $cuota['porcentaje'])->toScale(4, RoundingMode::Unnecessary);
            if (! $porcentaje->isGreaterThan('0') || $porcentaje->isGreaterThan('100')) {
                throw ValidationException::withMessages(["cuotas.{$indice}.porcentaje" => 'El porcentaje debe ser mayor que cero y no superar 100.']);
            }

            $normalizadas[] = [
                'fecha_vencimiento' => $fecha,
                'porcentaje' => (string) $porcentaje,
            ];
            $suma = $suma->plus($porcentaje)->toScale(4, RoundingMode::HalfUp);
            $fechaAnterior = $fecha;
        }

        if (! $suma->isEqualTo('100.0000')) {
            throw ValidationException::withMessages(['cuotas' => 'Los porcentajes del cronograma deben sumar exactamente 100%.']);
        }

        return $normalizadas;
    }

    /** @param list<array{fecha_vencimiento: string, porcentaje: string}> $cuotas
     * @param  array{total: string, total_moneda_base: string}  $totales
     */
    private function persistirCuotasFactura(FacturaProveedor $factura, array $cuotas, array $totales): void
    {
        $total = BigDecimal::of($totales['total'])->toScale(2, RoundingMode::Unnecessary);
        $totalBase = BigDecimal::of($totales['total_moneda_base'])->toScale(2, RoundingMode::Unnecessary);
        $pendiente = $total;
        $pendienteBase = $totalBase;
        $ultima = count($cuotas) - 1;

        foreach ($cuotas as $indice => $cuotaDatos) {
            if ($indice === $ultima) {
                $importe = $pendiente;
                $importeBase = $pendienteBase;
            } else {
                $porcentaje = BigDecimal::of($cuotaDatos['porcentaje']);
                $importe = $total->multipliedBy($porcentaje)->dividedBy('100', 8, RoundingMode::HalfUp)->toScale(2, RoundingMode::HalfUp);
                $importeBase = $totalBase->multipliedBy($porcentaje)->dividedBy('100', 8, RoundingMode::HalfUp)->toScale(2, RoundingMode::HalfUp);
                $importe = BigDecimal::min($importe, $pendiente);
                $importeBase = BigDecimal::min($importeBase, $pendienteBase);
            }

            $cuota = new FacturaProveedorCuota;
            $cuota->forceFill([
                'empresa_id' => $factura->empresa_id,
                'factura_proveedor_id' => $factura->getKey(),
                'numero' => $indice + 1,
                'fecha_vencimiento' => $cuotaDatos['fecha_vencimiento'],
                'porcentaje' => $cuotaDatos['porcentaje'],
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
            ])->save();
            $pendiente = $pendiente->minus($importe)->toScale(2, RoundingMode::HalfUp);
            $pendienteBase = $pendienteBase->minus($importeBase)->toScale(2, RoundingMode::HalfUp);
        }
    }

    /**
     * Serializa las escrituras de facturas y vencimientos de la empresa activa.
     *
     * @template T
     *
     * @param  Closure(Empresa): T  $operacion
     * @return T
     */
    private function transaccionDeEmpresa(Empresa $empresa, User $usuario, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite cambios financieros.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($empresaBloqueada);
        });
    }
}
