<?php

namespace App\Contracts;

interface PasarelaSaasPruebaAdapter
{
    /** @param array<string, mixed> $mensaje */
    public function serializar(array $mensaje): string;

    public function firmar(string $contenido): string;

    public function verificar(string $contenido, string $firma): bool;
}
