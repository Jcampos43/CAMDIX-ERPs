# Instrucciones de desarrollo para CAMDIX ERP

## Proyecto y arquitectura

- CAMDIX ERP es un ERP SaaS multiempresa.
- La arquitectura usa una base de datos compartida. Los datos propios de una empresa deben quedar aislados estrictamente por `empresa_id`.
- El backend está en `backend/` y utiliza Laravel 13 como API REST.
- La base de datos de desarrollo confirmada es MariaDB 10.4.32. La configuración Laravel ofrece conexiones `mariadb` y `mysql`; comprueba la conexión activa antes de tareas que dependan del motor.
- La autenticación API utiliza Laravel Sanctum. La selección de empresa se persiste por token personal de Sanctum.
- Spatie Laravel Permission está instalado con Teams habilitado, `empresa_id` como clave de equipo y `App\Models\Empresa` como modelo de equipo.
- Los permisos forman un catálogo compartido; los roles pertenecen a cada empresa mediante Teams.
- `frontend/` contiene una aplicación independiente React + JavaScript + Vite; los assets de Laravel siguen en `backend/`. Revisa ambos paquetes antes de asumir scripts o pantallas.
- La API cubre autenticacion, empresas, sucursales, membresias, roles, terceros, catalogo, inventario, compras, ventas, obligaciones, tesoreria y reportes. Tesoreria admite transferencias PEN/USD entre cuentas, con importe y tipo de cambio por lado, diferencia cambiaria y reversion compensatoria. El portal de plataforma permite administrar y auditar empresas. La política aprobada para reembolsos y suscripciones está registrada al final de este documento; comprueba el código real antes de describirla como implementada. La facturación fiscal sigue deshabilitada hasta verificar los catálogos, reglas y flujos oficiales vigentes que correspondan.
- La validación local UBL 2.1 es exclusivamente estructural: Invoice usa el XSD retenido de SUNAT SFS 2.8 bajo backend/resources/sunat/ubl21/; CreditNote y DebitNote usan los XSD normativos OASIS bajo backend/resources/ubl21/oasis/. No equivale a validar perfil/reglas/catálogos SUNAT, firma, aceptación o emisión. En esta ruta las cargas se limitan a 5 MB, rechazan DTD/ENTITY, permanecen en memoria y nunca se envían; la validación SUNAT Beta es una ruta aparte con las restricciones de la sección fiscal.
- El módulo de terceros implementa CRUD de clientes y proveedores en la empresa activa. Comprueba `migrate:status` para saber si el esquema está instalado en el entorno en que trabajas.
- El catálogo de productos usa `categorias_productos`, `unidades_medida` y `productos`, con claves compuestas que impiden enlazar categorías, unidades y productos de empresas distintas. Los productos distinguen tipo, precios, código de afectación tributaria configurable y control individual de existencias. `unidades_medida.codigo_sunat` es opcional y la API normaliza a mayúsculas y limita el formato a 1–3 caracteres alfanuméricos ASCII, coherente con `unitCode`/UN/ECE Rec. 20; todavía no valida pertenencia al catálogo oficial completo ni declara cumplimiento fiscal.
- `almacenes` registra almacenes por empresa con código único, estado y borrado lógico. El inventario se registra en `existencias_almacen`, `operaciones_inventario`, `movimientos_inventario` y `ajustes_inventario`, siempre con claves compuestas que limitan almacén, producto, operador y solicitud a la misma empresa.
- Las cantidades de inventario, compras, ventas, servicios, devoluciones y reversiones se almacenan y exponen con hasta seis decimales (`DECIMAL(22,6) UNSIGNED`). Los cálculos deben mantener aritmética decimal exacta, rechazar más de seis posiciones en entradas y conservar la capacidad de 16 dígitos enteros. No cambies la precisión de costos, precios o dinero al ajustar cantidades.
- Compras inicia con `ordenes_compra`, `compra_detalles`, `recepciones_compra` y `recepcion_compra_detalles`. Las órdenes no alteran stock antes de recibir; cada recepción enlaza su detalle con una operación inmutable de inventario y toda la recepción se procesa dentro de la misma transacción. El estado de aprobación es distinto de la recepción. Solo se anulan borradores u órdenes aprobadas sin recepciones; no se borra ni revierte el kardex publicado.
- Los subtotales comerciales nuevos de órdenes de compra se calculan y redondean por línea a centavos con `BigDecimal` y `HALF_UP`, como ventas. El precio unitario conserva hasta diez decimales y los costos efectivos de recepción/kardex conservan su precisión de inventario; no sustituir ninguno de esos cálculos por `float` ni redondear el costo del inventario a centavos.
- Ventas usa `cotizaciones_venta`, `cotizacion_venta_detalles`, `pedidos_venta`, `pedido_venta_detalles`, `despachos_venta`, `despacho_venta_detalles`, `entregas_servicio_venta`, `entrega_servicio_venta_detalles`, `notas_venta` y sus tablas de cuotas. Cotizaciones y pedidos admiten productos inventariables y servicios sin existencias, y fotografían el tipo del artículo. Los pedidos despachan productos mediante `InventarioService` y registran el cumplimiento parcial o completo de servicios por un flujo separado, sin movimientos de inventario. Las entregas y sus líneas son inmutables en Eloquent. Cotizaciones aceptadas conservan precios/moneda/tipo de cambio, descuentos, afectaciones y cronograma de pago al convertirse; una clave única por empresa impide conversiones dobles. Pedidos y cotizaciones pueden tomar el precio desde catálogo o lista vigente; el precio aplicado, moneda y tipo de cambio quedan fotografiados. El tipo de cambio expresa unidades de moneda base por unidad del documento. Descuentos e impuestos son configurables internamente, los cronogramas contado/crédito están implementados y la numeración se genera por empresa, tipo y serie. La nota interna se emite al completar el pedido, se vincula uno a uno y se representa con los snapshots del pedido; no tiene efecto fiscal, financiero ni de inventario. Un documento financiero comercial no fiscal posterior puede facturar cantidades ya despachadas o servicios atendidos sin duplicarlas y crea CxC solo al confirmarse. Las devoluciones de productos se enlazan a recepciones/despachos, validan cantidades pendientes y crean movimientos compensatorios inmutables; su reversión crea nuevos movimientos compensatorios y no borra historial. Las notas de crédito vinculadas a devoluciones son comerciales no fiscales: solo reconocen unidades que ya estaban facturadas cuando se registró la devolución, primero reducen la CxC de origen y dejan el excedente como saldo a favor del mismo cliente. La reversión de la nota precede a la reversión de inventario; no se crean reembolsos de efectivo.
- Listas de precios por empresa usan PEN o USD, periodos explícitos y precios de productos/servicios. Los pedidos con lista exigen tipo de cambio positivo cuando la moneda difiere de la base de la empresa.
- El API de reportes resume despachos de productos, servicios atendidos, recepciones y existencias. `GET /api/reportes/servicios` pagina el cumplimiento operativo por entrega y unidad, y `GET /api/reportes/servicios/exportar` lo entrega como CSV; este servicio no calcula ingresos ni genera deuda. `GET /api/reportes/inventario` pagina existencias y valorización por almacén/producto, y `GET /api/reportes/inventario/exportar` transmite el snapshot actual completo como CSV. Ambos informes requieren los permisos del módulo correspondiente y usan `empresa_actual`; las exportaciones neutralizan fórmulas. La utilidad estimada de despachos se basa en cantidad por precio unitario menos costo de kardex y se presenta como indicador operativo aproximado; no incorpora descuentos, impuestos, cuentas financieras ni servicios, y no es resultado contable. Para importes realmente confirmados usa `GET /api/reportes/documentos-financieros-venta`, que resume documentos comerciales no fiscales por periodo, moneda, subtotal, descuento, base, impuesto y total, paginados y aislados por empresa. Requiere `reportes.ver` y `ventas.documentos_financieros.ver`; la exportación CSV requiere también `reportes.exportar` y neutraliza fórmulas. La confirmación crea una sola cuenta por cobrar por documento; este informe no constituye emisión fiscal.

## Acceso a reportes mediante exportación

- Si el usuario tiene `reportes.exportar` y lectura del módulo o cartera que se exporta, la navegación puede mostrar Reportes aunque falte `reportes.ver` para los CSV autorizados: ventas, servicios, documentos financieros de venta, compras, inventario y saldos a favor. En ese modo no consultes endpoints JSON, no renderices filas y no muestres `Actualizar reporte`; presenta solo las descargas permitidas y los filtros de periodo que necesite su exportación.
- Mantén la autorización final en la API y no envíes `empresa_id`. La exportación de saldos a favor limita filas por permiso de CxC/CxP. La exportación de facturas de proveedor exige `reportes.exportar`, `compras.facturas.ver` y `cuentas_por_pagar.ver`; la de notas de crédito exige `reportes.exportar`, `ventas.devoluciones.ver` y `cuentas_por_cobrar.ver`. Estas descargas no requieren `reportes.ver`; sus consultas JSON sí. La UI debe aplicar la misma matriz, sin consultar ni renderizar filas en modo solo exportación.
- Añade pruebas E2E que confirmen acceso por permiso de exportación, descarga de cada sección visible y ausencia de consultas JSON o datos cuando falte `reportes.ver`.

## Cuentas por cobrar, cuentas por pagar y tesorería

- En el dashboard, no etiquetes equivalentes ni saldos base sin una `codigo_moneda` confirmada por el resumen o la empresa activa; conserva el importe en la moneda original y representa el equivalente como no disponible.
- La lista de candidatos de conciliación bancaria usa la paginación de la API; no limitar la UI a la primera página, porque un movimiento exacto puede aparecer después de los primeros 50 resultados.

- Cotizaciones, pedidos, despachos y notas internas no generan deuda. `DocumentoFinancieroVentaService` confirma un documento comercial expresamente no fiscal y crea la obligación CxC con sus cuotas en la misma transacción. Facturación parcial consume solo cantidades ya despachadas o servicios atendidos y prorratea importes pendientes; una clave idempotente y bloqueos evitan duplicados.
- La cuenta por pagar nace al confirmar una factura del proveedor vinculada a recepciones. Se valida el comprobante por proveedor y se impide facturar cantidades o importes superiores a lo recibido. Facturas confirmadas y obligaciones no se editan ni eliminan.
- `FacturasProveedorPage` registra y edita borradores vinculados a órdenes recibidas o parcialmente recibidas, permite indicar líneas e importes y vencimientos, muestra su ficha y confirma el documento por separado para reconocer CxP. `DocumentoFinancieroVentaPage` confirma de inmediato documentos comerciales expresamente no fiscales por cantidades entregadas/servicios atendidos y genera CxC; calcula lo facturable con cantidades exactas solo para ayudar en la UI, y el servidor vuelve a validar entregas, importes, idempotencia y empresa. `OperacionesFinancierasPage` también registra pagos y aplicaciones parciales desde la UI. Los saldos, relaciones y límites siempre se revalidan en la API; ninguna pantalla envía `empresa_id` para establecer el ámbito.
- Cobros y pagos admiten varias aplicaciones por operación, anticipos/saldos no aplicados y aplicaciones posteriores. Los saldos por cuota se derivan de aplicaciones vigentes menos sus reversiones; los importes no se editan para simular pagos. Cada aplicación registra importes de operación y cuenta por separado, tipo de cambio histórico y diferencia realizada. La aplicación de un pago a varias cuentas por pagar del mismo proveedor cuenta con cobertura Feature de API y E2E; el backend valida el alcance de proveedor y los saldos dentro de su operación transaccional.
- Si falla la consulta de cuotas del tercero en el formulario de cobro/pago, conserva el tercero seleccionado y permite reintentar; nunca habilites una aplicación con datos parciales o una respuesta de otro tercero.
- Cuando un cobro/pago se prepare desde el cronograma, vuelve a validar en el API el detalle de la cuenta/cuota antes de habilitar su confirmación. Ante un error transitorio ofrece reintentar; no envíes la operación con el saldo mostrado por el reporte como única validación.
- Mantener pruebas de aislamiento específicas para CxP: una empresa que intente aplicar un pago a una cuenta/cuota de otra empresa debe recibir validación 422 y revertir pago, aplicaciones y movimiento. La prueba SQLite acredita rollback lógico, no concurrencia InnoDB.
- La nota de crédito comercial no fiscal se emite desde una devolución de venta, tomando snapshots de cantidades facturadas al momento de registrar la devolución. Aplica automáticamente a cuotas abiertas del documento de origen; el excedente se puede aplicar a una o varias cuotas futuras del mismo cliente y moneda. `GET /api/notas-credito-venta`, `GET /api/notas-credito-venta/{nota}`, `POST /api/devoluciones-venta/{devolucion}/nota-credito`, `POST /api/notas-credito-venta/{nota}/aplicaciones` y `POST /api/notas-credito-venta/{nota}/revertir` requieren permisos CxC y aislamiento de empresa. Las notas y aplicaciones son inmutables; anular agrega una reversión y recalcula saldos. La anulación de la devolución exige revertir primero la nota. No se registra devolución de dinero.
- Las cajas requieren sesiones abiertas. Las cuentas bancarias derivan el saldo del libro `movimientos_tesoreria`. Egresos, pagos y transferencias bloquean empresa y origen antes de calcular saldo y rechazan dejar saldo negativo. Movimientos y documentos son append-only; anular crea reversiones compensatorias completas e idempotentes.
- Transferencias MVP pueden mover fondos entre cuentas PEN/USD. Se guardan moneda, importe y tipo de cambio historico por lado; tipo_cambio_conversion es importe de destino / importe de origen y diferencia_cambio es equivalente base de destino menos equivalente base de origen. La reversion compensa ambos movimientos con tasas de la fecha de reversion. La diferencia se informa en tesoreria, pero aun no se contabiliza en un mayor general.
- `GET /api/reportes/antiguedad-saldos` calcula saldos por cuota a una fecha de corte, separando no vencido, 1–30, 31–60, 61–90 y más de 90 días; limita filas y suma por moneda dentro de la empresa activa. Exige `reportes.ver` y, además, el permiso correspondiente `cuentas_por_cobrar.ver` o `cuentas_por_pagar.ver` para el tipo solicitado.
- Cuando `fecha_corte` se omite en antigüedad o vencimientos, la API debe usar el día actual de `empresa_actual.zona_horaria` tanto en JSON como en CSV; una fecha explícita se respeta.
- `GET /api/reportes/antiguedad-saldos/exportar` transmite el detalle completo de la cartera como CSV según `tipo` y `fecha_corte`, sin usar `empresa_id` del cliente ni limitarse a la página actual. Exige `reportes.exportar` y lectura de la cartera correspondiente; neutraliza fórmulas en el nombre del tercero. El frontend también ofrece un modo de exportación sin `reportes.ver`: muestra únicamente filtros y descarga CSV, no consulta el JSON ni renderiza filas; el botón exige permiso de exportación y lectura de la cartera seleccionada.
- El dashboard muestra conteos de la API, saldos de tesorería y resúmenes CxC/CxP únicamente cuando los permisos efectivos cubren cada dato. El frontend de tesorería consume la API real para sesiones de caja, cobros/pagos con aplicaciones, anticipos, reversiones, ingresos/egresos, transferencias, saldos y antigüedad. El libro debe mostrar la reversión persistida por el servidor tras recargar; no mantenerla solo en estado local del navegador.
- Los paneles del dashboard que cargan datos de forma independiente deben anunciar errores sin convertir datos no disponibles en cero y ofrecer una acción de reintento accesible. Al cambiar empresa o permisos deben descartar respuestas tardías y no conservar datos del ámbito anterior.
- La conciliación bancaria puede importar un CSV normalizado en el navegador, con encabezados `fecha,referencia,descripcion,sentido,importe` (el orden puede variar), límite de 1 MB y 1,000 líneas. La importación solo rellena líneas editables: el usuario las revisa y corrige antes del envío; la API vuelve a validar todos los datos y los saldos. No es un parser específico de bancos. El saldo inicial más ingresos menos egresos debe cuadrar exactamente con el saldo final. Solo propone/acepta vínculos 1:1 con la misma empresa, cuenta, moneda, sentido e importe; la fecha es informativa y queda para revisión humana. Conciliar/desconciliar agrega eventos auditables sin editar movimientos. Una repetición idéntica del periodo/cuenta/contenido retorna el extracto existente; contenido distinto para el mismo periodo devuelve conflicto y requiere un futuro flujo explícito de corrección.
- Las pruebas con SQLite no demuestran concurrencia ni bloqueo real en MariaDB/InnoDB. Hay pruebas independientes con conexiones para el último administrador, egresos, conciliación bancaria y salidas de inventario, ejecutadas solo en esquemas `camdix_erp_concurrency_test_*` existentes y con fixtures retenidos. No experimentar en la base de desarrollo ni crear esquemas sin autorización.
- El ensayo `backend/tests/Support/mariadb_concurrencia_ultimo_admin.php` exige `--run`, PHP 8.3.37, `APP_ENV=local`, MariaDB 10.4.32 y el esquema aislado existente con prefijo `camdix_erp_concurrency_test_`; confirma bloqueo entre dos conexiones mediante `information_schema.INNODB_LOCK_WAITS`. Ejecutarlo solo con autorización del destino; nunca usar `camdix_erp`, crear esquemas o limpiar fixtures.
- `backend/tests/Support/mariadb_concurrencia_tesoreria.php` usa dos procesos y conexiones MariaDB independientes en un esquema `camdix_erp_concurrency_test_*`, exige el prefijo y no elimina fixtures. SQLite no prueba bloqueos ni concurrencia InnoDB.

- `backend/tests/Support/mariadb_concurrencia_transferencia_fx.php` comprueba transferencias PEN/USD con dos procesos y conexiones en un esquema de pruebas existente; valida el prefijo y conserva los fixtures.
- `backend/tests/Support/mariadb_concurrencia_conciliacion.php` coordina dos procesos para intentar vincular la misma línea/movimiento; una operación confirma y la otra recibe HTTP 409. El esquema y sus fixtures se conservan, sin limpieza automática.
- `backend/tests/Support/mariadb_concurrencia_nota_credito.php` comprueba la aplicación simultánea de saldo a favor con dos procesos PHP y conexiones InnoDB independientes. Solo permite el esquema de MariaDB ya existente con prefijo `camdix_erp_concurrency_test_*`, comprueba las migraciones de notas de crédito y conserva todos los fixtures; nunca limpiar sus datos automáticamente. Ejecutar explícitamente con PHP 8.3 y un `DB_DATABASE` aislado verificado.
- La corrida integral de concurrencia del 2026-12-14 pasó en el esquema preexistente `camdix_erp_concurrency_test_20261207_102010`, MariaDB 10.4.32, con 53 migraciones ya aplicadas y ninguna pendiente. Incluyó último administrador, liquidaciones CxC/CxP, caja/banco, transferencias PEN/USD, inventario, conciliación y emisión/aplicación/reversión de notas de crédito. Los ensayos conservaron sus fixtures; SQLite sigue sin demostrar concurrencia InnoDB.
- `backend/tests/Support/mariadb_concurrencia_liquidaciones.php` requiere `--run` porque crea fixtures persistentes, y comprueba pagos CxP concurrentes a una misma cuota y dos solicitudes que intentan aplicar el mismo pago a varias cuentas del proveedor. Exige el esquema MariaDB aislado con prefijo existente, migraciones requeridas e InnoDB en las tablas implicadas; conserva sus fixtures y no limpia datos.
- `backend/tests/Support/mariadb_concurrencia_numeracion_documentos.php` requiere `--run`, PHP 8.3.37 y un esquema MariaDB ya existente con prefijo `camdix_erp_concurrency_test_*`. Usa dos procesos/conexiones para crear cotizaciones bajo bloqueo de empresa y comprueba números consecutivos únicos. Conserva fixtures y rechaza otros destinos.
- `backend/tests/Support/mariadb_concurrencia_reversion_nota_credito.php` valida con dos procesos MariaDB/InnoDB que dos solicitudes incompatibles no puedan revertir dos veces una misma nota. Incluye `--preflight` de solo lectura, exige un esquema de pruebas existente con el prefijo autorizado y retiene todos los fixtures, incluso si una ejecución falla parcialmente.
- `backend/tests/Support/mariadb_concurrencia_emision_nota_credito.php` prepara una venta entregada, su documento financiero, CxC y devolución antes de competir con dos procesos por emitir la nota. El preflight exige el esquema aislado existente, todas las migraciones necesarias e InnoDB; mantiene los fixtures y no ejecuta migraciones ni limpieza.
- Antes de ejecutar cualquier ensayo concurrente, verifica de solo lectura el destino con `artisan db:show` y `migrate:status` usando un esquema `camdix_erp_concurrency_test_*` existente, con migraciones requeridas aplicadas. Si se selecciona mediante `DB_DATABASE`, usa una variable de proceso temporal y restáurala; nunca apuntes al esquema de desarrollo. Los ensayos retienen fixtures. `mariadb_concurrencia_ultimo_admin.php` elimina únicamente la asignación de rol de sus propios usuarios de prueba como parte del escenario concurrente y limpia sus marcadores temporales; no limpia el esquema ni sus fixtures.
- `frontend/e2e/laravel-integration.spec.js` crea usuario, empresa y documentos persistentes y no limpia fixtures. Solo actívalo con `CAMDIX_E2E_LARAVEL=1` si Laravel está conectado a un esquema aislado existente y migrado: `camdix_erp_concurrency_test_*` o `camdix_restoreverify_*` restaurado desde un respaldo de prueba verificado. Inicia Laravel con `DB_DATABASE` temporal de proceso y propaga el mismo valor al proceso Playwright; configura todas las variantes `CAMDIX_E2E_API_URL`/`CAMDIX_E2E_API_BASE` que use el spec para evitar `:8000` predeterminado. Verifica el destino antes de probar y detén los servidores al terminar. Nunca lo ejecutes contra `camdix_erp`.
- `frontend/e2e/laravel-treasury-fx.spec.js` también crea registros persistentes; cubre una transferencia PEN/USD y su reversión con UI, API Laravel y MariaDB. Para ambos E2E reales, conserva los fixtures en el esquema aislado y nunca apuntes al esquema principal.
- El 2026-12-14 las tres integraciones reales anteriores pasaron contra el esquema aislado verificado. El portal usó una empresa fixture nueva y un operador sintético con contraseña aleatoria en memoria; al terminar, el operador se desactivó y sus tokens se revocaron. La empresa suspendida y su auditoría permanecen como fixtures. Nunca leer `.env` para suministrar credenciales ni repetir estas pruebas contra `camdix_erp`.
- El 2026-12-15 se repitieron `laravel-integration.spec.js` y `laravel-treasury-fx.spec.js` con Laravel 13 y MariaDB 10.4.32/InnoDB reales en `camdix_erp_concurrency_test_20261207_102010`, con todas las migraciones requeridas ya aplicadas: ambas pruebas pasaron (1/1 cada una). La primera recorrió onboarding, compras, ventas, CxC/CxP, cobros/pagos, conciliación y apertura/arqueo/cierre de una sesión de caja desde la UI; esperaba PEN 103.00, registró PEN 102.50 y conservó una diferencia de -0.50, luego la sesión cerrada dejó de aparecer entre saldos operativos. El diálogo de apertura verifica foco inicial, fondo inerte, contención con `Shift+Tab`, cierre con `Escape` y retorno del foco; las respuestas del API de permisos efectivos fueron HTTP 200. La segunda prueba transfirió PEN/USD y revirtió la transferencia. Los fixtures se conservan; no se ejecutaron migraciones ni se escribió en `camdix_erp`.
- El 2026-12-16 pasaron las tres integraciones reales (`laravel-integration.spec.js`, `laravel-treasury-fx.spec.js`, `laravel-platform-integration.spec.js`) con Laravel, React/Vite y MariaDB 10.4.32/InnoDB en el esquema aislado. Los escenarios crean fixtures sintéticos persistentes y no limpian el esquema. `camdix_erp` no se usó para E2E.
- En esa misma etapa pasaron ensayos InnoDB con conexiones independientes de inventario, tesorería y numeración de cotizaciones. Las pruebas SQLite no sustituyen estas comprobaciones de concurrencia.

## Portal de administración de plataforma

- `plataforma:crear-administrador` solicita la clave con entrada secreta, exige 14 caracteres y confirmación, normaliza el correo a minúsculas y usa el cast `hashed`. No debe emitir un PAT al crear la cuenta; conserva pruebas de validación, hash y correo duplicado.
- `plataforma:rotar-clave-administrador` es un flujo interactivo de consola para renovar la clave de un operador existente; solicita la clave sin eco, la confirma, aplica el cast `hashed` y revoca sus PAT en la misma transacción. Mantén el bloqueo de la fila del operador tanto al rotar la clave como al validar credenciales y emitir PAT en el login, para que no sobreviva una sesión creada concurrentemente con la clave anterior. Prueba que si falla la revocación se revierta también la clave; el error de consola y los logs no deben incluir SQL, bindings ni credenciales. No cambia el estado `activo` ni toca PAT empresariales.
- El login de plataforma normaliza el correo con la misma regla antes de consultar el operador; mantener prueba de acceso con capitalización distinta, independientemente de la collation de la base.
- El login empresarial mantiene cinco intentos por minuto/IP y limita diez credenciales fallidas por minuto por correo normalizado entre IPs. La clave del correo debe ser un hash, y solo se incrementa despues de validar la forma del request y fallar la autenticacion; solicitudes incompletas y accesos correctos no consumen ese limite. Conserva respuestas genericas y pruebas con distintas IPs/capitalizacion.

- Las cuentas de operación SaaS viven en `administradores_plataforma` y usan `App\Models\AdministradorPlataforma`; son independientes de `users`, membresías empresariales y roles Teams. El aprovisionamiento inicial se realiza por consola con `plataforma:crear-administrador`, nunca mediante registro público.
- Las rutas `/api/plataforma/*` protegidas aplican `auth:sanctum` seguido de `plataforma.operador`. El middleware exige un PAT persistente de `AdministradorPlataforma`, vuelve a consultar que la cuenta siga activa en cada solicitud y exige `personal_access_tokens.empresa_id IS NULL`; no acepta sesiones SPA/cookies ni un PAT empresarial. Mantén cobertura Feature para la desactivación de un operador con un PAT vigente, el rechazo de sesiones Sanctum transitorias y PAT persistentes de usuarios empresariales, tanto con empresa_id nulo como asignado.
- Al cambiar un operador activo a inactivo mediante Eloquent, `AdministradorPlataforma` revoca todos sus PAT. Si el middleware detecta una cuenta inactiva por una actualización que eludió eventos Eloquent, limpia también sus sesiones antes de rechazar la solicitud. Si la desactivación se ejecuta dentro de una transacción, la revocación debe compartir su rollback.
- El login de plataforma emite un PAT de ocho horas. El frontend de `/plataforma` guarda el token en `sessionStorage` con la clave `camdix_plataforma_token`, separada de `camdix_token`; una respuesta 401 del portal solo limpia la sesión de plataforma. Mantén una E2E que simule un PAT revocado y compruebe que la sesión empresarial permanece intacta.
- `GET /api/plataforma/auth/sesiones` pagina metadatos de los PAT vigentes del operador autenticado y omite `token` y `abilities`. `DELETE /api/plataforma/auth/sesiones/{sesion}` solo revoca tokens de ese operador con `empresa_id IS NULL`; un token ajeno o empresarial responde 404. Ambas rutas mantienen `auth:sanctum` antes de `plataforma.operador`.
- La sección Sesiones de `/plataforma` permite revocar sesiones adicionales después de confirmación; identifica la sesión actual y no muestra secretos del PAT. No ampliar la consulta a tokens de empresas ni permitir que el cliente indique el propietario.
- En móvil, las tablas del portal conservan el desplazamiento horizontal dentro de `.plataforma-table-wrap`; Playwright a 375×812 verifica ese contenedor y que el diálogo de revocación quede dentro del viewport.
- El login de plataforma usa `auth-plataforma` para limitar a cinco solicitudes por minuto/IP. Después de validar los campos, `PlataformaController::login` limita diez fallos reales de credenciales por minuto y correo normalizado con una clave SHA-256; errores de validación incompleta no consumen esa cuota. Conserva pruebas para límites por IP, por correo entre IPs, errores de validación y recuperación con un login correcto.
- La administración actual permite consultar empresas, revisar `GET /api/plataforma/auditorias` y activar/suspender una empresa con motivo obligatorio. Los cambios y operador quedan en `auditorias_plataforma` dentro de una transacción. No administrar esta capacidad con permisos empresariales ni exponerla mediante `plataforma.*` en el catálogo tenant. El cambio de estado y su auditoría deben compartir la transacción y el bloqueo de empresa; si falla la auditoría, se revierte el cambio. Repetir el estado actual no genera otra auditoría.
- La migración `2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php` es aditiva y crea estas tablas. Figura `Ran` en `camdix_erp` y en el esquema aislado existente verificado el 2026-12-08; los respaldos previos están registrados en `PROGRESO.md`. Antes de aplicarla en otro entorno, verifica el destino, motor, estado y respaldo. No ejecutar un rollback que elimine auditorías u operadores.
- La administración de planes y suscripciones SaaS pertenece exclusivamente al portal de plataforma, nunca al catálogo de permisos empresarial. Implementar renovación manual y auditable; no integrar pasarelas de pago ni inventar políticas de morosidad.
- En componentes reutilizados entre la API empresarial y el portal SaaS, pasar explícitamente el ámbito de sesión a `apiRequest`; `SelectorRemoto` debe recibir `session="plataforma"` en el portal y nunca reutilizar el PAT empresarial para `/api/plataforma/*`. Mantener búsquedas/paginación remotas para empresas y registros que puedan superar una página.

## Convenciones

- Las tablas y columnas propias del negocio deben nombrarse en español, en `snake_case`, sin tildes ni espacios.
- Conserva nombres técnicos obligatorios de Laravel, Sanctum y otras dependencias, como `users` y `personal_access_tokens`.
- Respeta el estilo, la estructura y las convenciones ya presentes en el código.
- No renombres variables, métodos, rutas, tablas o columnas sin justificación técnica y autorización.
- No dupliques funcionalidades ya existentes. Antes de implementar, inspecciona el código y las pruebas actuales.

