<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class VisibilidadOrigenTesoreriaService
{
    /**
     * Oculta las referencias de caja o banco que el usuario no puede consultar.
     * Se aplica también a reversiones y movimientos incluidos en la respuesta.
     */
    public function aplicar(Model $registro, User $usuario): Model
    {
        if (! $usuario->can('caja.ver')) {
            $registro->makeHidden(['caja_id', 'sesion_caja_id']);
            $registro->unsetRelation('caja')->unsetRelation('sesionCaja');
        }

        if (! $usuario->can('bancos.ver')) {
            $registro->makeHidden(['cuenta_bancaria_id']);
            $registro->unsetRelation('cuentaBancaria');
        }

        foreach (['reversion', 'movimiento', 'cobro', 'pago', 'reembolso'] as $relacion) {
            if ($registro->relationLoaded($relacion) && $registro->getRelation($relacion) instanceof Model) {
                $this->aplicar($registro->getRelation($relacion), $usuario);
            }
        }

        foreach (['movimientos', 'aplicaciones', 'cuotas', 'reembolsos'] as $relacion) {
            if ($registro->relationLoaded($relacion)) {
                $registro->getRelation($relacion)->each(fn (Model $elemento) => $this->aplicar($elemento, $usuario));
            }
        }

        return $registro;
    }
}
