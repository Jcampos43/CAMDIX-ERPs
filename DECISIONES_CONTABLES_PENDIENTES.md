# Decisiones contables pendientes de aprobación

**Uso:** material de revisión para gerencia y profesional contable de CAMDIX ERP. No es una política aprobada ni una recomendación de tratamiento definitivo.

**Ejecución definitiva:** deshabilitada. Los números son datos ficticios para comprobar aritmética, formularios, trazabilidad y resultados esperados. Ningún ejemplo crea vouchers, saldos, activos valorizados ni movimientos de inventario.

La propuesta técnica y sus límites están en [POLITICA_CONTABLE.md](POLITICA_CONTABLE.md). Antes de aprobarla se deben verificar la vigencia y los textos oficiales aplicables, el PCGE adoptado por la empresa y las circunstancias de cada transacción.

## 1. Producción parcial, WIP y costos indirectos

### Ejemplo A: capacidad y costos fijos

| Dato ficticio | Importe |
|---|---:|
| Materiales efectivamente consumidos | PEN 12,000.00 |
| Mano de obra directa documentada | PEN 4,800.00 |
| Costos indirectos variables declarados | PEN 2,400.00 |
| Costos indirectos fijos declarados | PEN 6,000.00 |
| Capacidad normal declarada | 100 unidades |
| Producción conforme declarada | 80 unidades |

Con la fórmula parametrizable incluida en la propuesta, la porción preliminar del costo fijo sería `6,000 × min(80,100) / 100 = PEN 4,800.00`; la parte no asignada se mostraría aparte como PEN 1,200.00. La suma preliminar incluida sería PEN 24,000.00 y, si las 80 unidades fueran terminadas y aceptadas sin WIP, el cociente aritmético sería PEN 300.00 por unidad.

**Debe decidir el profesional:** si esa medida de capacidad representa la capacidad normal; qué costos integran los componentes variables/fijos; cómo medir inactividad; qué parte va a WIP; cuándo una unidad está terminada y aceptada; y cómo tratar el costo fijo no asignado. El sistema no debe convertir el cociente anterior en costo oficial.

### Ejemplo B: avance parcial y unidades equivalentes

De las 80 unidades, supóngase que 60 están terminadas y 20 quedan en proceso con 50% de avance de conversión. Hay al menos dos resultados mecánicos según el momento de incorporación de materiales:

- Si todos los materiales se incorporaron al inicio, las unidades equivalentes de materiales serían 80; las de conversión serían `60 + 20 × 50% = 70`.
- Si los materiales se incorporan gradualmente con el proceso, el equivalente de materiales dependería del avance material documentado; no basta con reutilizar 80.

**Debe decidir el profesional:** método de unidades equivalentes, etapa de incorporación, base de avance verificable, costos de WIP inicial/final y redondeo. La simulación debe presentar las hipótesis elegidas y reconciliar costos asignados + WIP + importe separado = importe fuente; no debe recibir producto terminado al inventario.

## 2. Mermas normales y anormales

### Ejemplo C: cantidad y costo

Supóngase un lote con 100 unidades iniciadas, costo de material PEN 1,800.00 y 95 unidades conformes. A PEN 18.00 por unidad equivalente de material, la merma observada de 5 unidades representa PEN 90.00.

Si para la demostración se configurara —solo como supuesto— un umbral normal de 2%, la simulación separaría 2 unidades/PEN 36.00 como normal y 3 unidades/PEN 54.00 como anormal. El programa puede calcular la partición y mostrarla; no debe decidir que 2% sea aceptable ni registrar el PEN 54.00 en una cuenta.

**Debe decidir el profesional:** umbrales por producto/proceso, base del porcentaje, punto de medición, causas admisibles, autorización, recuperación/subproducto y cuenta/tratamiento de cada componente. La cantidad debe coincidir con la merma operativa inmutable registrada.

## 3. Gastos de importación y distribución

### Ejemplo D: selección de componentes y drivers