## Seguridad multiempresa

- Nunca uses `empresa_id` enviado por el frontend, una cabecera o un parámetro de URL para establecer el ámbito de acceso.
- Para operaciones empresariales, usa exclusivamente `empresa_actual` del request después de validar el middleware `empresa.contexto`.
- En rutas de datos empresariales, aplica primero `auth:sanctum` y después `empresa.contexto`. Mantén fuera de ese grupo las rutas de autenticación, selección de empresa y listado de empresas que deben poder consultarse antes de elegir una empresa.
- Conserva `ApiRouteMiddlewareTest` como control de regresion: toda ruta nueva debe quedar clasificada entre API publica, preseleccion empresarial, operador de plataforma o ruta empresarial protegida, respetando el orden de middleware.
- Todas las consultas, modificaciones y búsquedas de registros empresariales deben limitarse a la empresa validada. Resuelve los registros dentro de la relación o consulta de esa empresa y evita búsquedas globales por ID que permitan acceso cruzado.
- No permitas que solicitudes de una empresa consulten, creen, actualicen o eliminen datos de otra empresa.
- Mantén el contexto de Teams de Spatie sincronizado con `empresa_actual`. Limpia relaciones de roles/permisos que puedan estar cacheadas al cambiar de contexto y restaura el team ID previo en `finally`.
- Los roles son propios de una empresa; los permisos son globales y compartidos. No uses `empresa_usuario.rol` como fuente de autorización. Las comprobaciones deben usar permisos granulares de Spatie dentro del contexto empresarial validado.
- Los permisos reservados al ámbito de plataforma usan el prefijo `plataforma.`; no pueden asignarse a roles empresariales ni exponerse en respuestas de APIs empresariales. Los gestores delegados solo pueden conceder permisos que ya poseen y no pueden conceder permisos administrativos protegidos ni asignar el rol protegido administrador.
- Cualquier modificación de roles administrativos o de membresías que pueda retirar o desactivar al último administrador válido debe pasar por `ProteccionAdministradorService`. La operación debe quedar dentro del callback transaccional y usar la misma conexión; no ejecutes efectos externos irreversibles antes del commit.
- El administrador protegido se identifica con `roles.codigo_sistema = 'administrador'`, no por el nombre visible del rol. El servicio comprueba administradores válidos antes y después de la operación; `false` del callback significa fallo y rollback.
- Las pruebas con SQLite no demuestran concurrencia ni bloqueo real en MariaDB/InnoDB. Las pruebas concurrentes independientes cubren protección del último administrador, disponibilidad de egresos, conciliación bancaria y salidas de inventario.
- Reversiones de devoluciones son nuevos movimientos compensatorios: no se editan ni eliminan documentos o kardex publicados. La reversión de una devolución de venta solo puede retirar lo que aún existe; si falta stock, toda la transacción debe revertirse.

## Catálogo empresarial de permisos

`App\Support\CatalogoPermisos` es la fuente de verdad del catálogo global: cada entrada documenta el módulo, la acción y el alcance. Los permisos no se duplican por empresa. Los permisos que no aparecen en esta lista y comienzan con `plataforma.` pertenecen a una autorización de plataforma separada y no deben asignarse a roles empresariales ni mostrarse en APIs empresariales.

| Permiso | Qué permite |
|---|---|
| `empresas.ver` | Consultar los datos de la empresa activa. |
| `empresas.editar` | Modificar los datos generales de la empresa activa. |
| `roles.ver` | Consultar roles de la empresa activa. |
| `roles.crear` | Crear roles personalizados dentro de la empresa. |
| `roles.editar` | Cambiar nombre y descripción de roles. |
| `roles.eliminar` | Eliminar roles personalizados que no estén asignados. |
| `roles.permisos.gestionar` | Asignar permisos empresariales a roles. |
| `permisos.ver` | Consultar el catálogo global de permisos empresariales. |
| `usuarios.roles.ver` | Consultar miembros, estados de membresía y roles de la empresa activa. |
| `usuarios.roles.gestionar` | Incorporar miembros y gestionar membresías y asignaciones de roles autorizadas. |
| `configuracion.ver` | Consultar parámetros generales de la empresa activa. |
| `configuracion.gestionar` | Crear, actualizar y eliminar parámetros generales de la empresa activa. |
| `terceros.ver` | Consultar clientes y proveedores. |
| `terceros.crear` | Registrar clientes y proveedores. |
| `terceros.editar` | Modificar datos de clientes y proveedores. |
| `terceros.eliminar` | Eliminar lógicamente terceros sin movimientos relacionados. |
| `productos.ver` | Consultar productos, categorías y unidades. |
| `productos.crear` | Registrar productos. |
| `productos.editar` | Modificar datos de productos. |
| `productos.eliminar` | Eliminar lógicamente productos y retirar categorías o unidades que no estén asociadas. |
| `productos.archivar` | Archivar productos sin borrar su historial. |
| `productos.gestionar_precios` | Crear y modificar listas y precios de venta. |
| `inventario.ver` | Consultar existencias y movimientos. |
| `inventario.almacenes.ver` | Consultar almacenes de la empresa activa. |
| `inventario.almacenes.gestionar` | Crear, modificar y retirar lógicamente almacenes de la empresa activa. |
| `inventario.movimientos.registrar` | Registrar saldos iniciales y entradas o salidas manuales con trazabilidad. |
| `inventario.contar` | Registrar conteos físicos de inventario. |
| `inventario.ajustar` | Aplicar la diferencia de existencias al aprobar un conteo. |
| `inventario.trasladar` | Trasladar existencias entre almacenes de la empresa. |
| `inventario.aprobar_ajustes` | Aprobar o rechazar solicitudes de ajuste antes de cambiar el saldo. |
| `compras.ver` | Consultar órdenes, recepciones y compras. |
| `compras.crear` | Crear órdenes y documentos de compra. |
| `compras.editar` | Modificar compras aún no aprobadas. |
| `compras.recibir` | Registrar recepción de mercadería comprada. |
| `compras.aprobar` | Aprobar compras antes de su contabilización. |
| `compras.anular` | Anular compras respetando sus estados. |
| `ventas.ver` | Consultar pedidos y despachos de productos. |
| `ventas.crear` | Crear pedidos de productos inventariables. |
| `ventas.editar` | Modificar pedidos aún no aprobados. |
| `ventas.aprobar` | Aprobar pedidos antes de su despacho. |
| `ventas.despachar` | Registrar despachos de productos inventariables y descontar existencias mediante el kardex. |
| `ventas.servicios.registrar` | Registrar cumplimiento parcial o completo de servicios vendidos, sin movimientos de inventario. |
| `ventas.anular` | Anular pedidos que todavía no tengan despachos. |
| `ventas.cotizaciones.ver` | Consultar cotizaciones de la empresa activa. |
| `ventas.cotizaciones.crear` | Crear cotizaciones de productos inventariables. |
| `ventas.cotizaciones.editar` | Editar cotizaciones en borrador. |
| `ventas.cotizaciones.registrar_respuesta` | Registrar aceptación o rechazo del cliente. |
| `ventas.cotizaciones.convertir` | Convertir una cotización aceptada en pedido. |
| `ventas.cotizaciones.anular` | Anular cotizaciones que no se hayan convertido. |
| `caja.ver` | Consultar cajas y movimientos de caja. |
| `caja.configurar` | Crear, modificar e inactivar cajas y medios de pago de la empresa activa. |
| `caja.abrir` | Abrir una sesión de caja. |
| `caja.cerrar` | Cerrar y cuadrar una sesión de caja. |
| `caja.registrar_ingresos` | Registrar ingresos de efectivo. |
| `caja.registrar_egresos` | Registrar egresos de efectivo. |
| `caja.anular_movimientos` | Anular movimientos de caja con reglas de auditoría. |
| `bancos.ver` | Consultar cuentas y movimientos bancarios. |
| `bancos.configurar` | Crear, modificar e inactivar cuentas bancarias de la empresa activa. |
| `bancos.registrar_movimientos` | Registrar movimientos bancarios. |
| `bancos.conciliar` | Conciliar movimientos bancarios. |
| `cuentas_por_cobrar.ver` | Consultar saldos y vencimientos de clientes. |
| `cuentas_por_cobrar.registrar_cobros` | Registrar cobros de clientes. |
| `cuentas_por_cobrar.anular_cobros` | Anular cobros con sus reglas de auditoría. |
| `cuentas_por_pagar.ver` | Consultar saldos y vencimientos de proveedores. |
| `cuentas_por_pagar.registrar_pagos` | Registrar pagos a proveedores. |
| `cuentas_por_pagar.aprobar_pagos` | Aprobar pagos a proveedores. |
| `reportes.ver` | Consultar reportes empresariales autorizados. |
| `reportes.exportar` | Exportar reportes empresariales autorizados. |

El registro autoservicio de una empresa no es una capacidad de rol empresarial. La gestión de ciclo de vida de empresas de plataforma queda fuera de este catálogo; no crear equivalentes empresariales de `plataforma.*`.

## Roles iniciales por empresa

`CatalogoPermisos::rolesIniciales()` define las asignaciones iniciales. Los códigos se guardan en `roles.codigo_sistema`, son únicos por empresa, no se aceptan en solicitudes normales y los roles con código no se pueden eliminar mediante la API.

| Código / nombre | Capacidades iniciales |
|---|---|
| `administrador` | Todos los permisos del catálogo empresarial; ninguno de plataforma. Debe conservar todos los permisos del catálogo al sincronizar permisos. |
| `gerente` | Vista de empresa, miembros y configuración; gestión integral de terceros, productos, inventario, compras y ventas, incluidos aprobación, despacho de productos y cumplimiento de servicios, más caja, bancos, cuentas y reportes. No gestiona roles, asigna miembros ni modifica configuración. |
| `supervisor` | Consulta de terceros, productos y almacenes; conteos, ajustes y aprobación de ajustes; aprobación/anulación de compras y ventas y registro de cumplimiento de servicios; operación y cierre de caja; consulta de cuentas y reportes. |
| `vendedor` | Gestión de clientes, consulta de productos, preparación de pedidos y registro de cumplimiento de servicios; no aprueba, despacha productos ni anula ventas. |
| `almacenero` | Consulta de productos y almacenes, conteos, traslados, recepción de compras y despacho de pedidos aprobados; no puede ajustar o aprobar ajustes. |
| `compras` | Gestión de proveedores y preparación/edición/recepción de compras; no puede aprobar las compras que registra. |
| `contabilidad` | Consulta de operaciones, registro de movimientos y conciliación bancaria, gestión de cobros y registro de pagos, y exportación de reportes; no aprueba pagos. |
| `consulta` | Solo lectura de información operativa y reportes, sin gestión de usuarios ni configuración. |

El rol `administrador` es el único con permisos protegidos de administración. Los gestores delegados no pueden asignar ese rol, capacidades administrativas ni permisos que no posean. La autorización siempre se evalúa dentro del Team ID de `empresa_actual`; `empresa_usuario.rol` no es una fuente de autoridad.

## Aprovisionamiento de roles iniciales

- `ProvisionarRolesInicialesService` registra cada permiso global de forma idempotente y crea roles de sistema dentro de una transacción bloqueada por empresa.
- El registro de empresa llama al aprovisionamiento inicial dentro de la transacción que crea empresa, membresía y administrador.
- Al volver a ejecutarse, el servicio no duplica permisos ni roles; no reemplaza nombres, permisos o asignaciones de roles existentes. El administrador recibe permisos faltantes del catálogo y se le retiran permisos `plataforma.*` si hubiera datos históricos.
- Si un rol personalizado usa el nombre reservado de un rol inicial, se conserva y el rol de sistema recibe un nombre terminado en `_sistema`; el servicio informa el conflicto.
- Para empresas existentes se usa explícitamente `camdix:aprovisionar-roles-iniciales {empresa_id}`. El servicio exige un administrador Spatie activo y válido.
- Una empresa sin administrador válido se rechaza sin cambios y no se repara automáticamente. El procedimiento de revisión y recuperación controlada está documentado en `PROCEDIMIENTO_RECUPERACION_ADMINISTRADOR.md`; describe una consulta de solo lectura y los controles obligatorios para un futuro flujo independiente, que todavía no está implementado.

## Entorno de desarrollo

