# Operacion y preparacion de despliegue

Este documento describe controles previos a desplegar CAMDIX ERP en un entorno administrado por el equipo. No presupone proveedor, sistema operativo del servidor ni topologia. No se ha desplegado ni publicado ninguna instancia con esta guia.

## Arquitectura observada

- API Laravel 13 en `backend/`, con autenticacion de API mediante Sanctum Bearer PAT y contexto empresarial por token.
- Cliente React + Vite en `frontend/`. `VITE_API_URL` se incorpora al bundle; su valor es publico y no puede contener secretos. Si no se define, usa `/api` en el mismo origen.
- Base relacional compartida; el proyecto local usa MariaDB 10.4.32. La conexion debe apuntar a un esquema y motor revisados para cada entorno.
- Laravel sirve la comprobacion basica `GET /up`.
- `backend/config/cors.php` aplica CORS solo a `api/*`. Por defecto `CORS_ALLOWED_ORIGINS` esta vacio, por lo que no se habilita acceso desde otro origen; los comodines y el envio de credenciales/cookies estan deshabilitados.
- La navegación empresarial del cliente agrupa las pantallas funcionales por rutas hash y filtra opciones con permisos efectivos y módulos del plan. Contabilidad y ejecución/costeo de fabricación no implementados permanecen ocultos; fórmulas y órdenes planificadas se consultan en Almacenes. El portal global conserva el prefijo exacto `/plataforma`. La verificación automatizada de navegación no reemplaza la aceptación manual con teclado y lector de pantalla.
- `composer run setup` es una preparacion local que instala dependencias de desarrollo de backend y frontend con sus lockfiles y compila ambos proyectos; no crea `.env`, no rota `APP_KEY` ni ejecuta migraciones. No usarlo como instalador de produccion.
- Para desarrollo en Windows, `iniciar-camdix.ps1` comprueba PHP 8.3.37, Node/npm, XAMPP MariaDB 10.4.32, el esquema esperado y los requisitos de inicio. No lee credenciales para mostrarlas, no ejecuta migraciones y no modifica `.env`. `scripts/iniciar-desarrollo.ps1` lanza Laravel, queue, scheduler, Vite de Laravel en 5174 y React en 5173; el scheduler sincroniza los tipos de cambio diariamente a las 06:15 hora de Lima cuando BCRPData está disponible. `Ctrl+C` detiene el conjunto. Pail se omite porque la extensión `pcntl` no está disponible en PHP de Windows.

## Inicio local en Windows

Inicia MariaDB desde el panel XAMPP. Desde PowerShell, en la raíz del repositorio:

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP'
.\iniciar-camdix.ps1 -CheckOnly
.\iniciar-camdix.ps1
```

El script exige que la conexión efectiva corresponda a MariaDB 10.4.32 bajo XAMPP y a `camdix_erp`; no ejecuta migraciones. Para un esquema demo local ya existente y aprobado, permite `-BaseDatos 'camdix_erp_demo_nombre'`. React queda en `http://127.0.0.1:5173`, Laravel/API en `http://127.0.0.1:8000` (`/up` es el health check). Presiona `Ctrl+C` en la misma ventana para detener todos los servicios del conjunto.

Como alternativa manual, en terminales separadas inicia `php artisan serve --host=127.0.0.1 --port=8000` y `php artisan schedule:work` usando `D:\tools\php83\php.exe`, además de `npm run dev -- --host=127.0.0.1 --port=5173 --strictPort` desde `frontend/`. Configura `DB_DATABASE` en los procesos PHP, no en un archivo compartido, cuando uses un esquema demo aislado. La sincronización diaria requiere que `schedule:work` permanezca activo y que BCRPData responda.

## Lista previa a cualquier release

1. Revisar `AGENTS.md`, `PROGRESO.md`, `PLAN_DESARROLLO.md`, este documento y el estado Git. No incluir `.env`, respaldos, tokens, exportaciones ni archivos locales.
2. Construir desde una revision identificada y conservar el lockfile. En el servidor, comprobar la version de PHP de CLI y del runtime web; ambas deben satisfacer PHP 8.3 o superior y las restricciones de `composer.json`.
3. Instalar dependencias del backend sin dependencias de desarrollo y verificar requisitos de plataforma:

   ```powershell
   Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\backend'
   $env:Path = "D:\tools\php83;$env:Path"
   php -v
   composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
   composer check-platform-reqs --no-dev
   & 'D:\tools\php83\php.exe' artisan --version
   ```

   La ruta PHP del ejemplo corresponde a la maquina de desarrollo; en otro servidor debe sustituirse por el ejecutable PHP 8.3 validado para ese host. `composer install` no sustituye la revision de scripts del proyecto.
