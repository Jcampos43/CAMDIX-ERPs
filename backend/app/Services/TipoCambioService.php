<?php

namespace App\Services;

use App\Exceptions\FuenteTipoCambioNoDisponibleException;
use App\Models\TipoCambioOficial;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class TipoCambioService
{
    public const FUENTE = 'BCRPData-SBS';

    public function __construct(private readonly FuenteTipoCambioBcrpDataService $fuente) {}

    /**
     * Consulta la publicación exacta. Si no existe en el historial, actualiza el mes desde BCRPData.
     * Una fecha sin publicación se devuelve como tal; la publicación anterior se informa separada.
     *
     * @return array<string, mixed>
     *
     * @throws FuenteTipoCambioNoDisponibleException
     */
    public function consultar(string $fecha, string $monedaOrigen = 'USD', string $monedaDestino = 'PEN'): array
    {
        $fechaConsulta = CarbonImmutable::createFromFormat('!Y-m-d', $fecha);
        $this->validarParMoneda($monedaOrigen, $monedaDestino);

        $publicacion = $this->buscarFecha($fechaConsulta, $monedaOrigen, $monedaDestino);
        if ($publicacion === null) {
            $this->actualizarPeriodo($fechaConsulta->year, $fechaConsulta->month);
            $publicacion = $this->buscarFecha($fechaConsulta, $monedaOrigen, $monedaDestino);
        }

        $anterior = $publicacion === null
            ? $this->buscarAnterior($fechaConsulta, $monedaOrigen, $monedaDestino)
            : null;

        return [
            'fecha_solicitada' => $fechaConsulta->toDateString(),
            'moneda_origen' => $monedaOrigen,
            'moneda_destino' => $monedaDestino,
            'estado' => $publicacion === null ? 'sin_publicacion' : 'publicada',
            'tasa_compra' => $publicacion?->tasa_compra,
            'tasa_venta' => $publicacion?->tasa_venta,
            'fecha_publicada' => $publicacion?->fecha?->toDateString(),
            'fuente' => $publicacion?->fuente ?? self::FUENTE,
            'url_fuente' => $publicacion?->url_fuente ?? FuenteTipoCambioBcrpDataService::URL_FUENTE,
            'fecha_actualizacion' => $publicacion?->fecha_actualizacion?->toIso8601String(),
            'publicacion_anterior' => $anterior ? $this->presentar($anterior) : null,
        ];
    }

    /**
     * Resuelve la tasa publicada para una operación. En fecha sin publicación aplica la última SBS
     * anterior, tal como la nota pública de SUNAT indica; devuelve siempre la fecha real de esa tasa.
     * No se usa ninguna publicación anterior cuando la consulta a la fuente falla.
     *
     * @return array<string, mixed>
     *
     * @throws FuenteTipoCambioNoDisponibleException
     */
    public function resolverAplicable(string $fecha, string $monedaOrigen = 'USD', string $monedaDestino = 'PEN'): array
    {
        $consulta = $this->consultar($fecha, $monedaOrigen, $monedaDestino);
        if ($consulta['estado'] === 'publicada') {
            return $consulta + ['resolucion' => 'fecha_exacta'];
        }

        $fechaConsulta = CarbonImmutable::createFromFormat('!Y-m-d', $fecha);
        $anterior = $consulta['publicacion_anterior'];
        if ($anterior === null && $fechaConsulta->day === 1) {
            $mesAnterior = $fechaConsulta->subMonthNoOverflow();
            $this->actualizarPeriodo($mesAnterior->year, $mesAnterior->month);
            $registro = $this->buscarAnterior($fechaConsulta, $monedaOrigen, $monedaDestino);
            $anterior = $registro ? $this->presentar($registro) : null;
        }

        if ($anterior === null) {
            return $consulta + ['resolucion' => 'sin_publicacion_sin_tasa_previa'];
        }

        return [
            ...$consulta,
            'tasa_compra' => $anterior['tasa_compra'],
            'tasa_venta' => $anterior['tasa_venta'],
            'fecha_publicada' => $anterior['fecha'],
            'fuente' => $anterior['fuente'],
            'url_fuente' => $anterior['url_fuente'],
            'fecha_actualizacion' => $anterior['fecha_actualizacion'],
            'resolucion' => 'ultima_publicacion_anterior_explicita',
        ];
    }

    /**
     * Actualiza el mes completo mediante GET público de BCRPData; no acepta tasas desde el cliente.
     *
     * @return array{periodo: string, fuente: string, filas_publicadas: int, filas_sin_publicacion: int, actualizado_en: string}
     *
     * @throws FuenteTipoCambioNoDisponibleException
     */
    public function actualizarPeriodo(int $anio, int $mes): array
    {
        $inicio = CarbonImmutable::createSafe($anio, $mes, 1);
        if (! $inicio || $inicio->greaterThan(now()->toImmutable()->endOfMonth())) {
            throw new \InvalidArgumentException('El periodo debe ser válido y no futuro.');
        }

        $fin = $inicio->endOfMonth()->min(now()->toImmutable()->startOfDay());
        $fechaActualizacion = now();
        $tasas = $this->fuente->consultarPeriodo($inicio, $fin);

        if ($tasas !== []) {
            $observaciones = array_map(static fn (array $tasa): array => [
                'fecha' => $tasa['fecha'],
                'moneda_origen' => 'USD',
                'moneda_destino' => 'PEN',
                'tasa_compra' => (string) BigDecimal::of($tasa['tasa_compra'])->toScale(10),
                'tasa_venta' => (string) BigDecimal::of($tasa['tasa_venta'])->toScale(10),
                'fuente' => self::FUENTE,
                'url_fuente' => FuenteTipoCambioBcrpDataService::URL_FUENTE,
                'serie_compra' => FuenteTipoCambioBcrpDataService::CODIGO_SERIE_COMPRA,
                'serie_venta' => FuenteTipoCambioBcrpDataService::CODIGO_SERIE_VENTA,
                'fecha_actualizacion' => $fechaActualizacion,
                'created_at' => $fechaActualizacion,
                'updated_at' => $fechaActualizacion,
            ], $tasas);

            DB::transaction(fn () => TipoCambioOficial::query()->upsert(
                $observaciones,
                ['fecha', 'moneda_origen', 'moneda_destino', 'fuente'],
                ['tasa_compra', 'tasa_venta', 'url_fuente', 'serie_compra', 'serie_venta', 'fecha_actualizacion', 'updated_at'],
            ));
        }

        $diasDelPeriodo = (int) $inicio->diffInDays($fin) + 1;

        return [
            'periodo' => $inicio->format('Y-m'),
            'fuente' => self::FUENTE,
            'filas_publicadas' => count($tasas),
            'filas_sin_publicacion' => max(0, $diasDelPeriodo - count($tasas)),
            'actualizado_en' => $fechaActualizacion->toIso8601String(),
        ];
    }

    public function historial(string $desde, string $hasta, string $monedaOrigen = 'USD', string $monedaDestino = 'PEN')
    {
        $this->validarParMoneda($monedaOrigen, $monedaDestino);

        return TipoCambioOficial::query()
            ->where('moneda_origen', $monedaOrigen)
            ->where('moneda_destino', $monedaDestino)
            ->whereBetween('fecha', [$desde, $hasta])
            ->orderByDesc('fecha')
            ->paginate(100);
    }

    private function buscarFecha(CarbonImmutable $fecha, string $monedaOrigen, string $monedaDestino): ?TipoCambioOficial
    {
        return TipoCambioOficial::query()
            ->whereDate('fecha', $fecha->toDateString())
            ->where('moneda_origen', $monedaOrigen)
            ->where('moneda_destino', $monedaDestino)
            ->where('fuente', self::FUENTE)
            ->first();
    }

    private function buscarAnterior(CarbonImmutable $fecha, string $monedaOrigen, string $monedaDestino): ?TipoCambioOficial
    {
        return TipoCambioOficial::query()
            ->whereDate('fecha', '<', $fecha->toDateString())
            ->where('moneda_origen', $monedaOrigen)
            ->where('moneda_destino', $monedaDestino)
            ->where('fuente', self::FUENTE)
            ->orderByDesc('fecha')
            ->first();
    }

    /** @return array<string, mixed> */
    private function presentar(TipoCambioOficial $publicacion): array
    {
        return [
            'fecha' => $publicacion->fecha->toDateString(),
            'tasa_compra' => $publicacion->tasa_compra,
            'tasa_venta' => $publicacion->tasa_venta,
            'fuente' => $publicacion->fuente,
            'url_fuente' => $publicacion->url_fuente,
            'fecha_actualizacion' => $publicacion->fecha_actualizacion?->toIso8601String(),
        ];
    }

    private function validarParMoneda(string $monedaOrigen, string $monedaDestino): void
    {
        if ($monedaOrigen !== 'USD' || $monedaDestino !== 'PEN') {
            throw new \InvalidArgumentException('La fuente oficial configurada publica únicamente USD/PEN.');
        }
    }
}
