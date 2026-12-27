import { Buffer } from 'node:buffer';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = (process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api').replace(/\/$/, '');
const empresaId = Number(process.env.CAMDIX_E2E_EMPRESA_ID || 1);
const documentoId = Number(process.env.CAMDIX_E2E_DOCUMENTO_ID || 1);
const suscripcionId = Number(process.env.CAMDIX_E2E_SUSCRIPCION_ID || 1);
const correoDemo = process.env.CAMDIX_E2E_DEMO_EMAIL;
const claveDemo = process.env.CAMDIX_E2E_DEMO_PASSWORD;
const correoPlataforma = process.env.CAMDIX_E2E_PLATFORM_EMAIL;
const clavePlataforma = process.env.CAMDIX_E2E_PLATFORM_PASSWORD;

test.use({ trace: 'off' });

async function iniciarSesionEmpresa(request) {
  expect(correoDemo).toBeTruthy();
  expect(claveDemo).toBeTruthy();

  const respuesta = await request.post(`${apiBase}/auth/login`, {
    data: { email: correoDemo, password: claveDemo, device_name: 'camdix-rc3-integracion-real' },
  });
  expect(respuesta.status()).toBe(200);
  const { token } = await respuesta.json();
  expect(token).toBeTruthy();

  const seleccion = await request.put(`${apiBase}/empresa-activa`, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    data: { empresa_id: empresaId },
  });
  expect(seleccion.status()).toBe(200);

  return {
    token,
    headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
  };
}

test('reportes reales de MariaDB se consultan por API y desde React con permisos del tenant', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a una copia MariaDB aislada.');
  test.setTimeout(90_000);
  const { token, headers } = await iniciarSesionEmpresa(request);
  const periodo = 'desde=2026-01-01&hasta=2026-12-31';

  for (const ruta of ['resumen', 'ventas', 'compras', 'inventario', 'servicios']) {
    const respuesta = await request.get(`${apiBase}/reportes/${ruta}?${periodo}`, { headers });
    expect(respuesta.status(), `GET /reportes/${ruta}`).toBe(200);
    expect(await respuesta.json()).toHaveProperty('reporte');
  }

  await page.addInitScript((valorToken) => sessionStorage.setItem('camdix_token', valorToken), token);
  await page.goto('/#/comercial/reportes');
  await expect(page.getByRole('heading', { name: 'Reportes', exact: true })).toBeVisible({ timeout: 30_000 });
});

test('CPE de prueba conserva historial idempotente y no emite ni declara CDR fiscal', async ({ request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a una copia MariaDB aislada y allowlist sintética local.');
  test.setTimeout(90_000);
  const { headers } = await iniciarSesionEmpresa(request);
  const preparacion = await request.get(`${apiBase}/documentos-financieros-venta/${documentoId}/preparacion-electronica`, { headers });
  expect(preparacion.status()).toBe(200);
  expect((await preparacion.json()).preparacion.simulacion_prueba_habilitada).toBe(true);

  const clave = `rc3-cpe-${randomUUID()}`;
  const xml = '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><ID>RC3-PRUEBA</ID></Invoice>';
  const ruta = `${apiBase}/documentos-financieros-venta/${documentoId}/simulaciones-cpe-prueba`;
  const simular = () => request.post(ruta, {
    headers,
    multipart: {
      clave_idempotencia: clave,
      archivo_xml: { name: 'cpe-prueba.xml', mimeType: 'application/xml', buffer: Buffer.from(xml) },
    },
  });

  const primera = await simular();
  expect(primera.status()).toBe(200);
  const primeraJson = await primera.json();
  expect(primeraJson.simulacion.es_simulacion).toBe(true);
  expect(primeraJson.simulacion.emision_fiscal_habilitada).toBe(false);
  expect(primeraJson.simulacion.cdr_fiscal).toBe(false);

  const repetida = await simular();
  expect(repetida.status()).toBe(200);
  expect((await repetida.json()).simulacion.id).toBe(primeraJson.simulacion.id);

  let historial;
  await expect.poll(async () => {
    const respuesta = await request.get(ruta, { headers });
    expect(respuesta.status()).toBe(200);
    historial = await respuesta.json();

    return historial.simulaciones.find((item) => item.id === primeraJson.simulacion.id)?.intentos?.[0]?.estado;
  }, { timeout: 30_000, intervals: [250, 500, 1_000] }).toBe('aceptado_simulado');
  expect(historial.simulaciones.filter((item) => item.id === primeraJson.simulacion.id)).toHaveLength(1);
  expect(historial.emision_fiscal_habilitada).toBe(false);
});

test('simulador SaaS real firma eventos locales, los procesa una vez y no cobra', async ({ request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a una copia MariaDB aislada y operador de plataforma de prueba.');
  expect(correoPlataforma).toBeTruthy();
  expect(clavePlataforma).toBeTruthy();

  const login = await request.post(`${apiBase}/plataforma/auth/login`, {
    data: { email: correoPlataforma, password: clavePlataforma, device_name: 'camdix-rc3-saas-e2e' },
  });
  expect(login.status()).toBe(200);
  const token = (await login.json()).token;
  const headers = { Accept: 'application/json', Authorization: `Bearer ${token}` };

  const estado = await request.get(`${apiBase}/plataforma/pasarela-prueba/estado`, { headers });
  expect(estado.status()).toBe(200);
  expect((await estado.json()).simulador).toMatchObject({ habilitado: true, solo_local: true, sin_cobros: true });

  const evento = {
    evento_id: randomUUID(),
    tipo_evento: 'suscripcion.cancelada',
    empresa_id: empresaId,
    suscripcion_empresa_id: suscripcionId,
    modo_cancelacion: 'fin_periodo',
  };
  const simular = () => request.post(`${apiBase}/plataforma/pasarela-prueba/simular`, { headers, data: evento });
  const primera = await simular();
  expect(primera.status()).toBe(201);
  const primeraJson = await primera.json();
  expect(primeraJson.evento.simulacion).toBe(true);
  expect(primeraJson.evento.suscripcion.estado).toBe('cancelacion_pendiente');

  const repetida = await simular();
  expect(repetida.status()).toBe(200);
  expect((await repetida.json()).evento.repetido).toBe(true);

  const eventos = await request.get(`${apiBase}/plataforma/pasarela-prueba/eventos?empresa_id=${empresaId}`, { headers });
  expect(eventos.status()).toBe(200);
  const resultados = await eventos.json();
  expect(resultados.eventos.data.filter((item) => item.evento_id === evento.evento_id)).toHaveLength(1);
});
