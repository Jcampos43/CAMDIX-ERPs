<?php

use App\Http\Controllers\Api\InventarioController;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$modo = $argv[1] ?? '';
if (! in_array($modo, ['--preflight', '--run', '--worker-lock', '--worker-write'], true)) {
    fwrite(STDERR, "Usage: mariadb_concurrencia_niveles_stock.php --preflight|--run\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$baseDatos = (string) config('database.connections.mariadb.database');
$migracionesNecesarias = [
    '2026_12_16_140000_create_inventario_niveles_stock_table',
    '2026_12_16_141000_grant_inventario_niveles_permission',
];
$tablas = array_values(array_unique([
    'empresas', 'users', 'empresa_usuario', 'almacenes', 'productos', 'unidades_medida',
    'inventario_niveles_stock', config('permission.table_names.permissions'),
    config('permission.table_names.model_has_permissions'),
]));

$preflight = static function () use ($baseDatos, $migracionesNecesarias, $tablas): void {
    if (PHP_VERSION !== '8.3.37' || app()->environment() !== 'local'
        || config('database.default') !== 'mariadb'
        || ! preg_match('/^camdix_erp_concurrency_test_[a-zA-Z0-9_]+$/', $baseDatos)) {
        fwrite(STDERR, "Preflight refused: PHP, environment, connection, or database name is not approved.\n");
        exit(3);
    }

    $destino = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS server_version');
    if (($destino->database_name ?? null) !== $baseDatos
        || ! str_contains((string) ($destino->server_version ?? ''), '10.4.32-MariaDB')) {
        fwrite(STDERR, "Preflight refused: the connected MariaDB target does not match the approved environment.\n");
        exit(4);
    }

    $motor = DB::table('information_schema.TABLES')
        ->where('TABLE_SCHEMA', $baseDatos)
        ->whereIn('TABLE_NAME', $tablas)
        ->pluck('ENGINE', 'TABLE_NAME')
        ->all();
    foreach ($tablas as $tabla) {
        if (($motor[$tabla] ?? null) !== 'InnoDB') {
            fwrite(STDERR, "Preflight refused: a required table is missing or is not InnoDB.\n");
            exit(5);
        }
    }

    $aplicadas = DB::table('migrations')->whereIn('migration', $migracionesNecesarias)->pluck('migration')->all();
    if (count(array_intersect($migracionesNecesarias, $aplicadas)) !== count($migracionesNecesarias)) {
        fwrite(STDERR, "Preflight refused: the additive stock-level migrations are not both applied.\n");
        exit(6);
    }

    $columnas = DB::table('information_schema.COLUMNS')
        ->where('TABLE_SCHEMA', $baseDatos)
        ->where('TABLE_NAME', 'inventario_niveles_stock')
        ->pluck('COLUMN_NAME')
        ->all();
    foreach (['empresa_id', 'almacen_id', 'producto_id', 'cantidad_minima', 'cantidad_maxima'] as $columna) {
        if (! in_array($columna, $columnas, true)) {
            fwrite(STDERR, "Preflight refused: an expected stock-level column is missing.\n");
            exit(7);
        }
    }

    $indiceUnico = DB::table('information_schema.STATISTICS')
        ->where('TABLE_SCHEMA', $baseDatos)
        ->where('TABLE_NAME', 'inventario_niveles_stock')
        ->where('INDEX_NAME', 'inventario_nivel_stock_empresa_almacen_producto_unq')
        ->orderBy('SEQ_IN_INDEX')
        ->pluck('COLUMN_NAME')
        ->all();
    if ($indiceUnico !== ['empresa_id', 'almacen_id', 'producto_id']) {
        fwrite(STDERR, "Preflight refused: the expected tenant-scoped unique index is missing.\n");
        exit(8);
    }

    $filasFk = DB::table('information_schema.KEY_COLUMN_USAGE')
        ->select(['CONSTRAINT_NAME', 'COLUMN_NAME', 'REFERENCED_TABLE_NAME', 'REFERENCED_COLUMN_NAME'])
        ->where('TABLE_SCHEMA', $baseDatos)
        ->where('TABLE_NAME', 'inventario_niveles_stock')
        ->whereIn('CONSTRAINT_NAME', [
            'inventario_nivel_stock_almacen_empresa_fk',
            'inventario_nivel_stock_producto_empresa_fk',
        ])
        ->orderBy('CONSTRAINT_NAME')
        ->orderBy('ORDINAL_POSITION')
        ->get();
    $fksActuales = [];
    foreach ($filasFk as $fila) {
        $fksActuales[$fila->CONSTRAINT_NAME][] = $fila->COLUMN_NAME.'->'.$fila->REFERENCED_TABLE_NAME.'.'.$fila->REFERENCED_COLUMN_NAME;
    }
    $fksEsperadas = [
        'inventario_nivel_stock_almacen_empresa_fk' => ['empresa_id->almacenes.empresa_id', 'almacen_id->almacenes.id'],
        'inventario_nivel_stock_producto_empresa_fk' => ['empresa_id->productos.empresa_id', 'producto_id->productos.id'],
    ];
    $reglasBorrado = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
        ->where('CONSTRAINT_SCHEMA', $baseDatos)
        ->whereIn('CONSTRAINT_NAME', array_keys($fksEsperadas))
        ->pluck('DELETE_RULE', 'CONSTRAINT_NAME')
        ->all();
    $reglasBorradoEsperadas = array_fill_keys(array_keys($fksEsperadas), 'RESTRICT');
    ksort($reglasBorrado);
    ksort($reglasBorradoEsperadas);
    if ($fksActuales !== $fksEsperadas || $reglasBorrado !== $reglasBorradoEsperadas) {
        fwrite(STDERR, "Preflight refused: expected company-scoped foreign keys or RESTRICT delete rules are missing.\n");
        exit(8);
    }

    if (! DB::table(config('permission.table_names.permissions'))
        ->where('name', 'inventario.niveles.gestionar')
        ->where('guard_name', 'web')
        ->exists()) {
        fwrite(STDERR, "Preflight refused: the stock-level permission is not installed.\n");
        exit(9);
    }

    echo "Preflight OK: PHP 8.3.37, local MariaDB 10.4.32, isolated concurrency schema, required migrations and InnoDB tables verified.\n";
};

$guardarNivel = static function (int $empresaId, int $usuarioId, int $almacenId, int $productoId, string $minimo, string $maximo): void {
    app(PermissionRegistrar::class)->setPermissionsTeamId($empresaId);
    Auth::shouldUse('web');
    Auth::guard('web')->setUser(User::query()->findOrFail($usuarioId));

    $request = Request::create('/api/inventario/niveles/'.$almacenId.'/'.$productoId, 'PUT', [
        'cantidad_minima' => $minimo,
        'cantidad_maxima' => $maximo,
    ]);
    $request->attributes->set('empresa_actual', Empresa::query()->findOrFail($empresaId));
    $request->setUserResolver(fn (): User => Auth::guard('web')->user());

    $response = app(InventarioController::class)->guardarNivelStock($request, (string) $almacenId, (string) $productoId);
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException('The stock-level controller returned an unexpected status.');
    }
};

if (in_array($modo, ['--worker-lock', '--worker-write'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $almacenId = (int) ($argv[4] ?? 0);
    $productoId = (int) ($argv[5] ?? 0);
    $minimo = (string) ($argv[6] ?? '');
    $maximo = (string) ($argv[7] ?? '');
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;

    try {
        if ($modo === '--worker-lock') {
            DB::beginTransaction();
            Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
            fwrite(STDOUT, "LOCKED:{$connectionId}\n");
            fflush(STDOUT);
            $guardarNivel($empresaId, $usuarioId, $almacenId, $productoId, $minimo, $maximo);
            fwrite(STDOUT, "WRITE_A_OK\n");
            fflush(STDOUT);
            usleep(1_500_000);
            DB::commit();
        } else {
            fwrite(STDOUT, "WRITER_READY:{$connectionId}\n");
            fflush(STDOUT);
            $inicioEscritura = microtime(true);
            $guardarNivel($empresaId, $usuarioId, $almacenId, $productoId, $minimo, $maximo);
            $milisegundos = (int) round((microtime(true) - $inicioEscritura) * 1000);
        }

        fwrite(STDOUT, isset($milisegundos) ? "WRITE_OK:{$milisegundos}\n" : "WRITE_OK\n");
        exit(0);
    } catch (Throwable $exception) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($exception instanceof HttpExceptionInterface) {
            fwrite(STDERR, 'HTTP '.$exception->getStatusCode()."\n");
        } else {
            fwrite(STDERR, "Worker failed; diagnostics were withheld.\n");
        }
        exit(10);
    }
}

if ($modo === '--preflight') {
    $preflight();
    exit(0);
}

$preflight();
$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrente niveles '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador de prueba niveles '.$sufijo,
    'email' => $sufijo.'@camdix.test',
    'password' => Str::random(40),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'RACE-'.$sufijo,
    'descripcion' => 'Unidad de prueba concurrente',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'RACE-'.$sufijo,
    'nombre' => 'Producto de prueba concurrente '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'RACE-'.$sufijo,
    'nombre' => 'Almacén de prueba concurrente '.$sufijo,
    'activo' => true,
]);
$permiso = app(config('permission.models.permission'))::findByName('inventario.niveles.gestionar', 'web');
app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->getKey());
$usuario->givePermissionTo($permiso);

