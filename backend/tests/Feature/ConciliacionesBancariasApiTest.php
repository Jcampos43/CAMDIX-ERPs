<?php

namespace Tests\Feature;

use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ConciliacionesBancariasApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 98000000000;

    public function test_importa_saldo_exacto_concilia_1_a_1_y_audita_desconciliacion(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('CONCILIAR');
        $cuenta = $this->crearCuenta($empresa, 'PEN');
        $ingreso = $this->registrarMovimiento($token, $cuenta->getKey(), 'ingreso', '100.00', 'ingreso-conciliar-01');
        $egreso = $this->registrarMovimiento($token, $cuenta->getKey(), 'egreso', '20.00', 'egreso-conciliar-01');

        $datos = $this->datosExtracto($cuenta->getKey(), 'conciliacion-extracto-01', '0.00', '80.00', [
            $this->linea('ingreso', '100.00', 'Ingreso del cliente'),
            $this->linea('egreso', '20.00', 'Cargo bancario previamente registrado'),
        ]);
        $creado = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $datos)
            ->assertCreated()->assertJsonPath('extracto_bancario.moneda', 'PEN')
            ->assertJsonPath('extracto_bancario.saldo_final', '80.00')
            ->assertJsonPath('extracto_bancario.lineas.0.conciliacion_actual', null);
        $extractoId = $creado->json('extracto_bancario.id');
        $lineas = $creado->json('extracto_bancario.lineas');

        $this->solicitudConToken($token)->getJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[0]['id'].'/candidatos')
            ->assertOk()->assertJsonCount(1, 'movimientos_tesoreria.data')
            ->assertJsonPath('movimientos_tesoreria.data.0.id', $ingreso);
        $this->solicitudConToken($token)->getJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[1]['id'].'/candidatos')
            ->assertOk()->assertJsonCount(1, 'movimientos_tesoreria.data')
            ->assertJsonPath('movimientos_tesoreria.data.0.id', $egreso);

        $datosMatchIngreso = [
            'movimiento_tesoreria_id' => $ingreso,
            'clave_idempotencia' => 'conciliar-linea-ingreso-01',
        ];
        $matchIngreso = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[0]['id'].'/conciliacion', $datosMatchIngreso)
            ->assertCreated()->assertJsonPath('conciliacion_bancaria.evento', 'conciliar');
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[0]['id'].'/conciliacion', $datosMatchIngreso)
            ->assertOk()->assertJsonPath('conciliacion_bancaria.id', $matchIngreso->json('conciliacion_bancaria.id'));
        $this->solicitudConToken($token)->getJson('/api/conciliaciones-bancarias/extractos/'.$extractoId)
            ->assertOk()
            ->assertJsonPath('extracto_bancario.lineas.0.conciliacion_actual.id', $matchIngreso->json('conciliacion_bancaria.id'))
            ->assertJsonPath('extracto_bancario.lineas.0.conciliacion_actual.evento', 'conciliar');
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[1]['id'].'/conciliacion', [
            'movimiento_tesoreria_id' => $egreso,
            'clave_idempotencia' => 'conciliar-linea-egreso-01',
        ])->assertCreated();

        $this->solicitudConToken($token)->deleteJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[1]['id'].'/conciliacion', [
            'clave_idempotencia' => 'desconciliar-linea-egreso-01',
            'motivo' => 'La fecha requiere revisión manual.',
        ])->assertNoContent();
        $this->solicitudConToken($token)->getJson('/api/conciliaciones-bancarias/extractos/'.$extractoId)
            ->assertOk()
            ->assertJsonPath('extracto_bancario.lineas.1.conciliacion_actual', null)
            ->assertJsonPath('extracto_bancario.lineas.0.conciliacion_actual.evento', 'conciliar');
        $this->assertDatabaseCount('conciliaciones_bancarias', 3);
        $this->assertDatabaseHas('conciliaciones_bancarias', [
            'empresa_id' => $empresa->getKey(), 'linea_extracto_bancario_id' => $lineas[1]['id'],
            'movimiento_tesoreria_id' => $egreso, 'evento' => 'desconciliar',
        ]);
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/cerrar')
            ->assertStatus(409);

        $reconciliadoDeNuevo = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[1]['id'].'/conciliacion', [
            'movimiento_tesoreria_id' => $egreso,
            'clave_idempotencia' => 'conciliar-linea-egreso-02',
        ])->assertCreated();
        $this->solicitudConToken($token)->getJson('/api/conciliaciones-bancarias/extractos/'.$extractoId)
            ->assertOk()
            ->assertJsonPath('extracto_bancario.lineas.1.conciliacion_actual.id', $reconciliadoDeNuevo->json('conciliacion_bancaria.id'))
            ->assertJsonPath('extracto_bancario.lineas.1.conciliacion_actual.evento', 'conciliar');
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/cerrar')
            ->assertOk()->assertJsonPath('extracto_bancario.usuario_cierra_id', $usuario->getKey());
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[1]['id'].'/conciliacion', [
            'movimiento_tesoreria_id' => $egreso,
            'clave_idempotencia' => 'conciliar-cerrado-01',
        ])->assertStatus(409);
        $this->solicitudConToken($token)->deleteJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineas[0]['id'].'/conciliacion', [
            'clave_idempotencia' => 'desconciliar-cerrado-01', 'motivo' => 'El extracto está cerrado.',
        ])->assertStatus(409);

        $this->assertDatabaseCount('movimientos_tesoreria', 2);
        $this->assertDatabaseCount('lineas_extracto_bancario', 2);
        $this->assertDatabaseCount('conciliaciones_bancarias', 4);
    }

    public function test_importacion_es_idempotente_rechaza_mismo_token_con_otro_hash_y_valida_saldo(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('IDEMPOTENCIA');
        $cuenta = $this->crearCuenta($empresa, 'USD');
        $datos = $this->datosExtracto($cuenta->getKey(), 'extracto-idempotencia-01', '50.00', '58.25', [
            $this->linea('ingreso', '10.00', 'Depósito'),
            $this->linea('egreso', '1.75', 'Cargo'),
        ]);
        $primero = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $datos)->assertCreated();
        $segundo = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $datos)
            ->assertOk()->assertJsonPath('extracto_bancario.id', $primero->json('extracto_bancario.id'));

        $mismoContenidoOtraClave = $datos;
        $mismoContenidoOtraClave['clave_idempotencia'] = 'extracto-contenido-identico-01';
        $tercero = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $mismoContenidoOtraClave)
            ->assertOk()->assertJsonPath('extracto_bancario.id', $primero->json('extracto_bancario.id'));

        $datosDistintos = $datos;
        $datosDistintos['saldo_final'] = '58.24';
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $datosDistintos)->assertStatus(409);

        $contenidoDistintoMismoPeriodo = $datos;
        $contenidoDistintoMismoPeriodo['clave_idempotencia'] = 'extracto-mismo-periodo-otro-hash';
        $contenidoDistintoMismoPeriodo['lineas'][0]['descripcion'] = 'Contenido diferente para el mismo periodo.';
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $contenidoDistintoMismoPeriodo)
            ->assertStatus(409);

        $datosSaldoIncorrecto = $this->datosExtracto($cuenta->getKey(), 'extracto-saldo-incorrecto-01', '50.00', '58.24', [
            $this->linea('ingreso', '10.00', 'Depósito'),
            $this->linea('egreso', '1.75', 'Cargo'),
        ]);
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $datosSaldoIncorrecto)
            ->assertUnprocessable()->assertJsonValidationErrors(['saldo_final']);

        $this->assertDatabaseCount('extractos_bancarios', 1);
        $this->assertDatabaseCount('lineas_extracto_bancario', 2);
        $this->assertSame($primero->json('extracto_bancario.id'), $segundo->json('extracto_bancario.id'));
        $this->assertSame($primero->json('extracto_bancario.id'), $tercero->json('extracto_bancario.id'));
    }

    public function test_movimiento_de_otra_empresa_o_cuenta_no_se_muestra_ni_se_puede_conciliar(): void
    {
        [$empresaA, , $tokenA] = $this->prepararAdministrador('AISLAR-A');
        [$empresaB, , $tokenB] = $this->prepararAdministrador('AISLAR-B');
        $cuentaA = $this->crearCuenta($empresaA, 'PEN');
        $cuentaB = $this->crearCuenta($empresaB, 'PEN');
        $movimientoB = $this->registrarMovimiento($tokenB, $cuentaB->getKey(), 'ingreso', '15.00', 'ingreso-aislar-b-01');
        $datos = $this->datosExtracto($cuentaA->getKey(), 'extracto-aislar-a-01', '0.00', '15.00', [
            $this->linea('ingreso', '15.00', 'Línea de A'),
        ]);
        $extractoA = $this->solicitudConToken($tokenA)->postJson('/api/conciliaciones-bancarias/extractos', $datos)->assertCreated();
        $extractoId = $extractoA->json('extracto_bancario.id');
        $lineaId = $extractoA->json('extracto_bancario.lineas.0.id');

        $this->solicitudConToken($tokenA)->postJson('/api/conciliaciones-bancarias/extractos', [
            ...$datos, 'empresa_id' => $empresaB->getKey(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->getJson('/api/conciliaciones-bancarias/extractos?por_pagina=100')
            ->assertOk()->assertJsonCount(1, 'extractos_bancarios.data');
        $this->solicitudConToken($tokenA)->getJson('/api/conciliaciones-bancarias/extractos/999999')->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaId.'/conciliacion', [
            'movimiento_tesoreria_id' => $movimientoB,
            'clave_idempotencia' => 'conciliar-movimiento-ajeno-01',
        ])->assertNotFound();

        $otraCuenta = $this->crearCuenta($empresaA, 'PEN');
        $movimientoOtraCuenta = $this->registrarMovimiento($tokenA, $otraCuenta->getKey(), 'ingreso', '15.00', 'ingreso-otra-cuenta-01');
        $this->solicitudConToken($tokenA)->getJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaId.'/candidatos')
            ->assertOk()->assertJsonCount(0, 'movimientos_tesoreria.data');
        $this->solicitudConToken($tokenA)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaId.'/conciliacion', [
            'movimiento_tesoreria_id' => $movimientoOtraCuenta,
            'clave_idempotencia' => 'conciliar-otra-cuenta-01',
        ])->assertNotFound();
        $this->assertDatabaseCount('conciliaciones_bancarias', 0);
        $this->assertSame((int) $empresaB->getKey(), (int) $cuentaB->fresh()->empresa_id);
    }

    public function test_un_movimiento_no_puede_conciliar_dos_lineas_y_un_match_exige_sentido_importe_y_moneda(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('REUSO');
        $cuenta = $this->crearCuenta($empresa, 'PEN');
        $ingreso = $this->registrarMovimiento($token, $cuenta->getKey(), 'ingreso', '20.00', 'ingreso-reuso-01');
        $extracto = $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $this->datosExtracto(
            $cuenta->getKey(), 'extracto-reuso-01', '0.00', '40.00', [
                $this->linea('ingreso', '20.00', 'Depósito 1'),
                $this->linea('ingreso', '20.00', 'Depósito 2'),
            ]
        ))->assertCreated();
        $extractoId = $extracto->json('extracto_bancario.id');
        [$lineaA, $lineaB] = array_column($extracto->json('extracto_bancario.lineas'), 'id');

        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaA.'/conciliacion', [
            'movimiento_tesoreria_id' => $ingreso,
            'clave_idempotencia' => 'conciliar-movimiento-una-vez-01',
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaB.'/conciliacion', [
            'movimiento_tesoreria_id' => $ingreso,
            'clave_idempotencia' => 'conciliar-movimiento-otra-vez-01',
        ])->assertStatus(409);

        $egreso = $this->registrarMovimiento($token, $cuenta->getKey(), 'egreso', '20.00', 'egreso-reuso-01');
        $importeDistinto = $this->registrarMovimiento($token, $cuenta->getKey(), 'ingreso', '21.00', 'ingreso-importe-distinto-01');
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaB.'/conciliacion', [
            'movimiento_tesoreria_id' => $importeDistinto,
            'clave_idempotencia' => 'conciliar-importe-equivocado-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['movimiento_tesoreria_id']);
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos/'.$extractoId.'/lineas/'.$lineaB.'/conciliacion', [
            'movimiento_tesoreria_id' => $egreso,
            'clave_idempotencia' => 'conciliar-sentido-equivocado-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['movimiento_tesoreria_id']);
        $this->assertDatabaseCount('conciliaciones_bancarias', 1);
    }

    public function test_rechaza_saldo_decimales_fuera_de_escala_empresa_id_ajeno_sin_permiso_y_sin_autenticacion(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('VALIDACIONES');
        $cuenta = $this->crearCuenta($empresa, 'PEN');
        $datos = $this->datosExtracto($cuenta->getKey(), 'extracto-decimales-01', '0.00', '1.001', [
            $this->linea('ingreso', '1.001', 'Importe con tres decimales'),
        ]);
        $this->solicitudConToken($token)->postJson('/api/conciliaciones-bancarias/extractos', $datos)
            ->assertUnprocessable()->assertJsonValidationErrors(['saldo_final', 'lineas.0.importe']);

        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $anterior = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($empresa->getKey());
        try {
            $permiso = Permission::findOrCreate('bancos.ver', 'web');
            $rol = Role::query()->create(['empresa_id' => $empresa->getKey(), 'name' => 'lector-'.$empresa->getKey(), 'guard_name' => 'web']);
            $rol->givePermissionTo($permiso);
            $lector->assignRole($rol);
        } finally {
            $registrar->setPermissionsTeamId($anterior);
        }
        $tokenLector = $this->crearToken($lector, $empresa, 'lector');
        $this->solicitudConToken($tokenLector)->getJson('/api/conciliaciones-bancarias/extractos')->assertForbidden();

        Auth::forgetGuards();
        $this->flushHeaders()->getJson('/api/conciliaciones-bancarias/extractos')->assertUnauthorized();
        $tokenSinEmpresa = $this->crearToken($lector, null, 'sin-empresa');
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/conciliaciones-bancarias/extractos')->assertStatus(409);
        $this->assertDatabaseCount('extractos_bancarios', 0);
    }

    private function prepararAdministrador(string $prefijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa conciliación '.$prefijo,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$empresa, $usuario, $this->crearToken($usuario, $empresa, $prefijo)];
    }

    private function crearCuenta(Empresa $empresa, string $moneda): CuentaBancaria
    {
        $codigo = (string) $this->documento++;

        return $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-'.$codigo,
            'nombre' => 'Cuenta '.$codigo,
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => $moneda,
            'activo' => true,
        ]);
    }

    private function registrarMovimiento(string $token, int $cuentaId, string $sentido, string $importe, string $clave): int
    {
        $ruta = $sentido === 'ingreso' ? '/api/tesoreria/movimientos/ingresos' : '/api/tesoreria/movimientos/egresos';
        $respuesta = $this->solicitudConToken($token)->postJson($ruta, [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $cuentaId,
            'fecha' => '2026-12-07',
            'tipo_cambio' => '1',
            'importe' => $importe,
            'clave_idempotencia' => $clave,
            'descripcion' => 'Movimiento para conciliación de prueba',
        ])->assertCreated();

        return (int) $respuesta->json('movimiento.id');
    }

    /** @param list<array<string, mixed>> $lineas @return array<string, mixed> */
    private function datosExtracto(int $cuentaId, string $clave, string $saldoInicial, string $saldoFinal, array $lineas): array
    {
        return [
            'cuenta_bancaria_id' => $cuentaId,
            'fecha_desde' => '2026-12-01',
            'fecha_hasta' => '2026-12-31',
            'saldo_inicial' => $saldoInicial,
            'saldo_final' => $saldoFinal,
            'clave_idempotencia' => $clave,
            'lineas' => $lineas,
        ];
    }

    /** @return array<string, string> */
    private function linea(string $sentido, string $importe, string $descripcion): array
    {
        return [
            'fecha' => '2026-12-07',
            'referencia' => 'REF-'.$descripcion,
            'descripcion' => $descripcion,
            'sentido' => $sentido,
            'importe' => $importe,
        ];
    }

    private function crearToken(User $usuario, ?Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken('conciliacion-'.$nombre);
        if ($empresa !== null) {
            $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();
        }

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
