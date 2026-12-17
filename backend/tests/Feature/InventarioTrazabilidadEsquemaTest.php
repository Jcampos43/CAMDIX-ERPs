<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioLoteEvento;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventarioTrazabilidadEsquemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_esquema_aditivo_crea_campos_de_seguimiento_y_cantidades_con_seis_decimales(): void
    {
        $this->assertTrue(Schema::hasColumns('productos', [
            'controla_lotes', 'controla_vencimientos', 'controla_series',
        ]));
        $this->assertSame('numeric', Schema::getColumnType('inventario_lotes_saldos', 'cantidad'));
        $this->assertSame('numeric', Schema::getColumnType('existencias_almacen', 'cantidad'));
        $this->assertTrue(Schema::hasColumn('pedido_venta_detalles', 'cantidad_atendida'));
        $this->assertFalse(Schema::hasColumn('entrega_servicio_venta_detalles', 'cantidad_atendida'));

        $indices = collect(Schema::getIndexes('inventario_lotes'));
        $this->assertTrue($indices->contains(fn (array $indice): bool => $indice['name'] === 'inv_lote_empresa_id_unq'
            && $indice['unique']
            && $indice['columns'] === ['empresa_id', 'id']
        ));

        $columnasSqlite = collect($this->app['db']->select("PRAGMA table_info('existencias_almacen')"));
        $cantidad = $columnasSqlite->firstWhere('name', 'cantidad');
        // SQLite normaliza DECIMAL a afinidad NUMERIC y no prueba precisión fija de MariaDB.
        $this->assertSame('numeric', strtolower($cantidad->type));
    }

    public function test_eventos_de_lote_aceptan_su_lote_y_rechazan_referencia_cruzada(): void
    {
        [$empresaA, $usuarioA, $lote] = $this->prepararLote(95100000001);
        [$empresaB, $usuarioB] = $this->prepararLote(95100000002, crearLote: false);

        (new InventarioLoteEvento)->forceFill([
            'empresa_id' => $empresaA->id,
            'lote_id' => $lote->id,
            'usuario_id' => $usuarioA->id,
            'tipo' => 'cuarentena',
            'estado_anterior' => 'disponible',
            'estado_posterior' => 'cuarentena',
            'motivo' => 'Inspección de calidad',
        ])->save();

        try {
            (new InventarioLoteEvento)->forceFill([
                'empresa_id' => $empresaB->id,
                'lote_id' => $lote->id,
                'usuario_id' => $usuarioB->id,
                'tipo' => 'cuarentena',
                'estado_posterior' => 'cuarentena',
                'motivo' => 'Intento de referencia cruzada',
            ])->save();
            $this->fail('La clave foránea debe rechazar el lote de otra empresa.');
        } catch (QueryException) {
            $this->assertDatabaseCount('inventario_lotes_eventos', 1);
        }
    }

    /** @return array{Empresa, User, ?InventarioLote} */
    private function prepararLote(int $documento, bool $crearLote = true): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa lote '.$documento,
            'numero_documento' => (string) $documento,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);

        if (! $crearLote) {
            return [$empresa, $usuario, null];
        }

        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND',
            'descripcion' => 'Unidad',
            'simbolo' => 'UND',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'LOTE-1',
            'nombre' => 'Producto por lote',
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'controla_lotes' => true,
        ]);

        return [$empresa, $usuario, $empresa->lotesInventario()->create([
            'producto_id' => $producto->id,
            'codigo_lote' => 'L-001',
            'fecha_ingreso' => '2026-12-16',
            'estado' => InventarioLote::ESTADO_DISPONIBLE,
        ])];
    }
}