- El entorno de trabajo es Windows y la terminal habitual es PowerShell.
- Usa explícitamente `D:\tools\php83\php.exe` (PHP 8.3.37) para Artisan, Composer cuando necesite PHP y Pint. No dependas de `php` en `PATH`, porque puede resolver al PHP 8.2 de XAMPP.
- Desde `backend/`, ejecuta Artisan así: `& 'D:\tools\php83\php.exe' artisan <comando>`.
- Composer global está en 2.8.12, versión anterior a la rama mantenida; la versión oficial comprobada es 2.11.4 y contiene correcciones de seguridad. La auditoría no encontró avisos en `composer.lock`, pero el intento de `self-update` no pudo escribir en `C:\ProgramData\ComposerSetup\bin` por permisos y la versión permanece 2.8.12. No afirmes que está actualizado; verifica la versión antes de uso sensible. Referencias: [descargas y soporte de Composer](https://getcomposer.org/download/) y [cambios de seguridad de 2.11.4](https://getcomposer.org/changelog/2.11.4).
- No modifiques `.env` ni muestres, registres o incluyas en respuestas credenciales, tokens o secretos. Usa `.env.example` solo como plantilla pública, sin copiar valores secretos.
- El buzón local de pruebas usa `infra/mailpit/compose.yaml` y `scripts/correo-pruebas.ps1`; solo loopback en puertos 1025/8025, sin relay ni persistencia. Configura `MAIL_*` únicamente en el proceso local, no en `.env`; usa dominios reservados como `.invalid`, nunca destinatarios reales. No habilites forwarding/relay ni publiques la UI SMTP.
- Revisa los scripts de Composer antes de ejecutarlos. El script `setup` del backend incluye generación de clave y migraciones; no lo ejecutes sin autorización específica.

## Pruebas y calidad

- Después de cada implementación, ejecuta la suite con `& 'D:\tools\php83\php.exe' artisan test`, salvo que la tarea indique otra cosa.
- PHPUnit está configurado en `backend/phpunit.xml` para SQLite en memoria. Sus pruebas feature pueden usar `RefreshDatabase`; no las confundas con una verificación de MariaDB.
- Ejecuta Pint sobre los archivos modificados: `& 'D:\tools\php83\php.exe' vendor/bin/pint --test <archivos>`.
- Para instalar las dependencias bloqueadas del frontend, usa `npm ci` desde `frontend/`; reserva `npm install` para cambios intencionales del árbol de dependencias y revisa el lockfile resultante.
- Antes de una release ejecuta `scripts/auditar-dependencias.ps1`, que audita Composer y ambos lockfiles NPM. Si informa avisos, revisa los paquetes y límites de versión afectados, prueba primero una actualización acotada con Composer/NPM y repite auditoría y suite; no hagas actualizaciones masivas de dependencias sin necesidad.
- Para el frontend ejecuta `npm test`, `npm run test:e2e`, `npm run lint` y `npm run build` desde `frontend/`, en secuencia cuando Playwright crea o reemplaza `test-results/`. Playwright tiene smoke tests con API simulada, un flujo amplio Laravel opt-in (`CAMDIX_E2E_LARAVEL=1`), `frontend/e2e/laravel-treasury-fx.spec.js` para transferencias PEN/USD y `frontend/e2e/laravel-platform-integration.spec.js` para el portal SaaS. Las integraciones reales requieren un esquema `camdix_erp_concurrency_test_*` existente; nunca usar `camdix_erp`, crear esquema ni limpiar fixtures. Los tests dejan registros unicos para auditoria.
- En listas, detalles y búsquedas asíncronas con filtros o paginación, impide que respuestas atrasadas sustituyan el estado vigente; limpia datos obsoletos al iniciar una consulta y prueba las carreras con respuestas lentas y rápidas. Invalida solicitudes al cambiar el recurso o desmontar la pantalla.
- En E2E de listas, espera a que la consulta inicial termine antes de comprobar filas. Si el nombre de una celda también aparece en el nombre accesible de su acción contextual, usa una coincidencia exacta para verificar la celda, no una coincidencia parcial ambigua.
- Para indicadores del dashboard, separa la clave estable de la tarjeta de la clave del recurso que devuelve la API cuando difieran; prueba tanto una colección vacía como datos reales visibles.
- Antes de aplicar migraciones MariaDB, confirma motor, version, esquema exacto y estado; revisa el SQL con `migrate --pretend`, genera un respaldo logico reciente y verifica su finalizacion, tamaño y SHA-256. Aplica solo la migracion aditiva autorizada mediante `--path`; no ejecutes el lote completo si hay pendientes no relacionadas. La prueba concurrente usa conexiones independientes y solo el esquema aislado existente. `artisan db:show` incluye el usuario configurado: no muestres su salida completa; filtra y omite campos de cuenta, URL o cualquier credencial.
- La E2E del portal tambien requiere un operador de prueba y una empresa fixture en ese esquema, pasados por variables de proceso `CAMDIX_E2E_PLATFORM_*`. El test suspende esa empresa y agrega auditoria; conserva los registros y no debe usar credenciales reales ni guardar estos valores en `.env`.
- Ejecuta `git diff --check` desde la raíz del repositorio.
- Añade pruebas de aislamiento entre empresas para cada nuevo módulo empresarial, incluidos intentos de acceso cruzado y cambios de empresa activa cuando corresponda.
- En exportaciones CSV, neutraliza entradas de texto no confiables que puedan iniciar fórmulas, incluyendo caracteres de control, espacios Unicode y variantes de ancho completo; deja los importes numéricos como números y cubre cada exportación con pruebas.
- Las descargas autenticadas de archivos deben pasar por el cliente común de API (incluido `apiBlob`) para conservar Bearer, manejo de red y cierre de sesión ante HTTP 401; no usar `fetch` directo que deje un PAT vencido activo.
- Si se solicita verificar concurrencia, utiliza MariaDB/InnoDB y un diseño de pruebas concurrentes; SQLite no es evidencia suficiente.
- Desde la raíz, `scripts/verificar-calidad.ps1` ejecuta un preflight local reproducible: Composer con PHP 8.3 del proyecto, Pint de solo verificación, PHPUnit con SQLite en memoria, pruebas unitarias y Playwright smoke del frontend, ESLint, build y checks de whitespace Git. Desactiva explícitamente los escenarios Playwright optativos que conectan a Laravel/MariaDB. El script no instala dependencias, lee `.env`, conecta a MariaDB ni ejecuta migraciones; aborta si existe `backend/bootstrap/cache/config.php`, para no arriesgar que PHPUnit use una conexión cacheada.
- El build del preflight usa `--emptyOutDir false` para no borrar el directorio de salida existente. El script requiere dependencias ya instaladas y solo considera nombres de rutas para sus verificaciones Git de archivos sensibles.

## Respaldo y migraciones en desarrollo local

- En el entorno local Windows con MariaDB/XAMPP, se permite un respaldo SQL sin cifrar exclusivamente en `D:\CAMDIX-ERP\backups` cuando se haya verificado primero que el destino es la base local correcta y que sus datos son ficticios y no sensibles. Clasifica mediante conteos agregados de tablas; no inspecciones ni imprimas valores privados para clasificarla.
- Si hay datos personales, financieros reales, secretos, datos compartidos o la clasificación no es concluyente, no guardes un respaldo sin cifrar: utiliza una base de pruebas independiente autorizada o almacenamiento cifrado aprobado. Esta excepción local nunca se aplica a staging, producción ni otros entornos compartidos; allí se exige respaldo cifrado y controles de acceso/retención aprobados.
- Usa las herramientas MariaDB incluidas en XAMPP, un nombre de archivo único y opciones consistentes con InnoDB (`--single-transaction`). Verifica que el respaldo exista, no esté vacío y calcula SHA-256. Antes de migrar, comprueba que se restaura en una base local nueva, aislada y con nombre único que se confirmó inexistente; conserva esa base de verificación y no la uses como destino de migraciones del producto.
- Después de confirmar conexión, clasificación de datos, respaldo y restauración, puede ejecutarse la migración aditiva revisada que esté pendiente en el entorno local autorizado. Revisa `migrate:status` y `migrate --pretend`, aplica solo el alcance necesario y vuelve a verificar esquema y pruebas. Nunca ejecutes `migrate:fresh`, `db:wipe`, `migrate:refresh` ni limpiezas automáticas sobre la base existente.
- Estas reglas locales prevalecen sobre requisitos genéricos de volumen cifrado únicamente para la copia local de datos ficticios descrita arriba. No reducen los controles estrictos de producción.

- Calcula y muestra las fechas de negocio con `empresa.zona_horaria`; no uses la zona horaria del navegador para valores por defecto, periodos, vencimientos ni marcas de tiempo empresariales. Para filtrar columnas `timestamp` por fechas inclusivas de negocio, convierte el inicio y el fin exclusivo del día siguiente desde la zona horaria de la empresa a UTC; al presentar una marca de tiempo como fecha, conviértela de UTC a la zona de la empresa. Para periodos mensuales, calcula tanto el inicio local como el inicio local del mes siguiente antes de convertir ambos a UTC; no sumes un mes después de convertir a UTC porque los cambios DST alteran el desplazamiento. Al inspeccionar tablas, restringe el listado al esquema de la conexión actual: nunca infieras que una tabla existe en la base activa porque aparezca en otra base del mismo servidor. Valida zonas IANA al guardar la empresa y prueba cambios de fecha entre zonas, incluidos cruces de medianoche UTC y meses con transiciones DST. El portal de plataforma no tiene empresa activa: sus filtros y fechas de auditoría global usan UTC explícitamente tanto en API como en interfaz.

## Migraciones y base de datos

- No edites migraciones ya ejecutadas. Para cambios de esquema, crea una migración nueva y aditiva.
- Antes de migrar, inspecciona el estado con Artisan y confirma la conexión y base de datos de destino sin revelar credenciales.
- Ejecuta solo las migraciones expresamente autorizadas; `--pretend` permite revisar SQL sin aplicar cambios.
- Nunca ejecutes `migrate:fresh`, `migrate:refresh`, `db:wipe`, rollback no autorizado ni otros comandos destructivos.
- No modifiques ni borres datos existentes para resolver un problema sin autorización explícita.

## Reglas de trabajo

- Antes de cada cambio, inspecciona los archivos afectados, las pruebas y `git status`; conserva todos los cambios locales preexistentes.
- Implementa funcionalidades completas por etapas coherentes y modifica solo los archivos dentro del alcance autorizado.
- No instales dependencias sin necesidad demostrada.
- No hagas commit ni push sin autorización explícita.
- Al terminar, informa los archivos creados o modificados, verificaciones ejecutadas, resultados y riesgos o pendientes conocidos.

## Desarrollo autónomo por hoja de ruta

- Al iniciar cada sesión, lee `AGENTS.md`, `PLAN_DESARROLLO.md` y `PROGRESO.md`; comprueba el estado real del repositorio y los cambios locales antes de editar.
- Identifica la siguiente etapa pendiente en `PLAN_DESARROLLO.md` y avanza hasta completarla. No sustituyas una implementación por un diagnóstico o un plan cuando el trabajo pueda realizarse de forma segura.
- Implementa módulos completos en etapas coherentes, sin duplicar funcionalidades. Toma decisiones técnicas ordinarias con criterios seguros y compatibles, y documenta las decisiones.
- Consulta al usuario solo ante decisiones de negocio importantes que no tengan un criterio estándar seguro, credenciales/configuración externa, riesgo de pérdida de datos o una acción destructiva/irreversible que requiera autorización.
- Al completar una etapa, ejecuta las pruebas relevantes y la suite completa, corrige errores, aplica Pint a los PHP modificados, ejecuta `git diff --check` y actualiza `PROGRESO.md` con resultados reales, migraciones y próxima tarea.
- Continúa con la siguiente etapa mientras el entorno y la sesión lo permitan. Si debes detenerte por límites de contexto o sesión, deja documentos y estado Git listos para retomar desde una tarea concreta.
- No afirmes verificaciones que no se ejecutaron. Distingue explícitamente SQLite de MariaDB/InnoDB, y no presentes las pruebas SQLite como evidencia de concurrencia real.
- La ruta de desarrollo se ordena en `PLAN_DESARROLLO.md`; justifica cualquier reordenamiento por dependencias y mantén la hoja de ruta y el progreso sincronizados.

## Autenticacion y credenciales

- Los flujos de acceso empresarial y del portal de plataforma deben verificar una contraseña incluso cuando no exista una cuenta coincidente. Usa `VerificadorCredencialesService` para comparar con un hash ficticio y siempre rechazar la ausencia de cuenta; conserva mensajes de error genéricos para no revelar identidades.
- Mantén los límites de intentos existentes. Si se cambia el driver o los parámetros de hashing, verifica que las comparaciones de cuentas existentes y desconocidas sigan usando el driver configurado.

## Inventario y costeo

### Traslados con recepción en tránsito

- El traslado inmediato atómico permanece disponible. El flujo `/api/inventario/transferencias-en-transito` es una alternativa para despacho y recepción separados: el envío reduce el saldo físico del origen y crea un registro pendiente; el destino aumenta físicamente solo cuando se registra una recepción parcial o completa. No sumar mercancía en tránsito al stock físico ni a la disponibilidad del almacén destino; presentarla como sección y valoración independiente.
- La recepción debe conservar la referencia del envío y las identidades de lote/serie fotografiadas al despachar; no volver a ejecutar FEFO/FIFO ni recalcular el costo de salida. La valoración informativa del saldo en tránsito usa el costo unitario del movimiento de salida y no modifica el promedio ponderado móvil.
- Las escrituras de envío y recepción son transaccionales, bloquean la empresa y son idempotentes por UUID/payload. Rechazar recepciones parciales superiores al saldo pendiente. Mientras haya cantidad pendiente, no permitir desactivar el control de existencias o cambiar a servicio el producto, dar de baja su lote pendiente ni archivar/desactivar almacenes involucrados. No recibir en un destino con un conteo físico pendiente; primero debe resolverse el snapshot del conteo.
- La migración `2026_12_17_160000_expand_inventario_quantity_precision.php` amplía cantidades a `DECIMAL(22,6)` y `2026_12_17_161000_create_traslados_inventario_tables.php` crea el registro e historial de recepciones. En el estado verificado del 2026-12-17 ambas están `Ran` únicamente en `camdix_erp_pruebas_traslados_20261217`. No asumir que están aplicadas en `camdix_erp`, la demo ni restauraciones; comprobar cada destino antes de exponer el flujo. No modificar migraciones históricas.
- La prueba de concurrencia `backend/tests/Support/mariadb_concurrencia_traslados_en_transito.php` usa dos procesos/conexiones MariaDB/InnoDB independientes, solo permite el esquema ficticio existente `camdix_erp_pruebas_traslados_20261217` y conserva fixtures. La carrera de recepciones y el reintento idempotente pasaron. SQLite prueba reglas y rollback, pero no demuestra concurrencia.

- La valoración inicial es promedio ponderado móvil, por producto y almacén. Cantidades usan seis decimales y costos diez; cálculos con `Brick\\Math\\BigDecimal`, sin `float`, y redondeo HALF_UP a la escala persistida.
- Se rechaza stock negativo. Toda escritura bloquea primero la fila de la empresa dentro de una transacción, verifica membresía activa y luego bloquea registros de inventario. Las transferencias escriben la salida y la entrada en la misma operación atómica.
- Los saldos son materializados y se actualizan solo mediante `InventarioService`; el kardex es append-only desde la aplicación y no ofrece edición ni borrado. Los conteos producen solicitudes pendientes; quien cuenta no puede enviar ni fijar el costo. Su aprobación requiere `inventario.ajustar` y `inventario.aprobar_ajustes`, un aprobador distinto del solicitante y que el saldo no haya cambiado desde el conteo. Si se agregan existencias sin costo vigente, el costo lo indica el aprobador.
- Productos/servicios sin control de existencias, productos o almacenes inactivos/borrados no admiten movimientos. No se desactiva ni retira un producto o almacén mientras tenga saldo o ajustes pendientes.
- Los bloqueos se diseñan para MariaDB/InnoDB, pero PHPUnit usa SQLite en memoria y no prueba concurrencia real. La fila de empresa serializa de momento las escrituras de inventario de toda esa empresa; documenta este compromiso de rendimiento y no afirmes concurrencia verificada hasta probar MariaDB con conexiones independientes.
- `2026_12_04_210000_create_inventario_tables.php` crea el esquema; `2026_12_04_211000_add_inventario_movimientos_permission.php` provisiona el permiso manual a administradores y gerentes existentes. Ambas migraciones deben mantenerse aditivas y no ejecutarse en MariaDB sin autorización expresa.
- Los mínimos y máximos informativos por producto y almacén se guardan en `inventario_niveles_stock`; `empresa_id` se asigna desde `empresa_actual`, las claves compuestas limitan ambas referencias al tenant y `inventario.niveles.gestionar` controla escrituras. `GET /api/inventario/niveles` deriva la alerta del saldo actual; `PUT` configura y `DELETE` retira la regla. Estos límites no cambian existencias, no bloquean movimientos y no reemplazan el kardex. Las cantidades permiten seis decimales; el mínimo no puede superar el máximo. Escrituras serializadas por empresa usan `lockForUpdate()` en MariaDB/InnoDB, pero PHPUnit/SQLite no demuestra su concurrencia.
- Estado local verificado 2026-12-17: las migraciones de niveles `2026_12_16_140000_create_inventario_niveles_stock_table` y `2026_12_16_141000_grant_inventario_niveles_permission` están `Ran` en `camdix_erp`, la demo y el esquema aislado de concurrencia. Las copias restauradas de verificación conservan el estado que tenían al restaurarse. Comprueba cada base con `migrate:status`; el estado de una base no se infiere de otra. Los respaldos/restauraciones permanecen fuera del repositorio en `D:\CAMDIX-ERP\backups`.
- Política aprobada e implementada para lotes, series y vencimientos: control configurable por producto; FEFO para lotes con vencimiento y FIFO para los demás, sin cambiar el promedio ponderado móvil. Los lotes vencidos no se seleccionan para ventas ni consumo; devoluciones, cuarentena y bajas autorizadas conservan historial. La selección manual de lotes requiere permiso y motivo auditado; el código de lote y, según el control configurado, el vencimiento son obligatorios. Las series son únicas por empresa/producto, se mueven individualmente y exigen unidades enteras. Las alertas empresariales parten de 30, 60 y 90 días y se pueden configurar.
- No se permite stock negativo. Las reservas reducen disponible, no stock físico. Nunca inventes lotes ni números de serie para saldo histórico: utiliza una transición explícita, contada, reconciliada y trazable. Toda recepción, salida, devolución, transferencia y reversión debe preservar referencias originales y conciliar existencias generales, saldos de lote/serie y kardex append-only dentro de la misma transacción de inventario. FEFO selecciona primero por vencimiento y FIFO por fecha de ingreso; empates se resuelven por identificador estable. El desempate es una decisión técnica de bajo riesgo.
- La trazabilidad está integrada con entradas y recepciones, salidas y despachos, transferencias, devoluciones y sus reversiones mediante `InventarioService` y `TrazabilidadInventarioService`; el saldo agregado, los saldos por lote/serie y los movimientos trazables deben confirmarse dentro de la misma transacción. La tabla de eventos conserva cuarentena/baja y el origen. La transición de saldos históricos exige conteo real, motivo y clave de idempotencia: no genera un movimiento de kardex ni inventa historia. Las rutas actuales incluyen `GET /api/inventario/lotes`, `/lotes/{lote}`, `/series`, `/vencimientos`, `/movimientos/{movimiento}/trazabilidad`, `PUT /vencimientos/alertas`, `PATCH /lotes/{lote}/estado`, `POST /lotes/{lote}/bajas` y `POST /trazabilidad/transiciones`; todas van bajo autenticación y empresa activa. Antes de describir una ruta como disponible en un entorno, confirma que las migraciones requeridas por ese flujo estén aplicadas allí.
- Migraciones aditivas de trazabilidad: `2026_12_16_230000_create_inventario_trazabilidad_tables.php`, `2026_12_16_231000_expand_business_quantities_to_six_decimals.php`, `2026_12_16_232000_grant_inventario_trazabilidad_permissions.php` y `2026_12_16_233000_create_inventario_trazabilidad_transitions.php`. La prueba de esquema protege en particular `pedido_venta_detalles.cantidad_atendida`. Tras reservas y conteos trazables, el 2026-12-17 se verificaron `camdix_erp`, la demo y el esquema aislado de concurrencia en 66 `Ran` / 0 `Pending`; cada destino se comprobó independientemente y sus respaldos/restauraciones se conservan fuera del repo. Verifica cada destino antes de usarlo.
- Las reservas explícitas de pedidos se almacenan en `inventario_reservas` y su historial inmutable en `inventario_reserva_eventos`; la selección física por reserva se conserva en `inventario_reserva_asignaciones` y `inventario_reserva_evento_asignaciones`. `GET /api/ventas/{pedido}/reservas`, `POST /api/ventas/{pedido}/detalles/{detalle}/reservas` y `POST /api/ventas/{pedido}/reservas/{reserva}/liberar` requieren `auth:sanctum` y `empresa.contexto`; crear/liberar requieren `inventario.reservas.crear`/`inventario.reservas.liberar`. No se reserva automáticamente al aprobar un pedido. Las reservas reducen stock disponible, no stock físico ni kardex; las salidas manuales, traslados, ajustes, devoluciones y consumos centrales deben respetar las cantidades comprometidas. Un despacho consume las identidades exactas de la reserva de la misma línea y almacén, libera excesos al cambiar de almacén y libera el saldo restante al completar o anular el pedido. La selección manual requiere permiso y motivo auditable. La operación usa bloqueo de empresa, transacción e idempotencia.
- Las reservas trazables aplican FEFO/FIFO y las pruebas Feature verifican lotes, series, selección manual, aislamiento, expiración/cuarentena, liberación parcial y consumo exacto en despacho. Cuando un lote pasa a cuarentena o baja, las asignaciones todavía activas se liberan en la transacción de estado, con evento y detalle de identidades; volver a habilitar el lote no reactiva reservas anteriores. La migración aditiva `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php` está `Ran` únicamente en `camdix_erp_concurrency_test_20261207_102010`; la E2E y concurrencia de asignaciones físicas ya pasaron allí. Sigue `Pending` en `camdix_erp` y `camdix_erp_demo_20261216_d4388109`; no expongas esos flujos en esos destinos hasta aplicar la migración y verificarla individualmente.
- Dos conexiones MariaDB 10.4.32/InnoDB independientes verificaron reservas agregadas concurrentes, reserva frente a salida física, aprobación duplicada de un conteo trazable, reintento concurrente del mismo traslado y asignación concurrente del mismo lote FEFO en `camdix_erp_concurrency_test_20261207_102010`. Tras aplicar la migración de asignaciones físicas en ese esquema, las tres carreras del script `mariadb_concurrencia_reservas.php` pasaron; se conservaron fixtures ficticios. Los conteos guardan snapshots inmutables, exigen aprobación de otra persona y concilian lotes/series, saldo agregado y kardex dentro de una operación transaccional; validan que el estado fotografiado no haya cambiado y que las reservas no produzcan disponible negativo. PHPUnit/SQLite valida reglas y rollback, no bloqueos reales.
- `backend/tests/Support/mariadb_concurrencia_conteo_trazable.php` acepta `--preflight` y `--run`; usa dos procesos y conexiones independientes para competir por la aprobación del mismo conteo, exige el esquema aislado existente, migración `2026_12_17_100000_create_ajustes_inventario_trazables` e InnoDB, y conserva todos sus fixtures. No apuntar a `camdix_erp` ni a la demo.
- El ensayo `backend/tests/Support/mariadb_concurrencia_reservas.php` acepta `--preflight` y `--run`; debe ejecutarse con PHP 8.3.37 y variables de proceso `DB_CONNECTION=mariadb`, `DB_DATABASE=camdix_erp_concurrency_test_20261207_102010`. Su ejecución posterior a la nueva migración ya verificó tres carreras con conexiones independientes; `--run` agrega datos ficticios permanentes, no limpia/restaura y no debe apuntarse a `camdix_erp`, la demo o `$restoredatabase`.
- En destinos donde `2026_12_17_110000_create_inventario_reserva_trazabilidad_tables.php` sigue pendiente, las reservas genéricas de productos sin trazabilidad siguen funcionando. Las reservas de productos que controlan lotes, series o vencimientos deben fallar con HTTP 503; no deben persistirse sin asignación física. Si ambas tablas de asignaciones están ausentes, el listado y la liberación de reservas legadas siguen operativos. Si solo existe una de las dos, la API debe fallar cerrada con HTTP 503; nunca omitas una liberación ante esquema parcialmente aplicado.
- Las transferencias de almacén se hacen en una operación transaccional y conservan lote/serie y vínculo `movimiento_origen_id`. `GET /api/inventario/transferencias` y `GET /api/inventario/transferencias/{id}` consultan mediante `empresa_actual`, filtran/paginan y no revelan claves idempotentes; un ID de otra empresa responde 404. La pantalla React `#/almacenes/traslados` crea traslados con clave UUID, conserva la clave ante fallo para reintentar y muestra el historial trazable. El mismo UUID y hash devuelve la operación existente y una carga distinta responde 409. La carrera concurrente del mismo traslado ya se comprobó en MariaDB/InnoDB con dos procesos y conexiones independientes en el esquema ficticio aislado; sus fixtures se conservan y no deben limpiarse automáticamente.
- Verificación histórica del bloque de traslados 2026-12-17: PHPUnit completo 433/433 (5.376 aserciones), Playwright ordinario 188 aprobadas/8 E2E reales omitidas, frontend 26/26, ESLint, Vite build y Pint aprobados; la E2E de traslados pasó 1/1. La E2E y concurrencia InnoDB de reservas físicas se verificaron después en la misma fecha, tras aplicar la migración solo al esquema aislado; los resultados actuales constan en `PROGRESO.md`.
- El 2026-12-17 el esquema ficticio aislado de concurrencia se respaldó con `mysqldump` en `D:\CAMDIX-ERP\backups\camdix_erp_concurrency_test_20261207_102010_pre_reservas_trazables_20261217_155808.sql` (3.011.068 bytes; SHA-256 `EE53474A1EE479A61E94BC9A228A35F5911E5BF4E259E84956EB22171B79219C`) y se restauró en `camdix_reserva_restore_20261217_155808`; coincidieron 110 tablas y conteos agregados. La migración se aplicó solo al esquema de concurrencia. `camdix_erp` no se cambió. La clasificación agregada de la demo encontró una cuenta fuera de los dominios ficticios reservados; no se hizo respaldo sin cifrar ni se migró ese destino. Comprueba cada base por separado.
- Existe un esquema vacío accidental llamado literalmente `$camdixRestoreDb`, resultado de un primer intento fallido de nombrar la restauración; tiene cero tablas. No lo alteres ni elimines sin autorización específica. También se conserva intacto `$restoredatabase`.
- Fabricación aprobada: fórmulas versionadas, consumos reales, producción parcial/completa, costos directos e indirectos configurables y mermas autorizadas y trazables. Las órdenes fijan una versión de fórmula; eventos de consumo/producción son idempotentes e inmutables y se integran transaccionalmente con `InventarioService`. No contabilices automáticamente costos ni afirmes integración con libro general hasta definir y validar el tratamiento contable especializado de trabajo en proceso, capitalización, variaciones y mermas.
- El esquema anterior solo recibe nuevas migraciones aditivas. Antes de aplicarlas localmente, verifica motor, base, `migrate:status`, respaldo y que el destino sea autorizado; una revisión con `migrate --pretend` no aplica cambios. Nunca migres automáticamente al iniciar Laravel o React.

## Compras

- La moneda de una orden se toma de `empresas.codigo_moneda`; el cliente no puede cambiarla. Las órdenes internas se pueden aprobar y recibir parcial o completamente. La recepción modifica inventario mediante `InventarioService`; no crea CxP.
- Proveedor, producto, almacén y línea de orden se resuelven dentro de `empresa_actual`; las claves foráneas compuestas mantienen la misma empresa en el esquema.
- La aprobación usa `compras.aprobar`; no publica stock. La recepción requiere `compras.recibir`, enlaza la entrada con `InventarioService` y comparte su transacción y bloqueo de empresa. El costo real se captura por recepción y actualiza el promedio ponderado móvil existente.
- Los montos usan `BigDecimal`; entradas se limitan a la precisión de columna y un subtotal que exceda `DECIMAL(40,10)` se rechaza antes de persistirse. Los intentos de recepción superiores al saldo pendiente revierten orden, recepción, inventario y kardex.
- Anular se limita a órdenes en borrador o aprobadas que no tengan recepciones; una recepción publicada es historial y no puede borrarse. Las devoluciones parciales de compra compensan una recepción y sacan existencias al costo promedio vigente; su reversión agrega existencias al costo unitario histórico del movimiento compensatorio original. Devoluciones y reversiones son inmutables e idempotentes y no crean obligaciones financieras ni crédito al proveedor. Los bloqueos se diseñan para InnoDB; SQLite no demuestra la concurrencia real.
- `FacturaProveedorService` permite capturar una factura de proveedor a partir de recepciones de una o varias órdenes de compra de la misma empresa, proveedor y moneda. Cada línea conserva el enlace a su recepción y detalle de compra; la cabecera mantiene `orden_compra_id` como vínculo principal compatible con el esquema, mientras las órdenes de origen completas se derivan de las líneas. El servidor bloquea las órdenes y recepciones en orden estable, comprueba que cada orden seleccionada aporte una línea, evita sobre-facturar y crea una sola CxP al confirmar. No cambiar el vínculo primario ni confiar en IDs del cliente para determinar empresa/proveedor; los reportes/UI deben mostrar las órdenes reales de las líneas.
- No existe aún módulo de importación aduanera. No inventes campos de declaraciones, clasificación arancelaria, Incoterms, impuestos de importación o distribución de costos de internación; validar el flujo con operación de comercio exterior y asesoría tributaria/contable antes de capitalizar esos costos. Las migraciones de compras son aditivas; verifica su estado con Artisan en cada entorno. La segunda amplía permisos de roles de sistema existentes; su `down()` conserva los grants porque no hay forma fiable de distinguir asignaciones preexistentes de las insertadas por `insertOrIgnore`.

## Ventas

- Los pedidos y cotizaciones toman el precio del catálogo o de una lista vigente; el servidor calcula descuentos autorizados, afectación tributaria configurable y totales con BigDecimal, HALF_UP y dos decimales monetarios. El cliente no puede establecer precios ni importes calculados.
- El pedido usa empresas.codigo_moneda cuando no se selecciona lista; una lista vigente define PEN o USD. Si la moneda es distinta de la base, el pedido captura un tipo de cambio explícito. Aprobarlo no reserva existencias. Cada despacho verifica cantidad pendiente y deja que InventarioService valide saldo disponible y contabilice la salida al costo promedio vigente dentro de la misma transacción y bloqueo de empresa. Los números de pedidos y cotizaciones se generan en servidor mediante series independientes por empresa y tipo (PV y COT predeterminadas); la reserva del correlativo comparte la transacción del documento y el cliente no puede imponer su número. La administración de series está en GET/POST/PATCH /api/ventas/series con permisos específicos.
- Los pedidos y despachos consultados pertenecen al contexto de empresa. El número de pedido y despacho es único por empresa. Un pedido con despacho no se anula; las devoluciones parciales enlazadas al despacho reponen existencias al costo histórico de salida, sin crear reembolsos ni alterar importes del pedido. Revertir una devolución de venta retira al promedio móvil vigente las unidades que volvieron; si el saldo disponible no alcanza, la transacción completa se revierte.
- Los despachos y sus líneas son inmutables a través de Eloquent. Cotizaciones y pedidos fotografían moneda, tipo de cambio, descuentos, base imponible, nombre/código/tasa de afectación, impuesto y total. La conversión conserva esos importes históricos; no recalcula con el catálogo actual. La configuración tributaria usa códigos internos configurables y no demuestra cumplimiento SUNAT.
- Las migraciones de ventas y listas de precios se verificaron como ejecutadas en la base local durante la última etapa. Comprueba siempre `migrate:status` en el entorno de destino; las migraciones de grants conservan asignaciones al revertir su registro cuando no se puede determinar su procedencia.

## Estado funcional actualizado (2026-12-08)

- `frontend/` ya existe como aplicación React + Vite; contiene pantallas conectadas a la API para autenticación/contexto, empresas, usuarios/roles, terceros, catálogo, almacenes/inventario, compras, ventas, facturas de proveedor, documentos financieros de venta, devoluciones, reportes, conciliación bancaria, tesorería y notas internas. Usa `sessionStorage` para el Bearer PAT, maneja seis decimales en cantidades y oculta la pantalla anterior al cambiar empresa. El Playwright opt-in en Edge ejecuta contra Laravel y MariaDB aislado el alta/recepción de compra, aprobación/despacho de venta, devoluciones parciales de compra y venta con reversiones, factura de proveedor, pagos y cobro desde UI, documento comercial no fiscal, reportes y conciliación/cierre. La expiracion por HTTP 401 esta cubierta; las cargas de usuario, empresas y permisos comparan la generacion del PAT vigente antes de actualizar el estado global. Los avisos de pantalla quedan ligados al token y a la empresa activa, y se invalidan al cerrar sesion, vencer el PAT o cambiar de empresa. Playwright prueba respuestas tardias de permisos, listas y operaciones de la sesion o empresa anterior. La liquidacion financiera de devoluciones sigue pendiente. La revisión de accesibilidad ya cubre foco de diálogos, navegación móvil, contraste de los textos identificados y anuncios live. Los formularios de documentos financieros de venta y facturas de proveedor, cobros y pagos asocian errores 422 con aria-invalid/aria-describedby; la revisión manual con lector de pantalla sigue pendiente.
- La base de accesibilidad del frontend incluye skip link, landmarks para contenido principal, estado actual de navegación, mensajes live, foco visible, contención/retorno de foco en diálogos y reducción de movimiento. E2E verifica navegación por teclado, Escape, expiración de PAT tras 401 y diálogo modal. Las pantallas financieras grandes se cargan como chunks separados. No es certificación WCAG: faltan revisión manual completa de contraste y lector de pantalla.
- La API `GET /api/permisos/efectivos` entrega permisos del Team actual y excluye `plataforma.*` para construir navegación autorizada.
- Listas de precios, tipo de cambio, descuentos por línea/documento e impuestos configurables están implementados para pedidos y cotizaciones. La nota interna se emite al completar un pedido y no constituye comprobante fiscal ni liquidación financiera. Las devoluciones y sus reversiones compensan inventario; la cantidad neta facturable descuenta devoluciones vigentes y vuelve a incluir cantidades al revertir. Esto no crea notas de crédito, reintegros ni ajustes a CxC.
- Los reportes actuales incluyen resumen por periodo, detalle de ventas despachadas, inventario valorizado y CSV limitado al tenant; la utilidad bruta se marca como estimada.
- En MariaDB local `camdix_erp` y en el esquema aislado `camdix_erp_concurrency_test_20261207_102010`, la migración `2026_12_08_090000_expand_tipo_movimientos_inventario` está `Ran`. Amplía `movimientos_inventario.tipo` a 50 caracteres para admitir eventos de reversión. Comprueba siempre destino, estado y respaldo antes de migrar otro entorno.
- Se ejecutó una prueba real de concurrencia para el último administrador en un esquema aislado `camdix_erp_concurrency_test_20261207_102010`, usando dos procesos PHP y conexiones MariaDB independientes: una remoción confirmó, otra revirtió y quedó un administrador activo. El esquema aislado y sus fixtures se conservan; no se eliminan sin autorización.
- Se probaron en MariaDB 10.4.32/InnoDB dos intentos simultáneos de conciliar la misma línea bancaria desde procesos y conexiones independientes: uno confirmó, el otro recibió 409 y quedó un único evento inmutable. La migración 129 se aplicó en la base local y el esquema aislado solo tras verificar destino, Pending y respaldos; los fixtures de prueba se conservan.
- `backend/tests/Support/mariadb_concurrencia_inventario.php` prueba dos salidas simultáneas del mismo saldo con procesos y conexiones independientes; una salida de 7 unidades se confirma, la otra recibe 409 y el saldo queda en 3.000000. Requiere MariaDB 10.4.32/InnoDB y solo ejecuta contra un esquema `camdix_erp_concurrency_test_*` existente; conserva todas sus filas de auditoría.
- `backend/tests/Support/mariadb_concurrencia_niveles_stock.php` tiene un modo obligatorio `--preflight` de solo lectura y `--run`; cualquier otro modo se rechaza antes del bootstrap. Requiere PHP 8.3.37, entorno `local`, MariaDB 10.4.32, esquema `camdix_erp_concurrency_test_*` existente, ambas migraciones de niveles aplicadas e InnoDB. Crea fixtures sintéticos retenidos, ejecuta dos escrituras independientes mediante el controlador y valida que el bloqueo de empresa mantenga una sola fila coherente. No crea esquemas, migra ni limpia.
- La E2E optativa `frontend/e2e/laravel-niveles-stock.spec.js` valida el CRUD desde React contra Laravel/MariaDB y conserva fixtures sintéticos. Para una E2E real, fija `DB_DATABASE` al iniciar Laravel, configura `CAMDIX_E2E_API_BASE` y `CAMDIX_API_PROXY_TARGET` en el proceso Playwright, y no reutilices un listener local existente cuyo esquema no haya sido comprobado. La configuración por defecto de desarrollo sigue usando `127.0.0.1:8000`.
- Playwright ejercitó el registro de usuario/empresa, selección por PAT, catálogos, compra/recepción y devolución/reversión, venta/despacho y devolución/reversión, factura de proveedor, CxP y dos pagos parciales, documento comercial no fiscal, CxC/cobro, reportes y conciliación/cierre bancaria con Laravel real y MariaDB aislado. Deja sus datos únicos; no usa la base principal.
- Cotizaciones de venta permiten crear/editar borradores con productos o servicios, registrar aceptación/rechazo, anular y convertir idempotentemente a pedido. Descuentos, afectaciones tributarias y precios se conservan como snapshots; la conversión rechaza importes cliente y cambios de descuento.
- GET/POST /api/ventas/{pedido}/servicios consultan y registran cumplimiento parcial o completo, aislado por empresa y separado del kardex; usan ventas.ver y ventas.servicios.registrar.
- Migraciones locales de servicios: `2026_12_07_100000_add_soporte_venta_servicios.php` y `2026_12_07_101000_grant_servicios_venta_permission.php`, ambas `Ran` en `camdix_erp`. El respaldo previo verificado se registra en `PROGRESO.md`.

## Ventas comerciales — estado vigente (2026-12-07)

- ventas.descuentos.aplicar gobierna descuentos porcentuales por línea/documento; la API vuelve a calcular todo y rechaza importes calculados enviados por el cliente.
- CalculoTotalesVentaService usa aritmética decimal exacta; precio aplicado, subtotal, descuentos, bases, impuesto y total se redondean HALF_UP a dos decimales. Las columnas conservan precisión decimal amplia para compatibilidad histórica, pero las nuevas operaciones comerciales persisten centavos.
- Afectaciones por empresa se configuran en /api/configuracion/afectaciones-tributarias; admiten códigos alfanuméricos o numéricos, nombre, tasa y estado. Los productos solo pueden guardar códigos existentes y activos. Los códigos predeterminados son valores internos configurables, no una validación de SUNAT.
- La brecha de precisión de cantidades se cerró con la migración aditiva `2026_12_07_119000_expand_cantidades_a_seis_decimales.php`, aplicada a la MariaDB local. Verifica el esquema y `migrate:status` en otros entornos antes de usarlos.
- Migraciones locales aplicadas: 2026_12_07_110000_add_descuentos_e_impuestos_a_documentos_venta y 2026_12_07_111000_grant_ventas_descuentos_permission. Verificar su estado en cada otro entorno.

## Preparación de comprobantes electrónicos

- `GET /api/documentos-financieros-venta/{documento}/preparacion-electronica` es una consulta de solo lectura, protegida por autenticación, contexto empresarial y `ventas.documentos_financieros.ver`. El documento se resuelve desde la relación de `empresa_actual`; la ruta no acepta un identificador empresarial para cambiar el ámbito.
- La preparación presenta el documento comercial no fiscal confirmado, sus líneas y la cuenta por cobrar ya creada. No genera XML, no envía documentos a SUNAT/proveedores, no habilita emisión fiscal y no crea ni modifica obligaciones. Un futuro comprobante fiscal debe enlazarse a la CxC existente sin duplicar deuda.
- El reporte enumera brechas de identidad fiscal histórica, mapeo oficial de unidad/afectación, serie y proveedor. UBL 2.1 es solo una referencia técnica; el reporte no declara cumplimiento ni homologación. La ficha legal actual no es un snapshot histórico del documento.
## Datos demostrativos

- `DatabaseSeeder` no genera usuarios ni contraseñas predeterminadas. `camdix:datos-demo {empresa_id}` crea únicamente registros maestros; el escenario comercial requiere además `--operaciones --usuario-id={id}` y una membresía activa del usuario existente. No se crean usuarios ni credenciales.
- El servicio rechaza cualquier entorno excepto PHPUnit con SQLite `:memory:` o una aplicación `local` con driver MySQL/MariaDB y base `camdix_erp_demo_*`. Nunca ejecutarlo en `camdix_erp` ni en producción. El modo demo no debe ejecutarse automáticamente durante la instalación.
- Los escenarios comerciales son idempotentes y transaccionales: orden, recepción, comprobante proveedor tipo `99` reservado para demo y CxP a crédito; pedido con producto y servicio, despacho, cumplimiento completo que emite su nota interna y documento comercial no fiscal que crea CxC a crédito. En modo operaciones agrega una cuenta bancaria, medio de pago y fondo sintético reservado, además de una cobranza parcial y un pago parcial de `20.00` cada uno, aplicados a la primera cuota de CxC y CxP. No representan dinero real ni comprobantes fiscales.
- La salida del comando en modo `--operaciones` debe decir que sí se crean registros locales demostrativos de cobros y pagos, a la vez que aclara que no hay pagos bancarios reales ni emisión fiscal; no afirmar que no se registraron pagos.
- Los códigos, claves y números reservados `DEMO-*`/`CAMDIX-DEMO|*` no deben reutilizarse. Ante una colisión o un documento/catálogo que no coincida con el escenario esperado, el proceso aborta y revierte la transacción; no sobrescribe registros existentes. El modo maestro continúa siendo independiente y no carga stock ni documentos financieros.

## Accesibilidad del frontend

- Si no se pueden cargar los permisos efectivos, la interfaz debe fallar de forma cerrada: ocultar módulos y consultas protegidas hasta que el reintento funcione. Permisos desconocidos nunca equivalen a acceso completo.
- Los estados dinámicos de carga del dashboard deben anunciarse con `role="status"` y `aria-live="polite"`; ocultar el spinner decorativo.
- Si falla una consulta de indicadores, mostrar el valor como no disponible, nunca como cero; anunciar el error y ofrecer reintento accesible.
- Mantener nombres accesibles para controles, buscadores y selectores; ocultar elementos decorativos a tecnologías de asistencia.
- Los diálogos modales deben utilizar `useAccessibleDialogs`, mantener el foco dentro del diálogo, responder a Escape y devolver el foco al control que los abrió.
- Si hay diálogos anidados, conserva el destino de retorno de cada nivel: al cerrar el diálogo superior se restaura el control que lo abrió dentro del diálogo anterior y, al cerrar el último, el control original. Mantén una E2E que cubra el cierre en cascada.
- La navegación debe conservar todas sus opciones en pantallas estrechas; comprobarla con Playwright en un viewport móvil.
- Mantener contraste mínimo WCAG AA de 4.5:1 para texto normal y 3:1 para texto grande o componentes visuales relevantes.
- Los mensajes de error y éxito deben anunciarse con regiones vivas adecuadas. Cuando una validación identifique un campo, asociar el mensaje mediante `aria-describedby` y reflejar `aria-invalid`. Para Laravel, leer `ApiError.payload.errors`, limpiar el error al corregir el campo y remapear índices cuando la UI omita líneas del arreglo enviado.
- Los formularios genéricos de `App.jsx` deben aplicar ese patrón a campos de registro, cuotas y detalles (`detalles.N.*`), y limpiar errores al corregir o reordenar filas. No dejar una alerta de resumen obsoleta después de corregir todos sus campos.
- Las pruebas automatizadas complementan, pero no reemplazan, la revisión manual con teclado y lector de pantalla; no declarar conformidad WCAG sin una auditoría completa.

## Autorización de reportes

- `reportes.ver` habilita el área común de reportes, pero por sí solo no autoriza datos de ningún módulo. El resumen solo debe incluir ventas con `ventas.ver`, compras con `compras.ver` e inventario con `inventario.ver`; las rutas de detalle deben comprobar también el permiso del módulo correspondiente.
- Los costos de salida, la valoración de inventario y los márgenes estimados requieren `inventario.ver`, incluso cuando se consultan desde un reporte de ventas o su exportación. No incluir esas columnas o importes en JSON/CSV si falta ese permiso.
- Las vistas JSON requieren `reportes.ver` y el permiso de lectura del módulo solicitado. El CSV requiere `reportes.exportar` y el permiso de lectura del módulo/cartera correspondiente, sin exigir `reportes.ver` adicionalmente. En antigüedad, permite abrir la pantalla de exportación CSV con esos dos permisos, sin pedir el JSON ni mostrar filas; el modo de reporte en pantalla conserva `reportes.ver`. Prueba que no se pueda exportar otra cartera ni otro módulo.
- `GET /api/reportes/compras` lista líneas de recepciones confirmadas dentro del periodo, con paginación y valores recibidos; requiere `reportes.ver` y `compras.ver`. No representa CxP ni descuenta devoluciones de compra.
- `GET /api/reportes/compras/exportar` exige además `reportes.exportar`, rechaza `empresa_id` del cliente y aplica neutralización CSV a campos de texto.
- En devoluciones de venta, una nota de crédito comercial vinculada debe revertirse antes que la devolución. La interfaz debe deshabilitar la reversión de la devolución hasta que la nota se revierta y explicar el requisito; el servidor sigue siendo la autoridad.

## Autenticacion publica

- Las rutas publicas de registro e inicio de sesion deben conservar limitacion de intentos. Mantener limites por IP/ruta para que registro, inicio de sesion empresarial y portal de plataforma no compartan accidentalmente un mismo contador. El portal añade su propio límite de fallos por correo normalizado; en despliegues con varias instancias, usar un cache compartido para todos los buckets. Añadir pruebas HTTP de 429 y de éxitos que no incrementan el contador de fallos.
- `config/sanctum.php` tiene `expiration = null` y los flujos de usuario emiten PAT sin fecha individual: los tokens empresariales no caducan automáticamente. Antes de producción, fijar y probar una política de vida/rotación/revocación; no introducir un vencimiento que cierre sesiones existentes sin documentar el impacto. Las rutas de negocio no tienen límite general de solicitudes: evaluar cuotas específicas de producción sin debilitar operaciones idempotentes ni reglas por tenant.

## Preparacion de despliegue

- Usar `OPERACION_DESPLIEGUE.md` como checklist operativo; no asumir proveedor ni configuracion de produccion que no exista en el repositorio.
- `composer run setup` es solo para preparacion local con dependencias de desarrollo: instala dependencias PHP mediante `composer install`, ejecuta `npm ci` para `backend/` y `frontend/`, y compila los dos proyectos sin vaciar sus salidas. No debe copiar ni modificar `.env`, regenerar `APP_KEY` ni ejecutar migraciones. Produccion requiere los pasos separados de `OPERACION_DESPLIEGUE.md`.
- Para el arranque integrado local usa `iniciar-camdix.ps1`: verifica PHP 8.3.37, Node/npm, MariaDB/XAMPP y el esquema local, sin leer ni mostrar credenciales ni migrar. `scripts/iniciar-desarrollo.ps1` lanza Laravel, queue, scheduler y Vite en puertos separados (Laravel 5174, React 5173). El scheduler ejecuta diariamente la sincronización de tipos de cambio a las 06:15 hora de Lima; la conexión a BCRPData debe estar disponible. No lanzar Pail en Windows porque PHP no proporciona `pcntl`. `Ctrl+C` debe detener todos los procesos del conjunto.
- Mantener secretos fuera del repositorio y del bundle Vite. CORS para `api/*` se configura mediante `CORS_ALLOWED_ORIGINS` como lista de origenes exactos separados por coma; vacio significa sin acceso cross-origin y los comodines son rechazados. Se permiten cabeceras Bearer/API y no cookies ni credenciales CORS.
- Antes de habilitar frontend y API en origenes distintos, configurar el origen final exacto y comprobar el preflight; no aceptar `X-Empresa-Id` como contexto. Para despliegue del mismo origen, dejar la lista CORS vacia.
- No marcar produccion lista por pruebas SQLite o por `GET /up`; verificar MariaDB/InnoDB, respaldos/restauracion y dependencias por separado.
- Aplicar migraciones solo con alcance autorizado, destino verificado y respaldo recuperable confirmado.

## Responsive financial UI checks

- At a 375 px viewport, keep the document within the viewport width. Wide treasury tables may scroll horizontally inside their own `.table-scroll` region; they must not widen the page.
- Treasury forms in modal dialogs must remain within the viewport and contain their content without horizontal overflow. Keep long forms vertically scrollable.
- Cover both table scrolling and a financial modal form in Playwright smoke tests; these browser checks supplement, but do not replace, manual mobile and assistive-technology review.

## Dependency security audits

- Before a release, run `./scripts/auditar-dependencias.ps1` to audit Composer and NPM lockfiles against their configured online advisory sources.
- The audit requires network access and uses `D:\tools\php83\php.exe` to run the Composer PHAR directly. It audits `backend/composer.lock`, `backend/package-lock.json`, and `frontend/package-lock.json`.
- The audit requires those manifests and lockfiles to exist. It does not install or update packages or modify lockfiles.
- Review and resolve advisories deliberately; do not run `composer update`, `npm audit fix`, or other dependency mutations as part of the audit itself.

## Frontend release artifact

- After building Vite, run `./scripts/auditar-bundle-frontend.ps1`. It checks `index.html` asset references, prohibited environment/credential/database file names, and a small set of known private-key, PAT, cloud-key, and secret-assignment patterns.
- The audit reads only `frontend/dist` and never prints matched content. It is a targeted safeguard, not proof that a bundle contains no possible secret; still review build configuration and deployment variables.
- `./scripts/verificar-calidad.ps1` runs this check after its frontend build.

## Revocación de sesiones de plataforma

- `DELETE /api/plataforma/auth/sesiones` revoca idempotentemente los otros PAT del operador autenticado que tengan `personal_access_tokens.empresa_id IS NULL`; debe excluir el PAT de la solicitud y no alcanzar operadores ni tokens empresariales.
- La interfaz pide confirmación antes de cerrar las otras sesiones y explica que la sesión actual permanece activa.
- La desactivación de `AdministradorPlataforma` mediante Eloquent elimina sus PAT desde el evento del modelo. Si un cambio externo a Eloquent deja la cuenta inactiva, el middleware elimina sus PAT y rechaza la solicitud. Un cambio SQL que desactive y reactive la cuenta antes de que el middleware observe el estado inactivo evade ambos mecanismos; las futuras herramientas de administración deben cambiar el estado mediante una operación Eloquent transaccional que revoque las sesiones.

## HTTP security headers

- `AgregarCabecerasSeguridad` is global and runs before Laravel's CORS middleware so normal web/API responses and short-circuited preflight responses receive `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, a restrictive `Permissions-Policy` for camera, microphone, and geolocation, and `Cache-Control: no-store` so authenticated API responses are not stored by browser/shared caches.
- Tests must cover web, API, and allowed CORS preflight responses. Do not add HSTS until HTTPS termination and trusted-proxy behavior are verified for the target host. Do not invent a Content-Security-Policy without testing frontend origins and required assets.

## Frontend accessibility regression checks

- Keep the skip link, keyboard-only login/company selection, focus-visible outline, dialog focus containment/restoration, and reduced-motion behavior covered in Playwright.
- These browser checks verify selected regressions only. They do not establish screen-reader compatibility or WCAG conformance; record manual review findings separately.

## Continuous integration

- `.github/workflows/ci.yml` validates changes to `main`, pull requests targeting `main`, and manual runs. External actions are pinned by commit SHA and the workflow token only has read access to repository contents.
- The backend job uses PHP 8.3, SQLite in memory, Composer validation/audit, Pint, and PHPUnit. The Node 24 frontend job runs NPM audit against both `backend/package-lock.json` and `frontend/package-lock.json`, then installs frontend dependencies and runs unit tests, Playwright Chromium, ESLint, build, and bundle audit.
- CI does not load `.env`, use secrets, connect to MariaDB, or execute migrations. Its tests do not replace authorized MariaDB/InnoDB checks.
- A local review cannot confirm that GitHub executed a workflow; verify the remote run for the corresponding published commit or pull request.

## General company settings UI

- Render generic company parameters through the existing `/api/configuracion` API only; never send a client-selected `empresa_id`.
- Keep the tax-affectation catalog on its dedicated API and editor. Do not allow generic editing or deletion of `ventas_afectaciones_tributarias`.
- Hide generic create/update/delete controls unless `configuracion.gestionar` is effective. The backend remains authoritative for every operation.
- Company parameters may be visible to users with `configuracion.ver`; do not store credentials or secrets in them. Treat displayed values as untrusted text and keep tenant isolation on the server.
## Paginated resource screens

- `ResourcePage` sends Laravel's standard `page` query only for resources whose API is paginated. Members use the separate `paginacion` response object; map its current/last page and total explicitly.
- Show search and status filters only when that endpoint validates the corresponding query parameter. Never imply a local filter is applied if only the server query is supported.
- Status filters must use values accepted by that module's backend validator and keep their selected values independent between modules that share `ResourcePage`.
- Date filters must use the exact query names and semantics validated by the endpoint. For ranges, constrain the end date in the UI and keep the server validation authoritative; reset pagination when filters change.
- Keep pagination controls keyboard accessible and expose the current page/status to assistive technology. Add E2E coverage for the standard paginator and any custom response metadata shape.
- For supplier invoice lists, use the API paginator and its validated status/date filters; reset to page 1 when a server filter changes. Text search is currently page-local, so label it clearly and do not imply it searches all server results.

## Periodos de reportes

- Al iniciar una consulta con filtros de periodo nuevos, limpia los resultados del periodo anterior. Si falla la consulta, no presentes cifras antiguas bajo el periodo seleccionado.
- Protege las pantallas de reportes frente a respuestas fuera de orden: una respuesta tardia de una consulta anterior no debe sobrescribir el periodo vigente.
- En antiguedad de saldos, aplica la misma regla al cambiar cartera o fecha de corte; deja claro el estado de carga y no mantengas saldos del corte anterior.
- La navegación y el selector de antigüedad de saldos solo deben mostrar carteras para las que el usuario tenga permiso; iniciar con la primera cartera autorizada y no consultar una cartera prohibida.

## Solicitudes de listados

- Al cambiar pagina, busqueda o filtros, una respuesta tardia de una solicitud anterior no debe reemplazar los resultados mas recientes. Identifica cada carga y solo permite que la solicitud vigente actualice filas, errores y estado de carga.
- No conserves resultados anteriores mientras se consulta una combinacion nueva de filtros; si falla, muestra un estado de error con reintento.

## Permisos del libro de tesoreria

- `GET /api/movimientos-tesoreria` limita las filas a las cajas y/o cuentas bancarias que el usuario puede consultar. Una transferencia entre caja y banco contiene datos de ambos lados; omite sus relaciones `transferencia` y `reversionTransferencia` cuando falte permiso de lectura para cualquiera de esos lados. Conserva los movimientos individuales permitidos.
- `GET /api/reportes/tesoreria/movimientos/exportar` requiere `reportes.exportar` y lectura del origen; un listado sin filtro queda limitado a caja y/o bancos permitidos. Exige fechas desde/hasta con un periodo inclusivo máximo de 366 días calendario, exporta el conjunto completo por bloques y consulta siempre `empresa_actual`; rechaza `empresa_id`, `page` y `por_pagina`. Para transferencias/reversiones incluye referencia de la transferencia original, lado, moneda e importes de destino, tipos de cambio, conversión y diferencia cambiaria solo si el usuario puede ver todos los tipos de origen implicados; si falta un permiso, deja en blanco todas las columnas de detalle de esa transferencia. Los campos descriptivos usan `App\Support\CsvSeguro` para neutralizar fórmulas.

## Pruebas E2E de mutaciones

- En Playwright, espera la respuesta HTTP exacta de una mutacion antes de afirmar el payload capturado o el estado persistido. No uses texto generico que tambien pueda coincidir con un control optimista del formulario como unica sincronizacion.

## Privacidad de origen en cobros y pagos

- `cuentas_por_cobrar.ver` y `cuentas_por_pagar.ver` permiten consultar las carteras y sus liquidaciones, pero no conceden por si mismos acceso a cajas ni bancos. Oculta sus identificadores y relaciones en cobros, pagos, reversiones y movimientos asociados salvo que el usuario tenga `caja.ver` o `bancos.ver`, respectivamente.
- A la inversa, `caja.ver` y `bancos.ver` no conceden acceso al detalle de una cartera: en `GET /api/movimientos-tesoreria`, carga las relaciones de cobro y pago, sus terceros e identificadores únicamente cuando el usuario tenga `cuentas_por_cobrar.ver` o `cuentas_por_pagar.ver`, respectivamente.
- Los filtros `origen_tipo=caja|banco` requieren tambien el permiso de lectura del origen solicitado. Aplica la misma regla a listados, detalles y respuestas de mutaciones que incluyan referencias de origen.
- Recorre tambien las cuotas y aplicaciones anidadas en los listados y detalles de CxC/CxP; una operacion no deja de ser dato de caja/banco por aparecer dentro de una cuenta por cobrar o pagar.
- Comprueba la redaccion tambien en respuestas de registro y reversion para roles con permiso de escritura pero sin permiso de lectura del origen.

## Estado de aprobacion y reversion de pagos

- `cuentas_por_pagar.aprobar_pagos` aparece en el catálogo y en el rol gerente, pero actualmente no hay estado pendiente ni endpoint de aprobación: `PagoController::store` registra el pago inmediatamente con `cuentas_por_pagar.registrar_pagos`. No describas la aprobación de pagos como funcional. Antes de implementarla, define si el MVP requiere separación entre registro y aprobación, autoaprobación, perfiles autorizados y efecto sobre el libro/saldo.
- `PagoController::revertir` requiere `cuentas_por_pagar.registrar_pagos` y además `caja.anular_movimientos` para caja o `bancos.registrar_movimientos` para banco. CxC utiliza `cuentas_por_cobrar.anular_cobros`. No cambies esta diferencia ni declares una política uniforme sin acordar si se necesita un permiso empresarial `cuentas_por_pagar.anular_pagos` y cómo se otorgará a roles existentes.

## Historial de conciliacion bancaria

- Conciliar y desconciliar deben agregar eventos inmutables. Ordena los eventos de cada linea por su identificador y deriva `conciliacion_actual` del ultimo evento; no guardes ni edites un estado paralelo.
- Las pruebas API deben cubrir conciliacion, desconciliacion y una conciliacion posterior para confirmar que el detalle presenta el evento vigente correcto.

- Cuando la API omita origen de caja/banco por permisos, la interfaz debe mostrar un texto neutro como `Restringido o no disponible`; no inferir ni revelar el tipo de origen.

## Controles recientes de tesoreria y portal SaaS

- Una clave de idempotencia de aplicaciones queda ligada al cobro o pago al que fue aplicada; reutilizarla para otra operacion financiera debe responder conflicto.
- Revertir un cobro genera un egreso y solo se permite si la caja o cuenta bancaria tiene saldo suficiente. Valida y registra dentro de la misma transaccion que bloquea la empresa y el origen.
- El portal de plataforma debe consultar el estado activo actual del operador en cada solicitud, incluso si el proceso conserva una instancia de autenticacion.
- En cobros y pagos, ofrece el filtro Caja solo con el permiso caja.ver y Banco solo con bancos.ver; el servidor conserva la autorizacion como barrera definitiva.

- El historial de auditorias de plataforma debe enviar los filtros de empresa, accion y rango de fechas validados por la API; los cambios de filtro o pagina deben descartar respuestas antiguas.

## Evidencia de concurrencia del ultimo administrador

- La prueba `backend/tests/Support/mariadb_concurrencia_ultimo_admin.php` se ejecuto con PHP 8.3.37 contra el esquema MariaDB aislado existente `camdix_erp_concurrency_test_20261207_102010`, despues de verificar MariaDB 10.4.32, InnoDB, las migraciones aplicadas y el respaldo SHA-256 documentado. Dos procesos/conexiones concurrentes intentaron retirar administradores: una operacion confirmo, una se revirtio y quedo una asignacion de administrador activa.
- Esa prueba conserva sus fixtures en el esquema aislado. No usar `camdix_erp`, no limpiar fixtures ni crear esquemas para repetirla. El detalle y la fecha de esta ejecucion se registran en `PROGRESO.md`.
## Matriz de concurrencia MariaDB/InnoDB verificada - 2026-12-09

- En el esquema aislado existente, con MariaDB 10.4.32 y conexiones independientes, pasaron los scripts de ultimo administrador, egresos de tesoreria, transferencia PEN/USD, aplicaciones CxC/CxP, conciliacion bancaria, salidas de inventario, aplicacion de nota de credito, emision y reversion de nota de credito. Las pruebas retuvieron fixtures y no ejecutaron limpieza ni migraciones.
- Resultado funcional: las operaciones en conflicto quedaron serializadas o rechazadas con rollback/409/422; los saldos, cuotas, stock, asignaciones y eventos permanecieron consistentes y sin duplicados. El detalle numerico esta en `PROGRESO.md`.
- Antes de repetirlas, verificar el esquema aislado existente, motores InnoDB, migraciones y respaldo; nunca ejecutar estos scripts en `camdix_erp`.
## E2E reales de onboarding y tesoreria - 2026-12-09

- `frontend/e2e/laravel-integration.spec.js` y `frontend/e2e/laravel-treasury-fx.spec.js` pasaron contra Laravel/PHP 8.3.37 y el esquema MariaDB aislado existente, con la UI servida por Vite. Los tests crean usuarios, empresas y operaciones con sufijos unicos y retienen fixtures. Ejecutar solo con el servidor Laravel apuntando a `camdix_erp_concurrency_test_*`; no usar la base de desarrollo.
- `frontend/e2e/laravel-platform-integration.spec.js` necesita variables de proceso para operador/empresa de prueba; si faltan, omitir esa integracion real y no leer ni imprimir `.env` para obtenerlas. Las pruebas simuladas del portal no sustituyen esa integracion.
## E2E real del portal de plataforma - 2026-12-09

- La integracion `frontend/e2e/laravel-platform-integration.spec.js` paso contra la API real en el esquema aislado existente. Se provisiono solo para la prueba un operador con contraseña aleatoria en memoria y se desactivo al terminar; nunca registrar el valor ni escribirlo en `.env`. La prueba suspendio una empresa fixture y guardo la auditoria esperada, que permanecen en el esquema aislado.
- Las tres integraciones E2E Laravel/MariaDB existentes (flujo comercial, transferencia FX y portal de plataforma) cuentan ahora con una ejecucion aprobada en esta jornada. Repetirlas solo con esquema aislado existente y fixtures de prueba; nunca contra `camdix_erp`.
## Anuncios accesibles de errores asincronos - 2026-12-09

- Los errores de carga/guardado que aparecen dentro de dialogos deben insertarse en una region `role="alert"` con `aria-live="assertive"` y `aria-atomic="true"`; esto incluye detalles, devoluciones, permisos de roles y membresias, no solo formularios genericos.
- La E2E `anuncia los errores al cargar permisos de un rol como alerta accesible` protege esta regresion. La automatizacion no sustituye la revision manual con lector de pantalla.
## Invalidacion segura de sesiones PAT

- Una respuesta HTTP 401 solo puede borrar la clave de sesion correspondiente al PAT enviado por esa solicitud, y solo si ese PAT sigue siendo el valor actual en `sessionStorage`.
- Si una solicitud antigua termina despues de que la persona inicio una sesion nueva, conserva el PAT nuevo y no emitas el evento de cierre de sesion para esa respuesta tardia.
- Aplica la misma regla independiente a la sesion empresarial y a la sesion del portal de plataforma; prueba ambas.
## Errores parciales en reportes

- El dashboard y reportes consultan secciones con permisos independientes. Un fallo en una consulta no debe descartar respuestas exitosas de otras secciones ni presentarse como un resultado vacio o cero.
- Identifica el fallo por seccion, conserva los datos que si respondieron, ofrece reintentar y mantén los controles de permisos al renderizar y exportar.
- Usa la moneda base de la empresa validada cuando el resumen no responda. Si no se conoce, muestra el importe base como no disponible (—); nunca lo etiquetes con PEN u otra moneda supuesta.
## Indicadores del dashboard

- El filtro y alcance de cada indicador deben coincidir con su etiqueta. Por ejemplo, "Catalogo activo" consulta explicitamente `activo=1`; agrega una prueba E2E que compruebe el parametro y que el valor mostrado corresponda a ese conjunto.
- Al cambiar la empresa activa, comprueba que los indicadores se vuelvan a consultar aunque los permisos sean iguales; no conservar cifras de la empresa anterior.
- Para el resumen de caja/bancos y CxC/CxP, prueba permisos distintos en dos empresas: la interfaz no debe renderizar saldos sin autorización aunque la respuesta simulada incluya ambos tipos, y no debe solicitar una cartera no autorizada.
- En la integración real, compara los saldos visibles por moneda y su equivalente en moneda base con `GET /api/tesoreria/saldos`, y los totales de cartera con `GET /api/reportes/antiguedad-saldos`. Ejecuta solo contra un esquema de prueba aislado existente; conserva sus registros.

## Accesibilidad de la interfaz

- Las areas autenticadas con navegacion propia deben incluir un enlace de teclado para saltar al contenido principal; el destino debe poder recibir foco. Cubre el recorrido con una E2E de teclado.
- `useAccessibleDialogs` administra el dialogo modal superior: mantiene el foco dentro del dialogo, hace inertes los elementos hermanos que quedan fuera de su ruta DOM y restaura el estado `inert` previo al cerrarlo o desmontar la aplicacion. Conserva esta restauracion al cambiar entre dialogos anidados y prueba el aislamiento/foco en los portales empresarial y SaaS. El contenido de fondo, incluida la seleccion global de empresa, no se usa mientras el dialogo modal esta abierto; cerrar/cancelar el formulario libera el contexto antes de navegar.
- Todas las tablas de datos, incluidas las listas operativas, los detalles financieros y el portal de plataforma, deben tener un nombre accesible propio, preferiblemente un `<caption class="sr-only">`, sin alterar el diseño. La prueba `frontend/test/tableAccessibleNames.test.js` evita omisiones en el JSX y Playwright debe comprobar nombres accesibles en los flujos principales con `getByRole('table', { name: ... })`.
- Los textos secundarios comunes del dashboard, navegación y pie deben mantener una relación de contraste de al menos 4.5:1 según WCAG AA. `frontend/test/contrastTokens.test.js` verifica los pares de paleta y Playwright recorre el texto visible del dashboard y navegación contra los fondos renderizados. Los iconos decorativos deben usar `aria-hidden="true"`; esta cobertura aún no audita todos los módulos, fondos con imagen/gradiente ni sustituye la revisión manual con lector de pantalla.
- Las acciones repetidas por fila deben identificar el registro en su nombre accesible (`aria-label` contextual, por ejemplo tipo y número de comprobante); conserva el texto visual breve y comprueba el nombre con Playwright.
- En la lista de usuarios, contextualiza administrar roles y activar/desactivar membresías con el nombre de la persona. Al retirar un rol, nombra tanto el rol como la persona. Las acciones genéricas de edición y eliminación también deben nombrar el registro concreto.
- En los saldos a favor y aplicaciones financieras, contextualiza los controles repetidos con el número de nota o documento y la cuota. Conserva el texto visual breve y valida el nombre accesible con Playwright.
- La automatizacion de foco, nombres accesibles y anuncios no sustituye una prueba manual con lector de pantalla ni permite afirmar conformidad WCAG integral.

- En listados financieros, da a cada botón de detalle el número del documento y un nombre accesible a la tabla, sin cambiar sus etiquetas visuales.

## Estado reciente de dependencias - 2026-12-10

- La auditoria en linea de `composer.lock` y `package-lock.json` aprobo el 2026-12-10: Composer no reporto avisos y NPM encontro cero vulnerabilidades. No instalo ni actualizo paquetes o lockfiles. Es un resultado fechado, no una garantia permanente; vuelve a ejecutar `./scripts/auditar-dependencias.ps1` antes de cada release. No apliques actualizaciones automaticas como respuesta a un aviso sin revisar compatibilidad y cambios.

## Formularios en pantallas pequenas

- Para dialogos y formularios de documentos, agrega cobertura Playwright a 375x812 cuando sea relevante: confirma que el dialogo cabe en el viewport, que sus acciones siguen accesibles y que el documento no genera desbordamiento horizontal.
- Los escaneos estaticos de etiquetas no sustituyen las pruebas funcionales, teclado ni la revision manual con lector de pantalla.
## Formularios de tesoreria en movil

- La cobertura Playwright a 375x812 debe incluir caja, cuenta bancaria, pagos, apertura de caja, transferencias y registro de extractos cuando se modifiquen esos flujos. Verifica ancho del contenedor, ausencia de desplazamiento horizontal de la pagina y acceso por desplazamiento a las acciones finales.
- Las pruebas de viewport no sustituyen revisar teclado, foco, contraste y lector de pantalla en un navegador real.
## Reportes en viewport movil

- Las tablas extensas de reportes deben conservar el desplazamiento horizontal dentro de su propio contenedor (`report-table-scroll`); no ensanchar la pagina completa. Mantener captions accesibles y verificar a 375px que los paneles permanezcan dentro del viewport.
## Reflow movil de modulos empresariales

- Comprueba a 375px las pantallas principales de usuarios, terceros, existencias y kardex: el contenido y los contenedores de tabla deben permanecer dentro del viewport y la pagina no debe adquirir overflow horizontal.
- Conserva un contenedor desplazable para las tablas que necesiten mas ancho, en vez de comprimir columnas financieras o operativas hasta volver ilegibles sus valores.
## Formularios de catalogo y documentos en movil

- Al modificar formularios de categorias, unidades, productos, almacenes, cotizaciones o facturas de proveedor, agrega comprobaciones Playwright a 375x812. El formulario y sus acciones deben quedar dentro del viewport y ser alcanzables con desplazamiento.
- Verifica que el ancho del documento no supere el viewport; las tablas extensas conservan desplazamiento en su contenedor.
## Listas comerciales y financieras en movil

- Verifica listas de compras, ventas, documentos financieros, facturas, cuentas y notas a 375px con registros visibles. Mantiene los filtros utilizables, el panel dentro del viewport y el scroll de tablas largas dentro de su contenedor, sin overflow horizontal en el documento.

## Pagos y movimientos manuales en movil

- La E2E a 375x812 debe comprobar que la lista de pagos mantiene sus filas dentro de un contenedor utilizable y que los dialogos de ingreso/egreso manual caben en pantalla, permiten alcanzar sus acciones y no ensanchan el documento.
- En pruebas de reflow, cierra los dialogos sin enviar operaciones; valida la presentacion sin crear movimientos ni modificar saldos.

## Administracion y configuracion en movil

- A 375x812, comprueba que el dialogo de permisos de rol y los formularios generales de configuracion caben en el viewport, que las acciones finales siguen accesibles y que la pagina no adquiere overflow horizontal.
- Las pruebas del catalogo de permisos deben seguir excluyendo `plataforma.*` del listado empresarial. Cierra los formularios sin guardar cuando el objetivo sea solo revisar el reflow.

- Las tablas de parámetros generales y series de documentos deben tener un nombre accesible; las acciones repetidas deben nombrar la clave del parámetro o el código de serie que modifican.

## Validacion de unidades SUNAT para UBL

- `unidades_medida.codigo_sunat` sigue siendo opcional y valida solo la forma alfanumerica de hasta tres caracteres; no presentar esto como pertenencia comprobada al Catalogo SUNAT 03.
- El Anexo E oficial de SUNAT de 2017 identifica el Catalogo 03 con UN/ECE Recommendation 20 Revision 4; la guia UBL 2.1 liga `unitCode` al Catalogo 03 y especifica formato `an..3`. El Anexo II de la R.S. 237-2023/SUNAT menciona Revision 13 para el Catalogo 03 usado en su estructura de importacion de existencias; no asumir que esa revision aplica tambien a CPE.
- La página oficial de guías CPE consultada el 2026-12-17 anuncia un XLSX de reglas actualizado al 17-12-2026, XSL 2.1 actualizado al 17-11-2026 y XSD 2.1 de 2022. Las descargas oficiales XLSX/XSL respondieron HTTP 403 en las herramientas web y en una consulta HTTP HEAD local; la versión aplicable del Catálogo 03 sigue sin verificarse.
- Antes de agregar una lista permitida, contrastar la revision con el XLS/XSL/XSD oficial de validacion CPE vigente. Mantener validacion de forma mientras esa correspondencia no este comprobada.
- Fuentes: [SUNAT, Anexo E de catalogos 2017](https://www.sunat.gob.pe/legislacion/superin/2017/anexoE-245-2017.pdf), [SUNAT, Anexo II de la R.S. 237-2023](https://www.sunat.gob.pe/legislacion/superin/2023/anexo-000237-2023.pdf), [SUNAT, guias y manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [guia oficial UBL 2.1](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf) y [UNECE, pagina de recomendaciones de listas](https://unece.org/trade/uncefact/cl-recommendations).
- No copiar catalogos parciales de terceros ni combinar revisiones Rec. 20. Registrar fuente, revision, fecha y hash del snapshot si se incorpora una lista. La preparacion actual no implica emision ni cumplimiento fiscal.

## Reportes financieros de CxP

- `GET /api/reportes/facturas-proveedor-confirmadas` resume solo facturas confirmadas que tienen una cuenta por pagar reconocida. El período se filtra por fecha de reconocimiento de la obligación; muestra por moneda importes del documento y su equivalente histórico en moneda base. Las órdenes de compra y recepciones no se cuentan como deuda.
- El JSON y la pagina de facturas de proveedor requieren reportes.ver, compras.facturas.ver y cuentas_por_pagar.ver. La exportacion CSV requiere reportes.exportar y ambos permisos de lectura del modulo; la API no exige reportes.ver adicionalmente para la descarga, mientras la UI mantiene oculta la pagina sin reportes.ver. La empresa usa empresa_actual y los joins aplican empresa_id; CSV neutraliza texto.

## Indicadores de cartera en el dashboard

- Los resúmenes de CxC y CxP del dashboard se consultan desde `GET /api/reportes/antiguedad-saldos`; solo se solicitan y muestran cuando el usuario tiene simultáneamente `reportes.ver` y el permiso de lectura de la cartera correspondiente.
- Mostrar importes separados por moneda y tramo (`no_vencido`, `1_30_dias`, `31_60_dias`, `61_90_dias`, `mas_90_dias`) tal como los devuelve la API. No sumar importes monetarios con `Number`/`float` en el frontend.
- Al cambiar la empresa activa, descartar respuestas tardías y retirar de la pantalla cifras del contexto anterior. Probar valores diferenciados por empresa y permisos en Playwright.
- El resumen mensual de documentos financieros de venta requiere a la vez `reportes.ver` y `ventas.documentos_financieros.ver`; consulta `GET /api/reportes/documentos-financieros-venta` con el primer día del mes y la fecha actual, sin enviar `empresa_id`.
- Presentar este indicador como volumen de documentos comerciales confirmados no fiscales, separado por moneda y según totales devueltos por la API. No etiquetarlo como ingreso fiscal ni como ventas despachadas, y no recalcular totales monetarios en JavaScript.
- Al cambiar de empresa, invalidar el resumen anterior como los demás indicadores. Cubrir el cambio A/B, la ausencia de cualquiera de los permisos requeridos y una respuesta atrasada de A que llega después de cambiar a B con Playwright.
- Si una corrida Playwright paralela falla durante la preparación de la sesión, repetir los casos afectados y la suite con `--workers=1` antes de atribuirlo a una regresión funcional; registrar ambos resultados y no afirmar una causa sin evidencia.

## Auditoria y actualizacion de dependencias

- Antes de liberar, ejecutar la auditoria de dependencias del repositorio y revisar los avisos contra las versiones bloqueadas.
- Actualizar solo dependencias afectadas y compatibles; evitar actualizaciones generales y conservar las restricciones de composer.json salvo necesidad demostrada.
- Despues de cambiar composer.lock, validar requisitos de plataforma, ejecutar PHPUnit, Pint y git diff --check, y volver a auditar.
- Registrar en PROGRESO.md la version anterior/nueva, el alcance y las plataformas no verificadas. Una suite SQLite no acredita comportamiento real de MariaDB.

## Limites de parametros en reportes

- Cada reporte empresarial obtiene el tenant solo desde empresa_actual validada; un identificador enviado por el cliente no cambia el contexto.
- Las exportaciones completas rechazan empresa_id y los parametros de paginacion que no aplican. Prueba el rechazo aunque el ID presentado pertenezca a otra empresa.

## Paginacion por periodo y cortes historicos

- Al cambiar el periodo de un reporte, restablece a pagina 1 los detalles que dependen del periodo (ventas financieras, facturas proveedor, servicios y compras). Los listados de inventario actual no dependen de esas fechas.
- Los reportes de antiguedad deben considerar las aplicaciones y reversiones por su fecha efectiva y mantienen el saldo historico correspondiente al corte. Cubre operaciones registradas despues del corte y reversiones posteriores con pruebas.

## Facturacion fiscal y fuentes SUNAT

- Los documentos financieros actuales son comerciales y no fiscales. El endpoint de preparacion electronica es de solo lectura y la emision fiscal debe permanecer deshabilitada hasta implementar y verificar el flujo integral.
- La consulta de RUC de terceros usa exclusivamente el servicio web oficial de SUNAT por HTTPS. Retorna razon social y estado informados; no inventa domicilio, correo, telefono ni condicion, no guarda el resultado y requiere confirmacion del usuario en el formulario. Conserva limites de tasa y respuestas controladas ante indisponibilidad.
- No consultar ni autocompletar DNI con scraping, padrones descargados o proveedores no autorizados. RENIEC requiere el acceso/convenio correspondiente y sus credenciales/configuracion; mientras no se habilite, permite completar el tercero manualmente y explica el requisito.
- La validacion estructural local UBL no transmite XML. SUNAT Beta es una ruta separada, opcional y de prueba: solo debe habilitarse en entornos `local`/`testing`, para empresas demo en allowlist y con un RUC ficticio dedicado; nunca persistir XML/CDR ni cambiar estados fiscales. No usar la URL de produccion, no reintentar automaticamente y no usar Beta como prueba de carga.
- Fuentes consultadas: [SUNAT, servicio web de consulta RUC](https://ww1.sunat.gob.pe/cl-ti-iaconsultaruc-ws/ServicioRucAdmColService.htm?wsdl), [SUNAT, servicios web disponibles y Beta](https://orientacion.sunat.gob.pe/01-servicios-web-disponibles), [RENIEC, requisitos de suministro de informacion](https://identidad.reniec.gob.pe/documents/d/guest/requisitos) y [RENIEC, solicitud de acceso](https://www.gob.pe/13543-solicitar-acceso-al-servicio-de-verificacion-de-identidad-de-personas-en-reniec).
- Antes de validar un codigo SUNAT o declarar compatibilidad CPE, verificar la version vigente del catalogo y de las reglas UBL desde fuentes oficiales accesibles, registrar la fecha y el artefacto revisado, y probarlo contra el esquema correspondiente. No asumir que un anexo historico enlazado desde una pagina vigente contiene el catalogo actual.
- Mientras no se pueda verificar el artefacto oficial vigente del Catalogo 03, `unidades_medida.codigo_sunat` permanece opcional y se valida solo por formato; no afirmar pertenencia al catalogo ni cumplimiento fiscal.

## Recarga del listado en el portal SaaS

- Despues de activar o suspender una empresa, invalida la clave de la lista y vuelve a cargarla por el efecto cancelable vigente; no escribas resultados desde una solicitud manual que pueda quedar atrasada frente a filtros o paginas nuevos.
- Mantener la paginacion deshabilitada mientras se carga la respuesta renovada. Cubre con Playwright una respuesta retenida para verificar el estado de carga y el bloqueo de navegacion.

## Sesiones API empresariales

- La administracion de sesiones personales usa exclusivamente los tokens relacionados al `User` autenticado; nunca busques PAT globalmente por ID ni incluyas tokens de `AdministradorPlataforma`.
- Exige un PAT persistente para listar o revocar sesiones; responde de forma controlada si Sanctum autentico una sesion transitoria.
- En las respuestas solo expone ID, nombre del dispositivo, fechas y si corresponde al token actual. Nunca expongas el hash del PAT, el token en claro ni sus capacidades.
- Al revocar un token individual, limita la consulta a la relacion `tokens()` del usuario y no permitas borrar la sesion autenticada por esa misma ruta. La revocacion masiva conserva el PAT actual y afecta solo tokens de ese usuario.
- Mantener pruebas de tokens propios, ajenos, expirados, token actual, sesion transitoria y aislamiento entre sesiones empresariales y de plataforma.
- El cambio de contrasena verifica la clave actual bajo bloqueo de la fila `users`, actualiza la clave y revoca los otros PAT en una sola transaccion; conserva exclusivamente el PAT actual. Exige clave nueva confirmada de al menos 12 caracteres, y cualquier fallo al revocar debe revertir tambien la clave.

## Limitacion del cambio de contrasena autenticada

- PUT /api/auth/password requiere PAT persistente y clave actual valida, y aplica un maximo de cinco intentos por minuto por cuenta autenticada. La clave usa un hash de morph class e identificador de cuenta; cambiar la IP no reinicia el limite. Si no hay usuario autenticado, el limitador usa IP como fallback.
- Mantener la ruta limitada ademas de la comprobacion de clave actual. En despliegues con varias instancias, usar un cache compartido para que la cuota no pueda evadirse enviando solicitudes a distintos servidores.
- La prueba debe confirmar que los errores de clave actual consumen cuota entre IPs, que el sexto intento recibe HTTP 429 y que no cambia la clave ni revoca PAT.
## Aislamiento de autenticacion en pruebas HTTP secuenciales

- Cuando una prueba Feature envía solicitudes Bearer para distintas cuentas dentro del mismo método, llama a app['auth']->forgetGuards() antes de cada solicitud con identidad nueva. El kernel de pruebas puede conservar el guard autenticado entre llamadas; sin reset, la prueba puede estar ejercitando la identidad anterior.
- Para límites de cambio de contraseña, cubrir que los intentos se comparten entre varios PAT de la misma cuenta, que una segunda cuenta mantiene una cuota separada y que cambiar la IP no reinicia el bucket.
## Exactitud monetaria en el frontend

- Representa importes y saldos financieros como cadenas decimales de la API. Si la UI necesita sumarlos, conviértelos a unidades enteras con BigInt; no uses Number, parseFloat ni aritmética binaria para importes monetarios.
- Conserva los valores como cadenas al construir solicitudes JSON. Mantén una prueba E2E con importes mayores a Number.MAX_SAFE_INTEGER y valida el texto mostrado y el payload enviado.
- Para formularios de cobros y pagos, conserva pruebas de varias aplicaciones para validar la suma exacta y bloquea localmente el envío si las aplicaciones exceden el importe total de la operación; el servidor sigue siendo la autoridad final.

## Impresión de documentos comerciales

- La impresión del documento financiero de venta debe identificarlo claramente como comercial no fiscal y declarar que no sustituye factura, boleta ni comprobante electrónico.
- La impresión del detalle de una factura de proveedor representa un registro interno del comprobante recibido; nunca debe presentarse como documento emitido por CAMDIX ERP.
- Al imprimir fichas modales, mostrar solamente el documento, ocultar controles y acciones, permitir que las tablas ocupen el ancho de página y probar el modo de impresión con Playwright.
- No incluir el panel informativo de preparación electrónica en la impresión comercial.
### Impresión de documentos operativos

- Las cotizaciones impresas deben indicar que son comerciales, no fiscales, y que no reconocen una cuenta por cobrar.
- Las notas internas de venta deben permanecer identificadas como no fiscales y aclarar que no crean deuda ni movimientos de inventario.
- Las órdenes de compra impresas son documentos internos; no son facturas de proveedor ni reconocen cuentas por pagar.
- Los pedidos de venta no son comprobantes fiscales ni generan CxC antes de confirmar el documento financiero.
- Oculta los paneles de devoluciones y demás acciones operativas en la impresión de fichas de compras y ventas.
### Impresión del libro de movimientos de tesorería

- El libro de tesorería permite imprimir únicamente la página de resultados cargada; el impreso identifica página, cantidad de filas, total de resultados y filtros aplicados.
- Explica que la impresión es parcial y que la exportación CSV contiene el rango completo filtrado. No presentes una página paginada como si fuera el libro completo.
- En impresión, oculta formularios, navegación, paginación y acciones de reversión; conserva los datos del movimiento y su descripción.

### Impresión del arqueo e historial de caja

- La ficha paginada de sesiones de caja puede imprimirse únicamente para la página cargada e identifica el conteo, total y filtros aplicados.
- Conserva los importes de apertura, esperado, declarado y diferencia devueltos por la API; no recalcules el arqueo en React.
- Oculta al imprimir controles, paginación y acciones para cerrar sesiones. No presentes una sola página como el historial completo.

### Exportación del kardex

- `GET /api/inventario/kardex/exportar` exporta el historial completo del par almacén/producto de la empresa activa; no acepta `empresa_id` ni parámetros de paginación.
- Exige simultáneamente `inventario.ver` y `reportes.exportar`; resuelve el almacén y producto mediante la empresa validada y no filtra el tenant desde el cliente.
- Mantén la consulta transmitida en orden cronológico de movimiento, conserva decimales de la base y pasa todos los campos de texto por `CsvSeguro::texto`.
- En React, descarga con `apiBlob`. La impresión es solo de la página actualmente visible y debe señalar ese alcance; el CSV contiene todo el historial del filtro.
- Si falla la carga inicial o la búsqueda de almacenes/productos del filtro Kardex, anuncia el error y ofrece reintentar ambas consultas. No habilites la búsqueda con una sola lista cargada ni envíes `empresa_id`; las consultas usan el token y el contexto empresarial validado.
- Mantén una E2E que simule el fallo de una lista, compruebe que ambos selectores sigan bloqueados y valide que el reintento recupere almacenes y productos con el Bearer token vigente.

### Edición de afectaciones tributarias

- `PUT /configuracion/afectaciones-tributarias` reemplaza la configuración JSON completa. No muestres ni habilites el formulario editable hasta que el `GET` haya cargado correctamente para el token actual; un fallo inicial debe mostrar el error y un reintento accesible.
- Al cambiar de token o empresa, descarta la carga anterior y mantén bloqueadas las escrituras hasta recibir el catálogo del contexto actual. Una E2E debe demostrar que el fallo inicial no permite un `PUT` y que el reintento recupera los datos antes de habilitar la edición.

### Perfil de empresa

- No muestres el formulario de perfil ni permitas guardar hasta que `GET /empresa` haya cargado los datos de la empresa activa. Si falla la carga, ofrece un reintento accesible y conserva cerrada la edición hasta recuperar el perfil.
- Mantén una E2E que compruebe que un fallo inicial no expone el botón de guardado y que el reintento carga el perfil de la empresa asociada al token actual.

### Series de documentos

- Antes de crear, activar, desactivar o cambiar la serie predeterminada, exige haber consultado las series de la empresa activa para el token actual. Crear una serie puede cambiar la predeterminada existente dentro de una transacción; si falla la consulta, bloquea todas esas escrituras y ofrece reintento.
- Al cambiar token/empresa, descarta las series previas. Mantén una E2E que pruebe que un fallo inicial no ofrece acciones de escritura y que, tras el reintento, carga la lista antes de habilitarlas.

### Estados de carga del portal SaaS

- Las tablas del portal exponen `aria-busy` durante consultas pendientes.
- El mensaje de carga usa `role="status"` y `aria-live="polite"` para anunciar cambios sin interrumpir a lectores de pantalla.
- Las pruebas E2E con solicitudes demoradas comprueban el anuncio accesible, `aria-busy=true` durante la espera y `aria-busy=false` al completar.
### Detalle y exportacion de sesiones de caja

- El detalle de movimientos de una sesion consulta exclusivamente `empresa_actual->movimientosTesoreria()` filtrado por la sesion que pertenece a `empresa_actual->sesionesCaja()`.
- La respuesta paginada no debe exponer `empresa_id`, ni IDs de cobros/pagos u otras relaciones de cartera. Exige `caja.ver`.
- El CSV exporta el historial completo de una sesion, requiere `caja.ver` y `reportes.exportar`, no acepta ambito ni paginacion del cliente y neutraliza campos textuales con `CsvSeguro::texto`.
### Libro de movimientos de sesion de caja

- El detalle se consulta desde la relacion de la empresa validada y se limita a la caja y sesion seleccionadas. La exportacion CSV es de solo lectura, requiere los permisos correspondientes y neutraliza formulas.
- El libro se ordena por el identificador inmutable de registro: las fechas de operacion pueden ser retroactivas y no determinan el orden de contabilizacion.

- En el detalle de arqueo móvil, conserva el diálogo dentro del viewport y deja la tabla ancha desplazable dentro de su contenedor; no permitas desbordamiento horizontal de la página.

- El detalle de una sesion de caja puede imprimirse solo para la pagina de movimientos cargada. Rotula el alcance y conserva los snapshots del arqueo; presenta el CSV autorizado como salida completa de la sesion.


## Aging report print behavior

- The aging report print action must identify the portfolio type, cutoff date, visible row count, result total, and page number.
- Print only the rows currently loaded. State clearly that currency totals cover the complete filtered portfolio, while the printed detail covers the visible page.
- Keep CSV export complete and independent of pagination. Hide filters, pagination, and screen actions while printing.

## Composer runtime on Windows

- Run Artisan and Composer with `D:\tools\php83\php.exe` (PHP 8.3.37). A Composer `.bat` can invoke a different `php.exe` even when `D:\tools\php83` is first in `PATH`.
- Resolve `composer.phar` from the directory of `Get-Command composer` and invoke it as `& $php83 $composerPhar ...`; verify its version output reports the official PHP executable before installing or validating dependencies.
- Use `composer validate --strict --no-check-publish` and `composer check-platform-reqs --lock` before `composer install`. Do not use `composer update` unless a dependency change is explicitly part of the task.


## Revalidacion del Catalogo SUNAT 03 - 2026-12-11

- La guia oficial UBL 2.1 publicada por SUNAT describe `unitCode` como Catálogo 03, formato `an..3` y referencia UN/ECE Recommendation 20; la tabla del documento enumera 20 códigos. No interpretar esa tabla historica como lista exhaustiva vigente sin contrastarla con el validador actual.
- La guia tambien especifica Revision 4 para un uso de `@unitCode` en peso bruto, mientras UNECE publica revisiones posteriores de Recommendation 20. No sustituir automaticamente la revision expresada por el perfil SUNAT con la mas reciente de UNECE.
- La pagina CPE anuncia reglas actualizadas al 25-11-2026 y XSL 2.1 al 17-11-2026, pero sus XLSX/ZIP no fueron accesibles desde este entorno. Mantener `codigo_sunat` opcional y con validacion de formato solamente; no habilitar emision fiscal.
- Fuentes: [SUNAT, guias y manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [SUNAT, guia UBL 2.1 de factura](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf), [UNECE, lista de recomendaciones](https://unece.org/trade/uncefact/cl-recommendations) y [UNECE, Recommendation 20 Revision 4](https://unece.org/sites/default/files/2023-10/rec20_rev4E_2006.pdf).

### Contraste visual automatizado

- Mantén contraste de al menos 4.5:1 para texto normal y 3:1 para texto grande. `frontend/test/contrastTokens.test.js` comprueba pares de colores definidos y `frontend/e2e/auth-company-dashboard.spec.js` mide texto visible renderizado en dashboard/navegación, listas y formularios representativos de terceros, productos y cajas, además de reportes.
- El escáner E2E omite texto oculto, controles deshabilitados y elementos sobre imágenes de fondo. Su cobertura no representa todos los módulos, temas, estados o diálogos, no certifica WCAG y no reemplaza una revisión manual con teclado y lector de pantalla.
- La prueba de listas adicionales recorre usuarios, roles, categorías, unidades, listas de precios, almacenes, existencias, compras, ventas, cotizaciones, facturas de proveedor, CxC/CxP, cuentas bancarias y medios de pago. Usa API simulada y no envía escrituras.
- El escaneo de formularios también abre y cierra, sin guardar, formularios de usuarios, roles, categorías, unidades, listas de precios, almacenes, compras, ventas, cotizaciones, cuentas bancarias y medios de pago. Conserva contraste de texto auxiliar, instrucciones y acciones repetidas; añade sus selectores al test unitario cuando se corrija una paleta.
- Para cambios de tesorería, mantén un escaneo de contraste dentro de los formularios de cobro/pago, apertura de caja, transferencia y extracto bancario; estas vistas combinan `tesoreria.css` y `conciliacion-bancaria.css`. La prueba unitaria `contrastTokens.test.js` lee esas hojas además de `styles.css`.

## Reporte de programacion de vencimientos

- `GET /api/reportes/vencimientos` requiere `reportes.ver` y el permiso de lectura de la cartera elegida (`cuentas_por_cobrar.ver` o `cuentas_por_pagar.ver`). CSV requiere `reportes.exportar` y el permiso de lectura de esa cartera, sin exigir `reportes.ver`; la exportacion no debe disparar una consulta JSON. Ambas rutas deben permanecer dentro del grupo `auth:sanctum` y `empresa.contexto`.
- Resuelve la empresa exclusivamente desde `empresa_actual`; rechaza `empresa_id` del cliente. El tipo solo puede ser `cobrar` o `pagar`, el periodo inclusivo cuenta ambos extremos y se limita a 366 días calendario; `fecha_corte` determina qué cuentas, aplicaciones, créditos y reversiones estaban vigentes al corte.
- Agrupa saldos por moneda y fecha de vencimiento sin conversion ni suma entre monedas. La respuesta JSON pagina filas; CSV exporta todo el rango, no acepta paginacion y neutraliza texto con `CsvSeguro`.
- La vista vive junto al reporte de antiguedad de saldos; la impresion representa solo la pagina cargada y el CSV representa el rango completo.
- La E2E optativa `frontend/e2e/laravel-integration.spec.js` verifica el reporte JSON/CSV en MariaDB aislado antes del pago CxP y antes/despues del cobro CxC. Ejecutarla solo con el esquema `camdix_erp_concurrency_test_*` existente y verificado; conserva sus fixtures y nunca la ejecutes contra `camdix_erp`.

## Cobros y pagos desde la programación de vencimientos

- Mostrar las acciones contextuales solo si el usuario tiene el permiso de registro de la cartera y permiso de registro de al menos un origen permitido (caja o banco). No usar `empresa_usuario.rol`.
- La acción abre un borrador con tercero, cuenta y cuota de la fila recibida desde `empresa_actual`; no envía `empresa_id` ni registra operación automáticamente.
- Antes de precargar importes, volver a consultar `GET /api/cuentas-por-cobrar/{cuenta}` o `GET /api/cuentas-por-pagar/{cuenta}`. Validar que la cuenta, tercero, moneda y cuota coincidan y que aún exista saldo; si no, bloquear el envío y pedir actualizar el cronograma.
- El cobro/pago solo se registra tras la confirmación explícita del formulario; el backend vuelve a validar saldo, contexto, permisos y origen.
- Mantener el borrador ligado a la empresa activa y descartarlo al cambiar empresa o sesión. Añadir pruebas para CxC, CxP, permisos, ausencia de envío anticipado, descarte entre empresas y bloqueo de cuotas que queden saldadas o inconsistentes.

## Dashboard de vencimientos proximos

- El dashboard consulta los vencimientos de hoy y los 30 dias siguientes solo para las carteras cuyo lector tiene `reportes.ver` y el permiso especifico `cuentas_por_cobrar.ver` o `cuentas_por_pagar.ver`.
- Usa `fecha_corte` igual a hoy y `por_pagina=1`: los totales del API abarcan el periodo completo aunque el detalle no se necesite. Muestra cada cartera y moneda por separado; no sumes ni conviertas PEN/USD.
- Presenta estos importes como cuotas pendientes segun el cronograma, nunca como pagos o cobros confirmados. Los cambios de empresa, token o permisos no deben conservar resultados anteriores ni permitir que el cliente determine `empresa_id`.
- La prueba E2E de cambio de empresa verifica que se consulta solo la cartera autorizada. La integracion real Laravel/MariaDB verifica el resumen con ambos permisos en el esquema aislado.

## Resumen de facturas de proveedor confirmadas en dashboard

- La tarjeta `supplier-invoice-summary` representa facturas de proveedor confirmadas en el periodo del mes, es decir, el importe reconocido al confirmar documentos que originan CxP; no debe presentarse como saldo pendiente.
- Consultar `GET /api/reportes/facturas-proveedor-confirmadas` solo cuando el usuario tenga `reportes.ver`, `compras.facturas.ver` y `cuentas_por_pagar.ver`. Mostrar totales separados por moneda y no enviar `empresa_id`.
- Al cambiar empresa, token o permisos no conservar resultados anteriores. Las pruebas deben comprobar ausencia de solicitud y de datos cuando falte cualquiera de los permisos.
- La prueba integrada crea fixtures persistentes y solo puede correr contra un esquema MariaDB existente y verificado `camdix_erp_concurrency_test_*`; no ejecutarla contra `camdix_erp` ni limpiar sus fixtures.

## Contraste de tarjetas financieras del dashboard

- Mantener contraste minimo 4.5:1 en etiquetas, fechas, ayudas, importes secundarios y enlaces de las tarjetas de tesoreria, antiguedad, vencimientos, ventas confirmadas y facturas de proveedor.
- El E2E `el texto visible del dashboard y navegación cumple contraste AA en navegador` debe cargar y esperar las tarjetas financieras autorizadas antes de escanear el texto renderizado; no quitar datos ni debilitar el escaner para conseguir un resultado verde.
- `frontend/test/contrastTokens.test.js` debe cubrir las reglas CSS de textos secundarios y enlaces de estas tarjetas contra fondo blanco.

- Añade una prueba E2E que deje pendiente la consulta de facturas de la empresa A, cambie a B con iguales permisos, libere A y compruebe que los importes de A no reaparecen.

- La prueba E2E `la navegación empresarial conserva sus módulos y se puede recorrer en móvil` carga todos los resúmenes financieros antes de medir sus límites, anchos y overflow a 375 px; conserva el chequeo de desplazamiento horizontal de la página.

### Navegacion por teclado

- La prueba E2E `la navegación por teclado permite saltar al contenido y anuncia la página actual` debe comprobar foco visible en el enlace de salto y en un control alcanzado mediante Tab; revisar estilo y grosor del indicador. Esta automatización no sustituye la revisión manual con lector de pantalla.
- La E2E de navegación debe comprobar además que la región `aria-live="polite"` anuncia el nombre del módulo tras cambiar de pantalla; `aria-current` por sí solo no acredita el anuncio.

### Nombres accesibles de controles

- `frontend/e2e/accesibilidad.js` escanea controles visibles de inicio de sesión, selección de empresa, interfaz empresarial, sesiones y cambio de contraseña, formularios representativos y portal SaaS. En seguridad de cuenta también cubre validaciones y confirmaciones de revocación. Cada botón, enlace e input/select/textarea debe tener un nombre derivado de `aria-labelledby`, `aria-label`, etiqueta HTML, texto, valor de botón o `title`.
- El mismo archivo exporta `escanearContrasteVisible`, compartido por las E2E empresarial y de plataforma. Se aplica también a la lista/diálogos/formulario de sesiones API y contraseña; no excluyas esas vistas para obtener un resultado verde.
- `user-sessions.spec.js` verifica además foco inicial y restaurado, contención de `Shift+Tab`, cierre con `Escape` y que el fondo quede inerte mientras la confirmación está abierta.
- Mantener el escaneo conectado a los E2E de teclado, listas y formularios del frontend empresarial y a las vistas principales del portal. No excluir controles para lograr un resultado verde; las regiones `aria-hidden` e `inert` no forman parte del contexto interactivo disponible.
- El escaneo automatizado es una verificación estructural, no calcula toda la especificación Accessible Name ni reemplaza la comprobación manual con NVDA o lector equivalente.
### Carga diferida del frontend

- `frontend/src/main.jsx` debe seleccionar la aplicación empresarial o el portal SaaS por ruta mediante `React.lazy`; no importar estáticamente ambas aplicaciones desde el punto de entrada.
- `plataforma.css` debe quedar asociado al módulo lazy `PlataformaApp`. Mantener el fallback de carga con `role="status"` y `aria-live="polite"`.
- Las E2E deben confirmar que la ruta empresarial no solicita `PlataformaApp.jsx` y que `/plataforma` no solicita `App.jsx`. Revisar en el build que se mantengan chunks separados.
- `frontend/playwright.config.js` limita la corrida local a dos workers para reducir flakiness y sobrecarga del navegador en la suite amplia. Si una corrida falla bajo carga, reproduce el caso y revisa sus sincronizaciones antes de cambiar la lógica de producto; no declares verde una corrida parcial.

## Contraste del portal SaaS

- Mantener una E2E de contraste WCAG AA para el texto visible en las vistas principales de empresas, sesiones y auditoria de `PlataformaApp`. Usar contenido de tabla realista para medir tambien los subtextos, avatares y estados.
- Corregir los colores que incumplan 4.5:1 para texto normal y 3:1 para texto grande; no debilitar ni excluir controles visibles del escaner para conseguir una prueba verde.
## Reporte de notas de crédito comerciales

- `GET /api/reportes/notas-credito-venta` y su exportación CSV consultan notas de crédito comerciales no fiscales en el contexto empresarial. Requieren simultáneamente `reportes.ver`, `ventas.devoluciones.ver` y `cuentas_por_cobrar.ver`; exportar requiere `reportes.exportar` además de los dos permisos de módulo. Los importes se agrupan por moneda y separan emisión vigente de emisión revertida. No representan ingreso neto, saldo disponible, resultado contable ni emisión fiscal. La consulta debe conservar el aislamiento por `empresa_actual`, rechazar `empresa_id` del cliente y neutralizar fórmulas en CSV.

## Reporte actual de anticipos y saldos a favor

- En la UI, aplicar anticipos abriendo el detalle existente del cobro/pago solo con permisos de lectura y escritura de la cartera correspondiente. No ofrecer reversión desde este acceso directo, ocultar también el medio de pago cuando se haya ocultado caja/banco y bloquear el cierre del detalle mientras se envía una aplicación. Anunciar el éxito dentro del diálogo con una región `role="status"`, no solo en el fondo inerte. No enviar `empresa_id`; dejar que la API revalide empresa, tercero, moneda y saldo. Probar permisos de solo lectura, cuerpo sin contexto del cliente, cambio de empresa y aislamiento del origen.
- `GET /api/reportes/saldos-favor` y su exportación CSV muestran una fotografía actual, sin fecha histórica de corte, de anticipos de clientes/proveedores y crédito comercial disponible de notas de crédito. No presentar estos importes como saldos históricos, ventas netas ni resultado contable.
- Las cifras se agrupan por fuente y moneda, sin convertir ni sumar monedas distintas. El cliente no determina `empresa_id`; el servicio usa `empresa_actual` y neutraliza fórmulas en CSV.
- La consulta JSON requiere `reportes.ver` y acceso de lectura a por lo menos una cartera. El CSV requiere `reportes.exportar` y acceso a la cartera correspondiente, incluso cuando falte `reportes.ver`; no entrega filas de carteras sin permiso. CxC habilita anticipos de clientes y crédito disponible de notas; CxP habilita anticipos de proveedores.
- El saldo disponible de cobros/pagos resta aplicaciones no revertidas; el crédito de nota resta aplicaciones y excluye notas revertidas. Aplicaciones y reversiones futuras deben conservar esa semántica y pruebas por moneda, empresa y permiso.
- En el reporte, ofrecer `Aplicar a cuenta` para filas `nota_credito_venta` solo con `cuentas_por_cobrar.ver` y `cuentas_por_cobrar.registrar_ajustes`; reutilizar `AplicarSaldoNotaCredito` y limitar las cuotas al mismo cliente y moneda. Para anticipos, usar la acción separada que abre el detalle existente del cobro/pago y sus aplicaciones; requiere los permisos de lectura y registro de la cartera correspondiente. Tras aplicar, actualizar el reporte y anunciar el resultado con una región `role="status"` dentro del diálogo activo.
## Tarjeta de dashboard de anticipos y créditos disponibles

- La tarjeta `available-balances-summary` consume `GET /api/reportes/saldos-favor` solo cuando la empresa y el usuario tienen `reportes.ver` y lectura de CxC o CxP. El API sigue aplicando el permiso fino de cada cartera; el frontend no selecciona `empresa_id`.
- Mostrar `por_tipo_y_moneda` sin sumar monedas ni mezclar anticipos de clientes, anticipos a proveedores y crédito de notas. Etiquetar el resultado como corte actual, no como caja/banco, deuda pendiente ni estado contable.
- Enviar un tamaño de detalle mínimo en la consulta del dashboard; el resumen agregado del API cubre todos los saldos y no depende de la página de detalle. No enviar periodo ni fecha histórica.
- Al cambiar empresa, usuario o permisos, descartar respuestas tardías y no mostrar cifras anteriores. Un error debe mostrarse como no disponible con opción de reintento; no convertirlo en cero.

## Actividad operativa en el dashboard

- El panel de despachos y recepciones reutiliza `GET /api/reportes/resumen` para el mes calendario de `empresa_actual.zona_horaria`. Solo se consulta con `reportes.ver` y el permiso de lectura del módulo mostrado (`ventas.ver` o `compras.ver`); la API debe filtrar cada sección por sus permisos y por `empresa_actual`.
- Despachos y recepciones representan actividad física, no facturas, cobros, pagos ni obligaciones. Mostrar por separado la moneda original y describir los importes como valor de líneas despachadas o valor recibido según costos registrados; no sumarlos entre monedas ni presentarlos como ingresos o gastos financieros.
- Al cambiar empresa, usuario o permisos se deben descartar respuestas tardías. Los errores deben quedar como no disponibles con reintento, nunca como cero. No enviar `empresa_id` desde el cliente.

## Valorización actual de inventario en el dashboard

- El resumen `inventario_actual` de `GET /api/reportes/resumen` solo está disponible con `reportes.ver` e `inventario.ver`. Presentar el número de productos con stock y `valoracion_moneda_base` con el `moneda_base` devuelto por la API.
- Etiquetar la valorización como estimada a costo promedio y de corte actual; no presentarla como saldo contable, disponible en caja/banco ni como costo de ventas. No sumar `cantidad_unidades`, porque el catálogo puede mezclar unidades de medida distintas.
- El resumen debe permanecer aislado por `empresa_actual`; el frontend no envía `empresa_id`, descarta respuestas tardías al cambiar empresa/permisos y no representa datos faltantes como cero.

## Servicios atendidos en el dashboard

- El resumen mensual de servicios consume `GET /api/reportes/servicios` solo con `reportes.ver` y `ventas.ver`, con `desde` y `hasta` según el calendario de la empresa y un detalle mínimo (`pagina=1`, `por_pagina=1`). El API calcula el total de entregas y líneas dentro de `empresa_actual`.
- Mostrar únicamente conteos de entregas y líneas como cumplimiento operativo. La entrega de servicio no crea cuenta por cobrar; la obligación nace al confirmar el documento financiero comercial. No inferir importes desde cantidades atendidas.
- Mantener estado de carga, error con reintento y descarte de respuestas tardías al cambiar empresa, usuario o permiso. No enviar `empresa_id`.

## Productos despachados en el dashboard

- La vista previa `dashboard-top-products` reutiliza `GET /api/reportes/ventas` para el mes calendario de la empresa. Consultar y mostrarla únicamente con `reportes.ver` y `ventas.ver`; el API valida ambos permisos y resuelve la empresa desde `empresa_actual`.
- Mostrar como máximo cinco filas recibidas de `productos_mas_vendidos`, conservar filas separadas por moneda y presentar el importe como valor de líneas despachadas. No sumar divisas ni rotular el dato como ingreso, venta confirmada o utilidad; el origen es un reporte de actividad operativa.
- Enviar solamente `desde` y `hasta`, sin `empresa_id`. Ante cambio de empresa, usuario o permisos, descartar respuestas tardías y no mantener filas anteriores; un fallo debe verse como no disponible y ofrecer reintento.

## Búsqueda remota en formularios empresariales

- Para catálogos paginados que puedan superar el tamaño de una página, usar búsqueda remota y paginación del API en lugar de cargar un límite fijo de opciones en un elemento select nativo.
- Reutilizar frontend/src/SelectorRemoto.jsx cuando el campo corresponda a un catálogo soportado. Conservar filtros del endpoint, la opción seleccionada al buscar y cambiar de página, estados de carga/error/reintento y etiquetas accesibles.
- Enviar buscar, page y por_pagina según el contrato API; nunca enviar empresa_id. La empresa se resuelve exclusivamente mediante la sesión/token y el middleware del backend.
- Descartar respuestas de búsquedas anteriores y al desmontar o cambiar de contexto. Añadir una E2E con suficientes registros para demostrar búsqueda y selección más allá de la primera página, además del aislamiento de contexto.

## Totales de saldos de tesoreria en dashboard

- Consumir unicamente `GET /api/tesoreria/saldos` bajo el PAT y la empresa activa; nunca enviar `empresa_id`.
- Como defensa adicional, al resumir en React incluir cajas solo con `caja.ver` y cuentas bancarias solo con `bancos.ver`, aunque la respuesta simulada o futura devuelva ambas listas.
- Agrupar solo el campo `saldo` en unidades enteras con `BigInt`, manteniendo cada moneda separada. No sumar `saldo_moneda_base`, que contiene equivalentes de movimientos a tasas historicas.
- Mantener el detalle por origen y el enlace al libro. Etiquetar el alcance real: cajas corresponde a sesiones abiertas y bancos a cuentas registradas, incluso si una cuenta esta inactiva. No llamar al total liquidez consolidada ni saldo contable.
- Probar dos fuentes de la misma moneda, mas de una moneda, importes mayores al entero seguro de JavaScript, aislamiento al cambiar de empresa y filtrado por permisos.

## Preparación electrónica de ventas — Catálogo SUNAT 03

- `GET /api/documentos-financieros-venta/{documento}/preparacion-electronica` es una consulta de solo lectura del documento comercial no fiscal y su CxC existente. No emite XML, no contacta SUNAT ni un proveedor, no altera el documento y nunca crea una segunda obligación.
- La respuesta debe indicar explícitamente el bloqueo `catalogo_unidades_sunat_no_verificado`: el artefacto oficial vigente y su aplicabilidad a CPE siguen sin verificarse/versionarse. `codigo_sunat` continúa opcional y validado solo por formato; esta señal no equivale a validar códigos ni a cumplimiento fiscal.
- La interfaz debe mostrar este bloqueo y mantener la advertencia de que no se produjo emisión fiscal. No quitarlo hasta verificar y documentar el artefacto oficial vigente aplicable.
- Revisión del 2026-12-15: la página CPE de “Guías y Manuales” reporta el XSL 2.1 actualizado al 17-11-2026 y reglas de validación al 25-11-2026; la página oficial de orientación enlaza `https://contenido.app.sunat.gob.pe/insc/ComprobantesDePago%2BClectronicos/Detalle%2BCATALOGO%2B2%2C3%2C4%2B13.pdf`. El enlace no fue accesible desde la herramienta web y la solicitud HTTP directa desde este entorno falló. No guardar datos antiguos como vigentes ni retirar el bloqueo hasta verificar el archivo completo y su aplicabilidad a CPE.
## Cobertura de pagos CxP en moneda extranjera

- Mantener una prueba de pago CxP en USD contra una factura con tipo de cambio histórico distinto. Verificar la base de la factura, el importe equivalente del pago, la diferencia cambiaria realizada por aplicación y el saldo en antigüedad. Mantener PEN y USD separados; no usar `float`.
## Pagos CxP entre monedas

- Mantener cobertura de las dos rutas de diferencia cambiaria al pagar cuentas por pagar: USD contra factura USD con tasas históricas distintas y PEN contra factura USD. Cada aplicación conserva importe de operación, importe de cuenta, equivalentes en moneda base y diferencia realizada; nunca sumar monedas distintas.
## Reversiones FX de pagos CxP

- Para pagos de obligaciones en moneda extranjera, probar la reversión como un nuevo movimiento compensatorio con tasa de la fecha de reversión y diferencia cambiaria recalculada. La reversión debe ser idempotente, conservar intactos el pago/aplicaciones originales y reabrir el saldo de la deuda. No borrar ni editar el historial.

## Detalle de reversión en tesorería

- En la ficha de un cobro o pago revertido, mostrar la fecha y el motivo de la reversión, su tipo de cambio y la diferencia cambiaria en moneda base cuando la API entregue esos campos. Etiquetar expresamente ambas monedas del tipo de cambio; no sustituir los datos históricos de la operación original ni inferir una moneda base si la empresa no la informa.
- Mantener una E2E que contraste un pago USD y una reversión a tipo de cambio posterior, comprobando la diferencia de la reversión visible y la moneda base. La ficha es de consulta: no recalcular ni alterar importes financieros en el cliente.

## Formularios de cobro y pago

- Si falla la consulta de cuentas y vencimientos del tercero, no permitir enviar el cobro o pago hasta que el usuario reintente y la consulta responda correctamente. Esto evita que un fallo temporal convierta una operación que el usuario quería aplicar a deuda en un anticipo accidental.
- Con una consulta satisfactoria, el saldo sin aplicar sigue siendo válido como anticipo o saldo a favor según las reglas de tesorería. Mantener E2E para cobros y pagos que cubran error, bloqueo del envío y recuperación.

## Reversiones de movimientos de caja

- Una reversión que necesita sesiones de caja abiertas no se debe enviar hasta cargar y validar sesiones vigentes de las mismas cajas. Si la consulta falla, mostrar el error y permitir reintentar dentro del diálogo; no obligar a cerrar el formulario ni habilitar la escritura.
- Para una reversión de transferencia, validar una sesión nueva tanto en la caja de destino original como en la caja de origen original. Mantener E2E que prueben fallo de carga, bloqueo de la reversión y recuperación con nuevas consultas.

## Recepciones y despachos

- Antes de mostrar un formulario de recepción o despacho, cargar satisfactoriamente tanto el documento operativo como la lista de almacenes activos. Si cualquiera falla, no mostrar el formulario ni aceptar el envío; ofrecer reintentar ambas consultas dentro del mismo diálogo.
- No conservar datos parciales del primer intento. Tras recuperar las consultas, mantener las validaciones del backend para cantidades pendientes, empresa, almacén y existencias.
- Para cumplimiento de servicios, cargar satisfactoriamente tanto el pedido como su historial de entregas antes de mostrar cantidades o permitir registrar. Ante error, ofrecer reintento y descartar datos parciales o snapshots viejos; después de registrar, no reabrir el formulario previo mientras se actualiza el pedido.

## Facturas de proveedor y lecturas previas

- Para registrar o editar facturas de proveedor, completar la carga de órdenes recibidas/parcialmente recibidas y, al editar, la factura y su orden antes de habilitar el formulario. Ante cualquier fallo, invalidar órdenes y líneas anteriores, bloquear el envío y ofrecer reintentar las lecturas; al recuperar datos para una nueva factura, iniciar sin una orden previamente seleccionada.

## Documentos financieros de venta y datos previos

- Para confirmar un documento financiero de venta, cargar la lista completa de pedidos potencialmente facturables antes de mostrar el formulario. Ante una falla, descartar pedido y cantidades pendientes previas, bloquear la confirmación y ofrecer reintentar. Al seleccionar un pedido, limpiar primero sus datos y consultar de nuevo el pedido junto con los documentos financieros anteriores; la API conserva la validación final de cantidades e idempotencia.
- Si falla la consulta del pedido o de sus documentos financieros anteriores, mantener solo el ID seleccionado para reintentar; descartar el pedido y las cantidades, omitir la acción de confirmación y ofrecer volver a consultar ambas fuentes juntas. Al reintentar, retirar el error antes de cargar y no emitir CxC mientras alguna respuesta falle.

- Para facturas de proveedor, si falla la consulta del detalle de una orden seleccionada, conservar el ID como clave de recuperación, mantener las líneas vacías y ofrecer una acción de reintento explícita. No presentar cantidades anteriores ni enviar borradores con el detalle sin cargar.

## Libro y exportacion de movimientos de tesoreria

- El CSV del libro identifica `moneda_base` con `empresa_actual.codigo_moneda` y conserva los snapshots de tipo de cambio y equivalentes en ambas monedas para transferencias y reversiones.
- El detalle de transferencia solo se exporta si el usuario puede consultar ambos origenes involucrados. Si falta alguno de los permisos requeridos, deja vacias las columnas del detalle, incluso cuando el usuario puede ver el movimiento individual.
- La UI habilita la descarga solo cuando el periodo aplicado tiene desde y hasta válidos y cuenta como máximo 366 días calendario inclusivos, con la misma regla del API.
- Mantener importes y tasas en su escala decimal sin convertirlos a `float`; tratar diferencias cambiarias como datos operativos, no como asientos contables.

## Caja: importe esperado antes del cierre

- Para sesiones abiertas, la API expone `importe_esperado_cierre_actual`, calculado desde movimientos de la empresa obtenidos por la relación de `empresa_actual` y acumulados con `Brick\Math\BigDecimal`.
- La UI lo presenta como estimación vigente; puede cambiar mientras la caja siga abierta. Al cerrar, el servidor vuelve a calcular y persiste el importe final dentro de su transacción. No usar `float` ni confiar en el valor mostrado por el cliente.
## Caché Teams de Spatie en SaaS multiempresa

- `App\Support\PermisosPorEmpresaRegistrar` particiona la caché de permisos por el `empresa_id` que entrega el contexto Teams validado; incluye roles globales y roles del equipo activo. Al cambiar de equipo vacía la colección en memoria antes de cualquier `can()`.
- Las modificaciones de roles/permisos rotan una generación global de caché para invalidar entradas de todos los equipos; las claves anteriores vencen por TTL.
- No reemplazar este registrar por el predeterminado sin medir antes el costo multiempresa: Spatie precarga las relaciones de permisos con roles de todos los equipos, lo cual crece con las asignaciones del SaaS. Mantener pruebas de `can()` y cambio A/B, más una E2E a límite de memoria realista.
## Idempotencia de reversiones financieras y de tesoreria

- Dentro de la transaccion y despues de bloquear la empresa, busca la clave de idempotencia en la tabla de reversion correspondiente antes de insertar movimientos compensatorios.
- Repetir la misma clave, origen y hash devuelve la reversion previa. Una clave usada por otro origen o una solicitud distinta devuelve HTTP 409; no dejar que una restriccion unica se convierta en error SQL sin controlar.
- Si el origen ya tiene una reversion con otra clave, rechazar la solicitud con HTTP 409. Mantener la proteccion de unicidad por empresa existente y ejecutar toda comprobacion y escritura en la misma transaccion.
## Limites de periodos y permisos de navegacion

- Las consultas/exportaciones de reportes y vencimientos deben rechazar en la UI rangos inclusivos mayores de 366 dias, en concordancia con la API. Aplica la misma validacion antes de enviar consultas y antes de exportar; calcula fechas de calendario, no duraciones afectadas por la zona horaria del navegador.
- El catalogo de medios de pago se puede consultar con `caja.ver` o `bancos.ver`, como autoriza la API. Conserva esa equivalencia en la visibilidad del modulo sin conceder permisos de escritura.

## Sucursales

- El CRUD empresarial usa `empresa_actual` y los permisos `sucursales.ver`, `sucursales.crear`, `sucursales.editar` y `sucursales.eliminar`; la autorizacion debe existir tanto en el API como en la visibilidad de React.
- El catalogo inicial concede consulta a `supervisor` y `consulta`, administracion de lectura/creacion/edicion a `gerente`, y todo el modulo al `administrador`; eliminar queda reservado al administrador por defecto. Los permisos siguen siendo delegables conforme a `AutorizacionRolesService`.
- Las sucursales se consultan mediante la relacion de la empresa activa. El cliente no envia `empresa_id`; borrar aplica soft delete y `es_principal` se mantiene dentro de la empresa bloqueada.
- Para una empresa existente, `camdix:aprovisionar-roles-iniciales {empresa_id}` agrega permisos faltantes al catalogo y al rol administrador solo si ya hay un administrador valido. No actualiza roles de gerente/supervisor existentes; un administrador debe concederles los nuevos permisos desde la gestion normal de roles.

## Estado de conectividad de la API en React

- El indicador de conectividad consulta el endpoint autenticado existente `/api/auth/me`; no declara disponibilidad porque la aplicación esté cargada ni agrega un endpoint de salud público.
- Durante una sesión, vuelve a comprobar la API periódicamente y al recuperar visibilidad de la pestaña. Los errores de autenticación siguen el flujo de sesión existente; otros errores muestran la API como no disponible y permiten reintentar.
- Las comprobaciones deben descartar respuestas tardías de una sesión anterior y limpiar temporizadores y listeners al desmontar o cambiar el token. El indicador informa el resultado de esa lectura autenticada, no garantiza que todos los módulos o dependencias estén sanos.

## Snapshots de documentos comerciales y preparación CPE

- Al confirmar un documento financiero de venta, guardar snapshots del emisor y receptor en esa misma operación; preparar el reporte solo desde esos valores históricos, nunca desde fichas actuales que pudieron cambiar.
- El código de unidad SUNAT se fotografía en la cotización/pedido y se propaga a las líneas del documento financiero. Facturas de proveedor conservan el snapshot de identidad del proveedor al confirmarse.
- Las columnas nuevas son nullable para conservar registros históricos. No rellenar snapshots antiguos desde datos actuales; informar la brecha y bloquear cualquier preparación que dependa del dato ausente.
- Verificación documental del 2026-12-16: la página oficial de anexos enumera el Catálogo de códigos y UBL 2.1. El PDF SUNAT accesible `Anexo V 318-2017` identifica el Catálogo 03 con UN/ECE Recommendation 20 Revision 4, mientras UNECE publica la lista Rec. 20 Revision 17 (2021); la descarga actualmente enlazada del Anexo V no fue accesible. Esta diferencia deja sin confirmar cuál archivo/versionado acepta hoy el validador SUNAT. La página de guías presenta paquetes de reglas UBL 2.0/2.1 con últimas fechas visibles de 2018. Referencias: [anexos CPE](https://orientacion.sunat.gob.pe/10-anexos), [guías CPE](https://orientacion.sunat.gob.pe/11-guias-y-manuales), [Anexo V 318-2017](https://www.sunat.gob.pe/legislacion/superin/2017/anexosV-318-2017.pdf), [UNECE Rec. 20](https://unece.org/trade/documents/2021/06/uncefact-rec20-0), [normas CPE](https://cpe.sunat.gob.pe/informacion_general/normas_legales). La RS 000143-2026/SUNAT posterga la vigencia de la RS 000048-2026 a 2027-01-01 y las designaciones relacionadas a 2027-04-01; revisa su alcance antes de implementar documentos autorizados: [RS 000143-2026](https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf). No infieras pertenencia al Catálogo 03 a partir del formato de tres caracteres. Mantener deshabilitada la emisión fiscal hasta verificar el artefacto de catálogo aplicable, el mapeo tributario y el flujo completo.

## Reglas aprobadas para reembolsos y suscripciones SaaS

- Los reembolsos financieros pueden ser parciales o totales y deben vincularse al cobro o pago original. La suma de reembolsos confirmados no puede superar el dinero efectivamente recibido o pagado. Cada reembolso deja un movimiento de tesorería compensatorio, idempotente e inmutable, con moneda/tipo de cambio histórico y trazabilidad. Un reembolso financiero no repone ni retira existencias: las devoluciones de inventario siguen el flujo comercial separado.
- Los reembolsos sobre importes ya aplicados revierten aplicaciones de forma explícita, proporcional, inmutable y transaccional mediante `reversiones_aplicaciones_cobros` / `reversiones_aplicaciones_pagos`; el importe se aplica al disponible no aplicado y después a las aplicaciones más recientes, reabriendo sus cuotas sin sobrescribir historial. Mantén sincronizados CxC/CxP, saldos, reportes, moneda y tipo de cambio histórico. Reembolso financiero no equivale a devolución de mercadería ni a nota de crédito.
- El periodo de prueba inicial es de 15 días y debe ser configurable. Los planes iniciales son Básico, Profesional y Empresarial; precios y límites son configurables, con periodicidad mensual o anual. Activación y renovación son manuales desde el portal de plataforma, auditadas y sin pasarela de pago real.
- Una suscripción vencida conserva lectura, renovación y exportación de datos según permisos. El backend bloquea escritura empresarial, no solo la interfaz. No borrar información, revocar tokens ni ejecutar suspensiones irreversibles por vencimiento. No conceder automáticamente periodos de gracia no aprobados.
- Estado de reembolsos (2026-12-16): `POST /api/cobros/{cobro}/reembolsos` y `POST /api/pagos/{pago}/reembolsos` admiten reembolsos parciales/totales tanto del disponible como de importes aplicados. La solicitud bloquea el origen y la empresa, utiliza clave idempotente, crea movimiento compensatorio y reversión por aplicación; la suma reembolsada no excede el importe original. Reembolsos no afectan existencias. La migración `2026_12_16_130000_create_reversiones_aplicaciones_financieras_table.php` es aditiva y requiere aplicarse en cada base local autorizada antes de usar reembolsos de importes aplicados.
- La concurrencia de reembolsos se verifica con `tests/Support/mariadb_concurrencia_reembolsos.php --preflight` y `--run`, fijando `DB_CONNECTION=mariadb` y `DB_DATABASE` al esquema de prueba existente `camdix_erp_concurrency_test_*`. Requiere MariaDB 10.4 e InnoDB; conserva fixtures y nunca apuntes a `camdix_erp`.
- Las tres pruebas `laravel-integration.spec.js`, `laravel-treasury-fx.spec.js` y `laravel-platform-integration.spec.js` escriben fixtures persistentes. Usar un esquema MariaDB sintético aislado ya existente con prefijo `camdix_erp_concurrency_test_*`; nunca contra `camdix_erp` ni contra la empresa demostrativa principal. Solo ejecutar sobre `camdix_erp_demo_*` cuando la tarea lo autorice expresamente y el recorrido use una empresa E2E sintética separada; conservar todos los fixtures.
- El inicio integrado local es `.\iniciar-camdix.ps1 -CheckOnly` y luego `.\iniciar-camdix.ps1` desde la raíz. Verifica el destino y los puertos requeridos antes de iniciar; no migra ni cambia `.env`. React usa `http://127.0.0.1:5173` y Laravel/API `http://127.0.0.1:8000`. El iniciador mantiene también `php artisan schedule:work` activo para las tareas diarias; la tasa oficial del día se sincroniza cuando la fuente BCRPData está disponible y no se inventa ni sustituye por una tasa anterior. Mantén pruebas del preflight de puertos en `scripts/tests/` y ejecútalas desde la verificación de calidad.

## Suscripciones SaaS

- La migración aditiva `2026_12_16_120000_create_saas_subscription_tables.php` prepara `configuracion_saas`, `planes_suscripcion`, `suscripciones_empresa` y `auditorias_suscripcion`. En el entorno local `camdix_erp` y el esquema E2E aislado está aplicada; comprueba `migrate:status` en cualquier otro destino. El arranque no ejecuta migraciones.
- Las empresas nuevas reciben una prueba configurable (15 días iniciales) mediante `SuscripcionSaasService`. No se elimina ni reescribe el historial cuando vence; el estado se resuelve por fechas.
- `BloquearEscriturasPorSuscripcion` se aplica después de autenticación y `empresa.contexto` a las rutas empresariales. Permite consultas y bloquea escrituras si falta una suscripción vigente. El portal de plataforma, renovación, consulta y exportaciones autorizadas siguen fuera de ese bloqueo. El frontend oculta acciones en modo lectura; el backend es la barrera efectiva.
- Las empresas ya existentes no reciben periodos retroactivos. Si no tienen suscripción, quedan en solo lectura hasta una activación manual auditada desde `/plataforma`; no las aprovisiones ni repares automáticamente.
- Los planes Básico, Profesional y Empresarial tienen precios mensual/anual, moneda, límites y módulos configurables; la activación/renovación es manual, auditada e idempotente. No hay pasarela de pago. `VerificarLimitesSaas` aplica en backend límites de membresías activas, sucursales, almacenes, productos y documentos mensuales con bloqueos transaccionales antes de crear/activar capacidad; `VerificadorLimitesSuscripcionService` valida el estado, módulo y uso. Reducir un límite conserva los registros existentes y solo bloquea nuevas altas/documentos que excedan el snapshot vigente. No devuelvas errores con datos de otra empresa. Los límites sin configurar se serializan como `{}` y significan que no se fijó un tope.
- Los endpoints de planes, configuración global y suscripciones requieren PAT persistente de `AdministradorPlataforma`, no roles empresariales. No exponer funciones SaaS de plataforma mediante permisos tenant.
- Las pruebas MariaDB reales deben usar solo un esquema `camdix_erp_concurrency_test_*` aislado y fixtures ficticios. No ejecutar integraciones contra `camdix_erp`; no imprimir PAT, contraseñas ni configuración de `.env`.

## Cierre local verificado del MVP — 2026-12-16

- La base principal `camdix_erp`, la demo `camdix_erp_demo_20261216_d4388109` y el esquema dedicado `camdix_erp_concurrency_test_20261207_102010` tienen aplicadas las migraciones aditivas de reembolsos y reversión de aplicaciones; comprobar `migrate:status` al cambiar de destino. No ejecutar migraciones automáticamente al iniciar el servidor.
- La demo es un esquema MariaDB independiente. Tiene una empresa de muestra peruana, administrador, usuarios por rol y datos sintéticos comerciales/financieros. Las credenciales temporales se guardan cifradas con DPAPI bajo `%LOCALAPPDATA%\CAMDIX-ERP\demo`, fuera del repositorio. No imprimirlas salvo que el usuario las solicite de forma expresa y no copiarlas a documentación/Git.
- Desde PowerShell en la raíz: `.\iniciar-camdix.ps1 -CheckOnly -BaseDatos 'camdix_erp_demo_20261216_d4388109'` verifica el destino; `.\iniciar-camdix.ps1 -BaseDatos 'camdix_erp_demo_20261216_d4388109'` inicia React en `http://127.0.0.1:5173` y Laravel/API en `http://127.0.0.1:8000`. `/up` comprueba salud. Para mostrar credenciales solo en la consola local: `.\scripts\preparar-demo.ps1 -MostrarCredenciales`.
- Los E2E reales y ensayos de concurrencia conservan fixtures ficticios. El respaldo de la base de concurrencia antes de la migración quedó fuera del repositorio en `D:\CAMDIX-ERP\backups`; su restauración aislada fue verificada. No eliminar esquemas de restauración, incluido el nombre literal `$restoredatabase`, ni fixtures sin autorización.
- La concurrencia real de límites SaaS se puede repetir en el esquema dedicado con `D:\tools\php83\php.exe backend\tests\Support\mariadb_concurrencia_limites_saas.php --preflight` y luego `--run`. El guion crea fixtures sintéticos persistentes en el esquema `camdix_erp_concurrency_test_*`; no se ejecuta contra `camdix_erp` ni la demo y no limpia los datos de prueba.
- La serialización de `limites` vacíos debe conservar forma de objeto JSON `{}` para que la administración del plan permita editar planes sin topes configurados; el backend acepta `{}` como configuración sin límites.
- Cierre comprobado: backend, pruebas unitarias frontend, Playwright, lint, build, E2E reales y concurrencia InnoDB pasan según `PROGRESO.md`; incluye contención de altas SaaS y bloqueo de escritura con suscripción vencida. No es una aceptación manual del usuario ni preparación para producción. Lector de pantalla manual, comprobación oficial final de SUNAT y controles de despliegue productivo siguen pendientes; emisión fiscal real permanece deshabilitada.
- La candidata local `v0.1.0-rc.1` identifica el cierre técnico. No se hizo push; la aceptación manual, la verificación oficial de SUNAT y la preparación de producción siguen pendientes.

## Navegación modular del frontend — 2026-12-16

- `frontend/src/navegacion.js` es el registro único de las rutas hash y los grupos empresariales existentes. `NavegacionERP.jsx` renderiza Inicio, Comercial, Compras, Almacenes, Tesorería, Maestros y Administración; no agregues grupos para Contabilidad, Fabricación o gestiones fiscales que no tengan una pantalla funcional.
- La navegación empresarial se filtra mediante permisos efectivos y módulos del plan antes de mostrar enlaces, pestañas o breadcrumbs. Al fallar o estar pendiente la consulta de suscripción, la interfaz oculta capacidades empresariales hasta recuperar el estado; la API mantiene la autorización definitiva.
- El portal global solo se selecciona en `/plataforma` y sus subrutas. No amplíes la coincidencia a prefijos como `/plataforma-extra`.
- Los enlaces usan hashes anidados y `obtenerRutaERP`/`obtenerRutaPorPagina`; conserva el fallback de rutas desconocidas, el guard de página y la sincronización de `popstate`/`hashchange`.
- El menú móvil es un diálogo modal accesible. El fondo interactivo debe permanecer dentro de la rama del diálogo que aísla `useAccessibleDialogs`; verifica Escape, cierre fuera del panel, retorno de foco y foco visible.
- Los cambios de navegación deben actualizar `frontend/e2e/navegacion-erp.js` y conservar la cobertura funcional existente en Playwright. No elimines escenarios; adapta selectores al árbol agrupado.

## Facturas de proveedor consolidadas

- Se permite una factura consolidada cuando sus órdenes pertenecen a la empresa activa, al mismo proveedor y a la misma moneda de orden. La factura y la CxP mantienen una sola obligación/cronograma.
- Las líneas deben enlazarse a recepciones y detalles recibidos específicos; cada orden seleccionada debe contribuir al menos una línea. Las cantidades e importes se validan contra el saldo pendiente de cada recepción, y una misma recepción/detalle no se duplica en la factura.
- `facturas_proveedor.orden_compra_id` sigue siendo el vínculo principal requerido por el esquema existente. No es el catálogo completo de órdenes en facturas consolidadas: para identificar todos los orígenes se recorren `factura.detalles.recepcion.ordenCompra`. No hace falta migración.
- La UI ofrece órdenes adicionales solo si coinciden proveedor/moneda, envía los IDs junto con líneas trazables y presenta todas las órdenes en lista y detalle. El backend vuelve a validar empresa, proveedor, moneda, órdenes, recepciones y capacidad dentro de la transacción.

## Fabricación y fórmulas versionadas

- Las fórmulas viven por empresa y sus versiones/componentes son snapshots versionados. Una versión publicada es inmutable; una revisión se crea como borrador nuevo, y al publicar la última versión reemplaza el estado publicado anterior sin reescribir su contenido.
- El producto de salida y sus componentes deben ser productos inventariables activos de la misma empresa. El rendimiento usa la unidad del producto de salida, sin conversiones implícitas. Cantidades y rendimientos mantienen seis decimales; la merma planificada es un porcentaje explícito entre 0 y 100.
- El API de fórmulas usa `auth:sanctum`, `empresa.contexto` y los controles de escritura/límites SaaS en el orden registrado en `routes/api.php`. El frontend ubica fórmulas bajo Almacenes y filtra con `fabricacion.formulas.ver` / `fabricacion.formulas.gestionar`; el plan se vincula al módulo configurable `inventario` mientras no exista un flag de fabricación separado.
- No generar asientos ni obligaciones desde fórmulas. Antes de costear producción terminada, validar con especialista el WIP, capitalización de costos directos/indirectos, variaciones y mermas. No usar valores en `float`; conservar snapshots e integración transaccional con inventario cuando se implemente la orden de producción.

## Órdenes de producción y límites de valoración

- La planificación requiere una fórmula activa y su versión publicada vigente. La orden conserva snapshots de fórmula, resultado, unidad, componentes y requerimientos; se calcula con aritmética decimal exacta y hasta seis decimales.
- Las órdenes pertenecen a la empresa activa, no aceptan `empresa_id` del cliente, tienen código único por empresa y están limitadas por `documentos_mensuales` del plan. La consulta filtra siempre por `empresa_actual`; usa permisos `fabricacion.ordenes.ver` y `fabricacion.ordenes.planificar`.
- Planificar una orden solo guarda su snapshot y no reserva ni mueve inventario automaticamente. Las reservas explicitas de materiales se crean mediante POST /api/fabricacion/ordenes/{orden}/reservas y se liberan con POST /api/fabricacion/ordenes/{orden}/reservas/{reserva}/liberar; requieren los permisos de ordenes y reservas, empresa_actual validada y membresia activa. El servicio bloquea primero la fila de empresa y vuelve a comprobar requerimiento y saldo dentro de la transaccion. Una clave idempotente no duplica eventos. Las reservas reducen disponible, nunca el saldo fisico ni el kardex, y la cancelacion de una orden queda bloqueada mientras haya reservas activas. Para productos trazables la reserva es virtual contra disponibilidad FEFO/FIFO; no asigna fisicamente lotes/series ni sustituye los movimientos del consumo futuro.
- La validación de concurrencia de órdenes debe usar MariaDB/InnoDB con procesos y conexiones independientes; SQLite solo acredita las reglas de aplicación y el índice único, no la serialización.
- No inferir una política contable aprobada. `POLITICA_CONTABLE.md` contiene una propuesta configurable y vistas preliminares; por sí sola no autoriza reconocimiento, recepción valorizada, WIP persistido ni asientos. Mantener contabilización definitiva apagada hasta registrar aprobación profesional y mapeo PCGE verificado.
- La cancelación operativa de una orden se limita al estado `planificada`: no hay reserva, consumo ni movimiento que revertir en esa fase. Exige `fabricacion.ordenes.cancelar`, motivo, membresía activa y transacción que bloquee primero la empresa y después la orden. Registrar actor, fecha y motivo en `orden_produccion_cancelaciones`; conservar un único registro por orden y no sobrescribirlo en reintentos. No aceptar `empresa_id` del cliente. Una suscripción de solo lectura también bloquea esta modificación.
- La carrera de cancelación debe probarse con dos servidores/procesos HTTP y conexiones MariaDB independientes. `tests/Support/mariadb_bloquear_empresa_cancelacion.php` solo acepta MariaDB 10.4.32/InnoDB, PHP 8.3.37, `APP_ENV=local` y esquemas locales `camdix_erp_demo_*`, `camdix_erp_concurrency_test_*` o `camdix_restoreverify_*`; mantiene bloqueada la fila de empresa hasta observar dos esperas en `information_schema.INNODB_LOCK_WAITS`. La prueba no limpia filas ni migra; conserva las órdenes ficticias. Propaga `DB_DATABASE` al coordinador para que no use la base predeterminada.
- Para afectación IGV en CPE, las guías UBL oficiales consultadas usan el Catálogo 07 (`TaxExemptionReasonCode`); Catálogo 03 corresponde a unidades comerciales, no a afectación tributaria ([SUNAT: información y catálogos](https://orientacion.sunat.gob.pe/05-informacion-de-interes), [guía UBL factura](https://cpe.sunat.gob.pe/sites/default/files/inline-files/guia%2Bxml%2Bfactura%2Bversion%202-1%2B1%2B0%20%282%29_0%20%282%29.pdf), [anexo normativo SUNAT 2017](https://www.sunat.gob.pe/legislacion/superin/2017/anexoE-245-2017.pdf)). Las fuentes descargables/versionadas disponibles deben comprobarse contra la publicación oficial vigente antes de codificar validaciones fiscales. Mantener emisión real deshabilitada mientras falte esa verificación.
- La tasa empresarial configurada para ventas internas no equivale por sí sola al desglose de IGV/IPM de un CPE. No asumir el desglose fiscal aplicable por fecha; revisar normas y mapeo con asesoría tributaria antes de generar o enviar documentos fiscales.
- Revisión oficial del 2026-12-18: la página SUNAT de [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales) publica reglas de validación actualizadas al 17-12-2026 y XSL 2.1 al 17-11-2026. El XLSX AjustesValidacionesCPEv20261217.xlsx devolvió HTTP 403 en el entorno y el PDF oficial del Catálogo 03 no fue accesible por conexión directa; su membresía y reglas completas siguen sin verificarse. El anexo SUNAT 2026 confirma que Catálogo 07 es TaxExemptionReasonCode, distinto del Catálogo 03 de unidades. Mantener emisión fiscal deshabilitada hasta validar artefactos íntegros y mapeo tributario; nunca intercambiar ambos catálogos.


## Decisiones vigentes de inventario y fabricacion

- El control de lotes, series y vencimientos se configura por producto. Los productos serializados usan cantidades enteras y cada numero de serie es unico por empresa y producto.
- El saldo físico se controla por almacén, independientemente de la trazabilidad. En productos, la trazabilidad individual es opcional: sin lote ni serie significa que no se identifica cada unidad; si se activa, se elige lote o número de serie, nunca ambos. El vencimiento se captura por lote y requiere ese modo. La API debe rechazar configuraciones que combinen lote y serie.
- Las salidas eligen FEFO cuando el producto controla vencimientos y FIFO para lotes sin vencimiento. La seleccion fisica no cambia el promedio ponderado movil ni la politica de valorizacion vigente.
- Un lote vencido no puede salir por venta ni consumo productivo. Se permiten solo devoluciones, cuarentena y bajas autorizadas con trazabilidad. Si el producto controla lotes, el codigo es obligatorio; si controla vencimientos, tambien lo es su fecha.
- La seleccion manual de lote/serie requiere el permiso empresarial correspondiente, motivo y auditoria. No se inventan lotes ni series para saldos historicos: cualquier transicion requiere una operacion explicita, reconciliada y trazable.
- Los umbrales de alerta de vencimiento son configurables; los valores iniciales aprobados son 30, 60 y 90 dias. No permitir stock negativo. Las reservas reducen disponibilidad, nunca el stock fisico.
- Los niveles minimos/maximos por producto y almacen son alertas informativas sobre `existencias_almacen.cantidad` fisica; no cambian ni bloquean movimientos y las reservas afectan disponibilidad, no este saldo fisico. El API `GET /api/inventario/niveles` devuelve cantidades como cadenas decimales de seis posiciones en SQLite y MariaDB, y todas las filas se limitan a `empresa_actual`.
- Saldos generales, lotes, series y kardex deben cambiar dentro de la misma transaccion. Devoluciones y traslados conservan el vinculo con el movimiento original; las correcciones son movimientos compensatorios, no ediciones historicas.
- Las ordenes de fabricacion fotografian formulas/versiones publicadas y admiten consumos reales parciales contra reservas activas. Cada consumo debe utilizar `InventarioService`, mantener el costo promedio vigente, respetar FEFO/FIFO y registrar kardex, trazabilidad, idempotencia y snapshot de costo en una sola transaccion.
- El consumo no confirma producto terminado, no contabiliza trabajo en proceso (WIP) ni crea asientos. No cerrar ni valorar produccion terminada hasta recibir politica contable especializada sobre WIP, capitalizacion, costos directos/indirectos, variaciones y mermas.
- La produccion empleara formulas versionadas, cantidades reales, produccion parcial/completa y mermas autorizadas trazables. Ningun modulo puede inventar mermas, costos o ajustes contables para simular cierre.

## Mermas operativas de materiales de produccion

- Registrar una merma autorizada de material reservado por POST /api/fabricacion/ordenes/{orden}/reservas/{reserva}/mermas. Requiere fabricacion.ordenes.registrar_mermas, cantidad positiva con seis decimales como maximo, motivo y clave de idempotencia. El backend obtiene la empresa de empresa_actual; nunca aceptar empresa_id del cliente.
- La merma es distinta del consumo: conserva un registro inmutable con actor, motivo, movimiento de inventario y snapshots de costo; usa InventarioService y respeta FEFO/FIFO, saldo disponible, bloqueo empresarial y transaccion. Reduce el saldo activo reservado sin duplicar ni borrar el consumo o kardex.
- Administrador y gerente reciben el permiso en el catalogo base; no otorgarlo por nombre de rol personalizado ni a roles de plataforma. Los reportes y la UI deben conservar el motivo y distinguir merma de consumo, devolucion, baja y ajuste.
- Las migraciones 2026_12_19_110000_add_merma_a_reservas_materiales_produccion y 2026_12_19_111000_grant_fabricacion_mermas_permission son aditivas. Verifica el destino y respaldo restaurable antes de aplicarlas; en la etapa 2026-12-19 se aplicaron unicamente al esquema sintetico de concurrencia camdix_erp_concurrency_test_20261207_102010. No asumir que estan aplicadas a la base principal o demo.
- Las pruebas SQLite verifican reglas y rollback, no bloqueos concurrentes del motor. La carrera debe probarse con MariaDB/InnoDB y conexiones independientes, preservando fixtures sinteticos. No producir inventario terminado, WIP ni asientos ni inferir el tratamiento contable de la merma sin politica contable especializada.
- `GET /api/fabricacion/mermas` expone solo la trazabilidad operativa paginada dentro de `empresa_actual`, requiere `fabricacion.ordenes.ver` y acepta un periodo inclusivo de hasta 366 dias. No recibe `empresa_id` como ambito ni devuelve snapshots de costo; no presentar esta consulta como reporte contable.
- `GET /api/fabricacion/mermas/exportar` transmite todas las filas del mismo periodo filtrado, por bloques y sin depender de la pagina visible. Requiere `fabricacion.ordenes.ver` y `reportes.exportar`, toma el tenant de `empresa_actual`, rechaza `empresa_id`, neutraliza texto con `CsvSeguro` y excluye costos. Para errores de descarga, `apiBlob` debe anunciar `application/json, text/csv` para que auth/validacion mantengan respuestas JSON; el exito continua siendo `text/csv`.

## Auditoria de compras y costos operativos de fabricacion

- La anulacion de una orden de compra requiere motivo y persiste el actor autenticado, fecha y motivo en la misma transaccion. No aceptar actor ni empresa desde el cliente; no anular ordenes con recepciones. La migracion aditiva `2026_12_19_120000_add_auditoria_anulacion_to_ordenes_compra` se aplico a la demo sintetica `camdix_erp_demo_20261216_d4388109` despues de respaldo y restauracion verificados el 2026-12-19. En otros esquemas, comprobar estado y respaldo antes de aplicarla. Su `down()` debe negarse si ya existen anulaciones auditadas.
- `GET /api/fabricacion/ordenes/{orden}/costos-operativos` requiere `fabricacion.ordenes.ver` y `fabricacion.ordenes.costos.ver`, limita orden y snapshots a `empresa_actual` y devuelve como texto decimal los snapshots inmutables de consumos y mermas. El reporte es operativo: no es costo de producto terminado, WIP ni contabilidad.
- Administrador y gerente reciben `fabricacion.ordenes.costos.ver`. La migracion idempotente `2026_12_19_120000_grant_fabricacion_costos_operativos_permission` se aplico a la misma demo sintetica el 2026-12-19; no asumir que esta aplicada en otros esquemas. No crear permisos de plataforma ni usar `empresa_usuario.rol`.
- Mantener bloqueada la recepcion valorizada de producto terminado y los asientos de fabricacion hasta aprobar la propuesta de `POLITICA_CONTABLE.md`, WIP, costos indirectos, produccion parcial, variaciones y mermas. Las vistas previas son informativas, no escriben inventario ni contabilidad. No sustituir el bloqueo con costo cero, costo libre ingresado por cliente o asignaciones inventadas.
- En pruebas E2E reales con MariaDB, no inferir que una consulta terminó porque desaparecio momentaneamente un indicador de carga: contexto/permisos pueden iniciar otra carga al hidratarse. Esperar el estado semantico final o la respuesta esperada, con timeout acotado de hasta 30 segundos para UI/API respaldadas por MariaDB. La prueba integral de compras/ventas y tesoreria usa solo un esquema `camdix_erp_concurrency_test_*` existente y retiene sus fixtures.

## Bloqueos contables y vigencia CPE — 2026-12-19

- `POLITICA_CONTABLE.md` registra la propuesta parametrizable, el cálculo preliminar y los puntos pendientes de aprobación. `docs/POLITICA_CONTABLE_PENDIENTE.md` se conserva como lista histórica de preguntas. Ninguno es una política aprobada. No habilitar recepciones valorizadas, asientos o capitalizaciones antes de registrar fuente, responsable y aprobación.
- La evaluación CPE de solo lectura debe conservar `emision_fiscal_habilitada = false` mientras no se hayan integrado y contrastado los artefactos oficiales aplicables. Al 2026-12-19, la página oficial anuncia reglas CPE actualizadas al 17-12-2026 y cambios para 2027; la RS 000143-2026/SUNAT posterga la vigencia de la RS 000048-2026 al 2027-01-01 y designaciones relacionadas al 2027-04-01. La hoja de reglas, el XSL y el XSD enlazados no fueron descargables desde el entorno; no afirmar conformidad a partir de la página-resumen o de guías antiguas.
- Fuentes oficiales revisadas: [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [Cambios para 2027](https://cpe.sunat.gob.pe/cambios-para-2027), [RS 000143-2026/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf). Volver a verificar fechas y artefactos justo antes de implementar reglas o emisión.

## Formularios y modales del frontend — 2026-12-21

- Para nuevos diálogos empresariales, reutiliza `.modal-backdrop`, `.modal-card`, `.modal-head`, `.modal-form` y `.form-actions` junto con `src/modal-system.css`. Los formularios de datos se organizan en 3 columnas en escritorio y 4 en pantallas anchas; pasan a 2 en tablet y 1 en móvil. No fuerces columnas si el contenido requiere otra composición.
- Los diálogos de entrada o consulta complejos deben ocupar aproximadamente 80–95% del ancho disponible en escritorio. Para maximizar/restaurar añade `ModalMaximizeButton` a la cabecera; conserva título, cerrar, Guardar y Cancelar visibles durante el desplazamiento.
- Mantén una sola zona de desplazamiento vertical dentro del diálogo. Las tablas de documento pueden desplazarse horizontalmente cuando sea necesario; usa el ancho disponible para cantidades, precios e importes antes de introducir pestañas o desplazamiento interno.
- Agrupa solo campos relacionados y compacta controles; no agregues pestañas para formularios cortos. En móvil el diálogo usa la pantalla disponible, una sola columna y acciones utilizables con teclado.
- Mantén `aria-labelledby`, etiquetas enlazadas a controles, mensajes de error, foco visible, gestión de foco/escape existente y permisos de cada acción. No cambies validaciones, endpoints ni reglas de negocio como parte de ajustes visuales.
- Verifica el formulario común y los flujos especializados con Playwright, al menos a 1366×768, 1920×1080, 2560×1440 y 390×844. Informa por separado cualquier ruta o modalidad que no haya podido abrirse en navegador.

## Propuesta contable versionada — 2026-12-19

- La migracion aditiva `2026_12_19_130000_create_politicas_contables_table` registra versiones por empresa como borradores inmutables. No asumir que esta aplicada en MariaDB. `PUT /api/configuracion/politica-contable` crea una version nueva y no puede aprobarla ni activar asientos; el contexto solo proviene de `empresa_actual`.
- `POST /api/fabricacion/ordenes/{orden}/costos-preliminares` y `POST /api/compras/costos-importacion/previsualizar` solo calculan vistas preliminares sin mutar stock, kardex, facturas, obligaciones ni contabilidad. Las entradas manuales son supuestos, deben rotularse y no son evidencia contable.
- Mantener promedio ponderado móvil; proponer absorción, indirectos fijos por capacidad normal, variables por uso real, merma normal absorbida/anormal excluida y variaciones revisadas manualmente. No completar/cerrar una orden valorizada sin aprobación profesional.
- PCGE 2026 fue aprobado con vigencia obligatoria 2028-01-01 y opción de aplicación anticipada. La consulta oficial del MEF aún expone PCGE 2019; por eso no codificar cuentas ni importar códigos de terceros. `mapeo_cuentas_verificado=false` y los mapeos permanecen vacíos hasta obtener el catálogo íntegro oficial y aprobación.
- Cálculos usan decimal exacto. No tratan `empresas.codigo_moneda` como moneda funcional automáticamente. Para importaciones, excluir tributos recuperables; cualquier costo debe tener atribución directa demostrable y conservar moneda, fecha y tasa histórica. Los métodos de reparto valor/cantidad/peso/volumen son drivers configurables, no requisitos textuales de NIC 2.
- Las pruebas SQLite no acreditan concurrencia MariaDB. Cualquier activación contable futura necesita pruebas InnoDB para versionamiento, liquidación y doble contabilización.
- La interfaz React de la propuesta está en `frontend/src/PoliticaContablePage.jsx` y la ruta de Administración `administracion/politica-contable`. Mostrar con claridad su condición de borrador; los previews son entradas estimativas y no deben presentarse como importes reconocidos, WIP contable, inventario valorizado o asientos.
- La migración `2026_12_19_130000_create_politicas_contables_table` es nueva y aditiva. Verifica `migrate:status` por esquema: SQLite en memoria acredita los tests; no asumir que está aplicada en `camdix_erp`, la demo ni esquemas sintéticos. Nunca habilitar contabilización mediante `PUT`; una aprobación futura requiere flujo separado, segregación de funciones y política profesional aprobada.
- Verificación al 2026-12-21: la Resolución CNC 003-2026-EF/30 aprueba el set NIIF 2026 e incluye NIC 2/NIC 21, con vigencia según cada norma; la Resolución 002-2026-EF/30 establece aplicación obligatoria PCGE 2026 desde 2028-01-01 y permite adopción anticipada conforme a las políticas contables. El directorio PCGE consultado en MEF todavía enlaza PCGE modificado 2019; no inferir códigos ni mapeos. La migración de política se aplicó únicamente a la demo `camdix_erp_demo_20261216_d4388109`; sigue pendiente en `camdix_erp`. Los 29 PAT de la demo fueron revocados y `sessions` está vacía. El respaldo SQL no cifrado y el esquema restaurado siguen presentes porque la revisión automática rechazó su eliminación antes de ejecutarla; conservarlos aislados, no reutilizarlos ni intentar eludir el bloqueo. Antes de cualquier respaldo, revisar conteos de PAT, sesiones, credenciales y PII sin imprimir valores.
- Antes de crear cualquier respaldo, verificar de solo lectura el esquema y servidor exactos y clasificar filas de `personal_access_tokens`, `sessions`, credenciales/operadores de plataforma, usuarios y datos personales. No considerar ficticio un entorno solo por llamarse demo ni asumir que un hash PAT deja de ser sensible. Cualquier token, hash de autenticación, sesión, dato personal o clasificación dudosa bloquea el respaldo sin cifrar. No imprimir valores, emails, tokens, contraseñas ni claves durante el preflight.

## Resultados preliminares de produccion

- `GET/POST /api/fabricacion/ordenes/{orden}/resultados-preliminares` opera solo bajo `empresa_actual`; GET requiere `fabricacion.ordenes.ver` y POST `fabricacion.ordenes.registrar_resultados`. `POST .../{resultado}/revertir` requiere `fabricacion.ordenes.revertir_resultados`.
- Los avances son historiales inmutables con cantidad, fecha, actor, observacion e idempotencia. La reversion agrega su propio registro. La orden bloquea primero la empresa y despues la orden, y el acumulado vigente no puede superar el objetivo.
- Un resultado preliminar no es una recepcion de inventario: no cambia existencias, kardex, lotes, series, costo promedio, CxP, WIP ni asientos; tampoco cierra la orden. No llamar `InventarioService::registrarEntrada()` ni establecer costos inventados.
- Una orden que conserve cualquier resultado preliminar no puede cancelarse, aunque el resultado tenga una reversion. La recepcion valorizada, el estado completado y la liquidacion permanecen bloqueados hasta aprobacion contable profesional.
- La migracion aditiva `2026_12_21_120000_create_resultados_preliminares_produccion_tables.php` crea historial y reversiones con FKs compuestas por empresa. PHPUnit usa SQLite; hasta aplicar esta migracion en un esquema aislado autorizado, no afirmar concurrencia InnoDB real para esta funcionalidad.

## Seguimiento de importaciones

- Los expedientes de embarque son referencias operativas internas vinculadas a ordenes de compra de una sola empresa y un solo proveedor; las recepciones se asocian solo si corresponden a una orden enlazada.
- Usar `compras.importaciones.ver` para consulta y `compras.importaciones.gestionar` para crear eventos y asociaciones. El alcance SaaS se mantiene dentro de `compras`; la API autoriza cada operacion y deriva la empresa de `empresa_actual`.
- Tratar el estado como una proyeccion de eventos append-only. No editar ni borrar expediente/eventos para reescribir historial; conservar idempotencia y transacciones.
- El seguimiento no es una declaracion aduanera ni calcula costos capitalizados, inventario, cuentas por pagar, impuestos o asientos. No incorporar esos efectos sin sus reglas profesionales correspondientes.
- Integrar la vista en la navegacion de Compras, aplicar el estandar de modales compartidos y probar el contexto sin enviar `empresa_id`.

## Exportaciones operativas

- Los CSV empresariales deben reutilizar filtros validados y ámbito `empresa_actual`; el cliente nunca decide `empresa_id`.
- Proteger exportaciones con permisos de lectura del módulo y `reportes.exportar`; neutralizar todo texto proveniente de usuarios con `App\Support\CsvSeguro`.
- Exportar el conjunto filtrado completo en bloques, no solo la página visible. La UI debe conservar búsqueda/estado activos y respetar permisos y módulos del plan.
- El CSV de resultados preliminares de fabricación queda limitado a la orden consultada dentro de `empresa_actual`, requiere `fabricacion.ordenes.ver` y `reportes.exportar`, y excluye costos/WIP/asientos. La pantalla solo ofrece la descarga si se conceden ambos permisos y el plan habilita reportes.

## Consumo manual trazable en fabricacion

- El consumo productivo usa `ConsumoMaterialProduccionService` e `InventarioService`; no actualices saldos de lote/serie directamente desde el controlador.
- La ruta mantiene la asignacion automatica FEFO/FIFO si no hay seleccion del cliente. La seleccion manual solo se acepta con `inventario.ver`, `inventario.lotes.seleccion_manual`, cantidades exactas y motivo no vacio; `empresa_id` y campos internos de asignacion se rechazan.
- Resolver lote, almacen, saldo, vencimiento, producto y serie dentro de la empresa activa y la transaccion. Una seleccion de lote debe sumar exactamente el consumo; para productos serializados, exigir una serie distinta por cada unidad entera. No aceptar series para productos que no las controlen.
- La asignacion manual, actor y motivo se guardan junto con los movimientos existentes de lote/serie y forman parte de la huella de idempotencia. Los movimientos permanecen append-only.
- La migracion aditiva `2026_12_21_143000_add_auditoria_seleccion_manual_to_movimiento_inventario_series.php` amplia solo el historial de movimientos de serie y exige una membresia de la misma empresa para el actor. No la apliques sin el preflight, destino y respaldo autorizado que exigen las reglas de operacion.
- Mientras falte esa columna, las asignaciones manuales de series individuales responden de forma controlada (503); no omitas el registro de actor/motivo para permitir la operacion. La seleccion de lotes que deja que el sistema elija series dentro del lote conserva la auditoria de lote y no equivale a escoger series individualmente.
- Esta operacion solo consume materiales de la orden con el costo promedio vigente. No recibe producto terminado, liquida WIP ni crea asientos.

## Costos preliminares de importacion enlazados

- La API puede derivar lineas y cantidades solo de recepciones ya vinculadas al embarque consultado dentro de empresa_actual; debe consultar el pivot con empresa_id y el identificador del embarque validados.
- La vista enlazada admite reparto por cantidad solo si todas las lineas comparten unidad verificable. No inferir valor, peso, volumen ni costo desde campos que la recepcion no contiene; rechazar devoluciones hasta tener una base neta definida.
- Es una simulacion sin persistencia: no modifica recepciones, asociaciones, inventario, facturas, cuentas por pagar, costo de producto, WIP ni asientos.
- Mantener los permisos de lectura de compras, facturas y seguimiento de importaciones, y prohibir empresa_id y lineas manuales en la solicitud enlazada. Los costos capitalizados y la contabilizacion definitiva siguen bloqueados por aprobacion profesional.

## Selectores remotos multiempresa

- Para catálogos que pueden superar una página, reutilizar `SelectorRemoto` con búsqueda y paginación del servidor; no cargar listas arbitrarias limitadas a una sola página.
- Incluir el identificador del contexto validado en `contextKey` cuando cambie la empresa modifica el conjunto de opciones. El selector debe ocultar resultados anteriores mientras carga el nuevo contexto; remóntalo con una `key` basada en empresa si también debe borrar selección local.
- Los cálculos y errores asociados a una orden/registro empresarial deben mostrarse solo cuando coincida el `company.id` que los produjo; descartar o ignorar respuestas tardías al cambiar de empresa.
- Mantener el ámbito de empresa en la API autenticada y no agregar `empresa_id` a los parámetros del selector. Etiquetar claramente la opción vacía y deshabilitar opciones que no cumplan requisitos verificables.
- Cubrir búsqueda, paginación, selección, cambio de empresa y ausencia de `empresa_id` en solicitudes con Playwright.

## Selección múltiple paginada

- En listas multiselección con filtros por varios estados, paginar cada consulta del servidor y conservar los registros seleccionados por ID entre páginas y búsquedas; la página visible no es el conjunto completo de la selección.
- Mantener validaciones de relaciones entre las selecciones acumuladas, como proveedor común, aunque los registros se eligieran en páginas distintas. Mostrar un resumen accesible del conjunto seleccionado.
- El formulario de facturas de proveedor busca y pagina las órdenes recibidas y parcialmente recibidas en el servidor. Las órdenes adicionales seleccionadas se conservan por ID al buscar otras páginas y pueden retirarse desde un resumen accesible; no sustituir esta consulta por un límite fijo local.
- Los formularios de cobros y pagos seleccionan clientes/proveedores con `SelectorRemoto` y búsqueda paginada del API; no precargar una sola página para construir un desplegable local. Mantener el contexto empresarial fuera de los parámetros y conservar el nombre del tercero cuando la operación llega precargada desde una cuota.

## Selectores de tesoreria por empresa
- En cobros y pagos, cajas, sesiones abiertas, cuentas bancarias y medios de pago deben usar `SelectorRemoto` con consulta paginada del servidor.
- Filtrar sesiones abiertas por la caja elegida y reiniciar su contexto al cambiar de caja; ocultar resultados mientras se consulta un filtro/contexto nuevo.
- No regresar a precargas locales de tamano fijo ni enviar `empresa_id`; conservar permisos y validaciones del backend.

## Conciliacion bancaria
- El selector de cuenta al registrar un extracto debe usar busqueda/paginacion remota; no precargar un maximo fijo de cuentas.
- Permitir abrir el formulario aunque el catalogo este vacio, comunicar que no hay opciones y mantener deshabilitado el registro hasta seleccionar una cuenta valida.

## Selectores de almacen en movimientos
- Recepciones y despachos buscan almacenes activos con `SelectorRemoto` y paginacion del servidor; el catalogo no se debe cargar con un maximo fijo de 100.
- Mantener el documento visible aunque la busqueda de almacenes falle; el selector ofrece su propio reintento y el servidor vuelve a validar pertenencia/estado al registrar.
- Al cambiar el almacen del despacho, invalidar las selecciones manuales de lote y volver a cargar la trazabilidad asociada al almacen vigente.
- El panel de reservas y el Kardex usan busqueda/paginacion remota para almacenes; el Kardex tambien pagina productos con control de existencias y conserva los filtros aplicados al consultar/imprimir/exportar.
- Las disponibilidades de reserva muestran `almacen_nombre` devuelto por la API; no depender de una precarga completa de almacenes para describir existencias o historial.
- No enviar `empresa_id`; la empresa se deriva exclusivamente del contexto autenticado de la API.

## Selectores de cajas en sesiones
- Los filtros y la apertura de sesiones de caja buscan cajas activas mediante `SelectorRemoto`, no con una precarga fija.
- No autoseleccionar la primera caja: el operador elige la caja cuya moneda determina el tipo de cambio de apertura.
- Mantener el nombre de la caja aplicada en filtros de impresion aunque se busque otra opcion antes de ejecutar el filtro.
- Mantener el filtro de empresa en la API autenticada, sin enviar `empresa_id` desde el frontend.

## Filtros del libro de tesoreria
- Los filtros de cajas y cuentas bancarias del libro usan `SelectorRemoto` con busqueda y paginacion del API; no precargar una sola pagina de catalogo.
- Conservar el identificador y nombre del filtro aplicado para consultar e imprimir; enviar al API solamente los parametros de filtro documentados.
- El contexto empresarial viene de la autenticacion y del backend; nunca enviar `empresa_id` desde el frontend.

## Selectores de origen para operaciones de tesoreria
- Los formularios de ingresos/egresos manuales y transferencias buscan cajas y cuentas bancarias activas con `SelectorRemoto`; no precargar catalogos con un limite fijo.
- Consultar sesiones abiertas solo para la caja escogida y reiniciar su contexto cuando cambie la caja; el servidor revalida las sesiones al registrar o revertir.
- Mantener la moneda y los tipos de cambio derivados de las cuentas seleccionadas, y excluir `empresa_id` de las solicitudes del frontend.

## Sesiones de caja en reversiones y reembolsos
- Toda seleccion de sesion abierta en reversiones de cobros/pagos, reembolsos y reversas de movimientos debe consultar `/sesiones-caja` con el `caja_id` conocido usando `SelectorRemoto`; no usar una consulta global limitada a 100 filas.
- La reversa de transferencia consulta por separado las sesiones de cada caja original, conserva el orden origen/destino y permite reintentar cada selector sin bloquear los demas campos.
- El backend sigue siendo responsable de validar empresa, caja y estado de la sesion al confirmar la operacion.

## Reglas de integracion contable preliminares
- Las reglas preliminares se guardan con estado fijo `pendiente_validacion_profesional`; el API no admite activar, publicar, contabilizar ni generar vouchers desde estos registros.
- Los permisos `contabilidad.reglas_integracion.ver` y `contabilidad.reglas_integracion.gestionar` controlan su acceso. El administrador, gerente y contabilidad pueden administrar; supervisor solo consulta; una membresia no obtiene permisos por `empresa_usuario.rol`.
- Codigo, regla y referencias contables se limitan a la empresa actual. Ambas cuentas deben estar activas, ser diferentes y pertenecer a la empresa del contexto validado; no enviar `empresa_id` desde el cliente.
- Las referencias a cuentas son borradores configurables, no mapeos PCGE aprobados ni automatizaciones conectadas a eventos. Una cuenta referenciada no se puede inactivar hasta corregir la regla; no inferir bases, importes ni asientos.
- La pantalla debe mostrar claramente el estado pendiente y no ofrecer accion de activacion. Mantener deshabilitados vouchers definitivos, recepcion valorizada de producto terminado y contabilizacion hasta aprobacion profesional.

## Documentos de gastos de importacion

- Los archivos adjuntos son documentos privados de referencia: validar extension y MIME, limitar el tamano a 10 MB y calcular SHA-256 para detectar duplicados dentro del gasto.
- Guardar en almacenamiento privado local; no generar URLs publicas ni exponer rutas internas. Toda descarga vuelve a validar empresa activa, expediente, gasto y permisos en el backend.
- Los adjuntos no crean obligaciones, facturas, inventario, costo capitalizado ni asientos. La distribucion actual es preliminar y no implica reconocimiento contable.
- En pruebas de integracion, usar solo esquemas aislados y fixtures ficticios. Verificar el destino antes de migrar y no usar la base principal como sustituto.

## Solicitudes, invitaciones y activos fijos (2026-12-24)

- Las solicitudes de compra pasan por borrador, envío, aprobación/rechazo y conversión idempotente a una orden de compra en borrador. Convertir no registra recepción, existencias ni CxP. La cantidad conserva seis decimales y toda relación se valida contra empresa_actual.
- Las invitaciones empresariales tienen vigencia limitada, token aleatorio de un solo uso almacenado solo como hash, revocación y verificación del correo de la cuenta aceptante. El gestor delegado no puede invitar con rol administrador. La entrega por correo requiere configurar un proveedor fuera de Git; el mailer de log es solo para desarrollo y no debe usarse como transporte productivo ni para compartir tokens.
- Activos fijos mantiene registro, cambios descriptivos, transferencias, bajas/reversiones auditadas y políticas de depreciación versionadas. La simulación es matemática preliminar; no crea asientos ni movimientos de inventario. La API y la UI respetan permisos por empresa, plan y suscripción de solo lectura.
- El permiso activos_fijos.gestionar_depreciacion queda para administrador y contabilidad; gerente puede consultar, registrar/editar activos, transferir, dar de baja y simular, pero no cambiar supuestos de depreciación.

## Migraciones y pruebas MariaDB locales autorizadas

- Para verificar una cadena completa, usar un esquema nuevo e inequívocamente aislado con prefijo camdix_erp_release_test_ o camdix_erp_concurrency_test_. Confirmar primero que el nombre exacto no exista, revisar migrate --pretend y no eliminar el esquema después; conserva los fixtures ficticios.
- Para migrar camdix_erp, verificar el esquema conectado, conteos agregados de tablas de identidad y negocio, ausencia de secretos/datos personales sensibles, SHA-256 y restauración cotejada del respaldo previo. No leer ni imprimir .env ni valores de usuarios/tokens. Cero migraciones Pending solo se registra tras el comando y la consulta real al destino.
- Clasifica mediante conteos agregados PAT, sesiones, recuperación de contraseñas, operadores de plataforma, correos/PII y cachés antes del respaldo; no leas valores. Si queda una fila cuya naturaleza no se puede clasificar, no la declares ficticia: cifra el respaldo con DPAPI `CurrentUser` antes de persistirlo, verifica SHA-256/roundtrip y restauración aislada sin dump descifrado en disco.
- Los esquemas restaurados heredan la sensibilidad del origen. No se reutilizan para E2E ni se eliminan sin autorización específica. Una migración creada después de cerrar un lote debe recibir preflight independiente y no se considera cubierta por ese lote.
- Las E2E que ejercitan throttling deben correr de forma que no compartan un bucket artificial por IP con workers paralelos. CACHE_STORE=array se permite únicamente en el servidor local de pruebas para evitar estado de rate-limit entre casos; no cambiar el throttle de producción.

## Cierres de inventario y simulaciones preliminares — 2026-12-24

- El cierre de inventario es un snapshot de saldos por período derivado del historial; no modifica Kardex ni publica asientos. Las escrituras de inventario deben pasar por `PeriodoInventarioGuard` y rechazar fechas efectivas dentro de un período cerrado. La reapertura exige permiso, motivo y evento auditable.
- Los centros de costo son propios de empresa. Las líneas de comprobante borrador pueden guardar centro opcional y snapshot de código/nombre. Mantenerlos como metadatos de borrador hasta aprobar el motor de posting.
- `SimulacionCostoProduccionService` persiste snapshots versionados, con clave idempotente y hashes. Las entradas y resultados son escenarios preliminares, no costos reconocidos: no crear asientos, modificar existencias ni recibir producto terminado.
- Nota histórica de migración, supersedida por el preflight del 2026-12-24: las migraciones de centros de costo/permisos y simulaciones preliminares quedaron aplicadas en `camdix_erp` como parte del lote local de 15 migraciones; la matriz vigente registra el estado comprobado. Las migraciones que se hayan creado después de ese lote requieren su propio preflight y no se consideran aplicadas por inferencia.
- Cierre automatizado del 2026-12-24: PHP 8.3.37 **605/605**, 7,612 aserciones; frontend **26/26**; Playwright **234/252**, con 18 integraciones opt-in omitidas; ESLint, build, Pint y `git diff --check` aprobados.

## Simulaciones preliminares y métricas físicas — 2026-12-24

- El catálogo admite `peso_unitario_kg` y `volumen_unitario_m3` explícitos para productos, no servicios. Las distribuciones de importación guardan base física por línea en kg/m³ y no infieren valores ni convierten unidades. La distribución sigue siendo referencial y no capitaliza inventario, CxP o asientos.
- La política de activos puede guardar `tasa_periodica_porcentaje` para escenarios de saldo decreciente. La simulación conserva valor residual y horizonte configurado; no contabiliza depreciación ni se presenta como criterio tributario aprobado.
- Una simulación de regla de integración contable es hipotética, inmutable, versionada e idempotente. Usa la empresa validada y cuentas activas de esa empresa. Nunca activa la regla ni crea vouchers, postings o cambios de saldos.
- Nuevas migraciones de este bloque son aditivas y están pendientes de aplicación MariaDB hasta confirmar esquema, sensibilidad, respaldo restaurable y destino aislado cuando corresponda.

## Bonificaciones comerciales y reporte cambiario operativo — 2026-12-24

- Una línea de venta puede separar cantidad física, cobrable y bonificada. El inventario y el despacho consideran todo lo físico; los documentos comerciales, impuestos internos y CxC consideran únicamente la parte cobrable entregada. La bonificación requiere `ventas.descuentos.aplicar`; la API no acepta `empresa_id` como ámbito.
- Devoluciones deben declarar qué cantidades eran bonificadas. Una nota de crédito comercial no fiscal solo reconoce cantidades cobrables ya facturadas; las gratuitas no crean crédito monetario. Conservar la clasificación en devoluciones y reversiones.
- El reporte de diferencias cambiarias es operativo y no contable. Filtra fuentes por permisos efectivos de CxC, CxP, caja y bancos; exporta CSV completo con `reportes.exportar`; los eventos de reversión se muestran por separado. No sumar estos valores como utilidad/pérdida ni generar asientos automáticamente.
- La migración `2026_12_24_230000_add_cantidades_bonificadas_a_ventas.php` es aditiva y no debe ejecutarse en una base real sin el preflight de datos ficticios/sensibles, respaldo restaurable y destino aislado exigido arriba.

## Politicas contables de simulacion

- Las opciones de politica de produccion se almacenan como versiones empresariales en borrador. Toda variante no aprobada es solo analitica; no habilita asientos, liquidaciones ni inventario valorizado.
- Los servicios de previsualizacion deben incluir el snapshot de la version y mantener expresamente deshabilitados los efectos definitivos.
- Las políticas de importación versionadas pueden cambiar escenarios de análisis para bases de distribución y costos directamente atribuibles. Mantener excluidos los tributos recuperables, fotografiar el tipo de cambio histórico y devolver la configuración exacta usada; no convertir un escenario editable en regla profesional aprobada. La simulación nunca crea CxP, asientos ni cambia inventario.

## Evidencia funcional más reciente — 2026-12-25

- El seguimiento de documentos del expediente de importación usa almacenamiento privado, autorización por empresa/expediente y descarga con cabeceras de privacidad. No exponer la ruta interna, el hash ni el nombre almacenado. Los adjuntos no crean costo capitalizado, CxP ni asientos.
- Los periodos contables preliminares pueden reabrirse con motivo, clave de idempotencia, fila de empresa bloqueada e historial append-only. Los comprobantes preliminares se pueden editar o cancelar con permiso, transacción e historial inmutable; cancelar no borra líneas ni crea asientos reversos porque nunca se publicó un posting.
- En migraciones que insertan catálogos y luego necesitan el ID, `migrate --pretend` puede devolver `null` para consultas de escritura simuladas. Una migración puede omitir el tramo dependiente únicamente si `DB::connection()->pretending()` es verdadero; en ejecución real, un insert ausente o fallido debe seguir provocando error.
- El corte del 2026-12-25 encontró `camdix_erp`, MariaDB 10.4.32, en 115 Ran / 2 Pending: `2026_12_25_040000_create_anulaciones_facturas_proveedor_table.php` y `2026_12_25_050000_grant_borrador_cancellation_permissions.php`. Las 15 pendientes anteriores están aplicadas. Ambas migraciones nuevas se aplicaron solo al esquema aislado existente; requieren su propio preflight y respaldo restaurable antes de tocar la base principal.
- La nueva prueba `laravel-caja-desactivacion-concurrencia.spec.js` ejecuta dos conexiones InnoDB y conserva fixtures; usar únicamente un esquema aislado existente permitido por este archivo. No inferir concurrencia real desde SQLite.
- Cierre del bloque: PHPUnit completo **659/659, 8,432 aserciones** con PHP 8.3.37; `FacturasProveedorApiTest` 13/13. E2E real caja, cierre y fabricación pasaron dirigidas. La corrida Playwright completa registra 241 aprobadas, 20 integraciones opt-in omitidas y un fallo flaky repetido con éxito; no presentar el lote real consolidado 20 como 20/20.

## Replay retroactivo de inventario - reglas permanentes

- Un movimiento tiene created_at de registro y fecha efectiva separada. No editar la fecha original de registro ni las asignaciones de lote/serie para simular una correccion.
- El orden historico debe ser determinista: fecha efectiva UTC y, como desempate estable, ID del movimiento.
- Todo cambio retroactivo es una simulacion seguida de aplicacion con hash, motivo, idempotency key, bloqueo por empresa y una version inmutable. Los lectores de saldos/Kardex deben resolver la version activa en una consulta consistente y nunca ver una publicacion parcial.
- Recalcular existencia fisica y costo promedio movil en el mismo orden; rechazar saldo negativo en cualquier punto. Conservar las asignaciones fisicas originales y reportar incompatibilidades de lote, serie o vencimiento.
- No modificar asientos contables definitivos ni snapshots de fabricacion. Devolver impactos para regularizacion explicita.
- No atravesar un periodo de inventario cerrado. Exigir el flujo existente de reapertura autorizado antes de cambiar su secuencia.
- Para MariaDB 10.4, usar DATETIME para fechas/hora que deben admitir null o carecen de default explicito; no asumir que TIMESTAMP NOT NULL sin default es valido.
- Las pruebas de carrera usan exclusivamente esquemas MariaDB aislados autorizados y conservan fixtures; SQLite no demuestra locking InnoDB. El harness del replay es backend/tests/Support/mariadb_concurrencia_recalculo_inventario.php.
- Las migraciones del replay no se aplican automaticamente a camdix_erp: primero clasificar datos, realizar y verificar respaldo restaurable y validar el destino.

## Consulta de historial de recálculos

- La lectura del historial y de sus detalles es tenant-scoped desde empresa_actual y requiere inventario.recalculos.simular. Nunca aceptar empresa_id del cliente.
- El historial es inmutable, paginado y filtrable por producto, almacén y fecha efectiva. Exponer actor, motivo, hash, documentos y snapshots sin mutar datos.
- El detalle debe resolver movimiento, operación, producto y almacén usando claves compuestas con empresa_id. Una versión de otra empresa responde 404.
- Al cambiar empresa, la vista debe descartar resultados y detalles del tenant anterior; mantener solicitudes tardías aisladas por secuencia y la clave de componente empresarial.

## Revisión oficial CPE — 2026-12-26

- La página oficial SUNAT de [Guías y Manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), revisada el 2026-12-26, muestra reglas de validación actualizadas al 2026-12-17, XSL 2.1 actualizado al 2026-11-17 y XSD 2.1 fechado 2022-02-28. Estas fechas no certifican por sí solas que los artefactos conservados en el repositorio sean el conjunto completo ni aplicable a cada emisor.
- La página oficial [Cambios para 2027](https://cpe.sunat.gob.pe/cambios-para-2027) describe, entre otros, cambios de plazo para ciertos documentos, comunicación de baja, documentos de contingencia y la regla de que una nota de crédito o débito modifique un solo comprobante. Confirmar vigencia, tipo documental y supuesto del emisor antes de implementarlos.
- La [RS 000143-2026/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf) posterga la entrada en vigor de la RS 000048-2026/SUNAT al 2027-01-01 y fechas de ciertas designaciones como emisor electrónico al 2027-04-01. No extrapolar esa postergación a reglas distintas ni a todos los emisores.
- Hasta descargar/versionar y validar los artefactos completos aplicables, revisar las reglas con especialista tributario y ejecutar escenarios positivos/negativos verificables, mantener `emision_fiscal_habilitada = false`. Una firma detached de prueba, un adaptador sintético, una respuesta local o una validación genérica UBL/XSD no constituyen XMLDSig/XAdES, CDR, aceptación ni emisión fiscal.
- La capa de prueba CPE debe permanecer aislada, sin tráfico de red a SUNAT/OSE ni credenciales fiscales reales; no almacenar llaves/certificados de prueba en Git, `.env` o registros de aplicación. Marcar cada estado sintético de forma visible como simulación y nunca como aceptación fiscal.

## Operación RC3 local: respaldo y correo de prueba

- Antes de ejecutar una migración local, confirma nombre de base, conexión MariaDB y estado exacto de migraciones. Clasifica datos con conteos, sin leer ni imprimir valores personales, tokens o credenciales. Si algún dato existe o no puede clasificarse, cifra el dump con DPAPI `CurrentUser` antes de persistirlo; el SQL descifrado solo puede existir en memoria. Verifica roundtrip/hash y restaura en un esquema nuevo de verificación; conserva ambos artefactos fuera de Git.
- Para el procedimiento reproducible usa `scripts/respaldar-mariadb-local-verificado.ps1`. Este script solo admite `camdix_erp` y nombres `camdix_erp_demo_*`, verifica la versión MariaDB, registra conteos sin contenido y no limpia esquemas de restauración.
- En Windows, Mailpit nativo de pruebas puede iniciarse con `scripts/correo-pruebas.ps1 -Modo Nativo`; escucha solo en loopback (`127.0.0.1:8025` y `127.0.0.1:1025`), restringe destinatarios a `@example.invalid`/`@camdix.test` y no tiene relay externo. No es necesario Docker. Configura `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT` y credenciales vacías solo en la consola del proceso Laravel; nunca escribas estas variables de prueba a `.env`.
- Los flags de simulación CPE y SaaS se permiten únicamente en una demo/esquema local aislado y con allowlist mínima. Genera `SAAS_SIMULADOR_CLAVE` al vuelo en la consola, no la guardes en el repositorio, `.env`, capturas ni logs. No apuntes los simuladores a `camdix_erp` ni a servicios externos.
- `php artisan test` puede superar el límite de memoria del subproceso PHPUnit y no hereda `-d memory_limit` del proceso Artisan. Si ocurre, repite sin cambiar configuración con `D:\tools\php83\php.exe -d memory_limit=512M vendor/bin/phpunit --configuration=phpunit.xml`; registra el fallo del wrapper y el resultado directo por separado.

## Contratos permanentes de reportes, SaaS y simulación fiscal — 2026-12-26

- Cada reporte debe declarar fuente funcional, periodo o fecha de corte, zona horaria usada, moneda y permisos de origen. Nunca se suman divisas distintas ni se infieren dimensiones que no estén fotografiadas en la fuente.
- Rotula los resultados como operativos, preliminares o contables oficiales. Un documento comercial no fiscal, un snapshot de Kardex o una simulación no produce por sí mismo ingreso, costo, saldo oficial ni asiento.
- Solo ofrecer cortes históricos cuando las fuentes conservan historia suficiente. Las reservas actuales no describen reservas pasadas; cualquier métrica de reposición basada en ellas debe decir corte actual.
- Los JSON de reportes deben respetar paginación e aislamiento de `empresa_actual`; el CSV debe abarcar todas las filas del mismo filtro y autorización, neutralizando fórmulas de hoja de cálculo.
- Los indicadores agregados de SaaS son únicamente de administración de plataforma y requieren token/rol de plataforma. No exponer datos empresariales individuales si el indicador agregado basta.
- Las integraciones locales de CPE son simulaciones explícitas: sin red a SUNAT/OSE, emisión fiscal, certificados productivos ni CDR presentado como auténtico. No generar XML fiscal atribuible a un documento cuando falten identidad tributaria fotografiada, serie fiscal, unidad/catálogos y mapeos verificados; no inventar defaults.
- La pasarela SaaS de prueba no cobra. Mantenerla cerrada por defecto y fuera del acceso empresarial y de la base `camdix_erp`.

## Navegación lateral y legibilidad

- Usa en todo el entorno empresarial el mismo tema blanco con naranja oscuro de Inicio: lateral y áreas de trabajo blancas, selección cálida y naranja para acciones principales, iconos y pestañas activas. Conserva los colores semánticos para estados de éxito, advertencia y error; mantén contraste suficiente, foco visible y evita grandes bloques saturados. El portal de administración de plataforma puede conservar su identidad separada.
- Las etiquetas de gestiones deben permanecer en una línea en los breakpoints móviles. No heredar a los textos de navegación el ancho fijo ni la tipografía de los iconos; permite que el texto use el ancho restante.
- Verifica el menú en 320 px y 375 px, además de escritorio. Comprueba que las etiquetas completas no se corten, que el menú siga accesible por teclado y que el estado seleccionado tenga contraste suficiente.
- Para acciones de tablas usa el componente reutilizable `BotonAccion`: solo icono SVG dentro del botón, nombre accesible contextual en `aria-label` y `title`, foco visible y variante destructiva clara. No agregues texto visible dentro de estos botones.

## Estandar transversal de interfaz y formularios (vigente 2026-12-31)

- Aplicar el mismo espacio de trabajo blanco, superficies gris claro y acento naranja de Inicio en todas las pantallas empresariales. Compartir tokens desde `frontend/src/design-system.css`; el portal global de plataforma conserva una identidad visual separada. Mantener colores semanticos de estado y contraste accesible.
- Los formularios de escritorio deben usar el ancho disponible y una grilla de 2 o 3 columnas (4 solo cuando etiquetas y controles sigan legibles). Agrupar cabecera y detalle de documentos de forma visible. Reservar scroll interno para contenido que realmente lo necesite; mantener titulo y acciones Guardar/Cancelar visibles. Los modales complejos deben ocupar aproximadamente 80-95% del viewport en escritorio, admitir maximizar/restaurar y usar pantalla completa o una columna en movil.
- No usar placeholders como valores de negocio. Los detalles empiezan vacios salvo valores predeterminados provenientes de configuracion validada. Mostrar cliente/proveedor/producto, cantidad, precio, descuentos e importes con etiquetas. Usar previsualizacion del servidor para base, impuestos configurados y total; no tratar importes enviados por el navegador como autoritativos.
- Para maestros remotos (terceros, productos, almacenes y similares) usar el selector buscable accesible compartido; no duplicar buscador mas `<select>` para una misma seleccion. Permitir creacion contextual de un maestro solo cuando exista una ruta/API ya implementada y el usuario tenga el permiso de crear. No inventar acciones en linea.
- Mantener cabecera compacta, tabla editable de lineas y resumen de totales en documentos comerciales/operativos. Acciones dependen del estado y permiso; enlazar documentos relacionados e historial existente sin duplicar gestiones.
- Listados usan tablas compactas, busqueda/filtros, paginacion API, ordenamiento accesible, selector de cantidad por pagina y preferencias locales de columnas por usuario y empresa. La ordenacion en cliente debe identificarse como limitada a la pagina visible. No ocultar una restriccion de permisos o suscripcion mediante la UI.
- Acciones de tabla se representan con icono SVG solamente, `aria-label`, `title`, foco visible y variante destructiva clara. Evitar texto redundante en botones de accion.
- Verificar rutas empresariales reales con Playwright en 1366x768, 1920x1080, 2560x1440, 375x812 y un ancho movil estrecho. Capturas con API ficticia sirven como evidencia visual, no como prueba de integracion. Ejecutar flujos con API real por separado cuando el entorno aislado este disponible.
- Cambios visuales no alteran permisos, calculos, contratos de API, estados de documentos ni politicas de negocio. Contabilidad oficial y emision fiscal siguen bloqueadas por sus aprobaciones.

## Selector de busqueda en formularios

- En formularios de documentos, agrupa los campos generales en una cabecera distinguible del detalle de lineas. Mantén ambos bloques compactos, con etiquetas legibles y el ancho disponible.
- Para clientes, productos y otros catálogos remotos en documentos, usa un único selector buscable accesible cuando exista la variante `chosen` de `SelectorRemoto`; evita apilar una caja de búsqueda y un `<select>` para el mismo dato.
- El selector buscable debe soportar etiquetas accesibles, estado de carga/error, selección y navegación con teclado. Los catálogos estáticos cortos pueden seguir usando `<select>` nativo.

## Tipo de cambio comercial de referencia

- Si se selecciona una lista de precios, la moneda de la cotización debe coincidir con la lista. Sin lista, Cotizaciones permite elegir PEN o USD y propone `empresas.codigo_moneda`; los pedidos creados por su flujo existente siguen tomando moneda de lista o moneda base. No solicites ni envíes tipo de cambio si ambas monedas son iguales.
- La fuente oficial central está en `TipoCambioService`, con historial global en `tipos_cambio_oficiales` y series BCRPData `PD04639PD` (compra SBS) y `PD04640PD` (venta SBS), par USD/PEN. La consulta automática reutiliza una observación almacenada para la fecha exacta; ante una fecha sin publicación comunica ese estado y muestra cualquier tasa anterior por separado, con su fecha real. Una falla de conexión se informa como indisponibilidad y nunca se convierte en una tasa vigente. `camdix:tipos-cambio:actualizar` refresca el mes vigente diariamente a las 06:15 de America/Lima; la consulta bajo demanda también sincroniza el periodo si falta la fecha. La actualización manual solo sincroniza observaciones desde la fuente; no acepta valores del navegador.
- `GET /api/tipos-cambio` sirve el historial y la consulta central bajo `auth:sanctum`, `empresa.contexto` y permisos de lectura empresarial/configuración. `POST /api/tipos-cambio/actualizar` requiere `configuracion.gestionar`. La empresa se deriva exclusivamente de `empresa_actual`; ambas rutas rechazan `empresa_id` del cliente. La pantalla está en Maestros > Tipos de cambio.
- Para cotizaciones USD con base PEN, el adaptador de compatibilidad `TipoCambioSunatService` usa `TipoCambioService::resolverAplicable`; aplica la tasa de venta publicada exacta o la última publicación anterior cuando la fuente no publicó para esa fecha y fotografía el valor en el documento. El campo identifica `BCRPData · serie SBS`; no afirma que una consulta a la web de SUNAT haya funcionado. SUNAT explica que su publicación usa el cierre SBS del día anterior y que en fecha sin publicación se emplea la cotización previa: [portal oficial de tipo de cambio SUNAT](https://e-consulta.sunat.gob.pe/cl-at-ittipcam/tcS01Alias?mes=). La fuente accesible usada para las series es [BCRPData compra SBS](https://estadisticas.bcrp.gob.pe/estadisticas/series/diarias/resultados/PD04639PD/html) y [BCRPData venta SBS](https://estadisticas.bcrp.gob.pe/estadisticas/series/diarias/resultados/PD04640PD/html).
- La consulta central es una referencia oficial disponible para módulos que necesiten una tasa de referencia. Las tasas de liquidaciones reales de caja/banco u otras operaciones que representen una conversión efectivamente pactada conservan su propio valor y snapshot; no deben reemplazarse silenciosamente por una cotización SBS. Los documentos existentes mantienen sus tipos de cambio históricos y una actualización del catálogo jamás los recalcula.
- El portal de SUNAT rechazó consultas automatizadas en este entorno; no se eluden sus controles ni se declara conectividad directa a SUNAT. BCRPData se usa como fuente oficial accesible de las series bancarias SBS. La emisión fiscal continúa deshabilitada.

## Cotizaciones, precios y comprobantes de venta

- No prellenes la cantidad de una línea con un dato que parezca ejemplo; deja el campo vacío y muestra etiquetas visibles para producto, cantidad, precio y descuento. El precio cotizado se obtiene del producto o de una lista vigente. `POST /api/cotizaciones/previsualizar` muestra las tarifas e importes calculados por el servidor, sin guardar documentos ni reservar correlativos; nunca aceptes del navegador el precio, la base, el impuesto o el total como valores autoritativos.
- La cotización muestra subtotal, descuentos, base imponible, impuestos configurados y total estimado. Usa el rótulo genérico “Impuestos configurados” cuando la configuración empresarial no permita afirmar que el concepto corresponde a IGV; no presentes esta pantalla como validación SUNAT.
- “Documentos financieros (no fiscales)” confirma documentos comerciales internos y reconoce CxC; no es la gestión de facturas o boletas. La preparación electrónica y las validaciones estructurales de prueba están disponibles desde el detalle. No habilites emisión fiscal real sin validación normativa oficial.
- Las notas de crédito comerciales se originan en el flujo de devoluciones y tienen una consulta accesible bajo Comercial. Distingue también las notas de débito comerciales de los comprobantes fiscales.
- El menú Comercial presenta cinco accesos: Cotizaciones, Pedidos y notas de venta, Facturación, Listas de precios y Reportes. Pedidos y notas usa el flujo existente de pedidos y mantiene las pestañas en la misma pantalla; la nota interna generada al completar el pedido se muestra como documento relacionado en su detalle. No agregues creación o gestión CRUD independiente de esa nota.
- Facturación agrupa documentos financieros comerciales, notas de crédito y notas de débito en pestañas filtradas por tipo. Identifica los documentos como comerciales no fiscales; las pantallas CPE y las validaciones estructurales siguen siendo simulaciones hasta validación oficial de SUNAT.

## Consulta de RUC y domicilio fiscal

- Para terceros, `ConsultarRucSunatService` obtiene razón social/estado mediante SOAP oficial de SUNAT. El domicilio fiscal y ubigeo se consultan en un índice SQLite privado del padrón reducido; la API y el formulario deben exponer la fecha de corte del snapshot. No llamar al padrón por cada búsqueda.
- Fuente: [página oficial de descarga del padrón reducido RUC](https://www.sunat.gob.pe/descargaPRR/mrc137_padron_reducido.html) y [campos publicados por SUNAT](https://orientacion.sunat.gob.pe/01-padron-reducido-del-ruc-see-sol). No afirmar que el domicilio sea una respuesta en vivo. SUNAT no publica el nombre comercial en este flujo; la interfaz puede proponer un nombre corto derivado localmente de la razón social, pero debe identificarlo como sugerencia editable y no como dato oficial de SUNAT. No completar correo ni teléfono.
- El snapshot debe estar en `backend/storage/app/private/sunat/`, fuera de Git y de MariaDB. Actualizarlo con `D:\tools\php83\php.exe artisan camdix:sunat:padron-ruc:actualizar`; conservar la versión anterior si la fuente, cabecera o importación falla. En Windows el comando necesita red HTTPS verificada y suficiente espacio temporal; el planificador Laravel corre diariamente a las 06:30 hora de Lima y se inicia localmente con `D:\tools\php83\php.exe artisan schedule:work`.
- No automatizar ni evadir captchas, controles de acceso o la interfaz pública interactiva de SUNAT. Consulta RUC y autocompletado no persisten el tercero hasta que el usuario guarde el formulario. Preservar la dirección ingresada manualmente y señalar la fecha de corte del dato propuesto.

## Catálogo de unidades SUNAT (actualización 2026-12-28)

- `GET /api/unidades-medida` aprovisiona de forma idempotente las unidades estándar faltantes desde `CatalogoUnidadesSunatService`, limitado a la empresa del contexto validado. La carga es por empresa porque el esquema actual así lo requiere; no se consulta ni modifica otra empresa.
- El servicio no actualiza ni borra unidades existentes, productos ni asociaciones. Si un código interno está ocupado, conserva la fila y da a la entrada oficial un código interno alternativo `SUNAT-{codigo}`. Las unidades personalizadas continúan permitidas.
- El snapshot corresponde al Catálogo 03 de unidades comerciales. La página oficial enlaza una descarga vigente, pero ese artefacto no fue accesible desde esta sesión; documentar esta limitación y no describir el snapshot local como sincronización en vivo. Revisar `backend/docs/CATALOGO_UNIDADES_SUNAT.md` antes de refrescar códigos.
- El esquema existente requiere `simbolo`; el código oficial se utiliza como valor visible inicial, no se afirma que SUNAT publique un símbolo separado. `codigo_sunat` se mantiene separado para los snapshots comerciales/electrónicos.
- La precarga de unidades SUNAT solo aprovisiona el snapshot empresarial local; no retira el bloqueo `catalogo_unidades_sunat_no_verificado` de CPE ni habilita emisión fiscal. La comparación contra la descarga oficial actual sigue pendiente hasta que el archivo enlazado sea accesible.
## Dashboard compacto basado en indicadores reales

- Mantener los indicadores clave arriba y agrupar los resúmenes secundarios en una cuadrícula: tres columnas desde escritorio mediano, cuatro desde 1600 px y una en móvil. Dar dos columnas al gráfico de antigüedad cuando haya espacio suficiente.
- Usar mini gráficos solo cuando la API entregue datos; mostrar estados vacíos compactos y explícitos cuando no hay registros. No inventar valores ni reemplazar errores o permisos faltantes por ceros.
- Las respuestas mock de Playwright sirven para revisar distribución, contraste y desbordamiento; no cuentan como verificación de cifras ni de integración con MariaDB.

## Categorías iniciales de productos y servicios

- Al consultar las categorías de una empresa por primera vez, `CatalogoCategoriasInicialesService` crea de forma transaccional y aislada cinco categorías editables: Mercadería, Materias primas, Insumos, Productos terminados y Servicios.
- La marca de versión se guarda en `empresa_configuraciones`; una categoría inicial que el usuario cambie o elimine no se repone en cada consulta. La provisión no actualiza categorías existentes, no cruza empresas y no requiere migración.
- Son agrupaciones operativas sugeridas por CAMDIX, no categorías tributarias ni un catálogo oficial de SUNAT. Cada empresa puede renombrarlas, desactivarlas, eliminarlas si no tienen productos asociados o crear las suyas.
