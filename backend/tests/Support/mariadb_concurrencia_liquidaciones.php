<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\LiquidacionFinancieraService;
use App\Services\SesionCajaService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! in_array($argv[1] ?? null, ['--run', '--worker'], true)) {
    fwrite(STDERR, "This persistent-fixture concurrency test requires an explicit --run argument.\n");
    exit(1);
}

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
    '2026_12_07_124000_create_facturas_proveedor_y_cuentas_pagar_tables',
    '2026_12_07_126000_create_operaciones_y_movimientos_tesoreria_tables',
];
foreach ($migracionesRequeridas as $migracion) {
    if (! DB::table('migrations')->where('migration', $migracion)->exists()) {
        fwrite(STDERR, "Refusing to run before the receivable, payable, and treasury schemas are migrated.\n");
        exit(4);
    }
}

$tablas = [
    'empresas',
    'users',
    'empresa_usuario',
    'terceros',
    'ordenes_compra',
    'pedidos_venta',
    'facturas_proveedor',
    'documentos_financieros_venta',
    'cuentas_por_cobrar',
    'cuentas_por_cobrar_cuotas',
    'cuentas_por_pagar',
    'cuenta_por_pagar_cuotas',
    'cajas',
    'sesiones_caja',
    'medios_pago',
    'cobros',
    'cobro_aplicaciones',
    'pagos',
    'pago_aplicaciones',
    'movimientos_tesoreria',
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
    $tipo = (string) ($argv[2] ?? '');
    $empresaId = (int) ($argv[3] ?? 0);
    $usuarioId = (int) ($argv[4] ?? 0);
    $operacionId = (int) ($argv[5] ?? 0);
    $aplicacionesJson = (string) ($argv[6] ?? '');
    $clave = (string) ($argv[7] ?? '');
    if (! in_array($tipo, ['cobro', 'pago'], true)) {
        fwrite(STDERR, "Refusing an unknown settlement worker type.\n");
        exit(7);
    }
    try {
        $aplicaciones = json_decode($aplicacionesJson, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        fwrite(STDERR, "Refusing an invalid settlement payload.\n");
        exit(7);
    }
    if (! is_array($aplicaciones) || ! array_is_list($aplicaciones) || $aplicaciones === []) {
        fwrite(STDERR, "Refusing an empty or invalid settlement payload.\n");
        exit(7);
    }

    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    DB::selectOne('SELECT 1');
    fwrite(STDOUT, 'listo:'.count($aplicaciones)."\n");
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'iniciar') {
        fwrite(STDERR, "The settlement worker did not receive its start signal.\n");
        exit(8);
    }

    $datos = [
        'clave_idempotencia' => $clave,
        'aplicaciones' => $aplicaciones,
    ];

    try {
        $servicio = app(LiquidacionFinancieraService::class);
        if ($tipo === 'cobro') {
            $servicio->aplicarCobro($empresa, $usuario, $operacionId, $datos);
        } else {
            $servicio->aplicarPago($empresa, $usuario, $operacionId, $datos);
        }
        fwrite(STDOUT, "aplicacion_confirmada\n");
    } catch (ValidationException) {
        fwrite(STDOUT, "aplicacion_rechazada_validacion\n");
    } catch (Throwable $error) {
        $codigoError = preg_match('/^\d{1,5}$/', (string) $error->getCode()) === 1 ? (string) $error->getCode() : 'n/a';
        $estadoHttp = $error instanceof HttpExceptionInterface ? ' HTTP '.$error->getStatusCode() : '';
        $mensajeHttp = $error instanceof HttpExceptionInterface ? ' '.$error->getMessage() : '';
        fwrite(STDERR, 'Worker exception: '.get_class($error).$estadoHttp.$mensajeHttp.' (code '.$codigoError.").\n");
        exit(9);
    }

    exit(0);
}

