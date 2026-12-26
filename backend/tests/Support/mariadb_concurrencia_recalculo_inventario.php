<?php

use App\Models\Empresa;
use App\Models\ExistenciaAlmacen;
use App\Models\User;
use App\Services\InventarioRecalculoService;
use App\Services\InventarioService;
use App\Services\VersionKardexInventarioQuery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$modo = $argv[1] ?? null;
$permitido = in_array($modo, ['--run', '--worker-replay', '--worker-escritura'], true);
if (! $permitido) {
    fwrite(STDERR, "This opt-in test requires --run and an existing isolated local MariaDB schema.\n");
    exit(64);
}

if (
    PHP_VERSION !== '8.3.37'
    || ! app()->environment('local')
    || config('database.default') !== 'mariadb'
    || config('database.connections.mariadb.driver') !== 'mariadb'
) {
    fwrite(STDERR, "Refusing to run outside local PHP 8.3.37 and MariaDB.\n");
    exit(2);
}

$base = (string) config('database.connections.mariadb.database');
if (! str_starts_with($base, 'camdix_erp_concurrency_test_')) {
    fwrite(STDERR, "Refusing to run outside an existing camdix_erp_concurrency_test_* schema.\n");
    exit(2);
}

$destino = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
if (($destino->database_name ?? null) !== $base || ! str_contains((string) ($destino->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(3);
}

$tablasNecesarias = [
    'empresas', 'empresa_usuario', 'users', 'unidades_medida', 'productos', 'almacenes',
    'existencias_almacen', 'operaciones_inventario', 'movimientos_inventario',
    'recalculos_inventario', 'recalculo_inventario_detalles', 'proyecciones_inventario_actuales',
];
foreach ($tablasNecesarias as $tabla) {
    if (! Schema::hasTable($tabla)) {
        fwrite(STDERR, "The existing isolated schema is missing a required table; no migration was run.\n");
        exit(4);
    }
}

$motores = DB::table('information_schema.TABLES')
    ->where('TABLE_SCHEMA', $base)
    ->whereIn('TABLE_NAME', $tablasNecesarias)
    ->pluck('ENGINE', 'TABLE_NAME');
foreach ($tablasNecesarias as $tabla) {
    if (strcasecmp((string) ($motores[$tabla] ?? ''), 'InnoDB') !== 0) {
        fwrite(STDERR, "All participating tables must use InnoDB.\n");
        exit(4);
    }
}

if ($modo === '--worker-replay') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $operacionId = (int) ($argv[4] ?? 0);
    $fecha = (string) ($argv[5] ?? '');
    $clave = (string) ($argv[6] ?? '');
    $hash = (string) ($argv[7] ?? '');
    $motivo = 'Ensayo optativo de serialización de recálculo de Kardex.';
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    DB::beginTransaction();
    try {
        Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
        fwrite(STDOUT, "bloqueo_empresa_obtenido\n");
        fflush(STDOUT);
        usleep(1_200_000);
        app(InventarioRecalculoService::class)->aplicar($empresa, $usuario, [
            'operacion_inventario_id' => $operacionId,
            'fecha_efectiva' => $fecha,
            'motivo' => $motivo,
            'clave_idempotencia' => $clave,
            'hash_proyeccion' => $hash,
        ]);
        DB::commit();
        fwrite(STDOUT, "recalculo_confirmado\n");
        exit(0);
    } catch (Throwable) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "The replay worker failed; diagnostics were withheld.\n");
        exit(5);
    }
}

if ($modo === '--worker-escritura') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $almacenId = (int) ($argv[4] ?? 0);
    $productoId = (int) ($argv[5] ?? 0);
    $referencia = (string) ($argv[6] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    fwrite(STDOUT, "escritura_iniciada\n");
    fflush(STDOUT);
    usleep(150_000);
    try {
        app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => '2.000000',
            'costo_unitario' => '20.0000000000',
            'referencia' => $referencia,
            'observacion' => 'Escritura concurrente del ensayo de recálculo; conserva el fixture.',
        ]);
        fwrite(STDOUT, "escritura_confirmada\n");
        exit(0);
    } catch (Throwable) {
        fwrite(STDERR, "The inventory writer failed; diagnostics were withheld.\n");
        exit(5);
    }
}

