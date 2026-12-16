<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\DevolucionService;
use App\Services\DocumentoFinancieroVentaService;
use App\Services\InventarioService;
use App\Services\NotaCreditoVentaService;
use App\Services\VentaService;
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
    fwrite(STDERR, "Refusing to run outside an existing dedicated concurrency schema.\n");
    exit(2);
}
$target = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
if (($target->database_name ?? null) !== $database || ! str_contains((string) ($target->version ?? ''), '10.4.32-MariaDB')) {
    fwrite(STDERR, "Refusing to run against an unexpected MariaDB target.\n");
    exit(3);
}

$migracionesRequeridas = [
    '2026_12_04_180000_create_terceros_table',
    '2026_12_04_190000_create_catalogo_productos_tables',
    '2026_12_04_200000_create_almacenes_table',
    '2026_12_04_210000_create_inventario_tables',
    '2026_12_04_230000_create_ventas_tables',
    '2026_12_07_112000_add_condiciones_pago_y_cuotas_a_ventas',
    '2026_12_07_113000_create_series_documentos_venta',
    '2026_12_07_115000_create_devoluciones_compra_venta_tables',
    '2026_12_07_119000_expand_cantidades_a_seis_decimales',
    '2026_12_07_122000_create_notas_venta_table',
    '2026_12_07_123000_create_documentos_financieros_venta_tables',
    '2026_12_08_100000_create_notas_credito_venta_tables',
];
$registradas = DB::table('migrations')->whereIn('migration', $migracionesRequeridas)->pluck('migration')->all();
if (array_diff($migracionesRequeridas, $registradas) !== []) {
    fwrite(STDERR, "Refusing to run because required migrations are not recorded as complete. No migration was executed.\n");
    exit(4);
}

$tablas = [
    'empresas', 'users', 'empresa_usuario', 'terceros', 'unidades_medida', 'productos', 'almacenes',
    'series_documentos', 'operaciones_inventario', 'existencias_almacen', 'movimientos_inventario',
    'pedidos_venta', 'pedido_venta_detalles', 'despachos_venta', 'despacho_venta_detalles',
    'devoluciones_venta', 'devolucion_venta_detalles', 'documentos_financieros_venta',
    'documento_financiero_venta_detalles', 'cuentas_por_cobrar', 'cuentas_por_cobrar_cuotas',
    'notas_credito_venta', 'nota_credito_venta_detalles', 'nota_credito_venta_aplicaciones',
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

if (($argv[1] ?? null) === '--preflight') {
    echo "Read-only preflight passed for the existing MariaDB/InnoDB sales and credit-note schema. No fixture or migration was written.\n";
    exit(0);
}

if (($argv[1] ?? null) === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $devolucionId = (int) ($argv[4] ?? 0);
    $fecha = (string) ($argv[5] ?? '');
    $clave = (string) ($argv[6] ?? '');
    $motivo = (string) ($argv[7] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    DB::selectOne('SELECT 1');

    fwrite(STDOUT, "listo\n");
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'iniciar') {
        fwrite(STDERR, "The note credit issuance worker did not receive its start signal.\n");
        exit(7);
    }

    try {
        app(NotaCreditoVentaService::class)->emitir($empresa, $usuario, $devolucionId, [
            'clave_idempotencia' => $clave,
            'fecha' => $fecha,
            'motivo' => $motivo,
        ]);
        fwrite(STDOUT, "emision_confirmada\n");
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A competing note credit issuance returned an unexpected HTTP status.\n");
            exit(8);
        }
        fwrite(STDOUT, "emision_rechazada_409\n");
    } catch (Throwable) {
        fwrite(STDERR, "A note credit issuance worker failed; diagnostics were withheld.\n");
        exit(9);
    }

    exit(0);
}

$prefijo = Str::uuid()->toString();
$sufijo = strtoupper(substr(str_replace('-', '', $prefijo), 0, 12));
$fecha = now()->toDateString();
$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba emision concurrente nota '.$prefijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador emision nota concurrente',
    'email' => $prefijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$cliente = $empresa->terceros()->create([
    'tipo_documento' => '06',
    'numero_documento' => (string) random_int(10_000_000, 99_999_999),
    'razon_social' => 'Cliente prueba '.$prefijo,
    'es_cliente' => true,
    'activo' => true,
]);
$unidad = $empresa->unidadesMedida()->create([
    'codigo' => 'U'.substr($sufijo, 0, 8),
    'descripcion' => 'Unidad de prueba concurrente',
    'simbolo' => 'und',
    'activo' => true,
]);
$producto = $empresa->productos()->create([
    'unidad_medida_id' => $unidad->getKey(),
    'codigo' => 'NCV-'.$sufijo,
    'nombre' => 'Producto prueba emision nota concurrente',
    'tipo' => 'producto',
    'precio_venta' => '10.00',
    'controla_existencias' => true,
    'activo' => true,
]);
$almacen = $empresa->almacenes()->create([
    'codigo' => 'A'.substr($sufijo, 0, 8),
    'nombre' => 'Almacen prueba emision nota concurrente',
    'activo' => true,
]);

