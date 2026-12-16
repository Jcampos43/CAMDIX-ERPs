# Manual breve de usuario — CAMDIX ERP

## Acceso

1. Abre la dirección local que te entregó el script de inicio y entra con tu cuenta.
2. Si perteneces a varias empresas, selecciona la empresa con la que vas a trabajar. Los registros y permisos se limitan a esa empresa.
3. Usa el menú lateral por grupos: Inicio, Comercial, Compras, Almacenes, Tesorería, Maestros y Administración. Expande el grupo y elige una gestión; las migas de pan y pestañas muestran la ubicación actual. En escritorio puedes contraer el menú; en móvil, abre el botón de navegación y ciérralo con Escape o pulsando fuera del panel.
4. Solo se muestran opciones habilitadas para tus permisos y el plan de la empresa. Contabilidad, Fabricación y otras áreas permanecen ocultas hasta que exista una pantalla funcional.

## Preparación de la empresa

1. Completa los datos generales y revisa la moneda y zona horaria.
2. Registra sucursales y almacenes según la operación.
3. Revisa los roles y permisos de la empresa. Incorpora usuarios por correo solo si ya tienen una cuenta CAMDIX; las invitaciones por correo no se envían automáticamente.
4. Registra clientes y proveedores en Terceros.
5. Crea categorías, unidades, productos o servicios y listas de precios.

## Operación comercial

- **Compras:** crea una orden, registra una o más recepciones y luego registra/confirmar la factura del proveedor. La deuda por pagar nace al confirmar la factura, no al ordenar o recibir.
- **Ventas:** crea cotizaciones y conviértelas en pedidos cuando corresponda. Despacha productos o registra el cumplimiento de servicios. Confirma el documento comercial financiero no fiscal para generar CxC. La facturación parcial solo acepta cantidades entregadas o servicios atendidos aún no facturados.
- **Inventario:** consulta existencias y kardex; los ingresos, salidas y transferencias requieren almacenes y permisos válidos. Los servicios no generan movimientos de existencias.
- **Cuentas por cobrar/pagar:** consulta vencimientos, saldo pendiente, aplicaciones y saldos a favor. Las cuotas no son caja ni bancos.
- **Cobros y pagos:** aplica montos a las obligaciones correspondientes. Los anticipos permanecen sin aplicar hasta que se asignen. Se admiten aplicaciones parciales conforme a saldos, moneda y empresa.
- **Reembolsos:** desde el detalle del cobro o pago registra un reembolso parcial o total dentro del saldo disponible. Si había importes aplicados, se genera la reversión trazable de aplicaciones y se reabre la cuota correspondiente. Los reembolsos financieros no son devoluciones de inventario.
- **Caja y bancos:** abre una sesión antes de movimientos de caja; revisa el saldo esperado antes de declarar y cerrar. Transferencias y reversiones conservan su trazabilidad.
- **Reportes:** ajusta fechas y filtros, revisa el período y la moneda, e imprime o exporta solo si tu permiso lo permite. PEN y USD se presentan por separado cuando corresponda.

## Administración y límites

- Los administradores empresariales gestionan miembros y roles dentro de su empresa. No se puede retirar al último administrador válido.
- Los cambios de plan y las renovaciones son manuales desde el portal de plataforma; no se procesa ningún pago automático.
- Los límites del plan se aplican en backend a nuevas altas y documentos. Reducir un límite conserva los datos; se rechazan nuevas operaciones que excedan el nuevo tope.
- Una suscripción vencida o inexistente permite consulta y exportación autorizada, pero bloquea operaciones de escritura.
- La emisión fiscal real no está habilitada. Los documentos comerciales se identifican como no fiscales.

## Ayuda y accesibilidad

El estado de conexión visible indica el resultado de una consulta autenticada reciente a la API. Si el sistema no responde, usa Reintentar y evita volver a enviar una operación financiera si la primera solicitud quedó en curso; consulta el documento/movimiento por su identificador o clave de idempotencia.

La navegación automatizada verifica teclado, foco y etiquetas; falta una revisión manual con lector de pantalla, que debe documentarse antes de una aceptación de accesibilidad.
