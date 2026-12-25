import { expect, test } from '@playwright/test';

async function montarPaginaContable(page) {
  await page.goto('/');
  await page.evaluate(async () => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const modulo = await import('/src/ContabilidadPreliminarPage.jsx');
    document.getElementById('root')?.remove();
    const root = document.createElement('div');
    root.id = 'contabilidad-presentacion-test-root';
    document.body.append(root);
    window.contabilidadPresentacionTestRoot = dom.default.createRoot(root);
    window.contabilidadPresentacionTestRoot.render(react.default.createElement(modulo.default, {
      token: 'pat-ficticio-presentacion',
      company: { id: 41, razon_social: 'Empresa de pruebas', codigo_moneda: 'PEN' },
      permissions: [
        'contabilidad.cuentas.ver', 'contabilidad.cuentas.gestionar',
        'contabilidad.periodos.ver', 'contabilidad.comprobantes.ver', 'reportes.exportar',
      ],
    }));
  });
}

test('configura una presentación por cuenta y consulta importes brutos por moneda sin publicar', async ({ page }) => {
  const state = { version: null, write: null, query: null };
  const accounts = [
    { id: 11, codigo: '10.01', nombre: 'Caja de referencia', activo: true },
    { id: 12, codigo: '70.01', nombre: 'Ingreso de referencia', activo: true },
    { id: 13, codigo: '90.01', nombre: 'Sin clasificar', activo: true },
  ];
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  await page.route('**/api/contabilidad/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const { pathname } = url;
    if (['/api/contabilidad/cuentas', '/api/contabilidad/presentacion-financiera-preliminar/cuentas'].includes(pathname) && request.method() === 'GET') {
      const term = url.searchParams.get('buscar')?.toLowerCase();
      const rows = term ? accounts.filter((account) => `${account.codigo} ${account.nombre}`.toLowerCase().includes(term)) : accounts;
      return responder(route, 200, { cuentas_contables: { data: rows, current_page: 1, last_page: 1, per_page: 100, total: rows.length } });
    }
    if (pathname === '/api/contabilidad/periodos' && request.method() === 'GET') {
      return responder(route, 200, { periodos_contables: [{ id: 21, anio: 2026, mes: 12, estado: 'abierto' }] });
    }
    if (pathname === '/api/contabilidad/comprobantes-borrador' && request.method() === 'GET') {
      return responder(route, 200, { comprobantes_contables_borrador: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (pathname === '/api/contabilidad/presentacion-financiera-preliminar' && request.method() === 'GET') {
      return responder(route, 200, { presentacion_financiera_preliminar: state.version, oficial: false });
    }
    if (pathname === '/api/contabilidad/presentacion-financiera-preliminar' && request.method() === 'POST') {
      state.write = request.postDataJSON();
      state.version = {
        id: 51,
        version: 1,
        hash_configuracion: 'f'.repeat(64),
        configuracion: { grupos: state.write.grupos.map((group) => ({
          ...group,
          cuentas: group.cuenta_ids.map((id) => accounts.find((account) => account.id === id)),
        })) },
      };
      return responder(route, 201, { repetida: false, presentacion_financiera_preliminar: { ...state.version, oficial: false, publicable: false }, message: 'Nueva versión preliminar guardada.' });
    }
    if (pathname === '/api/contabilidad/reportes/presentacion-financiera-preliminar' && request.method() === 'GET') {
      state.query = url.searchParams.get('periodo_contable_id');
      return responder(route, 200, { presentacion_financiera_preliminar: {
        periodo: { anio: 2026, mes: 12, estado: 'abierto' },
        presentacion: { version: 1, configuracion_snapshot: state.version.configuracion },
        monedas: [
          { codigo_moneda: 'PEN', cantidad_comprobantes: 1, secciones: [
            { codigo: 'CAJA', nombre: 'Disponibles', cuentas: [{ cuenta_contable_id: 11, codigo: '10.01', nombre: 'Caja de referencia', debe: '125.50', haber: '0.00' }], total_debe: '125.50', total_haber: '0.00' },
            { codigo: 'ING', nombre: 'Ingresos', cuentas: [{ cuenta_contable_id: 12, codigo: '70.01', nombre: 'Ingreso de referencia', debe: '0.00', haber: '125.50' }], total_debe: '0.00', total_haber: '125.50' },
          ], sin_clasificar: [], total_debe: '125.50', total_haber: '125.50', descuadre: '0.00', cuadrada: true },
          { codigo_moneda: 'USD', cantidad_comprobantes: 1, secciones: [
            { codigo: 'CAJA', nombre: 'Disponibles', cuentas: [{ cuenta_contable_id: 11, codigo: '10.01', nombre: 'Caja de referencia', debe: '0.00', haber: '0.00' }], total_debe: '0.00', total_haber: '0.00' },
            { codigo: 'ING', nombre: 'Ingresos', cuentas: [{ cuenta_contable_id: 12, codigo: '70.01', nombre: 'Ingreso de referencia', debe: '0.00', haber: '0.00' }], total_debe: '0.00', total_haber: '0.00' },
          ], sin_clasificar: [{ cuenta_contable_id: 13, codigo: '90.01', nombre: 'Sin clasificar', debe: '7.25', haber: '7.25' }], total_debe: '7.25', total_haber: '7.25', descuadre: '0.00', cuadrada: true },
        ],
        solo_borradores: true, oficial: false, publicable: false, asiento_generado: false, saldos_modificados: false, inventario_modificado: false,
        alcance: 'Agrupación informativa por clasificación explícita de la empresa, con importes brutos debe/haber por moneda. No infiere naturaleza ni saldo; no es estado financiero oficial ni se puede publicar.',
      } });
    }
    if (pathname === '/api/contabilidad/reportes/presentacion-financiera-preliminar/exportar' && request.method() === 'GET') {
      state.exportQuery = url.searchParams.get('periodo_contable_id');
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFperiodo,moneda,tipo_fila\n2026-12,PEN,cuenta\n' });
    }
    return responder(route, 404, { message: `Ruta de presentación no definida: ${pathname}` });
  });

  await montarPaginaContable(page);
  await expect(page.getByRole('heading', { name: 'Presentación financiera preliminar por secciones' })).toBeVisible();
  await page.getByLabel('Código interno de sección').fill('caja');
  await page.getByLabel('Nombre interno de sección').fill('Disponibles');
  await page.getByRole('button', { name: 'Agregar sección' }).click();
  await page.getByLabel('Código interno de sección').fill('ing');
  await page.getByLabel('Nombre interno de sección').fill('Ingresos');
  await page.getByRole('button', { name: 'Agregar sección' }).click();

  await page.getByLabel('Asignar resultado a sección').selectOption('CAJA');
  await page.getByLabel('Buscar cuenta por código o nombre').fill('10.01');
  await page.getByRole('button', { name: 'Buscar cuentas' }).click();
  await page.getByRole('row').filter({ hasText: '10.01' }).getByRole('button', { name: 'Asignar' }).click();
  await page.getByLabel('Asignar resultado a sección').selectOption('ING');
  await page.getByLabel('Buscar cuenta por código o nombre').fill('70.01');
  await page.getByRole('button', { name: 'Buscar cuentas' }).click();
  await page.getByRole('row').filter({ hasText: '70.01' }).getByRole('button', { name: 'Asignar' }).click();
  await page.getByRole('button', { name: 'Guardar nueva versión' }).click();
  await expect(page.getByText(/Configuración versión 1/)).toBeVisible();
  await expect.poll(() => state.write).not.toBeNull();
  expect(state.write.grupos).toHaveLength(2);
  expect(state.write.grupos.map((group) => group.codigo)).toEqual(['CAJA', 'ING']);
  expect(state.write.grupos[0].cuenta_ids).toEqual([11]);
  expect(state.write.grupos[1].cuenta_ids).toEqual([12]);
  expect(state.write.clave_idempotencia).toBeTruthy();
  expect(state.write).not.toHaveProperty('empresa_id');

  await expect(page.getByLabel('Periodo de vouchers en borrador').locator('option[value="21"]')).toHaveCount(1);
  await page.getByLabel('Periodo de vouchers en borrador').selectOption('21');
  await page.getByRole('button', { name: 'Consultar presentación preliminar' }).click();
  await expect(page.getByRole('heading', { name: 'PEN · 1 comprobantes' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'CAJA · Disponibles' }).first()).toBeVisible();
  await expect(page.getByRole('cell', { name: '125.50' }).first()).toBeVisible();
  await expect(page.getByText('Sin clasificar').first()).toBeVisible();
  await expect(page.getByText(/no es estado financiero oficial ni se puede publicar/i)).toBeVisible();
  expect(state.query).toBe('21');
  const descargaCsv = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar CSV preliminar' }).click();
  expect((await descargaCsv).suggestedFilename()).toBe('presentacion_financiera_preliminar_2026_12.csv');
  expect(state.exportQuery).toBe('21');
  expect(await page.getByRole('table', { name: /no oficial/i }).count()).toBeGreaterThan(0);
  expect(await page.locator('body').innerText()).not.toContain('Saldo neto');
});