$argumentos = [
    (string) $empresa->getKey(), (string) $usuario->getKey(),
    (string) $almacen->getKey(), (string) $producto->getKey(),
];
$procesos = [];
$crearProceso = static function (string $modoWorker, string $minimo, string $maximo) use ($argumentos, &$procesos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $modoWorker, ...$argumentos, $minimo, $maximo],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start an independent MariaDB worker.\n");
        exit(11);
    }
    fclose($pipes[0]);
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];

    return [$proceso, $pipes[1]];
};

[, $salidaA] = $crearProceso('--worker-lock', '1.000001', '11.000001');
if (! str_starts_with(trim((string) fgets($salidaA)), 'LOCKED:')) {
    fwrite(STDERR, "The first worker did not acquire the company row lock.\n");
    exit(12);
}
if (trim((string) fgets($salidaA)) !== 'WRITE_A_OK') {
    fwrite(STDERR, "The first concurrent controller write failed.\n");
    exit(13);
}

[, $salidaB] = $crearProceso('--worker-write', '2.000002', '22.000002');
if (! str_starts_with(trim((string) fgets($salidaB)), 'WRITER_READY:')) {
    fwrite(STDERR, "The second worker did not begin its independent write.\n");
    exit(14);
}

$esperaDetectada = false;
$limite = microtime(true) + 1.0;
while (microtime(true) < $limite) {
    $espera = (int) DB::table('information_schema.INNODB_LOCK_WAITS')->count();
    if ($espera > 0) {
        $esperaDetectada = true;
        break;
    }
    usleep(25_000);
}

