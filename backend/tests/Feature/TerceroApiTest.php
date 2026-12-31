<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Tercero;
use App\Models\User;
use App\Services\PadronReducidoRucService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use ZipArchive;

class TerceroApiTest extends TestCase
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

    public function test_administrador_lista_cria_consulta_atualiza_e_elimina_logicamente_terceros(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('90111111111');

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => '20555555551',
            'razon_social' => 'Proveedor Andino S.A.C.',
            'nombre_comercial' => 'Andino',
            'correo' => 'contacto@andino.test',
            'es_proveedor' => true,
        ])->assertCreated()
            ->assertJsonPath('tercero.empresa_id', $empresa->id)
            ->assertJsonPath('tercero.es_cliente', false)
            ->assertJsonPath('tercero.es_proveedor', true)
            ->assertJsonPath('tercero.activo', true);

        $tercero = Tercero::query()->where('empresa_id', $empresa->id)->firstOrFail();

        $this->solicitudConToken($token)->getJson('/api/terceros?tipo=proveedor')
            ->assertOk()
            ->assertJsonPath('terceros.data.0.id', $tercero->id)
            ->assertJsonPath('terceros.total', 1);

        $this->solicitudConToken($token)->getJson('/api/terceros/'.$tercero->id)
            ->assertOk()
            ->assertJsonPath('tercero.razon_social', 'Proveedor Andino S.A.C.');

        $this->solicitudConToken($token)->patchJson('/api/terceros/'.$tercero->id, [
            'razon_social' => 'Proveedor Andino Actualizado',
            'es_cliente' => true,
        ])->assertOk()
            ->assertJsonPath('tercero.razon_social', 'Proveedor Andino Actualizado')
            ->assertJsonPath('tercero.es_cliente', true);

        $this->solicitudConToken($token)->deleteJson('/api/terceros/'.$tercero->id)
            ->assertOk();

        $this->assertSoftDeleted('terceros', ['id' => $tercero->id]);
        $this->solicitudConToken($token)->getJson('/api/terceros/'.$tercero->id)->assertNotFound();
    }

    public function test_empresa_activa_limita_listado_y_acceso_a_terceros_de_otra_empresa(): void
    {
        [$usuario, $empresaA, $tokenA] = $this->prepararAdministrador('90222222221');
        [, $empresaB] = $this->prepararAdministrador('90222222222');
        $terceroA = $this->crearTercero($empresaA, '30500000001', 'Cliente A');
        $terceroB = $this->crearTercero($empresaB, '30500000002', 'Cliente B');
        $usuario->empresas()->attach($empresaB->id, ['rol' => 'usuario', 'activo' => true]);

        $this->solicitudConToken($tokenA)->getJson('/api/terceros')
            ->assertOk()
            ->assertJsonCount(1, 'terceros.data')
            ->assertJsonPath('terceros.data.0.id', $terceroA->id)
            ->assertJsonMissing(['id' => $terceroB->id]);

        $this->solicitudConToken($tokenA)->withHeader('X-Empresa-Id', (string) $empresaB->id)
            ->getJson('/api/terceros')
            ->assertOk()
            ->assertJsonPath('terceros.data.0.id', $terceroA->id)
            ->assertJsonMissing(['id' => $terceroB->id]);

        $this->solicitudConToken($tokenA)->getJson('/api/terceros/'.$terceroB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/terceros/'.$terceroB->id, [
            'razon_social' => 'Acceso cruzado',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson('/api/terceros/'.$terceroB->id)->assertNotFound();

        $this->assertDatabaseHas('terceros', [
            'id' => $terceroB->id,
            'empresa_id' => $empresaB->id,
            'razon_social' => 'Cliente B',
            'deleted_at' => null,
        ]);
    }

    public function test_empresa_enviada_por_el_cliente_no_asigna_ni_transfiere_terceros(): void
    {
        [, $empresaA, $token] = $this->prepararAdministrador('90333333331');
        [, $empresaB] = $this->prepararAdministrador('90333333332');
        $tercero = $this->crearTercero($empresaA, '30600000001', 'Cliente Propio');

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'empresa_id' => $empresaB->id,
            'razon_social' => 'Intento de alta cruzada',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($token)->patchJson('/api/terceros/'.$tercero->id, [
            'empresa_id' => $empresaB->id,
            'razon_social' => 'Intento de transferencia',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseMissing('terceros', ['razon_social' => 'Intento de alta cruzada']);
        $this->assertDatabaseHas('terceros', [
            'id' => $tercero->id,
            'empresa_id' => $empresaA->id,
            'razon_social' => 'Cliente Propio',
        ]);
    }

    public function test_documento_es_unico_por_empresa_y_permanece_reservado_tras_soft_delete(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('90444444441');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('90444444442');
        $tercero = $this->crearTercero($empresaA, '30700000001', 'Tercero Registrado');
        $this->crearTercero($empresaA, '30700000002', 'Tercero Eliminado')->delete();

        $this->solicitudConToken($tokenA)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => $tercero->numero_documento,
            'razon_social' => 'Duplicado',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($tokenA)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => '30700000002',
            'razon_social' => 'Reutilización no permitida',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($tokenA)->postJson('/api/terceros', [
            'tipo_documento' => '1',
            'numero_documento' => $tercero->numero_documento,
            'razon_social' => 'Documento distinto por tipo',
            'es_cliente' => true,
        ])->assertCreated();

        $this->solicitudConToken($tokenB)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => $tercero->numero_documento,
            'razon_social' => 'Documento permitido en otra empresa',
            'es_cliente' => true,
        ])->assertCreated();
    }

    public function test_validaciones_exigen_documento_completo_y_tipo_comercial(): void
    {
        [, , $token] = $this->prepararAdministrador('90555555551');

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'razon_social' => 'Documento incompleto',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'razon_social' => 'Sin tipo comercial',
        ])->assertUnprocessable()->assertJsonValidationErrors(['es_cliente']);
    }

    public function test_consulta_ruc_combina_razon_social_soap_y_domicilio_del_padron(): void
    {
        [, , $token] = $this->prepararAdministrador('90555555552');
        $directorioPadron = $this->prepararPadronRuc('20601234567');
        Http::fake([
            'https://ww1.sunat.gob.pe/cl-ti-iaconsultaruc-ws/ServicioRucAdmColService.htm' => Http::response($this->respuestaSunatRuc(
                '20601234567',
                'EMPRESA DEMOSTRATIVA S.A.C.',
                'ACTIVO',
            ), 200, ['Content-Type' => 'text/xml; charset=utf-8']),
        ]);

        try {
            $this->solicitudConToken($token)->postJson('/api/terceros/consulta-ruc', [
                'numero_documento' => '20601234567',
            ])->assertOk()
                ->assertJsonPath('consulta.tipo_documento', '6')
                ->assertJsonPath('consulta.numero_documento', '20601234567')
                ->assertJsonPath('consulta.razon_social', 'EMPRESA DEMOSTRATIVA S.A.C.')
                ->assertJsonPath('consulta.estado_ruc', 'ACTIVO')
                ->assertJsonPath('consulta.direccion', 'AV. PRUEBA NRO. 10, URB. LOS PINOS')
                ->assertJsonPath('consulta.ubigeo_padron', '150140')
                ->assertJsonPath('consulta.fecha_corte_padron', '2026-12-28')
                ->assertJsonPath('consulta.fuente_direccion', 'Padrón reducido RUC de SUNAT')
                ->assertJsonMissingPath('consulta.nombre_comercial')
                ->assertJsonMissingPath('consulta.correo');
        } finally {
            File::deleteDirectory($directorioPadron);
        }

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://ww1.sunat.gob.pe/cl-ti-iaconsultaruc-ws/ServicioRucAdmColService.htm'
            && str_contains($request->body(), '<arg0>20601234567</arg0>'));
    }

    private function prepararPadronRuc(string $ruc): string
    {
        $directorio = sys_get_temp_dir().DIRECTORY_SEPARATOR.'camdix-padron-test-'.bin2hex(random_bytes(6));
        mkdir($directorio, 0700, true);
        $rutaZip = $directorio.DIRECTORY_SEPARATOR.'padron_reducido_ruc.zip';
        $rutaSqlite = $directorio.DIRECTORY_SEPARATOR.'padron.sqlite';
        config(['sunat.padron_reducido_ruc.database_path' => $rutaSqlite]);

        $zip = new ZipArchive;
        $zip->open($rutaZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $encabezado = 'RUC|NOMBRE O RAZÓN SOCIAL|ESTADO DEL CONTRIBUYENTE|CONDICIÓN DE DOMICILIO|UBIGEO|TIPO DE VÍA|NOMBRE DE VÍA|CÓDIGO DE ZONA|TIPO DE ZONA|NÚMERO|INTERIOR|LOTE|DEPARTAMENTO|MANZANA|KILÓMETRO';
        $fila = implode('|', [$ruc, 'EMPRESA DEMOSTRATIVA S.A.C.', 'ACTIVO', 'HABIDO', '150140', 'AV.', 'PRUEBA', 'LOS PINOS', 'URB.', '10', '-', '-', '-', '-', '-']);
        $filaInvalida = implode('|', ['1234567890', 'FILA SIN RUC VÁLIDO', 'ACTIVO', 'HABIDO', '150140', 'AV.', 'PRUEBA', '-', '-', '10', '-', '-', '-', '-', '-']);
        $filaAmbigua = implode('|', ['20609999999', 'FILA AMBIGUA', 'ACTIVO', 'HABIDO', '150140', 'AV.', 'CALLE|SEPARADOR EXTRA', '-', '-', '10', '-', '-', '-', '-', '-']);
        $contenido = iconv('UTF-8', 'Windows-1252//TRANSLIT', $encabezado."|\r\n".$fila."|\r\n".$filaInvalida."|\r\n".$filaAmbigua."\r\n");
        $zip->addFromString('padron_reducido_ruc.txt', $contenido);
        $zip->close();

        $resultado = app(PadronReducidoRucService::class)->importarArchivo($rutaZip, '28/12/2026');
        $this->assertSame(2, $resultado['filas_omitidas']);
        $this->assertSame(1, $resultado['registros']);

        return $directorio;
    }

    public function test_consulta_ruc_no_persiste_datos_y_rechaza_entradas_invalidas(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('90555555553');
        Http::fake([
            'https://ww1.sunat.gob.pe/cl-ti-iaconsultaruc-ws/ServicioRucAdmColService.htm' => Http::response(
                '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns="http://service.consultarucws.registro.servicio2.sunat.gob.pe/"><soap:Body><ns:buscarRucResponse><return/></ns:buscarRucResponse></soap:Body></soap:Envelope>',
                200,
                ['Content-Type' => 'text/xml; charset=utf-8'],
            ),
        ]);

        $this->solicitudConToken($token)->postJson('/api/terceros/consulta-ruc', [
            'numero_documento' => '123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($token)->postJson('/api/terceros/consulta-ruc', [
            'empresa_id' => $empresa->id,
            'numero_documento' => '20601234567',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($token)->postJson('/api/terceros/consulta-ruc', [
            'numero_documento' => '20601234567',
        ])->assertNotFound()->assertJsonPath('code', 'ruc_no_encontrado');

        $this->assertDatabaseCount('terceros', 0);
        $this->assertDatabaseHas('empresas', ['id' => $empresa->id]);
        Http::assertSentCount(1);
    }

    public function test_consulta_ruc_exige_permiso_de_creacion_o_edicion_y_controla_falla_de_sunat(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('90555555554');
        $tokenSoloLectura = $this->tokenConPermisos($empresa, 'terceros-lectura-ruc', ['terceros.ver']);
        Http::fake([
            'https://ww1.sunat.gob.pe/cl-ti-iaconsultaruc-ws/ServicioRucAdmColService.htm' => Http::response('', 503),
        ]);

        $this->solicitudConToken($tokenSoloLectura)->postJson('/api/terceros/consulta-ruc', [
            'numero_documento' => '20601234567',
        ])->assertForbidden();

        $this->solicitudConToken($tokenAdministrador)->postJson('/api/terceros/consulta-ruc', [
            'numero_documento' => '20601234567',
        ])->assertStatus(503)->assertJsonPath('code', 'consulta_ruc_no_disponible');

        Http::assertSentCount(1);
    }

    public function test_usuario_sin_permiso_no_puede_consultar_ni_modificar_terceros(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('90666666661');
        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenMiembro = $this->crearToken($miembro, $empresa, 'miembro-sin-permisos');
        $tercero = $this->crearTercero($empresa, '30800000001', 'Tercero Protegido');

        $this->solicitudConToken($tokenMiembro)->getJson('/api/terceros')->assertForbidden();
        $this->solicitudConToken($tokenMiembro)->postJson('/api/terceros', [
            'razon_social' => 'No autorizado',
            'es_cliente' => true,
        ])->assertForbidden();
        $this->solicitudConToken($tokenMiembro)->deleteJson('/api/terceros/'.$tercero->id)->assertForbidden();

        $this->assertDatabaseHas('terceros', ['id' => $tercero->id, 'deleted_at' => null]);
        $this->solicitudConToken($tokenAdministrador)->getJson('/api/terceros')->assertOk();
    }

    public function test_sin_autenticacion_o_empresa_activa_no_se_accede_al_modulo(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('90777777771');
        $tokenSinEmpresa = $this->crearToken($usuario, null, 'sin-empresa');

        $this->solicitudConToken($token)->getJson('/api/terceros')->assertOk();
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/terceros')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/terceros')->assertUnauthorized();
    }

    public function test_exportar_terceros_aplica_filtros_exporta_todas_las_filas_y_aisla_por_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('90888888881');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('90888888882');

        $primero = $this->crearTercero($empresaA, '30900000001', 'Cliente exportado 01');
        $primero->update(['nombre_comercial' => '=HYPERLINK("https://example.invalid")']);
        for ($indice = 2; $indice <= 22; $indice++) {
            $this->crearTercero($empresaA, '3090000'.str_pad((string) $indice, 4, '0', STR_PAD_LEFT), 'Cliente exportado '.str_pad((string) $indice, 2, '0', STR_PAD_LEFT));
        }

        $proveedor = $this->crearTercero($empresaA, '30900000023', 'Proveedor exportado');
        $proveedor->update(['es_cliente' => false, 'es_proveedor' => true]);
        $inactivo = $this->crearTercero($empresaA, '30900000024', 'Cliente exportado inactivo');
        $inactivo->update(['activo' => false]);
        $this->crearTercero($empresaB, '30900000025', 'Cliente exportado de otra empresa');

        $csv = $this->solicitudConToken($tokenA)->get(
            '/api/terceros/exportar?buscar=Cliente%20exportado&tipo=cliente&activo=1'
        )->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('tercero_id,tipo_documento,numero_documento,razon_social', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(22, substr_count($csv, 'Cliente exportado'));
        $this->assertStringNotContainsString('Proveedor exportado', $csv);
        $this->assertStringNotContainsString('inactivo', $csv);
        $this->assertStringNotContainsString('otra empresa', $csv);

        $this->solicitudConToken($tokenA)->get(
            '/api/terceros/exportar?empresa_id='.$empresaB->getKey()
        )->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $csvEmpresaB = $this->solicitudConToken($tokenB)->get('/api/terceros/exportar?buscar=Cliente%20exportado')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Cliente exportado de otra empresa', $csvEmpresaB);
        $this->assertStringNotContainsString('Cliente exportado 01', $csvEmpresaB);
    }

    public function test_exportar_terceros_exige_autenticacion_y_ambos_permisos(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('90888888883');
        $tokenSoloLectura = $this->tokenConPermisos($empresa, 'terceros-solo-lectura', ['terceros.ver']);
        $tokenSoloExportar = $this->tokenConPermisos($empresa, 'terceros-solo-exportar', ['reportes.exportar']);

        $this->getJson('/api/terceros/exportar')->assertUnauthorized();
        $this->solicitudConToken($tokenSoloLectura)->get('/api/terceros/exportar')->assertForbidden();
        $this->solicitudConToken($tokenSoloExportar)->get('/api/terceros/exportar')->assertForbidden();
        $this->solicitudConToken($tokenAdministrador)->get('/api/terceros/exportar')->assertOk();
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

        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function crearTercero(Empresa $empresa, string $documento, string $razonSocial): Tercero
    {
        return $empresa->terceros()->create([
            'tipo_documento' => '6',
            'numero_documento' => $documento,
            'razon_social' => $razonSocial,
            'es_cliente' => true,
            'activo' => true,
        ]);
    }

    private function respuestaSunatRuc(string $ruc, string $razonSocial, string $estado): string
    {
        return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns="http://service.consultarucws.registro.servicio2.sunat.gob.pe/">'
            .'<soap:Body><ns:buscarRucResponse><return><estado>00</estado><estadoDesc>'.$estado.'</estadoDesc>'
            .'<nombre>'.$razonSocial.'</nombre><numRuc>'.$ruc.'</numRuc>'
            .'</return></ns:buscarRucResponse></soap:Body></soap:Envelope>';
    }

    private function crearToken(User $usuario, ?Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);

        if ($empresa !== null) {
            $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();
        }

        return $token->plainTextToken;
    }

    /** @param list<string> $nombresPermisos */
    private function tokenConPermisos(Empresa $empresa, string $nombreRol, array $nombresPermisos): string
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $teamAnterior = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($empresa->id);

        try {
            $rol = Role::query()->create([
                'name' => $nombreRol.'-'.$empresa->id,
                'guard_name' => 'web',
                'empresa_id' => $empresa->id,
            ]);
            $rol->syncPermissions(array_map(
                fn (string $permiso): Permission => Permission::findOrCreate($permiso, 'web'),
                $nombresPermisos,
            ));
            $usuario->assignRole($rol);
        } finally {
            $registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        $token = $usuario->createToken($nombreRol);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
