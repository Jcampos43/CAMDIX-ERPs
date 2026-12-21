# Decisiones contables bloqueantes

> Este documento se conserva como lista histórica de preguntas. La propuesta parametrizable y el estado real de implementación están en [POLITICA_CONTABLE.md](../POLITICA_CONTABLE.md). No contiene criterios ni valores aprobados; su contenido no debe interpretarse como autorización de contabilización.

**Estado:** lista de decisiones profesionales pendientes; sustituida como documento técnico principal por `POLITICA_CONTABLE.md`.

Este documento recoge las decisiones cuya respuesta es necesaria antes de habilitar la recepción valorizada de producción, WIP, asientos de fabricación o capitalización de costos de importación. Las operaciones actuales de consumo, merma, inventario y tesorería continúan en su alcance operativo documentado. No se deben interpretar los snapshots de costo como costo de producto terminado ni como reconocimiento contable.

Para cada decisión, completar la respuesta con su fundamento, documento fuente, responsable aprobador y vigencia. Si una respuesta requiere criterio tributario o aduanero, validar también con el especialista correspondiente.

## Contabilidad general

### Marco, plan de cuentas y periodos

**Preguntas pendientes**

- ¿Qué marco contable y catálogo de cuentas aplican a la empresa, y desde qué periodo?
- ¿Qué cuentas y dimensiones auxiliares se requieren para inventario, producción, WIP, variaciones, mermas, importaciones, monedas y ajustes?
- ¿Qué eventos originan reconocimiento contable, en qué fecha y bajo qué autorización?
- ¿Qué periodos se consideran abiertos o cerrados y cómo se autoriza una reapertura?

**Consecuencia técnica**
Estas respuestas determinan el modelo de cuentas y dimensiones, los mapeos de eventos, la fecha contable, los permisos y los controles de publicación/cierre. Sin ellas no se puede integrar un mayor ni afirmar que las operaciones estén contabilizadas.

**Pruebas de aceptación requeridas**

- Cada evento aprobado usa únicamente cuentas y dimensiones vigentes para su empresa y periodo.
- Los eventos sin reconocimiento aprobado no crean asientos.
- Un periodo cerrado rechaza publicaciones y correcciones no autorizadas.
- Los auxiliares y el mayor concilian para el corte y periodo aprobados.

**Respuesta, fuente y aprobación:** Pendiente.

## Fabricación

### WIP y momento de reconocimiento

**Preguntas pendientes**

- ¿En qué evento nace WIP y en cuál se transfiere o deja de reconocerse como WIP?
- ¿Cómo se determina el saldo de órdenes incompletas al cierre de periodo?
- ¿Cómo se tratan órdenes pausadas, canceladas o parcialmente completadas que ya tienen consumos o costos registrados?

**Consecuencia técnica**
Determina cuándo guardar y publicar saldos de WIP, cómo conciliar órdenes abiertas y qué reversiones o transferencias acompañan la finalización. Hasta definirlo, no habilitar entrada valorizada de producto terminado.

**Pruebas de aceptación requeridas**

- Los casos aprobados de órdenes incompletas y completadas reproducen el saldo y la fecha de reconocimiento definidos.
- La finalización transfiere el importe reconocido una sola vez y conserva su vínculo con la orden y los movimientos fuente.
- Cancelaciones o fallos no dejan WIP, inventario y asiento en estados incompatibles.

**Respuesta, fuente y aprobación:** Pendiente.

### Método de costo de producción

**Preguntas pendientes**

- ¿Qué método determina el costo de salida de cada orden?
- ¿Cómo se relaciona ese método con el costo promedio ponderado vigente de los materiales consumidos?
- ¿Cómo se asigna costo a una producción parcial y cuándo se considera cerrado el costo de la orden?
- ¿Qué precisión y reglas de redondeo se aplican a cantidades, subtotales y costo unitario?

**Consecuencia técnica**
Determina los snapshots de costo, la asignación a cantidades recibidas y la integración con `InventarioService`. No se debe usar costo cero, aceptar un costo final libre del cliente ni cambiar la valoración vigente por inferencia.

**Pruebas de aceptación requeridas**

- Casos de referencia aprobados reproducen el método y redondeo con aritmética decimal exacta.
- La producción parcial mantiene un saldo pendiente conciliable y no duplica costo al reintentarse.
- El costo y el movimiento de entrada coinciden con el detalle aprobado de la orden.

**Respuesta, fuente y aprobación:** Pendiente.

### Costos directos e indirectos

**Preguntas pendientes**

- ¿Qué conceptos y documentos se reconocen como costos directos de producción?
- ¿Qué costos indirectos se pueden asignar y cuál es la base, periodo y alcance autorizado de esa asignación?
- ¿Cómo se tratan los importes no asignados, costos compartidos y ajustes posteriores al cierre?
- ¿Qué control evita registrar nuevamente un costo ya reconocido desde una factura u otro módulo?

**Consecuencia técnica**
Define las fuentes de costos, reglas de elegibilidad, distribución y conciliación entre factura, orden, unidad producida e inventario. No se distribuirán costos indirectos automáticamente hasta tener una regla aprobada.

