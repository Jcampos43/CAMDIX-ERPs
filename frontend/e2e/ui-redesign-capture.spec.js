import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import process from 'node:process';
import { RUTAS_ERP } from '../src/navegacion.js';

const company = {
  id: 7001,
  razon_social: 'Empresa Demo Ficticia S.A.C.',
  nombre_comercial: 'Demo Ficticia',
  numero_documento: '20123456789',
  codigo_moneda: 'PEN',
  zona_horaria: 'America/Lima',
};

function permisosAplicacion() {
  const app = readFileSync(resolve('src/App.jsx'), 'utf8');
  return [...new Set([...app.matchAll(/permission:\s*'([^']+)'/g)].map((match) => match[1]))];
}

async function prepararDemoFicticia(page) {
  let empresaActiva = false;
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const answer = (status, body) => route.fulfill({
      status,
      contentType: 'application/json; charset=utf-8',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/login' && request.method() === 'POST') return answer(200, { token: 'ui-capture-fictional-pat' });
    if (path === '/api/auth/me') return answer(200, { user: { id: 7002, name: 'Operador de demostración', email: 'operador@demo.cam.test' } });
    if (path === '/api/empresas') return answer(200, { empresas: [company] });
    if (path === '/api/empresa-activa' && request.method() === 'GET') {
      return empresaActiva ? answer(200, { empresa: company }) : answer(409, { message: 'Selecciona una empresa para continuar.' });
    }
    if (path === '/api/empresa-activa' && request.method() === 'PUT') {
      empresaActiva = true;
      return answer(200, { empresa: company });
    }
    if (path === '/api/permisos/efectivos') return answer(200, { empresa_id: company.id, permisos: [...permisosAplicacion(), 'terceros.crear', 'productos.crear', 'ventas.cotizaciones.crear', 'ventas.cotizaciones.ver', 'ventas.descuentos.aplicar', 'configuracion.ver', 'reportes.exportar'] });
    if (path === '/api/suscripcion') return answer(200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false } });
    if (path === '/api/productos') return answer(200, { productos: { data: [
      { id: 1, codigo: 'SKU-002', nombre: 'Mango deshidratado', tipo: 'producto', unidad_medida: { descripcion: 'Unidad' }, precio_venta: '14.50', activo: true },
      { id: 2, codigo: 'SKU-001', nombre: 'Servicio de instalación', tipo: 'servicio', unidad_medida: { descripcion: 'Servicio' }, precio_venta: '50.00', activo: true },
    ], current_page: 1, last_page: 1, per_page: 25, total: 2 } });
    return answer(200, {});
  });

  await page.goto('/');
  await page.getByLabel(/correo/i).fill('operador@demo.cam.test');
  await page.getByLabel(/contraseña/i).fill('clave-ficticia-no-real');
  await page.getByRole('button', { name: /iniciar sesi/i }).click();
  await page.getByRole('button', { name: /demo ficticia/i }).click();
  await expect(page.getByRole('heading', { name: /hola, operador/i })).toBeVisible();
}

test('capturas de referencia de gestiones CAMDIX con datos ficticios', async ({ page }) => {
  test.setTimeout(240_000);
  const root = process.env.CAMDIX_UI_CAPTURE_DIR || 'test-results/ui-captures/antes';
  await page.setViewportSize({ width: 1366, height: 768 });
  await prepararDemoFicticia(page);
  await page.screenshot({ path: `${root}/01-inicio-1366x768.png`, fullPage: true });

  const screens = RUTAS_ERP
    .filter((item) => !item.hidden && item.page !== 'dashboard')
    .map((item, index) => ({ route: item.route, filename: `${String(index + 2).padStart(2, '0')}-${item.key}` }));

  for (const { route, filename } of screens) {
    await page.goto(`/#/${route}`);
    await expect(page.locator('#main-content')).toBeVisible();
    await expect(page.getByText('Cargando módulo…')).toHaveCount(0);
    const activeNavigation = await page.locator('.erp-sidebar .erp-nav-link.selected').first().evaluate((element) => ({
      color: getComputedStyle(element).color,
      shadow: getComputedStyle(element).boxShadow,
    }));
    expect(activeNavigation.color, `${filename} conserva contraste del acento activo`).toBe('rgb(132, 59, 8)');
    expect(activeNavigation.shadow, `${filename} utiliza el acento naranja`).toContain('196, 81, 0');
    for (const viewport of [
      { width: 1366, height: 768, label: '1366x768' },
      { width: 1920, height: 1080, label: '1920x1080' },
      { width: 2560, height: 1440, label: '2560x1440' },
      { width: 375, height: 812, label: '375x812' },
    ]) {
      await page.setViewportSize({ width: viewport.width, height: viewport.height });
      const layout = await page.evaluate(() => ({ viewport: window.innerWidth, document: document.documentElement.scrollWidth }));
      expect(layout.document, `${filename} no desborda a ${viewport.label}`).toBeLessThanOrEqual(layout.viewport + 1);
      await page.screenshot({ path: `${root}/${filename}-${viewport.label}.png`, fullPage: viewport.width === 1366 });
    }
  }

  await page.setViewportSize({ width: 375, height: 812 });
  await page.goto('/#/comercial/cotizaciones');
  await expect(page.locator('#main-content')).toBeVisible();
  await page.screenshot({ path: `${root}/18-comercial-movil-375x812.png`, fullPage: true });
});

