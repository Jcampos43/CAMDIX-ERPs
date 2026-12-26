import { expect, test } from '@playwright/test';

async function montarPagina(page, permissions) {
  await page.goto('/');
  await page.evaluate(async (permisos) => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const modulo = await import('/src/ContabilidadPreliminarPage.jsx');
    window.reaperturaPeriodosTestRoot?.unmount();
    document.getElementById('root')?.remove();
    document.getElementById('reapertura-periodos-test-root')?.remove();
    const contenedor = document.createElement('div');
    contenedor.id = 'reapertura-periodos-test-root';
    document.body.append(contenedor);
    window.reaperturaPeriodosTestRoot = dom.default.createRoot(contenedor);
    window.reaperturaPeriodosTestRoot.render(react.default.createElement(modulo.default, {
      token: 'pat-ficticio-contabilidad',
      company: { id: 41, razon_social: 'Empresa de prueba' },
      permissions: permisos,
    }));
  }, permissions);
}

test('administra la reapertura preliminar con motivo e idempotencia y oculta la acción sin permiso', async ({ page }) => {
  const state = { estado: 'cerrado', reaperturasCount: 0, solicitud: null };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  await page.route('**/api/contabilidad/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname === '/api/contabilidad/periodos' && request.method() === 'GET') {
      return responder(route, 200, { periodos_contables: [{ id: 21, anio: 2026, mes: 11, estado: state.estado, reaperturas_count: state.reaperturasCount, fecha_inicio: '2026-11-01', fecha_fin: '2026-11-30' }] });
    }
    if (url.pathname === '/api/contabilidad/periodos/21/reabrir' && request.method() === 'POST') {
      state.solicitud = request.postDataJSON();
      state.estado = 'abierto';
      state.reaperturasCount = 1;
      return responder(route, 200, {
        message: 'El periodo preliminar fue reabierto.',
        repetida: false,
        periodo_contable: { id: 21, anio: 2026, mes: 11, estado: state.estado },
        reapertura: { id: 81, motivo: state.solicitud.motivo },
      });
    }
    if (url.pathname === '/api/contabilidad/periodos/21/reaperturas' && request.method() === 'GET') {
      return responder(route, 200, { reaperturas: { data: [{ id: 81, motivo: state.solicitud?.motivo, created_at: '2026-12-24T10:00:00Z', usuario: { id: 7, name: 'Administradora de prueba' } }], current_page: 1, last_page: 1, total: 1 } });
    }
    return responder(route, 404, { message: `Ruta simulada no definida: ${url.pathname}` });
  });

  await montarPagina(page, ['contabilidad.periodos.ver', 'contabilidad.periodos.gestionar']);
  await expect(page.getByRole('heading', { name: 'Preparación contable' })).toBeVisible();
  await page.getByRole('button', { name: 'Reabrir 2026-11' }).click();
  await page.getByLabel('Motivo de reapertura del periodo 2026-11').fill('Corregir el registro preliminar.');
  await page.getByRole('button', { name: 'Confirmar reapertura preliminar' }).click();
  await expect(page.getByRole('cell', { name: 'abierto' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Reabrir 2026-11' })).toHaveCount(0);
  await page.getByRole('button', { name: 'Historial de reaperturas (1)' }).click();
  await expect(page.getByText('Corregir el registro preliminar.')).toBeVisible();
  await expect(page.getByText('Administradora de prueba')).toBeVisible();
  expect(state.solicitud).toEqual({ motivo: 'Corregir el registro preliminar.', clave_idempotencia: expect.stringMatching(/^[0-9a-f-]{36}$/i) });
  expect(state.solicitud).not.toHaveProperty('empresa_id');

  state.estado = 'cerrado';
  await montarPagina(page, ['contabilidad.periodos.ver']);
  await expect(page.getByRole('cell', { name: 'cerrado' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Reabrir 2026-11' })).toHaveCount(0);
});
