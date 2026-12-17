import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('conteo trazable: React captura, un segundo usuario aprueba y MariaDB conserva lotes y kardex', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(240_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreEmpresa = `Empresa conteo E2E ${suffix}`;
  const correo = `conteo-e2e-${suffix}@camdix.test`;
  const correoAprobador = `aprobador-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const digitos = String(Date.now()).slice(-9);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi[oó]n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador conteo ${suffix}`);
  await page.locator('input[type="email"]').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel(/Raz[oó]n social/).fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel(/N[uú]mero de documento/).fill(`20${digitos}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data, status = 201, requestHeaders = headers) => {
    const response = await request.post(`${apiBase}${path}`, { headers: requestHeaders, data });
    expect(response.status(), path).toBe(status);
    return response.json();
  };
  const put = async (path, data, status = 200, requestHeaders = headers) => {
    const response = await request.put(`${apiBase}${path}`, { headers: requestHeaders, data });
    expect(response.status(), path).toBe(status);
    return response.json();
  };
  const get = async (path, status = 200, requestHeaders = headers) => {
    const response = await request.get(`${apiBase}${path}`, { headers: requestHeaders });
    expect(response.status(), path).toBe(status);
    return response.json();
  };

  const empresa = (await get('/empresa-activa')).empresa;
  const unidad = (await post('/unidades-medida', {
    codigo: `CE${suffix.replace(/\D/g, '').slice(-12)}`,
    descripcion: 'Unidad de conteo E2E',
    simbolo: 'und',
  })).unidad_medida;
  const producto = (await post('/productos', {
    codigo: `CT${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Producto lote conteo ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.id,
    precio_venta: '10.00',
    controla_existencias: true,
    controla_lotes: true,
  })).producto;
  const almacen = (await post('/almacenes', {
    codigo: `AC${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Almacén conteo ${suffix}`,
  })).almacen;
  const codigoLoteA = `LOTE-A-${suffix}`;
  const codigoLoteB = `LOTE-B-${suffix}`;

  await post('/inventario/saldos-iniciales', {
    almacen_id: almacen.id,
    producto_id: producto.id,
    cantidad: '5.000000',
    costo_unitario: '2.0000000000',
    referencia: `CONTEO-E2E-${suffix}`,
    lotes: [
      { codigo_lote: codigoLoteA, cantidad: '2.000000' },
      { codigo_lote: codigoLoteB, cantidad: '3.000000' },
    ],
  });

  const roles = await get('/roles');
  const rolAdministrador = roles.roles.find((rol) => rol.codigo_sistema === 'administrador');
  expect(rolAdministrador).toBeTruthy();
  await post('/auth/register', {
    name: `Aprobador conteo ${suffix}`,
    email: correoAprobador,
    password: contrasena,
    password_confirmation: contrasena,
    device_name: `e2e-aprobador-${suffix}`,
  });
  await post('/usuarios', { email: correoAprobador, rol_id: rolAdministrador.id });
  const loginAprobador = await post('/auth/login', {
    email: correoAprobador,
    password: contrasena,
    device_name: `e2e-aprobador-login-${suffix}`,
  }, 200);
  const headersAprobador = { Authorization: `Bearer ${loginAprobador.token}`, Accept: 'application/json' };
  await put('/empresa-activa', { empresa_id: empresa.id }, 200, headersAprobador);

  await navegarA(page, /Conteos y ajustes/);
  await expect(page.getByRole('heading', { name: 'Conteos y ajustes' })).toBeVisible();
  await page.getByRole('button', { name: 'Registrar conteo' }).click();
  await page.getByLabel('Almacén', { exact: true }).selectOption(String(almacen.id));
  await page.getByLabel('Producto inventariable', { exact: true }).selectOption(String(producto.id));
  await expect(page.getByLabel(`Cantidad contada del lote ${codigoLoteA}`)).toBeVisible();
  await page.getByLabel(`Cantidad contada del lote ${codigoLoteA}`).fill('1.000000');
  await page.getByLabel(`Cantidad contada del lote ${codigoLoteB}`).fill('4.000000');
  await page.getByLabel('Observación del conteo').fill('Conteo físico de aceptación E2E.');

  const respuestaCaptura = page.waitForResponse((response) => (
    response.url().endsWith('/api/inventario/ajustes') && response.request().method() === 'POST'
  ));
  await page.getByRole('button', { name: 'Registrar conteo pendiente' }).click();
  const captura = await respuestaCaptura;
  expect(captura.status()).toBe(201);
  const conteo = (await captura.json()).ajuste;
  expect(conteo.empresa_id).toBe(empresa.id);
  expect(conteo.estado).toBe('pendiente');
  expect(conteo.cantidad_contada).toBe('5.000000');
  await expect(page.getByRole('button', { name: 'Revisar' })).toBeVisible();

  const aprobacion = await post(`/inventario/ajustes/${conteo.id}/aprobar`, {}, 200, headersAprobador);
  expect(aprobacion.ajuste.estado).toBe('aprobado');
  const detalle = (await get(`/inventario/ajustes/${conteo.id}`, 200, headersAprobador)).ajuste;
  expect(detalle.operacion_id).toBeTruthy();
  expect(detalle.lotes_contados.map((lote) => [lote.codigo_lote, lote.cantidad_contada])).toEqual([
    [codigoLoteA, '1.000000'],
    [codigoLoteB, '4.000000'],
  ]);
  expect(detalle.operacion.movimientos).toHaveLength(2);
  const lotes = await get(`/inventario/lotes?producto_id=${producto.id}&almacen_id=${almacen.id}`, 200, headersAprobador);
  const saldos = lotes.lotes.data.flatMap((lote) => lote.saldos.map((saldo) => [lote.codigo_lote, saldo.cantidad]));
  expect(saldos).toEqual([
    [codigoLoteA, '1.000000'],
    [codigoLoteB, '4.000000'],
  ]);
  const existencias = await get(`/inventario/existencias?almacen_id=${almacen.id}&producto_id=${producto.id}&por_pagina=1`, 200, headersAprobador);
  expect(existencias.existencias.data[0].cantidad).toBe('5.000000');
});
