<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SERIES_INICIALES = [
        'cotizacion_venta' => 'COT',
        'pedido_venta' => 'PV',
    ];

    public function up(): void
    {
        Schema::create('series_documentos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('tipo_documento', 32);
            $table->string('codigo_serie', 12);
            $table->unsignedBigInteger('ultimo_correlativo')->default(0);
            $table->unsignedTinyInteger('longitud_correlativo')->default(6);
            $table->boolean('predeterminada')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'series_documentos_empresa_id_unq');
            $table->unique(['empresa_id', 'tipo_documento', 'codigo_serie'], 'series_documentos_tipo_codigo_unq');
            $table->index(['empresa_id', 'tipo_documento', 'activo', 'predeterminada'], 'series_documentos_busqueda_idx');
            $table->foreign('empresa_id', 'series_documentos_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
        });

        $this->agregarSerieADocumento('cotizaciones_venta', 'cotizacion_venta');
        $this->agregarSerieADocumento('pedidos_venta', 'pedido_venta');
        $this->crearSeriesPredeterminadasYReservarNumerosExistentes();
    }

    public function down(): void
    {
        $this->retirarSerieDeDocumento('pedidos_venta', 'pedido_venta');
        $this->retirarSerieDeDocumento('cotizaciones_venta', 'cotizacion_venta');
        Schema::dropIfExists('series_documentos');
    }

    private function agregarSerieADocumento(string $tabla, string $prefijo): void
    {
        Schema::table($tabla, function (Blueprint $table) use ($prefijo): void {
            $table->unsignedBigInteger('serie_documento_id')->nullable()->after('empresa_id');
            $table->unsignedBigInteger('correlativo')->nullable()->after('serie_documento_id');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], $prefijo.'_serie_correlativo_unq');
            $table->foreign(['empresa_id', 'serie_documento_id'], $prefijo.'_serie_fk')
                ->references(['empresa_id', 'id'])
                ->on('series_documentos')
                ->restrictOnDelete();
        });
    }

    private function retirarSerieDeDocumento(string $tabla, string $prefijo): void
    {
        Schema::table($tabla, function (Blueprint $table) use ($prefijo): void {
            $table->dropForeign($prefijo.'_serie_fk');
            $table->dropUnique($prefijo.'_serie_correlativo_unq');
            $table->dropColumn(['serie_documento_id', 'correlativo']);
        });
    }

    private function crearSeriesPredeterminadasYReservarNumerosExistentes(): void
    {
        DB::table('empresas')->select('id')->orderBy('id')->chunkById(200, function ($empresas): void {
            foreach ($empresas as $empresa) {
                foreach (self::SERIES_INICIALES as $tipoDocumento => $codigoSerie) {
                    $ahora = now();
                    $serieId = DB::table('series_documentos')->insertGetId([
                        'empresa_id' => $empresa->id,
                        'tipo_documento' => $tipoDocumento,
                        'codigo_serie' => $codigoSerie,
                        'ultimo_correlativo' => 0,
                        'longitud_correlativo' => 6,
                        'predeterminada' => true,
                        'activo' => true,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ]);

                    $tabla = $tipoDocumento === 'cotizacion_venta' ? 'cotizaciones_venta' : 'pedidos_venta';
                    $prefijo = preg_quote($codigoSerie, '/');
                    $ultimoCorrelativo = 0;

                    DB::table($tabla)
                        ->where('empresa_id', $empresa->id)
                        ->select(['id', 'numero'])
                        ->orderBy('id')
                        ->chunkById(500, function ($documentos) use ($tabla, $empresa, $serieId, $prefijo, &$ultimoCorrelativo): void {
                            foreach ($documentos as $documento) {
                                if (preg_match('/^'.$prefijo.'-(\d+)$/', (string) $documento->numero, $coincidencia) !== 1) {
                                    continue;
                                }

                                $correlativo = (int) $coincidencia[1];
                                DB::table($tabla)->where('id', $documento->id)->where('empresa_id', $empresa->id)->update([
                                    'serie_documento_id' => $serieId,
                                    'correlativo' => $correlativo,
                                ]);
                                $ultimoCorrelativo = max($ultimoCorrelativo, $correlativo);
                            }
                        });

                    DB::table('series_documentos')->where('id', $serieId)->update([
                        'ultimo_correlativo' => $ultimoCorrelativo,
                        'updated_at' => $ahora,
                    ]);
                }
            }
        });
    }
};
