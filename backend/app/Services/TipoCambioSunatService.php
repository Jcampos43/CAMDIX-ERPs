<?php

namespace App\Services;

use App\Exceptions\FuenteTipoCambioNoDisponibleException;
use App\Exceptions\TipoCambioSunatNoDisponibleException;
use Illuminate\Validation\ValidationException;

/**
 * Compatibilidad para el flujo de cotizaciones existente.
 * La fuente de datos y persistencia oficial se centralizan en TipoCambioService.
 */
class TipoCambioSunatService
{
    public function __construct(private readonly TipoCambioService $tipoCambio) {}

    /** @return array<string, mixed> */
    public function consultar(string $fecha, string $moneda, string $monedaBase): array
    {
        if ($moneda !== 'USD' || $monedaBase !== 'PEN') {
            throw ValidationException::withMessages([
                'moneda' => 'La fuente oficial configurada cubre USD/PEN con datos SBS publicados por BCRPData.',
            ]);
        }

        try {
            $resultado = $this->tipoCambio->resolverAplicable($fecha, 'USD', 'PEN');
        } catch (FuenteTipoCambioNoDisponibleException $exception) {
            throw new TipoCambioSunatNoDisponibleException('No se pudo verificar la publicación oficial de tipo de cambio.', previous: $exception);
        }

        if ($resultado['tasa_venta'] === null || $resultado['fecha_publicada'] === null) {
            throw new TipoCambioSunatNoDisponibleException('No existe una publicación oficial aplicable para la fecha solicitada.');
        }

        return [
            'moneda_origen' => 'USD',
            'moneda_destino' => 'PEN',
            'fecha_solicitada' => $resultado['fecha_solicitada'],
            'fecha_publicada' => $resultado['fecha_publicada'],
            'compra' => $resultado['tasa_compra'],
            'venta' => $resultado['tasa_venta'],
            'fuente' => $resultado['fuente'],
            'estado' => $resultado['estado'],
            'resolucion' => $resultado['resolucion'],
            'fecha_actualizacion' => $resultado['fecha_actualizacion'],
        ];
    }
}
