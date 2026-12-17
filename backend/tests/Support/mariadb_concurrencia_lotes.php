<?php

use App\Models\Empresa;
use App\Models\ExistenciaAlmacen;
use App\Models\InventarioLoteSaldo;
use App\Models\MovimientoInventario;
use App\Models\OperacionInventario;
use App\Models\User;
use App\Services\InventarioService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$modo = $argv[1] ?? '';
if (! in_array($modo, ['--preflight', '--run', '--worker-lock', '--worker-salida'], true)) {
    fwrite(STDERR, "Usage: mariadb_concurrencia_lotes.php --preflight|--run\n");
    exit(2);
}

$baseDatos = (string) config('database.connections.mariadb.database');
$migraciones = [
    '2026_12_16_230000_create_inventario_trazabilidad_tables',
    '2026_12_16_231000_expand_business_quantities_to_six_decimals',
    '2026_12_16_232000_grant_inventario_trazabilidad_permissions',
    '2026_12_16_233000_create_inventario_trazabilidad_transitions',
];
$tablas = [
    'empresas', 'users', 'empresa_usuario', 'almacenes', 'productos', 'unidades_medida',
    'existencias_almacen', 'operaciones_inventario', 'movimientos_inventario',
    'inventario_lotes', 'inventario_lotes_saldos', 'movimiento_inventario_lotes',
];

$preflight = static function (bool $mostrarResultado = true) use ($baseDatos, $migraciones, $tablas): void {
    if (PHP_VERSION !== '8.3.37' || app()->environment() !== 'local'
        || config('database.default') !== 'mariadb'
        || ! preg_match('/^camdix_erp_concurrency_test_[a-zA-Z0-9_]+$/', $baseDatos)) {
        fwrite(STDERR, "Preflight refused: PHP, environment, connection, or isolated database is not approved.\n");
        exit(3);
    }

    $target = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS server_version');
    if (($target->database_name ?? null) !== $baseDatos
        || ! str_contains((string) ($target->server_version ?? ''), '10.4.32-MariaDB')) {
        fwrite(STDERR, "Preflight refused: the connected MariaDB target does not match the expected server.\n");
        exit(4);
    }

    $engines = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $baseDatos)
        ->whereIn('TABLE_NAME', $tablas)->pluck('ENGINE', 'TABLE_NAME')->all();
    foreach ($tablas as $tabla) {
        if (($engines[$tabla] ?? null) !== 'InnoDB') {
            fwrite(STDERR, "Preflight refused: a required table is missing or is not InnoDB.\n");
            exit(5);
        }
    }

    $aplicadas = DB::table('migrations')->whereIn('migration', $migraciones)->pluck('migration')->all();
    if (count(array_intersect($migraciones, $aplicadas)) !== count($migraciones)) {
        fwrite(STDERR, "Preflight refused: inventory traceability migrations are not all applied.\n");
        exit(6);
    }

    if ($mostrarResultado) {
        echo "Preflight OK: PHP 8.3.37, MariaDB 10.4.32, isolated concurrency schema, trace migrations and InnoDB verified.\n";
    }
};

if ($modo === '--preflight') {
    $preflight();
    exit(0);
}

$preflight(! in_array($modo, ['--worker-lock', '--worker-salida'], true));

if (in_array($modo, ['--worker-lock', '--worker-salida'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $almacenId = (int) ($argv[4] ?? 0);
    $productoId = (int) ($argv[5] ?? 0);
    $referencia = (string) ($argv[6] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;

    if ($modo === '--worker-lock') {
        DB::beginTransaction();
        Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
        fwrite(STDOUT, "LOCKED:{$connectionId}\n");
        fflush(STDOUT);
    } else {
        fwrite(STDOUT, "READY:{$connectionId}\n");
        fflush(STDOUT);
        usleep(150_000);
    }

    try {
        app(InventarioService::class)->registrarSalida($empresa, $usuario, [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => '4.000000',
            'referencia' => $referencia,
            'observacion' => 'Salida concurrente de prueba de saldo por lote.',
        ]);

        if ($modo === '--worker-lock') {
            fwrite(STDOUT, "ACCEPTED_A\n");
            fflush(STDOUT);
            usleep(1_200_000);
            DB::commit();
        }

        fwrite(STDOUT, $modo === '--worker-lock' ? "DONE_A\n" : "ACCEPTED_B\n");
        exit(0);
    } catch (HttpExceptionInterface $exception) {
        if ($modo === '--worker-lock' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A lot concurrency worker failed with an unexpected HTTP status.\n");
            exit(7);
        }
        fwrite(STDOUT, "REJECTED_INSUFFICIENT_STOCK\n");
        exit(0);
    } catch (Throwable $exception) {
        if ($modo === '--worker-lock' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "A lot concurrency worker failed; diagnostics were withheld.\n");
        exit(8);
    }
}

$suffix = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia lotes '.$suffix,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador concurrencia lotes '.$suffix,
    'email' => $suffix.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-LOT-'.$suffix,
    'descripcion' => 'Unidad para prueba concurrente de lotes',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'RACE-LOT-'.$suffix,
    'nombre' => 'Producto lote concurrente '.$suffix,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'controla_lotes' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'RACE-LOT-'.$suffix,
    'nombre' => 'Almacen lote concurrente '.$suffix,
    'activo' => true,
]);

app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '5.000000',
    'costo_unitario' => '2.0000000000',
    'referencia' => 'RACE-LOT-INICIAL-'.$suffix,
    'lotes' => [[
        'codigo_lote' => 'LOTE-RACE-'.$suffix,
        'cantidad' => '5.000000',
        'fecha_vencimiento' => now()->addYear()->toDateString(),
    ]],
]);

