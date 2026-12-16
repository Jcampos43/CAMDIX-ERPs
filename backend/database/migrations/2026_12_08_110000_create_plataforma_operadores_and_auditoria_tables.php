<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administradores_plataforma', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('auditorias_plataforma', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administrador_plataforma_id')
                ->constrained('administradores_plataforma')
                ->restrictOnDelete();
            $table->foreignId('empresa_id')
                ->constrained('empresas')
                ->restrictOnDelete();
            $table->string('accion', 60);
            $table->boolean('estado_anterior');
            $table->boolean('estado_nuevo');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->index(['empresa_id', 'created_at'], 'auditoria_plataforma_empresa_fecha_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('auditorias_plataforma') && DB::table('auditorias_plataforma')->exists()) {
            throw new RuntimeException('No se puede revertir la migración: hay acciones de plataforma que deben conservar su auditoría.');
        }

        if (Schema::hasTable('administradores_plataforma')) {
            $tipoOperador = 'App\\Models\\AdministradorPlataforma';
            $hayOperadores = DB::table('administradores_plataforma')->exists();
            $hayTokens = Schema::hasTable('personal_access_tokens')
                && DB::table('personal_access_tokens')->where('tokenable_type', $tipoOperador)->exists();

            if ($hayOperadores || $hayTokens) {
                throw new RuntimeException('No se puede revertir la migración mientras existan administradores o tokens de plataforma.');
            }
        }

        Schema::dropIfExists('auditorias_plataforma');
        Schema::dropIfExists('administradores_plataforma');
    }
};
