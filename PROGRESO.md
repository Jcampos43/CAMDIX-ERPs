# Progreso de CAMDIX ERP

## Categorías iniciales de productos y servicios — 2026-12-31

- Al abrir la gestión de categorías o el selector de categoría en productos, la API crea una sola vez cinco opciones editables por empresa: Mercadería, Materias primas, Insumos, Productos terminados y Servicios.
- `empresa_configuraciones` guarda la versión de aprovisionamiento. Las categorías existentes no se pisan; las modificaciones y eliminaciones manuales no se revierten en consultas posteriores. La operación está aislada por empresa y no requiere migración.
- Estas categorías son sugerencias operativas de CAMDIX, no una clasificación oficial de SUNAT. Prueba dirigida `CatalogoProductosApiTest`: **16/16, 194 aserciones**, incluida idempotencia, personalización y aislamiento. Pint y `git diff --check` aprobados.

## Rediseño transversal de interfaz y UX — 2026-12-31

- Se aplico un sistema visual empresarial compartido y compacto, con superficies claras y acento naranja coherente entre Inicio y el espacio de trabajo. Se normalizaron ancho/padding de contenido, tablas, filtros, columnas y altura de modales; la cotizacion distingue cabecera de lineas, deja cantidades vacias y presenta precio y totales sin cambiar la autoridad de calculo del backend.
- Se ajustaron formularios de tesoreria, inventario, fabricacion, importaciones, activos fijos y contabilidad preliminar. Los selectores de catalogos remotos siguen usando el componente buscable; las listas comunes conservan preferencias de pagina y columnas por usuario/empresa y cabeceras accesibles de ordenamiento.
- Evidencia Playwright: **18 capturas antes y 220 despues** en `D:\CAMDIX-ERP\ui-evidence\antes` y `D:\CAMDIX-ERP\ui-evidence\despues`. Incluye rutas empresariales, modal de cotizacion, modal de producto y dashboard a 1366x768, 1920x1080, 2560x1440 y 375x812. Las respuestas son ficticias y validan presentacion/desbordamiento, no integracion ni cifras.
- Frontend: **26/26** pruebas unitarias; ESLint **0 errores / 11 avisos** por directivas `eslint-disable` obsoletas en `App.jsx`; build Vite aprobado. Playwright completo: **265 aprobadas / 25 omitidas** (integraciones optativas no configuradas); prueba adicional del dashboard agrupado: **1/1**. La primera corrida dirigida del dashboard expiro bajo carga simultanea de PHPUnit y paso al repetirla sin esa carga.
- PHPUnit completo con PHP 8.3.37 y `memory_limit=2G`: **755/755, 9,462 aserciones** mediante `vendor/bin/phpunit`. El wrapper `php artisan test` terminó prematuramente dentro de la clase de importaciones; esa clase pasó aislada (**27/27, 365 aserciones**) y la corrida PHPUnit directa pasó completa. No se detectaron fallos de aserción.
- No se alteraron permisos ni reglas comerciales. El dashboard agrupa los indicadores secundarios en una grilla responsiva de tres columnas en escritorio mediano, cuatro desde 1600 px y una en móvil; los mini-gráficos solo usan respuestas reales de la API. Capturas con respuestas ficticias sirven para la presentación, no para verificar cifras ni integración. Posting contable oficial y emisión fiscal siguen bloqueados. Pendiente: lector de pantalla/aceptación manual de Jorge.

## Diagnóstico de pendientes para completar la programación — 2026-12-26

- Se creó `PENDIENTES_PARA_100.md` con la cobertura por módulo, bloqueos concretos, categorías A–F, decisiones necesarias, ejemplos sintéticos, componentes existentes/propuestos, esfuerzo condicionado y criterios de aceptación.
- La matriz vigente no contiene una brecha de categoría A con un contrato independiente de reglas funcionales, contables o tributarias. No se implementó código nuevo ni se inventó una regla; el porcentaje de programación de los módulos parciales no equivale a una tarea habilitada.
- La evidencia E2E vigente es 20 casos en 19 specs opt-in sobre MariaDB aislada y el E2E de recálculo 1/1 ejecutado aparte; el smoke habitual omite 21 casos opt-in porque no levanta esos servicios. El lote histórico no conserva una salida individual por spec, limitación señalada en el informe.
- Se intentó una nueva corrida dirigida contra el esquema aislado verificado, pero la revisión automática rechazó el lanzamiento de los servidores locales/Playwright antes de ejecutar procesos y sin proporcionar motivo adicional. No se buscó un mecanismo alterno ni se hizo ninguna escritura en MariaDB; no se presenta como una nueva corrida.
- `main` y `v0.1.0-rc.2` permanecen intactos. Siguen separados los pendientes profesionales, normativos, de proveedor/infraestructura y aceptación manual; posting y emisión fiscal continúan bloqueados.

## Continuación de cobertura funcional — 2026-12-25

- Importaciones: se agregó documentación privada asociada al expediente, con descarga autorizada y restringida; conserva hashes/rutas fuera de las respuestas, límite de archivo, deduplicación y aislamiento empresa/expediente. La tabla `documentos_seguimientos_importacion` quedó aplicada tanto en MariaDB aislada como en la base local.
- Contabilidad preliminar: se añadió historial append-only e idempotente de reaperturas de período; los vouchers en borrador ahora se pueden editar y cancelar con motivo, permiso específico, evento inmutable y protección de concurrencia por fila de empresa. Los comprobantes cancelados salen de la balanza preliminar; el historial y sus líneas se conservan. No se publica ningún asiento.
- Tesorería: se añadió una regresión para anticipos de proveedor que comprueba que no crean CxP antes de la factura y que su aplicación parcial posterior se conserva idempotentemente.
- Migración nueva de cancelación: aplicada individualmente en MariaDB 10.4.32. La tabla de auditoría es InnoDB y conserva FKs/índices únicos; la migración contempla `migrate --pretend` sin asumir el ID de un insert simulado.
- Antes de aplicar esa migración, `camdix_erp` se clasificó con conteos agregados: users, PAT, empresas, membresías, cuentas de plataforma, sesiones y tokens de recuperación quedaron en 0; se mantuvo cifrado porque el contenido de caché no se inspecciona. Respaldo DPAPI CurrentUser: `D:\CAMDIX-ERP\backups\camdix_erp_pre_cancelacion_contable_20261225_100227_3f20deb9.sql.dpapi`, SHA-256 del artefacto `B08293CE1649BC2AA6B6FDE5DEC9CEC042198C5E306F8CD8D689B7E67101483D`. El roundtrip en memoria y la restauración de conteos de las 159 tablas coincidieron en `camdix_restoreverify_precancel_20261225_100227_3f20deb9`; se conserva fuera del repositorio.
- Estado MariaDB principal después de la migración: **115 Ran / 0 Pending**. La base principal no se usó para E2E.
- PHPUnit completo: **655/655, 8.395 aserciones**. `ContabilidadPreliminarApiTest` dirigido: **29/29, 452 aserciones**. Frontend unitario: **26/26**; ESLint, Vite build, Pint y `git diff --check` pasaron.
- E2E real: la corrida serial consolidada de 19 escenarios en el esquema aislado restaurado estaba en curso; al último registro habían aprobado 12/19, incluidas reapertura/cancelación concurrentes. La E2E contable dirigida pasó **1/1** contra dos procesos Laravel y MariaDB/InnoDB. Actualizar esta línea al terminar la corrida completa.
- Queda separado: aceptación manual, lector de pantalla, proveedor/buzón de correo de prueba, aprobación contable, validación oficial SUNAT y preparación productiva. La programación funcional no se declara al 100%.

## Cierre de migraciones locales e integración continua — 2026-12-24

- Se verificó `camdix_erp` como MariaDB 10.4.32. Antes de migrar, el origen tenía 97 migraciones aplicadas y 15 pendientes. Los conteos agregados no mostraron usuarios, PAT, empresas, membresías ni datos comerciales; una fila de caché no se clasificó leyendo su contenido, así que el respaldo se cifró.
- Respaldo completo con cifrado DPAPI CurrentUser fuera del repositorio: `D:\CAMDIX-ERP\backups\camdix_erp_pre_15_migrations_20261225_013927_187.sql.dpapi` (303.374 bytes; SHA-256 `C49DEFEC43FBF722A46A51DE95E9599184DAB7852013B4599D3942A1F5A2927E`). Se verificó el roundtrip y restauración en `camdix_restoreverify_pre15_20261225_013927`; conteos de control coincidieron en las 145 tablas. El dump descifrado no se guardó en disco.
- Se ejecutaron las 15 migraciones aditivas autorizadas en la base local principal. `migrate:status`: **112 Ran / 0 Pending**; tablas: **154**. No se usó rollback ni comando destructivo. La caché mantuvo el mismo conteo de filas y su contenido no se inspeccionó.
- Nueva regresión de anticipos a proveedor: el pago no aplicado no crea CxP antes de factura y puede aplicarse parcialmente/idempotentemente después. `TesoreriaOperacionesApiTest` pasó **35/35, 760 aserciones**. Suite backend después del test: **643/643, 8.208 aserciones**.
- Importaciones: se agregó gestión de documentos privados generales del expediente, con categorías operativas, hash SHA-256, validación tenant, UI y Feature tests **27/27, 365 aserciones**. Migración nueva `2026_12_24_235600_create_documentos_seguimientos_importacion_table.php` aún no se ejecutó. E2E mock de importaciones y ESLint/Pint del bloque pasaron; se verificará E2E real en MariaDB aislada tras revisar/aplicar esa migración solo en el destino aislado.
- Brechas identificadas sin inventar reglas: Comercial no tiene una brecha interna adicional segura; emisión fiscal depende de verificación oficial. Almacenes necesita especificación para movimientos retroactivos y su recálculo de costo promedio. Contabilidad puede incorporar reapertura auditada de períodos preliminares sin posting; agente especializado lo está implementando.
- La corrida de 19 E2E reales está en curso sobre `camdix_restoreverify_cierre_20261224_190922_2`, con caché nula solo en los procesos locales de integración para no compartir el limitador entre fixtures sintéticos. Una primera corrida evidenció 429 por rate limit y un error de persistencia de artefactos Playwright; se detuvo para ajustar el harness. No se registrará como aprobada hasta obtener salida final completa.
- No se tocó `v0.1.0-rc.1`, no se hizo push ni commit en este bloque. Las actualizaciones de matriz/plan registran los pendientes reales. Posting definitivo, recepción/capitalización valorizada y emisión fiscal permanecen bloqueados; la aceptación manual y producción están pendientes.

## Límites de documentos SaaS y horario de verano — 2026-12-18

- Se corrigió el corte de `documentos_mensuales`: inicio y fin exclusivo del mes se calculan en la zona horaria de la empresa y luego se convierten a UTC. Antes, sumar un mes al instante UTC podía adelantar o atrasar el límite una hora alrededor de DST.
- El contador ahora obtiene las tablas solo desde el esquema de la conexión activa y omite tablas todavía no migradas. La primera integración MariaDB encontró que una enumeración sin esquema consultaba nombres de otras bases; eso daba un falso positivo para `ordenes_produccion` y rompía la creación de documentos en un esquema aislado con migraciones pendientes.
- Se añadieron pruebas para ambas transiciones de `America/New_York` y para esquemas parciales. Pruebas dirigidas: **3/3**. Suite backend completa con PHP 8.3.37: **458 pruebas / 5.668 aserciones**.
- Laravel Pint pasó en los archivos PHP del cambio y `git diff --check` no detectó errores. No hubo migraciones ni escrituras en MariaDB.
- No requiere migración ni altera datos. La estimación de producto no se modifica por esta corrección.
- Próximo: continuar la auditoría operativa de fabricación e inventario, manteniendo bloqueado el costeo/WIP que necesita criterio contable especializado.

## Concurrencia InnoDB de límites SaaS — 2026-12-18

- Se amplió `tests/Support/mariadb_concurrencia_limites_saas.php` para probar límites de membresías y `documentos_mensuales` mediante el middleware real, con dos procesos y conexiones independientes en `camdix_erp_concurrency_test_20261207_102010`. El preflight confirmó MariaDB 10.4.32, las tablas requeridas e InnoDB.
- En ambas carreras, una operación se aceptó y la competidora recibió 409; el conteo final quedó exactamente en el límite. También se comprobó aislamiento entre empresas y que la suscripción vencida rechaza escrituras con 403.
- Los ensayos conservaron sus fixtures ficticios, incluidos los registros de las ejecuciones de diagnóstico; no hubo limpieza ni restauración. No se ejecutaron migraciones ni se tocó `camdix_erp` o la demo.
- La validación se hizo en un esquema sintético ya existente. PHPUnit/SQLite sigue cubriendo reglas, pero la evidencia de concurrencia proviene de InnoDB.

## Verificacion final de traslados en transito - 2026-12-17

- Cierre de pruebas: las 7 E2E reales React-Laravel-MariaDB de este bloque pasaron. En la primera corrida, solo fallo una expectativa de valoracion: el E2E sembraba costo unitario 4.25 y esperaba 8.00 para 2 unidades. Se corrigio a 8.50, consistente con el costo de origen, y la prueba repetida paso. Los otros seis escenarios tambien pasaron.
- Playwright regular: 189 pasaron y 8 integraciones opcionales se omitieron por requerir MariaDB/credenciales externas; las integraciones reales aisladas de este bloque se ejecutaron aparte. ESLint, Vite build, unitarias frontend (26/26), PHPUnit (446/446, 5,514 aserciones), Pint y `git diff --check` pasan.
- La prueba real uso `camdix_erp_pruebas_traslados_20261217`, MariaDB 10.4.32 y PHP 8.3.37. Las migraciones de traslados estan aplicadas solo en ese esquema. El servidor temporal del puerto 8015 se detuvo. No se migraron `camdix_erp`, demo ni restauraciones. La concurrencia InnoDB independiente de recepcion parcial habia pasado previamente.
- Bloque guardado en el commit local `da50ca4` (`feat(inventario): registrar traslados con recepcion en transito`); rama `feature/umbrales-inventario` limpia al cerrar el bloque y etiqueta `v0.1.0-rc.1` intacta. No se encontro credenciales ni respaldos versionables; `.env` reales siguen ignorados. El escaner especializado no esta instalado y el chequeo local redactado no encontro coincidencias.
- Siguiente frente activo: catalogo de formulas versionadas de fabricacion y, despues, ordenes/eventos de consumo y produccion integrados con InventarioService. No generar asientos ni capitalizar trabajo en proceso sin validacion contable especializada.

Ultima verificacion: 2026-12-17

## Traslados en tránsito, reporte y protecciones de integridad — 2026-12-17

- Se implementó envío separado de recepción para transferencias, sin cambiar el traslado inmediato. La recepción puede ser parcial o completa, es idempotente, conserva lote/serie/costo del envío y deja auditoría inmutable. La empresa activa es la única fuente de ámbito.
- Se corrigieron cuatro riesgos hallados en la auditoría: impedir cambios incompatibles de producto con traslados pendientes; impedir dar de baja lotes con cantidad pendiente; bloquear recepción si existe conteo pendiente en el almacén destino; y presentar el saldo en tránsito en reporte/API y React sin mezclarlo con stock físico.
- Migraciones `2026_12_17_160000_expand_inventario_quantity_precision` y `2026_12_17_161000_create_traslados_inventario_tables` están `Ran` solo en `camdix_erp_pruebas_traslados_20261217`. Este esquema tiene fixtures ficticios. Respaldo pre-migración fuera de Git: `D:\CAMDIX-ERP\backups\camdix_erp_pruebas_traslados_20261217_before_transit_migration_20261217_170215.sql` (225.765 bytes; SHA-256 `C9DE357CA44CA573B9389B01B4D4F202165894FDC3447DF632F4FCF8FD95FAE2`). Su restauración independiente `camdix_erp_restauracion_verificacion_20261217` conserva 113 tablas, 68 migraciones y cero usuarios/empresas. No se migraron ni modificaron `camdix_erp`, la demo u otros esquemas históricos.
- Concurrencia real MariaDB 10.4.32/InnoDB: recepciones parciales simultáneas con dos procesos/conexiones; una confirma, la excedente recibe conflicto; el reintento idempotente devuelve la recepción existente. Fixtures conservados.
- Verificación: suite completa PHPUnit con PHP 8.3.37 **446/446, 5.514 aserciones**; pruebas dirigidas `TrasladosEnTransitoTest` + `ReportesApiTest` **31/31, 473 aserciones**; Playwright del panel de reportes **1/1**; frontend unitarias **26/26**; build Vite aprobado. La corrida completa de Playwright está en curso; lint tuvo una colisión transitoria con el directorio de resultados que crea Playwright y se repetirá al terminar.
- Estimación: ERP **75%**, MVP navegable **98%**. La cifra refleja cobertura funcional aproximada; no es aceptación manual ni preparación productiva. Siguiente tarea concreta después del cierre: iniciar fabricación operativa con fórmulas versionadas, manteniendo bloqueados los asientos y capitalización de WIP hasta revisión contable.

Última actualización: 2026-12-17

## Reservas físicas verificadas con MariaDB/InnoDB aislado — 2026-12-17

- Se verificó MariaDB 10.4.32 y `camdix_erp_concurrency_test_20261207_102010`. El esquema ficticio tenía 110 tablas, 240 usuarios, 232 empresas, 13 lotes y 2 reservas; esos conteos fueron comparados con una restauración aislada antes del DDL. Respaldo fuera del repositorio: `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_reservas_trazables_20261217_155808.sql` (3.011.068 bytes; SHA-256 `EE53474A1EE479A61E94BC9A228A35F5911E5BF4E259E84956EB22171B79219C`). Restauración conservada: `camdix_reserva_restore_20261217_155808` (110 tablas, migraciones previas intactas).
- Se aplicó únicamente `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php` en el esquema de concurrencia. Aparece `Ran` allí; permanece `Pending` en `camdix_erp`, la demo `camdix_erp_demo_20261216_d4388109` y la restauración previa al DDL. No se ejecutó migración en `camdix_erp`. La clasificación agregada de usuarios de la demo encontró una cuenta con dominio no reservado para fixtures; se omitieron respaldo sin cifrar y migración por la regla de datos ficticios.
- `backend/tests/Support/mariadb_concurrencia_reservas.php --preflight` y `--run` pasaron con PHP 8.3.37, dos procesos/conexiones MariaDB independientes y tablas InnoDB. Se serializaron: dos reservas que excedían disponibilidad, reserva contra salida física y asignación concurrente del mismo lote FEFO; cada carrera aceptó una operación y rechazó la competidora, conservando cantidades físicas y asignación única. Los fixtures sintéticos se conservaron.
- E2E React–Laravel–MariaDB `laravel-reservas-integration.spec.js` pasó **1/1** en el puerto aislado 8012. Verificó selección FEFO, identidad de lote persistida, despacho parcial de 2 unidades, 8 físicas, 1 unidad aún reservada, 7 disponibles y rechazo 409 de una salida que excedía disponibilidad. Se corrigió la expectativa obsoleta del test (el stock físico sí debe disminuir al despachar) y se acotó el selector Playwright a la lista accesible de identidades retenidas.
- En el primer intento se reutilizó el servicio ya existente en el puerto 8000, que apuntaba a la demo; la ejecución añadió solo fixtures ficticios y no eliminó ni modificó filas existentes. El servidor aislado de esta etapa se detuvo. No se mostraron ni leyeron credenciales.
- Verificación final: PHP 8.3.37, suite backend **438/438 / 5.408 aserciones**, pruebas dirigidas de reservas/esquema **18/18 / 210 aserciones**, unitarias frontend **26/26**, Playwright **189 aprobadas / 8 integraciones optativas omitidas**, ESLint, build Vite, Pint y `git diff --check` aprobados.
- Durante el primer intento de restauración quedó creado por error el esquema literal `$camdixRestoreDb`; contiene cero tablas y se conserva sin cambios a la espera de autorización para eliminarlo. El esquema histórico `$restoredatabase` tampoco se alteró.
- Siguiente tarea concreta: diseñar e implementar traslados avanzados con estado en tránsito y recepción en destino como flujo adicional al traslado inmediato existente, conservando los snapshots físicos de lotes/series, reservas, idempotencia y kardex. Mantener el alcance aislado y no cambiar el traslado inmediato. Las bases demo y principal solo reciben DDL cuando su clasificación y respaldo/restauración cumplen la regla local.

## Trazabilidad de lotes, series y vencimientos — 2026-12-17

- Se completaron los saldos por lote, control individual de series, configuración por producto, fechas de vencimiento y alertas configurables 30/60/90, cuarentena y bajas autorizadas. FEFO/FIFO seleccionan físicamente; el costeo continúa con promedio ponderado móvil. Los flujos de recepción/entrada, salida/despacho, transferencia, devolución y reversión conservan enlaces a movimientos/lotes/series y validan los saldos bajo la transacción de inventario.
- La transición de stock histórico exige conteo real, cantidades, fecha de ingreso/vencimiento, motivo e idempotencia; no sintetiza lotes/series ni agrega movimientos al kardex histórico. Se reforzó la conciliación por lote/serie y el filtro de series. Las devoluciones desde la UI cargan los movimientos de origen y requieren selección manual autorizada y justificada cuando el documento incluye varios lotes.
- Archivos principales: `backend/app/Services/TrazabilidadInventarioService.php`, `TransicionTrazabilidadInventarioService.php`, `InventarioService.php`, `InventarioTrazabilidadController.php`, migraciones `2026_12_16_230000`–`233000`, pruebas Feature de API/esquema/concurrencia, `frontend/src/InventarioTrazabilidadPage.jsx`, `App.jsx` y E2E de trazabilidad. El ensayo de concurrencia `backend/tests/Support/mariadb_concurrencia_lotes.php` opera únicamente sobre el esquema dedicado existente.
- Las cuatro migraciones de trazabilidad fueron aplicadas a `camdix_erp`, la demo `camdix_erp_demo_20261216_d4388109` y `camdix_erp_concurrency_test_20261207_102010`, tras respaldos y restauraciones de verificación conservados fuera de Git. `D:\tools\php83\php.exe artisan migrate:status` reportó **63 Ran / 0 Pending** en `camdix_erp`; demo y esquema de concurrencia también reportaron **63/0**. Las migraciones de niveles quedaron aplicadas en esos mismos tres destinos.
- Verificación de esta etapa: PHPUnit con PHP 8.3.37 **407/407, 5.054 aserciones**; Playwright completo **179 aprobadas / 5 integraciones optativas omitidas**; frontend unitario **26/26**, ESLint, Vite build, Pint y `git diff --check` aprobados. La E2E real `laravel-trazabilidad-inventario.spec.js` pasó **1/1** desde React hasta Laravel y MariaDB 10.4.32 sobre la base aislada. Se había verificado concurrencia real de salidas: una aceptada y otra rechazada; existencias globales, lote y kardex terminaron en 1.000000. Los fixtures E2E y de concurrencia se conservan.
- Fabricación y contabilidad general no están implementadas. Para fabricación siguen aprobadas fórmulas versionadas, consumo real, producción parcial/completa, costos configurables y mermas autorizadas; no generar asientos hasta una revisión contable especializada de trabajo en proceso, capitalización, variaciones y mermas.
- Pendientes técnicos de inventario: la migración de asignaciones físicas sigue pendiente en `camdix_erp` y demo por reglas de respaldo/clasificación; en el esquema aislado pasó E2E y concurrencia. El traslado actual es inmediato; falta un flujo separado en tránsito y recepción. No afirmar que el E2E de transición histórica cubre recepción, despacho y devolución completos con traza real.
- Siguiente tarea concreta: implementar traslados en tránsito y recepción parcial/completa en destino como flujo separado, con bloqueos, idempotencia y conciliación de kardex/lotes/series. La aprobación de pedidos sigue sin reservar automáticamente; las reservas explícitas y los conteos trazables ya están implementados.
- Estimación actual: ERP **74%**, MVP navegable **98%**. La cifra ERP es cobertura funcional aproximada; MVP se mantiene por debajo del 100% por aceptación manual, validación fiscal oficial y preparación productiva pendientes. No es certificación contable/fiscal ni aceptación del usuario.

## Niveles informativos de stock por almacén — 2026-12-16

- Se añadieron `GET /api/inventario/niveles`, `PUT /api/inventario/niveles/{almacen}/{producto}` y `DELETE` para consultar, guardar y retirar límites por producto/almacén. Las consultas y escrituras usan exclusivamente `empresa_actual`, referencias ajenas producen 404 y el body rechaza `empresa_id`. El permiso de escritura es `inventario.niveles.gestionar`; administrador, gerente y supervisor lo reciben.
- La nueva tabla `inventario_niveles_stock` usa cantidades nullable `DECIMAL(22,6) UNSIGNED`, unicidad `(empresa_id, almacen_id, producto_id)` y claves foráneas compuestas que impiden referencias entre empresas. Las lecturas derivan `cantidad_actual` y estado bajo/dentro/sobre; la configuración no altera saldo, kardex ni movimientos.
- PHP 8.3.37: suite backend **393/393 pruebas / 4.907 aserciones**; prueba de niveles **5/5 / 43 aserciones**. Frontend **26/26** unitarias, ESLint, build Vite y Pint aprobados. Playwright completo: **179 aprobadas / 4 integraciones optativas omitidas**; la E2E real nueva de niveles pasó aparte **1/1** y las tres integraciones reales previas pasaron 3/3. El ensayo InnoDB de niveles pasó por separado. La ejecución concurrente previa con PHPUnit encontró un contraste de navegación de 4,38:1, corregido al heredar el color del enlace; la prueba asíncrona de saldos pasó dirigida y la repetición integral independiente.
- MariaDB local identificada como 10.4.32. La demo `camdix_erp_demo_20261216_d4388109` y el esquema de concurrencia contienen datos ficticios documentados; no se migró `camdix_erp`. Antes de migrar demo se creó el respaldo `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_niveles_stock_20261216_183400.sql` (347.991 bytes, SHA-256 `A5484A7803B8C38AFD792F0372D37CBC92F417DFFAE1E87CBF09EF754F53A5C7`) y se restauró en `camdix_erp_demo_niveles_restore_20261216_183146`. Antes de migrar el esquema de concurrencia se generó `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_niveles_stock_20261216_221346.sql` (2.172.236 bytes, SHA-256 `2D36EBC938F95C086FAA8B826A26250B956A09695CBCFA84C630148FB4546D82`) y se restauró en `camdix_erp_concurrency_restore_niveles_20261216_221346`. Ambas restauraciones se conservaron.
- Se aplicaron individualmente en demo y concurrencia las migraciones `2026_12_16_140000_create_inventario_niveles_stock_table` y `2026_12_16_141000_grant_inventario_niveles_permission`. MariaDB confirma `DECIMAL(22,6) UNSIGNED` nullable, unicidad `(empresa_id, almacen_id, producto_id)`, FK compuestas `ON DELETE RESTRICT` y permiso empresarial. Ambas migraciones permanecen `Pending` en `camdix_erp` y en la copia restaurada de concurrencia; `camdix_erp` conserva sus datos sin cambios.
- Un smoke controlado en MariaDB insertó una configuración con seis decimales dentro de una transacción en una pareja válida de producto/almacén; la fila fue visible en la transacción y quedó ausente tras rollback. No quedaron fixtures añadidos. `iniciar-camdix.ps1 -CheckOnly -BaseDatos camdix_erp_demo_20261216_d4388109` confirmó PHP 8.3.37, Node 24.16.0, MariaDB 10.4.32 y las URLs locales sin iniciar servicios.
- `git diff --check`, Pint (`tests/Support/mariadb_concurrencia_niveles_stock.php`), ESLint, build Vite y `npm test` aprobaron. Playwright completo terminó con **179 aprobadas y 4 integraciones optativas omitidas**; `laravel-niveles-stock.spec.js` se ejecutó aparte y pasó **1/1** contra Laravel/MariaDB. El ensayo InnoDB específico de niveles pasó con dos conexiones reales; SQLite continúa cubriendo lógica y restricciones, no bloqueos. El ensayo rechaza modos no explícitos, usa `--preflight` de solo lectura y conserva fixtures con `--run`.
- Git local: commits `071df04` (niveles de stock), `ed60800` (documentación SUNAT/estado MariaDB) y `6a65d88` (contraste AA) están integrados por fast-forward en `main`; `v0.1.0-rc.1` conserva el commit original. No hubo push y el árbol quedó limpio.
- Siguiente: construir trazabilidad de lotes/series/vencimientos con la política ya aprobada; en paralelo, verificar el catálogo SUNAT vigente sin habilitar emisión. Avance estimado ERP 70% / MVP 98%; la verificación de concurrencia cierra un riesgo técnico, pero no aumenta cobertura comercial ni implica aceptación manual.

## Verificación documental SUNAT — 2026-12-16

- Se revisaron las páginas oficiales de normas CPE, anexos y guías. El PDF SUNAT accesible `Anexo V 318-2017` identifica el Catálogo 03 con UN/ECE Recommendation 20 Revision 4, mientras UNECE publica Rec. 20 Revision 17 (2021). La descarga actualmente enlazada del Anexo V no fue accesible y la página de guías muestra paquetes de validación UBL cuyas últimas fechas visibles son de 2018. La lista/versionado que acepta hoy el validador SUNAT sigue sin confirmarse; no usar Rev. 4 ni Rev. 17 como catálogo de producción por suposición.
- Se revisó la RS 000143-2026/SUNAT: posterga la entrada en vigor de la RS 000048-2026 al 2027-01-01 y las designaciones vinculadas al 2027-04-01. La RS 000075-2026/SUNAT modifica reglas de designación de emisores electrónicos y obligaciones SIRE. Estas normas necesitan evaluación por alcance antes de implementar los documentos específicos que regulan; no cambian la emisión fiscal de CAMDIX.
- No se codificaron catálogos ni reglas fiscales. No se generó XML, no se enviaron documentos y la emisión real permanece deshabilitada. Fuentes oficiales: [normas CPE](https://cpe.sunat.gob.pe/informacion_general/normas_legales), [anexos CPE](https://orientacion.sunat.gob.pe/10-anexos), [guías CPE](https://orientacion.sunat.gob.pe/11-guias-y-manuales), [Anexo V 318-2017](https://www.sunat.gob.pe/legislacion/superin/2017/anexosV-318-2017.pdf), [UNECE Rec. 20](https://unece.org/trade/documents/2021/06/uncefact-rec20-0), [RS 000075-2026](https://www.sunat.gob.pe/legislacion/superin/2026/000075-2026.pdf), [RS 000143-2026](https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf).
- Próxima verificación fiscal: obtener desde SUNAT la revisión/versionado del Catálogo 03 que usa su validador y documentar la discrepancia con Rec. 20 Rev. 17 antes de habilitar validaciones o emisión.

## Auditoría de trazabilidad de inventario — 2026-12-16

- La revisión de modelos y migraciones confirma que el sistema no implementa lotes, números de serie ni fechas de vencimiento de productos. Las fechas `fecha_vencimiento` existentes son de cuotas financieras. Los movimientos registran saldo/costo pero no lote/serie; recepciones y despachos no desglosan cantidades por lote y las devoluciones no pueden reingresar a un lote/serie específico.
- Una extensión segura requiere nuevas tablas y asignaciones vinculadas a operaciones y líneas de recepción/despacho/devolución, con claves compuestas por `empresa_id`, sin editar movimientos históricos y manteniendo conciliación transaccional contra el saldo y kardex actuales.
- Las reglas de negocio quedaron aprobadas el 2026-12-16 y ya constan en `AGENTS.md` y `PLAN_DESARROLLO.md`: FEFO/FIFO determinan selección física, no costeo; vencidos se bloquean para venta/consumo productivo; selección manual requiere permiso y trazabilidad; números de serie se controlan individualmente; saldos históricos requieren transición controlada, nunca asignación inventada. Estas capacidades aún no están implementadas.
- No se alteró la base ni se añadieron migraciones; SQLite y MariaDB no requieren cambios para esta auditoría.

## Estado del producto

- Avance estimado del **ERP completo: 70%**. Refleja el alcance comercial/financiero disponible y la plataforma SaaS; quedan contabilidad integrada, fabricación/importaciones, emisión fiscal verificable y preparación productiva.
- Avance estimado del **MVP navegable: 98%**. Los circuitos comerciales, inventario y tesorería aprobados, suscripciones, límites y demo local están implementados; permanece pendiente aceptación manual con lector de pantalla y validación de SUNAT/producción. La cifra expresa cobertura aproximada, no conformidad ni disponibilidad productiva.
- Las estimaciones representan cobertura funcional, no líneas de código ni calidad de producción. No equivalen a una certificación ni a una declaración de preparación para producción.
- Verificación del bloque más reciente: PHP 8.3.37, PHPUnit **393/393 pruebas / 4.907 aserciones**, Pint; frontend **26/26** unitarias, Playwright **179 aprobadas / 3 integraciones optativas omitidas**, ESLint, build Vite y `git diff --check`. Las tres integraciones reales Laravel/React/MariaDB 10.4.32 se ejecutaron aparte y pasaron 3/3 en la verificación previa del 2026-12-16; esta etapa de umbrales no modificó esos recorridos.
- Migraciones de niveles al 2026-12-16: demo **59 Ran**; esquema de concurrencia **59 Ran**; `camdix_erp` **57 Ran / 2 Pending**; copia restaurada de concurrencia **57 Ran / 2 Pending**. No se trasladan estados entre entornos; verificar cada destino.
- Portal de plataforma: login de operadores separado, listado/búsqueda/paginación de empresas, activación/suspensión auditada y consulta de auditorías; el PAT dura ocho horas y se almacena aparte del token empresarial.
- Estado de plataforma: `2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php` figura `Ran` en `camdix_erp`; las tablas del portal existen.
- `migrate:status` de 2026-12-15 confirma que las migraciones aplicadas siguen `Ran` y `2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor.php` está `Pending`. La conexión read-only identificó MariaDB 10.4.32 y `camdix_erp`; `migrate --pretend` produjo los `ALTER TABLE` esperados. No se ejecutó `migrate`.
- Estado de MariaDB local `camdix_erp`: la migración aditiva `2026_12_08_090000_expand_tipo_movimientos_inventario` aparece `Ran`; también está `Ran` en el esquema local aislado `camdix_erp_concurrency_test_20261207_102010`. Esto no implica el estado de otros entornos.
- Respaldo anterior a las migraciones 123–128: `D:\CAMDIX-ERP\backups\camdix_erp_pre_tesoreria_operativa_20261207.sql` (102,697 bytes; SHA-256 `3571BCEAFEEA965E64C7F1860CD20D0F1FE48AF9181C8A3DC01C4334A09CF693`). Esquema MariaDB/InnoDB verificado antes de aplicar los cambios; no se ejecutaron migraciones destructivas.
- Respaldo del esquema aislado de concurrencia: `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_pre_tesoreria_20261207.sql` (61,031 bytes; SHA-256 `60E49C1C2D5A5494BFC248E6B478F761B2447AD2FBD931FE7F8AF941200F2ABE`). La prueba conserva esquema y fixtures; no se limpia automáticamente.
- La prueba de concurrencia real de egresos corrió con dos procesos/conexiones independientes en MariaDB 10.4.32/InnoDB: de dos egresos simultáneos de 80.00 PEN contra 100.00 PEN, uno fue aceptado y otro rechazado; saldo final 20.00 PEN.
- La suite backend vigente aprobo **356 pruebas / 4.402 aserciones** con SQLite en memoria; esto cubre funcionalidad, no bloqueo concurrente real de MariaDB/InnoDB.
- Frontend React + Vite: **25/25** pruebas unitarias y Playwright **141 aprobadas / 3 integraciones optativas omitidas**; ESLint, build y auditoría de bundle aprobaron. Las integraciones Laravel/MariaDB optativas solo cuentan cuando se ejecutan contra el esquema aislado autorizado.
- El preflight integral local y las verificaciones posteriores del dashboard aprobaron PHP 8.3.37, Composer, Pint, PHPUnit SQLite, pruebas frontend, Playwright, ESLint, build, auditoría del bundle y `git diff --check`. No se conectó a MariaDB ni se ejecutaron migraciones en esta etapa.
- Antes de aplicar los cambios se verificó un respaldo en `D:\CAMDIX-ERP\backups\camdix_erp_pre_migraciones_20261207.sql` (21,814 bytes; SHA-256 `4A117D29120803A2EADB59F24C3E0B6CF9BAF6B61FE0415ADA274D16F1285B13`). Las migraciones fueron aditivas y autorizadas; no se ejecutaron comandos destructivos.
- Antes de aplicar cotizaciones se generó el respaldo adicional `D:\CAMDIX-ERP\backups\camdix_erp_pre_cotizaciones_20261207.sql` (118,198 bytes; SHA-256 `AA74E9288877936FD814D8E1E862CEEF0F5DB4D7387F713374D564C4335A5D7B`).
- Antes de aplicar soporte para ventas de servicios se generó `D:\CAMDIX-ERP\backups\camdix_erp_pre_servicios_20261207.sql` (63,142 bytes; SHA-256 `8FAE9C27A23E6B34AFF5DA554E831D6EAD7B3ACCDAD7AE3350B4FADE2E2ED805`).
- Antes de devoluciones se verificó `D:\CAMDIX-ERP\backups\camdix_erp_pre_devoluciones_20261207_v2.sql` (74,408 bytes; SHA-256 `F339F45A3B7A354C7666C2A076C1607749B9863AF59FF77B922B1DCA0A1758D2`). Las migraciones aplicadas fueron exclusivamente aditivas.

## Actualizacion de etapa - transferencias de tesoreria PEN/USD - 2026-12-08

- Se ampliaron transferencias entre cajas/cuentas con moneda de origen y destino diferentes. El servidor conserva importe, moneda, tasa historica y equivalente base por lado; la diferencia cambiaria es la base de destino menos la base de origen. Se rechazan destinos de otra empresa, tasas no validas, importes no positivos, saldo insuficiente y conversiones indicadas por el cliente.
- Las reversiones compensatorias retiran el importe de destino original y reponen el de origen, con tasas de la fecha de reversion. Ambos movimientos y snapshots son append-only/idempotentes. El formulario React admite dos monedas, captura importe recibido y tasa destino, y el libro presenta importes y diferencia. No hay asiento en mayor general; su reconocimiento contable queda pendiente.
- Migracion nueva: backend/database/migrations/2026_12_08_102000_add_multi_currency_transfer_snapshots.php. Es aditiva; incluye backfill historico y down() protegido ante documentos FX. Estado Ran en la base local camdix_erp y en el esquema de concurrencia existente camdix_erp_concurrency_test_20261207_102010, ambos InnoDB/MariaDB 10.4.32.
- Respaldos previos: base local D:/CAMDIX-ERP/backups/camdix_erp_pre_transfer_fx_20261208_155009.sql (167,950 bytes; SHA-256 1931987f9c94438ec22517d2a6ecde00ccf35a05222b2b2976841d7ec4939b8f); esquema de concurrencia D:/CAMDIX-ERP/backups/camdix_erp_concurrency_test_20261207_102010_pre_transfer_fx_20261208_155213.sql (651,607 bytes; SHA-256 5dc62920947182786bd2eac9b5a3a0d69f2c03fa269a7c12389a95a0ce7fb74c).
- Pruebas API: tesoreria dirigida 8/166; suite 245/2,165. Frontend: npm 7/7, Playwright smoke 9/9 con 2 opt-in omitidas, E2E real de transferencia FX 1/1, lint/build aprobados. Pint aprobado. Concurrencia real MariaDB/InnoDB: una de dos transferencias concurrentes PEN/USD se acepta y la otra se rechaza por saldo; saldos finales 20 PEN/30 USD; fixtures preservados.
- Pendientes: ejecutar el flujo de transferencia desde UI contra API/Laravel real en E2E; el smoke nuevo simula la API. No se validan apuntes de ganancia/perdida porque el ERP aun no tiene mayor general. Mantener pendiente la politica y operacion de reembolso de saldos a favor.
- Siguiente tarea concreta: integrar PEN/USD en E2E real en el esquema MariaDB aislado y continuar cierre financiero/navegable del MVP sin usar camdix_erp para experimentos destructivos.

## Actualización de etapa — liquidación financiera de devoluciones de venta — 2026-12-08

- Se añadieron notas de crédito comerciales no fiscales para devoluciones de venta. La devolución captura cuánta cantidad ya estaba facturada en ese momento; una factura posterior no convierte retroactivamente una devolución previa en crédito.
- Al emitir, el servicio aplica el crédito a cuotas abiertas de los documentos financieros de origen. El excedente queda como saldo a favor, aplicable a una o varias cuentas del mismo cliente y moneda. No se registra un reembolso de efectivo; ese movimiento requiere una operación de caja/banco explícita en una etapa posterior.
- Las notas, aplicaciones y reversiones son append-only e idempotentes. Revertir una nota restaura el saldo de CxC; no se permite revertir el movimiento de devolución mientras la nota siga vigente. El reporte de antigüedad y los saldos por cuota incluyen aplicaciones activas de notas.
- La pantalla de devoluciones puede emitir/revertir notas según permisos. Cobranzas lista los saldos a favor y permite aplicarlos a cuotas del mismo cliente/moneda. La API vuelve a verificar empresa, cliente, moneda, cuota, saldo disponible y saldo pendiente.
- Migraciones aditivas nuevas: `2026_12_08_100000_create_notas_credito_venta_tables.php` y `2026_12_08_101000_grant_credit_note_permissions.php`. Se verificó por Artisan el destino `camdix_erp` en MariaDB 10.4.32, ambas figuraban `Pending`, y se revisó el SQL con `migrate --pretend`. Después de un respaldo lógico completo se aplicaron individualmente; ahora figuran `Ran` en la base local. Las tablas nuevas y sus claves/índices se comprobaron como InnoDB. Otros entornos deben verificarse por separado.
- Respaldo previo verificado fuera del repositorio: `D:\CAMDIX-ERP\backups\camdix_erp_pre_nota_credito_20261208_102121.sql` (157,775 bytes; SHA-256 `60993DEBC9331C504C9964A66BF31F58A6766B8DE33A6E7E16E4EAB1E9335F72`).
- Pruebas dirigidas `DocumentosFinancierosVentaApiTest`: **9 aprobadas, 147 aserciones**. Suite completa PHP 8.3.37: **244 aprobadas, 2,143 aserciones**. Frontend: `npm test` **7/7**, Playwright smoke **8 aprobados/1 opt-in omitido**, ESLint sin errores/advertencias y `npm run build` aprobado; `route:list --path=api -v` muestra 192 rutas y los endpoints de nota están bajo autenticación/contexto. `git diff --check` y Pint dirigido aprobaron.
- No se hizo prueba concurrente MariaDB para emisión/aplicación de notas: SQLite no prueba bloqueo real. No se modificó `.env` ni se hizo commit/push.
- Riesgos pendientes: prueba de concurrencia de emisión/aplicación en un esquema MariaDB aislado ya autorizado; falta un recorrido E2E real con Laravel/MariaDB para las notas de crédito; decisión operativa y endpoint para reembolsar saldo a favor; transferencias con conversión PEN/USD.
- Próxima tarea concreta: implementar transferencias entre cuentas de monedas distintas con tipo de cambio histórico, doble asiento compensable y pruebas transaccionales; después ampliar el recorrido E2E real para incluir notas de crédito y saldos a favor.

## Actualización de etapa — validación E2E de devoluciones — 2026-12-08

- Se amplió `frontend/e2e/laravel-integration.spec.js` para crear devoluciones parciales de compra y venta desde la interfaz, revertirlas desde la interfaz y comprobar que los saldos disponibles de inventario se restauren. El recorrido completo contra Laravel real y MariaDB aislado pasó **1/1** en 2.1 minutos.
- La E2E encontró una incompatibilidad real que SQLite no mostraba: `movimientos_inventario.tipo` era `VARCHAR(32)`, insuficiente para `reversion_devolucion_compra_entrada`. La migración aditiva `2026_12_08_090000_expand_tipo_movimientos_inventario.php` amplía el campo a 50; su reversión se niega a truncar tipos ya guardados de más de 32 caracteres.
- Antes de ejecutarla se verificaron respaldos lógicos íntegros: `D:\CAMDIX-ERP\backups\camdix_erp_pre_tipo_movimiento_20261208_090309.sql` (157,712 bytes; SHA-256 `F23D74B705A58A84DF0DFE894799F6D05D3A9A2155034773DB1E72641F2722E0`) y `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_tipo_movimiento_20261208_090309.sql` (549,079 bytes; SHA-256 `6D69EA7ADFD986FC2074E5732EAB3C3A7160EA336C6D98DB7E80AFA393909CC1`). La migración quedó `Ran` en `camdix_erp` y en el esquema aislado; no se ejecutaron otras migraciones.
- Verificación final: backend **240/2,054**, frontend unitario **7/7**, Playwright smoke **4 aprobados/1 omitido**, integración real **1/1**, Pint, lint, build y `git diff --check` aprobados. El primer lint se solapó con limpieza de artefactos E2E y falló por directorio ausente; la repetición serializada pasó.
- Pendiente: accesibilidad, vencimiento/cambio de PAT en navegador y definir reversión financiera de devoluciones (saldo a favor/reembolso y documentos de ajuste). La E2E verifica inventario y procesos existentes, no liquida la obligación financiera de la devolución.
- Siguiente etapa: auditoría de accesibilidad y comportamiento de sesión, seguida de diseño de liquidación financiera de devoluciones antes de implementarla.

## Actualización de etapa — accesibilidad básica y expiración de sesión — 2026-12-08

- `frontend/src/App.jsx` y `frontend/src/accessibility.css` agregan enlace para saltar al contenido, landmarks principales para autenticación/configuración/app, indicador `aria-current` de navegación, anuncios de carga y cambio de módulo, roles live en avisos, foco visible y respeto de `prefers-reduced-motion`. Un manejador común para diálogos da foco inicial, atrapa Tab/Shift+Tab, cierra con Escape y devuelve el foco al control que abrió el diálogo.
- Se confirmó con Playwright que una respuesta 401 de una solicitud de módulo borra el PAT de `sessionStorage`, cambia a inicio de sesión y anuncia que la sesión expiró. La navegación por teclado activa el skip link y enfoca el landmark principal. Los casos pasaron como parte de **6 E2E smoke**.
- Verificaciones de esta etapa: `npm test` **7/7**, Playwright **7 aprobados y 1 opt-in omitido**, `npm run lint` y `npm run build` aprobados. Las pruebas backend de esta sesión: **240/2,054** en la fecha de ese registro. El test real opt-in de proceso comercial pasó **1/1** en MariaDB aislado.
- No es una certificación WCAG completa. Pendientes: contraste de todas las pantallas, validación asociada a campos y revisión con lector de pantalla. La accesibilidad no fue cubierta por auditoría automatizada axe.
- Próxima tarea concreta: revisar accesibilidad de los diálogos/forms y contraste; en paralelo independiente, preparar una propuesta de liquidación financiera de devoluciones sin cambiar aún las reglas de saldos.

## Actualización de etapa — devoluciones vigentes y saldo facturable — 2026-12-08

- El documento financiero de venta ya calcula unidades facturables como cantidades entregadas/atendidas menos unidades de devoluciones vigentes y facturadas anteriormente. El servidor aplica el cálculo bajo el bloqueo transaccional existente de empresa; los datos del cliente no pueden aumentar ese límite.
- La pantalla de documentos comerciales presenta entregado bruto, devuelto vigente, neto y saldo facturable. `GET /api/ventas/{pedido}` carga relaciones de devolución y reversión para que la pantalla excluya eventos revertidos.
- `DevolucionService` descuenta de los límites solo devoluciones activas. Al revertir una devolución, esas unidades vuelven a estar disponibles para nuevas devoluciones. Las cantidades y movimientos históricos se conservan.
- Pruebas: `DocumentosFinancierosVentaApiTest` y `DevolucionesApiTest` dirigidas, **13/195**; suite PHP 8.3 **241/2,074**. Playwright smoke **6 aprobados/1 opt-in omitido**, test real con UI y MariaDB aislado **1/1** tras verificar el neto facturable. `npm test` **7/7**, lint, build y Pint aprobados.
- No se reconocen notas de crédito, reintegros ni ajustes automáticos de CxC/CxP al devolver. Una devolución posterior a una obligación confirmada requiere diseñar un asiento/documento compensatorio y política de aplicación; no se modifica deuda existente en silencio.
- Próximo trabajo: revisar accesibilidad de diálogos y formularios y luego definir/implementar la liquidación financiera de devoluciones como flujo explícito, idempotente y append-only.

## Actualización de etapa — conciliación bancaria — 2026-12-07

- Se implementó `GET/POST /api/conciliaciones-bancarias/extractos`, consulta de extracto, candidatos, conciliación/desconciliación de líneas y cierre. Todas las rutas exigen `auth:sanctum` y después `empresa.contexto`; el permiso operativo es `bancos.conciliar`.
- La importación recibe líneas normalizadas, no archivos bancarios arbitrarios. Comprueba fechas del periodo, saldo inicial + ingresos - egresos = saldo final, importes positivos y escala de dos decimales. Un mismo movimiento solo puede quedar enlazado a una línea activa; la coincidencia 1:1 exige misma empresa/cuenta/moneda/sentido/importe, y la fecha queda visible para revisión manual.
- Los vínculos y retiros son eventos append-only, idempotentes y serializados por bloqueo de la fila empresa. Reimportar igual cuenta, periodo y contenido devuelve el extracto original; contenido diferente para el mismo periodo produce 409, a la espera de un flujo explícito de corrección. El esquema actual no admite saldo bancario negativo/sobregiro.
- Migración aditiva `2026_12_07_129000_create_conciliaciones_bancarias_tables.php`: `Ran` en MariaDB local `camdix_erp` 10.4.32 y en el esquema aislado de concurrencia existente. No se ejecutaron migraciones amplias ni comandos destructivos.
- Respaldo previo de la base local: `D:\CAMDIX-ERP\backups\camdix_erp_pre_conciliacion_bancaria_20261207.sql` (154,659 bytes; SHA-256 `418694de401f0adeec8d1a9f17e79ad85097d5d367a7df331610746c0bea905b`). Respaldo previo del esquema aislado: `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_pre_conciliacion_20261207.sql` (158,891 bytes; SHA-256 `BC42F28B6642495FC76C427A3EDC88BF88502FC1F8E143C76A6BA26F671C3DA1`). Ambos archivos se conservaron fuera del repositorio.
- Se verificó concurrencia real con dos procesos y conexiones MariaDB/InnoDB independientes contra la misma línea y movimiento: una conciliación confirmó, la otra recibió 409 y quedó un único evento activo. Fixtures únicos se conservaron en el esquema dedicado; no se usó la base principal para el experimento.
- Frontend: `ConciliacionBancariaPage` consume la API para extractos, candidatos, conciliación, retiro auditado y cierre. Playwright cubre el flujo visual simulado y una integración real opt-in.
- La integración opt-in con Laravel real registró usuario y empresa desde la UI, seleccionó empresa por PAT; preparó proveedor/cliente/producto/almacén; recibió compra, verificó inventario, despachó venta, confirmó documento financiero no fiscal, creó y cobró CxC, consultó el reporte y realizó conciliación/cierre. Se ejecutó en MariaDB de pruebas aislada; sus datos quedan retenidos.
- Verificaciones: PHP 8.3.37, suite completa **240/2,054**, pruebas dirigidas **5/80**, Pint dirigido aprobado, cuatro smoke E2E simulados aprobados, integración real **1/1**, `npm test` **7/7**, lint/build aprobados y `git diff --check` aprobado.
- Riesgos y pendientes: no hay parser de extractos bancarios ni reparto de comisiones/agregados; contenido distinto en un mismo periodo requiere flujo explícito de corrección; el saldo unsigned no admite sobregiros; conversiones FX entre cuentas no están soportadas. Quedan pendientes liquidación financiera de devoluciones, plataforma SaaS y emisión fiscal.
- Próxima tarea concreta: integrar el cobro de CxC en el recorrido UI real, después probar desde UI las devoluciones de inventario y mejorar accesibilidad. Liquidar financieramente las devoluciones requiere definir cómo se ajustan las obligaciones y documentos internos.

## Actualización de verificación concurrente de inventario — 2026-12-07

- Se añadió `backend/tests/Support/mariadb_concurrencia_inventario.php`. El helper exige `mariadb`, MariaDB 10.4.32 y una base ya existente cuyo nombre comience por `camdix_erp_concurrency_test_`; no crea ni elimina esquemas.
- En `camdix_erp_concurrency_test_20261207_102010`, dos procesos PHP independientes compitieron por sacar 7.000000 unidades del mismo producto desde un saldo de 10.000000. Una salida confirmó, la segunda recibió 409 por falta de stock y el saldo final quedó en 3.000000; se verificó una única operación de salida y se retuvieron todos los fixtures.
- Esta prueba verifica serialización y saldo no negativo en MariaDB/InnoDB; no convierte SQLite en evidencia de concurrencia y no afecta `camdix_erp`.
- Pint pasó y el archivo no presenta errores de sintaxis. La suite completa y `git diff --check` se ejecutan al cierre de la continuación.

## Actualización de interfaz financiera y E2E — 2026-12-08

- `FacturasProveedorPage` ya lista y filtra, crea y edita borradores vinculados a recepciones, muestra líneas/vencimientos y confirma por separado para reconocer CxP. `DocumentoFinancieroVentaPage` lista y detalla documentos comerciales no fiscales y permite confirmar facturación parcial de cantidades entregadas/servicios atendidos; el backend vuelve a calcular importes, limita las cantidades, usa idempotencia y crea CxC en una única operación.
- La interfaz no informa saldos aplicados como si vinieran del documento: presenta el importe original de CxC y el cronograma original; el saldo pendiente actualizado se consulta desde el módulo CxC, que deriva sus aplicaciones y reversiones.
- La integración real de Playwright ahora crea/aprueba/recibe una compra y crea/aprueba/despacha una venta desde UI. También crea, consulta, edita y confirma desde UI la factura del proveedor; comprueba CxP y registra dos pagos parciales (5.00 y 7.00) hasta saldo cero; emite desde UI el documento no fiscal de venta, registra desde UI el cobro CxC y verifica por API el saldo cero, y consulta reportes y conciliación. El recorrido encontró y corrigió un filtro de recepción: los detalles de compra no incluyen `tipo_producto`, pues la API de compras solo admite productos inventariables; se muestran todos los detalles de compra y se mantiene el filtro por tipo en pedidos de venta.
- Verificación real con Laravel dirigido al esquema ya existente `camdix_erp_concurrency_test_20261207_102010`; E2E **1/1** pasó en Edge después del ajuste. No se ejecutaron migraciones; las pruebas retienen sus registros y no usan la base local `camdix_erp`.
- Calidad al cierre: suite PHP 8.3.37 **240/2,054**, prueba dirigida de tesorería **7/144**, `npm test` **7/7**, lint/build aprobados (37 módulos), Playwright predeterminado **4 aprobados/1 opt-in omitido**, integración real **1/1**, Pint dirigido y `git diff --check` aprobados.
- Pendiente funcional: probar desde UI las devoluciones de inventario y mejorar accesibilidad. La devolución sigue siendo un movimiento compensatorio de inventario, sin liquidación financiera. El esquema permanece sin cambios y la migración 129 está `Ran` en local; no se ejecutaron migraciones en esta etapa.
- La migración `2026_12_07_129000_create_conciliaciones_bancarias_tables` continúa `Ran` en MariaDB local y esquema aislado; no se ejecutaron migraciones en esta etapa.

## Hito histórico — catálogos de tesorería y nota de venta interna — 2026-12-07

- Se implementó la primera fase de tesorería, limitada a catálogos maestros aislados por `empresa_id`: cajas, cuentas bancarias (solo almacena los últimos cuatro dígitos opcionales) y medios de pago. Se consultan, crean, editan y desactivan; no hay borrado físico, saldos, sesiones, movimientos, cobros ni pagos.
- Permisos empresariales añadidos: `caja.configurar` y `bancos.configurar`. Las lecturas usan `caja.ver` y `bancos.ver`; administradores y gerentes reciben los permisos de configuración. El frontend integra formularios y tablas basados en la API.
- Se implementó la nota de venta interna al completar todas las líneas del pedido. El último despacho de productos o cumplimiento de servicios crea una nota única vinculada al pedido en la misma transacción. Pedidos mixtos esperan a que ambos flujos terminen. La serie por defecto `NV` se crea al primer uso y se puede configurar mediante las series de venta. Si la emisión no puede numerarse, se revierten también el despacho/cumplimiento y sus cambios de inventario.
- La nota se consulta mediante `GET /api/notas-venta`, `GET /api/notas-venta/{nota}` y `GET /api/ventas/{pedido}/nota-venta`; usa los snapshots comerciales del pedido. Es un documento operativo interno: no es comprobante fiscal ni genera deuda, cobro, asiento, movimiento de caja o inventario adicional.
- Migraciones aditivas locales `2026_12_07_120000_create_tesoreria_catalogos_tables.php`, `2026_12_07_121000_grant_tesoreria_catalog_permissions.php` y `2026_12_07_122000_create_notas_venta_table.php`: las tres están `Ran` en MariaDB local `camdix_erp` 10.4.32. Se verificaron columnas, índices únicos y claves foráneas compuestas. No se modificaron migraciones anteriores.
- Respaldos lógicos previos verificados: `D:\CAMDIX-ERP\backups\camdix_erp_pre_tesoreria_catalogos_20261207.sql` (71,717 bytes; SHA-256 `40B29D67B15212072BDF02966D2683FAFEF99807D5D3DD277DA04CE95387C288`) y `D:\CAMDIX-ERP\backups\camdix_erp_pre_notas_venta_20261207.sql` (74,569 bytes; SHA-256 `773E4024C8EB6F3D10A5F7DBB47812B05BF61E0C7BA931774F29E2FAF4E14946`).
- Verificaciones con PHP 8.3.37: suite completa **205 aprobadas, 1,685 aserciones** en SQLite en memoria; Pint `--test` y `git diff --check` aprobados. Frontend: `npm test` **7 aprobadas**, `npm run lint` y `npm run build` aprobados (30 módulos Vite). `route:list --path=api -v` confirma rutas bajo la API; las peticiones pasan por `auth:sanctum` y `empresa.contexto`.
- Archivos principales: migraciones 120–122; `Caja`, `CuentaBancaria`, `MedioPago`, `NotaVenta`; controladores API de catálogos y notas; `NotaVentaService`, `NumeracionDocumentoVentaService`, `SerieDocumentoService`, `VentaService`; relaciones de `Empresa` y `PedidoVenta`; `CatalogoPermisos`, `routes/api.php`; `TesoreriaCatalogosApiTest`, `NotasVentaApiTest`; `frontend/src/App.jsx`; este archivo, `AGENTS.md` y `PLAN_DESARROLLO.md`.
- Pendientes: cuentas por cobrar/pagar y el criterio de reconocimiento de la obligación, movimientos de caja/banco, liquidaciones de devoluciones, notas de crédito, emisión fiscal SUNAT y pruebas E2E. No se usó concurrencia SQLite como evidencia de bloqueos InnoDB.
- Próxima tarea concreta: definir el origen transaccional de cuentas por cobrar y por pagar, conservando la nota interna como documento operativo no fiscal, e implementar primero el submódulo que pueda completarse sin inventar reglas de negocio.

## Actualización de etapa — reversiones y cantidades de seis decimales — 2026-12-07

Esta sección es el estado vigente y corrige los pendientes históricos de notas anteriores.

- Se añadieron operaciones de reversión inmutables para devoluciones de compra y venta. Son idempotentes y transaccionales, agregan movimientos compensatorios y preservan los documentos originales. La reversión de venta se rechaza con rollback si las unidades devueltas ya no están disponibles en inventario.
- La migración aditiva `2026_12_07_117000_create_reversiones_devoluciones_tables.php` y su migración de permisos `2026_12_07_118000_grant_devoluciones_reversion_permissions.php` están `Ran` en MariaDB local `camdix_erp`.
- La migración `2026_12_07_119000_expand_cantidades_a_seis_decimales.php` amplió 19 columnas a `DECIMAL(22,6) UNSIGNED`, conservando nulabilidad y defaults. `down()` se niega a reducir precisión si existen cantidades que no se representan exactamente con cuatro decimales. Está aplicada solo en la MariaDB local.
- Compras, ventas, inventario, cotizaciones, devoluciones, reversiones y reportes normalizan/serializan cantidades con seis decimales y rechazan siete decimales en entradas controladas. Los modelos, frontend y CSV siguen la misma escala. Importes monetarios continúan usando dos decimales; costos y promedios mantienen su precisión definida.
- Respaldo pre-migración verificado: `D:\CAMDIX-ERP\backups\camdix_erp_pre_cantidades_seis_decimales_20261207.sql`, 96,292 bytes, SHA-256 `221F689B61B69225587754607CC59C53EF239A56B57D7FCA07A0D607E59DFDB7`.
- Verificación de MariaDB: `10.4.32-MariaDB`, base `camdix_erp`; `migrate:status` confirma 117, 118 y 119 como `Ran`. Se leyeron los metadatos del esquema y se confirmaron las 19 columnas ampliadas y sus cuatro defaults cero.
- Verificación de calidad tras la migración: suite completa **194 aprobadas, 1,551 aserciones** (SQLite en memoria); pruebas dirigidas de compras, ventas, cotizaciones, inventario y devoluciones con cantidades de seis decimales; Pint dirigido aprobado; `git diff --check` aprobado; `npm run lint` y `npm run build` aprobados (30 módulos Vite).
- Archivos principales: migración 119; casts de cantidades en los 13 modelos de detalle/saldo/movimiento; servicios `InventarioService`, `CompraService`, `VentaService`, `CotizacionVentaService`, `DevolucionService` y `ReportesService`; controladores de inventario/compras/ventas/cotizaciones/devoluciones/reportes; pruebas `InventarioApiTest`, `ComprasApiTest`, `VentasApiTest`, `DevolucionesApiTest` y `ReportesApiTest`; `frontend/src/App.jsx`; `AGENTS.md`, `PLAN_DESARROLLO.md` y este archivo.

## Etapas terminadas

### Base de backend y autenticación

- Backend API Laravel 13 con autenticación Sanctum: registro, inicio y cierre de sesión, y consulta del usuario autenticado.
- PHP oficial del proyecto: `D:\tools\php83\php.exe`, PHP 8.3.37.
- Convención de nombres de dominio en español y `snake_case`; se conservan nombres técnicos requeridos por Laravel, Sanctum y Spatie.

### Empresas y contexto multiempresa

- Registro y listado aislado de empresas.
- Membresía de usuarios en varias empresas mediante `empresa_usuario`.
- Selección de empresa persistida por token PAT de Sanctum.
- Middleware `empresa.contexto` valida empresa activa, membresía y selección del token, establece `empresa_actual` y el Team ID de Spatie, y restaura el contexto anterior.
- CRUD de sucursales limitado a la empresa activa, con soft delete y pruebas de aislamiento.

### Roles y permisos por empresa

- Spatie Laravel Permission con Teams usando `empresa_id`, roles por empresa y catálogo global de permisos.
- Protección transaccional del último administrador mediante `ProteccionAdministradorService`.
- API para consultar, crear, actualizar y eliminar roles; consultar permisos; sincronizar permisos; consultar, asignar y retirar roles de miembros activos.
- Roles y membresías se resuelven dentro de la empresa validada; `empresa_usuario.rol` no se usa para autorizar.
- El registro de una empresa crea el administrador inicial, su asignación y los permisos administrativos dentro de la transacción de registro.
- Auditoría de seguridad corregida: los gestores delegados no pueden conceder permisos administrativos ni permisos que no posean; tampoco pueden asignar el rol protegido administrador. Las mutaciones revalidan capacidad, membresía y Team dentro de la transacción bloqueada por empresa.
- El prefijo `plataforma.` queda reservado: ni el administrador de empresa puede asignar esos permisos globales a roles empresariales, y las respuestas API empresariales los excluyen.

### Usuarios y membresías por empresa

- API para listar y consultar miembros, filtrar por estado, incorporar cuentas existentes por correo y consultar la relación del usuario con la empresa activa sin revelar otras empresas.
- Activación y desactivación de membresías usa `ProteccionAdministradorService`; desactivar al último administrador produce conflicto y rollback.
- La incorporación asigna un rol de la empresa activa dentro de la transacción protegida y reutiliza `AutorizacionRolesService` para impedir roles ajenos, el rol administrador por gestores delegados y privilegios superiores.
- `empresa_usuario.rol` se conserva como dato legado y no se usa como autorización.
- El flujo incorpora cuentas ya registradas. Las invitaciones por correo quedan pendientes porque todavía no hay tabla de invitaciones ni flujo de entrega configurado.

### Devoluciones de productos de compras y ventas

- API para consultar y registrar devoluciones parciales por recepción de compra y por despacho de venta. Solo acepta productos inventariables; no permite devolver líneas de servicio.
- Las tablas nuevas `devoluciones_compra`, `devolucion_compra_detalles`, `devoluciones_venta` y `devolucion_venta_detalles` conservan origen, usuario, fecha, número por serie, cantidad y referencias a los movimientos. Claves foráneas compuestas vinculan empresa, documento, detalle de origen y operación de inventario.
- Las cantidades máximas se calculan descontando devoluciones anteriores bajo bloqueo de la empresa y del documento origen. Cada operación es transaccional e idempotente; repetición idéntica retorna el documento previo y reutilizar la clave con otro contenido produce conflicto.
- Una devolución de compra registra salida al costo promedio vigente; una devolución de venta repone stock al costo histórico del despacho. No se altera el total de compra/venta ni se crean nota de crédito, reintegro, cuenta por pagar o cuenta por cobrar. La sección de actualización del 2026-12-07 describe el flujo de reversión ya implementado.
- El frontend presenta historial y pendientes por recepción/despacho, permite registrar y revertir devoluciones autorizadas, y procesa cantidades con seis decimales. No hay pruebas automatizadas de navegador.

### Precisión de cantidades

- Las 19 columnas de cantidades operativas usan `DECIMAL(22,6) UNSIGNED`; seis decimales se aplican a los cálculos y respuestas de API, reportes, CSV y formularios. Los costos y precios no cambiaron de escala.
- Pruebas cubren aceptación de seis decimales y rechazo de siete en inventario, compras, ventas y devoluciones, además de saldos y reportes. SQLite demuestra el contrato funcional, pero no los tipos reales de MariaDB ni concurrencia InnoDB.

### Configuración general de empresa

- API para consultar y actualizar los datos generales de `empresa_actual`; no permite cambiar su identificador, estado activo ni eliminación lógica.
- API para consultar, guardar, actualizar y eliminar parámetros en `empresa_configuraciones`, aislados por empresa y con tipos texto, número, booleano y JSON.
- Las claves usan `snake_case`; se rechazan identificadores con apariencia de credenciales y los valores se limitan a 10000 bytes.
- Se añadieron los permisos protegidos `configuracion.ver` y `configuracion.gestionar`. La migración aditiva los crea y concede a los roles de sistema administrador ya existentes; los nuevos administradores los reciben mediante el aprovisionamiento actual.
- En la fecha de esa etapa la migración estaba pendiente; se aplicó posteriormente en el lote local descrito en el cierre del 2026-12-07.

### Catálogo funcional de permisos y roles

- `CatalogoPermisos` define el catálogo global por módulo, acción y descripción; excluye explícitamente `plataforma.*`.
- Se definieron los roles `administrador`, `gerente`, `supervisor`, `vendedor`, `almacenero`, `compras`, `contabilidad` y `consulta` con capacidades iniciales diferenciadas.
- El aprovisionamiento idempotente crea permisos globales y roles por empresa sin duplicar ni reemplazar roles personalizados. El administrador recibe todos los permisos empresariales y ninguno de plataforma.
- El registro de una empresa incorpora el catálogo y los roles iniciales dentro de la transacción que crea su administrador.
- Para empresas existentes, `camdix:aprovisionar-roles-iniciales {empresa_id}` exige un administrador válido; una empresa sin administrador se rechaza sin cambios y queda para recuperación operativa revisada.
- La API del catálogo devuelve descripciones funcionales y excluye permisos de plataforma.

### Terceros (clientes y proveedores)

- Se agregó la API de listado paginado, búsqueda y filtros, creación, consulta, edición y eliminación lógica de terceros.
- Las operaciones usan `auth:sanctum` seguido de `empresa.contexto`, autorizan con `terceros.ver`, `terceros.crear`, `terceros.editar` y `terceros.eliminar`, y resuelven los registros mediante la relación de `empresa_actual`.
- La migración nueva crea `terceros` con FK a `empresas`, identificación opcional única por empresa y tipo de documento, indicadores cliente/proveedor, estado activo y soft deletes. Los documentos de registros eliminados siguen reservados por la restricción única.
- No existe todavía un catálogo formal de tipos de documento ni campos separados para personas naturales; se mantuvo una estructura inicial compacta sin fijar reglas tributarias adicionales.

### Catálogo de productos

- Se implementó CRUD aislado para categorías jerárquicas, unidades de medida y productos/servicios, con búsqueda, filtros y paginación.
- Los códigos de categoría, unidad, SKU y código de barras son únicos por empresa. Las unidades contemplan un `codigo_sunat` opcional y los productos un código de catálogo externo; no se valida todavía contra catálogos oficiales.
- El esquema usa claves foráneas compuestas para impedir relaciones entre empresas. No se permite retirar categorías o unidades referenciadas, incluso por productos eliminados lógicamente.
- Productos y servicios tienen precio de venta, costo de compra referencial opcional, afectación tributaria nullable/configurable y control de existencias individual. Los servicios desactivan ese control por defecto; no se guardan cantidades ni movimientos en el producto.
- La desactivación de un producto requiere `productos.archivar`; su eliminación lógica y la administración de categorías/unidades requieren `productos.eliminar`.
- En la fecha de esa etapa la migración estaba pendiente; se aplicó posteriormente en el lote local descrito en el cierre del 2026-12-07.

### Almacenes (base inicial de inventario)

- Se implementó CRUD paginado y aislado de almacenes con `codigo`, `nombre`, dirección opcional, estado y soft delete.
- La autorización usa `inventario.almacenes.ver` para consultar y `inventario.almacenes.gestionar` para administrar. Admin y gerente pueden administrar; supervisor, almacenero y consulta tienen solo lectura.
- El código es único por empresa y permanece reservado después del borrado lógico. Todavía no se relacionan almacenes con productos ni existen saldos o movimientos.
- `2026_12_04_200000_create_almacenes_table.php` se aplicó posteriormente en la MariaDB local y aparece `Ran`.

### Inventario y valoración

- Se implementaron saldos por producto y almacén (`existencias_almacen`), operaciones (`operaciones_inventario`), historial append-only (`movimientos_inventario`) y solicitudes de conteo/ajuste (`ajustes_inventario`). Las claves foráneas compuestas y consultas por `empresa_actual` impiden asociar movimientos, almacenes, productos y miembros de otra empresa.
- La API ofrece lectura de existencias y kardex, registro de saldo inicial, entradas, salidas, traslados y conteos con aprobación/rechazo. Todas las escrituras pasan por `InventarioService`, bloquean primero la fila de empresa y verifican membresía activa dentro de la transacción.
- La valoración usa promedio ponderado móvil con `Brick\\Math\\BigDecimal`, cantidades a 6 decimales, costos a 10 y redondeo HALF_UP. Las salidas se valoran al costo promedio; el traslado genera dos movimientos atómicos al mismo costo. No se permite stock negativo y el costo de un conteo que agrega unidades sin costo vigente solo puede definirlo el aprobador.
- El solicitante no puede aprobar su propio conteo. La aprobación exige `inventario.ajustar` y `inventario.aprobar_ajustes`; si el saldo cambia después del conteo, el ajuste queda pendiente y se exige un nuevo conteo. Los movimientos y operaciones rechazan edición/borrado Eloquent.
- Producto y almacén no se pueden desactivar/retirar ni quitar el control de existencias mientras tengan stock positivo o conteos pendientes.
- Los bloqueos de fila son una estrategia para MariaDB/InnoDB; las pruebas actuales son SQLite y no validan concurrencia real. Las escrituras de inventario se serializan por empresa, con menor paralelismo como decisión inicial.
- Migraciones nuevas `2026_12_04_210000_create_inventario_tables.php` y `2026_12_04_211000_add_inventario_movimientos_permission.php`; ambas se aplicaron posteriormente en la MariaDB local y aparecen `Ran`.

### Compras — primera etapa

- Se implementó API para listar, crear y editar órdenes en borrador, aprobarlas, consultar recepciones, registrar recepciones parciales/completas y anular solo órdenes sin recepción.
- Las órdenes usan el `codigo_moneda` de la empresa; el frontend no establece moneda, estado, subtotal ni cantidades recibidas. Esta etapa no calcula impuestos ni crea cuentas por pagar.
- Proveedor, producto inventariable, almacén, orden, detalles y membresía se comprueban dentro de `empresa_actual`; el esquema usa claves compuestas con `empresa_id` para impedir referencias cruzadas.
- Cada recepción y sus entradas pasan por una transacción común con `InventarioService`, enlazan cada línea al kardex y actualizan costo promedio móvil con `BigDecimal`. Si se excede la cantidad pendiente, se revierte la recepción, inventario y kardex. Una orden con recepción no se puede anular.
- El total se valida antes de guardar para no exceder `DECIMAL(40,10)`. Se mantienen claves únicas por empresa para números de orden y recepción.
- Las migraciones `2026_12_04_220000_create_compras_tables.php` (esquema) y `2026_12_04_221000_grant_compras_permissions_to_system_roles.php` (grants idempotentes para roles de sistema existentes) se aplicaron después en la MariaDB local y aparecen `Ran`. La segunda conserva sus grants si se hace rollback de su registro, porque no puede distinguir con seguridad asignaciones preexistentes.

### Ventas — pedidos, productos y servicios

- Se implementó API para listar, crear y editar pedidos en borrador, aprobarlos, consultar despachos, registrar despachos parciales/completos y anular pedidos todavía no despachados.
- Los pedidos permiten productos inventariables y servicios sin control de existencias. El precio se fotografía desde catálogo o lista vigente; no se aceptan precios, descuentos, impuestos, moneda, subtotal o estado enviados por el cliente.
- Aprobar no reserva existencias. Cada despacho valida cantidades pendientes y saldo actual dentro de una transacción, llama a `InventarioService` y crea una salida inmutable vinculada al kardex al costo promedio vigente. Si falta stock se revierten el despacho y sus líneas.
- `ventas.despachar` se concede a `administrador`, `gerente` y `almacenero`. `ventas.servicios.registrar` se concede a administrador, gerente, supervisor y vendedor; consulta puede leer entregas, pero no registrarlas. Se mantienen bloqueadas las capacidades de plataforma.
- Las líneas de producto solo se despachan mediante `InventarioService`; las líneas de servicio solo se cumplen mediante la API de entregas de servicio. Los cumplimientos parciales actualizan cantidades atendidas y el pedido queda completado cuando todas las líneas están atendidas. Entregas y líneas son inmutables en Eloquent.
- No se calculan impuestos/descuentos, no se emiten comprobantes tributarios ni se generan cuentas por cobrar. Cancelar pedidos con movimientos o entregas y devoluciones quedan para un flujo posterior.
- Las migraciones `2026_12_04_230000_create_ventas_tables.php` y `2026_12_04_232000_grant_ventas_permissions_to_system_roles.php` se aplicaron después en la MariaDB local y aparecen `Ran`.

## Archivos principales de las etapas recientes

- `backend/app/Http/Controllers/Api/RolController.php`
- `backend/app/Http/Controllers/Api/PermisoController.php`
- `backend/app/Http/Controllers/Api/UsuarioRolController.php`
- `backend/app/Http/Controllers/Api/UsuarioController.php`
- `backend/app/Http/Controllers/Api/ConfiguracionEmpresaController.php`
- `backend/app/Services/AutorizacionRolesService.php`
- `backend/app/Services/ProteccionAdministradorService.php`
- `backend/app/Services/ProvisionarAdministradorInicialService.php`
- `backend/app/Support/PermisosRoles.php`
- `backend/app/Support/CatalogoPermisos.php`
- `backend/app/Services/ProvisionarRolesInicialesService.php`
- `backend/database/migrations/2026_12_04_170000_grant_empresa_profile_permissions_to_admin_roles.php`
- `backend/tests/Feature/CatalogoRolesTest.php`
- `backend/app/Models/Tercero.php`
- `backend/app/Http/Controllers/Api/TerceroController.php`
- `backend/database/migrations/2026_12_04_180000_create_terceros_table.php`
- `backend/tests/Feature/TerceroApiTest.php`
- `backend/app/Models/CategoriaProducto.php`
- `backend/app/Models/UnidadMedida.php`
- `backend/app/Models/Producto.php`
- `backend/app/Http/Controllers/Api/CategoriaProductoController.php`
- `backend/app/Http/Controllers/Api/UnidadMedidaController.php`
- `backend/app/Http/Controllers/Api/ProductoController.php`
- `backend/database/migrations/2026_12_04_190000_create_catalogo_productos_tables.php`
- `backend/tests/Feature/CatalogoProductosApiTest.php`
- `backend/app/Models/Almacen.php`
- `backend/app/Http/Controllers/Api/AlmacenController.php`
- `backend/database/migrations/2026_12_04_200000_create_almacenes_table.php`
- `backend/tests/Feature/AlmacenesApiTest.php`
- `backend/app/Services/InventarioService.php`
- `backend/app/Http/Controllers/Api/InventarioController.php`
- `backend/app/Models/ExistenciaAlmacen.php`
- `backend/app/Models/OperacionInventario.php`
- `backend/app/Models/MovimientoInventario.php`
- `backend/app/Models/AjusteInventario.php`
- `backend/database/migrations/2026_12_04_210000_create_inventario_tables.php`
- `backend/database/migrations/2026_12_04_211000_add_inventario_movimientos_permission.php`
- `backend/tests/Feature/InventarioApiTest.php`
- `backend/app/Services/CompraService.php`
- `backend/app/Http/Controllers/Api/CompraController.php`
- `backend/app/Models/OrdenCompra.php`
- `backend/app/Models/CompraDetalle.php`
- `backend/app/Models/RecepcionCompra.php`
- `backend/app/Models/RecepcionCompraDetalle.php`
- `backend/database/migrations/2026_12_04_220000_create_compras_tables.php`
- `backend/routes/api.php`
- `backend/tests/Feature/ComprasApiTest.php`
- `backend/app/Services/VentaService.php`
- `backend/app/Http/Controllers/Api/VentaController.php`
- `backend/app/Models/PedidoVenta.php`
- `backend/app/Models/PedidoVentaDetalle.php`
- `backend/app/Models/DespachoVenta.php`
- `backend/app/Models/DespachoVentaDetalle.php`
- `backend/database/migrations/2026_12_04_230000_create_ventas_tables.php`
- `backend/database/migrations/2026_12_04_232000_grant_ventas_permissions_to_system_roles.php`
- `backend/tests/Feature/VentasApiTest.php`
- `backend/app/Services/DevolucionService.php`
- `backend/app/Services/NumeracionDevolucionService.php`
- `backend/app/Http/Controllers/Api/DevolucionCompraController.php`
- `backend/app/Http/Controllers/Api/DevolucionVentaController.php`
- `backend/app/Models/DevolucionCompra.php`, `DevolucionCompraDetalle.php`, `DevolucionVenta.php` y `DevolucionVentaDetalle.php`
- `backend/database/migrations/2026_12_07_115000_create_devoluciones_compra_venta_tables.php`
- `backend/database/migrations/2026_12_07_116000_grant_devoluciones_permissions.php`
- `backend/tests/Feature/DevolucionesApiTest.php`
- `frontend/src/App.jsx`, `frontend/src/styles.css`
- `AGENTS.md`, `PLAN_DESARROLLO.md`, `PROGRESO.md`
- `backend/routes/api.php`
- `backend/tests/Feature/RolesApiTest.php`
- `backend/tests/Feature/UsuariosApiTest.php`
- `backend/tests/Feature/ConfiguracionEmpresaApiTest.php`
- `backend/tests/Feature/EmpresaApiTest.php`

## Migraciones

- Migraciones base de empresas, membresías, sucursales y configuración de empresa: ejecutadas en MariaDB local según la verificación documentada durante su implementación.
- `2026_12_04_100000_add_empresa_id_to_personal_access_tokens_table.php`: ejecutada en MariaDB local.
- `2026_12_04_144330_create_permission_tables.php`: ejecutada en MariaDB local.
- `2026_12_04_150000_add_descripcion_y_codigo_sistema_to_roles_table.php`: ejecutada en MariaDB local.
- `2026_12_04_160000` a `2026_12_04_232000`: 13 migraciones aditivas del catálogo, almacenes, inventario, compras y ventas; en el estado local comprobado figuran `Ran`.
- `2026_12_04_240000_create_listas_precios_tables.php` y `2026_12_04_241000_add_lista_precio_to_pedidos_venta_table.php`: aplicadas en el mismo lote, `Ran`.
- `2026_12_07_090000_create_cotizaciones_venta_tables.php` y `2026_12_07_091000_grant_cotizaciones_permissions_to_system_roles.php`: aplicadas en el estado local y verificadas `Ran`; en otros entornos deben comprobarse antes de cualquier uso.
- La etapa de usuarios y membresías no requirió migraciones. Los cambios de esquema aplicados posteriormente se detallan en las entradas de migraciones correspondientes.
- `2026_12_07_115000_create_devoluciones_compra_venta_tables.php` y `2026_12_07_116000_grant_devoluciones_permissions.php`: aplicadas individualmente en MariaDB local `camdix_erp`, tras verificar que estaban Pending, revisar el SQL previsto y verificar el respaldo. Ambas aparecen `Ran`; las cuatro tablas nuevas son InnoDB, las claves foráneas están presentes y se verificaron los cuatro índices compuestos añadidos a los documentos de origen.

## Pruebas y calidad verificadas

- Pruebas dirigidas `UsuariosApiTest`: **11 aprobadas, 66 aserciones**.
- Pruebas dirigidas `ConfiguracionEmpresaApiTest`: **6 aprobadas, 58 aserciones**.
- Pruebas dirigidas `CatalogoRolesTest`: **8 aprobadas, 74 aserciones**.
- Pruebas dirigidas `TerceroApiTest`: **7 aprobadas, 58 aserciones**.
- Pruebas dirigidas `CatalogoProductosApiTest`: **9 aprobadas, 113 aserciones**.
- Pruebas dirigidas `AlmacenesApiTest`: **5 aprobadas, 38 aserciones**.
- Pruebas dirigidas `InventarioApiTest`: **10 aprobadas, 96 aserciones**.
- Pruebas dirigidas `ComprasApiTest`: **8 aprobadas, 93 aserciones**.
- Pruebas dirigidas `VentasApiTest`: **7 aprobadas, 100 aserciones**.
- Suite completa con PHP 8.3.37: **155 aprobadas, 1,073 aserciones**; PHPUnit usa SQLite en memoria.
- Verificación vigente tras devoluciones: suite completa **188 aprobadas, 1,469 aserciones** con PHP 8.3.37; `DevolucionesApiTest`: **5 aprobadas, 65 aserciones**. PHPUnit usa SQLite en memoria y no demuestra concurrencia real de InnoDB.
- `route:list --path=api/compras -v`: **9 rutas**, todas con `auth:sanctum` antes de `empresa.contexto`.
- `route:list --path=api/ventas -v`: **9 rutas**, todas con `auth:sanctum` antes de `empresa.contexto`.
- `migrate --pretend --path=database/migrations/2026_12_04_220000_create_compras_tables.php`: SQL revisado; no se ejecutó DDL real.
- `migrate --pretend --path=database/migrations/2026_12_04_230000_create_ventas_tables.php`: SQL revisado; no se ejecutó DDL real.
- Laravel Pint sobre los archivos PHP modificados: aprobado.
- `git diff --check`: aprobado.
- Laravel Pint `--test` sobre los archivos PHP de devoluciones y dependencias modificadas: aprobado. `npm run lint` y `npm run build`: aprobados; Vite compiló 30 módulos.
- `route:list --path=api` confirmó GET/POST de devoluciones de compras y ventas en el grupo con `auth:sanctum` seguido de `empresa.contexto`.
- Las pruebas SQLite validan aislamiento y rollback funcional; no prueban concurrencia real ni bloqueos de fila de MariaDB/InnoDB.

## Problemas y pendientes — estado actual 2026-12-08

- Las concurrencias críticas de último administrador, egresos, conciliación bancaria e inventario se verificaron en MariaDB/InnoDB con procesos y conexiones independientes contra un esquema de pruebas aislado. Queda diseñar un procedimiento de revisión y recuperación manual para empresas sin administrador válido, sin efectuar reparaciones automáticas.
- Las notas de credito comerciales ya liquidan devoluciones contra CxC y saldo a favor; falta definir e implementar el reembolso de efectivo de ese saldo. La diferencia cambiaria de transferencias PEN/USD se conserva y se prueba en tesoreria, pero no se contabiliza hasta que exista un mayor general.
- El E2E real prepara por API la orden/recepción de compra y el pedido/despacho de venta; completar esos recorridos desde UI, agregar devoluciones, expiración/cambio de token y pruebas de accesibilidad.
- Permanecen pendientes el alta operativa SaaS (planes, suscripciones, límites y portal de plataforma), datos demostrativos controlados, respaldos/restauración ensayados, observabilidad, despliegue y hardening de producción.
- La facturación fiscal peruana requiere catálogos y especificaciones oficiales vigentes, proveedor/credenciales y homologación. Los documentos actuales siguen identificados como comerciales no fiscales.

## Próxima tarea concreta

Preparar el esquema MariaDB aislado para el recorrido amplio Laravel/E2E: 2026_12_08_100000 y 2026_12_08_101000 siguen Pending alli y la prueba amplia se detuvo en devoluciones antes de tesoreria. Antes de aplicarlas, crear/verificar respaldo fresco y confirmar destino; no tocar camdix_erp. Despues correr ese flujo completo y abordar reembolsos de saldos a favor.

## Cierre de etapa autónoma — 2026-12-07

Esta sección actualiza los estados escritos en etapas anteriores: las migraciones que entonces se anotaron como pendientes ya fueron aplicadas en la MariaDB local `camdix_erp` tras confirmar el destino y verificar el respaldo indicado arriba. No implica que se hayan aplicado en otros entornos.

- Migraciones pendientes aplicadas en el entorno local: `2026_12_04_160000` a `2026_12_04_241000` (13 migraciones aditivas, incluida la nueva estructura de listas de precios y la integración de lista/tipo de cambio con pedidos). `migrate:status` confirmó el lote como `Ran`; las tablas de precios y FKs compuestas se verificaron en InnoDB.
- Backend agregado en esta etapa: `ListaPrecio`, `ListaPrecioDetalle`, `ListaPrecioService`, `ListaPrecioController`, `ReportesService`, `ReportesController`, rutas de listas/reportes y endpoint de permisos efectivos. Las rutas de reportes/listas usan `auth:sanctum` seguido de `empresa.contexto`.
- Frontend agregado en `frontend/`; `npm run lint` y `npm run build` aprobados. No hay pruebas E2E ni flujo real de navegador automatizado todavía.
- Pruebas backend tras los módulos nuevos: **164 aprobadas, 1,165 aserciones** con PHP 8.3.37 y SQLite en memoria. `ReportesApiTest`: 3 aprobadas, 35 aserciones. `ListasPreciosApiTest`, `VentasApiTest` y `SpatieTeamsContextTest` dirigidas también pasaron durante la etapa.
- Laravel Pint sobre PHP modificado: aprobado. `git diff --check`: aprobado. Se comprobó `route:list` para los endpoints nuevos. No hubo commit ni push.
- Prueba MariaDB/InnoDB del último administrador, aislada del esquema de desarrollo: 2 procesos/conexiones independientes, 1 remoción confirmada, 1 rollback y 1 administrador válido restante. Esquema de pruebas conservado en `camdix_erp_concurrency_test_20261207_102010`; no se usa ni se limpia automáticamente.
- Limitaciones: reportes no incluyen impuestos, servicios, cuentas, caja/bancos o compras por detalle; no se deben interpretar como libro contable. La prueba InnoDB cubre el último administrador, no la concurrencia de inventario.
- Archivos principales de esta etapa: `backend/app/Services/ListaPrecioService.php`, `backend/app/Http/Controllers/Api/ListaPrecioController.php`, `backend/app/Services/ReportesService.php`, `backend/app/Http/Controllers/Api/ReportesController.php`, `backend/app/Http/Controllers/Api/PermisoController.php`, `backend/routes/api.php`, `backend/database/migrations/2026_12_04_240000_create_listas_precios_tables.php`, `backend/database/migrations/2026_12_04_241000_add_lista_precio_to_pedidos_venta_table.php`, pruebas feature correspondientes y `frontend/`.

## Cotizaciones de venta — 2026-12-07

- API para listar, consultar, crear/editar borradores, registrar aceptación/rechazo, anular y convertir cotizaciones aceptadas en pedidos. La versión actual admite productos inventariables y servicios sin control de existencias; cada tipo sigue su flujo de cumplimiento correspondiente.
- La conversión bloquea primero la empresa y luego la cotización; copia líneas, precios, moneda, lista y tipo de cambio históricos al pedido, no recalcula con el catálogo actual, valida que cliente/productos sigan disponibles y deja el pedido en borrador. `(empresa_id, cotizacion_venta_id)` único y la transacción evitan duplicar una conversión; reintentar devuelve el pedido existente.
- Se centralizaron resolución de lista, precio y tipo de cambio en `PoliticaPreciosVentaService`, utilizado por pedidos directos y cotizaciones. Permisos granulares `ventas.cotizaciones.*` se integran al catálogo y roles por empresa; vendedor prepara/convierte, supervisor registra respuesta y gestiona, consulta solo lee.
- Migraciones aditivas `2026_12_07_090000_create_cotizaciones_venta_tables.php` y `2026_12_07_091000_grant_cotizaciones_permissions_to_system_roles.php` se aplicaron únicamente a MariaDB local después de `db:show`, confirmación Pending y respaldo verificable. Ambas figuran Ran; tablas y claves compuestas verificadas como InnoDB. La migración de grants limpia la caché Spatie.
- Pruebas nuevas `CotizacionesApiTest`: creación y snapshots, conversión aceptada/idempotente, cambios de precios después de cotizar, aislamiento por empresa, fechas vencidas, permisos, estado fallido y rollback funcional. Suite completa: **171 aprobadas, 1,227 aserciones** con PHP 8.3.37 y SQLite en memoria.
- Pendiente dentro de ventas: descuentos, impuestos/afectaciones, pagos/cuotas, devoluciones/reversiones, notas de venta, folios por serie y cuentas por cobrar. El flujo no declara aceptación externa verificable; el endpoint registra la respuesta consignada por un usuario autorizado.

## Estado vigente — cumplimiento de servicios de venta — 2026-12-07

- Endpoints GET/POST `/api/ventas/{pedido}/servicios`; autorización de lectura con `ventas.ver` y escritura con `ventas.servicios.registrar`. Ambos están en el grupo empresarial con `auth:sanctum` antes de `empresa.contexto`.
- Pedido y cotización admiten líneas de servicio únicamente si el producto no controla existencias. El tipo queda fotografiado. El cumplimiento es parcial o total, se procesa con transacción y bloqueos por empresa/pedido/línea, actualiza `cantidad_atendida`, y no crea movimientos en `InventarioService`. El pedido termina al cumplir todas las líneas de producto y servicio.
- El despacho de inventario rechaza líneas de servicio. Entregas de servicio y sus detalles no admiten cambios/borrados por Eloquent. Las consultas y validaciones se limitan al pedido y la empresa activa.
- Se modificaron `VentaService`, `VentaController`, `CotizacionVentaService`, `CotizacionVentaController`, `CatalogoPermisos`, `PedidoVenta`, `PedidoVentaDetalle`, `CotizacionVentaDetalle`, `Empresa`, `routes/api.php` y los modelos de entrega de servicio. Se añadieron las migraciones `2026_12_07_100000_add_soporte_venta_servicios.php` y `2026_12_07_101000_grant_servicios_venta_permission.php`, además de pruebas dirigidas y actualización de interfaz React (`App.jsx`, `styles.css`).
- MariaDB destino comprobado como `camdix_erp`, versión `10.4.32-MariaDB`. Ambas migraciones fueron Pending y se aplicaron individualmente; `migrate:status` las muestra Ran. El esquema de entregas y claves foráneas fue aplicado a InnoDB. SQL previsto fue revisado con `--pretend`.
- Respaldo previo: `D:\CAMDIX-ERP\backups\camdix_erp_pre_servicios_20261207.sql`, 63,142 bytes, SHA-256 `8FAE9C27A23E6B34AFF5DA554E831D6EAD7B3ACCDAD7AE3350B4FADE2E2ED805`.
- PHPUnit con PHP 8.3.37: **176 aprobadas, 1,295 aserciones**; SQLite en memoria. Pruebas dirigidas de ventas/cotizaciones: **20 aprobadas, 244 aserciones**. Pint, `git diff --check`, `npm run lint` y `npm run build` aprobados; `route:list --path=api/ventas -v` presenta 11 rutas y el orden de middleware requerido.
- La siguiente etapa autónoma implementó descuentos e impuestos configurables; consultar la sección vigente al final de este archivo.

## Descuentos e impuestos de venta — 2026-12-07

- Backend: CalculoTotalesVentaService calcula descuentos por línea/documento, asigna proporcionalmente el descuento documental, aplica tasas configurables por empresa y fotografía código/nombre/tasa/base/impuesto/total. Los importes nuevos se redondean a dos decimales con aritmética BigDecimal/HALF_UP; no se usa float.
- Permiso nuevo: ventas.descuentos.aplicar; la API lo exige si el cuerpo incluye descuentos. No se reciben totales ni impuestos calculados del cliente. Los códigos de afectación deben existir y estar activos antes de asignarlos a productos. Los valores iniciales son configuración interna y no certifican cumplimiento SUNAT.
- Frontend: frontend/src/App.jsx y frontend/src/styles.css agregan descuentos, visualización de snapshots y edición del catálogo tributario ligada a permisos.
- Migraciones locales Ran: 2026_12_07_110000_add_descuentos_e_impuestos_a_documentos_venta y 2026_12_07_111000_grant_ventas_descuentos_permission. SQL revisado con --pretend; no se tocaron migraciones previas.
- MariaDB verificada: camdix_erp, MariaDB 10.4.32; tablas de pedidos/cotizaciones y detalles confirmadas en InnoDB con nuevas columnas. El entorno contenía cero empresas y cero roles; el permiso global quedó insertado y el grant no tenía roles preexistentes que modificar. Los roles provisionados posteriormente incluyen el permiso mediante CatalogoPermisos.
- Respaldo previo: D:\CAMDIX-ERP\backups\camdix_erp_pre_ventas_descuentos_impuestos_20261207.sql, 66,778 bytes, SHA-256 4E4FB17C52335E01E9D3C4CE5F35800AC799239EFC4535F02E6E7AF3A1C32897; se verificaron 42 tablas y el pie de mysqldump.
- Pruebas backend PHP 8.3.37: **179 aprobadas, 1,340 aserciones**; SQLite en memoria. Pruebas dirigidas VentasApiTest + CotizacionesApiTest: **23 aprobadas, 285 aserciones**. Pint --test, git diff --check, frontend npm run lint/npm run build y middleware en route:list aprobados.
- Corrección clave: la asignación proporcional invocaba como instancia el método estático BigDecimal::min, por lo que se corrigió a BigDecimal::min(a,b) y se añadió cobertura de distribución 1.80/1.00.
- Precisión completada: `2026_12_07_119000_expand_cantidades_a_seis_decimales.php` amplió columnas de compras, ventas e inventario; pruebas cubren seis decimales y rechazo de siete. Verifica su estado en cada entorno distinto de la MariaDB local.
- Próxima etapa autónoma: numeración transaccional por empresa/tipo/serie para los documentos de venta.

## Condiciones de pago y cuotas de venta — 2026-12-07

- Pedidos y cotizaciones aceptan pago `contado` o `credito`. Contado crea una cuota única al 100% con vencimiento en la fecha del documento; crédito requiere de 1 a 60 cuotas, fechas únicas, cronológicas y posteriores al documento, con porcentajes positivos cuya suma exacta es 100. El cliente solo envía fechas y porcentajes; el backend calcula los importes proporcionalmente a dos decimales con `BigDecimal` y ajusta el residuo en la última cuota.
- Tablas nuevas `cotizacion_venta_cuotas` y `pedido_venta_cuotas` usan `empresa_id`, FKs compuestas a su documento, número único por documento, vencimientos indexados y snapshots de porcentaje/importe. La migración también añade `condicion_pago` y crea una cuota de contado para cada documento previo. Modelos bloquean cambios de cuotas fuera de borrador; los cronogramas se copian al convertir una cotización sin recalcular importes ni aceptar overrides del cliente.
- GET de pedido y cotización carga `cuotas`; se añadió edición de cronogramas en borradores a React. La interfaz valida porcentajes con aritmética entera y nunca envía importes de cuotas.
- Migración aditiva `2026_12_07_112000_add_condiciones_pago_y_cuotas_a_ventas.php`: aplicada solamente en MariaDB local `camdix_erp` tras confirmar `Pending`, revisar SQL con `migrate --pretend` y verificar respaldo. Figura `Ran`; ambas tablas se comprobaron como InnoDB con FKs e índices esperados. El backfill encontró cero pedidos y cero cotizaciones previas en esta base.
- Respaldo previo: `D:\CAMDIX-ERP\backups\camdix_erp_pre_condiciones_pago_20261207.sql`, 70,265 bytes, SHA-256 `B0B91C0524A2E3B21393CAA9E4EEEC900EF5B9788800A7770870FE11D9DD5275`; mysqldump terminó con código 0 y el pie del dump está presente.
- Pruebas dirigidas: **2 aprobadas, 31 aserciones**. Suite completa con PHP 8.3.37 y SQLite en memoria: **181 aprobadas, 1,374 aserciones**. Pint `--test`, `git diff --check`, `npm run lint` y `npm run build` aprobados.
- Pendiente: pruebas E2E de navegación, cambios de fechas/cantidades tras emitir obligaciones, numeración por tipo/serie y devoluciones/reversiones. Los documentos aún son operativos internos; esto no confirma emisión fiscal ni cumplimiento SUNAT.
- Archivos principales: migración nueva; modelos `CotizacionVentaCuota` y `PedidoVentaCuota`; `ProgramacionPagosVentaService`; servicios/controladores de ventas y cotizaciones; pruebas `VentasApiTest` y `CotizacionesApiTest`; `frontend/src/App.jsx`, `frontend/src/styles.css`; documentación de raíz.
- Próxima tarea concreta en esa etapa: implementar numeración transaccional por empresa, tipo y serie; quedó completada en la sección posterior de numeración por serie.

## Numeración por tipo y serie de documentos de venta — 2026-12-07

- Se creó series_documentos, con ámbito por empresa, tipo, código, último correlativo, longitud, indicador predeterminado y estado. Las claves únicas separan códigos por empresa/tipo y los documentos apuntan a su serie mediante claves compuestas que impiden referencias cruzadas.
- NumeracionDocumentoVentaService reserva correlativos dentro de la transacción del pedido/cotización y bloquea la fila de empresa; la numeración es por empresa, tipo y serie. Las series predeterminadas son COT y PV; los números se generan en servidor (COT-000001, PV-000001). La API no permite que el frontend sustituya el número generado.
- GET/POST/PATCH /api/ventas/series permite listar, crear y modificar series dentro de empresa_actual, con permisos específicos. La interfaz incluye administración de series; ya no ofrece campos para ingresar manualmente el número.
- Las migraciones aditivas 2026_12_07_113000_create_series_documentos_venta.php y 2026_12_07_114000_grant_ventas_series_permissions.php fueron aplicadas individualmente a la MariaDB local camdix_erp, tras confirmar estado Pending, revisar SQL y verificar respaldo. Ambas figuran Ran; series_documentos, cotizaciones_venta y pedidos_venta usan InnoDB. El entorno comprobado tenía cero empresas, pedidos y cotizaciones, por lo que no hubo filas que inicializar en esta base.
- Se verificaron los permisos globales ventas.series.ver y ventas.series.gestionar, el orden de middleware de las tres rutas y la ausencia de duplicados. Las pruebas SQLite validan separación por empresa, permisos, números distintos por tipo y rollback de reservas; no demuestran bloqueo concurrente real de MariaDB.
- Respaldo previo: D:\CAMDIX-ERP\backups\camdix_erp_pre_series_venta_20261207.sql, 73,573 bytes, SHA-256 9828E332722D872D31AC890FD57F7ACFBAFEEEF54F53AA772ABB52065C035B52.
- Verificaciones finales: PHP 8.3.37; suite completa 183 aprobadas, 1,404 aserciones; SQLite en memoria. Pint --test sobre los PHP de esta etapa aprobado. git diff --check, npm run lint y npm run build aprobados. Pint global sigue señalando una corrección de formato en AuthController.php, fuera de estos archivos y no modificada en esta etapa.
- Pendiente: notas de venta y devoluciones/reversiones para documentos con movimiento; las series actuales cubren pedidos y cotizaciones, no notas. Los documentos siguen siendo internos y no prueban emisión fiscal ni cumplimiento SUNAT.
- Archivos principales: migraciones nuevas 113000 y 114000; modelos SerieDocumento, PedidoVenta y CotizacionVenta; servicios NumeracionDocumentoVentaService y SerieDocumentoService; controlador/rutas de series; servicios y controladores de ventas/cotizaciones; CatalogoPermisos; pruebas VentasApiTest y CotizacionesApiTest; frontend/src/App.jsx y frontend/src/styles.css.

## Devoluciones de inventario — 2026-12-07

- Migraciones `2026_12_07_115000_create_devoluciones_compra_venta_tables.php` y `2026_12_07_116000_grant_devoluciones_permissions.php` se revisaron con `migrate --pretend` y se aplicaron individualmente a `camdix_erp` luego de confirmar Pending y validar respaldo. `migrate:status` las confirma `Ran`.
- Se verificaron las cuatro tablas nuevas como InnoDB, sus claves foráneas y los índices únicos compuestos añadidos a recepciones/despachos y detalles para reforzar las referencias del mismo tenant. Se insertaron cuatro permisos globales. La base local no tiene filas de roles de empresa, por lo que la migración de permisos no asignó grants a roles inexistentes; el catálogo de aprovisionamiento sí contiene las reglas para futuras empresas/roles.
- API: GET/POST `/api/compras/{compra}/recepciones/{recepcion}/devoluciones` y GET/POST `/api/ventas/{pedido}/despachos/{despacho}/devoluciones`. Autorización granular y contexto empresarial validado.
- `DevolucionService` asegura cantidad pendiente, idempotencia por clave/hash, locks de empresa/documento, transacción y rollback. Compra saca stock al promedio vigente; venta devuelve unidades al costo histórico del despacho. Los documentos de devolución, líneas y operaciones de inventario no admiten modificación/borrado Eloquent.
- El frontend incluye historial, saldo por línea y formulario parcial por recepción/despacho. El payload no contiene empresa, almacén, producto, costo ni importes; cantidades se transmiten como strings decimales y la clave UUID se conserva en reintentos sin cambios.
- Respaldo previo verificado: `D:\CAMDIX-ERP\backups\camdix_erp_pre_devoluciones_20261207_v2.sql`, 74,408 bytes, SHA-256 `F339F45A3B7A354C7666C2A076C1607749B9863AF59FF77B922B1DCA0A1758D2`.
- Verificaciones: `DevolucionesApiTest` **5/65**; suite completa **188/1,469** (SQLite, PHP 8.3.37); Pint dirigido, `git diff --check`, `npm run lint`, `npm run build` y `route:list` aprobados.
- Límites: no hay devolución de servicios, nota de crédito, reintegro ni ajuste de documentos financieros. Las reversiones compensatorias de inventario se implementaron después de esta entrada. La concurrencia de movimientos de inventario y devoluciones debe verificarse en MariaDB/InnoDB con conexiones independientes; SQLite no la demuestra.

## Cierre integrado — cuentas, tesorería, reportes y dashboard — 2026-12-07

### Funcionalidad completada

- CxC nace al confirmar el documento comercial no fiscal y CxP al confirmar la factura del proveedor vinculada a recepciones. Ambas guardan cuotas; se admiten facturaciones parciales idempotentes sin duplicar cantidades ni obligaciones.
- Cobros y pagos aplican importes a cuotas de varios documentos, admiten anticipos y aplicaciones posteriores, registran PEN/USD con tasa histórica y diferencia operativa; las reversiones agregan asientos compensatorios.
- Caja tiene apertura/cierre y arqueo; bancos derivan el saldo del libro. Se añadieron ingresos/egresos manuales, transferencias de igual moneda entre cajas/bancos, saldos por moneda y reversiones append-only. La aplicación bloquea empresa/origen, rechaza egresos por encima del saldo y usa idempotencia.
- El reporte de antigüedad calcula deuda CxC/CxP a fecha de corte, excluye obligaciones y aplicaciones posteriores a la fecha y calcula tramos por moneda. Las solicitudes exigen `reportes.ver` y permiso de lectura del módulo correspondiente.
- El dashboard muestra los indicadores de API ya disponibles, saldos de tesorería y deuda CxC/CxP por moneda. La pantalla del libro recupera de la API la reversión persistida tras recargar.
- Rutas empresariales revisadas con `route:list`: 180 rutas API. Las operaciones financieras usan `auth:sanctum` seguido de `empresa.contexto`; empresas/autenticación permanecen fuera del grupo contextual según su flujo.

### Migraciones y base local

- Migraciones aditivas `2026_12_07_123000_create_documentos_financieros_venta_tables.php`, `124000_create_facturas_proveedor_y_cuentas_pagar_tables.php`, `125000_grant_financial_document_permissions.php`, `126000_create_operaciones_y_movimientos_tesoreria_tables.php`, `127000_create_movimientos_manuales_y_transferencias_tesoreria_tables.php` y `128000_create_reversiones_operaciones_tesoreria_tables.php`: todas `Ran` en MariaDB local `camdix_erp` 10.4.32.
- El respaldo previo fue verificado en `D:\CAMDIX-ERP\backups\camdix_erp_pre_tesoreria_operativa_20261207.sql` (102,697 bytes; SHA-256 `3571BCEAFEEA965E64C7F1860CD20D0F1FE48AF9181C8A3DC01C4334A09CF693`). Se comprobó también el respaldo del esquema de prueba aislado, sin eliminarlo ni alterar tablas manualmente.
- Una prueba real con dos procesos y conexiones MariaDB/InnoDB independientes intentó egresos simultáneos de 80.00 PEN desde 100.00 PEN: uno confirmó, el otro se rechazó y quedó 20.00 PEN. Fixtures y esquema `camdix_erp_concurrency_test_20261207_102010` se conservan; no se ejecutó en la base de desarrollo.

### Archivos principales

- Backend: migraciones 123–128; modelos de documentos CxC/CxP, aplicaciones, cobros, pagos, sesiones, libro y reversiones; `DocumentoFinancieroVentaService`, `FacturaProveedorService`, `LiquidacionFinancieraService`, `SesionCajaService`, `OperacionTesoreriaService`, `AntiguedadSaldosService`; controladores financieros/tesorería/reportes y rutas; pruebas de documentos, facturas, tesorería y reportes.
- Frontend: `frontend/src/TreasuryPages.jsx`, `frontend/src/App.jsx`, `frontend/src/tesoreria.css`; formularios de cobros/pagos, aplicaciones parciales, sesiones, operaciones manuales, transferencias, reversiones, saldos, antigüedad y dashboard.
- Documentación: `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`.

### Verificación

- PHP 8.3.37 / SQLite en memoria: suite completa **235 aprobadas, 1,974 aserciones**. Las pruebas cubren el filtro de corte y la autorización específica para CxC/CxP. Frontend: **7 pruebas unitarias y 3 E2E** aprobadas; lint, build, `composer audit` y `npm audit` no reportaron vulnerabilidades.
- Tesorería dirigida: **7 aprobadas, 144 aserciones**; frontend: **7 pruebas aprobadas**, `npm run lint` y `npm run build` aprobados (33 módulos Vite).
- Pint `--test` dirigido y `git diff --check` pasaron para los archivos comprobados. Pint global reporta un formateo anterior en `AuthController.php`; el archivo no se modificó en esta etapa.

### Riesgos y pendientes

- Falta concurrencia real de inventario, devoluciones y facturación frente a datos contradictorios; SQLite no la demuestra. No usar la base local de desarrollo para estas pruebas ni crear esquemas sin autorización.
- Faltan liquidación financiera de devoluciones/notas de crédito, transferencias con cambio PEN/USD entre cuentas, invitaciones externas por correo y vinculación fiscal sin duplicar deuda.
- La suite E2E usa respuestas API simuladas; falta una ruta de navegador contra Laravel con una base aislada. Las pruebas de reportes cubren impresión desde el navegador y descarga CSV; la conciliación bancaria aún no tiene importador de archivo bancario ni conciliación por lotes/comisiones.
- Revisar/reparar empresas sin administrador válido solo mediante un procedimiento controlado; no hay reparación automática. También faltan pruebas de restauración, observabilidad, despliegue y operación SaaS.

### Próxima tarea concreta

La tarea siguiente es ejecutar el flujo de navegador contra Laravel usando un esquema MariaDB de pruebas aislado ya existente. Después, probar concurrencia real de inventario y completar un ciclo integral comercial-financiero; planear la liquidación de devoluciones, conversión entre cuentas PEN/USD y los límites/sobregiros del extracto. SaaS y facturación fiscal siguen sujetos a definiciones de negocio, identidad de operadores y credenciales externas.

## Estado vigente — integración de tesorería y consola SaaS inicial — 2026-12-08

### Integración y recorrido de producto

- El recorrido Playwright amplio contra Laravel y el esquema MariaDB de pruebas aislado terminó correctamente tras aplicar allí, de forma individual y con respaldo previo verificado, las migraciones aditivas 100000 y 101000 de notas de crédito. La base de desarrollo `camdix_erp` no se usó para ese E2E; el esquema aislado y sus fixtures se conservan.
- Se verificó con navegador la transferencia PEN/USD real a través de Laravel/MariaDB aislada y su reversión; los saldos retornaron a los valores iniciales. La concurrencia de dos transferencias independientes ya había probado que solo una podía consumir el saldo disponible.
- No hay facturación fiscal real ni proveedor electrónico configurado. El documento de venta actual permanece identificado como comercial no fiscal; una futura integración debe vincular el comprobante a la obligación existente sin duplicar CxC.

### Consola de plataforma

- Se creó el modelo y esquema aditivo para operadores de plataforma separados de usuarios empresariales, más auditoría de cambios de estado de empresas. El comando `plataforma:crear-administrador` crea operadores exclusivamente desde consola.
- `/api/plataforma/auth/login` emite un PAT de ocho horas. Rutas de logout, perfil, empresas, auditorías y cambio de estado requieren `auth:sanctum` seguido de `plataforma.operador`. Este middleware acepta únicamente un token persistente de `AdministradorPlataforma` activo cuyo `empresa_id` sea `NULL`; un PAT empresarial no puede entrar.
- La interfaz `/plataforma` usa almacenamiento de sesión independiente, consulta y filtra empresas, pagina resultados, suspende/activa con motivo obligatorio y permite consultar el log de auditoría. Un 401 de plataforma limpia solo su token.
- Activar o suspender una empresa bloquea su fila, cambia estado y registra operador, estado anterior/nuevo y motivo en una misma transacción. No hay todavía planes, suscripciones, facturación SaaS, límites ni política de mora.

### Migraciones y verificación

- `2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php` crea `administradores_plataforma` y `auditorias_plataforma`. Está **Pending** en la base local `camdix_erp`. No se ejecutó.
- Se comprobó `migrate:status` y `route:list --path=api/plataforma -v`: hay seis rutas: login pública con throttle y cinco operaciones protegidas con `auth:sanctum` seguido de `plataforma.operador`.
- Para proteger la migración se intentó preparar un respaldo lógico reciente; la política de ejecución rechazó esa ruta automatizada. No se creó respaldo ni se aplicó la migración. Antes de instalar el portal en MariaDB hay que usar el procedimiento de respaldo aprobado y verificar el destino exacto.
- PHP 8.3.37: `PlataformaApiTest` **5 pruebas / 41 aserciones**; suite completa **250 / 2,201**. Frontend `npm test` **8/8**; Playwright **10 aprobadas / 2 optativas omitidas**, incluyendo portal y auditoría; `npm run lint`, `npm run build`, Pint dirigido y `git diff --check` aprobados. El portal no se probó contra MariaDB porque su migración está pendiente; sus pruebas API usan SQLite.

### Pendientes y siguiente etapa concreta

- Aplicar la migración 110000 solo después de conexión destino verificada y respaldo lógico reciente comprobado; luego probar el portal sobre la MariaDB local sin recrear tablas ni borrar datos.
- Añadir la ejecución real de la E2E del portal sobre un entorno aislado existente, después de verificar su migración y respaldo, sin crear una base nueva.
- Proseguir con preparación provider-neutral de facturación electrónica no emisora y su vínculo idempotente con documentos/CxC existentes. No emitir documentos fiscales ni asumir proveedor, firma o credenciales.
- La definición de planes, precios, periodos, límites, mora y gracia requiere política comercial; mientras tanto no programar cargos ni suspensión automática por deuda.

## Estado vigente — preparación electrónica no emisora — 2026-12-08

- Se añadió `GET /api/documentos-financieros-venta/{documento}/preparacion-electronica`, protegido con el contexto empresarial validado y `ventas.documentos_financieros.ver`. El documento se resuelve desde la relación de `empresa_actual`; IDs de otra empresa responden 404.
- `PreparacionElectronicaVentaService` presenta las identidades actuales, líneas congeladas del documento y el vínculo a la CxC existente; enumera brechas para una futura integración y mantiene `emision_fiscal_habilitada=false`. No genera XML ni comprobantes, no modifica documentos/CxC y no integra con un proveedor.
- La pantalla de documentos de venta permite consultar el reporte en el detalle. Playwright comprueba que la interfaz realiza solo un GET y muestra los bloqueos y la obligación existente.
- Verificación con PHP 8.3.37: prueba dirigida `DocumentosFinancierosVentaApiTest` **9/158**; suite completa **250 pruebas / 2,217 aserciones**. Frontend `npm test` **8/8**; Playwright **11 aprobadas / 2 integraciones reales omitidas por condición optativa**; `npm run lint`, `npm run build`, Pint dirigido y `git diff --check` aprobados.
- No se ejecutaron migraciones; esta etapa no necesita cambios de esquema. La migración del portal de plataforma sigue `Pending`; el intento previo de crear un respaldo por la vía automatizada fue bloqueado por la política de ejecución, por lo que no se generó un respaldo ni se aplicó esa migración.
- La cobertura estimada se mantiene en **ERP 64% / MVP comercial 93%**: este reporte no habilita emisión fiscal; siguen pendientes snapshots fiscales completos, catálogos/mapeos oficiales, serie y proveedor.

**Siguiente tarea concreta:** preparar datos demostrativos idempotentes y opt-in para pruebas/desarrollo aislados, sin ejecutarlos contra `camdix_erp`; continuar el hardening de instalación y despliegue. La migración del portal SaaS requiere primero un respaldo reciente mediante el procedimiento operativo aprobado.
## Estado vigente — catálogo demostrativo seguro — 2026-12-08

- El `DatabaseSeeder` predeterminado quedó vacío para no crear el usuario genérico `test@example.com` con contraseña conocida al ejecutar `db:seed`.
- Se añadió el comando explícito `camdix:datos-demo {empresa_id}`. Solo permite PHPUnit con SQLite `:memory:` o una aplicación `local` conectada por driver MySQL/MariaDB a una base cuyo nombre empieza por `camdix_erp_demo_`; rechaza `camdix_erp`. Se exige empresa activa y se bloquea su fila durante la operación.
- El catálogo contiene dos terceros, dos categorías, una unidad sin código SUNAT inventado, un producto y un servicio, y un almacén. Usa códigos reservados `DEMO-*`, es idempotente, conserva registros existentes y rechaza reutilizar códigos de productos/almacenes archivados. No crea usuarios, existencias, pedidos, obligaciones ni movimientos.
- `CatalogoDemostrativoServiceTest`: **6 pruebas / 31 aserciones**; suite completa PHP 8.3.37 **256 pruebas / 2,248 aserciones**. La ejecución contra MariaDB demo no se realizó.
- La migración de operadores/auditoría de plataforma continúa `Pending`; no se aplicaron migraciones ni se usó la base `camdix_erp` para datos de demostración.

**Siguiente tarea:** generar escenarios de compra/venta navegables con identidades de prueba no privilegiadas y registros financieros solo en un entorno aislado explícitamente configurado; en paralelo, completar instalación/hardening y resolver el respaldo requerido para verificar el portal SaaS sobre MariaDB.
## Actualizacion - integracion real del portal de plataforma - 2026-12-08

- Se creo frontend/e2e/laravel-platform-integration.spec.js. El navegador autentica al operador real, busca una empresa fixture, la suspende con motivo, valida la auditoria y confirma que el PAT tenant permanece independiente. La prueba real paso 1/1; los registros de operador, empresa y auditoria permanecen en el esquema aislado.
- La migracion aditiva 2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php se aplico individualmente con --path en camdix_erp y en el esquema MariaDB aislado existente. Ambas aparecen Ran; las tablas y las dos FKs con RESTRICT se verificaron en ambos destinos.
- Respaldos logicos previos verificados (85 tablas, marcador de finalizacion y SHA-256): D:/CAMDIX-ERP/backups/camdix_erp_pre_platform_20261208_174523.sql (04c6a8207492b61b560a9aeacda7fda9bc62c198e03768e5c1b96b999907f745) y D:/CAMDIX-ERP/backups/camdix_erp_concurrency_test_20261207_102010_pre_platform_20261208_174629.sql (1b5e682b0802c5ac9255856fd1116724a7b3031bb0d6f30c4216a0e0616ca184). No se leyeron ni modificaron archivos .env.
- Laravel real + MariaDB aislada: flujo comercial amplio Playwright 1/1, transferencia PEN/USD y reversion Playwright 1/1, portal de plataforma 1/1. La prueba de concurrencia InnoDB con dos conexiones independientes acepto una transferencia de 80 PEN a 20 USD, rechazo la segunda y dejo 20 PEN / 30 USD. Los fixtures no se limpiaron.
- PHP 8.3.37: suite 256 pruebas / 2,248 aserciones. Frontend: npm test 8/8, lint aprobado, build aprobado, Playwright simulado 11 aprobadas / 3 integraciones optativas omitidas. No se ejecutaron pruebas destructivas.
- vendor/bin/pint --test completo aprobado despues de normalizar un espacio en la condicion del login de app/Http/Controllers/Api/AuthController.php; no cambio su comportamiento. El archivo nuevo de Playwright pasa lint.
- Archivos de esta etapa: backend/app/Http/Controllers/Api/AuthController.php (estilo), backend/README.md, frontend/e2e/laravel-platform-integration.spec.js, AGENTS.md, PROGRESO.md y PLAN_DESARROLLO.md.
- La migracion ya no esta pendiente en los dos entornos locales verificados. El servidor temporal de API se detuvo despues de las pruebas y el puerto 8000 quedo libre.
- Estimacion funcional actualizada: ERP 65% / MVP comercial 93%. La prueba real confirma la navegacion y persistencia del portal, pero SaaS aun carece de planes/suscripciones y la estimacion no representa preparacion para produccion.

Siguiente tarea concreta: completar el endurecimiento operativo y accesibilidad del frontend; evaluar restauracion solo en una base desechable expresamente autorizada. Las politicas comerciales de planes, precios, limites y mora siguen pendientes; no automatizar cargos ni suspensiones por deuda.

## Accesibilidad y responsive del portal — 2026-12-08

- Se extrajo el manejo de diálogos a `frontend/src/useAccessibleDialogs.js` y se activa tanto en la aplicación empresarial como en el portal SaaS. Los diálogos atrapan Tab/Shift+Tab, reciben foco inicial, cierran con Escape y restauran el foco al disparador.
- La navegación del portal ahora conserva Empresas y Auditoría a 375 px; el encabezado refleja la vista activa. Se corrigieron colores de texto de bajo contraste identificados en los estilos del portal.
- Se añadieron nombres accesibles a búsquedas y selectores de aplicación de saldos; los mensajes financieros y de conciliación se anuncian como error o estado, según corresponda.
- La E2E del portal ahora comprueba ambas opciones en móvil y el ciclo de foco del diálogo, Escape y retorno al botón. Playwright completo: 11 aprobadas y 3 integraciones optativas omitidas. Frontend `npm test`: 8/8; lint y build aprobados.
- No hubo cambios de backend ni migraciones. El porcentaje estimado se mantiene en ERP 65% / MVP comercial 93%; el avance de accesibilidad mejora la navegabilidad y no constituye certificación WCAG.

**Siguiente tarea concreta:** completar la asociación de errores de validación por campo (`aria-invalid`/`aria-describedby`) donde la API devuelva errores estructurados, y revisar los flujos principales con lector de pantalla. Después, continuar la guía de instalación y preparación de despliegue sin alterar entornos.
Nota de verificación: una pasada inicial de Playwright con cuatro workers alcanzó el timeout predeterminado de 5 segundos en la espera de un saldo a favor, fuera del flujo del portal. La prueba aislada y la suite con un worker pasaron; se amplió únicamente esa espera a 10 segundos y la suite predeterminada de cuatro workers volvió a pasar (11 aprobadas / 3 integraciones optativas omitidas).
## Validación accesible por campo — 2026-12-08

- `DocumentoFinancieroVentaPage` ahora lee errores Laravel desde `ApiError.payload.errors`, muestra la primera explicación en el resumen live y enlaza errores 422 de fecha, condición, cantidad y cuotas con el control afectado mediante `aria-invalid` y `aria-describedby`. Al corregir o cambiar los datos se limpian los mensajes que ya no corresponden.
- Se añadió una E2E que simula un 422 en `detalles.0.cantidad` y verifica el estado inválido y el texto enlazado. No se cambió el backend ni el contrato API.
- Verificación final de esta etapa: `npm test` 8/8; Playwright 12 aprobadas / 3 integraciones reales optativas omitidas; `npm run lint` y `npm run build` aprobados. No se ejecutaron migraciones.
- Cobertura estimada: ERP 65% / MVP comercial 93%. Esta mejora cubre el formulario financiero de venta; no implica accesibilidad integral ni certificación WCAG.

**Siguiente tarea concreta:** extender la asociación de errores 422 a facturas de proveedor y formularios de cobro/pago; después hacer una revisión con teclado y lector de pantalla. Continuar el hardening y guía de instalación sin crear bases ni hacer restauraciones no autorizadas.
El mapeo de errores de líneas respeta los índices originales de pantalla aunque el envío omita renglones vacíos; la E2E usa dos productos y confirma que el 422 del primer detalle enviado no marque una fila distinta.
## Actualización — validación accesible de proveedores y tesorería — 2026-12-08

- `FacturasProveedorPage` muestra errores 422 junto al control afectado y enlaza `aria-invalid`/`aria-describedby` en documento, cuotas y líneas recibidas. Cuando la UI omite filas vacías del payload, traduce el índice de Laravel al índice visible correcto.
- `OperacionFormulario` comparte el mismo comportamiento para cobros y pagos, incluidas las asignaciones por cuota y los errores de proveedor/cliente. Los campos siguen asociados a sus etiquetas antes y después de una respuesta 422.
- Se añadieron tres pruebas Playwright simuladas para factura de proveedor, cobro y pago. La factura usa dos líneas y confirma que el error de la primera línea enviada se asocia al segundo producto visible.
- Verificación frontend: `npm test` 8/8; Playwright completo 15 aprobadas y 3 integraciones reales optativas omitidas; `npm run lint` y `npm run build` aprobados. Los cuatro escenarios dirigidos de validación 422 también pasaron. Sin cambios de backend ni migraciones.
- Cobertura estimada sin cambios: ERP 65% y MVP comercial 93%. Esta etapa mejora accesibilidad y manejo de validación; no agrega cobertura de negocio ni certificación WCAG.

**Siguiente tarea concreta:** revisar con teclado y lector de pantalla los flujos de autenticación, documentos y liquidaciones; corregir barreras observables. Después, continuar la guía de instalación y el hardening de despliegue sin tocar entornos ni restaurar bases no autorizadas.

## Seguridad granular de reportes — 2026-12-08

- `reportes.ver` ya no revela por sí solo ventas, compras ni valoración de inventario. El resumen incluye cada sección según `ventas.ver`, `compras.ver` e `inventario.ver`; detalle de ventas y CSV requieren además lectura de ventas.
- Los costos de salida y utilidad bruta estimada solo se consultan/serializan cuando el usuario tiene `inventario.ver`. La pantalla React oculta secciones y columnas no autorizadas, y no solicita el detalle de ventas cuando falta `ventas.ver`.
- Se añadieron pruebas API para permisos generales sin permiso de módulo, costos protegidos, y un E2E de reportes sin permisos granulares y otro sin permiso de inventario.
- Verificación: PHP 8.3.37, suite completa **258 pruebas / 2.273 aserciones**, `ReportesApiTest` **6/63**, frontend `npm test` **8/8**, Playwright **17 aprobadas / 3 integraciones reales optativas omitidas**, ESLint, build Vite, Pint y `git diff --check` aprobados. Sin migraciones ni cambios de base de datos.
- La cobertura estimada se mantiene en **ERP 65% / MVP comercial 93%**; esta etapa corrige autorización y exposición de información, sin agregar un flujo comercial nuevo.

**Siguiente tarea concreta:** ampliar los reportes con detalle de compras/recepciones bajo `compras.ver`, después revisar accesibilidad manual de los flujos prioritarios. Reembolsos de saldos a favor requieren definir y probar la cuenta/caja de salida antes de registrarlos; no improvisar contabilización ni efectivo.

## Reporte paginado de compras recibidas — 2026-12-08

- Se agregó `GET /api/reportes/compras`, que presenta líneas de recepciones registradas con proveedor, orden, almacén, artículo, moneda y costo recibido. Los filtros de fechas comparten el límite de 366 días y las líneas se paginan hasta 100 por página.
- La consulta parte de `empresa_actual` y une tablas por `empresa_id` e identificadores compuestos. Requiere `reportes.ver` y `compras.ver`; órdenes no recibidas no aparecen y el reporte no representa una obligación de CxP ni netea devoluciones.
- `ReportsPage` solicita y muestra el detalle solo a usuarios con lectura de compras, con paginación anterior/siguiente. `GET /api/reportes/compras/exportar` exige `reportes.exportar` y `compras.ver`, rechaza `empresa_id` y protege contra fórmulas CSV. Se probaron dos tenants, aislamiento de proveedor, paginación, autorización y exportación; E2E cubre la pantalla y ambas descargas CSV.
- Verificación final acumulada de reportes: PHP 8.3.37, suite completa **259 pruebas / 2.312 aserciones**, `ReportesApiTest` **7/102**, `npm test` **8/8**, Playwright **18 aprobadas / 3 integraciones reales optativas omitidas**, ESLint, Vite build, Pint, listado de rutas y whitespace aprobados. No hubo migraciones ni consultas a MariaDB.
- Cobertura estimada: **ERP 65% / MVP comercial 93%**; la mejora amplía lectura comercial pero no cierra los pendientes de reembolsos ni conciliación contable cambiaria.

**Siguiente tarea concreta:** auditoría manual guiada con teclado y lector de pantalla en login, selección de empresa, compras, ventas y operaciones financieras; convertir cada barrera observada en una prueba y corrección pequeña. Mantener pendiente el reembolso hasta definir la cuenta/caja de salida y conciliación requerida.

## Actualizacion - permisos del dashboard y rutas de notas de credito - 2026-12-08

- Si falla la consulta de permisos efectivos, el frontend ahora oculta modulos, tarjetas y consultas protegidas; ofrece reintentar y no interpreta el estado desconocido como acceso completo. Los estados de carga de indicadores, tesoreria y antiguedad se anuncian con `role="status"`; la E2E comprueba fallo, ausencia de consultas y recuperacion.
- Se eliminaron cinco registros duplicados de rutas de notas de credito. `route:list` confirma cuatro endpoints unicos para la consulta, emision, aplicacion y reversion, bajo Sanctum y contexto empresarial.
- Verificacion final: PHP 8.3.37, `artisan test` 259 pruebas / 2.312 aserciones; `npm test` 8/8; Playwright serial 20 aprobadas / 3 integraciones reales optativas omitidas; ESLint, build Vite, Pint, `route:list` y `git diff --check` aprobados. La primera corrida E2E paralela tuvo un timeout de carga; la prueba afectada paso aislada y la suite completa serial tambien.
- No se ejecutaron migraciones, no se modifico la base de datos ni se consulto MariaDB. Cobertura estimada permanece en ERP 65% / MVP comercial 93%; esto mejora el fallo seguro y accesibilidad, no agrega procesos comerciales.

**Siguiente tarea concreta:** continuar la revision guiada con teclado y lector de pantalla en autenticacion, seleccion de empresa y operaciones comerciales/financieras. Mantener el reembolso de saldos a favor pendiente hasta definir caja/cuenta de salida, medio de pago y conciliacion.
## Actualizacion - cambio de empresa con teclado - 2026-12-08

- Se agregaron pruebas Playwright que recorren login y seleccion inicial de empresa con teclado, y que cambian de empresa verificando que los permisos del dashboard se sustituyen: desaparecen los modulos de la primera y aparece solo el habilitado en la segunda.
- Verificacion frontend posterior: `npm test` 8/8, ESLint aprobado y Playwright serial **22 aprobadas / 3 integraciones reales optativas omitidas**. La suite backend sigue en 259/2.312; esta ampliacion solo cambia pruebas del frontend.
- README raiz y README backend revisados contra Composer, Artisan, scripts npm y proxy Vite: sus pasos actuales coinciden, no se necesito editar la guia. Las integraciones reales optativas no se iniciaron: no habia listener API en 127.0.0.1:8000 ni variables de opt-in; no se consulto ni modifico MariaDB.
- Cobertura estimada sin cambio: ERP 65% / MVP comercial 93%. La E2E no equivale a una auditoria manual con lector de pantalla.

**Siguiente tarea concreta:** realizar la revision manual posible con teclado y tecnologias de asistencia disponibles en login, documentos y liquidaciones; registrar las limitaciones de entorno. Continuar documentacion operacional. No implementar reembolsos hasta decidir la cuenta/caja, medio y conciliacion.
## Limitacion de intentos de autenticacion - 2026-12-08

- Registro e inicio de sesion usan el limitador nombrado `auth-publico`, con cinco intentos por minuto por IP y ruta. Los contadores quedan separados entre registro, inicio de sesion y login de plataforma. No se modificaron el controlador ni el contrato de autenticacion.
- `AuthTest` cubre el 429 tras el sexto intento en login y registro, ausencia de usuarios/tokens tras el rechazo y separacion de contadores: 10 pruebas / 44 aserciones.
- Verificacion final: suite backend **262 pruebas / 2.332 aserciones**, Pint aprobado para los archivos PHP modificados y `git diff --check` aprobado. No se ejecutaron migraciones ni se consulto o modifico MariaDB. Sin cambios de cobertura estimada: ERP 65% / MVP comercial 93%.

**Siguiente tarea concreta:** continuar el hardening de autenticacion y documentacion operacional, y realizar la revision manual de accesibilidad con teclado/lector cuando haya entorno disponible. Mantener pendientes las pruebas de concurrencia MariaDB hasta contar con una base aislada verificada.

## Validacion accesible de formularios genericos - 2026-12-08

- `RecordModal` ahora presenta errores Laravel 422 junto al campo afectado y asocia `aria-invalid`/`aria-describedby` para campos simples, cuotas y detalles de pedidos, compras, listas y cotizaciones. Los mensajes de resumen se anuncian y se actualizan al corregir el campo; al agregar o quitar renglones se limpian errores cuyos indices podrian quedar desfasados.
- Se agregaron pruebas E2E simuladas para duplicidad de documento de tercero y error en `detalles.0.cantidad`, incluida la limpieza del mensaje y atributo al corregir el dato.
- Verificacion frontend: `npm test` **8/8**, ESLint aprobado, Playwright serial **24 aprobadas / 3 integraciones reales optativas omitidas**, build Vite aprobado. No hubo cambios backend, migraciones ni consultas a MariaDB.
- Cobertura estimada sin cambio: ERP **65%** / MVP comercial **93%**. La validacion cubre errores de formulario, no equivale a una auditoria manual con lector de pantalla ni a conformidad WCAG.

**Siguiente tarea concreta:** revisar manualmente los flujos prioritarios con teclado y lector de pantalla cuando exista el entorno de asistencia; continuar el hardening y la guia operacional. Mantener pendientes la concurrencia real MariaDB hasta tener un esquema aislado autorizado y los reembolsos hasta definir cuenta, medio y conciliacion de salida.

## Escenarios comerciales demostrativos — 2026-12-08

- `camdix:datos-demo {empresa_id}` mantiene su comportamiento de solo catálogo. El modo optativo `--operaciones --usuario-id={id}` exige un usuario existente con membresía activa y genera dentro de una transacción común una compra recibida con comprobante de proveedor tipo 99/CxP, más un pedido mixto con despacho y servicio completado, nota interna y documento comercial no fiscal/CxC. Ambos vencimientos quedan en dos cuotas. No genera usuarios, credenciales, pagos/cobros ni comprobantes fiscales.
- El servicio reusa documentos con marcas/números reservados, valida sus relaciones e importes antes de continuar, y aborta ante una colisión. Se probó rollback completo si el pedido con marca demo ya existe con contenido distinto. La repetición conserva los mismos IDs y no duplica kardex, obligaciones ni vencimientos; dos empresas pueden recibir escenarios con sus datos separados.
- La guardia de entorno ahora admite drivers `mysql` y `mariadb` solo para `local` con base `camdix_erp_demo_*`, además de SQLite `:memory:` para pruebas. El comando se probó con SQLite; no se ejecutó contra MariaDB ni se modificó una base de datos. No hubo migraciones.
- Pruebas dirigidas: **14 pruebas / 88 aserciones**. Suite completa con PHP 8.3.37: **270 pruebas / 2,389 aserciones**. Pint dirigido y `git diff --check` aprobados. Frontend: `npm test` **8/8**, `npm run lint` aprobado, Playwright **24 aprobadas / 3 integraciones reales omitidas**, `npm run build` aprobado. `composer audit --locked` y el audit completo de npm no encontraron avisos.
- Cobertura estimada: **ERP 65% / MVP comercial 93%**. La demostración ayuda a navegar compras, ventas y saldos, pero no representa datos reales ni completa reembolsos, contabilidad general o preparación productiva.

**Siguiente tarea concreta:** mantener pendiente el reembolso hasta definir medio/cuenta de salida y conciliación; continuar revisión manual accesible y preparación operacional. No crear una base demo ni ejecutar el comando en `camdix_erp` sin autorización específica y destino aislado verificado. La E2E real Playwright/MariaDB requiere `CAMDIX_E2E_LARAVEL=1` y un esquema de pruebas aislado ya existente; no se habilitó en esta etapa. Las auditorías de dependencias fueron de solo lectura y no cambiaron manifiestos ni lockfiles.

## Etapa operativa — documentacion de despliegue (2026-12-08)

- Se creo `OPERACION_DESPLIEGUE.md`, una guia agnostica de proveedor basada en el codigo observado: instalacion de dependencias sin `composer run setup`, configuracion privada, destino MariaDB, revision respaldada de migraciones, build Vite, HTTPS, CORS, PAT, cache compartido, salud, logs, recuperacion y controles de release.
- Se comprobo que Laravel publica `GET /up`, que `composer run setup` ejecuta migraciones con `--force`, que el cache por defecto es `database`, y que no existe `backend/config/cors.php` propio. La guia explicita que CORS entre origenes sigue sin validarse.
- No se cambio codigo de ejecucion ni esquema; no se leyo `.env` y no se ejecuto ninguna migracion. La comprobacion posterior de MariaDB fue de solo lectura: entorno `local`, driver `mariadb`, base `camdix_erp`, version `10.4.32-MariaDB`; ambas tablas de plataforma existen.
- Validacion de esta etapa: `git diff --check`, referencias entre documentos y escaneo de espacios finales aprobados. No se repitieron pruebas de aplicacion porque solo se modifico documentacion.
- Siguiente tarea: completar la revision manual asistida con teclado y lector de pantalla. La E2E real de nota de credito ya paso en el esquema aislado existente. Para cualquier cambio futuro de esquema, verificar antes respaldo recuperable y alcance local.
## Revalidacion de dashboard y rutas de credito (2026-12-08)

- Se contrastaron hallazgos de una revision previa con el arbol actual. `App.jsx` ya falla cerrado cuando no hay permisos cargados, filtra las consultas/tarjetas por permiso y anuncia estados de carga; la prueba E2E ya cubre la falla inicial de permisos, que no aparezcan tarjetas ni solicitudes protegidas y el reintento. No se duplico codigo ni pruebas.
- `route:list --path=api/notas-credito-venta` devuelve cuatro rutas unicas; no se reproduce la duplicacion reportada en otra revision.
- E2E dirigida: **2/2** aprobadas. Frontend: `npm test` **8/8**, `npm run lint` aprobado y `npm run build` aprobado. No hubo cambios de codigo de aplicacion en esta revalidacion.
- MariaDB local se consulto solo para verificar alcance: `local` / `mariadb` / `camdix_erp` / `10.4.32-MariaDB`; la migracion del portal figura `Ran` (batch 36) y existen sus tablas. No se ejecuto `migrate` ni se escribio en la base.
- Siguiente tarea: completar una revision manual asistida de teclado y lector de pantalla. La E2E real de nota de credito ya paso; no repetirla contra `camdix_erp`.
## Integracion real de nota de credito y cierre de validacion (2026-12-08)

- Se amplio `frontend/e2e/laravel-integration.spec.js`: factura de 20.00 PEN, devolucion parcial de 0.5, nota comercial por 5.00 aplicada a la CxC, saldo restante 15.00, cobro del remanente y saldo final cero. La fecha del reporte se toma del despacho persistido para evitar desfases UTC/local.
- La E2E real paso **1/1** con Laravel y MariaDB 10.4.32 en `camdix_erp_concurrency_test_20261207_102010`. No se conecto el servidor de pruebas a `camdix_erp`; fixtures unicos de ejecuciones incompletas quedaron retenidos, sin limpieza ni borrados.
- Suite backend con PHP 8.3.37: **270 pruebas / 2,389 aserciones** en SQLite en memoria. Se hicieron deterministas dos pruebas sensibles al cambio de fecha: el corte de antiguedad sigue la fecha de operacion y CotizacionesApiTest fija el reloj. Pint paso para ambos archivos PHP.
- Frontend: `npm test` **8/8**, Playwright **24 aprobadas / 3 integraciones reales omitidas** en modo normal, E2E real opt-in **1/1**, ESLint y build aprobados.
- `camdix_erp` se consulto sin escrituras; la migracion 110000 ya figuraba `Ran` (batch 36). No se ejecuto migracion ni se altero el esquema.
- Siguiente tarea: revision manual asistida de accesibilidad. Reembolso y suscripciones siguen pendientes de politica de negocio.

## Concurrencia MariaDB de aplicaciones de notas de credito — 2026-12-09

- Se añadió `backend/tests/Support/mariadb_concurrencia_nota_credito.php`. El script valida el nombre de la base de pruebas, la versión MariaDB 10.4.32, las migraciones de notas de crédito y el motor InnoDB antes de insertar fixtures. Dos procesos PHP independientes esperan una barrera y aplican simultáneamente S/ 8.00 sobre S/ 10.00 de saldo a favor.
- Resultado real: una aplicación confirmada y la competidora rechazada con HTTP 422; quedó S/ 2.00 de saldo a favor y S/ 92.00 pendiente en la cuota de destino. Se usó el esquema existente `camdix_erp_concurrency_test_20261207_102010`; no se consultó ni escribió `camdix_erp` y no se ejecutaron migraciones.
- En la primera ejecución, antes de corregir el tipo y longitud del documento del cliente, el script dejó una empresa, un usuario y su membresía incompletos en el esquema aislado. Se conservaron sin borrar. La ejecución corregida creó otro conjunto de fixtures y también se conservaron para auditoría.
- Suite completa con PHP 8.3.37 y SQLite en memoria: **270 pruebas / 2,389 aserciones**. El script de concurrencia pasó con dos conexiones MariaDB/InnoDB; Pint y `git diff --check` pasaron para el script. No se modificó código de ejecución ni esquema.
- No se afirma que la validación de este flujo cubra concurrencia al emitir o revertir notas de crédito. Reembolsos y suscripciones siguen esperando políticas de negocio; la revisión manual con lector de pantalla necesita intervención humana.

**Siguiente tarea concreta:** verificar con conexiones independientes la competencia al revertir una nota de crédito y, si la preparación de fixtures lo permite, al emitirla desde una devolución. Mantener el trabajo de reembolsos y ciclo de suscripción detenido hasta disponer de políticas de salida/conciliación y comerciales, respectivamente.

## Concurrencia MariaDB de cobros CxC y pagos CxP — 2026-12-09

- Se añadió `backend/tests/Support/mariadb_concurrencia_liquidaciones.php` con barrera de inicio para dos procesos independientes por escenario. Comprueba que las migraciones requeridas existan, el destino sea el esquema de pruebas ya creado y todas las tablas implicadas usen InnoDB.
- Resultado real contra `camdix_erp_concurrency_test_20261207_102010`: para CxC, dos cobros de S/ 70.00 compitieron por una cuota de S/ 100.00; una aplicación se confirmó y otra se rechazó, quedando S/ 30.00. Para CxP, ocurrió lo mismo con dos pagos concurrentes. Se usaron cuatro procesos/conexiones independientes en los dos escenarios y se verificaron las aplicaciones persistidas.
- El primer intento falló por un código de serie mayor a la longitud real. Se conservaron las empresas, usuarios, membresías y otros fixtures parciales sin eliminarlos. La ejecución corregida dejó un segundo conjunto de fixtures que también se conserva.
- Ambos scripts de concurrencia son de soporte manual y no limpian datos. No se ejecutaron migraciones, no se escribió en `camdix_erp` y no se alteró el esquema. Pint aprobó el script de liquidaciones; la suite de PHPUnit se volvió a ejecutar después de incorporar los dos scripts.
- Esta evidencia cubre la aplicación concurrente de saldos a favor, cobros y pagos; no cubre la competencia al emitir/revertir notas, ni reemplaza revisión manual de accesibilidad o decisiones de reembolso/suscripción.

**Siguiente:** concurrencia de reversiones de notas de crédito en InnoDB, en el mismo esquema aislado. Mantener en pausa solo los flujos que dependen de política de negocio o intervención humana.

## Concurrencia MariaDB de reversiones de notas de crédito — 2026-12-09

- Se añadió `backend/tests/Support/mariadb_concurrencia_reversion_nota_credito.php`. El preflight de solo lectura verifica la conexión MariaDB configurada, que el destino sea el esquema aislado existente con prefijo autorizado, que las migraciones requeridas figuren ejecutadas y que las tablas sean InnoDB. No ejecuta migraciones ni borra fixtures.
- Dos procesos PHP y conexiones independientes intentaron revertir la misma nota con motivos distintos. Una reversión se confirmó y la otra recibió HTTP 409; quedó una única reversión inmutable y el saldo disponible de la nota quedó en cero.
- Un primer intento de preparación falló porque el identificador de idempotencia de la devolución excedía su longitud real de 36 caracteres. Se conservaron las filas parciales creadas en el esquema de concurrencia; la ejecución corregida creó otro conjunto de fixtures y también se retuvo. No se limpió información.
- Verificación con PHP 8.3.37: suite completa **270 pruebas / 2,389 aserciones**, Pint aprobado y `git diff --check` aprobado. Frontend: `npm test` **8/8**, ESLint y build Vite aprobados. La concurrencia real se probó por separado en MariaDB 10.4.32/InnoDB; SQLite no se presenta como prueba de concurrencia.
- No se ejecutaron migraciones ni se escribió en `camdix_erp`; la conexión fue únicamente al esquema aislado existente. No hubo cambios en lógica de ejecución, solo en un script de soporte y documentación.
- Cobertura estimada sin cambio: ERP **65%** / MVP comercial **93%**. Reembolsos, política de suscripciones y auditoría manual con lector de pantalla siguen pendientes de definición o intervención.

**Siguiente tarea técnica:** verificar la competencia al emitir una nota de crédito desde una devolución compartida; después continuar la preparación documental y la revisión de accesibilidad posible en el entorno actual.

## Concurrencia MariaDB de emisión de notas de crédito — 2026-12-09

- Se añadió `backend/tests/Support/mariadb_concurrencia_emision_nota_credito.php`. Antes del ensayo, `--preflight` validó solo lectura el esquema MariaDB/InnoDB existente, las migraciones y tablas requeridas. Después preparó una venta completa mediante los servicios de inventario, ventas, documento financiero y devolución; no se ejecutaron migraciones.
- Dos procesos PHP y conexiones independientes intentaron emitir notas incompatibles para la misma devolución. Una emisión fue aceptada; la competidora recibió HTTP 409. Persistieron una nota, un detalle y una aplicación de crédito por S/ 10.00 a la CxC.
- El esquema usado fue `camdix_erp_concurrency_test_20261207_102010`. Los fixtures del escenario se conservan y no se escribió en `camdix_erp`.
- Suite completa con PHP 8.3.37: **270 pruebas / 2,389 aserciones**. Pint y `git diff --check` pasaron. Frontend validado en esta continuidad: `npm test` **8/8**, ESLint y build Vite aprobados; no se modificó el frontend.
- No hubo cambios en lógica de aplicación, migraciones ni esquema. La concurrencia se probó separadamente en MariaDB/InnoDB; las pruebas PHPUnit usan SQLite y no prueban bloqueos reales.

**Siguiente:** continuar con la revisión de preparación operativa y accesibilidad; no implementar reembolsos ni reglas de suscripción sin política aprobada.

## CORS explícito para el API — 2026-12-09

- Se agregó `backend/config/cors.php` para procesar solo `api/*`, permitir una lista exacta de origenes HTTP(S) desde `CORS_ALLOWED_ORIGINS`, rechazar comodines/rutas y mantener el acceso cross-origin apagado por defecto. La política admite métodos REST y cabeceras necesarias para JSON/Bearer PAT, excluye `X-Empresa-Id` y no habilita cookies ni credenciales CORS.
- `backend/.env.example` documenta la variable vacía por defecto. `OPERACION_DESPLIEGUE.md` describe la configuración en el entorno privado y la prueba previa de preflight; `AGENTS.md` recoge la regla permanente. No se definió un dominio de producción porque el proyecto no lo tiene confirmado.
- Se agregó `CorsApiTest`: origen permitido, preflight de Bearer, rechazo de otro origen, exclusión de cabecera de empresa y solicitud API normal. PHP 8.3.37: pruebas dirigidas **3/17**; suite completa **273/2.406**. Pint pasó.
- No se ejecutaron migraciones, no se consultó ni modificó MariaDB y no se tocó `.env`. Pint, `git diff --check` y la revisión de whitespace de los archivos modificados pasaron.
- El avance funcional se mantiene en ERP **65%** / MVP comercial **93%**: CORS mejora integración y preparación operativa, no agrega flujo comercial ni acredita despliegue.

**Siguiente:** mantener pendiente la validación CORS contra dominios finales hasta que el equipo los defina. La revisión manual de lector de pantalla requiere a una persona; la política de reembolsos requiere decisión comercial. Continuar con preparación operativa y controles automatizables independientes.

## Smoke CORS en navegador y control de alcance de rutas — 2026-12-09

- Microsoft Edge ejecutó un smoke de dos orígenes locales contra Vite y Laravel. Con una allowlist efímera limitada al origen de Vite y una base SQLite en memoria, un `fetch` Bearer desde el origen permitido leyó la respuesta 404 de una ruta de prueba inexistente; el origen opaco `null` quedó bloqueado por el navegador. No se consultó MariaDB ni se tocaron `.env`; se cerraron los dos servidores temporales y sus puertos.
- La revisión de `route:list --path=api --json` clasificó 201 rutas: 185 rutas empresariales con Sanctum antes de `EstablecerContextoEmpresa`, 5 rutas de plataforma protegidas y rutas de autenticación/selección/listado fuera del contexto empresarial.
- Se añadió `ApiRouteMiddlewareTest` para exigir esa clasificación y el orden de middleware en todas las rutas futuras. La prueba dirigida pasó con 788 aserciones; PHPUnit completo con PHP 8.3.37: **274 pruebas / 3.194 aserciones**. Pint y `git diff --check` aprobados.
- No hubo cambios de esquema ni migraciones. El smoke local no configura ni valida un dominio público final.

**Siguiente:** preparar controles de despliegue automatizables que no requieran dominios ni acceso a datos. La evaluación manual con lector de pantalla y la política de reembolsos continúan dependiendo de persona/decisión externa.

## Preflight local reproducible — 2026-12-09

- Se creó scripts/verificar-calidad.ps1 para ejecutar en secuencia Composer, requisitos de plataforma, Laravel Pint, PHPUnit, pruebas unitarias y smoke Playwright frontend, ESLint, build de Vite y git diff --check en working tree y staging. Las integraciones optativas contra Laravel/MariaDB se desactivan en el preflight.
- El script exige PHP 8.3 desde D:\tools\php83\php.exe, verifica que PHPUnit esté configurado para SQLite :memory:, limita los overrides de conexión al proceso y los restaura al finalizar. Aborta si existe configuración cacheada de Laravel que pudiera desviar las pruebas a otra conexión.
- Las comprobaciones de archivos sensibles consultan solo nombres/rutas de Git; nunca leen .env. No instala dependencias, conecta a MariaDB ni ejecuta migraciones. Vite compila con emptyOutDir=false para conservar el contenido existente de dist.
- Resultado repetido: Composer validate y requisitos de plataforma aprobados con PHP 8.3.37; Pint aprobado; PHPUnit 274 pruebas / 3,194 aserciones; frontend 8/8 y Playwright 25 aprobadas / 3 integraciones reales omitidas, ESLint y build aprobados; ambos git diff --check aprobados.
- Playwright verifica navegación principal en 375×812 px: opciones completas accesibles por scroll horizontal, el documento no desborda el ancho de pantalla y Configuración puede abrirse con teclado.
- Archivos de esta etapa: scripts/verificar-calidad.ps1, frontend/e2e/auth-company-dashboard.spec.js, AGENTS.md, OPERACION_DESPLIEGUE.md, PROGRESO.md y PLAN_DESARROLLO.md. No se añadieron migraciones.
- Estimaciones sin cambio: ERP 65% y MVP comercial 93%; el preflight mejora la repetibilidad de calidad local, no añade capacidad comercial ni certifica preparación productiva.

Siguiente tarea: ampliar el chequeo responsive a tablas y formularios financieros en viewport móvil. La revisión asistida con lector de pantalla, la política de reembolsos y el dominio final para CORS requieren persona o decisión externa.

## Verificación responsive de tesorería — 2026-12-09

- Se añadió una prueba Playwright a 375×812 px para el historial de cobros y el formulario financiero: la tabla conserva el scroll horizontal dentro de su contenedor, el diálogo no sale del viewport y la página no adquiere desbordamiento horizontal.
- No fue necesario cambiar CSS: la experiencia ya cumplía estas condiciones en la prueba del navegador.
- Validación completa con `scripts/verificar-calidad.ps1`: PHP 8.3.37, Composer y requisitos de plataforma aprobados; Pint aprobado; PHPUnit **274 pruebas / 3.194 aserciones**; frontend **8/8**; Playwright **26 aprobadas / 3 integraciones reales optativas omitidas**; ESLint, build Vite y ambos `git diff --check` aprobados.
- Las integraciones MariaDB reales permanecieron desactivadas. No se ejecutaron migraciones ni se consultó o modificó la base de datos; no se leyeron secretos de `.env`.
- Archivos de esta etapa: `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Estimación sin cambio: ERP **65%** / MVP comercial **93%**. Esta prueba mejora la confianza móvil en tesorería, pero no sustituye la revisión manual asistida ni acredita despliegue.

**Siguiente tarea concreta:** continuar los controles automatizables de despliegue. Siguen pendientes de persona/decisión el lector de pantalla, la política de reembolsos y el origen CORS final. Las pruebas reales de concurrencia requieren un esquema MariaDB de pruebas aislado ya autorizado.

## Auditoria de seguridad de dependencias — 2026-12-09

- Se añadió `scripts/auditar-dependencias.ps1`, que exige PHP 8.3.37 del proyecto y lockfiles presentes, luego ejecuta `composer audit --locked` y `npm audit` sobre dependencias de runtime y desarrollo.
- El script usa los avisos en linea de Composer/NPM, no instala ni actualiza paquetes y restaura el PATH del proceso. `composer audit` no encontró avisos; `npm audit` encontró **0 vulnerabilidades**. No se cambiaron manifiestos ni lockfiles.
- `scripts/verificar-calidad.ps1` continúa siendo local y reproducible sobre SQLite; la auditoría de dependencias es una comprobación separada que requiere conexión a red.
- Archivos de esta etapa: `scripts/auditar-dependencias.ps1`, `AGENTS.md`, `OPERACION_DESPLIEGUE.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- No se ejecutaron migraciones ni operaciones con MariaDB, no se leyó `.env`, y no hubo commit/push.
- Estimación funcional sin cambio: ERP **65%** / MVP comercial **93%**. Esta verificación mejora el control de suministro, no valida la configuración productiva del host.

**Siguiente:** mantener pendientes las comprobaciones del entorno destino, backups/restauración, concurrencia real y dominio CORS hasta contar con acceso y decisiones aprobadas; continuar controles estáticos que no requieran esos datos.

## Cabeceras HTTP de seguridad — 2026-12-09

- Se creó `AgregarCabecerasSeguridad` como middleware global anterior a CORS. Añade `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin` y limita cámara, micrófono y geolocalización con `Permissions-Policy`.
- `CabecerasSeguridadTest` verifica respuestas web, API no autenticada y preflight CORS permitido. La primera ejecución reveló que un middleware colocado después de CORS no alcanzaba sus respuestas cortas; moverlo al inicio resolvió el caso. Resultado dirigido: 1 prueba / 29 aserciones.
- Preflight completo final: PHP 8.3.37, Pint, PHPUnit **275 pruebas / 3.223 aserciones**, frontend **8/8**, Playwright **26 aprobadas / 3 integraciones reales optativas omitidas**, Composer, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados.
- Las auditorías online separadas dieron Composer sin avisos y NPM **0 vulnerabilidades**. No se modificaron dependencias como parte de esas auditorías.
- Archivos de esta etapa: `backend/app/Http/Middleware/AgregarCabecerasSeguridad.php`, `backend/bootstrap/app.php`, `backend/tests/Feature/CabecerasSeguridadTest.php`, `scripts/auditar-bundle-frontend.ps1`, `scripts/verificar-calidad.ps1`, `AGENTS.md`, `OPERACION_DESPLIEGUE.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- No se ejecutaron migraciones ni consultas a MariaDB y no se leyó `.env`. HSTS, CSP, TLS y proxies quedan para cuando se conozca y verifique el host de destino.
- Estimación funcional sin cambio: ERP **65%** / MVP comercial **93%**. Los headers y escaneos aportan hardening, no despliegue productivo.

**Siguiente:** continuar controles estáticos y documentación operacional. Validar TLS/proxies/HSTS/CSP, respaldos/restauración y dominios CORS solo en un destino real autorizado; la auditoría manual asistida y la política de reembolso aún requieren intervención humana.

## CI de backend y frontend — 2026-12-09

- Se creó `.github/workflows/ci.yml` para validar push y pull request hacia `main`, además de ejecución manual. Las acciones están fijadas por SHA; `GITHUB_TOKEN` solo tiene lectura y checkout no conserva credenciales Git.
- El job backend selecciona PHP 8.3.37 y SQLite en memoria; ejecuta instalación bloqueada, validación/requisitos Composer, auditoría Composer, Pint y la suite PHPUnit.
- El job frontend selecciona Node 24.16.0; instala con `npm ci`, audita dependencias NPM, corre pruebas unitarias, smoke Playwright con Chromium (sin integraciones reales), ESLint, build y auditoría del bundle.
- El workflow no requiere secretos, no lee `.env`, no conecta a MariaDB y no ejecuta migraciones. Cada job tiene límite de duración. GitHub-hosted Ubuntu incluye PowerShell 7 para ejecutar el auditor del bundle.
- Preflight local repetido con el workflow y la documentación ya presentes: PHPUnit **275 pruebas / 3.223 aserciones**; frontend **8/8**, Playwright **26 aprobadas / 3 integraciones reales optativas omitidas**, Composer, Pint, ESLint, Vite, auditoría del bundle, `git diff --check` y whitespace de los archivos nuevos aprobados. El YAML se analizó localmente y se verificaron sus dos jobs, cuatro acciones fijadas por SHA y ausencia de migraciones/secretos. GitHub aún no ha ejecutado el workflow porque el cambio no se ha publicado; no se hizo commit ni push.
- Archivos de esta etapa: `.github/workflows/ci.yml`, `AGENTS.md`, `OPERACION_DESPLIEGUE.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. No cambiaron código de negocio, dependencias, migraciones ni datos.
- Estimación funcional sin cambio: ERP **65%** / MVP comercial **93%**. CI mejora la repetibilidad de integración; no agrega capacidad comercial ni certifica despliegue.

**Siguiente:** revisar el primer run de CI cuando el workflow se publique. En paralelo, continuar controles técnicos independientes; la política de reembolsos, CORS final y validaciones del host requieren una definición o entorno externo.

## Regresión de foco visible y movimiento reducido — 2026-12-09

- Se amplió el smoke de teclado para comprobar que el enlace de salto al contenido muestra un contorno de foco sólido de 3 px y que la preferencia `prefers-reduced-motion: reduce` limita las transiciones de navegación.
- La prueba específica pasó. Verificación frontend completa: **8/8** pruebas unitarias, **26 E2E aprobadas / 3 integraciones reales omitidas** y ESLint aprobados. La suite Laravel no se volvió a ejecutar en este cambio de prueba frontend; pasó en el preflight integral de esta misma continuidad: **275 pruebas / 3.223 aserciones**, Pint, Composer, build y auditoría del bundle aprobados.
- `git diff --check` y el chequeo de espacios finales en workflow/documentación pasaron. No hubo cambios de backend, dependencias, migraciones ni acceso a MariaDB.
- Archivos: `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Cobertura estimada se mantiene en ERP **65%** / MVP comercial **93%**. El test no reemplaza la evaluación manual con lector de pantalla.

**Siguiente:** obtener el primer run remoto de CI cuando se publique el cambio. La revisión asistida de accesibilidad, política de reembolsos, decisiones de suscripción y configuración del host requieren intervención externa; se mantiene el desarrollo independiente.

## Configuración de parámetros generales en la interfaz — 2026-12-09

- La página de Configuración ahora permite consultar, buscar, crear, editar y eliminar parámetros generales mediante los endpoints existentes de `/api/configuracion`. El editor tributario conserva su endpoint especializado y queda fuera del CRUD genérico.
- Los controles de escritura solo se muestran con `configuracion.gestionar`; la API sigue siendo la autoridad. Se añadió una advertencia para no guardar secretos en parámetros visibles a quienes tienen `configuracion.ver`, y el formulario mantiene las claves en `snake_case`.
- Archivos de la etapa: `frontend/src/App.jsx`, `frontend/src/main.jsx`, `frontend/src/configuracion.css` y `frontend/e2e/auth-company-dashboard.spec.js`. No se modificó el backend, esquema, `.env` ni base de datos.
- Verificación final: PHPUnit **275 pruebas / 3.223 aserciones**; frontend unitario **8/8**; Playwright **28 aprobadas / 3 integraciones reales omitidas**; Composer, requisitos de plataforma, Pint, ESLint, build Vite, auditoría de bundle (`7` archivos y `2` assets) y `git diff --check` aprobados. El chequeo Git también confirmó exclusiones de `.env` y permiso para `.env.example`. No hubo conexión ni cambios en MariaDB.
- Estimación funcional mantenida en ERP **65%** / MVP comercial **93%**: la pantalla aprovecha configuración de empresa ya disponible; no añade procesos comerciales y siguen pendientes validaciones reales en MariaDB y el despliegue.

**Siguiente:** terminar suite Playwright, ESLint, build y preflight integral; luego continuar el módulo independiente priorizado por el plan, conservando pendientes de revisión del host y pruebas MariaDB/InnoDB real.
## Estado de integración local MariaDB — 2026-12-09

- Se intentó `php artisan db:show --database=mariadb` como lectura únicamente. La conexión respondió SQLSTATE 2002 (conexión rechazada); una comprobación local independiente tampoco detectó proceso `mysqld`/`mariadbd` ni listener TCP 3306.
- No se inició ni modificó XAMPP, no se ejecutaron migraciones y no se escribieron datos. Por tanto, las integraciones Playwright reales continúan omitidas. Para reanudarlas se necesita que MariaDB esté accesible y confirmar que el esquema `camdix_erp_concurrency_test_*` existente está migrado; nunca usar `camdix_erp`.
- Las validaciones SQLite, UI simulada y build sí pasaron según el preflight de esta etapa; no equivalen a integración real con MariaDB.

**Siguiente tarea:** continuar cobertura funcional que no dependa de MariaDB y repetir la integración real solo cuando el servicio y el esquema aislado estén disponibles.
## Paginación, búsqueda y estado de listados — 2026-12-09

- `ResourcePage` ahora envía `page` en los módulos paginados, ofrece botones Anterior/Siguiente con estado anunciado y oculta el buscador cuando el endpoint no acepta búsqueda. Se añadieron búsquedas server-side para cajas, cuentas bancarias y medios de pago que ya las admitían.
- Se adapta el metadato especial de `/api/usuarios` (`paginacion.pagina_actual`, `ultima_pagina`, `total`) al mismo control accesible de paginación usado por Laravel.
- Se añadieron filtros Activos/Inactivos para terceros, categorías, unidades, productos, almacenes, listas de precios, cajas, cuentas bancarias y medios de pago, usando únicamente el parámetro `activo` admitido por sus controladores.
- Pruebas E2E nuevas cubren paginación estándar, reinicio de página al buscar, contrato de paginación de miembros y filtro de almacenes. Preflight completo: PHPUnit **275 pruebas / 3.223 aserciones**; frontend unitario **8/8**; Playwright **31 aprobadas / 3 integraciones reales omitidas**; Composer, requisitos de plataforma, Pint, ESLint, Vite, auditoría de bundle y `git diff --check` aprobados.
- MariaDB sigue sin listener local (SQLSTATE 2002). No se ejecutaron migraciones ni escrituras de datos. Las pruebas UI usan respuestas API simuladas y no demuestran integración con el servidor real.
- Archivos: `frontend/src/App.jsx`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Estimación funcional sin cambio: ERP **65%** / MVP comercial **93%**; esta mejora completa navegación de listas sin agregar nuevos procesos de negocio.

**Siguiente:** incorporar filtros de estado y fechas ya admitidos por los listados transaccionales, verificando cada contrato antes de exponer controles; continuar con pruebas simuladas mientras MariaDB esté fuera de línea.
## Filtros transaccionales de estado — 2026-12-09

- Se añadieron filtros de estado para órdenes de compra y pedidos de venta usando exclusivamente los valores aceptados por `CompraController` y `VentaController`. Cada módulo conserva su propio filtro para evitar enviar accidentalmente un estado de compras a ventas o viceversa.
- La prueba E2E comprueba ambos parámetros y confirma que cambiar de Compras a Ventas no hereda el filtro anterior.
- Verificación integral: PHPUnit **275 pruebas / 3.223 aserciones**; frontend **8/8**; Playwright **32 aprobadas / 3 integraciones reales omitidas**; Composer, Pint, ESLint, Vite, auditoría de bundle y `git diff --check` aprobados. PHP utilizado: **8.3.37**.
- Archivos modificados en esta etapa: `frontend/src/App.jsx`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. No se modificaron backend, esquema, migraciones, `.env` ni datos.
- MariaDB continúa sin listener local. No se ejecutaron migraciones ni verificaciones de concurrencia con InnoDB; las pruebas de interfaz utilizan API simulada.
- Cobertura estimada sin cambio: ERP **65%** / MVP **93%**. Estos filtros mejoran la navegación de operaciones ya existentes y no agregan capacidad comercial nueva.

**Siguiente tarea concreta:** revisar contratos backend de fechas para facturas, cuentas por cobrar/pagar y movimientos de tesorería; exponer solo los filtros que ya estén validados por cada endpoint.

## Filtros de fechas para documentos y saldos — 2026-12-09

- Se incorporaron rangos de fechas a notas de venta internas, vencimientos de CxC/CxP, facturas de proveedor y documentos financieros de venta. Se usan los nombres exactos validados por cada API (`desde`/`hasta` o `vencimiento_desde`/`vencimiento_hasta`). Caja, cobros, pagos y movimientos ya contaban con estos filtros en sus pantallas especializadas.
- Los rangos mantienen el límite final no anterior al inicial y reinician las listas a la página 1. Se estabilizó el rango vacío para no recrear la función de carga en cada render.
- E2E verifica rangos para CxC y CxP, notas, documentos de venta y facturas de proveedor. Verificación integral final: PHPUnit **275 / 3.223 aserciones**; unitarias frontend **8/8**; Playwright **34 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, Vite, auditoría de bundle y `git diff --check` aprobados. La prueba dirigida de CxP volvió a pasar tras ampliar su cobertura.
- Archivos modificados: `frontend/src/App.jsx`, `frontend/src/FacturasProveedorPage.jsx`, `frontend/src/DocumentoFinancieroVentaPage.jsx`, `frontend/src/styles.css`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. Sin cambios de backend, migraciones, `.env` ni datos.
- MariaDB continúa sin listener local y las tres E2E que necesitan MariaDB se omitieron. No se ejecutaron migraciones ni pruebas InnoDB.
- Estimación conservada: ERP **65%** / MVP **93%**; se completó búsqueda por rango en listas ya disponibles, no se añadió capacidad de negocio.

**Siguiente tarea concreta:** revisar los filtros de fechas de corte y periodo de antigüedad/reportes y comprobar que la interfaz envíe solo parámetros validados. MariaDB/InnoDB queda pendiente hasta que exista un servidor y esquema de pruebas aislado disponibles.

## Validación de periodos y fecha de corte de reportes — 2026-12-09

- Se añadieron E2E para confirmar que el reporte comercial envía `desde` y `hasta`, y que antigüedad envía `tipo` y `fecha_corte` conforme al contrato del backend.
- Preflight final después de la cobertura: PHPUnit **275 pruebas / 3.223 aserciones**; frontend **8/8**; Playwright **36 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, Vite, auditoría del bundle y `git diff --check` aprobados.
- Las tres pruebas omitidas necesitan MariaDB/InnoDB real. La conexión local permanece fuera de línea; no se inició XAMPP, no se ejecutaron migraciones y no se accedió a datos.
- Cambios de esta comprobación: `frontend/e2e/auth-company-dashboard.spec.js`, `PROGRESO.md` y `PLAN_DESARROLLO.md`; no cambia el backend ni la base de datos.
- El avance estimado se mantiene en ERP **65%** / MVP **93%**; se valida una ruta de consulta ya implementada, no se agrega capacidad comercial.

**Siguiente tarea concreta:** continuar pruebas de interfaz de los flujos comerciales con API simulada y documentar las limitaciones de integración real hasta contar con MariaDB y el esquema de pruebas aislado disponibles.

## Paginación y filtros de facturas de proveedor — 2026-12-09

- `FacturasProveedorPage` consume la paginación real de la API en páginas de 25, conserva la página actual al refrescar y pasa estado y rango de fechas como filtros de servidor. Al cambiar filtros vuelve a la primera página; la búsqueda de texto se identifica como local a la página cargada.
- Se añadió una E2E para navegar a la segunda página y reiniciar al filtrar por estado. Las pruebas dirigidas de facturas (paginación, fechas y validación de líneas) pasaron: 3 pruebas.
- Preflight integral: PHPUnit **275 pruebas / 3.223 aserciones**, frontend unitario **8/8**, Playwright **37 aprobadas / 3 integraciones reales omitidas**, Pint, validación Composer/plataforma, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados.
- Archivos de esta etapa: `frontend/src/FacturasProveedorPage.jsx`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. No se modificaron backend, migraciones, `.env` ni datos.
- Las tres E2E omitidas requieren Laravel y MariaDB/InnoDB reales. MariaDB sigue inaccesible localmente; no se inició XAMPP, no se ejecutaron migraciones y no se tocaron bases.
- Estimación: ERP **65%**, MVP comercial **93%**. Esta mejora completa la navegación y los filtros de una pantalla existente, sin agregar procesos comerciales.

**Siguiente tarea concreta:** seguir auditando pantallas y flujos del MVP contra los contratos de API con E2E simuladas; repetir integración real y concurrencia InnoDB cuando el servicio y un esquema aislado preexistente estén disponibles.
## Devolución de venta y nota de crédito: flujo y orden de reversión — 2026-12-09

- La E2E simulada ahora recorre la devolución parcial desde el detalle del pedido, confirma la línea de despacho y la idempotencia sin enviar `empresa_id`, emite la nota comercial no fiscal y revierte ambos documentos en el orden permitido.
- La prueba encontró que el botón “Revertir devolución” parecía habilitado mientras una nota vinculada seguía vigente, aunque el handler no ejecutaba nada. Ahora el botón queda deshabilitado y la UI explica que primero debe revertirse la nota. La E2E verifica que la reversión de la devolución queda disponible después.
- Verificación integral: PHP 8.3.37; PHPUnit **275 pruebas / 3.223 aserciones**; frontend unitario **8/8**; Playwright **38 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados.
- Archivos de la etapa: `frontend/src/App.jsx`, `frontend/src/styles.css`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. Sin cambios de backend, esquema, migraciones, `.env` o datos.
- Las tres pruebas reales requieren Laravel y MariaDB/InnoDB. El servicio local sigue inaccesible; no se iniciaron servicios, ejecutaron migraciones ni cambiaron bases.
- Estimación mantenida: ERP **65%**, MVP comercial **93%**; se cierra una discrepancia entre regla del flujo y affordance de la interfaz, no se agrega un módulo nuevo.

**Siguiente tarea concreta:** seguir validando con E2E los flujos de UI pendientes y sus permisos por pantalla; retomar integración real y concurrencia solo con MariaDB y un esquema aislado disponible.
## Permisos de consulta requeridos para devoluciones — 2026-12-09

- Se añadió una E2E que comprueba que tener `ventas.devoluciones.registrar` sin `ventas.devoluciones.ver` no habilita el formulario ni consulta el historial por API. También verifica que el permiso de ajustes de CxC no muestre emisión de crédito sin acceso al flujo de devolución.
- Preflight integral actualizado: PHPUnit **275 pruebas / 3.223 aserciones**, frontend unitario **8/8**, Playwright **39 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados.
- No se modificó backend, esquema, migraciones, `.env` ni datos. Las E2E omitidas siguen requiriendo Laravel y MariaDB/InnoDB local; no se iniciaron servicios ni se ejecutaron migraciones.
- Estimación sin cambio: ERP **65%**, MVP comercial **93%**. Siguiente: revisar pantallas restantes contra la matriz de permisos y contratos; repetir integración con base aislada cuando el servicio esté disponible.
## Manejo de fallos de indicadores del dashboard — 2026-12-09

- El dashboard distingue los indicadores disponibles de las consultas que fallan. El fallo conserva el marcador `—`, muestra “No disponible” y presenta un aviso accesible que aclara que el dato no equivale a cero.
- El aviso incluye reintento; al recuperar la API actualiza el conteo. La E2E fuerza fallos en las solicitudes iniciales (incluido el doble efecto de desarrollo) y verifica recuperación sin datos ficticios.
- Prueba dirigida aprobada. Preflight integral aún pendiente para esta subetapa. No se modificaron backend, migraciones, `.env` ni datos.
- Estimación conservada: ERP **65%**, MVP **93%**. Siguiente: ejecutar validación integral y continuar la revisión de errores/permisos de pantallas del MVP.
## Verificación integral de errores del dashboard — 2026-12-09

- Preflight completado: PHP 8.3.37; PHPUnit **275 pruebas / 3.223 aserciones**; frontend unitario **8/8**; Playwright **40 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build Vite, auditoría de bundle y `git diff --check` pasaron.
- La prueba de indicadores mantiene el mock en error hasta el clic explícito de reintento, de modo que funciona igual con el doble efecto de React StrictMode y en ejecución paralela.
- El aviso de error diferencia datos indisponibles de cero, permite reintentar y limpia el error tras recuperar la API. Sin modificaciones de backend, esquema, migraciones, `.env` o datos.
- MariaDB local sigue inaccesible; las tres E2E omitidas son las integraciones Laravel/MariaDB/InnoDB. No se iniciaron servicios ni se aplicaron migraciones.
- Estimación vigente: ERP **65%**, MVP **93%**. Próximo: continuar revisión de permisos, errores y contratos de las pantallas restantes; repetir integración real al tener el servidor y esquema de pruebas aislado.
## Reportes: consistencia al cambiar periodos — 2026-12-09

- La pantalla de reportes limpia las cifras anteriores al iniciar una consulta y descarta respuestas tardias de periodos previos. Si una solicitud falla, muestra el error y no conserva cifras con apariencia de pertenecer al periodo nuevo.
- E2E dirigida aprobada. Preflight: PHPUnit **275 pruebas / 3.223 aserciones**, frontend unitario **8/8**, Playwright **41 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build Vite, auditoria de bundle y `git diff --check` aprobados.
- Sin cambios de backend, migraciones, `.env` o base de datos. Las 3 E2E omitidas requieren Laravel y MariaDB/InnoDB real; MariaDB local sigue inaccesible.
- Avance estimado sin cambio: ERP **65%**, MVP comercial **93%**. Siguiente: continuar la revision de contratos, permisos y estados de error en pantallas existentes; repetir integracion real cuando MariaDB y un esquema de pruebas aislado preexistente esten disponibles.
## Listados: respuestas de busqueda fuera de orden — 2026-12-09

- `ResourcePage` descarta ahora respuestas tardias cuando cambia pagina, busqueda o filtro. Limpia el resultado al iniciar la consulta para no asociar filas anteriores con filtros nuevos.
- E2E determinista con una primera busqueda retrasada y una segunda respuesta inmediata; la suite confirma que el resultado vigente permanece visible. Preflight: PHPUnit **275 / 3.223**, frontend **8/8**, Playwright **42 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, Vite, auditoria de bundle y `git diff --check` aprobados.
- MariaDB local no disponible; las integraciones Laravel/MariaDB/InnoDB permanecen omitidas. No se ejecutaron migraciones ni cambios en bases.
- Avance estimado: ERP **65%**, MVP comercial **93%**. Siguiente: continuar auditoria de carga, errores, filtros y permisos en pantallas existentes; reanudar integracion real con MariaDB y esquema aislado ya existente.
## Facturas de proveedor: filtros concurrentes — 2026-12-09

- La lista de facturas limpia los resultados al consultar un filtro nuevo y descarta respuestas atrasadas; una consulta lenta de borradores no puede reemplazar el resultado actual de confirmadas.
- E2E específica aprobada. Preflight integral: PHPUnit **275 / 3.223**, frontend **8/8**, Playwright **43 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build Vite, auditoria de bundle y `git diff --check` aprobaron.
- MariaDB/InnoDB local continúa sin estar disponible; no se ejecutaron migraciones ni se alteraron datos. ERP **65%**, MVP comercial **93%** estimados.
- Siguiente: continuar la revision de pantallas financieras para filtros, autorizaciones y respuestas concurrentes; volver a integracion real solo con MariaDB y un esquema aislado existente disponible.
## Antiguedad: consistencia de fecha de corte — 2026-12-09

- La pantalla de antiguedad de saldos limpia el reporte vigente al consultar otra cartera o fecha, descarta respuestas tardias y, si la consulta falla, no conserva importes del corte anterior.
- E2E reprodujo una respuesta 503 demorada y verifico que no se presentan filas o cifras antiguas durante la carga ni despues del error. Preflight: PHPUnit **275 / 3.223**, frontend **8/8**, Playwright **44 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build, auditoria de bundle y `git diff --check` aprobaron.
- Comprobacion de entorno: no hay listener local en 3306 y `migrate:status` no puede conectar a MariaDB `camdix_erp`; no se intentaron migraciones ni se modificaron datos.
- ERP **65%** y MVP **93%** siguen siendo estimaciones documentales. Siguiente: continuar auditoria de permisos/estados en las pantallas financieras y retomar la verificacion MariaDB solo cuando el servicio local este disponible y exista un esquema aislado autorizado.

## Exportación de antigüedad de saldos — 2026-12-09

- Se agregó `GET /api/reportes/antiguedad-saldos/exportar`. Produce en streaming todas las cuotas abiertas al corte, para CxC o CxP, con importes, vencimiento y tramo de antigüedad; mantiene el filtro por la empresa validada y no utiliza parámetros de página. Se neutraliza el nombre del tercero para impedir fórmulas ejecutables en hojas de cálculo.
- La interfaz agrega descarga CSV y exige visualmente `reportes.exportar` más lectura de la cartera. La API aplica ambos permisos y rechaza `empresa_id`, `pagina` y `por_pagina`.
- Archivos: `backend/app/Services/AntiguedadSaldosService.php`, `backend/app/Http/Controllers/Api/ReportesController.php`, `backend/routes/api.php`, `backend/tests/Feature/TesoreriaOperacionesApiTest.php`, `frontend/src/TreasuryPages.jsx`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Verificación: PHPUnit **276 pruebas / 3.268 aserciones**; pruebas dirigidas de antigüedad **2 / 62 aserciones**; frontend unitario **8/8**; Playwright **46 aprobadas / 3 integraciones reales omitidas**; Pint, ESLint, Vite, auditoría de bundle y `git diff --check` aprobados.
- Sin migraciones ni cambios de datos. MariaDB local continúa sin listener en 3306; la integración real y las pruebas InnoDB quedan pendientes hasta que esté disponible el servicio y un esquema de pruebas aislado ya existente.
- Estimación conservada: ERP **65%**, MVP comercial **93%**. Siguiente: continuar revisando permisos, carga y errores en pantallas financieras; repetir integración real cuando la dependencia local esté disponible.

## Cobros: filtros con respuestas fuera de orden — 2026-12-09

- `OperacionesFinancierasPage`, `SesionesCajaPage` y `MovimientosTesoreriaPage` identifican cada consulta; solo la más reciente puede actualizar filas, errores y estado de carga. Al cambiar filtro o página se limpian los resultados anteriores.
- E2E deterministas reproducen respuestas retrasadas en cobros, sesiones y movimientos, y confirman que una respuesta antigua no sustituye el filtro vigente.
- Preflight integral: PHPUnit **276 pruebas / 3.268 aserciones**, frontend unitario **8/8**, Playwright **49 aprobadas / 3 integraciones reales omitidas**; Pint, Composer, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados.
- MariaDB local sigue indisponible; no se iniciaron servicios ni se ejecutaron migraciones. Integración y concurrencia reales siguen pendientes hasta disponer del servicio y de un esquema de pruebas aislado existente.
- Estimación: ERP **65%**, MVP **93%**. Siguiente: continuar la auditoría de estados, permisos y errores de listas financieras, sin volver a cubrir las tres pantallas que ya cuentan con protección y E2E de carreras.

## Conciliación bancaria: respuestas de extractos fuera de orden — 2026-12-09

- Las solicitudes de lista, cuentas bancarias, detalle y movimientos candidatos usan secuencias independientes; solo la consulta vigente actualiza sus datos, errores o estado de carga. Cambiar de extracto o salir invalida las solicitudes pendientes. La lista limpia filas y paginación anteriores mientras carga.
- Tres E2E reproducen una lista inicial retrasada durante el alta, la selección rápida de dos detalles y candidatos demorados de un extracto anterior; verifican que el último resultado válido permanezca visible.
- Verificación: PHPUnit **276 pruebas / 3.268 aserciones**; frontend unitario **8/8**; Playwright **52 aprobadas / 3 integraciones reales omitidas**; Composer, Pint, ESLint, Vite, auditoría de bundle y `git diff --check` aprobados. Las tres E2E dirigidas pasaron **3/3**.
- Sin cambios de backend, esquema, migraciones, `.env` ni datos. MariaDB local sigue sin estar disponible; integración Laravel/MariaDB e InnoDB siguen pendientes.
- Estimación: ERP **65%**, MVP **93%**. Siguiente: seguir validando permisos, estados de carga y contratos de pantallas; retomar las integraciones reales cuando esté disponible el servicio y el esquema aislado ya existente.

## Exportaciones CSV: neutralización de fórmulas — 2026-12-09

- Se amplió la protección de campos de texto en CSV para detectar fórmulas precedidas por controles, separadores/espacios Unicode y signos de ancho completo. Se añadieron casos adversariales a las exportaciones de ventas, compras y antigüedad de saldos; los campos numéricos permanecen numéricos.
- Verificación: `ReportesApiTest` (7 pruebas) y `TesoreriaOperacionesApiTest` (9 pruebas) aprobadas; suite completa **276 pruebas / 3.271 aserciones**; Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se modificaron datos. MariaDB/InnoDB sigue pendiente porque el servicio local no está disponible; las pruebas ejecutadas usan SQLite.
- Estimación: ERP **65%**, MVP **93%**. Siguiente: continuar auditoría de permisos, errores y contratos de pantallas financieras; volver a la integración MariaDB cuando existan servicio y esquema de pruebas aislado disponibles.

## Acceso a antigüedad de saldos por cartera — 2026-12-09

- La navegación solo presenta antigüedad cuando existe `reportes.ver` y lectura de al menos una cartera. El selector lista únicamente CxC/CxP autorizadas y comienza con la primera disponible; el componente también evita emitir solicitudes de una cartera prohibida.
- E2E cubre el caso de solo CxP y el caso sin permisos de cartera. Verificación: Playwright completa **53 aprobadas / 3 integraciones reales omitidas** (la E2E nueva se repitió después del último ajuste y pasó); frontend unitario **8/8**, ESLint y build aprobados. Backend: **276 pruebas / 3.271 aserciones** en la suite completa anterior de esta sesión.
- `git diff --check` aprobado; sin migraciones ni cambios de base de datos. MariaDB/InnoDB sigue pendiente de servicio y esquema de pruebas aislado disponibles.
- Estimación: ERP **65%**, MVP **93%**. Siguiente: continuar revisión de contratos, permisos y errores de pantallas financieras; no habilitar validación de integración real sin una base de pruebas aislada autorizada.

## Expiración de sesión durante exportación CSV — 2026-12-09

- Las exportaciones de reportes y antigüedad ahora usan `apiBlob`, que comparte Bearer, errores de transporte y tratamiento de 401 con el cliente común. Un PAT vencido se elimina y la UI anuncia el vencimiento, en vez de dejar la sesión caducada después de fallar la descarga.
- Verificación: frontend unitario **10/10**, Playwright **54 aprobadas / 3 integraciones Laravel/MariaDB omitidas**, ESLint y build Vite aprobados. Las pruebas nuevas cubren cabeceras CSV y 401 tanto en el cliente como en la interfaz.
- No se modificó backend, esquema ni datos. MariaDB local sigue indisponible; las integraciones reales no pudieron ejecutarse.
- Estimación: ERP **65%**, MVP **93%**. Siguiente: revisar restantes contratos/autorizaciones financieras e intentar integración Laravel/MariaDB solo al estar disponibles el servicio y esquema de prueba aislado existentes.

## Preflight y auditoría de dependencias — 2026-12-09

- El verificador local reproducible completó Composer validate/requisitos, Pint, PHPUnit, pruebas frontend, Playwright, ESLint, build, auditoría del bundle y validaciones Git. Resultados: backend **276/3.271**, frontend unitario **10/10**, E2E **54 aprobadas / 3 integraciones reales omitidas**.
- La auditoría de lockfiles en línea encontró **0 avisos Composer y 0 vulnerabilidades NPM**. No instaló ni actualizó dependencias.
- Revisé `README.md`, `backend/README.md` y `OPERACION_DESPLIEGUE.md` contra scripts y configuración: advierten que `composer run setup` ejecuta migraciones, exigen verificación del destino y respaldos, mantienen `.env` privado y separan integración real de SQLite. No encontré instrucciones obsoletas que requieran edición.
- No se ejecutaron migraciones ni operaciones de MariaDB. Las 3 pruebas E2E omitidas y las comprobaciones InnoDB siguen pendientes por indisponibilidad de MariaDB/esquema aislado.
- Estimación: ERP **65%**, MVP **93%**. Próximo: seguir la revisión de operaciones y permisos financieros; una implementación de planes/suscripciones SaaS requiere política comercial de planes y límites aún no definida.
- Revalidación local: no se detectó un servicio MySQL/MariaDB instalado/activo por nombre y `127.0.0.1:3306` no acepta conexión. No se inició XAMPP, no se intentó migrar ni se creó respaldo; la integración sigue pendiente de disponibilidad y respaldo verificado.

## Libro de tesoreria: privacidad de transferencias mixtas - 2026-12-09

- El listado limitaba correctamente los movimientos a la caja o cuenta bancaria autorizada, pero la serializacion anidada exponia ambos lados de transferencias caja-banco. Ahora el endpoint omite la transferencia o su reversion cuando el lector no tiene permiso para consultar uno de sus lados; mantiene visible el asiento del origen autorizado.
- Archivos: `backend/app/Http/Controllers/Api/MovimientoTesoreriaController.php`, `backend/tests/Feature/TesoreriaOperacionesApiTest.php`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- La prueba dirigida de lector caja/banco cubre las relaciones de la transferencia y de la reversion. Suite completa: PHPUnit **276 pruebas / 3.286 aserciones**. Pint y `git diff --check` aprobados.
- Sin cambios de esquema, migraciones ni escrituras MariaDB. La base de pruebas fue SQLite; MariaDB local/InnoDB permanece pendiente porque el servicio no escucha en 3306 y no hay un esquema aislado disponible para ejecutar pruebas concurrentes.
- Estimaciones conservadas: ERP **65%**, MVP comercial **93%**. Siguiente: seguir auditando permisos y respuestas del frontend/API financiero; retomar pruebas reales cuando haya MariaDB y un esquema de prueba aislado existente.

## Preflight completo y E2E de configuracion - 2026-12-09

- La verificacion integral paso tras corregir una condicion de carrera en la E2E de parametros generales: ahora espera el PUT exacto antes de inspeccionar el payload y la fila confirmada. Ocho repeticiones paralelas de la prueba tambien pasaron.
- Resultados reales del preflight: PHP 8.3.37 y requisitos Composer correctos; Pint aprobado; PHPUnit **276 pruebas / 3.286 aserciones**; frontend unitario **10/10**; Playwright **54 aprobadas / 3 integraciones Laravel/MariaDB omitidas**; ESLint, build Vite, auditoria de bundle, Git staged/unstaged diff check y verificacion de archivos secretos aprobados.
- Las 3 integraciones reales se omitieron deliberadamente porque MariaDB local no acepta conexion en 127.0.0.1:3306. No se iniciaron servicios, ejecutaron migraciones o escribieron datos en MariaDB.
- El libro de tesoreria tambien oculta los datos bilaterales de transferencias caja-banco cuando falta permiso de lectura para uno de los lados; cubierto por la suite anterior y documentado en la seccion de tesoreria.
- Estimaciones vigentes: ERP **65%**, MVP comercial **93%**. Siguiente: seguir la auditoria de permisos y respuestas de flujos existentes; ejecutar pruebas con MariaDB/InnoDB cuando el servicio local y un esquema aislado preexistente esten disponibles. Las politicas de reembolso y planes SaaS siguen pendientes de definicion de negocio.

## Saldos de caja y bancos: permisos separados - 2026-12-09

- Se amplio la prueba de tesoreria para comprobar que `GET /api/tesoreria/saldos` entrega solo cajas a quien posee `caja.ver` y solo cuentas bancarias a quien posee `bancos.ver`. La misma prueba verifica la redaccion de las relaciones bilaterales de transferencias y reversiones mixtas en el libro.
- Prueba dirigida: 1 aprobada / 29 aserciones. Suite completa posterior: PHPUnit **276 pruebas / 3.292 aserciones**; Pint aprobada. El preflight integral de esta etapa tambien paso: frontend unitario 10/10, Playwright 54 aprobadas / 3 omitidas por integracion MariaDB, ESLint, build y bundle aprobados.
- No hubo migraciones ni escrituras MariaDB. ERP **65%**, MVP **93%** (estimaciones). Siguiente: continuar auditoria de permisos/filtrado financiero. Las pruebas reales requieren que MariaDB local este disponible; no iniciar XAMPP ni crear esquemas de prueba.

## Privacidad de origen en cobros, pagos y cuentas - 2026-12-09

- Se detecto que usuarios con lectura de CxC/CxP podian recibir identificadores y relaciones de caja o banco en cobros/pagos y tambien mediante sus cuotas y aplicaciones anidadas. El servicio compartido `VisibilidadOrigenTesoreriaService` oculta recursivamente los campos y relaciones restringidos en listados, detalles, registros, reversiones, movimientos y aplicaciones de cuenta. Los filtros por origen exigen `caja.ver` o `bancos.ver`.
- Pruebas dirigidas de cobro y pago, incluyendo listados/detalles de CxC/CxP: **2 pruebas / 95 aserciones**. Suite completa: PHPUnit **276 pruebas / 3.335 aserciones**. Pint aprobado.
- No hubo cambios de esquema, migraciones ni escrituras MariaDB. La suite usa SQLite; MariaDB/InnoDB sigue pendiente porque el servicio local no acepta conexion en 127.0.0.1:3306.
- Estimaciones: ERP **65%**, MVP comercial **93%**. Siguiente: revisar otros contratos de permisos financieros y estados de error en pantallas restantes; reanudar integracion real solo cuando MariaDB y un esquema aislado preexistente esten disponibles.

## Estado vigente de conciliacion bancaria - 2026-12-09

- Se verifico que los eventos de cada linea se cargan ordenados por `id` y que `conciliacion_actual` se deriva del evento mas reciente, sin editar el historial.
- Se ampliaron las pruebas API para comprobar el estado visible tras conciliar, desconciliar y volver a conciliar. Prueba dirigida: **1 aprobada / 39 aserciones**. Suite completa: PHPUnit **276 pruebas / 3.344 aserciones**. Pint aprobado.
- No hubo cambios de esquema ni escrituras MariaDB. La concurrencia real queda pendiente de MariaDB local y un esquema aislado existente.
- Estimaciones vigentes: ERP **65%**, MVP comercial **93%**. Siguiente: continuar verificando contratos de permisos y experiencia de usuario financiera; no introducir reembolsos sin una regla empresarial aprobada.

## Respuestas financieras para roles de escritura - 2026-12-09

- Se comprobo que registrar cobros/pagos y revertir pagos no revela la caja/cuenta bancaria ni relaciones de origen cuando el rol tiene permisos de escritura pero no `caja.ver`/`bancos.ver`.
- Prueba Feature dirigida: **1 aprobada / 21 aserciones**. Suite completa: PHPUnit **277 pruebas / 3.365 aserciones**. Pint aprobado.
- No hubo cambios de esquema ni escrituras MariaDB; la base local sigue sin listener en `127.0.0.1:3306`.
- Estimaciones: ERP **65%**, MVP comercial **93%**. Siguiente: continuar auditoria de permisos y estados de error financieros; la comprobacion InnoDB queda condicionada a un servicio disponible y un esquema aislado existente.

## Indicador de origen financiero restringido en la interfaz - 2026-12-09

- Los listados de cobros/pagos y el detalle muestran `Restringido o no disponible` cuando la API omite caja y cuenta bancaria por permisos, sin revelar si el origen era caja o banco.
- Se anadio una prueba Playwright para la indicacion neutra. Verificaciones: E2E dirigida aprobada; suite E2E 55 aprobadas / 3 integraciones reales omitidas; frontend unitario 10/10; ESLint, build Vite y auditoria del bundle aprobados. Git diff check aprobado.
- Sin cambios de backend, esquema, migraciones ni datos. MariaDB local no disponible; no se ejecutaron integraciones ni migraciones reales.
- Estimaciones: ERP 65%, MVP comercial 93%. Siguiente: revisar permisos y estados financieros de interfaz; validar con MariaDB solo cuando exista un servicio y un esquema aislado preexistente.


## Integridad de reversiones, idempotencia y endurecimiento del portal - 2026-12-09

- Se impide revertir un cobro si el egreso compensatorio dejaria saldo negativo en caja o banco. La validacion de saldo ocurre dentro de la transaccion bajo bloqueo de empresa y origen. Se rechazo en caja y banco sin crear reversion, y se confirmo la reversion idempotente cuando hubo fondos.
- Las claves de aplicaciones ahora se vinculan al cobro o pago objetivo; reutilizarlas en otro documento devuelve HTTP 409 sin asignar ni devolver aplicaciones del documento anterior.
- El portal consulta la vigencia del operador en base de datos por solicitud. Se agregaron pruebas de desactivacion posterior al login, PAT vencido, paginacion, filtros de auditoria, fechas invalidas y cambio de estado sin auditorias duplicadas.
- La UI oculta el filtro Caja/Banco si faltan sus permisos y descarta valores de filtro que ya no sean autorizados. El portal SaaS filtra auditorias por empresa, accion y fechas; conserva esos filtros al paginar y descarta respuestas anteriores.
- Verificaciones: PHPUnit **286 pruebas / 3.450 aserciones**; pruebas dirigidas de tesoreria **4/60** y portal **10/66**; frontend unitario **10/10**; Playwright **56 aprobadas / 3 integraciones Laravel-MariaDB omitidas**; Pint, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados.
- Sin cambios de esquema, migraciones, .env ni escrituras MariaDB. MariaDB local no acepta conexiones; SQLite no acredita concurrencia InnoDB.
- Estimaciones vigentes: ERP **65%**, MVP comercial **93%**. Planes/suscripciones siguen pendientes de politica comercial (precios, limites, periodos y renovacion); siguiente: continuar pruebas de integridad y UX financiera que no dependan de MariaDB y preparar el plan de pruebas InnoDB para cuando haya un esquema aislado autorizado.

## Concurrencia real de proteccion del ultimo administrador - 2026-12-09

- MariaDB 10.4.32 se verifico en el esquema aislado existente `camdix_erp_concurrency_test_20261207_102010`; sus 87 tablas usan InnoDB y las 42 migraciones figuran como `Ran`. El respaldo logico previo volvio a coincidir con el SHA-256 documentado.
- `backend/tests/Support/mariadb_concurrencia_ultimo_admin.php` ejecuto dos procesos PHP 8.3.37 con conexiones independientes. Resultado: una retirada confirmada, una retirada revertida y una asignacion de administrador activa. Se demuestra la serializacion real del bloqueo InnoDB para este escenario; SQLite no aporta esta evidencia.
- La prueba agrego fixtures unicos retenidos unicamente en el esquema aislado. No se aplicaron migraciones ni se escribio en `camdix_erp`; no hubo cambios de codigo en esta verificacion.
- Suite backend mas reciente: PHPUnit 286 pruebas / 3.450 aserciones; frontend unitario 10/10; Playwright 56 aprobadas / 3 integraciones MariaDB omitidas por fixture; Pint, ESLint, build, auditoria de bundle y `git diff --check` aprobados.
- Estimaciones vigentes: ERP 65%, MVP comercial 93%. Son estimaciones funcionales, no una medicion de lineas terminadas. Siguiente: continuar auditoria financiera y de UX, mas pruebas InnoDB independientes de los escenarios no cubiertos. Planes y suscripciones siguen esperando definiciones de negocio de precios, limites, prueba, renovacion y mora.
## Matriz de concurrencia financiera y comercial InnoDB - 2026-12-09

- Con MariaDB 10.4.32/InnoDB, PHP 8.3.37, 87 tablas InnoDB, migraciones aplicadas y respaldo SHA-256 verificado, se ejecutaron los nueve scripts independientes disponibles en `backend/tests/Support/` usando solamente el esquema aislado existente `camdix_erp_concurrency_test_20261207_102010`. Se conservaron todos los fixtures; no hubo migraciones ni escrituras en `camdix_erp`.
- Resultados: ultimo administrador, una retirada confirmada y una revertida (queda una); egresos, un egreso de S/ 80 aceptado y otro rechazado (saldo S/ 20); transferencia FX, una transferencia de S/ 80 a USD 20 aceptada y otra rechazada (saldos S/ 20 y USD 30); liquidaciones, una aplicacion de S/ 70 aceptada y otra rechazada tanto en CxC como CxP (cuota restante S/ 30); conciliacion, una coincidencia aceptada y competidora HTTP 409; inventario, una salida de 7 aceptada y otra rechazada (stock 3); aplicacion de nota de credito, S/ 8 aceptados y otra rechazada HTTP 422 (credito S/ 2, CxC S/ 92); emision y reversion de nota de credito, una operacion confirmada y competidora HTTP 409, sin duplicados.
- Estos resultados aportan evidencia InnoDB para los flujos cubiertos; no sustituyen pruebas de carga general ni cubren todas las combinaciones operativas.
- La suite de codigo mas reciente sigue en PHPUnit 286 pruebas / 3.450 aserciones, frontend 10/10 y Playwright 56 aprobadas / 3 integraciones optativas omitidas. No se modifico codigo en esta etapa de verificacion.
- Estimaciones: ERP 65%, MVP comercial 93%. Siguiente: cerrar brechas independientes de reportes/dashboard y experiencia de usuario; planes y suscripciones facturables esperan reglas de negocio de precios, limites, periodos y mora.
## Integracion real de interfaz con Laravel y MariaDB - 2026-12-09

- Pasaron 2 pruebas Playwright opt-in contra la API Laravel real y la UI: onboarding integral desde registro hasta compras, ventas, obligaciones, tesoreria y conciliacion; y transferencia entre cajas PEN/USD con reversion. Duracion conjunta reportada: 1.6 min.
- Se uso PHP 8.3.37 y exclusivamente el esquema MariaDB aislado existente. Los flujos generaron fixtures unicos que se conservaron; no se modifico `camdix_erp`, no se ejecutaron migraciones ni se cambio `.env`. El servidor local temporal se cerro tras la prueba.
- La tercera integracion opt-in, portal de plataforma, no se ejecuto porque no habia variables de operador de prueba en el proceso; no se consulto `.env`. Sus pruebas Playwright simuladas siguen pasando, pero la integracion con API real continua pendiente.
- Sumada a la matriz InnoDB anterior, hay evidencia real de interfaz/API y de nueve escenarios concurrentes. Suite de codigo reciente: PHPUnit 286/3.450; frontend unitario 10/10; E2E smoke 56 aprobadas, con sus integraciones normalmente omitidas. En esta ejecucion, las dos integraciones seleccionadas aprobaron.
- Estimaciones vigentes: ERP 65%, MVP comercial 93%. Proxima: cerrar pruebas reales de plataforma cuando exista un operador de pruebas autorizado; avanzar tareas de reportes/UX y preparar la instalacion documentada. Politica comercial de suscripciones sigue pendiente.
## Integracion E2E real del portal SaaS - 2026-12-09

- Paso `laravel-platform-integration.spec.js` contra Laravel y MariaDB reales. El operador de prueba se creo con contraseña aleatoria en memoria, se uso solo en variables del proceso y se desactivo inmediatamente despues; no se mostro ni guardo la credencial. El escenario suspendio la empresa fixture, verifico la auditoria y mantuvo el token empresarial aislado del token de plataforma.
- Con este resultado, las tres integraciones E2E optativas de Laravel/MariaDB pasaron individualmente: onboarding y recorrido comercial-financiero, transferencia PEN/USD con reversion y portal SaaS. Las fixtures se retuvieron unicamente en `camdix_erp_concurrency_test_20261207_102010`; el operador temporal quedo inactivo. No hubo migraciones ni escrituras en la base de desarrollo.
- Verificacion de codigo previa sigue: PHPUnit 286 pruebas / 3.450 aserciones, frontend unitario 10/10, Playwright smoke 56 aprobadas; Pint, ESLint, build y auditoria de bundle aprobados. Esta etapa agrega 3 E2E reales aprobadas, no altera el conteo de PHPUnit.
- Estimaciones vigentes: ERP 65%, MVP comercial 93%. Siguiente: revisar brechas de accesibilidad y flujo de reportes/dashboard, y preparar documentacion de instalacion/operacion; definiciones de precios y ciclo de suscripcion siguen pendientes.
## Anuncios accesibles en errores de dialogos - 2026-12-09

- La revision encontro avisos de error asincronos sin region viva en detalles comerciales, devoluciones, reversiones de notas de credito y dialogos de roles/membresias. Se agregaron `role="alert"`, `aria-live="assertive"` y `aria-atomic="true"` a los 12 avisos afectados en `frontend/src/App.jsx`; el texto y el flujo comercial no cambiaron.
- Se agrego una E2E de fallo al consultar permisos de un rol que confirma que el mensaje se anuncia como alerta; la prueba existente de foco/Escape de dialogos tambien paso. E2E dirigida: 2/2. Suite Playwright: 57 aprobadas / 3 integraciones optativas omitidas. Frontend unitario: 10/10; ESLint y build aprobados; auditoria de bundle y `git diff --check` aprobados.
- El preflight completo inmediatamente anterior a esta correccion tambien aprobo PHPUnit 286/3.450, Pint, Composer, frontend unitario 10/10, Playwright 56/3 omitidas, ESLint, build y auditoria de bundle. El backend no cambio en esta etapa.
- Sin migraciones, escrituras MariaDB ni cambios `.env`. Estimaciones: ERP 65%, MVP 93%. Sigue pendiente una revision manual con teclado y lector de pantalla; las pruebas automatizadas no se presentan como certificacion WCAG.
## Proteccion frente a respuestas 401 tardias - 2026-12-09

- Se corrigio `frontend/src/api.js`: una respuesta 401 invalida la sesion solo cuando el PAT enviado con esa solicitud aun coincide con el token vigente en `sessionStorage`. Una solicitud antigua ya no puede borrar ni cerrar una sesion empresarial o de plataforma que fue reemplazada mientras la solicitud seguia pendiente.
- Se agrego una prueba unitaria para PAT empresarial y de plataforma reemplazados. Frontend unitario: 11/11. Preflight integral completado con salida 0: PHPUnit 286/3.450, Playwright 57 aprobadas y 3 integraciones optativas omitidas, Composer, Pint, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados.
- Se mantienen los resultados recientes de accesibilidad: Playwright confirma que los errores asincronos de dialogos se anuncian como alertas; sigue pendiente la inspeccion manual con lector de pantalla. Sin migraciones, escrituras MariaDB ni cambios a `.env`.
- Estimaciones: ERP 65%, MVP comercial 93%. Siguiente: mantener la revision de accesibilidad y contratos de interfaz; planes y suscripciones facturables siguen esperando politica de precios, limites, periodos y mora.
## Reportes parciales ante fallos independientes - 2026-12-09

- `ReportsPage` ahora procesa resumen, ventas y compras con resultados independientes. Si una consulta falla, identifica la seccion, mantiene los datos de las demas, evita presentar el detalle fallido como una cartera vacia y permite reintentar; los importes base usan la moneda de la empresa cuando falta el resumen.
- Se agregaron pruebas E2E para fallos aislados del detalle de ventas y del resumen, conservacion de datos, reintento y moneda base USD. E2E dirigidas: 4/4. Preflight integral: PHPUnit 286/3.450, frontend unitario 11/11, Playwright 59 aprobadas y 3 integraciones optativas omitidas, Pint, Composer, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados.
- Sin cambios de backend, migraciones, escrituras MariaDB ni `.env`. Estimaciones: ERP 65%, MVP comercial 93%. Pendientes: revision manual con lector de pantalla y reglas comerciales de planes/suscripciones. Siguiente: continuar la auditoria UX/errores de reportes y documentacion de instalacion, sin detener las tareas independientes.
## Alcance correcto del indicador de productos - 2026-12-09

- El indicador del dashboard rotulado "Catalogo activo" consultaba `/productos` sin filtrar inactivos. Ahora pide `activo=1`; el E2E comprueba el filtro y el total del catalogo activo frente a un total mayor que incluye registros inactivos.
- Pruebas dirigidas de dashboard: 2/2; preflight integral: PHPUnit 286/3.450, frontend unitario 11/11, Playwright 59 aprobadas / 3 integraciones optativas omitidas, Pint, Composer, ESLint, build, auditoria de bundle y `git diff --check` aprobados. No hubo migraciones ni operaciones MariaDB.
- Estimaciones: ERP 65%, MVP comercial 93%. Pendiente revision manual con lector de pantalla; planes/suscripciones esperan politica comercial. Siguiente: continuar mejoras de experiencia accesible y verificar indicadores restantes contra sus filtros y etiquetas.

## Auditoria de dependencias - 2026-12-09

- `scripts/auditar-dependencias.ps1` verifico los lockfiles con PHP 8.3.37: Composer no encontro avisos de seguridad y NPM reporto cero vulnerabilidades, incluidas dependencias de desarrollo.
- La auditoria termino con codigo 0; no instalo ni actualizo paquetes y no modifico lockfiles. Es evidencia fechada y debe repetirse antes de un release.
- Sin cambios funcionales, migraciones, escrituras MariaDB ni lectura de `.env`. Las pruebas integrales de codigo siguen en los resultados del preflight anterior: PHPUnit 286/3.450, frontend unitario 11/11, Playwright 59 aprobadas / 3 integraciones optativas omitidas, Pint, lint, build y Git aprobados.
- Estimaciones: ERP 65%, MVP comercial 93%. Proxima tarea: continuar la cobertura de indicadores y errores parciales del dashboard y reportes; conservar pendiente la revision manual con lector de pantalla y no definir precios o reglas de suscripcion sin politica de negocio.

## Cambio de empresa y datos del dashboard - 2026-12-09

- Se agrego una E2E con dos empresas que comparten los mismos permisos: comprueba que el conteo del catalogo activo cambie de 23 a 5 al cambiar el contexto empresarial con el mismo token. El mock responde segun la empresa seleccionada.
- E2E dirigida: 1/1. Preflight integral: PHPUnit 286/3.450, frontend unitario 11/11, Playwright 60 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas, Pint, Composer, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados.
- Auditoria online de dependencias, ejecutada en esta etapa: Composer sin avisos y NPM cero vulnerabilidades; no se instalaron o actualizaron paquetes.
- No hubo cambios de backend, migraciones, operaciones MariaDB ni modificaciones de `.env`. Estimaciones: ERP 65%, MVP 93%. Siguiente: seguir comprobando indicadores y cambios de contexto en el resto del dashboard; revision manual con lector de pantalla y politica comercial de suscripciones permanecen pendientes.

## Respuestas atrasadas entre empresas en el dashboard - 2026-12-09

- Se agrego una E2E que demora la consulta de productos de la empresa A, cambia al contexto B con los mismos permisos y libera la respuesta antigua; el dashboard conserva el conteo de B.
- Prueba dirigida: 1/1. Preflight integral posterior: PHPUnit 286/3.450, frontend unitario 11/11, Playwright 61 aprobadas / 3 integraciones reales optativas omitidas, Pint, Composer, ESLint, build, auditoria de bundle y checks Git aprobados.
- No se cambiaron endpoints ni backend; sin migraciones o escrituras MariaDB. Estimaciones siguen en ERP 65% y MVP 93%. Continuar controles de UX/seguridad de dashboard; siguen pendientes revision manual con lector de pantalla y decisiones comerciales SaaS.

## Reporte de servicios atendidos - 2026-12-09

- Se añadió `GET /api/reportes/servicios` para paginar entregas de servicios por línea y unidad, y `GET /api/reportes/servicios/exportar` para descargar el detalle CSV. Ambos requieren `auth:sanctum` y `empresa.contexto`, además de `reportes.ver` y `ventas.ver`; rechazan `empresa_id` del cliente y consultan mediante el contexto empresarial validado.
- El informe distingue cumplimiento operativo de ingresos y deuda: acumula cantidades por unidad, neutraliza fórmulas en la exportación y no crea documentos financieros ni cuentas por cobrar. La pantalla de reportes integra el detalle, paginación, descarga CSV, nota de alcance y error/reintento independiente.
- Se añadieron pruebas Feature para aislamiento entre empresas, entregas parciales, unidades, paginación, exportación segura, rechazo del parámetro de empresa, permisos y ausencia de deuda por atender servicios; E2E para tabla, paginación, exportación y fallo aislado de la sección.
- Verificación dirigida: ReportesApiTest 8/8 (142 aserciones), rutas protegidas confirmadas y Pint aprobado. Preflight integral: PHPUnit 287/3.495, frontend unitario 11/11, Playwright 62 aprobadas / 3 integraciones optativas omitidas; Composer, Pint, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados.
- Sin migraciones, escrituras MariaDB ni cambios `.env`. ERP 65%, MVP comercial 93%. Pendientes: validación de concurrencia MariaDB ante servicio/esquema aislado disponible, revisión manual con lector de pantalla y políticas de reembolso/suscripción que requieren decisión de negocio. Siguiente: seguir verificando permisos, estados y filtros de reportes/dashboard y documentación operativa.

## Detalle y exportacion del inventario en reportes - 2026-12-09

- Se integró el endpoint existente `GET /api/reportes/inventario` en `ReportsPage` con detalle paginado por almacén y producto, cantidad, costo promedio y valorización actual. Cada consulta es independiente; un error de inventario no oculta ventas o compras.
- Se agregó `GET /api/reportes/inventario/exportar` para el snapshot completo en CSV. Requiere `reportes.exportar` e `inventario.ver`, usa exclusivamente `empresa_actual`, rechaza `empresa_id` y paginación del cliente, conserva precisión decimal y neutraliza fórmulas en almacén/código/nombre.
- Pruebas Feature verifican aislamiento, exportación, neutralización CSV, validación y permisos. E2E cubren tabla, paginación, descarga, fallo parcial y ausencia del reporte/exportación para usuarios sin lectura de inventario.
- Preflight final: PHPUnit 287/3.508, frontend unitario 11/11, Playwright 63 aprobadas / 3 integraciones reales optativas omitidas; Composer, Pint, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados. E2E dirigidas de esta ampliación: 3/3.
- Sin migraciones ni escrituras MariaDB. ERP 65%, MVP comercial 93%. Pendientes: auditoría manual con lector de pantalla, políticas de reembolsos y suscripciones que requieren decisiones de negocio, y nuevas pruebas MariaDB/InnoDB solo con entorno aislado existente/autorizado. Siguiente: revisar filtros y permisos de reportes de inventario/kardex y preparar documentación de instalación y operación.

## Contrato de filtros de inventario - 2026-12-09

- Existencias y kardex ya consultaban mediante relaciones de `empresa_actual`; ahora tambien rechazan expresamente `empresa_id` en la URL para que el contrato impida intentar seleccionar el tenant desde el cliente.
- Se ampliaron pruebas para rechazar `empresa_id` en existencias, kardex, resumen y ventas, comprobar permiso insuficiente, autenticacion requerida y token sin empresa activa; se mantienen 404 para almacenes/productos ajenos.
- PHPUnit dirigido: InventarioApiTest 11/11 (116 aserciones) y ReportesApiTest 8/8 (157 aserciones). Preflight final: PHPUnit 287/3.525, frontend 11/11, Playwright 63 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas; Composer, Pint, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados.
- Sin migraciones, escrituras MariaDB ni cambios `.env`. Estimaciones: ERP 65%, MVP comercial 93%. Siguiente: revisar filtros/permisos restantes de reportes y kardex y continuar con pruebas de UX accesible y despliegue local documentado.

## Acceso por teclado al contenido del portal SaaS - 2026-12-09

- La consola autenticada de plataforma ahora incluye "Saltar al contenido principal" y el elemento `main` recibe foco al activar el enlace. Se extiende la E2E del portal para recorrerlo con teclado; el mismo sistema de gestion de dialogos ya usado por la aplicacion controla foco, Tab y Escape en el modal.
- E2E dirigida: 1/1. Preflight integral: PHPUnit 287/3.525, frontend unitario 11/11, Playwright 63 aprobadas / 3 integraciones reales optativas omitidas; Composer, Pint, ESLint, build Vite, auditoria de bundle y `git diff --check` aprobados.
- Sin migraciones, escrituras MariaDB ni cambios `.env`. ERP 65%, MVP comercial 93%. Pendiente revision manual con lector de pantalla; siguiente: revisar semantica y nombres de tablas/acciones en pantallas empresariales de mayor uso.

## Nombres accesibles en tablas de reportes - 2026-12-09

- Se agregaron captions visualmente ocultos para las siete tablas del reporte comercial (existencias, servicios atendidos, ventas por moneda/dia, compras por moneda/detalle y productos mas vendidos) y para la tabla de antiguedad CxC/CxP. Los titulos visibles y el diseno no cambian.
- Las E2E verifican tablas por rol y nombre accesible en inventario, servicios y antiguedad por cartera; pruebas dirigidas: 3/3.
- Preflight completo: PHPUnit 287/3.525, frontend unitario 11/11, Playwright 63 aprobadas / 3 integraciones reales optativas omitidas; Composer, Pint, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados. Sin migraciones ni escrituras MariaDB.
- ERP 65%, MVP comercial 93%. La revision manual con lector de pantalla sigue pendiente; siguiente: revisar nombres accesibles de acciones de tabla en compras, ventas y tesoreria.

## Nombres accesibles en acciones de facturas proveedor - 2026-12-09

- La tabla de facturas de proveedor ahora tiene un caption accesible y las acciones repetidas de detalle, edición y confirmación anuncian el tipo, serie y número del comprobante. Se conserva el texto visual breve.
- La E2E de listado comprueba el nombre de la tabla y de las acciones de detalle/edición; E2E dirigida: 1/1.
- Preflight integral: PHPUnit 287/3.525, frontend unitario 11/11, Playwright 63 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas; Composer, Pint, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados. No se ejecutaron migraciones ni escrituras en MariaDB.
- Estimaciones: ERP 65%, MVP comercial 93%. Pendiente una revisión manual con lector de pantalla. Siguiente: revisar nombres contextuales de acciones en listas de compras, ventas y tesorería.

## Acciones accesibles de compras, ventas y cotizaciones - 2026-12-09

- Las acciones repetidas de aprobación, anulación, recepción, despacho, servicios y detalle incluyen el tipo y número de orden, pedido o cotización en su nombre accesible. El texto visual conserva la etiqueta breve.
- Se ampliaron E2E simuladas para verificar esos nombres y se adaptaron los flujos de devoluciones/integración a los nombres accesibles nuevos. E2E dirigidas: 3/3.
- Verificación completa: PHPUnit 287/3.525; frontend unitario 11/11; Playwright 63 aprobadas / 3 integraciones reales Laravel-MariaDB optativas omitidas; Pint, Composer, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados. El PHP empleado fue 8.3.37. No se ejecutaron migraciones ni escrituras MariaDB.
- Estimaciones: ERP 65%, MVP comercial 93%. Pendiente la revisión manual con lector de pantalla; las integraciones MariaDB deben ejecutarse solo con el esquema aislado autorizado. Siguiente: aplicar el mismo criterio a acciones repetidas en tesorería.

## Nombres de acciones de tesorería - 2026-12-09

- Los botones de cierre de sesión, detalle de cobros/pagos, reversión de movimientos y conciliación identifican el registro relacionado. Los botones de extractos y candidatos incluyen sus fechas o IDs.
- Pruebas E2E dirigidas de cobros móviles, conciliación, extractos atrasados y candidatos: 5/5. Después del cambio pasaron ESLint, compilación Vite y `git diff --check`.
- La verificación integral inmediatamente anterior a este ajuste de tesorería aprobó PHPUnit 287/3.525, frontend unitario 11/11, Playwright 63/66 con las 3 integraciones Laravel-MariaDB optativas omitidas, Composer, Pint, lint, build, auditoría del bundle y Git. No hubo migraciones ni escrituras MariaDB en ninguna de estas verificaciones.
- Estimaciones: ERP 65%, MVP comercial 93%. Pendiente revisión manual con lector de pantalla. Siguiente: revisar nombres y estados accesibles en formularios de documentos y preparar el manual de instalación/operación; las integraciones reales requieren el esquema aislado existente y autorizado.

## Formularios comerciales en viewport movil - 2026-12-09

- Se agrego una E2E que abre los formularios de compra y venta en 375x812 y verifica que los dialogos caben en el viewport y no generan desbordamiento horizontal.
- Escaneo estatico de nueve archivos de interfaz: no se encontraron campos input/select/textarea sin nombre accesible entre los patrones revisados. Este resultado no certifica accesibilidad WCAG ni reemplaza la revision manual.
- Verificacion integral: PHPUnit 287/3.525, frontend unitario 11/11, Playwright 64 aprobadas y 3 integraciones optativas omitidas. Pint, validacion Composer/plataforma PHP, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobaron.
- Las tres E2E omitidas requieren el esquema MariaDB aislado y configuracion de prueba; no se ejecutaron migraciones ni escrituras MariaDB en este preflight.
- Estimaciones mantenidas: ERP 65%, MVP comercial 93%. Pendiente: revision humana con lector de pantalla y decisiones de negocio para reembolsos/suscripciones. Siguiente: continuar con accesibilidad responsive de formularios restantes y documentacion de instalacion/operacion; ejecutar integraciones MariaDB solo con el esquema aislado ya autorizado.
## Formularios de tesoreria en viewport movil - 2026-12-09

- La E2E recorre los formularios de caja, cuenta bancaria, pago a proveedor, apertura de caja, transferencia y registro de extracto a 375x812. Verifica que los dialogos/tarjeta no exceden el ancho y que las acciones finales se alcanzan al desplazarse; no envia mutaciones.
- Prueba dirigida: 1/1. Verificacion frontend: unitarias 11/11, Playwright 65 aprobadas y 3 integraciones reales optativas omitidas, ESLint y build Vite aprobados. No hubo cambios PHP ni es aplicable Pint en esta etapa; no se ejecutaron migraciones ni escrituras MariaDB.
- ERP 65%, MVP comercial 93%. Siguientes tareas independientes: auditar el manual de instalacion/operacion contra los scripts y continuar controles responsive de reportes. Requiere intervencion humana la revision con lector de pantalla; reembolsos/suscripciones siguen pendientes de politica de negocio.
## Auditoria de instalacion y operacion - 2026-12-09

- Se contrastaron README raiz, README de backend y OPERACION_DESPLIEGUE.md con `composer.json`, `frontend/package.json`, Vite, workflow CI y scripts PowerShell existentes. Las rutas PHP 8.3, proxy local `/api`, comandos de pruebas/build, advertencia sobre `composer run setup`, opt-in MariaDB y alcance no destructivo del preflight coinciden con la implementacion; no se detectaron discrepancias que requieran editar esas guias.
- El preflight local no equivale a CI remoto ni activa integraciones MariaDB. Los pasos de release siguen sujetos a respaldo, destino y autorizacion de migraciones, decisiones de infraestructura, y pruebas manuales de accesibilidad.
- Siguiente: inspeccionar el reflow movil de reportes y el flujo financiero de reembolsos cuando se defina la politica comercial.
## Tablas de reportes en viewport movil - 2026-12-09

- Se agrego una E2E a 375x812 para los reportes: comprueba que los paneles de existencias y recepciones conservan el ancho del viewport, que las tablas extensas usan un contenedor desplazable y que la pagina no produce overflow horizontal.
- Verificacion frontend final: 11/11 unitarias, Playwright 66 aprobadas / 3 integraciones reales optativas omitidas, ESLint y build Vite aprobados. Las E2E dirigidas de formularios de tesoreria y reportes pasaron 1/1 cada una. `git diff --check` y escaneo de espacios finales aprobados.
- Backend sin cambios en esta etapa; su ultima suite completa registrada permanece en 287 pruebas / 3.525 aserciones. No se ejecutaron migraciones ni operaciones MariaDB.
- Se auditaron README y guias operativas frente a manifiestos, Vite, CI y scripts: no se hallaron discrepancias reproducibles. Estimaciones sin cambio: ERP 65%, MVP comercial 93%.
- Siguiente: continuar revision responsive de inventario, terceros y administracion de usuarios; solicitar decision de negocio para habilitar reembolsos de saldos a favor. La revision manual con lector de pantalla aun requiere una persona.
## Reflow movil de usuarios, terceros e inventario - 2026-12-09

- Una E2E adicional recorre Usuarios, Clientes y proveedores, Existencias y Kardex a 375x812. Comprueba el ancho de contenido, el borde derecho del panel y que las tablas usen desplazamiento interno cuando corresponda.
- Verificacion completa del navegador: Playwright 67 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas, incluyendo las tres E2E responsive nuevas; `npm test` 11/11 y ESLint aprobados. Build Vite aprobado en esta misma etapa antes del ultimo ajuste E2E; no se modifico codigo de aplicacion.
- No hubo cambios PHP, migraciones ni operaciones MariaDB. `git diff --check` y escaneo de espacios finales aprobados. Las guias de instalacion y operacion se contrastaron con los comandos existentes sin discrepancias.
- ERP 65%, MVP comercial 93%. Pendientes que no bloquean desarrollo: politica para reembolsar saldos a favor (decision solicitada), lector de pantalla manual (requiere persona) y verificar integraciones reales solo en el esquema MariaDB aislado autorizado.
- Siguiente: ampliar la cobertura responsive de catalogos y documentos comerciales restantes; luego priorizar la implementacion financiera de reembolsos segun la politica aprobada.
## Formularios de catalogo y documentos en viewport movil - 2026-12-09

- Se ampliaron las E2E responsive a 375x812 para alta de categorias, unidades, productos, almacenes, facturas de proveedor y cotizaciones. Comprueban bounds del formulario, acceso al boton final mediante scroll y ausencia de overflow horizontal global.
- Pruebas dirigidas de catalogos/almacenes y facturas/cotizaciones: 1/1 cada una. Suite Playwright completa actual: 69 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas. ESLint paso; las unitarias frontend mas recientes siguen en 11/11. No se modifico codigo de aplicacion, backend ni migraciones.
- Sin escrituras MariaDB. Las guias siguen contrastadas con los comandos existentes y `git diff --check` se vuelve a ejecutar al cierre documental.
- ERP 65%, MVP comercial 93%. Pendientes: politica de reembolso de saldos a favor solicitada al usuario, revision humana con lector de pantalla, y controles de produccion. Siguiente: completar el barrido responsive de listas comerciales restantes y, al recibirse la decision, implementar o cerrar formalmente el alcance de reembolsos.
## Listas comerciales y financieras en viewport movil - 2026-12-09

- Se agrego una E2E que recorre compras, ventas, facturas de proveedor, documentos financieros de venta, CxC, CxP y notas de venta a 375x812 con filas visibles. Comprueba filtros de estado de compra/venta, tablas internas y ausencia de overflow horizontal global.
- Prueba dirigida: 1/1. Playwright completa: 70 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas. ESLint aprobado. La cobertura de unitarias frontend sigue en 11/11 desde la ejecucion anterior; no se modifico codigo de aplicacion, backend ni esquema.
- Sin operaciones MariaDB o migraciones. `git diff --check` y escaneo de espacios finales se ejecutan tras la actualizacion documental.
- ERP 65%, MVP comercial 93%. Sigue pendiente la decision sobre reembolso de saldos a favor y la revision manual con lector de pantalla. Siguiente: verificar tablas de cobros/pagos y movimientos manuales en viewport estrecho, y continuar el cierre de la operacion/documentacion del MVP.

## Pagos y movimientos manuales en viewport movil - 2026-12-09

- Se agrego una E2E a 375x812 que valida una fila de pagos y abre los formularios de ingreso y egreso manual. Comprueba los limites de los dialogos, acceso a las acciones al desplazarse y ausencia de overflow horizontal; cierra los dialogos sin registrar movimientos.
- Prueba dirigida: 1/1. Playwright completa: 71 aprobadas / 3 integraciones reales Laravel-MariaDB optativas omitidas. ESLint aprobado. Las pruebas unitarias del frontend siguen en 11/11 en la ejecucion registrada previamente; esta etapa solo modifica E2E y documentacion.
- No hubo cambios backend, migraciones ni escrituras MariaDB. No se ejecutaron operaciones comerciales o financieras reales.
- Estimaciones mantenidas: ERP 65%, MVP comercial 93%. Pendientes: politica de reembolso de saldos a favor, revision manual con lector de pantalla y controles de despliegue. Siguiente: revisar el reflow movil de configuracion y administracion de roles, y seguir cubriendo pantallas operativas restantes.

## Administracion de roles y configuracion en viewport movil - 2026-12-09

- Se agrego una E2E a 375x812 para el dialogo de permisos de un rol y el formulario de parametros empresariales. Verifica limites de ancho, acceso a los controles finales, ausencia de overflow horizontal y que permisos `plataforma.*` no aparezcan en el catalogo empresarial simulado. Los formularios se cierran sin enviar cambios.
- Prueba dirigida: 1/1. Suite frontend: 11/11 unitarias y Playwright 72 aprobadas / 3 integraciones reales Laravel-MariaDB optativas omitidas. ESLint aprobado.
- No se modifico codigo de producto, backend ni esquema; no hubo operaciones ni escrituras MariaDB. `git diff --check` y el escaneo de espacios finales se ejecutan al cierre.
- Estimaciones mantenidas: ERP 65%, MVP comercial 93%. Pendientes: politica de reembolso de saldos a favor, revision humana con lector de pantalla y controles de despliegue. Siguiente: revisar a viewport estrecho las pantallas restantes de tesoreria e informes y continuar el preflight operativo.

## Preflight integral local y estado de migraciones - 2026-12-09

- `D:\tools\php83\php.exe artisan migrate:status` conecto a la base predeterminada configurada y reporto las 36 migraciones del repositorio como `Ran`; no hay migraciones pendientes. Fue solo consulta, no se aplico DDL.
- `scripts/verificar-calidad.ps1` completo: Composer validate y requisitos de plataforma, Pint en modo `--test`, PHPUnit 287/3.525, unitarias frontend 11/11, Playwright 72 aprobadas / 3 integraciones reales omitidas, ESLint, build Vite sin vaciar `dist`, auditoria de bundle y diffs Git pasaron.
- El script fuerzo SQLite en memoria para las pruebas backend y desactivo E2E reales. No se ejecuto ninguna migracion ni escritura MariaDB. Las integraciones Laravel/MariaDB siguen pendientes de un esquema aislado existente y autorizado; no se usara `camdix_erp` para ellas.
- Estimaciones: ERP 65%, MVP comercial 93%. Pendientes: decision de negocio sobre reembolso de saldos a favor, prueba concurrente MariaDB/InnoDB en esquema aislado, revision humana con lector de pantalla y decisiones/controles de despliegue.
- Siguiente: continuar la verificacion de flujos financieros y de reportes en la interfaz, documentando cualquier brecha reproducible; conservar los opt-in de MariaDB desactivados hasta confirmar el esquema aislado.

## Endurecimiento del ensayo concurrente del ultimo administrador - 2026-12-09

- Se reforzo el script de soporte existente `backend/tests/Support/mariadb_concurrencia_ultimo_admin.php`; no se creo un segundo ensayo. Ahora requiere `--run`, PHP 8.3.37, ambiente local, conexion MariaDB y esquema ya existente con prefijo `camdix_erp_concurrency_test_`; verifica MariaDB 10.4.32, columnas necesarias y motor InnoDB sin ejecutar migraciones.
- Dos procesos esperan una barrera, usan conexiones MariaDB independientes y reportan sus IDs de conexion. Antes de liberar los callbacks, el coordinador exige que `information_schema.INNODB_LOCK_WAITS` confirme la espera por el bloqueo de la fila de empresa. Verifica administradores validos por membresia activa, rol empresarial, guard y morph class.
- El script conserva los fixtures de base; solo elimina marcadores creados en su propio directorio temporal. El modo sin argumentos se verifico como guardia de opt-in sin iniciar Laravel. La revision actual no ejecuto el modo `--run`: no se autorizo un esquema aislado para este ensayo; no se uso `camdix_erp` ni se crearon bases.
- Validaciones de esta revision: PHP 8.3.37 `-l` sin errores; la suite completa backend paso **287 pruebas / 3,525 aserciones** en SQLite; Pint `--test` para el script y `git diff --check` pasaron. La guardia sin argumentos devolvio el codigo esperado 64 antes del bootstrap. No se ejecutaron migraciones ni hubo escrituras MariaDB.
- Estimaciones se mantienen: ERP 65%, MVP comercial 93%. Siguiente tarea: continuar el cierre de pantallas y reportes con pruebas no destructivas; los reembolsos siguen sujetos a politica de negocio y la comprobacion MariaDB real del guion actualizado espera esquema aislado autorizado.

## Nombres accesibles de acciones de membresias y registros - 2026-12-09

- Las acciones repetidas de la lista de usuarios ahora nombran a la persona al administrar roles o cambiar el estado de la membresia. El boton de retirar rol anuncia tanto el rol como el miembro. El CRUD comun contextualiza editar/eliminar y se contextualizaron tambien permisos de roles y detalle de notas de venta.
- Se agrego una E2E que comprueba los nombres accesibles de las acciones de una persona y su rol sin enviar cambios. La E2E dirigida paso 1/1; Playwright completa **73 aprobadas / 3 integraciones reales omitidas**; las pruebas unitarias frontend pasaron **11/11**; ESLint y build Vite pasaron.
- El primer lint paralelo al navegador encontro una condicion de carrera en `test-results`; ejecutado secuencialmente paso. El build uso `--emptyOutDir false` para preservar el contenido previo de `dist`. Sin cambios de backend, migraciones ni escrituras MariaDB.
- ERP 65%, MVP comercial 93%. Siguiente: seguir auditando nombres accesibles de acciones repetidas en listas financieras y completar comprobaciones automatizables de interfaz; la revisión manual de lector de pantalla sigue pendiente de una persona.

## Nombres accesibles de acciones de saldos y aplicaciones financieras - 2026-12-09

- La acción repetida para aplicar saldo ahora anuncia el número de la nota de crédito. Los botones para retirar aplicaciones identifican documento y cuota; en el flujo de nota de crédito también nombran la nota de origen.
- La E2E existente de aplicar saldo a una cuota valida los nombres y completa el escenario simulado sin API real. Prueba dirigida 1/1; suite Playwright **73 aprobadas / 3 integraciones reales omitidas**; unitarias frontend **11/11**; ESLint y build de producción Vite aprobados.
- No se modificó backend ni esquema; no hubo escrituras MariaDB. El build se ejecutó con `--emptyOutDir false` para preservar archivos generados existentes.
- ERP 65%, MVP comercial 93%. Siguiente: continuar la revisión de nombres de acciones en pantallas de reportes y documentos; la revisión manual con lector sigue requiriendo persona y los reembolsos esperan política de negocio.

## Tabla y acciones accesibles de documentos de venta - 2026-12-09

- La tabla de documentos comerciales de venta ahora tiene un caption oculto para tecnologías de asistencia; el botón visual «Detalle» anuncia el número concreto del documento.
- La E2E del detalle y preparación electrónica comprueba el nombre de la tabla y del botón, y conserva la verificación de que la preparación es de solo lectura y no emite comprobante ni duplica CxC.
- Validación final del frontend: Playwright **73 aprobadas / 3 integraciones reales optativas omitidas**, pruebas unitarias **11/11**, ESLint y build Vite aprobados. Sin cambios backend, migraciones, API real ni escrituras MariaDB.
- ERP 65%, MVP comercial 93%. Siguiente: continuar revisando nombres accesibles en tablas de reportes/documentos; la revisión con lector de pantalla requiere una persona y los reembolsos siguen esperando política de negocio.
## Accesibilidad de parámetros y series de documentos - 2026-12-10

- La tabla de parámetros generales y la de series de venta tienen captions accesibles. Editar/eliminar parámetros y guardar dígitos, activar, desactivar o elegir una serie ahora identifican el registro concreto.
- Se añadió una E2E para nombres de tabla y acciones de series; la prueba dirigida pasó 2/2 junto con el flujo de configuración. Suite completa Playwright: 74 aprobadas / 3 integraciones reales optativas omitidas. Unitarias frontend: 11/11; ESLint, build Vite y `git diff --check` pasaron. No hubo cambios backend, migraciones ni escrituras MariaDB.
- Estimaciones actuales: ERP 65%, MVP comercial 93%. La suite de frontend produjo advertencias de entorno `NO_COLOR`/`FORCE_COLOR`, sin fallos.

Siguiente: continuar el preflight no destructivo y revisar los reportes/documentos restantes. La prueba manual con lector de pantalla, la regla de reembolso de saldos a favor y una base aislada autorizada para la prueba de concurrencia MariaDB siguen pendientes.

## Preflight integral y auditoría de dependencias - 2026-12-10

- `scripts/verificar-calidad.ps1` completó Composer validate/requisitos, Pint, PHPUnit **287/3,525** en SQLite en memoria, unitarias frontend **11/11**, Playwright **74 aprobadas / 3 integraciones reales optativas omitidas**, ESLint, build Vite, auditoría de bundle y checks Git.
- `scripts/auditar-dependencias.ps1` reportó cero avisos Composer y cero vulnerabilidades NPM. No instaló ni actualizó dependencias.
- No se ejecutaron migraciones, integraciones Laravel/MariaDB ni escrituras financieras; el resultado SQLite no verifica concurrencia InnoDB.
- ERP completo: 65%; MVP comercial: 93%. El porcentaje representa cobertura funcional estimada, no preparación para producción.
- Próximo: continuar la revisión de operaciones de release y dependencias externas sin simular configuraciones reales. Siguen pendientes la política de reembolso, la revisión manual de lector de pantalla y decisiones del entorno productivo.

## Integracion real de extremo a extremo y concurrencia MariaDB - 2026-12-10

- La E2E `frontend/e2e/laravel-integration.spec.js` paso completa (1/1, 2.8 minutos) contra Laravel local y el esquema existente `camdix_erp_concurrency_test_20261207_102010`. Recorre onboarding, compras/recepciones, ventas/despacho/devolucion, documento financiero y CxC, cobro, factura de proveedor/CxP, pagos parciales, reportes y conciliacion. Se corrigieron solo selectores del test: espera de carga asincrona y coincidencia exacta de celdas para no confundir el texto con el nombre accesible del boton de detalle.
- `frontend/e2e/laravel-treasury-fx.spec.js` tambien paso en la ejecucion real: registro y reversion de transferencia PEN/USD.
- Se ejecuto `backend/tests/Support/mariadb_concurrencia_ultimo_admin.php` en ese esquema aislado. Dos conexiones independientes confirmaron el bloqueo de InnoDB; una retirada se confirmo y la otra hizo rollback, dejando un administrador valido. Se corrigio la comprobacion del driver Laravel (`mariadb`) que antes rechazaba el esquema con un falso negativo. Las pruebas conservan sus registros/fixtures; no se limpio la base.
- La comprobacion de estado de la base principal `camdix_erp` fue de solo lectura: 53 migraciones `Ran`, 0 `Pending`. No se ejecuto ninguna migracion en esta etapa.
- Tras los cambios de selectores se repitio `scripts/verificar-calidad.ps1`: PHPUnit **287 pruebas / 3,525 aserciones**, frontend **11/11 unitarias**, Playwright **74 aprobadas / 3 integraciones optativas omitidas**, Pint, Composer validate/requisitos, ESLint, build, auditoria del bundle y `git diff --check` aprobados.
- ERP completo: 65%; MVP comercial: 93%. Las estimaciones reflejan cobertura funcional y no aptitud para produccion. Pendientes: revision manual con lector de pantalla; politica comercial de reembolso y de planes/suscripciones; repetir el E2E del portal requiere operador y empresa fixture por variables de proceso (ya hay una ejecucion aprobada previa); dominio, respaldo/restauracion y controles del entorno productivo.
- Siguiente tarea concreta: mantener el paquete de pruebas reproducible y avanzar la documentacion de instalacion/operacion local; no habilitar reembolsos o cobros de suscripcion hasta documentar sus reglas de negocio.

## Correccion de indicadores reales del dashboard - 2026-12-10

- La E2E real detecto que la tarjeta de pedidos mostraba `—` aunque `GET /api/ventas` devolvia 200 y un total real: el estado interno del dashboard buscaba `ventas`, pero el paginador API usa `pedidos`. Se separaron la clave de la tarjeta (`ventas`) y la clave del payload (`pedidos`) en `frontend/src/App.jsx`.
- Se agrego una E2E simulada para el caso de cero pedidos y la E2E real ahora revisa que pedidos, ordenes de compra, CxC y CxP muestren conteos positivos despues del flujo comercial. Ambas pruebas pasaron; el recorrido Laravel/MariaDB aislado completo paso 1/1 (2.6 minutos).
- La verificacion integral posterior paso: PHPUnit **287/3,525**, frontend unitario **11/11**, Playwright **75 aprobadas / 3 integraciones optativas omitidas**, Pint, Composer, ESLint, build Vite, auditoria de bundle y Git. El build preservo `frontend/dist/`.
- No se ejecutaron migraciones. La base principal no fue modificada; los datos de las pruebas reales permanecen en el esquema aislado y no fueron limpiados. No se hizo commit ni push.
- Avance estimado sin cambio: ERP 65%, MVP comercial 93%. Pendientes: decision de reembolsos y politicas SaaS, repeticion optativa del portal de plataforma, revision manual de lector de pantalla e infraestructura productiva aprobada.
- Siguiente: continuar la auditoria de indicadores del dashboard por moneda y permisos, contrastando cada cifra con endpoints fuente y con escenarios de empresa distinta.

## Saldos multimoneda y permisos del dashboard - 2026-12-10

- Se añadió una E2E simulada que cambia entre dos empresas: la primera solo tiene permiso de caja y CxP, la segunda de bancos y CxC. Aunque las respuestas de tesorería incluyen ambos tipos de datos, la interfaz solo presenta las secciones autorizadas y consulta únicamente la cartera permitida; al cambiar de empresa vuelve a cargar los datos.
- La E2E real crea un ingreso bancario de USD 10.00 a tipo de cambio 3.50 y contrasta `/api/tesoreria/saldos` con el dashboard: moneda original, PEN equivalente, caja y cuenta PEN. Contrasta además los totales visibles de antigüedad CxC/CxP con sus endpoints fuente.
- La primera repetición real expiró al quedar la página de Playwright en estado de carga después de preparar datos mediante peticiones API. La prueba ahora recarga explícitamente el dashboard antes de continuar; la repetición final pasó 1/1 en 1.7 minutos. Se usó el esquema aislado existente `camdix_erp_concurrency_test_20261207_102010`; no se limpió y sus fixtures quedan retenidos.
- Preflight: PHP 8.3.37, Composer, Pint, PHPUnit **287 pruebas / 3,525 aserciones** (SQLite), frontend **11/11**, Playwright **76 aprobadas / 3 integraciones reales optativas omitidas**, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados. No se aplicaron migraciones ni se modificó la base principal.
- Avance estimado sin cambio: ERP **65%**, MVP comercial **93%**; son estimaciones de cobertura funcional, no certificación de producción. Siguen pendientes la regla de reembolso de saldos a favor, política SaaS, revisión manual con lector de pantalla e infraestructura productiva.
- Siguiente tarea concreta: documentar y reproducir la instalación y operación local, incluyendo verificación no destructiva de respaldo/restauración. No hacer reembolsos ni activar cobros de suscripción sin reglas de negocio aprobadas.

## Instalación local y guía de respaldo - 2026-12-10

- Se completó la guía de instalación en `README.md`: PHP 8.3.37 oficial, dependencias backend/frontend, creación inicial segura del `.env`, comprobación previa de conexión, revisión de migraciones y advertencia sobre `composer run setup`.
- `OPERACION_DESPLIEGUE.md` ahora incluye comandos PowerShell para identificar el destino MariaDB local, generar y verificar un dump fuera del checkout y delimitar un ensayo de restauración a un esquema vacío, aislado, existente y expresamente autorizado. La salida SQL queda sin cifrar, por lo que se exige elegir un volumen cifrado aprobado.
- Se verificaron sin conexión las versiones de `mysql.exe` y `mysqldump.exe` instalados: MariaDB 10.4.32. No se creó respaldo ni se ejecutó restauración; no hay autorización para sobrescribir datos ni se seleccionó un esquema vacío dedicado. El ensayo de recuperación permanece pendiente.
- Los cuatro bloques PowerShell de la guía pasaron análisis sintáctico sin ejecutarse; `mysqldump --help` confirma que esta instalación admite las opciones documentadas para transacción, rutinas, eventos, triggers, binarios y archivo de salida.
- No hubo cambios de código ni del esquema. El preflight completo y la E2E real del dashboard quedaron aprobados en la etapa anterior.
- Avance estimado: ERP **65%**, MVP comercial **93%**. Próximo: mantener el trabajo funcional no condicionado y programar el ensayo de restauración solo cuando exista autorización para almacenamiento cifrado y un destino aislado vacío.
- **2026-12-10 — Formato de unidad de medida para integración UBL:** la API normaliza `codigo_sunat` a mayúsculas y valida de 1 a 3 caracteres alfanuméricos ASCII; sigue siendo opcional y puede quedar `NULL`. El formulario muestra el límite. La prueba cubre normalización, rechazo de valor largo, conservación del valor previo ante actualización inválida y `NULL`; la migración no se tocó. Verificación: PHPUnit completo 288/288, 3,534 aserciones; Playwright 76 aprobadas y 3 integraciones reales omitidas por opt-in; pruebas frontend 11/11; ESLint, Vite build, Pint y `git diff --check` aprobados. Esto comprueba solo forma, no pertenencia al catálogo SUNAT/UN-ECE completo ni emisión fiscal. Referencias revisadas: [SUNAT, guía UBL 2.1 y Catálogo 03](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf) y [UNECE, Recommendation 20](https://unece.org/code-list-recommendations). Porcentajes del producto sin cambio: ERP 65% / MVP 93%; el alcance es una validación auxiliar, no un módulo nuevo. Próxima tarea: validar el catálogo oficial vigente con una fuente descargable versionada antes de habilitar la generación UBL.
- **2026-12-10 — Auditoría de dependencias:** `scripts/auditar-dependencias.ps1` terminó correctamente con PHP 8.3.37. Composer Audit no encontró avisos y `npm audit` reportó cero vulnerabilidades. El script no instaló ni actualizó paquetes/lockfiles. Este resultado fechado no sustituye la auditoría antes de un release.
- **2026-12-10 — No almacenar respuestas Laravel en caché:** la revisión de cabeceras detectó que API, exportaciones y respuestas autenticadas no enviaban una directiva explícita para impedir su almacenamiento. `AgregarCabecerasSeguridad` ahora añade `Cache-Control: no-store` globalmente, incluyendo respuestas API, web y preflight. Se amplió `CabecerasSeguridadTest`; CSP y HSTS permanecen responsabilidad del host/proxy una vez fijados los orígenes y HTTPS.
- Verificacion de cabeceras no-store: PHPUnit completo con PHP 8.3.37, 288 pruebas y 3,537 aserciones aprobadas; pruebas dirigidas de cabeceras/CORS, 4 aprobadas y 49 aserciones; Pint aprobado; `git diff --check` aprobado. La inspeccion adicional no encontro espacios finales en los archivos de esta etapa.

## Preflight integral posterior a las cabeceras HTTP - 2026-12-10

- Validacion local aprobada con PHP 8.3.37: Composer validate y platform requirements, Pint, PHPUnit 288 pruebas/3,537 aserciones en SQLite en memoria, frontend unitario 11/11, Playwright 76 aprobadas/3 integraciones reales omitidas por opt-in, ESLint, build Vite y auditoria de bundle.
- `git diff --check` y `git diff --cached --check` aprobaron; se verifico que `.env` y variantes privadas sigan excluidas, que `.env.example` este permitido y que no haya rutas sensibles rastreadas/modificadas. No se ejecutaron migraciones ni operaciones MariaDB.
- El cambio de `Cache-Control: no-store` esta cubierto para respuestas web, API y preflight CORS permitido. El listado oficial completo de `codigo_sunat` sigue sin validarse; se mantiene solo la validacion de formato hasta fijar la edicion de Catálogo 03 aplicable.
- Avance estimado sin cambio: ERP 65%, MVP comercial 93%. Pendientes que requieren politica o entorno: reembolsos, suscripciones SaaS, respaldo/restauracion autorizada, despliegue real y revision manual con lector de pantalla.

## Verificacion de fuentes para el Catalogo SUNAT 03 - 2026-12-10

- La pagina oficial de SUNAT publica las reglas CPE actualizadas al 25.11.2026 y enlaza `AjustesValidacionesCPEv20261125.xlsx`. El XLSX se obtuvo desde su enlace con referer oficial y se inspecciono localmente sin incluirlo en el repositorio.
- La hoja `Catalogos` describe el Catalogo 03 como codigo de tipo de unidad de medida comercial, pero no enumera sus valores. La guia UBL de SUNAT vincula `unitCode` al Catalogo 03 y UN/ECE Recommendation 20; muestra codigos de ejemplo y remite al anexo II para el resto.
- La lista OASIS UBL 2.0 disponible declara `UN/ECE rec 20`, `Revision 4`, agencia UNECE y contiene 1,093 codigos unicos de hasta 3 caracteres; su SHA-256 observado fue `133CD465244490AE9E10E9ABC75CC5EDDFE6A8FEF193E8F78098FC66C240A24E`. La lista OASIS UBL 2.1 disponible es Revision 8e y no equivale a la anterior. La pagina UNECE tambien publica Rec. 20 Revision 17, pero el archivo directo no estuvo accesible durante esta comprobacion.
- Como la hoja CPE vigente de SUNAT no fija la revision ni publica la lista completa, no se endurecio la API con Rec. 4 o con un subconjunto de terceros. `codigo_sunat` conserva la validacion de formato; no hay afirmacion de cumplimiento fiscal.
- No se modificaron codigo, esquema, datos ni dependencias. Proxima comprobacion: contrastar la revision vigente de Rec. 20 con el XSL/XSD o la documentacion de validacion actual de SUNAT antes de incorporar un snapshot permitido.


## Aislamiento de respuestas al cambiar el PAT - 2026-12-10

- Corregido el estado global de sesion: las cargas de usuario, empresas y permisos descartan resultados de un PAT anterior; tambien se protegen cambios de empresa y registro de empresa contra respuestas tardias. Los avisos de operaciones quedan asociados al token y empresa vigentes; el vencimiento o cambio de empresa invalida callbacks de pantallas anteriores.
- Pruebas Playwright mantienen pendientes respuestas de permisos, una lista y una mutacion. Cubren cierre y cambio de PAT, asi como cambio de empresa mientras una operacion de A sigue pendiente; las respuestas viejas no reemplazan datos ni publican avisos en el contexto nuevo.
- Verificacion: prueba dirigida Playwright 1/1; suite Playwright 80 aprobadas y 3 integraciones reales omitidas por opt-in; pruebas unitarias frontend 11/11; ESLint y build Vite aprobados.
- Suite backend completa: PHPUnit 288 pruebas y 3,537 aserciones aprobadas con PHP 8.3.37. Pint --test y git diff --check aprobaron. No se modifico backend, esquema ni datos; no se ejecutaron migraciones ni operaciones MariaDB.
- Avance estimado sin cambio: ERP 65%, MVP comercial 93%; cobertura funcional, no certificacion de produccion.
- Siguiente tarea: continuar el preflight de seguridad sin tocar MariaDB. La liquidacion financiera de devoluciones y las suscripciones cobrables siguen pendientes de politica de negocio.

## Preflight integral y dependencias - 2026-12-10

- `scripts/auditar-dependencias.ps1`: Composer sin avisos de seguridad y NPM con cero vulnerabilidades; no instaló ni actualizó paquetes.
- `scripts/verificar-calidad.ps1`: aprobó PHP 8.3.37, Composer validate/requisitos, Pint, PHPUnit 288/3,537 en SQLite en memoria, frontend unitario 11/11, Playwright 80 aprobadas y 3 integraciones reales omitidas por opt-in, ESLint, build Vite, auditoría del bundle y `git diff --check`.
- No se ejecutaron migraciones ni se accedió a MariaDB en este preflight. Las integraciones reales omitidas tienen verificaciones previas registradas contra el esquema aislado; SQLite no sustituye la prueba de concurrencia InnoDB.
- Estimación funcional sin cambio: ERP 65%, MVP comercial 93%; no es certificación de producción.
- Próximo: investigar la fuente vigente del Catálogo SUNAT 03 antes de restringir `codigo_sunat`. Siguen pendientes la política de reembolso de saldos a favor, las políticas de planes/cobranza SaaS, el ensayo autorizado de restauración y la revisión manual con lector de pantalla.

## Precisión monetaria de órdenes de compra - 2026-12-10

- Las órdenes de compra ahora calculan cada subtotal comercial a dos decimales `HALF_UP` con `BigDecimal`, alineadas con ventas. Se conserva el costo unitario de hasta 10 decimales y la escala exacta de recepción/kardex; no se alteró el esquema.
- Se agregó una prueba de borde que demuestra redondeo por línea (`1.005` → `1.01`, `1.015` → `1.02`) y que conserva los precios unitarios originales.
- Verificación con PHP 8.3.37: prueba dirigida de compras 10/10 y 111 aserciones; suite completa 289 pruebas/3,541 aserciones; Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni operaciones MariaDB.
- En la revisión normativa, la página oficial lista el XSL UBL 2.1 actualizado al 17/11/2026 y las reglas CPE al 25/11/2026. La guía UBL enlaza `unitCode` con Catálogo 03 y UN/ECE Recommendation 20, pero su lista completa remite a un anexo; la descarga del ZIP XSL actual respondió HTTP 403. No hay evidencia suficiente para fijar la edición de Rec. 20 usada por la validación vigente, así que `codigo_sunat` sigue validándose solo por formato y la emisión fiscal permanece deshabilitada.
- Estimación sin cambio: ERP 65%, MVP comercial 93%; cobertura funcional, no certificación de producción.

## Importación de extractos CSV para conciliación bancaria - 2026-12-10

- La pantalla de conciliación admite CSV normalizado con columnas `fecha`, `referencia`, `descripcion`, `sentido` e `importe`; no exige un orden fijo. El parser maneja BOM, CRLF, comillas y comas escapadas, y rechaza cabeceras/filas, fechas, sentidos e importes inválidos.
- Se limita la carga a 1 MB y 1,000 líneas. Las filas se cargan como borrador editable, se pueden revisar/corregir antes de guardar y el backend sigue validando contexto, saldo y conciliación. Hay descarga de plantilla; no se envían `empresa_id` ni datos de contexto desde el CSV.
- No se modificó backend, API, esquema ni datos; no se ejecutaron migraciones ni se accedió a MariaDB. No es un parser por proveedor bancario y las comisiones/agregados siguen requiriendo tratamiento manual.
- Verificación: pruebas dirigidas CSV 4/4; suite frontend 15/15; Playwright completa 81 aprobadas y 3 integraciones optativas omitidas; ESLint y build Vite aprobados. La prueba E2E cubre carga, revisión de datos, descarga de plantilla y envío a la API sin `empresa_id` del cliente.
- Avance funcional estimado: ERP 65%, MVP comercial 93%; estas cifras representan cobertura funcional, no preparación productiva. Próxima tarea: continuar la revisión del flujo de conciliación y sus estados parciales; conservar como pendientes el ensayo de concurrencia InnoDB en esquema aislado existente, la prueba autorizada de restauración, la política de reembolsos y planes SaaS, y la validación normativa del Catálogo SUNAT 03.

## Paginación de candidatos de conciliación - 2026-12-10

- La pantalla de conciliación ahora permite recorrer páginas de candidatos devueltas por la API (50 por página), en vez de dejar al usuario limitado a la primera página. El servidor ya paginaba el conjunto filtrado por empresa, cuenta y movimiento disponible.
- Se añadió una prueba Playwright que devuelve 50 candidatos no exactos en la primera página y un movimiento exacto en la segunda; verifica que la UI lo encuentra y permite conciliarlo.
- Verificación: prueba dirigida 1/1; suite frontend 15/15; Playwright completa 82 aprobadas y 3 integraciones optativas omitidas; ESLint y build Vite aprobados. No se modificó backend, esquema o datos y no se ejecutaron migraciones ni comandos MariaDB.
- Avance funcional estimado sin cambio: ERP 65%, MVP comercial 93%; no representa preparación productiva. Próximo: seguir revisando las tareas pendientes de tesorería y reportes, sin iniciar movimientos que dependan de políticas de reembolso o suscripción aún no definidas.

## Verificación InnoDB de conciliación concurrente - 2026-12-10

- Preflight de solo lectura: MariaDB 10.4.32; `camdix_erp` registra sus 36 migraciones como ejecutadas. El esquema existente `camdix_erp_concurrency_test_20261207_102010` tiene sus 53 migraciones ejecutadas; no se aplicaron migraciones.
- Se ejecutó `tests/Support/mariadb_concurrencia_conciliacion.php` con PHP 8.3.37 en ese esquema aislado. Dos procesos/conexiones intentaron conciliar la misma línea: una confirmó, la otra recibió HTTP 409 y quedó un solo evento inmutable. El ensayo validó InnoDB y conservó sus fixtures; no borró datos ni tocó `camdix_erp`.
- Suite backend con PHP 8.3.37 y SQLite en memoria: 289 pruebas y 3,541 aserciones aprobadas. La prueba InnoDB independiente aporta la evidencia de concurrencia real que SQLite no proporciona.
- No hubo cambios de esquema ni de archivos backend en esta verificación. Avance funcional estimado sin cambio: ERP 65%, MVP comercial 93%; no constituye certificación productiva. Próximo: revisar filtros, paginación y aislamiento de los reportes restantes; reembolsos, planes/cobros SaaS, restauración autorizada y validación SUNAT siguen pendientes.

## Exportación del libro de tesorería - 2026-12-10

- Implementado `GET /api/reportes/tesoreria/movimientos/exportar`, protegido por Sanctum, `empresa.contexto`, `reportes.exportar` y lectura de caja/bancos. El alcance se deriva de `empresa_actual`; los joins de origen también incluyen `empresa_id`. La API exige fechas y limita el período a 366 días, exporta el resultado completo en bloques y rechaza contexto o paginación enviados por el cliente.
- Añadida descarga CSV desde el libro de movimientos, solo con permiso de exportación y acceso a algún origen. Se extrae `App\Support\CsvSeguro` para compartir la neutralización de fórmulas entre reportes; la exportación evita IDs internos y detalles de transferencias.
- Pruebas nuevas cubren aislamiento entre empresas, alcance por permisos de caja/banco, períodos/contexto inválidos y neutralización de fórmulas. PHP 8.3.37: prueba dirigida de tesorería 17/17 (386 aserciones) y suite completa 292/292 (3,579 aserciones), usando SQLite en memoria.
- Frontend: pruebas unitarias 15/15; Playwright 84 aprobadas y 3 integraciones reales omitidas por condición optativa; ESLint y Vite build aprobados. Laravel Pint y `git diff --check` aprobados; la ruta confirma middleware `auth:sanctum` y `empresa.contexto`.
- No se cambiaron migraciones, no se ejecutaron migraciones ni se accedió/escribió en MariaDB. Avance estimado: ERP 65%, MVP comercial 93%; esta exportación completa el libro CSV como mejora incremental y no cambia esos porcentajes de cobertura funcional. No certifica preparación productiva.
- Siguiente tarea concreta: revisar aislamiento y filtros de reportes financieros restantes y mantener el cierre del MVP navegable. Reembolsos, planes/suscripciones cobrables, restauración operativa, catálogo SUNAT aplicable y configuración productiva siguen sujetos a política, autorización o verificación humana.

## Revisión de guías de instalación y operación - 2026-12-10

- Revisión estática de `README.md`, `backend/README.md`, `OPERACION_DESPLIEGUE.md` y los scripts `verificar-calidad.ps1`, `auditar-dependencias.ps1` y `auditar-bundle-frontend.ps1`, contrastados con la estructura real de `backend/` y `frontend/`.
- Las instrucciones usan PHP oficial 8.3, PowerShell, npm/Composer bloqueados, separan pruebas SQLite de MariaDB, advierten que `composer run setup` migra y describen el preflight sin lectura de `.env` ni migraciones. No encontré comandos destructivos ni una contradicción que requiera corregir esos documentos.
- Revisión de solo lectura: no se ejecutaron scripts, migraciones ni comandos MariaDB y no se modificaron credenciales. Siguiente tarea funcional: continuar auditoría de filtros y aislamiento en los reportes financieros restantes.

## Informe de documentos financieros de venta - 2026-12-10

- Añadido `GET /api/reportes/documentos-financieros-venta` y su exportación CSV. El reporte toma únicamente documentos financieros confirmados en el periodo y resume por moneda subtotal, descuento, base imponible, impuesto y total; pagina el detalle y une cliente usando las claves `empresa_id` e `id`.
- La autorización exige `reportes.ver` y `ventas.documentos_financieros.ver`; el CSV exige también `reportes.exportar`. No acepta ámbito de empresa del cliente, usa el `empresa_actual` del request y neutraliza fórmulas en textos. La UI presenta tabla, totales, paginación, impresión y descarga condicionada a permisos.
- Se mantuvo separado del indicador de despachos: este representa valor operativo aproximado por cantidad/precio menos costo de kardex y no debe interpretarse como venta financiera, resultado contable ni importe fiscal. El informe nuevo identifica documentos `comercial_no_fiscal`; cada documento origina una sola cuenta por cobrar por la lógica financiera existente.
- Verificación con PHP 8.3.37: `ReportesApiTest` 10/10 (188 aserciones); suite backend 294/294 (3,618 aserciones), SQLite en memoria. Frontend: pruebas unitarias 15/15, Playwright 84 aprobadas y 3 integraciones reales optativas omitidas, ESLint y build aprobados. E2E dirigida del informe 2/2.
- No se agregaron migraciones, no se ejecutó Artisan migrate y no se leyó ni modificó `.env`; MariaDB no fue consultada ni modificada. `Pint` pasó en los archivos PHP cambiados.
- Avance funcional estimado: ERP completo 66%, MVP comercial navegable 94%. Son porcentajes de cobertura funcional aproximada, no de preparación para producción. Pendientes relevantes: reporte de facturas proveedor/CxP confirmadas, cerrar reportes y dashboard, reembolsos y reglas comerciales SaaS, validación oficial SUNAT y preparación operativa del despliegue.
- Siguiente tarea concreta: implementar el informe paginado y exportable de facturas de proveedor confirmadas y cuentas por pagar originadas, reutilizando la empresa activa y permisos de compras/CxP; luego completar indicadores financieros del dashboard.

## Informe de facturas de proveedor confirmadas y CxP - 2026-12-10

- Implementados `GET /api/reportes/facturas-proveedor-confirmadas` y `/exportar`. El informe parte de cuentas por pagar reconocidas y facturas confirmadas; filtra el periodo por fecha de reconocimiento de la deuda, lista proveedor, comprobante, orden, condición de pago, moneda, tipo de cambio e importes original/base. Las cifras por moneda corresponden a obligaciones reales, no a órdenes ni recepciones.
- Los endpoints requieren `reportes.ver`, `compras.facturas.ver` y `cuentas_por_pagar.ver`; CSV agrega `reportes.exportar`. El tenant proviene de `empresa_actual`; facturas, obligaciones, proveedor y orden se enlazan con `empresa_id`. CSV neutraliza fórmulas y el frontend presenta detalle, totales, paginación, impresión y descarga según permisos.
- Se agregaron pruebas de aislamiento A/B, fecha de reconocimiento, importes, rechazo de `empresa_id`, CSV seguro y permisos conjuntos. PHP 8.3.37: `ReportesApiTest` 12/12 (227 aserciones); suite completa 296/296 (3,665 aserciones) en SQLite en memoria.
- Frontend: 15/15 pruebas unitarias, Playwright 84 aprobadas y 3 integraciones MariaDB optativas omitidas; ESLint y build Vite aprobados. La E2E dirigida de reportes pasó 2/2 y la aserción adicional de ocultamiento sin permisos pasó 1/1. Pint pasó.
- Sin migraciones, acceso a MariaDB, cambios de datos ni cambios en `.env`. Avance funcional estimado: ERP completo 67%, MVP comercial navegable 95%; no equivale a preparación para producción.
- Próxima tarea concreta: revisar y completar indicadores financieros reales del dashboard, con permisos independientes y aislamiento al cambiar de empresa; después continuar preparación SaaS y cierre operativo del MVP.

## Antigüedad de saldos visible en dashboard - 2026-12-10

- El dashboard ahora muestra CxC/CxP por moneda con el total y los cinco tramos de vencimiento que ya devuelve el reporte. Conserva importes como cadenas decimales y no calcula saldos en JavaScript.
- La consulta continúa condicionada a `reportes.ver` más el permiso específico de la cartera. La E2E usa importes y moneda diferentes para A y B y verifica que el cambio de empresa quita las cifras previas y carga únicamente las autorizadas.
- Archivos: `frontend/src/App.jsx`, `frontend/src/tesoreria.css`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Verificación: Playwright dirigida 1/1; suite E2E 84 aprobadas y 3 integraciones reales omitidas por opt-in; pruebas frontend 15/15; ESLint y build Vite aprobados. No hubo cambios backend ni de esquema; no se ejecutaron migraciones ni se accedió a MariaDB.
- PHP 8.3.37: suite backend completa 296/296 y 3,665 aserciones en SQLite en memoria.
- Estimaciones funcionales: ERP 67%, MVP comercial navegable 95%; no representan preparación para producción. Pendientes: políticas de reembolso y suscripciones, revisión manual con lector de pantalla y validaciones operativas que requieren entorno autorizado.
- Siguiente tarea concreta: continuar con las tareas de cierre funcional e integración de pantallas SaaS/plataforma según el alcance existente, sin habilitar cobros de suscripción ni reembolsos hasta tener reglas comerciales aprobadas.

## Indicador mensual de documentos financieros de venta en dashboard - 2026-12-10

- El dashboard muestra el total mensual de documentos financieros de venta confirmados, separado por moneda y cantidad de documentos. La etiqueta indica claramente que son documentos comerciales no fiscales; no los confunde con pedidos, despachos o ingresos fiscales.
- La consulta usa el reporte existente, omite `empresa_id` del cliente y solo se solicita con `reportes.ver` y `ventas.documentos_financieros.ver`. Los importes se presentan directamente desde la API y las respuestas atrasadas no deben sustituir cifras de otra empresa.
- Archivos de implementación: `frontend/src/App.jsx`, `frontend/src/tesoreria.css` y `frontend/e2e/auth-company-dashboard.spec.js`. Documentación actualizada: `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. No hubo cambios backend, migraciones ni operaciones MariaDB.
- Verificación específica actualizada: Playwright de permisos, cambio de empresa y respuesta financiera atrasada 3/3; frontend unitario 15/15; ESLint y build Vite aprobados; backend `ReportesApiTest` 12/12 (227 aserciones) y suite PHPUnit 296/296 (3,665 aserciones) en SQLite; Pint, `git diff --check` y revisión de espacios finales aprobados.
- La suite E2E serial actual terminó con `--workers=1`: 86 aprobados y 3 omitidos (89 casos). En la corrida paralela anterior de 88 casos hubo 79 aprobados, 6 fallidos al preparar el inicio de sesión y 3 omitidos; los seis pasaron al repetirse serialmente. No se reprodujo una falla funcional; la causa de la inestabilidad paralela no quedó determinada.
- La investigación de Catálogo SUNAT 03 no cambió la validación existente: la guía SUNAT remite a UN/ECE Recommendation 20, pero no se pudo descargar el XSL oficial vigente desde el enlace consultado (HTTP 403), por lo que no se confirmó la revisión exacta que deben aceptar las reglas actuales.
- Preflight MariaDB de solo lectura: `D:\tools\php83\php.exe artisan migrate:status --no-ansi` no pudo conectar porque `127.0.0.1:3306` rechazó la conexión a `camdix_erp`. No se encontró proceso `mysqld`/`mariadbd` ni servicio local con ese nombre. El estado Ran/Pending no pudo verificarse; no se inició el servidor ni se ejecutaron migraciones.
- Avance estimado sin cambio: ERP 67%, MVP comercial navegable 95%. Es cobertura funcional aproximada, no preparación para producción. Permanecen las decisiones comerciales de reembolsos y suscripciones, revisión manual con lector de pantalla y validaciones operativas con infraestructura autorizada.
- Próxima tarea concreta: continuar con la auditoría de cierres funcionales de reportes/dashboard y pantallas SaaS que no dependan de decisiones de política pendientes; usar una corrida Playwright serial como comprobación completa en este entorno hasta identificar la causa de las fallas paralelas.

## Regresión del límite de inicio de sesión de plataforma - 2026-12-10

- El login de plataforma ya aplicaba `throttle:5,1`; se agregó una prueba Feature que fija el contrato de seguridad: cinco intentos fallidos desde la misma IP reciben 422 y el sexto recibe 429, sin crear tokens.
- No se cambió la lógica de autenticación ni las rutas, no hubo migraciones ni operaciones de base de datos.
- Verificación: `PlataformaApiTest` 11/11 (73 aserciones); suite PHPUnit 297/297 (3,672 aserciones) con PHP 8.3.37/SQLite; Pint aprobado. Frontend: 15/15 unitarias, ESLint y build aprobados; Playwright serial 86 aprobadas/3 integraciones reales omitidas. `git diff --check` aprobado.
- El preflight MariaDB sigue pendiente: el proceso/servicio local no está activo y la conexión a `127.0.0.1:3306` fue rechazada. No se inició XAMPP ni se ejecutaron migraciones.
- Avance estimado sin cambio: ERP 67%, MVP comercial navegable 95%. Próxima tarea: continuar revisiones de seguridad del portal/plataforma que no definan planes ni cobros; retomar el estado de migraciones e integración real cuando MariaDB local esté disponible y se confirme el esquema de prueba.

## Pruebas de aprovisionamiento de operadores de plataforma - 2026-12-10

- Se añadieron pruebas para el comando existente `plataforma:crear-administrador`: recorta nombre, normaliza correo, verifica el hash de la clave, no crea PAT, rechaza claves cortas/no confirmadas y rechaza correos duplicados.
- Solo cambió `backend/tests/Feature/PlataformaApiTest.php`; modelo, comando y esquema permanecen intactos.
- Verificación con PHP 8.3.37: `PlataformaApiTest` 14/14 (82 aserciones); suite PHPUnit completa 300/300 (3,681 aserciones); Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni acceso a MariaDB.
- Avance funcional estimado sin cambio: ERP 67%, MVP comercial 95%. MariaDB local sigue sin proceso/servicio activo y no se pudo leer el estado Ran/Pending.

## Proteccion contra rollback de datos de plataforma - 2026-12-10

- Se agregaron pruebas para confirmar que la migracion de operadores y auditorias rechaza `down()` cuando existen registros de auditoria, operadores o PAT huerfanos de plataforma, conservando esos datos.
- `PlataformaApiTest` paso 17/17 (88 aserciones); la suite completa paso 303/303 (3,687 aserciones) con PHP 8.3.37 y SQLite en memoria. Pint y `git diff --check` pasaron.
- Las llamadas de `down()` ocurrieron unicamente en las pruebas con SQLite en memoria y se detuvieron en las guardas antes de DDL. No se ejecutaron migraciones sobre MariaDB ni se modificaron datos locales.
- La comprobacion de MariaDB local sigue pendiente porque `127.0.0.1:3306` rechazo la conexion en el preflight previo. Avance estimado: ERP 67%, MVP navegable 95%; son estimaciones de cobertura funcional, no preparacion de produccion.
- Proxima tarea: continuar el cierre seguro del portal SaaS en areas independientes de politicas comerciales; reintentar inspeccion MariaDB cuando el servicio este disponible y autorizado.

## Procedimiento de revision y recuperacion controlada de administrador - 2026-12-10

- Se documento `PROCEDIMIENTO_RECUPERACION_ADMINISTRADOR.md`: predicado de administrador valido alineado con `ProteccionAdministradorService`, consulta MariaDB de solo lectura para detectar empresas sin administrador y controles de aprobacion, bloqueo, transaccion, auditoria y verificacion para un futuro flujo separado.
- El procedimiento no ejecuta ni habilita escrituras. La recuperacion sigue sin implementarse; no cambia membresias ni asignaciones. La consulta no se ejecuto porque MariaDB local esta fuera de linea.
- La consulta y el procedimiento se contrastaron con el servicio, los modelos y las columnas reales de `empresa_usuario`, `roles` y `model_has_roles`. No hubo cambios de esquema ni datos.
- Proxima tarea: continuar el cierre de seguridad y operacion del portal SaaS sin asumir planes, cobros ni reembolsos; la revision manual con lector de pantalla y la integracion real contra MariaDB requieren sus entornos/participantes correspondientes.

## Procedimiento de administrador y preflight integral - 2026-12-10

- Se creo `PROCEDIMIENTO_RECUPERACION_ADMINISTRADOR.md`, con consulta de solo lectura alineada al predicado de `ProteccionAdministradorService` y controles para un eventual flujo de recuperacion. La recuperacion no esta implementada y no se tocaron membresias ni asignaciones.
- Se verificaron las fuentes oficiales de SUNAT: su Anexo E (2017) identifica el Catalogo 03 con UN/ECE Recommendation 20 Revision 4; la guia UBL 2.1 asigna `unitCode` al Catalogo 03 y especifica `an..3`. La hoja de reglas CPE 2026 inspeccionada nombra Catalogo 03 pero no publica la lista completa ni identifica la revision que utiliza el validador actual. La descarga del PDF enlazado por la pagina de informacion SUNAT agoto el tiempo de espera; por ello no se cambio la validacion de pertenencia y se mantiene solo el formato de hasta 3 caracteres.
- El preflight `scripts/verificar-calidad.ps1` termino con codigo cero: Composer validate/requisitos PHP, Pint, PHPUnit completo (303 pruebas, 3,687 aserciones), frontend unitario (15/15), Playwright (86 aprobadas, 3 integraciones reales omitidas), ESLint, Vite build, auditoria de bundle y checks Git aprobados.
- MariaDB local sigue sin proceso/servicio visible y TCP 3306 no responde. No se ejecutaron migraciones ni consultas a la base, y no se iniciaron servicios.
- Avance estimado permanece en ERP 67% / MVP comercial navegable 95%; mide cobertura funcional, no preparacion productiva. Pendientes de persona/entorno: revision manual con lector de pantalla, integracion MariaDB autorizada, respaldo/restauracion aprobados y politicas de suscripcion/reembolsos.
- Proxima tarea: continuar cierre de seguridad/operacion SaaS que no requiera decisiones comerciales; conservar `codigo_sunat` como validacion de forma hasta verificar la lista/version exactas usadas por SUNAT.
- Referencias: [SUNAT, Anexo E de catalogos](https://www.sunat.gob.pe/legislacion/superin/2017/anexoE-245-2017.pdf), [SUNAT, guia UBL 2.1](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf) y [SUNAT, informacion de interes](https://orientacion.sunat.gob.pe/05-informacion-de-interes).

## Sesiones de operadores del portal de plataforma - 2026-12-10

- Se añadieron GET /api/plataforma/auth/sesiones y DELETE /api/plataforma/auth/sesiones/{sesion}. El listado pagina metadatos de PAT vigentes propios y omite hash y capacidades; la revocación se limita a PAT del operador autenticado con empresa_id NULL. Tokens ajenos o empresariales responden 404.
- El portal muestra dispositivo, fechas y estado; revocar otra sesión requiere confirmación. La sesión actual se identifica y las respuestas pendientes se invalidan cuando se cierra o expira la sesión. E2E a 375×812 verifica el desplazamiento de la tabla contenido en su panel y el diálogo dentro del viewport; el HTML del portal recorta el desbordamiento exterior.
- Pruebas: PlataformaApiTest 20/20 (116 aserciones); PHPUnit 306/306 (3,723 aserciones); frontend unitario 15/15; Playwright 87 aprobadas y 3 integraciones reales omitidas por requerir Laravel/MariaDB aislado. Pint, Composer, ESLint, build Vite, auditoría de bundle y Git checks aprobados.
- No hubo migraciones ni acceso a MariaDB. El avance estimado sigue en ERP 67% / MVP navegable 95%, como cobertura funcional y no como preparación productiva.
- Próxima tarea: continuar controles SaaS independientes de políticas de precios/cobros; mantener pendiente la revisión manual con lector de pantalla y la integración MariaDB autorizada.

## Revisión de referencias oficiales del Catálogo 03 — 2026-12-10

- El Anexo II de la R.S. 237-2023/SUNAT identifica UN/ECE Recommendation 20 Revision 13 para su formato de importación de existencias. Es una referencia válida para ese proceso, pero no prueba que el validador de CPE use la misma revisión.
- El Anexo E de SUNAT de 2017 y la guía UBL 2.1 consultada identifican Revision 4 para el Catálogo 03/`unitCode` CPE y el formato `an..3`. La página CPE anuncia reglas al 25-11-2026 y XSL 2.1 al 17-11-2026; no se obtuvo su lista desde este entorno porque los enlaces oficiales XLSX/XSL y el XLS UNECE devolvieron HTTP 403 en el navegador y PowerShell.
- No se endureció ni cambió `unidades_medida.codigo_sunat`: continúa opcional y validado solo por formato. No hubo cambios de código, esquema, datos ni dependencias.
- Próxima comprobación: obtener por un canal oficial accesible el artefacto CPE vigente y verificar allí la revisión y los códigos antes de importar un catálogo permitido. Los reembolsos de saldos siguen pendientes de reglas explícitas de liquidación; MariaDB local continúa fuera de línea según la verificación de hoy.
- Fuentes: [SUNAT, Anexo II de la R.S. 237-2023](https://www.sunat.gob.pe/legislacion/superin/2023/anexo-000237-2023.pdf), [SUNAT, guías y manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [SUNAT, Anexo E de 2017](https://www.sunat.gob.pe/legislacion/superin/2017/anexoE-245-2017.pdf), [guía UBL 2.1](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf) y [UNECE, recomendaciones de listas](https://unece.org/trade/uncefact/cl-recommendations).

## Privacidad de cartera en el libro de tesorería - 2026-12-10

- La revisión encontró que `GET /api/movimientos-tesoreria` cargaba cobros, pagos y terceros para cualquier usuario con lectura de caja/banco. Se limitó cada relación y sus identificadores al permiso adicional `cuentas_por_cobrar.ver` o `cuentas_por_pagar.ver` correspondiente. El listado conserva los datos del movimiento y el filtrado de origen permitido.
- Se añadieron pruebas para caja sin permiso CxC, banco sin permiso CxP, y casos autorizados que sí muestran el cliente/proveedor. No se modificó el esquema, rutas ni frontend.
- Verificación con PHP 8.3.37: pruebas dirigidas 2/2 (94 aserciones); suite completa 306/306 (3,743 aserciones); Pint dirigido y `git diff --check` aprobados. La suite usa SQLite en memoria; no demuestra concurrencia MariaDB.
- No se ejecutaron migraciones, no se accedió a MariaDB ni se modificaron `.env` o datos. Estado local previo: MariaDB rechazó conexión en `127.0.0.1:3306`; integración real queda pendiente cuando vuelva a estar disponible el esquema de pruebas aislado.
- Avance funcional estimado permanece en ERP 67% / MVP comercial 95%, como cobertura aproximada y no como preparación productiva. Siguiente tarea: continuar una revisión equivalente de exposición de datos en reportes y dashboard; las políticas de reembolso y suscripción siguen requiriendo reglas de negocio.

## Moneda base desconocida en reportes - 2026-12-10

- La revisión de reportes detectó un fallback visual que etiquetaba importes equivalentes como PEN aun cuando el resumen fallaba y la empresa activa no informaba su moneda base. Ahora la UI usa la moneda del resumen o de la empresa validada; si ninguna está disponible, representa esos equivalentes como no disponibles.
- Se añadió una regresión E2E que simula empresa sin moneda base, fallo del resumen e importes de venta en USD; verifica que conserva el importe original y no presenta PEN ni equivalentes inventados.
- Archivos: frontend/src/App.jsx, frontend/e2e/auth-company-dashboard.spec.js, AGENTS.md, PLAN_DESARROLLO.md y PROGRESO.md.
- Verificación frontend: Playwright dirigido 1/1; suite E2E serial 88 aprobadas y 3 integraciones reales omitidas por opt-in; pruebas unitarias 15/15; ESLint y build Vite aprobados. La primera corrida paralela coincidió con otra ejecución E2E y falló por conflicto del servidor temporal; se repitió serialmente y pasó.
- git diff --check pasó. No se modificó backend ni esquema; no se ejecutaron migraciones ni se accedió a MariaDB. Backend sin cambios en esta etapa; última suite verificada en la etapa previa: 306/306 y 3,743 aserciones con SQLite en memoria.
- Estimaciones funcionales permanecen ERP 67% / MVP comercial navegable 95%; expresan cobertura aproximada, no preparación para producción. Siguiente tarea: completar la revision de controles del portal SaaS que no dependa de precios, cobros ni reembolsos; reabrir la verificacion MariaDB y Catalogo SUNAT solo cuando los entornos y la fuente oficial sean accesibles.
## Rollback de auditoría del portal SaaS - 2026-12-10

- Se comprobó que el cambio de estado de una empresa y su auditoría son atómicos: una falla simulada al crear el evento conserva empresa.activo y no deja una fila de auditoría parcial. La ruta ya bloquea la fila de empresa, y una solicitud con el mismo estado no duplica eventos.
- Se añadieron tres pruebas Feature: rollback si falla la auditoría, rechazo de sesión Sanctum transitoria y rechazo de PAT persistente de User con empresa_id nulo; no cambian rutas, controladores, migraciones ni datos.
- Verificación con PHP 8.3.37: prueba dirigida 1/1 (3 aserciones), suite completa 309/309 (3,749 aserciones), Pint --test y git diff --check aprobados. PHPUnit usa SQLite en memoria; no demuestra el bloqueo concurrente de MariaDB/InnoDB.
- No se ejecutaron migraciones ni se accedió a MariaDB. Avance funcional permanece ERP 67% / MVP comercial 95%, como cobertura aproximada.
- Siguiente tarea: continuar la revisión de controles operativos SaaS independientes de precios, cobros y reembolsos; integrar planes únicamente tras documentar su política comercial.
## Disponibilidad de fuentes SUNAT CPE - 2026-12-10

- La página oficial Guías y Manuales anuncia reglas de validación CPE actualizadas al 25-11-2026 y XSL 2.1 al 17-11-2026. La guía UBL oficial accesible es de 2017 y documenta el formato del campo, pero no confirma la lista vigente de códigos del Catálogo 03.
- Se intentó consultar los dos artefactos oficiales enlazados (XLSX de reglas y ZIP XSL) desde el navegador y con solicitudes HEAD de PowerShell; ambos devolvieron HTTP 403. No se obtuvo una fuente autoritativa accesible para cerrar la lista actual.
- Se conserva sin cambios la regla actual: codigo_sunat es opcional y se valida por formato de 1 a 3 caracteres alfanuméricos; no se afirma pertenencia completa al catálogo ni cumplimiento fiscal.
- No hubo cambios de código, datos, esquema o dependencias, migraciones ni acceso a MariaDB. La prueba de conectividad previa a 127.0.0.1:3306 sigue sin encontrar el servicio.
- Siguiente paso: obtener el artefacto vigente por un canal oficial accesible y contrastarlo antes de añadir validación de pertenencia o cargar un catálogo.
- Fuentes: [SUNAT, Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) y [SUNAT, guía UBL 2.1 de factura](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf).

## Revalidación de estado de operador SaaS - 2026-12-10

- Se añadió una prueba Feature que emite un PAT de plataforma, desactiva después al operador y comprueba que el PAT ya no puede consultar `/api/plataforma/auth/me` (HTTP 403). El registro del PAT permanece: el middleware bloquea por estado y no revoca sesiones automáticamente.
- La revisión confirma que `VerificarAdministradorPlataforma` vuelve a consultar `activo` en cada solicitud protegida. No se modificaron el middleware, rutas, autenticación, esquema ni datos persistentes.
- Verificación con PHP 8.3.37: prueba dirigida 1/1 (2 aserciones), suite completa 310/310 (3,751 aserciones) y Pint aprobado. El primer lanzador de Pint intentó usar PHP 8.2 de XAMPP y fue rechazado por Composer; la invocación directa con `D:\tools\php83\php.exe vendor\bin\pint` pasó. `git diff --check` queda para la comprobación final. MariaDB no acepta conexiones en `127.0.0.1:3306`; no se ejecutaron migraciones ni se iniciaron servicios.
- Avance funcional: ERP 67%, MVP comercial navegable 95% (estimaciones de cobertura, no de preparación productiva). Próxima tarea: seguir controles SaaS independientes de planes/cobros/reembolsos; continuar integración MariaDB cuando exista un esquema aislado disponible.

## Moneda base ausente en los saldos del dashboard - 2026-12-10

- Se ajustó el resumen de tesorería del dashboard: mantiene el saldo de caja/banco en su moneda original y no asigna etiqueta ni moneda inventada al equivalente base cuando la empresa activa no informa `codigo_moneda`.
- Se añadió prueba E2E con monedas PEN y USD, saldo equivalente devuelto por la API y moneda base desconocida; comprueba ambos saldos originales y la indicación de equivalente no disponible.
- Archivos: `frontend/src/App.jsx`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`.
- Verificación: E2E dirigido 1/1; Playwright serial 89 aprobadas y 3 integraciones reales omitidas por requerir Laravel/MariaDB aislado; pruebas unitarias 15/15; ESLint y build Vite aprobados. `git diff --check` queda para la comprobación final. No se modificó PHP backend, por lo que no hizo falta Pint backend. MariaDB sigue sin responder en el puerto local; no se ejecutaron migraciones ni se iniciaron servicios.

## Cierre de otras sesiones de plataforma - 2026-12-10

- Se añadió `DELETE /api/plataforma/auth/sesiones`, protegido por `auth:sanctum` y `plataforma.operador`. Revoca idempotentemente solo los PAT `empresa_id IS NULL` del operador autenticado, excluye el PAT actual y devuelve el número revocado; no afecta PAT empresariales ni de otros operadores.
- El portal ofrece el cierre con confirmación, conserva la sesión actual y recarga los metadatos. Cancelar el diálogo no realiza la solicitud.
- Archivos: `backend/app/Http/Controllers/Api/PlataformaController.php`, `backend/routes/api.php`, `backend/tests/Feature/PlataformaApiTest.php`, `frontend/src/PlataformaApp.jsx`, `frontend/src/plataforma.css`, `frontend/e2e/plataforma-portal.spec.js`, `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`.
- Verificación: Feature dirigida 1/1 (10 aserciones), ruta protegida confirmada con `route:list`, E2E dirigida 1/1. Suite backend 311/311 (3,766 aserciones); frontend unitario 15/15, Playwright serial 90 aprobadas y 3 integraciones reales omitidas (93 casos), ESLint, build y auditoría del bundle aprobados. Pint ejecutado con PHP 8.3.37. `git diff --check` y revisión completa de espacios finales aprobados.
- Avance estimado permanece en ERP 67% y MVP comercial navegable 95%; estas cifras son cobertura funcional aproximada, no preparación productiva. MariaDB local no acepta conexiones; políticas de suscripción/reembolso y revocación de sesiones al desactivar operadores permanecen pendientes.

## Correccion de avisos de seguridad en dependencias - 2026-12-10

- La auditoria Composer detecto avisos en Laravel Framework 13.45.0 y Guzzle 8.6.2. Se actualizaron el lockfile y paquetes transitivos compatibles: Laravel Framework 13.46.0 y Guzzle 8.7.0; no se ampliaron las restricciones de dependencias de Composer en esta etapa.
- Verificado con PHP 8.3.37: composer validate --no-check-publish, composer check-platform-reqs, composer audit --locked, artisan --version (Laravel 13.46.0), artisan test (311 pruebas, 3,781 aserciones), Pint --test y git diff --check. La auditoria Composer no reporta avisos.
- No se ejecutaron migraciones ni se modifico la base de datos. MariaDB local rechaza TCP en 127.0.0.1:3306; las pruebas de esta corrida usan SQLite y no verifican comportamiento/concurrencia InnoDB.
- Archivos de esta etapa: backend/composer.lock, AGENTS.md, PROGRESO.md y PLAN_DESARROLLO.md. backend/composer.json ya contenia cambios locales de Spatie y no se altero como parte de esta actualizacion.
- El cambio corrige los avisos revisados en esta auditoria; mantener la verificacion de dependencias como gate periodico. Avance funcional estimado: ERP 67% / MVP navegable 95%; no representa disponibilidad productiva.

## Validacion de parametros en exportacion de ventas - 2026-12-10

- La exportacion completa de ventas ahora rechaza empresa_id, pagina y por_pagina. Antes ignoraba esos parametros y seguia usando correctamente empresa_actual; el ajuste alinea el contrato con los otros informes y evita que el cliente sugiera un ambito o limite diferente.
- ReportesApiTest paso 12/12 (230 aserciones). Suite PHPUnit completa con PHP 8.3.37: 311/311 (3,784 aserciones). Pint dirigido, git diff --check y auditoria de lockfiles (Composer y NPM, cero avisos) aprobados.
- No hubo migraciones ni cambios de datos. MariaDB local sigue inaccesible en TCP 3306. Archivos: backend/app/Http/Controllers/Api/ReportesController.php, backend/tests/Feature/ReportesApiTest.php, AGENTS.md, PROGRESO.md y PLAN_DESARROLLO.md.
- Avance funcional estimado sigue en ERP 67% / MVP navegable 95%. Siguiente: ampliar la revision de reportes financieros y aislamiento; verificar MariaDB e InnoDB cuando el servicio y un esquema de pruebas autorizado esten disponibles.

## Coherencia de reportes y cortes historicos - 2026-12-10

- La auditoria de solo lectura no encontro una ruta evidente de fuga entre empresas en ReportesController, ReportesService ni AntiguedadSaldosService. Sus consultas reciben empresa_actual y los joins revisados incluyen empresa_id.
- La exportacion CSV de ventas rechaza empresa_id, pagina y por_pagina. En React, cambiar Desde/Hasta reinicia las paginas de ventas financieras, facturas, servicios y compras; inventario mantiene su paginacion al no depender del periodo.
- Se agrego E2E que pagina servicios/compras, acorta el periodo y comprueba que vuelve a pagina 1 con resultados. Se amplio la prueba de antiguedad para verificar una aplicacion registrada despues del corte y una reversion efectiva posterior; el saldo historico cambia solo en el corte que corresponde.
- Se aclaro y probo la politica de permisos: las vistas JSON necesitan reportes.ver y permiso de lectura del modulo. La API de exportacion requiere reportes.exportar y lectura del modulo, sin reportes.ver adicional; la UI oculta la pagina si no se tiene reportes.ver.
- Verificacion: ReportesApiTest 13 pruebas; antiguedad dirigida 1/1; PHPUnit completo 312 pruebas y 3,792 aserciones; E2E Playwright serial 91 aprobadas y 3 integraciones reales omitidas por requerir MariaDB; pruebas unitarias 15/15, ESLint, build, Pint y git diff --check aprobados.
- MariaDB sigue sin responder en 127.0.0.1:3306. No se ejecutaron migraciones ni se escribieron datos. Avance funcional estimado permanece ERP 67% / MVP navegable 95%, no preparacion productiva.
- Siguiente tarea: seguir con mejoras independientes del portal SaaS y reportes; verificar con MariaDB/InnoDB en esquema aislado al estar disponible.

## Revalidacion del enlace al catalogo CPE - 2026-12-10

- Se revisaron las paginas oficiales de SUNAT CPE y Orientacion. La pagina vigente de guias enlaza el Anexo V (Catalogo de codigos) publicado bajo la R.S. 340-2017; su URL de descarga `anexoV-340-2017.pdf` responde HTTP 404 al verificarla desde PowerShell. La pagina tambien anuncia reglas CPE del 25/11/2026 y XSL UBL 2.1 del 17/11/2026.
- Esto precisa el bloqueo anterior: el indice oficial existe, pero el enlace visible al anexo del catalogo es historico y no entrega el archivo. La fuente CPE accesible indica que `unitCode` usa Catalogo 03/UN-ECE Rec. 20, pero no permite verificar aqui la lista/revision aplicable actualmente al validador. No se endurecio la validacion de `codigo_sunat` ni se declaro conformidad fiscal.
- La preparacion electronica existente permanece en modo solo lectura y mantiene `emision_fiscal_habilitada=false`. No hubo cambios de backend, esquema, datos, dependencias ni migraciones. MariaDB tampoco esta disponible: `php artisan migrate:status` fallo porque se rechazo TCP en `127.0.0.1:3306`.
- Fuentes consultadas: [SUNAT CPE, Guias y Manuales](https://cpe.sunat.gob.pe/guias-y-manuales), [SUNAT Orientacion, Anexos](https://orientacion.sunat.gob.pe/10-anexos), [SUNAT Orientacion, Anexo V enlazado](https://orientacion.sunat.gob.pe/sites/default/files/inline-files/anexoV-340-2017.pdf) y [SUNAT, reglas de validacion](https://orientacion.sunat.gob.pe/04-reglas-de-validacion).
- Siguiente tarea: obtener un artefacto CPE vigente por un canal oficial accesible antes de incorporar catalogos; continuar en paralelo con trabajo no fiscal y controles SaaS que no requieran politica comercial.
- Preflight adicional: Composer audit sin avisos; requisitos de plataforma de Composer satisfechos con PHP 8.3.37; `npm audit` sin vulnerabilidades. `artisan migrate:status` no pudo conectar a MariaDB en `127.0.0.1:3306`; no se intentaron cambios de esquema.

## Revalidacion del aprovisionamiento demostrativo - 2026-12-10

- La inspeccion confirma que el modo comercial `camdix:datos-demo --operaciones --usuario-id={id}` usa un usuario existente con membresia activa, exige entorno de pruebas o una base local MariaDB `camdix_erp_demo_*`, y crea escenarios idempotentes dentro de una transaccion. Las colisiones con datos no compatibles abortan sin conservar la compra parcial; no se generan usuarios, credenciales, cobros, pagos ni CPE fiscales.
- Pruebas dirigidas de `CatalogoDemostrativoServiceTest` y `EscenariosComercialesDemostrativosServiceTest`: 14 pruebas / 88 aserciones. Pint `--test` de los dos servicios y sus pruebas aprobado.
- No se ejecuto el comando de sembrado fuera de SQLite PHPUnit. La comprobacion local confirma que no hay servicio/proceso MariaDB ni listener en 3306; no se intento iniciar XAMPP. Sin migraciones ni cambios de datos.
- El ultimo preflight completo del backend permanece en 312 pruebas / 3,792 aserciones; Composer y NPM audit sin vulnerabilidades. Siguiente: continuar tareas SaaS que no requieran politica comercial; obtener un MariaDB de pruebas aislado cuando este disponible.

## Recarga coherente del portal SaaS - 2026-12-10

- Al activar/suspender una empresa, el portal invalidaba la lista mediante una consulta imperativa no coordinada con la paginacion. Si se iniciaba otra consulta mientras la primera seguia pendiente, una respuesta vieja podia reemplazar resultados recientes.
- La recarga ahora aumenta una revision de la consulta y usa el efecto existente, que descarta respuestas obsoletas y mantiene controles de pagina deshabilitados durante la carga.
- Nueva E2E retiene la respuesta de la lista tras suspender y verifica el indicador de carga, el bloqueo de Siguiente y el estado renovado al recibir la respuesta.
- Verificacion frontend: prueba dirigida 1/1; suite del portal 5/5; suite Playwright completa serial 92 aprobadas y 3 integraciones reales omitidas (95 casos); pruebas unitarias 15/15, ESLint y build Vite aprobados. `git diff --check` queda para el cierre documental. La primera ejecucion ESLint paralela coincidió con la creacion de `test-results` y dio ENOENT; al repetirla en serie despues de Playwright paso.
- No hubo cambios backend ni de esquema y no se ejecutaron migraciones. Avance funcional permanece ERP 67% / MVP navegable 95%, cobertura aproximada y no preparacion productiva. Proxima tarea: continuar controles SaaS independientes de politicas comerciales; mantener pendiente la integracion MariaDB/InnoDB hasta que el servicio vuelva a estar disponible.

## Preflight integral y reproducibilidad de instalacion - 2026-12-10

- Ejecucion completa de `./scripts/verificar-calidad.ps1` aprobada con PHP 8.3.37: Composer validate y requisitos de plataforma, Pint, PHPUnit SQLite (312 pruebas y 3,792 aserciones), frontend unitario (15/15), Playwright (92/95; las tres integraciones reales se omiten por requerir Laravel/MariaDB), ESLint, build de Vite, auditoria del bundle y `git diff --check` de trabajo/staging. Auditoría posterior de lockfiles: Composer sin avisos y NPM con cero vulnerabilidades.
- El README del frontend ahora recomienda `npm ci`, coherente con `package-lock.json` y la instalacion reproducible usada por CI; no se actualizaron dependencias.
- No se ejecutaron migraciones ni operaciones de base de datos. MariaDB local continua sin aceptar conexiones, asi que no se verifico DDL ni concurrencia InnoDB en esta corrida. No se hizo commit ni push.
- Avance estimado permanece en ERP 67% / MVP navegable 95%; no es una afirmacion de preparacion productiva. Proxima tarea: continuar controles SaaS independientes de precios/cobros/reembolsos y retomar la verificacion MariaDB con un esquema aislado existente y autorizado.

## Normalizacion del correo de acceso al portal - 2026-12-10

- El comando seguro de alta de operador guardaba correos en minúsculas, pero el login comparaba el texto recibido sin canonicalizar. El login ahora normaliza a minúsculas y recorta espacios antes de buscar el correo ya normalizado, evitando depender de la collation de la base.
- Nueva prueba Feature acepta el correo con capitalización distinta y verifica sesión de operador. Prueba dirigida 1/1 (3 aserciones), suite PHPUnit completa 313/313 (3,795 aserciones) con PHP 8.3.37 y Pint `--test` aprobados.
- No se modificó esquema ni se ejecutaron migraciones. `git diff --check` y revisión de espacios finales aprobados; no se modificaron dependencias.
- El portal sigue sin administración web de planes o cargos hasta que se defina la política comercial. El siguiente control independiente sigue siendo la integración real con MariaDB en un esquema aislado autorizado.

## Reintento del artefacto de validacion CPE - 2026-12-10

- La página oficial de [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) lista el XSL UBL 2.1 actualizado al 17-11-2026. El visor web no pudo acceder a la descarga oficial enlazada (`https://cpe.sunat.gob.pe/sites/default/files/2026-11/XSL%20Actualizado%20al%2017112026_2.zip`) y la solicitud PowerShell respondió HTTP 403; no fue posible inspeccionar el contenido ni verificar la lista completa del Catálogo 03.
- Se mantiene `codigo_sunat` con validación de formato únicamente y la emisión fiscal deshabilitada. No se incorporó un catálogo parcial ni se modificó código.
- Próximo paso fiscal: obtener el mismo artefacto oficial por un canal accesible y registrar revisión, fecha y hash antes de validar códigos.

## Limite de intentos distribuidos en el portal - 2026-12-10

- El login de plataforma ya limitaba por IP; ahora también cuenta fallos HTTP 422 por correo normalizado, con clave SHA-256, para que la rotación de IP no eluda el límite de la cuenta. Los logins exitosos no consumen la cuota de errores. El límite por IP de cinco solicitudes por minuto se conserva.
- Tres pruebas dirigidas pasaron (30 aserciones): límite por IP, límite por correo entre IPs con capitalización mixta y una cuenta distinta, y login exitoso sin consumir el contador de errores. La suite completa pasó 315/315 (3,818 aserciones) con PHP 8.3.37; Pint `--test`, `git diff --check` y la revisión de espacios finales aprobaron.
- El bucket depende del cache de Laravel; el despliegue ya documenta que múltiples instancias requieren cache compartido. No se modificó esquema, datos ni dependencias.
- Siguiente: continuar los controles SaaS independientes. La verificación MariaDB/InnoDB sigue pendiente del servicio local y de un esquema de pruebas autorizado.

## Revocacion de sesiones al desactivar operador - 2026-12-10

- Al cambiar `AdministradorPlataforma.activo` de true a false mediante Eloquent, el modelo elimina todos los PAT del operador. El middleware además revoca todas las sesiones si detecta una cuenta inactiva modificada fuera de los eventos Eloquent y responde 403.
- Se probaron la revocación inmediata de varias sesiones, la limpieza defensiva del middleware y el rollback conjunto si la desactivación falla dentro de una transacción. Tres pruebas dirigidas / 10 aserciones pasaron; la suite completa pasó 317/317 (3,826 aserciones) con PHP 8.3.37. Pint y `git diff --check` aprobaron.
- No hay migraciones ni cambios de datos persistentes; se usó SQLite en memoria. La revocación concurrente en producción sigue necesitando validación InnoDB cuando MariaDB y un esquema de pruebas autorizado estén disponibles.
- Próximo: mantener el seguimiento de controles SaaS no sujetos a las políticas de suscripción y continuar cierre de despliegue/documentación.

## Aislamiento de sesion web ante PAT de plataforma revocado - 2026-12-10

- Nueva E2E cubre el 401 de `GET /api/plataforma/auth/me` después de revocar/desactivar el operador: el portal vuelve al formulario de login, elimina `camdix_plataforma_token` y conserva `camdix_token` de la sesión empresarial.
- La prueba dirigida pasó 1/1. El preflight completo aprobó PHPUnit (317 pruebas / 3,826 aserciones), pruebas unitarias frontend (15/15), Playwright (93 aprobadas; 3 integraciones reales omitidas de 96), Pint, ESLint, build Vite, auditoría del bundle y `git diff --check`.
- No hubo migraciones, cambios de esquema ni accesos a MariaDB. El estado de sesión está cubierto con respuestas simuladas; los flujos API/MariaDB reales siguen pendientes del entorno aislado autorizado.
- Próximo: continuar controles SaaS independientes de políticas comerciales y cierre operativo con la integración MariaDB autorizada cuando esté disponible.

## Protección del límite de acceso al portal SaaS - 2026-12-10

- El límite por correo de `POST /api/plataforma/auth/login` ahora incrementa solo después de validar los campos y comprobar credenciales inválidas. Las solicitudes incompletas conservan el límite por IP, pero no pueden agotar la cuota de credenciales de un operador desde otras IPs. La clave del correo permanece normalizada y con hash SHA-256.
- Prueba dirigida: `PlataformaApiTest`, 31 aprobadas / 215 aserciones; incluye diez solicitudes incompletas distribuidas entre IPs y login válido posterior. Verificación integral con PHP 8.3.37: PHPUnit 318 / 3,857, frontend 15/15, Playwright 93 aprobadas y 3 integraciones reales omitidas; Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobaron.
- No hubo migraciones ni cambios de esquema. MariaDB continúa fuera de línea y no se intentó iniciar; la integración con MariaDB/InnoDB requiere un esquema de prueba existente y autorizado.
- Avance funcional estimado permanece ERP 67% / MVP comercial navegable 95% (cobertura aproximada, no preparación productiva). Próximo: continuar controles SaaS independientes de las políticas comerciales y cierre operativo/documental; conservar pendientes las verificaciones MariaDB/InnoDB, revisión manual con lector de pantalla, políticas de planes/suscripciones y reembolsos, y catálogo CPE oficial accesible.

## Auditoría de dependencias bloqueadas - 2026-12-10

- `scripts/auditar-dependencias.ps1` aprobó: Composer informó cero avisos de seguridad y NPM informó cero vulnerabilidades en dependencias de runtime y desarrollo.
- La auditoría utilizó PHP 8.3.37, solo consultó los lockfiles contra avisos en línea y no instaló ni actualizó paquetes; `composer.lock` y `package-lock.json` no se modificaron en esta etapa.
- Próximo: mantener este control previo a release; seguir con el cierre operativo mientras permanecen pendientes el entorno MariaDB/InnoDB autorizado y las decisiones comerciales externas.

## Rotación segura de credenciales del portal SaaS - 2026-12-10

- Se añadió `plataforma:rotar-clave-administrador`, comando interactivo que normaliza el correo, exige una clave confirmada de 14–255 caracteres, guarda mediante el cast `hashed` y revoca los PAT de ese operador dentro de la transacción. No modifica el estado del operador ni las sesiones empresariales.
- El login ahora verifica la clave y crea el PAT dentro de una transacción con bloqueo de la fila del operador, serializando la emisión de nuevas sesiones frente a la rotación de clave.
- Prueba dirigida `PlataformaApiTest`: 33 aprobadas / 231 aserciones, incluyendo aislamiento de PAT empresarial y rechazo de clave inválida sin revocar sesiones. Preflight integral: PHPUnit 320 / 3,873; frontend 15/15; Playwright 93 aprobadas y 3 integraciones reales omitidas; Pint, ESLint, build, auditoría del bundle y ambos `git diff --check` aprobaron.
- No se añadieron migraciones ni se accedió a MariaDB. La serialización real debe verificarse en MariaDB/InnoDB en un esquema de pruebas autorizado; SQLite no acredita el bloqueo concurrente.
- Próximo: continuar el cierre operativo y controles SaaS independientes de políticas comerciales, manteniendo pendientes la integración InnoDB, políticas de planes/reembolsos, accesibilidad manual y validación del catálogo CPE oficial vigente.

## Atomicidad de la rotación de clave del portal - 2026-12-10

- Se añadió una prueba que fuerza un error al borrar PAT y comprueba que la excepción revierta la actualización de la clave y conserve el token previo. El fallo se simula con un trigger dentro de SQLite en memoria; demuestra rollback de la transacción, no concurrencia real del motor.
- `PlataformaApiTest`: 34 aprobadas / 235 aserciones. Preflight integral tras el cambio: PHPUnit 321 / 3,877; frontend 15/15; Playwright 93 aprobadas y 3 integraciones reales omitidas; Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobados.
- No se aplicaron migraciones, no se accedió a MariaDB y no se modificaron dependencias. La comprobación concurrente login/rotación sigue pendiente sobre MariaDB/InnoDB con conexiones independientes en un esquema de pruebas autorizado.

## Respuesta segura ante fallo de rotación del portal - 2026-12-10

- El comando ya no deja que una excepción de base de datos imprima SQL o parámetros en la consola. Emite un mensaje genérico, registra únicamente el tipo de excepción y conserva el rollback de clave y PAT.
- La prueba dirigida de fallo pasó (1 prueba / 9 aserciones). Preflight integral: PHPUnit **321 / 3,877**, frontend **15/15**, Playwright **93 aprobadas / 3 integraciones reales omitidas**, Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobaron.
- No se ejecutaron migraciones ni se accedió a MariaDB; el servicio local está fuera de línea. No se modificaron dependencias. La verificación concurrente login/rotación en MariaDB/InnoDB sigue pendiente de un esquema de pruebas existente y autorizado.
- Próximo: continuar controles SaaS independientes de las decisiones de planes y reembolsos; mantener pendientes la integración InnoDB, la revisión humana de accesibilidad y la validación del artefacto CPE oficial vigente.

## Revalidación de fuentes SUNAT para CPE - 2026-12-10

- La página oficial de guías CPE anuncia reglas actualizadas al 25-11-2026 y el XSL UBL 2.1 actualizado al 17-11-2026. La guía UBL enlazada confirma que `unitCode` referencia el Catálogo 03 y UN/ECE Rec. 20, pero no acredita la lista completa actualmente aceptada.
- El portal oficial de Orientación enlaza el Anexo V de la R.S. 340-2017/SUNAT, pero la descarga publicada responde HTTP 404. El XLSX de reglas actualizado al 25-11-2026 (`AjustesValidacionesCPEv20261125.xlsx`) y el ZIP XSL enlazado desde CPE respondieron HTTP 403 en la revalidación de hoy. No se importó ni se copió un catálogo de terceros.
- Se encontró el Anexo 8 oficial de la R.S. 300-2014/SUNAT: identifica el Catálogo 03 con UN/ECE Rec. 20 Revision 4, pero solo declara la referencia y no enumera sus códigos; además, no acredita qué lista consume el XSL CPE publicado en noviembre de 2026.
- Se conserva la validación de formato de `codigo_sunat`; no se afirma pertenencia al catálogo vigente ni se habilita emisión fiscal. Próximo: obtener el artefacto oficial íntegro por un canal accesible y verificar su versión antes de establecer una lista permitida.
- Fuentes consultadas: [Guías y Manuales CPE de SUNAT](https://cpe.sunat.gob.pe/guias-y-manuales), [Anexos de SUNAT Orientación](https://orientacion.sunat.gob.pe/10-anexos), [Anexo 8 de la R.S. 300-2014/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2014/anexo8-300-2014.pdf) y [guía de elaboración UBL 2.1](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf).
- Revisión local de entorno: no hay servicio Windows MariaDB/MySQL ni listener en el puerto 3306. No se inició XAMPP ni se ejecutaron migraciones.

## Retorno de foco en diálogos anidados - 2026-12-10

- Se corrigió `frontend/src/useAccessibleDialogs.js`: cada diálogo conserva su propio destino de retorno. Al retirar un diálogo anidado, el foco vuelve a su disparador en el diálogo anterior; al cerrar el diálogo exterior, vuelve al control original.
- La E2E nueva reprodujo el defecto antes del cambio y pasó después; la regresión existente de un solo diálogo también pasó. Preflight integral: PHPUnit **321 / 3,882**, frontend **15/15**, Playwright **94 aprobadas / 3 integraciones reales omitidas**, Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobaron.
- Sin cambios backend, esquema ni datos. La revisión manual con lector de pantalla sigue pendiente y la automatización no representa una certificación WCAG.
- Próximo: continuar controles SaaS que no dependan de políticas de precios, planes o reembolsos; mantener pendientes la integración InnoDB, revisión manual de accesibilidad y acceso verificable al catálogo CPE oficial vigente.

## Verificacion integral de tesoreria y preflight - 2026-12-10

- Auditoria dirigida de tesoreria, conciliacion y reportes: 42 pruebas / 802 aserciones aprobadas. Cubren cobros y pagos parciales, anticipos, aplicaciones a multiples documentos, diferencia cambiaria, transferencias entre monedas, reversiones, idempotencia, conciliacion, permisos y aislamiento.
- Preflight `scripts/verificar-calidad.ps1`: Composer y requisitos de PHP aprobados con PHP 8.3.37; Pint; suite backend 321 pruebas / 3.882 aserciones; frontend 15/15; Playwright 94 aprobadas / 3 integraciones Laravel-MariaDB omitidas; ESLint, Vite build, auditoria del bundle y `git diff --check` aprobaron.
- El script uso SQLite en memoria para PHPUnit, verifico rutas sensibles por nombre sin leer `.env`, y no ejecuto migraciones ni se conecto a MariaDB. Las 3 integraciones reales permanecen sin validar porque necesitan Laravel y MariaDB con esquema aislado autorizado.
- Revision de rutas: las operaciones de empresa usan `auth:sanctum` seguido de `empresa.contexto`; autenticacion, seleccion y listado de empresas quedan fuera del contexto obligatorio.
- Avance funcional estimado: ERP 67%, MVP comercial navegable 95%. Estimaciones de cobertura, no certificacion de produccion. Pendientes: MariaDB/InnoDB, revision manual con lector de pantalla, politica de reembolsos y suscripciones, y artefacto CPE oficial accesible.
- Siguiente trabajo independiente: continuar cierre y controles SaaS sin activar planes cobrables ni flujos de reembolso; revalidar integraciones reales cuando el servidor y esquema autorizado esten disponibles.
## Revision de dependencias y fuente CPE - 2026-12-10

- `scripts/auditar-dependencias.ps1` aprobo con PHP 8.3.37: Composer no encontro avisos de seguridad y NPM reporto cero vulnerabilidades en dependencias de runtime y desarrollo. No se instalaron/actualizaron paquetes ni se escribieron lockfiles.
- La pagina oficial de guias CPE confirma reglas publicadas al 25-11-2026 y XSL 2.1 actualizado al 17-11-2026. La herramienta de consulta no pudo acceder al XLSX ni al ZIP oficial; la referencia normativa historica disponible relaciona Catálogo 03 con UN/ECE Rec. 20 Revision 4, pero no acredita la lista aplicada por el XSL actual. Se conserva la validacion de formato y no se habilita emision fiscal.
- Sin cambios de codigo, esquema o datos. MariaDB local sigue sin listener 3306; no se iniciaron servicios ni se ejecutaron migraciones.
## Mitigacion de enumeracion temporal en inicio de sesion - 2026-12-10

- `VerificadorCredencialesService` realiza una verificacion de hash tambien cuando el usuario u operador no existe. Los dos flujos de login conservan respuestas genericas; el portal mantiene sus limites por IP y cuenta. En el login de plataforma, el hash ficticio se genera antes de la transaccion para no alargar el bloqueo de la fila.
- Pruebas dirigidas: 49 / 308 aserciones. Preflight integral con PHP 8.3.37: PHPUnit 326 / 3,906; frontend unitario 15/15; Playwright 94 aprobadas y 3 integraciones reales omitidas; Pint, ESLint, Vite build, auditoria del bundle y `git diff --check` aprobaron.
- No se ejecutaron migraciones, no se accedio a MariaDB y no se modificaron dependencias. La suite usa SQLite en memoria; las pruebas reales requieren MariaDB/InnoDB y un esquema aislado autorizado.
- Avance estimado sin cambio: ERP 67%, MVP navegable 95%; son estimaciones funcionales, no certificacion de produccion.
- Pendientes: concurrencia MariaDB/InnoDB, revision manual con lector de pantalla, decisiones de planes/suscripciones y reembolsos, y acceso al artefacto oficial vigente de SUNAT CPE. Siguiente tarea concreta: continuar controles de autenticacion/sesion que puedan verificarse localmente sin depender de MariaDB ni de politicas comerciales.
## Limite de intentos por cuenta en login empresarial - 2026-12-10

- `POST /api/auth/login` conserva el limite de cinco solicitudes por minuto/IP y ahora agrega diez credenciales fallidas por minuto por correo normalizado, compartidas entre IPs. La clave de rate limit es SHA-256 del correo normalizado; solo se incrementa despues de validacion correcta del request y autenticacion fallida. Solicitudes incompletas y logins correctos no consumen la cuota. La respuesta bloqueada es 429 e incluye `Retry-After`.
- Pruebas dirigidas de autenticacion: 13 / 94 aserciones. Preflight completo: PHPUnit 328 / 3,950; frontend unitario 15/15; Playwright 94 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, ESLint, Vite build, auditoria de bundle y checks Git aprobaron.
- Sin cambios de esquema, migraciones, dependencias o acceso a MariaDB. El rate limiter depende del cache configurado; despliegues multiinstancia requieren cache compartido documentado en `OPERACION_DESPLIEGUE.md`.
- Avance estimado: ERP 67%, MVP navegable 95%; son estimaciones funcionales, no preparacion productiva. Pendientes: verificacion MariaDB/InnoDB, revision manual de accesibilidad, decisiones de planes/suscripciones y reembolsos, y artefacto oficial SUNAT CPE accesible. Siguiente tarea concreta: continuar controles de sesion/auth localmente verificables, sin iniciar MariaDB ni activar politicas comerciales pendientes.
## Fuente oficial enlazada para catalogo SUNAT 03 - 2026-12-10

- La pagina oficial SUNAT Orientacion `11. Detalle de catalogos del Anexo 8` esta accesible y enlaza un PDF de catalogos que incluye el Catalogo 03. La pagina no muestra en el contenido consultable una fecha/version del PDF ni detalla la lista de codigos.
- La herramienta web no pudo abrir el PDF del dominio oficial de contenido y la solicitud directa de solo lectura desde PowerShell tambien fallo. No se uso el resultado de copias de terceros. No se cambia la validacion actual de formato `an..3`, no se carga un allowlist y no se habilita emision fiscal.
- Siguiente comprobacion fiscal: obtener el PDF por un canal oficial accesible, guardar su fecha/version y hash de referencia, contrastar los codigos con las reglas CPE vigentes y solo despues proponer una validacion versionada.
## Cierre de limitacion de intentos en login empresarial - 2026-12-10

- Se agrego regresion que verifica que un login valido despues de nueve fallos no consume la cuota: el siguiente fallo aun es 422 y el que alcanza el decimo devuelve 429. `AuthTest` dirigido: 14 pruebas / 106 aserciones.
- Preflight completo final: PHPUnit 329 / 3,962; frontend unitario 15/15; Playwright 94 aprobadas / 3 integraciones reales omitidas; Pint, ESLint, Vite build, auditoria del bundle, Composer/platform checks y `git diff --check` aprobaron.
- La validacion compacta de PHPUnit repitio el mismo total: 329 / 3,962. Sin migraciones, operaciones de MariaDB, dependencias ni lectura de `.env`.
- Avance estimado sin cambio: ERP 67%, MVP navegable 95%; cobertura funcional aproximada, no preparacion productiva. Siguiente tarea: continuar la revision local de autenticacion/sesion; obtener el artefacto SUNAT desde un canal oficial accesible antes de validar Catalogo 03.

## Autoservicio de sesiones y cambio de contrasena - 2026-12-10

- La API empresarial agrega `GET /api/auth/sesiones`, `DELETE /api/auth/sesiones/{sesion}` y `DELETE /api/auth/sesiones`. El usuario solo consulta/revoca sus PAT persistentes; la respuesta expone metadatos, nunca hashes ni capacidades. La sesion autenticada no puede revocarse por el endpoint individual ni se elimina al cerrar las otras. Las sesiones vencidas no aparecen en el listado.
- Se agrego `PUT /api/auth/password`: verifica la clave actual bajo bloqueo de la fila de `users`, exige clave nueva confirmada de al menos 12 caracteres y actualiza clave/revoca otros PAT en una misma transaccion. Si falla la revocacion, el rollback conserva la clave anterior y todas las sesiones; el PAT que hizo la solicitud permanece activo.
- El frontend permite revisar sesiones desde el menu principal y desde el registro inicial sin empresa activa; ofrece revocacion individual/global y cambio de contrasena con confirmacion accesible.
- Pruebas Feature dirigidas de autenticacion/rutas: 22 / 1,014 aserciones. PHPUnit completo: **336 / 4,034**. Frontend unitario **15/15**; Playwright **98 aprobadas / 3 integraciones Laravel-MariaDB omitidas**. Pint, Composer validate/platform, ESLint, Vite build, auditoria del bundle y `git diff --check` aprobaron.
- No se modificaron migraciones, esquema, `.env` ni dependencias; no se ejecutaron migraciones ni operaciones MariaDB. La suite automatizada usa SQLite; no demuestra el bloqueo concurrente real del cambio de clave en InnoDB. Las 3 integraciones reales permanecieron omitidas.
- Riesgo pendiente: los PAT empresariales siguen sin expiracion predeterminada (`sanctum.expiration` es `null`); este cambio no los invalida ni define una vigencia para no introducir una caducidad global sin flujo de renovacion. Se debe acordar/implementar una politica compatible antes de produccion.
- Avance funcional estimado permanece ERP 67% / MVP navegable 95%; es cobertura aproximada, no preparacion productiva. Siguiente trabajo: seguir con el ciclo de credenciales/sesiones y la revision operativa, manteniendo pendientes la politica de expiracion PAT, accesibilidad manual y validaciones MariaDB/InnoDB.

## Revalidacion final de sesiones y cambio de contrasena - 2026-12-10

- Se añadió la prueba E2E de accesibilidad que relaciona el error de contraseña actual con su campo y lo elimina al corregirlo. La pantalla conserva las operaciones de revisión/revocación de PAT y cambio de clave.
- Preflight integral final: PHPUnit **336 / 4,034**; frontend unitario **15/15**; Playwright **99 aprobadas / 3 integraciones Laravel-MariaDB omitidas**; Pint, Composer/platform, ESLint, Vite build, auditoría del bundle y `git diff --check` aprobaron.
- Las integraciones reales siguen omitidas porque MariaDB no está disponible en el entorno; no se ejecutaron migraciones ni se accedió a la base. Las pruebas automatizadas no acreditan concurrencia InnoDB ni sustituyen la revisión manual con lector de pantalla.
- Sin cambios de esquema, dependencias o `.env`. Se mantiene pendiente definir una política compatible de expiración PAT antes de producción. Avance estimado: ERP 67% / MVP navegable 95%, como cobertura funcional aproximada.

## Reconciliación de instrucciones sobre sesiones de plataforma - 2026-12-10

- La inspección encontró instrucciones desactualizadas en `AGENTS.md` y `PLAN_DESARROLLO.md`: el código actual sí revoca PAT al desactivar operadores mediante Eloquent y también cuando el middleware detecta por solicitud un operador inactivo.
- Se actualizaron las instrucciones para reflejar el comportamiento y su límite: una desactivación seguida de reactivación directa por SQL antes de una solicitud no activa esos mecanismos. Las herramientas futuras deben modificar el estado mediante operación Eloquent transaccional con revocación.
- `PlataformaApiTest`: **36 pruebas / 252 aserciones aprobadas** con PHP 8.3.37. No hubo cambios de código, migraciones ni acceso a MariaDB.
- Próximo: continuar cierre técnico que no dependa de políticas de suscripción/reembolso ni de una infraestructura MariaDB de pruebas; conservar pendientes la política de expiración/renovación PAT, la revisión manual de accesibilidad y las verificaciones InnoDB autorizadas.
## Permisos de exportacion de antiguedad de saldos - 2026-12-10

- Se confirmó la regla por HTTP: las vistas JSON exigen `reportes.ver` y lectura de la cartera; la exportación CSV exige `reportes.exportar` y lectura de esa cartera, sin `reportes.ver` adicional. La pantalla sigue ocultándose cuando falta `reportes.ver`.
- Se añadió una prueba Feature que permite exportar CxC sin `reportes.ver`, rechaza la vista JSON con esos mismos permisos y deniega exportar CxP o cualquier cartera si falta su permiso.
- Verificación: `ReportesApiTest` dirigido **1/1 / 7 aserciones**; E2E de paginación por periodo **1/1**; PHPUnit completo **337 / 4,041**; frontend unitario **15/15**; Playwright **99 aprobadas / 3 integraciones Laravel-MariaDB omitidas**. Pint, Composer/platform, ESLint, Vite build, auditoría del bundle y checks Git aprobaron.
- Se actualizó `AGENTS.md` con la distinción de permisos. La inspección confirmó que los antiguos hallazgos de paginación de servicios/compras ya estaban corregidos y cubiertos por E2E; no se cambió el frontend.
- MariaDB no estaba disponible (`127.0.0.1:3306` sin listener); no se ejecutaron migraciones ni operaciones de base de datos. Se conservan cambios locales sin staging, commit ni push.
- Avance estimado se mantiene ERP **67%** / MVP navegable **95%**, como cobertura funcional aproximada. Próximo: continuar controles técnicos locales independientes; la política de expiración/renovación PAT, accesibilidad manual, CPE oficial y validaciones InnoDB siguen pendientes de decisión o entorno.
## Limite por cuenta al cambiar contrasena - 2026-12-10

- PUT /api/auth/password ahora limita a cinco intentos por minuto y por cuenta autenticada. La clave del bucket usa el morph class y el identificador autenticado, almacenados como SHA-256; cambiar la IP no reinicia el limite. El fallback sin cuenta usa IP.
- Se anadio una prueba que cambia la IP entre solicitudes, confirma cinco respuestas de validacion, un sexto 429 con Retry-After y que los intentos fallidos no cambian la clave ni revocan tokens.
- Verificacion completa: PHPUnit **338 pruebas / 4,060 aserciones**; frontend unitario **15/15**; Playwright **99 aprobadas / 3 integraciones Laravel-MariaDB omitidas**; Pint, lint, build de Vite, auditoria del bundle y checks Git aprobados.
- No hubo migraciones, cambios de esquema, dependencias, .env ni acceso a MariaDB. La aplicacion en varias instancias requiere cache compartido para preservar el limite.
- Avance aproximado sin cambio: ERP **67%** / MVP comercial navegable **95%**; mide cobertura funcional y no certificacion productiva. Siguen pendientes las integraciones reales MariaDB/InnoDB y acordar expiracion/renovacion de PAT antes de produccion.
## Aislamiento de limite de cambio de contrasena por cuenta - 2026-12-10

- Se amplió la prueba de limitación para usar dos PAT de una cuenta con IP distintas y una segunda cuenta con un bucket independiente. Se verifica la identidad de esta última mediante GET /api/auth/me antes de probar su contador.
- La prueba encontró que el kernel de PHPUnit conserva el guard autenticado entre solicitudes simuladas del mismo método. Se agregó forgetGuards() entre identidades para que la prueba represente solicitudes HTTP separadas y no atribuya a la segunda cuenta un usuario cacheado.
- Verificación: AuthTest **22/192**; PHPUnit completo **338/4,067**; frontend unitario **15/15**; Playwright **99 aprobadas / 3 integraciones Laravel-MariaDB omitidas**; Pint, lint, Vite build, auditoría del bundle y checks Git aprobados.
- La corrida de calidad confirmó PHP 8.3.37 y PHPUnit con SQLite en memoria. MariaDB continúa sin listener local; no hubo migraciones ni acceso a bases de datos. El estado general estimado sigue ERP **67%** / MVP **95%** de cobertura funcional, no de preparación productiva.
## Exactitud de importes grandes en cobros y preflight de seguridad - 2026-12-10

- Se añadió una E2E de cobros con importe 9007199254740993.01, mayor que Number.MAX_SAFE_INTEGER. La UI suma en centavos BigInt, presenta el total exacto y envía importe_total, importe_operacion e importe_cuenta sin redondeo.
- Inspección estática de servicios/controladores PHP no encontró conversiones financieras a float. La UI de cobros ya usa centavos BigInt; la prueba fija esa propiedad de extremo a extremo con una respuesta API simulada.
- Preflight integral local más reciente: PHP 8.3.37 y Composer 2.8.12; Composer validate/requisitos de plataforma, Pint y PHPUnit **356 pruebas / 4.402 aserciones** aprobados; frontend **25/25** unitarias y Playwright **141 aprobadas / 3 integraciones reales omitidas por opt-in**; ESLint, build Vite sin vaciar `dist/`, auditoría del bundle y `git diff --check` aprobados. No hubo migraciones ni acceso a MariaDB.
- Auditoría actual de lockfiles: Composer **sin avisos**; NPM **0 vulnerabilidades**. No se instalaron/actualizaron dependencias ni se modificaron lockfiles. route:list confirma auth:sanctum antes de throttle:auth-password.
- MariaDB sigue sin listener en 127.0.0.1:3306; no hubo migraciones ni operaciones de base de datos. Avance estimado: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada y no certificación productiva.
## Exactitud monetaria en cobros y pagos verificada - 2026-12-11

- Se añadió cobertura E2E para cobros y pagos con el importe `9007199254740993.01`; ambos flujos conservan la representación exacta en pantalla y en los campos enviados a la API, usando centavos `BigInt` para los cálculos.
- Preflight integral local más reciente: PHP 8.3.37 y Composer 2.8.12; Composer validate/requisitos de plataforma, Pint y PHPUnit **356 pruebas / 4.402 aserciones** aprobados; frontend **25/25** unitarias y Playwright **141 aprobadas / 3 integraciones reales omitidas por opt-in**; ESLint, build Vite sin vaciar `dist/`, auditoría del bundle y `git diff --check` aprobados. No hubo migraciones ni acceso a MariaDB.
- Las tres integraciones reales Laravel/MariaDB siguen omitidas porque MariaDB no está disponible en `127.0.0.1:3306`; no se ejecutaron migraciones ni operaciones de base de datos. Las pruebas SQLite no prueban concurrencia real InnoDB.
- No se tocaron `.env`, credenciales, dependencias ni lockfiles; no hubo staging, commit ni push. Avance estimado: ERP **67%** y MVP navegable **95%**, como cobertura funcional aproximada, no como certificación de producción.
- Pendientes: validar concurrencia con conexiones independientes en un esquema InnoDB aislado y autorizado; acordar expiración/renovación de PAT, revisar accesibilidad manualmente y obtener artefactos oficiales de CPE. Próxima tarea local: continuar auditorías de seguridad y calidad que no requieran MariaDB ni decisiones de negocio.
## Auditoria de liquidaciones e idempotencia de tesoreria - 2026-12-11

- Se añadieron pruebas Feature: un fallo en la segunda aplicación de un cobro o pago revierte el documento, la primera aplicación y sus movimientos; una transferencia con destino de otra empresa y la reversión de una transferencia ajena reciben 404; una clave de idempotencia reutilizada con importe distinto recibe 422 sin duplicar movimientos.
- Se reforzaron las E2E de cobro y pago para sumar dos aplicaciones grandes con BigInt y comprobar total y payload exactos.
- Calidad integral: PHPUnit **339 pruebas / 4,111 aserciones**; frontend unitario **15/15**; Playwright **101 aprobadas / 3 integraciones Laravel-MariaDB omitidas**; Pint, Composer/platform, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados.
- Auditoría de permisos detectó decisiones aún sin flujo: el catálogo incluye `cuentas_por_pagar.aprobar_pagos` para gerencia, pero el pago se confirma al registrarse; revertir un pago requiere registrar pagos y permisos del origen, mientras CxC tiene `anular_cobros`. No cambié la semántica financiera; documenté el estado para decidir si se requiere aprobación de pagos y permiso separado de reversión.
- `127.0.0.1:3306` no tiene listener. No se ejecutaron migraciones ni operaciones MariaDB. Esta corrida SQLite no prueba concurrencia InnoDB; los scripts MariaDB existentes requieren una base de pruebas aislada ya creada y disponible.
- Avance funcional se mantiene en ERP **67%** / MVP navegable **95%**; es cobertura aproximada, no preparación productiva. Próximo: resolver las dos reglas de negocio de permisos de pago; mientras tanto continuar validaciones locales independientes y retomar MariaDB real solo cuando haya esquema aislado autorizado disponible.
## Validacion de limite aplicado en cobros y pagos - 2026-12-11

- Se añadieron E2E para cobros y pagos que intentan aplicar a cuotas más que el importe recibido/pagado. El formulario muestra el error y no envía la mutación; los dos casos pasan.
- Preflight integral actualizado: PHPUnit **340 pruebas / 4,111 aserciones**; frontend unitario **15/15**; Playwright **103 aprobadas / 3 integraciones Laravel-MariaDB omitidas**. Pint, Composer y requisitos de plataforma, ESLint, Vite, auditoría del bundle y `git diff --check` pasaron.
- Sin cambios de backend en esta subetapa, dependencias, lockfiles, `.env` ni esquema. No se ejecutaron migraciones ni operaciones MariaDB.
- Avance funcional sigue ERP **67%** / MVP navegable **95%**. Permanecen las dos decisiones de autorización de pagos planteadas; las pruebas InnoDB reales necesitan que MariaDB y un esquema de pruebas aislado existente estén disponibles.

## Exportación de antigüedad sin permiso de vista JSON - 2026-12-11

- El API permite CSV con `reportes.exportar` y lectura de cartera, mientras la vista JSON exige además `reportes.ver`. La UI antes no ofrecía ese flujo export-only porque la navegación y la exportación dependían del reporte JSON cargado.
- La navegación ahora expone antigüedad si se tiene `reportes.ver` o `reportes.exportar` y lectura de al menos una cartera. Sin `reportes.ver`, la pantalla no consulta el JSON ni presenta filas: solo permite seleccionar cartera/fecha y descargar CSV; el servidor sigue siendo autoridad para cada permiso.
- E2E nueva confirma el modo export-only, ausencia de consulta JSON y parámetros correctos de descarga. Ocho E2E de antigüedad pasaron; suite Playwright completa: **104 aprobadas / 3 integraciones MariaDB omitidas**. Frontend unitario **15/15**, ESLint, build Vite y auditoría de bundle pasaron. PHPUnit completo con PHP 8.3.37: **340 pruebas / 4,111 aserciones**.
- Sin cambios de backend, migraciones, `.env`, dependencias, staging, commit ni push. `git diff --check` se verificó al cierre; MariaDB no se inició ni recibió operaciones.
- Avance aproximado: ERP **67%** / MVP navegable **95%**, cobertura funcional y no preparación productiva. Permanecen las decisiones de aprobación/reversión de pagos y la validación de concurrencia InnoDB en esquema aislado autorizado. Próximo: seguir cerrando brechas locales independientes sin alterar esos flujos financieros antes de confirmar su política.

## Validación real de concurrencia con MariaDB/InnoDB - 2026-12-11

- MariaDB local volvió a estar disponible. `artisan db:show` confirmó MariaDB **10.4.32**, conexión `mariadb`, base principal `camdix_erp` y puerto local; `migrate:status` mostró todas sus migraciones como `Ran`.
- Se seleccionó de forma temporal el esquema existente `camdix_erp_concurrency_test_20261207_102010`. Su destino/versionado se confirmó con `db:show` y `migrate:status` no encontró migraciones pendientes. Cada script validó prefijo y versión; los ensayos de liquidación y último administrador comprobaron tablas y motores InnoDB antes de escribir.
- Pasaron nueve ensayos con procesos/conexiones independientes: liquidaciones CxC y CxP (una aplicación S/ 70 de S/ 100 aceptada y la competidora rechazada en cada cuota); egreso de caja S/ 80 (uno aceptado, otro rechazado; saldo S/ 20); transferencia PEN/USD (una S/ 80 → USD 20 aceptada y otra rechazada; saldos PEN 20 / USD 30); salida de inventario (una de 7 unidades aceptada y otra rechazada; quedan 3); conciliación bancaria (una coincidencia aceptada y la competidora HTTP 409); aplicación de saldo de nota de crédito (S/ 8 aceptados, duplicado HTTP 422; saldo crédito S/ 2 y CxC S/ 92); reversión de nota (una aceptada y la otra HTTP 409); emisión de nota (una emitida y la incompatible HTTP 409); y último administrador (una retirada confirmada y otra revertida, queda uno válido).
- Los ensayos retuvieron sus fixtures en el esquema dedicado. No se ejecutaron migraciones ni comandos de limpieza, no se modificó `camdix_erp`, `.env` o credenciales, y no hubo staging/commit/push.
- También pasó la integración real de navegador/Laravel **1/1**; la base aislada siguió sin migraciones pendientes después de los recorridos y el servidor local temporal quedó detenido.
- Verificación del frontend de antigüedad export-only de esta etapa: Playwright **104 aprobadas / 3 integraciones omitidas**; PHPUnit **340 / 4,111**; unitarias frontend **15/15**; ESLint, Vite build, auditoría de bundle y whitespace checks aprobados.
- Avance funcional aproximado: ERP **67%** / MVP navegable **95%**. No representa certificación de producción. Próximo: continuar tareas independientes; mantener sin cambios las políticas de aprobación y reversión de pagos hasta recibir definición, y aplicar migraciones locales solo con autorización y respaldo verificado.

## Recorrido comercial real con Laravel y MariaDB - 2026-12-11

- Pasó `frontend/e2e/laravel-integration.spec.js` (**1/1**) contra Laravel real y MariaDB 10.4.32 en el esquema aislado existente `camdix_erp_concurrency_test_20261207_102010`. El flujo recorrió alta y selección de empresa, compras/recepciones, ventas/despachos, cuentas por cobrar/pagar, tesorería y conciliación bancaria desde el navegador.
- El servidor Laravel se inició temporalmente con `DB_DATABASE` y `APP_ENV` en variables del proceso, usando PHP 8.3.37; se detuvo al terminar. El puerto 8000 quedó libre y `migrate:status` del esquema aislado sigue sin migraciones pendientes.
- El E2E deja sus registros de prueba, sin limpieza automática. No ejecutó migraciones ni escribió en `camdix_erp`, no tocó `.env`/credenciales y no dejó un servidor activo.
- Resultado de esta integración: 1 aprobada. La suite Playwright simulada permanece en 104 aprobadas/3 omitidas; backend 340/4,111, frontend unitario 15/15, ESLint, Vite build, auditoría del bundle y whitespace checks aprobados en esta etapa.
- El avance funcional estimado no cambia: ERP **67%** / MVP navegable **95%**; cobertura aproximada, no preparación productiva. Próximo: continuar trabajo independiente sin modificar las decisiones pendientes de aprobación y reversión de pagos.

## Impresión de fichas financieras del MVP - 2026-12-11

- **Implementado:** se puede imprimir la ficha de un documento financiero de venta como documento comercial no fiscal y el detalle de factura de proveedor como registro interno del comprobante recibido. Las advertencias fiscales son explícitas; botones, cierre y panel técnico quedan fuera del impreso.
- **Archivos:** frontend/src/DocumentoFinancieroVentaPage.jsx, frontend/src/FacturasProveedorPage.jsx, frontend/src/styles.css y frontend/e2e/auth-company-dashboard.spec.js.
- **Verificación:** E2E dirigidas 2/2; frontend unitario 15/15; Playwright completa 105 aprobadas / 3 integraciones Laravel-MariaDB omitidas; ESLint, build Vite y auditoría del bundle aprobados. No se modificó backend, esquema, datos ni .env.
- **Pendiente:** ampliar impresión/exportación a otros documentos y vistas operativas según necesidad. No cambia el avance funcional estimado ERP 67% / MVP navegable 95%; dichas cifras son cobertura aproximada, no preparación productiva.
- **Siguiente:** continuar mejora de impresión/exportación de vistas operativas sin tocar las reglas pendientes de aprobación y reversión de pagos; mantener pendientes la política de suscripciones, la vigencia de PAT, accesibilidad manual y el artefacto oficial CPE accesible.
## Impresión de documentos comerciales y operativos - 2026-12-11

- **Implementado:** impresión desde los detalles de cotizaciones, notas internas, órdenes de compra y pedidos de venta, además de las fichas financieras de venta y registros de facturas de proveedor de la etapa anterior. Cada tipo de documento advierte qué representa y qué efectos no tiene.
- **Aislamiento de la salida:** se imprime solo la ficha seleccionada; se ocultan controles, acciones y devoluciones, sin hacer solicitudes adicionales ni modificar registros.
- **Archivos de esta etapa:** frontend/src/App.jsx y frontend/e2e/auth-company-dashboard.spec.js; reglas reutilizadas de frontend/src/styles.css.
- **Verificación:** el E2E nuevo recorre los cuatro tipos; suite Playwright 106 aprobadas / 3 integraciones reales omitidas; frontend unitario 15/15; ESLint, build Vite, auditoría del bundle de 22 archivos, git diff --check y whitespace scan aprobados.
- **Sin cambios de backend, esquema, datos, dependencias o .env.** La suite PHP no se repitió porque no se modificó PHP; su última ejecución registrada fue 340 pruebas / 4,111 aserciones.
- Avance funcional estimado sin cambio: ERP 67% / MVP navegable 95% (cobertura aproximada, no preparación productiva). Próxima tarea: extender impresión/exportación a vistas operativas restantes, sin alterar reglas de pagos pendientes.
## Impresión de página del libro de tesorería - 2026-12-11

- **Implementado:** impresión A4 apaisada de los movimientos de la página actual. El impreso declara cuántas filas muestra, el total paginado, la página y los filtros; dirige al CSV para descargar el rango completo. Se ocultan navegación, paginación y acciones de reversión.
- **Archivos:** `frontend/src/TreasuryPages.jsx`, `frontend/src/styles.css`, `frontend/e2e/auth-company-dashboard.spec.js`; reglas permanentes agregadas a `AGENTS.md` y anotaciones de plan/progreso.
- **Verificación:** E2E dirigida 1/1; Playwright completa 107 aprobadas y 3 integraciones Laravel/MariaDB omitidas; unitarias frontend 15/15; ESLint, build Vite, auditoría del bundle (29 archivos) y git diff check aprobados. La corrida concurrente inicial de ESLint chocó con la limpieza temporal de Playwright y falló por ENOENT; ESLint se repitió después de terminar Playwright y pasó.
- No se modificaron backend, datos, esquema, dependencias ni `.env`; no se ejecutaron migraciones, commits ni push.
- El avance aproximado permanece ERP **67%** / MVP navegable **95%**, métricas de cobertura funcional y no de preparación productiva. Próximo: continuar impresiones/exportaciones operativas faltantes verificables y mantener intactas las decisiones pendientes de autorización de pagos.

## Impresión de historial y arqueo de caja - 2026-12-11

- **Implementado:** impresión paginada de sesiones de caja con fondo, esperado al cierre, arqueado y diferencia, tal como los devuelve la API. El encabezado indica cuántas sesiones se imprimen, total de páginas y filtros; oculta acciones de cierre, paginación y controles.
- **Pruebas:** E2E dirigida 1/1; suite Playwright 108 aprobadas / 3 integraciones Laravel-MariaDB omitidas; unitarias frontend 15/15; ESLint, build Vite y auditoría del bundle (35 archivos) aprobados.
- **Archivos:** `frontend/src/TreasuryPages.jsx`, `frontend/src/styles.css`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`.
- No hubo cambios backend, de esquema, datos, dependencias o `.env`; no se ejecutaron migraciones, commit ni push. PHP no se ejecutó porque no cambió código backend.
- El avance aproximado permanece ERP **67%** / MVP navegable **95%**; cobertura funcional estimada, no certificación productiva. Próximo: seguir trabajo de interfaz y operación que no altere las decisiones de aprobación/reversión de pagos, política SaaS o reembolsos pendientes.

## Kardex imprimible y exportable - 2026-12-11

- **Implementado:** `GET /api/inventario/kardex/exportar`, protegido por `inventario.ver` y `reportes.exportar`, genera CSV transmitido de todo el historial para el almacén y producto de `empresa_actual`. Rechaza contexto y paginación enviados por cliente, devuelve 404 para referencias de otra empresa, conserva decimales y neutraliza fórmulas en texto.
- **Frontend:** descarga autenticada mediante `apiBlob`; impresión apaisada de la página visible con almacén, producto, conteo, página y advertencia sobre el alcance parcial.
- **Verificación:** backend 343 pruebas / 4,126 aserciones; tres Feature específicas del CSV; Pint y route:list; frontend unitario 15/15, E2E dirigida 1/1 y Playwright completa 109 aprobadas / 3 integraciones Laravel-MariaDB omitidas, ESLint, build y auditoría del bundle (42 archivos).
- **Archivos:** `backend/app/Http/Controllers/Api/InventarioController.php`, `backend/routes/api.php`, `backend/tests/Feature/InventarioApiTest.php`, `frontend/src/App.jsx`, `frontend/src/styles.css`, `frontend/src/kardex.css`, `frontend/e2e/auth-company-dashboard.spec.js`, más este plan y reglas.
- No hubo migraciones ni cambios de esquema, datos, dependencias o `.env`; no se verificó este endpoint nuevo contra MariaDB. PHPUnit usa SQLite en memoria. No hubo commit ni push.
- Avance estimado sin recálculo: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada, no preparación productiva. Próximo: continuar con salidas/reportes operativos que aporten al uso diario y mantener intactas las decisiones pendientes de aprobación/reversión de pagos, reembolsos y política SaaS.

## Accesibilidad de carga del portal SaaS - 2026-12-11

- **Implementado:** tablas del portal anuncian la carga con `role="status"` y `aria-live="polite"`; el contenedor comunica `aria-busy` durante la consulta.
- **Pruebas:** E2E dirigida 1/1; suite Playwright 109 aprobadas y 3 integraciones Laravel/MariaDB omitidas; frontend unitario 15/15; ESLint, build Vite y auditoría del bundle (48 archivos) aprobados.
- **Archivos:** `frontend/src/PlataformaApp.jsx`, `frontend/e2e/plataforma-portal.spec.js`, `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`.
- No cambió backend, esquema, datos, dependencias ni `.env`. No se ejecutaron migraciones, commit ni push. La revisión manual con lector de pantalla sigue pendiente.
- Avance aproximado: ERP **67%** / MVP navegable **95%**, cifras de cobertura funcional y no de preparación para producción. Próximo: continuar trabajo independiente de interfaz/reportes; dejar intacta la política pendiente de aprobación y reversión de pagos.
## Detalle de movimientos por sesion de caja - 2026-12-11

- Se incorporo un detalle paginado de los movimientos que componen el arqueo, incluyendo el fondo de apertura y operaciones de esa sesion. El API obtiene la sesion desde la empresa validada y excluye IDs de CxC/CxP de su salida.
- Se agrego CSV completo, transmitido y neutralizado para la sesion. Tanto consulta como exportacion requieren `caja.ver`; el CSV exige tambien `reportes.exportar`.
- React abre el detalle desde el historial, muestra snapshots de apertura/cierre, paginacion y exportacion completa con `apiBlob`.
- Verificacion: PHPUnit 344 pruebas / 4,168 aserciones; E2E dirigida 1/1 y Playwright 110 aprobadas / 3 integraciones Laravel-MariaDB omitidas; unitarias frontend 15/15; Pint, ESLint, Vite, auditoria de bundle (54 archivos), route:list y `git diff --check` aprobados.
- Sin migraciones, cambios de esquema, `.env`, dependencias ni modificaciones de datos reales. No hubo commit ni push.
- Pendiente: decisiones de negocio para aprobacion/reversion de pagos y revision manual de accesibilidad. Avance aproximado: ERP 67% / MVP navegable 95%, cobertura funcional y no certificacion productiva. Siguiente: avanzar una mejora independiente de reportes o UX sin alterar esas reglas pendientes.
## Validacion final de movimientos de sesiones de caja - 2026-12-11

- La prueba opt-in frontend/e2e/laravel-integration.spec.js paso **1/1** contra Laravel y MariaDB 10.4.32 en camdix_erp_concurrency_test_20261207_102010. Verifico la secuencia de movimientos, el detalle en React y la descarga del CSV completo.
- La suite Playwright general paso **110**, con **3 integraciones opt-in omitidas**; frontend unitario **15/15**; PHPUnit **344 pruebas y 4,168 aserciones**. Pint, ESLint, build, auditoria del bundle, rutas y git diff --check pasaron.
- El E2E deja fixtures en el esquema aislado. No se ejecutaron migraciones ni limpieza, no hubo escrituras en camdix_erp, ni staging, commit o push. El servidor Laravel temporal se detuvo.
- Avance estimado sin cambio: ERP **67%**, MVP navegable **95%**; son estimaciones de cobertura funcional y no certifican preparacion de produccion. Siguiente: continuar mejoras independientes de reportes/UX; siguen pendientes las decisiones de aprobacion/reversion de pagos y la revision manual con lector de pantalla.

## Preflight integral y auditoria de dependencias - 2026-12-11

- scripts/verificar-calidad.ps1 completo paso: PHP 8.3.37; Composer validate y platform requirements; Pint; PHPUnit **344 pruebas / 4,168 aserciones**; frontend unitario **15/15**; Playwright **110 aprobadas / 3 integraciones reales omitidas**; ESLint; build Vite; auditoria del bundle **54/54** y ambos controles git diff --check.
- La verificacion Git confirmo .env y variantes privadas excluidos, .env.example permitido y ninguna ruta sensible rastreada o modificada. El preflight no lee valores de .env, no conecta a MariaDB y no ejecuta migraciones.
- Auditoria de lockfiles con Composer y NPM: sin avisos de vulnerabilidades; cero vulnerabilidades NPM. No se instalaron ni actualizaron dependencias.
- No se modifico codigo ni esquema en esta comprobacion. Permanecen pendientes decisiones de aprobacion/reversion de pagos, politica SaaS, revision manual de accesibilidad y verificacion de Catalogo 03 desde un artefacto oficial descargable. Siguiente: continuar mejoras operativas independientes y conservar esas decisiones sin asumirlas.

## Verificacion responsive del detalle de arqueo - 2026-12-11

- Se agrego una prueba Playwright para el dialogo de movimientos de sesion de caja a 375 px. Comprueba limites del dialogo, tabla desplazable sin ensanchar la pagina y acceso a la accion de cierre.
- La prueba dirigida paso 1/1. La suite completa quedo en **111 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas**; unitarias frontend **15/15** y ESLint pasaron en corridas separadas. No hizo falta modificar estilos o componentes.
- No hubo cambios de backend, base de datos, migraciones ni .env. Las integraciones optativas reales siguen cubiertas por las ejecuciones MariaDB registradas; no se escribio en MariaDB en esta etapa.
- El avance funcional estimado permanece ERP **67%** / MVP navegable **95%**. Siguiente: continuar mejoras independientes de reportes y experiencia móvil, preservando las decisiones comerciales pendientes.

## Impresion del detalle de movimientos de caja - 2026-12-11

- Se agrego una salida de impresion del detalle de una sesion: identifica caja/sesion, snapshots de apertura y cierre, pagina y cantidad visible. El impreso aclara que es parcial; el CSV conserva la exportacion completa.
- La E2E dirigida paso 1/1 y verifica llamada de impresion, alcance/paginacion, ocultamiento de controles y continuidad de la descarga CSV. Suite Playwright: **111 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas**; unitarias frontend **15/15**; ESLint y build Vite pasaron.
- Cambios: frontend/src/TreasuryPages.jsx, frontend/src/styles.css, frontend/e2e/auth-company-dashboard.spec.js, AGENTS.md, PLAN_DESARROLLO.md y PROGRESO.md. Sin cambios de backend, esquema, migraciones, datos ni .env; no hubo commit ni push.
- Avance funcional estimado permanece ERP **67%** / MVP navegable **95%**. Siguiente: continuar reportes o experiencia operativa sin alterar decisiones pendientes de aprobacion/reversion de pagos, planes y reembolsos.


## Impresion paginada del reporte de antiguedad - 2026-12-11

- El reporte permite imprimir la pagina visible e identifica cartera, fecha de corte, cuotas visibles, total de resultados y pagina. Los totales por moneda siguen representando la cartera completa al corte; el detalle impreso es parcial y el CSV conserva el conjunto completo.
- Se agrego una prueba E2E que navega a la segunda pagina, comprueba el alcance impreso y verifica que CSV no recibe parametros de paginacion.
- Verificacion: E2E dirigida 1/1; Playwright completo 112 aprobadas / 3 integraciones optativas omitidas; frontend unitario 15/15; ESLint y build Vite pasaron. `git diff --check` se verifica al cierre.
- Archivos de codigo: frontend/src/TreasuryPages.jsx y frontend/e2e/auth-company-dashboard.spec.js. Documentacion: AGENTS.md, PLAN_DESARROLLO.md y PROGRESO.md. Sin cambios backend, migraciones, esquema, datos, dependencias ni .env.
- Avance funcional estimado: ERP 67% / MVP navegable 95%; representa cobertura aproximada, no certificacion productiva. Siguiente tarea: continuar mejoras operativas independientes de reportes y usabilidad, conservando las decisiones pendientes de pagos, SaaS y accesibilidad.

## Correccion de guia Composer para PHP oficial - 2026-12-11

- Se comprobo que `composer` resolvia `C:\xampp\php\php.exe` 8.2.12 aunque Artisan se ejecutaba con PHP 8.3.37. El lanzador instalado es un `.bat` que ejecuta el comando generico `php`, por lo que cambiar `PATH` no era una garantia suficiente.
- README y guia backend ahora resuelven el `composer.phar` al lado del lanzador y lo invocan explicitamente con `D:\tools\php83\php.exe`; incluyen validacion del manifiesto y requisitos reales antes de `install`. AGENTS documenta la precaucion.
- Verificacion real con el PHAR local: Composer 2.8.12 informo PHP 8.3.37; `check-platform-reqs --lock` paso para todos los requisitos bloqueados. PHP informo extensiones PDO y pdo_mysql, ademas de las requeridas para ejecutar Laravel.
- No se ejecutaron instalaciones, actualizaciones, migraciones ni comandos contra MariaDB. No se leyo `.env`, no se modificaron dependencias ni lockfiles y no se hicieron commits ni push.
- El avance funcional sigue en ERP 67% / MVP navegable 95%; esta correccion mejora reproducibilidad del entorno y no cambia cobertura funcional. Siguiente: validar el preflight local usando solo la cadena documentada con PHP 8.3 y continuar tareas independientes de experiencia/operacion.


## Preflight con Composer fijado a PHP 8.3 - 2026-12-11

- `scripts/verificar-calidad.ps1` ya invoca el PHAR de Composer usando `D:\tools\php83\php.exe`; antes el `.bat` ejecutaba PHP 8.2.12 de XAMPP aunque el preflight informaba PHP oficial. El chequeo confirma la version de PHP 8.3.37 y Composer 2.8.12 antes de las validaciones.
- Preflight completo aprobado: Composer validate y platform requirements, Laravel Pint, PHPUnit completo, frontend unitario 15/15, Playwright 112 aprobadas / 3 integraciones optativas omitidas, ESLint, Vite build, auditoria del bundle 67/67 y Git diff checks.
- Validacion independiente `composer check-platform-reqs --lock` con PHP 8.3.37 paso para todos los requisitos bloqueados; `php -m` confirmo PDO y pdo_mysql.
- Archivos: `scripts/verificar-calidad.ps1`, `README.md`, `backend/README.md`, `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`. Sin cambios de dependencias o lockfiles. El preflight no lee `.env`, no conecta a MariaDB y no ejecuta migraciones.
- Proximo: continuar una mejora operativa independiente y mantener sin asumir las decisiones comerciales pendientes. Avance funcional estimado ERP 67% / MVP navegable 95%; esta correccion mejora la reproducibilidad del entorno, no la cobertura funcional.


## Revalidacion oficial del Catalogo SUNAT 03 - 2026-12-11

- La pagina vigente de guias CPE muestra reglas de validacion actualizadas al 25-11-2026 y XSL 2.1 al 17-11-2026. El enlace oficial de la guia UBL 2.1 permite verificar que `unitCode` pertenece al Catalogo 03, usa formato `an..3` y se vincula a UN/ECE Recommendation 20; la tabla historica de la guia enumera 20 codigos, pero no prueba que sea la lista completa aplicada por el validador actual.
- El perfil de SUNAT cita Revision 4 en un uso de unidad de medida, mientras UNECE publica versiones posteriores de Rec. 20. No se deben combinar revisiones ni adoptar un allowlist parcial sin cotejar las reglas/XSL vigentes.
- Se intento consultar los XLSX/ZIP enlazados desde SUNAT con el navegador y una solicitud HEAD de solo lectura en PowerShell; este entorno no pudo obtenerlos. Se conserva `codigo_sunat` opcional y validado solo por formato; no se habilita emision fiscal.
- Fuentes oficiales: [SUNAT, guias y manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [SUNAT, guia UBL 2.1](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf), [UNECE, catalogos y revisiones](https://unece.org/trade/uncefact/cl-recommendations) y [UNECE, Rec. 20 Revision 4](https://unece.org/sites/default/files/2023-10/rec20_rev4E_2006.pdf).
- No hubo cambios de codigo, esquema, datos ni dependencias. La tarea concreta pendiente es verificar el archivo de reglas/XSL CPE actual por un canal oficial que lo entregue y documentar su hash/revision antes de cambiar la validacion.

## Nombres accesibles para tablas de datos - 2026-12-11

- Se añadieron captions invisibles a las tablas de listas, detalles de venta y compra, devoluciones, tesorería, conciliación bancaria y administración de plataforma que carecían de nombre accesible. No altera el diseño visual.
- Se añadió frontend/test/tableAccessibleNames.test.js, que recorre el JSX y exige caption, aria-label o aria-labelledby para cada tabla.
- Playwright verificó nombres reales en sesiones y movimientos de caja, conciliación de extractos, ficha de documento de venta, listado de empresas y auditoría de plataforma.
- Verificación: PHPUnit backend 344 pruebas / 4,168 aserciones; frontend unitario 16/16; Playwright completa 112 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas; ESLint y build Vite aprobados. No se modificó backend, esquema, datos, dependencias ni .env.
- La revisión manual con lector de pantalla sigue pendiente; esta mejora automatizada no certifica conformidad WCAG. Avance estimado: ERP 67% / MVP navegable 95%.

## E2E reales de tesorería sobre MariaDB aislado - 2026-12-11

- Se verificó de solo lectura que el destino era `camdix_erp_concurrency_test_20261207_102010`, MariaDB 10.4.32, con las 36 migraciones aplicadas y tablas operativas InnoDB. El esquema principal `camdix_erp` no recibió solicitudes de prueba.
- Pasaron 2/2 pruebas Playwright opt-in con Laravel, React y MariaDB reales: transferencia PEN/USD entre cajas con reversión; y recorrido de onboarding, compras, ventas, obligaciones, tesorería y conciliación bancaria.
- Laravel se inició con `DB_DATABASE` limitado al proceso contra el esquema aislado y se detuvo al terminar. No se ejecutaron migraciones ni limpieza. Los usuarios, empresas y documentos únicos de E2E se retienen en dicho esquema para auditoría.
- No se leyeron credenciales, no hubo cambios de código ni dependencia, ni commit/push. El portal de plataforma opt-in quedó sin ejecutar porque requiere credenciales de operador de prueba disponibles por configuración externa; no se consultó `.env`.
- Avance estimado: ERP 67% / MVP navegable 95%. Próxima tarea: continuar con verificaciones de accesibilidad operativa y cerrar los pendientes independientes del MVP; pagos/reembolsos y suscripciones SaaS siguen sujetos a decisiones comerciales documentadas.

## Contraste AA de textos secundarios - 2026-12-11

- Se oscureció la paleta de texto secundario en dashboard, formularios, pie, fecha, botones de icono y controles de empresa; también se mejoró el contraste de los rótulos de sección y del módulo en preparación sobre la barra lateral. Se marcaron el avatar, destello y separador como decoración para lectores de pantalla.
- Se añadió `frontend/test/contrastTokens.test.js`, que calcula los ratios WCAG AA de pares explícitos, y una E2E que mide el contraste de todos los nodos de texto visibles del dashboard y navegación contra los fondos renderizados; excluye elementos ocultos, controles deshabilitados y fondos con imagen.
- Verificación: frontend 17/17 unitarias; Playwright 113 aprobadas / 3 integraciones optativas omitidas; ESLint y compilación Vite aprobados. La prueba dirigida de contraste en navegador pasó. No hubo cambios backend, migraciones, base de datos ni dependencias.
- Alcance: se corrigieron los incumplimientos detectados en dashboard y navegación; falta auditar contraste de los módulos, estados y diálogos y hacer una revisión manual con tecnología asistiva. Avance estimado sin cambio: ERP 67% / MVP navegable 95%.

## Contraste AA en listas, formularios y reportes - 2026-12-11

- Se amplió la medición de contraste en navegador a dashboard y navegación, listas de terceros/productos/cajas, formularios de creación de esas pantallas y vistas de reportes. Se corrigieron textos secundarios de tablas, metadatos, badges, campos requeridos, estados vacíos, métricas, filtros, etiquetas de moneda y avisos; los glifos decorativos de estados vacíos se excluyen del árbol accesible.
- Verificación: pruebas unitarias frontend 17/17; Playwright 114 aprobadas y 3 integraciones opcionales omitidas; ESLint y build de Vite aprobados. La prueba E2E dirigida de contraste también pasó. `git diff --check` y la inspección de espacios finales se ejecutaron después de documentar. Sin cambios backend, migraciones, base de datos ni dependencias.
- Alcance pendiente: la medición automatizada no cubre todos los módulos, estados y diálogos, ni sustituye la revisión manual con tecnología asistiva. Avance funcional estimado sin cambio: ERP 67% / MVP navegable 95%; esta etapa mejora calidad de interfaz, no cobertura comercial.
- Siguiente tarea concreta: ampliar el recorrido de contraste a vistas operativas todavía no cubiertas y registrar cualquier estado que requiera revisión manual.

## Ampliación de contraste en listas operativas - 2026-12-11

- La E2E ahora recorre además listas de usuarios, roles, categorías, unidades, listas de precios, almacenes, existencias, compras, ventas, cotizaciones, facturas de proveedor, CxC/CxP, cuentas bancarias y medios de pago. Las respuestas son simuladas; el recorrido es de solo lectura. Se espera a que terminen las pantallas de carga diferida para evitar falsos positivos.
- Verificación final: 17/17 pruebas unitarias frontend; Playwright 115 aprobadas / 3 integraciones optativas omitidas; ESLint y build Vite aprobados; `git diff --check` y escaneo de espacios finales aprobados.
- No hubo cambios backend, de esquema, base de datos o dependencias. Las pruebas de integración Laravel/MariaDB no se ejecutaron en este recorrido.
- Sigue pendiente la medición de todos los estados y diálogos y una revisión manual con teclado/lector de pantalla. Avance estimado: ERP 67% / MVP navegable 95%; no cambia la cobertura funcional.

## Contraste AA de formularios operativos - 2026-12-11

- Se extendió Playwright a 11 formularios de alta: usuarios, roles, categorías, unidades, listas de precios, almacenes, compras, ventas, cotizaciones, cuentas bancarias y medios de pago. El test cancela cada diálogo y usa una API simulada, sin escrituras.
- El recorrido encontró bajo contraste en `.decimal-note`, `.remove-line` y `.permission-footnote`; se ajustó la paleta y se añadieron los selectores a la prueba unitaria de contraste.
- Verificación final posterior a los cambios: frontend unitario 17/17; Playwright 116 aprobadas / 3 integraciones optativas omitidas; ESLint y build Vite aprobados; `git diff --check` y escaneo de espacios finales aprobados.
- No hubo cambios backend, migraciones, base de datos ni dependencias. Continúa pendiente la revisión manual con teclado/lector de pantalla y la cobertura de estados no representados. Estimación: ERP 67% / MVP navegable 95%, sin cambio de cobertura funcional.

## Contraste AA en formularios de tesorería y conciliación - 2026-12-11

- Playwright también mide texto visible en los diálogos de configuración de caja/banco, pago, apertura de caja y transferencia, y en el formulario de extracto bancario a 375 px. Los flujos solo abren y cancelan; no registran movimientos.
- Se corrigieron textos de ayuda de aplicaciones financieras, estados secundarios de tesorería, etiqueta y ayudas del CSV bancario, advertencia del extracto y etiquetas generales de campo. `contrastTokens.test.js` ahora comprueba pares de `styles.css`, `tesoreria.css` y `conciliacion-bancaria.css`.
- Verificación: frontend 17/17 unitarias; Playwright completo 116 aprobadas / 3 integraciones reales optativas omitidas; ESLint y build Vite aprobados; `git diff --check` y espacios finales aprobados.
- No hubo cambios backend, migraciones, datos ni dependencias. Siguen pendientes todos los estados y diálogos no recorridos, así como la revisión manual con lector de pantalla. Estimación de cobertura funcional: ERP 67% / MVP 95%, sin cambio.

## Preflight integral y contraste de formularios de tesoreria - 2026-12-11

- Preflight completo aprobado con PHP 8.3.37: PHPUnit 344 pruebas / 4,168 aserciones; frontend unitario 17/17; Playwright 116 aprobadas y 3 integraciones reales optativas omitidas; Pint, ESLint, build Vite, auditoria de bundle (9 archivos) y verificaciones Git aprobados.
- El escaneo automatizado de contraste cubre dashboard, vistas/listas operativas y formularios representativos, incluidos tesoreria y conciliacion. Se corrigieron colores secundarios con contraste insuficiente y se ampliaron las pruebas de CSS y DOM. No equivale a auditoria completa WCAG ni a revision manual con teclado/lector de pantalla.
- Composer validate y requisitos de plataforma aprobaron con el PHP oficial. El preflight utilizo SQLite en memoria para pruebas y no conecto ni modifico MariaDB; no ejecuto migraciones ni cambio datos reales. No se modificaron dependencias ni archivos `.env`.
- Estado Git conservado: cambios locales preexistentes siguen sin commit; no se preparo ni publico nada.
- Avance estimado sin cambio funcional: ERP 67% / MVP navegable 95%. Son estimaciones de cobertura funcional, no certificacion de produccion. Siguiente trabajo: continuar una mejora independiente de experiencia/calidad o reportes, sin decidir por cuenta propia politicas pendientes de aprobacion/reversion de pagos, planes SaaS o reembolsos.
## Programacion de vencimientos CxC/CxP - 2026-12-11

- Se agrego `GET /api/reportes/vencimientos` con filtros de cartera, periodo de hasta 366 dias, fecha de corte y paginacion; resume cuotas abiertas por moneda y fecha, y lista los saldos pendientes usando las mismas aplicaciones y reversiones que el reporte de antiguedad.
- Se agrego `GET /api/reportes/vencimientos/exportar`, que exporta el conjunto completo sin paginacion y neutraliza campos textuales con `CsvSeguro`. Las sumas permanecen separadas por moneda y el corte calcula las obligaciones reconocidas y aplicaciones vigentes a esa fecha.
- La interfaz incorpora la programacion de vencimientos bajo Tesoreria > Antiguedad de saldos, con filtros de CxC/CxP, consulta por periodo, paginacion, impresion de pagina y descarga CSV completa. Se corrigio contraste AA en etiquetas de antiguedad y la nueva vista, con mediciones E2E.
- Pruebas: suite backend 347/4,233; frontend 17/17; Playwright 118 aprobadas y 3 integraciones optativas omitidas; Pint, ESLint, build Vite, auditoria del bundle y controles Git aprobados. Las pruebas de reportes cubren aislamiento entre empresas, CxC/CxP, permisos, rangos, paginacion, exportacion completa y formula CSV.
- No se agregaron migraciones ni dependencias, no se ejecutaron operaciones MariaDB y no se hicieron commits ni push. Los cambios locales preexistentes siguen conservados y sin preparar.
- Siguiente: continuar informes/dashboard y calidad de interfaz; mantener pendientes las decisiones de reembolso y reglas de aprobacion/reversion financiera. Avance estimado sin cambio: ERP 67% / MVP navegable 95%; estimaciones de cobertura, no preparacion productiva.

## Verificacion MariaDB del reporte de vencimientos - 2026-12-11

- La E2E optativa `frontend/e2e/laravel-integration.spec.js` paso 1/1 en 1.8 minutos con Laravel 13, React y MariaDB 10.4.32. Antes de iniciar se verifico por consulta de solo lectura el esquema existente `camdix_erp_concurrency_test_20261207_102010`, tablas InnoDB y estado de migraciones sin pendientes.
- El flujo consulta vencimientos CxP y descarga CSV antes de pagar; verifica el saldo de una cuenta CxC en 15.00 tras aplicar una nota de credito y confirma que la cuenta deja de aparecer despues del cobro total. Usa la empresa y los permisos del administrador creados por la propia E2E.
- Laravel se inicio con `DB_CONNECTION=mariadb` y `DB_DATABASE` limitado al proceso del servidor. Se detuvo al finalizar. No se ejecutaron migraciones, limpieza ni escrituras sobre `camdix_erp`; los fixtures unicos quedaron retenidos en el esquema de pruebas.
- Calidad del codigo del E2E: ESLint aprobado; la suite backend permanece en 347 pruebas / 4,233 aserciones y la suite Playwright simulada en 118 aprobadas / 3 integraciones optativas omitidas. No se prepararon archivos, no se hizo commit ni push.
- Siguiente tarea: continuar informes e indicadores reales del dashboard y mejoras de navegacion, manteniendo sin inventar las politicas de reembolso, aprobacion/reversion y suscripciones SaaS. Avance estimado: ERP 67% / MVP navegable 95%; cobertura funcional estimada, no preparacion productiva.

## Resumen de vencimientos en el dashboard - 2026-12-11

- Inicio ahora presenta cuotas CxC/CxP que vencen hoy y durante los 30 dias siguientes. Consulta el API solo para carteras con `reportes.ver` y su permiso de lectura; muestra el importe y numero de cuotas separados por moneda, y avisa que el cronograma no confirma el pago.
- La UI pagina el detalle a una fila y toma totales de periodo completos. No acepta ni envia `empresa_id`; el cambio de empresa muestra solamente la cartera permitida y reemplaza la moneda/datos.
- Pruebas: E2E dirigida de aislamiento de dashboard 2/2; integracion real Laravel/React/MariaDB 1/1; suite backend 347/4,233, unitarias frontend 17/17 y Playwright 118 aprobadas / 3 integraciones opcionales omitidas. Preflight: Pint, Composer validate/platform, ESLint, build Vite, auditoria del bundle y `git diff --check` aprobados.
- La integracion real se ejecuto tras confirmar por consulta de solo lectura MariaDB 10.4.32, esquema existente `camdix_erp_concurrency_test_20261207_102010`, tablas InnoDB y migraciones completas. No hubo migraciones ni limpieza. Laravel se detuvo y el puerto 8000 quedo libre; los fixtures unicos permanecen en el esquema aislado.
- Se conservan cambios locales preexistentes; no hay archivos preparados, commit ni push. Avance estimado sin cambio de cobertura: ERP 67% / MVP navegable 95%.
- Siguiente: mejorar reportes e indicadores navegables y seguir cerrando verificaciones de accesibilidad; mantener pendientes las politicas de reembolso, aprobaciones/reversiones y suscripciones SaaS.

## Resumen de facturas de proveedor confirmadas en Inicio - 2026-12-11

- Inicio muestra el total de facturas de proveedor confirmadas en el mes, por moneda, como CxP reconocida al confirmar; la tarjeta deja claro que no equivale al saldo pendiente. La consulta usa el reporte existente y requiere simultaneamente `reportes.ver`, `compras.facturas.ver` y `cuentas_por_pagar.ver`.
- Al cambiar de empresa se oculta la tarjeta si no corresponde y no se consulta la empresa anterior. Las pruebas verifican periodo, ausencia de `empresa_id`, importe, conteo, aislamiento y falta de solicitudes sin permisos.
- Verificacion dirigida: 2 E2E simuladas aprobadas. Integracion Laravel/React/MariaDB: 1/1 aprobada en 1.8 min, usando solo el esquema existente `camdix_erp_concurrency_test_20261207_102010` (MariaDB 10.4.32, migraciones Ran). El preflight fue de solo lectura; el E2E agrego fixtures unicos retenidos. No se ejecutaron migraciones ni limpieza, y el servidor se detuvo.
- Calidad completa: PHPUnit 347/4,233; frontend 17/17; Playwright 118 aprobadas y 3 integraciones optativas omitidas; Pint, Composer validate/requisitos, ESLint, build Vite, auditoria de bundle y `git diff --check` aprobados. El test real MariaDB se ejecuto aparte y aprobo 1/1.
- No se agregaron dependencias ni migraciones. Se conservaron los cambios locales preexistentes; sin staging, commit ni push. Avance estimado de cobertura: ERP 67% / MVP navegable 95%, sin representar preparacion para produccion.
- Siguiente tarea: continuar el dashboard con indicadores operativos o financieros respaldados por endpoints existentes y completar revisiones de accesibilidad; no asumir politicas pendientes de reembolsos, aprobacion/reversion financiera ni planes SaaS.

## Contraste AA de tarjetas financieras en Inicio - 2026-12-11

- Se amplio el escaneo de contraste del dashboard para cargar antiguedad CxP, vencimientos, facturas de proveedor confirmadas y ventas financieras antes de medir texto visible. El primer recorrido encontro contraste insuficiente en enlaces y textos secundarios; se oscurecieron las reglas visibles de las tarjetas y se añadieron verificaciones unitarias de sus selectores CSS.
- Verificacion: escaneo E2E dirigido 1/1; suite completa PHPUnit 347/4,233, frontend 17/17 y Playwright 118 aprobadas / 3 integraciones reales optativas omitidas. Pint, Composer validate/requisitos, ESLint, Vite, auditoria de bundle y checks Git aprobaron.
- No hubo cambios de backend, migraciones, dependencias ni operaciones MariaDB. Se conservaron cambios locales y no se preparo ni publico nada.
- Avance estimado: ERP 67% / MVP navegable 95%, cobertura funcional estimada y no certificacion productiva. Siguiente: continuar mejoras de dashboard y accesibilidad con datos y reglas ya disponibles, sin asumir politicas financieras o SaaS pendientes.

## Respuesta tardia de reportes en el dashboard multiempresa - 2026-12-11

- Se agrego una E2E con permisos iguales en A y B: la consulta de facturas confirmadas de A queda pendiente, el usuario cambia a B, la tarjeta muestra los totales de B y, al liberar la respuesta antigua, no reaparecen montos de A.
- La prueba dirigida paso 1/1. Preflight integral posterior: PHPUnit 347/4,233; frontend 17/17; Playwright 119 aprobadas / 3 integraciones reales optativas omitidas; Pint, Composer validate/requisitos, ESLint, Vite, auditoria de bundle y controles Git aprobados.
- No hubo cambios backend, migraciones, dependencias ni operaciones MariaDB. Se mantuvieron los cambios locales sin preparar, commit ni push.
- Estimacion funcional sin cambio: ERP 67% / MVP navegable 95%, no equivale a preparacion productiva. Siguiente: continuar mejoras con reportes existentes y los controles de accesibilidad y aislamiento.

## Dashboard financiero en viewport movil - 2026-12-11

- La E2E de navegacion movil ahora espera los saldos, antiguedad, vencimientos, ventas confirmadas y facturas de proveedor antes de medir las tarjetas financieras a 375 px. Comprueba que cada tarjeta quede dentro del viewport, que su contenido no desborde su contenedor y que la pagina no presente scroll horizontal.
- Prueba E2E dirigida: 1/1. Preflight completo: PHPUnit 347/4,233; frontend 17/17; Playwright 119 aprobadas / 3 integraciones reales optativas omitidas; Pint, Composer validate/requisitos, ESLint, build Vite, auditoria de bundle y checks Git aprobados.
- No hubo cambios de backend, esquema, dependencias ni operaciones MariaDB. Avance estimado se mantiene en ERP 67% / MVP navegable 95%, como cobertura funcional y no preparacion productiva.
- Siguiente: continuar el cierre de dashboard y accesibilidad con reportes existentes; las politicas de reembolsos, aprobaciones/reversiones financieras y SaaS siguen pendientes de decision.

## Foco visible en navegación por teclado - 2026-12-11

- La E2E recorre con Tab desde el enlace para saltar al contenido hasta el primer botón de navegación y comprueba el indicador de foco visible (contorno sólido de 3 px). También comprueba el retorno con Shift+Tab.
- Verificación dirigida: Playwright 1/1. Preflight integral: PHPUnit 347 pruebas / 4,233 aserciones; frontend 17/17; Playwright 119 aprobadas y 3 integraciones reales optativas omitidas; Pint, Composer validate/requisitos, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados.
- La guía de instalación se revisó y ya cubre PHP 8.3, Composer mediante ese ejecutable, dependencias, `.env` privado, arranque de API/frontend y comprobaciones de migración. No necesitó cambios. Sin acceso a MariaDB ni migraciones.
- Cambios locales preservados sin staging, commit ni push. Avance estimado: ERP 67% / MVP navegable 95%, cobertura funcional y no preparación productiva.
- Pendiente: revisión manual con lector de pantalla y cobertura de módulos/estados. Siguiente: continuar accesibilidad y mejoras independientes de reportes; reembolsos, aprobaciones/reversiones y suscripciones SaaS requieren decisiones comerciales.
## Anuncio accesible al cambiar de módulo - 2026-12-11

- La prueba de navegación ahora confirma también que la región `aria-live="polite"` anuncia “Clientes y proveedores cargado” al abrir Terceros y que el módulo conserva `aria-current="page"`.
- Prueba dirigida: Playwright 1/1. Suite integral repetida después del cambio: PHPUnit 347/4,233; frontend 17/17; Playwright 119 aprobadas / 3 integraciones reales optativas omitidas; Pint, Composer validate/requisitos, ESLint, build, auditoría del bundle y `git diff --check` aprobados.
- No se modificó lógica de negocio, migraciones o dependencias. No hubo acceso a MariaDB ni cambios de datos. Los cambios locales permanecen sin preparar ni publicar.
- Pendiente: validación manual con tecnología asistiva; la prueba automatizada verifica el DOM/live region, no el comportamiento audible de NVDA u otro lector.
## Carga diferida por portal - 2026-12-11

- El punto de entrada ahora carga `App` o `PlataformaApp` de forma diferida según la ruta. El CSS de plataforma se carga junto con el portal, y la espera de chunk tiene un aviso accesible `role="status"`.
- Se añadieron E2E que comprueban que la aplicación empresarial no pide el módulo del portal, y que el portal no pide `App.jsx`.
- Build Vite: el chunk de entrada bajó de 437.59 KB (117.88 KB gzip) a 224.40 KB (70.22 KB gzip), una reducción aproximada de 48.7% en bytes sin comprimir y 40.4% en gzip. `App` queda como chunk diferido de 189.17 KB / 42.21 KB gzip; el portal, 19.82 KB / 4.96 KB gzip.
- Verificación completa: PHPUnit 347 / 4,233; frontend 17/17; Playwright 120 aprobadas / 3 integraciones reales omitidas; Pint, Composer validate/requisitos, ESLint, build y auditoría del bundle (52 archivos) pasaron. `git diff --check` pasó.
- Sin migraciones, dependencia nueva ni acceso a MariaDB. Se preservaron cambios locales sin staging, commit ni push. El build usó `--emptyOutDir false`; se conservaron artefactos previos de `dist/`.
- Estimación funcional sin cambio: ERP 67% / MVP navegable 95%. Siguiente: seguir mejorando carga y accesibilidad sin asumir políticas de reembolsos, aprobaciones o SaaS.

## Preflight estable con límite de workers - 2026-12-11

- La corrida inicial con concurrencia por defecto generó siete fallos E2E intermitentes y tardanzas anormales del navegador. Los ocho escenarios afectados pasaron al reproducirse con un worker. `frontend/playwright.config.js` fija ahora dos workers, manteniendo la ejecución paralela y reduciendo la presión de recursos.
- Preflight integral posterior aprobado: PHPUnit 347 pruebas / 4,233 aserciones; frontend 17/17; Playwright 121 aprobadas / 3 integraciones reales opcionales omitidas; Pint, Composer validate y requisitos de plataforma, ESLint, build Vite, auditoría del bundle (52 archivos) y `git diff --check` pasaron.
- Las integraciones Laravel/MariaDB quedaron omitidas deliberadamente por el preflight. No se ejecutaron migraciones ni se accedió a MariaDB. El build usó `--emptyOutDir false` y preservó artefactos existentes.
- Archivos de esta etapa: `frontend/playwright.config.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. Sin dependencias nuevas, staging, commit ni push. Se preservó el worktree previo.
- Estimación de cobertura se mantiene en ERP 67% / MVP navegable 95%; no equivale a preparación para producción. Quedan la revisión manual con lector de pantalla y las decisiones comerciales registradas sobre reembolsos, aprobaciones/reversiones financieras y planes SaaS.
- Siguiente: continuar una mejora de dashboard/reportes respaldada por los endpoints existentes y revisar cobertura de accesibilidad sin asumir decisiones comerciales pendientes.

## Fechas de negocio según la zona horaria de la empresa - 2026-12-11

- Se incorporó `frontend/src/fechasEmpresa.js` para convertir instantes a fecha empresarial y sumar días calendario sin depender del reloj local del navegador. Dashboard, periodos de reportes, antigüedad y vencimientos, tesorería, documentos financieros de venta, facturas de proveedor, conciliaciones, recepciones/despachos, devoluciones y entrega de servicios usan `empresa.zona_horaria`.
- El backend valida identificadores de zona horaria al registrar o actualizar empresa; las zonas inválidas devuelven 422 y no guardan cambios.
- Cobertura agregada: pruebas unitarias de límites de fecha, calendario y zona inválida; E2E cruza medianoche entre `America/Los_Angeles` y `Pacific/Kiritimati` y verifica fecha de corte y periodo empresarial.
- Preflight final aprobado: PHPUnit 349 pruebas / 4,242 aserciones (SQLite en memoria); frontend 21/21; Playwright 122 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, Composer validate/requisitos, ESLint, build Vite, auditoría de bundle (61 archivos, 2 assets referenciados) y checks Git aprobaron.
- No se ejecutaron migraciones ni se accedió a MariaDB. Se conservaron los cambios locales; no hubo staging, commit ni push. Avance estimado sin cambio: ERP 67% / MVP navegable 95%, como cobertura funcional y no preparación para producción.
- Siguiente tarea concreta: continuar con verificaciones independientes de los reportes y formularios operativos; queda pendiente una revisión manual con lector de pantalla y las integraciones optativas requieren el esquema MariaDB aislado autorizado.

## Fechas empresariales en formularios operativos - 2026-12-11

- Se añadieron pruebas E2E que fijan el instante en el cambio de año, con navegador en `America/Los_Angeles` y empresa en `Pacific/Kiritimati`. Verifican una orden de compra, una factura de proveedor, un cobro, un documento de venta, una recepción, un despacho y una devolución; también verifican el vencimiento de crédito a 30 días del documento de venta.
- La cobertura detectó que el formulario genérico no inicializaba `fecha` y `vigente_desde`. `RecordModal` ahora recibe la empresa y usa su zona horaria al crear nuevos valores de esos campos; fechas editadas y valores predeterminados explícitos se conservan. Los vencimientos de facturas de proveedor siguen requiriendo una fecha ingresada por el usuario.
- E2E dirigidas de fechas: 7/7. Preflight integral tras el cambio del formulario: PHPUnit 349 / 4,242; frontend 21/21; Playwright 126 aprobadas y 3 integraciones optativas omitidas; Pint, Composer, ESLint, Vite, auditoría del bundle (70 archivos, 2 assets) y `git diff --check` aprobados. Después de agregar solo fixtures/E2E, la suite Playwright completa volvió a pasar: 128 aprobadas y 3 omitidas; ESLint también pasó.
- Sin cambios de backend ni migraciones, y sin acceso a MariaDB. Los cambios locales siguen sin staging, commit ni push. Estimación funcional: ERP 67% / MVP navegable 95%, cobertura estimada y no preparación productiva.

## Fechas locales en movimientos y conciliación - 2026-12-11

- Se amplió la E2E de cruce de medianoche para movimientos manuales de caja/banco, transferencias y registro de extracto. Comprueba que el rango del extracto y su primera línea utilicen el día de `Pacific/Kiritimati` aunque el navegador esté en `America/Los_Angeles`.
- Verificación dirigida del grupo de fechas: 7/7. Pruebas unitarias frontend: 21/21; Playwright completa: 128 aprobadas y 3 integraciones optativas omitidas; ESLint aprobado. El preflight completo anterior a esta ampliación pasó también PHPUnit 349/4,242, Pint, Composer, build Vite, auditoría del bundle y checks Git. En este último cambio solo se agregaron pruebas y fixtures.
- Sin cambios de lógica, backend, migraciones ni acceso a MariaDB. No se prepararon archivos ni se hizo commit o push.

## Revision de permisos de reportes y estado del portal SaaS - 2026-12-11

- La revision confirmo que `GET /api/reportes/resumen` solo incluye ventas, compras e inventario cuando el usuario tiene lectura del modulo correspondiente; los costos y la utilidad estimada requieren ademas `inventario.ver`. `ReportesApiTest`: 17 pruebas / 297 aserciones.
- El portal SaaS mantiene autenticacion separada de las cuentas empresariales, rechaza operadores inactivos y registra activacion/suspension junto con auditoria en una transaccion. `PlataformaApiTest`: 36 pruebas / 252 aserciones.
- Con PHP 8.3.37, `artisan migrate:status` verifico 53 migraciones Ran y 0 Pending en la conexion local configurada. La migracion de operadores/auditoria de plataforma ya esta aplicada; no se ejecuto ninguna migracion en esta etapa.
- No se encontro filtracion de permisos en los reportes revisados. No se modifico codigo ni esquema; sin staging, commit o push. La ultima suite integral registrada permanece en PHPUnit 349 / 4,242, frontend 21/21 y Playwright 128 aprobadas / 3 integraciones optativas omitidas.
- Estimacion funcional: ERP 67% / MVP navegable 95%; mide cobertura, no preparacion para produccion. Siguiente: continuar trabajo operativo independiente. Planes, suscripciones y cobro SaaS requieren decisiones de precio, ciclo, limites y mora antes de definir reglas.
## Estados accesibles de sesiones y auditoria SaaS - 2026-12-11

- Se agrego una E2E que retiene las respuestas de sesiones y auditoria; comprueba `role=status`, el anuncio de carga y `aria-busy=true` mientras esperan, y que `aria-busy` vuelva a `false` al terminar.
- Verificacion: E2E del portal 7/7; `npm test` 21/21; ESLint aprobado; Playwright completa 129 aprobadas y 3 integraciones reales omitidas por su opt-in. La verificacion `git diff --check` se ejecuto despues de la prueba.
- El cambio agrega cobertura del comportamiento accesible ya implementado; no modifica backend, contratos API, esquema ni dependencias. No se ejecutaron migraciones ni acceso MariaDB.
- Pendiente manual: probar el anuncio audible con lector de pantalla real. Siguiente tarea concreta: revisar el flujo CxP para precisar y documentar si se requiere consolidar en una factura recepciones de multiples ordenes; el esquema actual vincula una factura a una orden y la regla comercial no esta explicitada.
## Aislamiento API de facturas de proveedor - 2026-12-11

- `FacturasProveedorApiTest` ahora verifica que una factura no admita una orden de otra empresa, que una recepcion de otra empresa produzca 422 y rollback completo, y que se rechace `empresa_id` enviado en el cuerpo. Pruebas dirigidas: 6 / 38 aserciones.
- Suite completa con PHP 8.3.37: PHPUnit 352 / 4,258; Pint para el archivo de prueba y `git diff --check` aprobados. La implementacion ya valida la orden y recepciones bajo la empresa del contexto; no se cambio codigo de produccion ni esquema.
- La factura puede abarcar recepciones parciales de una misma orden. La posible consolidacion de varias ordenes en una factura no esta especificada; se solicito aclaracion funcional y no se altero el modelo existente.
- No se ejecutaron migraciones ni escrituras en MariaDB. Avance estimado: ERP 67% / MVP navegable 95%, cobertura funcional aproximada y no preparacion productiva.
## Contraste WCAG AA en el portal de plataforma - 2026-12-11

- El escaneo renderizado de empresas, sesiones y auditoria encontro tres pares bajo el umbral: avatar 4.26:1, estado activo 4.26:1 y subtextos de auditoria 2.71:1. Se oscurecieron los colores y se agrego una E2E que mide texto visible con filas realistas en las tres vistas.
- E2E dirigida del portal: 8/8. Verificacion frontend: 21 unitarias, ESLint y build Vite aprobados; Playwright completa 130 aprobadas / 3 integraciones Laravel/MariaDB optativas omitidas. El build uso `--emptyOutDir false` para preservar artefactos existentes. `git diff --check` paso.
- PHPUnit continua en 352 pruebas / 4,258 aserciones del preflight anterior; esta etapa no modifico PHP ni el backend. No se ejecutaron migraciones ni escrituras en MariaDB.
- La automatizacion cubre solo las vistas y el contenido representados; no sustituye revision manual con lector de pantalla ni certifica WCAG. Avance funcional: ERP 67% / MVP navegable 95%.

## Comando de build local en README - 2026-12-11

- Se alineó la verificación rápida de `README.md` con `scripts/verificar-calidad.ps1`: Vite compila con `--emptyOutDir false` y conserva artefactos existentes de `frontend/dist/`. La guía de despliegue mantiene `npm run build` para una compilación limpia de publicación.
- Cambio documental solamente. No se ejecutaron builds, migraciones ni accesos a MariaDB; no se tocaron datos ni dependencias. `git diff --check` queda como verificación de cierre de esta edición.
- Avance funcional estimado sin cambio: ERP 67% / MVP navegable 95%. Próximo trabajo independiente: revisar reportes disponibles; consolidar facturas de varias órdenes sigue pendiente de decisión funcional.

## Fecha de corte por zona empresarial en reportes - 2026-12-11

- La auditoría detectó que el valor predeterminado `fecha_corte` de antigüedad y vencimientos usaba el día del servidor. La API ahora lo deriva de la zona horaria validada de `empresa_actual`, compartiendo el cálculo entre JSON y exportaciones CSV; las fechas enviadas explícitamente permanecen iguales.
- Prueba de cruce de fecha con reloj UTC y empresa `Pacific/Kiritimati`: 1/1 dirigida, comprobando los cuatro endpoints JSON/CSV. `ReportesApiTest`: 18 pruebas / 305 aserciones. Suite backend completa con PHP 8.3.37: 353 pruebas / 4,266 aserciones. Pint aprobó ambos archivos PHP.
- Pint, `git diff --check` y el escaneo de espacios finales en todos los archivos tocados pasaron. Sin migraciones, acceso a MariaDB, datos comerciales ni cambios de dependencias.
- Estimación de cobertura funcional: ERP 67% / MVP navegable 95%. Próximo frente: otra mejora independiente de reportes; consolidar varias órdenes en una factura de proveedor sigue pendiente de decisión funcional.
## Reporte de notas de crédito de venta - 2026-12-11

- Se incorporaron `GET /api/reportes/notas-credito-venta` y su exportación CSV. El informe pagina las notas comerciales no fiscales de la empresa activa, con totales separados por moneda y estado actual de reversión; no presenta los importes como ventas netas ni resultado contable. La consulta exige permisos de reportes, devoluciones y CxC; la exportación también exige `reportes.exportar`.
- La interfaz permite consultar, paginar, filtrar por periodo, imprimir y exportar el reporte. Las pruebas comprueban el aislamiento A/B, rechazo de `empresa_id`, permiso compuesto, fórmula neutralizada en CSV y cambio de resumen tras reversión.
- Verificación con PHP 8.3.37: suite PHPUnit **354 pruebas / 4.311 aserciones**; frontend **21/21**; Playwright **132 aprobadas / 3 integraciones reales omitidas por opt-in**; ESLint, Vite build con `--emptyOutDir false`, Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni se accedió a MariaDB.
- Archivos principales: `backend/app/Services/ReportesService.php`, `backend/app/Http/Controllers/Api/ReportesController.php`, `backend/routes/api.php`, pruebas de reportes y documentos financieros, `frontend/src/App.jsx` y `frontend/e2e/auth-company-dashboard.spec.js`.
- Avance funcional estimado: ERP **67%** / MVP navegable **95%**; son estimaciones de cobertura, no certificación productiva. Siguiente: revisar otro reporte financiero independiente con contrato existente y mantener pendiente la decisión sobre facturas de proveedor que consoliden varias órdenes.

## Reporte de anticipos y saldos a favor - 2026-12-13

- Se añadieron `GET /api/reportes/saldos-favor` y `GET /api/reportes/saldos-favor/exportar`. Es una fotografía actual (no un corte histórico) de anticipos de clientes/proveedores y crédito disponible de notas comerciales. Agrupa por fuente y moneda, limita filas por permiso de cartera, usa únicamente `empresa_actual` y protege CSV contra fórmulas.
- La consulta CxC muestra anticipos y crédito comercial de notas con `reportes.ver` y `cuentas_por_cobrar.ver`; la consulta CxP muestra anticipos de proveedores con `reportes.ver` y `cuentas_por_pagar.ver`. Exportar requiere además `reportes.exportar`. No expone anticipos ni notas de la otra cartera sin su permiso.
- Añadidas pruebas de aislamiento entre empresas, permisos parciales, rechazo de selector `empresa_id`, paginación, exportación neutralizada y actualización de saldos tras aplicaciones/reversiones. La interfaz permite consultar, paginar, imprimir la página visible y exportar el corte completo; al cambiar de empresa descarta resultados previos.
- Verificación: PHPUnit **355 pruebas / 4.372 aserciones**; frontend **21/21**; Playwright **134 aprobadas / 3 omitidas** (integraciones reales optativas Laravel/MariaDB); ESLint, build Vite conservando `dist/`, Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni escrituras en MariaDB.
- Se hizo determinista una prueba existente de vencimientos fijando la fecha al corte que ya esperaba su fixture. Estimación funcional aproximada: ERP **67%** / MVP navegable **95%**, no certificación de producción.
- Pendientes: probar concurrencia real del último administrador en un esquema MariaDB de pruebas aislado ya existente; revisión manual con lector de pantalla; políticas funcionales de reembolsos/aprobaciones y consolidación de facturas CxP de varias órdenes. Próxima tarea: revisar otro reporte financiero con fuentes existentes y mejorar indicadores del dashboard sin presentar cifras no respaldadas.
## Indicador de saldos a favor en dashboard - 2026-12-14

- El dashboard ahora muestra anticipos de clientes, anticipos a proveedores y crédito comercial disponible de notas, agrupados por origen y moneda original. Reutiliza `GET /api/reportes/saldos-favor`; no crea un endpoint ni altera datos.
- La tarjeta requiere `reportes.ver` y por lo menos una cartera habilitada. El API sigue filtrando cada origen según el permiso específico de CxC/CxP. La interfaz no envía `empresa_id` ni fechas, identifica el corte actual y no presenta estos importes como efectivo o saldos contables.
- Si cambia empresa o permiso, el componente descarta respuestas tardías; errores se presentan como no disponibles con reintento. La tarjeta se adapta al ancho móvil.
- Archivos de esta etapa: `frontend/src/App.jsx`, `frontend/src/tesoreria.css`, `frontend/test/contrastTokens.test.js`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Verificación frontend: unitarias **21/21**, ESLint aprobado, build Vite aprobado conservando `dist/`; Playwright completa **135 aprobadas / 3 omitidas** (integraciones reales Laravel/MariaDB optativas), incluida la navegación móvil, contraste, permisos y respuesta tardía al cambiar empresa. No se modificó backend ni se ejecutó migración o acceso a MariaDB. La última suite completa de backend, en la etapa anterior, pasó **355 pruebas / 4.372 aserciones**.
- Avance aproximado sin cambio: ERP **67%** / MVP navegable **95%**; cobertura funcional estimada, no preparación productiva.
- Pendientes: concurrencia real de la protección del último administrador en esquema de pruebas MariaDB aislado, revisión manual con lector de pantalla, decisiones funcionales registradas para reembolsos/aprobaciones y consolidación de facturas CxP. Próxima tarea: auditar el resumen existente del dashboard y añadir solo indicadores respaldados por contratos de datos ya definidos.

## Actividad operativa de despachos y recepciones en dashboard - 2026-12-14

- Se añadió al dashboard un resumen de despachos y recepciones del mes empresarial usando `GET /api/reportes/resumen`. Presenta ventas y compras separadas por permiso y moneda original, con etiquetas que aclaran que el movimiento físico no constituye facturación ni deuda.
- El frontend solo consulta si hay permiso de reportes y lectura del módulo correspondiente. No envía `empresa_id`; usa la respuesta filtrada por API. Al cambiar empresa o permisos descarta resultados tardíos; los errores se muestran como no disponibles y permiten reintento.
- Pruebas dirigidas: Playwright 4/4. Verificación completa: frontend 21/21; ESLint y Vite build con `--emptyOutDir false` aprobados; Playwright completa 136 aprobadas y 3 integraciones Laravel/MariaDB omitidas por opt-in. No hubo cambios PHP, por lo que no se ejecutó PHPUnit ni Pint en esta etapa; la suite backend más reciente sigue en 355 pruebas / 4.372 aserciones. No se ejecutaron migraciones ni se accedió a MariaDB.
- Se actualizó la guía permanente de semántica, permisos y tratamiento de respuestas tardías del panel. `git diff --check` se valida al cierre documental. Avance estimado sin cambio: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada y no preparación productiva.
- Pendientes: prueba de concurrencia real del último administrador con esquema MariaDB aislado existente; revisión manual con lector de pantalla; decisiones de negocio sobre reembolsos, aprobaciones/reversiones y consolidación de órdenes en una factura CxP. Próxima tarea: continuar la auditoría de indicadores del dashboard que ya tengan respaldo en APIs y datos existentes.

## Valorización estimada de inventario en dashboard - 2026-12-14

- Se añadió una tarjeta de corte actual con productos que tienen stock y valorización a costo promedio en la moneda base entregada por la API. Reutiliza `inventario_actual` de `GET /api/reportes/resumen`; no agrega backend ni esquema. No suma cantidades de productos con unidades de medida distintas ni presenta el valor como saldo contable.
- La tarjeta solo aparece con `reportes.ver` e `inventario.ver`. La prueba verifica una sesión con permiso de inventario sin permisos de ventas o compras, la solicitud autenticada sin `empresa_id` y la sustitución segura al cambiar de empresa. También se verifica el comportamiento móvil y el contraste del enlace.
- Verificación: Playwright dirigida 4/4; pruebas frontend **21/21**; ESLint y build Vite con `--emptyOutDir false` aprobados; suite Playwright completa **137 aprobadas / 3 integraciones Laravel/MariaDB omitidas por opt-in**. La corrida oficial usó los dos workers configurados; un fallo por tiempo al forzar un solo worker pasó aislado y en la corrida completa configurada. Sin cambios PHP, migraciones ni acceso a MariaDB.
- Archivos de esta etapa: `frontend/src/App.jsx`, `frontend/src/tesoreria.css`, `frontend/test/contrastTokens.test.js`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Avance funcional aproximado se mantiene en ERP **67%** / MVP navegable **95%**; no equivale a preparación productiva. Pendientes: concurrencia real en esquema MariaDB aislado existente, revisión manual de lector de pantalla y decisiones de negocio ya registradas para reembolsos, aprobaciones/reversiones y consolidación de órdenes en una factura CxP. Próxima tarea: continuar con otro reporte o indicador respaldado por los contratos actuales.

## Cumplimiento de servicios en dashboard - 2026-12-14

- Se añadió un panel separado de cumplimiento de servicios que reutiliza `GET /api/reportes/servicios` y presenta entregas y líneas atendidas del mes en la zona horaria empresarial. Aclara que el servicio entregado no genera CxC y no deriva importes de sus cantidades.
- El panel requiere `reportes.ver` y `ventas.ver`, solicita una sola fila de detalle además de los totales, no envía `empresa_id` y descarta respuestas tardías por cambio de empresa. Incluye carga, error con reintento y enlace al informe completo.
- Pruebas dirigidas: Playwright **5/5**; suite frontend **21/21**; ESLint y build Vite con `--emptyOutDir false` aprobados; suite Playwright completa **138 aprobadas / 3 integraciones Laravel/MariaDB omitidas por opt-in**, usando los dos workers configurados. Una ejecución de ESLint coincidió con la limpieza de `test-results` de Playwright; ESLint pasó al repetirse por separado.
- Archivos de esta etapa: `frontend/src/App.jsx`, `frontend/src/tesoreria.css`, `frontend/test/contrastTokens.test.js`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. No hubo cambios PHP, por lo que no se ejecutó PHPUnit ni Pint; la suite backend registrada permanece en **355 pruebas / 4.372 aserciones**. Sin migraciones ni acceso a MariaDB.
- Avance aproximado: ERP **67%** / MVP navegable **95%**, cobertura funcional estimada y no preparación productiva. Próximo: revisar otro indicador respaldado por APIs existentes. Persisten las decisiones de negocio sobre reembolsos, aprobaciones/reversiones y facturas CxP consolidadas; también la prueba de concurrencia MariaDB aislada y revisión manual con lector de pantalla.

## Búsqueda paginada de catálogos en formularios - 2026-12-14

- Los campos de categoría, unidad de medida, tercero, lista de precios y producto en formularios de productos, compras, cotizaciones, ventas y listas de precios usan SelectorRemoto. El selector conserva filtros del endpoint, selección actual y paginación; busca en el servidor y evita el límite anterior de cargar solo los primeros 100 registros.
- El componente envía el token de Sanctum y parámetros de búsqueda/página; no determina ni envía empresa_id. Las respuestas atrasadas se descartan. La E2E cubre catálogos de más de 100 elementos y selecciona registros en páginas posteriores.
- Verificación: Playwright completa **139 aprobadas / 3 integraciones reales omitidas por opt-in**; pruebas frontend **21/21**; ESLint aprobado; build Vite aprobado con --emptyOutDir false; git diff --check aprobado. PHPUnit más reciente: **355 pruebas / 4.372 aserciones**; este cambio solo toca frontend/documentación y no requirió repetirlo. Pint no aplica porque no se modificó PHP. Sin migraciones ni acceso a MariaDB.
- Archivos de la etapa: frontend/src/SelectorRemoto.jsx, frontend/src/App.jsx, frontend/src/styles.css, frontend/e2e/auth-company-dashboard.spec.js, frontend/e2e/laravel-integration.spec.js, AGENTS.md, PROGRESO.md y PLAN_DESARROLLO.md.
- Avance estimado: ERP **67%** / MVP navegable **95%**; es cobertura funcional aproximada, no una declaración de preparación productiva. Pendientes: concurrencia del último administrador en esquema MariaDB aislado ya autorizado, revisión manual con lector de pantalla y decisiones de negocio registradas para reembolsos, aprobaciones/reversiones y consolidación de órdenes en factura CxP.
- Próxima tarea: continuar con una mejora de flujo comprobable del frontend o un reporte respaldado por contrato existente; evitar cambios de alcance en políticas financieras pendientes.
## Escenarios comerciales demostrativos con cobros y pagos — 2026-12-14

- El generador idempotente de escenarios comerciales ahora puede crear, en el modo aislado de operaciones demostrativas, una cuenta bancaria y medio de pago sintéticos, fondear esa cuenta con un ingreso manual marcado como DEMO y registrar una cobranza y un pago parcial de 20.00 contra las primeras cuotas disponibles. La moneda sigue la moneda base de la empresa. No se crean fondos reales ni comprobantes fiscales.
- Los códigos reservados DEMO se validan antes de reutilizarse: si existe un registro incompatible, la transacción aborta sin sobrescribirlo. Las repeticiones conservan los mismos movimientos y aplicaciones; el aislamiento de la operación se limita a empresa_actual.
- Sin migraciones nuevas. Se actualizaron `backend/app/Services/EscenariosComercialesDemostrativosService.php`, sus pruebas Feature, `backend/README.md` y las instrucciones de `AGENTS.md`.
- Verificación con PHP 8.3.37: prueba dirigida 8/8 (86 aserciones), suite backend 356/356 (4.402 aserciones), Pint y `git diff --check` aprobados. Frontend: 21/21 unitarias y ESLint aprobados. Integración optativa real Laravel + MariaDB aislada: recorrido de onboarding, compras, ventas, obligaciones, cobro, pago y conciliación 1/1; integración PEN/USD 1/1.
- Nueve verificaciones de concurrencia ejecutadas contra el esquema de pruebas MariaDB/InnoDB ya existente, con conexiones independientes: último administrador, movimientos de tesorería, liquidaciones CxC/CxP, transferencias FX, conciliación, inventario, aplicación de nota de crédito, reversión y emisión de nota de crédito. En todos los casos se conservaron las filas de prueba y no se ejecutaron migraciones. El servidor temporal de Laravel fue cerrado.
- La conexión de desarrollo `camdix_erp` se verificó por separado y no recibió las escrituras E2E ni las pruebas concurrentes; `migrate:status` no reportó migraciones pendientes en el entorno local inspeccionado. No se ejecutaron migraciones reales.
- Estimación de cobertura funcional aproximada, no certificación de producción: ERP 67% / MVP navegable 95%. Pendientes: reglas comerciales de reembolsos y aprobaciones, facturas CxP que consoliden varias órdenes, revisión manual de accesibilidad y recuperación controlada de empresas sin administrador válido.
- Próxima tarea concreta: continuar la revisión de reportes y flujos reales del frontend sobre contratos existentes, manteniendo diferidos los cambios que requieran decisiones comerciales pendientes.
## Cobros y pagos contextuales desde vencimientos — 2026-12-14

- La tabla de programación permite preparar un cobro o pago desde una cuota pendiente. La acción solo aparece con permiso de registro de cartera y al menos un origen habilitado (caja o banco); los lectores conservan una vista sin acciones.
- El borrador identifica la empresa solo en estado de interfaz y se descarta al cambiar empresa. Antes de precargar la aplicación, consulta nuevamente el detalle de la cuenta por su endpoint de la empresa activa y valida tercero, moneda, cuota y saldo pendiente. Una cuota liquidada o inconsistente bloquea el envío. La operación exige confirmación explícita y la API revalida todos los límites.
- Archivos: `frontend/src/App.jsx`, `frontend/src/TreasuryPages.jsx`, `frontend/e2e/auth-company-dashboard.spec.js` y `AGENTS.md`. Sin cambios de backend, esquema o migraciones.
- Verificación final: frontend **21/21** unitarias; Playwright completa **141 aprobadas / 3 omitidas** (integraciones Laravel/MariaDB opt-in); `npm run lint` y build Vite con `--emptyOutDir false` aprobados. Pruebas E2E cubren CxC, CxP, permisos de solo lectura, ausencia de POST antes de confirmar, descarte al cambiar de empresa y bloqueo del envío para cuotas ya saldadas o inconsistentes. No hubo cambios PHP, por lo que Pint y PHPUnit no aplican a esta etapa; la última suite backend continúa en **356 pruebas / 4.402 aserciones**.
- No se ejecutaron migraciones ni se accedió a MariaDB. Estimación de cobertura funcional: ERP **67%** / MVP navegable **95%**; no es certificación productiva.
- Pendientes sin decisión requerida para este flujo: políticas de reembolsos y aprobaciones, factura CxP que consolide varias órdenes, planes y suscripciones SaaS; revisión manual con lector de pantalla.
- Próxima tarea: seguir mejorando un flujo comercial o financiero que ya tenga contrato confirmado y pruebas de navegación, sin inferir políticas pendientes.
## Resumen de saldos de tesoreria por moneda en dashboard - 2026-12-14

- El dashboard agrupa por moneda los saldos `saldo` de las cajas y cuentas bancarias que el usuario puede consultar. La suma usa centimos con `BigInt`; no mezcla PEN/USD ni suma los equivalentes `saldo_moneda_base` calculados con tasas historicas.
- Se conserva el detalle por origen y el acceso al libro. El texto aclara el alcance: caja incluye sesiones abiertas y bancos considera todas las cuentas registradas; el total no representa liquidez consolidada ni saldo contable.
- La interfaz aplica nuevamente permisos `caja.ver` y `bancos.ver` sobre las listas recibidas, y vuelve a montar el resumen por empresa activa. No envia `empresa_id` ni agrega consultas ni cambios backend.
- La prueba E2E confirma una suma de dos cajas PEN (125.55) en A y dos cuentas USD (27.25) en B, sin renderizar fuentes de la cartera no autorizada. Pruebas unitarias cubren monedas separadas, decimales exactos mayores a `Number.MAX_SAFE_INTEGER`, payload invalido y coleccion vacia.
- Verificacion final: frontend **25/25**; Playwright **141 aprobadas / 3 integraciones reales omitidas por opt-in**; ESLint, build Vite con `--emptyOutDir false`, auditoria de 166 archivos de bundle y assets, y `git diff --check` aprobados. Preflight backend vigente del mismo dia: **356 pruebas / 4.402 aserciones**, Pint aprobado. Sin migraciones ni acceso a MariaDB.
- Archivos principales: `frontend/src/App.jsx`, `frontend/src/resumenSaldosTesoreria.js`, `frontend/test/resumenSaldosTesoreria.test.js`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`.
- Avance aproximado sin cambio: ERP **67%** / MVP navegable **95%**, cobertura funcional y no certificacion de produccion. Persisten la revision manual de lector de pantalla y decisiones comerciales sobre reembolsos, aprobaciones financieras y planes/suscripciones. Proxima tarea: continuar preparacion operativa y accesibilidad con verificaciones que no requieran decisiones de negocio ni datos de produccion.

## Modalidad de diálogos accesible — 2026-12-14

- `useAccessibleDialogs` ahora hace inertes las ramas DOM fuera del diálogo modal superior, preserva y restaura sus valores `inert` anteriores al cerrar y vuelve a aplicar el aislamiento ante cambios de contenido. Se mantiene la contención del foco, el cierre con Escape y la restauración del foco al abrir/cerrar diálogos empresariales y del portal SaaS.
- Playwright comprueba que el fondo empresarial y la consola principal SaaS están inertes mientras el diálogo está abierto, y que recuperan su estado al cerrarlo. El flujo de cobro/pago ahora cancela el borrador antes de cambiar empresa, dado que el selector global queda correctamente fuera del diálogo modal; cambiar de empresa no reabre el borrador ni envía operaciones.
- Verificación final: PHPUnit **356 pruebas / 4.402 aserciones**; Pint; frontend **25/25** unitarias; Playwright **141 aprobadas / 3 omitidas**; ESLint, build Vite conservando `dist/`, auditoría de 175 archivos de bundle y `git diff --check` aprobados. Sin migraciones. MariaDB local se consultó solo para `db:show` y `migrate:status`; todas las migraciones reportadas aparecen `Ran`.
- Avance funcional aproximado sin cambio: ERP **67%** / MVP navegable **95%**, no certificación productiva. Siguen pendientes la revisión manual con lector de pantalla y las decisiones de negocio registradas para reembolsos, aprobaciones/reversiones y suscripciones. Siguiente tarea: continuar controles operativos y revisiones automáticas de interfaz sin asumir dichas políticas.

## Preparacion local segura de Composer - 2026-12-14

- `composer run setup` ya no ejecuta migraciones, copia o modifica `.env` ni regenera `APP_KEY`. Instala Composer desde `composer.lock`, ejecuta `npm ci` en backend y frontend, y compila ambos proyectos preservando sus salidas. Se retiro la migracion automatica del hook `post-create-project-cmd`; el hook de proyecto nuevo conserva sus acciones estandar de inicializacion. Se genero `backend/package-lock.json` para fijar las dependencias Node ya declaradas, sin agregar paquetes.
- El verificador comprueba que Composer no migre, que `setup` use ambos lockfiles y que `dev` invoque `scripts/iniciar-desarrollo.ps1`. Se detecto que el `PATH` interactivo usa PHP 8.2.12 de XAMPP; el lanzador valida PHP oficial 8.3.37, lo antepone al `PATH` hijo y arranca Laravel, queue, Pail y ambos Vite. Su modo `-CheckOnly` paso sin iniciar servicios.
- Verificacion con PHP 8.3.37: PHPUnit **359 pruebas / 4.417 aserciones**, Pint y `composer validate --strict --no-check-publish` aprobados. El preflight completo aprobo Playwright **141/141** con **3 integraciones reales omitidas por opt-in**, frontend **25/25**, ESLint, Vite build preservando `dist/`, auditoria del bundle de **175 archivos**, requisitos de plataforma Composer y `git diff --check`.
- No se ejecuto `composer run setup` ni se instalaron dependencias PHP. Se ejecuto `npm ci` en `backend/` desde el lockfile generado y el build Laravel paso; en `frontend/` solo se hizo `npm ci --dry-run`. MariaDB se consulto solo con `db:show` y `migrate:status`: 199 tablas y todas las migraciones reportadas `Ran`; no se ejecuto ninguna migracion. Se conservaron los cambios locales; sin commit ni push.
- Avance estimado: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada, no certificacion de produccion. Pendientes: revision manual con lector de pantalla, politicas comerciales diferidas y ensayos reales MariaDB unicamente en entorno aislado autorizado.
- Siguiente tarea concreta: continuar verificaciones operativas seguras y accesibilidad automatizable; no aplicar migraciones pendientes ni inferir politicas comerciales no acordadas.

## Auditoria automatizada de nombres accesibles - 2026-12-14

- Se agrego `frontend/e2e/accesibilidad.js`, un escaneo compartido de nombres accesibles para controles interactivos visibles. Revisa los nombres provenientes de ARIA, etiquetas HTML, texto, valores de botones o `title`, e ignora elementos ocultos o fuera del contexto mediante `aria-hidden`/`inert`.
- El escaneo cubre login, selección de empresa, dashboard, listas y formularios operativos representativos, y las vistas de empresas, sesiones y auditoría del portal SaaS. No añade dependencias y no pretende implementar todo el cálculo del nombre accesible del navegador.
- Verificación dirigida: 4/4 flujos accesibles. Los casos de conciliación que fallaron al coincidir dos runners sobre `frontend/test-results` pasaron 2/2 aislados. La suite Playwright completa, ejecutada sin otros runners concurrentes: **141 aprobadas / 3 integraciones reales omitidas por opt-in**. Frontend: **25/25**, ESLint aprobado. Sin cambios backend, migraciones o MariaDB; Pint no aplica en esta etapa. `git diff --check` se valida al cierre.
- Sigue pendiente la prueba manual con NVDA u otro lector: el escaneo E2E comprueba nombres estructurales básicos y no certifica conformidad WCAG.
- Avance aproximado: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada. Siguiente tarea: continuar pruebas automatizables sobre contratos actuales y dejar las verificaciones manuales y decisiones de negocio para la instancia correspondiente.

## Aplicación de créditos desde el reporte de saldos a favor - 2026-12-14

- `ReportsPage` permite abrir el flujo existente `AplicarSaldoNotaCredito` desde una fila de nota de crédito comercial con saldo disponible. La acción requiere `cuentas_por_cobrar.ver` y `cuentas_por_cobrar.registrar_ajustes`; no aparece en filas de anticipos ni para usuarios de solo lectura.
- Se reutiliza la selección de cuotas del mismo cliente y moneda y el endpoint de aplicación existente. No se envía `empresa_id`; la API conserva la validación final. Después de confirmar, el reporte se vuelve a consultar y deja de mostrar la nota si ya no tiene saldo.
- E2E dirigida: 3/3. Suite Playwright completa: 143 aprobadas / 3 integraciones reales omitidas por opt-in. Frontend: 25/25; ESLint y build Vite (`--emptyOutDir false`) aprobados. No se modificó PHP, esquema ni migraciones; no se accedió a MariaDB.
- Pendiente la revisión manual con lector de pantalla. Este flujo no altera políticas de reembolso ni genera devolución de efectivo.
- Avance estimado: ERP **67%** / MVP navegable **95%**, como cobertura funcional aproximada y no preparación productiva. Siguiente tarea: continuar con reportes o flujos de cartera respaldados por las APIs existentes, sin inferir políticas financieras pendientes.

## Aplicación de anticipos desde el reporte de saldos a favor - 2026-12-14

- `ReportsPage` permite abrir el detalle existente de un cobro o pago desde su fila de anticipo y aplicar el saldo disponible a cuotas abiertas, sin crear endpoints ni duplicar lógica. Cliente requiere `cuentas_por_cobrar.ver` y `cuentas_por_cobrar.registrar_cobros`; proveedor requiere `cuentas_por_pagar.ver` y `cuentas_por_pagar.registrar_pagos`.
- La UI no envía `empresa_id`, actualiza el reporte luego de aplicar, oculta las acciones a usuarios de solo lectura y no permite revertir la operación desde el acceso directo del informe. Si el origen de tesorería está restringido, también oculta el medio de pago. El detalle no se puede cerrar mientras el POST está en curso y anuncia el resultado exitoso dentro del diálogo con `role="status"`.
- La E2E cubre apertura del detalle con Enter, cierre con Escape y restauración del foco; escanea los nombres accesibles del detalle y su formulario; también aplica cobro/pago en empresas separadas, verifica el anuncio de éxito dentro del diálogo, privacidad del origen, permiso de solo lectura y bloqueo de cierre durante la solicitud. E2E dirigida final: 1/1. Tras la última corrección funcional, Playwright completo: 145 aprobadas / 3 integraciones reales omitidas por opt-in; se ejecutó otra corrida dirigida después de agregar el escaneo del formulario y pasó 1/1. Frontend 25/25, ESLint y build Vite aprobados. Backend sin cambios; suite inmediatamente anterior: PHPUnit 359 pruebas / 4.417 aserciones y Pint aprobado. Sin migraciones ni acceso a MariaDB.
- Avance estimado: ERP 67% / MVP navegable 95%, coberturas aproximadas. Pendiente revisión manual con lector de pantalla y las políticas comerciales diferidas. Siguiente tarea: continuar con verificación accesible y de reportes sobre contratos existentes, sin inferir reglas de reembolso.

## Vista previa de productos despachados en Inicio — 2026-12-14

- El dashboard reutiliza `GET /api/reportes/ventas` para mostrar hasta cinco productos con mayor importe despachado del mes local. La consulta solo se hace con `reportes.ver` y `ventas.ver`; no envía `empresa_id`, conserva cada moneda por separado y rotula los importes como actividad operativa, no ingresos, ventas confirmadas ni utilidad. Los errores se muestran como no disponibles con reintento y los cambios de empresa descartan respuestas anteriores.
- Se añadieron tres E2E: gate de permisos, respuesta por empresa con filas PEN/USD, y descarte de respuesta tardía de A al seleccionar B. Pruebas dirigidas: **4/4**, incluyendo una prueba previa de ventas confirmadas. Playwright completo: **148 aprobadas / 3 integraciones reales Laravel-MariaDB omitidas por opt-in**. Frontend: **25/25**, ESLint y build Vite aprobados (`--emptyOutDir false`).
- Sin cambios PHP, migraciones o acceso a MariaDB; Pint no aplica en esta etapa. `README.md` documenta el recorrido local con datos demo y prohíbe explícitamente ejecutarlo sobre `camdix_erp`; los comandos requieren un esquema `camdix_erp_demo_*` ya existente, aislado y autorizado. `AGENTS.md` y este progreso registran el contrato/alcance del dashboard.
- Avance estimado: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada; no representa preparación productiva. Sigue pendiente la revisión manual con NVDA. No inferir reembolsos, aprobación financiera ni políticas de suscripción SaaS.
- Siguiente tarea concreta: continuar indicadores y reportes respaldados por APIs existentes y revisar el quickstart solo con una instancia demo aislada ya existente y autorizada. No crear esquemas ni correr integraciones reales en la base de desarrollo.

## Cobro de varias cuentas por pagar en una operación — 2026-12-14

- La API ya compartía la ruta transaccional de aplicaciones para cobros y pagos, pero faltaba una prueba que demostrara un pago aplicado a varias facturas del mismo proveedor. Se añadió esa cobertura sin cambiar lógica ni esquema: un pago parcial se reparte entre dos documentos, y el reporte conserva la deuda pendiente combinada.
- Prueba dirigida de API: **1 aprobada / 17 aserciones**. Prueba dirigida E2E: **1 aprobada**, que confirma dos cuotas/documentos del mismo proveedor en una solicitud y que el cliente no envía `empresa_id`. Suite PHPUnit con PHP 8.3.37: **360 pruebas / 4.434 aserciones aprobadas**. Pint `--test` para el archivo PHP aprobado. Frontend: **25/25** unitarias; Playwright completo: **149 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas**, ESLint y build aprobados.
- No se ejecutaron migraciones ni se accedió a MariaDB; PHPUnit usa SQLite en memoria y no valida concurrencia real. No hubo cambios funcionales de producción en la API ni en la interfaz; se añadió cobertura a ambas.
- Siguiente tarea concreta: obtener y verificar el archivo oficial vigente de SUNAT para el catálogo de unidades (Catálogo 03), documentando versión, procedencia y huella del archivo antes de ampliar la validación de códigos. La página oficial de orientación enlaza el detalle de catálogos; el documento aún requiere una descarga/verificación íntegra. Los planes SaaS, los reembolsos y la política de aprobación financiera siguen pendientes de decisión; no implementar reglas supuestas.

## Ensayos concurrentes MariaDB/InnoDB en esquema aislado — 2026-12-14

- Preflight de solo lectura confirmó MariaDB **10.4.32**, conexión `mariadb` y esquema aislado preexistente `camdix_erp_concurrency_test_20261207_102010`; `migrate:status` informó **53 Ran / 0 Pending** en ese esquema. La base principal solo se consultó; no recibió escrituras.
- Pasaron los nueve ensayos concurrentes existentes con PHP 8.3.37: último administrador (una baja aceptada, una revertida, queda un administrador activo); cobros y pagos (una aplicación de S/ 70 aceptada y una rechazada en cuotas de S/ 100); egreso (una salida de S/ 80 aceptada, una rechazada, saldo S/ 20); transferencia PEN/USD (una aceptada y una rechazada); conciliación (una coincidencia aceptada, competencia HTTP 409); aplicación de nota de crédito (una aplicación de S/ 8 aceptada y otra HTTP 422); emisión y reversión concurrentes de nota (una aceptada y competencia HTTP 409 por operación). El escenario de inventario aceptó una salida de 7 unidades, rechazó la otra y dejó 3 unidades.
- Se usaron procesos y conexiones InnoDB independientes. Los ensayos escribieron únicamente fixtures aleatorios en el esquema aislado, los conservaron y no ejecutaron limpiezas ni migraciones. Esta evidencia complementa, pero no reemplaza, las pruebas SQLite; no cubre una carrera de pago multifactura distinta de la contención de saldo por cuota.
- La integración del portal de plataforma se ejecutó con una empresa fixture nueva y un operador sintético cuya contraseña aleatoria solo se mantuvo en memoria/proceso. Tras la prueba se desactivó el operador y se revocaron sus tokens; la suspensión/auditoría de la empresa sintética se conservó. No se consultó `.env`.

## Integraciones E2E reales de tesorería y ciclo comercial — 2026-12-14

- Se habilitó temporalmente Laravel con PHP 8.3.37 y `DB_DATABASE` de proceso apuntando al esquema aislado ya verificado; no se modificó `.env`. El servidor se detuvo al finalizar y se comprobó que el puerto 8000 quedó libre.
- Pasaron las tres integraciones optativas: `laravel-treasury-fx.spec.js` (**1/1**, UI + API + MariaDB para transferencia PEN/USD y reversión), `laravel-integration.spec.js` (**1/1**, onboarding, compras, ventas, documentos financieros, obligaciones, tesorería, conciliación y reportes) y `laravel-platform-integration.spec.js` (**1/1**, login, suspensión y auditoría). Los fixtures quedaron únicamente en el esquema de pruebas; el operador sintético se desactivó y sus tokens fueron revocados.
- No se apuntó ninguna prueba a `camdix_erp`; no se ejecutaron migraciones ni limpiezas del esquema. El servidor Laravel temporal se detuvo y el puerto 8000 quedó libre.
- Las suites generales previamente verificadas siguen en **360 pruebas PHPUnit / 4.434 aserciones**, **25 pruebas unitarias frontend** y **149 Playwright aprobadas / 3 optativas omitidas**. Esta verificación real agrega dos E2E de integración y nueve ensayos InnoDB; no cambia el porcentaje funcional ni certifica producción.
- Siguiente tarea: obtener íntegramente el artefacto oficial vigente del Catálogo 03 por un canal accesible antes de endurecer la validación fiscal. No implementar planes/cobros SaaS, reembolsos ni políticas de aprobación sin la definición correspondiente.

## Auditoría de dependencias y herramienta Composer — 2026-12-14

- `composer audit --locked`, ejecutado con PHP 8.3.37, no encontró advisories en dependencias PHP. `npm audit --audit-level=high` encontró **0 vulnerabilidades** en el lockfile frontend.
- La herramienta Composer instalada es **2.8.12**. Packagist advierte que falta seguridad; la página oficial confirma que las garantías de correcciones se limitan a la rama actual y publica Composer **2.11.4**, que incluye arreglos de seguridad. El intento de actualizar solo el phar global a 2.11.4 falló porque `C:\ProgramData\ComposerSetup\bin\composer.phar` no tiene permiso de escritura; se verificó que sigue en 2.8.12. No se elevaron privilegios ni se modificaron `composer.json`, `composer.lock` o dependencias.
- Pendiente operativo: actualizar Composer mediante una instalación con permisos adecuados o usar una copia oficial verificada; no usar la versión global antigua para manipular proyectos no confiables. Esta limitación no afecta las pruebas ya ejecutadas con el lockfile ni produjo cambios en el repositorio.

## Cobertura del auditor de dependencias y preflight integral — 2026-12-14

- Se corrigió `scripts/auditar-dependencias.ps1`: ahora audita Composer y los lockfiles NPM de `backend/` y `frontend/`. Composer se invoca como PHAR con `D:\tools\php83\php.exe`, evitando que el lanzador global seleccione accidentalmente PHP de XAMPP. El test de scripts comprueba la cobertura de ambos lockfiles NPM y el uso del PHP oficial.
- Auditoría ejecutada: Composer no reportó advisories; `npm audit --audit-level=low` reportó cero vulnerabilidades tanto en backend como en frontend. No se instalaron ni actualizaron paquetes ni lockfiles. Composer instalado continúa en 2.8.12; actualizar la herramienta global sigue pendiente por permisos del directorio protegido.
- Verificación dirigida: `ScriptsComposerSegurosTest` **4/4, 20 aserciones**; parser de PowerShell y Pint del test aprobados. El preflight `scripts/verificar-calidad.ps1` terminó con código 0. PHPUnit completo con PHP 8.3.37: **361 pruebas / 4.439 aserciones**; frontend **25/25**; Playwright **149 aprobadas / 3 integraciones reales omitidas por opt-in**; Pint, ESLint, build Vite, auditoría del bundle y checks de whitespace Git aprobados.
- Sin cambios de lógica del ERP, esquema, migraciones o datos de MariaDB. No se ejecutaron migraciones, ni se modificaron dependencias. El preflight local mantuvo SQLite en memoria y las integraciones reales optativas desactivadas.
- Avance estimado sin cambio: ERP **67%** / MVP navegable **95%**, estimaciones de cobertura funcional y no de preparación productiva. Próximo trabajo: seguir con indicadores y flujos respaldados por contratos existentes, revisar los pendientes de accesibilidad manual y obtener el archivo oficial íntegro del Catálogo SUNAT 03 antes de cualquier endurecimiento fiscal.

## Auditoría NPM del backend en CI — 2026-12-14

- `.github/workflows/ci.yml` ahora ejecuta `npm audit --audit-level=low` también en `backend/`, además del frontend. Así el workflow remoto cubre los mismos dos lockfiles NPM que el auditor local, sin instalar los paquetes del backend en CI.
- Se añadió una prueba de contrato estática para exigir ambas etapas y sus directorios. Prueba dirigida `ScriptsComposerSegurosTest`: **5 pruebas / 22 aserciones**; Pint aprobado. Preflight completo: PHPUnit **362 / 4.441**, frontend **25/25**, Playwright **149 aprobadas / 3 integraciones reales omitidas por opt-in**, lint, build, auditoría del bundle y checks Git aprobados.
- La prueba local valida el contenido del workflow, pero no representa una ejecución remota de GitHub Actions. No se cambiaron dependencias, esquema ni datos; no hubo migraciones ni acceso a MariaDB.
- Se mantiene ERP **67%** / MVP navegable **95%**. Próxima tarea: continuar mejoras respaldadas por contratos existentes; la revisión manual con lector de pantalla requiere intervención humana y la validación oficial completa del Catálogo SUNAT 03 continúa pendiente.

## Aviso explícito de Catálogo SUNAT 03 en preparación electrónica — 2026-12-14

- La consulta de preparación electrónica ahora devuelve el bloqueo `catalogo_unidades_sunat_no_verificado` porque el artefacto oficial vigente aplicable a CPE aún no está verificado/versionado. La pantalla muestra el motivo y mantiene claro que el documento comercial no fiscal no se emitió fiscalmente.
- El flujo sigue siendo de solo lectura: no genera XML, no transmite a SUNAT/proveedores y no crea ni duplica CxC. Sin cambios de esquema, migraciones o datos.
- Verificación completa con PHP 8.3.37: PHPUnit **362 pruebas / 4.442 aserciones**; frontend **25/25**; Playwright **149 aprobadas / 3 integraciones reales omitidas por opt-in**; Pint, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados. Las pruebas dirigidas de preparación electrónica también pasaron.
- El preflight mantuvo PHPUnit en SQLite en memoria; no ejecutó migraciones ni operaciones en MariaDB. El E2E real de MariaDB requiere activación opt-in y no formó parte de esta corrida.
- Revisión documental adicional: la página oficial de orientación SUNAT enumera el Catálogo 03 y enlaza el PDF de detalle, pero la descarga directa agotó el tiempo de espera. La guía UBL 2.1 confirma formato y ejemplos, no la lista exhaustiva vigente. Se conserva el bloqueo hasta revisar el artefacto completo y verificable.
- Avance estimado sin cambio: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada y no certificación productiva. Próximo: continuar mejoras con contrato API ya definido; la descarga/verificación oficial del Catálogo 03 y la revisión manual con lector de pantalla siguen pendientes.

## Estado local de migraciones — 2026-12-14

- Se verificó en modo de solo lectura la conexión local configurada: MariaDB **10.4.32**, esquema `camdix_erp`; `migrate:status` reportó **53 Ran / 0 Pending**. No se ejecutó ninguna migración ni se modificaron datos.
- Una consulta de solo lectura a `information_schema.TABLES` encontró **87 tablas base, todas InnoDB**; no se encontró otro motor para tablas base. Esto respalda la disponibilidad de transacciones/bloqueos en el esquema local, pero no sustituye la revisión de cada restricción ni los ensayos concurrentes.
- No hay trabajo de esquema pendiente en este entorno a la fecha de revisión. Cualquier migración futura debe volver a comprobar el destino y contar con respaldo verificado antes de aplicarse.

## Revisión de la guía de instalación y desarrollo local — 2026-12-14

- Se contrastaron `README.md`, `backend/README.md` y `OPERACION_DESPLIEGUE.md` con `backend/composer.json`, `frontend/package.json`, `scripts/iniciar-desarrollo.ps1` y `scripts/verificar-calidad.ps1`.
- La guía usa explícitamente PHP 8.3.37, Composer PHAR mediante ese PHP, `npm ci` desde lockfiles y un preflight que no inicia servicios; separa instalación local de despliegue, no ejecuta migraciones durante `setup` y conserva `.env` privado. No se detectaron instrucciones que contradigan los scripts actuales, así que no fue necesario modificar README.
- El preflight `-CheckOnly` del lanzador pasó dentro de `verificar-calidad.ps1`. No se instalaron dependencias ni se modificaron datos o configuración.

## Aislamiento de pagos CxP entre empresas — 2026-12-14

- Se añadió una prueba API que intenta registrar con el token de la empresa A un pago aplicado a una cuenta y cuota de la empresa B. La API devuelve 422 y la prueba confirma rollback: no queda pago, aplicación ni movimiento de tesorería; el saldo de B permanece intacto.
- Verificación dirigida: **1 prueba / 15 aserciones**. Suite completa backend con PHP 8.3.37: **363 pruebas / 4.457 aserciones**. Pint del archivo modificado y `git diff --check` aprobados.
- Solo cambió cobertura de prueba; no se alteró lógica de producción, esquema, datos ni dependencias. No se ejecutaron migraciones ni frontend.
- Avance estimado sin cambio: ERP **67%** / MVP navegable **95%**, cobertura funcional aproximada. Persisten políticas de negocio pendientes (reembolsos, reversiones/aprobaciones, facturas proveedor de varias órdenes y suscripciones), revisión manual con lector y verificación íntegra del Catálogo SUNAT 03.
## Diferencia cambiaria en pagos CxP — 2026-12-14

- Se añadió cobertura Feature para pagar una factura CxP en USD desde una cuenta bancaria USD con un tipo de cambio posterior distinto al histórico de la obligación. La prueba confirma S/ 37.50 de base histórica de la cuenta, S/ 39.00 equivalentes del pago, diferencia cambiaria realizada de S/ 1.50, saldo de la cuenta en cero y ausencia de saldo USD pendiente en el reporte.
- Prueba dirigida con PHP 8.3.37: **1 aprobada / 13 aserciones**. Suite completa: **364 pruebas / 4.470 aserciones aprobadas**. Pint aprobado y `git diff --check` sin errores.
- Solo se modificó una prueba y su documentación; no cambió lógica productiva, esquema, datos ni dependencias. No se ejecutaron migraciones ni escrituras en MariaDB. SQLite valida el flujo y la precisión decimal de esta solicitud, no concurrencia real.
- Avance estimado sin cambio: ERP **67%** / MVP navegable **95%**, estimaciones de cobertura funcional y navegabilidad, no certificación de producción. Próxima tarea: continuar con mejoras respaldadas por los contratos del API; reembolsos, políticas de aprobación/reversión y facturación CxP consolidada siguen pendientes de decisión.
## Pagos CxP con moneda de operación distinta — 2026-12-14

- Se añadió una prueba API para cancelar una factura CxP de USD 10 (tipo histórico 3.75) mediante un pago bancario en PEN de S/ 40. La aplicación conserva ambos importes, registra base de la deuda S/ 37.50 y diferencia realizada S/ 2.50, y deja la cuenta saldada.
- Verificación con PHP 8.3.37: prueba dirigida **1 / 12 aserciones**; suite completa **365 pruebas / 4.482 aserciones**; Pint y `git diff --check` aprobados. Junto con la prueba anterior de USD contra USD, hay cobertura de cambio histórico y pago entre monedas.
- Investigación del catálogo: la página oficial de orientación de SUNAT indica que el detalle descargable incluye el Catálogo 03. El vínculo al PDF de SUNAT no pudo abrirse ni desde la herramienta web ni desde la conexión del entorno. Una resolución SUNAT de 2023 referencia UN/ECE Recommendation 20 Revision 13 para otro anexo de unidad comercial, pero no demuestra por sí sola la lista completa aplicable a CPE. Se conserva `catalogo_unidades_sunat_no_verificado` y no se endurece la validación con fuentes secundarias.
- Sin cambios en lógica de producción, esquema, MariaDB o dependencias. El avance se mantiene en ERP **67%** / MVP navegable **95%**; no es certificación productiva. Próximo: seguir en tareas respaldadas por contratos y retomar el catálogo cuando el archivo oficial completo sea accesible.
## Reversión de pago CxP en moneda extranjera — 2026-12-14

- Se añadió una prueba Feature de reversión idempotente de un pago USD aplicado a una obligación USD con otro tipo de cambio. Comprueba que se conserva el pago original, se agrega el movimiento compensatorio, se registra la diferencia de reversión de S/ -0.50 y se reabre la deuda de USD 10 en el detalle y en antigüedad.
- PHPUnit dirigida: **1 aprobada / 19 aserciones**. Suite completa con PHP 8.3.37: **366 pruebas / 4.501 aserciones aprobadas**. Pint y `git diff --check` aprobados. No se modificó la lógica productiva ni el esquema.
- Verificación documental externa: [SUNAT enlaza el detalle descargable de los catálogos 02, 03, 04 y 13](https://orientacion.sunat.gob.pe/05-informacion-de-interes); la herramienta web y una solicitud HTTP de solo lectura al archivo enlazado no pudieron accederlo. [Una resolución SUNAT de 2023](https://www.sunat.gob.pe/legislacion/superin/2023/anexo-000237-2023.pdf) referencia UN/ECE Rec. 20 Rev. 13 para otro anexo de unidades comerciales, pero no acredita el Catálogo 03 íntegro aplicable a CPE. Se conserva el bloqueo de validación fiscal hasta verificar el archivo oficial completo.
- No se ejecutaron migraciones ni escrituras MariaDB. Progreso estimado sin cambio: ERP **67%** / MVP navegable **95%**; estimación funcional, no certificación. Continúan pendientes decisiones de reembolsos, aprobación/reversión financiera y facturas CxP consolidadas.

## Detalle de reversión cambiaria en tesorería — 2026-12-14

- La ficha de cobros/pagos ahora presenta, para una reversión registrada por la API, su fecha, motivo, tipo de cambio con moneda de operación y moneda base, y diferencia cambiaria expresada en moneda base. Los valores son snapshots del servidor y no cambian el movimiento original.
- Se agregó una E2E para reversión de un pago USD que comprueba el tipo de cambio 3.95 y la diferencia de S/ -0.50. La ruta usa fixtures simulados; las integraciones que conectan a Laravel/MariaDB continuaron optativas y omitidas.
- Verificación: E2E dirigida **1/1**; suite Playwright completa **150 aprobadas / 3 omitidas**; pruebas unitarias frontend **25/25**, ESLint, build Vite y `git diff --check` aprobados. Backend: suite completa PHP 8.3.37 **366 pruebas / 4.501 aserciones**, Pint y `git diff --check` aprobados en la etapa previa; no hubo cambios backend en esta mejora de UI.
- No se ejecutaron migraciones ni se accedió o escribió en MariaDB. Estimación funcional sin cambio: ERP **67%** / MVP navegable **95%**, no certificación de producción. Permanecen la comprobación íntegra del Catálogo SUNAT 03, revisión manual con lector de pantalla y las decisiones documentadas sobre reembolsos, aprobación/reversión financiera y facturas CxP consolidadas.
- Próxima tarea: continuar con una mejora de tesorería o reportes cubierta por un contrato ya existente y reforzar sus casos E2E accesibles; no asumir políticas financieras pendientes.

## Carrera concurrente de pago multifactura CxP — 2026-12-14

- Se amplió `backend/tests/Support/mariadb_concurrencia_liquidaciones.php`: dos procesos y conexiones MariaDB compiten para aplicar el mismo pago PEN 100.00 a dos facturas de un proveedor, con dos aplicaciones de PEN 40.00 por solicitud. El resultado esperado es que un grupo completo se confirme, el competidor se rechace y queden PEN 20.00 disponibles; se verifican las dos cuentas destino y los importes persistidos.
- El arnés ahora exige el argumento explícito `--run` porque conserva fixtures persistentes. Mantiene validaciones del esquema de pruebas existente, versión MariaDB, migraciones e InnoDB; no crea ni limpia bases o datos.
- Verificación real completada el 2026-12-14 en PHP **8.3.37**, MariaDB **10.4.32**, esquema preexistente `camdix_erp_concurrency_test_20261207_102010` con **53 migraciones Ran** y tablas implicadas en InnoDB. Pasaron tres escenarios de carrera con seis conexiones PHP/MariaDB independientes: CxC contra una cuota, CxP contra una cuota y un mismo pago CxP dividido entre dos facturas. En los tres, una operación se confirmó y la competidora se rechazó; los saldos restantes fueron PEN 30.00, PEN 30.00 y PEN 20.00, respectivamente.
- Cuatro intentos de depuración previos al resultado final conservaron sus fixtures según el contrato del arnés. No se ejecutó limpieza, migración ni escritura en la base de desarrollo `camdix_erp`; el esquema aislado contiene fixtures adicionales y seguirá acumulándolos en futuras corridas.
- `php -l` y Pint pasaron para el arnés, y la suite completa con PHP 8.3.37 pasó antes de los cambios finales, que se limitaron al arnés de soporte y documentación (**366 pruebas, 4.501 aserciones**). SQLite no se considera prueba de concurrencia InnoDB.
- Pendiente de mantenimiento: diseñar una política autorizada para archivar o renovar el esquema aislado de concurrencia, sin limpieza automática. Próxima etapa: continuar la brecha funcional prioritaria del plan usando contratos y módulos existentes, y verificarla con pruebas dirigidas y suite completa.

## Reintento de consultas de tesorería en Inicio — 2026-12-14

- Los paneles de saldos de caja/banco, antigüedad CxC/CxP y vencimientos próximos ahora exponen botones de reintento con nombres accesibles. Cada reintento vuelve a consultar su fuente API; el estado de carga y el error se actualizan sin representar una falla como saldo cero.
- E2E dirigida: **1/1**, simulando que las tres fuentes fallan y luego responden, con recuperación de cada panel. Frontend unitarias **25/25**, ESLint y build Vite aprobados; Playwright completa **150 aprobadas / 3 integraciones reales omitidas por opt-in**. Backend sin cambios; última suite PHP 8.3.37: **366 pruebas / 4.501 aserciones**.
- `git diff --check` terminó sin errores; al estar varios archivos del árbol sin seguimiento, se escanearon también directamente los seis archivos de esta etapa y no se encontraron espacios finales. Sin cambios de backend, migraciones, dependencias ni datos MariaDB.
- Se volvió a comprobar la fuente oficial: SUNAT conserva el enlace al PDF que contiene Catálogo 03, pero la descarga falló desde la herramienta web y mediante una petición HTTP local de solo lectura (`ConnectFailure`). No se usaron copias de terceros ni se alteró la validación fiscal.
- Próxima tarea: continuar con otra mejora de reportes o tesorería sustentada en contratos existentes. Persisten la verificación íntegra del Catálogo 03, revisión manual con lector de pantalla y decisiones de negocio sobre reembolsos, aprobaciones/reversiones y consolidación de órdenes en factura CxP.

## Reintento de cuotas al registrar pagos — 2026-12-14

- El formulario de cobro/pago conserva el tercero seleccionado y ofrece reintentar la carga paginada de sus cuentas/cuotas si el API responde con error. Al volver a cargar, limpia el error, vuelve al primer conjunto de resultados y mantiene intacto el contexto empresarial; no acepta `empresa_id` del navegador.
- E2E dirigida: **1/1**. Verificación frontend: **25/25** unitarias, **151 aprobadas / 3 integraciones reales omitidas** en Playwright, ESLint y build Vite aprobados. No hubo cambios backend, migraciones ni consultas a MariaDB.
- Sin cambios de política comercial ni de estructura financiera. Próximo trabajo: continuar con una mejora operativa/reportes respaldada por API, conservando pendiente la auditoría manual de accesibilidad y las decisiones de negocio ya registradas.

## Reintento al validar cuotas precargadas desde el cronograma — 2026-12-14

- El formulario iniciado desde una cuota conserva el mecanismo de revalidación con la API y ahora ofrece repetir la consulta si el detalle falla temporalmente. La solicitud de cobro/pago permanece bloqueada hasta que una respuesta válida confirme empresa, tercero, moneda, cuota y saldo.
- E2E dirigida: **1/1**. La primera ejecución integral de Playwright detectó una espera E2E móvil ambigua que coincidía con dos indicadores; se acotó al panel “Saldos por origen” y la repetición completa pasó: **152 aprobadas / 3 integraciones reales optativas omitidas**. Unitarias frontend **25/25**, ESLint y build Vite aprobados. No hubo cambios backend, esquema, migraciones ni operaciones MariaDB.
- Progreso funcional estimado permanece ERP **67%** / MVP navegable **95%**; no equivale a preparación productiva. Siguiente: continuar módulos/reportes que no dependan de decisiones financieras o SaaS pendientes.

## Reintento de filtros del Kardex — 2026-12-14

Cuando falla la carga de almacenes o productos para el Kardex, la vista anuncia el error y permite volver a consultar ambos catálogos; los selectores y la búsqueda permanecen bloqueados hasta que ambas respuestas sean válidas. La solicitud mantiene el Bearer token y no envía `empresa_id`.

Verificación: E2E dirigida **1/1** y suite Playwright **153 aprobadas / 3 integraciones reales optativas omitidas**; frontend **25/25**, ESLint y build Vite aprobados. Backend sin cambios en esta etapa; la suite PHP 8.3.37 de la verificación inmediata anterior pasó **366 pruebas / 4.501 aserciones**. `git diff --check` se ejecutó tras los cambios documentales; sin migraciones, escrituras MariaDB, dependencias ni cambios backend. Estimación funcional: ERP **67%** / MVP navegable **95%**, no certificación de producción.

Próxima tarea: revisar otras cargas asíncronas de reportes y filtros empresariales para ofrecer recuperación equivalente donde falte, conservando paginación y contexto validado. Sigue bloqueada la validación completa del Catálogo SUNAT 03 hasta acceder al artefacto oficial íntegro; no restringir códigos con listas parciales.

## Edición segura del catálogo de afectaciones tributarias — 2026-12-14

- Se confirmó en `ConfiguracionEmpresaController` que el `PUT` reemplaza el JSON completo del catálogo. El editor ahora permanece bloqueado hasta que el `GET` responda para el token actual; ante error inicial anuncia el fallo y ofrece reintento. Un cambio de token no permite editar datos cargados bajo el token anterior; el panel se remonta además al cambiar de empresa.
- E2E dirigida: **1/1**. La prueba simula respuestas 503 hasta que el usuario solicita reintentar, verifica que el formulario no se muestra ni emite `PUT`, y comprueba que el catálogo existente aparece antes de habilitar la edición. Unitarias frontend: **25/25**; ESLint y build Vite aprobados; Playwright completa en esta etapa: **155 aprobadas, 3 integraciones reales optativas omitidas**.
- Backend sin cambios; última suite PHP 8.3.37 vigente: **366 pruebas / 4.501 aserciones**. Sin migraciones, escrituras MariaDB, dependencias ni cambios de `.env`. Pint no aplica porque no se modificó PHP. La validación final `git diff --check` y el escaneo de espacios finales pasaron para todos los archivos de esta etapa.
- Estimación funcional se mantiene en ERP **67%** / MVP navegable **95%**; no equivale a disponibilidad o certificación productiva. Próxima revisión: cargas iniciales de configuración empresarial y otros formularios con fallos recuperables, sin reabrir el catálogo SUNAT 03 hasta verificar el artefacto oficial íntegro.

## Reintento de carga del perfil empresarial — 2026-12-14

- Si `GET /empresa` falla, el perfil informa el error y permite reintentar con el token/contexto vigente. El formulario y el botón de guardado aparecen solo después de recuperar los datos; la respuesta fallida no habilita una edición vacía.
- E2E dirigida: **1/1**. La prueba simula fallos hasta reintentar y comprueba el bloqueo de guardado, la recuperación del perfil y la habilitación posterior. Verificación conjunta con la protección del catálogo tributario: unitarias frontend **25/25**, ESLint y build Vite aprobados, Playwright **155 aprobadas / 3 integraciones optativas omitidas**.
- Sin cambios backend, migraciones, base de datos ni dependencias. Sigue vigente la última suite PHP 8.3.37: **366 pruebas / 4.501 aserciones**. Estimación: ERP **67%** / MVP navegable **95%**; próxima tarea: continuar el repaso de cargas recuperables y los pendientes de negocio/documentación, sin desplegar ni publicar.

## Bloqueo de cambios de series ante carga fallida — 2026-12-14

- Se verificó que `SerieDocumentoService::crear` puede desmarcar la serie predeterminada existente al crear otra, de forma transaccional. El formulario React ahora queda oculto, junto con las acciones de cambio/activación/desactivación, hasta cargar las series con el token vigente; un fallo muestra alerta y reintento. Al cambiar el token, el estado previo no habilita mutaciones.
- E2E dirigida: **1/1**. La prueba simula 503 hasta el reintento, demuestra que no aparecen controles de escritura ni se envía `POST`, y luego confirma que la lista se carga antes de volver a permitir crear.
- Verificación integral de frontend tras esta etapa: unitarias **25/25**, ESLint, build Vite y Playwright **156 aprobadas / 3 integraciones reales optativas omitidas**. Suite backend sin cambios PHP: última ejecución registrada con PHP 8.3.37, **366 pruebas / 4.501 aserciones**. No se ejecutaron migraciones, MariaDB, Pint, commits ni push. `git diff --check` y escaneo de espacios finales pasaron tras editar esta sección.
- Estimación funcional: ERP **67%** / MVP navegable **95%**, no certificación productiva. Próxima revisión: seguir priorizando cargas fallidas que puedan exponer escrituras parciales y completar verificaciones/documentación pendientes sin inferir políticas comerciales.

## Bloqueo de cobros y pagos ante error al cargar vencimientos — 2026-12-14

- En `frontend/src/TreasuryPages.jsx`, el formulario compartido de cobro/pago ahora rechaza el envío mientras la última consulta de cuentas del tercero está en error y mantiene deshabilitado el botón de registro. El usuario puede reintentar. Una respuesta válida vuelve a habilitarlo; los importes deliberadamente no aplicados continúan siendo anticipos/saldos a favor válidos.
- En `frontend/e2e/auth-company-dashboard.spec.js` se ampliaron los casos de reintento de pagos y se agregó cobertura equivalente para cobros: completar los demás campos no permite enviar ni crea operaciones cuando la consulta falla; después del reintento satisfactorio se habilita el formulario sin haber creado un movimiento.
- Verificación: las E2E dirigidas pasaron **2/2**; `npm test` **25/25**; ESLint y `npm run build` aprobados; suite Playwright completa **157 aprobadas / 3 integraciones reales optativas omitidas**. El backend no cambió; la última suite PHP 8.3.37 registrada sigue en **366 pruebas / 4.501 aserciones**. Pint no aplica porque no se modificó PHP. Sin migraciones, operaciones MariaDB, cambios de dependencias, commits ni push.
- Estimación funcional se mantiene ERP **67%** / MVP navegable **95%**; no representa preparación productiva. Próxima tarea: seguir revisando fallos recuperables de consultas previas a operaciones financieras y de inventario, y completar los pendientes de documentación/integración sin alterar decisiones comerciales abiertas.

## Reintento de sesiones en reversiones de tesorería — 2026-12-14

- `frontend/src/TreasuryPages.jsx`: las reversiones de movimientos manuales de caja y de transferencias permiten reconsultar sesiones abiertas tras un error temporal. Se limpian opciones anteriores al reintentar y hay guardas explícitas para estados de carga/error. La reversión de transferencia exige seleccionar una sesión en cada caja original; los movimientos bancarios que no usan caja no dependen de sesiones.
- `frontend/e2e/auth-company-dashboard.spec.js`: dos E2E simulan error inicial, verifican alerta y bloqueo del envío, y confirman recuperación. La prueba de transferencia además selecciona ambas sesiones y comprueba el envío de sus IDs.
- Verificación final conjunta del frontend: Playwright **159 aprobadas / 3 integraciones reales optativas omitidas**; pruebas unitarias **25/25**; ESLint y build Vite aprobados. E2E dirigidas de estas reversiones **2/2** y las coberturas de cobros/pagos también pasaron dentro de la suite. Sin cambios PHP/backend, migraciones, MariaDB ni dependencias. Pint no aplica. `git diff --check` y escaneo de espacios finales aprobados.
- Estimación funcional permanece ERP **67%** / MVP navegable **95%**; no equivale a certificación productiva. Próxima revisión: continuar priorizando errores de consultas previas a escrituras financieras o de inventario.

## Reintento de carga para recepción y despacho — 2026-12-14

- `frontend/src/App.jsx`: el modal de recepción/despacho distingue el error al cargar sus dependencias del error al enviar. Si falla la carga conjunta de documento y almacenes, deja de mostrar un spinner indefinido, oculta el formulario y permite reintentar. Al reintentar limpia cualquier dato parcial y consulta de nuevo ambas fuentes; el backend conserva la validación definitiva de cantidades, almacén y stock.
- `frontend/e2e/auth-company-dashboard.spec.js`: prueba con 503 de almacenes, sin formulario ni `POST`, reintento, carga del almacén y envío válido con cantidades y costo seleccionados.
- Verificación: E2E dirigida **1/1**; suite Playwright **160 aprobadas / 3 integraciones Laravel/MariaDB optativas omitidas**; unitarias frontend **25/25**; ESLint y build Vite aprobados. Sin cambios backend/PHP, migraciones, MariaDB ni dependencias. Pint no aplica. `git diff --check` y escaneo de espacios finales aprobados.
- Estimación funcional se mantiene ERP **67%** / MVP navegable **95%**; no certifica producción. Próxima revisión: inspeccionar otras operaciones de inventario que dependan de datos iniciales y puedan quedar bloqueadas o incompletas ante fallos de red.

## Carga recuperable del cumplimiento de servicios — 2026-12-14

- `frontend/src/App.jsx`: el diálogo de cumplimiento separa errores de lectura de pedido/entregas de errores de envío. Ante un fallo deja de presentar el estado vacío como si el pedido no tuviera servicios, bloquea el formulario y ofrece recargar las dos consultas. Después de un registro exitoso también descarta el pedido/historial anterior hasta que el refresco finalice, evitando operar sobre cantidades ya atendidas si falla la actualización.
- `frontend/e2e/auth-company-dashboard.spec.js`: E2E simula 503 del historial, comprueba que no se muestran cantidades ni formulario y que no se registra nada; tras reintentar registra el cumplimiento, simula error en la lectura posterior y comprueba que el pedido obsoleto permanece oculto hasta recuperar el estado actualizado, sin repetir el POST.
- Verificación frontend conjunta más reciente: Playwright **161 aprobadas / 3 integraciones Laravel/MariaDB optativas omitidas**; unitarias **25/25**; ESLint y build Vite aprobados. E2E dirigida de cumplimiento **1/1** y recepción **1/1**. Sin cambios backend/PHP, migraciones, MariaDB o dependencias. Pint no aplica. `git diff --check` y escaneo de espacios finales aprobados.
- Estimaciones funcionales permanecen ERP **67%** / MVP navegable **95%**; no son preparación productiva. Próxima revisión: seguir examinando operaciones de inventario y comerciales que usen lecturas iniciales para calcular cantidades disponibles.

## Carga segura de facturas de proveedor — 2026-12-14

- `frontend/src/FacturasProveedorPage.jsx`: cada apertura de alta/edición invalida el snapshot anterior. El formulario solo aparece tras cargar órdenes recibidas y parciales y, al editar, también el borrador y su orden. Si falla una lectura, las órdenes/líneas anteriores se descartan, el envío queda bloqueado y se ofrece reintentar; al recuperar una factura nueva no se conserva una orden seleccionada previamente.
- `frontend/e2e/auth-company-dashboard.spec.js`: nueva E2E selecciona una orden, cierra el formulario, simula una falla al volver a abrirlo, verifica que no se muestren órdenes/líneas ni se envíe `POST`, y confirma que el reintento inicia un formulario vacío.
- Verificación actual: E2E dirigida **1/1**; Playwright completa **162 aprobadas / 3 integraciones reales optativas omitidas**; pruebas unitarias frontend **25/25**; ESLint y build Vite aprobados. Sin cambios backend/PHP, migraciones, esquema, dependencias ni operaciones MariaDB; Pint no aplica. `git diff --check` y escaneo explícito de los archivos locales sin seguimiento pendientes al cierre.
- Estimación funcional: ERP **67%** / MVP navegable **95%**, estimaciones de alcance funcional y no certificación para producción. Próxima tarea concreta: revisar el flujo de emisión de documentos financieros de venta para asegurar que pedidos, entregas y facturación anterior se carguen todos antes de permitir confirmar y que una falla invalide los snapshots previos.

## Carga segura para confirmar documentos financieros de venta — 2026-12-14

- `frontend/src/DocumentoFinancieroVentaPage.jsx`: abrir “Emitir documento” limpia inmediatamente el pedido y las cantidades pendientes anteriores. El formulario solo aparece cuando se cargaron correctamente todos los estados de pedidos facturables; si falla una lectura se ocultan las cantidades, no se permite confirmar y queda disponible el reintento. La selección de pedido todavía consulta pedido y documentos previos en paralelo para calcular el saldo pendiente de ayuda; el API valida de nuevo en la transacción.
- `frontend/e2e/auth-company-dashboard.spec.js`: E2E retiene una cantidad del pedido anterior, simula 503 al reabrir, comprueba que el formulario desaparece y no se envía el endpoint de confirmación; al reintentar verifica una pantalla vacía.
- Verificación después de esta etapa: E2E dirigida **1/1**; Playwright completa **163 aprobadas / 3 integraciones reales optativas omitidas**; unitarias frontend **25/25**, ESLint y build Vite aprobados. Sin modificaciones de backend, esquema, dependencias, migraciones o datos MariaDB. Pint no aplica. `git diff --check` y escaneo de espacios finales pendientes al cierre.
- Avance funcional estimado: ERP **67%** / MVP navegable **95%**, no disponibilidad productiva. Próxima revisión concreta: probar fallos de lectura del detalle y documentos previamente emitidos por pedido, para asegurar que una selección que falla no conserve un ID que impida reintentar ni habilite una confirmación parcial.

## Recuperación de la consulta de pedido antes de emitir CxC — 2026-12-14

- `frontend/src/DocumentoFinancieroVentaPage.jsx`: si falla el detalle de un pedido o la consulta de documentos financieros ya emitidos, conserva el ID elegido como referencia de reintento, descarta el pedido y las cantidades facturables y omite la acción de confirmar. El botón reconsulta en paralelo las dos fuentes; el servidor continúa siendo la autoridad sobre cantidades, empresa e idempotencia.
- `frontend/e2e/auth-company-dashboard.spec.js`: nueva E2E hace fallar la lectura de documentos anteriores; verifica cantidades ocultas, confirmación ausente y ningún `POST`; reintenta y comprueba que el detalle actual vuelve a aparecer.
- Verificación integral más reciente: Playwright **164 aprobadas / 3 integraciones reales optativas omitidas**; pruebas unitarias frontend **25/25**; ESLint y build Vite aprobados. E2E dirigida de reintento **1/1**. Sin cambios backend, migraciones, base de datos ni dependencias; Pint no aplica. `git diff --check` y escaneo de espacios finales verificados al cierre.
- Estimación funcional se mantiene ERP **67%** / MVP navegable **95%**, no certifica preparación productiva. Próxima tarea: continuar revisando estados de carga previos a confirmaciones comerciales, sin alterar el cálculo financiero protegido por el servidor.

## Reintento de detalle de orden para facturas CxP — 2026-12-14

- `frontend/src/FacturasProveedorPage.jsx`: si falla `GET` del detalle de la orden seleccionada, mantiene el identificador como referencia, pero las recepciones/líneas se quedan vacías y aparece un botón de reintento para repetir la consulta; guardar sigue rechazado mientras no exista orden cargada.
- `frontend/e2e/auth-company-dashboard.spec.js`: E2E simula 503 del detalle, verifica que no queden líneas ni se envíe factura, vuelve a consultar y confirma que se cargan de nuevo las recepciones.
- Verificación integral más reciente: Playwright **165 aprobadas / 3 integraciones reales optativas omitidas**; frontend unitarias **25/25**; ESLint y build Vite aprobados. E2E dirigida **1/1**. Sin cambios backend, migraciones, esquema, dependencias ni base MariaDB; Pint no aplica. `git diff --check` y escaneo de espacios finales pendientes al cierre.
- Estimación funcional: ERP **67%** / MVP navegable **95%**, no preparación productiva. Siguiente tarea concreta: continuar con fallos de lectura previos a operaciones comerciales o de tesorería y luego actualizar el diagnóstico de alcance del MVP.

## Verificación transversal de backend y dependencias — 2026-12-14

- Después de las mejoras de lectura previa en facturas, venta y CxP, se verificó `backend/phpunit.xml`: PHPUnit fija `DB_CONNECTION=sqlite` y `DB_DATABASE=:memory:`. La suite completa volvió a pasar con `D:\tools\php83\php.exe` (PHP 8.3.37): **366 pruebas / 4.501 aserciones**.
- Auditorías de solo lectura: Composer `audit --locked` sin avisos; `npm audit --audit-level=high` sin vulnerabilidades en `backend/package-lock.json` ni `frontend/package-lock.json`. La auditoría del bundle aprobó **13 archivos**, revisó 13 archivos de texto y confirmó 2 assets referenciados existentes.
- No se ejecutaron migraciones ni conexiones/escrituras MariaDB; no se modificaron lockfiles ni dependencias. Los únicos cambios siguen siendo componentes E2E y documentación local.

## Cortes de fecha local en reportes de CxP — 2026-12-14

- La integración real detectó que `reconocida_at` y `created_at` se guardan como UTC, mientras los periodos se expresan en la zona horaria de la empresa. El filtro por `DATE(timestamp)` omitía operaciones de la tarde local cuando ya era el día UTC siguiente.
- `AntiguedadSaldosService` usa límites UTC semiabiertos derivados de `empresa.zona_horaria` para reconocimiento de CxP y aplicaciones de pagos/notas de crédito. `ReportesService` aplica el mismo criterio al reporte de facturas confirmadas y presenta la fecha local del reconocimiento en JSON/CSV. `NotaVentaController` y `SesionCajaController` aplican el mismo límite para `emitida_at` y `abierta_at`.
- Prueba de regresión cubre Bogotá a las 19:30 locales / 00:30 UTC, inclusión de CxP, saldo tras aplicación y fecha local del reporte. La prueba CxC con empresa America/Lima se actualizó para representar que 00:00 UTC aún pertenece al día previo local.
- Verificación final: PHP 8.3.37, PHPUnit **368 pruebas / 4.526 aserciones**; pruebas dirigidas de filtros locales **2/2 / 24 aserciones**; E2E real Laravel + MariaDB 10.4.32 aislado **1/1**; Pint aprobado. Los fixtures de integración se conservaron. No se ejecutaron migraciones ni limpieza de datos.
- Avance estimado sin cambio: ERP **67%**, MVP navegable **95%**; son estimaciones de funcionalidades, no de preparación productiva. Próxima tarea: revisar la zona horaria aplicable al reporte global de auditoría de plataforma, cuyo `created_at` no tiene empresa asociada, y continuar con los módulos de preparación pendientes.

## Auditoría global de plataforma en UTC — 2026-12-14

- `backend/app/Http/Controllers/Api/PlataformaController.php`: el rango de auditoría usa fechas UTC con límites semiabiertos (`>= inicio`, `< día siguiente`) y no `whereDate`, coherente con que estos eventos no pertenecen a una empresa.
- `frontend/src/PlataformaApp.jsx`: los filtros y encabezados identifican UTC; las marcas se formatean explícitamente en UTC y muestran la zona. `frontend/e2e/plataforma-portal.spec.js` comprueba el instante ISO y la etiqueta visible.
- Verificación: PHP 8.3.37, PHPUnit completo **369 pruebas / 4.532 aserciones**; Playwright completo **165 aprobadas / 3 integraciones reales optativas omitidas**; E2E dirigida **1/1**; pruebas unitarias frontend **25/25**; ESLint y build Vite aprobados; Pint de backend aprobado; `git diff --check` y escaneo de espacios finales aprobados. La primera pasada completa detectó una expectativa E2E que asumía reloj de 24 horas; se corrigió para comprobar el instante `datetime` y la zona UTC, y la regresión completa posterior pasó.
- No hubo cambios de esquema, migraciones, dependencias ni datos MariaDB. Los tres E2E de integración real siguieron omitidos por configuración; esto no reemplaza los ensayos MariaDB/InnoDB ya registrados previamente.
- Avance funcional estimado sin cambio: ERP **67%**, MVP navegable **95%**; no representa preparación productiva. Próximo trabajo: continuar con pendientes de preparación y experiencia accesible, priorizando tareas verificables sin inventar políticas fiscales o comerciales.

## Preflight de calidad y estado local de migraciones — 2026-12-14

- `scripts/verificar-calidad.ps1` completó correctamente: Composer validate y requisitos PHP bloqueados; Pint; PHPUnit en SQLite en memoria (**369 pruebas / 4.532 aserciones**); frontend unitarias (**25/25**); Playwright (**165 aprobadas / 3 integraciones reales optativas omitidas**); ESLint; build Vite conservando el directorio; auditoría del bundle; `git diff --check` y staged check. También validó el lanzador local, el PHP oficial y exclusión de nombres de rutas sensibles sin leer archivos `.env`.
- Auditoría online actual de Composer y ambos lockfiles NPM: cero avisos/vulnerabilidades; no se instalaron ni actualizaron dependencias.
- Verificación Artisan de solo lectura: la conexión activa corresponde al esquema local `camdix_erp` en MariaDB 10.4.32; **53 migraciones Ran, 0 Pending**. No se requirió respaldo ni se aplicaron migraciones.
- Hallazgo operativo: `artisan db:show` imprime metadatos de conexión, incluido el identificador de cuenta. No mostró contraseña ni contenido de `.env`; se añadió una instrucción para filtrar u omitir esos campos en futuras verificaciones.
- Sin cambios de esquema, datos de negocio, dependencias ni migraciones. El porcentaje funcional sigue ERP **67%** / MVP navegable **95%**. Próximo trabajo: completar pendientes que no dependan de políticas comerciales o de revisión manual con tecnología asistiva; Catálogo SUNAT 03 requiere el artefacto oficial CPE vigente accesible.

## Reintento de acceso al artefacto CPE SUNAT vigente — 2026-12-14

- La página oficial “Guías y Manuales” enlaza reglas de validación CPE actualizadas al 25-11-2026 y un ZIP XSL actualizado al 17-11-2026. El acceso de investigación no pudo abrir XLSX/ZIP; una solicitud directa en memoria desde PowerShell con `User-Agent` y `Referer` también recibió HTTP 403. El ZIP no se guardó en el repositorio ni en disco.
- La guía UBL 2.1 indexada confirma documentación antigua del formato `unitCode`, pero no se usó para inferir la lista actual. Se conserva `codigo_sunat` opcional y validado por formato; no se afirma pertenencia completa ni cumplimiento fiscal.
- No hubo cambios de código, esquema, datos ni dependencias. Pendiente: recibir/obtener el artefacto vigente por un canal oficial que permita su verificación antes de añadir reglas de pertenencia al catálogo.

## Nombres accesibles en la seguridad de cuenta — 2026-12-14

- `frontend/e2e/user-sessions.spec.js` ahora usa el escáner compartido para la lista de sesiones, las confirmaciones de revocación/cierre, la cuenta sin empresa, el cambio de contraseña y la respuesta con error 422. El escáner encontró cero controles sin nombre en esos recorridos.
- Verificación: E2E dirigida **5/5**; suite Playwright completa **165 aprobadas / 3 integraciones reales optativas omitidas**; unitarias frontend **25/25**; ESLint y build Vite aprobados. No hubo cambios PHP, migraciones, base de datos ni dependencias.
- `AGENTS.md` documenta esta cobertura. `OPERACION_DESPLIEGUE.md` incorpora un procedimiento reproducible para la revisión manual con teclado y lector de pantalla, todavía pendiente de ejecución por una persona en el entorno objetivo. La automatización no se presenta como conformidad WCAG.
- Cobertura funcional estimada sin cambio: ERP **67%** / MVP navegable **95%**. Próximo trabajo: mantener el desarrollo en áreas con reglas aprobadas; no inventar políticas de liquidación, aprobación o suscripción.

## Contraste en sesiones y seguridad de cuenta — 2026-12-14

- Se consolidó `escanearContrasteVisible` en `frontend/e2e/accesibilidad.js` y lo reutilizan los recorridos empresarial, SaaS y de sesiones. `frontend/e2e/user-sessions.spec.js` mide contraste en tabla de sesiones, confirmaciones, estado sin empresa, formulario de contraseña y validación 422.
- La medición detectó texto secundario 3.19:1, encabezados de tabla 2.71:1, una insignia de estado 4.17:1 y el enlace de retorno 3.72:1. Se oscurecieron los colores correspondientes en `user-sessions.css` y `user-password.css` para superar 4.5:1 en texto normal.
- Verificación después del ajuste: E2E dirigida **5/5**; suite Playwright **165 aprobadas / 3 integraciones reales optativas omitidas**; pruebas unitarias frontend **25/25**; ESLint y build Vite aprobados. La extracción del escáner no alteró los checks de contraste de portal/dashboard. `git diff --check` y escaneo final de espacios en blanco aprobados.
- No cambia la estimación funcional: ERP **67%** / MVP navegable **95%**. La revisión manual con lector de pantalla sigue pendiente; no se afirma conformidad WCAG.

## Foco por teclado en seguridad de cuenta — 2026-12-14

- Se amplió `frontend/e2e/user-sessions.spec.js` para comprobar que el diálogo de cierre recibe el foco, mantiene inerte la navegación de fondo, envuelve `Shift+Tab`, se cierra con `Escape`, restaura el foco al control que lo abrió y sigue permitiendo confirmar la acción.
- La E2E de seguridad de cuenta pasó **5/5** y la suite Playwright completa pasó **165 pruebas**, con **3 integraciones reales omitidas** por su requisito de entorno optativo. Unitarias frontend: **25/25**; ESLint y build Vite aprobados.
- No hubo cambios de backend, esquema, dependencias ni datos. `AGENTS.md` registra esta cobertura; `OPERACION_DESPLIEGUE.md` mantiene como pendiente la evaluación manual con teclado y lector de pantalla en el entorno objetivo.
- Estimación sin cambio: ERP **67%** / MVP navegable **95%**. Próximo trabajo: atender únicamente pendientes que no dependan de las políticas comerciales aún abiertas; conservar bloqueada la validación fiscal SUNAT hasta disponer del artefacto oficial vigente.

## Revisión de fuente oficial para Catálogo SUNAT 03 — 2026-12-15

- Se comprobó la página oficial CPE “Guías y Manuales”: anuncia XSL 2.1 actualizado al **17-11-2026** y reglas de validación al **25-11-2026**. La página oficial de orientación enlaza el PDF de detalle del Anexo 8, Catálogos 2, 3, 4 y 13: `https://contenido.app.sunat.gob.pe/insc/ComprobantesDePago%2BClectronicos/Detalle%2BCATALOGO%2B2%2C3%2C4%2B13.pdf`.
- El enlace al PDF no se pudo abrir con la herramienta web y una solicitud HTTP directa desde PowerShell no logró obtenerlo. No se guardó un artefacto parcial ni se incorporaron códigos desde guías antiguas; la validación fiscal de pertenencia permanece bloqueada.
- Verificación de solo lectura con PHP 8.3.37: MariaDB **10.4.32**, esquema local `camdix_erp`, **53 migraciones Ran y 0 Pending**. No se aplicaron migraciones ni se escribieron datos.
- No se modifica la estimación: ERP **67%** / MVP navegable **95%**. Siguiente acción fiscal: obtener el PDF/XSL vigente por un canal accesible, verificar su fecha y contenido contra CPE y registrar huella/versionado antes de ampliar la validación.

## Mensaje preciso en el aprovisionamiento de datos demo — 2026-12-15

- El modo `camdix:datos-demo --operaciones` ya creaba cobros, pagos y movimientos sintéticos de tesorería en una base demo aislada, pero su mensaje afirmaba que no se habían registrado pagos. Se corrigió el texto para distinguir los registros locales de demostración de pagos bancarios reales y documentos fiscales; el comportamiento del servicio no cambió.
- Se añadió una aserción de salida a `EscenariosComercialesDemostrativosServiceTest`. Prueba dirigida: **8/8 / 87 aserciones**. Suite completa en PHP 8.3.37: **369 pruebas / 4.533 aserciones**. Pint pasó para los archivos PHP modificados. La validación final de `git diff --check` y espacios finales se ejecutó después de actualizar la documentación.
- No se ejecutó el comando demo, no se crearon datos, no se accedió/escribió MariaDB y no se aplicaron migraciones. Avance estimado sin cambio: ERP **67%** / MVP navegable **95%**.

## Verificación integral actual del frontend — 2026-12-15

- En `frontend/`: `npm test` pasó **25/25**; `npm run lint` y `npm run build` terminaron correctamente.
- Playwright ejecutó 168 casos: **165 pasaron y 3 integraciones reales quedaron omitidas** porque requieren habilitación explícita y una base MariaDB de pruebas aislada. Los recorridos simulados cubrieron dashboard, reportes, permisos, cambio de empresa, tesorería, conciliación, pantallas móviles y accesibilidad automatizada.
- El build solo escribió `frontend/dist/`, excluido por `frontend/.gitignore`. No se activaron integraciones, no hubo escrituras MariaDB ni migraciones. La suite backend vigente permanece en **371 pruebas / 4.565 aserciones**; la ejecución completa incluye la corrección del límite inclusivo de fechas.
- La revisión manual con lector de pantalla sigue pendiente de una persona. Planes/suscripciones SaaS, reembolsos, aprobación financiera y consolidación de órdenes en facturas CxP siguen dependiendo de política comercial. Se conserva el avance estimado en ERP **67%** / MVP navegable **95%**, que mide cobertura funcional y no preparación productiva.
- Próxima tarea: continuar una revisión técnica de reportes/tesorería solo sobre contratos existentes, o retomar los bloqueos documentados cuando se disponga de la decisión o artefacto requerido; no agregar reglas financieras ni fiscales por suposición.

## Snapshots cambiarios en la exportación del libro — 2026-12-15

- `MovimientoTesoreriaController::exportar` ahora exporta referencia de la transferencia original, si la fila es transferencia o reversión, lado, moneda/importe destino, tasas, ratio de conversión y diferencia cambiaria. Los importes y tasas nuevas mantienen escala de 2 y 10 decimales respectivamente sin redondeo.
- El detalle se entrega solo cuando los permisos permiten consultar todos los orígenes involucrados, igual que en el listado JSON. El CSV identifica `moneda_base` usando la configuración real de la empresa; deja vacíos los datos de conversión de transferencias si falta permiso sobre cualquiera de sus orígenes. La prueba API cubre transferencia PEN/USD, reversión con tasa histórica, aislamiento de los datos entre orígenes y una persona con solo `caja.ver`; no se añadió esquema ni endpoint.
- PHP 8.3.37: prueba dirigida **1/1 / 24 aserciones**; `TesoreriaOperacionesApiTest` **27/27 / 600 aserciones**; suite completa **370/4.557**. Pint aprobado, `route:list` confirmó autenticación Sanctum seguida del contexto empresarial y `git diff --check` pasó. La prueba usa SQLite y no demuestra concurrencia MariaDB.
- Pendiente técnico contable: las diferencias cambiarias son informativas/operativas; no se contabilizan en un mayor general, que aún no existe. No se aplicaron migraciones ni se modificaron datos MariaDB.
- Avance funcional estimado sigue en ERP **67%** / MVP navegable **95%**. Siguiente paso: revisar brechas del libro/reportes únicamente contra contratos existentes y conservar las políticas comerciales abiertas como pendientes.

## Limite inclusivo de fechas en reportes — 2026-12-15

- La validación común y la exportación del libro de tesorería comparaban la diferencia entre `desde` y `hasta`, lo que permitía 367 fechas calendario bajo un límite declarado de 366. Ambas ahora cuentan los dos extremos como fechas calendario y calculan el límite usando UTC, para que la duración no dependa del horario de verano de la zona empresarial.
- `MovimientosTesoreriaPage` ahora aplica el mismo límite inclusivo del servidor y deshabilita la exportación para 367 días antes de enviar la descarga; la E2E comprueba rechazo en 367, habilitación en 366 y que no se emita una solicitud de exportación inválida.
- Pruebas de límite: reporte general **1/1 / 4 aserciones** y exportación de movimientos **1/1 / 17 aserciones**; `ReportesApiTest` **22/22 / 370 aserciones** y `TesoreriaOperacionesApiTest` **27/27 / 604 aserciones**. La prueba del calendario corre con `America/Los_Angeles` y un intervalo que atraviesa DST. Suite backend PHP 8.3.37: **371/4.565**; Pint pasó. Frontend: unitarias **25/25**, ESLint y build pasaron; Playwright **165 aprobadas / 3 integraciones MariaDB optativas omitidas**. El intervalo inclusivo de 366 días se acepta y el de 367 se rechaza, independientemente de DST.
- No se modificó esquema ni se ejecutaron migraciones o escrituras MariaDB. Avance estimado sigue en ERP **67%** / MVP navegable **95%**. Próxima tarea: continuar revisando filtros/exportaciones de reportes contra sus contratos y cobertura de permisos, sin introducir reglas contables pendientes.
## Permisos de exportación de saldos a favor — 2026-12-15

Se contrastó `/api/reportes/saldos-favor/exportar` con el contrato compartido por las exportaciones de reportes. El CSV requiere `reportes.exportar` y permiso de lectura de al menos una cartera; puede descargarse sin `reportes.ver`, mientras que la consulta JSON exige `reportes.ver`. La exportación sigue limitando filas a CxC/CxP autorizadas y aislando por `empresa_actual`. Se añadió una prueba que cubre exportación permitida sin lectura general, JSON denegado, falta de permiso de cartera y falta de permiso de exportación.

PHP 8.3.37: `ReportesApiTest` **23 pruebas / 376 aserciones**, suite completa **372 pruebas / 4,571 aserciones**, Pint aprobado. No se ejecutaron migraciones ni escrituras MariaDB. Se actualizaron `AGENTS.md` y este registro; avance estimado sigue en ERP **67%** y MVP navegable **95%**. Siguiente tarea: continuar revisando autorización, exportación y visibilidad de reportes contra sus contratos y pruebas, sin cambiar políticas financieras pendientes.

## Concurrencia real de egresos de caja — 2026-12-15

Se verificó el destino antes de la prueba con PHP 8.3.37: `camdix_erp_concurrency_test_20261207_102010`, MariaDB 10.4.32, 53 migraciones y 87 tablas InnoDB. Con `DB_DATABASE` sobrescrito solo en el proceso de prueba, `mariadb_concurrencia_tesoreria.php` lanzó dos procesos/conexiones independientes. Un egreso de PEN 80.00 se confirmó, el competidor fue rechazado por saldo y el saldo final quedó en PEN 20.00. Los fixtures únicos se conservaron; `camdix_erp` no recibió escrituras y no hubo migraciones ni limpiezas.

## Pantalla de reportes en modo solo exportación — 2026-12-15

El menú de Reportes aparece también a miembros con `reportes.exportar` y lectura de al menos un módulo compatible. Sin `reportes.ver`, la pantalla no consulta JSON ni presenta filas ni botón de actualización; ofrece únicamente CSV autorizados para ventas, documentos financieros de venta, servicios, compras, inventario y saldos a favor. Facturas de proveedor y notas de crédito conservan el requisito UI documentado de lectura de reportes. Los periodos solo aparecen cuando alguna descarga autorizada los utiliza.

Playwright validó descargas autorizadas, ausencia de llamadas JSON y botones ocultos para facturas/notas sin `reportes.ver`: E2E dirigida **1/1**; suite completa **166 aprobadas / 3 integraciones reales optativas omitidas** (169 casos; la versión ampliada del caso pasó de nuevo dirigida). Unitarias frontend **25/25**, ESLint y build aprobados. Backend vigente **372 pruebas / 4,571 aserciones**; MariaDB/InnoDB concurrente: un egreso PEN 80 aceptado, el competidor rechazado y saldo PEN 20. No hubo migraciones ni escrituras en `camdix_erp`; los fixtures del esquema de pruebas quedan retenidos.

Avance estimado: ERP **67%**, MVP navegable **95%**, métricas de cobertura funcional. Siguiente tarea: continuar cerrando integración UI/API y permisos de reportes, manteniendo decisiones de reembolsos, suscripciones y CPE sujetas a sus pendientes documentados.

## Recorridos completos de UI/API con MariaDB aislada — 2026-12-15

Se verificó con PHP 8.3.37 que `camdix_erp_concurrency_test_20261207_102010` responde como MariaDB 10.4.32 y tiene las 53 migraciones del backend en estado `Ran`. El servidor Laravel se inició con `DB_DATABASE` temporal para ese proceso; `camdix_erp` no fue objetivo. Sin ejecutar migraciones, Playwright real completó `laravel-integration.spec.js` **1/1** (1.9 min): registro, empresa, compras/recepción, devoluciones y reversión, factura proveedor/CxP, ventas/despacho, documento comercial/CxC, cobros/pagos, reportes y conciliación bancaria. También pasó `laravel-treasury-fx.spec.js` **1/1** (28.6 s), incluida una transferencia PEN/USD y su reversión. Los registros aleatorios se conservaron en el esquema aislado; no se limpió ni modificó `camdix_erp`.

Como verificación dirigida adicional, `ReportesApiTest` y `TesoreriaOperacionesApiTest` pasaron **50 pruebas / 980 aserciones** con PHP 8.3.37. Después se ejecutó la suite backend completa: **372 pruebas / 4,571 aserciones**, aprobadas. Frontend: **25/25** unitarias, ESLint y build Vite aprobados. `git diff --check` pasó. Las pruebas SQLite cubren contratos y rollback lógico; la operación concurrente real de egresos se comprobó por separado en MariaDB el mismo día. No se modificó código funcional en esta etapa. Avance estimado: ERP **67%**, MVP navegable **95%** (cobertura funcional, no preparación productiva). Próxima tarea: continuar el endurecimiento y la integración UI/API por brechas demostrables; siguen abiertos reembolsos, política de suscripciones SaaS, catálogo fiscal SUNAT 03 y revisión manual de accesibilidad.

## Exportaciones de reportes con permisos específicos — 2026-12-15

Se encontró que la API permitía exportar facturas de proveedor y notas de crédito con `reportes.exportar` más los permisos de módulo/cartera, pero la pantalla requería además `reportes.ver`. Se alineó la UI con la API: ahora muestra esos CSV al rol exportador autorizado, sin hacer consultas JSON ni renderizar filas si falta `reportes.ver`. Se mantienen los requisitos de ambos permisos específicos; sin cualquiera de ellos, API/UI deniegan la exportación.

Se añadieron pruebas Feature para demostrar CSV permitido y JSON denegado sin `reportes.ver`, más la E2E que descarga las ocho exportaciones autorizadas y verifica ausencia de consultas. Verificación: `ReportesApiTest` **23/383**, E2E dirigida **1/1** y suite Playwright **166 aprobadas / 3 integraciones optativas omitidas**; frontend **25/25**, ESLint/build, Pint y `git diff --check` aprobados; suite backend completa **372/4,578**. Sin migraciones ni escrituras de base de datos. La autorización final permanece en la API y el contexto sigue proveniendo de `empresa_actual`.

Avance estimado se mantiene ERP **67%** / MVP navegable **95%**, como cobertura funcional. Próxima tarea: seguir con una brecha independiente demostrable de UI/API; mantener pendientes las políticas de reembolsos y SaaS, la referencia oficial SUNAT 03 y la evaluación manual de accesibilidad.

## Arqueo y cierre de caja desde la UI real — 2026-12-15

`frontend/e2e/laravel-integration.spec.js` ahora crea la caja/medio y completa la apertura, cobro, dos pagos y cierre desde la interfaz. Con apertura de PEN 100, cobro 15 y pagos 5 y 7, la API calcula PEN 103 esperado; la UI declara PEN 102.50 y el servidor guarda diferencia de -0.50. La prueba comprueba el estado cerrado y que `/tesoreria/saldos` ya no presente la sesión cerrada como caja operativa. También verifica el foco inicial del diálogo, fondo inerte, contención de `Shift+Tab`, cierre con `Escape`, retorno del foco al disparador y que las respuestas de `/api/permisos/efectivos` sean HTTP 200.

El primer orden de la prueba cerraba la sesión antes de consultar saldos abiertos; como ese endpoint devuelve solo sesiones abiertas por contrato, el cierre quedó después de validar el saldo operativo. No requirió cambios de producción. Preflight con PHP 8.3.37: MariaDB 10.4.32, esquema aislado `camdix_erp_concurrency_test_20261207_102010`, **53 migraciones Ran / 0 Pending**. E2E Laravel/MariaDB real **1/1** (1.8 min), con todas las respuestas de permisos efectivos en 200. Una corrida previa imprimió un fatal de memoria en el servidor aunque Playwright terminó; una repetición instrumentada mantuvo el límite predeterminado de PHP (128M), no reprodujo el error y dejó el log limpio. No se modificó `php.ini`. `node --check` y ESLint aprobados. Sin migraciones; fixtures persistentes retenidos; `camdix_erp` no recibió escrituras. Avance estimado permanece ERP **67%** / MVP navegable **95%**.

## Importe esperado de caja visible antes del cierre — 2026-12-15

Se añadió a la API de sesiones abiertas `importe_esperado_cierre_actual`, calculado únicamente con movimientos de la empresa activa y aritmética decimal exacta (`BigDecimal`). La UI lo presenta en el listado y en el diálogo de arqueo como una estimación que puede cambiar; al cerrar, el backend vuelve a calcular el monto final dentro de la operación transaccional. La prueba API verifica tanto el cálculo de apertura/cobros como el aislamiento ante una segunda empresa. Playwright dirigido cubre el valor en el listado y en el diálogo real.

Cambios principales: `backend/app/Services/SesionCajaService.php`, `backend/app/Http/Controllers/Api/SesionCajaController.php`, `backend/tests/Feature/TesoreriaOperacionesApiTest.php`, `frontend/src/TreasuryPages.jsx`, `frontend/e2e/laravel-integration.spec.js` y su fixture de caja. Verificación con PHP 8.3.37: suite backend **373/4.588**, Pint aprobado; frontend **25/25**, ESLint y sintaxis E2E aprobados; E2E Laravel/MariaDB aislada **1/1** con 256 MB para el proceso PHP. Preflight: MariaDB 10.4.32, esquema de pruebas aislado con **53 Ran / 0 Pending**. No se ejecutaron migraciones ni se escribieron datos en `camdix_erp`; los datos de la base aislada se conservaron.

Riesgo pendiente: con el límite PHP predeterminado de **128 MB**, el servidor local agotó memoria en esta base demostrativa ampliada. Spatie carga la colección global de permisos con relaciones de roles; el esquema aislado tenía 84 permisos, 702 roles y 23.777 asignaciones de permisos a roles. El E2E completo pasó con un servidor PHP temporal de 256 MB; no se cambió `php.ini`. Revisar perfil y estrategia de caché de autorización bajo volumen, y documentar el límite recomendado del entorno antes de despliegue.

Avance estimado sin cambio: ERP **67%**, MVP navegable **95%** (cobertura funcional, no preparación productiva). Siguiente tarea: completar perfil de memoria de autorización y continuar revisión de contratos de tesorería y reportes; mantener bloqueada la validación fiscal que depende del artefacto SUNAT vigente.
## Caché de autorización Teams acotada por empresa — 2026-12-15

La caché global predeterminada de Spatie agotaba 128 MB con el esquema de pruebas ampliado. Se añadió `App\Support\PermisosPorEmpresaRegistrar`, que precarga permisos globales con roles globales y de un solo equipo, usa claves de caché por empresa y limpia su colección en memoria al cambiar de equipo. La invalidación de paquete rota una generación compartida para que cambios de permisos/roles no dejen entradas vigentes en otras empresas. No cambia esquema ni relaciones de autorización.

Evidencia en el esquema aislado MariaDB 10.4.32: 84 permisos, 710 roles y 24.050 asignaciones globales; la precarga sin contexto fallaba con memoria de 128 MB y requería hasta 155 MB. La empresa con más registros tiene 8 roles y 273 asignaciones; con caché fría y contexto de ese equipo, el pico de PHP CLI fue 44 MB. La E2E real de Laravel, onboarding, compras, ventas, tesorería y conciliación pasó **1/1** usando servidor PHP a **128 MB**; log con cero fatales/errores SQL y puerto cerrado al terminar. PHPUnit completo PHP 8.3.37: **374/4.592**; prueba Teams dirigida **6/49**; frontend **25/25**, ESLint y build Vite aprobados; Pint y `git diff --check` aprobados.

Las E2E solo escribieron datos nuevos en `camdix_erp_concurrency_test_20261207_102010`; se conservaron los fixtures. Preflight confirmó MariaDB 10.4.32 y **53 Ran / 0 Pending**. No hubo migraciones ni escrituras en `camdix_erp`. La medición demuestra el escenario actual, no un límite máximo de crecimiento por empresa; mantener monitoreo y ensayos con el mayor tenant previsto antes de producción.

Avance estimado: ERP **67%**, MVP navegable **95%**. Siguiente: continuar pruebas integrales/autorización bajo contexto y revisar los pendientes comerciales, fiscales y de accesibilidad documentados.
## Regresión de interfaz completa tras particionar la caché Teams — 2026-12-15

Playwright ejecutó los **169 casos**: **166 pasaron y 3 integraciones reales opcionales se omitieron** porque requieren activación y conexión MariaDB explícitas. La integración real se corrió por separado contra el esquema aislado y pasó con PHP a 128 MB. Junto con PHPUnit **374/4.592**, frontend **25/25**, ESLint, Vite build, Pint y los controles de whitespace, la etapa de caché multiempresa queda verificada para el estado actual.

El árbol Git conserva cambios locales anteriores y archivos sin seguimiento; no se preparó ningún archivo, no se hizo commit/push ni se ejecutó limpieza. No hubo migraciones y `camdix_erp` no recibió escrituras.
## Reejecución de la compuerta integral — 2026-12-15

Se ejecutó `scripts/verificar-calidad.ps1` con salida correcta. Preflight usó PHP 8.3.37 de `D:\tools\php83\php.exe`, Composer 2.8.12, Node 24.16.0 y npm 11.13.0; verificó que los archivos `.env` estén excluidos y que `.env.example` siga permitido. Composer validate/plataforma y Pint pasaron; PHPUnit completo sobre SQLite en memoria terminó sin fallos (estado de la suite: **374 pruebas / 4.592 aserciones**). Frontend: **25/25** unitarias, Playwright **166 aprobadas / 3 integraciones reales optativas omitidas** (169 casos), ESLint, build de Vite y auditoría del bundle (22 archivos revisados, 2 assets existentes) pasaron. También pasaron `git diff --check` y el chequeo del staging.

La compuerta desactivó expresamente las integraciones reales optativas y no conectó ni escribió en MariaDB; tampoco ejecutó migraciones. No cambió código funcional. Se conservan los cambios locales del repositorio: rama `main`, **219 entradas de estado Git y cero archivos preparados**. Avance funcional se mantiene en ERP **67%** / MVP navegable **95%**; no mide preparación para producción. Siguiente foco: continuar por brechas técnicas no sujetas a política comercial, manteniendo pendiente el artefacto SUNAT vigente y la evaluación manual de accesibilidad.
## Concurrencia real de liquidaciones en MariaDB/InnoDB — 2026-12-15

Se volvió a ejecutar backend/tests/Support/mariadb_concurrencia_liquidaciones.php --run con PHP 8.3.37. Antes de la prueba, artisan migrate:status en el destino aislado mostró **53 migraciones Ran**; el arnés verificó MariaDB 10.4.32, el nombre de esquema dedicado camdix_erp_concurrency_test_20261207_102010, tablas requeridas e InnoDB. El respaldo lógico documentado del esquema aislado existe. Todas las variables de selección de destino se fijaron solo en el proceso PowerShell y se restauraron al terminar.

Tres carreras reales usaron seis conexiones PHP/MariaDB independientes: dos cobros aplicados a la misma cuota CxC, dos pagos a la misma cuota CxP y dos solicitudes del mismo pago distribuidas en dos facturas proveedor. En cada carrera se confirmó una operación y la competidora se rechazó por saldo concurrentemente consumido. Saldos finales: cuota CxC PEN 30.00, cuota CxP PEN 30.00 y pago multi factura PEN 20.00. Resultado del arnés: código 0. Los fixtures nuevos se conservaron en el esquema aislado; no se borraron registros, no se ejecutaron migraciones y la base principal camdix_erp no fue el destino.

La prueba aporta evidencia InnoDB para las liquidaciones y aplicaciones concurrentes; no sustituye pruebas de carga con volumen productivo. Avance funcional permanece ERP **67%** / MVP navegable **95%**.
## Auditoría en línea de dependencias — 2026-12-15

Se ejecutó scripts/auditar-dependencias.ps1: Composer audit con el PHP oficial 8.3.37 y los lockfiles npm de backend y frontend. Resultado: Composer sin avisos de vulnerabilidad y NPM con cero vulnerabilidades en cada lockfile. El control terminó con código 0; no instaló ni actualizó dependencias y no modificó manifests o lockfiles. Repetir la auditoría al preparar cada despliegue porque las bases de avisos cambian.
## Revisión de acceso al material CPE oficial — 2026-12-15

Se volvió a consultar la página oficial [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), que anuncia Reglas de Validación CPE al 25/11/2026 y XSL UBL 2.1 al 17/11/2026. Los enlaces directos a AjustesValidacionesCPEv20261125.xlsx y XSL Actualizado al 17112026_2.zip respondieron HTTP 403 tanto desde la navegación web como desde GET con cabeceras de navegador; no se guardó ni se recibió el artefacto. La guía UBL disponible es antigua y no basta para certificar el catálogo aplicable en la validación vigente. Se mantiene la validación estructural de 1–3 caracteres y la advertencia de que la pertenencia a Catálogo 03 no está comprobada; no se importaron listas de terceros.
## Idempotencia de reversiones de tesoreria — 2026-12-15

Se corrigieron las reversiones de cobros, pagos, movimientos manuales y transferencias para buscar la clave de idempotencia dentro de la empresa bloqueada antes de insertar. Repetir la misma solicitud sobre el mismo origen sigue devolviendo el registro previo; reutilizar la clave en otro documento u origen responde HTTP 409, sin exponer errores SQL ni crear otro movimiento compensatorio. La comprobacion queda dentro de la transaccion que bloquea la empresa.

Cobertura nueva: 2 pruebas Feature / 36 aserciones para los cuatro tipos de origen. Verificacion: suite completa PHP 8.3.37, **376 pruebas / 4.628 aserciones**; Pint aprobado. No se ejecutaron migraciones ni hubo escrituras MariaDB. El proximo trabajo prioriza los desajustes UI/API observados: rango maximo de 366 dias en reportes y visibilidad de medios de pago con permiso exclusivo `bancos.ver`; despues, completar el CRUD de sucursales en la interfaz.
## Coherencia UI/API de reportes y medios de pago — 2026-12-15

Los periodos de Reportes y Programacion de vencimientos ahora se validan como fechas de calendario inclusivas: se aceptan 366 dias y se bloquean consultas y exportaciones a partir de 367. El catalogo Medios de pago aparece para usuarios con `bancos.ver` aunque no tengan `caja.ver`, manteniendo sus acciones de escritura sujetas a `caja.configurar`.

Verificacion: prueba de fecha dirigida con 366/367, Playwright dirigido **2/2**, Playwright completo **168 aprobadas / 3 integraciones MariaDB optativas omitidas**, frontend unitarias **26/26**, ESLint y build Vite aprobados. El backend permanece en **376 pruebas / 4.628 aserciones**. Sin migraciones ni escrituras MariaDB.

Siguiente foco concreto: implementar la pantalla CRUD de sucursales conectada al API existente, probar permisos/aislamiento en E2E y revisar el indicador estatico de conectividad. Luego continuar con los snapshots inmutables de identidad/unidad en documentos comerciales para preparacion CPE; la membresia del Catálogo SUNAT 03 sigue bloqueada por falta del archivo oficial verificable.

## CRUD empresarial de sucursales y permisos de API — 2026-12-15

La interfaz ahora lista, crea, edita y elimina logicamente sucursales de la empresa activa, usando el endpoint existente y campos reales del esquema. Las solicitudes no envian `empresa_id`; la unica sucursal principal se sigue garantizando en el backend. El controlador ahora autoriza cada operacion con `sucursales.ver/crear/editar/eliminar`, y esos permisos quedaron en el catalogo y en los roles iniciales: gerente puede consultar/crear/editar, supervisor y consulta pueden leer, administrador tiene las capacidades empresariales completas y eliminar no se concede por defecto a roles delegados.

Archivos principales: `backend/app/Http/Controllers/Api/SucursalController.php`, `backend/app/Support/CatalogoPermisos.php`, `backend/tests/Feature/SucursalApiTest.php`, `frontend/src/App.jsx`, `frontend/e2e/auth-company-dashboard.spec.js`. No se crearon migraciones. La provision de permisos nuevos para empresas existentes es explicita mediante `camdix:aprovisionar-roles-iniciales {empresa_id}` y requiere administrador valido; los roles existentes de gerente/supervisor no se sobrescriben.

Verificacion: `SucursalApiTest` 11/11 con 81 aserciones; `CatalogoRolesTest` 8/8 con 74 aserciones; Playwright dirigido 2/2; suite completa backend 377/377 con 4.638 aserciones; suite E2E completa 170 aprobadas y 3 integraciones MariaDB optativas omitidas; unitarias frontend 26/26; ESLint, build Vite, Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni se escribio en MariaDB.

Estimacion referencial actualizada: ERP 68%, MVP navegable 96%. Representa cobertura de modulos y flujos previstos, no una medida de pruebas aprobadas ni preparacion para produccion.

Siguiente tarea concreta: revisar los snapshots comerciales inmutables de identidad y unidad en documentos financieros y de proveedor, sin afirmar cumplimiento CPE; mantener deshabilitada la emisión fiscal hasta disponer de artefactos oficiales verificables.

## Indicador de conectividad real de la API — 2026-12-15

El pie de la aplicación ahora comprueba `GET /api/auth/me` durante la sesión, muestra estados accesibles de verificación, conexión y desconexión, permite reintentar y verifica de nuevo al volver a la pestaña. La respuesta solo actualiza el estado si corresponde al token/sesión que inició la consulta; el efecto limpia su temporizador y listener. Las respuestas 401 conservan el flujo de cierre de sesión existente. Se añadió E2E simulando un 503 y la recuperación.

Archivos principales: `frontend/src/App.jsx`, `frontend/src/styles.css`, `frontend/e2e/auth-company-dashboard.spec.js`, `AGENTS.md`, `PROGRESO.md` y `PLAN_DESARROLLO.md`. Verificación: E2E dirigido 1/1; Playwright completo **171 aprobadas / 3 integraciones opcionales omitidas**; frontend unitarias 26/26; ESLint y build Vite aprobados; `git diff --check` y escaneo de espacios finales aprobados. No se ejecutaron migraciones ni hubo escrituras MariaDB.

Avance referencial: ERP **68%**, MVP navegable **96%**; mide alcance funcional aproximado, no preparación de producción. Siguiente tarea: auditar y cubrir mediante pruebas la inmutabilidad de los snapshots comerciales de identidad/unidad sin activar emisión fiscal.

## Snapshots históricos de identidad y unidad — 2026-12-15

Se añadió una migración aditiva para congelar la identidad del emisor y receptor al confirmar el documento financiero de venta, la identidad del proveedor al confirmar su factura y el código de unidad configurado desde cotización hasta el documento financiero. La preparación CPE ahora muestra exclusivamente snapshots del documento. Si los datos históricos no existen, conserva un bloqueo en vez de reconstruirlos desde fichas actuales. El catálogo SUNAT 03 y el mapeo de afectaciones siguen sin verificar, por lo que la emisión continúa deshabilitada.

Archivos principales: `backend/database/migrations/2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor.php`, modelos de cotización/pedido/documento financiero/factura de proveedor, `CotizacionVentaService`, `VentaService`, `DocumentoFinancieroVentaService`, `FacturaProveedorService`, `PreparacionElectronicaVentaService` y pruebas de cotizaciones/documentos financieros/facturas de proveedor. La migración se aplicó únicamente en SQLite en memoria durante PHPUnit y queda pendiente para MariaDB; no se ejecutó sobre `camdix_erp`.

Verificación: pruebas dirigidas **26/26** con 372 aserciones; suite completa con PHP 8.3.37 **377/377** con **4.651 aserciones**; Pint aprobado. Frontend de la etapa anterior: unitarias 26/26, ESLint/build aprobados, Playwright 171 aprobadas y 3 integraciones opcionales omitidas. MariaDB 10.4.32 en `camdix_erp` generó el SQL esperado con `migrate --pretend`; `migrate:status` confirma la migración como **Pending**. No se aplicó. Revisar respaldo y autorización local antes de ejecutarla.

Avance referencial: ERP **68%**, MVP navegable **96%**, estimaciones de alcance funcional, no preparación productiva. Siguiente tarea: después de verificar respaldo y contar con autorización local, aplicar la migración aditiva; continuar los pendientes fiscales solo con artefactos oficiales verificables, sin habilitar emisión real.

## Compuerta integral de calidad — 2026-12-15

Se reejecutó `scripts/verificar-calidad.ps1` con salida 0. Backend con PHP 8.3.37: **377/377 pruebas y 4.651 aserciones**. Playwright: **171 aprobadas y 3 integraciones MariaDB reales omitidas por configuración**; ESLint, build Vite y auditoría del bundle aprobados. También pasaron Pint, Composer validate/requisitos de plataforma y las comprobaciones de cambios Git del script.

Las integraciones reales y escrituras a MariaDB estuvieron desactivadas; no se ejecutaron migraciones. La migración de snapshots fiscales continúa `Pending` en `camdix_erp`, pendiente de un respaldo y ubicación protegidos verificados antes de su aplicación. El repositorio permanece en `main`, con 220 entradas de cambios locales/no seguimiento y cero archivos preparados; no se limpiaron ni publicaron cambios.

Avance referencial sin cambio: ERP **68%**, MVP navegable **96%**; porcentajes de cobertura funcional, no de preparación productiva. Siguiente tarea: continuar brechas verificables que no dependan de políticas comerciales, manteniendo bloqueada la aplicación local de la migración hasta satisfacer el procedimiento de respaldo.

## Preflight de migración fiscal y fuente CPE — 2026-12-15

Con PHP 8.3.37 se volvió a consultar `migrate:status` desde `backend/`: **53 Ran / 1 Pending**, la migración pendiente es `2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor`. El usuario confirmó `C:` y `D:` descifrados al 0%, con protección desactivada. No hay un destino cifrado verificado disponible; no se creó respaldo ni se aplicó DDL. La conexión no recibió escrituras.

`migrate --pretend --path=...` mostró 15 sentencias `ALTER TABLE ... ADD` nullable distribuidas en cinco tablas. Lecturas `db:table` confirmaron que los campos snapshot todavía no existen localmente; los flujos que escriben esos snapshots requieren aplicar la migración antes de usarse contra MariaDB. La verificación posterior dejó la migración `Pending`. La revisión de fuentes oficiales confirma que el Anexo V de SUNAT asigna el Catálogo 03 de CPE a UN/ECE Recommendation 20 Revision 4. La página CPE lista reglas al 25-11-2026 y XSL 2.1 al 17-11-2026, pero las descargas del XLS/XSL y el PDF oficial de detalle de catálogos no fueron accesibles el 15-12-2026. Se actualizaron AGENTS.md y PLAN_DESARROLLO.md para distinguir la referencia normativa conocida del artefacto vigente aún no verificado. No se habilitó validación fiscal.

El último control integral continúa aprobado: backend **377/377 / 4.651 aserciones**, Playwright **171 aprobadas / 3 integraciones reales omitidas**, lint, build, auditoría del bundle, Pint y verificaciones Git aprobados. Pendientes que requieren intervención externa: verificar la ubicación cifrada de respaldo para aplicar la migración; obtener el artefacto CPE oficial distribuido actualmente; realizar evaluación manual con tecnología asistiva y resolver políticas comerciales SaaS/financieras no definidas.

## Respaldo restaurable y migración de snapshots fiscales — 2026-12-16

Se verificó desde Artisan y con el cliente de XAMPP la conexión local a MariaDB 10.4.32, esquema `camdix_erp`, con PHP 8.3.37. La clasificación utilizó conteos agregados: 87 tablas InnoDB; `users`, `empresas`, terceros y documentos comerciales/financieros sin registros. Solo estaban pobladas `migrations` (53 filas) y `permissions` (43 filas); no se leyeron valores de `.env` ni datos de filas personales. Por cumplir la condición del usuario, se autorizó una copia local SQL sin cifrar en `D:\CAMDIX-ERP\backups`.

`C:\xampp\mysql\bin\mysqldump.exe` creó `camdix_erp_pre_migration_snapshots_fiscales_20261216_132434_745_478061cc.sql` (171.189 bytes, SHA-256 `A01F0BFDE9AB1F9864EA7173A0995FD16945497252C36A4000F264284BEA353F`). Se restauró sin error en el esquema aislado nuevo `camdix_restore_verify_20261216_1325_72b141`, verificado con 87 tablas, 53 filas de migraciones, 43 permisos y cero usuarios/empresas. Ese esquema se conserva; no se alteró ni eliminó ningún esquema existente.

Con `migrate:status` confirmado en 53 `Ran` y una `Pending`, se ejecutó exclusivamente `2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor` mediante `migrate --path`. Resultado: `Ran`, lote 37; estado final 54 `Ran` y 0 `Pending`. Se verificaron las 15 columnas nuevas, todas nullable, distribuidas en cotizaciones, pedidos, documentos financieros de venta y facturas de proveedor. No se ejecutaron comandos destructivos ni se modificaron archivos PHP o migraciones.

Calidad posterior: PHPUnit con PHP 8.3.37, **377/377 pruebas y 4.651 aserciones**; frontend `npm test`, **26/26**; Playwright, **171 aprobadas y 3 integraciones reales optativas omitidas**; ESLint, build Vite, Pint y `git diff --check` aprobados. `route:list --path=api` enumeró 226 rutas. Las pruebas de PHPUnit usaron SQLite en memoria; Playwright no inició Laravel/MariaDB para las tres integraciones optativas.

Se actualizó `AGENTS.md` con la excepción local condicionada a datos ficticios/no sensibles y restauración aislada, y `OPERACION_DESPLIEGUE.md` con la misma separación. Los controles de producción siguen exigiendo respaldo cifrado y autorización por entorno. Rama `main`, 220 entradas locales/no seguimiento preservadas, cero archivos preparados; no hubo commit ni push. Avance referencial sin cambio: ERP **68%**, MVP navegable **96%** (cobertura funcional aproximada, no preparación productiva).

Siguiente tarea: mantener deshabilitada la emisión fiscal hasta verificar el catálogo SUNAT 03 vigente y el mapeo tributario; después abordar revisión manual de accesibilidad y las políticas comerciales abiertas de reembolsos, consolidación CxP y suscripciones SaaS. No reparar automáticamente empresas sin administrador válido.

## Reintento de descarga de artefactos oficiales CPE — 2026-12-16

La página oficial de Guías y Manuales CPE sigue listando reglas de validación actualizadas al 25-11-2026 y XSL 2.1 al 17-11-2026. Los enlaces oficiales al XLSX de reglas y al ZIP XSL devolvieron HTTP 403 en una consulta HEAD directa desde PowerShell; el lector web tampoco pudo acceder al contenido de esos adjuntos. No se descargaron ni incorporaron fuentes de terceros como sustituto. La membresía vigente del Catálogo 03 y la validación fiscal permanecen sin verificar; no habilitar emisión electrónica.

## Actualización dirigida de seguridad Symfony — 2026-12-16

La auditoría Composer detectó avisos nuevos en seis componentes Symfony bloqueados en `7.4.26`, con severidades altas incluidas. La guía oficial de lanzamiento publicó `7.4.27` el mismo día con correcciones de seguridad para esas familias. Una resolución `--dry-run` confirmó exactamente seis actualizaciones, sin instalaciones ni eliminaciones; luego se actualizaron solo `symfony/error-handler`, `http-foundation`, `http-kernel`, `mailer`, `mime` y `routing` a `7.4.27`, con `--no-scripts`. No se cambiaron constraints de `composer.json` ni otros paquetes.

Después del parche: Composer audit, NPM audit de backend y frontend reportaron cero vulnerabilidades; `composer validate` y `check-platform-reqs` pasaron con PHP 8.3.37. PHPUnit completo con Symfony nuevo: **377/377 y 4.651 aserciones**. La verificación frontend de esta etapa sigue aprobada: `npm test` 26/26, ESLint, build y Playwright 171 aprobadas / 3 integraciones reales optativas omitidas. Pint y Git se verificaron otra vez después del parche. La integración Playwright contra Laravel/MariaDB no se ejecutó; sus tres casos son optativos y requieren un esquema fixture autorizado. No hubo commit ni push.

El parche corrige el estado de advisories de dependencias, no certifica preparación de producción. Se mantiene el porcentaje funcional ERP **68%** / MVP navegable **96%**. Próxima tarea: mantener deshabilitada la emisión fiscal hasta tener el artefacto oficial CPE verificable; los adjuntos SUNAT continúan con HTTP 403.

## Auditoría del procedimiento de recuperación administrativa — 2026-12-16

Se revisó `PROCEDIMIENTO_RECUPERACION_ADMINISTRADOR.md` contra `ProteccionAdministradorService`, el morph class de `User`, las tablas Teams y la membresía activa. El procedimiento contiene un diagnóstico SQL de solo lectura, cuenta usuarios distintos y exige empresa/rol/asignación/membresía válidos; separa el diagnóstico de toda escritura y describe aprobación dual, destino y respaldo verificados, ensayo aislado, bloqueo InnoDB, auditoría transaccional y comprobación posterior. `AGENTS.md` ya enlaza ese procedimiento y confirma que `paraEmpresaExistente()` rechaza empresas sin administrador válido.

No se ejecutó SQL de reparación ni se implementó un mecanismo automático. La recuperación administrativa sigue deliberadamente no disponible hasta que exista una operación independiente, autorizada y probada con MariaDB/InnoDB. Las pruebas SQLite no se consideran prueba de concurrencia. La tarea documental de revisión queda completada; siguen bloqueados el acceso oficial al Catálogo SUNAT 03 (HTTP 403), la evaluación manual de accesibilidad y las políticas comerciales que requieren decisión de negocio.

## Integración real y preflight local del MVP — 2026-12-16

Se verificaron las tres E2E reales con la API Laravel, el frontend React/Vite y MariaDB 10.4.32/InnoDB, usando exclusivamente el esquema aislado preexistente `camdix_erp_concurrency_test_20261207_102010`: `laravel-integration.spec.js`, `laravel-treasury-fx.spec.js` y `laravel-platform-integration.spec.js`, **3/3 aprobadas**. Antes se hizo un respaldo restaurable del esquema de prueba y se restauró en `camdix_restore_verify_e2e_20261216_1328_6f514d`; se aplicó únicamente la migración aditiva de snapshots fiscales al esquema de concurrencia. La base principal `camdix_erp` no recibió escrituras de E2E ni de concurrencia.

Pasaron ensayos InnoDB con procesos y conexiones independientes para inventario (una salida concurrente aceptada, la competidora rechazada y saldo coherente), tesorería (un egreso aceptado, el competidor rechazado y saldo coherente) y numeración de cotizaciones (dos números consecutivos únicos). Se añadió `backend/tests/Support/mariadb_concurrencia_numeracion_documentos.php`; conserva los fixtures sintéticos y exige el nombre/prefijo del esquema de pruebas.

Verificación de código: PHPUnit **377/377, 4.651 aserciones** con PHP 8.3.37; frontend unitarias **26/26**; Playwright de interfaz simulada **171 aprobadas / 3 integraciones optativas omitidas** (estas tres se ejecutaron aparte contra MariaDB real y pasaron); ESLint, Vite build, Pint del nuevo ensayo, `composer validate`, requisitos de plataforma y auditorías Composer/npm de backend y frontend pasaron. `iniciar-camdix.ps1 -CheckOnly` confirmó PHP 8.3.37, Node 24.16.0 y MariaDB XAMPP 10.4.32. El inicio completo también se comprobó: `/up` y React respondieron HTTP 200, y Ctrl+C liberó los puertos. No se ejecutaron migraciones en esta etapa.

La app navegable aún no representa el MVP completo: faltan los reembolsos parciales/totales como operación financiera independiente y el ciclo de planes/suscripciones SaaS aprobado; no hay un esquema demo autónomo listo con credenciales de acceso demostrativas. El catálogo/escenarios demo disponibles no sustituyen esa preparación integral. La revisión manual con lector de pantalla permanece pendiente. Mantener emisión fiscal real deshabilitada hasta verificar el artefacto SUNAT vigente y su mapeo.

Avance referencial: ERP **68%**; MVP navegable **96%** (cobertura aproximada de pantallas, no de todos los procesos acordados ni de preparación productiva). Siguiente tarea: implementar el ciclo de reembolsos financieros con límites idempotentes y movimientos reversibles por asiento compensatorio; luego planes/suscripciones y bloqueo de escritura vencida en backend/UI, y preparar un esquema demo aislado sin incluir credenciales ni datos de otras bases.

## Reembolsos financieros y verificación local del MVP — 2026-12-16

- Se añadió `2026_12_16_100000_create_reembolsos_financieros_table.php`, aplicada únicamente después de revisar el estado, confirmar que la base local contenía solo el catálogo global y migraciones (sin usuarios, empresas ni operaciones comerciales), crear un dump local autorizado y comprobar su restauración en un esquema distinto. La migración también se aplicó al esquema aislado E2E después de su propio respaldo/restauración. Ambas bases muestran la migración `Ran`; no quedan migraciones pendientes en la base local principal.
- API y UI permiten reembolsos parciales/totales de la porción no aplicada de cobros/pagos, con idempotencia, bloqueo transaccional del origen, moneda/tipo de cambio histórico y movimiento de tesorería compensatorio. La prueba con dos conexiones MariaDB/InnoDB aceptó un reembolso de 25.00 y rechazó el concurrente que excedía el origen de 40.00. No se alteran existencias. Aún no se puede reembolsar la porción ya aplicada a una cuota: falta revertir de forma explícita esas aplicaciones y reflejar la obligación abierta, sin cambiar estados contables silenciosamente.
- PHPUnit PHP 8.3.37: **381 pruebas, 4.737 aserciones**; Pint aprobado para los PHP modificados. Frontend: **26/26** unitarias, ESLint y Vite build aprobados; Playwright: **172 aprobadas / 3 integraciones optativas omitidas** en la suite estándar. E2E reales: las pruebas Laravel/MariaDB de integración comercial y tipo de cambio pasaron **2/2** en esta verificación; la integración real del portal requiere credenciales de operador de prueba ausentes en el entorno actual. El portal real había pasado en la corrida integral anterior registrada arriba. E2E UI de reembolso está incluida y pasó.
- Continúan comprobadas las pruebas InnoDB previas de concurrencia para inventario, tesorería y numeración de documentos; la nueva prueba cubre la concurrencia de reembolsos. El preflight `iniciar-camdix.ps1 -CheckOnly` confirmó PHP 8.3.37, Node 24.16.0 y MariaDB 10.4.32. Direcciones locales: React/Vite `http://127.0.0.1:5173`; Laravel/API `http://127.0.0.1:8000` (`/up` para salud).
- `git diff --check` pasó. No se prepararon archivos; los respaldos están fuera del repositorio en `D:\CAMDIX-ERP\backups`. No se leyeron `.env`, no se hicieron commits ni push.

Pendientes esenciales para cerrar el MVP: aplicar reembolsos a importes ya distribuidos entre cuotas mediante una reversión contable explícita; implementar planes/suscripciones SaaS con prueba configurable, renovación manual y bloqueo real de escrituras vencidas; publicar una instancia demo separada con datos ficticios y acceso de demostración seguro; revisión manual de accesibilidad; obtener el artefacto oficial SUNAT vigente antes de habilitar emisión fiscal. El producto no está terminado ni en 100%. La suite Playwright simulada y los E2E reales cubren recorridos concretos, no todos los flujos posibles en el entorno destino.

Avance estimado sin cambio: ERP **68%**, MVP navegable **96%**. Siguiente etapa concreta: implementar el ciclo de suscripción SaaS y sus restricciones backend/UI; después completar el ajuste financiero para reembolsar pagos ya aplicados y preparar la instancia demo aislada.

## Suscripciones SaaS e integración final del MVP local — 2026-12-16

- Se añadió la migración `2026_12_16_120000_create_saas_subscription_tables.php`; crea configuración de prueba, catálogo Básico/Profesional/Empresarial, historial de suscripciones y auditoría. Se aplicó únicamente en `camdix_erp` local y en el esquema MariaDB E2E aislado. Estado principal: **56 Ran / 0 Pending**; E2E: **56 Ran / 0 Pending**. Todas las tablas SaaS son InnoDB y las claves foráneas de planes, empresas y operadores están restringidas para conservar historial.
- Antes de migrar E2E se verificó MariaDB 10.4.32, conteos agregados de fixtures, se creó un dump de **2.015.817 bytes** y se restauró en un esquema verificador nuevo; los conteos de empresas/usuarios/tokens/roles/migraciones coincidieron. Dump fuera del repositorio: `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_saas_e2e_20261216_160505_b3cbc1ce.sql`, SHA-256 `520A28778592069092F71C646A809D367A45ED452CBEB6F6721570573F5119A9`.
- Se implementaron prueba inicial configurable (15 días), consulta de estado, modo de lectura ante vencimiento o ausencia de suscripción y rechazo backend de escrituras; activación/renovación manual con snapshots, idempotencia y auditoría. El portal ahora permite buscar empresas fuera de la primera página, configurar periodos, nombres/precios/límites y activar/renovar; no procesa pagos.
- Los tres E2E principales React/Laravel/MariaDB/InnoDB pasaron en serie (**3/3**). Se amplió el E2E real de plataforma para búsqueda y activación de suscripción; pasó **1/1**. El Playwright estándar pasó **174 pruebas** y omitió sus tres integraciones optativas, que se ejecutaron aparte. Un intento paralelo produjo un fallo intermitente de navegación; la repetición serial pasó.
- Con conexiones MariaDB/InnoDB independientes pasaron de nuevo concurrencia de inventario (una salida aceptada, rival rechazada), tesorería (un egreso aceptado, rival rechazado) y numeración de cotización (dos consecutivos distintos). Las fixtures se conservaron.
- Verificación final: PHPUnit con PHP 8.3.37 **386 pruebas / 4.804 aserciones**; frontend **26/26**; Playwright **174/177** en la suite normal (3 optativas omitidas); ESLint, build, Pint, auditoría Composer/npm (**cero advisories**), auditoría del bundle y `git diff --check` aprobados. `iniciar-camdix.ps1 -CheckOnly` confirmó PHP 8.3.37, Node 24.16.0, MariaDB/XAMPP 10.4.32 y `camdix_erp`.
- El inicio completo de `iniciar-camdix.ps1` levantó Laravel, React/Vite y la cola; `/up` de Laravel y la raíz React respondieron HTTP 200. Se detuvo con `Ctrl+C` y los puertos 8000, 5173 y 5174 quedaron cerrados.
- La base principal no recibió fixtures E2E ni de concurrencia. No se versionaron credenciales ni dumps; `.env` está excluido y `frontend/test-results/` permanece ignorado. No se hizo commit ni push.
- Durante la verificación de restauración quedó un esquema vacío llamado `$restoredatabase` (0 tablas) por una asignación de nombre mal citada; no contiene datos y no se eliminó por la restricción de no ejecutar operaciones destructivas. Requiere retirada manual autorizada si se desea limpiar ese nombre.

Pendientes que impiden declarar el MVP cerrado: reembolso de importes ya aplicados a cuotas (actualmente solo se reembolsa saldo no aplicado); enforcement operativo de límites de plan; preparación de instancia demo integral con flujo de acceso que no requiera compartir credenciales; revisión manual NVDA/lector de pantalla; y validación de artefactos/reglas oficiales SUNAT antes de emisión fiscal. El manejo de empresas sin administrador y sin suscripción sigue siendo manual, explícito y fail-closed. No se desplegó a producción.

Se mantiene ERP **68%** / MVP navegable **96%**: estimaciones de cobertura funcional, no de cumplimiento total ni de preparación productiva.

## Cierre técnico local del MVP — 2026-12-16

Se completó la reversión trazable de importes aplicados al reembolsar cobros/pagos. La migración aditiva `2026_12_16_130000_create_reversiones_aplicaciones_financieras_table.php` prepara las tablas de reversión por aplicación; el reembolso consume primero saldo no aplicado y después revierte aplicaciones, reabre cuotas y deja intactos los registros originales. El portal permite registrar reembolsos parciales y muestra la cuota reabierta. La suma reembolsada se serializa con bloqueos InnoDB e idempotencia.

Se verificaron límites SaaS desde el backend para usuarios/membresías, sucursales, almacenes, productos, documentos mensuales y módulos. Los límites siguen siendo configurables por plan y snapshot; una reducción conserva registros y bloquea nuevas altas/documentos que superen el tope. Una prueba de administración detectó que los límites vacíos se serializaban como `[]` y no se podían editar. Se corrigió la API para conservar `{}` y aceptar ese objeto vacío; la prueba de SaaS y la E2E real de plataforma pasan.

La demo independiente está preparada en `camdix_erp_demo_20261216_d4388109`, con empresa peruana sintética, usuarios/roles, catálogo, existencias, compra/venta, CxC/CxP, cobranza/pago, caja/banco, dashboard y suscripción activa. Las credenciales del administrador y del operador SaaS están en un archivo DPAPI fuera del repositorio bajo `%LOCALAPPDATA%\CAMDIX-ERP\demo`; ningún secreto se guardó en documentación. Las E2E reales crearon empresas de prueba sintéticas separadas en ese esquema y una se suspendió al probar el portal; no se limpiaron fixtures.

Verificación final:

- PHPUnit con PHP 8.3.37: **388 pruebas aprobadas, 4.852 aserciones**.
- Frontend unitarias: **26/26**; ESLint y Vite build aprobaron.
- Playwright completo: **175 aprobadas / 3 omitidas por configuración**. Las tres integraciones optativas (`laravel-integration`, `laravel-treasury-fx` y `laravel-platform-integration`) se ejecutaron aparte contra Laravel, React y MariaDB 10.4.32: **3/3 aprobadas**.
- MariaDB/InnoDB con conexiones independientes: concurrencia de inventario, tesorería, numeración de cotizaciones, reembolsos y límites SaaS aprobada. En reembolsos, un reembolso de 25.00 fue aceptado y el competidor rechazado, dejando el total bajo el cobro de 40.00. En el límite SaaS, una de dos altas simultáneas fue aceptada y la otra rechazada; la empresa vecina conservó su cupo y una suscripción vencida recibió HTTP 403 al intentar escribir.
- La prueba de límites SaaS se puede repetir solo sobre el esquema dedicado: `D:\tools\php83\php.exe backend\tests\Support\mariadb_concurrencia_limites_saas.php --preflight` y `--run`. Conserva fixtures sintéticos y no debe apuntarse a `camdix_erp` ni a la demo.
- `migrate:status`: **57 Ran / 0 Pending** en `camdix_erp`, la demo y el esquema de concurrencia; la migración de reversiones fue aplicada al esquema de concurrencia solo después de respaldo/restauración verificados. `iniciar-camdix.ps1 -CheckOnly` confirmó PHP 8.3.37, Node 24.16.0 y XAMPP MariaDB 10.4.32. `route:list --path=api -v`, Pint y `git diff --check` aprobaron.

Documentación creada: `MANUAL_USUARIO.md` y `GUIA_DEMO.md`; se actualizaron `AGENTS.md`, este progreso, `PLAN_DESARROLLO.md` y `OPERACION_DESPLIEGUE.md`. El trabajo quedó consolidado en commits locales agrupados por backend, frontend, operaciones, CI y documentación, y etiquetado como `v0.1.0-rc.1`. No se hizo push ni se ejecutaron comandos destructivos, y `.env` no fue modificado. La aceptación manual permanece pendiente.

La auditoría visual automatizada abarcó navegación, formularios, tablas, responsive, teclado, contraste, estados de error, impresión/exportación y plataforma mediante Playwright. Falta aceptación manual con NVDA u otro lector de pantalla. También faltan validación final del artefacto oficial SUNAT vigente y decisiones/controles de producción (TLS, secretos, monitorización, RPO/RTO y restauración cifrada). Emisión fiscal real sigue deshabilitada. El esquema literal vacío `$restoredatabase` y los esquemas de verificación se conservan.

Avance estimado: **ERP 70% / MVP navegable 98%**. Son estimaciones de cobertura de funciones y circuitos implementados, no aceptación manual ni preparación productiva. No se declara el 100%.

## Reservas explícitas de inventario y verificación InnoDB — 2026-12-17

Se implementaron reservas explícitas para pedidos aprobados/parcialmente despachados. Aprobar un pedido no reserva automáticamente. Las tablas nuevas `inventario_reservas` e `inventario_reserva_eventos` conservan el estado y el historial append-only. Los endpoints son `GET /api/ventas/{pedido}/reservas`, `POST /api/ventas/{pedido}/detalles/{detalle}/reservas` y `POST /api/ventas/{pedido}/reservas/{reserva}/liberar`, siempre bajo Sanctum, empresa activa y permisos específicos. La escritura usa bloqueo de empresa, transacción, controles de cantidad e idempotencia.

El stock reservado reduce disponibilidad, sin alterar el stock físico ni el kardex. El servicio central de inventario impide que salidas o traslados consuman stock comprometido por otro pedido. El despacho consume reservas de su misma línea/almacén; si ocurre en otro almacén libera el exceso sobre las cantidades aún pendientes; finalizar o anular un pedido libera el saldo restante. La interfaz del detalle de venta muestra disponibilidad real por línea/almacén y permite reservar/liberar con reintento idempotente. Las reservas de artículos con lotes, series o vencimientos fallan cerradas hasta poder asociar las cantidades retenidas a identidades físicas trazables.

Migraciones nuevas: `2026_12_17_090000_create_inventario_reservas_tables.php` y `2026_12_17_091000_grant_inventario_reservas_permissions.php`. Se verificaron datos agregados, motores, y versiones en MariaDB 10.4.32 antes de migrar. En cada uno de `camdix_erp`, `camdix_erp_demo_20261216_d4388109` y `camdix_erp_concurrency_test_20261207_102010` las únicas dos migraciones pendientes eran estas; se aplicaron exclusivamente con `--path`, tras generar/restaurar respaldos fuera del repo. Todas las bases reportan ahora **65 Ran / 0 Pending**. Los respaldos y clones de verificación se conservaron en `D:\CAMDIX-ERP\backups`; no se eliminaron esquemas ni datos. `camdix_erp` se confirmó sin filas empresariales antes del respaldo; la demo y el esquema de pruebas contienen solo fixtures ficticias documentadas.

Respaldos previos a migración:

- Principal: `camdix_erp_pre_reservas_diag_65b57dd25dbf490a9d3c6db947f30ded.sql`, SHA-256 `45882CD0223737C2B237872035EA95035A9D43638BF2D8298711580177822116`.
- Demo: `camdix_erp_demo_20261216_d4388109_pre_reservas_20261217_102734_d89c826a.sql`, SHA-256 `E7812DC58B2F9DA55BE80323284DCE1913FF7420E6E873C4651099D8ED61E087`.
- Concurrencia: `camdix_erp_concurrency_test_20261207_102010_pre_reservas_20261217_102734_91042540.sql`, SHA-256 `11BDB9B88063121619DC8EFE11C7C0621BB269CDEDF6C8BB695F1A1838EAC9BA`.

Verificación de esta etapa: PHP 8.3.37 y PHPUnit **413/413, 5.157 aserciones**; frontend unitarias **26/26**, ESLint y Vite build aprobados; Pint aprobó los PHP modificados. La E2E `laravel-reservas-integration.spec.js` pasó **1/1** recorriendo React, Laravel y MariaDB real; rechazar una salida de 8 contra 3 reservadas mantuvo 10 físicas. La prueba real con procesos/conexiones InnoDB independientes pasó ambas carreras: reserva 7 contra otra reserva 7 (solo una aceptada de 10) y reserva 7 contra salida física 7 (una aceptada, quedan 3 libres). SQLite no se considera evidencia de concurrencia.

Playwright normal serial: **180 aprobadas / 6 integraciones reales optativas omitidas / 1 fallo de teardown de navegador**. El caso `no conserva una orden anterior ni permite guardar una factura si falla la carga inicial` pasó **1/1** al repetirse aislado; el full run excedió 30 segundos al desmontar el contexto, así que no se declara E2E completa totalmente verde. `route:list` confirma que las nuevas rutas conservan el orden `auth:sanctum`, `empresa.contexto`, `suscripcion.escritura`, `suscripcion.limites`. Los tests reales dejan fixtures sintéticas persistentes en el esquema de concurrencia; no se limpió nada. No se leyó ni modificó `.env`.

Auditoría paralela del siguiente módulo: no existen todavía fórmulas, órdenes de producción ni libro contable. La fabricación debe apoyarse en `InventarioService` y sus bloqueos, reservas, FEFO/FIFO y promedio ponderado. La capitalización, WIP, asignación de costos indirectos y tratamiento contable de mermas requieren revisión contable especializada; no generar asientos ni modificar la valoración hasta validarla.

Siguiente tarea en curso: habilitar conteos físicos por lote y serie mediante snapshots completos, recuento independiente, aprobación segregada y conciliación transaccional de asignaciones trazables con saldo general y kardex; mantener fail-closed si las reservas vigentes harían negativo el stock disponible. Después continuar el plan maestro, empezando por las brechas restantes de almacenes/inventario y los bloqueos contables/fiscales documentados. Avance conservador: **ERP 72% / MVP navegable 98%** (cobertura aproximada; no aceptación manual ni preparación productiva).

## Reorganización de navegación del ERP — 2026-12-16

- Se reemplazó la lista plana por navegación modular con rutas hash anidadas para Inicio, Comercial, Compras, Almacenes, Tesorería, Maestros y Administración. Los grupos, subrutas, breadcrumbs y pestañas reutilizan los permisos y módulos del plan que entrega la aplicación; Contabilidad, Fabricación, fiscalidad y otras funciones aún no implementadas permanecen ocultas. El portal de plataforma solo se sirve desde `/plataforma` y sus subrutas.
- El menú de escritorio se puede colapsar; el menú móvil usa diálogo modal, cierre por fondo/Escape y devolución del foco. Se ajustaron el estado de suscripción fail-closed, la sincronización de ruta y la dependencia de `clearSession`; no se cambiaron backend, reglas comerciales ni esquema.
- E2E adaptadas sin reducir casos: `auth-company-dashboard.spec.js` pasó de 154 a 157 casos definidos. Playwright completo: **181 casos, 178 aprobados y 3 integraciones optativas omitidas**. Los tres E2E Laravel/React/MariaDB ya constan como pasados aparte en el cierre técnico de esta fecha. Prueba de navegación móvil dirigida: **13/13**.
- Verificación: PHP 8.3.37 PHPUnit **388/388 / 4.852 aserciones**; frontend **26/26**; ESLint, Vite build, Pint con PHP 8.3.37 y `git diff --check` aprobados. La primera corrida Playwright se interrumpió al cerrar el servidor Vite y produjo errores `ERR_CONNECTION_REFUSED`; se repitió la suite completa con Vite estable y terminó con 178/178 aprobadas entre los casos no optativos.
- Capturas Playwright visuales de la interfaz con datos de fixture: `D:\CAMDIX-ERP\capturas\camdix-navegacion-escritorio-fixture.png` y `D:\CAMDIX-ERP\capturas\camdix-navegacion-movil-fixture.png`. No prueban conexión real a MariaDB ni contienen datos de usuarios reales; se guardan fuera del repositorio.
- Pendientes: aceptación manual con NVDA/lector equivalente, verificación de artefactos oficiales SUNAT y controles de preparación productiva. No se ejecutaron migraciones ni se modificaron bases en esta etapa.
- Siguiente tarea: continuar el plan con las brechas operativas aún abiertas; no repetir los módulos ya cerrados. El porcentaje permanece **ERP 70% / MVP navegable 98%** y no expresa aceptación manual ni preparación para producción.

## Inventario: reservas y conteos físicos trazables — 2026-12-17

Se implementaron reservas explícitas por línea de pedido y almacén. Las reservas reducen disponibilidad sin cambiar el saldo físico ni el kardex; los despachos consumen las reservas de su línea y almacén, y completar/anular pedidos o cambiar el almacén libera el saldo correspondiente. Las operaciones usan transacciones, bloqueo de empresa, idempotencia y eventos inmutables. Productos que requieren lotes, series o vencimientos siguen fallando cerrados en reservas hasta conservar su asignación física.

También se implementó conteo físico de inventario por cantidades, lotes y series. Capturar un conteo solo crea snapshots inmutables; no cambia existencias. La aprobación requiere una persona distinta, vuelve a validar estado y cantidades físicas y registra diferencias por `InventarioService` en un único proceso transaccional. Los lotes y las series nuevos se crean solo al aprobar; lotes vencidos ingresan en cuarentena; series faltantes reciben estado trazable. Se conserva el promedio ponderado móvil y se rechaza un conteo que deje el stock disponible negativo por reservas activas.

Migraciones nuevas: `2026_12_17_090000_create_inventario_reservas_tables`, `2026_12_17_091000_grant_inventario_reservas_permissions` y `2026_12_17_100000_create_ajustes_inventario_trazables`. Antes de aplicar las dos migraciones de conteo se revisó el SQL, se clasificaron los datos mediante conteos agregados, y se generaron/restauraron respaldos de `camdix_erp`, demo y esquema aislado de concurrencia. Los esquemas de restauración, respaldos y fixtures se conservaron fuera de Git; no se tocaron esquemas históricos de restauración. Los tres destinos quedaron verificados en MariaDB 10.4.32 con **66 Ran / 0 Pending**.

Verificaciones con PHP 8.3.37: PHPUnit **422 pruebas, 5.234 aserciones**; frontend unitarias **26/26**, ESLint, Vite build y Pint aprobados. Playwright normal terminó con **187 aprobadas / 7 integraciones reales optativas omitidas**. Las siete integraciones fueron verificadas por separado contra React, Laravel y MariaDB 10.4.32: onboarding/comercial/tesorería, portal de plataforma, transferencia PEN/USD, transición histórica, niveles de stock, reservas explícitas y conteo trazable. La E2E de conteos confirmó la captura desde React, aprobación con otro usuario y conciliación de dos saldos de lote, existencia general y movimientos del kardex.

Con conexiones MariaDB/InnoDB independientes se verificaron límites de stock concurrentes, creación de reservas concurrentes, reserva frente a salida física y doble aprobación del mismo conteo. La carrera de conteo aprobó una solicitud, rechazó la competidora con HTTP 409 y conservó los saldos conciliados. SQLite no se usa como evidencia de bloqueo o concurrencia.

Una comprobación Playwright intermitente se debió a esperar el spinner en una prueba de respuestas demoradas, no a una fuga de datos. Se cambió la sincronización para comprobar que el panel esté visible y que no muestre el saldo anterior mientras la respuesta está pendiente; la suite completa final pasó sin fallos. Se verificó `route:list` para que los endpoints de ajustes mantengan Sanctum y el contexto empresarial, y `git diff --check` pasó (solo avisos de conversión de fin de línea CRLF/LF).

Pendiente siguiente del plan: persistir asignaciones físicas de las reservas a lotes y series y despachar exactamente las unidades retenidas bajo FEFO/FIFO, con liberación parcial trazable y reglas ante vencimiento/cuarentena. Hasta completar ese circuito, la API rechaza reservas para productos trazables. Continúan pendientes traslado/almacenes avanzados, aceptación manual con lector de pantalla, validación oficial SUNAT y controles de preparación productiva. El libro contable y la valoración WIP requieren criterio contable especializado antes de integrar fabricación.

Avance estimado tras este bloque: **ERP 73% / MVP navegable 98%**. Expresa cobertura técnica aproximada, no aceptación manual ni preparación productiva. No se habilitó emisión fiscal real, no se hizo push y la etiqueta `v0.1.0-rc.1` permanece intacta.

## Continuación: reservas físicas por lote/serie y traslados idempotentes — 2026-12-17

La documentación previa que indicaba que las reservas trazables estaban bloqueadas queda supersedida por este avance. `AsignacionReservaInventarioService` ahora conserva por reserva la identidad física de lotes y series, aplica FEFO/FIFO, exige permiso y motivo para selección manual y despacha exactamente las unidades reservadas. La liberación parcial agrega un evento inmutable con sus identidades; lote vencido o en cuarentena no se reserva ni despacha, incluso si venció después de la reserva. React permite reservar productos trazables y presenta las asignaciones/eventos recibidos de la API. El escenario Playwright mockeado comprueba el contrato de reserva trazable y su presentación.

Se corrigió la normalización de las salidas trazables que conservan las identidades de devoluciones, reversiones y ajustes. Se añadieron pruebas de rollback, aislamiento de referencias por empresa, selección manual, reserva serializada, liberación parcial, vencimiento posterior a reserva, despacho exacto, y procedencia de series en traslado. La auditoría de almacenes no encontró cruce de tenant, pero identificó ausencia de idempotencia para transferencias; el endpoint ahora exige UUID, verifica hash bajo bloqueo de empresa, devuelve la operación original al repetir exactamente (HTTP 200), rechaza reutilización con otro payload (409) y deja reutilizar la clave si la primera operación hizo rollback. Se utilizó la tabla existente `operaciones_inventario_idempotencias`, sin nueva migración para esta mejora.

Nueva migración aditiva: `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php`, para las asignaciones físicas y el detalle histórico de sus eventos. Su `migrate --pretend` ya fue revisado para MariaDB; permanece `Pending` en `camdix_erp`, la demo y `camdix_erp_concurrency_test_20261207_102010`. No se aplicó ni se modificó ningún esquema local. La herramienta de revisión automática rechazó el comando compuesto de respaldo/restauración con el motivo informado “Rejected by policy”; por ello no se generaron respaldos nuevos ni se intentó la migración. Las siete integraciones E2E optativas y la concurrencia InnoDB específica de lotes/series quedan pendientes de resolver ese bloqueo. No se alteraron el esquema histórico literal `$restoredatabase`, fixtures existentes, la etiqueta `v0.1.0-rc.1` ni se hizo push.

Verificación con PHP 8.3.37: pruebas dirigidas de inventario y reservas **29/29, 374 aserciones** tras añadir liberación por cuarentena; suite PHPUnit completa en ejecución al actualizar este registro. Playwright completo previamente: **187 aprobadas / 7 integraciones MariaDB omitidas por ser optativas**. Frontend unitario **26/26**, ESLint, Vite build y Pint aprobados en este bloque; la comprobación final de `git diff --check` sigue pendiente.

La liberación de asignaciones activas al cambiar un lote a cuarentena o baja ahora se realiza en la misma transacción, conserva las identidades y el motivo en el historial inmutable, y no revive al volver el lote a disponible. Los traslados inmediatos ya exigen clave UUID idempotente; siguen pendientes su carrera real en MariaDB/InnoDB y la pantalla/historial React. No hay flujo de traslados en tránsito ni confirmación de recepción; se conserva el traslado inmediato hasta diseñar esa extensión. El backend de compras, ventas y tesorería existente sigue cubierto por la suite; no se reimplementó.

Avance estimado: **ERP 74% / MVP navegable 98%**, cobertura técnica aproximada, no aceptación manual ni preparación productiva. Próxima tarea concreta: desbloquear mediante revisión autorizada el respaldo/restauración de la migración aditiva pendiente; luego aplicar solo a los esquemas locales aprobados y repetir E2E/concurrencia InnoDB. En paralelo, completar historial de traslados e integración React. Contabilidad general y capitalización de trabajo en proceso requieren asesoría contable; emisión fiscal sigue deshabilitada hasta validación oficial SUNAT.

## Cierre verificable de traslados e inventario — 2026-12-17

- El historial de traslados está disponible en API y React, con búsqueda, filtros, paginación, detalle de movimientos, aislamiento por empresa y sin exponer claves idempotentes. La UI registra traslados inmediatos con UUID y conserva la clave para reintentar tras un error.
- Prueba E2E real de traslados **1/1**: React registró el traslado, Laravel validó y persistió en MariaDB 10.4.32, la repetición exacta devolvió la operación previa y el historial mostró una sola operación con sus dos movimientos. Se usó únicamente `camdix_erp_concurrency_test_20261207_102010`; el servidor de prueba fue detenido y los datos ficticios persistentes se conservaron.
- Con dos procesos PHP 8.3.37 y conexiones MariaDB/InnoDB independientes, el mismo UUID concurrente produjo una operación inmutable, dos movimientos y un registro de idempotencia. No se borraron fixtures.
- Verificación local posterior a Pint: PHPUnit completo **433/433 pruebas, 5.376 aserciones**; frontend **26/26**; ESLint aprobado; Vite build aprobado; Playwright ordinario **188 aprobadas / 8 E2E reales omitidas** por opt-in. Las E2E reales requieren habilitación individual y un esquema aislado.
- Migración `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php`: `Pending` en `camdix_erp`, la demo y el esquema aislado. En `camdix_erp` se observaron 66 migraciones `Ran` y esta única migración `Pending`. El estado de la conexión MariaDB se volvió a consultar de manera de solo lectura. No se ejecutó el DDL. El intento anterior de revisión automática rechazó el procedimiento compuesto de respaldo/restauración (“Rejected by policy”); no se reintentó ni se intentó sortear la revisión.
- El ensayo y E2E de traslados inmediatos no dependen de asignaciones persistidas en reservas. La E2E y concurrencia InnoDB de asignación física FEFO/FIFO de reservas siguen pendientes hasta aplicar la migración aprobada con respaldo restaurable. La suite SQLite no demuestra concurrencia real.
- `git diff --check` pasó. La inspección de cambios confirmó que no hay `.env`, dumps/respaldos, dependencias, artefactos generados ni archivos de prueba temporales en el conjunto de cambios; el escaneo de alta confianza no detectó claves privadas, tokens conocidos ni URI con credenciales. `backend/.env` está ignorado y `backend/.env.example` está permitido. Se conserva intacta la etiqueta `v0.1.0-rc.1`.

Siguiente tarea concreta: cerrar la revisión del respaldo/restauración y migración pendiente; después verificar reservas físicas contra MariaDB y sus carreras. En paralelo, continuar la revisión de módulos pendientes que no requieran criterio contable especializado. La contabilidad general, la capitalización de trabajo en proceso y el reconocimiento de costos de fabricación permanecen bloqueados hasta validación contable; la emisión fiscal real permanece deshabilitada hasta validar los artefactos oficiales de SUNAT.

## Actualización de dependencias de seguridad — 2026-12-17

- Composer audit detectó el advisory alto GHSA-jxpx-53gf-mvvw en guzzlehttp/guzzle 8.7.0. GitHub identifica como parche 8.8.1 para la rama 8.x; el escenario vulnerable requiere un servidor CLI que copie cabeceras HTTP a $_SERVER y un cliente Guzzle creado durante la solicitud.
- Se ejecutó Composer mediante PHP 8.3.37 y se actualizó únicamente Guzzle a 8.8.1 y guzzlehttp/psr7 a 3.7.0, versión mínima compatible requerida por esa revisión. El dry-run confirmó dos actualizaciones y cero instalaciones/eliminaciones.
- Composer audit posterior: sin avisos. npm audit del backend y frontend: cero vulnerabilidades cada uno. PHPUnit completo después del cambio: **433/433, 5.376 aserciones**. No hubo cambios en composer.json ni en código de aplicación.
- Referencia primaria: [GHSA-jxpx-53gf-mvvw de Guzzle](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw). El cambio queda separado del bloque de inventario y sin migraciones.

## Compatibilidad segura con esquema de reservas pendiente — 2026-12-17

- Se preservó la operación de reservas genéricas mientras la migración de asignaciones físicas siga pendiente: consulta/liberación cargan únicamente relaciones existentes y el servicio omite la consulta de asignaciones cuando ambas tablas no existen.
- La reserva de productos que controlan lotes, series o vencimientos falla cerrada con HTTP 503 si falta el esquema físico. Un esquema parcialmente aplicado (solo una de las dos tablas) también responde 503 en consulta y liberación; no se confirma una modificación que pudiera dejar asignaciones incoherentes.
- Pruebas de regresión dirigidas: **3/3, 19 aserciones**. Suite backend completa con PHP 8.3.37: **436/436, 5.395 aserciones**. Laravel Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se tocaron MariaDB. `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php` continúa `Pending` en los destinos locales documentados. El intento de revisión automática del procedimiento de respaldo/restauración fue rechazado por política y no se repitió ni se intentó eludir.
- Próximo paso operativo: resolver la revisión autorizada del respaldo/restauración para aplicar esa migración solo en los destinos aprobados; después ejecutar el E2E físico FEFO/FIFO y la concurrencia con conexiones InnoDB independientes. En paralelo, continuar auditoría/implementación de las brechas comerciales que no requieran criterio contable o validación SUNAT.

## Verificación de fuentes CPE oficiales — 2026-12-17

- La página oficial CPE lista reglas de validación XLSX actualizadas al **17-12-2026**, XSL 2.1 al **17-11-2026** y XSD 2.1 al **28-02-2022**. Se consultó la propia página y la guía UBL 2.1 de factura.
- Las dos descargas necesarias (reglas XLSX y ZIP XSL) dieron HTTP 403 en el navegador de investigación y en HTTP HEAD desde PowerShell. El catálogo completo y la revisión vigente para validación CPE siguen sin poder verificarse; la guía de 2017 por sí sola no basta para establecer una lista permitida.
- No se alteró el validador ni se habilitó emisión. La preparación electrónica permanece de solo lectura y el código reporta expresamente el catálogo y el mapeo tributario como bloqueos. Próxima tarea de este frente: repetir la verificación cuando los artefactos oficiales puedan obtenerse por un canal permitido.

## Compras: facturas consolidadas de varias órdenes — 2026-12-17

- Decisión aplicada: se puede registrar una factura de proveedor que abarque órdenes de la misma empresa, proveedor y moneda. Cada orden seleccionada debe aportar al menos una línea recibida; el backend vuelve a comprobar en una transacción la recepción, el detalle, las cantidades/importes pendientes y la unicidad del comprobante. Confirmar crea una sola CxP con su cronograma.
- La cabecera conserva `orden_compra_id` como vínculo principal por compatibilidad; la relación completa de origen se deriva de las líneas hacia recepciones y órdenes. No se creó migración ni se modificó el esquema. La API carga los vínculos por línea para que listas y detalles muestren cada orden.
- React permite añadir órdenes compatibles, bloquea visualmente proveedor/moneda incompatibles y conserva recepción/orden por línea. Backend y E2E mockeado validan consolidación válida y rechazo de proveedor distinto.
- Archivos principales: `backend/app/Services/FacturaProveedorService.php`, `backend/app/Http/Controllers/Api/FacturaProveedorController.php`, `backend/tests/Feature/FacturasProveedorApiTest.php`, `frontend/src/FacturasProveedorPage.jsx`, `frontend/src/styles.css` y `frontend/e2e/auth-company-dashboard.spec.js`.
- Verificación: PHP 8.3.37, PHPUnit **438 pruebas / 5.408 aserciones**; frontend unitario **26/26**; ESLint, Vite build, Pint y `git diff --check` aprobados. Playwright completo: **189 aprobadas / 8 integraciones reales omitidas** por opt-in. La E2E real `laravel-integration.spec.js` se ejecutó aparte contra React, Laravel y MariaDB aislada: **1/1 aprobada**, incluyendo factura consolidada y una sola CxP. El caso mockeado de consolidación también pasó **1/1**.
- Durante la integración se corrigió la actualización visual de devoluciones y se protege el historial contra respuestas fuera de orden. El dashboard inicia el resumen de vencimientos en estado de carga para no mostrar un falso estado vacío antes de consultar la API. Se corrigieron además selectores del E2E, navegación tras recarga y el mock multiempresa para mantener bloqueadas juntas las consultas demoradas.
- La E2E real utilizó `camdix_erp_concurrency_test_20261207_102010`, con fixtures ficticios persistentes; el servidor Laravel temporal fue detenido. No se ejecutaron migraciones ni se tocó `camdix_erp`.
- Importación aduanera sigue sin módulo: cálculo de tributos, clasificación, Incoterms y capitalización de costos requieren especificación de comercio exterior y validación contable/tributaria; no se implementarán por inferencia.
- Avance estimado: **ERP 74% / MVP navegable 98%**, cobertura técnica aproximada, no aceptación manual ni preparación productiva. Emisión fiscal real sigue deshabilitada y `v0.1.0-rc.1` se conserva.
- Siguiente tarea: revisar una brecha independiente de seguridad/rendimiento o una integración real que pueda ejecutarse en el esquema MariaDB aislado ya autorizado. La asignación física de reservas sigue pendiente de su migración aditiva; importación aduanera, contabilidad y costos de fabricación requieren validación especializada.

## Fabricación: catálogo de fórmulas versionadas — 2026-12-17

- [x] Implementar catálogo empresarial de fórmulas con versión inicial en borrador, nuevas versiones append-only, publicación de la versión más reciente y preservación del historial anterior.
- [x] Aislar empresa, productos, componentes y unidades con relaciones compuestas y validaciones del contexto `empresa_actual`; agregar permisos específicos y acceso de solo lectura para supervisión.
- [x] Integrar la pantalla React en Almacenes con búsqueda, paginación, detalle/versiones, creación, revisión y publicación, sin aceptar `empresa_id` del cliente.
- [x] Migraciones aditivas `2026_12_17_170000_create_fabricacion_formula_tables.php` y `2026_12_17_171000_grant_fabricacion_formula_permissions.php` aplicadas únicamente al esquema MariaDB aislado `camdix_erp_pruebas_traslados_20261217`. Antes se respaldó y verificó restaurabilidad; copia y esquema de restauración permanecen fuera del repositorio y sin alteración posterior.
- [x] PHPUnit dirigido `FormulasProduccionApiTest`: **4/4, 53 aserciones**; suite backend completa: **450/450, 5.587 aserciones**. Frontend unitario **26/26**, ESLint, build Vite, Pint sobre PHP cambiado y `git diff --check` aprobados. E2E mockeado y E2E React/Laravel/MariaDB de fórmulas: **1/1 cada uno**. Playwright completo estable con un worker: **190 aprobadas / 9 omitidas** por opt-in; las dos pruebas que habían agotado timeout de cierre de Edge al correr en paralelo aprobaron en la corrida secuencial completa.
- Archivos principales: tres modelos de fórmula, `FormulaProduccionController`, dos migraciones, `FormulasProduccionApiTest`, rutas/catálogo de permisos/guard de límites SaaS y `FabricacionFormulasPage` con navegación, estilos y E2E.
- Próxima etapa de fabricación: órdenes, consumos reales, producción parcial/completa y mermas. La emisión de entradas de producto terminado y el tratamiento de WIP/capitalización/variaciones no deben asumir asientos ni costo contable hasta obtener validación especializada. Se puede avanzar en registro operativo y trazabilidad independiente de ese cierre contable.
- Avance referencial: ERP **75%** / MVP navegable **98%**. Mide cobertura funcional técnica aproximada, no aceptación manual ni preparación productiva. `v0.1.0-rc.1` se conserva; no se hizo push.

## Validación MariaDB de reservas físicas — 2026-12-17

- [x] En `camdix_erp_concurrency_test_20261207_102010`, MariaDB 10.4.32/InnoDB, el preflight de reservas encontró aplicadas las migraciones necesarias y seis tablas InnoDB.
- [x] Carrera con conexiones independientes: dos reservas sobre la misma disponibilidad se serializaron con una aceptada/otra rechazada; reserva contra salida física mantuvo stock libre correcto; dos solicitudes sobre el mismo lote FEFO dejaron una sola asignación física activa.
- [x] E2E real React/Laravel/MariaDB de reserva FEFO y despacho parcial: **1/1 aprobada**; saldo, disponibilidad, asignación de lote y kardex se verificaron con datos sintéticos. Se usó Laravel temporal en puerto 8016 y se detuvo al terminar; los fixtures permanecen en el esquema aislado.
- No se ejecutaron migraciones en esta validación. El esquema `camdix_erp_concurrency_test_20261207_102010` tiene la migración `2026_12_17_110000` en `Ran`; `2026_12_17_160000`, `161000`, `170000` y `171000` siguen `Pending`. El esquema de pruebas `camdix_erp_pruebas_traslados_20261217` ya tiene aplicadas las cinco migraciones.
- La conexión Artisan predeterminada apunta a `camdix_erp`, MariaDB 10.4.32: se observan pendientes `2026_12_17_110000`, `160000`, `161000`, `170000` y `171000`. No se modificó esa base porque la inspección de esta etapa no clasificó su contenido como exclusivamente ficticio; las escrituras/E2E se limitaron a los esquemas sintéticos existentes. No se tocaron los esquemas históricos de restauración.
- **Continuación exacta:** completar respaldo/restauración para migrar `camdix_erp` solo cuando su contenido se confirme ficticio; aplicar migraciones permitidas al esquema local de demo según sus propios estados. Después continuar órdenes de producción y consumos físicos sin cerrar valoración WIP, capitalización o asientos sin validación contable.
- `v0.1.0-rc.1` permanece intacta. El commit funcional de fórmulas es `0d40a62`; no hubo push.

## Actualización local de la instancia demo — 2026-12-17

- [x] Se verificó MariaDB 10.4.32 y estado `Pending` para las cinco migraciones aditivas de trazabilidad física, precisión, traslados y fórmulas. Se revisó el SQL con `migrate --pretend` antes de aplicarlas.
- [x] Se creó el respaldo ficticio `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_migraciones_20261217_190802.sql` (544.560 bytes; SHA-256 `7BB535C8E52BE0DBFD9FEB1B8BE92E35A99421AB99CE54CA80989E8E5189F2CB`). Se restauró en el esquema nuevo `camdix_restore_verify_demo_20261217_190802`; los 110 conteos de filas por tabla coincidieron. Ese esquema de verificación y el respaldo se conservan fuera de Git; no se reutilizaron esquemas históricos de restauración.
- [x] Se ejecutó cada migración con su propio `artisan migrate --path=...` sobre `camdix_erp_demo_20261216_d4388109`. `migrate:status` confirma las cinco en `Ran`. No se ejecutaron otras migraciones ni se modificó la base principal.
- [ ] La conexión Artisan predeterminada `camdix_erp` aún muestra pendientes `2026_12_17_110000`, `160000`, `161000`, `170000` y `171000`. No se aplicaron porque esta sesión no confirmó que todos sus datos sean ficticios; clasificar primero con agregados y luego usar el procedimiento de respaldo/restauración antes de migrarla.
- [x] Playwright completo secuencial: **190 passed, 9 skipped** (integraciones reales opt-in); pruebas reales de reserva FEFO **1/1** y concurrencia de reserva/lote/salida InnoDB aprobadas en el esquema sintético dedicado. PHPUnit completo **450/450, 5.587 aserciones**; frontend unitario **26/26**, ESLint, Vite build, Pint y `git diff --check` aprobados.
- Continuación: validar traslados y fórmulas contra su esquema aislado después de migrar, completar órdenes/consumos reales de fabricación sin decidir WIP/capitalización contable, y mantener pendiente la migración de `camdix_erp` hasta demostrar clasificación segura.

## Fabricación: órdenes planificadas — 2026-12-18

- [x] API tenant-safe de listado, alta y detalle de órdenes de producción; la creación exige fórmula activa y versión publicada vigente, valida membresía activa y guarda snapshots de planificación con requerimientos decimales a seis posiciones. La API de esta fase no permite reescribirlos. No reserva ni mueve existencias.
- [x] Añadidos permisos de consulta/planificación, concesión a roles iniciales autorizados, rutas bajo contexto y límite configurable mensual de documentos. Pantalla React integrada en Almacenes con búsqueda, paginación, detalle, formulario accesible y E2E mock.
- [x] PHPUnit dirigido `OrdenesProduccionPlanificacionApiTest`: 5 pruebas / 66 aserciones. Suite backend completa: 455 pruebas / 5.665 aserciones. Frontend unitario: 26/26; Playwright mock: 1/1; ESLint, Vite build, Pint y `git diff --check` aprobados.
- [x] E2E React/Laravel/MariaDB real: 1/1 en `camdix_erp_pruebas_traslados_20261217`, con registro, empresa, formula, publicacion y orden; fixtures persistentes conservados. Laravel temporal en puertos 8017 y 8018 fue detenido.
- [x] Antes de DDL se respaldó y restauró la base sintética: `camdix_erp_pruebas_traslados_20261217_pre_ordenes_20261218_133917.sql`, 511.531 bytes, SHA-256 `8F51DA385C119F79B8347D88F8A667228025835844B08EF2F4E9A1233D19F1FB`; las 117 tablas y conteos coincidieron en `camdix_restore_verify_orders_20261218_133917`. Ambos permanecen fuera del repositorio y no deben reutilizarse ni eliminarse.
- [x] Migraciones aditivas `2026_12_17_180000` y `2026_12_17_181000` aplicadas solo al esquema E2E aislado indicado arriba. Siguen pendientes en `camdix_erp` y en la demo; no se tocó la base principal ni se reutilizaron esquemas históricos de restauración.
- [x] Concurrencia InnoDB: dos procesos Laravel y conexiones independientes enviaron simultáneamente el mismo código; una solicitud creó la orden (201), la otra recibió validación por duplicado (422), y la consulta devolvió una sola fila. Fixtures conservados.
- Archivos principales: `OrdenProduccionController`, modelos `OrdenProduccion` y `OrdenProduccionComponente`, dos migraciones, prueba Feature, catálogo de permisos, verificador de límites, rutas API y pantalla `FabricacionOrdenesPage` con navegación/E2E.
- Continúa pendiente auditar la integración del consumo/producción real con inventario. WIP, capitalización, costos indirectos, variaciones, mermas contables y asientos requieren criterio contable especializado.
- Porcentaje conservador: ERP **76%** / MVP navegable **98%**; estima cobertura funcional, no aceptación manual ni preparación productiva. Se conserva la etiqueta `v0.1.0-rc.1`; sin push.

## Fabricación: cancelación auditada de órdenes planificadas — 2026-12-18

- [x] Agregar `POST /api/fabricacion/ordenes/{orden}/cancelar`, con permiso empresarial específico `fabricacion.ordenes.cancelar`; solo administrador y gerente lo reciben por defecto. Autenticación, empresa activa y controles de escritura SaaS preceden la ruta.
- [x] Cancelar únicamente órdenes `planificada`. La operación bloquea empresa, membresía activa y orden en ese orden; registra un motivo requerido, actor y timestamp en `orden_produccion_cancelaciones` y cambia estado en la misma transacción. No hay movimientos, reservas ni costo que revertir.
- [x] Reintentar una cancelación devuelve la auditoría original sin duplicar ni reemplazar el motivo; empresa ajena devuelve 404. La respuesta de consulta incluye la auditoría únicamente desde la orden de la empresa activa.
- [x] React muestra el motivo, permite cancelar desde el detalle a quien tiene permiso y actualiza la lista; el cliente solo envía el motivo, no un ámbito empresarial.
- [x] PHPUnit dirigido `OrdenesProduccionPlanificacionApiTest`: **9/9, 96 aserciones**. Suite completa: **462/462, 5.702 aserciones**. Frontend unitario **26/26**, Playwright mock de fabricación **1/1**, ESLint y Vite build aprobados. Laravel Pint y `git diff --check` aprobados al cerrar el bloque.
- [x] Playwright completo con un worker: **191 aprobadas / 11 omitidas** (integraciones reales opt-in, ejecutadas por separado cuando el destino MariaDB está preparado).
- [x] Respaldo/restauración previa de la demo ficticia `camdix_erp_demo_20261216_d4388109`: `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_cancelacion_20261218_093744.sql`, 567.218 bytes, SHA-256 `5D7B4C799B6613A277B4B8BEA5901B7DF7D37DAF23ABAF5ED94E390B762B19FD`; restaurado en `camdix_restore_verify_cancel_20261218_093744`, con los conteos de las 119 tablas coincidentes. Respaldo y esquema de verificación permanecen fuera del repositorio y deben conservarse.
- [x] Las migraciones aditivas `2026_12_18_100000_create_orden_produccion_cancelaciones_table.php` y `2026_12_18_101000_grant_cancelar_orden_produccion_permission.php` fueron aplicadas exclusivamente a la demo ficticia; ambas figuran `Ran` allí. No se migró `camdix_erp` ni se modificaron esquemas históricos/restaurados.
- [x] E2E React/Laravel/MariaDB real de cancelación: **1/1 aprobada** en la demo. Creó una empresa ficticia, fórmula y orden; canceló desde la interfaz y verificó el registro auditable y que existencias no cambiasen. Los fixtures quedan conservados.
- [x] Carrera InnoDB de cancelación comprobada en la demo con dos procesos Laravel y conexiones independientes en puertos 8018/8020. Un coordinador mantuvo bloqueada la empresa hasta observar ambas solicitudes en `INNODB_LOCK_WAITS`; al liberar, ambas devolvieron la misma auditoría sin duplicar ni reemplazar motivo. La E2E también canceló otra orden desde React y confirmó que no cambió existencias. Se conservaron fixtures ficticios.
- Los niveles de stock y su suite dirigida ya constan completados en este historial; las otras etapas de lotes/series, reservas, conteos y traslados también tienen evidencia E2E/MariaDB documentada. No repetir sus implementaciones.
- Próximo punto exacto: auditar dependencias y controles de seguridad del estado vigente; después continuar preparación técnica/documental local y áreas independientes del bloqueo contable. El consumo parcial y la salida valorizada de fabricación no deben registrarse como producción terminada hasta obtener validación profesional de WIP, capitalización, costos indirectos, variaciones y mermas. Emisión fiscal continúa deshabilitada.

## Revisión de documentación SUNAT para afectación CPE — 2026-12-18

- La página de orientación de SUNAT denomina Catálogo 03 al catálogo de unidades de medida comerciales. Las guías oficiales UBL consultadas identifican `TaxExemptionReasonCode` como Catálogo 07 para el tipo de afectación del IGV; las versiones públicas encontradas y el anexo normativo enlazado son de 2017. Referencias: [catálogos SUNAT](https://orientacion.sunat.gob.pe/05-informacion-de-interes), [guía UBL factura](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf), [anexo SUNAT 2017](https://www.sunat.gob.pe/legislacion/superin/2017/anexoE-245-2017.pdf).
- El enlace de descarga del catálogo general desde la página oficial no fue accesible durante esta revisión, y no se confirmó si existen revisiones posteriores de los códigos de afectación. No se modificó el código, la tasa configurable ni la preparación electrónica; la emisión fiscal permanece deshabilitada.
- Pendiente fiscal concreto: obtener la versión vigente directamente de SUNAT y hacer revisar por asesoría tributaria el mapeo de afectaciones y la separación IGV/IPM por fecha antes de generar CPE. La página oficial de SUNAT informa una composición variable del 18% total entre 2026 y 2029; el cálculo interno configurable no debe interpretarse como validación del desglose fiscal.

## Auditoría de dependencias y controles de sesión — 2026-12-18

- `scripts/auditar-dependencias.ps1` pasó con PHP 8.3.37: Composer sin avisos, `backend/package-lock.json` con 0 vulnerabilidades y `frontend/package-lock.json` con 0 vulnerabilidades. No instaló paquetes ni cambió lockfiles.
- `route:list -vv` confirma límites específicos en registro/login y actualización de contraseña; las demás rutas empresariales no usan un throttle general. El cache predeterminado del código es `database`; el despliegue multiinstancia requiere un store compartido.
- La configuración Sanctum mantiene `expiration = null`; AuthController no asigna vencimiento individual, por lo que los PAT empresariales no caducan solos. No cambié la duración ni los límites: queda pendiente aprobar política de expiración y límites por tipo de ruta antes de producción para no cerrar sesiones sin aviso.
- La auditoría estática no modificó código. CORS rechaza comodines y cookies, y `AgregarCabecerasSeguridad` define `nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` y `no-store`. Esto no reemplaza revisión exhaustiva de rutas, seguridad productiva ni pruebas manuales.

## Estado de migraciones locales por destino — 2026-12-18

- Con `D:\tools\php83\php.exe artisan migrate:status`, la conexión predeterminada identificó `camdix_erp`: **62 Ran / 9 Pending**. Las pendientes son `2026_12_17_110000`, `160000`, `161000`, `170000`, `171000`, `180000`, `181000`, `2026_12_18_100000` y `101000`. No se aplicaron en este destino al no estar confirmada la clasificación de todos sus datos como ficticios.
- La demo independiente `camdix_erp_demo_20261216_d4388109` reporta **71 Ran / 0 Pending**, incluidas las dos migraciones de cancelación de fabricación aplicadas tras respaldo y restauración verificadas.
- `iniciar-camdix.ps1 -CheckOnly` confirmó PHP 8.3.37, MariaDB 10.4.32 y los nombres exactos de ambos destinos; no inició servicios ni ejecutó migraciones. Mantener los estados separados y conservar todos los esquemas de restauración.

## Concurrencia InnoDB de cancelación de fabricación — 2026-12-18

- Se añadió `tests/Support/mariadb_bloquear_empresa_cancelacion.php`, que verifica destino local permitido y espera dos bloqueos reales de la fila de empresa antes de liberar la carrera. La coordinación usa archivos temporales únicos fuera del repositorio y se limpian solo tras validar su ruta.
- La E2E opt-in creó una empresa y dos órdenes ficticias en la demo: dos servidores API con conexiones separadas cancelaron concurrentemente una orden; ambas respuestas compartieron el motivo/auditoría única. React canceló la segunda orden y verificó el estado. Resultado **1/1 aprobado**; inventario permaneció igual.
- No se ejecutaron migraciones en esta verificación. Los tres servidores temporales (Laravel 8018/8020 y Vite 4173) fueron detenidos; no se reutilizó el listener desconocido de 8000.
- Verificación del cambio: frontend **26/26**, ESLint, build Vite y Pint del helper PHP aprobados. La suite backend completa previa sigue **462/462 (5.702 aserciones)**; el código de producción Laravel no cambió en esta ampliación.
- Próximo punto: continuar solo trabajo independiente de las políticas contables de fabricación; conservar pendiente el costo de WIP, importaciones con capitalización, revisión vigente de fuentes fiscales y evaluación manual de accesibilidad.

## Revisión oficial SUNAT y fronteras de suscripción — 2026-12-18

- La suite SuscripcionesSaasTest ya verificaba el intervalo mensual en zona empresarial convertido a UTC y tenía dos casos de cambio horario. Se agregaron pruebas para America/Lima: último segundo del mes local incluido e inicio del siguiente mes excluido. Resultado dirigido: **11 pruebas / 54 aserciones**; el servicio no requirió cambios.
- La página oficial [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) anuncia el archivo de reglas actualizado al 17-12-2026 y el XSL UBL 2.1 al 17-11-2026. El vínculo oficial AjustesValidacionesCPEv20261217.xlsx respondió HTTP 403 desde este entorno. La página oficial [Información de interés](https://orientacion.sunat.gob.pe/05-informacion-de-interes) ofrece un PDF del Catálogo 03, pero el host de descargas no estuvo accesible. El anexo oficial de 2026 confirma que el campo UBL TaxExemptionReasonCode usa Catálogo 07, distinto del Catálogo 03 de unidades ([anexo SUNAT 2026](https://www.sunat.gob.pe/legislacion/superin/2026/anexo-000033-2026.pdf)).
- No se cambió ninguna validación ni integración fiscal y la emisión real continúa deshabilitada; el anuncio de actualización no sustituye la revisión íntegra del catálogo, reglas y validación tributaria.
- La rama permanece en feature/umbrales-inventario; los commits locales de cierre de concurrencia y cobertura SaaS son 6a8f2e3 y 9c9ff98. v0.1.0-rc.1 sigue intacta y no hubo push.
- Siguiente trabajo desbloqueado: reserva reversible de componentes de fabricación contra disponible, manteniendo el costeo/contabilización de producción terminada pendiente de validación especializada. Pendientes humanos: clasificación de los datos de camdix_erp, accesibilidad con lector de pantalla y política de expiración/throttling de PAT.

## Fabricacion: reservas explicitas de materiales — 2026-12-18

- [x] API para consultar, reservar y liberar reservas de componentes de ordenes planificadas; permisos explicitos, `auth:sanctum` y contexto empresarial antes de los controles SaaS.
- [x] La reserva se crea solo por accion expresa; resta del disponible y nunca del saldo fisico ni del kardex. Registra eventos inmutables, admite liberacion parcial, usa clave idempotente, valida stock dentro de una transaccion y bloquea la empresa antes de ordenar/membresia/existencia.
- [x] Las consultas y FKs compuestas exigen que empresa, orden, componente, producto, almacen y membresia correspondan. No se recibe `empresa_id` como contexto. Cancelar una orden sigue bloqueado mientras conserve reserva activa.
- [x] Los productos trazables descuentan las reservas de produccion de la disponibilidad virtual con seleccion FEFO/FIFO; no se asignan lotes o series fisicamente hasta implementar consumo real.
- [x] PHPUnit completo: **470 aprobadas / 5.799 aserciones**; `OrdenesProduccionPlanificacionApiTest`: **15 / 179**; frontend unitario **26 / 26**; Playwright mock de ordenes/reservas **4 aprobadas**; Playwright real React/Laravel/MariaDB **1 / 1**. En la prueba real dos solicitudes y conexiones InnoDB independientes esperaron en la fila de empresa; una reserva de 8 unidades fue aceptada y la otra rechazada. Se comprobaron saldo fisico y cantidad de movimientos kardex sin cambios por la reserva.
- [x] PHP 8.3.37 Pint, ESLint, Vite build y `git diff --check` aprobados. MariaDB 10.4.32: migracion `2026_12_18_120000_create_reservas_materiales_produccion_tables` aplicada solo en `camdix_erp_demo_20261216_d4388109` (**76 Ran / 0 Pending**); la conexion predeterminada `camdix_erp` conserva esta migracion `Pending`.
- [x] Antes del DDL se creo `D:\CAMDIX-ERP\backups\camdix_erp_demo_pre_reserva_produccion_20261218_161302.sql` (**619.014 bytes**, SHA-256 `6F4C1623DA1081059BBA889508428257ED46F7D6E313C345CC30865A76B96146`) y se restauro en el esquema nuevo `camdix_restore_verify_reserva_20261218_161302`; los conteos de **120 tablas** coincidieron. Conservar el respaldo y el esquema restaurado.
- Archivos principales: `ReservaMaterialProduccionService`, `ReservaMaterialProduccion`, `ReservaMaterialProduccionEvento`, migracion aditiva de reservas, `OrdenProduccionController`, `ReservaInventarioService`, `AsignacionReservaInventarioService`, rutas, pruebas Feature, panel `FabricacionOrdenesPage` y pruebas Playwright.
- ERP **77%** / MVP navegable **98%**. El porcentaje estima cobertura de capacidades, no aceptacion manual ni preparacion productiva.
- Siguiente tarea desbloqueada: consumo parcial/completo de materiales y asignacion fisica de lotes/series con saldo no negativo e idempotencia. No registrar produccion terminada valorizada, WIP, costos indirectos, variaciones o merma contable sin validacion especializada. Mantener como pendientes CPE oficial SUNAT, accesibilidad manual, clasificacion de `camdix_erp` y politica PAT antes de produccion.
## Verificacion de cierre de reservas de fabricacion — 2026-12-19

- Suite Playwright completa: **194 aprobadas / 12 omitidas / 206 totales**. Las 12 omitidas corresponden a integraciones E2E opt-in; la E2E real de reservas React/Laravel/MariaDB se ejecuto por separado y aprobo **1/1**, incluyendo contienda real InnoDB.
- Frontend: pruebas unitarias **26/26**, ESLint y `npm run build` aprobados. PHP: Pint aprobado. `git diff --check` aprobo; solo reporto avisos de conversion LF/CRLF de Git en archivos de texto.
- PHP 8.3.37 PHPUnit completo ejecutado para este cambio: **470 aprobadas / 5.799 aserciones**. No cambio codigo de produccion Laravel despues de esa ejecucion.
- Migracion `2026_12_18_120000_create_reservas_materiales_produccion_tables`: `Ran` unicamente en la demo ficticia verificada (**76 Ran / 0 Pending**); pendiente en `camdix_erp`. No se ejecutaron migraciones durante esta verificacion final.
- Siguiente punto exacto: analizar consumo real parcial con lotes/series, FEFO/FIFO fisico, vencimientos, idempotencia y kardex. No contabilizar salida de produccion ni WIP hasta validar politica especializada.


## Fabricación — consumo real parcial de materiales — 2026-12-19

- [x] Añadidos consumo parcial de materiales reservado y el estado `en_proceso`. El servidor vuelve a validar empresa, membresía, estado de orden, reserva y cantidad; una transacción con bloqueo de empresa reduce primero la reserva, registra la salida por `InventarioService`, el kardex y un snapshot de costo promedio, y añade historial inmutable con idempotencia.
- [x] Consumo de lotes confirmado por FEFO. Una prueba cambia a vencido el lote después de reservarlo y demuestra respuesta 409, rollback del consumo, la reserva, las existencias y el kardex. El inventario existente determina las series en el mismo movimiento; no se añadió una segunda ruta de salida física.
- [x] Migraciones aditivas `2026_12_19_100000_add_consumo_a_reservas_materiales_produccion` y `2026_12_19_101000_grant_fabricacion_consumo_permission` aplicadas solo en `camdix_erp_concurrency_test_20261207_102010`; `migrate:status` las confirmó `Ran`. No se migró `camdix_erp`, la demo ni esquemas históricos/restaurados.
- [x] Antes del DDL se respaldó la base ficticia aislada en `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_consumo_produccion_20261219_124352_ca1007.sql` (**3.167.583 bytes**, SHA-256 `C8D34116E9FA0DA3759292BEBA92FC3681DB4044D7C0A31BC56E2A0D7FF61956`). La restauración se verificó en el esquema nuevo `camdix_restore_verify_consumo_20261219_124352_ca1007`, con conteos coincidentes en **112 tablas**. Respaldo y esquema permanecen fuera del repositorio y se conservan.
- [x] PHP 8.3.37: `OrdenesProduccionPlanificacionApiTest` **18 pruebas / 222 aserciones**; suite completa **473 / 5.846** aprobada. Frontend unitario **26/26**; Playwright completo **195 aprobadas / 12 omitidas**; ESLint, Vite build y Pint aprobados.
- [x] E2E real React/Laravel/MariaDB **1/1**: la interfaz registró consumo 2.000000, el reintento idempotente no duplicó el movimiento y la carrera InnoDB de dos consumos concurrentes de 2.000000 observó dos bloqueos; uno obtuvo 201, el otro 409. El kardex y el stock terminaron con una única cantidad aplicada. También pasó una carrera de dos reservas con 201/409. No se ejecutó DDL en bases de negocio.
- Alcance deliberadamente operativo: el servicio no produce saldo de producto terminado, WIP ni asientos y no altera la política de promedio ponderado móvil. La política de capitalización, costos indirectos, variaciones y merma contable sigue pendiente de validación profesional.
- Archivos principales: `ConsumoMaterialProduccionService`, modelo `ConsumoMaterialProduccion`, migraciones de consumo y permiso, servicios de reservas, `OrdenProduccionController`, rutas, catálogo de permisos, `FabricacionOrdenesPage`, pruebas Feature, helper de concurrencia MariaDB, pruebas Playwright y documentación.
- Estado conservador actualizado: ERP **78%**; MVP navegable **98%**. No representa aceptación manual, valoración contable completa ni preparación para producción.
- Pendiente inmediato: implementar merma autorizada como flujo separado, idempotente e inmutable; después continuar tareas operativas que no dependan de WIP/criterio de capitalización. Mantener pendientes la política contable, aceptación con lector de pantalla, clasificación de datos de `camdix_erp`, validación oficial CPE SUNAT y política PAT de producción.

## Fabricacion: mermas operativas de materiales — 2026-12-19

- [x] Se agrego POST /api/fabricacion/ordenes/{orden}/reservas/{reserva}/mermas, protegido por Sanctum, empresa activa, controles SaaS y fabricacion.ordenes.registrar_mermas; administrador/gerente son los unicos roles base que reciben este permiso. Se rechaza empresa_id en el payload.
- [x] La operacion es independiente del consumo: valida el remanente de la reserva y existencias, registra motivo obligatorio, actor, clave idempotente, movimiento merma_produccion, snapshot de costo e historial inmutable. La transaccion actualiza la reserva, saldo/kardex e historial de forma atomica y conserva la seleccion FEFO/FIFO regular. Consumo, liberacion, disponibilidad y estado de reserva ahora descuentan tambien lo mermado.
- [x] Migraciones aditivas: 2026_12_19_110000_add_merma_a_reservas_materiales_produccion y 2026_12_19_111000_grant_fabricacion_mermas_permission. Ambas se aplicaron solo a camdix_erp_concurrency_test_20261207_102010, nunca a camdix_erp, la demo ni esquemas de restauracion.
- [x] Respaldo previo fuera de Git: D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_mermas_20261219_538a73f7a39e4128b1e35a9913925adc.sql, 3.373.460 bytes, SHA-256 2B88FF3C49AFD0867D642A2E89C09069D5FB0EC86A3D85F4893BDF1231882D71. Restauracion aislada comprobada: 123 tablas y siete conteos clave coincidentes en camdix_restore_verify_merma_20261219_538a73f7a39e; conservar ambos artefactos.
- [x] Verificacion funcional: PHPUnit completo 476/476, 5.888 aserciones; Feature dirigida de fabricacion 21/21, 260 aserciones; frontend unitario 26/26; Playwright 196 aprobadas / 12 integraciones opt-in omitidas. E2E real React/Laravel/MariaDB de merma concurrente 1/1; InnoDB observo contencion y solo una de dos operaciones simultaneas de 0,75 fue confirmada, la otra recibio 409; saldo reservado, kardex e inventario quedaron coherentes.
- [x] ESLint, Vite build, Laravel Pint, listado de rutas API y git diff --check aprobados.
- [ ] No hay aun salida de producto terminado, produccion parcial/completa valorizada, WIP ni asientos. Esas decisiones requieren validacion contable especializada; el registro operativo de merma no sustituye esa politica. Mantener tambien pendientes SUNAT, revision manual de accesibilidad y controles de produccion documentados.
- Avance conservador: ERP 79% / MVP navegable 98%; representa amplitud funcional estimada, no aceptacion manual ni preparacion productiva.
- Siguiente tarea concreta: auditar cobertura y aislamiento de los reportes comerciales/financieros existentes y completar defectos verificables sin inventar calculos contables. Despues continuar con areas independientes; no bloquearlas por las decisiones contables de fabricacion.
## Auditoria de reportes empresariales — 2026-12-19

- [x] Revisados ReportesController, ReportesService, AntiguedadSaldosService, rutas API, exportaciones CSV, la pantalla React de reportes y las pruebas Feature existentes. No se identificaron consultas de reportes que omitan el filtro de empresa en el conjunto revisado.
- [x] Las 22 rutas /api/reportes comprobadas exigen auth:sanctum, EstablecerContextoEmpresa, controles de suscripcion y verificacion SaaS. El ambito procede de empresa_actual; los controladores rechazan empresa_id enviado por el cliente.
- [x] Los detalles y agregados revisados mantienen joins por empresa; las exportaciones escapan texto con CsvSeguro y los permisos de reporte se combinan con lectura del modulo/cartera. No se mezclan monedas en un total simple y los documentos de venta se describen como comerciales no fiscales.
- [x] ReportesApiTest: 23/23 pruebas, 383 aserciones. La suite Playwright ordinaria de la etapa anterior: 196 aprobadas y 12 pruebas reales opt-in omitidas; no se activaron estas integraciones en la suite ordinaria.
- No se modifico codigo de reportes: la auditoria no encontro un defecto comprobable que justificara cambiarlo. No se verifico consistencia de snapshot de reportes multiconsulta durante escrituras concurrentes; es una cobertura de rendimiento/consistencia pendiente, no un fallo reproducido.
- Siguiente tarea: exponer la trazabilidad operativa de mermas de fabricacion mediante una consulta aislada por empresa y permisos existentes, sin presentar snapshots de costo como resultado contable.

## Historial operativo de mermas de produccion — 2026-12-19

- [x] Se agrego `GET /api/fabricacion/mermas`, protegido por Sanctum, empresa activa y controles SaaS, con el permiso existente `fabricacion.ordenes.ver`. Valida fechas, periodo inclusivo maximo de 366 dias y paginacion acotada; ignora cualquier intento de definir el ambito con `empresa_id`.
- [x] El servicio une orden, componente, almacen, actor y movimiento con claves de empresa, pagina por fecha/ID y devuelve cantidad exacta a seis decimales. No serializa snapshots de costo ni los presenta como resultado contable.
- [x] `FabricacionOrdenesPage` permite filtrar el historial por fechas, reintentar y paginarlo; Playwright comprueba los datos visibles y que la UI no envia `empresa_id` ni presenta costos.
- [x] Cobertura: `OrdenesProduccionPlanificacionApiTest` **22/22, 288 aserciones**; suite completa PHP 8.3 **477/477, 5.920 aserciones**; pruebas frontend **26/26**; Playwright **197 aprobadas / 12 omitidas** (integraciones reales opt-in no activadas).
- [x] La consulta del servicio se ejecuto contra MariaDB 10.4.32 en el esquema sintetico existente `camdix_erp_concurrency_test_20261207_102010`: devolvio 2 registros de fixture sin exponerlos en consola. No se ejecutaron migraciones ni se modifico otra base.
- [x] Laravel Pint, `route:list --path=api/fabricacion/mermas -v`, ESLint, build Vite y `git diff --check` pasaron; Git solo reporto avisos de conversion LF/CRLF en dos archivos frontend.
- No se agregaron migraciones ni se ejecutaron cambios de esquema. La ruta responde 503 de forma controlada si el esquema del entorno aun no contiene la tabla de mermas.
- Avance conservador: ERP **79%** / MVP navegable **98%**; expresa amplitud funcional, no aceptacion manual ni preparacion para produccion.
- Siguiente tarea concreta: revisar la cobertura de lotes, series, vencimientos y transicion historica trazable; mantener bloqueada la valoracion de producto terminado hasta obtener politica contable especializada.

## Niveles de stock: limites, aislamiento y concurrencia — 2026-12-19

- [x] Se ampliaron las pruebas de `InventarioNivelesStockApiTest` para verificar el estado bajo, sobre maximo y exactamente en el limite inclusivo, el caso sin saldo (cero fisico) y aislamiento contra una configuracion ya existente de otra empresa. Se comprueba que no se puede listar, actualizar ni retirar la fila ajena, ni enviar `empresa_id` por query/body.
- [x] Las nuevas pruebas detectaron una diferencia de serializacion entre SQLite y MariaDB para limites enteros. `GET /api/inventario/niveles` ahora normaliza `cantidad_minima`, `cantidad_maxima` y `cantidad_actual` como decimales de seis posiciones sin redondeo ni `float`.
- [x] `InventarioNivelesStockApiTest`: **6/6, 59 aserciones**; suite completa PHP 8.3 **478/478, 5.936 aserciones**. Frontend unitario **26/26**, ESLint y build Vite aprobados; Pint y `git diff --check` aprobados.
- [x] E2E real React/Laravel/MariaDB del CRUD de niveles **1/1 aprobada** contra el esquema sintetico existente `camdix_erp_concurrency_test_20261207_102010`; se probaron alta, edicion, consulta y retiro de configuracion ficticia.
- [x] Concurrencia MariaDB 10.4.32/InnoDB con dos procesos y conexiones independientes **aprobada**: el segundo escritor espero 1.281 ms por el bloqueo; las escrituras quedaron serializadas, una sola fila compuesta persistio con los valores finales de seis decimales. Fixtures sinteticos retenidos y sin limpieza.
- No se crearon ni ejecutaron migraciones, no se modificaron existencias ni se tocaron `camdix_erp`, demo u otros esquemas. El cambio de backend solo normaliza la representacion del API.
- Siguiente tarea concreta: revisar cobertura de lotes, series, vencimientos y transicion historica trazable; no inventar saldos para historicos. WIP, costo/capitalizacion de produccion y asientos siguen sujetos a validacion contable especializada; emision fiscal real sigue deshabilitada hasta verificar artefactos SUNAT.


## Auditoría y concurrencia de transición de trazabilidad — 2026-12-19

- Revisados el servicio de transición histórica, los servicios de lotes/series, la API y las pruebas existentes. La operación valida todos los almacenes con saldo, exige conteo físico, rechaza identidades duplicadas y conserva stock/kardex; no se encontró una brecha reproducible que requiera cambiar lógica de producción.
- PHPUnit dirigido: InventarioTrazabilidadApiTest **7/7, 51 aserciones** y InventarioTrazabilidadEsquemaTest **2/2, 8 aserciones**. E2E React/Laravel/MariaDB de transición histórica **1/1 aprobada**; el servidor temporal fue detenido.
- Se agregó backend/tests/Support/mariadb_concurrencia_transicion_trazabilidad.php. El preflight verificó PHP 8.3.37, MariaDB 10.4.32, el esquema sintético aislado camdix_erp_concurrency_test_20261207_102010, migraciones requeridas y tablas InnoDB. Dos procesos y conexiones distintas contuvieron sobre la fila de empresa; el reintento con la misma clave devolvió la transición existente y quedó una sola transición, saldo de lote y detalle. Existencias y kardex no cambiaron.
- Se conservaron los fixtures ficticios. No se ejecutaron migraciones, no se modificaron datos de existencias preexistentes ni se tocó camdix_erp. PHP lint, Pint y el diff check quedaron aprobados.
- Pendientes de mayor alcance: terminar el inventario de E2E reales opt-in, mantener el tratamiento contable de fabricación sujeto a validación especializada y no habilitar emisión fiscal hasta verificar artefactos oficiales.
- Siguiente tarea concreta: continuar la auditoría de seguridad/rendimiento de módulos ya implementados y cerrar brechas de integración demostrables; conservar como bloqueos humanos la clasificación de datos de la base principal, la aceptación manual de accesibilidad y las validaciones especializadas.


## Auditoría en línea de dependencias — 2026-12-19

- Se ejecutó `scripts/auditar-dependencias.ps1` con PHP 8.3.37: `composer audit --locked` no encontró avisos; `npm audit` encontró 0 vulnerabilidades en los lockfiles de backend y frontend.
- No se instalaron ni actualizaron dependencias ni se modificaron manifiestos o lockfiles.
- Es una comprobación puntual contra los advisories disponibles hoy; repetir antes de cada release. Siguen pendientes la política PAT/renovación para producción, revisión manual de accesibilidad y controles externos documentados.

## Compras: anulacion auditada y costos operativos de fabricacion — 2026-12-19

- [x] La anulacion de ordenes de compra exige motivo legible, deriva el actor de Sanctum y registra usuario/fecha/motivo dentro de la misma transaccion que cambia el estado. Rechaza empresa/actor enviados por el cliente, ordenes de otra empresa y ordenes con recepciones; rollback ante fallo posterior al cambio. La interfaz usa un dialogo accesible con motivo obligatorio.
- [x] Se agrego `GET /api/fabricacion/ordenes/{orden}/costos-operativos`, con permiso especifico para administrador/gerente, consulta aislada por `empresa_actual` y aritmetica decimal exacta. Presenta snapshots de materiales consumidos y mermados por separado. El API y la pantalla declaran que no calculan producto terminado, WIP, mano de obra, indirectos, variaciones ni asientos.
- [x] Se comprobo que las facturas de proveedor ya consolidan recepciones de varias ordenes del mismo proveedor y moneda. Se agrego la prueba de regresion que combina una recepcion parcial y otra completa en una sola factura/CxP, con cantidades, importes y origenes verificados; no hizo falta cambiar el flujo productivo.
- [x] Migraciones aditivas `2026_12_19_120000_add_auditoria_anulacion_to_ordenes_compra` y `2026_12_19_120000_grant_fabricacion_costos_operativos_permission`, ademas de las cuatro migraciones anteriores pendientes de consumo/merma, aplicadas exclusivamente a la demo sintetica `camdix_erp_demo_20261216_d4388109`. Las seis figuran `Ran`; la demo quedo con 82 migraciones aplicadas y 0 pendientes. No se migro `camdix_erp` ni los esquemas de concurrencia/restauracion.
- [x] Antes del DDL se creo el respaldo `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_migrations_20261219_155306_2e47c0.sql` (**762.091 bytes**, SHA-256 `1CC1512565D68A4D4604B85514EE8BEA6A25E8BBD071FF00E810D3DF246B5878`). Se restauro en `camdix_restoreverify_20261219_155306_2e47c0`; coincidieron 122 tablas, 76 filas de migraciones, 21 empresas y 30 usuarios. Conservar ambos artefactos fuera de Git.
- [x] Verificacion: PHP 8.3 suite completa **483/483, 6.005 aserciones**; facturas de proveedor **22/22, 116 aserciones**; compras **12/12, 141 aserciones**; planificacion/fabricacion **24/24, 314 aserciones**; frontend **26/26**; Playwright completo **198 aprobadas / 12 omitidas**. La E2E real `laravel-integration.spec.js` aprobo **1/1** contra Laravel + MariaDB 10.4.32 sobre `camdix_erp_concurrency_test_20261207_102010`, tras ajustar esperas de la interfaz a sus estados asincronos; recorrió onboarding, compras/facturas consolidadas, ventas, CxC/CxP, tesoreria y conciliacion. Fixtures ficticios retenidos; servidor temporal detenido. Pint, ESLint, Vite build y `git diff --check` aprobados. `migrate --pretend` revisado para las seis migraciones antes de aplicarlas.
- Los snapshots de costo son informativos y no sustituyen la valoracion contable. Produccion terminada, costeo de salida, WIP, capitalizacion e integracion contable siguen bloqueados hasta obtener politica contable especializada. Importaciones con tributos/costos capitalizables requieren validacion aduanera y contable; no inferirlos.
- Estado de Git: commits locales separados por compras y fabricacion verificados; la documentacion tambien se registra en un bloque propio. Rama `feature/umbrales-inventario`, etiqueta `v0.1.0-rc.1` intacta y sin push.
- Avance conservador: ERP **79%** / MVP navegable **98%**; representa amplitud funcional estimada, no aceptacion manual ni preparacion para produccion.
- Siguiente punto concreto: el enlace de facturas con multiples ordenes/recepciones parciales o completas ya esta cubierto y no requiere duplicar el modelo. Mantener en pausa los calculos de importacion capitalizables hasta validar tratamiento aduanero/contable; continuar con preparacion tecnica y pruebas de aceptacion independientes de esa politica.

## Propuesta contable configurable — 2026-12-21

- [x] Se revisaron fuentes primarias: Resolución CNC 003-2026-EF/30 aprueba el set NIIF 2026 e incluye NIC 2/NIC 21, con vigencia según cada norma. Resolución CNC 002-2026-EF/30 aprueba el PCGE 2026, obligatorio desde 2028-01-01 con opción anticipada conforme a políticas adoptadas. El directorio PCGE del MEF aún enlaza PCGE modificado 2019; los códigos se mantienen sin mapear.
- [x] Está implementada la propuesta versionada por empresa como borradores, la vista de Administración y cálculos preliminares de fabricación/importación con decimal exacto. Se configuran drivers de reparto y condiciones delimitadas; los previews no modifican existencias, reservas, kardex, órdenes, facturas, obligaciones ni libro contable. No existe aprobación ordinaria ni se puede habilitar contabilización desde el `PUT`.
- [!] Incidente local: la migración anterior se aplicó solo a la demo; `camdix_erp` permanece intacta. Se hallaron 29 PAT (25 de usuario y 4 de plataforma), todos con propietario en la demo; se revocaron y `sessions` sigue vacía. El dump SQL no cifrado y su esquema restaurado contienen filas de autenticación. La revisión automática bloqueó la retirada exacta antes de ejecutarla; ambos artefactos siguen presentes, no se usaron para pruebas y no se intentó eludir el bloqueo.
- Se corrigió la guía: el preflight de PAT, sesiones, credenciales y PII es obligatorio antes del dump; `demo` no basta para clasificar. Las pruebas de política se ejecutaron contra la demo original con un PAT efímero y borrador dentro de transacción revertida, nunca contra el clon sensible.
- [x] PHP 8.3.37: pruebas dirigidas de política **11/11, 76 aserciones**; suite completa backend **496/496, 6.114 aserciones**. Frontend **26/26**, Playwright serial completo **201 aprobadas / 12 omitidas**; las 3 pruebas E2E de la nueva pantalla pasaron. ESLint, Vite build y Pint pasaron. E2E de esta pantalla es mockeada; no se afirma integración real React/API/MariaDB para ella.
- [x] `migrate:status` confirma que la nueva migración está `Ran` solo en la demo; en `camdix_erp` permanece `Pending`. No se ejecutaron migraciones generales ni destructivas.
- [ ] Falta aprobación profesional de la política por empresa, el catálogo PCGE íntegro verificado, mapeo de cuentas, moneda funcional, criterios definitivos de capacidad/WIP/merma/variaciones, tipos de cambio y asientos. No habilitar recepciones valorizadas ni contabilidad definitiva hasta completar esa revisión y sus pruebas InnoDB.
- Pendientes independientes: E2E real de endpoints contables sobre un esquema sintético aislado, aceptación manual con teclado/lector de pantalla, evaluación oficial CPE/SUNAT, revisión de PAT y controles de producción. Los tests SQLite validan reglas/rollback, no concurrencia InnoDB.
- Estado conservador: ERP **79%** / MVP navegable **98%**. No equivale a aceptación manual ni a cierre contable o productivo.
- Siguiente tarea concreta: completar y documentar la integración real de la API contable en la base sintética autorizada, con una verificación aislada y sin tocar `camdix_erp`; en paralelo, continuar compras/importación y fabricación no valorizada, manteniendo la aprobación especializada como bloqueo solo para los asientos y costos capitalizados.

## Verificacion real y respuesta al incidente — 2026-12-21

- [x] Se agrego `backend/tests/Support/mariadb_api_politica_contable_demo.php`, con preflight de PHP 8.3.37, entorno local, MariaDB 10.4.32, conexion inicial a `camdix_erp` solo de lectura y destino exacto `camdix_erp_demo_20261216_d4388109`.
- [x] Pasaron tres solicitudes Laravel reales contra MariaDB: GET de politica, PUT que crea un borrador y POST que previsualiza costos de importacion. El script creo un PAT temporal y un borrador dentro de una transaccion externa, revirtio ambas escrituras y confirmo que los conteos de PAT/politicas no cambiaron. No imprimio cuentas, tokens, IDs ni payloads.
- [x] Se revocaron los 29 PAT del esquema demo tras comprobar sus propietarios en tablas de la misma demo; `sessions` quedo vacia. No se tocaron `camdix_erp` ni otros esquemas.
- [!] La eliminacion del respaldo SQL exacto y del esquema de restauracion exacto sigue bloqueada: la revision automatica rechazo ambas acciones antes de ejecutarse. Los artefactos permanecen presentes fuera del repositorio y estan identificados en `docs/INCIDENTE_RESPALDO_DEMO_20261221.md`.
- No se ejecuto ninguna migracion en esta etapa. La migracion contable sigue `Pending` en `camdix_erp` y `Ran` en la demo original.
- Pendientes contables: aprobacion profesional de la politica, PCGE integro y mapeo verificado, moneda funcional, WIP/capacidad normal, mermas/variaciones, reglas de importacion y pruebas de concurrencia dedicadas. La contabilizacion definitiva y emision fiscal siguen deshabilitadas.
- Avance conservador sin cambio: ERP **79%** / MVP navegable **98%**; la E2E React completa contra endpoints reales MariaDB, la aceptacion manual y el cierre material del incidente siguen pendientes.
- Proximo paso funcional: disenar recibo de produccion preliminar segregado de los movimientos definitivos, y avanzar importaciones no capitalizables y otras tareas sin dependencia de aprobacion contable.

## Sistema transversal de formularios y modales — 2026-12-21

- Añadido `frontend/src/modal-system.css` para normalizar diálogos de maestros, compras, ventas, almacenes, tesorería, inventario, fabricación, contabilidad y administración: ancho de escritorio, vista móvil completa, cabecera y acciones sticky, formularios multicolumna y reducción de desplazamiento anidado.
- Añadido `frontend/src/ModalMaximizeButton.jsx` e integrado en el CRUD/documento común, diálogos de ventas y compras, roles, trazabilidad y operaciones complejas de tesorería y fórmulas de fabricación.
- Incorporadas convenciones permanentes a `AGENTS.md`. Playwright midió ancho, columnas, scroll horizontal, cabecera/acciones sticky y maximizar/restaurar en 1366×768, 1920×1080, 2560×1440 y móvil para formularios comunes, fórmula de producción y registro de cobros/pagos.
- Verificación final: `npm test` **26/26**; suite Playwright **202 aprobadas / 12 optativas omitidas** y la prueba dirigida de matriz de tesorería volvió a pasar tras ampliarla; ESLint, Vite build y `git diff --check` aprobados. Los tests de integración real optativos requieren servicios/fixtures externos al alcance de esta mejora visual.
- La aceptación manual con lector de pantalla y el recorrido visual individual de todos los formularios especializados siguen pendientes; no se modificaron permisos, contratos API ni reglas de negocio.
- El porcentaje del producto no cambia hasta pasar la matriz de pantalla y revisar accesibilidad de todas las rutas.

## Seguridad de dependencias y estado CPE — 2026-12-21

- `scripts/auditar-dependencias.ps1` aprobo la verificacion en linea con PHP 8.3.37: Composer sin advisories y cero vulnerabilidades en los lockfiles NPM de backend y frontend; no se instalaron ni actualizaron paquetes.
- Se verifico la pagina oficial de CPE de SUNAT. Publica reglas fechadas 17/12/2026, XSL UBL 2.1 fechado 17/11/2026 y XSD UBL 2.1 fechado 28/02/2022. La pagina de cambios 2027 describe nuevas restricciones y plazos; la RS 000143-2026/SUNAT posterga determinadas fechas. La descarga local de XLS/XSL/XSD no respondio en esta estacion, asi que no se valida ni se habilita emision fiscal real.
- No se genero un E2E de navegador con un PAT persistente: la revision automatica rechazo el comando de provisionar un token temporal antes de ejecutarlo. El E2E de API MariaDB en proceso ya aprobado sigue siendo la verificacion real disponible; no se intento una via alternativa.
- El cierre del incidente sigue limitado a la retirada del respaldo y clon exactos; PAT y sesiones de la demo original ya estan revocados. Ver `docs/INCIDENTE_RESPALDO_DEMO_20261221.md`.

## Avance de fabricacion - resultados preliminares - 2026-12-21

- Implementados GET/POST de resultados preliminares por orden y POST de reversion inmutable; acumulados limitados a cantidad objetivo, idempotencia por empresa, bloqueo empresa->orden y rollback transaccional.
- Anadi controles de permisos, contexto empresarial, respuesta de esquema no instalado y panel React en detalle de orden. No hay recepcion de inventario, movimiento de kardex, costeo, WIP, obligacion financiera, asiento ni liquidacion.
- Migracion aditiva `2026_12_21_120000_create_resultados_preliminares_produccion_tables.php` pendiente de instalar en MariaDB. No se ejecuto `migrate`; no se realizo prueba de concurrencia InnoDB para estas tablas.
- Verificacion con PHP 8.3.37: Feature 30/30 (396 aserciones) y suite completa 501/501 (6.190 aserciones). Frontend 26/26, Playwright 203 aprobadas / 12 optativas omitidas, ESLint, Vite build, Pint y `git diff --check` pasaron.
- Archivos principales: controlador, servicio, dos modelos, migracion, rutas, catalogo de permisos, pruebas Feature y panel React/E2E; convenciones de alcance agregadas a AGENTS.md.
- Pendientes: inspeccionar SQL sobre MariaDB en esquema autorizado y medir concurrencia con conexiones independientes antes de considerar instalado; costos de produccion, WIP, asientos y recepcion valorizada requieren politica profesional aprobada.
- Porcentaje estimado no cambia: ERP 79%, MVP navegable 98%; refleja cobertura funcional y no aceptacion manual ni preparacion productiva.
- Proxima tarea concreta: implementar seguimiento operativo de importaciones/embarques (referencias de transporte, proveedor y ETA, estado e historial), enlazado a compras existentes, sin reconocimiento de costos ni tramites aduaneros.
## Avance de compras/importaciones — 2026-12-21

- Terminado el seguimiento operativo de embarques enlazados a órdenes del mismo proveedor, con referencias de transporte, transportista opcional, ETA, estado, historial inmutable e idempotente y asociación de recepciones parciales/completas. Se agregaron permisos y pantalla React en Compras.
- Comprobaciones de seguridad: empresa desde contexto validado; IDs de órdenes/recepciones dentro de la empresa y expedientes; proveedor común; membresía activa; endpoint 404/422 uniforme para referencias ajenas; no admite `empresa_id` en payload; los movimientos de recepción se consultan y enlazan pero no se crean ni alteran.
- Migraciones aditivas `2026_12_21_133000_create_seguimientos_importacion_tables.php` y `2026_12_21_133100_grant_import_tracking_permissions.php` pendientes de MariaDB. No se ejecutó ninguna migración real ni se cambió `camdix_erp`.
- Feature dirigido `SeguimientoImportacionApiTest`: **8/8, 50 aserciones**; suite completa con PHP 8.3.37: **509/509, 6.260 aserciones**. Incluye auth, membresía desactivada, empresa falsificada, proveedor/empresa cruzados, permisos, replay idempotente, transición, asociación de recepción y rollback.
- Playwright completo: **204 aprobadas / 12 integraciones optativas omitidas**. E2E de importaciones confirma recorrido de UI, payload sin `empresa_id` y modales en 1366x768, 1920x1080, 2560x1440 y móvil. Frontend unitario 26/26, ESLint, Vite build, Pint y `git diff --check` aprobados.
- Pendientes: aplicar/inspeccionar DDL solo en un esquema MariaDB sintético previamente autorizado y medir concurrencia con conexiones independientes; construir exportación operativa si el plan la prioriza; trámites aduaneros y capitalización continúan sujetos a reglas legales/contables. Emisión fiscal permanece deshabilitada.
- Avance estimado sin cambio: ERP **79%**, MVP navegable **98%**; la cobertura técnica no implica aceptación manual ni preparación para producción.
- Próximo bloque: revisar tareas pendientes actuales del plan y avanzar una consulta/exportación operativa o una integración aislada que no requiera capitalización, sin tocar bases sensibles.

## Exportación operativa de importaciones — 2026-12-21

- Se añadió `GET /api/compras/embarques/exportar`, que reutiliza filtros de búsqueda/estado, exporta todo el resultado por bloques y requiere `compras.importaciones.ver` junto con `reportes.exportar`.
- Cada celda de texto se neutraliza con `CsvSeguro`; la consulta parte exclusivamente de la empresa validada por middleware y no permite cambiar el ámbito desde parámetros.
- React ofrece descarga con los filtros visibles. El E2E verifica descarga, filtros y permisos; la exportación sigue disponible como operación de lectura en modo solo lectura del plan.
- Verificación: Feature de importaciones 10/10 (71 aserciones); suite backend 511/511 (6.285 aserciones) con PHP 8.3.37; E2E dirigido 1/1; frontend unitario 26/26; ESLint, Vite build, Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se modificaron bases MariaDB. Los dos DDL aditivos del seguimiento continúan pendientes de comprobación en un esquema MariaDB aislado y autorizado.
- El avance estimado se mantiene en ERP 79% y MVP navegable 98%; no cambia la aceptación manual ni los bloqueos contables/fiscales.
- Próximo paso: escoger del plan una mejora independiente con respaldo de pruebas y que no requiera habilitar operaciones contables definitivas.

## Exportación operativa de mermas de fabricación — 2026-12-21

- Añadido `GET /api/fabricacion/mermas/exportar`, con el periodo inclusivo máximo de 366 días, aislamiento desde `empresa_actual`, rechazo de `empresa_id`, permisos simultáneos `fabricacion.ordenes.ver` y `reportes.exportar`, y lectura por bloques sin paginación de pantalla. El CSV neutraliza texto con `CsvSeguro` y no incluye snapshots de costos.
- La pantalla de fabricación descarga el historial con los filtros visibles y muestra errores de API de forma controlada. `apiBlob` anuncia aceptación de JSON y CSV para que auth y validación conserven respuestas JSON.
- Añadidas pruebas de exportación completa, fórmula CSV, aislamiento, rechazo de ámbito cliente, permisos y auth; E2E dirigido de Playwright verifica la descarga del blob y el rango filtrado con respuestas de API simuladas. No sustituye una E2E de Laravel/MariaDB real.
- PHP 8.3.37: suite backend **511/511 (6.300 aserciones)**; frontend **26/26**; E2E dirigido **1/1**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- Dos pruebas de reservas usaban fechas cercanas al día de expiración. Se robustecieron con margen temporal para afirmar realmente que el lote ya venció; se respeta que el lote siga utilizable durante su fecha de vencimiento y que la salida se bloquee después.
- No se ejecutaron migraciones ni se modificaron bases MariaDB. Sin cambio de porcentaje: ERP **79%** / MVP navegable **98%**; la aceptación manual, validación contable/tributaria y preparación productiva siguen separadas.
- Próxima tarea concreta: exportar el historial de resultados preliminares por orden con la misma separación explícita de costos y contabilización, y continuar luego con las brechas operativas no bloqueadas que marque el plan.
## Exportación del historial de resultados preliminares — 2026-12-21

- Se añadió `GET /api/fabricacion/ordenes/{orden}/resultados-preliminares/exportar` y la descarga desde la pantalla React de órdenes de producción.
- El CSV queda acotado a una orden de `empresa_actual`, requiere `fabricacion.ordenes.ver` más `reportes.exportar`, recorre todo el historial por bloques y neutraliza las celdas de texto. Incluye actor, fechas, observaciones y reversiones; excluye snapshots de costo, WIP y asientos.
- Feature valida aislamiento entre empresas, orden ajena, `empresa_id` enviado por cliente, permisos y fórmulas CSV. Playwright confirma la descarga, con API simulada.
- PHP 8.3.37: suite completa **512 pruebas / 6.329 aserciones**; Feature dirigida **1/1 (25 aserciones)**; frontend **26/26**; Playwright dirigida **1/1**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se modificaron bases MariaDB. ERP **79%** / MVP navegable **98%**, sin cambio de estimación.
- Próximo bloque: continuar una integración React/API o reporte operativo pendiente del plan; las verificaciones MariaDB deben usar un esquema aislado existente y compatible, y los costos capitalizados/asientos permanecen bloqueados por revisión profesional.

## Integración E2E real y cierre de pruebas — 2026-12-21

- La E2E real de órdenes de fabricación pasó **1/1** con Laravel y MariaDB 10.4.32 sobre el esquema aislado sintético `camdix_erp_concurrency_test_20261207_102010`. Los registros de prueba se conservaron; no se ejecutaron migraciones.
- La E2E real integral `laravel-integration.spec.js` pasó **1/1** en ese esquema, cubriendo onboarding, compras y recepciones, facturas de proveedor, ventas/devoluciones, cuentas por cobrar/pagar, cobranzas/pagos, apertura/cierre de caja y reportes. La prueba revoca su PAT con logout al terminar. Servidor temporal detenido.
- Playwright completo: **204 aprobadas, 12 omitidas (integraciones optativas), 0 fallidas**. Se acotó el botón CSV al historial de mermas tras incorporar otra exportación en la misma pantalla y se ajustó la prueba de foco para el nuevo control de maximizar diálogo.
- Verificación frontend: **26/26** pruebas unitarias, ESLint y Vite build aprobados. El bloque backend anterior se mantiene en **512/512 pruebas y 6.329 aserciones**; no cambió código backend en esta verificación.
- La exportación CSV de resultados preliminares tiene Feature y E2E Playwright simulada; no pudo validarse contra MariaDB porque su migración sigue pendiente. `migrate:status`/`migrate --pretend` fueron de solo lectura; no se aplicó DDL a ningún esquema.
- Sin cambio de estimación: ERP **79%** y MVP navegable **98%**. No representan aceptación manual ni preparación productiva. Persisten los bloqueos de validación contable, artefactos oficiales SUNAT, accesibilidad con lector de pantalla, seguridad/operación de producción y migraciones pendientes por destino.
- Próxima tarea concreta: continuar con una brecha operativa del plan que pueda implementarse y probarse sin reconocer importes capitalizables ni habilitar emisión fiscal; antes de cualquier E2E que requiera tablas nuevas, resolver de forma segura el preflight del esquema MariaDB aislado.

## Continuidad funcional: seleccion manual en consumo de fabricacion — 2026-12-21

- El consumo real de materiales ahora permite elegir lotes, y permite elegir series individuales para productos serializados, dentro del almacen y empresa activos. Sin eleccion manual conserva la asignacion FEFO/FIFO.
- El backend exige `inventario.lotes.seleccion_manual`, motivo, cantidad exacta, identidades disponibles del producto/almacen y una serie distinta por unidad entera. Rechaza identidades de otra empresa, series para productos no serializados y `empresa_id` del cliente. La seleccion forma parte de la clave idempotente.
- Se persiste auditoria de seleccion manual, usuario y motivo en los movimientos de lotes/series; movimientos inmutables y cambios de saldo/reserva/kardex permanecen dentro del servicio transaccional de inventario. No se modifica el promedio movil ni se liquida WIP.
- La migracion aditiva `2026_12_21_143000_add_auditoria_seleccion_manual_to_movimiento_inventario_series.php` agrega auditoria a movimientos de serie y FK compuesta de actor/membresia. No se ejecuto en MariaDB. Mientras no exista la columna, la seleccion individual de series responde 503 controlado; la asignacion automatica sigue disponible.
- Verificacion dirigida: `OrdenesProduccionPlanificacionApiTest` 34 pruebas / 474 aserciones; `fabricacion-reservas.spec.js` 8/8; la suite frontend 26/26, ESLint, Vite build y Pint pasaron en el checkpoint. La suite backend completa previa paso 515 pruebas / 6.368 aserciones antes de la ultima prueba de combinacion invalida; se repetira al integrar el siguiente bloque.
- Sin prueba MariaDB/InnoDB para esta migracion; SQLite no demuestra DDL ni concurrencia del motor. Mantener el avance conservador en ERP 79% / MVP 98% hasta completar el preflight aislado.
- Siguiente bloque independiente en curso: filtros y descarga CSV del historial de traslados en transito, preservando aislamiento y neutralizacion de formulas.

## Exportación de traslados en tránsito — 2026-12-21

- Se añadió `GET /api/inventario/transferencias-en-transito/exportar` con los filtros de estado, almacén, producto y búsqueda; exporta el resultado completo por bloques, no solo la página visible.
- La consulta parte de la relación de `empresa_actual`, rechaza `empresa_id` cliente, exige `inventario.ver` y `reportes.exportar`, y neutraliza contenido CSV potencialmente ejecutable.
- React ofrece filtros de servidor y descarga CSV con los valores aplicados.
- Verificación del bloque: Feature de traslados **10/10 (133 aserciones)**; PHPUnit completo **517/517 (6.418 aserciones)** con PHP 8.3.37; frontend **26/26**; Playwright completo **206 aprobadas / 12 integraciones optativas omitidas**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se modificaron esquemas MariaDB. La E2E real del flujo de exportación no se considera verificada: el intento anterior falló antes de llegar a la descarga por un selector ambiguo; se corrigió el selector, pero no se repitió la prueba contra MariaDB. En el esquema sintético aislado quedó un PAT de prueba; la revocación acotada fue rechazada por revisión automática antes de ejecutarse y no se intentó otra vía.
- Avance conservador sin cambio: ERP **79%** / MVP navegable **98%**.
- Siguiente: seleccionar una brecha concreta del plan que pueda verificarse de forma aislada. Mantener pendientes de DDL en MariaDB hasta preflight de destino y autorización aplicable; conservar bloqueadas contabilización definitiva, WIP capitalizado y emisión fiscal.

## Preflight de E2E real de traslados — 2026-12-21

- La verificación de solo lectura identificó el esquema sintético `camdix_erp_concurrency_test_20261207_102010` en MariaDB 10.4.32. `migrate:status` mostró siete migraciones pendientes ajenas a la exportación; no se ejecutó DDL.
- El intento de iniciar el servidor Laravel temporal y la E2E real corregida fue rechazado por revisión automática antes de ejecutarse. No se inició un servidor ni se lanzó Playwright, y no se buscó una vía alterna.
- Persiste un PAT ficticio de una E2E anterior en ese esquema. La revocación limitada ya había sido rechazada por revisión antes de ejecutarse; se conserva sin modificar y queda pendiente por el canal autorizado.
- La suite E2E ordinaria sigue en 206 aprobadas / 12 integraciones optativas omitidas. No cuenta como evidencia de que la exportación nueva llegó a Laravel/MariaDB.
## Exportación de terceros y modales de avances de fabricación — 2026-12-21

- Se añadió `GET /api/terceros/exportar`, con filtros `buscar`, `tipo` y `activo`, lectura por bloques del conjunto completo, neutralización CSV y autorización simultánea `terceros.ver` + `reportes.exportar`. El ámbito parte de `empresa_actual`; se rechaza `empresa_id` y las validaciones siguen en JSON.
- El CRUD React muestra la descarga solo con ambos permisos, conserva búsqueda/estado y no envía paginación ni contexto empresarial. E2E cubre descarga, filtros, bearer y ocultamiento sin permiso.
- En los diálogos de registro y reversión de resultados preliminares, Guardar/Cancelar permanecen visibles con el mismo patrón sticky que el resto de diálogos complejos; Playwright verifica escritorio y móvil.
- Verificación integrada: Feature de terceros **9/9 (77 aserciones)**; PHPUnit completo **519/519 (6.441 aserciones)**; frontend **26/26**; Playwright completo **208 aprobadas / 12 integraciones optativas omitidas**, incluyendo 2 E2E mock de terceros y la verificación del modal de fabricación; ESLint, Vite build, Pint y `git diff --check` aprobados.
- Sin migraciones ni DDL. ERP **79%** / MVP navegable **98%**, sin aumento por mejoras de exportación/UI.
- Pendientes: la E2E real del CSV de traslados no pudo ejecutarse porque la revisión automática bloqueó el inicio del servicio temporal antes de ejecutarlo; el PAT ficticio de la E2E anterior sigue pendiente por el mismo límite. No se eludió el bloqueo.

## Exportación de catálogo e inicio local — 2026-12-21

- El catálogo de productos y servicios incorpora exportación CSV completa con filtros de búsqueda, tipo, estado y control de existencias. El backend deriva el ámbito de `empresa_actual`, exige `productos.ver` y `reportes.exportar`, rechaza el contexto recibido y neutraliza fórmulas. La exportación omite `precio_compra_referencial`.
- React descarga el conjunto filtrado completo (no solo la página actual), reutiliza filtros visibles y oculta la acción cuando falta cualquiera de los permisos.
- El lanzador local verifica que los puertos API/Laravel Vite/React Vite 8000, 5174 y 5173 estén disponibles y devuelve un mensaje claro si alguno está ocupado. Hay pruebas para puertos libres/ocupados y el caso del lanzador.
- Verificación integrada: PHPUnit completo **521/521 (6.469 aserciones)**; `npm test` **26/26**; Playwright **210 aprobadas / 12 integraciones reales omitidas**; ESLint, Vite build, Pint `--test`, rutas, preflight PowerShell, `iniciar-desarrollo.ps1 -CheckOnly` y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se tocó MariaDB. El preview de costos de importación no se vinculó con embarques: no existe asociación API persistente ni drivers verificados por recepción.
- Avance conservador sin cambio: ERP **79%** / MVP navegable **98%**. La E2E real de exportación de traslados sigue pendiente por bloqueo antes de iniciar el servidor; el PAT ficticio preexistente permanece sin modificación.
- Siguiente tarea concreta: evaluar si el preview de costos de importación puede derivar líneas y bases verificables desde recepciones reales; no persistir costos, cambiar inventario ni asumir drivers que el esquema no contenga.

## Vista preliminar de importacion desde recepciones - 2026-12-21

- El preview de costos ahora puede tomar como destino las recepciones ya enlazadas a un embarque. El backend valida empresa, embarque, permiso y membresia; deriva cantidades desde el pivot con empresa y requiere una unidad comun. Rechaza devoluciones y drivers que carecen de evidencia.
- React ofrece seleccion de expediente solo con permiso, omite campos manuales al usar la fuente y descarta la seleccion/lista al cambiar de empresa.
- Verificacion: 13 pruebas Feature (104 aserciones); suite backend 524 pruebas (6.510 aserciones); frontend 26/26; Playwright 211 aprobadas / 12 integraciones MariaDB optativas omitidas, mas E2E dirigida de cambio de empresa (2/2); ESLint, build, Pint y Git check aprobados.
- Sin migraciones ni cambios MariaDB. El preview no guarda costos, no capitaliza inventario ni crea facturas, obligaciones o asientos. La contabilizacion definitiva y emision fiscal siguen bloqueadas.
- ERP 79% / MVP navegable 98%, sin incremento por una simulacion preliminar. Siguiente tarea: seguir con una brecha independiente verificable; no inventar drivers de importacion sin datos de origen.

## Selector remoto de embarques - 2026-12-21

- Se reemplazó la lista limitada a 100 embarques por búsqueda y paginación remotas reutilizando `SelectorRemoto`.
- El selector ahora incluye la empresa en su criterio de vigencia, oculta resultados de la consulta anterior durante cargas y se reinicia al cambiar de empresa. La alternativa sin fuente se muestra como simulación manual.
- E2E dirigida: 3/3; frontend unitario: 26/26; ESLint y Vite build: aprobados.
- Sin migraciones ni cambios MariaDB. ERP 79% / MVP navegable 98% permanece igual.
- Siguiente tarea: seguir con una brecha técnica independiente y verificable; no inferir bases de distribución de importaciones ausentes del esquema.

## Selector de órdenes para costos preliminares - 2026-12-22

- La vista de costos preliminares de fabricación ya no carga solo las primeras 100 órdenes: usa el selector remoto compartido con búsqueda y paginación.
- La empresa forma parte del contexto del selector. Al cambiar de empresa, la orden elegida, el resultado preliminar y cualquier error del cálculo anterior quedan ocultos; la solicitud no envía `empresa_id`.
- Verificación: E2E dirigido de producción/importaciones 7/7; Playwright completo 216 aprobadas / 12 integraciones reales opt-in omitidas; pruebas frontend 26/26; ESLint, Vite build y `git diff --check` aprobados.
- Sin cambios backend, migraciones ni escrituras MariaDB. ERP 79% / MVP navegable 98%, sin variación.
- Próximo punto: continuar una brecha verificable independiente; no deducir drivers aduaneros de valor, peso o volumen si las recepciones no contienen esos datos.

## Paginación del selector de órdenes de importación - 2026-12-22

- El modal de nuevos expedientes consulta órdenes aprobadas y parcialmente recibidas por separado con paginación del servidor (25 por estado), en vez de depender de las primeras 100.
- Conserva las órdenes marcadas al paginar o buscar; la validación de proveedor único se aplica entre todas las páginas y aparece un resumen accesible de la selección.
- Verificación: E2E de importaciones **1/1**, Playwright completo **216 aprobadas / 12 integraciones reales opt-in omitidas**, frontend **26/26**, ESLint, Vite build y `git diff --check` aprobados.
- No se tocó backend, esquema ni MariaDB. ERP 79% / MVP navegable 98% sigue igual.
- Próximo: seguir con un límite verificable de módulos comerciales/logísticos; drivers de importación sin fuente real permanecen fuera de alcance.

## Búsqueda paginada de órdenes para facturas de proveedor - 2026-12-22

- El formulario de facturas de proveedor ahora consulta órdenes recibidas y parcialmente recibidas con búsqueda por número/proveedor y páginas de 25 por estado. Se retiró la dependencia de cargar solamente 100 órdenes.
- La selección de órdenes adicionales conserva sus IDs y detalles al cambiar búsqueda o cargar páginas, mantiene la validación de proveedor/moneda y permite retirar cada orden desde un resumen accesible.
- E2E dirigido: **3/3**; pruebas frontend: **26/26**; suite Playwright: **217 aprobadas / 12 integraciones MariaDB optativas omitidas**; ESLint y Vite build aprobados; `git diff --check` aprobado. Pint no aplica: no se modificó PHP.
- Sin cambios backend, migraciones ni escrituras MariaDB. No se alteró el flujo de reconocimiento de cuentas por pagar.
- ERP **79%** / MVP navegable **98%**, sin cambio: corregir un límite de consulta de interfaz no acredita módulos ni aceptación de extremo a extremo.
- Próximo: revisar y corregir los selectores limitados a 100 clientes/proveedores en cobros y pagos, conservando la precarga de vencimientos y el contexto activo. Costos definitivos de importación, WIP y asientos siguen bloqueados por validación profesional.

## Búsqueda remota de clientes y proveedores en cobros/pagos - 2026-12-22

- Los formularios de cobro y pago usan `SelectorRemoto` para buscar clientes/proveedores en el API, sin limitar la elección a los primeros 100. La carga de vencimientos sigue filtrada por el tercero elegido y usa paginación propia.
- Se conservó la precarga desde vencimientos: el tercero del documento se muestra aun si no está en la página inicial del selector, y la cuota se vuelve a validar antes del registro.
- E2E dirigido de tesorería: **11/11**; Playwright completo: **218 aprobadas / 12 integraciones MariaDB optativas omitidas**; frontend **26/26**; ESLint y Vite build aprobados. Las pruebas verifican búsqueda para cobro/pago, selección del tercero y consulta de cartera sin `empresa_id`.
- Sin cambios backend, migraciones ni escrituras MariaDB. La política de obligaciones, aplicaciones y saldos no cambió.
- ERP **79%** / MVP navegable **98%**, sin cambio; sigue pendiente aceptación manual y E2E con MariaDB aislada.
- Próximo: revisar si los selectores de cajas, sesiones, cuentas bancarias y medios de pago necesitan paginación remota; quitar límites fijos que puedan impedir operaciones, sin cambiar permisos ni origen de fondos.

## Selectores remotos de origen en tesoreria - 2026-12-22

- [x] Sustituir precargas locales de cajas, sesiones abiertas, cuentas bancarias y medios de pago en el formulario de cobros/pagos por `SelectorRemoto` y busqueda/paginacion de servidor.
- [x] Filtrar la consulta de sesiones abiertas por la caja seleccionada y cambiar el contexto del selector al cambiar de caja.
- [x] Cubrir busqueda en los cuatro catalogos, seleccion de caja/sesion/cuenta/medio y ausencia de `empresa_id` enviado por React.
- Verificacion: PHPUnit con PHP 8.3 **524/524 (6.510 aserciones)**; E2E dirigida de tesoreria **13/13**; Playwright **219 aprobadas / 12 integraciones MariaDB opt-in omitidas**; frontend **26/26**; ESLint, Vite build y `git diff --check` aprobados. Pint no aplica porque no se modifico PHP.
- No hubo cambios de backend, migraciones, API financiera ni escrituras MariaDB. El origen se vuelve a validar en la API al registrar el movimiento.
- ERP **79%** / MVP navegable **98%**, sin cambio. Estas pruebas no sustituyen las integraciones reales MariaDB ni la aceptacion manual.
- Siguiente: continuar con el siguiente pendiente verificable de `PLAN_DESARROLLO.md`, empezando por las integraciones/contenciones reales que puedan ejecutarse de forma segura en un esquema aislado autorizado; conservar los bloqueos profesionales de contabilidad y SUNAT.

## Busqueda remota en conciliacion bancaria - 2026-12-22

- [x] Sustituir la precarga de 100 cuentas bancarias en conciliacion por `SelectorRemoto`, con busqueda/paginacion del servidor y contexto de empresa.
- [x] Retirar la dependencia del catalogo precargado para mostrar extractos; la API incluye la cuenta relacionada en sus resultados.
- [x] Mantener accesible el formulario cuando no hay cuentas activas y bloquear el registro hasta escoger una.
- Verificacion: E2E dirigida **4/4**; Playwright **220 aprobadas / 12 integraciones MariaDB opt-in omitidas**; frontend **26/26**; ESLint y Vite build aprobados. PHPUnit backend **524/524 (6.510 aserciones)** en esta sesion, sin cambios de backend; `git diff --check` aprobado. Pint no aplica.
- No se modifico el backend, el contrato de conciliacion, el esquema ni MariaDB.
- ERP **79%** / MVP navegable **98%**, sin cambio; las E2E MariaDB omitidas no cuentan como evidencia de integracion real.
- Siguiente: revisar los selectores de almacen de reservas, recepciones/despachos y otros formularios con `por_pagina=100`; priorizar un flujo completo sin alterar movimientos ni permisos.

## Busqueda remota de almacenes para recepciones y despachos - 2026-12-22

- [x] El formulario de recepcion/despacho carga el documento independientemente y busca almacenes activos con `SelectorRemoto`; deja de depender de una unica pagina de 100.
- [x] Mantener el formulario disponible cuando falla la consulta de almacenes, con reintento local del selector.
- [x] Conservar el reinicio de seleccion manual de lotes al cambiar el almacen de despacho y verificar que la solicitud no incluya `empresa_id`.
- Verificacion: E2E dirigida **6/6**; Playwright completo **220/232 aprobadas, 12 integraciones reales opt-in omitidas**; `npm test` **26/26**; ESLint y Vite build aprobados. `git diff --check` se ejecutara antes del commit. Pint no aplica: no se modifico PHP.
- No hay cambios de backend, permisos, API, migraciones ni MariaDB. ERP **79%** / MVP navegable **98%**, sin cambio.
- Siguiente pendiente localizado: el panel de reservas de pedidos y la consulta de Kardex todavia precargan hasta 100 almacenes/productos; sustituir esos catalogos por busqueda remota preservando el formulario y filtros aplicados.

## Busqueda paginada de almacenes en reservas y Kardex - 2026-12-22

- [x] El panel de reservas de pedidos consulta almacenes activos con `SelectorRemoto`; sus errores y reintentos quedan locales al selector y no bloquean la lectura de reservas/disponibilidades.
- [x] Kardex busca almacenes y productos inventariables con paginacion remota en vez de precargar 100; conserva objetos/etiquetas seleccionados en los filtros aplicados para impresion y exportacion.
- [x] Comprobar que las consultas de catalogo no incluyan `empresa_id`, mantengan `controla_existencias=1` para productos y pidan como maximo 25 filas por pagina.
- Verificacion: E2E dirigida **4/4**; Playwright completo **220/232 aprobadas y 12 integraciones MariaDB opt-in omitidas**; frontend **26/26**; ESLint y Vite build aprobados. `git diff --check` se ejecutara antes del commit; Pint no aplica.
- El backend devuelve `almacen_nombre` en disponibilidad de reservas y la UI usa ese campo; no hubo cambios backend, migraciones o escrituras MariaDB. ERP **79%** / MVP navegable **98%**, sin cambio.
- Siguiente: revisar catálogos locales aún limitados en funciones menos visibles del frontend; luego priorizar una integración MariaDB opt-in que pueda correrse con base aislada y configuración explícitamente autorizada.

## Busqueda remota de cajas para sesiones - 2026-12-22

- [x] Reemplazar la precarga de 100 cajas en historial/filtros y apertura de sesiones por `SelectorRemoto` con busqueda y pagina del servidor.
- [x] Separar la seleccion de caja de la carga de sesiones; el usuario escoge la moneda antes de registrar apertura y el tipo de cambio se inicializa segun esa caja.
- [x] Mantener filtro/impresion de sesiones y probar que consultas y apertura no incluyan `empresa_id`.
- Verificacion: E2E dirigida **3/3**; frontend **26/26**; ESLint y Vite build aprobados. `git diff --check` se ejecutara antes del commit.
- No se modifico backend, permisos, API, migraciones o MariaDB. La integracion E2E con MariaDB permanece opt-in.
- ERP **79%** / MVP navegable **98%**, sin cambio. Siguiente: revisar y corregir selectores de catalogos restantes que sigan sin paginacion remota, sin alterar escrituras o filtros funcionales.

## Filtros remotos del libro de tesoreria - 2026-12-22

- [x] Reemplazar la precarga fija de 100 cajas y cuentas bancarias en los filtros por `SelectorRemoto` con catalogos activos, busqueda y paginas de 25.
- [x] Mantener el nombre seleccionado en los filtros de impresion y enviar al listado/exportacion solo los campos de filtro aceptados por la API; las consultas omiten `empresa_id`.
- [x] E2E dirigida **3/3**: filtros remotos, orden de respuestas atrasadas y exportacion del libro.
- Verificaciones generales: frontend **26/26**, ESLint y Vite build aprobados; `git diff --check` aprobado. Sin cambios backend, permisos, migraciones ni MariaDB.
- ERP **79%** / MVP navegable **98%**; no cambia la estimacion ni acredita integracion real. Siguiente: revisar las cargas fijas de catalogos empresariales que quedan en formularios operativos de caja/banco y sustituirlas cuando puedan superar una pagina.

## Selectores remotos de origen para operaciones manuales y transferencias - 2026-12-22

- [x] Retirar la carga fija de 100 cajas, cuentas bancarias y sesiones de apertura de los formularios de ingreso/egreso manual y transferencia.
- [x] Buscar cajas/cuentas activas remotamente y consultar sesiones abiertas en el contexto de cada caja seleccionada; cambiar el origen reinicia el estado dependiente.
- [x] Conservar derivacion de moneda, tipos de cambio, exclusiones de cuentas iguales y payloads existentes; el backend mantiene validacion final.
- Verificacion dirigida Playwright **4/4** (operacion manual, transferencia PEN/USD, movil y fecha local); suite Playwright completa **223 aprobadas / 12 integraciones MariaDB opt-in omitidas**; pruebas frontend **26/26**, ESLint, Vite build y `git diff --check` aprobados.
- Sin cambios de backend, contratos API, permisos, migraciones o MariaDB. ERP **79%** / MVP navegable **98%**.

## Sesiones remotas para reversiones y reembolsos - 2026-12-22

- [x] Quitar la consulta global de hasta 100 sesiones al revertir transferencias; consultar cada caja original por separado y conservar la correspondencia de IDs de origen/destino.
- [x] Reversiones de movimientos manuales y de cobros/pagos, y reembolsos, usan `SelectorRemoto` filtrado por la caja de la operacion con estados de carga/error y reintento locales.
- [x] Prueba dirigida valida reintento por selector, consulta separada por cada caja y reembolso parcial; Playwright dirigida **4/4**.
- Las consultas existentes no incluyen `empresa_id`; la API autentica y vuelve a validar la caja y la sesion al escribir. Sin cambios de backend, permisos, contratos, migraciones o MariaDB.
- Suite Playwright completa **223 aprobadas / 12 integraciones MariaDB opt-in omitidas**; frontend **26/26**, ESLint, Vite build y `git diff --check` aprobados. ERP **79%** / MVP navegable **98%**.

## Portal SaaS: busqueda y paginacion de suscripciones - 2026-12-22

- [x] Cambiar el selector de empresa del portal de plataforma a `SelectorRemoto`, con busqueda y paginas de 25; el componente recibe explicitamente `session="plataforma"` y conserva separado el PAT empresarial.
- [x] Paginar el historial de suscripciones desde `/api/plataforma/suscripciones` a 25 por pagina; al cambiar empresa o pagina no se muestra el historial ni los metadatos anteriores.
- [x] E2E del portal **9/9**, frontend **26/26**, ESLint y Vite build aprobados. Playwright completo **223 aprobadas / 12 integraciones MariaDB opt-in omitidas**; tras ocultar metadatos obsoletos se repitio E2E dirigida **9/9**.
- No hubo cambios de backend, API, migraciones ni MariaDB. ERP permanece **79%** y MVP navegable **98%**; el porcentaje no aumenta por una mejora puntual de paginacion.
- Siguiente bloque: migrar el selector de formulas de las ordenes de fabricacion (hoy consulta hasta 100) a busqueda/paginacion remota; conservar la seleccion de version publicada y los permisos existentes.

## Selector de formulas de fabricacion paginado - 2026-12-22

- [x] Sustituir la consulta unica de hasta 100 formulas por `SelectorRemoto` con `activo=1`, busqueda y paginacion de 25; mantener el detalle de versiones publicadas por API.
- [x] Comprobar pagina 2, busqueda por codigo/nombre y seleccion de version publicada sin enviar `empresa_id`; al cambiar empresa se invalida la seleccion anterior y la busqueda nueva usa el contexto vigente.
- Verificacion: E2E dirigida de ordenes **1/1**, frontend **26/26**, ESLint y Vite build aprobados; suite Playwright completa **223 aprobadas / 12 integraciones MariaDB opt-in omitidas**.
- No hubo cambios backend, migraciones ni escrituras MariaDB. ERP **79%** / MVP navegable **98%**, sin incremento por la mejora de un selector.
- Siguiente: continuar con capacidades operativas independientes. La recepcion valorizada/WIP y los asientos definitivos siguen bloqueados por validacion profesional; importacion aduanera y emision fiscal requieren datos/reglas verificadas.

## Importaciones, contabilidad preliminar y reporte operativo de fabricacion - 2026-12-23

- Implementado seguimiento de gastos/documentos de referencia por expediente de importacion, con idempotencia y reparto preliminar por cantidad entre recepciones vinculadas. No crea facturas, cuentas por pagar, movimientos de inventario ni costo capitalizado.
- Implementados catalogo empresarial de cuentas manuales, periodos mensuales y vouchers editables en borrador con validacion de cuentas, fechas, equilibrio visible e idempotencia. No hay mapeo PCGE supuesto ni contabilizacion/publicacion definitiva.
- Implementados reporte paginado y exportacion CSV del avance operativo de fabricacion usando resultados persistidos, reservas, consumos y mermas. No representa WIP, costo ni ingreso de producto terminado a existencias.
- Migraciones nuevas: `2026_12_23_100000_create_gastos_importacion_preliminares_tables.php`, `2026_12_23_110000_create_contabilidad_preliminar_tables.php` y `2026_12_23_111000_grant_contabilidad_preliminar_permissions.php`. No se aplicaron en MariaDB; solo se ejercitaron en las pruebas con SQLite.
- Verificacion integrada: PHPUnit con PHP 8.3 **534 aprobadas / 6.704 aserciones**; Playwright **225 aprobadas / 12 integraciones MariaDB optativas omitidas**; unitarias frontend **26/26**; ESLint, Vite build, Pint y `git diff --check` aprobados. E2E dirigidas de importaciones, contabilidad y fabricacion **3/3**.
- No se ejecuto E2E React-Laravel-MariaDB ni concurrencia InnoDB para estas migraciones: no se identifico en esta ejecucion un destino MariaDB de pruebas aislado con preflight vigente y autorizacion de esquema. No se conecto a `camdix_erp`, a la demo ni a esquemas historicos.
- El estado del producto permanece ERP **79%** / MVP navegable **98%**: las pruebas Playwright usan API simulada y las migraciones nuevas aun no tienen evidencia de ejecucion en MariaDB aislada.
- Pendiente programable inmediato: reporte de balanza preliminar a partir de vouchers guardados, con separacion explicita de borradores y sin presentarla como estado financiero oficial. Pendiente de validacion profesional: reglas finales PCGE, WIP y contabilizacion definitiva. Pendiente externo: habilitar emision fiscal tras validar artefactos SUNAT vigentes.

## Balanza contable preliminar - 2026-12-23

- Se implemento la consulta y exportacion CSV de la balanza preliminar a partir de vouchers guardados en borrador. Agrupa importes exactos por cuenta y moneda, conserva descuadres y neutraliza formulas en celdas de texto.
- El reporte requiere permiso de consulta contable; la descarga requiere tambien exportacion. Filtra por periodo de la empresa activa y no publica saldos ni se presenta como reporte oficial. No se agregaron migraciones.
- Verificacion dirigida: **7 pruebas / 104 aserciones**, E2E de voucher + reporte + descarga **1/1**, frontend **26/26**, ESLint, Vite build, Pint y `git diff --check` aprobados. Regresion backend completa con PHP 8.3: **536 pruebas / 6.747 aserciones aprobadas**. Playwright completo mas reciente antes de esta ampliacion: **225 aprobadas / 12 integraciones MariaDB optativas omitidas**; la E2E modificada paso dirigida.
- Siguiente bloque programable: reporte de gastos/distribuciones de importacion persistidos por moneda, sin conversion ni capitalizacion. MariaDB aislada/E2E real para las migraciones del 23/12 sigue pendiente. ERP **79%** / MVP navegable **98%**.

## Resumen de gastos preliminares de importacion - 2026-12-23

- Se agrego consulta y exportacion CSV del resumen de gastos guardados por expediente, agrupado por moneda original, con cantidad de referencias, total referencial, total distribuido, diferencia, recepciones y consistencia.
- El endpoint usa el expediente de la empresa activa, rechaza `empresa_id`, exige permisos separados para consulta/exportacion y neutraliza texto peligroso en CSV. La pantalla del detalle muestra el resumen sin mezclar monedas ni convertir, capitalizar o modificar inventario.
- Sin migraciones ni escrituras financieras. Pruebas del modulo de importaciones **17/17 / 174 aserciones**; frontend E2E dirigida **1/1**; unitarias **26/26**, ESLint, Vite build, Pint y `git diff --check` aprobados. Rutas verificadas con middleware Sanctum, contexto y limites SaaS.
- Siguiente bloque identificado en el propio plan contable: configuracion de reglas de integracion guardadas solo como borradores/revision, sin activacion automatica ni publicacion. Los importes, contrapartidas finales y tratamiento PCGE seguiran sin asumirse ni ejecutarse.
- Pendientes: MariaDB aislada, E2E React-Laravel-MariaDB y concurrencia en las migraciones/operaciones nuevas del 23/12. No se conecto a MariaDB. ERP **79%** / MVP navegable **98%**.

## Reglas de integracion contable preliminares - 2026-12-23

- **Terminado:** API empresarial para listar, consultar, crear y editar reglas preliminares con codigo por empresa, modulo/evento de referencia y cuentas activas distintas del mismo tenant. No existe operacion de activacion, publicacion o generacion de vouchers; el estado queda `pendiente_validacion_profesional`.
- **Terminado:** permisos diferenciados de consulta/gestion; administrador, gerente y contabilidad gestionan, supervisor consulta. Se impide inactivar una cuenta mientras una regla preliminar la referencia.
- **Migraciones aditivas nuevas:** `2026_12_23_120000_create_reglas_integracion_contable_preliminares_table.php` y `2026_12_23_121000_grant_reglas_integracion_contable_permissions.php`. Se ejercitaron en SQLite mediante pruebas; no se ejecutaron en MariaDB.
- **Verificación cerrada:** PHPUnit completo **540/540, 6.853 aserciones**; Playwright **225 aprobadas / 12 integraciones reales opt-in omitidas**; unitarias frontend **26/26**; ESLint, Vite build, Pint y `git diff --check` aprobados. La E2E contable dirigida está incluida y pasó.
- **Bloqueado por criterio profesional:** conectar eventos comerciales a vouchers, definir PCGE y reglas de reconocimiento/valoración, activar reglas y contabilizar definitivamente.
- **Pruebas pendientes:** esquema MariaDB aislado autorizado, React-Laravel-MariaDB real y concurrencia InnoDB. No ejecutar estas migraciones en `camdix_erp`; no asumir que SQLite prueba bloqueos InnoDB.
- **Bloqueado externamente:** emisión fiscal real y validación integral de artefactos oficiales SUNAT. Continúan apagadas la contabilización definitiva y la recepción valorizada de producción.
- Avance no recalculado: ERP **79%** / MVP navegable **98%**. El alcance de este bloque no basta para aumentar el porcentaje global.

## Integracion MariaDB aislada y cierre del bloque preliminar - 2026-12-24

- **MariaDB aislada:** con PHP 8.3.37 de `D:\tools\php83\php.exe` y MariaDB XAMPP 10.4.32 se aplicaron las 93 migraciones no destructivas en los esquemas ficticios `camdix_erp_integration_test_20261224_0945` y `camdix_erp_concurrency_test_20261224_155500`; ambos quedaron con 139 tablas. No se modifico `camdix_erp` ni se hizo respaldo de datos cuya sensibilidad no estuviera verificada. En la base principal permanecen 27 migraciones pendientes.
- **Contabilidad:** reglas de integracion siguen en estado preliminar y sujetas a revision profesional. Se verifico API y UI real con MariaDB aislada; no se activan reglas ni se publican asientos.
- **Importaciones:** documentos de gasto se almacenan de forma privada, con limite de 10 MB, validacion de tipo y hash; el flujo real UI-API-MariaDB confirma aislamiento. No genera CxP, costo capitalizado ni asientos.
- **Fabricacion:** E2E real de resultados preliminares cubre avance parcial, reintento idempotente, rechazo de exceso, reversa trazable, bloqueo de cancelacion y ausencia de movimientos de stock/kardex. La recepcion valorizada permanece deshabilitada.
- **Integracion real:** pasaron las 14 especificaciones opt-in existentes, verificadas en la corrida inicial y mediante reintentos dirigidos de las cuatro que revelaron problemas de selectores, limitacion de pruebas o coordinacion InnoDB; la nueva E2E de resultados preliminares tambien paso dirigida. No afirmar una corrida unica y completamente verde de las 15.
- **Concurrencia:** la prueba InnoDB de cancelacion de fabricacion usa conexiones HTTP independientes y confirma serializacion observando consultas bloqueadas en `information_schema.PROCESSLIST`; SQLite no se considera prueba de concurrencia MariaDB.
- **Correccion de integracion:** el cierre de sesion de React usa POST para coincidir con el contrato Laravel; se corrigieron selectores obsoletos y la coordinacion de la prueba concurrente.
- **Verificaciones:** PHPUnit completo **543 pruebas / 6.923 aserciones**; frontend **26/26**, ESLint, Pint y Vite build aprobados; suite Playwright normal **225/240**, con **15 pruebas MariaDB opt-in omitidas** por no habilitar el modo de integración en esa corrida. Las 15 integraciones reales opt-in se verificaron por separado entre una corrida combinada y reintentos dirigidos; no se presenta como un único lote verde. `git diff --check` aprobado.
- **Migraciones:** tres migraciones nuevas de reglas contables, permisos y adjuntos de gastos quedaron `Ran` exclusivamente en los dos esquemas aislados. Ninguna se aplico a `camdix_erp`.
- **Bloqueos:** contabilizacion definitiva, WIP y recepcion valorizada esperan aprobacion profesional. Emision fiscal espera validacion oficial. Migraciones pendientes de la base principal requieren preflight de contenido sensible y respaldo restaurable; no forman parte de este cierre.
- Avance conservado: ERP **79%** / MVP navegable **98%**. La verificacion de estos flujos no autoriza aumentar la estimacion global.

## Cierre técnico de integración y nuevos flujos - 2026-12-24

- **Solicitudes de compra:** incorporadas con solicitud en borrador, detalle, envío, aprobación/rechazo y conversión idempotente a orden en borrador. No reserva existencias ni crea recepción o CxP. Se añadieron API, autorización, panel React, migración aditiva y pruebas.
- **Invitaciones empresariales:** flujo de un solo uso con token almacenado como hash, vencimiento, revocación, validación de correo, pertenencia/rol empresarial y límites SaaS; API, notificación, pantalla de gestión/aceptación, migración y pruebas. La entrega real requiere configurar un proveedor de correo; no se registran tokens en logs.
- **Activos fijos:** alta/consulta/edición descriptiva, transferencias, bajas/reversiones auditables e idempotentes y simulación versionada de depreciación. Se añadieron API, permisos, UI, migración y pruebas. La simulación no publica asientos ni cambia inventario.
- **Permisos:** la capacidad de depreciación se retiró del rol gerente y queda limitada a administrador/contabilidad de la empresa, además de respetar el permiso y módulo del plan.
- **MariaDB local:** camdix_erp, camdix_erp_release_test_20261224_191500 y camdix_erp_concurrency_test_20261224_193000 muestran 97 migraciones Ran / 0 Pending y 145 tablas cada uno. Los dos esquemas de prueba solo contienen fixtures ficticios/sintéticos y se conservaron. El lote de 31 migraciones de la base local se aplicó solo luego de verificar la restauración del respaldo y ausencia de DDL destructivo en el SQL pretend.
- **Pruebas:** PHPUnit 565/565 y 7,203 aserciones; unitarias frontend 26/26; Playwright general antes de sumar dos specs opt-in: 228 pasaron/15 omitidas. Las dos E2E nuevas pasaron 2/2 con MariaDB y se omitieron 2/2 sin opt-in; ESLint, Vite build, Pint con PHP 8.3.37 y git diff --check pasaron. Integraciones React-Laravel-MariaDB acumuladas: 17 aprobadas en tres corridas.
- **Cobertura por bloque nuevo:** solicitudes y activos tienen Feature/UI mock y E2E real MariaDB 2/2; invitaciones tienen Feature/UI mock. El E2E de entrega/aceptación real por correo queda pendiente de proveedor y buzón de pruebas.
- **Documentación:** matriz actualizada en MATRIZ_COBERTURA_FUNCIONAL.md; el checklist reemplaza el pendiente obsoleto de solicitudes con pasos reales para solicitudes, invitaciones y activos; PLAN_DESARROLLO.md registra el estado autoritativo de este cierre.
- **Indicadores:** la programación global no está al 100%; no se ha recalculado el porcentaje ERP. Quedan brechas programables identificadas en la matriz, además de validaciones contables/tributarias, aceptación manual y preparación productiva. Contabilización definitiva, recepción valorizada/WIP y emisión fiscal siguen bloqueadas.
- **Pendientes concretos:** E2E de correo de invitación con un proveedor/buzón de prueba; bloques funcionales parciales de MATRIZ_COBERTURA_FUNCIONAL.md; aceptación funcional manual con el usuario; lector de pantalla manual; validaciones contables/tributarias; servicios externos y despliegue solo con autorización.
## Integración real de solicitudes y activos fijos - 2026-12-24

- Se añadieron dos E2E opt-in nuevas y se ejecutaron contra Laravel y MariaDB 10.4.32 en camdix_erp_concurrency_test_20261224_193000 (97 migraciones Ran, 145 tablas). Ambas pasan: 2/2.
- Solicitudes: la UI crea/envía/aprueba, convierte a orden borrador, el reintento API devuelve la misma orden, y se verificó que no nazcan existencias ni CxP.
- Activos: onboarding, alta en React, lectura de lista/detalle, traslado vía API y simulación desde React en MariaDB; no publica depreciación.
- El E2E normal opt-in-off de las dos pruebas nuevas produce 2 omitidas de forma intencional. La suite general de 243 casos ejecutada antes de añadir estas dos specs pasó 228/243 con 15 opt-in omitidas.
- Integración real acumulada verificada: 14 pruebas no-plataforma del lote previo + estas 2 + 1 del portal SaaS, 17 aprobadas en tres corridas distintas. No es un único lote consolidado.
- La prueba de invitación real por correo no se ejecutó: no hay proveedor y buzón de prueba confirmado; MAIL_MAILER=array evita correo externo y no expone el token. Feature tests y E2E mock cubren API y aceptación funcional.
- Se corrigió el E2E de activos para no depender de un selector remoto sensible a la carga inicial: API crea/traslada y React consulta/simula. Los dos recorridos finales pasaron.

## Cierres de inventario, letras, distribución de importación y recuperación - 2026-12-24

- Se implementaron los cierres de período con snapshot versionado, hash, eventos de cierre/reapertura, motivo obligatorio, permisos, API y pantalla React. El servicio no modifica Kardex ni genera asientos.
- Se implementaron letras por cobrar y pagar ligadas a una cuota y a su saldo exacto, con idempotencia e historial de transiciones; no crean deuda ni movimientos de efectivo.
- El gasto preliminar de importación ahora puede distribuirse por cantidad o valor recibido. La moneda debe coincidir; no se capitalizan gastos ni se cambia el stock/CxP.
- Se añadieron recuperación/restablecimiento de contraseña y pantalla frontend. Los Feature/E2E usan mailer de pruebas; no se enviaron correos reales.
- Cinco migraciones aditivas se ejecutaron en `camdix_erp_release_test_20261224_191500`: 102 Ran, 0 Pending. Antes se confirmaron conteos cero para usuarios, PAT, empresas, terceros, tokens de recuperación y operadores de plataforma; respaldo restaurado y cotejado en `camdix_restoreverify_release_test_20261224_145900`. No se tocó `camdix_erp`.
- Pruebas dirigidas: **40/40, 325 aserciones**. Playwright UI/mock: **5/5**. Frontend unitario: **26/26**. ESLint, Vite build, Pint y `git diff --check` aprobados.
- **Integración real:** la E2E del cierre y el recorrido Laravel integral de compra/venta/importación/letra/cobranza/conciliación pasaron contra MariaDB aislada; evidencia exacta en la sección de cierre tardío de esta fecha.

## E2E real de cierres, letras e importaciones — 2026-12-24

- La E2E de cierre de inventario pasó **1/1** contra React, Laravel y MariaDB aislada; comprobó cierre, reapertura con motivo y eventos persistidos.
- La E2E integral `laravel-integration.spec.js` pasó **1/1** contra MariaDB aislada. Además del recorrido de compras, ventas, obligaciones, cobranza y conciliación, comprobó reparto preliminar de importación por valor recibido y registro/aceptación de letra sobre el saldo exacto de una cuota.
- `php artisan route:list --path=api --except-vendor` compiló correctamente y mostró **363 rutas**.
- La ejecución de PHPUnit completa y los checks consolidados se registrarán una vez que terminen; programación funcional sigue por debajo de 100%.

## Cierre real de notas de débito e importaciones — 2026-12-24

- Se incorporó la nota de débito comercial no fiscal con reversión trazable e inmutable. Agrega una cuota a la CxC ya existente y conserva documento, moneda y tipo de cambio; no duplica la deuda ni habilita emisión fiscal.
- Se incorporó liquidación preliminar versionada del expediente de importación, con distribución e importes no distribuidos visibles por moneda; no capitaliza existencias ni reconoce CxP.
- La protección de cierres de inventario se centralizó en los puntos de entrada y salida de `InventarioService`, rechazando movimientos cuya fecha efectiva caiga dentro de un período cerrado.
- La migración `2026_12_24_220000_create_notas_debito_venta_tables.php` se aplicó solamente a `camdix_erp_release_test_20261224_191500`: **104 Ran / 0 Pending**. `camdix_erp` no recibió esta migración.
- PHPUnit completo: **595 aprobadas, 7,478 aserciones**. Frontend unitario **26/26**; E2E mock dirigidas **2/2**. La E2E React–Laravel–MariaDB integral pasó **1/1** tras cubrir nota de débito/reversión y liquidación de importación. Build Vite pasó; ESLint/Pint/diff-check se validarán tras integrar el siguiente bloque.
- El porcentaje global no se recalculó: el ERP sigue por debajo del 100%. Próxima tarea programable en curso: centros de costo opcionales en comprobantes borrador, sin contabilización definitiva; siguen abiertos los pendientes de la matriz.

## Bloque de cierres, centros de costo y simulación de producción — 2026-12-24

- Inventario: se centralizó el bloqueo de movimientos efectivos en períodos cerrados; cierre y reapertura mantienen snapshots/versiones y eventos auditables, sin alterar Kardex ni contabilidad.
- Contabilidad preliminar: se añadieron centros de costo por empresa y asignación opcional a líneas de comprobante borrador, guardando snapshots; no se genera posting.
- Fabricación: API y panel registran simulaciones de costos/WIP versionadas e inmutables, con hashes e idempotencia. La simulación no ingresa producto terminado ni escribe inventario o asientos.
- Migraciones nuevas: `2026_12_24_221000_create_centros_costo_preliminares_table.php`, `2026_12_24_221100_grant_centros_costo_preliminares_permissions.php` y `2026_12_24_222000_create_simulaciones_costos_produccion_preliminares_table.php`. En el esquema aislado existente `camdix_erp_release_test_20261224_191500`, el estado de solo lectura fue **104 Ran / 3 Pending**; `migrate --pretend` mostró SQL para MariaDB. No se ejecutaron migraciones reales y no se modificó `camdix_erp`.
- Verificaciones: pruebas Feature dirigidas **93/93, 2,568 aserciones**; suite PHP **605/605, 7,612 aserciones** con PHP 8.3.37; frontend **26/26**; Playwright **234 aprobadas, 18 omitidas** (integraciones MariaDB opt-in no ejecutadas en esta corrida); ESLint, Vite build, Pint y `git diff --check` aprobados.
- Sigue pendiente ejecutar la E2E real de los centros de costo y snapshots de producción tras un preflight de datos y respaldo restaurable. La concurrencia MariaDB de las nuevas simulaciones tampoco se probó.
- Próxima etapa programable: reporte operativo de diferencias de cambio con filtros/exportación y pruebas, sin crear un mayor general ni asientos definitivos; después atender bonificaciones comerciales y las demás brechas explícitas de `MATRIZ_COBERTURA_FUNCIONAL.md`.

## Bloque de bonificaciones comerciales y diferencias cambiarias operativas — 2026-12-24

- Se separó la cantidad física, cobrable y bonificada en cotizaciones, pedidos, despachos, entregas de servicios, devoluciones y reversiones. La parte bonificada se mueve físicamente, pero no se factura ni genera CxC; las notas de crédito comerciales internas solo acreditan unidades cobrables previamente facturadas.
- Se añadió consulta y CSV de diferencias cambiarias operativas con filtros por fechas, paginación, permisos de fuente y aislamiento por empresa. Las reversiones se presentan como eventos aparte; no se genera mayor ni asiento contable.
- Migración aditiva creada: `2026_12_24_230000_add_cantidades_bonificadas_a_ventas.php`. No se ejecutó en MariaDB; queda pendiente verificar destino aislado, datos, respaldo restaurable y SQL antes de migrarla.
- Verificación: PHPUnit **614/614, 7,776 aserciones**; frontend **26/26**; Playwright **237/237 aprobadas, 18 omitidas (255 total)**. Las omitidas son integraciones reales opt-in de MariaDB. E2E dirigidas de bonus y FX, ESLint, Vite build, Pint y `git diff --check` aprobados.
- La primera corrida Playwright encontró ambigüedad de campos de fecha y contraste del estado de carga; ambos se corrigieron, se agregaron pruebas del límite de 366 días y la corrida completa posterior pasó.
- Cobertura estimada actualizada en la matriz: Comercial 84%, Tesorería/CxC/CxP 88%, Reportes 74%. Aprobación contable/tributaria, aceptación manual y preparación de producción siguen separados.
- **Siguiente tarea concreta:** ampliar la distribución preliminar de costos de importación por peso y volumen usando datos de producto explícitos, con snapshots por línea; rechazar la simulación cuando falte una base fiable. No capitalizar inventario, crear deuda ni contabilizar.

## Bloque de simulación contable, activos e importaciones — 2026-12-24

### Implementado

- Activos fijos: política versionada con porcentaje por período para escenario de saldo decreciente; conserva residual y horizonte, y sigue siendo simulación.
- Importaciones: peso unitario (kg) y volumen unitario (m³) explícitos en productos; reparto preliminar guarda snapshots por recepción/línea y rechaza datos faltantes, referencias de otra empresa o base total cero.
- Contabilidad: simulaciones hipotéticas de reglas pendientes de aprobación con cuentas activas del mismo tenant, bloqueo por empresa, versión/hash/idempotencia y líneas balanceadas guardadas como snapshot. No activa regla, crea voucher ni publica asientos.
- Prueba concurrente de cancelación de fabricación: el coordinador ahora inspecciona `INNODB_LOCK_WAITS` en vez de requerir dos sentencias `FOR UPDATE` visibles simultáneamente en `PROCESSLIST`.

### Archivos y migraciones

- API/controladores, servicios, modelos, rutas, formularios React y pruebas Feature/E2E para los tres bloques. La prueba de soporte de concurrencia fue ajustada.
- Migraciones nuevas: `2026_12_24_231500_add_tasa_periodica_porcentaje_to_politicas_depreciacion_activos.php`, `2026_12_24_232000_add_bases_fisicas_a_productos_y_distribuciones_importacion.php`, `2026_12_24_232000_create_simulaciones_integracion_contable_preliminares_table.php`.
- Ninguna migración de esta etapa se ejecutó en MariaDB.

### Verificación

- Pruebas dirigidas consolidadas de backend: **67 pruebas / 879 aserciones**; frontend unitario **26/26**; Pint y ESLint pasaron; build Vite pasó.
- Playwright dirigido de activos/importaciones/contabilidad: los agentes reportaron las pruebas mock aprobadas. Corrida Playwright integral actual todavía pendiente de cierre.
- La suite PHP 8.3 completa y los checks finales están ejecutándose; anotar su salida exacta al terminar. La carrera InnoDB sigue pendiente hasta usar el esquema aislado existente y verificar su identidad.

### Estado del proyecto

- Programación del ERP continúa por debajo de 100%; matriz por módulo actualizada en `MATRIZ_COBERTURA_FUNCIONAL.md`.
- Bloqueados por aprobación profesional: posting contable, WIP/recepción valorizada y liquidación definitiva. Emisión fiscal permanece deshabilitada por validación oficial pendiente.
- Aceptación manual, correo de prueba integrado y preparación productiva siguen separados de programación.
- Próxima acción: cerrar la corrida actual sin tocar MariaDB y completar el fixture de demo si el seeder existente admite estos datos; luego continuar con la brecha programable más alta pendiente en la matriz.

## Cierre de simulaciones de importacion, activos y contabilidad - 2026-12-24

- Suite backend con PHP 8.3.37: **628 pruebas aprobadas, 7,958 aserciones**. La corrida inicial detecto expectativas del seeder demo desactualizadas por el nuevo producto de peso/volumen; se actualizaron las pruebas y la suite completa paso.
- Suite frontend Playwright: **238 aprobadas, 18 omitidas** (E2E opt-in con dependencias MariaDB/servicios). Las pruebas unitarias frontend pasaron **26/26**; ESLint, build Vite y Pint pasaron.
- La E2E de concurrencia de cancelacion de fabricacion paso **1/1** en MariaDB 10.4.32 aislada, con InnoDB y dos solicitudes/procesos que contienden por el bloqueo de la empresa. Esto no convierte SQLite en una prueba de concurrencia.
- La conexion MariaDB aislada de integracion tiene **97 Ran / 14 Pending**. Las tres migraciones nuevas de depreciacion, medidas fisicas y simulaciones contables permanecen pendientes y no fueron aplicadas.
- Un escaneo de patrones de secretos sobre archivos cambiados, excluyendo `.env`, no encontro claves privadas ni patrones conocidos de tokens. `gitleaks` no esta instalado; el escaneo alternativo no imprime valores.
- El seeder de demo ahora verifica la configuracion reservada de producto fisico y escenarios preliminares; no crea usuarios ni movimientos financieros para estos casos.
- Programacion funcional sigue **por debajo del 100%**. Continuan pendientes: otras capacidades de los modulos parciales en la matriz, aprobacion profesional contable/tributaria, aceptacion manual y preparacion productiva. La etiqueta historica `v0.1.0-rc.1` permanece intacta.
- Proxima tarea: tomar la siguiente brecha programable de `MATRIZ_COBERTURA_FUNCIONAL.md`; no aplicar DDL a `camdix_erp` ni a otros esquemas sin el preflight, clasificacion de datos y respaldo restaurable exigidos.

## Politica versionada para escenarios preliminares de produccion - 2026-12-24

- Se habilito guardar la politica de produccion de la empresa en versiones borrador. La simulacion ahora consume la version y registra su configuracion exacta.
- Se pueden comparar absorcion, capacidad normal, WIP por etapa, clasificacion de mermas y variaciones. Las opciones alternativas de sensibilidad aparecen como solo analisis; no se declararon aprobadas.
- El pool de costos de la vista previa se corrigio para sumar costos fijos y anormales antes de excluir la porcion no asignada/anormal. La salida muestra escenarios y snapshots, nunca asientos ni recepcion valorizada.
- Verificacion dirigida: **50 pruebas / 590 aserciones**; Playwright dirigida de politica **1/1** reportada por el agente; frontend unitario **26/26**, ESLint, Vite build y Pint aprobados. La suite backend completa y la corrida amplia de Playwright se estan cerrando.
- No se modifico esquema ni se creo migracion. Se mantienen los bloqueos de aprobacion contable profesional, posting definitivo y stock valorizado.

### Verificacion final de politica preliminar de produccion

- PHPUnit completo despues del cambio: **632 aprobadas, 7,983 aserciones**.
- `auth-company-dashboard.spec.js`: 197 casos pasaron en la corrida amplia; tres fallaron por selector ambiguo agregado al menu de politicas. Se hizo exacto el selector y los tres casos se repitieron: **3/3 aprobados** (200 casos cubiertos en total; el archivo completo no se repitio despues del ajuste).
- npm test 26/26, ESLint, Vite build, Pint y `git diff --check` pasaron.
- Sin migracion ni posting; quedan pendientes aprobaciones contables profesionales, aceptacion manual y brechas restantes de la matriz.

## Escenarios preliminares configurables de importación — 2026-12-24

- La política empresarial versionada ahora permite definir bases de distribución habilitadas y predeterminadas, conceptos de costo directamente atribuibles, análisis de tributos no recuperables, almacenamiento necesario previo a una etapa posterior y tratamiento de otros costos.
- El cálculo respeta la lista de bases de distribución permitidas y devuelve un snapshot exacto de configuración/version. Las listas reemplazan defaults completos, incluidos arrays vacíos deliberados.
- Tributo recuperable queda siempre fuera del costo preliminar. El tipo de cambio mantiene la tasa histórica por concepto/fecha ingresados. Ninguna opción activa capitalización, crea CxP/asiento o modifica inventario.
- Pruebas dirigidas: **14 pruebas / 108 aserciones**. Playwright dirigida: **1/1**. Suite completa: **634/634 pruebas / 8,021 aserciones**. Frontend: **26/26**; ESLint, Vite build, Pint y `git diff --check` pasaron.
- No se añadieron migraciones. Continúan pendientes la decisión contable profesional sobre importaciones, la capitalización y su conexión definitiva con factura/CxP e inventario, además de las otras brechas de la matriz.
- Próxima tarea: escoger una brecha programable restante de la matriz y completarla con API, permisos, frontend y pruebas, sin duplicar flujos existentes.

## Reporte y exportacion del historial de conteos - 2026-12-24

- La brecha encontrada en inventario fisico era de consulta: el registro/aprobacion/conciliacion ya existian, pero el historial solo filtraba por estado y no tenia descarga completa.
- La API ahora filtra conteos por estado, almacen, producto y rango de fechas; el CSV incluye cantidades de sistema/contadas, diferencia decimal exacta, estado, responsables, observacion y snapshots de lotes/series.
- Exportacion autorizada por `inventario.ver` y `reportes.exportar`. Se valida que el cliente no envie empresa_id ni paginacion para evitar contexto arbitrario o descargas parciales. La consulta parte de la relacion de `empresa_actual`; los campos textuales pasan por `CsvSeguro`.
- La UI agrega filtros accesibles de fecha y exportacion con estado de carga/error. No cambia stock ni reglas de aprobacion.
- Pruebas: `InventarioApiTest` 26 aprobadas/219 aserciones; `ConteoTrazableInventarioTest` 9/77; Playwright dirigida 1/1; ESLint y Vite build aprobados. No se requirio migracion.
- La cobertura de inventario queda en 94%; valorizacion del cierre, fecha efectiva retroactiva y transicion de existencias historicas siguen pendientes/bloqueadas segun matriz.
## Cierre verificado — 2026-12-24

- Se completó el reporte de conteos físicos con filtros/exportación, la vista preliminar de depreciación de cartera y la presentación financiera preliminar de comprobantes en borrador. Las funciones conectan API y frontend y respetan permisos y empresa activa.
- Validación final backend: **642 pruebas aprobadas, 8,188 aserciones** con PHP 8.3.37. Frontend: **26/26**; ESLint y build Vite aprobados; Pint y `git diff --check` aprobados.
- E2E UI dirigidas de inventario, activos y presentación financiera: **1/1 cada una**. La nueva presentación financiera también pasó **1/1 E2E real** contra Laravel y MariaDB aislada; el total verificado llega a 19 casos reales únicos en corridas seriales, no en una sola corrida final de todos los specs.
- MariaDB local: `camdix_restoreverify_cierre_20261224_190922_2` tiene **112 migraciones aplicadas / 0 pendientes**. `camdix_erp` permanece en **97 aplicadas / 15 pendientes**; no se ejecutaron migraciones en la base principal.
- Se conserva la etiqueta `v0.1.0-rc.1`. El bloque quedó en commits locales `97c8626` y `cafa031`; el árbol de trabajo está limpio y no se hizo push.
- La programación funcional permanece por debajo del 100%. Aprobación contable profesional, validación tributaria/SUNAT, aceptación manual y preparación productiva continúan como indicadores separados.

## Bloques funcionales locales — 2026-12-25

- Compras: anulación con motivo e idempotencia para factura proveedor en borrador; no permite anular facturas confirmadas ni genera CxP/stock.
- Importaciones: documentos y adjuntos privados para expedientes, con eventos de seguimiento inmutables y vínculos acotados a la empresa activa.
- Contabilidad preliminar: cancelación auditada de voucher borrador y reapertura auditada de período, sin posting definitivo.
- Fabricación: reportes de consumos comparan diferencias por material/unidad. Tesorería: una caja con sesión abierta no se puede desactivar; la carrera apertura/desactivación se probó con dos conexiones InnoDB.
- Migraciones: `camdix_erp` quedó **115 Ran / 2 Pending**: tabla de anulaciones y concesión de permisos nuevos. Ambas se aplicaron en el esquema aislado verificado (**117 Ran / 0 Pending**). No se ejecutó DDL en la base principal; falta preflight y respaldo restaurable específicos de esos cambios.
- Evidencia PHP final: **659/659, 8,432 aserciones**; `FacturasProveedorApiTest` **13/13 (96 aserciones)**. E2E real comercial, contabilidad, caja concurrencia, cierres y fabricación pasaron en repeticiones dirigidas. Playwright completo: **241 pass / 20 opt-in skip / 1 fallo flaky**; el caso pasó aislado. La tanda real consolidada fue 18/20 y los dos fallos pasaron al repetirse dirigidos; no se registra 20/20 como corrida consolidada.
- Estimación de programación por módulo y bloqueos: consultar `MATRIZ_COBERTURA_FUNCIONAL.md`. La aceptación manual, aprobación contable, validación fiscal oficial y preparación productiva son indicadores separados.
- Siguiente: cerrar la suite PHP y calidad de este bloque, revisar staging y crear commits locales. Mantener pendiente la migración de la base principal hasta completar el preflight específico. No declarar 100% si quedan brechas programables en la matriz.

## Validación XML UBL Invoice 2.1 — 2026-12-25

- API y UI permiten cargar un XML y validar su estructura con XSD Invoice 2.1 local. El archivo no se persiste ni se comunica a SUNAT/OSE; esta función no crea comprobante fiscal, cuenta por cobrar ni estado de emisión.
- XSD y 13 dependencias provienen del paquete SUNAT SFS 2.8. `manifest.json` fija hash de origen, rutas y SHA-256 individuales. El ZIP XSD dedicado respondió HTTP 403 y no se incorporó. Solo se conservan 2.84 MB de esquemas requeridos.
- La ruta usa Sanctum, contexto `empresa_actual` y permiso existente de lectura; límite 5 MB, rechazo DTD/ENTITY, `LIBXML_NONET`, búsqueda tenant-scoped y checksums fail-closed. La respuesta declara solo validez estructural y máximo 100 hallazgos genéricos.
- Sin migración ni escritura en base. `camdix_erp`: 115 Ran / 2 Pending.
- Verificación: Feature **17/17 (336 aserciones)**; suite backend **664/664 (8,500)** con PHP 8.3.37; Playwright dirigida **1/1**; frontend **26/26**, ESLint, build Vite, Pint y `git diff --check` aprobados. `route:list -v` muestra auth:sanctum antes de `EstablecerContextoEmpresa`.
- El porcentaje de programación de facturación se actualiza de 35% a **38%** por el alcance acotado del validador estructural; no cambia el porcentaje ERP global ni declara terminado el módulo fiscal.
- Siguiente: continuar con otra brecha independiente de la matriz. El ZIP XSL 2.1 oficial enlazado por SUNAT respondió HTTP 403 al descargar; no se pudo verificar bytes ni semántica y no se incorporó. Además, el flujo no conserva un XML UBL tenant-scoped que pueda transformarse. El XSL queda bloqueado por evidencia del artefacto y el generador de XML todavía necesita una etapa separada con mapas oficiales verificados. La fecha retroactiva requiere replay/versionado de inventario y no debe implementarse como un campo aislado.

## Cierre de migraciones y E2E MariaDB aislada - 2026-12-25

- **Base principal:** `camdix_erp` quedo en 117 Ran / 0 Pending. Se aplicaron unicamente `2026_12_25_040000_create_anulaciones_facturas_proveedor_table` y `2026_12_25_050000_grant_borrador_cancellation_permissions`, individualmente, luego del preflight autorizado. No se uso migrate:fresh, db:wipe ni rollback.
- **Respaldo:** `D:\CAMDIX-ERP\backups\camdix_erp_pre_anulaciones_20261225_3837eaa5.sql` (332,814 bytes; SHA-256 `25CC0941F680A17150243DD0E33294976D72BB11F66F818845BA2282F18932CF`). La restauracion se verifico en `camdix_restoreverify_anulaciones_20261225_3837eaa5` con estado pre-migracion 115/0 y recuentos cotejados; se conserva el respaldo y el esquema de verificacion.
- **E2E:** los 20 casos de 19 archivos opt-in aprobaron (20/20) en ocho tandas seriales sobre `camdix_erp_concurrency_test_20261225_a917c2e4`, con dos servidores para carreras y `--trace=off`. No se relajo el throttle de registro. Se mantienen los fixtures ficticios y los esquemas aislados; no se limpiaron.
- **Verificacion:** PHP 8.3.37 ejecuto la suite backend completa (664/664, 8,500 aserciones); frontend unitario 26/26. Se confirmo `git status` limpio antes de esta actualizacion. La E2E incluye React, Laravel y MariaDB/InnoDB reales.
- **Cobertura y limites:** no se subieron porcentajes por el volumen de pruebas. Continua pendiente el replay/versionado integral de movimientos efectivos retroactivos; un campo aislado no es seguro por impactos en promedio ponderado, cierres, lotes, series y snapshots de produccion. La recepcion valorizada/WIP definitivo y el posting requieren aprobacion profesional; emision fiscal y artefactos oficiales siguen bloqueados. El MVP/ERP no se declara al 100%.
- **Continuacion concreta:** disenar el ledger versionado/replay de inventario con pruebas de orden, promedio movil, lotes/series y periodos cerrados; ejecutar en esquema aislado. En paralelo, ampliar validacion fiscal solo con artefactos SUNAT descargables, versionados y verificables. Aceptacion funcional manual y preparacion productiva permanecen aparte.

## Replay retroactivo y versionado de inventario - 2026-12-26

- Implementado flujo de candidatos, simulacion, comparacion y aplicacion versionada por empresa/producto/almacen; orden estable por fecha efectiva e ID; costo promedio ponderado movil y rechazo de saldo negativo historico.
- Los lectores de existencias, reportes y Kardex resuelven la proyeccion activa. La operacion original y sus asignaciones de lote/serie permanecen intactas. Los impactos sobre ventas, transferencias, devoluciones y fabricacion se reportan sin tocar asientos definitivos ni snapshots profesionales.
- El servicio valida periodos cerrados, lotes/series/vencimientos, hash de simulacion, idempotencia, bloqueo de empresa y publicacion atomica. UI React incluye filtros, simulacion, diferencias y confirmacion por permisos.
- PHP 8.3.37: suite completa 685/685 (8,614 aserciones). Frontend 26/26, build Vite aprobado, Pint --test aprobado y git diff --check aprobado. E2E real React-Laravel-MariaDB 1/1; prueba MariaDB/InnoDB de dos procesos/conexiones aprobada. Playwright general completa: 244 aprobadas / 21 omitidas (integraciones opt-in, probadas por separado cuando corresponden). ESLint final tambien aprobado.
- camdix_erp permanece en 117 Ran / 2 Pending: las migraciones 2026_12_26_010000_create_versioned_inventory_recalculations y 2026_12_26_090000_grant_inventario_recalculos_permissions. No se aplicaron a la base principal.
- camdix_erp_concurrency_test_20261226_recalculo_83c1: 119 Ran / 0 Pending, con fixtures ficticios preservados. El intento previo camdix_erp_concurrency_test_20261226_recalculo_7f4b dejo DDL parcial al fallar una definicion de timestamp; permanece intacto, sin uso ni limpieza automatica.
- Cierre de calidad posterior: Playwright general 244 aprobadas / 21 omitidas; ESLint repetido después de Playwright, Pint y diff-check aprobados.
- Siguiente programacion: retomar las filas parciales reales de la matriz, priorizando la mas independiente de aprobacion profesional. Mantener los bloqueos de contabilidad definitiva y emision fiscal.

## Consulta de historial de recálculos - 2026-12-26

- Se añadieron GET /api/inventario/recalculos y GET /api/inventario/recalculos/{recalculo}, ambos con auth:sanctum, empresa.contexto y permiso de simulación. Listado paginado por versión con filtros producto/almacén/fecha; detalle paginado tenant-scoped con actor, motivo, hash, documentos y snapshots valorizados inmutables.
- La vista ahora muestra versiones activas, históricas o parciales y detalle de las líneas; la navegación de páginas mantiene separada la carga de candidatos y descarta peticiones tardías.
- Pruebas posteriores: recalculación dirigida **14/14 (88 aserciones)**; UI mock **2/2**; E2E real React-Laravel-MariaDB **1/1**; frontend **26/26**, ESLint, build Vite y Pint aprobados. Se está cerrando una nueva corrida completa PHP/Playwright y sus resultados se añadirán en esta entrada.
- Sin nuevas migraciones. camdix_erp sigue **117 Ran / 2 Pending**; no se tocó la base principal.

## Cierre del historial consultable de recálculos - 2026-12-26

- Se completó la lista y detalle paginados del historial de proyecciones. Ambos endpoints exigen Sanctum, empresa activa validada y permiso; los filtros y la resolución de detalles se limitan a esa empresa.
- Pruebas consolidadas con PHP 8.3.37: **688 aprobadas, 8,651 aserciones**. Frontend **26/26**; Playwright **244 aprobadas / 21 omitidas** (las omitidas requieren servicios o esquemas optativos); E2E real del historial **1/1**; concurrencia MariaDB/InnoDB de dos procesos **aprobada**. ESLint, Vite build, Pint y validación Git pasaron.
- camdix_erp permanece **117 Ran / 2 Pending**, ambas migraciones del replay. El esquema ficticio aislado camdix_erp_concurrency_test_20261226_recalculo_83c1 está **119 Ran / 0 Pending**. No se ejecutó DDL en la base principal.
- El replay de inventario queda cubierto por el flujo y su consulta histórica; no actualiza contabilidad definitiva ni snapshots de fabricación. La aceptación funcional manual y los bloqueos profesionales/fiscales siguen separados del cierre de programación.
- Siguiente: continuar con brechas programables verificables de la matriz; no declarar el ERP 100% mientras permanezcan filas parciales.

## Validación estructural de notas UBL 2.1 - 2026-12-26

- El validador de preparación electrónica ahora admite Invoice, CreditNote y DebitNote por raíz y namespace. Invoice usa su set local SFS 2.8; CreditNote y DebitNote usan los XSD normativos UBL 2.1 de OASIS. Las dependencias se retienen localmente con manifiesto/checksum y la validación no necesita red.
- La API conserva el límite de 5 MB, rechazo DTD/ENTITY y manejo en memoria. No almacena XML, no altera CxC/documentos, no firma ni transmite, y reporta emisión fiscal deshabilitada.
- Pruebas dirigidas: DocumentosFinancierosVentaApiTest **20/20 (380 aserciones)**; Playwright del panel **1/1**. Aún falta cerrar la suite backend/frontend consolidada posterior a este bloque.
- El catálogo completo de reglas SUNAT, XSL, firmas/certificados, CDR y transmisión continúa bloqueado por validación tributaria y artefactos/proveedores; XSD OASIS no se presenta como validación SUNAT.

## Regresión integrada posterior a UBL de notas - 2026-12-26

- Suite backend con PHP 8.3.37: **691 aprobadas, 8,695 aserciones**.
- Frontend unitario: **26/26**; Playwright: **244 aprobadas / 21 omitidas** (integraciones opt-in que requieren entornos aislados); ESLint, build Vite, Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones en MariaDB principal: `camdix_erp` continúa **117 Ran / 2 Pending**, ambas migraciones aditivas del replay. El esquema aislado del replay conserva **119 Ran / 0 Pending**.
- Estado: validación XSD estructural de Invoice/CreditNote/DebitNote implementada, sin almacenamiento ni emisión. No implica conformidad SUNAT. El ERP conserva pendientes funcionales y profesionales de la matriz; no se declara 100%.

## Instalación local del replay y verificación MariaDB - 2026-12-26

- `camdix_erp` se clasificó sin imprimir datos: 161 tablas, 210 filas; `users`, PAT, recuperación, empresas, membresías, plataforma y sesiones sin registros. Como una fila de caché no se inspeccionó y el esquema global conserva configuración/permisos, se cifró el respaldo con DPAPI CurrentUser; el SQL en claro solo se mantuvo en memoria.
- Se generó `D:\CAMDIX-ERP\backups\camdix_erp_pre_replay_20261226_214113_0ce398b2.sql.dpapi` (SHA-256 cifrado `a2118f6d651e709a30030ca90c3db74db122e631e1f16b653d100e7a1d5a5f97`). El roundtrip DPAPI coincidió y se restauró en el esquema nuevo `camdix_restoreverify_replay_20261226_0ce398b2`; 161 tablas y todos sus conteos coincidieron, total 210 filas. Ambos artefactos se conservan fuera de Git.
- `migrate --pretend` revisó las dos rutas autorizadas. Se aplicaron individualmente `2026_12_26_010000_create_versioned_inventory_recalculations.php` y `2026_12_26_090000_grant_inventario_recalculos_permissions.php` a `camdix_erp`; `migrate:status` terminó **119 Ran / 0 Pending**.
- Verificación SQL: `fecha_efectiva` es `DATETIME NULL`; existen las tres tablas de recálculo, cinco índices esperados, nueve claves foráneas y los dos permisos del módulo con guard `web`.
- La suite backend completa volvió a correr con PHP 8.3.37 después de la migración: **691 aprobadas, 8,695 aserciones**, sin fallos.

## Actualización segura de la demo local - 2026-12-26

- `camdix_erp_demo_20261216_d4388109` tenía 36 migraciones pendientes. Tras `migrate --pretend`, se aplicaron aditivamente; el pretend no encontró `DROP`, `TRUNCATE` ni borrado de tablas de negocio. Quedó en **119 Ran / 0 Pending**.
- Se protegió el respaldo con DPAPI CurrentUser antes de persistirlo: `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_pending_20261226_215018_994480a8.sql.dpapi`, SHA-256 cifrado `410b95caa72694ef685148fca8cd2f76f2260c1398aa36bbf0031dc92f7ecaf2`. El roundtrip se cotejó y el restore de lectura en `camdix_restoreverify_demo_20261226_994480a8` coincidió en 125 tablas y 7,881 filas.
- No se volvió a ejecutar el seeder ni se rotaron credenciales, para conservar los fixtures existentes. El respaldo y el esquema de verificación quedan fuera de Git y se conservan.
- No se ejecutaron E2E persistentes contra la demo; las pruebas de navegador con escrituras deben continuar sobre esquemas aislados habilitados para E2E.

## Candidata técnica local — 2026-12-26

- Se prepara la etiqueta local **`v0.1.0-rc.2`** en `main` sobre el cierre verificado de esta sesión; `v0.1.0-rc.1` no se mueve ni se reemplaza.
- Criterios técnicos observados: backend 691/691 (8,695 aserciones), frontend 26/26, Playwright 244 aprobadas/21 omitidas, Pint, ESLint y build aprobados; las tres bases locales comprobadas tienen 119 migraciones aplicadas y 0 pendientes.
- Esta candidata no significa programación total, aceptación manual ni aptitud productiva. La corrida general omitió 21 pruebas optativas; las que cuentan con ejecuciones reales separadas están documentadas individualmente y las restantes no se consideran aprobadas. También siguen pendientes lector de pantalla, autorizaciones contables/tributarias, artefactos/proveedores externos y TLS/dominio/monitoreo. Emisión fiscal y contabilización definitiva continúan deshabilitadas.
## Cierre de reportes y métricas SaaS — 2026-12-26

- API/CSV de compras por proveedor y producto, y reporte de rotación/reposición de inventario completados. Fuentes: líneas de compra/recepción y salidas de Kardex; filtros de periodo y moneda sin mezclar saldos. Rotación física es operativa; reposición toma stock actual menos reservas y solo admite corte de hoy porque las reservas no tienen historia temporal.
- Activos fijos incorpora exportación CSV de simulación de depreciación, marcada como preliminar y sin asientos. El portal SaaS incorpora GET /api/plataforma/indicadores-saas con totales de empresas/suscripciones y vencimientos próximos; el resultado es agregado, con corte UTC, no expone registros por empresa ni precios/ingresos.
- Pruebas dirigidas: ReportesApiTest + IndicadoresSaasPlataformaTest 32/32 y 559 aserciones; AlmacenesApiTest 6/6 y 46. Suite completa directa con PHP 8.3.37: 735/735, 9,262 aserciones. php artisan test excedió el límite efectivo de memoria de su runner; la ejecución directa de PHPUnit con override temporal -d memory_limit=512M pasó sin cambiar configuración.
- Frontend 26/26; Playwright 245 aprobadas / 22 integraciones optativas omitidas; ESLint, build Vite, Pint y git diff --check aprobados. Route list confirma el endpoint SaaS protegido por auth:sanctum y VerificarAdministradorPlataforma.
- MariaDB camdix_erp: 119 Ran / 3 Pending. Ninguna migración se ejecutó. La nueva E2E real no conectó al Laravel esperado en 127.0.0.1:8000; por lo tanto no se afirma recorrido real de estos cambios contra MariaDB. No se tocaron camdix_erp, demo, otros esquemas ni respaldos.
- La revisión local de archivos candidatos no encontró secretos de alta confianza; el único patrón detectado fue un falso positivo del atributo de formulario current-password. No hay gitleaks, trufflehog ni detect-secrets instalado. .env, vendor, node_modules y dist continúan ignorados.
- Estado por indicadores: último porcentaje publicado ERP 79% / MVP 98%, sin recalcular; pruebas automatizadas del bloque aprobadas; integración real de estas rutas pendiente; aprobación profesional contable/tributaria pendiente; aceptación funcional/manual pendiente; preparación de producción externa pendiente. Se conserva v0.1.0-rc.2.

Próximo paso concreto: cuando haya un servidor Laravel accesible y un esquema aislado autorizado, ejecutar las E2E pendientes de las nuevas rutas; luego revisar la clasificación y respaldo antes de considerar las tres migraciones pendientes. No escribir en la base principal para esta verificación.

## Cierre técnico RC3 local — 2026-12-27

- Se revisaron y aplicaron con respaldo cifrado restaurable las migraciones locales pendientes en `camdix_erp`, la demo y el esquema aislado E2E. Las tres bases muestran 123 migraciones `Ran`, 0 `Pending`; las cuatro migraciones RC3 consultadas están aplicadas. No se ejecutó una operación destructiva.
- Los respaldos DPAPI se guardaron fuera del repositorio en `D:\CAMDIX-ERP\backups`. La verificación restauró cada dump en un esquema `camdix_restoreverify_*` separado y comparó 167 tablas y sus conteos de filas. Los artefactos cifrados se conservaron.
- Integraciones E2E reales seleccionadas en Laravel/MariaDB aislada: 7/7 escenarios aprobados, cubriendo reportes, CPE simulada/idempotente, SaaS simulado/idempotente, invitación y recuperación por Mailpit local, presentación contable preliminar, importación/contabilidad preliminar y portal SaaS. No se enviaron correos reales, no hubo cobros ni emisión fiscal.
- La prueba real de reportes detectó y corrigió una agregación incompatible con MariaDB. La prueba SaaS reveló que la columna `estado` necesitaba 32 caracteres para `cancelacion_pendiente`; se añadió migración aditiva. También se eliminó una consulta `Schema::hasColumn` repetida que bloqueaba la ruta en el servidor local.
- El buzón de prueba Mailpit funciona como proceso Windows nativo y solo en loopback, sin Docker ni relay externo. `iniciar-camdix.ps1` ya puede comprobar/iniciar API y React; `/ready` y Vite respondieron localmente.
- Calidad observada en este cierre: PHPUnit directo 735/735 y 9,262 aserciones; frontend unitario 26/26; Playwright global 245 aprobadas / 25 optativas omitidas (4.6 min); además 7/7 escenarios E2E MariaDB optativos aprobados por separado. ESLint, build Vite, Pint y `git diff --check` aprobados. No se extrapola cobertura funcional desde cantidad de pruebas.
- La emisión fiscal y la publicación contable oficial permanecen deshabilitadas. Aceptación funcional manual, aprobación profesional de políticas contables, validación tributaria vigente, lector de pantalla y preparación productiva externa siguen pendientes.
- La etiqueta local `v0.1.0-rc.3` identifica este cierre técnico tras revisar el diff y confirmar un árbol limpio. No representa aceptación de usuario ni 100% del ERP.

## Ajuste de navegación por feedback visual — 2026-12-27

- Se corrigió el selector CSS global que limitaba las etiquetas del menú al ancho de un icono: las gestiones ahora mantienen su nombre en una sola línea.
- Se cambió el lateral de azul marino a gris azulado claro, con texto oscuro, estado activo azul y controles visibles sobre el nuevo fondo.
- Evidencia: 4 pruebas Playwright de navegación/teclado aprobadas, incluida una nueva prueba a 320 px; frontend 26/26, ESLint y Vite build aprobados.
- Este cambio es posterior a `v0.1.0-rc.3`, que se conserva intacta; se registrará en un commit local separado y requerirá aceptación visual del usuario.

## Tema blanco y naranja para el ERP empresarial — 2026-12-27

- Se extendió el tema blanco y naranja oscuro de Inicio al entorno empresarial completo, incluyendo navegación, áreas de trabajo, acciones, iconos de fila y controles enfocados; se mantienen los colores semánticos de estados.
- En “Módulos disponibles”, los nombres de iconos (`document`, `receipt`, `chart`) se renderizan como SVG en lugar de imprimirse como texto encima de las etiquetas. Se agregó el trazo de gráfico y se mejoró la visibilidad de las flechas de las tarjetas.
- Se redujo el texto explicativo repetitivo en los paneles de Inicio y se compactó el área de espera. La antigüedad de saldos ahora incluye una barra apilada de cinco tramos; los importes visibles siguen siendo los valores exactos de la API y el gráfico solo muestra su proporción relativa.
- Para mejorar la carga percibida, Inicio solicita primero los indicadores y después inicia los paneles detallados. Esto ordena la carga, pero no reduce el total de solicitudes ni demuestra menor latencia real en MariaDB; esa latencia requiere una medición contra el servidor y esquema aislado correspondientes.
- Evidencia: Playwright dirigida 7/7, incluida la secuencia de carga y el gráfico de antigüedad; frontend unitario 26/26 y build Vite aprobados. ESLint terminó sin errores y con 11 advertencias existentes de directivas `react-hooks/set-state-in-effect` sin uso. `git diff --check` pasó; Git solo avisó de conversión CRLF para AGENTS.md y PROGRESO.md.

## Visualización compacta de reportes en Inicio — 2026-12-27

- Se reemplazaron las listas repetitivas de caja/bancos, vencimientos, anticipos, despachos y productos por barras comparativas compactas. La antigüedad mantiene su barra apilada; servicios, inventario valorizado, facturas y ventas muestran métricas resumidas.
- Las comparaciones de importes se agrupan por moneda, sin comparar PEN con USD. Los importes y conteos mostrados siguen siendo los valores recibidos de la API; el ancho de las barras solo expresa proporción relativa dentro del grupo. Se redujeron las notas explicativas sin quitar la distinción entre importes operativos, saldos disponibles y valores preliminares.
- Evidencia: 5 pruebas Playwright dirigidas para gráfico de vencimientos, productos por moneda, métricas de existencias, estilo y carga inicial; frontend unitario 26/26; Vite build correcto; ESLint sin errores y con 11 advertencias existentes de directivas `react-hooks/set-state-in-effect` sin uso. La suite E2E completa no se ejecutó en este ajuste.
- La carga inicial sigue usando múltiples endpoints existentes. Se priorizaron los indicadores, pero no se ha medido latencia real de MariaDB ni reducido el número total de solicitudes.
- Ajuste visual posterior: se separó en líneas distintas el nombre y la cantidad de cuotas en las barras de vencimientos. Playwright comprueba la geometría de ambas líneas; la prueba dirigida pasó 1/1.

## Unificación del tema empresarial — 2026-12-27

- Comercial y las demás gestiones empresariales ahora usan la misma base blanca y acentos naranja oscuro que Inicio; la marca lateral, selección, botones principales, pestañas basadas en el acento y acciones de fila mantienen una paleta coherente. El portal de plataforma conserva su identidad separada y no se alteran colores semánticos de estados.
- AGENTS.md actualiza la convención visual para módulos futuros. E2E dirigidas: **5/5** para Inicio, Cotizaciones, ruta/tab, menú móvil y acciones; frontend unitario **26/26**; build Vite aprobado; ESLint sin errores con 11 advertencias existentes; `git diff --check` aprobado.

## Formularios compactos de documentos - 2026-12-27

- `RecordModal` ahora separa los datos generales de la cabecera y el detalle de líneas mediante fieldsets con tratamiento visual diferenciado. Los documentos mantienen validaciones, campos y payloads existentes.
- Los formularios con cabecera y líneas que reutilizan `RecordModal` usan controles buscables combinados para los catálogos remotos. Permiten seleccionar con flechas/Enter y limpiar la selección, sin duplicar buscador y `<select>`.
- Se compactaron padding, gaps y altura de controles, y se ajustaron las columnas a 1366x768, 1920x1080 y 2560x1440. La prueba dirigida confirma que la cotización nueva cabe sin desplazamiento vertical en esas resoluciones; móvil conserva una columna y acciones accesibles.
- Verificación: E2E comercial dirigido **3/3**; frontend unitario **26/26**; Vite build correcto; ESLint **0 errores, 11 advertencias existentes**. No se ejecutaron pruebas backend ni migraciones.
- Pendiente: revisar visualmente el flujo real de otros documentos que reutilizan `RecordModal` durante aceptación manual; no se alteró la lógica comercial.
- Tipo de cambio: ahora hay una consulta autenticada por fecha para listas USD con moneda base PEN. La API consulta la publicación mensual de SUNAT, resuelve el día publicado aplicable, conserva fecha publicada y devuelve compra/venta; el formulario deja elegir cuál tasa aplicar y la cotización/pedido sigue guardando su snapshot. Sin lista USD o cuando la moneda del documento coincide con la base, no se solicita ni envía tasa. La conexión en esta ejecución fue verificada con respuestas SUNAT simuladas, no con una respuesta externa en vivo.

## Consulta de tipo de cambio SUNAT — 2026-12-27

- Se agregó `GET /api/ventas/tipo-cambio/sunat?fecha=YYYY-MM-DD&moneda=USD`, protegido por `auth:sanctum` y `empresa.contexto`, con permiso comercial de creación y moneda base tomada del contexto validado. No recibe `empresa_id` ni altera datos.
- El backend consulta la página mensual oficial, reutiliza la sesión HTTP de la página, guarda la respuesta mensual en caché una hora y usa la última publicación en o antes de la fecha solicitada. Devuelve por separado compra y venta, moneda, fecha solicitada, fecha publicada y fuente.
- En cotizaciones y pedidos, la moneda se toma de la lista de precios seleccionada (o de la moneda base si no hay lista). Para USD/PEN se consulta automáticamente según la fecha del documento; la persona debe elegir Compra o Venta porque el sistema aún no tiene política aprobada para escoger una tasa. La API comercial valida y fotografía el valor en `tipo_cambio` al guardar. Si la consulta falla, el formulario informa el problema y mantiene entrada manual autorizada.
- Verificación: pruebas dirigidas SUNAT **2/2 (22 aserciones)** tras validar publicaciones omitidas y rechazar tasas cero; Playwright **3/3**; frontend unitario **26/26**; PHPUnit completo **737/737 (9.285 aserciones)** con PHP 8.3.37 y memory_limit 512 MB; Pint aprobado; Vite build aprobado; ESLint **0 errores, 11 advertencias preexistentes**; `git diff --check` aprobado. La suite completa terminó antes del último endurecimiento del parser; la prueba dirigida pasó después de ese ajuste. El wrapper `artisan test` primero alcanzó 128 MB y se repitió con PHPUnit directo según AGENTS.md.
- No se añadieron migraciones ni se ejecutó ninguna. Los cambios locales previos permanecen sin commit.
- Límite de verificación: la solicitud directa desde este entorno devolvió HTTP 200 con solo 246 bytes de rechazo/WAF, sin el formulario SUNAT esperado. La prueba del parser y del flujo usa respuestas deterministas ficticias. La interfaz no presenta esas fixtures como cotización real.

## Cotización y navegación de documentos comerciales — 2026-12-27

- Se expusieron en el menú las notas de crédito comerciales ya generadas por devoluciones, con lista, detalle, relación de origen, aplicaciones y saldo a favor. La gestión de notas de débito y documentos financieros también se rotuló explícitamente como comercial/no fiscal.
- En el detalle de cotización, precio unitario, impuesto, base imponible y total se previsualizan desde `POST /api/cotizaciones/previsualizar`, que reutiliza la lógica de listas de precio, catálogo y afectaciones del servidor dentro de una transacción. No crea cotizaciones, no reserva numeración y no permite que el cliente imponga precios ni totales.
- Los campos de cantidad, bonificación y descuento empiezan vacíos en líneas nuevas y tienen etiquetas visibles; al guardar, valores opcionales vacíos de bonificación/descuento se interpretan como cero. El servidor sigue validando cantidades.
- La gestión documental explica que facturas y boletas reales no están habilitadas; desde el detalle de un documento financiero se conserva la preparación electrónica estructural de prueba, sin emisión fiscal.
- Pruebas dirigidas: `CotizacionesApiTest` verifica la vista previa de precio/base/impuesto/total, que no persiste una cotización y que rechaza productos de otra empresa. Playwright dirigido verifica la previsualización en el modal, campos vacíos, notas de crédito visibles y la advertencia fiscal.

## Simplificación de Comercial y moneda de cotización — 2026-12-28

- El menú Comercial queda en cinco gestiones: Cotizaciones, Pedidos y notas de venta, Facturación, Listas de precios y Reportes. Pedidos y notas comparten la misma vista: el flujo existente conserva aprobación, reservas, despachos y seguimiento; la nota interna creada al completar un pedido aparece como documento relacionado en su detalle, sin CRUD independiente.
- Facturación agrupa documentos financieros comerciales, notas de crédito y notas de débito en pestañas. Se identifican como no fiscales; preparación CPE y validaciones disponibles siguen marcadas como simulación y no habilitan emisión real. Las rutas anteriores se conservan como alias de navegación.
- Cotizaciones sin lista permiten PEN o USD, inicialmente la moneda base de la empresa. Si se usa lista de precios, el selector se alinea y bloquea a la moneda de la lista. Para documento USD con base PEN, el servidor resuelve y fotografía la tasa de venta de la publicación mensual de SUNAT aplicable a la fecha; el cliente no puede sustituirla por una tasa escrita. Si la consulta no está disponible, se devuelve error controlado y no se presenta una tasa manual como oficial. Esta referencia comercial no decide tratamientos fiscales ni contables. La conectividad real del runtime contra la tabla de SUNAT no se certifica con estas pruebas de fixtures.
- El detalle de pedido expone la nota interna relacionada y los documentos financieros asociados, con indicación comercial no fiscal. APIs, permisos, datos y reglas de negocio existentes se mantienen; no se ejecutaron migraciones ni operaciones sobre bases.
- Evidencia backend: `CotizacionesApiTest` 17/17 (162 aserciones), `NotasVentaApiTest` 5/5 (74) y `VentasApiTest` 22/22 (278). E2E Playwright dirigida 4/4; frontend unitario 26/26; build Vite aprobado; ESLint 0 errores y 11 advertencias existentes de directivas React sin uso; Pint aprobado y `git diff --check` aprobado.
- Pendiente de verificación externa: el intento HTTP directo de este entorno recibió una respuesta SUNAT «Request Rejected»; Chrome headless mostró el portal una vez, pero la consulta no fue estable. Por eso las pruebas de la aplicación son fixtures y no se afirma que la integración en vivo esté operativa. Confirmar acceso sostenido desde el runtime Laravel y cotejar una fecha real. El flujo de fallos no permite guardar la cotización USD sin la tasa resuelta.

## Historial central de tipos de cambio oficiales — 2026-12-28

- Se creó la migración aditiva pendiente `2026_12_28_100000_create_tipos_cambio_oficiales_table.php` y el modelo `TipoCambioOficial`. El historial global registra fecha, par USD/PEN, tasas de compra y venta, fuente, series y momento de actualización, con unicidad por fecha/par/fuente. No se ejecutó la migración.
- `TipoCambioService` centraliza consulta, reuso de la observación exacta, actualización automática al faltar la fecha y sincronización manual del periodo mediante `upsert` idempotente. El comando `camdix:tipos-cambio:actualizar` sincroniza el mes vigente y quedó programado diariamente a las 06:15 de Lima, sin superponer ejecuciones; la consulta de una fecha no almacenada también actualiza el periodo automáticamente. `FuenteTipoCambioBcrpDataService` consulta BCRPData con las series SBS PD04639PD (compra) y PD04640PD (venta). Una respuesta de error o conexión fallida se informa como indisponibilidad; no se presenta una tasa anterior como cotización de la fecha. Un día sin observación devuelve `sin_publicacion`, y la observación anterior se etiqueta aparte con su fecha real.
- La conexión directa al portal SUNAT continúa rechazada por sus controles de acceso desde esta estación; no se intentó eludirlos. El API público oficial de BCRPData respondió al periodo consultado y publicó observaciones reales de dichas series, incluyendo `n.d.` en días sin cotización. La UI indica BCRPData/SBS y no afirma que la consulta haya sido directa a SUNAT. La regla publicada por SUNAT sobre el cierre SBS del día anterior y el uso de la publicación previa en fechas sin tasa se documenta en `AGENTS.md` con enlaces oficiales.
- Se agregó Maestros > Tipos de cambio para consultar el historial y solicitar sincronización. La operación manual no permite enviar tasas. Consultas de datos están disponibles para permisos empresariales que usan referencias de cambio; la sincronización manual requiere `configuracion.gestionar`. Cotizaciones siguen usando el adaptador de compatibilidad que resuelve la venta aplicable. Los importes/tipos de cambio ya guardados en documentos no se recalculan; movimientos reales de tesorería conservan la tasa de transacción en lugar de sustituirla silenciosamente por la referencia SBS.
- Pruebas añadidas para publicación y reuso de fecha exacta, día sin publicación con referencia separada, indisponibilidad sin fallback desactualizado, actualización idempotente, rechazo de tasas del cliente y permisos/contexto, además de E2E de la gestión y la cotización USD.
- Verificación de la consulta en vivo de BCRPData: `2026-12-01` a `2026-12-28`, respuesta JSON válida con 20 periodos y series de compra/venta en el orden/códigos esperados. Esta comprobación acredita acceso a BCRPData desde esta estación, no conexión directa a SUNAT ni validación tributaria.
- Verificación final: PHPUnit completo con PHP 8.3.37, **748/748 pruebas y 9,376 aserciones**; la invocación `artisan test` inicial agotó el límite de memoria del proceso hijo y el rerun directo de PHPUnit con `memory_limit=1G` terminó correctamente. Suite dirigida de tipos de cambio, cotizaciones y ventas: **45/45**; Playwright dirigido del flujo de tipos de cambio: **3/3**; frontend unitario **26/26**, build Vite y ESLint sin errores (11 advertencias existentes). Pint y `git diff --check` aprobados.
- Pendiente: ejecutar esta migración aditiva en los ambientes locales autorizados antes de usar la nueva gestión contra MariaDB; las pruebas PHPUnit usan SQLite. La validación normativa/tributaria y cualquier emisión fiscal real permanecen bloqueadas.

## Consulta oficial de RUC y validación SUNAT Beta — 2026-12-28

- Se incorporó `POST /api/terceros/consulta-ruc`, limitado por `throttle:8,1`, autenticación Sanctum, contexto empresarial validado y permisos `terceros.crear` o `terceros.editar`. Acepta solo un RUC de 11 dígitos; no toma `empresa_id` del cliente ni persiste el resultado.
- Corrección del formulario: si el tipo de documento está vacío, al consultar se infiere RUC con 11 dígitos o DNI con 8 y se selecciona la opción correspondiente. Así, un RUC escrito sin seleccionar antes el tipo no se rechaza como DNI; el E2E de autollenado cubre esta ruta.
- Corrección de conectividad local: PHP 8.3 de Windows no tenía una ruta PEM configurada y cURL rechazaba el certificado HTTPS de SUNAT. El servicio ahora utiliza el almacén raíz confiable nativo de Windows cuando está disponible, manteniendo `verify=true`; no desactiva TLS ni cambia `.env`. La consulta real del RUC mostrado por el usuario respondió correctamente desde PHP 8.3.37; se verificó solo la existencia de respuesta, sin imprimir ni guardar sus datos.
- El formulario incluye ahora `direccion` (campo existente en el esquema/API) para ingreso manual. La respuesta real del método `buscarRuc` no contiene ni domicilio fiscal ni nombre comercial; ambos campos quedan editables y el formulario informa la limitación en vez de presentar datos vacíos como si SUNAT los hubiera completado.
- Se añadió un enlace seguro a la consulta pública de SUNAT desde el campo de RUC para revisar los datos complementarios en el portal y completarlos manualmente.
- `ConsultarRucSunatService` usa el servicio oficial SOAP de consulta RUC por HTTPS. El formulario propone tipo/documento y razón social que SUNAT devuelve, y muestra su estado informado como referencia; no inventa domicilio, correo, teléfono ni condición, ni guarda hasta que el usuario confirme el formulario. Se verificó una respuesta SOAP de solo lectura y se cubren respuestas vacías/indisponibles con pruebas simuladas.
- DNI queda editable manualmente. La búsqueda automática necesita acceso autorizado de RENIEC y configuración/credenciales de la entidad; el formulario lo explica y no usa scraping ni proveedores ajenos.
- La validación estructural local UBL conserva su comportamiento sin transmitir XML. Se añadió un panel opcional que envía XML ficticio únicamente al servicio oficial SUNAT Beta cuando está habilitado explícitamente, la empresa está permitida y usa RUC de pruebas. No persiste XML/CDR, no modifica estado fiscal y no habilita producción.
- Verificación final con PHP 8.3.37: suite PHPUnit completa **754/754 pruebas, 9,443 aserciones**; suite dirigida RUC/Beta **6/6**; Playwright dirigido **4/4**; pruebas unitarias frontend **26/26**; build Vite correcto; ESLint sin errores (11 advertencias existentes de directivas `eslint-disable` sin uso); Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni se hizo commit o push.
- Verificación de la corrección del tipo de documento: Playwright RUC sin selección previa y DNI **2/2**; frontend unitario **26/26**; build Vite correcto; ESLint sin errores (11 advertencias existentes); `git diff --check` aprobado.
- Verificación backend final: `TerceroApiTest` **12/12, 100 aserciones**; Pint aprobado. La consulta en vivo del servicio desde PHP 8.3.37 respondió correctamente con TLS verificado.
- Verificación de dirección fiscal: Playwright confirma que queda disponible y vacía después de consultar RUC, con indicación para completarla manualmente; Playwright dirigido **1/1**, frontend unitario **26/26** y build Vite aprobado.

## Autocompletado de domicilio fiscal desde el padrón SUNAT — 2026-12-28

- La consulta RUC combina la razón social y estado actuales del SOAP oficial con domicilio fiscal y ubigeo del padrón reducido de SUNAT. La respuesta identifica `fecha_corte_padron`; el domicilio es un snapshot, no una respuesta en vivo. SUNAT no devuelve el nombre comercial; la interfaz no copia la razón social como si fuera el dato oficial y puede proponer una versión corta local, identificada como sugerencia.
- El índice queda en `backend/storage/app/private/sunat/padron_reducido_ruc.sqlite`, separado de MariaDB y fuera de Git. `camdix:sunat:padron-ruc:actualizar` valida página oficial, fecha, enlace, HTTPS, ZIP, cabecera y tamaño; procesa streaming, compara bytes leídos y reemplaza el snapshot en una transacción SQLite. Una importación fallida conserva el índice anterior. Laravel Scheduler lo intenta diariamente a las 06:30, hora de Lima.
- En el formulario, la razón social se propone desde SOAP; el domicilio del padrón se propone solamente si el usuario no escribió una dirección manual. El nombre comercial se sugiere como versión corta derivada localmente, sigue siendo opcional/editable y se conservan las ediciones manuales. Se muestra el corte del domicilio antes de guardar.
- El índice local se inicializó desde el ZIP oficial con corte `2026-12-28`: **18,608,504 registros indexados** y **106 filas inválidas o ambiguas omitidas**, sin adivinar columnas. Se verificó la respuesta SOAP y la existencia de domicilio en el padrón para el RUC de ejemplo del usuario, sin imprimir ni guardar aquí sus valores. La base SQLite privada ocupa aproximadamente 1.93 GB y Git la ignora; el ZIP temporal de 397 MB se retiró al terminar.
- Pruebas dirigidas: `TerceroApiTest` **12/12, 106 aserciones**, con ZIP sintético ficticio, fila no RUC y fila ambigua; Playwright dirigido **1/1**, frontend unitario **26/26**, build Vite aprobado, ESLint **0 errores y 11 advertencias preexistentes** de directivas sin uso. PHP 8.3.37, Pint, `schedule:list` y `git diff --check` aprobados. La suite backend completa no se ejecutó en este bloque.
- No se ejecutaron migraciones ni se modificó MariaDB. El padrón conserva datos públicos de identidad/domicilio solo en almacenamiento privado local; los valores no se imprimen ni se escriben en logs. La emisión fiscal sigue deshabilitada.
## Ajuste del formulario de clientes y proveedores — 2026-12-28

- El campo de nombre comercial propone un nombre corto derivado de la razón social (por ejemplo, retira el sufijo societario `S.A.C.`); se identifica como sugerencia local, sigue siendo opcional y editable, y no se presenta como un valor publicado por SUNAT. Los cambios manuales se preservan al editar la razón social o cambiar el documento consultado.
- Los checks se agrupan en `Tipo de relación` (Cliente/Proveedor) y `Estado` (Activo); el formulario de terceros usa tres columnas en escritorio, dos en tablet y una en móvil.
- Verificación: Playwright dirigido **2/2** para nombre comercial, distribución responsive y consulta RUC/DNI; la prueba valida anchura útil a 1366 px, dos columnas en tablet y una en móvil. El DNI ya no muestra un botón de RENIEC que no puede operar; informa que la consulta automática no está habilitada y permite ingreso manual. Pruebas unitarias frontend **26/26**; Vite build correcto; ESLint **0 errores y 11 advertencias preexistentes** de directivas sin uso; `git diff --check` aprobado. Sin cambios de backend, esquema ni datos.

## Precarga automática de unidades comerciales SUNAT — 2026-12-28

- La gestión de Unidades de medida ahora aprovisiona automáticamente 62 códigos del Catálogo 03 faltantes al consultar `GET /api/unidades-medida`. La copia es por empresa validada, idempotente y protegida por índices únicos; no requiere cargar una unidad estándar a mano.
- La precarga conserva descripciones, estados, códigos internos y referencias existentes. Si el código interno oficial ya está ocupado por una unidad personalizada, agrega la entrada faltante con `SUNAT-{código}` (o sufijo) sin modificar productos. Las unidades particulares siguen disponibles. No hubo cambios de esquema ni migraciones.
- Se documentó la fuente y el alcance en `backend/docs/CATALOGO_UNIDADES_SUNAT.md`: la página SUNAT actual confirma que publica el Catálogo 03, pero su archivo de descarga no fue accesible desde esta estación; por eso el código mantiene un snapshot de la Tabla 6 oficial publicada en el Anexo 3 de la RS 169-2015/SUNAT y no afirma sincronización en vivo. La comparación contra el artefacto actual sigue pendiente; CPE y emisión fiscal continúan bloqueados.
- Prueba dirigida `CatalogoProductosApiTest`: **14/14 pruebas, 179 aserciones**, incluyendo repetición idempotente, empresas aisladas y conservación de unidades preexistentes. La suite completa con PHP 8.3.37 y `memory_limit=1G`: **755/755, 9,462 aserciones**. Una primera corrida con el límite predeterminado de 128 MB agotó memoria; al repetirla se detectó que una prueba de tipo de cambio dependía del reloj del sistema. Se congeló su fecha en `VentasApiTest` y la suite final pasó.
- Frontend: **26/26** pruebas, build Vite aprobado, ESLint 0 errores y 11 advertencias preexistentes de directivas `eslint-disable`. Pint y `git diff --check` aprobados. No se ejecutaron migraciones, no hubo escrituras MariaDB, commit ni push.
- Archivos principales: `backend/app/Services/CatalogoUnidadesSunatService.php`, `backend/app/Http/Controllers/Api/UnidadMedidaController.php`, `backend/tests/Feature/CatalogoProductosApiTest.php`, `backend/tests/Feature/VentasApiTest.php`, `frontend/src/App.jsx`, `backend/docs/CATALOGO_UNIDADES_SUNAT.md`, `AGENTS.md` y `PLAN_DESARROLLO.md`.

## Claridad de trazabilidad en productos — 2026-12-31

- El formulario distingue el saldo por almacén de la trazabilidad individual. El control de existencias por almacén puede quedar activo aunque el producto no use lotes ni series; sin ambas opciones, el producto queda sin trazabilidad individual.
- Lotes y números de serie se explican como alternativas excluyentes: al activar una se desactiva la otra. Los vencimientos se registran por lote y solo se habilitan con esa modalidad. Al desactivar existencias o cambiar a servicio, la interfaz limpia los controles incompatibles.
- La API de productos y la transición histórica rechazan combinaciones nuevas de lotes y series; no se alteran datos existentes ni se requiere migración.
- Verificación con PHP 8.3.37: `CatalogoProductosApiTest` y `InventarioTrazabilidadApiTest`, **25/25 pruebas y 271 aserciones**; PHPUnit directo completo, **759 pruebas y 9,503 aserciones**. Playwright dirigido de modal de producto, **2/2**; frontend unitario, **26/26**; Vite build aprobado; ESLint, **0 errores y 11 advertencias existentes**; Pint y `git diff --check` aprobados. `artisan test` tuvo un primer corte prematuro en una prueba de importaciones; la corrida equivalente directa de PHPUnit finalizó correctamente.
- No se ejecutaron migraciones ni se escribió en MariaDB. La matriz y el servicio conservan compatibilidad de lectura con registros históricos; una fila previamente configurada con ambos modos requiere corrección explícita desde la ficha antes de guardarse.

## Sincronización automática de tipos de cambio y aviso de navegación — 2026-12-31

- A petición del usuario, se aplicó únicamente `2026_12_28_100000_create_tipos_cambio_oficiales_table` en la demo local `camdix_erp_demo_20261216_d4388109`. La tabla quedó con 13 columnas, índice único por fecha/monedas/fuente e índice moneda-fecha. `camdix_erp` y los demás esquemas no se modificaron.
- Antes de migrar, `scripts/respaldar-mariadb-local-verificado.ps1` creó un respaldo DPAPI cifrado en `D:\CAMDIX-ERP\backups`; el roundtrip de integridad y restauración de lectura coincidieron en **167 tablas y 10,479 filas**. El esquema de verificación y el respaldo se conservan.
- El comando `camdix:tipos-cambio:actualizar` y el scheduler de Laravel están definidos para refrescar el mes vigente cada día a las **06:15, America/Lima**. `scripts/iniciar-desarrollo.ps1` ahora incorpora `schedule:work` para que el inicio integrado lo ejecute; hay que reiniciar CAMDIX mediante `iniciar-camdix.ps1` para activar ese proceso, porque Laravel ya ocupaba el puerto 8000 y no se detuvo.
- La sincronización de prueba posterior a la migración no pudo conectar con BCRPData. No se guardó ninguna tasa ni se presentó una publicación anterior como vigente. El servicio reporta esta falla separadamente; la conexión oficial disponible es el único pendiente para ver tasas nuevas en esta sesión.
- La gestión de productos inicia con columnas compactas, conserva todas las columnas en preferencias y permite restaurar las recomendadas. Los avisos globales se limpian al cambiar de pantalla y se descartan también si una operación de la pantalla anterior termina tarde.
- Verificación: `TiposCambioApiTest` **7/7, 48 aserciones**; Playwright dirigido de tabla compacta, error de esquema y aviso obsoleto **3/3**; frontend **26/26**; Pint y compilación Vite aprobados; ESLint **0 errores y 11 advertencias preexistentes**; `git diff --check` y sintaxis PowerShell aprobados. `migrate:status` confirma la migración como `Ran` en la demo.

## Conexión HTTPS de BCRPData en PHP Windows — 2026-12-31

- La primera sincronización CLI encontró que `curl.exe` de Windows (Schannel) confiaba en el endpoint, pero PHP 8.3 (OpenSSL) no tenía un bundle CA configurado y fallaba con cURL 60. Se conservó la verificación TLS; no se deshabilitó `verify`.
- En esta estación se generó `D:\tools\php83\extras\ssl\camdix-windows-trusted-roots.pem` desde los almacenes de raíces confiables de Windows y se configuraron `curl.cainfo` y `openssl.cafile` en `D:\tools\php83\php.ini`. Se guardó una copia previa de `php.ini` con sufijo `before-camdix-bcrpdata-tls-20261231`. Este archivo local no se incorpora a Git.
- BCRPData entrega la serie SBS de Venta antes que la de Compra. `FuenteTipoCambioBcrpDataService` ahora asigna las tasas por el nombre de cada serie; no depende del orden de la respuesta. Se añadió una prueba de regresión con Venta primero.
- Sincronización real completada en la demo `camdix_erp_demo_20261216_d4388109`: diciembre 2026 guardó 19 publicaciones oficiales, dejó 12 días sin publicación y el último dato fue 2026-12-30. La consulta del 2026-12-31 informa `sin_publicacion` y presenta la tasa anterior con su fecha real; no la marca como publicada el día 31.
- El esquema `camdix_erp` no se modificó ni recibió tasas. La demo quedó iniciada con `iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'`; Laravel, scheduler, colas y Vite respondieron en sus puertos locales.
- Verificación: `TiposCambioApiTest` **8/8 pruebas, 51 aserciones**; Pint y `git diff --check` aprobados. La migración aditiva figura `Ran` en la demo y no se ejecutó ninguna migración adicional.

- Cierre de regresión: `php artisan test` inició pero el runner hijo finalizó prematuramente dentro de `SeguimientoImportacionApiTest`; la suite completa equivalente ejecutada directamente con PHPUnit 12.5.46 y PHP 8.3.37 (`memory_limit=1G`) terminó correctamente: **761/761 pruebas y 9,515 aserciones**. La prueba de nota de débito que dependía del cambio de día UTC quedó estabilizada con hora fija y restauración del reloj.