$ejecutarCarrera = static function (
    string $tipo,
    string $escenario,
    Empresa $empresa,
    User $usuario,
    array $operaciones,
    string $prefijo
): array {
    $procesos = [];
    foreach (['A', 'B'] as $sufijoSolicitud) {
        $tuberias = [];
        $clave = 'race-'.$tipo.'-'.$escenario.'-'.$sufijoSolicitud.'-'.$prefijo;
        $operacion = $operaciones[$sufijoSolicitud];
        $proceso = proc_open(
            [PHP_BINARY, __FILE__, '--worker', $tipo, (string) $empresa->getKey(), (string) $usuario->getKey(), (string) $operacion['id'], json_encode($operacion['aplicaciones'], JSON_THROW_ON_ERROR), $clave],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $tuberias,
            dirname(__DIR__, 2),
        );
        if (! is_resource($proceso)) {
            fwrite(STDERR, "Unable to start a settlement worker. Fixtures were retained.\n");
            exit(10);
        }
        stream_set_timeout($tuberias[1], 60);
        $listo = trim((string) fgets($tuberias[1]));
        $esperado = 'listo:'.count($operacion['aplicaciones']);
        if ($listo !== $esperado) {
            fclose($tuberias[0]);
            fclose($tuberias[1]);
            fclose($tuberias[2]);
            proc_terminate($proceso);
            fwrite(STDERR, "A settlement worker did not reach the synchronization barrier. Fixtures were retained.\n");
            exit(11);
        }
        fwrite(STDOUT, 'Worker '.$sufijoSolicitud.' reached barrier with '.count($operacion['aplicaciones'])." application(s).\n");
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
            $diagnostico = str_starts_with($errorTexto, 'Worker exception: ')
                ? substr($errorTexto, 0, 160)
                : 'unexpected worker stderr; details withheld';
            fwrite(STDERR, "A settlement worker failed (exit {$codigo}; {$diagnostico}); fixtures were retained.\n");
            exit(12);
        }
        $resultados[] = $texto;
    }
    sort($resultados);

    return $resultados;
};

$prefijo = Str::uuid()->toString();
$sufijo = strtoupper(substr(str_replace('-', '', $prefijo), 0, 12));
$ahora = now();
$fecha = $ahora->toDateString();
$fechaHora = $ahora->toDateTimeString();

$empresa = Empresa::query()->create([
    'razon_social' => 'Prueba concurrencia liquidaciones '.$prefijo,
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_moneda' => 'PEN',
    'activo' => true,
]);
$usuario = User::query()->create([
    'name' => 'Operador liquidaciones concurrentes',
    'email' => $prefijo.'@camdix.test',
    'password' => bcrypt(Str::random(32)),
]);
$empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);
$cliente = $empresa->terceros()->create([
    'tipo_documento' => '06',
    'numero_documento' => (string) random_int(10_000_000, 99_999_999),
    'razon_social' => 'Cliente '.$prefijo,
    'es_cliente' => true,
    'activo' => true,
]);
$proveedor = $empresa->terceros()->create([
    'tipo_documento' => '06',
    'numero_documento' => (string) random_int(10_000_000, 99_999_999),
    'razon_social' => 'Proveedor '.$prefijo,
    'es_proveedor' => true,
    'activo' => true,
]);

