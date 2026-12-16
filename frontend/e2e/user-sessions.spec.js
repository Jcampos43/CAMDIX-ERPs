import { expect, test } from '@playwright/test';
import { escanearContrasteVisible, escanearNombresAccesibles } from './accesibilidad.js';

const usuario = { id: 41, name: 'Jorge Campos', email: 'jorge@example.test' };
const empresa = {
  id: 7,
  razon_social: 'Empresa Demo S.A.C.',
  nombre_comercial: 'Empresa Demo',
  numero_documento: '20123456789',
  codigo_moneda: 'PEN',
};

async function iniciarApp(page, { conEmpresa = true, fallarCambioContrasena = false } = {}) {
  const tokens = [
    { id: 12, name: 'Este navegador', created_at: '2026-12-10T10:00:00Z', last_used_at: '2026-12-10T10:05:00Z', expires_at: null, actual: true },
    { id: 13, name: 'Portátil anterior', created_at: '2026-12-09T10:00:00Z', last_used_at: '2026-12-09T12:00:00Z', expires_at: null, actual: false },
  ];
  const solicitudes = [];

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const method = request.method();
    solicitudes.push({ path, method });

    let status = 200;
    let body = {};
    if (path === '/api/auth/login' && method === 'POST') body = { token: 'pat-empresa-e2e' };
    else if (path === '/api/auth/me') body = { user: usuario };
    else if (path === '/api/empresas') body = { empresas: conEmpresa ? [empresa] : [] };
    else if (path === '/api/empresa-activa' && method === 'GET') {
      if (conEmpresa) body = { empresa };
      else {
        status = 409;
        body = { message: 'Selecciona o registra una empresa para continuar.' };
      }
    }
    else if (path === '/api/permisos/efectivos') body = { empresa_id: empresa.id, permisos: [] };
    else if (path === '/api/auth/sesiones' && method === 'GET') body = { sesiones: { data: [...tokens], current_page: 1, per_page: 25, total: tokens.length, last_page: 1 } };
    else if (path === '/api/auth/sesiones' && method === 'DELETE') {
      const actual = tokens.find((token) => token.actual);
      tokens.splice(0, tokens.length, actual);
      body = { message: 'Se revocaron las otras sesiones.', sesiones_revocadas: 1 };
    } else if (path === '/api/auth/password' && method === 'PUT') {
      if (fallarCambioContrasena) {
        status = 422;
        body = { message: 'Los datos no son válidos.', errors: { contrasena_actual: ['La contraseña actual es incorrecta.'] } };
      } else {
        const actual = tokens.find((token) => token.actual);
        tokens.splice(0, tokens.length, actual);
        body = { message: 'La contraseña se actualizó y las otras sesiones fueron revocadas.', sesiones_revocadas: 1 };
      }
    } else if (path.startsWith('/api/auth/sesiones/') && method === 'DELETE') {
      const id = Number(path.split('/').at(-1));
      const index = tokens.findIndex((token) => token.id === id && !token.actual);
      if (index >= 0) tokens.splice(index, 1);
      else status = 404;
      body = { message: 'Sesión revocada correctamente.' };
    }

    await route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  });

  await page.goto('/');
  await page.getByLabel('Correo electrónico').fill(usuario.email);
  await page.getByLabel('Contraseña').fill('clave-de-prueba');
  await page.getByRole('button', { name: /Iniciar sesión/ }).click();
  await page.getByRole('button', { name: conEmpresa ? 'Sesiones' : 'Sesiones API' }).waitFor();

  return { solicitudes };
}

