# Pendientes para completar CAMDIX ERP

**Corte:** 2026-12-26 (actualización de decisiones y cierre técnico en curso)

**Rama/versión conservadas:** `main`, `v0.1.0-rc.2`

**Fuente de alcance:** `MATRIZ_COBERTURA_FUNCIONAL.md`, contrastada con componentes y pruebas actuales.
**Propósito:** separar trabajo de programación verificable de las decisiones, aprobaciones y pruebas que no puede sustituir el código.

## Cómo interpretar el estado

- Los porcentajes son los publicados por la matriz. Son estimaciones de programación por módulo, no un promedio ni una medida de aceptación.
- Para facturación electrónica, el último porcentaje numérico explícito registrado es **38%**; la fila de estado vigente describe el alcance pero no repite un número. Se conserva esa última estimación y se marca como tal, no se recalcula por intuición.
- «Sin brecha A identificada» significa que la matriz no contiene un contrato independiente que pueda implementarse sin escoger reglas de negocio, contables o fiscales no aprobadas. No significa que el módulo esté completo.
- Los esfuerzos son días-persona de implementación y pruebas después de recibir el insumo indicado. No incluyen esperas de proveedor, revisión profesional ni aceptación del usuario.
- Las rutas marcadas **por crear** son propuestas condicionadas; no existen ni se consideran trabajo iniciado.

## Resultado de clasificación

| Categoría | Estado al corte | Qué falta para cerrarla |
|---|---|---|
| A. Programación pendiente | En este cierre se completaron reportes de ventas, compras, operación de almacén/tesorería y exportación de depreciación simulada; libro diario/mayor/balanza hipotéticos desde snapshots; simulador SaaS; job CPE de prueba idempotente; readiness local. No queda una capacidad A separable que pueda cerrarse con los datos actuales sin suponer reglas fiscales/contables. | Ejecutar la regresión consolidada y registrar resultados. Correo SMTP/Mailpit, XML fiscal desde documentos, posting oficial y cargos reales siguen condicionados a categorías externas o de aprobación; no etiquetarlos como terminados. |
| B. Decisión funcional del propietario | Compras mantiene anticipos como pagos no aplicados y su aplicación posterior, sin entidad duplicada. Las fuentes y alcance del catálogo operativo de reportes están fijados. El simulador SaaS usa precios y límites configurables, sin tarifa comercial definitiva. | Antes de cobrar SaaS, definir precios/moneda, impuestos, prorrateo y cancelación comercial real. Fuentes sin atributos históricos se declaran fuera de desglose, sin inferirlos ni prorratear importes. |
| C. Aprobación contable profesional | PCGE/mapeos por evento, posting y reversión definitiva, libro mayor oficial, cierres/estados oficiales, WIP y recepción valorizada, liquidación/mermas, capitalización de importaciones, depreciación y diferencias de cambio. | Aprobar una política versionada con cuentas, eventos, reconocimiento, redondeo, tolerancias y escenarios antes de cambiar libros o valoraciones oficiales. Las simulaciones pueden probarse con reglas sintéticas. |
| D. Validación normativa y tributaria | Perfil CPE SUNAT aplicable, catálogos y reglas completas, mapeos tributarios, certificado/firma, aceptación/CDR, bajas y GRE. | Versionar artefactos oficiales íntegros y su procedencia/checksum; revisar vigencia y aplicabilidad por emisor/documento con especialista. Un XSD/UBL válido no sustituye esta aceptación. |
| E. Servicios externos e infraestructura | El buzón Mailpit local está configurado, pero Docker daemon no estaba disponible para iniciarlo; SMTP no se ejecutó. No hay proveedor fiscal, pasarela real ni staging externo provisionados. | Habilitar Docker local para terminar el recorrido SMTP sintético. Dominio/TLS, secretos, monitoreo, RPO/RTO, proveedor de emisión y pasarela siguen fuera del entorno local y requieren provisionamiento externo. |
| F. Aceptación manual | Recorridos del propietario y revisión con teclado/lector de pantalla siguen pendientes. | Ejecutar `CHECKLIST_ACEPTACION_FUNCIONAL.md`; registrar resultado, rol, fecha y ambiente. No contar como aprobados por pruebas automatizadas. |

## Integraciones reales MariaDB: evidencia individual disponible

El corte de la matriz registra una corrida de **20 casos en 19 archivos**, serializada en ocho tandas contra el esquema sintético `camdix_erp_concurrency_test_20261225_a917c2e4`. La suite general actual, que no habilita persistencia real por defecto, marca **21 casos optativos omitidos**. El caso adicional de recálculo se ejecutó aparte como **1/1** con Laravel y MariaDB; historial y carrera InnoDB también tienen ejecuciones separadas. Por tanto, los 21 skips del smoke no equivalen a 21 integraciones sin probar.

El registro agregado permite atribuir éxito a cada archivo del lote, pero no conserva el log individual por archivo. Se indica esa limitación, sin presentar el lote como una corrida única ni inventar detalles de sus salidas.

