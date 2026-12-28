export const RUTAS_ERP = [
  { key: 'dashboard', page: 'dashboard', label: 'Inicio', group: null, route: 'inicio', icon: 'home' },
  { key: 'cotizaciones', page: 'cotizaciones', label: 'Cotizaciones', group: 'comercial', route: 'comercial/cotizaciones', icon: 'quote' },
  { key: 'pedidos_y_notas_venta', page: 'ventas', label: 'Pedidos y notas de venta', group: 'comercial', route: 'comercial/pedidos-y-notas-de-venta', icon: 'cart' },
  { key: 'facturacion_venta', page: 'facturacion_venta', label: 'Facturación', group: 'comercial', route: 'comercial/facturacion', icon: 'receipt' },
  { key: 'listas_precios', page: 'listas_precios', label: 'Listas de precios', group: 'comercial', route: 'comercial/listas-de-precios', icon: 'tag' },
  { key: 'reportes', page: 'reportes', label: 'Reportes', group: 'comercial', route: 'comercial/reportes', icon: 'chart' },
  { key: 'solicitudes_compra', page: 'solicitudes_compra', label: 'Solicitudes de compra', group: 'compras', route: 'compras/solicitudes', icon: 'document' },
  { key: 'compras', page: 'compras', label: 'Órdenes y recepciones', group: 'compras', route: 'compras/ordenes-y-recepciones', icon: 'cart' },
  { key: 'facturas_proveedor', page: 'facturas_proveedor', label: 'Facturas de proveedores', group: 'compras', route: 'compras/facturas-de-proveedores', icon: 'receipt' },
  { key: 'importaciones', page: 'importaciones', label: 'Seguimiento de importaciones', group: 'compras', route: 'compras/importaciones', icon: 'receipt' },
  { key: 'existencias', page: 'existencias', label: 'Existencias', group: 'almacenes', route: 'almacenes/existencias', icon: 'boxes' },
  { key: 'ajustes_inventario', page: 'ajustes_inventario', label: 'Conteos y ajustes', group: 'almacenes', route: 'almacenes/conteos-y-ajustes', icon: 'check' },
  { key: 'transferencias_inventario', page: 'transferencias_inventario', label: 'Traslados', group: 'almacenes', route: 'almacenes/traslados', icon: 'arrows' },
  { key: 'niveles_stock', page: 'niveles_stock', label: 'Niveles de stock', group: 'almacenes', route: 'almacenes/niveles-de-stock', icon: 'layers' },
  { key: 'kardex', page: 'kardex', label: 'Kardex', group: 'almacenes', route: 'almacenes/kardex', icon: 'layers' },
  { key: 'trazabilidad_inventario', page: 'trazabilidad_inventario', label: 'Lotes, series y vencimientos', group: 'almacenes', route: 'almacenes/trazabilidad', icon: 'box' },
  { key: 'cierres_inventario', page: 'cierres_inventario', label: 'Cierres de inventario', group: 'almacenes', route: 'almacenes/cierres', icon: 'document' },
  { key: 'recalculos_inventario', page: 'recalculos_inventario', label: 'Recálculo retroactivo', group: 'almacenes', route: 'almacenes/recalculo-retroactivo', icon: 'layers' },
  { key: 'fabricacion_formulas', page: 'fabricacion_formulas', label: 'Fórmulas de producción', group: 'almacenes', route: 'almacenes/formulas-de-produccion', icon: 'layers' },
  { key: 'fabricacion_ordenes', page: 'fabricacion_ordenes', label: 'Órdenes de producción', group: 'almacenes', route: 'almacenes/ordenes-de-produccion', icon: 'check' },
  { key: 'reporte_fabricacion', page: 'reporte_fabricacion', label: 'Reporte de fabricación', group: 'almacenes', route: 'almacenes/reporte-de-fabricacion', icon: 'chart' },
  { key: 'contabilidad', page: 'contabilidad', label: 'Contabilidad preliminar', group: 'contabilidad', route: 'contabilidad/borradores', icon: 'document' },
  { key: 'activos_fijos', page: 'activos_fijos', label: 'Activos fijos', group: 'contabilidad', route: 'contabilidad/activos-fijos', icon: 'building' },
  { key: 'cuentas_por_cobrar', page: 'cuentas_por_cobrar', label: 'Cuentas por cobrar', group: 'tesoreria', route: 'tesoreria/cuentas-por-cobrar', icon: 'wallet' },
  { key: 'cuentas_por_pagar', page: 'cuentas_por_pagar', label: 'Cuentas por pagar', group: 'tesoreria', route: 'tesoreria/cuentas-por-pagar', icon: 'wallet' },
  { key: 'antiguedad_saldos', page: 'antiguedad_saldos', label: 'Antigüedad de saldos', group: 'tesoreria', route: 'tesoreria/antiguedad-de-saldos', icon: 'chart' },
  { key: 'letras_por_cobrar', page: 'letras_por_cobrar', label: 'Letras por cobrar', group: 'tesoreria', route: 'tesoreria/letras-por-cobrar', icon: 'receipt' },
  { key: 'letras_por_pagar', page: 'letras_por_pagar', label: 'Letras por pagar', group: 'tesoreria', route: 'tesoreria/letras-por-pagar', icon: 'receipt' },
  { key: 'cobros', page: 'cobros', label: 'Cobranzas', group: 'tesoreria', route: 'tesoreria/cobranzas', icon: 'arrow-down' },
  { key: 'pagos', page: 'pagos', label: 'Pagos', group: 'tesoreria', route: 'tesoreria/pagos', icon: 'arrow-up' },
  { key: 'cajas', page: 'cajas', label: 'Cajas', group: 'tesoreria', route: 'tesoreria/cajas', icon: 'cash' },
  { key: 'sesiones_caja', page: 'sesiones_caja', label: 'Sesiones de caja', group: 'tesoreria', route: 'tesoreria/sesiones-de-caja', icon: 'clock' },
  { key: 'cuentas_bancarias', page: 'cuentas_bancarias', label: 'Cuentas bancarias', group: 'tesoreria', route: 'tesoreria/cuentas-bancarias', icon: 'bank' },
  { key: 'conciliaciones_bancarias', page: 'conciliaciones_bancarias', label: 'Conciliación bancaria', group: 'tesoreria', route: 'tesoreria/conciliacion-bancaria', icon: 'check' },
  { key: 'medios_pago', page: 'medios_pago', label: 'Medios de pago', group: 'tesoreria', route: 'tesoreria/medios-de-pago', icon: 'card' },
  { key: 'movimientos_tesoreria', page: 'movimientos_tesoreria', label: 'Movimientos', group: 'tesoreria', route: 'tesoreria/movimientos', icon: 'arrows' },
  { key: 'terceros', page: 'terceros', label: 'Clientes y proveedores', group: 'maestros', route: 'maestros/terceros', icon: 'users' },
  { key: 'productos', page: 'productos', label: 'Productos y servicios', group: 'maestros', route: 'maestros/productos-y-servicios', icon: 'box' },
  { key: 'categorias', page: 'categorias', label: 'Categorías', group: 'maestros', route: 'maestros/categorias', icon: 'grid' },
  { key: 'unidades', page: 'unidades', label: 'Unidades de medida', group: 'maestros', route: 'maestros/unidades-de-medida', icon: 'ruler' },
  { key: 'almacenes', page: 'almacenes', label: 'Almacenes', group: 'maestros', route: 'maestros/almacenes', icon: 'warehouse' },
  { key: 'sucursales', page: 'sucursales', label: 'Sucursales', group: 'maestros', route: 'maestros/sucursales', icon: 'building' },
  { key: 'tipos_cambio', page: 'tipos_cambio', label: 'Tipos de cambio', group: 'maestros', route: 'maestros/tipos-de-cambio', icon: 'chart' },
  { key: 'empresa', page: 'empresa', label: 'Empresa', group: 'administracion', route: 'administracion/empresa', icon: 'building' },
  { key: 'configuracion', page: 'configuracion', label: 'Configuración', group: 'administracion', route: 'administracion/configuracion', icon: 'settings' },
  { key: 'politica_contable', page: 'politica_contable', label: 'Política contable', group: 'administracion', route: 'administracion/politica-contable', icon: 'document' },
  { key: 'usuarios', page: 'usuarios', label: 'Usuarios', group: 'administracion', route: 'administracion/usuarios', icon: 'users' },
  { key: 'roles', page: 'roles', label: 'Roles y permisos', group: 'administracion', route: 'administracion/roles-y-permisos', icon: 'shield' },
  { key: 'sesiones_usuario', page: 'sesiones_usuario', label: 'Sesiones API', group: 'administracion', route: 'administracion/sesiones-api', icon: 'key', hidden: true },
];

