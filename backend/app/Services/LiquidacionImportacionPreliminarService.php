<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\GastoImportacionPreliminar;
use App\Models\LiquidacionImportacionPreliminar;
use App\Models\RecepcionCompra;
use App\Models\SeguimientoImportacion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class LiquidacionImportacionPreliminarService
{
    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function listar(Empresa $empresa, int $embarqueId, int $porPagina = 20): LengthAwarePaginator
    {
        $this->embarque($empresa, $embarqueId);

        return LiquidacionImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->with('usuario:id,name')
            ->orderByDesc('version')
            ->paginate($porPagina)
            ->through(fn (LiquidacionImportacionPreliminar $liquidacion): array => $this->representar($liquidacion));
    }

    /** @return array{liquidacion:LiquidacionImportacionPreliminar,creada:bool} */
    public function simular(Empresa $empresa, User $usuario, int $embarqueId, string $claveIdempotencia): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $embarqueId, $claveIdempotencia): array {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $embarque = $this->embarque($empresaBloqueada, $embarqueId, true);
            $snapshot = $this->construirSnapshot($empresaBloqueada, $embarque);
            $hash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $existente = LiquidacionImportacionPreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->solicitud_hash, $hash), 409, 'La clave de idempotencia ya se utilizó con otra versión de las fuentes.');

                return ['liquidacion' => $this->cargar($empresaBloqueada, $embarque, $existente), 'creada' => false];
            }

            $version = (int) LiquidacionImportacionPreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey())
                ->max('version') + 1;

            $liquidacion = LiquidacionImportacionPreliminar::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'seguimiento_importacion_id' => $embarque->getKey(),
                'usuario_id' => $usuario->getKey(),
                'version' => $version,
                'clave_idempotencia' => $claveIdempotencia,
                'solicitud_hash' => $hash,
                'estado' => $snapshot['estado'],
                'snapshot' => $snapshot,
            ]);

            return ['liquidacion' => $this->cargar($empresaBloqueada, $embarque, $liquidacion), 'creada' => true];
        }, 3);
    }

    public function buscar(Empresa $empresa, int $embarqueId, int $liquidacionId): LiquidacionImportacionPreliminar
    {
        $this->embarque($empresa, $embarqueId);

        return LiquidacionImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->whereKey($liquidacionId)
            ->with('usuario:id,name')
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    public function representar(LiquidacionImportacionPreliminar $liquidacion): array
    {
        return [
            'id' => (int) $liquidacion->getKey(),
            'seguimiento_importacion_id' => (int) $liquidacion->seguimiento_importacion_id,
            'version' => (int) $liquidacion->version,
            'estado' => $liquidacion->estado,
            'usuario' => $liquidacion->usuario === null ? null : [
                'id' => (int) $liquidacion->usuario->getKey(),
                'name' => $liquidacion->usuario->name,
            ],
            'creado_en' => $liquidacion->created_at?->toISOString(),
            'simulacion' => $liquidacion->snapshot,
            'contabilizacion_definitiva_habilitada' => false,
            'capitalizacion_inventario_habilitada' => false,
            'cuenta_por_pagar_creada' => false,
            'asiento_generado' => false,
        ];
    }

    /** @return array<string, mixed> */
    private function construirSnapshot(Empresa $empresa, SeguimientoImportacion $embarque): array
    {
        $recepciones = RecepcionCompra::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', DB::table('seguimiento_importacion_recepciones')
                ->select('recepcion_compra_id')
                ->where('empresa_id', $empresa->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey()))
            ->with(['detalles.detalleCompra.ordenCompra', 'detalles.devoluciones'])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $lineas = [];
        $recepcionesConDevolucion = [];
        foreach ($recepciones as $recepcion) {
            foreach ($recepcion->detalles as $detalle) {
                $detalleCompra = $detalle->detalleCompra;
                $lineaKey = $this->claveLinea((int) $recepcion->getKey(), (int) $detalle->compra_detalle_id);
                $lineas[$lineaKey] = [
                    'recepcion_compra_id' => (int) $recepcion->getKey(),
                    'numero_recepcion' => (string) $recepcion->numero,
                    'compra_detalle_id' => (int) $detalle->compra_detalle_id,
                    'producto_id' => $detalleCompra === null ? null : (int) $detalleCompra->producto_id,
                    'codigo_producto' => $detalleCompra?->codigo_producto,
                    'producto' => $detalleCompra?->nombre_producto,
                    'unidad_medida' => $detalleCompra?->simbolo_unidad,
                    'cantidad_recibida' => (string) $detalle->cantidad,
                    'costo_unitario_recibido' => (string) $detalle->costo_unitario,
                    'costo_recibido' => (string) $detalle->costo_total,
                    'moneda_costo_recibido' => $detalleCompra?->ordenCompra?->moneda,
                    'cantidad_devoluciones' => $detalle->devoluciones->count(),
                    'costos_referenciales_por_moneda' => [],
                ];
                if ($detalle->devoluciones->isNotEmpty()) {
                    $recepcionesConDevolucion[(int) $recepcion->getKey()] = (string) $recepcion->numero;
                }
            }
        }

        $gastos = GastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarque->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $gastosSnapshot = [];
        $gastosPorId = [];
        foreach ($gastos as $gasto) {
            $gastosPorId[(int) $gasto->getKey()] = count($gastosSnapshot);
            $gastosSnapshot[] = [
                'gasto_importacion_preliminar_id' => (int) $gasto->getKey(),
                'concepto' => $gasto->concepto,
                'referencia_documental' => $gasto->referencia_documental,
                'fecha_referencia' => $gasto->fecha_referencia->format('Y-m-d'),
                'moneda' => $gasto->moneda,
                'importe_referencial' => (string) $gasto->importe_referencial,
                'base_distribucion' => $gasto->base_distribucion ?: 'cantidad',
                'base_valor_moneda' => $gasto->base_valor_moneda,
                'importe_distribuido' => '0.00',
                'importe_no_distribuido' => (string) $gasto->importe_referencial,
                'estado_distribucion' => 'sin_distribucion',
                'distribuciones' => [],
            ];
        }

        $totales = [];
        foreach ($gastos as $gasto) {
            $moneda = strtoupper((string) $gasto->moneda);
            $totales[$moneda] ??= $this->nuevoTotalMoneda($moneda);
            $totales[$moneda]['cantidad_gastos']++;
            $totales[$moneda]['importe_referencial'] = $totales[$moneda]['importe_referencial']
                ->plus(BigDecimal::of((string) $gasto->importe_referencial));
        }

        $distribuciones = $gastos->isEmpty()
            ? collect()
            : DB::table('gasto_importacion_distribuciones_preliminares as distribucion')
                ->join('gastos_importacion_preliminares as gasto', function ($join): void {
                    $join->on('gasto.empresa_id', '=', 'distribucion.empresa_id')
                        ->on('gasto.id', '=', 'distribucion.gasto_importacion_preliminar_id');
                })
                ->where('distribucion.empresa_id', $empresa->getKey())
                ->where('gasto.seguimiento_importacion_id', $embarque->getKey())
                ->select([
                    'distribucion.id',
                    'distribucion.gasto_importacion_preliminar_id',
                    'distribucion.recepcion_compra_id',
                    'distribucion.compra_detalle_id',
                    'distribucion.base_cantidad',
                    'distribucion.base_valor_referencial',
                    'distribucion.importe_referencial_distribuido',
                    'gasto.moneda',
                ])
                ->orderBy('distribucion.id')
                ->lockForUpdate()
                ->get();

        $distribucionesFueraDeRecepciones = 0;
        foreach ($distribuciones as $distribucion) {
            $gastoId = (int) $distribucion->gasto_importacion_preliminar_id;
            $indiceGasto = $gastosPorId[$gastoId] ?? null;
            $lineaKey = $this->claveLinea((int) $distribucion->recepcion_compra_id, (int) $distribucion->compra_detalle_id);
            if ($indiceGasto === null || ! isset($lineas[$lineaKey])) {
                $distribucionesFueraDeRecepciones++;

                continue;
            }

            $importe = BigDecimal::of((string) $distribucion->importe_referencial_distribuido)->toScale(2, RoundingMode::Unnecessary);
            $moneda = strtoupper((string) $distribucion->moneda);
            $gastosSnapshot[$indiceGasto]['importe_distribuido'] = $this->dinero(
                BigDecimal::of($gastosSnapshot[$indiceGasto]['importe_distribuido'])->plus($importe),
            );
            $gastosSnapshot[$indiceGasto]['distribuciones'][] = [
                'distribucion_id' => (int) $distribucion->id,
                'recepcion_compra_id' => (int) $distribucion->recepcion_compra_id,
                'compra_detalle_id' => (int) $distribucion->compra_detalle_id,
                'base_cantidad' => (string) $distribucion->base_cantidad,
                'base_valor_referencial' => $distribucion->base_valor_referencial === null
                    ? null
                    : (string) $distribucion->base_valor_referencial,
                'importe_referencial_distribuido' => $this->dinero($importe),
            ];
            $lineas[$lineaKey]['costos_referenciales_por_moneda'][$moneda] ??= '0.00';
            $lineas[$lineaKey]['costos_referenciales_por_moneda'][$moneda] = $this->dinero(
                BigDecimal::of($lineas[$lineaKey]['costos_referenciales_por_moneda'][$moneda])->plus($importe),
            );
        }

        $inconsistencias = [];
        $hayPendientes = false;
        foreach ($gastosSnapshot as &$gastoSnapshot) {
            $importe = BigDecimal::of($gastoSnapshot['importe_referencial']);
            $distribuido = BigDecimal::of($gastoSnapshot['importe_distribuido']);
            $pendiente = $importe->minus($distribuido)->toScale(2, RoundingMode::Unnecessary);
            $gastoSnapshot['importe_no_distribuido'] = $this->dinero($pendiente);
            if ($pendiente->isLessThan('0')) {
                $gastoSnapshot['estado_distribucion'] = 'exceso_distribuido';
                $totales[strtoupper((string) $gastoSnapshot['moneda'])]['distribucion_completa'] = false;
                $inconsistencias[] = [
                    'gasto_importacion_preliminar_id' => $gastoSnapshot['gasto_importacion_preliminar_id'],
                    'tipo' => 'exceso_distribuido',
                    'importe' => $this->dinero($pendiente->abs()),
                    'moneda' => $gastoSnapshot['moneda'],
                ];
            } elseif ($pendiente->isGreaterThan('0')) {
                $gastoSnapshot['estado_distribucion'] = $distribuido->isZero() ? 'sin_distribucion' : 'incompleta';
                $totales[strtoupper((string) $gastoSnapshot['moneda'])]['distribucion_completa'] = false;
                $hayPendientes = true;
            } else {
                $gastoSnapshot['estado_distribucion'] = 'completa';
            }

            $moneda = strtoupper((string) $gastoSnapshot['moneda']);
            $totales[$moneda]['importe_distribuido'] = $totales[$moneda]['importe_distribuido']->plus($distribuido);
            $totales[$moneda]['importe_no_distribuido'] = $totales[$moneda]['importe_no_distribuido']->plus($pendiente);
        }
        unset($gastoSnapshot);

        if ($distribucionesFueraDeRecepciones > 0) {
            $inconsistencias[] = [
                'tipo' => 'distribuciones_fuera_de_recepciones_del_expediente',
                'cantidad' => $distribucionesFueraDeRecepciones,
            ];
        }

        foreach ($totales as &$total) {
            $total['importe_referencial'] = $this->dinero($total['importe_referencial']);
            $total['importe_distribuido'] = $this->dinero($total['importe_distribuido']);
            $total['importe_no_distribuido'] = $this->dinero($total['importe_no_distribuido']);
        }
        unset($total);
        foreach ($lineas as &$linea) {
            ksort($linea['costos_referenciales_por_moneda']);
        }
        unset($linea);
        ksort($lineas);
        ksort($totales);

        $estado = match (true) {
            $inconsistencias !== [] || $recepcionesConDevolucion !== [] => 'requiere_revision',
            $hayPendientes => 'incompleta',
            $gastos->isEmpty() => 'sin_gastos',
            default => 'completa_preliminar',
        };

        return [
            'estado' => $estado,
            'seguimiento_importacion_id' => (int) $embarque->getKey(),
            'referencia_transporte' => $embarque->referencia_transporte,
            'monedas_separadas' => array_values($totales),
            'gastos_snapshot' => array_values($gastosSnapshot),
            'lineas_recepcion_snapshot' => array_values($lineas),
            'recepciones_con_devoluciones' => array_map(
                static fn (string $numero, int $id): array => ['recepcion_compra_id' => $id, 'numero' => $numero],
                array_values($recepcionesConDevolucion),
                array_keys($recepcionesConDevolucion),
            ),
            'inconsistencias' => $inconsistencias,
            'contabilizacion_definitiva_habilitada' => false,
            'capitalizacion_inventario_habilitada' => false,
            'cuenta_por_pagar_creada' => false,
            'asiento_generado' => false,
            'advertencias' => [
                'Simulación operativa e inmutable; no es una liquidación contable aprobada.',
                'Los importes de monedas distintas no se convierten ni se suman entre sí.',
                'El costo de recepción se conserva separado de los gastos importados; no se suma al costo de inventario.',
                'Los importes no distribuidos e inconsistencias se presentan para revisión; no se completan automáticamente.',
            ],
        ];
    }

    private function nuevoTotalMoneda(string $moneda): array
    {
        return [
            'moneda' => $moneda,
            'cantidad_gastos' => 0,
            'importe_referencial' => BigDecimal::zero()->toScale(2),
            'importe_distribuido' => BigDecimal::zero()->toScale(2),
            'importe_no_distribuido' => BigDecimal::zero()->toScale(2),
            'distribucion_completa' => false,
        ];
    }

    private function dinero(BigDecimal $importe): string
    {
        return $importe->toScale(2, RoundingMode::Unnecessary)->__toString();
    }

    private function claveLinea(int $recepcionId, int $detalleId): string
    {
        return $recepcionId.':'.$detalleId;
    }

    private function embarque(Empresa $empresa, int $embarqueId, bool $bloquear = false): SeguimientoImportacion
    {
        $consulta = SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($embarqueId);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->firstOrFail();
    }

    private function cargar(Empresa $empresa, SeguimientoImportacion $embarque, LiquidacionImportacionPreliminar $liquidacion): LiquidacionImportacionPreliminar
    {
        return LiquidacionImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarque->getKey())
            ->whereKey($liquidacion->getKey())
            ->with('usuario:id,name')
            ->firstOrFail();
    }
}
