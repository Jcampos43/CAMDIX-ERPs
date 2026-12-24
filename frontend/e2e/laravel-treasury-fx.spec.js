import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('la UI registra y revierte una transferencia PEN/USD con Laravel y MariaDB reales', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado al esquema MariaDB de pruebas aislado.');
  test.setTimeout(120_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const name = `Usuario FX ${suffix}`;
  const email = `fx-${suffix}@camdix.test`;
  const password = `Camdix-FX-${suffix}-Seguro`;
  const companyName = `Empresa FX ${suffix}`;
  const documentNumber = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(name);
  await page.getByLabel('Correo electrónico').fill(email);
  await page.locator('input[type="password"]').nth(0).fill(password);
  await page.locator('input[type="password"]').nth(1).fill(password);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(companyName);
  await page.getByLabel('Nombre comercial').fill(companyName);
  await page.getByLabel('Número de documento').fill(documentNumber);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.getByRole('heading', { name: `Hola, ${name.split(' ')[0]}` })).toBeVisible({ timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const postJson = async (path, body) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data: body });
    expect(response.status(), path).toBe(201);
    return response.json();
  };
  const getJson = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(200);
    return response.json();
  };

  const penCash = await postJson('/cajas', {
    codigo: `PEN${suffix}`,
    nombre: `Caja PEN ${suffix}`,
    moneda: 'PEN',
  });
  const usdCash = await postJson('/cajas', {
    codigo: `USD${suffix}`,
    nombre: `Caja USD ${suffix}`,
    moneda: 'USD',
  });
  const penSession = await postJson(`/cajas/${penCash.caja.id}/sesiones`, {
    importe_apertura: '100.00',
    tipo_cambio: '1',
  });
  const usdSession = await postJson(`/cajas/${usdCash.caja.id}/sesiones`, {
    importe_apertura: '10.00',
    tipo_cambio: '4',
  });

  await navegarA(page, /Movimientos de tesorería/);
  await expect(page.getByRole('heading', { name: 'Movimientos de tesorería' })).toBeVisible();
  await page.getByRole('button', { name: 'Transferir' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Tipo de origen').selectOption('caja');
  await dialog.getByLabel('Caja de origen', { exact: true }).selectOption(String(penCash.caja.id));
  await dialog.getByLabel('Sesión de origen', { exact: true }).selectOption(String(penSession.sesion_caja.id));
  await dialog.getByLabel('Tipo de destino').selectOption('caja');
  await dialog.getByLabel('Caja de destino', { exact: true }).selectOption(String(usdCash.caja.id));
  await dialog.getByLabel('Sesión de destino', { exact: true }).selectOption(String(usdSession.sesion_caja.id));
  await dialog.getByLabel('Tipo de cambio (PEN a PEN)').fill('1');
  await dialog.getByLabel('Importe *', { exact: true }).fill('80.00');
  await dialog.getByLabel('Tipo de cambio (USD a PEN)').fill('4');
  await dialog.getByLabel('Importe recibido en USD').fill('20.00');
  await dialog.getByRole('button', { name: 'Confirmar transferencia' }).click();
  await expect(dialog).toHaveCount(0, { timeout: 15_000 });

  const balancesAfterTransfer = (await getJson('/tesoreria/saldos')).saldos_tesoreria.cajas;
  expect(balancesAfterTransfer.find((item) => Number(item.caja_id) === Number(penCash.caja.id)).saldo).toBe('20.00');
  expect(balancesAfterTransfer.find((item) => Number(item.caja_id) === Number(usdCash.caja.id)).saldo).toBe('30.00');
  const movementsAfterTransfer = (await getJson(`/movimientos-tesoreria?caja_id=${penCash.caja.id}&por_pagina=100`)).movimientos_tesoreria.data;
  const transferMovement = movementsAfterTransfer.find((item) => item.tipo === 'transferencia_salida');
  expect(transferMovement.transferencia.importe).toBe('80.00');
  expect(transferMovement.transferencia.moneda_destino).toBe('USD');
  expect(transferMovement.transferencia.importe_destino).toBe('20.00');

  const transferRow = page.getByRole('row').filter({ hasText: penCash.caja.nombre }).filter({ hasText: 'transferencia_salida' });
  await transferRow.getByRole('button', { name: /^Revertir transferencia/ }).click();
  const reversalDialog = page.getByRole('dialog');
  await reversalDialog.getByLabel('Sesión nueva en la caja de destino original', { exact: true }).selectOption(String(usdSession.sesion_caja.id));
  await reversalDialog.getByLabel('Sesión nueva en la caja de origen original', { exact: true }).selectOption(String(penSession.sesion_caja.id));
  await reversalDialog.getByLabel('Tipo de cambio (USD a PEN)').fill('4');
  await reversalDialog.getByLabel('Tipo de cambio (PEN a PEN)').fill('1');
  await reversalDialog.getByLabel('Motivo de reversión').fill('Verificación E2E de reversión cambiaria.');
  await reversalDialog.getByRole('button', { name: 'Confirmar reversión' }).click();
  await expect(reversalDialog).toHaveCount(0, { timeout: 15_000 });

  const balancesAfterReversal = (await getJson('/tesoreria/saldos')).saldos_tesoreria.cajas;
  expect(balancesAfterReversal.find((item) => Number(item.caja_id) === Number(penCash.caja.id)).saldo).toBe('100.00');
  expect(balancesAfterReversal.find((item) => Number(item.caja_id) === Number(usdCash.caja.id)).saldo).toBe('10.00');
  const movementsAfterReversal = (await getJson(`/movimientos-tesoreria?caja_id=${penCash.caja.id}&por_pagina=100`)).movimientos_tesoreria.data;
  expect(movementsAfterReversal.find((item) => item.tipo === 'transferencia_salida').transferencia.reversion).not.toBeNull();
});