test('los modales comunes aprovechan escritorio y se adaptan a móvil', async ({ page }) => {
  const root = process.env.CAMDIX_UI_CAPTURE_DIR || 'test-results/ui-captures/antes';
  await prepararDemoFicticia(page);
  await page.goto('/#/comercial/cotizaciones');
  await page.getByRole('button', { name: /nuevo registro/i }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByRole('heading', { name: /nueva cotización/i })).toBeVisible();

  for (const viewport of [
    { width: 1366, height: 768, label: '1366x768' },
    { width: 1920, height: 1080, label: '1920x1080' },
    { width: 2560, height: 1440, label: '2560x1440' },
  ]) {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    const layout = await dialog.evaluate((element) => ({
      width: element.getBoundingClientRect().width,
      viewportWidth: window.innerWidth,
      clientHeight: element.clientHeight,
      scrollHeight: element.scrollHeight,
    }));
    expect(layout.width / layout.viewportWidth, viewport.label).toBeGreaterThanOrEqual(0.8);
    expect(layout.width / layout.viewportWidth, viewport.label).toBeLessThanOrEqual(0.95);
    expect(layout.scrollHeight - layout.clientHeight, viewport.label).toBeLessThanOrEqual(60);
    await page.screenshot({ path: `${root}/modal-cotizacion-${viewport.label}.png` });
  }

  await page.setViewportSize({ width: 375, height: 812 });
  const mobile = await dialog.evaluate((element) => ({
    width: element.getBoundingClientRect().width,
    viewportWidth: window.innerWidth,
    scrollWidth: document.documentElement.scrollWidth,
  }));
  expect(mobile.width).toBe(mobile.viewportWidth);
  expect(mobile.scrollWidth).toBe(mobile.viewportWidth);
  await expect(dialog.getByRole('button', { name: /guardar/i })).toBeVisible();
  await page.screenshot({ path: `${root}/modal-cotizacion-375x812.png` });
});

test('el modal de producto explica los pasos y conserva una distribución adaptable', async ({ page }) => {
  test.setTimeout(60_000);
  const root = process.env.CAMDIX_UI_CAPTURE_DIR || 'test-results/ui-captures/antes';
  await prepararDemoFicticia(page);
  await page.goto('/#/maestros/productos-y-servicios');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.locator('.product-form-section')).toHaveCount(3);
  await expect(dialog.locator('.product-form-section').nth(0)).toContainText('La unidad es obligatoria');
  await expect(dialog.locator('.product-form-section').nth(1)).toContainText('pueden dejarse vacíos');
  await expect(dialog.locator('.product-form-section').nth(2)).toContainText('El stock se controla por almacén');
  await expect(dialog.locator('.product-form-section').nth(2)).toContainText('lote y serie no se combinan');

  for (const viewport of [
    { width: 1366, height: 768, label: '1366x768' },
    { width: 1920, height: 1080, label: '1920x1080' },
    { width: 2560, height: 1440, label: '2560x1440' },
  ]) {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    const bounds = await dialog.boundingBox();
    expect(bounds, viewport.label).toBeTruthy();
    expect(bounds.width / viewport.width, viewport.label).toBeGreaterThanOrEqual(0.8);
    expect(bounds.width / viewport.width, viewport.label).toBeLessThanOrEqual(0.95);
    const columns = await dialog.locator('.product-form-grid').first().evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length);
    expect(columns, viewport.label).toBe(viewport.width >= 1600 ? 4 : 3);
    await page.screenshot({ path: `${root}/modal-producto-${viewport.label}.png` });
  }

  await page.setViewportSize({ width: 375, height: 812 });
  await expect(dialog.getByRole('button', { name: 'Guardar registro' })).toBeVisible();
  expect(await dialog.locator('.product-form-grid').first().evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(1);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
  await page.screenshot({ path: `${root}/modal-producto-375x812.png` });
});

