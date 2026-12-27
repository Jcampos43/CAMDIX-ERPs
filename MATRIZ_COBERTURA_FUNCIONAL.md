# Matriz funcional de CAMDIX ERP

**Corte técnico RC3:** 2026-12-27. `camdix_erp`, `camdix_erp_demo_20261216_d4388109` y `camdix_erp_demo_rc3_e2e_20261226_204529_c55479da`: **123 Ran / 0 Pending** cada uno, verificado con Artisan y PHP 8.3.37. Los respaldos DPAPI se restauraron/verificaron en esquemas separados. La matriz separa programación, integración, aprobación profesional, aceptación y producción.

## Cobertura por módulo

El desglose módulo por módulo de pendientes, categorías A–F, decisiones, ejemplos, componentes, esfuerzo y aceptación está en `PENDIENTES_PARA_100.md`.

| Módulo | Estado técnico | Evidencia en código y pruebas | Faltantes programables / condiciones |
|---|---|---|---|
| Identidad, empresas, sucursales y miembros | **Implementado en el alcance actual** | Sanctum por PAT, empresa activa por token, middleware de contexto, aislamiento, membresías, roles Teams; AuthTest, EmpresaApiTest, SucursalApiTest, UsuariosEmpresaApiTest, ApiRouteMiddlewareTest. | E2E del flujo de invitación de cuenta nueva sobre correo real depende de proveedor SMTP y buzón de pruebas; la aceptación de lector de pantalla es manual. |
| Roles y permisos por empresa | **Implementado para el catálogo vigente** | Spatie Teams con empresa_id, can(), catálogo por rol, delegación y protección del último administrador; RolesApiTest, CatalogoRolesTest, ProteccionAdministradorTest, SpatieTeamsContextTest. | Prueba de carrera del último administrador ya existe sobre InnoDB; seguir ejecutándola solo en esquemas aislados y conservar fixtures. No existe rol/plataforma delegado al catálogo empresarial. |
| Maestros y configuración | **Implementado para las necesidades empresariales presentes** | Terceros, productos/servicios, categorías, unidades, almacenes, sucursales, parámetros y series; Feature CRUD y E2E comerciales/inventario. | Fuentes tributarias/catálogos fiscales completos necesitan validación oficial; no inferir código SUNAT por formato. |
| Comercial | **Parcial** | Cotizaciones, pedidos, despachos, entregas de servicios, listas de precios, descuentos, cantidades bonificadas separadas de cobrables, documentos comerciales no fiscales, CxC, devoluciones, notas de crédito y débito internas con reversión; `VentasApiTest`, `CotizacionesApiTest`, `DocumentosFinancierosVentaApiTest`. | Factura/boleta fiscal y documentos fiscales de bonificación requieren artefactos y validación SUNAT. La bonificación actual es una condición comercial interna no fiscal. |
| Compras | **Operativa; reconocimiento de deuda separado** | Solicitudes borrador→enviada→aprobada/rechazada→orden borrador, órdenes, recepciones, facturas de proveedor, devoluciones y pagos; anticipos como pagos no aplicados que se pueden aplicar idempotentemente al confirmar CxP. La anulación de borrador de factura es idempotente y append-only; Feature `FacturasProveedorApiTest` y E2E real dirigida actualizada. | La CxP nace solo al confirmar factura. No hay expediente separado de anticipos porque el flujo actual conserva pago, proveedor y aplicación a documentos; un cambio requiere una definición funcional distinta. |
| Almacenes e inventario | **Parcial; replay retroactivo versionado implementado e instalado** | Kardex físico/valorizado por versión activa; orden determinista por fecha efectiva + ID; recálculo de promedio móvil; simulación, diferencias, hash e idempotencia; saldo negativo, periodos cerrados, lotes/series/vencimientos e impactos sin mutación de documentos profesionales. Historial y detalle API paginados, tenant-scoped y visibles en UI; Feature, E2E real y carrera MariaDB/InnoDB separados. | El replay no modifica asientos ni snapshots de fabricación. `camdix_erp` ya tiene las dos migraciones aplicadas; aceptación manual permanece pendiente.
| Fabricación | **Parcial; valuación definitiva bloqueada** | Fórmulas versionadas, órdenes, reservas, consumo real, mermas, avances/reversiones y snapshots versionados de simulación de costo/WIP con entradas, hash e idempotencia. Los reportes de materiales ahora comparan cantidades por material/unidad y sus diferencias, sin sumar unidades incompatibles; `SimulacionCostoProduccionServiceTest`, `OrdenesProduccionPlanificacionApiTest`, `ReporteFabricacionOperativaTest` y E2E dirigida. | Recepción valorizada, WIP liquidado, costo y variaciones no se contabilizan hasta aprobación profesional de política, capacidad y reglas. |
| Importaciones | **Operativa en gestión documental y cálculo preliminar** | Expedientes, enlaces a órdenes/recepciones, eventos inmutables, gastos, adjuntos privados de gasto y expediente, reparto preliminar por cantidad/valor/peso/volumen, simulaciones versionadas e idempotentes; `SeguimientoImportacionApiTest`, `PoliticaContableApiTest`, `laravel-contabilidad-importaciones-preliminares.spec.js`. Migración de adjuntos generales aplicada en MariaDB. | Capitalizar costos, reconocer tributos/tipo de cambio y crear CxP final requieren política profesional y evidencia externa; las simulaciones no alteran existencias ni asientos. |
| Tesorería, CxC y CxP | **Parcial, cobertura operativa extensa** | Cuotas, cobros/pagos parciales y multdocumento, anticipos, reembolsos, caja, bancos, conciliación, transferencias FX, reporte operativo de diferencias por fuente y letras vinculadas a cuotas; `ReporteDiferenciasCambioOperativoTest`. | Diferencias cambiarias operativas no se publican en un mayor general; integración contable final requiere aprobación profesional. |
| Contabilidad | **Preliminar; posting definitivo bloqueado** | Cuentas, períodos y vouchers borrador; cancelación con motivo/auditoría append-only; reapertura de período auditada, idempotente y transaccional; reglas/simulaciones. Se añadió `GET /api/contabilidad/reportes/libro-simulado` para diario, mayor y balanza desde snapshots elegidos, separados por moneda y explícitamente no oficiales. `LibroSimuladoContableApiTest`; no publica asientos. | PCGE/mapeos, mayor oficial, cierres y estados definitivos requieren aprobación profesional. Los períodos y comprobantes aquí son preliminares y no pueden usarse como ledger oficial. |
| Activos fijos | **Implementado como registro y simulación preliminar** | Alta, consulta, edición descriptiva, transferencias, baja/reversión auditadas, políticas versionadas, depreciación lineal/saldo decreciente configurable y simulación paginada de cartera por fecha con política vigente; `ActivosFijosApiTest` y `activos-fijos.spec.js`. | No contabiliza depreciación, baja ni compra, y no altera inventario. Falta aprobación profesional de vidas útiles, método y tratamiento contable/tributario. Las migraciones de activos quedaron aplicadas en la base principal. |
| Facturación electrónica | **Preparación estructural ampliada; emisión bloqueada** | Documento comercial no fiscal, preflight de solo lectura y simulación CPE local. Invoice se valida con 14 XSD del paquete SUNAT SFS 2.8; CreditNote/DebitNote con XSD OASIS UBL 2.1, cargados en memoria con checksums. El historial de prueba conserva hashes/metadatos sintéticos tenant-scoped, usa firma detached ficticia e idempotencia; panel en ficha comercial se habilita solo con flag y allowlist explícitos. Los intentos se procesan en un job `ShouldQueue` después del commit, con guard, scope empresarial, reintentos y no-op idempotente. El worker se probó en SQLite aislada. | No se genera XML desde snapshots porque los documentos son `comercial_no_fiscal` y faltan perfil fiscal, serie/correlativo fiscal, identidades obligatorias y mapeos/códigos tributarios oficiales. No implementa XMLDSig/XAdES, CDR ni envío. La validación estructural no valida perfil SUNAT, reglas/catálogos, impuestos ni aceptación. Emisión real sigue apagada. |
| Reportes y exportaciones | **Parcial, superficies nuevas implementadas** | JSON paginado + CSV integral para ventas por cliente, solicitante operativo, producto y sucursal; compras por proveedor/producto; pendientes de despacho/recepción/servicio; flujo de tesorería; rotación/reposición por cantidades y CSV de simulación de depreciación de activos. Cada agregado separa monedas, expone periodo/corte, fuente y naturaleza operativa/preliminar, mantiene permisos por fuente, aislamiento `empresa_actual` y neutraliza fórmulas. La reposición resta reservas activas de la existencia física; se limita a corte de hoy porque no hay historial temporal de reservas. Pruebas `ReportesApiTest`, `AlmacenesApiTest` y `ActivosFijosApiTest` dirigidas. | Margen, costo/valoración, cartera e informes contables oficiales siguen sujetos a fuente/definición aprobada. Notas de débito sin desglose no se prorratean por producto/sucursal. La simulación de depreciación y los reportes operativos no son resultados oficiales. |
| Administración SaaS | **Gestión manual y simulación local; cobro real bloqueado** | Portal, planes/trial, activación/renovación manual, límites backend, lectura al vencer, auditoría/invitaciones; simulador HMAC/idempotente de webhook, cancelación y renovación desde interfaz de plataforma. Pruebas de simulador/contratos **20 / 115**; Playwright de portal **10 / 10** (corridas dirigidas del agente). | El simulador requiere configuración local explícita y lista de empresas; no está disponible contra `camdix_erp`. No hay cobros reales ni proveedor. Precios e impuestos comerciales siguen configurables, sin tarifa definitiva. |
| Seguridad, rendimiento y producción | **Controles locales verificados; preparación productiva pendiente** | Aislamiento por empresa, Sanctum, Teams, autorización, protección último administrador, throttling, CI y pruebas E2E reales con InnoDB. La nueva prueba de caja demuestra serialización de la competencia entre apertura y desactivación con dos conexiones HTTP/DB. | Aceptación del propietario, revisión manual con lector de pantalla, entrega E2E de invitaciones con buzón de prueba, políticas de privacidad/retención, TLS/dominio/secretos, monitoreo, RPO/RTO y despliegue externo. |

