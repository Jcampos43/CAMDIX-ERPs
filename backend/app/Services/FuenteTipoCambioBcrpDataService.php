<?php

namespace App\Services;

use App\Exceptions\FuenteTipoCambioNoDisponibleException;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Throwable;

class FuenteTipoCambioBcrpDataService
{
    public const CODIGO_SERIE_COMPRA = 'PD04639PD';

    public const CODIGO_SERIE_VENTA = 'PD04640PD';

    public const URL_FUENTE = 'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json';

    /**
     * Obtiene observaciones diarias publicadas de la serie del sistema bancario SBS.
     * Los periodos con n.d. son días sin publicación y no se convierten en una tasa.
     *
     * @return list<array{fecha: string, tasa_compra: string, tasa_venta: string}>
     */
    public function consultarPeriodo(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $url = self::URL_FUENTE.'/'.$desde->format('Y-m-d').'/'.$hasta->format('Y-m-d');

        try {
            $respuesta = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get($url);
        } catch (Throwable $exception) {
            throw new FuenteTipoCambioNoDisponibleException('BCRPData no respondió a la consulta de tipos de cambio.', previous: $exception);
        }

        if (! $respuesta->successful()) {
            throw new FuenteTipoCambioNoDisponibleException('BCRPData no permitió consultar el periodo solicitado.');
        }

        $contenido = $respuesta->json();
        $series = data_get($contenido, 'config.series');
        $periodos = data_get($contenido, 'periods');

        if (! is_array($series) || ! is_array($periodos) || count($series) !== 2) {
            throw new FuenteTipoCambioNoDisponibleException('La respuesta de BCRPData no tiene la estructura de series esperada.');
        }

        $indicesCompra = [];
        $indicesVenta = [];
        foreach ($series as $indice => $serie) {
            $nombre = is_array($serie) ? (string) ($serie['name'] ?? '') : '';
            if (! str_contains($nombre, 'Sistema bancario SBS')) {
                continue;
            }
            if (str_contains($nombre, 'Compra')) {
                $indicesCompra[] = $indice;
            }
            if (str_contains($nombre, 'Venta')) {
                $indicesVenta[] = $indice;
            }
        }

        if (count($indicesCompra) !== 1 || count($indicesVenta) !== 1 || $indicesCompra[0] === $indicesVenta[0]) {
            throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió series que no corresponden a compra y venta SBS.');
        }

        $indiceCompra = $indicesCompra[0];
        $indiceVenta = $indicesVenta[0];

        $tasas = [];
        foreach ($periodos as $periodo) {
            if (! is_array($periodo) || ! is_array($periodo['values'] ?? null) || count($periodo['values']) !== 2) {
                throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió una observación incompleta.');
            }

            $fecha = $this->fechaPeriodo((string) ($periodo['name'] ?? ''));
            $compra = $this->decimalPublicado($periodo['values'][$indiceCompra]);
            $venta = $this->decimalPublicado($periodo['values'][$indiceVenta]);
            if ($fecha === null) {
                throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió una fecha con formato no reconocido.');
            }
            if ($compra === null || $venta === null) {
                continue;
            }

            if ($fecha < $desde->toDateString() || $fecha > $hasta->toDateString()) {
                throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió fechas fuera del periodo solicitado.');
            }

            $tasas[] = ['fecha' => $fecha, 'tasa_compra' => $compra, 'tasa_venta' => $venta];
        }

        return $tasas;
    }

    private function fechaPeriodo(string $periodo): ?string
    {
        if (! preg_match('/^(\d{1,2})\.([[:alpha:]]{3})\.(\d{2})$/u', trim($periodo), $coincidencias)) {
            return null;
        }

        $meses = [
            'ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6,
            'jul' => 7, 'ago' => 8, 'set' => 9, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12,
        ];
        $mes = $meses[strtolower($coincidencias[2])] ?? null;
        if ($mes === null) {
            return null;
        }

        $anioCorto = (int) $coincidencias[3];
        $anio = $anioCorto >= 70 ? 1900 + $anioCorto : 2000 + $anioCorto;

        try {
            return CarbonImmutable::createSafe($anio, $mes, (int) $coincidencias[1])->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function decimalPublicado(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if (mb_strtolower($texto) === 'n.d.') {
            return null;
        }

        if (! preg_match('/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/', $texto)) {
            throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió una tasa con formato no reconocido.');
        }

        try {
            if (! BigDecimal::of($texto)->isGreaterThan('0')) {
                throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió una tasa inválida.');
            }
        } catch (Throwable $exception) {
            if ($exception instanceof FuenteTipoCambioNoDisponibleException) {
                throw $exception;
            }

            throw new FuenteTipoCambioNoDisponibleException('BCRPData devolvió una tasa inválida.', previous: $exception);
        }

        return $texto;
    }
}
