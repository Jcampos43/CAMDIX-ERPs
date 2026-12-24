<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\PoliticaContableService;
use App\Services\PrevisualizacionCostosContablesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PrevisualizacionCostosContablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_distribuye_costos_por_valor_cantidad_peso_y_volumen_y_excluye_impuestos_recuperables(): void
    {
        $empresa = $this->crearEmpresa('20990000201');
        $resultado = app(PrevisualizacionCostosContablesService::class)->importacion($empresa, [
            'lineas_destino' => [
                ['referencia' => 'LINEA-A', 'base_valor' => '300', 'base_cantidad' => '1', 'base_peso' => '100', 'base_volumen' => '1'],
                ['referencia' => 'LINEA-B', 'base_valor' => '100', 'base_cantidad' => '3', 'base_peso' => '300', 'base_volumen' => '3'],
            ],
            'conceptos_costos' => [
                $this->costo('flete', '100', 'PEN', 'valor'),
                $this->costo('seguro', '40', 'PEN', 'cantidad'),
                $this->costo('derechos_arancelarios', '20', 'PEN', 'peso'),
                $this->costo('manipulacion', '8', 'PEN', 'volumen'),
                $this->costo('tributo_recuperable', '18', 'PEN', 'valor'),
            ],
        ]);

        $this->assertSame('92.0000000000', $resultado['lineas_destino'][0]['importe_costos_asignado_preliminar']);
        $this->assertSame('76.0000000000', $resultado['lineas_destino'][1]['importe_costos_asignado_preliminar']);
        $this->assertSame('168.0000000000', $resultado['total_capitalizable_preliminar']);
        $this->assertCount(4, $resultado['costos_incluidos']);
        $this->assertSame('tributo_recuperable_siempre_excluido', $resultado['costos_excluidos'][0]['motivo']);
        $this->assertFalse($resultado['inventario_actualizado']);
        $this->assertFalse($resultado['contabilizacion_definitiva_habilitada']);
    }

    public function test_convierte_con_tipo_de_cambio_historico_y_conserva_residuo_de_redondeo(): void
    {
        $empresa = $this->crearEmpresa('20990000202');
        $resultado = app(PrevisualizacionCostosContablesService::class)->importacion($empresa, [
            'lineas_destino' => [
                ['referencia' => 'PESO-1', 'base_valor' => '1', 'base_peso' => '1'],
                ['referencia' => 'PESO-2', 'base_valor' => '1', 'base_peso' => '2'],
                ['referencia' => 'PESO-3', 'base_valor' => '1', 'base_peso' => '3'],
            ],
            'conceptos_costos' => [[
                'tipo' => 'seguro',
                'importe' => '10.01',
                'moneda' => 'USD',
                'tipo_cambio' => '3.75',
                'fecha_reconocimiento' => '2026-12-19',
                'base_distribucion' => 'peso',
                'directamente_atribuible' => true,
            ]],
        ]);

        $montos = array_column($resultado['lineas_destino'], 'importe_costos_asignado_preliminar');
        $this->assertSame('37.5375000000', $resultado['total_capitalizable_preliminar']);
        $this->assertSame('6.2562500000', $montos[0]);
        $this->assertSame('12.5125000000', $montos[1]);
        $this->assertSame('18.7687500000', $montos[2]);
        $this->assertSame('3.7500000000', $resultado['costos_incluidos'][0]['tipo_cambio_historico']);
        $this->assertSame('2026-12-19', $resultado['costos_incluidos'][0]['fecha_reconocimiento']);
    }

    public function test_excluye_almacenamiento_por_defecto_y_lo_incluye_solo_si_la_politica_y_el_proceso_lo_justifican(): void
    {
        $empresa = $this->crearEmpresa('20990000203');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);

        $datos = [
            'lineas_destino' => [['referencia' => 'ITEM-1', 'base_valor' => '1']],
            'conceptos_costos' => [[
                'tipo' => 'almacenamiento',
                'importe' => '12',
                'moneda' => 'PEN',
                'fecha_reconocimiento' => '2026-12-19',
                'base_distribucion' => 'valor',
                'directamente_atribuible' => true,
                'necesario_para_proceso_siguiente' => true,
            ]],
        ];
        $servicio = app(PrevisualizacionCostosContablesService::class);

        $sinConfiguracion = $servicio->importacion($empresa, $datos);
        $this->assertSame('almacenamiento_no_justificado_como_necesario_y_atribuible', $sinConfiguracion['costos_excluidos'][0]['motivo']);

        app(PoliticaContableService::class)->crearVersionBorrador($empresa, $usuario, [
            'importaciones' => ['almacenamiento_necesario_proceso' => true],
        ]);
        $conConfiguracion = $servicio->importacion($empresa, $datos);
        $this->assertSame('12.0000000000', $conConfiguracion['total_capitalizable_preliminar']);
        $this->assertCount(1, $conConfiguracion['costos_incluidos']);
    }

    public function test_opciones_versionadas_de_importacion_cambian_el_escenario_sin_generar_efectos_definitivos(): void
    {
        $empresa = $this->crearEmpresa('20990000206');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        $datos = [
            'lineas_destino' => [['referencia' => 'ITEM-IMPORTADO', 'base_valor' => '1']],
            'conceptos_costos' => [
                $this->costo('flete', '100', 'PEN', 'valor'),
                $this->costo('tributo_no_recuperable', '10', 'PEN', 'valor'),
                $this->costo('otro', '5', 'PEN', 'valor'),
                $this->costo('tributo_recuperable', '25', 'PEN', 'valor'),
            ],
        ];
        $servicio = app(PrevisualizacionCostosContablesService::class);

        $predeterminado = $servicio->importacion($empresa, $datos);
        $this->assertSame('115.0000000000', $predeterminado['total_capitalizable_preliminar']);
        $this->assertSame('tributo_recuperable_siempre_excluido', $predeterminado['costos_excluidos'][0]['motivo']);

        app(PoliticaContableService::class)->crearVersionBorrador($empresa, $usuario, [
            'importaciones' => [
                'tributo_no_recuperable' => 'excluir_solo_analisis',
                'costos_directamente_atribuibles' => [],
                'otros_costos' => 'excluir_solo_analisis',
            ],
        ]);

        $escenario = $servicio->importacion($empresa, $datos);
        $this->assertSame($escenario, $servicio->importacion($empresa, $datos));
        $this->assertSame('0.0000000000', $escenario['total_capitalizable_preliminar']);
        $this->assertSame(1, $escenario['politica']['version']);
        $this->assertSame('excluir_solo_analisis', $escenario['politica']['configuracion_importaciones_snapshot']['tributo_no_recuperable']);
        $this->assertSame([], $escenario['politica']['configuracion_importaciones_snapshot']['costos_directamente_atribuibles']);
        $this->assertSame('excluir_solo_analisis', $escenario['politica']['configuracion_importaciones_snapshot']['otros_costos']);
        $this->assertSame('excluir', $escenario['politica']['configuracion_importaciones_snapshot']['tributo_recuperable']);
        $this->assertSame('snapshot_historico_en_fecha_de_reconocimiento', $escenario['politica']['configuracion_importaciones_snapshot']['tipo_cambio']);
        $this->assertFalse($escenario['contabilizacion_definitiva_habilitada']);
        $this->assertFalse($escenario['factura_cxp_creada']);
        $this->assertFalse($escenario['inventario_actualizado']);
        $this->assertFalse($escenario['asiento_generado']);
        $motivosExclusion = array_column($escenario['costos_excluidos'], 'motivo', 'tipo');
        $this->assertSame('tributo_no_recuperable_excluido_por_escenario', $motivosExclusion['tributo_no_recuperable']);
        $this->assertSame('concepto_no_habilitado_como_directamente_atribuible', $motivosExclusion['flete']);
        $this->assertSame('otro_costo_excluido_por_escenario', $motivosExclusion['otro']);
        $this->assertSame('tributo_recuperable_siempre_excluido', $motivosExclusion['tributo_recuperable']);

        $otraEmpresa = $this->crearEmpresa('20990000207');
        $otroUsuario = User::factory()->create();
        $otroUsuario->empresas()->attach($otraEmpresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(PoliticaContableService::class)->crearVersionBorrador($otraEmpresa, $otroUsuario, [
            'importaciones' => ['tributo_no_recuperable' => 'incluir_si_directamente_atribuible'],
        ]);
        $escenarioOtraEmpresa = $servicio->importacion($otraEmpresa, $datos);
        $this->assertSame('115.0000000000', $escenarioOtraEmpresa['total_capitalizable_preliminar']);
        $this->assertSame('incluir_si_directamente_atribuible', $escenarioOtraEmpresa['politica']['configuracion_importaciones_snapshot']['tributo_no_recuperable']);
    }

    public function test_rechaza_tipo_de_cambio_ausente_para_moneda_distinta(): void
    {
        $empresa = $this->crearEmpresa('20990000204');

        $this->expectException(ValidationException::class);
        app(PrevisualizacionCostosContablesService::class)->importacion($empresa, [
            'lineas_destino' => [['referencia' => 'ITEM-1', 'base_valor' => '1']],
            'conceptos_costos' => [[
                'tipo' => 'flete',
                'importe' => '1',
                'moneda' => 'USD',
                'fecha_reconocimiento' => '2026-12-19',
                'directamente_atribuible' => true,
            ]],
        ]);
    }

    public function test_no_asigna_residuo_de_redondeo_a_una_linea_sin_base(): void
    {
        $empresa = $this->crearEmpresa('20990000205');
        $resultado = app(PrevisualizacionCostosContablesService::class)->importacion($empresa, [
            'lineas_destino' => [
                ['referencia' => 'CON-PESO', 'base_valor' => '1', 'base_peso' => '1'],
                ['referencia' => 'CON-PESO-2', 'base_valor' => '1', 'base_peso' => '2'],
                ['referencia' => 'SIN-PESO', 'base_valor' => '1', 'base_peso' => '0'],
            ],
            'conceptos_costos' => [$this->costo('flete', '10.01', 'PEN', 'peso')],
        ]);

        $this->assertSame('3.3366666667', $resultado['lineas_destino'][0]['importe_costos_asignado_preliminar']);
        $this->assertSame('6.6733333333', $resultado['lineas_destino'][1]['importe_costos_asignado_preliminar']);
        $this->assertSame('0.0000000000', $resultado['lineas_destino'][2]['importe_costos_asignado_preliminar']);
        $this->assertSame('10.0100000000', $resultado['total_capitalizable_preliminar']);
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::query()->create([
            'razon_social' => 'Empresa '.$documento,
            'tipo_documento' => '06',
            'numero_documento' => $documento,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
    }

    private function costo(string $tipo, string $importe, string $moneda, string $base): array
    {
        return [
            'tipo' => $tipo,
            'importe' => $importe,
            'moneda' => $moneda,
            'fecha_reconocimiento' => '2026-12-19',
            'base_distribucion' => $base,
            'directamente_atribuible' => true,
        ];
    }
}
