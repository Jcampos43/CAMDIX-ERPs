import { expect, test } from '@playwright/test';

async function montar(page, archivo, props) {
  await page.goto('/');
  await page.evaluate(async ({ modulo, propiedades }) => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const componente = await import(modulo);
    document.getElementById('root')?.remove();
    const contenedor = document.createElement('div');
    contenedor.id = 'cierres-test-root';
    document.body.append(contenedor);
    window.cierresTestRoot = dom.default.createRoot(contenedor);
    window.cierresTestRoot.render(react.default.createElement(componente.default, propiedades));
  }, { modulo: `/src/${archivo}`, propiedades: props });
}

test('cierres de inventario crea snapshot, consulta detalle y reabre con motivo', async ({ page }) => {
  const permissions = ['inventario.cierres.ver', 'inventario.cierres.cerrar', 'inventario.cierres.reabrir'];
  const state = { cierres: [], crear: null, motivo: null };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.route('**/api/inventario/cierres**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname === '/api/inventario/cierres' && request.method() === 'GET') {
      return responder(route, 200, { cierres: { data: state.cierres, current_page: 1, last_page: 1, total: state.cierres.length } });
    }
    if (url.pathname === '/api/inventario/cierres' && request.method() === 'POST') {
      state.crear = request.postDataJSON();
      const cierre = { id: 51, ...state.crear, version: 1, estado: 'cerrado', cerrado_at: '2026-12-20T12:00:00Z', snapshot_sha256: 'a'.repeat(64) };
      state.cierres = [cierre];
      return responder(route, 201, { cierre, message: 'Periodo de inventario cerrado.' });
    }
    if (url.pathname === '/api/inventario/cierres/51/detalles') return responder(route, 200, { detalles: { data: [{ id: 1, almacen_codigo: 'A-01', almacen_nombre: 'Central', producto_codigo: 'P-1', producto_nombre: 'Artículo ficticio', cantidad: '3.000000', costo_promedio: '12.50', valor_total: '37.50', codigo_moneda: 'PEN' }], current_page: 1, last_page: 1, total: 1 } });
    if (url.pathname === '/api/inventario/cierres/51/reabrir') {
      state.motivo = request.postDataJSON();
      state.cierres = [{ ...state.cierres[0], estado: 'reabierto' }];
      return responder(route, 200, { message: 'Periodo de inventario reabierto.' });
    }
    return responder(route, 404, { message: 'Ruta desconocida.' });
  });

  await montar(page, 'CierresInventarioPage.jsx', { token: 'pat-demo', permissions });
  await expect(page.getByRole('heading', { name: 'Cierres de inventario' })).toBeVisible();
  await page.getByLabel('Desde').fill('2026-12-01');
  await page.getByLabel('Hasta').fill('2026-12-20');
  await page.getByRole('button', { name: 'Cerrar periodo' }).click();
  await expect(page.locator('.ci-table').first()).toContainText('a'.repeat(14));
  expect(state.crear).toEqual({ periodo_inicio: '2026-12-01', periodo_fin: '2026-12-20' });
  expect(state.crear).not.toHaveProperty('empresa_id');

  await expect(page.getByRole('dialog', { name: /Inventario al 2026-12-20/ })).toContainText('Artículo ficticio');
  await page.getByRole('button', { name: 'Cerrar detalle' }).click();

  await page.getByRole('button', { name: 'Reabrir' }).click();
  await page.getByLabel('Motivo obligatorio').fill('Corrección de conteo verificada');
  await page.getByRole('button', { name: 'Confirmar reapertura' }).click();
  await expect(page.getByRole('row').filter({ hasText: /Reabierto/ }).locator('.ci-status')).toBeVisible();
  expect(state.motivo).toEqual({ motivo: 'Corrección de conteo verificada' });
});
