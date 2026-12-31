import { expect, test } from '@playwright/test';

async function montarPantallaContable(page) {
  await page.goto('/');
  await page.evaluate(async () => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const modulo = await import('/src/ContabilidadPreliminarPage.jsx');
    document.getElementById('root')?.remove();
    const contenedor = document.createElement('div');
    contenedor.id = 'contabilidad-centros-test-root';
    document.body.append(contenedor);
    window.contabilidadCentrosTestRoot = dom.default.createRoot(contenedor);
    window.contabilidadCentrosTestRoot.render(react.default.createElement(modulo.default, {
      token: 'pat-ficticio-contabilidad',
      company: { id: 41, razon_social: 'Empresa de prueba' },
      permissions: [
        'contabilidad.cuentas.ver',
        'contabilidad.centros_costo.ver',
        'contabilidad.centros_costo.gestionar',
        'contabilidad.periodos.ver',
        'contabilidad.comprobantes.ver',
        'contabilidad.comprobantes.borrador.crear',
      ],
    }));
  });
}

test('crea centro de costo, lo asigna a una linea y omite empresa_id en ambos cuerpos', async ({ page }) => {
  const state = { centros: [], creacionCentro: null, creacionBorrador: null };
  const responder = (route, status, body) => route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(body),
  });

  await page.route('**/api/contabilidad/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const { pathname } = url;

    if (pathname === '/api/contabilidad/cuentas' && request.method() === 'GET') {
      return responder(route, 200, { cuentas_contables: [
        { id: 11, codigo: '10.01', nombre: 'Caja operativa', activo: true },
        { id: 12, codigo: '70.01', nombre: 'Ingresos preliminares', activo: true },
      ] });
    }
    if (pathname === '/api/contabilidad/centros-costo' && request.method() === 'GET') {
      return responder(route, 200, { centros_costo_preliminares: state.centros });
    }
    if (pathname === '/api/contabilidad/centros-costo' && request.method() === 'POST') {
      state.creacionCentro = request.postDataJSON();
      const centro = { id: 51, ...state.creacionCentro, activo: true };
      state.centros = [centro];
      return responder(route, 201, { centro_costo_preliminar: centro, message: 'Centro creado.' });
    }
    if (pathname === '/api/contabilidad/periodos' && request.method() === 'GET') {
      return responder(route, 200, { periodos_contables: [
        { id: 21, anio: 2026, mes: 12, estado: 'abierto', fecha_inicio: '2026-12-01', fecha_fin: '2026-12-31' },
      ] });
    }
    if (pathname === '/api/contabilidad/comprobantes-borrador' && request.method() === 'GET') {
      return responder(route, 200, { comprobantes_contables_borrador: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (pathname === '/api/contabilidad/periodos/21/comprobantes-borrador' && request.method() === 'POST') {
      state.creacionBorrador = request.postDataJSON();
      return responder(route, 201, { message: 'Comprobante preliminar guardado.', comprobante_contable_borrador: { id: 91, estado: 'borrador' } });
    }

    return responder(route, 404, { message: `Ruta simulada no definida: ${pathname}` });
  });

  await montarPantallaContable(page);
  await expect(page.getByRole('heading', { name: /Preparaci/ })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Centros de costo' })).toBeVisible();
  await page.getByRole('navigation', { name: 'Accesos de contabilidad preliminar' }).getByRole('button', { name: 'Periodos' }).click();
  await expect(page.getByRole('heading', { name: 'Periodos mensuales' })).toBeFocused();

  await page.getByLabel('Código', { exact: true }).fill('ADM-01');
  await page.getByLabel('Nombre', { exact: true }).fill('Administración');
  await page.getByLabel('Descripción', { exact: true }).fill('Costos generales de oficina');
  await page.getByRole('button', { name: 'Crear centro' }).click();
  await expect(page.getByRole('cell', { name: 'ADM-01' })).toBeVisible();
  expect(state.creacionCentro).toEqual({ codigo: 'ADM-01', nombre: 'Administración', descripcion: 'Costos generales de oficina' });
  expect(state.creacionCentro).not.toHaveProperty('empresa_id');

  await page.getByLabel('Periodo abierto').selectOption('21');
  await page.getByLabel('Fecha').fill('2026-12-24');
  await page.getByLabel('Glosa', { exact: true }).fill('Asiento preliminar de prueba');
  await page.getByLabel('Cuenta de línea 1').selectOption('11');
  await page.getByLabel('Centro de costo de línea 1').selectOption('51');
  await page.getByLabel('Importe de línea 1').fill('125.50');
  await page.getByLabel('Cuenta de línea 2').selectOption('12');
  await page.getByLabel('Importe de línea 2').fill('124.40');
  const totales = page.locator('.accounting-draft-totals');
  await expect(totales).toContainText('Debe preliminar');
  await expect(totales).toContainText('125.50 PEN');
  await expect(totales).toContainText('124.40 PEN');
  await expect(totales).toContainText('1.10 PEN');
  await page.getByLabel('Importe de línea 2').fill('125.50');
  await expect(totales).toContainText('0.00 PEN');
  await page.getByRole('button', { name: 'Guardar borrador' }).click();

  await expect.poll(() => state.creacionBorrador).not.toBeNull();
  expect(state.creacionBorrador).toMatchObject({
    fecha: '2026-12-24',
    codigo_moneda: 'PEN',
    glosa: 'Asiento preliminar de prueba',
    lineas: [
      { cuenta_contable_id: 11, centro_costo_id: 51, debe: '125.50', haber: '0' },
      { cuenta_contable_id: 12, centro_costo_id: null, debe: '0', haber: '125.50' },
    ],
  });
  expect(state.creacionBorrador).not.toHaveProperty('empresa_id');
  expect(state.creacionBorrador).toHaveProperty('clave_idempotencia');

  await page.setViewportSize({ width: 375, height: 812 });
  const mobile = await page.locator('.accounting-preliminary-page').evaluate((element) => ({ width: element.getBoundingClientRect().width, scrollWidth: element.scrollWidth }));
  expect(mobile.scrollWidth).toBeLessThanOrEqual(mobile.width);
});
