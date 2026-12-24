import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';

test('fabricación real registra y revierte avances preliminares sin recibir producto ni mover inventario', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel y un esquema MariaDB aislado autorizado.');
  test.setTimeout(120_000);
  page.setDefaultTimeout(20_000);
  await page.setViewportSize({ width: 1440, height: 900 });

  const suffix = `${Date.now()}${Math.floor(Math.random() * 100_000)}`.slice(-12);
  const name = 'Operador de producción E2E';
  const email = `produccion-avance-${suffix}@camdix.test`;
  const password = `Camdix-Produccion-${suffix}-Segura`;
  const companyName = `Empresa avance E2E ${suffix}`;
  const document = `20${String(Date.now()).slice(-9)}`;
  const date = new Date().toISOString().slice(0, 10);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi[oó]n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(name);
  await page.getByLabel(/Correo electr[oó]nico/).fill(email);
  await page.locator('input[type="password"]').nth(0).fill(password);
  await page.locator('input[type="password"]').nth(1).fill(password);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel(/Raz[oó]n social/).fill(companyName);
  await page.getByLabel('Nombre comercial').fill(companyName);
  await page.getByLabel(/N[uú]mero de documento/).fill(document);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(companyName, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const postJson = async (path, body, status = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data: body });
    expect(response.status(), `${path}: ${await response.text()}`).toBe(status);
    return response.json();
  };
  const getJson = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(200);
    return response.json();
  };

  const unit = await postJson('/unidades-medida', { codigo: `UE${suffix}`, descripcion: 'Unidad E2E', simbolo: 'und' });
  const finishedProduct = await postJson('/productos', {
    codigo: `FIN${suffix}`,
    nombre: `Producto terminado ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unit.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const component = await postJson('/productos', {
    codigo: `MAT${suffix}`,
    nombre: `Material ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unit.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const warehouse = await postJson('/almacenes', {
    codigo: `ALM${suffix}`,
    nombre: `Almacén avance ${suffix}`,
  });
  const formula = await postJson('/fabricacion/formulas', {
    codigo: `FORM${suffix}`,
    nombre: `Fórmula ${suffix}`,
    producto_id: finishedProduct.producto.id,
    version: {
      rendimiento: '10.000000',
      unidad_medida_id: unit.unidad_medida.id,
      componentes: [{ producto_id: component.producto.id, cantidad: '1.000000' }],
    },
  });
  const formulaDetails = await getJson(`/fabricacion/formulas/${formula.formula.id}`);
  const versionId = formulaDetails.versiones[0].id;
  await postJson(`/fabricacion/formulas/${formula.formula.id}/versiones/${versionId}/publicar`, {}, 200);
  const order = await postJson('/fabricacion/ordenes', {
    codigo: `OP-AVANCE-${suffix}`,
    formula_produccion_id: formula.formula.id,
    version_id: versionId,
    cantidad_objetivo: '10.000000',
  });

  const inventoryQuery = `almacen_id=${warehouse.almacen.id}&producto_id=${finishedProduct.producto.id}`;
  const stockBefore = (await getJson(`/inventario/existencias?${inventoryQuery}&por_pagina=100`)).existencias.data;
  const kardexBefore = (await getJson(`/inventario/kardex?${inventoryQuery}`)).movimientos.data;
  await page.evaluate(() => { window.location.hash = '#/almacenes/ordenes-de-produccion'; });
  await expect(page.getByRole('heading', { name: /Órdenes de producción/ })).toBeVisible({ timeout: 20_000 });
  const orderRow = page.getByRole('row').filter({ hasText: order.orden.codigo });
  await expect(orderRow).toBeVisible();
  await orderRow.getByRole('button', { name: 'Ver planificación' }).click();

  const panel = page.locator('.formula-reservation-panel').filter({ hasText: 'Resultados preliminares' });
  await expect(panel.getByRole('heading', { name: 'Resultados preliminares' })).toBeVisible();
  await panel.getByRole('button', { name: 'Registrar avance' }).click();
  const dialog = page.getByRole('dialog', { name: 'Registrar avance preliminar' });
  await dialog.getByLabel('Cantidad reportada').fill('6.000000');
  await dialog.getByLabel(/Fecha de producci[oó]n/).fill(date);
  await dialog.getByLabel(/Observaci[oó]n opcional/).fill('Avance parcial ficticio E2E.');
  const createRequest = page.waitForRequest((requestItem) => (
    requestItem.url().endsWith(`/api/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`)
    && requestItem.method() === 'POST'
  ));
  const createResponse = page.waitForResponse((response) => (
    response.url().endsWith(`/api/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`)
    && response.request().method() === 'POST'
  ));
  await dialog.getByRole('button', { name: 'Guardar avance' }).click();
  const requestBody = (await createRequest).postDataJSON();
  expect(requestBody).not.toHaveProperty('empresa_id');
  expect(requestBody).toMatchObject({ cantidad: '6.000000', fecha_produccion: date });
  expect((await createResponse).status()).toBe(201);

  const resultsTable = panel.getByRole('table', { name: new RegExp(`Resultados preliminares de ${order.orden.codigo}`) });
  const resultRow = resultsTable.getByRole('row').filter({ hasText: '6.000000' });
  await expect(resultRow).toContainText('vigente');
  const summary = (await getJson(`/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`)).resumen;
  expect(summary).toMatchObject({ objetivo: '10.000000', reportada: '6.000000', pendiente: '4.000000' });

  const repeated = await postJson(`/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`, requestBody, 200);
  expect(repeated.repetida).toBe(true);
  expect(repeated.resultado.id).toBeTruthy();
  const oversized = await request.post(`${apiBase}/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`, {
    headers,
    data: { cantidad: '5.000000', fecha_produccion: date, clave_idempotencia: `exceso-${suffix}` },
  });
  expect(oversized.status()).toBe(409);
  expect((await getJson(`/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`)).resultados).toHaveLength(1);

  await resultRow.getByRole('button', { name: 'Revertir registro' }).click();
  const reversalDialog = page.getByRole('dialog', { name: 'Revertir avance preliminar' });
  await reversalDialog.getByLabel('Motivo').fill('Se corrige el reporte ficticio.');
  const reversalResponse = page.waitForResponse((response) => (
    response.url().endsWith(`/api/fabricacion/ordenes/${order.orden.id}/resultados-preliminares/${repeated.resultado.id}/revertir`)
    && response.request().method() === 'POST'
  ));
  await reversalDialog.getByRole('button', { name: 'Confirmar reversión' }).click();
  expect((await reversalResponse).status()).toBe(200);
  await expect(resultRow).toContainText('revertido');
  await expect(resultRow).toContainText('Se corrige el reporte ficticio.');

  const afterReversal = await getJson(`/fabricacion/ordenes/${order.orden.id}/resultados-preliminares`);
  expect(afterReversal.resultados).toHaveLength(1);
  expect(afterReversal.resumen).toMatchObject({ objetivo: '10.000000', reportada: '0.000000', pendiente: '10.000000' });
  expect((await getJson(`/inventario/existencias?${inventoryQuery}&por_pagina=100`)).existencias.data).toEqual(stockBefore);
  expect((await getJson(`/inventario/kardex?${inventoryQuery}`)).movimientos.data).toEqual(kardexBefore);

  const cancelResponse = await request.post(`${apiBase}/fabricacion/ordenes/${order.orden.id}/cancelar`, {
    headers,
    data: { motivo: 'El historial preliminar impide cancelar la orden.' },
  });
  expect(cancelResponse.status()).toBe(409);
  const orderAfter = (await getJson(`/fabricacion/ordenes/${order.orden.id}`)).orden;
  expect(orderAfter.estado).toBe('en_proceso');
});
