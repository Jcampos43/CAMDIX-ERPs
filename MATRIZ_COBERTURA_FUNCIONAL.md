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
| Activos fijos | **Implementado como registro y simulación preliminar** | Alta, consulta, edición descriptiva, transferencias, baja/reversión auditadas, políticas versionadas y depreciación simulada; ActivosFijosApiTest (6 pruebas/48 aserciones), activos-fijos.spec.js (1 E2E UI mock). | No contabiliza depreciación, baja ni compra, y no altera inventario. Faltan integración E2E real del nuevo módulo y aprobación de vidas útiles/tratamiento contable/tributario. |
| Facturación electrónica | **Preparación parcial; emisión bloqueada** | Preflight comercial no fiscal y separación explícita de documentos internos. | XML oficial completo, firma, adaptador SEE/OSE, CDR, reintentos, comunicaciones de baja, QR/PDF fiscal y guías fiscales no están verificados. No habilitar hasta validar artefactos y reglas oficiales vigentes de SUNAT. |
| Reportes y exportaciones | **Parcial** | CSV de inventario, servicios, documentos comerciales, compras, saldos, antigüedad y fabricación; balanza contable preliminar. | Analítica de margen/estados definitivos y reportes consolidados dependen de descuentos, valoraciones y ledger final. Las cifras preliminares no son estados oficiales. |
| Administración SaaS | **Implementada para gestión manual; parcial como servicio comercial** | Portal plataforma, planes, trial, activación/renovación manual, límites en backend, lectura al vencer, auditoría e invitaciones de empresa; PlataformaApiTest, SuscripcionesSaasTest, InvitacionesEmpresaTest, E2E real de plataforma. | Pasarela y cobros automáticos requieren proveedor/credenciales. No se elimina información por vencimiento. |
| Seguridad, rendimiento y producción | **Base técnica implementada; operación productiva pendiente** | Aislamiento por empresa, Sanctum, Teams, políticas/permisos, protección último administrador, throttling, migraciones y CI. 14 pruebas E2E reales no-plataforma en lote serial y 1 E2E del portal de plataforma en corrida separada; faltan E2E MariaDB específicas de activos fijos, solicitudes e invitaciones. | Aceptación del propietario, lector de pantalla, revisión de privacidad/retención, TLS/dominio/secretos, monitoreo, RPO/RTO, respaldo/restauración cifrados y despliegue externo. |

## Bloques incorporados en este cierre

- **Solicitudes de compra:** API, permisos, UI, migración y pruebas. Convertir una solicitud aprobada crea una orden en borrador de forma idempotente; no registra recepción, stock ni CxP.
- **Invitaciones:** token aleatorio de un uso almacenado como hash, vencimiento, revocación, membresía/rol y límites; UI para administrar y aceptar. Se exige que el correo entregue fuera del repositorio. No delega administrador a gestores.
- **Activos fijos:** API, permisos por rol, UI, historial e idempotencia. La simulación es matemática y preliminar.
- Las migraciones nuevas de activos, solicitudes, invitaciones y permisos se ejecutaron en MariaDB local después de validar esquema y respaldo.

## Integración y bases

- PHP oficial: D:\tools\php83\php.exe 8.3.37; MariaDB local XAMPP 10.4.32.
- camdix_erp: **97 migraciones Ran / 0 Pending**, 145 tablas. Antes del DDL, el backup fue identificado por SHA-256 y su restauración cotejó los conteos exactos de cada tabla. Los datos previos se clasificaron por conteos agregados: cero usuarios, PAT, empresas y terceros; filas solo en migraciones, permisos, planes/configuración.
- Esquemas sintéticos nuevos camdix_erp_release_test_20261224_191500 y camdix_erp_concurrency_test_20261224_193000: 97 migraciones Ran y 145 tablas cada uno. El segundo retiene fixtures ficticios de E2E y concurrencia; no limpiar ni reutilizar para datos reales.
- E2E reales React–Laravel–MariaDB: 14/14 E2E reales no-plataforma pasaron serialmente y el portal SaaS pasó 1/1 por separado. El primer intento de 2 workers produjo tres 429 por throttle compartido; los reintentos seriales usaron CACHE_STORE=array para el servidor local, sin cambiar límites de producción.
- SQLite verifica reglas de negocio y rollback, no concurrencia InnoDB. La evidencia InnoDB proviene de dos conexiones/procesos reales.
- Etiqueta v0.1.0-rc.1 se conserva como histórica; no certifica el estado presente.

## Indicadores separados

| Indicador | Estado actual |
|---|---|
| A. Programación funcional | Amplia cobertura. **No está al 100%**: las brechas por módulo arriba aún incluyen código faltante además de validaciones. |
| B. Integración técnica | MariaDB local: 97 Ran, 0 Pending; 14 E2E reales no-plataforma y 1 E2E SaaS en corrida separada. Falta E2E MariaDB específica para activos/solicitudes/invitaciones. Suite backend 565/565 (7,203 aserciones), Playwright mock 228 pasaron/15 opt-in omitidas, frontend unitario 26/26; Pint, ESLint, Vite build y git diff --check pasaron. |
| C. Validación contable/tributaria | Pendiente para PCGE/mapeos, WIP, recepción valorizada, liquidaciones y comprobantes fiscales. |
| D. Aceptación del usuario | Pendiente; queda para el recorrido paso a paso con el usuario. |
| E. Preparación para producción | Pendiente; este trabajo es local y no se desplegó. |
