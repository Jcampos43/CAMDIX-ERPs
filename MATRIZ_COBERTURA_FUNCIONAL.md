# Matriz funcional de CAMDIX ERP

**Corte técnico:** 2026-12-24. La matriz separa programación, integración, validación profesional, aceptación manual y producción. “Implementado” requiere backend/API; se indica por separado si la UI y pruebas tienen evidencia. Ninguna E2E reemplaza la aceptación del usuario.

## Cobertura por módulo

| Módulo | Estado técnico | Evidencia en código y pruebas | Faltantes programables / condiciones |
|---|---|---|---|
| Identidad, empresas, sucursales y miembros | **Implementado en el alcance actual** | Sanctum por PAT, empresa activa por token, middleware de contexto, aislamiento, membresías, roles Teams; AuthTest, EmpresaApiTest, SucursalApiTest, UsuariosEmpresaApiTest, ApiRouteMiddlewareTest. | E2E del flujo de invitación de cuenta nueva sobre correo real depende de proveedor SMTP y buzón de pruebas; la aceptación de lector de pantalla es manual. |
| Roles y permisos por empresa | **Implementado para el catálogo vigente** | Spatie Teams con empresa_id, can(), catálogo por rol, delegación y protección del último administrador; RolesApiTest, CatalogoRolesTest, ProteccionAdministradorTest, SpatieTeamsContextTest. | Prueba de carrera del último administrador ya existe sobre InnoDB; seguir ejecutándola solo en esquemas aislados y conservar fixtures. No existe rol/plataforma delegado al catálogo empresarial. |
| Maestros y configuración | **Implementado para las necesidades empresariales presentes** | Terceros, productos/servicios, categorías, unidades, almacenes, sucursales, parámetros y series; Feature CRUD y E2E comerciales/inventario. | Fuentes tributarias/catálogos fiscales completos necesitan validación oficial; no inferir código SUNAT por formato. |
| Comercial | **Parcial** | Cotizaciones, pedidos, despachos, entregas de servicios, listas de precios, descuentos, documentos comerciales expresamente no fiscales, CxC, devoluciones y notas de crédito; CotizacionesApiTest, VentasApiTest, DocumentosFinancierosVentaApiTest, DevolucionesApiTest, E2E laravel-integration. | No hay nota de débito. Factura/boleta fiscal y bonificación como documento independiente no están implementadas. La emisión fiscal está apagada. |
| Compras | **Parcial, ahora incluye solicitudes** | Solicitud borrador→enviada→aprobada/rechazada→orden borrador, además de órdenes, recepciones, facturas de proveedor, devoluciones y pagos; SolicitudesCompraApiTest, ComprasApiTest, FacturasProveedorApiTest; nuevos-modulos.spec.js y E2E real de compra. | Anticipo como expediente separado y devoluciones/anticipos ampliados requieren especificación de negocio; no crear CxP hasta confirmar factura. |
| Almacenes e inventario | **Parcial; operaciones físicas amplias implementadas** | Existencias, Kardex, transferencias en tránsito, reservas, niveles, conteos, ajustes, lotes, series, FEFO/FIFO y vencimientos; pruebas Feature, InnoDB y E2E. | Falta cierre de inventario por período con snapshot y conciliación. Los saldos históricos sin lote/serie no reciben identidades inventadas. |
| Fabricación | **Parcial; valuación definitiva bloqueada** | Fórmulas versionadas, órdenes, reservas, consumo real, mermas y avance/reversión preliminar; FormulasProduccionApiTest, OrdenesProduccionPlanificacionApiTest, ReporteFabricacionOperativaTest, E2E InnoDB. | Recepción valorizada, WIP persistido/liquidado, costo y variaciones no se contabilizan hasta aprobación profesional de política, capacidad y reglas. |
| Importaciones | **Parcial; capitalización definitiva bloqueada** | Expedientes, enlaces a órdenes/recepciones, eventos, gastos, adjuntos privados, reparto por cantidad y reportes preliminares; SeguimientoImportacionApiTest, E2E real React–Laravel–MariaDB. | Drivers por valor/peso/volumen, liquidación aduanera, tributos, tipo de cambio capitalizable y CxP definitiva requieren fuente verificable y reglas aprobadas. |
| Tesorería, CxC y CxP | **Parcial, cobertura operativa extensa** | Cuotas, cobros/pagos parciales y multdocumento, anticipos, reembolsos, caja, bancos, conciliación, transferencias FX y antigüedad; Feature, E2E e InnoDB. | Letras y flujos documentarios no existen. Diferencias cambiarias no se publican en un mayor general. |
| Contabilidad | **Preliminar; posting definitivo bloqueado** | Cuentas manuales, períodos, vouchers en borrador, reglas de integración preliminares, balanza y simulaciones; ContabilidadPreliminarApiTest, PoliticaContableApiTest, E2E real. | PCGE completo verificado, centros de costos, asientos automáticos activos, mayor, cierres y estados financieros definitivos. Requiere aprobación contable. |
| Activos fijos | **Implementado como registro y simulación preliminar** | Alta, consulta, edición descriptiva, transferencias, baja/reversión auditadas, políticas versionadas y depreciación simulada; ActivosFijosApiTest (6 pruebas/48 aserciones), activos-fijos.spec.js (1 E2E UI mock) y laravel-activos-fijos-integration.spec.js (1 E2E MariaDB real). | No contabiliza depreciación, baja ni compra, y no altera inventario. Falta aprobación de vidas útiles/tratamiento contable/tributario. |
| Facturación electrónica | **Preparación parcial; emisión bloqueada** | Preflight comercial no fiscal y separación explícita de documentos internos. | XML oficial completo, firma, adaptador SEE/OSE, CDR, reintentos, comunicaciones de baja, QR/PDF fiscal y guías fiscales no están verificados. No habilitar hasta validar artefactos y reglas oficiales vigentes de SUNAT. |
| Reportes y exportaciones | **Parcial** | CSV de inventario, servicios, documentos comerciales, compras, saldos, antigüedad y fabricación; balanza contable preliminar. | Analítica de margen/estados definitivos y reportes consolidados dependen de descuentos, valoraciones y ledger final. Las cifras preliminares no son estados oficiales. |
| Administración SaaS | **Implementada para gestión manual; parcial como servicio comercial** | Portal plataforma, planes, trial, activación/renovación manual, límites en backend, lectura al vencer, auditoría e invitaciones de empresa; PlataformaApiTest, SuscripcionesSaasTest, InvitacionesEmpresaTest, E2E real de plataforma. | Pasarela y cobros automáticos requieren proveedor/credenciales. No se elimina información por vencimiento. |
| Seguridad, rendimiento y producción | **Base técnica implementada; operación productiva pendiente** | Aislamiento por empresa, Sanctum, Teams, políticas/permisos, protección último administrador, throttling, migraciones y CI. 14 E2E reales previas + 2 nuevas de solicitudes/activos + 1 del portal SaaS: 17 aprobadas en tres corridas. | Aceptación del propietario, lector de pantalla, E2E de invitación con proveedor/buzón de prueba, revisión de privacidad/retención, TLS/dominio/secretos, monitoreo, RPO/RTO, respaldo/restauración cifrados y despliegue externo. |

