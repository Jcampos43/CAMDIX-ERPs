# Checklist de aceptación funcional de CAMDIX ERP

Este documento es para ejecutar después de preparar una base demo aislada con datos ficticios. Cada paso requiere que el usuario compruebe el resultado en la interfaz y marque la casilla; Playwright no sustituye esta aceptación. No usar la base `camdix_erp` para la demo. No confirmar operaciones fiscales ni asientos definitivos.

## 0. Preparación segura

- [ ] Iniciar MariaDB XAMPP y ejecutar `.\iniciar-camdix.ps1 -CheckOnly -BaseDatos '<nombre_demo_aislado>'` desde PowerShell.
- [ ] Confirmar que el nombre de base es el de la demo y no `camdix_erp`; iniciar con `.\iniciar-camdix.ps1 -BaseDatos '<nombre_demo_aislado>'`.
- [ ] Iniciar sesión con las credenciales temporales de demo provisionadas fuera de Git. No copiarlas a documentación, terminal compartida ni capturas.
- [ ] Confirmar empresa activa, usuario y permisos visibles en la cabecera. Registrar, sin mostrar PAT, el rol/capacidad utilizada.
- [ ] Crear/usar una segunda empresa ficticia con un usuario distinto. Mantener un token por empresa para probar aislamiento.

## 1. Identidad, empresas y permisos

- [ ] Registrar o iniciar sesión con un usuario de prueba y crear Empresa A. Resultado: membresía inicial activa y rol administrador de sistema provisionado una sola vez.
- [ ] Crear Empresa B o invitar un usuario ficticio. Asignar permisos diferenciados a los usuarios de A y B.
- [ ] Cambiar la empresa activa en el token de A. Consultar sucursales, productos y usuarios: solo aparecen datos de A.
- [ ] Manipular un ID de sucursal/tercero/producto/rol de B desde una URL/solicitud de prueba autorizada. Resultado: 404/403/422 uniforme; no se devuelve ni modifica el registro ajeno.
- [ ] Con dos tokens del mismo usuario, seleccionar A en uno y B en otro. Resultado: los contextos y permisos no se cruzan.
- [ ] Intentar retirar o degradar al último administrador. Resultado: la operación falla y no cambia membresía/asignaciones.

## 2. Maestros y configuración

- [ ] Crear categoría, unidad de medida, producto y servicio. Usar un producto con existencias y otro sin control de stock.
- [ ] Crear un cliente y proveedor. Verificar búsqueda, filtros, paginación y exportación autorizada.
- [ ] Crear/editar sucursal y almacén en Empresa A. Intentar relacionar productos/categorías/unidades de Empresa B: el API debe rechazarlo.
- [ ] Configurar moneda, zona horaria, series y parámetros disponibles. Confirmar que fecha de operación sigue el día local de la empresa.
- [ ] Desactivar un maestro que ya tenga referencias. Resultado esperado: protección referencial o soft delete según módulo, sin borrar documentos históricos.

## 3. Comercial

- [ ] Crear cotización con producto y servicio, descuento configurado y condición contado/crédito. Verificar cálculo redondeado y moneda/tipo de cambio.
- [ ] Aceptar/convertir la cotización a pedido. Repetir solicitud/idempotencia: no duplica pedido ni numeración.
- [ ] Despachar parcialmente el producto y registrar cumplimiento parcial del servicio. Resultado: productos generan kardex; servicios no.
- [ ] Completar el pedido. Resultado: se crea una nota interna única; no genera deuda ni documento fiscal.
- [ ] Confirmar un documento financiero expresamente no fiscal para una parte de lo atendido. Resultado: CxC y cuotas se crean una sola vez; segundo intento no duplica obligación/cantidades.
- [ ] Registrar devolución parcial permitida y revisar stock/crédito comercial compensatorios. Revertirla siguiendo el orden exigido; historial original permanece.
- [ ] Confirmar que la opción de nota de débito/facturación fiscal está ausente o bloqueada. No inventar comprobantes fiscales para pasar este paso.
- [ ] En el detalle de un documento financiero no fiscal, cargar un XML UBL Invoice 2.1 estructuralmente válido y comprobar el resultado local. Repetir con XML malformado y DTD/ENTITY; deben fallar sin guardar el XML ni alterar CxC. El resultado XSD no acredita cumplimiento SUNAT ni habilita emisión.

## 4. Compras