// Fixtures aleatorios, exclusivamente ficticios y retenidos para auditoría.
$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 12);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba recálculo concurrente '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$empresa->refresh();
$usuario = User::query()->create([
    'name' => 'Operador recálculo concurrente',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-REPLAY-'.$sufijo,
    'descripcion' => 'Unidad ficticia para prueba de replay',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'REPLAY-'.$sufijo,
    'nombre' => 'Producto ficticio para prueba de replay '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'REPLAY-'.$sufijo,
    'nombre' => 'Almacén ficticio para prueba de replay',
    'activo' => true,
]);
$inventario = app(InventarioService::class);
$inicial = $inventario->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(),
    'cantidad' => '10.000000', 'costo_unitario' => '5.0000000000', 'referencia' => 'REPLAY-INICIAL-'.$sufijo,
]);
$objetivo = $inventario->registrarEntrada($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(),
    'cantidad' => '10.000000', 'costo_unitario' => '20.0000000000', 'referencia' => 'REPLAY-OBJETIVO-'.$sufijo,
]);
$posterior = $inventario->registrarEntrada($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(),
    'cantidad' => '10.000000', 'costo_unitario' => '15.0000000000', 'referencia' => 'REPLAY-POSTERIOR-'.$sufijo,
]);
$salida = $inventario->registrarSalida($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(),
    'cantidad' => '10.000000', 'referencia' => 'REPLAY-SALIDA-'.$sufijo,
]);

$fijarFecha = static function (object $operacion, string $fecha): void {
    DB::table('operaciones_inventario')->where('id', $operacion->getKey())->update(['fecha_efectiva' => $fecha]);
};
$fijarFecha($inicial, '2026-01-01 09:00:00');
$fijarFecha($posterior, '2026-01-10 09:00:00');
$fijarFecha($salida, '2026-01-20 09:00:00');
$fijarFecha($objetivo, '2026-01-30 09:00:00');

$datos = [
    'operacion_inventario_id' => (int) $objetivo->getKey(),
    'fecha_efectiva' => '2026-01-05 09:00:00',
    'motivo' => 'Corrección de orden efectivo documentada.',
    'clave_idempotencia' => (string) Str::uuid(),
];
$simulacion = app(InventarioRecalculoService::class)->simular($empresa, $usuario, $datos);
$argumentosReplay = [
    (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $objetivo->getKey(),
    $datos['fecha_efectiva'], $datos['clave_idempotencia'], $simulacion['hash_proyeccion'],
];
$argumentosEscritura = [
    (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $almacen->getKey(),
    (string) $producto->getKey(), 'REPLAY-WRITER-'.$sufijo,
];
$crearProceso = static function (string $tipo, array $argumentos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $tipo, ...$argumentos],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start an isolated replay test worker.\n");
        exit(6);
    }
    fclose($pipes[0]);

    return [$proceso, $pipes[1], $pipes[2]];
};

[$procesoReplay, $salidaReplay, $errorReplay] = $crearProceso('--worker-replay', $argumentosReplay);
if (trim((string) fgets($salidaReplay)) !== 'bloqueo_empresa_obtenido') {
    fwrite(STDERR, "The replay worker did not acquire the company lock.\n");
    exit(7);
}
[$procesoEscritura, $salidaEscritura, $errorEscritura] = $crearProceso('--worker-escritura', $argumentosEscritura);
if (trim((string) fgets($salidaEscritura)) !== 'escritura_iniciada') {
    fwrite(STDERR, "The inventory writer did not start.\n");
    exit(8);
}

$textoReplay = trim(stream_get_contents($salidaReplay));
$textoEscritura = trim(stream_get_contents($salidaEscritura));
$diagnosticoReplay = trim(stream_get_contents($errorReplay));
$diagnosticoEscritura = trim(stream_get_contents($errorEscritura));
fclose($salidaReplay);
fclose($salidaEscritura);
fclose($errorReplay);
fclose($errorEscritura);
$codigoReplay = proc_close($procesoReplay);
$codigoEscritura = proc_close($procesoEscritura);
if ($codigoReplay !== 0 || $codigoEscritura !== 0 || $diagnosticoReplay !== '' || $diagnosticoEscritura !== ''
    || ! str_contains($textoReplay, 'recalculo_confirmado') || ! str_contains($textoEscritura, 'escritura_confirmada')) {
    fwrite(STDERR, "A concurrency worker failed; diagnostics were withheld. Fixtures were retained.\n");
    exit(9);
}

