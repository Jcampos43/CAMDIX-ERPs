<?php

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$rechazar = static function (string $mensaje, int $codigo = 2): never {
    fwrite(STDERR, $mensaje."\n");
    exit($codigo);
};

$baseDemo = 'camdix_erp_demo_20261216_d4388109';
$baseConfigurada = (string) config('database.connections.mariadb.database');
$host = strtolower((string) config('database.connections.mariadb.host'));
$puerto = (string) config('database.connections.mariadb.port');

if (($argv[1] ?? null) !== '--run'
    || PHP_VERSION_ID !== 80337
    || app()->environment() !== 'local'
    || config('database.default') !== 'mariadb'
    || $baseConfigurada !== 'camdix_erp'
    || ! in_array($host, ['127.0.0.1', 'localhost'], true)
    || $puerto !== '3306') {
    $rechazar('Preflight refused: expected PHP 8.3.37, local MariaDB, and the configured main schema camdix_erp. No data was changed.');
}

try {
    $conexionPrincipal = DB::connection('mariadb');
    $servidor = $conexionPrincipal->selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
} catch (Throwable) {
    $rechazar('Preflight refused: the configured local MariaDB connection is unavailable. No data was changed.', 3);
}

if (($servidor->database_name ?? null) !== 'camdix_erp'
    || ! str_contains((string) ($servidor->version ?? ''), '10.4.32-MariaDB')) {
    $rechazar('Preflight refused: the configured connection did not identify the expected local MariaDB server and main schema.', 3);
}

config(['database.connections.mariadb.database' => $baseDemo]);
DB::purge('mariadb');

try {
    $conexion = DB::connection('mariadb');
    $destino = $conexion->selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');
} catch (Throwable) {
    $rechazar('Preflight refused: the exact demo schema is unavailable. No data was changed.', 4);
}

if (($destino->database_name ?? null) !== $baseDemo
    || ! str_contains((string) ($destino->version ?? ''), '10.4.32-MariaDB')) {
    $rechazar('Preflight refused: the connected schema is not the exact authorized demo schema on MariaDB 10.4.32.', 4);
}

if (! Schema::connection('mariadb')->hasTable('politicas_contables')
    || ! Schema::connection('mariadb')->hasTable('personal_access_tokens')
    || ! Schema::connection('mariadb')->hasTable('model_has_roles')
    || ! Schema::connection('mariadb')->hasTable('empresa_usuario')
    || ! DB::connection('mariadb')->table('migrations')
        ->where('migration', '2026_12_19_130000_create_politicas_contables_table')
        ->exists()) {
    $rechazar('Preflight refused: the demo schema does not contain the expected accounting-policy migration and API tables.', 5);
}

$teamForeignKey = (string) config('permission.column_names.team_foreign_key');
$modelHasRoles = (string) config('permission.table_names.model_has_roles');
$rolesTable = (string) config('permission.table_names.roles');
$rolePermissionsTable = (string) config('permission.table_names.role_has_permissions');
$permissionsTable = (string) config('permission.table_names.permissions');

if ($teamForeignKey !== 'empresa_id'
    || ! Schema::connection('mariadb')->hasColumn($modelHasRoles, $teamForeignKey)) {
    $rechazar('Preflight refused: Spatie Teams is not configured for empresa_id in the demo schema.', 6);
}

$morphClass = (new User)->getMorphClass();
$candidatos = DB::connection('mariadb')->table('empresa_usuario as eu')
    ->join('empresas as e', 'e.id', '=', 'eu.empresa_id')
    ->join($modelHasRoles.' as mhr', function ($join) use ($teamForeignKey): void {
        $join->on('mhr.'.$teamForeignKey, '=', 'eu.empresa_id')
            ->on('mhr.model_id', '=', 'eu.user_id');
    })
    ->join($rolesTable.' as r', 'r.id', '=', 'mhr.role_id')
    ->where('eu.activo', true)
    ->where('e.activo', true)
    ->whereNull('e.deleted_at')
    ->where('mhr.'.$teamForeignKey, '=', DB::raw('eu.empresa_id'))
    ->where('mhr.model_type', $morphClass)
    ->where('r.codigo_sistema', 'administrador')
    ->where('r.guard_name', 'web')
    ->select(['eu.empresa_id', 'eu.user_id'])
    ->distinct()
    ->get();

$permissionRegistrar = app(PermissionRegistrar::class);
$candidatoAutorizado = null;

foreach ($candidatos as $candidato) {
    $empresa = Empresa::query()->find((int) $candidato->empresa_id);
    $usuario = User::query()->find((int) $candidato->user_id);

    if (! $empresa instanceof Empresa || ! $usuario instanceof User) {
        continue;
    }

    $permissionRegistrar->setPermissionsTeamId($empresa->getKey());
    $usuario->unsetRelation('roles')->unsetRelation('permissions');

    $tienePermisos = $usuario->hasPermissionTo('configuracion.ver', 'web')
        && $usuario->hasPermissionTo('configuracion.gestionar', 'web')
        && $usuario->hasPermissionTo('compras.ver', 'web')
        && $usuario->hasPermissionTo('compras.facturas.ver', 'web');

    $permissionRegistrar->setPermissionsTeamId(null);
    $usuario->unsetRelation('roles')->unsetRelation('permissions');

    if ($tienePermisos) {
        $candidatoAutorizado = [$empresa, $usuario];
        break;
    }
}

