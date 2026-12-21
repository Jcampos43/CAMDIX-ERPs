<?php

use App\Models\Empresa;
use App\Models\User;
use App\Services\CompraService;
use App\Services\FacturaProveedorService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

const MIGRACIONES_REQUERIDAS = [
    '2026_12_04_083712_create_empresas_table',
    '2026_12_04_083717_create_empresa_usuario_table',
    '2026_12_04_180000_create_terceros_table',
    '2026_12_04_190000_create_catalogo_productos_tables',
    '2026_12_04_200000_create_almacenes_table',
    '2026_12_04_210000_create_inventario_tables',
    '2026_12_04_220000_create_compras_tables',
    '2026_12_07_124000_create_facturas_proveedor_y_cuentas_pagar_tables',
    '2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor',
    '2026_12_16_120000_create_saas_subscription_tables',
];

const TABLAS_REQUERIDAS = [
    'empresas', 'empresa_usuario', 'users', 'suscripciones_empresa',
    'terceros', 'unidades_medida', 'productos', 'almacenes',
    'ordenes_compra', 'compra_detalles', 'recepciones_compra', 'recepcion_compra_detalles',
    'operaciones_inventario', 'existencias_almacen', 'movimientos_inventario',
    'facturas_proveedor', 'factura_proveedor_detalles', 'factura_proveedor_cuotas',
    'cuentas_por_pagar', 'cuenta_por_pagar_cuotas',
];

function escribirError(string $mensaje, int $codigo): never
{
    fwrite(STDERR, $mensaje.PHP_EOL);
    exit($codigo);
}

function validarEsquemaDestino(string $esquema): void
{
    if (! preg_match('/\Acamdix_erp_concurrency_test_[A-Za-z0-9_]+\z/', $esquema)) {
        escribirError('Refusing to run: the explicit target is not a dedicated camdix_erp_concurrency_test_* schema.', 2);
    }

    if (config('app.env') !== 'local') {
        escribirError('Refusing to run: Laravel APP_ENV must be local.', 3);
    }

    if (config('database.default') !== 'mariadb'
        || config('database.connections.mariadb.driver') !== 'mariadb'
        || config('database.connections.mariadb.database') !== $esquema) {
        escribirError('Refusing to run: the configured MariaDB connection does not exactly match the explicit target.', 4);
    }

    try {
        $destino = DB::connection('mariadb')->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
    } catch (Throwable) {
        escribirError('Refusing to run: the configured MariaDB target could not be verified.', 5);
    }

    if (($destino->database_name ?? null) !== $esquema
        || ! str_starts_with((string) ($destino->version ?? ''), '10.4.32-MariaDB')) {
        escribirError('Refusing to run: the connected schema or MariaDB server version is unexpected.', 6);
    }

    $migraciones = DB::connection('mariadb')->table('migrations')
        ->whereIn('migration', MIGRACIONES_REQUERIDAS)
        ->pluck('migration')
        ->all();

    if (array_diff(MIGRACIONES_REQUERIDAS, $migraciones) !== []) {
        escribirError('Refusing to run: one or more required migrations are not recorded as complete. No migration was executed.', 7);
    }

    foreach (TABLAS_REQUERIDAS as $tabla) {
        if (! Schema::connection('mariadb')->hasTable($tabla)) {
            escribirError('Refusing to run: a required purchasing, inventory, or company table is missing.', 8);
        }
    }

    $marcadores = implode(',', array_fill(0, count(TABLAS_REQUERIDAS), '?'));
    $motores = DB::connection('mariadb')->select(
        'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('.$marcadores.')',
        TABLAS_REQUERIDAS,
    );

    if (count($motores) !== count(TABLAS_REQUERIDAS)
        || collect($motores)->contains(fn (object $fila): bool => strtoupper((string) $fila->engine) !== 'INNODB')) {
        escribirError('Refusing to run: the required tables are not all InnoDB.', 9);
    }

    $indices = DB::connection('mariadb')->select(
        'SELECT INDEX_NAME AS index_name, SEQ_IN_INDEX AS sequence, COLUMN_NAME AS column_name, NON_UNIQUE AS non_unique '
        .'FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
        ['facturas_proveedor', 'factura_proveedor_doc_unq'],
    );
    $columnasIndice = array_map(fn (object $fila): string => (string) $fila->column_name, $indices);

    if ($columnasIndice !== ['empresa_id', 'proveedor_id', 'documento_tipo', 'documento_serie', 'documento_numero']
        || collect($indices)->contains(fn (object $fila): bool => (int) $fila->non_unique !== 0)) {
        escribirError('Refusing to run: the supplier-document unique index is absent or has unexpected columns.', 10);
    }

    try {
        DB::connection('mariadb')->select(
            'SELECT COUNT(*) AS wait_count FROM information_schema.INNODB_LOCK_WAITS waits '
            .'INNER JOIN information_schema.INNODB_TRX trx ON trx.trx_id = waits.requesting_trx_id WHERE 1 = 0',
        );
    } catch (Throwable) {
        escribirError('Refusing to run: MariaDB InnoDB lock-wait visibility is unavailable for concurrency verification.', 11);
    }
}

