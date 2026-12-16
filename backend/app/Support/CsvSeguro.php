<?php

namespace App\Support;

final class CsvSeguro
{
    public static function texto(mixed $valor): string
    {
        $texto = (string) $valor;

        // Evita que controles, espacios Unicode o signos de ancho completo oculten el inicio de una fórmula.
        $prefijoIgnorable = '[\p{Z}\p{Cc}\p{Cf}]*';
        $inicioFormula = '[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]';

        return preg_match('/^'.$prefijoIgnorable.$inicioFormula.'/u', $texto) === 1 ? "'".$texto : $texto;
    }
}
