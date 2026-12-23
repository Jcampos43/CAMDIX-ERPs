<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ComprobanteContableBorrador;
use App\Models\Empresa;
use App\Models\PeriodoContable;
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
        ]);

        return response()->json(['cuentas_contables' => $this->contabilidad->cuentas($this->empresaActual($request), (bool) ($filtros['incluir_inactivas'] ?? false))]);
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

    private function validarBorrador(Request $request, bool $crear = true): array
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'periodo_contable_id' => ['prohibited'], 'estado' => ['prohibited'],
            'contabilizar' => ['prohibited'], 'publicar' => ['prohibited'], 'fecha' => ['required', 'date_format:Y-m-d'],
            'codigo_moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'], 'glosa' => ['required', 'string', 'min:3', 'max:2000'],
            'clave_idempotencia' => [$crear ? 'required' : 'prohibited', 'string', 'max:100'],
            'lineas' => ['required', 'array', 'min:2', 'max:100'],
            'lineas.*' => ['required', 'array:cuenta_contable_id,glosa,debe,haber'],
            'lineas.*.cuenta_contable_id' => ['required', 'integer', 'min:1'],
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
                'glosa' => $linea->glosa, 'debe' => (string) $linea->debe, 'haber' => (string) $linea->haber,
            ];
        })->values()->all();
        $descuadre = $debe->minus($haber);

        return [
            'id' => (int) $comprobante->getKey(), 'periodo_contable_id' => (int) $comprobante->periodo_contable_id,
            'periodo' => ['anio' => $comprobante->periodo?->anio, 'mes' => $comprobante->periodo?->mes, 'estado' => $comprobante->periodo?->estado],
            'fecha' => (string) $comprobante->fecha, 'codigo_moneda' => $comprobante->codigo_moneda,
            'glosa' => $comprobante->glosa, 'estado' => $comprobante->estado,
            'total_debe' => $debe->__toString(), 'total_haber' => $haber->__toString(),
            'descuadre' => $descuadre->abs()->__toString(), 'cuadrado' => $descuadre->isZero(), 'lineas' => $lineas,
            'alcance' => 'Borrador contable no publicado. No altera saldos, inventario, obligaciones ni contabilidad definitiva.',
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
