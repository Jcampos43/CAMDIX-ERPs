<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\FacturaProveedor;
use App\Services\FacturaProveedorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FacturaProveedorController extends Controller
{
    public function __construct(private readonly FacturaProveedorService $facturas) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('compras.facturas.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'proveedor_id' => ['sometimes', 'integer', 'min:1'],
            'estado' => ['sometimes', Rule::in([FacturaProveedor::ESTADO_BORRADOR, FacturaProveedor::ESTADO_CONFIRMADA, FacturaProveedor::ESTADO_ANULADA])],
            'moneda' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = FacturaProveedor::query()
            ->where('empresa_id', $empresa->getKey())
            ->with(['proveedor', 'ordenCompra', 'usuarioRegistra', 'usuarioConfirma', 'detalles.recepcion.ordenCompra', 'cuotas', 'cuentaPorPagar.cuotas', 'anulacion.usuario'])
            ->orderByDesc('fecha_documento')
            ->orderByDesc('id');

        foreach (['proveedor_id', 'estado', 'moneda'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['desde'])) {
            $consulta->whereDate('fecha_documento', '>=', $filtros['desde']);
        }
        if (isset($filtros['hasta'])) {
            $consulta->whereDate('fecha_documento', '<=', $filtros['hasta']);
        }

        return response()->json(['facturas_proveedor' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('compras.facturas.registrar');
        $factura = $this->facturas->crearBorrador(
            $this->empresaDelContexto($request),
            $request->user(),
            $request->all(),
        );

        return response()->json(['message' => 'Borrador de factura proveedor registrado.', 'factura' => $factura], 201);
    }

    public function show(Request $request, string $factura): JsonResponse
    {
        $this->authorize('compras.facturas.ver');

        return response()->json([
            'factura_proveedor' => FacturaProveedor::query()
                ->where('empresa_id', $this->empresaDelContexto($request)->getKey())
                ->with(['proveedor', 'ordenCompra', 'usuarioRegistra', 'usuarioConfirma', 'detalles.recepcion.ordenCompra', 'detalles.detalleCompra', 'cuotas', 'cuentaPorPagar.cuotas', 'anulacion.usuario'])
                ->whereKey($factura)
                ->firstOrFail(),
        ]);
    }

    public function update(Request $request, string $factura): JsonResponse
    {
        $this->authorize('compras.facturas.registrar');

        return response()->json([
            'message' => 'Borrador de factura proveedor actualizado.',
            'factura' => $this->facturas->actualizarBorrador(
                $this->empresaDelContexto($request),
                $request->user(),
                (int) $factura,
                $request->all(),
            ),
        ]);
    }

    public function confirmar(Request $request, string $factura): JsonResponse
    {
        $this->authorize('compras.facturas.confirmar');
        $cuenta = $this->facturas->confirmar(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $factura,
        );

        return response()->json([
            'message' => 'Factura de proveedor confirmada y cuenta por pagar reconocida.',
            'cuenta_por_pagar' => $cuenta,
        ], $cuenta->wasRecentlyCreated ? 201 : 200);
    }

    public function anular(Request $request, string $factura): JsonResponse
    {
        $this->authorize('compras.facturas.anular');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo' => ['required', 'string', 'max:500'],
            'clave_idempotencia' => ['required', 'uuid'],
        ]);

        $resultado = $this->facturas->anularBorrador(
            $this->empresaDelContexto($request),
            $request->user(),
            (int) $factura,
            $datos['motivo'],
            $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => $resultado['repetida'] ? 'La solicitud de anulación ya había sido procesada.' : 'Borrador de factura de proveedor anulado.',
            'anulacion' => $resultado['anulacion'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
