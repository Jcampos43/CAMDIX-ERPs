<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\FormulaProduccionVersion;
use App\Models\OrdenProduccion;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OrdenesProduccionPlanificacionApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_planifica_snapshot_y_requerimiento_con_merma_sin_mover_existencias(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000001');
        [$formula, $version, $productoFinal, $materiaPrima] = $this->crearFormulaPublicada(
            $empresa,
            $token,
            'FORM-PLAN',
            'Producto terminado',
            'Materia prima',
            '2.000000',
            '3.000000',
            '10.0000',
        );
        $movimientosAntes = $empresa->movimientosInventario()->count();

        $respuesta = $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-001',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '5.000000',
            'fecha_programada' => '2026-12-18',
        ])->assertCreated()
            ->assertJsonPath('orden.estado', 'planificada')
            ->assertJsonPath('orden.formula.codigo', 'FORM-PLAN')
            ->assertJsonPath('orden.version.numero_version', 1)
            ->assertJsonPath('orden.version.rendimiento', '2.000000')
            ->assertJsonPath('orden.version.componentes.0.cantidad_requerida', '8.250000')
            ->assertJsonPath('orden.producto.nombre', 'Producto terminado')
            ->assertJsonPath('orden.componentes.0.cantidad_base', '3.000000')
            ->assertJsonPath('orden.componentes.0.merma_porcentaje', '10.0000')
            ->assertJsonPath('orden.componentes.0.cantidad_requerida', '8.250000')
            ->assertJsonMissingPath('orden.empresa_id');

        $orden = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($respuesta->json('orden.id'));
        $this->assertSame($usuario->id, $orden->usuario_id);
        $this->assertDatabaseHas('orden_produccion_componentes', [
            'empresa_id' => $empresa->id,
            'orden_produccion_id' => $orden->id,
            'producto_id' => $materiaPrima->id,
            'cantidad_requerida' => '8.250000',
        ]);

        $productoFinal->update(['nombre' => 'Nombre posterior']);
        $materiaPrima->update(['nombre' => 'Materia renombrada']);
        FormulaProduccion::query()->whereKey($formula->id)->update(['nombre' => 'Formula renombrada']);
        $this->solicitudConToken($token)->getJson("/api/fabricacion/ordenes/{$orden->id}")
            ->assertOk()
            ->assertJsonPath('orden.formula.nombre', 'Formula FORM-PLAN')
            ->assertJsonPath('orden.producto.nombre', 'Producto terminado')
            ->assertJsonPath('orden.componentes.0.producto.nombre', 'Materia prima');
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
    }

    public function test_redondea_requerimiento_hacia_arriba_a_seis_decimales(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000002');
        [$formula, $version] = $this->crearFormulaPublicada(
            $empresa,
            $token,
            'FORM-ROUND',
            'Resultado',
            'Insumo',
            '3.000000',
            '1.000000',
            '0.0000',
        );

        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-ROUND',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '1.000000',
        ])->assertCreated()->assertJsonPath('orden.componentes.0.cantidad_requerida', '0.333334');
    }

    public function test_valida_cantidad_objetivo_positiva_y_precision_admitida(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000006');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-QTY');

        foreach (['0', '-1', '1.1234567'] as $indice => $cantidad) {
            $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
                'codigo' => 'OP-QTY-'.$indice,
                'formula_produccion_id' => $formula->id,
                'version_id' => $version->id,
                'cantidad_objetivo' => $cantidad,
            ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad_objetivo']);
        }
    }

    public function test_cancela_planificacion_con_motivo_auditable_y_sin_mover_existencias(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000007');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-CANCEL');
        $ordenId = $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-CANCEL',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '2.000000',
        ])->assertCreated()->json('orden.id');
        $movimientosAntes = $empresa->movimientosInventario()->count();

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'empresa_id' => $empresa->id,
            'motivo' => 'Plan de producción reemplazado.',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $respuesta = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'Plan de producción reemplazado.',
        ])->assertOk()
            ->assertJsonPath('orden.estado', OrdenProduccion::ESTADO_CANCELADA)
            ->assertJsonPath('orden.cancelacion.motivo', 'Plan de producción reemplazado.')
            ->assertJsonPath('orden.cancelacion.usuario_id', $usuario->id);

        $this->assertDatabaseHas('orden_produccion_cancelaciones', [
            'empresa_id' => $empresa->id,
            'orden_produccion_id' => $ordenId,
            'usuario_id' => $usuario->id,
            'motivo' => 'Plan de producción reemplazado.',
        ]);
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'Otro motivo no debe reemplazar la auditoría.',
        ])->assertOk()
            ->assertJsonPath('orden.cancelacion.motivo', 'Plan de producción reemplazado.');
        $this->assertDatabaseCount('orden_produccion_cancelaciones', 1);
        $this->solicitudConToken($token)->getJson('/api/fabricacion/ordenes?estado=cancelada')
            ->assertOk()->assertJsonCount(1, 'ordenes.data');
    }

    public function test_no_permite_cancelar_una_orden_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000008');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000009');
        [$formulaA, $versionA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-CROSS-CANCEL');
        $ordenId = $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-CROSS-CANCEL',
            'formula_produccion_id' => $formulaA->id,
            'version_id' => $versionA->id,
            'cantidad_objetivo' => '1',
        ])->assertCreated()->json('orden.id');

        $this->solicitudConToken($tokenB)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'No pertenece a esta empresa.',
        ])->assertNotFound();

        $this->assertDatabaseMissing('orden_produccion_cancelaciones', [
            'empresa_id' => $empresaA->id,
            'orden_produccion_id' => $ordenId,
        ]);
        $this->assertSame(OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::query()->findOrFail($ordenId)->estado);
    }

    public function test_consultar_orden_no_concede_permiso_para_cancelarla(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador('94811000010');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $tokenAdmin, 'FORM-NO-CANCEL');
        $ordenId = $this->solicitudConToken($tokenAdmin)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-NO-CANCEL',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '1',
        ])->assertCreated()->json('orden.id');

        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $lector->givePermissionTo('fabricacion.ordenes.ver');
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $lector->unsetRelation('roles')->unsetRelation('permissions');
        }
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-produccion-cancelacion');

        $this->solicitudConToken($tokenLector)->getJson("/api/fabricacion/ordenes/{$ordenId}")->assertOk();
        $this->solicitudConToken($tokenLector)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'Intento sin permiso.',
        ])->assertForbidden();
        $this->assertDatabaseMissing('orden_produccion_cancelaciones', [
            'empresa_id' => $empresa->id,
            'orden_produccion_id' => $ordenId,
        ]);
    }

    public function test_cancela_orden_sin_autenticacion_rechazando_la_solicitud(): void
    {
        $this->postJson('/api/fabricacion/ordenes/1/cancelar', ['motivo' => 'Sin token.'])->assertUnauthorized();
    }

    public function test_no_permite_usar_version_borrador_o_formula_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000003');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000004');
        [$formulaA, $versionA, , $componenteA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-A');
        [$formulaB, $versionB] = $this->crearFormulaPublicada($empresaB, $tokenB, 'FORM-B');
        $versionBorrador = $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/formulas/{$formulaA->id}/versiones", [
            'version' => [
                'rendimiento' => '1.000000',
                'unidad_medida_id' => $versionA->unidad_medida_id,
                'componentes' => [[
                    'producto_id' => $componenteA->id,
                    'cantidad' => '1.000000',
                ]],
            ],
        ])->assertCreated()->json('version.id');

        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-DRAFT',
            'formula_produccion_id' => $formulaA->id,
            'version_id' => $versionBorrador,
            'cantidad_objetivo' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['version_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-CROSS',
            'formula_produccion_id' => $formulaB->id,
            'version_id' => $versionB->id,
            'cantidad_objetivo' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['formula_produccion_id', 'version_id']);

        $ordenA = $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-A',
            'formula_produccion_id' => $formulaA->id,
            'version_id' => $versionA->id,
            'cantidad_objetivo' => '1',
        ])->assertCreated()->json('orden.id');
        $this->solicitudConToken($tokenB)->getJson("/api/fabricacion/ordenes/{$ordenA}")->assertNotFound();
        $this->assertSame($empresaA->id, OrdenProduccion::query()->findOrFail($ordenA)->empresa_id);
        $this->assertSame($empresaB->id, $formulaB->empresa_id);
        $this->assertSame($empresaA->id, $componenteA->empresa_id);
    }

    public function test_requiere_permiso_planificacion_rechaza_empresa_id_y_codigo_duplicado(): void
    {
        $this->getJson('/api/fabricacion/ordenes')->assertUnauthorized();
        [, $empresa, $token] = $this->prepararAdministrador('94811000005');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-PERM');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-produccion');
        $payload = [
            'codigo' => 'OP-READONLY',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '1.000000',
        ];

        $this->solicitudConToken($tokenLector)->getJson('/api/fabricacion/ordenes')->assertForbidden();
        $this->solicitudConToken($tokenLector)->postJson('/api/fabricacion/ordenes', $payload)->assertForbidden();
        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', $payload + ['empresa_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', $payload)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['codigo']);
        $this->solicitudConToken($token)->getJson('/api/fabricacion/ordenes')->assertOk()->assertJsonCount(1, 'ordenes.data');
    }

    /** @return array{FormulaProduccion, FormulaProduccionVersion, Producto, Producto} */
    private function crearFormulaPublicada(
        Empresa $empresa,
        string $token,
        string $codigo,
        string $nombreFinal = 'Resultado',
        string $nombreComponente = 'Componente',
        string $rendimiento = '1.000000',
        string $cantidadComponente = '1.000000',
        string $merma = '0.0000',
    ): array {
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$codigo,
            'descripcion' => 'Unidad '.$codigo,
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $salida = $this->crearProducto($empresa, $unidad, 'OUT-'.$codigo, $nombreFinal);
        $componente = $this->crearProducto($empresa, $unidad, 'IN-'.$codigo, $nombreComponente);
        $respuesta = $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => $codigo,
            'nombre' => 'Formula '.$codigo,
            'producto_id' => $salida->id,
            'version' => [
                'rendimiento' => $rendimiento,
                'unidad_medida_id' => $unidad->id,
                'componentes' => [[
                    'producto_id' => $componente->id,
                    'cantidad' => $cantidadComponente,
                    'merma_porcentaje' => $merma,
                ]],
            ],
        ])->assertCreated();
        $formula = FormulaProduccion::query()->where('empresa_id', $empresa->id)->where('codigo', $codigo)->firstOrFail();
        $version = $formula->versiones()->firstOrFail();
        $this->solicitudConToken($token)->postJson("/api/fabricacion/formulas/{$formula->id}/versiones/{$version->id}/publicar")
            ->assertOk();

        return [$formula, $version->fresh(), $salida, $componente];
    }

    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        $rol = app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function crearProducto(Empresa $empresa, UnidadMedida $unidad, string $codigo, string $nombre): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => $codigo,
            'nombre' => $nombre,
            'tipo' => 'producto',
            'precio_venta' => 1,
            'controla_existencias' => true,
            'activo' => true,
        ]);
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
