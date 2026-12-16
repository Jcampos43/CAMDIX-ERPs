<?php

namespace App\Exceptions;

use RuntimeException;

class EmpresaSinAdministradorValidoException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('La empresa no tiene un administrador activo válido; el aprovisionamiento ordinario se detuvo.');
    }
}
