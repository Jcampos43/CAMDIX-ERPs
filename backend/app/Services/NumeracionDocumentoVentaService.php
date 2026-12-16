<?php

namespace App\Services;

use App\Models\CotizacionVenta;
use App\Models\DocumentoFinancieroVenta;
use App\Models\Empresa;
use App\Models\NotaVenta;
use App\Models\PedidoVenta;
use App\Models\SerieDocumento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class NumeracionDocumentoVentaService
{
    private const SERIES_INICIALES = [
        'cotizacion_venta' => 'COT',
        'pedido_venta' => 'PV',
        'nota_venta' => 'NV',
        'documento_financiero_venta' => 'DFV',
    ];

    /**
     * Reserve a number inside the transaction that creates its document.
     * Callers must lock the same company row before doing any sales write.
     *
     * @return array{serie_documento_id: int, correlativo: int, numero: string}
     */
    public function reservar(Empresa $empresa, string $tipoDocumento): array
    {
        if (! array_key_exists($tipoDocumento, self::SERIES_INICIALES)) {
            throw ValidationException::withMessages(['tipo_documento' => 'El tipo de documento no permite numeración de venta.']);
        }

        if (DB::connection()->transactionLevel() < 1) {
            throw new LogicException('La numeración debe reservarse dentro de la transacción del documento.');
        }

        $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
        $series = $empresaBloqueada->seriesDocumentos()
            ->where('tipo_documento', $tipoDocumento)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($series->isEmpty()) {
            $series->push($empresaBloqueada->seriesDocumentos()->create([
                'tipo_documento' => $tipoDocumento,
                'codigo_serie' => self::SERIES_INICIALES[$tipoDocumento],
                'ultimo_correlativo' => 0,
                'longitud_correlativo' => 6,
                'predeterminada' => true,
                'activo' => true,
            ]));
        }

        $predeterminadas = $series->where('predeterminada', true)->values();
        if ($predeterminadas->count() !== 1) {
            throw ValidationException::withMessages([
                'serie_documento_id' => 'Configure exactamente una serie predeterminada para este tipo de documento.',
            ]);
        }

        /** @var SerieDocumento $serie */
        $serie = $predeterminadas->first();
        if (! $serie->activo) {
            throw ValidationException::withMessages(['serie_documento_id' => 'La serie predeterminada está inactiva.']);
        }

        if ((int) $serie->ultimo_correlativo >= PHP_INT_MAX) {
            throw ValidationException::withMessages(['serie_documento_id' => 'La serie alcanzó su límite de correlativos.']);
        }

        $modeloDocumento = match ($tipoDocumento) {
            'cotizacion_venta' => CotizacionVenta::class,
            'pedido_venta' => PedidoVenta::class,
            'nota_venta' => NotaVenta::class,
            'documento_financiero_venta' => DocumentoFinancieroVenta::class,
        };

        $correlativo = (int) $serie->ultimo_correlativo + 1;
        do {
            $digitos = (string) $correlativo;
            if (strlen($digitos) > (int) $serie->longitud_correlativo) {
                throw ValidationException::withMessages(['serie_documento_id' => 'El correlativo excedió la longitud configurada para la serie.']);
            }

            $numero = $serie->codigo_serie.'-'.str_pad($digitos, (int) $serie->longitud_correlativo, '0', STR_PAD_LEFT);
            $ocupado = $modeloDocumento::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('numero', $numero)
                ->exists();

            if ($ocupado) {
                if ($correlativo >= PHP_INT_MAX) {
                    throw ValidationException::withMessages(['serie_documento_id' => 'La serie alcanzó su límite de correlativos.']);
                }
                $correlativo++;
            }
        } while ($ocupado);

        $serie->forceFill(['ultimo_correlativo' => $correlativo])->save();

        return [
            'serie_documento_id' => (int) $serie->getKey(),
            'correlativo' => $correlativo,
            'numero' => $numero,
        ];
    }
}