## Bloques incorporados en este cierre

### 2026-12-26 — reportes, libro simulado, SaaS y CPE de prueba

- Los reportes comerciales añadieron dimensiones de cliente, solicitante operativo, producto y sucursal, con periodo/moneda y exportación CSV completa; también pendientes operativos y flujo de tesorería con fuente/permiso por tipo. El neto por cliente/solicitante agrega notas de crédito y débito vigentes. Sin desglose por línea, el débito se declara no asignado a producto/sucursal. Los servicios atendidos se mantienen aparte de sucursales físicas.
- Contabilidad añadió solo una representación hipotética de snapshots seleccionados para diario/mayor/balanza; no crea ledger, no añade saldos iniciales y no publica vouchers.
- SaaS añadió eventos de prueba HMAC, renovaciones/cancelaciones idempotentes, historial de prueba y allowlist de empresa cerrada por defecto; no contacta pasarela ni cobra.
- CPE añadió historial sintético, firma detached temporal y UI independiente integrada en la ficha del documento. El guard rechaza la base `camdix_erp`; la allowlist de empresas está vacía por defecto. El XML/clave/certificado/firmas/CDR no quedan persistidos; adaptador y reintentos son sintéticos.
- La simulación CPE se encola después del commit con un job idempotente que vuelve a validar el guard local, la allowlist, el documento y la membresía del usuario; se consumió una vez mediante la cola database en SQLite `:memory:`. No acredita worker/cola MariaDB. No se construye XML fiscal: completar los datos faltantes exigiría perfil/mapeos y snapshots validados por emisor/documento.
- Reportes añadidos: compras por proveedor/producto; rotación física por salidas y promedio simple de aperturas/cierres; reposición por disponible físico menos reservas; y descarga completa CSV de simulación de depreciación. El reporte de reposición acepta solo `fecha_corte` de hoy debido a que reservas son estado actual, no historial por fecha. Los valores se presentan por moneda y con etiqueta operativa/preliminar.
- Readiness `/ready` separado de `/up`: comprueba DB, lectura de cache, acceso local a storage y presencia de la tabla queue database sin consumir jobs; responde solamente estado genérico. No prueba un worker vivo ni un recorrido MariaDB.
- Nuevas migraciones pendientes, no ejecutadas: `2026_12_26_110000_add_sucursal_snapshot_to_almacenes_y_despachos.php`, `2026_12_26_120000_add_cancelacion_and_create_saas_simulator_events.php`, `2026_12_26_140000_create_cpe_test_history_tables.php`. `migrate:status` confirmó **119 Ran / 3 Pending** en `camdix_erp`. Sin DDL aplicado.
- Mailpit está en compose loopback-only, sin relay; `frontend/e2e/laravel-mailpit-journeys.spec.js` cubre invitación/recuperación sintéticas pero no se ejecutó porque Docker daemon no estaba disponible. No se enviaron correos.

