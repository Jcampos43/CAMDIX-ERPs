<?php

use App\Models\Empresa;
use App\Models\ExistenciaAlmacen;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\ReservaInventarioService;
use App\Services\VentaService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) config('database.connections.mariadb.database');
$modo = $argv[1] ?? null;
if (config('database.default') !== 'mariadb'
    || ! str_starts_with($database, 'camdix_erp_concurrency_test_')
    || PHP_VERSION_ID < 80300
    || app()->environment() !== 'local') {
    fwrite(STDERR, "Refusing to run outside local PHP 8.3 MariaDB concurrency test environment.\n");
    exit(2);
}

$destino = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
if (($destino->database_name ?? null) !== $database
    || ! str_contains((string) ($destino->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB server or schema.\n");
    exit(3);
}

$migraciones = DB::table('migrations')->whereIn('migration', [
    '2026_12_17_090000_create_inventario_reservas_tables',
    '2026_12_17_091000_grant_inventario_reservas_permissions',
    '2026_12_17_110000_create_inventario_reserva_trazabilidad_tables',
])->count();
$motoresInnoDb = DB::table('information_schema.tables')
    ->where('table_schema', $database)
    ->whereIn('table_name', [
        'empresas', 'existencias_almacen', 'inventario_reservas', 'inventario_reserva_asignaciones',
        'inventario_lotes', 'inventario_lotes_saldos',
    ])
    ->where('engine', 'InnoDB')
    ->count();

if ($migraciones !== 3 || $motoresInnoDb !== 6) {
    fwrite(STDERR, "Reservation migrations or required InnoDB tables are not ready.\n");
    exit(4);
}

if ($modo === '--preflight') {
    echo "MariaDB 10.4.32/InnoDB reservation preflight passed for the dedicated schema.\n";
    echo 'PHP '.PHP_VERSION."; reservation migrations Ran: {$migraciones}; required InnoDB tables: {$motoresInnoDb}.\n";
    exit(0);
}

if (in_array($modo, ['--worker-reservar', '--worker-salida'], true)) {
    $empresa = Empresa::query()->findOrFail((int) ($argv[2] ?? 0));
    $usuario = User::query()->findOrFail((int) ($argv[3] ?? 0));
    $pedidoId = (int) ($argv[4] ?? 0);
    $detalleId = (int) ($argv[5] ?? 0);
    $almacenId = (int) ($argv[6] ?? 0);
    $productoId = (int) ($argv[7] ?? 0);
    $cantidad = (string) ($argv[8] ?? '');
    $clave = (string) ($argv[9] ?? '');

    fwrite(STDOUT, "solicitud_iniciada\n");
    fflush(STDOUT);
    usleep(300_000);

    try {
        if ($modo === '--worker-reservar') {
            app(ReservaInventarioService::class)->reservar($empresa, $usuario, $pedidoId, $detalleId, [
                'almacen_id' => $almacenId,
                'cantidad' => $cantidad,
                'clave_idempotencia' => $clave,
            ]);
            fwrite(STDOUT, "reserva_confirmada\n");
        } else {
            app(InventarioService::class)->registrarSalida($empresa, $usuario, [
                'almacen_id' => $almacenId,
                'producto_id' => $productoId,
                'cantidad' => $cantidad,
                'referencia' => $clave,
                'observacion' => 'Salida de prueba concurrente con reserva explícita.',
            ]);
            fwrite(STDOUT, "salida_confirmada\n");
        }

        exit(0);
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A reservation concurrency worker returned an unexpected HTTP status.\n");
            exit(5);
        }

        fwrite(STDOUT, $modo === '--worker-reservar' ? "reserva_rechazada\n" : "salida_rechazada\n");
        exit(0);
    } catch (Throwable $exception) {
        fwrite(STDERR, "A reservation concurrency worker failed; diagnostics were withheld.\n");
        exit(6);
    }
}

if ($modo !== '--run') {
    fwrite(STDERR, "Usage: php mariadb_concurrencia_reservas.php --preflight|--run\n");
    exit(7);
}

set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, "Reservation concurrency scenario failed; diagnostics were withheld.\n");
    exit(10);
});

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 16);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia reservas '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador concurrencia reservas',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$tercero = $empresa->terceros()->create([
    'tipo_documento' => '06',
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'razon_social' => 'Cliente de prueba reservas '.$sufijo,
    'es_cliente' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'RSV-'.$sufijo,
    'nombre' => 'Almacen de concurrencia '.$sufijo,
    'activo' => true,
]);

