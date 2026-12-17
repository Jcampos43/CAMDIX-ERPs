<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('traslados_inventario')) {
            Schema::create('traslados_inventario', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('operacion_salida_id');
                $table->unsignedBigInteger('movimiento_salida_id');
                $table->unsignedBigInteger('almacen_origen_id');
                $table->unsignedBigInteger('almacen_destino_id');
                $table->unsignedBigInteger('producto_id');
                $table->unsignedBigInteger('usuario_id');
                $table->decimal('cantidad_enviada', 22, 6)->unsigned();
                $table->decimal('cantidad_recibida', 22, 6)->unsigned()->default(0);
                $table->string('estado', 20)->default('en_transito');
                $table->string('referencia', 100)->nullable();
                $table->text('observacion')->nullable();
                $table->timestamps();
            });
        }

        $this->agregarIndice('traslados_inventario', 'traslado_inv_empresa_id_unq', 'unique', ['empresa_id', 'id']);
        $this->agregarIndice('traslados_inventario', 'traslado_inv_operacion_unq', 'unique', ['empresa_id', 'operacion_salida_id']);
        $this->agregarIndice('traslados_inventario', 'traslado_inv_mov_salida_unq', 'unique', ['empresa_id', 'movimiento_salida_id']);
        $this->agregarIndice('traslados_inventario', 'traslado_inv_empresa_estado_idx', 'index', ['empresa_id', 'estado', 'created_at']);
        $this->agregarIndice('traslados_inventario', 'traslado_inv_origen_idx', 'index', ['empresa_id', 'almacen_origen_id', 'producto_id', 'estado']);
        $this->agregarIndice('traslados_inventario', 'traslado_inv_destino_idx', 'index', ['empresa_id', 'almacen_destino_id', 'producto_id', 'estado']);

        $this->agregarClaveForanea('traslados_inventario', ['empresa_id', 'operacion_salida_id'], 'traslado_inv_operacion_fk', ['empresa_id', 'id'], 'operaciones_inventario');
        $this->agregarClaveForanea('traslados_inventario', ['empresa_id', 'movimiento_salida_id'], 'traslado_inv_mov_salida_fk', ['empresa_id', 'id'], 'movimientos_inventario');
        $this->agregarClaveForanea('traslados_inventario', ['empresa_id', 'almacen_origen_id'], 'traslado_inv_almacen_origen_fk', ['empresa_id', 'id'], 'almacenes');
        $this->agregarClaveForanea('traslados_inventario', ['empresa_id', 'almacen_destino_id'], 'traslado_inv_almacen_destino_fk', ['empresa_id', 'id'], 'almacenes');
        $this->agregarClaveForanea('traslados_inventario', ['empresa_id', 'producto_id'], 'traslado_inv_producto_fk', ['empresa_id', 'id'], 'productos');
        $this->agregarClaveForanea('traslados_inventario', ['empresa_id', 'usuario_id'], 'traslado_inv_usuario_fk', ['empresa_id', 'user_id'], 'empresa_usuario');

        if (! Schema::hasTable('traslados_inventario_recepciones')) {
            Schema::create('traslados_inventario_recepciones', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('traslado_id');
                $table->unsignedBigInteger('operacion_id');
                $table->unsignedBigInteger('movimiento_id');
                $table->unsignedBigInteger('usuario_id');
                $table->decimal('cantidad', 22, 6)->unsigned();
                $table->timestamps();
            });
        }

        $this->agregarIndice('traslados_inventario_recepciones', 'traslado_inv_recepcion_operacion_unq', 'unique', ['empresa_id', 'operacion_id']);
        $this->agregarIndice('traslados_inventario_recepciones', 'traslado_inv_recepcion_movimiento_unq', 'unique', ['empresa_id', 'movimiento_id']);
        $this->agregarIndice('traslados_inventario_recepciones', 'traslado_inv_recepcion_historial_idx', 'index', ['empresa_id', 'traslado_id', 'created_at']);

        $this->agregarClaveForanea('traslados_inventario_recepciones', ['empresa_id', 'traslado_id'], 'traslado_inv_recepcion_traslado_fk', ['empresa_id', 'id'], 'traslados_inventario');
        $this->agregarClaveForanea('traslados_inventario_recepciones', ['empresa_id', 'operacion_id'], 'traslado_inv_recepcion_operacion_fk', ['empresa_id', 'id'], 'operaciones_inventario');
        $this->agregarClaveForanea('traslados_inventario_recepciones', ['empresa_id', 'movimiento_id'], 'traslado_inv_recepcion_movimiento_fk', ['empresa_id', 'id'], 'movimientos_inventario');
        $this->agregarClaveForanea('traslados_inventario_recepciones', ['empresa_id', 'usuario_id'], 'traslado_inv_recepcion_usuario_fk', ['empresa_id', 'user_id'], 'empresa_usuario');
    }

    public function down(): void
    {
        Schema::dropIfExists('traslados_inventario_recepciones');
        Schema::dropIfExists('traslados_inventario');
    }

    /** @param list<string> $columnas */
    private function agregarIndice(string $tabla, string $nombre, string $tipo, array $columnas): void
    {
        if (Schema::hasIndex($tabla, $nombre)) {
            return;
        }

        Schema::table($tabla, function (Blueprint $table) use ($nombre, $tipo, $columnas): void {
            if ($tipo === 'unique') {
                $table->unique($columnas, $nombre);
            } else {
                $table->index($columnas, $nombre);
            }
        });
    }

    /** @param list<string> $columnas @param list<string> $referencias */
    private function agregarClaveForanea(
        string $tabla,
        array $columnas,
        string $nombre,
        array $referencias,
        string $tablaReferenciada,
    ): void {
        if (Schema::hasForeignKey($tabla, $nombre)) {
            return;
        }

        Schema::table($tabla, function (Blueprint $table) use ($columnas, $nombre, $referencias, $tablaReferenciada): void {
            $table->foreign($columnas, $nombre)
                ->references($referencias)
                ->on($tablaReferenciada)
                ->restrictOnDelete();
        });
    }
};
