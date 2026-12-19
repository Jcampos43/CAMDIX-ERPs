<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\OrdenProduccion;
use App\Models\OrdenProduccionComponente;
use App\Models\ReservaMaterialProduccion;
use App\Models\User;
use App\Support\EstadoReservaMaterialProduccion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ReservaMaterialProduccionService
{
    private const ESTADOS_ACTIVOS = ['activa', 'parcial'];

    public function __construct(private readonly ReservaInventarioService $inventario) {}

    /**
     * Reserva una asignacion de un componente snapshot en un almacen, sin cambiar el saldo fisico.
     * El bloqueo por empresa serializa solicitudes con el flujo de inventario existente.
     *
     * @param  array{componente_id:int,almacen_id:int,cantidad:string,clave_idempotencia:string}  $datos
     * @return array{reserva:ReservaMaterialProduccion,repetida:bool}
     */
    public function reservar(Empresa $empresa, User $usuario, int $ordenId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        if (! $cantidad->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad reservada debe ser mayor que cero.']);
        }

        $clave = trim($datos['clave_idempotencia']);
        if ($clave === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacia.']);
        }
        $hash = $this->hash([
            'reservar', $ordenId, (int) $datos['componente_id'], (int) $datos['almacen_id'], (string) $cantidad,
        ]);

        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $datos, $cantidad, $clave, $hash): array {
            abort_unless(Schema::hasTable('reservas_materiales_produccion'), 503, 'La migracion de reservas de materiales aun no esta aplicada.');
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite reservas de materiales.');
            $this->validarMembresiaActiva($bloqueada, $usuario);

            $existente = ReservaMaterialProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se uso con otra reserva.');

                return ['reserva' => $existente, 'repetida' => true];
            }

            abort_if(DB::table('reservas_materiales_produccion_eventos')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)
                ->exists(), 409, 'La clave de idempotencia ya se uso para liberar otra reserva.');

            $orden = OrdenProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($ordenId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(in_array($orden->estado, [OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO], true), 409, 'La orden no admite reservas de materiales.');

            $componente = OrdenProduccionComponente::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $orden->getKey())
                ->whereKey($datos['componente_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $producto = $bloqueada->productos()
                ->whereKey($componente->producto_id)
                ->where('tipo', 'producto')
                ->where('controla_existencias', true)
                ->where('activo', true)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->firstOrFail();
            $almacen = $bloqueada->almacenes()
                ->whereKey($datos['almacen_id'])
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            $reservasComponente = DB::table('reservas_materiales_produccion')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $orden->getKey())
                ->where('componente_id', $componente->getKey())
                ->whereIn('estado', self::ESTADOS_ACTIVOS)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $yaReservada = BigDecimal::zero()->toScale(6);
            foreach ($reservasComponente as $reserva) {
                $yaReservada = $yaReservada->plus($this->restante($reserva));
            }
            $pendienteComponente = BigDecimal::of((string) $componente->cantidad_requerida)->minus($yaReservada);
            abort_if(! $pendienteComponente->isGreaterThan('0'), 409, 'El requerimiento del componente ya esta completamente reservado.');
            abort_if($cantidad->isGreaterThan($pendienteComponente), 409, 'La reserva supera el requerimiento pendiente del componente en esta orden.');

            $existencia = $bloqueada->existenciasAlmacen()
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->lockForUpdate()
                ->first();
            $fisico = $this->cantidad((string) ($existencia?->cantidad ?? '0'));
            $reservado = $this->inventario->sumarReservas(
                (int) $bloqueada->getKey(),
                (int) $almacen->getKey(),
                (int) $producto->getKey(),
            );
            $disponible = ($producto->controla_lotes || $producto->controla_series || $producto->controla_vencimientos)
                ? $this->inventario->cantidadDisponibleTrazable($bloqueada, (int) $producto->getKey(), (int) $almacen->getKey())
                : $fisico->minus($reservado);
            if ($producto->controla_series && ! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)) {
                throw ValidationException::withMessages(['cantidad' => 'Los materiales serializados solo admiten cantidades enteras.']);
            }
            abort_if(! $disponible->isGreaterThan('0') || $cantidad->isGreaterThan($disponible), 409, 'No hay existencias disponibles suficientes despues de considerar las reservas activas.');

            $atributosReserva = [
                'empresa_id' => $bloqueada->getKey(),
                'orden_produccion_id' => $orden->getKey(),
                'componente_id' => $componente->getKey(),
                'producto_id' => $producto->getKey(),
                'almacen_id' => $almacen->getKey(),
                'usuario_id' => $usuario->getKey(),
                'cantidad_reservada' => (string) $cantidad,
                'cantidad_consumida' => '0.000000',
                'cantidad_liberada' => '0.000000',
                'estado' => 'activa',
                'clave_idempotencia' => $clave,
                'hash_solicitud' => $hash,
            ];
            if (Schema::hasColumn('reservas_materiales_produccion', 'cantidad_mermada')) {
                $atributosReserva['cantidad_mermada'] = '0.000000';
            }

            $reserva = new ReservaMaterialProduccion;
            $reserva->forceFill($atributosReserva)->save();

            $this->registrarEvento($bloqueada, $usuario, $reserva, 'creada', $cantidad, $clave, $hash, null);

            return ['reserva' => $reserva->load(['componente', 'producto', 'almacen', 'eventos']), 'repetida' => false];
        });
    }

    /**
     * Libera parcial o totalmente una reserva sin borrar su historial.
     *
     * @param  array{cantidad:string,motivo:string,clave_idempotencia:string}  $datos
     * @return array{reserva:ReservaMaterialProduccion,repetida:bool}
     */
    public function liberar(Empresa $empresa, User $usuario, int $ordenId, int $reservaId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        if (! $cantidad->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad liberada debe ser mayor que cero.']);
        }
        $motivo = trim($datos['motivo']);
        $clave = trim($datos['clave_idempotencia']);
        if ($clave === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacia.']);
        }
        $hash = $this->hash(['liberar', $ordenId, $reservaId, (string) $cantidad, $motivo]);

        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $reservaId, $cantidad, $motivo, $clave, $hash): array {
            abort_unless(Schema::hasTable('reservas_materiales_produccion'), 503, 'La migracion de reservas de materiales aun no esta aplicada.');
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite liberar reservas de materiales.');
            $this->validarMembresiaActiva($bloqueada, $usuario);

            $eventoExistente = DB::table('reservas_materiales_produccion_eventos')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)
                ->lockForUpdate()
                ->first();
            if ($eventoExistente !== null) {
                abort_unless(hash_equals((string) $eventoExistente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se uso con otra liberacion.');

                return [
                    'reserva' => ReservaMaterialProduccion::query()
                        ->where('empresa_id', $bloqueada->getKey())
                        ->where('orden_produccion_id', $ordenId)
                        ->whereKey($eventoExistente->reserva_material_id)
                        ->with(['componente', 'producto', 'almacen', 'eventos'])
                        ->firstOrFail(),
                    'repetida' => true,
                ];
            }

            abort_if(ReservaMaterialProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $clave)
                ->exists(), 409, 'La clave de idempotencia ya se uso para crear otra reserva.');

            $orden = OrdenProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($ordenId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(in_array($orden->estado, [OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO], true), 409, 'La orden no admite liberar reservas de materiales.');

            $reserva = ReservaMaterialProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $orden->getKey())
                ->whereKey($reservaId)
                ->lockForUpdate()
                ->firstOrFail();
            $restante = $this->restante($reserva);
            abort_if(! $restante->isGreaterThan('0'), 409, 'La reserva ya fue liberada.');
            abort_if($cantidad->isGreaterThan($restante), 409, 'La cantidad liberada supera el saldo activo de la reserva.');

            $liberada = $this->cantidad((string) $reserva->cantidad_liberada)->plus($cantidad);
            $consumida = $this->cantidad((string) $reserva->cantidad_consumida);
            $mermada = $this->cantidad((string) ($reserva->cantidad_mermada ?? '0'));
            DB::table('reservas_materiales_produccion')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('id', $reserva->getKey())
                ->update([
                    'cantidad_liberada' => (string) $liberada,
                    'estado' => EstadoReservaMaterialProduccion::calcular(
                        (string) $reserva->cantidad_reservada,
                        (string) $consumida,
                        (string) $mermada,
                        (string) $liberada,
                    ),
                    'updated_at' => now(),
                ]);
            $reserva->refresh();

            $this->registrarEvento($bloqueada, $usuario, $reserva, 'liberada', $cantidad, $clave, $hash, $motivo);

            return ['reserva' => $reserva->load(['componente', 'producto', 'almacen', 'eventos']), 'repetida' => false];
        });
    }

    /** @return list<ReservaMaterialProduccion> */
    public function listar(Empresa $empresa, int $ordenId): array
    {
        abort_unless(Schema::hasTable('reservas_materiales_produccion'), 503, 'La migracion de reservas de materiales aun no esta aplicada.');

        return ReservaMaterialProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('orden_produccion_id', $ordenId)
            ->with(['componente', 'producto', 'almacen', 'eventos'])
            ->orderBy('id')
            ->get()
            ->all();
    }

    private function registrarEvento(
        Empresa $empresa,
        User $usuario,
        ReservaMaterialProduccion $reserva,
        string $tipo,
        BigDecimal $cantidad,
        string $clave,
        string $hash,
        ?string $motivo,
    ): void {
        DB::table('reservas_materiales_produccion_eventos')->insert([
            'empresa_id' => $empresa->getKey(),
            'reserva_material_id' => $reserva->getKey(),
            'usuario_id' => $usuario->getKey(),
            'tipo' => $tipo,
            'cantidad' => (string) $cantidad,
            'clave_idempotencia' => $clave,
            'hash_solicitud' => $hash,
            'motivo' => $motivo,
            'created_at' => now(),
        ]);
    }

    private function validarMembresiaActiva(Empresa $empresa, User $usuario): void
    {
        $membresia = EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())
            ->lockForUpdate()
            ->first();
        abort_unless($membresia?->activo, 403, 'Se requiere una membresia activa en la empresa.');
    }

    private function restante(object $reserva): BigDecimal
    {
        return $this->cantidad((string) $reserva->cantidad_reservada)
            ->minus($this->cantidad((string) ($reserva->cantidad_consumida ?? '0')))
            ->minus($this->cantidad((string) ($reserva->cantidad_mermada ?? '0')))
            ->minus($this->cantidad((string) $reserva->cantidad_liberada));
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::Unnecessary);
    }

    /** @param array<int, int|string> $datos */
    private function hash(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
