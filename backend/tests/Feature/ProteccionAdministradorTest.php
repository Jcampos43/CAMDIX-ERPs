<?php

namespace Tests\Feature;

use App\Exceptions\OperacionProtegidaFallidaException;
use App\Exceptions\UltimoAdministradorDeEmpresaException;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ProteccionAdministradorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProteccionAdministradorTest extends TestCase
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

    public function test_rechaza_quedarse_sin_administradores_y_revierte_el_cambio(): void
    {
        [$empresa, $usuario] = $this->crearAdministrador('20666666661');
        $servicio = app(ProteccionAdministradorService::class);

        try {
            $servicio->ejecutar($empresa, function (Empresa $empresaBloqueada) use ($empresa, $usuario): string {
                $this->assertSame($empresa->id, $empresaBloqueada->id);

                DB::table('model_has_roles')
                    ->where('empresa_id', $empresaBloqueada->id)
                    ->where('model_type', $usuario->getMorphClass())
                    ->where('model_id', $usuario->id)
                    ->delete();

                return 'cambio aplicado';
            });

            $this->fail('La operación debe rechazarse si elimina al último administrador.');
        } catch (UltimoAdministradorDeEmpresaException) {
            $this->assertDatabaseHas('model_has_roles', [
                'empresa_id' => $empresa->id,
                'model_type' => $usuario->getMorphClass(),
                'model_id' => $usuario->id,
            ]);
        }
    }

    public function test_empresa_sin_administrador_inicial_rechaza_y_no_ejecuta_el_callback(): void
    {
        $empresa = $this->crearEmpresa('20666666677');
        $callbackEjecutado = false;

        try {
            app(ProteccionAdministradorService::class)->ejecutar(
                $empresa,
                function () use (&$callbackEjecutado): void {
                    $callbackEjecutado = true;
                }
            );

            $this->fail('Debe rechazarse una empresa que ya no tiene administrador válido.');
        } catch (UltimoAdministradorDeEmpresaException) {
            $this->assertFalse($callbackEjecutado);
        }
    }

    public function test_empresa_sin_administrador_inicial_no_puede_crear_uno_dentro_del_callback(): void
    {
        $empresa = $this->crearEmpresa('20666666678');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'usuario', 'activo' => true]);
        $callbackEjecutado = false;

        try {
            app(ProteccionAdministradorService::class)->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use ($usuario, &$callbackEjecutado): void {
                    $callbackEjecutado = true;
                    $rol = $this->crearRolAdministrador($empresaBloqueada);
                    $this->crearAsignacion($rol, $empresaBloqueada, $usuario);
                }
            );

            $this->fail('La validación inicial debe ocurrir antes de crear el administrador.');
        } catch (UltimoAdministradorDeEmpresaException) {
            $this->assertFalse($callbackEjecutado);
            $this->assertDatabaseCount('roles', 0);
            $this->assertDatabaseCount('model_has_roles', 0);
        }
    }

    public function test_permite_el_cambio_si_permanece_otro_administrador_y_devuelve_su_resultado(): void
    {
        [$empresa, $primerUsuario] = $this->crearAdministrador('20666666662');
        $segundoUsuario = User::factory()->create();
        $segundoUsuario->empresas()->attach($empresa->id, [
            'rol' => 'legado-no-autorizativo',
            'activo' => true,
        ]);
        $rolAdministrador = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'administrador')
            ->sole();
        $this->crearAsignacion($rolAdministrador, $empresa, $segundoUsuario);

        $resultado = app(ProteccionAdministradorService::class)->ejecutar(
            $empresa,
            function (Empresa $empresaBloqueada) use ($primerUsuario): string {
                DB::table('model_has_roles')
                    ->where('empresa_id', $empresaBloqueada->id)
                    ->where('model_id', $primerUsuario->id)
                    ->where('model_type', $primerUsuario->getMorphClass())
                    ->delete();

                return 'cambio confirmado';
            }
        );

        $this->assertSame('cambio confirmado', $resultado);
        $this->assertDatabaseMissing('model_has_roles', [
            'empresa_id' => $empresa->id,
            'model_id' => $primerUsuario->id,
            'model_type' => $primerUsuario->getMorphClass(),
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'empresa_id' => $empresa->id,
            'model_id' => $segundoUsuario->id,
            'model_type' => $segundoUsuario->getMorphClass(),
        ]);
    }

    public function test_no_cuenta_una_membresia_inactiva_ni_una_empresa_ajena(): void
    {
        $empresaA = $this->crearEmpresa('20666666664');
        $empresaB = $this->crearEmpresa('20666666665');
        [$empresaB, $administradorB] = $this->crearAdministrador('20666666666', $empresaB);
        $usuarioInactivo = User::factory()->create();
        $usuarioInactivo->empresas()->attach($empresaA->id, [
            'rol' => 'administrador',
            'activo' => false,
        ]);
        $rolA = $this->crearRolAdministrador($empresaA);
        $this->crearAsignacion($rolA, $empresaA, $usuarioInactivo);

        try {
            app(ProteccionAdministradorService::class)->ejecutar($empresaA, fn (): null => null);
            $this->fail('Ni la membresía inactiva ni el administrador de otra empresa deben contar.');
        } catch (UltimoAdministradorDeEmpresaException) {
            $this->assertDatabaseHas('model_has_roles', [
                'empresa_id' => $empresaB->id,
                'model_id' => $administradorB->id,
                'model_type' => $administradorB->getMorphClass(),
            ]);
        }
    }

    public function test_membresia_del_ultimo_administrador_no_se_puede_desactivar(): void
    {
        [$empresa, $usuario] = $this->crearAdministrador('20666666669');

        try {
            app(ProteccionAdministradorService::class)->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use ($usuario): void {
                    DB::table('empresa_usuario')
                        ->where('empresa_id', $empresaBloqueada->id)
                        ->where('user_id', $usuario->id)
                        ->update(['activo' => false]);
                }
            );

            $this->fail('No debe poder desactivarse la membresia del ultimo administrador.');
        } catch (UltimoAdministradorDeEmpresaException) {
            $this->assertDatabaseHas('empresa_usuario', [
                'empresa_id' => $empresa->id,
                'user_id' => $usuario->id,
                'activo' => true,
            ]);
        }
    }

    public function test_no_cuenta_administrador_de_otra_empresa(): void
    {
        $empresaA = $this->crearEmpresa('20666666670');
        $empresaB = $this->crearEmpresa('20666666671');
        [, $administradorB] = $this->crearAdministrador('20666666672', $empresaB);

        $this->expectException(UltimoAdministradorDeEmpresaException::class);
        app(ProteccionAdministradorService::class)->ejecutar($empresaA, fn (): null => null);
    }

    public function test_nombre_visible_administrador_sin_codigo_sistema_no_cuenta(): void
    {
        $empresa = $this->crearEmpresa('20666666673');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = $this->crearRol($empresa, 'administrador', null);
        $this->crearAsignacion($rol, $empresa, $usuario);

        $this->expectException(UltimoAdministradorDeEmpresaException::class);
        app(ProteccionAdministradorService::class)->ejecutar($empresa, fn (): null => null);
    }

    public function test_falla_del_callback_revierte_sus_modificaciones(): void
    {
        [$empresa, $usuario] = $this->crearAdministrador('20666666674');

        try {
            app(ProteccionAdministradorService::class)->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use ($usuario): void {
                    DB::table('empresa_usuario')
                        ->where('empresa_id', $empresaBloqueada->id)
                        ->where('user_id', $usuario->id)
                        ->update(['activo' => false]);

                    throw new \RuntimeException('Fallo intencional del callback.');
                }
            );

            $this->fail('La excepción del callback debe propagarse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo intencional del callback.', $exception->getMessage());
            $this->assertDatabaseHas('empresa_usuario', [
                'empresa_id' => $empresa->id,
                'user_id' => $usuario->id,
                'activo' => true,
            ]);
        }
    }

    public function test_callback_que_devuelve_false_revierte_la_desactivacion_de_membresia(): void
    {
        [$empresa, $usuario] = $this->crearAdministrador('20666666679');

        try {
            app(ProteccionAdministradorService::class)->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use ($usuario): false {
                    DB::table('empresa_usuario')
                        ->where('empresa_id', $empresaBloqueada->id)
                        ->where('user_id', $usuario->id)
                        ->update(['activo' => false]);

                    return false;
                }
            );

            $this->fail('Un resultado false debe provocar rollback.');
        } catch (OperacionProtegidaFallidaException) {
            $this->assertDatabaseHas('empresa_usuario', [
                'empresa_id' => $empresa->id,
                'user_id' => $usuario->id,
                'activo' => true,
            ]);
        }
    }

    public function test_callback_con_resultado_distinto_de_false_conserva_resultado_y_confirma(): void
    {
        [$empresa] = $this->crearAdministrador('20666666680');
        $resultadoEsperado = ['actualizado' => true];

        $resultado = app(ProteccionAdministradorService::class)->ejecutar(
            $empresa,
            function (Empresa $empresaBloqueada) use ($resultadoEsperado): array {
                DB::table('empresas')
                    ->where('id', $empresaBloqueada->id)
                    ->update(['razon_social' => 'Empresa actualizada']);

                return $resultadoEsperado;
            }
        );

        $this->assertSame($resultadoEsperado, $resultado);
        $this->assertDatabaseHas('empresas', [
            'id' => $empresa->id,
            'razon_social' => 'Empresa actualizada',
        ]);
    }

    public function test_varias_asignaciones_de_un_usuario_no_equivalen_a_varios_administradores(): void
    {
        [$empresa, $administrador] = $this->crearAdministrador('20666666675');
        $this->crearAsignacion($this->crearRol($empresa, 'gerente', null), $empresa, $administrador);
        $this->crearAsignacion($this->crearRol($empresa, 'vendedor', null), $empresa, $administrador);

        $this->expectException(UltimoAdministradorDeEmpresaException::class);
        app(ProteccionAdministradorService::class)->ejecutar(
            $empresa,
            function (Empresa $empresaBloqueada) use ($administrador): void {
                DB::table('empresa_usuario')
                    ->where('empresa_id', $empresaBloqueada->id)
                    ->where('user_id', $administrador->id)
                    ->update(['activo' => false]);
            }
        );
    }

    public function test_no_cuenta_asignaciones_con_guard_distinto_de_web(): void
    {
        $empresa = $this->crearEmpresa('20666666667');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = $this->crearRolAdministrador($empresa, 'api');
        $this->crearAsignacion($rol, $empresa, $usuario);

        $this->expectException(UltimoAdministradorDeEmpresaException::class);
        app(ProteccionAdministradorService::class)->ejecutar($empresa, fn (): null => null);
    }

    public function test_no_cuenta_asignaciones_con_morph_type_distinto_del_modelo_user(): void
    {
        $empresa = $this->crearEmpresa('20666666668');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'usuario', 'activo' => true]);

        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => 'administrador morph incorrecto',
                'guard_name' => 'web',
                'codigo_sistema' => 'administrador',
            ]);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
        }

        DB::table('model_has_roles')->insert([
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_type' => 'App\\Models\\OtroModelo',
            'model_id' => $usuario->id,
        ]);

        $this->expectException(UltimoAdministradorDeEmpresaException::class);
        app(ProteccionAdministradorService::class)->ejecutar($empresa, fn (): null => null);
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
    }

    /** @return array{Empresa, User} */
    private function crearAdministrador(string $documento, ?Empresa $empresa = null): array
    {
        $empresa ??= $this->crearEmpresa($documento);
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, [
            'rol' => 'legado-no-autorizativo',
            'activo' => true,
        ]);
        $rol = $this->crearRolAdministrador($empresa);
        $this->crearAsignacion($rol, $empresa, $usuario);

        return [$empresa, $usuario];
    }

    private function crearRolAdministrador(Empresa $empresa, string $guard = 'web'): Role
    {
        return $this->crearRol(
            $empresa,
            'Administrador '.$empresa->id.' '.$guard,
            'administrador',
            $guard
        );
    }

    private function crearRol(
        Empresa $empresa,
        string $nombre,
        ?string $codigoSistema,
        string $guard = 'web',
    ): Role {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            return Role::create([
                'empresa_id' => $empresa->id,
                'name' => $nombre,
                'guard_name' => $guard,
                'codigo_sistema' => $codigoSistema,
            ]);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
        }
    }

    private function crearAsignacion(Role $rol, Empresa $empresa, User $usuario): void
    {
        DB::table('model_has_roles')->insert([
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_type' => $usuario->getMorphClass(),
            'model_id' => $usuario->id,
        ]);
    }
}
