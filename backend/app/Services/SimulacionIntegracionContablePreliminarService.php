<?php

namespace App\Services;

use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\ReglaIntegracionContablePreliminar;
use App\Models\SimulacionIntegracionContablePreliminar;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SimulacionIntegracionContablePreliminarService
{
    /**
     * Create a versioned, immutable hypothetical simulation. It never executes the
     * integration rule or creates a voucher. All database writes stay inside this
     * connection and transaction; no external effects are performed before commit.
     *
     * @return array{simulacion: SimulacionIntegracionContablePreliminar, repetida: bool}
     */
    public function simular(Empresa $empresa, User $usuario, int $reglaId, array $datos): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $reglaId, $datos): array {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $regla = ReglaIntegracionContablePreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($reglaId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($regla->estado_revision !== ReglaIntegracionContablePreliminar::ESTADO_REVISION_PENDIENTE) {
                throw ValidationException::withMessages([
                    'regla' => 'Solo se pueden simular reglas que continúan pendientes de validación profesional.',
                ]);
            }

            $cuentas = CuentaContable::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereIn('id', [$regla->cuenta_debe_id, $regla->cuenta_haber_id])
                ->where('activo', true)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (CuentaContable $cuenta): int => (int) $cuenta->getKey());

            if ((int) $regla->cuenta_debe_id === (int) $regla->cuenta_haber_id || $cuentas->count() !== 2) {
                throw ValidationException::withMessages([
                    'regla' => 'La regla no puede simularse porque sus dos cuentas deben estar activas y pertenecer a la empresa actual.',
                ]);
            }

            $cuentaDebe = $cuentas->get((int) $regla->cuenta_debe_id);
            $cuentaHaber = $cuentas->get((int) $regla->cuenta_haber_id);
            $politica = app(PoliticaContableService::class)->vigente($empresaBloqueada);
            $snapshotCuentas = [
                'debe' => [
                    'id' => (int) $cuentaDebe->getKey(),
                    'codigo' => $cuentaDebe->codigo,
                    'nombre' => $cuentaDebe->nombre,
                    'activo' => (bool) $cuentaDebe->activo,
                ],
                'haber' => [
                    'id' => (int) $cuentaHaber->getKey(),
                    'codigo' => $cuentaHaber->codigo,
                    'nombre' => $cuentaHaber->nombre,
                    'activo' => (bool) $cuentaHaber->activo,
                ],
            ];
            $hashCuentas = $this->huella($snapshotCuentas);
            $snapshotRegla = [
                'id' => (int) $regla->getKey(),
                'empresa_id' => (int) $empresaBloqueada->getKey(),
                'codigo' => $regla->codigo,
                'nombre' => $regla->nombre,
                'descripcion' => $regla->descripcion,
                'modulo_origen' => $regla->modulo_origen,
                'evento_origen' => $regla->evento_origen,
                'estado_revision' => $regla->estado_revision,
                'activada' => false,
                'cuentas' => $snapshotCuentas,
                'politica_contable' => [
                    'version' => $politica['version'],
                    'estado' => $politica['estado'],
                    'configuracion' => $politica['configuracion'],
                    'contabilizacion_definitiva_habilitada' => false,
                ],
                'actualizada_en' => $regla->updated_at?->toISOString(),
            ];
            $hashRegla = $this->huella($snapshotRegla);
            $importe = BigDecimal::of((string) $datos['importe_referencia'])->toScale(2)->__toString();
            $descripcion = isset($datos['descripcion_hipotetica']) && trim((string) $datos['descripcion_hipotetica']) !== ''
                ? trim((string) $datos['descripcion_hipotetica'])
                : null;
            $contenidoSolicitud = [
                'hash_regla' => $hashRegla,
                'hash_cuentas' => $hashCuentas,
                'fecha_supuesto' => $datos['fecha_supuesto'],
                'codigo_moneda' => $datos['codigo_moneda'],
                'importe_referencia' => $importe,
                'descripcion_hipotetica' => $descripcion,
            ];
            $hashSolicitud = $this->huella($contenidoSolicitud);

            $existente = SimulacionIntegracionContablePreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', trim((string) $datos['clave_idempotencia']))
                ->first();

            if ($existente !== null) {
                if (! hash_equals($existente->hash_solicitud, $hashSolicitud)) {
                    throw new ConflictHttpException('La clave de idempotencia ya se utilizó con otro contenido de simulación.');
                }

                return ['simulacion' => $existente, 'repetida' => true];
            }

            $lineas = [
                [
                    'lado' => 'debe',
                    'cuenta_contable_id' => (int) $cuentaDebe->getKey(),
                    'cuenta_codigo' => $cuentaDebe->codigo,
                    'cuenta_nombre' => $cuentaDebe->nombre,
                    'debe' => $importe,
                    'haber' => '0.00',
                    'codigo_moneda' => $datos['codigo_moneda'],
                ],
                [
                    'lado' => 'haber',
                    'cuenta_contable_id' => (int) $cuentaHaber->getKey(),
                    'cuenta_codigo' => $cuentaHaber->codigo,
                    'cuenta_nombre' => $cuentaHaber->nombre,
                    'debe' => '0.00',
                    'haber' => $importe,
                    'codigo_moneda' => $datos['codigo_moneda'],
                ],
            ];
            $version = (int) (SimulacionIntegracionContablePreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('regla_integracion_contable_preliminar_id', $regla->getKey())
                ->max('version') ?? 0) + 1;

            $simulacion = SimulacionIntegracionContablePreliminar::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'regla_integracion_contable_preliminar_id' => $regla->getKey(),
                'version' => $version,
                'clave_idempotencia' => trim((string) $datos['clave_idempotencia']),
                'hash_solicitud' => $hashSolicitud,
                'hash_regla' => $hashRegla,
                'hash_cuentas' => $hashCuentas,
                'fecha_supuesto' => $datos['fecha_supuesto'],
                'codigo_moneda' => $datos['codigo_moneda'],
                'importe_referencia' => $importe,
                'descripcion_hipotetica' => $descripcion,
                'snapshot_regla' => $snapshotRegla,
                'lineas_snapshot' => $lineas,
                'usuario_crea_id' => $usuario->getKey(),
            ]);

            return ['simulacion' => $simulacion, 'repetida' => false];
        });
    }

    public function simulaciones(Empresa $empresa, int $reglaId, int $porPagina = 25): LengthAwarePaginator
    {
        return SimulacionIntegracionContablePreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('regla_integracion_contable_preliminar_id', $reglaId)
            ->orderByDesc('version')
            ->paginate($porPagina);
    }

    private function huella(array $contenido): string
    {
        return hash('sha256', json_encode($contenido, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
