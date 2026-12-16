<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\NotaCreditoVentaService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

$target = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
if (($target->database_name ?? null) !== $database || ! str_contains((string) ($target->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(3);
}

$migracionesRequeridas = [
    '2026_12_08_100000_create_notas_credito_venta_tables',
    '2026_12_08_101000_grant_credit_note_permissions',
];
foreach ($migracionesRequeridas as $migracion) {
    if (! DB::table('migrations')->where('migration', $migracion)->exists()) {
        fwrite(STDERR, "Refusing to run before the credit-note schema is fully migrated.\n");
        exit(4);
    }
}

$tablas = [
    'empresas',
    'users',
    'empresa_usuario',
    'terceros',
    'almacenes',
    'series_documentos',
    'pedidos_venta',
    'despachos_venta',
    'devoluciones_venta',
    'documentos_financieros_venta',
    'cuentas_por_cobrar',
    'cuentas_por_cobrar_cuotas',
    'notas_credito_venta',
    'nota_credito_venta_aplicaciones',
];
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
    fwrite(STDERR, "Refusing to run because the required tables are not all InnoDB.\n");
    exit(6);
}

if (($argv[1] ?? null) === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $notaId = (int) ($argv[4] ?? 0);
    $cuentaId = (int) ($argv[5] ?? 0);
    $cuotaId = (int) ($argv[6] ?? 0);
    $clave = (string) ($argv[7] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    DB::selectOne('SELECT 1');

    fwrite(STDOUT, "listo\n");
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'iniciar') {
        fwrite(STDERR, "The concurrency worker did not receive its start signal.\n");
        exit(7);
    }

    try {
        app(NotaCreditoVentaService::class)->aplicarSaldoFavor($empresa, $usuario, $notaId, [
            'clave_idempotencia' => $clave,
            'aplicaciones' => [[
                'cuenta_id' => $cuentaId,
                'cuota_id' => $cuotaId,
                'importe' => '8.00',
            ]],
        ]);
        fwrite(STDOUT, "aplicacion_confirmada\n");
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 422) {
            fwrite(STDERR, "A concurrent credit application worker returned an unexpected HTTP status.\n");
            exit(8);
        }
        fwrite(STDOUT, "aplicacion_rechazada_422\n");
    } catch (Throwable) {
        fwrite(STDERR, "A concurrent credit application worker failed; diagnostics were withheld.\n");
        exit(9);
    }

    exit(0);
}

$prefijo = Str::uuid()->toString();
$sufijo = strtoupper(substr(str_replace('-', '', $prefijo), 0, 12));
$ahora = now();
$fecha = $ahora->toDateString();
$fechaHora = $ahora->toDateTimeString();

$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba aplicacion concurrente de nota '.$prefijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador prueba nota concurrente',
    'email' => $prefijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$tercero = $empresa->terceros()->create([
    'tipo_documento' => '06',
    'numero_documento' => (string) random_int(10_000_000, 99_999_999),
    'razon_social' => 'Cliente prueba '.$prefijo,
    'es_cliente' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'RNC-'.$sufijo,
    'nombre' => 'Almacen prueba nota concurrente',
    'activo' => true,
]);

$crearSerie = static function (string $tipo, string $codigo) use ($empresa, $fechaHora): int {
    return (int) DB::table('series_documentos')->insertGetId([
        'empresa_id' => $empresa->getKey(),
        'tipo_documento' => $tipo,
        'codigo_serie' => $codigo,
        'ultimo_correlativo' => 1,
        'longitud_correlativo' => 6,
        'predeterminada' => false,
        'activo' => true,
        'created_at' => $fechaHora,
        'updated_at' => $fechaHora,
    ]);
};
$serieDevolucionId = $crearSerie('devolucion_venta', 'RND');
$serieNotaId = $crearSerie('nota_credito_venta', 'RNC');
$serieDocumentoId = $crearSerie('documento_financiero_venta', 'RFD');