## Bloques incorporados en este cierre

- **Solicitudes de compra:** API, permisos, UI, migración y pruebas. Convertir una solicitud aprobada crea una orden en borrador de forma idempotente; no registra recepción, stock ni CxP.
- **Invitaciones:** token aleatorio de un uso almacenado como hash, vencimiento, revocación, membresía/rol y límites; UI para administrar y aceptar. Se exige que el correo entregue fuera del repositorio. No delega administrador a gestores.
- **Activos fijos:** API, permisos por rol, UI, historial e idempotencia. La simulación es matemática y preliminar.
- Las migraciones nuevas de activos, solicitudes, invitaciones y permisos se ejecutaron en MariaDB local después de validar esquema y respaldo.

## Integración y bases

- PHP oficial: D:\tools\php83\php.exe 8.3.37; MariaDB local XAMPP 10.4.32.
- camdix_erp: **97 migraciones Ran / 0 Pending**, 145 tablas. Antes del DDL, el backup fue identificado por SHA-256 y su restauración cotejó los conteos exactos de cada tabla. Los datos previos se clasificaron por conteos agregados: cero usuarios, PAT, empresas y terceros; filas solo en migraciones, permisos, planes/configuración.
- Esquemas sintéticos nuevos camdix_erp_release_test_20261224_191500 y camdix_erp_concurrency_test_20261224_193000: 97 migraciones Ran y 145 tablas cada uno. El segundo retiene fixtures ficticios de E2E y concurrencia; no limpiar ni reutilizar para datos reales.
- E2E reales React-Laravel-MariaDB: 14 pruebas previas, 2 nuevas de activos/solicitudes y 1 del portal SaaS pasaron en tres corridas seriales (17 en total).
- SQLite verifica reglas de negocio y rollback, no concurrencia InnoDB. La evidencia InnoDB proviene de dos conexiones/procesos reales.
- Etiqueta v0.1.0-rc.1 se conserva como histórica; no certifica el estado presente.

## Indicadores separados

| Indicador | Estado actual |
|---|---|
| A. Programación funcional | Amplia cobertura. **No está al 100%**: las brechas por módulo arriba aún incluyen código faltante además de validaciones. |
| B. Integración técnica | MariaDB local: 97 Ran, 0 Pending. 17 E2E reales React-Laravel-MariaDB pasaron en tres corridas seriales; falta el E2E de invitación por correo por no existir proveedor/buzón de pruebas. PHPUnit 565/565 (7,203 aserciones), frontend unitario 26/26. Playwright general previo a las dos specs opt-in nuevas: 228 pasaron/15 omitidas; las nuevas E2E reales pasaron 2/2 y sin opt-in se omitieron 2/2. Pint, ESLint, Vite build y git diff --check pasaron. |
| C. Validación contable/tributaria | Pendiente para PCGE/mapeos, WIP, recepción valorizada, liquidaciones y comprobantes fiscales. |
| D. Aceptación del usuario | Pendiente; queda para el recorrido paso a paso con el usuario. |
| E. Preparación para producción | Pendiente; este trabajo es local y no se desplegó. |
