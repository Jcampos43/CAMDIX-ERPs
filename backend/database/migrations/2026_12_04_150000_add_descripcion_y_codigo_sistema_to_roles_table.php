<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('descripcion', 500)->nullable()->after('name');
            $table->string('codigo_sistema', 50)->nullable()->after('descripcion');
            $table->unique(
                ['empresa_id', 'codigo_sistema'],
                'roles_empresa_codigo_sistema_unico'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique('roles_empresa_codigo_sistema_unico');
            $table->dropColumn(['descripcion', 'codigo_sistema']);
        });
    }
};
