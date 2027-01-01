import { Fragment, lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import { fechaISOEnZona, formatearFechaEnZona, primerDiaDelMesISO, rangoFechasDentroDeLimite, sumarDiasISO } from './fechasEmpresa.js';
import { agruparSaldosPorMoneda } from './resumenSaldosTesoreria.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import TipoCambioSunatField from './TipoCambioSunatField.jsx';
import NavegacionERP, { GRUPOS_ERP, IconoNavegacion } from './NavegacionERP.jsx';
import { obtenerRutaERP, obtenerRutaPorPagina, RUTAS_ERP } from './navegacion.js';
import { useAccessibleDialogs } from './useAccessibleDialogs.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import BonificacionCantidadField from './BonificacionCantidadField.jsx';
import BotonAccion from './BotonAccion.jsx';
import './bonificaciones-comerciales.css';
import './acciones.css';

const DiferenciasCambioOperativasPanel = lazy(() => import('./DiferenciasCambioOperativasPanel.jsx'));
const AntiguedadSaldosPage = lazy(() => import('./TreasuryPages.jsx').then((module) => ({ default: module.AntiguedadSaldosPage })));
const AplicarSaldoNotaCredito = lazy(() => import('./TreasuryPages.jsx').then((module) => ({ default: module.AplicarSaldoNotaCredito })));
const OperacionDetalle = lazy(() => import('./TreasuryPages.jsx').then((module) => ({ default: module.OperacionDetalle })));
const MovimientosTesoreriaPage = lazy(() => import('./TreasuryPages.jsx').then((module) => ({ default: module.MovimientosTesoreriaPage })));
const OperacionesFinancierasPage = lazy(() => import('./TreasuryPages.jsx').then((module) => ({ default: module.OperacionesFinancierasPage })));
const SesionesCajaPage = lazy(() => import('./TreasuryPages.jsx').then((module) => ({ default: module.SesionesCajaPage })));
const ConciliacionBancariaPage = lazy(() => import('./ConciliacionBancariaPage.jsx').then((module) => ({ default: module.ConciliacionBancariaPage })));
const FacturasProveedorPage = lazy(() => import('./FacturasProveedorPage.jsx').then((module) => ({ default: module.FacturasProveedorPage })));
const ImportacionesPage = lazy(() => import('./ImportacionesPage.jsx'));
const DocumentoFinancieroVentaPage = lazy(() => import('./DocumentoFinancieroVentaPage.jsx').then((module) => ({ default: module.DocumentoFinancieroVentaPage })));
const UserSessionsPage = lazy(() => import('./UserSessionsPage.jsx'));
const TiposCambioPage = lazy(() => import('./TiposCambioPage.jsx'));
const InventarioNivelesPage = lazy(() => import('./InventarioNivelesPage.jsx'));
const InventarioTrazabilidadPage = lazy(() => import('./InventarioTrazabilidadPage.jsx'));
const InventarioAjustesPage = lazy(() => import('./InventarioAjustesPage.jsx'));
const InventarioTransferenciasPage = lazy(() => import('./InventarioTransferenciasPage.jsx'));
const CierresInventarioPage = lazy(() => import('./CierresInventarioPage.jsx'));
const RecalculosInventarioPage = lazy(() => import('./RecalculosInventarioPage.jsx'));
const LetrasFinancierasPage = lazy(() => import('./LetrasFinancierasPage.jsx'));
const NotasDebitoVentaPage = lazy(() => import('./NotasDebitoVentaPage.jsx'));
const FabricacionFormulasPage = lazy(() => import('./FabricacionFormulasPage.jsx'));
const FabricacionOrdenesPage = lazy(() => import('./FabricacionOrdenesPage.jsx'));
const ReporteFabricacionOperativaPage = lazy(() => import('./ReporteFabricacionOperativaPage.jsx'));
const ReportesEmpresarialesPanel = lazy(() => import('./ReportesEmpresarialesPanel.jsx'));
const ContabilidadPreliminarPage = lazy(() => import('./ContabilidadPreliminarPage.jsx'));
const PoliticaContablePage = lazy(() => import('./PoliticaContablePage.jsx'));
const SolicitudesCompraPanel = lazy(() => import('./SolicitudesCompraPanel.jsx'));
const ActivosFijosPage = lazy(() => import('./ActivosFijosPage.jsx'));
const InvitacionesEmpresaPanel = lazy(() => import('./InvitacionesEmpresaPanel.jsx'));
const InvitacionEmpresaPage = lazy(() => import('./InvitacionEmpresaPage.jsx'));
const RestablecerContrasenaPage = lazy(() => import('./RestablecerContrasenaPage.jsx'));

const RESOURCE_PAGINATED_MODULES = new Set([
  'usuarios', 'terceros', 'categorias', 'unidades', 'productos', 'listas_precios', 'almacenes', 'existencias',
  'compras', 'ventas', 'cotizaciones', 'cajas', 'cuentas_bancarias', 'medios_pago', 'notas_venta', 'cuentas_por_cobrar', 'cuentas_por_pagar',
  'notas_credito_venta',
]);
const RESOURCE_SEARCHABLE_MODULES = new Set([
  'terceros', 'categorias', 'unidades', 'productos', 'almacenes', 'compras', 'ventas', 'cotizaciones', 'listas_precios',
  'notas_venta', 'cajas', 'cuentas_bancarias', 'medios_pago',
]);
const RESOURCE_ACTIVE_FILTER_MODULES = new Set([
  'terceros', 'categorias', 'unidades', 'productos', 'almacenes', 'listas_precios', 'cajas', 'cuentas_bancarias', 'medios_pago',
]);
const RESOURCE_DATE_FILTERS = {
  notas_venta: { desde: 'desde', hasta: 'hasta', etiqueta: 'Fecha' },
  cuentas_por_cobrar: { desde: 'vencimiento_desde', hasta: 'vencimiento_hasta', etiqueta: 'Vencimiento' },
  cuentas_por_pagar: { desde: 'vencimiento_desde', hasta: 'vencimiento_hasta', etiqueta: 'Vencimiento' },
};
const EMPTY_DATE_RANGE = Object.freeze({ desde: '', hasta: '' });
const RESOURCE_STATUS_FILTERS = {
  compras: [
    ['borrador', 'Borrador'], ['aprobada', 'Aprobada'], ['recepcion_parcial', 'Recepción parcial'], ['recibida', 'Recibida'], ['anulada', 'Anulada'],
  ],
  ventas: [
    ['borrador', 'Borrador'], ['aprobado', 'Aprobado'], ['despacho_parcial', 'Despacho parcial'], ['despachado', 'Despachado'], ['anulado', 'Anulado'],
  ],
};

const MODULES = [
  { id: 'cierres_inventario', label: 'Cierres de inventario', icon: 'document', permission: 'inventario.cierres.ver', endpoint: '/inventario/cierres', key: 'cierres' },
  { id: 'recalculos_inventario', label: 'Recálculo retroactivo', icon: 'document', permission: 'inventario.recalculos.simular' },
  { id: 'letras_por_cobrar', label: 'Letras por cobrar', icon: 'receipt', permission: 'cuentas_por_cobrar.ver', endpoint: '/letras-por-cobrar', key: 'letras_por_cobrar' },
  { id: 'letras_por_pagar', label: 'Letras por pagar', icon: 'receipt', permission: 'cuentas_por_pagar.ver', endpoint: '/letras-por-pagar', key: 'letras_por_pagar' },
  { id: 'facturacion_venta', label: 'Facturación', icon: 'receipt', permission: 'ventas.documentos_financieros.ver' },
  { id: 'notas_debito_venta', internalOnly: true, label: 'Notas de débito comerciales', icon: 'document', permission: 'cuentas_por_cobrar.ver' },
  { id: 'notas_credito_venta', internalOnly: true, label: 'Notas de crédito comerciales', icon: 'document', permission: 'cuentas_por_cobrar.ver', endpoint: '/notas-credito-venta', key: 'notas_credito', columns: [['numero', 'Nota'], ['fecha', 'Fecha'], ['cliente.razon_social', 'Cliente'], ['naturaleza', 'Naturaleza'], ['moneda', 'Moneda'], ['importe_total', 'Importe'], ['importe_aplicado', 'Aplicado'], ['saldo_favor_disponible', 'Saldo a favor'], ['reversion.id', 'Revertida']] },
  { id: 'solicitudes_compra', label: 'Solicitudes de compra', icon: 'document', permission: 'compras.ver', endpoint: '/solicitudes-compra', key: 'solicitudes' },
  { id: 'activos_fijos', label: 'Activos fijos', icon: 'building', permission: 'activos_fijos.ver', endpoint: '/activos-fijos', key: 'activos_fijos' },
  { id: 'usuarios', label: 'Usuarios', icon: '◉', permission: 'usuarios.roles.ver', endpoint: '/usuarios', key: 'usuarios', createPermission: 'usuarios.roles.gestionar', fields: [
    { name: 'email', label: 'Correo de la cuenta', required: true, type: 'email' },
    { name: 'rol_id', label: 'Rol inicial', required: true, type: 'select', optionsEndpoint: '/roles', optionsKey: 'roles', optionLabel: 'name', optionValue: 'id' },
  ], columns: [['usuario.nombre', 'Nombre'], ['usuario.correo', 'Correo'], ['membresia.activa', 'Membresía']], },
  { id: 'empresa', label: 'Perfil de empresa', icon: '⌂', permission: 'empresas.ver', endpoint: '/empresa', key: 'empresa' },
  { id: 'sucursales', label: 'Sucursales', icon: '⌖', permission: 'sucursales.ver', endpoint: '/sucursales', key: 'sucursales', recordKey: 'sucursal', createPermission: 'sucursales.crear', editPermission: 'sucursales.editar', deletePermission: 'sucursales.eliminar', fields: [
    { name: 'codigo', label: 'Código', required: true, maxLength: 20 }, { name: 'nombre', label: 'Nombre', required: true, maxLength: 150 },
    { name: 'direccion', label: 'Dirección', maxLength: 255 }, { name: 'telefono', label: 'Teléfono', maxLength: 30 }, { name: 'correo', label: 'Correo', type: 'email', maxLength: 255 },
    { name: 'es_principal', label: 'Sucursal principal', type: 'checkbox' }, { name: 'activo', label: 'Activa', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Sucursal'], ['direccion', 'Dirección'], ['telefono', 'Teléfono'], ['correo', 'Correo'], ['es_principal', 'Principal'], ['activo', 'Activa']], },
  { id: 'tipos_cambio', label: 'Tipos de cambio', icon: 'chart', permission: 'configuracion.ver' },
  { id: 'reportes', label: 'Reportes', icon: '▥', permission: 'reportes.ver', endpoint: '/reportes/resumen', key: 'reporte' },
  { id: 'roles', label: 'Roles y permisos', icon: '◇', permission: 'roles.ver', endpoint: '/roles', key: 'roles', createPermission: 'roles.crear', fields: [
    { name: 'nombre', label: 'Nombre del rol', required: true }, { name: 'descripcion', label: 'Descripción', type: 'textarea' },
  ], columns: [['name', 'Rol'], ['descripcion', 'Descripción'], ['codigo_sistema', 'Tipo']], },
  { id: 'terceros', label: 'Clientes y proveedores', icon: '▤', permission: 'terceros.ver', endpoint: '/terceros', key: 'terceros', recordKey: 'tercero', createPermission: 'terceros.crear', editPermission: 'terceros.editar', deletePermission: 'terceros.eliminar', fields: [
    { name: 'razon_social', label: 'Razón social', required: true }, { name: 'nombre_comercial', label: 'Nombre comercial', help: 'Nombre corto sugerido desde la razón social; puedes editarlo.' },
    { name: 'tipo_documento', label: 'Tipo de documento', type: 'select', options: [['6', 'RUC'], ['1', 'DNI']] }, { name: 'numero_documento', label: 'Número de documento' },
    { name: 'correo', label: 'Correo', type: 'email' }, { name: 'telefono', label: 'Teléfono' },
    { name: 'direccion', label: 'Dirección fiscal', type: 'textarea', maxLength: 255, help: 'Domicilio sugerido del padrón SUNAT; verifica la fecha de corte al consultar.' },
    { name: 'es_cliente', label: 'Es cliente', type: 'checkbox' }, { name: 'es_proveedor', label: 'Es proveedor', type: 'checkbox' },
    { name: 'activo', label: 'Activo', type: 'checkbox', defaultValue: true },
  ], columns: [['razon_social', 'Razón social'], ['numero_documento', 'Documento'], ['correo', 'Correo'], ['es_cliente', 'Cliente'], ['es_proveedor', 'Proveedor'], ['activo', 'Activo']], },
  { id: 'categorias', label: 'Categorías', icon: '▦', permission: 'productos.ver', endpoint: '/categorias-productos', key: 'categorias', recordKey: 'categoria', createPermission: 'productos.crear', editPermission: 'productos.editar', deletePermission: 'productos.eliminar', fields: [
    { name: 'codigo', label: 'Código', required: true }, { name: 'nombre', label: 'Nombre', required: true }, { name: 'descripcion', label: 'Descripción', type: 'textarea' }, { name: 'activo', label: 'Activa', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Categoría'], ['productos_count', 'Productos'], ['activo', 'Activa']], },
  { id: 'unidades', label: 'Unidades de medida', icon: '◫', permission: 'productos.ver', endpoint: '/unidades-medida', key: 'unidades_medida', recordKey: 'unidad_medida', createPermission: 'productos.crear', editPermission: 'productos.editar', deletePermission: 'productos.eliminar', fields: [
    { name: 'codigo', label: 'Código interno', required: true, help: 'El catálogo estándar de SUNAT se carga automáticamente al abrir esta gestión. Crea aquí solo unidades particulares de tu empresa.' }, { name: 'descripcion', label: 'Descripción', required: true }, { name: 'simbolo', label: 'Abreviatura visible' }, { name: 'codigo_sunat', label: 'Código del Catálogo SUNAT', maxLength: 3, pattern: '[A-Za-z0-9]{1,3}', help: 'Las unidades oficiales precargadas ya tienen asignado su código SUNAT.' }, { name: 'activo', label: 'Activa', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['descripcion', 'Unidad'], ['simbolo', 'Símbolo'], ['codigo_sunat', 'Código SUNAT'], ['activo', 'Activa']], },
  { id: 'productos', label: 'Productos y servicios', icon: '▣', permission: 'productos.ver', endpoint: '/productos', key: 'productos', recordKey: 'producto', createPermission: 'productos.crear', editPermission: 'productos.editar', deletePermission: 'productos.eliminar', fields: [
    { name: 'codigo', label: 'Código interno', required: true }, { name: 'nombre', label: 'Nombre', required: true },
    { name: 'tipo', label: 'Tipo', type: 'select', required: true, help: 'Elige Producto para administrar existencias o Servicio para registrar una prestación.', options: [['producto', 'Producto'], ['servicio', 'Servicio']] },
    { name: 'unidad_medida_id', label: 'Unidad', type: 'select', required: true, remoteSearch: true, help: 'Busca por nombre. Puedes crear una unidad propia desde los resultados si tienes permiso.', optionsEndpoint: '/unidades-medida', optionsKey: 'unidades_medida', optionLabel: 'descripcion', optionValue: 'id', selectedLabelPath: 'unidad_medida.descripcion' },
    { name: 'categoria_id', label: 'Categoría', type: 'select', remoteSearch: true, help: 'Opcional. Puedes crear una categoría desde los resultados si tienes permiso.', optionsEndpoint: '/categorias-productos', optionsKey: 'categorias', optionLabel: 'nombre', optionValue: 'id', optional: true, selectedLabelPath: 'categoria.nombre' },
    { name: 'precio_venta', label: 'Precio de venta', type: 'number', required: true, step: '0.01' },
    { name: 'precio_compra_referencial', label: 'Costo referencial', type: 'number', step: '0.01' },
    { name: 'peso_unitario_kg', label: 'Peso unitario (kg)', type: 'number', min: '0', step: '0.000001', nullable: true, placeholder: 'Medición explícita' },
    { name: 'volumen_unitario_m3', label: 'Volumen unitario (m³)', type: 'number', min: '0', step: '0.000001', nullable: true, placeholder: 'Medición explícita' },
    { name: 'codigo_barras', label: 'Código de barras' }, { name: 'tipo_afectacion_tributaria', label: 'Afectación tributaria', type: 'select', optional: true, taxOptions: true, optionsEndpoint: '/configuracion/afectaciones-tributarias', optionsKey: 'afectaciones' },
    { name: 'controla_existencias', label: 'Controla existencias por almacén', type: 'checkbox', checkLabel: 'Llevar el saldo en cada almacén', help: 'Esto controla cuánto hay en cada almacén. Puedes usarlo sin lotes ni números de serie.' },
    { name: 'controla_lotes', label: 'Trazabilidad por lote', type: 'checkbox', checkLabel: 'Identificar grupos con un código de lote', help: 'Al activarlo se desactiva la trazabilidad por serie. Si no marcas lote ni serie, el producto queda sin trazabilidad individual.' },
    { name: 'controla_vencimientos', label: 'Vencimiento de los lotes', type: 'checkbox', checkLabel: 'Registrar una fecha de vencimiento por lote', help: 'Solo está disponible cuando usas trazabilidad por lote.' },
    { name: 'controla_series', label: 'Trazabilidad por número de serie', type: 'checkbox', checkLabel: 'Identificar cada unidad con su propio número', help: 'Al activarlo se desactiva la trazabilidad por lote. No se combina con lotes.' },
    { name: 'activo', label: 'Activo', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Producto'], ['tipo', 'Tipo'], ['unidad_medida.descripcion', 'Unidad'], ['precio_venta', 'Precio'], ['peso_unitario_kg', 'Peso (kg)'], ['volumen_unitario_m3', 'Volumen (m³)'], ['controla_existencias', 'Controla stock'], ['controla_lotes', 'Lotes'], ['controla_vencimientos', 'Vencimientos'], ['controla_series', 'Series'], ['activo', 'Activo']], defaultVisibleColumns: ['codigo', 'nombre', 'tipo', 'unidad_medida.descripcion', 'precio_venta', 'controla_existencias', 'activo'], },
  { id: 'listas_precios', label: 'Listas de precios', icon: '＄', permission: 'productos.ver', endpoint: '/listas-precios', key: 'listas_precios', recordKey: 'lista_precio', createPermission: 'productos.gestionar_precios', editPermission: 'productos.gestionar_precios', deletePermission: 'productos.gestionar_precios', fields: [
    { name: 'codigo', label: 'Código', required: true }, { name: 'nombre', label: 'Nombre de la lista', required: true },
    { name: 'moneda', label: 'Moneda', type: 'select', required: true, options: [['PEN', 'PEN — Sol'], ['USD', 'USD — Dólar']] },
    { name: 'vigente_desde', label: 'Vigente desde', type: 'date', required: true }, { name: 'vigente_hasta', label: 'Vigente hasta', type: 'date' }, { name: 'activo', label: 'Activa', type: 'checkbox', defaultValue: true },
  ], nestedItems: { endpoint: '/productos?activo=1', key: 'productos', withPrice: true, label: 'Precios por producto' }, columns: [['codigo', 'Código'], ['nombre', 'Lista'], ['moneda', 'Moneda'], ['vigente_desde', 'Desde'], ['vigente_hasta', 'Hasta'], ['detalles_count', 'Precios'], ['activo', 'Activa']], },
  { id: 'almacenes', label: 'Almacenes', icon: '▥', permission: 'inventario.almacenes.ver', endpoint: '/almacenes', key: 'almacenes', recordKey: 'almacen', createPermission: 'inventario.almacenes.gestionar', editPermission: 'inventario.almacenes.gestionar', deletePermission: 'inventario.almacenes.gestionar', fields: [
    { name: 'codigo', label: 'Código', required: true }, { name: 'nombre', label: 'Nombre', required: true }, { name: 'sucursal_id', label: 'Sucursal (opcional)', type: 'select', optional: true, optionsEndpoint: '/sucursales?activo=1', optionsKey: 'sucursales', optionLabel: 'nombre', optionValue: 'id', selectedLabelPath: 'sucursal.nombre' }, { name: 'direccion', label: 'Dirección' }, { name: 'activo', label: 'Activo', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Almacén'], ['sucursal.nombre', 'Sucursal'], ['direccion', 'Dirección'], ['activo', 'Activo']], },
  { id: 'existencias', label: 'Existencias', icon: '▧', permission: 'inventario.ver', endpoint: '/inventario/existencias', key: 'existencias', columns: [
    ['almacen.nombre', 'Almacén'], ['producto.codigo', 'Código'], ['producto.nombre', 'Producto'], ['cantidad', 'Saldo'], ['costo_promedio', 'Costo promedio'],
  ] },
  { id: 'ajustes_inventario', label: 'Conteos y ajustes', icon: '✓', permission: 'inventario.ver' },
  { id: 'transferencias_inventario', label: 'Traslados', icon: '⇄', permission: 'inventario.ver' },
  { id: 'niveles_stock', label: 'Niveles de stock', icon: '⇅', permission: 'inventario.ver' },
  { id: 'kardex', label: 'Kardex', icon: '↗', permission: 'inventario.ver' },
  { id: 'trazabilidad_inventario', label: 'Trazabilidad', icon: '▣', permission: 'inventario.ver' },
  { id: 'compras', label: 'Compras', icon: '⇩', permission: 'compras.ver', endpoint: '/compras', key: 'compras', createPermission: 'compras.crear', fields: [
    { name: 'numero', label: 'Número de orden', required: true }, { name: 'tercero_id', label: 'Proveedor', type: 'select', required: true, remoteSearch: true, optionsEndpoint: '/terceros?tipo=proveedor', optionsKey: 'terceros', optionLabel: 'razon_social', optionValue: 'id', selectedLabelPath: 'proveedor.razon_social' },
    { name: 'fecha', label: 'Fecha', type: 'date', required: true }, { name: 'observacion', label: 'Observación', type: 'textarea' },
  ], nestedItems: { endpoint: '/productos?tipo=producto&activo=1&controla_existencias=1', key: 'productos', withQuantity: true, withPrice: true, label: 'Productos y cantidades' }, columns: [['numero', 'Orden'], ['proveedor.razon_social', 'Proveedor'], ['fecha', 'Fecha'], ['estado', 'Estado'], ['subtotal', 'Subtotal']], },
  { id: 'cajas', label: 'Cajas', icon: '▣', permission: 'caja.ver', endpoint: '/cajas', key: 'cajas', recordKey: 'caja', createPermission: 'caja.configurar', editPermission: 'caja.configurar', editMethod: 'PATCH', editFromList: true, fields: [
    { name: 'codigo', label: 'Código', required: true }, { name: 'nombre', label: 'Nombre', required: true },
    { name: 'moneda', label: 'Moneda', type: 'select', required: true, options: [['PEN', 'PEN — Sol'], ['USD', 'USD — Dólar']] },
    { name: 'activo', label: 'Activa', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Caja'], ['moneda', 'Moneda'], ['activo', 'Activa']], },
  { id: 'cuentas_bancarias', label: 'Cuentas bancarias', icon: '▤', permission: 'bancos.ver', endpoint: '/cuentas-bancarias', key: 'cuentas_bancarias', recordKey: 'cuenta_bancaria', createPermission: 'bancos.configurar', editPermission: 'bancos.configurar', editMethod: 'PATCH', editFromList: true, fields: [
    { name: 'codigo', label: 'Código', required: true }, { name: 'nombre', label: 'Nombre', required: true },
    { name: 'entidad_financiera', label: 'Entidad financiera', required: true },
    { name: 'moneda', label: 'Moneda', type: 'select', required: true, options: [['PEN', 'PEN — Sol'], ['USD', 'USD — Dólar']] },
    { name: 'ultimos_cuatro', label: 'Últimos cuatro dígitos (opcional)', inputMode: 'numeric', maxLength: 4, minLength: 4, pattern: '[0-9]{4}', nullable: true },
    { name: 'activo', label: 'Activa', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Cuenta'], ['entidad_financiera', 'Entidad financiera'], ['moneda', 'Moneda'], ['ultimos_cuatro', 'Últimos cuatro'], ['activo', 'Activa']], },
  { id: 'conciliaciones_bancarias', label: 'Conciliación bancaria', icon: '⇄', permission: 'bancos.conciliar' },
  { id: 'medios_pago', label: 'Medios de pago', icon: '◉', permission: 'caja.ver', endpoint: '/medios-pago', key: 'medios_pago', recordKey: 'medio_pago', createPermission: 'caja.configurar', editPermission: 'caja.configurar', editMethod: 'PATCH', editFromList: true, fields: [
    { name: 'codigo', label: 'Código', required: true }, { name: 'nombre', label: 'Nombre', required: true },
    { name: 'tipo', label: 'Tipo', type: 'select', required: true, options: [['efectivo', 'Efectivo'], ['transferencia', 'Transferencia'], ['tarjeta', 'Tarjeta'], ['cheque', 'Cheque'], ['billetera_digital', 'Billetera digital'], ['otro', 'Otro']] },
    { name: 'descripcion', label: 'Descripción', type: 'textarea', nullable: true },
    { name: 'activo', label: 'Activo', type: 'checkbox', defaultValue: true },
  ], columns: [['codigo', 'Código'], ['nombre', 'Medio de pago'], ['tipo', 'Tipo'], ['descripcion', 'Descripción'], ['activo', 'Activo']], },
  { id: 'notas_venta', internalOnly: true, label: 'Notas de venta', icon: '▧', permission: 'ventas.ver', endpoint: '/notas-venta', key: 'notas_venta', recordKey: 'nota_venta', columns: [['numero', 'Nota'], ['emitida_at', 'Emitida'], ['pedido.numero', 'Pedido'], ['pedido.cliente.razon_social', 'Cliente'], ['pedido.moneda', 'Moneda'], ['pedido.total', 'Total']] },
  { id: 'documentos_financieros_venta', internalOnly: true, label: 'Documentos financieros (no fiscales)', icon: '▧', permission: 'ventas.documentos_financieros.ver', endpoint: '/documentos-financieros-venta', key: 'documentos_financieros_venta', columns: [['numero', 'Documento'], ['fecha', 'Fecha'], ['cliente.razon_social', 'Cliente'], ['naturaleza', 'Naturaleza'], ['condicion_pago', 'Condición'], ['moneda', 'Moneda'], ['total', 'Total']] },
  { id: 'facturas_proveedor', label: 'Facturas de proveedor', icon: '▤', permission: 'compras.facturas.ver', endpoint: '/facturas-proveedor', key: 'facturas_proveedor', columns: [['documento_tipo', 'Tipo'], ['documento_serie', 'Serie'], ['documento_numero', 'Número'], ['fecha_documento', 'Fecha'], ['proveedor.razon_social', 'Proveedor'], ['condicion_pago', 'Condición'], ['moneda', 'Moneda'], ['total', 'Total'], ['estado', 'Estado']] },
  { id: 'cuentas_por_cobrar', label: 'Cuentas por cobrar', icon: '↗', permission: 'cuentas_por_cobrar.ver', endpoint: '/cuentas-por-cobrar', key: 'cuentas_por_cobrar', columns: [['cliente.razon_social', 'Cliente'], ['documento.numero', 'Documento'], ['fecha_emision', 'Emisión'], ['moneda', 'Moneda'], ['importe_total', 'Importe'], ['importe_aplicado', 'Cobrado'], ['saldo_pendiente', 'Pendiente']] },
  { id: 'cuentas_por_pagar', label: 'Cuentas por pagar', icon: '↙', permission: 'cuentas_por_pagar.ver', endpoint: '/cuentas-por-pagar', key: 'cuentas_por_pagar', columns: [['proveedor.razon_social', 'Proveedor'], ['factura_proveedor.documento_numero', 'Comprobante'], ['reconocida_at', 'Reconocida'], ['moneda', 'Moneda'], ['total', 'Importe'], ['importe_aplicado', 'Pagado'], ['saldo_pendiente', 'Pendiente']] },
  { id: 'antiguedad_saldos', label: 'Antigüedad de saldos', icon: '◷', permission: 'reportes.ver' },
  { id: 'cobros', label: 'Cobros', icon: '＋', permission: 'cuentas_por_cobrar.ver', endpoint: '/cobros', key: 'cobros', columns: [['fecha', 'Fecha'], ['cliente.razon_social', 'Cliente'], ['moneda', 'Moneda'], ['importe_total', 'Recibido'], ['saldo_no_aplicado', 'Anticipo disponible'], ['saldo_reembolsable', 'Reembolsable'], ['medio_pago.nombre', 'Medio'], ['reversion.id', 'Revertido']] },
  { id: 'pagos', label: 'Pagos', icon: '−', permission: 'cuentas_por_pagar.ver', endpoint: '/pagos', key: 'pagos', columns: [['fecha', 'Fecha'], ['proveedor.razon_social', 'Proveedor'], ['moneda', 'Moneda'], ['importe_total', 'Pagado'], ['saldo_no_aplicado', 'Saldo a favor'], ['saldo_reembolsable', 'Reembolsable'], ['medio_pago.nombre', 'Medio'], ['reversion.id', 'Revertido']] },
  { id: 'sesiones_caja', label: 'Sesiones de caja', icon: '◷', permission: 'caja.ver', endpoint: '/sesiones-caja', key: 'sesiones_caja', columns: [['caja.nombre', 'Caja'], ['estado', 'Estado'], ['abierta_at', 'Apertura'], ['importe_apertura', 'Fondo inicial'], ['importe_esperado_cierre', 'Esperado'], ['importe_declarado_cierre', 'Arqueado'], ['diferencia_cierre', 'Diferencia']] },
  { id: 'movimientos_tesoreria', label: 'Movimientos de tesorería', icon: '⇄', permission: 'caja.ver', endpoint: '/movimientos-tesoreria', key: 'movimientos_tesoreria', columns: [['fecha', 'Fecha'], ['tipo', 'Operación'], ['sentido', 'Sentido'], ['caja.nombre', 'Caja'], ['cuenta_bancaria.nombre', 'Cuenta bancaria'], ['moneda', 'Moneda'], ['importe', 'Importe'], ['importe_moneda_base', 'Moneda base']] },
  { id: 'cotizaciones', label: 'Cotizaciones', icon: '▧', permission: 'ventas.cotizaciones.ver', endpoint: '/cotizaciones', key: 'cotizaciones', recordKey: 'cotizacion', createPermission: 'ventas.cotizaciones.crear', editPermission: 'ventas.cotizaciones.editar', fields: [
    { name: 'tercero_id', label: 'Cliente', type: 'select', required: true, remoteSearch: true, optionsEndpoint: '/terceros?tipo=cliente', optionsKey: 'terceros', optionLabel: 'razon_social', optionValue: 'id', selectedLabelPath: 'cliente.razon_social' },
    { name: 'lista_precio_id', label: 'Lista de precios (opcional)', type: 'select', remoteSearch: true, optionsEndpoint: '/listas-precios?activo=1', optionsKey: 'listas_precios', optionLabel: 'nombre', optionValue: 'id', optional: true, selectedLabelPath: 'lista_precio.nombre' },
    { name: 'moneda', label: 'Moneda', type: 'select', required: true, options: [['PEN', 'PEN — Soles'], ['USD', 'USD — Dólares']] },
    { name: 'fecha', label: 'Fecha', type: 'date', required: true }, { name: 'condicion_pago', label: 'Condición de pago', type: 'select', required: true, defaultValue: 'contado', options: [['contado', 'Contado'], ['credito', 'Crédito']] }, { name: 'vigente_hasta', label: 'Vigente hasta', type: 'date', required: true },
    { name: 'tipo_cambio', label: 'Tipo de cambio', required: true }, { name: 'descuento_documento_porcentaje', label: 'Descuento del documento (%)', defaultValue: '0', inputMode: 'decimal', required: true }, { name: 'observacion', label: 'Observación', type: 'textarea' },
  ], nestedItems: { endpoint: '/productos?activo=1', key: 'productos', withQuantity: true, withBonus: true, withDiscount: true, label: 'Productos y servicios cotizados' },
  columns: [['numero', 'Cotización'], ['cliente.razon_social', 'Cliente'], ['fecha', 'Fecha'], ['condicion_pago', 'Pago'], ['vigente_hasta', 'Vigente hasta'], ['moneda', 'Moneda'], ['tipo_cambio', 'Tipo cambio'], ['estado', 'Estado'], ['total', 'Total']], },
  { id: 'ventas', label: 'Ventas', icon: '⇧', permission: 'ventas.ver', endpoint: '/ventas', key: 'pedidos', recordKey: 'pedido', createPermission: 'ventas.crear', editPermission: 'ventas.editar', fields: [
  { name: 'tercero_id', label: 'Cliente', type: 'select', required: true, remoteSearch: true, optionsEndpoint: '/terceros?tipo=cliente', optionsKey: 'terceros', optionLabel: 'razon_social', optionValue: 'id', selectedLabelPath: 'cliente.razon_social' },
    { name: 'lista_precio_id', label: 'Lista de precios', type: 'select', remoteSearch: true, optionsEndpoint: '/listas-precios?activo=1', optionsKey: 'listas_precios', optionLabel: 'nombre', optionValue: 'id', optional: true, selectedLabelPath: 'lista_precio.nombre' },
    { name: 'tipo_cambio', label: 'Tipo de cambio', required: true },
    { name: 'fecha', label: 'Fecha', type: 'date', required: true }, { name: 'condicion_pago', label: 'Condición de pago', type: 'select', required: true, defaultValue: 'contado', options: [['contado', 'Contado'], ['credito', 'Crédito']] }, { name: 'descuento_documento_porcentaje', label: 'Descuento del documento (%)', defaultValue: '0', inputMode: 'decimal', required: true }, { name: 'observacion', label: 'Observación', type: 'textarea' },
  ], nestedItems: { endpoint: '/productos?activo=1', key: 'productos', withQuantity: true, withBonus: true, withDiscount: true, label: 'Productos y servicios comerciales' }, columns: [['numero', 'Pedido'], ['cliente.razon_social', 'Cliente'], ['fecha', 'Fecha'], ['condicion_pago', 'Pago'], ['moneda', 'Moneda'], ['tipo_cambio', 'Tipo cambio'], ['estado', 'Estado'], ['subtotal', 'Subtotal'], ['total', 'Total']], },
  { id: 'configuracion', label: 'Configuración', icon: '⚙', permission: 'configuracion.ver', endpoint: '/configuracion', key: 'configuraciones', columns: [['clave', 'Clave'], ['tipo', 'Tipo'], ['valor', 'Valor']], },
  { id: 'politica_contable', label: 'Política contable', icon: '▤', permission: 'configuracion.ver' },
  { id: 'contabilidad', label: 'Contabilidad preliminar', icon: 'document', permission: 'contabilidad.cuentas.ver' },
  { id: 'fabricacion_formulas', label: 'Fórmulas de producción', icon: '▱', permission: 'fabricacion.formulas.ver', endpoint: '/fabricacion/formulas', key: 'formulas' },
  { id: 'fabricacion_ordenes', label: 'Órdenes de producción', icon: '▧', permission: 'fabricacion.ordenes.ver', endpoint: '/fabricacion/ordenes', key: 'ordenes' },
  { id: 'reporte_fabricacion', label: 'Reporte de fabricación', icon: 'chart', permission: 'reportes.ver' },
  { id: 'importaciones', label: 'Seguimiento de importaciones', icon: 'receipt', permission: 'compras.importaciones.ver', endpoint: '/compras/embarques', key: 'seguimientos_importacion' },
];

function permisoVisibleModulo(module, permissions) {
  if (!Array.isArray(permissions)) return false;
  if (module.id === 'facturacion_venta') {
    return permissions.includes('ventas.documentos_financieros.ver') || permissions.includes('cuentas_por_cobrar.ver');
  }
  if (module.id === 'reportes') {
    const puedeExportarOperaciones = permissions.includes('reportes.exportar') && [
      'ventas.ver',
      'ventas.documentos_financieros.ver',
      'compras.ver',
      'inventario.ver',
      'cuentas_por_cobrar.ver',
      'cuentas_por_pagar.ver',
    ].some((permission) => permissions.includes(permission));

    return permissions.includes('reportes.ver') || puedeExportarOperaciones;
  }
  if (module.id === 'reporte_fabricacion') {
    const puedeConsultar = permissions.includes('reportes.ver');
    const puedeExportar = permissions.includes('reportes.exportar');
    return (puedeConsultar || puedeExportar) && permissions.includes('fabricacion.ordenes.ver');
  }
  if (module.id === 'contabilidad') {
    return permissions.some((permission) => permission.startsWith('contabilidad.'));
  }
  if (module.id === 'movimientos_tesoreria') {
    return permissions.includes('caja.ver') || permissions.includes('bancos.ver');
  }
  if (module.id === 'medios_pago') {
    return permissions.includes('caja.ver') || permissions.includes('bancos.ver');
  }
  if (module.id === 'antiguedad_saldos') {
    return (permissions.includes('reportes.ver') || permissions.includes('reportes.exportar'))
      && (permissions.includes('cuentas_por_cobrar.ver') || permissions.includes('cuentas_por_pagar.ver'));
  }

  return permissions.includes(module.permission);
}

function planPermiteModulo(id, modulosHabilitados) {
  if (!Array.isArray(modulosHabilitados)) return true;
  if (id === 'facturacion_venta') return modulosHabilitados.includes('ventas') || modulosHabilitados.includes('cuentas_por_cobrar');

  const clavePorModulo = {
    usuarios: 'usuarios', roles: 'roles', empresa: 'empresas', sucursales: 'empresas',
    reportes: 'reportes', antiguedad_saldos: 'reportes', terceros: 'terceros',
    reporte_fabricacion: ['reportes', 'inventario'],
    contabilidad: 'contabilidad',
    activos_fijos: 'contabilidad',
    categorias: 'productos', unidades: 'productos', productos: 'productos', listas_precios: 'productos',
    almacenes: 'inventario', existencias: 'inventario', ajustes_inventario: 'inventario', transferencias_inventario: 'inventario', niveles_stock: 'inventario', kardex: 'inventario', trazabilidad_inventario: 'inventario', cierres_inventario: 'inventario', recalculos_inventario: 'inventario', fabricacion_formulas: 'inventario', fabricacion_ordenes: 'inventario',
    compras: 'compras', solicitudes_compra: 'compras', facturas_proveedor: 'compras', importaciones: 'compras', ventas: 'ventas', cotizaciones: 'ventas',
    notas_venta: 'ventas', documentos_financieros_venta: 'ventas', devoluciones_venta: 'ventas',
    notas_debito_venta: ['ventas', 'cuentas_por_cobrar'],
    notas_credito_venta: ['ventas', 'cuentas_por_cobrar'], cajas: 'caja', sesiones_caja: 'caja', medios_pago: 'caja',
    cuentas_bancarias: 'bancos', conciliaciones_bancarias: 'bancos', movimientos_tesoreria: 'bancos',
    cobros: 'cuentas_por_cobrar', cuentas_por_cobrar: 'cuentas_por_cobrar',
    letras_por_cobrar: 'cuentas_por_cobrar', letras_por_pagar: 'cuentas_por_pagar',
    pagos: 'cuentas_por_pagar', cuentas_por_pagar: 'cuentas_por_pagar',
  };

  const claves = clavePorModulo[id];
  if (!claves) return true;
  return (Array.isArray(claves) ? claves : [claves]).every((clave) => modulosHabilitados.includes(clave));
}

function planPermitePermiso(permiso, modulosHabilitados) {
  if (!Array.isArray(modulosHabilitados)) return true;
  const prefijo = permiso.split('.')[0];
  const clavePorPrefijo = {
    empresas: 'empresas', sucursales: 'empresas', usuarios: 'usuarios', roles: 'roles',
    configuracion: 'configuracion', terceros: 'terceros', productos: 'productos',
    inventario: 'inventario', fabricacion: 'inventario', compras: 'compras', ventas: 'ventas', caja: 'caja',
    bancos: 'bancos', cuentas_por_cobrar: 'cuentas_por_cobrar',
    cuentas_por_pagar: 'cuentas_por_pagar', reportes: 'reportes',
    contabilidad: 'contabilidad',
    activos_fijos: 'contabilidad',
  };
  const clave = clavePorPrefijo[prefijo];
  return clave ? modulosHabilitados.includes(clave) : true;
}
const DASHBOARD_QUERIES = [
  ['terceros.ver', '/terceros?por_pagina=1', 'terceros'], ['productos.ver', '/productos?activo=1&por_pagina=1', 'productos'],
  ['productos.ver', '/listas-precios?por_pagina=1', 'listas_precios'], ['inventario.ver', '/inventario/existencias?por_pagina=1', 'existencias'], ['compras.ver', '/compras?por_pagina=1', 'compras'], ['ventas.ver', '/ventas?por_pagina=1', 'ventas', 'pedidos'],
  ['cuentas_por_cobrar.ver', '/cuentas-por-cobrar?por_pagina=1', 'cuentas_por_cobrar'], ['cuentas_por_pagar.ver', '/cuentas-por-pagar?por_pagina=1', 'cuentas_por_pagar'],
];

const fieldColumns = (name) => name.split('.');
const getValue = (value, path) => path.reduce((current, key) => current?.[key], value);
const memberRowTarget = (row) => getValue(row, ['usuario', 'nombre'])
  ?? getValue(row, ['usuario', 'name'])
  ?? getValue(row, ['usuario', 'correo'])
  ?? `usuario ${getValue(row, ['usuario', 'id']) ?? row.id}`;
const fieldValidation = (errors, path, scope) => {
  const value = errors?.[path];
  const message = Array.isArray(value) ? value[0] : typeof value === 'string' ? value : '';
  const id = `${scope}-${path.replace(/[^a-zA-Z0-9_-]/g, '-')}`;

  return {
    id,
    errorId: `${id}-error`,
    message,
    attributes: message ? { 'aria-invalid': 'true', 'aria-describedby': `${id}-error` } : {},
  };
};
const validationSummary = (errors) => Object.values(errors)
  .flatMap((messages) => Array.isArray(messages) ? messages : [messages])
  .filter((message) => typeof message === 'string' && message !== '')
  .join(' ');
const quantityPattern = /^\d{1,16}(?:\.\d{1,6})?$/;
const quantityUnits = (value) => {
  const [integer = '0', fraction = ''] = String(value ?? '0').split('.');
  return BigInt(integer || '0') * 1000000n + BigInt((fraction + '000000').slice(0, 6));
};
const validPositiveQuantity = (value) => {
  const text = String(value ?? '').trim();
  return quantityPattern.test(text) && quantityUnits(text) > 0n;
};
const decimalHasNonZero = (value) => /[1-9]/.test(String(value ?? '0'));
const cotizacionVigente = (cotizacion, zonaHoraria) => !cotizacion?.vigente_hasta || cotizacion.vigente_hasta >= fechaISOEnZona(new Date(), zonaHoraria);
function paymentScheduleError(condition, documentDate, installments) {
  if (condition !== 'credito') return '';
  if (!Array.isArray(installments) || installments.length < 1 || installments.length > 60) return 'El crédito requiere entre 1 y 60 cuotas.';
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(documentDate ?? ''))) return 'Indica primero la fecha del documento.';

  let totalUnits = 0n;
  let previousDate = documentDate;
  for (const [index, installment] of installments.entries()) {
    const dueDate = String(installment.fecha_vencimiento ?? '');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(dueDate) || dueDate <= documentDate) return `La fecha de la cuota ${index + 1} debe ser posterior a la fecha del documento.`;
    if (dueDate <= previousDate) return 'Las fechas de vencimiento deben ser únicas y estar en orden cronológico.';
    const units = paymentPercentageUnits(installment.porcentaje);
    if (units === null) return `El porcentaje de la cuota ${index + 1} debe ser una cadena decimal entre 0 y 100.`;
    if (units <= 0n || units > 1000000n) return `El porcentaje de la cuota ${index + 1} debe ser mayor que cero y no superar 100.`;
    totalUnits += units;
    previousDate = dueDate;
  }
  return totalUnits === 1000000n ? '' : 'La suma de los porcentajes de las cuotas debe ser exactamente 100.0000.';
}
function paymentPercentageUnits(value) {
  const percentage = String(value ?? '').trim();
  if (!/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/.test(percentage)) return null;
  const [whole, fraction = ''] = percentage.split('.');
  return BigInt(whole) * 10000n + BigInt((fraction + '0000').slice(0, 4));
}
function paymentPercentageTotal(installments) {
  let total = 0n;
  for (const item of installments) {
    const units = paymentPercentageUnits(item.porcentaje);
    if (units === null) return 'Formato pendiente de revisar';
    total += units;
  }
  return `${total / 10000n}.${(total % 10000n).toString().padStart(4, '0')}`;
}
const formatQuantityUnits = (value) => {
  const whole = value / 1000000n;
  const fraction = (value % 1000000n).toString().padStart(6, '0').replace(/0+$/, '');
  return fraction ? `${whole}.${fraction}` : String(whole);
};
const unwrap = (value) => {
  if (value === null || value === undefined || value === '') return '—';
  if (typeof value === 'boolean') return value ? 'Sí' : 'No';
  if (typeof value === 'object') return value.razon_social || value.nombre || value.descripcion || value.name || '—';
  return String(value);
};

const importeVisual = (value) => {
  const [entero, decimales = ''] = String(value ?? '0').split('.');
  const enteroAgrupado = entero.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return `${enteroAgrupado}.${decimales.padEnd(2, '0').slice(0, 2)}`;
};

const resourceRowTarget = (module, row) => {
  const [path, label] = module.columns?.[0] ?? [];
  const value = path ? unwrap(getValue(row, fieldColumns(path))) : '—';
  return `${label ?? module.label} ${value !== '—' ? value : `ID ${row.id}`}`;
};

function App() {
  useAccessibleDialogs();
  const [token, setToken] = useState(() => sessionStorage.getItem('camdix_token'));
  const sessionGeneration = useRef(0);
  const notificationScope = useRef(0);
  const [user, setUser] = useState(null);
  const [companies, setCompanies] = useState([]);
  const [company, setCompany] = useState(null);
  const [permissions, setPermissions] = useState(null);
  const [subscriptionState, setSubscriptionState] = useState({ token: null, companyId: null, value: null, error: false });
  const [subscriptionRetry, setSubscriptionRetry] = useState(0);
  const [apiConnectivity, setApiConnectivity] = useState('checking');
  const [permissionsError, setPermissionsError] = useState(false);
  const [permissionsLoading, setPermissionsLoading] = useState(false);
  const initialRoute = obtenerRutaERP(window.location.hash);
  const [page, setPageState] = useState(() => initialRoute.page);
  const [routePath, setRoutePath] = useState(() => initialRoute.route);
  const notificationRoute = useRef(initialRoute.route);
  const [sidebarCollapsed, setSidebarCollapsed] = useState(() => localStorage.getItem('camdix_sidebar_collapsed') === 'true');
  const [openNavigationGroup, setOpenNavigationGroup] = useState(() => initialRoute.group);
  const [mobileNavigationOpen, setMobileNavigationOpen] = useState(false);
  const [liquidacionPendiente, setLiquidacionPendiente] = useState(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState(null);
  const [booted, setBooted] = useState(false);
  const [switchingCompany, setSwitchingCompany] = useState(false);
  const [invitacionLogin, setInvitacionLogin] = useState(false);
  const parametrosUrl = new URLSearchParams(window.location.search);
  const tokenInvitacion = parametrosUrl.get('invitacion') === 'empresa' ? parametrosUrl.get('token') : null;
  const enlaceInvitacionValido = /^[a-f0-9]{64}$/i.test(tokenInvitacion ?? '');
  const esRestablecimientoContrasena = parametrosUrl.get('accion') === 'restablecer-contrasena';
  const tokenRestablecimiento = parametrosUrl.get('token') ?? '';
  const correoRestablecimiento = parametrosUrl.get('email') ?? '';
  const setPage = useCallback((nextPage) => {
    const item = obtenerRutaPorPagina(nextPage);
    notificationRoute.current = item.route;
    setNotice(null);
    setPageState(item.page);
    setRoutePath(item.route);
    setOpenNavigationGroup(item.group);
    const hash = `#/${item.route}`;
    if (window.location.hash !== hash) window.history.pushState({ camdixRoute: true }, '', `${window.location.pathname}${window.location.search}${hash}`);
  }, []);

  useEffect(() => {
    const syncRoute = () => {
      const item = obtenerRutaERP(window.location.hash);
      notificationRoute.current = item.route;
      setNotice(null);
      setPageState(item.page);
      setRoutePath(item.route);
      setOpenNavigationGroup(item.group);
      const hash = `#/${item.route}`;
      if (window.location.hash !== hash) window.history.replaceState({ camdixRoute: true }, '', `${window.location.pathname}${window.location.search}${hash}`);
    };
    window.addEventListener('popstate', syncRoute);
    window.addEventListener('hashchange', syncRoute);
    return () => {
      window.removeEventListener('popstate', syncRoute);
      window.removeEventListener('hashchange', syncRoute);
    };
  }, []);

  useEffect(() => {
    localStorage.setItem('camdix_sidebar_collapsed', String(sidebarCollapsed));
  }, [sidebarCollapsed]);

  useEffect(() => {
    if (!mobileNavigationOpen) return undefined;
    const closeOnEscape = (event) => {
      if (event.key !== 'Escape') return;
      setMobileNavigationOpen(false);
      requestAnimationFrame(() => document.getElementById('erp-mobile-menu-trigger')?.focus());
    };
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', closeOnEscape);
    return () => {
      document.body.style.overflow = previousOverflow;
      window.removeEventListener('keydown', closeOnEscape);
    };
  }, [mobileNavigationOpen]);
  const notificationScopeAtRender = notificationScope.current;
  const notificationRouteAtRender = routePath;
  const notifyInCurrentContext = useCallback((nextNotice) => {
    if (notificationScope.current !== notificationScopeAtRender) return;
    if (notificationRoute.current !== notificationRouteAtRender) return;
    if (!token || sessionStorage.getItem('camdix_token') !== token) return;
    setNotice(nextNotice);
  }, [notificationRouteAtRender, notificationScopeAtRender, token]);

  const clearSession = useCallback(() => {
    sessionGeneration.current += 1;
    notificationScope.current += 1;
    sessionStorage.removeItem('camdix_token');
    setToken(null);
    setUser(null);
    setCompany(null);
    setCompanies([]);
    setPermissions(null);
    setApiConnectivity('unknown');
    setPermissionsError(false);
    setPermissionsLoading(false);
    setPage('dashboard');
    setLiquidacionPendiente(null);
    setSwitchingCompany(false);
    setNotice(null);
  }, [setPage]);

  const loadEffectivePermissions = useCallback(async (activeToken, activeCompany, generation = sessionGeneration.current) => {
    const sessionIsCurrent = () => sessionGeneration.current === generation
      && sessionStorage.getItem('camdix_token') === activeToken;
    if (!sessionIsCurrent()) return;

    setPermissionsLoading(true);
    setPermissionsError(false);
    try {
      const effective = await apiRequest('/permisos/efectivos', { token: activeToken });
      if (!sessionIsCurrent()) return;
      if (Number(effective?.empresa_id) !== Number(activeCompany?.id)) {
        throw new Error('La respuesta de permisos no corresponde a la empresa activa.');
      }
      setPermissions(Array.isArray(effective?.permisos) ? effective.permisos : []);
    } catch (error) {
      if (!sessionIsCurrent()) return;
      setPermissions(null);
      setPermissionsError(true);
      if (error.status === 401) throw error;
    } finally {
      if (sessionIsCurrent()) setPermissionsLoading(false);
    }
  }, []);

  const loadSession = useCallback(async (activeToken, generation) => {
    const sessionIsCurrent = () => sessionGeneration.current === generation
      && sessionStorage.getItem('camdix_token') === activeToken;
    if (!sessionIsCurrent()) return;

    setBooted(false);
    try {
      const [me, companyList] = await Promise.all([
        apiRequest('/auth/me', { token: activeToken }),
        apiRequest('/empresas', { token: activeToken }),
      ]);
      if (!sessionIsCurrent()) return;

      setApiConnectivity('connected');
      setUser(me?.user ?? null);
      const list = collectionFrom(companyList, 'empresas');
      setCompanies(list);

      let activeCompany = null;
      try {
        const active = await apiRequest('/empresa-activa', { token: activeToken });
        if (!sessionIsCurrent()) return;
        activeCompany = active?.empresa ?? null;
        setCompany(activeCompany);
      } catch (error) {
        if (!sessionIsCurrent()) return;
        if (error.status !== 409) throw error;
        setCompany(null);
      }

      if (activeCompany) {
        await loadEffectivePermissions(activeToken, activeCompany, generation);
      } else {
        if (!sessionIsCurrent()) return;
        setPermissions(null);
        setPermissionsError(false);
      }
    } catch (error) {
      if (!sessionIsCurrent()) return;
      if (error.status === 401) clearSession();
      else {
        setApiConnectivity('disconnected');
        setNotice({ type: 'error', text: error.message });
      }
    } finally {
      if (sessionIsCurrent()) setBooted(true);
    }
  }, [clearSession, loadEffectivePermissions]);

  const verifyApiConnection = useCallback(async () => {
    const activeToken = token;
    const generation = sessionGeneration.current;
    const sessionIsCurrent = () => sessionGeneration.current === generation
      && sessionStorage.getItem('camdix_token') === activeToken;

    if (!activeToken || !sessionIsCurrent()) return;

    setApiConnectivity('checking');
    try {
      await apiRequest('/auth/me', { token: activeToken });
      if (sessionIsCurrent()) setApiConnectivity('connected');
    } catch (error) {
      if (!sessionIsCurrent()) return;
      if (error.status !== 401) setApiConnectivity('disconnected');
    }
  }, [token]);

  useEffect(() => {
    // Lanza una petición asíncrona a la API; los cambios de estado ocurren cuando esta responde.
    const generation = ++sessionGeneration.current;
    if (token) loadSession(token, generation);
    else queueMicrotask(() => {
      if (sessionGeneration.current === generation) setBooted(true);
    });

    return () => {
      if (sessionGeneration.current === generation) sessionGeneration.current += 1;
    };
  }, [token, loadSession]);

  useEffect(() => {
    if (!token || !company?.id) return undefined;

    let vigente = true;
    const tokenConsultado = token;
    const empresaConsultada = Number(company.id);
    apiRequest('/suscripcion', { token })
      .then((respuesta) => {
        if (vigente && Number(respuesta.empresa_id ?? empresaConsultada) === empresaConsultada) {
          setSubscriptionState({ token: tokenConsultado, companyId: empresaConsultada, value: respuesta.suscripcion, error: false });
        }
      })
      .catch(() => { if (vigente) setSubscriptionState({ token: tokenConsultado, companyId: empresaConsultada, value: null, error: true }); });

    return () => { vigente = false; };
  }, [token, company?.id, subscriptionRetry]);

  useEffect(() => {
    if (!token) return undefined;

    let timer = null;
    let disposed = false;
    const scheduleCheck = () => {
      timer = window.setTimeout(async () => {
        if (document.visibilityState === 'visible') await verifyApiConnection();
        if (!disposed) scheduleCheck();
      }, 30000);
    };
    const handleVisibilityChange = () => {
      if (document.visibilityState !== 'visible') return;
      window.clearTimeout(timer);
      void verifyApiConnection().finally(() => {
        if (!disposed) scheduleCheck();
      });
    };

    scheduleCheck();
    document.addEventListener('visibilitychange', handleVisibilityChange);

    return () => {
      disposed = true;
      window.clearTimeout(timer);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    };
  }, [token, verifyApiConnection]);

  useEffect(() => {
    const clearUnauthorizedSession = () => {
      sessionGeneration.current += 1;
      notificationScope.current += 1;
      sessionStorage.removeItem('camdix_token');
      setToken(null);
      setUser(null);
      setCompany(null);
      setCompanies([]);
      setPermissions(null);
      setApiConnectivity('unknown');
      setPermissionsError(false);
      setPermissionsLoading(false);
      setPage('dashboard');
      setLiquidacionPendiente(null);
      setBusy(false);
      setSwitchingCompany(false);
      setNotice({ type: 'error', text: 'La sesión expiró. Vuelve a iniciar sesión.' });
    };
    window.addEventListener('camdix:unauthorized', clearUnauthorizedSession);
    return () => window.removeEventListener('camdix:unauthorized', clearUnauthorizedSession);
  }, [setPage]);


  async function handleAuth(credentials, register) {
    setBusy(true);
    setNotice(null);
    try {
      const result = await apiRequest(register ? '/auth/register' : '/auth/login', {
        method: 'POST',
        body: register
          ? { ...credentials, device_name: 'camdix-web' }
          : { email: credentials.email, password: credentials.password, device_name: 'camdix-web' },
      });
      sessionStorage.setItem('camdix_token', result.token);
      setToken(result.token);
      setInvitacionLogin(false);
    } catch (error) {
      setNotice({ type: 'error', text: error.message });
    } finally {
      setBusy(false);
    }
  }

  async function solicitarRestablecimiento(email) {
    setBusy(true);
    setNotice(null);
    try {
      const result = await apiRequest('/auth/forgot-password', { method: 'POST', body: { email } });
      setNotice({ type: 'success', text: result.message });
    } catch (error) {
      setNotice({ type: 'error', text: error.message });
    } finally {
      setBusy(false);
    }
  }

  async function logout() {
    try { await apiRequest('/auth/logout', { token, method: 'POST' }); } catch { /* La sesión local se limpia aunque el servidor ya no responda. */ }
    clearSession();
  }

  async function activateCompany(companyId) {
    const generation = sessionGeneration.current;
    const sessionIsCurrent = () => sessionGeneration.current === generation
      && sessionStorage.getItem('camdix_token') === token;
    if (!sessionIsCurrent()) return;

    notificationScope.current += 1;
    setLiquidacionPendiente(null);
    setBusy(true);
    setSwitchingCompany(true);
    setCompany(null);
    setPermissions([]);
    setPage('dashboard');
    setNotice(null);
    try {
      const result = await apiRequest('/empresa-activa', { token, method: 'PUT', body: { empresa_id: Number(companyId) } });
      if (!sessionIsCurrent()) return;
      setCompany(result?.empresa ?? null);
      setPage('dashboard');
      setPermissions([]);
      await loadEffectivePermissions(token, result?.empresa, generation);
    } catch (error) {
      if (!sessionIsCurrent()) return;
      setNotice({ type: 'error', text: error.message });
      try {
        const active = await apiRequest('/empresa-activa', { token });
        if (!sessionIsCurrent()) return;
        setCompany(active?.empresa ?? null);
        await loadEffectivePermissions(token, active?.empresa, generation);
      } catch {
        if (sessionIsCurrent()) setCompany(null);
      }
    } finally {
      if (sessionIsCurrent()) {
        setBusy(false);
        setSwitchingCompany(false);
      }
    }
  }

  const prepararLiquidacion = useCallback((objetivo) => {
    if (!company || Number(objetivo?.empresaId) !== Number(company.id)) return;
    const tipo = objetivo.tipo === 'cobrar' ? 'cobro' : 'pago';
    setLiquidacionPendiente({ ...objetivo, empresaId: Number(company.id), tipo });
    setPage(tipo === 'cobro' ? 'cobros' : 'pagos');
  }, [company, setPage]);

  const consumirLiquidacionPendiente = useCallback((objetivo) => {
    setLiquidacionPendiente((actual) => (
      actual?.empresaId === objetivo?.empresaId
      && actual?.tipo === objetivo?.tipo
      && actual?.cuentaId === objetivo?.cuentaId
      && actual?.cuotaId === objetivo?.cuotaId
        ? null
        : actual
    ));
  }, []);

  async function retryPermissions() {
    if (token && company) await loadEffectivePermissions(token, company);
  }

  async function createCompany(values) {
    const generation = sessionGeneration.current;
    const activeToken = token;
    const sessionIsCurrent = () => sessionGeneration.current === generation
      && sessionStorage.getItem('camdix_token') === activeToken;
    if (!sessionIsCurrent()) return;

    setBusy(true);
    try {
      const result = await apiRequest('/empresas', { token: activeToken, method: 'POST', body: values });
      if (!sessionIsCurrent()) return;
      const next = [...companies, result.empresa];
      setCompanies(next);
      await activateCompany(result.empresa.id);
      setNotice({ type: 'success', text: 'Empresa creada y seleccionada para este token.' });
    } catch (error) {
      if (sessionIsCurrent()) setNotice({ type: 'error', text: error.message });
    } finally {
      if (sessionIsCurrent()) setBusy(false);
    }
  }

  const subscriptionVigenteParaVista = subscriptionState.token === token && Number(subscriptionState.companyId) === Number(company?.id);
  const subscription = subscriptionVigenteParaVista ? subscriptionState.value : null;
  const subscriptionError = subscriptionVigenteParaVista && subscriptionState.error;
  const modulosHabilitados = subscription?.modulos_habilitados;
  const permisosVisibles = useMemo(() => {
    if (!subscriptionVigenteParaVista || subscriptionError) return null;
    const incluidos = permissions?.filter((permission) => planPermitePermiso(permission, modulosHabilitados));
    return subscription?.solo_lectura
      ? (incluidos ?? []).filter((permission) => permission.endsWith('.ver') || permission.endsWith('.exportar') || permission === 'inventario.recalculos.simular')
      : incluidos;
  }, [permissions, subscription, modulosHabilitados, subscriptionVigenteParaVista, subscriptionError]);
  const navModules = useMemo(() => MODULES.filter((module) => (
    !module.internalOnly && permisoVisibleModulo(module, permisosVisibles) && planPermiteModulo(module.id, modulosHabilitados)
  )), [permisosVisibles, modulosHabilitados]);
  const visibleNavigationItems = useMemo(() => RUTAS_ERP.filter((item) => (
    item.page === 'dashboard' || item.page === 'sesiones_usuario' || navModules.some((module) => module.id === item.page)
  )), [navModules]);
  const visibleNavigationGroups = useMemo(() => GRUPOS_ERP.filter((group) => (
    visibleNavigationItems.some((item) => item.group === group.id && !item.hidden)
  )), [visibleNavigationItems]);
  const paginaVisible = page === 'dashboard' || page === 'sesiones_usuario' || navModules.some((module) => module.id === page)
    ? page
    : 'dashboard';
  const currentNavigationItem = visibleNavigationItems.find((item) => item.route === routePath && item.page === paginaVisible)
    ?? visibleNavigationItems.find((item) => item.page === paginaVisible)
    ?? RUTAS_ERP[0];
  const currentNavigationGroup = currentNavigationItem.group;
  const activeModuleBase = MODULES.find((module) => module.id === paginaVisible);
  const activeModule = activeModuleBase
    ? { ...activeModuleBase, label: currentNavigationItem.label || activeModuleBase.label }
    : null;

  useEffect(() => {
    if (!booted || !company?.id || permissionsLoading || permissionsError || !Array.isArray(permisosVisibles)) return;
    if (page !== 'dashboard' && page !== 'sesiones_usuario' && !navModules.some((module) => module.id === page)) {
      const hash = '#/inicio';
      if (window.location.hash !== hash) window.history.replaceState({ camdixRoute: true }, '', `${window.location.pathname}${window.location.search}${hash}`);
    }
  }, [booted, company?.id, permissionsLoading, permissionsError, permisosVisibles, page, navModules]);

  const navigateFromSidebar = useCallback((item) => {
    setPage(item.page);
    setMobileNavigationOpen(false);
    if (window.matchMedia('(max-width: 650px)').matches) requestAnimationFrame(() => document.getElementById('main-content')?.focus());
  }, [setPage]);

  const closeMobileNavigation = useCallback(() => {
    setMobileNavigationOpen(false);
    requestAnimationFrame(() => document.getElementById('erp-mobile-menu-trigger')?.focus());
  }, []);

  if (esRestablecimientoContrasena) return <Suspense fallback={<main className="loading-screen" role="status" aria-live="polite">Cargando formulario de restablecimiento…</main>}><RestablecerContrasenaPage tokenInicial={tokenRestablecimiento} correoInicial={correoRestablecimiento} /></Suspense>;
  if (!booted) return <main className="loading-screen" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Cargando CAMDIX ERP…</main>;
  if (enlaceInvitacionValido && !invitacionLogin) {
    return <Suspense fallback={<main className="loading-screen" role="status" aria-live="polite">Cargando invitación…</main>}>
      <InvitacionEmpresaPage tokenInicial={tokenInvitacion} tokenSesion={token ?? ''} onLogin={() => setInvitacionLogin(true)} />
    </Suspense>;
  }
  if (!token || !user) return <AuthScreen onSubmit={handleAuth} onRequestReset={solicitarRestablecimiento} busy={busy} notice={notice} />;
  if (switchingCompany) return <main className="loading-screen" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Cambiando el contexto de empresa…</main>;
  if (!company || !companies.length) {
    if (page === 'sesiones_usuario') {
      return <main className="setup-page"><Suspense fallback={<div className="table-loading" role="status">Cargando sesiones…</div>}><UserSessionsPage token={token} onBack={() => setPage('dashboard')} /></Suspense></main>;
    }

    return <CompanySetup user={user} companies={companies} onActivate={activateCompany} onCreate={createCompany} busy={busy} notice={notice} onLogout={logout} onManageSessions={() => setPage('sesiones_usuario')} />;
  }

  return (
    <div className="app-shell">
      <a className="skip-link" href="#main-content">Saltar al contenido principal</a>
      <NavegacionERP
        empresa={company}
        grupos={visibleNavigationGroups}
        elementos={visibleNavigationItems}
        paginaActiva={paginaVisible}
        grupoActivo={currentNavigationGroup}
        grupoAbierto={openNavigationGroup}
        colapsada={sidebarCollapsed}
        movilAbierto={mobileNavigationOpen}
        onAlternarGrupo={(groupId) => setOpenNavigationGroup((current) => current === groupId ? null : groupId)}
        onAlternarColapso={() => setSidebarCollapsed((current) => !current)}
        onNavegar={navigateFromSidebar}
        onCerrarMovil={closeMobileNavigation}
        apiConnectivity={apiConnectivity}
        onVerificarApi={verifyApiConnection}
      />

      <div className="main-area">
        <header className="topbar">
          <button
            type="button"
            id="erp-mobile-menu-trigger"
            className="mobile-menu-trigger"
            aria-label="Abrir menú de navegación"
            aria-controls="erp-sidebar"
            aria-expanded={mobileNavigationOpen}
            onClick={() => setMobileNavigationOpen(true)}
          ><IconoNavegacion nombre="menu" /></button>
          <div className="topbar-title erp-topbar-title"><span className="eyebrow">ESPACIO DE TRABAJO</span><strong>{company.razon_social}</strong></div>
          <div className="topbar-actions erp-topbar-actions">
            <label className="company-switch"><span>Cambiar empresa</span><select value={company.id} disabled={busy} onChange={(event) => activateCompany(event.target.value)} aria-label="Empresa activa">
              {companies.map((item) => <option key={item.id} value={item.id}>{item.nombre_comercial || item.razon_social}</option>)}
            </select></label>
            <button type="button" className="secondary-button user-sessions-trigger" onClick={() => setPage('sesiones_usuario')}>Sesiones</button>
            <div className="user-chip"><div className="avatar" aria-hidden="true">{(user.name || user.email || 'U').slice(0, 1).toUpperCase()}</div><div><strong>{user.name || 'Usuario'}</strong><small>{user.email}</small></div></div>
            <button className="icon-button" title="Cerrar sesión" aria-label="Cerrar sesión" onClick={logout}>↗</button>
          </div>
        </header>
        <nav className="erp-breadcrumbs" aria-label="Migas de pan">
          {currentNavigationItem.page !== 'dashboard' && <><a href="#/inicio" onClick={(event) => { if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return; event.preventDefault(); setPage('dashboard'); }}>Inicio</a><IconoNavegacion nombre="chevron" />{currentNavigationGroup && <><span>{GRUPOS_ERP.find((group) => group.id === currentNavigationGroup)?.label}</span><IconoNavegacion nombre="chevron" /></>}</>}
          <span aria-current="page">{currentNavigationItem.label}</span>
        </nav>
        {currentNavigationGroup && visibleNavigationItems.filter((item) => item.group === currentNavigationGroup && !item.hidden).length > 1 && <nav className="erp-route-tabs" aria-label={`Secciones de ${GRUPOS_ERP.find((group) => group.id === currentNavigationGroup)?.label}`}>
          {visibleNavigationItems.filter((item) => item.group === currentNavigationGroup && !item.hidden).map((item) => <a
            key={item.key}
            href={`#/${item.route}`}
            aria-current={item.page === paginaVisible ? 'page' : undefined}
            onClick={(event) => { if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return; event.preventDefault(); navigateFromSidebar(item); }}
          >{item.label}</a>)}
        </nav>}
        <span className="sr-only" aria-live="polite" aria-atomic="true">{paginaVisible === 'dashboard' ? 'Inicio' : paginaVisible === 'sesiones_usuario' ? 'Sesiones API' : activeModule?.label ?? 'Módulo'} cargado</span>
        <main id="main-content" className="main-content" tabIndex={-1}>
        {notice && <Notice notice={notice} onClose={() => setNotice(null)} />}
        {!subscriptionVigenteParaVista && <div className="permission-note" role="status" aria-live="polite"><p>Verificando el acceso y los módulos habilitados para esta empresa…</p></div>}
        {subscription?.solo_lectura && <div className="subscription-readonly-banner" role="status"><strong>Acceso de solo lectura · {subscription.estado === 'sin_suscripcion' ? 'sin suscripción' : 'suscripción vencida'}</strong><span>Puedes consultar y exportar la información según tus permisos. Contacta a la administración de plataforma para renovar.</span></div>}
        {subscriptionError && <div className="permission-note" role="status"><p>No se pudo consultar el estado de la suscripción. El servidor mantiene sus controles de acceso.</p><button type="button" className="secondary-button" onClick={() => setSubscriptionRetry((value) => value + 1)}>Reintentar</button></div>}
        {permissionsError && <div className="permission-note" role="alert"><p>No se pudieron cargar los permisos de esta empresa. Los modulos y consultas protegidos se mantienen ocultos.</p><button type="button" className="secondary-button" onClick={retryPermissions} disabled={permissionsLoading}>{permissionsLoading ? "Consultando permisos..." : "Reintentar"}</button></div>}
        <Suspense fallback={<div className="table-loading" role="status"><span className="spinner" aria-hidden="true" /> Cargando módulo…</div>}>
        {paginaVisible === 'sesiones_usuario'
          ? <UserSessionsPage key={`${token}-sesiones-usuario`} token={token} onBack={() => setPage('dashboard')} />
          : paginaVisible === 'dashboard'
          ? <Dashboard key={`${company.id}-dashboard`} token={token} company={company} user={user} permissions={permisosVisibles} modulosHabilitados={modulosHabilitados} onNavigate={setPage} />
          : activeModule?.id === 'solicitudes_compra'
            ? <SolicitudesCompraPanel key={`${company.id}-solicitudes-compra`} token={token} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
          : activeModule?.id === 'activos_fijos'
            ? <ActivosFijosPage key={`${company.id}-activos-fijos`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
          : activeModule?.id === 'politica_contable'
            ? <PoliticaContablePage key={`${company.id}-politica-contable`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
          : activeModule?.id === 'empresa'
            ? <CompanyProfilePage key={`${company.id}-perfil`} token={token} permissions={permisosVisibles} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'tipos_cambio'
              ? <TiposCambioPage key={`${company.id}-tipos-cambio`} token={token} canManage={permisosVisibles.includes('configuracion.gestionar')} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'kardex'
              ? <KardexPage key={`${company.id}-kardex`} token={token} company={company} permissions={permisosVisibles} />
            : activeModule?.id === 'niveles_stock'
              ? <InventarioNivelesPage key={`${company.id}-niveles-stock`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'cierres_inventario'
              ? <CierresInventarioPage key={`${company.id}-cierres-inventario`} token={token} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'recalculos_inventario'
              ? <RecalculosInventarioPage key={`${company.id}-recalculos-inventario`} token={token} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'letras_por_cobrar'
              ? <LetrasFinancierasPage key={`${company.id}-letras-cobrar`} token={token} permissions={permisosVisibles} tipo="cobrar" readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'letras_por_pagar'
              ? <LetrasFinancierasPage key={`${company.id}-letras-pagar`} token={token} permissions={permisosVisibles} tipo="pagar" readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'notas_debito_venta'
              ? <NotasDebitoVentaPage key={`${company.id}-notas-debito-venta`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'ajustes_inventario'
              ? <InventarioAjustesPage key={`${company.id}-ajustes-inventario`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'transferencias_inventario'
              ? <InventarioTransferenciasPage key={`${company.id}-transferencias-inventario`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'trazabilidad_inventario'
              ? <InventarioTrazabilidadPage key={`${company.id}-trazabilidad`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'fabricacion_formulas'
              ? <FabricacionFormulasPage key={`${company.id}-fabricacion-formulas`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'fabricacion_ordenes'
              ? <FabricacionOrdenesPage key={`${company.id}-fabricacion-ordenes`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'reporte_fabricacion'
              ? <ReporteFabricacionOperativaPage key={`${company.id}-reporte-fabricacion`} token={token} company={company} permissions={permisosVisibles} />
            : activeModule?.id === 'contabilidad'
              ? <ContabilidadPreliminarPage key={`${company.id}-contabilidad`} token={token} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'reportes'
              ? <ReportsPage key={`${company.id}-reportes`} token={token} company={company} permissions={permisosVisibles} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'antiguedad_saldos'
              ? <AntiguedadSaldosPage key={`${company.id}-antiguedad-saldos`} token={token} company={company} permissions={permisosVisibles} onPrepareSettlement={prepararLiquidacion} />
            : activeModule?.id === 'sesiones_caja'
              ? <SesionesCajaPage key={`${company.id}-sesiones-caja`} token={token} company={company} permissions={permisosVisibles} />
            : activeModule?.id === 'cobros'
              ? <OperacionesFinancierasPage key={`${company.id}-cobros`} token={token} company={company} permissions={permisosVisibles} tipo="cobro" initialTarget={liquidacionPendiente?.empresaId === Number(company.id) && liquidacionPendiente?.tipo === 'cobro' ? liquidacionPendiente : null} onInitialTargetConsumed={consumirLiquidacionPendiente} />
            : activeModule?.id === 'pagos'
              ? <OperacionesFinancierasPage key={`${company.id}-pagos`} token={token} company={company} permissions={permisosVisibles} tipo="pago" initialTarget={liquidacionPendiente?.empresaId === Number(company.id) && liquidacionPendiente?.tipo === 'pago' ? liquidacionPendiente : null} onInitialTargetConsumed={consumirLiquidacionPendiente} />
            : activeModule?.id === 'movimientos_tesoreria'
              ? <MovimientosTesoreriaPage key={`${company.id}-movimientos-tesoreria`} token={token} company={company} permissions={permisosVisibles} />
            : activeModule?.id === 'conciliaciones_bancarias'
              ? <ConciliacionBancariaPage key={`${company.id}-conciliaciones-bancarias`} token={token} company={company} />
            : activeModule?.id === 'facturas_proveedor'
              ? <FacturasProveedorPage key={`${company.id}-facturas-proveedor`} token={token} company={company} permissions={permisosVisibles} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'importaciones'
              ? <ImportacionesPage key={`${company.id}-importaciones`} token={token} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule?.id === 'facturacion_venta'
              ? <FacturacionVentaPage key={`${company.id}-facturacion-venta`} token={token} user={user} company={company} permissions={permisosVisibles} readOnly={Boolean(subscription?.solo_lectura)} onNotice={notifyInCurrentContext} />
            : activeModule
              ? <ResourcePage key={`${company.id}-${activeModule.id}`} module={activeModule} token={token} user={user} company={company} permissions={permisosVisibles} onNotice={notifyInCurrentContext} />
            : null}
        </Suspense>
        <footer className="page-footer">CAMDIX ERP <span aria-hidden="true">•</span> Gestión empresarial segura</footer>
        </main>
      </div>
    </div>
  );
}

function AuthScreen({ onSubmit, onRequestReset, busy, notice }) {
  const [register, setRegister] = useState(false);
  const [forgotPassword, setForgotPassword] = useState(false);
  const [values, setValues] = useState({ name: '', email: '', password: '', password_confirmation: '' });
  const update = (field) => (event) => setValues((previous) => ({ ...previous, [field]: event.target.value }));
  return (
    <div className="auth-layout">
      <a className="skip-link" href="#main-content">Saltar al contenido principal</a>
      <aside className="auth-aside" aria-hidden="true"><div className="brand brand-large"><span className="brand-mark">C</span><span>CAMDIX<span className="brand-light"> ERP</span></span></div><div className="auth-copy"><span className="eyebrow">GESTIÓN EMPRESARIAL</span><h1>Todo tu negocio,<br />en un solo lugar.</h1><p>Una plataforma clara para controlar tus operaciones, inventario y equipos de trabajo.</p></div><div className="auth-decoration" /></aside>
      <main className="auth-panel" id="main-content" tabIndex={-1}><div className="auth-card">
        <div className="mobile-brand"><span className="brand-mark">C</span> CAMDIX ERP</div>
        <span className="eyebrow">{register ? 'CREAR CUENTA' : 'BIENVENIDO DE NUEVO'}</span><h1 id="auth-title">{forgotPassword ? 'Recupera tu acceso' : register ? 'Comienza con CAMDIX' : 'Inicia sesión'}</h1><p className="muted">{forgotPassword ? 'Enviaremos instrucciones si encontramos una cuenta con ese correo.' : register ? 'Registra tu usuario y luego configura tu empresa.' : 'Ingresa tus datos para continuar.'}</p>
        {notice && <Notice notice={notice} />}
        {forgotPassword ? <form className="stack-form" onSubmit={(event) => { event.preventDefault(); onRequestReset(values.email.trim()); }}>
          <Field label="Correo electrónico" required><input type="email" autoComplete="email" value={values.email} onChange={update('email')} required /></Field>
          <button className="primary-button full-button" disabled={busy}>{busy ? 'Enviando…' : 'Enviar instrucciones'} <span>→</span></button>
        </form> : <form className="stack-form" onSubmit={(event) => { event.preventDefault(); onSubmit(values, register); }}>
          {register && <Field label="Nombre completo" required><input autoComplete="name" value={values.name} onChange={update('name')} required /></Field>}
          <Field label="Correo electrónico" required><input type="email" autoComplete="email" value={values.email} onChange={update('email')} required /></Field>
          <Field label="Contraseña" required><input type="password" autoComplete={register ? 'new-password' : 'current-password'} minLength="8" value={values.password} onChange={update('password')} required /></Field>
          {register && <Field label="Confirmar contraseña" required><input type="password" autoComplete="new-password" minLength="8" value={values.password_confirmation} onChange={update('password_confirmation')} required /></Field>}
          <button className="primary-button full-button" disabled={busy}>{busy ? 'Procesando…' : register ? 'Crear cuenta' : 'Iniciar sesión'} <span>→</span></button>
        </form>}
        <p className="auth-toggle">{register ? '¿Ya tienes una cuenta?' : '¿Primera vez en CAMDIX?'} <button onClick={() => { setRegister(!register); setValues({ name: '', email: '', password: '', password_confirmation: '' }); }}> {register ? 'Inicia sesión' : 'Crea una cuenta'}</button></p>
        {!register && !forgotPassword && <p className="auth-toggle"><button onClick={() => { setForgotPassword(true); setValues({ name: '', email: '', password: '', password_confirmation: '' }); }}>¿Olvidaste tu contraseña?</button></p>}
        {forgotPassword && <p className="auth-toggle"><button onClick={() => { setForgotPassword(false); setValues({ name: '', email: '', password: '', password_confirmation: '' }); }}>Volver a iniciar sesión</button></p>}
        <p className="auth-safe">La sesión API se mantiene en esta pestaña y se cierra desde el menú.</p>
      </div></main>
    </div>
  );
}

function CompanySetup({ user, companies, onActivate, onCreate, busy, notice, onLogout, onManageSessions }) {
  const [showForm, setShowForm] = useState(companies.length === 0);
  const [values, setValues] = useState({ razon_social: '', nombre_comercial: '', tipo_documento: '06', numero_documento: '', correo: user.email || '', telefono: '', direccion: '', codigo_pais: 'PE', codigo_moneda: 'PEN' });
  const set = (field) => (event) => setValues((previous) => ({ ...previous, [field]: event.target.value }));
  const create = (event) => {
    event.preventDefault();
    const data = Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));
    onCreate(data);
  };
  return <main className="setup-page" id="main-content" tabIndex={-1}><a className="skip-link" href="#main-content">Saltar al contenido principal</a><header className="setup-top"><div className="brand"><span className="brand-mark">C</span> CAMDIX ERP</div><div className="setup-actions"><button className="text-button" type="button" onClick={onManageSessions}>Sesiones API</button><button className="text-button" type="button" onClick={onLogout}>Cerrar sesión</button></div></header><div className="setup-card">
    <span className="eyebrow">CONFIGURACIÓN INICIAL</span><h1>{companies.length ? 'Elige una empresa' : 'Registra tu empresa'}</h1><p className="muted">Cada empresa mantiene sus datos y permisos aislados.</p>
    {notice && <Notice notice={notice} />}
    {companies.length > 0 && <div className="company-list">{companies.map((item) => <button key={item.id} className="company-option" disabled={busy} onClick={() => onActivate(item.id)}><span className="company-symbol">{(item.razon_social || 'E').slice(0, 1)}</span><span><strong>{item.nombre_comercial || item.razon_social}</strong><small>{item.numero_documento || 'Empresa registrada'}</small></span><span className="arrow">→</span></button>)}</div>}
    {!showForm && <button className="secondary-button full-button" onClick={() => setShowForm(true)}>+ Registrar otra empresa</button>}
    {showForm && <form className="stack-form company-form" onSubmit={create}>
      <Field label="Razón social" required><input value={values.razon_social} onChange={set('razon_social')} required maxLength="200" /></Field>
      <Field label="Nombre comercial"><input value={values.nombre_comercial} onChange={set('nombre_comercial')} maxLength="200" /></Field>
      <div className="form-row"><Field label="Tipo de documento"><select value={values.tipo_documento} onChange={set('tipo_documento')}><option value="06">06 — RUC</option><option value="01">01 — DNI</option></select></Field><Field label="Número de documento" required><input value={values.numero_documento} onChange={set('numero_documento')} required maxLength="20" /></Field></div>
      <div className="form-row"><Field label="País"><input value={values.codigo_pais} onChange={set('codigo_pais')} maxLength="2" /></Field><Field label="Moneda base del ERP"><input value="PEN" readOnly /></Field></div>
      <Field label="Correo de empresa"><input type="email" value={values.correo} onChange={set('correo')} /></Field>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={() => setShowForm(false)} disabled={!companies.length}>Cancelar</button><button className="primary-button" disabled={busy}>{busy ? 'Guardando…' : 'Crear empresa'} <span>→</span></button></div>
    </form>}
  </div></main>;
}

function DashboardTreasuryTotals({ data, canViewCash, canViewBanks }) {
  const totalPorMoneda = agruparSaldosPorMoneda(
    canViewCash ? data?.cajas ?? [] : [],
    canViewBanks ? data?.cuentas_bancarias ?? [] : [],
  );

  return <section className="balance-section treasury-currency-totals">
    <strong>Totales por moneda de fuentes visibles</strong>
    <small className="balance-empty">Saldos agrupados por moneda original; PEN y USD se muestran por separado.</small>
    {totalPorMoneda === null
      ? <div className="aging-inline-error" role="alert">No se pudo agrupar la respuesta de saldos porque contiene un importe inválido.</div>
      : totalPorMoneda.length
        ? totalPorMoneda.map(({ moneda, saldo }) => <div className="balance-row" data-testid={'tesoreria-total-' + moneda} key={moneda}><span>{moneda}<small>Suma exacta de saldos visibles</small></span><strong>{moneda} {saldo}</strong></div>)
        : <small className="balance-empty">No hay saldos en las fuentes que puedes consultar.</small>}
  </section>;
}

function dashboardVisualUnits(value) {
  const text = String(value ?? '0').trim();
  if (!/^-?\d+(?:\.\d{1,10})?$/.test(text)) return 0n;
  const absolute = text.startsWith('-') ? text.slice(1) : text;
  const [integer, fraction = ''] = absolute.split('.');
  return BigInt(integer) * 10_000_000_000n + BigInt(fraction.padEnd(10, '0'));
}

function DashboardMiniBars({ items, testId }) {
  const groups = new Map();
  for (const item of items ?? []) {
    const group = item.moneda || 'Registros';
    groups.set(group, [...(groups.get(group) ?? []), item]);
  }

  if (!groups.size) return null;

  return <div className="dashboard-mini-bars" data-testid={testId}>
    {[...groups.entries()].map(([group, rows]) => {
      const maximo = rows.reduce((max, row) => {
        const value = dashboardVisualUnits(row.valor);
        return value > max ? value : max;
      }, 0n);

      return <section className="dashboard-mini-bar-group" key={group} aria-label={`Comparación en ${group}`}>
        {groups.size > 1 && <span className="dashboard-mini-bar-currency">{group}</span>}
        {rows.map((row, index) => {
          const unidades = dashboardVisualUnits(row.valor);
          const ancho = maximo > 0n ? Number((unidades * 10_000n) / maximo) / 100 : 0;
          return <div className="balance-row dashboard-mini-bar-row" data-testid={row.testId} key={`${group}-${row.etiqueta}-${index}`}>
            <span><span className="dashboard-mini-bar-label">{row.etiqueta}</span>{row.detalle && <small>{row.detalle}</small>}<span className="dashboard-mini-bar-track" role="img" aria-label={`${row.etiqueta}: ${row.monto}`}><span style={{ width: `${ancho}%` }} /></span></span>
            <strong>{row.monto}</strong>
          </div>;
        })}
      </section>;
    })}
  </div>;
}

function DashboardMetricTiles({ items, testId }) {
  return <div className="dashboard-metric-tiles" data-testid={testId}>
    {items.map((item) => <div className="dashboard-metric-tile" key={item.label}>
      <span>{item.label}</span><strong>{item.value}</strong>{item.detail && <small>{item.detail}</small>}
    </div>)}
  </div>;
}

function Dashboard({ token, company, user, permissions, modulosHabilitados, onNavigate }) {
  const [stats, setStats] = useState({ data: null, errors: {}, loading: true });
  const [statsRetry, setStatsRetry] = useState(0);
  const [indicadoresInicialesListos, setIndicadoresInicialesListos] = useState(false);
  const [treasurySaldos, setTreasurySaldos] = useState({ data: null, loading: true, error: '' });
  const [reintentoSaldosTesoreria, setReintentoSaldosTesoreria] = useState(0);
  const [antiguedad, setAntiguedad] = useState({ data: {}, errors: {}, loading: false });
  const [reintentoAntiguedad, setReintentoAntiguedad] = useState(0);
  const [vencimientosProximos, setVencimientosProximos] = useState({ data: {}, errors: {}, loading: true });
  const [reintentoVencimientos, setReintentoVencimientos] = useState(0);
  const [ventasFinancieras, setVentasFinancieras] = useState({ data: null, loading: false, error: '' });
  const [reintentoVentasFinancieras, setReintentoVentasFinancieras] = useState(0);
  const [resumenFacturasProveedor, setResumenFacturasProveedor] = useState({ data: null, loading: false, error: '' });
  const [reintentoFacturasProveedor, setReintentoFacturasProveedor] = useState(0);
  const [saldosFavorDashboard, setSaldosFavorDashboard] = useState({ data: null, loading: false, error: '', scope: '' });
  const [reintentoSaldosFavor, setReintentoSaldosFavor] = useState(0);
  const [resumenOperativo, setResumenOperativo] = useState({ data: null, loading: false, error: '', scope: '' });
  const [reintentoResumenOperativo, setReintentoResumenOperativo] = useState(0);
  const [serviciosAtendidosDashboard, setServiciosAtendidosDashboard] = useState({ data: null, loading: false, error: '', scope: '' });
  const [reintentoServiciosAtendidos, setReintentoServiciosAtendidos] = useState(0);
  const [productosDespachadosDashboard, setProductosDespachadosDashboard] = useState({ data: null, loading: false, error: '', scope: '' });
  const [reintentoProductosDespachados, setReintentoProductosDespachados] = useState(0);
  const canViewCash = permissions?.includes('caja.ver') ?? false;
  const canViewBanks = permissions?.includes('bancos.ver') ?? false;
  const showTreasury = canViewCash || canViewBanks;
  const canViewCxC = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('cuentas_por_cobrar.ver'));
  const canViewCxP = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('cuentas_por_pagar.ver'));
  const canViewAvailableBalances = canViewCxC || canViewCxP;
  const availableBalancesScope = `${company?.id ?? ''}:${user?.id ?? ''}:${canViewCxC ? 1 : 0}:${canViewCxP ? 1 : 0}`;
  const canViewOperationalSales = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('ventas.ver'));
  const canViewOperationalPurchases = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('compras.ver'));
  const canViewOperationalInventory = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('inventario.ver'));
  const operationalSalesScope = `${company?.id ?? ''}:${user?.id ?? ''}:${canViewOperationalSales ? 1 : 0}`;
  const canLoadOperationalSummary = canViewOperationalSales || canViewOperationalPurchases || canViewOperationalInventory;
  const canViewOperationalSummary = canViewOperationalSales || canViewOperationalPurchases;
  const operationalSummaryScope = `${company?.id ?? ''}:${user?.id ?? ''}:${canViewOperationalSales ? 1 : 0}:${canViewOperationalPurchases ? 1 : 0}:${canViewOperationalInventory ? 1 : 0}`;
  const inventarioActualDashboard = resumenOperativo.data?.inventario_actual;
  const monedaBaseInventarioDashboard = resumenOperativo.data?.moneda_base;
  const resumenServiciosDashboard = serviciosAtendidosDashboard.scope === operationalSalesScope
    && !serviciosAtendidosDashboard.loading && !serviciosAtendidosDashboard.error
    ? serviciosAtendidosDashboard.data?.resumen
    : null;
  const canViewFinancialSales = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('ventas.documentos_financieros.ver'));
  const canViewSupplierInvoiceSummary = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('compras.facturas.ver') && permissions?.includes('cuentas_por_pagar.ver'));
  const hoyDashboard = fechaISOEnZona(new Date(), company.zona_horaria);
  const desdeDashboard = primerDiaDelMesISO(hoyDashboard);
  const hastaDashboard = hoyDashboard;
  const desdeVencimientosDashboard = hoyDashboard;
  const hastaVencimientosDashboard = sumarDiasISO(hoyDashboard, 30);
  const etiquetaSaldoBase = (importe) => company.codigo_moneda && importe !== null && importe !== undefined
    ? `Base ${reportAmount(importe, company.codigo_moneda)}`
    : 'Equivalente base no disponible';
  useEffect(() => {
    let live = true;
    Promise.all(DASHBOARD_QUERIES.filter(([permission]) => permissions?.includes(permission)).map(async ([, path, key, responseKey = key]) => {
      try {
        const result = await apiRequest(path, { token });
        const page = paginationFrom(result, responseKey);
        const rows = collectionFrom(result, responseKey);
        return { key, count: page?.total ?? rows.length, failed: false };
      } catch { return { key, count: null, failed: true }; }
    })).then((values) => {
      if (!live) return;
      setStats({
        data: Object.fromEntries(values.map(({ key, count }) => [key, count])),
        errors: Object.fromEntries(values.filter(({ failed }) => failed).map(({ key }) => [key, true])),
        loading: false,
      });
      setIndicadoresInicialesListos(true);
    });
    return () => { live = false; };
  }, [statsRetry, token, permissions]);

  function retryStats() {
    setStats((current) => ({ ...current, loading: true }));
    setStatsRetry((current) => current + 1);
  }

  useEffect(() => {
    if (!showTreasury || !indicadoresInicialesListos) return undefined;
    let live = true;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setTreasurySaldos((current) => ({ ...current, loading: true, error: '' }));
    apiRequest('/tesoreria/saldos', { token })
      .then((result) => { if (live) setTreasurySaldos({ data: result?.saldos_tesoreria ?? null, loading: false, error: '' }); })
      .catch((requestError) => { if (live) setTreasurySaldos({ data: null, loading: false, error: requestError.message }); });
    return () => { live = false; };
  }, [indicadoresInicialesListos, reintentoSaldosTesoreria, showTreasury, token]);

  function reintentarSaldosTesoreria() {
    setReintentoSaldosTesoreria((actual) => actual + 1);
  }

  useEffect(() => {
    const tipos = [canViewCxC ? 'cobrar' : null, canViewCxP ? 'pagar' : null].filter(Boolean);
    if (!indicadoresInicialesListos || tipos.length === 0) return undefined;
    let live = true;
    // El estado de carga corresponde al cambio de permisos o empresa activa.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setAntiguedad({ data: {}, errors: {}, loading: true });
    Promise.all(tipos.map(async (tipo) => {
      try {
        const result = await apiRequest(`/reportes/antiguedad-saldos?tipo=${tipo}`, { token });
        return [tipo, result?.reporte ?? null, null];
      } catch (requestError) {
        return [tipo, null, requestError.message];
      }
    })).then((results) => {
      if (!live) return;
      const data = {};
      const errors = {};
      for (const [tipo, reporte, error] of results) {
        if (reporte) data[tipo] = reporte;
        if (error) errors[tipo] = error;
      }
      setAntiguedad({ data, errors, loading: false });
    });
    return () => { live = false; };
  }, [canViewCxC, canViewCxP, indicadoresInicialesListos, reintentoAntiguedad, token]);

  function reintentarAntiguedad() {
    setReintentoAntiguedad((actual) => actual + 1);
  }

  useEffect(() => {
    const tipos = [canViewCxC ? 'cobrar' : null, canViewCxP ? 'pagar' : null].filter(Boolean);
    if (!indicadoresInicialesListos || tipos.length === 0) return undefined;
    let live = true;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setVencimientosProximos({ data: {}, errors: {}, loading: true });
    const periodo = new URLSearchParams({
      desde: desdeVencimientosDashboard,
      hasta: hastaVencimientosDashboard,
      fecha_corte: desdeVencimientosDashboard,
      pagina: '1',
      por_pagina: '1',
    });
    Promise.all(tipos.map(async (tipo) => {
      try {
        const result = await apiRequest(`/reportes/vencimientos?tipo=${tipo}&${periodo}`, { token });
        return [tipo, result?.reporte ?? null, null];
      } catch (requestError) {
        return [tipo, null, requestError.message];
      }
    })).then((results) => {
      if (!live) return;
      const data = {};
      const errors = {};
      for (const [tipo, reporte, error] of results) {
        if (reporte) data[tipo] = reporte;
        if (error) errors[tipo] = error;
      }
      setVencimientosProximos({ data, errors, loading: false });
    });
    return () => { live = false; };
  }, [canViewCxC, canViewCxP, company?.id, desdeVencimientosDashboard, hastaVencimientosDashboard, indicadoresInicialesListos, reintentoVencimientos, token]);

  function reintentarVencimientos() {
    setReintentoVencimientos((actual) => actual + 1);
  }

  useEffect(() => {
    if (!canViewFinancialSales || !indicadoresInicialesListos) return undefined;
    let live = true;
    // El periodo queda limitado al mes actual; la API entrega totales decimales por moneda.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setVentasFinancieras({ data: null, loading: true, error: '' });
    const periodo = new URLSearchParams({ desde: desdeDashboard, hasta: hastaDashboard, pagina: '1', por_pagina: '1' });
    apiRequest(`/reportes/documentos-financieros-venta?${periodo}`, { token })
      .then((result) => { if (live) setVentasFinancieras({ data: result?.reporte ?? null, loading: false, error: '' }); })
      .catch((requestError) => { if (live) setVentasFinancieras({ data: null, loading: false, error: requestError.message }); });
    return () => { live = false; };
  }, [canViewFinancialSales, company?.id, desdeDashboard, hastaDashboard, indicadoresInicialesListos, reintentoVentasFinancieras, token]);

  useEffect(() => {
    if (!canViewSupplierInvoiceSummary || !indicadoresInicialesListos) return undefined;
    let live = true;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setResumenFacturasProveedor({ data: null, loading: true, error: '' });
    const periodo = new URLSearchParams({ desde: desdeDashboard, hasta: hastaDashboard, pagina: '1', por_pagina: '1' });
    apiRequest(`/reportes/facturas-proveedor-confirmadas?${periodo}`, { token })
      .then((result) => { if (live) setResumenFacturasProveedor({ data: result?.reporte ?? null, loading: false, error: '' }); })
      .catch((requestError) => { if (live) setResumenFacturasProveedor({ data: null, loading: false, error: requestError.message }); });
    return () => { live = false; };
  }, [canViewSupplierInvoiceSummary, company?.id, desdeDashboard, hastaDashboard, indicadoresInicialesListos, reintentoFacturasProveedor, token]);

  useEffect(() => {
    if (!canViewAvailableBalances || !indicadoresInicialesListos) return undefined;
    let live = true;
    // El resumen no usa un periodo: los saldos disponibles representan el momento de consulta.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setSaldosFavorDashboard({ data: null, loading: true, error: '', scope: availableBalancesScope });
    apiRequest('/reportes/saldos-favor?por_pagina=1', { token })
      .then((result) => {
        if (live) setSaldosFavorDashboard({ data: result?.reporte ?? null, loading: false, error: '', scope: availableBalancesScope });
      })
      .catch((requestError) => {
        if (live) setSaldosFavorDashboard({ data: null, loading: false, error: requestError.message, scope: availableBalancesScope });
      });
    return () => { live = false; };
  }, [availableBalancesScope, canViewAvailableBalances, company?.id, indicadoresInicialesListos, reintentoSaldosFavor, token]);

  useEffect(() => {
    if (!canLoadOperationalSummary || !indicadoresInicialesListos) return undefined;
    let live = true;
    // El resumen se limita al mes actual en el calendario de la empresa activa.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setResumenOperativo({ data: null, loading: true, error: '', scope: operationalSummaryScope });
    const periodo = new URLSearchParams({ desde: desdeDashboard, hasta: hastaDashboard });
    apiRequest(`/reportes/resumen?${periodo}`, { token })
      .then((result) => {
        if (live) setResumenOperativo({ data: result?.reporte ?? null, loading: false, error: '', scope: operationalSummaryScope });
      })
      .catch((requestError) => {
        if (live) setResumenOperativo({ data: null, loading: false, error: requestError.message, scope: operationalSummaryScope });
      });
    return () => { live = false; };
  }, [canLoadOperationalSummary, company?.id, desdeDashboard, hastaDashboard, indicadoresInicialesListos, operationalSummaryScope, reintentoResumenOperativo, token]);

  useEffect(() => {
    if (!canViewOperationalSales || !indicadoresInicialesListos) return undefined;
    let live = true;
    // El reporte de servicios cuenta entregas y líneas del mes local, sin generar importes ni deuda.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setServiciosAtendidosDashboard({ data: null, loading: true, error: '', scope: operationalSalesScope });
    const periodo = new URLSearchParams({ desde: desdeDashboard, hasta: hastaDashboard, pagina: '1', por_pagina: '1' });
    apiRequest(`/reportes/servicios?${periodo}`, { token })
      .then((result) => {
        if (live) setServiciosAtendidosDashboard({ data: result?.reporte ?? null, loading: false, error: '', scope: operationalSalesScope });
      })
      .catch((requestError) => {
        if (live) setServiciosAtendidosDashboard({ data: null, loading: false, error: requestError.message, scope: operationalSalesScope });
      });
    return () => { live = false; };
  }, [canViewOperationalSales, company?.id, desdeDashboard, hastaDashboard, indicadoresInicialesListos, operationalSalesScope, reintentoServiciosAtendidos, token]);

  useEffect(() => {
    if (!canViewOperationalSales || !indicadoresInicialesListos) return undefined;
    let live = true;
    // El informe existente entrega los diez productos con mayor actividad despachada del mes local.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setProductosDespachadosDashboard({ data: null, loading: true, error: '', scope: operationalSalesScope });
    const periodo = new URLSearchParams({ desde: desdeDashboard, hasta: hastaDashboard });
    apiRequest(`/reportes/ventas?${periodo}`, { token })
      .then((result) => {
        if (live) setProductosDespachadosDashboard({ data: result?.reporte ?? null, loading: false, error: '', scope: operationalSalesScope });
      })
      .catch((requestError) => {
        if (live) setProductosDespachadosDashboard({ data: null, loading: false, error: requestError.message, scope: operationalSalesScope });
      });
    return () => { live = false; };
  }, [canViewOperationalSales, company?.id, desdeDashboard, hastaDashboard, indicadoresInicialesListos, operationalSalesScope, reintentoProductosDespachados, token]);

  const errorVencimientos = (tipo) => {
    const permitido = tipo === 'cobrar' ? canViewCxC : canViewCxP;
    if (!permitido) return null;
    if (vencimientosProximos.errors[tipo]) {
      return <div className="aging-inline-error" role="alert" aria-live="assertive" aria-atomic="true"><span>{tipo === 'cobrar' ? 'CxC' : 'CxP'}: {vencimientosProximos.errors[tipo]}</span><button type="button" className="text-button" aria-label={`Reintentar vencimientos ${tipo === 'cobrar' ? 'por cobrar' : 'por pagar'}`} onClick={reintentarVencimientos} disabled={vencimientosProximos.loading}>Reintentar</button></div>;
    }
    return null;
  };
  const vencimientosDashboardItems = ['cobrar', 'pagar'].flatMap((tipo) => {
    const permitido = tipo === 'cobrar' ? canViewCxC : canViewCxP;
    if (!permitido || vencimientosProximos.errors[tipo]) return [];
    const totales = vencimientosProximos.data[tipo]?.totales_por_moneda ?? {};
    return Object.entries(totales).map(([moneda, total]) => ({
      moneda,
      etiqueta: tipo === 'cobrar' ? 'Por cobrar' : 'Por pagar',
      detalle: `${total.cantidad_cuotas} ${total.cantidad_cuotas === 1 ? 'cuota' : 'cuotas'}`,
      valor: total.saldo_pendiente,
      monto: reportAmount(total.saldo_pendiente, moneda),
    }));
  });
  const cards = [
    ['Terceros', 'terceros', 'terceros', 'terceros.ver', 'Clientes y proveedores'], ['Productos', 'productos', 'productos', 'productos.ver', 'Catálogo activo'],
    ['Listas de precios', 'listas_precios', 'listas_precios', 'productos.ver', 'PEN y USD'], ['Saldos de inventario', 'existencias', 'existencias', 'inventario.ver', 'Posiciones por almacén'], ['Órdenes de compra', 'compras', 'compras', 'compras.ver', 'Abastecimiento'], ['Pedidos de venta', 'ventas', 'ventas', 'ventas.ver', 'Comercial'],
    ['Cuentas por cobrar', 'cuentas_por_cobrar', 'cuentas_por_cobrar', 'cuentas_por_cobrar.ver', 'Documentos y saldo pendiente'], ['Cuentas por pagar', 'cuentas_por_pagar', 'cuentas_por_pagar', 'cuentas_por_pagar.ver', 'Facturas y vencimientos'],
  ].filter(([, , , permission]) => permissions?.includes(permission));

  return <section className="content-page dashboard-page">
    <div className="welcome-block"><div><span className="eyebrow">PANEL GENERAL</span><h1>Hola, {user.name?.split(' ')[0] || 'bienvenido'} <span className="wave" aria-hidden="true">✦</span></h1><p>Resumen operativo de <strong>{company.nombre_comercial || company.razon_social}</strong>.</p></div><div className="date-pill">{formatearFechaEnZona(new Date(), company.zona_horaria, { dateStyle: 'full' })}</div></div>
    {stats.loading && permissions !== null && <p className="sr-only" role="status" aria-live="polite">Consultando indicadores.</p>}
    {Object.keys(stats.errors).length > 0 && <div className="notice error dashboard-query-error" role="alert" aria-live="assertive"><span aria-hidden="true">!</span><p>No se pudieron consultar algunos indicadores. Se muestran como no disponibles, no como cero.</p><button type="button" className="text-button" onClick={retryStats} disabled={stats.loading}>{stats.loading ? 'Consultando…' : 'Reintentar'}</button></div>}
    <div className="stats-grid">{cards.map(([label, key, page, , sub]) => {
      const unavailable = stats.errors[key];
      const count = stats.data?.[key];
      return <button className="stat-card" key={key} onClick={() => onNavigate(page)}><span className="stat-label">{label}<span aria-hidden="true">↗</span></span><strong>{stats.loading ? '…' : unavailable || count === null || count === undefined ? '—' : count.toLocaleString('es-PE')}</strong><small>{stats.loading ? 'Consultando datos…' : unavailable ? 'No disponible' : sub}</small></button>;
    })}</div>
    <div className="dashboard-bottom"><article className="welcome-card"><div className="welcome-card-icon" aria-hidden="true">✧</div><div><span className="eyebrow">TU ESPACIO DE TRABAJO</span><h2>Tu operación, de un vistazo</h2><p>Datos de la empresa activa y tus permisos.</p></div></article><article className="module-card"><span className="eyebrow">MÓDULOS DISPONIBLES</span><div className="quick-links">{MODULES.filter((item) => !item.internalOnly && permisoVisibleModulo(item, permissions) && planPermiteModulo(item.id, modulosHabilitados)).slice(0, 6).map((item) => <button key={item.id} onClick={() => onNavigate(item.id)}><IconoNavegacion nombre={item.icon} className="quick-link-icon" />{item.label}<b aria-hidden="true">→</b></button>)}</div></article>{showTreasury && <article className="module-card treasury-balance-card"><header><div><span className="eyebrow">TESORERÍA</span><h2>Saldos por origen</h2></div><button className="text-button" onClick={() => onNavigate('movimientos_tesoreria')}>Movimientos →</button></header>
      {treasurySaldos.error ? <div className="aging-inline-error" role="alert" aria-live="assertive" aria-atomic="true"><span>No se pudieron consultar los saldos. {treasurySaldos.error}</span><button type="button" className="text-button" onClick={reintentarSaldosTesoreria} disabled={treasurySaldos.loading}>Reintentar saldos de tesorería</button></div> : treasurySaldos.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando caja y bancos…</div> : <>
        <DashboardTreasuryTotals data={treasurySaldos.data} canViewCash={canViewCash} canViewBanks={canViewBanks} />
        {canViewCash && <section className="balance-section"><strong>Cajas · sesiones abiertas</strong>{treasurySaldos.data?.cajas?.length ? <DashboardMiniBars testId="dashboard-cash-bars" items={treasurySaldos.data.cajas.map((item) => ({ moneda: item.moneda, etiqueta: item.caja, detalle: `Sesión #${item.sesion_caja_id} · ${etiquetaSaldoBase(item.saldo_moneda_base)}`, valor: item.saldo, monto: reportAmount(item.saldo, item.moneda) }))} /> : <small className="balance-empty">No hay sesiones de caja abiertas.</small>}</section>}
        {canViewBanks && <section className="balance-section"><strong>Cuentas bancarias</strong>{treasurySaldos.data?.cuentas_bancarias?.length ? <DashboardMiniBars testId="dashboard-bank-bars" items={treasurySaldos.data.cuentas_bancarias.map((item) => ({ moneda: item.moneda, etiqueta: item.cuenta, detalle: etiquetaSaldoBase(item.saldo_moneda_base), valor: item.saldo, monto: reportAmount(item.saldo, item.moneda) }))} /> : <small className="balance-empty">No hay cuentas bancarias registradas.</small>}</section>}
      </>}
    </article>}</div>
    <div className="dashboard-insights">
    {(canViewCxC || canViewCxP) && <article className="module-card treasury-balance-card financial-aging-summary"><header><div><span className="eyebrow">SALDOS · CORTE ACTUAL</span><h2>Cuentas por cobrar y pagar</h2></div><button className="text-button" onClick={() => onNavigate('antiguedad_saldos')}>Ver antigüedad →</button></header>
      {antiguedad.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando saldos pendientes…</div> : <>
        {canViewCxC && (antiguedad.errors.cobrar ? <div className="aging-inline-error" role="alert" aria-live="assertive" aria-atomic="true"><span>CxC: {antiguedad.errors.cobrar}</span><button type="button" className="text-button" aria-label="Reintentar antigüedad por cobrar" onClick={reintentarAntiguedad} disabled={antiguedad.loading}>Reintentar</button></div> : <section className="balance-section"><strong>Por cobrar</strong>{Object.keys(antiguedad.data.cobrar?.totales_por_moneda ?? {}).length ? <DashboardAgingRows reporte={antiguedad.data.cobrar} tipo="cobrar" /> : <small className="balance-empty">Sin saldos pendientes.</small>}</section>)}
        {canViewCxP && (antiguedad.errors.pagar ? <div className="aging-inline-error" role="alert" aria-live="assertive" aria-atomic="true"><span>CxP: {antiguedad.errors.pagar}</span><button type="button" className="text-button" aria-label="Reintentar antigüedad por pagar" onClick={reintentarAntiguedad} disabled={antiguedad.loading}>Reintentar</button></div> : <section className="balance-section"><strong>Por pagar</strong>{Object.keys(antiguedad.data.pagar?.totales_por_moneda ?? {}).length ? <DashboardAgingRows reporte={antiguedad.data.pagar} tipo="pagar" /> : <small className="balance-empty">Sin saldos pendientes.</small>}</section>)}
      </>}
    </article>}
    {(canViewCxC || canViewCxP) && <article className="module-card treasury-balance-card upcoming-due-summary"><header><div><span className="eyebrow">CRONOGRAMA · HOY Y PRÓXIMOS 30 DÍAS</span><h2>Vencimientos próximos</h2></div><button className="text-button" onClick={() => onNavigate('antiguedad_saldos')}>Ver programación →</button></header>
      <small className="balance-empty">Vencen en 30 días · pendientes de pago.</small>
      {vencimientosProximos.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando cronogramas…</div> : <>
        {errorVencimientos('cobrar')}
        {errorVencimientos('pagar')}
        {vencimientosDashboardItems.length ? <DashboardMiniBars testId="dashboard-due-bars" items={vencimientosDashboardItems} /> : !vencimientosProximos.errors.cobrar && !vencimientosProximos.errors.pagar && <small className="balance-empty">Sin cuotas próximas.</small>}
      </>}
    </article>}
    {canViewAvailableBalances && <article className="module-card treasury-balance-card available-balances-summary"><header><div><span className="eyebrow">CARTERA · CORTE ACTUAL</span><h2>Anticipos y créditos disponibles</h2></div><button className="text-button" onClick={() => onNavigate('reportes')}>Ver reporte →</button></header>
      <small className="balance-empty">Disponibles para aplicar · fuera de caja y bancos.</small>
      {saldosFavorDashboard.scope !== availableBalancesScope || saldosFavorDashboard.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando saldos disponibles…</div> : saldosFavorDashboard.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudieron consultar los saldos a favor. {saldosFavorDashboard.error}</span><button className="text-button" onClick={() => setReintentoSaldosFavor((actual) => actual + 1)}>Reintentar</button></div> : (saldosFavorDashboard.data?.por_tipo_y_moneda ?? []).length ? <DashboardMiniBars testId="dashboard-available-balance-bars" items={saldosFavorDashboard.data.por_tipo_y_moneda.map((item) => ({ moneda: item.moneda, etiqueta: item.tipo_saldo === 'anticipo_cliente' ? 'Anticipos de clientes' : item.tipo_saldo === 'anticipo_proveedor' ? 'Anticipos a proveedores' : 'Créditos de notas', detalle: `${item.cantidad_operaciones} ${item.cantidad_operaciones === 1 ? 'operación' : 'operaciones'}`, valor: item.saldo_disponible, monto: reportAmount(item.saldo_disponible, item.moneda) }))} /> : <small className="balance-empty">Sin anticipos ni créditos disponibles.</small>}
    </article>}
    {canViewOperationalSummary && <article className="module-card treasury-balance-card operational-flow-summary"><header><div><span className="eyebrow">OPERACIÓN · {desdeDashboard} — {hastaDashboard}</span><h2>Despachos y recepciones</h2></div><button className="text-button" onClick={() => onNavigate('reportes')}>Ver reportes →</button></header>
      <small className="balance-empty">Actividad física del mes.</small>
      {resumenOperativo.scope !== operationalSummaryScope || resumenOperativo.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando actividad…</div> : resumenOperativo.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudo consultar la actividad operativa. {resumenOperativo.error}</span><button className="text-button" onClick={() => setReintentoResumenOperativo((actual) => actual + 1)}>Reintentar</button></div> : <>
        <DashboardMiniBars testId="dashboard-operational-bars" items={[
          ...(canViewOperationalSales ? (resumenOperativo.data?.ventas_despachadas?.por_moneda ?? []).map((item) => ({ moneda: item.moneda, etiqueta: 'Despachos de venta', detalle: `${resumenOperativo.data?.ventas_despachadas?.cantidad_despachos ?? 0} documentos`, valor: item.importe, monto: reportAmount(item.importe, item.moneda) })) : []),
          ...(canViewOperationalPurchases ? (resumenOperativo.data?.compras_recibidas?.por_moneda ?? []).map((item) => ({ moneda: item.moneda, etiqueta: 'Recepciones de compra', detalle: `${resumenOperativo.data?.compras_recibidas?.cantidad_recepciones ?? 0} documentos`, valor: item.importe, monto: reportAmount(item.importe, item.moneda) })) : []),
        ]} />
        {!resumenOperativo.data?.ventas_despachadas?.por_moneda?.length && canViewOperationalSales && <small className="balance-empty">Sin despachos de venta.</small>}
        {!resumenOperativo.data?.compras_recibidas?.por_moneda?.length && canViewOperationalPurchases && <small className="balance-empty">Sin recepciones de compra.</small>}
      </>}
    </article>}
    {canViewOperationalSales && <article className="module-card treasury-balance-card dashboard-top-products"><header><div><span className="eyebrow">DESPACHOS · {desdeDashboard} — {hastaDashboard}</span><h2>Productos con mayor importe despachado</h2></div><button className="text-button" onClick={() => onNavigate('reportes')}>Ver reporte →</button></header>
      <small className="balance-empty">Importe despachado por moneda · no es ingreso confirmado.</small>
      {productosDespachadosDashboard.scope !== operationalSalesScope || productosDespachadosDashboard.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando productos despachados…</div> : productosDespachadosDashboard.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudo consultar el detalle de productos despachados. {productosDespachadosDashboard.error}</span><button className="text-button" onClick={() => setReintentoProductosDespachados((actual) => actual + 1)}>Reintentar</button></div> : (productosDespachadosDashboard.data?.productos_mas_vendidos ?? []).length ? <DashboardMiniBars testId="dashboard-top-product-bars" items={productosDespachadosDashboard.data.productos_mas_vendidos.slice(0, 5).map((item) => ({ moneda: item.moneda, etiqueta: item.nombre, detalle: `${item.codigo} · ${item.cantidad} unidades`, valor: item.importe, monto: reportAmount(item.importe, item.moneda), testId: 'producto-despachado-dashboard' }))} /> : <small className="balance-empty">No hay productos despachados en este periodo.</small>}
    </article>}
    {canViewOperationalSales && <article className="module-card treasury-balance-card services-attended-summary"><header><div><span className="eyebrow">SERVICIOS ATENDIDOS · {desdeDashboard} — {hastaDashboard}</span><h2>Cumplimiento de servicios</h2></div><button className="text-button" onClick={() => onNavigate('reportes')}>Ver reportes →</button></header>
      <small className="balance-empty">Entregas y líneas atendidas.</small>
      {serviciosAtendidosDashboard.scope !== operationalSalesScope || serviciosAtendidosDashboard.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando servicios atendidos…</div> : serviciosAtendidosDashboard.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudieron consultar los servicios atendidos. {serviciosAtendidosDashboard.error}</span><button className="text-button" onClick={() => setReintentoServiciosAtendidos((actual) => actual + 1)}>Reintentar</button></div> : <>
        <DashboardMetricTiles testId="dashboard-service-metrics" items={[
          { label: 'Entregas', value: resumenServiciosDashboard?.cantidad_entregas ?? '—' },
          { label: 'Líneas atendidas', value: resumenServiciosDashboard?.cantidad_lineas ?? '—' },
        ]} />
      </>}
    </article>}
    {canViewOperationalInventory && <article className="module-card treasury-balance-card inventory-valuation-summary"><header><div><span className="eyebrow">INVENTARIO · CORTE ACTUAL</span><h2>Existencias valorizadas</h2></div><button className="text-button" onClick={() => onNavigate('existencias')}>Ver inventario →</button></header>
      <small className="balance-empty">Costo promedio · preliminar.</small>
      {resumenOperativo.scope !== operationalSummaryScope || resumenOperativo.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando existencias…</div> : resumenOperativo.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudo consultar la valorización de existencias. {resumenOperativo.error}</span><button className="text-button" onClick={() => setReintentoResumenOperativo((actual) => actual + 1)}>Reintentar</button></div> : <>
        {monedaBaseInventarioDashboard && inventarioActualDashboard?.valoracion_moneda_base !== null && inventarioActualDashboard?.valoracion_moneda_base !== undefined
          ? <DashboardMetricTiles testId="dashboard-inventory-metrics" items={[
            { label: 'Productos con stock', value: inventarioActualDashboard?.productos_con_stock ?? '—' },
            { label: 'Valor estimado', value: reportAmount(inventarioActualDashboard.valoracion_moneda_base, monedaBaseInventarioDashboard), detail: 'Costo promedio · preliminar' },
          ]} />
          : <small className="balance-empty">Moneda base o valorización no disponible.</small>}
      </>}
    </article>}
    {canViewSupplierInvoiceSummary && <article className="module-card treasury-balance-card supplier-invoice-summary"><header><div><span className="eyebrow">FACTURAS DE PROVEEDOR CONFIRMADAS · CxP RECONOCIDA</span><h2>Este mes</h2></div><button className="text-button" onClick={() => onNavigate('facturas_proveedor')}>Ver facturas →</button></header>
      {resumenFacturasProveedor.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando facturas reconocidas…</div> : resumenFacturasProveedor.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudo consultar el resumen de facturas. {resumenFacturasProveedor.error}</span><button className="text-button" onClick={() => setReintentoFacturasProveedor((actual) => actual + 1)}>Reintentar</button></div> : resumenFacturasProveedor.data?.por_moneda?.length ? <DashboardMetricTiles testId="dashboard-supplier-invoice-metrics" items={resumenFacturasProveedor.data.por_moneda.map((totales) => ({ label: totales.moneda, value: reportAmount(totales.importe_total, totales.moneda), detail: `${totales.cantidad_facturas} ${totales.cantidad_facturas === 1 ? 'factura' : 'facturas'}` }))} /> : <small className="balance-empty">Sin facturas confirmadas este mes.</small>}
    </article>}
    {canViewFinancialSales && <article className="module-card treasury-balance-card financial-sales-summary"><header><div><span className="eyebrow">VENTAS CONFIRMADAS · COMERCIAL NO FISCAL</span><h2>Este mes</h2></div><button className="text-button" onClick={() => onNavigate('reportes')}>Ver reportes →</button></header>
      {ventasFinancieras.loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" aria-hidden="true" /> Consultando documentos confirmados…</div> : ventasFinancieras.error ? <div className="aging-inline-error" role="alert" aria-live="assertive"><span>No se pudo consultar el resumen de ventas. {ventasFinancieras.error}</span><button className="text-button" onClick={() => setReintentoVentasFinancieras((actual) => actual + 1)}>Reintentar</button></div> : ventasFinancieras.data?.por_moneda?.length ? <DashboardMetricTiles testId="dashboard-financial-sales-metrics" items={ventasFinancieras.data.por_moneda.map((totales) => ({ label: totales.moneda, value: reportAmount(totales.total, totales.moneda), detail: `${totales.cantidad_documentos} ${totales.cantidad_documentos === 1 ? 'documento' : 'documentos'}` }))} /> : <small className="balance-empty">Sin documentos confirmados este mes.</small>}
    </article>}
    </div>
  </section>;
}

function KardexPage({ token, company, permissions }) {
  const [selectedWarehouse, setSelectedWarehouse] = useState(null);
  const [selectedProduct, setSelectedProduct] = useState(null);
  const [warehouseId, setWarehouseId] = useState('');
  const [productId, setProductId] = useState('');
  const [pageSize, setPageSize] = useState('50');
  const [movements, setMovements] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [appliedFilters, setAppliedFilters] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [exportError, setExportError] = useState('');
  const [exporting, setExporting] = useState(false);
  const canExport = Boolean(permissions?.includes('inventario.ver') && permissions?.includes('reportes.exportar'));

  const loadMovements = useCallback(async (filters, requestedPage = 1) => {
    if (!filters?.almacen_id || !filters?.producto_id) return;

    const params = new URLSearchParams({
      almacen_id: String(filters.almacen_id),
      producto_id: String(filters.producto_id),
      por_pagina: String(filters.por_pagina),
      page: String(requestedPage),
    });
    setLoading(true);
    setError('');

    try {
      const result = await apiRequest(`/inventario/kardex?${params.toString()}`, { token });
      const page = paginationFrom(result, 'movimientos');
      setMovements(collectionFrom(result, 'movimientos'));
      setPagination(page);
    } catch (requestError) {
      setError(requestError.message);
      setMovements([]);
      setPagination(null);
    } finally {
      setLoading(false);
    }
  }, [token]);

  function search(event) {
    event.preventDefault();
    setError('');

    if (!warehouseId || !productId) {
      setError('Selecciona un almacén y un producto para consultar su kardex.');
      return;
    }

    const filters = {
      almacen_id: warehouseId,
      producto_id: productId,
      por_pagina: pageSize,
      almacen: selectedWarehouse,
      producto: selectedProduct,
    };
    setAppliedFilters(filters);
    setMovements([]);
    setPagination(null);
    loadMovements(filters, 1);
  }

  function selectWarehouse(value, row) {
    setWarehouseId(value);
    setSelectedWarehouse(row ?? null);
  }

  function selectProduct(value, row) {
    setProductId(value);
    setSelectedProduct(row ?? null);
  }

  async function exportKardex() {
    if (!canExport || !appliedFilters || loading || exporting) return;

    const params = new URLSearchParams({
      almacen_id: String(appliedFilters.almacen_id),
      producto_id: String(appliedFilters.producto_id),
    });
    setExporting(true);
    setExportError('');
    try {
      const blob = await apiBlob(`/inventario/kardex/exportar?${params.toString()}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `kardex_almacen_${appliedFilters.almacen_id}_producto_${appliedFilters.producto_id}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setExportError(requestError.message);
    } finally {
      setExporting(false);
    }
  }

  const appliedWarehouse = appliedFilters?.almacen ?? null;
  const appliedProduct = appliedFilters?.producto ?? null;

  return <section className="content-page kardex-page">
    <div className="page-heading"><div><span className="eyebrow">INVENTARIO · MOVIMIENTOS INMUTABLES</span><h1>Kardex</h1><p>Consulta el historial del producto por almacén. Los filtros usan registros de la empresa activa.</p></div></div>

    <form className="kardex-filters" onSubmit={search}>
      <div className="kardex-filter-row">
        <Field label="Almacén" required><SelectorRemoto
          key={`kardex-almacen-${company?.id ?? ''}`}
          token={token}
          endpoint="/almacenes"
          collectionKey="almacenes"
          label="Almacén"
          value={warehouseId}
          initialLabel={selectedWarehouse ? `${selectedWarehouse.codigo} · ${selectedWarehouse.nombre}${selectedWarehouse.activo ? '' : ' (inactivo)'}` : ''}
          contextKey={company?.id ?? ''}
          required
          onChange={selectWarehouse}
        /></Field>
        <Field label="Producto con control de existencias" required><SelectorRemoto
          key={`kardex-producto-${company?.id ?? ''}`}
          token={token}
          endpoint="/productos?controla_existencias=1"
          collectionKey="productos"
          label="Producto con control de existencias"
          value={productId}
          initialLabel={selectedProduct ? `${selectedProduct.codigo} — ${selectedProduct.nombre}${selectedProduct.activo ? '' : ' (inactivo)'}` : ''}
          contextKey={company?.id ?? ''}
          required
          onChange={selectProduct}
        /></Field>
        <Field label="Movimientos por página"><select value={pageSize} onChange={(event) => setPageSize(event.target.value)}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></Field>
        <button className="primary-button" disabled={loading || !warehouseId || !productId}>{loading ? 'Consultando…' : 'Consultar kardex'}</button>
      </div>
      <small className="kardex-hint">Busca por código o nombre. La selección se consulta en la API con paginación.</small>
    </form>
    {exportError && <Notice notice={{ type: 'error', text: `No se pudo exportar el kardex. ${exportError}` }} />}

    {error && <div className="empty-state error-state"><span aria-hidden="true">!</span><strong>No se pudo cargar el kardex</strong><p>{error}</p><button className="secondary-button" onClick={() => appliedFilters && loadMovements(appliedFilters, pagination?.current_page ?? 1)} disabled={!appliedFilters || loading}>Reintentar</button></div>}
    {!error && !appliedFilters && <div className="empty-state"><span aria-hidden="true">↗</span><strong>Selecciona los filtros</strong><p>Elige un almacén y un producto para consultar sus movimientos de inventario.</p></div>}
    {!error && appliedFilters && loading && <div className="table-loading"><span className="spinner" /> Cargando movimientos…</div>}
    {!error && appliedFilters && !loading && movements.length === 0 && <div className="empty-state"><span aria-hidden="true">⌕</span><strong>No hay movimientos para estos filtros</strong><p>Cuando el producto tenga actividad en este almacén, aparecerá aquí.</p></div>}
    {!error && appliedFilters && !loading && movements.length > 0 && <div className="table-card kardex-table-card kardex-print-document">
      <div className="print-only treasury-print-banner kardex-print-banner"><strong>KARDEX · HISTORIAL DE INVENTARIO</strong><p>{appliedWarehouse?.codigo} · {appliedWarehouse?.nombre} · {appliedProduct?.codigo} · {appliedProduct?.nombre}</p><p>Se imprimen {movements.length} de {pagination?.total ?? movements.length} movimientos · Página {pagination?.current_page ?? 1} de {pagination?.last_page ?? 1}.</p><small>La impresión contiene únicamente la página visible. El CSV exporta todo el historial del producto y almacén seleccionados.</small></div>
      <div className="table-toolbar"><div><strong>{pagination?.total ?? movements.length} movimientos</strong><small>{pagination?.from ?? 0}–{pagination?.to ?? movements.length} de {pagination?.total ?? movements.length} · {appliedWarehouse?.nombre} · {appliedProduct?.nombre}</small></div><div className="kardex-table-actions">{canExport && <button className="secondary-button print-screen-only" onClick={exportKardex} disabled={loading || exporting}>{exporting ? 'Exportando…' : 'Exportar Kardex CSV'}</button>}<button className="secondary-button print-screen-only" onClick={() => window.print()}>Imprimir página actual</button><button className="icon-button refresh-button print-screen-only" aria-label="Actualizar kardex" onClick={() => loadMovements(appliedFilters, pagination?.current_page ?? 1)} disabled={loading}>↻</button></div></div>
      <div className="table-scroll"><table className="kardex-table"><caption className="sr-only">Kardex de inventario del producto y almacén seleccionados</caption><thead><tr><th>Fecha</th><th>Movimiento</th><th>Operación / referencia</th><th>Usuario</th><th>Cantidad</th><th>Saldo antes → después</th><th>Costo unitario</th><th>Costo total</th></tr></thead><tbody>
        {movements.map((movement) => <tr key={movement.id}>
          <td>{formatReturnTimestamp(movement.created_at, company.zona_horaria)}</td>
          <td><span className={`badge ${movement.tipo === 'entrada' || movement.tipo === 'saldo_inicial' ? 'badge-positive' : 'badge-neutral'}`}>{movement.tipo || '—'}</span></td>
          <td><strong>{movement.operacion?.tipo || '—'}</strong><small className="kardex-reference">{movement.operacion?.referencia || movement.operacion?.observacion || 'Sin referencia'}</small></td>
          <td>{movement.operacion?.usuario?.name || movement.operacion?.usuario?.email || '—'}</td>
          <td>{decimalText(movement.cantidad)}</td>
          <td>{decimalText(movement.cantidad_anterior)} → {decimalText(movement.cantidad_posterior)}</td>
          <td>{decimalText(movement.costo_unitario)}</td>
          <td>{decimalText(movement.costo_total)}</td>
        </tr>)}
      </tbody></table></div>
      {pagination?.last_page > 1 && <div className="table-pagination print-screen-only"><button className="secondary-button" disabled={loading || pagination.current_page <= 1} onClick={() => loadMovements(appliedFilters, pagination.current_page - 1)}>Anterior</button><span>Página {pagination.current_page} de {pagination.last_page} · {pagination.total} movimientos</span><button className="secondary-button" disabled={loading || pagination.current_page >= pagination.last_page} onClick={() => loadMovements(appliedFilters, pagination.current_page + 1)}>Siguiente</button></div>}
    </div>}
  </section>;
}

function CompanyProfilePage({ token, permissions, onNotice }) {
  const [company, setCompany] = useState(null);
  const [values, setValues] = useState({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [loadAttempt, setLoadAttempt] = useState(0);
  const canEdit = Boolean(permissions?.includes('empresas.editar'));
  useEffect(() => {
    let live = true;
    apiRequest('/empresa', { token }).then((result) => {
      if (!live) return;
      setCompany(result?.empresa ?? null);
      setValues(Object.fromEntries(['razon_social', 'nombre_comercial', 'tipo_documento', 'numero_documento', 'correo', 'telefono', 'direccion', 'codigo_pais', 'codigo_moneda', 'zona_horaria'].map((field) => [field, result?.empresa?.[field] ?? ''])));
    }).catch((requestError) => { if (live) setError(requestError.message); }).finally(() => { if (live) setLoading(false); });
    return () => { live = false; };
  }, [token, loadAttempt]);
  function retryLoad() {
    setError('');
    setCompany(null);
    setValues({});
    setLoading(true);
    setLoadAttempt((current) => current + 1);
  }
  const change = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.value }));
  async function save(event) {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      const result = await apiRequest('/empresa', { token, method: 'PATCH', body: values });
      setCompany(result?.empresa ?? company);
      onNotice({ type: 'success', text: result?.message || 'Perfil actualizado.' });
    } catch (requestError) { setError(requestError.message); }
    finally { setSaving(false); }
  }
  return <section className="content-page resource-page"><div className="page-heading"><div><span className="eyebrow">DATOS GENERALES</span><h1>Perfil de empresa</h1><p>Los cambios aplican solo a la empresa seleccionada en este token.</p></div></div>
    <div className="profile-card">{error && <Notice notice={{ type: 'error', text: error }} onRetry={retryLoad} retryLabel="Reintentar carga" retryDisabled={loading} />}{loading ? <div className="table-loading"><span className="spinner" /> Cargando perfil…</div> : company && <form className="profile-form" onSubmit={save}>
      <div className="form-row"><Field label="Razón social" required><input value={values.razon_social} onChange={change('razon_social')} required disabled={!canEdit} maxLength="200" /></Field><Field label="Nombre comercial"><input value={values.nombre_comercial} onChange={change('nombre_comercial')} disabled={!canEdit} maxLength="200" /></Field></div>
      <div className="form-row"><Field label="Tipo de documento"><input value={values.tipo_documento} onChange={change('tipo_documento')} disabled={!canEdit} maxLength="2" /></Field><Field label="Número de documento" required><input value={values.numero_documento} onChange={change('numero_documento')} disabled={!canEdit} required maxLength="20" /></Field></div>
      <div className="form-row"><Field label="Correo"><input type="email" value={values.correo} onChange={change('correo')} disabled={!canEdit} /></Field><Field label="Teléfono"><input value={values.telefono} onChange={change('telefono')} disabled={!canEdit} /></Field></div>
      <Field label="Dirección"><input value={values.direccion} onChange={change('direccion')} disabled={!canEdit} /></Field>
      <div className="form-row"><Field label="País"><input value={values.codigo_pais} onChange={change('codigo_pais')} disabled={!canEdit} maxLength="2" /></Field><Field label="Moneda base"><input value={values.codigo_moneda} onChange={change('codigo_moneda')} disabled={!canEdit} maxLength="3" /></Field></div>
      <Field label="Zona horaria"><input value={values.zona_horaria} onChange={change('zona_horaria')} disabled={!canEdit} maxLength="60" /></Field>
      {canEdit ? <div className="form-actions"><button className="primary-button" disabled={saving}>{saving ? 'Guardando…' : 'Guardar cambios'}</button></div> : <p className="permission-footnote">Tu rol tiene acceso de consulta. Para editar, solicita el permiso empresas.editar a un administrador.</p>}
    </form>}</div>
  </section>;
}

function AfectacionesTributariasPanel({ token, canManage, onNotice }) {
  const [rows, setRows] = useState([]);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [loadedToken, setLoadedToken] = useState(null);
  const [failedLoadToken, setFailedLoadToken] = useState(null);
  const [loadAttempt, setLoadAttempt] = useState(0);
  const [newSequence, setNewSequence] = useState(0);
  const catalogLoaded = loadedToken === token;
  const loadingCatalog = !catalogLoaded && failedLoadToken !== token;

  useEffect(() => {
    let live = true;
    apiRequest('/configuracion/afectaciones-tributarias', { token })
      .then((result) => {
        if (!live) return;
        setRows(Object.entries(result?.afectaciones ?? {}).map(([codigo, value]) => ({
          key: `guardado-${codigo}`,
          codigo,
          nombre: value.nombre ?? '',
          porcentaje: String(value.porcentaje ?? '0.0000'),
          activo: Boolean(value.activo),
          nuevo: false,
        })));
        setError('');
        setFailedLoadToken(null);
        setLoadedToken(token);
      })
      .catch((requestError) => {
        if (!live) return;
        setError(requestError.message);
        setFailedLoadToken(token);
      });
    return () => { live = false; };
  }, [token, loadAttempt]);

  function retryLoad() {
    setError('');
    setFailedLoadToken(null);
    setLoadAttempt((current) => current + 1);
  }

  function changeRow(key, field, value) {
    setRows((current) => current.map((row) => row.key === key ? { ...row, [field]: value } : row));
  }

  function addRow() {
    const sequence = newSequence + 1;
    setNewSequence(sequence);
    setRows((current) => [...current, { key: `nuevo-${sequence}`, codigo: '', nombre: '', porcentaje: '0.0000', activo: true, nuevo: true }]);
  }

  async function save(event) {
    event.preventDefault();
    setError('');
    if (!catalogLoaded) {
      setError('Carga el catálogo antes de guardar cambios.');
      return;
    }
    if (!rows.length) {
      setError('Debe existir al menos una afectación tributaria.');
      return;
    }
    const catalog = {};
    for (const row of rows) {
      const codigo = row.codigo.trim();
      const nombre = row.nombre.trim();
      const porcentaje = String(row.porcentaje).trim();
      if (!/^[A-Za-z0-9_-]{1,10}$/.test(codigo)) {
        setError('Cada código debe tener entre 1 y 10 caracteres alfanuméricos, guion o guion bajo.');
        return;
      }
      if (Object.hasOwn(catalog, codigo)) {
        setError(`El código ${codigo} está repetido.`);
        return;
      }
      if (!nombre || nombre.length > 100) {
        setError(`Completa un nombre de hasta 100 caracteres para ${codigo}.`);
        return;
      }
      if (!/^\d{1,3}(?:\.\d{1,4})?$/.test(porcentaje)) {
        setError(`El porcentaje de ${codigo} debe ser decimal, con hasta cuatro decimales.`);
        return;
      }
      const [whole, fraction = ''] = porcentaje.split('.');
      if (Number(whole) > 100 || (Number(whole) === 100 && /[1-9]/.test(fraction))) {
        setError(`El porcentaje de ${codigo} no puede superar 100.`);
        return;
      }
      catalog[codigo] = { nombre, porcentaje, activo: Boolean(row.activo) };
    }

    setSaving(true);
    try {
      const result = await apiRequest('/configuracion/afectaciones-tributarias', { token, method: 'PUT', body: { afectaciones: catalog } });
      setRows(Object.entries(result?.afectaciones ?? {}).map(([codigo, value]) => ({
        key: `guardado-${codigo}`,
        codigo,
        nombre: value.nombre ?? '',
        porcentaje: String(value.porcentaje ?? '0.0000'),
        activo: Boolean(value.activo),
        nuevo: false,
      })));
      onNotice({ type: 'success', text: result?.message || 'Afectaciones tributarias guardadas.' });
    } catch (requestError) { setError(requestError.message); }
    finally { setSaving(false); }
  }

  return <section className="tax-affectations-card">
    <header className="tax-affectations-header"><div><span className="eyebrow">CONFIGURACIÓN DE VENTAS</span><h2>Afectaciones tributarias</h2><p>Catálogo usado para calcular base imponible, impuesto y total en nuevos documentos.</p></div>{canManage && <button type="button" className="secondary-button" onClick={addRow} disabled={!catalogLoaded}>Agregar código</button>}</header>
    <div className="inline-info tax-affectations-note">Desactivar un código lo excluye de nuevos documentos que lo tengan configurado en el producto. Los documentos existentes conservan sus valores fotografiados. Los códigos guardados no se pueden renombrar.</div>
    {error && (catalogLoaded || failedLoadToken === token) && <Notice notice={{ type: 'error', text: catalogLoaded ? error : `No se pudo cargar el catálogo de afectaciones. No puedes editarlo hasta completar la carga. ${error}` }} onRetry={!catalogLoaded ? retryLoad : undefined} retryLabel="Reintentar carga" />}
    {loadingCatalog ? <div className="table-loading" role="status"><span className="spinner" /> Cargando afectaciones…</div> : !catalogLoaded ? <p className="permission-footnote">La edición permanece bloqueada hasta consultar el catálogo completo de la empresa.</p> : <form onSubmit={save}>
      <div className="tax-affectations-table"><div className="tax-affectation-row tax-affectation-head"><span>Código</span><span>Nombre</span><span>Tasa (%)</span><span>Estado</span><span /></div>
        {rows.map((row) => <div className="tax-affectation-row" key={row.key}>
          <input aria-label="Código de afectación" value={row.codigo} onChange={(event) => changeRow(row.key, 'codigo', event.target.value)} maxLength="10" readOnly={!row.nuevo} required />
          <input aria-label={`Nombre de ${row.codigo || 'nueva afectación'}`} value={row.nombre} onChange={(event) => changeRow(row.key, 'nombre', event.target.value)} maxLength="100" disabled={!canManage} required />
          <input aria-label={`Porcentaje de ${row.codigo || 'nueva afectación'}`} inputMode="decimal" value={row.porcentaje} onChange={(event) => changeRow(row.key, 'porcentaje', event.target.value)} disabled={!canManage} required />
          <label className="tax-active-field"><input type="checkbox" checked={row.activo} onChange={(event) => changeRow(row.key, 'activo', event.target.checked)} disabled={!canManage} /><span>{row.activo ? 'Activa' : 'Inactiva'}</span></label>
          {row.nuevo ? <button type="button" className="remove-line" aria-label="Quitar afectación nueva" onClick={() => setRows((current) => current.filter((item) => item.key !== row.key))}>×</button> : <span />}
        </div>)}
        {rows.length === 0 && <p className="empty-tax-affectations">No hay afectaciones configuradas.</p>}
      </div>
      {canManage ? <div className="form-actions"><button className="primary-button" disabled={saving || !catalogLoaded || !rows.length}>{saving ? 'Guardando…' : 'Guardar afectaciones'}</button></div> : <p className="permission-footnote">Tu rol puede consultar este catálogo. Para modificarlo necesita configuracion.gestionar.</p>}
    </form>}
  </section>;
}

function decimalText(value) {
  if (value === null || value === undefined || value === '') return '0';
  return String(value);
}

function formatReturnTimestamp(value, zonaHoraria) {
  if (!value) return 'Fecha no disponible';
  const text = String(value);
  if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return text;
  const parsed = new Date(text);
  if (Number.isNaN(parsed.getTime())) return text;
  return formatearFechaEnZona(parsed, zonaHoraria, { dateStyle: 'medium', timeStyle: 'short' });
}

function reportAmount(value, currency) {
  return `${currency || ''} ${decimalText(value)}`.trim();
}

const DASHBOARD_AGING_BUCKETS = [
  ['no_vencido', 'No vencido'],
  ['1_30_dias', '1–30 días'],
  ['31_60_dias', '31–60 días'],
  ['61_90_dias', '61–90 días'],
  ['mas_90_dias', 'Más de 90 días'],
];

function DashboardAgingRows({ reporte, tipo }) {
  return Object.entries(reporte?.totales_por_moneda ?? {}).map(([moneda, totales]) => {
    const tramos = DASHBOARD_AGING_BUCKETS.map(([clave, etiqueta]) => {
      const valor = String(totales[clave] ?? '0');
      const [entero, decimal = ''] = /^\d+(?:\.\d+)?$/.test(valor) ? valor.split('.') : ['0', ''];
      const unidades = BigInt(entero) * 10_000_000_000n + BigInt(decimal.padEnd(10, '0').slice(0, 10));

      return { clave, etiqueta, valor, unidades };
    });
    const sumaTramos = tramos.reduce((suma, tramo) => suma + tramo.unidades, 0n);
    const descripcionGrafico = tramos.map(({ etiqueta, valor }) => `${etiqueta}: ${reportAmount(valor, moneda)}`).join('; ');

    return <div className="dashboard-aging-currency" key={`${tipo}-${moneda}`}>
      <div className="dashboard-aging-total"><span>{moneda}<small>Corte {reporte.fecha_corte}</small></span><strong>{reportAmount(totales.total, moneda)}</strong></div>
      <div className="dashboard-aging-chart" role="img" aria-label={`Distribución de antigüedad de ${tipo === 'cobrar' ? 'cuentas por cobrar' : 'cuentas por pagar'} en ${moneda}. ${descripcionGrafico}`}>
        {tramos.map((tramo) => {
          const ancho = sumaTramos > 0n ? Number((tramo.unidades * 10_000n) / sumaTramos) / 100 : 0;

          return <span className={`dashboard-aging-segment segment-${tramo.clave}`} key={tramo.clave} style={{ width: `${ancho}%` }} />;
        })}
      </div>
      <div className="dashboard-aging-buckets" aria-label={`Antigüedad de saldos en ${moneda}`}>
        {tramos.map(({ clave, etiqueta, valor }) => <span key={clave}><small>{etiqueta}</small><strong>{reportAmount(valor, moneda)}</strong></span>)}
      </div>
    </div>;
  });
}

function ReportsPage({ token, company, permissions, onNotice }) {
  const hoy = fechaISOEnZona(new Date(), company.zona_horaria);
  const [desde, setDesde] = useState(primerDiaDelMesISO(hoy));
  const [hasta, setHasta] = useState(hoy);
  const [report, setReport] = useState(null);
  const [sales, setSales] = useState(null);
  const [financialSalesDetail, setFinancialSalesDetail] = useState(null);
  const [payablesInvoicesDetail, setPayablesInvoicesDetail] = useState(null);
  const [creditNotesDetail, setCreditNotesDetail] = useState(null);
  const [availableBalancesDetail, setAvailableBalancesDetail] = useState(null);
  const [servicesDetail, setServicesDetail] = useState(null);
  const [purchasesDetail, setPurchasesDetail] = useState(null);
  const [stockDetail, setStockDetail] = useState(null);
  const [purchasePage, setPurchasePage] = useState(1);
  const [servicePage, setServicePage] = useState(1);
  const [stockPage, setStockPage] = useState(1);
  const [stockTransitPage, setStockTransitPage] = useState(1);
  const [financialSalesPage, setFinancialSalesPage] = useState(1);
  const [payablesInvoicesPage, setPayablesInvoicesPage] = useState(1);
  const [creditNotesPage, setCreditNotesPage] = useState(1);
  const [availableBalancesPage, setAvailableBalancesPage] = useState(1);
  const [notaCreditoEnAplicacion, setNotaCreditoEnAplicacion] = useState(null);
  const [operacionSaldoSeleccionada, setOperacionSaldoSeleccionada] = useState(null);
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState({});
  const [exporting, setExporting] = useState(false);
  const requestId = useRef(0);
  const canViewSales = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('ventas.ver'));
  const canViewFinancialSales = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('ventas.documentos_financieros.ver'));
  const canViewPayablesInvoices = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('compras.facturas.ver') && permissions?.includes('cuentas_por_pagar.ver'));
  const canViewCreditNotes = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('ventas.devoluciones.ver') && permissions?.includes('cuentas_por_cobrar.ver'));
  const canViewAvailableBalances = Boolean(permissions?.includes('reportes.ver') && (permissions?.includes('cuentas_por_cobrar.ver') || permissions?.includes('cuentas_por_pagar.ver')));
  const canApplyCreditNotes = Boolean(permissions?.includes('cuentas_por_cobrar.ver') && permissions?.includes('cuentas_por_cobrar.registrar_ajustes'));
  const canApplyCustomerAdvances = Boolean(permissions?.includes('cuentas_por_cobrar.ver') && permissions?.includes('cuentas_por_cobrar.registrar_cobros'));
  const canApplySupplierAdvances = Boolean(permissions?.includes('cuentas_por_pagar.ver') && permissions?.includes('cuentas_por_pagar.registrar_pagos'));
  const canApplyAvailableBalance = canApplyCreditNotes || canApplyCustomerAdvances || canApplySupplierAdvances;
  const canViewPurchases = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('compras.ver'));
  const canViewInventory = Boolean(permissions?.includes('reportes.ver') && permissions?.includes('inventario.ver'));
  const canExportSales = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes('ventas.ver'));
  const canExportFinancialSales = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes('ventas.documentos_financieros.ver'));
  const canExportPayablesInvoices = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes('compras.facturas.ver') && permissions?.includes('cuentas_por_pagar.ver'));
  const canExportCreditNotes = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes('ventas.devoluciones.ver') && permissions?.includes('cuentas_por_cobrar.ver'));
  const canExportAvailableBalances = Boolean(permissions?.includes('reportes.exportar') && (permissions?.includes('cuentas_por_cobrar.ver') || permissions?.includes('cuentas_por_pagar.ver')));
  const canExportPurchases = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes('compras.ver'));
  const canExportInventory = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes('inventario.ver'));
  const canViewFxSource = ['cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'caja.ver', 'bancos.ver'].some((permission) => permissions?.includes(permission));
  const canAccessFxReport = Boolean(canViewFxSource && (permissions?.includes('reportes.ver') || permissions?.includes('reportes.exportar')));
  const hasReportableSection = canViewSales || canViewFinancialSales || canViewPayablesInvoices || canViewCreditNotes || canViewAvailableBalances || canViewPurchases || canViewInventory || canExportSales || canExportFinancialSales || canExportPayablesInvoices || canExportCreditNotes || canExportAvailableBalances || canExportPurchases || canExportInventory || canAccessFxReport;
  const canFilterPeriod = permissions?.includes('reportes.ver') || canExportSales || canExportFinancialSales || canExportPayablesInvoices || canExportCreditNotes || canExportPurchases;
  const exportOnly = !permissions?.includes('reportes.ver') && hasReportableSection;
  const rangoPeriodoValido = rangoFechasDentroDeLimite(desde, hasta);

  const load = useCallback(async () => {
    const currentRequestId = ++requestId.current;
    setLoading(true);
    setErrors({});
    setReport(null);
    setSales(null);
    setFinancialSalesDetail(null);
    setPayablesInvoicesDetail(null);
    setCreditNotesDetail(null);
    setAvailableBalancesDetail(null);
    setNotaCreditoEnAplicacion(null);
    setServicesDetail(null);
    setPurchasesDetail(null);
    setStockDetail(null);
    if (!rangoFechasDentroDeLimite(desde, hasta)) {
      setLoading(false);
      return;
    }
    const period = `desde=${encodeURIComponent(desde)}&hasta=${encodeURIComponent(hasta)}`;
    const queries = [
      ...(permissions?.includes('reportes.ver') ? [['summary', apiRequest(`/reportes/resumen?${period}`, { token })]] : []),
      ...(canViewSales ? [['sales', apiRequest(`/reportes/ventas?${period}`, { token })]] : []),
      ...(canViewFinancialSales ? [['financialSales', apiRequest(`/reportes/documentos-financieros-venta?${period}&pagina=${financialSalesPage}&por_pagina=20`, { token })]] : []),
      ...(canViewPayablesInvoices ? [['payablesInvoices', apiRequest(`/reportes/facturas-proveedor-confirmadas?${period}&pagina=${payablesInvoicesPage}&por_pagina=20`, { token })]] : []),
      ...(canViewCreditNotes ? [['creditNotes', apiRequest(`/reportes/notas-credito-venta?${period}&pagina=${creditNotesPage}&por_pagina=20`, { token })]] : []),
      ...(canViewAvailableBalances ? [['availableBalances', apiRequest(`/reportes/saldos-favor?pagina=${availableBalancesPage}&por_pagina=20`, { token })]] : []),
      ...(canViewSales ? [['services', apiRequest(`/reportes/servicios?${period}&pagina=${servicePage}&por_pagina=20`, { token })]] : []),
      ...(canViewPurchases ? [['purchases', apiRequest(`/reportes/compras?${period}&pagina=${purchasePage}&por_pagina=20`, { token })]] : []),
      ...(canViewInventory ? [['inventory', apiRequest(`/reportes/inventario?pagina=${stockPage}&pagina_transito=${stockTransitPage}&por_pagina=20`, { token })]] : []),
    ];
    if (!queries.length) {
      setLoading(false);
      return;
    }
    const results = await Promise.allSettled(queries.map(([, request]) => request));
    if (currentRequestId !== requestId.current) return;

    const loaded = {};
    const failed = {};
    results.forEach((result, index) => {
      const [key] = queries[index];
      if (result.status === 'fulfilled') loaded[key] = result.value?.reporte ?? null;
      else failed[key] = result.reason?.message || 'No se pudo consultar esta secci\u00f3n.';
    });

    setReport(loaded.summary ?? null);
    setSales(loaded.sales ?? null);
    setFinancialSalesDetail(loaded.financialSales ?? null);
    setPayablesInvoicesDetail(loaded.payablesInvoices ?? null);
    setCreditNotesDetail(loaded.creditNotes ?? null);
    setAvailableBalancesDetail(loaded.availableBalances ?? null);
    setServicesDetail(loaded.services ?? null);
    setPurchasesDetail(loaded.purchases ?? null);
    setStockDetail(loaded.inventory ?? null);
    setErrors(failed);
    setLoading(false);
  }, [availableBalancesPage, canViewAvailableBalances, canViewCreditNotes, canViewFinancialSales, canViewInventory, canViewPayablesInvoices, canViewPurchases, canViewSales, creditNotesPage, desde, hasta, financialSalesPage, payablesInvoicesPage, permissions, purchasePage, servicePage, stockPage, stockTransitPage, token]);

  useEffect(() => {
    // load() starts asynchronous API requests; state changes occur after the responses.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  async function exportCsv(tipo) {
    if (!['inventario', 'saldos-favor'].includes(tipo) && !rangoFechasDentroDeLimite(desde, hasta)) return;

    setExporting(true);
    try {
      const segmento = tipo === 'saldos-favor' ? 'saldos-favor' : tipo === 'compras' ? 'compras' : tipo === 'servicios' ? 'servicios' : tipo === 'inventario' ? 'inventario' : tipo === 'documentos-financieros-venta' ? 'documentos-financieros-venta' : tipo === 'facturas-proveedor-confirmadas' ? 'facturas-proveedor-confirmadas' : tipo === 'notas-credito-venta' ? 'notas-credito-venta' : 'ventas';
      const prefijo = tipo === 'saldos-favor' ? 'saldos-a-favor-actuales' : tipo === 'compras' ? 'recepciones-compra' : tipo === 'servicios' ? 'servicios-atendidos' : tipo === 'inventario' ? 'existencias-actuales' : tipo === 'documentos-financieros-venta' ? 'documentos-venta-confirmados' : tipo === 'facturas-proveedor-confirmadas' ? 'facturas-proveedor-confirmadas' : tipo === 'notas-credito-venta' ? 'notas-credito-venta' : 'ventas-despachadas';
      const periodo = ['inventario', 'saldos-favor'].includes(tipo) ? '' : `?desde=${encodeURIComponent(desde)}&hasta=${encodeURIComponent(hasta)}`;
      const blob = await apiBlob(`/reportes/${segmento}/exportar${periodo}`, { token });
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = ['inventario', 'saldos-favor'].includes(tipo) ? `${prefijo}.csv` : `${prefijo}_${desde}_${hasta}.csv`;
      anchor.click();
      URL.revokeObjectURL(url);
      onNotice({ type: 'success', text: 'Reporte CSV descargado.' });
    } catch (exportError) {
      if (exportError.status !== 401) onNotice({ type: 'error', text: exportError.message });
    }
    finally { setExporting(false); }
  }

  const currencyBase = report?.moneda_base || company.codigo_moneda || null;
  const importeBase = (value) => currencyBase ? reportAmount(value, currencyBase) : '—';
  const ventas = report?.ventas_despachadas;
  const documentosFinancieros = financialSalesDetail?.detalle;
  const facturasProveedor = payablesInvoicesDetail?.detalle;
  const notasCredito = creditNotesDetail?.detalle;
  const saldosFavor = availableBalancesDetail?.detalle;
  const compras = report?.compras_recibidas;
  const detalleCompras = purchasesDetail?.detalle;
  const existencias = stockDetail?.existencias;
  const mercaderiaTransito = stockDetail?.transito;
  const stock = report?.inventario_actual;
  return <section className="content-page reports-page">
    <div className="page-heading"><div><span className="eyebrow">CONSULTA GERENCIAL</span><h1>Reportes</h1><p>Consultas operativas de despachos y recepciones, documentos comerciales confirmados y obligaciones reconocidas.</p></div><div className="report-actions">{(report || sales || financialSalesDetail || payablesInvoicesDetail || creditNotesDetail || availableBalancesDetail || servicesDetail || purchasesDetail || stockDetail) && <button className="secondary-button" onClick={() => window.print()}>Imprimir reporte</button>}{canExportSales && <button className="secondary-button" onClick={() => exportCsv('ventas')} disabled={exporting || loading || !rangoPeriodoValido}>{exporting ? 'Generando…' : 'Descargar ventas CSV'}</button>}{canExportFinancialSales && <button className="secondary-button" onClick={() => exportCsv('documentos-financieros-venta')} disabled={exporting || loading || !rangoPeriodoValido}>{exporting ? 'Generando…' : 'Descargar documentos confirmados CSV'}</button>}{canExportPayablesInvoices && <button className="secondary-button" onClick={() => exportCsv('facturas-proveedor-confirmadas')} disabled={exporting || loading || !rangoPeriodoValido}>{exporting ? 'Generando…' : 'Descargar facturas confirmadas CSV'}</button>}{canExportCreditNotes && <button className="secondary-button" onClick={() => exportCsv('notas-credito-venta')} disabled={exporting || loading || !rangoPeriodoValido}>{exporting ? 'Generando…' : 'Descargar notas de crédito CSV'}</button>}{canExportAvailableBalances && <button className="secondary-button" onClick={() => exportCsv('saldos-favor')} disabled={exporting || loading}>{exporting ? 'Generando…' : 'Descargar saldos a favor CSV'}</button>}{canExportSales && <button className="secondary-button" onClick={() => exportCsv('servicios')} disabled={exporting || loading || !rangoPeriodoValido}>{exporting ? 'Generando…' : 'Descargar servicios CSV'}</button>}{canExportPurchases && <button className="secondary-button" onClick={() => exportCsv('compras')} disabled={exporting || loading || !rangoPeriodoValido}>{exporting ? 'Generando…' : 'Descargar compras CSV'}</button>}{canExportInventory && <button className="secondary-button" onClick={() => exportCsv('inventario')} disabled={exporting || loading}>{exporting ? 'Generando…' : 'Descargar inventario CSV'}</button>}</div></div>
    {canFilterPeriod && <div className="report-filters"><span className="eyebrow">PERÍODO DE OPERACIÓN</span><Field label="Desde"><input type="date" value={desde} max={hasta} onChange={(event) => { setDesde(event.target.value); setFinancialSalesPage(1); setPayablesInvoicesPage(1); setCreditNotesPage(1); setServicePage(1); setPurchasePage(1); }} /></Field><Field label="Hasta"><input type="date" value={hasta} min={desde} onChange={(event) => { setHasta(event.target.value); setFinancialSalesPage(1); setPayablesInvoicesPage(1); setCreditNotesPage(1); setServicePage(1); setPurchasePage(1); }} /></Field>{!rangoPeriodoValido && <p className="form-hint" role="alert">El período no puede superar 366 días calendario. Ajusta las fechas antes de consultar o exportar.</p>}{permissions?.includes('reportes.ver') && <button className="primary-button" onClick={load} disabled={loading || !rangoPeriodoValido}>{loading ? 'Consultando…' : 'Actualizar reporte'}</button>}</div>}
    {Object.keys(errors).length > 0 && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><div><p>No se pudieron consultar todas las secciones. Se muestran los datos disponibles.</p><ul>{Object.entries(errors).map(([key, message]) => <li key={key}>{key === 'summary' ? 'Resumen general' : key === 'sales' ? 'Detalle de ventas' : key === 'financialSales' ? 'Documentos financieros confirmados' : key === 'payablesInvoices' ? 'Facturas de proveedor confirmadas' : key === 'creditNotes' ? 'Notas de crédito comerciales' : key === 'availableBalances' ? 'Anticipos y saldos a favor' : key === 'services' ? 'Servicios atendidos' : key === 'purchases' ? 'Detalle de compras' : 'Inventario actual'}: {message}</li>)}</ul></div><button type="button" className="text-button" onClick={load} disabled={loading}>{loading ? 'Consultando...' : 'Reintentar'}</button></div>}
    {exportOnly && <div className="empty-state"><strong>Permiso de solo exportación</strong><p>Tu rol puede descargar los CSV autorizados, pero no consultar ni ver las filas de estos reportes.</p></div>}
    {loading && !report && !sales && !financialSalesDetail && !payablesInvoicesDetail && !creditNotesDetail && !availableBalancesDetail && !servicesDetail && !purchasesDetail && !stockDetail ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando datos...</div> : !hasReportableSection ? <div className="empty-state"><strong>Sin m&#243;dulos autorizados para reportes</strong><p>Tu rol requiere permisos de lectura de operaciones, documentos o cartera para consultar esta secci&#243;n.</p></div> : (report || sales || financialSalesDetail || payablesInvoicesDetail || creditNotesDetail || availableBalancesDetail || servicesDetail || purchasesDetail || stockDetail || Object.keys(errors).length > 0) && <>
      {report && <>
      <div className="report-summary-grid">
        {canViewSales && <article className="report-metric"><span>Ventas despachadas</span><strong>{ventas?.cantidad_despachos ?? 0}</strong><small>{ventas?.cantidad_unidades ?? '0'} unidades · {importeBase(ventas?.ingresos_moneda_base)}</small></article>}
        {canViewSales && canViewInventory && <article className="report-metric"><span>Utilidad bruta estimada</span><strong>{importeBase(ventas?.utilidad_bruta_estimada_moneda_base)}</strong><small>Ingresos menos costo promedio de salida</small></article>}
        {canViewPurchases && <article className="report-metric"><span>Compras recibidas</span><strong>{compras?.cantidad_recepciones ?? 0}</strong><small>Recepciones completas o parciales del período</small></article>}
        {canViewInventory && <article className="report-metric"><span>Inventario actual</span><strong>{importeBase(stock?.valoracion_moneda_base)}</strong><small>{stock?.productos_con_stock ?? 0} productos · {stock?.cantidad_unidades ?? '0'} unidades</small></article>}
      </div>
      </>}
      {canViewSales && errors.sales && <article className="report-panel report-wide"><header><div><span className="eyebrow">VENTAS DESPACHADAS</span><h2>Detalle de ventas no disponible</h2></div></header><p role="status" aria-live="polite">{errors.sales}</p></article>}
      {canViewPurchases && errors.purchases && <article className="report-panel report-wide"><header><div><span className="eyebrow">COMPRAS RECIBIDAS</span><h2>Detalle de compras no disponible</h2></div></header><p role="status" aria-live="polite">{errors.purchases}</p></article>}
      <div className="report-panels">
        {canViewPayablesInvoices && errors.payablesInvoices && <article className="report-panel report-wide"><header><div><span className="eyebrow">CUENTAS POR PAGAR</span><h2>Facturas confirmadas no disponibles</h2></div></header><p role="status" aria-live="polite">{errors.payablesInvoices}</p></article>}
        {canViewPayablesInvoices && !errors.payablesInvoices && <article className="report-panel report-wide"><header><div><span className="eyebrow">CUENTAS POR PAGAR ORIGINADAS</span><h2>Facturas de proveedor confirmadas</h2></div><span className="report-chip">{payablesInvoicesDetail?.cantidad_facturas ?? 0} facturas reconocidas · {desde} — {hasta}</span></header>
          {(facturasProveedor?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Facturas confirmadas y cuentas por pagar por empresa</caption><thead><tr><th>Reconocida</th><th>Fecha documento</th><th>Comprobante</th><th>Proveedor</th><th>Orden</th><th>Condición</th><th>Moneda</th><th>Tipo cambio</th><th>Total</th><th>Equivalente base</th></tr></thead><tbody>{facturasProveedor.datos.map((item) => <tr key={`${item.documento_tipo}-${item.documento_serie}-${item.documento_numero}`}><td>{item.fecha_reconocimiento}</td><td>{item.fecha_documento}</td><td>{item.documento_tipo}-{item.documento_serie}-{item.documento_numero}</td><td>{item.proveedor}</td><td>{item.orden_compra_numero}</td><td>{item.condicion_pago}</td><td>{item.moneda}</td><td>{item.tipo_cambio}</td><td><strong>{reportAmount(item.importe_total, item.moneda)}</strong></td><td>{importeBase(item.importe_total_moneda_base)}</td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setPayablesInvoicesPage((pagina) => Math.max(1, pagina - 1))} disabled={payablesInvoicesPage <= 1 || loading}>Anterior</button><span>Página {facturasProveedor.pagina} · {facturasProveedor.total} facturas</span><button className="secondary-button" onClick={() => setPayablesInvoicesPage((pagina) => pagina + 1)} disabled={loading || payablesInvoicesPage * facturasProveedor.por_pagina >= facturasProveedor.total}>Siguiente</button></div>
            <p className="installments-help">El período se basa en la fecha de reconocimiento de la cuenta por pagar. Las órdenes y recepciones no se cuentan como deuda.</p>
          </> : <EmptyReport text="No hay facturas confirmadas en este período." />}
          {(payablesInvoicesDetail?.por_moneda ?? []).length > 0 && <div className="report-table-scroll"><table><caption className="sr-only">Cuentas por pagar originadas por moneda</caption><thead><tr><th>Moneda</th><th>Facturas</th><th>Total reconocido</th><th>Equivalente base</th></tr></thead><tbody>{payablesInvoicesDetail.por_moneda.map((item) => <tr key={item.moneda}><td>{item.moneda}</td><td>{item.cantidad_facturas}</td><td>{reportAmount(item.importe_total, item.moneda)}</td><td>{importeBase(item.importe_total_moneda_base)}</td></tr>)}</tbody></table></div>}
        </article>}
        {canViewAvailableBalances && errors.availableBalances && <article className="report-panel report-wide"><header><div><span className="eyebrow">CARTERA Y TESORERÍA</span><h2>Saldos a favor no disponibles</h2></div></header><p role="status" aria-live="polite">{errors.availableBalances}</p></article>}
        {canViewAvailableBalances && !errors.availableBalances && <article className="report-panel report-wide"><header><div><span className="eyebrow">CARTERA Y TESORERÍA · CORTE ACTUAL</span><h2>Anticipos y saldos a favor</h2></div><span className="report-chip">{availableBalancesDetail?.cantidad_operaciones ?? 0} saldos disponibles</span></header>
          {(saldosFavor?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Anticipos y saldos a favor disponibles en la empresa activa al momento de consulta</caption><thead><tr><th>Fecha</th><th>Origen</th><th>Referencia</th><th>Cliente o proveedor</th><th>Moneda</th><th>Importe original</th><th>Aplicado</th><th>Disponible</th>{canApplyAvailableBalance && <th className="report-screen-only">Acciones</th>}</tr></thead><tbody>{saldosFavor.datos.map((item) => {
              const origen = item.tipo_saldo === 'anticipo_cliente' ? 'Anticipo de cliente' : item.tipo_saldo === 'anticipo_proveedor' ? 'Anticipo a proveedor' : 'Nota de crédito comercial';
              const referencia = item.numero_documento || `${item.tipo_saldo === 'anticipo_cliente' ? 'Cobro' : item.tipo_saldo === 'anticipo_proveedor' ? 'Pago' : 'Nota de crédito'} #${item.referencia_id}`;
              const esNotaCredito = item.tipo_saldo === 'nota_credito_venta';
              const esAnticipoCliente = item.tipo_saldo === 'anticipo_cliente';
              const esAnticipoProveedor = item.tipo_saldo === 'anticipo_proveedor';
              const claveNota = `${item.tipo_saldo}-${item.referencia_id}`;
              const nota = {
                id: item.referencia_id,
                numero: item.numero_documento || `NCV-${item.referencia_id}`,
                tercero_id: item.tercero_id,
                cliente: { razon_social: item.tercero },
                moneda: item.moneda,
                importe_total: item.importe_original,
                importe_aplicado: item.importe_aplicado,
                saldo_favor_disponible: item.saldo_disponible,
              };

              return <Fragment key={claveNota}>
                <tr><td>{item.fecha}</td><td>{origen}</td><td>{referencia}</td><td>{item.tercero}</td><td>{item.moneda}</td><td>{reportAmount(item.importe_original, item.moneda)}</td><td>{reportAmount(item.importe_aplicado, item.moneda)}</td><td><strong>{reportAmount(item.saldo_disponible, item.moneda)}</strong></td>{canApplyAvailableBalance && <td className="report-screen-only">{esNotaCredito && canApplyCreditNotes && <button type="button" className="action-link" aria-label={`Aplicar saldo de nota de crédito ${referencia}`} aria-expanded={notaCreditoEnAplicacion === claveNota} onClick={() => setNotaCreditoEnAplicacion((actual) => actual === claveNota ? null : claveNota)}>{notaCreditoEnAplicacion === claveNota ? 'Cerrar' : 'Aplicar a cuenta'}</button>}{esAnticipoCliente && canApplyCustomerAdvances && <button type="button" className="action-link" aria-label={`Ver y aplicar anticipo de cliente ${referencia}`} onClick={() => setOperacionSaldoSeleccionada({ tipo: 'cobro', id: item.referencia_id })}>Ver y aplicar</button>}{esAnticipoProveedor && canApplySupplierAdvances && <button type="button" className="action-link" aria-label={`Ver y aplicar anticipo de proveedor ${referencia}`} onClick={() => setOperacionSaldoSeleccionada({ tipo: 'pago', id: item.referencia_id })}>Ver y aplicar</button>}</td>}</tr>
                {canApplyCreditNotes && esNotaCredito && notaCreditoEnAplicacion === claveNota && <tr className="report-screen-only"><td colSpan={canApplyAvailableBalance ? 9 : 8}><Suspense fallback={<div className="table-loading" role="status" aria-live="polite">Cargando formulario de aplicación…</div>}><AplicarSaldoNotaCredito token={token} nota={nota} onApplied={() => { setNotaCreditoEnAplicacion(null); load(); onNotice({ type: 'success', text: 'El saldo de la nota de crédito se aplicó a la cuenta.' }); }} /></Suspense></td></tr>}
              </Fragment>;
            })}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setAvailableBalancesPage((pagina) => Math.max(1, pagina - 1))} disabled={availableBalancesPage <= 1 || loading}>Anterior</button><span>Página {saldosFavor.pagina} · {saldosFavor.total} saldos</span><button className="secondary-button" onClick={() => setAvailableBalancesPage((pagina) => pagina + 1)} disabled={loading || availableBalancesPage * saldosFavor.por_pagina >= saldosFavor.total}>Siguiente</button></div>
          </> : <EmptyReport text="No hay anticipos ni saldos a favor disponibles." />}
          {(availableBalancesDetail?.por_tipo_y_moneda ?? []).length > 0 && <div className="report-table-scroll"><table><caption className="sr-only">Totales disponibles por origen y moneda original</caption><thead><tr><th>Origen</th><th>Moneda</th><th>Operaciones</th><th>Importe original</th><th>Aplicado</th><th>Disponible</th></tr></thead><tbody>{availableBalancesDetail.por_tipo_y_moneda.map((item) => <tr key={`${item.tipo_saldo}-${item.moneda}`}><td>{item.tipo_saldo === 'anticipo_cliente' ? 'Anticipos de clientes' : item.tipo_saldo === 'anticipo_proveedor' ? 'Anticipos a proveedores' : 'Notas de crédito comerciales'}</td><td>{item.moneda}</td><td>{item.cantidad_operaciones}</td><td>{reportAmount(item.importe_original, item.moneda)}</td><td>{reportAmount(item.importe_aplicado, item.moneda)}</td><td><strong>{reportAmount(item.saldo_disponible, item.moneda)}</strong></td></tr>)}</tbody></table></div>}
          <p className="installments-help">Corte actual, no histórico. PEN y USD se presentan por separado, sin conversión ni suma entre monedas. Los anticipos son cobros o pagos todavía no aplicados; las notas de crédito son comerciales no fiscales y no representan reembolsos ni saldos bancarios.</p>
        </article>}
        {canViewCreditNotes && errors.creditNotes && <article className="report-panel report-wide"><header><div><span className="eyebrow">DEVOLUCIONES DE VENTA</span><h2>Notas de crédito no disponibles</h2></div></header><p role="status" aria-live="polite">{errors.creditNotes}</p></article>}
        {canViewCreditNotes && !errors.creditNotes && <article className="report-panel report-wide"><header><div><span className="eyebrow">DEVOLUCIONES DE VENTA</span><h2>Notas de crédito comerciales</h2></div><span className="report-chip">{creditNotesDetail?.cantidad_notas ?? 0} notas · {desde} — {hasta}</span></header>
          {(notasCredito?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Notas de crédito comerciales no fiscales de la empresa activa</caption><thead><tr><th>Fecha</th><th>Nota</th><th>Cliente</th><th>Naturaleza</th><th>Moneda</th><th>Importe</th><th>Estado actual</th><th>Fecha reversión</th></tr></thead><tbody>{notasCredito.datos.map((item) => <tr key={item.numero}><td>{item.fecha}</td><td>{item.numero}</td><td>{item.cliente}</td><td>{item.naturaleza === 'comercial_no_fiscal' ? 'Comercial no fiscal' : item.naturaleza}</td><td>{item.moneda}</td><td><strong>{reportAmount(item.importe_total, item.moneda)}</strong></td><td>{item.estado === 'revertida' ? 'Revertida' : 'Vigente'}</td><td>{item.fecha_reversion || '—'}</td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setCreditNotesPage((pagina) => Math.max(1, pagina - 1))} disabled={creditNotesPage <= 1 || loading}>Anterior</button><span>Página {notasCredito.pagina} · {notasCredito.total} notas</span><button className="secondary-button" onClick={() => setCreditNotesPage((pagina) => pagina + 1)} disabled={loading || creditNotesPage * notasCredito.por_pagina >= notasCredito.total}>Siguiente</button></div>
          </> : <EmptyReport text="No hay notas de crédito comerciales en este período." />}
          {(creditNotesDetail?.por_moneda ?? []).length > 0 && <div className="report-table-scroll"><table><caption className="sr-only">Importes emitidos y revertidos de notas de crédito por moneda</caption><thead><tr><th>Moneda</th><th>Emitidas</th><th>Importe emitido</th><th>Vigentes</th><th>Importe emitido vigente</th><th>Revertidas</th><th>Importe emitido revertido</th></tr></thead><tbody>{creditNotesDetail.por_moneda.map((item) => <tr key={item.moneda}><td>{item.moneda}</td><td>{item.cantidad_notas}</td><td>{reportAmount(item.importe_emitido, item.moneda)}</td><td>{item.cantidad_vigentes}</td><td>{reportAmount(item.importe_emitido_vigente, item.moneda)}</td><td>{item.cantidad_revertidas}</td><td>{reportAmount(item.importe_emitido_revertido, item.moneda)}</td></tr>)}</tbody></table></div>}
          <p className="installments-help">Importes de notas comerciales no fiscales. Los totales se agrupan por moneda y el estado corresponde al momento de consulta; no representan ventas netas ni resultado contable.</p>
        </article>}
        {canViewFinancialSales && errors.financialSales && <article className="report-panel report-wide"><header><div><span className="eyebrow">DOCUMENTOS COMERCIALES</span><h2>Documentos confirmados no disponibles</h2></div></header><p role="status" aria-live="polite">{errors.financialSales}</p></article>}
        {canViewFinancialSales && !errors.financialSales && <article className="report-panel report-wide"><header><div><span className="eyebrow">DOCUMENTOS COMERCIALES</span><h2>Documentos confirmados</h2></div><span className="report-chip">{financialSalesDetail?.cantidad_documentos ?? 0} documentos · {desde} — {hasta}</span></header>
          {(documentosFinancieros?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Documentos financieros comerciales confirmados por empresa</caption><thead><tr><th>Fecha</th><th>Documento</th><th>Cliente</th><th>Condición</th><th>Moneda</th><th>Subtotal</th><th>Descuento</th><th>Base imponible</th><th>Impuesto</th><th>Total</th></tr></thead><tbody>{documentosFinancieros.datos.map((item) => <tr key={item.numero}><td>{item.fecha}</td><td>{item.numero}</td><td>{item.cliente}</td><td>{item.condicion_pago}</td><td>{item.moneda}</td><td>{reportAmount(item.subtotal, item.moneda)}</td><td>{reportAmount(item.total_descuento, item.moneda)}</td><td>{reportAmount(item.base_imponible, item.moneda)}</td><td>{reportAmount(item.total_impuesto, item.moneda)}</td><td><strong>{reportAmount(item.total, item.moneda)}</strong></td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setFinancialSalesPage((pagina) => Math.max(1, pagina - 1))} disabled={financialSalesPage <= 1 || loading}>Anterior</button><span>Página {documentosFinancieros.pagina} · {documentosFinancieros.total} documentos</span><button className="secondary-button" onClick={() => setFinancialSalesPage((pagina) => pagina + 1)} disabled={loading || financialSalesPage * documentosFinancieros.por_pagina >= documentosFinancieros.total}>Siguiente</button></div>
            <p className="installments-help">Importes de documentos comerciales no fiscales confirmados; cada documento origina una sola cuenta por cobrar. No equivale a emisión fiscal.</p>
          </> : <EmptyReport text="No hay documentos financieros confirmados en este período." />}
          {(financialSalesDetail?.por_moneda ?? []).length > 0 && <div className="report-table-scroll"><table><caption className="sr-only">Totales de documentos confirmados por moneda</caption><thead><tr><th>Moneda</th><th>Documentos</th><th>Subtotal</th><th>Descuentos</th><th>Base imponible</th><th>Impuestos</th><th>Total</th></tr></thead><tbody>{financialSalesDetail.por_moneda.map((item) => <tr key={item.moneda}><td>{item.moneda}</td><td>{item.cantidad_documentos}</td><td>{reportAmount(item.subtotal, item.moneda)}</td><td>{reportAmount(item.total_descuento, item.moneda)}</td><td>{reportAmount(item.base_imponible, item.moneda)}</td><td>{reportAmount(item.total_impuesto, item.moneda)}</td><td><strong>{reportAmount(item.total, item.moneda)}</strong></td></tr>)}</tbody></table></div>}
        </article>}
        {canViewSales && errors.services && <article className="report-panel report-wide"><header><div><span className="eyebrow">SERVICIOS ATENDIDOS</span><h2>Detalle de servicios no disponible</h2></div></header><p role="status" aria-live="polite">{errors.services}</p></article>}
        {canViewInventory && errors.inventory && <article className="report-panel report-wide"><header><div><span className="eyebrow">INVENTARIO ACTUAL</span><h2>Detalle de existencias no disponible</h2></div></header><p role="status" aria-live="polite">{errors.inventory}</p></article>}
        {canViewInventory && !errors.inventory && <article className="report-panel report-wide"><header><div><span className="eyebrow">INVENTARIO ACTUAL</span><h2>Existencias valorizadas por almacén</h2></div><span className="report-chip">{existencias?.total ?? 0} posiciones</span></header>
          {(existencias?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Existencias actuales por almacén y producto</caption><thead><tr><th>Almacén</th><th>Código</th><th>Producto</th><th>Cantidad</th><th>Costo promedio</th><th>Valorización</th></tr></thead><tbody>{existencias.datos.map((item) => <tr key={`${item.almacen_id}-${item.producto_id}`}><td>{item.almacen}</td><td>{item.codigo}</td><td>{item.producto}</td><td>{item.cantidad}</td><td>{importeBase(item.costo_promedio)}</td><td>{importeBase(item.valoracion)}</td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setStockPage((pagina) => Math.max(1, pagina - 1))} disabled={stockPage <= 1 || loading}>Anterior</button><span>Página {existencias.pagina} · {existencias.total} posiciones</span><button className="secondary-button" onClick={() => setStockPage((pagina) => pagina + 1)} disabled={loading || stockPage * existencias.por_pagina >= existencias.total}>Siguiente</button></div>
            <p className="installments-help">Valorización a costo promedio actual; consulta operativa por almacén, no reporte contable.</p>
          </> : <EmptyReport text="No hay posiciones de inventario registradas." />}
        </article>}
        {canViewInventory && !errors.inventory && mercaderiaTransito && <article className="report-panel report-wide"><header><div><span className="eyebrow">INVENTARIO EN MOVIMIENTO</span><h2>Mercadería en tránsito</h2></div><span className="report-chip">{mercaderiaTransito.total} traslados pendientes</span></header>
          <p className="installments-help">Estas cantidades salieron del almacén de origen y todavía no forman parte de las existencias físicas del destino. Valorización al costo unitario registrado al enviar.</p>
          {(mercaderiaTransito.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Mercadería enviada y pendiente de recepción, separada de las existencias físicas</caption><thead><tr><th>Referencia</th><th>Origen</th><th>Destino</th><th>Código</th><th>Producto</th><th>Pendiente</th><th>Costo de origen</th><th>Valorización</th></tr></thead><tbody>{mercaderiaTransito.datos.map((item) => <tr key={item.traslado_id}><td>{item.referencia || `Traslado #${item.traslado_id}`}</td><td>{item.almacen_origen}</td><td>{item.almacen_destino}</td><td>{item.codigo}</td><td>{item.producto}</td><td>{item.cantidad_pendiente} {item.simbolo}</td><td>{importeBase(item.costo_unitario)}</td><td><strong>{importeBase(item.valoracion_moneda_base)}</strong></td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setStockTransitPage((pagina) => Math.max(1, pagina - 1))} disabled={stockTransitPage <= 1 || loading}>Anterior</button><span>Página {mercaderiaTransito.pagina} · {mercaderiaTransito.total} traslados</span><button className="secondary-button" onClick={() => setStockTransitPage((pagina) => pagina + 1)} disabled={loading || stockTransitPage * mercaderiaTransito.por_pagina >= mercaderiaTransito.total}>Siguiente</button></div>
          </> : <EmptyReport text="No hay traslados pendientes de recepción." />}
          <p className="report-caveat">La recepción incorpora la cantidad al almacén destino. Esta vista no modifica el costo promedio ni sustituye el kardex.</p>
        </article>}
        {canViewSales && !errors.services && <article className="report-panel report-wide"><header><div><span className="eyebrow">SERVICIOS ATENDIDOS</span><h2>Detalle de cumplimiento</h2></div><span className="report-chip">{servicesDetail?.resumen?.cantidad_entregas ?? 0} entregas</span></header>
          {(servicesDetail?.detalle?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table><caption className="sr-only">Servicios atendidos por entrega y unidad</caption><thead><tr><th>Fecha</th><th>Entrega</th><th>Pedido</th><th>Codigo</th><th>Servicio</th><th>Cantidad atendida</th></tr></thead><tbody>{servicesDetail.detalle.datos.map((item) => <tr key={`${item.entrega_id}-${item.servicio_id}`}><td>{item.fecha}</td><td>{item.numero_entrega}</td><td>{item.pedido_numero}</td><td>{item.codigo_servicio}</td><td>{item.servicio}</td><td>{item.cantidad} {item.simbolo_unidad || ''}</td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setServicePage((pagina) => Math.max(1, pagina - 1))} disabled={servicePage <= 1 || loading}>Anterior</button><span>Pagina {servicesDetail.detalle.pagina} · {servicesDetail.detalle.total} lineas</span><button className="secondary-button" onClick={() => setServicePage((pagina) => pagina + 1)} disabled={loading || servicePage * servicesDetail.detalle.por_pagina >= servicesDetail.detalle.total}>Siguiente</button></div>
            <p className="installments-help">El cumplimiento del servicio no genera deuda; la cuenta por cobrar nace al confirmar el documento financiero.</p>
          </> : <EmptyReport text="No hay servicios atendidos en este periodo." />}
        </article>}
        {canViewSales && !errors.sales && <article className="report-panel"><header><div><span className="eyebrow">VENTAS DESPACHADAS</span><h2>Detalle por moneda</h2></div><span className="report-chip">{desde} — {hasta}</span></header>
          {(sales?.por_moneda ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Ventas despachadas por moneda</caption><thead><tr><th>Moneda</th><th>Importe</th><th>En moneda base</th>{canViewInventory && <><th>Costo base</th><th>Utilidad estimada base</th></>}</tr></thead><tbody>{sales.por_moneda.map((item) => <tr key={item.moneda}><td><span className="currency-tag">{item.moneda}</span></td><td>{reportAmount(item.importe, item.moneda)}</td><td>{importeBase(item.importe_moneda_base)}</td>{canViewInventory && <><td>{importeBase(item.costo_moneda_base)}</td><td><strong>{importeBase(item.utilidad_bruta_estimada_moneda_base)}</strong></td></>}</tr>)}</tbody></table></div> : <EmptyReport text="No hay despachos en este período." />}
        </article>}
        {canViewPurchases && !errors.purchases && <article className="report-panel"><header><div><span className="eyebrow">COMPRAS RECIBIDAS</span><h2>Costos por moneda</h2></div></header>
          {(purchasesDetail?.por_moneda ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Recepciones de compra por moneda</caption><thead><tr><th>Moneda</th><th>Importe recibido</th></tr></thead><tbody>{purchasesDetail.por_moneda.map((item) => <tr key={item.moneda}><td><span className="currency-tag">{item.moneda}</span></td><td>{reportAmount(item.importe_recibido, item.moneda)}</td></tr>)}</tbody></table></div> : <EmptyReport text="No hay recepciones en este período." />}
        </article>}
        {canViewPurchases && !errors.purchases && <article className="report-panel report-wide"><header><div><span className="eyebrow">COMPRAS RECIBIDAS</span><h2>Detalle de recepciones</h2></div><span className="report-chip">{detalleCompras?.total ?? 0} líneas</span></header>
          {(detalleCompras?.datos ?? []).length ? <>
            <div className="report-table-scroll"><table className="report-purchases-table"><caption className="sr-only">Recepciones de compra por producto y costo</caption><thead><tr><th>Fecha</th><th>Recepción</th><th>Orden</th><th>Proveedor</th><th>Almacén</th><th>Producto</th><th>Cantidad</th><th>Moneda</th><th>Costo unitario</th><th>Costo total</th></tr></thead><tbody>{detalleCompras.datos.map((item) => <tr key={`${item.recepcion_id}-${item.codigo_producto}`}><td>{item.fecha}</td><td>{item.numero_recepcion}</td><td>{item.numero_orden}</td><td>{item.proveedor}</td><td>{item.almacen}</td><td>{item.codigo_producto} · {item.producto}</td><td>{item.cantidad} {item.unidad}</td><td>{item.moneda}</td><td>{reportAmount(item.costo_unitario, item.moneda)}</td><td>{reportAmount(item.costo_total, item.moneda)}</td></tr>)}</tbody></table></div>
            <div className="table-pagination quote-pagination"><button className="secondary-button" onClick={() => setPurchasePage((pagina) => Math.max(1, pagina - 1))} disabled={purchasePage <= 1 || loading}>Anterior</button><span>Página {detalleCompras.pagina} · {detalleCompras.total} líneas</span><button className="secondary-button" onClick={() => setPurchasePage((pagina) => pagina + 1)} disabled={loading || purchasePage * detalleCompras.por_pagina >= detalleCompras.total}>Siguiente</button></div>
          </> : <EmptyReport text="No hay recepciones en este período." />}
        </article>}
        {canViewSales && !errors.sales && <article className="report-panel report-wide"><header><div><span className="eyebrow">MOVIMIENTO COMERCIAL</span><h2>Ventas por día y moneda</h2></div></header>
          {(sales?.por_dia ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Ventas despachadas por día y moneda</caption><thead><tr><th>Fecha</th><th>Moneda</th><th>Importe</th><th>Equivalente base</th></tr></thead><tbody>{sales.por_dia.map((item, index) => <tr key={`${item.fecha}-${item.moneda}-${index}`}><td>{item.fecha}</td><td><span className="currency-tag">{item.moneda}</span></td><td>{reportAmount(item.importe, item.moneda)}</td><td>{importeBase(item.importe_moneda_base)}</td></tr>)}</tbody></table></div> : <EmptyReport text="No hay ventas despachadas en el período seleccionado." />}
        </article>}
        {canViewSales && !errors.sales && <article className="report-panel report-wide"><header><div><span className="eyebrow">PRODUCTOS</span><h2>Más vendidos</h2></div></header>
          {(sales?.productos_mas_vendidos ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Productos más vendidos por moneda</caption><thead><tr><th>Código</th><th>Producto</th><th>Moneda</th><th>Cantidad</th><th>Importe</th><th>Importe base</th></tr></thead><tbody>{sales.productos_mas_vendidos.map((item) => <tr key={`${item.producto_id}-${item.moneda}`}><td>{item.codigo}</td><td>{item.nombre}</td><td>{item.moneda}</td><td>{item.cantidad}</td><td>{reportAmount(item.importe, item.moneda)}</td><td>{importeBase(item.importe_moneda_base)}</td></tr>)}</tbody></table></div> : <EmptyReport text="No hay productos despachados en este período." />}
        </article>}
      </div>
      {canViewSales && canViewInventory && <p className="report-caveat">La utilidad es estimada a partir del costo promedio de inventario. No representa un estado contable ni incorpora impuestos, devoluciones o gastos financieros.</p>}
    </>}
    {operacionSaldoSeleccionada && canViewAvailableBalances && (operacionSaldoSeleccionada.tipo === 'cobro' ? canApplyCustomerAdvances : canApplySupplierAdvances) && <Suspense fallback={<div className="table-loading" role="status" aria-live="polite">Cargando detalle del anticipo…</div>}><OperacionDetalle token={token} company={company} tipo={operacionSaldoSeleccionada.tipo} record={{ id: operacionSaldoSeleccionada.id }} permissions={permissions} onClose={() => setOperacionSaldoSeleccionada(null)} onUpdated={load} ocultarReversion /></Suspense>}
    {canAccessFxReport && <Suspense fallback={<div className="fx-operational-loading" role="status" aria-live="polite">Cargando reporte cambiario…</div>}><DiferenciasCambioOperativasPanel token={token} company={company} permissions={permissions} /></Suspense>}
    <Suspense fallback={<div className="table-loading" role="status" aria-live="polite">Cargando reportes empresariales…</div>}><ReportesEmpresarialesPanel key={`${company.id}-reportes-dimensiones`} token={token} company={company} permissions={permissions} /></Suspense>
  </section>;
}

function EmptyReport({ text }) {
  return <div className="report-empty">{text}</div>;
}

function FacturacionVentaPage({ token, user, company, permissions, readOnly, onNotice }) {
  const secciones = [
    ...(permissions?.includes('ventas.documentos_financieros.ver')
      ? [{ id: 'documentos', label: 'Documentos de venta', permiso: 'ventas.documentos_financieros.ver' }]
      : []),
    ...(permissions?.includes('cuentas_por_cobrar.ver')
      ? [
        { id: 'notas_credito', label: 'Notas de crédito', permiso: 'cuentas_por_cobrar.ver' },
        { id: 'notas_debito', label: 'Notas de débito', permiso: 'cuentas_por_cobrar.ver' },
      ]
      : []),
  ];
  const [pestanaElegida, setPestanaElegida] = useState(secciones[0]?.id ?? 'documentos');
  const pestanaRefs = useRef({});
  const focoPestanaPendiente = useRef(null);
  const pestanaActiva = secciones.some((seccion) => seccion.id === pestanaElegida)
    ? pestanaElegida
    : secciones[0]?.id;

  useEffect(() => {
    if (focoPestanaPendiente.current !== pestanaActiva) return;
    pestanaRefs.current[pestanaActiva]?.focus();
    focoPestanaPendiente.current = null;
  }, [pestanaActiva]);

  return <section className="facturacion-workspace">
    <nav className="facturacion-tabs" role="tablist" aria-label="Tipos de documentos de venta">
      {secciones.map((seccion) => <button
        key={seccion.id}
        id={`facturacion-tab-${seccion.id}`}
        type="button"
        role="tab"
        aria-selected={pestanaActiva === seccion.id}
        aria-controls="facturacion-panel"
        tabIndex={pestanaActiva === seccion.id ? 0 : -1}
        onClick={() => setPestanaElegida(seccion.id)}
        ref={(elemento) => { pestanaRefs.current[seccion.id] = elemento; }}
        onKeyDown={(event) => {
          const indice = secciones.findIndex((item) => item.id === seccion.id);
          const siguiente = event.key === 'ArrowRight' ? (indice + 1) % secciones.length
            : event.key === 'ArrowLeft' ? (indice - 1 + secciones.length) % secciones.length
              : event.key === 'Home' ? 0 : event.key === 'End' ? secciones.length - 1 : -1;
          if (siguiente < 0) return;
          event.preventDefault();
          const destino = secciones[siguiente].id;
          focoPestanaPendiente.current = destino;
          setPestanaElegida(destino);
        }}
      >{seccion.label}</button>)}
    </nav>
    <div className="facturacion-panel" id="facturacion-panel" role="tabpanel" aria-labelledby={`facturacion-tab-${pestanaActiva}`} tabIndex={0}>
      {pestanaActiva === 'documentos' && <DocumentoFinancieroVentaPage token={token} company={company} permissions={permissions} onNotice={onNotice} />}
      {pestanaActiva === 'notas_credito' && <ResourcePage module={MODULES.find((module) => module.id === 'notas_credito_venta')} token={token} user={user} company={company} permissions={permissions} onNotice={onNotice} />}
      {pestanaActiva === 'notas_debito' && <NotasDebitoVentaPage token={token} company={company} permissions={permissions} readOnly={readOnly} onNotice={onNotice} />}
    </div>
    <p className="facturacion-scope-note" role="note">Los documentos y notas disponibles aquí son comerciales no fiscales. La emisión real de facturas, boletas y notas electrónicas permanece deshabilitada; las validaciones CPE son simulaciones.</p>
  </section>;
}

function ResourceListPreferences({ moduleId, columns, pageSize, visibleColumnPaths, onPageSizeChange, onColumnToggle, onColumnsReset }) {
  return <>
    {RESOURCE_PAGINATED_MODULES.has(moduleId) && <label className="quote-filter page-size-filter"><span>Por página</span><select aria-label="Resultados por página" value={pageSize} onChange={(event) => onPageSizeChange(event.target.value)}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></label>}
    {columns.length > 1 && <details className="list-column-preferences"><summary>Columnas</summary><div className="list-column-menu" role="group" aria-label="Columnas visibles">{columns.map(([path, label]) => <label key={path}><input type="checkbox" checked={visibleColumnPaths.includes(path)} disabled={visibleColumnPaths.length === 1 && visibleColumnPaths.includes(path)} onChange={() => onColumnToggle(path)} />{label}</label>)}<button type="button" className="list-column-reset" onClick={onColumnsReset}>Restaurar columnas recomendadas</button></div></details>}
  </>;
}

function ResourcePage({ module: requestedModule, token, user, company, permissions, onNotice }) {
  const esGestionPedidosNotas = requestedModule.id === 'ventas';
  const [pestanaPedidosNotas, setPestanaPedidosNotas] = useState('pedidos');
  const module = esGestionPedidosNotas && pestanaPedidosNotas === 'notas'
    ? MODULES.find((item) => item.id === 'notas_venta')
    : requestedModule;
  const [payload, setPayload] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const requestId = useRef(0);
  const [query, setQuery] = useState('');
  const [pageNumber, setPageNumber] = useState(1);
  const [quoteStatus, setQuoteStatus] = useState('');
  const [documentStatuses, setDocumentStatuses] = useState({});
  const [dateRanges, setDateRanges] = useState({});
  const [activeFilter, setActiveFilter] = useState('');
  const [productTypeFilter, setProductTypeFilter] = useState('');
  const [pageSize, setPageSize] = useState('25');
  const [visibleColumnPaths, setVisibleColumnPaths] = useState(() => requestedModule.defaultVisibleColumns ?? requestedModule.columns?.map(([path]) => path) ?? []);
  const [sortState, setSortState] = useState({ path: '', direction: 'asc' });
  const [modal, setModal] = useState(null);
  const [actionToConfirm, setActionToConfirm] = useState(null);
  const [actionReason, setActionReason] = useState('');
  const [actionError, setActionError] = useState('');
  const [actionBusy, setActionBusy] = useState(false);
  const [selected, setSelected] = useState(null);
  const [notaVentaRelacionada, setNotaVentaRelacionada] = useState(null);
  const [workflow, setWorkflow] = useState(null);
  const [exportingTerceros, setExportingTerceros] = useState(false);
  const [exportingProductos, setExportingProductos] = useState(false);
  const may = (permission) => Boolean(permission && permissions?.includes(permission));
  const rows = collectionFrom(payload, module.key);
  const paginationPersonalizada = module.id === 'usuarios' ? payload?.paginacion : null;
  const pageInfo = paginationFrom(payload, module.key) ?? (paginationPersonalizada ? {
    current_page: paginationPersonalizada.pagina_actual,
    last_page: paginationPersonalizada.ultima_pagina,
    per_page: paginationPersonalizada.por_pagina,
    total: paginationPersonalizada.total,
  } : null);
  const supportsSearch = RESOURCE_SEARCHABLE_MODULES.has(module.id);
  const supportsActiveFilter = RESOURCE_ACTIVE_FILTER_MODULES.has(module.id);
  const documentStatus = documentStatuses[module.id] ?? '';
  const dateConfig = RESOURCE_DATE_FILTERS[module.id];
  const dateRange = dateRanges[module.id] ?? EMPTY_DATE_RANGE;
  const preferenceScope = `camdix:list:${user?.id ?? 'sesion'}:${company?.id ?? 'empresa'}:${module.id}`;
  const pageSizePreferenceKey = `${preferenceScope}:page-size`;
  const columnPreferenceKey = `${preferenceScope}:columns`;
  const allowedColumnPaths = (module.columns ?? []).map(([path]) => path);
  const recommendedColumnPaths = module.defaultVisibleColumns?.filter((path) => allowedColumnPaths.includes(path)) ?? allowedColumnPaths;
  const visibleColumns = (module.columns ?? []).filter(([path]) => visibleColumnPaths.includes(path));
  const displayRows = useMemo(() => {
    if (!sortState.path) return rows;
    const collator = new Intl.Collator('es-PE', { numeric: true, sensitivity: 'base' });
    return [...rows].sort((left, right) => {
      const a = unwrap(getValue(left, fieldColumns(sortState.path)));
      const b = unwrap(getValue(right, fieldColumns(sortState.path)));
      const sortableNumber = (value) => {
        const normalized = String(value).trim().replace(/^[A-Z]{3}\s*/i, '');
        if (!/^-?\d[\d,]*(?:\.\d+)?$/.test(normalized)) return null;
        return Number(normalized.replaceAll(',', ''));
      };
      const numberA = sortableNumber(a);
      const numberB = sortableNumber(b);
      const comparison = numberA !== null && numberB !== null ? numberA - numberB : collator.compare(String(a), String(b));
      return sortState.direction === 'asc' ? comparison : -comparison;
    });
  }, [rows, sortState]);

  useEffect(() => {
    const allowedPaths = (module.columns ?? []).map(([path]) => path);
    const recommendedPaths = module.defaultVisibleColumns?.filter((path) => allowedPaths.includes(path)) ?? allowedPaths;
    try {
      const storedSize = localStorage.getItem(pageSizePreferenceKey);
      if (['25', '50', '100'].includes(storedSize)) setPageSize(storedSize);
      const storedColumns = JSON.parse(localStorage.getItem(columnPreferenceKey) ?? 'null');
      if (Array.isArray(storedColumns)) {
        const safeColumns = storedColumns.filter((path) => allowedPaths.includes(path));
        setVisibleColumnPaths(safeColumns.length ? safeColumns : allowedPaths.slice(0, 1));
      } else {
        setVisibleColumnPaths(recommendedPaths);
      }
    } catch {
      setPageSize('25');
      setVisibleColumnPaths(recommendedPaths);
    }
  }, [pageSizePreferenceKey, columnPreferenceKey, module.columns, module.defaultVisibleColumns]);

  async function exportarTerceros() {
    if (module.id !== 'terceros' || !may('terceros.ver') || !may('reportes.exportar') || exportingTerceros) return;

    const parametros = new URLSearchParams();
    if (query) parametros.set('buscar', query);
    if (activeFilter !== '') parametros.set('activo', activeFilter);
    const sufijo = parametros.size ? `?${parametros.toString()}` : '';
    setExportingTerceros(true);

    try {
      const archivo = await apiBlob(`/terceros/exportar${sufijo}`, { token });
      const url = URL.createObjectURL(archivo);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `terceros_${new Date().toISOString().slice(0, 10)}.csv`;
      enlace.click();
      URL.revokeObjectURL(url);
      onNotice({ type: 'success', text: 'Se descargó el catálogo de clientes y proveedores.' });
    } catch (requestError) {
      onNotice({ type: 'error', text: requestError.message || 'No se pudo exportar el catálogo de terceros.' });
    } finally {
      setExportingTerceros(false);
    }
  }

  async function exportarProductos() {
    if (module.id !== 'productos' || !may('productos.ver') || !may('reportes.exportar') || exportingProductos) return;

    const parametros = new URLSearchParams();
    if (query) parametros.set('buscar', query);
    if (productTypeFilter) parametros.set('tipo', productTypeFilter);
    if (activeFilter !== '') parametros.set('activo', activeFilter);
    const sufijo = parametros.size ? `?${parametros.toString()}` : '';
    setExportingProductos(true);

    try {
      const archivo = await apiBlob(`/productos/exportar${sufijo}`, { token });
      const url = URL.createObjectURL(archivo);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `catalogo_productos_${new Date().toISOString().slice(0, 10)}.csv`;
      enlace.click();
      URL.revokeObjectURL(url);
      onNotice({ type: 'success', text: 'Se descargó el catálogo de productos y servicios.' });
    } catch (requestError) {
      onNotice({ type: 'error', text: requestError.message || 'No se pudo exportar el catálogo de productos.' });
    } finally {
      setExportingProductos(false);
    }
  }

  const load = useCallback(async () => {
    const currentRequestId = ++requestId.current;
    setLoading(true);
    setError('');
    setPayload(null);
    try {
      const params = new URLSearchParams();
      if (supportsSearch && query) params.set('buscar', query);
      if (module.id === 'productos' && productTypeFilter) params.set('tipo', productTypeFilter);
      if (supportsActiveFilter && activeFilter !== '') params.set('activo', activeFilter);
      if (RESOURCE_STATUS_FILTERS[module.id] && documentStatus) params.set('estado', documentStatus);
      if (dateConfig?.desde && dateRange.desde) params.set(dateConfig.desde, dateRange.desde);
      if (dateConfig?.hasta && dateRange.hasta) params.set(dateConfig.hasta, dateRange.hasta);
      if (RESOURCE_PAGINATED_MODULES.has(module.id)) {
        params.set('page', String(pageNumber));
        params.set('por_pagina', pageSize);
      }
      if (module.id === 'cotizaciones') {
        if (quoteStatus) params.set('estado', quoteStatus);
      }
      const search = params.size ? `?${params.toString()}` : '';
      const result = await apiRequest(`${module.endpoint}${search}`, { token });
      if (currentRequestId === requestId.current) setPayload(result);
    } catch (requestError) {
      if (currentRequestId === requestId.current) setError(requestError.message);
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [module.endpoint, module.id, token, query, pageNumber, pageSize, quoteStatus, documentStatus, dateConfig, dateRange, supportsSearch, supportsActiveFilter, activeFilter, productTypeFilter]);

  useEffect(() => {
    // load() starts network I/O; its state updates happen after the asynchronous response.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  async function submit(values) {
    const isEditing = modal?.mode === 'edit';
    const endpoint = isEditing ? `${module.endpoint}/${modal.record.id}` : module.endpoint;
    const result = await apiRequest(endpoint, { token, method: isEditing ? module.editMethod ?? 'PUT' : 'POST', body: values });
    setModal(null);
    onNotice({ type: 'success', text: result?.message || (isEditing ? 'Registro actualizado correctamente.' : 'Registro creado correctamente.') });
    load();
  }

  async function confirmarAnulacionCompra(event) {
    event.preventDefault();
    const motivo = actionReason.trim();
    if (!actionToConfirm || motivo.length < 3) {
      setActionError('Escribe un motivo de al menos 3 caracteres.');
      return;
    }
    setActionBusy(true);
    setActionError('');
    try {
      const result = await apiRequest(`${module.endpoint}/${actionToConfirm.id}/anular`, {
        token,
        method: 'POST',
        body: { motivo },
      });
      setActionToConfirm(null);
      setActionReason('');
      onNotice({ type: 'success', text: result?.message || 'Orden de compra anulada.' });
      load();
    } catch (requestError) {
      setActionError(requestError.message || 'No se pudo anular la orden de compra.');
    } finally {
      setActionBusy(false);
    }
  }

  async function recordAction(row, action) {
    if (module.id === 'compras' && action === 'anular') {
      setActionToConfirm(row);
      setActionReason('');
      setActionError('');
      return;
    }
    const id = row.id;
    const prompts = {
      aprobar: '¿Aprobar este documento?',
      anular: '¿Anular este documento? Solo se pueden anular documentos sin movimientos publicados.',
      aceptar: '¿Registrar que el cliente aceptó esta cotización?',
      rechazar: '¿Registrar que el cliente rechazó esta cotización?',
      eliminar: '¿Eliminar este rol personalizado?',
    };
    const confirmation = module.id === 'cotizaciones' && action === 'anular'
      ? '¿Anular esta cotización? Una cotización convertida en pedido no se puede anular.'
      : action === 'eliminar' && module.id !== 'roles'
        ? '¿Eliminar este registro? El servidor aplicará las restricciones de uso y conservará su historial cuando corresponda.'
        : prompts[action];
    if (!window.confirm(confirmation)) return;
    try {
      const route = action === 'eliminar' ? `${module.id === 'roles' ? '/roles' : module.endpoint}/${id}` : `${module.endpoint}/${id}/${action}`;
      const result = await apiRequest(route, { token, method: action === 'eliminar' ? 'DELETE' : 'POST' });
      onNotice({ type: 'success', text: result?.message || 'Operación completada.' });
      load();
    } catch (requestError) { onNotice({ type: 'error', text: requestError.message }); }
  }

  async function openEdit(row) {
    if (module.editFromList) {
      setModal({ mode: 'edit', record: row });
      return;
    }
    try {
      const result = await apiRequest(`${module.endpoint}/${row.id}`, { token });
      const record = result?.[module.recordKey] ?? row;
      const hasDiscount = decimalHasNonZero(record.descuento_documento_porcentaje)
        || (record.detalles ?? []).some((line) => decimalHasNonZero(line.porcentaje_descuento) || decimalHasNonZero(line.cantidad_bonificada));
      if (['ventas', 'cotizaciones'].includes(module.id) && hasDiscount && !may('ventas.descuentos.aplicar')) {
        onNotice({ type: 'error', text: 'Este documento ya tiene descuentos o bonificaciones. Para editarlo sin alterar sus importes se requiere ventas.descuentos.aplicar.' });
        return;
      }
      setModal({ mode: 'edit', record });
    } catch (requestError) { onNotice({ type: 'error', text: requestError.message }); }
  }

  const titles = { usuarios: 'Usuarios de la empresa', roles: 'Roles y permisos', terceros: 'Clientes y proveedores', categorias: 'Categorías de productos', unidades: 'Unidades de medida', productos: 'Productos y servicios', almacenes: 'Almacenes', existencias: 'Existencias por almacén', compras: 'Órdenes de compra', cajas: 'Cajas', cuentas_bancarias: 'Cuentas bancarias', medios_pago: 'Medios de pago', ventas: 'Pedidos de venta', notas_venta: 'Notas de venta internas', cotizaciones: 'Cotizaciones de venta', configuracion: 'Configuración de la empresa' };
  const title = titles[module.id] ?? module.label;
  const canCreate = may(module.createPermission) && module.fields;
  const hasRowActions = module.id === 'compras' || module.id === 'ventas' || module.id === 'cotizaciones' || module.id === 'notas_venta' || module.id === 'notas_credito_venta' || module.id === 'roles' || module.id === 'usuarios' || Boolean(module.editPermission || module.deletePermission);

  return <section className="content-page resource-page">
    {esGestionPedidosNotas && <nav className="facturacion-tabs pedidos-notas-tabs" aria-label="Pedidos y notas de venta">
      <button type="button" aria-pressed={pestanaPedidosNotas === 'pedidos'} onClick={() => setPestanaPedidosNotas('pedidos')}>Pedidos</button>
      <button type="button" aria-pressed={pestanaPedidosNotas === 'notas'} onClick={() => setPestanaPedidosNotas('notas')}>Notas de venta generadas</button>
    </nav>}
    <div className="page-heading"><div><span className="eyebrow">GESTIÓN EMPRESARIAL</span><h1>{title}</h1><p>Los resultados corresponden únicamente a la empresa activa.</p></div><div className="page-heading-actions">{module.id === 'terceros' && may('terceros.ver') && may('reportes.exportar') && <button className="secondary-button" type="button" onClick={exportarTerceros} disabled={exportingTerceros} aria-busy={exportingTerceros}>{exportingTerceros ? 'Exportando...' : 'Exportar terceros CSV'}</button>}{module.id === 'productos' && may('productos.ver') && may('reportes.exportar') && <button className="secondary-button" type="button" onClick={exportarProductos} disabled={exportingProductos} aria-busy={exportingProductos}>{exportingProductos ? 'Exportando...' : 'Exportar catálogo CSV'}</button>}{canCreate && <button className="primary-button" onClick={() => setModal({ mode: 'create', record: null })}><span>＋</span> Nuevo registro</button>}</div></div>
    {module.id === 'roles' && <div className="inline-info"><span>◇</span> Los roles personalizados se administran dentro de esta empresa. El servidor controla las asignaciones y protege los roles de sistema.</div>}
    {module.id === 'existencias' && <div className="inline-info"><span>▧</span> Los saldos son calculados por el backend desde movimientos de inventario; esta vista no edita existencias directamente.</div>}
    {module.id === 'ventas' && <div className="inline-info"><span>↗</span> Los descuentos, la base imponible, los impuestos y el total se calculan en el servidor y quedan fotografiados por línea.</div>}
    {module.id === 'cotizaciones' && <div className="inline-info"><span>▧</span> Las cotizaciones usan precios, afectación tributaria y descuentos fotografiados para productos inventariables y servicios. La conversión crea un pedido borrador.</div>}
    {['cajas', 'cuentas_bancarias', 'medios_pago'].includes(module.id) && <div className="inline-info"><span>◇</span> Este catálogo configura datos maestros de tesorería; los movimientos y saldos se gestionarán en flujos separados.</div>}
    {module.id === 'configuracion'
      ? <ConfiguracionParametrosPanel
        configuraciones={rows}
        loading={loading}
        error={error}
        token={token}
        canManage={may('configuracion.gestionar')}
        onReload={load}
        onNotice={onNotice}
      />
      : <div className="table-card">
      <div className="table-toolbar"><div><strong>{pageInfo?.total ?? rows.length} registros</strong><small>{loading ? 'Actualizando…' : 'Datos sincronizados con la API'}</small></div><div className="toolbar-controls">{module.id === 'cotizaciones' && <label className="quote-filter"><span>Estado</span><select aria-label="Filtrar cotizaciones por estado" value={quoteStatus} onChange={(event) => { setQuoteStatus(event.target.value); setPageNumber(1); }}><option value="">Todos</option><option value="borrador">Borrador</option><option value="aceptada">Aceptada</option><option value="rechazada">Rechazada</option><option value="convertida">Convertida</option><option value="anulada">Anulada</option></select></label>}{RESOURCE_STATUS_FILTERS[module.id] && <label className="quote-filter"><span>Estado</span><select aria-label={`Filtrar ${module.id === 'compras' ? 'compras' : 'ventas'} por estado`} value={documentStatus} onChange={(event) => { setDocumentStatuses((current) => ({ ...current, [module.id]: event.target.value })); setPageNumber(1); }}><option value="">Todos</option>{RESOURCE_STATUS_FILTERS[module.id].map(([estado, label]) => <option key={estado} value={estado}>{label}</option>)}</select></label>}{dateConfig && <><label className="quote-filter date-filter"><span>{dateConfig.etiqueta} desde</span><input type="date" aria-label={`${dateConfig.etiqueta} desde`} value={dateRange.desde} max={dateRange.hasta || undefined} onChange={(event) => { const desde = event.target.value; setDateRanges((current) => ({ ...current, [module.id]: { desde, hasta: current[module.id]?.hasta && current[module.id].hasta < desde ? "" : current[module.id]?.hasta ?? "" } })); setPageNumber(1); }} /></label><label className="quote-filter date-filter"><span>{dateConfig.etiqueta} hasta</span><input type="date" aria-label={`${dateConfig.etiqueta} hasta`} value={dateRange.hasta} min={dateRange.desde || undefined} onChange={(event) => { setDateRanges((current) => ({ ...current, [module.id]: { ...(current[module.id] ?? { desde: "", hasta: "" }), hasta: event.target.value } })); setPageNumber(1); }} /></label></>}{module.id === 'productos' && <label className="quote-filter"><span>Tipo</span><select aria-label="Filtrar productos por tipo" value={productTypeFilter} onChange={(event) => { setProductTypeFilter(event.target.value); setPageNumber(1); }}><option value="">Todos</option><option value="producto">Productos</option><option value="servicio">Servicios</option></select></label>}{supportsActiveFilter && <label className="quote-filter"><span>Estado</span><select aria-label="Filtrar registros por estado" value={activeFilter} onChange={(event) => { setActiveFilter(event.target.value); setPageNumber(1); }}><option value="">Todos</option><option value="1">Activos</option><option value="0">Inactivos</option></select></label>}{supportsSearch && <label className="search-box"><span className="sr-only">Buscar registros</span><span aria-hidden="true">⌕</span><input value={query} onChange={(event) => { setQuery(event.target.value); setPageNumber(1); }} placeholder="Buscar registros…" /></label>}<ResourceListPreferences moduleId={module.id} columns={module.columns ?? []} pageSize={pageSize} visibleColumnPaths={visibleColumnPaths} onPageSizeChange={(nextSize) => { setPageSize(nextSize); setPageNumber(1); try { localStorage.setItem(pageSizePreferenceKey, nextSize); } catch { /* La preferencia puede no persistir en una sesión privada. */ } }} onColumnToggle={(path) => { const nextColumns = visibleColumnPaths.includes(path) ? visibleColumnPaths.filter((currentPath) => currentPath !== path) : [...visibleColumnPaths, path]; if (nextColumns.length === 0) return; setVisibleColumnPaths(nextColumns); try { localStorage.setItem(columnPreferenceKey, JSON.stringify(nextColumns)); } catch { /* La preferencia puede no persistir en una sesión privada. */ } }} onColumnsReset={() => { setVisibleColumnPaths(recommendedColumnPaths); try { localStorage.setItem(columnPreferenceKey, JSON.stringify(recommendedColumnPaths)); } catch { /* La preferencia puede no persistir en una sesión privada. */ } }} /><button className="icon-button refresh-button" aria-label="Actualizar" onClick={load}>↻</button></div></div>
      {error ? <div className="empty-state error-state"><span aria-hidden="true">!</span><strong>No se pudo cargar esta sección</strong><p>{error}</p><button className="secondary-button" onClick={load}>Reintentar</button></div>
        : loading ? <div className="table-loading"><span className="spinner" /> Cargando información…</div>
          : rows.length === 0 ? <div className="empty-state"><span aria-hidden="true">⌕</span><strong>No hay registros para mostrar</strong><p>Cuando haya información disponible en esta empresa, aparecerá aquí.</p></div>
            : <div className="table-scroll"><table><caption className="sr-only">Registros de {title}</caption><thead><tr>{visibleColumns.map(([path, label]) => <th key={label} aria-sort={sortState.path === path ? (sortState.direction === 'asc' ? 'ascending' : 'descending') : 'none'}><button type="button" className="table-sort-button" onClick={() => setSortState((current) => ({ path, direction: current.path === path && current.direction === 'asc' ? 'desc' : 'asc' }))} aria-label={'Ordenar esta página por ' + label + (sortState.path === path && sortState.direction === 'asc' ? ' descendente' : ' ascendente')}>{label}<span aria-hidden="true">{sortState.path === path ? (sortState.direction === 'asc' ? '↑' : '↓') : '↕'}</span></button></th>)}{hasRowActions && <th>Acciones</th>}</tr></thead><tbody>
              {displayRows.map((row) => <tr key={row.id ?? JSON.stringify(row)}>{visibleColumns.map(([path, label]) => <td key={label}>{module.id === 'cotizaciones' && path === 'estado' && ['borrador', 'aceptada'].includes(row.estado) && !cotizacionVigente(row, company.zona_horaria) ? <span className="badge badge-neutral">Vencida</span> : path === 'codigo_sistema' ? (row.codigo_sistema ? <span className="badge badge-system">Sistema</span> : <span className="badge badge-neutral">Personalizado</span>) : path.endsWith('.activa') || path === 'activo' || path === 'controla_existencias' || path === 'es_cliente' || path === 'es_proveedor' ? <span className={`badge ${getValue(row, fieldColumns(path)) ? 'badge-positive' : 'badge-neutral'}`}>{unwrap(getValue(row, fieldColumns(path)))}</span> : unwrap(getValue(row, fieldColumns(path)))}</td>)}
                {hasRowActions && <td><div className="row-actions">
                  {(module.id === 'compras' || module.id === 'ventas') && row.estado === 'borrador' && may(module.id === 'compras' ? 'compras.aprobar' : 'ventas.aprobar') && <BotonAccion icono="aceptar" etiqueta="Aprobar" ariaLabel={`Aprobar ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'aprobar')} />}
                  {(module.id === 'compras' || module.id === 'ventas') && ['borrador', 'aprobada', 'aprobado'].includes(row.estado) && may(module.id === 'compras' ? 'compras.anular' : 'ventas.anular') && <BotonAccion icono="anular" etiqueta="Anular" danger ariaLabel={`Anular ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'anular')} />}
                  {module.id === 'cotizaciones' && row.estado === 'borrador' && may('ventas.cotizaciones.registrar_respuesta') && <>{cotizacionVigente(row, company.zona_horaria) && <BotonAccion icono="aceptar" etiqueta="Aceptar" ariaLabel={`Aceptar ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'aceptar')} />}<BotonAccion icono="rechazar" etiqueta="Rechazar" danger ariaLabel={`Rechazar ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'rechazar')} /></>}
                  {module.id === 'cotizaciones' && row.estado === 'aceptada' && cotizacionVigente(row, company.zona_horaria) && may('ventas.cotizaciones.convertir') && <BotonAccion icono="convertir" etiqueta="Convertir" ariaLabel={`Convertir ${resourceRowTarget(module, row)} en pedido`} onClick={() => setWorkflow({ kind: 'convertir_cotizacion', row })} />}
                  {module.id === 'cotizaciones' && !['convertida', 'anulada'].includes(row.estado) && may('ventas.cotizaciones.anular') && <BotonAccion icono="anular" etiqueta="Anular" danger ariaLabel={`Anular ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'anular')} />}
                  {module.id === 'cotizaciones' && may('ventas.cotizaciones.ver') && <BotonAccion icono="detalle" etiqueta="Detalle" ariaLabel={`Ver detalle de ${resourceRowTarget(module, row)}`} onClick={() => setSelected(row)} />}
                  {module.id === 'compras' && ['aprobada', 'recepcion_parcial'].includes(row.estado) && may('compras.recibir') && <BotonAccion icono="recibir" etiqueta="Recibir" ariaLabel={`Registrar recepción de ${resourceRowTarget(module, row)}`} onClick={() => setWorkflow({ kind: 'recepcion', row })} />}
                  {module.id === 'compras' && may('compras.ver') && <BotonAccion icono="detalle" etiqueta="Detalle" ariaLabel={`Ver detalle de ${resourceRowTarget(module, row)}`} onClick={() => setSelected(row)} />}
                  {module.id === 'ventas' && ['aprobado', 'despacho_parcial'].includes(row.estado) && may('ventas.despachar') && <BotonAccion icono="despachar" etiqueta="Despachar" ariaLabel={`Registrar despacho de ${resourceRowTarget(module, row)}`} onClick={() => setWorkflow({ kind: 'despacho', row })} />}
                  {module.id === 'ventas' && may('ventas.ver') && <BotonAccion icono="detalle" etiqueta="Detalle" ariaLabel={`Ver detalle de ${resourceRowTarget(module, row)}`} onClick={() => setSelected(row)} />}
                  {module.id === 'ventas' && may('ventas.ver') && <BotonAccion icono="servicios" etiqueta="Servicios" ariaLabel={`Registrar servicios de ${resourceRowTarget(module, row)}`} onClick={() => setWorkflow({ kind: 'servicio', row })} />}
                  {module.id === 'notas_venta' && may('ventas.ver') && <BotonAccion icono="detalle" etiqueta="Ver nota" ariaLabel={`Ver nota de venta ${resourceRowTarget(module, row)}`} onClick={() => setSelected(row)} />}
                  {module.id === 'notas_credito_venta' && may('cuentas_por_cobrar.ver') && <BotonAccion icono="detalle" etiqueta="Ver nota" ariaLabel={`Ver nota de crédito ${resourceRowTarget(module, row)}`} onClick={() => setSelected(row)} />}
                  {module.editPermission && may(module.editPermission) && (module.id !== 'cotizaciones' || row.estado === 'borrador') && (module.id !== 'ventas' || row.estado === 'borrador') && <BotonAccion icono="editar" etiqueta="Editar" ariaLabel={`Editar ${resourceRowTarget(module, row)}`} onClick={() => openEdit(row)} />}
                  {module.deletePermission && may(module.deletePermission) && <BotonAccion icono="eliminar" etiqueta="Eliminar" danger ariaLabel={`Eliminar ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'eliminar')} />}
                  {module.id === 'roles' && may('roles.eliminar') && !row.codigo_sistema && <BotonAccion icono="eliminar" etiqueta="Eliminar" danger ariaLabel={`Eliminar ${resourceRowTarget(module, row)}`} onClick={() => recordAction(row, 'eliminar')} />}
                  {module.id === 'roles' && <BotonAccion icono="roles" etiqueta="Ver permisos" ariaLabel={`Ver permisos de ${resourceRowTarget(module, row)}`} onClick={() => setSelected(row)} />}
                  {module.id === 'usuarios' && may('usuarios.roles.gestionar') && <BotonAccion icono="roles" etiqueta="Roles" ariaLabel={`Administrar roles de ${memberRowTarget(row)}`} onClick={() => setSelected(row)} />}
                  {module.id === 'usuarios' && may('usuarios.roles.gestionar') && <BotonAccion icono={getValue(row, ['membresia', 'activa']) ? 'desactivar' : 'activar'} etiqueta={getValue(row, ['membresia', 'activa']) ? 'Desactivar' : 'Activar'} danger={Boolean(getValue(row, ['membresia', 'activa']))} ariaLabel={`${getValue(row, ['membresia', 'activa']) ? 'Desactivar' : 'Activar'} membresía de ${memberRowTarget(row)}`} onClick={() => recordMembershipAction(row, token, onNotice, load)} />}
                </div></td>}
              </tr>)}
            </tbody></table></div>}
      {pageInfo?.last_page > 1 && <div className={`table-pagination ${module.id === 'cotizaciones' ? 'quote-pagination' : ''}`} role="group" aria-label="Paginación de resultados"><button className="secondary-button" disabled={loading || pageInfo.current_page <= 1} onClick={() => setPageNumber((current) => Math.max(1, current - 1))}>Anterior</button><span aria-live="polite">Página {pageInfo.current_page} de {pageInfo.last_page} · {pageInfo.total} {module.id === 'cotizaciones' ? 'cotizaciones' : 'resultados'}</span><button className="secondary-button" disabled={loading || pageInfo.current_page >= pageInfo.last_page} onClick={() => setPageNumber((current) => Math.min(pageInfo.last_page, current + 1))}>Siguiente</button></div>}
    </div>}
     {module.id === 'configuracion' && <AfectacionesTributariasPanel token={token} canManage={may('configuracion.gestionar')} onNotice={onNotice} />}
    {module.id === 'usuarios' && may('usuarios.roles.gestionar') && <InvitacionesEmpresaPanel token={token} onNotice={onNotice} />}
    {['ventas', 'cotizaciones'].includes(module.id) && may('ventas.series.ver') && <SeriesDocumentosPanel token={token} canManage={may('ventas.series.gestionar')} onNotice={onNotice} />}
    {permissions === null && <p className="permission-footnote">No se pudo consultar la lista de permisos efectivos. Las operaciones de escritura se mantienen ocultas y el servidor autoriza cada solicitud.</p>}
     {modal && <RecordModal key={`${module.id}-${modal.mode}-${modal.record?.id ?? 'nuevo'}`} module={module} token={token} company={company} record={modal.record ?? null} canApplyDiscounts={may('ventas.descuentos.aplicar')} canViewTax={may('configuracion.ver')} canCreateCatalog={may('productos.crear')} canCreateThirdParty={may('terceros.crear')} onSubmit={submit} onClose={() => setModal(null)} />}
    {workflow?.kind === 'servicio'
      ? <ServiceFulfillmentModal workflow={workflow} token={token} company={company} canRegister={may('ventas.servicios.registrar')} onClose={() => { setWorkflow(null); load(); }} onNotice={onNotice} />
      : workflow?.kind === 'convertir_cotizacion'
      ? <ConversionCotizacionModal quote={workflow.row} token={token} onClose={() => setWorkflow(null)} onNotice={onNotice} onComplete={() => { setWorkflow(null); load(); }} />
      : workflow && <DocumentMovementModal key={`${workflow.kind}-${workflow.row.id}`} workflow={workflow} token={token} company={company} permissions={permissions} onClose={() => { setWorkflow(null); load(); }} onNotice={onNotice} onComplete={load} />}
    {selected && module.id === 'roles' && <RolePermissions role={selected} token={token} canEdit={may('roles.permisos.gestionar')} canUpdate={may('roles.editar')} onClose={() => setSelected(null)} onNotice={onNotice} />}
    {selected && module.id === 'usuarios' && <MemberRoles row={selected} token={token} canManage={may('usuarios.roles.gestionar')} onClose={() => setSelected(null)} onNotice={onNotice} />}
    {actionToConfirm && module.id === 'compras' && <div className="modal-backdrop" role="presentation"><section className="modal-card" role="dialog" aria-modal="true" aria-labelledby="purchase-cancel-title"><header className="modal-head"><div><span className="eyebrow">ANULACIÓN AUDITADA</span><h2 id="purchase-cancel-title">Anular {resourceRowTarget(module, actionToConfirm)}</h2></div><button type="button" className="icon-button" onClick={() => setActionToConfirm(null)} aria-label="Cerrar" disabled={actionBusy}>×</button></header>{actionError && <div className="form-error" role="alert">{actionError}</div>}<form className="stack-form" onSubmit={confirmarAnulacionCompra}><label>Motivo de anulación<textarea value={actionReason} onChange={(event) => setActionReason(event.target.value)} minLength={3} maxLength={1000} rows={4} required disabled={actionBusy} aria-describedby="purchase-cancel-help" /></label><small id="purchase-cancel-help">El motivo y tu usuario quedarán guardados en la auditoría de la orden. No se puede anular una orden con recepciones.</small><div className="form-actions"><button type="button" className="secondary-button" onClick={() => setActionToConfirm(null)} disabled={actionBusy}>Volver</button><button type="submit" className="primary-button danger-button" disabled={actionBusy || actionReason.trim().length < 3}>{actionBusy ? 'Anulando…' : 'Confirmar anulación'}</button></div></form></section></div>}
     {selected && module.id === 'compras' && <CompraDetailModal order={selected} token={token} company={company} permissions={permissions} canViewReturns={may('compras.devoluciones.ver')} canRegisterReturns={may('compras.devoluciones.registrar')} canRevertReturns={may('compras.devoluciones.revertir')} onClose={() => setSelected(null)} onNotice={onNotice} />}
     {selected && module.id === 'ventas' && <PedidoVentaDetailModal order={selected} token={token} company={company} permissions={permissions} canViewReturns={may('ventas.devoluciones.ver')} canRegisterReturns={may('ventas.devoluciones.registrar')} canRevertReturns={may('ventas.devoluciones.revertir')} canIssueCredit={may('cuentas_por_cobrar.registrar_ajustes')} canReverseCredit={may('cuentas_por_cobrar.anular_ajustes')} onClose={() => setSelected(null)} onViewNota={(nota) => { setSelected(null); setNotaVentaRelacionada(nota); }} onNotice={onNotice} />}
    {notaVentaRelacionada && <NotaVentaDetailModal note={notaVentaRelacionada} token={token} onClose={() => setNotaVentaRelacionada(null)} />}
    {selected && module.id === 'notas_venta' && <NotaVentaDetailModal note={selected} token={token} onClose={() => setSelected(null)} />}
    {selected && module.id === 'notas_credito_venta' && <NotaCreditoVentaDetailModal note={selected} token={token} onClose={() => setSelected(null)} />}
     {selected && module.id === 'cotizaciones' && <CotizacionDetailModal quote={selected} token={token} zonaHoraria={company.zona_horaria} onClose={() => setSelected(null)} onConvert={may('ventas.cotizaciones.convertir') && selected.estado === 'aceptada' && cotizacionVigente(selected, company.zona_horaria) ? () => { setSelected(null); setWorkflow({ kind: 'convertir_cotizacion', row: selected }); } : null} />}
  </section>;
}

function ConfiguracionParametrosPanel({ configuraciones, loading, error, token, canManage, onReload, onNotice }) {
  const [busqueda, setBusqueda] = useState('');
  const [mostrarFormulario, setMostrarFormulario] = useState(false);
  const [claveEditada, setClaveEditada] = useState(null);
  const [clave, setClave] = useState('');
  const [tipo, setTipo] = useState('texto');
  const [valor, setValor] = useState('');
  const [errorOperacion, setErrorOperacion] = useState('');
  const [guardando, setGuardando] = useState(false);

  const parametros = configuraciones.filter((item) => item.clave !== 'ventas_afectaciones_tributarias');
  const parametrosFiltrados = parametros.filter((item) => `${item.clave} ${item.tipo}`.toLowerCase().includes(busqueda.trim().toLowerCase()));

  function limpiarFormulario() {
    setClaveEditada(null);
    setClave('');
    setTipo('texto');
    setValor('');
    setErrorOperacion('');
    setMostrarFormulario(false);
  }

  function editar(parametro) {
    setClaveEditada(parametro.clave);
    setClave(parametro.clave);
    setTipo(parametro.tipo);
    setValor(parametro.valor);
    setErrorOperacion('');
    setMostrarFormulario(true);
  }

  async function guardar(event) {
    event.preventDefault();
    setGuardando(true);
    setErrorOperacion('');
    try {
      const valorEnviado = tipo === 'booleano' ? valor === 'true' : valor;
      const respuesta = await apiRequest(`/configuracion/${encodeURIComponent(clave.trim())}`, {
        token,
        method: 'PUT',
        body: { valor: valorEnviado, tipo },
      });
      onNotice({ type: 'success', text: respuesta?.message || 'Parámetro guardado correctamente.' });
      limpiarFormulario();
      await onReload();
    } catch (requestError) {
      setErrorOperacion(requestError.message);
    } finally {
      setGuardando(false);
    }
  }

  async function eliminar(parametro) {
    if (!window.confirm(`¿Eliminar el parámetro «${parametro.clave}» de esta empresa?`)) return;
    setGuardando(true);
    setErrorOperacion('');
    try {
      const respuesta = await apiRequest(`/configuracion/${encodeURIComponent(parametro.clave)}`, { token, method: 'DELETE' });
      if (claveEditada === parametro.clave) limpiarFormulario();
      onNotice({ type: 'success', text: respuesta?.message || 'Parámetro eliminado correctamente.' });
      await onReload();
    } catch (requestError) {
      setErrorOperacion(requestError.message);
    } finally {
      setGuardando(false);
    }
  }

  return <section className="table-card config-settings-card" aria-labelledby="config-settings-title">
    <div className="table-toolbar config-settings-toolbar">
      <div><strong id="config-settings-title">Parámetros generales</strong><small>{parametros.length} parámetros de la empresa activa</small></div>
      <div className="toolbar-controls">
        <label className="search-box"><span className="sr-only">Buscar parámetros</span><span aria-hidden="true">⌕</span><input value={busqueda} onChange={(event) => setBusqueda(event.target.value)} placeholder="Buscar por clave o tipo…" /></label>
        {canManage && <button className="primary-button" type="button" onClick={() => { limpiarFormulario(); setMostrarFormulario(true); }}>Nuevo parámetro</button>}
        <button className="icon-button refresh-button" type="button" aria-label="Actualizar parámetros" onClick={onReload} disabled={loading}>↻</button>
      </div>
    </div>
    <div className="inline-info config-settings-guidance">Los valores son visibles para quienes tienen permiso de consulta de configuración. No guardes contraseñas, tokens ni claves secretas aquí.</div>
    {error && <div className="empty-state error-state"><span>!</span><strong>No se pudo cargar la configuración</strong><p>{error}</p><button className="secondary-button" type="button" onClick={onReload}>Reintentar</button></div>}
    {errorOperacion && <div className="config-settings-error" role="alert" aria-live="assertive">{errorOperacion}</div>}
    {mostrarFormulario && canManage && <form className="config-settings-form" onSubmit={guardar}>
      <div className="config-settings-form-heading"><div><span className="eyebrow">{claveEditada ? 'EDITAR PARÁMETRO' : 'NUEVO PARÁMETRO'}</span><h2>{claveEditada || 'Agregar configuración'}</h2></div></div>
      <label className="form-field" htmlFor="configuracion-clave"><span>Clave <b>*</b></span><input id="configuracion-clave" value={clave} onChange={(event) => setClave(event.target.value)} pattern="[a-z][a-z0-9]*(?:_[a-z0-9]+)*" maxLength={100} required readOnly={claveEditada !== null} aria-describedby="configuracion-clave-ayuda" /></label>
      <small id="configuracion-clave-ayuda" className="config-settings-help">Usa snake_case, comienza con una letra y evita nombres de credenciales.</small>
      <label className="form-field" htmlFor="configuracion-tipo"><span>Tipo de valor <b>*</b></span><select id="configuracion-tipo" value={tipo} onChange={(event) => { setTipo(event.target.value); if (event.target.value === 'booleano') setValor('false'); }} required><option value="texto">Texto</option><option value="numero">Número</option><option value="booleano">Booleano</option><option value="json">JSON</option></select></label>
      <label className="form-field config-settings-value-field" htmlFor="configuracion-valor"><span>Valor <b>*</b></span>{tipo === 'booleano'
        ? <select id="configuracion-valor" value={valor} onChange={(event) => setValor(event.target.value)} required><option value="true">Verdadero</option><option value="false">Falso</option></select>
        : <textarea id="configuracion-valor" value={valor} onChange={(event) => setValor(event.target.value)} maxLength={10000} rows={tipo === 'json' ? 6 : 3} required aria-describedby={tipo === 'json' ? 'configuracion-json-ayuda' : undefined} />}</label>
      {tipo === 'json' && <small id="configuracion-json-ayuda" className="config-settings-help">El servidor comprobará que el contenido sea JSON válido.</small>}
      <div className="form-actions"><button type="button" className="secondary-button" onClick={limpiarFormulario} disabled={guardando}>Cancelar</button><button className="primary-button" disabled={guardando}>{guardando ? 'Guardando…' : 'Guardar parámetro'}</button></div>
    </form>}
    {loading ? <div className="table-loading" role="status">Cargando parámetros…</div>
      : !error && parametrosFiltrados.length === 0 ? <div className="empty-state"><span aria-hidden="true">⌕</span><strong>{parametros.length === 0 ? 'No hay parámetros personalizados' : 'No se encontraron parámetros'}</strong><p>{parametros.length === 0 ? 'Puedes agregar parámetros generales para esta empresa.' : 'Prueba con otra búsqueda.'}</p></div>
        : !error && <div className="table-scroll"><table className="config-settings-table"><caption className="sr-only">Parámetros generales de la empresa activa</caption><thead><tr><th>Clave</th><th>Tipo</th><th>Valor</th><th>Última actualización</th>{canManage && <th>Acciones</th>}</tr></thead><tbody>
          {parametrosFiltrados.map((parametro) => <tr key={parametro.id ?? parametro.clave}><td><code>{parametro.clave}</code></td><td>{parametro.tipo}</td><td><span className="config-setting-value" title={parametro.valor}>{parametro.valor}</span></td><td>{parametro.updated_at ?? '—'}</td>{canManage && <td><div className="row-actions"><button className="action-link" type="button" aria-label={'Editar parámetro ' + parametro.clave} onClick={() => editar(parametro)}>Editar</button><button className="action-link danger-link" type="button" aria-label={'Eliminar parámetro ' + parametro.clave} onClick={() => eliminar(parametro)} disabled={guardando}>Eliminar</button></div></td>}</tr>)}
        </tbody></table></div>}
  </section>;
}

function SeriesDocumentosPanel({ token, canManage, onNotice }) {
  const [series, setSeries] = useState([]);
  const [lengths, setLengths] = useState({});
  const [type, setType] = useState('pedido_venta');
  const [code, setCode] = useState('');
  const [length, setLength] = useState('6');
  const [makeDefault, setMakeDefault] = useState(true);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [loadedToken, setLoadedToken] = useState(null);
  const [failedLoadToken, setFailedLoadToken] = useState(null);
  const [loadAttempt, setLoadAttempt] = useState(0);
  const catalogLoaded = loadedToken === token;
  const loadingCatalog = loading || (!catalogLoaded && failedLoadToken !== token);
  const canManageCatalog = canManage && catalogLoaded && failedLoadToken !== token && !loading;

  async function load() {
    setLoading(true);
    setError('');
    setFailedLoadToken(null);
    try {
      const result = await apiRequest('/ventas/series', { token });
      setSeries(collectionFrom(result, 'series'));
      setLoadedToken(token);
    } catch (requestError) {
      setError(requestError.message);
      setFailedLoadToken(token);
    }
    finally { setLoading(false); }
  }

  useEffect(() => {
    let active = true;
    apiRequest('/ventas/series', { token })
      .then((result) => {
        if (!active) return;
        setSeries(collectionFrom(result, 'series'));
        setError('');
        setFailedLoadToken(null);
        setLoadedToken(token);
      })
      .catch((requestError) => {
        if (!active) return;
        setError(requestError.message);
        setFailedLoadToken(token);
      })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [token, loadAttempt]);

  function retryLoad() {
    setError('');
    setFailedLoadToken(null);
    setLoading(true);
    setLoadAttempt((current) => current + 1);
  }

  async function create(event) {
    event.preventDefault();
    if (!canManageCatalog) return;
    setBusy(true);
    try {
      await apiRequest('/ventas/series', {
        token,
        method: 'POST',
        body: {
          tipo_documento: type,
          codigo_serie: code.trim().toUpperCase(),
          longitud_correlativo: Number(length),
          predeterminada: makeDefault,
          activo: true,
        },
      });
      setCode('');
      onNotice({ type: 'success', text: 'Serie creada.' });
      await load();
    } catch (requestError) { onNotice({ type: 'error', text: requestError.message }); }
    finally { setBusy(false); }
  }

  async function update(row, changes) {
    if (!canManageCatalog) return;
    setBusy(true);
    try {
      await apiRequest(`/ventas/series/${row.id}`, { token, method: 'PATCH', body: changes });
      onNotice({ type: 'success', text: 'Serie actualizada.' });
      await load();
    } catch (requestError) { onNotice({ type: 'error', text: requestError.message }); }
    finally { setBusy(false); }
  }

  const tipoNombre = (value) => ({ pedido_venta: 'Pedido de venta', cotizacion_venta: 'Cotización de venta', nota_venta: 'Nota de venta interna' })[value] || value;
  return <section className="table-card document-series-panel">
    <div className="table-toolbar"><div><strong>Series de numeración</strong><small>Correlativos separados por tipo y empresa.</small></div><button className="icon-button refresh-button" aria-label="Actualizar series" onClick={load} disabled={loading}>↻</button></div>
    {canManageCatalog && <form className="series-create-form" onSubmit={create}>
      <label><span>Tipo de documento</span><select value={type} onChange={(event) => setType(event.target.value)}><option value="pedido_venta">Pedido de venta</option><option value="cotizacion_venta">Cotización de venta</option><option value="nota_venta">Nota de venta interna</option></select></label>
      <label><span>Código de serie</span><input value={code} onChange={(event) => setCode(event.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12))} required maxLength="12" placeholder="Ej. PV02" /></label>
      <label><span>Dígitos</span><input type="number" min="1" max="18" value={length} onChange={(event) => setLength(event.target.value)} required /></label>
      <label className="series-default-check"><input type="checkbox" checked={makeDefault} onChange={(event) => setMakeDefault(event.target.checked)} /><span>Predeterminada</span></label>
      <button className="primary-button" disabled={busy || loading || !code.trim()}>{busy ? 'Guardando…' : 'Crear serie'}</button>
    </form>}
    {error && (failedLoadToken === token || catalogLoaded) && <div className="empty-state error-state" role="alert" aria-live="assertive"><p>{error}</p><button className="secondary-button" onClick={retryLoad} disabled={loading}>Reintentar</button></div>}
    {!catalogLoaded && loadingCatalog ? <div className="table-loading" role="status"><span className="spinner" /> Cargando series…</div>
      : !catalogLoaded ? <p className="permission-footnote">La administración permanece bloqueada hasta consultar las series actuales.</p>
      : loading ? <div className="table-loading" role="status"><span className="spinner" /> Actualizando series…</div>
        : series.length === 0 ? <div className="empty-state"><strong>Aún no hay series configuradas</strong><p>La primera serie creada para cada tipo queda como predeterminada.</p></div>
          : <div className="table-scroll"><table><caption className="sr-only">Series de numeración de documentos de venta</caption><thead><tr><th>Documento</th><th>Serie</th><th>Último correlativo</th><th>Dígitos</th><th>Estado</th>{canManageCatalog && <th>Acciones</th>}</tr></thead><tbody>
            {series.map((row) => <tr key={row.id}><td>{tipoNombre(row.tipo_documento)}</td><td><strong>{row.codigo_serie}</strong></td><td>{row.ultimo_correlativo}</td><td>{canManageCatalog ? <div className="series-length-control"><input type="number" min="1" max="18" aria-label={`Dígitos para ${row.codigo_serie}`} value={lengths[row.id] ?? row.longitud_correlativo} onChange={(event) => setLengths((current) => ({ ...current, [row.id]: event.target.value }))} /><BotonAccion icono="guardar" etiqueta="Guardar dígitos" ariaLabel={'Guardar dígitos de serie ' + row.codigo_serie} disabled={busy || Number(lengths[row.id] ?? row.longitud_correlativo) === Number(row.longitud_correlativo)} onClick={() => update(row, { longitud_correlativo: Number(lengths[row.id]) })} /></div> : row.longitud_correlativo}</td><td><span className={`status-pill ${row.activo ? 'status-active' : 'status-inactive'}`}>{row.predeterminada ? 'Predeterminada' : row.activo ? 'Activa' : 'Inactiva'}</span></td>{canManageCatalog && <td><div className="row-actions">{!row.predeterminada && row.activo && <BotonAccion icono="predeterminar" etiqueta="Usar por defecto" ariaLabel={'Usar por defecto la serie ' + row.codigo_serie} disabled={busy} onClick={() => update(row, { predeterminada: true })} />}{row.activo && !row.predeterminada && <BotonAccion icono="anular" etiqueta="Desactivar" danger ariaLabel={'Desactivar serie ' + row.codigo_serie} disabled={busy} onClick={() => update(row, { activo: false })} />}{!row.activo && <BotonAccion icono="habilitar" etiqueta="Activar" ariaLabel={'Activar serie ' + row.codigo_serie} disabled={busy} onClick={() => update(row, { activo: true })} />}</div></td>}</tr>)}
          </tbody></table></div>}
  </section>;
}

function CotizacionDetailModal({ quote, token, zonaHoraria, onClose, onConvert }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => {
    let live = true;
    apiRequest(`/cotizaciones/${quote.id}`, { token })
      .then((result) => { if (live) setDetail(result?.cotizacion ?? null); })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [quote.id, token]);
  const statusClass = detail?.estado === 'aceptada' ? 'badge-positive' : detail?.estado === 'convertida' ? 'badge-system' : detail?.estado === 'rechazada' || detail?.estado === 'anulada' ? 'badge-neutral' : 'badge-neutral';
  return <div className="modal-backdrop print-document-backdrop"><section className="modal-card quote-detail-modal print-document" role="dialog" aria-modal="true" aria-labelledby="quote-detail-title"><header className="modal-head"><div><span className="eyebrow">DETALLE DE COTIZACIÓN</span><h2 id="quote-detail-title">{detail?.numero || quote.numero}</h2></div><ModalMaximizeButton /><button className="icon-button print-screen-only" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error print-screen-only" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {!detail ? !error && <div className="table-loading"><span className="spinner" /> Cargando cotización…</div> : <>
      <div className="print-only document-print-banner"><span>COTIZACIÓN COMERCIAL · NO FISCAL</span><strong>No genera una cuenta por cobrar ni sustituye un comprobante fiscal.</strong></div><div className="quote-detail-summary">
        <div><small>Cliente</small><strong>{detail.cliente?.razon_social || '—'}</strong></div>
        <div><small>Fecha</small><strong>{detail.fecha}</strong></div>
       <div><small>Vigencia</small><strong>{detail.vigente_hasta}</strong></div>
        <div><small>Estado</small><strong><span className={`badge ${statusClass}`}>{detail.estado}</span></strong></div>
        <div><small>Moneda</small><strong>{detail.moneda}</strong></div>
        <div><small>Tipo de cambio</small><strong>{detail.tipo_cambio || '—'}</strong></div>
        <div><small>Lista de precios</small><strong>{detail.lista_precio?.nombre || 'Precio de catálogo'}</strong></div>
        <div><small>Elaborada por</small><strong>{detail.solicitante?.name || '—'}</strong></div>
        {detail.aceptante && <div><small>Respuesta registrada por</small><strong>{detail.aceptante.name}</strong></div>}
        {detail.pedido_venta && <div><small>Pedido asociado</small><strong>{detail.pedido_venta.numero}</strong></div>}
      </div>
      {['borrador', 'aceptada'].includes(detail.estado) && !cotizacionVigente(detail, zonaHoraria) && <div className="inline-info quote-expired-note">Esta cotización venció. La API no permite aceptarla ni convertirla.</div>}
      <DetalleVentaSnapshot detalles={detail.detalles ?? []} />
      <TotalesVentaSnapshot documento={detail} />
      <ProgramacionPagoSnapshot documento={detail} />
      {detail.observacion && <div className="quote-observation"><small>Observación</small><p>{detail.observacion}</p></div>}
      <div className="form-actions print-screen-only"><button type="button" className="secondary-button" onClick={() => window.print()}>Imprimir cotización</button><button className="secondary-button" onClick={onClose}>Cerrar</button>{onConvert && <button className="primary-button" onClick={onConvert}>Convertir a pedido</button>}</div>
    </>}
  </section></div>;
}

function NotaVentaDetailModal({ note, token, onClose }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => {
    let live = true;
    apiRequest(`/notas-venta/${note.id}`, { token })
      .then((result) => { if (live) setDetail(result?.nota_venta ?? null); })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [note.id, token]);

  const pedido = detail?.pedido;
  return <div className="modal-backdrop print-document-backdrop"><section className="modal-card quote-detail-modal print-document" role="dialog" aria-modal="true" aria-labelledby="nota-venta-title"><header className="modal-head"><div><span className="eyebrow">NOTA INTERNA · NO FISCAL</span><h2 id="nota-venta-title">{detail?.numero || note.numero}</h2></div><ModalMaximizeButton /><button className="icon-button print-screen-only" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error print-screen-only" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {!detail ? !error && <div className="table-loading"><span className="spinner" /> Cargando nota de venta…</div> : <>
      <div className="print-only document-print-banner"><span>NOTA DE VENTA INTERNA · NO FISCAL</span><strong>No sustituye comprobante fiscal ni genera deuda o movimientos de inventario.</strong></div><div className="inline-info">Se emitió al completar el pedido. Este documento interno no genera efectos fiscales, cobros ni movimientos de inventario.</div>
      <div className="quote-detail-summary">
        <div><small>Cliente</small><strong>{pedido?.cliente?.razon_social || '—'}</strong></div>
        <div><small>Pedido asociado</small><strong>{pedido?.numero || '—'}</strong></div>
        <div><small>Emitida</small><strong>{detail.emitida_at || '—'}</strong></div>
        <div><small>Serie</small><strong>{detail.serie_documento?.codigo_serie || '—'}</strong></div>
        <div><small>Moneda</small><strong>{pedido?.moneda || '—'}</strong></div>
        <div><small>Tipo de cambio</small><strong>{pedido?.tipo_cambio || '—'}</strong></div>
        <div><small>Emitida por</small><strong>{detail.usuario_emite?.name || '—'}</strong></div>
        <div><small>Estado del pedido</small><strong>{pedido?.estado || '—'}</strong></div>
      </div>
      <DetalleVentaSnapshot detalles={pedido?.detalles ?? []} />
      <TotalesVentaSnapshot documento={pedido ?? {}} />
      <ProgramacionPagoSnapshot documento={pedido ?? {}} />
      {pedido?.observacion && <div className="quote-observation"><small>Observación</small><p>{pedido.observacion}</p></div>}
      <div className="form-actions print-screen-only"><button type="button" className="secondary-button" onClick={() => window.print()}>Imprimir nota</button><button className="secondary-button" onClick={onClose}>Cerrar</button></div>
    </>}
  </section></div>;
}

function NotaCreditoVentaDetailModal({ note, token, onClose }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => {
    let live = true;
    apiRequest(`/notas-credito-venta/${note.id}`, { token })
      .then((result) => { if (live) setDetail(result?.nota_credito ?? null); })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [note.id, token]);

  return <div className="modal-backdrop print-document-backdrop"><section className="modal-card quote-detail-modal print-document" role="dialog" aria-modal="true" aria-labelledby="credit-note-detail-title"><header className="modal-head"><div><span className="eyebrow">NOTA COMERCIAL · NO FISCAL</span><h2 id="credit-note-detail-title">{detail?.numero || note.numero}</h2></div><ModalMaximizeButton /><button className="icon-button print-screen-only" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error print-screen-only" role="alert"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {!detail ? !error && <div className="table-loading"><span className="spinner" /> Cargando nota de crédito…</div> : <>
      <div className="inline-info">Crédito interno originado por una devolución. No es una nota de crédito fiscal ni sustituye el comprobante electrónico.</div>
      <div className="quote-detail-summary">
        <div><small>Cliente</small><strong>{detail.cliente?.razon_social || '—'}</strong></div>
        <div><small>Fecha</small><strong>{detail.fecha || '—'}</strong></div>
        <div><small>Devolución asociada</small><strong>{detail.devolucion?.numero || `ID ${detail.devolucion_venta_id}`}</strong></div>
        <div><small>Moneda</small><strong>{detail.moneda || '—'}</strong></div>
        <div><small>Estado</small><strong>{detail.reversion ? 'Revertida' : 'Vigente'}</strong></div>
        <div><small>Registrada por</small><strong>{detail.usuario_registra?.name || '—'}</strong></div>
      </div>
      <div className="table-scroll"><table><caption>Detalle de la nota de crédito comercial</caption><thead><tr><th>Código</th><th>Artículo</th><th>Cantidad</th><th>Crédito</th></tr></thead><tbody>{(detail.detalles ?? []).map((linea) => <tr key={linea.id}><td>{linea.codigo_producto}</td><td>{linea.nombre_producto}</td><td>{linea.cantidad}</td><td>{detail.moneda} {importeVisual(linea.importe_total)}</td></tr>)}</tbody></table></div>
      <dl className="quote-credit-totals"><div><dt>Importe de la nota</dt><dd>{detail.moneda} {importeVisual(detail.importe_total)}</dd></div><div><dt>Aplicado a la deuda</dt><dd>{detail.moneda} {importeVisual(detail.importe_aplicado)}</dd></div><div><dt>Saldo disponible</dt><dd>{detail.moneda} {importeVisual(detail.saldo_favor_disponible)}</dd></div></dl>
      <div className="form-actions print-screen-only"><button type="button" className="secondary-button" onClick={() => window.print()}>Imprimir nota interna</button><button className="secondary-button" onClick={onClose}>Cerrar</button></div>
    </>}
  </section></div>;
}

function CompraDetailModal({ order, token, company, permissions, canViewReturns, canRegisterReturns, canRevertReturns, onClose, onNotice }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => {
    let live = true;
    apiRequest(`/compras/${order.id}`, { token })
      .then((result) => { if (live) setDetail(result?.compra ?? null); })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [order.id, token]);

  return <div className="modal-backdrop print-document-backdrop"><section className="modal-card quote-detail-modal print-document" role="dialog" aria-modal="true" aria-labelledby="purchase-detail-title"><header className="modal-head"><div><span className="eyebrow">DETALLE DE ORDEN DE COMPRA</span><h2 id="purchase-detail-title">{detail?.numero || order.numero}</h2></div><ModalMaximizeButton /><button className="icon-button print-screen-only" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error print-screen-only" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {!detail ? !error && <div className="table-loading"><span className="spinner" /> Cargando orden de compra…</div> : <>
      <div className="print-only document-print-banner"><span>ORDEN DE COMPRA · DOCUMENTO INTERNO</span><strong>No es factura de proveedor, comprobante fiscal ni genera cuenta por pagar.</strong></div><div className="quote-detail-summary">
        <div><small>Proveedor</small><strong>{detail.proveedor?.razon_social || '—'}</strong></div>
        <div><small>Fecha</small><strong>{detail.fecha}</strong></div>
        <div><small>Estado</small><strong><span className="badge badge-neutral">{detail.estado}</span></strong></div>
        <div><small>Elaborada por</small><strong>{detail.solicitante?.name || '—'}</strong></div>
        {detail.aprobador && <div><small>Aprobada por</small><strong>{detail.aprobador.name}</strong></div>}
      </div>
      <div className="quote-detail-lines"><strong>Productos solicitados</strong><div className="table-scroll"><table><caption className="sr-only">Productos solicitados en la orden de compra</caption><thead><tr><th>Código</th><th>Producto</th><th>Cantidad</th><th>Recibido</th><th>Precio unitario</th></tr></thead><tbody>
        {(detail.detalles ?? []).map((line) => <tr key={line.id}><td>{line.producto?.codigo || '—'}</td><td>{line.producto?.nombre || line.nombre_producto || 'Producto'}</td><td>{line.cantidad}</td><td>{line.cantidad_recibida ?? '0'}</td><td>{line.precio_unitario}</td></tr>)}
        {(detail.detalles ?? []).length === 0 && <tr><td colSpan="5">Sin productos registrados.</td></tr>}
      </tbody></table></div></div>
      {(canViewReturns || canRegisterReturns || canRevertReturns) && <section className="return-origins-section print-screen-only"><header className="return-section-heading"><div><strong>Recepciones y devoluciones a proveedor</strong><small>Las devoluciones descuentan existencias y se registran como movimientos inmutables.</small></div></header>
        {(detail.recepciones ?? []).length ? (detail.recepciones ?? []).map((receipt) => <ReturnOriginPanel key={receipt.id} type="compra" documentId={detail.id} origin={receipt} sourceLines={purchaseReceiptLines(receipt, detail)} canView={canViewReturns} canRegister={canRegisterReturns} canRevert={canRevertReturns} canSelectLots={permissions?.includes('inventario.lotes.seleccion_manual')} token={token} company={company} onNotice={onNotice} />)
          : <p className="muted return-empty">La orden todavía no tiene recepciones; no hay cantidades que se puedan devolver.</p>}
        {!canViewReturns && canRegisterReturns && <p className="permission-footnote">Para calcular el saldo disponible también se requiere compras.devoluciones.ver. Solicita ese permiso para registrar devoluciones desde esta pantalla.</p>}
        {!canViewReturns && canRevertReturns && <p className="permission-footnote">Para consultar las devoluciones que pueden revertirse se requiere compras.devoluciones.ver.</p>}
      </section>}
      {detail.observacion && <div className="quote-observation"><small>Observación</small><p>{detail.observacion}</p></div>}
      <div className="form-actions print-screen-only"><button type="button" className="secondary-button" onClick={() => window.print()}>Imprimir orden de compra</button><button className="secondary-button" onClick={onClose}>Cerrar</button></div>
    </>}
  </section></div>;
}

function purchaseReceiptLines(receipt, purchase) {
  const orderLines = new Map((purchase.detalles ?? []).map((line) => [Number(line.id), line]));
  return (receipt.detalles ?? []).flatMap((received) => {
    const orderLine = orderLines.get(Number(received.compra_detalle_id));
    const productType = orderLine?.producto?.tipo ?? orderLine?.tipo_producto;
    if (productType && productType !== 'producto') return [];
    const productoId = Number(orderLine?.producto_id ?? orderLine?.producto?.id);
    const movimiento = (received.operacion_inventario?.movimientos ?? []).find((row) => Number(row.producto_id) === productoId);
    return [{
      id: received.id,
      cantidad: received.cantidad,
      nombre: orderLine?.producto?.nombre || orderLine?.nombre_producto || 'Producto',
      codigo: orderLine?.producto?.codigo || orderLine?.codigo_producto || '',
      producto_id: productoId,
      movimiento_id: movimiento?.id,
      controla_lotes: Boolean(orderLine?.producto?.controla_lotes),
      controla_series: Boolean(orderLine?.producto?.controla_series),
    }];
  });
}

function salesDispatchLines(dispatch, sale) {
  const orderLines = new Map((sale.detalles ?? []).map((line) => [Number(line.id), line]));
  return (dispatch.detalles ?? []).flatMap((shipped) => {
    const orderLine = orderLines.get(Number(shipped.pedido_venta_detalle_id));
    if (orderLine?.tipo_producto !== 'producto') return [];
    const productoId = Number(orderLine?.producto_id ?? orderLine?.producto?.id);
    const movimiento = (shipped.operacion_inventario?.movimientos ?? []).find((row) => Number(row.producto_id) === productoId);
    return [{
      id: shipped.id,
      cantidad: shipped.cantidad,
      cantidad_cobrable: shipped.cantidad_cobrable ?? shipped.cantidad,
      cantidad_bonificada: shipped.cantidad_bonificada ?? '0',
      nombre: orderLine.nombre_producto || orderLine.producto?.nombre || 'Producto',
      codigo: orderLine.codigo_producto || orderLine.producto?.codigo || '',
      producto_id: productoId,
      movimiento_id: movimiento?.id,
      controla_lotes: Boolean(orderLine.producto?.controla_lotes),
      controla_series: Boolean(orderLine.producto?.controla_series),
    }];
  });
}

async function loadAllReturns(endpoint, token) {
  const first = await apiRequest(endpoint, { token });
  const firstRows = collectionFrom(first, 'devoluciones');
  const pageInfo = paginationFrom(first, 'devoluciones');
  const lastPage = Number(pageInfo?.last_page ?? 1);
  if (lastPage <= 1) return firstRows;
  const pages = await Promise.all(Array.from({ length: lastPage - 1 }, (_, index) =>
    apiRequest(`${endpoint}${endpoint.includes('?') ? '&' : '?'}page=${index + 2}`, { token }),
  ));
  return [...firstRows, ...pages.flatMap((page) => collectionFrom(page, 'devoluciones'))];
}

function ReturnOriginPanel({ type, documentId, origin, sourceLines, canView, canRegister, canRevert, canIssueCredit = false, canReverseCredit = false, canSelectLots = false, token, company, onNotice }) {
  const isPurchase = type === 'compra';
  const endpoint = isPurchase
    ? `/compras/${documentId}/recepciones/${origin.id}/devoluciones`
    : `/ventas/${documentId}/despachos/${origin.id}/devoluciones`;
  const originDetailField = isPurchase ? 'recepcion_compra_detalle_id' : 'despacho_venta_detalle_id';
  const [returns, setReturns] = useState([]);
  const [loading, setLoading] = useState(Boolean(canView));
  const [error, setError] = useState('');
  const [formOpen, setFormOpen] = useState(false);
  const [date, setDate] = useState(() => fechaISOEnZona(new Date(), company.zona_horaria));
  const [observation, setObservation] = useState('');
  const [quantities, setQuantities] = useState({});
  const [bonifiedQuantities, setBonifiedQuantities] = useState({});
  const [trazabilidadOrigen, setTrazabilidadOrigen] = useState({});
  const [cargandoTrazabilidadOrigen, setCargandoTrazabilidadOrigen] = useState(false);
  const [errorTrazabilidadOrigen, setErrorTrazabilidadOrigen] = useState('');
  const [lotesDevolver, setLotesDevolver] = useState({});
  const [seriesDevolver, setSeriesDevolver] = useState({});
  const [motivosLote, setMotivosLote] = useState({});
  const [busy, setBusy] = useState(false);
  const [reversingId, setReversingId] = useState(null);
  const [reversalErrors, setReversalErrors] = useState({});
  const [creditErrors, setCreditErrors] = useState({});
  const [creditBusyId, setCreditBusyId] = useState(null);
  const [reloadKey, setReloadKey] = useState(0);
  const historyRequestId = useRef(0);
  const idempotencyKey = useRef(null);
  const reversalKeys = useRef(new Map());
  const creditKeys = useRef(new Map());
  const creditReversalKeys = useRef(new Map());

  const loadHistory = useCallback(async () => {
    if (!canView) return;
    const requestId = ++historyRequestId.current;
    setLoading(true);
    setError('');
    try {
      const history = await loadAllReturns(endpoint, token);
      if (requestId === historyRequestId.current) setReturns(history);
    } catch (requestError) {
      if (requestId === historyRequestId.current) setError(requestError.message);
    } finally {
      if (requestId === historyRequestId.current) setLoading(false);
    }
  }, [canView, endpoint, token]);

  useEffect(() => {
    loadHistory();
    return () => { historyRequestId.current += 1; };
  }, [loadHistory, reloadKey]);

  const sourceById = new Map(sourceLines.map((line) => [String(line.id), line]));
  const returnedById = new Map();
  const returnedBonifiedById = new Map();
  for (const entry of returns) {
    if (entry.reversion) continue;
    for (const line of entry.detalles ?? []) {
      const sourceId = line[originDetailField] ?? line.detalle_recepcion?.id ?? line.detalle_despacho?.id;
      if (sourceId === undefined || sourceId === null) continue;
      const key = String(sourceId);
      returnedById.set(key, (returnedById.get(key) ?? 0n) + quantityUnits(line.cantidad));
      returnedBonifiedById.set(key, (returnedBonifiedById.get(key) ?? 0n) + quantityUnits(line.cantidad_bonificada ?? '0'));
    }
  }
  const balances = sourceLines.map((line) => {
    const received = quantityUnits(line.cantidad);
    const returned = returnedById.get(String(line.id)) ?? 0n;
    const bonifiedReceived = isPurchase ? 0n : quantityUnits(line.cantidad_bonificada ?? '0');
    const chargeableReceived = isPurchase ? received : quantityUnits(line.cantidad_cobrable ?? String(line.cantidad));
    const bonifiedReturned = returnedBonifiedById.get(String(line.id)) ?? 0n;
    const chargeableReturned = returned > bonifiedReturned ? returned - bonifiedReturned : 0n;
    return {
      ...line,
      received,
      returned,
      available: received > returned ? received - returned : 0n,
      chargeableReceived,
      bonifiedReceived,
      chargeableAvailable: chargeableReceived > chargeableReturned ? chargeableReceived - chargeableReturned : 0n,
      bonifiedAvailable: bonifiedReceived > bonifiedReturned ? bonifiedReceived - bonifiedReturned : 0n,
    };
  });
  const hasAvailable = balances.some((line) => line.available > 0n);

  function resetIdempotencyKeyAfterEdit() {
    if (idempotencyKey.current) idempotencyKey.current = null;
  }

  async function cargarTrazabilidadDeOrigen() {
    const lineasTrazables = sourceLines.filter((line) => line.controla_lotes || line.controla_series);
    if (!lineasTrazables.length) return;
    if (lineasTrazables.some((line) => !line.movimiento_id)) {
      setErrorTrazabilidadOrigen('El historial del documento no contiene el movimiento original necesario para identificar lotes o series.');
      return;
    }
    setCargandoTrazabilidadOrigen(true);
    setErrorTrazabilidadOrigen('');
    try {
      const registros = await Promise.all(lineasTrazables.map((line) => apiRequest(`/inventario/movimientos/${line.movimiento_id}/trazabilidad`, { token })));
      setTrazabilidadOrigen(Object.fromEntries(lineasTrazables.map((line, index) => [line.id, registros[index]])));
    } catch (requestError) {
      setErrorTrazabilidadOrigen(requestError.message);
    } finally {
      setCargandoTrazabilidadOrigen(false);
    }
  }

  function cambiarEstadoFormularioDevolucion() {
    if (formOpen) {
      setFormOpen(false);
      return;
    }
    setFormOpen(true);
    cargarTrazabilidadDeOrigen();
  }

  async function submit(event) {
    event.preventDefault();
    setError('');
    const selected = balances.filter((line) => quantities[line.id] !== undefined && quantities[line.id] !== '');
    if (!selected.length) {
      setError('Ingresa una cantidad mayor que cero para al menos una línea.');
      return;
    }
    for (const line of selected) {
      const raw = String(quantities[line.id]).trim();
      if (!validPositiveQuantity(raw)) {
        setError(`Ingresa una cantidad positiva válida para ${line.nombre}.`);
        return;
      }
      if (quantityUnits(raw) > line.available) {
        setError(`La cantidad de ${line.nombre} supera el saldo disponible de ${formatQuantityUnits(line.available)}.`);
        return;
      }
      if (!isPurchase) {
        const rawBonificada = String(bonifiedQuantities[line.id] ?? '0').trim();
        if (!quantityPattern.test(rawBonificada)) {
          setError(`La cantidad bonificada devuelta de ${line.nombre} debe ser cero o una cantidad decimal válida.`);
          return;
        }
        const bonificada = quantityUnits(rawBonificada);
        const cobrable = quantityUnits(raw) - bonificada;
        if (bonificada > line.bonifiedAvailable || cobrable < 0n || cobrable > line.chargeableAvailable) {
          setError(`La devolución de ${line.nombre} supera el saldo cobrable o bonificado disponible.`);
          return;
        }
      }
    }

    const detalles = [];
    for (const line of selected) {
      const detalle = {
        detalle_origen_id: Number(line.id),
        cantidad: String(quantities[line.id]).trim(),
        ...(!isPurchase ? { cantidad_bonificada: String(bonifiedQuantities[line.id] ?? '0').trim() } : {}),
      };
      const traza = trazabilidadOrigen[line.id];
      const sentidoOrigen = isPurchase ? 'entrada' : 'salida';
      const lotesOrigen = (traza?.lotes ?? []).filter((fila) => fila.sentido === sentidoOrigen);
      if (line.controla_lotes || line.controla_series) {
        if (cargandoTrazabilidadOrigen || !traza) {
          setError('Espera a que se consulte la trazabilidad original antes de registrar la devolución.');
          return;
        }
      }
      if (line.controla_lotes && lotesOrigen.length === 0) {
        setError(`No existe asignación original de lotes para ${line.nombre}; la devolución queda bloqueada para conservar la trazabilidad.`);
        return;
      }
      const lotesElegidos = Object.entries(lotesDevolver[line.id] ?? {})
        .filter(([, cantidad]) => cantidad !== undefined && String(cantidad).trim() !== '')
        .map(([loteId, cantidad]) => ({ lote_id: Number(loteId), cantidad: String(cantidad).trim() }));
      if (lotesElegidos.length) {
        if (!canSelectLots) {
          setError('Se requiere inventario.lotes.seleccion_manual para identificar manualmente los lotes de esta devolución.');
          return;
        }
        if (lotesElegidos.some((fila) => !validPositiveQuantity(fila.cantidad))) {
          setError(`Indica cantidades positivas para los lotes de ${line.nombre}.`);
          return;
        }
        const sumaLotes = lotesElegidos.reduce((total, fila) => total + quantityUnits(fila.cantidad), 0n);
        if (sumaLotes !== quantityUnits(detalle.cantidad)) {
          setError(`La suma asignada a los lotes de ${line.nombre} debe ser igual a la cantidad que se devuelve.`);
          return;
        }
        if (!String(motivosLote[line.id] ?? '').trim()) {
          setError(`Indica el motivo de la selección manual de lotes para ${line.nombre}.`);
          return;
        }
        detalle.lotes = lotesElegidos;
        detalle.motivo_seleccion_lote = String(motivosLote[line.id]).trim();
      } else if (line.controla_lotes && lotesOrigen.length > 1) {
        setError(`${line.nombre} procede de varios lotes. Un usuario con inventario.lotes.seleccion_manual debe distribuir la cantidad entre los lotes de origen.`);
        return;
      }

      if (line.controla_series) {
        const series = (seriesDevolver[line.id] ?? []).map(Number);
        const unidades = quantityUnits(detalle.cantidad);
        if (unidades % 1000000n !== 0n || BigInt(series.length) !== unidades / 1000000n) {
          setError(`Selecciona una serie de origen por cada unidad entera que se devuelve de ${line.nombre}.`);
          return;
        }
        detalle.series = series;
      }
      detalles.push(detalle);
    }

    let key = idempotencyKey.current;
    if (!key) {
      try {
        key = globalThis.crypto.randomUUID();
      } catch {
        setError('El navegador no pudo generar una clave segura para registrar la devolución.');
        return;
      }
      idempotencyKey.current = key;
    }

    setBusy(true);
    try {
      const response = await apiRequest(endpoint, {
        token,
        method: 'POST',
        body: {
          clave_idempotencia: key,
          fecha: date,
          ...(observation.trim() ? { observacion: observation.trim() } : {}),
          detalles,
        },
      });
      if (response?.devolucion?.id) {
        setReturns((current) => [
          response.devolucion,
          ...current.filter((entry) => Number(entry.id) !== Number(response.devolucion.id)),
        ]);
      }
      onNotice({ type: 'success', text: response?.message || `Devolución ${response?.devolucion?.numero || ''} registrada.` });
      setFormOpen(false);
      setQuantities({});
      setBonifiedQuantities({});
      setLotesDevolver({});
      setSeriesDevolver({});
      setMotivosLote({});
      setObservation('');
      idempotencyKey.current = null;
      setLoading(true);
      setReloadKey((current) => current + 1);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  async function reverseReturn(entry) {
    if (!canRevert || entry.reversion || (!isPurchase && entry.nota_credito_venta && !entry.nota_credito_venta.reversion)) return;
    const warning = isPurchase
      ? `¿Revertir la devolución ${entry.numero}? Se reingresarán al inventario los productos que se habían devuelto al proveedor.`
      : `¿Revertir la devolución ${entry.numero}? Se retirarán del inventario los productos repuestos al cliente. Se requiere saldo suficiente en el almacén original.`;
    if (!window.confirm(warning)) return;

    let key = reversalKeys.current.get(entry.id);
    if (!key) {
      try {
        key = globalThis.crypto.randomUUID();
      } catch {
        setReversalErrors((current) => ({ ...current, [entry.id]: 'El navegador no pudo generar una clave segura para la reversión.' }));
        return;
      }
      reversalKeys.current.set(entry.id, key);
    }

    setReversingId(entry.id);
    setReversalErrors((current) => ({ ...current, [entry.id]: '' }));
    try {
      const result = await apiRequest(`${endpoint}/${entry.id}/revertir`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: key },
      });
      reversalKeys.current.delete(entry.id);
      onNotice({ type: 'success', text: result?.message || `Reversión ${result?.reversion?.numero || ''} registrada.` });
      setReloadKey((current) => current + 1);
    } catch (requestError) {
      const message = requestError.status === 409 && /saldo suficiente|existencias negativas|stock/i.test(requestError.message)
        ? 'No se pudo revertir la devolución porque ya no hay stock suficiente en el almacén original. Repón las existencias o revisa los movimientos antes de volver a intentarlo.'
        : requestError.message;
      setReversalErrors((current) => ({ ...current, [entry.id]: message }));
    } finally {
      setReversingId(null);
    }
  }

  async function issueCreditNote(entry) {
    if (isPurchase || !canIssueCredit || entry.reversion || entry.nota_credito_venta || creditBusyId !== null) return;
    if (!window.confirm(`Emitir una nota de crédito comercial no fiscal por la devolución ${entry.numero}? Se acreditarán únicamente unidades facturadas antes de registrar esta devolución; cualquier excedente quedará como saldo a favor.`)) return;
    let key = creditKeys.current.get(entry.id);
    if (!key) {
      try { key = globalThis.crypto.randomUUID(); }
      catch { setCreditErrors((current) => ({ ...current, [entry.id]: 'El navegador no pudo generar una clave segura para la nota de crédito.' })); return; }
      creditKeys.current.set(entry.id, key);
    }
    setCreditBusyId(entry.id);
    setCreditErrors((current) => ({ ...current, [entry.id]: '' }));
    try {
      const result = await apiRequest(`/devoluciones-venta/${entry.id}/nota-credito`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: key, fecha: fechaISOEnZona(new Date(), company.zona_horaria), motivo: `Crédito comercial por devolución ${entry.numero}` },
      });
      creditKeys.current.delete(entry.id);
      onNotice({ type: 'success', text: result?.message || `Nota de crédito ${result?.nota_credito?.numero || ''} emitida.` });
      setReloadKey((current) => current + 1);
    } catch (requestError) {
      setCreditErrors((current) => ({ ...current, [entry.id]: requestError.message }));
    } finally { setCreditBusyId(null); }
  }

  async function reverseCreditNote(entry) {
    const note = entry.nota_credito_venta;
    if (isPurchase || !canReverseCredit || !note || note.reversion || creditBusyId !== null) return;
    const motivo = window.prompt(`Motivo para revertir la nota de crédito ${note.numero}:`, 'Corrección documental');
    if (motivo === null) return;
    if (motivo.trim().length < 5) {
      setCreditErrors((current) => ({ ...current, [entry.id]: 'El motivo debe tener al menos cinco caracteres.' }));
      return;
    }
    let key = creditReversalKeys.current.get(entry.id);
    if (!key) {
      try { key = globalThis.crypto.randomUUID(); }
      catch { setCreditErrors((current) => ({ ...current, [entry.id]: 'El navegador no pudo generar una clave segura para la reversión.' })); return; }
      creditReversalKeys.current.set(entry.id, key);
    }
    setCreditBusyId(entry.id);
    setCreditErrors((current) => ({ ...current, [entry.id]: '' }));
    try {
      const result = await apiRequest(`/notas-credito-venta/${note.id}/revertir`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: key, fecha: fechaISOEnZona(new Date(), company.zona_horaria), motivo: motivo.trim() },
      });
      creditReversalKeys.current.delete(entry.id);
      onNotice({ type: 'success', text: result?.message || `Nota de crédito ${note.numero} revertida.` });
      setReloadKey((current) => current + 1);
    } catch (requestError) {
      setCreditErrors((current) => ({ ...current, [entry.id]: requestError.message }));
    } finally { setCreditBusyId(null); }
  }

  return <article className="return-origin-card">
    <header className="return-origin-heading"><div><strong>{isPurchase ? 'Recepción' : 'Despacho'} {origin.numero}</strong><small>{origin.fecha} · Almacén: {origin.almacen?.nombre || '—'}</small></div>
      {canRegister && canView && !loading && !error && hasAvailable && <button type="button" className="secondary-button return-start-button" onClick={cambiarEstadoFormularioDevolucion}>{formOpen ? 'Cerrar formulario' : 'Registrar devolución'}</button>}
    </header>
    {error && <div className="notice error return-error" role="alert" aria-live="assertive" aria-atomic="true"><span>!</span><p>{error}</p><button type="button" className="text-button" onClick={() => setReloadKey((current) => current + 1)}>Reintentar historial</button></div>}
    {canView && <>
      <div className="table-scroll return-source-scroll"><table className="return-source-table"><caption className="sr-only">Cantidades recibidas, devueltas y disponibles para devolución</caption><thead><tr><th>Producto recibido</th><th>Recibido / despachado</th><th>Devuelto</th><th>Disponible</th></tr></thead><tbody>
        {balances.map((line) => <tr key={line.id}><td>{line.codigo ? `${line.codigo} — ` : ''}{line.nombre}</td><td>{formatQuantityUnits(line.received)}</td><td>{formatQuantityUnits(line.returned)}</td><td><strong>{formatQuantityUnits(line.available)}</strong></td></tr>)}
        {!balances.length && <tr><td colSpan="4">Este movimiento no contiene líneas de productos inventariables.</td></tr>}
      </tbody></table></div>
      {loading && <div className="table-loading return-loading"><span className="spinner" /> Consultando historial de devoluciones…</div>}
      {formOpen && canRegister && !loading && !error && <form className="stack-form return-form" onSubmit={submit}>
        <div className="form-row"><Field label="Fecha de devolución" required><input type="date" value={date} onChange={(event) => { resetIdempotencyKeyAfterEdit(); setDate(event.target.value); }} required disabled={busy} /></Field><Field label="Observación (opcional)"><input value={observation} onChange={(event) => { resetIdempotencyKeyAfterEdit(); setObservation(event.target.value); }} maxLength="5000" disabled={busy} /></Field></div>
        <div className="return-entry-list"><div className="return-entry-row return-entry-head"><span>Producto</span><span>Disponible</span><span>Cantidad a devolver</span></div>
          {balances.filter((line) => line.available > 0n).map((line) => <div className="return-entry-row" key={line.id}><span>{line.codigo ? `${line.codigo} — ` : ''}{line.nombre}</span><span>{formatQuantityUnits(line.available)}</span><input aria-label={`Cantidad a devolver de ${line.nombre}`} inputMode="decimal" value={quantities[line.id] ?? ''} onChange={(event) => { resetIdempotencyKeyAfterEdit(); setQuantities((current) => ({ ...current, [line.id]: event.target.value })); }} placeholder="0" disabled={busy} /></div>)}
        </div>
        {!isPurchase && <div className="return-bonus-entry-list"><strong>Cantidad bonificada que se devuelve</strong><small>Solo las unidades cobrables previamente facturadas podrán acreditarse; la devolución de unidades gratuitas no genera crédito.</small>{balances.filter((line) => line.available > 0n).map((line) => <label className="return-bonus-entry-row" key={`bonus-${line.id}`}><span>{line.codigo ? `${line.codigo} — ` : ''}{line.nombre}<small>{formatQuantityUnits(line.chargeableAvailable)} cobrables · {formatQuantityUnits(line.bonifiedAvailable)} bonificadas disponibles</small></span><input aria-label={`Cantidad bonificada devuelta de ${line.nombre}`} inputMode="decimal" value={bonifiedQuantities[line.id] ?? '0'} onChange={(event) => { resetIdempotencyKeyAfterEdit(); setBonifiedQuantities((current) => ({ ...current, [line.id]: event.target.value })); }} placeholder="0" disabled={busy} /></label>)}</div>}
        {cargandoTrazabilidadOrigen && <p className="table-loading" role="status">Consultando lotes y series del movimiento original…</p>}
{errorTrazabilidadOrigen && <div className="notice error" role="alert"><p>{errorTrazabilidadOrigen}</p><button type="button" className="text-button" onClick={cargarTrazabilidadDeOrigen} disabled={cargandoTrazabilidadOrigen}>Reintentar consulta de trazabilidad</button></div>}
{balances.filter((line) => line.available > 0n && (line.controla_lotes || line.controla_series)).map((line) => {
  const traza = trazabilidadOrigen[line.id];
  const sentidoOrigen = isPurchase ? 'entrada' : 'salida';
  const lotesOrigen = (traza?.lotes ?? []).filter((fila) => fila.sentido === sentidoOrigen);
  const seriesOrigen = (traza?.series ?? []).filter((fila) => fila.sentido === sentidoOrigen);
  return <fieldset className="return-trace-fields" key={`traza-${line.id}`} disabled={busy || cargandoTrazabilidadOrigen}>
    <legend>Trazabilidad original · {line.nombre}</legend>
    {line.controla_lotes && <>
      <p>La devolución conserva el lote físico del movimiento original.</p>
      {canSelectLots ? lotesOrigen.map((fila) => <label key={fila.lote_id}>Cantidad del lote {fila.lote?.codigo_lote || fila.lote_id} (origen: {fila.cantidad})<input aria-label={`Cantidad a devolver del lote ${fila.lote?.codigo_lote || fila.lote_id} de ${line.nombre}`} inputMode="decimal" value={lotesDevolver[line.id]?.[String(fila.lote_id)] ?? ''} onChange={(event) => {
        resetIdempotencyKeyAfterEdit();
        setLotesDevolver((actual) => ({ ...actual, [line.id]: { ...(actual[line.id] ?? {}), [String(fila.lote_id)]: event.target.value } }));
      }} /></label>) : lotesOrigen.length > 1 ? <p className="permission-footnote">El origen contiene varios lotes. Se requiere inventario.lotes.seleccion_manual para distribuir la devolución.</p> : <p className="muted">El único lote de origen se identificará automáticamente.</p>}
      {canSelectLots && lotesOrigen.length > 0 && <label>Motivo de selección manual<textarea rows="2" value={motivosLote[line.id] ?? ''} onChange={(event) => {
        resetIdempotencyKeyAfterEdit();
        setMotivosLote((actual) => ({ ...actual, [line.id]: event.target.value }));
      }} maxLength="500" /></label>}
    </>}
    {line.controla_series && <label>Series que se devuelven, selecciona una por unidad<select multiple aria-label={`Series a devolver de ${line.nombre}`} value={seriesDevolver[line.id] ?? []} onChange={(event) => {
      resetIdempotencyKeyAfterEdit();
      setSeriesDevolver((actual) => ({ ...actual, [line.id]: Array.from(event.target.selectedOptions, (option) => option.value) }));
    }}>{seriesOrigen.map((fila) => <option key={fila.serie_id} value={fila.serie_id}>{fila.serie?.numero_serie || `Serie ${fila.serie_id}`} · {fila.serie?.lote?.codigo_lote || 'sin lote'}</option>)}</select></label>}
  </fieldset>;
})}
<small className="decimal-note">Puedes devolver una parte o todo el saldo disponible. La API valida por separado el saldo cobrable y bonificado y conserva la trazabilidad de inventario.</small>
        <div className="form-actions"><button type="button" className="secondary-button" onClick={() => setFormOpen(false)} disabled={busy}>Cancelar</button><button className="primary-button" disabled={busy || !hasAvailable || cargandoTrazabilidadOrigen || Boolean(errorTrazabilidadOrigen)}>{busy ? 'Registrando…' : 'Confirmar devolución'}</button></div>
      </form>}
      {!loading && !error && <section className="return-history"><div className="return-history-heading"><strong>Historial</strong><small>{returns.length} devoluciones</small></div>
        {returns.length ? returns.map((entry) => {
          const reversal = entry.reversion;
          const creditoPendienteDeReversion = !isPurchase && entry.nota_credito_venta && !entry.nota_credito_venta.reversion;
          return <article className="return-history-item" key={entry.id}><header><div><strong>{entry.numero}</strong><small>{entry.fecha} · {entry.usuario?.name || 'Usuario'}</small></div>
            {reversal ? <span className="badge badge-neutral return-reversed-badge">Revertida</span> : canRevert && <div className="return-reversal-actions">
              <button type="button" className="action-link danger-link return-reverse-button" onClick={() => reverseReturn(entry)} disabled={reversingId !== null || creditoPendienteDeReversion}>{reversingId === entry.id ? 'Revirtiendo…' : 'Revertir devolución'}</button>
              {creditoPendienteDeReversion && <small className="return-reversal-prerequisite" role="status">Revierte primero la nota de crédito asociada.</small>}
            </div>}
          </header>
          {reversal && <div className="return-reversal-meta"><strong>Reversión {reversal.numero || ''}</strong><span>{formatReturnTimestamp(reversal.created_at || reversal.fecha, company.zona_horaria)}</span>{reversal.usuario?.name && <span>por {reversal.usuario.name}</span>}</div>}
          <div className="return-history-lines">{(entry.detalles ?? []).map((line) => {
            const sourceId = line[originDetailField] ?? line.detalle_recepcion?.id ?? line.detalle_despacho?.id;
            const source = sourceById.get(String(sourceId));
            return <span key={line.id}>{source?.nombre || `Línea ${sourceId ?? ''}`}: {line.cantidad}{!isPurchase && Number(line.cantidad_bonificada ?? 0) > 0 ? ` (${line.cantidad_bonificada} bonificadas)` : ''}</span>;
          })}</div>
          {entry.observacion && <p>{entry.observacion}</p>}
          {!isPurchase && entry.nota_credito_venta && <div className="credit-note-return-summary">
            <div><strong>Nota de crédito {entry.nota_credito_venta.numero}</strong><span>{entry.nota_credito_venta.naturaleza === 'comercial_no_fiscal' ? 'Comercial no fiscal' : entry.nota_credito_venta.naturaleza}</span></div>
            <span>Total: {entry.nota_credito_venta.moneda} {entry.nota_credito_venta.importe_total}</span>
            <span>Aplicado a deuda: {entry.nota_credito_venta.moneda} {entry.nota_credito_venta.importe_aplicado ?? '0.00'}</span>
            <span>Saldo a favor: {entry.nota_credito_venta.moneda} {entry.nota_credito_venta.saldo_favor_disponible ?? '0.00'}</span>
            {entry.nota_credito_venta.reversion
              ? <span className="badge badge-neutral">Crédito revertido</span>
              : canReverseCredit && <button type="button" className="action-link danger-link" onClick={() => reverseCreditNote(entry)} disabled={creditBusyId !== null}>{creditBusyId === entry.id ? 'Revirtiendo crédito…' : 'Revertir nota de crédito'}</button>}
            {!entry.nota_credito_venta.reversion && <small>El saldo a favor puede aplicarse a otra cuenta del mismo cliente y moneda desde Cuentas por cobrar.</small>}
          </div>}
          {!isPurchase && !entry.reversion && !entry.nota_credito_venta && canIssueCredit && <button type="button" className="secondary-button return-credit-button" onClick={() => issueCreditNote(entry)} disabled={creditBusyId !== null}>{creditBusyId === entry.id ? 'Emitiendo crédito…' : 'Emitir crédito comercial'}</button>}
          {creditErrors[entry.id] && <div className="notice error reversal-error" role="alert" aria-live="assertive" aria-atomic="true"><span>!</span><p>{creditErrors[entry.id]}</p><button type="button" className="text-button" onClick={() => entry.nota_credito_venta ? reverseCreditNote(entry) : issueCreditNote(entry)} disabled={creditBusyId !== null}>Reintentar</button></div>}
          {reversalErrors[entry.id] && <div className="notice error reversal-error" role="alert" aria-live="assertive" aria-atomic="true"><span>!</span><p>{reversalErrors[entry.id]}</p><button type="button" className="text-button" onClick={() => reverseReturn(entry)} disabled={reversingId !== null}>Reintentar</button></div>}
        </article>;
        }) : <p className="muted return-empty">No hay devoluciones registradas para este {isPurchase ? 'comprobante de recepción' : 'despacho'}.</p>}
      </section>}
    </>}
  </article>;
}

function PedidoVentaDetailModal({ order, token, company, permissions, canViewReturns, canRegisterReturns, canRevertReturns, canIssueCredit, canReverseCredit, onClose, onViewNota, onNotice }) {
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => {
    let live = true;
    apiRequest(`/ventas/${order.id}`, { token })
      .then((result) => { if (live) setDetail(result?.pedido ?? null); })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [order.id, token]);
  return <div className="modal-backdrop print-document-backdrop"><section className="modal-card quote-detail-modal print-document" role="dialog" aria-modal="true" aria-labelledby="sale-detail-title"><header className="modal-head"><div><span className="eyebrow">DETALLE DE PEDIDO DE VENTA</span><h2 id="sale-detail-title">{detail?.numero || order.numero}</h2></div><ModalMaximizeButton /><button className="icon-button print-screen-only" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error print-screen-only" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {!detail ? !error && <div className="table-loading"><span className="spinner" /> Cargando pedido…</div> : <>
      <div className="print-only document-print-banner"><span>PEDIDO DE VENTA · DOCUMENTO COMERCIAL</span><strong>No es comprobante fiscal y no genera cuenta por cobrar hasta confirmar el documento financiero.</strong></div><div className="quote-detail-summary">
        <div><small>Cliente</small><strong>{detail.cliente?.razon_social || '—'}</strong></div>
        <div><small>Fecha</small><strong>{detail.fecha}</strong></div>
        <div><small>Estado</small><strong><span className="badge badge-neutral">{detail.estado}</span></strong></div>
        <div><small>Moneda</small><strong>{detail.moneda}</strong></div>
        <div><small>Tipo de cambio</small><strong>{detail.tipo_cambio || '—'}</strong></div>
        <div><small>Elaborado por</small><strong>{detail.solicitante?.name || '—'}</strong></div>
        {detail.aprobador && <div><small>Aprobado por</small><strong>{detail.aprobador.name}</strong></div>}
        {detail.cotizacion && <div><small>Cotización origen</small><strong>{detail.cotizacion.numero}</strong></div>}
      </div>
      {detail.nota_venta && <section className="related-sales-note" aria-labelledby="related-sales-note-title">
        <div><span className="eyebrow">DOCUMENTO RELACIONADO · NO FISCAL</span><h3 id="related-sales-note-title">Nota de venta interna {detail.nota_venta.numero}</h3><p>Generada al completar el pedido. No reemplaza una factura o boleta ni crea una cuenta por cobrar.</p></div>
        <button type="button" className="secondary-button" onClick={() => onViewNota?.(detail.nota_venta)}>Ver nota interna</button>
      </section>}      <section className="related-sales-billing" aria-labelledby="related-sales-billing-title">
        <header><div><span className="eyebrow">DOCUMENTOS RELACIONADOS</span><h3 id="related-sales-billing-title">Seguimiento de facturación</h3></div><span className="badge badge-neutral">Comercial · no fiscal</span></header>
        {(detail.documentos_financieros ?? []).length === 0
          ? <p>Aún no hay un documento financiero confirmado. Al facturar, aparecerá aquí sin duplicar las cantidades del pedido.</p>
          : <ul>{detail.documentos_financieros.map((documento) => <li key={documento.id}>
            <div><strong>{documento.numero}</strong><small>{documento.fecha} · {documento.cuenta_por_cobrar ? 'Cuenta por cobrar reconocida' : 'Documento confirmado'}</small></div>
            <strong>{documento.moneda} {importeVisual(documento.total)}</strong>
          </li>)}</ul>}
      </section>      <DetalleVentaSnapshot detalles={detail.detalles ?? []} />
      <TotalesVentaSnapshot documento={detail} />
      <ProgramacionPagoSnapshot documento={detail} />
      {permissions?.includes('inventario.ver') && <ReservasPedidoVentaPanel key={`${detail.id}-${company?.id}-${permissions.filter((permission) => permission.startsWith('inventario.reservas.')).join('|')}`} pedido={detail} token={token} companyId={company?.id} permissions={permissions} />}
      {(canViewReturns || canRegisterReturns || canRevertReturns) && <section className="return-origins-section print-screen-only"><header className="return-section-heading"><div><strong>Despachos y devoluciones de clientes</strong><small>Solo se ofrecen productos despachados; los servicios tienen un flujo distinto.</small></div></header>
        {(detail.despachos ?? []).length ? (detail.despachos ?? []).map((dispatch) => <ReturnOriginPanel key={dispatch.id} type="venta" documentId={detail.id} origin={dispatch} sourceLines={salesDispatchLines(dispatch, detail)} canView={canViewReturns} canRegister={canRegisterReturns} canRevert={canRevertReturns} canIssueCredit={canIssueCredit} canReverseCredit={canReverseCredit} canSelectLots={permissions?.includes('inventario.lotes.seleccion_manual')} token={token} company={company} onNotice={onNotice} />)
          : <p className="muted return-empty">El pedido aún no tiene despachos de productos.</p>}
        {!canViewReturns && canRegisterReturns && <p className="permission-footnote">Para calcular el saldo disponible también se requiere ventas.devoluciones.ver. Solicita ese permiso para registrar devoluciones desde esta pantalla.</p>}
        {!canViewReturns && canRevertReturns && <p className="permission-footnote">Para consultar las devoluciones que pueden revertirse se requiere ventas.devoluciones.ver.</p>}
      </section>}
      {detail.observacion && <div className="quote-observation"><small>Observación</small><p>{detail.observacion}</p></div>}
      <div className="form-actions print-screen-only"><button type="button" className="secondary-button" onClick={() => window.print()}>Imprimir pedido</button><button className="secondary-button" onClick={onClose}>Cerrar</button></div>
    </>}
  </section></div>;
}

function ReservasPedidoVentaPanel({ pedido, token, companyId, permissions }) {
  const puedeCrear = permissions.includes('inventario.reservas.crear');
  const puedeLiberar = permissions.includes('inventario.reservas.liberar');
  const permiteGestionar = ['aprobado', 'despacho_parcial'].includes(pedido.estado);
  const [reservas, setReservas] = useState([]);
  const [disponibilidades, setDisponibilidades] = useState([]);
  const [almacenesCache, setAlmacenesCache] = useState({});
  const [pagina, setPagina] = useState(1);
  const [paginacion, setPaginacion] = useState(null);
  const [cargando, setCargando] = useState(true);
  const [errorCarga, setErrorCarga] = useState('');
  const [errorOperacion, setErrorOperacion] = useState('');
  const [reintento, setReintento] = useState(null);
  const [ocupado, setOcupado] = useState('');
  const [cantidades, setCantidades] = useState({});
  const [almacenesElegidos, setAlmacenesElegidos] = useState({});
  const [motivos, setMotivos] = useState({});
  const clavesReserva = useRef({});
  const clavesLiberacion = useRef({});
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    let vigente = true;
    apiRequest(`/ventas/${pedido.id}/reservas?page=${pagina}`, { token })
      .then((result) => {
        if (!vigente) return;
        setReservas(collectionFrom(result, 'reservas'));
        setDisponibilidades(collectionFrom(result, 'disponibilidades'));
        setPaginacion(paginationFrom(result, 'reservas'));
      })
      .catch((requestError) => { if (vigente) setErrorCarga(requestError.message); })
      .finally(() => { if (vigente) setCargando(false); });
    return () => { vigente = false; };
  }, [pedido.id, pagina, revision, token]);

  const lineasProducto = (pedido.detalles ?? []).filter((detalle) => detalle.tipo_producto === 'producto' && detalle.producto?.controla_existencias !== false);
  const almacenPorId = new Map(Object.entries(almacenesCache));
  const reservasPorDetalle = new Map();
  for (const reserva of reservas) {
    const detalleId = String(reserva.pedido_venta_detalle_id ?? reserva.detalle_id ?? '');
    if (!reservasPorDetalle.has(detalleId)) reservasPorDetalle.set(detalleId, []);
    reservasPorDetalle.get(detalleId).push(reserva);
  }

  function cargarReservas(resolverReintento = false) {
    if (reintento && !resolverReintento) return;
    setPagina(1);
    setCargando(true);
    setErrorCarga('');
    setErrorOperacion('');
    setReintento(null);
    setRevision((current) => current + 1);
  }

  function disponibilidadPara(detalleId, almacenId) {
    return disponibilidades.find((item) => String(item.detalle_id ?? item.pedido_venta_detalle_id) === String(detalleId)
      && String(item.almacen_id) === String(almacenId))?.cantidad_disponible;
  }

  function restablecerClaveReserva(detalleId) {
    delete clavesReserva.current[detalleId];
  }

  function restablecerClaveLiberacion(reservaId) {
    delete clavesLiberacion.current[reservaId];
  }

  async function enviarReserva(detalle, body) {
    const detalleId = String(detalle.id);
    setOcupado(`crear:${detalleId}`);
    try {
      await apiRequest(`/ventas/${pedido.id}/detalles/${detalle.id}/reservas`, {
        token,
        method: 'POST',
        body,
      });
      delete clavesReserva.current[detalleId];
      setCantidades((current) => ({ ...current, [detalleId]: '' }));
      setErrorOperacion('');
      setReintento(null);
      cargarReservas(true);
    } catch (requestError) {
      if (Number(requestError?.status) >= 400 && Number(requestError?.status) < 500) {
        delete clavesReserva.current[detalleId];
        setReintento(null);
      } else {
        setReintento({ tipo: 'crear', detalle, body });
      }
      setErrorOperacion(requestError.message);
    } finally { setOcupado(''); }
  }

  async function crearReserva(event, detalle) {
    event?.preventDefault?.();
    setErrorOperacion('');
    const detalleId = String(detalle.id);
    const almacenId = String(almacenesElegidos[detalleId] ?? '');
    const cantidad = String(cantidades[detalleId] ?? '').trim();
    const disponible = disponibilidadPara(detalle.id, almacenId);
    if (!permiteGestionar || !puedeCrear || !almacenId) {
      setErrorOperacion('Selecciona un almacén activo y vuelve a cargar la disponibilidad antes de reservar.');
      return;
    }
    if (!validPositiveQuantity(cantidad)) {
      setErrorOperacion('La cantidad debe ser positiva y tener como máximo seis decimales.');
      return;
    }
    if (disponible === undefined || !validPositiveQuantity(String(disponible))) {
      setErrorOperacion('La API no devolvió una disponibilidad válida para esta línea y almacén. Vuelve a cargar las reservas.');
      return;
    }
    if (quantityUnits(cantidad) > quantityUnits(disponible)) {
      setErrorOperacion(`La cantidad supera la disponibilidad informada por la API (${formatQuantityUnits(quantityUnits(disponible))}).`);
      return;
    }
    let clave = clavesReserva.current[detalleId];
    if (!clave) {
      try { clave = globalThis.crypto.randomUUID(); }
      catch { setErrorOperacion('No se pudo generar una clave segura para la operación.'); return; }
      clavesReserva.current[detalleId] = clave;
    }
    await enviarReserva(detalle, { almacen_id: Number(almacenId), cantidad, clave_idempotencia: clave });
  }

  async function enviarLiberacion(reserva, body) {
    const reservaId = String(reserva.id);
    setOcupado(`liberar:${reservaId}`);
    try {
      await apiRequest(`/ventas/${pedido.id}/reservas/${reserva.id}/liberar`, {
        token,
        method: 'POST',
        body,
      });
      delete clavesLiberacion.current[reservaId];
      setCantidades((current) => ({ ...current, [`liberar:${reservaId}`]: '' }));
      setMotivos((current) => ({ ...current, [reservaId]: '' }));
      setErrorOperacion('');
      setReintento(null);
      cargarReservas(true);
    } catch (requestError) {
      if (Number(requestError?.status) >= 400 && Number(requestError?.status) < 500) {
        delete clavesLiberacion.current[reservaId];
        setReintento(null);
      } else {
        setReintento({ tipo: 'liberar', reserva, body });
      }
      setErrorOperacion(requestError.message);
    } finally { setOcupado(''); }
  }

  async function liberarReserva(event, reserva) {
    event?.preventDefault?.();
    setErrorOperacion('');
    const reservaId = String(reserva.id);
    const cantidad = String(cantidades[`liberar:${reservaId}`] ?? '').trim();
    const motivo = String(motivos[reservaId] ?? '').trim();
    const pendiente = quantityUnits(reserva.cantidad_reservada ?? 0)
      - quantityUnits(reserva.cantidad_consumida ?? 0)
      - quantityUnits(reserva.cantidad_liberada ?? 0);
    if (!permiteGestionar || !puedeLiberar) {
      setErrorOperacion('No tienes permiso para liberar reservas en este pedido.');
      return;
    }
    if (!validPositiveQuantity(cantidad) || quantityUnits(cantidad) > pendiente) {
      setErrorOperacion(`Indica una cantidad positiva que no supere el saldo reservado (${formatQuantityUnits(pendiente > 0n ? pendiente : 0n)}).`);
      return;
    }
    if (motivo.length < 3 || motivo.length > 500) {
      setErrorOperacion('El motivo es obligatorio y debe tener entre 3 y 500 caracteres.');
      return;
    }
    let clave = clavesLiberacion.current[reservaId];
    if (!clave) {
      try { clave = globalThis.crypto.randomUUID(); }
      catch { setErrorOperacion('No se pudo generar una clave segura para la operación.'); return; }
      clavesLiberacion.current[reservaId] = clave;
    }
    await enviarLiberacion(reserva, { cantidad, motivo, clave_idempotencia: clave });
  }

  function reintentarOperacion() {
    if (!reintento || ocupado !== '') return;
    if (reintento.tipo === 'crear') return enviarReserva(reintento.detalle, reintento.body);

    return enviarLiberacion(reintento.reserva, reintento.body);
  }

  return <section className="return-origins-section print-screen-only" aria-labelledby="reservas-pedido-title">
    <header className="return-section-heading"><div><strong id="reservas-pedido-title">Reservas de inventario del pedido</strong><small>La aprobación del pedido no reserva existencias. Las reservas se registran explícitamente y el servidor vuelve a validar el saldo al guardar.</small></div><button type="button" className="text-button" onClick={cargarReservas} disabled={cargando || Boolean(reintento)}>Actualizar reservas</button></header>
    {errorCarga && <div className="notice error" role="alert" aria-live="assertive"><span aria-hidden="true">!</span><p>No se pudieron consultar las reservas. {errorCarga}</p><button type="button" className="text-button" onClick={cargarReservas} disabled={cargando}>Reintentar</button></div>}
    {errorOperacion && <div className="notice error" role="alert" aria-live="assertive"><span aria-hidden="true">!</span><p>{errorOperacion}</p>{reintento && ocupado === '' && <button type="button" className="text-button" onClick={reintentarOperacion}>Reintentar operación</button>}</div>}
    {!errorCarga && cargando && <div className="return-loading"><span className="spinner" /> Consultando reservas…</div>}
    {!errorCarga && !cargando && <>
      {lineasProducto.map((detalle) => {
        const historial = reservasPorDetalle.get(String(detalle.id)) ?? [];
        const disponibilidadLinea = disponibilidades.filter((item) => String(item.detalle_id ?? item.pedido_venta_detalle_id) === String(detalle.id));
        const almacenElegido = almacenesElegidos[String(detalle.id)] ?? '';
        const disponible = disponibilidadPara(detalle.id, almacenElegido);
        const producto = detalle.producto ?? {};
        const requiereTrazabilidad = producto.controla_lotes || producto.controla_series || producto.controla_vencimientos;
        return <article className="return-origin-card" key={detalle.id}>
          <header className="return-origin-heading"><div><strong>{detalle.codigo_producto ? `${detalle.codigo_producto} — ` : ''}{detalle.nombre_producto}</strong><small>Línea {detalle.id} · Pendiente de despacho: {formatQuantityUnits(quantityUnits(detalle.cantidad ?? 0) > quantityUnits(detalle.cantidad_despachada ?? 0) ? quantityUnits(detalle.cantidad ?? 0) - quantityUnits(detalle.cantidad_despachada ?? 0) : 0n)}</small></div></header>
          {disponibilidadLinea.length > 0 ? <div className="return-history"><strong>Disponibilidad informada por almacén</strong><div className="table-scroll"><table className="return-source-table"><caption className="sr-only">Disponibilidad de {detalle.nombre_producto} por almacén, informada por la API</caption><thead><tr><th>Almacén</th><th>Disponible para reservar</th></tr></thead><tbody>{disponibilidadLinea.map((item) => {
            const almacen = item.almacen_nombre ?? item.almacen?.nombre ?? almacenPorId.get(String(item.almacen_id))?.nombre ?? `Almacén ${item.almacen_id}`;
            const cantidadDisponible = String(item.cantidad_disponible ?? '');
            return <tr key={`${detalle.id}-${item.almacen_id}`}><td>{almacen}</td><td>{quantityPattern.test(cantidadDisponible) ? formatQuantityUnits(quantityUnits(cantidadDisponible)) : 'No disponible'}</td></tr>;
          })}</tbody></table></div></div> : <p className="return-empty">La API no devolvió disponibilidad por almacén para esta línea; no se usará el stock físico como sustituto.</p>}
          {historial.length ? <div className="return-history">
            <div className="table-scroll"><table className="return-source-table"><caption className="sr-only">Reservas de inventario de {detalle.nombre_producto} por almacén</caption><thead><tr><th>Almacén</th><th>Reservado</th><th>Consumido</th><th>Liberado</th><th>Disponible para liberar</th><th>Estado</th><th>Acción</th></tr></thead><tbody>
              {historial.map((reserva) => {
                const reservado = quantityUnits(reserva.cantidad_reservada ?? 0);
                const consumido = quantityUnits(reserva.cantidad_consumida ?? 0);
                const liberado = quantityUnits(reserva.cantidad_liberada ?? 0);
                const restante = reservado > consumido + liberado ? reservado - consumido - liberado : 0n;
                const almacen = reserva.almacen?.nombre ?? almacenPorId.get(String(reserva.almacen_id))?.nombre ?? `Almacén ${reserva.almacen_id}`;
                return <tr key={reserva.id}>
                  <td>{almacen}</td><td>{formatQuantityUnits(reservado)}</td><td>{formatQuantityUnits(consumido)}</td><td>{formatQuantityUnits(liberado)}</td><td>{formatQuantityUnits(restante)}</td><td>{reserva.estado || '—'}</td>
                  <td>{restante > 0n && puedeLiberar && permiteGestionar ? <form className="reservation-release-form" onSubmit={(event) => liberarReserva(event, reserva)}>
                    <label className="sr-only" htmlFor={`reserva-cantidad-${reserva.id}`}>Cantidad a liberar de la reserva {reserva.id}</label><input id={`reserva-cantidad-${reserva.id}`} aria-label={`Cantidad a liberar de la reserva ${reserva.id}`} inputMode="decimal" value={cantidades[`liberar:${reserva.id}`] ?? ''} onChange={(event) => { restablecerClaveLiberacion(String(reserva.id)); setErrorOperacion(''); setCantidades((current) => ({ ...current, [`liberar:${reserva.id}`]: event.target.value })); }} placeholder="Cantidad" disabled={ocupado !== '' || Boolean(reintento)} />
                    <label className="sr-only" htmlFor={`reserva-motivo-${reserva.id}`}>Motivo de liberación de la reserva {reserva.id}</label><input id={`reserva-motivo-${reserva.id}`} aria-label={`Motivo de liberación de la reserva ${reserva.id}`} value={motivos[reserva.id] ?? ''} onChange={(event) => { restablecerClaveLiberacion(String(reserva.id)); setErrorOperacion(''); setMotivos((current) => ({ ...current, [reserva.id]: event.target.value })); }} maxLength="500" placeholder="Motivo" disabled={ocupado !== '' || Boolean(reintento)} />
                    <button type="submit" className="secondary-button" disabled={ocupado !== '' || Boolean(reintento)}>{ocupado === `liberar:${reserva.id}` ? 'Liberando…' : 'Liberar'}</button>
                  </form> : '—'}
                    {(reserva.asignaciones?.length > 0 || reserva.eventos?.some((evento) => evento.asignaciones?.length > 0)) && <details className="reservation-physical-details">
                      <summary>Ver lotes y series</summary>
                      {reserva.asignaciones?.length > 0 && <ul aria-label={`Identidades retenidas en la reserva ${reserva.id}`}>
                        {reserva.asignaciones.map((asignacion) => <li key={asignacion.id}>
                          {asignacion.lote?.codigo_lote ? `Lote ${asignacion.lote.codigo_lote}` : 'Sin lote'}
                          {asignacion.lote?.fecha_vencimiento ? ` · vence ${asignacion.lote.fecha_vencimiento}` : ''}
                          {asignacion.serie?.numero_serie ? ` · serie ${asignacion.serie.numero_serie}` : ''}
                          {` · reservado ${formatQuantityUnits(quantityUnits(asignacion.cantidad_reservada ?? 0))}`}
                          {` · consumido ${formatQuantityUnits(quantityUnits(asignacion.cantidad_consumida ?? 0))}`}
                          {` · liberado ${formatQuantityUnits(quantityUnits(asignacion.cantidad_liberada ?? 0))}`}
                          {asignacion.seleccion_manual ? ` · selección manual: ${asignacion.motivo_seleccion || 'sin motivo devuelto'}` : ' · asignación automática'}
                        </li>)}
                      </ul>}
                      {reserva.eventos?.length > 0 && <ul aria-label={`Historial físico de la reserva ${reserva.id}`}>
                        {reserva.eventos.filter((evento) => evento.asignaciones?.length > 0).map((evento) => <li key={`evento-${evento.id}`}>
                          <strong>{evento.tipo}</strong>{` · ${formatQuantityUnits(quantityUnits(evento.cantidad ?? 0))}`}
                          <ul>{evento.asignaciones.map((detalle) => <li key={detalle.id}>
                            {detalle.lote?.codigo_lote ? `Lote ${detalle.lote.codigo_lote}` : 'Sin lote'}
                            {detalle.lote?.fecha_vencimiento ? ` · vence ${detalle.lote.fecha_vencimiento}` : ''}
                            {detalle.serie?.numero_serie ? ` · serie ${detalle.serie.numero_serie}` : ''}
                            {` · ${formatQuantityUnits(quantityUnits(detalle.cantidad ?? 0))}`}
                          </li>)}</ul>
                        </li>)}
                      </ul>}
                    </details>}
                  </td>
                </tr>;
              })}
            </tbody></table></div>
          </div> : <p className="return-empty">No hay reservas registradas para esta línea.</p>}
          {puedeCrear && permiteGestionar && <form className="return-form reservation-create-form" onSubmit={(event) => crearReserva(event, detalle)}>
            <div className="form-row">
              <Field label={`Almacén para reservar ${detalle.nombre_producto}`} required><SelectorRemoto
                id={`reserva-almacen-${detalle.id}`}
                token={token}
                endpoint="/almacenes?activo=1"
                collectionKey="almacenes"
                label={`Almacén para reservar ${detalle.nombre_producto}`}
                value={almacenElegido}
                contextKey={companyId ?? ''}
                required
                disabled={ocupado !== '' || Boolean(reintento)}
                onChange={(value, row) => {
                  restablecerClaveReserva(String(detalle.id));
                  setErrorOperacion('');
                  setAlmacenesElegidos((current) => ({ ...current, [String(detalle.id)]: value }));
                  if (value && row) setAlmacenesCache((current) => ({ ...current, [String(row.id)]: row }));
                }}
              /></Field>
              <Field label={`Cantidad a reservar de ${detalle.nombre_producto}`} required><input aria-label={`Cantidad a reservar de ${detalle.nombre_producto}`} inputMode="decimal" value={cantidades[String(detalle.id)] ?? ''} onChange={(event) => { restablecerClaveReserva(String(detalle.id)); setErrorOperacion(''); setCantidades((current) => ({ ...current, [String(detalle.id)]: event.target.value })); }} placeholder="0" disabled={ocupado !== '' || Boolean(reintento)} required /></Field>
              <div className="reservation-availability" aria-live="polite"><small>Disponibilidad reportada por API</small><strong>{disponible === undefined || !quantityPattern.test(String(disponible)) ? 'No disponible' : formatQuantityUnits(quantityUnits(disponible))}</strong></div>
            </div>
            {requiereTrazabilidad && <p className="permission-footnote">La API asigna las identidades físicas automáticamente: FEFO para productos con vencimiento y FIFO para los demás lotes. El despacho consume exactamente esas asignaciones.</p>}
            {almacenElegido && disponible === undefined && !errorCarga && <p className="permission-footnote">La API no entregó disponibilidad para esta línea y almacén; no se permite reservar con cantidades físicas no verificadas.</p>}
            <div className="form-actions"><button type="submit" className="primary-button" disabled={!permiteGestionar || ocupado !== '' || !almacenElegido || disponible === undefined}>{ocupado === `crear:${detalle.id}` ? 'Reservando…' : 'Registrar reserva'}</button></div>
          </form>}
          {!permiteGestionar && <p className="permission-footnote">El estado actual del pedido no admite nuevas reservas ni liberaciones manuales.</p>}
        </article>;
      })}
      {!lineasProducto.length && <p className="return-empty">El pedido no tiene líneas de productos con control de existencias.</p>}
      {paginacion && Number(paginacion.last_page ?? 1) > 1 && <div className="return-history-heading"><small>Página {paginacion.current_page ?? pagina} de {paginacion.last_page} · {paginacion.total ?? reservas.length} reservas</small><div className="form-actions"><button type="button" className="secondary-button" onClick={() => { setCargando(true); setErrorCarga(''); setPagina((current) => Math.max(1, current - 1)); }} disabled={pagina <= 1 || cargando}>Anterior</button><button type="button" className="secondary-button" onClick={() => { setCargando(true); setErrorCarga(''); setPagina((current) => Math.min(Number(paginacion.last_page), current + 1)); }} disabled={pagina >= Number(paginacion.last_page) || cargando}>Siguiente</button></div></div>}
    </>}
  </section>;
}

function DetalleVentaSnapshot({ detalles }) {
  return <div className="quote-detail-lines sale-snapshot-lines"><strong>Importes fotografiados por línea</strong><div className="table-scroll"><table><caption className="sr-only">Importes comerciales fotografiados por producto o servicio, separando cantidades cobrables y bonificadas</caption><thead><tr><th>Tipo</th><th>Código</th><th>Producto o servicio</th><th>Cantidad total</th><th>Bonificada</th><th>Cobrable</th><th>Precio unitario</th><th>Subtotal</th><th>Desc. línea (%)</th><th>Descuento línea</th><th>Desc. documento</th><th>Base imponible interna</th><th>Afectación</th><th>Impuesto interno</th><th>Total interno</th></tr></thead><tbody>
    {detalles.map((line) => <tr key={line.id}>
      <td>{line.tipo_producto === 'servicio' ? 'Servicio' : 'Inventario'}</td>
      <td>{line.codigo_producto}</td>
      <td>{line.nombre_producto}</td>
      <td>{line.cantidad}</td>
      <td>{line.cantidad_bonificada || '0.000000'}</td>
      <td>{formatQuantityUnits(quantityUnits(line.cantidad ?? 0) - quantityUnits(line.cantidad_bonificada ?? 0))}</td>
      <td>{line.precio_unitario}</td>
      <td>{line.subtotal}</td>
      <td>{line.porcentaje_descuento || '0.0000'}%</td>
      <td>{line.descuento}</td>
      <td>{line.descuento_documento}</td>
      <td>{line.base_imponible}</td>
      <td>{line.nombre_afectacion_tributaria || line.tipo_afectacion_tributaria || 'Sin afectación'} ({line.porcentaje_impuesto || '0.0000'}%)</td>
      <td>{line.impuesto}</td>
      <td><strong>{line.total}</strong></td>
    </tr>)}
    {detalles.length === 0 && <tr><td colSpan="15">Sin detalles registrados.</td></tr>}
  </tbody></table></div></div>;
}

function TotalesVentaSnapshot({ documento }) {
  const currency = documento.moneda || '';
  const totals = [
    ['Subtotal', documento.subtotal],
    [`Descuento documento (${documento.descuento_documento_porcentaje || '0.0000'}%)`, documento.total_descuento],
    ['Base imponible', documento.base_imponible],
    ['Impuesto', documento.total_impuesto],
    ['Total', documento.total],
  ];
  return <div className="sale-snapshot-totals">{totals.map(([label, value], index) => <div className={index === totals.length - 1 ? 'snapshot-total-final' : ''} key={label}><span>{label}</span><strong>{currency} {decimalText(value)}</strong></div>)}</div>;
}

function ProgramacionPagoSnapshot({ documento }) {
  const installments = documento.cuotas;
  return <section className="payment-schedule-snapshot"><header><div><strong>Condición de pago</strong><span>{documento.condicion_pago === 'credito' ? 'Crédito' : 'Contado'}</span></div><small>Programación de cuotas</small></header>
    {!Array.isArray(installments) ? <p className="payment-schedule-empty">El API no devolvió las cuotas de este documento.</p> : installments.length ? <div className="table-scroll"><table><caption className="sr-only">Cronograma de vencimientos del documento de venta</caption><thead><tr><th>N.º</th><th>Vencimiento</th><th>Porcentaje</th><th>Importe ({documento.moneda})</th></tr></thead><tbody>
      {installments.map((item) => <tr key={item.numero}><td>{item.numero}</td><td>{item.fecha_vencimiento}</td><td>{item.porcentaje}%</td><td><strong>{item.importe}</strong></td></tr>)}
    </tbody></table></div> : <p className="payment-schedule-empty">No hay cuotas devueltas por la API.</p>}
  </section>;
}

function ConversionCotizacionModal({ quote, token, onClose, onNotice, onComplete }) {
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  async function submit(event) {
    event.preventDefault();
    setError('');
    setBusy(true);
    try {
      const result = await apiRequest(`/cotizaciones/${quote.id}/convertir`, {
        token,
        method: 'POST',
        body: {},
      });
      onNotice({ type: 'success', text: result?.message || `Cotización convertida en el pedido ${result?.pedido?.numero || ''}.` });
      onComplete();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }
  return <div className="modal-backdrop"><section className="modal-card conversion-modal" role="dialog" aria-modal="true" aria-labelledby="convert-quote-title"><header className="modal-head"><div><span className="eyebrow">CONVERSIÓN COMERCIAL</span><h2 id="convert-quote-title">Convertir cotización {quote.numero}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    <p className="muted conversion-copy">Se creará un pedido en borrador copiando cliente, moneda, tipo de cambio y precios de esta cotización. No se registrará inventario hasta que el pedido se despache.</p>
    {error && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    <form className="stack-form" onSubmit={submit}><p className="muted conversion-copy">Se asignará el siguiente correlativo de la serie predeterminada para pedidos de esta empresa.</p><div className="form-actions"><button type="button" className="secondary-button" onClick={onClose}>Cancelar</button><button className="primary-button" disabled={busy}>{busy ? 'Convirtiendo…' : 'Crear pedido'}</button></div></form>
  </section></div>;
}

function ServiceFulfillmentModal({ workflow, token, company, canRegister, onClose, onNotice }) {
  const [order, setOrder] = useState(null);
  const [deliveries, setDeliveries] = useState([]);
  const [number, setNumber] = useState('');
  const [date, setDate] = useState(() => fechaISOEnZona(new Date(), company.zona_horaria));
  const [quantities, setQuantities] = useState({});
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const orderId = workflow.row.id;

  useEffect(() => {
    let live = true;
    Promise.all([
      apiRequest(`/ventas/${orderId}`, { token }),
      apiRequest(`/ventas/${orderId}/servicios`, { token }),
    ]).then(([orderResult, servicesResult]) => {
      if (!live) return;
      const current = orderResult?.pedido ?? null;
      const lines = (current?.detalles ?? []).filter((item) => item.tipo_producto === 'servicio');
      setOrder(current);
      setDeliveries(collectionFrom(servicesResult, 'entregas_servicio'));
      setQuantities(Object.fromEntries(lines.map((item) => [item.id, ''])));
      setNumber(`SER-${current?.numero ?? orderId}-${Date.now().toString().slice(-6)}`.slice(0, 40));
    }).catch((requestError) => { if (live) setLoadError(requestError.message); })
      .finally(() => { if (live) setLoading(false); });
    return () => { live = false; };
  }, [orderId, token, reloadKey]);

  const lines = (order?.detalles ?? []).filter((item) => item.tipo_producto === 'servicio');
  const pendingLines = lines.map((item) => {
    const ordered = quantityUnits(item.cantidad ?? 0);
    const fulfilled = quantityUnits(item.cantidad_atendida ?? 0);
    const pending = ordered > fulfilled ? ordered - fulfilled : 0n;
    return { item, pending, pendingText: formatQuantityUnits(pending) };
  }).filter(({ pending }) => pending > 0n);
  const canFulfillNow = canRegister && ['aprobado', 'despacho_parcial'].includes(order?.estado) && pendingLines.length > 0;

  function retryLoad() {
    setLoading(true);
    setLoadError('');
    setError('');
    setOrder(null);
    setDeliveries([]);
    setQuantities({});
    setReloadKey((key) => key + 1);
  }

  async function submit(event) {
    event.preventDefault();
    setError('');
    if (loading || loadError || !order) { setLoadError('Vuelve a cargar el pedido y sus entregas antes de continuar.'); return; }
    const selected = pendingLines.filter(({ item }) => quantities[item.id] !== '' && quantities[item.id] !== '0');
    if (!number.trim() || !selected.length) {
      setError(!number.trim() ? 'Ingresa el número de la entrega.' : 'Ingresa una cantidad mayor que cero para al menos un servicio.');
      return;
    }
    const invalidQuantity = selected.find(({ item }) => !validPositiveQuantity(quantities[item.id]));
    if (invalidQuantity) {
      setError(`La cantidad de ${invalidQuantity.item.nombre_producto} debe ser positiva y tener como máximo seis decimales.`);
      return;
    }
    setBusy(true);
    try {
      const result = await apiRequest(`/ventas/${orderId}/servicios`, {
        token,
        method: 'POST',
        body: {
          numero: number.trim(),
          fecha: date,
          detalles: selected.map(({ item }) => ({ detalle_id: Number(item.id), cantidad: String(quantities[item.id]) })),
        },
      });
      onNotice({ type: 'success', text: result?.message || 'Cumplimiento de servicio registrado.' });
      setLoading(true);
      setError('');
      setLoadError('');
      setOrder(null);
      setDeliveries([]);
      setQuantities({});
      setReloadKey((key) => key + 1);
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card service-modal" role="dialog" aria-modal="true" aria-labelledby="service-title"><header className="modal-head"><div><span className="eyebrow">CUMPLIMIENTO DE SERVICIOS</span><h2 id="service-title">Pedido {order?.numero || workflow.row.numero}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {loadError && !order && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>No se pudo cargar el pedido y su historial de servicios. {loadError}</p><button type="button" className="text-button" onClick={retryLoad} disabled={loading}>Reintentar carga</button></div>}
    {loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando pedido y entregas…</div> : loadError || !order ? <p className="permission-footnote" role="status">El formulario permanece bloqueado hasta cargar el pedido y sus entregas.</p> : <>
      <div className="inline-info">El cumplimiento de servicios se registra por separado y no genera movimientos de inventario.</div>
      {!lines.length ? <div className="empty-state service-empty"><span aria-hidden="true">—</span><strong>Este pedido no contiene servicios</strong><p>Los productos inventariables se atienden mediante el flujo de despacho.</p></div> : <>
        <div className="service-lines"><div className="service-line service-line-head"><span>Servicio</span><span>Solicitado</span><span>Atendido</span><span>Pendiente</span></div>
          {lines.map((item) => {
            const ordered = quantityUnits(item.cantidad ?? 0);
            const fulfilled = quantityUnits(item.cantidad_atendida ?? 0);
            const pending = ordered > fulfilled ? ordered - fulfilled : 0n;
            return <div className="service-line" key={item.id}><span>{item.codigo_producto} — {item.nombre_producto}</span><span>{String(item.cantidad)}</span><span>{String(item.cantidad_atendida ?? '0')}</span><span>{formatQuantityUnits(pending)}</span></div>;
          })}
        </div>
        {canFulfillNow ? <form className="stack-form service-form" onSubmit={submit}>
          <div className="form-row"><Field label="Número de entrega" required><input value={number} onChange={(event) => setNumber(event.target.value)} maxLength="40" required /></Field><Field label="Fecha" required><input type="date" value={date} onChange={(event) => setDate(event.target.value)} required /></Field></div>
          <div className="service-lines"><div className="service-line service-line-entry-head"><span>Servicio pendiente</span><span>Cantidad pendiente</span><span>Atender ahora</span></div>
            {pendingLines.map(({ item, pendingText }) => <div className="service-line service-line-entry" key={item.id}><span>{item.codigo_producto} — {item.nombre_producto}</span><span>{pendingText}</span><input aria-label={`Cantidad atendida de ${item.nombre_producto}`} inputMode="decimal" value={quantities[item.id] ?? ''} onChange={(event) => setQuantities((current) => ({ ...current, [item.id]: event.target.value }))} placeholder="0" /></div>)}
          </div>
          <small className="decimal-note">Las cantidades se envían como cadenas decimales. El servidor valida el pendiente y el estado del pedido.</small>
          <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose}>Cerrar</button><button className="primary-button" disabled={busy}>{busy ? 'Registrando…' : 'Registrar cumplimiento'}</button></div>
        </form> : <p className="permission-footnote">{pendingLines.length === 0 ? 'Todos los servicios de este pedido ya fueron atendidos.' : !canRegister ? 'Tu rol puede consultar las entregas, pero no registrar cumplimiento.' : 'El pedido debe estar aprobado para registrar el cumplimiento.'}</p>}
      </>}
      <section className="service-history"><div className="service-history-head"><strong>Entregas registradas</strong><small>Historial inmutable</small></div>
        {deliveries.length ? deliveries.map((delivery) => <article className="service-delivery" key={delivery.id}><div><strong>{delivery.numero}</strong><small>{delivery.fecha} · {delivery.usuario?.name || 'Usuario'}</small></div><div className="service-delivery-details">{(delivery.detalles ?? []).map((detail) => <span key={detail.id}>{detail.detalle_pedido?.nombre_producto || 'Servicio'}: {detail.cantidad}</span>)}</div></article>) : <p className="muted service-history-empty">No hay entregas de servicio registradas.</p>}
      </section>
      <div className="form-actions service-close"><button className="secondary-button" onClick={onClose}>Cerrar</button></div>
    </>}
  </section></div>;
}

function DocumentMovementModal({ workflow, token, company, permissions, onClose, onNotice, onComplete }) {
  const isReceipt = workflow.kind === 'recepcion';
  const basePath = isReceipt ? '/compras' : '/ventas';
  const recordKey = isReceipt ? 'compra' : 'pedido';
  const [document, setDocument] = useState(null);
  const [number, setNumber] = useState('');
  const [warehouseId, setWarehouseId] = useState('');
  const [date, setDate] = useState(() => fechaISOEnZona(new Date(), company.zona_horaria));
  const [quantities, setQuantities] = useState({});
  const [costs, setCosts] = useState({});
  const [traceInputs, setTraceInputs] = useState({});
  const [trazabilidadRegistrada, setTrazabilidadRegistrada] = useState([]);
  const [traceMovementIds, setTraceMovementIds] = useState([]);
  const [traceLoading, setTraceLoading] = useState(false);
  const [traceLoadError, setTraceLoadError] = useState('');
  const [registroCompletado, setRegistroCompletado] = useState(false);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const [error, setError] = useState('');

  useEffect(() => {
    let live = true;
    apiRequest(`${basePath}/${workflow.row.id}`, { token }).then((documentResult) => {
      if (!live) return;
      const current = documentResult?.[recordKey];
      setDocument(current);
      // Purchase details only reference inventory products; unlike sales details,
      // they do not snapshot tipo_producto on the detail itself.
      const items = (current?.detalles ?? []).filter((item) => isReceipt || item.tipo_producto === 'producto');
      setQuantities(Object.fromEntries(items.map((item) => [item.id, ''])));
      setCosts(Object.fromEntries(items.map((item) => [item.id, String(item.precio_unitario ?? '')])));
      setTraceInputs(Object.fromEntries(items.map((item) => [item.id, {
        lotes: [],
        series: [],
        seriesTexto: '',
        seleccionManual: false,
        motivo: '',
      }])));
      setNumber(`${isReceipt ? 'REC' : 'DES'}-${current?.numero ?? workflow.row.id}-${Date.now().toString().slice(-6)}`.slice(0, 40));
    }).catch((requestError) => { if (live) setLoadError(requestError.message); })
      .finally(() => { if (live) setLoading(false); });
    return () => { live = false; };
  }, [basePath, isReceipt, recordKey, reloadKey, token, workflow.row.id]);

  const details = (document?.detalles ?? []).filter((item) => isReceipt || item.tipo_producto === 'producto');
  const movementEndpoint = isReceipt ? `/compras/${workflow.row.id}/recepciones` : `/ventas/${workflow.row.id}/despachos`;

  async function cargarTrazabilidad(ids) {
    if (!ids.length) return;
    setTraceLoading(true);
    setTraceLoadError('');
    try {
      const movimientos = await Promise.all(ids.map((id) => apiRequest(`/inventario/movimientos/${id}/trazabilidad`, { token })));
      setTrazabilidadRegistrada(movimientos);
    } catch (requestError) {
      setTraceLoadError(requestError.message);
    } finally {
      setTraceLoading(false);
    }
  }

  function retryLoad() {
    setLoading(true);
    setLoadError('');
    setDocument(null);
    setQuantities({});
    setCosts({});
    setTraceInputs({});
    setReloadKey((key) => key + 1);
  }

  async function submit(event) {
    event.preventDefault();
    if (loading || loadError || !document) { setLoadError('Vuelve a cargar el documento antes de continuar.'); return; }
    setBusy(true);
    setError('');
    const selected = details.filter((item) => quantities[item.id] !== '' && quantities[item.id] !== '0');
    if (!selected.length) {
      setError('Ingresa una cantidad mayor que cero para al menos una línea.');
      setBusy(false);
      return;
    }
    const invalidQuantity = selected.find((item) => !validPositiveQuantity(quantities[item.id]));
    if (invalidQuantity) {
      setError(`La cantidad de ${invalidQuantity.producto?.nombre || 'la línea seleccionada'} debe ser positiva y tener como máximo seis decimales.`);
      setBusy(false);
      return;
    }
    const detailRows = selected.map((item) => {
      const product = item.producto ?? {};
      const trace = traceInputs[item.id] ?? {};
      const row = {
        detalle_id: Number(item.id),
        cantidad: String(quantities[item.id]),
        ...(isReceipt ? { costo_unitario: String(costs[item.id] ?? '') } : {}),
      };
      if (isReceipt && product.controla_lotes) {
        row.lotes = (trace.lotes ?? []).map((lote) => ({
          codigo_lote: String(lote.codigo_lote ?? '').trim(),
          cantidad: String(lote.cantidad ?? ''),
          ...(product.controla_vencimientos ? { fecha_vencimiento: lote.fecha_vencimiento } : {}),
          ...(product.controla_series ? { series: lote.series ?? [] } : {}),
        }));
      } else if (isReceipt && product.controla_series) {
        row.series = trace.series ?? [];
      } else if (!isReceipt && product.controla_lotes && trace.seleccionManual) {
        row.lotes = trace.lotes ?? [];
        row.motivo_seleccion_lote = trace.motivo ?? '';
      }

      return row;
    });
    try {
      const result = await apiRequest(movementEndpoint, { token, method: 'POST', body: { numero: number, almacen_id: Number(warehouseId), fecha: date, detalles: detailRows } });
      onNotice({ type: 'success', text: result?.message || (isReceipt ? 'Recepción registrada.' : 'Despacho registrado.') });
      const resultadoMovimiento = result?.[isReceipt ? 'recepcion' : 'despacho'];
      const idsMovimiento = [...new Set((resultadoMovimiento?.detalles ?? [])
        .flatMap((detalle) => detalle?.operacion_inventario?.movimientos ?? [])
        .map((movimiento) => Number(movimiento.id))
        .filter((id) => Number.isSafeInteger(id) && id > 0))];
      setTraceMovementIds(idsMovimiento);
      setRegistroCompletado(true);
      onComplete();
      if (idsMovimiento.length) await cargarTrazabilidad(idsMovimiento);
      else if (selected.some((item) => item.producto?.controla_lotes || item.producto?.controla_series)) {
        setTraceLoadError('La operación quedó registrada, pero la respuesta no incluyó los movimientos para consultar la trazabilidad. No vuelvas a enviar el movimiento; cierra y consulta el historial del documento.');
      }
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card movement-modal" role="dialog" aria-modal="true" aria-labelledby="movement-title"><header className="modal-head"><div><span className="eyebrow">{isReceipt ? 'ENTRADA DE MERCADERÍA' : 'SALIDA DE MERCADERÍA'}</span><h2 id="movement-title">{isReceipt ? 'Registrar recepción' : 'Registrar despacho'}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {loadError && !document && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>No se pudo cargar el documento. {loadError}</p><button type="button" className="text-button" onClick={retryLoad} disabled={loading}>Reintentar carga</button></div>}
    {registroCompletado ? <section className="movement-trace-results" aria-labelledby="movement-trace-results-title">
      <h3 id="movement-trace-results-title">{isReceipt ? 'Recepción confirmada' : 'Despacho confirmado'}</h3>
      <p className="muted">El servidor registró la operación. Esta trazabilidad se volvió a consultar desde la API; no se deriva de los datos del formulario.</p>
      {traceLoading && <p role="status" className="table-loading"><span className="spinner" /> Consultando lotes y series…</p>}
      {traceLoadError && <div className="notice error" role="alert"><p>{traceLoadError}</p>{traceMovementIds.length > 0 && <button type="button" className="text-button" disabled={traceLoading} onClick={() => cargarTrazabilidad(traceMovementIds)}>Reintentar consulta de trazabilidad</button>}</div>}
      {trazabilidadRegistrada.map((registro) => <article className="movement-trace-result" key={registro.movimiento?.id}>
        <strong>{registro.movimiento?.producto?.codigo} · {registro.movimiento?.producto?.nombre} — {registro.movimiento?.tipo}</strong>
        {registro.lotes?.length ? <ul>{registro.lotes.map((asignacion) => <li key={asignacion.id}>{asignacion.lote?.codigo_lote ?? 'Lote'}: {asignacion.cantidad} {asignacion.lote?.fecha_vencimiento ? `· vence ${asignacion.lote.fecha_vencimiento}` : ''}</li>)}</ul> : <p className="muted">Sin asignaciones de lote en este movimiento.</p>}
        {registro.series?.length ? <ul>{registro.series.map((asignacion) => <li key={asignacion.id}>Serie {asignacion.serie?.numero_serie ?? 'registrada'} · {asignacion.tipo}</li>)}</ul> : <p className="muted">Sin asignaciones de serie en este movimiento.</p>}
      </article>)}
      <div className="form-actions"><button type="button" className="primary-button" onClick={onClose}>Cerrar</button></div>
    </section> : loading ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Cargando documento…</div> : !document ? <p className="permission-footnote" role="status">El formulario permanece bloqueado hasta cargar los datos necesarios.</p> : <form className="stack-form" onSubmit={submit}>
      <div className="form-row"><Field label="Número" required><input value={number} onChange={(event) => setNumber(event.target.value)} required maxLength="40" /></Field><Field label="Fecha" required><input type="date" value={date} onChange={(event) => setDate(event.target.value)} required /></Field></div>
      <Field label="Almacén de destino" required><SelectorRemoto
        token={token}
        endpoint="/almacenes?activo=1"
        collectionKey="almacenes"
        label="Almacén de destino"
        value={warehouseId}
        contextKey={company?.id ?? ''}
        required
        onChange={(siguienteAlmacen) => {
        setWarehouseId(siguienteAlmacen);
        if (!isReceipt) {
          setTraceInputs((actuales) => Object.fromEntries(Object.entries(actuales).map(([id, traza]) => [
            id,
            traza.seleccionManual ? { ...traza, seleccionManual: false, lotes: [], motivo: '' } : traza,
          ])));
        }
      }} /></Field>
      <div className="movement-lines"><div className="movement-line movement-line-head"><span>Producto inventariable</span><span>Pendiente</span><span>{isReceipt ? 'Recibir' : 'Despachar'}</span>{isReceipt && <span>Costo unitario</span>}</div>{details.length === 0 && <p className="muted movement-empty">Este documento no tiene líneas de inventario pendientes en este flujo. Los servicios se atienden en la sección de cumplimiento.</p>}
        {details.map((item) => {
          const ordered = quantityUnits(item.cantidad ?? 0);
          const moved = quantityUnits(isReceipt ? item.cantidad_recibida ?? 0 : item.cantidad_despachada ?? 0);
          const remaining = formatQuantityUnits(ordered > moved ? ordered - moved : 0n);
          return <Fragment key={item.id}><div className="movement-line"><span>{item.producto?.codigo} — {item.producto?.nombre}</span><span>{remaining}</span><input aria-label={`Cantidad ${item.producto?.nombre}`} inputMode="decimal" value={quantities[item.id] ?? ''} onChange={(event) => setQuantities((previous) => ({ ...previous, [item.id]: event.target.value }))} placeholder="0" />{isReceipt && <input aria-label={`Costo ${item.producto?.nombre}`} inputMode="decimal" value={costs[item.id] ?? ''} onChange={(event) => setCosts((previous) => ({ ...previous, [item.id]: event.target.value }))} />}</div><MovimientoTrazabilidadEditor isReceipt={isReceipt} item={item} token={token} company={company} permissions={permissions} warehouseId={warehouseId} cantidad={quantities[item.id] ?? ''} value={traceInputs[item.id] ?? {}} onChange={(value) => setTraceInputs((previous) => ({ ...previous, [item.id]: value }))} /></Fragment>;
        })}
      </div>
      <small className="decimal-note">Los valores decimales se envían como texto. El servidor valida pendientes, existencias y pertenencia al almacén.</small>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose}>Cancelar</button><button className="primary-button" disabled={busy || !warehouseId || details.length === 0}>{busy ? 'Procesando…' : isReceipt ? 'Registrar recepción' : 'Registrar despacho'}</button></div>
    </form>}
  </section></div>;
}

function MovimientoTrazabilidadEditor({ isReceipt, item, token, company, permissions, warehouseId, cantidad, value, onChange }) {
  const product = item.producto ?? {};
  const [opcionesCargadas, setOpcionesCargadas] = useState({ contexto: '', opciones: [] });
  const [cargandoContexto, setCargandoContexto] = useState('');
  const [error, setError] = useState('');
  const [contextoError, setContextoError] = useState('');
  const solicitudLotes = useRef(0);
  const controladorLotes = useRef(null);
  const contextoLotes = `${warehouseId}:${item.producto_id}:${token}`;
  const cargando = cargandoContexto === contextoLotes;
  const errorVisible = contextoError === contextoLotes ? error : '';
  const opciones = opcionesCargadas.contexto === contextoLotes ? opcionesCargadas.opciones : [];

  useEffect(() => () => {
    solicitudLotes.current += 1;
    controladorLotes.current?.abort();
  }, [contextoLotes]);

  if (!product.controla_lotes && !product.controla_series) return null;

  const lotes = Array.isArray(value.lotes) && value.lotes.length
    ? value.lotes
    : [{ codigo_lote: '', cantidad: cantidad || '', fecha_vencimiento: '', seriesTexto: '', series: [] }];

  function actualizarLote(index, cambios) {
    onChange({ ...value, lotes: lotes.map((lote, i) => i === index ? { ...lote, ...cambios } : lote) });
  }

  async function iniciarSeleccionManual() {
    if (!warehouseId) return;
    if (value.seleccionManual) {
      onChange({ ...value, seleccionManual: false, lotes: [] });
      return;
    }
    setCargandoContexto(contextoLotes);
    setError('');
    setContextoError(contextoLotes);
    const solicitud = ++solicitudLotes.current;
    const controlador = new AbortController();
    controladorLotes.current?.abort();
    controladorLotes.current = controlador;
    try {
      const parametros = `producto_id=${item.producto_id}&almacen_id=${warehouseId}&estado=disponible&por_pagina=100`;
      let respuesta = await apiRequest(`/inventario/lotes?${parametros}&page=1`, { token, signal: controlador.signal });
      const disponibles = [...collectionFrom(respuesta, 'lotes')];
      const ultimaPagina = Number(paginationFrom(respuesta, 'lotes')?.last_page ?? 1);
      for (let pagina = 2; pagina <= ultimaPagina; pagina += 1) {
        respuesta = await apiRequest(`/inventario/lotes?${parametros}&page=${pagina}`, { token, signal: controlador.signal });
        disponibles.push(...collectionFrom(respuesta, 'lotes'));
      }
      if (solicitud !== solicitudLotes.current) return;
      const hoy = fechaISOEnZona(new Date(), company.zona_horaria);
      const vigentes = disponibles.filter((lote) =>
        (!lote.fecha_vencimiento || lote.fecha_vencimiento >= hoy)
        && (lote.saldos ?? []).some((saldo) => String(saldo.almacen_id) === String(warehouseId) && Number(saldo.cantidad) > 0));
      setOpcionesCargadas({ contexto: contextoLotes, opciones: vigentes });
      onChange({ ...value, seleccionManual: true, lotes: [{ lote_id: '', cantidad: cantidad || '' }] });
    } catch (fallo) {
      if (solicitud === solicitudLotes.current) {
        setError(fallo.message);
        setContextoError(contextoLotes);
      }
    } finally {
      if (solicitud === solicitudLotes.current) setCargandoContexto('');
      if (controladorLotes.current === controlador) controladorLotes.current = null;
    }
  }

  if (isReceipt) {
    return <div className="movement-trace-editor">
      <strong>Identificación física de la recepción</strong>
      {product.controla_lotes ? <>
        {lotes.map((lote, index) => <div className="movement-trace-row" key={index}>
          <label>Código de lote<input value={lote.codigo_lote ?? ''} maxLength="100" onChange={(event) => actualizarLote(index, { codigo_lote: event.target.value })} /></label>
          <label>Cantidad<input inputMode="decimal" value={lote.cantidad ?? ''} onChange={(event) => actualizarLote(index, { cantidad: event.target.value })} /></label>
          {product.controla_vencimientos && <label>Vencimiento<input type="date" value={lote.fecha_vencimiento ?? ''} onChange={(event) => actualizarLote(index, { fecha_vencimiento: event.target.value })} /></label>}
          {product.controla_series && <label>Series de este lote, una por línea<textarea rows="2" value={lote.seriesTexto ?? ''} onChange={(event) => actualizarLote(index, { seriesTexto: event.target.value, series: event.target.value.split(/\r?\n/).map((serie) => serie.trim()).filter(Boolean) })} /></label>}
          {lotes.length > 1 && <button type="button" className="text-button danger-link" onClick={() => onChange({ ...value, lotes: lotes.filter((_, i) => i !== index) })}>Quitar lote</button>}
        </div>)}
        <button type="button" className="text-button" onClick={() => onChange({ ...value, lotes: [...lotes, { codigo_lote: '', cantidad: '', fecha_vencimiento: '', seriesTexto: '', series: [] }] })}>Agregar lote a esta recepción</button>
      </> : product.controla_series && <label>Series recibidas, una por línea<textarea rows="3" value={value.seriesTexto ?? ''} onChange={(event) => onChange({ ...value, seriesTexto: event.target.value, series: event.target.value.split(/\r?\n/).map((serie) => serie.trim()).filter(Boolean) })} /></label>}
    </div>;
  }

  return <div className="movement-trace-editor">
    <strong>Asignación física</strong>
    {product.controla_lotes
      ? <p>El servidor aplica FEFO o FIFO. {permissions?.includes('inventario.lotes.seleccion_manual') ? <button type="button" className="text-button" disabled={!warehouseId || cargando} onClick={iniciarSeleccionManual}>{cargando ? 'Cargando lotes…' : value.seleccionManual ? 'Volver a FEFO/FIFO' : 'Elegir lotes manualmente'}</button> : 'La selección manual requiere inventario.lotes.seleccion_manual.'}</p>
      : <p>El servidor asignará series individuales disponibles y guardará su vínculo al movimiento.</p>}
    {value.seleccionManual && <div className="movement-trace-manual">
      {lotes.map((lote, index) => <div className="movement-trace-row" key={index}>
        <label>Lote<select value={lote.lote_id ?? ''} onChange={(event) => actualizarLote(index, { lote_id: event.target.value })}><option value="">Selecciona lote</option>{opciones.map((opcion) => <option key={opcion.id} value={opcion.id}>{opcion.codigo_lote} · {opcion.fecha_vencimiento || 'sin vencimiento'} · saldo {opcion.saldos?.find((saldo) => String(saldo.almacen_id) === String(warehouseId))?.cantidad ?? '0'}</option>)}</select></label>
        <label>Cantidad<input inputMode="decimal" value={lote.cantidad ?? ''} onChange={(event) => actualizarLote(index, { cantidad: event.target.value })} /></label>
        {lotes.length > 1 && <button type="button" className="text-button danger-link" onClick={() => onChange({ ...value, lotes: lotes.filter((_, i) => i !== index) })}>Quitar</button>}
      </div>)}
      <button type="button" className="text-button" onClick={() => onChange({ ...value, lotes: [...lotes, { lote_id: '', cantidad: '' }] })}>Agregar otro lote</button>
      <label>Motivo de selección manual<textarea rows="2" value={value.motivo ?? ''} onChange={(event) => onChange({ ...value, motivo: event.target.value })} /></label>
    </div>}
      {errorVisible && <p className="trace-error" role="alert">{errorVisible}</p>}
  </div>;
}

async function recordMembershipAction(row, token, onNotice, reload) {
  const active = Boolean(getValue(row, ['membresia', 'activa']));
  const action = active ? 'desactivar' : 'activar';
  if (active && !window.confirm('¿Desactivar la membresía de este usuario? La API impedirá desactivar al último administrador.')) return;
  try {
    const id = getValue(row, ['usuario', 'id']);
    const result = await apiRequest(`/usuarios/${id}/membresia`, { token, method: 'PATCH', body: { activo: !active } });
    onNotice({ type: 'success', text: result?.message || `Membresía ${action}da.` });
    reload();
  } catch (requestError) { onNotice({ type: 'error', text: requestError.message }); }
}

function sugerirNombreComercial(razonSocial) {
  const completa = String(razonSocial ?? '').trim().replace(/\s+/g, ' ');
  const corta = completa
    .replace(/\s+(?:S\.?\s*A\.?\s*C\.?|S\.?\s*A\.?\s*A\.?|S\.?\s*A\.?|S\.?\s*R\.?\s*L\.?|E\.?\s*I\.?\s*R\.?\s*L\.?)$/i, '')
    .replace(/[\s,.-]+$/g, '')
    .trim();
  return corta || completa;
}

function RecordModal({ module, token, company, record, canApplyDiscounts, canViewTax, canCreateCatalog, canCreateThirdParty, onSubmit, onClose }) {
  const [values, setValues] = useState(() => {
    const fechaEmpresarial = fechaISOEnZona(new Date(), company.zona_horaria);
    return Object.fromEntries((module.fields ?? []).map((field) => {
      const existing = record?.[field.name];
      const defaultValue = field.name === 'moneda'
        ? company.codigo_moneda
        : field.defaultValue ?? (['fecha', 'vigente_desde'].includes(field.name)
        ? fechaEmpresarial
        : field.type === 'checkbox' ? false : '');
      return [field.name, existing !== undefined && existing !== null ? (field.type === 'checkbox' ? Boolean(existing) : String(existing)) : defaultValue];
    }));
  });
  const [choices, setChoices] = useState({});
  const [lineItems, setLineItems] = useState(() => record?.detalles?.length
    ? record.detalles.map((item) => ({ producto_id: String(item.producto_id), producto: item.producto ?? null, cantidad: String(item.cantidad ?? ''), cantidad_bonificada: String(item.cantidad_bonificada ?? ''), precio_unitario: String(item.precio_unitario ?? ''), porcentaje_descuento: String(item.porcentaje_descuento ?? '') }))
    : module.nestedItems ? [{ producto_id: '', cantidad: '', cantidad_bonificada: '', precio_unitario: '', porcentaje_descuento: '' }] : []);
  const [installments, setInstallments] = useState(() => (record?.cuotas ?? []).map((item) => ({
    fecha_vencimiento: String(item.fecha_vencimiento ?? ''),
    porcentaje: String(item.porcentaje ?? ''),
  })));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [lookupRuc, setLookupRuc] = useState({ status: 'idle', message: '' });
  const lookupRequest = useRef(0);
  const lookupDatosRuc = useRef({ numero: '', razonSocial: '', direccion: '' });
  const nombreComercialTocado = useRef(Boolean(String(record?.nombre_comercial ?? '').trim()));
  const nombreComercialGenerado = useRef('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [documentCurrency, setDocumentCurrency] = useState(() => record?.moneda ?? company.codigo_moneda);
  const [cotizacionPrevia, setCotizacionPrevia] = useState(null);
  const [relatedForm, setRelatedForm] = useState(null);
  const [relatedLabels, setRelatedLabels] = useState({});
  const [relatedSaving, setRelatedSaving] = useState(false);
  const [relatedMessage, setRelatedMessage] = useState('');
  const [relatedErrors, setRelatedErrors] = useState({});
  const cotizacionPreviaRequest = useRef(0);
  const currentTaxCode = record?.tipo_afectacion_tributaria;

  function relatedCatalogConfig(field) {
    if (module.id === 'productos' && canCreateCatalog && field.name === 'unidad_medida_id') return {
      endpoint: '/unidades-medida',
      responseKey: 'unidad_medida',
      title: 'Unidad personalizada',
      actionLabel: 'Crear unidad personalizada',
      fields: [
        { name: 'codigo', label: 'Código interno', required: true, maxLength: 30 },
        { name: 'descripcion', label: 'Descripción', required: true, maxLength: 120 },
        { name: 'simbolo', label: 'Abreviatura visible', required: true, maxLength: 20 },
      ],
    };
    if (module.id === 'productos' && canCreateCatalog && field.name === 'categoria_id') return {
      endpoint: '/categorias-productos',
      responseKey: 'categoria',
      title: 'Categoría',
      actionLabel: 'Crear categoría',
      fields: [
        { name: 'codigo', label: 'Código interno', required: true, maxLength: 30 },
        { name: 'nombre', label: 'Nombre', required: true, maxLength: 120 },
        { name: 'descripcion', label: 'Descripción', required: false, maxLength: 500 },
      ],
    };
    if (field.name === 'tercero_id' && ['ventas', 'cotizaciones', 'compras'].includes(module.id) && canCreateThirdParty) {
      const tipo = field.optionsEndpoint?.includes('tipo=proveedor') ? 'proveedor' : 'cliente';
      return {
        endpoint: '/terceros',
        responseKey: 'tercero',
        title: tipo === 'proveedor' ? 'Nuevo proveedor' : 'Nuevo cliente',
        actionLabel: tipo === 'proveedor' ? 'Crear proveedor' : 'Crear cliente',
        help: `Se agregara como ${tipo} en esta empresa y quedara seleccionado en el documento. Puedes completar el documento despues.`,
        flags: { es_cliente: tipo === 'cliente', es_proveedor: tipo === 'proveedor' },
        fields: [
          { name: 'razon_social', label: 'Razón social', required: true, maxLength: 200 },
          { name: 'nombre_comercial', label: 'Nombre comercial', maxLength: 200 },
          { name: 'correo', label: 'Correo', type: 'email', maxLength: 255 },
          { name: 'telefono', label: 'Teléfono', maxLength: 30 },
        ],
      };
    }
    return null;
  }

  function openRelatedCatalog(field, searchTerm) {
    const config = relatedCatalogConfig(field);
    if (!config) return;
    setRelatedForm({ field: field.name, config, values: Object.fromEntries(config.fields.map((item) => [item.name, ['descripcion', 'nombre', 'razon_social'].includes(item.name) ? searchTerm : ''])) });
    setRelatedMessage('');
    setRelatedErrors({});
  }

  function changeRelatedCatalog(name, value) {
    setRelatedForm((current) => current ? { ...current, values: { ...current.values, [name]: value } } : current);
    setRelatedErrors((current) => ({ ...current, [name]: undefined }));
  }

  async function saveRelatedCatalog() {
    if (!relatedForm || relatedSaving) return;
    setRelatedSaving(true);
    setRelatedMessage('');
    setRelatedErrors({});
    try {
      const response = await apiRequest(relatedForm.config.endpoint, {
        token,
        method: 'POST',
        body: { ...relatedForm.values, ...relatedForm.config.flags, activo: true },
      });
      const created = response?.[relatedForm.config.responseKey];
      if (!created?.id) throw new Error('La API no devolvió el registro creado.');
      const visibleLabel = relatedForm.field === 'tercero_id'
        ? created.razon_social
        : relatedForm.field === 'unidad_medida_id'
        ? `${created.codigo} — ${created.descripcion}`
        : `${created.codigo} — ${created.nombre}`;
      const field = { name: relatedForm.field };
      change(field, { target: { value: String(created.id) } });
      setRelatedLabels((current) => ({ ...current, [relatedForm.field]: visibleLabel }));
      setRelatedForm(null);
    } catch (requestError) {
      const errors = requestError.payload?.errors;
      const tieneErroresDeCampo = errors && typeof errors === 'object';
      setRelatedErrors(tieneErroresDeCampo ? errors : {});
      setRelatedMessage(tieneErroresDeCampo ? 'Revisa los campos marcados.' : requestError.message || 'No se pudo crear el registro relacionado.');
    } finally {
      setRelatedSaving(false);
    }
  }

  useEffect(() => {
    if (module.id !== 'cotizaciones') return undefined;

    const completo = Boolean(values.tercero_id && values.fecha && values.vigente_hasta)
      && lineItems.length > 0
      && lineItems.every((item) => item.producto_id && validPositiveQuantity(item.cantidad));

    if (!completo) {
      const timer = window.setTimeout(() => setCotizacionPrevia(null), 0);
      return () => window.clearTimeout(timer);
    }

    const idSolicitud = ++cotizacionPreviaRequest.current;
    const timer = window.setTimeout(async () => {
      setCotizacionPrevia({ estado: 'cargando' });
      try {
        const respuesta = await apiRequest('/cotizaciones/previsualizar', {
          token,
          method: 'POST',
          body: {
            tercero_id: Number(values.tercero_id),
            lista_precio_id: values.lista_precio_id || null,
            moneda: values.moneda || company.codigo_moneda,
            fecha: values.fecha,
            vigente_hasta: values.vigente_hasta,
            tipo_cambio: values.tipo_cambio || null,
            descuento_documento_porcentaje: values.descuento_documento_porcentaje || '0',
            detalles: lineItems.map((item) => ({
              producto_id: Number(item.producto_id),
              cantidad: String(item.cantidad),
              cantidad_bonificada: item.cantidad_bonificada || '0',
              ...(canApplyDiscounts ? { porcentaje_descuento: item.porcentaje_descuento || '0' } : {}),
            })),
          },
        });
        if (idSolicitud === cotizacionPreviaRequest.current) setCotizacionPrevia({ estado: 'lista', datos: respuesta.previsualizacion });
      } catch (requestError) {
        if (idSolicitud === cotizacionPreviaRequest.current) setCotizacionPrevia({ estado: 'error', mensaje: requestError.message });
      }
    }, 250);

    return () => {
      window.clearTimeout(timer);
      cotizacionPreviaRequest.current += 1;
    };
  }, [canApplyDiscounts, company.codigo_moneda, lineItems, module.id, token, values.descuento_documento_porcentaje, values.fecha, values.lista_precio_id, values.moneda, values.tercero_id, values.tipo_cambio, values.vigente_hasta]);

  function validationFor(path) {
    return fieldValidation(fieldErrors, path, `record-${module.id}`);
  }

  function clearValidation(path) {
    const next = { ...fieldErrors };
    delete next[path];
    setFieldErrors(next);
    setError(validationSummary(next));
  }

  function clearValidationPrefix(prefix) {
    const next = Object.fromEntries(
      Object.entries(fieldErrors).filter(([path]) => !path.startsWith(prefix)),
    );
    setFieldErrors(next);
    setError(validationSummary(next));
  }

  useEffect(() => {
    let live = true;
    const fields = module.fields.filter((field) => field.optionsEndpoint && !field.remoteSearch && (!field.taxOptions || canViewTax));
    const requests = fields.map(async (field) => {
      try {
        const result = await apiRequest(field.optionsEndpoint, { token });
        if (field.taxOptions) {
          const catalog = result?.[field.optionsKey] ?? {};
          const options = Object.entries(catalog)
            .filter(([code, affectation]) => Boolean(affectation.activo) || code === currentTaxCode)
            .map(([code, affectation]) => [code, `${affectation.nombre} (${affectation.porcentaje}%)${affectation.activo ? '' : ' · Inactiva'}`]);
          if (currentTaxCode && !options.some(([code]) => code === currentTaxCode)) options.push([currentTaxCode, `${currentTaxCode} · Sin configuración activa`]);
          return [field.name, options];
        }
        return [field.name, collectionFrom(result, field.optionsKey).map((row) => [String(row[field.optionValue]), row[field.optionLabel]])];
      } catch { return [field.name, []]; }
    });
    Promise.all(requests).then((results) => { if (live) setChoices(Object.fromEntries(results)); });
    return () => { live = false; };
  }, [canViewTax, currentTaxCode, module.fields, module.id, module.nestedItems, token]);

  function change(field, event) {
    const value = field.type === 'checkbox' ? event.target.checked : event.target.value;
    if (module.id === 'terceros' && ['numero_documento', 'tipo_documento'].includes(field.name)) {
      lookupRequest.current += 1;
      setLookupRuc({ status: 'idle', message: '' });
    }
    clearValidation(field.name);
    if (module.id === 'terceros' && field.name === 'nombre_comercial') {
      nombreComercialTocado.current = true;
      nombreComercialGenerado.current = '';
    }
    if (module.id === 'terceros' && field.name === 'numero_documento') {
      const datosPrevios = lookupDatosRuc.current;
      const nombreGeneradoPrevio = nombreComercialGenerado.current;
      const nombreComercialFueSugerido = !nombreComercialTocado.current && Boolean(nombreGeneradoPrevio);
      setValues((previous) => {
        const correspondeAlDatoConsultado = previous.numero_documento === datosPrevios.numero;
        return {
          ...previous,
          numero_documento: value,
          ...(correspondeAlDatoConsultado && previous.razon_social === datosPrevios.razonSocial ? { razon_social: '' } : {}),
          ...(correspondeAlDatoConsultado && datosPrevios.direccion && previous.direccion === datosPrevios.direccion ? { direccion: '' } : {}),
          ...(correspondeAlDatoConsultado && nombreComercialFueSugerido && previous.nombre_comercial === nombreGeneradoPrevio ? { nombre_comercial: '' } : {}),
        };
      });
      nombreComercialGenerado.current = '';
      lookupDatosRuc.current = { numero: '', razonSocial: '', direccion: '' };
      return;
    }
    if (field.name === 'moneda') setDocumentCurrency(value);
    if (field.name === 'condicion_pago' && value === 'credito') {
      setInstallments((current) => current.length ? current : [{ fecha_vencimiento: '', porcentaje: '100' }]);
    }
    const proponerNombreComercial = module.id === 'terceros'
      && field.name === 'razon_social'
      && !nombreComercialTocado.current
      && (!String(values.nombre_comercial ?? '').trim() || values.nombre_comercial === nombreComercialGenerado.current);
    const nombreComercialSugerido = proponerNombreComercial ? sugerirNombreComercial(value) : null;
    if (proponerNombreComercial) nombreComercialGenerado.current = nombreComercialSugerido;
    setValues((previous) => ({
      ...previous,
      [field.name]: value,
      ...(proponerNombreComercial ? { nombre_comercial: nombreComercialSugerido } : {}),
      ...(field.name === 'fecha' && previous.fecha !== value && ['ventas', 'cotizaciones'].includes(module.id) ? { tipo_cambio: '' } : {}),
      ...(field.name === 'moneda' && previous.moneda !== value ? { tipo_cambio: '' } : {}),
      ...(module.id === 'productos' && field.name === 'tipo' ? {
        controla_existencias: value === 'producto',
        ...(value !== 'producto' ? { controla_lotes: false, controla_vencimientos: false, controla_series: false } : {}),
      } : {}),
      ...(module.id === 'productos' && field.name === 'controla_existencias' && !value
        ? { controla_lotes: false, controla_vencimientos: false, controla_series: false }
        : {}),
      ...(module.id === 'productos' && field.name === 'controla_lotes'
        ? value ? { controla_series: false } : { controla_vencimientos: false }
        : {}),
      ...(module.id === 'productos' && field.name === 'controla_series' && value
        ? { controla_lotes: false, controla_vencimientos: false }
        : {}),
    }));
  }

  async function consultarRucSunat() {
    if (module.id !== 'terceros') return;
    const numero = String(values.numero_documento ?? '').trim();
    const tipoDocumento = values.tipo_documento || (/^\d{11}$/.test(numero) ? '6' : /^\d{8}$/.test(numero) ? '1' : '');
    if (!tipoDocumento) {
      setLookupRuc({ status: 'error', message: 'Ingresa un RUC de 11 dígitos o un DNI de 8 dígitos para identificar el tipo de documento.' });
      return;
    }

    if (!values.tipo_documento) {
      setValues((previous) => ({ ...previous, tipo_documento: tipoDocumento }));
    }

    if (tipoDocumento === '1') {
      if (!/^\d{8}$/.test(numero)) {
        setLookupRuc({ status: 'error', message: 'Ingresa un DNI de 8 dígitos.' });
        return;
      }
      setLookupRuc({ status: 'error', message: 'La consulta de DNI requiere acceso autorizado de RENIEC. Puedes completar esos datos manualmente.' });
      return;
    }

    if (!/^\d{11}$/.test(numero)) {
      setLookupRuc({ status: 'error', message: 'Ingresa un RUC de 11 dígitos para consultarlo en SUNAT.' });
      return;
    }

    const requestId = ++lookupRequest.current;
    setLookupRuc({ status: 'loading', message: 'Consultando SUNAT…' });
    try {
      const response = await apiRequest('/terceros/consulta-ruc', {
        token,
        method: 'POST',
        body: { numero_documento: numero },
      });
      if (requestId !== lookupRequest.current) return;
      const datos = response?.consulta;
      if (!datos?.razon_social || String(datos.numero_documento) !== numero) {
        throw new Error('SUNAT no devolvió datos utilizables para ese RUC.');
      }

      const direccionVaciaAlConsultar = !String(values.direccion ?? '').trim();
      const proponerNombreComercial = !nombreComercialTocado.current
        && (!String(values.nombre_comercial ?? '').trim() || values.nombre_comercial === nombreComercialGenerado.current);
      const nombreComercialSugerido = sugerirNombreComercial(datos.razon_social);
      if (proponerNombreComercial) nombreComercialGenerado.current = nombreComercialSugerido;
      setValues((previous) => ({
        ...previous,
        tipo_documento: '6',
        numero_documento: datos.numero_documento,
        razon_social: datos.razon_social,
        ...(proponerNombreComercial ? { nombre_comercial: nombreComercialSugerido } : {}),
        ...(datos.direccion && !String(previous.direccion ?? '').trim() ? { direccion: datos.direccion } : {}),
      }));
      lookupDatosRuc.current = {
        numero: String(datos.numero_documento),
        razonSocial: String(datos.razon_social),
        direccion: direccionVaciaAlConsultar ? String(datos.direccion ?? '') : '',
      };
      const fechaPadron = datos.fecha_corte_padron ? String(datos.fecha_corte_padron).split('-').reverse().join('/') : null;
      setLookupRuc({
        status: 'success',
        message: [
          `Razón social actualizada desde SUNAT (estado: ${datos.estado_ruc || 'sin dato'}).`,
          datos.direccion && fechaPadron ? `Domicilio sugerido del padrón SUNAT al ${fechaPadron}; revísalo antes de guardar.` : 'No hay domicilio disponible en el padrón local; puedes completarlo manualmente.',
          'Se sugirió un nombre comercial corto a partir de la razón social; puedes editarlo.',
        ].join(' '),
      });
    } catch (requestError) {
      if (requestId === lookupRequest.current) {
        setLookupRuc({ status: 'error', message: requestError.message || 'No se pudieron consultar los datos en SUNAT.' });
      }
    }
  }

  async function save(event) {
    event.preventDefault();
    setBusy(true);
    setError('');
    setFieldErrors({});
    try {
      const body = {};
      for (const field of module.fields) {
        if (field.name === 'descuento_documento_porcentaje' && !canApplyDiscounts) continue;
        const value = values[field.name];
        if (field.type === 'checkbox') body[field.name] = Boolean(value);
        else if (value !== '' && value !== undefined) body[field.name] = field.json ? JSON.parse(value) : value;
        else if (field.nullable && record) body[field.name] = null;
      }
      if (['ventas', 'cotizaciones'].includes(module.id) && values.condicion_pago === 'credito') {
        const scheduleError = paymentScheduleError(values.condicion_pago, values.fecha, installments);
        if (scheduleError) throw new Error(scheduleError);
        body.cuotas = installments.map((item) => ({
          fecha_vencimiento: item.fecha_vencimiento,
          porcentaje: String(item.porcentaje),
        }));
      }
      if (module.nestedItems) {
        if (lineItems.length === 0 || lineItems.some((item) => !item.producto_id || (module.nestedItems.withPrice && !item.precio_unitario))) {
          throw new Error('Completa al menos una línea con producto y valores decimales.');
        }
        if (module.nestedItems.withQuantity) {
          const invalidQuantity = lineItems.find((item) => !validPositiveQuantity(item.cantidad));
          if (invalidQuantity) throw new Error('Las cantidades deben ser positivas y tener como máximo seis decimales.');
        }
        if (module.nestedItems.withBonus && canApplyDiscounts) {
          const invalidBonus = lineItems.find((item) => !quantityPattern.test(String(item.cantidad_bonificada || '0'))
            || quantityUnits(String(item.cantidad_bonificada || '0')) > quantityUnits(String(item.cantidad)));
          if (invalidBonus) throw new Error('La cantidad bonificada debe ser cero o mayor y no puede superar la cantidad total de la línea.');
        }
        body.detalles = lineItems.map((item) => ({
          producto_id: Number(item.producto_id),
          ...(module.nestedItems.withQuantity ? { cantidad: String(item.cantidad) } : {}),
          ...(module.nestedItems.withBonus && canApplyDiscounts ? { cantidad_bonificada: String(item.cantidad_bonificada || '0') } : {}),
          ...(module.nestedItems.withPrice ? { precio_unitario: String(item.precio_unitario) } : {}),
          ...(module.nestedItems.withDiscount && canApplyDiscounts ? { porcentaje_descuento: String(item.porcentaje_descuento || '0') } : {}),
        }));
      }
      await onSubmit(body);
    } catch (requestError) {
      setError(requestError.message || 'Revisa el formato de los datos.');
      if (requestError.status === 422 && requestError.payload?.errors && typeof requestError.payload.errors === 'object') {
        setFieldErrors(requestError.payload.errors);
      }
    } finally { setBusy(false); }
  }

  const numeroDocumentoParaConsulta = String(values.numero_documento ?? '').trim();
  const tipoDocumentoParaConsulta = values.tipo_documento || (/^\d{11}$/.test(numeroDocumentoParaConsulta) ? '6' : /^\d{8}$/.test(numeroDocumentoParaConsulta) ? '1' : '');
  const campos = module.fields.filter((field) => (field.name !== 'descuento_documento_porcentaje' || canApplyDiscounts)
    && !(module.id === 'terceros' && field.type === 'checkbox')).map((field) => {
    const esCampoTipoCambio = field.name === 'tipo_cambio' && ['ventas', 'cotizaciones'].includes(module.id);
    if (esCampoTipoCambio && documentCurrency === company.codigo_moneda) return null;
    const validation = validationFor(field.name);
    const relatedConfig = relatedCatalogConfig(field);

    const deshabilitadoPorTrazabilidad = module.id === 'productos' && (
      (['controla_lotes', 'controla_series'].includes(field.name)
        && (values.tipo !== 'producto' || !values.controla_existencias)
        && !values[field.name])
      || (field.name === 'controla_vencimientos' && !values.controla_lotes && !values.controla_vencimientos)
    );

    return <Field key={field.name} label={field.label} required={field.required} inputId={validation.id} error={validation.message} errorId={validation.errorId} remoteControl={field.remoteSearch}>
      {esCampoTipoCambio && documentCurrency === 'USD' && company.codigo_moneda === 'PEN' ? <TipoCambioSunatField
        id={validation.id}
        attributes={validation.attributes}
        token={token}
        fecha={values.fecha}
        value={values.tipo_cambio}
        disabled={busy}
        onChange={(value) => change(field, { target: { value } })}
      />
        : esCampoTipoCambio ? <input id={validation.id} {...validation.attributes} inputMode="decimal" value={values[field.name]} onChange={(event) => change(field, event)} required={field.required} placeholder={`Unidades de ${company.codigo_moneda} por 1 ${documentCurrency}`} />
        : module.id === 'terceros' && field.name === 'numero_documento' ? <>
          <div className="document-lookup-control">
            <input id={validation.id} {...validation.attributes} value={values[field.name]} onChange={(event) => change(field, event)} required={field.required} maxLength={20} inputMode="numeric" autoComplete="off" />
            {tipoDocumentoParaConsulta !== '1' && <button type="button" className="secondary-button document-lookup-button" onClick={consultarRucSunat} disabled={busy || lookupRuc.status === 'loading'}>
              {lookupRuc.status === 'loading' ? 'Consultando…' : 'Consultar SUNAT'}
            </button>}
          </div>
          {tipoDocumentoParaConsulta === '1' && <small className="document-lookup-help">La consulta automática de DNI no está habilitada; completa la razón social manualmente.</small>}
          {lookupRuc.message && <small className={`document-lookup-message ${lookupRuc.status}`} role="status" aria-live="polite">{lookupRuc.message}</small>}
        </>
        : field.type === 'textarea' ? <textarea id={validation.id} {...validation.attributes} rows={field.json ? 5 : 3} value={values[field.name]} onChange={(event) => change(field, event)} required={field.required} maxLength={field.maxLength} />
        : field.type === 'checkbox' ? <span className="check-field"><input id={validation.id} {...validation.attributes} type="checkbox" checked={Boolean(values[field.name])} onChange={(event) => change(field, event)} disabled={busy || deshabilitadoPorTrazabilidad} /><span>{field.checkLabel ?? 'Sí, habilitar'}</span></span>
          : field.type === 'select' && field.taxOptions && !canViewTax ? <input id={validation.id} {...validation.attributes} value={values[field.name]} onChange={(event) => change(field, event)} maxLength="10" placeholder="Código de afectación" />
        : field.type === 'select' && field.remoteSearch ? <SelectorRemoto
          id={validation.id}
          token={token}
          endpoint={field.optionsEndpoint}
          collectionKey={field.optionsKey}
          optionLabel={field.optionLabel}
          optionValue={field.optionValue}
          label={field.label}
          value={values[field.name]}
          initialLabel={relatedLabels[field.name] ?? (field.selectedLabelPath ? String(getValue(record, field.selectedLabelPath.split('.')) ?? '') : '')}
          required={field.required}
          optional={field.optional}
          disabled={busy}
          attributes={validation.attributes}
          appearance="chosen"
          onCreateMissing={relatedConfig ? (searchTerm) => openRelatedCatalog(field, searchTerm) : undefined}
          createMissingLabel={relatedConfig?.actionLabel}
          onChange={(value, seleccion) => {
            change(field, { target: { value } });
            if (field.name === 'lista_precio_id') {
              const siguienteMoneda = seleccion?.moneda ?? company.codigo_moneda;
              setDocumentCurrency(siguienteMoneda);
              setValues((previous) => ({ ...previous, moneda: siguienteMoneda, tipo_cambio: '' }));
            }
          }}
        />
          : field.type === 'select' ? <select id={validation.id} {...validation.attributes} value={values[field.name]} onChange={(event) => change(field, event)} required={field.required} disabled={busy || (module.id === 'cotizaciones' && field.name === 'moneda' && Boolean(values.lista_precio_id))}><option value="">{field.optional ? 'Sin asignar' : 'Selecciona una opción'}</option>{(field.options ?? choices[field.name] ?? []).map((option) => <option key={option[0]} value={option[0]}>{option[1]}</option>)}</select>
              : <input id={validation.id} {...validation.attributes} type={field.type ?? 'text'} inputMode={field.inputMode} min={field.type === 'number' ? '0' : undefined} step={field.step} minLength={field.minLength} maxLength={field.maxLength} pattern={field.pattern} value={values[field.name]} onChange={(event) => change(field, event)} required={field.required} />}
      {relatedForm?.field === field.name && <fieldset className="inline-related-master" aria-busy={relatedSaving}>
        <legend>{relatedForm.config.title}</legend>
        <p className="inline-related-master-help">{relatedForm.config.help ?? 'Se guardara en esta empresa y quedara seleccionado en el producto. El catalogo estandar SUNAT se carga por separado.'}</p>
        {relatedForm.config.fields.map((relatedField) => {
          const inputId = `related-${module.id}-${field.name}-${relatedField.name}`;
          const message = Array.isArray(relatedErrors[relatedField.name]) ? relatedErrors[relatedField.name][0] : relatedErrors[relatedField.name];
          const errorId = `${inputId}-error`;
          return <Field key={relatedField.name} label={relatedField.label} required={relatedField.required} inputId={inputId} error={message} errorId={errorId}>
            <input id={inputId} type={relatedField.type ?? 'text'} value={relatedForm.values[relatedField.name] ?? ''} onChange={(event) => changeRelatedCatalog(relatedField.name, event.target.value)} maxLength={relatedField.maxLength} required={relatedField.required} aria-invalid={Boolean(message)} aria-describedby={message ? errorId : undefined} disabled={relatedSaving} />
          </Field>;
        })}
        {relatedMessage && <p className="inline-related-master-error" role="alert">{relatedMessage}</p>}
        <div className="inline-related-master-actions"><button type="button" className="secondary-button" onClick={() => { setRelatedForm(null); setRelatedMessage(''); setRelatedErrors({}); }} disabled={relatedSaving}>Cancelar</button><button type="button" className="primary-button" onClick={saveRelatedCatalog} disabled={relatedSaving}>{relatedSaving ? 'Guardando…' : 'Guardar y seleccionar'}</button></div>
      </fieldset>}
      {field.help && <small className="document-lookup-help">{field.help}</small>}
    </Field>;
  });

  const seccionesProducto = module.id === 'productos' ? [
    {
      titulo: 'Identificación',
      ayuda: 'Completa código, nombre, tipo y unidad. La unidad es obligatoria; categoría y código de barras son opcionales.',
      nombres: ['codigo', 'nombre', 'tipo', 'unidad_medida_id', 'categoria_id', 'codigo_barras'],
    },
    {
      titulo: 'Precios y características',
      ayuda: 'El precio de venta es el precio habitual. Costo, peso y volumen son referenciales y pueden dejarse vacíos.',
      nombres: ['precio_venta', 'precio_compra_referencial', 'tipo_afectacion_tributaria', 'peso_unitario_kg', 'volumen_unitario_m3'],
    },
    {
      titulo: 'Inventario y estado',
      ayuda: 'El stock se controla por almacén y no exige trazabilidad individual. Puedes dejarla sin activar, elegir lotes o elegir números de serie; lote y serie no se combinan. El vencimiento se registra por lote.',
      nombres: ['controla_existencias', 'controla_lotes', 'controla_vencimientos', 'controla_series', 'activo'],
    },
  ].map((seccion) => ({ ...seccion, campos: campos.filter((campo) => seccion.nombres.includes(campo.key)) })) : [];
  return <div className="modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose(); }}><section className="modal-card" role="dialog" aria-modal="true" aria-labelledby="modal-title"><header className="modal-head"><div><span className="eyebrow">{module.id === 'cotizaciones' && record ? 'EDITAR BORRADOR' : record ? 'EDITAR REGISTRO' : 'NUEVO REGISTRO'}</span><h2 id="modal-title">{module.id === 'cotizaciones' ? record ? `Editar cotización ${record.numero}` : 'Nueva cotización' : record ? `Editar ${module.label.toLowerCase()}` : `Crear en ${module.label.toLowerCase()}`}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    <form className="stack-form modal-form" onSubmit={save}>
      {module.nestedItems ? <fieldset className="document-header-fieldset"><legend>Cabecera del documento</legend><div className="document-header-grid">{campos}</div></fieldset> : module.id === 'productos' ? <div className="product-form-sections">{seccionesProducto.map((seccion, index) => <fieldset className="product-form-section" key={seccion.titulo}><legend>{index + 1}. {seccion.titulo}</legend><p>{seccion.ayuda}</p><div className="product-form-grid">{seccion.campos}</div></fieldset>)}</div> : module.id === 'terceros' ? <div className="tercero-form-layout">
        <div className="tercero-form-grid">{campos}</div>
        <div className="tercero-flags-grid">
          <fieldset className="tercero-flags-group"><legend>Tipo de relación</legend><div className="tercero-flags-options">
            {[['es_cliente', 'Cliente'], ['es_proveedor', 'Proveedor']].map(([name, label]) => {
              const validation = validationFor(name);
              return <div className="tercero-flag-wrap" key={name}><label className="tercero-flag-option" htmlFor={validation.id}><input id={validation.id} {...validation.attributes} type="checkbox" checked={Boolean(values[name])} onChange={(event) => change({ name, type: 'checkbox' }, event)} /><span>{label}</span></label>{validation.message && <span className="field-validation-error" id={validation.errorId}>{validation.message}</span>}</div>;
            })}
          </div></fieldset>
          <fieldset className="tercero-flags-group"><legend>Estado</legend>{(() => {
            const validation = validationFor('activo');
            return <div className="tercero-flag-wrap"><label className="tercero-flag-option" htmlFor={validation.id}><input id={validation.id} {...validation.attributes} type="checkbox" checked={Boolean(values.activo)} onChange={(event) => change({ name: 'activo', type: 'checkbox' }, event)} /><span>Activo</span></label>{validation.message && <span className="field-validation-error" id={validation.errorId}>{validation.message}</span>}</div>;
          })()}</fieldset>
        </div>
      </div> : campos}
      {['ventas', 'cotizaciones'].includes(module.id) && values.condicion_pago === 'credito' && <fieldset className="installments-fieldset"><legend>Programación de cuotas</legend><p className="installments-help">Las fechas deben ser posteriores a la fecha del documento y estar en orden. El backend calcula cada importe; aquí solo se envían fechas y porcentajes.</p>
        {installments.map((item, index) => {
          const fechaPath = `cuotas.${index}.fecha_vencimiento`;
          const porcentajePath = `cuotas.${index}.porcentaje`;
          const fechaValidation = validationFor(fechaPath);
          const porcentajeValidation = validationFor(porcentajePath);

          return <div className="installment-edit-row" key={`${module.id}-installment-${index}`}>
          <span className="installment-number">Cuota {index + 1}</span>
          <Field label="Vencimiento" required inputId={fechaValidation.id} error={fechaValidation.message} errorId={fechaValidation.errorId}><input id={fechaValidation.id} {...fechaValidation.attributes} type="date" value={item.fecha_vencimiento} min={values.fecha || undefined} onChange={(event) => { clearValidation(fechaPath); setInstallments((current) => current.map((entry, rowIndex) => rowIndex === index ? { ...entry, fecha_vencimiento: event.target.value } : entry)); }} required /></Field>
          <Field label="Porcentaje (%)" required inputId={porcentajeValidation.id} error={porcentajeValidation.message} errorId={porcentajeValidation.errorId}><input id={porcentajeValidation.id} {...porcentajeValidation.attributes} inputMode="decimal" value={item.porcentaje} onChange={(event) => { clearValidation(porcentajePath); setInstallments((current) => current.map((entry, rowIndex) => rowIndex === index ? { ...entry, porcentaje: event.target.value } : entry)); }} required /></Field>
          <button type="button" className="remove-line" aria-label={`Quitar cuota ${index + 1}`} onClick={() => { clearValidationPrefix('cuotas.'); setInstallments((current) => current.filter((_, rowIndex) => rowIndex !== index)); }} disabled={installments.length <= 1}>×</button>
        </div>;
        })}
        <small className={`installments-total ${paymentPercentageTotal(installments) === '100.0000' ? 'balanced' : ''}`}>Suma actual: {paymentPercentageTotal(installments)}% (debe ser exactamente 100.0000%).</small>
        <button type="button" className="action-link add-line" onClick={() => { clearValidationPrefix('cuotas.'); setInstallments((current) => [...current, { fecha_vencimiento: '', porcentaje: '0' }]); }} disabled={installments.length >= 60}>+ Agregar cuota ({installments.length}/60)</button>
      </fieldset>}
      {['ventas', 'cotizaciones'].includes(module.id) && !canApplyDiscounts && <p className="permission-footnote">Los descuentos solo se editan con el permiso ventas.descuentos.aplicar.</p>}
      {module.nestedItems && <fieldset className="line-items-fieldset"><legend>{module.nestedItems.label}</legend>{lineItems.map((item, index) => {
        const productoPath = `detalles.${index}.producto_id`;
        const cantidadPath = `detalles.${index}.cantidad`;
        const precioPath = `detalles.${index}.precio_unitario`;
        const descuentoPath = `detalles.${index}.porcentaje_descuento`;
        const productoValidation = validationFor(productoPath);
        const cantidadValidation = validationFor(cantidadPath);
        const precioValidation = validationFor(precioPath);
        const descuentoValidation = validationFor(descuentoPath);
        const bonusValidation = validationFor(`detalles.${index}.cantidad_bonificada`);
        const detalleCalculado = cotizacionPrevia?.datos?.detalles?.[index];

        return <div className={`line-item-row${module.nestedItems.withBonus ? ' bonus-line-item-row' : ''}`} key={`${module.id}-line-${index}`}>
          <div className="line-item-control"><SelectorRemoto
            id={productoValidation.id}
            token={token}
            endpoint={module.nestedItems.endpoint}
            collectionKey={module.nestedItems.key}
            optionLabel="nombre"
            label={`Producto de la línea ${index + 1}`}
            value={item.producto_id}
            initialLabel={item.producto?.codigo && item.producto?.nombre ? `${item.producto.codigo} — ${item.producto.nombre}${item.producto.tipo === 'servicio' ? ' · Servicio' : item.producto.tipo === 'producto' && item.producto.controla_existencias ? ' · Inventariable' : ''}` : item.producto?.nombre ?? ''}
            required
            disabled={busy}
            attributes={productoValidation.attributes}
            appearance={module.nestedItems ? 'chosen' : 'native'}
            filtrarProductosComerciales={['ventas', 'cotizaciones'].includes(module.id)}
            onChange={(value, producto) => {
              clearValidation(productoPath);
              setLineItems((previous) => previous.map((entry, itemIndex) => itemIndex === index
                ? { ...entry, producto_id: value, producto }
                : entry));
            }}
          />{productoValidation.message && <span className="field-validation-error" id={productoValidation.errorId}>{productoValidation.message}</span>}{module.id === 'cotizaciones' && <div className="quote-line-pricing" aria-live="polite"><span>Precio unitario · {cotizacionPrevia?.datos?.moneda ?? company.codigo_moneda}</span><strong>{detalleCalculado ? importeVisual(detalleCalculado.precio_unitario) : cotizacionPrevia?.estado === 'cargando' ? 'Calculando…' : 'Se obtiene del producto o lista'}</strong>{detalleCalculado && <small>Total de línea: {cotizacionPrevia.datos.moneda} {importeVisual(detalleCalculado.total)}</small>}</div>}</div>
          {module.nestedItems.withQuantity && <div className="line-item-control"><label className="line-item-label" htmlFor={cantidadValidation.id}>Cantidad</label><input id={cantidadValidation.id} {...cantidadValidation.attributes} aria-label={`Cantidad de la línea ${index + 1}`} inputMode="decimal" value={item.cantidad} onChange={(event) => { clearValidation(cantidadPath); setLineItems((previous) => previous.map((entry, itemIndex) => itemIndex === index ? { ...entry, cantidad: event.target.value } : entry)); }} placeholder="Ej. 1" />{cantidadValidation.message && <span className="field-validation-error" id={cantidadValidation.errorId}>{cantidadValidation.message}</span>}</div>}
          {module.nestedItems.withBonus && canApplyDiscounts && <BonificacionCantidadField id={`bonus-cantidad-${module.id}-${index}`} value={item.cantidad_bonificada ?? '0'} disabled={busy} error={bonusValidation.message} errorId={bonusValidation.errorId} onChange={(event) => { clearValidation(`detalles.${index}.cantidad_bonificada`); setLineItems((previous) => previous.map((entry, itemIndex) => itemIndex === index ? { ...entry, cantidad_bonificada: event.target.value } : entry)); }} />}
          {module.nestedItems.withPrice && <div className="line-item-control"><label className="line-item-label" htmlFor={precioValidation.id}>Precio unitario</label><input id={precioValidation.id} {...precioValidation.attributes} aria-label={`Precio unitario de la línea ${index + 1}`} inputMode="decimal" value={item.precio_unitario} onChange={(event) => { clearValidation(precioPath); setLineItems((previous) => previous.map((entry, itemIndex) => itemIndex === index ? { ...entry, precio_unitario: event.target.value } : entry)); }} placeholder="Ej. 12.50" />{precioValidation.message && <span className="field-validation-error" id={precioValidation.errorId}>{precioValidation.message}</span>}</div>}
          {module.nestedItems.withDiscount && canApplyDiscounts && <div className="line-item-control"><label className="line-item-label" htmlFor={descuentoValidation.id}>Descuento (%)</label><input id={descuentoValidation.id} {...descuentoValidation.attributes} aria-label={`Descuento de línea ${index + 1} en porcentaje`} inputMode="decimal" value={item.porcentaje_descuento} onChange={(event) => { clearValidation(descuentoPath); setLineItems((previous) => previous.map((entry, itemIndex) => itemIndex === index ? { ...entry, porcentaje_descuento: event.target.value } : entry)); }} placeholder="Ej. 5" />{descuentoValidation.message && <span className="field-validation-error" id={descuentoValidation.errorId}>{descuentoValidation.message}</span>}</div>}
          <button type="button" className="remove-line" aria-label={`Quitar línea ${index + 1}`} onClick={() => { clearValidationPrefix('detalles.'); setLineItems((previous) => previous.filter((_, itemIndex) => itemIndex !== index)); }}>×</button>
        </div>;
      })}<button type="button" className="action-link add-line" onClick={() => { clearValidationPrefix('detalles.'); setLineItems((previous) => [...previous, { producto_id: '', cantidad: '', cantidad_bonificada: '', precio_unitario: '', porcentaje_descuento: '' }]); }}>+ Agregar línea</button>{module.id === 'cotizaciones' && <section className="quote-totals-preview" aria-live="polite" aria-label="Totales calculados de la cotización"><div className="quote-totals-heading"><strong>Resumen de cotización</strong><span>{cotizacionPrevia?.datos?.moneda ?? company.codigo_moneda} · cálculo según catálogo y configuración empresarial</span></div>{cotizacionPrevia?.estado === 'lista' ? <><dl><div><dt>Subtotal</dt><dd>{cotizacionPrevia.datos.moneda} {importeVisual(cotizacionPrevia.datos.subtotal)}</dd></div><div><dt>Descuentos</dt><dd>{cotizacionPrevia.datos.moneda} {importeVisual(cotizacionPrevia.datos.total_descuento)}</dd></div><div><dt>Base imponible</dt><dd>{cotizacionPrevia.datos.moneda} {importeVisual(cotizacionPrevia.datos.base_imponible)}</dd></div><div><dt>Impuestos configurados (IGV cuando corresponda)</dt><dd>{cotizacionPrevia.datos.moneda} {importeVisual(cotizacionPrevia.datos.total_impuesto)}</dd></div><div className="quote-grand-total"><dt>Total</dt><dd>{cotizacionPrevia.datos.moneda} {importeVisual(cotizacionPrevia.datos.total)}</dd></div></dl><small>Vista previa calculada por la API. El servidor vuelve a calcular al guardar; este documento no es factura ni boleta.</small></> : cotizacionPrevia?.estado === 'cargando' ? <p role="status">Calculando precios e impuestos…</p> : cotizacionPrevia?.estado === 'error' ? <p className="quote-preview-error" role="status">No se pudo calcular: {cotizacionPrevia.mensaje}</p> : <p>Selecciona cliente, fechas, producto y cantidad para ver subtotal, base imponible, impuestos y total.</p>}</section>}<small className="decimal-note">La cantidad es física total. Las unidades bonificadas se despachan, pero no se cobran ni generan cuenta por cobrar. Los precios e importes calculados son de referencia comercial; la API los confirma al guardar.</small></fieldset>}
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose}>Cancelar</button><button className="primary-button" disabled={busy}>{busy ? 'Guardando…' : 'Guardar registro'}</button></div></form>
  </section></div>;
}

function RolePermissions({ role, token, canEdit, canUpdate, onClose, onNotice }) {
  const [permissions, setPermissions] = useState([]);
  const [catalog, setCatalog] = useState([]);
  const [name, setName] = useState(role.name ?? '');
  const [description, setDescription] = useState(role.descripcion ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let live = true;
    Promise.all([apiRequest(`/roles/${role.id}/permisos`, { token }), apiRequest('/permisos', { token })])
      .then(([assigned, available]) => {
        if (!live) return;
        setPermissions((assigned?.permisos ?? []).map((item) => Number(item.id)));
        setCatalog(collectionFrom(available, 'permisos').filter((item) => !item.name?.startsWith('plataforma.')));
      })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [role.id, token]);

  async function savePermissions() {
    setBusy(true);
    try {
      await apiRequest(`/roles/${role.id}/permisos`, { token, method: 'PUT', body: { permisos: permissions } });
      onNotice({ type: 'success', text: 'Permisos del rol actualizados.' });
      onClose();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  async function saveRole(event) {
    event.preventDefault();
    setBusy(true);
    try {
      await apiRequest(`/roles/${role.id}`, { token, method: 'PATCH', body: { nombre: name, descripcion: description } });
      onNotice({ type: 'success', text: 'Rol actualizado.' });
      onClose();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card role-modal" role="dialog" aria-modal="true" aria-labelledby="role-title"><header className="modal-head"><div><span className="eyebrow">DETALLE DE ROL</span><h2 id="role-title">{role.name}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    {canUpdate && !role.codigo_sistema && <form className="role-edit-form" onSubmit={saveRole}><Field label="Nombre"><input value={name} onChange={(event) => setName(event.target.value)} required /></Field><Field label="Descripción"><input value={description} onChange={(event) => setDescription(event.target.value)} maxLength="500" /></Field><button className="secondary-button" disabled={busy}>Guardar nombre y descripción</button></form>}
    <div className="permission-list-head"><strong>Permisos empresariales</strong><small>Los permisos de plataforma no se muestran en esta lista.</small></div>
    <div className="permission-list">{catalog.map((permission) => <label key={permission.id} className="permission-row"><span><strong>{permission.name}</strong><small>{permission.description || permission.descripcion || permission.guard_name}</small></span><input type="checkbox" checked={permissions.includes(Number(permission.id))} disabled={!canEdit || busy || Boolean(role.codigo_sistema)} onChange={(event) => setPermissions((previous) => event.target.checked ? [...previous, Number(permission.id)] : previous.filter((id) => id !== Number(permission.id)))} /></label>)}</div>
    {canEdit && !role.codigo_sistema && <div className="form-actions"><button className="secondary-button" onClick={onClose}>Cancelar</button><button className="primary-button" onClick={savePermissions} disabled={busy || Boolean(error)}>{busy ? 'Guardando…' : 'Guardar permisos'}</button></div>}
    {role.codigo_sistema && <p className="system-role-note">Este rol está protegido por el sistema; sus permisos no pueden cambiarse desde la gestión ordinaria.</p>}
  </section></div>;
}

function MemberRoles({ row, token, canManage, onClose, onNotice }) {
  const userId = getValue(row, ['usuario', 'id']);
  const nombreMiembro = memberRowTarget(row);
  const [roles, setRoles] = useState([]);
  const [available, setAvailable] = useState([]);
  const [roleId, setRoleId] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [reloadKey, setReloadKey] = useState(0);
  useEffect(() => {
    let live = true;
    Promise.all([apiRequest(`/usuarios/${userId}/roles`, { token }), apiRequest('/roles', { token })])
      .then(([assigned, all]) => {
        if (!live) return;
        setRoles(assigned?.roles ?? []);
        setAvailable(collectionFrom(all, 'roles'));
      })
      .catch((requestError) => { if (live) setError(requestError.message); });
    return () => { live = false; };
  }, [token, userId, reloadKey]);
  async function assign(event) {
    event.preventDefault();
    if (!roleId) return;
    setBusy(true);
    try {
      await apiRequest(`/usuarios/${userId}/roles`, { token, method: 'POST', body: { rol_id: Number(roleId) } });
      onNotice({ type: 'success', text: 'Rol asignado dentro de la empresa activa.' });
      setRoleId('');
      setReloadKey((key) => key + 1);
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }
  async function remove(role) {
    if (!window.confirm(`¿Retirar el rol «${role.name}»? La API protege al último administrador.`)) return;
    setBusy(true);
    try {
      await apiRequest(`/usuarios/${userId}/roles/${role.id}`, { token, method: 'DELETE' });
      onNotice({ type: 'success', text: 'Rol retirado.' });
      setReloadKey((key) => key + 1);
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }
  return <div className="modal-backdrop"><section className="modal-card" role="dialog" aria-modal="true" aria-labelledby="member-role-title"><header className="modal-head"><div><span className="eyebrow">MEMBRESÍA ACTIVA</span><h2 id="member-role-title">Roles de {getValue(row, ['usuario', 'nombre'])}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {error && <div className="notice error" role="alert" aria-live="assertive" aria-atomic="true"><span aria-hidden="true">!</span><p>{error}</p></div>}
    <div className="permission-list">{roles.map((role) => <div className="permission-row" key={role.id}><span><strong>{role.name}</strong><small>{role.codigo_sistema ? 'Rol de sistema' : 'Rol personalizado'}</small></span>{canManage && <button className="action-link danger-link" aria-label={`Retirar rol ${role.name} de ${nombreMiembro}`} disabled={busy} onClick={() => remove(role)}>Retirar</button>}</div>)}{roles.length === 0 && <p className="muted">Este usuario no tiene roles asignados.</p>}</div>
    {canManage && <form className="role-assign-form" onSubmit={assign}><Field label="Agregar un rol"><select value={roleId} onChange={(event) => setRoleId(event.target.value)} required><option value="">Selecciona un rol</option>{available.filter((item) => !roles.some((role) => Number(role.id) === Number(item.id))).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></Field><button className="primary-button" disabled={busy || !roleId}>Asignar rol</button></form>}
    <div className="form-actions"><button className="secondary-button" onClick={onClose}>Cerrar</button></div>
  </section></div>;
}

function Field({ label, required, children, inputId, error, errorId, remoteControl = false }) {
  if (remoteControl) {
    return <div className="field-control-group">
      <label className="form-field" htmlFor={inputId}><span>{label}{required && <b> *</b>}</span></label>
      {children}
      {error && <span className="field-validation-error" id={errorId}>{error}</span>}
    </div>;
  }

  return <div className="field-control-group">
    <label className="form-field" htmlFor={inputId}><span>{label}{required && <b> *</b>}</span>{children}</label>
    {error && <span className="field-validation-error" id={errorId}>{error}</span>}
  </div>;
}

function Notice({ notice, onClose, onRetry, retryLabel = 'Reintentar', retryDisabled = false }) {
  const success = notice.type === 'success';
  return <div className={`notice ${success ? 'success' : 'error'}`} role={success ? 'status' : 'alert'} aria-live={success ? 'polite' : 'assertive'} aria-atomic="true"><span aria-hidden="true">{success ? '✓' : '!'}</span><p>{notice.text}</p>{onRetry && <button type="button" className="text-button" onClick={onRetry} disabled={retryDisabled}>{retryLabel}</button>}{onClose && <button type="button" onClick={onClose} aria-label="Cerrar aviso">×</button>}</div>;
}

export default App;
