<?php

namespace App\Services;

use App\Models\CierreInventario;
use App\Models\Empresa;
use Carbon\CarbonImmutable;
use DateTimeInterface;

class PeriodoInventarioGuard
{
    /**
     * Rechaza la escritura si la fecha efectiva cae dentro de un periodo que sigue
     * cerrado. La llamada debe hacerse dentro de la transacción que ya bloqueó la fila
     * de empresa, en el mismo orden que los cierres y las escrituras del Kardex.
     *
     * @param  DateTimeInterface|string  $fechaOperacion  Fecha de negocio que se guardará en el movimiento.
     */
    public function exigirPeriodoAbierto(Empresa $empresa, DateTimeInterface|string $fechaOperacion): void
    {
        $zona = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $fecha = CarbonImmutable::parse($fechaOperacion, $zona)->setTimezone($zona)->toDateString();

        $cierre = CierreInventario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('estado', 'cerrado')
            ->whereDate('periodo_inicio', '<=', $fecha)
            ->whereDate('periodo_fin', '>=', $fecha)
            ->orderByDesc('periodo_fin')
            ->first();

        abort_if($cierre, 409, 'El periodo de inventario está cerrado. Reabra el periodo con autorización antes de registrar movimientos en esa fecha.');
    }
}
