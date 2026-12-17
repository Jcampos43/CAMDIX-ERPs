<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\InventarioService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$baseEsperada = 'camdix_erp_concurrency_test_20261207_102010';
$baseConfigurada = (string) config('database.connections.mariadb.database');
$modo = $argv[1] ?? null;

if (config('database.default') !== 'mariadb'
    || $baseConfigurada !== $baseEsperada
    || PHP_VERSION_ID !== 80337
    || app()->environment() !== 'local') {
    fwrite(STDERR, "Refusing to run outside the dedicated local PHP 8.3 MariaDB concurrency schema.\n");
    exit(2);
}

$destino = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
if (($destino->database_name ?? null) !== $baseEsperada
    || ! str_contains((string) ($destino->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB server or schema.\n");
    exit(3);
}

$migraciones = DB::table('migrations')->whereIn('migration', [
    '2026_12_04_210000_create_inventario_tables',
    '2026_12_16_233000_create_inventario_trazabilidad_transitions',
])->count();
$tablas = DB::table('information_schema.tables')
    ->where('table_schema', $baseEsperada)
    ->whereIn('table_name', [
        'empresas', 'empresa_usuario', 'almacenes', 'unidades_medida', 'productos',
        'existencias_almacen', 'operaciones_inventario', 'movimientos_inventario',
        'operaciones_inventario_idempotencias',
    ])
    ->where('engine', 'InnoDB')
    ->count();

if ($migraciones !== 2 || $tablas !== 9) {
    fwrite(STDERR, "Required inventory migrations or InnoDB tables are not ready.\n");
    exit(4);
}

if ($modo === '--preflight') {
    echo "MariaDB 10.4.32/InnoDB transfer concurrency preflight passed for the dedicated schema.\n";
    echo 'PHP '.PHP_VERSION."; required migrations Ran: {$migraciones}; required InnoDB tables: {$tablas}.\n";
    echo "The run mode inserts fictitious fixtures and does not clean or restore any data.\n";
    exit(0);
}

if ($modo === '--worker') {
    $empresa = Empresa::query()->findOrFail((int) ($argv[2] ?? 0));
    $usuario = User::query()->findOrFail((int) ($argv[3] ?? 0));
    $almacenOrigenId = (int) ($argv[4] ?? 0);
    $almacenDestinoId = (int) ($argv[5] ?? 0);
    $productoId = (int) ($argv[6] ?? 0);
    $clave = (string) ($argv[7] ?? '');
    $sufijo = (string) ($argv[8] ?? '');

    fwrite(STDOUT, "worker_preparado\n");
    fflush(STDOUT);
    usleep(300_000);

    try {
        $resultado = app(InventarioService::class)->transferir($empresa, $usuario, [
            'almacen_origen_id' => $almacenOrigenId,
            'almacen_destino_id' => $almacenDestinoId,
            'producto_id' => $productoId,
            'cantidad' => '2.000000',
            'clave_idempotencia' => $clave,
            'referencia' => 'RACE-TRASLADO-'.$sufijo,
        ]);
        fwrite(STDOUT, $resultado['repetida'] ? "traslado_repetido\n" : "traslado_creado\n");
        exit(0);
    } catch (Throwable $exception) {
        fwrite(STDERR, "A transfer concurrency worker failed; diagnostics were withheld.\n");
        exit(5);
    }
}

if ($modo !== '--run') {
    fwrite(STDERR, "Usage: mariadb_concurrencia_traslados.php --preflight|--run\n");
    exit(6);
}

set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, "Transfer concurrency scenario failed; diagnostics were withheld.\n");
    exit(10);
});

