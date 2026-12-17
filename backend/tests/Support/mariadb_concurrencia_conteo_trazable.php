<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$modo = $argv[1] ?? '';
$baseDatos = (string) config('database.connections.mariadb.database');
$migracion = '2026_12_17_100000_create_ajustes_inventario_trazables';
$tablas = [
    'empresas', 'users', 'empresa_usuario', 'almacenes', 'unidades_medida', 'productos',
    'existencias_almacen', 'operaciones_inventario', 'movimientos_inventario', 'ajustes_inventario',
    'ajustes_inventario_lotes', 'ajustes_inventario_series', 'inventario_lotes', 'inventario_lotes_saldos',
];

$preflight = static function () use ($baseDatos, $migracion, $tablas, $modo): void {
    if (PHP_VERSION !== '8.3.37' || app()->environment() !== 'local'
        || config('database.default') !== 'mariadb'
        || $baseDatos !== 'camdix_erp_concurrency_test_20261207_102010') {
        fwrite(STDERR, "Preflight refused: PHP, environment, connection, or isolated database is not approved.\n");
        exit(2);
    }

    $destino = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS server_version');
    if (($destino->database_name ?? null) !== $baseDatos
        || ! str_contains((string) ($destino->server_version ?? ''), '10.4.32-MariaDB')) {
        fwrite(STDERR, "Preflight refused: connected MariaDB target does not match the approved local environment.\n");
        exit(3);
    }

    $migracionesAplicadas = DB::table('migrations')->where('migration', $migracion)->count();
    $motores = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $baseDatos)
        ->whereIn('TABLE_NAME', $tablas)->where('ENGINE', 'InnoDB')->count();
    if ($migracionesAplicadas !== 1 || $motores !== count($tablas)) {
        fwrite(STDERR, "Preflight refused: the traceable-count migration or required InnoDB tables are missing.\n");
        exit(4);
    }

    if (! in_array($modo, ['--worker-aprobar', '--worker-aprobar-bloqueando'], true)) {
        echo "Preflight OK: PHP 8.3.37, MariaDB 10.4.32, isolated InnoDB schema, and traceable-count migration verified.\n";
    }
};

$preflight();

if (in_array($modo, ['--worker-aprobar', '--worker-aprobar-bloqueando'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $ajusteId = (int) ($argv[4] ?? 0);
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    fwrite(STDOUT, "worker_iniciado\n");
    fflush(STDOUT);

    try {
        if ($modo === '--worker-aprobar-bloqueando') {
            DB::beginTransaction();
            Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
            fwrite(STDOUT, "empresa_bloqueada\n");
            fflush(STDOUT);
            usleep(2_000_000);
        }

        app(InventarioService::class)->aprobarAjuste($empresa, $usuario, $ajusteId, null);

        if (DB::transactionLevel() > 0) {
            DB::commit();
        }
        fwrite(STDOUT, "aprobado\n");
        exit(0);
    } catch (HttpExceptionInterface $exception) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A count-approval worker returned an unexpected HTTP status.\n");
            exit(5);
        }
        fwrite(STDOUT, "rechazado_409\n");
        exit(0);
    } catch (Throwable $exception) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "A count-approval worker failed; diagnostics were withheld.\n");
        exit(6);
    }
}

if ($modo === '--preflight') {
    exit(0);
}

if ($modo !== '--run') {
    fwrite(STDERR, "Usage: mariadb_concurrencia_conteo_trazable.php --preflight|--run\n");
    exit(7);
}

set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, 'Traceable inventory-count concurrency scenario failed: '.get_class($exception)
        .' at '.basename($exception->getFile()).':'.$exception->getLine().".\n");
    foreach (array_slice($exception->getTrace(), 0, 5) as $frame) {
        fwrite(STDERR, '  '.($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? 'unknown')
            .' in '.(isset($frame['file']) ? basename($frame['file']).':'.($frame['line'] ?? '?') : '[internal]')."\n");
    }
    exit(10);
});

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 16);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba conteo concurrente '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$aprobador = User::query()->create([
    'name' => 'Aprobador conteo '.$sufijo,
    'email' => $sufijo.'-aprobador@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$contador = User::query()->create([
    'name' => 'Contador conteo '.$sufijo,
    'email' => $sufijo.'-contador@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->empresaUsuarios()->create(['user_id' => $aprobador->getKey(), 'rol' => 'usuario', 'activo' => true]);
app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $aprobador);
$empresa->empresaUsuarios()->create(['user_id' => $contador->getKey(), 'rol' => 'usuario', 'activo' => true]);

