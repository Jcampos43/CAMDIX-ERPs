<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Producto;
use App\Services\CatalogoDemostrativoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class CatalogoDemostrativoServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_catalogo_demo_idempotente_y_sin_movimientos_financieros_o_de_inventario(): void
    {
        $empresa = $this->crearEmpresa();
        $servicio = app(CatalogoDemostrativoService::class);

        $primeraEjecucion = $servicio->sembrar($empresa);
        $segundaEjecucion = $servicio->sembrar($empresa);

        $this->assertCount(9, $primeraEjecucion['creados']);
        $this->assertCount(0, $primeraEjecucion['existentes']);
        $this->assertCount(0, $segundaEjecucion['creados']);
        $this->assertCount(9, $segundaEjecucion['existentes']);
        $this->assertDatabaseCount('terceros', 2);
        $this->assertDatabaseCount('categorias_productos', 2);
        $this->assertDatabaseCount('unidades_medida', 1);
        $this->assertDatabaseCount('productos', 3);
        $this->assertDatabaseCount('almacenes', 1);
        $this->assertDatabaseCount('users', 0);

        foreach (['cuentas_por_cobrar', 'cuentas_por_pagar', 'documentos_financieros_venta', 'movimientos_inventario', 'movimientos_tesoreria'] as $tabla) {
            if (Schema::hasTable($tabla)) {
                $this->assertDatabaseCount($tabla, 0);
            }
        }

        $this->assertDatabaseHas('productos', ['codigo' => 'DEMO-PROD-001', 'controla_existencias' => true]);
        $this->assertDatabaseHas('productos', ['codigo' => 'DEMO-SERV-001', 'tipo' => 'servicio', 'controla_existencias' => false]);
        $this->assertDatabaseHas('productos', [
            'codigo' => 'DEMO-PROD-FISICO-001',
            'peso_unitario_kg' => '2.500000',
            'volumen_unitario_m3' => '0.012000',
        ]);
        $this->assertDatabaseHas('unidades_medida', ['codigo' => 'DEMO-UNID', 'codigo_sunat' => null]);
    }

    public function test_no_sobrescribe_un_producto_personalizado_que_ya_use_un_codigo_demo(): void
    {
        $empresa = $this->crearEmpresa();
        $categoria = $empresa->categoriasProductos()->create([
            'codigo' => 'CAT-ORIGINAL',
            'nombre' => 'Categoría conservada',
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UNID-ORIGINAL',
            'descripcion' => 'Unidad original',
            'simbolo' => 'u',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'categoria_id' => $categoria->getKey(),
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => 'DEMO-PROD-001',
            'nombre' => 'Producto personalizado',
            'tipo' => 'producto',
            'precio_venta' => '9.99',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        app(CatalogoDemostrativoService::class)->sembrar($empresa);

        $this->assertDatabaseHas('productos', [
            'id' => $producto->getKey(),
            'nombre' => 'Producto personalizado',
            'precio_venta' => '9.99',
            'categoria_id' => $categoria->getKey(),
            'unidad_medida_id' => $unidad->getKey(),
        ]);
    }

    public function test_catalogos_demo_se_aislan_y_pueden_repetir_codigos_en_empresas_distintas(): void
    {
        $empresaA = $this->crearEmpresa(['numero_documento' => '20999999992']);
        $empresaB = $this->crearEmpresa(['numero_documento' => '20999999993']);
        $servicio = app(CatalogoDemostrativoService::class);

        $servicio->sembrar($empresaA);
        $servicio->sembrar($empresaB);

        $this->assertDatabaseCount('productos', 6);
        $this->assertDatabaseCount('terceros', 4);
        $this->assertSame(3, Producto::query()->where('empresa_id', $empresaA->getKey())->count());
        $this->assertSame(3, Producto::query()->where('empresa_id', $empresaB->getKey())->count());
        $this->assertSame(2, Producto::query()->where('codigo', 'DEMO-PROD-001')->count());
    }

    public function test_no_restaura_ni_reutiliza_un_codigo_demo_archivado(): void
    {
        $empresa = $this->crearEmpresa();
        $categoria = $empresa->categoriasProductos()->create([
            'codigo' => 'CAT-ARCHIVADO',
            'nombre' => 'Categoría archivada',
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UNID-ARCHIVADA',
            'descripcion' => 'Unidad archivada',
            'simbolo' => 'u',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'categoria_id' => $categoria->getKey(),
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => 'DEMO-PROD-001',
            'nombre' => 'Producto archivado',
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'activo' => false,
        ]);
        $producto->delete();

        try {
            app(CatalogoDemostrativoService::class)->sembrar($empresa);
            $this->fail('Un código reservado por un producto archivado no debe reutilizarse.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('ya está reservado', $exception->getMessage());
        }

        $this->assertDatabaseCount('terceros', 0);
        $this->assertDatabaseCount('unidades_medida', 1);
        $this->assertNotNull(Producto::withTrashed()->findOrFail($producto->getKey())->deleted_at);
    }

    public function test_rechaza_archivar_o_crear_datos_en_una_empresa_inactiva(): void
    {
        $empresa = $this->crearEmpresa(['activo' => false]);

        try {
            app(CatalogoDemostrativoService::class)->sembrar($empresa);
            $this->fail('Una empresa inactiva no debe recibir datos demo.');
        } catch (LogicException $exception) {
            $this->assertSame('No se generan datos demostrativos para una empresa inactiva.', $exception->getMessage());
        }

        $this->assertDatabaseCount('productos', 0);
    }

    public function test_bloquea_una_base_de_datos_de_desarrollo_conocida(): void
    {
        config([
            'app.env' => 'local',
            'database.default' => 'demo-guard',
            'database.connections.demo-guard' => [
                'driver' => 'sqlite',
                'database' => 'camdix_erp',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        try {
            app(CatalogoDemostrativoService::class)->validarEntornoAislado();
            $this->fail('La base camdix_erp debe rechazarse para datos demo.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('solo se permiten', $exception->getMessage());
        } finally {
            config(['app.env' => 'testing', 'database.default' => 'sqlite']);
        }
    }

    public function test_admite_driver_mariadb_solo_en_entorno_local_con_nombre_demo_aislado(): void
    {
        $entornoOriginal = app()->environment();
        $configuracionOriginal = [
            'database.default' => config('database.default'),
        ];
        app()->detectEnvironment(fn (): string => 'local');
        config([
            'database.default' => 'conexion-demo-mariadb',
            'database.connections.conexion-demo-mariadb' => [
                'driver' => 'mariadb',
                'database' => 'camdix_erp_demo_validacion',
            ],
        ]);

        try {
            app(CatalogoDemostrativoService::class)->validarEntornoAislado();
            $this->assertTrue(true);
        } catch (LogicException $exception) {
            $this->fail('MariaDB local con nombre aislado debe admitirse: '.$exception->getMessage());
        } finally {
            config($configuracionOriginal);
            config()->offsetUnset('database.connections.conexion-demo-mariadb');
            app()->detectEnvironment(fn (): string => $entornoOriginal);
        }
    }

    /** @param array<string, mixed> $atributos */
    private function crearEmpresa(array $atributos = []): Empresa
    {
        return Empresa::query()->create(array_merge([
            'razon_social' => 'Empresa demo de pruebas',
            'numero_documento' => '20999999991',
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ], $atributos));
    }
}
