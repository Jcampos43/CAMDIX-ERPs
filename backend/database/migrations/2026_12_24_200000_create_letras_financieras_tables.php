<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $definiciones = [
            'letras_por_cobrar' => [
                'cuenta' => 'cuenta_por_cobrar_id',
                'cuotas' => 'cuentas_por_cobrar_cuotas',
                'prefijo' => 'letra_cxc',
            ],
            'letras_por_pagar' => [
                'cuenta' => 'cuenta_por_pagar_id',
                'cuotas' => 'cuenta_por_pagar_cuotas',
                'prefijo' => 'letra_cxp',
            ],
        ];

        foreach ($definiciones as $tabla => $definicion) {
            Schema::create($tabla, function (Blueprint $table) use ($definicion): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('cuenta_id');
                $table->unsignedBigInteger('cuota_id');
                $table->string('numero', 50);
                $table->date('fecha_emision');
                $table->date('fecha_vencimiento');
                $table->char('moneda', 3);
                $table->decimal('tipo_cambio', 20, 10)->unsigned();
                $table->decimal('importe', 40, 2)->unsigned();
                $table->decimal('importe_moneda_base', 40, 2)->unsigned();
                $table->string('estado', 12)->default('registrada');
                $table->timestamp('aceptada_at')->nullable();
                $table->timestamp('protestada_at')->nullable();
                $table->timestamp('anulada_at')->nullable();
                $table->string('motivo_ultimo_evento', 500)->nullable();
                $table->json('historial')->nullable();
                $table->unsignedBigInteger('usuario_registra_id');
                $table->unsignedBigInteger('usuario_ultima_accion_id');
                $table->string('clave_idempotencia', 100);
                $table->char('solicitud_hash', 64);
                $table->timestamps();

                $table->unique(['empresa_id', 'numero'], $definicion['prefijo'].'_numero_unq');
                $table->unique(['empresa_id', 'clave_idempotencia'], $definicion['prefijo'].'_idempotencia_unq');
                $table->index(['empresa_id', 'estado', 'fecha_vencimiento'], $definicion['prefijo'].'_estado_venc_idx');
                $table->foreign('empresa_id', $definicion['prefijo'].'_empresa_fk')
                    ->references('id')->on('empresas')->restrictOnDelete();
                $table->foreign(['empresa_id', 'cuenta_id', 'cuota_id'], $definicion['prefijo'].'_cuota_fk')
                    ->references(['empresa_id', $definicion['cuenta'], 'id'])
                    ->on($definicion['cuotas'])->restrictOnDelete();
                $table->foreign(['empresa_id', 'usuario_registra_id'], $definicion['prefijo'].'_registra_fk')
                    ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
                $table->foreign(['empresa_id', 'usuario_ultima_accion_id'], $definicion['prefijo'].'_accion_fk')
                    ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('letras_por_pagar');
        Schema::dropIfExists('letras_por_cobrar');
    }
};