$resultados = [];
$milisegundosEscrituraB = null;
foreach ($procesos as [$proceso, $salida, $error]) {
    $texto = trim(stream_get_contents($salida));
    $errorTexto = trim(stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A concurrent writer failed; diagnostics were withheld.\n");
        exit(15);
    }
    $resultados[] = $texto;
    if (preg_match('/WRITE_OK:(\d+)/', $texto, $coincidencia) === 1) {
        $milisegundosEscrituraB = (int) $coincidencia[1];
    }
}

$niveles = DB::table('inventario_niveles_stock')
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())
    ->get();
$nivel = $niveles->first();
$serializacionConfirmada = $esperaDetectada || ($milisegundosEscrituraB !== null && $milisegundosEscrituraB >= 1_000);
if (! $serializacionConfirmada || $niveles->count() !== 1 || $nivel === null
    || (string) $nivel->cantidad_minima !== '2.000002'
    || (string) $nivel->cantidad_maxima !== '22.000002') {
    fwrite(STDERR, 'The concurrent upsert invariant failed (serialization='.($serializacionConfirmada ? 'yes' : 'no')
        .', rows='.$niveles->count().', final-values='.(string) ($nivel->cantidad_minima ?? 'missing')
        .'/'.(string) ($nivel->cantidad_maxima ?? 'missing').").\n");
    exit(16);
}

echo 'MariaDB/InnoDB independent writers: 2; lock serialization observed: '.($esperaDetectada ? 'lock table' : 'write duration')."\n";
if ($milisegundosEscrituraB !== null) {
    echo "Second writer elapsed: {$milisegundosEscrituraB} ms\n";
}
echo "Both controller writes committed in serial order; exactly one tenant/warehouse/product row remains.\n";
echo "Final six-decimal limits: 2.000002 / 22.000002. Synthetic fixtures were retained; no cleanup was performed.\n";