$pedidoVentaId = (int) DB::table('pedidos_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'tercero_id' => $cliente->getKey(),
    'usuario_solicita_id' => $usuario->getKey(),
    'numero' => 'RC-'.$sufijo,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'estado' => 'completado',
    'subtotal' => '100.00',
    'condicion_pago' => 'credito',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$serieVentaId = (int) DB::table('series_documentos')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'tipo_documento' => 'documento_financiero_venta',
    'codigo_serie' => 'R'.substr($sufijo, 0, 11),
    'ultimo_correlativo' => 1,
    'longitud_correlativo' => 6,
    'predeterminada' => false,
    'activo' => true,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$documentoVentaId = (int) DB::table('documentos_financieros_venta')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'pedido_venta_id' => $pedidoVentaId,
    'tercero_id' => $cliente->getKey(),
    'serie_documento_id' => $serieVentaId,
    'correlativo' => 1,
    'usuario_confirma_id' => $usuario->getKey(),
    'naturaleza' => 'comercial_no_fiscal',
    'numero' => 'RCV-'.$sufijo,
    'fecha' => $fecha,
    'condicion_pago' => 'credito',
    'moneda' => 'PEN',
    'tipo_cambio' => '1.0000000000',
    'subtotal' => '100.00',
    'total_descuento' => '0.00',
    'base_imponible' => '100.00',
    'total_impuesto' => '0.00',
    'total' => '100.00',
    'idempotency_key' => 'race-venta-'.$prefijo,
    'solicitud_hash' => hash('sha256', 'venta-'.$prefijo),
    'confirmado_at' => $fechaHora,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$cuentaCobrarId = (int) DB::table('cuentas_por_cobrar')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'documento_financiero_venta_id' => $documentoVentaId,
    'tercero_id' => $cliente->getKey(),
    'fecha_emision' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1.0000000000',
    'importe_total' => '100.00',
    'importe_total_moneda_base' => '100.00',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$cuotaCobrarId = (int) DB::table('cuentas_por_cobrar_cuotas')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'cuenta_por_cobrar_id' => $cuentaCobrarId,
    'numero' => 1,
    'fecha_vencimiento' => $fecha,
    'porcentaje' => '100.0000',
    'importe' => '100.00',
    'importe_moneda_base' => '100.00',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);

$pedidoCompraId = (int) DB::table('ordenes_compra')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'tercero_id' => $proveedor->getKey(),
    'usuario_solicita_id' => $usuario->getKey(),
    'numero' => 'RCP-'.$sufijo,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'estado' => 'recibida',
    'subtotal' => '100.00',
    'observacion' => 'Fixture para concurrencia de CxP.',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$facturaProveedorId = (int) DB::table('facturas_proveedor')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'proveedor_id' => $proveedor->getKey(),
    'orden_compra_id' => $pedidoCompraId,
    'usuario_registra_id' => $usuario->getKey(),
    'usuario_confirma_id' => $usuario->getKey(),
    'documento_tipo' => '01',
    'documento_serie' => 'F001',
    'documento_numero' => $sufijo,
    'fecha_documento' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1.00000000',
    'condicion_pago' => 'credito',
    'total' => '100.00',
    'total_moneda_base' => '100.00',
    'estado' => 'confirmada',
    'confirmada_at' => $fechaHora,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$cuentaPagarId = (int) DB::table('cuentas_por_pagar')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'factura_proveedor_id' => $facturaProveedorId,
    'proveedor_id' => $proveedor->getKey(),
    'moneda' => 'PEN',
    'tipo_cambio' => '1.00000000',
    'total' => '100.00',
    'total_moneda_base' => '100.00',
    'reconocida_at' => $fechaHora,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$cuotaPagarId = (int) DB::table('cuenta_por_pagar_cuotas')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'cuenta_por_pagar_id' => $cuentaPagarId,
    'numero' => 1,
    'fecha_vencimiento' => $fecha,
    'porcentaje' => '100.0000',
    'importe' => '100.00',
    'importe_moneda_base' => '100.00',
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);

