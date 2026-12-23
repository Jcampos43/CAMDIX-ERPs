<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\GastoImportacionDistribucionPreliminar;
use App\Models\GastoImportacionPreliminar;
use App\Models\RecepcionCompra;
use App\Models\SeguimientoImportacion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GastoImportacionPreliminarService
{
    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function listar(Empresa $empresa, int $embarqueId, int $porPagina = 20): LengthAwarePaginator
    {
        $this->embarque($empresa, $embarqueId);

        return GastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->with('usuario:id,name')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->through(fn (GastoImportacionPreliminar $gasto): array => $this->representar($gasto));
    }

    /** @return array<string, mixed> */
    public function resumen(Empresa $empresa, int $embarqueId): array
    {
        $embarque = $this->embarque($empresa, $embarqueId);
        $monedas = [];
        $gastos = DB::table('gastos_importacion_preliminares')
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarque->getKey())
            ->select(['id', 'moneda', 'importe_referencial'])
            ->orderBy('id');

        foreach ($gastos->cursor() as $gasto) {
            $moneda = (string) $gasto->moneda;
            $monedas[$moneda] ??= [
                'moneda' => $moneda,
                'cantidad_referencias' => 0,
                'importe_referencial' => BigDecimal::zero()->toScale(2),
                'importe_distribuido' => BigDecimal::zero()->toScale(2),
                'lineas_distribuidas' => 0,
                'recepciones' => [],
            ];
            $monedas[$moneda]['cantidad_referencias']++;
            $monedas[$moneda]['importe_referencial'] = $monedas[$moneda]['importe_referencial']
                ->plus(BigDecimal::of((string) $gasto->importe_referencial)->toScale(2));
        }

        $distribuciones = DB::table('gasto_importacion_distribuciones_preliminares as distribucion')
            ->join('gastos_importacion_preliminares as gasto', function ($join): void {
                $join->on('gasto.empresa_id', '=', 'distribucion.empresa_id')
                    ->on('gasto.id', '=', 'distribucion.gasto_importacion_preliminar_id');
            })
            ->where('gasto.empresa_id', $empresa->getKey())
            ->where('gasto.seguimiento_importacion_id', $embarque->getKey())
            ->select(['gasto.moneda', 'distribucion.recepcion_compra_id', 'distribucion.importe_referencial_distribuido'])
            ->orderBy('gasto.moneda')->orderBy('distribucion.id');

        foreach ($distribuciones->cursor() as $distribucion) {
            $moneda = (string) $distribucion->moneda;
            if (! isset($monedas[$moneda])) {
                continue;
            }
            $monedas[$moneda]['importe_distribuido'] = $monedas[$moneda]['importe_distribuido']
                ->plus(BigDecimal::of((string) $distribucion->importe_referencial_distribuido)->toScale(2));
            $monedas[$moneda]['lineas_distribuidas']++;
            $monedas[$moneda]['recepciones'][(int) $distribucion->recepcion_compra_id] = true;
        }

        foreach ($monedas as &$resumen) {
            $diferencia = $resumen['importe_referencial']->minus($resumen['importe_distribuido']);
            $resumen['importe_referencial'] = $resumen['importe_referencial']->__toString();
            $resumen['importe_distribuido'] = $resumen['importe_distribuido']->__toString();
            $resumen['diferencia_referencial'] = $diferencia->__toString();
            $resumen['distribucion_completa'] = $diferencia->isZero();
            $resumen['cantidad_recepciones'] = count($resumen['recepciones']);
            unset($resumen['recepciones']);
        }
        unset($resumen);

        return [
            'seguimiento_importacion_id' => (int) $embarque->getKey(),
            'referencia_transporte' => $embarque->referencia_transporte,
            'estado' => 'preliminar_no_contabilizado',
            'monedas' => array_values($monedas),
            'conversion_moneda' => false,
            'costo_capitalizado' => false,
            'inventario_actualizado' => false,
            'asiento_generado' => false,
        ];
    }

    /** @return array{gasto:GastoImportacionPreliminar,creado:bool} */
    public function registrar(Empresa $empresa, User $usuario, int $embarqueId, array $datos): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $embarqueId, $datos): array {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $embarque = SeguimientoImportacion::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($embarqueId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($embarque->estado_actual === SeguimientoImportacion::ESTADO_CANCELADO) {
                throw new HttpException(409, 'No se registran gastos en un expediente cancelado.');
            }

            $importe = BigDecimal::of((string) $datos['importe_referencial'])->toScale(2, RoundingMode::Unnecessary);
            if (! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe_referencial' => 'El importe referencial debe ser mayor que cero.']);
            }
            $concepto = trim((string) $datos['concepto']);
            $referencia = isset($datos['referencia_documental']) && trim((string) $datos['referencia_documental']) !== ''
                ? trim((string) $datos['referencia_documental'])
                : null;
            $moneda = strtoupper((string) $datos['moneda']);
            $hash = hash('sha256', json_encode([
                'concepto' => $concepto,
                'referencia_documental' => $referencia,
                'fecha_referencia' => $datos['fecha_referencia'],
                'moneda' => $moneda,
                'importe_referencial' => (string) $importe,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $existente = GastoImportacionPreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->solicitud_hash, $hash), 409, 'La clave de idempotencia ya se utilizó con otros datos.');

                return ['gasto' => $this->cargar($empresaBloqueada, $embarque, $existente), 'creado' => false];
            }

            $lineas = $this->lineasDistribuibles($empresaBloqueada, $embarque);
            $gasto = new GastoImportacionPreliminar;
            $gasto->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'seguimiento_importacion_id' => $embarque->getKey(),
                'usuario_id' => $usuario->getKey(),
                'concepto' => $concepto,
                'referencia_documental' => $referencia,
                'fecha_referencia' => $datos['fecha_referencia'],
                'moneda' => $moneda,
                'importe_referencial' => (string) $importe,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
            ])->save();

            $this->persistirDistribucion($empresaBloqueada, $gasto, $lineas, $importe);

            return ['gasto' => $this->cargar($empresaBloqueada, $embarque, $gasto), 'creado' => true];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function representar(GastoImportacionPreliminar $gasto): array
    {
        $distribuciones = GastoImportacionDistribucionPreliminar::query()
            ->where('empresa_id', $gasto->empresa_id)
            ->where('gasto_importacion_preliminar_id', $gasto->getKey())
            ->with('detalleCompra')
            ->orderBy('id')
            ->get();

        return [
            'id' => (int) $gasto->getKey(),
            'seguimiento_importacion_id' => (int) $gasto->seguimiento_importacion_id,
            'concepto' => $gasto->concepto,
            'usuario' => $gasto->usuario === null ? null : [
                'id' => (int) $gasto->usuario->getKey(),
                'name' => $gasto->usuario->name,
            ],
            'referencia_documental' => $gasto->referencia_documental,
            'fecha_referencia' => $gasto->fecha_referencia->format('Y-m-d'),
            'moneda' => $gasto->moneda,
            'importe_referencial' => (string) $gasto->importe_referencial,
            'base_distribucion' => 'cantidad',
            'distribuciones' => $distribuciones->map(fn ($distribucion): array => [
                'id' => (int) $distribucion->getKey(),
                'recepcion_compra_id' => (int) $distribucion->recepcion_compra_id,
                'compra_detalle_id' => (int) $distribucion->compra_detalle_id,
                'producto' => $distribucion->detalleCompra?->nombre_producto,
                'codigo_producto' => $distribucion->detalleCompra?->codigo_producto,
                'base_cantidad' => (string) $distribucion->base_cantidad,
                'importe_referencial_distribuido' => (string) $distribucion->importe_referencial_distribuido,
            ])->values()->all(),
            'estado' => 'preliminar_no_contabilizado',
            'cuenta_por_pagar_creada' => false,
            'inventario_actualizado' => false,
            'asiento_generado' => false,
            'advertencia' => 'Referencia operativa preliminar; no es una factura registrada, no crea CxP, no capitaliza costos, no modifica inventario y no genera asientos. Los importes se distribuyen en su moneda original solo por cantidad recibida.',
        ];
    }

    private function embarque(Empresa $empresa, int $embarqueId): SeguimientoImportacion
    {
        return SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($embarqueId)
            ->firstOrFail();
    }

    /** @return list<array{recepcion_compra_id:int,compra_detalle_id:int,base_cantidad:BigDecimal}> */
    private function lineasDistribuibles(Empresa $empresa, SeguimientoImportacion $embarque): array
    {
        $recepciones = RecepcionCompra::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', DB::table('seguimiento_importacion_recepciones')
                ->select('recepcion_compra_id')
                ->where('empresa_id', $empresa->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey()))
            ->with(['detalles.detalleCompra', 'detalles.devoluciones'])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($recepciones->isEmpty()) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Asocia recepciones antes de distribuir un gasto preliminar.']);
        }

        $simbolos = [];
        $lineas = [];
        foreach ($recepciones as $recepcion) {
            foreach ($recepcion->detalles as $detalle) {
                if ($detalle->devoluciones->isNotEmpty()) {
                    throw ValidationException::withMessages(['seguimiento_importacion_id' => 'No se distribuye automáticamente sobre recepciones con devoluciones; requiere revisión manual.']);
                }
                $simbolo = $detalle->detalleCompra?->simbolo_unidad;
                if (! is_string($simbolo) || trim($simbolo) === '') {
                    throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Una línea recibida no tiene unidad verificable.']);
                }
                $simbolos[$simbolo] = true;
                $lineas[] = [
                    'recepcion_compra_id' => (int) $recepcion->getKey(),
                    'compra_detalle_id' => (int) $detalle->compra_detalle_id,
                    'base_cantidad' => BigDecimal::of((string) $detalle->cantidad)->toScale(4, RoundingMode::Unnecessary),
                ];
            }
        }
        if ($lineas === []) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Las recepciones asociadas no contienen líneas para distribuir.']);
        }
        if (count($simbolos) !== 1) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'La distribución por cantidad requiere una unidad común; no hay conversión de unidades registrada.']);
        }

        return $lineas;
    }

    /** @param list<array{recepcion_compra_id:int,compra_detalle_id:int,base_cantidad:BigDecimal}> $lineas */
    private function persistirDistribucion(Empresa $empresa, GastoImportacionPreliminar $gasto, array $lineas, BigDecimal $importe): void
    {
        $baseTotal = array_reduce($lineas, fn (BigDecimal $suma, array $linea): BigDecimal => $suma->plus($linea['base_cantidad']), BigDecimal::zero()->toScale(4));
        if (! $baseTotal->isGreaterThan('0')) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'La base total recibida debe ser mayor que cero.']);
        }

        $centavos = $importe->multipliedBy('100')->toScale(0, RoundingMode::Unnecessary);
        $restante = $centavos;
        $ultimo = count($lineas) - 1;
        foreach ($lineas as $indice => $linea) {
            $asignado = $indice === $ultimo
                ? $restante
                : $centavos->multipliedBy($linea['base_cantidad'])->dividedBy($baseTotal, 0, RoundingMode::Down);
            $restante = $restante->minus($asignado);
            $importeLinea = $asignado->dividedBy('100', 2, RoundingMode::Unnecessary);

            DB::table('gasto_importacion_distribuciones_preliminares')->insert([
                'empresa_id' => $empresa->getKey(),
                'gasto_importacion_preliminar_id' => $gasto->getKey(),
                'recepcion_compra_id' => $linea['recepcion_compra_id'],
                'compra_detalle_id' => $linea['compra_detalle_id'],
                'base_cantidad' => (string) $linea['base_cantidad'],
                'importe_referencial_distribuido' => (string) $importeLinea,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function cargar(Empresa $empresa, SeguimientoImportacion $embarque, GastoImportacionPreliminar $gasto): GastoImportacionPreliminar
    {
        return GastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarque->getKey())
            ->whereKey($gasto->getKey())
            ->with('usuario:id,name')
            ->firstOrFail();
    }
}
