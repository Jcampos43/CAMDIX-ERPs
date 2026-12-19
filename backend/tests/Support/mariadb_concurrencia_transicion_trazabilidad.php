<?php

use App\Models\Empresa;
use App\Models\InventarioLoteSaldo;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\TransicionTrazabilidadInventarioService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$modo = $argv[1] ?? '';
if (! in_array($modo, ['--preflight', '--run', '--worker-crear', '--worker-reintentar'], true)) {
    fwrite(STDERR, "Usage: mariadb_concurrencia_transicion_trazabilidad.php --preflight|--run\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$baseDatos = (string) config('database.connections.mariadb.database');
$migraciones = [
    '2026_12_16_230000_create_inventario_trazabilidad_tables',
    '2026_12_16_231000_expand_business_quantities_to_six_decimals',
    '2026_12_16_232000_grant_inventario_trazabilidad_permissions',
    '2026_12_16_233000_create_inventario_trazabilidad_transitions',
];
$tablas = [
    'empresas', 'users', 'empresa_usuario', 'almacenes', 'productos', 'unidades_medida',
    'existencias_almacen', 'movimientos_inventario', 'inventario_lotes', 'inventario_lotes_saldos',
    'transiciones_trazabilidad_inventario', 'transiciones_trazabilidad_lotes',
];

$preflight = static function () use ($baseDatos, $migraciones, $tablas): void {
    if (PHP_VERSION !== '8.3.37' || app()->environment() !== 'local'
        || config('database.default') !== 'mariadb'
        || ! preg_match('/^camdix_erp_concurrency_test_[a-zA-Z0-9_]+$/', $baseDatos)) {
        fwrite(STDERR, "Preflight refused: PHP, environment, connection, or database name is not approved.\n");
        exit(3);
    }

    $destino = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS server_version');
    if (($destino->database_name ?? null) !== $baseDatos
        || ! str_contains((string) ($destino->server_version ?? ''), '10.4.32-MariaDB')) {
        fwrite(STDERR, "Preflight refused: connected MariaDB target does not match the approved environment.\n");
        exit(4);
    }

    $motores = DB::table('information_schema.TABLES')
        ->where('TABLE_SCHEMA', $baseDatos)
        ->whereIn('TABLE_NAME', $tablas)
        ->pluck('ENGINE', 'TABLE_NAME')
        ->all();
    foreach ($tablas as $tabla) {
        if (($motores[$tabla] ?? null) !== 'InnoDB') {
            fwrite(STDERR, "Preflight refused: a required table is missing or is not InnoDB.\n");
            exit(5);
        }
    }

    $aplicadas = DB::table('migrations')->whereIn('migration', $migraciones)->pluck('migration')->all();
    if (count(array_intersect($migraciones, $aplicadas)) !== count($migraciones)) {
        fwrite(STDERR, "Preflight refused: required inventory traceability migrations are not applied.\n");
        exit(6);
    }

    echo "Preflight OK: PHP 8.3.37, local MariaDB 10.4.32, isolated concurrency schema, required migrations and InnoDB tables verified.\n";
};

if ($modo === '--preflight') {
    $preflight();
    exit(0);
}

if (in_array($modo, ['--worker-crear', '--worker-reintentar'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $payload = json_decode(base64_decode((string) ($argv[4] ?? ''), true) ?: '', true, flags: JSON_THROW_ON_ERROR);
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    $conexionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
    $inicio = microtime(true);

    try {
        if ($modo === '--worker-crear') {
            DB::beginTransaction();
            $bloqueada = Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
            $resultado = app(TransicionTrazabilidadInventarioService::class)->ejecutar($bloqueada, $usuario, $payload);
            fwrite(STDOUT, 'CREATED:'.$conexionId.':'.$resultado['transicion_id']."\n");
            fflush(STDOUT);
            usleep(1_500_000);
            DB::commit();
        } else {
            fwrite(STDOUT, "RETRY_READY:{$conexionId}\n");
            fflush(STDOUT);
            $resultado = app(TransicionTrazabilidadInventarioService::class)->ejecutar($empresa, $usuario, $payload);
        }

        $esperaMs = (int) round((microtime(true) - $inicio) * 1000);
        fwrite(STDOUT, 'RESULT:'.$modo.':'.$resultado['transicion_id'].':'.($resultado['repetida'] ? 'repeated' : 'created').":{$esperaMs}\n");
        exit(0);
    } catch (Throwable) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "A transition concurrency worker failed; diagnostics were withheld.\n");
        exit(7);
    }
}

$preflight();
$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba transicion trazabilidad '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador transicion trazabilidad '.$sufijo,
    'email' => $sufijo.'@camdix.test',
    'password' => Str::random(40),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-TRZ-'.$sufijo,
    'descripcion' => 'Unidad de prueba concurrente',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'SKU-TRZ-'.$sufijo,
    'nombre' => 'Producto de transicion '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'ALM-TRZ-'.$sufijo,
    'nombre' => 'Almacen de transicion '.$sufijo,
    'activo' => true,
]);
app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '5.000000',
    'costo_unitario' => '2.0000000000',
    'referencia' => 'TRZ-INICIAL-'.$sufijo,
]);