$crearCuentaPagarMulti = static function (int $numero) use ($empresa, $proveedor, $usuario, $fecha, $fechaHora, $sufijo): array {
    $ordenId = (int) DB::table('ordenes_compra')->insertGetId([
        'empresa_id' => $empresa->getKey(),
        'tercero_id' => $proveedor->getKey(),
        'usuario_solicita_id' => $usuario->getKey(),
        'numero' => 'RCM'.$numero.'-'.$sufijo,
        'fecha' => $fecha,
        'moneda' => 'PEN',
        'estado' => 'recibida',
        'subtotal' => '100.00',
        'observacion' => 'Fixture multifactura para concurrencia CxP.',
        'created_at' => $fechaHora,
        'updated_at' => $fechaHora,
    ]);
    $facturaId = (int) DB::table('facturas_proveedor')->insertGetId([
        'empresa_id' => $empresa->getKey(),
        'proveedor_id' => $proveedor->getKey(),
        'orden_compra_id' => $ordenId,
        'usuario_registra_id' => $usuario->getKey(),
        'usuario_confirma_id' => $usuario->getKey(),
        'documento_tipo' => '01',
        'documento_serie' => 'FM'.str_pad((string) $numero, 2, '0', STR_PAD_LEFT),
        'documento_numero' => $sufijo,
        'fecha_documento' => $fecha,
        'moneda' => 'PEN',
        'tipo_cambio' => '1.00000000',
        'condicion_pago' => 'credito',
        'total' => '100.00',
        'total_moneda_base' => '100.00',
        'estado' => 'confirmada',
        'confirmada_at' => $fechaHora,
        'created_at' => $fechaHora,
        'updated_at' => $fechaHora,
    ]);
    $cuentaId = (int) DB::table('cuentas_por_pagar')->insertGetId([
        'empresa_id' => $empresa->getKey(),
        'factura_proveedor_id' => $facturaId,
        'proveedor_id' => $proveedor->getKey(),
        'moneda' => 'PEN',
        'tipo_cambio' => '1.00000000',
        'total' => '100.00',
        'total_moneda_base' => '100.00',
        'reconocida_at' => $fechaHora,
        'created_at' => $fechaHora,
        'updated_at' => $fechaHora,
    ]);
    $cuotaId = (int) DB::table('cuenta_por_pagar_cuotas')->insertGetId([
        'empresa_id' => $empresa->getKey(),
        'cuenta_por_pagar_id' => $cuentaId,
        'numero' => 1,
        'fecha_vencimiento' => $fecha,
        'porcentaje' => '100.0000',
        'importe' => '100.00',
        'importe_moneda_base' => '100.00',
        'created_at' => $fechaHora,
        'updated_at' => $fechaHora,
    ]);

    return [$cuentaId, $cuotaId];
};
$cuentaPagarMultiA = $crearCuentaPagarMulti(1);
$cuentaPagarMultiB = $crearCuentaPagarMulti(2);