app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
    'almacen_id' => (int) $almacen->getKey(),
    'producto_id' => (int) $producto->getKey(),
    'cantidad' => '1',
    'costo_unitario' => '5.00',
]);
$pedido = app(VentaService::class)->crear($empresa, $usuario, [
    'tercero_id' => (int) $cliente->getKey(),
    'fecha' => $fecha,
    'detalles' => [['producto_id' => (int) $producto->getKey(), 'cantidad' => '1']],
]);
$pedido = app(VentaService::class)->aprobar($empresa, $usuario, (int) $pedido->getKey());
$detallePedido = $pedido->detalles()->firstOrFail();
$despacho = app(VentaService::class)->despachar($empresa, $usuario, (int) $pedido->getKey(), [
    'numero' => 'DSP-'.$sufijo,
    'almacen_id' => (int) $almacen->getKey(),
    'fecha' => $fecha,
    'detalles' => [['detalle_id' => (int) $detallePedido->getKey(), 'cantidad' => '1']],
]);
$detalleDespacho = $despacho->detalles()->firstOrFail();
app(DocumentoFinancieroVentaService::class)->emitir($empresa, $usuario, (int) $pedido->getKey(), [
    'idempotency_key' => 'emitir-doc-'.$sufijo,
    'fecha' => $fecha,
    'condicion_pago' => 'contado',
    'detalles' => [['pedido_venta_detalle_id' => (int) $detallePedido->getKey(), 'cantidad' => '1']],
]);
$resultadoDevolucion = app(DevolucionService::class)->registrarVenta(
    $empresa,
    $usuario,
    (int) $pedido->getKey(),
    (int) $despacho->getKey(),
    [
        'clave_idempotencia' => $prefijo,
        'fecha' => $fecha,
        'detalles' => [['detalle_origen_id' => (int) $detalleDespacho->getKey(), 'cantidad' => '1']],
    ],
);
$devolucionId = (int) $resultadoDevolucion['devolucion']->getKey();

$procesos = [];
foreach (['A', 'B'] as $solicitud) {
    $tuberias = [];
    $proceso = proc_open(
        [
            PHP_BINARY,
            __FILE__,
            '--worker',
            (string) $empresa->getKey(),
            (string) $usuario->getKey(),
            (string) $devolucionId,
            $fecha,
            'race-emitir-'.$solicitud.'-'.$sufijo,
            'Prueba emision concurrente '.$solicitud,
        ],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        dirname(__DIR__, 2),
    );
    if (! is_resource($proceso)) {
        fwrite(STDERR, "Unable to start a note credit issuance worker. Fixtures were retained.\n");
        exit(10);
    }
    stream_set_timeout($tuberias[1], 60);
    if (trim((string) fgets($tuberias[1])) !== 'listo') {
        fclose($tuberias[0]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        proc_terminate($proceso);
        fwrite(STDERR, "A note credit issuance worker did not reach the start barrier. Fixtures were retained.\n");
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
        fwrite(STDERR, "A note credit issuance worker failed; fixtures were retained.\n");
        exit(12);
    }
    $resultados[] = $texto;
}

sort($resultados);
$esperados = ['emision_confirmada', 'emision_rechazada_409'];
sort($esperados);
$nota = DB::table('notas_credito_venta')->where('empresa_id', $empresa->getKey())->where('devolucion_venta_id', $devolucionId)->first();
$cantidadDetalles = $nota === null ? 0 : DB::table('nota_credito_venta_detalles')
    ->where('empresa_id', $empresa->getKey())->where('nota_credito_venta_id', $nota->id)->count();
$aplicaciones = $nota === null ? collect() : DB::table('nota_credito_venta_aplicaciones')
    ->where('empresa_id', $empresa->getKey())->where('nota_credito_venta_id', $nota->id)->get();
$importeAplicado = $aplicaciones->reduce(
    fn (BigDecimal $suma, object $aplicacion): BigDecimal => $suma->plus((string) $aplicacion->importe_cuenta)->toScale(2),
    BigDecimal::zero()->toScale(2),
);

if ($resultados !== $esperados || $nota === null || $cantidadDetalles !== 1
    || $aplicaciones->count() !== 1 || ! BigDecimal::of((string) $nota->importe_total)->isEqualTo('10.00')
    || ! $importeAplicado->isEqualTo('10.00')) {
    fwrite(STDERR, "The concurrent note credit issuance invariant failed; fixtures were retained.\n");
    exit(13);
}

echo "MariaDB/InnoDB concurrent note credit issuance connections: 2\n";
echo "One note was issued for the return; the incompatible competitor received HTTP 409; one detail and one 10.00 PEN CxC application remain.\n";
echo "Fixtures retained in the existing dedicated test schema; no cleanup was performed.\n";
