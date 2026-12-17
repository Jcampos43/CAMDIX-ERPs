<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\FormulaProduccionVersion;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FormulasProduccionApiTest extends TestCase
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

    public function test_formula_crea_version_inmutable_y_publica_solo_la_version_mas_reciente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94810000001');
        $unidad = $this->crearUnidad($empresa, 'UND');
        $resultado = $this->crearProducto($empresa, $unidad, 'PRODUCTO-FINAL');
        $componente = $this->crearProducto($empresa, $unidad, 'MATERIA-PRIMA');

        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'FORM-001',
            'nombre' => 'Mezcla inicial',
            'producto_id' => $resultado->id,
            'version' => $this->datosVersion($unidad, $componente),
        ])->assertCreated()
            ->assertJsonPath('formula.codigo', 'FORM-001')
            ->assertJsonPath('formula.version_actual', null)
            ->assertJsonMissingPath('formula.empresa_id');

        $formula = FormulaProduccion::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $versionUno = $formula->versiones()->firstOrFail();
        $this->assertSame(1, $versionUno->numero_version);
        $this->assertSame(FormulaProduccionVersion::ESTADO_BORRADOR, $versionUno->estado);

        $this->solicitudConToken($token)->postJson("/api/fabricacion/formulas/{$formula->id}/versiones/{$versionUno->id}/publicar")
            ->assertOk()
            ->assertJsonPath('version.estado', FormulaProduccionVersion::ESTADO_PUBLICADA);

        $datosNuevaVersion = $this->datosVersion($unidad, $componente, '2.500000');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/formulas/{$formula->id}/versiones", [
            'version' => $datosNuevaVersion,
        ])->assertCreated()->assertJsonPath('version.numero_version', 2);

        $versionDos = $formula->versiones()->where('numero_version', 2)->firstOrFail();
        $this->solicitudConToken($token)->postJson("/api/fabricacion/formulas/{$formula->id}/versiones/{$versionUno->id}/publicar")
            ->assertStatus(409);
        $this->solicitudConToken($token)->postJson("/api/fabricacion/formulas/{$formula->id}/versiones/{$versionDos->id}/publicar")
            ->assertOk()->assertJsonPath('version.numero_version', 2);

        $this->assertDatabaseHas('formulas_produccion_versiones', [
            'id' => $versionUno->id,
            'estado' => FormulaProduccionVersion::ESTADO_REEMPLAZADA,
            'rendimiento' => '1.000000',
        ]);
        $this->assertDatabaseHas('formulas_produccion_componentes', [
            'version_id' => $versionUno->id,
            'producto_id' => $componente->id,
            'cantidad' => '1.000000',
        ]);

        $this->solicitudConToken($token)->getJson("/api/fabricacion/formulas/{$formula->id}")
            ->assertOk()
            ->assertJsonPath('formula.version_actual.numero_version', 2)
            ->assertJsonPath('versiones.0.estado', FormulaProduccionVersion::ESTADO_PUBLICADA)
            ->assertJsonPath('versiones.1.estado', FormulaProduccionVersion::ESTADO_REEMPLAZADA);
    }

    public function test_formulas_productos_y_componentes_quedan_aislados_por_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94810000002');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94810000003');
        $unidadA = $this->crearUnidad($empresaA, 'UND');
        $unidadB = $this->crearUnidad($empresaB, 'UND');
        $resultadoA = $this->crearProducto($empresaA, $unidadA, 'RESULTADO-A');
        $componenteA = $this->crearProducto($empresaA, $unidadA, 'COMPONENTE-A');
        $resultadoB = $this->crearProducto($empresaB, $unidadB, 'RESULTADO-B');
        $componenteB = $this->crearProducto($empresaB, $unidadB, 'COMPONENTE-B');

        $formulaBRespuesta = $this->solicitudConToken($tokenB)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'COMUN',
            'nombre' => 'Formula B',
            'producto_id' => $resultadoB->id,
            'version' => $this->datosVersion($unidadB, $componenteB),
        ])->assertCreated();
        $idFormulaB = $formulaBRespuesta->json('formula.id');

        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'COMUN',
            'nombre' => 'Formula A',
            'producto_id' => $resultadoA->id,
            'version' => $this->datosVersion($unidadA, $componenteA),
        ])->assertCreated();

        $this->solicitudConToken($tokenA)->getJson('/api/fabricacion/formulas')
            ->assertOk()->assertJsonCount(1, 'formulas.data')->assertJsonPath('formulas.data.0.codigo', 'COMUN');
        $this->solicitudConToken($tokenA)->getJson("/api/fabricacion/formulas/{$idFormulaB}")->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/formulas', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'CRUZADA',
            'nombre' => 'No autorizada',
            'producto_id' => $resultadoA->id,
            'version' => $this->datosVersion($unidadA, $componenteA),
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $datos = $this->datosVersion($unidadA, $componenteB);
        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'CRUZADA-2',
            'nombre' => 'No debe aceptar componente externo',
            'producto_id' => $resultadoA->id,
            'version' => $datos,
        ])->assertUnprocessable()->assertJsonValidationErrors(['version.componentes.0.producto_id']);

        $this->assertDatabaseMissing('formulas_produccion', ['empresa_id' => $empresaA->id, 'codigo' => 'CRUZADA']);
        $this->assertSame(1, FormulaProduccion::query()->where('empresa_id', $empresaB->id)->count());
    }

    public function test_formula_rechaza_componentes_invalidos_codigos_repetidos_y_unidad_no_coincidente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94810000004');
        $unidad = $this->crearUnidad($empresa, 'UND');
        $unidadDistinta = $this->crearUnidad($empresa, 'KG');
        $resultado = $this->crearProducto($empresa, $unidad, 'RESULTADO');
        $componente = $this->crearProducto($empresa, $unidad, 'COMPONENTE');

        $self = $this->datosVersion($unidad, $resultado);
        $self['componentes'][0]['producto_id'] = $resultado->id;
        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'SELF', 'nombre' => 'Autoconsumo', 'producto_id' => $resultado->id, 'version' => $self,
        ])->assertUnprocessable()->assertJsonValidationErrors(['version.componentes.0.producto_id']);

        $rendimientoCero = $this->datosVersion($unidad, $componente);
        $rendimientoCero['rendimiento'] = '0';
        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'YIELD-ZERO', 'nombre' => 'Rendimiento cero', 'producto_id' => $resultado->id,
            'version' => $rendimientoCero,
        ])->assertUnprocessable()->assertJsonValidationErrors(['version.rendimiento']);

        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'ZERO', 'nombre' => 'Cantidad cero', 'producto_id' => $resultado->id,
            'version' => $this->datosVersion($unidad, $componente, '0'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['version.componentes.0.cantidad']);

        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'UNIT', 'nombre' => 'Unidad discrepante', 'producto_id' => $resultado->id,
            'version' => $this->datosVersion($unidadDistinta, $componente),
        ])->assertUnprocessable()->assertJsonValidationErrors(['version.unidad_medida_id']);

        $payload = [
            'codigo' => 'UNICO', 'nombre' => 'Formula', 'producto_id' => $resultado->id,
            'version' => $this->datosVersion($unidad, $componente),
        ];
        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', $payload)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['codigo']);
    }

    public function test_rutas_exigen_autenticacion_y_permiso_especifico_de_formula(): void
    {
        $this->getJson('/api/fabricacion/formulas')->assertUnauthorized();
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador('94810000005');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-formulas');

        $this->solicitudConToken($tokenLector)->getJson('/api/fabricacion/formulas')->assertForbidden();
        $this->solicitudConToken($tokenLector)->postJson('/api/fabricacion/formulas', [])->assertForbidden();
        $this->solicitudConToken($tokenAdmin)->getJson('/api/fabricacion/formulas')->assertOk();
    }

    /** @return array<string, mixed> */
    private function datosVersion(UnidadMedida $unidad, Producto $componente, string $cantidad = '1.000000'): array
    {
        return [
            'rendimiento' => '1.000000',
            'unidad_medida_id' => $unidad->id,
            'componentes' => [[
                'producto_id' => $componente->id,
                'cantidad' => $cantidad,
                'merma_porcentaje' => '0.0000',
            ]],
        ];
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

    private function crearUnidad(Empresa $empresa, string $codigo): UnidadMedida
    {
        return $empresa->unidadesMedida()->create([
            'codigo' => $codigo,
            'descripcion' => 'Unidad '.$codigo,
            'simbolo' => $codigo,
            'activo' => true,
        ]);
    }

    private function crearProducto(Empresa $empresa, UnidadMedida $unidad, string $codigo): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => $codigo,
            'nombre' => $codigo,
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
