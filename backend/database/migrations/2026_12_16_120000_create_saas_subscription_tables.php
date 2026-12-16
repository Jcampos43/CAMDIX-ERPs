<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_saas', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedSmallInteger('dias_prueba')->default(15);
            $table->foreignId('actualizado_por')->nullable()
                ->constrained('administradores_plataforma')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('planes_suscripcion', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 32)->unique();
            $table->string('nombre', 100);
            $table->string('descripcion', 500)->nullable();
            $table->decimal('precio_mensual', 14, 2)->nullable();
            $table->decimal('precio_anual', 14, 2)->nullable();
            $table->char('moneda', 3)->default('PEN');
            $table->json('limites')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('suscripciones_empresa', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('planes_suscripcion')->restrictOnDelete();
            $table->foreignId('administrador_plataforma_id')->nullable()
                ->constrained('administradores_plataforma')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->string('estado', 20);
            $table->string('plan_nombre', 100);
            $table->string('periodicidad', 10)->nullable();
            $table->decimal('precio', 14, 2)->default(0);
            $table->char('moneda', 3)->default('PEN');
            $table->json('limites')->nullable();
            $table->dateTime('fecha_inicio');
            $table->dateTime('fecha_fin');
            $table->uuid('clave_idempotencia')->nullable();
            $table->char('solicitud_hash', 64)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'suscripcion_empresa_idempotencia_unica');
            $table->index(['empresa_id', 'fecha_inicio', 'id'], 'suscripcion_empresa_periodo_idx');
            $table->index(['estado', 'fecha_fin'], 'suscripcion_estado_vencimiento_idx');
        });

        Schema::create('auditorias_suscripcion', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administrador_plataforma_id')
                ->constrained('administradores_plataforma')->restrictOnDelete();
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->restrictOnDelete();
            $table->foreignId('suscripcion_empresa_id')->nullable()
                ->constrained('suscripciones_empresa')->restrictOnDelete();
            $table->string('accion', 40);
            $table->string('motivo', 500);
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'created_at'], 'auditoria_suscripcion_empresa_fecha_idx');
        });

        $ahora = now();
        DB::table('configuracion_saas')->insert([
            'id' => 1,
            'dias_prueba' => 15,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);

        foreach ([
            ['codigo' => 'basico', 'nombre' => 'Básico'],
            ['codigo' => 'profesional', 'nombre' => 'Profesional'],
            ['codigo' => 'empresarial', 'nombre' => 'Empresarial'],
        ] as $plan) {
            DB::table('planes_suscripcion')->insert([
                ...$plan,
                'moneda' => 'PEN',
                'limites' => json_encode(new stdClass, JSON_THROW_ON_ERROR),
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('auditorias_suscripcion') && DB::table('auditorias_suscripcion')->exists()) {
            throw new RuntimeException('No se pueden eliminar registros de auditoría de suscripciones.');
        }

        if (Schema::hasTable('suscripciones_empresa') && DB::table('suscripciones_empresa')->exists()) {
            throw new RuntimeException('No se pueden eliminar historiales de suscripción.');
        }

        Schema::dropIfExists('auditorias_suscripcion');
        Schema::dropIfExists('suscripciones_empresa');
        Schema::dropIfExists('planes_suscripcion');
        Schema::dropIfExists('configuracion_saas');
    }
};
