<?php

namespace App\Services;

use App\Models\CierreInventario;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CierreInventarioService
{
    /**
     * Toma un snapshot operativo del Kardex al cierre inclusivo del periodo.
     * La fila de empresa es el primer bloqueo, el mismo orden que usan las escrituras
     * de InventarioService. No genera asientos ni cambia existencias o movimientos.
     * Las filas de snapshot y eventos se escriben dentro de la misma conexión y
     * transacción, sin efectos externos antes del commit.
     *
     * @return array{cierre: CierreInventario, repetida: bool}
     */
    public function cerrar(Empresa $empresa, User $usuario, string $periodoInicio, string $periodoFin): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $periodoInicio, $periodoFin): array {
            $empresaBloqueada = $this->bloquearEmpresaYValidarMembresia($empresa, $usuario);
            $zona = $empresaBloqueada->zona_horaria ?: config('app.timezone', 'UTC');
            $inicio = CarbonImmutable::createFromFormat('Y-m-d', $periodoInicio, $zona)->startOfDay();
            $fin = CarbonImmutable::createFromFormat('Y-m-d', $periodoFin, $zona)->endOfDay();

            if ($inicio->greaterThan($fin)) {
                throw ValidationException::withMessages(['periodo_fin' => 'El fin del periodo debe ser igual o posterior al inicio.']);
            }

            if ($fin->greaterThanOrEqualTo(CarbonImmutable::now($zona)->startOfDay())) {
                throw ValidationException::withMessages(['periodo_fin' => 'Solo se puede cerrar un periodo que ya haya finalizado.']);
            }

            $cierreActual = CierreInventario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereDate('periodo_inicio', $inicio->toDateString())
                ->whereDate('periodo_fin', $fin->toDateString())
                ->lockForUpdate()
                ->first();

            if ($cierreActual?->estado === 'cerrado') {
                return ['cierre' => $cierreActual->unsetRelation('eventos')->load('eventos'), 'repetida' => true];
            }

            $version = $cierreActual ? $cierreActual->version + 1 : 1;
            // Los timestamps del Kardex se persisten en UTC (configuración Laravel).
            // Convertimos el fin inclusivo de la zona empresarial antes de consultarlos.
            $corte = $fin->utc()->format('Y-m-d H:i:s');
            $snapshot = $this->crearSnapshot($empresaBloqueada, $corte);

            $cierre = $cierreActual ?? new CierreInventario;
            $cierre->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'periodo_inicio' => $inicio->toDateString(),
                'periodo_fin' => $fin->toDateString(),
                'version' => $version,
                'estado' => 'cerrado',
                'cerrado_at' => CarbonImmutable::now($zona),
                'snapshot_sha256' => $snapshot['sha256'],
            ])->save();

            foreach ($snapshot['detalles'] as $fragmento) {
                foreach (array_chunk($fragmento, 500) as $lote) {
                    $registros = array_map(fn (array $detalle): array => [
                        ...$detalle,
                        'cierre_id' => $cierre->getKey(),
                        'version' => $version,
                    ], $lote);
                    DB::table('cierres_inventario_detalles')->insert($registros);
                }
            }

            DB::table('cierres_inventario_eventos')->insert([
                'empresa_id' => $empresaBloqueada->getKey(),
                'cierre_id' => $cierre->getKey(),
                'version' => $version,
                'usuario_id' => $usuario->getKey(),
                'evento' => 'cerrado',
                'motivo' => null,
                'created_at' => CarbonImmutable::now($zona),
            ]);

            return ['cierre' => $cierre->unsetRelation('eventos')->load('eventos'), 'repetida' => false];
        }, 3);
    }

    /**
     * Reapertura auditada. El snapshot anterior permanece inmutable y el siguiente
     * cierre del mismo periodo obtiene una nueva versión, nunca sobrescribe detalle.
     */
    public function reabrir(Empresa $empresa, User $usuario, int $cierreId, string $motivo): CierreInventario
    {
        return DB::transaction(function () use ($empresa, $usuario, $cierreId, $motivo): CierreInventario {
            $empresaBloqueada = $this->bloquearEmpresaYValidarMembresia($empresa, $usuario);
            $cierre = CierreInventario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($cierreId)
                ->lockForUpdate()
                ->first();

            abort_unless($cierre, 404, 'No se encontró el cierre de inventario.');

            if ($cierre->estado === 'reabierto') {
                return $cierre->unsetRelation('eventos')->load('eventos');
            }

            $motivo = trim($motivo);
            if (mb_strlen($motivo) < 10 || mb_strlen($motivo) > 1000) {
                throw ValidationException::withMessages(['motivo' => 'Indique un motivo de reapertura de 10 a 1000 caracteres.']);
            }

            $zona = $empresaBloqueada->zona_horaria ?: config('app.timezone', 'UTC');
            DB::table('cierres_inventario_eventos')->insert([
                'empresa_id' => $empresaBloqueada->getKey(),
                'cierre_id' => $cierre->getKey(),
                'version' => $cierre->version,
                'usuario_id' => $usuario->getKey(),
                'evento' => 'reabierto',
                'motivo' => $motivo,
                'created_at' => CarbonImmutable::now($zona),
            ]);

            $cierre->forceFill(['estado' => 'reabierto'])->save();

            return $cierre->unsetRelation('eventos')->load('eventos');
        }, 3);
    }

    /** @return array{sha256: string, detalles: array<int, array<int, array<string, mixed>>>} */
    private function crearSnapshot(Empresa $empresa, string $corte): array
    {
        $ultimos = DB::table('movimientos_inventario')
            ->selectRaw('empresa_id, almacen_id, producto_id, MAX(id) as movimiento_id')
            ->where('empresa_id', $empresa->getKey())
            ->where('created_at', '<=', $corte)
            ->groupBy('empresa_id', 'almacen_id', 'producto_id');

        $consulta = DB::table('movimientos_inventario as m')
            ->joinSub($ultimos, 'u', fn ($join) => $join->on('u.movimiento_id', '=', 'm.id'))
            ->join('almacenes as a', function ($join): void {
                $join->on('a.empresa_id', '=', 'm.empresa_id')->on('a.id', '=', 'm.almacen_id');
            })
            ->join('productos as p', function ($join): void {
                $join->on('p.empresa_id', '=', 'm.empresa_id')->on('p.id', '=', 'm.producto_id');
            })
            ->where('m.empresa_id', $empresa->getKey())
            ->orderBy('m.almacen_id')
            ->orderBy('m.producto_id')
            ->select([
                'm.empresa_id', 'm.almacen_id', 'm.producto_id', 'm.cantidad_posterior', 'm.costo_promedio_posterior',
                'a.codigo as almacen_codigo', 'a.nombre as almacen_nombre',
                'p.codigo as producto_codigo', 'p.nombre as producto_nombre',
            ]);

        $detalles = [];
        $sha256 = hash_init('sha256');
        $consulta->chunk(500, function ($filas) use (&$detalles, $sha256): void {
            $lote = [];
            foreach ($filas as $fila) {
                $cantidad = (string) $fila->cantidad_posterior;
                $costoPromedio = (string) $fila->costo_promedio_posterior;
                $costoTotal = (string) BigDecimal::of($cantidad)
                    ->multipliedBy($costoPromedio)
                    ->toScale(10, RoundingMode::HalfUp);
                $registro = [
                    'empresa_id' => (int) $fila->empresa_id,
                    'almacen_id' => (int) $fila->almacen_id,
                    'producto_id' => (int) $fila->producto_id,
                    'almacen_codigo' => $fila->almacen_codigo,
                    'almacen_nombre' => $fila->almacen_nombre,
                    'producto_codigo' => $fila->producto_codigo,
                    'producto_nombre' => $fila->producto_nombre,
                    'cantidad' => $cantidad,
                    'costo_promedio' => $costoPromedio,
                    'costo_total' => $costoTotal,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $lote[] = $registro;
                $canonical = $registro;
                unset($canonical['created_at'], $canonical['updated_at']);
                hash_update($sha256, json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                hash_update($sha256, "\n");
            }
            $detalles[] = $lote;
        });

        return ['sha256' => hash_final($sha256), 'detalles' => $detalles];
    }

    private function bloquearEmpresaYValidarMembresia(Empresa $empresa, User $usuario): Empresa
    {
        abort_unless($empresa->exists && $empresa->getKey(), 404, 'No se encontró la empresa activa.');

        $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->first();
        abort_unless($bloqueada?->activo, 409, 'La empresa no admite cierres de inventario.');

        $membresia = EmpresaUsuario::query()
            ->where('empresa_id', $bloqueada->getKey())
            ->where('user_id', $usuario->getKey())
            ->lockForUpdate()
            ->first();
        abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

        return $bloqueada;
    }
}
