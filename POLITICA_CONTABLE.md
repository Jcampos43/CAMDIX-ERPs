# Política contable propuesta para CAMDIX ERP

**Estado:** propuesta parametrizable en borrador; no aprobada por la gerencia ni por un profesional contable.

**Versión de catálogo usada para diseñar:** Set NIIF 2026 y PCGE 2026.

**Contabilización definitiva:** deshabilitada en backend. Esta propuesta no produce asientos, recepciones valorizadas ni movimientos de inventario.
**Fuentes oficiales revisadas:** 2026-12-21; volver a validar su vigencia y publicación íntegra antes de aprobar o contabilizar.

## 1. Base normativa y límites

El Consejo Normativo de Contabilidad aprobó el Set Completo NIIF versión 2026 para uso en Perú; cada norma rige según su propia fecha de vigencia. La resolución incluye NIC 2 y NIC 21. El PCGE 2026 fue aprobado por la Resolución 002-2026-EF/30 y su aplicación obligatoria comienza el 1 de enero de 2028; la aplicación anticipada está permitida en ejercicios anteriores de acuerdo con las políticas contables adoptadas. La resolución dispone que el plan completo se publique por el MEF, pero la página del MEF consultada continúa mostrando el PCGE 2019. Por ello esta versión identifica `PCGE 2026` como marco objetivo, deja vacío el mapeo de cuentas y no codifica números de cuenta.

NIC 2 orienta la medición de inventarios al menor entre costo y valor neto realizable, e incluye costos de compra, conversión y otros necesarios para llevar los bienes a su ubicación y condición actuales. Para costos de conversión incluye mano de obra directa y costos indirectos de producción. NIC 21 guía moneda funcional, tasa de reconocimiento inicial, traducción de partidas monetarias y diferencias cambiarias. Las normas no resuelven por sí solas juicios específicos de cada empresa: clasificación de mermas, capacidad normal, WIP, drivers de distribución y cuentas requieren documentación y aprobación de la entidad.

Fuentes primarias consultadas:

