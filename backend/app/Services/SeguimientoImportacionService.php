<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompra;
use App\Models\SeguimientoImportacion;
use App\Models\SeguimientoImportacionEvento;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SeguimientoImportacionService
{
    /** @var array<string, list<string>> */
    private const TRANSICIONES = [
        SeguimientoImportacion::ESTADO_PLANIFICADO => [
            SeguimientoImportacion::ESTADO_EN_TRANSITO,
            SeguimientoImportacion::ESTADO_CANCELADO,
        ],
        SeguimientoImportacion::ESTADO_EN_TRANSITO => [
            SeguimientoImportacion::ESTADO_ARRIBADO,
            SeguimientoImportacion::ESTADO_CANCELADO,
        ],
        SeguimientoImportacion::ESTADO_ARRIBADO => [SeguimientoImportacion::ESTADO_FINALIZADO],
        SeguimientoImportacion::ESTADO_FINALIZADO => [],
        SeguimientoImportacion::ESTADO_CANCELADO => [],
    ];

    /** @return array{seguimiento: SeguimientoImportacion, creado: bool} */
    public function crear(Empresa $empresa, User $usuario, array $datos): array
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): array {
            $ordenesIds = array_values(array_unique(array_map('intval', $datos['ordenes_compra_ids'])));
            sort($ordenesIds, SORT_NUMERIC);
            $hash = $this->hashSolicitud([
                'referencia_transporte' => trim($datos['referencia_transporte']),
                'transportista' => isset($datos['transportista']) ? trim($datos['transportista']) : null,
                'fecha_estimada_arribo' => $datos['fecha_estimada_arribo'] ?? null,
                'ordenes_compra_ids' => $ordenesIds,
            ]);

            $existente = SeguimientoImportacion::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                $this->validarMismoReplay($existente->solicitud_hash, $hash);

                return ['seguimiento' => $this->cargarDetalle($existente), 'creado' => false];
            }

            $ordenes = OrdenCompra::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereIn('id', $ordenesIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_unless($ordenes->count() === count($ordenesIds), 404, 'Una o más órdenes no están disponibles en la empresa activa.');

            $proveedorId = (int) $ordenes->first()->tercero_id;
            if ($ordenes->contains(fn (OrdenCompra $orden): bool => (int) $orden->tercero_id !== $proveedorId)) {
                throw ValidationException::withMessages([
                    'ordenes_compra_ids' => 'Todas las órdenes del seguimiento deben pertenecer al mismo proveedor.',
                ]);
            }

            $estadosElegibles = [
                OrdenCompra::ESTADO_APROBADA,
                OrdenCompra::ESTADO_RECEPCION_PARCIAL,
                OrdenCompra::ESTADO_RECIBIDA,
            ];
            if ($ordenes->contains(fn (OrdenCompra $orden): bool => ! in_array($orden->estado, $estadosElegibles, true))) {
                throw ValidationException::withMessages([
                    'ordenes_compra_ids' => 'El seguimiento requiere órdenes aprobadas que no estén anuladas.',
                ]);
            }

            $seguimiento = new SeguimientoImportacion;
            $seguimiento->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'proveedor_id' => $proveedorId,
                'usuario_crea_id' => $usuario->getKey(),
                'referencia_transporte' => trim($datos['referencia_transporte']),
                'transportista' => isset($datos['transportista']) && trim($datos['transportista']) !== ''
                    ? trim($datos['transportista'])
                    : null,
                'fecha_estimada_arribo' => $datos['fecha_estimada_arribo'] ?? null,
                'estado_actual' => SeguimientoImportacion::ESTADO_PLANIFICADO,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
            ])->save();

            foreach ($ordenesIds as $ordenId) {
                DB::table('seguimiento_importacion_ordenes')->insert([
                    'empresa_id' => $empresaBloqueada->getKey(),
                    'seguimiento_importacion_id' => $seguimiento->getKey(),
                    'orden_compra_id' => $ordenId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->crearEvento(
                $empresaBloqueada,
                $usuario,
                $seguimiento,
                SeguimientoImportacion::ESTADO_PLANIFICADO,
                'Expediente operativo creado.',
                $datos['clave_idempotencia'],
                $hash,
            );

            return ['seguimiento' => $this->cargarDetalle($seguimiento), 'creado' => true];
        });
    }

    public function listar(Empresa $empresa, array $filtros): LengthAwarePaginator
    {
        return $this->consultaListado($empresa, $filtros)
            ->paginate($filtros['por_pagina'] ?? 20)
            ->through(fn (SeguimientoImportacion $seguimiento): array => $this->representar($seguimiento, false));
    }

    /**
     * Devuelve todas las filas filtradas en bloques para exportar sin cargar el resultado completo.
     * El recorrido por ID evita que nuevas altas cambien las páginas durante la descarga.
     */
    public function exportar(Empresa $empresa, array $filtros): LazyCollection
    {
        return $this->consultaListado($empresa, $filtros)
            ->reorder('id', 'desc')
            ->lazyByIdDesc(250, 'id')
            ->map(fn (SeguimientoImportacion $seguimiento): array => $this->representar($seguimiento, false));
    }

    private function consultaListado(Empresa $empresa, array $filtros): Builder
    {
        $consulta = SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->with([
                'proveedor:id,razon_social',
                'ordenes' => fn (BelongsToMany $ordenes) => $ordenes
                    ->select(['ordenes_compra.id', 'numero', 'estado', 'fecha', 'moneda'])
                    ->orderBy('ordenes_compra.id'),
            ])
            ->withCount(['recepciones', 'eventos'])
            ->orderByDesc('id');

        if (isset($filtros['estado'])) {
            $consulta->where('estado_actual', $filtros['estado']);
        }
        if (isset($filtros['buscar'])) {
            $termino = trim($filtros['buscar']);
            $consulta->where(function (Builder $consulta) use ($termino): void {
                $consulta->where('referencia_transporte', 'like', '%'.$termino.'%')
                    ->orWhere('transportista', 'like', '%'.$termino.'%');
            });
        }

        return $consulta;
    }

    public function buscar(Empresa $empresa, int $id): SeguimientoImportacion
    {
        $seguimiento = SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($id)
            ->firstOrFail();

        return $this->cargarDetalle($seguimiento);
    }

    /** @return array{seguimiento: SeguimientoImportacion, creado: bool} */
    public function registrarEvento(Empresa $empresa, User $usuario, int $id, array $datos): array
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $id, $datos): array {
            $seguimiento = $this->bloquearSeguimiento($empresaBloqueada, $id);
            $nota = isset($datos['nota']) && trim($datos['nota']) !== '' ? trim($datos['nota']) : null;
            $estadoSolicitado = $datos['estado'] ?? null;
            $hash = $this->hashSolicitud(['estado' => $estadoSolicitado, 'nota' => $nota]);

            $eventoExistente = $this->eventoPorClave($empresaBloqueada, $seguimiento, $datos['clave_idempotencia']);
            if ($eventoExistente !== null) {
                $this->validarMismoReplay($eventoExistente->solicitud_hash, $hash);

                return ['seguimiento' => $this->cargarDetalle($seguimiento), 'creado' => false];
            }

            if ($estadoSolicitado === null && $nota === null) {
                throw ValidationException::withMessages(['nota' => 'Registra un estado o una nota no vacía.']);
            }

            $estadoEvento = null;
            if ($estadoSolicitado !== null) {
                if ($estadoSolicitado === $seguimiento->estado_actual) {
                    if ($nota === null) {
                        throw new HttpException(409, 'El estado del seguimiento ya tiene ese valor.');
                    }
                } else {
                    $permitidos = self::TRANSICIONES[$seguimiento->estado_actual] ?? [];
                    if (! in_array($estadoSolicitado, $permitidos, true)) {
                        throw new HttpException(409, 'La transición de estado solicitada no está permitida.');
                    }

                    DB::table('seguimientos_importacion')
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('id', $seguimiento->getKey())
                        ->update(['estado_actual' => $estadoSolicitado, 'updated_at' => now()]);
                    $estadoEvento = $estadoSolicitado;
                }
            }

            $this->crearEvento(
                $empresaBloqueada,
                $usuario,
                $seguimiento,
                $estadoEvento,
                $nota,
                $datos['clave_idempotencia'],
                $hash,
            );

            return ['seguimiento' => $this->cargarDetalle($seguimiento->fresh()), 'creado' => true];
        });
    }

    /** @return array{seguimiento: SeguimientoImportacion, creado: bool} */
    public function asociarRecepciones(Empresa $empresa, User $usuario, int $id, array $datos): array
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $id, $datos): array {
            $seguimiento = $this->bloquearSeguimiento($empresaBloqueada, $id);
            $recepcionIds = array_values(array_unique(array_map('intval', $datos['recepcion_compra_ids'])));
            sort($recepcionIds, SORT_NUMERIC);
            $hash = $this->hashSolicitud(['recepcion_compra_ids' => $recepcionIds]);

            $eventoExistente = $this->eventoPorClave($empresaBloqueada, $seguimiento, $datos['clave_idempotencia']);
            if ($eventoExistente !== null) {
                $this->validarMismoReplay($eventoExistente->solicitud_hash, $hash);

                return ['seguimiento' => $this->cargarDetalle($seguimiento), 'creado' => false];
            }

            $recepciones = RecepcionCompra::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereIn('id', $recepcionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_unless($recepciones->count() === count($recepcionIds), 404, 'Una o más recepciones no están disponibles en la empresa activa.');

            $ordenesAsociadas = DB::table('seguimiento_importacion_ordenes')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('seguimiento_importacion_id', $seguimiento->getKey())
                ->pluck('orden_compra_id')
                ->map(fn ($ordenId): int => (int) $ordenId)
                ->all();
            if ($recepciones->contains(fn (RecepcionCompra $recepcion): bool => ! in_array((int) $recepcion->orden_compra_id, $ordenesAsociadas, true))) {
                throw ValidationException::withMessages([
                    'recepcion_compra_ids' => 'Cada recepción debe corresponder a una orden asociada al seguimiento.',
                ]);
            }

            $yaAsociadas = DB::table('seguimiento_importacion_recepciones')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereIn('recepcion_compra_id', $recepcionIds)
                ->exists();
            if ($yaAsociadas) {
                throw new HttpException(409, 'Una o más recepciones ya están asociadas a un seguimiento.');
            }

            foreach ($recepcionIds as $recepcionId) {
                DB::table('seguimiento_importacion_recepciones')->insert([
                    'empresa_id' => $empresaBloqueada->getKey(),
                    'seguimiento_importacion_id' => $seguimiento->getKey(),
                    'recepcion_compra_id' => $recepcionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $referencias = $recepciones->pluck('numero')->implode(', ');
            $this->crearEvento(
                $empresaBloqueada,
                $usuario,
                $seguimiento,
                null,
                'Recepciones vinculadas: '.$referencias.'.',
                $datos['clave_idempotencia'],
                $hash,
            );

            return ['seguimiento' => $this->cargarDetalle($seguimiento), 'creado' => true];
        });
    }

    private function cargarDetalle(SeguimientoImportacion $seguimiento): SeguimientoImportacion
    {
        return SeguimientoImportacion::query()
            ->where('empresa_id', $seguimiento->empresa_id)
            ->whereKey($seguimiento->getKey())
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    public function representar(SeguimientoImportacion $seguimiento, bool $detalle = true): array
    {
        $ordenesRelacionadas = $seguimiento->relationLoaded('ordenes')
            ? $seguimiento->getRelation('ordenes')
            : $seguimiento->ordenes()
                ->select(['ordenes_compra.id', 'numero', 'estado', 'fecha', 'moneda'])
                ->orderBy('ordenes_compra.id')
                ->get();
        $recepcionesRelacionadas = $seguimiento->relationLoaded('recepciones')
            ? $seguimiento->getRelation('recepciones')
            : (! $detalle && array_key_exists('recepciones_count', $seguimiento->getAttributes())
                ? collect()
                : $seguimiento->recepciones()
                    ->select(['recepciones_compra.id', 'orden_compra_id', 'numero', 'fecha'])
                    ->orderBy('recepciones_compra.id')
                    ->get());
        $eventosRelacionados = $seguimiento->relationLoaded('eventos')
            ? $seguimiento->getRelation('eventos')
            : (! $detalle && array_key_exists('eventos_count', $seguimiento->getAttributes())
                ? collect()
                : $seguimiento->eventos()->with('usuario:id,name')->get());
        $proveedor = $seguimiento->relationLoaded('proveedor')
            ? $seguimiento->getRelation('proveedor')
            : $seguimiento->proveedor()->withTrashed()->firstOrFail();

        $ordenes = $ordenesRelacionadas->map(fn (OrdenCompra $orden): array => [
            'id' => (int) $orden->getKey(),
            'numero' => $orden->numero,
            'estado' => $orden->estado,
            'fecha' => $orden->fecha?->format('Y-m-d'),
            'moneda' => $orden->moneda,
        ])->values()->all();

        $representacion = [
            'id' => (int) $seguimiento->getKey(),
            'referencia_transporte' => $seguimiento->referencia_transporte,
            'transportista' => $seguimiento->transportista,
            'fecha_estimada_arribo' => $seguimiento->fecha_estimada_arribo?->format('Y-m-d'),
            'estado_actual' => $seguimiento->estado_actual,
            'proveedor' => [
                'id' => (int) $proveedor->getKey(),
                'razon_social' => $proveedor->razon_social,
            ],
            'ordenes' => $ordenes,
            'cantidad_recepciones' => (int) ($seguimiento->recepciones_count ?? $recepcionesRelacionadas->count()),
            'cantidad_eventos' => (int) ($seguimiento->eventos_count ?? $eventosRelacionados->count()),
        ];

        if (! $detalle) {
            return $representacion;
        }

        $recepcionesRelacionadas->load('ordenCompra:id,numero');
        $representacion['recepciones'] = $recepcionesRelacionadas->map(fn (RecepcionCompra $recepcion): array => [
            'id' => (int) $recepcion->getKey(),
            'numero' => $recepcion->numero,
            'fecha' => $recepcion->fecha?->format('Y-m-d'),
            'orden_compra_id' => (int) $recepcion->orden_compra_id,
            'orden_compra_numero' => $recepcion->ordenCompra?->numero,
        ])->values()->all();
        $representacion['eventos'] = $eventosRelacionados->map(fn (SeguimientoImportacionEvento $evento): array => [
            'id' => (int) $evento->getKey(),
            'estado' => $evento->estado,
            'nota' => $evento->nota,
            'created_at' => $evento->created_at?->toISOString(),
            'usuario' => [
                'id' => (int) $evento->usuario->getKey(),
                'nombre' => $evento->usuario->name,
            ],
        ])->values()->all();

        return $representacion;
    }

    private function crearEvento(
        Empresa $empresa,
        User $usuario,
        SeguimientoImportacion $seguimiento,
        ?string $estado,
        ?string $nota,
        string $claveIdempotencia,
        string $hash,
    ): SeguimientoImportacionEvento {
        $evento = new SeguimientoImportacionEvento;
        $evento->forceFill([
            'empresa_id' => $empresa->getKey(),
            'seguimiento_importacion_id' => $seguimiento->getKey(),
            'usuario_id' => $usuario->getKey(),
            'estado' => $estado,
            'nota' => $nota,
            'clave_idempotencia' => $claveIdempotencia,
            'solicitud_hash' => $hash,
        ])->save();

        return $evento;
    }

    private function bloquearSeguimiento(Empresa $empresa, int $id): SeguimientoImportacion
    {
        return SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function eventoPorClave(Empresa $empresa, SeguimientoImportacion $seguimiento, string $clave): ?SeguimientoImportacionEvento
    {
        return SeguimientoImportacionEvento::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $seguimiento->getKey())
            ->where('clave_idempotencia', $clave)
            ->lockForUpdate()
            ->first();
    }

    private function validarMismoReplay(string $hashExistente, string $hashNuevo): void
    {
        if (! hash_equals($hashExistente, $hashNuevo)) {
            throw new HttpException(409, 'La clave de idempotencia ya se utilizó con otros datos.');
        }
    }

    private function hashSolicitud(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
    }

    /**
     * Todas las operaciones bloquean primero empresa y después sus filas, lo que
     * serializa creación/eventos y hace atómicos el estado, las asociaciones y la auditoría.
     *
     * @template T
     *
     * @param  \Closure(Empresa): T  $operacion
     * @return T
     */
    private function transaccionDeEmpresa(Empresa $empresa, User $usuario, \Closure $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite cambios de seguimiento.');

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