4. Crear la configuracion privada del entorno fuera del repositorio y gestionarla con el mecanismo seguro del host. Generar `APP_KEY` una sola vez para una instalacion nueva; preservarla entre releases. Confirmar `APP_ENV=production`, `APP_DEBUG=false`, HTTPS y una `APP_URL` correcta. Nunca imprimir valores ni introducir secretos `VITE_*`.
5. Configurar explicitamente la conexion MariaDB de destino, usuario de minimo privilegio, TLS de base de datos cuando la red lo requiera, charset/collation compatibles y motor InnoDB. No inferir el destino por el nombre de una variable ni asumir que la configuracion local sirve para produccion. Verificarlo por un canal que no imprima credenciales.
6. Revisar cada migracion pendiente en ese destino con `artisan migrate:status` y `artisan migrate --pretend`; comparar el resultado con la migracion revisada, tomar y verificar un respaldo recuperable y programar la ventana de cambio. No aplicar automaticamente todo lo pendiente como parte de Composer, del arranque web o de un hook de despliegue. La ejecucion de migraciones requiere autorizacion especifica para el entorno y el alcance.
7. Ejecutar pruebas automatizadas. Las pruebas SQLite en memoria no verifican locks, DDL ni concurrencia InnoDB; preparar una comprobacion separada en MariaDB aislado, con esquema expresamente autorizado, antes de afirmar esas propiedades.

## Preflight local reproducible

Desde la raiz del repositorio en PowerShell, ejecutar `./scripts/verificar-calidad.ps1` antes de revisar un release. El script comprueba Composer y sus requisitos de plataforma con PHP 8.3 del proyecto, Pint, la suite Laravel sobre SQLite en memoria, pruebas unitarias y smoke Playwright del frontend, ESLint/build, archivos sensibles por nombre/ruta en Git y `git diff --check` (incluido el staging). Desactiva expresamente los escenarios Playwright optativos que se conectan a Laravel/MariaDB. No instala paquetes, lee `.env`, conecta a MariaDB ni ejecuta migraciones. Requiere que las dependencias ya estén instaladas y se detiene si Laravel tiene configuracion cacheada que impida asegurar la conexion SQLite.

El build de Vite se ejecuta sin vaciar `frontend/dist/`. Esta validacion local no reemplaza los respaldos, la comprobacion de MariaDB/InnoDB, las E2E optativas de integracion real, la revision manual de accesibilidad ni las verificaciones del entorno de despliegue.

## Revisión manual de accesibilidad antes de producción

La automatización comprueba nombres estructurales, contraste en vistas representativas, navegación por teclado y algunos estados dinámicos; no acredita compatibilidad integral con lectores de pantalla ni conformidad WCAG. Antes de aceptar usuarios reales, ejecutar la revisión en un entorno de prueba aislado con teclado y NVDA (o lector equivalente) y registrar navegador, lector, sistema operativo, fecha, persona revisora y resultado. No usar cuentas productivas ni incluir PAT, contraseñas o datos personales en capturas/evidencias.

Recorrer como mínimo:

1. Inicio de sesión, errores de validación y selección/cambio de empresa; comprobar nombres anunciados, foco visible y anuncio del contenido de la nueva página.
2. Navegación principal y enlaces para saltar al contenido; recorrer los módulos habilitados con Tab, Shift+Tab, Enter y Escape y confirmar orden lógico, estado actual y ausencia de trampas de foco.
3. Formularios de terceros, productos, compras, ventas y tesorería; comprobar etiquetas, instrucciones, campos obligatorios y asociación audible de errores 422 con el control correcto.
4. Diálogos de confirmación, asignación de permisos, cobro/pago y reversión; comprobar nombre del diálogo, contención/restauración del foco y lectura de resultados o errores.
5. Tablas paginadas, sesiones de cuenta y cambio de contraseña; verificar captions/encabezados, contexto de acciones repetidas, errores y mensajes de éxito.
6. Estados de carga, error, reintento y respuestas tardías al cambiar empresa; confirmar que se anuncia el estado vigente y que no quedan datos del contexto anterior.
7. Zoom de 200% y viewport estrecho para revisar recorte, orden de lectura, foco y acceso a acciones sin desplazamiento inesperado.

Registrar cada hallazgo con pantalla, pasos, resultado esperado/observado, severidad y evidencia redactada sin secretos. No marcar la revisión como aprobada si quedan bloqueos; corregir y repetir los recorridos afectados. Esta lista no es una certificación WCAG ni sustituye la evaluación especializada completa.

## Construccion del frontend

```powershell
Set-Location 'D:\CAMDIX-ERP\CAMDIX-ERP\frontend'
npm ci
npm test
npm run lint
npm run build
```

