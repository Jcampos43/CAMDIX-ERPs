<?php

use App\Http\Controllers\Api\CompraController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Middleware\BloquearEscriturasPorSuscripcion;
use App\Http\Middleware\VerificarLimitesSaas;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\PlanSuscripcion;
use App\Models\SuscripcionEmpresa;
use App\Models\User;
use App\Services\VerificadorLimitesSuscripcionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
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

$tables = ['empresas', 'users', 'empresa_usuario', 'planes_suscripcion', 'suscripciones_empresa', 'terceros', 'ordenes_compra', 'migrations'];
foreach ($tables as $table) {
    if (! Schema::hasTable($table)) {
        fwrite(STDERR, "Refusing to run because a required SaaS limit table is missing.\n");
        exit(4);
    }
}

$migration = '2026_12_16_120000_create_saas_subscription_tables';
if (! DB::table('migrations')->where('migration', $migration)->exists()) {
    fwrite(STDERR, "Refusing to run before SaaS subscription tables are migrated.\n");
    exit(5);
}

$engineRows = DB::select(
    'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('.implode(',', array_fill(0, count($tables), '?')).')',
    $tables,
);
if (count($engineRows) !== count($tables)
    || collect($engineRows)->contains(fn (object $table): bool => strtoupper((string) $table->engine) !== 'INNODB')) {
    fwrite(STDERR, "Refusing to run because required SaaS tables are not all InnoDB.\n");
    exit(6);
}

$modo = $argv[1] ?? null;
if ($modo === '--preflight') {
    echo "MariaDB 10.4.32 SaaS limit concurrency preflight: passed\n";
    echo "Database: {$database}; required tables: ".count($tables).'; engine: InnoDB'."\n";
    exit(0);
}

if ($modo === '--worker-documento') {
    $empresaId = (int) ($argv[2] ?? 0);
    $proveedorId = (int) ($argv[3] ?? 0);
    $solicitanteId = (int) ($argv[4] ?? 0);
    $numero = (string) ($argv[5] ?? '');
    $empresa = Empresa::query()->findOrFail($empresaId);
    $request = Request::create('/api/compras', 'POST', [
        'numero' => $numero,
        'tercero_id' => $proveedorId,
        'fecha' => now()->toDateString(),
        'moneda' => 'PEN',
        'detalles' => [],
    ]);
    $route = app('router')->getRoutes()->match($request);
    if ($route->getActionName() !== CompraController::class.'@store') {
        fwrite(STDERR, "Unable to resolve the actual purchase order route.\n");
        exit(7);
    }
    $request->setRouteResolver(fn (): Route => $route);
    $request->attributes->set('empresa_actual', $empresa);

    fwrite(STDOUT, "solicitud_iniciada\n");
    fflush(STDOUT);

    try {
        $response = app(VerificarLimitesSaas::class)->handle(
            $request,
            function () use ($empresaId, $proveedorId, $solicitanteId, $numero): Response {
                DB::table('ordenes_compra')->insert([
                    'empresa_id' => $empresaId,
                    'tercero_id' => $proveedorId,
                    'usuario_solicita_id' => $solicitanteId,
                    'numero' => $numero,
                    'fecha' => now()->toDateString(),
                    'moneda' => 'PEN',
                    'estado' => 'borrador',
                    'subtotal' => '0',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return new Response('', 201);
            },
        );

        if ($response->getStatusCode() !== 201) {
            fwrite(STDERR, "A monthly document limit worker returned an unexpected response.\n");
            exit(8);
        }

        echo "documento_creado\n";
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A monthly document limit worker returned an unexpected HTTP status.\n");
            exit(9);
        }

        echo "documento_rechazado\n";
    } catch (Throwable $exception) {
        $sql = $exception instanceof QueryException ? $exception->getSql() : 'unavailable';
        fwrite(STDERR, 'A monthly document limit worker failed ('.get_class($exception).', code '.$exception->getCode().', query '.$sql.").\n");
        exit(10);
    }

    exit(0);
}

if ($modo === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $usuarioObjetivoId = (int) ($argv[4] ?? 0);
    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuarioObjetivo = User::query()->findOrFail($usuarioObjetivoId);
    $request = Request::create('/api/usuarios', 'POST', ['email' => $usuarioObjetivo->email]);
    $route = app('router')->getRoutes()->match($request);
    if ($route->getActionName() !== UsuarioController::class.'@store') {
        fwrite(STDERR, "Unable to resolve the actual user membership route.\n");
        exit(7);
    }
    $request->setRouteResolver(fn (): Route => $route);
    $request->attributes->set('empresa_actual', $empresa);

    fwrite(STDOUT, "solicitud_iniciada\n");
    fflush(STDOUT);

    try {
        $response = app(VerificarLimitesSaas::class)->handle(
            $request,
            function () use ($empresaId, $usuarioObjetivoId): Response {
                EmpresaUsuario::query()->create([
                    'empresa_id' => $empresaId,
                    'user_id' => $usuarioObjetivoId,
                    'rol' => 'prueba_concurrencia',
                    'activo' => true,
                ]);

                return new Response('', 201);
            },
        );

        if ($response->getStatusCode() !== 201 || $usuarioId < 1) {
            fwrite(STDERR, "A SaaS limit worker returned an unexpected response.\n");
            exit(8);
        }

        echo "membresia_creada\n";
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            fwrite(STDERR, "A SaaS limit worker returned an unexpected HTTP status.\n");
            exit(9);
        }

        echo "capacidad_rechazada\n";
    } catch (Throwable) {
        fwrite(STDERR, "A SaaS limit worker failed; diagnostics were withheld.\n");
        exit(10);
    }

    exit(0);
}

