<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['transferencias_tesoreria', 'reversiones_transferencias_tesoreria'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->char('moneda_destino', 3)->nullable();
                $table->decimal('importe_destino', 40, 2)->unsigned()->nullable();
                $table->decimal('tipo_cambio_destino', 20, 10)->unsigned()->nullable();
                $table->decimal('importe_destino_moneda_base', 40, 2)->unsigned()->nullable();
                $table->decimal('tipo_cambio_conversion', 50, 10)->unsigned()->nullable();
                $table->decimal('diferencia_cambio', 40, 2)->nullable();
            });
        }

        Schema::table('reversiones_transferencias_tesoreria', function (Blueprint $table): void {
            $table->char('moneda', 3)->nullable();
        });

        DB::table('transferencias_tesoreria')->whereNull('moneda_destino')->update([
            'moneda_destino' => DB::raw('moneda'),
            'importe_destino' => DB::raw('importe'),
            'tipo_cambio_destino' => DB::raw('tipo_cambio'),
            'importe_destino_moneda_base' => DB::raw('importe_moneda_base'),
            'tipo_cambio_conversion' => 1,
            'diferencia_cambio' => 0,
        ]);

        DB::table('reversiones_transferencias_tesoreria')->orderBy('id')->chunkById(100, function ($reversiones): void {
            foreach ($reversiones as $reversion) {
                $transferencia = DB::table('transferencias_tesoreria')
                    ->where('empresa_id', $reversion->empresa_id)
                    ->where('id', $reversion->transferencia_id)
                    ->first(['moneda', 'moneda_destino']);
                if ($transferencia === null) {
                    continue;
                }

                DB::table('reversiones_transferencias_tesoreria')->where('id', $reversion->id)->update([
                    'moneda' => $transferencia->moneda_destino ?: $transferencia->moneda,
                    'moneda_destino' => $transferencia->moneda,
                    'importe_destino' => $reversion->importe,
                    'tipo_cambio_destino' => $reversion->tipo_cambio,
                    'importe_destino_moneda_base' => $reversion->importe_moneda_base,
                    'tipo_cambio_conversion' => 1,
                    'diferencia_cambio' => 0,
                ]);
            }
        });
    }

    public function down(): void
    {
        $hayTransferenciasMultimoneda = DB::table('transferencias_tesoreria')
            ->where(function ($consulta): void {
                $consulta->whereColumn('moneda', '<>', 'moneda_destino')
                    ->orWhereColumn('importe', '<>', 'importe_destino')
                    ->orWhereColumn('tipo_cambio', '<>', 'tipo_cambio_destino')
                    ->orWhere('diferencia_cambio', '<>', 0);
            })
            ->exists();
        $hayReversionesMultimoneda = DB::table('reversiones_transferencias_tesoreria')
            ->where(function ($consulta): void {
                $consulta->whereColumn('moneda', '<>', 'moneda_destino')
                    ->orWhereColumn('importe', '<>', 'importe_destino')
                    ->orWhereColumn('tipo_cambio', '<>', 'tipo_cambio_destino')
                    ->orWhere('diferencia_cambio', '<>', 0);
            })
            ->exists();

        if ($hayTransferenciasMultimoneda || $hayReversionesMultimoneda) {
            throw new RuntimeException('No se puede retirar el snapshot de transferencias porque existen operaciones multimoneda inmutables.');
        }

        Schema::table('reversiones_transferencias_tesoreria', function (Blueprint $table): void {
            $table->dropColumn('moneda');
        });

        foreach (['reversiones_transferencias_tesoreria', 'transferencias_tesoreria'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropColumn([
                    'moneda_destino',
                    'importe_destino',
                    'tipo_cambio_destino',
                    'importe_destino_moneda_base',
                    'tipo_cambio_conversion',
                    'diferencia_cambio',
                ]);
            });
        }
    }
};
