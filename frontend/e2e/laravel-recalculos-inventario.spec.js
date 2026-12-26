import { randomUUID } from 'node:crypto';
import process from 'node:process';
import { expect, test } from '@playwright/test';
import { navegarA } from './navegacion-erp.js';

const schemaAutorizado = 'camdix_erp_concurrency_test_20261226_recalculo_83c1';
const enabled = process.env.CAMDIX_E2E_LARAVEL === '1'
  && process.env.CAMDIX_E2E_EXPECTED_DATABASE === schemaAutorizado;
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('recalcula y versiona el Kardex desde React, Laravel y MariaDB aislada', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere habilitación explícita y el esquema MariaDB aislado exacto del ensayo de recálculo.');
  test.setTimeout(180_000);

  const sufijo = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const empresa = `Empresa replay E2E ${sufijo}`;
  const usuario = `Operador replay ${sufijo}`;
  const correo = `replay-e2e-${sufijo}@camdix.test`;
  const clave = `Camdix-E2E-${sufijo}-Seguro`;
  const documento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi[oó]n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(usuario);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(clave);
  await page.locator('input[type="password"]').nth(1).fill(clave);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(empresa);
  await page.getByLabel('Nombre comercial').fill(empresa);
  await page.getByLabel('Número de documento').fill(documento);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(empresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data, expectedStatus = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data });
    expect(response.status(), path).toBe(expectedStatus);
    return response.json();
  };
  const get = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(200);
    return response.json();
  };

  const permisos = await get('/permisos/efectivos');
  expect(permisos.permisos).toEqual(expect.arrayContaining([
    'inventario.recalculos.simular',
    'inventario.recalculos.ejecutar',
  ]));

  const unidad = (await post('/unidades-medida', {
    codigo: `UR${sufijo.replace(/\D/g, '').slice(-12)}`,
    descripcion: 'Unidad ficticia para recálculo E2E',
    simbolo: 'und',
  })).unidad_medida;
  const producto = (await post('/productos', {
    codigo: `RP${sufijo.replace(/\D/g, '').slice(-12)}`,
    nombre: `Producto replay ${sufijo}`,
    tipo: 'producto',
    unidad_medida_id: unidad.id,
    precio_venta: '1.00',
    controla_existencias: true,
  })).producto;
  const almacen = (await post('/almacenes', {
    codigo: `AR${sufijo.replace(/\D/g, '').slice(-12)}`,
    nombre: `Almacén replay ${sufijo}`,
  })).almacen;

  const inicial = (await post('/inventario/saldos-iniciales', {
    almacen_id: almacen.id,
    producto_id: producto.id,
    cantidad: '10.000000',
    costo_unitario: '5.0000000000',
    referencia: `REPLAY-INICIAL-${sufijo}`,
  })).operacion;
  const objetivo = (await post('/inventario/entradas', {
    almacen_id: almacen.id,
    producto_id: producto.id,
    cantidad: '10.000000',
    costo_unitario: '20.0000000000',
    referencia: `REPLAY-ENTRADA-${sufijo}`,
  })).operacion;

  const simularInicial = {
    operacion_inventario_id: inicial.id,
    fecha_efectiva: '2026-12-01',
    motivo: 'Fijar la apertura ficticia para el escenario de orden histórico.',
    clave_idempotencia: randomUUID(),
  };
  const apertura = await post('/inventario/recalculos/simular', simularInicial, 200);
  expect(apertura.simulacion.saldos_por_stream).toBeTruthy();
  await post('/inventario/recalculos/aplicar', {
    ...simularInicial,
    hash_proyeccion: apertura.simulacion.hash_proyeccion,
  }, 200);

  await navegarA(page, /Recálculo retroactivo/);
  await expect(page.getByRole('heading', { name: 'Recálculo retroactivo' })).toBeVisible();
  const filaObjetivo = page.getByRole('row').filter({ hasText: `#${objetivo.id}` });
  await expect(filaObjetivo).toHaveCount(1);
  await filaObjetivo.getByRole('button', { name: 'Seleccionar' }).click();
  await page.getByLabel('Nueva fecha efectiva').fill('2026-12-15');
  await page.getByLabel('Motivo').fill('La recepción ocurrió antes de su registro contable operativo.');

  const simulacionHttpPromise = page.waitForResponse((response) => (
    new URL(response.url()).pathname === '/api/inventario/recalculos/simular'
      && response.request().method() === 'POST'
  ));
  await page.getByRole('button', { name: 'Simular recálculo' }).click();
  const simulacionHttp = await simulacionHttpPromise;
  expect(simulacionHttp.status()).toBe(200);
  const simulacion = (await simulacionHttp.json()).simulacion;
  expect(simulacion.hash_proyeccion).toMatch(/^[a-f0-9]{64}$/);
  expect(simulacion.movimientos.length).toBe(2);
  expect(simulacion.impactos_no_automaticos).toBeTruthy();
  await expect(page.getByRole('heading', { name: 'Resultado de simulación' })).toBeVisible();
  await expect(page.getByText(/Los asientos contables definitivos y snapshots de fabricación se mantienen intactos/i)).toBeVisible();

  await page.getByRole('button', { name: 'Aplicar versión simulada' }).click();
  await expect(page.getByRole('dialog', { name: 'Aplicar recálculo operativo' })).toBeVisible();
  const aplicarHttpPromise = page.waitForResponse((response) => (
    new URL(response.url()).pathname === '/api/inventario/recalculos/aplicar'
      && response.request().method() === 'POST'
  ));
  await page.getByRole('button', { name: 'Confirmar aplicación' }).click();
  const aplicarHttp = await aplicarHttpPromise;
  expect(aplicarHttp.status()).toBe(200);
  expect((await aplicarHttp.json()).recalculo.idempotente).toBe(false);
  await expect(page.getByRole('heading', { name: 'Recálculo aplicado' })).toBeVisible();

  const kardex = await get(`/inventario/kardex?almacen_id=${almacen.id}&producto_id=${producto.id}`);
  expect(kardex.movimientos.data).toHaveLength(2);
  const movimientoObjetivo = kardex.movimientos.data.find((movimiento) => movimiento.operacion_id === objetivo.id);
  expect(movimientoObjetivo).toBeTruthy();
  expect(String(movimientoObjetivo.fecha_efectiva).slice(0, 10)).toBe('2026-12-15');
  const existencias = await get(`/inventario/existencias?almacen_id=${almacen.id}&producto_id=${producto.id}`);
  expect(existencias.existencias.data[0]).toMatchObject({
    cantidad: '20.000000',
    costo_promedio: '12.5000000000',
  });

  const candidatos = await get(`/inventario/recalculos/candidatos?almacen_id=${almacen.id}&producto_id=${producto.id}`);
  const candidatoAplicado = candidatos.data.find((candidato) => candidato.operacion_inventario_id === objetivo.id);
  expect(candidatoAplicado.fecha_efectiva_vigente.slice(0, 10)).toBe('2026-12-15');
  expect(candidatoAplicado.recalculo_version_actual).toBeGreaterThan(0);
  expect(candidatoAplicado.fecha_efectiva_original.slice(0, 10)).not.toBe('2026-12-15');

  const historial = await get(`/inventario/recalculos?almacen_id=${almacen.id}&producto_id=${producto.id}`);
  expect(historial.data[0].version).toBe(2);
  expect(historial.data[0].usuario.id).toBeTruthy();
  expect(historial.data[0].streams_activos).toBe(1);
  const detalle = await get(`/inventario/recalculos/${historial.data[0].id}?por_pagina=100`);
  expect(detalle.recalculo.id).toBe(historial.data[0].id);
  expect(detalle.detalles.total).toBe(2);
  expect(detalle.detalles.data.some((fila) => fila.fecha_efectiva.startsWith('2026-12-15'))).toBe(true);

  await page.getByRole('button', { name: /Ver detalle de la versi.n 2/ }).click();
  await expect(page.getByRole('heading', { name: /Detalle de la versi.n #2/ })).toBeVisible();
  await expect(page.locator('.recalculation-history-detail').getByText(producto.nombre).first()).toBeVisible();
});