Publicar solo `frontend/dist/` en el host estatico. Si el cliente y el API tienen origen distinto, definir `VITE_API_URL` en el momento del build para apuntar a la base API correcta y configurar en el entorno privado del backend `CORS_ALLOWED_ORIGINS` con el origen completo exacto del frontend (esquema, host y puerto si aplica), sin rutas ni comodines. Se pueden separar varios origenes con comas. La politica permite metodos de API comunes y las cabeceras `Accept`, `Authorization`, `Content-Type` y `Origin`; no permite cookies ni credenciales CORS. El wildcard se rechaza al cargar la configuracion. Probar preflight y solicitudes Bearer desde el origen final. La autenticacion SPA mediante cookies no forma parte de la arquitectura aprobada actual.

Ejemplo de valores operativos (sustituir por los origenes reales; no son dominios configurados): `VITE_API_URL=https://api.example.test/api` en el build y `CORS_ALLOWED_ORIGINS=https://erp.example.test` en el backend. Para el proxy local con mismo origen, mantener `VITE_API_URL=/api` y dejar `CORS_ALLOWED_ORIGINS` vacio. No introducir `X-Empresa-Id`; la empresa activa se valida desde el PAT.

Si el host sirve el frontend y el API bajo el mismo origen, enrutar `/api` al backend y los recursos estaticos al build. Aplicar fallback a `index.html` solo para navegacion del cliente; nunca ocultar errores o respuestas del API con ese fallback. Vite `dev` y `preview`, el proxy local y `artisan serve` son herramientas de desarrollo, no servidores de produccion.

## Servir Laravel

- El document root del servidor web debe ser exclusivamente `backend/public`; no exponer el resto del backend, `.env`, `vendor/`, archivos de almacenamiento ni respaldos.
- Terminar HTTPS en el servidor o proxy de confianza y configurar correctamente los proxies confiables antes de aceptar cabeceras reenviadas. No permitir que un cliente suplante esquema, IP o host a traves de `X-Forwarded-*`.
- Mantener `APP_DEBUG=false` y revisar que respuestas 500 no filtren trazas, consultas SQL ni configuracion interna.
- Mantener `/up` como comprobacion de vida del proceso HTTP. `/ready` es una comprobacion generica de disponibilidad: ejecuta una consulta SQL inocua, lee una clave fija de cache (sin escribir), comprueba lectura/escritura del directorio del disco local y, si `QUEUE_CONNECTION=database`, comprueba que exista la tabla configurada de jobs sin leer ni consumir trabajos. Devuelve solamente `{"ready":true}` con 200 o `{"ready":false}` con 503; no publica qué dependencia falló ni detalles de conexión.
- Un 200 de `/ready` confirma esas comprobaciones en el instante de la solicitud, pero no verifica aislamiento multiempresa, que haya un proceso worker vivo, que pueda completar un job ni que un proveedor externo esté disponible. La tabla `jobs` presente no equivale a un worker saludable. Monitorear el proceso worker y las tareas operativas por separado.
- Aplicar permisos de filesystem de minimo privilegio: el usuario PHP necesita escribir solo en `storage/` y `bootstrap/cache/`; el codigo y `public/` deben ser de solo lectura durante el servicio.
- Configurar rotacion, retencion y acceso restringido a logs. Evitar registrar `Authorization`, PAT, contrasenas, datos completos de medios de pago o cargas con informacion personal.
- La limitacion de intentos utiliza el cache de Laravel. En mas de una instancia, configurar un store compartido y verificar que sus tablas/servicio estan disponibles; un cache local por nodo no comparte contadores. La configuracion de cache por defecto del codigo es `database`.
- En el código actual `config/sanctum.php` define `expiration = null` y login/registro no asignan una expiración individual: los PAT empresariales no caducan automáticamente. Antes de aceptar usuarios reales, aprobar duración, rotación, revocación y manejo de sesiones ociosas, y comprobarlo en API/UI; no fijar una duración silenciosamente porque cerraría sesiones actuales. Las rutas de negocio tienen límites específicos de autenticación, pero no throttle general: dimensionar límites por identidad/empresa para rutas costosas y exportaciones.
- Existe el job `ProcesarIntentoSimulacionElectronicaDePrueba`, limitado al flujo sintético CPE y protegido por configuración local/allowlist. `scripts/iniciar-desarrollo.ps1` inicia `queue:listen` para desarrollo local. El worker de producción, su supervisión, política operativa de reintentos, alertas de cola atrasada y consumo real de jobs MariaDB aún necesitan pruebas/operación separadas; `/ready` no los acredita. No habilitar envío fiscal real ni utilizar la cola sintética como transporte de CPE.

