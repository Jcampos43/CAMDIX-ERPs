<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\PoliticaContable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PoliticaContableService
{
    public static function predeterminada(): array
    {
        return [
            'marco' => [
                'niif_version' => '2026',
                'pcge_version' => '2026',
                'pcge_vigencia_obligatoria' => '2028-01-01',
                'mapeo_cuentas_verificado' => false,
                'mapeo_cuentas' => [],
            ],
            'inventarios' => [
                'formula_costeo' => 'promedio_ponderado_movil',
                'prueba_deterioro' => 'menor_entre_costo_y_valor_neto_realizable',
            ],
            'produccion' => [
                'metodo_costeo' => 'absorcion',
                'costos_directos' => 'costos_reales_identificables',
                'mano_obra_directa' => 'costo_real_documentado',
                'indirectos_variables' => 'uso_real_documentado',
                'indirectos_fijos' => 'capacidad_normal',
                'merma_normal' => 'distribuir_en_produccion_conforme',
                'merma_anormal' => 'excluir_del_costo_de_inventario',
                'wip' => 'costos_reales_por_etapa_documentada',
                'variaciones' => 'revision_manual_sin_ajuste_automatico',
                'liquidacion_orden' => 'requiere_cuadre_y_revision',
            ],
            'importaciones' => [
                'base_distribucion_por_defecto' => 'valor',
                'bases_distribucion_disponibles' => ['valor', 'cantidad', 'peso', 'volumen'],
                'tributo_recuperable' => 'excluir',
                'tributo_no_recuperable' => 'incluir_si_directamente_atribuible',
                'costos_directamente_atribuibles' => ['flete', 'seguro', 'derechos_arancelarios', 'manipulacion'],
                'almacenamiento_necesario_proceso' => false,
                'otros_costos' => 'requiere_evidencia_de_atribucion_directa',
                'tipo_cambio' => 'snapshot_historico_en_fecha_de_reconocimiento',
            ],
            'moneda_funcional' => [
                'codigo' => null,
                'estado' => 'pendiente_de_validacion_por_empresa',
            ],
            'contabilizacion' => [
                'definitiva_habilitada' => false,
                'motivo_bloqueo' => 'Requiere aprobacion contable y mapeo PCGE verificado.',
            ],
        ];
    }

    public function vigente(Empresa $empresa): array
    {
        $politica = PoliticaContable::query()
            ->where('empresa_id', $empresa->getKey())
            ->orderByDesc('version')
            ->first();

        return [
            'version' => $politica?->version,
            'estado' => $politica?->estado ?? PoliticaContable::ESTADO_BORRADOR,
            'configuracion' => array_replace_recursive(self::predeterminada(), $politica?->configuracion ?? []),
            'contabilizacion_definitiva_habilitada' => false,
            'aprobada' => $politica?->estado === PoliticaContable::ESTADO_APROBADA,
        ];
    }

    /**
     * Registra una nueva version inmutable de borrador. El flujo ordinario nunca aprueba
     * ni habilita contabilizacion; el callback de configuracion no acepta esos campos.
     *
     * @param  array<string, mixed>  $cambios
     */
    public function crearVersionBorrador(Empresa $empresa, User $usuario, array $cambios): PoliticaContable
    {
        $this->combinar(self::predeterminada(), $cambios);

        return DB::transaction(function () use ($empresa, $usuario, $cambios): PoliticaContable {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($empresaBloqueada->activo && $empresaBloqueada->deleted_at === null, 409, 'La empresa no admite cambios de politica.');
            abort_unless(EmpresaUsuario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->where('activo', true)
                ->exists(), 403, 'Se requiere una membresia activa en la empresa.');

            $ultima = PoliticaContable::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();

            $configuracion = $this->combinar($ultima?->configuracion ?? self::predeterminada(), $cambios);

            if ($ultima?->estado === PoliticaContable::ESTADO_BORRADOR) {
                $ultima->forceFill(['estado' => PoliticaContable::ESTADO_REEMPLAZADA])->save();
            }

            return PoliticaContable::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'version' => ($ultima?->version ?? 0) + 1,
                'estado' => PoliticaContable::ESTADO_BORRADOR,
                'configuracion' => $configuracion,
                'contabilizacion_definitiva_habilitada' => false,
                'usuario_id' => $usuario->getKey(),
            ]);
        });
    }

    /** @param array<string, mixed> $cambios */
    private function combinar(array $actual, array $cambios): array
    {
        $actual = array_replace_recursive(self::predeterminada(), $actual);
        $permitidos = ['importaciones', 'produccion'];
        if (array_diff(array_keys($cambios), $permitidos) !== []) {
            throw ValidationException::withMessages(['configuracion' => 'La politica solo admite los campos configurables habilitados.']);
        }

        if (isset($cambios['importaciones'])) {
            $importaciones = $cambios['importaciones'];
            $permitidosImportacion = ['base_distribucion_por_defecto', 'almacenamiento_necesario_proceso'];
            if (! is_array($importaciones) || array_diff(array_keys($importaciones), $permitidosImportacion) !== []) {
                throw ValidationException::withMessages(['configuracion.importaciones' => 'La configuracion de importaciones contiene campos no permitidos.']);
            }

            $base = $importaciones['base_distribucion_por_defecto'] ?? null;
            if ($base !== null && ! in_array($base, ['valor', 'cantidad', 'peso', 'volumen'], true)) {
                throw ValidationException::withMessages(['configuracion.importaciones.base_distribucion_por_defecto' => 'Selecciona valor, cantidad, peso o volumen.']);
            }

            $almacenamiento = $importaciones['almacenamiento_necesario_proceso'] ?? null;
            if ($almacenamiento !== null && ! is_bool($almacenamiento)) {
                throw ValidationException::withMessages(['configuracion.importaciones.almacenamiento_necesario_proceso' => 'El valor debe ser booleano.']);
            }

            $actual['importaciones'] = array_replace($actual['importaciones'], $importaciones);
        }

        if (isset($cambios['produccion'])) {
            $produccion = $cambios['produccion'];
            $permitidosProduccion = ['metodo_costeo', 'indirectos_fijos', 'merma_normal', 'merma_anormal', 'wip', 'variaciones'];
            if (! is_array($produccion) || array_diff(array_keys($produccion), $permitidosProduccion) !== []) {
                throw ValidationException::withMessages(['configuracion.produccion' => 'La configuracion de produccion contiene campos no permitidos.']);
            }

            $opciones = [
                'metodo_costeo' => ['absorcion', 'variable_solo_analisis'],
                'indirectos_fijos' => ['capacidad_normal', 'actividad_real_solo_analisis'],
                'merma_normal' => ['distribuir_en_produccion_conforme', 'excluir_solo_analisis'],
                'merma_anormal' => ['excluir_del_costo_de_inventario', 'separar_para_revision'],
                'wip' => ['costos_reales_por_etapa_documentada', 'sin_wip_declarado'],
                'variaciones' => ['revision_manual_sin_ajuste_automatico', 'comparacion_estandar_solo_analisis'],
            ];

            foreach ($produccion as $campo => $valor) {
                if (! is_string($valor) || ! in_array($valor, $opciones[$campo], true)) {
                    throw ValidationException::withMessages(["configuracion.produccion.$campo" => 'La opcion de politica de produccion no esta permitida.']);
                }
            }

            $actual['produccion'] = array_replace($actual['produccion'], $produccion);
        }

        return $actual;
    }
}
