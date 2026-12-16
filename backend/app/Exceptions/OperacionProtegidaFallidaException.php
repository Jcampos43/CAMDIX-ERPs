<?php

namespace App\Exceptions;

use RuntimeException;

class OperacionProtegidaFallidaException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('La operacion protegida devolvio false y fue revertida.');
    }
}