test('usuario revisa y revoca una sesión desde la pantalla de seguridad', async ({ page }) => {
  const { solicitudes } = await iniciarApp(page);

  await page.getByRole('button', { name: 'Sesiones' }).click();
  await page.locator('.table-loading').waitFor({ state: 'detached' });
  await expect(page.getByRole('heading', { name: 'Sesiones API' })).toBeVisible();
  await expect(page.getByText('Este navegador')).toBeVisible();
  await expect(page.getByText('Portátil anterior')).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles de sesiones API').toEqual([]);
  expect(await escanearContrasteVisible(page), 'Contraste de sesiones API').toEqual([]);

  const accionRevocar = page.getByRole('button', { name: 'Revocar' });
  await accionRevocar.click();
  const dialogoRevocacion = page.getByRole('dialog', { name: 'Revocar sesión' });
  await expect(dialogoRevocacion).toBeVisible();
  await expect(dialogoRevocacion.getByRole('button', { name: 'Cerrar' })).toBeFocused();
  await expect(page.locator('.app-shell > .sidebar')).toHaveAttribute('inert', '');
  expect(await escanearNombresAccesibles(page), 'Confirmación para revocar una sesión').toEqual([]);
  expect(await escanearContrasteVisible(page), 'Contraste de confirmación de revocación').toEqual([]);
  await page.keyboard.press('Shift+Tab');
  await expect(dialogoRevocacion.getByRole('button', { name: 'Confirmar revocación' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialogoRevocacion).toHaveCount(0);
  await expect(page.locator('.app-shell > .sidebar')).not.toHaveAttribute('inert');
  await expect(accionRevocar).toBeFocused();
  await accionRevocar.click();
  await expect(dialogoRevocacion).toBeVisible();
  await page.getByRole('button', { name: 'Confirmar revocación' }).click();

  await expect(page.getByText('Sesión revocada correctamente.')).toBeVisible();
  await expect(page.getByText('Portátil anterior')).toHaveCount(0);
  expect(solicitudes).toContainEqual({ path: '/api/auth/sesiones/13', method: 'DELETE' });
  expect(solicitudes.some((solicitud) => solicitud.path === '/api/auth/sesiones/12')).toBe(false);
});

test('cerrar otras sesiones conserva la sesión actual', async ({ page }) => {
  const { solicitudes } = await iniciarApp(page);

  await page.getByRole('button', { name: 'Sesiones' }).click();
  await page.locator('.table-loading').waitFor({ state: 'detached' });
  const accionCerrarOtras = page.getByRole('button', { name: 'Cerrar otras sesiones' });
  await accionCerrarOtras.click();
  const dialogoCierre = page.getByRole('dialog', { name: 'Cerrar otras sesiones' });
  await expect(dialogoCierre).toBeVisible();
  await expect(dialogoCierre.getByRole('button', { name: 'Cerrar' })).toBeFocused();
  await expect(page.locator('.app-shell > .sidebar')).toHaveAttribute('inert', '');
  expect(await escanearNombresAccesibles(page), 'Confirmación para cerrar otras sesiones').toEqual([]);
  expect(await escanearContrasteVisible(page), 'Contraste de confirmación de cierre').toEqual([]);
  await page.keyboard.press('Shift+Tab');
  await expect(dialogoCierre.getByRole('button', { name: 'Confirmar cierre' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialogoCierre).toHaveCount(0);
  await expect(page.locator('.app-shell > .sidebar')).not.toHaveAttribute('inert');
  await expect(accionCerrarOtras).toBeFocused();
  await accionCerrarOtras.click();
  await expect(dialogoCierre).toBeVisible();
  await page.getByRole('button', { name: 'Confirmar cierre' }).click();

  await expect(page.getByText('Se revocaron las otras sesiones.')).toBeVisible();
  await expect(page.getByText('Este navegador')).toBeVisible();
  await expect(page.getByText('Portátil anterior')).toHaveCount(0);
  expect(solicitudes).toContainEqual({ path: '/api/auth/sesiones', method: 'DELETE' });
  expect(solicitudes.some((solicitud) => solicitud.path === '/api/auth/logout')).toBe(false);
});

test('una cuenta sin empresa activa puede revisar sus sesiones', async ({ page }) => {
  await iniciarApp(page, { conEmpresa: false });

  await page.getByRole('button', { name: 'Sesiones API' }).click();
  await expect(page.getByRole('heading', { name: 'Sesiones API' })).toBeVisible();
  await expect(page.getByText('Este navegador')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Volver al inicio' })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Sesiones de una cuenta sin empresa').toEqual([]);
  expect(await escanearContrasteVisible(page), 'Contraste de sesiones sin empresa').toEqual([]);
});

test('cambiar la contraseña conserva esta sesión y cierra las demás', async ({ page }) => {
  const { solicitudes } = await iniciarApp(page);

  await page.getByRole('button', { name: 'Sesiones' }).click();
  await page.locator('.table-loading').waitFor({ state: 'detached' });
  expect(await escanearNombresAccesibles(page), 'Formulario de cambio de contraseña').toEqual([]);
  expect(await escanearContrasteVisible(page), 'Contraste del formulario de contraseña').toEqual([]);
  await page.getByLabel('Contraseña actual').fill('ClaveOriginal123');
  await page.getByLabel('Nueva contraseña', { exact: true }).fill('OtraClaveSegura2026!');
  await page.getByLabel('Confirma la nueva contraseña').fill('OtraClaveSegura2026!');
  await page.getByRole('button', { name: 'Actualizar contraseña' }).click();

  await expect(page.getByText('La contraseña se actualizó y las otras sesiones fueron revocadas.')).toBeVisible();
  await expect(page.getByText('Este navegador')).toBeVisible();
  await expect(page.getByText('Portátil anterior')).toHaveCount(0);
  expect(solicitudes).toContainEqual({ path: '/api/auth/password', method: 'PUT' });
});

test('asocia el error de contraseña actual al campo y lo retira al corregirlo', async ({ page }) => {
  await iniciarApp(page, { fallarCambioContrasena: true });

  await page.getByRole('button', { name: 'Sesiones' }).click();
  await page.locator('.table-loading').waitFor({ state: 'detached' });
  await page.getByLabel('Contraseña actual').fill('ClaveIncorrecta');
  await page.getByLabel('Nueva contraseña', { exact: true }).fill('OtraClaveSegura2026!');
  await page.getByLabel('Confirma la nueva contraseña').fill('OtraClaveSegura2026!');
  await page.getByRole('button', { name: 'Actualizar contraseña' }).click();

  await expect(page.locator('#contrasena-actual')).toHaveAttribute('aria-invalid', 'true');
  await expect(page.locator('#error-contrasena-actual')).toHaveText('La contraseña actual es incorrecta.');
  expect(await escanearNombresAccesibles(page), 'Cambio de contraseña con errores de validación').toEqual([]);
  expect(await escanearContrasteVisible(page), 'Contraste de error de contraseña').toEqual([]);
  await page.getByLabel('Contraseña actual').fill('ClaveOriginal123');
  await expect(page.locator('#contrasena-actual')).not.toHaveAttribute('aria-invalid');
  await expect(page.locator('#error-contrasena-actual')).toHaveCount(0);
});