## Tokens y controles de acceso

- El frontend y el API deben operar solo bajo HTTPS. Los PAT son secretos de portador: emitirlos por los flujos autorizados, limitar su alcance/duracion segun la politica vigente, no incluirlos en URLs, logs, capturas, tickets ni almacenamiento de build.
- La seleccion empresarial vive en el token. Para cambiar de dispositivo o revocar acceso, tratar cada PAT como una credencial independiente; no aceptar `empresa_id` del cliente como sustituto del middleware `empresa.contexto`.
- Revisar que las rutas empresariales conserven `auth:sanctum` antes de `empresa.contexto`, Policies/`can()` y permisos de Spatie Teams. Las rutas de autenticacion, seleccion de empresa y listado de empresas no requieren contexto activo.
- Mantener los operadores de plataforma separados de usuarios y PAT empresariales. Restringir el acceso al portal de plataforma y revisar sus registros de auditoria.
  - La rotación de la clave de operador se realiza por consola con `plataforma:rotar-clave-administrador`; la clave se solicita sin eco, requiere confirmación y la operación revoca los PAT de ese operador en la misma transacción. El login debe mantener el bloqueo transaccional de la fila del operador al comprobar la clave y emitir el PAT. No incluir la clave ni tokens en argumentos o logs.
  - Si falla la rotación, el comando devuelve un mensaje genérico y registra solo el tipo de excepción; no imprime SQL, bindings, hashes ni credenciales. Verificar el estado de la cuenta antes de reintentar una operación interrumpida.

## Respaldo local y ensayo de restauración

La estación de desarrollo utiliza las herramientas de MariaDB 10.4.32 incluidas en XAMPP: `C:\xampp\mysql\bin\mysql.exe` y `mysqldump.exe`. El preflight automatizado no lee `.env`, no se conecta a MariaDB, no crea respaldos y no ejecuta migraciones.

Para el entorno estrictamente local se permite guardar un dump SQL sin cifrar solo en `D:\CAMDIX-ERP\backups`, después de verificar host, puerto, servidor y esquema, y clasificar los datos con conteos agregados. Esta excepción aplica únicamente si los registros son ficticios y no sensibles. Si hay datos reales, secretos, datos compartidos o dudas sobre la clasificación, no uses almacenamiento sin cifrar: cambia a una base de pruebas independiente autorizada o a almacenamiento cifrado. No apliques esta excepción a staging o producción.

El preflight de clasificación debe ocurrir **antes** de ejecutar `mysqldump`, nunca después. Comprueba por nombre exacto el esquema conectado y realiza consultas agregadas, sin seleccionar valores, para contar `personal_access_tokens`, `sessions` (si existe), usuarios, operadores/cuentas de plataforma y registros con datos personales. Revisa también nombres de tablas que almacenen claves, hashes de credenciales, PAT, sesiones o perfiles. El nombre `demo` no demuestra por sí mismo que el contenido sea ficticio. Cualquier token o su hash, sesión, credencial de plataforma, dato personal real o duda impide crear un dump sin cifrar, aunque el resto de filas sean fixtures. Si hace falta respaldo en ese caso, usa cifrado aprobado antes de escribir el archivo y verifica el descifrado en memoria/entorno restringido mediante checksum; de lo contrario usa una base vacía de pruebas autorizada y datos sintéticos sin copiar credenciales. No selecciones ni imprimas contenido de esas tablas para clasificar.

El esquema de restauración hereda la clasificación del dump: también puede contener hashes PAT, sesiones y PII. No lo uses para E2E ni lo compartas hasta confirmar que su origen era seguro. Consérvalo; no lo limpies ni lo elimines salvo autorización explícita con nombre exacto. No uses `DROP DATABASE` sobre ningún otro esquema.

Usa `mysqldump` con `--single-transaction` para las tablas InnoDB, crea un nombre único sin sobrescribir respaldos previos y valida tamaño y SHA-256. Si la clasificación no demuestra que todo es ficticio/no sensible, cifra el artefacto antes de escribirlo usando DPAPI `CurrentUser` u otro mecanismo local aprobado; nunca escribas un dump claro temporal. Comprueba integridad mediante descifrado en memoria y checksum. Para comprobar restauración, confirma que un esquema local de verificación con nombre único no existe, créalo como destino aislado y restaura desde memoria o un canal restringido, sin dejar dump claro en disco. Contrasta de solo lectura tablas y conteos esperados. Conserva el esquema de restauración; no lo limpies ni lo reutilices como base del producto. Nunca restaures sobre `camdix_erp`, una base compartida o producción.