- **Solicitudes de compra:** API, permisos, UI, migración y pruebas. Convertir una solicitud aprobada crea una orden en borrador de forma idempotente; no registra recepción, stock ni CxP.
- **Invitaciones:** token aleatorio de un uso almacenado como hash, vencimiento, revocación, membresía/rol y límites; UI para administrar y aceptar. Se exige que el correo entregue fuera del repositorio. No delega administrador a gestores.
- **Activos fijos:** API, permisos por rol, UI, historial e idempotencia. La simulación es matemática y preliminar.
- Las migraciones nuevas de activos, solicitudes, invitaciones y permisos se ejecutaron en MariaDB local después de validar esquema y respaldo.

## Integración y bases

- PHP oficial: D:\tools\php83\php.exe 8.3.37; MariaDB local XAMPP 10.4.32.
- `camdix_erp`: **119 Ran / 3 Pending**. Las tres migraciones recientes de sucursal, simulador SaaS e historial CPE aún no se aplican; no se ejecutó DDL durante este cierre. El respaldo DPAPI y la restauración previa al replay se detallan en la sección de instalación local al final de este documento.
- Esquemas locales aislados conservados: `camdix_restoreverify_anulaciones_20261225_3837eaa5` (restauracion pre-migracion, 115 Ran); `camdix_erp_e2e_20261225_a917c2e4` (117 Ran); `camdix_erp_concurrency_test_20261225_a917c2e4` (117 Ran, fixtures ficticios y E2E). No limpiar ni reutilizar con datos reales.
- E2E reales React-Laravel-MariaDB: **20/20 casos aprobados** en ocho tandas seriales contra `camdix_erp_concurrency_test_20261225_a917c2e4`, por el throttle real de registro; se usaron dos servidores para los casos concurrentes y `--trace=off`. No se altero el throttle ni se apunto a `camdix_erp`.
- PHP 8.3.37: suite backend completa **664/664 (8,500 aserciones)**; frontend unitario **26/26**. Playwright UI general previo **241 aprobados / 20 opt-in omitidos / 1 flaky que paso al repetir**; ademas los 20 casos reales de MariaDB opt-in aprobaron 20/20 en ocho tandas seriales. No se modifico codigo fuente en esta validacion; `git diff --check` pasa.
- Etiqueta v0.1.0-rc.1 se conserva como histórica; no certifica el estado presente.

## Indicadores separados

| Indicador | Estado actual |
|---|---|
| A. Programación funcional | Amplia cobertura. **No está al 100%**: las brechas por módulo arriba aún incluyen código faltante además de validaciones. |
| B. Integración técnica | Tres bases locales **123 Ran / 0 Pending**; suite PHPUnit **735/735 (9,262 aserciones)**; 7/7 escenarios E2E Laravel/MariaDB aislada; frontend unitario **26/26**; Playwright general **245 aprobadas / 25 optativas omitidas**. ESLint, build, Pint y `git diff --check` aprobados. Los respaldos locales se restauraron y cotejaron por tabla.
| C. Validación contable/tributaria | Pendiente para PCGE/mapeos, WIP, recepción valorizada, liquidaciones y comprobantes fiscales. |
| D. Aceptación del usuario | Pendiente; queda para el recorrido paso a paso con el usuario. |
| E. Preparación para producción | Pendiente; este trabajo es local y no se desplegó. |

### Cobertura de programación revisada para RC3

Estos porcentajes son aproximaciones de alcance programable entregado, con evidencia de código/API/UI y pruebas donde ya existen. No equivalen a porcentaje global, aceptación del usuario, integración real de cada flujo ni aprobación profesional.

| Módulo | Programación aproximada |
|---|---:|
| Identidad, empresas, sucursales y miembros | 92% |
| Roles y permisos por empresa | 95% |
| Maestros y configuración | 90% |
| Comercial | 84% |
| Compras | 83% |
| Almacenes e inventario | 98% |
| Fabricación | 72% |
| Importaciones | 94% |
| Tesorería, CxC y CxP | 88% |
| Contabilidad | 78% |
| Activos fijos | 84% |
| Facturación electrónica | **Preparación estructural ampliada; emisión bloqueada** | Documento comercial no fiscal y preflight de solo lectura. Invoice se valida con 14 XSD fijados del paquete oficial SUNAT SFS 2.8; CreditNote y DebitNote con XSD normativos UBL 2.1 OASIS y dependencias locales con checksum. Cargas en memoria, límite 5 MB, DTD/ENTITY rechazados, UI/API no persisten ni emiten. Feature **20/20, 380 aserciones** y E2E UI dirigida **1/1**. | La validación XSD genérica no valida perfil SUNAT, catálogos, firma, elegibilidad, impuestos ni CDR. Emisión, transmisión, reintentos fiscales y guías fiscales siguen pendientes de artefactos oficiales íntegros, reglas verificadas y revisión tributaria. No asumir cumplimiento por usar UBL 2.1.
| Reportes y exportaciones | 76% |
| Administración SaaS | 80% |
| Seguridad, rendimiento y producción | 75% |

Las cifras de programación siguen siendo aproximaciones al alcance completo del módulo; no se calculan a partir del número de pruebas. En el corte RC3 se cotejaron contra las brechas y evidencias ya listadas. Esta etapa corrigió compatibilidad y rendimiento en reportes y SaaS y añadió infraestructura local de pruebas, pero no introdujo un flujo de negocio nuevo completo que justificara subir un porcentaje de programación; por eso los valores por módulo permanecen iguales. Un porcentaje menor a 100 puede incluir código faltante o una operación bloqueada por política profesional, artefacto oficial, proveedor, aceptación o infraestructura. Integración, validación profesional, aceptación y producción se miden por separado.

## Clasificación de brechas tras revisar los módulos

