<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ContabilidadPreliminarService;
use App\Services\PresentacionFinancieraPreliminarService;
use App\Support\CsvSeguro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PresentacionFinancieraPreliminarController extends Controller
{
    public function __construct(private readonly PresentacionFinancieraPreliminarService $servicio) {}

    public function mostrar(Request $request): JsonResponse
    {
        $this->autorizarGestionOCatalogoCuentas($request);
        $request->validate(['empresa_id' => ['prohibited']]);
        $presentacion = $this->servicio->vigente($this->empresaActual($request));

        return response()->json([
            'presentacion_financiera_preliminar' => $presentacion === null ? null : [
                'id' => (int) $presentacion->getKey(),
                'version' => (int) $presentacion->version,
                'configuracion' => $presentacion->configuracion,
                'hash_configuracion' => $presentacion->hash_configuracion,
                'creada_en' => $presentacion->created_at?->toISOString(),
                'alcance' => 'Configuración empresarial explícita para agrupar borradores. No es un plan contable validado ni una presentación financiera oficial.',
            ],
            'oficial' => false,
        ]);
    }

    public function buscarCuentas(Request $request, ContabilidadPreliminarService $contabilidad): JsonResponse
    {
        $this->autorizarGestionOCatalogoCuentas($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'incluir_inactivas' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
            'buscar' => ['sometimes', 'string', 'max:100'],
        ]);

        return response()->json(['cuentas_contables' => $contabilidad->cuentas(
            $this->empresaActual($request),
            (bool) ($filtros['incluir_inactivas'] ?? false),
            (int) ($filtros['por_pagina'] ?? 25),
            $filtros['buscar'] ?? null,
        )]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.cuentas.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'aprobada' => ['prohibited'],
            'publicar' => ['prohibited'],
            'contabilizar' => ['prohibited'],
            'grupos' => ['required', 'array', 'min:1', 'max:100'],
            'grupos.*' => ['required', 'array:codigo,nombre,descripcion,orden,cuenta_ids'],
            'grupos.*.codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'distinct:ignore_case'],
            'grupos.*.nombre' => ['required', 'string', 'max:160'],
            'grupos.*.descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'grupos.*.orden' => ['required', 'integer', 'between:0,10000'],
            'grupos.*.cuenta_ids' => ['required', 'array', 'min:1', 'max:500'],
            'grupos.*.cuenta_ids.*' => ['required', 'integer', 'min:1'],
            'clave_idempotencia' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
        ]);
        $cuentasAsignadas = [];
        $codigosGrupo = [];
        foreach ($datos['grupos'] as $indice => $grupo) {
            if (trim($grupo['codigo']) === '' || trim($grupo['nombre']) === '') {
                throw ValidationException::withMessages(["grupos.$indice" => 'El código y el nombre de la sección son obligatorios.']);
            }
            $codigoNormalizado = strtoupper(trim($grupo['codigo']));
            if (in_array($codigoNormalizado, $codigosGrupo, true)) {
                throw ValidationException::withMessages(["grupos.$indice.codigo" => 'El código de sección debe ser único dentro de la versión.']);
            }
            $codigosGrupo[] = $codigoNormalizado;
            foreach ($grupo['cuenta_ids'] as $cuentaId) {
                $cuentasAsignadas[] = (int) $cuentaId;
            }
        }
        if (count($cuentasAsignadas) > 500) {
            throw ValidationException::withMessages(['grupos' => 'Una presentación no puede mapear más de 500 cuentas.']);
        }
        if (count($cuentasAsignadas) !== count(array_unique($cuentasAsignadas))) {
            throw ValidationException::withMessages(['grupos' => 'Cada cuenta solo puede pertenecer a una sección de esta versión.']);
        }

        $resultado = $this->servicio->crearVersion(
            $this->empresaActual($request),
            $this->usuarioActual($request),
            ['grupos' => $datos['grupos'], 'clave_idempotencia' => $datos['clave_idempotencia']],
        );
        $presentacion = $resultado['presentacion'];

        return response()->json([
            'message' => $resultado['repetida'] ? 'La configuración ya estaba guardada.' : 'Nueva versión preliminar guardada.',
            'repetida' => $resultado['repetida'],
            'presentacion_financiera_preliminar' => [
                'id' => (int) $presentacion->getKey(),
                'version' => (int) $presentacion->version,
                'configuracion' => $presentacion->configuracion,
                'hash_configuracion' => $presentacion->hash_configuracion,
                'oficial' => false,
                'publicable' => false,
            ],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function simular(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.comprobantes.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'periodo_contable_id' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json([
            'presentacion_financiera_preliminar' => $this->servicio->simular(
                $this->empresaActual($request),
                (int) $datos['periodo_contable_id'],
            ),
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('contabilidad.comprobantes.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'periodo_contable_id' => ['required', 'integer', 'min:1'],
        ]);
        $reporte = $this->servicio->simular($this->empresaActual($request), (int) $datos['periodo_contable_id']);

        return response()->streamDownload(static function () use ($reporte): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['periodo', 'estado_periodo', 'moneda', 'tipo_fila', 'codigo_seccion', 'seccion', 'codigo_cuenta', 'cuenta', 'debe_bruto', 'haber_bruto', 'oficial']);
            $periodo = sprintf('%04d-%02d', $reporte['periodo']['anio'], $reporte['periodo']['mes']);
            foreach ($reporte['monedas'] as $moneda) {
                $camposBase = [$periodo, CsvSeguro::texto($reporte['periodo']['estado']), CsvSeguro::texto($moneda['codigo_moneda'])];
                foreach ($moneda['secciones'] as $seccion) {
                    foreach ($seccion['cuentas'] as $cuenta) {
                        fputcsv($salida, [...$camposBase, 'cuenta', CsvSeguro::texto($seccion['codigo']), CsvSeguro::texto($seccion['nombre']), CsvSeguro::texto($cuenta['codigo']), CsvSeguro::texto($cuenta['nombre']), $cuenta['debe'], $cuenta['haber'], 'no']);
                    }
                    fputcsv($salida, [...$camposBase, 'subtotal_seccion', CsvSeguro::texto($seccion['codigo']), CsvSeguro::texto($seccion['nombre']), '', '', $seccion['total_debe'], $seccion['total_haber'], 'no']);
                }
                foreach ($moneda['sin_clasificar'] as $cuenta) {
                    fputcsv($salida, [...$camposBase, 'sin_clasificar', 'SIN_CLASIFICAR', 'Sin clasificar', CsvSeguro::texto($cuenta['codigo']), CsvSeguro::texto($cuenta['nombre']), $cuenta['debe'], $cuenta['haber'], 'no']);
                }
                fputcsv($salida, [...$camposBase, 'total_moneda', '', '', '', '', $moneda['total_debe'], $moneda['total_haber'], 'no']);
            }
            fclose($salida);
        }, sprintf('presentacion_financiera_preliminar_%04d_%02d.csv', $reporte['periodo']['anio'], $reporte['periodo']['mes']), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function autorizarGestionOCatalogoCuentas(Request $request): void
    {
        abort_unless(
            $request->user()?->can('contabilidad.cuentas.ver') || $request->user()?->can('contabilidad.cuentas.gestionar'),
            403,
        );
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
