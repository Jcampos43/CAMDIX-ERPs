<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class EstadoReservaMaterialProduccion
{
    public static function calcular(string $reservada, string $consumida, string $mermada, string $liberada): string
    {
        $total = self::cantidad($reservada);
        $consumo = self::cantidad($consumida);
        $merma = self::cantidad($mermada);
        $liberacion = self::cantidad($liberada);
        $restante = $total->minus($consumo)->minus($merma)->minus($liberacion);

        if ($restante->isGreaterThan('0')) {
            return 'parcial';
        }

        if ($consumo->isZero() && $merma->isZero() && $liberacion->isEqualTo($total)) {
            return 'liberada';
        }

        if ($consumo->isZero() && $merma->isEqualTo($total)) {
            return 'mermada';
        }

        if ($merma->isZero() && $consumo->isEqualTo($total)) {
            return 'consumida';
        }

        return 'agotada';
    }

    private static function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::Unnecessary);
    }
}