$caja = $empresa->cajas()->create([
    'codigo' => 'RCL-'.$sufijo,
    'nombre' => 'Caja para concurrencia financiera',
    'moneda' => 'PEN',
    'activo' => true,
]);
$sesion = app(SesionCajaService::class)->abrir($empresa, $usuario, [
    'caja_id' => $caja->getKey(),
    'importe_apertura' => '500.00',
    'tipo_cambio' => '1',
]);
$medioPagoId = (int) DB::table('medios_pago')->insertGetId([
    'empresa_id' => $empresa->getKey(),
    'codigo' => 'RCL-'.$sufijo,
    'nombre' => 'Medio de prueba de concurrencia',
    'tipo' => 'efectivo',
    'descripcion' => 'Fixture de pruebas; no es un medio real.',
    'activo' => true,
    'created_at' => $fechaHora,
    'updated_at' => $fechaHora,
]);
$liquidaciones = app(LiquidacionFinancieraService::class);
$cobroA = $liquidaciones->registrarCobro($empresa, $usuario, [
    'cliente_id' => $cliente->getKey(),
    'origen_tipo' => 'caja',
    'caja_id' => $caja->getKey(),
    'sesion_caja_id' => $sesion->getKey(),
    'medio_pago_id' => $medioPagoId,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1',
    'importe_total' => '70.00',
    'clave_idempotencia' => 'race-cobro-a-'.$prefijo,
]);
$cobroB = $liquidaciones->registrarCobro($empresa, $usuario, [
    'cliente_id' => $cliente->getKey(),
    'origen_tipo' => 'caja',
    'caja_id' => $caja->getKey(),
    'sesion_caja_id' => $sesion->getKey(),
    'medio_pago_id' => $medioPagoId,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1',
    'importe_total' => '70.00',
    'clave_idempotencia' => 'race-cobro-b-'.$prefijo,
]);
$pagoA = $liquidaciones->registrarPago($empresa, $usuario, [
    'proveedor_id' => $proveedor->getKey(),
    'origen_tipo' => 'caja',
    'caja_id' => $caja->getKey(),
    'sesion_caja_id' => $sesion->getKey(),
    'medio_pago_id' => $medioPagoId,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1',
    'importe_total' => '70.00',
    'clave_idempotencia' => 'race-pago-a-'.$prefijo,
]);
$pagoB = $liquidaciones->registrarPago($empresa, $usuario, [
    'proveedor_id' => $proveedor->getKey(),
    'origen_tipo' => 'caja',
    'caja_id' => $caja->getKey(),
    'sesion_caja_id' => $sesion->getKey(),
    'medio_pago_id' => $medioPagoId,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1',
    'importe_total' => '70.00',
    'clave_idempotencia' => 'race-pago-b-'.$prefijo,
]);
$pagoMulti = $liquidaciones->registrarPago($empresa, $usuario, [
    'proveedor_id' => $proveedor->getKey(),
    'origen_tipo' => 'caja',
    'caja_id' => $caja->getKey(),
    'sesion_caja_id' => $sesion->getKey(),
    'medio_pago_id' => $medioPagoId,
    'fecha' => $fecha,
    'moneda' => 'PEN',
    'tipo_cambio' => '1',
    'importe_total' => '100.00',
    'clave_idempotencia' => 'race-pago-multicuenta-'.$prefijo,
]);

$esperados = ['aplicacion_confirmada', 'aplicacion_rechazada_validacion'];
sort($esperados);
echo "Starting concurrent receivable single-installment scenario.\n";
fflush(STDOUT);
$resultadosCobro = $ejecutarCarrera('cobro', 'cuota', $empresa, $usuario, [
    'A' => ['id' => (int) $cobroA->getKey(), 'aplicaciones' => [['cuenta_id' => $cuentaCobrarId, 'cuota_id' => $cuotaCobrarId, 'importe_operacion' => '70.00', 'importe_cuenta' => '70.00']]],
    'B' => ['id' => (int) $cobroB->getKey(), 'aplicaciones' => [['cuenta_id' => $cuentaCobrarId, 'cuota_id' => $cuotaCobrarId, 'importe_operacion' => '70.00', 'importe_cuenta' => '70.00']]],
], $prefijo);
echo "Starting concurrent payable single-installment scenario.\n";
fflush(STDOUT);
$resultadosPago = $ejecutarCarrera('pago', 'cuota', $empresa, $usuario, [
    'A' => ['id' => (int) $pagoA->getKey(), 'aplicaciones' => [['cuenta_id' => $cuentaPagarId, 'cuota_id' => $cuotaPagarId, 'importe_operacion' => '70.00', 'importe_cuenta' => '70.00']]],
    'B' => ['id' => (int) $pagoB->getKey(), 'aplicaciones' => [['cuenta_id' => $cuentaPagarId, 'cuota_id' => $cuotaPagarId, 'importe_operacion' => '70.00', 'importe_cuenta' => '70.00']]],
], $prefijo);
$operacionesMulti = [
    ['cuenta_id' => $cuentaPagarMultiA[0], 'cuota_id' => $cuentaPagarMultiA[1], 'importe_operacion' => '40.00', 'importe_cuenta' => '40.00'],
    ['cuenta_id' => $cuentaPagarMultiB[0], 'cuota_id' => $cuentaPagarMultiB[1], 'importe_operacion' => '40.00', 'importe_cuenta' => '40.00'],
];
echo "Starting concurrent payable multi-invoice scenario.\n";
fflush(STDOUT);
$resultadosPagoMulti = $ejecutarCarrera('pago', 'multicuenta', $empresa, $usuario, [
    'A' => ['id' => (int) $pagoMulti->getKey(), 'aplicaciones' => $operacionesMulti],
    'B' => ['id' => (int) $pagoMulti->getKey(), 'aplicaciones' => $operacionesMulti],
], $prefijo);

