<?php

use App\Models\Empresa;
use App\Models\NotaCreditoVenta;
use App\Models\User;
use App\Services\NotaCreditoVentaService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mariadb'
    || ! str_starts_with((string) config('database.connections.mariadb.database'), 'camdix_erp_concurrency_test_')) {
    fwrite(STDERR, "Refusing to run outside local MariaDB 10.4.32 and an existing dedicated concurrency schema.\n");
    exit(2);
}
$database = (string) config('database.connections.mariadb.database');
$target = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
if (($target->database_name ?? null) !== $database || ! str_contains((string) ($target->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(2);
}

$migracionesRequeridas = [
    '2026_12_04_100000_add_empresa_id_to_personal_access_tokens_table',
    '2026_12_04_144330_create_permission_tables',
    '2026_12_04_150000_add_descripcion_y_codigo_sistema_to_roles_table',
    '2026_12_04_180000_create_terceros_table',
    '2026_12_04_200000_create_almacenes_table',
    '2026_12_04_230000_create_ventas_tables',
    '2026_12_07_113000_create_series_documentos_venta',
    '2026_12_07_115000_create_devoluciones_compra_venta_tables',
    '2026_12_08_100000_create_notas_credito_venta_tables',
];
$migracionesExistentes = DB::table('migrations')->whereIn('migration', $migracionesRequeridas)->pluck('migration')->all();
if (array_diff($migracionesRequeridas, $migracionesExistentes) !== []) {
    fwrite(STDERR, "Refusing to run because required migrations are not recorded as complete. No migration was executed.\n");
    exit(3);
}

$tablas = [
    'empresas', 'users', 'empresa_usuario', 'terceros', 'almacenes', 'series_documentos', 'pedidos_venta',
    'despachos_venta', 'devoluciones_venta', 'notas_credito_venta', 'reversiones_notas_credito_venta',
];
foreach ($tablas as $tabla) {
    if (! Schema::hasTable($tabla)) {
        fwrite(STDERR, "Refusing to run because a required table is missing.\n");
        exit(4);
    }
}
$marcadores = implode(',', array_fill(0, count($tablas), '?'));
$motores = DB::select(
    'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('.$marcadores.')',
    $tablas,
);
if (count($motores) !== count($tablas) || collect($motores)->contains(fn (object $fila): bool => strtoupper((string) $fila->engine) !== 'INNODB')) {
    fwrite(STDERR, "Refusing to run because the required tables are not all InnoDB.\n");
    exit(4);
}

if (($argv[1] ?? null) === '--preflight') {
    echo "Read-only preflight passed for the existing isolated MariaDB/InnoDB schema. No fixtures or migrations were written.\n";
    exit(0);
}

if (($argv[1] ?? null) === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $notaId = (int) ($argv[4] ?? 0);
    $clave = (string) ($argv[5] ?? '');
    $motivo = (string) ($argv[6] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    DB::selectOne('SELECT 1');

    fwrite(STDOUT, "listo\n");
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'iniciar') {
        fwrite(STDERR, "The reversal worker did not receive its start signal.\n");
        exit(5);
    }

    try {
        app(NotaCreditoVentaService::class)->revertir($empresa, $usuario, $notaId, [
            'clave_idempotencia' => $clave,
            'fecha' => now()->toDateString(),
            'motivo' => $motivo,
        ]);
        fwrite(STDOUT, "reversion_confirmada\n");
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A competing note credit reversal returned an unexpected HTTP status.\n");
            exit(6);
        }
        fwrite(STDOUT, "reversion_rechazada_409\n");
    } catch (Throwable) {
        fwrite(STDERR, "A note credit reversal worker failed; diagnostics were withheld.\n");
        exit(7);
    }

    exit(0);
}

$prefijo = Str::uuid()->toString();
$sufijo = strtoupper(substr(str_replace('-', '', $prefijo), 0, 12));
$fecha = now()->toDateString();
$fechaHora = now()->toDateTimeString();

$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba reversion concurrente nota '.$prefijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador reversion nota concurrente',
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
    'codigo' => 'RV'.substr($sufijo, 0, 8),
    'nombre' => 'Almacen prueba reversion nota concurrente',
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
$serieDevolucion = $crearSerie('devolucion_venta', 'DV'.substr($sufijo, 0, 8));
$serieNota = $crearSerie('nota_credito_venta', 'NC'.substr($sufijo, 0, 8));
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
    'numero' => 'DS-'.$sufijo,
    'fecha' => $fecha,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$devolucionId = (int) DB::table('devoluciones_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'pedido_venta_id' => $pedidoId,
    'despacho_venta_id' => $despachoId,
    'serie_documento_id' => $serieDevolucion,
    'correlativo' => 1,
    'usuario_id' => $usuario->getKey(),
    'numero' => 'DV-'.$sufijo,
    'clave_idempotencia' => $prefijo,
    'hash_solicitud' => hash('sha256', 'devolucion-'.$prefijo),
    'fecha' => $fecha,
    'observacion' => 'Fixture de concurrencia conservado.',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$notaId = (int) DB::table('notas_credito_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'devolucion_venta_id' => $devolucionId,
    'tercero_id' => $tercero->getKey(),
    'serie_documento_id' => $serieNota,
    'correlativo' => 1,
    'usuario_registra_id' => $usuario->getKey(),
    'naturaleza' => 'comercial_no_fiscal',
    'numero' => 'NC-'.$sufijo,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1.0000000000',
    'importe_total' => '10.00',
    'importe_total_moneda_base' => '10.00',
    'clave_idempotencia' => 'nota-reversion-'.$prefijo,
    'solicitud_hash' => hash('sha256', 'nota-'.$prefijo),
    'confirmado_at' => $fechaHora,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);

$procesos = [];
foreach (['A', 'B'] as $solicitud) {
    $tuberias = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, '--worker', (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $notaId, 'rev-'.$solicitud.'-'.$sufijo, 'Prueba concurrente '.$solicitud],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        dirname(__DIR__, 2),
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a note credit reversal worker. Fixtures were retained.\n");
        exit(8);
    }
    stream_set_timeout($tuberias[1], 60);
    if (trim((string) fgets($tuberias[1])) !== 'listo') {
        fclose($tuberias[0]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        proc_terminate($proceso);
        fwrite(STDERR, "A note credit reversal worker did not reach the start barrier. Fixtures were retained.\n");
        exit(9);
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
        fwrite(STDERR, "A note credit reversal worker failed; fixtures were retained.\n");
        exit(10);
    }
    $resultados[] = $texto;
}

sort($resultados);
$esperados = ['reversion_confirmada', 'reversion_rechazada_409'];
sort($esperados);
$reversiones = DB::table('reversiones_notas_credito_venta')
    ->where('empresa_id', $empresa->getKey())
    ->where('nota_credito_venta_id', $notaId)
    ->get();
$nota = NotaCreditoVenta::query()->findOrFail($notaId);

if ($resultados !== $esperados || $reversiones->count() !== 1
    || ! in_array($reversiones->sole()->motivo, ['Prueba concurrente A', 'Prueba concurrente B'], true)
    || ! app(NotaCreditoVentaService::class)->saldoDisponible($nota)->isEqualTo('0.00')) {
    fwrite(STDERR, "The concurrent note credit reversal invariant failed; fixtures were retained.\n");
    exit(11);
}

echo "MariaDB/InnoDB concurrent note credit reversal connections: 2\n";
echo "One reversal accepted; the competing incompatible request received HTTP 409; exactly one immutable reversal remains.\n";
echo "Fixtures retained in the existing dedicated test schema; no cleanup was performed.\n";