$clave = (string) Str::uuid();
$codigoLote = 'TRZ-LOTE-'.$sufijo;
$payload = [
    'producto_id' => $producto->getKey(),
    'controla_lotes' => true,
    'controla_vencimientos' => true,
    'controla_series' => false,
    'clave_idempotencia' => $clave,
    'motivo' => 'Conteo fisico concurrente de prueba.',
    'detalles' => [[
        'almacen_id' => $almacen->getKey(),
        'cantidad_contada' => '5.000000',
        'lotes' => [[
            'codigo_lote' => $codigoLote,
            'cantidad' => '5.000000',
            'fecha_ingreso' => now()->toDateString(),
            'fecha_vencimiento' => now()->addYear()->toDateString(),
        ]],
    ]],
];
$payloadBase64 = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
$argumentos = [(string) $empresa->getKey(), (string) $usuario->getKey(), $payloadBase64];
$procesos = [];
$crearProceso = static function (string $tipo) use ($argumentos, &$procesos): array {
    $tuberias = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $tipo, ...$argumentos],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start an independent MariaDB transition worker.\n");
        exit(8);
    }
    fclose($tuberias[0]);
    $procesos[] = [$proceso, $tuberias[1], $tuberias[2]];

    return [$proceso, $tuberias[1]];
};

[, $salidaCrear] = $crearProceso('--worker-crear');
$primera = trim((string) fgets($salidaCrear));
if (! preg_match('/^CREATED:(\d+):(\d+)$/', $primera, $creada)) {
    fwrite(STDERR, "The first worker did not create and hold the transition transaction.\n");
    exit(9);
}

[, $salidaReintento] = $crearProceso('--worker-reintentar');
$listo = trim((string) fgets($salidaReintento));
if (! preg_match('/^RETRY_READY:(\d+)$/', $listo, $reintentoListo)
    || $reintentoListo[1] === $creada[1]) {
    fwrite(STDERR, "The second worker did not start on an independent connection.\n");
    exit(10);
}

$esperaDetectada = false;
$limite = microtime(true) + 2.0;
while (microtime(true) < $limite) {
    if ((int) DB::table('information_schema.INNODB_LOCK_WAITS')->count() > 0) {
        $esperaDetectada = true;
        break;
    }
    usleep(25_000);
}

$resultados = [];
foreach ($procesos as [$proceso, $salida, $error]) {
    $texto = trim((string) stream_get_contents($salida));
    $errorTexto = trim((string) stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A transition concurrency worker failed; diagnostics were withheld.\n");
        exit(11);
    }
    if (preg_match('/RESULT:[^\r\n]+/', $texto, $coincidencia) !== 1) {
        fwrite(STDERR, "A transition concurrency worker returned an unexpected result.\n");
        exit(12);
    }
    $resultados[] = $coincidencia[0];
}

$transiciones = DB::table('transiciones_trazabilidad_inventario')
    ->where('empresa_id', $empresa->getKey())
    ->where('clave_idempotencia', $clave)
    ->get();
$lotes = $empresa->lotesInventario()->where('producto_id', $producto->getKey())->where('codigo_lote', $codigoLote)->get();
$saldos = InventarioLoteSaldo::query()->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->get();
$detalles = DB::table('transiciones_trazabilidad_lotes')->where('empresa_id', $empresa->getKey())
    ->where('transicion_id', $creada[2])->get();
$existenciaFinal = (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())->value('cantidad');
$movimientos = $empresa->movimientosInventario()->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())->count();
$serializada = $esperaDetectada;
$resultadoCrearValido = preg_match('/^RESULT:--worker-crear:(\d+):created:\d+$/', $resultados[0] ?? '', $crearConfirmado) === 1;
$resultadoReintentoValido = preg_match('/^RESULT:--worker-reintentar:(\d+):repeated:\d+$/', $resultados[1] ?? '', $reintentoConfirmado) === 1;
$reintentoIdempotente = $resultadoCrearValido && $resultadoReintentoValido
    && $crearConfirmado[1] === (string) $creada[2]
    && $reintentoConfirmado[1] === (string) $creada[2];

if (! $serializada || ! $reintentoIdempotente || $transiciones->count() !== 1 || $lotes->count() !== 1
    || $saldos->count() !== 1 || $detalles->count() !== 1 || $existenciaFinal !== '5.000000'
    || $movimientos !== 1) {
    fwrite(STDERR, "The concurrent traceability transition invariant failed; no fixture cleanup was attempted.\n");
    exit(13);
}

echo "MariaDB/InnoDB independent transition workers: 2; company-row contention observed: yes.\n";
echo "The repeated idempotency key returned the original transition; one transition, lot balance and audit detail remain.\n";
echo "Physical stock and kardex remain unchanged by the traceability transition; synthetic fixtures retained.\n";