Antes de aplicar DDL en desarrollo local, revisa `migrate:status`, la conexión exacta y `migrate --pretend`. Con respaldo y restauración verificados, aplica únicamente la migración aditiva pendiente y vuelve a verificar el estado, el esquema y las pruebas. No ejecutes `migrate:fresh`, `migrate:refresh`, `db:wipe` ni limpiezas automáticas sobre la base existente.

En producción se mantienen los requisitos estrictos: almacenamiento cifrado aprobado, acceso restringido, retención y RPO/RTO definidos, restauración ensayada en un entorno aislado y autorización específica antes de migrar. El respaldo local sin cifrar descrito arriba no es aceptable para producción.

### Evidencia local de las 15 migraciones — 2026-12-24

`camdix_erp` estaba en 97 Ran / 15 Pending. Se generó el respaldo cifrado DPAPI `D:\CAMDIX-ERP\backups\camdix_erp_pre_15_migrations_20261225_013927_187.sql.dpapi` (SHA-256 `C49DEFEC43FBF722A46A51DE95E9599184DAB7852013B4599D3942A1F5A2927E`) y se verificó una restauración separada con conteos coincidentes. Las 15 migraciones aditivas autorizadas se aplicaron en `camdix_erp`; Artisan confirmó 112 Ran / 0 Pending y 154 tablas. Las migraciones nuevas que aparezcan después de esa verificación requieren revisión independiente; no se consideran parte de ese lote.

## Persistencia, recuperacion y releases

- Establecer respaldos cifrados, acceso restringido, retencion y objetivos RPO/RTO aprobados por el responsable. Verificar integridad y ensayar restauracion en un entorno aislado; nunca ensayar sobre el esquema de desarrollo o produccion.
- Considerar documentos financieros, movimientos, kardex y reversiones como registros auditables: las correcciones se realizan con operaciones compensatorias previstas por el dominio, no mediante borrado manual.
- Desplegar codigo y frontend como releases identificables con posibilidad de volver a la version anterior. Antes de migrar, comprobar compatibilidad hacia atras del codigo y esquema; un rollback de codigo no revierte automaticamente datos o migraciones.
- Supervisar errores HTTP, latencia, uso de conexiones, espacio, fallos de backup y operaciones financieras rechazadas. Alertar sin adjuntar payloads sensibles.
- Al cerrar un release, registrar revision, migraciones realmente aplicadas, resultados de salud y pruebas de humo. No marcar una etapa como productiva hasta verificarla en el entorno destino.

## Aprobacion previa a produccion

Este repositorio no define proveedor, dominios, politica de retencion, RPO/RTO, escala, cache compartido ni procedimiento de llaves para el entorno productivo. El responsable de operacion debe completar esas decisiones y validar TLS/CORS, restauracion, monitoreo, rotacion de PAT, concurrencia MariaDB/InnoDB y accesibilidad del frontend antes de aceptar datos reales.

## Auditoria de dependencias

Desde PowerShell, ejecutar `./scripts/auditar-dependencias.ps1` antes de un release. Comprueba `backend/composer.lock`, `backend/package-lock.json` y `frontend/package-lock.json` contra los avisos en linea, incluidas dependencias de desarrollo de NPM. Requiere red y PHP 8.3 en `D:\tools\php83\php.exe`; el script ejecuta directamente el PHAR de Composer con ese PHP y no depende del PHP seleccionado por el lanzador `.bat`. La auditoria no instala ni actualiza paquetes y no modifica los lockfiles. Revisar cada aviso antes de decidir una actualizacion; no ejecutar automaticamente `composer update` ni `npm audit fix`.

## Auditoria del bundle de frontend

Despues de `npm run build`, `./scripts/auditar-bundle-frontend.ps1` verifica que `frontend/dist/index.html` apunte a assets existentes y que el bundle no contenga nombres de archivos de entorno/credenciales/base local ni ciertos patrones conocidos de claves privadas, PAT, claves cloud o asignaciones secretas. Solo lee `frontend/dist` y no imprime coincidencias. Es una defensa especifica, no una prueba exhaustiva de ausencia de secretos. `./scripts/verificar-calidad.ps1` la ejecuta automaticamente despues del build.

## Integracion continua de GitHub

`.github/workflows/ci.yml` se ejecuta en push y pull request hacia `main`, y permite ejecución manual. El job backend instala desde `composer.lock`, valida Composer, audita dependencias, ejecuta Pint y PHPUnit con SQLite en memoria. El job frontend usa Node 24 y audita NPM tanto en `backend/package-lock.json` como en `frontend/package-lock.json`; instala las dependencias frontend y ejecuta pruebas unitarias, smoke Playwright con Chromium, ESLint, build y auditoría del bundle. No usa MariaDB, secretos ni migraciones. Las acciones externas están fijadas a SHA inmutables y el permiso de `GITHUB_TOKEN` se limita a lectura.

