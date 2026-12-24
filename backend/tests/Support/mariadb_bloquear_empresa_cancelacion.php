<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$companyId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$directory = isset($argv[2]) ? realpath($argv[2]) : false;
$temporaryRoot = realpath(sys_get_temp_dir());

if (! is_int($companyId) || $directory === false || $temporaryRoot === false
    || dirname($directory) !== $temporaryRoot || ! str_starts_with(basename($directory), 'camdix-cancelacion-')) {
    fwrite(STDERR, "Preflight refused: invalid company or temporary coordination directory.\n");
    exit(2);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getDatabaseName();
$version = (string) DB::selectOne('SELECT VERSION() AS version')->version;
$engine = DB::table('information_schema.TABLES')
    ->where('TABLE_SCHEMA', $database)
    ->where('TABLE_NAME', 'empresas')
    ->value('ENGINE');

if (app()->environment() !== 'local' || PHP_VERSION !== '8.3.37'
    || (! str_starts_with($database, 'camdix_erp_demo_') && ! str_starts_with($database, 'camdix_erp_concurrency_test_'))
    || ! str_contains($version, '10.4.32-MariaDB') || $engine !== 'InnoDB') {
    fwrite(STDERR, "Preflight refused: only a verified local MariaDB/InnoDB demo or concurrency schema is allowed.\n");
    exit(3);
}

$connection = DB::connection();

try {
    $connection->beginTransaction();

    $empresa = DB::table('empresas')->where('id', $companyId)->lockForUpdate()->first();
    if ($empresa === null) {
        throw new RuntimeException('Empresa de prueba no encontrada.');
    }

    file_put_contents($directory.DIRECTORY_SEPARATOR.'locked', '1', LOCK_EX);
    $deadline = microtime(true) + 20;
    $contended = false;
    $maxQueries = 0;

    while (microtime(true) < $deadline) {
        if (is_file($directory.DIRECTORY_SEPARATOR.'release')) {
            break;
        }

        $consultas = DB::selectOne(
            "SELECT COUNT(*) AS total FROM information_schema.PROCESSLIST
             WHERE ID <> CONNECTION_ID() AND DB = ? AND COMMAND <> 'Sleep'
               AND INFO LIKE '%empresas%' AND INFO LIKE '%for update%'",
            [$database],
        );
        $maxQueries = max($maxQueries, (int) ($consultas->total ?? 0));

        if ($maxQueries >= 2) {
            file_put_contents($directory.DIRECTORY_SEPARATOR.'contended', '1', LOCK_EX);
            $contended = true;
            break;
        }

        usleep(25_000);
    }

    if (! $contended) {
        fwrite(STDERR, "Did not observe both concurrent company row-lock queries; maximum active queries: {$maxQueries}.\n");
        file_put_contents($directory.DIRECTORY_SEPARATOR.'timeout', '1', LOCK_EX);
        $connection->commit();
        exit(4);
    }

    $releaseDeadline = microtime(true) + 20;
    while (! is_file($directory.DIRECTORY_SEPARATOR.'release') && microtime(true) < $releaseDeadline) {
        usleep(25_000);
    }

    $connection->commit();
} catch (Throwable) {
    if ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }

    file_put_contents($directory.DIRECTORY_SEPARATOR.'error', '1', LOCK_EX);
    exit(5);
}
