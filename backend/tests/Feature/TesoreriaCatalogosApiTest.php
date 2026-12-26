<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\MedioPago;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TesoreriaCatalogosApiTest extends TestCase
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

    public function test_administrador_puede_administrar_los_tres_catalogos_y_deshabilitarlos(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94611111111');

        $this->solicitudConToken($token)->postJson('/api/cajas', [
            'codigo' => 'CAJA-01',
            'nombre' => 'Caja principal',
            'moneda' => 'PEN',
        ])->assertCreated()->assertJsonPath('caja.empresa_id', $empresa->id);
        $caja = Caja::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $this->solicitudConToken($token)->getJson('/api/cajas')->assertOk()
            ->assertJsonPath('cajas.data.0.id', $caja->id);
        $this->solicitudConToken($token)->getJson('/api/cajas/'.$caja->id)->assertOk()
            ->assertJsonPath('caja.nombre', 'Caja principal');
        $this->solicitudConToken($token)->patchJson('/api/cajas/'.$caja->id, [
            'nombre' => 'Caja actualizada',
            'activo' => false,
        ])->assertOk()->assertJsonPath('caja.activo', false);

        $this->solicitudConToken($token)->postJson('/api/cuentas-bancarias', [
            'codigo' => 'BCP-PEN',
            'nombre' => 'Cuenta operativa',
            'entidad_financiera' => 'Banco de Crédito del Perú',
            'moneda' => 'PEN',
            'ultimos_cuatro' => '4821',
        ])->assertCreated()->assertJsonPath('cuenta_bancaria.ultimos_cuatro', '4821');
        $cuenta = CuentaBancaria::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $this->solicitudConToken($token)->getJson('/api/cuentas-bancarias/'.$cuenta->id)->assertOk()
            ->assertJsonPath('cuenta_bancaria.nombre', 'Cuenta operativa');
        $this->solicitudConToken($token)->patchJson('/api/cuentas-bancarias/'.$cuenta->id, [
            'activo' => false,
        ])->assertOk()->assertJsonPath('cuenta_bancaria.activo', false);

        $this->solicitudConToken($token)->postJson('/api/medios-pago', [
            'codigo' => 'EFECTIVO',
            'nombre' => 'Efectivo',
            'tipo' => 'efectivo',
        ])->assertCreated();
        $medio = MedioPago::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $this->solicitudConToken($token)->getJson('/api/medios-pago')->assertOk()
            ->assertJsonPath('medios_pago.data.0.id', $medio->id);
        $this->solicitudConToken($token)->getJson('/api/medios-pago/'.$medio->id)->assertOk()
            ->assertJsonPath('medio_pago.tipo', 'efectivo');
        $this->solicitudConToken($token)->patchJson('/api/medios-pago/'.$medio->id, [
            'descripcion' => 'Pago en caja',
            'activo' => false,
        ])->assertOk()->assertJsonPath('medio_pago.activo', false);

        $this->assertDatabaseHas('cajas', ['id' => $caja->id, 'activo' => false]);
        $this->assertDatabaseHas('cuentas_bancarias', ['id' => $cuenta->id, 'activo' => false]);
        $this->assertDatabaseHas('medios_pago', ['id' => $medio->id, 'activo' => false]);
    }

    public function test_los_catalogos_estan_aislados_por_empresa_y_rechazan_empresa_id_del_cliente(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94622222221');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94622222222');
        $cajaA = $this->crearCaja($empresaA, 'PRINCIPAL');
        $cajaB = $this->crearCaja($empresaB, 'PRINCIPAL');
        $cuentaB = $this->crearCuenta($empresaB, 'BCP');
        $medioB = $this->crearMedio($empresaB, 'EFECTIVO');

        $this->solicitudConToken($tokenA)->getJson('/api/cajas')->assertOk()
            ->assertJsonCount(1, 'cajas.data')
            ->assertJsonPath('cajas.data.0.id', $cajaA->id)
            ->assertJsonMissing(['id' => $cajaB->id]);
        $this->solicitudConToken($tokenA)->getJson('/api/cajas/'.$cajaB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/cajas/'.$cajaB->id, ['nombre' => 'Transferida'])
            ->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/cuentas-bancarias/'.$cuentaB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/cuentas-bancarias/'.$cuentaB->id, ['activo' => false])
            ->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/medios-pago/'.$medioB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/medios-pago/'.$medioB->id, ['activo' => false])
            ->assertNotFound();

        $this->solicitudConToken($tokenA)->postJson('/api/cajas', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'AJENA',
            'nombre' => 'Caja ajena',
            'moneda' => 'PEN',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/cuentas-bancarias', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'AJENA',
            'nombre' => 'Cuenta ajena',
            'entidad_financiera' => 'Banco',
            'moneda' => 'PEN',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/medios-pago', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'AJENO',
            'nombre' => 'Medio ajeno',
            'tipo' => 'efectivo',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenB)->getJson('/api/cajas/'.$cajaB->id)->assertOk();
        $this->assertDatabaseHas('cajas', ['id' => $cajaB->id, 'empresa_id' => $empresaB->id]);
    }

    public function test_no_se_puede_desactivar_una_caja_con_una_sesion_abierta(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94622222223');
        $caja = $this->crearCaja($empresa, 'ABIERTA');

        $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->id.'/sesiones', [
            'importe_apertura' => '50.00',
            'tipo_cambio' => '1',
        ])->assertCreated();

        $this->solicitudConToken($token)->patchJson('/api/cajas/'.$caja->id, ['activo' => false])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Cierra la sesión de caja antes de desactivar esta caja.');

        $this->assertDatabaseHas('cajas', ['id' => $caja->id, 'empresa_id' => $empresa->id, 'activo' => true]);
        $this->assertDatabaseHas('sesiones_caja', [
            'empresa_id' => $empresa->id,
            'caja_id' => $caja->id,
            'estado' => 'abierta',
        ]);
    }

    public function test_codigos_son_unicos_dentro_de_la_empresa_y_repetibles_entre_empresas(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94633333331');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94633333332');
        $this->crearCaja($empresaA, 'OPERATIVA');

        $this->solicitudConToken($tokenA)->postJson('/api/cajas', [
            'codigo' => 'OPERATIVA',
            'nombre' => 'Duplicada',
            'moneda' => 'PEN',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        $this->solicitudConToken($tokenB)->postJson('/api/cajas', [
            'codigo' => 'OPERATIVA',
            'nombre' => 'Caja de otra empresa',
            'moneda' => 'PEN',
        ])->assertCreated();
    }

    public function test_solo_el_permiso_de_lectura_no_permite_configurar_catalogos(): void
    {
        [, $empresa] = $this->prepararAdministrador('94644444441');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = Role::query()->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'consulta')->firstOrFail();
        $this->asignarRol($usuario, $empresa, $rol);
        $token = $this->crearToken($usuario, $empresa, 'consulta');

        $this->solicitudConToken($token)->getJson('/api/cajas')->assertOk();
        $this->solicitudConToken($token)->postJson('/api/cajas', [
            'codigo' => 'NO-PERMITIDA',
            'nombre' => 'No autorizada',
            'moneda' => 'PEN',
        ])->assertForbidden();
    }

    public function test_usuario_con_lectura_bancaria_puede_consultar_medios_de_pago_sin_permiso_de_caja(): void
    {
        [, $empresa] = $this->prepararAdministrador('94644444442');
        $medio = $this->crearMedio($empresa, 'BANCO-LECTOR');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresa->id);
        $permiso = Permission::findOrCreate('bancos.ver', 'web');
        $rol = Role::query()->create([
            'name' => 'lector bancario '.$empresa->id,
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]);
        $rol->givePermissionTo($permiso);
        $this->asignarRol($usuario, $empresa, $rol);
        $token = $this->crearToken($usuario, $empresa, 'lector-banco-'.$empresa->id);

        $this->solicitudConToken($token)->getJson('/api/medios-pago')->assertOk()
            ->assertJsonPath('medios_pago.data.0.id', $medio->id);
        $this->solicitudConToken($token)->getJson('/api/cajas')->assertForbidden();
    }

    public function test_validaciones_de_moneda_tipo_y_datos_bancarios_y_no_hay_borrado_fisico(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94655555551');

        $this->solicitudConToken($token)->postJson('/api/cajas', [
            'codigo' => 'INVALIDA', 'nombre' => 'Moneda inválida', 'moneda' => 'EUR',
        ])->assertUnprocessable()->assertJsonValidationErrors(['moneda']);
        $this->solicitudConToken($token)->postJson('/api/cuentas-bancarias', [
            'codigo' => 'INVALIDA', 'nombre' => 'Cuenta', 'entidad_financiera' => 'Banco',
            'moneda' => 'PEN', 'ultimos_cuatro' => '12A4',
        ])->assertUnprocessable()->assertJsonValidationErrors(['ultimos_cuatro']);
        $this->solicitudConToken($token)->postJson('/api/medios-pago', [
            'codigo' => 'INVALIDO', 'nombre' => 'Tipo inválido', 'tipo' => 'cripto',
        ])->assertUnprocessable()->assertJsonValidationErrors(['tipo']);

        $caja = $this->crearCaja($empresa, 'NO-BORRAR');
        $this->solicitudConToken($token)->deleteJson('/api/cajas/'.$caja->id)->assertMethodNotAllowed();
        $this->assertDatabaseHas('cajas', ['id' => $caja->id, 'activo' => true]);
    }

    public function test_rutas_rechazan_solicitudes_sin_contexto_o_autenticacion(): void
    {
        [$usuario, $empresa] = $this->prepararAdministrador('94666666661');
        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/cajas')
            ->assertStatus(409)->assertJsonPath('code', 'empresa_activa_requerida');

        $token = $this->crearToken($usuario, $empresa, 'con-empresa');
        $this->solicitudConToken($token)->getJson('/api/cajas')->assertOk();

        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/cajas')->assertUnauthorized();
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
        $this->asignarRol($usuario, $empresa, $rol);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function asignarRol(User $usuario, Empresa $empresa, Role $rol): void
    {
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    private function crearCaja(Empresa $empresa, string $codigo): Caja
    {
        return $empresa->cajas()->create(['codigo' => $codigo, 'nombre' => 'Caja '.$codigo, 'moneda' => 'PEN']);
    }

    private function crearCuenta(Empresa $empresa, string $codigo): CuentaBancaria
    {
        return $empresa->cuentasBancarias()->create([
            'codigo' => $codigo, 'nombre' => 'Cuenta '.$codigo, 'entidad_financiera' => 'Banco', 'moneda' => 'PEN',
        ]);
    }

    private function crearMedio(Empresa $empresa, string $codigo): MedioPago
    {
        return $empresa->mediosPago()->create(['codigo' => $codigo, 'nombre' => $codigo, 'tipo' => 'efectivo']);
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
