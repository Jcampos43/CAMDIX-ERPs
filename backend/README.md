# CAMDIX ERP - Backend

API REST multiempresa construida con Laravel 13. Las instrucciones generales del repositorio y del frontend estan en el README de la raiz.

## Entorno

- Windows y PowerShell.
- PHP oficial: D:\tools\php83\php.exe (PHP 8.3.37).
- MariaDB 10.4.32 para desarrollo local.
- Laravel Sanctum para tokens API y Spatie Laravel Permission con Teams y empresa_id.
- PHPUnit usa SQLite en memoria; no demuestra compatibilidad de concurrencia con InnoDB.

Antes de instalar dependencias o iniciar la API, confirma que estas en esta carpeta y comprueba la version de PHP:

    Set-Location D:\CAMDIX-ERP\CAMDIX-ERP\backend
    & 'D:\tools\php83\php.exe' --version
    & 'D:\tools\php83\php.exe' artisan --version

En Windows, el lanzador `composer` puede estar asociado a otro PHP aunque se cambie `PATH`. Invoca el PHAR con el PHP oficial para validar e instalar dependencias sin resolver requisitos con XAMPP:

    $php83 = 'D:\tools\php83\php.exe'
    $composerLauncher = Get-Command composer -ErrorAction Stop
    $composerPhar = Join-Path (Split-Path $composerLauncher.Source -Parent) 'composer.phar'
    if (-not (Test-Path -LiteralPath $composerPhar)) { throw 'No se encontro composer.phar junto al lanzador de Composer.' }
    & $php83 $composerPhar --version
    & $php83 $composerPhar validate --strict --no-check-publish
    & $php83 $composerPhar check-platform-reqs --lock
    & $php83 $composerPhar install

Para iniciar la API local:

    & 'D:\tools\php83\php.exe' artisan serve --host=127.0.0.1 --port=8000

## Seguridad multiempresa

- El contexto empresarial proviene exclusivamente de empresa_actual, establecido por el middleware despues de validar el PAT, la empresa y la membresia.
- No usar empresa_id del cuerpo, query string o cabeceras del cliente para seleccionar el tenant.
- Las operaciones comerciales consultan los modelos a traves de la empresa validada y conservan las claves compuestas del esquema.
- Spatie Teams utiliza empresa_id; el catalogo de permisos es compartido y los roles pertenecen a cada empresa.
- Cambios que pueden retirar o degradar al ultimo administrador pasan por ProteccionAdministradorService.
- Operadores de plataforma y su PAT estan separados de usuarios de empresa.

## Portal SaaS

Despues de aplicar la migracion de operadores, crea el primer operador desde una consola local segura con el comando plataforma:crear-administrador. El comando solicita nombre, correo y contrasena con entrada oculta, confirma la contrasena y no imprime ni genera un PAT. No crees operadores mediante seeders ni agregues una ruta publica de provisionamiento.

## Datos demostrativos

El comando `camdix:datos-demo {empresa_id}` registra solo el catálogo maestro reservado `DEMO-*`. Para generar además una compra recibida, CxP, un pedido mixto completamente atendido, nota interna, CxC, una cobranza parcial y un pago parcial se requieren `--operaciones --usuario-id={id}` y un usuario existente con membresía activa:

    & 'D:\tools\php83\php.exe' artisan camdix:datos-demo 123 --operaciones --usuario-id=456

Ambos modos se limitan a PHPUnit con SQLite en memoria o a una aplicación local que apunte a un esquema dedicado llamado `camdix_erp_demo_*` mediante MySQL/MariaDB. No se crean usuarios ni credenciales. El modo operaciones registra un ingreso bancario sintético de `100.00` para financiar un pago parcial de `20.00`; también registra un cobro parcial aplicado a una cuota. Son movimientos artificiales de demostración y no representan fondos reales. No se emiten comprobantes fiscales; las operaciones comerciales de venta son documentos no fiscales. Los números demo reservados no deben reutilizarse. No ejecutes el comando contra `camdix_erp` ni crees un esquema demo sin autorización.

## Comprobaciones

Ejecuta las pruebas con el PHP oficial:

    & 'D:\tools\php83\php.exe' artisan test

Consultas de rutas y estilo:

    & 'D:\tools\php83\php.exe' artisan route:list --path=api -v
    & 'D:\tools\php83\php.exe' vendor/bin/pint --test
    git diff --check

Antes de aplicar una migracion en MariaDB, confirma el motor, esquema y estado con artisan migrate:status, revisa SQL mediante artisan migrate --pretend y verifica un respaldo logico reciente. Aplica solo la migracion autorizada usando --path; no ejecutes migrate:fresh, db:wipe ni el lote completo para resolver pendientes no relacionados.

## MariaDB y pruebas integrales

Las pruebas E2E reales requieren Laravel en 127.0.0.1:8000 y un esquema aislado existente con prefijo camdix_erp_concurrency_test_. La variable CAMDIX_E2E_LARAVEL=1 habilita los flujos reales de compra/venta, tesoreria, FX y portal. El flujo de plataforma tambien requiere un operador de prueba y empresa fixture mediante variables de proceso CAMDIX_E2E_PLATFORM_*; nunca guardes sus valores en .env ni uses credenciales reales. Verifica siempre la base activa antes de iniciar el servidor. Estos tests agregan fixtures y auditoria y no los eliminan; el portal deja suspendida la empresa de prueba. No ejecuteslos contra camdix_erp.

Los scripts de concurrencia de tests/Support requieren MariaDB/InnoDB, conexiones independientes y un esquema aislado existente y autorizado. No crees una base de pruebas, no limpies registros y no interpretes las pruebas SQLite como evidencia de concurrencia. El ensayo del ultimo administrador exige ejecucion optativa explicita con `--run`, PHP 8.3.37, entorno `local`, MariaDB 10.4.32, el prefijo `camdix_erp_concurrency_test_` y tablas InnoDB; coordina dos conexiones y verifica el bloqueo en `information_schema.INNODB_LOCK_WAITS`. Conserva todos sus fixtures y nunca debe apuntar a `camdix_erp`.

Desde esta carpeta, ejecuta `& 'D:\tools\php83\php.exe' tests\Support\mariadb_concurrencia_ultimo_admin.php --run` solo despues de verificar que el esquema aislado ya existe y fue autorizado. El script no ejecuta migraciones ni elimina datos. Sin `--run`, termina antes de iniciar Laravel o conectarse a la base.

## Configuracion local

Usa backend/.env.example como referencia para la configuracion local y conserva backend/.env fuera del control de versiones. No imprimas ni compartas credenciales, tokens o valores de entorno en logs, reportes o capturas.
