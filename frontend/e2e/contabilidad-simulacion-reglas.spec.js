import { expect, test } from '@playwright/test';

async function montarPaginaContable(page) {
  await page.goto('/');
  await page.evaluate(async () => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const modulo = await import('/src/ContabilidadPreliminarPage.jsx');
    document.getElementById('root')?.remove();
    const contenedor = document.createElement('div');
    contenedor.id = 'contabilidad-simulacion-test-root';
    document.body.append(contenedor);
    window.contabilidadSimulacionTestRoot = dom.default.createRoot(contenedor);
    window.contabilidadSimulacionTestRoot.render(react.default.createElement(modulo.default, {
      token: 'pat-ficticio-simulacion',
      company: { id: 41, razon_social: 'Empresa de pruebas', codigo_moneda: 'PEN' },
      permissions: ['contabilidad.reglas_integracion.ver', 'contabilidad.reglas_integracion.gestionar'],
    }));
  });
}

test('simula una regla con datos ficticios, muestra el snapshot no contabilizable y omite empresa_id', async ({ page }) => {
  const state = { simulations: [], request: null, reportRequest: null, failReport: false };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  const rule = {
    id: 71, codigo: 'VENTA-DEMO', nombre: 'Mapeo demostrativo', descripcion: null,
    modulo_origen: 'ventas', evento_origen: 'documento.confirmado', estado_revision: 'pendiente_validacion_profesional',
    activada: false, actualizada_en: '2026-12-24T10:00:00.000Z',
    cuenta_debe: { id: 81, codigo: '10-01', nombre: 'Cuenta de referencia', activo: true },
    cuenta_haber: { id: 82, codigo: '70-01', nombre: 'Cuenta de contrapartida', activo: true },
  };

  await page.route('**/api/contabilidad/reglas-integracion**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const { pathname } = url;
    if (pathname === '/api/contabilidad/reglas-integracion' && request.method() === 'GET') {
      return responder(route, 200, { reglas_integracion_contable_preliminares: { data: [rule], current_page: 1, last_page: 1, total: 1 } });
    }
    if (pathname === `/api/contabilidad/reglas-integracion/${rule.id}/simulaciones` && request.method() === 'GET') {
      return responder(route, 200, { simulaciones_integracion_contable_preliminares: { data: state.simulations, current_page: 1, last_page: 1, total: state.simulations.length }, alcance: 'no oficial y no contabilizable' });
    }
    if (pathname === `/api/contabilidad/reglas-integracion/${rule.id}/simulaciones` && request.method() === 'POST') {
      state.request = request.postDataJSON();
      const simulation = {
        id: 501, version: 1, fecha_supuesto: state.request.fecha_supuesto,
        codigo_moneda: state.request.codigo_moneda, importe_referencia: state.request.importe_referencia,
        hash_regla: 'a'.repeat(64), oficial: false, contabilizable: false, regla_activada: false,
        lineas: [
          { lado: 'debe', cuenta_contable_id: 81, debe: state.request.importe_referencia, haber: '0.00' },
          { lado: 'haber', cuenta_contable_id: 82, debe: '0.00', haber: state.request.importe_referencia },
        ],
      };
      state.simulations = [simulation];
      return responder(route, 201, { message: 'Simulación hipotética guardada.', repetida: false, simulacion_integracion_contable_preliminar: simulation, alcance: 'Datos ficticios, no oficial y no contabilizable.' });
    }
    return responder(route, 404, { message: `Ruta de simulación no definida: ${pathname}` });
  });
  await page.route('**/api/contabilidad/reportes/libro-simulado**', async (route) => {
    state.reportRequest = new URL(route.request().url());
    if (state.failReport) return responder(route, 422, { message: 'No se pudo consultar el escenario de prueba.' });
    return responder(route, 200, { libro_simulado: {
      tipo: state.reportRequest.searchParams.get('tipo'), es_simulacion: true, oficial: false, contabilizable: false,
      publicado: false, politicas_contables_definitivas_habilitadas: false, simulaciones_seleccionadas: 1,
      lineas: [
        { simulacion_id: 501, fecha_supuesto: '2026-12-24', regla_codigo: 'VENTA-DEMO', version_simulacion: 1, cuenta_contable_id: 81, cuenta_codigo: '10-01', cuenta_nombre: 'Cuenta de referencia', codigo_moneda: 'PEN', debe: '90.55', haber: '0.00', descripcion_hipotetica: 'Caso de demostración' },
        { simulacion_id: 501, fecha_supuesto: '2026-12-24', regla_codigo: 'VENTA-DEMO', version_simulacion: 1, cuenta_contable_id: 82, cuenta_codigo: '70-01', cuenta_nombre: 'Cuenta de contrapartida', codigo_moneda: 'PEN', debe: '0.00', haber: '90.55', descripcion_hipotetica: 'Caso de demostración' },
      ],
      balanza_por_cuenta_y_moneda: [
        { cuenta_contable_id: 81, cuenta_codigo: '10-01', cuenta_nombre: 'Cuenta de referencia', codigo_moneda: 'PEN', debe: '90.55', haber: '0.00', movimiento_neto_debe_menos_haber: '90.55' },
        { cuenta_contable_id: 82, cuenta_codigo: '70-01', cuenta_nombre: 'Cuenta de contrapartida', codigo_moneda: 'PEN', debe: '0.00', haber: '90.55', movimiento_neto_debe_menos_haber: '-90.55' },
      ],
      totales_por_moneda: [{ codigo_moneda: 'PEN', debe: '90.55', haber: '90.55', balanceado: true }],
      advertencia: 'Informe hipotético. No es libro oficial ni presenta estados financieros.',
    } });
  });

  await montarPaginaContable(page);
  await page.getByRole('button', { name: 'Simular' }).click();
  await expect(page.getByRole('heading', { name: /Simulación hipotética/ })).toBeVisible();
  await expect(page.getByText(/no oficial y no contabilizable/i).first()).toBeVisible();
  await page.getByLabel('Fecha supuesta').fill('2026-12-24');
  await page.getByLabel('Moneda del supuesto').fill('PEN');
  await page.getByLabel('Importe hipotético').fill('90.55');
  await page.getByLabel('Descripción ficticia').fill('Caso de demostración');
  await page.getByRole('button', { name: 'Guardar snapshot hipotético' }).click();

  await expect(page.getByText(/Snapshot 501, versión 1/)).toBeVisible();
  await expect(page.getByText(/Debe 90\.55 PEN; haber 90\.55 PEN/)).toBeVisible();
  await expect(page.getByText('Sin snapshots seleccionados')).toBeVisible();
  await page.getByRole('checkbox', { name: 'Incluir snapshot 501 en libro simulado' }).check();
  await expect(page.getByText('Sin snapshots seleccionados')).toHaveCount(0);
  await expect(page.getByText('1 snapshot seleccionado.')).toBeVisible();
  await expect(page.getByText(/SIMULACIÓN · NO OFICIAL/)).toBeVisible();
  await page.getByRole('button', { name: 'Consultar libro simulado' }).click();
  await expect(page.getByRole('table', { name: /Líneas del diario hipotético/ })).toBeVisible();
  await expect(page.getByText(/Debe 90\.55 · Haber 90\.55 · Balanceado/)).toBeVisible();
  expect(state.reportRequest?.searchParams.get('tipo')).toBe('diario');
  expect(state.reportRequest?.searchParams.getAll('simulacion_ids[]')).toEqual(['501']);
  expect(state.reportRequest?.searchParams.has('empresa_id')).toBe(false);
  state.failReport = true;
  await page.getByRole('button', { name: 'Consultar libro simulado' }).click();
  await expect(page.getByRole('alert')).toContainText('No se pudo consultar el escenario de prueba.');
  expect(state.request).toMatchObject({
    fecha_supuesto: '2026-12-24', codigo_moneda: 'PEN', importe_referencia: '90.55',
    descripcion_hipotetica: 'Caso de demostración',
  });
  expect(state.request.clave_idempotencia).toBeTruthy();
  expect(state.request).not.toHaveProperty('empresa_id');
  expect(state.request).not.toHaveProperty('voucher_id');
  expect(state.request).not.toHaveProperty('contabilizar');
});
