<?php

use App\Exceptions\UltimoAdministradorDeEmpresaException;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ProteccionAdministradorService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

$modo = $argv[1] ?? null;

if (! in_array($modo, ['--run', '--worker'], true)) {
    fwrite(STDERR, "This opt-in test requires --run and an existing isolated local MariaDB schema.\n");
    exit(64);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function rechazarEntorno(string $mensaje, int $codigo): never
{
    fwrite(STDERR, $mensaje."\n");
    exit($codigo);
}

function validarEntornoMariaDb(): void
{
    if (
        PHP_VERSION !== '8.3.37'
        || ! app()->environment('local')
        || config('database.default') !== 'mariadb'
        || config('database.connections.mariadb.driver') !== 'mariadb'
    ) {
        rechazarEntorno('Refusing to run outside local MariaDB.', 2);
    }

    $base = (string) config('database.connections.mariadb.database');

    if (! str_starts_with($base, 'camdix_erp_concurrency_test_')) {
        rechazarEntorno('Refusing to run outside an existing camdix_erp_concurrency_test_* database.', 2);
    }

    $destino = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name');

    if (
        ($destino->database_name ?? null) !== $base
        || ! str_contains((string) ($destino->version ?? ''), '10.4.32-MariaDB')
    ) {
        rechazarEntorno('Refusing to run against an unexpected MariaDB target.', 3);
    }

    $tablasNecesarias = array_values(array_unique([
        'empresas',
        'empresa_usuario',
        'users',
        (string) config('permission.table_names.roles', 'roles'),
        (string) config('permission.table_names.model_has_roles', 'model_has_roles'),
    ]));

    foreach ($tablasNecesarias as $tabla) {
        if ($tabla === '' || ! Schema::hasTable($tabla)) {
            rechazarEntorno('The isolated schema is missing a required table; no migration was run.', 4);
        }
    }

    foreach ([
        'empresa_usuario' => ['empresa_id', 'user_id', 'activo'],
        (string) config('permission.table_names.roles', 'roles') => ['id', 'empresa_id', 'codigo_sistema', 'guard_name'],
        (string) config('permission.table_names.model_has_roles', 'model_has_roles') => [
            (string) (config('permission.column_names.team_foreign_key') ?: 'empresa_id'),
            (string) (config('permission.column_names.role_pivot_key') ?: 'role_id'),
            (string) (config('permission.column_names.model_morph_key') ?: 'model_id'),
            'model_type',
        ],
    ] as $tabla => $columnas) {
        foreach ($columnas as $columna) {
            if (! Schema::hasColumn($tabla, $columna)) {
                rechazarEntorno('The isolated schema is missing a required column; no migration was run.', 4);
            }
        }
    }

    $motores = DB::table('information_schema.TABLES')
        ->where('TABLE_SCHEMA', $base)
        ->whereIn('TABLE_NAME', $tablasNecesarias)
        ->pluck('ENGINE', 'TABLE_NAME');

    foreach ($tablasNecesarias as $tabla) {
        if (strcasecmp((string) ($motores[$tabla] ?? ''), 'InnoDB') !== 0) {
            rechazarEntorno('All tables used by the administrator guard must use InnoDB.', 4);
        }
    }
}

function esperarArchivo(string $ruta, float $segundos = 15): bool
{
    $limite = microtime(true) + $segundos;

    while (microtime(true) < $limite) {
        if (is_file($ruta)) {
            return true;
        }

        usleep(10_000);
    }

    return is_file($ruta);
}

function validarDirectorioTemporal(string $directorio): bool
{
    $rutaReal = realpath($directorio);
    $temporalReal = realpath(sys_get_temp_dir());

    return $rutaReal !== false
        && $temporalReal !== false
        && dirname($rutaReal) === $temporalReal
        && preg_match('/^camdix-ultimo-admin-[0-9a-f-]{36}$/i', basename($rutaReal)) === 1;
}

function contarAdministradoresActivos(Empresa $empresa): int
{
    $tablaRoles = (string) config('permission.table_names.roles', 'roles');
    $tablaAsignaciones = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
    $rolColumna = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
    $empresaColumna = (string) config('permission.column_names.team_foreign_key', 'empresa_id');
    $modeloColumna = (string) (config('permission.column_names.model_morph_key') ?: 'model_id');
    $morphClass = (new User)->getMorphClass();

    return DB::table($tablaAsignaciones.' as asignaciones')
        ->join($tablaRoles.' as roles', function ($join) use ($rolColumna, $empresaColumna): void {
            $join->on('roles.id', '=', 'asignaciones.'.$rolColumna)
                ->on('roles.'.$empresaColumna, '=', 'asignaciones.'.$empresaColumna);
        })
        ->join('empresa_usuario as membresias', function ($join) use ($empresaColumna, $modeloColumna): void {
            $join->on('membresias.user_id', '=', 'asignaciones.'.$modeloColumna)
                ->on('membresias.empresa_id', '=', 'asignaciones.'.$empresaColumna)
                ->where('membresias.activo', '=', true);
        })
        ->where('asignaciones.'.$empresaColumna, $empresa->getKey())
        ->where('roles.'.$empresaColumna, $empresa->getKey())
        ->where('roles.codigo_sistema', 'administrador')
        ->where('roles.guard_name', 'web')
        ->where('asignaciones.model_type', $morphClass)
        ->distinct()
        ->count('asignaciones.'.$modeloColumna);
}

validarEntornoMariaDb();

if ($modo === '--worker') {
    $empresaId = (int) ($argv[2] ?? 0);
    $usuarioId = (int) ($argv[3] ?? 0);
    $rolId = (int) ($argv[4] ?? 0);
    $directorioTemporal = (string) ($argv[5] ?? '');
    $nombre = (string) ($argv[6] ?? '');

    if (
        $empresaId <= 0
        || $usuarioId <= 0
        || $rolId <= 0
        || ! in_array($nombre, ['a', 'b'], true)
        || ! validarDirectorioTemporal($directorioTemporal)
    ) {
        rechazarEntorno('Invalid administrator concurrency worker arguments.', 5);
    }

    $empresa = Empresa::query()->findOrFail($empresaId);
    $usuario = User::query()->findOrFail($usuarioId);
    $table = config('permission.table_names.model_has_roles', 'model_has_roles');
    $teamColumn = config('permission.column_names.team_foreign_key') ?: 'empresa_id';
    $modelKey = config('permission.column_names.model_morph_key') ?: 'model_id';
    $roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
    $morphType = $usuario->getMorphClass();
    $tablaRoles = config('permission.table_names.roles', 'roles');

    $rolEsAdministradorDeEmpresa = DB::table($tablaRoles)
        ->where('id', $rolId)
        ->where($teamColumn, $empresaId)
        ->where('codigo_sistema', 'administrador')
        ->where('guard_name', 'web')
        ->exists();
    $membresiaActiva = DB::table('empresa_usuario')
        ->where('empresa_id', $empresaId)
        ->where('user_id', $usuarioId)
        ->where('activo', true)
        ->exists();
    $asignacionExistente = DB::table($table)
        ->where($teamColumn, $empresaId)
        ->where($modelKey, $usuarioId)
        ->where('model_type', $morphType)
        ->where($roleKey, $rolId)
        ->exists();

    if (! $rolEsAdministradorDeEmpresa || ! $membresiaActiva || ! $asignacionExistente) {
        rechazarEntorno('The worker target is not an active administrator fixture for this company.', 5);
    }

    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'ready-'.$nombre, 'ready', LOCK_EX);

    if (! esperarArchivo($directorioTemporal.DIRECTORY_SEPARATOR.'start')) {
        fwrite(STDERR, "The administrator concurrency start barrier timed out.\n");
        exit(6);
    }

    if (is_file($directorioTemporal.DIRECTORY_SEPARATOR.'abort')) {
        echo "prueba_cancelada\n";
        exit(0);
    }

    $conexionId = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'attempt-'.$nombre, (string) $conexionId, LOCK_EX);

    try {
        app(ProteccionAdministradorService::class)->ejecutar($empresa, function (Empresa $bloqueada) use (
            $directorioTemporal,
            $nombre,
            $table,
            $teamColumn,
            $modelKey,
            $roleKey,
            $morphType,
            $usuarioId,
            $rolId
        ): bool {
            file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'callback-'.$nombre, 'entered', LOCK_EX);

            if (! esperarArchivo($directorioTemporal.DIRECTORY_SEPARATOR.'release', 20)) {
                throw new RuntimeException('The administrator concurrency release barrier timed out.');
            }

            if (is_file($directorioTemporal.DIRECTORY_SEPARATOR.'abort')) {
                throw new RuntimeException('The administrator concurrency run was aborted.');
            }

            $eliminadas = DB::table($table)
                ->where($teamColumn, $bloqueada->getKey())
                ->where($modelKey, $usuarioId)
                ->where('model_type', $morphType)
                ->where($roleKey, $rolId)
                ->delete();

            if ($eliminadas !== 1) {
                throw new RuntimeException('The worker did not remove exactly one role assignment.');
            }

            return true;
        });

        echo "remocion_confirmada\n";
    } catch (UltimoAdministradorDeEmpresaException) {
        echo "remocion_revertida_ultimo_administrador\n";
    } catch (Throwable) {
        fwrite(STDERR, "A concurrent worker failed; diagnostics were withheld.\n");
        exit(7);
    }

    exit(0);
}

