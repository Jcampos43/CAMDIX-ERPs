import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('niveles de stock: CRUD real de React a Laravel y MariaDB', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(120_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreUsuario = 'Usuario niveles E2E';
  const correo = `niveles-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const nombreEmpresa = `Empresa niveles E2E ${suffix}`;
  const numeroDocumento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(nombreUsuario);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel('Número de documento').fill(numeroDocumento);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const authorization = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const crear = async (ruta, data) => {
    const response = await request.post(`${apiBase}${ruta}`, { headers: authorization, data });
    expect(response.status(), ruta).toBe(201);
    return response.json();
  };
  const consultar = async (ruta) => {
    const response = await request.get(`${apiBase}${ruta}`, { headers: authorization });
    expect(response.status(), ruta).toBe(200);
    return response.json();
  };

  const unidad = await crear('/unidades-medida', {
    codigo: `UND-NIV-${suffix}`,
    descripcion: 'Unidad de prueba para umbrales',
    simbolo: 'und',
  });
  const producto = await crear('/productos', {
    codigo: `SKU-NIV-${suffix}`,
    nombre: `Producto niveles ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const almacen = await crear('/almacenes', {
    codigo: `ALM-NIV-${suffix}`,
    nombre: `Almacén niveles ${suffix}`,
  });

  await navegarA(page, /Niveles de stock/);
  await expect(page.getByRole('heading', { name: 'Niveles de stock' })).toBeVisible();
  await page.getByRole('button', { name: /Configurar nivel/ }).click();
  await page.getByLabel('Buscar almacén').fill(almacen.almacen.codigo);
  const selectorAlmacen = page.getByLabel('Almacén', { exact: true });
  await expect(selectorAlmacen.locator(`option[value="${almacen.almacen.id}"]`)).toBeAttached();
  await selectorAlmacen.selectOption(String(almacen.almacen.id));

  await page.getByLabel('Buscar producto inventariable').fill(producto.producto.codigo);
  const selectorProducto = page.getByLabel('Producto inventariable', { exact: true });
  await expect(selectorProducto.locator(`option[value="${producto.producto.id}"]`)).toBeAttached();
  await selectorProducto.selectOption(String(producto.producto.id));
  await page.getByLabel('Cantidad mínima').fill('1.000001');
  await page.getByLabel('Cantidad máxima').fill('10.000009');
  await page.getByRole('button', { name: 'Guardar niveles' }).click();

  const filasCreadas = await consultar(`/inventario/niveles?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(filasCreadas.niveles_stock.data).toHaveLength(1);
  expect(filasCreadas.niveles_stock.data[0]).toMatchObject({
    almacen_id: almacen.almacen.id,
    producto_id: producto.producto.id,
    cantidad_minima: '1.000001',
    cantidad_maxima: '10.000009',
  });
  const fila = page.getByRole('row').filter({ hasText: producto.producto.codigo });
  await expect(fila).toContainText('1.000001');
  await expect(fila).toContainText('10.000009');

  await fila.getByRole('button', { name: 'Editar' }).click();
  await page.getByLabel('Cantidad mínima').fill('2.000002');
  await page.getByLabel('Cantidad máxima').fill('20.000008');
  await page.getByRole('button', { name: 'Guardar niveles' }).click();
  const filasActualizadas = await consultar(`/inventario/niveles?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(filasActualizadas.niveles_stock.data).toHaveLength(1);
  expect(filasActualizadas.niveles_stock.data[0].cantidad_minima).toBe('2.000002');
  expect(filasActualizadas.niveles_stock.data[0].cantidad_maxima).toBe('20.000008');

  page.once('dialog', (dialog) => dialog.accept());
  await fila.getByRole('button', { name: 'Retirar' }).click();
  await expect(page.getByText('No hay niveles configurados')).toBeVisible();
  const filasEliminadas = await consultar(`/inventario/niveles?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(filasEliminadas.niveles_stock.data).toHaveLength(0);
});