function iniciarAplicacion(): void
{
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
}

function prepararEscenario(): array
{
    $uuid = Str::uuid()->toString();
    $sufijo = strtoupper(substr(str_replace('-', '', $uuid), 0, 12));
    $fecha = now()->toDateString();

    $usuario = User::factory()->create([
        'name' => 'Operador de concurrencia de factura',
        'email' => strtolower($sufijo).'@camdix.test',
    ]);
    $empresa = Empresa::query()->create([
        'razon_social' => 'Empresa de prueba de factura duplicada '.$uuid,
        'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
        'codigo_moneda' => 'PEN',
        'activo' => true,
    ]);
    $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'prueba', 'activo' => true]);

    $proveedor = $empresa->terceros()->create([
        'tipo_documento' => '06',
        'numero_documento' => 'PROV-'.$sufijo,
        'razon_social' => 'Proveedor de prueba '.$uuid,
        'es_proveedor' => true,
        'activo' => true,
    ]);
    $unidad = $empresa->unidadesMedida()->create([
        'codigo' => 'UND-'.$sufijo,
        'descripcion' => 'Unidad de concurrencia',
        'simbolo' => 'und',
        'activo' => true,
    ]);
    $producto = $empresa->productos()->create([
        'unidad_medida_id' => $unidad->getKey(),
        'codigo' => 'FAC-'.$sufijo,
        'nombre' => 'Producto de prueba '.$uuid,
        'tipo' => 'producto',
        'precio_venta' => '10.00',
        'controla_existencias' => true,
        'activo' => true,
    ]);
    $almacen = $empresa->almacenes()->create([
        'codigo' => 'ALM-'.$sufijo,
        'nombre' => 'Almacén de prueba '.$uuid,
        'activo' => true,
    ]);

    $compras = app(CompraService::class);
    $orden = $compras->crear($empresa, $usuario, [
        'tercero_id' => $proveedor->getKey(),
        'numero' => 'OC-'.$sufijo,
        'fecha' => $fecha,
        'detalles' => [[
            'producto_id' => $producto->getKey(),
            'cantidad' => '1.000000',
            'precio_unitario' => '10.00',
        ]],
    ]);
    $compras->aprobar($empresa, $usuario, (int) $orden->getKey());
    $detalleCompra = $orden->detalles()->firstOrFail();
    $recepcion = $compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
        'numero' => 'REC-'.$sufijo,
        'almacen_id' => $almacen->getKey(),
        'fecha' => $fecha,
        'detalles' => [[
            'detalle_id' => $detalleCompra->getKey(),
            'cantidad' => '1.000000',
            'costo_unitario' => '10.00',
        ]],
    ]);
    $detalleRecepcion = $recepcion->detalles()->firstOrFail();

    $payload = [
        'proveedor_id' => (int) $proveedor->getKey(),
        'orden_compra_id' => (int) $orden->getKey(),
        'documento_tipo' => '01',
        'documento_serie' => 'F001',
        'documento_numero' => 'CCP-'.$sufijo,
        'fecha_documento' => $fecha,
        'moneda' => 'PEN',
        'condicion_pago' => 'contado',
        'total' => '10.00',
        'detalles' => [[
            'recepcion_compra_id' => (int) $recepcion->getKey(),
            'compra_detalle_id' => (int) $detalleRecepcion->compra_detalle_id,
            'cantidad' => '1.000000',
            'importe' => '10.00',
        ]],
    ];

    return [$empresa, $usuario, $proveedor, $payload];
}

