import { expect, test } from '@playwright/test';

async function montar(page, props) {
  await page.goto('/');
  await page.evaluate(async (propiedades) => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const componente = await import('/src/LetrasFinancierasPage.jsx');
    document.getElementById('root')?.remove();
    const contenedor = document.createElement('div');
    contenedor.id = 'letras-test-root';
    document.body.append(contenedor);
    window.letrasTestRoot = dom.default.createRoot(contenedor);
    window.letrasTestRoot.render(react.default.createElement(componente.default, propiedades));
  }, props);
}

test('registra una letra vinculada a una cuota y conserva la deuda en su fuente', async ({ page }) => {
  const state = { payload: null, letras: [] };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.route('**/api/letras-por-cobrar**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname === '/api/letras-por-cobrar' && request.method() === 'GET') return responder(route, 200, { letras_por_cobrar: { data: state.letras, current_page: 1, last_page: 1, total: state.letras.length } });
    if (url.pathname === '/api/letras-por-cobrar' && request.method() === 'POST') {
      state.payload = request.postDataJSON();
      state.letras = [{ id: 80, cuenta_id: 20, cuota_id: 21, numero: state.payload.numero, fecha_emision: state.payload.fecha_emision, fecha_vencimiento: state.payload.fecha_vencimiento, moneda: 'PEN', importe: state.payload.importe, importe_moneda_base: state.payload.importe, saldo_letra: state.payload.importe, tipo_cambio: '1.0000000000', estado: 'registrada', estado_financiero: 'pendiente', cuenta: { cliente: { razon_social: 'Cliente ficticio' } } }];
      return responder(route, 201, { letra_por_cobrar: state.letras[0] });
    }
    return responder(route, 404, { message: 'Ruta desconocida.' });
  });
  await page.route('**/api/cuentas-por-cobrar**', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname === '/api/cuentas-por-cobrar/20') return responder(route, 200, { cuenta_por_cobrar: { id: 20, moneda: 'PEN', cliente: { razon_social: 'Cliente ficticio' }, cuotas: [{ id: 21, numero_cuota: 1, fecha_vencimiento: '2027-01-31', saldo_pendiente: '350.00' }] } });
    return responder(route, 200, { cuentas_por_cobrar: { data: [{ id: 20, moneda: 'PEN', saldo_pendiente: '350.00', cliente: { razon_social: 'Cliente ficticio' } }], current_page: 1, last_page: 1, total: 1 } });
  });

  await montar(page, { token: 'pat-demo', permissions: ['cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_letras'], tipo: 'cobrar' });
  await expect(page.getByRole('heading', { name: 'Letras por cobrar' })).toBeVisible();
  await page.getByLabel('Cuenta de cliente').selectOption('20');
  await page.getByLabel('Vencimiento con saldo').selectOption('21');
  await page.locator('#letra-numero').fill('LETRA-001');
  await page.getByLabel('Fecha de emisión').fill('2026-12-24');
  await page.getByLabel('Fecha de vencimiento').fill('2027-01-31');
  await page.getByLabel('Importe exacto de la cuota').fill('350.00');
  const invalidosNavegador = await page.locator('.letra-create-form').evaluate((form) => [...form.querySelectorAll(':invalid')].map((element) => ({ id: element.id, value: element.value, message: element.validationMessage })));
  expect(invalidosNavegador).toEqual([]);
  const respuestaCreacion = page.waitForResponse((response) => response.request().method() === 'POST' && new URL(response.url()).pathname === '/api/letras-por-cobrar', { timeout: 5000 });
  const botonRegistro = page.getByRole('button', { name: 'Registrar letra' });
  await expect(botonRegistro).toBeEnabled();
  await botonRegistro.click();
  await respuestaCreacion;
  expect(state.payload).not.toBeNull();

  await expect(page.getByText('LETRA-001')).toBeVisible();
  expect(state.payload).toMatchObject({ cuota_id: 21, numero: 'LETRA-001', importe: '350.00' });
  expect(state.payload).not.toHaveProperty('empresa_id');
  expect(state.payload).not.toHaveProperty('cuenta_id');
  expect(state.payload).not.toHaveProperty('moneda');
});