| Archivo/spec | Resultado documentado | Alcance / límite de evidencia |
|---|---|---|
| `laravel-activos-fijos-integration.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | E2E real en esquema aislado; no valida política contable de depreciación. |
| `laravel-caja-desactivacion-concurrencia.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Dos servidores/conexiones; complementa la carrera InnoDB de caja. No usar SQLite como prueba de locks. |
| `laravel-cierres-inventario-integration.spec.js` | 1/1 también descrito individualmente en `PROGRESO.md` | Cierre, reapertura y eventos persistidos. No crea asiento contable. |
| `laravel-contabilidad-importaciones-aislamiento.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Aislamiento de reglas/documentos preliminares; no es posting. |
| `laravel-contabilidad-importaciones-preliminares.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Flujo preliminar de importación; no capitaliza ni crea CxP final. |
| `laravel-contabilidad-presentacion-financiera.spec.js` | 1 caso aprobado dentro del lote documentado 20/20; 1/1 reportado aparte en una etapa anterior | Presentación preliminar, no estado financiero oficial. |
| `laravel-conteos-trazables-integration.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Conteo/conciliación trazable; el resultado no sustituye validación de valoración. |
| `laravel-fabricacion-cancelacion.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Cancelación bajo concurrencia; no recibe producción valorizada. |
| `laravel-fabricacion-formulas.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Versionado de fórmula; no acredita costo contable de producción. |
| `laravel-fabricacion-ordenes.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Orden y planificación operativa. |
| `laravel-fabricacion-reservas.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Reserva/consumo con dos APIs cuando se habilita la carrera. |
| `laravel-fabricacion-resultados-preliminares.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Avances y reversión preliminares; explícitamente no mueve producto terminado ni kardex. |
| `laravel-integration.spec.js` | 1/1 también descrito individualmente en `PROGRESO.md` | Recorrido comercial/financiero y conciliación; los documentos comerciales siguen sin ser fiscales. |
| `laravel-niveles-stock.spec.js` | 1/1 documentado en una ejecución MariaDB anterior y caso incluido en el lote vigente 20/20 | CRUD de umbrales; son alertas informativas, no bloquean movimientos. |
| `laravel-platform-integration.spec.js` | 1 caso incluido en 20/20; el portal también tiene evidencia previa 3/3 con las integraciones base | Requiere operador de plataforma sintético. No usar credenciales reales. |
| `laravel-reservas-integration.spec.js` | 2/2 dentro del lote documentado 20/20 | Reserva y disponibilidad en MariaDB; se conservaron fixtures. |
| `laravel-solicitudes-compra-integration.spec.js` | 1 caso aprobado dentro del lote documentado 20/20 | Solicitud aprobada a orden en borrador, sin recepción, inventario ni CxP. |
| `laravel-trazabilidad-inventario.spec.js` | 1/1 también descrito individualmente en `PROGRESO.md` | Transición histórica de lotes sin cambiar kardex; concurrencia InnoDB separada. |
| `laravel-treasury-fx.spec.js` | 1 caso aprobado dentro del lote documentado 20/20; evidencia previa 3/3 de integraciones base | Transferencia FX/reversión operativa; no contabiliza diferencia en mayor. |
| `laravel-recalculos-inventario.spec.js` | **1/1** ejecución real separada, con esquema exacto autorizado del replay | API/UI, historial y persistencia en el esquema `camdix_erp_concurrency_test_20261226_recalculo_83c1`; carrera InnoDB adicional aprobada. |

No se hizo una segunda corrida en esta revisión. El intento de iniciar servidores locales y Playwright para repetir los E2E fue **rechazado por la revisión automática antes de ejecutar procesos**; el mensaje no dio una causa más específica. No se buscó una ruta alternativa. No se creó ni alteró ningún esquema, y no se ejecutó ninguna migración en esta tarea.

## Pendientes por módulo y prioridad

### Prioridad 1 — Capacidades con aprobación profesional o evidencia oficial previa a efectos definitivos

#### Contabilidad — 78% (estimación previa, pendiente de recalcular en la próxima revisión de cobertura)

- **Pendiente:** publicar un ledger oficial, contabilizar eventos de módulos, reglas PCGE aprobadas, cierres/reaperturas oficiales, reversión de asientos y estados financieros definitivos. Esta sesión añadió un libro solo de lectura que agrupa líneas de snapshots seleccionados para diario, mayor o balanza hipotéticos; no integra saldos de apertura ni se publica.
- **Categorías:** C; B para selección de cuentas analíticas/centros y fecha de corte; F para aceptación de reportes. No hay una brecha A habilitable hoy: las reglas preliminares no pueden activarse sin cuentas y criterios aprobados.
- **Bloqueo exacto/decisión:** un contador responsable debe aprobar el plan de cuentas aplicable, mapeo débito/crédito por evento, moneda funcional, redondeo, corte, tratamiento de reversos, cierre y reportes. Las cuentas/períodos/vouchers actuales son preliminares.
- **Propuesta:** conservar políticas versionadas en borrador; validar cada regla con simulaciones idempotentes; al aprobar, agregar un servicio de posting transaccional, clave idempotente por evento, asiento inmutable balanceado y reverso compensatorio; proteger cierre por período y auditar actor/motivo.
- **Ejemplo ficticio:** recepción de materiales por S/ 1,000.00 y factura confirmada por S/ 1,180.00. El entorno actual puede mostrar hipótesis; no se debe asumir qué parte va a inventario, impuesto recuperable, cuenta por pagar o variación hasta aprobar la regla.
- **Componentes:** existentes `backend/app/Services/ContabilidadPreliminarService.php`, `PoliticaContableController.php`, `SimulacionIntegracionContablePreliminarController.php`, `PresentacionFinancieraPreliminarController.php`, `backend/app/Services/LibroSimuladoContableService.php`, `backend/app/Http/Controllers/Api/LibroSimuladoContableController.php`, `backend/routes/contabilidad_libro_simulado.php` y `frontend/src/ContabilidadPreliminarPage.jsx`; por crear/condicionados `MotorIntegracionContableService.php`, `AsientoAutomaticoService.php`, posting, cierre y reportes oficiales después de aprobación.
- **Esfuerzo restante:** 15–30 días-persona de implementación y pruebas, tras aprobación y mapeos completos.
- **Aceptación:** todo evento aprobado produce exactamente un asiento balanceado; duplicados son idempotentes; reverso conserva asiento original; no se contabiliza en período cerrado; el balance de comprobación cuadra por moneda y período; las consultas no cruzan `empresa_id`; la simulación continúa sin side effects.

