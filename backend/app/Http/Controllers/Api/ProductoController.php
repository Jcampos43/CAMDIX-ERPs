<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\TrasladoInventario;
use App\Services\CalculoTotalesVentaService;
use App\Support\CsvSeguro;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('productos.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'tipo' => ['sometimes', Rule::in(['producto', 'servicio'])],
            'activo' => ['sometimes', 'boolean'],
            'controla_existencias' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $this->consultaFiltrada($this->empresaDelContexto($request), $filtros)
            ->with(['categoria', 'unidadMedida'])
            ->orderBy('nombre')
            ->orderBy('id');

        return response()->json(['productos' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('productos.ver');
        $this->authorize('reportes.exportar');
        $request->headers->set('Accept', 'application/json');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'tipo' => ['sometimes', Rule::in(['producto', 'servicio'])],
            'activo' => ['sometimes', 'boolean'],
            'controla_existencias' => ['sometimes', 'boolean'],
        ]);
        $consulta = $this->consultaFiltrada($this->empresaDelContexto($request), $filtros)
            ->with([
                'categoria:id,empresa_id,nombre',
                'unidadMedida:id,empresa_id,codigo,descripcion,simbolo',
            ]);

        return response()->streamDownload(static function () use ($consulta): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'producto_id', 'codigo_interno', 'codigo_barras', 'nombre', 'descripcion', 'tipo',
                'categoria', 'unidad_codigo', 'unidad_descripcion', 'unidad_simbolo', 'precio_venta',
                'peso_unitario_kg', 'volumen_unitario_m3',
                'afectacion_tributaria_configurada',
                'controla_existencias', 'controla_lotes', 'controla_vencimientos', 'controla_series', 'activo',
            ]);

            foreach ($consulta->select([
                'id', 'categoria_id', 'unidad_medida_id', 'codigo', 'codigo_barras', 'nombre', 'descripcion',
                'tipo', 'precio_venta', 'tipo_afectacion_tributaria', 'controla_existencias', 'controla_lotes', 'controla_vencimientos',
                'controla_series', 'activo', 'peso_unitario_kg', 'volumen_unitario_m3',
            ])->lazyById(250) as $producto) {
                fputcsv($salida, [
                    $producto->id,
                    CsvSeguro::texto($producto->codigo),
                    CsvSeguro::texto($producto->codigo_barras ?? ''),
                    CsvSeguro::texto($producto->nombre),
                    CsvSeguro::texto($producto->descripcion ?? ''),
                    CsvSeguro::texto($producto->tipo),
                    CsvSeguro::texto($producto->categoria?->nombre ?? ''),
                    CsvSeguro::texto($producto->unidadMedida?->codigo ?? ''),
                    CsvSeguro::texto($producto->unidadMedida?->descripcion ?? ''),
                    CsvSeguro::texto($producto->unidadMedida?->simbolo ?? ''),
                    CsvSeguro::texto($producto->precio_venta),
                    CsvSeguro::texto($producto->peso_unitario_kg ?? ''),
                    CsvSeguro::texto($producto->volumen_unitario_m3 ?? ''),
                    CsvSeguro::texto($producto->tipo_afectacion_tributaria ?? ''),
                    $producto->controla_existencias ? 'si' : 'no',
                    $producto->controla_lotes ? 'si' : 'no',
                    $producto->controla_vencimientos ? 'si' : 'no',
                    $producto->controla_series ? 'si' : 'no',
                    $producto->activo ? 'activo' : 'inactivo',
                ]);
            }

            fclose($salida);
        }, 'catalogo_productos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, CalculoTotalesVentaService $calculoTotales): JsonResponse
    {
        $this->authorize('productos.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglas($request, $empresa));
        $datos['activo'] ??= true;
        $datos['controla_existencias'] ??= $datos['tipo'] === 'producto';
        $datos['controla_lotes'] ??= false;
        $datos['controla_vencimientos'] ??= false;
        $datos['controla_series'] ??= false;
        $this->validarConfiguracionTrazabilidad($datos);
        $this->validarMedicionesFisicas($datos);

        try {
            $producto = DB::transaction(function () use ($empresa, $datos, $calculoTotales): Producto {
                $empresaBloqueada = $this->bloquearEmpresa($empresa);
                $calculoTotales->resolverAfectacion(
                    $empresaBloqueada,
                    $datos['tipo_afectacion_tributaria'] ?? null,
                    'tipo_afectacion_tributaria',
                );

                return $empresaBloqueada->productos()->create($datos);
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->errorDocumentoDuplicado($request);
        }

        return response()->json([
            'message' => 'Producto o servicio registrado correctamente.',
            'producto' => $producto->load(['categoria', 'unidadMedida']),
        ], 201);
    }

    public function show(Request $request, string $producto): JsonResponse
    {
        $this->authorize('productos.ver');

        return response()->json([
            'producto' => $this->productoDeEmpresa($request, $producto)->load(['categoria', 'unidadMedida']),
        ]);
    }

    public function update(Request $request, string $producto, CalculoTotalesVentaService $calculoTotales): JsonResponse
    {
        $this->authorize('productos.editar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->productos()->whereKey($producto)->firstOrFail();
        $datos = $request->validate($this->reglas($request, $empresa, $actual));

        if ($actual->activo && array_key_exists('activo', $datos) && ! $datos['activo']) {
            $this->authorize('productos.archivar');
        }

        if (isset($datos['tipo']) && $datos['tipo'] !== $actual->tipo && ! array_key_exists('controla_existencias', $datos)) {
            $datos['controla_existencias'] = $datos['tipo'] === 'producto';
        }

        try {
            $registro = DB::transaction(function () use ($empresa, $producto, $datos, $calculoTotales): Producto {
                $empresaBloqueada = $this->bloquearEmpresa($empresa);
                $registro = $empresaBloqueada->productos()->whereKey($producto)->lockForUpdate()->firstOrFail();
                if (array_key_exists('tipo_afectacion_tributaria', $datos)) {
                    $calculoTotales->resolverAfectacion(
                        $empresaBloqueada,
                        $datos['tipo_afectacion_tributaria'],
                        'tipo_afectacion_tributaria',
                    );
                }
                $tipoFinal = $datos['tipo'] ?? $registro->tipo;
                $activoFinal = $datos['activo'] ?? $registro->activo;
                $controlExistenciasFinal = $datos['controla_existencias'] ?? $registro->controla_existencias;
                $controlLotesFinal = $datos['controla_lotes'] ?? $registro->controla_lotes;
                $controlVencimientosFinal = $datos['controla_vencimientos'] ?? $registro->controla_vencimientos;
                $controlSeriesFinal = $datos['controla_series'] ?? $registro->controla_series;

                $hayTrasladosPendientes = $this->tieneTrasladosPendientes($empresaBloqueada, $registro);
                if ($hayTrasladosPendientes && (
                    $tipoFinal !== $registro->tipo
                    || (bool) $activoFinal !== (bool) $registro->activo
                    || (bool) $controlExistenciasFinal !== (bool) $registro->controla_existencias
                    || (bool) $controlLotesFinal !== (bool) $registro->controla_lotes
                    || (bool) $controlVencimientosFinal !== (bool) $registro->controla_vencimientos
                    || (bool) $controlSeriesFinal !== (bool) $registro->controla_series
                )) {
                    abort(409, 'Resuelva los traslados en tránsito del producto antes de cambiar su estado o configuración de inventario.');
                }

                $this->validarConfiguracionTrazabilidad([
                    'tipo' => $tipoFinal,
                    'controla_existencias' => $controlExistenciasFinal,
                    'controla_lotes' => $controlLotesFinal,
                    'controla_vencimientos' => $controlVencimientosFinal,
                    'controla_series' => $controlSeriesFinal,
                ]);
                $this->validarMedicionesFisicas([
                    'tipo' => $tipoFinal,
                    'peso_unitario_kg' => array_key_exists('peso_unitario_kg', $datos) ? $datos['peso_unitario_kg'] : $registro->peso_unitario_kg,
                    'volumen_unitario_m3' => array_key_exists('volumen_unitario_m3', $datos) ? $datos['volumen_unitario_m3'] : $registro->volumen_unitario_m3,
                ]);

                if ($tipoFinal !== 'producto' || ! $activoFinal || ! $controlExistenciasFinal) {
                    $this->validarProductoSinStockNiAjustesPendientes($empresaBloqueada, $registro);
                }

                $seguimientoCambio = $controlLotesFinal !== $registro->controla_lotes
                    || $controlVencimientosFinal !== $registro->controla_vencimientos
                    || $controlSeriesFinal !== $registro->controla_series;

                if ($seguimientoCambio) {
                    $tieneSaldo = $empresaBloqueada->existenciasAlmacen()
                        ->where('producto_id', $registro->getKey())
                        ->where('cantidad', '>', 0)
                        ->exists();

                    if ($tieneSaldo) {
                        abort(409, 'No se puede activar o retirar trazabilidad con saldo histórico. Registre primero una transición física conciliada y autorizada.');
                    }

                    if ((! $controlLotesFinal && $empresaBloqueada->lotesInventario()->where('producto_id', $registro->getKey())->exists())
                        || (! $controlSeriesFinal && $empresaBloqueada->seriesInventario()->where('producto_id', $registro->getKey())->exists())) {
                        abort(409, 'No se puede retirar una modalidad de trazabilidad que ya tiene historial.');
                    }
                }

                $registro->fill($datos);
                $registro->save();

                return $registro->load(['categoria', 'unidadMedida']);
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->errorDocumentoDuplicado($request);
        }

        return response()->json(['message' => 'Producto o servicio actualizado correctamente.', 'producto' => $registro]);
    }

    public function destroy(Request $request, string $producto): JsonResponse
    {
        $this->authorize('productos.eliminar');
        $empresa = $this->empresaDelContexto($request);

        DB::transaction(function () use ($empresa, $producto): void {
            $empresaBloqueada = $this->bloquearEmpresa($empresa);
            $registro = $empresaBloqueada->productos()->whereKey($producto)->lockForUpdate()->firstOrFail();
            $this->validarProductoSinStockNiAjustesPendientes($empresaBloqueada, $registro);
            $registro->delete();
        });

        return response()->json(['message' => 'Producto o servicio eliminado lógicamente.']);
    }

    /** @param array<string, mixed> $filtros */
    private function consultaFiltrada(Empresa $empresa, array $filtros): HasMany
    {
        $consulta = $empresa->productos();

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('codigo', 'like', '%'.$termino.'%')
                    ->orWhere('codigo_barras', 'like', '%'.$termino.'%')
                    ->orWhere('nombre', 'like', '%'.$termino.'%');
            });
        }

        foreach (['tipo', 'activo', 'controla_existencias'] as $filtro) {
            if (array_key_exists($filtro, $filtros)) {
                $consulta->where($filtro, $filtros[$filtro]);
            }
        }

        return $consulta;
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function productoDeEmpresa(Request $request, string $id): Producto
    {
        return $this->empresaDelContexto($request)->productos()->whereKey($id)->firstOrFail();
    }

    private function bloquearEmpresa(Empresa $empresa): Empresa
    {
        $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite cambios de inventario.');

        return $empresaBloqueada;
    }

    private function validarProductoSinStockNiAjustesPendientes(Empresa $empresa, Producto $producto): void
    {
        $tieneSaldo = $empresa->existenciasAlmacen()
            ->where('producto_id', $producto->getKey())
            ->where('cantidad', '>', 0)
            ->exists();
        $tieneAjustesPendientes = $empresa->ajustesInventario()
            ->where('producto_id', $producto->getKey())
            ->where('estado', 'pendiente')
            ->exists();
        $tieneTrasladosPendientes = $this->tieneTrasladosPendientes($empresa, $producto);

        if ($tieneSaldo || $tieneAjustesPendientes || $tieneTrasladosPendientes) {
            abort(409, 'No se puede desactivar, retirar o quitar el control de existencias mientras haya stock, conteos o traslados pendientes.');
        }
    }

    private function tieneTrasladosPendientes(Empresa $empresa, Producto $producto): bool
    {
        if (! Schema::hasTable('traslados_inventario')) {
            return false;
        }

        return $empresa->trasladosInventario()
            ->where('producto_id', $producto->getKey())
            ->whereIn('estado', [TrasladoInventario::ESTADO_EN_TRANSITO, TrasladoInventario::ESTADO_RECIBIDO_PARCIAL])
            ->whereColumn('cantidad_recibida', '<', 'cantidad_enviada')
            ->exists();
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Request $request, Empresa $empresa, ?Producto $actual = null): array
    {
        $codigoUnico = Rule::unique('productos', 'codigo')->where('empresa_id', $empresa->getKey());
        $barrasUnico = Rule::unique('productos', 'codigo_barras')->where('empresa_id', $empresa->getKey());

        if ($actual !== null) {
            $codigoUnico->ignore($actual->getKey());
            $barrasUnico->ignore($actual->getKey());
        }

        $reglas = [
            'empresa_id' => ['prohibited'],
            'categoria_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('categorias_productos', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('activo', true),
            ],
            'unidad_medida_id' => [
                $actual === null ? 'required' : 'sometimes', 'required', 'integer',
                Rule::exists('unidades_medida', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('activo', true),
            ],
            'codigo' => [$actual === null ? 'required' : 'sometimes', 'required', 'string', 'max:50', $codigoUnico],
            'codigo_barras' => ['sometimes', 'nullable', 'string', 'max:64'],
            'codigo_catalogo_sunat' => ['sometimes', 'nullable', 'string', 'max:30'],
            'nombre' => [$actual === null ? 'required' : 'sometimes', 'required', 'string', 'max:200'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'tipo' => [$actual === null ? 'required' : 'sometimes', 'required', Rule::in(['producto', 'servicio'])],
            'precio_venta' => [$actual === null ? 'required' : 'sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'precio_compra_referencial' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'peso_unitario_kg' => ['sometimes', 'nullable', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'volumen_unitario_m3' => ['sometimes', 'nullable', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'tipo_afectacion_tributaria' => ['sometimes', 'nullable', 'string', 'max:10'],
            'controla_existencias' => ['sometimes', 'boolean'],
            'controla_lotes' => ['sometimes', 'boolean'],
            'controla_vencimientos' => ['sometimes', 'boolean'],
            'controla_series' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ];

        if ($request->filled('codigo_barras')) {
            $reglas['codigo_barras'][] = $barrasUnico;
        }

        return $reglas;
    }

    /** @param array<string, mixed> $datos */
    private function validarConfiguracionTrazabilidad(array $datos): void
    {
        $tipo = $datos['tipo'] ?? 'producto';
        $controlaExistencias = (bool) ($datos['controla_existencias'] ?? false);
        $controlaLotes = (bool) ($datos['controla_lotes'] ?? false);
        $controlaVencimientos = (bool) ($datos['controla_vencimientos'] ?? false);
        $controlaSeries = (bool) ($datos['controla_series'] ?? false);

        if (($controlaLotes || $controlaVencimientos || $controlaSeries)
            && ($tipo !== 'producto' || ! $controlaExistencias)) {
            throw ValidationException::withMessages([
                'controla_existencias' => 'Lotes, vencimientos y series requieren un producto con control de existencias activo.',
            ]);
        }

        if ($controlaVencimientos && ! $controlaLotes) {
            throw ValidationException::withMessages([
                'controla_vencimientos' => 'El control de vencimientos requiere control de lotes.',
            ]);
        }

        if ($controlaLotes && $controlaSeries) {
            throw ValidationException::withMessages([
                'controla_series' => 'Elige una sola modalidad de trazabilidad: lotes o números de serie.',
            ]);
        }
    }

    /** @param array<string, mixed> $datos */
    private function validarMedicionesFisicas(array $datos): void
    {
        if (($datos['tipo'] ?? 'producto') !== 'servicio') {
            return;
        }

        $errores = [];
        foreach (['peso_unitario_kg', 'volumen_unitario_m3'] as $campo) {
            if (($datos[$campo] ?? null) !== null) {
                $errores[$campo] = 'Esta medición física solo se registra en productos, no en servicios.';
            }
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function errorDocumentoDuplicado(Request $request): ValidationException
    {
        $campo = $request->filled('codigo_barras') ? 'codigo_barras' : 'codigo';

        return ValidationException::withMessages([
            $campo => 'El código ya está registrado en esta empresa.',
        ]);
    }
}
