import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1'
  && process.env.CAMDIX_E2E_MAILPIT === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';
const mailboxBase = process.env.CAMDIX_MAILPIT_URL || 'http://127.0.0.1:8025';

test.use({ trace: 'off' });

test('invitación y recuperación consumen los enlaces recibidos en Mailpit local', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel en MariaDB aislada y Mailpit local en loopback.');
  test.setTimeout(180_000);
  page.setDefaultTimeout(20_000);

  const sufijo = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const correoAdministrador = `admin-${sufijo}@example.invalid`;
  const correoInvitado = `invitado-${sufijo}@example.invalid`;
  const nombreEmpresa = `Empresa Mailpit ${sufijo}`;
  const contrasenaAdministrador = `E2E-${sufijo}-Administrador-Seguro`;
  const contrasenaInvitado = `E2E-${sufijo}-Invitado-Seguro`;
  const contrasenaRestablecida = `E2E-${sufijo}-NuevaClave-Segura`;

  await page.goto('/');
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill('Administrador Mailpit de prueba');
  await page.getByLabel('Correo electrónico').fill(correoAdministrador);
  await page.locator('input[type="password"]').nth(0).fill(contrasenaAdministrador);
  await page.locator('input[type="password"]').nth(1).fill(contrasenaAdministrador);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible();
  await page.getByLabel('Razón social').fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel('Número de documento').fill(`20${String(Date.now()).slice(-9)}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.getByRole('heading', { name: /Hola, Administrador/ })).toBeVisible({ timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };

  const rolResponse = await request.post(`${apiBase}/roles`, {
    headers,
    data: { nombre: `rol-mailpit-${sufijo}`, descripcion: 'Rol sintético para prueba de correo.' },
  });
  expect(rolResponse.status()).toBe(201);
  const rolId = (await rolResponse.json()).rol.id;

  const idsMensajes = async (destinatario, clienteHttp) => {
    const respuesta = await clienteHttp.get(`${mailboxBase}/api/v1/messages?start=0&limit=100`);
    expect(respuesta.ok()).toBeTruthy();
    const { messages = [] } = await respuesta.json();

    return messages
      .filter((item) => item.To?.some((address) => address.Address === destinatario))
      .map((item) => item.ID);
  };

  const leerMensajeNuevo = async (destinatario, idsPrevios) => {
    const respuesta = await request.get(`${mailboxBase}/api/v1/messages?start=0&limit=100`);
    expect(respuesta.ok()).toBeTruthy();
    const { messages = [] } = await respuesta.json();
    const mensaje = messages.find((item) => !idsPrevios.includes(item.ID)
      && item.To?.some((address) => address.Address === destinatario));
    if (!mensaje) return null;

    const cuerpo = await request.get(`${mailboxBase}/view/${encodeURIComponent(mensaje.ID)}.txt`);
    expect(cuerpo.ok()).toBeTruthy();

    return await cuerpo.text();
  };

  const mensajesPreviosInvitacion = await idsMensajes(correoInvitado, request);
  const invitationResponse = await request.post(`${apiBase}/invitaciones-empresa`, {
    headers,
    data: { email: correoInvitado, rol_id: rolId },
  });
  expect(invitationResponse.status()).toBe(202);
  expect((await invitationResponse.json()).invitacion.email).toBe(correoInvitado);

  let cuerpoInvitacion = null;
  await expect.poll(async () => {
    cuerpoInvitacion = await leerMensajeNuevo(correoInvitado, mensajesPreviosInvitacion);
    return Boolean(cuerpoInvitacion);
  }, { timeout: 30_000, intervals: [250, 500, 1_000] }).toBe(true);

  const tokenInvitacion = cuerpoInvitacion.match(/[?&]token=([a-f0-9]{64})/i)?.[1];
  expect(tokenInvitacion).toBeTruthy();
  // La aceptación se hace desde una pestaña del destinatario, sin reutilizar
  // la sesión del administrador que creó la invitación.
  await page.evaluate(() => sessionStorage.removeItem('camdix_token'));
  await page.goto(`/?invitacion=empresa&token=${encodeURIComponent(tokenInvitacion)}`);
  await expect(page.getByRole('heading', { name: 'Aceptar invitación' })).toBeVisible();
  await expect(page.getByText(nombreEmpresa)).toBeVisible();
  await page.getByLabel('Nombre completo').fill('Usuario invitado Mailpit');
  await page.getByLabel('Contraseña', { exact: true }).fill(contrasenaInvitado);
  await page.getByLabel('Confirmar contraseña').fill(contrasenaInvitado);
  await page.getByRole('button', { name: 'Aceptar invitación' }).click();
  await expect(page.getByRole('status')).toContainText('Cuenta creada y membresía aceptada');

  const mensajesPreviosRecuperacion = await idsMensajes(correoInvitado, request);
  await page.goto('/');
  await page.getByRole('button', { name: '¿Olvidaste tu contraseña?' }).click();
  await page.getByLabel('Correo electrónico').fill(correoInvitado);
  await page.getByRole('button', { name: 'Enviar instrucciones' }).click();
  await expect(page.getByRole('status')).toContainText('Si existe una cuenta');

  let cuerpoRecuperacion = null;
  await expect.poll(async () => {
    cuerpoRecuperacion = await leerMensajeNuevo(correoInvitado, mensajesPreviosRecuperacion);
    return Boolean(cuerpoRecuperacion);
  }, { timeout: 30_000, intervals: [250, 500, 1_000] }).toBe(true);

  const tokenRecuperacion = cuerpoRecuperacion.match(/[?&]token=([a-f0-9]{64})/i)?.[1];
  expect(tokenRecuperacion).toBeTruthy();
  await page.goto(`/?accion=restablecer-contrasena&token=${encodeURIComponent(tokenRecuperacion)}&email=${encodeURIComponent(correoInvitado)}`);
  await expect(page.getByRole('heading', { name: 'Restablecer contraseña' })).toBeVisible();
  await page.getByLabel('Nueva contraseña').fill(contrasenaRestablecida);
  await page.getByLabel('Confirmar contraseña').fill(contrasenaRestablecida);
  await page.getByRole('button', { name: 'Actualizar contraseña' }).click();
  await expect(page.getByRole('status')).toContainText('La contraseña se actualizó');
});
