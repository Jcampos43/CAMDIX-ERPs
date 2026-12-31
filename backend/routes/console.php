<?php

use App\Exceptions\EmpresaSinAdministradorValidoException;
use App\Exceptions\FuenteTipoCambioNoDisponibleException;
use App\Models\AdministradorPlataforma;
use App\Models\Empresa;
use App\Models\User;
use App\Services\CatalogoDemostrativoService;
use App\Services\EscenariosComercialesDemostrativosService;
use App\Services\PadronReducidoRucService;
use App\Services\ProvisionarRolesInicialesService;
use App\Services\TipoCambioService;
use Database\Seeders\InstanciaDemostrativaSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('camdix:tipos-cambio:actualizar', function (TipoCambioService $tipoCambio): int {
    if (! Schema::hasTable('tipos_cambio_oficiales')) {
        $this->error('Falta aplicar la migración aditiva del historial de tipos de cambio.');

        return 1;
    }

    $fechaActual = now('America/Lima');

    try {
        $resultado = $tipoCambio->actualizarPeriodo($fechaActual->year, $fechaActual->month);
    } catch (FuenteTipoCambioNoDisponibleException) {
        $this->error('BCRPData no está disponible. El historial guardado no fue modificado.');

        return 1;
    }

    $this->info('Historial de tipos de cambio sincronizado desde BCRPData.');
    $this->line('Periodo: '.$resultado['periodo'].'; publicaciones: '.$resultado['filas_publicadas'].'; días sin publicación: '.$resultado['filas_sin_publicacion'].'.');

    return 0;
})->purpose('Sincronizar el periodo vigente de tipos de cambio desde BCRPData, sin aceptar tasas manuales.');

Schedule::command('camdix:tipos-cambio:actualizar')
    ->dailyAt('06:15')
    ->timezone('America/Lima')
    ->withoutOverlapping();

Artisan::command('camdix:sunat:padron-ruc:actualizar', function (PadronReducidoRucService $padron): int {
    $rutaZip = null;
    $comando = $this;

    try {
        $descarga = $padron->descargarFuente();
        $rutaZip = $descarga['ruta_zip'];
        $this->info('Padrón oficial detectado; fecha de corte: '.$descarga['fecha_corte'].'.');
        $resultado = $padron->importarArchivo($rutaZip, $descarga['fecha_corte'], function (int $registros) use ($comando): void {
            if ($registros % 1000000 === 0) {
                $comando->line('Filas indexadas: '.$registros.'.');
            }
        });
        $this->info('Índice privado del padrón actualizado correctamente.');
        $this->line('Fecha de corte: '.$resultado['fecha_corte'].'; registros indexados: '.$resultado['registros'].'; filas no RUC omitidas: '.$resultado['filas_omitidas'].'.');

        return 0;
    } catch (Throwable $exception) {
        $this->error('No se pudo actualizar el padrón reducido RUC: '.$exception->getMessage());

        return 1;
    } finally {
        if (is_string($rutaZip) && is_file($rutaZip)) {
            @unlink($rutaZip);
        }
    }
})->purpose('Descargar e indexar en almacenamiento privado el padrón reducido RUC oficial de SUNAT.');

Schedule::command('camdix:sunat:padron-ruc:actualizar')
    ->dailyAt('06:30')
    ->timezone('America/Lima')
    ->withoutOverlapping(240);

Artisan::command('camdix:aprovisionar-roles-iniciales {empresa_id}', function (ProvisionarRolesInicialesService $provisionar): int {
    $empresa = Empresa::query()->find((int) $this->argument('empresa_id'));

    if ($empresa === null) {
        $this->error('No se encontró la empresa indicada.');

        return 1;
    }

    try {
        $resultado = $provisionar->paraEmpresaExistente($empresa);
    } catch (EmpresaSinAdministradorValidoException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }

    $this->info('Roles iniciales aprovisionados sin modificar roles personalizados.');
    $this->line('Roles creados: '.count($resultado['creados']).'; ya existentes: '.count($resultado['existentes']).'.');

    foreach ($resultado['conflictos'] as $conflicto) {
        $this->warn($conflicto);
    }

    return 0;
})->purpose('Aprovisionar roles iniciales en una empresa con administrador válido; no repara empresas sin administrador.');