function iniciarWorker(string $esquema, int $empresaId, int $usuarioId, string $payloadBase64): array
{
    $comando = [
        PHP_BINARY,
        __FILE__,
        '--worker',
        $esquema,
        (string) $empresaId,
        (string) $usuarioId,
        $payloadBase64,
    ];
    $descriptores = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proceso = proc_open($comando, $descriptores, $tuberias, dirname(__DIR__, 2));

    if (! is_resource($proceso)) {
        throw new RuntimeException('A MariaDB concurrency worker could not be started.');
    }

    stream_set_timeout($tuberias[1], 30);
    $linea = fgets($tuberias[1]);
    if ($linea === false || ! preg_match('/\AREADY\|(\d+)\R?\z/', $linea, $coincidencias)) {
        fclose($tuberias[0]);
        $salidaError = stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        proc_close($proceso);
        throw new RuntimeException('A worker did not complete its MariaDB preflight: '.trim((string) $salidaError));
    }

    return [
        'process' => $proceso,
        'pipes' => $tuberias,
        'connection_id' => (int) $coincidencias[1],
        'started' => false,
    ];
}

function ejecutarWorker(array $argumentos): never
{
    $empresa = Empresa::query()->findOrFail((int) $argumentos[3]);
    $usuario = User::query()->findOrFail((int) $argumentos[4]);
    $payload = json_decode(base64_decode((string) $argumentos[5], true) ?: '', true, flags: JSON_THROW_ON_ERROR);
    $connectionId = (int) DB::connection('mariadb')->selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
    fwrite(STDOUT, 'READY|'.$connectionId.PHP_EOL);
    fflush(STDOUT);

    if (trim((string) fgets(STDIN)) !== 'GO') {
        fwrite(STDERR, "Worker cancelled before attempting invoice creation.\n");
        exit(20);
    }

    fwrite(STDOUT, 'ATTEMPT|'.$connectionId.PHP_EOL);
    fflush(STDOUT);

    try {
        $factura = app(FacturaProveedorService::class)->crearBorrador($empresa, $usuario, $payload);
        fwrite(STDOUT, 'CREATED|'.$factura->getKey().PHP_EOL);
        exit(0);
    } catch (ValidationException $excepcion) {
        if (array_key_exists('documento_numero', $excepcion->errors())) {
            fwrite(STDOUT, "DUPLICATE_REJECTED\n");
            exit(0);
        }
        fwrite(STDERR, "Worker validation failed for an unexpected field.\n");
        exit(21);
    } catch (QueryException $excepcion) {
        if (($excepcion->errorInfo[0] ?? null) === '23000' && (int) ($excepcion->errorInfo[1] ?? 0) === 1062) {
            fwrite(STDERR, "The database unique index rejected the duplicate before the service validation did.\n");
            exit(22);
        }
        fwrite(STDERR, "Worker database operation failed; diagnostic details withheld.\n");
        exit(23);
    } catch (Throwable) {
        fwrite(STDERR, "Worker failed while creating the supplier invoice; diagnostic details withheld.\n");
        exit(24);
    }
}