$argumentos = [(string) $empresa->getKey(), (string) $usuario->getKey(), (string) $almacen->getKey(), (string) $producto->getKey()];
$procesos = [];
$crearProceso = static function (string $modoWorker, string $referencia) use ($argumentos, &$procesos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $modoWorker, ...$argumentos, $referencia],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start an independent lot inventory worker.\n");
        exit(9);
    }
    fclose($pipes[0]);
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];

    return [$proceso, $pipes[1]];
};

[, $salidaA] = $crearProceso('--worker-lock', 'RACE-LOT-A-'.$suffix);
if (! str_starts_with(trim((string) fgets($salidaA)), 'LOCKED:')) {
    fwrite(STDERR, "The first lot writer did not acquire the company lock.\n");
    exit(10);
}
if (trim((string) fgets($salidaA)) !== 'ACCEPTED_A') {
    fwrite(STDERR, "The first lot writer could not consume its physical balance.\n");
    exit(11);
}

[, $salidaB] = $crearProceso('--worker-salida', 'RACE-LOT-B-'.$suffix);
if (! str_starts_with(trim((string) fgets($salidaB)), 'READY:')) {
    fwrite(STDERR, "The second lot writer did not start on an independent connection.\n");
    exit(12);
}

$resultados = [];
foreach ($procesos as [$proceso, $salida, $error]) {
    $texto = trim(stream_get_contents($salida));
    $errorTexto = trim(stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A lot concurrency worker failed; diagnostics were withheld.\n");
        exit(13);
    }
    $lineas = preg_split('/\R/', $texto, -1, PREG_SPLIT_NO_EMPTY);
    $resultados[] = end($lineas);
}

$existencia = ExistenciaAlmacen::query()->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->firstOrFail();
$saldoLote = InventarioLoteSaldo::query()->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->firstOrFail();
$operaciones = OperacionInventario::query()->where('empresa_id', $empresa->getKey())->get();
$movimientos = MovimientoInventario::query()->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->get();
$salidasLote = DB::table('movimiento_inventario_lotes')->where('empresa_id', $empresa->getKey())->where('sentido', 'salida')->get();
$saldosConsistentes = BigDecimal::of((string) $existencia->cantidad)->isEqualTo((string) $saldoLote->cantidad);
$sinNegativo = $movimientos->every(fn (MovimientoInventario $fila): bool => ! BigDecimal::of((string) $fila->cantidad_posterior)->isNegative());

sort($resultados);
$esperados = ['DONE_A', 'REJECTED_INSUFFICIENT_STOCK'];
sort($esperados);
if ($resultados !== $esperados || (string) $existencia->cantidad !== '1.000000'
    || (string) $saldoLote->cantidad !== '1.000000' || $operaciones->count() !== 2
    || $movimientos->count() !== 2 || $salidasLote->count() !== 1
    || (string) $salidasLote->first()->cantidad !== '4.000000'
    || ! $saldosConsistentes || ! $sinNegativo) {
    fwrite(STDERR, "The concurrent lot balance / kardex invariant failed.\n");
    exit(14);
}

echo "MariaDB/InnoDB independent lot writers: 2; one 4.000000 output accepted and one rejected.\n";
echo "Aggregate stock, lot balance and kardex remain consistent at 1.000000; fixtures retained.\n";
