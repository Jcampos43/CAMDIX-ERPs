<?php

use App\Models\Empresa;
use App\Models\ExistenciaAlmacen;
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

$database = (string) config('database.connections.mariadb.database');
if (config('database.default') !== 'mariadb' || ! str_starts_with($database, 'camdix_erp_concurrency_test_')) {
    fwrite(STDERR, "Refusing to run outside a dedicated camdix_erp_concurrency_test_* database.\n");
    exit(2);
}

$target = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
if (($target->database_name ?? null) !== $database || ! str_contains((string) ($target->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(3);
}

$modo = $argv[1] ?? null;
if (in_array($modo, ['--worker-lock', '--worker-salida'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $almacenId = (int) ($argv[4] ?? 0);
    $productoId = (int) ($argv[5] ?? 0);
    $referencia = (string) ($argv[6] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    if ($modo === '--worker-lock') {
        DB::beginTransaction();
        try {
            Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
            fwrite(STDOUT, "bloqueo_obtenido\n");
            fflush(STDOUT);
            usleep(1_200_000);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    } else {
        fwrite(STDOUT, "solicitud_iniciada\n");
        fflush(STDOUT);
        usleep(150_000);
    }

    try {
        app(InventarioService::class)->registrarSalida($empresa, $usuario, [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => '7.000000',
            'referencia' => $referencia,
            'observacion' => 'Salida controlada para prueba concurrente de inventario.',
        ]);

        if ($modo === '--worker-lock') {
            DB::commit();
        }

        fwrite(STDOUT, "salida_confirmada\n");
        exit(0);
    } catch (HttpExceptionInterface $exception) {
        if ($modo === '--worker-lock' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "An inventory worker failed with an unexpected HTTP status.\n");
            exit(4);
        }
        fwrite(STDOUT, "salida_rechazada_stock\n");
        exit(0);
    } catch (Throwable $exception) {
        if ($modo === '--worker-lock' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "An inventory worker failed; diagnostics were withheld.\n");
        exit(5);
    }
}

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia inventario '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador concurrencia inventario',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-RACE-'.$sufijo,
    'descripcion' => 'Unidad para prueba concurrente',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'RACE-'.$sufijo,
    'nombre' => 'Producto prueba concurrencia '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'RACE-'.$sufijo,
    'nombre' => 'Almacen prueba concurrencia '.$sufijo,
    'activo' => true,
]);

app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => $almacen->getKey(),
    'producto_id' => $producto->getKey(),
    'cantidad' => '10.000000',
    'costo_unitario' => '1.0000000000',
    'referencia' => 'RACE-INICIAL-'.$sufijo,
]);

$argumentos = [
    (string) $empresa->getKey(),
    (string) $usuario->getKey(),
    (string) $almacen->getKey(),
    (string) $producto->getKey(),
];
$procesos = [];
$crearProceso = static function (string $modo, string $referencia) use ($argumentos, &$procesos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $modo, ...$argumentos, $referencia],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start an inventory concurrency worker.\n");
        exit(6);
    }
    fclose($pipes[0]);
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];

    return [$proceso, $pipes[1]];
};

[, $salidaA] = $crearProceso('--worker-lock', 'RACE-SALIDA-A-'.$sufijo);
if (trim((string) fgets($salidaA)) !== 'bloqueo_obtenido') {
    fwrite(STDERR, "The first inventory worker did not acquire the company lock.\n");
    exit(7);
}
[, $salidaB] = $crearProceso('--worker-salida', 'RACE-SALIDA-B-'.$sufijo);
if (trim((string) fgets($salidaB)) !== 'solicitud_iniciada') {
    fwrite(STDERR, "The second inventory request did not start.\n");
    exit(8);
}

$resultados = [];
foreach ($procesos as [$proceso, $salida, $error]) {
    $texto = trim(stream_get_contents($salida));
    $errorTexto = trim(stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "An inventory concurrency worker failed; diagnostics were withheld.\n");
        exit(9);
    }
    $resultados[] = $texto;
}

sort($resultados);
$esperados = ['salida_confirmada', 'salida_rechazada_stock'];
sort($esperados);
$existencia = ExistenciaAlmacen::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())
    ->firstOrFail();
$operaciones = OperacionInventario::query()->where('empresa_id', $empresa->getKey())->get();
$movimientos = MovimientoInventario::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('almacen_id', $almacen->getKey())
    ->where('producto_id', $producto->getKey())
    ->get();
$salidas = $operaciones->where('tipo', 'salida')->count();
$stockNegativo = $movimientos->contains(
    fn (MovimientoInventario $movimiento): bool => BigDecimal::of((string) $movimiento->cantidad_posterior)->isNegative()
);

if ($resultados !== $esperados || (string) $existencia->cantidad !== '3.000000'
    || $operaciones->count() !== 2 || $salidas !== 1 || $movimientos->count() !== 2
    || $stockNegativo) {
    fwrite(STDERR, "The concurrent inventory non-negative balance invariant failed.\n");
    exit(10);
}

echo "MariaDB/InnoDB concurrent inventory connections: 2\n";
echo "One 7.000000-unit output accepted; one rejected; resulting stock: 3.000000 units\n";
echo "Dedicated database fixtures were retained for audit; no cleanup was performed.\n";
