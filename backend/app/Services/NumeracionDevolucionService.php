<?php

namespace App\Services;

use App\Models\DevolucionCompra;
use App\Models\DevolucionVenta;
use App\Models\Empresa;
use App\Models\NotaCreditoVenta;
use App\Models\NotaDebitoVenta;
use App\Models\ReversionDevolucionCompra;
use App\Models\ReversionDevolucionVenta;
use App\Models\SerieDocumento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class NumeracionDevolucionService
{
    private const TIPOS = [
        'devolucion_compra' => ['codigo' => 'DVC', 'modelo' => DevolucionCompra::class],
        'devolucion_venta' => ['codigo' => 'DVV', 'modelo' => DevolucionVenta::class],
        'reversion_devolucion_compra' => ['codigo' => 'RDVC', 'modelo' => ReversionDevolucionCompra::class],
        'reversion_devolucion_venta' => ['codigo' => 'RDVV', 'modelo' => ReversionDevolucionVenta::class],
        'nota_credito_venta' => ['codigo' => 'NCV', 'modelo' => NotaCreditoVenta::class],
        'nota_debito_venta' => ['codigo' => 'NDV', 'modelo' => NotaDebitoVenta::class],
    ];

    /**
     * Reserva un correlativo dentro de la misma transacción que registra la devolución.
     * La fila de empresa se bloquea para serializar las escrituras de este documento.
     *
     * @return array{serie_documento_id: int, correlativo: int, numero: string}
     */
    public function reservar(Empresa $empresa, string $tipoDocumento): array
    {
        if (! isset(self::TIPOS[$tipoDocumento])) {
            throw ValidationException::withMessages(['tipo_documento' => 'El tipo de devolución o reversión no admite numeración.']);
        }

        if (DB::connection()->transactionLevel() < 1) {
            throw new LogicException('La numeración debe reservarse dentro de la transacción de devolución.');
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
                'codigo_serie' => self::TIPOS[$tipoDocumento]['codigo'],
                'ultimo_correlativo' => 0,
                'longitud_correlativo' => 6,
                'predeterminada' => true,
                'activo' => true,
            ]));
        }

        $predeterminadas = $series->where('predeterminada', true)->values();
        if ($predeterminadas->count() !== 1) {
            throw ValidationException::withMessages([
                'serie_documento_id' => 'Configure exactamente una serie predeterminada para este tipo de devolución.',
            ]);
        }

        /** @var SerieDocumento $serie */
        $serie = $predeterminadas->first();
        if (! $serie->activo) {
            throw ValidationException::withMessages(['serie_documento_id' => 'La serie predeterminada está inactiva.']);
        }

        $correlativo = (int) $serie->ultimo_correlativo + 1;
        $modelo = self::TIPOS[$tipoDocumento]['modelo'];

        do {
            $digitos = (string) $correlativo;
            if (strlen($digitos) > (int) $serie->longitud_correlativo) {
                throw ValidationException::withMessages(['serie_documento_id' => 'El correlativo excedió la longitud configurada para la serie.']);
            }

            $numero = $serie->codigo_serie.'-'.str_pad($digitos, (int) $serie->longitud_correlativo, '0', STR_PAD_LEFT);
            $ocupado = $modelo::query()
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