if ($modo !== '--run') {
    fwrite(STDERR, "Persistent-fixture test requires --preflight or --run.\n");
    exit(11);
}

$sufijo = substr(str_replace('-', '', Str::uuid()->toString()), 0, 18);
$crearEmpresa = static fn (string $nombre): Empresa => Empresa::query()->create([
    'razon_social' => $nombre.' '.$sufijo,
    'tipo_documento' => '06',
    'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
    'codigo_pais' => 'PE',
    'codigo_moneda' => 'PEN',
    'zona_horaria' => 'America/Lima',
    'activo' => true,
]);
$crearUsuario = static fn (string $nombre): User => User::query()->create([
    'name' => $nombre,
    'email' => strtolower(str_replace(' ', '.', $nombre)).'.'.$sufijo.'@camdix.test',
    'password' => bcrypt(Str::random(40)),
]);
$plan = PlanSuscripcion::query()->where('codigo', 'basico')->firstOrFail();
$crearSuscripcion = static function (Empresa $empresa, array $limites, string $estado = 'activa', ?string $fechaFin = null) use ($plan): SuscripcionEmpresa {
    return $empresa->suscripciones()->create([
        'plan_id' => $plan->getKey(),
        'tipo' => 'plan',
        'estado' => $estado,
        'plan_nombre' => $plan->nombre,
        'periodicidad' => 'mensual',
        'precio' => '0.00',
        'moneda' => 'PEN',
        'limites' => $limites,
        'fecha_inicio' => now(),
        'fecha_fin' => $fechaFin ?? now()->addMonth(),
    ]);
};

$empresaA = $crearEmpresa('Concurrencia límites SaaS A');
$empresaB = $crearEmpresa('Concurrencia límites SaaS B');
$empresaVencida = $crearEmpresa('Prueba suscripción vencida');
$administrador = $crearUsuario('Admin límites '.$sufijo);
$usuarioA = $crearUsuario('Usuario A '.$sufijo);
$usuarioB = $crearUsuario('Usuario B '.$sufijo);
$usuarioBExtra = $crearUsuario('Usuario B extra '.$sufijo);

$empresaA->empresaUsuarios()->create(['user_id' => $administrador->getKey(), 'rol' => 'prueba', 'activo' => true]);
$empresaB->empresaUsuarios()->create(['user_id' => $usuarioB->getKey(), 'rol' => 'prueba', 'activo' => true]);
$crearSuscripcion($empresaA, ['usuarios' => 2, 'modulos' => ['usuarios']]);
$crearSuscripcion($empresaB, ['usuarios' => 2, 'modulos' => ['usuarios']]);
$empresaVencida->suscripciones()->orderByDesc('id')->firstOrFail()->forceFill([
    'estado' => 'activa',
    'fecha_inicio' => now()->subDays(31),
    'fecha_fin' => now()->subSecond(),
])->save();

DB::beginTransaction();
Empresa::query()->whereKey($empresaA->getKey())->lockForUpdate()->firstOrFail();
$procesos = [];
foreach ([$usuarioA, $usuarioBExtra] as $usuarioObjetivo) {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, '--worker', (string) $empresaA->getKey(), (string) $administrador->getKey(), (string) $usuarioObjetivo->getKey()],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2),
    );
    if (! is_resource($proceso)) {
        DB::rollBack();
        fwrite(STDERR, "Unable to start an independent SaaS limit worker.\n");
        exit(12);
    }

    fclose($pipes[0]);
    $procesos[] = [$proceso, $pipes[1], $pipes[2]];
}

foreach ($procesos as [, $salida]) {
    if (trim((string) fgets($salida)) !== 'solicitud_iniciada') {
        DB::rollBack();
        fwrite(STDERR, "A SaaS limit worker did not reach the concurrent request.\n");
        exit(13);
    }
}

usleep(300_000);
DB::commit();

$resultados = [];
foreach ($procesos as [$proceso, $salida, $error]) {
    $stdout = trim((string) stream_get_contents($salida));
    $stderr = trim((string) stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $stderr !== '') {
        fwrite(STDERR, "A SaaS limit worker failed; diagnostics were withheld.\n");
        exit(14);
    }
    $resultados[] = $stdout;
}