export const GRUPOS_ERP = [
  { id: 'comercial', label: 'Comercial', icon: 'briefcase' },
  { id: 'compras', label: 'Compras', icon: 'cart' },
  { id: 'almacenes', label: 'Almacenes', icon: 'boxes' },
  { id: 'tesoreria', label: 'Tesorería', icon: 'wallet' },
  { id: 'contabilidad', label: 'Contabilidad', icon: 'document' },
  { id: 'maestros', label: 'Maestros', icon: 'grid' },
  { id: 'administracion', label: 'Administración', icon: 'settings' },
];

export function obtenerRutaERP(hash = '') {
  const ruta = String(hash).replace(/^#\/?/, '').replace(/\/$/, '');
  const rutasAnteriores = {
    'comercial/pedidos': 'comercial/pedidos-y-notas-de-venta',
    'comercial/notas-de-venta': 'comercial/pedidos-y-notas-de-venta',
    'comercial/documentos-financieros': 'comercial/facturacion',
    'comercial/notas-de-credito': 'comercial/facturacion',
    'comercial/notas-de-debito': 'comercial/facturacion',
  };
  const rutaActual = rutasAnteriores[ruta] ?? ruta;

  return RUTAS_ERP.find((item) => item.route === rutaActual) ?? RUTAS_ERP[0];
}

export function obtenerRutaPorPagina(pagina) {
  const paginaActual = pagina === 'notas_venta' ? 'ventas' : pagina;

  return RUTAS_ERP.find((item) => item.page === paginaActual) ?? RUTAS_ERP[0];
}
