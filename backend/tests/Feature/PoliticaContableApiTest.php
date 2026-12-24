<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\PoliticaContable;
use App\Models\User;
use App\Services\ProvisionarRolesInicialesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PoliticaContableApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_guarda_versiones_de_borrador_inmutables_y_preserva_configuracion_anterior(): void
    {
        [$empresa, $token] = $this->prepararAdministrador('20990000101');

        $this->solicitudConToken($token)->getJson('/api/configuracion/politica-contable')
            ->assertOk()
            ->assertJsonPath('politica_contable.version', null)
            ->assertJsonPath('politica_contable.configuracion.produccion.indirectos_fijos', 'capacidad_normal')
            ->assertJsonPath('politica_contable.contabilizacion_definitiva_habilitada', false);

        $primera = $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => [
                'base_distribucion_por_defecto' => 'peso',
                'almacenamiento_necesario_proceso' => true,
            ]],
        ])->assertCreated()
            ->assertJsonPath('politica_contable.version', 1)
            ->assertJsonPath('politica_contable.estado', 'borrador')
            ->assertJsonPath('politica_contable.configuracion.importaciones.base_distribucion_por_defecto', 'peso')
            ->assertJsonPath('politica_contable.contabilizacion_definitiva_habilitada', false)
            ->assertJsonPath('politica_contable.aprobada', false);

        $segunda = $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => ['base_distribucion_por_defecto' => 'volumen']],
        ])->assertCreated()
            ->assertJsonPath('politica_contable.version', 2)
            ->assertJsonPath('politica_contable.configuracion.importaciones.base_distribucion_por_defecto', 'volumen')
            ->assertJsonPath('politica_contable.configuracion.importaciones.almacenamiento_necesario_proceso', true)
            ->assertJsonPath('politica_contable.contabilizacion_definitiva_habilitada', false);

        $this->assertDatabaseHas('politicas_contables', [
            'empresa_id' => $empresa->id,
            'version' => 1,
            'estado' => 'reemplazada',
            'contabilizacion_definitiva_habilitada' => false,
        ]);
        $this->assertDatabaseHas('politicas_contables', [
            'empresa_id' => $empresa->id,
            'version' => 2,
            'estado' => 'borrador',
            'contabilizacion_definitiva_habilitada' => false,
        ]);
        $this->assertSame(2, PoliticaContable::query()->where('empresa_id', $empresa->id)->count());
    }

    public function test_no_permite_modificar_empresa_estado_aprobacion_ni_habilitar_asientos(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador('20990000102');
        [$empresaB] = $this->prepararAdministrador('20990000103');

        $this->solicitudConToken($tokenA)->putJson('/api/configuracion/politica-contable', [
            'empresa_id' => $empresaB->id,
            'contabilizacion_definitiva_habilitada' => true,
            'aprobada' => true,
            'configuracion' => ['importaciones' => ['base_distribucion_por_defecto' => 'cantidad']],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id', 'contabilizacion_definitiva_habilitada', 'aprobada']);

        $this->solicitudConToken($tokenA)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => [
                'contabilizacion' => ['definitiva_habilitada' => true],
                'importaciones' => ['base_distribucion_por_defecto' => 'cantidad'],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('politicas_contables', 0);
        $this->assertNotSame($empresaA->id, $empresaB->id);
    }

    public function test_politica_y_versiones_quedan_aisladas_por_empresa(): void
    {
        [, $tokenA] = $this->prepararAdministrador('20990000104');
        [$empresaB, $tokenB] = $this->prepararAdministrador('20990000105');

        $this->solicitudConToken($tokenA)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => [
                'importaciones' => [
                    'base_distribucion_por_defecto' => 'cantidad',
                    'tributo_no_recuperable' => 'excluir_solo_analisis',
                ],
                'produccion' => ['metodo_costeo' => 'variable_solo_analisis'],
            ],
        ])->assertCreated();

        $this->solicitudConToken($tokenB)->getJson('/api/configuracion/politica-contable')
            ->assertOk()
            ->assertJsonPath('politica_contable.version', null)
            ->assertJsonPath('politica_contable.configuracion.importaciones.base_distribucion_por_defecto', 'valor')
            ->assertJsonPath('politica_contable.configuracion.importaciones.tributo_no_recuperable', 'incluir_si_directamente_atribuible')
            ->assertJsonPath('politica_contable.configuracion.produccion.metodo_costeo', 'absorcion');

        $this->assertDatabaseMissing('politicas_contables', ['empresa_id' => $empresaB->id]);
    }

    public function test_guarda_opciones_preliminares_de_importacion_y_rechaza_reglas_protegidas(): void
    {
        [$empresa, $token] = $this->prepararAdministrador('20990000109');

        $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => [
                'base_distribucion_por_defecto' => 'peso',
                'bases_distribucion_disponibles' => ['peso', 'cantidad'],
                'tributo_no_recuperable' => 'excluir_solo_analisis',
                'costos_directamente_atribuibles' => ['seguro'],
                'otros_costos' => 'excluir_solo_analisis',
                'almacenamiento_necesario_proceso' => true,
            ]],
        ])->assertCreated()
            ->assertJsonPath('politica_contable.version', 1)
            ->assertJsonPath('politica_contable.configuracion.importaciones.bases_distribucion_disponibles.0', 'peso')
            ->assertJsonPath('politica_contable.configuracion.importaciones.tributo_no_recuperable', 'excluir_solo_analisis')
            ->assertJsonPath('politica_contable.configuracion.importaciones.costos_directamente_atribuibles.0', 'seguro')
            ->assertJsonPath('politica_contable.configuracion.importaciones.otros_costos', 'excluir_solo_analisis')
            ->assertJsonPath('politica_contable.configuracion.importaciones.tributo_recuperable', 'excluir')
            ->assertJsonPath('politica_contable.configuracion.importaciones.tipo_cambio', 'snapshot_historico_en_fecha_de_reconocimiento')
            ->assertJsonPath('politica_contable.contabilizacion_definitiva_habilitada', false);

        $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => [
                'base_distribucion_por_defecto' => 'valor',
                'bases_distribucion_disponibles' => ['peso'],
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['configuracion.importaciones.base_distribucion_por_defecto']);

        $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => ['tributo_recuperable' => 'incluir']],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['configuracion.importaciones']);

        $this->assertDatabaseCount('politicas_contables', 1);
        $this->assertDatabaseHas('politicas_contables', [
            'empresa_id' => $empresa->id,
            'version' => 1,
            'contabilizacion_definitiva_habilitada' => false,
        ]);
    }

    public function test_guarda_politica_versionada_de_produccion_solo_para_escenarios_preliminares(): void
    {
        [$empresa, $token] = $this->prepararAdministrador('20990000107');

        $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['produccion' => [
                'metodo_costeo' => 'variable_solo_analisis',
                'indirectos_fijos' => 'actividad_real_solo_analisis',
                'merma_normal' => 'excluir_solo_analisis',
                'merma_anormal' => 'separar_para_revision',
                'wip' => 'sin_wip_declarado',
                'variaciones' => 'comparacion_estandar_solo_analisis',
            ]],
        ])->assertCreated()
            ->assertJsonPath('politica_contable.version', 1)
            ->assertJsonPath('politica_contable.configuracion.produccion.metodo_costeo', 'variable_solo_analisis')
            ->assertJsonPath('politica_contable.configuracion.produccion.variaciones', 'comparacion_estandar_solo_analisis')
            ->assertJsonPath('politica_contable.contabilizacion_definitiva_habilitada', false)
            ->assertJsonPath('politica_contable.aprobada', false);

        $this->assertDatabaseHas('politicas_contables', [
            'empresa_id' => $empresa->id,
            'version' => 1,
            'estado' => 'borrador',
            'contabilizacion_definitiva_habilitada' => false,
        ]);
    }

    public function test_rechaza_opciones_productivas_que_intenten_habilitar_una_regla_no_admitida(): void
    {
        [, $token] = $this->prepararAdministrador('20990000108');

        $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['produccion' => [
                'metodo_costeo' => 'asiento_automatico',
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['configuracion.produccion.metodo_costeo']);

        $this->assertDatabaseCount('politicas_contables', 0);
    }

    public function test_usuario_no_autenticado_no_consulta_ni_modifica_la_politica(): void
    {
        $this->getJson('/api/configuracion/politica-contable')->assertUnauthorized();
        $this->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => ['base_distribucion_por_defecto' => 'valor']],
        ])->assertUnauthorized();
        $this->assertDatabaseCount('politicas_contables', 0);
    }

    public function test_miembro_sin_permiso_de_configuracion_no_consulta_ni_cambia_la_politica(): void
    {
        [$empresa] = $this->prepararAdministrador('20990000106');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $token = $usuario->createToken('miembro-sin-permiso')->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->getKey()])->save();

        $this->solicitudConToken($token)->getJson('/api/configuracion/politica-contable')->assertForbidden();
        $this->solicitudConToken($token)->putJson('/api/configuracion/politica-contable', [
            'configuracion' => ['importaciones' => ['base_distribucion_por_defecto' => 'peso']],
        ])->assertForbidden();
        $this->assertDatabaseCount('politicas_contables', 0);
    }

    /** @return array{Empresa, string} */
    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa de prueba '.$documento,
            'tipo_documento' => '06',
            'numero_documento' => $documento,
            'codigo_pais' => 'PE',
            'codigo_moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
            'activo' => true,
        ]);
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarRolesInicialesService::class)->paraEmpresaNueva($empresa, $usuario);

        $token = $usuario->createToken('prueba-politica')->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return [$empresa, $token];
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