test('el formulario de producto distingue stock por almacén de la trazabilidad opcional', async ({ page }) => {
  await prepararDemoFicticia(page);
  await page.goto('/#/maestros/productos-y-servicios');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Tipo').selectOption('producto');

  const stock = dialog.getByRole('checkbox', { name: /Controla existencias por almacén/ });
  const lotes = dialog.getByRole('checkbox', { name: /Trazabilidad por lote/ });
  const vencimientos = dialog.getByRole('checkbox', { name: /Vencimiento de los lotes/ });
  const series = dialog.getByRole('checkbox', { name: /Trazabilidad por número de serie/ });

  await expect(stock).toBeChecked();
  await expect(lotes).not.toBeChecked();
  await expect(series).not.toBeChecked();
  await expect(vencimientos).toBeDisabled();
  await expect(dialog).toContainText('Si no marcas lote ni serie, el producto queda sin trazabilidad individual.');

  await lotes.check();
  await expect(vencimientos).toBeEnabled();
  await vencimientos.check();
  await series.check();
  await expect(series).toBeChecked();
  await expect(lotes).not.toBeChecked();
  await expect(vencimientos).not.toBeChecked();

  await series.uncheck();
  await expect(lotes).not.toBeChecked();
  await expect(series).not.toBeChecked();
  await stock.uncheck();
  await expect(lotes).toBeDisabled();
  await expect(series).toBeDisabled();
  await expect(vencimientos).toBeDisabled();
});

test('product table starts compact and restores its recommended columns', async ({ page }) => {
  await prepararDemoFicticia(page);
  await page.goto('/#/maestros/productos-y-servicios');
  const table = page.locator('.table-card table');
  await expect(table.getByRole('cell', { name: 'Mango deshidratado' })).toBeVisible();

  const headerText = async () => (await table.locator('thead').innerText()).toLocaleLowerCase('es-PE');
  await expect.poll(headerText).toContain('código');
  await expect.poll(headerText).toContain('controla stock');
  await expect.poll(headerText).toContain('acciones');
  expect(await headerText()).not.toContain('peso (kg)');
  expect(await headerText()).not.toContain('volumen (m³)');

  await page.getByText('Columnas', { exact: true }).click();
  await page.getByRole('group', { name: 'Columnas visibles' }).getByLabel('Peso (kg)').check();
  await expect.poll(headerText).toContain('peso (kg)');
  await page.getByRole('button', { name: 'Restaurar columnas recomendadas' }).click();
  await expect.poll(headerText).not.toContain('peso (kg)');
});

test('missing exchange-rate schema is explained without showing database diagnostics', async ({ page }) => {
  await prepararDemoFicticia(page);
  await page.route('**/api/tipos-cambio?*', (route) => route.fulfill({
    status: 503,
    contentType: 'application/json',
    body: JSON.stringify({
      code: 'tipo_cambio_esquema_no_disponible',
      message: 'El historial no está instalado en esta base de datos. Solicita al administrador completar la instalación del sistema.',
    }),
  }));

  await page.goto('/#/maestros/tipos-de-cambio');
  const alert = page.getByRole('alert');
  await expect(alert).toContainText('Historial no instalado en este entorno.');
  await expect(alert).toContainText('Solicita al administrador completar la instalación');
  await expect(alert).not.toContainText('SQLSTATE');
  await expect(alert).not.toContainText('camdix_erp_demo');
});

