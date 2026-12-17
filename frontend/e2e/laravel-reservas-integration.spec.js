import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('reservas: React registra, Laravel valida y MariaDB conserva la disponibilidad', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreEmpresa = `Empresa reservas E2E ${suffix}`;
  const correo = `reservas-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const digitos = String(Date.now()).slice(-9);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador reservas ${suffix}`);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel('Número de documento').fill(`20${digitos}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data, status = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data });
    expect(response.status(), path).toBe(status);
    return response;
  };
  const getJson = async (path, status = 200) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(status);
    return response.json();
  };

  const tercero = await post('/terceros', {
    tipo_documento: '6',
    numero_documento: `20${String(Number(digitos) + 1).padStart(9, '0').slice(-9)}`,
    razon_social: `Cliente reservas E2E ${suffix}`,
    es_cliente: true,
  }).then((response) => response.json());
  const unidad = await post('/unidades-medida', {
    codigo: `UR${suffix.replace(/\D/g, '').slice(-12)}`,
    descripcion: 'Unidad de reserva E2E',
    simbolo: 'und',
  }).then((response) => response.json());
  const producto = await post('/productos', {
    codigo: `RS${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Producto reservas E2E ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
  }).then((response) => response.json());
  const almacen = await post('/almacenes', {
    codigo: `AL${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Almacén reservas E2E ${suffix}`,
  }).then((response) => response.json());

  await post('/inventario/saldos-iniciales', {
    almacen_id: almacen.almacen.id,
    producto_id: producto.producto.id,
    cantidad: '10.000000',
    costo_unitario: '4.0000000000',
    referencia: `RESERVAS-E2E-${suffix}`,
  });

  const pedidoRespuesta = await post('/ventas', {
    tercero_id: tercero.tercero.id,
    fecha: new Date().toISOString().slice(0, 10),
    condicion_pago: 'contado',
    detalles: [{ producto_id: producto.producto.id, cantidad: '5.000000' }],
  }).then((response) => response.json());
  const pedido = pedidoRespuesta.pedido;
  await post(`/ventas/${pedido.id}/aprobar`, {}, 200);

  await navegarA(page, /Ventas/);
  await expect(page.getByRole('heading', { name: 'Pedidos de venta' })).toBeVisible();
  const fila = page.getByRole('row').filter({ hasText: pedido.numero });
  await expect(fila).toBeVisible({ timeout: 20_000 });
  await fila.getByRole('button', { name: `Ver detalle de Pedido ${pedido.numero}` }).click();

  const detalle = page.getByRole('dialog').last();
  await expect(detalle.getByRole('heading', { name: pedido.numero })).toBeVisible();
  const formulario = detalle.locator('.reservation-create-form');
  await formulario.getByLabel(new RegExp(`Almacén para reservar ${producto.producto.nombre}`)).selectOption(String(almacen.almacen.id));
  await formulario.getByLabel(new RegExp(`Cantidad a reservar de ${producto.producto.nombre}`)).fill('3.000000');

  const respuestaReserva = page.waitForResponse((response) => (
    response.url().endsWith(`/api/ventas/${pedido.id}/detalles/${pedido.detalles[0].id}/reservas`)
    && response.request().method() === 'POST'
  ));
  await formulario.getByRole('button', { name: 'Registrar reserva' }).click();
  expect((await respuestaReserva).status()).toBe(201);
  const panel = detalle.locator('section[aria-labelledby="reservas-pedido-title"]');
  await expect(panel.getByRole('cell', { name: '3', exact: true })).toHaveCount(2);

  const reservas = await getJson(`/ventas/${pedido.id}/reservas`);
  expect(reservas.reservas.data).toHaveLength(1);
  expect(reservas.reservas.data[0].cantidad_reservada).toBe('3.000000');
  expect(reservas.disponibilidades[0].cantidad_disponible).toBe('7.000000');

  const salidaExcesiva = await request.post(`${apiBase}/inventario/salidas`, {
    headers,
    data: {
      almacen_id: almacen.almacen.id,
      producto_id: producto.producto.id,
      cantidad: '8.000000',
      referencia: `SALIDA-RESERVA-E2E-${suffix}`,
      observacion: 'Prueba de disponibilidad protegida por reserva.',
    },
  });
  expect(salidaExcesiva.status()).toBe(409);
  const existencias = await getJson(`/inventario/existencias?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(existencias.existencias.data[0].cantidad).toBe('10.000000');
});
