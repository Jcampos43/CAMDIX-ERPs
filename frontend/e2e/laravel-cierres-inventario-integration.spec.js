import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';

test.use({ trace: 'off' });

function fecha(year, month, day) {
  return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

test('Laravel y MariaDB: cierra, consulta y reabre el período desde la pantalla empresarial', async ({ page, request }) => {
  test.skip(!enabled, 'Opt-in: requiere Laravel con un esquema MariaDB de pruebas aislado y migraciones aplicadas.');
  test.setTimeout(120_000);

  const sufijo = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const usuario = `Usuario cierre E2E ${sufijo}`;
  const correo = `cierre-e2e-${sufijo}@camdix.test`;
  const clave = `Camdix-E2E-${sufijo}-Seguro`;
  const empresa = `Empresa cierre E2E ${sufijo}`;
  const documento = `20${String(Date.now()).slice(-9)}`;
  const ahora = new Date();
  const finMes = new Date(ahora.getFullYear(), ahora.getMonth(), 0);
  const inicioMes = new Date(finMes.getFullYear(), finMes.getMonth(), 1);
  const periodoInicio = fecha(inicioMes.getFullYear(), inicioMes.getMonth() + 1, 1);
  const periodoFin = fecha(finMes.getFullYear(), finMes.getMonth() + 1, finMes.getDate());

  await page.goto('/');
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(usuario);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(clave);
  await page.locator('input[type="password"]').nth(1).fill(clave);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible();
  await page.getByLabel('Razón social').fill(empresa);
  await page.getByLabel('Nombre comercial').fill(empresa);
  await page.getByLabel('Número de documento').fill(documento);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.getByRole('heading', { name: new RegExp(`Hola, ${usuario.split(' ')[0]}`) })).toBeVisible();

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const permisos = await request.get(`${apiBase}/permisos/efectivos`, { headers });
  expect(permisos.status()).toBe(200);
  expect((await permisos.json()).permisos).toEqual(expect.arrayContaining([
    'inventario.cierres.ver', 'inventario.cierres.cerrar', 'inventario.cierres.reabrir',
  ]));

  await page.goto('/#/almacenes/cierres');
  await expect(page.getByRole('heading', { name: 'Cierres de inventario' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Desde').fill(periodoInicio);
  await page.getByLabel('Hasta').fill(periodoFin);
  const cierreResponse = page.waitForResponse((response) => (
    new URL(response.url()).pathname === '/api/inventario/cierres' && response.request().method() === 'POST'
  ));
  await page.getByRole('button', { name: 'Cerrar periodo' }).click();
  const cierreHttp = await cierreResponse;
  expect(cierreHttp.status()).toBe(201);
  const cierre = (await cierreHttp.json()).cierre;
  expect(cierre.id).toBeGreaterThan(0);
  expect(cierreHttp.request().postDataJSON()).not.toHaveProperty('empresa_id');
  await expect(page.getByRole('dialog', { name: `Inventario al ${periodoFin}` })).toBeVisible();
  await expect(page.getByText('Este snapshot no contiene posiciones', { exact: false })).toBeVisible();
  await page.getByRole('button', { name: 'Cerrar detalle' }).click();

  await page.getByRole('button', { name: 'Reabrir' }).click();
  await page.getByLabel('Motivo obligatorio').fill('Revisión operativa de cierre en E2E real.');
  const reaperturaResponse = page.waitForResponse((response) => (
    new URL(response.url()).pathname === `/api/inventario/cierres/${cierre.id}/reabrir`
      && response.request().method() === 'POST'
  ));
  await page.getByRole('button', { name: 'Confirmar reapertura' }).click();
  expect((await reaperturaResponse).status()).toBe(200);

  const detalle = await request.get(`${apiBase}/inventario/cierres/${cierre.id}`, { headers });
  expect(detalle.status()).toBe(200);
  const cierreFinal = (await detalle.json()).cierre;
  expect(cierreFinal.estado).toBe('reabierto');
  expect(cierreFinal.eventos.map((evento) => evento.evento)).toEqual(['cerrado', 'reabierto']);
  expect(cierreFinal.eventos[1].motivo).toBe('Revisión operativa de cierre en E2E real.');
});
