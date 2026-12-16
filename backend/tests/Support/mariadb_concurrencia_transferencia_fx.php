<?php

use App\Models\Empresa;
use App\Models\MovimientoTesoreria;
use App\Models\User;
use App\Services\OperacionTesoreriaService;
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
if (! str_starts_with($database, 'camdix_erp_concurrency_test_')) {
    fwrite(STDERR, "Refusing to run outside a dedicated camdix_erp_concurrency_test_* database.\n");
    exit(2);
}

$target = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
if (($target->database_name ?? null) !== $database || ! str_contains((string) ($target->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(3);
}
if (! Schema::hasColumn('transferencias_tesoreria', 'moneda_destino') || ! Schema::hasColumn('reversiones_transferencias_tesoreria', 'tipo_cambio_conversion')) {
    fwrite(STDERR, "Refusing to run before the multi-currency transfer migration is installed.\n");
    exit(4);
}

if (($argv[1] ?? null) === '--worker') {
    $empresa = Empresa::query()->findOrFail((int) ($argv[2] ?? 0));
    $usuario = User::query()->findOrFail((int) ($argv[3] ?? 0));
    $cajaOrigenId = (int) ($argv[4] ?? 0);
    $sesionOrigenId = (int) ($argv[5] ?? 0);
    $cajaDestinoId = (int) ($argv[6] ?? 0);
    $sesionDestinoId = (int) ($argv[7] ?? 0);
    $clave = (string) ($argv[8] ?? '');

    try {
        DB::transaction(function () use ($empresa, $usuario, $cajaOrigenId, $sesionOrigenId, $cajaDestinoId, $sesionDestinoId, $clave): void {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            usleep(600_000);
            app(OperacionTesoreriaService::class)->transferir($empresa, $usuario, [
                'origen_tipo' => 'caja',
                'caja_origen_id' => $cajaOrigenId,
                'sesion_caja_origen_id' => $sesionOrigenId,
                'destino_tipo' => 'caja',
                'caja_destino_id' => $cajaDestinoId,
                'sesion_caja_destino_id' => $sesionDestinoId,
                'fecha' => now()->toDateString(),
                'tipo_cambio' => '1',
                'importe' => '80.00',
                'tipo_cambio_destino' => '4',
                'importe_destino' => '20.00',
                'clave_idempotencia' => $clave,
                'descripcion' => 'Transferencia PEN/USD para prueba concurrente.',
            ]);
        });
        echo "transferencia_confirmada\n";
    } catch (ValidationException) {
        echo "transferencia_rechazada_saldo\n";
    } catch (Throwable) {
        fwrite(STDERR, "A concurrent transfer worker failed; no secret diagnostics were emitted.\n");
        exit(5);
    }

    exit(0);
}

$prefijo = Str::uuid()->toString();
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba transferencia FX concurrente '.$prefijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador transferencia FX concurrente',
    'email' => $prefijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$sufijo = strtoupper(substr(str_replace('-', '', $prefijo), 0, 12));
$cajaOrigen = $empresa->cajas()->create([
    'codigo' => 'FXX-PEN-'.$sufijo,
    'nombre' => 'Origen PEN concurrente',
    'moneda' => 'PEN',
    'activo' => true,
]);
$cajaDestino = $empresa->cajas()->create([
    'codigo' => 'FXX-USD-'.$sufijo,
    'nombre' => 'Destino USD concurrente',
    'moneda' => 'USD',
    'activo' => true,
]);
$sesionOrigen = app(SesionCajaService::class)->abrir($empresa, $usuario, [
    'caja_id' => $cajaOrigen->getKey(),
    'importe_apertura' => '100.00',
    'tipo_cambio' => '1',
]);
$sesionDestino = app(SesionCajaService::class)->abrir($empresa, $usuario, [
    'caja_id' => $cajaDestino->getKey(),
    'importe_apertura' => '10.00',
    'tipo_cambio' => '4',
]);

$procesos = [];
foreach (['A', 'B'] as $sufijoSolicitud) {
    $tuberias = [];
    $clave = 'race-fx-'.$sufijoSolicitud.'-'.$prefijo;
    $proceso = proc_open(
        [
            PHP_BINARY,
            __FILE__,
            '--worker',
            (string) $empresa->getKey(),
            (string) $usuario->getKey(),
            (string) $cajaOrigen->getKey(),
            (string) $sesionOrigen->getKey(),
            (string) $cajaDestino->getKey(),
            (string) $sesionDestino->getKey(),
            $clave,
        ],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        dirname(__DIR__, 2)
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a concurrent FX transfer worker.\n");
        exit(6);
    }
    fclose($tuberias[0]);
    $procesos[] = [$proceso, $tuberias[1], $tuberias[2]];
}

$salidas = [];
foreach ($procesos as [$proceso, $salida, $error]) {
    $texto = trim(stream_get_contents($salida));
    $errorTexto = trim(stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A concurrent FX transfer worker failed; no secret diagnostics were emitted.\n");
        exit(7);
    }
    $salidas[] = $texto;
}

sort($salidas);
$esperadas = ['transferencia_confirmada', 'transferencia_rechazada_saldo'];
sort($esperadas);
$transferencias = DB::table('transferencias_tesoreria')->where('empresa_id', $empresa->getKey())->get();
$movimientosOrigen = MovimientoTesoreria::query()->where('empresa_id', $empresa->getKey())->where('sesion_caja_id', $sesionOrigen->getKey())->orderBy('id')->get();
$movimientosDestino = MovimientoTesoreria::query()->where('empresa_id', $empresa->getKey())->where('sesion_caja_id', $sesionDestino->getKey())->orderBy('id')->get();
$saldoOrigen = BigDecimal::zero()->toScale(2);
foreach ($movimientosOrigen as $movimiento) {
    $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
    $saldoOrigen = $movimiento->sentido === 'ingreso' ? $saldoOrigen->plus($importe)->toScale(2) : $saldoOrigen->minus($importe)->toScale(2);
}
$saldoDestino = BigDecimal::zero()->toScale(2);
foreach ($movimientosDestino as $movimiento) {
    $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
    $saldoDestino = $movimiento->sentido === 'ingreso' ? $saldoDestino->plus($importe)->toScale(2) : $saldoDestino->minus($importe)->toScale(2);
}

if ($salidas !== $esperadas || $transferencias->count() !== 1 || $movimientosOrigen->count() !== 2 || $movimientosDestino->count() !== 2 || (string) $saldoOrigen !== '20.00' || (string) $saldoDestino !== '30.00' || $transferencias->first()->moneda_destino !== 'USD' || $transferencias->first()->importe_destino !== '20.00') {
    fwrite(STDERR, "The multi-currency transfer concurrency invariant failed.\n");
    exit(8);
}

echo "MariaDB/InnoDB concurrent FX transfer connections: 2\n";
echo "One 80.00 PEN to 20.00 USD transfer accepted; one rejected; resulting balances: 20.00 PEN and 30.00 USD\n";
echo "Fixtures retained in the existing dedicated test schema.\n";