La revisión local no confirma que GitHub haya ejecutado el workflow: hace falta que el cambio exista en una rama o pull request remotos. Antes de un release, comprobar el resultado remoto del commit correspondiente además del preflight local; mantener separadas las pruebas de concurrencia MariaDB/InnoDB.

## Cabeceras HTTP

El backend agrega cabeceras `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy` restrictiva y `Permissions-Policy` de funciones no utilizadas en todas las respuestas web/API, incluyendo preflight CORS. `CabecerasSeguridadTest` comprueba esos tres recorridos. No se configura HSTS ni CSP desde la aplicación: HSTS depende de HTTPS/proxies confiables del host y CSP debe ajustarse y verificarse con los origenes reales del frontend.

## Cierre técnico local del MVP — 2026-12-16

Las migraciones locales de `camdix_erp`, la instancia demostrativa y el esquema dedicado de concurrencia incluyen suscripciones SaaS, reembolsos y reversión de aplicaciones. En cada cambio de destino comprueba `migrate:status`; el script de inicio no migra. La migración de reversiones aplicada es `2026_12_16_130000_create_reversiones_aplicaciones_financieras_table.php`.

Los reembolsos pueden devolver importes aplicados y no aplicados, reabren cuotas mediante registros compensatorios inmutables y no afectan inventario. La idempotencia y los límites se serializan con bloqueos InnoDB. Los planes conservan configuración de usuarios, sucursales, almacenes, productos, documentos mensuales y módulos; el backend impide exceder los límites al crear capacidad/documentos y conserva los registros al reducir un plan. No existe pasarela de pagos. El vencimiento conserva lectura/exportación autorizadas y bloquea escritura en backend.

La instancia demostrativa independiente está en `camdix_erp_demo_20261216_d4388109`. Su empresa principal y sus documentos son ficticios. Los E2E reales ejecutados en esta base crearon empresas sintéticas separadas; una quedó suspendida por la prueba del portal. No se borraron sus fixtures. Las credenciales temporales de administrador y plataforma están cifradas con DPAPI bajo `%LOCALAPPDATA%\CAMDIX-ERP\demo`, fuera del repositorio. Para mostrarlas únicamente en la consola del usuario Windows actual: `.\scripts\preparar-demo.ps1 -MostrarCredenciales`.

Desde PowerShell en `D:\CAMDIX-ERP\CAMDIX-ERP`:

```powershell
.\iniciar-camdix.ps1 -CheckOnly -BaseDatos 'camdix_erp_demo_20261216_d4388109'
.\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'
```

React: `http://127.0.0.1:5173`; Laravel/API: `http://127.0.0.1:8000`; salud: `http://127.0.0.1:8000/up`; portal de plataforma: `http://127.0.0.1:5173/plataforma`. Detén ambos procesos con Ctrl+C en la ventana de inicio. El script comprueba PHP 8.3.37, Node, MariaDB local XAMPP y el nombre de base, y no revela credenciales ni ejecuta migraciones.

El esquema de concurrencia `camdix_erp_concurrency_test_20261207_102010` conserva fixtures ficticios. Antes de aplicar allí la migración de reversiones se generó el dump `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_reversion_aplicaciones_20261216_140251.sql` (2.168.919 bytes, SHA-256 `571FD085F04F9DF13C7F566D62AA4F2B562E440E7EFB922C55C00AC6B93EFA91`); se restauró en un esquema nuevo y los conteos de control coincidieron. Se aplicó únicamente la migración aditiva pendiente en el esquema de pruebas. Los respaldos y esquemas de verificación se conservan fuera del repositorio.

No se eliminaron esquemas, incluidos el esquema vacío literal `$restoredatabase` y los esquemas de verificación. La emisión fiscal real permanece deshabilitada hasta validar los artefactos oficiales vigentes de SUNAT. Falta la aceptación manual con teclado/lector de pantalla; las automatizaciones no la sustituyen. El MVP está cerrado técnicamente en local, pero no se declara aceptado manualmente ni preparado para producción: hacen falta controles productivos aprobados, TLS/domino, secretos, restauración cifrada, monitoreo y verificación oficial fiscal.

## Candidata técnica local

La versión candidata histórica local se identifica como `v0.1.0-rc.1`; sus commits permanecen únicamente en este repositorio y no se publicaron. La aceptación manual con teclado/lector de pantalla sigue pendiente. Esta etiqueta no declara aceptación del usuario, preparación productiva ni habilitación fiscal.

## Estado local verificado — 2026-12-25

