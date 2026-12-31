# Plan maestro de finalización de CAMDIX ERP
## Categorías iniciales de productos y servicios — 2026-12-31

- La primera consulta de categorías aprovisiona cinco agrupaciones operativas editables por empresa, con marca de versión en `empresa_configuraciones`. No pisa datos existentes, no vuelve a crear una categoría eliminada y no requiere DDL.
- Prueba dirigida `CatalogoProductosApiTest`: **16/16, 194 aserciones**; permisos y aislamiento permanecen bajo `empresa_actual`. No son categorías tributarias/SUNAT.

## Reorganizacion integral de interfaz — 2026-12-31

- Cobertura visual automatizada preparada para todas las rutas empresariales visibles registradas por la navegacion. Los cambios abarcan Inicio, Comercial, Compras, Almacenes, Tesoreria, Fabricacion, Importaciones, Contabilidad preliminar, Activos fijos, Maestros y Administracion.
- Estandar vigente: sistema blanco/naranja, grillas compactas, cabecera/detalle distinguibles, campos etiquetados y sin datos de ejemplo en placeholders, selector remoto buscable, totales visibles, encabezado/acciones de modal persistentes y responsive movil. Las preferencias de pagina/columnas se particionan por usuario y empresa.
- Evidencia visual generada fuera del repositorio en `D:\CAMDIX-ERP\ui-evidence\antes` y `D:\CAMDIX-ERP\ui-evidence\despues`. Las capturas cubren 1366x768, 1920x1080, 2560x1440 y 375x812; se usan respuestas API ficticias y no prueban integracion.
- Verificación del bloque: PHPUnit directo con PHP 8.3.37 **755/755, 9,462 aserciones**; Playwright **265 aprobadas / 25 omitidas** y dashboard adicional **1/1**; frontend unitario **26/26**, ESLint **0 errores / 11 avisos preexistentes**, Vite build y `git diff --check` aprobados. El wrapper `artisan test` se cortó prematuramente dentro de importaciones; la clase dirigida pasó **27/27, 365 aserciones** y PHPUnit directo completó la suite. Capturas: 18 antes y 220 después. El recorrido visual usa respuestas API ficticias y no se cuenta como integración MariaDB. La aceptación de teclado/lector de pantalla de Jorge es manual. No se cambiaron reglas de negocio ni se habilitaron operaciones oficiales.

## Estado vigente del plan — 2026-12-26

- Rama de trabajo: `main`. La versión candidata local `v0.1.0-rc.2` se conserva sin mover; no hay push.
- PHP oficial: `D:\tools\php83\php.exe` 8.3.37. XAMPP/MariaDB 10.4.32 siguen siendo el entorno de desarrollo local.
- Estado Artisan observado para `camdix_erp`: **119 Ran / 3 Pending**. Pendientes: `2026_12_26_110000_add_sucursal_snapshot_to_almacenes_y_despachos`, `2026_12_26_120000_add_cancelacion_and_create_saas_simulator_events`, `2026_12_26_140000_create_cpe_test_history_tables`. Este cierre no ejecutó DDL.
- Reportes implementados/verificados en Feature: dimensiones de compras por proveedor/producto; rotación y reposición de inventario; CSV de simulación de depreciación. Las fuentes, moneda y corte disponibles se documentan en la matriz; reposición solo admite corte actual porque reservas no tienen historial temporal.
- Portal SaaS incorpora `GET /api/plataforma/indicadores-saas`, agregado por último estado efectivo a corte UTC, sin exponer filas por empresa ni sumar ingresos/precios.
- CPE, contabilidad y fabricación/importaciones mantienen simulación/preliminar donde faltan políticas profesionales o perfil oficial; publicación contable y emisión fiscal permanecen deshabilitadas.
- Cierre automatizado del bloque: PHPUnit directo **735/735, 9,262 aserciones** con PHP 8.3.37; Playwright **245 aprobadas / 22 omitidas**; frontend **26/26**, ESLint, Vite build, Pint y `git diff --check` aprobados. No equivale a integración en vivo de las rutas nuevas contra MariaDB.
- Por separado, `php artisan test` alcanzó el límite de memoria del wrapper de 128 MB; la ejecución directa de PHPUnit con override temporal `-d memory_limit=512M` completó la misma suite sin cambiar configuración del repositorio.
- Un intento de E2E en vivo no conectó con `127.0.0.1:8000`; por ello no se cuenta como éxito. La integración MariaDB de estos endpoints nuevos queda pendiente de servidor local accesible y esquema aislado autorizado.
- Los porcentajes de ERP y MVP publicados previamente no se recalculan por cantidad de pruebas: última referencia **ERP 79% / MVP 98%**, no certifican cobertura completa.
- Separación vigente: programación comprobada por tests; integración real nueva pendiente; aprobación contable y tributaria profesional pendiente; aceptación funcional/manual pendiente; producción externa pendiente (DNS/TLS, secretos, monitorización, objetivos RPO/RTO y proveedor).

### Continuación prioritaria

1. Preparar/seleccionar un esquema MariaDB de integración aislado ya autorizado y confirmar que el servidor Laravel real sea accesible; ejecutar ahí las E2E nuevas, sin escribir en `camdix_erp` ni en la demo.
2. Evaluar las tres migraciones aditivas pendientes solo tras comprobar clasificación del destino, autorización y respaldo restaurable; no usar operaciones destructivas.
3. Mantener bloqueados el posting contable oficial, WIP/recepción valorizada definitiva y emisión fiscal hasta sus revisiones especializadas.
4. Ejecutar el checklist manual de `CHECKLIST_ACEPTACION_FUNCIONAL.md`; registrar teclado/lector de pantalla por separado de Playwright.

Actualizado: 2026-12-26. Las entradas que siguen debajo del marcador se conservan como historial, no reemplazan este estado vigente.

## Exportación del historial de resultados preliminares — 2026-12-21

- [x] Agregar `GET /api/fabricacion/ordenes/{orden}/resultados-preliminares/exportar`, limitado a la orden y empresa del contexto validado, con los permisos `fabricacion.ordenes.ver` y `reportes.exportar`.
- [x] Exportar filas por bloques con fecha local empresarial, actor, estado, observación y datos de reversión; neutralizar celdas de texto y excluir costos, WIP e información contable.
- [x] Integrar la descarga React y cubrir el contrato, aislamiento, rechazo de orden ajena, permiso de exportación y fórmula CSV con Feature y Playwright.
- Verificación: PHPUnit completo **512/512, 6.329 aserciones**; Feature dirigida **1/1, 25 aserciones**; frontend **26/26**; E2E dirigida **1/1**; ESLint, Vite build, Pint y `git diff --check` aprobados. La E2E usa API simulada, no demuestra integración MariaDB real.
- Sin migraciones ni cambios en MariaDB. No cambia el porcentaje estimado de ERP **79%** / MVP navegable **98%**.
- Próxima tarea: seguir el plan con una brecha operativa/integración comprobable que no requiera reconocimiento contable definitivo ni emisión fiscal; revisar el esquema aislado exacto antes de cualquier E2E MariaDB o migración.

## Integración E2E real de fabricación, compras, ventas y tesorería — 2026-12-21

- [x] La E2E real de órdenes de fabricación pasó **1/1** contra Laravel y MariaDB 10.4.32 en el esquema sintético aislado existente `camdix_erp_concurrency_test_20261207_102010`; sus fixtures sintéticos se conservaron.
- [x] La E2E real integral `laravel-integration.spec.js` pasó **1/1** contra el mismo esquema: onboarding, compras/recepciones/facturas, ventas/devoluciones, CxC/CxP, tesorería, caja y reportes. Al final ejecuta logout para revocar el PAT de prueba. El servidor temporal se detuvo.
- [x] Playwright completo: **204 aprobadas, 12 omitidas por integración optativa, 0 fallidas**. Se corrigió el selector de exportación de mermas para distinguirlo del CSV de resultados preliminares y se actualizó la secuencia de foco del modal maximizable.
- [x] Frontend unitario **26/26**, ESLint y build Vite aprobados. Las suites backend del bloque previo permanecen en **512/512, 6.329 aserciones**; no hubo cambios de backend en este bloque.
- La exportación de resultados preliminares está cubierta por Feature y Playwright con API simulada; su tabla sigue pendiente de DDL MariaDB, por lo que no se afirma E2E real de ese endpoint. Las migraciones de resultados/importaciones y otras migraciones históricas pendientes no se ejecutaron. `migrate --pretend` solo revisó el SQL de la migración de resultados; no altera datos.
- No cambian ERP **79%** / MVP navegable **98%**. Próximo trabajo: tomar una brecha independiente del plan, preferentemente operativa y verificable sin activar costos capitalizados, asientos o emisión fiscal; cualquier DDL requiere destino aislado autorizado, clasificación sin datos sensibles y respaldo restaurable.

## Estado de control

- Rama actual para el siguiente bloque: `feature/umbrales-inventario`; el bloque visual ya quedó integrado localmente desde `feature/reorganizacion-interfaz` en `b7d1268`. `v0.1.0-rc.1` conserva el commit candidato original.
- Historial de inventario al 2026-12-18: niveles, lotes/series/vencimientos, reservas físicas, conteos y traslados en tránsito cuentan con implementación y verificaciones E2E/MariaDB en sus esquemas documentados. Las notas históricas que dicen que fabricación o reservas aún no existen preceden a esos bloques; usar los apartados posteriores y no inferir estado de migraciones entre destinos.
- Fabricación ya incluye fórmulas versionadas, órdenes planificadas y cancelación auditada. Las dos migraciones de cancelación se aplicaron solo a la demo ficticia con respaldo/restauración verificada; el estado de otros esquemas no cambia por ello. El consumo/producción real y costos de WIP aún no están disponibles.

- Candidata preservada: `v0.1.0-rc.1`, commit `0f58ca8`.
- Rama del bloque visual: `feature/reorganizacion-interfaz`, iniciada desde el mismo commit candidato e integrada en `b7d1268`.
- Primer bloque cerrado: navegación modular, estados de suscripción fail-closed, accesibilidad del menú y E2E adaptadas; suite Playwright completa **178 aprobadas / 3 optativas omitidas** confirmada el 2026-12-16.
- Estimación vigente al 2026-12-18: ERP **76%** / MVP navegable **98%**, según el progreso verificado más reciente. Recalcular solo con evidencia de circuitos implementados y probados; no equivale a aceptación manual ni preparación de producción.
- No se habilita emisión fiscal real; no se afirma conformidad tributaria ni contable.

## Fases, dependencias y criterios de aceptación

| Orden | Fase | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| 1 | Navegación y regresiones de interfaz — cerrada | Registro actual de permisos, planes y pantallas | Grupos compactos, rutas anidadas, migas y pestañas; módulos vacíos/no implementados ocultos; portal global separado; responsive y teclado; Playwright conserva todos los escenarios existentes y cubre los cambios. |
| 2 | Brechas previas de interfaz — implementadas y cubiertas | Contratos de API y permisos existentes | Medios de pago se muestran con permisos aceptados por API; fechas usan límites del servidor; sucursales usan API y permisos empresariales. No repetir estos módulos sin una regresión nueva. |
| 3 | Idempotencia financiera — verificada en implementación y pruebas existentes | Esquema de reversión ya migrado; contratos existentes | Claves ajenas en reversiones de cobros/pagos, movimientos y transferencias tienen pruebas específicas; conservar rollback y trazabilidad. No se encontró una brecha que justifique duplicar código o crear DDL. |
| 4 | Cierre funcional de comercial, compras e inventario — en progreso | Maestros, documentos y libro de inventario actuales | Niveles, lotes/series/vencimientos, transición histórica, asignaciones físicas de reservas y conteos/aprobaciones trazables están implementados. La asignación física pasó E2E y concurrencia InnoDB en el esquema aislado; falta aplicar la migración a destinos locales donde el respaldo seguro cumpla la clasificación de datos. Traslados inmediatos tienen historial API/UI, rollback, E2E y carrera InnoDB del UUID repetido verificados. Facturación consolidada de varias órdenes está implementada; importaciones aduaneras esperan criterios/documentos y revisión especializada. |
| 5 | Cierre de tesorería | Obligaciones, aplicaciones y movimientos inmutables | Cobros/pagos, anticipos, reversiones, monedas, caja, bancos y conciliación reconciliados con saldos; límites e idempotencia cubiertos con pruebas y concurrencia InnoDB en esquema aislado existente. |
| 6 | Contabilidad integrada | Reglas de reconocimiento, fuentes oficiales y periodos definidos | Plan configurable, asientos balanceados, idempotencia, cierres y reportes con trazabilidad; no declarar cumplimiento profesional/fiscal sin revisión competente. Aclarar antes decisiones de negocio que alteren reconocimiento. |
| 7 | Importaciones y fabricación | Compras, costos, productos, inventario trazable | Importaciones requieren documentos/costos/origen y reglas aduaneras verificadas. Fabricación aprobada: fórmulas versionadas, consumos reales, producción parcial/completa, costos configurables y mermas autorizadas; operar mediante `InventarioService`, con eventos idempotentes y transacciones. Registrar costos trazables, pero postergar asientos hasta revisión contable especializada del trabajo en proceso, capitalización, variaciones y mermas. |
| 8 | Facturación electrónica peruana | Artefactos SUNAT vigentes y revisión de reglas tributarias | Catálogos/UBL validados desde fuentes oficiales versionadas, firma desacoplada y adaptador de prueba; emisión real y certificados productivos permanecen deshabilitados sin autorización expresa. |
| 9 | Reportes, dashboard y SaaS | Fuentes funcionales y permisos/planes efectivos | Datos exclusivamente reales; filtros y paginación según API; límites de plan efectivos en backend; aislamiento y solo lectura vencida verificados. |
| 10 | Seguridad, rendimiento, demo y operación | Fases funcionales estabilizadas | Auditorías de permisos/aislamiento, consultas/caché, dependencia y secretos; demo aislada ficticia; restauración, monitoreo y guías probados sin tocar datos ajenos. |
| 11 | Aceptación y cierre de release | Bloques anteriores | PHPUnit, unitarias, Playwright, lint, build, Pint, auditorías y verificaciones MariaDB autorizadas documentadas; revisión manual de teclado/lector separada; preparar candidata local solo con criterios cumplidos. |

## Bloque cerrado: reorganización de interfaz — 2026-12-16

La navegación está implementada en `frontend/src/navegacion.js`, `NavegacionERP.jsx` y `navegacion.css`, y reutiliza la visibilidad efectiva existente de permisos y módulos del plan. No se crean accesos ficticios para contabilidad, fabricación, gestiones fiscales ni operaciones aún ausentes. Playwright cubre selección de módulos, rutas hash, colapso, pestañas, foco, teclado, panel móvil, respuesta 503 de suscripción y separación del portal. La suite final pasó **178 pruebas y omitió 3 integraciones optativas**; esas integraciones reales se ejecutaron aparte y pasaron 3/3 durante el cierre local registrado en `PROGRESO.md`. La aceptación manual con lector de pantalla sigue pendiente.

## Reservas físicas con lotes y series verificadas — 2026-12-17

La migración aditiva de asignaciones físicas se aplicó únicamente al esquema de concurrencia ficticio después de respaldar y restaurar 110 tablas en un esquema nuevo. Con PHP 8.3.37, MariaDB 10.4.32 e InnoDB pasaron las carreras reserva/reserva, reserva/salida y reserva del mismo lote FEFO con dos conexiones independientes. La E2E real React–Laravel–MariaDB pasó 1/1 y verificó asignación FEFO, despacho parcial, stock físico 8.000000, reserva restante 1.000000, disponibilidad 7.000000 y rechazo de una salida que excedía lo libre. El script retuvo sus fixtures.

La migración está `Ran` en `camdix_erp_concurrency_test_20261207_102010`, pero sigue `Pending` en `camdix_erp` y la demo. No migrar la demo con respaldo local sin cifrar mientras su clasificación incluya datos fuera de los dominios ficticios reservados; `camdix_erp` tampoco recibió DDL. Se conservaron el respaldo y la restauración de verificación fuera del repositorio. Un esquema literal vacío `$camdixRestoreDb` quedó accidentalmente creado durante el intento de restauración con nombre demasiado largo; tiene cero tablas y no se elimina sin autorización. `$restoredatabase` permanece intacto.

Verificación: PHPUnit **438/438, 5.408 aserciones**; pruebas dirigidas **18/18, 210 aserciones**; frontend **26/26**; Playwright **189 aprobadas / 8 optativas omitidas**; ESLint, Vite build y Pint aprobados. La revisión de `git diff --check` se registra al cerrar el bloque. La primera E2E alcanzó el servicio existente del puerto 8000, que usaba la demo y no tenía aún el esquema; solo dejó fixtures ficticios, sin borrados. La E2E repetida usó el puerto aislado 8012 y URL de base explícita.

**Siguiente etapa funcional:** iniciar fabricación operativa con fórmulas versionadas y órdenes que fijen una versión; separar capturas de consumo, producción, costos y merma en eventos transaccionales/idempotentes integrados a `InventarioService`. No generar asientos ni capitalizar WIP sin revisión contable especializada. Importaciones aduaneras y reconocimiento contable quedan documentados como bloqueos especializados, sin detener ese trabajo independiente.

## Umbrales informativos de inventario — 2026-12-16

Se implementó configuración de cantidades mínimas/máximas por producto inventariable y almacén, con CRUD API protegido por `inventario.niveles.gestionar`, aislamiento mediante `empresa_actual`, lectura paginada del stock actual y estado de alerta derivado. La UI React se integró en Almacenes, usa selectores paginados y conserva los permisos y restricciones de solo lectura de la suscripción. Los límites no alteran el saldo ni bloquean operaciones. La E2E real React/Laravel/MariaDB verifica el CRUD completo y el ensayo separado de dos conexiones InnoDB prueba que upserts simultáneos se serializan sin duplicar la clave tenant-scoped.

Migraciones nuevas: `2026_12_16_140000_create_inventario_niveles_stock_table.php` y `2026_12_16_141000_grant_inventario_niveles_permission.php`. En el corte del 2026-12-16 estaban aplicadas en la demo ficticia y en el esquema dedicado de concurrencia, y `Pending` en `camdix_erp` y en la copia de verificación. El 2026-12-17 se aplicaron con respaldo/restauración verificados; el estado actualizado aparece abajo. PHPUnit SQLite valida lógica e integridad relacional, no concurrencia real.

Verificación del 2026-12-16: suite backend **393/393, 4.907 aserciones**; frontend unitarias **26/26**; Playwright completa **179 aprobadas / 4 optativas omitidas**. La trazabilidad se completó después y tiene su registro vigente abajo.

## Trazabilidad de lotes, series y vencimientos — 2026-12-17

Se implementó control configurable por producto, saldos por lote, control individual de series, vencimientos/alertas 30/60/90, cuarentena y bajas autorizadas. Las salidas seleccionan FEFO o FIFO sin cambiar el costo promedio ponderado móvil. Recepciones, despachos, transferencias, devoluciones y reversiones vinculan los movimientos originales con los lotes/series; una transición de inventario histórico requiere conteo y referencia auditables y no inventa lotes ni kardex. La UI permite consultar saldos, movimientos y alertas, registrar transiciones, seleccionar lotes manualmente con permiso/motivo y conservar series en devoluciones. Los productos vencidos quedan excluidos de selección de salida; las operaciones permitidas de cuarentena, devolución y baja usan flujos separados.

Las migraciones aditivas son `2026_12_16_230000_create_inventario_trazabilidad_tables.php`, `2026_12_16_231000_expand_business_quantities_to_six_decimals.php`, `2026_12_16_232000_grant_inventario_trazabilidad_permissions.php` y `2026_12_16_233000_create_inventario_trazabilidad_transitions.php`. El cambio de cantidades amplía `pedido_venta_detalles.cantidad_atendida`; no altera migraciones históricas. El 2026-12-17 `camdix_erp`, la demo `camdix_erp_demo_20261216_d4388109` y `camdix_erp_concurrency_test_20261207_102010` reportaron **63 migraciones Ran / 0 Pending**. Cada destino se comprobó individualmente; sus respaldos y restauraciones de verificación se conservaron.

Verificación: PHPUnit **407/407, 5.054 aserciones**; frontend unitarias **26/26**, ESLint, build y Pint aprobados; Playwright normal **179 aprobadas / 5 integraciones optativas omitidas**. La E2E `laravel-trazabilidad-inventario.spec.js` pasó **1/1** contra React, Laravel y MariaDB 10.4.32 en el esquema aislado; registra y verifica una transición sin alterar el kardex. También se probó salida concurrente por dos conexiones InnoDB: una cantidad aceptada, la competidora rechazada y saldo agregado/lote/kardex coherente. SQLite no se presenta como evidencia de concurrencia.

Nota histórica al 2026-12-17: las reservas explícitas ya reducen disponibilidad y se consumen/liberan con el despacho; el conteo físico trazable se completó posteriormente según el registro más reciente de este plan. No automatizar reservas al aprobar pedidos.

## Reservas explícitas de inventario — 2026-12-17

Se añadieron reservas explícitas por pedido, línea y almacén. No se reserva al aprobar. El saldo comprometido reduce disponibilidad, pero no la existencia física ni el kardex. Las salidas y traslados centrales descuentan la reserva para impedir que otra operación utilice el stock comprometido; el despacho consume reservas de su misma línea/almacén, libera excesos al despachar desde otro almacén y limpia el restante al completar/anular el pedido. Cada creación/liberación registra evento inmutable con actor y clave idempotente. Los productos que controlan lote, serie o vencimiento quedan rechazados en esta UI hasta vincular la reserva con sus asignaciones físicas.

API: `GET /api/ventas/{pedido}/reservas`, `POST /api/ventas/{pedido}/detalles/{detalle}/reservas` y `POST /api/ventas/{pedido}/reservas/{reserva}/liberar`. La empresa se obtiene de `empresa_actual`; permisos: `inventario.reservas.crear` y `inventario.reservas.liberar`. Nuevas tablas: `inventario_reservas`, `inventario_reserva_eventos`. Migraciones aditivas `2026_12_17_090000_create_inventario_reservas_tables` y `2026_12_17_091000_grant_inventario_reservas_permissions`, aplicadas en la base local vacía, demo ficticia y esquema aislado existente después de confirmar MariaDB 10.4.32/InnoDB, datos sintéticos y respaldos restaurables. Las tres bases reportan 65 `Ran` / 0 `Pending`; los respaldos y clones de verificación permanecen fuera del repositorio.

La prueba con dos procesos y conexiones independientes a InnoDB aceptó una de dos reservas de 7 sobre 10 y rechazó la otra; en una carrera entre reservar 7 y dar salida física a 7, una acción se aceptó y la libre disponibilidad terminó en 3. PHPUnit SQLite cubre rollback, idempotencia, aislamiento, despacho y liberación (no concurrencia). La E2E nueva `laravel-reservas-integration.spec.js` ejercitó el alta desde React contra Laravel y MariaDB, comprobó la persistencia y verificó que una salida de 8 se rechace conservando 10 físicos. La suite PHPUnit completa pasó 413/413 con 5.157 aserciones; frontend unitarias 26/26, ESLint, build y Pint pasaron. Playwright normal completó 180 aprobadas y 6 integraciones optativas omitidas; una prueba antigua agotó el timeout al desmontar el contexto de navegador, y pasó 1/1 al repetirla aislada. Por eso se registra un fallo de infraestructura/teardown en la corrida completa, no se declara el conjunto E2E totalmente verde.

Siguiente tarea concreta: completar reservas trazables por asignación de lote/serie, manteniendo compatibilidad con pedidos parcialmente despachados y liberación/cancelación; después avanzar transferencias y operaciones de almacenes. La fabricación y los asientos integrados requieren revisión contable especializada antes de capitalizar WIP, costos indirectos o mermas.

## Riesgos y bloqueos documentados

- Fuentes oficiales CPE revisadas el 2026-12-16: el Anexo V SUNAT accesible señala Rec. 20 Rev. 4, mientras UNECE publica Rec. 20 Rev. 17 (2021); la revisión aceptada por el validador no está confirmada. La RS 000143-2026 mueve a 2027-01-01/2027-04-01 fechas específicas de la RS 000048; evaluar su alcance, sin habilitar emisión.
- La capa de lotes/series/vencimientos ya existe. Permanecen reservas y conteos físicos trazables; mantener el esquema de concurrencia aislado, crear DDL solo aditivo y conciliar saldos/Kardex mediante `InventarioService`.
- La aceptación manual con NVDA/lector equivalente sigue pendiente.
- La recuperación de empresas sin administrador válido requiere flujo independiente autorizado.
- Seguridad, TLS, secretos, monitoreo, RPO/RTO y restauración cifrada de producción requieren validación del entorno y responsables; no desplegar desde esta tarea.
- El esquema de concurrencia y sus fixtures son persistentes; usar solo el esquema aislado existente y los ensayos documentados. No limpiar ni crear esquemas sin autorización.
- Auditoría de fabricación 2026-12-17: todavía no hay fórmulas, órdenes, producción ni mayor contable. La fabricación debe usar `InventarioService`, respetar WAC, FEFO/FIFO, lotes/series y reservas; versionar fórmulas y conservar eventos. Se pueden guardar costos directos/indirectos como costos operativos, pero la capitalización, WIP, driver de distribución y tratamiento de mermas requieren revisión contable antes de generar asientos o cambiar la valoración de inventario.
- Estimación previa a los conteos trazables: ERP **72%**, MVP navegable **98%**; aún hay cobertura operativa, aceptación manual y preparación productiva pendientes.

## Continuación de inventario: conteos trazables — 2026-12-17

Se completó el conteo físico de productos con lotes y series. La captura conserva snapshots inmutables y no cambia existencias. La aprobación exige otra persona, vuelve a validar el saldo y las identidades físicas, y publica diferencias a través de `InventarioService` en una operación transaccional. Lotes y series nuevos solo nacen en la aprobación; los vencidos ingresan en cuarentena; la aprobación rechaza disponibles negativos si hay reservas. El promedio ponderado móvil se conserva.

La migración aditiva `2026_12_17_100000_create_ajustes_inventario_trazables` se revisó con `migrate --pretend`, respaldo/restauración antes de aplicar, y se aplicó exclusivamente a `camdix_erp`, la demo ficticia y el esquema aislado de concurrencia. Cada destino quedó en **66 Ran / 0 Pending**. Se retuvieron respaldos, restauraciones y fixtures fuera del repositorio; no se modificaron esquemas históricos de restauración.

Verificación completada con PHP 8.3.37: PHPUnit **422/422, 5.234 aserciones**; frontend **26/26** unitarias; ESLint, Vite build y Pint aprobados; Playwright normal **187 aprobadas / 7 integraciones optativas omitidas**. Las siete integraciones se ejecutaron por separado contra Laravel/React/MariaDB 10.4.32: onboarding/comercial/tesorería, portal de plataforma, tesorería PEN/USD, transición trazable, niveles de stock, reservas y conteo físico, todas aprobadas en sus verificaciones dirigidas. La prueba real de conteo registró dos cambios de lote con saldo físico y kardex conciliados.

Las conexiones MariaDB/InnoDB independientes confirmaron la serialización de niveles de stock, reservas concurrentes, reserva frente a salida física y aprobación duplicada de un conteo: una aprobación ganó y la competidora recibió HTTP 409; el saldo total, los lotes y los movimientos quedaron consistentes. Las pruebas SQLite validan lógica y rollback, no se consideran evidencia de concurrencia.

Archivos principales: `ConteoTrazableInventarioService`, `ReservaInventarioService`, `InventarioService`, `TrazabilidadInventarioService`, `VentaService`, controladores y modelos de ajustes/reservas; migraciones de reservas y snapshots de conteo; interfaz de reservas en pedidos y `InventarioAjustesPage`; pruebas Feature, ensayos MariaDB y Playwright. Se corrigió en Playwright un chequeo intermitente que esperaba el spinner en vez de sincronizarse con la respuesta diferida; la corrida completa final aprobó 187/187 casos aplicables.

Pendiente inmediato del plan: aplicar la migración aditiva de asignaciones físicas a los destinos locales después de verificar un respaldo restaurable; el código ya asocia las reservas a lotes/series y el despacho consume esas identidades, pero esta función debe permanecer cerrada en MariaDB hasta completar el DDL. Traslados inmediatos, historial y carrera idempotente ya se verificaron. Después, continuar con importaciones, reportes, SaaS, contabilidad validada, fabricación, operación y UI pendientes. Fabricación no puede contabilizar WIP, indirectos o mermas sin validación contable especializada. Emisión fiscal continúa deshabilitada hasta validar fuentes oficiales SUNAT.

Avance estimado al cierre de este bloque: **ERP 73% / MVP navegable 98%**. Son estimaciones de cobertura técnica; no equivalen a aceptación manual con lector de pantalla ni preparación productiva. La etiqueta candidata `v0.1.0-rc.1` permanece intacta y no se hizo push.

## Estado de esquema local y respaldo — 2026-12-15

Con PHP 8.3.37, `artisan migrate:status` confirmó 53 migraciones `Ran` y una `Pending`: `2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor`. `migrate --pretend --path=...` mostró únicamente columnas nullable aditivas en cinco tablas; `db:table` confirmó que esas columnas snapshot aún no existen en MariaDB local. Por eso los flujos que escriben o requieren esos snapshots no están listos en el esquema local hasta aplicar la migración. El usuario confirmó que `C:` y `D:` están completamente descifrados, con protección desactivada. No hay un destino cifrado verificado disponible; no se generó respaldo y la migración no se aplicó. Reanudar solo cuando se conecte o indique una ubicación cifrada aprobada fuera del checkout, y se pueda verificar la finalización, tamaño y SHA-256 del respaldo.

## Arqueo y cierre de caja desde UI real — 2026-12-15

La E2E real de Laravel/MariaDB completa apertura, cobro, dos pagos y cierre de caja desde la interfaz. Valida PEN 103.00 esperado, PEN 102.50 declarado, diferencia -0.50 y ausencia de la sesión cerrada en saldos operativos. También comprueba foco inicial, fondo inerte, contención con `Shift+Tab`, cierre con `Escape`, retorno del foco y respuestas HTTP 200 del endpoint de permisos efectivos. Preflight del esquema aislado existente: MariaDB 10.4.32, 53 migraciones `Ran`, ninguna pendiente. E2E **1/1**; `node --check` y ESLint aprobados. Una corrida previa imprimió un fatal de memoria en el servidor aunque Playwright terminó; en la repetición instrumentada con el límite predeterminado de PHP (128M) no se reprodujo, las respuestas de permisos fueron 200 y el log quedó limpio. Se conservaron fixtures y no se migró ni escribió en `camdix_erp`.

## Exportaciones autorizadas sin lectura general de reportes — 2026-12-15

Se alineó la interfaz con los guards reales de API para notas de crédito y facturas de proveedor: `reportes.exportar` más lectura de módulo y cartera autoriza únicamente el CSV, mientras que JSON requiere también `reportes.ver`. Sin lectura general, el componente no consulta endpoints JSON ni presenta filas. Pruebas Feature de permisos y E2E de las ocho descargas pasaron. ReportesApiTest **23/383**, E2E dirigida **1/1**, Playwright completo **166 aprobadas / 3 integraciones optativas omitidas**, suite backend **372/4,578**, frontend **25/25**, ESLint, build, Pint y `git diff --check` aprobados. Sin cambios de esquema ni migraciones.

## Recorridos completos de UI/API con MariaDB aislada — 2026-12-15

Con PHP 8.3.37 se confirmó que el esquema preexistente `camdix_erp_concurrency_test_20261207_102010` es MariaDB 10.4.32 y que las 53 migraciones del backend están `Ran`. Playwright real pasó el flujo general `laravel-integration.spec.js` **1/1** (1.9 min) y el flujo de transferencia/reversión PEN/USD `laravel-treasury-fx.spec.js` **1/1** (28.6 s). Se conservaron los datos aleatorios en el esquema de pruebas. No se ejecutaron migraciones ni se escribió en `camdix_erp`.

Las pruebas dirigidas `ReportesApiTest` y `TesoreriaOperacionesApiTest` pasaron **50/980**; la suite completa también pasó en esta etapa: **372/4,571**. Frontend: unitarias **25/25**, ESLint y build Vite aprobados. `git diff --check` aprobó. La cobertura estimada permanece ERP **67%** / MVP navegable **95%**, sin representar preparación productiva.

Continuar con brechas técnicas demostrables de UI/API y seguridad. No introducir reglas para reembolsos o cuentas SaaS sin decisión comercial; mantener pendiente el Catálogo SUNAT 03 oficial y la revisión manual de accesibilidad.

## Pantalla de reportes en modo solo exportación — 2026-12-15

Los miembros sin `reportes.ver` pueden abrir Reportes con `reportes.exportar` y permisos de módulo, descargar los CSV autorizados y no generar consultas JSON. Facturas de proveedor y notas de crédito usan sus permisos de módulo/cartera para permitir el CSV, conforme a la API; las consultas JSON siguen exigiendo `reportes.ver`. La E2E dirigida verifica descargas y ausencia de consultas JSON. Frontend 25/25, ESLint/build aprobados. Backend 372/4,571; egresos concurrentes confirmados en MariaDB/InnoDB aislada. Sin migraciones ni escrituras en la base principal.
## Concurrencia real de egresos de caja — 2026-12-15

Preflight de solo lectura: esquema existente `camdix_erp_concurrency_test_20261207_102010`, MariaDB 10.4.32, 53 migraciones y 87 tablas InnoDB. El arnés de dos conexiones confirmó que solo un egreso de PEN 80.00 podía consumar el saldo disponible; resultado PEN 20.00. Fixtures preservados. Sin escrituras en `camdix_erp`, migraciones ni limpieza.
## Permisos de exportación de saldos a favor — 2026-12-15

La consulta JSON requiere `reportes.ver` más lectura de cartera; el CSV requiere `reportes.exportar` más lectura de cartera y se mantiene disponible para usuarios sin `reportes.ver`, igual que las demás exportaciones directas. La prueba valida ambos contratos y rechaza exportaciones sin cartera o sin permiso de exportación. PHP 8.3.37: ReportesApiTest **23/376**, suite completa **372/4,571**. Sin migraciones ni escrituras MariaDB.
# Plan de desarrollo de CAMDIX ERP

## Exactitud del periodo mensual SaaS en zonas DST — 2026-12-18

El conteo de documentos mensuales calcula los dos límites del mes calendario en la zona horaria de la empresa antes de convertirlos a UTC. Se evita calcular el fin como un mes fijo desde el inicio UTC, que desplaza el intervalo en zonas con horario de verano. Las tablas documentales se enumeran dentro del esquema conectado y las tablas ausentes en un esquema parcial se omiten, sin inspeccionar otras bases del servidor. Pruebas dirigidas **3/3** (transiciones DST y esquema parcial); suite **458 pruebas / 5.668 aserciones** con PHP 8.3.37. Pint y `git diff --check` aprobaron.

## Concurrencia de límites SaaS verificada — 2026-12-18

El middleware mantiene la validación de capacidad dentro de una transacción que bloquea la fila de empresa antes de permitir la escritura. El ensayo existente se amplió para competir con dos procesos/conexiones MariaDB/InnoDB independientes por una membresía y por un documento mensual en `camdix_erp_concurrency_test_20261207_102010`. En cada caso una operación se aceptó y la excedente recibió 409; también pasaron el aislamiento por empresa y el bloqueo 403 de una suscripción vencida. Fixtures conservados, sin migraciones. Esta prueba cubre membresías y órdenes de compra; otras rutas documentales comparten la compuerta, pero sus específicas carreras aún deben agregarse si cambian el incremento o la operación.

## Estado vigente — traslados de inventario en tránsito — 2026-12-17

Se completó como flujo adicional al traslado inmediato el envío con recepción parcial/completa, trazabilidad de lote/serie y costo de salida, idempotencia y aislamiento multiempresa. Los reportes muestran el saldo en tránsito separado de las existencias físicas, con paginación independiente. Producto, lote, almacén y conteo pendiente tienen guardas para evitar que una configuración o conteo obsoleto deje cantidades sin posibilidad de recepción. La API y la pantalla React están cubiertas por PHPUnit, Playwright y una integración real contra MariaDB; la carrera de dos conexiones InnoDB pasó en el esquema dedicado existente.

Migraciones `2026_12_17_160000_expand_inventario_quantity_precision` y `2026_12_17_161000_create_traslados_inventario_tables`: `Ran` únicamente en `camdix_erp_pruebas_traslados_20261217`, con respaldo y restauración independiente verificados. No afirmar su estado para la base principal, demo o restauraciones. No modificar migraciones ejecutadas ni históricos.

Siguiente trabajo independiente: cerrar regresiones y migraciones locales únicamente donde el destino y la clasificación de datos permitan respaldo/restauración verificada; después iniciar fabricación transaccional sin contabilizar WIP ni mermas hasta revisión contable especializada. Continúan pendientes circuitos E2E reales ajenos a este flujo, aceptación manual, validación oficial SUNAT y controles de producción.

## Verificación integral del frontend — 2026-12-15

La verificación actual de `frontend/` pasó: pruebas unitarias **25/25**, ESLint y build Vite. Playwright ejecutó 168 casos (**165 pasaron; 3 integraciones reales omitidas** por requerir el opt-in y el esquema de MariaDB aislado). El build generado en `frontend/dist/` está ignorado. No hubo migraciones ni escrituras en MariaDB. Backend: **371 pruebas / 4.565 aserciones**, verificadas en la ejecución completa posterior al cambio más reciente.

Continuar con brechas técnicas sustentadas por contratos existentes. La revisión manual con lector de pantalla requiere intervención humana; el artefacto oficial vigente del Catálogo SUNAT 03 no fue accesible; reembolsos, aprobación financiera, consolidación CxP y política SaaS permanecen pendientes de definición. No presentar la verificación automatizada como certificación productiva.

## Exportación de diferencias cambiarias de transferencias — 2026-12-15

El CSV del libro de tesorería ahora contiene la moneda base configurada, las instantáneas de ambas monedas, tipos de cambio, referencia/operación/lado y diferencia cambiaria para transferencias originales y reversiones. Las columnas quedan en blanco para transferencias con orígenes que el usuario no puede consultar; el endpoint conserva el ámbito `empresa_actual` y `reportes.exportar`. No requiere migración.

Verificación con PHP 8.3.37: prueba nueva **1/1 / 24 aserciones**, tesorería **27/27 / 600**, suite backend **370/4.557**, Pint y `git diff --check` aprobados. `route:list` confirmó `auth:sanctum` antes de `empresa.contexto`. No se ejecutó prueba real de MariaDB en esta tarea. Diferencias FX siguen sin asiento contable porque no existe mayor general.

## Periodos inclusivos de reportes — 2026-12-15

La API de reportes y la exportación del libro de tesorería limitan ahora el periodo a 366 fechas calendario contando `desde` y `hasta`. La comprobación de fechas opera en UTC para no variar por DST; la zona horaria empresarial sigue rigiendo los cortes y fechas de negocio, no el máximo de longitud. `MovimientosTesoreriaPage` aplica el mismo cálculo, bloquea la descarga de rangos inválidos y muestra la ayuda antes de enviar. Se corrigió un off-by-one que antes permitía 367 fechas.

Verificación: pruebas dirigidas backend **2/2 / 21 aserciones**; `ReportesApiTest` **22/22 / 370**, `TesoreriaOperacionesApiTest` **27/27 / 604**, PHPUnit **371/4.565**. El límite de calendario se probó con `America/Los_Angeles` sobre el cambio horario. Frontend: unitarias **25/25**, ESLint, build Vite y la E2E del límite aprobados; suite Playwright **165 aprobadas / 3 integraciones reales omitidas** por requerir opt-in y MariaDB aislada. Pint y Git check aprobados. Sin migraciones ni escrituras MariaDB.

## Fuente oficial pendiente: Catálogo SUNAT 03 — 2026-12-15

La página CPE oficial muestra XSL 2.1 del 17-11-2026 y reglas de validación del 25-11-2026. La página de orientación enlaza el PDF oficial de detalle de los catálogos 2, 3, 4 y 13, pero la descarga no estuvo accesible desde las herramientas web/HTTP disponibles. No se inferirá el Catálogo 03 a partir de guías antiguas. Mantener `catalogo_unidades_sunat_no_verificado` hasta que el documento completo pueda verificarse, identificarse y versionarse.

Verificación local separada: PHP 8.3.37 consultó MariaDB 10.4.32 en `camdix_erp`; `migrate:status` devolvió 53 `Ran` y 0 `Pending`. No se ejecutó migración ni se alteraron datos.

## Datos demo: salida de consola coherente con los movimientos creados — 2026-12-15

Se corrigió la descripción del modo `camdix:datos-demo --operaciones`: crea registros locales demostrativos de cobros/pagos y movimientos de tesorería, pero no ejecuta pagos bancarios reales ni emite documentos fiscales. Se añadió una aserción del mensaje. PHP 8.3.37: prueba dirigida **8/8 / 87 aserciones**; suite backend **369/4.533**; Pint aprobado. No se ejecutó el comando ni se escribieron datos. La estimación de producto no cambia.

## Verificación de accesibilidad de seguridad de cuenta — 2026-12-14

La pantalla de sesiones y cambio de contraseña ahora se incluye en los escaneos E2E de nombre accesible y contraste. Los diálogos de sesión cuentan con comprobación automatizada de foco inicial, fondo inerte, navegación circular con `Shift+Tab`, cierre con `Escape` y restauración del foco. Resultado vigente: Playwright **165 aprobadas / 3 integraciones optativas omitidas**, pruebas unitarias frontend **25/25**, ESLint y build aprobados. La evaluación manual con NVDA o lector equivalente sigue pendiente y no se declara conformidad WCAG. La próxima etapa debe ser independiente de las reglas de reembolso, aprobación financiera, suscripción y catálogos fiscales aún no definidas.

## Propósito y estado inicial

Esta hoja de ruta organiza el desarrollo del ERP sobre el repositorio real. El backend es Laravel 13 API, PHP 8.3 y MariaDB 10.4; las pruebas automatizadas usan SQLite en memoria. El sistema es SaaS multiempresa con base compartida y aislamiento obligatorio por `empresa_id`, empresa activa validada en cada solicitud y Sanctum Bearer PAT. Spatie Permission usa Teams con `empresa_id`. Al iniciar trabajo, se debe volver a comprobar el estado del código y Git; este plan no demuestra por sí mismo que algo esté implementado.

La raíz contiene `backend/` y `frontend/` (React + Vite). En la última etapa se aplicaron, con autorización expresa y respaldo verificado, las migraciones aditivas pendientes sobre la base local `camdix_erp`; en cualquier entorno se debe comprobar conexión, estado y respaldo antes de migrar.

## Decisiones de inventario

- La política inicial de costo es promedio ponderado móvil, por producto y almacén.
- Las cantidades se almacenan con seis decimales en columnas `DECIMAL(22,6) UNSIGNED`; esta precisión mantiene los 16 dígitos enteros de las columnas anteriores `DECIMAL(20,4)`. Costos unitarios y promedios se conservan con diez decimales. Los cálculos se realizan con aritmética decimal de precisión arbitraria y redondeo `HALF_UP` al persistir la escala definida.
- Una entrada actualiza el costo promedio: `(cantidad_anterior × costo_promedio_anterior + cantidad_entrada × costo_entrada) / cantidad_nueva`.
- Una salida se valora al promedio vigente; el traslado conserva ese costo y recalcula el promedio del almacén destino. El promedio se pone en cero al quedar el saldo en cero.
- Un saldo no puede ser negativo. El bloqueo transaccional de la fila de empresa serializa inicialmente las escrituras de inventario de esa empresa; luego se bloquean saldos en orden determinista. Esto prioriza integridad y simplifica la creación concurrente de saldos, a costa de concurrencia entre artículos de la misma empresa. Una prueba independiente en MariaDB/InnoDB confirmó que, con 10 unidades y dos salidas concurrentes de 7, una confirma, la otra recibe 409 y quedan 3 unidades; SQLite no certifica estos bloqueos.
- Los movimientos publicados son append-only desde la aplicación: no tienen endpoints de edición o borrado y sus modelos rechazan actualizaciones/borrados Eloquent. Los ajustes se registran como solicitud de conteo y solo producen movimiento al ser aprobados. La persona que cuenta no fija el costo; si se agregan existencias sin costo vigente, el aprobador lo proporciona. Las solicitudes pendientes se pueden aprobar o rechazar una sola vez; un conteo cuyo saldo base cambió debe volver a contarse.
- Los servicios/productos sin `controla_existencias`, productos inactivos o eliminados y almacenes inactivos o eliminados no admiten movimientos. No se permite desactivar, archivar ni cambiar a servicio un producto mientras conserve saldo; no se permite desactivar o retirar un almacén con saldo o ajustes pendientes.
- Las entradas/salidas manuales y el saldo inicial requieren el permiso empresarial específico de registrar movimientos; los traslados requieren `inventario.trasladar`; un conteo requiere `inventario.contar`; aprobar/rechazar un ajuste requiere `inventario.ajustar` y `inventario.aprobar_ajustes`. Toda consulta se limita a la empresa activa y valida almacén/producto de esa empresa.

## Decisiones provisionales de compras

- La primera etapa cubre órdenes internas y recepciones parciales de artículos inventariables, con aprobación y recepción registradas por separado.
- La moneda base del negocio es PEN; ventas también permiten USD con tipo de cambio por documento. Ventas y los subtotales comerciales de órdenes de compra redondean cada línea a centavos mediante aritmética decimal exacta `HALF_UP`; el precio unitario de compra y el costo efectivo registrado al recibir mantienen hasta diez decimales para preservar la valoración de inventario. Las recepciones no generan CxP.
- Esta etapa no calcula impuestos ni crea obligaciones de pago. La orden y la recepción guardan cantidades, costos y referencias del documento del proveedor; las reglas tributarias peruanas y las cuentas por pagar se completan con los módulos tributario y financiero.
- Cada detalle de recepción enlaza con su operación de inventario. La recepción y todas sus entradas se confirman o revierten como una única transacción.
- La anulación solo aplica a borradores y órdenes aprobadas que aún no tienen recepciones. Las recepciones publicadas y su kardex son inmutables; las devoluciones parciales usan el flujo compensatorio inmutable descrito en la etapa de compras, sin liquidación financiera.
- El número de orden y el número de recepción son únicos por empresa. Una repetición con el mismo número no duplica el documento; una recepción solo consume cantidades pendientes y la fila de empresa serializa escrituras de compras e inventario en MariaDB/InnoDB.
- Los importes se calculan como decimales exactos. La columna de subtotal mantiene el tipo histórico `DECIMAL(40,10)`; los nuevos subtotales de orden se producen en centavos con máximo de treinta dígitos enteros. El cliente no envía moneda, estado, total ni cantidades ya recibidas. Los costos de detalle de recepción y kardex no se redondean a centavos.

## Decisiones vigentes de ventas

- Los pedidos y cotizaciones admiten productos inventariables y servicios sin control de existencias. Cantidades, entregas, existencias, kardex, recepciones, devoluciones y reversiones admiten seis decimales; la entrada valida y rechaza más de seis, no redondea silenciosamente.
- El precio se toma del catálogo o de una lista vigente de la empresa y queda fotografiado en el detalle. Las listas usan PEN o USD; el tipo de cambio debe enviarse al crear un pedido cuando la moneda difiera de la moneda base de la empresa. El cliente no puede enviar precios unitarios arbitrarios.
- Aprobar un pedido no reserva stock. Cada despacho valida el saldo vigente y utiliza `InventarioService`; se rechaza saldo insuficiente y no se entrega más que la cantidad pendiente del pedido.
- Cuando no hay lista, la moneda se toma de empresas.codigo_moneda; una lista vigente puede definir PEN o USD. Los precios, moneda, tipo de cambio, descuentos y afectaciones quedan fotografiados; la conversión de cotización conserva esos valores y no se recalcula al cambiar el catálogo. Las condiciones contado/crédito registran cuotas con porcentajes y vencimientos; los importes se calculan en backend a dos decimales y las cotizaciones copian su cronograma al convertirse.
- Solo se puede anular un pedido en borrador o aprobado sin despachos. Pedidos con despacho no se borran ni se anulan; las devoluciones parciales son compensaciones de inventario y se revierten con nuevos movimientos idempotentes. No producen efectos financieros ni fiscales.

## Etapas, dependencias y aceptación

### 0. Plataforma y seguridad multiempresa — base ya implementada; verificar al cambiar

**Dependencias:** ninguna.

Incluye autenticación Sanctum, empresas y membresías, empresa activa por token, middleware de contexto, sucursales, Spatie Teams, roles por empresa, autorización `can()`, protección transaccional del último administrador, configuración, terceros, productos/categorías/unidades y almacenes.

**Aceptación:** contexto solo desde token y middleware; rutas empresariales ordenan `auth:sanctum` antes de `empresa.contexto`; consultas vinculadas a `empresa_actual`; permisos evaluados dentro del team; pruebas de acceso cruzado y suite completa.

### 1. Inventario y valoración — implementada; DDL aplicado en la base local

**Dependencias:** productos/unidades y almacenes de empresa ya modelados; permisos `inventario.*` definidos. No depende de compras ni ventas.

Incluye saldos iniciales, entradas/salidas manuales, traslados, conteos y aprobación de ajustes, kardex inmutable y saldo por almacén/producto bajo promedio ponderado móvil. Agrega migraciones de saldo, operación, movimiento y solicitud de ajuste; rutas API protegidas; servicio transaccional; relaciones; y protecciones al archivar producto o almacén.

**Aceptación:** saldo y kardex coinciden después de cada operación; el costo se calcula sin `float`; no hay saldo negativo; transferencia es atómica y crea movimientos de origen/destino; un ajuste solo cambia saldo al aprobarse y un conteo obsoleto se rechaza; las relaciones y solicitudes no cruzan empresas; productos/almacenes inactivos y artículos sin control de existencias quedan excluidos; los movimientos históricos no se editan ni eliminan; pruebas de permisos, validación, rollback e aislamiento. Dos salidas concurrentes se verificaron con procesos y conexiones independientes contra MariaDB 10.4.32/InnoDB en un esquema aislado; SQLite no acredita ese bloqueo.

### 2. Compras — primera etapa implementada; DDL aplicado en la base local

**Dependencias:** terceros/proveedores, productos/unidades, almacenes e inventario. Las obligaciones y pagos se enlazan al módulo financiero de la etapa 5.

Incluye listar, crear y editar borradores, aprobar, anular antes de recepción, consultar recepciones y registrar recepciones parciales/completas, costos y referencias de documentos del proveedor. La primera etapa limita moneda a la configurada en la empresa y no calcula impuestos ni registra cuentas por pagar. La recepción publica entradas de inventario usando el servicio común de costos en la misma transacción. No se anula una orden que ya tiene recepciones; las devoluciones parciales posteriores se registran como documentos inmutables que generan una salida compensatoria al costo promedio vigente, sin liquidación financiera.

**Aceptación:** órdenes no alteran stock antes de recepción; las recepciones solo consumen cantidades pendientes; proveedor, productos y almacén se validan dentro de la empresa; transiciones autorizadas y auditables; las referencias enlazan recepciones y kardex; sobre recepción provoca rollback; pruebas parciales, anulación, permisos y aislamiento. Impuestos y cuentas por pagar se completan en sus etapas respectivas.

### 3. Ventas — pedidos, despachos, servicios, listas de precios y nota interna implementados

**Dependencias:** terceros/clientes, productos, precios, inventario y compras/recepciones para contar con costo.

Incluye borradores, aprobación, despacho parcial, cumplimiento de servicios, listas vigentes, PEN/USD, tipo de cambio, cotizaciones convertibles, descuentos/impuestos configurables, cuotas, numeración automática por empresa/tipo/serie, devoluciones parciales y reversiones compensatorias de productos. Cada devolución enlaza una recepción/despacho, valida la cantidad neta pendiente, utiliza idempotencia y registra una compensación de inventario; las devoluciones de venta restituyen existencias al costo histórico del despacho. Una devolución vigente de venta también reduce el neto que aún puede reconocerse en un documento financiero; su reversión reabre esas unidades. Las cuotas ya facturadas no se ajustan automáticamente: notas de crédito, reintegros y saldos a favor quedan en la etapa de liquidación financiera. Una reversión agrega nuevos movimientos y nunca edita los originales; la reversión de venta requiere existencias disponibles para retirar. Cuando todos los artículos y servicios de un pedido quedan atendidos, una transacción emite su nota interna única con serie `NV`; se apoya en los snapshots del pedido y no crea efectos fiscales, financieros ni de inventario. El backend valida aislamiento y fotografía datos de origen.

**Aceptación:** no se despacha más de lo disponible ni de lo pedido; aprobación no reserva stock; el precio se fotografía desde catálogo/lista y el tipo de cambio queda conservado; cliente/productos/almacén/lista pertenecen a la empresa; el despacho enlaza con kardex en una transacción; pedidos despachados no se anulan; pruebas de aislamiento, permisos, estados y rollback. Migraciones aditivas de ventas/listas ya están aplicadas en la base local; verificar cada otro entorno por separado.

### 4. Ventas comerciales e impuestos — descuentos y snapshots implementados

**Dependencias:** pedidos/despachos, listas de precios, terceros y configuración tributaria.

Descuentos porcentuales por línea/documento, impuestos configurables por empresa, términos contado/crédito con cuotas, series automáticas, nota interna al completar el pedido y devoluciones con reversión compensatoria de inventario están implementados para los flujos actuales. Las afectaciones tienen códigos internos configurables; los importes se calculan con BigDecimal, HALF_UP y dos decimales, y los documentos conservan snapshots al convertirse. Las devoluciones no crean notas de crédito ni liquidaciones. Faltan cuentas por cobrar y efectos financieros. No afirmar cumplimiento SUNAT hasta validar catálogos/especificaciones.

**Aceptación:** importes recalculados en backend con `BigDecimal`; políticas de delegación explícitas; cada transición conserva auditoría y snapshot; conversión/reintento no duplica; devoluciones compensan sin borrar historial; aislamiento multiempresa y rollback probados.

### 5. Cuentas por cobrar y por pagar — obligación y aplicación inicial implementadas

**Dependencias:** pedidos/despachos/servicios y recepciones/facturas de proveedor; caja y bancos para ingresar/sacar dinero.

Las cotizaciones, pedidos, despachos, recepciones y notas internas no generan deuda. Al confirmar un documento comercial de venta no fiscal se reconoce CxC solo por las cantidades netas ya despachadas (menos devoluciones vigentes) o servicios atendidos; la facturación parcial no puede superar esas cantidades ni repetir importes. Al confirmar una factura de proveedor vinculada a órdenes y recepciones se reconoce CxP; comprobantes duplicados por proveedor y facturación superior a recepciones se rechazan. Ambos generan cronogramas y cuotas. Los cobros y pagos admiten aplicaciones parciales a varias cuotas, anticipos/saldos no aplicados, aplicación posterior e idempotencia. El saldo se deriva de aplicaciones vigentes menos reversiones; no se mantiene como dato editable duplicado. Reversiones son movimientos compensatorios completos y append-only. Una devolución posterior a una obligación reconocida aún no genera nota de crédito ni reembolso; requiere su flujo explícito de liquidación financiera.

**Aceptación:** obligaciones nacen solo al confirmar los documentos financieros indicados; aplicaciones transaccionales no superan saldos de cuota ni disponibilidad del origen; reintentos no duplican; reversiones vuelven a abrir el saldo sin borrar historial; aislamiento, fechas de corte, moneda y rollback probados. Quedan pendientes liquidar financieramente devoluciones y vincular los futuros comprobantes fiscales sin duplicar obligación.

### 6. Caja y bancos — operaciones esenciales implementadas

**Dependencias:** CxC/CxP para cobros y pagos; tesorería puede registrar ingresos/egresos manuales y transferir fondos.

La configuración incluye cajas, cuentas bancarias (solo últimos cuatro dígitos opcionales) y medios de pago. Una caja admite una sesión abierta a la vez; apertura y cierre conservan saldos esperados/declarados y diferencia. Un libro inmutable deriva los saldos. Se registran cobros/pagos, ingresos/egresos manuales, transferencias entre cajas y bancos de la misma moneda y reversiones compensatorias. Los servicios bloquean empresa y origen antes de calcular disponibilidad, conservan fecha/tipo de cambio y usan claves idempotentes; no permiten egresos sobre saldo. Toda operación debe tener exactamente un origen y las transferencias dos orígenes válidos de la misma empresa.

La conciliación bancaria registra extractos con líneas normalizadas, comprueba saldo inicial + ingresos - egresos = saldo final, propone y confirma coincidencias 1:1 por empresa/cuenta/moneda/sentido/importe exactos, conserva la fecha para revisión y cierra solo cuando cada línea tiene un vínculo activo. Conciliar y desconciliar son eventos auditables append-only; un movimiento no se vincula dos veces. Reimportar exactamente el mismo periodo y contenido retorna el extracto existente; un contenido distinto para la misma cuenta y periodo devuelve conflicto hasta que exista un flujo explícito de corrección. La pantalla admite carga de CSV normalizado (encabezados `fecha,referencia,descripcion,sentido,importe`, en cualquier orden; máximo 1 MB y 1,000 líneas), permite revisar/editar líneas antes de enviarlas y deja al backend como autoridad de validación. No hay parser específico por banco ni conciliación automática de comisiones/agregados.

El libro de movimientos pagina por empresa y limita cajas/bancos según sus permisos. Las relaciones con cobros, pagos y terceros requieren además el permiso de lectura CxC/CxP correspondiente; tener acceso al origen de tesorería no revela por sí solo información de cartera.

**Aceptacion:** saldos por origen/moneda se calculan desde el libro; las transferencias entre monedas guardan snapshots de origen y destino; una reversion conserva importes nominales y tasas historicas de su fecha; saldos negativos, ids de otra empresa y reintentos conflictivos se rechazan. Concurrencia de transferencias PEN/USD verificada en MariaDB/InnoDB con conexiones independientes sobre un esquema de pruebas ya existente. Pendiente: registrar la diferencia cambiaria en contabilidad cuando exista un mayor general y definir el tratamiento operativo de reembolsos de saldo a favor.

### 7. Reportes y consultas gerenciales — inventario, ventas y antigüedad financiera implementados

**Dependencias:** compras, ventas, inventario, caja/bancos y cuentas.

Incluye resumen, detalle de ventas despachadas, valorización de inventario, exportación CSV, impresión del reporte y antigüedad de saldos CxC/CxP con fecha de corte y tramos no vencido/1–30/31–60/61–90/más de 90 días. Los saldos se reproducen desde cuotas, aplicaciones y reversiones vigentes. Las vistas JSON requieren `reportes.ver` y lectura CxC o CxP; el CSV de antigüedad requiere `reportes.exportar` y lectura de la cartera correspondiente, sin requerir permiso de vista. El dashboard usa conteos y saldos actuales de la API, incluyendo deuda por moneda si la autorización cubre el módulo; la utilidad bruta de ventas se mantiene como estimación y no equivale a contabilidad.

Si el resumen y la empresa activa no informan la moneda base, la interfaz muestra los equivalentes base como no disponibles y no los etiqueta con una moneda supuesta.

**Aceptación:** totales conciliables con movimientos fuente; filtros obligatorios de empresa; límites de exportación y permisos probados; índices revisados.

La interfaz distingue esos permisos: con `reportes.ver` permite consultar el JSON; con solo `reportes.exportar` y lectura de cartera abre un modo de descarga CSV que no consulta el JSON ni muestra filas. La exportación queda restringida a las carteras autorizadas.

### 8. Integración tributaria peruana

**Dependencias:** terceros/documentos fiscales, productos y catálogos oficiales, ventas, compras, configuración legal y seguridad de credenciales.

Incluye catálogos SUNAT, comprobantes electrónicos, notas, guías de remisión, firma/envío/consulta y estados de aceptación/rechazo. Integración externa requiere credenciales y decisiones de proveedor, que se solicitarán solo al llegar a esa etapa.

El código opcional de unidad de medida se normaliza y valida estructuralmente (1–3 caracteres alfanuméricos ASCII); queda pendiente importar y versionar el catálogo oficial completo para validar pertenencia y mantener trazabilidad de la versión usada. El Anexo II de la R.S. 237-2023/SUNAT usa Rec. 20 Revision 13 en su contexto de importación de existencias, mientras que el Anexo E de 2017 y la guía UBL 2.1 consultada identifican Revision 4 para CPE. No unificar ambas referencias hasta comprobar la revisión usada por el validador CPE vigente, ni presentar la validación de forma como certificación SUNAT.

**Aceptación:** payload conforme a la versión oficial vigente; credenciales fuera del repositorio; entorno de pruebas/homologación separado; trazabilidad, reintentos e idempotencia; ninguna emisión se declara aceptada sin respuesta verificable.

### 9. Frontend React + Vite — base funcional implementada

**Dependencias:** contratos API suficientemente estables, especialmente autenticación, selección de empresa y permisos.

La aplicación `frontend/` integra login/registro, selección PAT de empresa, navegación por permisos y pantallas API para empresa, usuarios/roles, terceros, productos, inventario/kardex, compras, ventas, documentos financieros de venta, facturas de proveedor, reportes, tesorería y conciliación bancaria. `FacturasProveedorPage` crea/edita borradores desde recepciones, permite consultar ficha/vencimientos y confirma por separado para que el servidor reconozca CxP. `DocumentoFinancieroVentaPage` emite documentos comerciales no fiscales por cantidades entregadas o servicios atendidos y permite consultar ficha/cronograma de CxC; el importe se calcula y valida en backend. Los documentos confirmados se presentan como inmutables. El dashboard consulta conteos y saldos de la API real. Tesorería ofrece sesiones de caja, cobros/pagos multi-documento, reversiones, ingresos/egresos, transferencias y antigüedad de saldos; la conciliación presenta extractos, candidatos, vínculos y cierre; el libro reconoce reversiones al recargar. El PAT se mantiene en `sessionStorage`; el cambio de empresa descarta visualmente la pantalla anterior mientras actualiza el contexto. `npm test` usa el runner nativo de Node y `npm run test:e2e` incluye smoke tests simulados; el test opt-in de integración real con Laravel se ejecuta con `CAMDIX_E2E_LARAVEL=1` y servidor conectado a un esquema MariaDB de pruebas aislado.

**Aceptación parcial:** el test integrado registra usuario y empresa, selecciona empresa por PAT, prepara catálogos, crea/aprueba/recibe compra y crea/aprueba/despacha venta desde UI, registra devoluciones parciales de ambos flujos y sus reversiones, registra/confirma factura de proveedor, valida CxP con pagos parciales, emite documento comercial no fiscal, registra cobro CxC, consulta reportes y concilia/cierra el extracto con Laravel real y MariaDB aislado. Seis smoke E2E adicionales cubren sesión, navegación por teclado, permisos, reportes y conciliación simulada. La base incluye skip link y foco visible, pero falta revisión WCAG extensa. Pendientes: contraste y foco en todos los diálogos, expiración/cambio de token más allá de 401, liquidación financiera de devoluciones. El recorrido deja fixtures en el esquema aislado.

### 10. Pruebas integrales, seguridad, rendimiento y producción

**Dependencias:** módulos funcionales y frontend.

Incluye pruebas de contratos, cargas críticas, seguridad multiempresa, observabilidad, backups/restauración, despliegue, rotación de secretos y concurrencia MariaDB/InnoDB. La protección del último administrador, la disponibilidad de egreso, la conciliación de una misma línea y las salidas de inventario tienen verificaciones concurrentes en un esquema aislado con conexiones independientes. No usar la base de desarrollo para experimentos concurrentes ni crear bases sin autorización.

**Aceptación:** procedimientos reproducibles; pruebas con el mismo motor que producción para concurrencia; recuperación verificada en entorno autorizado; revisión de dependencias, permisos y secretos; checklist operacional completo.

### 11. Preparación SaaS y administración de plataforma

**Dependencias:** aislamiento y operación estable; decisión de negocio sobre planes/límites y proveedor de suscripciones.

Incluye planes, suscripciones, límites, medición y herramientas de plataforma con permisos separados `plataforma.*`, sin exponerlos a administradores empresariales.

**Aceptación:** capacidades de plataforma no delegables por empresas; límites aplicados transaccionalmente; ciclo de suscripción auditable; decisión de proveedor/negocio documentada.

## Verificaciones comunes por etapa

- Inspeccionar archivos y `git status` antes de editar; preservar todos los cambios locales.
- Ejecutar pruebas dirigidas y luego `D:\tools\php83\php.exe artisan test`.
- Ejecutar `D:\tools\php83\php.exe vendor/bin/pint --test <archivos PHP modificados>` y `git diff --check`.
- Revisar rutas con `route:list`, middlewares, relaciones y consultas de ámbito.
- Ejecutar migraciones en SQLite de pruebas. Para MariaDB, confirmar el destino y respaldo antes de ejecutar solo migraciones aditivas autorizadas; nunca usar comandos destructivos.
- No leer `.env` y no hacer commit/push sin autorización.
- Registrar resultados reales, migraciones pendientes, riesgos y siguiente tarea en `PROGRESO.md`.

## Precisión comercial vigente — 2026-12-07

- Nuevas operaciones de pedidos/cotizaciones redondean importes monetarios a dos decimales con BigDecimal y HALF_UP; el esquema decimal de diez posiciones se conserva como capacidad física y para compatibilidad, pero no implica cobrar fracciones de centavo.
- Las cantidades de ventas, compras e inventario admiten seis decimales mediante `2026_12_07_119000_expand_cantidades_a_seis_decimales.php`; otros entornos deben ejecutar esa migración aditiva antes de recibir cantidades con más de cuatro decimales.

## Validación E2E y compatibilidad MariaDB — 2026-12-08

- La E2E real encontró que el nombre `reversion_devolucion_compra_entrada` superaba el `VARCHAR(32)` del kardex en MariaDB. La migración aditiva `2026_12_08_090000_expand_tipo_movimientos_inventario.php` aumenta `movimientos_inventario.tipo` a 50 caracteres; quedó `Ran` en la base local y en el esquema aislado tras generar y verificar respaldos lógicos. Su `down()` evita truncar historial.
- La E2E ahora comprueba desde navegador las devoluciones parciales de compra y venta y sus reversiones, además de cobro, pago, documentos comerciales, reportes y conciliación. Esto valida presentación e integración funcional, pero no liquida financieramente la devolución.
- Próxima etapa concreta: revisar y corregir accesibilidad/estados de sesión del frontend; después definir el tratamiento de reembolsos y saldos a favor antes de implementar la liquidación financiera de devoluciones.

## Estado vigente — liquidación financiera de devoluciones de venta — 2026-12-08

La etapa de liquidación de devoluciones ya implementa notas de crédito comerciales no fiscales. La devolución toma un snapshot de las cantidades facturadas disponibles en su fecha; una factura posterior no crea un crédito retroactivo. La nota se vincula a los documentos y cuotas de CxC de origen, aplica el importe a la deuda abierta y conserva cualquier excedente como saldo a favor del cliente. Ese saldo puede aplicarse a varias cuotas del mismo cliente y moneda. Las aplicaciones reducen el saldo de CxC y el reporte de antigüedad; la reversión append-only de la nota vuelve a abrir el saldo. Una devolución que tenga nota activa primero debe revertir la nota. El movimiento de efectivo de un reembolso no está implementado.

Las migraciones `2026_12_08_100000_create_notas_credito_venta_tables.php` y `2026_12_08_101000_grant_credit_note_permissions.php` se aplicaron individualmente en la base local autorizada `camdix_erp` después de revisar conexión, estado, SQL y respaldo. En esa base figuran `Ran`; validar cada otro entorno por separado. La integración React cubre emisión/reversión desde devoluciones y aplicación de saldo a favor desde Cobranzas.

**Verificación de etapa:** PHP 8.3.37, suite completa **244/2,143**, pruebas financieras dirigidas **9/147**, frontend `npm test` **7/7**, lint y build aprobados, `route:list --path=api -v` (192 rutas), Pint dirigido y `git diff --check` aprobados. La base MariaDB/InnoDB aceptó las claves foráneas compuestas y mantiene las tablas nuevas en InnoDB. No se afirma prueba de concurrencia real para aplicación de notas; SQLite solo verifica lógica y rollback.

**Siguiente etapa concreta:** transferencias entre cuentas PEN/USD con tasa histórica, importes por moneda, diferencias cambiarias y reversión compensatoria; validar si el esquema actual basta antes de crear cualquier migración. Después completar E2E de navegador para saldos a favor y reembolsos explícitos, y retomar cierre integral del MVP.
## Estado vigente - transferencias PEN/USD - 2026-12-08

La migracion aditiva 2026_12_08_102000_add_multi_currency_transfer_snapshots.php incorpora snapshots de moneda/importe/tasa de destino, equivalentes base, ratio de conversion y diferencia cambiaria, y agrega moneda de origen a la tabla de reversiones. Hace backfill de filas antiguas como transferencias de la misma moneda; down() se niega a quitar los snapshots si ya existen transferencias/reversiones multimoneda. Se aplico por ruta unica en camdix_erp y en el esquema aislado existente camdix_erp_concurrency_test_20261207_102010, ambos MariaDB 10.4.32/InnoDB, despues de revisar migrate:status, migrate --pretend, destino y respaldos. No se ejecutaron migraciones destructivas.

Respaldo previo local: D:/CAMDIX-ERP/backups/camdix_erp_pre_transfer_fx_20261208_155009.sql (167,950 bytes; SHA-256 1931987f9c94438ec22517d2a6ecde00ccf35a05222b2b2976841d7ec4939b8f). Respaldo previo del esquema de concurrencia: D:/CAMDIX-ERP/backups/camdix_erp_concurrency_test_20261207_102010_pre_transfer_fx_20261208_155213.sql (651,607 bytes; SHA-256 5dc62920947182786bd2eac9b5a3a0d69f2c03fa269a7c12389a95a0ce7fb74c).

La API valida ambos origenes desde la empresa activa, registra dos movimientos en sus monedas y tasas correspondientes y calcula diferencia_cambio = importe_destino * tasa_destino - importe_origen * tasa_origen, redondeada a centimos. La reversion usa los importes originales y tasas de la fecha de reversion. No existe todavia un plan de cuentas/mayor general para postear esa diferencia como ganancia o perdida.

Verificacion de etapa: PHPUnit PHP 8.3.37 **245 pruebas / 2,165 aserciones**; tesoreria dirigida **8/166**; npm test **7/7**; Playwright smoke **9 aprobadas / 2 opt-in omitidas**; E2E real FX **1/1 aprobada**; lint, build y Pint aprobados. En MariaDB/InnoDB dos procesos/conexiones compitieron por transferir 80 PEN desde saldo 100: una transfirio 20 USD y la segunda se rechazo; saldos finales 20 PEN y 30 USD. La prueba de UI real tambien transfirio PEN/USD y revirtio; saldos regresaron a 100 PEN/10 USD. Los fixtures se conservaron.

Siguiente etapa: completar el recorrido amplio Playwright/Laravel/MariaDB aislado. Su primer intento se detuvo en la lectura de devoluciones porque ese esquema aun tiene Pending las migraciones aditivas 2026_12_08_100000 y 2026_12_08_101000; no se ejecutaron. Crear y verificar respaldo fresco antes de aplicarlas solo en el esquema de pruebas, nunca sobre camdix_erp. Luego continuar con reembolsos de saldos a favor.

## Estado vigente — pruebas integrales, tesorería FX y administración de plataforma — 2026-12-08

### Comprobaciones completadas

- El flujo Playwright amplio de compra, venta, devoluciones, documentos comerciales, CxC/CxP, cobranzas, reportes y conciliación se ejecutó contra Laravel y una base MariaDB de pruebas aislada. Las migraciones 100000 y 101000 se aplicaron allí de forma individual después de revisar destino y respaldo; los fixtures quedaron conservados. La transferencia PEN/USD se probó desde navegador y API reales, incluida su reversión.
- Las pruebas de concurrencia de transferencia PEN/USD usaron conexiones independientes sobre un esquema InnoDB existente; un intento fue aceptado y el segundo rechazado al consumir el mismo saldo. No se usó la base de desarrollo para experimentos concurrentes.
- La administración de plataforma cuenta con operadores separados de `users`, PAT de ocho horas con `empresa_id = NULL`, middleware `plataforma.operador`, listado de empresas, activación/suspensión con motivo y auditoría consultable. La UI `/plataforma` conserva un token separado de la sesión tenant.
- La migración aditiva `2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php` prepara operadores y auditoría, pero permanece **Pending** en `camdix_erp`. La suite SQLite prueba el esquema/flujo; todavía no se ha desplegado el portal sobre MariaDB.
- La ruta automatizada para crear un respaldo reciente de `camdix_erp` fue bloqueada por la política de ejecución. No se generó un respaldo ni se ejecutó la migración 110000. No sustituir este requisito con un respaldo antiguo.

### Verificación actual

- PHP 8.3.37: suite completa **250 pruebas / 2,201 aserciones**; `PlataformaApiTest` **5/41**.
- Frontend: `npm test` **8/8**; Playwright **10 aprobadas / 2 integraciones reales omitidas por condición optativa**, incluido el flujo del portal y consulta de auditoría; lint y build aprobados.
- Laravel Pint (`--test`) para archivos PHP de la etapa y `git diff --check` aprobados. No se ejecutaron migraciones durante estas pruebas; la única migración local pendiente es la de plataforma.
- Estimación de cobertura: **ERP 64%**, contando SaaS, contabilidad, preparación fiscal y operación; **MVP comercial 93%**, contando funcionalidades navegables/integradas y los flujos financieros actuales. Esas cifras reflejan cobertura funcional, no preparación de producción.

### Orden de continuación

1. Crear un respaldo lógico reciente con la vía operativa aprobada, confirmar integridad y destino de MariaDB y aplicar únicamente la ruta de migración 110000 si la verificación lo permite.
2. Ejecutar la E2E del portal contra Laravel y MariaDB aislada existente tras instalar allí el esquema, conservando los fixtures.
3. Preparar una capa provider-neutral para futura facturación electrónica que relacione un comprobante fiscal a la obligación comercial ya reconocida, sin emitir documentos ni duplicar CxC.
4. Para planes, suscripciones y cobro SaaS falta política de precio, ciclo, límites y mora; desarrollar pantallas y reportes que no dependan de esas decisiones, y no automatizar suspensiones por deuda.

## Actualización — preparación electrónica y datos demo — 2026-12-08

El reporte `GET /api/documentos-financieros-venta/{documento}/preparacion-electronica` y su consulta desde el detalle están implementados. Solo leen el documento comercial y la CxC existente, enumeran requisitos pendientes y no emiten ni crean obligaciones. La etapa pasó la prueba dirigida (9 pruebas / 158 aserciones), suite backend (250 / 2,217), frontend (8/8), Playwright (11 aprobadas / 2 integraciones reales optativas omitidas), lint, build, Pint y `git diff --check`.

Siguiente: preparar datos demo idempotentes y opt-in para un entorno aislado y continuar guía de instalación/hardening. No ejecutar un seeder sobre `camdix_erp` sin confirmar el objetivo y autorización. Para el portal SaaS, la migración de operadores/auditoría continúa pendiente hasta disponer del respaldo reciente requerido.
## Actualización — catálogo demo opt-in — 2026-12-08

El seeder por defecto ya no crea usuarios genéricos. `camdix:datos-demo {empresa_id}` prepara únicamente el catálogo maestro demostrativo y se niega a operar en `camdix_erp`; solo acepta SQLite en memoria de pruebas o MariaDB local `camdix_erp_demo_*`. No carga stock ni crea compras, ventas o deudas. Seis pruebas / 31 aserciones verifican la idempotencia, preservación de registros, aislamiento y guardia de entorno; la suite completa quedó en 256 pruebas / 2,248 aserciones.

Pendiente: ampliar la experiencia demo con escenarios transaccionales únicamente en un esquema aislado aprobado. No generar claves de acceso demo predecibles ni ejecutar el comando contra una base de usuario.
## Verificacion MariaDB y portal de plataforma - 2026-12-08

La migracion 2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php se aplico con --path despues de comprobar MariaDB 10.4.32, destino y respaldo reciente tanto para camdix_erp como para el esquema de concurrencia existente. En ambos, el estado es Ran; administradores_plataforma y auditorias_plataforma existen y sus FKs a operador y empresa usan RESTRICT. Se conserva un respaldo previo verificado por destino, con digest en PROGRESO.md.

La nueva prueba opt-in frontend/e2e/laravel-platform-integration.spec.js verifica login, suspension, auditoria y separacion del PAT tenant con el API real. Los escenarios amplios de compra/venta/obligaciones/tesoreria, FX y concurrencia InnoDB tambien pasaron en el esquema aislado. No se borraron fixtures ni se ejecutaron comandos destructivos.

### Orden de continuacion

1. Completar accesibilidad/responsive y endurecimiento operacional del frontend/API, con verificacion real y sin exponer secretos.
2. Validar restauracion solo cuando exista un esquema desechable expresamente autorizado; no crear bases de datos ni restaurar sobre camdix_erp.
3. Mantener pendientes los planes, precios, ciclos, limites y mora hasta que exista politica comercial; no implementar cobros SaaS ni suspensiones automaticas por deuda.
4. Mantener la preparacion electronica en modo no emisor. Cualquier integracion fiscal requiere proveedor y homologacion definidos y debe enlazar la CxC existente sin duplicarla.
## Actualización de continuación — accesibilidad — 2026-12-08

Completada la corrección de foco modal y navegación móvil del portal, ajustes de contraste en texto pequeño, nombres accesibles en controles detectados y anuncios de resultados financieros. Verificación: frontend 8/8, Playwright 11 aprobadas / 3 integraciones optativas omitidas, lint y build aprobados.

Siguiente paso técnico: conectar errores de validación estructurados a cada control con `aria-invalid`/`aria-describedby` y realizar una revisión de teclado/lector de pantalla sobre autenticación, documentos comerciales y liquidaciones. No declarar conformidad WCAG todavía. Continuar en paralelo con instalación/hardening; no crear esquemas de base de datos para pruebas ni restauraciones sin autorización.
Nota de verificación: una pasada inicial de Playwright con cuatro workers alcanzó el timeout predeterminado de 5 segundos en la espera de un saldo a favor, fuera del flujo del portal. La prueba aislada y la suite con un worker pasaron; se amplió únicamente esa espera a 10 segundos y la suite predeterminada de cuatro workers volvió a pasar (11 aprobadas / 3 integraciones optativas omitidas).
## Actualización — errores 422 accesibles — 2026-12-08

`DocumentoFinancieroVentaPage` asocia errores estructurados de Laravel con campos de cantidad, fecha, condición de pago y cuotas. La prueba Playwright verifica `aria-invalid` y la referencia `aria-describedby` para la cantidad. Frontend 8/8; E2E 12 aprobadas / 3 integraciones optativas omitidas; lint y build aprobados.

Siguiente: llevar el patrón a factura de proveedor y cobro/pago, y revisar navegación con lector de pantalla. Mantener pendiente la certificación WCAG y seguir con la preparación operativa; no crear esquemas o restauraciones para pruebas sin autorización.
El mapeo de errores de líneas respeta los índices originales de pantalla aunque el envío omita renglones vacíos; la E2E usa dos productos y confirma que el 422 del primer detalle enviado no marque una fila distinta.
## Actualización — accesibilidad de validaciones financieras — 2026-12-08

Los formularios financieros de venta, facturas de proveedor, cobros y pagos presentan errores 422 junto a sus controles con `aria-invalid` y `aria-describedby`; las líneas omitidas al serializar se mapean de vuelta al renglón visible. La cobertura de producto y del MVP no cambia por esta mejora transversal. La revisión manual con teclado y lector de pantalla, el hardening operativo y la documentación de instalación continúan pendientes.

**Próxima etapa:** revisar autenticación y los flujos financieros con teclado y lector de pantalla, registrar barreras reproducibles y corregirlas con pruebas. No declarar conformidad WCAG ni usar esquemas de producción para experimentos.

## Actualización — autorización de reportes — 2026-12-08

Corregir exposición por `reportes.ver` general: el resumen se filtra por permisos granulares de ventas, compras e inventario; detalle/exportación de ventas exigen `ventas.ver`; costos de kardex y márgenes exigen además `inventario.ver`. React oculta secciones no autorizadas. PHPUnit: 258 pruebas / 2.273 aserciones; frontend 8/8; Playwright 17 aprobadas / 3 integraciones reales optativas omitidas; lint, build, Pint y `git diff --check` aprobados. Sin migraciones.

**Siguiente:** detalle de compras/recepciones protegido por `compras.ver` y E2E de autorización. Después, continuar revisión manual con teclado/lector de pantalla. Los reembolsos de saldo a favor quedan en el backlog hasta definir la cuenta y el medio de salida y cómo se concilian; no registrar pagos sin una operación financiera trazable.

## Actualización — detalle de compras recibidas — 2026-12-08

El reporte `GET /api/reportes/compras` y su sección React ya consultan recepciones reales paginadas, filtradas por periodo y por `empresa_actual`; requieren `reportes.ver` + `compras.ver`. CSV requiere además `reportes.exportar` y neutraliza fórmulas. Las pruebas verifican aislamiento entre empresas, costos, paginación, permisos y exportación. Verificación acumulada: backend 259/2.312 (`ReportesApiTest` 7/102), frontend 8/8, Playwright 18 aprobadas / 3 integraciones reales optativas omitidas, lint/build/Pint y rutas aprobados. Sin migraciones.

**Siguiente:** revisión manual con teclado/lector de pantalla en autenticación, cambio de empresa y flujos comerciales/financieros, registrando problemas reproducibles. No declarar conformidad WCAG. Reembolso de saldos a favor sigue pendiente hasta definir cuenta de salida, medio de pago y conciliación.

## Actualizacion de plan - permisos del dashboard y rutas de notas de credito - 2026-12-08

Cerrada la brecha de presentacion del dashboard ante fallos de permisos: mientras el permiso efectivo no se confirme, la navegacion y las consultas del cliente fallan de forma cerrada; un reintento recupera el uso normal. Se agregaron anuncios accesibles a cargas financieras y prueba E2E de fallo/recuperacion. Tambien se retiro la duplicacion de las cinco rutas de notas de credito; el listado de rutas muestra cuatro rutas protegidas, una vez cada una.

Validacion final: backend 259 pruebas / 2.312 aserciones; frontend 8/8; Playwright 20 aprobadas y 3 integraciones reales optativas omitidas con un worker; lint, build, Pint y `git diff --check` aprobados. Una ejecucion inicial con carga paralela tuvo un timeout transitorio que no se reprodujo en la prueba aislada ni en la suite serial. Sin migraciones ni cambios de base de datos. ERP 65% / MVP 93% (estimaciones de alcance; no certifican accesibilidad ni preparacion productiva).

**Siguiente:** seguir accesibilidad manual con teclado/lector en flujos prioritarios; despues completar hardening/documentacion operacional. El reembolso requiere definir su cuenta de salida, medio y conciliacion antes de implementarse.
## Actualizacion de plan - cambio de empresa con teclado - 2026-12-08

Las E2E recorren login, seleccion inicial y cambio de empresa con teclado; demuestran que el dashboard carga permisos diferentes y no conserva enlaces de la empresa previa. Frontend: npm test 8/8, ESLint y Playwright serial 22/22; 3 integraciones reales siguen omitidas por ser optativas. La guia de instalacion raiz/backend coincide con los scripts y el proxy reales. Las integraciones MariaDB optativas siguen omitidas: no habia servidor local ni opt-in activo y no se consulto la base. No reemplaza una prueba manual de lector de pantalla. Backend conserva 259 pruebas / 2.312 aserciones y no cambio.

**Siguiente:** completar revision manual guiada de accesibilidad y la documentacion de instalacion/despliegue en un entorno local. Reembolso de saldo a favor sigue bloqueado por la falta de politica sobre caja/cuenta de salida y conciliacion.
## Actualizacion del plan - limitacion de autenticacion - 2026-12-08

Registro e inicio de sesion usan un limitador nombrado con cinco intentos por minuto por IP/ruta, sin compartir contador con el portal de plataforma. Las pruebas dirigidas (10/44) cubren rechazo, ausencia de efectos en los intentos excedidos y separacion de contadores. Verificacion final: backend 262 pruebas / 2.332 aserciones, Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni se consulto MariaDB.

**Siguiente:** continuar hardening de autenticacion y documentacion operacional, sin crear ni modificar bases de datos. La concurrencia real sigue pendiente hasta contar con un esquema MariaDB aislado autorizado; realizar tambien revisión manual de accesibilidad con teclado/lector cuando el entorno esté disponible.

## Actualizacion del plan - validacion accesible de formularios genericos - 2026-12-08

El CRUD compartido de `App.jsx` enlaza respuestas 422 de Laravel con campos simples, cuotas y renglones de detalle mediante `aria-invalid` y `aria-describedby`. Al editar o reordenar renglones elimina mensajes asociados a indices anteriores. E2E cubre errores de tercero y cantidad de venta, además de su limpieza. Frontend: `npm test` 8/8, ESLint, Playwright serial 24/24 (3 integraciones reales optativas omitidas) y build Vite aprobados. No hubo cambios backend ni migraciones.

**Siguiente:** revisión manual con teclado y lector de pantalla, registrar barreras reproducibles y corregirlas. Seguir con documentación de instalación/despliegue. La concurrencia InnoDB exige un esquema aislado autorizado; el reembolso requiere definir cuenta/medio de salida y conciliación.

## Actualizacion — escenarios comerciales demo — 2026-12-08

Se amplió el comando opt-in `camdix:datos-demo`: el modo predeterminado conserva únicamente el catálogo, mientras `--operaciones --usuario-id=...` requiere una cuenta existente con membresía activa. En una única transacción crea/reutiliza una compra recibida, comprobante de proveedor tipo 99 y CxP a crédito; luego procesa producto y servicio de venta, emite la nota interna al completar, y reconoce CxC con cronograma. Los documentos usan identificadores reservados demo; colisiones se rechazan y revierten. No genera usuarios, credenciales, cobros/pagos ni comprobantes fiscales. La guardia admite driver `mysql` o `mariadb` únicamente en bases locales `camdix_erp_demo_*` (o SQLite `:memory:` en pruebas).

La ejecución de escenarios se probó solamente con SQLite en memoria: pruebas dirigidas **14/88** y suite **270/2.389**, PHP 8.3.37. Pint y `git diff --check` pasaron. Frontend: `npm test` 8/8, Playwright 24 aprobadas / 3 integraciones reales omitidas, lint y build aprobados. `composer audit --locked` y el audit completo de npm no encontraron avisos. No se escribió en MariaDB ni se ejecutaron migraciones. La concurrencia MariaDB, revisión manual con lector de pantalla y el reembolso de saldo a favor siguen pendientes por entorno/política operativa. El avance funcional permanece estimado en ERP 65% / MVP comercial 93%; los escenarios de demostración no sustituyen preparación productiva.

**Siguiente:** revisar operaciones de instalación/despliegue y preparar la E2E real únicamente si el esquema aislado MariaDB ya existe y está autorizado; no crear esquemas ni activar el opt-in contra `camdix_erp`. Completar después la revisión manual con teclado/lector en un entorno asistido. El reembolso sigue esperando una política de cuenta de salida y conciliación.

## Continuidad operativa inmediata (2026-12-08)

1. E2E real de nota de credito completada: aprobada contra el esquema MariaDB aislado existente, conservando fixtures. No repetirla contra `camdix_erp`; ampliar solo con escenarios que aporten cobertura adicional.
2. Completar con una persona la revision manual de navegacion por teclado y lector de pantalla; las pruebas automatizadas no acreditan conformidad WCAG.
3. La migracion del portal de plataforma ya aparece `Ran` en `camdix_erp` y sus dos tablas existen. No repetirla; antes de cualquier migracion futura, confirmar destino, alcance y respaldo recuperable.
4. Mantener pendiente el flujo de reembolso hasta definir origen de fondos y tratamiento de conciliacion; y las suscripciones hasta que se acuerden politicas comerciales. Continuar en paralelo solo con trabajo que no dependa de esas decisiones.
5. Usar `OPERACION_DESPLIEGUE.md` como checklist de release; falta definir proveedor/dominios, cache compartido, RPO/RTO, restauracion y politica operativa de secretos para cualquier despliegue real.

## Actualizacion - concurrencia de saldo a favor de notas de credito - 2026-12-09

Se verifico `NotaCreditoVentaService::aplicarSaldoFavor` con dos procesos PHP y conexiones MariaDB/InnoDB independientes en el esquema aislado existente. Dos aplicaciones simultaneas de S/ 8.00 contra S/ 10.00 produjeron una aplicación aceptada y una respuesta 422; el saldo no se sobreaplicó. El script valida destino, migraciones y motores, y conserva los fixtures. Esta comprobación no cubre la concurrencia de emisión ni de reversión de notas.

La suite SQLite no sustituye esta verificación InnoDB: ambas capas pasaron de forma independiente. No se ejecutaron migraciones ni se escribió en `camdix_erp`. La primera ejecución del nuevo script falló por una longitud inválida de documento y dejó fixtures parciales en el esquema de pruebas; se conservaron sin limpieza.

**Siguiente tarea técnica:** verificar en el mismo esquema aislado que cobros y pagos concurrentes no puedan sobreaplicar una cuota. En paralelo, mantener pendientes la revisión manual con lector de pantalla, la política de reembolso/cuenta de salida y las decisiones comerciales necesarias para suscripciones.

## Actualizacion - concurrencia de aplicaciones de CxC y CxP - 2026-12-09

Se probaron `LiquidacionFinancieraService::aplicarCobro` y `aplicarPago` con PHP 8.3.37, MariaDB 10.4.32/InnoDB y conexiones independientes. En cada escenario, dos operaciones de S/ 70.00 compitieron por una cuota de S/ 100.00: una aplicación se aceptó y la otra se rechazó; el saldo persistente quedó en S/ 30.00. Los scripts guardan fixtures y solo aceptan el esquema aislado existente. No se usó `camdix_erp` ni se ejecutaron migraciones.

**Siguiente trabajo de concurrencia:** reversiones de notas de crédito. La política de reembolso, las reglas comerciales de suscripción y la revisión manual con lector de pantalla siguen pendientes por depender de decisión o intervención humana.

## Actualización — concurrencia de reversión de nota de crédito — 2026-12-09

La prueba real de `NotaCreditoVentaService::revertir` compitió dos solicitudes incompatibles desde procesos y conexiones MariaDB/InnoDB separados. Una registró la reversión y la otra obtuvo 409; la restricción única y el bloqueo de la nota preservaron una sola reversión. El script incluye un preflight de solo lectura y requiere el esquema aislado existente y las tablas InnoDB verificadas.

La suite backend quedó en **270/2,389**; frontend `npm test` **8/8**, ESLint y build Vite pasaron. Pint y `git diff --check` también pasaron. No se ejecutaron migraciones ni se modificó la base `camdix_erp`; los fixtures parciales de un primer intento se conservaron sin borrado.

**Siguiente:** probar concurrencia al emitir una nota de crédito para una devolución y revisar manualmente accesibilidad cuando se disponga de lector de pantalla. No implementar reembolsos ni políticas de suscripción sin las decisiones de cuenta/medio de salida, conciliación y ciclo comercial.

## Actualización — emisión concurrente de nota de crédito — 2026-12-09

En el esquema existente de pruebas MariaDB 10.4.32/InnoDB, se creó una venta completa, documento financiero y devolución mediante los servicios actuales. Dos procesos intentaron emitir notas distintas para la misma devolución: una se confirmó y la otra recibió 409. Se persistieron exactamente una nota, un detalle y una aplicación CxC por S/ 10.00. El helper valida destino, migraciones y motores, y conserva los datos del ensayo.

No se ejecutaron migraciones ni se escribió en `camdix_erp`. Suite PHPUnit: **270 pruebas / 2,389 aserciones**; Pint y `git diff --check` pasaron. Frontend: `npm test` **8/8**, ESLint y build Vite aprobados.

**Siguiente:** continuar con el chequeo operacional y accesibilidad asistida. Los reembolsos y planes SaaS continúan pendientes de decisiones de negocio.

## Actualización — CORS explícito del API — 2026-12-09

Se añadió configuración CORS para `api/*` con `CORS_ALLOWED_ORIGINS` como lista exacta HTTP(S), vacía por defecto y con comodines/rutas rechazados. Solo se permiten cabeceras JSON/Bearer; no cookies ni credenciales CORS. Las pruebas HTTP validan preflight, origen ajeno, origen permitido y que la cabecera `X-Empresa-Id` no se autoriza como mecanismo de contexto. Verificación PHP 8.3.37: CorsApiTest 3/17, suite 273/2.406, Pint y `git diff --check` aprobados. No hay migraciones ni cambios de base de datos.

**Siguiente:** para validar navegador en un despliegue de origen separado se necesita el dominio final, aún no documentado; no se crea una allowlist de ejemplo como si fuera real. Mantener la revisión manual de accesibilidad y la política de reembolsos como dependientes de una persona/decisión comercial.

## Actualización — smoke CORS y guardia de rutas API — 2026-12-09

Edge verificó el comportamiento del navegador entre un Vite local y Laravel: el origen expresamente permitido pudo leer la respuesta de una ruta API inexistente; un origen opaco fue bloqueado. El proceso usó SQLite en memoria y credencial Bearer sintética, sin tocar MariaDB. Se inspeccionaron 201 rutas y se añadió `ApiRouteMiddlewareTest`, que verifica Sanctum antes del contexto empresarial y separa rutas públicas, preselección y plataforma. Resultado: 788 aserciones dirigidas; suite completa 274/3.194; Pint aprobado. El CORS del dominio de despliegue final queda por configurar cuando exista.

**Siguiente:** controles de despliegue automatizables sin requerir dominios/datos reales. La revisión con lector de pantalla y la política financiera de reembolsos necesitan intervención humana; no se declara conformidad WCAG ni se inventa un flujo de salida de fondos.

## Actualización del plan — preflight local reproducible — 2026-12-09

Se añadió scripts/verificar-calidad.ps1 como control local repetible para PHP 8.3, Composer, Pint, PHPUnit con SQLite en memoria, pruebas unitarias/Playwright smoke React, lint/build y whitespace Git. Desactiva los escenarios optativos reales, rechaza configuración cacheada antes de PHPUnit, no vacía frontend/dist, no lee .env, no instala paquetes y no ejecuta migraciones ni consultas MariaDB.

Validación repetida: 274 pruebas backend / 3,194 aserciones; frontend 8/8 y Playwright smoke 25/25 con 3 integraciones reales optativas omitidas; Composer, Pint, ESLint, build y git diff --check aprobados. La concurrencia y DDL siguen requiriendo MariaDB/InnoDB en un esquema aislado autorizado.

Siguiente: ampliar las pruebas responsive a tablas y formularios financieros en viewport móvil. La revisión asistida con lector de pantalla, la política de reembolsos y el dominio final CORS continúan pendientes de persona o decisión externa.

## Actualización del plan — responsive financiero — 2026-12-09

Se cubrió en navegador una tabla de cobros y el formulario de registro a 375×812 px. La tabla se desplaza dentro de su región y el diálogo conserva sus límites sin ensanchar la página; no requirió cambios de CSS. Resultado del preflight: PHPUnit 274/3.194, frontend 8/8, Playwright 26 aprobadas y 3 integraciones reales optativas omitidas, Pint, Composer, ESLint, build y whitespace aprobados. No se ejecutaron migraciones ni se consultó MariaDB.

Siguiente: continuar los controles de despliegue automatizables. Accesibilidad asistida, política de reembolsos y dominio CORS final requieren intervención externa. La prueba de concurrencia MariaDB requiere esquema aislado autorizado.

## Actualización del plan — auditoría de dependencias — 2026-12-09

Se añadió un comando de solo lectura para revisar dependencias bloqueadas antes de releases. Composer no reportó advisories; NPM reportó cero vulnerabilidades en los grafos runtime y desarrollo. El script requiere internet y PHP 8.3, pero no instala ni actualiza paquetes.

Las validaciones de entorno destino, backups/restauración, concurrencia InnoDB y CORS final dependen de un host/esquema aislado autorizado y decisiones del responsable. Continuar mientras tanto con controles estáticos sin acceso a datos.

## Actualización del plan — hardening HTTP y paquete — 2026-12-09

Se añadieron cabeceras HTTP generales antes de CORS, con prueba para web, API y preflight. Se automatizó la verificación del bundle Vite y se separó la auditoría online de dependencias bloqueadas. Validación: PHPUnit 275/3.223, frontend 8/8, Playwright 26 aprobadas y 3 integraciones reales omitidas, Pint/Composer/ESLint/build y checks Git aprobados; Composer sin avisos y NPM 0 vulnerabilidades. HSTS/CSP no se habilitan hasta verificar host, TLS, proxy y origen del cliente.

Siguiente: mantener controles de entorno destino y recuperación pendientes hasta contar con host y autorizaciones; completar preparación documental y automatizable que no dependa de secretos o acceso a datos.

## Actualización del plan — CI reproducible — 2026-12-09

Se añadió un workflow GitHub Actions con dos jobs aislados: backend PHP 8.3.37/SQLite en memoria y frontend Node 24/Playwright Chromium. Incluye Composer/NPM audit, Composer validate, Pint, PHPUnit, unit tests, smoke E2E, ESLint, build y auditoría del bundle. No accede a MariaDB, no ejecuta migraciones ni requiere secretos; las acciones están fijadas por SHA y el token tiene permiso de lectura.

El preflight local repetido con el workflow presente pasó con 275 pruebas / 3.223 aserciones backend, 8 pruebas unitarias frontend, 26 smoke E2E aprobados y 3 integraciones reales omitidas, además de Composer, Pint, ESLint, Vite, auditoría de bundle y `git diff --check`. El YAML y sus jobs/acciones se validaron localmente. El resultado remoto está pendiente porque no se publicó el cambio.

Siguiente: obtener y revisar el primer run de CI al publicar cambios. Mantener pendientes las decisiones de política de reembolsos y configuración del host, mientras se avanza en controles técnicos independientes.

## Actualización del plan — regresión accesible de teclado — 2026-12-09

El smoke Playwright de navegación ahora comprueba el contorno de foco de 3 px del skip link y que `prefers-reduced-motion` reduzca la duración de transiciones. La prueba específica pasó; verificación frontend completa: 8/8 unitarias, 26 E2E y 3 integraciones reales optativas omitidas, ESLint aprobados. PHPUnit 275/3.223 y Pint/Composer/build/bundle pasaron en el preflight integral de esta continuidad. No se realizaron pruebas con lector de pantalla ni se declara conformidad WCAG.

Siguiente: revisar el resultado remoto del workflow CI al publicarlo. Mantener pendiente revisión manual asistida, política de reembolsos/suscripciones y configuración del host final.

## Parámetros generales editables — 2026-12-09

Se completó en la interfaz React la administración de parámetros de empresa ya expuesta por la API: búsqueda, alta/actualización, baja y consulta por permiso. La configuración de afectaciones tributarias continúa en su editor especializado. Se añadieron comprobaciones E2E para permisos de lectura/escritura y uso autenticado de la API.

Verificación dirigida: 2 pruebas Playwright aprobadas. Suite completa frontend: 8/8 unitarias y 28 E2E aprobadas con 3 integraciones reales omitidas. Preflight integral: 275 pruebas / 3.223 aserciones backend, Pint, Composer, ESLint, build, auditoría del bundle y `git diff --check` aprobados. No se tocaron migraciones, backend, credenciales, ni MariaDB.

Siguiente: cerrar la verificación integral y continuar endurecimiento y cobertura de los flujos frontend restantes.
## Integración real pospuesta por MariaDB no disponible — 2026-12-09

La comprobación de conexión fue de solo lectura y falló con SQLSTATE 2002; tampoco había proceso MariaDB/MySQL local ni escucha en 3306. No se inició XAMPP, no se ejecutaron migraciones ni se alteraron bases. Se mantienen aprobadas las validaciones del preflight local con SQLite y API simulada; las E2E reales requieren que el servicio esté disponible y el esquema de pruebas aislado preexistente, nunca `camdix_erp`.

Siguiente: seguir con desarrollo verificable sin servicios externos y volver a las E2E reales cuando se habilite el entorno local autorizado.
## Paginación y filtros de recursos React — 2026-12-09

Las listas genéricas ahora siguen los metadatos paginados estándar y el formato específico de miembros. Búsqueda y filtros de estado solo aparecen cuando la API los admite; se habilitó la búsqueda de caja/bancos/medios de pago y el filtro `activo` para catálogos y maestros compatibles. Las E2E verifican navegación entre páginas, reinicio al buscar, formato de Usuarios y filtro Activos/Inactivos.

Preflight completo: backend 275/3.223, frontend unitario 8/8, Playwright 31 aprobadas / 3 integraciones reales omitidas, Pint, Composer, ESLint, Vite, auditoría del bundle y Git limpios. MariaDB no está escuchando localmente, por lo que no se realizó E2E real ni se modificaron bases.

Siguiente: revisar filtros de estado y fecha en listados financieros/transaccionales, contrastando cada parámetro con la validación backend. Mantener integración MariaDB pendiente hasta que el servicio y el esquema aislado estén disponibles.
## Actualización — filtros transaccionales de estado — 2026-12-09

La interfaz ahora filtra órdenes de compra y pedidos de venta por estados admitidos por sus validadores backend. Los filtros se conservan por módulo y se verifican con E2E para evitar mezclar `estado` entre pantallas. El preflight pasó con 275 pruebas Laravel / 3.223 aserciones, 8 pruebas frontend, 32 Playwright aprobadas y 3 integraciones reales omitidas; Composer, Pint, ESLint, build, auditoría del bundle y Git también pasaron.

MariaDB local sigue inaccesible y no se inició XAMPP. La siguiente tarea es revisar si las listas financieras/tesorería ya validan filtros de fecha y, si lo hacen, exponerlos y probarlos. Se mantiene pendiente la integración real con MariaDB/InnoDB y el esquema de prueba aislado.

## Actualización — rangos de fechas en listados financieros — 2026-12-09

La interfaz de notas, CxC, CxP, facturas de proveedor y documentos financieros usa filtros de fechas ya aceptados por la API. Las pantallas específicas de sesiones de caja, cobros, pagos y movimientos ya tenían rangos. Las pruebas Playwright comprobaron los nombres de parámetros y la suite integral pasó: PHPUnit 275/3.223, 8 unitarias frontend, 34 E2E y 3 integraciones reales omitidas; Pint, Composer, ESLint, build y auditoría del bundle aprobaron.

La E2E también verifica el rango de vencimiento en CxP. Siguiente: revisar los filtros de fecha de corte y periodo de antigüedad/reportes, sin agregar parámetros que el backend no valide. La validación MariaDB/InnoDB real sigue dependiendo de que el servicio local y una base de pruebas aislada estén disponibles.

## Actualización — contratos de fechas de reportes — 2026-12-09

Se comprobó con E2E que los reportes envían el periodo `desde`/`hasta` y la antigüedad envía la cartera y `fecha_corte` tal como validan las rutas Laravel. Preflight: 275 pruebas backend / 3.223 aserciones, 8 pruebas unitarias frontend, 36 E2E aprobadas y 3 integraciones reales omitidas; Pint, Composer, ESLint, Vite, auditoría de bundle y Git aprobados.

Siguiente: aumentar cobertura E2E simulada de los flujos comerciales y mantener el intento MariaDB pendiente hasta que el servicio local y el esquema de integración aislado estén disponibles. No se ejecutaron migraciones ni escrituras.

### Actualización de avance — 2026-12-09

- Facturas de proveedor: paginación de servidor (25 por página), filtros de estado y fechas conforme a la API, controles accesibles y búsqueda local identificada como limitada a la página actual.
- Verificación integral: PHPUnit 275/3.223, frontend unitario 8/8, Playwright 37 aprobadas y 3 integraciones reales omitidas; Pint, Composer, ESLint, build, bundle y `git diff --check` aprobados.
- La integración Laravel/MariaDB y la concurrencia InnoDB continúan pendientes porque MariaDB local no está disponible. No iniciar XAMPP ni ejecutar migraciones como alternativa.
- Estimación del producto: ERP 65%; MVP comercial 93%. Próximo trabajo: cobertura E2E simulada y revisión de UX/contratos en flujos existentes; reanudar integración real cuando esté disponible el servicio y un esquema de pruebas aislado ya autorizado.
### Actualización de avance — devoluciones y notas de crédito — 2026-12-09

- Se completó cobertura simulada del circuito de devolución parcial, emisión de nota de crédito y reversiones. La interfaz ahora bloquea y explica la reversión de la devolución mientras exista una nota de crédito vigente; al revertir la nota permite continuar.
- Preflight integral aprobado: PHPUnit 275/3.223, frontend unitario 8/8, Playwright 38 aprobadas y 3 integraciones reales omitidas; Pint, Composer, ESLint, build, auditoría de bundle y diff limpio.
- La validación es funcional de UI contra API simulada; no sustituye la ejecución real en Laravel/MariaDB. No hubo migraciones ni escrituras a bases.
- Estimación: ERP 65%; MVP comercial 93%. Próxima tarea: continuar cobertura de permisos y flujos de la interfaz; reanudar E2E Laravel/MariaDB cuando esté disponible el servicio y la base de pruebas aislada existente.
### Actualización de avance — control de acceso visual en devoluciones — 2026-12-09

- La interfaz requiere permiso de lectura del historial además del permiso de registro antes de ofrecer acciones de devolución; se verificó que no consulta el endpoint si falta la lectura.
- Preflight: PHPUnit 275/3.223, unitarias frontend 8/8, Playwright 39 aprobadas y 3 integraciones reales omitidas. Pint, Composer, ESLint, build Vite, auditoría de bundle y diff pasaron.
- MariaDB real continúa pendiente por indisponibilidad local; no se ejecutaron migraciones ni escrituras. Avance estimado permanece en ERP 65% / MVP 93%.
- Próximo: continuar revisión de permisos y contratos API de pantallas existentes, y reanudar integración en esquema aislado preexistente al habilitar MariaDB.
### Tarea en curso — estados de error de indicadores del dashboard — 2026-12-09

- Se implementó estado explícito de error y reintento de indicadores. El frontend no representa una consulta fallida como cero.
- La E2E dirigida ya pasa; falta correr el preflight integral y registrar sus resultados definitivos.
### Verificación final — indicadores del dashboard — 2026-12-09

- El estado de fallo y reintento de los indicadores está implementado y cubierto por E2E determinista, incluido el entorno React StrictMode.
- Preflight aprobado: PHPUnit 275/3.223, unitarias frontend 8/8, Playwright 40 aprobadas y 3 integraciones reales omitidas; Pint, Composer, ESLint, Vite, auditoría del bundle y Git aprobados.
- Integración MariaDB/InnoDB pendiente: servicio local no disponible. No se ejecutaron migraciones ni se cambiaron bases.
- Siguiente tarea: continuar endurecimiento y cobertura de UI/API; revisar integración real cuando esté disponible un esquema de pruebas aislado existente.
## Consistencia de filtros de reportes — 2026-12-09

La pantalla de reportes ahora descarta cifras antiguas durante la carga de otro periodo, no muestra cifras anteriores si falla una solicitud y evita que respuestas atrasadas reemplacen el resultado del periodo actual. E2E y preflight integral aprobados: backend 275/3.223, frontend 8/8, Playwright 41 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, Composer, ESLint, Vite, auditoria de bundle y `git diff --check` pasaron. No hubo migraciones ni cambios de datos. Siguiente: revisar de forma sistematica filtros, permisos y fallos de solicitudes de las pantallas restantes; MariaDB/InnoDB real sigue pendiente por indisponibilidad local.

### Estado de dependencias y dashboard - 2026-12-09

El indicador "Catalogo activo" filtra `activo=1` y su prueba E2E compara el conteo activo con el total que incluye inactivos. El preflight integral paso: PHPUnit 286/3.450, frontend unitario 11/11, Playwright 59 aprobadas y 3 integraciones optativas omitidas, Pint, ESLint, build, auditoria de bundle y `git diff --check`.

La auditoria de lockfiles en linea tambien aprobo con codigo 0: sin avisos de Composer y cero vulnerabilidades NPM. No se instalaron o actualizaron dependencias. Repetir antes de un release porque el resultado depende de avisos que cambian con el tiempo. Estimaciones: ERP 65%, MVP 93%. Siguiente: continuar verificando que filtros, permisos, errores parciales y etiquetas del dashboard/reportes coincidan; la revision con lector de pantalla y politica comercial SaaS siguen pendientes.

### Cambio de contexto en indicadores - 2026-12-09

Se agrego una prueba E2E que cambia entre dos empresas con permisos equivalentes y verifica que el indicador del catalogo activo se recargue para la nueva empresa con el mismo PAT. E2E dirigida 1/1; verificacion integral: PHPUnit 286/3.450, frontend unitario 11/11 y Playwright 60 pasaron / 3 integraciones MariaDB se omitieron deliberadamente. Pint, Composer, ESLint, build, auditoria de bundle y Git aprobaron. No se aplicaron migraciones ni hubo operaciones MariaDB. ERP 65%, MVP 93%. Continuar con los indicadores restantes y respuestas ante errores parciales; accesibilidad manual y reglas de suscripcion requieren futura intervencion.

La E2E adicional demora una solicitud de indicadores de A, cambia a B y completa la respuesta antigua despues del cambio; confirma que los datos del dashboard siguen correspondiendo a B. Preflight final: PHPUnit 286/3.450, frontend 11/11, Playwright 61 aprobadas / 3 integraciones reales omitidas, Pint, Composer, ESLint, build, bundle y Git aprobados. No hubo escrituras MariaDB ni migraciones. ERP 65%, MVP 93%. Siguiente: continuar validando indicadores de dashboard y estados de error, conservando las dependencias humanas/comerciales como pendientes.
## Solicitudes de recursos fuera de orden — 2026-12-09

`ResourcePage` descarta respuestas atrasadas de solicitudes previas y limpia las filas al iniciar la consulta con filtros nuevos. Prueba E2E con solicitudes retrasadas aprobada. Preflight integral: PHPUnit 275/3.223, frontend 8/8, Playwright 42 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, Composer, ESLint, build Vite, auditoria del bundle y diff pasaron. La siguiente tarea es seguir revisando estados de error y autorizaciones de pantallas restantes. La integracion MariaDB/InnoDB sigue pendiente de servicio local disponible y esquema de pruebas aislado preexistente.
## Listado de facturas de proveedor fuera de orden — 2026-12-09

La pantalla de facturas proveedor ahora descarta respuestas tardias al cambiar estado, fechas o pagina y limpia el listado mientras carga. E2E de carrera y verificacion integral aprobadas: PHPUnit 275/3.223, frontend 8/8, Playwright 43 aprobadas / 3 integraciones MariaDB omitidas, Pint, Composer, ESLint, Vite, auditoria del bundle y Git limpios. Sin migraciones ni cambios de datos. Siguiente: revisar controles de filtros y estados en flujos financieros restantes; la verificacion de MariaDB real requiere el servicio local y un esquema de prueba aislado disponible.
## Fecha de corte en antiguedad de saldos — 2026-12-09

La pantalla no conserva cifras del corte anterior al consultar otra cartera o fecha; ignora respuestas atrasadas y muestra error sin datos obsoletos. E2E dirigida y preflight integral aprobados: PHPUnit 275/3.223, unitarias 8/8, Playwright 44 aprobadas con 3 integraciones MariaDB omitidas, Pint, Composer, ESLint, build Vite, auditoria de bundle y Git. MariaDB local no escucha en 3306 y `migrate:status` no conecta; no se aplicaron migraciones. Siguiente: continuar controles de acceso y estados de las pantallas financieras; retomar integración real al disponer de MariaDB y un esquema de pruebas aislado.

## Exportación de antigüedad de saldos — 2026-12-09

Se agregó `GET /api/reportes/antiguedad-saldos/exportar`, con streaming completo por cartera y fecha de corte, aislamiento por contexto empresarial y permisos `reportes.exportar` más lectura CxC/CxP. El CSV neutraliza el nombre del tercero para evitar inyección de fórmulas; la pantalla muestra el botón solo con los permisos requeridos. Pruebas cubren ambas carteras, datos de otra empresa, permisos y filtro `empresa_id`. Verificación integral: PHPUnit 276/3.268, frontend unitario 8/8, Playwright 46 aprobadas / 3 integraciones reales omitidas, Pint, Composer, ESLint, build, auditoría del bundle y `git diff --check` aprobados. Sin migraciones ni escrituras de datos. La integración MariaDB sigue pendiente por servicio local no disponible. Estimaciones: ERP 65%, MVP 93%. Próximo: seguir la revisión de autorización y estados de carga/fallo de tesorería.

## Cobros: filtros con respuestas fuera de orden — 2026-12-09

`OperacionesFinancierasPage` asigna una secuencia a cada consulta del historial y solo la petición vigente puede actualizar filas, errores o carga. La prueba E2E reproduce una respuesta antigua demorada y una posterior inmediata. Preflight: PHPUnit 276/3.268, frontend unitario 8/8, Playwright 47 aprobadas / 3 integraciones reales omitidas; Pint, Composer, ESLint, Vite, auditoría del bundle y `git diff --check` aprobados. No hubo migraciones ni escrituras. MariaDB local no disponible para integración; siguen pendientes Laravel/MariaDB e InnoDB en esquema de prueba aislado. ERP 65%, MVP 93%. Siguiente: revisar listas de sesiones de caja y movimientos de tesorería.

## Sesiones y movimientos: filtros con respuestas fuera de orden — 2026-12-09

`SesionesCajaPage` y `MovimientosTesoreriaPage` aplican secuenciación de solicitudes y descartan respuestas tardías, igual que la lista de cobros. E2E verifica carreras en las tres listas. Preflight final: PHPUnit 276/3.268, frontend unitario 8/8, Playwright 49 aprobadas / 3 integraciones Laravel/MariaDB omitidas; Pint, Composer, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados. Sin migraciones ni cambios de datos. Pendiente la validación con MariaDB/InnoDB y base aislada disponible. ERP 65%, MVP 93%. Siguiente: revisar autorización, errores y estados pendientes de otras pantallas financieras; después, ampliar la integración real cuando el servicio local esté disponible.

## Conciliación bancaria: respuestas asíncronas fuera de orden — 2026-12-09

Se secuenciaron por separado la lista de extractos, las cuentas disponibles, el detalle seleccionado y sus candidatos. Las solicitudes quedan invalidadas al cambiar extracto o desmontar la página. Tres E2E comprueban la lista inicial retrasada frente a un extracto recién registrado, la selección de un segundo detalle y candidatos de una línea anterior que responden después. Preflight: PHPUnit 276/3.268, frontend unitario 8/8, Playwright 52 aprobadas / 3 integraciones Laravel/MariaDB omitidas, Composer, Pint, ESLint, Vite, auditoría del bundle y `git diff --check` aprobados. No hubo cambios de esquema o datos. ERP 65%, MVP 93%. Próximo: continuar verificando contratos, permisos y errores de interfaz; la integración MariaDB requiere que el servicio y esquema aislado existente estén disponibles.

## Exportaciones CSV: neutralización de fórmulas — 2026-12-09

Las exportaciones de ventas, compras y antigüedad neutralizan campos de texto que podrían iniciar una fórmula después de controles, espacios Unicode o caracteres de ancho completo. Las pruebas dirigidas y la suite completa aprobaron: PHPUnit 276/3.271; Pint y `git diff --check` aprobados. La verificación de base fue con SQLite; MariaDB/InnoDB queda pendiente de servicio y esquema de prueba aislado disponibles. Sin migraciones ni escrituras de datos. ERP 65%, MVP 93%. Siguiente: auditoría continua de permisos y estados de las pantallas financieras restantes.

## Acceso a antigüedad de saldos por cartera — 2026-12-09

Se alineó la navegación y el selector de cartera con los permisos efectivos: solo se consulta CxC o CxP si el usuario posee lectura para ese módulo. Playwright completa: 53 aprobadas y 3 integraciones Laravel/MariaDB omitidas; frontend unitario 8/8; ESLint, build y `git diff --check` aprobados. PHPUnit 276/3.271 en la última suite backend. Sin migraciones ni cambios de datos. Próximo: auditoría continua de estados y contratos de pantallas financieras; integración InnoDB requiere servicio y esquema aislado disponibles.

## Expiración de sesión durante exportación CSV — 2026-12-09

Las descargas CSV usan `apiBlob`, de modo que HTTP 401 limpia el PAT empresarial y dispara el aviso de sesión vencida como las demás solicitudes API. Las pruebas frontend pasan: 10 unitarias, 54 Playwright aprobadas y 3 integraciones reales omitidas; ESLint y build Vite aprobados. Backend no cambió; MariaDB/InnoDB permanece pendiente por indisponibilidad del servicio. Siguiente: auditoría de contratos y permisos financieros restantes.

## Preflight y auditoría de dependencias — 2026-12-09

Preflight reproducible aprobado: PHPUnit 276/3.271, frontend unitario 10/10, E2E 54 aprobadas y 3 integraciones reales omitidas, Pint, Composer validate/requisitos, ESLint, build, auditoría del bundle y Git. Auditoría en línea de lockfiles: sin avisos Composer ni vulnerabilidades NPM; no cambió dependencias. Las guías README/operación coinciden con composer, scripts y prácticas de migración; no requieren ajuste. La prueba con MariaDB/InnoDB continúa pendiente. Siguiente: revisión financiera y preparar decisiones de negocio antes de definir planes/límites de suscripción.

Revalidado: `127.0.0.1:3306` no acepta conexión y no se detectó un servicio local MySQL/MariaDB activo por nombre. No iniciar XAMPP ni aplicar migraciones hasta que el responsable habilite el servicio y exista respaldo comprobado.

## Privacidad de transferencias en el libro - 2026-12-09

El libro de tesoreria ahora conserva las filas autorizadas de caja/banco y suprime los objetos bilaterales de transferencias mixtas cuando el usuario no puede leer ambos lados. La suite PHPUnit completa quedo en 276 pruebas / 3.286 aserciones; Pint y `git diff --check` pasaron. Sin migraciones ni escrituras. ERP 65%, MVP 93%. Siguiente: continuar la revision de permisos y respuestas de pantallas financieras y volver a la integracion MariaDB solo con el servicio disponible y un esquema de pruebas aislado existente.

## Preflight integral y sincronizacion de pruebas E2E - 2026-12-09

La prueba de edicion de parametros esperaba una etiqueta visible antes de que terminara el PUT, permitiendo que un estado de formulario coincidiera antes de persistir la respuesta. Ahora espera el response exacto y verifica la celda; ocho ejecuciones concurrentes pasaron. Preflight integral aprobado: PHP 8.3.37, Composer, Pint, PHPUnit 276/3.286, frontend unitario 10/10, Playwright 54 aprobadas / 3 integraciones reales omitidas, ESLint, build Vite, bundle y Git. Las integraciones MariaDB se omitieron porque 127.0.0.1:3306 no esta disponible; no hubo migraciones ni escrituras de datos. ERP 65%, MVP 93%. Siguiente: seguir auditando permisos/respuestas de pantallas financieras; pruebas InnoDB requieren servicio activo y esquema aislado existente.

## Autorizacion de saldos tesoreria - 2026-12-09

Se cubrio por prueba que `GET /api/tesoreria/saldos` oculte por separado cajas y cuentas bancarias segun `caja.ver` y `bancos.ver`. La prueba tambien valida que el libro no devuelva el objeto bilateral de una transferencia caja-banco si falta acceso a uno de los lados. PHPUnit completo: 276/3.292; Pint aprobado. Suite frontend y E2E integral ya aprobadas en el preflight inmediatamente anterior: 10 pruebas unitarias, 54 E2E, 3 integraciones reales omitidas por MariaDB no disponible. Sin migraciones ni escrituras. ERP 65%, MVP 93%. Siguiente: continuar revision de autorizacion y filtrado por permisos en tesoreria.

## Privacidad de origen en liquidaciones - 2026-12-09

Alcance completado: CxC/CxP no exponen referencias de caja/banco a lectores que carezcan del permiso del origen, incluidas las relaciones de pagos/cobros dentro de cuotas y aplicaciones. Se implemento filtrado recursivo y autorizacion de filtros por origen; PHPUnit completo 276/3.335, pruebas dirigidas 2/95, Pint aprobado y auditoria de bundle aprobada. MariaDB/InnoDB sigue pendiente por indisponibilidad local. Siguiente: continuar auditoria de permisos API/UI financieros.

## Estado derivado de conciliacion bancaria - 2026-12-09

El estado vigente de cada linea se calcula desde eventos inmutables cargados por `id`; las pruebas API ahora verifican conciliar, desconciliar y volver a conciliar desde el detalle del extracto. PHPUnit completo: 276/3.344; prueba dirigida: 1/39; Pint aprobado. No se modifico el esquema ni se escribio en MariaDB. La concurrencia sigue pendiente hasta disponer de MariaDB y un esquema aislado existente.

## Redaccion en respuestas de escritura financiera - 2026-12-09

Los endpoints de registro de cobro/pago y reversion filtran identificadores de caja/banco si el usuario tiene permiso operativo pero carece de lectura del origen. Prueba Feature dirigida: 1/21; suite completa: 277/3.365; Pint aprobado. Sin migraciones ni escrituras MariaDB.

## Estado de interfaz financiera - 2026-12-09

La interfaz indica de forma neutra cuando el origen de cobros o pagos esta restringido por permisos, sin exponer si corresponde a caja o banco. E2E completa: 55 aprobadas y 3 integraciones Laravel/MariaDB omitidas por indisponibilidad de la base local. Frontend unitario 10/10; ESLint, build y auditoria del bundle aprobados. Proximo: seguir revisando autorizacion y estados de error financieros; las pruebas InnoDB esperan un servicio activo y un esquema aislado preexistente.


## Integridad financiera y seguridad del portal SaaS - 2026-12-09

Una reversion de cobro ya comprueba saldo disponible en caja o banco para evitar negativos; las claves de aplicaciones no se pueden reutilizar para otro cobro/pago. El portal verifica que el operador siga activo en cada solicitud y la UI limita los filtros de origen segun permisos; el historial permite filtrar auditorias por empresa, accion y fechas, conservando filtros al paginar. PHPUnit 286/3.450; Playwright 56 aprobadas y 3 integraciones reales omitidas; frontend unitario 10/10; Pint, ESLint, build y bundle aprobados. MariaDB no disponible, sin migraciones ni datos modificados. ERP 65%, MVP 93%. Proximo: continuar verificaciones financieras no dependientes de la base local. Planes y suscripciones esperan decisiones de precios, limites, trial, renovacion y politica de mora.

## Verificacion InnoDB del ultimo administrador - 2026-12-09

La proteccion del ultimo administrador se verifico con dos procesos PHP 8.3.37 y conexiones MariaDB/InnoDB independientes en el esquema aislado existente `camdix_erp_concurrency_test_20261207_102010`. De dos retiradas concurrentes, una confirmo y la otra se revirtio; permanecio una asignacion administrativa activa. Se verificaron 87 tablas InnoDB, 42 migraciones aplicadas y el respaldo aislado por SHA-256 antes de la prueba. Los fixtures de prueba se conservan; la base `camdix_erp` no se uso y no se aplicaron migraciones.

Siguiente: continuar pruebas de integridad concurrente solo para flujos con scripts independientes disponibles, revisar errores/estados de interfaz financiera y avanzar reportes/dashboard sobre datos existentes. No construir planes/suscripciones facturables hasta recibir reglas de precios, limites, periodos, renovacion y mora; las tareas independientes siguen.
## Verificacion concurrente integral con MariaDB/InnoDB - 2026-12-09

Los nueve scripts de concurrencia existentes se ejecutaron con MariaDB 10.4.32, PHP 8.3.37 y conexiones independientes en el esquema aislado preexistente `camdix_erp_concurrency_test_20261207_102010`: ultimo administrador, egresos, transferencias PEN/USD, liquidaciones CxC/CxP, conciliacion, salidas de inventario, aplicacion, emision y reversion de notas de credito. En cada competencia se confirmo una sola operacion cuando el caso era mutuamente excluyente, con rollback o HTTP 409/422 para la otra; los saldos y cantidades finales fueron consistentes. El detalle se registra en `PROGRESO.md`.

Se verificaron previamente las 87 tablas InnoDB, las 42 migraciones aplicadas y el SHA-256 del respaldo aislado. Los fixtures se retuvieron. No se uso `camdix_erp` ni se aplicaron migraciones. La evidencia completa los casos de concurrencia actualmente modelados; faltan pruebas de carga general y cualquier nuevo flujo que se agregue.
## E2E real de onboarding, flujos comerciales y transferencia FX - 2026-12-09

Se ejecutaron con exito `laravel-integration.spec.js` y `laravel-treasury-fx.spec.js` con API Laravel, UI y MariaDB 10.4.32 reales, usando PHP 8.3.37 y el esquema aislado existente. Se recorrieron registro/empresa, compras, ventas, CxC/CxP, tesoreria, conciliacion y transferencia PEN/USD con reversion. Los datos de prueba se conservaron en el esquema aislado; el servidor temporal se cerro y no se aplicaron migraciones.

La integracion real del portal SaaS queda pendiente de un operador y una empresa de prueba provisionados/autorizados mediante variables de proceso. No obtener credenciales de `.env`; las pruebas mock siguen siendo la cobertura disponible para ese flujo.
## Integraciones E2E reales completas - 2026-12-09

Las tres pruebas Playwright opt-in con Laravel/MariaDB reales aprobaron en el esquema aislado: recorrido de onboarding, compras/ventas/CxC/CxP/tesoreria/conciliacion; transferencia PEN/USD con reversion; y portal de administracion de plataforma. Para el portal se creo un operador temporal de contraseña aleatoria no mostrada, se desactivo al finalizar; la empresa fixture quedo suspendida con su auditoria de prueba. Ninguna fixture se borro, no se modifico `.env` y no se aplicaron migraciones. El operador temporal no puede autenticarse por estar inactivo.
## Errores asincronos anunciados en dialogos - 2026-12-09

Se corrigieron los avisos de fallo sin semantica de alerta en los dialogos de detalles, devoluciones, reversiones y administracion de roles/membresias. Los errores ahora se anuncian con `role="alert"`, `aria-live="assertive"` y `aria-atomic="true"`. E2E nueva y regresion de foco de dialogos: 2/2; Playwright completa: 57 aprobadas y 3 integraciones optativas omitidas; unitarias frontend 10/10, ESLint, build, bundle audit y Git aprobados. No hubo cambios backend ni de base de datos. Mantener pendiente la revision manual con lector de pantalla y no declarar conformidad WCAG integral.
## Respuestas 401 y reemplazo de PAT - 2026-12-09

El cliente debe asociar cada respuesta 401 con el token enviado por esa solicitud. Solo elimina el PAT si sigue siendo el token vigente de su propia sesion; las respuestas tardias no deben invalidar un PAT reemplazante. Se cubren independientemente las sesiones empresarial y de plataforma. Pruebas unitarias: 11/11; preflight integral: PHPUnit 286/3.450, Playwright 57 aprobadas / 3 integraciones optativas omitidas, Pint, lint, build, auditoria de bundle y Git aprobados. Pendiente: revision manual con lector de pantalla. ERP 65%; MVP 93%.
## Degradacion controlada de reportes - 2026-12-09

Las consultas de resumen, ventas y compras son independientes: conservar datos disponibles, explicar por seccion los errores y permitir reintento. No representar una consulta fallida como cero o vacio. La moneda base debe provenir del resumen o de la empresa activa. Regresiones E2E: 4/4; suite completa: PHPUnit 286/3.450, frontend 11/11, Playwright 59 aprobadas / 3 integraciones optativas omitidas; Pint, Composer, ESLint, build, auditoria de bundle y Git aprobados. ERP 65%; MVP 93%.
## Indicador de catalogo activo - 2026-12-09

El dashboard consulta `/productos?activo=1&por_pagina=1` para que "Catalogo activo" excluya registros inactivos. E2E valida el parametro y el conteo mostrado frente a 23 activos y 26 totales. Preflight: PHPUnit 286/3.450, frontend 11/11, Playwright 59 aprobadas / 3 integraciones optativas omitidas; Pint, Composer, ESLint, build, bundle y Git aprobados. ERP 65%; MVP 93%.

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

GET de existencias, kardex, resumen y ventas rechazan `empresa_id` del cliente y conservan consultas tenant-scoped, permisos y respuestas 401/403/404/409 esperadas. Verificacion local completa: PHPUnit 287/3.525; frontend 11/11; Playwright 63 aprobadas y 3 integraciones reales omitidas; Pint, Composer, lint, build, bundle y Git aprobados. Sin migraciones ni escrituras MariaDB. Siguiente: revisar accesibilidad de formularios/tablas y preparar una comprobacion manual con lector de pantalla cuando haya un entorno de usuario disponible.

## Acceso por teclado al contenido del portal SaaS - 2026-12-09

El portal de plataforma incluye enlace de salto y destino enfocable; la E2E verifica foco y activacion por teclado. Preflight: PHPUnit 287/3.525, frontend 11/11, Playwright 63 aprobadas / 3 integraciones optativas omitidas; Pint, Composer, ESLint, build, bundle y Git aprobados. Revision manual de lector de pantalla sigue pendiente.

## Nombres de tablas para tecnologias de asistencia - 2026-12-09

Reportes de inventario, ventas, servicios, compras y antiguedad financiera ya exponen captions ocultos como nombre de tabla. Las E2E localizan tablas relevantes por rol y nombre; preflight aprobado con PHPUnit 287/3.525, frontend 11/11 y Playwright 63/3 omitidas, ademas de Pint, lint, build, bundle y Git. La comprobacion manual con lector de pantalla aun falta.

## Nombres contextuales de acciones repetidas - 2026-12-09

Facturas de proveedor exponen un nombre accesible de tabla y acciones que identifican el comprobante. Preflight aprobado: PHPUnit 287/3.525, frontend 11/11, Playwright 63 aprobadas / 3 integraciones reales optativas omitidas, Pint, Composer, lint, build, bundle y Git. Continuar la revisión de acciones por fila en compras, ventas y tesorería; la revisión manual con lector de pantalla sigue pendiente.

## Acciones de compras y ventas con objetivo identificado - 2026-12-09

Las acciones repetidas de órdenes de compra, pedidos de venta y cotizaciones anuncian su tipo y número. E2E dirigida 3/3; suite completa: PHPUnit 287/3.525, frontend 11/11 y Playwright 63 aprobadas / 3 integraciones Laravel-MariaDB optativas omitidas. Pint, Composer, ESLint, build, bundle y Git aprobados; no se escribieron datos MariaDB. Próximo: revisar nombres de acciones repetidas de tesorería y mantener pendiente la inspección manual con lector de pantalla.

## Acciones de tesorería con contexto - 2026-12-09

Sesiones, cobros/pagos, movimientos manuales, transferencias y conciliación anuncian la entidad que se va a revisar, conciliar o revertir. E2E dirigidas 5/5; ESLint, build y `git diff --check` aprobados después de estos cambios. La última ejecución integral previa registró PHPUnit 287/3.525 y Playwright 63 aprobadas / 3 integraciones reales optativas omitidas. Próximo: continuar revisión de accesibilidad de formularios e instrucciones de instalación y operación; prueba manual con lector de pantalla pendiente.

## Revision responsive de formularios - 2026-12-09

Los formularios de compra y venta tienen una E2E a 375x812 que comprueba limites del dialogo y desbordamiento horizontal. La verificacion integral quedo aprobada: backend 287/3.525, frontend unitario 11/11 y Playwright 64 aprobadas / 3 integraciones MariaDB optativas omitidas; Pint, Composer, ESLint, build, bundle y Git aprobados. Continua la inspeccion responsive de los formularios restantes. La revision con lector de pantalla requiere un usuario humano y sigue pendiente.
## Formularios de tesoreria en viewport movil - 2026-12-09

Se amplio la E2E a 375x812 para caja, cuenta bancaria, pago, apertura de caja, transferencia y registro de extracto. El test valida que el contenedor no salga del viewport, que el documento no tenga desbordamiento horizontal y que las acciones finales sean accesibles tras desplazarse; no envia operaciones. Resultado: prueba dirigida 1/1, suite frontend 11/11 y Playwright 65 aprobadas / 3 integraciones reales optativas omitidas, ESLint y build aprobados. No se ejecutaron migraciones ni operaciones MariaDB.

Siguiente: auditar los pasos de instalacion/operacion documentados frente a los scripts reales y corregir discrepancias reproducibles. Mantener pendiente la revision humana con lector de pantalla y no definir politica de reembolso o suscripcion sin decisiones de negocio.
## Auditoria de documentacion operativa - 2026-12-09

Se contrastaron los comandos y alcances de README, OPERACION_DESPLIEGUE.md, manifiestos, Vite, CI y scripts locales. No se hallaron discrepancias: el PHP oficial, proxy, scripts de pruebas/build, desactivacion de E2E MariaDB en preflight y riesgo de `composer run setup` estan descritos correctamente. La revision es local; no demuestra un run remoto de CI ni valida un entorno de produccion.

Siguiente: completar pruebas responsive de reportes. El flujo de reembolso de saldos a favor depende de la decision de negocio solicitada por separado.
## Reportes en viewport movil - 2026-12-09

Se agrego una E2E que recorre los reportes a 375px, verifica las tablas largas dentro de su contenedor horizontal y confirma que la pagina no se desborda. Cierre frontend: unitarias 11/11, Playwright 66 aprobadas / 3 integraciones reales optativas omitidas, ESLint y build aprobados. Las guias de instalacion/operacion coinciden con los scripts y configuracion actuales.

Siguiente: extender la revision responsive a inventario, terceros y usuarios. Reembolsos de saldos a favor esperan decision funcional; lector de pantalla requiere revision humana. No afirmar que el MVP esta listo para produccion mientras sigan pendientes esas decisiones y controles.
## Reflow movil de usuarios, terceros e inventario - 2026-12-09

La E2E a 375x812 cubre Usuarios, Clientes y proveedores, Existencias y Kardex, conservando paneles dentro del viewport y desplazamiento propio de tablas. Cierre de esta ronda: Playwright 67 aprobadas / 3 integraciones reales optativas omitidas; unitarias frontend 11/11 y ESLint aprobados. No hubo cambios de aplicacion backend ni operaciones de MariaDB; el build Vite ya habia pasado en esta etapa.

Siguiente: probar catalogos y documentos comerciales restantes en viewport estrecho. El tratamiento de reembolsos de saldos a favor espera la politica funcional pedida al usuario; la revision manual con lector de pantalla sigue requiriendo intervencion humana.
## Formularios de catalogos y documentos en viewport movil - 2026-12-09

Las pruebas responsive ahora recorren alta de categorias, unidades, productos, almacenes, facturas de proveedor y cotizaciones a 375x812. Verifican el limite del viewport, scroll hasta las acciones finales y ausencia de overflow horizontal. Playwright completa: 69 aprobadas / 3 integraciones optativas omitidas; ESLint aprobado. Sin cambios backend o de esquema.

Siguiente: extender la comprobacion a las listas de compras/ventas y documentos de cliente. La politica de reembolso de saldos a favor esta pendiente de respuesta; no activar salida/entrada de dinero sin esa regla.
## Listas comerciales y financieras en viewport movil - 2026-12-09

Se agrego una E2E a 375px que recorre compras, ventas, facturas de proveedor, documentos financieros de venta, CxC/CxP y notas de venta con filas visibles. Verifica filtros de estado, tablas dentro del ancho y ausencia de desbordamiento horizontal de la pagina. Resultado: prueba dirigida 1/1, Playwright 70 aprobadas / 3 integraciones optativas omitidas, ESLint aprobado.

Siguiente: verificar cobros, pagos y movimientos manuales en viewport estrecho. Reembolsos siguen pendientes de politica comercial; no cambiar saldos o fondos sin esa regla. El MVP requiere aun revision humana de accesibilidad y preparacion operativa.

## Pagos y movimientos manuales en viewport movil - 2026-12-09

Una E2E a 375x812 comprueba la lista de pagos y los dialogos de ingreso/egreso manual, incluyendo scroll a las acciones y ausencia de desbordamiento horizontal. La prueba dirigida paso 1/1; Playwright completo aprobo 71 y omitio las 3 integraciones MariaDB optativas; ESLint paso. Las pruebas no enviaron movimientos ni escribieron en MariaDB.

Siguiente: revisar la adaptacion movil de configuracion y administracion de roles. La politica para reembolsar saldos a favor sigue pendiente; no implementar reembolsos sin esa decision. Mantener pendiente la prueba manual con lector de pantalla.

## Roles y configuracion en viewport movil - 2026-12-09

La prueba Playwright a 375x812 verifica el detalle y permisos de un rol y el formulario de parametros de empresa, incluyendo el acceso a acciones finales, la ausencia de overflow y el filtrado visual de permisos de plataforma. Prueba dirigida 1/1; suite frontend 11/11 y Playwright 72 aprobadas / 3 integraciones reales optativas omitidas; ESLint aprobado. Sin escrituras MariaDB.

Siguiente: completar la comprobacion responsive de pantallas operativas restantes y controles del preflight. Mantener los reembolsos en espera de politica de negocio y la revision manual con lector de pantalla como tarea humana.

## Preflight integral y migraciones locales - 2026-12-09

El preflight `scripts/verificar-calidad.ps1` paso con PHP 8.3.37: Composer, Pint, PHPUnit 287/3.525, frontend 11/11, Playwright 72 aprobadas/3 integraciones optativas omitidas, ESLint, build, auditoria del bundle y checks Git. `artisan migrate:status` reporto 36 migraciones ejecutadas; no hay pendientes y no se aplicaron cambios de esquema. Las E2E reales requieren el esquema aislado autorizado y permanecen desactivadas.

Siguiente: avanzar la validacion funcional de los flujos de reportes y finanzas sin tocar datos persistentes, y preparar la ejecucion optativa MariaDB solo cuando se confirme que ya existe un esquema aislado. Reembolsos de saldos a favor y revision de lector de pantalla siguen pendientes.

## Actualización — endurecimiento del ensayo del último administrador — 2026-12-09

Se reforzó el script existente `backend/tests/Support/mariadb_concurrencia_ultimo_admin.php`: requiere `--run`, PHP 8.3.37, `APP_ENV=local`, MariaDB 10.4.32, esquema aislado existente con prefijo autorizado y tablas InnoDB. Dos procesos usan conexiones independientes; el coordinador espera una evidencia en `information_schema.INNODB_LOCK_WAITS` antes de liberar las operaciones. El ensayo conserva sus fixtures y solo borra marcadores de su directorio temporal.

Esta revisión se validó estáticamente y con el modo de seguridad sin argumentos; el ensayo MariaDB actualizado no se ejecutó porque no hay autorización para seleccionar/crear un esquema aislado. No se modificaron migraciones ni datos. La suite SQLite no se considera evidencia de concurrencia.

Siguiente: seguir verificando vistas y reportes de finanzas con datos simulados; ejecutar el ensayo optativo solo cuando exista un esquema aislado autorizado. Los reembolsos de saldos a favor siguen en espera de la regla de negocio, y queda la revisión humana de accesibilidad.

## Actualización — nombres accesibles de acciones en usuarios y CRUD — 2026-12-09

Las acciones repetidas para miembros anuncian el nombre del usuario; retirar un rol identifica el rol y la persona. El CRUD compartido da nombres contextuales para editar/eliminar, ver permisos de roles y abrir notas de venta. E2E dirigida 1/1, Playwright 73 aprobadas/3 integraciones reales omitidas, frontend 11/11 unitarias, ESLint y build Vite aprobados. No se ejecutaron operaciones reales ni se modificó el backend.

Siguiente: continuar la auditoría de acciones repetidas de tesorería e informes. Una revisión con lector de pantalla aún requiere intervención humana; los reembolsos siguen sujetos a política de negocio.

## Actualización — acciones accesibles de saldos a favor y aplicaciones — 2026-12-09

En las tarjetas de saldo a favor, la acción identifica el número de nota; al retirar una aplicación se anuncian nota, documento y cuota. En formularios de cobro/pago y aplicación de saldo disponible, el retiro identifica documento y cuota. E2E dirigida y flujo completo de crédito simulado pasaron; Playwright completa 73/3 optativas, unitarias 11/11, ESLint y build Vite aprobados. Sin llamadas de API real, escrituras MariaDB ni cambios de esquema.

Siguiente: continuar la auditoría automatizable de nombres accesibles en reportes y documentos. Mantener pendiente la revisión humana con lector y no habilitar reembolsos hasta definir su política.

## Actualización — tabla y acción de documentos comerciales accesibles — 2026-12-09

La lista de documentos financieros comerciales de venta tiene caption accesible y el botón «Detalle» nombra el número del documento. La E2E valida tabla, acción y consulta de preparación electrónica sin emisión fiscal. Suite Playwright final: 73 aprobadas / 3 integraciones reales optativas omitidas; unitarias frontend 11/11, ESLint y build aprobados. Sin escrituras MariaDB ni cambios backend.

Siguiente: seguir auditando tablas y acciones de reportes/documentos; la revisión con lector de pantalla y la política para reembolsos requieren intervención humana.
## Seguimiento 2026-12-10

- Completada la revisión accesible de acciones en parámetros generales y series de documentos: captions en tablas y nombres contextuales para editar, eliminar, activar, desactivar, establecer serie predeterminada y guardar longitud.
- Verificación: frontend 11/11 unitarias, 74 E2E aprobadas y 3 integraciones reales optativas omitidas; ESLint y build Vite aprobados. Sin cambios de backend/esquema ni escrituras MariaDB.
- Avance estimado: ERP 65%; MVP comercial 93%. Próximo: cerrar la comprobación accesible de pantallas restantes y revisar el preflight del MVP.
- Pendientes externos: decisión de negocio para reembolsar saldos a favor, revisión manual con lector de pantalla y autorización/esquema aislado existente para concurrencia real en MariaDB.

## Preflight reproducible y auditoría de dependencias - 2026-12-10

- Ejecución integral aprobada con PHP 8.3.37: Composer, Pint, PHPUnit 287/3,525 (SQLite), frontend 11/11 unitarias, Playwright 74/3 integraciones optativas omitidas, ESLint, build Vite, bundle y Git.
- Composer audit y NPM audit reportaron cero avisos/vulnerabilidades; los lockfiles no cambiaron.
- Siguiente tarea: continuar el endurecimiento local de release y documentar únicamente valores verificables. No habilitar reembolsos ni planes SaaS sin política de negocio; no validar producción sin dominio, respaldo/restauración y parámetros aprobados.

## Verificacion integral local - 2026-12-10

- El preflight completo volvio a pasar: PHP 8.3.37, Composer, Pint, PHPUnit 287/3,525 sobre SQLite, frontend 11/11 unitarias y Playwright 74 aprobadas/3 integraciones optativas omitidas, ESLint, build, bundle y Git.
- Se probo el flujo comercial real en el navegador (onboarding hasta conciliacion) y la transferencia PEN/USD con Laravel/MariaDB 10.4.32 sobre el esquema aislado existente. Los fixtures quedan retenidos. La E2E del portal de plataforma sigue dependiendo de credenciales de prueba entregadas por proceso; no se consultaron secretos ni `.env`.
- La prueba concurrente de ultimo administrador con conexiones MariaDB/InnoDB independientes paso: una operacion confirmada, una revertida y un administrador valido al final. La base principal conserva 53 migraciones ejecutadas y ninguna pendiente; no se ejecuto `migrate`.
- Avance estimado: ERP 65%, MVP comercial 93%. Son estimaciones de cobertura funcional, no certificacion de produccion.
- Proxima tarea: documentar y reproducir la instalacion/operacion local y los procedimientos seguros de respaldo/restauracion. Reembolsos y planes/cobranza SaaS esperan politica de negocio; produccion espera infraestructura y parametros externos aprobados.

## Dashboard de indicadores contrastado contra API real - 2026-12-10

- El flujo real detecto una discrepancia de contrato: la tarjeta de pedidos se identificaba como `ventas`, mientras `GET /api/ventas` pagina el recurso bajo `pedidos`; como resultado, la tarjeta mostraba `—` aun con respuesta 200. La UI ahora mantiene `ventas` como clave propia y usa `pedidos` para leer la respuesta API.
- Cobertura añadida: el escenario simulado de cero pedidos muestra `0`; el recorrido real valida conteos positivos de pedidos, compras, CxC y CxP tras completar la operación comercial. Ambos escenarios pasaron.
- Preflight posterior: 287 pruebas PHPUnit/3.525 aserciones, 11 pruebas unitarias frontend y 75 Playwright aprobadas/3 integraciones optativas omitidas; Pint, Composer, ESLint, build, auditoría de bundle y Git aprobados. La E2E comercial real y la transferencia FX también pasaron contra el esquema MariaDB aislado.
- No se ejecutaron migraciones ni se modificó `camdix_erp`; las pruebas retienen fixtures en el esquema aislado autorizado.
- Avance estimado: ERP 65%, MVP comercial 93%. Próximo: revisar que los indicadores por moneda y permisos correspondan a sus reportes/endpoints de origen; los planes SaaS, reembolsos y producción siguen requiriendo decisiones o infraestructura externas.

## Verificación de tesorería del dashboard por empresa y moneda - 2026-12-10

- **Completado:** cobertura UI para visibilidad independiente de caja, bancos, CxC y CxP al cambiar de empresa, y contraste real de saldos PEN/USD y cartera con la API.
- **Verificación:** preflight aprobado (287 PHPUnit/3,525 aserciones, 11 pruebas unitarias frontend, 76 Playwright y 3 integraciones reales optativas omitidas, Pint, ESLint, build y `git diff --check`); E2E Laravel/MariaDB aislado aprobada 1/1 tras recargar el dashboard después de preparar datos por API.
- **Datos:** esquema de integración existente `camdix_erp_concurrency_test_20261207_102010`; fixtures conservados. Sin migraciones ni escrituras sobre la base principal `camdix_erp`.
- **Avance estimado:** ERP 65%, MVP comercial 93%; no equivale a preparación/certificación de producción.
- **Siguiente etapa:** documentar instalación y operación local y revisar procedimientos de respaldo/restauración sin ejecutarlos sobre datos reales. Mantener en espera la política de reembolsos y planes/cobranza SaaS.

## Instalación local y seguridad de respaldos - 2026-12-10

- **Completado:** README describe preparación PHP/Composer, frontend, configuración privada y preflight de migraciones. La guía operativa documenta comprobación de destino MariaDB y respaldo lógico con contraseña interactiva, fuera del checkout y sobre almacenamiento cifrado aprobado.
- **Pendiente:** no se generó ni restauró un dump. El `.sql` queda en claro y la restauración sobrescribe el destino, por lo que hace falta un volumen aprobado y un esquema aislado vacío cuya creación/uso esté autorizado. El esquema de E2E existente contiene fixtures retenidos y no sirve como destino de restauración.
- **Validación local:** `mysql.exe` y `mysqldump.exe` instalados informan MariaDB 10.4.32; `mysqldump --help` confirma las opciones documentadas y los cuatro bloques PowerShell se analizaron sintácticamente sin ejecutarse. No hubo conexión ni escritura con los clientes; ninguna migración se ejecutó.
- **Avance:** ERP 65%, MVP comercial 93%; estimación funcional, no certificación productiva.
- **Siguiente:** avanzar revisiones técnicas y funcionales independientes; no activar reembolsos, facturación fiscal ni suscripciones cobrables sin las políticas y autorizaciones externas correspondientes. Hacer ensayo de restauración cuando se disponga del entorno aislado autorizado.

## Endurecimiento de cache HTTP - 2026-12-10

- Las respuestas procesadas por Laravel incluyen `Cache-Control: no-store`, incluidas API y preflight CORS. La prueba Feature valida las respuestas web, API y preflight permitido. No se cambiaron esquema ni datos.
- Verificacion: PHP 8.3.37, PHPUnit completo 288 pruebas/3,537 aserciones; pruebas dirigidas de cabeceras/CORS 4/49; Pint y `git diff --check` aprobados.
- Seguridad CSP/HSTS sigue a cargo del host/proxy cuando exista configuracion real de origenes y terminacion TLS.

## Preflight integral posterior a cabeceras HTTP - 2026-12-10

- Preflight local aprobado: PHP 8.3.37; Composer validate/platform, Pint, PHPUnit 288/3,537 (SQLite), frontend unitario 11/11, Playwright 76 aprobadas/3 integraciones optativas omitidas, ESLint, build Vite, auditoria de bundle y checks Git.
- No se ejecutaron migraciones ni operaciones MariaDB. El control de rutas sensibles Git confirmo `.env` excluido y `.env.example` permitido.
- Se mantiene sin cambios la estimacion de 65% ERP / 93% MVP. Proxima tarea: validar la edicion del Catalogo SUNAT 03 contra su referencia normativa aplicable antes de endurecer el campo `codigo_sunat`; sin esa confirmacion, no afirmar validacion de catalogo.

## Catalogo 03 y preparacion UBL - investigacion de fuente - 2026-12-10

- La hoja `Catalogos` del XLSX CPE de SUNAT actualizado al 25.11.2026 identifica el Catalogo 03 pero no contiene su lista. La guia oficial lo relaciona con UN/ECE Recommendation 20. El estandar OASIS UBL 2.0 disponible contiene Rec. 20 Revision 4; UBL 2.1 usa Revision 8e. La edicion exacta aplicable no quedo establecida por la hoja vigente.
- Se conserva la validacion actual de longitud/formato; no se aplica lista antigua ni parcial. Antes de activar membership validation, contrastar la revision Rec. 20 contra los XSL/XSD o reglas SUNAT vigentes.
- No se realizaron cambios de codigo, base de datos, migraciones ni dependencias en esta investigacion.


## Cambio de PAT en una sesion - 2026-12-10

- Estado: completado. La aplicacion invalida cargas globales y callbacks de aviso asociados al PAT o empresa anteriores. Las pantallas usan limpieza o ids de solicitud para descartar resultados obsoletos.
- Validacion: 80 pruebas Playwright aprobadas, 3 integraciones reales omitidas por opt-in; 11 pruebas unitarias, ESLint y build Vite aprobados. Las E2E cubren respuestas tardias de permisos, listas y operaciones al cambiar el PAT o la empresa. PHPUnit 288/3,537, Pint --test y git diff --check tambien aprobaron.
- No hubo migraciones ni operaciones MariaDB. Avance estimado: ERP 65%, MVP comercial 93%.
- Siguiente tarea independiente: continuar las verificaciones de seguridad y preflight no destructivo. Reembolsos y planes SaaS cobrables requieren politica explicita antes de implementarse.

## Preflight de seguridad y dependencias - 2026-12-10

- **Completado:** auditoría de dependencias limpia (Composer sin avisos; NPM cero vulnerabilidades) y pase integral local aprobado con 288 pruebas PHPUnit/3,537 aserciones, 11 pruebas unitarias frontend, 80 Playwright y 3 integraciones reales optativas omitidas; Pint, ESLint, build, bundle y checks Git aprobados.
- **Límites:** no se ejecutaron migraciones ni se accedió a MariaDB; las tres integraciones E2E requieren activación explícita y configuración aislada. No se alteraron dependencias.
- **Siguiente tarea:** continuar la comprobación de la fuente normativa vigente para el Catálogo SUNAT 03 antes de imponer validación por lista. El reembolso de créditos de clientes y la suscripción/cobranza SaaS siguen bloqueados por política de negocio; no afectan los flujos comerciales ya verificados.
- **Avance estimado:** ERP 65%, MVP comercial 93%, como estimación de cobertura funcional y no como señal de preparación productiva.

## Precisión monetaria de órdenes de compra - 2026-12-10

- **Completado:** las líneas de órdenes de compra multiplican cantidad por precio con `BigDecimal`, redondean cada subtotal comercial a dos decimales con `HALF_UP` y suman esos importes ya redondeados. El precio por unidad conserva diez decimales y el costo de cada recepción sigue usando la escala exacta del inventario.
- **Esquema:** no se modificaron migraciones ni columnas; la escala física amplia existente se conserva y la API persiste centavos para los nuevos subtotales. No se ejecutaron migraciones ni escrituras MariaDB.
- **Pruebas:** la prueba dirigida de compras pasó 10 pruebas/111 aserciones; la suite completa pasó 289/3,541; Pint y `git diff --check` aprobaron.
- **Catálogo SUNAT 03:** la página oficial lista reglas CPE al 25/11/2026 y XSL UBL 2.1 al 17/11/2026; la guía UBL vincula `unitCode` con Catálogo 03 y UN/ECE Recommendation 20. El ZIP del XSL vigente respondió HTTP 403 al intentar obtenerlo; no se confirmó qué edición valida. Se conserva la validación de forma y no se declara conformidad fiscal.
- **Avance estimado:** ERP 65%, MVP comercial 93%. Próximo: mantener pendiente la validación de pertenencia a Catálogo SUNAT 03 hasta confirmar la versión que usa el XSL vigente; proseguir revisiones independientes sin activar facturación fiscal ni flujos financieros sujetos a políticas no decididas.

## Importación de extractos CSV normalizados - 2026-12-10

- Implementada en la pantalla de conciliación: plantilla descargable y lectura local de CSV con encabezados de fecha, referencia, descripción, sentido e importe. El parser admite BOM, CRLF, campos entrecomillados y encabezados reordenados; limita tamaño a 1 MB y 1,000 filas.
- El contenido se muestra en el editor existente para revisión antes de enviar. El servidor conserva la validación y el aislamiento de empresa; no cambió API ni esquema. Es formato normalizado, no integración por entidad bancaria; comisiones y agregados siguen manuales.
- Calidad: unitarias frontend 15/15, Playwright 81 aprobadas/3 integraciones optativas omitidas, ESLint y build Vite aprobados. No se ejecutaron migraciones ni operaciones MariaDB.
- Avance funcional: ERP 65%, MVP 93%; no indica preparación productiva. Próximo: revisar casos operativos restantes de conciliación sin activar integraciones fiscales o movimientos sujetos a políticas no aprobadas. Las decisiones de reembolsos y planes/cobros SaaS continúan pendientes.

## Paginación de movimientos candidatos para conciliación - 2026-12-10

- La UI ahora solicita y presenta páginas siguientes de candidatos, conservando la línea de extracto activa. Así el usuario puede alcanzar coincidencias que no estén entre los primeros 50 movimientos, con la misma validación exacta de cuenta, moneda, sentido e importe.
- La API y su consulta ya estaban paginadas y limitadas al contexto empresarial; no se cambió el backend ni el esquema.
- Validación: Playwright dirigida 1/1, suite E2E 82 aprobadas/3 integraciones optativas omitidas, unitarias frontend 15/15, ESLint y build aprobados.

## Concurrencia real de conciliación bancaria - 2026-12-10

- El estado de solo lectura confirmó MariaDB 10.4.32, las 36 migraciones aplicadas en `camdix_erp` y las 53 migraciones aplicadas en el esquema de prueba ya existente `camdix_erp_concurrency_test_20261207_102010`.
- El ensayo con procesos y conexiones MariaDB/InnoDB independientes confirmó la serialización de dos conciliaciones sobre la misma línea: una aceptada, la otra HTTP 409, un solo evento persistido. Fixtures conservados; no se ejecutaron migraciones ni escrituras sobre `camdix_erp`.
- PHPUnit completo volvió a pasar con PHP 8.3.37: 289 pruebas/3,541 aserciones en SQLite. Esta suite no reemplaza la evidencia InnoDB de concurrencia.
- Próximo trabajo: continuar cobertura de filtros y aislamiento en reportes y UI. Pendientes sujetos a política/entorno: reembolso de saldos de clientes, planes y cobranza SaaS, restauración en destino aprobado, Catálogo SUNAT 03 aplicable y despliegue de producción.

## Exportación del libro de tesorería - 2026-12-10

- Implementado `GET /api/reportes/tesoreria/movimientos/exportar` con rango obligatorio de hasta 366 días, streaming por bloques y permisos del origen. La consulta usa `empresa_actual` y une fuentes por `empresa_id`; exporta los filtros del libro sin aplicar la paginación de pantalla.
- Integrada la descarga desde la pantalla de movimientos y reutilizado `CsvSeguro` para neutralizar celdas con fórmulas. Se agregaron pruebas de empresa, permisos, validación de periodo y descarga autenticada.
- Sin migraciones, llamadas a MariaDB ni cambios de datos. El resultado final de pruebas se registra en `PROGRESO.md`.
- Siguiente: continuar la cobertura de reportes financieros y cerrar pantallas pendientes del MVP. Mantener bloqueados solo los flujos dependientes de política de reembolsos/suscripciones y acciones de producción no autorizadas.

## Revisión de documentación operativa - 2026-12-10

- Contrastadas las guías de instalación local y preparación operativa con los tres scripts de validación y la estructura actual del repo. La guía es coherente con PHP 8.3, PowerShell, SQLite para PHPUnit, MariaDB aislada para concurrencia y los límites de migración.
- No requirió correcciones; fue una inspección de solo lectura. La siguiente tarea funcional sigue siendo ampliar la revisión de reportes financieros y su aislamiento.

## Informe de documentos financieros de venta - 2026-12-10

- Implementado como reporte separado de despachos operativos: lista y resume documentos comerciales no fiscales confirmados, con importes de subtotal, descuentos, base imponible, impuesto y total, agrupados por moneda.
- API y CSV protegidos por `reportes.ver`, `ventas.documentos_financieros.ver` y, para exportar, `reportes.exportar`; filtra por fecha, pagina y usa la empresa validada del contexto. El frontend muestra el detalle y totales, e imprime/exporta según permisos.
- No requiere migración. Próxima etapa concreta: informe de facturas de proveedor confirmadas y cuentas por pagar originadas, aislado por empresa; luego seguir dashboard con indicadores financieros reales.

## Informe de facturas proveedor y CxP - 2026-12-10

- Agregada la consulta paginada y exportable de facturas confirmadas con cuenta por pagar reconocida; periodo basado en `reconocida_at`, importes en moneda del comprobante y equivalente en moneda base.
- Requiere lectura de compras.facturas y cuentas por pagar además del permiso de reportes; no cuenta órdenes ni recepciones como deuda. Aislamiento mediante `empresa_actual` y joins compuestos con `empresa_id`.
- Próxima tarea: fortalecer dashboard con indicadores financieros reales; luego cerrar administración SaaS según política comercial y los pendientes de producción/documentación.

## Antigüedad de saldos visible en dashboard - 2026-12-10

- El dashboard presenta cartera por cobrar y pagar separada por moneda y tramo de vencimiento, reutilizando el API existente y sus permisos. Los saldos permanecen como cadenas decimales; no se recalculan en JavaScript.
- La verificación UI simula dos empresas con monedas/importes distintos y confirma que al cambiar de contexto no se conserva la cifra anterior. Calidad frontend: Playwright 84 aprobadas / 3 integraciones optativas omitidas, unitarias 15/15, ESLint y Vite build aprobados.
- No se agregaron endpoints ni migraciones. Las políticas comerciales de reembolso de anticipos y suscripciones SaaS siguen pendientes de decisión.
- Verificación final: backend 296 pruebas/3,665 aserciones con PHP 8.3.37; frontend 15/15 unitarias y 84 E2E aprobadas, con 3 pruebas reales omitidas por opt-in; ESLint y compilación Vite aprobados.
- Próxima etapa independiente: continuar el cierre de operaciones SaaS/plataforma y documentación/controles preproducción, manteniendo bloqueadas las acciones sujetas a políticas comerciales o infraestructura no disponible.

## Indicador de documentos financieros de venta en dashboard - 2026-12-10

- Se agregó un resumen del mes en curso desde el informe existente de documentos financieros confirmados. La tarjeta declara su naturaleza comercial no fiscal y muestra cantidades e importes por moneda entregados por servidor.
- Se exige `reportes.ver` y `ventas.documentos_financieros.ver`; el cambio de empresa invalida cifras previas y la petición no contiene identificador de empresa del cliente.
- Pruebas dirigidas Playwright 3/3, incluyendo respuesta atrasada A/B; pruebas frontend 15/15; ESLint, build, `ReportesApiTest` 12/12, PHPUnit completo 296/296 (3,665 aserciones), Pint y `git diff --check` aprobados. La suite serial actual de 89 E2E terminó con 86 aprobadas/3 omitidas. La corrida paralela anterior de 88 casos tuvo 79 aprobadas, 6 fallidas durante la preparación del inicio de sesión y 3 omitidas; los seis casos afectados pasaron serialmente. La causa de la inestabilidad paralela no está determinada.
- Sin migraciones ni acceso a MariaDB. Avance funcional estimado permanece en ERP 67% / MVP 95%; el cambio es un indicador sobre capacidades existentes y no acredita preparación para producción.
- El intento de solo lectura `artisan migrate:status` no logró conectar a la MariaDB local (`127.0.0.1:3306`, conexión rechazada); tampoco se encontró servidor/servicio en ejecución. No se pudo determinar qué migraciones están pendientes y no se intentó aplicar ninguna.
- Próximo: continuar reportes/dashboard/SaaS dentro de las reglas aprobadas; conservar corrida Playwright serial como gate completo en este entorno y revisar paralelismo si vuelve a fallar.

## Prueba del límite de autenticación de plataforma - 2026-12-10

- Se añadió cobertura Feature del límite ya configurado de cinco intentos por minuto/IP para el login de plataforma; el sexto intento responde 429 y no genera tokens. No cambió la ruta ni el controlador.
- `PlataformaApiTest` pasó 11/11 (73 aserciones) y PHPUnit completo 297/297 (3,672 aserciones). Pint y `git diff --check` pasaron. Frontend: 15/15 unitarias, ESLint/build aprobados; Playwright serial 86 aprobadas/3 integraciones optativas omitidas.
- No se ejecutaron migraciones ni se consultaron datos MariaDB. El preflight falló por conexión rechazada y ausencia de proceso/servicio local; no se inició el servidor.
- Se mantienen ERP 67% / MVP 95% como estimaciones de cobertura funcional. Próximo: continuar revisiones de seguridad del portal de plataforma sin iniciar planes/cobros SaaS hasta documentar política; retomar integración real cuando MariaDB esté disponible y el esquema aislado esté confirmado.

## Cobertura del comando de aprovisionamiento de operadores - 2026-12-10

- Se añadieron pruebas de éxito y validación para la creación de operadores: nombre recortado, correo normalizado, clave almacenada como hash, sin PAT, clave corta/no confirmada y correo duplicado.
- `PlataformaApiTest` 14/14 (82 aserciones), PHPUnit completo 300/300 (3,681 aserciones), Pint y `git diff --check` aprobados. Solo se modificaron pruebas; no hubo migraciones.
- MariaDB local sigue fuera de línea y no se leyó ni alteró ningún esquema. El avance permanece en ERP 67% / MVP 95%.

## Retencion de datos de plataforma protegida ante rollback - 2026-12-10

- Cerrar con pruebas las guardas de `down()` para impedir descartar auditorias, cuentas de operador y PAT de plataforma.
- Resultado: `PlataformaApiTest` 17/17 y suite PHPUnit 303/303 (3,687 aserciones), PHP 8.3.37; Pint y `git diff --check` aprobados. Pruebas SQLite en memoria solamente; ninguna migracion real ejecutada.
- Dependencia pendiente: revisar estado y SQL contra MariaDB local cuando el servicio responda; el preflight actual falla por conexion rechazada en `127.0.0.1:3306`.
- Siguiente: revisar funciones SaaS que no requieran definir precios, cobros ni reembolsos; mantener bloqueada cualquier aplicacion real de esquema hasta confirmar servidor y base destino.

## Procedimiento de recuperacion controlada de administrador - 2026-12-10

- Documentar e implementar la revision de solo lectura para empresas sin administrador valido, sin reparar automaticamente membresias ni asignaciones.
- Entregado `PROCEDIMIENTO_RECUPERACION_ADMINISTRADOR.md` con la consulta MariaDB alineada al predicado de `ProteccionAdministradorService`, controles de autorizacion y requisitos para un futuro flujo de recuperacion independiente y auditable.
- La recuperacion automatica sigue deshabilitada. No se consulto MariaDB: la conexion local a `127.0.0.1:3306` no responde. No se modificaron datos ni se ejecutaron migraciones.
- Siguiente: continuar controles de operacion del portal que no dependan de politica comercial; mantener pendientes integracion MariaDB y revision manual de accesibilidad.

## Recuperacion de administrador y fuentes del Catalogo SUNAT 03 - 2026-12-10

- Se documento un procedimiento de auditoria de solo lectura y una futura recuperacion independiente, aprobada y auditada. No se modifican membresias ni se repara automaticamente una empresa sin administrador; la proteccion ordinaria sigue rechazando el estado inicial sin administrador.
- La fuente oficial SUNAT Anexo E (2017) declara que el Catalogo 03 usa UN/ECE Recommendation 20 Revision 4. La guia UBL 2.1 define el atributo `unitCode` como Catalogo 03 con formato `an..3`. La hoja CPE 2026 inspeccionada no proporciona la lista ni confirma que la validacion vigente aplique esa revision; por eso no se cambia la regex ni se afirma cumplimiento fiscal. El PDF de catalogos enlazado actualmente desde SUNAT no se pudo descargar en este entorno (timeout).
- Preflight integral local aprobado: PHP 8.3.37, Composer, Pint, PHPUnit 303/3,687; frontend unitario 15/15, Playwright 86 aprobadas/3 integraciones reales omitidas, ESLint, build, auditoria bundle y Git checks. Solo PHPUnit/SQLite y pruebas simuladas; MariaDB local no acepta TCP 3306.
- No hubo migraciones, cambios de base de datos ni cambios de politica comercial. Avance continua ERP 67% / MVP 95%, como cobertura funcional.
- Siguiente: continuar controles del portal SaaS sin introducir planes, cargos o reembolsos; reabrir la validacion de pertenencia al Catalogo 03 solo con evidencia del conjunto activo del validador SUNAT.
- Fuentes primarias: [Anexo E SUNAT](https://www.sunat.gob.pe/legislacion/superin/2017/anexoE-245-2017.pdf), [guia UBL 2.1](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf) y [pagina SUNAT de informacion de interes](https://orientacion.sunat.gob.pe/05-informacion-de-interes).

## Sesiones de plataforma - 2026-12-10

- Administración de sesiones del propio operador implementada por API y portal; el alcance excluye PAT ajenos y empresariales. En móvil, Playwright comprueba a 375×812 el desplazamiento interno de la tabla y los límites del diálogo.
- Calidad local aprobada: PHPUnit 306/306 (3,723 aserciones), frontend unitario 15/15 y Playwright 87 aprobadas/3 integraciones reales omitidas. Sin cambios de esquema ni migraciones.
- Siguiente: revisar mejoras operativas SaaS que no requieran decisiones de precios o reembolsos. La conexión MariaDB y su integración E2E real siguen pendientes del servicio/esquema aislado autorizado.

## Sesiones vigentes de operador desactivado - 2026-12-10

- Cada solicitud protegida del portal vuelve a comprobar el estado activo del operador. Se añadió cobertura para demostrar que un PAT previamente emitido no autoriza nuevas solicitudes después de desactivar la cuenta.
- Estado inicial supersedido por la etapa posterior “Revocacion de sesiones al desactivar operador”: la desactivación Eloquent revoca los PAT y el middleware elimina tokens al detectar un operador inactivo. Riesgo residual: una desactivación y reactivación directa por SQL antes de una solicitud evita ambos hooks. Toda futura administración debe usar un cambio Eloquent transaccional que revoque las sesiones.

## Indicadores de moneda base en el dashboard - 2026-12-10

- Los saldos de caja y banco conservan su importe en moneda de cuenta; el equivalente base solo se etiqueta cuando existe código de moneda base validado. Si falta, la interfaz muestra que el equivalente no está disponible.
- Playwright serial: 89 aprobadas, 3 integraciones reales omitidas; frontend unitario 15/15, ESLint y build aprobados. MariaDB sigue fuera de línea.

## Atomicidad de cambios de estado SaaS - 2026-12-10

- La activación o suspensión de una empresa y su evento de auditoría se ejecutan en la misma transacción después de bloquear la fila de empresa.
- Se agregó una prueba de fallo de escritura de auditoría que verifica rollback del estado, junto con la cobertura existente de transición idempotente que evita auditorías duplicadas.
- No cambia el alcance del portal: planes, precios, cobros y reembolsos siguen pendientes de política comercial.
## Aislamiento de autenticación del portal SaaS - 2026-12-10

- Una sesión Sanctum transitoria que no corresponde a un PAT persistente no puede utilizar el portal y recibe HTTP 401, igual que el middleware documentado.
- La prueba complementa la cobertura de rechazo de PAT empresariales y confirma que el acceso al portal queda reservado a PAT de operadores activos con empresa_id NULL.
- Un PAT persistente de un usuario empresarial con empresa_id nulo también responde 403: el middleware exige la clase AdministradorPlataforma, no solo el tipo de token ni el valor nulo del contexto.

## Cierre de otras sesiones de plataforma - 2026-12-10

- `DELETE /api/plataforma/auth/sesiones` elimina los PAT de plataforma adicionales del operador actual y conserva el PAT Bearer que autenticó la solicitud. El ámbito usa la relación del operador y `empresa_id IS NULL`; los PAT ajenos y empresariales quedan intactos.
- La pantalla de sesiones incluye confirmación accesible, cancelación sin cambios y recarga de la lista después de la operación.
- Verificación local: backend 311/3,766; Playwright 90 aprobadas y 3 integraciones reales omitidas; frontend unitario 15/15, ESLint, build, Pint dirigido, auditoría del bundle y `git diff --check` aprobados.

## Mantenimiento de dependencias - 2026-12-10

- Remediar avisos Composer de Laravel y Guzzle con la menor actualizacion compatible; validar la suite completa y registrar el lockfile. Completado: Laravel 13.46.0, Guzzle 8.7.0, cero avisos Composer, PHPUnit 311/3,781, Pint, plataforma y Git checks aprobados.
- Verificacion pendiente: runtime MariaDB 10.4.32, porque el servicio local no acepta conexiones en 127.0.0.1:3306. No iniciar servicios ni aplicar migraciones por esta tarea.
- Siguiente etapa independiente: continuar la revision de reportes financieros y su aislamiento por empresa; mantener pendientes planes, precios, cobros y reembolsos SaaS hasta tener politica comercial aprobada.

## Limite de empresa en exportacion de ventas - 2026-12-10

- La exportacion CSV de ventas rechaza empresa_id y parametros de paginacion; la empresa sigue siendo exclusivamente la del contexto validado. La prueba usa un ID de empresa ajena y espera 422.
- Verificacion: ReportesApiTest 12/12, suite 311/3,784, Pint, auditorias Composer/NPM y git diff --check aprobados; solo SQLite, sin migraciones.
- Proxima tarea: continuar controles independientes de reportes financieros y preparar verificacion MariaDB aislada cuando el servicio local este disponible.

## Reportes financieros: paginacion, cortes y permisos - 2026-12-10

- Completado: pagina de servicios/compras vuelve a 1 al cambiar fechas; el CSV de ventas rechaza parametros de empresa/paginacion; se fijaron con prueba los permisos diferenciados de JSON y CSV; se cubrieron aplicaciones y reversiones en cortes historicos.
- Calidad: backend 312/3,792, frontend 15/15, Playwright serial 91/94 (3 integraciones reales omitidas por MariaDB no disponible), ESLint/build/Pint y git diff --check aprobados.
- Siguiente: avanzar controles SaaS independientes de precios/cobros/reembolsos y mantener pendiente la validacion real de MariaDB e InnoDB.

## Validacion de fuente para facturacion electronica - 2026-12-10

- La pagina oficial vigente de guias CPE anuncia reglas de validacion al 25/11/2026 y XSL UBL 2.1 al 17/11/2026; enlaza los anexos de 2017, incluido el Anexo V para catalogos.
- El enlace oficial expuesto para Anexo V (R.S. 340-2017) responde HTTP 404 en la comprobacion local. La guia confirma la referencia de `unitCode` a Catalogo 03/UN-ECE Rec. 20, pero no se pudo verificar el conjunto de codigos actual. Mantener validacion de forma solamente y emision fiscal deshabilitada hasta obtener los artefactos vigentes y verificarlos.
- No se modifico codigo ni esquema y no se aplicaron migraciones. `artisan migrate:status` confirma que MariaDB local aun rechaza la conexion TCP.
- Proxima accion: resolver la fuente oficial vigente del Catalogo 03; mientras tanto, avanzar solo en tareas independientes de la emision real y de politicas SaaS pendientes.
- Preflight del 2026-12-10: Composer audit sin avisos, requisitos de plataforma satisfechos con PHP 8.3.37 y `npm audit` sin vulnerabilidades. La suite backend sigue verificada en 312 pruebas/3,792 aserciones; no equivale a verificacion MariaDB.

## Revalidacion del escenario demostrativo - 2026-12-10

- El comando `camdix:datos-demo` conserva dos modos: catalogos maestros y escenarios comerciales optativos que requieren usuario existente/membresia activa. Los servicios restringen ejecucion a SQLite en memoria para pruebas o MariaDB local en una base `camdix_erp_demo_*`, y usan transaccion e idempotencia con colisiones seguras.
- Verificacion actual: pruebas dirigidas 14/14 (88 aserciones) y Pint `--test` aprobado. No se ejecuto el comando de sembrado sobre MariaDB. No hay servicio ni proceso MariaDB activo en esta maquina, asi que no se iniciaron servicios.
- El escenario no emite documentos fiscales ni realiza cobros/pagos. El backend completo permanece en 312/3,792 pruebas aprobadas; MariaDB/InnoDB real continua pendiente.
- Siguiente trabajo: controles SaaS independientes de precios, cobros y reembolsos; ejecutar concurrencia solo cuando exista el esquema de pruebas aislado autorizado y MariaDB activo.

## Recarga del listado de empresas del portal - 2026-12-10

- Corregida la recarga posterior a activar/suspender empresa: ahora invalida la revision de lista para reutilizar el efecto cancelable y activar el estado de carga, evitando que una pagina vieja reemplace resultados de una consulta nueva.
- Verificado con una E2E de respuesta retrasada; portal Playwright 5/5 y suite serial 92 aprobadas / 3 integraciones optativas omitidas; frontend unitario 15/15, ESLint y build aprobados.
- Proximo: avanzar controles SaaS que no necesiten politica de planes/cobros/reembolsos y revalidar concurrencia cuando exista MariaDB aislado activo.

## Preflight integral y reproducibilidad de instalacion - 2026-12-10

- **Completado:** el README del frontend usa `npm ci` conforme al lockfile; `AGENTS.md` documenta esa regla para instalaciones reproducibles.
- **Verificacion:** `scripts/verificar-calidad.ps1` aprobo Composer, requisitos de PHP 8.3.37, Pint, 312 pruebas backend / 3,792 aserciones, 15 pruebas unitarias frontend, 92 E2E con 3 integraciones reales omitidas, ESLint, build, auditoria del bundle y `git diff --check`. `scripts/auditar-dependencias.ps1` encontro cero avisos en Composer y cero vulnerabilidades en NPM.
- No se tocaron datos ni esquema. MariaDB local no acepta conexiones; la validacion DDL/concurrencia real permanece pendiente, sin iniciar XAMPP ni ejecutar migraciones.
- Avance estimado: ERP 67% / MVP navegable 95%; no representa preparacion productiva. **Siguiente:** continuar controles SaaS que no requieran politica de planes/cobros/reembolsos y retomar MariaDB con un esquema de pruebas aislado ya existente y autorizado.

## Normalizacion del correo de acceso al portal - 2026-12-10

- **Completado:** el login de operador aplica la misma normalizacion de correo en minúsculas que el comando de aprovisionamiento.
- **Pruebas:** regresion específica aprobada; suite PHPUnit 313 pruebas / 3,795 aserciones; Pint `--test` aprobado.
- **Siguiente:** continuar con verificaciones SaaS independientes de precios/cobros, y ejecutar integracion/concurrencia real cuando MariaDB e InnoDB estén disponibles mediante un esquema aislado preexistente y autorizado.

## Reintento del artefacto de validacion CPE - 2026-12-10

- La página oficial de [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) anuncia el XSL 2.1 actualizado al 17-11-2026; la descarga oficial devuelve HTTP 403 desde este entorno. El conjunto vigente del Catálogo 03 sigue sin ser verificable, por lo que no se endurece su validación.
- Se mantiene como tarea fiscal dependiente de conseguir el artefacto íntegro; el trabajo técnico independiente continúa sin activar emisión fiscal real.

## Limite de intentos distribuidos en el portal - 2026-12-10

- **Completado:** `/api/plataforma/auth/login` conserva cinco intentos por minuto/IP y añade diez respuestas fallidas por minuto por correo normalizado entre direcciones IP. La clave de cuenta se almacena como hash; los logins exitosos no incrementan ese contador.
- **Verificación:** 3 pruebas dirigidas / 30 aserciones; suite completa 315 / 3,818; Pint y `git diff --check` aprobados.
- En despliegues multiinstancia, el limitador depende de un store de cache compartido, como ya indica `OPERACION_DESPLIEGUE.md`.
- **Siguiente:** completar pruebas backend y seguir con controles SaaS que no dependan de precios/cobros; integración MariaDB sigue pendiente de un servidor y esquema aislado autorizado.

## Revocacion de sesiones al desactivar operador - 2026-12-10

- **Completado:** una desactivación Eloquent de operador revoca todos sus PAT; el middleware limpia tokens de operadores inactivos incluso si el estado se alteró fuera de Eloquent.
- **Pruebas:** revocación de varias sesiones, limpieza defensiva, rollback de la desactivación y los tokens; 3 casos dirigidos / 10 aserciones; suite completa 317 / 3,826; Pint y `git diff --check` aprobados.
- La suite SQLite prueba atomicidad lógica, no la concurrencia de MariaDB/InnoDB. Próximo: controles SaaS independientes de políticas comerciales e integración InnoDB cuando el servicio y el esquema autorizado existan.

## Aislamiento de sesion web ante PAT de plataforma revocado - 2026-12-10

- **Completado:** Playwright comprueba que un 401 de la sesión del portal elimina solo su PAT y devuelve a login, conservando el token empresarial.
- **Verificación integral:** backend 317 pruebas / 3,826 aserciones; frontend 15 unitarias y 93 E2E aprobadas / 3 integraciones reales omitidas; Pint, ESLint, build, auditoría de bundle y `git diff --check` aprobados.
- Sin migraciones ni acceso a MariaDB. Siguiente: continuar controles SaaS independientes de políticas comerciales y repetir integración real cuando MariaDB e InnoDB estén disponibles en un esquema de pruebas autorizado.

## Protección del límite de acceso al portal SaaS - 2026-12-10

- **Completado:** el límite de diez fallos por correo se aplica en `PlataformaController::login` solo después de validar la forma del request; las credenciales inválidas incrementan la cuota. `auth-plataforma` conserva el máximo de cinco solicitudes por minuto/IP. La clave de correo normalizada no revela el email en el backend del limitador.
- **Pruebas:** 31 pruebas dirigidas / 215 aserciones; suite completa 318 / 3,857; frontend unitario 15/15; Playwright 93 pasaron / 3 integraciones reales omitidas; Pint, ESLint, build, auditoría del bundle y `git diff --check` pasaron.
- **Sin efectos de datos:** no se crearon migraciones ni se ejecutaron sobre MariaDB. El servicio MariaDB no estaba disponible al comprobar la etapa.
- **Siguiente:** continuar el cierre operativo/documental y controles SaaS no dependientes de políticas comerciales. Mantener bloqueadas por requisitos externos las pruebas InnoDB reales, las reglas de planes/suscripciones y reembolsos, la revisión manual de accesibilidad y la verificación del artefacto CPE vigente.

## Auditoría de dependencias bloqueadas - 2026-12-10

- **Completado:** `scripts/auditar-dependencias.ps1` informó cero avisos Composer y cero vulnerabilidades NPM (incluyendo dependencias de desarrollo). Se usó el PHP oficial 8.3.37; el script no instaló paquetes ni modificó lockfiles.
- Mantener la auditoría antes de releases. Esto no reemplaza revisión de versiones, controles del host ni pruebas contra MariaDB/InnoDB.

## Rotación segura de credenciales del portal SaaS - 2026-12-10

- **Completado:** comando `plataforma:rotar-clave-administrador` renueva la contraseña mediante prompt secreto, confirmación y hash; bloquea y actualiza el operador en transacción y revoca sus PAT. El login bloquea la misma fila durante la validación y emisión de PAT para evitar carreras con la rotación.
- **Pruebas:** `PlataformaApiTest` 33 / 231; suite completa 320 / 3,873; frontend unitario 15/15; Playwright 93 aprobadas / 3 integraciones reales omitidas; Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobados.
- **Pendiente de motor:** la garantía de exclusión mutua se apoya en `lockForUpdate()` y debe confirmarse con conexiones independientes sobre MariaDB/InnoDB. El servicio local está fuera de línea; no se aplicaron migraciones ni se crearon esquemas.
- **Siguiente:** continuar controles y documentación operativa que no dependan de decisiones de precios, suscripciones o reembolsos. Mantener estas políticas, integración InnoDB, revisión humana de accesibilidad y artefacto CPE oficial como pendientes separados.

## Atomicidad de la rotación de clave del portal - 2026-12-10

- **Completado:** cobertura fuerza un error SQLite al borrar PAT y demuestra rollback conjunto de clave y revocación; no se deja la credencial parcialmente rotada.
- **Verificación:** prueba dirigida 34 / 235; PHPUnit completo 321 / 3,877; frontend 15 unitarias y 93 E2E aprobadas / 3 integraciones reales omitidas; Pint, lint, build, auditoría de bundle y `git diff --check` aprobados.
- Esta prueba acredita atomicidad de la transacción, no `lockForUpdate()` ni concurrencia. La comprobación MariaDB/InnoDB requiere un esquema de pruebas existente y autorizado.

## Respuesta segura ante fallo de rotación del portal - 2026-12-10

- **Completado:** errores durante la rotación se convierten en una respuesta de consola genérica; el log contiene solo la clase de excepción, sin mensaje, SQL, bindings ni credenciales. La prueba fuerza un fallo de revocación y verifica el rollback.
- **Verificación:** prueba dirigida 1 / 9; preflight integral: PHPUnit 321 / 3,877, frontend unitario 15/15, Playwright 93 aprobadas / 3 integraciones reales omitidas, Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se accedió a MariaDB; el servicio local está fuera de línea. La concurrencia InnoDB real requiere un esquema de pruebas existente y autorizado.
- **Siguiente:** continuar controles SaaS que no dependan de políticas de precios, planes o reembolsos. Mantener pendientes la integración InnoDB, revisión manual de accesibilidad y acceso verificable al catálogo CPE oficial vigente.

## Revalidación de artefactos SUNAT para CPE - 2026-12-10

- La página oficial [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) anuncia reglas al 25-11-2026 y el XSL UBL 2.1 al 17-11-2026. La guía UBL confirma que `unitCode` referencia Catálogo 03 / UN/ECE Rec. 20; no contiene evidencia suficiente para validar la lista actual completa.
- [SUNAT Orientación, Anexo V](https://orientacion.sunat.gob.pe/10-anexos) publica un enlace que responde HTTP 404; el XLSX de reglas CPE del 25-11-2026 y el ZIP XSL de la página CPE respondieron HTTP 403 desde el entorno local. No usar datos de terceros ni declarar cumplimiento hasta obtener y validar el archivo oficial íntegro.
- El [Anexo 8 de la R.S. 300-2014/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2014/anexo8-300-2014.pdf) identifica Catálogo 03 con UN/ECE Rec. 20 Revision 4, pero no enumera códigos y no demuestra qué lista valida el XSL CPE anunciado para noviembre de 2026.
- Sin cambios de código, esquema o datos. La comprobación local tampoco detectó servicio MariaDB/MySQL o listener 3306; no se inició XAMPP ni se aplicaron migraciones. Próximo: mantener la validación de forma y preparar la lista permitida únicamente cuando el artefacto oficial y su versión estén disponibles.

## Retorno de foco en diálogos anidados - 2026-12-10

- `useAccessibleDialogs` ahora guarda el destino de retorno individual de cada diálogo. Cerrar un nivel anidado devuelve el foco a su disparador en el nivel anterior y cerrar el diálogo restante devuelve el foco al control original.
- Una E2E nueva falló antes del cambio al perder el foco del control original; después pasaron esa prueba y la regresión existente de diálogos simples.
- Verificación integral: backend 321/3,882; frontend unitario 15/15; Playwright 94 aprobadas / 3 integraciones reales omitidas; Pint, ESLint, build, auditoría del bundle y `git diff --check` aprobados. Sin cambios de backend ni acceso a MariaDB.
- La revisión con lector de pantalla continúa pendiente; las pruebas de teclado no representan certificación WCAG.

## Verificacion de tesoreria y estado vigente - 2026-12-10

- La auditoria dirigida de tesoreria, conciliacion y reportes paso 42 pruebas / 802 aserciones. La suite completa paso 321 / 3.882; frontend 15/15; Playwright 94 aprobadas y 3 integraciones Laravel-MariaDB omitidas. Pint, ESLint, build, auditoria del bundle y Git whitespace checks aprobaron.
- Los escenarios revisados incluyen cobros/pagos parciales, anticipos, aplicaciones multiples, saldos, FX, transferencias PEN/USD, reversiones, claves idempotentes, conciliacion, permisos y aislamiento multiempresa.
- No se ejecutaron migraciones ni operaciones MariaDB; PHPUnit uso SQLite en memoria. El servicio MariaDB y el esquema aislado deben verificarse antes de ejecutar E2E reales o pruebas de concurrencia.
- Avance funcional vigente: ERP 67%, MVP comercial navegable 95%. Son estimaciones de cobertura, no preparacion productiva.
- Siguiente: seguir con controles y cierre SaaS independientes de precios, planes y reembolsos. Mantener pendientes la revision humana de accesibilidad, las decisiones comerciales, la verificacion CPE oficial y el preflight MariaDB/InnoDB autorizado.
## Auditoria de dependencias y artefactos SUNAT - 2026-12-10

- Composer y NPM audit aprobaron contra los lockfiles: cero avisos Composer y cero vulnerabilidades NPM. El chequeo fue de solo lectura y no modifico manifiestos ni lockfiles.
- El portal SUNAT confirma las fechas de publicacion de reglas CPE y XSL vigentes consultadas, pero el XLSX y ZIP oficial no son accesibles desde este entorno. No se endurece la pertenencia a Catálogo 03 ni se habilita emision hasta validar el artefacto completo/versionado.
- Ninguna migracion, operacion MariaDB o cambio de codigo. Continuar con trabajo SaaS y cierre local no dependiente de politicas comerciales; retomar la verificacion fiscal cuando la fuente oficial sea accesible.
## Seguimiento de seguridad de autenticacion - 2026-12-10

El inicio de sesion empresarial y el del portal SaaS ahora verifican una clave ficticia cuando la cuenta no existe. `VerificadorCredencialesService` centraliza el comportamiento; las respuestas externas siguen siendo genericas y los limites existentes se conservan. El cambio se probo con casos de usuario/operador inexistente, cuenta existente y operador inactivo. Preflight: backend 326 pruebas / 3,906 aserciones, frontend unitario 15/15, Playwright 94 aprobadas / 3 integraciones reales omitidas, Pint, ESLint, build, auditoria del bundle y checks Git aprobados.

No ejecutar una migracion ni acceder a MariaDB fue necesario. Las integraciones E2E reales y la concurrencia de bloqueos siguen dependiendo de un servicio MariaDB/InnoDB y esquema aislado existentes y autorizados. Proxima tarea: revisar controles de autenticacion/sesion restantes que no requieran configuracion externa; mantener en la lista de bloqueos las decisiones de planes/reembolsos y la fuente oficial vigente de CPE.
## Limite de intentos de login empresarial - 2026-12-10

El login empresarial combina el limite existente de cinco solicitudes por IP con un limite de diez credenciales fallidas por minuto, por correo normalizado y entre IPs. Se almacena solo el hash del identificador de limite. Los errores de validacion no incrementan la cuota y la respuesta de bloqueo es 429 con `Retry-After`. Pruebas: PHPUnit 328 / 3,950, frontend 15/15 y Playwright 94 aprobadas / 3 integraciones reales omitidas; Pint, ESLint, compilacion y checks Git aprobaron. No hubo migraciones ni llamadas a MariaDB. En despliegues multiinstancia, configurar un cache compartido segun el checklist operativo.
## Catálogo SUNAT 03: fuente oficial de descarga localizada - 2026-12-10

Se localizo la pagina oficial SUNAT Orientacion que lista el Catalogo 03 y enlaza el PDF de catalogos del Anexo 8. La pagina no muestra la lista ni version/fecha del artefacto; el PDF no se pudo abrir desde la herramienta web ni recuperar por solicitud directa de solo lectura. Se descartan copias de terceros como fuente de validacion. Mantener `codigo_sunat` con validacion de formato de hasta tres caracteres y sin declaracion de cumplimiento. No cargar codigos ni habilitar emision fiscal hasta obtener/versionar y cotejar el artefacto oficial con las reglas vigentes.
## Prueba final de cuota fallida de acceso empresarial - 2026-12-10

Se comprobo que un acceso correcto tras nueve fallos no consume la cuota por correo: el siguiente error sigue siendo 422 y el decimo fallo recibe 429. `AuthTest` dirigidas: 14 / 106. Verificacion completa final: PHPUnit 329 / 3,962; frontend 15/15; Playwright 94 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, ESLint, build, auditoria bundle y checks Git aprobados. No se ejecutaron migraciones ni se accedio a MariaDB. Los avances estimados permanecen ERP 67% / MVP 95%, sin indicar preparacion productiva.

## Autoservicio de sesiones y cambio de contrasena - 2026-12-10

- API empresarial: listar PAT vigentes del usuario, revocar un PAT propio ajeno al actual o revocar todos sus PAT salvo el autenticado. El listado no serializa hashes ni capacidades y esta disponible antes de seleccionar una empresa. El token de plataforma usa otro modelo/morph y queda fuera de esta relacion.
- `PUT /api/auth/password` exige PAT persistente y clave actual correcta. Actualiza la clave con bloqueo de `users` y elimina otros PAT dentro de la misma transaccion; ante fallo, el cambio de clave tambien revierte. No se cambia la politica de caducidad existente.
- Interfaz React de seguridad permite revisar sesiones, revocarlas individualmente o en conjunto y actualizar la clave. Conserva acceso desde el arranque sin empresa activa.
- Verificacion completa: PHPUnit 336 / 4,034; frontend unitario 15/15; Playwright 98 pasaron / 3 integraciones reales omitidas; Pint, Composer/platform, ESLint, build, auditoria de bundle y Git whitespace checks pasaron. Sin cambios de esquema, dependencias, `.env` o MariaDB.
- Pendientes: definir una vigencia para PAT empresariales y un flujo compatible antes de produccion; confirmar serializacion transaccional del cambio de clave en MariaDB/InnoDB aislado; revision manual con lector de pantalla.
- Proxima tarea: continuar el cierre tecnico de autenticacion/sesiones de forma local y versionar pruebas adicionales para la politica de expiracion solo cuando no invalide sesiones sin renovacion. Retomar integraciones InnoDB cuando el servicio y esquema de pruebas autorizado esten disponibles.

## Revalidación final de sesiones empresariales - 2026-12-10

- La prueba E2E de errores de contraseña accesibles quedó incluida. Verificación final: PHPUnit **336 / 4,034**, frontend unitario **15/15**, Playwright **99 aprobadas / 3 integraciones Laravel-MariaDB omitidas**, Pint, Composer/platform, ESLint, Vite build, auditoría del bundle y checks Git aprobados.
- MariaDB/InnoDB no estaba disponible; no se ejecutaron migraciones ni operaciones de base de datos. Continúan pendientes la prueba de concurrencia con conexiones independientes en un esquema autorizado, la revisión manual de accesibilidad y definir expiración/renovación de PAT antes de producción.
- Próxima tarea: seguir el cierre local de autenticación y controles SaaS que no dependan de decisiones de planes/reembolsos ni de MariaDB.

## Regla de permisos para exportar antiguedad - 2026-12-10

- Se fijó con prueba Feature la autorización de CSV para antigüedad: `reportes.exportar` más lectura de la cartera solicitada, sin `reportes.ver`; la consulta JSON conserva `reportes.ver` y lectura de cartera. Sin el permiso CxC/CxP que corresponde, la exportación recibe 403.
- Se confirmó con Playwright que los detalles de compras y servicios vuelven a página 1 al cambiar el periodo; el hallazgo previo no aplica al código actual.
- Preflight completo: PHPUnit 337 pruebas / 4,041 aserciones; frontend unitario 15/15; Playwright 99 aprobadas / 3 integraciones reales omitidas; Pint, Composer/platform, ESLint, build, auditoría del bundle y Git checks aprobados.
- MariaDB local no respondió en el puerto 3306. No se ejecutaron migraciones ni se accedió a bases de datos. Pendientes externos siguen siendo la política PAT, accesibilidad manual, fuente oficial CPE y validación InnoDB autorizada.
## Limite por cuenta al cambiar contrasena - 2026-12-10

- **Completado:** la modificacion autenticada de contrasena tiene limite de cinco intentos por cuenta, independiente de la IP, con prueba de HTTP 429 y de que los intentos fallidos no alteran la sesion.
- **Verificado:** backend 338/4,060; frontend 15/15; Playwright 99 aprobadas/3 integraciones reales omitidas; Pint, lint, Vite build, auditoria del bundle y Git checks aprobados.
- **Pendiente operativo:** cache compartido en despliegues multiinstancia. No hubo cambios de esquema ni acceso a MariaDB.
- **Siguiente:** mantener el cierre tecnico local y la documentacion de sesion; reanudar integraciones de MariaDB/InnoDB solo con servicio y esquema de pruebas disponibles y autorizados. La expiracion/renovacion PAT requiere politica compatible antes de produccion.
## Aislamiento de limite de cambio de contrasena por cuenta - 2026-12-10

- **Completado:** cobertura demuestra que cinco intentos se comparten entre PAT de una misma cuenta a través de IP diferentes, mientras otra cuenta conserva su contador separado.
- **Calidad:** para secuencias de identidades en un único test HTTP, resetear el guard de Laravel entre solicitudes. Sin ello, el entorno puede retener la cuenta autenticada anterior.
- **Verificado:** backend 338/4,067; frontend 15/15; Playwright 99 pasaron/3 integraciones MariaDB omitidas; Pint, lint, build, auditoría del bundle y Git checks aprobados.
- MariaDB sigue desconectado en localhost; sin migraciones ni cambios de datos. Continúa pendiente la comprobación de concurrencia en un esquema InnoDB existente autorizado.
## Exactitud monetaria frontend y revisión de dependencias - 2026-12-10

- **Completado:** una E2E de cobro valida representación y envío exactos de importes que superan el entero seguro de JavaScript; el cálculo visual usa centavos BigInt.
- **Calidad:** backend 338/4,067; frontend unitario 15/15; Playwright 100 pasaron/3 integraciones reales omitidas; Pint, lint, build y auditoría de bundle aprobaron.
- **Dependencias:** Composer sin avisos y NPM con cero vulnerabilidades en el chequeo en línea; sin mutaciones de lockfiles.
- **Pendiente:** MariaDB/InnoDB local no está disponible, por lo que no se ejecutó integración real. Continúa pendiente la validación de concurrencia contra un esquema aislado ya existente y autorizado.
## Exactitud monetaria cobros/pagos y estado de validación - 2026-12-11

- Cobros y pagos tienen E2E con importes mayores al entero seguro de JavaScript (`9007199254740993.01`): total visual y payload mantienen todos los dígitos mediante aritmética en centavos `BigInt`.
- Calidad local: backend 338/4,067; frontend 15/15; Playwright 101 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, ESLint, build Vite, auditoría del bundle y Git diff checks aprobados.
- MariaDB no responde en `127.0.0.1:3306`; no se ejecutaron migraciones. La concurrencia InnoDB requiere un esquema de prueba aislado ya existente y autorizado.
- Próximo: seguir validaciones locales independientes; coordinar después expiración/renovación de PAT, revisión manual de accesibilidad, artefactos oficiales CPE y prueba de concurrencia con MariaDB disponible.
## Pruebas transaccionales y límites de autorización de tesorería - 2026-12-11

- Cobros/pagos: una segunda aplicación inválida revierte el documento completo y la primera línea. Transferencias: se probaron destino de otra empresa y reversión de transferencia ajena; ambos se rechazan sin mutar asientos. Se probó conflicto al reutilizar clave idempotente con payload distinto.
- Cobros y pagos tienen E2E que suman dos aplicaciones exactas mayores al entero seguro de JavaScript mediante centavos BigInt.
- Preflight: backend 339/4,111; frontend unitario 15/15; Playwright 101 aprobadas y 3 integraciones Laravel/MariaDB omitidas; Pint, Composer/platform, ESLint, Vite build, auditoría de bundle y Git checks pasaron.
- Pendiente de negocio: `cuentas_por_pagar.aprobar_pagos` existe sin flujo de aprobación; el registro de pago confirma inmediatamente. Además, la reversión bancaria de pagos no tiene permiso propio equivalente a `cuentas_por_cobrar.anular_cobros`. No cambiar flujos ni roles hasta decidir la separación de aprobación y reversión.
- MariaDB local no responde en 127.0.0.1:3306; no se ejecutó ninguna migración. Los tests SQLite no demuestran concurrencia InnoDB.
## Limite de aplicaciones validado en formularios financieros - 2026-12-11

- Cobros y pagos ahora tienen E2E para el caso donde el importe aplicado excede el importe total: el frontend lo rechaza antes de enviar al API. Las dos nuevas E2E pasan.
- Preflight: backend 340/4,111; frontend unitario 15/15; Playwright 103 aprobadas / 3 integraciones reales omitidas; Pint, Composer/platform, ESLint, build Vite, auditoría del bundle y Git checks aprobados.
- No hubo cambios de esquema, base, dependencias ni `.env`. Las decisiones sobre aprobación y permiso de reversión de pagos siguen pendientes; no se altera su semántica mientras esperamos definición.

## Actualización — exportación de cartera y concurrencia MariaDB - 2026-12-11

La antigüedad de saldos ya tiene un modo de exportación CSV en React para usuarios con `reportes.exportar` y permiso de lectura de la cartera, aunque no tengan `reportes.ver`. Ese modo no consulta la vista JSON ni muestra las filas; la consulta en pantalla sigue exigiendo `reportes.ver`. La E2E verifica autorización, filtro y ausencia de llamadas JSON.

La disponibilidad local de MariaDB permitió ejecutar nueve ensayos concurrentes sobre `camdix_erp_concurrency_test_20261207_102010`, esquema previo, aislado y migrado: aplicación CxC, aplicación CxP, egresos de caja, transferencias PEN/USD, salida de inventario, conciliación bancaria, aplicación de saldo de nota de crédito, reversión/emisión de notas de crédito y protección del último administrador. En cada caso las conexiones independientes conservaron saldo/cantidad, unicidad o administrador válido; las solicitudes incompatibles recibieron rechazo o HTTP 409/422 según el contrato. Los fixtures se conservaron. No se aplicaron migraciones ni se modificó la base principal.

La última validación total posterior a los cambios de frontend reportó PHPUnit 340/4,111, frontend 15/15 y Playwright 104 aprobadas/3 integraciones reales omitidas; ESLint, build, auditoría del bundle y whitespace checks aprobaron. Pendientes: definir la autorización de aprobación y reversión de pagos, obtener la fuente oficial CPE versionada, revisión manual con lector de pantalla, política de expiración PAT y próximas integraciones autorizadas de MariaDB. El avance aproximado permanece ERP 67% / MVP navegable 95%, no es un indicador de preparación para producción.

Además, el recorrido opt-in `frontend/e2e/laravel-integration.spec.js` pasó 1/1 contra Laravel y MariaDB reales usando el mismo esquema aislado. La prueba recorrió el flujo comercial y financiero desde onboarding hasta conciliación bancaria. Inició y detuvo el servidor Laravel con `DB_DATABASE` limitado al proceso, sin migrar ni limpiar datos; los fixtures permanecen en el esquema aislado y el servidor no queda activo.

## Impresión de fichas financieras - 2026-12-11

- Se agregaron salidas de impresión A4 para el detalle del documento comercial no fiscal de venta y para el registro interno de la factura de proveedor.
- El medio impreso oculta botones y controles, conserva tablas legibles y muestra la advertencia correspondiente para no confundir registros comerciales con comprobantes fiscales.
- La impresión se valida en Playwright con emulación de impresión; no emite comprobantes ni cambia obligaciones financieras.
## Impresión de documentos comerciales internos - 2026-12-11

- Cotizaciones, notas internas, órdenes de compra y pedidos de venta ya pueden imprimirse desde sus detalles con salvedades comerciales/fiscales específicas.
- Las fichas ocultan botones, avisos de error y paneles de devoluciones; conservan el detalle, los importes fotografiados y los cronogramas. No se agregan rutas ni se alteran efectos financieros.
- Playwright recorre los cuatro tipos y verifica advertencias, visibilidad de la ficha y ocultamiento de acciones en modo de impresión.
## Impresión paginada del libro de tesorería - 2026-12-11

- Se añadió impresión de la página visible con el rango, filtros, conteo de registros y paginación explícitos; el CSV sigue siendo la salida del conjunto completo del periodo aplicado.
- El modo de impresión oculta acciones y controles, y conserva solo la tabla de movimientos en orientación apaisada.
- E2E comprueba el contenido parcial rotulado, el botón de impresión y el ocultamiento de acciones.

## Impresión paginada de arqueos de caja - 2026-12-11

- Se agregó la salida de impresión del historial de sesiones en la página actual, con sus snapshots financieros y filtros visibles.
- El modo impreso oculta la acción de cerrar caja, navegación y formularios; la pantalla sigue siendo la autoridad para operar.
- La E2E valida el conteo/página, la conservación de importes del servidor y el ocultamiento de controles.

## Kardex imprimible y exportable - 2026-12-11

- Se añadió una descarga CSV transmitida para todo el historial del almacén/producto elegido, con autorización de inventario y reportes y aislamiento por la empresa activa.
- La pantalla permite imprimir la página visible, con almacén, producto, página y cantidad explícitos; la descarga CSV no se limita a esa página.
- Se conservaron precisión decimal y neutralización de fórmulas; no se añadieron tablas, columnas ni migraciones.

### Estados de carga del portal SaaS

- Las tablas del portal exponen `aria-busy` durante consultas pendientes.
- El mensaje de carga usa `role="status"` y `aria-live="polite"` para anunciar cambios sin interrumpir a lectores de pantalla.
- Las pruebas E2E con solicitudes demoradas comprueban el anuncio accesible, `aria-busy=true` durante la espera y `aria-busy=false` al completar.
## Detalle de movimientos por sesion de caja - 2026-12-11

- Se incorporo un detalle paginado de los movimientos que componen el arqueo, incluyendo el fondo de apertura y operaciones de esa sesion. El API obtiene la sesion desde la empresa validada y excluye IDs de CxC/CxP de su salida.
- Se agrego CSV completo, transmitido y neutralizado para la sesion. Tanto consulta como exportacion requieren `caja.ver`; el CSV exige tambien `reportes.exportar`.
- React abre el detalle desde el historial, muestra snapshots de apertura/cierre, paginacion y exportacion completa con `apiBlob`.
- Verificacion: PHPUnit 344 pruebas / 4,168 aserciones; E2E dirigida 1/1 y Playwright 110 aprobadas / 3 integraciones Laravel-MariaDB omitidas; unitarias frontend 15/15; Pint, ESLint, Vite, auditoria de bundle (54 archivos), route:list y `git diff --check` aprobados.
- Sin migraciones, cambios de esquema, `.env`, dependencias ni modificaciones de datos reales. No hubo commit ni push.
- Pendiente: decisiones de negocio para aprobacion/reversion de pagos y revision manual de accesibilidad. Avance aproximado: ERP 67% / MVP navegable 95%, cobertura funcional y no certificacion productiva. Siguiente: avanzar una mejora independiente de reportes o UX sin alterar esas reglas pendientes.
### Cierre de verificacion de movimientos de caja - 2026-12-11

La integracion opt-in de navegador/API/MariaDB paso 1/1 en el esquema aislado ya migrado. La suite Playwright general finalizo con 110 aprobadas y tres integraciones opt-in omitidas; PHPUnit quedo en 344 pruebas / 4,168 aserciones. Los fixtures E2E permanecen en el esquema aislado, sin limpieza ni migraciones. Continuar con mejoras independientes de reportes y UX sin asumir decisiones sobre aprobaciones o reversiones de pagos.

## Verificacion integral del estado - 2026-12-11

El preflight local completo paso con PHP 8.3.37: PHPUnit 344/4,168, unitarias 15/15 y Playwright 110/3 omitidas; Pint, Composer, ESLint, Vite, auditoria de bundle y controles Git aprobaron. Composer audit no reporto avisos y NPM reporto cero vulnerabilidades. No hubo cambios de dependencias, migraciones ni operaciones MariaDB. Las politicas de pagos, planes/reembolsos y el artefacto SUNAT accesible siguen pendientes; continuar con trabajo operativo independiente.

### Responsive del detalle de caja - 2026-12-11

El detalle del arqueo se verifico en viewport movil de 375 px: el modal permanece visible dentro de la pantalla, la tabla se desplaza internamente y el cierre sigue accesible. Playwright completo paso con 111 aprobadas y tres integraciones MariaDB optativas omitidas; pruebas unitarias 15/15 y ESLint pasaron por separado. Sin cambios de interfaz ni backend.

## Impresion de movimientos de una sesion de caja - 2026-12-11

El dialogo imprime la pagina visible de movimientos con snapshots del arqueo, pagina y conteo rotulados; oculta acciones y controles. El CSV autorizado sigue incluyendo la sesion completa. E2E dirigida 1/1; Playwright 111 aprobadas / 3 integraciones optativas omitidas; frontend 15/15, ESLint y build aprobados. Sin cambios de backend ni base de datos.


## Impresion del reporte de antiguedad - 2026-12-11

La vista de antiguedad puede imprimir la pagina actual, con cartera y fecha de corte identificadas. El resumen por moneda conserva el total completo al corte y el impreso aclara que las filas son parciales; el CSV sigue exportando la cartera completa sin paginacion. Prueba Playwright cubre el cambio de pagina, el alcance impreso y el contrato de CSV.

## Composer con PHP oficial en Windows - 2026-12-11

La guia de instalacion no debe asumir que anteponer PHP al `PATH` cambia el runtime usado por `composer.bat`. En este entorno el lanzador llamaba a PHP 8.2.12 de XAMPP. Se debe invocar el `composer.phar` resuelto junto al lanzador mediante `D:\tools\php83\php.exe`, comprobar `--version`, `validate --strict --no-check-publish` y `check-platform-reqs --lock`, y despues usar `install` (nunca `update` para la instalacion normal).


## Preflight de Composer con PHP oficial - 2026-12-11

El lanzador Composer de esta instalacion es un `.bat` que llama a `php` por nombre; en el estado observado eso seleccionaba PHP 8.2.12 de XAMPP. README, backend README y `scripts/verificar-calidad.ps1` ahora resuelven el `composer.phar` y lo ejecutan con `D:\tools\php83\php.exe`. Validar Composer y los requisitos de plataforma con ese runtime antes de instalar dependencias. La ejecucion completa del preflight paso sin migrar ni conectar a MariaDB.


## Revalidacion del Catalogo SUNAT 03 - 2026-12-11

La guia UBL 2.1 enlazada por SUNAT confirma `unitCode`, Catalogo 03, formato `an..3` y la referencia UN/ECE Recommendation 20; la tabla del documento enumera 20 codigos y un uso explicito cita Revision 4. UNECE publica revisiones posteriores, por lo que no se debe sustituir automaticamente la version descrita por el perfil CPE. La pagina SUNAT anuncia reglas CPE al 25-11-2026 y XSL al 17-11-2026; los XLSX/ZIP no fueron obtenibles desde este entorno. Mantener validacion de forma, no afirmar exhaustividad ni habilitar emision fiscal hasta revisar el artefacto vigente.

## Accesibilidad: nombres accesibles de tablas - 2026-12-11

Las tablas de reportes, listados operativos, detalles comerciales y financieros y vistas del portal deben exponer un nombre accesible mediante caption o nombre ARIA, sin cambiar la presentación visual. frontend/test/tableAccessibleNames.test.js aplica la regla a todo el JSX. Mantener pruebas Playwright de nombres en las vistas representativas. Esta automatización complementa, pero no reemplaza, la revisión manual con lector de pantalla.

## E2E reales de tesorería en MariaDB aislado - 2026-12-11

Se ejecutaron 2/2 integraciones opt-in con API Laravel y UI React reales sobre MariaDB 10.4.32: transferencia entre cajas PEN/USD y reversión; y recorrido comercial-financiero desde onboarding hasta conciliación bancaria. El servidor recibió `DB_DATABASE` de forma temporal en su proceso y apuntó a `camdix_erp_concurrency_test_20261207_102010`, verificado con `migrate:status` sin pendientes. No se migró ni limpió el esquema; los fixtures únicos quedan retenidos. El esquema principal no fue utilizado. El test del portal SaaS no se ejecutó porque requiere credenciales externas de operador que no se consultaron desde `.env`.

## Contraste de texto secundario - 2026-12-11

Los textos secundarios del dashboard y controles comunes usan ahora una paleta que conserva al menos 4.5:1 contra fondos claros; los rótulos secundarios de navegación alcanzan el mismo umbral sobre el sidebar. La E2E calcula el ratio de los nodos de texto visibles del dashboard usando sus fondos efectivos y la prueba unitaria cubre selectores/paleta definidos. También se ajustaron fecha e icono de cierre de sesión y se etiquetaron como decorativos los glifos que no deben anunciarse. La cobertura aún no audita módulos, estados, fondos con imagen o gradiente ni sustituye la revisión manual con lector de pantalla.

## Contraste automatizado en pantallas representativas - 2026-12-11

La auditoría de contraste ahora recorre dashboard/navegación, listas y formularios de terceros, productos y cajas, y reportes. La prueba unitaria valida pares explícitos de paleta y Playwright mide texto renderizado con su fondo efectivo. Cobertura verificada: 114 E2E aprobadas y 3 integraciones opcionales omitidas, junto con 17 pruebas unitarias, ESLint y build aprobados. No constituye certificación WCAG; quedan módulos, estados, diálogos y revisión manual con lector de pantalla.

## Extensión del escaneo de contraste en listas operativas - 2026-12-11

Playwright añade una revisión de texto visible en listas de usuarios, roles, catálogos, almacenes, existencias, compras, ventas, cotizaciones, facturas de proveedor, cuentas por cobrar/pagar, bancos y medios de pago. La API está simulada y no se envían escrituras. Resultado acumulado: 115 E2E pasan y 3 integraciones optativas quedan omitidas; el escaneo sigue siendo parcial y no sustituye pruebas manuales de accesibilidad.

## Auditoría automatizada de formularios operativos - 2026-12-11

La prueba de contraste abre y cierra, sin guardar, formularios de usuarios, roles, categorías, unidades, listas de precios, almacenes, compras, ventas, cotizaciones, cuentas bancarias y medios de pago con API simulada. Corrige el contraste AA de notas de líneas, acciones para quitarlas y avisos de permisos. Verificación: 17 unitarias y 116 E2E pasan, 3 integraciones reales optativas se omiten; ESLint y build pasan. Sigue pendiente la revisión manual y el resto de estados/diálogos.

## Contraste de diálogos financieros y extractos - 2026-12-11

La verificación Playwright de formularios a 375 px ahora mide además cajas/bancos, pagos, apertura, transferencias y el extracto bancario; no envía escrituras. La prueba estática lee las tres hojas CSS involucradas. Se corrigieron ayudas y etiquetas auxiliares que no llegaban al umbral AA. Resultado global: 17 unitarias y 116 E2E aprobadas; 3 integraciones Laravel/MariaDB optativas omitidas; ESLint y build aprobados. Continúan pendientes otros estados y la revisión manual.

### Preflight de contraste y calidad - 2026-12-11

El preflight integral aprobo: PHPUnit 344/4,168; frontend 17/17; Playwright 116 aprobadas y 3 integraciones reales optativas omitidas; Pint, ESLint, build Vite, auditoria de bundle y controles Git. Las nuevas verificaciones de contraste abarcan dashboard, listas operativas y formularios representativos de tesoreria/conciliacion. Sigue pendiente la revision manual de accesibilidad y la cobertura de estados no recorridos. No se ejecutaron migraciones ni operaciones sobre MariaDB. Mantener como siguiente tarea una mejora independiente de UX/calidad o reportes, respetando las decisiones comerciales que requieren definicion.
## Programacion de vencimientos financieros - 2026-12-11

El reporte usa la cartera abierta al corte seleccionado, incluyendo aplicaciones y reversiones vigentes, y presenta vencimientos de CxC o CxP en un periodo maximo de 366 dias. Los importes y totales permanecen agrupados por moneda; no se convierte ni se mezcla PEN/USD. La API pagina el detalle y transmite CSV completo de forma segura. La vista React se integra en la pagina de antiguedad, imprime la pagina visible y deja claro el alcance del CSV.

Verificacion: PHPUnit 347/4,233; frontend 17/17; Playwright 118 aprobadas y 3 integraciones optativas omitidas; Pint, ESLint, Vite, auditoria del bundle y `git diff --check` aprobados. No se ejecutaron migraciones ni operaciones MariaDB. Proxima tarea: avanzar reportes/dashboard y calidad independiente sin inventar politicas de reembolso ni aprobacion/reversion.

## Verificacion real del reporte de vencimientos - 2026-12-11

La E2E optativa Laravel/React/MariaDB paso 1/1 contra el esquema existente `camdix_erp_concurrency_test_20261207_102010` (MariaDB 10.4.32, migraciones completas, tablas financieras InnoDB). Verifico CxP y CSV antes de pagos, y CxC antes/despues de su cobro. No hubo migraciones ni limpieza; fixtures unicos retenidos en el esquema aislado. El servidor temporal fue detenido.

Siguiente: extender reportes/dashboard con datos reales y validaciones navegables, manteniendo las decisiones pendientes de reembolso, aprobacion/reversion y planes SaaS sin asumir politicas.

## Indicador de vencimientos proximos en Inicio - 2026-12-11

Se agrego un resumen de cuotas CxC/CxP con vencimiento entre hoy y los 30 dias siguientes, visible solo a usuarios con permiso de reportes y lectura de la cartera. Totales separados por moneda, calculados con `fecha_corte` de hoy, y presentados como cronograma pendiente, no como flujo confirmado. E2E de aislamiento 2/2; integracion real Laravel/MariaDB 1/1; suites completas 347/4,233 backend, 17 unitarias y 118 Playwright aprobadas (3 integraciones optativas omitidas). Preflight integral aprobado. No se ejecutaron migraciones; fixtures MariaDB retenidos en esquema aislado.

Siguiente: continuar indicadores comerciales/financieros del dashboard y reportes sin duplicar vistas existentes ni asumir politicas financieras pendientes.

## Actualizacion: facturas de proveedor confirmadas en el dashboard - 2026-12-11

Inicio resume facturas de proveedor confirmadas del mes, con montos separados por moneda. La tarjeta informa CxP reconocida por confirmacion, sin confundirla con saldo abierto, y solo consulta el reporte existente si el usuario tiene `reportes.ver`, `compras.facturas.ver` y `cuentas_por_pagar.ver`. La cobertura UI prueba cambio de empresa, filtros y ausencia de consultas sin permisos.

Verificacion: PHPUnit 347/4,233; frontend 17/17; Playwright 118 aprobadas y 3 integraciones optativas omitidas; Pint, ESLint, Vite, auditoria del bundle y `git diff --check` aprobados. La E2E dirigida paso 2/2 y la integracion real Laravel/React/MariaDB paso 1/1 en el esquema existente `camdix_erp_concurrency_test_20261207_102010`, con migraciones aplicadas; fixtures unicos retenidos, sin migraciones ni limpieza. Avance estimado sin cambio: ERP 67% / MVP navegable 95%, cobertura funcional y no preparacion productiva.

Proxima tarea: continuar indicadores del dashboard apoyados en reportes/API existentes y la revision automatizada/manual de accesibilidad, respetando las politicas comerciales pendientes.

## Actualizacion: contraste de tarjetas financieras del dashboard - 2026-12-11

El escaneo E2E de contraste ahora espera los datos y mide las tarjetas de antiguedad, vencimientos, ventas financieras y facturas confirmadas. Corrige enlaces y textos auxiliares que no alcanzaban AA y agrega aserciones de sus selectores a `contrastTokens.test.js`.

Verificacion completa: PHPUnit 347/4,233; frontend 17/17; Playwright 118 aprobadas y 3 integraciones reales optativas omitidas; Pint, Composer validate/requisitos, ESLint, build, auditoria de bundle y controles Git aprobados. E2E dirigida de contraste 1/1. No hubo cambios de backend, base de datos ni migraciones. Avance estimado sigue ERP 67% / MVP navegable 95%, cobertura funcional y no preparacion productiva.

Proxima tarea: continuar una mejora del dashboard o accesibilidad que utilice datos existentes y validar con los escaneos visuales vigentes.

## Actualizacion: respuesta tardia del reporte de proveedores - 2026-12-11

Se agrego cobertura E2E para el cambio A→B mientras una consulta de facturas de proveedor sigue pendiente, con ambos usuarios autorizados. La respuesta de A se libera despues del cambio y no sustituye los montos de B.

Verificacion: E2E dirigida 1/1; preflight integral con PHPUnit 347/4,233, frontend 17/17 y Playwright 119 aprobadas / 3 integraciones optativas omitidas. Pint, ESLint, Vite, auditoria de bundle y checks Git aprobaron. No se modifico backend ni se usaron migraciones o MariaDB. Estimacion: ERP 67% / MVP navegable 95%.

## Actualizacion: uso movil de tarjetas financieras - 2026-12-11

La prueba de navegacion movil ahora verifica los resumenes de caja/bancos, antiguedad, vencimientos, ventas y facturas de proveedor con las consultas ya completadas. En 375 px cada tarjeta permanece dentro del viewport y la pagina no presenta desbordamiento horizontal.

Verificacion integral: PHPUnit 347/4,233; frontend 17/17; Playwright 119 aprobadas y 3 integraciones reales optativas omitidas; Pint, ESLint, Vite, auditoria de bundle y controles Git aprobaron. E2E movil dirigida 1/1. No se modifico backend ni se ejecuto migracion o acceso MariaDB. Estimacion funcional: ERP 67% / MVP navegable 95%.

Proxima tarea: continuar dashboard y accesibilidad con datos existentes, preservando decisiones comerciales pendientes.

## Foco visible de navegación por teclado - 2026-12-11

La E2E de teclado comprueba que Tab mueve el foco desde el enlace de salto al botón de Inicio y que ese botón muestra un contorno sólido de 3 px; Shift+Tab retorna al enlace. Esto protege la regla global `:focus-visible` contra regresiones en un control operativo. El salto al contenido, `aria-current` y movimiento reducido permanecen cubiertos.

Verificación: Playwright dirigida 1/1; preflight con PHPUnit 347/4,233, frontend 17/17 y Playwright 119 aprobadas / 3 integraciones reales omitidas; Pint, Composer validate/requisitos, ESLint, build Vite, auditoría de bundle y `git diff --check` aprobados. Sin migraciones ni acceso a MariaDB. La automatización no reemplaza la revisión manual con lector de pantalla.
## Anuncio de navegación para lector de pantalla - 2026-12-11

La prueba del salto al contenido ahora navega a Terceros y verifica el texto de la región `aria-live="polite"` (“Clientes y proveedores cargado”) junto con `aria-current="page"`. Esto confirma el contrato DOM que usa la aplicación para anunciar cambio de módulo, pero no simula ni certifica la salida audible de un lector de pantalla.

Verificación: Playwright dirigida 1/1; suite completa PHPUnit 347/4,233, frontend 17/17 y Playwright 119 aprobadas / 3 integraciones optativas omitidas; Pint, Composer, ESLint, build, auditoría del bundle y `git diff --check` aprobados. Sin migraciones ni acceso a MariaDB.
## División diferida de aplicaciones frontend - 2026-12-11

`main.jsx` selecciona con `React.lazy` el portal empresarial o el portal SaaS y ofrece un estado de carga accesible. `plataforma.css` solo se descarga junto al portal de plataforma. E2E verifica solicitudes de módulos: usuario empresarial no descarga `PlataformaApp.jsx`, y el portal SaaS no descarga `App.jsx`.

El punto de entrada de Vite pasó de 437.59 KB / 117.88 KB gzip a 224.40 KB / 70.22 KB gzip (reducciones aproximadas 48.7% y 40.4%). Los módulos diferidos quedan en `App` 189.17 KB / 42.21 KB gzip y `PlataformaApp` 19.82 KB / 4.96 KB gzip. La transferencia total de la aplicación empresarial no se redujo en igual proporción; el beneficio es evitar cargar código del portal no utilizado y reducir el entry chunk inicial.

Verificación: E2E dirigidas 2/2; suite completa PHPUnit 347/4,233, frontend 17/17 y Playwright 120 aprobadas / 3 integraciones optativas omitidas; Pint, Composer, ESLint, build, auditoría de bundle y `git diff --check` aprobados. No hubo migraciones ni acceso a MariaDB.

## Estabilidad del preflight E2E - 2026-12-11

La suite Playwright completa falló de forma intermitente con la concurrencia predeterminada, con siete errores de tiempo/sincronización entre 124 casos. Los ocho casos implicados pasaron al reproducirse con un worker. Se fijó un límite local de dos workers y la corrida integral posterior aprobó 121 pruebas, con tres integraciones Laravel/MariaDB omitidas como está previsto. El backend aprobó 347 pruebas y 4,233 aserciones; también pasaron Pint, Composer, ESLint, Vite, auditoría de bundle y controles Git. No se ejecutaron migraciones ni se accedió a MariaDB.

Siguiente: continuar mejoras de dashboard/reportes que utilicen datos disponibles. La revisión manual con lector de pantalla y las políticas pendientes de reembolsos, aprobaciones/reversiones y planes SaaS siguen abiertas.

## Fechas empresariales y reportes - 2026-12-11

Se centralizó el cálculo de fechas ISO con `Intl` y la zona IANA validada de cada empresa. Los defaults de periodos y operaciones usan el calendario empresarial; las marcas de tiempo se presentan en la misma zona. La API rechaza zonas inválidas al registrar o editar la empresa. El test E2E fija el reloj alrededor del cambio de día y combina un navegador en Los Ángeles con una empresa en Kiritimati para verificar reportes y antigüedad.

Verificación final: PHPUnit 349/4,242; frontend 21/21; Playwright 122 aprobadas y 3 integraciones reales omitidas; Composer, Pint, ESLint, Vite, auditoría de bundle y `git diff --check` aprobados. Sin migraciones ni acceso a MariaDB. La compilación mantuvo `--emptyOutDir false`.

Siguiente: probar con E2E los defaults empresariales en cobros, facturas y documentos con cuotas; luego continuar los reportes independientes pendientes. Estimaciones funcionales se mantienen en ERP 67% / MVP navegable 95%, no equivalen a certificación de producción.

## Actualización: fechas de empresa en formularios - 2026-12-11

Se agregaron E2E de cruce de medianoche para órdenes de compra, facturas de proveedor, cobros, documentos de venta, recepciones, despachos y devoluciones. El formulario genérico ahora inicializa los campos `fecha` y `vigente_desde` con el calendario de la empresa, conservando fechas editadas y defaults explícitos. Los vencimientos de CxP requieren captura deliberada; la cuota de CxC conserva el default de 30 días como fecha calendario.

Verificación: cinco E2E dirigidas aprobadas. Preflight integral tras el cambio de UI: PHPUnit 349/4,242, frontend 21/21, Playwright 126 aprobadas / 3 integraciones optativas omitidas, Pint, Composer, ESLint, Vite, auditoría de bundle y `git diff --check` pasaron. Luego, tras añadir solo fixtures y E2E de recepciones, despachos y devoluciones, se repitieron la suite Playwright completa (127 aprobadas / 3 omitidas) y ESLint; ambas pasaron. Sin migraciones ni acceso a MariaDB.

Próximo: continuar reportes respaldados por API existente y controles de accesibilidad automatizables. La revisión manual con lector de pantalla, las políticas manuales de reembolso y las suscripciones SaaS permanecen pendientes.

## Actualización: tesorería y conciliación con fecha empresarial - 2026-12-11

La prueba de cambio de día ahora cubre ingresos manuales, transferencias entre cuentas y carga de extractos. Verifica rangos y líneas iniciales del extracto con zona empresarial distinta a la del navegador. Sin escrituras ni integración real en MariaDB.

Verificación dirigida: grupo E2E de fechas 7/7. Suite frontend: 21 unitarias y 128 Playwright aprobadas / 3 integraciones optativas omitidas; ESLint aprobado. Las verificaciones completas de backend (349/4,242), Pint, Composer, Vite, auditoría de bundle y Git siguen verdes del preflight inmediatamente anterior; este incremento solo añadió pruebas/fixtures.

Próximo: seguir cerrando reportes y la navegación con contratos ya disponibles; las integraciones Laravel/MariaDB requieren el esquema de pruebas aislado existente, y la revisión con lector de pantalla sigue siendo manual. No inferir políticas de reembolsos ni planes SaaS.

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

## Verificacion local reproducible - 2026-12-11

El comando de build en `README.md` conserva `frontend/dist/`, igual que el preflight local. `OPERACION_DESPLIEGUE.md` conserva el build estándar para generar salida de publicación limpia. El próximo frente independiente es revisar reportes con los contratos existentes; el alcance de facturas de proveedor consolidadas entre varias órdenes requiere la decisión funcional pendiente.

## Fecha de corte empresarial en reportes - 2026-12-11

La API usa `empresa_actual.zona_horaria` cuando se omite `fecha_corte` en antigüedad de saldos y vencimientos, incluidos CSV. Prueba dirigida: 1/1; `ReportesApiTest`: 18/18 y suite backend: 353/353, Pint, `git diff --check` y escaneo de espacios finales aprobados. Sin migraciones ni acceso a MariaDB. Mantener para el siguiente ciclo la revisión de reportes independientes y esperar definición solo para consolidar órdenes en una factura de proveedor.
## Reportes siguientes

- Completado: consulta y exportación por empresa de notas de crédito de venta comerciales no fiscales, con importes agrupados por moneda y distinción de notas vigentes y revertidas.
- Próxima tarea: revisar qué reportes de operaciones de tesorería y saldos a favor pueden exponerse de forma consistente con las fuentes existentes, sin convertir consultas operativas en estados contables.
- Decisión pendiente: definir si una factura de proveedor puede consolidar recepciones provenientes de múltiples órdenes. El esquema vigente relaciona cada factura con una orden; no ampliarlo hasta que exista regla comercial aprobada.
- Verificación de esta entrega: PHPUnit 354/4.311, frontend 21/21, Playwright 132 aprobadas y 3 integraciones optativas omitidas; Pint, ESLint, build Vite y `git diff --check` aprobados. No se ejecutó migración ni prueba real contra MariaDB.

## Reporte de anticipos y saldos a favor - 2026-12-13

Completado: API, exportación CSV y panel de consulta para anticipos de clientes/proveedores y créditos comerciales disponibles de notas. Presenta fotografía actual por moneda y origen, con aislamiento de empresa, cartera y permisos. Pruebas: PHPUnit 355/4.372, frontend 21/21, Playwright 134 aprobadas y 3 integraciones reales omitidas por opt-in; Pint, ESLint, Vite y `git diff --check` aprobados. Sin migraciones ni uso de MariaDB.

Próximo trabajo: auditar el siguiente indicador financiero del dashboard y enlazarlo solamente a un endpoint existente que dé respaldo semántico; no denominar como efectivo, deuda o venta cifras que correspondan a otro concepto. Mantener pendientes la concurrencia MariaDB del último administrador (requiere esquema aislado existente), revisión con lector de pantalla y decisiones sobre múltiples órdenes por factura CxP.
## Indicador de saldos a favor en dashboard - 2026-12-14

El panel general reutiliza la API de saldos a favor para mostrar anticipos y créditos comerciales disponibles, por tipo y moneda. La solicitud solo sale con permiso general de reportes y lectura de al menos una cartera; no envía empresa ni fechas. Una respuesta de otro contexto no puede reemplazar el panel visible. En móvil se verifica el ancho de la tarjeta.

Verificación: pruebas frontend 21/21, ESLint y build Vite aprobados; Playwright completa 135 aprobadas y 3 integraciones reales omitidas por opt-in. `git diff --check` pendiente del cierre documental. No se modificó backend ni esquema. Próximo: auditar el resumen general del dashboard y comprobar si existe otro indicador faltante sustentado por las APIs actuales antes de añadir UI.

## Actividad operativa de despachos y recepciones - 2026-12-14

Completado: resumen mensual empresarial de despachos y recepciones en el dashboard, consumiendo el endpoint existente y separando permisos, secciones y monedas. Las cifras se identifican como actividad física, no como facturación o deuda. Se descartaron respuestas tardías al cambiar empresa.

Verificación: Playwright dirigida 4/4, frontend 21/21, ESLint y build Vite aprobados; suite completa Playwright 136 aprobadas / 3 integraciones reales omitidas por opt-in. Sin cambios PHP, migraciones ni acceso a MariaDB.

Siguiente: revisar otros indicadores del dashboard únicamente cuando su API tenga semántica respaldada. Mantener pendientes la concurrencia del último administrador en un esquema MariaDB de pruebas ya autorizado, revisión manual de accesibilidad y las decisiones comerciales sobre reembolsos, aprobaciones y facturación CxP consolidada. Estimación funcional: ERP 67% / MVP navegable 95%, sin implicar preparación de producción.

## Valorización estimada de inventario en dashboard - 2026-12-14

Completado: tarjeta de corte actual basada en `reporte.inventario_actual` y `moneda_base` de `/api/reportes/resumen`, visible solo con permisos de reportes e inventario. Muestra conteo de productos con stock y valorización estimada a costo promedio. No agrega cantidades entre unidades de medida ni etiqueta el importe como saldo contable.

Verificación: Playwright dirigida 4/4; pruebas frontend 21/21; ESLint y build Vite aprobados; suite Playwright completa 137 aprobadas / 3 integraciones reales omitidas por opt-in. La corrida usó los 2 workers documentados. No hubo cambios de backend, migraciones ni acceso a MariaDB.

Siguiente: revisar el siguiente reporte/indicador respaldado por fuentes existentes y continuar los controles de accesibilidad. Permanecen sin resolver por decisión de negocio las reglas de reembolsos, aprobaciones/reversiones y facturas CxP que consoliden varias órdenes. No ejecutar las integraciones MariaDB contra la base local `camdix_erp`.

## Cumplimiento de servicios en dashboard - 2026-12-14

Completado: panel de entregas y líneas de servicio atendidas, consultado solo con permisos de reportes y ventas. Es una medida operativa, separada de la facturación comercial y de la CxC; usa los totales existentes y no suma importes a partir de cantidades.

Verificación: Playwright dirigida 5/5; pruebas frontend 21/21, ESLint y build aprobados; suite Playwright 138 aprobadas / 3 integraciones reales optativas omitidas. Corrida completa con los 2 workers documentados. Sin cambios backend, migraciones ni conexión a MariaDB.

Siguiente: continuar con reportes e indicadores que tengan contrato y semántica confirmados. Mantener sin asumir las decisiones comerciales pendientes de reembolsos, aprobaciones/reversiones y consolidación de facturas de proveedor.

## Mejora transversal de formularios — catálogos con búsqueda remota (2026-12-14)

- Completado: campos empresariales de categoría, unidad, tercero, lista de precios y producto utilizan el selector remoto paginado compartido frontend/src/SelectorRemoto.jsx.
- Criterios verificados: búsqueda del servidor, paginación, preservación de la opción elegida, estados de error/reintento, descarte de respuestas atrasadas y ausencia de empresa_id enviado por el cliente. E2E cubre selección de registros posteriores a los primeros 100; Playwright completa 139 aprobadas y 3 integraciones reales omitidas por opt-in.
- Esta mejora resuelve el límite de opciones en formularios; no sustituye búsqueda, filtros ni paginación de los listados principales. Próxima tarea: continuar el preflight de usabilidad con otro flujo cuyos contratos API ya estén disponibles.
## Escenarios de tesorería en datos demostrativos — 2026-12-14

Completado: el generador idempotente de escenarios incluye fondos bancarios y operaciones sintéticas DEMO para una cobranza parcial y un pago parcial, sin crear fondos reales ni documentos fiscales. La transacción aborta ante colisiones con fixtures reservados incompatibles; no sobrescribe datos.

Verificación: PHP 8.3.37, suite backend 356 pruebas / 4.402 aserciones, Pint y `git diff --check` aprobados; frontend 21/21 y ESLint; integración real Laravel/MariaDB aislada 2/2 (flujo comercial hasta conciliación y multimoneda). Nueve pruebas de concurrencia MariaDB/InnoDB usaron el esquema de pruebas existente y conexiones separadas. Sin migraciones nuevas ni escrituras en `camdix_erp`; se cerró el servidor temporal.

Siguiente: revisar el siguiente flujo/reportes del frontend respaldado por APIs actuales. Se mantienen pendientes las políticas de reembolsos/aprobaciones y consolidación de varias órdenes en una factura CxP; no se debe inferir una regla antes de la decisión comercial.
## Acción contextual para cobrar o pagar una cuota — 2026-12-14

Completado: desde la programación de vencimientos, los usuarios autorizados pueden preparar un borrador de cobro o pago con tercero y cuota seleccionados. La interfaz vuelve a consultar la cuenta en la empresa activa, bloquea cuotas sin saldo o inconsistentes, no envía hasta la confirmación y descarta el borrador al cambiar de empresa. No se agregó esquema.

Verificación: frontend 21/21; Playwright 141 aprobadas / 3 omitidas por opt-in de integración; ESLint y build Vite aprobados. Última suite backend: 356/4.402; no se modificó PHP.

Siguiente: continuar un flujo del MVP sobre contratos y reglas existentes. No asumir políticas de reembolsos, aprobaciones financieras, factura CxP multiorden ni planes SaaS.
## Totales de tesoreria por moneda en dashboard - 2026-12-14

Completado: la tarjeta existente agrupa con `BigInt` los saldos de las fuentes que el usuario puede ver, por moneda original; conserva el desglose de caja/banco y no suma snapshots de moneda base. La etiqueta distingue sesiones de caja abiertas de cuentas bancarias registradas y evita presentar el agregado como liquidez disponible o saldo contable. La autorizacion se vuelve a filtrar en cliente y no cambia el contrato de API.

Verificacion: unitarias frontend 25/25; E2E del aislamiento y suma 1/1; Playwright completa 141 aprobadas / 3 integraciones reales optativas omitidas; ESLint, Vite build con `--emptyOutDir false`, auditoria de bundle y `git diff --check` aprobados. Backend sin cambios: el preflight del mismo dia aprobo 356 pruebas / 4.402 aserciones y Pint. Sin migraciones ni acceso a MariaDB.

Siguiente: continuar controles operativos y accesibilidad sin asumir decisiones pendientes de reembolsos, aprobaciones o politicas de suscripcion SaaS.

## Diálogos modales inertes fuera del contenido activo — 2026-12-14

Completado: el hook común de diálogos conserva el foco en el modal superior y marca como `inert` las ramas externas, restaurando el estado previo al cerrar el modal o desmontar la aplicación. Se mantienen apertura/cierre de diálogos anidados y restauración del foco. Las pruebas cubren el portal empresarial y el SaaS. Los formularios de cobro/pago requieren cancelarse antes de cambiar la empresa global; el borrador se descarta y no se envía.

Verificación: dirigida 2/2; suite Playwright 141 aprobadas / 3 integraciones reales optativas omitidas; unitarias frontend 25/25; backend PHPUnit 356/4.402 y Pint; ESLint, Vite build sin vaciar `dist/`, auditoría del bundle y `git diff --check` aprobados. MariaDB `camdix_erp` se comprobó con comandos de solo lectura; todas las migraciones listadas aparecen `Ran`, sin ejecutar migraciones.

Pendiente: la verificación automática no sustituye una prueba manual con NVDA u otro lector de pantalla. Próxima tarea: continuar con una auditoría automatizable de accesibilidad y operación local, manteniendo pendientes las decisiones de reembolsos, aprobaciones financieras y suscripciones SaaS.

## Preparacion local segura de Composer - 2026-12-14

Completado: setup sin migraciones automaticas, sin escritura de `.env` ni rotacion de `APP_KEY`; dependencias Node de backend y frontend fijadas con lockfiles. El `PATH` global usa PHP 8.2.12, por lo que `dev` ahora valida PHP oficial 8.3.37 y lo establece para Laravel, queue, Pail y ambos Vite. El preflight `-CheckOnly` paso. Pruebas: backend 359/4.417; frontend 25/25; Playwright 141 aprobadas / 3 integraciones Laravel-MariaDB omitidas; Pint, lint, build, auditoria del bundle y `git diff --check` aprobados.

Siguiente: continuar verificaciones operativas seguras y accesibilidad automatizable; MariaDB local se verifico solo en lectura y no reporta migraciones pendientes. No repetir ensayos MariaDB ni aplicar migraciones sin destino autorizado; la revision manual con lector de pantalla y politicas comerciales pendientes quedan para su etapa correspondiente.

## Nombres accesibles automatizados - 2026-12-14

Completado: un helper E2E compartido comprueba nombres de controles visibles en login, selección de empresa, listas/formularios empresariales y portal SaaS. No agrega dependencias. Suite completa Playwright: 141 aprobadas / 3 integraciones reales omitidas por opt-in; frontend 25/25 y ESLint aprobado. Dos casos E2E de conciliación fallidos solo al coincidir dos runners escribiendo artifacts se repitieron aislados y pasaron.

Pendiente: validar con NVDA u otro lector de pantalla; la automatización no reemplaza esa revisión. Siguiente: continuar pruebas sobre flujos y contratos existentes sin inventar políticas comerciales pendientes.

## Aplicación de notas de crédito desde reportes - 2026-12-14

Completado: en el corte actual de anticipos y saldos a favor, una nota de crédito comercial con saldo positivo puede abrir el formulario reutilizado de aplicación a cuentas por cobrar. La UI exige permisos de lectura y ajuste de CxC; no muestra la acción en anticipos, no envía `empresa_id`, limita las cuotas al cliente y moneda de la nota y actualiza los datos luego de confirmar. El servidor valida nuevamente la nota, el saldo y la empresa.

Verificación: E2E dirigida 3/3; suite Playwright 143 aprobadas / 3 integraciones reales omitidas por opt-in; frontend 25/25, ESLint, build Vite y `git diff --check` aprobados. Sin cambios de backend, migraciones o acceso a MariaDB.

Siguiente: continuar con una mejora de cartera o reporte cuyo contrato ya exista. Mantener pendiente la revisión manual con lector de pantalla y no inferir reglas de reembolso, aprobación financiera o facturas CxP consolidadas.

## Estado registrado - 2026-12-14

La UI de saldos a favor ya permite aplicar notas de crédito y anticipos de clientes/proveedores desde los informes, reutilizando formularios y endpoints existentes. Se mantiene separado el uso de cada cartera por permisos; los cambios no añaden deuda ni movimientos financieros nuevos desde el informe. El flujo de anticipos oculta reversión y orígenes restringidos, bloquea el cierre durante el envío, anuncia el resultado con `role="status"` dentro del diálogo, actualiza los datos y permite abrir/cerrar el detalle por teclado con restauración del foco. La E2E dirigida también escanea los nombres accesibles del detalle y el formulario. Pruebas: 145 E2E aprobadas y 3 integraciones reales optativas omitidas, más E2E dirigida final 1/1; frontend 25/25; backend sin cambios en esta etapa y última suite en 359/4.417; lint y build aprobados; Pint no aplica porque no se modificó PHP.

Siguiente trabajo: continuar con reportes e indicadores respaldados por contratos existentes y ampliar verificaciones automatizadas de accesibilidad. La revisión manual con lector de pantalla requiere una persona. No ejecutar las integraciones Laravel/MariaDB sin verificar un esquema de pruebas autorizado y aislado. Mantener sin implementar los reembolsos y políticas comerciales que aún requieren definición.

## Vista previa de productos despachados e inicio con datos demo - 2026-12-14

Estado: completada vista previa de productos despachados en Inicio reutilizando `GET /api/reportes/ventas`, con permisos `reportes.ver` y `ventas.ver`, importes por moneda sin agregarlos, etiqueta de actividad operativa, reintento y descarte de respuestas de empresa anterior. `README.md` ahora explica un quickstart opcional con datos demostrativos, limitado a un esquema `camdix_erp_demo_*` ya existente, aislado y autorizado; no crea el esquema ni habilita `camdix_erp`.

Verificación real: tres E2E nuevas cubren permisos, monedas/aislamiento y respuesta tardía; dirigida 4/4 al incluir una prueba previa. Playwright completo 148 aprobadas / 3 integraciones reales optativas omitidas. Frontend 25/25, ESLint y build Vite aprobados. Sin cambios backend, migraciones, acceso MariaDB ni pruebas Pint.

Siguiente: continuar con reportes basados en contratos actuales y accesibilidad automatizable. La revisión manual con lector de pantalla y las políticas pendientes de reembolso, aprobación financiera y suscripciones SaaS requieren decisiones/validación posterior. Las integraciones reales solo pueden ejecutarse con esquema de prueba aislado previamente autorizado.

## Cobertura de pago a varias cuentas por pagar - 2026-12-14

Estado: completada la prueba Feature para distribuir un pago parcial entre dos cuentas/cuotas del mismo proveedor. Confirma dos aplicaciones, saldo no aplicado del pago y saldo pendiente agregado coherente. La ruta de servicio ya soportaba la operación compartiendo `aplicarSaldo`; no se modificó lógica de producción ni esquema.

Verificación: API dirigida 1/1 con 17 aserciones; E2E dirigida 1/1, confirmando una solicitud distribuida en dos cuentas del mismo proveedor y ausencia de `empresa_id` del cuerpo. PHPUnit completo PHP 8.3.37: 360/4.434; Pint del test aprobado. Playwright completo: 149 aprobadas / 3 integraciones reales optativas omitidas; frontend unitarias 25/25, ESLint y build aprobados. No se usó MariaDB y SQLite no prueba concurrencia.

Siguiente: obtener/verificar el archivo oficial vigente de SUNAT del Catálogo 03 y registrar versión, procedencia y huella antes de ampliar validación del código de unidad. La página oficial enlaza el detalle de catálogos, pero falta verificar íntegramente el archivo. No afirmar cumplimiento fiscal ni restringir valores con una lista secundaria incompleta.

## Concurrencia financiera verificada en MariaDB — 2026-12-14

Se ejecutaron los nueve ensayos existentes con PHP 8.3.37 en el esquema aislado preexistente `camdix_erp_concurrency_test_20261207_102010`, después de verificar MariaDB 10.4.32 y **53 migraciones Ran / 0 Pending**. Pasaron escenarios concurrentes de último administrador, liquidaciones CxC/CxP, caja, transferencia PEN/USD, inventario, conciliación y notas de crédito. Los resultados de aceptación/rechazo y saldos finales quedaron reportados por cada ensayo. Los fixtures se conservaron; no se modificaron migraciones ni la base principal.

Esto aporta verificación real con conexiones InnoDB independientes y no se infiere de SQLite. La prueba de API de pago multifactura sigue en PHPUnit/SQLite; no se ensayó una carrera entre pagos multifactura. Próxima tarea: investigar el preflight de las tres integraciones Playwright Laravel/MariaDB y ejecutarlas solamente si el servidor está vinculado de forma inequívoca al esquema aislado. No usar `camdix_erp`; mantener pendiente la descarga íntegra del Catálogo 03 oficial.

## Integraciones Playwright reales en MariaDB aislada — 2026-12-14

El servidor Laravel temporal se inició con PHP 8.3.37 y variables de proceso para el esquema aislado preexistente, sin editar `.env`; se detuvo y el puerto quedó libre. Pasaron la integración de transferencia/reversión PEN/USD (**1/1**) y el flujo comercial amplio de onboarding, compras, ventas, obligaciones, tesorería, conciliación y reportes (**1/1**). Los fixtures se retuvieron en la base de pruebas; no hubo migraciones ni escrituras en `camdix_erp`.

También pasó `laravel-platform-integration.spec.js` (1/1) con una empresa de prueba nueva y un operador sintético, con contraseña aleatoria mantenida solo en memoria/proceso. Al finalizar se desactivó el operador y se revocaron sus tokens; la suspensión y auditoría de la empresa ficticia permanecen como fixtures. No se leyó `.env`. Las nueve pruebas concurrentes InnoDB también pasaron en esta etapa.

## Auditoría de dependencias — 2026-12-14

Composer audit no detectó advisories en las dependencias bloqueadas; `npm audit --audit-level=high` informó cero vulnerabilidades. La herramienta global Composer 2.8.12 está atrasada y su actualización a 2.11.4 no pudo escribir en su directorio protegido; permanece pendiente actualizarla sin alterar el lockfile del ERP. Fuente oficial: https://getcomposer.org/changelog/2.11.4.

## Mejora del preflight de dependencias — 2026-12-14

Completado: `scripts/auditar-dependencias.ps1` cubre `backend/composer.lock`, `backend/package-lock.json` y `frontend/package-lock.json`, ejecutando Composer PHAR con el PHP oficial 8.3.37. Auditoría: cero advisories Composer y cero vulnerabilidades en ambas auditorías NPM. Preflight integral aprobado: backend **361/4.439**, frontend **25/25**, Playwright **149 aprobadas / 3 integraciones reales optativas omitidas**, Pint, ESLint, Vite, auditoría de bundle y checks Git. No hubo cambios de dependencias, migraciones ni accesos de escritura a MariaDB.

Pendiente: actualizar Composer global 2.8.12 mediante una instalación que tenga permisos adecuados o usar una copia oficial verificada. Siguiente: seguir indicadores/reportes con APIs existentes y verificar el Catálogo SUNAT 03 desde un artefacto oficial completo; no convertir este preflight en certificación de producción.

## NPM backend también auditado por CI — 2026-12-14

Completado: el job Node del workflow `.github/workflows/ci.yml` ejecuta `npm audit --audit-level=low` en `backend/` además de `frontend/`, con pruebas de contrato para evitar que se retire una de las dos auditorías. PHPUnit **362/4.441**, frontend **25/25**, Playwright **149 aprobadas / 3 integraciones MariaDB omitidas**, Pint, ESLint, build y bundle audit aprobados. Esto verifica localmente el contrato del workflow, pero no afirma que GitHub lo haya ejecutado remotamente. Sin migraciones ni cambios de dependencias.

Siguiente: mantener el preflight antes de releases y continuar trabajo funcional ya respaldado por API. La edición del catálogo SUNAT vigente, accesibilidad manual, restauración y decisiones comerciales pendientes siguen sin verificarse o requieren definición externa.

## Preparación electrónica: declarar pendiente el Catálogo SUNAT 03 — 2026-12-14

Se añadió al diagnóstico de preparación electrónica un bloqueo explícito mientras no se verifique y versione el artefacto oficial vigente del Catálogo SUNAT 03 aplicable a CPE. La pantalla muestra ese estado. El endpoint sigue siendo de solo lectura y conserva una única CxC; no genera XML ni realiza emisión/transmisión fiscal.

Verificación local: PHPUnit **362 pruebas / 4.442 aserciones**, frontend **25/25**, Playwright **149 aprobadas / 3 omitidas por opt-in de integración real**, Pint, ESLint, build Vite, auditoría del bundle y `git diff --check` aprobados. Sin migraciones ni escrituras en MariaDB. Se mantienen las estimaciones ERP **67%** / MVP navegable **95%**. Próximo: avanzar flujos con contratos confirmados; verificar el catálogo oficial cuando el artefacto completo esté accesible y mantener pendiente la revisión manual con lector de pantalla.

Comprobación web posterior: la página de orientación de SUNAT enumera el Catálogo 03 y ofrece un PDF de detalle; la solicitud directa a ese artefacto expiró. La guía UBL 2.1 consultada informa formato y ejemplos, insuficientes para tratarla como catálogo completo vigente. El estado de preparación fiscal permanece bloqueado hasta obtener el artefacto íntegro.

Preflight local del 2026-12-14: MariaDB 10.4.32 en `camdix_erp`; `migrate:status` devolvió **53 Ran / 0 Pending**. Fue una verificación de solo lectura; no se aplicó DDL ni se alteraron datos.

Comprobación de motor: `information_schema.TABLES` devolvió **87 tablas base, todas InnoDB**. Esto es una verificación del motor de las tablas presentes, no una revisión exhaustiva de todas las restricciones ni reemplaza los ensayos de concurrencia ya registrados.

También se cotejaron las guías de instalación/desarrollo local con los scripts y manifests actuales. Los comandos documentados coinciden con PHP 8.3.37, Composer PHAR, lockfiles de NPM y preflight del lanzador; `setup` no aplica migraciones ni altera `.env`. `-CheckOnly` pasó. Sin cambios documentales porque no se encontró divergencia.

## Prueba de aislamiento de pagos a proveedores — 2026-12-14

Se cubrió en Feature el intento de aplicar un pago de A a una cuenta/cuota de B. El API lo rechaza con 422 y revierte la operación completa: sin pago, aplicación ni movimiento de caja/banco, y la cuenta de B conserva su saldo. Suite PHP 8.3.37: **363 / 4.457**; prueba dirigida **1 / 15**; Pint y `git diff --check` aprobados. No hubo cambios en producción ni MariaDB. SQLite verifica rollback y aislamiento de la solicitud, no concurrencia InnoDB.
## Diferencia cambiaria en pagos CxP — 2026-12-14

Completada prueba Feature que cancela una obligación de proveedor en USD usando un tipo de cambio de pago distinto al tipo histórico de la factura. Confirma equivalentes base, diferencia realizada de S/ 1.50, saldo cero y consistencia con el informe de antigüedad; no requirió cambios en servicios ni esquema.

Verificación con PHP 8.3.37: PHPUnit dirigida 1/13 y suite completa 364/4.470; Pint y `git diff --check` aprobados. No se ejecutaron migraciones, no se accedió a MariaDB y no se validó concurrencia.

Siguiente: avanzar solo en recorridos sustentados por contratos actuales. La descarga/versionado del Catálogo SUNAT 03 y la revisión manual de accesibilidad siguen pendientes; reembolsos, aprobación financiera y facturación de varias órdenes CxP requieren definición de negocio.
## Cobertura adicional de pagos CxP PEN/USD — 2026-12-14

Añadida una prueba API de pago en PEN aplicado a una deuda USD. Confirma tipo de cambio histórico de la factura, separación de `importe_operacion` y `importe_cuenta`, equivalentes base y diferencia cambiaria. Se suma al caso USD/USD con tasas de factura y pago distintas.

PHPUnit: dirigida 1/12 y suite 365/4.482; Pint y `git diff --check` aprobados. Sin cambios de backend productivo, migraciones ni escrituras en MariaDB.

El archivo enlazado por la página oficial de orientación SUNAT para el detalle de Catálogo 03 continúa inaccesible desde este entorno. La resolución SUNAT de 2023 sobre otro anexo menciona UN/ECE Rec. 20 Rev. 13, evidencia insuficiente para afirmar la lista CPE íntegra; el bloqueo se mantiene. Continuar mejoras verificables sin usar copias de terceros como base de validación fiscal.
## Reversión FX de pago CxP y estado del Catálogo 03 — 2026-12-14

Añadida prueba de reversión de pago CxP USD con diferencia cambiaria: mantiene el movimiento original, registra reversión compensatoria idempotente con su tasa y diferencia, y vuelve a mostrar el saldo pendiente. Se complementa con pruebas de pagos USD/USD a tasas distintas y PEN/USD.

Verificación: PHPUnit dirigida 1/19 y suite completa **366/4.501** con PHP 8.3.37; Pint y `git diff --check` aprobados. Sin migraciones ni escrituras MariaDB.

La página oficial de orientación SUNAT enlaza el PDF que contiene el detalle de Catálogo 03, pero no fue accesible por este entorno; la referencia oficial de Rec. 20 Rev. 13 hallada en una resolución de 2023 aplica a otro anexo y no es sustituto suficiente para CPE. Se mantiene el bloqueo. Próximo: trabajar solo en contratos conocidos hasta poder verificar el artefacto completo; siguen requiriendo definición de negocio reembolsos, aprobación financiera y facturas proveedor que consoliden varias órdenes.

## Reversión de pago visible en la ficha de tesorería — 2026-12-14

Completado: la ficha incluye fecha, motivo, tipo de cambio entre las monedas involucradas y diferencia cambiaria en moneda base al consultar la reversión persistida. No altera los importes originales. E2E dirigida 1/1; Playwright completa 150 aprobadas / 3 omitidas; frontend 25/25, ESLint, build y `git diff --check` aprobados. Backend vigente: 366/4.501, Pint aprobado.

Siguiente: mejorar un reporte o vista de tesorería sobre datos y contratos ya existentes, con cobertura de permisos, moneda, aislamiento y accesibilidad. Mantener bloqueados reembolsos/políticas de aprobación pendientes; no afirmar emisión fiscal mientras el Catálogo SUNAT 03 íntegro no esté verificado.

## Concurrencia al aplicar un pago CxP a varias facturas — 2026-12-14

Completado y comprobado con MariaDB 10.4.32/InnoDB en el esquema aislado preexistente `camdix_erp_concurrency_test_20261207_102010` (53 migraciones aplicadas). Dos procesos con conexiones independientes intentaron aplicar el mismo pago a dos facturas: un grupo completo fue aceptado, el otro rechazado y quedaron PEN 20.00 sin aplicar. La corrida integral de liquidaciones pasó en sus tres escenarios CxC/CxP/multifactura con seis conexiones. Los fixtures se conservaron; no se ejecutaron migraciones ni escrituras en `camdix_erp`. El esquema de prueba acumula fixtures y requiere una futura política explícita de mantenimiento, sin limpieza automática.

## Reintento de consultas de tesorería en el dashboard — 2026-12-14

Completado: los errores transitorios de saldos de caja/banco, antigüedad CxC/CxP y vencimientos próximos muestran controles de reintento accesibles. E2E verifica el estado de error y la recuperación de los tres endpoints, sin cambio de permisos, contrato API o esquema. Verificación: Playwright 150 aprobadas / 3 integraciones reales omitidas, pruebas unitarias frontend 25/25, ESLint y Vite aprobados. Próximo: una tarea de reporte respaldada por API disponible; mantener el Catálogo SUNAT 03 bloqueado hasta poder obtener la fuente íntegra.

## Recuperación de cuotas en el formulario de pago — 2026-12-14

Completado: si falla la consulta de cuentas/cuotas del proveedor o cliente, el formulario muestra un reintento accesible y reutiliza el tercero actual para consultar de nuevo desde la primera página. E2E prueba un 503 seguido de recuperación y confirma que el request no envía `empresa_id`. Verificación global: unitarias frontend 25/25, Playwright 151 aprobadas / 3 integraciones optativas omitidas, ESLint y build aprobados. No cambia la API ni el esquema.

## Reintento de validación del borrador de cuota — 2026-12-14

Completado: cuando falla la lectura individual de una cuenta desde el cronograma, el formulario permite revalidar antes de registrar el cobro/pago y no desbloquea el envío mientras falte una respuesta válida del servidor. E2E simula error y recuperación sin crear operaciones. Playwright completa **152 pruebas** y omite las 3 integraciones Laravel/MariaDB optativas; unitarias **25/25**, ESLint y build pasan. La primera suite reportó una espera móvil ambigua preexistente; el selector se restringió a su panel y la suite completa repetida pasó.

## Recuperación de filtros del Kardex — 2026-12-14

La pantalla del Kardex permite reintentar la carga conjunta de almacenes y productos tras un error transitorio. Mantiene los selectores deshabilitados hasta recuperar ambas listas y no envía `empresa_id`. La cobertura E2E comprueba el error, bloqueo y recuperación. Verificación: frontend 25/25, Playwright 153 aprobadas / 3 integraciones reales optativas omitidas, ESLint, build Vite y `git diff --check`; backend no cambió y su suite vigente permanece en 366/4.501.

Siguiente tarea técnica: recorrer otros filtros y consultas asíncronas de reportes en busca de errores recuperables no cubiertos; continuar sin alterar políticas comerciales pendientes.

## Recuperación segura del catálogo tributario — 2026-12-14

El editor de afectaciones tributarias no debe permitir reemplazar el catálogo completo si falla la consulta inicial. Se comprobó que el `PUT` almacena el JSON entero; el frontend exige una carga satisfactoria para el token actual, muestra un reintento accesible y bloquea las escrituras hasta recuperar el catálogo. E2E dirigida 1/1. La verificación integral posterior a los dos cambios de carga terminó con Playwright 155 aprobadas / 3 integraciones optativas omitidas, unitarias 25/25, ESLint y build Vite aprobados. Próximo: continuar con consultas iniciales recuperables y riesgos de escritura incompleta, sin alterar contratos API innecesariamente.

## Reintento de lectura del perfil empresarial — 2026-12-14

Si falla `GET /empresa`, el perfil no muestra formulario ni controles de escritura; un error visible ahora permite reintentar la consulta con el mismo token y contexto. La edición solo aparece tras recuperar los datos. E2E dirigida 1/1; verificación conjunta: Playwright 155 aprobadas / 3 integraciones optativas omitidas, frontend unitarias 25/25, ESLint y build Vite aprobados. Próximo: continuar la revisión de flujos de carga inicial recuperables, priorizando los que puedan iniciar escrituras incompletas o dejar al usuario sin vía de recuperación.

## Bloqueo de administración de series ante fallo de lectura — 2026-12-14

La lectura de `GET /ventas/series` debe concluir antes de ofrecer altas o cambios, porque crear una serie puede cambiar la predeterminada vigente. El panel oculta los formularios/acciones cuando aún no hay una respuesta válida para el token y ofrece reintentar; el servicio backend y su contrato no cambian. E2E dirigida 1/1; integración Playwright completa 156 aprobadas / 3 optativas omitidas, unitarias frontend 25/25, ESLint y build Vite aprobados. Sin cambios de esquema ni datos.

## Cobros y pagos con consulta de vencimientos fallida — 2026-12-14

Decisión de interfaz: después de seleccionar un cliente/proveedor, bloquear el envío del cobro/pago mientras la consulta de sus cuentas y cuotas esté fallida. Mostrar reintento y permitir continuar solo cuando la API entregue una respuesta válida. El saldo sin aplicar sigue permitido tras esa respuesta para soportar anticipos; el objetivo es impedir que un error de lectura cree uno accidentalmente. No cambia contrato API ni modelo financiero.

Cobertura: E2E dirigida de reintento de pago y bloqueo de cobro **2/2**; suite completa Playwright **157 aprobadas / 3 integraciones Laravel/MariaDB optativas omitidas**; frontend unitarias **25/25**, ESLint y build Vite aprobados. Backend sin cambios. Próximo trabajo: continuar la revisión de estados de error previos a operaciones, especialmente consultas que condicionan escrituras financieras o de inventario, respetando la política comercial existente.

## Reversiones de tesorería con sesiones no disponibles — 2026-12-14

Las reversiones manuales de caja y de transferencias deben validar las sesiones abiertas necesarias. Si el `GET /sesiones-caja` falla, el diálogo permite reintentar y conserva bloqueado el `POST`; en transferencias, la recuperación debe entregar sesiones para las dos cajas antes de registrar. No altera el flujo de reversión bancaria ni el contrato del backend.

E2E focalizadas 2/2; suite Playwright **159 aprobadas / 3 integraciones optativas omitidas**, pruebas frontend 25/25, ESLint y build Vite aprobados. Próximo trabajo: continuar buscando estados de error que bloqueen una operación sin ofrecer recuperación en el mismo formulario.

## Carga recuperable de recepción y despacho — 2026-12-14

El modal requiere una respuesta satisfactoria del documento y del catálogo de almacenes antes de habilitar la recepción/despacho. Si una consulta falla, muestra el error, no deja un spinner permanente ni un formulario parcial y ofrece volver a consultar ambas fuentes. La API sigue siendo la autoridad sobre pendientes, stock, almacén y empresa.

E2E dirigida 1/1; Playwright **160 aprobadas / 3 integraciones optativas omitidas**, frontend 25/25, ESLint y build aprobados. Siguiente revisión: otros formularios de inventario dependientes de cargas previas, manteniendo el aislamiento y las validaciones de servidor.

## Recuperación del cumplimiento de servicios ante fallo de lectura — 2026-12-14

El flujo de cumplimiento necesita las dos lecturas: pedido con cantidades pendientes e historial de entregas. Si falla cualquiera, la interfaz ahora bloquea cantidades y escritura, ofrece reintentar y no presenta el error como un pedido sin servicios. Después de confirmar, descarta el snapshot anterior hasta recuperar el estado actualizado, incluso si falla esa lectura posterior.

E2E dirigida 1/1 cubre error inicial, registro exitoso, fallo de actualización y estado recuperado sin repetir la operación; suite Playwright **161 aprobadas / 3 integraciones optativas omitidas**, frontend 25/25, ESLint y build aprobados. Siguiente: revisar otros formularios operativos que calculen cantidades disponibles desde lecturas previas.

## Facturas de proveedor: lecturas previas a escribir

Antes de registrar o editar un borrador, el frontend debe terminar todas las lecturas de órdenes y recepciones, además del borrador/orden en modo edición. Un error no puede dejar visibles cantidades o selecciones antiguas ni habilitar el guardado; debe permitir recuperar la carga y reanudar con datos actuales.

E2E dirigida 1/1 comprueba invalidación de una orden previamente seleccionada, bloqueo del `POST` y reintento vacío. Verificación integral vigente: Playwright **162 aprobadas / 3 integraciones reales optativas omitidas**, frontend unitarias 25/25, ESLint y build Vite aprobados. Próxima tarea: auditar `DocumentoFinancieroVentaPage` con el mismo criterio de dependencias previas a la confirmación de CxC.

## Documentos financieros de venta: apertura segura

La emisión exige cargar los pedidos facturables antes de presentar el formulario. Cada apertura descarta las cantidades previas; una falla bloquea la confirmación y permite reintentar. Al seleccionar un pedido se debe recargar en conjunto su detalle y documentos anteriores para calcular el saldo, mientras el servidor valida cantidades, empresa e idempotencia.

E2E dirigida 1/1 prueba snapshot anterior, fallo de pedidos, bloqueo y reintento limpio. Playwright completa **163 aprobadas / 3 integraciones reales optativas omitidas**, unitarias 25/25, ESLint y build Vite aprobados. Próxima tarea: verificar el comportamiento de error de carga del detalle/documentos ya emitidos de pedido y su recuperabilidad antes de escribir CxC.

## Recuperación de la selección de pedido al emitir CxC

Si la consulta del pedido o de sus documentos financieros anteriores falla, conservar el ID seleccionado para recuperación, pero quitar el snapshot del pedido y sus cantidades. No mostrar la acción de confirmar hasta que ambas consultas terminen correctamente. El reintento debe repetir las dos lecturas juntas; la API mantiene la validación final e idempotencia.

E2E dirigida 1/1 verifica error, ausencia de cantidades/confirmación/POST y recuperación. Playwright completa **164 aprobadas / 3 integraciones optativas omitidas**; frontend unitarias 25/25, ESLint y build Vite aprobados. Próxima revisión: continuar la auditoría de fallos de lectura que preceden a confirmaciones comerciales.

## Facturas de proveedor: recuperación del detalle de la orden

Tras elegir una orden, la interfaz limpia sus líneas antes de consultar las recepciones. Si el detalle falla, debe dejar vacío el conjunto de líneas y ofrecer reintento para la misma orden; no enviar el borrador hasta que haya un detalle cargado correctamente.

E2E dirigida 1/1 cubre fallo, bloqueo del POST y recuperación. Playwright completa **165 aprobadas / 3 integraciones reales optativas omitidas**, frontend unitarias 25/25, ESLint y build Vite aprobados. Próxima tarea: continuar la revisión de lecturas que habilitan escrituras comerciales/financieras y reflejar los resultados en el plan del MVP.

## Verificación de la etapa de lecturas y seguridad de dependencias

Validación de regresión con PHP 8.3.37 y SQLite en memoria: **366 pruebas / 4.501 aserciones**. Composer audit y NPM audit de los lockfiles de backend y frontend no reportaron vulnerabilidades. La auditoría del bundle verificó 13 archivos de texto y 2 assets. Estas verificaciones no sustituyen la revisión de dependencias al desplegar ni las pruebas MariaDB/InnoDB; no se alteró el esquema ni se tocó la base local.

## Reportes por fecha local de empresa — 2026-12-14

La integración MariaDB aislada reveló que varios reportes/listados comparaban timestamps UTC con fechas de negocio locales. Antigüedad/vencimientos, facturas confirmadas, notas internas y sesiones de caja ahora convierten periodos inclusivos empresariales a intervalos UTC semiabiertos; facturas presentan su fecha local de reconocimiento. Sin cambios de esquema. PHPUnit: **368 pruebas / 4.526 aserciones**; filtros locales dirigidos: **2/2 / 24 aserciones**; integración real: **1/1**; Pint aprobado. El único filtro restante detectado sobre `created_at` es la auditoría global de plataforma y requiere documentar la zona horaria propia del portal. Después, continuar la preparación comercial pendiente.

## Auditoría global de plataforma en UTC — 2026-12-14

El historial global de plataforma carece de empresa asociada, por lo que sus filtros inclusivos usan días UTC y límites semiabiertos. La interfaz declara UTC en los filtros y presenta las fechas en UTC con su zona visible. La prueba E2E verifica el instante ISO además de la etiqueta, sin depender del formato regional de reloj.

Verificación final: PHPUnit **369 pruebas / 4.532 aserciones**; Playwright **165 aprobadas / 3 integraciones reales optativas omitidas**; frontend unitarias **25/25**; ESLint, build Vite y Pint aprobados; E2E focalizada **1/1**. Una primera aserción E2E fijada al formato de 24 horas se ajustó al instante semántico; la regresión completa repetida terminó sin fallos. No se ejecutaron migraciones ni escrituras MariaDB. Siguiente trabajo: completar pendientes de preparación y experiencia accesible con alcance verificable, preservando decisiones fiscales/comerciales que siguen abiertas.

## Preflight local y estado de MariaDB — 2026-12-14

El preflight documentado terminó en verde con PHP 8.3.37: Composer validate/plataforma, Pint, PHPUnit **369/4.532**, frontend **25/25**, Playwright **165 aprobadas / 3 integraciones optativas omitidas**, ESLint, build Vite, auditoría del bundle y checks Git. Auditoría online adicional de Composer y los dos lockfiles NPM sin advisories; no se instalaron ni actualizaron dependencias.

`artisan migrate:status` confirmó **53 Ran / 0 Pending** en la conexión local MariaDB 10.4.32 (`camdix_erp`). No se ejecutaron migraciones ni escrituras de negocio. La auditoría aprendió que `artisan db:show` imprime el usuario de conexión: filtrar esa salida u omitirla en informes. Pendiente: Catálogo SUNAT 03 requiere descargar y verificar el archivo CPE oficial vigente; políticas de reembolsos, aprobación de pagos y consolidación de facturas CxP siguen sujetas a decisión; accesibilidad manual requiere lector/persona.

## Acceso al Catálogo 03 vigente — 2026-12-14

Se volvió a seguir el enlace oficial al XSL anunciado como actualizado el 17-11-2026. La navegación y una descarga directa en memoria recibieron rechazo HTTP 403. No se usaron listados antiguos como si representaran el catálogo vigente y no se modificó la validación del campo SUNAT. Reanudar cuando el artefacto oficial se pueda obtener y verificar; entretanto continuar con los pendientes comerciales que tengan política aprobada.

## Seguridad de cuenta: nombres accesibles — 2026-12-14

Se añadió el escáner de controles accesibles a las E2E de sesiones API, confirmación de revocación, cierre de otras sesiones, ausencia de empresa y cambio/validación de contraseña. E2E dirigida **5/5**, suite Playwright **165 aprobadas / 3 integraciones optativas omitidas**, frontend unitarias **25/25**, ESLint y build aprobados. No cambió lógica de producto ni backend.

`OPERACION_DESPLIEGUE.md` ahora define recorridos manuales reproducibles con teclado y lector de pantalla, incluyendo formularios, errores, tablas y cambio de tenant. La ejecución requiere evaluación humana real y permanece pendiente; no se afirma conformidad WCAG. Próximo trabajo disponible: continuar tareas funcionales cuya política ya esté aprobada y mantener separadas las decisiones comerciales aún abiertas.

## Contraste de seguridad de cuenta — 2026-12-14

El escáner de contraste visible ahora se comparte desde `frontend/e2e/accesibilidad.js` en las pruebas de empresa, plataforma y cuenta. Las vistas de sesiones y contraseña quedaron medidas en tabla, formularios, diálogos y error 422. Se corrigieron pares detectados entre 2.71:1 y 4.17:1 oscureciendo textos en `user-sessions.css` y `user-password.css`.

Verificación: E2E dirigida **5/5**, suite Playwright **165 aprobadas / 3 integraciones optativas omitidas**, unitarias **25/25**, ESLint y build Vite aprobados. El escáner común conservó aprobados los recorridos del portal y pantallas empresariales. La revisión manual con NVDA/lector equivalente sigue pendiente y esta medición no certifica WCAG.

## Seguimiento de caja — 2026-12-15

- [x] Mostrar el efectivo esperado actual en sesiones de caja abiertas, usando movimientos aislados por `empresa_actual` y aritmética decimal exacta.
- [x] Recalcular el importe en servidor al cerrar; la cifra UI es una estimación informativa y no autoridad para contabilizar.
- [x] Verificar API, aislamiento entre empresas, tabla/modal de cierre en E2E real sobre MariaDB aislada.
- [x] Perfilar la memoria de autorización Spatie con el volumen del dataset demostrativo. La caché global agotaba 128 MB; la caché Teams por empresa quedó verificada con E2E real al límite de 128 MB, según la sección «Caché Teams de Spatie».
- [ ] Continuar compatibilidad de tesorería/reportes y mantener las decisiones fiscales/comerciales abiertas como pendientes.
## Caché Teams de Spatie — 2026-12-15

- [x] Medir carga fría contra los datos demo aislados: la caché global de 710 roles/24.050 asignaciones superó el límite PHP de 128 MB.
- [x] Particionar la precarga de roles por empresa activa, vaciar el estado en memoria al cambiar Teams e invalidar versiones de todas las empresas tras cambios de permisos.
- [x] Verificar cambio A/B, `can()`, invalidación global, suite completa y E2E real a 128 MB sobre MariaDB aislada.
- [ ] Repetir la prueba de memoria cuando crezca el volumen del tenant más grande y medir el entorno de despliegue real; el benchmark actual no demuestra capacidad máxima ni concurrencia.
## Regresión general después del ajuste Teams — 2026-12-15

- [x] Playwright de interfaz: 166 aprobadas, 3 integraciones reales opcionales omitidas (169 casos).
- [x] Integración real ejecutada separadamente sobre MariaDB aislada con memory_limit de 128 MB.
- [x] Suite backend 374/4.592, frontend unitario 25/25, ESLint, Vite, Pint y whitespace.
- [ ] Continuar hacia el siguiente pendiente funcional no bloqueado; mantener pendiente el ensayo de memoria con crecimiento futuro del tenant mayor.

## Compuerta integral repetida — 2026-12-15

La compuerta local completa terminó correctamente: PHPUnit **374/4.592**, Pint, frontend **25/25**, Playwright **166 aprobadas / 3 integraciones optativas omitidas**, ESLint, build Vite, auditoría del bundle y controles Git. PHP oficial 8.3.37; Composer validate y requisitos de plataforma aprobados. La compuerta mantuvo SQLite en memoria para PHPUnit y las integraciones MariaDB reales desactivadas; no aplicó migraciones ni escribió en bases de datos. Rama `main`, 219 cambios locales/untracked y cero preparados; no se limpió ni publicó nada.

Continuar el trabajo funcional que no dependa de políticas abiertas. Mantener como pendientes la obtención verificable del Catálogo SUNAT 03 oficial, la evaluación manual de accesibilidad y las decisiones comerciales de reembolsos, aprobación financiera, consolidación CxP y planes SaaS.
## Liquidaciones concurrentes verificadas en MariaDB — 2026-12-15

El arnés existente validó tres carreras con seis conexiones independientes sobre el esquema aislado existente y MariaDB 10.4.32/InnoDB: concurrencia por una cuota CxC, por una cuota CxP y aplicación del mismo pago CxP a dos facturas. Una operación ganó en cada caso y la segunda quedó rechazada, con saldos correctos de PEN 30.00, PEN 30.00 y PEN 20.00. Preflight confirmó 53 migraciones Ran; los fixtures se conservaron, sin limpieza ni migraciones. La base principal no fue objetivo. Próxima etapa: seguir con integración funcional no bloqueada; reembolsos, política SaaS y consolidación CxP continúan requiriendo reglas comerciales.
## Auditoría de dependencias — 2026-12-15

Composer audit y NPM audit de los lockfiles backend y frontend terminaron sin vulnerabilidades reportadas. Se usó PHP 8.3.37; no se instalaron ni actualizaron paquetes. Repetir el control cerca de cada despliegue por la actualización continua de los avisos.
## Catálogo SUNAT 03: acceso oficial reintentado — 2026-12-15

La página oficial Guías y Manuales CPE lista los archivos de Reglas de Validación del 25/11/2026 y XSL 2.1 del 17/11/2026. Los dos enlaces descargables devolvieron HTTP 403 desde navegador web y GET con user agent/referer; no hay contenido verificable para versionar. Se conserva la validación de formato actual y no se afirma pertenencia al catálogo ni cumplimiento fiscal. Reintentar cuando el documento oficial sea accesible o el usuario lo proporcione.
## Completado: coherencia UI/API y CRUD de sucursales — 2026-12-15

Se completaron el limite inclusivo de 366 dias para reportes/vencimientos, la visibilidad de medios de pago con `bancos.ver` y el CRUD de sucursales con permisos y contexto empresarial. Las validaciones completas de la etapa actual estan en `PROGRESO.md`. No se crearon migraciones ni se escribio en MariaDB.

Las reversiones de cobro, pago, movimiento manual y transferencia conservan idempotencia por empresa y devuelven 409 si una clave de reversion se intenta reutilizar con otro origen. Reembolsos, politicas SaaS y otras reglas comerciales pendientes no se deben inferir.
## Estado de conectividad y siguiente revisión comercial

- [x] Sustituir el indicador estático por comprobaciones autenticadas a `/api/auth/me`, con estados accesibles, reintento, recuperación al volver a la pestaña y protección contra respuestas de sesiones anteriores.
- [x] Cubrir desconexión 503 y recuperación con Playwright; mantener autenticación y endpoint existentes.
- [x] Añadir snapshots aditivos de emisor/receptor al documento financiero de venta y de proveedor a la factura confirmada.
- [x] Fotografiar código de unidad desde cotización/pedido y propagarlo a documentos financieros confirmados. La preparación usa snapshots y reporta registros históricos incompletos sin consultar fichas actuales.
- [x] Cubrir persistencia e inmutabilidad mediante pruebas Feature; suite completa PHP 8.3: 377/377, 4.651 aserciones; Pint aprobado.
- [x] Revisar SQL con `migrate --pretend` en MariaDB 10.4.32 y confirmar estado `Pending`; no aplicar la migración sin respaldo y autorización local.
- [ ] Mantener la emisión fiscal deshabilitada hasta verificar el Catálogo SUNAT 03 oficial, el mapeo tributario y el flujo completo.

Completado el 2026-12-15: límite inclusivo de 366 días en reportes/vencimientos y visibilidad de medios de pago con `bancos.ver`. Suite frontend: 26 unitarias, 168 Playwright aprobadas y 3 integraciones reales optativas omitidas; ESLint y build aprobados.

Completado el 2026-12-15: CRUD de sucursales conectado con `empresa_actual`, permisos API `sucursales.*`, alta/edicion/baja logica y E2E de aislamiento del payload. Backend completo: 377 pruebas / 4.638 aserciones; prueba Playwright dirigida: 2/2. Requiere provision explicita de permisos en empresas existentes; consultar AGENTS.md antes de operar tenants existentes.

## Verificación local y migración de snapshots — 2026-12-16

- [x] Clasificar `camdix_erp` por conteos agregados antes del respaldo: sin usuarios, empresas, terceros ni documentos comerciales/financieros; solo historial de migraciones y catálogo de permisos.
- [x] Respaldar con `mysqldump` de XAMPP en `D:\CAMDIX-ERP\backups`, registrar tamaño/hash y restaurar en un esquema local único aislado. No sobrescribir ni borrar respaldos o esquemas existentes.
- [x] Aplicar únicamente la migración aditiva `2026_12_15_130000_add_snapshots_fiscales_a_ventas_y_facturas_proveedor`; 54 migraciones `Ran`, ninguna `Pending`, 15 columnas nuevas nullable verificadas.
- [x] Ejecutar PHPUnit (377/377, 4.651 aserciones), frontend unitario (26/26), Playwright (171 aprobadas, 3 integraciones optativas omitidas), ESLint, build, Pint y `git diff --check`.
- [ ] Obtener y verificar el artefacto oficial vigente del Catálogo SUNAT 03 y completar el mapeo fiscal; mantener deshabilitada la emisión electrónica real hasta entonces.
- [ ] Evaluar manualmente accesibilidad con tecnología asistiva antes de producción.
- [ ] Definir políticas de negocio pendientes para reembolsos, consolidación CxP y planes/suscripciones SaaS; no inferir reglas contables o comerciales.
- [x] Documentar y revisar el procedimiento de diagnóstico y recuperación autorizada para empresas existentes sin administrador válido. La recuperación sigue sin implementarse y requiere un flujo explícito, auditado y transaccional; no se repara ningún tenant automáticamente.

Avance referencial: ERP **68%**, MVP navegable **96%**; son estimaciones de cobertura funcional, no de preparación productiva. Los adjuntos oficiales CPE devolvieron HTTP 403 el 2026-12-16, así que la emisión fiscal sigue deshabilitada. Próximo trabajo técnico no bloqueado: continuar el endurecimiento de integración API/UI y volver a verificar los recursos oficiales cuando estén accesibles.

## Parche de dependencias Symfony y auditorías — 2026-12-16

- [x] Actualizar de forma dirigida seis componentes Symfony `7.4.26` → `7.4.27` tras verificar compatibilidad, resolución seca y los advisories oficiales; no actualizar otros paquetes.
- [x] Composer audit y auditorías NPM de backend/frontend sin vulnerabilidades; Composer manifest y requisitos de plataforma válidos con PHP 8.3.37.
- [x] Repetir la suite backend con el framework parcheado: 377 pruebas y 4.651 aserciones; Pint y `git diff --check` aprobados.
- [x] Confirmar build/lint/unitarias y Playwright del frontend ya ejecutados en esta etapa: 26 unitarias, 171 E2E aprobadas, 3 integraciones optativas omitidas.

El parche de dependencias no aumenta la cobertura funcional. Se conserva ERP **68%** / MVP navegable **96%**. Pendientes: Catálogo SUNAT 03 accesible y verificado (emisión deshabilitada mientras tanto), accesibilidad manual, políticas comerciales abiertas y recuperación administrativa controlada.

## Integración de Laravel/React/MariaDB y cierre operativo local — 2026-12-16

- [x] Respaldar y restaurar el esquema aislado de E2E antes de aplicar allí la migración aditiva de snapshots; conservar ambos esquemas y sus fixtures.
- [x] Ejecutar las tres integraciones reales `laravel-integration.spec.js`, `laravel-treasury-fx.spec.js` y `laravel-platform-integration.spec.js` con Laravel, UI React/Vite, Sanctum y MariaDB 10.4.32/InnoDB: 3/3 aprobadas. No usar `camdix_erp` como destino E2E.
- [x] Verificar concurrencia InnoDB real, con conexiones independientes, para salida de inventario, egreso tesorería y numeración de cotización; resultados serializados y fixtures retenidos.
- [x] Preparar y probar `iniciar-camdix.ps1`, incluyendo preflight seguro, inicio integrado y detención con Ctrl+C; API `/up` y React respondieron HTTP 200.
- [x] Ejecutar PHPUnit (377/377, 4.651 aserciones), frontend unitario (26/26), Playwright (171/174; tres integraciones omitidas por el modo normal y ejecutadas aparte con MariaDB), ESLint, Vite build, Pint, Composer validate/platform/audit, NPM audit de ambos lockfiles y `git diff --check`.
- [ ] Implementar reembolsos financieros parciales/totales vinculados a cobros/pagos, con límite acumulado, idempotencia, movimiento compensatorio e integración UI. La regla aprobada los separa de devoluciones de inventario.
- [ ] Implementar planes Básico/Profesional/Empresarial, periodo de prueba configurable de 15 días, ciclos mensual/anual, activación/renovación manual auditada, restricciones de escritura vencida en API y UI, y lectura/exportación autorizada.
- [ ] Preparar un esquema de demostración aislado con datos ficticios integrales y un método seguro para que el usuario obtenga acceso; no insertar datos demo en `camdix_erp`.
- [ ] Completar evaluación manual de accesibilidad con lector de pantalla y teclado/voz, además de las comprobaciones automatizadas ya existentes.
- [ ] Mantener la emisión fiscal real deshabilitada hasta verificar la última descarga oficial SUNAT del Catálogo 03, reglas/XSL, mapeos tributarios y pruebas end-to-end aplicables.

Los pasos anteriores verifican integración técnica y arranque local, pero no terminan los flujos nuevos de reembolsos/suscripciones ni la preparación del entorno demostrativo. Avance referencial: ERP **68%** / MVP navegable **96%**; el segundo mide cobertura de navegación existente, no cumplimiento de todos los procesos acordados ni aptitud de producción. No modificar datos de otras bases ni limpiar fixtures de las pruebas.

## Continuación de cierre del MVP — 2026-12-16

- [x] Integrar reembolsos financieros idempotentes, parciales o totales sobre el saldo no aplicado, vinculados a cobros/pagos y con asiento compensatorio inmutable sin efecto de inventario. Migración aditiva aplicada localmente tras respaldo y restauración comprobada.
- [x] Verificar competencia entre dos conexiones MariaDB/InnoDB para evitar reembolsos concurrentes superiores al importe disponible; preservar fixtures de la base aislada.
- [x] Repetir suite backend (381/381; 4.737 aserciones), frontend (26/26), ESLint, build, Playwright UI (172 aprobadas / 3 integraciones optativas omitidas), Pint y `git diff --check`.
- [x] Repetir dos E2E reales React/Laravel/MariaDB; el E2E del portal SaaS queda sin repetición en este cierre porque requiere credenciales de operador de prueba que no están provisionadas. Su último resultado registrado es aprobado.
- [ ] Implementar suscripciones: catálogo de planes Básico/Profesional/Empresarial, periodo configurable de prueba de 15 días, precios/límites, ciclos mensual/anual, activación y renovación manual auditada, modo de lectura vencido y bloqueo de escritura en middleware/API y UI.
- [ ] Resolver el tratamiento contable de reembolsos sobre importes ya aplicados, revirtiendo aplicaciones y reabriendo saldos de manera trazable y transaccional; no ampliar el límite actual del saldo no aplicado antes de implementarlo.
- [ ] Preparar y verificar instancia de demostración aislada, con datos completamente ficticios y un flujo seguro para obtener acceso; nunca cargarla en `camdix_erp`.
- [ ] Completar evaluación manual de teclado/lector de pantalla. Mantener la emisión CPE deshabilitada hasta validar el catálogo vigente, reglas y artefactos oficiales de SUNAT.

Los respaldos locales autorizados y restauraciones de comprobación se ubicaron fuera del repositorio. La base principal solo recibió la migración aditiva de reembolsos tras clasificación agregada y respaldo restaurable; no se borraron datos ni fixtures. Avance sigue en ERP **68%** / MVP navegable **96%**, métricas de cobertura funcional. El MVP no está completo ni listo para producción.

## Cierre local integrado y suscripciones SaaS — 2026-12-16

- [x] Aplicar la migración aditiva de suscripciones en la base local vacía de empresas y en el esquema E2E aislado, sin modificar migraciones previas ni ejecutar comandos destructivos.
- [x] Verificar respaldo/restauración del esquema E2E antes de migrar y conservar el dump/restauración fuera del repositorio.
- [x] Implementar periodos de prueba configurables, planes y precios mensuales/anuales, auditoría, activación/renovación manual idempotente y modo de solo lectura aplicado en API y UI.
- [x] Añadir búsqueda de empresa en el panel de suscripciones, probar interfaz y ciclo real React/Laravel/MariaDB con fixtures sintéticos.
- [x] Ejecutar tres E2E reales y concurrencia InnoDB para inventario, tesorería y numeración; verificar que las migraciones no tengan pendientes en las dos bases locales revisadas.
- [x] Ejecutar PHPUnit 386/386 (4.804 aserciones), frontend unitario 26/26, Playwright 174 aprobadas/3 integraciones optativas omitidas, ESLint, build, Pint, auditorías Composer/npm, auditoría del bundle y `git diff --check`.
- [ ] Implementar la reversión proporcional de aplicaciones para reembolsos sobre cobros/pagos ya aplicados, con reapertura correcta de deuda y movimiento financiero compensatorio.
- [ ] Definir y aplicar enforcement de límites de plan (usuarios, sucursales y capacidades) usando snapshots vigentes, sin afectar lectura/exportación.
- [ ] Preparar un esquema demo independiente con procesos integrales y provisión de acceso por flujo interactivo; no guardar ni publicar credenciales demostrativas.
- [ ] Completar evaluación humana de accesibilidad con teclado y NVDA/lector equivalente.
- [ ] Verificar el Catálogo 03, reglas y artefactos oficiales vigentes de SUNAT antes de activar emisión fiscal; no bloquear el MVP administrativo mientras las fuentes no sean accesibles.
- [ ] Planificar preparación de producción, restauración cifrada, secretos, TLS/CORS, monitorización y aceptación operativa; no se ha desplegado ni publicado.

ERP **68%**, MVP navegable **96%**. Las cifras miden cobertura aproximada; permanecen pendientes financieros y de operación que impiden marcar el MVP como terminado.
## Cierre técnico local del MVP — 2026-12-16

- [x] Implementar reembolsos parciales/totales de cobros y pagos aplicados o no aplicados, con reversión inmutable de aplicaciones, reapertura de cuotas, movimiento compensatorio, idempotencia y control concurrente InnoDB.
- [x] Aplicar y verificar límites configurables de planes en backend: miembros, sucursales, almacenes, productos, documentos mensuales y módulos habilitados; preservar datos al reducir límites.
- [x] Preparar la instancia demo independiente `camdix_erp_demo_20261216_d4388109`, con datos ficticios y credenciales temporales DPAPI fuera de Git; documentar inicio y recorridos.
- [x] Ejecutar pruebas backend/frontend, suite Playwright, las tres E2E reales Laravel/React/MariaDB y ensayos de concurrencia InnoDB de inventario, tesorería, numeración, reembolsos y límites SaaS; confirmar que las altas simultáneas respetan el tope, aíslan la empresa vecina y bloquean escrituras con suscripción vencida.
- [x] Confirmar 57 migraciones aplicadas y cero pendientes en base local, demo y esquema dedicado de concurrencia; respaldar y verificar restaurabilidad antes de aplicar el DDL aditivo al esquema de concurrencia.
- [x] Añadir manual breve de usuario y guía de demo; consolidar operación local y estado del código en AGENTS/PROGRESO/OPERACION.
- [ ] Completar revisión manual de accesibilidad con teclado y lector de pantalla, incluyendo NVDA u otro equivalente.
- [ ] Verificar artefactos oficiales SUNAT vigentes, catálogo/mapeo tributario y validaciones antes de habilitar emisión fiscal. La emisión real permanece apagada.
- [ ] Completar preparación de producción: dominios/TLS/CORS, almacenamiento de secretos, RPO/RTO, respaldos cifrados, restauración ensayada, monitoreo y aceptación operativa.

Cierre técnico local: **388/388 pruebas backend y 4.852 aserciones; 26/26 pruebas frontend; 175 Playwright aprobadas y 3 integraciones omitidas en la suite ordinaria, ejecutadas aparte y aprobadas 3/3 contra MariaDB; concurrencia InnoDB de inventario/tesorería/numeración/reembolsos/límites SaaS aprobada; el ensayo SaaS aceptó una alta simultánea, rechazó la excedente, mantuvo el aislamiento y bloqueó escritura vencida (403); ESLint, Vite build, Pint y `git diff --check` aprobados.** El demo inicia desde PowerShell mediante `.\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'` después del preflight. Se crearon commits locales organizados y la etiqueta `v0.1.0-rc.1`; no se hizo push. La aceptación manual queda pendiente.

Avance referencial: ERP **70%**, MVP navegable **98%**. El porcentaje representa cobertura funcional técnica, no aceptación manual del usuario ni aptitud productiva. Próxima tarea concreta: realizar la revisión manual con lector de pantalla y registrar observaciones; luego cerrar las verificaciones SUNAT externas y el checklist de producción sin habilitar emisión fiscal real.

## Reanudación del plan maestro: trazabilidad de reservas y almacenes — 2026-12-17

Esta sección es el estado vigente y corrige como histórico los pendientes anteriores que ya fueron implementados.

- [x] Completar las pruebas de niveles de stock y mantener sus límites informativos separados de existencias y kardex.
- [x] Persistir la asignación física de reservas a lotes y series, seleccionar FEFO/FIFO sin cambiar promedio ponderado, reservar series individualmente, liberar asignaciones con eventos inmutables y despachar exactamente la identidad reservada. La interfaz muestra las asignaciones y admite la reserva de artículos trazables.
- [x] Mantener el rechazo de lotes vencidos/en cuarentena, aislamiento multiempresa, permiso y motivo para selección manual, stock físico separado de disponible, y precisión decimal transaccional.
- [x] Hacer idempotente el traslado inmediato mediante UUID y hash del payload usando `operaciones_inventario_idempotencias`; comprobar repetición exacta, conflicto por payload distinto, rollback y origen del movimiento de series.
- [x] Completar historial API y pantalla React de traslados, filtrado/paginación por empresa activa, respuesta 404 entre tenants y exclusión de claves de idempotencia en serialización.
- [x] Verificar transferencia combinada de lote/serie y vínculo al movimiento original; comprobar atomicidad, rollback, reintento exacto y conflicto por payload.
- [x] Ejecutar PHPUnit completo: **433/433, 5.376 aserciones**; frontend unitario **26/26**, ESLint y Vite build aprobados; Playwright ordinario **188 aprobadas / 8 integraciones reales omitidas**; E2E React/Laravel/MariaDB de traslados **1/1**. La concurrencia InnoDB con dos procesos/conexiones independientes para el mismo UUID pasó con una operación, dos movimientos y un registro de idempotencia.
- [ ] Aplicar `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php` a las bases locales autorizadas tras respaldo y restauración verificados. La migración está `Pending` en la base principal, demo y esquema aislado de concurrencia. La revisión automática rechazó el comando compuesto de respaldo/restauración (“Rejected by policy”); no se crearon copias ni se ejecutó DDL en esta etapa.
- [ ] Con la migración aplicada, repetir la E2E de reservas trazables y la carrera InnoDB de dos reservas para el mismo lote FEFO/serie; además, validar traslados de lotes/series contra el esquema MariaDB actualizado. SQLite confirma reglas y rollback, no la concurrencia de motores reales.
- [ ] Diseñar una fase de traslado en tránsito/recepción si la operación requiere despacho y recepción separadas; la implementación actual es un traslado inmediato atómico. No cambiar el flujo hasta documentar estados, cancelación y tratamiento de diferencias de recepción.

### Decisiones funcionales de inventario y fabricación

- El control de lotes, series y vencimientos se configura por producto. FEFO selecciona lotes con vencimiento y FIFO los demás; ambos ordenan la selección física y no cambian el promedio ponderado móvil ni la política de valoración existente. Empates siguen un orden estable por identificador.
- Productos vencidos se bloquean para venta y consumo productivo; devoluciones, cuarentena y baja autorizada conservan trazabilidad. La selección manual exige permiso y motivo auditado. El lote requiere código; el vencimiento es obligatorio cuando el control del producto lo exija. Series únicas por empresa/producto se mueven individualmente y solo admiten unidades enteras. Alertas iniciales de 30/60/90 días quedan configurables.
- No se inventan lotes/series para saldos anteriores: la transición histórica exige conteo real, autorización, motivo, idempotencia y conciliación con existencias y kardex. Reservas reducen disponible, no físico; no se permite stock negativo. Entradas, salidas, devoluciones, reversiones y traslados deben conservar referencias originales.
- Fabricación se implementará después con fórmulas versionadas, consumo real, producción parcial/completa, costos directos/indirectos configurables y merma autorizada/auditada. Se integra transaccionalmente al inventario. El costo WIP, capitalización, variaciones, tratamiento de mermas e integración al mayor general quedan bloqueados hasta validar criterio contable especializado; no inferir asientos.
- Son decisiones configurables y de bajo riesgo adoptadas para el MVP: desempate de selección física estable y exclusión de reservas activas de disponibilidades físicas cuarentenadas. Si un lote reservado pasa a cuarentena o baja, se liberan bajo transacción únicamente sus cantidades aún asignadas y se registra detalle auditable por identidad; reactivar el lote no vuelve a reservarlas. El despacho continúa fallando de forma cerrada ante asignaciones inválidas.

### Orden de continuación

1. Resolver la revisión del respaldo/restauración de forma autorizada y verificable; aplicar la migración solo a destinos locales aprobados.
2. Cerrar reservas físicas persistidas para lotes/series con E2E y concurrencia InnoDB después de aplicar la migración. El historial de traslados y su E2E/concurrencia ya están completados para traslados inmediatos.
3. Completar gestiones comerciales, compras e importaciones pendientes.
4. Verificar facturación electrónica solo al alcance oficialmente documentado; mantener apagada la emisión fiscal real.
5. Completar tesorería y contabilidad integrada cuando exista criterio profesional validado.
6. Implementar fabricación según el diseño aprobado.
7. Completar reportes empresariales y administración SaaS.
8. Optimizar seguridad/rendimiento, preparar infraestructura y conectar los módulos restantes del frontend.
9. Ejecutar pruebas integrales, mantener la demo ficticia y cerrar documentación/aceptación manual.

El plan abarca el producto completo; no se marcará como finalizado al terminar solo este bloque. No se realizaron commits, push, despliegues ni operaciones destructivas; `v0.1.0-rc.1` se conserva.

## Compatibilidad ante migración de asignaciones físicas pendiente — 2026-12-17

- [x] Mantener la consulta y liberación de reservas genéricas legadas cuando ambas tablas de asignaciones físicas estén ausentes.
- [x] Rechazar con HTTP 503 nuevas reservas de artículos trazables hasta aplicar el esquema requerido.
- [x] Detectar esquema parcial (solo una tabla de asignaciones presente) y fallar cerrado en consulta/liberación para evitar ocultar filas o dejar asignaciones sin liberar.
- [x] Añadir cobertura de los tres estados de esquema y ejecutar PHPUnit completo: **436 pruebas / 5.395 aserciones**; Pint aprobado.
- [ ] Reanudar la revisión aprobada del procedimiento de respaldo/restauración. La revisión automática rechazó el procedimiento compuesto anterior (“Rejected by policy”); no se repitió ni se intentó sortear el rechazo. No aplicar DDL hasta tener un procedimiento permitido y restauración comprobada.
- [ ] Una vez aplicada la migración autorizada, comprobar E2E de asignación FEFO/FIFO y carrera real con dos conexiones MariaDB/InnoDB independientes. No interpretar los resultados SQLite como prueba de concurrencia.

Este ajuste no cambia el estado de las bases: la migración `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php` sigue pendiente y no se ejecutó DDL.

## Revisión de fuentes CPE SUNAT vigentes — 2026-12-17

- La página oficial Guías y Manuales CPE consultada hoy anuncia el XLSX de reglas actualizado al **17-12-2026**, el XSL 2.1 actualizado al **17-11-2026** y el XSD 2.1 de **28-02-2022**.
- Los enlaces directos oficiales al XLSX de reglas y al ZIP XSL devolvieron HTTP 403 tanto en la herramienta web como en `Invoke-WebRequest -Method Head`; el PDF UBL 2.1 de factura sí es accesible, pero es una guía de mayo de 2017. No se ha inspeccionado el contenido del paquete de reglas vigente ni determinado qué revisión del Catálogo 03 valida CPE.
- No se agregó una lista blanca de códigos ni se generó XML fiscal. `PreparacionElectronicaVentaService` permanece de solo lectura, sin envío, y reporta catálogo y mapeo tributario como bloqueos. La emisión real continúa deshabilitada.
- La siguiente acción para este bloque requiere obtener los artefactos oficiales por un canal permitido y verificar integridad, versión, alcance y licencia; no completar esos valores con catálogos parciales o fuentes de terceros.

Fuentes consultadas: [SUNAT, Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) y [SUNAT, Guía de elaboración UBL 2.1 para factura](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf).

## Compras: facturas consolidadas de varias órdenes — 2026-12-17

- [x] Permitir una factura que agrupe órdenes de la misma empresa/proveedor/moneda y validar cada línea contra recepciones pendientes dentro de una transacción.
- [x] Conservar trazabilidad por línea hasta recepción, detalle y orden de compra; cada orden seleccionada debe estar representada en al menos una línea.
- [x] Crear una única CxP y vencimientos para la factura consolidada; impedir duplicar comprobante o cantidades/importes recibidos.
- [x] Exponer todos los orígenes en API y React, sin cambiar el esquema existente ni dejar de cumplir el `orden_compra_id` principal de la cabecera.
- [x] Agregar pruebas Feature de consolidación y rechazo de órdenes de otro proveedor; Playwright mockeado del formulario; PHPUnit completo **438/438, 5.408 aserciones**, frontend **26/26**, ESLint, Vite build y Pint aprobados.
- [x] Ejecutar E2E React/Laravel/MariaDB del flujo consolidado en el esquema aislado existente: **1/1 aprobada**, sin usar `camdix_erp` y conservando fixtures.
- [ ] No existe aún módulo de importación aduanera. Obtener definición de documentación, Incoterms, clasificación y tributos y validar con especialistas la capitalización de costos antes de implementar obligaciones o aumentar el costo del inventario.

El cambio de factura consolidada no requiere migración. `facturas_proveedor.orden_compra_id` permanece como vínculo principal de compatibilidad; los orígenes adicionales se determinan mediante las líneas asociadas a recepciones y sus órdenes. La migración aditiva de asignaciones físicas de reservas continúa pendiente de respaldo/restauración autorizados y es independiente de esta etapa.

## Fabricación: estado y continuación — 2026-12-17

- [x] Catálogo empresarial de fórmulas con historial de versiones, borrador/publicación, componentes, unidades, permisos y pantalla React.
- [x] Esquema aislado E2E MariaDB recibió las dos migraciones de fórmulas luego de respaldo con restauración verificada. No migrar automáticamente `camdix_erp`, demo, esquemas históricos ni otras bases.
- [ ] Implementar órdenes de producción con estados explícitos, idempotencia, reservas/consumos reales, lotes/series y producción parcial/completa integrada con el kardex existente.
- [ ] Implementar merma autorizada con permiso, razón y auditoría; impedir uso de lotes vencidos y mantener diferencias entre reserva, consumo y salida física.
- [ ] Antes de valorar y cerrar producción terminada: obtener validación contable para WIP, capitalización de costos directos/indirectos, variaciones, merma y asientos. Mientras tanto, no generar asientos ni afirmar valoración final completa.
- [ ] Añadir E2E real de React/Laravel/MariaDB y ensayos InnoDB con dos conexiones para doble consumo, cierre parcial concurrente e idempotencia; SQLite no acredita esos bloqueos.
- Mantener el plan global: importaciones aduaneras, contabilidad general, validación oficial CPE/SUNAT, aceptación manual de accesibilidad y preparación productiva siguen abiertos donde consten en su sección vigente.

## Verificación de reservas físicas contra MariaDB — 2026-12-17

- [x] Reservas por lote/serie, FEFO/FIFO y despacho parcial verificadas en E2E real sobre el esquema sintético aislado existente `camdix_erp_concurrency_test_20261207_102010`.
- [x] Concurrencia InnoDB de reserva/reserva, reserva/salida física y doble reserva de lote FEFO aprobada con conexiones independientes; fixtures conservados.
- [ ] Migraciones aditivas pendientes en la conexión local predeterminada `camdix_erp`: `2026_12_17_110000`, `160000`, `161000`, `170000` y `171000`. No se aplicaron porque esta etapa no clasificó los datos de esa base como exclusivamente ficticios. Antes de migrarla, cumplir el protocolo de respaldo lógico y restauración aislada; no tocar bases de restauración existentes.
- [ ] Aplicar solo migraciones aditivas necesarias al esquema demo después de verificar su estado y completar respaldo/restauración; no se ejecutaron en esta etapa.
- [ ] Continuar con órdenes de producción/consumo real y salida de producto terminado; conservar WIP, capitalización, variaciones, mermas y mayor general pendientes de validación contable especializada.

## Actualización demo local y siguiente tramo — 2026-12-17

- [x] Instancia demo `camdix_erp_demo_20261216_d4388109`: aplicadas únicamente `2026_12_17_110000`, `160000`, `161000`, `170000` y `171000`, cada una mediante `--path`; MariaDB 10.4.32 confirma `Ran`.
- [x] Respaldo/restauración previa verificada fuera del repositorio: 544.560 bytes, SHA-256 `7BB535C8E52BE0DBFD9FEB1B8BE92E35A99421AB99CE54CA80989E8E5189F2CB`, 110 tablas con conteos de filas coincidentes en `camdix_restore_verify_demo_20261217_190802`. Conservar respaldo y esquema; no aplicar migraciones a ese esquema restaurado.
- [ ] La conexión local predeterminada `camdix_erp` mantiene esas cinco migraciones `Pending`; no aplicar hasta clasificar su contenido como ficticio y repetir respaldo restaurable. La falta de clasificación no bloquea pruebas en esquemas sintéticos autorizados.
- [x] Playwright completo en un worker: 190 aprobadas / 9 integraciones opt-in omitidas. E2E real de reservas 1/1 y concurrencia InnoDB aprobadas; PHPUnit completo 450/450 (5.587 aserciones), frontend 26/26, ESLint, Vite build, Pint y Git check aprobados.
- [ ] Próximo trabajo de fabricación: órdenes y consumos reales, con trazabilidad de lote/serie, parciales, idempotencia y mermas autorizadas. No definir costos capitalizados, WIP ni asientos sin validación contable especializada.

## Fabricación: órdenes de producción planificadas — 2026-12-18

- Decisión operativa de bajo riesgo: una orden se planifica desde la versión publicada vigente; persiste snapshot del producto de salida, rendimiento, unidad, componentes y cantidad requerida calculada con `BigDecimal`, techo a seis decimales. El código se mantiene único por empresa.
- Permisos: `fabricacion.ordenes.ver` para consulta; `fabricacion.ordenes.planificar` para crear. Administrador y gerente pueden planificar por rol; supervisor solo consulta. El permiso se incluye en el catálogo y en el límite mensual configurable del plan. No se habilitan permisos de plataforma.
- La orden en esta fase es exclusivamente una previsión: no reserva ni mueve inventario, no crea consumo/salida y no valoriza producto terminado. Las rutas requieren Sanctum, contexto empresarial y los middleware SaaS habituales.
- Las migraciones `2026_12_17_180000_create_ordenes_produccion_tables.php` y `2026_12_17_181000_grant_ordenes_produccion_permissions.php` son aditivas y siguen pendientes en `camdix_erp`. No ejecutarlas hasta completar preflight, respaldo restaurable y verificación de destino; no reutilizar bases históricas de restauración.
- No inferir contabilización de WIP, capitalización de costos directos/indirectos, variaciones ni tratamiento contable de mermas. Requiere validación contable especializada; mientras tanto se puede implementar trazabilidad operativa no valorizada.
- Siguiente bloque técnico: auditar `InventarioService`, reservas, lotes y series para definir operaciones de consumo real, producción parcial y mermas autorizadas que conserven costo promedio ponderado y no generen saldos negativos. Antes de movimientos de producción terminada, resolver el criterio de WIP/costo.

## Fabricación: ciclo seguro de cancelación y ejecución pendiente — 2026-12-18

- [x] Órdenes todavía planificadas pueden cancelarse con motivo requerido y registro inmutable de actor/fecha. La cancelación se serializa por bloqueo de empresa y orden, está limitada por permiso y empresa activa, y no duplica ni altera auditoría ante reintentos.
- [x] El estado `cancelada` se puede filtrar y consultar desde API y React. Esta transición no modifica kardex ni existencias porque las órdenes de esta fase no reservan ni mueven stock.
- [x] Migraciones `2026_12_18_100000_create_orden_produccion_cancelaciones_table.php` y `2026_12_18_101000_grant_cancelar_orden_produccion_permission.php` aplicadas únicamente a `camdix_erp_demo_20261216_d4388109`. Previamente se generó y restauró un respaldo nuevo; 119 tablas conservaron los mismos conteos en `camdix_restore_verify_cancel_20261218_093744`. Conservar ambos artefactos, no reutilizarlos ni eliminarlos. Ninguna migración se aplicó a `camdix_erp` ni a esquemas históricos/restaurados.
- [x] E2E React/Laravel/MariaDB de cancelación aprobado **1/1**; suite Playwright completa **191 aprobadas / 11 omitidas** por opt-in; PHPUnit **462/462 (5.702 aserciones)**; pruebas frontend **26/26**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- [x] Carrera de cancelación verificada mediante dos procesos Laravel y conexiones InnoDB independientes: el coordinador observó ambas esperas de fila en `information_schema.INNODB_LOCK_WAITS`; al liberar, las respuestas retornaron una sola auditoría inmutable. E2E real también comprobó cancelación desde React sin alterar existencias.
- [ ] Diseñar y completar consumo real parcial/completo, selección FEFO/FIFO, lotes/series, idempotencia y existencias no negativas. No producir saldo terminado valorizado hasta recibir criterio contable profesional para WIP, capitalización de costos directos/indirectos, variaciones y mermas; el bloqueo no impide terminar módulos independientes.
- Próximas áreas independientes del bloqueo contable: validación del catálogo/reglas SUNAT con artefactos oficiales accesibles; luego reportes, SaaS, seguridad, rendimiento e integraciones de frontend/aceptación manual según pendientes vigentes.

- Siguiente continuidad del plan maestro: completar las pruebas pendientes de niveles de stock y verificar el consumo real de materiales con trazabilidad lote/serie, FEFO/FIFO, idempotencia y prohibición de stock negativo. Producción parcial/salida valorizada requiere resolver profesionalmente WIP, capitalización, costos indirectos, variaciones y mermas; no inferir política contable.

## Verificación MariaDB de órdenes planificadas — 2026-12-18

- Preflight confirmado en MariaDB 10.4.32; las dos migraciones de órdenes estaban `Pending` en el esquema aislado `camdix_erp_pruebas_traslados_20261217` y su SQL se revisó con `migrate --pretend`.
- Respaldo `D:\CAMDIX-ERP\backups\camdix_erp_pruebas_traslados_20261217_pre_ordenes_20261218_133917.sql` (511.531 bytes, SHA-256 `8F51DA385C119F79B8347D88F8A667228025835844B08EF2F4E9A1233D19F1FB`) restaurado en el esquema nuevo `camdix_restore_verify_orders_20261218_133917`; 117 tablas y conteos coincidentes. No se modificó ni reutilizó un esquema de restauración previo.
- Aplicadas exclusivamente `2026_12_17_180000` y `2026_12_17_181000` al esquema E2E aislado; ambas quedaron `Ran`. La base principal `camdix_erp` y la demo conservan pendientes estas migraciones.
- E2E real React/Laravel/MariaDB de planificación **1/1 aprobada**. El flujo creó y consultó una orden a partir de una versión publicada; fixtures sintéticos quedan retenidos y el servidor temporal se detuvo.
- Concurrencia InnoDB verificada: dos procesos Laravel/conexiones independientes intentaron simultáneamente crear el mismo código de orden; una solicitud obtuvo 201, la otra 422 y solo quedó una orden.
## Continuación técnica y revisión SUNAT — 2026-12-18

- [x] Completar pruebas de frontera mensual SaaS con y sin horario de verano. El intervalo se calcula en hora local empresarial y después se convierte a UTC; pruebas dirigidas: 11 aprobadas / 54 aserciones.
- [x] Verificar la carrera real de cancelación de órdenes con MariaDB/InnoDB y dos solicitudes independientes; se conserva el resultado documentado en PROGRESO.md.
- [x] Reservas explicitas de requerimientos snapshot por componente y almacen: implementadas con liberacion parcial, eventos inmutables, idempotencia y sin alterar stock fisico, kardex ni costo. La etapa siguiente puede disenar el consumo real y asignacion fisica de lotes/series usando InventarioService; mantener bloqueada la valorizacion hasta validar el criterio contable.
- [ ] Mantener WIP, capitalización, costos directos/indirectos, variaciones, mermas contables y asientos pendientes de validación profesional; no inventar costo de producto terminado.
- [ ] Obtener el archivo oficial vigente del Catálogo 03 y validar mapeo tributario. SUNAT anuncia reglas CPE con actualización al 17-12-2026 y XSL 2.1 al 17-11-2026, pero el XLSX oficial respondió HTTP 403 y el PDF del Catálogo 03 no fue accesible desde este entorno. Catálogo 07 corresponde a TaxExemptionReasonCode, no a unidades ([SUNAT CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [SUNAT Catálogos](https://orientacion.sunat.gob.pe/05-informacion-de-interes), [anexo SUNAT 2026](https://www.sunat.gob.pe/legislacion/superin/2026/anexo-000033-2026.pdf)). Mantener deshabilitada la emisión fiscal.
- [ ] Conservar pendientes la revisión manual con lector de pantalla, la clasificación de datos de la base principal antes de migrarla y las decisiones de política de expiración/throttling antes de producción.
- La implementación aún no consume materiales, reserva stock, produce parcialmente ni calcula costos. El siguiente punto exacto es integrar una reserva/consumo trazable bajo `InventarioService`; la salida valorizada, WIP, capitalización y tratamiento contable de mermas quedan bloqueados por validación contable especializada.

## Fabricacion: reservas y consumo real parcial de materiales — 2026-12-19

- [x] Implementar consulta, reserva y liberacion parcial de materiales para ordenes planificadas con pertenencia a `empresa_actual`, membresia activa, permisos empresariales, transaccion, idempotencia y eventos de auditoria inmutables.
- [x] Restar las reservas del disponible sin cambiar existencias fisicas ni kardex; incluir la demanda de produccion al calcular disponibilidad de inventario trazable y conservar FEFO/FIFO como seleccion virtual. No asignar lotes/series ni consumir hasta una etapa posterior.
- [x] Rechazar cantidades superiores al requerimiento pendiente o al disponible, impedir cancelacion con reservas activas y limitar referencias por FKs compuestas dentro de la misma empresa.
- [x] Migracion `2026_12_18_120000_create_reservas_materiales_produccion_tables` aplicada exclusivamente a la demo ficticia tras respaldo y restauracion verificados; demo **76 Ran / 0 Pending**. `camdix_erp` sigue sin migrar y no se alteraron esquemas previos.
- [x] Registrar consumos parciales idempotentes contra reservas mediante `InventarioService`, con kardex, snapshot de costo promedio y escritura transaccional. La reserva y el consumo solo reducen disponibilidad/stock en los momentos respectivos; nunca se aceptan cantidades superiores al saldo activo.
- [x] Confirmar FEFO al consumir lotes y rechazar el consumo si el lote vence despues de la reserva; el fallo revierte cantidad consumida, movimiento y actualizacion de reserva.
- [x] Migraciones `2026_12_19_100000_add_consumo_a_reservas_materiales_produccion` y `2026_12_19_101000_grant_fabricacion_consumo_permission` figuran `Ran` solamente en `camdix_erp_concurrency_test_20261207_102010`; no se ejecutaron en `camdix_erp` ni en la demo.
- [x] Antes del DDL, respaldo `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_consumo_produccion_20261219_124352_ca1007.sql` (**3.167.583 bytes**, SHA-256 `C8D34116E9FA0DA3759292BEBA92FC3681DB4044D7C0A31BC56E2A0D7FF61956`) restaurado en el esquema nuevo `camdix_restore_verify_consumo_20261219_124352_ca1007`; **112 tablas** con conteos coincidentes. Conservar ambos artefactos fuera de Git.
- [x] PHP 8.3.37: Feature de ordenes de produccion **18/18 (222 aserciones)**; suite completa **473/473 (5.846 aserciones)**. Frontend unitario **26/26**; Playwright completo **195 aprobadas / 12 omitidas**; E2E real React/Laravel/MariaDB **1/1** con consumo idempotente y carreras InnoDB reales de reserva y doble consumo (dos esperas observadas, una respuesta `201` y otra `409`).
- [x] ESLint, Vite build, Pint y listado de rutas API pasaron. La migracion se comprobó con `migrate:status`; no se ejecutó sobre la conexión principal.
- [ ] Implementar mermas de produccion con permiso, motivo, idempotencia, movimiento y registro inmutable diferenciados del consumo. No valorar producto terminado ni crear WIP/asientos sin politica contable especializada sobre costos, variaciones y mermas.
- [ ] Obtener y revisar artefactos CPE SUNAT oficiales vigentes; mantener emision real deshabilitada. Conservar pendientes accesibilidad manual, clasificacion de datos de `camdix_erp` y politicas PAT para produccion.
- Porcentaje actualizado: ERP **78%**; MVP navegable **98%**. Estima cobertura funcional, no aceptacion manual ni preparacion productiva.
- Proximo punto exacto: implementar mermas autorizadas de materiales reservados en un flujo separado del consumo, conservar la trazabilidad FEFO/FIFO y luego avanzar la produccion operativa hasta el limite de la politica contable pendiente.

## Fabricacion: merma operativa implementada — 2026-12-19

La captura de merma de materiales reservados ya esta implementada y verificada. Su alcance termina en la salida trazable de materiales y el saldo activo de la reserva. No crea producto terminado, no distribuye costos, no contabiliza WIP ni produce asientos. Revisar PROGRESO.md para los resultados y el alcance exacto de la E2E InnoDB.

Siguiente secuencia tecnica:
1. Auditar reportes comerciales/financieros y su aislamiento, coherencia con movimientos inmutables, paginacion y exportaciones.
2. Corregir solo defectos observables con pruebas, sin presentar indicadores operativos como resultados contables.
3. Mantener como bloque contable para produccion terminada: WIP, costos directos/indirectos, variaciones, capitalizacion y tratamiento contable de mermas.
4. Continuar con seguridad, rendimiento e integracion frontend en tareas independientes. La emision fiscal sigue deshabilitada hasta verificar artefactos oficiales vigentes.

## Continuidad autónoma — 2026-12-19

- Se incorporó una propuesta contable versionada por empresa con estimaciones preliminares de producción e importación. No es una política aprobada y no crea asientos, WIP persistido ni movimientos valorizados. Mantener PCGE sin mapeo hasta verificar el catálogo completo y aprobación contable.
- La migración `2026_12_19_130000_create_politicas_contables_table` es aditiva; comprobar el estado por esquema antes de instalarla. No asumir que está aplicada a ninguna base MariaDB.
- Próximas tareas verificables: terminar las suites backend/frontend, ejecutar E2E real de los nuevos endpoints en un esquema sintético MariaDB después de preflight/respaldo autorizados, aplicar únicamente la migración requerida en el destino local confirmado como ficticio y probar versionamiento bajo InnoDB. No usar datos de la base principal para ensayos.
- Luego continuar con los pendientes operativos de compras/importación y gestión comercial que no contabilicen costos sin aprobación; mantener bloqueado el reconocimiento de WIP, recepción de producto terminado y asientos hasta contar con política aprobada. Continuar integración, reportes y pruebas reales independientes.
- Conservar el resto de pendientes humanos (aceptación manual de accesibilidad, revisión de lector de pantalla, validación fiscal SUNAT y preparación externa de producción). No publicar ni habilitar emisión fiscal.
- Estimación conservadora: ERP 79%, MVP navegable 98%. Las cifras miden amplitud funcional estimada; no equivalen a aceptación manual, cierre contable ni preparación para producción.

## Verificación de propuesta contable y continuidad — 2026-12-21

- Se completaron la configuración versionada por empresa, los borradores inmutables, la simulación preliminar de costos de fabricación e importación y la pantalla React. La interfaz presenta valores estimativos y no escribe WIP, existencias, kardex, CxP ni asientos. La contabilización definitiva continúa deshabilitada.
- La migración aditiva `2026_12_19_130000_create_politicas_contables_table` se aplicó solo en `camdix_erp_demo_20261216_d4388109`; `camdix_erp` conserva la migración pendiente. La autorización para retirar el dump y el clon exactos fue concedida el 2026-12-21, pero la revisión automática rechazó las acciones destructivas antes de ejecutarlas. No se intentó una vía alterna. Los dos artefactos siguen presentes y no deben usarse ni compartirse; hace falta intervención por un canal autorizado para retirarlos. No se tocaron otros esquemas.
- Fuentes oficiales verificadas hoy: Resoluciones CNC 003-2026-EF/30 (Set NIIF 2026, incluye NIC 2 y NIC 21) y 002-2026-EF/30 (PCGE 2026 obligatorio desde 2028-01-01; adopción anticipada según políticas). No mapear cuentas sin el catálogo íntegro y revisión profesional.
- Verificación del bloque: backend PHP 8.3 **496 pruebas / 6.114 aserciones**; pruebas frontend **26/26**; Playwright serial **201 aprobadas / 12 optativas omitidas**; ESLint, Vite build, Pint y chequeo de diff aprobados. Las E2E nuevas de política contable usan API simulada; no se consideran una prueba real de API contra MariaDB.
- Pendientes bloqueados: aprobación contable por empresa, catálogo PCGE verificado, reglas de moneda funcional y tipos de cambio, criterios de WIP/mermas/costos y permisos segregados de aprobación. Pendientes independientes: aceptación manual de accesibilidad y completar verificaciones E2E/concurrencia opt-in que correspondan; SUNAT fiscal permanece deshabilitado.
- Próximo bloque independiente: completar las pruebas de integración real disponibles en el esquema sintético ya autorizado, sin insertar ensayos en `camdix_erp`; continuar mejoras operativas de compras/importaciones y fabricación que no reconozcan ni capitalicen costos, y revisar resultados reales antes de cerrar funcionalidades.
- Avance conservador: ERP **79%**, MVP navegable **98%**. Mide amplitud funcional aproximada; no certifica aceptación manual, aprobación contable, cumplimiento fiscal ni preparación productiva.
## Auditoria de reportes — 2026-12-19

La auditoria de ReportesController, ReportesService, AntiguedadSaldosService, rutas, CSV, UI y ReportesApiTest no encontro un defecto reproducible que requiera cambios. Las rutas verificadas usan autenticacion Sanctum, contexto empresarial y controles SaaS; las consultas revisadas filtran la empresa y el cliente no puede sustituirla. Las exportaciones neutralizan formulas en los campos de texto relevantes y aplican lectura del modulo/cartera.

La consulta operativa paginada de mermas ya esta implementada: `GET /api/fabricacion/mermas` utiliza la empresa validada, filtra por periodo y pagina motivo, origen, actor y movimiento sin exponer snapshots de costo como resultado contable. Ver PROGRESO.md para pruebas PHP, Playwright y verificacion del servicio en MariaDB.

Los niveles de stock cuentan con cobertura de fronteras, cero fisico, aislamiento multiempresa, E2E real React/Laravel/MariaDB y concurrencia InnoDB; el API normaliza cantidades a seis posiciones decimales en todos los motores. No hubo cambios de esquema. Ver PROGRESO.md para resultados.

Siguiente tarea: auditar las brechas restantes de lotes, series, vencimientos y transicion historica trazable; completar solo flujos verificables sin inventar lotes/series para saldos antiguos. No alterar la politica de costo medio movil ni cerrar valoracion contable de produccion sin validacion especializada.


## Concurrencia de transición histórica de trazabilidad — 2026-12-19

La transición de lotes y series ya tiene E2E real React/Laravel/MariaDB y una prueba InnoDB reproducible con dos conexiones independientes. La prueba conserva stock y kardex, y comprueba que solicitudes concurrentes con la misma clave de idempotencia comparten una única transición auditada. Ejecutable solo después de su preflight: backend/tests/Support/mariadb_concurrencia_transicion_trazabilidad.php --preflight y luego --run, apuntando a un esquema sintético aislado permitido. No se limpian fixtures.

PHPUnit dirigido: 9 pruebas / 59 aserciones; E2E real: 1/1; MariaDB/InnoDB: contención observada y replay idempotente confirmado. La revisión no justificó cambios de lógica productiva. Próximo bloque: revisar seguridad/rendimiento e integraciones opt-in restantes, sin reabrir módulos cuya cobertura esté vigente salvo defecto reproducible.


## Auditoría de advisories de dependencias — 2026-12-19

El script `scripts/auditar-dependencias.ps1` pasó con PHP 8.3.37: `composer audit --locked` no encontró advisories y `npm audit` reportó cero vulnerabilidades en los lockfiles de backend y frontend. No se alteraron dependencias. Repetir esta comprobación antes de publicar una release; este resultado no sustituye la política de expiración de PAT ni la revisión de seguridad operativa para producción.

## Continuidad de compras y fabricacion — 2026-12-19

- [x] Agregar historial de anulacion de ordenes de compra con actor autenticado y motivo obligatorio, dentro de transaccion; conservar no-borrado, validar ordenes recibidas y mantener aislamiento por empresa.
- [x] Exponer snapshots operativos de consumos y mermas de materiales por orden. No llamarlos costo de producto terminado, no recibir producto terminado en inventario y no crear WIP/asientos sin la politica contable pendiente.
- [x] Incorporar permiso especifico para consultar costos operativos de fabricacion y su interfaz React; ocultar la consulta a otros roles.
- [x] Confirmar facturacion consolidada de multiples ordenes del mismo proveedor/moneda, con lineas de recepciones parciales o completas y una sola CxP. Agregar cobertura del caso mixto parcial+completo en `FacturasProveedorApiTest`; no duplicar logica existente.
- [x] Aplicar las seis migraciones aditivas de consumo, mermas, auditoria de compras y permiso de reporte exclusivamente en la demo sintetica tras respaldo y restauracion comprobados. La base principal `camdix_erp` y los esquemas de concurrencia no fueron modificados en esta etapa.
- Verificacion final de etapa: PHPUnit **483/483**, **6.005** aserciones; Playwright **198 aprobadas / 12 omitidas**; E2E real React/Laravel/MariaDB **1/1** sobre el esquema de concurrencia ya existente; pruebas frontend **26/26**; ESLint, Vite build, Pint y diff check aprobados. El SQL de las seis migraciones se inspecciono con `migrate --pretend` antes de su aplicacion a la demo; no se aplicaron migraciones al esquema de concurrencia en esta etapa.

### Orden activo de trabajo

1. Mantener el flujo local de compras completado para ordenes, recepciones y facturas consolidadas; no inferir requisitos de aduanas ni agregar costos capitalizables sin especificacion contable/legal.
2. Completar produccion terminada solo despues de validar politica para WIP, componentes directos/indirectos, produccion parcial, mermas y variaciones. El reporte de snapshots actual es operativo y no autoriza recibo de producto terminado.
3. Definir con profesional contable el plan de cuentas/reglas de contabilizacion antes de crear asientos de produccion, inventario o importacion.
4. Mantener emision fiscal deshabilitada hasta validar artefactos vigentes oficiales de SUNAT; el frontend puede preparar/consultar documentos no fiscales sin duplicar obligaciones.
5. Continuar con integraciones opt-in, accesibilidad manual, endurecimiento y preparacion de produccion sin efectuar despliegues externos.

El porcentaje global no se eleva por la incorporacion de reportes operativos que no sustituyen un modulo contable. Avance conservador vigente: ERP **79%** y MVP navegable **98%**; la aceptacion manual y la preparacion para produccion siguen pendientes.

## Seguimiento del incidente y pruebas reales — 2026-12-21

- Se revocaron los 29 PAT del esquema demo original `camdix_erp_demo_20261216_d4388109` tras comprobar que sus propietarios pertenecian a ese esquema; `sessions` quedo en cero filas. `camdix_erp` no se toco.
- Las rutas reales de politica contable pasaron en MariaDB 10.4.32 contra la demo original: consulta, creacion de borrador y previsualizacion de importacion. El PAT temporal y el borrador estuvieron dentro de una transaccion externa revertida y no persistieron.
- La eliminacion autorizada del dump exacto y del esquema `camdix_restoreverify_politica_20261221_084900_de925058` fue rechazada por la revision automatica antes de ejecutarse. Los artefactos continuan presentes; no se debe intentar eludir el bloqueo.
- Proximo bloque funcional: preparar una recepcion preliminar de produccion sin contabilizacion definitiva ni valoracion persistente no aprobada; continuar importaciones y compras independientes de la capitalizacion contable pendiente.

## Mejora transversal de formularios y modales — 2026-12-21

- [x] Normalizar el marco de diálogo del frontend con ancho adaptable de escritorio (92% del viewport, hasta 2360px), cabecera y acciones persistentes, una zona vertical de desplazamiento y vista móvil a pantalla completa.
- [x] Crear el control compartido `ModalMaximizeButton` para CRUD/documentos de maestros, compras y ventas, diálogos de roles, trazabilidad, tesorería y fórmulas de fabricación. El formulario dinámico común usa 3 columnas en escritorio, 4 a partir de 1800px, 2 en tablet y 1 en móvil; el diálogo de fórmula y el detalle de líneas aprovechan el ancho de documento.
- [x] Registrar convenciones permanentes en `AGENTS.md`.
- [x] Playwright valida geometría en las cuatro resoluciones de formularios comunes y tesorería, además de escritorio/móvil para fórmulas. Los flujos existentes continúan pasando con controles sticky, foco, escape e impresión.
- [ ] Revisión funcional navegador a navegador de cada modal especializado y lector de pantalla: la automatización no sustituye aceptación de cada ruta ni prueba manual de lector.
- [ ] Verificar el diseño en los navegadores objetivo de despliegue además del Chromium usado por Playwright.
- Verificación: `npm test` 26/26; Playwright 202 aprobadas y 12 integraciones optativas omitidas; ESLint, Vite build y `git diff --check` aprobados.
- Siguiente trabajo autónomo: continuar con la recepción preliminar de producción y mejoras de importaciones que no impliquen contabilización ni valoración capitalizable, manteniendo los bloqueos profesionales y fiscales documentados.

## Verificacion normativa CPE — 2026-12-21

La pagina oficial de SUNAT lista reglas de validacion CPE actualizadas al 17/12/2026, el XSL UBL 2.1 actualizado al 17/11/2026 y el XSD UBL 2.1 con fecha 28/02/2022. La pagina de cambios 2027, actualizada al 14/12/2026, describe entre otros limites para notas de credito/debito y reduccion de plazo de envio; la RS 000143-2026/SUNAT posterga determinadas vigencias y designaciones. En esta estacion, las solicitudes HEAD a los tres binarios oficiales no fueron accesibles. No se incorporaron reglas desde una pagina-resumen ni se genero XML fiscal. Mantener `emision_fiscal_habilitada=false` hasta descargar, versionar y probar los artefactos, confirmar su vigencia y aprobar el flujo fiscal.

Fuentes: [Guias y Manuales CPE — SUNAT](https://cpe.sunat.gob.pe/guias-y-manuales), [Cambios para 2027 — SUNAT](https://cpe.sunat.gob.pe/cambios-para-2027), [RS 000143-2026/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf).

## Fabricacion: avances preliminares por orden — 2026-12-21

- Se agregaron endpoints para consultar, registrar de forma idempotente y revertir mediante evento append-only los resultados preliminares por orden, vinculados a empresa, membresia y actor. El acumulado vigente no puede superar la cantidad objetivo.
- Se agregaron permisos de registro y reversion para roles empresariales permitidos y controles de contexto/empresa. Una orden con historial preliminar no se puede cancelar.
- La interfaz React permite revisar y registrar/revertir resultados con los modales compartidos. El flujo no recibe producto terminado, no modifica inventario/kardex/lotes/series/costo medio, no crea WIP/CxP/asientos y no completa ni liquida la orden.
- Migracion aditiva `2026_12_21_120000_create_resultados_preliminares_produccion_tables.php`: no ejecutada en MariaDB. Se validó con SQLite; compatibilidad operativa y concurrencia InnoDB quedan pendientes de un esquema sintetico autorizado.
- Verificacion: PHPUnit completo 501 pruebas / 6.190 aserciones; Feature dirigido de produccion 30 / 396; frontend 26/26, Playwright 203 aprobadas / 12 integraciones optativas omitidas, ESLint, Vite build, Pint, rutas y diff check aprobados.
- Avance conservador: ERP 79% / MVP navegable 98%. Esto no cierra fabricacion ni autoriza valoracion contable.
- Siguiente bloque independiente: expediente operativo de embarques enlazable a ordenes del mismo proveedor, ETA y eventos de transito, sin aduanas, capitalizacion, stock ni CxP. WIP, producto terminado valorizado, asientos y emision fiscal siguen bloqueados por validacion profesional/oficial.
## Importaciones: seguimiento operativo de embarques — 2026-12-21

- Se implementaron expedientes internos de seguimiento para una o varias ordenes de compra del mismo proveedor, estado logístico proyectado, referencia/transportista/ETA, eventos append-only y vínculo de recepciones de esas órdenes.
- Rutas `GET/POST /api/compras/embarques`, `GET /{embarque}`, `POST /{embarque}/eventos` y `POST /{embarque}/recepciones`; permisos `compras.importaciones.ver` y `compras.importaciones.gestionar`. Contexto exclusivamente de `empresa_actual`, membresía activa, idempotencia y bloqueo empresa→expediente.
- La UI se agregó a Compras con filtros, búsqueda, paginación, selección de órdenes, eventos y asociación de recepciones. Los modales se verificaron en 1366x768, 1920x1080, 2560x1440 y móvil.
- El expediente no contiene declaración/operación aduanera y no reconoce costo de importación, stock, CxP ni asientos. Los estados finales bloquean transiciones de estado; se conservan notas append-only. El backend mantiene la autorización incluso si la UI no muestra acciones.
- Migraciones aditivas `2026_12_21_133000_create_seguimientos_importacion_tables.php` y `2026_12_21_133100_grant_import_tracking_permissions.php`; ninguna se ejecutó en MariaDB. SQLite Feature confirma reglas y rollback, pero no DDL/InnoDB ni carreras reales.
- Verificación: Feature importaciones **8/8 (50 aserciones)**; suite backend **509/509 (6.260 aserciones)** con PHP 8.3.37; frontend **26/26**; Playwright completo **204 aprobadas / 12 optativas omitidas**; ESLint, Vite build, Pint, rutas y diff check aprobados.
- Avance conservador continúa **ERP 79% / MVP navegable 98%**. No se considera cerrado contablemente, fiscalmente ni para producción.
- Siguiente: verificar las migraciones en un esquema MariaDB aislado que sea autorizado y sin datos sensibles antes de una prueba real con conexiones independientes; después continuar reportes/logística y otros pendientes que no requieran decisión profesional. No tocar `camdix_erp` ni reutilizar/restaurar dumps sensibles.

## Exportación del seguimiento de importaciones — 2026-12-21

- [x] Agregar `GET /api/compras/embarques/exportar`, protegido por lectura de importaciones y `reportes.exportar`, con filtros `buscar` y `estado` y ámbito exclusivo de `empresa_actual`.
- [x] Transmitir el conjunto filtrado en bloques por ID, incluyendo órdenes/transportista/ETA/estado y conteos, y aplicar `CsvSeguro` a cada campo de texto.
- [x] Agregar descarga CSV en la pantalla React, visible según permisos, y E2E de descarga y persistencia de filtros.
- [x] Cubrir paginación completa, estado/búsqueda, aislamiento, fórmula CSV y permisos.
- Sin cambios de esquema. Las migraciones aditivas de seguimiento siguen pendientes de revisión en MariaDB aislada; no se tocó `camdix_erp`.
- Siguiente: elegir otro pendiente ejecutable a partir del plan. No ampliar cálculos aduaneros ni reconocimiento de costos sin revisión contable/legal.

## Continuidad tecnica: consumo manual de lotes/series en fabricacion — 2026-12-21

- [x] Extender consumo productivo para recibir asignacion manual opcional de lotes/series a traves de `InventarioService`, sin cambiar la salida automatica FEFO/FIFO ni el costo promedio.
- [x] Autorizar por permiso empresarial, exigir motivo y cantidades exactas, limitar identidades por empresa/producto/almacen, exigir series distintas por unidad entera y formar parte de la clave idempotente.
- [x] Persistir actor/motivo de seleccion manual en el historial de movimiento de serie mediante migracion aditiva; incluir UI desktop/movil con `ModalMaximizeButton` y cobertura E2E de lote y serie.
- [x] Verificacion local SQLite dirigida: 34 pruebas / 474 aserciones; Playwright del flujo de fabricacion 8/8. La suite completa previa fue 515/6.368 antes de la prueba adicional de combinacion invalida; repetirla tras integrar el bloque logístico en curso.
- [ ] La migracion `2026_12_21_143000_add_auditoria_seleccion_manual_to_movimiento_inventario_series.php` no se aplico a MariaDB. Verificar el esquema aislado y el procedimiento de respaldo autorizado antes de habilitar auditoria individual de series en ese destino. No tocar `camdix_erp` ni los esquemas historicos.
- [x] Completar el bloque de historial de traslados: filtros server-side, exportación CSV completa, aislamiento, permisos y neutralización de fórmulas.
- La operacion no recibe producto terminado, no capitaliza costos, no cierra WIP y no crea asientos. Mantener esas operaciones definitivas bloqueadas hasta validacion profesional.

## Exportación de traslados en tránsito — 2026-12-21

- [x] Agregar `GET /api/inventario/transferencias-en-transito/exportar` con búsqueda, estado, almacén y producto, transmitiendo todas las filas coincidentes por bloques.
- [x] Mantener el ámbito en `empresa_actual`, rechazar `empresa_id` desde cliente, exigir lectura de inventario y exportación, y neutralizar celdas CSV.
- [x] Integrar filtros y descarga en la pantalla de Almacenes; cubrir paginación mayor al tamaño visible, aislamiento, fórmulas, permisos y autenticación.
- Verificación: PHPUnit completo **517/517 (6.418 aserciones)**; frontend **26/26**; Playwright **206 aprobadas / 12 integraciones optativas omitidas**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones ni se modificaron esquemas. La E2E real de esta nueva exportación sigue pendiente: un intento anterior falló antes de probarla por un selector ambiguo, ya corregido, pero no se repitió sobre Laravel/MariaDB. En el esquema sintético de concurrencia permanece un PAT de prueba creado por ese intento; la revocación limitada fue bloqueada por revisión automática antes de ejecutarse. No se debe eludir ese bloqueo.
- ERP **79%** / MVP navegable **98%**, sin cambio. Siguiente bloque: continuar con brechas técnicas verificables independientes y no elevar avance por una exportación operativa.

## Preflight de E2E real de traslados — 2026-12-21

- La verificación de solo lectura identificó el esquema sintético `camdix_erp_concurrency_test_20261207_102010` en MariaDB 10.4.32. `migrate:status` mostró siete migraciones pendientes ajenas a la exportación; no se ejecutó DDL.
- El intento de iniciar el servidor Laravel temporal y la E2E real corregida fue rechazado por revisión automática antes de ejecutarse. No se inició un servidor ni se lanzó Playwright, y no se buscó una vía alterna.
- Persiste un PAT ficticio de una E2E anterior en ese esquema. La revocación limitada ya había sido rechazada por revisión antes de ejecutarse; se conserva sin modificar y queda pendiente por el canal autorizado.
- La suite E2E ordinaria sigue en 206 aprobadas / 12 integraciones optativas omitidas. No cuenta como evidencia de que la exportación nueva llegó a Laravel/MariaDB.
## Exportación de terceros y mejora de diálogos de fabricación — 2026-12-21

- [x] Exponer `/api/terceros/exportar` con filtros `buscar/tipo/activo`, exportación por bloques del conjunto completo, `CsvSeguro`, empresa del contexto validado y permisos `terceros.ver` + `reportes.exportar`.
- [x] Integrar la descarga en el CRUD genérico React, sin enviar `empresa_id`, `page` ni `por_pagina`; mostrarla solo con los permisos necesarios.
- [x] Mantener sticky la cabecera y las acciones de registrar/revertir resultado preliminar de fabricación en escritorio y móvil.
- Verificación: Feature terceros **9/9 (77 aserciones)**; PHPUnit **519/519 (6.441 aserciones)**; frontend **26/26**; Playwright **208/208 aprobadas, 12 integraciones optativas omitidas**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- No se ejecutaron migraciones y no cambia ERP **79%** / MVP navegable **98%**.
- La E2E real de exportación de traslados continúa sin evidencia: el lanzamiento del servicio fue rechazado por revisión automática antes de ejecutar. El PAT ficticio de una prueba anterior no se alteró. No se debe buscar una ruta alterna para borrar/revocar ese registro.

## Continuidad verificada: exportación de productos e inicio local — 2026-12-21

- [x] Añadir `GET /api/productos/exportar`, filtrado por búsqueda, tipo, estado y control de existencias. Exporta el conjunto completo por bloques dentro de `empresa_actual`, requiere `productos.ver` y `reportes.exportar`, rechaza `empresa_id` y neutraliza campos CSV.
- [x] Incluir productos y servicios, categoría/unidad y afectación tributaria configurada; excluir el precio de compra referencial de esta exportación.
- [x] Añadir la descarga al catálogo React, reutilizando búsqueda/tipo/estado activos y ocultándola si faltan permisos.
- [x] Añadir preflight de puertos 8000, 5174 y 5173 al lanzador local, mensaje controlado ante conflicto y pruebas PowerShell para puerto ocupado/libre.
- Verificación integrada: PHPUnit **521/521 (6.469 aserciones)**; frontend **26/26**; Playwright **210 aprobadas / 12 integraciones reales omitidas**; ESLint, Vite build, Pint `--test`, rutas, preflight PowerShell, lanzador `-CheckOnly` y diff check aprobados. Los dos E2E nuevos del catálogo están incluidos entre las pruebas aprobadas.
- Sin cambios de esquema ni ejecución de migraciones. No se tocó MariaDB.
- La E2E real del CSV de traslados sigue sin ejecutarse: la revisión automática bloqueó el inicio del servicio antes de que la prueba pudiera correr. El PAT de prueba previo se conserva sin alterarlo.
- Se revisó el preview de costos de importación y no se acopló al expediente de embarque: el contrato actual recibe drivers manuales y no enlaza una recepción verificable. Añadir la relación ahora presentaría un vínculo que no persiste; queda pendiente hasta contar con IDs de orden/recepción y bases de distribución verificadas.
- Avance conservador: ERP **79%** / MVP navegable **98%**. Siguiente tarea: evaluar si el preview de costos de importación puede derivar líneas y bases verificables desde recepciones reales, sin persistir valoración ni cambiar inventario; no asumir drivers ausentes.

## Costos preliminares de importacion desde recepciones vinculadas - 2026-12-21

- [x] Agregar POST /api/compras/embarques/{embarque}/costos-importacion/previsualizar, limitado al embarque y recepciones de empresa_actual, con permisos compras.ver, compras.facturas.ver y compras.importaciones.ver.
- [x] Derivar cantidades desde recepciones vinculadas mediante el pivot de empresa; aceptar solo una unidad comun, rechazar devoluciones y bloquear drivers valor/peso/volumen que no esten respaldados por el esquema.
- [x] Integrar la fuente opcional en React, ocultarla sin permiso y descartar expedientes/resultados cuando cambia la empresa activa. Las lineas manuales siguen disponibles cuando no se escoge una fuente.
- Verificacion: Feature de importaciones 13/13 (104 aserciones); PHPUnit completo 524/524 (6.510 aserciones); frontend unitario 26/26; Playwright 211 aprobadas / 12 integraciones reales omitidas y E2E dirigida de cambio de empresa 2/2; ESLint, Vite build, Pint y git diff --check aprobados.
- No hubo migraciones ni cambios en MariaDB. La vista previa no persiste valores ni actualiza inventario, facturas, CxP o contabilidad.
- Esta entrada actualiza la nota previa que indicaba que el preview no estaba enlazado. El enlace es operativo y preliminar; no completa la capitalizacion de importaciones ni habilita asientos. Mantener ERP 79% / MVP navegable 98%.
- Proximo pendiente: validar una fuente de valor/peso/volumen y el expediente de gastos de importacion antes de extender drivers; si no hay datos fuente, continuar con otro bloque independiente del plan.

## Selector remoto de embarques - 2026-12-21

- [x] Sustituir el desplegable que solo cargaba 100 embarques por `SelectorRemoto`, con búsqueda y paginación del API.
- [x] Vincular su vigencia al contexto de empresa: ocultar opciones de la búsqueda/página/contexto anterior durante la carga y reiniciar estado al cambiar de empresa.
- [x] Conservar la fuente opcional, permitir solo expedientes con recepciones y nombrar explícitamente la alternativa de simulación manual.
- Verificación: Playwright dirigido 3/3 (preview, cambio de empresa, página 2/búsqueda); pruebas frontend 26/26; ESLint y Vite build aprobados. Sin cambios backend o migraciones.
- El alcance sigue siendo una vista preliminar de distribución por cantidad; no implica capitalización ni contabilización. ERP 79% / MVP navegable 98%, sin cambio.
- Próximo: continuar un bloque independiente del plan con datos fuente comprobables; los drivers de valor, peso y volumen esperan campos reales y revisión profesional.

## Selector paginado de órdenes para costos preliminares - 2026-12-22

- [x] Reemplazar la consulta limitada a 100 órdenes por `SelectorRemoto`, con búsqueda y paginación de servidor.
- [x] Limpiar la orden seleccionada al cambiar de empresa y ocultar cálculos/errores de otra empresa; no incluir `empresa_id` en las solicitudes.
- [x] Mantener la selección opcional de importación y sus pruebas de paginación/cambio de contexto en la misma pantalla.
- Verificación: siete E2E dirigidas de producción/importaciones pasaron; suite Playwright **216 pasaron / 12 integraciones opt-in omitidas**; pruebas frontend **26/26**; ESLint y build aprobados.
- No hubo cambios backend ni migraciones. Las vistas preliminares no habilitan WIP, valoración final ni asientos.
- ERP **79%** / MVP navegable **98%**, sin cambio.
- Próximo: seguir con una brecha funcional independiente y respaldada por datos reales del esquema; no ampliar drivers de importación sin atributos de valor/peso/volumen verificables.

## Órdenes de compra paginadas en expedientes de importación - 2026-12-22

- [x] Reemplazar dos listados truncados de 100 órdenes por páginas del servidor (25 por estado: aprobadas y con recepción parcial) y búsqueda remota.
- [x] Conservar snapshots de órdenes marcadas al cambiar de página o término de búsqueda, mantener la regla de proveedor único en el conjunto completo y mostrar un resumen accesible.
- [x] Cubrir dos órdenes del mismo proveedor en páginas distintas, búsqueda, filtros de estado, paginación y asociación sin `empresa_id` desde el cliente.
- Verificación: Playwright completo **216 aprobadas / 12 integraciones reales opt-in omitidas**; E2E dirigida de importaciones **1/1**; frontend **26/26**; ESLint y Vite build aprobados.
- Sin cambios backend, migraciones ni escrituras MariaDB. El expediente enlaza documentos de compra; no capitaliza importación ni crea obligaciones.
- ERP **79%** / MVP navegable **98%**, sin cambio.
- Próximo: continuar un límite verificable de módulos comerciales/logísticos; no inferir bases de reparto de costos de importación ausentes de las recepciones.

## Búsqueda paginada para facturas de proveedor - 2026-12-22

- [x] Buscar órdenes recibidas y parcialmente recibidas por número/proveedor mediante la API y consultar 25 filas por estado/página.
- [x] Conservar las órdenes consolidadas al buscar o cargar más resultados; mostrar y permitir retirar la selección acumulada.
- [x] Añadir E2E de consolidación desde una búsqueda que encuentra una orden fuera del primer resultado cargado.
- Verificación: E2E dirigido **3/3**; Playwright completo **217 aprobadas / 12 integraciones reales opt-in omitidas**; `npm test` **26/26**; ESLint y Vite build aprobados; `git diff --check` aprobado. No se modificó PHP; Pint no aplica.
- Sin migraciones, cambios backend ni escrituras MariaDB. Los documentos confirmados y el reconocimiento de CxP no cambian.
- ERP **79%** / MVP navegable **98%**, sin cambio.
- Próximo punto verificable: sustituir la precarga fija de clientes/proveedores en formularios de cobros y pagos por búsqueda y paginación remota. No alterar la política de obligaciones ni crear deuda desde cobros/pagos no confirmados.

## Búsqueda remota de clientes y proveedores en tesorería - 2026-12-22

- [x] Reemplazar la lista local de hasta 100 terceros del formulario de cobros/pagos por el selector remoto existente y su búsqueda/paginación de servidor.
- [x] Preservar el tercero de una cuota precargada, su etiqueta, el flujo de revalidación y las consultas de cartera asociadas.
- [x] Probar selección de clientes y proveedores localizables después de una búsqueda y confirmar que sus consultas no incluyen `empresa_id`.
- Verificación: E2E de tesorería **11/11**; Playwright completo **218 aprobadas / 12 integraciones reales opt-in omitidas**; pruebas frontend **26/26**; ESLint y Vite build aprobados. El `git diff --check` se ejecuta antes del commit.
- No se alteró backend, esquema, API financiera ni MariaDB. E2E real sigue pendiente para un esquema MariaDB aislado autorizado.
- ERP **79%** / MVP navegable **98%**, sin cambio.
- Próxima tarea: revisar los selectores locales de cajas, sesiones, bancos y medios de pago; ampliar solo aquellos que puedan superar el límite con búsqueda/paginación remota y pruebas de operación.

## Selectores de origen de fondos en cobros/pagos - 2026-12-22

- [x] Usar busqueda y paginacion remotas para cajas, sesiones abiertas, cuentas bancarias y medios de pago; retirar la precarga fija de 100 filas del formulario de operacion.
- [x] Solicitar sesiones abiertas dentro de la caja escogida y vincularlas al contexto caja/empresa del selector.
- [x] Verificar PHPUnit **524/524 (6.510 aserciones)** con PHP 8.3, E2E dirigida **13/13**, Playwright **219 aprobadas / 12 integraciones reales opt-in omitidas**, frontend **26/26**, ESLint, build y diff check.
- No cambia el contrato de cobros/pagos, sus permisos, la validacion API, las reglas de aplicacion ni la base de datos. No se ejecutaron migraciones.
- ERP **79%** / MVP navegable **98%**. Pendientes contables, SUNAT, integraciones MariaDB opt-in y aceptacion manual siguen abiertos.

## Selector de cuenta bancaria para conciliacion - 2026-12-22

- [x] Consultar cuentas activas con `SelectorRemoto`, busqueda y paginacion del API, sin `empresa_id` del cliente.
- [x] Abrir el formulario sin cuentas y bloquear el registro mientras no exista seleccion valida.
- [x] Verificar E2E dirigida **4/4**, Playwright **220 aprobadas / 12 integraciones MariaDB opt-in omitidas**, frontend **26/26**, ESLint y build.
- No hay cambios de API, backend, permisos, migraciones o MariaDB; el servicio conserva la validacion transaccional de la cuenta por empresa.
- ERP **79%** / MVP navegable **98%**. Siguiente brecha: selectores de almacen en reservas y recepciones/despachos que siguen usando una pagina fija, sujeto a revisar el efecto en el flujo y la trazabilidad.

## Selectores de almacen en recepciones y despachos - 2026-12-22

- [x] Reemplazar la precarga fija de almacenes por `SelectorRemoto` activo y paginado en el modal de recepcion/despacho.
- [x] Separar el error de consulta del documento del error de consulta del catalogo; habilitar reintento de almacenes sin cerrar el flujo.
- [x] Verificar seleccion y envio de `almacen_id` sin enviar `empresa_id`, conservando el reinicio de lotes manuales al cambiar almacen.
- Verificacion: Playwright dirigida **6/6**, suite completa **220/232 aprobadas y 12 integraciones reales opt-in omitidas**, frontend **26/26**, ESLint, Vite build y diff check. No se modifico PHP.
- Sin cambios de esquema, API o MariaDB. ERP **79%** / MVP navegable **98%**; la corrida usa mocks, no prueba contencion real.
- Proxima tarea verificable: migrar las precargas de almacenes/productos del panel de reservas y Kardex a selectores con busqueda/paginacion, conservando disponibilidad y filtros aplicados.

## Almacenes remotos en reservas y filtros paginados de Kardex - 2026-12-22

- [x] Sustituir la precarga de 100 almacenes del panel de reservas por busqueda remota; conservar consulta de disponibilidad, idempotencia de escritura y reintentos.
- [x] Sustituir los catalogos locales de 100 almacenes/productos en Kardex por selectores remotos, con `controla_existencias=1` para productos.
- [x] Mantener las etiquetas de los filtros aplicados aun si se buscan otras opciones antes de ejecutar/consultar/exportar.
- Verificacion: E2E dirigida **4/4**, suite Playwright **220/232 aprobadas, 12 integraciones MariaDB opt-in omitidas**, frontend **26/26**, ESLint y build. Sin cambios PHP; `git diff --check` pendiente del cierre del commit.
- No cambia logica de negocio, permisos, APIs ni esquema. La E2E usa mocks y no representa contencion real de MariaDB.
- ERP **79%** / MVP navegable **98%**. Proximo: continuar con catalogos remotos faltantes verificables, despues priorizar una E2E opt-in con un esquema de prueba aislado autorizado.

## Cajas remotas para sesiones de tesoreria - 2026-12-22

- [x] Buscar cajas activas en el filtro de sesiones y al abrir una caja; quitar la dependencia de los primeros 100 registros.
- [x] Exigir seleccion explicita antes de abrir y derivar el tipo de cambio inicial desde la caja elegida.
- [x] Verificar apertura, filtro, errores pendientes y uso movil; solicitudes sin contexto de empresa cliente.
- Verificacion: Playwright dirigida **3/3**, frontend **26/26**, ESLint, Vite build y `git diff --check`. Sin cambios backend ni MariaDB.
- Integracion MariaDB opt-in sin ejecutar en este bloque. ERP **79%** / MVP navegable **98%**.
- Proxima tarea: seguir eliminando limites locales de catalogos empresariales y revisar si algun endpoint necesita una consulta remota por busqueda/paginacion.

### Libro de movimientos de tesoreria: filtros remotos - 2026-12-22
- [x] Los filtros de caja y cuenta bancaria usan busqueda/paginacion remota de catalogos activos (25 por pagina), conservan etiqueta al imprimir y excluyen `empresa_id` del cliente.
- [x] Cobertura E2E dirigida: busqueda remota de ambos catalogos, consulta filtrada, respuesta atrasada y exportacion.
- [x] Continuar con las precargas fijas restantes en formularios operativos; los catalogos de tesoreria se migraron a busqueda/paginacion remota y el suite completo quedo verde.

### Seleccion remota de origen en tesoreria - 2026-12-22
- [x] Los formularios de ingresos/egresos manuales y transferencias buscan cajas/cuentas activas mediante el selector remoto y no dependen de una primera pagina fija de 100.
- [x] Las sesiones abiertas se filtran por la caja seleccionada y el contexto se reinicia al cambiar de origen; permanecen moneda, conversion y permisos actuales.
- [x] Verificar y sustituir las cargas restantes de sesiones ligadas a cajas en reversiones/reembolsos; todos los selectores consultan por `caja_id` con busqueda y paginacion remota.

### Sesiones de caja en reversiones y reembolsos - 2026-12-22
- [x] Consultar sesiones en reversiones/reembolsos con filtro por la caja relacionada y pagina remota; para transferencias, cargar origen y destino por separado.
- [x] Mantener la opcion de reintento acotada al selector fallido y exigir una sesion seleccionada antes de habilitar la confirmacion.
- [x] Suite Playwright completa **223 aprobadas / 12 integraciones MariaDB opt-in omitidas**; frontend **26/26**, ESLint, Vite build y `git diff --check` aprobados.

### Portal SaaS: busqueda y paginacion de suscripciones - 2026-12-22
- [x] Sustituir la precarga de empresas de hasta 100 filas por `SelectorRemoto` y el endpoint paginado `/plataforma/empresas`; el selector envia el PAT con `session="plataforma"`.
- [x] Paginar el historial de suscripciones a 25 y descartar/ocultar el estado de otra empresa o pagina mientras responde la consulta actual.
- [x] E2E dirigida 9/9, Playwright completo 223 aprobadas / 12 integraciones MariaDB opt-in omitidas, frontend 26/26, ESLint y build aprobados; E2E dirigida repetida 9/9 tras el ajuste final de estado obsoleto.
- No se modificaron backend, API, migraciones ni base de datos. La aceptacion E2E con MariaDB sigue opt-in y no se ejecuto con una base no verificada.
- Siguiente pendiente verificable: sustituir la carga fija de hasta 100 formulas en el formulario de orden de fabricacion por busqueda/paginacion remota (`GET /api/fabricacion/formulas` ya admite `buscar`, `activo` y paginacion), manteniendo aislamiento y seleccion de version publicada.

### Selector de formulas de fabricacion paginado - 2026-12-22
- [x] Sustituir la consulta de hasta 100 formulas por selector remoto con `activo=1`, busqueda y paginas de 25, usando el filtro de codigo/nombre ya disponible en la API.
- [x] Mantener la seleccion de version publicada mediante la consulta de detalle existente; invalidar el dialogo/solicitud de versiones al cambiar empresa; no cambiar permisos ni el payload al planificar.
- [x] E2E dirigida 1/1 incluye pagina 2, busqueda, cambio de empresa y seleccion; frontend 26/26, ESLint/build y suite Playwright 223 aprobadas / 12 integraciones MariaDB opt-in omitidas.
- Sin cambios de backend, API, migraciones o MariaDB. ERP 79% / MVP navegable 98%.
- Siguiente: continuar con capacidades operativas independientes; mantener contabilidad definitiva, WIP valorizado e integracion fiscal bloqueados hasta validaciones profesionales/oficiales correspondientes.

## Priorizacion por brechas funcionales y bloqueos - 2026-12-23

Esta matriz reemplaza el uso de pendientes historicos aislados como si describieran el estado actual. Solo se reabre una funcionalidad terminada ante una regresion reproducible.

| Area | Estado funcional verificado | Trabajo programable restante | Dependencia/bloqueo real | Impacto |
|---|---|---|---|---|
| Fabricacion | Formulas versionadas, ordenes, reservas, consumo real idempotente con trazabilidad, mermas y avances preliminares existen. | Integraciones E2E/InnoDB solo para escenarios aun no cubiertos; extender reportes operativos si hay una brecha concreta. No duplicar consumo/reserva. | Recepcion de producto terminado valorizado, WIP y costo final requieren politica contable aprobada. | Alto |
| Importaciones | Expedientes de embarque, vinculos a ordenes/recepciones, eventos, exportacion y previsualizacion de reparto por cantidades verificables. | Capturar conceptos/documentos de gasto de forma operativa y producir distribucion preliminar con fuentes verificables; sin duplicar facturas ni obligaciones. | Capitalizacion, recuperabilidad tributaria, bases por valor/peso/volumen y tipo de cambio requieren documentos fuente y revision contable/legal. | Alto |
| Contabilidad | Existe propuesta configurable de politica y calculos preliminares; no se generan asientos definitivos. | Maestros/periodos configurables, reglas no publicadas y vouchers en borrador/reportes preliminares, sin mapa PCGE supuesto ni contabilizacion. | Catalogo PCGE completo, moneda funcional, reglas finales y aprobacion profesional antes de publicar/postear asientos. | Alto |
| Comercial/compras/tesoreria | Circuitos principales de cotizacion, pedido, despacho/servicio, documentos no fiscales, factura proveedor, cartera, cobros/pagos, devolucion/reembolso y caja/bancos estan implementados. | Continuar solo ante brechas funcionales concretas; integrar sus saldos/documentos a borradores contables una vez disponibles. | Emision fiscal y reconocimiento contable definitivo no se derivan de documentos internos. | Alto |
| Reportes | Hay reportes operativos, cartera, inventario, ventas, compras, servicios y exportaciones CSV por permisos. | Reportes contables preliminares dependen de periodos/vouchers; reportar importacion/produccion solo con fuentes persistidas. | Estados financieros oficiales requieren asientos y politica aprobada. | Medio/alto |
| Administracion SaaS | Planes, limites configurables, prueba, activacion/renovacion manual y restricciones de escritura existen. | No se identifica un bloque de implementacion pendiente sin evidencia de brecha; pasarelas de pago no forman parte del MVP autorizado. | Cobro automatico requiere proveedor y credenciales externos. | Medio |
| Facturacion electronica | La emision fiscal permanece deshabilitada; documentos comerciales internos no se declaran fiscales. | Componentes independientes comprobables pueden avanzar sin producir XML enviable ni activar emision. | Verificar artefactos oficiales completos/vigentes. El Anexo 8/Catalogo 03 completo no se pudo recuperar; la guia oficial solo muestra ejemplos. | Alto, bloqueado para emision |
| Pruebas | SQLite y varias E2E/InnoDB selectivas tienen cobertura; no todas las integraciones optativas se ejecutan en la suite normal. | Completar E2E reales y concurrencia para bloques nuevos en esquemas MariaDB aislados verificados/autorizados; no usar la base principal. | Destino aislado y autorizado, fixtures ficticios y preflight satisfactorio. | Alto |
| Preparacion productiva | No se ha publicado/deplegado. | Cerrar checklist operativo, monitoreo, secretos, respaldos/restauracion, politicas de sesion y pruebas de despliegue local reproducibles. | Dominios, certificados, credenciales y aceptacion operativa externa. | Alto, no bloquea desarrollo local |

## Orden funcional activo - 2026-12-23

1. Importaciones: gastos de referencia y distribucion preliminar sin crear CxP ni capitalizar.
2. Contabilidad: periodos y vouchers editables en borrador sin asiento publicado; no asumir PCGE.
3. Integrar y probar ambos flujos con contexto multiempresa, permisos, reversibilidad e idempotencia.
4. Añadir reportes preliminares solo sobre datos persistidos y con su limite claramente visible.
5. Ejecutar E2E/InnoDB aislados una vez haya preflight especifico y destino permitido.
6. Mantener los bloqueos de recepcion valorizada/WIP, contabilizacion definitiva y emision fiscal separados del trabajo operativo.

ERP **79%** / MVP navegable **98%** se conserva hasta verificar nuevos flujos integrados y cerrar las pruebas correspondientes.

## Estado actualizado tras el bloque funcional integrado - 2026-12-23

| Area | Estado actual | Siguiente trabajo programable | Bloqueo o prueba pendiente | Impacto |
|---|---|---|---|---|
| Fabricacion | Ordenes, reservas, consumo idempotente, mermas, resultados preliminares, reporte paginado y CSV operativo. | Usar el reporte operativo en consultas integradas; no duplicar operaciones ya terminadas. | Recepcion de producto terminado al inventario valorizado, WIP y costo permanecen deshabilitados hasta aprobar la politica. E2E/InnoDB de este bloque pendiente. | Alto |
| Importaciones | Expedientes y eventos; documentos/gastos de referencia persistidos con clave idempotente y distribucion preliminar por cantidad entre recepciones de unidad comun. | Reportar los gastos/distribuciones persistidos y avanzar documentos de soporte con reglas de acceso y retencion verificables. | Capitalizacion, tratamiento tributario, bases de valor/peso/volumen y cambio requieren documentos y revision profesional; MariaDB aislada pendiente. | Alto |
| Contabilidad | Cuentas manuales, periodos mensuales y vouchers balanceados/editables en borrador, con API y pantalla; ningun asiento se publica. | Balanza preliminar agregada solo de borradores; reglas de integracion permanecen configurables y no contabilizantes. | PCGE, moneda funcional, reglas definitivas y contabilizacion requieren aprobacion profesional. No llamar oficiales a reportes preliminares. | Alto |
| Reportes | Reportes empresariales existentes y nuevo avance operativo de fabricacion con CSV. | Reporte preliminar contable y reporte de importaciones cuando las fuentes guardadas lo permitan. | Estados financieros oficiales esperan asientos aprobados; no se confirma E2E real MariaDB para migraciones del 23/12. | Medio/alto |
| Comercial, compras y tesoreria | Circuitos funcionales existentes, sin cambios de reglas de negocio en este bloque. | Solo atender brechas reproducibles; integrar documentos a vouchers borrador despues de validar reglas. | La suite del navegador es mockeada; 12 pruebas reales optativas quedaron omitidas. | Alto |
| Administracion SaaS | Planes, limites y activacion manual implementados. | Sin brecha nueva demostrada en este bloque. | Pasarela real depende de proveedor y credenciales externas; no requerida para desarrollo local. | Medio |
| Facturacion electronica | Componentes internos de preparacion, sin emision fiscal. | Continuar piezas independientes solo si pueden validarse sin emitir ni inventar catálogos. | Anexos/Catalogos oficiales completos y vigentes pendientes de verificacion; emision continua apagada. | Alto, bloqueado para emision |
| Pruebas | PHPUnit 534/534 y Playwright 225 aprobadas; 12 E2E reales opt-in omitidas. | Ejecutar E2E real y pruebas de concurrencia de las nuevas operaciones en MariaDB aislada. | Falta identificar y pasar preflight de una base aislada autorizada sin tocar bases principales o historicas. | Alto |
| Preparacion productiva | Sin despliegue externo. | Mantener checklist y pruebas repetibles de despliegue. | Dominio, certificados, secretos, observabilidad y aceptacion manual dependen de recursos/operadores externos. | Alto, no bloquea desarrollo |

Las tres migraciones aditivas del 23/12 permanecen pendientes de MariaDB. El cierre de este bloque se limita a SQLite, API simulada de Playwright, lint, build y estilo; no acredita ejecucion real ni concurrencia InnoDB.

### Orden activo

1. Implementar balanza preliminar de vouchers borrador, nunca como estado financiero oficial.
2. Completar reportes de importacion sobre gastos/distribuciones persistidos, sin capitalizar.
3. Ejecutar E2E real de los bloques nuevos solo tras preflight y destino MariaDB aislado/autorizado.
4. Avanzar otros modulos independientes de validacion profesional o SUNAT; mantener final posting, ingreso valorizado de produccion y emision fiscal apagados.

ERP **79%** / MVP navegable **98%** se mantiene sin inflar por pruebas con mocks o migraciones pendientes.

## Prioridad actualizada - balanza preliminar lista - 2026-12-23

- **Terminado:** balanza informativa de vouchers en borrador, agrupada por cuenta/moneda, con descuadre y CSV seguro. Permisos empresariales y periodo se validan en backend; no se contabiliza.
- **Pendiente de programacion:** reporte de importacion sobre los gastos/distribuciones ya persistidos, por moneda y sin sumar monedas distintas ni capitalizar. Luego avanzar integraciones nuevas solo donde exista una brecha concreta.
- **Pruebas pendientes:** MariaDB/InnoDB aislada para migraciones y escrituras nuevas, E2E real React-Laravel-MariaDB y concurrencia; no usar `camdix_erp` ni demo como sustituto de una base aislada.
- **Bloqueado por validacion profesional:** publicar vouchers, asientos definitivos, WIP y recepcion valorizada de producto terminado.
- **Bloqueado por validacion oficial externa:** emision fiscal real y catalogos SUNAT no verificados integralmente.

ERP **79%** / MVP navegable **98%** se mantiene; cobertura mock y pruebas SQLite no acreditan integracion productiva.

Verificacion de esta actualizacion: PHPUnit **536/536, 6.747 aserciones**; E2E dirigida de contabilidad **1/1**; unitarias frontend **26/26**, ESLint, Vite build, Pint y `git diff --check` aprobados. No se ejecutaron migraciones ni se conecto a MariaDB.

## Resumen preliminar de importaciones implementado - 2026-12-23

- **Terminado:** consulta y exportacion de totales de documentos/gastos de referencia y sus distribuciones guardadas, agrupados estrictamente por moneda. No se convierten importes ni se calcula costo capitalizable.
- **Terminado:** tabla compacta en el detalle de importacion, estados de carga/error/reintento y descarga condicionada a `reportes.exportar`; el backend vuelve a validar `compras.importaciones.ver` y el expediente de la empresa activa.
- **Pruebas:** `SeguimientoImportacionApiTest` **17/17, 174 aserciones**; E2E del flujo de importacion y resumen **1/1**; frontend **26/26**, ESLint, build, Pint, rutas y diff check aprobados.
- **Pendiente de programacion:** espacio de configuracion de reglas de integracion contable guardadas como borrador/revision, sin activar eventos ni crear vouchers automáticamente. Debe incluir API, permisos, relaciones a cuentas de la misma empresa, pantalla y pruebas. No asumir reglas PCGE, bases de calculo o reconocimiento definitivo.
- **Pruebas pendientes:** MariaDB aislada, E2E React-Laravel-MariaDB y concurrencia; requieren preflight de un destino aislado autorizado. No se puede declarar integracion real por SQLite o API mock.
- **Bloqueado profesionalmente/externamente:** contabilizacion definitiva, WIP y recepcion valorizada; emision fiscal y catalogos oficiales SUNAT completos.

La suite backend completa mas reciente anterior a esta ampliacion fue **536/536**. Esta ampliacion cerro con regresion completa del modulo afectado, no con una segunda suite general. ERP **79%** / MVP navegable **98%**.

## Estado funcional y bloqueos - reglas preliminares - 2026-12-23

| Clasificacion | Estado |
|---|---|
| Funcionalidad terminada | Reglas empresariales preliminares consultables y editables, con permisos; codigo unico por empresa; cuentas activas distintas verificadas por tenant; auditoria de usuario creador/actualizador. La UI declara que no hay automatizacion. |
| Migraciones pendientes de MariaDB | Tabla aditiva de reglas y concesion aditiva de permisos a roles de sistema. No correr sobre la base principal. Las pruebas actuales usan SQLite. |
| Programacion pendiente | La integracion automatica de eventos con vouchers no esta habilitada. Para completarla se necesitan reglas contables aprobadas, no basta con guardar una referencia a cuentas. Buscar brechas operativas independientes en importaciones, fabricacion, reportes y SaaS en lugar de conectar asientos por suposicion. |
| Bloqueado por validacion profesional | PCGE completo, moneda funcional, bases de calculo, mapeos, WIP/capacidad, mermas/variaciones, capitalizacion de importaciones, contabilizacion y publicacion definitiva. |
| Bloqueado por validacion oficial | Emision fiscal y validacion completa de artefactos/reglas SUNAT permanecen deshabilitadas. |
| Pruebas pendientes | PHPUnit **540/540**; Playwright **225 aprobadas / 12 opt-in omitidas**. Las integraciones reales React-Laravel-MariaDB y concurrencia InnoDB siguen sin ejecutarse: requieren usar solo un esquema aislado cuya identidad, migraciones y datos ficticios se hayan verificado. La corrida SQLite/mock no constituye evidencia de estas integraciones. |

No recalcular ERP **79%** / MVP navegable **98%** hasta cerrar un bloque comercial mayor y sus pruebas integradas. El estado actual protege expresamente la contabilidad definitiva y la emision fiscal.

## Clasificacion vigente de pendientes - 2026-12-24

| Clasificacion | Estado / siguiente accion |
|---|---|
| Programacion | Este bloque cierra reglas contables preliminares, adjuntos privados de gastos de importacion y su flujo React/API. La E2E de resultados preliminares de fabricacion verifica la ruta operativa sin valorizacion. Elegir el siguiente bloque por una brecha funcional reproducible; no repetir selectores ni auditorias terminadas. |
| Pruebas | Dos esquemas MariaDB XAMPP aislados y ficticios tienen 93 migraciones y 139 tablas. PHPUnit completo **543/543, 6.923 aserciones**; frontend **26/26**; Playwright normal **225/240** con 15 integraciones MariaDB opt-in omitidas; ESLint, build, Pint y `git diff --check` aprobados. Las 15 integraciones opt-in reales pasaron distribuidas entre una corrida combinada y reintentos dirigidos, no en un único lote verde. Esta cobertura no sustituye aceptación manual ni pruebas de despliegue. |
| Migraciones / prueba | `camdix_erp` tiene 27 migraciones pendientes. No se aplicaron: faltan preflight de contenido sensible y respaldo restaurable verificado. Los esquemas aislados no son respaldo ni sustituto de la base principal. |
| Concurrencia | La cancelacion concurrente de orden de fabricacion se probo con MariaDB/InnoDB, solicitudes independientes y observacion de bloqueos en `PROCESSLIST`. Agregar pruebas solo ante brechas concretas en operaciones criticas adicionales; SQLite no demuestra concurrencia real. |
| Aprobacion contable | Mantener bloqueados asientos definitivos, reglas activables, WIP, recepcion valorizada de produccion, liquidacion contable y capitalizacion de importaciones hasta una politica profesional aprobada. Vouchers y reportes actuales son borradores/preliminares. |
| Validacion tributaria | Mantener apagada la emision fiscal. Requiere artefactos y validacion oficial vigente de SUNAT; el trabajo independiente no debe emitir comprobantes fiscales. |
| Preparacion productiva | No hay despliegue. Dominio/certificados, secretos, observabilidad, respaldo/recuperacion y aceptacion operativa requieren preparacion externa. No realizar push ni despliegue desde esta etapa. |

Estimaciones sin cambio: ERP **79%** y MVP navegable **98%**. Los porcentajes no representan aceptacion manual ni preparacion para produccion.

## Estado autoritativo de cierre técnico - 2026-12-24

Este bloque prevalece sobre secciones históricas anteriores de este plan. La etiqueta v0.1.0-rc.1 se conserva sin modificar. El trabajo está en la rama feature/umbrales-inventario; el cierre en main requiere que regresiones y revisión de cambios queden verdes.

### Evidencia técnica local

- camdix_erp tiene 97 migraciones Ran, 0 Pending y 145 tablas. Antes de aplicar el lote no destructivo autorizado, se comparó un respaldo con su restauración aislada, se verificaron los conteos por tabla y migrate --pretend no mostró DDL destructivo.
- camdix_erp_release_test_20261224_191500 y camdix_erp_concurrency_test_20261224_193000 tienen 97 migraciones Ran y 145 tablas; solo contienen datos ficticios/sintéticos conocidos. No borrar ni reutilizar esos datos fuera de pruebas.
- Se incorporaron solicitudes de compra, invitaciones de membresía y activos fijos preliminares con migraciones aditivas, API, permisos, UI y pruebas. Los flujos no crean efectos contables/fiscales definitivos.
- Evidencia E2E real MariaDB: 14 pruebas previas + 2 nuevas de solicitudes/activos pasaron serialmente, y 1 prueba del portal SaaS pasó aparte: 17 aprobadas en tres corridas. El E2E real de invitación por correo espera proveedor/buzón de prueba.
- Verificación completa cerrada luego de la corrección de ApiRouteMiddlewareTest: PHPUnit 565/565 (7,203 aserciones), pruebas frontend 26/26, Playwright 228 pasaron/15 E2E reales opt-in omitidas, Pint, ESLint, Vite build y git diff --check aprobados.
- No afirmar 100% de programación: fabricación valorizada/WIP, cierre de inventario, parte de comercial/fiscal, integraciones contables definitivas, letras y reportes/administración aún tienen brechas o validaciones externas, detalladas en MATRIZ_COBERTURA_FUNCIONAL.md.

### Clasificación del trabajo que resta

| Clase | Estado y siguiente acción |
|---|---|
| Programación | Completar brechas concretas por módulo según la matriz; priorizar operaciones con valor comercial y completar API, permisos, UI, pruebas y migración aditiva cuando corresponda. |
| Integración técnica | Las E2E reales de solicitudes y activos pasaron 2/2. Invitación por correo requiere proveedor/buzón de prueba. Mantener pruebas InnoDB únicamente en esquemas aislados identificados y conservar fixtures. |
| Validación profesional | Mantener sin posting definitivo WIP, valorización de producción, reglas contables, importaciones capitalizables y depreciación contabilizada hasta que un profesional apruebe políticas/versiones. |
| Validación tributaria | Mantener emisión fiscal deshabilitada hasta comprobar fuentes y artefactos oficiales vigentes; ninguna E2E debe enviar documentos reales. |
| Aceptación del usuario | Pendiente: recorrer CHECKLIST_ACEPTACION_FUNCIONAL.md manualmente con cuentas ficticias. |
| Preparación productiva | Pendiente: proveedor de correo, dominio/TLS, secretos de ambiente, monitoreo, RPO/RTO, respaldo cifrado/restauración y autorización de despliegue. |

### Próximo bloque

El bloque E2E real de solicitudes y activos está cerrado. Próximo: escoger una brecha programable del inventario/cierre o comercial de la matriz; mantener el correo de invitaciones como pendiente de entorno y no repetir la suite completa sin cambios de código pertinentes.

## Avance - cierres, letras, importación y recuperación - 2026-12-24

### Terminado

- Inventarios: cierre/reapertura auditados de períodos terminados, con snapshot histórico por almacén/producto, versiones, hash, filtros, permisos y UI; sin afectar movimientos ni contabilización.
- Tesorería: letras por cobrar y pagar ligadas a cuotas existentes; registro idempotente exacto, aceptación, protesto y anulación con historial. El instrumento no reemplaza ni aumenta la obligación base.
- Importaciones: distribución preliminar por importe recibido además de por cantidad, con snapshot por recepción y moneda homogénea.
- Identidad: recuperación de contraseña con respuesta neutral, enlace de un uso, política fuerte y revocación de PAT.
- MariaDB aislada release_test: respaldo SHA-256 verificado mediante restauración aparte; cinco migraciones nuevas aplicadas al esquema aislado y estado 102 Ran/0 Pending. `camdix_erp` permanece intacto.

### Verificación de bloque

- PHPUnit dirigida: 40/40 (325 assertions); Playwright dirigido con mocks: 5/5; frontend unitario: 26/26; ESLint, build, Pint y diff-check aprobados.
- Integración real de las nuevas operaciones contra MariaDB aún pendiente; no confundir migración aplicada con recorrido real de pantalla/API.

### Orden activo

1. E2E reales de cierre, letras y distribución preliminar contra MariaDB aislada; conservar fixtures y no reutilizar credenciales/datos ficticios como reales.
2. Completar brechas comerciales verificables: nota de débito, bonificaciones y documentos de anticipo según alcance contractual existente.
3. Completar reportes y flujos de conciliación/diferencia cambiaria que puedan operar sin posting contable definitivo.
4. Continuar fabricación/importaciones con simulaciones versionadas; mantener bloqueados WIP/capitalización/posting definitivo sin aprobación profesional.
5. Continuar componentes fiscales independientes verificables; emisión permanece apagada hasta validación oficial.

La matriz distingue avance programable estimado, integración, aprobaciones, aceptación manual y preparación para producción. No se declara 100%.

## Integración real de cierres, letras e importaciones — 2026-12-24

- `laravel-cierres-inventario-integration.spec.js`: **1/1** contra MariaDB aislada; completó onboarding, cierre del período finalizado, reapertura con motivo y lectura de eventos persistidos.
- `laravel-integration.spec.js`: **1/1**. El flujo existente de compra, venta, obligaciones, cobranza y conciliación ahora verifica el reparto preliminar de importación por valor recibido, además de registrar y aceptar una letra por cobrar vinculada al saldo exacto de una cuota.
- `route:list --path=api --except-vendor` compiló **363 rutas**. Las cinco migraciones del bloque quedaron `Ran` en release_test (102 Ran/0 Pending); esta corrida no ejecutó migraciones.
- Se corrigió la matriz para reflejar las integraciones ya demostradas. Permanecen brechas funcionales distintas: nota de débito/bonificación independiente, reportes cambiarios no contables, WIP/valoración configurable y ledger preliminar, entre otras.
- La salida final de PHPUnit y de calidad se anotará tras concluir sus procesos activos; no declarar 100% de programación ni confundir la integración de estos flujos con aceptación integral del ERP.

## Estado más reciente verificado — 2026-12-24

- Se cerró el bloque de notas de débito internas, liquidación preliminar de importación y bloqueo de movimientos en períodos de inventario cerrados. La E2E integral real en MariaDB aislada pasó después de añadir emisión/reversión de nota de débito y validar la liquidación preliminar de importación.
- La migración aditiva de notas de débito está `Ran` únicamente en `camdix_erp_release_test_20261224_191500` (**104 Ran / 0 Pending**); continúa sin aplicar en `camdix_erp`.
- PHPUnit completo: **595 pruebas / 7,478 aserciones**. Frontend unitario **26/26**, E2E mock dirigida **2/2**, Vite build aprobado. El cierre final de lint, Pint y `git diff --check` se hará con el bloque de centros de costo.
- **Orden activo:** incorporar centros de costo por empresa a comprobantes borrador, sin posting definitivo; luego continuar con WIP/valoración preliminar de fabricación, distribución/escenarios de importación, reportes contables y demás brechas programables de la matriz.
- Sincronizar la etiqueta histórica `v0.1.0-rc.1`; los cambios nuevos permanecen locales y no se hará push. No declarar el 100%: aceptación del usuario y validaciones contables/tributarias/productivas siguen separadas.

## Estado y siguiente bloque — 2026-12-24

- Verificación consolidada actual: PHP **605/605 pruebas, 7,612 aserciones**; frontend unitario **26/26**; Playwright **234 aprobadas / 18 omitidas** (casos reales con MariaDB protegidos por opt-in); ESLint, Vite build, Pint y diff-check aprobados.
- Incluidos en el bloque: cierres/reaperturas de inventario con guard de movimientos, centros de costo en comprobantes contables borrador y snapshots versionados de simulación de costo/WIP por orden. No se contabilizó ni se incorporó producto terminado.
- El esquema aislado MariaDB consultado tiene **104 migraciones Ran y 3 Pending** para los dos bloques nuevos. SQL revisado con `migrate --pretend`; migración real no ejecutada porque sigue pendiente el preflight y respaldo restaurable compatible con la política de datos de autenticación.
- Próximo bloque programable: reporte/exportación de diferencias de cambio operativo por período y moneda; no crear asientos. Luego implementar bonificación comercial como operación independiente solo en el alcance no fiscal ya soportado, y revisar anticipos/relaciones pendientes en la matriz.
- Después: extender simulación de fabricación/importaciones, ledger preliminar y estados financieros simulados; dejar ejecución definitiva bloqueada por aprobación contable. Continuar piezas técnicas fiscales únicamente con artefactos verificables, sin emisión real.
- No declarar el 100% ni la aceptación del usuario. Mantener la matriz como estado de programación por módulo, separar integración, aprobaciones profesionales, pruebas manuales y preparación productiva.

## Siguiente bloque funcional — distribución de importaciones por peso y volumen

- La distribución preliminar existente cubre cantidad y valor. Completar peso/volumen solo con atributos configurables y explícitos de producto; no inferirlos desde la unidad de compra ni usar valores ficticios.
- Persistir unidades físicas canónicas y snapshots usados para cada distribución. Si alguna línea carece del dato, la suma seleccionada es cero o hay artículos incompatibles, rechazar el cálculo con errores por línea; nunca repartir residuales silenciosamente.
- Mantener cálculo preliminar versionado/idempotente en empresa activa. No capitalizar stock, originar CxP ni crear asientos hasta aprobación profesional.
- Implementación completa: migración aditiva, modelo/producto API y formulario, servicio de asignación, pantalla de expediente, permisos ya existentes, Feature/E2E, y documentación. Validar primero que `productos` no contenga ya atributos físicos equivalentes.
- Continúan bloqueadas las políticas profesionales de contabilización final, normas/documentos fiscales no verificados y las operaciones externas de producción.

## Estado de programación — 2026-12-24 (simulaciones y bases físicas)

- Cerrado el bloque de tasa periódica de depreciación de saldo decreciente, mediciones explícitas de producto para distribución de importación por peso/volumen y simulaciones inmutables de reglas de integración contable. La UI y API de cada bloque se añadieron con pruebas; las simulaciones no publican ni cambian datos financieros/inventarios.
- Migraciones creadas, pendientes de revisión y aplicación en MariaDB: depreciación, bases físicas de producto/distribución y snapshots de simulación contable. No se ejecutaron; revisar SQL y destino aislado/preflight antes de cualquier DDL.
- Prueba de concurrencia de cancelación de fabricación: se corrigió la detección del lock waiter para usar `INNODB_LOCK_WAITS`; falta la corrida real de esa prueba en MariaDB 10.4.32 aislada. SQLite no sustituye esa evidencia.
- **Bloqueos externos/profesionales:** asientos definitivos, recepción valorizada/WIP y liquidación contable de fabricación/importaciones esperan política aprobada. Emisión fiscal continúa apagada hasta validar los artefactos oficiales. Aceptación manual y producción siguen pendientes.
- **Siguiente tarea:** terminar fixtures/guía de demo de estos tres bloques si se acoplan al seeder existente; después elegir la siguiente brecha programable concreta de la matriz, priorizando funciones completas de tesorería, compras/comercial y reportes sin duplicar deuda ni postear asientos.
- No recalcular la programación global como 100%. La matriz conserva porcentajes por módulo y evidencia; la próxima consolidación actualizará cifras tras concluir las pruebas completas.

## Actualizacion de plan - 2026-12-24

Bloque verificado: simulacion de depreciacion de saldo decreciente configurable, distribucion preliminar de importaciones por peso/volumen y simulaciones hipoteticas versionadas de reglas de integracion contable. Se conectaron API, persistencia, pantallas y casos de prueba; no se contabiliza ni capitaliza.

Criterios: PHPUnit 628/628 (7,958 aserciones), frontend unitario 26/26, Playwright 238 aprobadas / 18 omitidas, E2E real de concurrencia 1/1, Pint/ESLint/build Vite aprobados. Quedan tres migraciones aditivas Pending en MariaDB. No se ejecutaron.

Continuar con brechas de programacion que no dependen de aprobacion contable o tributaria. Mantener deshabilitadas la contabilizacion definitiva, la recepcion valorizada en inventario y la emision fiscal. Los pendientes externos, pruebas opt-in, aceptacion manual y preparacion de produccion permanecen separados de programacion.

## Proximo bloque verificado en preparacion - 2026-12-24

- Fabricacion/contabilidad preliminar ahora cuenta con configuracion de escenarios por version y salidas trazables, manteniendo efectos definitivos bloqueados.
- La cobertura aproximada queda en Fabricacion 72% y Contabilidad 70%. No se incrementa el porcentaje global ni se declara 100%.
- Pruebas dirigidas pasaron 50/50 (590 aserciones); falta registrar la suite completa y la regresion E2E amplia que se ejecutan ahora. Continuar con la siguiente brecha de la matriz al cerrar estas verificaciones.

### Cierre de pruebas del escenario configurable

La suite PHP completa paso 632/632 (7,983 aserciones). En Playwright, 197 pasaron en la corrida amplia y se corrigieron/revalidaron 3/3 casos de selector ambiguo. npm test 26/26, ESLint, Vite build, Pint y git diff --check pasaron. La siguiente brecha sigue siendo una fila programable pendiente de la matriz; no elevar el global a 100%.

## Bloque cerrado: política preliminar de importación configurable — 2026-12-24

- Versionar opciones empresariales para bases de distribución, conceptos permitidos, escenarios de tributos no recuperables, almacenamiento necesario y otros costos.
- El preview refleja exactamente la política de esa versión. Tributos recuperables permanecen excluidos; tasas históricas se registran por operación. No publicar efectos financieros ni de existencias.
- Evidencia de cierre: `PoliticaContableApiTest` + `PrevisualizacionCostosContablesTest` **14/14 (108 aserciones)**; Playwright dirigida **1/1**; PHP completo **634/634 (8,021 aserciones)**; frontend unitario **26/26**, ESLint, Vite build, Pint y diff-check aprobados.
- Siguiente: tomar de `MATRIZ_COBERTURA_FUNCIONAL.md` una brecha operativa aún programable (no factura fiscal ni posting definitivo), completar el flujo en backend/API/UI y probarlo. Mantener aparte aprobaciones contables/tributarias, aceptación humana e infraestructura productiva.

## Siguiente brecha tras el reporte de conteos - 2026-12-24

La consulta/exportacion de conteos fisicos esta implementada y verificada en SQLite y E2E UI. Continuar con brechas funcionales reales de la matriz (comercial/compras/tesoreria) sin duplicar ajustes existentes. Mantener aparte los cierres de inventario valorizados y cualquier asiento definitivo, que requieren politica contable aprobada.
## Bloque verificado: reportes preliminares de inventario, activos y contabilidad — 2026-12-24

Se añadió consulta/exportación filtrada del historial de conteos, simulación paginada de depreciación de cartera por fecha y presentación financiera preliminar de vouchers no contabilizados. Las consultas empresariales se limitan al contexto validado, aplican permisos y neutralizan fórmulas en CSV. La presentación solo agrupa datos expresos por configuración: no infiere naturaleza contable, no publica estados oficiales ni genera asientos.

Verificación: PHPUnit 642/642 (8,188 aserciones), frontend 26/26, ESLint, build Vite, Pint y `git diff --check`; E2E UI dirigida 1/1 por pantalla y E2E real de presentación financiera 1/1. Se han aprobado 19 pruebas de integración real únicas en corridas seriales separadas sobre `camdix_restoreverify_cierre_20261224_190922_2`. Ese esquema quedó 112 Ran/0 Pending; `camdix_erp` sigue 97 Ran/15 Pending y no fue migrada.

Próximo paso: continuar con la siguiente función programable de la matriz sin repetir estos reportes. Mantener bloqueados el posting contable y la emisión fiscal hasta las aprobaciones pertinentes. Aceptación manual y preparación productiva continúan como indicadores separados.

## Validación estructural UBL Invoice — 2026-12-25

- Cerrada una pieza fiscal local: API/UI aceptan temporalmente un XML del documento financiero de venta y lo validan contra un XSD UBL 2.1 Invoice local, fijado por manifiesto y SHA-256.
- No se interpreta como cumplimiento SUNAT: el validador no aplica el XLSX de reglas, no valida catálogos ni firma, no produce CDR y no emite ni guarda el XML.
- El paquete fuente SFS 2.8 proviene del enlace de SUNAT; la descarga dedicada XSD dio HTTP 403. Se conservaron únicamente el XSD Invoice y 13 dependencias locales, no el paquete binario completo.
- Evidencia: PHP 8.3.37, `artisan test` **664/664 (8,500 aserciones)**, Feature de documentos **17/17 (336)**, Playwright **1/1**, frontend **26/26**, Pint, ESLint, Vite build, route:list y diff-check aprobados. No se creó migración. Base principal 115 Ran / 2 Pending.
- La descarga directa del ZIP XSL 2.1 oficial enlazado por SUNAT (actualización 2026-11-17) respondió HTTP 403; sin bytes no se puede fijar checksum ni verificar si se trata de un renderizador. El flujo actual tampoco persiste un XML UBL por empresa. Se requiere obtener el artefacto oficial desde una fuente verificable y diseñar la generación del XML desde snapshots y catálogos versionados antes de implementar transformación; no asumir que XSD basta. Continuar mientras tanto con otra brecha programable independiente.
- En inventario, la fecha efectiva retroactiva sigue pendiente. No implementarla como simple campo: el orden del promedio ponderado exige una estrategia de replay/versionado y reconciliación.

## Replay retroactivo versionado de inventario - 2026-12-26

Bloque programable implementado y probado: fecha efectiva separada del registro, orden determinista, recosteo promedio movil, proyecciones fisicas y valorizadas versionadas, simulacion con hash, deteccion de impactos, guard de periodos cerrados, integridad fisica lote/serie/vencimiento, saldo no negativo, idempotencia y publicacion transaccional bajo bloqueo de empresa. Los lectores de Kardex/reportes usan la version activa. No se modifican asientos definitivos ni snapshots de fabricacion.

Validaciones actuales: PHP 685/685 (8,614), frontend 26/26, Vite build y Pint aprobados; E2E real de replay 1/1 y harness de concurrencia InnoDB de dos procesos aprobado. Playwright general completa: 244 aprobadas / 21 omitidas (casos reales opt-in); ESLint final aprobado. La base principal mantiene 117 Ran / 2 Pending; solo el esquema aislado ficticio camdix_erp_concurrency_test_20261226_recalculo_83c1 esta en 119 Ran / 0 Pending.

Continuacion: concluir Playwright/calidad, revisar la matriz funcional completa y retomar brechas programables independientes. La aplicacion de migraciones a la base principal requiere el preflight y respaldo restaurable; no usar comandos destructivos. No declarar 100% ni crear candidata mientras queden brechas programables, integracion o aceptacion pendientes.

## Validación estructural local de notas UBL - 2026-12-26

CreditNote y DebitNote ya se verifican contra los XSD normativos OASIS UBL 2.1 fijados localmente por manifiesto y checksum. Invoice conserva su set estructural SUNAT SFS 2.8. La API/UX no guardan XML, no firman ni transmiten; esto no valida el perfil fiscal peruano. Regresión: backend 691/691 (8,695 aserciones), frontend 26/26, Playwright 244 aprobadas / 21 opt-in omitidas, Pint, ESLint, Vite build y diff-check aprobados.

Preflight y migración local completados: `camdix_erp` quedó 119 Ran / 0 Pending tras clasificar datos con agregados, crear un respaldo DPAPI y cotejar restauración en un esquema nuevo. Evidencia del artefacto y conteos en MATRIZ_COBERTURA_FUNCIONAL.md. No hay push ni nueva etiqueta candidata; permanecen brechas y condiciones pendientes en la matriz.

La regresión backend posterior a la migración terminó en **691/691 (8,695 aserciones)**. Frontend 26/26, Playwright 244 aprobadas / 21 omitidas, ESLint, build Vite, Pint y diff-check también pasaron en el cierre del bloque. La revisión actual de la matriz deja visibles por separado los trabajos dependientes de aprobación profesional, artefactos oficiales, servicios externos, aceptación manual e infraestructura; no se declara 100% mientras siga incompleta la cobertura funcional o la integración.

La demo `camdix_erp_demo_20261216_d4388109` también quedó migrada a **119 Ran / 0 Pending**. El procedimiento protegido/restaurable y la limitación de no correr E2E con escrituras allí están documentados en OPERACION_DESPLIEGUE.md. No se alteraron credenciales ni se recrearon datos demo.

## Historial de versiones del replay de inventario - 2026-12-26

La etapa posterior al motor añadió consulta segura del historial de recálculos y de sus líneas. El API ofrece filtros por producto, almacén y fecha efectiva, paginación y detalles de snapshots/impactos; rechaza acceso cruzado con 404. React separa las consultas de candidatos y del historial, conserva filtros/páginas y descarta respuestas tardías. No se altera la versión vigente al consultar.

Verificación de integración: PHPUnit 688/688 (8,651 aserciones), frontend 26/26, Playwright 244 aprobadas / 21 omitidas, E2E real del historial 1/1 y prueba de carrera InnoDB con dos procesos aprobada. ESLint, build Vite, Pint y validación Git pasaron. camdix_erp sigue en 117 Ran / 2 Pending; el esquema aislado de fixtures del replay tiene 119 Ran / 0 Pending. No se ejecutó migración contra la base principal.

Continuación: volver a las filas parciales de MATRIZ_COBERTURA_FUNCIONAL.md y separar trabajo programable de aprobación contable, validación tributaria, aceptación del usuario y preparación productiva. Las migraciones del replay requieren el procedimiento de seguridad antes de instalarse en la base principal.

## Validación estructural de CreditNote y DebitNote UBL 2.1 - 2026-12-26

Se amplió el endpoint de inspección XML sin crear documentos ni tocar obligaciones financieras. Invoice sigue usando el asset oficial SUNAT SFS 2.8 fijado anteriormente; CreditNote y DebitNote usan los XSD normativos del release UBL 2.1 OS de OASIS. Las 13 dependencias XSD compartidas fueron cotejadas por checksum con ese release y se retuvieron con un manifest local verificable. LIBXML_NONET, límite de carga, DTD/ENTITY denial y la falta de persistencia siguen vigentes.

Verificación dirigida: DocumentosFinancierosVentaApiTest 20/20 y 380 aserciones; Playwright UI 1/1. La interfaz diferencia fuente SUNAT de fuente OASIS y advierte que no valida el perfil SUNAT. Emisión y transmisión fiscal siguen apagadas. La regresión completa se ejecutará al cerrar el bloque.

## RC3 — estado de integración local, 2026-12-27

- Cerrado para esta candidata: las cuatro migraciones RC3 fueron aplicadas sin alterar migraciones históricas; `camdix_erp`, demo y esquema E2E tienen 123/123 aplicadas. Los respaldos locales se cifraron con DPAPI y se restauraron/verificaron en esquemas independientes.
- Integración real ejecutada en esquema E2E ficticio: siete escenarios seleccionados de reportes, CPE de prueba, SaaS simulado, correo de prueba, importación y contabilidad preliminar. Mailpit funciona en Windows nativo y loopback.
- Sigue en programación/validación: quedan flujos empresariales de la matriz que no fueron cubiertos por estos escenarios. Estas verificaciones no elevan por sí solas el porcentaje de programación por módulo.
- Bloqueado por revisión profesional: asientos definitivos, política de inventario/producción/importaciones y cierre contable oficial. Bloqueado por validación normativa/proveedor: emisión/transmisión SUNAT u OSE, firma productiva, CDR fiscal y artefactos/contratos oficiales vigentes.
- Pendiente de aceptación del propietario: ejecutar el checklist completo en la demo, validar usabilidad y accesibilidad manual (incluido lector de pantalla).
- Pendiente productivo: dominio/TLS/secretos del entorno final, monitoreo, capacidad, despliegue y restauración en infraestructura autorizada. Ninguna publicación externa se realizó.
- Cierre automatizado RC3: PHPUnit directo 735/735 (9,262 aserciones); frontend 26/26; Playwright global 245/245 aprobadas y 25 optativas omitidas; 7/7 E2E Laravel/MariaDB habilitadas aparte; ESLint, Vite build, Pint y chequeo Git aprobados. Las integraciones omitidas globalmente no se cuentan como fallidas ni como aprobadas por esa corrida.
- Indicadores separados al cierre: programación por módulo mantiene los porcentajes documentados en la matriz; integración local de las tres bases 123/123 migraciones; aprobación contable y validación tributaria no otorgadas; aceptación de usuario pendiente; preparación productiva externa pendiente.

## Unidades de medida SUNAT

- [x] Precarga idempotente del Catálogo 03 al abrir la gestión de unidades, por empresa y sin reemplazar registros existentes.
- [x] Mantener unidades personalizadas y las asociaciones de productos; verificar aislamiento y repetición segura.
- [ ] Comparar el snapshot con la descarga vigente del Catálogo 03 cuando el artefacto oficial esté accesible y documentar cualquier diferencia antes de actualizarlo.
