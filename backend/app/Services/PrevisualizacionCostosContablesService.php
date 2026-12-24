<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\OrdenProduccion;
use App\Models\RecepcionCompra;
use App\Models\SeguimientoImportacion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calcula escenarios informativos. No crea movimientos de inventario, obligaciones ni asientos.
 */
class PrevisualizacionCostosContablesService
{
    private const ESCALA_IMPORTE = 10;

    private const ESCALA_CANTIDAD = 6;

    private const CONCEPTOS_IMPORTACION = [
        'flete', 'seguro', 'derechos_arancelarios', 'tributo_recuperable',
        'tributo_no_recuperable', 'manipulacion', 'almacenamiento',
        'administrativo', 'financiero', 'venta', 'diferencia_cambio', 'otro',
    ];

    public function __construct(
        private readonly ReporteCostosMaterialesProduccionService $costosMateriales,
        private readonly PoliticaContableService $politicas,
    ) {}

    /**
     * @param  array<string, string>  $datos
     * @return array<string, mixed>
     */
    public function produccion(Empresa $empresa, int $ordenId, array $datos): array
    {
        $reporte = $this->costosMateriales->consultar($empresa, $ordenId);
        $orden = OrdenProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($ordenId)
            ->firstOrFail();
        $politicaVigente = $this->politicas->vigente($empresa);
        $configuracion = $politicaVigente['configuracion']['produccion'];

        $materiales = $this->importe($reporte['costo_snapshot_consumido']);
        $mermaRegistrada = $this->importe($reporte['costo_snapshot_merma']);
        $mermaNormal = $this->importe($datos['merma_normal_importe'] ?? '0');
        $mermaAnormal = $this->importe($datos['merma_anormal_importe'] ?? '0');
        abort_unless(
            $mermaNormal->plus($mermaAnormal)->isEqualTo($mermaRegistrada),
            422,
            'Clasifica el importe completo de las mermas operativas como normal o anormal antes de calcular la vista previa.'
        );

        $procesadas = $this->cantidad($datos['unidades_procesadas']);
        $buenas = $this->cantidad($datos['unidades_buenas']);
        $capacidadNormal = $this->cantidad($datos['capacidad_normal_unidades']);
        if (! $capacidadNormal->isGreaterThan('0')) {
            throw ValidationException::withMessages(['capacidad_normal_unidades' => 'La capacidad normal debe ser mayor que cero.']);
        }
        if ($buenas->isGreaterThan($procesadas)) {
            throw ValidationException::withMessages(['unidades_buenas' => 'Las unidades conformes no pueden superar las unidades procesadas.']);
        }

        $manoObra = $this->importe($datos['mano_obra_directa_importe'] ?? '0');
        $indirectosVariables = $this->importe($datos['indirectos_variables_importe'] ?? '0');
        $indirectosFijos = $this->importe($datos['indirectos_fijos_incurridos_importe'] ?? '0');
        $costosAnormales = $this->importe($datos['otros_costos_anormales_importe'] ?? '0');
        $wipInicial = $this->importe($datos['wip_inicial_importe'] ?? '0');
        $wipFinal = $this->importe($datos['wip_final_importe'] ?? '0');

        if ($configuracion['wip'] === 'sin_wip_declarado' && (! $wipInicial->isZero() || ! $wipFinal->isZero())) {
            throw ValidationException::withMessages(['wip_final_importe' => 'La politica seleccionada requiere WIP inicial y final en cero.']);
        }

        $indirectosFijosAsignados = BigDecimal::zero()->toScale(self::ESCALA_IMPORTE);
        if ($configuracion['metodo_costeo'] === 'absorcion') {
            if ($configuracion['indirectos_fijos'] === 'actividad_real_solo_analisis') {
                $indirectosFijosAsignados = $indirectosFijos->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
            } else {
                $actividadAplicable = $procesadas->isLessThan($capacidadNormal) ? $procesadas : $capacidadNormal;
                $indirectosFijosAsignados = $this->dividir(
                    $indirectosFijos->multipliedBy($actividadAplicable),
                    $capacidadNormal
                );
                if ($indirectosFijosAsignados->isGreaterThan($indirectosFijos)) {
                    $indirectosFijosAsignados = $indirectosFijos;
                }
            }
        }
        $indirectosFijosNoAsignados = $indirectosFijos->minus($indirectosFijosAsignados)
            ->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);

