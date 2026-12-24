import { expect, test } from '@playwright/test';

test('solicita recuperación desde el acceso con respuesta neutral', async ({ page }) => {
  let solicitud;
  await page.route('**/api/auth/forgot-password', async (route) => {
    solicitud = route.request().postDataJSON();
    await route.fulfill({
      status: 202,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Si existe una cuenta con ese correo, recibirá instrucciones para restablecer la contraseña.' }),
    });
  });

  await page.goto('/');
  await page.getByRole('button', { name: '¿Olvidaste tu contraseña?' }).click();
  await expect(page.getByRole('heading', { name: 'Recupera tu acceso' })).toBeVisible();
  await page.getByLabel('Correo electrónico').fill('persona@example.test');
  await page.getByRole('button', { name: 'Enviar instrucciones' }).click();

  await expect(page.getByRole('status')).toContainText('Si existe una cuenta');
  expect(solicitud).toEqual({ email: 'persona@example.test' });
});

test('consume un enlace de un solo uso y confirma éxito sin mostrar el token', async ({ page }) => {
  let solicitud;
  await page.route('**/api/auth/reset-password', async (route) => {
    solicitud = route.request().postDataJSON();
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ message: 'La contraseña se restableció.' }) });
  });

  await page.goto('/?accion=restablecer-contrasena&token=token-de-prueba&email=persona%40example.test');
  await expect(page.getByRole('heading', { name: 'Restablecer contraseña' })).toBeVisible();
  await page.getByLabel('Nueva contraseña').fill('NuevaClaveSegura-2026');
  await page.getByLabel('Confirmar contraseña').fill('NuevaClaveSegura-2026');
  await page.getByRole('button', { name: 'Actualizar contraseña' }).click();

  await expect(page.getByRole('status')).toContainText('La contraseña se actualizó');
  expect(solicitud).toEqual({
    token: 'token-de-prueba',
    email: 'persona@example.test',
    password: 'NuevaClaveSegura-2026',
    password_confirmation: 'NuevaClaveSegura-2026',
  });
});
