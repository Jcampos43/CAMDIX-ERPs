<?php

use App\Models\Empresa;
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

$baseEsperada = 'camdix_erp_pruebas_traslados_20261217';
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
    '2026_12_17_160000_expand_inventario_quantity_precision',
    '2026_12_17_161000_create_traslados_inventario_tables',
])->count();
$tablas = DB::table('information_schema.tables')
    ->where('table_schema', $baseEsperada)
    ->whereIn('table_name', [
        'empresas', 'empresa_usuario', 'almacenes', 'productos', 'existencias_almacen',
        'operaciones_inventario', 'movimientos_inventario', 'operaciones_inventario_idempotencias',
        'traslados_inventario', 'traslados_inventario_recepciones',
    ])
    ->where('engine', 'InnoDB')
    ->count();

if ($migraciones !== 2 || $tablas !== 10) {
    fwrite(STDERR, "Required transfer-in-transit migrations or InnoDB tables are not ready.\n");
    exit(4);
}

if ($modo === '--preflight') {
    echo "MariaDB 10.4.32/InnoDB in-transit receipt concurrency preflight passed for the dedicated schema.\n";
    echo 'PHP '.PHP_VERSION."; required migrations Ran: {$migraciones}; required InnoDB tables: {$tablas}.\n";
    echo "Run mode inserts fictitious fixtures and preserves them; it does not clean or restore data.\n";
    exit(0);
}

if ($modo === '--worker') {
    $empresa = Empresa::query()->findOrFail((int) ($argv[2] ?? 0));
    $usuario = User::query()->findOrFail((int) ($argv[3] ?? 0));
    $trasladoId = (int) ($argv[4] ?? 0);
    $cantidad = (string) ($argv[5] ?? '');
    $clave = (string) ($argv[6] ?? '');

    fwrite(STDOUT, "worker_preparado\n");
    fflush(STDOUT);
    usleep(300_000);

    try {
        $resultado = app(InventarioService::class)->recibirTrasladoEnTransito($empresa, $usuario, $trasladoId, $cantidad, $clave);
        fwrite(STDOUT, $resultado['repetida'] ? "recepcion_repetida\n" : "recepcion_creada\n");
        exit(0);
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A transfer receipt worker returned an unexpected HTTP status.\n");
            exit(5);
        }
        fwrite(STDOUT, "recepcion_rechazada\n");
        exit(0);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'A transfer receipt concurrency worker failed ('.get_class($exception).', code '.$exception->getCode().', '.basename($exception->getFile()).':'.$exception->getLine().").\n");
        exit(6);
    }
}

if ($modo !== '--run') {
    fwrite(STDERR, "Usage: mariadb_concurrencia_traslados_en_transito.php --preflight|--run\n");
    exit(7);
}

$etapa = 'crear_empresa';
set_exception_handler(static function (Throwable $exception) use (&$etapa): never {
    $detalleSeguro = $exception instanceof RuntimeException ? ' ('.$exception->getMessage().')' : '';
    fwrite(STDERR, 'In-transit receipt concurrency scenario failed at '.$etapa.' ('.get_class($exception).', code '.$exception->getCode().')'.$detalleSeguro.". Diagnostics withheld.\n");
    exit(10);
});

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 16);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia recepción tránsito '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador concurrencia recepción tránsito',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$origen = $empresa->almacenes()->create(['codigo' => 'RI-O-'.$sufijo, 'nombre' => 'Origen tránsito '.$sufijo, 'activo' => true]);
$destino = $empresa->almacenes()->create(['codigo' => 'RI-D-'.$sufijo, 'nombre' => 'Destino tránsito '.$sufijo, 'activo' => true]);
$unidad = $empresa->unidadesMedida()->create(['codigo' => 'RI-U-'.$sufijo, 'descripcion' => 'Unidad concurrencia tránsito', 'simbolo' => 'und', 'activo' => true]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'RI-P-'.$sufijo,
    'nombre' => 'Producto concurrencia tránsito '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$inventario = app(InventarioService::class);
$inventario->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $origen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '4.000000',
    'costo_unitario' => '5.2500000000',
    'referencia' => 'RI-INICIAL-'.$sufijo,
]);
$traslado = $inventario->transferirEnTransito($empresa, $usuario, [
    'almacen_origen_id' => $origen->getKey(),
    'almacen_destino_id' => $destino->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '4.000000',
    'clave_idempotencia' => (string) Str::uuid(),
    'referencia' => 'RI-ENVIO-'.$sufijo,
])['traslado'];

