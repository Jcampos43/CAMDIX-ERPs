<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$companyId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$directory = isset($argv[2]) ? realpath($argv[2]) : false;
$temporaryRoot = realpath(sys_get_temp_dir());

if (! is_int($companyId) || $directory === false || $temporaryRoot === false
    || dirname($directory) !== $temporaryRoot || ! str_starts_with(basename($directory), 'camdix-caja-carrera-')) {
    fwrite(STDERR, "Preflight refused: invalid company or temporary coordination directory.\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getDatabaseName();
$version = (string) DB::selectOne('SELECT VERSION() AS version')->version;
$requiredTables = ['empresas', 'cajas', 'sesiones_caja'];
$innoDbTables = DB::table('information_schema.TABLES')
    ->where('TABLE_SCHEMA', $database)
    ->whereIn('TABLE_NAME', $requiredTables)
    ->where('ENGINE', 'InnoDB')
    ->count();

if (app()->environment() !== 'local' || PHP_VERSION !== '8.3.37'
    || config('database.default') !== 'mariadb'
    || (! str_starts_with($database, 'camdix_erp_demo_')
        && ! str_starts_with($database, 'camdix_erp_concurrency_test_')
        && ! str_starts_with($database, 'camdix_restoreverify_'))
    || ! str_contains($version, '10.4.32-MariaDB')
    || $innoDbTables !== count($requiredTables)) {
    fwrite(STDERR, "Preflight refused: only an isolated local MariaDB 10.4.32/InnoDB schema is allowed.\n");
    exit(3);
}

$company = DB::table('empresas')->where('id', $companyId)->first(['razon_social', 'activo']);
if ($company === null || ! (bool) $company->activo
    || ! str_starts_with(mb_strtoupper((string) $company->razon_social), 'CAJA CARRERA E2E ')) {
    fwrite(STDERR, "Preflight refused: the selected row is not the active synthetic company created by this E2E.\n");
    exit(4);
}

$writeMarker = static function (string $name, string $value = '1') use ($directory): void {
    if (! in_array($name, ['locked', 'timeout', 'error'], true)) {
        throw new RuntimeException('Invalid coordination marker.');
    }

    $handle = fopen($directory.DIRECTORY_SEPARATOR.$name, 'x');
    if ($handle === false) {
        throw new RuntimeException('Could not write a coordination marker.');
    }

    try {
        if (fwrite($handle, $value) === false) {
            throw new RuntimeException('Could not write a coordination marker.');
        }
    } finally {
        fclose($handle);
    }
};

$connection = DB::connection();
$connection->beginTransaction();
$exitCode = 0;

try {
    $lockedCompany = DB::table('empresas')->where('id', $companyId)->lockForUpdate()->first();
    if ($lockedCompany === null || ! (bool) $lockedCompany->activo
        || ! str_starts_with(mb_strtoupper((string) $lockedCompany->razon_social), 'CAJA CARRERA E2E ')) {
        throw new RuntimeException('Synthetic E2E company changed before the lock was acquired.');
    }

    $transactionId = DB::selectOne(
        'SELECT trx_id FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = CONNECTION_ID()',
    )->trx_id ?? null;
    if ($transactionId === null) {
        throw new RuntimeException('Could not identify the InnoDB lock transaction.');
    }

    $writeMarker('locked', (string) $transactionId);
    $deadline = microtime(true) + 60;
    while (microtime(true) < $deadline && ! is_file($directory.DIRECTORY_SEPARATOR.'release')) {
        usleep(25_000);
    }

    if (! is_file($directory.DIRECTORY_SEPARATOR.'release')) {
        $writeMarker('timeout', (string) $transactionId);
        $exitCode = 5;
    }
} catch (Throwable) {
    try {
        $writeMarker('error');
    } catch (Throwable) {
        // Preserve the nonzero exit code if the temporary coordinator vanished.
    }
    $exitCode = 6;
} finally {
    if ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }
}

exit($exitCode);
