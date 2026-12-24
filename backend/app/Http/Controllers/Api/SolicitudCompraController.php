<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\SolicitudCompra;
use App\Services\SolicitudCompraService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SolicitudCompraController extends Controller
{
    public function __construct(private readonly SolicitudCompraService $solicitudes) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('compras.ver');
        $empresa = $this->empresaActual($request);
        $filtros = $request->validate([
            'estado' => ['sometimes', Rule::in($this->estados())],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = SolicitudCompra::query()->where('empresa_id', $empresa->getKey())
            ->with(['solicitante:id,name,email', 'aprobador:id,name,email', 'detalles.producto', 'detalles.unidadMedida'])
            ->orderByDesc('id');

        if (isset($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }
        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($q) => $q->where('motivo', 'like', '%'.$termino.'%')->orWhereHas('detalles.producto', fn ($p) => $p->where('nombre', 'like', '%'.$termino.'%')->orWhere('codigo', 'like', '%'.$termino.'%')));
        }

        return response()->json(['solicitudes' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('compras.crear');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate($this->reglas($empresa));

        $solicitud = $this->solicitudes->crear($empresa, $request->user(), $datos);

        return response()->json(['message' => 'Solicitud creada en borrador.', 'solicitud' => $solicitud], 201);
    }

    public function show(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.ver');

        return response()->json(['solicitud' => $this->consultaSolicitud($this->empresaActual($request), $solicitud)]);
    }

    public function update(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.editar');
        $empresa = $this->empresaActual($request);
        $actual = $this->consultaSolicitud($empresa, $solicitud);
        $datos = $request->validate($this->reglas($empresa, $actual, false));
        $resultado = $this->solicitudes->actualizar($empresa, $request->user(), (int) $solicitud, $datos);

        return response()->json(['message' => 'Solicitud actualizada.', 'solicitud' => $resultado]);
    }

    public function destruir(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.editar');
        $request->validate(['empresa_id' => ['prohibited']]);
        $this->solicitudes->eliminarBorrador($this->empresaActual($request), $request->user(), (int) $solicitud);

        return response()->json(['message' => 'Solicitud borrador retirada.']);
    }

    public function enviar(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.crear');
        $request->validate(['empresa_id' => ['prohibited']]);
        $resultado = $this->solicitudes->enviar($this->empresaActual($request), $request->user(), (int) $solicitud);

        return response()->json(['message' => 'Solicitud enviada para aprobación.', 'solicitud' => $resultado]);
    }

    public function aprobar(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.aprobar');
        $request->validate(['empresa_id' => ['prohibited']]);
        $resultado = $this->solicitudes->aprobar($this->empresaActual($request), $request->user(), (int) $solicitud);

        return response()->json(['message' => 'Solicitud aprobada.', 'solicitud' => $resultado]);
    }

    public function rechazar(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.aprobar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo_rechazo' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $resultado = $this->solicitudes->rechazar($this->empresaActual($request), $request->user(), (int) $solicitud, $datos['motivo_rechazo']);

        return response()->json(['message' => 'Solicitud rechazada.', 'solicitud' => $resultado]);
    }

    public function convertir(Request $request, string $solicitud): JsonResponse
    {
        $this->authorize('compras.crear');
        $empresa = $this->empresaActual($request);
        $actual = $this->consultaSolicitud($empresa, $solicitud);

        // Una repetición de la conversión devuelve siempre la misma orden sin
        // volver a validar el número ya consumido ni crear una segunda orden.
        if ($actual->estado === SolicitudCompra::ESTADO_CONVERTIDA) {
            $request->validate(['empresa_id' => ['prohibited']]);

            return response()->json([
                'message' => 'La solicitud ya estaba convertida.',
                'compra' => $actual->ordenCompra()->firstOrFail(),
            ]);
        }

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'tercero_id' => ['required', 'integer', 'min:1'],
            'numero' => ['required', 'string', 'max:40', Rule::unique('ordenes_compra', 'numero')->where('empresa_id', $empresa->getKey())],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*.solicitud_detalle_id' => ['required', 'integer', 'distinct', Rule::exists('solicitudes_compra_detalles', 'id')->where('empresa_id', $empresa->getKey())->where('solicitud_compra_id', $actual->getKey())],
            'detalles.*.precio_unitario' => ['required', 'string', 'regex:/^\\d{1,14}(?:\\.\\d{1,10})?$/'],
            'detalles.*.producto_id' => ['prohibited'],
            'detalles.*.cantidad' => ['prohibited'],
        ]);

        try {
            $orden = $this->solicitudes->convertir($empresa, $request->user(), (int) $solicitud, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Solicitud convertida en orden de compra borrador.', 'compra' => $orden]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function consultaSolicitud(Empresa $empresa, string $id): SolicitudCompra
    {
        return SolicitudCompra::query()->where('empresa_id', $empresa->getKey())
            ->with(['solicitante:id,name,email', 'aprobador:id,name,email', 'rechazador:id,name,email', 'ordenCompra', 'detalles.producto', 'detalles.unidadMedida'])
            ->whereKey($id)->firstOrFail();
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?SolicitudCompra $actual = null, bool $detallesObligatorios = true): array
    {
        $reglas = [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'usuario_solicita_id' => ['prohibited'],
            'usuario_aprueba_id' => ['prohibited'],
            'usuario_rechaza_id' => ['prohibited'],
            'orden_compra_id' => ['prohibited'],
            'motivo' => [$actual === null ? 'required' : 'sometimes', 'string', 'min:3', 'max:2000'],
            'detalles' => [$actual === null || $detallesObligatorios ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'detalles.*.producto_id' => ['required', 'integer', 'distinct', Rule::exists('productos', 'id')->where('empresa_id', $empresa->getKey())->where('tipo', 'producto')->where('controla_existencias', true)->where('activo', true)],
            'detalles.*.unidad_medida_id' => ['required', 'integer', 'distinct', Rule::exists('unidades_medida', 'id')->where('empresa_id', $empresa->getKey())->where('activo', true)],
            'detalles.*.cantidad_requerida' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'detalles.*.observacion' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];

        if ($actual !== null) {
            $reglas['detalles'] = ['sometimes', 'array', 'min:1', 'max:100'];
        }

        return $reglas;
    }

    /** @return list<string> */
    private function estados(): array
    {
        return [
            SolicitudCompra::ESTADO_BORRADOR,
            SolicitudCompra::ESTADO_PENDIENTE,
            SolicitudCompra::ESTADO_APROBADA,
            SolicitudCompra::ESTADO_RECHAZADA,
            SolicitudCompra::ESTADO_CONVERTIDA,
        ];
    }
}
