<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\FormulaProduccionVersion;
use App\Models\OrdenProduccion;
use App\Models\SimulacionCostoProduccionPreliminar;
use App\Models\User;
use App\Services\PoliticaContableService;
use App\Services\PrevisualizacionCostosContablesService;
use App\Services\SimulacionCostoProduccionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SimulacionCostoProduccionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_persiste_snapshot_inmutable_solo_preliminar_y_reintento_idempotente(): void
    {
        [$empresa, $usuario, $orden] = $this->prepararOrden('SIM-COSTO-1');
        $movimientosAntes = $empresa->movimientosInventario()->count();
        $datos = $this->datos();
        $clave = (string) Str::uuid();

        $primera = app(SimulacionCostoProduccionService::class)->crear($empresa, $usuario, $orden->id, $datos, $clave);
        $repetida = app(SimulacionCostoProduccionService::class)->crear($empresa, $usuario, $orden->id, $datos, $clave);

        $this->assertFalse($primera['repetida']);
        $this->assertTrue($repetida['repetida']);
        $this->assertSame($primera['simulacion']->id, $repetida['simulacion']->id);
        $this->assertSame(1, SimulacionCostoProduccionPreliminar::query()->where('empresa_id', $empresa->id)->count());
        $this->assertSame('preliminar_no_contabilizado', $primera['simulacion']->estado);
        $this->assertFalse($primera['simulacion']->snapshot['supuestos']['contabilizacion_definitiva_habilitada']);
        $this->assertFalse($primera['simulacion']->snapshot['supuestos']['asiento_generado']);
        $this->assertFalse($primera['simulacion']->snapshot['supuestos']['inventario_actualizado']);
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
        $this->assertSame(OrdenProduccion::ESTADO_PLANIFICADA, $orden->fresh()->estado);
    }

    public function test_nueva_solicitud_crea_una_version_y_no_edita_la_anterior(): void
    {
        [$empresa, $usuario, $orden] = $this->prepararOrden('SIM-COSTO-2');
        $servicio = app(SimulacionCostoProduccionService::class);
        $primera = $servicio->crear($empresa, $usuario, $orden->id, $this->datos(), (string) Str::uuid())['simulacion'];
        $segundaDatos = [...$this->datos(), 'mano_obra_directa_importe' => '125.0000000000'];
        $segunda = $servicio->crear($empresa, $usuario, $orden->id, $segundaDatos, (string) Str::uuid())['simulacion'];

        $this->assertSame(1, $primera->version);
        $this->assertSame(2, $segunda->version);
        $this->assertSame('100.0000000000', $primera->fresh()->snapshot['entradas_declaradas']['mano_obra_directa_importe']);
        $this->assertSame('125.0000000000', $segunda->snapshot['entradas_declaradas']['mano_obra_directa_importe']);
    }

    public function test_reutilizar_clave_con_datos_distintos_es_rechazado(): void
    {
        [$empresa, $usuario, $orden] = $this->prepararOrden('SIM-COSTO-3');
        $servicio = app(SimulacionCostoProduccionService::class);
        $clave = (string) Str::uuid();
        $servicio->crear($empresa, $usuario, $orden->id, $this->datos(), $clave);

        try {
            $servicio->crear($empresa, $usuario, $orden->id, [...$this->datos(), 'unidades_buenas' => '7.000000'], $clave);
            $this->fail('Se esperaba conflicto por reutilizar una clave con otra solicitud.');
        } catch (ConflictHttpException $excepcion) {
            $this->assertSame(409, $excepcion->getStatusCode());
        }

        $this->assertSame(1, SimulacionCostoProduccionPreliminar::query()->where('empresa_id', $empresa->id)->count());
    }

    public function test_historial_se_aisla_por_empresa_y_no_admite_orden_ajena(): void
    {
        [$empresaA, $usuarioA, $ordenA] = $this->prepararOrden('SIM-COSTO-4A');
        [$empresaB, $usuarioB, $ordenB] = $this->prepararOrden('SIM-COSTO-4B');
        $servicio = app(SimulacionCostoProduccionService::class);
        $servicio->crear($empresaA, $usuarioA, $ordenA->id, $this->datos(), (string) Str::uuid());
        $servicio->crear($empresaB, $usuarioB, $ordenB->id, $this->datos(), (string) Str::uuid());

        $this->assertSame(1, $servicio->historial($empresaA, $ordenA->id)->total());
        $this->assertSame(1, $servicio->historial($empresaB, $ordenB->id)->total());

        $this->expectException(ModelNotFoundException::class);
        $servicio->historial($empresaA, $ordenB->id);
    }

    public function test_rechaza_membresia_inactiva_sin_persistir_snapshot(): void
    {
        [$empresa, $usuario, $orden] = $this->prepararOrden('SIM-COSTO-5');
        $empresa->empresaUsuarios()->where('user_id', $usuario->id)->update(['activo' => false]);

        try {
            app(SimulacionCostoProduccionService::class)->crear($empresa, $usuario, $orden->id, $this->datos(), (string) Str::uuid());
            $this->fail('Una membresia inactiva no debe crear simulaciones.');
        } catch (HttpException $excepcion) {
            $this->assertSame(403, $excepcion->getStatusCode());
        }

        $this->assertSame(0, SimulacionCostoProduccionPreliminar::query()->where('empresa_id', $empresa->id)->count());
    }

    public function test_politica_versionada_modifica_solo_la_simulacion_y_persiste_snapshot_sin_posting(): void
    {
        [$empresa, $usuario, $orden] = $this->prepararOrden('SIM-COSTO-POLITICA');
        $previsualizacion = app(PrevisualizacionCostosContablesService::class);
        $base = $previsualizacion->produccion($empresa, $orden->id, $this->datos());
        $this->assertSame('25.0000000000', $base['costos']['indirectos_fijos_asignados_preliminar']);
        $this->assertFalse($base['politica']['apta_para_inventario']);

        $politica = app(PoliticaContableService::class)->crearVersionBorrador($empresa, $usuario, [
            'produccion' => [
                'metodo_costeo' => 'variable_solo_analisis',
                'indirectos_fijos' => 'actividad_real_solo_analisis',
                'merma_normal' => 'excluir_solo_analisis',
                'merma_anormal' => 'separar_para_revision',
                'wip' => 'sin_wip_declarado',
                'variaciones' => 'comparacion_estandar_solo_analisis',
            ],
        ]);
        $datos = [...$this->datos(), 'wip_final_importe' => '0', 'costo_estandar_unitario_importe' => '10'];
        $idempotencia = (string) Str::uuid();
        $simulacion = app(SimulacionCostoProduccionService::class)->crear($empresa, $usuario, $orden->id, $datos, $idempotencia)['simulacion'];

        $this->assertSame($politica->version, $simulacion->politica_version);
        $this->assertSame('variable_solo_analisis', $simulacion->snapshot['previsualizacion']['politica']['configuracion_produccion_snapshot']['metodo_costeo']);
        $this->assertSame('0.0000000000', $simulacion->snapshot['previsualizacion']['costos']['indirectos_fijos_asignados_preliminar']);
        $this->assertSame('50.0000000000', $simulacion->snapshot['previsualizacion']['costos']['indirectos_fijos_no_asignados']);
        $this->assertSame('40.0000000000', $simulacion->snapshot['previsualizacion']['costos']['variacion_sin_ajuste']['diferencia_vs_costo_terminado_preliminar']);
        $this->assertFalse($simulacion->snapshot['previsualizacion']['contabilizacion_definitiva_habilitada']);
        $this->assertFalse($simulacion->snapshot['previsualizacion']['inventario_actualizado']);
        $this->assertSame(0, $empresa->movimientosInventario()->count());
    }

    public function test_politica_sin_wip_declarado_rechaza_importes_wip_no_cero(): void
    {
        [$empresa, $usuario, $orden] = $this->prepararOrden('SIM-COSTO-SIN-WIP');
        app(PoliticaContableService::class)->crearVersionBorrador($empresa, $usuario, [
            'produccion' => ['wip' => 'sin_wip_declarado'],
        ]);

        $this->expectException(ValidationException::class);
        app(PrevisualizacionCostosContablesService::class)->produccion($empresa, $orden->id, $this->datos());
    }

    private function prepararOrden(string $sufijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa '.$sufijo,
            'numero_documento' => '99'.str_pad((string) random_int(1, 999999999), 9, '0', STR_PAD_LEFT),
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$sufijo,
            'descripcion' => 'Unidad '.$sufijo,
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'PROD-'.$sufijo,
            'nombre' => 'Producto '.$sufijo,
            'tipo' => 'producto',
            'precio_venta' => '1.0000000000',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $formula = FormulaProduccion::query()->forceCreate([
            'empresa_id' => $empresa->id,
            'producto_id' => $producto->id,
            'codigo' => 'FORM-'.$sufijo,
            'nombre' => 'Formula '.$sufijo,
            'activo' => true,
        ]);
        $version = FormulaProduccionVersion::query()->forceCreate([
            'empresa_id' => $empresa->id,
            'formula_id' => $formula->id,
            'numero_version' => 1,
            'rendimiento' => '1.000000',
            'unidad_medida_id' => $unidad->id,
            'estado' => FormulaProduccionVersion::ESTADO_PUBLICADA,
            'publicada_at' => now(),
            'publicada_por' => $usuario->id,
        ]);
        $orden = OrdenProduccion::query()->forceCreate([
            'empresa_id' => $empresa->id,
            'formula_produccion_id' => $formula->id,
            'formula_version_id' => $version->id,
            'producto_id' => $producto->id,
            'unidad_medida_id' => $unidad->id,
            'usuario_id' => $usuario->id,
            'codigo' => 'OP-'.$sufijo,
            'estado' => OrdenProduccion::ESTADO_PLANIFICADA,
            'cantidad_objetivo' => '10.000000',
            'formula_codigo_snapshot' => $formula->codigo,
            'formula_nombre_snapshot' => $formula->nombre,
            'version_numero_snapshot' => 1,
            'version_rendimiento_snapshot' => '1.000000',
            'producto_codigo_snapshot' => $producto->codigo,
            'producto_nombre_snapshot' => $producto->nombre,
            'unidad_codigo_snapshot' => $unidad->codigo,
            'unidad_simbolo_snapshot' => $unidad->simbolo,
        ]);

        return [$empresa, $usuario, $orden];
    }

    private function datos(): array
    {
        return [
            'unidades_procesadas' => '10.000000',
            'unidades_buenas' => '8.000000',
            'capacidad_normal_unidades' => '20.000000',
            'mano_obra_directa_importe' => '100.0000000000',
            'indirectos_variables_importe' => '20.0000000000',
            'indirectos_fijos_incurridos_importe' => '50.0000000000',
            'wip_final_importe' => '20.0000000000',
        ];
    }
}
