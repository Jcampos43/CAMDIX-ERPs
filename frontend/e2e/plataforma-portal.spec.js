import { expect, test } from '@playwright/test';
import { escanearContrasteVisible, escanearNombresAccesibles } from './accesibilidad.js';

test('gestiona planes, periodo de prueba y activación manual de suscripciones desde plataforma', async ({ page }) => {
  let diasPrueba = 15;
  let planes = [
    { id: 1, codigo: 'basico', nombre: 'Básico', descripcion: 'Plan inicial.', precio_mensual: '19.00', precio_anual: '190.00', moneda: 'PEN', limites: { usuarios: 3 }, activo: true },
    { id: 2, codigo: 'profesional', nombre: 'Profesional', descripcion: 'Plan comercial.', precio_mensual: '49.90', precio_anual: '499.00', moneda: 'PEN', limites: { usuarios: 10 }, activo: true },
    { id: 3, codigo: 'empresarial', nombre: 'Empresarial', descripcion: 'Plan avanzado.', precio_mensual: '99.00', precio_anual: '990.00', moneda: 'PEN', limites: {}, activo: true },
  ];
  let suscripciones = [];
  const solicitudes = [];
  await page.addInitScript(() => window.sessionStorage.setItem('camdix_plataforma_token', 'pat-plataforma-suscripciones'));
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
    solicitudes.push({ method: request.method(), path: url.pathname, search: url.searchParams.get('buscar'), page: url.searchParams.get('page'), porPagina: url.searchParams.get('por_pagina'), authorization: request.headers().authorization, body: request.postDataJSON() });

    if (url.pathname === '/api/plataforma/auth/me') return responder(200, { administrador: { id: 1, name: 'Operador de prueba', email: 'operador@camdix.test' } });
    if (url.pathname === '/api/plataforma/empresas' && request.method() === 'GET') {
      const demo = url.searchParams.get('buscar') === 'Comercial'
        ? { id: 8, razon_social: 'Comercial Demo S.A.C.', nombre_comercial: 'Comercial Demo', activo: true, usuarios_activos_count: 1, sucursales_count: 1 }
        : { id: 7, razon_social: 'Empresa Demo S.A.C.', nombre_comercial: 'Empresa Demo', activo: true, usuarios_activos_count: 1, sucursales_count: 1 };
      return responder(200, { empresas: { data: [demo], current_page: Number(url.searchParams.get('page') ?? 1), last_page: 2, total: 26 } });
    }
    if (url.pathname === '/api/plataforma/planes' && request.method() === 'GET') return responder(200, { planes });
    if (url.pathname === '/api/plataforma/indicadores-saas' && request.method() === 'GET') return responder(200, { indicadores: { corte_utc: '2026-12-26 12:00:00', zona_horaria: 'UTC', empresas: { total: 12, activas: 10, suspendidas: 2, sin_suscripcion: 1 }, suscripciones: { con_registro_actual: 11, por_estado: { prueba: 2, activa: 7, cancelacion_pendiente: 1, vencida: 1, cancelada: 0, programada: 0, otro: 0 }, por_plan: [{ plan: 'Profesional', total: 4, por_estado: { activa: 4 } }], vencen_en_7_dias: 1, vencen_en_30_dias: 3 }, naturaleza: 'Indicadores operativos agregados de administración de plataforma; no son ingresos, facturación ni métricas contables.' } });
    if (url.pathname === '/api/plataforma/configuracion-saas' && request.method() === 'GET') return responder(200, { configuracion: { dias_prueba: diasPrueba } });
    if (url.pathname === '/api/plataforma/pasarela-prueba/estado' && request.method() === 'GET') return responder(200, { simulador: { habilitado: false, solo_local: true, sin_cobros: true } });
    if (url.pathname === '/api/plataforma/suscripciones' && request.method() === 'GET') {
      const pagina = Number(url.searchParams.get('page') ?? 1);
      if (url.searchParams.get('empresa_id') === '8') return responder(200, { suscripciones: { data: [], current_page: 1, last_page: 1, total: 0 } });
      const datos = pagina === 1 ? suscripciones : [{ id: 8, empresa_id: 7, plan_id: 1, plan_nombre: 'Básico', estado: 'vencida', periodicidad: 'anual', precio: '190.00', moneda: 'PEN', fecha_inicio: '2025-12-16T00:00:00Z', fecha_fin: '2026-12-16T00:00:00Z' }];
      return responder(200, { suscripciones: { data: datos, current_page: pagina, last_page: 2, total: 26 } });
    }
    if (url.pathname === '/api/plataforma/pasarela-prueba/eventos' && request.method() === 'GET') {
      return responder(200, { eventos: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (url.pathname === '/api/plataforma/configuracion-saas' && request.method() === 'PATCH') {
      diasPrueba = request.postDataJSON().dias_prueba;
      return responder(200, { message: 'Configuración de prueba guardada.', configuracion: { dias_prueba: diasPrueba } });
    }
    if (url.pathname === '/api/plataforma/planes/2' && request.method() === 'PATCH') {
      const cambios = request.postDataJSON();
      planes = planes.map((plan) => plan.id === 2 ? { ...plan, ...cambios } : plan);
      return responder(200, { message: 'Plan actualizado y auditado.', plan: planes[1] });
    }
    if (url.pathname === '/api/plataforma/empresas/7/suscripciones/activar' && request.method() === 'POST') {
      const datos = request.postDataJSON();
      suscripciones = [{ id: 9, empresa_id: 7, plan_id: 2, plan_nombre: 'Profesional', estado: 'activa', periodicidad: datos.periodicidad, precio: '59.90', moneda: 'PEN', fecha_inicio: '2026-12-16T00:00:00Z', fecha_fin: '2027-01-16T00:00:00Z' }];
      return responder(201, { message: 'Suscripción activada.', suscripcion: suscripciones[0] });
    }

    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await expect(page.getByRole('heading', { name: 'Empresas' })).toBeVisible();
  await page.getByRole('navigation', { name: 'Navegación de plataforma' }).getByRole('button', { name: 'Planes y suscripciones' }).click();
  await expect(page.getByRole('heading', { name: 'Planes y suscripciones' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Indicadores SaaS de plataforma' })).toBeVisible();
  await expect(page.getByText('Vencen en 7 días')).toBeVisible();

  const prueba = page.locator('.plataforma-saas-section').filter({ has: page.getByRole('heading', { name: 'Periodo de prueba' }) });
  await prueba.getByLabel('Días configurados').fill('20');
  await prueba.getByRole('button', { name: 'Guardar y auditar' }).click();
  await expect(prueba.getByLabel('Días configurados')).toHaveValue('20');

  const plan = page.locator('.saas-plan-card').filter({ hasText: 'Profesional' });
  await plan.getByLabel('Mensual').fill('59.90');
  await plan.getByLabel('Motivo de auditoría').fill('Ajuste de precio para prueba E2E.');
  await plan.getByRole('button', { name: 'Guardar plan' }).click();
  await expect(plan.getByLabel('Mensual')).toHaveValue('59.90');

  const formulario = page.locator('.saas-subscription-form');
  const empresa = formulario.locator('#suscripcion-empresa');
  await expect(empresa.locator('option[value="7"]')).toBeAttached();
  await empresa.selectOption('7');
  await formulario.locator('select').nth(1).selectOption('2');
  await formulario.locator('select').nth(3).selectOption('mensual');
  await formulario.getByLabel('Motivo obligatorio').fill('Activación manual de prueba E2E.');
  await formulario.getByRole('button', { name: 'Activar suscripción' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Profesional' }).filter({ hasText: 'activa' })).toBeVisible();
  const paginacion = page.getByRole('navigation', { name: 'Paginación del historial de suscripciones' });
  await expect(paginacion.getByRole('status')).toHaveText('26 registros · página 1 de 2');
  await paginacion.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Básico' }).filter({ hasText: 'vencida' })).toBeVisible();
  await expect(paginacion.getByRole('status')).toHaveText('26 registros · página 2 de 2');

  const busqueda = formulario.getByRole('searchbox', { name: 'Buscar empresa' });
  await busqueda.fill('Comercial');
  await expect(empresa.locator('option[value="8"]')).toBeAttached();
  await empresa.selectOption('8');
  await expect(empresa).toHaveValue('8');
  await expect(paginacion).toHaveCount(0);
  expect(solicitudes.filter(({ path, method }) => path === '/api/plataforma/suscripciones' && method === 'GET').every(({ porPagina }) => porPagina === '25')).toBe(true);
  expect(solicitudes.find(({ path, method, search }) => path === '/api/plataforma/empresas' && method === 'GET' && search === 'Comercial')).toMatchObject({ authorization: 'Bearer pat-plataforma-suscripciones', porPagina: '25' });

  expect(diasPrueba).toBe(20);
  expect(solicitudes.find(({ path, method }) => path === '/api/plataforma/configuracion-saas' && method === 'PATCH').body).toMatchObject({ dias_prueba: 20 });
  expect(solicitudes.find(({ path, method }) => path === '/api/plataforma/empresas/7/suscripciones/activar' && method === 'POST').body).toMatchObject({ plan_id: 2, periodicidad: 'mensual', motivo: 'Activación manual de prueba E2E.' });
  expect(solicitudes.find(({ path, method, page: requestedPage }) => path === '/api/plataforma/suscripciones' && method === 'GET' && requestedPage === '2')).toBeTruthy();
});

test('el sandbox de pasarela solo envía operaciones rotuladas como simulación y conserva el evento idempotente', async ({ page }) => {
  const solicitudes = [];
  let eventos = [];
  const suscripcion = { id: 19, empresa_id: 7, plan_nombre: 'Profesional Demo', estado: 'activa', periodicidad: 'mensual', precio: '49.90', moneda: 'PEN', fecha_inicio: '2026-12-01T00:00:00Z', fecha_fin: '2027-01-01T00:00:00Z' };
  await page.addInitScript(() => window.sessionStorage.setItem('camdix_plataforma_token', 'pat-plataforma-sandbox'));
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
    if (url.pathname === '/api/plataforma/auth/me') return responder(200, { administrador: { id: 1, name: 'Operador Sandbox', email: 'sandbox@camdix.test' } });
    if (url.pathname === '/api/plataforma/empresas' && request.method() === 'GET') return responder(200, { empresas: { data: [{ id: 7, razon_social: 'Empresa Demo S.A.C.', nombre_comercial: 'Empresa Demo' }], current_page: 1, last_page: 1, total: 1 } });
    if (url.pathname === '/api/plataforma/planes' && request.method() === 'GET') return responder(200, { planes: [{ id: 2, codigo: 'profesional', nombre: 'Profesional', precio_mensual: '49.90', precio_anual: '499.00', moneda: 'PEN', limites: {}, activo: true }] });
    if (url.pathname === '/api/plataforma/indicadores-saas' && request.method() === 'GET') return responder(200, { indicadores: { corte_utc: '2026-12-26 12:00:00', zona_horaria: 'UTC', empresas: { total: 1, activas: 1, suspendidas: 0, sin_suscripcion: 0 }, suscripciones: { con_registro_actual: 1, por_estado: { prueba: 0, activa: 1, cancelacion_pendiente: 0, vencida: 0, cancelada: 0, programada: 0, otro: 0 }, por_plan: [{ plan: 'Profesional', total: 1, por_estado: { activa: 1 } }], vencen_en_7_dias: 1, vencen_en_30_dias: 1 }, naturaleza: 'Indicadores operativos agregados de administración de plataforma; no son ingresos, facturación ni métricas contables.' } });
    if (url.pathname === '/api/plataforma/configuracion-saas' && request.method() === 'GET') return responder(200, { configuracion: { dias_prueba: 15 } });
    if (url.pathname === '/api/plataforma/pasarela-prueba/estado' && request.method() === 'GET') return responder(200, { simulador: { habilitado: true, solo_local: true, sin_cobros: true } });
    if (url.pathname === '/api/plataforma/suscripciones' && request.method() === 'GET') return responder(200, { suscripciones: { data: [suscripcion], current_page: 1, last_page: 1, total: 1 } });
    if (url.pathname === '/api/plataforma/pasarela-prueba/eventos' && request.method() === 'GET') return responder(200, { eventos: { data: eventos, current_page: 1, last_page: 1, total: eventos.length } });
    if (url.pathname === '/api/plataforma/pasarela-prueba/simular' && request.method() === 'POST') {
      const body = request.postDataJSON();
      solicitudes.push({ path: url.pathname, body, headers: request.headers() });
      eventos = [{ id: 101, evento_id: body.evento_id, tipo_evento: body.tipo_evento, resultado: { suscripcion: { estado: body.modo_cancelacion === 'inmediata' ? 'cancelada' : 'cancelacion_pendiente' } }, procesado_en: '2026-12-26T15:00:00Z' }];
      suscripcion.estado = eventos[0].resultado.suscripcion.estado;
      return responder(201, { message: 'Cancelación simulada y auditada.', evento: { ...eventos[0].resultado, ...eventos[0], repetido: false, simulacion: true } });
    }
    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await page.getByRole('navigation', { name: 'Navegación de plataforma' }).getByRole('button', { name: 'Planes y suscripciones' }).click();
  const empresa = page.locator('#suscripcion-empresa');
  await expect(empresa.locator('option[value="7"]')).toBeAttached();
  await empresa.selectOption('7');
  await page.getByLabel('Evento de prueba').selectOption('suscripcion.cancelada');
  await page.getByLabel('Suscripción').selectOption('19');
  await expect(page.getByLabel('Aplicación')).toHaveValue('fin_periodo');
  await page.getByRole('button', { name: 'Enviar evento de prueba' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'suscripcion.cancelada' }).filter({ hasText: 'cancelacion_pendiente' })).toBeVisible();

  expect(solicitudes).toHaveLength(1);
  expect(solicitudes[0].body).toMatchObject({ tipo_evento: 'suscripcion.cancelada', empresa_id: 7, suscripcion_empresa_id: 19, modo_cancelacion: 'fin_periodo' });
  expect(solicitudes[0].body.evento_id).toMatch(/^[0-9a-f-]{36}$/i);
  expect(JSON.stringify(solicitudes[0].body)).not.toMatch(/secret|firma|token|precio/i);
  expect(solicitudes[0].headers.authorization).toBe('Bearer pat-plataforma-sandbox');
});

test('un PAT de plataforma revocado cierra solo el portal y conserva la sesion empresarial', async ({ page }) => {
  const componentes = [];
  page.on('request', (request) => {
    const ruta = new URL(request.url()).pathname;
    if (ruta.endsWith('/src/App.jsx') || ruta.endsWith('/src/PlataformaApp.jsx')) componentes.push(ruta);
  });
  await page.addInitScript(() => {
    window.sessionStorage.setItem('camdix_plataforma_token', 'pat-plataforma-revocado');
    window.sessionStorage.setItem('camdix_token', 'pat-empresa-preservado');
  });

  await page.route('**/api/**', async (route) => {
    const url = new URL(route.request().url());

    if (url.pathname === '/api/plataforma/auth/me') {
      return route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Unauthenticated.' }),
      });
    }

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ empresas: { data: [], current_page: 1, last_page: 1, total: 0 } }),
    });
  });

  await page.goto('/plataforma');

  await expect(page.getByRole('heading', { name: 'Administración de plataforma' })).toBeVisible();
  expect(componentes.some((ruta) => ruta.endsWith('/src/PlataformaApp.jsx'))).toBe(true);
  expect(componentes.some((ruta) => ruta.endsWith('/src/App.jsx'))).toBe(false);
  await expect(page.getByLabel('Correo electrónico')).toBeVisible();
  expect(await page.evaluate(() => window.sessionStorage.getItem('camdix_plataforma_token'))).toBeNull();
  expect(await page.evaluate(() => window.sessionStorage.getItem('camdix_token'))).toBe('pat-empresa-preservado');
});

test('el portal SaaS inicia sesión de forma independiente y audita la suspensión de una empresa', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  let activo = true;
  const tokenRecibido = [];
  await page.addInitScript(() => window.sessionStorage.setItem('camdix_token', 'pat-empresa-preservado'));
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      expect(request.postDataJSON()).toMatchObject({ email: 'operador@camdix.test', device_name: 'portal-web' });
      return responder(200, { token: 'pat-plataforma-e2e', administrador: { id: 1, name: 'Operador CAMDIX', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      tokenRecibido.push(request.headers().authorization);
      return responder(200, { administrador: { id: 1, name: 'Operador CAMDIX', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas' && request.method() === 'GET') {
      tokenRecibido.push(request.headers().authorization);
      return responder(200, { empresas: { data: [{ id: 7, razon_social: 'Comercial Demo S.A.C.', nombre_comercial: 'Comercial Demo', tipo_documento: 'RUC', numero_documento: '20123456789', activo, usuarios_activos_count: 3, sucursales_count: 2 }], current_page: 1, last_page: 1, total: 1 } });
    }
    if (url.pathname === '/api/plataforma/empresas/7/estado' && request.method() === 'PATCH') {
      tokenRecibido.push(request.headers().authorization);
      expect(request.postDataJSON()).toMatchObject({ activo: false, motivo: 'Suspensión autorizada por soporte.' });
      activo = false;
      return responder(200, { message: 'Empresa suspendida.', empresa: { id: 7, razon_social: 'Comercial Demo S.A.C.', activo } });
    }
    if (url.pathname === '/api/plataforma/auditorias' && request.method() === 'GET') {
      tokenRecibido.push(request.headers().authorization);
      return responder(200, { auditorias: { data: [{ id: 10, empresa_id: 7, accion: 'desactivar_empresa', estado_anterior: true, estado_nuevo: false, motivo: 'Suspensión autorizada por soporte.', created_at: '2026-12-08T15:00:00Z', empresa: { id: 7, razon_social: 'Comercial Demo S.A.C.', nombre_comercial: 'Comercial Demo' }, administrador: { id: 1, name: 'Operador CAMDIX', email: 'operador@camdix.test' } }], current_page: 1, last_page: 1, total: 1 } });
    }

    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await expect(page.getByRole('heading', { name: 'Administración de plataforma' })).toBeVisible();
  await page.getByLabel('Correo electrónico').fill('operador@camdix.test');
  await page.getByLabel('Contraseña').fill('clave-de-prueba');
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();

  await expect(page.getByRole('heading', { name: 'Empresas' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Empresas administradas en el portal de plataforma' })).toBeVisible();
  await page.evaluate(() => document.activeElement?.blur());
  await page.keyboard.press('Tab');
  const skipLink = page.getByRole('link', { name: 'Saltar al contenido principal' });
  await expect(skipLink).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page.locator('#empresas')).toBeFocused();

  const navigation = page.getByRole('navigation', { name: 'Navegación de plataforma' });
  const auditButton = navigation.getByRole('button', { name: /Auditor/ });
  await expect(navigation.getByRole('button', { name: 'Empresas' })).toBeVisible();
  await expect(auditButton).toBeVisible();
  const auditButtonBounds = await auditButton.boundingBox();
  expect(auditButtonBounds).not.toBeNull();
  expect(auditButtonBounds.x).toBeGreaterThanOrEqual(0);
  expect(auditButtonBounds.x + auditButtonBounds.width).toBeLessThanOrEqual(375);
  await auditButton.click();
  await expect(page.getByRole('heading', { name: 'Auditoría de plataforma' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Registro de auditoría de la plataforma' })).toBeVisible();
  await navigation.getByRole('button', { name: 'Empresas' }).click();
  await expect(page.getByRole('heading', { name: 'Empresas' })).toBeVisible();
  const fila = page.getByRole('row').filter({ hasText: 'Comercial Demo S.A.C.' });
  await expect(fila.getByText('Activa')).toBeVisible();
  const suspender = fila.getByRole('button', { name: 'Suspender' });
  await suspender.click();
  await expect(page.locator('.plataforma-main')).toHaveAttribute('inert', '');
  const cerrarDialogo = page.getByRole('dialog').getByRole('button', { name: 'Cerrar' });
  await expect(cerrarDialogo).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Cancelar' })).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(cerrarDialogo).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(page.getByLabel('Motivo (obligatorio)')).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.locator('.plataforma-main')).not.toHaveAttribute('inert');
  await expect(suspender).toBeFocused();
  await suspender.click();
  await page.getByLabel('Motivo (obligatorio)').fill('Suspensión autorizada por soporte.');
  await page.getByRole('button', { name: 'Confirmar suspensión' }).click();

  await expect(fila.getByText('Suspendida')).toBeVisible();
  expect(await page.evaluate(() => sessionStorage.getItem('camdix_plataforma_token'))).toBe('pat-plataforma-e2e');
  expect(await page.evaluate(() => sessionStorage.getItem('camdix_token'))).toBe('pat-empresa-preservado');
  expect(tokenRecibido).toContain('Bearer pat-plataforma-e2e');

  await page.getByRole('button', { name: 'Auditoría' }).click();
  await expect(page.getByRole('heading', { name: 'Auditoría de plataforma' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'Suspensión autorizada por soporte.' })).toBeVisible();
});

test('filtra y pagina la auditoria de plataforma conservando los filtros vigentes', async ({ page }) => {
  const consultasAuditoria = [];
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      return responder(200, { token: 'pat-plataforma-filtros', administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      return responder(200, { administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas') {
      return responder(200, { empresas: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (url.pathname === '/api/plataforma/auditorias') {
      const parametros = url.searchParams;
      consultasAuditoria.push(Object.fromEntries(parametros.entries()));
      const pagina = Number(parametros.get('page') ?? 1);
      const cantidad = pagina === 1 ? 25 : 5;
      const data = Array.from({ length: cantidad }, (_, indice) => ({
        id: (pagina - 1) * 25 + indice + 1,
        empresa_id: 7,
        accion: 'desactivar_empresa',
        estado_anterior: true,
        estado_nuevo: false,
        motivo: `Motivo ${pagina}-${indice + 1}`,
        created_at: '2026-12-09T15:00:00Z',
        empresa: { id: 7, razon_social: 'Empresa Filtrada', nombre_comercial: 'Empresa Filtrada' },
        administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' },
      }));

      return responder(200, { auditorias: { data, current_page: pagina, last_page: 2, per_page: 25, total: 30 } });
    }

    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await page.getByLabel('Correo electrónico').fill('operador@camdix.test');
  await page.getByLabel('Contraseña').fill('clave-de-prueba');
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  await page.getByRole('button', { name: 'Auditoría' }).click();

  await page.getByLabel('Empresa ID').fill('7');
  await page.getByLabel('Acción').selectOption('desactivar_empresa');
  await page.getByLabel('Desde (UTC)').fill('2026-12-08');
  await page.getByLabel('Hasta (UTC)').fill('2026-12-09');
  await page.getByRole('button', { name: 'Buscar' }).click();
  await expect.poll(() => consultasAuditoria.at(-1)?.empresa_id).toBe('7');
  expect(consultasAuditoria.at(-1)).toMatchObject({
    accion: 'desactivar_empresa', desde: '2026-12-08', hasta: '2026-12-09', page: '1', por_pagina: '25',
  });
  const primeraAuditoria = page.getByRole('row').filter({ has: page.getByText('Motivo 1-1', { exact: true }) });
  await expect(primeraAuditoria).toBeVisible();
  const fechaPrimeraAuditoria = primeraAuditoria.locator('time');
  await expect(fechaPrimeraAuditoria).toHaveAttribute('dateTime', '2026-12-09T15:00:00Z');
  await expect(fechaPrimeraAuditoria).toContainText('UTC');

  await page.getByRole('button', { name: 'Siguiente' }).click();
  await expect.poll(() => consultasAuditoria.at(-1)?.page).toBe('2');
  expect(consultasAuditoria.at(-1)).toMatchObject({
    empresa_id: '7', accion: 'desactivar_empresa', desde: '2026-12-08', hasta: '2026-12-09', page: '2', por_pagina: '25',
  });
  await expect(page.getByRole('row').filter({ has: page.getByText('Motivo 2-1', { exact: true }) })).toBeVisible();

  await page.getByRole('button', { name: 'Limpiar' }).click();
  await expect.poll(() => consultasAuditoria.at(-1)?.page).toBe('1');
  expect(consultasAuditoria.at(-1)).toEqual({ por_pagina: '25', page: '1' });
});

test('el operador consulta y revoca solo otra sesion propia desde el portal', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  let sesiones = [
    { id: 1, name: 'portal actual', created_at: '2026-12-10T15:00:00Z', last_used_at: '2026-12-10T15:05:00Z', expires_at: '2026-12-10T23:00:00Z', actual: true },
    { id: 2, name: 'tableta de soporte', created_at: '2026-12-10T12:00:00Z', last_used_at: '2026-12-10T13:00:00Z', expires_at: '2026-12-10T20:00:00Z', actual: false },
  ];
  const autorizaciones = [];
  const revocaciones = [];

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      return responder(200, { token: 'pat-plataforma-sesiones', administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      return responder(200, { administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas') {
      return responder(200, { empresas: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (url.pathname === '/api/plataforma/auth/sesiones' && request.method() === 'GET') {
      autorizaciones.push(request.headers().authorization);
      return responder(200, { sesiones: { data: sesiones, current_page: 1, last_page: 1, total: sesiones.length } });
    }
    if (url.pathname === '/api/plataforma/auth/sesiones/2' && request.method() === 'DELETE') {
      autorizaciones.push(request.headers().authorization);
      revocaciones.push(url.pathname);
      sesiones = sesiones.filter((sesion) => sesion.id !== 2);
      return responder(200, { message: 'Sesión de plataforma revocada.' });
    }
    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await page.getByLabel('Correo electrónico').fill('operador@camdix.test');
  await page.getByLabel('Contraseña').fill('clave-de-prueba');
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  await page.getByRole('button', { name: 'Sesiones' }).click();

  await expect(page.getByRole('heading', { name: 'Sesiones de plataforma' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'tableta de soporte' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'portal actual' }).getByText('Sesión actual')).toBeVisible();
  const anchoPagina = await page.evaluate(() => document.body.scrollWidth);
  expect(anchoPagina).toBeLessThanOrEqual(375);
  const anchoTabla = await page.locator('.plataforma-table-wrap').evaluate((elemento) => ({
    viewport: elemento.clientWidth,
    contenido: elemento.scrollWidth,
    overflow: getComputedStyle(elemento).overflowX,
  }));
  expect(anchoTabla.viewport).toBeLessThanOrEqual(375);
  expect(anchoTabla.contenido).toBeGreaterThan(anchoTabla.viewport);
  expect(anchoTabla.overflow).toBe('auto');
  expect(await page.locator('.plataforma-shell').evaluate((elemento) => getComputedStyle(elemento).overflowX)).toBe('hidden');
  expect(await page.locator('html').evaluate((elemento) => getComputedStyle(elemento).overflowX)).toBe('clip');
  await page.locator('.plataforma-table-wrap').evaluate((elemento) => { elemento.scrollLeft = 200; });
  expect(await page.locator('.plataforma-table-wrap').evaluate((elemento) => elemento.scrollLeft)).toBeGreaterThan(0);
  await page.getByRole('row').filter({ hasText: 'tableta de soporte' }).getByRole('button', { name: 'Revocar' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  const dialogBounds = await dialog.boundingBox();
  expect(dialogBounds).not.toBeNull();
  expect(dialogBounds.x).toBeGreaterThanOrEqual(0);
  expect(dialogBounds.x + dialogBounds.width).toBeLessThanOrEqual(375);
  expect(dialogBounds.y).toBeGreaterThanOrEqual(0);
  expect(dialogBounds.y + dialogBounds.height).toBeLessThanOrEqual(812);
  await dialog.getByRole('button', { name: 'Confirmar revocación' }).click();

  await expect(page.getByRole('row').filter({ hasText: 'tableta de soporte' })).toHaveCount(0);
  await expect(page.getByRole('row').filter({ hasText: 'portal actual' })).toBeVisible();
  await expect(page.getByRole('status')).toContainText('Sesión de plataforma revocada');
  expect(revocaciones).toEqual(['/api/plataforma/auth/sesiones/2']);
  expect(autorizaciones.length).toBeGreaterThanOrEqual(2);
  expect(autorizaciones.every((valor) => valor === 'Bearer pat-plataforma-sesiones')).toBeTruthy();
  await expect(page.locator('body')).not.toContainText('pat-plataforma-sesiones');
});

test('el operador puede cerrar otras sesiones conservando la actual', async ({ page }) => {
  let sesiones = [
    { id: 1, name: 'portal actual', created_at: '2026-12-10T15:00:00Z', last_used_at: '2026-12-10T15:05:00Z', expires_at: '2026-12-10T23:00:00Z', actual: true },
    { id: 2, name: 'portatil anterior', created_at: '2026-12-10T12:00:00Z', last_used_at: '2026-12-10T13:00:00Z', expires_at: '2026-12-10T20:00:00Z', actual: false },
    { id: 3, name: 'tableta anterior', created_at: '2026-12-10T11:00:00Z', last_used_at: '2026-12-10T12:00:00Z', expires_at: '2026-12-10T19:00:00Z', actual: false },
  ];
  const llamadas = [];

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    llamadas.push({ path: url.pathname, method: request.method(), authorization: request.headers().authorization });
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      return responder(200, { token: 'pat-plataforma-cerrar-otras', administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      return responder(200, { administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas') {
      return responder(200, { empresas: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (url.pathname === '/api/plataforma/auth/sesiones' && request.method() === 'GET') {
      return responder(200, { sesiones: { data: sesiones, current_page: 1, last_page: 1, total: sesiones.length } });
    }
    if (url.pathname === '/api/plataforma/auth/sesiones' && request.method() === 'DELETE') {
      sesiones = sesiones.filter((sesion) => sesion.actual);
      return responder(200, { message: 'Se revocaron las otras sesiones de plataforma.', sesiones_revocadas: 2 });
    }
    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await page.getByLabel('Correo electrónico').fill('operador@camdix.test');
  await page.getByLabel('Contraseña').fill('clave-de-prueba');
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
  await page.getByRole('button', { name: 'Sesiones' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'portatil anterior' })).toBeVisible();

  await page.getByRole('button', { name: 'Cerrar otras sesiones' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toContainText('La sesión actual seguirá activa');
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
  await expect(dialog).toHaveCount(0);
  expect(llamadas.some(({ method, path }) => method === 'DELETE' && path === '/api/plataforma/auth/sesiones')).toBe(false);

  await page.getByRole('button', { name: 'Cerrar otras sesiones' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Confirmar cierre' }).click();

  await expect(page.getByRole('row').filter({ hasText: 'portal actual' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'portatil anterior' })).toHaveCount(0);
  await expect(page.getByRole('row').filter({ hasText: 'tableta anterior' })).toHaveCount(0);
  await expect(page.getByRole('status')).toContainText('Se revocaron las otras sesiones de plataforma.');
  const llamadaRevocacion = llamadas.find(({ method, path }) => method === 'DELETE' && path === '/api/plataforma/auth/sesiones');
  expect(llamadaRevocacion?.authorization).toBe('Bearer pat-plataforma-cerrar-otras');
  await expect(page.locator('body')).not.toContainText('pat-plataforma-cerrar-otras');
});

test('bloquea la paginacion mientras refresca empresas despues de cambiar su estado', async ({ page }) => {
  let activo = true;
  let cantidadListas = 0;
  let resolverListaSolicitada;
  let liberarLista;
  const listaSolicitada = new Promise((resolve) => { resolverListaSolicitada = resolve; });
  const listaEnEspera = new Promise((resolve) => { liberarLista = resolve; });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      return responder(200, { token: 'pat-plataforma-refresco', administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      return responder(200, { administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas' && request.method() === 'GET') {
      cantidadListas += 1;
      if (cantidadListas === 2) {
        resolverListaSolicitada();
        await listaEnEspera;
      }

      return responder(200, {
        empresas: {
          data: [{ id: 7, razon_social: 'Empresa de prueba', nombre_comercial: 'Empresa de prueba', tipo_documento: 'RUC', numero_documento: '20123456789', activo, usuarios_activos_count: 2, sucursales_count: 1 }],
          current_page: 1,
          last_page: 2,
          total: 26,
        },
      });
    }
    if (url.pathname === '/api/plataforma/empresas/7/estado' && request.method() === 'PATCH') {
      activo = false;
      return responder(200, { message: 'Empresa suspendida.', empresa: { id: 7, razon_social: 'Empresa de prueba', activo } });
    }

    return responder(404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await page.getByRole('textbox').nth(0).fill('operador@camdix.test');
  await page.getByRole('textbox').nth(1).fill('clave-de-prueba');
  await page.getByRole('button', { name: /Iniciar sesi/ }).click();
  const fila = page.getByRole('row').filter({ hasText: 'Empresa de prueba' });
  await expect(fila.getByRole('button', { name: 'Suspender' })).toBeVisible();

  await fila.getByRole('button', { name: 'Suspender' }).click();
  await page.getByLabel('Motivo (obligatorio)').fill('Suspensión solicitada por soporte.');
  await page.getByRole('button', { name: /Confirmar susp/ }).click();
  await listaSolicitada;

  await expect(page.locator('[role="status"]').filter({ hasText: /Cargando empresas/ })).toBeVisible();
  await expect(page.locator('.plataforma-table-wrap')).toHaveAttribute('aria-busy', 'true');
  await expect(page.getByRole('button', { name: 'Siguiente' })).toBeDisabled();

  liberarLista();
  await expect(fila.getByText('Suspendida')).toBeVisible();
  await expect(page.locator('.plataforma-table-wrap')).toHaveAttribute('aria-busy', 'false');
  await expect(page.getByRole('button', { name: 'Siguiente' })).toBeEnabled();
});

test('anuncia con semantica accesible la carga de sesiones y auditoria de plataforma', async ({ page }) => {
  const crearPuerta = () => {
    let liberar;
    return { espera: new Promise((resolver) => { liberar = resolver; }), liberar: () => liberar() };
  };
  const puertaSesiones = crearPuerta();
  const puertaAuditoria = crearPuerta();
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());

    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      return responder(route, 200, { token: 'pat-plataforma-estados', administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      return responder(route, 200, { administrador: { id: 1, name: 'Operador', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas') {
      return responder(route, 200, { empresas: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (url.pathname === '/api/plataforma/auth/sesiones') {
      await puertaSesiones.espera;
      return responder(route, 200, { sesiones: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    if (url.pathname === '/api/plataforma/auditorias') {
      await puertaAuditoria.espera;
      return responder(route, 200, { auditorias: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }

    return responder(route, 404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await expect(page.getByRole('heading', { name: 'Administración de plataforma' })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles de inicio de sesión del portal').toEqual([]);
  await page.getByLabel(/Correo/).fill('operador@camdix.test');
  await page.getByLabel(/Contrase/).fill('clave-de-prueba');
  await page.getByRole('button', { name: /Iniciar sesi/ }).click();

  const tabla = page.locator('.plataforma-table-wrap');
  await page.getByRole('button', { name: 'Sesiones' }).click();
  await expect(page.getByRole('heading', { name: 'Sesiones de plataforma' })).toBeVisible();
  await expect(page.getByRole('status').filter({ hasText: /Cargando sesiones/ })).toBeVisible();
  await expect(tabla).toHaveAttribute('aria-busy', 'true');
  puertaSesiones.liberar();
  await expect(tabla).toHaveAttribute('aria-busy', 'false');

  await page.getByRole('button', { name: /Auditor/ }).click();
  await expect(page.getByRole('heading', { name: /Auditor.a de plataforma/ })).toBeVisible();
  await expect(page.getByRole('status').filter({ hasText: /Cargando auditor/ })).toBeVisible();
  await expect(tabla).toHaveAttribute('aria-busy', 'true');
  puertaAuditoria.liberar();
  await expect(tabla).toHaveAttribute('aria-busy', 'false');
});

test('el texto del portal de plataforma cumple contraste WCAG AA en sus vistas principales', async ({ page }) => {
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());

    if (url.pathname === '/api/plataforma/auth/login' && request.method() === 'POST') {
      return responder(route, 200, { token: 'pat-plataforma-contraste', administrador: { id: 1, name: 'Operador CAMDIX', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/auth/me') {
      return responder(route, 200, { administrador: { id: 1, name: 'Operador CAMDIX', email: 'operador@camdix.test' } });
    }
    if (url.pathname === '/api/plataforma/empresas') {
      return responder(route, 200, { empresas: { data: [{ id: 7, razon_social: 'Comercial Demo S.A.C.', nombre_comercial: 'Comercial Demo', tipo_documento: 'RUC', numero_documento: '20123456789', activo: true, usuarios_activos_count: 3, sucursales_count: 2 }], current_page: 1, last_page: 1, total: 1 } });
    }
    if (url.pathname === '/api/plataforma/auth/sesiones') {
      return responder(route, 200, { sesiones: { data: [{ id: 1, name: 'Navegador de soporte', created_at: '2026-12-10T15:00:00Z', last_used_at: '2026-12-10T15:05:00Z', expires_at: '2026-12-10T23:00:00Z', actual: true }], current_page: 1, last_page: 1, total: 1 } });
    }
    if (url.pathname === '/api/plataforma/auditorias') {
      return responder(route, 200, { auditorias: { data: [{ id: 10, empresa_id: 7, accion: 'desactivar_empresa', estado_anterior: true, estado_nuevo: false, motivo: 'Motivo de prueba', created_at: '2026-12-10T15:00:00Z', empresa: { id: 7, razon_social: 'Comercial Demo S.A.C.', nombre_comercial: 'Comercial Demo' }, administrador: { id: 1, name: 'Operador CAMDIX', email: 'operador@camdix.test' } }], current_page: 1, last_page: 1, total: 1 } });
    }

    return responder(route, 404, { message: `Ruta simulada no prevista: ${url.pathname}` });
  });

  await page.goto('/plataforma');
  await page.getByLabel(/Correo/).fill('operador@camdix.test');
  await page.getByLabel(/Contrase/).fill('clave-de-prueba');
  await page.getByRole('button', { name: /Iniciar sesi/ }).click();

  await expect(page.getByRole('row').filter({ hasText: 'Comercial Demo S.A.C.' })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles de empresas del portal').toEqual([]);
  let incumplimientos = await escanearContrasteVisible(page);
  expect(incumplimientos, JSON.stringify(incumplimientos)).toEqual([]);

  await page.getByRole('button', { name: 'Sesiones' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Navegador de soporte' })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles de sesiones del portal').toEqual([]);
  incumplimientos = await escanearContrasteVisible(page);
  expect(incumplimientos, JSON.stringify(incumplimientos)).toEqual([]);

  await page.getByRole('button', { name: /Auditor/ }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Motivo de prueba' })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles de auditoría del portal').toEqual([]);
  incumplimientos = await escanearContrasteVisible(page);
  expect(incumplimientos, JSON.stringify(incumplimientos)).toEqual([]);
});
