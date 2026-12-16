<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cotizaciones_venta', function (Blueprint $table): void {
            $table->string('condicion_pago', 10)->default('contado');
        });

        Schema::table('pedidos_venta', function (Blueprint $table): void {
            $table->string('condicion_pago', 10)->default('contado');
        });

        $this->crearTablaCuotas('cotizacion_venta_cuotas', 'cotizacion_venta_id', 'cotizacion_venta_cuotas');
        $this->crearTablaCuotas('pedido_venta_cuotas', 'pedido_venta_id', 'pedido_venta_cuotas');

        $this->crearCuotaContadoParaDocumentosExistentes('cotizaciones_venta', 'cotizacion_venta_cuotas', 'cotizacion_venta_id');
        $this->crearCuotaContadoParaDocumentosExistentes('pedidos_venta', 'pedido_venta_cuotas', 'pedido_venta_id');
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_venta_cuotas');
        Schema::dropIfExists('cotizacion_venta_cuotas');

        Schema::table('pedidos_venta', function (Blueprint $table): void {
            $table->dropColumn('condicion_pago');
        });

        Schema::table('cotizaciones_venta', function (Blueprint $table): void {
            $table->dropColumn('condicion_pago');
        });
    }

    private function crearTablaCuotas(string $tabla, string $claveDocumento, string $prefijo): void
    {
        Schema::create($tabla, function (Blueprint $table) use ($tabla, $claveDocumento, $prefijo): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->unsignedBigInteger($claveDocumento);
            $table->unsignedSmallInteger('numero');
            $table->date('fecha_vencimiento');
            $table->decimal('porcentaje', 7, 4)->unsigned();
            $table->decimal('importe', 40, 10)->unsigned();
            $table->timestamps();
            $table->unique(['empresa_id', $claveDocumento, 'numero'], $prefijo.'_empresa_documento_num_unq');
            $table->index(['empresa_id', 'fecha_vencimiento'], $prefijo.'_empresa_vencimiento_idx');
            $table->foreign(['empresa_id', $claveDocumento], $prefijo.'_documento_fk')
                ->references(['empresa_id', 'id'])
                ->on(str_starts_with($tabla, 'cotizacion') ? 'cotizaciones_venta' : 'pedidos_venta')
                ->cascadeOnDelete();
        });
    }

    private function crearCuotaContadoParaDocumentosExistentes(string $tablaDocumentos, string $tablaCuotas, string $claveDocumento): void
    {
        DB::table($tablaDocumentos)
            ->select(['id', 'empresa_id', 'fecha', 'total'])
            ->orderBy('id')
            ->chunkById(500, function ($documentos) use ($tablaCuotas, $claveDocumento): void {
                $fechaHora = now();
                $cuotas = $documentos->map(fn (object $documento): array => [
                    'empresa_id' => $documento->empresa_id,
                    $claveDocumento => $documento->id,
                    'numero' => 1,
                    'fecha_vencimiento' => $documento->fecha,
                    'porcentaje' => '100.0000',
                    'importe' => $documento->total,
                    'created_at' => $fechaHora,
                    'updated_at' => $fechaHora,
                ])->all();

                DB::table($tablaCuotas)->insert($cuotas);
            });
    }
};