$modo = $argv[1] ?? '';
$esquemaDestino = $modo === '--worker' ? (string) ($argv[2] ?? '') : (string) ($argv[2] ?? '');

if (! in_array($modo, ['--preflight', '--run', '--worker'], true) || $esquemaDestino === '') {
    fwrite(STDERR, 'Usage: php tests/Support/mariadb_concurrencia_factura_proveedor_duplicada.php --preflight|--run <camdix_erp_concurrency_test_...>'.PHP_EOL);
    fwrite(STDERR, 'The internal --worker mode is reserved for this script.'.PHP_EOL);
    exit(1);
}

iniciarAplicacion();
validarEsquemaDestino($esquemaDestino);

if ($modo === '--preflight') {
    fwrite(STDOUT, 'Read-only preflight passed for the explicit existing MariaDB 10.4.32/InnoDB supplier-invoice test schema. No fixtures or migrations were written.'.PHP_EOL);
    exit(0);
}

if ($modo === '--worker') {
    ejecutarWorker($argv);
}

if (! function_exists('proc_open')) {
    escribirError('Refusing to run: proc_open is unavailable, so independent worker processes cannot be verified.', 12);
}

try {
    [$empresa, $usuario, $proveedor, $payload] = prepararEscenario();
} catch (Throwable) {
    escribirError('Synthetic fixture setup failed; partial synthetic rows may remain. No fixtures were cleaned up and no migrations were run.', 19);
}
$empresaId = (int) $empresa->getKey();
$usuarioId = (int) $usuario->getKey();
$payloadBase64 = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
$conexionesWorkers = [];
$procesos = [];
$bloqueoAbierto = false;
$lockWaitsConfirmados = false;

try {
    DB::connection('mariadb')->beginTransaction();
    $bloqueoAbierto = true;
    Empresa::query()->whereKey($empresaId)->lockForUpdate()->firstOrFail();

    $procesos[] = iniciarWorker($esquemaDestino, $empresaId, $usuarioId, $payloadBase64);
    $procesos[] = iniciarWorker($esquemaDestino, $empresaId, $usuarioId, $payloadBase64);
    $conexionesWorkers = array_column($procesos, 'connection_id');

    if (count(array_unique($conexionesWorkers)) !== 2) {
        throw new RuntimeException('Workers did not use two independent MariaDB connections.');
    }

    foreach ($procesos as &$proceso) {
        fwrite($proceso['pipes'][0], "GO\n");
        fflush($proceso['pipes'][0]);
        $proceso['started'] = true;
    }
    unset($proceso);

    $plazo = microtime(true) + 20;
    do {
        $marcadores = implode(',', array_fill(0, count($conexionesWorkers), '?'));
        $esperas = DB::connection('mariadb')->selectOne(
            'SELECT COUNT(*) AS wait_count FROM information_schema.INNODB_LOCK_WAITS waits '
            .'INNER JOIN information_schema.INNODB_TRX trx ON trx.trx_id = waits.requesting_trx_id '
            .'WHERE trx.trx_mysql_thread_id IN ('.$marcadores.')',
            $conexionesWorkers,
        );

        if ((int) ($esperas->wait_count ?? 0) >= 2) {
            $lockWaitsConfirmados = true;
            break;
        }

        usleep(100_000);
    } while (microtime(true) < $plazo);

    if (! $lockWaitsConfirmados) {
        throw new RuntimeException('Both workers were not observed waiting on the company row lock; no concurrency result will be claimed.');
    }

    DB::connection('mariadb')->commit();
    $bloqueoAbierto = false;
} catch (Throwable $excepcion) {
    if ($bloqueoAbierto) {
        DB::connection('mariadb')->rollBack();
        $bloqueoAbierto = false;
    }
    foreach ($procesos as &$proceso) {
        if (! $proceso['started'] && is_resource($proceso['pipes'][0])) {
            fwrite($proceso['pipes'][0], "ABORT\n");
            fflush($proceso['pipes'][0]);
        }
    }
    unset($proceso);
    foreach ($procesos as $proceso) {
        if (is_resource($proceso['pipes'][0])) {
            fclose($proceso['pipes'][0]);
        }
        if (is_resource($proceso['pipes'][1])) {
            stream_get_contents($proceso['pipes'][1]);
            fclose($proceso['pipes'][1]);
        }
        if (is_resource($proceso['pipes'][2])) {
            stream_get_contents($proceso['pipes'][2]);
            fclose($proceso['pipes'][2]);
        }
        proc_close($proceso['process']);
    }
    escribirError($excepcion->getMessage(), 13);
}

