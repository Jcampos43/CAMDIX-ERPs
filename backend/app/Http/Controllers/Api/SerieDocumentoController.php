<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\SerieDocumentoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SerieDocumentoController extends Controller
{
    public function __construct(private readonly SerieDocumentoService $series) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('ventas.series.ver');

        return response()->json(['series' => $this->series->listar($this->empresaDelContexto($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('ventas.series.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'ultimo_correlativo' => ['prohibited'],
            'tipo_documento' => ['required', 'string', Rule::in(['cotizacion_venta', 'pedido_venta', 'nota_venta', 'documento_financiero_venta'])],
            'codigo_serie' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('series_documentos', 'codigo_serie')->where('empresa_id', $empresa->getKey())->where('tipo_documento', $request->input('tipo_documento'))],
            'longitud_correlativo' => ['sometimes', 'integer', 'between:1,18'],
            'predeterminada' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        try {
            $serie = $this->series->crear($empresa, $request->user(), $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo_serie' => 'El código de serie ya existe para este tipo de documento en la empresa.']);
        }

        return response()->json(['message' => 'Serie creada.', 'serie' => $serie], 201);
    }

    public function update(Request $request, string $serie): JsonResponse
    {
        $this->authorize('ventas.series.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'tipo_documento' => ['prohibited'],
            'codigo_serie' => ['prohibited'],
            'ultimo_correlativo' => ['prohibited'],
            'correlativo' => ['prohibited'],
            'longitud_correlativo' => ['sometimes', 'integer', 'between:1,18'],
            'predeterminada' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'message' => 'Serie actualizada.',
            'serie' => $this->series->actualizar($this->empresaDelContexto($request), $request->user(), (int) $serie, $datos),
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
