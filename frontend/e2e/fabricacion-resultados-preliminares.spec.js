import { expect, test } from '@playwright/test';

test('registra y revierte un resultado preliminar sin ocultar su limite operativo', async ({ page }) => {
  const usuario = { id: 951, name: 'Operador de produccion', email: 'produccion-resultados@example.test' };
  const empresa = { id: 93, razon_social: 'Produccion demo S.A.C.', nombre_comercial: 'Fabrica demo', numero_documento: '20999999992', codigo_moneda: 'PEN' };
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.registrar_resultados', 'fabricacion.ordenes.revertir_resultados', 'reportes.exportar'];
  const orden = {
    id: 880,
    codigo: 'OP-AVANCE-01',
    estado: 'en_proceso',
    cantidad_objetivo: '5.000000',
    version: { numero_version: 1, unidad_medida: { codigo: 'NIU', simbolo: 'und' }, componentes: [] },
    formula: { id: 71, codigo: 'FORM-01', nombre: 'Producto de prueba' },
    producto: { id: 501, codigo: 'PROD-01', nombre: 'Producto demo' },
  };
  const state = { activa: false, resultados: [], resumen: { objetivo: '5.000000', reportada: '0.000000', pendiente: '5.000000' }, payload: null, exportQuery: null };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  await page.setViewportSize({ width: 1366, height: 768 });
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const method = request.method();
    if (path === '/api/auth/login' && method === 'POST') return responder(route, 200, { token: 'pat-resultados-demo' });
    if (path === '/api/auth/me') return responder(route, 200, { user: usuario });
    if (path === '/api/empresas') return responder(route, 200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && method === 'GET') return state.activa ? responder(route, 200, { empresa }) : responder(route, 409, { message: 'Selecciona una empresa.' });
    if (path === '/api/empresa-activa' && method === 'PUT') { state.activa = true; return responder(route, 200, { empresa }); }
    if (path === '/api/suscripcion') return responder(route, 200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false, modulos_habilitados: ['inventario', 'reportes'] } });
    if (path === '/api/permisos/efectivos') return responder(route, 200, { empresa_id: empresa.id, permisos });
    if (path === '/api/fabricacion/ordenes' && method === 'GET') return responder(route, 200, { ordenes: { data: [orden], current_page: 1, last_page: 1, per_page: 20, total: 1 } });
    if (path === '/api/fabricacion/ordenes/880' && method === 'GET') return responder(route, 200, { orden });
    if (path === '/api/fabricacion/ordenes/880/reservas') return responder(route, 200, { reservas: [] });
    if (path === '/api/fabricacion/ordenes/880/resultados-preliminares' && method === 'GET') return responder(route, 200, { resultados: state.resultados, resumen: state.resumen, alcance: 'No contabilizado.' });
    if (path === '/api/fabricacion/ordenes/880/resultados-preliminares/exportar' && method === 'GET') {
      state.exportQuery = new URL(request.url()).search;
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFForden,fecha_produccion,cantidad,estado\nOP-AVANCE-01,2026-12-21,2.000000,revertido\n' });
    }
    if (path === '/api/fabricacion/ordenes/880/resultados-preliminares' && method === 'POST') {
      state.payload = request.postDataJSON();
      state.resultados.push({ id: 980, orden_produccion_id: orden.id, cantidad: state.payload.cantidad, fecha_produccion: state.payload.fecha_produccion, observacion: state.payload.observacion, estado: 'vigente', reversion: null });
      state.resumen = { objetivo: '5.000000', reportada: state.payload.cantidad, pendiente: '3.000000' };
      return responder(route, 201, { message: 'Resultado preliminar registrado.', resultado: state.resultados[0], resumen: state.resumen });
    }
    if (path === '/api/fabricacion/ordenes/880/resultados-preliminares/980/revertir' && method === 'POST') {
      const payload = request.postDataJSON();
      const reversion = { id: 981, motivo: payload.motivo, revertido_at: '2026-12-21T12:00:00.000000Z' };
      state.resultados[0] = { ...state.resultados[0], estado: 'revertido', reversion };
      state.resumen = { objetivo: '5.000000', reportada: '0.000000', pendiente: '5.000000' };
      return responder(route, 200, { message: 'Resultado revertido.', repetida: false, resultado: state.resultados[0], reversion, resumen: state.resumen });
    }
    return responder(route, 200, {});
  });

  await page.goto('/');
  await page.getByLabel('Correo electrónico').fill(usuario.email);
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();
  await page.getByRole('button', { name: /Fabrica demo/ }).click();
  await page.getByRole('button', { name: 'Órdenes de producción' }).click();
  await page.getByRole('button', { name: 'Ver planificación' }).click();
  const panel = page.getByRole('region', { name: /Resultados preliminares/ });
  await expect(panel.getByText('Todavia no hay avances de produccion registrados.')).toBeVisible();

  await panel.getByRole('button', { name: 'Registrar avance' }).click();
  const dialog = page.getByRole('dialog', { name: 'Registrar avance preliminar' });
  const layoutEscritorio = await dialog.evaluate((element) => ({
    header: getComputedStyle(element.querySelector('header')).position,
    actions: getComputedStyle(element.querySelector('.formula-dialog-actions')).position,
    width: element.getBoundingClientRect().width,
    viewport: window.innerWidth,
  }));
  expect(layoutEscritorio.header).toBe('sticky');
  expect(layoutEscritorio.actions).toBe('sticky');
  expect(layoutEscritorio.width).toBeGreaterThan(layoutEscritorio.viewport * 0.8);
  await dialog.getByLabel('Cantidad reportada').fill('2.000000');
  await dialog.getByLabel('Fecha de produccion').fill('2026-12-21');
  await dialog.getByLabel('Observacion opcional').fill('Primer lote revisado');
  await dialog.getByRole('button', { name: 'Guardar avance' }).click();
  await expect(panel.getByRole('cell', { name: '2.000000 und' })).toBeVisible();
  await expect(panel.getByText(/No ingresa producto al almacen/)).toBeVisible();
  expect(state.payload).not.toHaveProperty('empresa_id');
  expect(state.payload).toMatchObject({ cantidad: '2.000000', fecha_produccion: '2026-12-21', observacion: 'Primer lote revisado' });

  await panel.getByRole('button', { name: 'Revertir registro' }).click();
  const reversion = page.getByRole('dialog', { name: 'Revertir avance preliminar' });
  await page.setViewportSize({ width: 390, height: 844 });
  const layoutMovil = await reversion.evaluate((element) => ({
    header: getComputedStyle(element.querySelector('header')).position,
    actions: getComputedStyle(element.querySelector('.formula-dialog-actions')).position,
    width: element.getBoundingClientRect().width,
    viewport: window.innerWidth,
    height: element.getBoundingClientRect().height,
    viewportHeight: window.innerHeight,
  }));
  expect(layoutMovil.header).toBe('sticky');
  expect(layoutMovil.actions).toBe('sticky');
  expect(layoutMovil.width).toBe(layoutMovil.viewport);
  expect(layoutMovil.height).toBe(layoutMovil.viewportHeight);
  await reversion.getByLabel('Motivo').fill('Se corrigio el conteo del turno.');
  await reversion.getByRole('button', { name: 'Confirmar reversión' }).click();
  await expect(panel.getByText('revertido')).toBeVisible();
  await expect(panel.getByText('2.000000 und')).toBeVisible();
  await expect(page.getByText('0.000000 und')).toBeVisible();
  const descarga = page.waitForEvent('download');
  await panel.getByRole('button', { name: 'Exportar CSV' }).click();
  expect((await descarga).suggestedFilename()).toBe('resultados_preliminares_orden_880.csv');
  expect(state.exportQuery).toBe('');
  await expect(page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).resolves.toBe(true);
});
