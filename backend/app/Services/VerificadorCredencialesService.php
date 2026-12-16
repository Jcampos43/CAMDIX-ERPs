<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;

class VerificadorCredencialesService
{
    public function crearHashFicticio(): string
    {
        return Hash::make(bin2hex(random_bytes(32)));
    }

    public function esValida(?string $hashAlmacenado, string $contrasena, string $hashFicticio): bool
    {
        $coincide = Hash::check($contrasena, $hashAlmacenado ?? $hashFicticio);

        return $hashAlmacenado !== null && $coincide;
    }
}
