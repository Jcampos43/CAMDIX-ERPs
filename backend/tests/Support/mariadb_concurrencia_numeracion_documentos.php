<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\CotizacionVentaService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

if (! in_array($argv[1] ?? null, ['--run', '--worker-lock', '--worker-create'], true)) {
    fwrite(STDERR, "Persistent-fixture test requires an explicit --run argument.\n");
    exit(4);
}

$tablas = ['empresas', 'users', 'empresa_usuario', 'terceros', 'unidades_medida', 'productos', 'series_documentos', 'cotizaciones_venta', 'cotizacion_venta_detalles'];
foreach ($tablas as $tabla) {
    if (! Schema::hasTable($tabla)) {
        fwrite(STDERR, "Refusing to run because a required table is missing.\n");
        exit(5);
    }
}

$marcadores = implode(',', array_fill(0, count($tablas), '?'));
$motores = DB::select(
    'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('.$marcadores.')',
    $tablas,
);
if (count($motores) !== count($tablas) || collect($motores)->contains(fn (object $fila): bool => strtoupper((string) $fila->engine) !== 'INNODB')) {
    fwrite(STDERR, "Refusing to run because required tables are not all InnoDB.\n");
    exit(6);
}

$migracion = '2026_12_07_090000_create_cotizaciones_venta_tables';
if (! DB::table('migrations')->where('migration', $migracion)->exists()) {
    fwrite(STDERR, "Refusing to run before the sales numbering schema is migrated.\n");
    exit(7);
}

if (in_array($argv[1] ?? null, ['--worker-lock', '--worker-create'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $clienteId = (int) ($argv[4] ?? 0);
    $productoId = (int) ($argv[5] ?? 0);
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    $crearCotizacion = static fn () => app(CotizacionVentaService::class)->crear($empresa, $usuario, [
        'tercero_id' => $clienteId,
        'fecha' => now()->toDateString(),
        'vigente_hasta' => now()->addDays(10)->toDateString(),
        'detalles' => [['producto_id' => $productoId, 'cantidad' => '1.000000']],
    ]);
    try {
        if (($argv[1] ?? null) === '--worker-lock') {
            DB::beginTransaction();
            Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
            fwrite(STDOUT, "bloqueo_obtenido\n");
            fflush(STDOUT);
            usleep(1_200_000);
            $cotizacion = $crearCotizacion();
            DB::commit();
        } else {
            fwrite(STDOUT, "solicitud_iniciada\n");
            fflush(STDOUT);
            usleep(150_000);
            $cotizacion = $crearCotizacion();
        }

        fwrite(STDOUT, json_encode(['id' => $cotizacion->getKey(), 'numero' => $cotizacion->numero], JSON_THROW_ON_ERROR)."\n");
        exit(0);
    } catch (Throwable) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "A numbering worker failed; diagnostics were withheld.\n");
        exit(9);
    }
}

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia numeración '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador concurrencia numeración',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$cliente = $empresa->terceros()->create([
    'tipo_documento' => '6',
    'numero_documento' => '20'.substr($sufijo, 0, 9),
    'razon_social' => 'Cliente concurrencia numeración '.$sufijo,
    'es_cliente' => true,
    'activo' => true,
]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'UND-RACE-'.$sufijo,
    'codigo_sunat' => 'NIU',
    'descripcion' => 'Unidad de concurrencia',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'NUM-RACE-'.$sufijo,
    'nombre' => 'Producto de concurrencia '.$sufijo,
    'tipo' => 'producto',
    'precio_venta' => '1.00',
    'controla_existencias' => true,
    'activo' => true,
]);

$argumentos = [
    (string) $empresa->getKey(),
    (string) $usuario->getKey(),
    (string) $cliente->getKey(),
    (string) $producto->getKey(),
];
$procesos = [];
$crearProceso = static function (string $modo) use ($argumentos, &$procesos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $modo, ...$argumentos],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2),
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a numbering concurrency worker.\n");
        exit(10);
    }
    $procesos[] = [$proceso, $pipes[0], $pipes[1], $pipes[2]];

    return [$proceso, $pipes[1]];
};

[$procesoA, $salidaA] = $crearProceso('--worker-lock');
if (trim((string) fgets($salidaA)) !== 'bloqueo_obtenido') {
    fwrite(STDERR, "The first numbering worker did not acquire the company lock.\n");
    exit(11);
}
[$procesoB, $salidaB] = $crearProceso('--worker-create');
if (trim((string) fgets($salidaB)) !== 'solicitud_iniciada') {
    fwrite(STDERR, "The second numbering request did not start.\n");
    exit(12);
}
fclose($procesos[0][1]);
fclose($procesos[1][1]);

$resultados = [];
foreach ($procesos as [$proceso, , $salida, $error]) {
    $linea = trim((string) stream_get_contents($salida));
    $errorTexto = trim((string) stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A numbering concurrency worker failed; diagnostics were withheld.\n");
        exit(13);
    }
    try {
        $resultados[] = json_decode($linea, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        fwrite(STDERR, "A numbering concurrency worker returned an invalid result.\n");
        exit(14);
    }
}

$cotizaciones = $empresa->cotizacionesVenta()->with('serieDocumento')->orderBy('correlativo')->get();
$numeros = $cotizaciones->pluck('numero')->sort()->values()->all();
$correlativos = $cotizaciones->pluck('correlativo')->sort()->values()->all();
$serie = $empresa->seriesDocumentos()->where('tipo_documento', 'cotizacion_venta')->firstOrFail();

if (count($resultados) !== 2 || $cotizaciones->count() !== 2 || count(array_unique($numeros)) !== 2
    || $correlativos !== [1, 2] || (int) $serie->ultimo_correlativo !== 2
    || $numeros !== ['COT-000001', 'COT-000002']) {
    fwrite(STDERR, "The concurrent document numbering invariant failed.\n");
    exit(15);
}

echo "MariaDB/InnoDB concurrent document numbering connections: 2\n";
echo "Two simultaneous quotations received distinct numbers COT-000001 and COT-000002.\n";
echo "Dedicated database fixtures were retained for audit; no cleanup was performed.\n";