$etapa = 'crear_empresa';
set_exception_handler(static function (Throwable $exception) use (&$etapa): never {
    fwrite(STDERR, 'Transfer concurrency scenario failed at '.$etapa.' ('.get_class($exception).', code '.$exception->getCode()."); diagnostics withheld.\n");
    exit(10);
});

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 16);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia traslados '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$etapa = 'crear_usuario_y_membresia';
$usuario = User::query()->create([
    'name' => 'Operador concurrencia traslados',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$etapa = 'crear_catalogos_y_saldo';
$origen = $empresa->almacenes()->create([
    'codigo' => 'TR-O-'.$sufijo,
    'nombre' => 'Origen concurrencia '.$sufijo,
    'activo' => true,
]);
$destino = $empresa->almacenes()->create([
    'codigo' => 'TR-D-'.$sufijo,
    'nombre' => 'Destino concurrencia '.$sufijo,
    'activo' => true,
]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'TR-U-'.$sufijo,
    'descripcion' => 'Unidad de concurrencia',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'TR-P-'.$sufijo,
    'nombre' => 'Producto concurrencia '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $origen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '10.000000',
    'costo_unitario' => '2.0000000000',
    'referencia' => 'TR-INICIAL-'.$sufijo,
]);

$etapa = 'iniciar_trabajadores';
$clave = (string) Str::uuid();
$argumentos = [
    (string) $empresa->getKey(), (string) $usuario->getKey(),
    (string) $origen->getKey(), (string) $destino->getKey(),
    (string) $producto->getKey(), $clave, $sufijo,
];
$procesos = [];
foreach ([1, 2] as $_) {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, '--worker', ...$argumentos],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        throw new RuntimeException('Unable to start a transfer concurrency worker.');
    }
    fclose($pipes[0]);
    if (trim((string) fgets($pipes[1])) !== 'worker_preparado') {
        proc_terminate($proceso);
        throw new RuntimeException('A transfer worker did not announce its start.');
    }
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];
}

$resultados = [];
$etapa = 'recibir_trabajadores';
foreach ($procesos as [$proceso, $salida, $error]) {
    $resultado = trim((string) stream_get_contents($salida));
    $errorTexto = trim((string) stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '' || ! in_array($resultado, ['traslado_creado', 'traslado_repetido'], true)) {
        throw new RuntimeException('A transfer concurrency worker returned an unexpected result.');
    }
    $resultados[] = $resultado;
}

$etapa = 'verificar_integridad';
sort($resultados);
if ($resultados !== ['traslado_creado', 'traslado_repetido']) {
    throw new RuntimeException('Concurrent idempotent transfers did not resolve to one creation and one replay.');
}

$cantidadOperaciones = $empresa->operacionesInventario()->where('tipo', 'transferencia')->count();
$operacion = $empresa->operacionesInventario()->where('tipo', 'transferencia')->firstOrFail();
$movimientos = $operacion->movimientos()->count();
$claves = DB::table('operaciones_inventario_idempotencias')
    ->where('empresa_id', $empresa->getKey())
    ->where('clave_idempotencia', $clave)
    ->count();
$existenciaOrigen = DB::table('existencias_almacen')
    ->where('empresa_id', $empresa->getKey())->where('almacen_id', $origen->getKey())->where('producto_id', $producto->getKey())
    ->value('cantidad');
$existenciaDestino = DB::table('existencias_almacen')
    ->where('empresa_id', $empresa->getKey())->where('almacen_id', $destino->getKey())->where('producto_id', $producto->getKey())
    ->value('cantidad');

if ($cantidadOperaciones !== 1 || $movimientos !== 2 || $claves !== 1
    || BigDecimal::of((string) $existenciaOrigen)->compareTo(BigDecimal::of('8')) !== 0
    || BigDecimal::of((string) $existenciaDestino)->compareTo(BigDecimal::of('2')) !== 0) {
    throw new RuntimeException('Transfer concurrency integrity assertions failed.');
}

echo "Concurrent duplicate transfer passed: one immutable operation, two inventory movements, one idempotency record.\n";
echo 'Fictitious fixtures retained in '.$baseEsperada."; no data was deleted.\n";
