import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
test.skip(!enabled, 'Requires a local Laravel server connected to an isolated MariaDB schema.');
test.use({ trace: 'off' });

test('el portal administra y audita una empresa usando la API real', async ({ page }) => {
  test.setTimeout(120_000);

  const email = process.env.CAMDIX_E2E_PLATFORM_EMAIL;
  const password = process.env.CAMDIX_E2E_PLATFORM_PASSWORD;

  expect(email).toBeTruthy();
  expect(password).toBeTruthy();

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreUsuario = `Operador SaaS E2E ${suffix}`;
  const correoUsuario = `e2e-plataforma-tenant-${suffix}@camdix.test`;
  const contrasenaUsuario = `Camdix-E2E-${suffix}-Segura`;
  const companyName = `Empresa E2E plataforma ${suffix}`;
  const numeroDocumento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(nombreUsuario);
  await page.getByLabel('Correo electrónico').fill(correoUsuario);
  await page.locator('input[type="password"]').nth(0).fill(contrasenaUsuario);
  await page.locator('input[type="password"]').nth(1).fill(contrasenaUsuario);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(companyName);
  await page.getByLabel('Nombre comercial').fill(companyName);
  await page.getByLabel('Número de documento').fill(numeroDocumento);
  const respuestaEmpresaPendiente = page.waitForResponse((response) => (
    new URL(response.url()).pathname === '/api/empresas' && response.request().method() === 'POST'
  ));
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  const respuestaEmpresa = await respuestaEmpresaPendiente;
  expect(respuestaEmpresa.status()).toBe(201);
  const empresaCreada = await respuestaEmpresa.json();
  const companyId = String(empresaCreada.empresa.id);
  await expect(page.locator('.welcome-block strong')).toHaveText(companyName);
  const tenantToken = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(tenantToken).toBeTruthy();

  await page.goto('/plataforma');
  await expect(page.getByRole('heading', { name: 'Administración de plataforma' })).toBeVisible();
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña').fill(password);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();

  await expect(page.getByRole('heading', { name: 'Empresas' })).toBeVisible();
  const navigation = page.getByRole('navigation', { name: 'Navegación de plataforma' });
  await navigation.getByRole('button', { name: 'Planes y suscripciones' }).click();
  await expect(page.getByRole('heading', { name: 'Planes y suscripciones' })).toBeVisible();

  const formularioSuscripcion = page.locator('.saas-subscription-form');
  const buscadorEmpresa = formularioSuscripcion.getByRole('searchbox', { name: 'Buscar empresa' });
  await buscadorEmpresa.fill(companyName);
  const selectorEmpresa = formularioSuscripcion.getByLabel('Empresa', { exact: true });
  await expect(selectorEmpresa.locator('option').filter({ hasText: companyName })).toHaveCount(1);
  await selectorEmpresa.selectOption(companyId);
  await expect(formularioSuscripcion.locator('select').nth(0)).toHaveValue(companyId);

  const tarjetaPlan = page.locator('.saas-plan-card').first();
  const nombrePlan = await tarjetaPlan.locator('header strong').innerText();
  const precioMensualOriginal = await tarjetaPlan.getByLabel('Mensual').inputValue();
  let cambioPrecioTemporal = false;
  if (!precioMensualOriginal) {
    await tarjetaPlan.getByLabel('Mensual').fill('1.00');
    await tarjetaPlan.getByLabel('Motivo de auditoría').fill('Precio temporal para integración E2E.');
    const respuestaGuardarPlan = page.waitForResponse((respuesta) => {
      const solicitud = respuesta.request();
      return new URL(respuesta.url()).pathname.startsWith('/api/plataforma/planes/') && solicitud.method() === 'PATCH';
    });
    await tarjetaPlan.getByRole('button', { name: 'Guardar plan' }).click();
    const respuesta = await respuestaGuardarPlan;
    const cuerpo = await respuesta.json();
    expect(respuesta.status(), JSON.stringify(cuerpo)).toBe(200);
    expect(cuerpo.plan.precio_mensual).toBe('1.00');
    cambioPrecioTemporal = true;
  }

  await formularioSuscripcion.locator('select').nth(1).selectOption({ label: nombrePlan });
  const planSeleccionado = await formularioSuscripcion.locator('select').nth(1).inputValue();
  await formularioSuscripcion.locator('select').nth(3).selectOption('mensual');
  await formularioSuscripcion.getByLabel('Motivo obligatorio').fill('Activación manual de suscripción en integración E2E.');
  await formularioSuscripcion.getByRole('button', { name: 'Activar suscripción' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'activa' })).toBeVisible();
  expect(Number(planSeleccionado)).toBeGreaterThan(0);

  if (cambioPrecioTemporal) {
    await tarjetaPlan.getByLabel('Mensual').fill(precioMensualOriginal);
    await tarjetaPlan.getByLabel('Motivo de auditoría').fill('Restauración del precio anterior de E2E.');
    await tarjetaPlan.getByRole('button', { name: 'Guardar plan' }).click();
  }

  await navigation.getByRole('button', { name: 'Empresas' }).click();
  await expect(page.getByRole('heading', { name: 'Empresas' })).toBeVisible();
  await page.getByLabel('Buscar empresa').fill(companyName);
  await page.getByRole('button', { name: 'Buscar', exact: true }).click();
  const fila = page.getByRole('row').filter({ hasText: companyName });
  await expect(fila).toBeVisible();
  await expect(fila.getByText('Activa')).toBeVisible();
  await fila.getByRole('button', { name: 'Suspender' }).click();
  await page.getByLabel('Motivo (obligatorio)').fill('Prueba E2E del portal de plataforma.');
  await page.getByRole('button', { name: 'Confirmar suspensión' }).click();

  await expect(fila.getByText('Suspendida')).toBeVisible();
  expect(await page.evaluate(() => sessionStorage.getItem('camdix_token'))).toBe(tenantToken);
  expect(await page.evaluate(() => sessionStorage.getItem('camdix_plataforma_token'))).toBeTruthy();

  await page.getByRole('button', { name: 'Auditoría' }).click();
  await expect(page.getByRole('heading', { name: 'Auditoría de plataforma' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: companyName })).toContainText('Prueba E2E del portal de plataforma.');

  const { responseOk, body } = await page.evaluate(async (name) => {
    const token = sessionStorage.getItem('camdix_plataforma_token');
    const response = await fetch(`/api/plataforma/empresas?buscar=${encodeURIComponent(name)}`, {
      headers: { Authorization: `Bearer ${token}` },
    });

    return { responseOk: response.ok, body: await response.json() };
  }, companyName);
  expect(responseOk).toBeTruthy();
  expect(String(body.empresas.data[0].id)).toBe(companyId);
  expect(body.empresas.data[0].activo).toBe(false);
});