$crearProductoYPedido = static function (string $etiqueta) use ($empresa, $usuario, $tercero, $almacen, $sufijo): array {
    $unidad = $empresa->unidadesMedida()->create([
        'codigo' => 'UND-'.$etiqueta.'-'.$sufijo,
        'descripcion' => 'Unidad de concurrencia',
        'simbolo' => 'und',
        'activo' => true,
    ]);
    $producto = $empresa->productos()->create([
        'unidad_medida_id' => $unidad->getKey(),
        'codigo' => 'RSV-'.$etiqueta.'-'.$sufijo,
        'nombre' => 'Producto de concurrencia '.$etiqueta.' '.$sufijo,
        'tipo' => 'producto',
        'precio_venta' => '1.00',
        'controla_existencias' => true,
        'activo' => true,
    ]);
    app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
        'almacen_id' => $almacen->getKey(),
        'producto_id' => $producto->getKey(),
        'cantidad' => '10.000000',
        'costo_unitario' => '1.0000000000',
        'referencia' => 'RSV-INICIAL-'.$etiqueta.'-'.$sufijo,
    ]);
    $pedido = app(VentaService::class)->crear($empresa, $usuario, [
        'tercero_id' => $tercero->getKey(),
        'fecha' => now()->toDateString(),
        'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '10.000000']],
    ]);
    app(VentaService::class)->aprobar($empresa, $usuario, (int) $pedido->getKey());
    $detalle = $pedido->detalles()->firstOrFail();

    return [$producto, $pedido, $detalle];
};

$crearTrabajador = static function (string $tipo, array $argumentos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $tipo, ...array_map('strval', $argumentos)],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        throw new RuntimeException('Unable to start a reservation concurrency worker.');
    }
    fclose($pipes[0]);
    $inicio = trim((string) fgets($pipes[1]));
    if ($inicio !== 'solicitud_iniciada') {
        proc_terminate($proceso);
        throw new RuntimeException('A reservation concurrency worker did not announce its start.');
    }

    return [$proceso, $pipes[1], $pipes[2]];
};

$ejecutarDuelo = static function (array $trabajos) use ($crearTrabajador): array {
    $procesos = [];
    try {
        foreach ($trabajos as [$modoTrabajador, $argumentos]) {
            $procesos[] = $crearTrabajador($modoTrabajador, $argumentos);
        }

        $resultados = [];
        foreach ($procesos as [$proceso, $salida, $error]) {
            $resultado = trim((string) stream_get_contents($salida));
            $errorTexto = trim((string) stream_get_contents($error));
            fclose($salida);
            fclose($error);
            $codigo = proc_close($proceso);
            if ($codigo !== 0 || $errorTexto !== '' || ! in_array($resultado, ['reserva_confirmada', 'reserva_rechazada', 'salida_confirmada', 'salida_rechazada'], true)) {
                throw new RuntimeException('A reservation concurrency worker failed; diagnostics were withheld.');
            }
            $resultados[] = $resultado;
        }

        return $resultados;
    } finally {
        foreach ($procesos as [$proceso, $salida, $error]) {
            if (is_resource($proceso)) {
                @fclose($salida);
                @fclose($error);
                @proc_terminate($proceso);
                @proc_close($proceso);
            }
        }
    }
};

[$productoReserva, $pedidoReserva, $detalleReserva] = $crearProductoYPedido('DOBLE');
$baseArgumentos = [
    $empresa->getKey(), $usuario->getKey(), $pedidoReserva->getKey(), $detalleReserva->getKey(),
    $almacen->getKey(), $productoReserva->getKey(), '7.000000',
];
$resultadoReservas = $ejecutarDuelo([
    ['--worker-reservar', [...$baseArgumentos, 'RACE-RESERVA-A-'.$sufijo]],
    ['--worker-reservar', [...$baseArgumentos, 'RACE-RESERVA-B-'.$sufijo]],
]);
sort($resultadoReservas);
$esperadoReservas = ['reserva_confirmada', 'reserva_rechazada'];
sort($esperadoReservas);
$reservasActivas = DB::table('inventario_reservas')
    ->where('empresa_id', $empresa->getKey())
    ->where('pedido_venta_id', $pedidoReserva->getKey())
    ->whereIn('estado', ['activa', 'parcial'])
    ->get();
$totalReservado = BigDecimal::zero();
foreach ($reservasActivas as $reserva) {
    $totalReservado = $totalReservado->plus(
        BigDecimal::of((string) $reserva->cantidad_reservada)
            ->minus((string) $reserva->cantidad_consumida)
            ->minus((string) $reserva->cantidad_liberada)
    );
}
$stockReserva = BigDecimal::of((string) ExistenciaAlmacen::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $productoReserva->getKey())
    ->value('cantidad'));

if ($resultadoReservas !== $esperadoReservas
    || $reservasActivas->count() !== 1
    || ! $totalReservado->isEqualTo('7.000000')
    || ! $stockReserva->isEqualTo('10.000000')
    || ! $stockReserva->minus($totalReservado)->isEqualTo('3.000000')) {
    fwrite(STDERR, "Concurrent reservations failed the quantity and available-stock invariant.\n");
    exit(8);
}