test('success notice from one management screen clears after navigation', async ({ page }) => {
  await prepararDemoFicticia(page);
  await page.route('**/api/permisos/efectivos', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ empresa_id: company.id, permisos: [...permisosAplicacion(), 'configuracion.gestionar'] }),
  }));
  await page.route('**/api/tipos-cambio/actualizar', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ message: 'Historial de prueba sincronizado.', actualizacion: { filas_publicadas: 1 } }),
  }));

  await page.reload();
  await page.goto('/#/maestros/tipos-de-cambio');
  await page.getByRole('button', { name: 'Actualizar publicación' }).click();
  const successNotice = page.getByRole('status').filter({ hasText: 'Historial de prueba sincronizado.' });
  await expect(successNotice).toBeVisible();

  await page.goto('/#/maestros/productos-y-servicios');
  await expect(successNotice).toHaveCount(0);
});

test('dashboard groups summaries and avoids long panels on desktop', async ({ page }) => {
  test.setTimeout(90_000);
  const root = process.env.CAMDIX_UI_CAPTURE_DIR || 'test-results/ui-captures/antes';
  await prepararDemoFicticia(page);

  for (const viewport of [
    { width: 1366, height: 768, label: '1366x768', columns: 3 },
    { width: 1920, height: 1080, label: '1920x1080', columns: 4 },
    { width: 2560, height: 1440, label: '2560x1440', columns: 4 },
    { width: 375, height: 812, label: '375x812', columns: 1 },
  ]) {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    await page.goto('/#/inicio');
    const insights = page.locator('.dashboard-insights');
    await expect(insights).toBeVisible();
    const columns = await insights.evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length);
    expect(columns, viewport.label).toBe(viewport.columns);
    expect(await page.evaluate(() => document.documentElement.scrollWidth), viewport.label).toBeLessThanOrEqual(viewport.width + 1);
    await page.screenshot({ path: `${root}/dashboard-compacto-${viewport.label}.png`, fullPage: true });
  }
});

test('las listas comunes guardan el tamaño y las columnas por usuario y empresa', async ({ page }) => {
  const root = process.env.CAMDIX_UI_CAPTURE_DIR || 'test-results/ui-captures/antes';
  const requests = [];
  page.on('request', (request) => {
    const url = new URL(request.url());
    if (url.pathname === '/api/productos') requests.push(url.searchParams.get('por_pagina'));
  });
  await page.setViewportSize({ width: 1920, height: 1080 });
  await prepararDemoFicticia(page);
  await page.goto('/#/maestros/productos-y-servicios');

  const pageSize = page.getByRole('combobox', { name: 'Resultados por página' });
  await expect(pageSize).toHaveValue('25');
  await pageSize.selectOption('100');
  await expect.poll(() => requests.at(-1)).toBe('100');
  await page.screenshot({ path: `${root}/lista-columnas-abiertas-1920x1080.png` });

  const columnsMenu = page.locator('.list-column-preferences');
  await columnsMenu.locator('summary').click();
  const codeColumn = page.getByRole('checkbox', { name: 'Código' });
  await codeColumn.uncheck();
  await expect(page.locator('.table-scroll th').getByRole('button', { name: /ordenar esta página por código/i })).toHaveCount(0);
  await expect(page.locator('.table-scroll tbody tr')).toHaveCount(2);
  await page.reload();
  await expect(page.getByRole('combobox', { name: 'Resultados por página' })).toHaveValue('100');
  await page.locator('.list-column-preferences summary').click();
  await expect(page.getByRole('checkbox', { name: 'Código' })).not.toBeChecked();
  await expect.poll(() => requests.at(-1)).toBe('100');
  const sortProduct = page.getByRole('button', { name: 'Ordenar esta página por Producto ascendente' });
  await sortProduct.click();
  await page.getByRole('button', { name: 'Ordenar esta página por Producto descendente' }).click();
  await expect(page.locator('.table-scroll tbody tr').first()).toContainText('Servicio de instalación');
  await expect(page.locator('.table-scroll th').filter({ has: page.getByRole('button', { name: 'Ordenar esta página por Producto ascendente' }) })).toHaveAttribute('aria-sort', 'descending');
  await page.screenshot({ path: `${root}/lista-preferencias-restauradas-1920x1080.png` });
});