#### Fabricación — 72%

- **Pendiente:** recepción valorizada parcial/total, acumulación de WIP, distribución de mano de obra y costos indirectos, variaciones/mermas, liquidación y reversos contables.
- **Categorías:** C, con decisiones de modelo de costeo y capacidad normal; F. Bloqueada la incorporación del terminado al inventario valorizado y el asiento definitivo. No hay un contrato A independiente mientras la política siga sin aprobar.
- **Bloqueo exacto/decisión:** aprobar base de asignación de indirectos, capacidad normal, costo de trabajo en proceso, distinción de merma normal/anormal, tratamiento de variaciones y reglas de producción parcial/liquidación.
- **Propuesta:** mantener snapshots de simulación versionados; tras aprobación, implementar recepción preliminar ligada a avance, acumulador WIP por orden, costeo determinista y una etapa de autorización separada para publicar inventario/ledger.
- **Ejemplo ficticio:** 100 unidades planeadas; materiales S/ 80, mano de obra S/ 50, indirectos S/ 20. Costo preliminar total S/ 150. Si se completan 60 unidades, mostrar escenarios de costo transferido/WIP con la política seleccionada; no publicar S/ 90 a inventario hasta aprobar la distribución y el punto de reconocimiento.
- **Componentes:** existentes `SimulacionCostoProduccionService.php`, `ResultadoPreliminarProduccionController.php`, `OrdenProduccionController.php`, `FabricacionOrdenesPage.jsx` y `POLITICA_CONTABLE.md`; condicionados `RecepcionProduccionValorizadaService.php`, `LiquidacionOrdenProduccionService.php` y pruebas Feature/InnoDB/E2E del posting.
- **Esfuerzo restante:** 8–16 días-persona luego de aprobación.
- **Aceptación:** parciales acumulados no duplican materiales/costos; las fórmulas y políticas quedan fotografiadas por versión; bloqueos serializan recepción; reversos son append-only; mermas no exceden consumo; simulación no altera inventario; publicación queda apagada antes de aprobación y después genera un solo asiento/movimiento.

#### Importaciones — 94%

- **Pendiente:** liquidación final de landed cost, capitalización, puente a inventario y CxP, manejo definitivo de tributos y diferencias de cambio.
- **Categorías:** C y D; B solo para priorizar bases de distribución que ya están preliminarmente disponibles. La simulación existente es la capacidad permitida hoy.
- **Bloqueo exacto/decisión:** aprobar qué componentes directos forman costo, cómo tratar impuestos recuperables/no recuperables, fecha/tasa de reconocimiento de moneda y qué hacer con gastos faltantes o variaciones posteriores.
- **Propuesta:** versionar política por empresa; capturar documento fuente, moneda, tasa fechada, base (valor/cantidad/peso/volumen) y snapshots por línea; previsualizar diferencias; solo después de aprobación crear una liquidación inmutable que enlace la recepción sin duplicar CxP.
- **Ejemplo ficticio:** factura proveedor USD 1,000; flete USD 200; seguro USD 50; tributo no recuperable hipotético USD 100; tributo recuperable USD 180. A tasa de ejemplo 3.75 PEN/USD, escenario preliminar de costos elegibles 1,350 USD equivale a S/ 5,062.50. La exclusión/inclusión fiscal y el asiento requieren aprobación; el ejemplo no es una regla.
- **Componentes:** existentes `GastoImportacionPreliminarService.php`, `LiquidacionImportacionPreliminarService.php`, `ImportacionesPage.jsx`, `GastosImportacionPreliminaresPanel.jsx`; condicionados `CapitalizacionImportacionService.php`, aplicación a recepción/lote y pruebas de no duplicar CxP.
- **Esfuerzo restante:** 5–10 días-persona después de aprobar política y evidencia tributaria.
- **Aceptación:** costo asignado reconcilia exactamente con gastos elegibles en moneda de origen; redondeo residual queda trazable; repetición no duplica; proveedor, empresa, recepción y moneda coinciden; ningún gasto se capitaliza dos veces; hasta la aprobación no cambia existencias, CxP ni asientos.

#### Activos fijos — 84%

- **Completado en esta sesión:** `GET /api/activos-fijos/depreciacion/simulacion/exportar` descarga el portafolio completo al corte en CSV, separado por moneda, incluye activos sin política como estado explícito, neutraliza fórmulas y se limita al tenant/permiso de simulación y exportación. La UI ofrece descarga. El reporte está marcado `oficial=no`; no registra depreciación.
- **Pendiente:** depreciación publicada, altas/transferencias/bajas contabilizadas, valor en libros oficial y reportes contables definitivos.
- **Categorías:** C, D y F. Las simulaciones matemáticas ya existen; no deben convertirse en asientos.
- **Bloqueo exacto/decisión:** aprobar vida útil, residual, fecha de puesta en servicio, método contable versus fiscal, convención de prorrateo, redondeo, deterioro y efecto de transferencias/bajas.
- **Propuesta:** conservar la simulación; implementar perfiles contables versionados y doble libro solo con aprobación tributaria; contabilización por período idempotente y reverso compensatorio.
- **Ejemplo ficticio:** activo S/ 12,000, residual hipotético S/ 2,000, vida 60 meses: simulación lineal S/ 166.67 mensual antes de regla de redondeo. No representa tasa fiscal ni gasto aprobado.
- **Componentes:** existentes `ActivosFijosService.php`, `ActivoFijoController.php`, `frontend/src/ActivosFijosPage.jsx`; condicionados `DepreciacionContableService.php`, `DepreciacionTributariaService.php` y pruebas de cierre/reversión.
- **Esfuerzo restante:** 4–8 días-persona tras aprobación de reglas.
- **Aceptación:** el residual no se rebasa; período e historial conservan snapshots; cálculo reproducible por política; no se repite depreciación al reintentar; conciliación del auxiliar con mayor solo después del posting aprobado.

