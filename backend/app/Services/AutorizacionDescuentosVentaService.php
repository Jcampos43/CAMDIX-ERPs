<?php

namespace App\Services;

use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;

class AutorizacionDescuentosVentaService
{
    /** @param array<string, mixed> $datos */
    /** @param iterable<object> $detallesActuales */
    public function verificar(User $usuario, array $datos, iterable $detallesActuales = [], ?string $descuentoDocumentoActual = null): void
    {
        $incluyeDescuento = array_key_exists('descuento_documento_porcentaje', $datos);
        if (array_key_exists('detalles', $datos)) {
            $incluyeDescuento = $incluyeDescuento
                || ($descuentoDocumentoActual !== null && BigDecimal::of($descuentoDocumentoActual)->isGreaterThan('0'));
            foreach ($detallesActuales as $detalleActual) {
                $incluyeDescuento = $incluyeDescuento
                    || BigDecimal::of((string) ($detalleActual->porcentaje_descuento ?? '0'))->isGreaterThan('0')
                    || BigDecimal::of((string) ($detalleActual->cantidad_bonificada ?? '0'))->isGreaterThan('0');
            }
        }
        foreach ($datos['detalles'] ?? [] as $detalle) {
            $incluyeDescuento = $incluyeDescuento || array_key_exists('porcentaje_descuento', $detalle);
            $cantidadBonificada = $detalle['cantidad_bonificada'] ?? '0';
            if (is_string($cantidadBonificada) || is_int($cantidadBonificada)) {
                $incluyeDescuento = $incluyeDescuento || BigDecimal::of((string) $cantidadBonificada)->isGreaterThan('0');
            }
        }

        if ($incluyeDescuento && ! $usuario->can('ventas.descuentos.aplicar')) {
            throw new AuthorizationException('No tiene permiso para aplicar descuentos o bonificaciones de venta en esta empresa.');
        }
    }
}