$resultados = [];
foreach ($procesos as $proceso) {
    fclose($proceso['pipes'][0]);
    $salida = stream_get_contents($proceso['pipes'][1]);
    $error = stream_get_contents($proceso['pipes'][2]);
    fclose($proceso['pipes'][1]);
    fclose($proceso['pipes'][2]);
    $codigo = proc_close($proceso['process']);

    if ($codigo !== 0 || trim((string) $error) !== '') {
        escribirError('A concurrency worker failed. Worker diagnostics are withheld; no fixtures were cleaned up.', 14);
    }

    if (preg_match('/(?:\A|\R)CREATED\|(\d+)/', (string) $salida, $coincidencias)) {
        $resultados[] = ['estado' => 'created', 'id' => (int) $coincidencias[1]];
    } elseif (str_contains((string) $salida, 'DUPLICATE_REJECTED')) {
        $resultados[] = ['estado' => 'duplicate_rejected'];
    } else {
        escribirError('A worker returned an unrecognized result. No fixtures were cleaned up.', 15);
    }
}

if (count(array_filter($resultados, fn (array $resultado): bool => $resultado['estado'] === 'created')) !== 1
    || count(array_filter($resultados, fn (array $resultado): bool => $resultado['estado'] === 'duplicate_rejected')) !== 1) {
    escribirError('Expected exactly one invoice creation and one duplicate rejection. No fixtures were cleaned up.', 16);
}

$facturas = DB::connection('mariadb')->table('facturas_proveedor')
    ->where('empresa_id', $empresaId)
    ->where('proveedor_id', $proveedor->getKey())
    ->where('documento_tipo', $payload['documento_tipo'])
    ->where('documento_serie', $payload['documento_serie'])
    ->where('documento_numero', $payload['documento_numero'])
    ->get();

if ($facturas->count() !== 1) {
    escribirError('Postcondition failed: the exact supplier-document tuple does not have one invoice. No fixtures were cleaned up.', 17);
}

$factura = $facturas->first();
$detalles = DB::connection('mariadb')->table('factura_proveedor_detalles')
    ->where('empresa_id', $empresaId)->where('factura_proveedor_id', $factura->id)->count();
$cuotas = DB::connection('mariadb')->table('factura_proveedor_cuotas')
    ->where('empresa_id', $empresaId)->where('factura_proveedor_id', $factura->id)->count();
$cuentasPorPagar = DB::connection('mariadb')->table('cuentas_por_pagar')
    ->where('empresa_id', $empresaId)->where('factura_proveedor_id', $factura->id)->count();

if ($detalles !== 1 || $cuotas !== 1 || $cuentasPorPagar !== 0 || $factura->estado !== 'borrador') {
    escribirError('Postcondition failed: invoice detail, installment, draft state, or absence of payable is unexpected. No fixtures were cleaned up.', 18);
}

fwrite(STDOUT, 'MariaDB/InnoDB concurrency test passed: two independent workers were observed waiting on the same company lock; one created the supplier invoice and one received duplicate validation.'.PHP_EOL);
fwrite(STDOUT, 'Synthetic fixtures were retained. No migrations or cleanup operations were run.'.PHP_EOL);
