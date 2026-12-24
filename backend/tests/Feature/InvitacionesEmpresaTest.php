<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\InvitacionEmpresa;
use App\Models\User;
use App\Notifications\InvitacionEmpresaNotificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InvitacionesEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private NotificationFake $notifications;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
        $this->notifications = Notification::fake();

        Route::prefix('api')->middleware('api')->group(function (): void {
            (require base_path('routes/invitaciones_empresa.php'))();
        });
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);

        parent::tearDown();
    }

    public function test_administrador_invita_y_la_persona_acepta_con_el_token_enviado_por_correo(): void
    {
        [$administrador, $empresa, $tokenApi] = $this->prepararAdministrador('70111111111');
        $rol = $this->crearRol($empresa, 'vendedor');

        $respuesta = $this->solicitudConToken($tokenApi)
            ->postJson('/api/invitaciones-empresa', [
                'email' => ' NUEVO.USUARIO@example.test ',
                'rol_id' => $rol->getKey(),
            ])
            ->assertAccepted()
            ->assertJsonPath('invitacion.email', 'nuevo.usuario@example.test')
            ->assertJsonPath('invitacion.rol.id', $rol->getKey())
            ->assertJsonMissingPath('invitacion.token')
            ->assertJsonMissingPath('token');

        $this->assertSame($administrador->getKey(), $respuesta->json('invitacion.creador.id'));
        $invitacion = InvitacionEmpresa::query()->firstOrFail();
        $this->assertSame(64, strlen($invitacion->token_hash));

        $tokenInvitacion = $this->tokenDeCorreo();
        $this->assertSame(hash('sha256', $tokenInvitacion), $invitacion->token_hash);
        $this->getJson('/api/invitaciones-empresa/consultar?token='.$tokenInvitacion)
            ->assertOk()
            ->assertJsonPath('invitacion.empresa.nombre', $empresa->razon_social)
            ->assertJsonPath('invitacion.rol.nombre', 'vendedor')
            ->assertJsonPath('invitacion.correo', 'nuevo.usuario@example.test');

        $this->postJson('/api/invitaciones-empresa/aceptar', [
            'token' => $tokenInvitacion,
            'nombre' => 'Usuario invitado',
            'password' => 'Clave-Segura-2026!',
            'password_confirmation' => 'Clave-Segura-2026!',
        ])->assertCreated();

        $usuario = User::query()->where('email', 'nuevo.usuario@example.test')->firstOrFail();
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->getKey(),
            'user_id' => $usuario->getKey(),
            'activo' => true,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'empresa_id' => $empresa->getKey(),
            'role_id' => $rol->getKey(),
            'model_id' => $usuario->getKey(),
            'model_type' => $usuario->getMorphClass(),
        ]);
        $this->assertNotNull($invitacion->fresh()->aceptada_en);

        $this->postJson('/api/invitaciones-empresa/aceptar', [
            'token' => $tokenInvitacion,
            'nombre' => 'Usuario invitado',
            'password' => 'Clave-Segura-2026!',
            'password_confirmation' => 'Clave-Segura-2026!',
        ])->assertGone();
    }

    public function test_aceptacion_de_cuenta_existente_exige_el_correo_invitado_y_no_necesita_contexto_activo(): void
    {
        [, $empresa, $tokenApi] = $this->prepararAdministrador('70222222221');
        $rol = $this->crearRol($empresa, 'compras');
        $destino = User::factory()->create(['email' => 'destino@example.test']);
        $otro = User::factory()->create(['email' => 'otro@example.test']);
        $empresaAjena = $this->crearEmpresa('70222222222');
        $rolAjeno = $this->crearRol($empresaAjena, 'vendedor ajeno');
        $destino->empresas()->attach($empresaAjena->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $this->asignarRol($destino, $empresaAjena, $rolAjeno);

        $this->solicitudConToken($tokenApi)->postJson('/api/invitaciones-empresa', [
            'email' => $destino->email,
            'rol_id' => $rol->getKey(),
        ])->assertAccepted();
        $tokenInvitacion = $this->tokenDeCorreo();

        $tokenOtro = $otro->createToken('aceptar-invitacion-ajena')->plainTextToken;
        $this->solicitudConToken($tokenOtro)->postJson('/api/invitaciones-empresa/aceptar-cuenta', [
            'token' => $tokenInvitacion,
        ])->assertNotFound();

        $tokenDestino = $destino->createToken('aceptar-invitacion')->plainTextToken;
        $this->solicitudConToken($tokenDestino)->postJson('/api/invitaciones-empresa/aceptar-cuenta', [
            'token' => $tokenInvitacion,
        ])->assertOk();

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->getKey(),
            'user_id' => $destino->getKey(),
            'activo' => true,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'empresa_id' => $empresa->getKey(),
            'role_id' => $rol->getKey(),
            'model_id' => $destino->getKey(),
            'model_type' => $destino->getMorphClass(),
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'empresa_id' => $empresaAjena->getKey(),
            'role_id' => $rolAjeno->getKey(),
            'model_id' => $destino->getKey(),
            'model_type' => $destino->getMorphClass(),
        ]);
    }

    public function test_gestor_delegado_no_puede_invitar_con_rol_administrador(): void
    {
        [, $empresa] = $this->prepararAdministrador('70333333331');
        [$gestor, $tokenGestor] = $this->crearMiembro($empresa);
        $permisoGestionarUsuarios = Permission::findOrCreate('usuarios.roles.gestionar', 'web');
        $rolGestor = $this->crearRol($empresa, 'gestor', [$permisoGestionarUsuarios]);
        $this->asignarRol($gestor, $empresa, $rolGestor);
        $rolAdministrador = Role::query()->where('empresa_id', $empresa->getKey())
            ->where('codigo_sistema', 'administrador')->firstOrFail();

        $this->solicitudConToken($tokenGestor)->postJson('/api/invitaciones-empresa', [
            'email' => 'administrador-delegado@example.test',
            'rol_id' => $rolAdministrador->getKey(),
        ])->assertForbidden();

        $this->assertDatabaseMissing('invitaciones_empresa', [
            'empresa_id' => $empresa->getKey(),
            'email' => 'administrador-delegado@example.test',
        ]);
        Notification::assertNothingSent();
    }

    public function test_no_se_puede_invitar_con_rol_de_otra_empresa_ni_alterar_el_ambito_con_empresa_id(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('70444444441');
        $empresaB = $this->crearEmpresa('70444444442');
        $rolB = $this->crearRol($empresaB, 'rol de B');

        $this->solicitudConToken($tokenA)->postJson('/api/invitaciones-empresa', [
            'empresa_id' => $empresaB->getKey(),
            'email' => 'miembro-ajeno@example.test',
            'rol_id' => $rolB->getKey(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/invitaciones-empresa', [
            'email' => 'miembro-ajeno@example.test',
            'rol_id' => $rolB->getKey(),
        ])->assertNotFound();

        $this->assertDatabaseMissing('invitaciones_empresa', ['email' => 'miembro-ajeno@example.test']);
        Notification::assertNothingSent();
    }

    public function test_invitacion_pendiente_se_puede_revocar_y_una_invitacion_vencida_no_se_acepta(): void
    {
        [, $empresa, $tokenApi] = $this->prepararAdministrador('70555555551');
        $rol = $this->crearRol($empresa, 'supervisor');

        $this->solicitudConToken($tokenApi)->postJson('/api/invitaciones-empresa', [
            'email' => 'revocable@example.test',
            'rol_id' => $rol->getKey(),
        ])->assertAccepted();
        $tokenRevocable = $this->tokenDeCorreo();
        $invitacion = InvitacionEmpresa::query()->firstOrFail();

        $this->solicitudConToken($tokenApi)->deleteJson('/api/invitaciones-empresa/'.$invitacion->getKey())
            ->assertOk();
        $this->assertNotNull($invitacion->fresh()->revocada_en);
        $this->getJson('/api/invitaciones-empresa/consultar?token='.$tokenRevocable)->assertGone();

        $this->solicitudConToken($tokenApi)->postJson('/api/invitaciones-empresa', [
            'email' => 'vencida@example.test',
            'rol_id' => $rol->getKey(),
        ])->assertAccepted();
        $tokenVencido = $this->tokenDeCorreo();
        InvitacionEmpresa::query()->where('email', 'vencida@example.test')->update(['expira_en' => now()->subSecond()]);

        $this->postJson('/api/invitaciones-empresa/aceptar', [
            'token' => $tokenVencido,
            'nombre' => 'Cuenta vencida',
            'password' => 'Clave-Segura-2026!',
            'password_confirmation' => 'Clave-Segura-2026!',
        ])->assertGone();

        $this->assertDatabaseMissing('users', ['email' => 'vencida@example.test']);
    }

    public function test_aceptacion_respeta_el_limite_de_usuarios_y_no_crea_cuenta_si_se_alcanzo(): void
    {
        [, $empresa, $tokenApi] = $this->prepararAdministrador('70777777771');
        $rol = $this->crearRol($empresa, 'consulta');

        $this->solicitudConToken($tokenApi)->postJson('/api/invitaciones-empresa', [
            'email' => 'sin-cupo@example.test',
            'rol_id' => $rol->getKey(),
        ])->assertAccepted();
        $tokenInvitacion = $this->tokenDeCorreo();
        $empresa->suscripciones()->firstOrFail()->forceFill(['limites' => ['usuarios' => 1]])->save();

        $this->postJson('/api/invitaciones-empresa/aceptar', [
            'token' => $tokenInvitacion,
            'nombre' => 'Sin cupo',
            'password' => 'Clave-Segura-2026!',
            'password_confirmation' => 'Clave-Segura-2026!',
        ])->assertConflict();

        $this->assertDatabaseMissing('users', ['email' => 'sin-cupo@example.test']);
        $this->assertNull(InvitacionEmpresa::query()->where('email', 'sin-cupo@example.test')->firstOrFail()->aceptada_en);
        $this->assertSame(1, $empresa->empresaUsuarios()->where('activo', true)->count());
    }

    public function test_aceptacion_no_asigna_rol_a_membresia_que_esta_inactiva(): void
    {
        [, $empresa, $tokenApi] = $this->prepararAdministrador('70888888881');
        $rol = $this->crearRol($empresa, 'vendedor');
        $usuario = User::factory()->create(['email' => 'miembro-inactivo@example.test']);

        $this->solicitudConToken($tokenApi)->postJson('/api/invitaciones-empresa', [
            'email' => $usuario->email,
            'rol_id' => $rol->getKey(),
        ])->assertAccepted();
        $tokenInvitacion = $this->tokenDeCorreo();
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'usuario', 'activo' => false]);

        $tokenUsuario = $usuario->createToken('membresia-inactiva')->plainTextToken;
        $this->solicitudConToken($tokenUsuario)->postJson('/api/invitaciones-empresa/aceptar-cuenta', [
            'token' => $tokenInvitacion,
        ])->assertConflict();

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->getKey(),
            'user_id' => $usuario->getKey(),
            'activo' => false,
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'empresa_id' => $empresa->getKey(),
            'role_id' => $rol->getKey(),
            'model_id' => $usuario->getKey(),
            'model_type' => $usuario->getMorphClass(),
        ]);
    }

    public function test_eliminar_un_rol_personalizado_conserva_el_historial_y_invalida_su_invitacion(): void
    {
        [, $empresa, $tokenApi] = $this->prepararAdministrador('70999999991');
        $rol = $this->crearRol($empresa, 'rol temporal');

        $this->solicitudConToken($tokenApi)->postJson('/api/invitaciones-empresa', [
            'email' => 'rol-eliminado@example.test',
            'rol_id' => $rol->getKey(),
        ])->assertAccepted();
        $tokenInvitacion = $this->tokenDeCorreo();
        $invitacion = InvitacionEmpresa::query()->firstOrFail();

        $rol->delete();

        $this->assertDatabaseHas('invitaciones_empresa', [
            'id' => $invitacion->getKey(),
            'empresa_id' => $empresa->getKey(),
            'rol_id' => null,
            'rol_nombre' => 'rol temporal',
        ]);
        $this->solicitudConToken($tokenApi)->getJson('/api/invitaciones-empresa')
            ->assertOk()
            ->assertJsonPath('invitaciones.data.0.rol.nombre', 'rol temporal')
            ->assertJsonPath('invitaciones.data.0.rol_disponible', false)
            ->assertJsonPath('invitaciones.data.0.pendiente', false);
        $this->postJson('/api/invitaciones-empresa/aceptar', [
            'token' => $tokenInvitacion,
            'nombre' => 'Rol eliminado',
            'password' => 'Clave-Segura-2026!',
            'password_confirmation' => 'Clave-Segura-2026!',
        ])->assertGone();
    }

    public function test_administracion_de_invitaciones_requiere_autenticacion_contexto_y_permiso(): void
    {
        $this->getJson('/api/invitaciones-empresa')->assertUnauthorized();

        $usuario = User::factory()->create();
        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/invitaciones-empresa')
            ->assertStatus(409)->assertJsonPath('code', 'empresa_activa_requerida');

        [, $empresa] = $this->prepararAdministrador('70666666661');
        [$miembro, $tokenMiembro] = $this->crearMiembro($empresa);

        $this->solicitudConToken($tokenMiembro)->getJson('/api/invitaciones-empresa')->assertForbidden();
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->getKey(),
            'user_id' => $miembro->getKey(),
            'activo' => true,
        ]);
    }

    /** @return array{User, Empresa, string} */
    private function prepararAdministrador(string $documento): array
    {
        $empresa = $this->crearEmpresa($documento);
        $administrador = User::factory()->create();
        $administrador->empresas()->attach($empresa->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $permiso = Permission::findOrCreate('usuarios.roles.gestionar', 'web');
        $rol = $this->crearRol($empresa, 'administrador', [$permiso], 'administrador');
        $this->asignarRol($administrador, $empresa, $rol);

        return [$administrador, $empresa, $this->crearToken($administrador, $empresa, 'admin-'.$documento)];
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::query()->create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
    }

    /** @param list<Permission>|null $permisos */
    private function crearRol(Empresa $empresa, string $nombre, ?array $permisos = null, ?string $codigoSistema = null): Role
    {
        $equipoAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->getKey());

        try {
            $rol = Role::query()->create([
                'empresa_id' => $empresa->getKey(),
                'name' => $nombre,
                'guard_name' => 'web',
                'codigo_sistema' => $codigoSistema,
            ]);
            if ($permisos !== null) {
                $rol->givePermissionTo($permisos);
            }

            return $rol;
        } finally {
            $this->registrar->setPermissionsTeamId($equipoAnterior);
        }
    }

    private function crearMiembro(Empresa $empresa): array
    {
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'usuario', 'activo' => true]);

        return [$usuario, $this->crearToken($usuario, $empresa, 'miembro')];
    }

    private function asignarRol(User $usuario, Empresa $empresa, Role $rol): void
    {
        $equipoAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->getKey());

        try {
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($equipoAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function tokenDeCorreo(): string
    {
        $token = null;
        $this->notifications->assertSentOnDemand(
            InvitacionEmpresaNotificacion::class,
            function (InvitacionEmpresaNotificacion $notificacion, array $canales, AnonymousNotifiable $destinatario) use (&$token): bool {
                $url = $notificacion->toMail($destinatario)->actionUrl;
                parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $parametros);
                $token = $parametros['token'] ?? null;

                return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
            },
        );

        $this->assertIsString($token);

        return $token;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
