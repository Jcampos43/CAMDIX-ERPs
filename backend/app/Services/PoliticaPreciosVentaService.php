<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\ListaPrecio;
use App\Models\Producto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class PoliticaPreciosVentaService
{
    public function resolverLista(Empresa $empresa, int|string|null $listaId, string $fecha): ?ListaPrecio
    {
        if ($listaId === null || $listaId === '') {
            return null;
        }

        $lista = $empresa->listasPrecios()
            ->whereKey($listaId)
            ->where('activo', true)
            ->whereDate('vigente_desde', '<=', $fecha)
            ->where(fn ($consulta) => $consulta->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $fecha))
            ->lockForUpdate()
            ->first();

        if ($lista === null) {
            throw ValidationException::withMessages([
                'lista_precio_id' => 'La lista no pertenece a la empresa activa o no está vigente para la fecha del documento.',
            ]);
        }

        return $lista;
    }

    public function precioUnitario(Empresa $empresa, Producto $producto, ?ListaPrecio $lista, string $campoError): BigDecimal
    {
        $precioOrigen = $producto->precio_venta;

        if ($lista !== null) {
            $precioOrigen = $lista->detalles()
                ->where('empresa_id', $empresa->getKey())
                ->where('producto_id', $producto->getKey())
                ->lockForUpdate()
                ->value('precio_unitario');

            if ($precioOrigen === null) {
                throw ValidationException::withMessages([
                    $campoError => 'El producto no tiene precio en la lista seleccionada.',
                ]);
            }
        }

        return BigDecimal::of((string) $precioOrigen)->toScale(2, RoundingMode::HalfUp);
    }

    public function resolverTipoCambio(Empresa $empresa, string $moneda, ?string $tipoCambio, ?string $existente = null): ?string
    {
        if ($moneda === $empresa->codigo_moneda) {
            if ($tipoCambio !== null && ! BigDecimal::of($tipoCambio)->isEqualTo('1')) {
                throw ValidationException::withMessages([
                    'tipo_cambio' => 'No se requiere tipo de cambio cuando la moneda coincide con la moneda base.',
                ]);
            }

            return null;
        }

        $valor = $tipoCambio ?? $existente;

        if ($valor === null || ! BigDecimal::of($valor)->isGreaterThan('0')) {
            throw ValidationException::withMessages([
                'tipo_cambio' => 'Indique un tipo de cambio positivo expresado en moneda base por unidad de moneda del documento.',
            ]);
        }

        return (string) BigDecimal::of($valor)->toScale(6, RoundingMode::HalfUp);
    }
}