$existencia = ExistenciaAlmacen::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())
    ->firstOrFail();
$puntero = DB::table('proyecciones_inventario_actuales')
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())
    ->first();
$recalculo = DB::table('recalculos_inventario')->where('empresa_id', $empresa->getKey())->first();
$detalles = DB::table('recalculo_inventario_detalles')
    ->where('empresa_id', $empresa->getKey())
    ->where('recalculo_id', $recalculo?->id)
    ->count();
$movimientos = DB::table('movimientos_inventario')->where('empresa_id', $empresa->getKey())->count();
$ultimaOperacion = DB::table('operaciones_inventario')
    ->where('empresa_id', $empresa->getKey())->where('tipo', 'entrada')->orderByDesc('id')->first();
$lectura = DB::table('movimientos_inventario as mi')
    ->join('operaciones_inventario as oi', function ($join): void {
        $join->on('oi.empresa_id', '=', 'mi.empresa_id')->on('oi.id', '=', 'mi.operacion_id');
    })
    ->where('mi.empresa_id', $empresa->getKey())
    ->where('mi.almacen_id', $almacen->getKey())
    ->where('mi.producto_id', $producto->getKey())
    ->select('mi.id');
app(VersionKardexInventarioQuery::class)->agregarVersionActual($lectura, 'mi', 'oi', 'validacion_replay');
$lineaObjetivo = (clone $lectura)->where('mi.operacion_id', $objetivo->getKey())->first();
$lineaConcurrente = (clone $lectura)->where('mi.operacion_id', $ultimaOperacion->id)->first();
$fechaEsperada = CarbonImmutable::parse(
    $datos['fecha_efectiva'],
    $empresa->zona_horaria ?: config('app.timezone', 'UTC')
)->utc()->format('Y-m-d H:i:s');

$invariantes = [
    'projection_pointer_exists' => $puntero !== null,
    'replay_exists' => $recalculo !== null,
    'replay_has_complete_details' => $detalles === 4,
    'movement_history_unchanged_plus_writer' => $movimientos === 5,
    'concurrent_entry_exists' => $ultimaOperacion !== null,
    'materialized_quantity_matches_writer' => (string) $existencia->cantidad === '22.000000',
    'materialized_cost_matches_writer' => (string) $existencia->costo_promedio === '13.9393939394',
    'replay_pointer_quantity' => (string) $puntero?->cantidad === '20.000000',
    'replay_pointer_cost' => (string) $puntero?->costo_promedio === '13.3333333333',
    'retroactive_effective_date_visible' => $lineaObjetivo !== null && (string) $lineaObjetivo->validacion_replay_fecha_efectiva === $fechaEsperada,
    'concurrent_writer_cost_visible' => $lineaConcurrente !== null && (string) $lineaConcurrente->validacion_replay_costo_unitario === '20.0000000000',
];
$fallidas = array_keys(array_filter($invariantes, static fn (bool $correcta): bool => ! $correcta));
if ($fallidas !== []) {
    fwrite(STDERR, 'Replay/write invariant(s) failed: '.implode(', ', $fallidas).". Fixtures were retained.\n");
    if (in_array('retroactive_effective_date_visible', $fallidas, true)) {
        fwrite(STDERR, 'Target operation '.$objetivo->getKey().' effective date: '.($lineaObjetivo?->validacion_replay_fecha_efectiva ?? 'missing').'; expected '.$fechaEsperada.".\n");
    }
    exit(10);
}

echo "MariaDB/InnoDB replay and inventory write used two independent PHP processes.\n";
echo "Replay committed one complete version before the waiting writer; projected Kardex and current stock agree.\n";
echo "Fictitious isolated-schema fixtures were retained; no cleanup or migration was performed.\n";
