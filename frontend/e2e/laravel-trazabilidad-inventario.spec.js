import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('transición histórica de lotes y vencimientos en React, Laravel y MariaDB', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(120_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const correo = `trazabilidad-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const empresa = `Empresa trazabilidad E2E ${suffix}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador trazabilidad ${suffix}`);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(empresa);
  await page.getByLabel('Nombre comercial').fill(empresa);
  await page.getByLabel('Número de documento').fill(`20${String(Date.now()).slice(-9)}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(empresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data });
    expect(response.status(), path).toBe(201);
    return response.json();
  };
  const get = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(200);
    return response.json();
  };

  const unidad = await post('/unidades-medida', {
    codigo: `UND-TRZ-${suffix}`,
    descripcion: 'Unidad de transición de trazabilidad',
    simbolo: 'und',
  });
  const producto = await post('/productos', {
    codigo: `SKU-TRZ-${suffix}`,
    nombre: `Producto histórico ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '12.00',
    controla_existencias: true,
  });
  const almacen = await post('/almacenes', {
    codigo: `ALM-TRZ-${suffix}`,
    nombre: `Almacén trazabilidad ${suffix}`,
  });
  await post('/inventario/saldos-iniciales', {
    almacen_id: almacen.almacen.id,
    producto_id: producto.producto.id,
    cantidad: '5.000000',
    costo_unitario: '2.0000000000',
    referencia: `fixture-${suffix}`,
  });
  const kardexAntes = await get(`/inventario/kardex?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);

  await navegarA(page, /Lotes, series y vencimientos/);
  await expect(page.getByRole('heading', { name: 'Trazabilidad de inventario' })).toBeVisible();
  await page.getByRole('button', { name: 'Saldos históricos' }).click();
  await page.getByLabel('Producto ID').fill(String(producto.producto.id));
  await page.getByRole('button', { name: 'Consultar saldos' }).click();
  await expect(page.getByLabel('Cantidad contada')).toHaveValue('');
  await page.getByLabel('Controlar vencimientos').check();
  await page.getByLabel('Cantidad contada').fill('5.000000');
  await page.getByLabel('Código').fill(`LOTE-TRZ-${suffix}`);
  await page.getByLabel('Cantidad', { exact: true }).fill('5.000000');
  await page.getByLabel('Ingreso real').fill(new Date(Date.now() - 86_400_000).toISOString().slice(0, 10));
  await page.getByLabel('Vencimiento real').fill(new Date(Date.now() + 90 * 86_400_000).toISOString().slice(0, 10));
  await page.getByLabel('Motivo y referencia del conteo').fill('Transición física de existencias de demostración E2E.');
  await page.getByRole('button', { name: 'Registrar transición auditada' }).click();
  await expect(page.getByText('Transición de trazabilidad registrada.')).toBeVisible();

  const existencias = await get(`/inventario/existencias?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(existencias.existencias.data[0].cantidad).toBe('5.000000');
  const kardexDespues = await get(`/inventario/kardex?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(kardexDespues.movimientos.data).toHaveLength(kardexAntes.movimientos.data.length);

  await page.getByRole('button', { name: 'Lotes', exact: true }).click();
  await page.getByLabel('Producto ID').fill(String(producto.producto.id));
  await page.getByRole('button', { name: 'Buscar' }).click();
  await expect(page.getByRole('cell', { name: `LOTE-TRZ-${suffix}` })).toBeVisible();
  const lotes = await get(`/inventario/lotes?producto_id=${producto.producto.id}&almacen_id=${almacen.almacen.id}`);
  expect(lotes.lotes.data).toHaveLength(1);
  expect(lotes.lotes.data[0]).toMatchObject({
    codigo_lote: `LOTE-TRZ-${suffix}`,
    fecha_vencimiento: expect.any(String),
    saldo_total: '5.000000',
  });
});
