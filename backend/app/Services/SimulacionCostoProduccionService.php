<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\OrdenProduccion;
use App\Models\SimulacionCostoProduccionPreliminar;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SimulacionCostoProduccionService
{
    public function __construct(private readonly PrevisualizacionCostosContablesService $previsualizaciones) {}

    public function historial(Empresa $empresa, int $ordenId, int $porPagina = 20): LengthAwarePaginator
    {
        $this->ordenDeEmpresa($empresa, $ordenId);

        return SimulacionCostoProduccionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('orden_produccion_id', $ordenId)
            ->orderByDesc('version')
            ->paginate($porPagina);
    }

    /**
     * Guarda una instantanea versionada de la vista previa existente.
     * El callback de calculo solo lee snapshots y no crea asientos, recepciones ni movimientos de inventario.
     * Los cambios de este servicio usan la conexion de la transaccion; no deben añadirse efectos externos
     * irreversibles antes del commit.
     *
     * @param  array<string, string>  $datos
     * @return array{simulacion:SimulacionCostoProduccionPreliminar,repetida:bool}
     */
    public function crear(
        Empresa $empresa,
        User $usuario,
        int $ordenId,
        array $datos,
        string $claveIdempotencia,
    ): array {
        return DB::transaction(function () use ($empresa, $usuario, $ordenId, $datos, $claveIdempotencia): array {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($empresaBloqueada->activo, 403, 'La empresa no esta activa.');

            $membresia = DB::table('empresa_usuario')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->where('activo', true)
                ->lockForUpdate()
                ->first();
            abort_unless($membresia !== null, 403, 'Se requiere una membresia activa en la empresa.');

            $orden = OrdenProduccion::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($ordenId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($orden->estado !== OrdenProduccion::ESTADO_CANCELADA, 409, 'No se puede simular el costo de una orden cancelada.');

            $hashSolicitud = $this->hashCanonico([
                'orden_id' => $ordenId,
                'datos' => $datos,
            ]);
            $existente = SimulacionCostoProduccionPreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->first();

            if ($existente !== null) {
                if ($existente->hash_solicitud !== $hashSolicitud || $existente->orden_produccion_id !== $ordenId) {
                    throw new ConflictHttpException('La clave de idempotencia ya se utilizo con una solicitud diferente.');
                }

                return ['simulacion' => $existente, 'repetida' => true];
            }

            $previsualizacion = $this->previsualizaciones->produccion($empresaBloqueada, $ordenId, $datos);
            $version = (int) SimulacionCostoProduccionPreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('orden_produccion_id', $ordenId)
                ->max('version') + 1;
            $snapshot = [
                'entradas_declaradas' => $datos,
                'previsualizacion' => $previsualizacion,
                'supuestos' => [
                    'mano_obra_directa_indirectos_capacidad_y_wip_son_declaraciones_del_usuario' => true,
                    'politica_contable_aprobada' => false,
                    'liquidacion_real' => false,
                    'contabilizacion_definitiva_habilitada' => false,
                    'asiento_generado' => false,
                    'inventario_actualizado' => false,
                ],
            ];
            $hashSnapshot = $this->hashCanonico($snapshot);
            $simulacion = SimulacionCostoProduccionPreliminar::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'orden_produccion_id' => $ordenId,
                'usuario_id' => $usuario->getKey(),
                'version' => $version,
                'politica_version' => $previsualizacion['politica']['version'] ?? null,
                'estado' => 'preliminar_no_contabilizado',
                'clave_idempotencia' => $claveIdempotencia,
                'hash_solicitud' => $hashSolicitud,
                'hash_snapshot' => $hashSnapshot,
                'snapshot' => $snapshot,
                'created_at' => now(),
            ]);

            return ['simulacion' => $simulacion, 'repetida' => false];
        }, attempts: 3);
    }

    private function ordenDeEmpresa(Empresa $empresa, int $ordenId): OrdenProduccion
    {
        return OrdenProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($ordenId)
            ->firstOrFail();
    }

    private function hashCanonico(array $contenido): string
    {
        $normalizado = $this->normalizar($contenido);

        return hash('sha256', json_encode($normalizado, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function normalizar(array $contenido): array
    {
        if (! array_is_list($contenido)) {
            ksort($contenido);
        }

        foreach ($contenido as $clave => $valor) {
            if (is_array($valor)) {
                $contenido[$clave] = $this->normalizar($valor);
            }
        }

        return $contenido;
    }
}
