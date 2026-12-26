<?php

namespace App\Support;

final class CatalogoPermisos
{
    /**
     * Permiso => módulo, acción y significado funcional.
     * Los nombres `plataforma.*` se excluyen por diseño de este catálogo.
     *
     * @return array<string, array{modulo: string, accion: string, descripcion: string}>
     */
    public static function permisos(): array
    {
        return [
            'empresas.ver' => ['modulo' => 'empresas', 'accion' => 'ver', 'descripcion' => 'Consultar los datos de la empresa activa.'],
            'empresas.editar' => ['modulo' => 'empresas', 'accion' => 'editar', 'descripcion' => 'Modificar los datos generales de la empresa activa.'],
            'sucursales.ver' => ['modulo' => 'sucursales', 'accion' => 'ver', 'descripcion' => 'Consultar sucursales de la empresa activa.'],
            'sucursales.crear' => ['modulo' => 'sucursales', 'accion' => 'crear', 'descripcion' => 'Registrar sucursales dentro de la empresa activa.'],
            'sucursales.editar' => ['modulo' => 'sucursales', 'accion' => 'editar', 'descripcion' => 'Modificar datos de sucursales de la empresa activa.'],
            'sucursales.eliminar' => ['modulo' => 'sucursales', 'accion' => 'eliminar', 'descripcion' => 'Retirar lógicamente sucursales de la empresa activa.'],
            'roles.ver' => ['modulo' => 'roles', 'accion' => 'ver', 'descripcion' => 'Consultar roles de la empresa activa.'],
            'roles.crear' => ['modulo' => 'roles', 'accion' => 'crear', 'descripcion' => 'Crear roles personalizados en la empresa activa.'],
            'roles.editar' => ['modulo' => 'roles', 'accion' => 'editar', 'descripcion' => 'Cambiar nombre y descripción de roles de la empresa activa.'],
            'roles.eliminar' => ['modulo' => 'roles', 'accion' => 'eliminar', 'descripcion' => 'Eliminar roles personalizados no asignados.'],
            'roles.permisos.gestionar' => ['modulo' => 'roles', 'accion' => 'gestionar_permisos', 'descripcion' => 'Asignar permisos empresariales a roles.'],
            'permisos.ver' => ['modulo' => 'roles', 'accion' => 'ver_permisos', 'descripcion' => 'Consultar el catálogo global de permisos empresariales.'],
            'usuarios.roles.ver' => ['modulo' => 'usuarios', 'accion' => 'ver_membresias_y_roles', 'descripcion' => 'Consultar miembros, estados de membresía y roles de la empresa activa.'],
            'usuarios.roles.gestionar' => ['modulo' => 'usuarios', 'accion' => 'gestionar_membresias_y_roles', 'descripcion' => 'Incorporar miembros, cambiar membresías y asignar o retirar roles autorizados.'],
            'configuracion.ver' => ['modulo' => 'configuracion', 'accion' => 'ver', 'descripcion' => 'Consultar parámetros generales de la empresa activa.'],
            'configuracion.gestionar' => ['modulo' => 'configuracion', 'accion' => 'gestionar', 'descripcion' => 'Crear, actualizar y eliminar parámetros generales de la empresa activa.'],

            'contabilidad.cuentas.ver' => ['modulo' => 'contabilidad', 'accion' => 'ver_cuentas', 'descripcion' => 'Consultar las cuentas manuales configuradas para preparar comprobantes preliminares.'],
            'contabilidad.cuentas.gestionar' => ['modulo' => 'contabilidad', 'accion' => 'gestionar_cuentas', 'descripcion' => 'Crear cuentas empresariales manuales y actualizar sus nombres o estado; no importa ni certifica un catálogo PCGE.'],
            'contabilidad.centros_costo.ver' => ['modulo' => 'contabilidad', 'accion' => 'ver_centros_costo', 'descripcion' => 'Consultar centros de costo de la empresa y sus referencias en comprobantes preliminares.'],
            'contabilidad.centros_costo.gestionar' => ['modulo' => 'contabilidad', 'accion' => 'gestionar_centros_costo', 'descripcion' => 'Crear y editar centros de costo, incluyendo su activación; no publica ni contabiliza comprobantes.'],
            'contabilidad.periodos.ver' => ['modulo' => 'contabilidad', 'accion' => 'ver_periodos', 'descripcion' => 'Consultar periodos mensuales de trabajo contable de la empresa.'],
            'contabilidad.periodos.gestionar' => ['modulo' => 'contabilidad', 'accion' => 'gestionar_periodos', 'descripcion' => 'Crear, cerrar y reabrir periodos de trabajo preliminar con auditoria; no publica ni contabiliza comprobantes.'],
            'contabilidad.comprobantes.ver' => ['modulo' => 'contabilidad', 'accion' => 'ver_borradores', 'descripcion' => 'Consultar comprobantes contables guardados como borradores no publicados.'],
            'contabilidad.comprobantes.borrador.crear' => ['modulo' => 'contabilidad', 'accion' => 'crear_borrador', 'descripcion' => 'Registrar vouchers preliminares; no genera asientos definitivos ni altera saldos o submódulos.'],
            'contabilidad.comprobantes.borrador.editar' => ['modulo' => 'contabilidad', 'accion' => 'editar_borrador', 'descripcion' => 'Editar líneas de comprobantes que continúan en borrador y periodo abierto.'],
            'contabilidad.comprobantes.borrador.cancelar' => ['modulo' => 'contabilidad', 'accion' => 'cancelar_borrador', 'descripcion' => 'Cancelar con motivo y auditoría comprobantes preliminares de un periodo abierto; no publica ni elimina líneas.'],
            'contabilidad.reglas_integracion.ver' => ['modulo' => 'contabilidad', 'accion' => 'ver_reglas_preliminares', 'descripcion' => 'Consultar reglas de integración guardadas para revisión profesional, sin automatizar ni contabilizar eventos.'],
            'contabilidad.reglas_integracion.gestionar' => ['modulo' => 'contabilidad', 'accion' => 'gestionar_reglas_preliminares', 'descripcion' => 'Crear y modificar borradores de reglas con cuentas de la empresa activa; no permite activarlas ni generar comprobantes.'],

            'activos_fijos.ver' => ['modulo' => 'contabilidad', 'accion' => 'ver_activos', 'descripcion' => 'Consultar el registro patrimonial y movimientos de activos fijos de la empresa.'],
            'activos_fijos.crear' => ['modulo' => 'contabilidad', 'accion' => 'crear_activos', 'descripcion' => 'Registrar altas patrimoniales sin generar asientos ni movimientos de inventario.'],
            'activos_fijos.editar' => ['modulo' => 'contabilidad', 'accion' => 'editar_activos', 'descripcion' => 'Actualizar la identificación descriptiva de activos vigentes.'],
            'activos_fijos.transferir' => ['modulo' => 'contabilidad', 'accion' => 'transferir_activos', 'descripcion' => 'Registrar transferencias de ubicación de activos con historial idempotente.'],
            'activos_fijos.dar_baja' => ['modulo' => 'contabilidad', 'accion' => 'dar_baja_activos', 'descripcion' => 'Registrar o revertir bajas patrimoniales auditadas, sin contabilización definitiva.'],
            'activos_fijos.gestionar_depreciacion' => ['modulo' => 'contabilidad', 'accion' => 'gestionar_depreciacion', 'descripcion' => 'Versionar supuestos de depreciación usados solo para simulación preliminar.'],
            'activos_fijos.simular_depreciacion' => ['modulo' => 'contabilidad', 'accion' => 'simular_depreciacion', 'descripcion' => 'Calcular escenarios matemáticos preliminares de depreciación sin asientos ni efecto tributario.'],

            'terceros.ver' => ['modulo' => 'terceros', 'accion' => 'ver', 'descripcion' => 'Consultar clientes y proveedores.'],
            'terceros.crear' => ['modulo' => 'terceros', 'accion' => 'crear', 'descripcion' => 'Registrar clientes y proveedores.'],
            'terceros.editar' => ['modulo' => 'terceros', 'accion' => 'editar', 'descripcion' => 'Modificar datos de clientes y proveedores.'],
            'terceros.eliminar' => ['modulo' => 'terceros', 'accion' => 'eliminar', 'descripcion' => 'Eliminar lógicamente terceros sin movimientos relacionados.'],

            'productos.ver' => ['modulo' => 'productos', 'accion' => 'ver', 'descripcion' => 'Consultar productos, categorías y unidades.'],
            'productos.crear' => ['modulo' => 'productos', 'accion' => 'crear', 'descripcion' => 'Registrar productos.'],
            'productos.editar' => ['modulo' => 'productos', 'accion' => 'editar', 'descripcion' => 'Modificar datos de productos.'],
            'productos.eliminar' => ['modulo' => 'productos', 'accion' => 'eliminar', 'descripcion' => 'Eliminar lógicamente productos, categorías o unidades sin relaciones que impidan su retiro.'],
            'productos.archivar' => ['modulo' => 'productos', 'accion' => 'archivar', 'descripcion' => 'Archivar productos sin borrar su historial.'],
            'productos.gestionar_precios' => ['modulo' => 'productos', 'accion' => 'gestionar_precios', 'descripcion' => 'Crear y modificar listas y precios de venta.'],

            'fabricacion.formulas.ver' => ['modulo' => 'fabricacion', 'accion' => 'ver_formulas', 'descripcion' => 'Consultar formulas de produccion y sus versiones publicadas.'],
            'fabricacion.formulas.gestionar' => ['modulo' => 'fabricacion', 'accion' => 'gestionar_formulas', 'descripcion' => 'Crear formulas y versiones borrador y publicar versiones para uso en ordenes.'],
            'fabricacion.ordenes.ver' => ['modulo' => 'fabricacion', 'accion' => 'ver_ordenes', 'descripcion' => 'Consultar ordenes planificadas y sus snapshots de formula y componentes.'],
            'fabricacion.ordenes.costos.ver' => ['modulo' => 'fabricacion', 'accion' => 'ver_costos_operativos', 'descripcion' => 'Consultar snapshots operativos separados de costos de materiales consumidos y mermados, sin costo de producto terminado ni contabilizacion.'],
            'fabricacion.ordenes.planificar' => ['modulo' => 'fabricacion', 'accion' => 'planificar_ordenes', 'descripcion' => 'Planificar ordenes desde una version publicada de una formula activa.'],
            'fabricacion.ordenes.consumir' => ['modulo' => 'fabricacion', 'accion' => 'consumir_materiales', 'descripcion' => 'Registrar consumos reales contra reservas activas y el kardex de inventario, sin confirmar producto terminado ni asientos.'],
            'fabricacion.ordenes.registrar_resultados' => ['modulo' => 'fabricacion', 'accion' => 'registrar_resultados_preliminares', 'descripcion' => 'Registrar resultados parciales de produccion como avance preliminar, sin ingreso de existencias, valorizacion, WIP, asientos ni cierre de orden.'],
            'fabricacion.ordenes.revertir_resultados' => ['modulo' => 'fabricacion', 'accion' => 'revertir_resultados_preliminares', 'descripcion' => 'Revertir registros preliminares incorrectos con motivo e historial inmutable, sin afectar inventario ni contabilidad.'],
            'fabricacion.ordenes.registrar_mermas' => ['modulo' => 'fabricacion', 'accion' => 'registrar_mermas', 'descripcion' => 'Autorizar mermas de materiales reservados con motivo, kardex e historial inmutable.'],
            'fabricacion.ordenes.cancelar' => ['modulo' => 'fabricacion', 'accion' => 'cancelar_ordenes', 'descripcion' => 'Cancelar ordenes que siguen planificadas y no han afectado el inventario.'],

            'inventario.ver' => ['modulo' => 'inventario', 'accion' => 'ver', 'descripcion' => 'Consultar existencias y movimientos.'],
            'inventario.almacenes.ver' => ['modulo' => 'inventario', 'accion' => 'ver_almacenes', 'descripcion' => 'Consultar almacenes de la empresa activa.'],
            'inventario.almacenes.gestionar' => ['modulo' => 'inventario', 'accion' => 'gestionar_almacenes', 'descripcion' => 'Crear, modificar y retirar lógicamente almacenes de la empresa activa.'],
            'inventario.niveles.gestionar' => ['modulo' => 'inventario', 'accion' => 'gestionar_niveles', 'descripcion' => 'Configurar cantidades mínimas y máximas por producto y almacén.'],
            'inventario.reservas.crear' => ['modulo' => 'inventario', 'accion' => 'crear_reservas', 'descripcion' => 'Reservar explícitamente existencias disponibles para líneas de pedidos de venta aprobados.'],
            'inventario.reservas.liberar' => ['modulo' => 'inventario', 'accion' => 'liberar_reservas', 'descripcion' => 'Liberar parcial o totalmente reservas de inventario de pedidos de venta.'],
            'inventario.movimientos.registrar' => ['modulo' => 'inventario', 'accion' => 'registrar_movimientos', 'descripcion' => 'Registrar saldos iniciales y entradas o salidas manuales con trazabilidad.'],
            'inventario.contar' => ['modulo' => 'inventario', 'accion' => 'contar', 'descripcion' => 'Registrar conteos físicos que generan solicitudes pendientes de ajuste.'],
            'inventario.ajustar' => ['modulo' => 'inventario', 'accion' => 'ajustar', 'descripcion' => 'Aplicar la diferencia de existencias al aprobar un conteo.'],
            'inventario.trasladar' => ['modulo' => 'inventario', 'accion' => 'trasladar', 'descripcion' => 'Trasladar existencias entre almacenes de la empresa.'],
            'inventario.aprobar_ajustes' => ['modulo' => 'inventario', 'accion' => 'aprobar_ajustes', 'descripcion' => 'Aprobar o rechazar solicitudes de ajuste antes de cambiar el saldo.'],
            'inventario.lotes.seleccion_manual' => ['modulo' => 'inventario', 'accion' => 'seleccion_manual_lotes', 'descripcion' => 'Elegir manualmente lotes para salidas con motivo auditado.'],
            'inventario.lotes.gestionar' => ['modulo' => 'inventario', 'accion' => 'gestionar_lotes', 'descripcion' => 'Poner lotes en cuarentena o liberar lotes no vencidos con motivo auditado.'],
            'inventario.lotes.dar_baja' => ['modulo' => 'inventario', 'accion' => 'dar_baja_lotes', 'descripcion' => 'Autorizar bajas físicas de cantidades por lote mediante movimientos trazables.'],
            'inventario.vencimientos.configurar' => ['modulo' => 'inventario', 'accion' => 'configurar_alertas_vencimiento', 'descripcion' => 'Configurar los días de anticipación de alertas de vencimiento.'],
            'inventario.trazabilidad.transicionar' => ['modulo' => 'inventario', 'accion' => 'transicionar_trazabilidad', 'descripcion' => 'Autorizar la transición contada y auditada de saldos históricos a trazabilidad.'],
            'inventario.cierres.ver' => ['modulo' => 'inventario', 'accion' => 'ver_cierres', 'descripcion' => 'Consultar snapshots históricos de inventario y sus versiones.'],
            'inventario.cierres.cerrar' => ['modulo' => 'inventario', 'accion' => 'cerrar_periodos', 'descripcion' => 'Crear snapshots auditables de periodos de inventario finalizados.'],
            'inventario.cierres.reabrir' => ['modulo' => 'inventario', 'accion' => 'reabrir_periodos', 'descripcion' => 'Reabrir un periodo cerrado con motivo y evento de auditoría.'],
            'inventario.recalculos.simular' => ['modulo' => 'inventario', 'accion' => 'simular_recalculos', 'descripcion' => 'Simular el recalculo cronologico de costo e inventario sin cambiar los saldos.'],
            'inventario.recalculos.ejecutar' => ['modulo' => 'inventario', 'accion' => 'ejecutar_recalculos', 'descripcion' => 'Aplicar un recalculo previamente simulado, auditado y compatible con los cierres.'],

            'compras.ver' => ['modulo' => 'compras', 'accion' => 'ver', 'descripcion' => 'Consultar órdenes, recepciones y compras.'],
            'compras.crear' => ['modulo' => 'compras', 'accion' => 'crear', 'descripcion' => 'Crear órdenes y documentos de compra.'],
            'compras.editar' => ['modulo' => 'compras', 'accion' => 'editar', 'descripcion' => 'Modificar compras aún no aprobadas.'],
            'compras.recibir' => ['modulo' => 'compras', 'accion' => 'recibir', 'descripcion' => 'Registrar recepción de mercadería comprada.'],
            'compras.aprobar' => ['modulo' => 'compras', 'accion' => 'aprobar', 'descripcion' => 'Aprobar compras antes de su contabilización.'],
            'compras.anular' => ['modulo' => 'compras', 'accion' => 'anular', 'descripcion' => 'Anular compras con las validaciones de estado correspondientes.'],
            'compras.importaciones.ver' => ['modulo' => 'compras', 'accion' => 'ver_seguimientos_importacion', 'descripcion' => 'Consultar expedientes operativos de embarques vinculados a órdenes y recepciones.'],
            'compras.importaciones.gestionar' => ['modulo' => 'compras', 'accion' => 'gestionar_seguimientos_importacion', 'descripcion' => 'Crear expedientes de embarque, registrar eventos y asociar recepciones de compra.'],
            'compras.devoluciones.ver' => ['modulo' => 'compras', 'accion' => 'ver_devoluciones', 'descripcion' => 'Consultar devoluciones de productos a proveedores.'],
            'compras.devoluciones.registrar' => ['modulo' => 'compras', 'accion' => 'registrar_devoluciones', 'descripcion' => 'Registrar devoluciones parciales de mercadería recibida, descontando existencias.'],
            'compras.devoluciones.revertir' => ['modulo' => 'compras', 'accion' => 'revertir_devoluciones', 'descripcion' => 'Registrar una reversión compensatoria e inmutable de una devolución de compra.'],
            'compras.facturas.ver' => ['modulo' => 'compras', 'accion' => 'ver_facturas_proveedor', 'descripcion' => 'Consultar facturas de proveedores y sus obligaciones de pago.'],
            'compras.facturas.registrar' => ['modulo' => 'compras', 'accion' => 'registrar_facturas_proveedor', 'descripcion' => 'Registrar borradores de facturas de proveedores vinculadas a compras y recepciones.'],
            'compras.facturas.confirmar' => ['modulo' => 'compras', 'accion' => 'confirmar_facturas_proveedor', 'descripcion' => 'Confirmar facturas de proveedores y generar cuentas por pagar.'],
            'compras.facturas.anular' => ['modulo' => 'compras', 'accion' => 'anular_borradores_facturas_proveedor', 'descripcion' => 'Anular borradores de facturas de proveedor sin crear obligaciones y conservar el motivo.'],

            'ventas.ver' => ['modulo' => 'ventas', 'accion' => 'ver', 'descripcion' => 'Consultar pedidos, despachos de productos y cumplimiento de servicios.'],
            'ventas.crear' => ['modulo' => 'ventas', 'accion' => 'crear', 'descripcion' => 'Crear pedidos de productos inventariables y servicios.'],
            'ventas.editar' => ['modulo' => 'ventas', 'accion' => 'editar', 'descripcion' => 'Modificar pedidos aún no aprobados.'],
            'ventas.aprobar' => ['modulo' => 'ventas', 'accion' => 'aprobar', 'descripcion' => 'Aprobar pedidos antes de su despacho.'],
            'ventas.despachar' => ['modulo' => 'ventas', 'accion' => 'despachar', 'descripcion' => 'Registrar despachos de productos inventariables mediante el kardex.'],
            'ventas.servicios.registrar' => ['modulo' => 'ventas', 'accion' => 'registrar_cumplimiento_servicios', 'descripcion' => 'Registrar el cumplimiento total o parcial de servicios vendidos, sin generar movimientos de inventario.'],
            'ventas.descuentos.aplicar' => ['modulo' => 'ventas', 'accion' => 'aplicar_descuentos', 'descripcion' => 'Aplicar descuentos porcentuales por línea y documento; no permite editar importes calculados.'],
            'ventas.anular' => ['modulo' => 'ventas', 'accion' => 'anular', 'descripcion' => 'Anular pedidos que todavía no tengan despachos.'],
            'ventas.devoluciones.ver' => ['modulo' => 'ventas', 'accion' => 'ver_devoluciones', 'descripcion' => 'Consultar devoluciones de productos recibidos de clientes.'],
            'ventas.devoluciones.registrar' => ['modulo' => 'ventas', 'accion' => 'registrar_devoluciones', 'descripcion' => 'Registrar devoluciones parciales de productos despachados y reponer existencias.'],
            'ventas.devoluciones.revertir' => ['modulo' => 'ventas', 'accion' => 'revertir_devoluciones', 'descripcion' => 'Registrar una reversión compensatoria e inmutable de una devolución de venta.'],
            'ventas.cotizaciones.ver' => ['modulo' => 'ventas', 'accion' => 'ver_cotizaciones', 'descripcion' => 'Consultar cotizaciones de la empresa activa.'],
            'ventas.cotizaciones.crear' => ['modulo' => 'ventas', 'accion' => 'crear_cotizaciones', 'descripcion' => 'Crear cotizaciones de productos inventariables y servicios.'],
            'ventas.cotizaciones.editar' => ['modulo' => 'ventas', 'accion' => 'editar_cotizaciones', 'descripcion' => 'Editar cotizaciones que continúan en borrador.'],
            'ventas.cotizaciones.registrar_respuesta' => ['modulo' => 'ventas', 'accion' => 'registrar_respuesta_cotizacion', 'descripcion' => 'Registrar que el cliente aceptó o rechazó una cotización.'],
            'ventas.cotizaciones.convertir' => ['modulo' => 'ventas', 'accion' => 'convertir_cotizacion', 'descripcion' => 'Convertir una cotización aceptada en un pedido.'],
            'ventas.cotizaciones.anular' => ['modulo' => 'ventas', 'accion' => 'anular_cotizaciones', 'descripcion' => 'Anular cotizaciones que no se hayan convertido en pedido.'],
            'ventas.series.ver' => ['modulo' => 'ventas', 'accion' => 'ver_series', 'descripcion' => 'Consultar las series de numeración de los documentos de venta de la empresa activa.'],
            'ventas.series.gestionar' => ['modulo' => 'ventas', 'accion' => 'gestionar_series', 'descripcion' => 'Crear series y cambiar serie predeterminada, estado y longitud del correlativo.'],
            'ventas.documentos_financieros.ver' => ['modulo' => 'ventas', 'accion' => 'ver_documentos_financieros', 'descripcion' => 'Consultar documentos comerciales no fiscales y su obligación de cobro.'],
            'ventas.documentos_financieros.confirmar' => ['modulo' => 'ventas', 'accion' => 'confirmar_documentos_financieros', 'descripcion' => 'Confirmar documentos comerciales no fiscales y generar una cuenta por cobrar.'],

            'caja.ver' => ['modulo' => 'caja', 'accion' => 'ver', 'descripcion' => 'Consultar cajas y movimientos de caja.'],
            'caja.configurar' => ['modulo' => 'caja', 'accion' => 'configurar', 'descripcion' => 'Crear, editar e inactivar cajas y medios de pago de la empresa.'],
            'caja.abrir' => ['modulo' => 'caja', 'accion' => 'abrir', 'descripcion' => 'Abrir una sesión de caja.'],
            'caja.cerrar' => ['modulo' => 'caja', 'accion' => 'cerrar', 'descripcion' => 'Cerrar y cuadrar una sesión de caja.'],
            'caja.registrar_ingresos' => ['modulo' => 'caja', 'accion' => 'registrar_ingresos', 'descripcion' => 'Registrar ingresos de efectivo.'],
            'caja.registrar_egresos' => ['modulo' => 'caja', 'accion' => 'registrar_egresos', 'descripcion' => 'Registrar egresos de efectivo.'],
            'caja.anular_movimientos' => ['modulo' => 'caja', 'accion' => 'anular_movimientos', 'descripcion' => 'Anular movimientos de caja según sus reglas de auditoría.'],

            'bancos.ver' => ['modulo' => 'bancos', 'accion' => 'ver', 'descripcion' => 'Consultar cuentas y movimientos bancarios.'],
            'bancos.configurar' => ['modulo' => 'bancos', 'accion' => 'configurar', 'descripcion' => 'Crear, editar e inactivar cuentas bancarias de la empresa.'],
            'bancos.registrar_movimientos' => ['modulo' => 'bancos', 'accion' => 'registrar_movimientos', 'descripcion' => 'Registrar movimientos bancarios.'],
            'bancos.conciliar' => ['modulo' => 'bancos', 'accion' => 'conciliar', 'descripcion' => 'Conciliar movimientos bancarios.'],

            'cuentas_por_cobrar.ver' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'ver', 'descripcion' => 'Consultar saldos y vencimientos de clientes.'],
            'cuentas_por_cobrar.registrar_cobros' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'registrar_cobros', 'descripcion' => 'Registrar cobros de clientes.'],
            'cuentas_por_cobrar.anular_cobros' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'anular_cobros', 'descripcion' => 'Anular cobros con las validaciones de auditoría correspondientes.'],
            'cuentas_por_cobrar.registrar_letras' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'registrar_letras', 'descripcion' => 'Registrar y gestionar letras vinculadas a vencimientos vigentes de clientes, sin crear deuda ni movimientos de tesorería.'],
            'cuentas_por_cobrar.anular_letras' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'anular_letras', 'descripcion' => 'Anular letras de clientes con motivo e historial inmutable.'],
            'cuentas_por_cobrar.registrar_ajustes' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'registrar_ajustes', 'descripcion' => 'Registrar ajustes comerciales no fiscales, incluidas notas de crédito y débito, y aplicar saldos a favor a obligaciones del mismo cliente y moneda.'],
            'cuentas_por_cobrar.anular_ajustes' => ['modulo' => 'cuentas_por_cobrar', 'accion' => 'anular_ajustes', 'descripcion' => 'Revertir notas de crédito y débito comerciales no fiscales con registro inmutable y trazable.'],

            'cuentas_por_pagar.ver' => ['modulo' => 'cuentas_por_pagar', 'accion' => 'ver', 'descripcion' => 'Consultar saldos y vencimientos de proveedores.'],
            'cuentas_por_pagar.registrar_pagos' => ['modulo' => 'cuentas_por_pagar', 'accion' => 'registrar_pagos', 'descripcion' => 'Registrar pagos a proveedores.'],
            'cuentas_por_pagar.registrar_letras' => ['modulo' => 'cuentas_por_pagar', 'accion' => 'registrar_letras', 'descripcion' => 'Registrar y gestionar letras vinculadas a vencimientos vigentes de proveedores, sin crear deuda ni movimientos de tesorería.'],
            'cuentas_por_pagar.anular_letras' => ['modulo' => 'cuentas_por_pagar', 'accion' => 'anular_letras', 'descripcion' => 'Anular letras de proveedores con motivo e historial inmutable.'],
            'cuentas_por_pagar.aprobar_pagos' => ['modulo' => 'cuentas_por_pagar', 'accion' => 'aprobar_pagos', 'descripcion' => 'Aprobar pagos a proveedores.'],

            'reportes.ver' => ['modulo' => 'reportes', 'accion' => 'ver', 'descripcion' => 'Consultar reportes empresariales autorizados.'],
            'reportes.exportar' => ['modulo' => 'reportes', 'accion' => 'exportar', 'descripcion' => 'Exportar reportes empresariales autorizados.'],
        ];
    }

    /** @return list<string> */
    public static function nombres(): array
    {
        return array_keys(self::permisos());
    }

    /**
     * Roles iniciales con privilegios separados por responsabilidad.
     * `administrador` recibe todos los permisos empresariales definidos aquí.
     *
     * @return array<string, array{nombre: string, descripcion: string, permisos: list<string>}>
     */
    public static function rolesIniciales(): array
    {
        return [
            'administrador' => [
                'nombre' => 'administrador',
                'descripcion' => 'Administra la empresa y todos sus módulos empresariales.',
                'permisos' => self::nombres(),
            ],
            'gerente' => [
                'nombre' => 'gerente',
                'descripcion' => 'Supervisa la operación integral y aprueba operaciones de negocio.',
                'permisos' => [
                    'empresas.ver', 'usuarios.roles.ver', 'configuracion.ver',
                    'sucursales.ver', 'sucursales.crear', 'sucursales.editar',
                    'terceros.ver', 'terceros.crear', 'terceros.editar', 'terceros.eliminar',
                    'productos.ver', 'productos.crear', 'productos.editar', 'productos.eliminar', 'productos.archivar', 'productos.gestionar_precios',
                    'fabricacion.formulas.ver', 'fabricacion.formulas.gestionar',
                    'fabricacion.ordenes.ver', 'fabricacion.ordenes.costos.ver', 'fabricacion.ordenes.planificar', 'fabricacion.ordenes.consumir', 'fabricacion.ordenes.registrar_mermas', 'fabricacion.ordenes.cancelar',
                    'fabricacion.ordenes.registrar_resultados', 'fabricacion.ordenes.revertir_resultados',
                    'inventario.ver', 'inventario.almacenes.ver', 'inventario.almacenes.gestionar', 'inventario.niveles.gestionar', 'inventario.reservas.crear', 'inventario.reservas.liberar', 'inventario.movimientos.registrar', 'inventario.contar', 'inventario.ajustar', 'inventario.trasladar', 'inventario.aprobar_ajustes', 'inventario.lotes.seleccion_manual', 'inventario.lotes.gestionar', 'inventario.lotes.dar_baja', 'inventario.vencimientos.configurar', 'inventario.cierres.ver', 'inventario.cierres.cerrar', 'inventario.cierres.reabrir', 'inventario.recalculos.simular', 'inventario.recalculos.ejecutar',
                    'compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir', 'compras.aprobar', 'compras.anular',
                    'compras.importaciones.ver', 'compras.importaciones.gestionar',
                    'compras.devoluciones.ver', 'compras.devoluciones.registrar',
                    'compras.devoluciones.revertir',
                    'compras.facturas.ver', 'compras.facturas.registrar', 'compras.facturas.confirmar', 'compras.facturas.anular',
                    'ventas.ver', 'ventas.crear', 'ventas.editar', 'ventas.aprobar', 'ventas.despachar', 'ventas.servicios.registrar', 'ventas.descuentos.aplicar', 'ventas.anular',
                    'ventas.devoluciones.ver', 'ventas.devoluciones.registrar',
                    'ventas.devoluciones.revertir',
                    'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.cotizaciones.editar', 'ventas.cotizaciones.registrar_respuesta', 'ventas.cotizaciones.convertir', 'ventas.cotizaciones.anular',
                    'ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar',
                    'caja.ver', 'caja.configurar', 'caja.abrir', 'caja.cerrar', 'caja.registrar_ingresos', 'caja.registrar_egresos', 'caja.anular_movimientos',
                    'bancos.ver', 'bancos.configurar', 'bancos.registrar_movimientos', 'bancos.conciliar',
                    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'cuentas_por_cobrar.anular_cobros', 'cuentas_por_cobrar.registrar_letras', 'cuentas_por_cobrar.anular_letras', 'cuentas_por_cobrar.registrar_ajustes', 'cuentas_por_cobrar.anular_ajustes',
                    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'cuentas_por_pagar.registrar_letras', 'cuentas_por_pagar.anular_letras', 'cuentas_por_pagar.aprobar_pagos',
                    'contabilidad.cuentas.ver', 'contabilidad.cuentas.gestionar', 'contabilidad.centros_costo.ver', 'contabilidad.centros_costo.gestionar', 'contabilidad.periodos.ver', 'contabilidad.periodos.gestionar',
                    'contabilidad.comprobantes.ver', 'contabilidad.comprobantes.borrador.crear', 'contabilidad.comprobantes.borrador.editar', 'contabilidad.comprobantes.borrador.cancelar',
                    'contabilidad.reglas_integracion.ver', 'contabilidad.reglas_integracion.gestionar',
                    'activos_fijos.ver', 'activos_fijos.crear', 'activos_fijos.editar', 'activos_fijos.transferir', 'activos_fijos.dar_baja', 'activos_fijos.simular_depreciacion',
                    'reportes.ver', 'reportes.exportar',
                ],
            ],
            'supervisor' => [
                'nombre' => 'supervisor',
                'descripcion' => 'Supervisa equipos operativos y autoriza ajustes y operaciones designadas.',
                'permisos' => [
                    'terceros.ver', 'productos.ver', 'sucursales.ver', 'fabricacion.formulas.ver', 'fabricacion.ordenes.ver', 'fabricacion.ordenes.consumir', 'fabricacion.ordenes.registrar_resultados',
                    'inventario.ver', 'inventario.almacenes.ver', 'inventario.niveles.gestionar', 'inventario.reservas.crear', 'inventario.reservas.liberar', 'inventario.contar', 'inventario.ajustar', 'inventario.aprobar_ajustes', 'inventario.lotes.seleccion_manual', 'inventario.lotes.gestionar', 'inventario.lotes.dar_baja', 'inventario.cierres.ver', 'inventario.cierres.cerrar', 'inventario.recalculos.simular',
                    'compras.ver', 'compras.aprobar', 'compras.anular', 'compras.importaciones.ver',
                    'compras.facturas.ver',
                    'ventas.ver', 'ventas.aprobar', 'ventas.servicios.registrar', 'ventas.descuentos.aplicar', 'ventas.anular',
                    'ventas.devoluciones.ver', 'ventas.devoluciones.registrar', 'compras.devoluciones.ver',
                    'compras.devoluciones.revertir', 'ventas.devoluciones.revertir',
                    'ventas.cotizaciones.ver', 'ventas.cotizaciones.registrar_respuesta', 'ventas.cotizaciones.convertir', 'ventas.cotizaciones.anular',
                    'ventas.series.ver', 'ventas.series.gestionar',
                    'ventas.documentos_financieros.ver',
                    'caja.ver', 'caja.abrir', 'caja.cerrar', 'caja.registrar_ingresos', 'caja.registrar_egresos', 'caja.anular_movimientos',
                    'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'reportes.ver',
                    'contabilidad.cuentas.ver', 'contabilidad.centros_costo.ver', 'contabilidad.periodos.ver', 'contabilidad.comprobantes.ver',
                    'contabilidad.reglas_integracion.ver',
                    'activos_fijos.ver',
                ],
            ],
            'vendedor' => [
                'nombre' => 'vendedor',
                'descripcion' => 'Gestiona clientes y prepara ventas y cobros sin aprobar ni anular operaciones.',
                'permisos' => [
                    'terceros.ver', 'terceros.crear', 'terceros.editar', 'productos.ver',
                    'ventas.ver', 'ventas.crear', 'ventas.editar', 'ventas.servicios.registrar',
                    'ventas.devoluciones.ver',
                    'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.cotizaciones.editar', 'ventas.cotizaciones.registrar_respuesta', 'ventas.cotizaciones.convertir',
                    'ventas.documentos_financieros.ver',
                    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos',
                ],
            ],
            'almacenero' => [
                'nombre' => 'almacenero',
                'descripcion' => 'Registra conteos, traslados y recepción física de mercadería.',
                'permisos' => [
                    'productos.ver', 'inventario.ver', 'inventario.almacenes.ver', 'inventario.reservas.crear', 'inventario.contar', 'inventario.trasladar',
                    'compras.ver', 'compras.recibir', 'compras.importaciones.ver',
                    'compras.devoluciones.ver',
                    'ventas.ver', 'ventas.despachar',
                ],
            ],
            'compras' => [
                'nombre' => 'compras',
                'descripcion' => 'Prepara compras y recepciones; no puede aprobar las compras que registra.',
                'permisos' => [
                    'terceros.ver', 'terceros.crear', 'terceros.editar', 'productos.ver',
                    'compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir',
                    'compras.importaciones.ver', 'compras.importaciones.gestionar',
                    'compras.facturas.ver', 'compras.facturas.registrar',
                    'compras.devoluciones.ver', 'compras.devoluciones.registrar',
                ],
            ],
            'contabilidad' => [
                'nombre' => 'contabilidad',
                'descripcion' => 'Consulta operaciones y registra movimientos contables, cobros y pagos.',
                'permisos' => [
                    'terceros.ver', 'productos.ver', 'compras.ver', 'compras.importaciones.ver', 'ventas.ver', 'caja.ver',
                    'compras.devoluciones.ver', 'ventas.devoluciones.ver',
                    'compras.facturas.ver', 'compras.facturas.confirmar',
                    'bancos.ver', 'bancos.registrar_movimientos', 'bancos.conciliar',
                    'ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar',
                    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'cuentas_por_cobrar.anular_cobros', 'cuentas_por_cobrar.registrar_letras', 'cuentas_por_cobrar.anular_letras', 'cuentas_por_cobrar.registrar_ajustes', 'cuentas_por_cobrar.anular_ajustes',
                    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'cuentas_por_pagar.registrar_letras', 'cuentas_por_pagar.anular_letras', 'reportes.ver', 'reportes.exportar',
                    'contabilidad.cuentas.ver', 'contabilidad.cuentas.gestionar', 'contabilidad.centros_costo.ver', 'contabilidad.centros_costo.gestionar', 'contabilidad.periodos.ver',
                    'contabilidad.comprobantes.ver', 'contabilidad.comprobantes.borrador.crear', 'contabilidad.comprobantes.borrador.editar', 'contabilidad.comprobantes.borrador.cancelar',
                    'contabilidad.reglas_integracion.ver', 'contabilidad.reglas_integracion.gestionar',
                    'activos_fijos.ver', 'activos_fijos.gestionar_depreciacion', 'activos_fijos.simular_depreciacion',
                ],
            ],
            'consulta' => [
                'nombre' => 'consulta',
                'descripcion' => 'Acceso de solo lectura a información operativa y reportes empresariales.',
                'permisos' => [
                    'terceros.ver', 'productos.ver', 'sucursales.ver', 'inventario.ver', 'inventario.almacenes.ver', 'compras.ver', 'compras.importaciones.ver', 'ventas.ver', 'ventas.cotizaciones.ver',
                    'compras.devoluciones.ver', 'ventas.devoluciones.ver',
                    'compras.facturas.ver',
                    'caja.ver', 'bancos.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'reportes.ver', 'activos_fijos.ver',
                ],
            ],
        ];
    }
}
