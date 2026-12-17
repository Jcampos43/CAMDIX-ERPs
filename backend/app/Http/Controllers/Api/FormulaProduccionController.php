<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\FormulaProduccionComponente;
use App\Models\FormulaProduccionVersion;
use App\Models\Producto;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormulaProduccionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('fabricacion.formulas.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = FormulaProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->with([
                'producto:id,codigo,nombre',
                'versionActual.unidadMedida:id,codigo,descripcion,simbolo',
                'versionActual.componentes.producto:id,codigo,nombre,unidad_medida_id',
            ])
            ->orderBy('nombre')
            ->orderBy('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($query) => $query->where('codigo', 'like', '%'.$termino.'%')
                ->orWhere('nombre', 'like', '%'.$termino.'%'));
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        $formulas = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $formulas->getCollection()->transform(fn (FormulaProduccion $formula): array => $this->representarFormula($formula));

        return response()->json(['formulas' => $formulas]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('fabricacion.formulas.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasCabecera($empresa));
        $versionDatos = $this->validarVersion($request, $empresa);

        try {
            $formula = DB::transaction(function () use ($empresa, $datos, $versionDatos): FormulaProduccion {
                $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
                $producto = $this->resolverProductoActivo($bloqueada, $datos['producto_id']);
                $this->validarRendimientoYComponentes($bloqueada, $producto, $versionDatos);

                $formula = new FormulaProduccion([
                    'codigo' => trim($datos['codigo']),
                    'nombre' => trim($datos['nombre']),
                    'descripcion' => $datos['descripcion'] ?? null,
                    'activo' => true,
                ]);
                $formula->empresa_id = $bloqueada->getKey();
                $formula->producto_id = $producto->getKey();
                $formula->save();

                $this->crearVersion($bloqueada, $formula, 1, $versionDatos);

                return $formula->load([
                    'producto:id,codigo,nombre',
                    'versionActual.unidadMedida:id,codigo,descripcion,simbolo',
                    'versionActual.componentes.producto:id,codigo,nombre,unidad_medida_id',
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El codigo ya existe en esta empresa.']);
        }

        return response()->json([
            'message' => 'Formula y primera version borrador creadas correctamente.',
            'formula' => $this->representarFormula($formula),
        ], 201);
    }

    public function show(Request $request, string $formula): JsonResponse
    {
        $this->authorize('fabricacion.formulas.ver');
        $empresa = $this->empresaDelContexto($request);
        $registro = FormulaProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($formula)
            ->with([
                'producto:id,codigo,nombre',
                'versionActual.unidadMedida:id,codigo,descripcion,simbolo',
                'versionActual.componentes.producto:id,codigo,nombre,unidad_medida_id',
            ])
            ->firstOrFail();

        $versiones = $registro->versiones()
            ->with([
                'unidadMedida:id,codigo,descripcion,simbolo',
                'componentes.producto:id,codigo,nombre,unidad_medida_id',
            ])
            ->get()
            ->map(fn (FormulaProduccionVersion $version): array => $this->representarVersion($version));

        return response()->json([
            'formula' => $this->representarFormula($registro),
            'versiones' => $versiones,
        ]);
    }

    public function storeVersion(Request $request, string $formula): JsonResponse
    {
        $this->authorize('fabricacion.formulas.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $versionDatos = $this->validarVersion($request, $empresa);

        $version = DB::transaction(function () use ($empresa, $formula, $versionDatos): FormulaProduccionVersion {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $registro = FormulaProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($formula)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($registro->activo, 409, 'No se pueden crear versiones de una formula inactiva.');
            $producto = $this->resolverProductoActivo($bloqueada, (int) $registro->producto_id);
            $this->validarRendimientoYComponentes($bloqueada, $producto, $versionDatos);
            $siguienteNumero = ((int) $registro->versiones()->max('numero_version')) + 1;
            abort_if($siguienteNumero > 65535, 409, 'La formula alcanzo el limite tecnico de versiones.');

            return $this->crearVersion($bloqueada, $registro, $siguienteNumero, $versionDatos)
                ->load([
                    'unidadMedida:id,codigo,descripcion,simbolo',
                    'componentes.producto:id,codigo,nombre,unidad_medida_id',
                ]);
        });

        return response()->json([
            'message' => 'Nueva version borrador creada sin modificar las versiones anteriores.',
            'version' => $this->representarVersion($version),
        ], 201);
    }

    public function publicar(Request $request, string $formula, string $version): JsonResponse
    {
        $this->authorize('fabricacion.formulas.gestionar');
        $empresa = $this->empresaDelContexto($request);

        $publicada = DB::transaction(function () use ($empresa, $formula, $version, $request): FormulaProduccionVersion {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $registro = FormulaProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($formula)
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();
            $versionBloqueada = $registro->versiones()
                ->whereKey($version)
                ->lockForUpdate()
                ->firstOrFail();

            if ($versionBloqueada->estado !== FormulaProduccionVersion::ESTADO_BORRADOR) {
                abort(409, 'Solo se pueden publicar versiones que aun esten en borrador.');
            }

            $ultimaVersion = (int) $registro->versiones()->max('numero_version');
            if ((int) $versionBloqueada->numero_version !== $ultimaVersion) {
                abort(409, 'Solo se puede publicar la version mas reciente de la formula.');
            }

            $productoSalida = $this->resolverProductoActivo($bloqueada, (int) $registro->producto_id);
            $this->validarComponentesVigentes($bloqueada, $productoSalida, $versionBloqueada);

            $registro->versiones()
                ->where('estado', FormulaProduccionVersion::ESTADO_PUBLICADA)
                ->update(['estado' => FormulaProduccionVersion::ESTADO_REEMPLAZADA, 'updated_at' => now()]);

            $usuario = $request->user();
            abort_unless($usuario instanceof User, 401);
            $versionBloqueada->forceFill([
                'estado' => FormulaProduccionVersion::ESTADO_PUBLICADA,
                'publicada_at' => now(),
                'publicada_por' => $usuario->getKey(),
            ])->save();

            return $versionBloqueada->load([
                'unidadMedida:id,codigo,descripcion,simbolo',
                'componentes.producto:id,codigo,nombre,unidad_medida_id',
            ]);
        });

        return response()->json([
            'message' => 'Version publicada. La version publicada anterior queda reemplazada y su contenido permanece inmutable.',
            'version' => $this->representarVersion($publicada),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasCabecera(Empresa $empresa): array
    {
        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [
                'required', 'string', 'max:50',
                Rule::unique('formulas_produccion', 'codigo')->where('empresa_id', $empresa->getKey()),
            ],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'producto_id' => [
                'required', 'integer',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('tipo', 'producto')
                    ->where('controla_existencias', true)
                    ->where('activo', true)
                    ->whereNull('deleted_at'),
            ],
            'activo' => ['prohibited'],
        ];
    }

    /** @return array<string, mixed> */
    private function validarVersion(Request $request, Empresa $empresa): array
    {
        return $request->validate([
            'empresa_id' => ['prohibited'],
            'version' => ['required', 'array:rendimiento,unidad_medida_id,observacion,componentes'],
            'version.rendimiento' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'version.unidad_medida_id' => [
                'required', 'integer',
                Rule::exists('unidades_medida', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('activo', true),
            ],
            'version.observacion' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'version.componentes' => ['required', 'array', 'min:1', 'max:100'],
            'version.componentes.*' => ['required', 'array:producto_id,cantidad,merma_porcentaje'],
            'version.componentes.*.producto_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('tipo', 'producto')
                    ->where('controla_existencias', true)
                    ->where('activo', true)
                    ->whereNull('deleted_at'),
            ],
            'version.componentes.*.cantidad' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'version.componentes.*.merma_porcentaje' => ['sometimes', 'numeric', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/'],
        ]);
    }

    /** @param array<string, mixed> $datos */
    private function validarRendimientoYComponentes(Empresa $empresa, Producto $productoSalida, array $datos): void
    {
        if (BigDecimal::of((string) $datos['version']['rendimiento'])->isLessThanOrEqualTo('0')) {
            throw ValidationException::withMessages(['version.rendimiento' => 'El rendimiento debe ser mayor que cero.']);
        }

        if ((string) $datos['version']['unidad_medida_id'] !== (string) $productoSalida->unidad_medida_id) {
            throw ValidationException::withMessages([
                'version.unidad_medida_id' => 'La unidad de rendimiento debe coincidir con la unidad del producto resultado; no se convierten unidades automaticamente.',
            ]);
        }

        foreach ($datos['version']['componentes'] as $indice => $componente) {
            if ((string) $componente['producto_id'] === (string) $productoSalida->getKey()) {
                throw ValidationException::withMessages([
                    "version.componentes.{$indice}.producto_id" => 'El producto resultado no puede ser tambien un componente de su propia formula.',
                ]);
            }

            if (BigDecimal::of((string) $componente['cantidad'])->isLessThanOrEqualTo('0')) {
                throw ValidationException::withMessages([
                    "version.componentes.{$indice}.cantidad" => 'La cantidad del componente debe ser mayor que cero.',
                ]);
            }

            if (isset($componente['merma_porcentaje'])
                && BigDecimal::of((string) $componente['merma_porcentaje'])->isGreaterThan('100')) {
                throw ValidationException::withMessages([
                    "version.componentes.{$indice}.merma_porcentaje" => 'La merma planificada debe estar entre cero y cien por ciento.',
                ]);
            }
        }

        $ids = collect($datos['version']['componentes'])->pluck('producto_id')->unique()->values();
        $productosActivos = $empresa->productos()
            ->whereIn('id', $ids)
            ->where('tipo', 'producto')
            ->where('controla_existencias', true)
            ->where('activo', true)
            ->lockForUpdate()
            ->pluck('id');

        if ($productosActivos->count() !== $ids->count()) {
            throw ValidationException::withMessages(['version.componentes' => 'Todos los componentes deben ser productos inventariables activos de esta empresa.']);
        }
    }

    private function validarComponentesVigentes(Empresa $empresa, Producto $productoSalida, FormulaProduccionVersion $version): void
    {
        $ids = $version->componentes()->pluck('producto_id');
        if ($ids->contains($productoSalida->getKey())) {
            abort(409, 'La formula contiene el producto resultado como componente.');
        }

        $activos = $empresa->productos()
            ->whereIn('id', $ids)
            ->where('tipo', 'producto')
            ->where('controla_existencias', true)
            ->where('activo', true)
            ->lockForUpdate()
            ->count();

        if ($activos !== $ids->unique()->count()) {
            abort(409, 'La version contiene componentes inactivos o que ya no controlan existencias.');
        }
    }

    private function resolverProductoActivo(Empresa $empresa, int $productoId): Producto
    {
        return $empresa->productos()
            ->whereKey($productoId)
            ->where('tipo', 'producto')
            ->where('controla_existencias', true)
            ->where('activo', true)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** @param array<string, mixed> $datos */
    private function crearVersion(Empresa $empresa, FormulaProduccion $formula, int $numero, array $datos): FormulaProduccionVersion
    {
        $version = new FormulaProduccionVersion([
            'numero_version' => $numero,
            'rendimiento' => $datos['version']['rendimiento'],
            'unidad_medida_id' => $datos['version']['unidad_medida_id'],
            'estado' => FormulaProduccionVersion::ESTADO_BORRADOR,
            'observacion' => $datos['version']['observacion'] ?? null,
        ]);
        $version->empresa_id = $empresa->getKey();
        $version->formula_id = $formula->getKey();
        $version->save();

        foreach (array_values($datos['version']['componentes']) as $indice => $componente) {
            $registro = new FormulaProduccionComponente([
                'numero_linea' => $indice + 1,
                'producto_id' => $componente['producto_id'],
                'cantidad' => $componente['cantidad'],
                'merma_porcentaje' => $componente['merma_porcentaje'] ?? 0,
            ]);
            $registro->empresa_id = $empresa->getKey();
            $version->componentes()->save($registro);
        }

        return $version;
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function representarFormula(FormulaProduccion $formula): array
    {
        return [
            'id' => $formula->getKey(),
            'codigo' => $formula->codigo,
            'nombre' => $formula->nombre,
            'descripcion' => $formula->descripcion,
            'activo' => (bool) $formula->activo,
            'producto' => $formula->producto === null ? null : [
                'id' => $formula->producto->getKey(),
                'codigo' => $formula->producto->codigo,
                'nombre' => $formula->producto->nombre,
            ],
            'version_actual' => $formula->versionActual === null
                ? null
                : $this->representarVersion($formula->versionActual),
        ];
    }

    /** @return array<string, mixed> */
    private function representarVersion(FormulaProduccionVersion $version): array
    {
        return [
            'id' => $version->getKey(),
            'numero_version' => (int) $version->numero_version,
            'estado' => $version->estado,
            'rendimiento' => (string) $version->rendimiento,
            'unidad_medida' => $version->unidadMedida === null ? null : [
                'id' => $version->unidadMedida->getKey(),
                'codigo' => $version->unidadMedida->codigo,
                'descripcion' => $version->unidadMedida->descripcion,
                'simbolo' => $version->unidadMedida->simbolo,
            ],
            'observacion' => $version->observacion,
            'publicada_at' => $version->publicada_at?->toISOString(),
            'publicada_por' => $version->publicada_por,
            'componentes' => $version->relationLoaded('componentes')
                ? $version->componentes->map(fn (FormulaProduccionComponente $componente): array => [
                    'id' => $componente->getKey(),
                    'numero_linea' => (int) $componente->numero_linea,
                    'producto' => $componente->producto === null ? null : [
                        'id' => $componente->producto->getKey(),
                        'codigo' => $componente->producto->codigo,
                        'nombre' => $componente->producto->nombre,
                        'unidad_medida_id' => $componente->producto->unidad_medida_id,
                    ],
                    'cantidad' => (string) $componente->cantidad,
                    'merma_porcentaje' => (string) $componente->merma_porcentaje,
                ])->all()
                : [],
        ];
    }
}