        $costoVariableParaPerdidas = $manoObra->plus($indirectosVariables)->plus($indirectosFijosAsignados);
        if ($costosAnormales->isGreaterThan($costoVariableParaPerdidas)) {
            throw ValidationException::withMessages(['otros_costos_anormales_importe' => 'Los costos anormales adicionales superan los costos de conversión informados.']);
        }

        $mermaNormalExcluida = $configuracion['merma_normal'] === 'excluir_solo_analisis'
            ? $mermaNormal
            : BigDecimal::zero()->toScale(self::ESCALA_IMPORTE);
        $costoAcumulado = $wipInicial
            ->plus($materiales)
            ->plus($mermaNormal)
            ->plus($mermaAnormal)
            ->plus($manoObra)
            ->plus($indirectosVariables)
            ->plus($indirectosFijos)
            ->plus($costosAnormales)
            ->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
        $costosExcluidos = $mermaAnormal
            ->plus($costosAnormales)
            ->plus($mermaNormalExcluida)
            ->plus($indirectosFijosNoAsignados)
            ->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
        $costoElegible = $costoAcumulado->minus($costosExcluidos)
            ->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);

        if ($wipFinal->isGreaterThan($costoElegible)) {
            throw ValidationException::withMessages(['wip_final_importe' => 'El WIP final no puede superar el costo preliminar elegible disponible.']);
        }

        $costoTerminado = $costoElegible->minus($wipFinal)
            ->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
        if ($buenas->isZero() && ! $costoTerminado->isZero()) {
            throw ValidationException::withMessages(['unidades_buenas' => 'Sin unidades conformes, el costo remanente debe permanecer como WIP final.']);
        }
        $costoUnitario = $buenas->isZero() ? null : $this->dividir($costoTerminado, $buenas)->__toString();
        $variacion = null;
        if ($configuracion['variaciones'] === 'comparacion_estandar_solo_analisis') {
            if (! isset($datos['costo_estandar_unitario_importe'])) {
                throw ValidationException::withMessages(['costo_estandar_unitario_importe' => 'Indica un costo estandar unitario declarado para comparar el escenario.']);
            }
            if ($buenas->isZero()) {
                throw ValidationException::withMessages(['unidades_buenas' => 'La comparacion requiere unidades conformes mayores que cero.']);
            }
            $costoEstandarUnitario = $this->importe($datos['costo_estandar_unitario_importe']);
            $costoEstandarTotal = $costoEstandarUnitario->multipliedBy($buenas)
                ->toScale(self::ESCALA_IMPORTE, RoundingMode::HalfUp);
            $variacion = [
                'costo_estandar_unitario_declarado' => $this->formatearImporte($costoEstandarUnitario),
                'costo_estandar_total_declarado' => $this->formatearImporte($costoEstandarTotal),
                'diferencia_vs_costo_terminado_preliminar' => $this->formatearImporte($costoTerminado->minus($costoEstandarTotal)),
                'ajuste_automatico' => false,
            ];
        }

        return [
            'orden' => ['id' => $orden->getKey(), 'codigo' => $orden->codigo, 'estado' => $orden->estado],
            'politica' => [
                'version' => $politicaVigente['version'],
                'estado' => $politicaVigente['estado'],
                'configuracion_produccion_snapshot' => $configuracion,
                'apta_para_inventario' => false,
                'revision_manual_merma_anormal_requerida' => $configuracion['merma_anormal'] === 'separar_para_revision',
            ],
            'moneda' => $empresa->codigo_moneda,
            'costos' => [
                'materiales_consumidos_snapshot' => $this->formatearImporte($materiales),
                'merma_normal_informada' => $this->formatearImporte($mermaNormal),
                'merma_normal_incluida_en_escenario' => $this->formatearImporte($mermaNormal->minus($mermaNormalExcluida)),
                'merma_normal_excluida_solo_analisis' => $this->formatearImporte($mermaNormalExcluida),
                'merma_anormal_excluida' => $this->formatearImporte($mermaAnormal),
                'mano_obra_directa' => $this->formatearImporte($manoObra),
                'indirectos_variables' => $this->formatearImporte($indirectosVariables),
                'indirectos_fijos_incurridos' => $this->formatearImporte($indirectosFijos),
                'indirectos_fijos_asignados_preliminar' => $this->formatearImporte($indirectosFijosAsignados),
                'indirectos_fijos_asignados_por_capacidad_normal' => $this->formatearImporte($indirectosFijosAsignados),
                'indirectos_fijos_no_asignados' => $this->formatearImporte($indirectosFijosNoAsignados),
                'otros_costos_anormales_excluidos' => $this->formatearImporte($costosAnormales),
                'wip_inicial_declarado' => $this->formatearImporte($wipInicial),
                'costo_acumulado_preliminar' => $this->formatearImporte($costoAcumulado),
                'costo_elegible_preliminar' => $this->formatearImporte($costoElegible),
                'wip_final_declarado' => $this->formatearImporte($wipFinal),
                'costo_produccion_terminada_preliminar' => $this->formatearImporte($costoTerminado),
                'costo_unitario_terminado_preliminar' => $costoUnitario,
                'variacion_sin_ajuste' => $variacion,
            ],
            'cantidades' => [
                'unidades_procesadas' => $this->formatearCantidad($procesadas),
                'unidades_buenas' => $this->formatearCantidad($buenas),
                'capacidad_normal_unidades' => $this->formatearCantidad($capacidadNormal),
            ],
            'estado' => 'preliminar_no_contabilizado',
            'contabilizacion_definitiva_habilitada' => false,
            'asiento_generado' => false,
            'inventario_actualizado' => false,
            'escenario_solo_analisis' => $configuracion['metodo_costeo'] !== 'absorcion'
                || $configuracion['indirectos_fijos'] !== 'capacidad_normal'
                || $configuracion['merma_normal'] !== 'distribuir_en_produccion_conforme'
                || $configuracion['merma_anormal'] !== 'excluir_del_costo_de_inventario'
                || $configuracion['wip'] !== 'costos_reales_por_etapa_documentada'
                || $configuracion['variaciones'] !== 'revision_manual_sin_ajuste_automatico',
            'advertencia' => 'Los importes, clasificaciones y opciones son datos declarados para escenarios preliminares. Toda variante solo analitica requiere revision profesional; no representa recepcion, liquidacion ni valor inventariable.',
        ];
    }

    /**
     * @param  array{lineas_destino:list<array<string,string>>,conceptos_costos:list<array<string,string>>}  $datos
     * @return array<string, mixed>
     */
    public function importacion(Empresa $empresa, array $datos): array
    {
        $politica = $this->politicas->vigente($empresa);
        $configuracion = $politica['configuracion']['importaciones'];
        $configuracion['tributo_recuperable'] = 'excluir';
        $configuracion['tipo_cambio'] = 'snapshot_historico_en_fecha_de_reconocimiento';
        $lineas = [];
        foreach ($datos['lineas_destino'] as $linea) {
            $lineas[] = [
                'referencia' => $linea['referencia'],
                'bases' => [
                    'valor' => $this->importe($linea['base_valor'] ?? '0'),
                    'cantidad' => $this->cantidad($linea['base_cantidad'] ?? '0'),
                    'peso' => $this->cantidad($linea['base_peso'] ?? '0'),
                    'volumen' => $this->cantidad($linea['base_volumen'] ?? '0'),
                ],
                'costos_asignados' => BigDecimal::zero()->toScale(self::ESCALA_IMPORTE),
            ];
        }

        $incluidos = [];
        $excluidos = [];
        foreach ($datos['conceptos_costos'] as $indice => $costo) {
            if (! in_array($costo['tipo'], self::CONCEPTOS_IMPORTACION, true)) {
                throw ValidationException::withMessages(["conceptos_costos.$indice.tipo" => 'El concepto de costo no es compatible con la vista previa.']);
            }
            $moneda = strtoupper($costo['moneda']);
            $tipoCambio = $this->tipoCambio($moneda, $empresa->codigo_moneda, $costo['tipo_cambio'] ?? null, $indice);
            $importeDocumento = $this->importe($costo['importe']);
            $importeBase = $this->importe($importeDocumento->multipliedBy($tipoCambio)
                ->toScale(self::ESCALA_IMPORTE, RoundingMode::HalfUp));
            $razonExclusion = $this->razonExclusion($costo, $configuracion);
            $baseDistribucion = $costo['base_distribucion'] ?? $configuracion['base_distribucion_por_defecto'];
            if (! in_array($baseDistribucion, $configuracion['bases_distribucion_disponibles'], true)) {
                throw ValidationException::withMessages(["conceptos_costos.$indice.base_distribucion" => 'Base de distribucion no disponible.']);
            }

            $detalle = [
                'tipo' => $costo['tipo'],
                'importe_documento' => $this->formatearImporte($importeDocumento),
                'moneda' => $moneda,
                'tipo_cambio_historico' => $tipoCambio->__toString(),
                'fecha_reconocimiento' => $costo['fecha_reconocimiento'],
                'importe_moneda_base' => $this->formatearImporte($importeBase),
                'base_distribucion' => $baseDistribucion,
                'directamente_atribuible' => ($costo['directamente_atribuible'] ?? false) === true,
            ];

            if ($razonExclusion !== null) {
                $excluidos[] = $detalle + ['motivo' => $razonExclusion];

                continue;
            }

            $denominador = array_reduce(
                $lineas,
                fn (BigDecimal $suma, array $linea): BigDecimal => $suma->plus($linea['bases'][$baseDistribucion]),
                $baseDistribucion === 'valor' ? BigDecimal::zero()->toScale(self::ESCALA_IMPORTE) : BigDecimal::zero()->toScale(self::ESCALA_CANTIDAD)
            );
            if (! $denominador->isGreaterThan('0')) {
                throw ValidationException::withMessages(["conceptos_costos.$indice.base_distribucion" => 'La suma de la base seleccionada debe ser mayor que cero.']);
            }

            $asignado = BigDecimal::zero()->toScale(self::ESCALA_IMPORTE);
            $ultimoIndiceConBase = null;
            foreach ($lineas as $lineaIndice => $linea) {
                if ($linea['bases'][$baseDistribucion]->isGreaterThan('0')) {
                    $ultimoIndiceConBase = $lineaIndice;
                }
            }
            foreach ($lineas as $lineaIndice => &$linea) {
                $baseLinea = $linea['bases'][$baseDistribucion];
                $parte = $lineaIndice === $ultimoIndiceConBase
                    ? $importeBase->minus($asignado)->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary)
                    : ($baseLinea->isZero()
                        ? BigDecimal::zero()->toScale(self::ESCALA_IMPORTE)
                        : $this->dividir($importeBase->multipliedBy($baseLinea), $denominador));
                $linea['costos_asignados'] = $linea['costos_asignados']->plus($parte)->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
                $asignado = $asignado->plus($parte)->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
            }
            unset($linea);
            $incluidos[] = $detalle + ['importe_asignado' => $this->formatearImporte($importeBase)];
        }

        return [
            'moneda_base' => $empresa->codigo_moneda,
            'politica' => [
                'version' => $politica['version'],
                'estado' => $politica['estado'],
                'configuracion_importaciones_snapshot' => $configuracion,
            ],
            'lineas_destino' => array_map(fn (array $linea): array => [
                'referencia' => $linea['referencia'],
                'importe_costos_asignado_preliminar' => $this->formatearImporte($linea['costos_asignados']),
            ], $lineas),
            'costos_incluidos' => $incluidos,
            'costos_excluidos' => $excluidos,
            'total_capitalizable_preliminar' => $this->formatearImporte(array_reduce(
                $lineas,
                fn (BigDecimal $suma, array $linea): BigDecimal => $suma->plus($linea['costos_asignados']),
                BigDecimal::zero()->toScale(self::ESCALA_IMPORTE)
            )),
            'estado' => 'preliminar_no_contabilizado',
            'contabilizacion_definitiva_habilitada' => false,
            'factura_cxp_creada' => false,
            'inventario_actualizado' => false,
            'asiento_generado' => false,
            'advertencia' => 'La vista previa no capitaliza costos ni crea CxP, inventario o asientos. Las opciones de costos no recuperables/otros solo definen un escenario preliminar; valida atribucion, recuperabilidad y tipo de cambio historico con el responsable contable.',
        ];
    }

    /**
     * Deriva exclusivamente cantidades de recepciones ya asociadas a un embarque.
     * El callback de vista previa no escribe registros ni cambia inventario.
     *
     * @param  array{conceptos_costos:list<array<string,mixed>>}  $datos
     * @return array<string, mixed>
     */
    public function importacionDesdeEmbarque(Empresa $empresa, int $embarqueId, array $datos): array
    {
        $embarque = SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($embarqueId)
            ->firstOrFail();
        $recepciones = RecepcionCompra::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', DB::table('seguimiento_importacion_recepciones')
                ->select('recepcion_compra_id')
                ->where('empresa_id', $empresa->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey()))
            ->with(['detalles.detalleCompra', 'detalles.devoluciones'])
            ->orderBy('id')
            ->get();

        if ($recepciones->isEmpty()) {
            throw ValidationException::withMessages([
                'embarque' => 'El embarque aún no tiene recepciones vinculadas para usar como fuente.',
            ]);
        }

        $lineas = [];
        $simbolos = [];
        foreach ($recepciones as $recepcion) {
            foreach ($recepcion->detalles as $detalle) {
                if ($detalle->devoluciones->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'embarque' => 'El embarque incluye una recepción con devoluciones. Usa una base de distribución revisada manualmente.',
                    ]);
                }

                $simbolo = $detalle->detalleCompra?->simbolo_unidad;
                if (! is_string($simbolo) || trim($simbolo) === '') {
                    throw ValidationException::withMessages([
                        'embarque' => 'Una línea de recepción no tiene una unidad de medida verificable.',
                    ]);
                }
                $simbolos[$simbolo] = true;
                $lineas[] = [
                    'referencia' => 'REC-'.$recepcion->getKey().'-DET-'.$detalle->getKey(),
                    'base_cantidad' => (string) $detalle->cantidad,
                ];
            }
        }

        if ($lineas === []) {
            throw ValidationException::withMessages([
                'embarque' => 'El embarque no contiene líneas de recepción para distribuir costos.',
            ]);
        }
        if (count($simbolos) !== 1) {
            $errores = [];
            foreach (array_keys($datos['conceptos_costos']) as $indice) {
                $errores["conceptos_costos.$indice.base_distribucion"] = 'No se puede distribuir por cantidad entre unidades de medida distintas sin una conversión documentada.';
            }
            throw ValidationException::withMessages($errores);
        }

        foreach ($datos['conceptos_costos'] as $indice => &$costo) {
            $base = $costo['base_distribucion'] ?? 'cantidad';
            if ($base !== 'cantidad') {
                throw ValidationException::withMessages([
                    "conceptos_costos.$indice.base_distribucion" => 'El embarque solo aporta cantidades recibidas con una unidad común. Usa la vista manual para valor, peso o volumen.',
                ]);
            }
            $costo['base_distribucion'] = 'cantidad';
        }
        unset($costo);

        $previsualizacion = $this->importacion($empresa, [
            'lineas_destino' => $lineas,
            'conceptos_costos' => $datos['conceptos_costos'],
        ]);
        $previsualizacion['origen'] = [
            'tipo' => 'embarque',
            'id' => (int) $embarque->getKey(),
            'referencia_transporte' => $embarque->referencia_transporte,
            'recepciones' => $recepciones->map(fn (RecepcionCompra $recepcion): array => [
                'id' => (int) $recepcion->getKey(),
                'numero' => $recepcion->numero,
            ])->values()->all(),
            'base_distribucion' => 'cantidad',
            'unidad_medida' => array_key_first($simbolos),
        ];
        $previsualizacion['advertencia'] = 'Simulación basada en cantidades de recepciones vinculadas. No usa costos de producto, peso ni volumen como drivers; no guarda costos, no actualiza inventario ni crea obligaciones o asientos. Confirma conceptos, recuperabilidad, tipo de cambio y política con el responsable contable.';

        return $previsualizacion;
    }

    private function razonExclusion(array $costo, array $configuracion): ?string
    {
        $tipo = $costo['tipo'];
        $directamenteAtribuible = ($costo['directamente_atribuible'] ?? false) === true;

        if ($tipo === 'tributo_recuperable') {
            return 'tributo_recuperable_siempre_excluido';
        }

        if ($tipo === 'tributo_no_recuperable') {
            if ($configuracion['tributo_no_recuperable'] === 'excluir_solo_analisis') {
                return 'tributo_no_recuperable_excluido_por_escenario';
            }

            return $directamenteAtribuible ? null : 'tributo_no_recuperable_sin_atribucion_directa';
        }

        if ($tipo === 'almacenamiento') {
            return (($costo['necesario_para_proceso_siguiente'] ?? false) === true
                && $directamenteAtribuible
                && $configuracion['almacenamiento_necesario_proceso'] === true)
                ? null
                : 'almacenamiento_no_justificado_como_necesario_y_atribuible';
        }

        if ($tipo === 'otro') {
            if ($configuracion['otros_costos'] === 'excluir_solo_analisis') {
                return 'otro_costo_excluido_por_escenario';
            }

            return $directamenteAtribuible ? null : 'otro_costo_sin_evidencia_de_atribucion_directa';
        }

        $siempreExcluidos = [
            'administrativo' => 'costo_administrativo_excluido',
            'financiero' => 'costo_financiero_no_incluido_en_escenario',
            'venta' => 'costo_de_venta_excluido',
            'diferencia_cambio' => 'diferencia_cambiaria_operativa_no_asignada_al_costo',
        ];
        if (isset($siempreExcluidos[$tipo])) {
            return $siempreExcluidos[$tipo];
        }

        if (! in_array($tipo, $configuracion['costos_directamente_atribuibles'], true)) {
            return 'concepto_no_habilitado_como_directamente_atribuible';
        }

        return $directamenteAtribuible ? null : 'costo_sin_evidencia_de_atribucion_directa';
    }

    private function tipoCambio(string $moneda, string $monedaBase, ?string $tipoCambio, int $indice): BigDecimal
    {
        if ($moneda === $monedaBase) {
            if ($tipoCambio !== null && ! BigDecimal::of($tipoCambio)->isEqualTo('1')) {
                throw ValidationException::withMessages(["conceptos_costos.$indice.tipo_cambio" => 'Cuando las monedas coinciden, el tipo de cambio debe ser 1.']);
            }

            return BigDecimal::one()->toScale(10);
        }
        if ($tipoCambio === null || ! BigDecimal::of($tipoCambio)->isGreaterThan('0')) {
            throw ValidationException::withMessages(["conceptos_costos.$indice.tipo_cambio" => 'Se requiere el tipo de cambio historico de moneda base por moneda del concepto.']);
        }

        return BigDecimal::of($tipoCambio)->toScale(10, RoundingMode::Unnecessary);
    }

    private function dividir(BigDecimal $dividendo, BigDecimal $divisor): BigDecimal
    {
        return $dividendo->dividedBy($divisor, self::ESCALA_IMPORTE, RoundingMode::HalfUp)
            ->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
    }

    private function importe(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary);
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(self::ESCALA_CANTIDAD, RoundingMode::Unnecessary);
    }

    private function formatearImporte(BigDecimal $valor): string
    {
        return $valor->toScale(self::ESCALA_IMPORTE, RoundingMode::Unnecessary)->__toString();
    }

    private function formatearCantidad(BigDecimal $valor): string
    {
        return $valor->toScale(self::ESCALA_CANTIDAD, RoundingMode::Unnecessary)->__toString();
    }
}
