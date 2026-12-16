<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'reversiones_aplicaciones_cobros' => ['cobro_aplicacion_id', 'cobro_aplicaciones'],
            'reversiones_aplicaciones_pagos' => ['pago_aplicacion_id', 'pago_aplicaciones'],
        ] as $tabla => [$columnaAplicacion, $tablaAplicaciones]) {
            Schema::create($tabla, function (Blueprint $table) use ($tabla, $columnaAplicacion, $tablaAplicaciones): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('reembolso_id');
                $table->unsignedBigInteger($columnaAplicacion);
                $table->date('fecha');
                $table->decimal('importe_operacion', 40, 2)->unsigned();
                $table->decimal('importe_cuenta', 40, 2)->unsigned();
                $table->decimal('importe_moneda_base', 40, 2)->unsigned();
                $table->decimal('diferencia_cambio', 40, 2);
                $table->decimal('tipo_cambio_operacion', 20, 10)->unsigned();
                $table->decimal('tipo_cambio_cuenta', 20, 10)->unsigned();
                $table->timestamps();

                $table->unique(
                    ['empresa_id', 'reembolso_id', $columnaAplicacion],
                    substr($tabla.'_reembolso_aplicacion_unq', 0, 64),
                );
                $table->index(['empresa_id', $columnaAplicacion, 'fecha'], substr($tabla.'_aplicacion_fecha_idx', 0, 64));
                $table->foreign(['empresa_id', 'reembolso_id'], substr($tabla.'_reembolso_fk', 0, 64))
                    ->references(['empresa_id', 'id'])->on('reembolsos_financieros')->restrictOnDelete();
                $table->foreign(['empresa_id', $columnaAplicacion], substr($tabla.'_aplicacion_fk', 0, 64))
                    ->references(['empresa_id', 'id'])->on($tablaAplicaciones)->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['reversiones_aplicaciones_cobros', 'reversiones_aplicaciones_pagos'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se pueden eliminar reversiones financieras de aplicaciones.');
            }
        }

        Schema::dropIfExists('reversiones_aplicaciones_pagos');
        Schema::dropIfExists('reversiones_aplicaciones_cobros');
    }
};
