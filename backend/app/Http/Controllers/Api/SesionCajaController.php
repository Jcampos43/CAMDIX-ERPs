<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\SesionCaja;
use App\Services\SesionCajaService;
use App\Support\CsvSeguro;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SesionCajaController extends Controller
{
    public function __construct(private readonly SesionCajaService $sesiones) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('caja.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'caja_id' => ['sometimes', 'integer', 'min:1'],
            'estado' => ['sometimes', 'in:abierta,cerrada'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->sesionesCaja()
            ->with(['caja', 'usuarioApertura', 'usuarioCierre'])
            ->orderByDesc('abierta_at')
            ->orderByDesc('id');
        foreach (['caja_id', 'estado'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['desde'])) {
            $inicioUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde'], $empresa->zona_horaria)
                ->utc()
                ->format('Y-m-d H:i:s');
            $consulta->where('abierta_at', '>=', $inicioUtc);
        }
        if (isset($filtros['hasta'])) {
            $finExclusivoUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'], $empresa->zona_horaria)
                ->addDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $consulta->where('abierta_at', '<', $finExclusivoUtc);
        }

        $sesiones = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $esperados = $this->sesiones->calcularImportesEsperadosActuales($empresa, $sesiones->getCollection());
        $sesiones->getCollection()->each(function (SesionCaja $sesion) use ($esperados): void {
            $sesion->setAttribute(
                'importe_esperado_cierre_actual',
                $esperados[$sesion->getKey()]['importe_esperado_cierre_actual'] ?? null,
            );
        });

        return response()->json(['sesiones_caja' => $sesiones]);
    }

    public function movimientos(Request $request, string $sesion): JsonResponse
    {
        $this->authorize('caja.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $empresa = $this->empresaDelContexto($request);
        $sesionCaja = $this->sesionDeEmpresa($empresa, $sesion);

        // El ID inmutable conserva el orden de registro aunque la fecha operativa sea retroactiva.
        $movimientos = $empresa->movimientosTesoreria()
            ->where('caja_id', $sesionCaja->caja_id)
            ->where('sesion_caja_id', $sesionCaja->getKey())
            ->select([
                'id', 'fecha', 'tipo', 'sentido', 'moneda', 'importe',
                'tipo_cambio', 'importe_moneda_base', 'descripcion',
            ])
            ->orderBy('id')
            ->paginate($filtros['por_pagina'] ?? 25);

        return response()->json(['movimientos_tesoreria' => $movimientos]);
    }

    public function exportarMovimientos(Request $request, string $sesion): StreamedResponse
    {
        $this->authorize('caja.ver');
        $this->authorize('reportes.exportar');
        $request->validate([
            'empresa_id' => ['prohibited'],
            'page' => ['prohibited'],
            'por_pagina' => ['prohibited'],
        ]);
        $empresa = $this->empresaDelContexto($request);
        $sesionCaja = $this->sesionDeEmpresa($empresa, $sesion);

        // Mantener el mismo orden de registro que el detalle paginado.
        $consulta = $empresa->movimientosTesoreria()
            ->where('caja_id', $sesionCaja->caja_id)
            ->where('sesion_caja_id', $sesionCaja->getKey())
            ->select([
                'fecha', 'tipo', 'sentido', 'moneda', 'importe',
                'tipo_cambio', 'importe_moneda_base', 'descripcion',
            ])
            ->orderBy('id');

        return response()->streamDownload(function () use ($consulta): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'fecha', 'tipo', 'sentido', 'moneda', 'importe',
                'tipo_cambio', 'importe_moneda_base', 'descripcion',
            ], ',', '"', '');

            $consulta->chunk(500, function ($filas) use ($salida): void {
                foreach ($filas as $fila) {
                    fputcsv($salida, [
                        CsvSeguro::texto($fila->fecha),
                        CsvSeguro::texto($fila->tipo),
                        CsvSeguro::texto($fila->sentido),
                        CsvSeguro::texto($fila->moneda),
                        $fila->importe,
                        $fila->tipo_cambio,
                        $fila->importe_moneda_base,
                        CsvSeguro::texto($fila->descripcion ?? ''),
                    ], ',', '"', '');
                }
            });

            fclose($salida);
        }, 'movimientos-sesion-caja_'.$sesionCaja->getKey().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function abrir(Request $request, string $caja): JsonResponse
    {
        $this->authorize('caja.abrir');
        $request->validate(['empresa_id' => ['prohibited'], 'caja_id' => ['prohibited']]);
        $sesion = $this->sesiones->abrir($this->empresaDelContexto($request), $request->user(), [
            ...$request->all(),
            'caja_id' => $caja,
        ]);

        return response()->json(['message' => 'Sesión de caja abierta.', 'sesion_caja' => $sesion], 201);
    }

    public function cerrar(Request $request, string $sesion): JsonResponse
    {
        $this->authorize('caja.cerrar');
        $sesionCaja = $this->sesiones->cerrar($this->empresaDelContexto($request), $request->user(), (int) $sesion, $request->all());

        return response()->json(['message' => 'Sesión de caja cerrada y conciliada.', 'sesion_caja' => $sesionCaja]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function sesionDeEmpresa(Empresa $empresa, string $id): SesionCaja
    {
        return $empresa->sesionesCaja()->whereKey($id)->firstOrFail();
    }
}