Artisan::command('camdix:datos-demo {empresa_id} {--operaciones : Crear escenarios comerciales además del catálogo} {--usuario-id= : Usuario existente con membresía activa que registrará los escenarios}', function (CatalogoDemostrativoService $catalogo, EscenariosComercialesDemostrativosService $escenarios): int {
    try {
        $catalogo->validarEntornoAislado();
    } catch (LogicException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }

    $empresa = Empresa::query()->find((int) $this->argument('empresa_id'));

    if ($empresa === null) {
        $this->error('No se encontró la empresa indicada.');

        return 1;
    }

    if ($this->option('operaciones')) {
        $usuarioId = filter_var($this->option('usuario-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($usuarioId === false) {
            $this->error('El modo --operaciones requiere indicar --usuario-id con un usuario existente.');

            return 1;
        }

        $usuario = User::query()->find($usuarioId);
        if ($usuario === null) {
            $this->error('No se encontró el usuario indicado. No se crean usuarios ni credenciales demostrativas.');

            return 1;
        }

        try {
            $resultado = $escenarios->sembrar($empresa, $usuario);
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());

            return 1;
        }

        $this->info('Escenarios demostrativos creados o conservados de forma idempotente. Cobros y pagos son registros locales de demostración; no se ejecutan pagos bancarios reales ni se emiten documentos fiscales.');
        $this->line('Orden de compra: '.$resultado['orden_compra_id'].'; factura proveedor/CxP: '.$resultado['factura_proveedor_id'].'/'.$resultado['cuenta_por_pagar_id'].'.');
        $this->line('Pedido/nota interna/documento comercial/CxC: '.$resultado['pedido_venta_id'].'/'.$resultado['nota_venta_id'].'/'.$resultado['documento_financiero_venta_id'].'/'.$resultado['cuenta_por_cobrar_id'].'.');

        return 0;
    }

    try {
        $resultado = $catalogo->sembrar($empresa);
    } catch (LogicException $exception) {
        $this->error($exception->getMessage());

        return 1;
    }

    $this->info('Catálogo demostrativo creado sin usuarios, existencias ni documentos financieros.');
    $this->line('Registros nuevos: '.count($resultado['creados']).'; conservados: '.count($resultado['existentes']).'.');

    return 0;
})->purpose('Crear catálogo o escenarios comerciales idempotentes en un entorno demo aislado.');