- [ ] Crear y aprobar orden para proveedor de Empresa A; confirmar que la orden sola no cambia existencias ni crea CxP.
- [ ] Registrar recepción parcial y luego otra recepción. Revisar saldos y Kardex; reintentar una clave idempotente sin duplicar cantidades.
- [ ] Crear borrador de factura de proveedor vinculado a recepciones y cuotas. Intentar duplicar el mismo comprobante del proveedor: debe rechazarse.
- [ ] Confirmar factura. Resultado: CxP nace aquí, con vencimientos; el importe/cantidades no pueden superar lo recibido.
- [ ] Anular factura de proveedor en borrador con motivo; el evento queda en historial y el reintento con la misma clave no duplica la anulación. Intentar hacerlo con una factura confirmada: debe rechazarse sin cambiar CxP.
- [ ] Registrar devolución parcial y reversión con trazabilidad. Comprobar que no se borra el movimiento histórico.
- [ ] Crear solicitud de compra en borrador, añadir líneas de productos/servicios y validar códigos, cantidades y autorización; el borrador no debe reservar inventario ni crear CxP.
- [ ] Enviar, aprobar/rechazar una solicitud y convertir una aprobada a orden de compra en borrador; reintentar la conversión no debe crear una segunda orden.
- [ ] Confirmar que la solicitud aprobada no registra recepción, movimiento de inventario ni obligación hasta completar los flujos separados de compra.
- [ ] Enviar una invitación a usuario ficticio, verificar correo/rol/expiración y aceptar con token de un uso; revocar o repetir la aceptación debe producir el resultado controlado esperado.
- [ ] Registrar activo fijo, consultar detalle, transferirlo y darlo de baja/revertir con trazabilidad; la simulación de depreciación no debe crear asientos ni alterar inventario.

## 5. Almacenes e inventario

- [ ] Recibir producto, consultar existencias por almacén y exportar Kardex/CSV. Los totales deben coincidir con los movimientos.
- [ ] Crear reserva. Resultado: baja disponible, no stock físico. Liberar parcialmente y comprobar idempotencia.
- [ ] Transferir entre almacenes de la misma empresa. Confirmar salida, tránsito y recepción; otro tenant no puede consultar ni recibirla.
- [ ] Crear/contar lotes y series; verificar código de lote, fecha de vencimiento y serie única. Intentar operar producto vencido: venta/consumo debe bloquearse, devolución/cuarentena autorizada debe conservar trazabilidad.
- [ ] Probar FEFO/FIFO para la selección física y revisar que el costo sigue siendo promedio ponderado móvil; no inferir que el orden de picking cambió el método de costo.
- [ ] Crear ajuste como borrador, aprobar con usuario autorizado y comprobar que solo entonces cambia saldo y Kardex.
- [ ] Intentar una salida superior a existencias. Resultado: 409/validación, sin saldo negativo ni movimiento parcial.
- [ ] Cerrar un período terminado, consultar el snapshot y reabrirlo con motivo/permisos; verificar que se conserva la versión anterior y que no se altera el Kardex.

## 6. Fabricación

- [ ] Crear fórmula/versiones, publicar versión y planificar orden. Modificar la fórmula luego; la orden existente conserva el snapshot.
- [ ] Reservar y consumir materiales parcialmente con idempotencia. Registrar merma con permiso/motivo y revisar informe operativo.
- [ ] Registrar avance preliminar parcial, repetir clave y exceder saldo. Resultado: reintento no duplica, exceso se rechaza.
- [ ] Revertir avance preliminar y comprobar que queda historial y no se modifica stock terminado ni Kardex.
- [ ] Confirmar que recepción valorizada, liquidación WIP y contabilización de costos no están habilitadas hasta aprobar política profesional.

## 7. Importaciones

- [ ] Crear expediente, vincular órdenes/recepciones del mismo proveedor/empresa, registrar ETA/eventos y exportar lista filtrada.
- [ ] Adjuntar un documento privado al expediente y registrar seguimiento; comprobar descarga autorizada en la empresa y denegación desde otra empresa, sin URL pública.
- [ ] Registrar gasto de referencia en una moneda y adjuntar un PDF/JPEG/PNG sintético menor de 10 MB. Intentar duplicar el archivo: debe reconocer hash repetido.
- [ ] Intentar descargar desde otra empresa o con rol sin lectura: acceso denegado; el archivo no debe tener URL pública.
- [ ] Previsualizar distribución por cantidad solo cuando la fuente/unidad sea verificable. Confirmar moneda separada y que no se creen CxP, inventario o costo capitalizado.
- [ ] Marcar como pendiente todo driver valor/peso/volumen, tributo, diferencia de cambio y liquidación que no tenga fuente y aprobación verificadas.

