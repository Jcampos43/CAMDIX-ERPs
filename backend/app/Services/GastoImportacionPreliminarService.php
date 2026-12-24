<?php

namespace App\Services;

use App\Models\DocumentoGastoImportacionPreliminar;
use App\Models\Empresa;
use App\Models\GastoImportacionDistribucionPreliminar;
use App\Models\GastoImportacionPreliminar;
use App\Models\RecepcionCompra;
use App\Models\SeguimientoImportacion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class GastoImportacionPreliminarService
{
    private const MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function listar(Empresa $empresa, int $embarqueId, int $porPagina = 20): LengthAwarePaginator
    {
        $this->embarque($empresa, $embarqueId);

        return GastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->with('usuario:id,name')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->through(fn (GastoImportacionPreliminar $gasto): array => $this->representar($gasto));
    }

    /** @return array<string, mixed> */
    public function resumen(Empresa $empresa, int $embarqueId): array
    {
        $embarque = $this->embarque($empresa, $embarqueId);
        $monedas = [];
        $gastos = DB::table('gastos_importacion_preliminares')
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarque->getKey())
            ->select(['id', 'moneda', 'importe_referencial'])
            ->orderBy('id');

        foreach ($gastos->cursor() as $gasto) {
            $moneda = (string) $gasto->moneda;
            $monedas[$moneda] ??= [
                'moneda' => $moneda,
                'cantidad_referencias' => 0,
                'importe_referencial' => BigDecimal::zero()->toScale(2),
                'importe_distribuido' => BigDecimal::zero()->toScale(2),
                'lineas_distribuidas' => 0,
                'recepciones' => [],
            ];
            $monedas[$moneda]['cantidad_referencias']++;
            $monedas[$moneda]['importe_referencial'] = $monedas[$moneda]['importe_referencial']
                ->plus(BigDecimal::of((string) $gasto->importe_referencial)->toScale(2));
        }

        $distribuciones = DB::table('gasto_importacion_distribuciones_preliminares as distribucion')
            ->join('gastos_importacion_preliminares as gasto', function ($join): void {
                $join->on('gasto.empresa_id', '=', 'distribucion.empresa_id')
                    ->on('gasto.id', '=', 'distribucion.gasto_importacion_preliminar_id');
            })
            ->where('gasto.empresa_id', $empresa->getKey())
            ->where('gasto.seguimiento_importacion_id', $embarque->getKey())
            ->select(['gasto.moneda', 'distribucion.recepcion_compra_id', 'distribucion.importe_referencial_distribuido'])
            ->orderBy('gasto.moneda')->orderBy('distribucion.id');

        foreach ($distribuciones->cursor() as $distribucion) {
            $moneda = (string) $distribucion->moneda;
            if (! isset($monedas[$moneda])) {
                continue;
            }
            $monedas[$moneda]['importe_distribuido'] = $monedas[$moneda]['importe_distribuido']
                ->plus(BigDecimal::of((string) $distribucion->importe_referencial_distribuido)->toScale(2));
            $monedas[$moneda]['lineas_distribuidas']++;
            $monedas[$moneda]['recepciones'][(int) $distribucion->recepcion_compra_id] = true;
        }

        foreach ($monedas as &$resumen) {
            $diferencia = $resumen['importe_referencial']->minus($resumen['importe_distribuido']);
            $resumen['importe_referencial'] = $resumen['importe_referencial']->__toString();
            $resumen['importe_distribuido'] = $resumen['importe_distribuido']->__toString();
            $resumen['diferencia_referencial'] = $diferencia->__toString();
            $resumen['distribucion_completa'] = $diferencia->isZero();
            $resumen['cantidad_recepciones'] = count($resumen['recepciones']);
            unset($resumen['recepciones']);
        }
        unset($resumen);

        return [
            'seguimiento_importacion_id' => (int) $embarque->getKey(),
            'referencia_transporte' => $embarque->referencia_transporte,
            'estado' => 'preliminar_no_contabilizado',
            'monedas' => array_values($monedas),
            'conversion_moneda' => false,
            'costo_capitalizado' => false,
            'inventario_actualizado' => false,
            'asiento_generado' => false,
        ];
    }

    /** @return array{gasto:GastoImportacionPreliminar,creado:bool} */
    public function registrar(Empresa $empresa, User $usuario, int $embarqueId, array $datos): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $embarqueId, $datos): array {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $embarque = SeguimientoImportacion::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($embarqueId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($embarque->estado_actual === SeguimientoImportacion::ESTADO_CANCELADO) {
                throw new HttpException(409, 'No se registran gastos en un expediente cancelado.');
            }

            $importe = BigDecimal::of((string) $datos['importe_referencial'])->toScale(2, RoundingMode::Unnecessary);
            if (! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe_referencial' => 'El importe referencial debe ser mayor que cero.']);
            }
            $concepto = trim((string) $datos['concepto']);
            $referencia = isset($datos['referencia_documental']) && trim((string) $datos['referencia_documental']) !== ''
                ? trim((string) $datos['referencia_documental'])
                : null;
            $moneda = strtoupper((string) $datos['moneda']);
            $baseDistribucion = (string) ($datos['base_distribucion'] ?? 'cantidad');
            if (! in_array($baseDistribucion, ['cantidad', 'valor', 'peso', 'volumen'], true)) {
                throw ValidationException::withMessages(['base_distribucion' => 'La base enlazada debe ser cantidad, valor, peso o volumen.']);
            }
            $solicitudCanonica = [
                'concepto' => $concepto,
                'referencia_documental' => $referencia,
                'fecha_referencia' => $datos['fecha_referencia'],
                'moneda' => $moneda,
                'importe_referencial' => (string) $importe,
            ];
            if ($baseDistribucion !== 'cantidad') {
                $solicitudCanonica['base_distribucion'] = $baseDistribucion;
            }
            $hash = hash('sha256', json_encode($solicitudCanonica, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $existente = GastoImportacionPreliminar::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->solicitud_hash, $hash), 409, 'La clave de idempotencia ya se utilizó con otros datos.');

                return ['gasto' => $this->cargar($empresaBloqueada, $embarque, $existente), 'creado' => false];
            }

            $lineas = $this->lineasDistribuibles($empresaBloqueada, $embarque, $baseDistribucion);
            $monedaBaseValor = $baseDistribucion === 'valor' ? $lineas[0]['base_valor_moneda'] : null;
            $gasto = new GastoImportacionPreliminar;
            $gasto->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'seguimiento_importacion_id' => $embarque->getKey(),
                'usuario_id' => $usuario->getKey(),
                'concepto' => $concepto,
                'referencia_documental' => $referencia,
                'fecha_referencia' => $datos['fecha_referencia'],
                'moneda' => $moneda,
                'importe_referencial' => (string) $importe,
                'base_distribucion' => $baseDistribucion,
                'base_valor_moneda' => $monedaBaseValor,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
            ])->save();

            $this->persistirDistribucion($empresaBloqueada, $gasto, $lineas, $importe, $baseDistribucion);

            return ['gasto' => $this->cargar($empresaBloqueada, $embarque, $gasto), 'creado' => true];
        }, 3);
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function listarDocumentos(Empresa $empresa, int $embarqueId, int $gastoId, int $porPagina = 20): LengthAwarePaginator
    {
        $this->gasto($empresa, $embarqueId, $gastoId);

        return DocumentoGastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('gasto_importacion_preliminar_id', $gastoId)
            ->with('usuario:id,name')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->through(fn (DocumentoGastoImportacionPreliminar $documento): array => $this->representarDocumento($documento));
    }

    /** @return array{documento:array<string,mixed>,repetido:bool} */
    public function subirDocumento(Empresa $empresa, User $usuario, int $embarqueId, int $gastoId, UploadedFile $archivo): array
    {
        $sha256 = hash_file('sha256', $archivo->getRealPath());
        if (! is_string($sha256)) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo verificar el archivo cargado.']);
        }
        $mime = (string) $archivo->getMimeType();
        $extension = self::MIME_EXTENSIONS[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['archivo' => 'El documento debe ser PDF, JPEG o PNG.']);
        }

        $rutaGuardada = null;
        try {
            $resultado = DB::transaction(function () use ($empresa, $usuario, $embarqueId, $gastoId, $archivo, $sha256, $mime, $extension, &$rutaGuardada): array {
                $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
                $embarque = SeguimientoImportacion::query()
                    ->where('empresa_id', $empresaBloqueada->getKey())
                    ->whereKey($embarqueId)
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->gasto($empresaBloqueada, $embarqueId, $gastoId, true);

                $existente = DocumentoGastoImportacionPreliminar::query()
                    ->where('empresa_id', $empresaBloqueada->getKey())
                    ->where('gasto_importacion_preliminar_id', $gastoId)
                    ->where('sha256', $sha256)
                    ->lockForUpdate()
                    ->first();
                if ($existente !== null) {
                    return ['documento' => $this->representarDocumento($existente), 'repetido' => true];
                }

                $ruta = sprintf(
                    'documentos-importacion/%d/%d/%d/%s.%s',
                    $empresaBloqueada->getKey(),
                    $embarqueId,
                    $gastoId,
                    (string) Str::uuid(),
                    $extension,
                );
                if (! Storage::disk('local')->putFileAs(dirname($ruta), $archivo, basename($ruta))) {
                    throw new \RuntimeException('No se pudo almacenar el documento privado.');
                }
                $rutaGuardada = $ruta;

                $nombreOriginal = trim(str_replace(["\r", "\n", '\\', '/'], '', basename($archivo->getClientOriginalName())));
                $nombreOriginal = mb_substr($nombreOriginal !== '' ? $nombreOriginal : 'documento.'.$extension, 0, 200);
                $documento = DocumentoGastoImportacionPreliminar::query()->create([
                    'empresa_id' => $empresaBloqueada->getKey(),
                    'gasto_importacion_preliminar_id' => $gastoId,
                    'usuario_id' => $usuario->getKey(),
                    'nombre_original' => $nombreOriginal,
                    'tipo_mime' => $mime,
                    'tamano_bytes' => $archivo->getSize(),
                    'sha256' => $sha256,
                    'ruta_privada' => $ruta,
                ]);

                return ['documento' => $this->representarDocumento($documento->load('usuario:id,name')), 'repetido' => false];
            }, 1);

            if ($resultado['repetido'] && $rutaGuardada !== null) {
                Storage::disk('local')->delete($rutaGuardada);
            }

            return $resultado;
        } catch (Throwable $error) {
            if ($rutaGuardada !== null) {
                Storage::disk('local')->delete($rutaGuardada);
            }

            throw $error;
        }
    }

    public function buscarDocumento(Empresa $empresa, int $embarqueId, int $gastoId, int $documentoId): DocumentoGastoImportacionPreliminar
    {
        $this->gasto($empresa, $embarqueId, $gastoId);

        return DocumentoGastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('gasto_importacion_preliminar_id', $gastoId)
            ->whereKey($documentoId)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function representarDocumento(DocumentoGastoImportacionPreliminar $documento): array
    {
        return [
            'id' => (int) $documento->getKey(),
            'nombre_original' => $documento->nombre_original,
            'tipo_mime' => $documento->tipo_mime,
            'tamano_bytes' => (int) $documento->tamano_bytes,
            'creado_en' => $documento->created_at?->toISOString(),
            'usuario' => $documento->usuario === null ? null : [
                'id' => (int) $documento->usuario->getKey(),
                'name' => $documento->usuario->name,
            ],
            'descarga_url' => route('importaciones.gastos.documentos.descargar', [
                'embarque' => $documento->gasto?->seguimiento_importacion_id,
                'gasto' => $documento->gasto_importacion_preliminar_id,
                'documento' => $documento->getKey(),
            ]),
        ];
    }

    private function gasto(Empresa $empresa, int $embarqueId, int $gastoId, bool $bloquear = false): GastoImportacionPreliminar
    {
        $consulta = GastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarqueId)
            ->whereKey($gastoId);
        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->firstOrFail();
    }

    /** @return array<string, mixed> */
    public function representar(GastoImportacionPreliminar $gasto): array
    {
        $distribuciones = GastoImportacionDistribucionPreliminar::query()
            ->where('empresa_id', $gasto->empresa_id)
            ->where('gasto_importacion_preliminar_id', $gasto->getKey())
            ->with('detalleCompra')
            ->orderBy('id')
            ->get();

        return [
            'id' => (int) $gasto->getKey(),
            'seguimiento_importacion_id' => (int) $gasto->seguimiento_importacion_id,
            'concepto' => $gasto->concepto,
            'usuario' => $gasto->usuario === null ? null : [
                'id' => (int) $gasto->usuario->getKey(),
                'name' => $gasto->usuario->name,
            ],
            'referencia_documental' => $gasto->referencia_documental,
            'fecha_referencia' => $gasto->fecha_referencia->format('Y-m-d'),
            'moneda' => $gasto->moneda,
            'importe_referencial' => (string) $gasto->importe_referencial,
            'base_distribucion' => $gasto->base_distribucion ?: 'cantidad',
            'base_valor_moneda' => $gasto->base_valor_moneda,
            'bases_distribucion_disponibles' => ['cantidad', 'valor', 'peso', 'volumen'],
            'unidad_base_distribucion' => match ($gasto->base_distribucion) {
                'valor' => $gasto->base_valor_moneda,
                'peso' => 'kg',
                'volumen' => 'm³',
                default => $distribuciones->first()?->detalleCompra?->simbolo_unidad,
            },
            'distribuciones' => $distribuciones->map(fn ($distribucion): array => [
                'id' => (int) $distribucion->getKey(),
                'recepcion_compra_id' => (int) $distribucion->recepcion_compra_id,
                'compra_detalle_id' => (int) $distribucion->compra_detalle_id,
                'producto' => $distribucion->detalleCompra?->nombre_producto,
                'codigo_producto' => $distribucion->detalleCompra?->codigo_producto,
                'base_cantidad' => (string) $distribucion->base_cantidad,
                'base_valor_referencial' => $distribucion->base_valor_referencial === null
                    ? null
                    : (string) $distribucion->base_valor_referencial,
                'base_peso_kg' => $distribucion->base_peso_kg === null ? null : (string) $distribucion->base_peso_kg,
                'base_volumen_m3' => $distribucion->base_volumen_m3 === null ? null : (string) $distribucion->base_volumen_m3,
                'unidad_base_distribucion' => match ($gasto->base_distribucion) {
                    'valor' => $gasto->base_valor_moneda,
                    'peso' => 'kg',
                    'volumen' => 'm³',
                    default => $distribucion->detalleCompra?->simbolo_unidad,
                },
                'importe_referencial_distribuido' => (string) $distribucion->importe_referencial_distribuido,
            ])->values()->all(),
            'estado' => 'preliminar_no_contabilizado',
            'cuenta_por_pagar_creada' => false,
            'costo_capitalizado' => false,
            'inventario_actualizado' => false,
            'asiento_generado' => false,
            'advertencia' => 'Referencia operativa preliminar; no es una factura registrada, no crea CxP, no capitaliza costos, no modifica inventario y no genera asientos. El reparto usa una base recibida o una medición explícita del producto y no constituye una política de capitalización aprobada.',
        ];
    }

    private function embarque(Empresa $empresa, int $embarqueId): SeguimientoImportacion
    {
        return SeguimientoImportacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($embarqueId)
            ->firstOrFail();
    }

    /** @return list<array{recepcion_compra_id:int,compra_detalle_id:int,base_cantidad:BigDecimal,base_valor_referencial:BigDecimal,base_peso_kg:?BigDecimal,base_volumen_m3:?BigDecimal,base_valor_moneda:string}> */
    private function lineasDistribuibles(Empresa $empresa, SeguimientoImportacion $embarque, string $baseDistribucion): array
    {
        $recepciones = RecepcionCompra::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', DB::table('seguimiento_importacion_recepciones')
                ->select('recepcion_compra_id')
                ->where('empresa_id', $empresa->getKey())
                ->where('seguimiento_importacion_id', $embarque->getKey()))
            ->with([
                'detalles.detalleCompra.ordenCompra',
                'detalles.detalleCompra.producto' => fn ($consulta) => $consulta->where('empresa_id', $empresa->getKey()),
                'detalles.devoluciones',
            ])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($recepciones->isEmpty()) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Asocia recepciones antes de distribuir un gasto preliminar.']);
        }

        $simbolos = [];
        $monedasValor = [];
        $lineas = [];
        foreach ($recepciones as $recepcion) {
            foreach ($recepcion->detalles as $detalle) {
                if ($detalle->devoluciones->isNotEmpty()) {
                    throw ValidationException::withMessages(['seguimiento_importacion_id' => 'No se distribuye automáticamente sobre recepciones con devoluciones; requiere revisión manual.']);
                }
                $simbolo = $detalle->detalleCompra?->simbolo_unidad;
                if ($baseDistribucion === 'cantidad' && (! is_string($simbolo) || trim($simbolo) === '')) {
                    throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Una línea recibida no tiene unidad verificable.']);
                }
                if (is_string($simbolo) && trim($simbolo) !== '') {
                    $simbolos[$simbolo] = true;
                }
                $orden = $detalle->detalleCompra?->ordenCompra;
                $monedaValor = strtoupper((string) $orden?->moneda);
                if ($monedaValor === '') {
                    throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Una línea recibida no tiene moneda de costo verificable.']);
                }
                $monedasValor[$monedaValor] = true;
                $basePeso = null;
                $baseVolumen = null;
                if (in_array($baseDistribucion, ['peso', 'volumen'], true)) {
                    $compraDetalle = $detalle->detalleCompra;
                    $producto = $compraDetalle?->producto;
                    $atributo = $baseDistribucion === 'peso' ? 'peso_unitario_kg' : 'volumen_unitario_m3';
                    $unidad = $baseDistribucion === 'peso' ? 'kg' : 'm³';
                    if ($compraDetalle === null || $producto === null || $producto->empresa_id !== $empresa->getKey()) {
                        $codigo = trim((string) ($compraDetalle?->codigo_producto ?? ''));
                        $nombre = trim((string) ($compraDetalle?->nombre_producto ?? 'producto sin referencia'));
                        throw ValidationException::withMessages([
                            'base_distribucion' => "No se encontró en esta empresa el producto {$codigo} {$nombre} para verificar su medición en {$unidad}.",
                        ]);
                    }
                    if ($producto->{$atributo} === null) {
                        throw ValidationException::withMessages([
                            'base_distribucion' => "El producto {$compraDetalle->codigo_producto} · {$compraDetalle->nombre_producto} no tiene {$atributo} configurado; registra el valor explícito en el catálogo antes de distribuir.",
                        ]);
                    }
                    $baseFisica = BigDecimal::of((string) $detalle->cantidad)
                        ->multipliedBy(BigDecimal::of((string) $producto->{$atributo}))
                        ->toScale(12, RoundingMode::Unnecessary);
                    if ($baseDistribucion === 'peso') {
                        $basePeso = $baseFisica;
                    } else {
                        $baseVolumen = $baseFisica;
                    }
                }
                $lineas[] = [
                    'recepcion_compra_id' => (int) $recepcion->getKey(),
                    'compra_detalle_id' => (int) $detalle->compra_detalle_id,
                    'base_cantidad' => BigDecimal::of((string) $detalle->cantidad)->toScale(4, RoundingMode::Unnecessary),
                    'base_valor_referencial' => BigDecimal::of((string) $detalle->costo_total)->toScale(10, RoundingMode::Unnecessary),
                    'base_peso_kg' => $basePeso,
                    'base_volumen_m3' => $baseVolumen,
                    'base_valor_moneda' => $monedaValor,
                ];
            }
        }
        if ($lineas === []) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'Las recepciones asociadas no contienen líneas para distribuir.']);
        }
        if ($baseDistribucion === 'cantidad' && count($simbolos) !== 1) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'La distribución por cantidad requiere una unidad común; no hay conversión de unidades registrada.']);
        }
        if ($baseDistribucion === 'valor' && count($monedasValor) !== 1) {
            throw ValidationException::withMessages(['seguimiento_importacion_id' => 'La distribución por valor requiere importes recibidos en una moneda de compra común; no se convierten monedas sin una política y tasa documentadas.']);
        }

        return $lineas;
    }

    /** @param list<array{recepcion_compra_id:int,compra_detalle_id:int,base_cantidad:BigDecimal,base_valor_referencial:BigDecimal,base_peso_kg:?BigDecimal,base_volumen_m3:?BigDecimal,base_valor_moneda:string}> $lineas */
    private function persistirDistribucion(Empresa $empresa, GastoImportacionPreliminar $gasto, array $lineas, BigDecimal $importe, string $baseDistribucion): void
    {
        $campoBase = match ($baseDistribucion) {
            'valor' => 'base_valor_referencial',
            'peso' => 'base_peso_kg',
            'volumen' => 'base_volumen_m3',
            default => 'base_cantidad',
        };
        $baseTotal = array_reduce($lineas, fn (BigDecimal $suma, array $linea): BigDecimal => $suma->plus($linea[$campoBase]), BigDecimal::zero());
        if (! $baseTotal->isGreaterThan('0')) {
            $campoError = in_array($baseDistribucion, ['peso', 'volumen'], true) ? 'base_distribucion' : 'seguimiento_importacion_id';
            $unidad = match ($baseDistribucion) {
                'peso' => 'kg',
                'volumen' => 'm³',
                default => 'unidades o importe',
            };
            throw ValidationException::withMessages([$campoError => "La suma de la base de {$baseDistribucion} ({$unidad}) recibida debe ser mayor que cero."]);
        }

        $centavos = $importe->multipliedBy('100')->toScale(0, RoundingMode::Unnecessary);
        $restante = $centavos;
        $indicesConBase = array_keys(array_filter($lineas, static fn (array $linea): bool => $linea[$campoBase]->isGreaterThan('0')));
        $ultimoConBase = end($indicesConBase);
        foreach ($lineas as $indice => $linea) {
            $baseLinea = $linea[$campoBase];
            $asignado = ! $baseLinea->isGreaterThan('0')
                ? BigDecimal::zero()->toScale(0)
                : ($indice === $ultimoConBase
                    ? $restante
                    : $centavos->multipliedBy($baseLinea)->dividedBy($baseTotal, 0, RoundingMode::Down));
            $restante = $restante->minus($asignado);
            $importeLinea = $asignado->dividedBy('100', 2, RoundingMode::Unnecessary);

            DB::table('gasto_importacion_distribuciones_preliminares')->insert([
                'empresa_id' => $empresa->getKey(),
                'gasto_importacion_preliminar_id' => $gasto->getKey(),
                'recepcion_compra_id' => $linea['recepcion_compra_id'],
                'compra_detalle_id' => $linea['compra_detalle_id'],
                'base_cantidad' => (string) $linea['base_cantidad'],
                'base_valor_referencial' => $baseDistribucion === 'valor'
                    ? (string) $linea['base_valor_referencial']
                    : null,
                'base_peso_kg' => $baseDistribucion === 'peso' ? (string) $linea['base_peso_kg'] : null,
                'base_volumen_m3' => $baseDistribucion === 'volumen' ? (string) $linea['base_volumen_m3'] : null,
                'importe_referencial_distribuido' => (string) $importeLinea,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function cargar(Empresa $empresa, SeguimientoImportacion $embarque, GastoImportacionPreliminar $gasto): GastoImportacionPreliminar
    {
        return GastoImportacionPreliminar::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('seguimiento_importacion_id', $embarque->getKey())
            ->whereKey($gasto->getKey())
            ->with('usuario:id,name')
            ->firstOrFail();
    }
}