- **Dependientes de aprobación profesional:** posting y ledger PCGE, estados/cierres oficiales, recepción valorizada/WIP/liquidación de fabricación, y capitalización definitiva de costos de importación.
- **Dependientes de validación tributaria y evidencia oficial:** perfil SUNAT, catálogos/reglas, firmas/certificados, CDR, transmisión, reintentos fiscales y guías fiscales. La validación XSD genérica ya implementada no reemplaza esa revisión.
- **Dependientes de servicios externos:** entrega real de invitaciones/recuperación por correo y pasarela de suscripción; requieren un proveedor y un entorno aislado configurado.
- **Dependientes de infraestructura/aceptación:** TLS, dominio, secretos, monitoreo, RPO/RTO y despliegue; más aceptación manual de recorridos y lector de pantalla.
- No se identificó otra brecha con contrato de negocio suficiente y completamente independiente de esas condiciones en la matriz vigente. El próximo trabajo debe salir de una nueva especificación verificable o de un defecto reproducible, no de inventar reglas.

## Bloque funcional y de integración — 2026-12-25

- **Compras:** factura de proveedor en borrador puede anularse con motivo; el evento es append-only e idempotente, y la operación rechaza documentos confirmados o ajenos. La migración nueva fue aplicada únicamente al esquema aislado existente. Programación estimada del módulo: **83%**.
- **Contabilidad preliminar:** cancelación idempotente de vouchers borrador y reapertura auditada de períodos; ambas son transaccionales y no crean asientos oficiales. Programación estimada: **78%**.
- **Importaciones:** expedientes permiten adjuntos privados y eventos de seguimiento auditables vinculados a documentos comerciales existentes. No capitalizan costo ni alteran CxP o inventario.
- **Fabricación:** reportes de consumos comparan unidades y cantidades por material; no suman medidas incompatibles. No cambia costo/WIP ni stock valorizado.
- **Tesorería:** se bloquea la desactivación de una caja con sesión abierta. La nueva E2E comprueba serialización en InnoDB con conexiones independientes.
- Pruebas dirigidas tras correcciones: cancelación de factura proveedor **13/13**; E2E real comercial actualizada **1/1**; reapertura/cancelación contable **1/1**; carrera de caja **1/1**; cierres y fabricación reejecutados dirigidos **1/1 cada uno**. La suite PHP completa inicial tuvo 657 aprobadas + 1 expectativa obsoleta, corregida y dirigida; se registra la corrida completa posterior cuando termine.
- Playwright completo: **241 aprobadas, 20 E2E opt-in omitidas, 1 fallo flaky de login**; el caso aprobó al repetirse aislado. La tanda real consolidada de 20 terminó 18/20 inicialmente; los dos casos fallidos por selector/espera aprobaron en reejecución aislada. Por eso no se presenta como 20/20 consolidado.
- Base principal: **115 Ran / 2 Pending** (tabla de anulaciones y grants para roles existentes). Esquema aislado: **117 Ran / 0 Pending**. No se migró la base principal en este bloque.
- No se eleva globalmente a 100%. Posting/valoración contable final, validación SUNAT, aceptación manual y entorno productivo siguen siendo indicadores distintos; también quedan brechas funcionales explícitas en las filas de módulos parciales.

### Fuentes oficiales para el bloque fiscal futuro

