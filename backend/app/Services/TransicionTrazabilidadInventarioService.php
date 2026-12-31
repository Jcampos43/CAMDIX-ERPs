<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\InventarioLote;
use App\Models\InventarioLoteEvento;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransicionTrazabilidadInventarioService
{
    /**
     * Concilia identificadores físicos aportados por la empresa contra el saldo actual.
     * La operación no cambia existencias ni agrega un movimiento al kardex.
     *
     * @param  array<string, mixed>  $datos
     * @return array{transicion_id:int,cantidad_total:string,repetida:bool,detalles:array}
     */
    public function ejecutar(Empresa $empresa, User $usuario, array $datos): array
    {
        $normalizados = $this->normalizar($datos);
        $hash = hash('sha256', json_encode($normalizados, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($empresa, $usuario, $normalizados, $hash): array {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios de inventario.');
            $membresia = EmpresaUsuario::query()->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())->lockForUpdate()->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            $existente = DB::table('transiciones_trazabilidad_inventario')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $normalizados['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otra transición.');

                return $this->resultado($existente->id, (string) $existente->cantidad_total, true);
            }

            $producto = $bloqueada->productos()->whereKey($normalizados['producto_id'])->lockForUpdate()->firstOrFail();
            abort_unless($producto->tipo === 'producto' && $producto->controla_existencias && $producto->activo, 422, 'La transición requiere un producto activo con control de existencias.');
            abort_if($producto->controla_lotes || $producto->controla_vencimientos || $producto->controla_series, 409, 'El producto ya tiene una modalidad de trazabilidad activa.');
            $controlaLotes = $normalizados['controla_lotes'];
            $controlaVencimientos = $normalizados['controla_vencimientos'];
            $controlaSeries = $normalizados['controla_series'];
            abort_if($controlaLotes && $controlaSeries, 422, 'La transición debe elegir lotes o números de serie, no ambos.');
            abort_if($controlaVencimientos && ! $controlaLotes, 422, 'El seguimiento de vencimientos requiere seguimiento de lotes.');
            abort_if(! $controlaLotes && ! $controlaSeries, 422, 'La transición debe activar lotes o números de serie.');

            $saldos = $bloqueada->existenciasAlmacen()->where('producto_id', $producto->getKey())
                ->where('cantidad', '>', 0)->orderBy('almacen_id')->lockForUpdate()->get()->keyBy('almacen_id');
            abort_if($saldos->isEmpty(), 409, 'No existe saldo positivo que requiera transición física.');
            $detallesPorAlmacen = collect($normalizados['detalles'])->keyBy('almacen_id');
            abort_unless($detallesPorAlmacen->keys()->sort()->values()->all() === $saldos->keys()->map(fn ($id): int => (int) $id)->sort()->values()->all(), 409, 'La transición debe incluir todos los almacenes que tienen saldo positivo.');

            $total = BigDecimal::zero()->toScale(6);
            $payloadDetalle = [];
            $seriesVistas = [];
            foreach ($saldos as $almacenId => $existencia) {
                $detalle = $detallesPorAlmacen->get((int) $almacenId);
                $almacen = $bloqueada->almacenes()->withTrashed()->whereKey($almacenId)->lockForUpdate()->firstOrFail();
                $cantidadSistema = $this->cantidad((string) $existencia->cantidad);
                $total = $total->plus($cantidadSistema);
                abort_unless($this->cantidad($detalle['cantidad_contada'])->isEqualTo($cantidadSistema), 409, 'El conteo físico no coincide con el saldo del almacén '.$almacen->codigo.'.');

                $lotes = [];
                $cantidadLotes = BigDecimal::zero()->toScale(6);
                if ($controlaLotes) {
                    if ($detalle['lotes'] === []) {
                        throw ValidationException::withMessages(["detalles.{$almacenId}.lotes" => 'Registre los lotes físicos existentes; no se generarán lotes automáticamente.']);
                    }
                    $codigosLoteVistos = [];
                    foreach ($detalle['lotes'] as $indice => $fila) {
                        $cantidadLote = $this->cantidad($fila['cantidad']);
                        if (! $cantidadLote->isGreaterThan('0')) {
                            throw ValidationException::withMessages(["detalles.{$almacenId}.lotes.{$indice}.cantidad" => 'La cantidad del lote debe ser mayor que cero.']);
                        }
                        $codigo = trim($fila['codigo_lote']);
                        $claveCodigoLote = mb_strtolower($codigo);
                        if (isset($codigosLoteVistos[$claveCodigoLote])) {
                            throw ValidationException::withMessages(["detalles.{$almacenId}.lotes.{$indice}.codigo_lote" => 'El código de lote debe aparecer una sola vez por almacén.']);
                        }
                        $codigosLoteVistos[$claveCodigoLote] = true;
                        $ingreso = $fila['fecha_ingreso'];
                        $vencimiento = $fila['fecha_vencimiento'] ?? null;
                        if ($controlaVencimientos && blank($vencimiento)) {
                            throw ValidationException::withMessages(["detalles.{$almacenId}.lotes.{$indice}.fecha_vencimiento" => 'Indique la fecha real de vencimiento del lote.']);
                        }
                        $existenteLote = $bloqueada->lotesInventario()->where('producto_id', $producto->getKey())
                            ->where('codigo_lote', $codigo)->lockForUpdate()->first();
                        if ($existenteLote !== null) {
                            if ($existenteLote->fecha_ingreso?->format('Y-m-d') !== $ingreso
                                || $existenteLote->fecha_vencimiento?->format('Y-m-d') !== $vencimiento) {
                                abort(409, 'El código físico del lote ya existe con fechas diferentes.');
                            }
                            abort_if($existenteLote->estado === InventarioLote::ESTADO_BAJA, 409, 'No se puede asociar saldo físico a un lote que ya está dado de baja.');
                            $estaVencido = $this->estaVencido($bloqueada, $vencimiento);
                            if ($estaVencido && $existenteLote->estado === InventarioLote::ESTADO_DISPONIBLE) {
                                $existenteLote->forceFill(['estado' => InventarioLote::ESTADO_CUARENTENA])->save();
                                $this->registrarEvento($bloqueada, $existenteLote, $usuario, 'transicion_vencida', InventarioLote::ESTADO_DISPONIBLE, InventarioLote::ESTADO_CUARENTENA, 'Lote físico vencido al iniciar trazabilidad; queda en cuarentena.');
                            }
                            $lote = $existenteLote;
                        } else {
                            $lote = $bloqueada->lotesInventario()->create([
                                'producto_id' => $producto->getKey(),
                                'codigo_lote' => $codigo,
                                'fecha_ingreso' => $ingreso,
                                'fecha_vencimiento' => $vencimiento,
                                'estado' => $this->estaVencido($bloqueada, $vencimiento)
                                    ? InventarioLote::ESTADO_CUARENTENA
                                    : InventarioLote::ESTADO_DISPONIBLE,
                            ]);
                            if ($lote->estado === InventarioLote::ESTADO_CUARENTENA) {
                                $this->registrarEvento($bloqueada, $lote, $usuario, 'transicion_vencida', null, $lote->estado, 'Lote físico vencido al iniciar trazabilidad; queda en cuarentena.');
                            } else {
                                $this->registrarEvento($bloqueada, $lote, $usuario, 'transicion_inicial', null, $lote->estado, $normalizados['motivo']);
                            }
                        }

                        $cantidadLotes = $cantidadLotes->plus($cantidadLote);
                        $saldoLoteExistente = InventarioLoteSaldo::query()
                            ->where('empresa_id', $bloqueada->getKey())
                            ->where('almacen_id', $almacen->getKey())
                            ->where('producto_id', $producto->getKey())
                            ->where('lote_id', $lote->getKey())
                            ->lockForUpdate()->exists();
                        abort_if($saldoLoteExistente, 409, 'Ya existe un saldo trazable para ese lote y almacén; la transición no puede duplicarlo.');
                        $lotes[] = ['modelo' => $lote, 'cantidad' => $cantidadLote, 'series' => $fila['series']];
                    }
                    $this->exigirIguales($cantidadSistema, $cantidadLotes, "detalles.{$almacenId}.lotes");
                } elseif ($detalle['lotes'] !== []) {
                    throw ValidationException::withMessages(["detalles.{$almacenId}.lotes" => 'No envíe lotes si el producto no tendrá control de lotes.']);
                }

                $series = [];
                if ($controlaSeries) {
                    $esperadas = $cantidadSistema->toScale(0, RoundingMode::Down);
                    if (! $esperadas->isEqualTo($cantidadSistema)) {
                        throw ValidationException::withMessages(["detalles.{$almacenId}.series" => 'Los productos serializados requieren cantidades enteras.']);
                    }
                    if ($controlaLotes) {
                        if ($detalle['series'] !== []) {
                            throw ValidationException::withMessages(["detalles.{$almacenId}.series" => 'Indique las series dentro del lote al que pertenecen.']);
                        }
                        foreach ($lotes as $indice => $filaLote) {
                            $cantidadEsperada = $filaLote['cantidad']->toScale(0, RoundingMode::Down);
                            if (! $cantidadEsperada->isEqualTo($filaLote['cantidad']) || count($filaLote['series']) !== $cantidadEsperada->toInt()) {
                                throw ValidationException::withMessages(["detalles.{$almacenId}.lotes.{$indice}.series" => 'Registre un número de serie distinto por unidad física del lote.']);
                            }
                            $series = array_merge($series, array_map(fn (string $numero): array => [
                                'numero' => $numero,
                                'lote' => $filaLote['modelo'],
                            ], $filaLote['series']));
                        }
                    } else {
                        if (count($detalle['series']) !== $esperadas->toInt()) {
                            throw ValidationException::withMessages(["detalles.{$almacenId}.series" => 'Registre un número de serie distinto por unidad física.']);
                        }
                        $series = array_map(fn (string $numero): array => ['numero' => $numero, 'lote' => null], $detalle['series']);
                    }
                    foreach ($series as $serie) {
                        $claveSerie = mb_strtolower($serie['numero']);
                        if (isset($seriesVistas[$claveSerie])) {
                            throw ValidationException::withMessages(["detalles.{$almacenId}.series" => 'Cada número de serie debe ser único en toda la transición.']);
                        }
                        $seriesVistas[$claveSerie] = true;
                        $serieExistente = $bloqueada->seriesInventario()->where('producto_id', $producto->getKey())
                            ->whereRaw('LOWER(numero_serie) = ?', [$claveSerie])->lockForUpdate()->exists();
                        abort_if($serieExistente, 409, 'El número de serie ya existe para este producto; no se puede crear una identidad duplicada.');
                    }
                } elseif ($detalle['series'] !== [] || collect($lotes)->contains(fn (array $fila): bool => $fila['series'] !== [])) {
                    throw ValidationException::withMessages(["detalles.{$almacenId}.series" => 'No envíe números de serie si el producto no tendrá control serial.']);
                }

                $payloadDetalle[$almacenId] = ['almacen' => $almacen, 'lotes' => $lotes, 'series' => $series];
            }

            $fecha = now($bloqueada->zona_horaria ?: 'UTC')->toDateString();
            $transicionId = DB::table('transiciones_trazabilidad_inventario')->insertGetId([
                'empresa_id' => $bloqueada->getKey(),
                'producto_id' => $producto->getKey(),
                'usuario_id' => $usuario->getKey(),
                'clave_idempotencia' => $normalizados['clave_idempotencia'],
                'hash_solicitud' => $hash,
                'fecha' => $fecha,
                'cantidad_total' => (string) $total,
                'motivo' => $normalizados['motivo'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($payloadDetalle as $almacenId => $detalle) {
                foreach ($detalle['lotes'] as $filaLote) {
                    /** @var InventarioLote $lote */
                    $lote = $filaLote['modelo'];
                    $cantidadLote = $filaLote['cantidad'];
                    InventarioLoteSaldo::query()->forceCreate([
                        'empresa_id' => $bloqueada->getKey(),
                        'almacen_id' => $almacenId,
                        'producto_id' => $producto->getKey(),
                        'lote_id' => $lote->getKey(),
                        'cantidad' => (string) $cantidadLote,
                    ]);
                    DB::table('transiciones_trazabilidad_lotes')->insert([
                        'empresa_id' => $bloqueada->getKey(),
                        'transicion_id' => $transicionId,
                        'almacen_id' => $almacenId,
                        'producto_id' => $producto->getKey(),
                        'lote_id' => $lote->getKey(),
                        'cantidad' => (string) $cantidadLote,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                foreach ($detalle['series'] as $filaSerie) {
                    /** @var InventarioLote|null $lote */
                    $lote = $filaSerie['lote'];
                    $estado = $lote?->estado === InventarioLote::ESTADO_CUARENTENA
                        ? InventarioSerie::ESTADO_CUARENTENA
                        : InventarioSerie::ESTADO_DISPONIBLE;
                    $serie = $bloqueada->seriesInventario()->create([
                        'producto_id' => $producto->getKey(),
                        'lote_id' => $lote?->getKey(),
                        'almacen_id' => $almacenId,
                        'numero_serie' => $filaSerie['numero'],
                        'estado' => $estado,
                    ]);
                    DB::table('transiciones_trazabilidad_series')->insert([
                        'empresa_id' => $bloqueada->getKey(),
                        'transicion_id' => $transicionId,
                        'almacen_id' => $almacenId,
                        'producto_id' => $producto->getKey(),
                        'serie_id' => $serie->getKey(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $producto->forceFill([
                'controla_lotes' => $controlaLotes,
                'controla_vencimientos' => $controlaVencimientos,
                'controla_series' => $controlaSeries,
            ])->save();

            return $this->resultado($transicionId, (string) $total, false);
        });
    }

    /** @param array<string,mixed> $datos @return array<string,mixed> */
    private function normalizar(array $datos): array
    {
        $detalles = collect($datos['detalles'])->map(function (array $detalle): array {
            $lotes = collect($detalle['lotes'] ?? [])->map(fn (array $fila): array => [
                'codigo_lote' => trim((string) $fila['codigo_lote']),
                'cantidad' => (string) $this->cantidad((string) $fila['cantidad']),
                'fecha_ingreso' => (string) $fila['fecha_ingreso'],
                'fecha_vencimiento' => $fila['fecha_vencimiento'] ?? null,
                'series' => collect($fila['series'] ?? [])->map(fn ($numero): string => trim((string) $numero))->sort()->values()->all(),
            ])->sortBy('codigo_lote')->values()->all();

            return [
                'almacen_id' => (int) $detalle['almacen_id'],
                'cantidad_contada' => (string) $this->cantidad((string) $detalle['cantidad_contada']),
                'lotes' => $lotes,
                'series' => collect($detalle['series'] ?? [])->map(fn ($numero): string => trim((string) $numero))->sort()->values()->all(),
            ];
        })->sortBy('almacen_id')->values()->all();

        return [
            'producto_id' => (int) $datos['producto_id'],
            'controla_lotes' => (bool) $datos['controla_lotes'],
            'controla_vencimientos' => (bool) $datos['controla_vencimientos'],
            'controla_series' => (bool) $datos['controla_series'],
            'clave_idempotencia' => (string) $datos['clave_idempotencia'],
            'motivo' => trim((string) $datos['motivo']),
            'detalles' => $detalles,
        ];
    }

    /** @return array{transicion_id:int,cantidad_total:string,repetida:bool,detalles:array} */
    private function resultado(int|string $id, string $cantidadTotal, bool $repetida): array
    {
        return [
            'transicion_id' => (int) $id,
            'cantidad_total' => (string) $cantidadTotal,
            'repetida' => $repetida,
            'detalles' => [
                'lotes' => DB::table('transiciones_trazabilidad_lotes')->where('transicion_id', $id)->get()->all(),
                'series' => DB::table('transiciones_trazabilidad_series')->where('transicion_id', $id)->get()->all(),
            ],
        ];
    }

    private function registrarEvento(Empresa $empresa, InventarioLote $lote, User $usuario, string $tipo, ?string $anterior, ?string $posterior, string $motivo): void
    {
        (new InventarioLoteEvento)->forceFill([
            'empresa_id' => $empresa->getKey(),
            'lote_id' => $lote->getKey(),
            'usuario_id' => $usuario->getKey(),
            'tipo' => $tipo,
            'estado_anterior' => $anterior,
            'estado_posterior' => $posterior,
            'motivo' => $motivo,
        ])->save();
    }

    private function estaVencido(Empresa $empresa, ?string $fechaVencimiento): bool
    {
        if ($fechaVencimiento === null) {
            return false;
        }
        $zona = $empresa->zona_horaria ?: 'UTC';

        return CarbonImmutable::parse($fechaVencimiento, $zona)->startOfDay()
            ->lt(CarbonImmutable::parse(now($zona)->toDateString(), $zona)->startOfDay());
    }

    private function exigirIguales(BigDecimal $sistema, BigDecimal $fisico, string $campo): void
    {
        if (! $sistema->isEqualTo($fisico)) {
            throw ValidationException::withMessages([$campo => 'El total de los lotes físicos debe coincidir con la existencia general.']);
        }
    }

    private function cantidad(string $cantidad): BigDecimal
    {
        return BigDecimal::of($cantidad)->toScale(6, RoundingMode::Unnecessary);
    }
}
