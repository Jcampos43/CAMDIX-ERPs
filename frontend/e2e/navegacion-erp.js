import { expect } from '@playwright/test';

const ITEMS = [
  { label: 'Inicio', route: 'inicio', group: null, aliases: ['Inicio'] },
  { label: 'Cotizaciones', route: 'comercial/cotizaciones', group: 'Comercial', aliases: ['Cotizaciones'] },
  { label: 'Pedidos y notas de venta', route: 'comercial/pedidos-y-notas-de-venta', group: 'Comercial', aliases: ['Ventas', 'Pedidos', 'Pedidos y notas de venta', 'Notas de venta'] },
  { label: 'Facturación', route: 'comercial/facturacion', group: 'Comercial', aliases: ['Facturación', 'Documentos de venta', 'Notas de crédito', 'Notas de débito', 'Documentos financieros (no fiscales)', 'Notas de crédito comerciales', 'Notas de débito comerciales'] },
  { label: 'Listas de precios', route: 'comercial/listas-de-precios', group: 'Comercial', aliases: ['Listas de precios'] },
  { label: 'Reportes', route: 'comercial/reportes', group: 'Comercial', aliases: ['Reportes'] },
  { label: 'Órdenes y recepciones', route: 'compras/ordenes-y-recepciones', group: 'Compras', aliases: ['Compras', 'Órdenes y recepciones'] },
  { label: 'Facturas de proveedores', route: 'compras/facturas-de-proveedores', group: 'Compras', aliases: ['Facturas de proveedor', 'Facturas de proveedores'] },
  { label: 'Existencias', route: 'almacenes/existencias', group: 'Almacenes', aliases: ['Existencias'] },
  { label: 'Conteos y ajustes', route: 'almacenes/conteos-y-ajustes', group: 'Almacenes', aliases: ['Conteos y ajustes'] },
  { label: 'Niveles de stock', route: 'almacenes/niveles-de-stock', group: 'Almacenes', aliases: ['Niveles de stock'] },
  { label: 'Trazabilidad de inventario', route: 'almacenes/trazabilidad', group: 'Almacenes', aliases: ['Lotes, series y vencimientos', 'Trazabilidad de inventario'] },
  { label: 'Kardex', route: 'almacenes/kardex', group: 'Almacenes', aliases: ['Kardex'] },
  { label: 'Recálculo retroactivo', route: 'almacenes/recalculo-retroactivo', group: 'Almacenes', aliases: ['Recálculo retroactivo'] },
  { label: 'Fórmulas de producción', route: 'almacenes/formulas-de-produccion', group: 'Almacenes', aliases: ['Fórmulas de producción'] },
  { label: 'Órdenes de producción', route: 'almacenes/ordenes-de-produccion', group: 'Almacenes', aliases: ['Órdenes de producción'] },
  { label: 'Seguimiento de importaciones', route: 'compras/importaciones', group: 'Compras', aliases: ['Seguimiento de importaciones', 'Importaciones'] },
  { label: 'Reporte de fabricación', route: 'almacenes/reporte-de-fabricacion', group: 'Almacenes', aliases: ['Reporte de fabricacion', 'Avance de fabricacion'] },
  { label: 'Contabilidad preliminar', route: 'contabilidad/borradores', group: 'Contabilidad', aliases: ['Contabilidad preliminar', 'Preparacion contable'] },
  { label: 'Cuentas por cobrar', route: 'tesoreria/cuentas-por-cobrar', group: 'Tesorería', aliases: ['Cuentas por cobrar'] },
  { label: 'Cuentas por pagar', route: 'tesoreria/cuentas-por-pagar', group: 'Tesorería', aliases: ['Cuentas por pagar'] },
  { label: 'Antigüedad de saldos', route: 'tesoreria/antiguedad-de-saldos', group: 'Tesorería', aliases: ['Antigüedad de saldos'] },
  { label: 'Cobranzas', route: 'tesoreria/cobranzas', group: 'Tesorería', aliases: ['Cobros', 'Cobranzas'] },
  { label: 'Pagos', route: 'tesoreria/pagos', group: 'Tesorería', aliases: ['Pagos'] },
  { label: 'Cajas', route: 'tesoreria/cajas', group: 'Tesorería', aliases: ['Cajas'] },
  { label: 'Sesiones de caja', route: 'tesoreria/sesiones-de-caja', group: 'Tesorería', aliases: ['Sesiones de caja'] },
  { label: 'Cuentas bancarias', route: 'tesoreria/cuentas-bancarias', group: 'Tesorería', aliases: ['Cuentas bancarias'] },
  { label: 'Conciliación bancaria', route: 'tesoreria/conciliacion-bancaria', group: 'Tesorería', aliases: ['Conciliación bancaria'] },
  { label: 'Medios de pago', route: 'tesoreria/medios-de-pago', group: 'Tesorería', aliases: ['Medios de pago'] },
  { label: 'Movimientos', route: 'tesoreria/movimientos', group: 'Tesorería', aliases: ['Movimientos de tesorería', 'Movimientos'] },
  { label: 'Clientes y proveedores', route: 'maestros/terceros', group: 'Maestros', aliases: ['Clientes y proveedores'] },
  { label: 'Productos y servicios', route: 'maestros/productos-y-servicios', group: 'Maestros', aliases: ['Productos y servicios'] },
  { label: 'Categorías', route: 'maestros/categorias', group: 'Maestros', aliases: ['Categorías'] },
  { label: 'Unidades de medida', route: 'maestros/unidades-de-medida', group: 'Maestros', aliases: ['Unidades de medida'] },
  { label: 'Almacenes', route: 'maestros/almacenes', group: 'Maestros', aliases: ['Almacenes'] },
  { label: 'Sucursales', route: 'maestros/sucursales', group: 'Maestros', aliases: ['Sucursales'] },
  { label: 'Tipos de cambio', route: 'maestros/tipos-de-cambio', group: 'Maestros', aliases: ['Tipos de cambio'] },
  { label: 'Empresa', route: 'administracion/empresa', group: 'Administración', aliases: ['Perfil de empresa', 'Empresa'] },
  { label: 'Configuración', route: 'administracion/configuracion', group: 'Administración', aliases: ['Configuración'] },
  { label: 'Política contable', route: 'administracion/politica-contable', group: 'Administración', aliases: ['Política contable'] },
  { label: 'Usuarios', route: 'administracion/usuarios', group: 'Administración', aliases: ['Usuarios'] },
  { label: 'Roles y permisos', route: 'administracion/roles-y-permisos', group: 'Administración', aliases: ['Roles y permisos'] },
];