$pedidoId = (int) DB::table('pedidos_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'tercero_id' => $tercero->getKey(),
    'usuario_solicita_id' => $usuario->getKey(),
    'numero' => 'PR-'.$sufijo,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'estado' => 'completado',
    'subtotal' => '0.00',
    'condicion_pago' => 'contado',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$despachoId = (int) DB::table('despachos_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'pedido_venta_id' => $pedidoId,
    'almacen_id' => $almacen->getKey(),
    'usuario_id' => $usuario->getKey(),
    'numero' => 'DR-'.$sufijo,
    'fecha' => $fecha,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$devolucionId = (int) DB::table('devoluciones_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'pedido_venta_id' => $pedidoId,
    'despacho_venta_id' => $despachoId,
    'serie_documento_id' => $serieDevolucionId,
    'correlativo' => 1,
    'usuario_id' => $usuario->getKey(),
    'numero' => 'RND-000001',
    'clave_idempotencia' => $prefijo,
    'hash_solicitud' => hash('sha256', 'devolucion-'.$prefijo),
    'fecha' => $fecha,
    'observacion' => 'Fixture de concurrencia conservado.',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$documentoId = (int) DB::table('documentos_financieros_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'pedido_venta_id' => $pedidoId,
    'tercero_id' => $tercero->getKey(),
    'serie_documento_id' => $serieDocumentoId,
    'correlativo' => 1,
    'usuario_confirma_id' => $usuario->getKey(),
    'naturaleza' => 'comercial_no_fiscal',
    'numero' => 'RFD-000001',
    'fecha' => $fecha,
    'condicion_pago' => 'credito',
    'moneda' => 'PEN',
    'tipo_cambio' => '1.0000000000',
    'subtotal' => '100.00',
    'total_descuento' => '0.00',
    'base_imponible' => '100.00',
    'total_impuesto' => '0.00',
    'total' => '100.00',
    'idempotency_key' => 'race-doc-'.$prefijo,
    'solicitud_hash' => hash('sha256', 'documento-'.$prefijo),
    'confirmado_at' => $fechaHora,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$cuentaId = (int) DB::table('cuentas_por_cobrar')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'documento_financiero_venta_id' => $documentoId,
    'tercero_id' => $tercero->getKey(),
    'fecha_emision' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1.0000000000',
    'importe_total' => '100.00',
    'importe_total_moneda_base' => '100.00',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$cuotaId = (int) DB::table('cuentas_por_cobrar_cuotas')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'cuenta_por_cobrar_id' => $cuentaId,
    'numero' => 1,
    'fecha_vencimiento' => $fecha,
    'porcentaje' => '100.0000',
    'importe' => '100.00',
    'importe_moneda_base' => '100.00',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$notaId = (int) DB::table('notas_credito_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'devolucion_venta_id' => $devolucionId,
    'tercero_id' => $tercero->getKey(),
    'serie_documento_id' => $serieNotaId,
    'correlativo' => 1,
    'usuario_registra_id' => $usuario->getKey(),
    'naturaleza' => 'comercial_no_fiscal',
    'numero' => 'RNC-000001',
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1.0000000000',
    'importe_total' => '10.00',
    'importe_total_moneda_base' => '10.00',
    'clave_idempotencia' => 'race-nota-'.$prefijo,
    'solicitud_hash' => hash('sha256', 'nota-'.$prefijo),
    'confirmado_at' => $fechaHora,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);

$procesos = [];
foreach (['A', 'B'] as $sufijoSolicitud) {
    $tuberias = [];
    $clave = 'race-aplicar-'.$sufijoSolicitud.'-'.$prefijo;
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, '--worker', (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $notaId, (string) $cuentaId, (string) $cuotaId, $clave],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        dirname(__DIR__, 2),
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a credit application worker. Fixtures were retained.\n");
        exit(10);
    }
    stream_set_timeout($tuberias[1], 60);
    $listo = trim((string) fgets($tuberias[1]));
    if ($listo !== 'listo') {
        fclose($tuberias[0]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        proc_terminate($proceso);
        fwrite(STDERR, "A credit application worker did not reach the synchronization barrier. Fixtures were retained.\n");
        exit(11);
    }
    $procesos[] = [$proceso, $tuberias[0], $tuberias[1], $tuberias[2]];
}

foreach ($procesos as [$proceso, $entrada]) {
    fwrite($entrada, "iniciar\n");
    fflush($entrada);
    fclose($entrada);
}

$resultados = [];
foreach ($procesos as [$proceso, $entrada, $salida, $error]) {
    $texto = trim(stream_get_contents($salida));
    $errorTexto = trim(stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $errorTexto !== '') {
        fwrite(STDERR, "A credit application worker failed; fixtures were retained.\n");
        exit(12);
    }
    $resultados[] = $texto;
}

sort($resultados);
$esperados = ['aplicacion_confirmada', 'aplicacion_rechazada_422'];
sort($esperados);
$aplicaciones = DB::table('nota_credito_venta_aplicaciones')
    ->where('empresa_id', $empresa->getKey())
    ->where('nota_credito_venta_id', $notaId)
    ->get();
$totalAplicado = DB::table('nota_credito_venta_aplicaciones')
    ->where('empresa_id', $empresa->getKey())
    ->where('nota_credito_venta_id', $notaId)
    ->sum('importe_cuenta');
$saldoDisponible = BigDecimal::of('10.00')->minus((string) $totalAplicado)->toScale(2);
$saldoPendienteCuota = BigDecimal::of('100.00')->minus((string) $totalAplicado)->toScale(2);

if ($resultados !== $esperados || $aplicaciones->count() !== 1
    || ! BigDecimal::of((string) $aplicaciones->sole()->importe_cuenta)->isEqualTo('8.00')
    || ! $saldoDisponible->isEqualTo('2.00')
    || ! $saldoPendienteCuota->isEqualTo('92.00')) {
    fwrite(STDERR, "The concurrent credit application invariant failed; fixtures were retained.\n");
    exit(13);
}

echo "MariaDB/InnoDB concurrent credit application connections: 2\n";
echo "One 8.00 PEN application accepted; one rejected with HTTP 422; credit remainder: 2.00 PEN; account balance: 92.00 PEN\n";
echo "Fixtures retained in the existing dedicated test schema; no cleanup was performed.\n";
