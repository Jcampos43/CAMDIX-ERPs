<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RecalculoInventarioEsquemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_esquema_aditivo_conserva_movimientos_originales_y_crea_proyecciones_versionadas(): void
    {
        $this->assertTrue(Schema::hasColumn('operaciones_inventario', 'fecha_efectiva'));
        $this->assertTrue(Schema::hasTable('recalculos_inventario'));
        $this->assertTrue(Schema::hasTable('recalculo_inventario_detalles'));
        $this->assertTrue(Schema::hasTable('proyecciones_inventario_actuales'));
        $this->assertTrue(Schema::hasColumns('recalculos_inventario', [
            'empresa_id', 'usuario_id', 'operacion_inventario_id', 'version',
            'clave_idempotencia', 'hash_solicitud', 'hash_proyeccion',
            'fecha_efectiva_anterior', 'fecha_efectiva_nueva', 'motivo', 'documentos_afectados',
        ]));
        $this->assertTrue(Schema::hasColumns('recalculo_inventario_detalles', [
            'movimiento_id', 'fecha_efectiva', 'cantidad_anterior', 'cantidad_posterior',
            'costo_unitario', 'costo_total', 'costo_promedio_anterior',
            'costo_promedio_posterior', 'diferencia_valorizada',
        ]));
        $this->assertTrue(Schema::hasColumns('proyecciones_inventario_actuales', [
            'empresa_id', 'almacen_id', 'producto_id', 'recalculo_id', 'version', 'cantidad', 'costo_promedio', 'valor_total',
        ]));
    }
}
