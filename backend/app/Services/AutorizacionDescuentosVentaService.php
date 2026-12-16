<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class AutorizacionDescuentosVentaService
{
    /** @param array<string, mixed> $datos */
    public function verificar(User $usuario, array $datos): void
    {
        $incluyeDescuento = array_key_exists('descuento_documento_porcentaje', $datos);
        foreach ($datos['detalles'] ?? [] as $detalle) {
            $incluyeDescuento = $incluyeDescuento || array_key_exists('porcentaje_descuento', $detalle);
        }

        if ($incluyeDescuento && ! $usuario->can('ventas.descuentos.aplicar')) {
            throw new AuthorizationException('No tiene permiso para aplicar descuentos de venta en esta empresa.');
        }
    }
}