$sufijo = (string) Str::uuid();
$teamColumn = (string) config('permission.column_names.team_foreign_key', 'empresa_id');
$fixtures = DB::transaction(function () use ($sufijo, $teamColumn): array {
    $empresa = Empresa::query()->create([
        'razon_social' => 'Prueba aislada concurrencia '.$sufijo,
        'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
        'codigo_moneda' => 'PEN',
        'activo' => true,
    ]);

    $usuarios = collect(['a', 'b'])->mapWithKeys(fn (string $nombre): array => [$nombre => User::query()->create([
        'name' => 'Admin concurrencia '.$nombre,
        'email' => 'admin-'.$nombre.'-'.Str::uuid().'@camdix.test',
        'password' => Hash::make(Str::random(32)),
    ])]);

    foreach ($usuarios as $usuario) {
        $empresa->usuarios()->attach($usuario->getKey(), [
            'rol' => 'legado',
            'activo' => true,
        ]);
    }

    $registrar = app(PermissionRegistrar::class);
    $teamAnterior = $registrar->getPermissionsTeamId();
    $registrar->setPermissionsTeamId($empresa->getKey());

    try {
        $rol = Role::create([
            $teamColumn => $empresa->getKey(),
            'name' => 'Administrador concurrencia '.$sufijo,
            'guard_name' => 'web',
            'codigo_sistema' => 'administrador',
        ]);

        foreach ($usuarios as $usuario) {
            $usuario->assignRole($rol);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    } finally {
        $registrar->setPermissionsTeamId($teamAnterior);
    }

    return [$empresa, $usuarios, $rol];
});

[$empresa, $usuarios, $rol] = $fixtures;

$directorioTemporal = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
    .DIRECTORY_SEPARATOR.'camdix-ultimo-admin-'.Str::uuid();

if (! mkdir($directorioTemporal, 0700)) {
    throw new RuntimeException('Unable to create the private concurrency coordination directory.');
}

$procesos = [];
$salidas = [];
$callbacksAntesDeLiberar = [];
$callbacksCompletados = false;
$fallo = false;
$roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
try {
    foreach (['a', 'b'] as $nombre) {
        $usuario = $usuarios->get($nombre);
        $pipes = [];
        $proceso = proc_open(
            [
                PHP_BINARY,
                __FILE__,
                '--worker',
                (string) $empresa->getKey(),
                (string) $usuario->getKey(),
                (string) $rol->getKey(),
                $directorioTemporal,
                $nombre,
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2)
        );

        if (! is_resource($proceso)) {
            throw new RuntimeException('Unable to start both independent PHP workers.');
        }

        fclose($pipes[0]);
        $procesos[$nombre] = [$proceso, $pipes[1], $pipes[2]];
    }

    foreach (['a', 'b'] as $nombre) {
        if (! esperarArchivo($directorioTemporal.DIRECTORY_SEPARATOR.'ready-'.$nombre)) {
            throw new RuntimeException('A PHP worker did not reach the concurrency barrier.');
        }
    }

    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'start', 'start', LOCK_EX);

    foreach (['a', 'b'] as $nombre) {
        if (! esperarArchivo($directorioTemporal.DIRECTORY_SEPARATOR.'attempt-'.$nombre)) {
            throw new RuntimeException('A PHP worker did not attempt the protected operation.');
        }
    }

    $limite = microtime(true) + 15;
    while (
        ! is_file($directorioTemporal.DIRECTORY_SEPARATOR.'callback-a')
        && ! is_file($directorioTemporal.DIRECTORY_SEPARATOR.'callback-b')
        && microtime(true) < $limite
    ) {
        usleep(10_000);
    }

    $callbacksAntesDeLiberar = array_values(array_filter(
        ['a', 'b'],
        fn (string $nombre): bool => is_file($directorioTemporal.DIRECTORY_SEPARATOR.'callback-'.$nombre)
    ));

    if (count($callbacksAntesDeLiberar) !== 1) {
        throw new RuntimeException('Exactly one worker must hold the company row lock before release.');
    }

    $nombreBloqueado = $callbacksAntesDeLiberar[0] === 'a' ? 'b' : 'a';
    $conexionBloqueada = trim((string) file_get_contents(
        $directorioTemporal.DIRECTORY_SEPARATOR.'attempt-'.$nombreBloqueado
    ));

    if (! ctype_digit($conexionBloqueada)) {
        throw new RuntimeException('A worker did not report a valid MariaDB connection identifier.');
    }

    $bloqueoConfirmado = false;
    $limite = microtime(true) + 15;

    while (microtime(true) < $limite) {
        $espera = DB::selectOne(
            'SELECT 1 AS esperando FROM information_schema.INNODB_LOCK_WAITS AS esperas '
            .'INNER JOIN information_schema.INNODB_TRX AS transacciones '
            .'ON transacciones.trx_id = esperas.requesting_trx_id '
            .'WHERE transacciones.trx_mysql_thread_id = ? LIMIT 1',
            [(int) $conexionBloqueada]
        );

        if ($espera !== null) {
            $bloqueoConfirmado = true;
            break;
        }

        usleep(10_000);
    }

    if (! $bloqueoConfirmado) {
        throw new RuntimeException('MariaDB did not expose the competing InnoDB row lock wait.');
    }

    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);

    foreach ($procesos as $nombre => [$proceso, $salida, $error]) {
        $texto = trim(stream_get_contents($salida));
        $errorTexto = trim(stream_get_contents($error));
        fclose($salida);
        fclose($error);
        $codigo = proc_close($proceso);
        $procesos[$nombre] = [null, null, null];

        if ($codigo !== 0 || $errorTexto !== '') {
            throw new RuntimeException('A concurrent worker failed; diagnostic values were withheld.');
        }

        $salidas[] = $texto;
    }

    $callbacksCompletados = is_file($directorioTemporal.DIRECTORY_SEPARATOR.'callback-a')
        && is_file($directorioTemporal.DIRECTORY_SEPARATOR.'callback-b');
} catch (Throwable $excepcion) {
    fwrite(STDERR, "The concurrent check did not complete successfully.\n");
    $fallo = true;
} finally {
    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'abort', 'abort', LOCK_EX);
    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'start', 'start', LOCK_EX);
    file_put_contents($directorioTemporal.DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);

    foreach ($procesos as [$proceso, $salida, $error]) {
        if (is_resource($proceso)) {
            stream_set_timeout($salida, 25);
            stream_set_timeout($error, 25);
            stream_get_contents($salida);
            stream_get_contents($error);
            fclose($salida);
            fclose($error);
            proc_close($proceso);
        }
    }

    foreach (scandir($directorioTemporal) ?: [] as $archivo) {
        if (preg_match('/^(?:(?:ready|attempt|callback)-[ab]|start|release|abort)$/', $archivo) === 1) {
            unlink($directorioTemporal.DIRECTORY_SEPARATOR.$archivo);
        }
    }

    rmdir($directorioTemporal);
}

if ($fallo) {
    exit(1);
}

$asignacionesActivas = contarAdministradoresActivos($empresa);
sort($salidas);
$esperadas = ['remocion_confirmada', 'remocion_revertida_ultimo_administrador'];
sort($esperadas);

if (
    $salidas !== $esperadas
    || $asignacionesActivas !== 1
    || count($callbacksAntesDeLiberar) !== 1
    || ! $callbacksCompletados
) {
    fwrite(STDERR, "The last-administrator concurrency invariant failed.\n");
    exit(1);
}

echo "MariaDB/InnoDB independent connections: 2\n";
echo "Successful removal: 1; rolled back removal: 1; active valid administrators: {$asignacionesActivas}\n";
