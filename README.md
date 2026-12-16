# CAMDIX ERP

ERP SaaS multiempresa en desarrollo. El backend es Laravel 13 API y el frontend es React + Vite. Los datos empresariales comparten base, con aislamiento obligatorio por `empresa_actual`; la API usa Sanctum Bearer tokens y roles Spatie Teams por empresa.

## Requisitos locales

- Windows y PowerShell.
- PHP 8.3.37: `D:\tools\php83\php.exe`.
- Composer, Node.js y npm.
- MariaDB 10.4.32 (la instancia local de XAMPP está configurada como MariaDB).

No uses el PHP de XAMPP para Artisan. No compartas `.env`, tokens ni credenciales.

## Instalación y preparación local

Los comandos son para PowerShell. El PHP oficial del proyecto es `D:\tools\php83\php.exe` (8.3.37); no utilices el PHP de XAMPP para Laravel. Los ejemplos invocan el PHAR de Composer mediante ese ejecutable para fijar el runtime utilizado:

```powershell
$php83 = 'D:\tools\php83\php.exe'
& $php83 --version
$composerLauncher = Get-Command composer -ErrorAction Stop
$composerPhar = Join-Path (Split-Path $composerLauncher.Source -Parent) 'composer.phar'
if (-not (Test-Path -LiteralPath $composerPhar)) { throw 'No se encontro composer.phar junto al lanzador de Composer.' }
& $php83 $composerPhar --version
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\backend'
& $php83 $composerPhar validate --strict --no-check-publish
& $php83 $composerPhar check-platform-reqs --lock
& $php83 $composerPhar install
```

No basta con anteponer `D:\tools\php83` al `PATH`: el lanzador de Composer instalado puede llamar a otro `php.exe`. Comprueba que `composer --version` identifique el PHP oficial antes de usar el lanzador; para evitar ambiguedades, los ejemplos invocan `composer.phar` mediante `$php83`.

Laravel necesita un `.env` privado. Si aún no existe, créalo desde `.env.example` sin sobrescribir uno previo; configura la conexión local MariaDB fuera de Git. `key:generate` se usa solo al preparar por primera vez una clave local vacía; no lo repitas si la aplicación ya cifra datos:

```powershell
$envNuevo = -not (Test-Path '.env')
if ($envNuevo) {
    Copy-Item '.env.example' '.env'
    & 'D:\tools\php83\php.exe' artisan key:generate
}
& 'D:\tools\php83\php.exe' artisan migrate:status
& 'D:\tools\php83\php.exe' artisan migrate --pretend
```

`composer run setup` prepara las dependencias PHP y los dos proyectos Node desde sus lockfiles; compila los assets Laravel y React preservando sus directorios de salida. No crea ni modifica `.env`, no genera/reemplaza `APP_KEY` y no ejecuta migraciones. `npm ci` reinstala `backend/node_modules` y `frontend/node_modules`; por eso el comando es para preparacion local y no se incluye en el procedimiento de produccion.