#### Inventario — 98%

- **Pendiente:** integrar los resultados de replay con asientos/snapshots de fabricación y completar regularización de impactos profesionales; la aceptación manual también queda pendiente.
- **Categorías:** C y F. La programación del replay, histórico versionado, impactos, lotes/series, períodos y concurrencia está implementada.
- **Bloqueo exacto/decisión:** la política profesional debe determinar si un cambio histórico genera ajuste contable, desde qué fecha/período y cómo concilia con snapshots de fabricación; el motor deliberadamente no cambia esos datos.
- **Propuesta:** mantener el replay en modo simular/aplicar Kardex; añadir, luego de aprobación, un informe de impactos y flujo separado de regularización con asiento compensatorio (sin reescribir el libro ni snapshots antiguos).
- **Ejemplo ficticio:** saldo 10 unidades a costo medio S/ 5; una recepción efectiva retroactiva de 4 unidades a S/ 7 antes de una salida cambia el promedio cronológico de la secuencia. La UI informa documentos afectados y posible diferencia contable; no reescribe un asiento de S/ 50 ya publicado.
- **Componentes:** existentes `InventarioRecalculoService.php`, `InventarioImpactoRecalculoService.php`, `VersionKardexInventarioQuery.php`, `RecalculosInventarioPage.jsx`; cualquier regularización futura deberá tener servicio/controlador de ajuste aprobado, aún **por crear**.
- **Esfuerzo restante:** 2–5 días-persona después del criterio contable; no queda motor de replay pendiente.
- **Aceptación:** al aplicar recálculo permanecen inmutables comprobantes definitivos y snapshots protegidos; cada diferencia identifica documento/período; la regularización aprobada es idempotente, auditada, balanceada y bloqueada para períodos cerrados.

#### Tesorería, CxC y CxP — 88%

- **Pendiente:** contabilizar diferencias de cambio, liquidaciones, anticipos, reembolsos y conciliaciones en el ledger; los movimientos operativos ya son trazables.
- **Categorías:** C y F. El impacto actual se reporta como operativo, no como resultado contable.
- **Bloqueo exacto/decisión:** aprobar moneda funcional, fuente/fecha de tipo de cambio, reconocimiento realizado/no realizado, cuentas, tolerancias, redondeo y asiento de reembolso/reverso.
- **Propuesta:** regla por evento versionada; conservar equivalentes históricos por lado; simulación antes del posting; posting y reverso separados, idempotentes y transaccionales.
- **Ejemplo ficticio:** cobrar USD 100 de una obligación reconocida a 3.70 PEN/USD y liquidada a 3.75: diferencia operativa S/ 5.00. No decidir por software si es ganancia realizada ni la cuenta contable.
- **Componentes:** existentes `OperacionTesoreriaService.php`, `CobroController.php`, `PagoController.php`, `ReporteDiferenciasCambioOperativoService.php`, `frontend/src/TreasuryPages.jsx`; condicionado `IntegracionContableTesoreriaService.php` (por crear tras aprobación).
- **Esfuerzo restante:** 5–10 días-persona tras aprobación.
- **Aceptación:** el posting consume una única aplicación/reversión; no excede saldos; conserva moneda y tasa histórica; no duplica movimientos; el asiento cuadra y la consulta de cartera coincide con el submayor aprobado.

### Prioridad 2 — Reglas oficiales, servicio externo y aceptación

#### Facturación electrónica — 38% (estimación registrada; no recalculada)

