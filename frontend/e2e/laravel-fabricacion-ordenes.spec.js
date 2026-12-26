import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';
const apiBaseSecundaria = process.env.CAMDIX_E2E_API_BASE_SECONDARY;

test('ordenes reales: React planifica y Laravel persiste el snapshot en MariaDB', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel y un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);
  page.setDefaultTimeout(30_000);
  await page.setViewportSize({ width: 1440, height: 900 });

  const sufijo = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const correo = `produccion-e2e-${sufijo}@camdix.test`;
  const contrasena = `Camdix-E2E-${sufijo}-Segura`;
  const nombreEmpresa = `Empresa produccion E2E ${sufijo}`;
  const documento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi[oó]n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador produccion ${sufijo}`);
  await page.getByLabel(/Correo electr[oó]nico/).fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel(/Raz[oó]n social/).fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel(/N[uú]mero de documento/).fill(documento);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (ruta, datos, estado = 201) => {
    const respuesta = await request.post(`${apiBase}${ruta}`, { headers, data: datos });
    expect(respuesta.status(), ruta).toBe(estado);
    return respuesta.json();
  };
  const getJson = async (ruta, estado = 200) => {
    const respuesta = await request.get(`${apiBase}${ruta}`, { headers });
    expect(respuesta.status(), ruta).toBe(estado);
    return respuesta.json();
  };

  const base = sufijo.replace(/\D/g, '').slice(-12);
  const unidad = await post('/unidades-medida', {
    codigo: `OP${base}`,
    descripcion: `Unidad de produccion ${sufijo}`,
    simbolo: 'und',
  });
  const salida = await post('/productos', {
    codigo: `OUT${base}`,
    nombre: `Producto final ${sufijo}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
  });
  const insumo = await post('/productos', {
    codigo: `IN${base}`,
    nombre: `Insumo ${sufijo}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const creada = await post('/fabricacion/formulas', {
    codigo: `FOP${base}`,
    nombre: `Formula de E2E ${sufijo}`,
    producto_id: salida.producto.id,
    version: {
      rendimiento: '10.000000',
      unidad_medida_id: unidad.unidad_medida.id,
      componentes: [{ producto_id: insumo.producto.id, cantidad: '2.500000', merma_porcentaje: '1.2500' }],
    },
  });
  const formulaId = creada.formula.id;
  const formula = await getJson(`/fabricacion/formulas/${formulaId}`);
  const version = formula.versiones[0];
  await post(`/fabricacion/formulas/${formulaId}/versiones/${version.id}/publicar`, {}, 200);

  await page.evaluate(() => { window.location.hash = '#/almacenes/ordenes-de-produccion'; });
  await expect(page.getByRole('heading', { name: 'Órdenes de producción' })).toBeVisible({ timeout: 20_000 });
  await page.getByRole('button', { name: 'Planificar producción' }).click();
  const dialogo = page.getByRole('dialog', { name: 'Planificar orden' });
  const codigoOrden = `OP-E2E-${base}`;
  await dialogo.getByLabel('Código de orden').fill(codigoOrden);
  await dialogo.getByLabel('Fórmula', { exact: true }).selectOption(String(formulaId));
  await dialogo.getByLabel('Versión publicada').selectOption(String(version.id));
  await dialogo.getByLabel('Cantidad objetivo').fill('20.000000');
  await dialogo.getByLabel('Fecha programada').fill('2026-12-20');
  await dialogo.getByRole('button', { name: 'Guardar planificación' }).click();

  await expect(page.getByRole('row').filter({ hasText: codigoOrden })).toBeVisible({ timeout: 20_000 });
  await expect(page.getByRole('heading', { name: codigoOrden })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Componentes previstos de la orden' }).getByRole('cell', { name: '5.062500', exact: true })).toBeVisible();

  const ordenes = await getJson(`/fabricacion/ordenes?buscar=${encodeURIComponent(codigoOrden)}`);
  expect(ordenes.ordenes.data).toHaveLength(1);
  expect(ordenes.ordenes.data[0]).toMatchObject({
    codigo: codigoOrden,
    estado: 'planificada',
    cantidad_objetivo: '20.000000',
    formula: { id: formulaId },
    producto: { id: salida.producto.id },
    componentes: [{ producto: { id: insumo.producto.id }, cantidad_requerida: '5.062500' }],
  });
  expect(ordenes.ordenes.data[0]).not.toHaveProperty('empresa_id');
  const detalle = await getJson(`/fabricacion/ordenes/${ordenes.ordenes.data[0].id}`);
  expect(detalle.orden.componentes[0].cantidad_requerida).toBe('5.062500');

  if (apiBaseSecundaria) {
    const solicitudConcurrente = {
      codigo: `OP-RACE-${base}`,
      formula_produccion_id: formulaId,
      version_id: version.id,
      cantidad_objetivo: '1.000000',
    };
    const respuestas = await Promise.all([
      request.post(`${apiBase}/fabricacion/ordenes`, { headers, data: solicitudConcurrente }),
      request.post(`${apiBaseSecundaria}/fabricacion/ordenes`, { headers, data: solicitudConcurrente }),
    ]);
    expect(respuestas.map((respuesta) => respuesta.status()).sort()).toEqual([201, 422]);
    const carreras = await getJson(`/fabricacion/ordenes?buscar=${encodeURIComponent(solicitudConcurrente.codigo)}`);
    expect(carreras.ordenes.data).toHaveLength(1);
  }
});
