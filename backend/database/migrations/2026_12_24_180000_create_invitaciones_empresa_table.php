<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitaciones_empresa', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('email', 255);
            $table->unsignedBigInteger('rol_id')->nullable();
            $table->string('rol_nombre', 255);
            $table->unsignedBigInteger('creador_id');
            $table->char('token_hash', 64)->unique('invitaciones_empresa_token_hash_unico');
            $table->timestamp('expira_en');
            $table->timestamp('aceptada_en')->nullable();
            $table->timestamp('revocada_en')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'email', 'aceptada_en', 'revocada_en'], 'invitaciones_empresa_estado_idx');
            $table->index(['empresa_id', 'expira_en'], 'invitaciones_empresa_expiracion_idx');
            $table->foreign('empresa_id', 'invitaciones_empresa_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign('rol_id', 'invitaciones_empresa_rol_fk')
                ->references('id')->on('roles')->nullOnDelete();
            $table->foreign('creador_id', 'invitaciones_empresa_creador_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitaciones_empresa');
    }
};
