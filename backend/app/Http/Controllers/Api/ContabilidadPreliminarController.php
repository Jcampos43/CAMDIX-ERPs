<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CancelacionComprobanteContableBorrador;
use App\Models\ComprobanteContableBorrador;
use App\Models\Empresa;
use App\Models\PeriodoContable;
use App\Models\ReglaIntegracionContablePreliminar;
use App\Models\User;
use App\Services\ContabilidadPreliminarService;
use App\Support\CsvSeguro;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContabilidadPreliminarController extends Controller
{
    public function __construct(private readonly ContabilidadPreliminarService $contabilidad) {}

    public function cuentas(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.cuentas.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'incluir_inactivas' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
            'buscar' => ['sometimes', 'string', 'max:100'],
        ]);

        return response()->json(['cuentas_contables' => $this->contabilidad->cuentas(
            $this->empresaActual($request),
            (bool) ($filtros['incluir_inactivas'] ?? false),
            (int) ($filtros['por_pagina'] ?? 25),
            $filtros['buscar'] ?? null,
        )]);
    }

    public function crearCuenta(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.cuentas.gestionar');
        $empresa = $this->empresaActual($request);
        $usuario = $this->usuarioActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('cuentas_contables', 'codigo')->where('empresa_id', $empresa->getKey())],
            'nombre' => ['required', 'string', 'max:160'], 'descripcion' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'activo' => ['prohibited'],
        ]);

        return response()->json(['cuenta_contable' => $this->contabilidad->crearCuenta($empresa, $usuario, $datos)], 201);
    }

    public function centrosCosto(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.centros_costo.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'incluir_inactivos' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'centros_costo_preliminares' => $this->contabilidad->centrosCosto(
                $this->empresaActual($request),
                (bool) ($filtros['incluir_inactivos'] ?? false),
            ),
        ]);
    }

    public function crearCentroCosto(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.centros_costo.gestionar');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('centros_costo_preliminares', 'codigo')->where('empresa_id', $empresa->getKey())],
            'nombre' => ['required', 'string', 'max:160'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'activo' => ['prohibited'],
        ]);

        return response()->json([
            'centro_costo_preliminar' => $this->contabilidad->crearCentroCosto($empresa, $this->usuarioActual($request), $datos),
        ], 201);
    }

    public function actualizarCentroCosto(Request $request, string $centro): JsonResponse
    {
        $this->authorize('contabilidad.centros_costo.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'codigo' => ['prohibited'],
            'nombre' => ['required', 'string', 'max:160'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'centro_costo_preliminar' => $this->contabilidad->actualizarCentroCosto(
                $this->empresaActual($request),
                (int) $centro,
                $datos,
            ),
        ]);
    }

    public function actualizarCuenta(Request $request, string $cuenta): JsonResponse
    {
        $this->authorize('contabilidad.cuentas.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'codigo' => ['prohibited'],
            'nombre' => ['required', 'string', 'max:160'], 'descripcion' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['cuenta_contable' => $this->contabilidad->actualizarCuenta($this->empresaActual($request), (int) $cuenta, $datos)]);
    }

    public function periodos(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.periodos.ver');
        $request->validate(['empresa_id' => ['prohibited'], 'por_pagina' => ['sometimes', 'integer', 'between:1,100']]);

        return response()->json(['periodos_contables' => $this->contabilidad->periodos($this->empresaActual($request))]);
    }

    public function crearPeriodo(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.periodos.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'anio' => ['required', 'integer', 'between:1900,2200'], 'mes' => ['required', 'integer', 'between:1,12'],
            'estado' => ['prohibited'], 'fecha_inicio' => ['prohibited'], 'fecha_fin' => ['prohibited'],
        ]);
        $empresa = $this->empresaActual($request);
        $duplicado = PeriodoContable::query()->where('empresa_id', $empresa->getKey())->where('anio', $datos['anio'])->where('mes', $datos['mes'])->exists();
        if ($duplicado) {
            throw ValidationException::withMessages(['mes' => 'El periodo de esa empresa ya fue creado.']);
        }

        return response()->json(['periodo_contable' => $this->contabilidad->crearPeriodo($empresa, $this->usuarioActual($request), (int) $datos['anio'], (int) $datos['mes'])], 201);
    }

    public function cerrarPeriodo(Request $request, string $periodo): JsonResponse
    {
        $this->authorize('contabilidad.periodos.gestionar');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json(['periodo_contable' => $this->contabilidad->cerrarPeriodo($this->empresaActual($request), $this->usuarioActual($request), (int) $periodo)]);
    }

    public function reabrirPeriodo(Request $request, string $periodo): JsonResponse
    {
        $this->authorize('contabilidad.periodos.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $resultado = $this->contabilidad->reabrirPeriodo(
            $this->empresaActual($request),
            $this->usuarioActual($request),
            (int) $periodo,
            $datos['motivo'],
            $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => $resultado['repetida'] ? 'La reapertura ya estaba registrada.' : 'El periodo preliminar fue reabierto.',
            'repetida' => $resultado['repetida'],
            'periodo_contable' => $resultado['periodo'],
            'reapertura' => $resultado['reapertura'],
        ]);
    }

    public function historialReaperturas(Request $request, string $periodo): JsonResponse
    {
        $this->authorize('contabilidad.periodos.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json(['reaperturas' => $this->contabilidad->historialReaperturas(
            $this->empresaActual($request), (int) $periodo, (int) ($datos['por_pagina'] ?? 25),
        )]);
    }

    public function comprobantes(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'periodo_contable_id' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json(['comprobantes_contables_borrador' => $this->contabilidad->comprobantes($this->empresaActual($request), isset($datos['periodo_contable_id']) ? (int) $datos['periodo_contable_id'] : null)]);
    }

    public function balanzaPreliminar(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'periodo_contable_id' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['balanza_preliminar' => $this->contabilidad->balanzaPreliminar($this->empresaActual($request), (int) $datos['periodo_contable_id'])]);
    }

    public function exportarBalanzaPreliminar(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('contabilidad.comprobantes.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'periodo_contable_id' => ['required', 'integer', 'min:1'],
        ]);
        $reporte = $this->contabilidad->balanzaPreliminar($this->empresaActual($request), (int) $datos['periodo_contable_id']);

        return response()->streamDownload(static function () use ($reporte): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['periodo', 'estado_periodo', 'moneda', 'codigo_cuenta', 'cuenta', 'debe', 'haber', 'saldo_neto', 'descuadre_moneda', 'cantidad_comprobantes', 'oficial']);
            foreach ($reporte['monedas'] as $moneda) {
                foreach ($moneda['cuentas'] as $cuenta) {
                    fputcsv($salida, [
                        sprintf('%04d-%02d', $reporte['periodo']['anio'], $reporte['periodo']['mes']),
                        CsvSeguro::texto($reporte['periodo']['estado']), CsvSeguro::texto($moneda['codigo_moneda']),
                        CsvSeguro::texto($cuenta['codigo']), CsvSeguro::texto($cuenta['nombre']),
                        $cuenta['debe'], $cuenta['haber'], $cuenta['saldo_neto'],
                        $moneda['descuadre'], $moneda['cantidad_comprobantes'], 'no',
                    ]);
                }
            }

            fclose($salida);
        }, sprintf('balanza_preliminar_%04d_%02d.csv', $reporte['periodo']['anio'], $reporte['periodo']['mes']), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function reglasIntegracion(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.ver');
        $datos = $request->validate(['empresa_id' => ['prohibited'], 'por_pagina' => ['sometimes', 'integer', 'between:1,100']]);

        $reglas = $this->contabilidad->reglasIntegracion($this->empresaActual($request), (int) ($datos['por_pagina'] ?? 25));
        $reglas->through(fn (ReglaIntegracionContablePreliminar $regla): array => $this->representarRegla($regla));

        return response()->json([
            'reglas_integracion_contable_preliminares' => $reglas,
            'alcance' => 'Todas las reglas permanecen pendientes de validación profesional. No activan eventos ni generan comprobantes.',
        ]);
    }

    public function mostrarReglaIntegracion(Request $request, string $regla): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.ver');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json(['regla_integracion_contable_preliminar' => $this->representarRegla($this->contabilidad->buscarReglaIntegracion($this->empresaActual($request), (int) $regla))]);
    }

    public function crearReglaIntegracion(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.gestionar');
        $datos = $this->validarReglaIntegracion($request, true);
        $regla = $this->contabilidad->crearReglaIntegracion($this->empresaActual($request), $this->usuarioActual($request), $datos);

        return response()->json([
            'message' => 'Regla guardada como borrador pendiente de validación profesional; no se automatizaron eventos.',
            'regla_integracion_contable_preliminar' => $this->representarRegla($regla),
        ], 201);
    }

    public function actualizarReglaIntegracion(Request $request, string $regla): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.gestionar');
        $datos = $this->validarReglaIntegracion($request, false);
        $actualizada = $this->contabilidad->actualizarReglaIntegracion($this->empresaActual($request), $this->usuarioActual($request), (int) $regla, $datos);

        return response()->json([
            'message' => 'Borrador actualizado y pendiente de validación profesional; no se automatizaron eventos.',
            'regla_integracion_contable_preliminar' => $this->representarRegla($actualizada),
        ]);
    }

    private function validarReglaIntegracion(Request $request, bool $crear): array
    {
        $empresa = $this->empresaActual($request);
        $codigoRules = $crear
            ? ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('reglas_integracion_contable_preliminares', 'codigo')->where('empresa_id', $empresa->getKey())]
            : ['prohibited'];
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'codigo' => $codigoRules,
            'nombre' => ['required', 'string', 'max:160'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'modulo_origen' => ['required', 'string', Rule::in(['ventas', 'compras', 'importaciones', 'inventario', 'fabricacion', 'tesoreria', 'manual'])],
            'evento_origen' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'cuenta_debe_id' => ['required', 'integer', 'min:1', Rule::exists('cuentas_contables', 'id')->where(fn ($query) => $query->where('empresa_id', $empresa->getKey())->where('activo', true))],
            'cuenta_haber_id' => ['required', 'integer', 'min:1', Rule::exists('cuentas_contables', 'id')->where(fn ($query) => $query->where('empresa_id', $empresa->getKey())->where('activo', true))],
            'estado_revision' => ['prohibited'], 'estado' => ['prohibited'], 'activa' => ['prohibited'],
            'activar' => ['prohibited'], 'publicar' => ['prohibited'], 'contabilizar' => ['prohibited'], 'generar_voucher' => ['prohibited'],
        ]);

        if ((int) $datos['cuenta_debe_id'] === (int) $datos['cuenta_haber_id']) {
            throw ValidationException::withMessages(['cuenta_haber_id' => 'Las cuentas del debe y haber deben ser distintas.']);
        }

        return $datos;
    }

    private function representarRegla(ReglaIntegracionContablePreliminar $regla): array
    {
        return [
            'id' => (int) $regla->getKey(), 'codigo' => $regla->codigo, 'nombre' => $regla->nombre,
            'descripcion' => $regla->descripcion, 'modulo_origen' => $regla->modulo_origen,
            'evento_origen' => $regla->evento_origen,
            'cuenta_debe' => ['id' => (int) $regla->cuentaDebe->getKey(), 'codigo' => $regla->cuentaDebe->codigo, 'nombre' => $regla->cuentaDebe->nombre, 'activo' => (bool) $regla->cuentaDebe->activo],
            'cuenta_haber' => ['id' => (int) $regla->cuentaHaber->getKey(), 'codigo' => $regla->cuentaHaber->codigo, 'nombre' => $regla->cuentaHaber->nombre, 'activo' => (bool) $regla->cuentaHaber->activo],
            'estado_revision' => $regla->estado_revision, 'activada' => false, 'creada_en' => $regla->created_at?->toISOString(),
            'actualizada_en' => $regla->updated_at?->toISOString(),
        ];
    }

    public function crearBorrador(Request $request, string $periodo): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.borrador.crear');
        $datos = $this->validarBorrador($request);
        $resultado = $this->contabilidad->crearBorrador($this->empresaActual($request), $this->usuarioActual($request), (int) $periodo, $datos);

        return response()->json([
            'message' => $resultado['repetida'] ? 'El borrador ya habia sido registrado.' : 'Comprobante guardado como borrador preliminar.',
            'repetida' => $resultado['repetida'], 'comprobante_contable_borrador' => $this->representar($resultado['comprobante']),
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function mostrarBorrador(Request $request, string $comprobante): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.ver');

        return response()->json(['comprobante_contable_borrador' => $this->representar($this->contabilidad->buscarBorrador($this->empresaActual($request), (int) $comprobante))]);
    }

    public function actualizarBorrador(Request $request, string $comprobante): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.borrador.editar');
        $datos = $this->validarBorrador($request, false);

        return response()->json(['message' => 'Borrador actualizado; no se ha contabilizado.', 'comprobante_contable_borrador' => $this->representar($this->contabilidad->actualizarBorrador($this->empresaActual($request), (int) $comprobante, $datos))]);
    }

    public function cancelarBorrador(Request $request, string $comprobante): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.borrador.cancelar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'publicar' => ['prohibited'],
            'contabilizar' => ['prohibited'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'max:100'],
        ]);
        $resultado = $this->contabilidad->cancelarBorrador(
            $this->empresaActual($request),
            $this->usuarioActual($request),
            (int) $comprobante,
            $datos['motivo'],
            $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => $resultado['repetida'] ? 'La cancelación del borrador ya había sido registrada.' : 'Borrador cancelado con auditoría; no se ha contabilizado.',
            'repetida' => $resultado['repetida'],
            'comprobante_contable_borrador' => $this->representar($resultado['comprobante']),
        ]);
    }

    private function validarBorrador(Request $request, bool $crear = true): array
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'periodo_contable_id' => ['prohibited'], 'estado' => ['prohibited'],
            'contabilizar' => ['prohibited'], 'publicar' => ['prohibited'], 'fecha' => ['required', 'date_format:Y-m-d'],
            'codigo_moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'], 'glosa' => ['required', 'string', 'min:3', 'max:2000'],
            'clave_idempotencia' => [$crear ? 'required' : 'prohibited', 'string', 'max:100'],
            'lineas' => ['required', 'array', 'min:2', 'max:100'],
            'lineas.*' => ['required', 'array:cuenta_contable_id,centro_costo_id,glosa,debe,haber'],
            'lineas.*.cuenta_contable_id' => ['required', 'integer', 'min:1'],
            'lineas.*.centro_costo_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'lineas.*.glosa' => ['sometimes', 'nullable', 'string', 'max:255'],
            'lineas.*.debe' => ['required', 'string', 'regex:/^\d{1,14}(?:\.\d{1,2})?$/'],
            'lineas.*.haber' => ['required', 'string', 'regex:/^\d{1,14}(?:\.\d{1,2})?$/'],
        ]);

        $erroresLineas = [];
        foreach ($datos['lineas'] as $indice => $linea) {
            $debe = BigDecimal::of($linea['debe']);
            $haber = BigDecimal::of($linea['haber']);
            if (($debe->isGreaterThan('0') && $haber->isGreaterThan('0')) || (! $debe->isGreaterThan('0') && ! $haber->isGreaterThan('0'))) {
                $erroresLineas["lineas.$indice"] = 'Cada linea preliminar debe tener debe o haber positivo, nunca ambos ni ninguno.';
            }
        }
        if ($erroresLineas !== []) {
            throw ValidationException::withMessages($erroresLineas);
        }

        if (collect($datos['lineas'])->contains(static fn (array $linea): bool => isset($linea['centro_costo_id']))) {
            $this->authorize('contabilidad.centros_costo.ver');
        }

        return $datos;
    }

    private function representar(ComprobanteContableBorrador $comprobante): array
    {
        $debe = BigDecimal::zero()->toScale(2);
        $haber = BigDecimal::zero()->toScale(2);
        $lineas = $comprobante->lineas->map(function ($linea) use (&$debe, &$haber): array {
            $debe = $debe->plus((string) $linea->debe);
            $haber = $haber->plus((string) $linea->haber);

            return [
                'id' => (int) $linea->getKey(), 'numero_linea' => (int) $linea->numero_linea,
                'cuenta_contable_id' => (int) $linea->cuenta_contable_id,
                'cuenta' => ['codigo' => $linea->cuenta?->codigo, 'nombre' => $linea->cuenta?->nombre],
                'centro_costo_id' => $linea->centro_costo_id === null ? null : (int) $linea->centro_costo_id,
                'centro_costo' => $linea->centro_costo_id === null ? null : [
                    'codigo' => $linea->centro_costo_codigo,
                    'nombre' => $linea->centro_costo_nombre,
                ],
                'glosa' => $linea->glosa, 'debe' => (string) $linea->debe, 'haber' => (string) $linea->haber,
            ];
        })->values()->all();
        $descuadre = $debe->minus($haber);

        $cancelacion = $comprobante->relationLoaded('cancelacion') ? $comprobante->cancelacion : null;

        return [
            'id' => (int) $comprobante->getKey(), 'periodo_contable_id' => (int) $comprobante->periodo_contable_id,
            'periodo' => ['anio' => $comprobante->periodo?->anio, 'mes' => $comprobante->periodo?->mes, 'estado' => $comprobante->periodo?->estado],
            'fecha' => (string) $comprobante->fecha, 'codigo_moneda' => $comprobante->codigo_moneda,
            'glosa' => $comprobante->glosa, 'estado' => $comprobante->estado,
            'total_debe' => $debe->__toString(), 'total_haber' => $haber->__toString(),
            'descuadre' => $descuadre->abs()->__toString(), 'cuadrado' => $descuadre->isZero(), 'lineas' => $lineas,
            'cancelacion' => $cancelacion === null ? null : $this->representarCancelacion($cancelacion),
            'alcance' => 'Borrador contable no publicado. No altera saldos, inventario, obligaciones ni contabilidad definitiva.',
        ];
    }

    private function representarCancelacion(CancelacionComprobanteContableBorrador $cancelacion): array
    {
        return [
            'id' => (int) $cancelacion->getKey(),
            'motivo' => $cancelacion->motivo,
            'creado_at' => $cancelacion->created_at?->toISOString(),
            'usuario' => $cancelacion->relationLoaded('usuario') && $cancelacion->usuario !== null
                ? ['id' => (int) $cancelacion->usuario->getKey(), 'nombre' => $cancelacion->usuario->name]
                : null,
        ];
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
