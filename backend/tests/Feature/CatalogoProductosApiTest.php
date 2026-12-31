<?php

namespace Tests\Feature;

use App\Models\CategoriaProducto;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CatalogoProductosApiTest extends TestCase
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

    public function test_crud_de_categorias_permite_jerarquia_y_protege_relaciones(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91111111111');

        $this->solicitudConToken($token)->postJson('/api/categorias-productos', [
            'codigo' => 'ALIMENTOS',
            'nombre' => 'Alimentos',
            'descripcion' => 'Categoría principal',
        ])->assertCreated();
        $padre = CategoriaProducto::query()->where('empresa_id', $empresa->id)->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/categorias-productos', [
            'codigo' => 'BEBIDAS',
            'nombre' => 'Bebidas',
            'categoria_padre_id' => $padre->id,
        ])->assertCreated();
        $hija = CategoriaProducto::query()->where('codigo', 'BEBIDAS')->firstOrFail();

        $this->solicitudConToken($token)->getJson('/api/categorias-productos?buscar=BEBIDAS')
            ->assertOk()
            ->assertJsonPath('categorias.data.0.id', $hija->id)
            ->assertJsonPath('categorias.data.0.categoria_padre_id', $padre->id);

        $this->solicitudConToken($token)->getJson('/api/categorias-productos/'.$hija->id)
            ->assertOk()
            ->assertJsonPath('categoria.nombre', 'Bebidas');

        $this->solicitudConToken($token)->patchJson('/api/categorias-productos/'.$hija->id, [
            'nombre' => 'Bebidas sin alcohol',
            'activo' => false,
        ])->assertOk()
            ->assertJsonPath('categoria.nombre', 'Bebidas sin alcohol')
            ->assertJsonPath('categoria.activo', false);

        $this->solicitudConToken($token)->patchJson('/api/categorias-productos/'.$padre->id, [
            'categoria_padre_id' => $hija->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['categoria_padre_id']);

        $this->solicitudConToken($token)->deleteJson('/api/categorias-productos/'.$padre->id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'categoria_en_uso');

        $this->solicitudConToken($token)->deleteJson('/api/categorias-productos/'.$hija->id)->assertOk();
        $this->solicitudConToken($token)->deleteJson('/api/categorias-productos/'.$padre->id)->assertOk();
        $this->assertDatabaseMissing('categorias_productos', ['id' => $padre->id]);
    }

    public function test_consulta_aprovisiona_categorias_iniciales_una_sola_vez_y_permite_personalizarlas(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91111111112');

        $this->solicitudConToken($token)->getJson('/api/categorias-productos?por_pagina=100')
            ->assertOk()
            ->assertJsonPath('categorias.total', 5);

        $this->assertDatabaseHas('categorias_productos', [
            'empresa_id' => $empresa->id,
            'codigo' => 'CAT-MERCADERIA',
            'nombre' => 'Mercadería',
        ]);
        $this->assertDatabaseHas('categorias_productos', [
            'empresa_id' => $empresa->id,
            'codigo' => 'CAT-SERVICIOS',
            'nombre' => 'Servicios',
        ]);

        $mercaderia = $empresa->categoriasProductos()->where('codigo', 'CAT-MERCADERIA')->firstOrFail();
        $mercaderia->update(['nombre' => 'Artículos de venta']);

        $this->solicitudConToken($token)->getJson('/api/categorias-productos?por_pagina=100')
            ->assertOk()
            ->assertJsonPath('categorias.total', 5)
            ->assertJsonFragment(['id' => $mercaderia->id, 'nombre' => 'Artículos de venta']);

        $this->assertDatabaseCount('categorias_productos', 5);
    }

    public function test_categoria_inicial_se_aprovisiona_solo_en_la_empresa_consultada(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('91111111113');
        [, $empresaB] = $this->prepararAdministrador('91111111114');

        $this->solicitudConToken($tokenA)->getJson('/api/categorias-productos?por_pagina=100')->assertOk();

        $this->assertDatabaseCount('categorias_productos', 5);
        $this->assertSame(5, $empresaA->categoriasProductos()->count());
        $this->assertSame(0, $empresaB->categoriasProductos()->count());
        $this->assertSame('1', $empresaA->configuraciones()->where('clave', 'catalogo_categorias_iniciales_version')->value('valor'));
        $this->assertDatabaseMissing('empresa_configuraciones', [
            'empresa_id' => $empresaB->id,
            'clave' => 'catalogo_categorias_iniciales_version',
        ]);
    }

    public function test_categoria_rechaza_codigo_duplicado_y_padre_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('91222222221');
        [, $empresaB] = $this->prepararAdministrador('91222222222');
        $padreAjeno = $this->crearCategoria($empresaB, 'AJENA', 'Categoría ajena');
        $this->crearCategoria($empresaA, 'DUPLICADA', 'Categoría existente');

        $this->solicitudConToken($tokenA)->postJson('/api/categorias-productos', [
            'codigo' => 'DUPLICADA',
            'nombre' => 'Duplicada',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        $this->solicitudConToken($tokenA)->postJson('/api/categorias-productos', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'BODY',
            'nombre' => 'Empresa desde el body',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/categorias-productos', [
            'codigo' => 'HIJA',
            'nombre' => 'Hija ajena',
            'categoria_padre_id' => $padreAjeno->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['categoria_padre_id']);

        $this->assertDatabaseMissing('categorias_productos', ['empresa_id' => $empresaA->id, 'codigo' => 'HIJA']);
    }

    public function test_crud_de_unidades_y_codigos_sunat_por_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('91333333331');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('91333333332');

        $this->solicitudConToken($tokenA)->postJson('/api/unidades-medida', [
            'codigo' => 'UNIDAD',
            'codigo_sunat' => 'NIU',
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
        ])->assertCreated()
            ->assertJsonPath('unidad_medida.empresa_id', $empresaA->id)
            ->assertJsonPath('unidad_medida.activo', true);
        $unidad = UnidadMedida::query()->where('empresa_id', $empresaA->id)->firstOrFail();

        $this->solicitudConToken($tokenA)->getJson('/api/unidades-medida?buscar=NIU')
            ->assertOk()
            ->assertJsonPath('unidades_medida.data.0.id', $unidad->id);
        $this->solicitudConToken($tokenA)->getJson('/api/unidades-medida/'.$unidad->id)
            ->assertOk()
            ->assertJsonPath('unidad_medida.simbolo', 'und');
        $this->solicitudConToken($tokenA)->patchJson('/api/unidades-medida/'.$unidad->id, [
            'descripcion' => 'Unidad actualizada',
            'activo' => false,
        ])->assertOk()
            ->assertJsonPath('unidad_medida.descripcion', 'Unidad actualizada')
            ->assertJsonPath('unidad_medida.activo', false);

        $this->solicitudConToken($tokenA)->postJson('/api/unidades-medida', [
            'codigo' => 'UNIDAD',
            'codigo_sunat' => 'NIU',
            'descripcion' => 'Duplicada',
            'simbolo' => 'und',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo', 'codigo_sunat']);

        $this->solicitudConToken($tokenA)->postJson('/api/unidades-medida', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'BODY',
            'descripcion' => 'Empresa desde el body',
            'simbolo' => 'body',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenB)->postJson('/api/unidades-medida', [
            'codigo' => 'UNIDAD',
            'codigo_sunat' => 'NIU',
            'descripcion' => 'Unidad de otra empresa',
            'simbolo' => 'und',
        ])->assertCreated();

        $unidadLibre = $this->crearUnidad($empresaA, 'LIBRE', null);
        $this->solicitudConToken($tokenA)->deleteJson('/api/unidades-medida/'.$unidadLibre->id)->assertOk();
        $this->assertDatabaseMissing('unidades_medida', ['id' => $unidadLibre->id]);
    }

    public function test_codigo_sunat_se_normaliza_y_rechaza_valores_fuera_del_formato_de_tres_caracteres(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91333333339');

        $respuesta = $this->solicitudConToken($token)->postJson('/api/unidades-medida', [
            'codigo' => 'UNIDAD-ESTANDAR',
            'codigo_sunat' => 'niu',
            'descripcion' => 'Unidad estándar',
            'simbolo' => 'und',
        ])->assertCreated()
            ->assertJsonPath('unidad_medida.codigo_sunat', 'NIU');

        $unidad = UnidadMedida::query()->where('empresa_id', $empresa->id)->where('codigo', 'UNIDAD-ESTANDAR')->firstOrFail();
        $this->assertSame('NIU', $respuesta->json('unidad_medida.codigo_sunat'));

        $this->solicitudConToken($token)->patchJson('/api/unidades-medida/'.$unidad->id, [
            'codigo_sunat' => 'KILOG',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo_sunat']);

        $this->assertDatabaseHas('unidades_medida', [
            'id' => $unidad->id,
            'codigo_sunat' => 'NIU',
        ]);

        $this->solicitudConToken($token)->postJson('/api/unidades-medida', [
            'codigo' => 'SIN-SUNAT',
            'descripcion' => 'Unidad personalizada',
            'simbolo' => 'u',
            'codigo_sunat' => null,
        ])->assertCreated()->assertJsonPath('unidad_medida.codigo_sunat', null);
    }

    public function test_catalogo_sunat_se_precarga_al_abrir_unidades_sin_reemplazar_unidades_existentes(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('91333333340');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('91333333341');
        $unidadPersonalizada = $empresaA->unidadesMedida()->create([
            'codigo' => 'NIU',
            'codigo_sunat' => null,
            'descripcion' => 'Unidad propia previa',
            'simbolo' => 'u',
            'activo' => false,
        ]);
        $unidadSunatPersonalizada = $empresaA->unidadesMedida()->create([
            'codigo' => 'KGM-PREVIO',
            'codigo_sunat' => 'KGM',
            'descripcion' => 'Kilogramo con nombre empresarial',
            'simbolo' => 'kgx',
            'activo' => false,
        ]);

        $this->assertDatabaseCount('unidades_medida', 2);

        $this->solicitudConToken($tokenA)->getJson('/api/unidades-medida?por_pagina=100')
            ->assertOk()
            ->assertJsonPath('unidades_medida.total', 63);

        $this->assertDatabaseHas('unidades_medida', [
            'empresa_id' => $empresaA->id,
            'codigo_sunat' => 'KGM',
            'descripcion' => 'Kilogramo con nombre empresarial',
            'activo' => false,
        ]);
        $this->assertDatabaseHas('unidades_medida', [
            'empresa_id' => $empresaA->id,
            'codigo' => 'NIU',
            'codigo_sunat' => null,
            'descripcion' => 'Unidad propia previa',
            'activo' => false,
        ]);
        $this->assertDatabaseHas('unidades_medida', [
            'empresa_id' => $empresaA->id,
            'codigo' => 'SUNAT-NIU',
            'codigo_sunat' => 'NIU',
            'descripcion' => 'UNIDAD (BIENES)',
        ]);
        $this->assertDatabaseHas('unidades_medida', [
            'id' => $unidadSunatPersonalizada->id,
            'codigo' => 'KGM-PREVIO',
            'codigo_sunat' => 'KGM',
            'descripcion' => 'Kilogramo con nombre empresarial',
            'activo' => false,
        ]);

        $totalEmpresaA = UnidadMedida::query()->where('empresa_id', $empresaA->id)->count();
        $this->solicitudConToken($tokenA)->getJson('/api/unidades-medida?por_pagina=100')->assertOk();
        $this->assertSame($totalEmpresaA, UnidadMedida::query()->where('empresa_id', $empresaA->id)->count());
        $this->assertSame(0, UnidadMedida::query()->where('empresa_id', $empresaB->id)->count());

        $this->solicitudConToken($tokenB)->getJson('/api/unidades-medida?por_pagina=100')
            ->assertOk()
            ->assertJsonPath('unidades_medida.total', 62);
        $this->assertSame(62, UnidadMedida::query()->where('empresa_id', $empresaB->id)->count());
    }

    public function test_productos_y_servicios_tienen_valores_por_defecto_y_control_independiente_de_existencias(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91444444441');
        $this->solicitudConToken($token)->putJson('/api/configuracion/afectaciones-tributarias', [
            'afectaciones' => [
                '10' => ['nombre' => 'Gravado', 'porcentaje' => '18.0000', 'activo' => true],
            ],
        ])->assertOk();
        $categoria = $this->crearCategoria($empresa, 'INSUMOS', 'Insumos');
        $unidad = $this->crearUnidad($empresa, 'UNIDAD', 'NIU');

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'P-001',
            'codigo_barras' => '7800000000012',
            'codigo_catalogo_sunat' => 'CAT-001',
            'nombre' => 'Producto de prueba',
            'descripcion' => 'Producto con inventario',
            'tipo' => 'producto',
            'categoria_id' => $categoria->id,
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => 25.5,
            'precio_compra_referencial' => 15,
            'peso_unitario_kg' => '2.450000',
            'volumen_unitario_m3' => '0.015000',
            'tipo_afectacion_tributaria' => '10',
        ])->assertCreated()
            ->assertJsonPath('producto.empresa_id', $empresa->id)
            ->assertJsonPath('producto.tipo', 'producto')
            ->assertJsonPath('producto.controla_existencias', true)
            ->assertJsonPath('producto.controla_lotes', false)
            ->assertJsonPath('producto.controla_vencimientos', false)
            ->assertJsonPath('producto.controla_series', false)
            ->assertJsonPath('producto.peso_unitario_kg', '2.450000')
            ->assertJsonPath('producto.volumen_unitario_m3', '0.015000')
            ->assertJsonPath('producto.tipo_afectacion_tributaria', '10');

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'P-INVALIDO',
            'nombre' => 'Producto sin afectación configurada',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '1.00',
            'tipo_afectacion_tributaria' => 'inexistente',
        ])->assertUnprocessable()->assertJsonValidationErrors(['tipo_afectacion_tributaria']);

        $producto = Producto::query()->where('codigo', 'P-001')->firstOrFail();

        $this->solicitudConToken($token)->getJson('/api/productos?tipo=producto&controla_existencias=1')
            ->assertOk()
            ->assertJsonPath('productos.data.0.id', $producto->id)
            ->assertJsonPath('productos.data.0.categoria.id', $categoria->id)
            ->assertJsonPath('productos.data.0.unidad_medida.id', $unidad->id);
        $this->solicitudConToken($token)->getJson('/api/productos/'.$producto->id)
            ->assertOk()
            ->assertJsonPath('producto.codigo_barras', '7800000000012');
        $this->solicitudConToken($token)->patchJson('/api/productos/'.$producto->id, [
            'nombre' => 'Producto actualizado',
            'precio_venta' => '27.00',
        ])->assertOk()
            ->assertJsonPath('producto.nombre', 'Producto actualizado')
            ->assertJsonPath('producto.precio_venta', '27.00');

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'S-001',
            'nombre' => 'Servicio de instalación',
            'tipo' => 'servicio',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '80.00',
        ])->assertCreated()
            ->assertJsonPath('producto.tipo', 'servicio')
            ->assertJsonPath('producto.controla_existencias', false)
            ->assertJsonPath('producto.controla_lotes', false)
            ->assertJsonPath('producto.controla_vencimientos', false)
            ->assertJsonPath('producto.controla_series', false)
            ->assertJsonPath('producto.categoria_id', null)
            ->assertJsonPath('producto.tipo_afectacion_tributaria', null);

        $servicio = Producto::query()->where('codigo', 'S-001')->firstOrFail();
        $this->solicitudConToken($token)->patchJson('/api/productos/'.$servicio->id, [
            'peso_unitario_kg' => '1.000000',
        ])->assertUnprocessable()->assertJsonValidationErrors(['peso_unitario_kg']);

        $this->solicitudConToken($token)->deleteJson('/api/productos/'.$producto->id)->assertOk();
        $this->assertSoftDeleted('productos', ['id' => $producto->id]);

        $this->solicitudConToken($token)->deleteJson('/api/categorias-productos/'.$categoria->id)
            ->assertStatus(409);
        $this->solicitudConToken($token)->deleteJson('/api/unidades-medida/'.$unidad->id)
            ->assertStatus(409);

        $this->solicitudConToken($token)->deleteJson('/api/productos/'.$servicio->id)->assertOk();
    }

    public function test_codigos_sku_y_barras_son_unicos_por_empresa_y_quedan_reservados(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('91555555551');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('91555555552');
        $unidadA = $this->crearUnidad($empresaA, 'UND', 'NIU');
        $unidadB = $this->crearUnidad($empresaB, 'UND', 'NIU');
        $this->crearProducto($empresaA, $unidadA, 'SKU-1', '7800000000100')->delete();

        $this->solicitudConToken($tokenA)->postJson('/api/productos', [
            'codigo' => 'SKU-1',
            'codigo_barras' => '7800000000100',
            'nombre' => 'Duplicado',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidadA->id,
            'precio_venta' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo', 'codigo_barras']);

        $this->solicitudConToken($tokenB)->postJson('/api/productos', [
            'codigo' => 'SKU-1',
            'codigo_barras' => '7800000000100',
            'nombre' => 'Mismo código en otra empresa',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidadB->id,
            'precio_venta' => 1,
        ])->assertCreated();
    }

    public function test_no_se_aceptan_empresa_categoria_o_unidad_de_otro_tenant(): void
    {
        [$usuario, $empresaA, $tokenA] = $this->prepararAdministrador('91666666661');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('91666666662');
        $categoriaB = $this->crearCategoria($empresaB, 'CAT-B', 'Categoría B');
        $unidadB = $this->crearUnidad($empresaB, 'UNI-B', 'NIU');
        $productoB = $this->crearProducto($empresaB, $unidadB, 'SKU-B', null);
        $empresaB->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);

        $this->solicitudConToken($tokenA)->withHeader('X-Empresa-Id', (string) $empresaB->id)
            ->getJson('/api/productos')
            ->assertOk()
            ->assertJsonCount(0, 'productos.data');

        $this->solicitudConToken($tokenA)->postJson('/api/productos', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'CROSS-1',
            'nombre' => 'No se crea',
            'tipo' => 'producto',
            'categoria_id' => $categoriaB->id,
            'unidad_medida_id' => $unidadB->id,
            'precio_venta' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'categoria_id', 'unidad_medida_id']);

        $this->solicitudConToken($tokenA)->getJson('/api/categorias-productos/'.$categoriaB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/categorias-productos/'.$categoriaB->id, [
            'nombre' => 'Cambio cruzado',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson('/api/categorias-productos/'.$categoriaB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/unidades-medida/'.$unidadB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/unidades-medida/'.$unidadB->id, [
            'descripcion' => 'Cambio cruzado',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson('/api/unidades-medida/'.$unidadB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/productos/'.$productoB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/productos/'.$productoB->id, [
            'nombre' => 'Cambio cruzado',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson('/api/productos/'.$productoB->id)->assertNotFound();

        $this->assertDatabaseMissing('productos', ['codigo' => 'CROSS-1']);
        $this->assertDatabaseHas('productos', ['id' => $productoB->id, 'empresa_id' => $empresaB->id, 'deleted_at' => null]);
        $this->solicitudConToken($tokenB)->getJson('/api/productos')->assertOk();
    }

    public function test_productos_no_pueden_referenciar_categoria_ni_unidad_inactivas(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91677777771');
        $categoria = $this->crearCategoria($empresa, 'INACTIVA', 'Categoría inactiva');
        $unidad = $this->crearUnidad($empresa, 'INACTIVA', 'NIU');
        $categoria->update(['activo' => false]);
        $unidad->update(['activo' => false]);

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'SKU-INACTIVO',
            'nombre' => 'No debe asociarse',
            'tipo' => 'producto',
            'categoria_id' => $categoria->id,
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['categoria_id', 'unidad_medida_id']);
    }

    public function test_usuario_sin_permisos_no_accede_y_editar_no_otorga_permiso_para_archivar(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador('91777777771');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenSinPermisos = $this->crearToken($usuario, $empresa, 'lector-sin-permisos');

        $this->solicitudConToken($tokenSinPermisos)->getJson('/api/productos')->assertForbidden();

        $rol = $this->asignarPermisos($usuario, $empresa, 'editor_productos', ['productos.ver', 'productos.editar']);
        $this->assertSame('editor_productos', $rol->name);
        $tokenEditor = $this->crearToken($usuario, $empresa, 'editor-productos');
        $unidad = $this->crearUnidad($empresa, 'UND', 'NIU');
        $producto = $this->crearProducto($empresa, $unidad, 'SKU-EDIT', null);

        $this->solicitudConToken($tokenEditor)->getJson('/api/productos')->assertOk();
        $this->solicitudConToken($tokenEditor)->postJson('/api/productos', [
            'codigo' => 'SKU-NO',
            'nombre' => 'Sin permiso crear',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => 1,
        ])->assertForbidden();
        $this->solicitudConToken($tokenEditor)->patchJson('/api/productos/'.$producto->id, [
            'activo' => false,
        ])->assertForbidden();

        $this->solicitudConToken($tokenAdmin)->getJson('/api/productos')->assertOk();
        $this->assertDatabaseHas('productos', ['id' => $producto->id, 'activo' => true]);
    }

    public function test_documento_de_producto_y_tipo_tributario_se_validan_sin_imponer_un_afectacion_unica(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91888888881');
        $unidad = $this->crearUnidad($empresa, 'UND', 'NIU');

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRIB-1',
            'nombre' => 'Producto sin impuesto definido aún',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '0.00',
            'tipo_afectacion_tributaria' => null,
            'controla_existencias' => false,
        ])->assertCreated()
            ->assertJsonPath('producto.controla_existencias', false)
            ->assertJsonPath('producto.tipo_afectacion_tributaria', null);

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRIB-2',
            'nombre' => 'Producto gravado',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '-1.00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['precio_venta']);
    }

    public function test_trazabilidad_requiere_producto_con_existencias_y_no_se_activa_con_saldo_historico(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91888888882');
        $unidad = $this->crearUnidad($empresa, 'UND', 'NIU');

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRAZA-INVALIDO',
            'nombre' => 'Control de vencimiento sin lote',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '1.00',
            'controla_vencimientos' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['controla_vencimientos']);

        $producto = $this->crearProducto($empresa, $unidad, 'TRAZA-CON-SALDO', null);
        $almacen = $empresa->almacenes()->create(['codigo' => 'TRAZA', 'nombre' => 'Almacén traza', 'activo' => true]);
        $empresa->existenciasAlmacen()->create([
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1.000000',
            'costo_promedio' => '2.0000000000',
        ]);

        $this->solicitudConToken($token)->patchJson('/api/productos/'.$producto->id, [
            'controla_lotes' => true,
            'controla_vencimientos' => true,
        ])->assertStatus(409);

        $this->assertDatabaseHas('productos', [
            'id' => $producto->id,
            'controla_lotes' => false,
            'controla_vencimientos' => false,
        ]);
    }

    public function test_trazabilidad_de_producto_es_opcional_y_no_combina_lotes_con_series(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('91888888883');
        $unidad = $this->crearUnidad($empresa, 'UND-TRAZA', 'NIU');

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRAZA-DOS-MODOS',
            'nombre' => 'Producto con dos trazabilidades',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '1.00',
            'controla_lotes' => true,
            'controla_series' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['controla_series']);

        $this->assertDatabaseMissing('productos', ['empresa_id' => $empresa->id, 'codigo' => 'TRAZA-DOS-MODOS']);

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRAZA-LOTE',
            'nombre' => 'Producto por lote con vencimiento',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '1.00',
            'controla_lotes' => true,
            'controla_vencimientos' => true,
        ])->assertCreated()
            ->assertJsonPath('producto.controla_existencias', true)
            ->assertJsonPath('producto.controla_lotes', true)
            ->assertJsonPath('producto.controla_series', false)
            ->assertJsonPath('producto.controla_vencimientos', true);

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRAZA-SERIE',
            'nombre' => 'Producto por serie',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'controla_series' => true,
        ])->assertCreated()
            ->assertJsonPath('producto.controla_lotes', false)
            ->assertJsonPath('producto.controla_series', true)
            ->assertJsonPath('producto.controla_vencimientos', false);

        $this->solicitudConToken($token)->postJson('/api/productos', [
            'codigo' => 'TRAZA-NINGUNA',
            'nombre' => 'Producto sin trazabilidad individual',
            'tipo' => 'producto',
            'unidad_medida_id' => $unidad->id,
            'precio_venta' => '1.00',
            'controla_existencias' => true,
        ])->assertCreated()
            ->assertJsonPath('producto.controla_existencias', true)
            ->assertJsonPath('producto.controla_lotes', false)
            ->assertJsonPath('producto.controla_series', false)
            ->assertJsonPath('producto.controla_vencimientos', false);

        $this->assertDatabaseHas('productos', ['empresa_id' => $empresa->id, 'codigo' => 'TRAZA-SERIE']);
        $this->assertDatabaseHas('productos', ['empresa_id' => $empresa->id, 'codigo' => 'TRAZA-NINGUNA']);
    }

    public function test_exportar_catalogo_incluye_productos_y_servicios_con_filtros_y_aislamiento(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('91999999991');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('91999999992');
        $unidadA = $this->crearUnidad($empresaA, 'UNI-EXPORT', null);
        $categoriaA = $this->crearCategoria($empresaA, 'CAT-EXPORT', 'Categoria exportada');

        for ($indice = 1; $indice <= 22; $indice++) {
            $codigo = $indice === 1 ? '=2+2' : 'CAT-EXPORT-'.str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
            $producto = $this->crearProducto($empresaA, $unidadA, $codigo, null);
            $producto->update([
                'nombre' => 'Producto exportado '.str_pad((string) $indice, 2, '0', STR_PAD_LEFT),
                'descripcion' => $indice === 1 ? '=FORMULA' : 'Descripcion de catalogo',
                'categoria_id' => $categoriaA->id,
                'precio_venta' => '25.50',
                'precio_compra_referencial' => '123.45',
                'tipo_afectacion_tributaria' => 'catalogo_demo',
            ]);
        }

        $servicio = $empresaA->productos()->create([
            'unidad_medida_id' => $unidadA->id,
            'codigo' => 'SER-EXPORT',
            'nombre' => 'Servicio exportado',
            'tipo' => 'servicio',
            'precio_venta' => '50.00',
            'controla_existencias' => false,
            'activo' => true,
        ]);
        $inactivo = $this->crearProducto($empresaA, $unidadA, 'CAT-EXPORT-INACTIVO', null);
        $inactivo->update(['nombre' => 'Producto exportado inactivo', 'activo' => false]);

        $unidadB = $this->crearUnidad($empresaB, 'UNI-EXPORT', null);
        $productoB = $this->crearProducto($empresaB, $unidadB, 'CAT-EXPORT-OTRA', null);
        $productoB->update(['nombre' => 'Producto exportado de otra empresa']);

        $csv = $this->solicitudConToken($tokenA)->get(
            '/api/productos/exportar?buscar=Producto%20exportado&tipo=producto&activo=1&controla_existencias=1'
        )->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('producto_id,codigo_interno,codigo_barras,nombre,descripcion,tipo', $csv);
        $this->assertStringContainsString('afectacion_tributaria_configurada', $csv);
        $this->assertStringContainsString("'=2+2", $csv);
        $this->assertStringContainsString("'=FORMULA", $csv);
        $this->assertSame(22, substr_count($csv, 'Producto exportado'));
        $this->assertStringContainsString('catalogo_demo', $csv);
        $this->assertStringNotContainsString('123.45', $csv);
        $this->assertStringNotContainsString('Servicio exportado', $csv);
        $this->assertStringNotContainsString('inactivo', $csv);
        $this->assertStringNotContainsString('otra empresa', $csv);
        $this->assertDatabaseHas('productos', ['id' => $servicio->id, 'empresa_id' => $empresaA->id, 'tipo' => 'servicio']);

        $this->solicitudConToken($tokenA)->get('/api/productos/exportar?empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $csvEmpresaB = $this->solicitudConToken($tokenB)->get('/api/productos/exportar?buscar=Producto%20exportado')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Producto exportado de otra empresa', $csvEmpresaB);
        $this->assertStringNotContainsString('Producto exportado 01', $csvEmpresaB);
    }

    public function test_exportar_catalogo_exige_autenticacion_y_permisos_de_productos_y_reportes(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('91999999993');
        $soloProductos = User::factory()->create();
        $empresa->usuarios()->attach($soloProductos->id, ['rol' => 'usuario', 'activo' => true]);
        $this->asignarPermisos($soloProductos, $empresa, 'solo-productos-exportar', ['productos.ver']);
        $tokenSoloProductos = $this->crearToken($soloProductos, $empresa, 'solo-productos');

        $soloReporte = User::factory()->create();
        $empresa->usuarios()->attach($soloReporte->id, ['rol' => 'usuario', 'activo' => true]);
        $this->asignarPermisos($soloReporte, $empresa, 'solo-reporte-productos', ['reportes.exportar']);
        $tokenSoloReporte = $this->crearToken($soloReporte, $empresa, 'solo-reporte');

        $this->getJson('/api/productos/exportar')->assertUnauthorized();
        $this->solicitudConToken($tokenSoloProductos)->get('/api/productos/exportar')->assertForbidden();
        $this->solicitudConToken($tokenSoloReporte)->get('/api/productos/exportar')->assertForbidden();
        $this->solicitudConToken($tokenAdministrador)->get('/api/productos/exportar')->assertOk();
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

    private function crearCategoria(Empresa $empresa, string $codigo, string $nombre): CategoriaProducto
    {
        return $empresa->categoriasProductos()->create([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'activo' => true,
        ]);
    }

    private function crearUnidad(Empresa $empresa, string $codigo, ?string $codigoSunat): UnidadMedida
    {
        return $empresa->unidadesMedida()->create([
            'codigo' => $codigo,
            'codigo_sunat' => $codigoSunat,
            'descripcion' => 'Unidad '.$codigo,
            'simbolo' => $codigo,
            'activo' => true,
        ]);
    }

    private function crearProducto(Empresa $empresa, UnidadMedida $unidad, string $codigo, ?string $barras): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => $codigo,
            'codigo_barras' => $barras,
            'nombre' => 'Producto '.$codigo,
            'tipo' => 'producto',
            'precio_venta' => 1,
            'controla_existencias' => true,
        ]);
    }

    private function asignarPermisos(User $usuario, Empresa $empresa, string $nombre, array $permisos): Role
    {
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => $nombre,
                'guard_name' => 'web',
            ]);
            $rol->givePermissionTo(array_map(
                fn (string $permiso): Permission => Permission::findOrCreate($permiso, 'web'),
                $permisos,
            ));
            $usuario->assignRole($rol);

            return $rol;
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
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