- [Resolución CNC 003-2026-EF/30: Set NIIF 2026](https://busquedas.elperuano.pe/dispositivo/NL/2552903-1).
- [Resolución CNC 002-2026-EF/30: PCGE 2026](https://busquedas.elperuano.pe/dispositivo/NL/2550786-1).
- [IFRS Foundation: NIC 2 Inventarios](https://www.ifrs.org/issued-standards/list-of-standards/ias-2-inventories/).
- [IFRS Foundation: NIC 21 Efectos de las variaciones en las tasas de cambio](https://www.ifrs.org/issued-standards/list-of-standards/ias-21-the-effects-of-changes-in-foreign-exchange-rates/).
- [MEF: página de PCGE disponible en la consulta](https://mef.gob.pe/es/consejo-normativo-de-contabilidad/pcge), que todavía publica el PCGE modificado 2019.

## 2. Propuesta de medición de inventarios y fabricación

### Inventarios comprados

- Mantener el promedio ponderado móvil existente para la operación de inventario. Es una decisión vigente del producto y no se modifica con esta etapa.
- Como propuesta, incluir el precio neto de compra y costos directamente atribuibles a adquirir y llevar la mercadería a su ubicación y condición actuales: flete, seguro, derechos arancelarios, manipulación y tributos no recuperables que sean atribuibles.
- Excluir tributos recuperables. Excluir costos financieros, de venta y administrativos sin atribución directa. El almacenamiento queda excluido por defecto; una empresa puede marcarlo necesario para un proceso productivo posterior y debe conservar evidencia de ese hecho.
- Distribuir costos compartidos usando una base racional y consistente seleccionada por concepto o empresa: valor, cantidad, peso o volumen. La base elegida debe representar el consumo del costo y conservar los importes fuente, moneda, fecha, tipo de cambio, base y asignación por línea.

### Producción, WIP y recepciones parciales

- Propuesta de costeo por absorción: acumular snapshots de materiales efectivamente consumidos, mano de obra directa real documentada, costos indirectos variables atribuibles según uso real y costos indirectos fijos asignados con referencia a capacidad normal.
- Para una vista preliminar, la porción de costos fijos asignada se calcula como `costo fijo incurrido × mínimo(unidades procesadas, capacidad normal) / capacidad normal`. La parte no asignada se muestra separadamente y no se carga automáticamente al producto. El denominador/medida de capacidad real para cada centro o línea debe aprobarse y sustentarse; la API de vista previa recibe los valores declarados y no los persiste.
- El WIP se medirá, como propuesta, con costos reales identificables por etapa documentada. La vista previa pide WIP inicial y final declarado; no estima porcentaje de terminación ni crea saldos WIP. Para producción parcial, el cálculo separa costo de unidades conformes terminadas y WIP final declarado. El control actual de órdenes no registra todavía recepciones de producto terminado, por lo que no hay liquidación ni entrada física real.
- Las mermas normales se distribuyen en el costo de producción conforme. Los importes anormales se separan y excluyen del costo de inventario, de acuerdo con NIC 2. La clasificación debe sustentarse en tolerancias y criterios aprobados por producto/proceso. La operación actual registra merma de materiales sin clasificación contable; la vista previa exige declarar normal/anormal y que la suma coincida exactamente con el snapshot de merma registrado.
- Las variaciones de consumo, precio, capacidad y producción se informan para revisión manual. No se redistribuyen ni se liquidan automáticamente. Una orden solo podrá liquidarse cuando se aprueben cantidades reales, WIP, mermas, costos, diferencias, tratamiento del sobrante y redondeos.
- La vista previa de producción no altera stock, kardex, reserva, orden, mayor contable ni cuenta financiera. Los valores de mano de obra, indirectos, capacidad y WIP ingresados son supuestos informativos hasta estar respaldados.

### Importaciones

- El costo preliminar de importación reconoce fecha, moneda, monto, tasa histórica y base de distribución por cada concepto.
- Derechos arancelarios, flete, seguro, manipulación y tributos no recuperables se proponen capitalizables cuando sean atribuibles directamente. Los tributos recuperables se excluyen. Almacenamiento solo puede incluirse cuando la configuración empresarial lo permita y se documente que es necesario antes de una etapa productiva posterior. Otros costos requieren atributo directo explícito. Gastos administrativos, de venta, financieros y diferencias cambiarias se excluyen de la base de costo en este cálculo preliminar.
- NIC 21 exige atender la fecha en que la partida califica para reconocimiento y la moneda funcional de la entidad. La previsualización usa el tipo de cambio histórico proporcionado por el usuario, expresado como moneda base empresarial por unidad de moneda del costo. No consulta una fuente oficial de tipo de cambio ni revalúa saldos monetarios.
- La factura de proveedor y la recepción existentes no se modifican. La previsualización todavía no está vinculada a recepciones ni modifica inventario/CxP. Se requiere un flujo futuro de importación que documente proveedor, declaración, comprobantes, recepción, cantidades, tributos recuperables y trazabilidad.

### Moneda y PCGE

- `empresas.codigo_moneda` es la moneda base operativa configurada. No se considera automáticamente demostración de la moneda funcional bajo NIC 21. La política conserva `moneda_funcional.codigo = null` hasta aprobación de la empresa.
- La tasa histórica se conserva por operación. Las diferencias por liquidación o reexpresión de cuentas monetarias se presentan fuera del costo de inventarios en este modelo preliminar, sujetas a clasificación y asiento aprobados.
- PCGE 2026 queda como plan objetivo. `mapeo_cuentas_verificado` permanece `false` y `mapeo_cuentas` vacío. No se importan números del PCGE 2019 ni se crean cuentas por conjetura. El catálogo íntegro oficial PCGE 2026 y la matriz de equivalencias deben verificarse antes de mapear asientos.

## 3. Implementación disponible

- Migración aditiva `2026_12_19_130000_create_politicas_contables_table.php`: conserva versiones por empresa, estado, snapshot JSON, usuario creador y campos vacíos para una aprobación futura. El campo `contabilizacion_definitiva_habilitada` queda en `false`.
- `GET /api/configuracion/politica-contable` consulta la última versión de `empresa_actual`; `PUT` crea una versión nueva de borrador sin editar las anteriores. La ruta requiere permisos de configuración. No recibe `empresa_id`, aprobación, estado ni bandera de contabilización del cliente.
- `POST /api/fabricacion/ordenes/{orden}/costos-preliminares` calcula sobre snapshots reales de materiales/merma de una orden de la empresa activa y datos de simulación declarados; informa WIP, costo terminado parcial, fijo asignado/no asignado y costo unitario preliminar.
- `POST /api/compras/costos-importacion/previsualizar` distribuye cargos por valor, cantidad, peso o volumen; convierte importes con el tipo de cambio histórico proporcionado, conserva el residuo decimal en la última línea y explica cargos excluidos.
- Los dos cálculos responden `preliminar_no_contabilizado`, siempre devuelven `contabilizacion_definitiva_habilitada: false` y declaran que no crean asientos, obligaciones, recepción ni movimiento de inventario.
- La pantalla React `administracion/politica-contable` permite revisar el borrador, guardar nuevas versiones de los campos habilitados y ejecutar ambas vistas preliminares con mensajes explícitos de solo lectura. Oculta las operaciones cuando el rol carece del permiso o la suscripción está vencida.
- Las pruebas de API usan SQLite en memoria; las pruebas Playwright actuales simulan la API y verifican el flujo visual/contrato, no reemplazan una E2E contra MariaDB real.

## 4. Pendientes que requieren aprobación especializada

Antes de activar contabilización definitiva, el profesional contable de la empresa debe aprobar y documentar:

1. Marco aplicable, fecha de adopción PCGE 2019/2026, catálogo oficial y códigos de cuenta.
2. Moneda funcional y fuentes de tasa por tipo de operación y fecha.
3. Costos elegibles por familia de producto, centros de costo, capacidad normal y tratamiento de inactividad.
4. Criterios cuantitativos de merma normal/anormal, productos conjuntos y subproductos.
5. Método y evidencia de WIP, unidades equivalentes/etapas, producción parcial y variaciones.
6. Política de costos de importación, recuperación de tributos, gastos de almacenamiento, bases de distribución y diferencias de cambio.
7. Asientos balanceados por evento, periodos contables, reaperturas, anulaciones compensatorias, aprobaciones y conciliación con inventario/CxC/CxP/tesorería.

La futura aprobación debe ser un flujo separado, con actor responsable, fecha, referencia/documento aprobado, segregación de funciones y pruebas de autorización; no se habilitará mediante la edición ordinaria de configuración.