$aplicacionesCobro = DB::table('cobro_aplicaciones')->where('empresa_id', $empresa->getKey())->whereIn('cobro_id', [$cobroA->getKey(), $cobroB->getKey()])->get();
$aplicacionesPago = DB::table('pago_aplicaciones')->where('empresa_id', $empresa->getKey())->whereIn('pago_id', [$pagoA->getKey(), $pagoB->getKey()])->get();
$aplicacionesPagoMulti = DB::table('pago_aplicaciones')->where('empresa_id', $empresa->getKey())->where('pago_id', $pagoMulti->getKey())->orderBy('cuenta_por_pagar_id')->get();
$totalCobrado = $aplicacionesCobro->reduce(
    fn (BigDecimal $suma, object $aplicacion): BigDecimal => $suma->plus((string) $aplicacion->importe_cuenta)->toScale(2),
    BigDecimal::zero()->toScale(2),
);
$totalPagado = $aplicacionesPago->reduce(
    fn (BigDecimal $suma, object $aplicacion): BigDecimal => $suma->plus((string) $aplicacion->importe_cuenta)->toScale(2),
    BigDecimal::zero()->toScale(2),
);
$totalPagadoMulti = $aplicacionesPagoMulti->reduce(
    fn (BigDecimal $suma, object $aplicacion): BigDecimal => $suma->plus((string) $aplicacion->importe_cuenta)->toScale(2),
    BigDecimal::zero()->toScale(2),
);
$cuentasMultiAplicadas = $aplicacionesPagoMulti->pluck('cuenta_por_pagar_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
$cuentasMultiEsperadas = collect([$cuentaPagarMultiA[0], $cuentaPagarMultiB[0]])->sort()->values()->all();

if ($resultadosCobro !== $esperados || $resultadosPago !== $esperados
    || $resultadosPagoMulti !== $esperados
    || $aplicacionesCobro->count() !== 1 || $aplicacionesPago->count() !== 1
    || ! $totalCobrado->isEqualTo('70.00') || ! $totalPagado->isEqualTo('70.00')
    || (int) $aplicacionesCobro->sole()->cuenta_por_cobrar_cuota_id !== $cuotaCobrarId
    || (int) $aplicacionesPago->sole()->cuenta_por_pagar_cuota_id !== $cuotaPagarId
    || $aplicacionesPagoMulti->count() !== 2 || ! $totalPagadoMulti->isEqualTo('80.00')
    || $cuentasMultiAplicadas !== $cuentasMultiEsperadas
    || $aplicacionesPagoMulti->contains(fn (object $aplicacion): bool => (string) $aplicacion->importe_operacion !== '40.00' || (string) $aplicacion->importe_cuenta !== '40.00')
    || ! BigDecimal::of($liquidaciones->saldoDisponible($pagoMulti))->toScale(2)->isEqualTo('20.00')) {
    fwrite(STDERR, "A concurrent receivable or payable settlement exceeded its available balance. Fixtures were retained.\n");
    exit(13);
}

echo "MariaDB/InnoDB concurrent settlement scenarios: 3; independent PHP/database connections: 6\n";
echo "CxC: one S/ 70.00 application accepted and one rejected; remaining installment: S/ 30.00\n";
echo "CxP: one S/ 70.00 application accepted and one rejected; remaining installment: S/ 30.00\n";
echo "CxP multi-invoice payment: one application group across two supplier accounts accepted and its competitor rejected; remaining payment balance: S/ 20.00\n";
echo "Fixtures retained in the existing dedicated test schema; no cleanup was performed.\n";