- **Pendiente:** perfil SUNAT completo, reglas/catálogos y generación XML desde snapshots. El job de simulación se despacha después del commit, vuelve a comprobar guard/allowlist y membresía activa, usa filas bloqueadas y trata un intento no pendiente como no-op. Smoke del worker: cola `database` en SQLite `:memory:`; no acredita worker MariaDB/producción. El XML/certificado/clave no se persisten y el adaptador entrega solo respuestas sintéticas. Siguen pendientes XMLDSig/XAdES verificable, envío, CDR, bajas, PDF/QR fiscales y guías.
- **Bloqueo técnico concreto para generar XML atribuible:** documentos actuales son `comercial_no_fiscal`; identidad fiscal de emisor/receptor, unidad SUNAT, perfil, serie/correlativo fiscal y códigos tributarios validados no están completos en snapshots. Sus valores no se deben inferir ni completar con defaults. Se necesita contrato fiscal configurable/versionado, datos obligatorios fotografiados por documento y mapeos oficiales revisados; después el builder puede operar solo en memoria dentro de sandbox.
- **Categorías:** D y E; F para validar escenarios. El XSD de perfiles sigue siendo estructural; la firma detached es solo un accesorio sintético, no firma del XML ni del CPE.
- **Bloqueo exacto/decisión:** verificar los artefactos oficiales vigentes aplicables al emisor/régimen, esquema de emisión, firmas y certificados, validación de impuestos, reglas de numeración, eventos de aceptación/rechazo y documentos de traslado. Elegir proveedor/ambiente solo después de esa verificación.
- **Propuesta:** fijar oficialidad/checksum/versión de esquemas, catálogos, reglas y XSL; separar builder, validador de perfil, firmador, adaptador de transporte, parser CDR y cola idempotente; sandbox completamente aislado; feature flag de emisión real permanentemente apagado hasta aprobación. El job sintético existe y se probó con SQLite; ejecutar con MariaDB aislada cuando la infraestructura y la revisión de seguridad permitan iniciar esos procesos.
- **Ejemplo ficticio:** un XML de venta por S/ 118.00 puede superar UBL XSD y, aun así, fallar el perfil fiscal por catálogo, código o condición de emisor. La prueba debe reportar “XSD válido; perfil fiscal no verificado”, nunca “factura emitida”.
- **Componentes:** existentes `ValidacionXmlUblVentaService.php`, `PreparacionElectronicaVentaService.php`, `HistorialSimulacionElectronicaDePruebaService.php`, `ProcesarIntentoSimulacionElectronicaDePrueba.php`, `SimulacionElectronicaDePruebaController.php`, `CpePruebaLocalGuard.php`, tablas de historial pendientes de migrar y `frontend/src/SimulacionCpePruebaPanel.jsx`; condicionados `GeneradorCpeService.php`, firmador fiscal XML, adaptador de envío, parser CDR y almacenamiento fiscal después de validar fuente oficial y completar snapshots.
- **Esfuerzo restante:** 15–30 días-persona después de artefactos oficiales y entorno; puede aumentar según el perfil validado.
- **Aceptación:** set oficial fijado y reproducible; documentos válidos/ inválidos cubiertos; firma verificable con certificado de sandbox; envío de prueba y CDR asociados a un solo intento idempotente; reintentos no duplican; toda emisión productiva sigue deshabilitada hasta aprobación.

