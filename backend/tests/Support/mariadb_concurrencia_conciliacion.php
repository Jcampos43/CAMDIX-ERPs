<?php

use App\Models\ConciliacionBancaria;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\ExtractoBancario;
use App\Models\LineaExtractoBancario;
use App\Models\MovimientoTesoreria;
use App\Models\User;
use App\Services\ConciliacionBancariaService;
use App\Services\OperacionTesoreriaService;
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
if (in_array($modo, ['--worker-lock', '--worker-match'], true)) {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $extractoId = (int) ($argv[4] ?? 0);
    $lineaId = (int) ($argv[5] ?? 0);
    $movimientoId = (int) ($argv[6] ?? 0);
    $clave = (string) ($argv[7] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    if ($modo === '--worker-lock') {
        DB::beginTransaction();
        try {
            Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();
            fwrite(STDOUT, "bloqueo_obtenido\n");
            fflush(STDOUT);
            usleep(1_500_000);
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    } else {
        fwrite(STDOUT, "solicitud_iniciada\n");
        fflush(STDOUT);
        usleep(200_000);
    }

    try {
        app(ConciliacionBancariaService::class)->conciliar($empresa, $usuario, $extractoId, $lineaId, [
            'movimiento_tesoreria_id' => $movimientoId,
            'clave_idempotencia' => $clave,
        ]);

        if ($modo === '--worker-lock') {
            DB::commit();
        }

        fwrite(STDOUT, $modo === '--worker-lock' ? "conciliacion_confirmada\n" : "resultado_no_serializado\n");
        exit(0);
    } catch (HttpExceptionInterface $exception) {
        if ($modo === '--worker-lock' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A reconciliation worker failed with an unexpected HTTP status.\n");
            exit(4);
        }
        fwrite(STDOUT, "conflicto_409\n");
        exit(0);
    } catch (Throwable $exception) {
        if ($modo === '--worker-lock' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        fwrite(STDERR, "A reconciliation worker failed; diagnostics were withheld.\n");
        exit(5);
    }
}

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 20);
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia conciliacion '.$sufijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador concurrencia conciliacion',
    'email' => $sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);

$cuenta = $empresa->cuentasBancarias()->create([
    'codigo' => 'RACE-'.strtoupper($sufijo),
    'nombre' => 'Cuenta prueba concurrencia',
    'entidad_financiera' => 'Banco de prueba',
    'moneda' => 'PEN',
    'activo' => true,
]);
$fecha = now()->toDateString();
$movimientoManual = app(OperacionTesoreriaService::class)->registrarMovimientoManual($empresa, $usuario, 'ingreso', [
    'origen_tipo' => 'banco',
    'cuenta_bancaria_id' => $cuenta->getKey(),
    'fecha' => $fecha,
    'tipo_cambio' => '1',
    'importe' => '125.00',
    'clave_idempotencia' => 'race-conciliacion-mov-'.$sufijo,
    'descripcion' => 'Movimiento para prueba concurrente de conciliacion.',
]);
$movimientoId = (int) MovimientoTesoreria::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('movimiento_manual_id', $movimientoManual->getKey())
    ->value('id');

$extracto = new ExtractoBancario;
$extracto->forceFill([
    'empresa_id' => $empresa->getKey(),
    'cuenta_bancaria_id' => $cuenta->getKey(),
    'usuario_registra_id' => $usuario->getKey(),
    'fecha_desde' => $fecha,
    'fecha_hasta' => $fecha,
    'moneda' => 'PEN',
    'saldo_inicial' => '0.00',
    'saldo_final' => '125.00',
    'clave_idempotencia' => 'race-conciliacion-ext-'.$sufijo,
    'solicitud_hash' => hash('sha256', 'race-extracto-'.$sufijo),
])->save();

$linea = new LineaExtractoBancario;
$linea->forceFill([
    'empresa_id' => $empresa->getKey(),
    'extracto_bancario_id' => $extracto->getKey(),
    'numero_linea' => 1,
    'fecha' => $fecha,
    'referencia' => 'RACE-'.$sufijo,
    'descripcion' => 'Ingreso en extracto para prueba concurrente.',
    'sentido' => 'ingreso',
    'importe' => '125.00',
])->save();

$argumentos = [
    (string) $empresa->getKey(),
    (string) $usuario->getKey(),
    (string) $extracto->getKey(),
    (string) $linea->getKey(),
    (string) $movimientoId,
];
$procesos = [];
$crearProceso = static function (string $modo, string $clave) use ($argumentos, &$procesos): array {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, $modo, ...$argumentos, $clave],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a reconciliation concurrency worker.\n");
        exit(6);
    }
    fclose($pipes[0]);
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];

    return [$proceso, $pipes[1], $pipes[2]];
};

$claveA = 'race-conciliar-a-'.$sufijo;
$claveB = 'race-conciliar-b-'.$sufijo;
[, $salidaA] = $crearProceso('--worker-lock', $claveA);
if (trim((string) fgets($salidaA)) !== 'bloqueo_obtenido') {
    fwrite(STDERR, "The first worker did not acquire the company lock.\n");
    exit(7);
}
[, $salidaB] = $crearProceso('--worker-match', $claveB);
if (trim((string) fgets($salidaB)) !== 'solicitud_iniciada') {
    fwrite(STDERR, "The second worker did not start its concurrent request.\n");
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
        fwrite(STDERR, "A reconciliation concurrency worker failed; diagnostics were withheld.\n");
        exit(9);
    }
    $resultados[] = $texto;
}

$eventos = ConciliacionBancaria::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('linea_extracto_bancario_id', $linea->getKey())
    ->get();
$movimientos = MovimientoTesoreria::query()
    ->where('empresa_id', $empresa->getKey())
    ->whereKey($movimientoId)
    ->count();
$membresias = EmpresaUsuario::query()
    ->where('empresa_id', $empresa->getKey())
    ->where('user_id', $usuario->getKey())
    ->count();

if ($resultados !== ['conciliacion_confirmada', 'conflicto_409'] || $eventos->count() !== 1
    || $eventos->sole()->evento !== 'conciliar' || $movimientos !== 1 || $membresias !== 1) {
    fwrite(STDERR, "The concurrent reconciliation invariant failed.\n");
    exit(10);
}

echo "MariaDB/InnoDB concurrent reconciliation connections: 2\n";
echo "One match accepted; the competing request received HTTP 409; one immutable match event remains.\n";
echo "Dedicated database fixtures were retained for audit; no cleanup was performed.\n";
