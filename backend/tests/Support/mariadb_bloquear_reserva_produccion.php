<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$preflightOnly = ($argv[1] ?? null) === '--preflight';
$companyId = $preflightOnly
    ? null
    : filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$directory = isset($argv[2]) ? realpath($argv[2]) : false;
$temporaryRoot = realpath(sys_get_temp_dir());

if ((! $preflightOnly && ! is_int($companyId)) || $directory === false || $temporaryRoot === false
    || dirname($directory) !== $temporaryRoot
    || ! str_starts_with(basename($directory), 'camdix-fabricacion-reservas-')) {
    fwrite(STDERR, "Preflight refused: invalid company or temporary coordination directory.\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getDatabaseName();
$version = (string) DB::selectOne('SELECT VERSION() AS version')->version;
$tablasRequeridas = [
    'empresas', 'empresa_usuario', 'ordenes_produccion', 'orden_produccion_componentes',
    'reservas_materiales_produccion', 'reservas_materiales_produccion_eventos', 'consumos_materiales_produccion', 'mermas_materiales_produccion',
    'existencias_almacen', 'movimientos_inventario',
];
$tablasInnoDb = DB::table('information_schema.TABLES')
    ->where('TABLE_SCHEMA', $database)
    ->whereIn('TABLE_NAME', $tablasRequeridas)
    ->where('ENGINE', 'InnoDB')
    ->count();
$migracionesRequeridas = [
    '2026_12_17_170000_create_fabricacion_formula_tables',
    '2026_12_17_180000_create_ordenes_produccion_tables',
    '2026_12_18_120000_create_reservas_materiales_produccion_tables',
    '2026_12_19_100000_add_consumo_a_reservas_materiales_produccion',
    '2026_12_19_101000_grant_fabricacion_consumo_permission',
    '2026_12_19_110000_add_merma_a_reservas_materiales_produccion',
    '2026_12_19_111000_grant_fabricacion_mermas_permission',
];
$migracionesAplicadas = DB::table('migrations')->whereIn('migration', $migracionesRequeridas)->count();

if (app()->environment() !== 'local' || PHP_VERSION !== '8.3.37'
    || config('database.default') !== 'mariadb'
    || (! str_starts_with($database, 'camdix_erp_demo_')
        && ! str_starts_with($database, 'camdix_erp_concurrency_test_')
        && ! str_starts_with($database, 'camdix_restoreverify_'))
    || ! str_contains($version, '10.4.32-MariaDB')
    || $tablasInnoDb !== count($tablasRequeridas)
    || $migracionesAplicadas !== count($migracionesRequeridas)) {
    fwrite(STDERR, "Preflight refused: only a verified local demo or concurrency-test MariaDB schema with required InnoDB migrations is allowed.\n");
    exit(3);
}

$connection = DB::connection();
$company = DB::table('empresas')->where('id', $companyId)->first(['razon_social', 'activo']);
if ($company === null || ! (bool) $company->activo
    || ! str_starts_with(mb_strtoupper((string) $company->razon_social), 'CAMDIX E2E RESERVAS PRODUCCION ')) {
    fwrite(STDERR, "Preflight refused: the selected row is not an active synthetic E2E company.\n");
    exit(4);
}

$escribirMarca = static function (string $nombre, string $valor = '1') use ($directory): void {
    if (! in_array($nombre, ['ready', 'locked', 'contended', 'timeout', 'error'], true)) {
        throw new RuntimeException('Invalid coordination marker.');
    }

    $handle = fopen($directory.DIRECTORY_SEPARATOR.$nombre, 'x');
    if ($handle === false) {
        throw new RuntimeException('Could not write a coordination marker.');
    }

    try {
        if (fwrite($handle, $valor) === false) {
            throw new RuntimeException('Could not write a coordination marker.');
        }
    } finally {
        fclose($handle);
    }
};

if ($preflightOnly) {
    try {
        $escribirMarca('ready');
    } catch (Throwable) {
        fwrite(STDERR, "Preflight refused: could not write to the validated temporary directory.\n");
        exit(8);
    }

    exit(0);
}

$salida = 0;
$connection->beginTransaction();

try {
    $lockedCompany = DB::table('empresas')->where('id', $companyId)->lockForUpdate()->first();
    if ($lockedCompany === null || ! (bool) $lockedCompany->activo
        || ! str_starts_with(mb_strtoupper((string) $lockedCompany->razon_social), 'CAMDIX E2E RESERVAS PRODUCCION ')) {
        throw new RuntimeException('Synthetic E2E company changed before the lock was acquired.');
    }

    $transactionId = DB::selectOne(
        'SELECT trx_id FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = CONNECTION_ID()',
    )->trx_id ?? null;
    if ($transactionId === null) {
        throw new RuntimeException('Could not identify the InnoDB lock transaction.');
    }

    $escribirMarca('locked', (string) $transactionId);
    $deadline = microtime(true) + 60;

    while (microtime(true) < $deadline) {
        if (is_file($directory.DIRECTORY_SEPARATOR.'release')) {
            break;
        }
        usleep(25_000);
    }

    if (! is_file($directory.DIRECTORY_SEPARATOR.'release')) {
        $escribirMarca('timeout', (string) $transactionId);
        $salida = 5;
    }
} catch (Throwable) {
    try {
        $escribirMarca('error');
    } catch (Throwable) {
        // Preserve the nonzero process result even if the coordination directory disappears.
    }

    $salida = 7;
} finally {
    if ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }

}

exit($salida);
