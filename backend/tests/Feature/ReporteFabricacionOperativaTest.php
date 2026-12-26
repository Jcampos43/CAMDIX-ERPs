<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReporteFabricacionOperativaTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 97300000000;

    private PermissionRegistrar $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
        Route::prefix('api')->group(fn () => require base_path('routes/reportes_fabricacion.php'));
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_reporte_paginado_aisla_empresa_suma_avance_vigente_y_exporta_csv_seguro(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $ordenA = $this->crearOrden($empresaA, $tokenA, 'OP-REPORTE-A', '2026-12-20');
        $ordenB = $this->crearOrden($empresaB, $tokenB, 'OP-REPORTE-B', '2026-12-21');

        $resultado = $this->solicitud($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares", [
            'cantidad' => '4.125000', 'fecha_produccion' => '2026-12-20',
            'clave_idempotencia' => 'reporte-fabricacion-resultado-a',
        ])->assertCreated()->json('resultado.id');
        $this->solicitud($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares/{$resultado}/revertir", [
            'motivo' => 'Correccion de captura.', 'clave_idempotencia' => 'reporte-fabricacion-reversion-a',
        ])->assertOk();
        $this->solicitud($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares", [
            'cantidad' => '2.500000', 'fecha_produccion' => '2026-12-20',
            'clave_idempotencia' => 'reporte-fabricacion-resultado-b',
        ])->assertCreated();

        $this->solicitud($tokenA)->getJson('/api/reportes/fabricacion/ordenes?desde=2026-12-19&hasta=2026-12-22&pagina=1&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.ordenes.total', 1)
            ->assertJsonPath('reporte.ordenes.data.0.id', $ordenA)
            ->assertJsonPath('reporte.ordenes.data.0.cantidad_objetivo', '10.000000')
            ->assertJsonPath('reporte.ordenes.data.0.cantidad_reportada_preliminar', '2.500000')
            ->assertJsonPath('reporte.ordenes.data.0.cantidad_pendiente_preliminar', '7.500000')
            ->assertJsonMissingPath('reporte.ordenes.data.0.cantidad_consumida_material')
            ->assertJsonMissingPath('reporte.ordenes.data.0.cantidad_mermada_material')
            ->assertJsonPath('reporte.alcance', 'Avance operativo preliminar. Las cantidades reportadas no representan producto recibido ni saldo de inventario; las reservas, consumos y mermas se muestran por separado. No calcula WIP ni costo de producto terminado.');

        $this->solicitud($tokenA)->getJson('/api/reportes/fabricacion/ordenes?desde=2026-12-19&hasta=2026-12-22&empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitud($tokenB)->getJson('/api/reportes/fabricacion/ordenes?desde=2026-12-19&hasta=2026-12-22')
            ->assertOk()->assertJsonPath('reporte.ordenes.total', 1)->assertJsonPath('reporte.ordenes.data.0.id', $ordenB);

        DB::table('ordenes_produccion')->where('empresa_id', $empresaA->getKey())->where('id', $ordenA)
            ->update(['producto_nombre_snapshot' => '=2+3']);
        $csv = $this->solicitud($tokenA)->get('/api/reportes/fabricacion/ordenes/exportar?desde=2026-12-19&hasta=2026-12-22')
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString("'=2+3", $csv);
        $this->assertStringNotContainsString('OP-REPORTE-B', $csv);
    }

    public function test_reporte_exige_permisos_y_rechaza_periodos_invalidos(): void
    {
        [$empresa] = $this->prepararAdministrador();
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->getKey(), ['rol' => 'lector', 'activo' => true]);
        $token = $this->crearToken($lector, $empresa, 'lector-reporte-fabricacion');

        $this->solicitud($token)->getJson('/api/reportes/fabricacion/ordenes?desde=2026-12-01&hasta=2026-12-31')
            ->assertForbidden();
        $this->solicitud($token)->get('/api/reportes/fabricacion/ordenes/exportar?desde=2026-12-01&hasta=2026-12-31')
            ->assertForbidden();
        Auth::forgetGuards();
        $this->flushHeaders()->getJson('/api/reportes/fabricacion/ordenes?desde=2026-12-01&hasta=2026-12-31')->assertUnauthorized();

        [, $tokenAdmin] = $this->prepararAdministrador();
        $this->solicitud($tokenAdmin)->getJson('/api/reportes/fabricacion/ordenes?desde=2025-01-01&hasta=2026-12-31')
            ->assertUnprocessable()->assertJsonValidationErrors(['hasta']);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa reporte fabricacion '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        $rol = app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $this->registrar->setPermissionsTeamId($empresa->getKey());
        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$empresa, $this->crearToken($usuario, $empresa, 'admin-'.$empresa->getKey())];
    }

    private function crearOrden(Empresa $empresa, string $token, string $codigo, string $fecha): int
    {
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$codigo, 'descripcion' => 'Unidad '.$codigo, 'simbolo' => 'und', 'activo' => true,
        ]);
        $productoSalida = $this->crearProducto($empresa, $unidad, 'OUT-'.$codigo, 'Producto '.$codigo);
        $productoComponente = $this->crearProducto($empresa, $unidad, 'IN-'.$codigo, 'Componente '.$codigo);
        $formulaResponse = $this->solicitud($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'FORM-'.$codigo,
            'nombre' => 'Formula '.$codigo,
            'producto_id' => $productoSalida->getKey(),
            'version' => [
                'rendimiento' => '1.000000',
                'unidad_medida_id' => $unidad->getKey(),
                'componentes' => [['producto_id' => $productoComponente->getKey(), 'cantidad' => '1.000000']],
            ],
        ])->assertCreated();
        $formulaId = $formulaResponse->json('formula.id');
        $versionId = FormulaProduccion::query()->where('empresa_id', $empresa->getKey())
            ->whereKey($formulaId)->firstOrFail()->versiones()->firstOrFail()->getKey();
        $this->solicitud($token)->postJson("/api/fabricacion/formulas/{$formulaId}/versiones/{$versionId}/publicar")->assertOk();

        return (int) $this->solicitud($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => $codigo,
            'formula_produccion_id' => $formulaId,
            'version_id' => $versionId,
            'cantidad_objetivo' => '10.000000',
            'fecha_programada' => $fecha,
        ])->assertCreated()->json('orden.id');
    }

    private function crearProducto(Empresa $empresa, UnidadMedida $unidad, string $codigo, string $nombre): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(), 'codigo' => $codigo, 'nombre' => $nombre,
            'tipo' => 'producto', 'precio_venta' => '1.00', 'controla_existencias' => true, 'activo' => true,
        ]);
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