- [Guías y manuales CPE SUNAT](https://cpe.sunat.gob.pe/guias-y-manuales): versiones listadas de artefactos de factura, boleta y notas.
- [XSL UBL 2.1 publicado por SUNAT, actualización 2026-11-17](https://cpe.sunat.gob.pe/sites/default/files/2026-11/XSL%20Actualizado%20al%2017112026_2.zip); [XSD publicado, actualización 2022-02-28](https://cpe.sunat.gob.pe/sites/default/files/inline-files/Archivos%20XSD%20%281%29.zip); [reglas CPE XLSX, actualización 2026-12-17](https://cpe.sunat.gob.pe/sites/default/files/2026-12/AjustesValidacionesCPEv20261217.xlsx).
- [Cambios SUNAT para 2027](https://cpe.sunat.gob.pe/cambios-para-2027) y [Resolución 000048-2026/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2026/000048-2026.pdf), modificada en fechas por [Resolución 000143-2026/SUNAT](https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf). No tratar los artefactos enlazados como validados hasta descargar, fijar checksum y probarlos contra escenarios controlados.

## Bloque técnico adicional — 2026-12-24

- **Activos fijos:** se añadió la tasa periódica explícita para simulación de saldo decreciente. La salida descuenta como máximo la base depreciable y conserva el residual; continúa siendo escenario preliminar, no asiento ni movimiento real.
- **Importaciones:** catálogo y API admiten peso unitario en kg y volumen unitario en m³ solo para productos. La distribución calcula y conserva snapshots físicos por línea recibida; rechaza referencias ausentes, medición faltante o suma nula. No convierte costos a inventario ni CxP.
- **Contabilidad:** las reglas pendientes de aprobación pueden producir snapshots hipotéticos con importe y fecha de supuesto, cuentas actuales, versión y hashes. Idempotencia y bloqueo por empresa protegen escritura concurrente. No se activa una regla ni se crea voucher/asiento.
- Migraciones aditivas nuevas: `2026_12_24_231500_add_tasa_periodica_porcentaje_to_politicas_depreciacion_activos.php`, `2026_12_24_232000_add_bases_fisicas_a_productos_y_distribuciones_importacion.php`, `2026_12_24_232000_create_simulaciones_integracion_contable_preliminares_table.php`. No se ejecutaron en MariaDB.
- Pruebas dirigidas verificadas: 67 Feature (879 aserciones); 3 E2E/mock dirigidas reportadas por agentes; frontend unitario 26/26; ESLint, Pint y build pasan. La prueba de concurrencia de cancelación de fabricación encontró un defecto en la detección del lock waiter; el coordinador se ajustó para consultar `INNODB_LOCK_WAITS`, pendiente de una corrida real en el esquema aislado existente.
- Los módulos y bloqueos externos conservan su estado; este bloque no cierra el ledger, producción valorizada, emisión fiscal, aceptación manual ni preparación productiva.

## Bloques incorporados - 2026-12-24 (cierre tardío)

- **Cierres de inventario:** snapshot por período finalizado derivado del último movimiento por combinación almacén/producto, hash SHA-256, versiones históricas, historial de cierre/reapertura, motivo obligatorio, permisos, API aislada por empresa y pantalla React. No modifica Kardex ni genera asientos.
- **Letras CxC/CxP:** registro idempotente vinculado a una cuota cuyo importe debe coincidir con su saldo; aceptar, protestar y anular agregan eventos auditables. No crea deuda, cobro, pago ni movimiento de caja.
- **Importación:** reparto preliminar de gastos por cantidad o valor recibido en moneda original, con snapshots y redondeo determinista. No capitaliza, convierte moneda ni altera existencias o CxP.
- **Recuperación de contraseña:** endpoints con throttling y respuesta neutra, enlace frontend de un uso, validación fuerte, revocación de PAT y pruebas con mailer de pruebas/Notification fake; ningún correo real enviado.
- Las 5 migraciones aditivas del bloque pasaron `migrate --pretend` y se ejecutaron solo en `camdix_erp_release_test_20261224_191500` después de confirmar cero usuarios, PAT, empresas, terceros, tokens de recuperación y operadores de plataforma. Se generó el respaldo `D:\CAMDIX-ERP\backups\camdix_erp_release_test_pre_bloque_20261224_145509.sql`, se verificó SHA-256 y restauración en el esquema separado `camdix_restoreverify_release_test_20261224_145900`. El esquema release quedó con 102 migraciones Ran y 0 Pending; `camdix_erp` no se modificó.
- Evidencia: 40 pruebas Feature/325 aserciones dirigidas al bloque, 5 Playwright E2E de UI con API simulada, 26 pruebas frontend, ESLint, Vite build y Pint. La prueba de cierre pasó 1/1 contra MariaDB aislada; la E2E integral real de Laravel pasó 1/1 e incluyó compra, importación con reparto por valor, venta, obligaciones, letra por cobrar, cobranza y conciliación.

## Bloque posterior verificado — 2026-12-24

- **Nota de débito comercial interna:** API, modelo y reversión append-only. Añade un vencimiento a la cuenta existente, conserva moneda/tipo de cambio y no genera una segunda deuda base ni comprobante fiscal. Incluye UI, pruebas de servicio y recorrido real E2E.
- **Liquidación preliminar de importación:** snapshots versionados e inmutables por embarque, desglose por moneda, costos distribuidos/no distribuidos e inconsistencias; sin capitalizar stock, crear CxP ni contabilizar. Incluye API, UI y pruebas.
- **Cierre de períodos de inventario:** comprobación común que rechaza movimientos con fecha efectiva en períodos cerrados; reapertura auditada rehabilita operaciones. Incluye API/UI y E2E real.
- La migración de notas de débito quedó **Pending en `camdix_erp`** y `Ran` solamente en `camdix_erp_release_test_20261224_191500`; el esquema de prueba quedó en **104 Ran / 0 Pending**. No se modificó la base principal en este bloque.
- Evidencia consolidada: PHPUnit **595/595, 7,478 aserciones**; frontend unitario **26/26**; E2E mock dirigidas **2/2**; `laravel-integration.spec.js` real pasó tras incorporar alta y reversión de nota de débito. El build Vite pasó; ESLint/Pint y el cierre de calidad se vuelven a ejecutar después de integrar las tareas actuales.
- **Programación todavía incompleta:** centros de costo integrados a comprobantes, fabricación valorizada/WIP, más operaciones de importación, estados y cierres contables, componentes fiscales dependientes de artefactos oficiales, y otras brechas marcadas en las filas superiores. Mantener los bloqueos contables/fiscales.

## Bloque integrado de cierres, centros de costo y simulación de producción — 2026-12-24

- Se completó el guard de períodos cerrados en los puntos de entrada y salida de inventario. El cierre/reapertura conserva snapshot, hash y eventos; no cambia Kardex ni contabiliza.
- Se agregaron centros de costo empresariales al comprobante contable borrador. La línea conserva el snapshot de código/nombre, sin publicar un asiento.
- Fabricación ahora persiste simulaciones preliminares versionadas de costo/WIP por orden, con idempotencia, huellas de solicitud/snapshot e historial. No recibe producto terminado, no cambia inventario y no crea asientos.
- Migraciones aditivas nuevas pendientes en MariaDB aislada: centros de costo, permisos y snapshots de producción. `migrate:status` reportó **104 Ran / 3 Pending** en `camdix_erp_release_test_20261224_191500`; `migrate --pretend` revisó el SQL. No se ejecutó migración real ni se alteró `camdix_erp`.
- Evidencia del bloque: PHPUnit dirigida **93/93, 2,568 aserciones**; suite completa **605/605, 7,612 aserciones**; frontend unitario **26/26**; Playwright **234 aprobadas, 18 omitidas** (E2E reales opt-in sin ejecutar en esta corrida); ESLint, Vite build y Pint pasaron.
- La cobertura estimada sube únicamente en los módulos con cambios evidenciados: comercial 80%, inventario 94%, fabricación 70%, importaciones 84%, tesorería 86% y contabilidad 62%. Son estimaciones de programación, no aceptación ni validación profesional.
- Pendientes: la concurrencia MariaDB de las nuevas simulaciones no se probó; faltan otras operaciones de inventario/comercial/tesorería, ledger y estados contables, componentes fiscales sujetos a artefactos oficiales, y la migración local autorizada con su preflight/restauración segura.

## Bloque de bonificaciones comerciales y diferencias de cambio — 2026-12-24

- Comercial separa cantidad física, cobrable y bonificada en cotizaciones/pedidos, despachos, servicios, devoluciones y reversiones. Las unidades gratuitas mantienen movimiento físico, pero no facturación/CxC; las notas de crédito internas solo reconocen unidades cobrables que ya fueron facturadas. El permiso de descuento existente gobierna la edición de bonificaciones.
- Tesorería y reportes incluyen `/api/reportes/diferencias-cambio-operativas` y exportación CSV; muestra aplicaciones/reversiones de CxC/CxP y transferencias con visibilidad por permiso de fuente. Está clasificado como operativo no contable.
- Evidencia dirigida: PHPUnit **48/48 pruebas, 2,204 aserciones** para ventas/cotizaciones/documentos financieros; `ReporteDiferenciasCambioOperativoTest` **3/3**. Suite PHP consolidada: **614/614, 7,776 aserciones**; frontend **26/26**; Playwright **237/237 aprobadas, 18 omitidas de 255**, incluyendo las E2E UI de bonificaciones y diferencias de cambio. Las 18 omitidas son integraciones reales opt-in contra MariaDB.
- Migración nueva `2026_12_24_230000_add_cantidades_bonificadas_a_ventas.php`, aditiva y no ejecutada en MariaDB. Falta preflight/restauración segura del destino aislado y E2E MariaDB con este esquema.
- Indicadores aproximados: Comercial **84%**, Tesorería/CxC/CxP **88%**, Reportes **74%**. No equivalen a aceptación funcional ni validación contable/tributaria.
- Pendientes principales: operaciones físicas/comerciales adicionales, ledger y reportes contables, contabilización de fabricación/importación e integraciones fiscales oficiales.

## Verificacion consolidada del bloque - 2026-12-24

- La programacion de activos fijos agrega una tasa periodica configurable para la simulacion de saldo decreciente; no contabiliza ni cambia existencias.
- Importaciones permite distribuir preliminarmente por peso y volumen con medidas de producto explicitas, instantaneas por linea y rechazo de datos incompletos.
- Contabilidad permite simular reglas pendientes con snapshots hipoteticos e idempotentes; no publica reglas, vouchers ni asientos.
- La demo ficticia incluye el producto fisico con kg/m3 y escenarios de depreciacion/regla contable; el seeder lo valida y no sobrescribe una definicion reservada modificada.
- Evidencia de cierre: PHPUnit 628/628, 7,958 aserciones; Playwright 238 pasaron y 18 opt-in omitidas, mas E2E real de concurrencia 1/1 en MariaDB aislada; frontend unitario 26/26; Pint, ESLint y build Vite pasaron.
- Tres migraciones aditivas nuevas siguen pendientes de ejecucion en MariaDB. No se aplicaron. La conexion aislada de integracion conserva 97 Ran / 14 Pending; entre ellas estan estas tres migraciones.
- Cobertura aproximada actualizada: Importaciones 91%, Contabilidad 69%, Activos fijos 82%. No implica 100% funcional, validacion profesional, aceptacion manual ni preparacion productiva.
- La correccion del coordinador de concurrencia ya tiene evidencia real MariaDB/InnoDB; la corrida general aun omite los E2E opt-in que requieren conexion configurada.

## Politicas preliminares de costo de produccion - 2026-12-24

- La politica empresarial ahora guarda versiones borrador de los escenarios de absorcion, capacidad normal para costos fijos, clasificacion de mermas, declaracion WIP y revision de variaciones.
- La sensibilidad de costeo variable, asignacion por actividad real, exclusion de merma normal y comparacion contra estandar se etiqueta solo para analisis. Ninguna opcion constituye politica contable aprobada.
- La previsualizacion usa la configuracion versionada, guarda su snapshot y corrige el pool: acumula costos fijos/anormales antes de separar lo no asignable o excluido. WIP cero rechaza importes WIP declarados; comparaciones de estandar no aplican ajustes.
- Siempre devuelve `apta_para_inventario=false`, `contabilizacion_definitiva_habilitada=false`, `asiento_generado=false` e `inventario_actualizado=false`.
- Evidencia dirigida del bloque: 50 pruebas y 590 aserciones; Playwright especifica 1/1; pruebas frontend 26/26, ESLint, Vite build y Pint aprobados. Suite backend completa y Playwright de dashboard estan en cierre integrado.
- No se requiere migracion. Cobertura aproximada actualizada: Fabricacion 72%, Contabilidad 70%; son estimaciones, no aceptacion ni aprobacion profesional.

## Políticas preliminares de importación - 2026-12-24

- Se agregaron a la configuración empresarial versionada: base de distribución predeterminada y bases habilitadas; conceptos directos configurables; escenario de tributo no recuperable; almacenamiento necesario antes de una etapa posterior; y tratamiento analítico de otros costos.
- Tributos recuperables permanecen excluidos y el tipo de cambio se conserva como snapshot histórico de la fecha de reconocimiento. No se permite que el cliente cambie esas dos reglas protegidas.
- La vista previa incluye la versión/configuración utilizada y etiqueta todos los efectos como preliminares. No crea CxP, asiento ni movimiento de inventario, ni capitaliza importes.
- Evidencia: `PoliticaContableApiTest` y `PrevisualizacionCostosContablesTest` dirigidas **14/14, 108 aserciones**; Playwright dirigida **1/1**; suite PHP **634/634, 8,021 aserciones**; frontend unitario **26/26**; ESLint, Vite build, Pint y `git diff --check` aprobados.
- No se creó ni ejecutó migración en este bloque. La política no representa aprobación contable profesional ni permite contabilización definitiva.

### Cierre de verificacion de politica de produccion - 2026-12-24

- Cierre backend posterior a la integracion: **632/632 pruebas y 7,983 aserciones**.
- En `auth-company-dashboard.spec.js`, 197 casos pasaron en la corrida amplia; tres casos con selector ambiguo fallaron y, tras volver el selector exacto, esos mismos tres pasaron. La cobertura del archivo quedo en 200/200 casos verificados, aunque no se repitio el archivo entero.
- Frontend unitario 26/26, ESLint, build Vite, Pint y `git diff --check` pasaron.
- Ninguna migracion nueva para la politica; posting definitivo y recepcion valorizada siguen bloqueados.

## Evidencia adicional de inventario fisico - 2026-12-24

- Conteos y ajustes ya estaban implementados con captura separada de aprobacion, snapshots de lotes/series, stale-snapshot checks, aislamiento por empresa y guardas de stock/reservas. Esta etapa no los duplica.
- Se completo la consulta por estado, almacen, producto y fechas, mas exportacion CSV integral del historial. El archivo incluye diferencia exacta, responsables y snapshots trazables; exige `inventario.ver` y `reportes.exportar`, usa exclusivamente `empresa_actual` y neutraliza formulas en campos de texto.
- En el corte de ese bloque no se elevó el porcentaje de Almacenes e inventario desde 94%: siguen pendientes las brechas de fecha retroactiva, cierres valorizados/contables sujetos a aprobacion y transicion controlada de saldos historicos sin trazabilidad.
- Evidencia de esta ampliacion: `InventarioApiTest` 26/26 (219 aserciones), `ConteoTrazableInventarioTest` 9/9 (77 aserciones), E2E UI dirigida de filtros/exportacion 1/1, ESLint y build Vite aprobados.

## Cierre de reportes preliminares e inventario/activos — 2026-12-24

- Inventario físico: filtros por fechas, almacén, producto y estado y exportación CSV completa con cantidades, diferencias, responsables y snapshots. Aplica `CsvSeguro`, permisos de lectura/exportación y consulta exclusivamente desde `empresa_actual`; no modifica existencias.
- Activos fijos: simulación paginada de depreciación de cartera por fecha usando la política aplicable más reciente; no guarda depreciación ni genera asientos.
- Contabilidad: presentación preliminar configurable agrupa vouchers en borrador por período/cuenta, separa monedas e importes y exporta CSV. No infiere naturaleza ni saldo, no publica balances oficiales ni genera asientos.
- Evidencia del bloque: PHPUnit **642/642, 8,188 aserciones**; frontend unitario **26/26**; ESLint, Vite build, Pint y `git diff --check` aprobados. E2E UI dirigidas: inventario, activos y presentación financiera **1/1 cada una**. La presentación financiera pasó además **1/1 E2E real** Laravel–React–MariaDB. El conjunto total alcanza 19 pruebas reales únicas en corridas seriales aisladas, no en una sola corrida final consolidada.
- Migraciones: `camdix_restoreverify_cierre_20261224_190922_2` quedó **112 Ran / 0 Pending**. `camdix_erp` permanece **97 Ran / 15 Pending** y no recibió migraciones en este bloque.
- La programación funcional sigue por debajo del 100%. Persisten brechas programables en los módulos parciales, además de la aprobación profesional para posting contable, validación tributaria/SUNAT, aceptación manual y preparación productiva.

## Validación estructural local UBL Invoice 2.1 — 2026-12-25

- API y UI validan en memoria el esquema local UBL Invoice 2.1 para un documento financiero de venta existente. Rechaza DTD/ENTITY, limita archivos a 5 MB, verifica checksums de 14 XSD, no almacena XML ni cambia estados financieros o fiscales.
- Fuente fijada: paquete SUNAT SFS 2.8 (URL y SHA-256 en `backend/resources/sunat/ubl21/manifest.json`), conservando solo los esquemas necesarios. La descarga dedicada de XSD desde SUNAT devolvió HTTP 403.
- Evidencia: PHPUnit **664/664 (8,498 aserciones)**; clase de documentos **17/17 (334)**; Playwright dirigida **1/1**; frontend **26/26**, ESLint, build, Pint, rutas y diff-check aprobados.
- No se añadió migración. Base principal **115 Ran / 2 Pending**; no se ejecutó DDL. Programación fiscal estimada **38%**; emisión sigue bloqueada y XSD no demuestra cumplimiento SUNAT.
- Fecha efectiva retroactiva de inventario permanece como brecha programable condicionada a diseñar replay/versionado del promedio ponderado; no se puede resolver agregando solo un campo sin invalidar snapshots históricos.

## Replay retroactivo y versionado de inventario - 2026-12-26

- La fecha efectiva se registra separada de created_at; las versiones conservan el historial y la asignacion fisica original.
- El calculador ordena por fecha efectiva y luego ID estable, recalcula promedio ponderado movil y rechaza stock negativo en cada paso.
- La simulacion presenta diferencias, impactos comerciales/logisticos/productivos y hash. Aplicar exige ese hash, motivo e idempotency key; bloquea la empresa y publica la version y punteros activos en una transaccion.
- Lectores de Kardex/existencias usan la proyeccion versionada activa. Los periodos cerrados rechazan el cambio hasta una reapertura autorizada; no se reescriben asientos definitivos ni snapshots de fabricacion.
- Evidencia: PHPUnit 685/685 (8,614 aserciones); frontend 26/26; build Vite aprobado; Pint --test y git diff --check aprobados. E2E React-Laravel-MariaDB 1/1 y concurrencia MariaDB/InnoDB con procesos independientes aprobada. Playwright general: 244 aprobadas / 21 omitidas (integraciones reales opt-in; replay real 1/1 y carrera InnoDB se ejecutaron por separado).
- Migraciones nuevas: 2026_12_26_010000_create_versioned_inventory_recalculations y 2026_12_26_090000_grant_inventario_recalculos_permissions. Principal: 117 Ran / 2 Pending; esquema aislado de prueba: 119 Ran / 0 Pending. No ejecutar las pendientes en principal sin el preflight y respaldo restaurable requerido.
- Porcentajes aproximados: inventario 97%. El ERP completo sigue por debajo de 100% de programacion; fabricacion/contabilidad final, integracion tributaria, otros faltantes de la matriz, aceptacion y produccion siguen separados.

## Historial consultable de versiones - 2026-12-26

- GET de historial y detalle requieren Sanctum, contexto validado y permiso de simulación; filtros tenant-scoped; detalle 404 ante IDs de otra empresa.
- La UI presenta versiones activas/parciales/históricas, el actor, motivo, documentos afectados y detalle valorizado paginado, sin mutar snapshots.
- Verificación dirigida: recalculación 14/14 (88 aserciones), UI mock 2/2, E2E real 1/1. La suite completa PHP/Playwright se actualiza al terminar la regresión actual.

## Cierre técnico del historial de recálculos - 2026-12-26

- La consulta del historial y detalle quedó integrada con API, permisos, UI, filtros por producto/almacén/fecha, paginación y respuesta 404 ante identificadores de otra empresa.
- Suite consolidada: PHPUnit **688/688 (8,651 aserciones)**; frontend **26/26**; Playwright **244 aprobadas / 21 omitidas**; E2E real del historial **1/1**; carrera InnoDB de dos procesos aprobada; ESLint, build, Pint y validación Git aprobados.
- La verificación de migraciones confirmó camdix_erp en **117 Ran / 2 Pending** y el esquema aislado camdix_erp_concurrency_test_20261226_recalculo_83c1 en **119 Ran / 0 Pending**. No se aplicó DDL a la base principal.


## Validación estructural UBL de notas - 2026-12-26

- Se añadieron XSD OASIS UBL 2.1 de CreditNote y DebitNote, descargados del release OS oficial. Las 13 dependencias comunes coinciden por SHA-256 con los XSD UBL 2.1 retenidos; manifiesto local verifica 15 assets y checksums raíz fijados en código.
- La API detecta Invoice/CreditNote/DebitNote por raíz y namespace; Invoice conserva su validación específica con SUNAT SFS 2.8. La UI identifica claramente la fuente del esquema. No se persiste XML, no hay generación/transmisión, y emisión fiscal permanece deshabilitada.
- Evidencia dirigida: DocumentosFinancierosVentaApiTest **20/20, 380 aserciones**; Playwright UI **1/1**. Regresión posterior: suite backend **691/691 (8,695 aserciones)**; frontend **26/26**; Playwright **244 aprobadas / 21 omitidas**. Las omitidas requieren servicios o esquemas aislados optativos y no se cuentan como aprobadas. Pint, ESLint, Vite build y `git diff --check` pasaron. MariaDB principal quedó en **119 Ran / 0 Pending** tras instalar el replay.

## Instalación local del replay - 2026-12-26

- Se ejecutaron únicamente las rutas `2026_12_26_010000_create_versioned_inventory_recalculations.php` y `2026_12_26_090000_grant_inventario_recalculos_permissions.php`, después de revisar `migrate --pretend`.
- Se verificó `operaciones_inventario.fecha_efectiva` como `DATETIME NULL`, las tres tablas nuevas, cinco índices de control, nueve claves foráneas y ambos permisos `web` del replay.
- Respaldo DPAPI CurrentUser, sin dump SQL descifrado en disco: `D:\CAMDIX-ERP\backups\camdix_erp_pre_replay_20261226_214113_0ce398b2.sql.dpapi`, SHA-256 cifrado `a2118f6d651e709a30030ca90c3db74db122e631e1f16b653d100e7a1d5a5f97`. El hash del SQL después del roundtrip coincidió; la restauración de lectura se verificó en `camdix_restoreverify_replay_20261226_0ce398b2` con 161 tablas y conteos idénticos (210 filas).

## Actualización de esquema de la demo - 2026-12-26

- Se revisaron las **36** migraciones pendientes en `camdix_erp_demo_20261216_d4388109`; `migrate --pretend` no mostró `DROP`, `TRUNCATE` ni borrados de tablas empresariales.
- Antes de migrar se creó respaldo DPAPI CurrentUser `D:\CAMDIX-ERP\backups\camdix_erp_demo_20261216_d4388109_pre_pending_20261226_215018_994480a8.sql.dpapi`, SHA-256 cifrado `410b95caa72694ef685148fca8cd2f76f2260c1398aa36bbf0031dc92f7ecaf2`. Roundtrip SHA-256 y restauración coincidieron en `camdix_restoreverify_demo_20261226_994480a8`: 125 tablas, 7,881 filas.
- Las 36 migraciones aditivas quedaron aplicadas: demo **119 Ran / 0 Pending**. No se regeneraron credenciales ni se reemplazaron fixtures; el esquema original de verificación se conserva.
## Cierre verificable de reportes y métricas SaaS — 2026-12-26

- Reportes agregados en API y CSV: compras por proveedor/producto; rotación física por salidas de Kardex y reposición por stock físico disponible menos reservas. Reutiliza rutas de reportes existentes; no duplica fabricación, importaciones, cuentas/cartera, tesorería ni activos.
- Semántica de corte: compras admite periodo desde/hasta; dimensiones preservan moneda y filtros proveedor/producto y no suman monedas distintas. Rotación usa salidas del periodo sobre existencias actuales; la reposición usa solo fecha de corte actual porque reservas no guardan historial temporal. Se etiqueta como indicador operativo/preliminar, no costo o resultado oficial.
- La descarga de depreciación exporta únicamente la simulación preliminar; no contabiliza. GET /api/plataforma/indicadores-saas agrega estados de empresa/suscripción y ventanas de vencimiento al corte UTC; no devuelve detalle por empresa ni ingresos/precios.
- Evidencia dirigida consolidada: ReportesApiTest más IndicadoresSaasPlataformaTest: 32/32 y 559 aserciones. AlmacenesApiTest 6/6 y 46 aserciones. PHPUnit completo directo con PHP 8.3.37: 735/735 y 9,262 aserciones.
- Frontend unitario 26/26; Playwright general 245 aprobadas y 22 omitidas (integraciones optativas); ESLint, build Vite, Pint y git diff --check aprobados.
- El wrapper php artisan test alcanzó el límite de memoria del proceso que ejecuta las pruebas; PHPUnit directo con override CLI temporal de 512M completó la misma suite. No se alteró phpunit.xml.
- MariaDB camdix_erp: 119 Ran / 3 Pending. No se ejecutó migración ni DDL. E2E vivo nuevo no fue aprobado: el intento no encontró Laravel en 127.0.0.1:8000; Playwright general usa API simulada. La integración MariaDB de los endpoints nuevos queda pendiente.
- No se recalculan porcentajes de programación con la cantidad de pruebas: las estimaciones previas permanecen como tales. La aceptación manual, aprobación profesional contable, validación tributaria y preparación productiva siguen siendo indicadores separados.

## Evidencia consolidada de la candidata RC3 — 2026-12-27

| Área | Estado/cobertura de este cierre | Evidencia concreta | Límite |
|---|---|---|---|
| Migraciones | Integración local aplicada: 123/123 en las tres bases (0 pendientes) | Migraciones `110000`, `120000`, `140000` y `170000` aparecen como `Ran` en principal, demo y E2E | No implica que todas las funciones estén programadas o aceptadas |
| Reportes | Escenario E2E real aprobado | Reportes de API y navegación React consultados con empresa y permisos en MariaDB aislada | No valida todas las dimensiones/reportes de la matriz |
| CPE | Escenario de historial/idempotencia aprobado en simulación | Estado `aceptado_simulado`, sin CDR fiscal ni emisión real | No equivale a perfil SUNAT validado ni transmisión |
| SaaS | Simulador e indicadores de plataforma aprobados en escenarios seleccionados | Evento local con HMAC, persistencia idempotente e indicadores agregados; sin cargos | No valida pagos ni renovación comercial real |
| Correo | Invitación y recuperación 1/1 por Mailpit local | Mensajes sintéticos y dominio reservado; acceso solo loopback | No valida entrega SMTP externa |
| Contabilidad/importación | Escenarios preliminares aprobados | Presentación financiera e importación/preparación contable en E2E real | Sin publicación de asientos oficiales |
| Backend | Suite completa aprobada | PHPUnit directo con PHP 8.3.37: 735/735, 9,262 aserciones | El wrapper `artisan test` puede no propagar el límite de memoria |
| Frontend | Verificación consolidada aprobada | 26/26 unitarias; Playwright global 245 aprobadas/25 omitidas; ESLint, build Vite, Pint | Las 25 omitidas son integraciones que requieren opt-in/servicios; 7 escenarios reales se ejecutaron aparte y pasaron |

Los porcentajes de programación por módulo existentes se conservan: ninguna de estas comprobaciones parciales justifica marcar módulos al 100%. Indicadores separados: integración local de migraciones 123/123 en las tres bases; 7 escenarios MariaDB E2E optativos aprobados; aceptación del usuario pendiente, contabilidad profesional pendiente, validación tributaria pendiente y preparación productiva externa pendiente.