Antes de aplicar cambios de esquema, comprueba la conexión y el destino con `migrate:status`, revisa el SQL con `migrate --pretend` y genera un respaldo verificable siguiendo [el procedimiento de respaldo](OPERACION_DESPLIEGUE.md#respaldo-local-y-ensayo-de-restauracion). Ejecuta migraciones solo contra un entorno local autorizado. No uses comandos destructivos como `migrate:fresh`, `migrate:refresh` ni `db:wipe`; las migraciones se ejecutan por separado y solo tras verificar destino, cambios pendientes y respaldo.

La base destino debe existir previamente y debe verificarse como local/autorizada. Para instalar un esquema nuevo, ejecuta `& 'D:\tools\php83\php.exe' artisan migrate` únicamente después de confirmar que todas las migraciones pendientes son esperadas y que existe un respaldo recuperable. Este comando procesa todas las migraciones pendientes de la conexión activa.

## Inicio local con un comando

1. Inicia MySQL desde el panel de control de XAMPP.
2. En PowerShell ejecuta:

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP'
.\iniciar-camdix.ps1 -CheckOnly
.\iniciar-camdix.ps1
```

El preflight verifica PHP 8.3.37, Node/npm, XAMPP MariaDB 10.4.32, la base `camdix_erp` y las dependencias locales. No imprime credenciales, modifica `.env` ni ejecuta migraciones. Para iniciar un esquema demo que ya exista y esté preparado, pasa su nombre validado: `.\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_nombre'`.

Abre React en `http://127.0.0.1:5173`; el API está en `http://127.0.0.1:8000/api` y su comprobación básica en `http://127.0.0.1:8000/up`. Presiona `Ctrl+C` en la misma ventana para detener los procesos que inició el script.

## Inicio manual

Primero confirma que MariaDB de XAMPP está ejecutándose. En una terminal PowerShell inicia Laravel:

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\backend'
$env:Path = "D:\tools\php83;$env:Path"
$env:DB_DATABASE = 'camdix_erp'
& 'D:\tools\php83\php.exe' artisan serve --host=127.0.0.1 --port=8000
```

En otra terminal inicia React/Vite:

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\frontend'
npm run dev -- --host=127.0.0.1 --port=5173 --strictPort
```

El proxy `/api` de Vite apunta al backend local. Para detener los procesos manuales, presiona `Ctrl+C` en cada terminal. Los comandos no ejecutan migraciones.

Laravel necesita un `.env` privado con la conexión local configurada. No lo copies al repositorio ni publiques sus valores. Antes de aplicar cambios de esquema, verifica destino y `migrate:status`, genera un respaldo verificable y revisa el SQL con `migrate --pretend`.

## Recorrido local con datos demostrativos

El comando de demostración **no crea bases de datos ni usuarios**. Solo se debe usar en PHPUnit con SQLite `:memory:` o en una instancia `local` que ya apunte a un esquema MariaDB aislado cuyo nombre empiece por `camdix_erp_demo_`. La base de trabajo `camdix_erp` está excluida intencionalmente. No crees el esquema desde este procedimiento ni cambies `.env` para eludir esa protección.

Con un esquema demo autorizado y ya migrado, inicia la aplicación, registra una cuenta y una empresa desde la interfaz, e inicia sesión en esa empresa. Para consultar IDs locales sin mostrar secretos, desde `backend/`:

```powershell
$php83 = 'D:\tools\php83\php.exe'
& $php83 artisan tinker --execute='dump(App\Models\Empresa::query()->get(["id", "razon_social"])->toArray());'
& $php83 artisan tinker --execute='dump(DB::table("empresa_usuario")->where("empresa_id", 123)->where("activo", true)->pluck("user_id")->all());'
```

Sustituye `123` por el ID de la empresa demo que vas a usar. El segundo comando solo consulta IDs de usuarios con membresía activa; utiliza el usuario de esa empresa al generar operaciones. El catálogo y el escenario son repetibles y usan códigos/documentos reservados para demos:

```powershell
& $php83 artisan camdix:datos-demo 123
& $php83 artisan camdix:datos-demo 123 --operaciones --usuario-id=456
```

Sustituye `123` y `456` por los IDs que acabas de comprobar. El segundo comando agrega una compra/recepción, un pedido completamente atendido, un documento comercial no fiscal, obligaciones de ejemplo y una cobranza/pago parcial sintéticos. No representan fondos reales ni emiten comprobantes fiscales. Luego vuelve al frontend, inicia sesión y abre Inicio, Compras, Ventas y Cuentas por cobrar/pagar. El backend vuelve a validar la empresa y la membresía; el ID escrito en el comando no cambia el contexto de una solicitud API.

Si la instancia activa se llama `camdix_erp`, **no ejecutes esos comandos**: se rechazarán. No se incluye una instrucción para crear o migrar un esquema demo, porque primero debe existir un destino aislado autorizado.

## Navegación del ERP

La interfaz agrupa las gestiones existentes en Inicio, Comercial, Compras, Almacenes, Tesorería, Maestros y Administración. Los submenús, rutas hash, migas de pan y pestañas reutilizan los permisos efectivos y los módulos del plan; las gestiones no implementadas, incluidas Contabilidad y Fabricación, permanecen ocultas. El menú de escritorio se puede contraer y en móvil abre un panel accesible por teclado. El portal global se mantiene separado en `/plataforma`.

## Verificaciones

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\backend'
& 'D:\tools\php83\php.exe' artisan test
& 'D:\tools\php83\php.exe' vendor\bin\pint --test
```

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\frontend'
npm test
npm run test:e2e
npm run lint
npm run build -- --emptyOutDir false
```

La verificación local conserva los archivos que ya existan en `frontend/dist/`. Para generar una salida de publicación limpia, sigue el procedimiento de construcción de `OPERACION_DESPLIEGUE.md`.

`npm run test:e2e` abre Edge instalado localmente y simula las respuestas API; no escribe en MariaDB ni reemplaza las pruebas de integración Laravel.

Las pruebas PHPUnit usan SQLite en memoria; no prueban concurrencia real de MariaDB/InnoDB. La concurrencia real requiere procesos/conexiones independientes en un esquema aislado y expresamente autorizado. `git diff --check` se ejecuta desde la raíz. Revisa `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md` antes de continuar el desarrollo.

## Operacion y despliegue

Consulta [OPERACION_DESPLIEGUE.md](OPERACION_DESPLIEGUE.md) para revisar los controles de release. La guia no sustituye la autorizacion del entorno ni la revision de migraciones, CORS, respaldos y restauracion.
