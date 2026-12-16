<?php

use App\Models\Caja;
use App\Models\Empresa;
use App\Models\MovimientoTesoreria;
use App\Models\SesionCaja;
use App\Models\User;
use App\Services\OperacionTesoreriaService;
use App\Services\SesionCajaService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = (string) config('database.connections.mariadb.database');
if (! str_starts_with($db, 'camdix_erp_concurrency_test_')) {
    fwrite(STDERR, "Refusing to run outside a dedicated camdix_erp_concurrency_test_* database.\n");
    exit(2);
}

$target = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
if (($target->database_name ?? null) !== $db || ! str_contains((string) ($target->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(3);
}

if (($argv[1] ?? null) === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $clave = (string) ($argv[4] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);

    try {
        DB::transaction(function () use ($empresa, $usuario, $clave): void {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            usleep(600_000);
            app(OperacionTesoreriaService::class)->registrarMovimientoManual($empresa, $usuario, 'egreso', [
                'origen_tipo' => 'caja',
                'caja_id' => Caja::query()->where('empresa_id', $empresa->getKey())->value('id'),
                'sesion_caja_id' => SesionCaja::query()->where('empresa_id', $empresa->getKey())->value('id'),
                'fecha' => now()->toDateString(),
                'tipo_cambio' => '1',
                'importe' => '80.00',
                'clave_idempotencia' => $clave,
                'descripcion' => 'Egreso controlado para prueba concurrente.',
            ]);
        });
        echo "egreso_confirmado\n";
    } catch (ValidationException) {
        echo "egreso_rechazado_saldo\n";
    }

    exit(0);
}

$prefijo = Str::uuid()->toString();
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia tesorería '.$prefijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador prueba tesorería',
    'email' => $prefijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$caja = $empresa->cajas()->create([
    'codigo' => 'RACE-'.strtoupper(substr(str_replace('-', '', $prefijo), 0, 12)),
    'nombre' => 'Caja prueba concurrencia',
    'moneda' => 'PEN',
    'activo' => true,
]);
app(SesionCajaService::class)->abrir($empresa, $usuario, [
    'caja_id' => $caja->getKey(),
    'importe_apertura' => '100.00',
    'tipo_cambio' => '1',
]);
$sesionId = SesionCaja::query()->where('empresa_id', $empresa->getKey())->value('id');

$procesos = [];
foreach (['A', 'B'] as $sufijo) {
    $pipes = [];
    $clave = 'race-egreso-'.$sufijo.'-'.$prefijo;
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, '--worker', (string) $empresa->getKey(), (string) $usuario->getKey(), $clave],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a concurrent treasury worker.\n");
        exit(4);
    }
    fclose($pipes[0]);
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];
}

$salidas = [];
foreach ($procesos as [$proceso, $salida, $error]) {
    $texto = trim(stream_get_contents($salida));
    $errorTexto = trim(stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A treasury concurrency worker failed; no secret diagnostics were emitted.\n");
        exit(5);
    }
    $salidas[] = $texto;
}

sort($salidas);
$esperadas = ['egreso_confirmado', 'egreso_rechazado_saldo'];
sort($esperadas);
$movimientos = MovimientoTesoreria::query()->where('empresa_id', $empresa->getKey())->where('sesion_caja_id', $sesionId)->orderBy('id')->get();
$saldo = '0.00';
foreach ($movimientos as $movimiento) {
    $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
    $saldo = (string) ($movimiento->sentido === 'ingreso'
        ? BigDecimal::of($saldo)->plus($importe)->toScale(2)
        : BigDecimal::of($saldo)->minus($importe)->toScale(2));
}

if ($salidas !== $esperadas || count($movimientos) !== 2 || $saldo !== '20.00') {
    fwrite(STDERR, "The treasury balance concurrency invariant failed.\n");
    exit(6);
}

echo "MariaDB/InnoDB concurrent treasury connections: 2\n";
echo "One 80.00 outflow accepted; one rejected; resulting cash balance: 20.00 PEN\n";