- `camdix_erp` se comprobó en MariaDB 10.4.32. `migrate:status` final: 115 Ran / 0 Pending. La migración `2026_12_25_030000_add_auditoria_cancelacion_a_comprobantes_borrador.php` se revisó con `migrate --pretend` y se aplicó solo por ruta después de respaldo/restauración.
- El respaldo de ese cambio se cifró antes de persistirlo con DPAPI `CurrentUser`: `D:\CAMDIX-ERP\backups\camdix_erp_pre_cancelacion_contable_20261225_100227_3f20deb9.sql.dpapi`. SHA-256 del artefacto cifrado: `B08293CE1649BC2AA6B6FDE5DEC9CEC042198C5E306F8CD8D689B7E67101483D`. El hash SQL tras descifrar solo en memoria coincidió en el roundtrip. La restauración de lectura se verificó en `camdix_restoreverify_precancel_20261225_100227_3f20deb9`; conteos por tabla coincidieron para 159 tablas. No se dejó dump SQL descifrado en disco.
- La clasificación previa usó solo conteos: `users`, PAT, membresías, empresas, operadores de plataforma, sesiones y tokens de recuperación estaban en cero. No se leyó el contenido de la caché; por esa incertidumbre se mantuvo el respaldo cifrado. El esquema restaurado queda conservado y no se usa para E2E.
- La E2E real se ejecuta aparte en `camdix_restoreverify_cierre_20261224_190922_2`, nunca sobre la base principal ni el esquema de restauración del respaldo. SQLite y las pruebas de navegador mock no sustituyen dos conexiones MariaDB/InnoDB en concurrencia.

## Migración nueva de anulación de factura proveedor — 2026-12-25

- `migrate:status` comprobó `camdix_erp`: 115 Ran / 2 Pending. Las migraciones exactas son `2026_12_25_040000_create_anulaciones_facturas_proveedor_table.php` y `2026_12_25_050000_grant_borrador_cancellation_permissions.php`, ambas posteriores al respaldo documentado arriba. No se ejecutaron en la base principal porque cada migración nueva requiere su preflight, clasificación y respaldo restaurable independientes.
- `migrate --pretend` y la aplicación real de ambas se verificaron únicamente en `camdix_restoreverify_cierre_20261224_190922_2`, esquema local aislado ya existente. Allí el esquema reporta 117 Ran / 0 Pending; la tabla conserva sus FKs/indexes y los grants son idempotentes.
- No cambiar el esquema principal ni reusar el respaldo anterior como supuesto de cobertura. Las migraciones nuevas requieren revisar conteos/clasificación de datos sensibles, generar artefacto protegido con DPAPI si algo es sensible o incierto, cotejar hash/restore y luego aplicarlas por ruta solamente después de confirmar destino.

## Replay versionado de inventario en MariaDB local — 2026-12-26

- Estado actual de `camdix_erp`: **119 Ran / 0 Pending**. Solo se aplicaron las dos migraciones del replay por sus rutas exactas después de `migrate --pretend` y el respaldo/restauración comprobados. `fecha_efectiva` quedó `DATETIME NULL`, y se validaron las tablas, índices, nueve claves foráneas y permisos.
- El preflight usó conteos agregados sin mostrar valores personales: 161 tablas, 210 filas; usuarios, tokens, recuperaciones, empresas, membresías, operadores y sesiones vacíos. El contenido de una fila de caché no se inspeccionó; por eso el respaldo se cifró con DPAPI CurrentUser.
- Artefacto: `D:\CAMDIX-ERP\backups\camdix_erp_pre_replay_20261226_214113_0ce398b2.sql.dpapi`, SHA-256 cifrado `a2118f6d651e709a30030ca90c3db74db122e631e1f16b653d100e7a1d5a5f97`. El hash del SQL tras descifrar en memoria coincidió. Se restauró en el esquema nuevo `camdix_restoreverify_replay_20261226_0ce398b2` y coincidieron los conteos de 161 tablas (210 filas total). El respaldo y el esquema se conservan; el dump descifrado nunca se escribió a disco.
- No usar `camdix_erp` para E2E con fixtures persistentes. Las integraciones de navegador que crean datos deben seguir usando un esquema aislado existente y verificado.
- La demo independiente `camdix_erp_demo_20261216_d4388109` quedó en 119 Ran / 0 Pending tras aplicar sus 36 migraciones pendientes. Su respaldo DPAPI y restauración de 125 tablas/7,881 filas están registrados en MATRIZ_COBERTURA_FUNCIONAL.md; no ejecutar `migrate:fresh` ni volver a sembrar para actualizarla.

## Candidata técnica local — v0.1.0-rc.2

