<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\OrdenProduccion;
use App\Models\ResultadoPreliminarProduccion;
use App\Models\ReversionResultadoPreliminarProduccion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

class ResultadoPreliminarProduccionService
{
    /**
     * Estos registros informan avance operativo. No ingresan producto al inventario,
     * no valorizan salida, no crean WIP/asientos y no cierran la orden. Las escrituras
     * del callback transaccional permanecen dentro de la conexion de la aplicacion.
     *
     * @return array{resultados: array<int, ResultadoPreliminarProduccion>, resumen: array{objetivo:string, reportada:string, pendiente:string}}
     */
    public function listar(Empresa $empresa, int $ordenId): array
    {
        $this->validarEsquema();
        $orden = OrdenProduccion::query()->where('empresa_id', $empresa->getKey())->whereKey($ordenId)->firstOrFail();
        $resultados = ResultadoPreliminarProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('orden_produccion_id', $orden->getKey())
            ->with('reversion')
            ->orderBy('id')
            ->get();

        return ['resultados' => $resultados->all(), 'resumen' => $this->resumen($orden, $resultados)];
    }

    /** @return LazyCollection<int, array<string, int|string|null>> */
    public function exportar(Empresa $empresa, int $ordenId): LazyCollection
    {
        $this->validarEsquema();
        $orden = OrdenProduccion::query()->where('empresa_id', $empresa->getKey())->whereKey($ordenId)->firstOrFail();
        $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');

        return DB::table('resultados_preliminares_produccion as resultado')
            ->join('users as usuario', 'usuario.id', '=', 'resultado.usuario_id')
            ->leftJoin('reversiones_resultados_preliminares_produccion as reversion', function ($join): void {
                $join->on('reversion.empresa_id', '=', 'resultado.empresa_id')
                    ->on('reversion.resultado_id', '=', 'resultado.id');
            })
            ->leftJoin('users as usuario_reversion', 'usuario_reversion.id', '=', 'reversion.usuario_id')
            ->where('resultado.empresa_id', $empresa->getKey())
            ->where('resultado.orden_produccion_id', $orden->getKey())
            ->select([
                'resultado.id as id',
                'orden.codigo as orden_codigo',
                'resultado.fecha_produccion',
                'resultado.cantidad',
                'resultado.observacion',
                'resultado.created_at as registrado_at_utc',
                'usuario.name as registrado_por',
                'reversion.id as reversion_id',
                'reversion.motivo as motivo_reversion',
                'reversion.created_at as revertido_at_utc',
                'usuario_reversion.name as revertido_por',
            ])
            ->join('ordenes_produccion as orden', function ($join): void {
                $join->on('orden.empresa_id', '=', 'resultado.empresa_id')
                    ->on('orden.id', '=', 'resultado.orden_produccion_id');
            })
            ->lazyByIdDesc(250, 'resultado.id', 'id')
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'orden_codigo' => (string) $fila->orden_codigo,
                'fecha_produccion' => (string) $fila->fecha_produccion,
                'cantidad' => (string) $this->cantidad((string) $fila->cantidad),
                'estado' => $fila->reversion_id === null ? 'vigente' : 'revertido',
                'observacion' => $fila->observacion,
                'registrado_por' => (string) $fila->registrado_por,
                'registrado_at' => CarbonImmutable::parse($fila->registrado_at_utc, 'UTC')->setTimezone($zonaHoraria)->toIso8601String(),
                'motivo_reversion' => $fila->motivo_reversion,
                'revertido_por' => $fila->revertido_por,
                'revertido_at' => $fila->revertido_at_utc === null
                    ? null
                    : CarbonImmutable::parse($fila->revertido_at_utc, 'UTC')->setTimezone($zonaHoraria)->toIso8601String(),
            ]);
    }

    /**
     * @param  array{cantidad:string,fecha_produccion:string,observacion?:?string,clave_idempotencia:string}  $datos
     * @return array{resultado:ResultadoPreliminarProduccion,repetida:bool,resumen:array{objetivo:string,reportada:string,pendiente:string}}
     */
    public function registrar(Empresa $empresa, User $usuario, int $ordenId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        if (! $cantidad->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad reportada debe ser mayor que cero.']);
        }

        $observacion = isset($datos['observacion']) ? trim($datos['observacion']) : null;
        $observacion = $observacion === '' ? null : $observacion;
        $clave = trim($datos['clave_idempotencia']);
        if ($clave === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacia.']);
        }
        $fecha = $datos['fecha_produccion'];
        $hash = $this->hash([$ordenId, (string) $cantidad, $fecha, $observacion]);

        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $cantidad, $fecha, $observacion, $clave, $hash): array {
            $this->validarEsquema();
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite registrar resultados de produccion.');
            $this->validarMembresia($bloqueada, $usuario);

            $existente = ResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->lockForUpdate()->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se uso para otro resultado preliminar.');
                $orden = OrdenProduccion::query()->where('empresa_id', $bloqueada->getKey())->whereKey($ordenId)->firstOrFail();
                $resultados = $this->resultadosDeOrden($bloqueada, $orden);

                return ['resultado' => $existente->load('reversion'), 'repetida' => true, 'resumen' => $this->resumen($orden, $resultados)];
            }

            abort_if(ReversionResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->exists(), 409, 'La clave de idempotencia ya se uso para revertir otro resultado.');

            $orden = OrdenProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->whereKey($ordenId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($orden->estado, [OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO], true), 409, 'La orden no admite resultados preliminares.');

            $resultadosActivos = $this->resultadosDeOrden($bloqueada, $orden)->filter(fn (ResultadoPreliminarProduccion $resultado): bool => $resultado->reversion === null);
            $totalPosterior = $this->sumar($resultadosActivos->pluck('cantidad')->all())->plus($cantidad);
            $objetivo = $this->cantidad((string) $orden->cantidad_objetivo);
            abort_if($totalPosterior->isGreaterThan($objetivo), 409, 'La cantidad acumulada supera el objetivo de la orden. Revisa o revierte un resultado preliminar antes de continuar.');

            $resultado = new ResultadoPreliminarProduccion;
            $resultado->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'orden_produccion_id' => $orden->getKey(),
                'usuario_id' => $usuario->getKey(),
                'cantidad' => (string) $cantidad,
                'fecha_produccion' => $fecha,
                'observacion' => $observacion,
                'clave_idempotencia' => $clave,
                'hash_solicitud' => $hash,
                'created_at' => now(),
            ])->save();

            if ($orden->estado === OrdenProduccion::ESTADO_PLANIFICADA) {
                $orden->forceFill(['estado' => OrdenProduccion::ESTADO_EN_PROCESO])->save();
            }

            $resultados = $this->resultadosDeOrden($bloqueada, $orden);

            return ['resultado' => $resultado->load('reversion'), 'repetida' => false, 'resumen' => $this->resumen($orden, $resultados)];
        });
    }

    /**
     * @return array{resultado:ResultadoPreliminarProduccion,reversion:ReversionResultadoPreliminarProduccion,repetida:bool,resumen:array{objetivo:string,reportada:string,pendiente:string}}
     */
    public function revertir(Empresa $empresa, User $usuario, int $ordenId, int $resultadoId, string $motivo, string $claveIdempotencia): array
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo de la reversion.']);
        }
        $clave = trim($claveIdempotencia);
        if ($clave === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacia.']);
        }
        $hash = $this->hash([$ordenId, $resultadoId, $motivo]);

        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $resultadoId, $motivo, $clave, $hash): array {
            $this->validarEsquema();
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite revertir resultados de produccion.');
            $this->validarMembresia($bloqueada, $usuario);

            $orden = OrdenProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->whereKey($ordenId)->lockForUpdate()->firstOrFail();
            $resultado = ResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $orden->getKey())->whereKey($resultadoId)->lockForUpdate()->firstOrFail();

            $existente = ReversionResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('resultado_id', $resultado->getKey())->lockForUpdate()->first();
            if ($existente !== null) {
                abort_unless($existente->clave_idempotencia === $clave && hash_equals((string) $existente->hash_solicitud, $hash), 409, 'El resultado ya tiene una reversion registrada.');
                $resultados = $this->resultadosDeOrden($bloqueada, $orden);

                return ['resultado' => $resultado->load('reversion'), 'reversion' => $existente, 'repetida' => true, 'resumen' => $this->resumen($orden, $resultados)];
            }

            abort_if(ReversionResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->exists(), 409, 'La clave de idempotencia ya se uso para revertir otro resultado.');
            abort_if(ResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)->exists(), 409, 'La clave de idempotencia ya se uso para registrar otro resultado.');
            abort_unless(in_array($orden->estado, [OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO], true), 409, 'La orden no admite revertir resultados preliminares.');

            $reversion = new ReversionResultadoPreliminarProduccion;
            $reversion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'resultado_id' => $resultado->getKey(),
                'usuario_id' => $usuario->getKey(),
                'motivo' => $motivo,
                'clave_idempotencia' => $clave,
                'hash_solicitud' => $hash,
                'created_at' => now(),
            ])->save();

            $resultados = $this->resultadosDeOrden($bloqueada, $orden);

            return ['resultado' => $resultado->load('reversion'), 'reversion' => $reversion, 'repetida' => false, 'resumen' => $this->resumen($orden, $resultados)];
        });
    }

    private function validarEsquema(): void
    {
        abort_unless(Schema::hasTable('resultados_preliminares_produccion')
            && Schema::hasTable('reversiones_resultados_preliminares_produccion'), 503, 'La migracion de resultados preliminares de produccion aun no esta aplicada.');
    }

    private function validarMembresia(Empresa $empresa, User $usuario): void
    {
        $membresia = EmpresaUsuario::query()->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())->lockForUpdate()->first();
        abort_unless($membresia?->activo, 403, 'Se requiere una membresia activa en la empresa.');
    }

    /** @return Collection<int, ResultadoPreliminarProduccion> */
    private function resultadosDeOrden(Empresa $empresa, OrdenProduccion $orden)
    {
        return ResultadoPreliminarProduccion::query()->where('empresa_id', $empresa->getKey())
            ->where('orden_produccion_id', $orden->getKey())->with('reversion')->orderBy('id')->get();
    }

    /** @param  iterable<string>  $valores */
    private function sumar(iterable $valores): BigDecimal
    {
        $suma = BigDecimal::zero()->toScale(6);
        foreach ($valores as $valor) {
            $suma = $suma->plus($this->cantidad((string) $valor));
        }

        return $suma;
    }

    /** @param  Collection<int, ResultadoPreliminarProduccion>  $resultados
     * @return array{objetivo:string,reportada:string,pendiente:string}
     */
    private function resumen(OrdenProduccion $orden, $resultados): array
    {
        $reportada = $this->sumar($resultados->filter(fn (ResultadoPreliminarProduccion $resultado): bool => $resultado->reversion === null)
            ->pluck('cantidad')->all());
        $objetivo = $this->cantidad((string) $orden->cantidad_objetivo);
        $pendiente = $objetivo->minus($reportada);

        return ['objetivo' => (string) $objetivo, 'reportada' => (string) $reportada, 'pendiente' => (string) ($pendiente->isNegative() ? BigDecimal::zero()->toScale(6) : $pendiente)];
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::Unnecessary);
    }

    private function hash(array $valores): string
    {
        return hash('sha256', json_encode($valores, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
