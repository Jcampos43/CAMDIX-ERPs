import { expect, test } from '@playwright/test';

async function montarComponente(page, archivo, props) {
  await page.goto('/');
  await page.evaluate(async ({ archivoComponente, propiedades }) => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const modulo = await import(archivoComponente);
    document.getElementById('root')?.remove();
    const contenedor = document.createElement('div');
    contenedor.id = 'prueba-modulo-root';
    document.body.append(contenedor);
    window.pruebaModuloRoot = dom.default.createRoot(contenedor);
    window.pruebaModuloRoot.render(react.default.createElement(modulo.default, propiedades));
  }, { archivoComponente: `/src/${archivo}`, propiedades: props });
}

test('solicitudes de compra registra una necesidad desde el panel sin enviar empresa_id', async ({ page }) => {
  let payloadCreacion = null;
  let lista = [];
  await page.route('**/api/productos?*', (route) => route.fulfill({
    status: 200, contentType: 'application/json',
    body: JSON.stringify({ productos: [{ id: 14, codigo: 'P-14', nombre: 'Producto ficticio', unidad_medida_id: 3 }] }),
  }));
  await page.route('**/api/terceros?*', (route) => route.fulfill({
    status: 200, contentType: 'application/json', body: JSON.stringify({ terceros: [] }),
  }));
  await page.route('**/api/solicitudes-compra**', async (route) => {
    if (route.request().method() === 'POST') {
      payloadCreacion = route.request().postDataJSON();
      lista = [{ id: 71, estado: 'borrador', motivo: payloadCreacion.motivo, detalles: [{ id: 91, producto_id: 14 }] }];
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Solicitud creada.' }) });
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ solicitudes: { data: lista, current_page: 1, last_page: 1, total: lista.length } }) });
  });

  await montarComponente(page, 'SolicitudesCompraPanel.jsx', {
    token: 'pat-ficticio-solicitudes',
    permissions: ['compras.ver', 'compras.crear', 'compras.editar', 'compras.aprobar'],
  });

  await expect(page.getByRole('heading', { name: 'Solicitudes de compra' })).toBeVisible();
  await page.getByRole('button', { name: 'Nueva solicitud' }).click();
  const dialog = page.getByRole('dialog', { name: 'Nueva solicitud de compra' });
  await dialog.getByLabel('Motivo').fill('Reposición ficticia para pruebas');
  await dialog.getByLabel('Producto línea 1').selectOption('14');
  await dialog.getByLabel('Cantidad línea 1').fill('2.123456');
  await dialog.getByRole('button', { name: 'Guardar borrador' }).click();
  await expect(page.getByText('Reposición ficticia para pruebas')).toBeVisible();
  expect(payloadCreacion).toMatchObject({
    motivo: 'Reposición ficticia para pruebas',
    detalles: [{ producto_id: 14, unidad_medida_id: 3, cantidad_requerida: '2.123456' }],
  });
  expect(payloadCreacion).not.toHaveProperty('empresa_id');
});

test('invitación acepta la cuenta y presenta solo datos del enlace de un uso', async ({ page }) => {
  const token = 'a'.repeat(64);
  let aceptacion = null;
  await page.route('**/api/invitaciones-empresa/consultar?token=*', (route) => route.fulfill({
    status: 200, contentType: 'application/json',
    body: JSON.stringify({ invitacion: { empresa: { nombre: 'Empresa ficticia' }, rol: { nombre: 'vendedor' }, correo: 'persona@camdix.test', expira_en: '2027-01-10T00:00:00.000Z' } }),
  }));
  await page.route('**/api/invitaciones-empresa/aceptar', async (route) => {
    aceptacion = route.request().postDataJSON();
    await route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Cuenta creada y membresía aceptada.' }) });
  });

  await page.goto(`/?invitacion=empresa&token=${token}`);
  await expect(page.getByRole('heading', { name: 'Aceptar invitación' })).toBeVisible();
  await expect(page.getByText('Empresa ficticia')).toBeVisible();
  await page.getByLabel('Nombre completo').fill('Persona ficticia');
  await page.getByLabel('Contraseña', { exact: true }).fill('Clave-Ficticia-2026-segura');
  await page.getByLabel('Confirmar contraseña').fill('Clave-Ficticia-2026-segura');
  await page.getByRole('button', { name: 'Aceptar invitación' }).click();
  await expect(page.getByText(/Cuenta creada y membresía aceptada/)).toBeVisible();
  expect(aceptacion).toMatchObject({ token, nombre: 'Persona ficticia' });
  expect(aceptacion).not.toHaveProperty('empresa_id');
});