**Pruebas de aceptación requeridas**

- Cada costo elegible se vincula a su fuente y se reconoce como máximo una vez.
- Los costos no elegibles o duplicados siguen el tratamiento documentado.
- La distribución coincide con casos aprobados y concilia con el total de origen.

**Respuesta, fuente y aprobación:** Pendiente.

### Producción parcial, variaciones y correcciones

**Preguntas pendientes**

- ¿Qué evidencia y estados distinguen cantidades en proceso, buenas, reprocesadas y terminadas?
- ¿Cómo se asigna costo entre producto recibido y trabajo aún no terminado?
- ¿Qué variaciones deben reconocerse y cómo se clasifican, aprueban y reportan?
- ¿Cómo se corrige una recepción o costo ya confirmado sin editar el historial publicado?

**Consecuencia técnica**
Define el ciclo de recepciones parciales, saldos pendientes, variaciones y correcciones compensatorias. Cada recepción requerirá una identidad idempotente y trazabilidad hacia orden, producto y movimiento.

**Pruebas de aceptación requeridas**

- Reintentar una recepción no duplica cantidad, costo, inventario ni asiento.
- Las cantidades recibidas y pendientes se concilian según las categorías aprobadas.
- Las variaciones y correcciones conservan actor, evidencia, autorización y referencia al origen.
- Un fallo durante la confirmación no deja publicación parcial.

**Respuesta, fuente y aprobación:** Pendiente.

### Mermas y reprocesos

**Preguntas pendientes**

- ¿Qué clasificación contable se aplica a los distintos tipos de merma y reproceso?
- ¿Qué costo se conserva, reasigna o reconoce por cada clasificación?
- ¿Qué evidencia, autorización y periodo se requieren para cada caso?
- ¿Cómo se enlaza el tratamiento contable con el movimiento físico ya registrado?

**Consecuencia técnica**
Determina cuentas, aprobaciones, importes y vínculos entre el evento operativo de merma y el asiento. Las mermas actuales permanecen como movimientos operativos trazables; no implican por sí mismas un tratamiento contable.

**Pruebas de aceptación requeridas**

- Los casos aprobados generan el efecto contable definido sin duplicar el movimiento físico.
- Una autorización fallida revierte la publicación contable y conserva el registro operativo original.
- No se altera ni elimina un documento o movimiento publicado para corregir una merma.

**Respuesta, fuente y aprobación:** Pendiente.

## Compras e importaciones

### Capitalización de costos de internación

**Preguntas pendientes**

- ¿Qué documentos de importación y costos son elegibles para capitalización y cuáles reciben otro tratamiento?
- ¿Qué clasificación, tributos, origen, Incoterms y validaciones oficiales aplican a la operación?
- ¿Cómo se distribuye un costo compartido entre productos, órdenes, recepciones o unidades?
- ¿Cómo se corrigen diferencias entre costos estimados y documentos recibidos posteriormente?

**Consecuencia técnica**
Define el expediente documental, relaciones entre proveedor/orden/recepción y posibles reglas de distribución. El módulo de importaciones no debe calcular tributos ni modificar el costo del inventario sin criterios aduaneros, tributarios y contables validados.

**Pruebas de aceptación requeridas**

- Las facturas se vinculan únicamente a documentos y recepciones compatibles de la misma empresa, proveedor y moneda.
- La elegibilidad y distribución coinciden con casos documentales aprobados y no duplican costos ni cantidades.
- Duplicados, discrepancias o referencias inválidas no alteran inventario ni obligaciones confirmadas.
- Las validaciones tributarias se basan en fuentes oficiales identificadas y versionadas antes de habilitarlas.

**Respuesta, fuente y aprobación:** Pendiente.

## Moneda y tipo de cambio

**Preguntas pendientes**

- ¿Qué moneda funcional y moneda de presentación se aplican por empresa y periodo?
- ¿Qué fuente, fecha y tipo de cambio se usan para producción, importaciones, obligaciones, pagos y cierres?
- ¿Cómo se reconocen las diferencias realizadas y las que surgen al cierre de saldos abiertos?
- ¿Qué regla de precisión y redondeo se aplica a conversión, distribución y reversiones?

**Consecuencia técnica**
Determina los snapshots de moneda/tasa, los eventos de ajuste y la presentación por moneda. Las diferencias operativas actuales de tesorería no son asientos contables.

**Pruebas de aceptación requeridas**

- Los documentos conservan moneda y tasa histórica para que los informes no dependan de tasas actuales.
- Pagos parciales y reversiones usan la política aprobada y no convierten dos veces un mismo importe.
- Los reportes no suman monedas incompatibles y reproducen los casos de referencia con aritmética decimal exacta.

**Respuesta, fuente y aprobación:** Pendiente.

## Criterio de desbloqueo

La recepción valorizada de producto terminado, WIP, asientos de producción y capitalización de importaciones permanecen bloqueados hasta completar y aprobar las decisiones aplicables, adjuntar sus fuentes y definir casos de prueba firmados. Este documento no autoriza migraciones, cambios de valoración ni publicación contable.