Artisan::command('camdix:demo:crear {base_datos}', function (): int {
    $baseDatos = (string) $this->argument('base_datos');
    $conexionNombre = (string) config('database.default');
    $conexion = (array) config('database.connections.'.$conexionNombre, []);

    if (! app()->environment('local')
        || $conexionNombre !== 'mariadb'
        || ($conexion['driver'] ?? null) !== 'mariadb'
        || ($conexion['database'] ?? null) !== 'camdix_erp'
        || ! in_array(strtolower((string) ($conexion['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true)
        || (int) ($conexion['port'] ?? 0) !== 3306
        || preg_match('/^camdix_erp_demo_[A-Za-z0-9_]+$/', $baseDatos) !== 1) {
        $this->error('La preparación solo admite APP_ENV=local, la conexión MariaDB de camdix_erp y un nombre nuevo camdix_erp_demo_*.');

        return 1;
    }

    $servidor = DB::connection($conexionNombre)->selectOne('SELECT DATABASE() AS base_datos, VERSION() AS version, @@basedir AS directorio');
    if ($servidor->base_datos !== 'camdix_erp'
        || ! str_contains((string) $servidor->version, '10.4.32-MariaDB')
        || ! str_contains(strtolower((string) $servidor->directorio), 'xampp')) {
        $this->error('El servidor no coincide con la instalación local MariaDB 10.4.32 de XAMPP.');

        return 1;
    }

    $existente = DB::connection($conexionNombre)->selectOne(
        'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
        [$baseDatos],
    );
    if ($existente !== null) {
        $this->error('El esquema de destino ya existe; no se modificó. Elige un nombre nuevo.');

        return 1;
    }

    if (mb_strlen((string) getenv('CAMDIX_DEMO_ADMIN_PASSWORD')) < 24
        || mb_strlen((string) getenv('CAMDIX_DEMO_PLATFORM_PASSWORD')) < 24) {
        $this->error('Faltan las contraseñas temporales de administrador de empresa o plataforma; no se creó el esquema.');

        return 1;
    }

    try {
        DB::connection($conexionNombre)->statement("CREATE DATABASE `{$baseDatos}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config(['database.connections.'.$conexionNombre.'.database' => $baseDatos]);
        DB::purge($conexionNombre);
        config(['database.default' => $conexionNombre]);

        $codigoMigraciones = Artisan::call('migrate', ['--database' => $conexionNombre, '--force' => true]);
        $this->output->write(Artisan::output());
        if ($codigoMigraciones !== 0) {
            throw new LogicException('No terminó la instalación del esquema vacío.');
        }

        $codigoSeeder = Artisan::call('db:seed', [
            '--class' => InstanciaDemostrativaSeeder::class,
            '--database' => $conexionNombre,
            '--force' => true,
        ]);
        $this->output->write(Artisan::output());
        if ($codigoSeeder !== 0 || ! Schema::connection($conexionNombre)->hasTable('suscripciones_empresa')) {
            throw new LogicException('No terminó la provisión de datos demo.');
        }
    } catch (Throwable $exception) {
        $this->error('La preparación demo quedó incompleta en un esquema nuevo. No se eliminó ni se modificó otra base.');
        $this->line('Tipo de fallo: '.class_basename($exception).'. Revisa el diagnóstico antes de reintentar.');

        return 1;
    }

    $this->info("Esquema demo creado y poblado: {$baseDatos}.");
    $this->line('El administrador es administrador@demo.camdix.test. La contraseña temporal se conserva fuera del repositorio en el archivo protegido por el lanzador PowerShell.');

    return 0;
})->purpose('Crear una base MariaDB demo nueva, aislada y con datos ficticios; nunca modifica camdix_erp.');

Artisan::command('plataforma:crear-administrador', function (): int {
    $nombre = trim((string) $this->ask('Nombre del operador de plataforma'));
    $correo = mb_strtolower(trim((string) $this->ask('Correo electrónico')));
    $contrasena = (string) $this->secret('Contraseña (mínimo 14 caracteres)');
    $confirmacion = (string) $this->secret('Confirma la contraseña');

    if ($nombre === '' || mb_strlen($nombre) > 160 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        $this->error('El nombre o el correo no es válido.');

        return 1;
    }

    if (mb_strlen($contrasena) < 14 || ! hash_equals($contrasena, $confirmacion)) {
        $this->error('La contraseña debe tener al menos 14 caracteres y coincidir con la confirmación.');

        return 1;
    }

    if (AdministradorPlataforma::query()->where('email', $correo)->exists()) {
        $this->error('Ya existe un operador con ese correo.');

        return 1;
    }

    AdministradorPlataforma::query()->create([
        'name' => $nombre,
        'email' => $correo,
        'password' => $contrasena,
        'activo' => true,
    ]);

    $this->info('Administrador de plataforma creado. No se generó un token API.');

    return 0;
})->purpose('Crear un operador del portal SaaS por consola; nunca expone credenciales por una ruta API.');

Artisan::command('plataforma:rotar-clave-administrador', function (): int {
    $correo = mb_strtolower(trim((string) $this->ask('Correo electrónico del operador')));

    if (filter_var($correo, FILTER_VALIDATE_EMAIL) === false || mb_strlen($correo) > 255) {
        $this->error('El correo no es válido.');

        return 1;
    }

    if (! AdministradorPlataforma::query()->where('email', $correo)->exists()) {
        $this->error('No se encontró un operador con ese correo.');

        return 1;
    }

    $contrasena = (string) $this->secret('Nueva contraseña (mínimo 14 caracteres)');
    $confirmacion = (string) $this->secret('Confirma la nueva contraseña');

    if (mb_strlen($contrasena) < 14 || mb_strlen($contrasena) > 255 || ! hash_equals($contrasena, $confirmacion)) {
        $this->error('La contraseña debe tener entre 14 y 255 caracteres y coincidir con la confirmación.');

        return 1;
    }

    try {
        $actualizado = DB::transaction(function () use ($correo, $contrasena): bool {
            $operador = AdministradorPlataforma::query()
                ->where('email', $correo)
                ->lockForUpdate()
                ->first();

            if ($operador === null) {
                return false;
            }

            $operador->forceFill(['password' => $contrasena])->save();
            $operador->tokens()->delete();

            return true;
        });
    } catch (Throwable $exception) {
        Log::warning('Falló la rotación de clave de un operador de plataforma.', [
            'tipo_excepcion' => $exception::class,
        ]);
        $this->error('No se pudo completar la rotación. Verifica el estado antes de reintentar.');

        return 1;
    }

    if (! $actualizado) {
        $this->error('El operador dejó de estar disponible; no se modificaron sus credenciales.');

        return 1;
    }

    $this->info('Clave actualizada y sesiones de plataforma revocadas.');

    return 0;
})->purpose('Rotar por consola la clave de un operador y revocar sus sesiones de plataforma.');