## 8. Tesorería

- [ ] Abrir caja, registrar ingreso y egreso, consultar movimientos, realizar arqueo y cerrar. Reintentar operación idempotente.
- [ ] Intentar desactivar una caja con sesión abierta: debe responder conflicto y conservar la caja activa. Repetir con caja sin sesión abierta y confirmar el resultado permitido.
- [ ] Registrar cobro parcial de cuota CxC y pago parcial de factura CxP; aplicar un pago a varias facturas del mismo proveedor. El saldo no puede quedar negativo.
- [ ] Registrar anticipo/saldo no aplicado y aplicar luego a obligación válida del mismo tercero/empresa/moneda.
- [ ] Registrar transferencia PEN/USD con tasa histórica por lado; comprobar equivalente y diferencia cambiaria operativa. Revertir y revisar compensaciones.
- [ ] Registrar extracto CSV sintético, revisar líneas, conciliar 1:1 con operación compatible y cerrar. Cambiar periodo/cuenta/contenido no debe duplicar conciliación.
- [ ] Hacer reembolso parcial y total solo hasta lo efectivamente cobrado/pagado, enlazado al original y con reversión trazable. Verificar reapertura de deuda sin confundir reembolso con devolución de mercadería.
- [ ] Registrar letra vinculada al saldo exacto de una cuota, aceptar/protestar/anular y consultar eventos; no debe crear una obligación ni reemplazar la cuota.

## 9. Contabilidad preliminar

- [ ] Registrar cuentas y periodo, crear regla de integración preliminar por empresa con cuentas válidas distintas y simular un voucher balanceado.
- [ ] Guardar voucher en borrador, editarlo dentro de periodo abierto y descargar balanza CSV. Revisar debe/haber, moneda y posibles descuadres.
- [ ] Cancelar un voucher borrador con motivo y reabrir un período preliminar con motivo/clave idempotente; confirmar actor, trazabilidad y que no se publica ningún asiento definitivo.
- [ ] Confirmar en pantalla y API que ninguna regla se activa ni ningún borrador se publica automáticamente; no existe mayor/estado financiero oficial.
- [ ] Consultar el libro simulado por diario, mayor y balanza desde snapshots seleccionados. Confirmar moneda/corte, origen de cada línea y que el resultado se etiqueta hipotético y no constituye un ledger ni estado oficial.
- [ ] Llevar al profesional la hoja `DECISIONES_CONTABLES_PENDIENTES.md`; registrar su decisión, versión y responsable fuera del flujo de producción hasta aprobación.

## 10. Activos fijos

- [ ] Este flujo se acepta solo cuando la matriz señale evidencia de backend, API, permisos, pantalla y pruebas en el commit candidato vigente.
- [ ] Registrar activo ficticio con costo, fecha, responsable/ubicación y adjunto de referencia. Transferir de ubicación y dar de baja con motivo/autorización; revisar auditoría.
- [ ] Simular depreciación con parámetros introducidos por el responsable, revisar calendario y repetir cálculo. Resultado: no se crean asientos ni valores fiscales automáticos sin aprobación.

## 11. Reportes, exportaciones y portal SaaS