[$productoSalida, $pedidoSalida, $detalleSalida] = $crearProductoYPedido('SALIDA');
$baseArgumentosSalida = [
    $empresa->getKey(), $usuario->getKey(), $pedidoSalida->getKey(), $detalleSalida->getKey(),
    $almacen->getKey(), $productoSalida->getKey(), '7.000000',
];
$resultadoSalida = $ejecutarDuelo([
    ['--worker-reservar', [...$baseArgumentosSalida, 'RACE-RESERVA-SALIDA-'.$sufijo]],
    ['--worker-salida', [...$baseArgumentosSalida, 'RACE-SALIDA-FISICA-'.$sufijo]],
]);
sort($resultadoSalida);
$esperadosSalida = ['reserva_confirmada', 'salida_rechazada'];
if ($resultadoSalida !== $esperadosSalida) {
    $esperadosSalida = ['reserva_rechazada', 'salida_confirmada'];
}
sort($esperadosSalida);
$stockFinal = BigDecimal::of((string) ExistenciaAlmacen::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $productoSalida->getKey())
    ->value('cantidad'));
$reservadoFinal = app(ReservaInventarioService::class)
    ->sumarReservas((int) $empresa->getKey(), (int) $almacen->getKey(), (int) $productoSalida->getKey());

if ($resultadoSalida !== $esperadosSalida || ! $stockFinal->minus($reservadoFinal)->isEqualTo('3.000000')) {
    fwrite(STDERR, "Concurrent reservation versus output failed the physical/available stock invariant.\n");
    exit(9);
}

$unidadTrazable = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-LOTE-'.$sufijo,
    'descripcion' => 'Unidad de producto trazable',
    'simbolo' => 'und',
    'activo' => true,
]);
$productoTrazable = $empresa->productos()->create([
    'unidad_medida_id' => $unidadTrazable->getKey(),
    'codigo' => 'RSV-LOTE-'.$sufijo,
    'nombre' => 'Producto trazable de concurrencia '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'controla_lotes' => true,
    'controla_vencimientos' => true,
    'activo' => true,
]);
app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(),
    'producto_id' => $productoTrazable->getKey(),
    'cantidad' => '10.000000',
    'costo_unitario' => '1.0000000000',
    'referencia' => 'RSV-INICIAL-LOTE-'.$sufijo,
    'lotes' => [[
        'codigo_lote' => 'LOT-'.$sufijo,
        'cantidad' => '10.000000',
        'fecha_ingreso' => now()->toDateString(),
        'fecha_vencimiento' => now()->addYear()->toDateString(),
    ]],
]);
$pedidoTrazable = app(VentaService::class)->crear($empresa, $usuario, [
    'tercero_id' => $tercero->getKey(),
    'fecha' => now()->toDateString(),
    'detalles' => [['producto_id' => $productoTrazable->getKey(), 'cantidad' => '10.000000']],
]);
app(VentaService::class)->aprobar($empresa, $usuario, (int) $pedidoTrazable->getKey());
$detalleTrazable = $pedidoTrazable->detalles()->firstOrFail();
$argumentosTrazables = [
    $empresa->getKey(), $usuario->getKey(), $pedidoTrazable->getKey(), $detalleTrazable->getKey(),
    $almacen->getKey(), $productoTrazable->getKey(), '7.000000',
];
$resultadoTrazable = $ejecutarDuelo([
    ['--worker-reservar', [...$argumentosTrazables, 'RACE-LOTE-A-'.$sufijo]],
    ['--worker-reservar', [...$argumentosTrazables, 'RACE-LOTE-B-'.$sufijo]],
]);
sort($resultadoTrazable);
$esperadoTrazable = ['reserva_confirmada', 'reserva_rechazada'];
sort($esperadoTrazable);
$asignacionesTrazables = DB::table('inventario_reserva_asignaciones as a')
    ->join('inventario_reservas as r', function ($join): void {
        $join->on('r.empresa_id', '=', 'a.empresa_id')->on('r.id', '=', 'a.reserva_id');
    })
    ->where('a.empresa_id', $empresa->getKey())
    ->where('r.pedido_venta_id', $pedidoTrazable->getKey())
    ->whereRaw('a.cantidad_reservada > a.cantidad_consumida + a.cantidad_liberada')
    ->get();
$cantidadTrazableReservada = BigDecimal::zero();
foreach ($asignacionesTrazables as $asignacion) {
    $cantidadTrazableReservada = $cantidadTrazableReservada->plus(
        BigDecimal::of((string) $asignacion->cantidad_reservada)
            ->minus((string) $asignacion->cantidad_consumida)
            ->minus((string) $asignacion->cantidad_liberada)
    );
}
$saldoFisicoTrazable = BigDecimal::of((string) ExistenciaAlmacen::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $productoTrazable->getKey())
    ->value('cantidad'));

if ($resultadoTrazable !== $esperadoTrazable
    || $asignacionesTrazables->count() !== 1
    || ! $cantidadTrazableReservada->isEqualTo('7.000000')
    || ! $saldoFisicoTrazable->isEqualTo('10.000000')) {
    fwrite(STDERR, "Concurrent lot reservations did not retain one exclusive physical allocation.\n");
    exit(11);
}

echo "Independent MariaDB/InnoDB connections: concurrent reservation versus reservation serialized; one accepted and one rejected.\n";
echo "Concurrent reservation versus physical output: exactly one accepted; free stock remains 3.000000.\n";
echo "Concurrent reservations of the same FEFO lot: one accepted, one rejected, and exactly one active identity allocation remains.\n";
echo "Synthetic company and all test fixtures were retained; no cleanup was performed.\n";