$ejecutarCarrera = static function (int $trasladoId, string $cantidad, array $claves) use ($empresa, $usuario): array {
    $procesos = [];
    foreach ($claves as $clave) {
        $pipes = [];
        $proceso = proc_open(
            [PHP_BINARY, __FILE__, '--worker', (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $trasladoId, $cantidad, $clave],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2)
        );
        if (! is_resource($proceso)) {
            throw new RuntimeException('Unable to start an in-transit receipt concurrency worker.');
        }
        fclose($pipes[0]);
        if (trim((string) fgets($pipes[1])) !== 'worker_preparado') {
            proc_terminate($proceso);
            throw new RuntimeException('A receipt worker did not announce its start.');
        }
        $procesos[] = [$proceso, $pipes[1], $pipes[2]];
    }

    $resultados = [];
    foreach ($procesos as [$proceso, $salida, $error]) {
        $resultado = trim((string) stream_get_contents($salida));
        $errorTexto = trim((string) stream_get_contents($error));
        fclose($salida);
        fclose($error);
        $codigo = proc_close($proceso);
        if ($codigo !== 0 || $errorTexto !== '' || ! in_array($resultado, ['recepcion_creada', 'recepcion_repetida', 'recepcion_rechazada'], true)) {
            throw new RuntimeException('A receipt worker returned an unexpected result (status '.$codigo.', result '.$resultado.', stderr '.($errorTexto === '' ? 'empty' : $errorTexto).').');
        }
        $resultados[] = $resultado;
    }

    return $resultados;
};

$etapa = 'carrera_sobre_recepcion_disponible';
$resultadosExceso = $ejecutarCarrera((int) $traslado->getKey(), '3.000000', [(string) Str::uuid(), (string) Str::uuid()]);
sort($resultadosExceso);
if ($resultadosExceso !== ['recepcion_creada', 'recepcion_rechazada']) {
    throw new RuntimeException('Concurrent partial receipts exceeded the pending quantity: '.implode(',', $resultadosExceso).'.');
}

$recibidoTrasCarrera = (string) $empresa->trasladosInventario()->whereKey($traslado->getKey())->value('cantidad_recibida');
if (BigDecimal::of($recibidoTrasCarrera)->compareTo(BigDecimal::of('3')) !== 0) {
    throw new RuntimeException('Concurrent partial receipt did not preserve the single accepted amount.');
}

$etapa = 'reintento_idempotente_concurrente';
$claveFinal = (string) Str::uuid();
$resultadosReintento = $ejecutarCarrera((int) $traslado->getKey(), '1.000000', [$claveFinal, $claveFinal]);
sort($resultadosReintento);
if ($resultadosReintento !== ['recepcion_creada', 'recepcion_repetida']) {
    throw new RuntimeException('Concurrent retry of the same receipt key did not resolve idempotently.');
}

$etapa = 'verificar_integridad';
$trasladoFinal = $empresa->trasladosInventario()->whereKey($traslado->getKey())->firstOrFail();
$recepciones = $empresa->recepcionesTrasladoInventario()->where('traslado_id', $traslado->getKey())->count();
$operaciones = $empresa->operacionesInventario()->whereIn('tipo', ['transferencia_en_transito', 'recepcion_traslado_en_transito'])->count();
$movimientos = $empresa->movimientosInventario()->count();
$claves = DB::table('operaciones_inventario_idempotencias')->where('empresa_id', $empresa->getKey())->count();
$origenFinal = (string) DB::table('existencias_almacen')->where('empresa_id', $empresa->getKey())->where('almacen_id', $origen->getKey())->where('producto_id', $producto->getKey())->value('cantidad');
$destinoFinal = (string) DB::table('existencias_almacen')->where('empresa_id', $empresa->getKey())->where('almacen_id', $destino->getKey())->where('producto_id', $producto->getKey())->value('cantidad');

if ($trasladoFinal->estado !== 'recibido'
    || BigDecimal::of((string) $trasladoFinal->cantidad_recibida)->compareTo(BigDecimal::of('4')) !== 0
    || $recepciones !== 2 || $operaciones !== 3 || $movimientos !== 4 || $claves !== 3
    || BigDecimal::of($origenFinal)->compareTo(BigDecimal::zero()) !== 0
    || BigDecimal::of($destinoFinal)->compareTo(BigDecimal::of('4')) !== 0) {
    throw new RuntimeException('In-transit transfer receipt integrity assertions failed.');
}

echo "Concurrent partial receipt and idempotent retry passed with independent PHP workers and MariaDB connections.\n";
echo 'Fictitious fixtures retained in '.$baseEsperada."; no data was deleted.\n";