if ($candidatoAutorizado === null) {
    $rechazar('Preflight refused: no active demo administrator has the permissions required by the real API routes.', 7);
}

[$empresa, $usuario] = $candidatoAutorizado;
$conteoPoliticasInicial = DB::connection('mariadb')->table('politicas_contables')
    ->where('empresa_id', $empresa->getKey())->count();
$conteoTokensInicial = DB::connection('mariadb')->table('personal_access_tokens')->count();
$resultado = [];
$tokenPlano = null;

try {
    $conexion->beginTransaction();

    $tokenTemporal = $usuario->createToken('verificacion-real-politica-contable');
    $tokenTemporal->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();
    $tokenPlano = $tokenTemporal->plainTextToken;

    $solicitar = static function (string $metodo, string $ruta, ?array $carga = null) use ($app, $tokenPlano): array {
        Auth::forgetGuards();

        $contenido = $carga === null ? null : json_encode($carga, JSON_THROW_ON_ERROR);
        $request = Request::create($ruta, $metodo, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenPlano,
            'CONTENT_TYPE' => 'application/json',
        ], $contenido);

        $kernel = $app->make(HttpKernel::class);
        $response = $kernel->handle($request);
        $cuerpo = json_decode((string) $response->getContent(), true);
        $kernel->terminate($request, $response);

        return [$response->getStatusCode(), is_array($cuerpo) ? $cuerpo : []];
    };

    [$estadoLecturaInicial, $cuerpoLecturaInicial] = $solicitar('GET', '/api/configuracion/politica-contable');
    if ($estadoLecturaInicial !== 200 || ! isset($cuerpoLecturaInicial['politica_contable']['configuracion'])) {
        throw new RuntimeException('GET policy endpoint failed with HTTP '.$estadoLecturaInicial.'.');
    }
    $resultado['lectura'] = true;

    [$estadoGuardado, $cuerpoGuardado] = $solicitar('PUT', '/api/configuracion/politica-contable', [
        'configuracion' => ['importaciones' => [
            'base_distribucion_por_defecto' => 'peso',
            'almacenamiento_necesario_proceso' => true,
        ]],
    ]);
    if ($estadoGuardado !== 201
        || ($cuerpoGuardado['politica_contable']['estado'] ?? null) !== 'borrador'
        || ($cuerpoGuardado['politica_contable']['contabilizacion_definitiva_habilitada'] ?? true) !== false) {
        throw new RuntimeException('PUT policy endpoint failed its draft-only assertion with HTTP '.$estadoGuardado.'.');
    }
    $resultado['borrador'] = true;

    [$estadoPrevisualizacion, $cuerpoPrevisualizacion] = $solicitar('POST', '/api/compras/costos-importacion/previsualizar', [
        'lineas_destino' => [[
            'referencia' => 'prueba-transaccional-local',
            'base_valor' => '100.00',
        ]],
        'conceptos_costos' => [[
            'tipo' => 'flete',
            'importe' => '12.50',
            'moneda' => $empresa->codigo_moneda,
            'tipo_cambio' => '1',
            'fecha_reconocimiento' => now()->toDateString(),
            'base_distribucion' => 'valor',
            'directamente_atribuible' => true,
        ]],
    ]);
    if ($estadoPrevisualizacion !== 200
        || ($cuerpoPrevisualizacion['previsualizacion']['estado'] ?? null) !== 'preliminar_no_contabilizado'
        || ($cuerpoPrevisualizacion['previsualizacion']['contabilizacion_definitiva_habilitada'] ?? true) !== false
        || ($cuerpoPrevisualizacion['previsualizacion']['inventario_actualizado'] ?? true) !== false) {
        throw new RuntimeException('Import-cost preview endpoint failed its non-posting assertion with HTTP '.$estadoPrevisualizacion.'.');
    }
    $resultado['previsualizacion'] = true;
} catch (Throwable $excepcion) {
    if ($conexion->transactionLevel() > 0) {
        $conexion->rollBack();
    }
    $tokenPlano = null;

    fwrite(STDERR, 'Real MariaDB API verification failed: '.$excepcion::class.". All transactional changes were rolled back.\n");
    exit(8);
} finally {
    if ($conexion->transactionLevel() > 0) {
        $conexion->rollBack();
    }

    $tokenPlano = null;
    $permissionRegistrar->setPermissionsTeamId(null);
}

$conteoPoliticasFinal = DB::connection('mariadb')->table('politicas_contables')
    ->where('empresa_id', $empresa->getKey())->count();
$conteoTokensFinal = DB::connection('mariadb')->table('personal_access_tokens')->count();

if ($conexion->transactionLevel() !== 0
    || $conteoPoliticasInicial !== $conteoPoliticasFinal
    || $conteoTokensInicial !== $conteoTokensFinal) {
    $rechazar('Postcondition failed: the transaction did not fully roll back or row counts changed.', 9);
}

echo "Local MariaDB 10.4.32 API verification passed against the exact demo schema.\n";
echo "Real Laravel API routes: policy read, draft creation, import-cost preview; all writes rolled back.\n";
echo "No credentials, account identifiers, response payloads, or token values were displayed.\n";