- [ ] Consultar venta, compra, inventario, fabricación, CxC/CxP y antigüedad con filtros/paginación. Los totales coinciden con datos origen y moneda no se mezcla.
- [ ] Consultar ventas por cliente, solicitante operativo, producto y sucursal; verificar periodo y moneda. No interpretar solicitante operativo como comisión/vendedor legal ni asignar notas a sucursal cuando el origen no conserva esa relación.
- [ ] Consultar compras agrupadas por proveedor y producto; comprobar que cada agregado mantiene moneda, fecha de reconocimiento/corte y el vínculo con líneas recibidas.
- [ ] Consultar rotación y reposición por producto/almacén; comprobar que la rotación está expresada en cantidades operativas y la sugerencia compara disponible con niveles configurados, no con valoración contable.
- [ ] Consultar pendientes de despacho/recepción y flujo operativo de caja/bancos. Confirmar que las exportaciones incluyen todas las filas autorizadas, no solo la página visible.
- [ ] Exportar CSV con permiso; texto que empiece con `=`, `+`, `-` o `@` debe neutralizarse. Probar usuario solo-exportación: no consulta ni ve filas JSON.
- [ ] Desde portal de plataforma, consultar empresas, auditar suspensión/reactivación, editar plan, activar/renovar manualmente y revisar límites.
- [ ] Reducir un límite por debajo del uso actual. Datos existentes se conservan y nuevas altas se bloquean con mensaje claro.
- [ ] Vencer suscripción. Backend y UI pasan a solo lectura autorizada; consulta/exportación y renovación permanecen disponibles.
- [ ] Aceptar que no existe pasarela real; no registrar tarjetas ni realizar cobro automático.
- [ ] En un tenant ficticio explícitamente permitido, ejecutar renovación/cancelación y webhook HMAC de prueba. Repetir el evento idempotente y confirmar un solo efecto; no se debe producir ningún cargo real.
- [ ] Con feature flag y allowlist locales explícitos en un tenant aislado, ejecutar el flujo CPE simulado, observar el job, respuesta e historial, reintentar un resultado permitido y verificar que XML, clave y certificado no se persisten ni se transmiten.

## 12. Seguridad, accesibilidad y operación

- [ ] Verificar aislamiento por Empresa A/B en una operación de lectura y una escritura por cada módulo usado; registrar endpoint/resultado sin PAT.
- [ ] Navegar login, selección de empresa, CRUD, diálogos y tablas solo con teclado; foco visible, Escape/restauración y errores de campo anunciados.
- [ ] Repetir en 1366x768, 1920x1080, 2560x1440 y móvil: formularios no pierden campos y no hay scroll anidado innecesario.
- [ ] Ejecutar prueba con lector de pantalla y guardar hallazgos manuales; Playwright no valida lectura semántica completa.
- [ ] Consultar `/up` como liveness y `/ready` como readiness. Cuando una dependencia local falle, `/ready` debe responder 503 genérico sin mostrar DSN, nombre de tabla ni excepción y sin consumir jobs.
- [ ] Correo de invitación/recuperación queda pendiente hasta iniciar Docker Desktop/Mailpit; después usar únicamente destinatarios `.invalid`, abrir enlaces de un uso y verificar que no llegan a destinatarios reales.
- [ ] Comprobar respaldo/restore solo en destino cifrado/aislado aprobado, monitoreo, TLS/CORS y secretos de ambiente fuera de Git antes de cualquier despliegue.

## 13. Facturación fiscal — no emitir durante esta aceptación

- [ ] Consultar solo el diagnóstico de preparación de comprobante comercial no fiscal.
- [ ] No probar emisión, firma, envío a SUNAT/OSE, CDR, baja fiscal, QR o PDF fiscal hasta validar artefactos oficiales vigentes, reglas tributarias y certificados autorizados.
- [ ] No interpretar el resultado de preparación como comprobante aceptado por SUNAT.

## 14. Replay retroactivo y validación XML estructural

- [ ] En un tenant de demostración, elegir producto, almacén y rango efectivo; simular el recálculo. Revisar cantidades/costos antes y después, diferencias, movimientos/documentos afectados y hash antes de confirmar.
- [ ] Aplicar una simulación autorizada con motivo. Verificar que se publica una versión nueva, el historial anterior se conserva, se identifican actor y documentos y el reintento con la misma clave no duplica la versión.
- [ ] Comprobar que una secuencia histórica que produciría stock negativo se rechaza en el punto donde queda negativo, sin reemplazar la versión activa.
- [ ] Intentar recálculo dentro de un período cerrado: debe rechazarse hasta usar el procedimiento autorizado de reapertura. Revisar que lotes/series asignados no cambien y que el replay no edite asientos definitivos ni snapshots de fabricación.
- [ ] En el panel de preparación electrónica de un documento comercial no fiscal, cargar XML sintético válido de Invoice, CreditNote y DebitNote. Revisar cuál fuente XSD se indica para cada raíz y que los archivos inválidos o con DTD/ENTITY se rechacen.
- [ ] Confirmar que los tres chequeos son únicamente estructurales, el XML no se conserva, no se firma ni transmite y la emisión fiscal permanece deshabilitada. No tratar un XML estructuralmente válido como documento SUNAT.