La etiqueta es local y no se publicó. Los checks automatizados y estados de migración usados como evidencia constan en `PROGRESO.md` y `MATRIZ_COBERTURA_FUNCIONAL.md`. Los 21 casos Playwright optativos omitidos no se cuentan como aprobados; las E2E de replay/historial y la carrera InnoDB sí se ejecutaron separadamente. Queda pendiente aceptación manual, revisión con lector de pantalla, aprobaciones profesionales/tributarias, servicios externos e infraestructura productiva. La emisión fiscal y el posting definitivo permanecen apagados.

## Inicio local de la demo RC3 y buzón de prueba — 2026-12-27

Las migraciones verificadas están aplicadas en `camdix_erp`, `camdix_erp_demo_20261216_d4388109` y el esquema aislado E2E: **123 Ran / 0 Pending** en cada uno. Este inicio usa solo la demo ficticia. No omitir `-BaseDatos` porque el script, por seguridad, inicia en `camdix_erp` por defecto.

En una primera consola PowerShell, inicia el buzón local (sin Docker):

```powershell
Set-Location D:\CAMDIX-ERP\CAMDIX-ERP
.\scripts\correo-pruebas.ps1 -Modo Nativo
```

En otra consola, configura flags solo para este proceso y arranca servicios:

```powershell
Set-Location D:\CAMDIX-ERP\CAMDIX-ERP
$env:MAIL_MAILER = 'smtp'
$env:MAIL_HOST = '127.0.0.1'
$env:MAIL_PORT = '1025'
$env:MAIL_USERNAME = ''
$env:MAIL_PASSWORD = ''
$env:CAMDIX_CPE_PRUEBA_HABILITADA = 'true'
$env:CAMDIX_CPE_PRUEBA_EMPRESAS_PERMITIDAS = '1'
$env:SAAS_SIMULADOR_HABILITADO = 'true'
$env:SAAS_SIMULADOR_EMPRESAS_PERMITIDAS = '1'
$bytes = New-Object byte[] 32
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
try {
    $rng.GetBytes($bytes)
    $env:SAAS_SIMULADOR_CLAVE = -join ($bytes | ForEach-Object { $_.ToString('x2') })
    .\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'
} finally {
    Remove-Item Env:SAAS_SIMULADOR_CLAVE -ErrorAction SilentlyContinue
    $rng.Dispose()
    [Array]::Clear($bytes, 0, $bytes.Length)
}
```

El script comprueba PHP 8.3.37, MariaDB 10.4.32 de XAMPP, el esquema indicado y los puertos. No ejecuta migraciones ni escribe `.env`. Accesos: React `http://127.0.0.1:5173`, API `http://127.0.0.1:8000`, salud `http://127.0.0.1:8000/ready`, buzón `http://127.0.0.1:8025`, portal de plataforma `http://127.0.0.1:5173/plataforma`. El worker de cola se inicia con el conjunto local de servicios.

La CPE de prueba y el simulador SaaS quedan permitidos solo para empresa ID 1 en esa consola; la clave SaaS se genera aleatoria al iniciar y no se escribe en archivos. No hay conexión SUNAT/OSE, CDR fiscal ni cobro. Para detener Laravel/React/cola, usar Ctrl+C en la consola del lanzador; luego detener solo Mailpit administrado por el script con `.\scripts\correo-pruebas.ps1 -Modo Nativo -Detener` en PowerShell. El buzón solo acepta destinatarios `@example.invalid` o `@camdix.test` y escucha exclusivamente en loopback.

Para ejecutar el preflight sin iniciar nada:

```powershell
.\iniciar-camdix.ps1 -CheckOnly -BaseDatos 'camdix_erp_demo_20261216_d4388109'
```

No correr E2E con escrituras contra la demo de aceptación; continuar usando el esquema E2E aislado. Las credenciales temporales permanecen fuera de Git y protegidas para el usuario Windows local.

## Certificados CA para BCRPData en PHP Windows

PHP cURL usa OpenSSL y no necesariamente el almacén de certificados de Windows. Si BCRPData falla con un error de certificado, configurar `curl.cainfo` y `openssl.cafile` en el `php.ini` de PHP 8.3 con un bundle CA aprobado por el entorno y reiniciar Laravel, el scheduler y los workers. En esta estación el bundle local se deriva del almacén de raíces confiables de Windows; permanece fuera del repositorio. No desactivar la verificación TLS ni usar `verify=false`.

La sincronización diaria se ejecuta con `schedule:work` a las 06:15, hora de Lima. En una fecha que BCRPData no publica, la pantalla debe identificarla como sin publicación y mostrar aparte la fecha real de la publicación anterior cuando exista. Para usar la demo local, iniciar explícitamente con `.\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'`; el inicio predeterminado sigue apuntando a `camdix_erp` y no se migró en esta etapa.
