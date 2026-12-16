<?php

use App\Models\Empresa;
use App\Models\MovimientoTesoreria;
use App\Models\User;
use App\Services\LiquidacionFinancieraService;
use App\Services\ReembolsoFinancieroService;
use App\Services\SesionCajaService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

$tables = ['empresas', 'users', 'empresa_usuario', 'terceros', 'cajas', 'sesiones_caja', 'medios_pago', 'cobros', 'movimientos_tesoreria', 'reembolsos_financieros', 'reversiones_aplicaciones_cobros', 'reversiones_aplicaciones_pagos'];
foreach ($tables as $table) {
    if (! Schema::hasTable($table)) {
        fwrite(STDERR, "Refusing to run because a required refund table is missing.\n");
        exit(4);
    }
}

$migration = '2026_12_16_100000_create_reembolsos_financieros_table';
if (! DB::table('migrations')->where('migration', $migration)->exists()) {
    fwrite(STDERR, "Refusing to run before the refund schema is migrated.\n");
    exit(5);
}

$migrationReversionesAplicaciones = '2026_12_16_130000_create_reversiones_aplicaciones_financieras_table';
if (! DB::table('migrations')->where('migration', $migrationReversionesAplicaciones)->exists()) {
    fwrite(STDERR, "Refusing to run before financial application reversals are migrated.\n");
    exit(13);
}

$placeholders = implode(',', array_fill(0, count($tables), '?'));
$engines = DB::select(
    'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('.$placeholders.')',
    $tables,
);
if (count($engines) !== count($tables) || collect($engines)->contains(fn (object $table): bool => strtoupper((string) $table->engine) !== 'INNODB')) {
    fwrite(STDERR, "Refusing to run because the required tables are not all InnoDB.\n");
    exit(6);
}

if (($argv[1] ?? null) === '--preflight') {
    echo "MariaDB 10.4.32 isolated refund concurrency preflight: passed\n";
    echo "Database: {$database}; required tables: ".count($tables)."; engine: InnoDB\n";
    exit(0);
}

if (($argv[1] ?? null) === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $cobroId = (int) ($argv[4] ?? 0);
    $cajaId = (int) ($argv[5] ?? 0);
    $sesionId = (int) ($argv[6] ?? 0);
    $clave = (string) ($argv[7] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    fwrite(STDOUT, "solicitud_iniciada\n");
    fflush(STDOUT);
    try {
        app(ReembolsoFinancieroService::class)->registrar($empresa, $usuario, 'cobro', $cobroId, [
            'clave_idempotencia' => $clave,
            'origen_tipo' => 'caja',
            'caja_id' => $cajaId,
            'sesion_caja_id' => $sesionId,
            'fecha' => now()->toDateString(),
            'tipo_cambio' => '1',
            'importe' => '25.00',
            'motivo' => 'Prueba de concurrencia de reembolso.',
        ]);
        echo "reembolso_confirmado\n";
    } catch (ValidationException) {
        echo "reembolso_rechazado_por_saldo\n";
    } catch (Throwable $error) {
        fwrite(STDERR, 'Unexpected refund concurrency exception: '.$error::class.' (code '.(string) $error->getCode().").\n");
        exit(7);
    }

    exit(0);
}

if (($argv[1] ?? null) !== '--run') {
    fwrite(STDERR, "Persistent-fixture test requires --preflight or --run.\n");
    exit(8);
}

$suffix = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia reembolsos '.$suffix,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador prueba reembolsos',
    'email' => $suffix.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$cliente = $empresa->terceros()->create([
    'tipo_documento' => '6',
    'numero_documento' => '20'.substr($suffix, 0, 9),
    'razon_social' => 'Cliente prueba reembolso '.$suffix,
    'es_cliente' => true,
    'activo' => true,
]);
$caja = $empresa->cajas()->create([
    'codigo' => 'REF-'.strtoupper(substr($suffix, 0, 14)),
    'nombre' => 'Caja prueba reembolsos',
    'moneda' => 'PEN',
    'activo' => true,
]);
$sesion = app(SesionCajaService::class)->abrir($empresa, $usuario, [
    'caja_id' => $caja->getKey(),
    'importe_apertura' => '100.00',
    'tipo_cambio' => '1',
]);
$medio = $empresa->mediosPago()->create([
    'codigo' => 'REF-'.strtoupper(substr($suffix, 0, 14)),
    'nombre' => 'Medio prueba reembolsos',
    'tipo' => 'efectivo',
    'activo' => true,
]);
$cobro = app(LiquidacionFinancieraService::class)->registrarCobro($empresa, $usuario, [
    'cliente_id' => $cliente->getKey(),
    'origen_tipo' => 'caja',
    'caja_id' => $caja->getKey(),
    'sesion_caja_id' => $sesion->getKey(),
    'medio_pago_id' => $medio->getKey(),
    'fecha' => now()->toDateString(),
    'moneda' => 'PEN',
    'tipo_cambio' => '1',
    'importe_total' => '40.00',
    'clave_idempotencia' => 'refund-source-'.$suffix,
]);

DB::beginTransaction();
Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
$workers = [];
foreach (['A', 'B'] as $label) {
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--worker', (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $cobro->getKey(), (string) $caja->getKey(), (string) $sesion->getKey(), 'refund-race-'.$label.'-'.$suffix],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2),
    );
    if (! is_resource($process)) {
        DB::rollBack();
        fwrite(STDERR, "Unable to start a refund concurrency worker.\n");
        exit(9);
    }
    fclose($pipes[0]);
    $workers[] = [$process, $pipes[1], $pipes[2]];
}

foreach ($workers as [, $output]) {
    if (trim((string) fgets($output)) !== 'solicitud_iniciada') {
        DB::rollBack();
        fwrite(STDERR, "A refund worker did not reach the concurrent request.\n");
        exit(10);
    }
}
usleep(300_000);
DB::commit();

$results = [];
foreach ($workers as [$process, $output, $error]) {
    $stdout = trim((string) stream_get_contents($output));
    $stderr = trim((string) stream_get_contents($error));
    fclose($output);
    fclose($error);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || $stderr !== '') {
        $prefijo = 'Unexpected refund concurrency exception: ';
        $diagnostico = str_starts_with($stderr, $prefijo)
            ? substr($stderr, strlen($prefijo))
            : 'diagnostics withheld';
        fwrite(STDERR, "A refund concurrency worker failed: {$diagnostico}.\n");
        exit(11);
    }
    $results[] = $stdout;
}

sort($results);
$expected = ['reembolso_confirmado', 'reembolso_rechazado_por_saldo'];
sort($expected);
$refunds = $cobro->reembolsos()->orderBy('id')->get();
$movements = MovimientoTesoreria::query()
    ->where('empresa_id', $empresa->getKey())
    ->whereIn('reembolso_id', $refunds->modelKeys())
    ->get();
$refunded = BigDecimal::zero()->toScale(2);
foreach ($refunds as $refund) {
    $refunded = $refunded->plus((string) $refund->importe)->toScale(2);
}

if ($results !== $expected || $refunds->count() !== 1 || $movements->count() !== 1 || ! $refunded->isEqualTo('25.00')) {
    fwrite(STDERR, "The concurrent refund limit invariant failed.\n");
    exit(12);
}

echo "MariaDB/InnoDB concurrent refund connections: 2\n";
echo "One 25.00 refund accepted; one rejected; cumulative refund remains below the original 40.00 collection.\n";
echo "Dedicated database fixtures were retained for audit; no cleanup was performed.\n";