function normalize(value) {
  return String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
}

function resolveItem(name) {
  const matches = ITEMS.filter((item) => item.aliases.some((alias) => (
    name instanceof RegExp ? name.test(alias) : normalize(alias) === normalize(name)
  )));
  if (matches.length !== 1) {
    throw new Error(`La navegación E2E debe resolver un único destino para: ${String(name)}`);
  }

  return matches[0];
}

export function grupoNavegacion(page, label) {
  return page.locator('#erp-sidebar').getByRole('button', { name: label, exact: true });
}

export function enlaceNavegacion(page, name) {
  const item = resolveItem(name);
  return page.locator(`#erp-sidebar a.erp-nav-link[href="#/${item.route}"]`);
}

export function enlaceNavegacionEnArbol(page, name) {
  const item = resolveItem(name);
  return page.locator(`#erp-sidebar .erp-nav-link[href="#/${item.route}"]`);
}

export async function expandirGrupoNavegacion(page, name) {
  const item = resolveItem(name);
  if (!item.group) return;

  const grupo = grupoNavegacion(page, item.group);
  if (await grupo.getAttribute('aria-expanded') !== 'true') {
    await grupo.click();
  }
}

export async function mostrarEnlaceNavegacion(page, name) {
  await expandirGrupoNavegacion(page, name);
  return enlaceNavegacion(page, name);
}

export async function navegarA(page, name) {
  const item = resolveItem(name);
  if (await page.evaluate(() => window.matchMedia('(max-width: 650px)').matches)
    && await page.locator('#erp-sidebar').getAttribute('aria-modal') !== 'true') {
    await page.getByRole('button', { name: 'Abrir menú de navegación' }).click();
  }
  await expandirGrupoNavegacion(page, name);
  await enlaceNavegacion(page, name).click();
  await expect(page).toHaveURL(new RegExp(`#/${item.route.replaceAll('/', '\\/')}$`));

  const destino = typeof name === 'string' ? normalize(name) : '';
  const pestañaPedidosNotas = destino === 'notas de venta' ? 'Notas de venta generadas' : null;
  const pestañaFacturacion = {
    'documentos financieros (no fiscales)': 'Documentos de venta',
    'notas de credito comerciales': 'Notas de crédito',
    'notas de debito comerciales': 'Notas de débito',
  }[destino];
  if (pestañaPedidosNotas) await page.getByRole('button', { name: pestañaPedidosNotas, exact: true }).click();
  if (pestañaFacturacion) await page.getByRole('tab', { name: pestañaFacturacion, exact: true }).click();
}
