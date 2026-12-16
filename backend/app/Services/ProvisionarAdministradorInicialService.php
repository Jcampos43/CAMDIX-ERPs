<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\User;
use Spatie\Permission\Models\Role;

class ProvisionarAdministradorInicialService
{
    public function __construct(private readonly ProvisionarRolesInicialesService $provisionarRoles) {}

    /**
     * Crear el primer rol administrador al registrar una empresa nueva.
     * El caller debe ejecutar este método dentro de la transacción de registro.
     */
    public function ejecutar(Empresa $empresa, User $usuario): Role
    {
        return $this->provisionarRoles->paraEmpresaNueva($empresa, $usuario)['administrador'];
    }
}