| Concepto ficticio | PEN |
|---|---:|
| Factura de bienes | 40,000.00 |
| Flete directamente documentado | 3,000.00 |
| Seguro directamente documentado | 1,000.00 |
| Derecho arancelario | 2,000.00 |
| Tributo marcado como recuperable | 7,200.00 |
| Tributo marcado como no recuperable | 1,300.00 |

Bajo una selección de ejemplo que incluya factura, flete, seguro, derecho y tributo no recuperable, el total aritmético sería PEN 47,300.00; el importe marcado recuperable, PEN 7,200.00, se mostraría aparte. No se crea capitalización.

Si dos recepciones verificables tuvieran 60 y 40 unidades y se eligiera reparto por cantidad, las participaciones serían 60%/40%: PEN 28,380.00 y PEN 18,920.00. Si los valores de recepción documentados fueran 60%/40% y se eligiera valor, el resultado numérico coincidiría, pero esa coincidencia no justifica escoger el driver. Peso o volumen requieren fuentes verificables y unidades compatibles.

**Debe decidir el profesional:** elegibilidad por concepto, evidencia de recuperabilidad de tributos, política de almacenamiento/manipulación, costos excluidos, driver por concepto, fechas de reconocimiento, destino de diferencias, moneda y etapa de capitalización. Las facturas y recepciones originales no se duplican.

## 4. Moneda y tipo de cambio histórico

### Ejemplo E: reconocimiento y liquidación

Una factura ficticia de USD 1,000 reconocida con una tasa declarada de PEN 3.70/USD equivale mecánicamente a PEN 3,700.00. Si el pago posterior usa PEN 3.78/USD, equivale a PEN 3,780.00; la diferencia aritmética entre equivalentes es PEN 80.00.

**Debe decidir el profesional:** qué fecha/tasa se acepta para reconocimiento, pagos y saldos pendientes; fuente y evidencia de tasa; moneda funcional; regla de reexpresión y clasificación de diferencias; tratamiento de anticipos y costos de importación. La aplicación financiera conserva tasas históricas, pero no autoriza por sí sola un asiento ni capitaliza esos PEN 80.00.

## 5. Activos fijos y depreciación

### Ejemplo F: dos métodos configurables

Costo ficticio PEN 12,000.00, valor residual declarado PEN 2,000.00 y vida útil de 60 meses:

- Línea recta: `(12,000 − 2,000) / 60 = PEN 166.67` de depreciación mensual antes de la convención de inicio/redondeo.
- Unidades de producción: si la vida útil estimada fuera 10,000 unidades y el uso del periodo 2,000, `10,000 × 2,000 / 10,000 = PEN 2,000.00` para el periodo.

Ambas salidas son alternativas de simulación, no saldos contables. **Debe decidir el profesional:** base depreciable, método por clase, estimación y revisión de vida útil/residual, fecha de disponibilidad para uso, prorrateo inicial/final, deterioro, componentes, mejoras, bajas y redondeo. No se integra todavía con asientos ni tributación.

## 6. Plan contable, integración y cierres

Para probar el balance matemático de un borrador se puede introducir un debe de PEN 1,000.00 y un haber de PEN 950.00. El resultado esperado de validación es un descuadre de PEN 50.00 y rechazo del guardado como balanceado; completar PEN 50.00 en otra línea solo debe aceptarse después de que una persona defina la cuenta y el soporte.

**Debe decidir el profesional:** PCGE y versión adoptados; código/naturaleza de cuenta; eventos que generan asientos; cuentas y centros de costo; moneda funcional; periodo/reapertura; segregación y aprobaciones; correlativos; reversión; conciliación con CxC, CxP, inventario y tesorería; estados financieros y nivel de consolidación. No incluir códigos PCGE inventados ni inferir asientos desde nombres de módulos.

## 7. Aprobación requerida

Para cada decisión, registrar responsable, empresa, fecha, documento/marco aprobado, vigencia, hipótesis, ejemplos validados, segregación, pruebas de límites y método de reversión. Hasta contar con esa aprobación, mantener activación de reglas, vouchers definitivos, WIP valorizado, recepción de producción, liquidación, capitalización de importaciones y estados financieros oficiales deshabilitados.