sort($resultados);
$esperados = ['capacidad_rechazada', 'membresia_creada'];
sort($esperados);
$_membresiasActivas = $empresaA->empresaUsuarios()->where('activo', true)->count();
if ($resultados !== $esperados || $_membresiasActivas !== 2) {
    fwrite(STDERR, 'Outcomes: '.implode(',', $resultados).'; active memberships: '.$_membresiasActivas.".\n");
    fwrite(STDERR, "The concurrent SaaS membership capacity invariant failed.\n");
    exit(15);
}

$proveedor = $empresaA->terceros()->create([
    'razon_social' => 'Proveedor concurrencia SaaS '.$sufijo,
    'es_proveedor' => true,
    'activo' => true,
]);
$empresaA->suscripciones()->orderByDesc('id')->firstOrFail()->forceFill([
    'limites' => ['usuarios' => 2, 'documentos_mensuales' => 1, 'modulos' => ['usuarios', 'compras']],
])->save();

DB::beginTransaction();
Empresa::query()->whereKey($empresaA->getKey())->lockForUpdate()->firstOrFail();
$procesosDocumentos = [];
foreach ([1, 2] as $numero) {
    $pipes = [];
    $proceso = proc_open(
        [PHP_BINARY, __FILE__, '--worker-documento', (string) $empresaA->getKey(), (string) $proveedor->getKey(), (string) $administrador->getKey(), 'OC-LIMITE-'.$sufijo.'-'.$numero],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2),
    );
    if (! is_resource($proceso)) {
        DB::rollBack();
        fwrite(STDERR, "Unable to start an independent monthly document limit worker.\n");
        exit(21);
    }

    fclose($pipes[0]);
    $procesosDocumentos[] = [$proceso, $pipes[1], $pipes[2]];
}

foreach ($procesosDocumentos as [, $salida]) {
    if (trim((string) fgets($salida)) !== 'solicitud_iniciada') {
        DB::rollBack();
        fwrite(STDERR, "A monthly document worker did not reach the concurrent request.\n");
        exit(22);
    }
}

usleep(300_000);
DB::commit();

$resultadosDocumentos = [];
foreach ($procesosDocumentos as [$proceso, $salida, $error]) {
    $stdout = trim((string) stream_get_contents($salida));
    $stderr = trim((string) stream_get_contents($error));
    fclose($salida);
    fclose($error);
    $codigo = proc_close($proceso);
    if ($codigo !== 0 || $stderr !== '') {
        fwrite(STDERR, 'A monthly document worker failed: '.trim($stderr)."\n");
        exit(23);
    }
    $resultadosDocumentos[] = $stdout;
}

sort($resultadosDocumentos);
$esperadosDocumentos = ['documento_creado', 'documento_rechazado'];
sort($esperadosDocumentos);
$ordenesEmpresaA = DB::table('ordenes_compra')->where('empresa_id', $empresaA->getKey())->count();
if ($resultadosDocumentos !== $esperadosDocumentos || $ordenesEmpresaA !== 1) {
    fwrite(STDERR, 'Monthly document outcomes: '.implode(',', $resultadosDocumentos).'; order count: '.$ordenesEmpresaA.".\n");
    fwrite(STDERR, "The concurrent monthly document capacity invariant failed.\n");
    exit(24);
}

$verificador = app(VerificadorLimitesSuscripcionService::class);
try {
    $verificador->exigirCapacidad($empresaA->fresh(), 'usuarios', 1);
    fwrite(STDERR, "The reached membership limit did not reject a further user.\n");
    exit(16);
} catch (HttpExceptionInterface $exception) {
    if ($exception->getStatusCode() !== 409) {
        fwrite(STDERR, "The reached membership limit returned an unexpected HTTP status.\n");
        exit(17);
    }
}

try {
    $verificador->exigirCapacidad($empresaB->fresh(), 'usuarios', 1);
} catch (Throwable) {
    fwrite(STDERR, "A company capacity check was affected by another company's memberships.\n");
    exit(18);
}

$requestVencida = Request::create('/api/usuarios', 'POST');
$requestVencida->attributes->set('empresa_actual', $empresaVencida);
$siguienteEjecutado = false;
try {
    app(BloquearEscriturasPorSuscripcion::class)->handle($requestVencida, function () use (&$siguienteEjecutado): Response {
        $siguienteEjecutado = true;

        return new Response('', 201);
    });
    fwrite(STDERR, "An expired subscription was allowed to write.\n");
    exit(19);
} catch (HttpExceptionInterface $exception) {
    if ($exception->getStatusCode() !== 403 || $siguienteEjecutado) {
        fwrite(STDERR, "An expired subscription did not fail closed.\n");
        exit(20);
    }
}

echo "MariaDB/InnoDB SaaS capacity workers: 2 independent processes and connections\n";
echo "One membership accepted; the concurrent over-limit request rejected; final active membership count: 2\n";
echo "One monthly purchase order accepted; the concurrent over-limit request rejected; final monthly document count: 1\n";
echo "Other-company capacity remained independent; expired subscription blocked writes with HTTP 403\n";
echo "Dedicated synthetic fixtures were retained for audit; no cleanup was performed.\n";