- **Verificación oficial al 2026-12-26:** el micrositio SUNAT de guías/manuales lista XSL UBL 2.1 actualizado 2026-11-17, XSD 2.1 actualizado 2022-02-28 y reglas CPE actualizadas 2026-12-17. La página de cambios para 2027 publica modificaciones que requieren confirmar fecha efectiva y aplicabilidad al régimen/canal del emisor antes de incorporarlas. Esta consulta no valida los archivos locales ni autoriza emisión: [Guías y manuales CPE](https://cpe.sunat.gob.pe/guias-y-manuales), [Cambios para 2027](https://cpe.sunat.gob.pe/cambios-para-2027).

#### Maestros y configuración — 90%

- **Pendiente:** validación de códigos fiscales y catálogos oficiales completos; no hay catálogo oficial certificado en la matriz.
- **Categorías:** D y F. CRUD operativo existente; no se debe completar códigos SUNAT a partir de una expresión regular.
- **Decisión/validación:** fuente oficial, versión, vigencia, equivalencias entre unidades internas y códigos CPE, tratamiento de códigos retirados y actualización.
- **Propuesta:** cargar catálogos de fuente oficial con checksum y versión; almacenar fuente/vigencia; bloquear asignación fuera de catálogo cuando el perfil aplicable sea confirmado, preservando valor histórico en documentos.
- **Ejemplo ficticio:** producto `DEMO-0001`, unidad interna “pieza”, mientras que la equivalencia fiscal queda “pendiente de catálogo”; permitir uso interno y bloquear solo el CPE que requiere código validado.
- **Componentes:** existentes `ProductoController.php`, `UnidadMedidaController.php`, `ConfiguracionEmpresaController.php` y formularios de catálogo; propuesto `CatalogoFiscalVersionadoService.php` más fixture de fuentes oficiales cuando se identifique la fuente aplicable.
- **Esfuerzo restante:** 3–5 días-persona después de validar catálogos.
- **Aceptación:** importación verificable y versionada; unidades internas no se cambian retroactivamente; inválidos se bloquean en el flujo fiscal; búsqueda y aislamiento se prueban por tenant.

#### Comercial — 84%

- **Pendiente:** comprobantes fiscales (factura/boleta, notas fiscales, guías cuando correspondan) y su vínculo con la obligación ya creada, sin duplicar CxC. La cotización, pedido, despacho y documento actual son no fiscales.
- **Categorías:** D, E y C para la contabilización; F. Descuentos y bonificaciones internas no son una carencia del catálogo vigente ni equivalen a documentos fiscales.
- **Bloqueo exacto/decisión:** reglas SUNAT de emisión y nota; elección entre envío propio o proveedor autorizado; aprobación de cómo el documento fiscal se relaciona con CxC reconocida.
- **Propuesta:** el CPE referencia el documento financiero ya confirmado y su obligación; idempotencia por empresa/serie/número; no volver a crear deuda. Usar el motor fiscal validado por fuentes oficiales.
- **Ejemplo ficticio:** despacho de 3 unidades de un pedido de 5 y factura parcial por 2. CxC nace una vez por el documento confirmado; el CPE futuro referencia esa obligación, y otro intento con el mismo idempotency key no crea documento ni deuda adicional.
- **Componentes:** existentes `DocumentoFinancieroVentaService.php`, `DocumentoFinancieroVentaController.php`, `NotaCreditoVentaController.php`, `NotaDebitoVentaController.php`, `ValidacionXmlUblVentaService.php`; los builders/transmisión UI fiscales son condicionados, aún no habilitados.
- **Esfuerzo restante:** 10–20 días-persona luego de insumos fiscales y contables.
- **Aceptación:** cantidades e importes fiscales no superan entrega; un documento fiscal apunta a obligación existente; reversión conserva trazabilidad; aislamiento, permisos, firma, respuesta oficial e idempotencia probados; los documentos internos se identifican claramente como no fiscales.

#### Compras — 83%

- **Pendiente identificado:** no hay una carencia adicional de compras con contrato separado en la matriz. Solicitudes, órdenes, recepciones, facturas, devoluciones y pagos están operativos. Los costos de importación pertenecen al bloqueo de Importaciones. Anticipos actualmente usan pagos no aplicados y posteriores aplicaciones.
- **Categorías:** B solo si el propietario considera obligatorio un expediente/estado de anticipo separado; C para cualquier asiento e importación capitalizada; F para aceptar el flujo presente.
- **Bloqueo/decisión:** decidir si “anticipo” requiere una entidad/documento de compra distinta al pago no aplicado ya implementado. No hay evidencia de que el flujo actual duplique o pierda obligaciones.
- **Propuesta:** mantener el flujo existente por defecto. Si se solicita separado, definir ciclo de autorización, comprobante, aplicación, devolución y saldo antes de programar una tabla/endpoint nuevo.
- **Ejemplo ficticio:** pagar S/ 300 a proveedor antes de factura; queda saldo no aplicado. Al confirmar factura de S/ 1,000, se aplican S/ 300 y permanecen S/ 700. No crear una segunda CxP por el pago.
- **Componentes:** existentes `SolicitudCompraService.php`, `CompraService.php`, `FacturaProveedorService.php`, `FacturasProveedorPage.jsx`, `SolicitudesCompraPanel.jsx`; nueva entidad de anticipo **no recomendada ni pendiente** mientras se acepte el comportamiento actual.
- **Esfuerzo restante:** 0 días de código si se acepta el flujo actual; 2–4 días-persona para un flujo separado una vez especificado.
- **Aceptación:** proveedor, empresa, moneda y saldo coinciden; confirmación crea una obligación; aplicación no supera saldo; repetir no duplica; anular no borra eventos.

#### Identidad, empresas, sucursales y miembros — 92%

- **Pendiente:** entregar invitaciones y recuperación por correo a un buzón controlado, hoy protegidas por mailer de prueba/flujo local.
- **Categorías:** E y F. El alta, tokens de un uso, membresía y límites ya tienen código.
- **Bloqueo exacto/decisión:** SMTP de sandbox, DNS/cuenta de envío y dominio de prueba; no existe buzón de integración para demostrar entrega.
- **Propuesta:** configurar una cuenta exclusiva de sandbox que solo acepte dominios permitidos; interceptar correo en un buzón de pruebas; comprobar enlaces, caducidad y consumo de una vez. No habilitar destinatarios reales por esta tarea.
- **Ejemplo ficticio:** invitar `persona+e2e@correo-prueba.invalid` a empresa demo aislada; el enlace solo acepta una vez y crea la membresía autorizada en esa misma empresa.
- **Componentes:** existentes `InvitacionEmpresaService.php`, `InvitacionEmpresaController.php`, `RecuperacionContrasenaController.php`, `InvitacionesEmpresaPanel.jsx`, `InvitacionEmpresaPage.jsx`; configuración del mailer/buzón va fuera de Git.
- **Esfuerzo restante:** 1–2 días-persona de configuración y E2E al recibir sandbox; aceptación manual adicional 0.5–1 día.
- **Aceptación:** entrega solo al buzón de pruebas; token no aparece en logs ni DB en claro; caducidad/uso único; otro tenant no acepta el vínculo; respuesta a correo desconocido sigue siendo neutra.

#### Roles y permisos — 95%

- **Pendiente:** no hay endpoint o rol sin implementar en el catálogo vigente; nuevas capacidades de plataforma son un límite deliberado de seguridad.
- **Categorías:** F. No hay una tarea A confirmada; cualquier rol o permiso nuevo necesita definir responsabilidad, alcance tenant y delegación.
- **Decisión:** si el negocio requiere permisos adicionales fuera del catálogo documentado, describir acción, datos y quién puede delegar. Nunca asignar `plataforma.*` a una empresa.
- **Propuesta/ejemplo:** un administrador de A puede delegar `productos.ver` a un usuario de A; el mismo permiso no cambia su acceso en B. No se conceden capacidades superiores por enviar un permiso desconocido.
- **Componentes:** existentes `RolController.php`, `PermisoController.php`, `UsuarioRolController.php`, `AutorizacionRolesService.php`, `ProteccionAdministradorService.php`; no se propone modificar sin un requisito nuevo.
- **Esfuerzo restante:** 0 días de programación sin un permiso aprobado; aceptación de delegación/último administrador, 0.5–1 día.
- **Aceptación:** validar matriz de rol por empresa; administrador final protegido por transacción/InnoDB; permiso de una empresa nunca habilita la otra; roles empresariales no reciben permisos de plataforma.

#### Reportes y exportaciones — 76% (estimación publicada, no recalculada)

- **Completado en esta sesión:** ventas dimensionales por cliente/solicitante/producto/sucursal; compras por proveedor/producto; pendientes de despacho/recepción/servicio; flujo tesorería; inventario rotación/reposición; exportación CSV integral del portafolio de depreciación simulada. Las APIs JSON paginan, CSV incluye todas las filas, requieren permisos del dato fuente, aíslan mediante `empresa_actual` y neutralizan fórmulas.
- **Fuentes y cortes:** ventas usa documentos no fiscales confirmados y ajustes comerciales no revertidos (sucursal fotografiada en despacho; vendedor es solicitante operativo); compras usa líneas de recepciones por fecha real de recepción y moneda de la orden, sin impuestos de factura/devoluciones; pendientes usa órdenes/detalles abiertos al momento de consulta; flujo usa movimientos de caja/banco por fecha/moneda visibles; rotación usa movimientos versionados de Kardex por fecha efectiva y cantidad física al inicio/fin; reposición usa mínimos/máximos y disponibilidad actual al corte de hoy (reservas activas actuales); depreciación usa políticas/versiones vigentes, fecha de corte y moneda del activo, solo simulación. Cada respuesta indica periodo/corte, fuente y naturaleza operativa/preliminar; no mezcla monedas.
- **Pendiente:** márgenes, valoraciones, estados financieros y resultados contables oficiales dependen de ledger/costo/políticas profesionales; el desglose por producto/sucursal para notas de débito no existe y no se prorratea. Algunas reservas no conservan historia para consultas de disponibilidad pasada, por lo que rotación/reposición no acepta un corte de disponibilidad histórico.
- **Categorías:** C, B y F para informes definitivos y aceptación; no queda una brecha A independiente entre los reportes revisados. Jorge debe completar la aceptación visual y validar utilidad de cada dimensión.
- **Decisión exacta:** no se requiere decisión para los reportes operativos añadidos; se mantiene explícita la semántica/fuentes anteriores. Contador aprueba bases de margen y estados oficiales.
- **Propuesta:** mantener el catálogo separado entre operativo/preliminar/oficial, guardar fecha de corte y moneda y sumar nuevas consultas solo con fuente ya existente, contrato de permisos y exportación completa.
- **Ejemplo ficticio:** ventas confirmadas S/ 10,000, devoluciones S/ 500, costo estimado S/ 6,000: “venta neta preliminar S/ 9,500; margen estimado S/ 3,500” solo si el propietario y contador acuerdan inclusiones. Hasta entonces, no presentar como margen oficial.
- **Componentes:** existentes `ReportesController.php`, `ReportesService.php`, `ReportesEmpresarialesService.php`, `ReportesEmpresarialesController.php`, `ReportesApiTest.php`, `frontend/src/ReportesEmpresarialesPanel.jsx`, `App.jsx` y `frontend/src/reportes.css`; quedan condicionados los informes definitivos y reportes con fuentes todavía no definidas/aprobadas.
- **Esfuerzo restante:** 6–12 días-persona tras aprobar catálogo y bases.
- **Aceptación:** cada métrica define moneda/corte/fuente; totales cuadran con documentos de origen; exportación y JSON tienen igual ámbito/permisos; celdas seguras; importes no disponibles no se convierten en cero.

#### Administración SaaS — 80% (estimación previa, pendiente de recalcular en la próxima revisión de cobertura)

- **Completado en esta sesión:** interfaz `PasarelaSaasPruebaAdapter`, simulador local de eventos con HMAC de prueba, identificador idempotente, historial append-only, renovación y cancelación manual/a fin de período. Feature flags y allowlist están cerrados por defecto; el simulador no está disponible contra `camdix_erp`, y no ejecuta cobros.
- **Pendiente:** pasarela/proveedor y cobro real (E/E); importes, impuestos, moneda, prorrateo y cancelación comercial final requieren decisión de Jorge (B). La administración/activación manual y restricciones de plan se mantienen.
- **Categorías:** B y E; F. Precios/planes son configurables y no están fijados por código.
- **Decisión exacta:** propietario elige importes, moneda, impuestos comerciales, reglas de prorrateo/cancelación y proveedor. Se necesita cuenta sandbox y llaves no productivas. No aceptar pagos reales ahora.
- **Propuesta:** adaptador de proveedor detrás de interfaz; firma y verificación de webhook; inbox idempotente; sandbox; activar/renovar con transacción; mantener lectura/renovación después de vencer y no borrar datos.
- **Ejemplo ficticio:** un plan configurado en S/ 99 mensuales en sandbox recibe webhook duplicado; una sola renovación se registra y el límite se habilita una sola vez. El monto es solo de prueba, no tarifa CAMDIX.
- **Componentes:** existentes `PasarelaSaasPruebaAdapter.php`, `SimuladorPasarelaSaasAdapter.php`, `SimuladorPasarelaSaasService.php`, `PasarelaSaasPruebaController.php`, `routes/saas_pasarela_prueba.php`, migration append-only pending, `SuscripcionSaasService.php` y `SuscripcionesPlataformaPanel.jsx`; adaptador/cobro productivo condicionado a proveedor.
- **Esfuerzo restante:** 5–8 días-persona tras elección/provisión del proveedor.
- **Aceptación:** firma inválida se rechaza; webhook repetido es idempotente; suscripción se vincula a tenant correcto; plan vencido conserva datos y bloquea escritura según límites; no se envían cargos reales en test.

#### Seguridad, rendimiento y producción — 75%

- **Pendiente:** ambiente productivo no provisionado, políticas operativas de privacidad/retención, monitoreo y recuperación; aceptación accesible manual.
- **Categorías:** B, E y F. No es un bloqueo del desarrollo local ni autorización para desplegar.
- **Decisiones exactas:** dominio y región/hosting, objetivos RPO/RTO, retención/borrado legal, responsable de incidentes y métricas/alertas. Hace falta acceso al proveedor y DNS/certificados.
- **Propuesta:** checklist de hardening; entornos separados; secret manager; TLS; backups automáticos con restauración probada; logs con redacción de secretos; métricas y alertas; CI/CD con aprobación humana para producción. Aceptación manual de teclado/lector y resolución móvil/escritorio.
- **Ejemplo ficticio:** se define RPO 15 min y RTO 4 h como caso de ejercicio, no como política elegida; ejecutar restauración en un entorno efímero y medir ambos antes de aprobar los objetivos.
- **Componentes:** `OPERACION_DESPLIEGUE.md`, `scripts/verificar-calidad.ps1`, `iniciar-camdix.ps1` y CI existentes; infraestructura Terraform/servicios/secretos **por crear fuera del entorno local** cuando se autorice proveedor.
- **Esfuerzo restante:** 10–20 días-persona más el tiempo de provisión/aceptación.
- **Aceptación:** despliegue reproducible a staging; secretos fuera de Git; TLS verificado; rollback no destructivo; backup restaurado con hash/row counts; alarmas probadas; E2E sobre staging; no declarar producción lista por `GET /up` o SQLite.

## Decisiones concretas que requieren a Jorge o especialista

1. **Propietario — SaaS comercial:** definir precios/monedas, prorrateo, condiciones contractuales y política de renovación/cancelación antes de cobrar; el simulador local no fija esos valores.
2. **Contador profesional:** aprobar PCGE y cuentas por evento, moneda funcional, reconocimiento, redondeo, mayor/cierres, WIP/producción parcial, capitalización de importaciones, diferencias de cambio, depreciación y reversión.
3. **Especialista tributario:** determinar el supuesto de emisor y validar artefactos SUNAT vigentes, perfiles XML/catálogos, impuestos, firma, envío, CDR, bajas y GRE para cada documento antes de emisión real.
4. **Responsable de infraestructura:** provisionar DNS/TLS, secret manager, monitoreo, cola productiva, RPO/RTO, restauración y proveedor/pasarela sandbox antes de staging/producción. Docker local habilita Mailpit; no sustituye SMTP de staging.
5. **Usuario:** ejecutar el checklist manual, incluidos roles reales del negocio, uso por teclado y revisión con lector de pantalla.

No queda pendiente decidir si compras necesita un expediente distinto de anticipos: la decisión vigente es conservar pagos no aplicados y su aplicación posterior, sin entidad duplicada. El catálogo de reportes ya fue especificado por Jorge; las fuentes sin atributos históricos deben exponerse como no disponibles o con el alcance operativo documentado, no inferirse.

## Pendientes de ejecución posterior

- **No programar todavía:** posting definitivo, recepción de producción valorizada al stock, liquidación contable, capitalización definitiva y emisión/transmisión fiscal.
- **No repetir sin causa:** las pruebas con evidencia E2E histórica listadas arriba. Si cambia un contrato, migración o flujo, correr el caso dirigido correspondiente en un esquema aislado existente.
- **Integraciones:** si se vuelve a correr el lote opt-in, registrar salida por archivo y mantener `--trace=off`; usar exclusivamente los esquemas `camdix_erp_concurrency_test_*` verificados, conservar fixtures y no iniciar un runner que la revisión automática haya bloqueado mediante otro mecanismo.
- **Versión:** no se creó commit ni se movió `v0.1.0-rc.2`; la aceptación manual y la preparación productiva siguen abiertas.

## Actualización de cierre verificable — 2026-12-26

Esta sección actualiza el estado de la corrida y del bloque de reportes/SaaS; los porcentajes por módulo anteriores se conservan como últimas estimaciones publicadas y no se recalculan sin una rúbrica de cobertura.

- A. En el bloque revisado quedaron implementados los reportes de compras por proveedor/producto, rotación/reposición de inventario, exportación CSV de depreciación preliminar y los indicadores SaaS agregados. Las rutas aplican permisos/contexto apropiados; los reportes empresariales se resuelven contra empresa_actual. No se encontró otra brecha A separable con fuente y regla verificables dentro del alcance de reportes inspeccionado.
- B. Compras conserva anticipos como pagos no aplicados y su aplicación posterior; no se añade expediente paralelo. Los reportes no infieren desgloses que sus documentos fuente no almacenan. SaaS conserva precios y límites configurables, sin fijar tarifa.
- C/D permanecen: contabilización definitiva, WIP/recepción valorizada, capitalización/liquidación oficial y tratamiento contable/tributario requieren aprobación competente; emisión fiscal y perfil SUNAT siguen apagados.
- E/F permanecen: nuevas E2E React–Laravel–MariaDB dependen de un servidor Laravel accesible y esquema aislado autorizado; Mailpit no corrió porque Docker local no estaba disponible; aceptación manual y lector de pantalla continúan pendientes.
- PHPUnit directo con PHP 8.3.37: 735/735 pruebas y 9,262 aserciones. Corrida dirigida ReportesApiTest + IndicadoresSaasPlataformaTest: 32/32, 559 aserciones. Playwright: 245 aprobadas / 22 optativas omitidas; frontend: 26/26. ESLint, Vite build, Pint y diff-check pasaron.
- El intento de php artisan test terminó por el límite de memoria del runner (128 MB); php vendor/bin/phpunit con override temporal -d memory_limit=512M aprobó. No se cambió configuración del proyecto.
- MariaDB principal camdix_erp está en 119 Ran / 3 Pending; no se ejecutó DDL. El intento de E2E real devolvió conexión rechazada a 127.0.0.1:8000, así que no se cuenta como éxito ni se afirma integración viva de las nuevas rutas.
- v0.1.0-rc.2 queda conservada. No se hizo push. No declarar 100%: programación por módulo conserva estimaciones anteriores; integración, aprobación contable/tributaria, aceptación manual y preparación productiva se informan por separado.
