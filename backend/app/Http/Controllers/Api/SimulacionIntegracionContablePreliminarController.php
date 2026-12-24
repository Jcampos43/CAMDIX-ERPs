<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\ReglaIntegracionContablePreliminar;
use App\Models\SimulacionIntegracionContablePreliminar;
use App\Models\User;
use App\Services\SimulacionIntegracionContablePreliminarService;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SimulacionIntegracionContablePreliminarController extends Controller
{
    public function __construct(private readonly SimulacionIntegracionContablePreliminarService $simulaciones) {}

    public function index(Request $request, string $regla): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $empresa = $this->empresaActual($request);
        $reglaId = (int) $regla;

        // The scoped read returns an empty collection for foreign rule IDs.
        // Verify the rule first so an unknown/foreign identifier is uniformly 404.
        ReglaIntegracionContablePreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($reglaId)
            ->firstOrFail();

        $simulaciones = $this->simulaciones->simulaciones($empresa, $reglaId, (int) ($datos['por_pagina'] ?? 25));
        $simulaciones->through(fn (SimulacionIntegracionContablePreliminar $simulacion): array => $this->representar($simulacion));

        return response()->json([
            'simulaciones_integracion_contable_preliminares' => $simulaciones,
            'alcance' => $this->alcance(),
        ]);
    }

    public function store(Request $request, string $regla): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'regla_integracion_contable_preliminar_id' => ['prohibited'],
            'cuenta_debe_id' => ['prohibited'],
            'cuenta_haber_id' => ['prohibited'],
            'lineas' => ['prohibited'],
            'evento_origen' => ['prohibited'],
            'modulo_origen' => ['prohibited'],
            'estado_revision' => ['prohibited'],
            'voucher_id' => ['prohibited'],
            'publicar' => ['prohibited'],
            'contabilizar' => ['prohibited'],
            'activar' => ['prohibited'],
            'generar_voucher' => ['prohibited'],
            'fecha_supuesto' => ['required', 'date_format:Y-m-d'],
            'codigo_moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'importe_referencia' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'descripcion_hipotetica' => ['sometimes', 'nullable', 'string', 'max:255'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        if (! BigDecimal::of($datos['importe_referencia'])->isGreaterThan('0')) {
            throw ValidationException::withMessages(['importe_referencia' => 'El importe hipotético debe ser mayor a cero.']);
        }

        $resultado = $this->simulaciones->simular(
            $this->empresaActual($request),
            $this->usuarioActual($request),
            (int) $regla,
            $datos,
        );

        return response()->json([
            'message' => $resultado['repetida']
                ? 'Se devuelve el snapshot de la simulación existente para esta clave.'
                : 'Simulación hipotética guardada como snapshot preliminar.',
            'repetida' => $resultado['repetida'],
            'simulacion_integracion_contable_preliminar' => $this->representar($resultado['simulacion']),
            'alcance' => $this->alcance(),
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function representar(SimulacionIntegracionContablePreliminar $simulacion): array
    {
        return [
            'id' => (int) $simulacion->getKey(),
            'regla_integracion_contable_preliminar_id' => (int) $simulacion->regla_integracion_contable_preliminar_id,
            'version' => (int) $simulacion->version,
            'fecha_supuesto' => $simulacion->fecha_supuesto?->format('Y-m-d'),
            'codigo_moneda' => $simulacion->codigo_moneda,
            'importe_referencia' => (string) $simulacion->importe_referencia,
            'descripcion_hipotetica' => $simulacion->descripcion_hipotetica,
            'snapshot_regla' => $simulacion->snapshot_regla,
            'lineas' => $simulacion->lineas_snapshot,
            'hash_solicitud' => $simulacion->hash_solicitud,
            'hash_regla' => $simulacion->hash_regla,
            'hash_cuentas' => $simulacion->hash_cuentas,
            'oficial' => false,
            'contabilizable' => false,
            'regla_activada' => false,
            'creada_en' => $simulacion->created_at?->toISOString(),
            'alcance' => $this->alcance(),
        ];
    }

    private function alcance(): string
    {
        return 'Datos ficticios/hipotéticos. Salida preliminar, no oficial y no contabilizable; no crea vouchers, asientos, saldos ni modifica documentos o estados contables.';
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }

    private function usuarioActual(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