$almacen = $empresa->almacenes()->create([
    'codigo' => 'CT-'.$sufijo,
    'nombre' => 'Almacen de conteo concurrente '.$sufijo,
    'activo' => true,
]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-CT-'.$sufijo,
    'descripcion' => 'Unidad de conteo concurrente',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'CT-'.$sufijo,
    'nombre' => 'Producto de conteo concurrente '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$producto->forceFill(['controla_lotes' => true])->save();

app(InventarioService::class)->registrarSaldoInicial($empresa, $aprobador, [
    'almacen_id' => $almacen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '5.000000',
    'costo_unitario' => '2.0000000000',
    'referencia' => 'CONTEO-RACE-INICIAL-'.$sufijo,
    'lotes' => [
        ['codigo_lote' => 'RACE-A-'.$sufijo, 'cantidad' => '2.000000'],
        ['codigo_lote' => 'RACE-B-'.$sufijo, 'cantidad' => '3.000000'],
    ],
]);

$datosConteo = [
    'almacen_id' => $almacen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad_contada' => '5.000000',
    'lotes' => [
        ['codigo_lote' => 'RACE-A-'.$sufijo, 'cantidad' => '1.000000'],
        ['codigo_lote' => 'RACE-B-'.$sufijo, 'cantidad' => '4.000000'],
    ],
];
$inventario = app(InventarioService::class);
$ajusteA = $inventario->solicitarAjuste($empresa, $contador, $datosConteo);

$crearWorker = static function (string $tipo, array $argumentos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $tipo, ...array_map('strval', $argumentos)],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        throw new RuntimeException('Unable to start a MariaDB count-approval worker.');
    }
    fclose($pipes[0]);
    $inicio = trim((string) fgets($pipes[1]));
    if ($inicio !== 'worker_iniciado') {
        proc_terminate($proceso);
        throw new RuntimeException('A MariaDB count-approval worker did not announce its start.');
    }

    return [$proceso, $pipes[1], $pipes[2]];
};

$argumentos = [$empresa->getKey(), $aprobador->getKey()];
[$primero, $salidaPrimero, $errorPrimero] = $crearWorker('--worker-aprobar-bloqueando', [...$argumentos, $ajusteA->getKey()]);
if (trim((string) fgets($salidaPrimero)) !== 'empresa_bloqueada') {
    proc_terminate($primero);
    throw new RuntimeException('The first worker did not acquire the company row lock.');
}

[$segundo, $salidaSegundo, $errorSegundo] = $crearWorker('--worker-aprobar', [...$argumentos, $ajusteA->getKey()]);
$esperaDetectada = false;
$limite = microtime(true) + 1.5;
while (microtime(true) < $limite) {
    $esperas = DB::table('information_schema.INNODB_LOCK_WAITS')->count();
    if ($esperas > 0) {
        $esperaDetectada = true;
        break;
    }
    usleep(50_000);
}

$recolectar = static function ($proceso, $stdout, $stderr): array {
    $texto = trim((string) stream_get_contents($stdout));
    $error = trim((string) stream_get_contents($stderr));
    fclose($stdout);
    fclose($stderr);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $error !== '') {
        throw new RuntimeException('A MariaDB count-approval worker failed; diagnostics were withheld.');
    }

    return preg_split('/\s+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
};

$resultadoPrimero = $recolectar($primero, $salidaPrimero, $errorPrimero);
$resultadoSegundo = $recolectar($segundo, $salidaSegundo, $errorSegundo);
$serializado = $esperaDetectada;
$ajusteA->refresh();
$operacion = $ajusteA->operacion_id;
$saldosLote = DB::table('inventario_lotes_saldos')->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->get()->keyBy('lote_id');
$loteA = $empresa->lotesInventario()->where('codigo_lote', 'RACE-A-'.$sufijo)->firstOrFail();
$loteB = $empresa->lotesInventario()->where('codigo_lote', 'RACE-B-'.$sufijo)->firstOrFail();
$stock = (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->value('cantidad');
$movimientosAjuste = $operacion === null ? 0 : DB::table('movimientos_inventario')->where('empresa_id', $empresa->getKey())->where('operacion_id', $operacion)->count();
$enlacesOperacion = DB::table('ajustes_inventario')->where('empresa_id', $empresa->getKey())->where('operacion_id', $operacion)->count();

if (! $serializado || $resultadoPrimero !== ['aprobado'] || $resultadoSegundo !== ['rechazado_409']
    || $ajusteA->estado !== 'aprobado'
    || $operacion === null
    || $saldosLote->count() !== 2
    || (string) $saldosLote->get($loteA->getKey())->cantidad !== '1.000000'
    || (string) $saldosLote->get($loteB->getKey())->cantidad !== '4.000000'
    || $stock !== '5.000000' || $movimientosAjuste !== 2 || $enlacesOperacion !== 1) {
    fwrite(STDERR, "Concurrent approvals violated the single-operation or traceable-stock invariant.\n");
    exit(11);
}

echo "MariaDB/InnoDB independent approval workers: one approved; the serialized stale count received HTTP 409.\n";
echo "Both lot balances match the approved count; physical total remains 5.000000 with one linked operation and two traceable movements.\n";
echo "Synthetic company and all count fixtures were retained; no cleanup was performed.\n";
