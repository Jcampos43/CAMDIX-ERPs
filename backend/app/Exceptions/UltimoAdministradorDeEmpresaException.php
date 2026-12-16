<?php

namespace App\Exceptions;

use RuntimeException;

class UltimoAdministradorDeEmpresaException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('La operacion dejaria a la empresa sin un administrador activo.');
    }
}
