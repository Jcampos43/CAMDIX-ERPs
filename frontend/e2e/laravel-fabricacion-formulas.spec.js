import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('formulas reales: React publica versiones y MariaDB conserva el historial', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel y un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreEmpresa = `Empresa fabricacion E2E ${suffix}`;
  const correo = `fabricacion-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const digitos = String(Date.now()).slice(-9);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi[oó]n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador fabricacion ${suffix}`);
  await page.getByLabel(/Correo electr[oó]nico/).fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel(/Raz[oó]n social/).fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel(/N[uú]mero de documento/).fill(`20${digitos}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data, status = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data });
    expect(response.status(), path).toBe(status);
    return response.json();
  };
  const getJson = async (path, status = 200) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(status);
    return response.json();
  };

  const base = suffix.replace(/\D/g, '').slice(-12);
  const unidad = await post('/unidades-medida', {
    codigo: `FU${base}`,
    descripcion: `Unidad fabricacion ${suffix}`,
    simbolo: 'und',
  });
  const productoFinal = await post('/productos', {
    codigo: `FF${base}`,
    nombre: `Producto final ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
  });
  const materiaPrima = await post('/productos', {
    codigo: `FM${base}`,
    nombre: `Materia prima ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });

  await page.evaluate(() => { window.location.hash = '#/almacenes/formulas-de-produccion'; });
  await expect(page.getByRole('heading', { name: 'Fórmulas de producción' })).toBeVisible({ timeout: 20_000 });
  await page.getByRole('button', { name: 'Crear fórmula' }).click();
  const dialog = page.getByRole('dialog', { name: 'Crear fórmula' });
  await dialog.getByLabel(/C[oó]digo/).fill(`F-${base}`);
  await dialog.locator('input[maxlength="150"]').fill(`Formula E2E ${suffix}`);
  await dialog.getByLabel('Buscar producto resultado').fill(productoFinal.producto.codigo);
  await dialog.getByLabel('Producto resultado', { exact: true }).selectOption(String(productoFinal.producto.id));
  await dialog.getByLabel('Unidad del rendimiento', { exact: true }).selectOption(String(unidad.unidad_medida.id));
  await dialog.getByLabel('Buscar producto componente 1').fill(materiaPrima.producto.codigo);
  await dialog.getByLabel('Producto componente 1', { exact: true }).selectOption(String(materiaPrima.producto.id));
  await dialog.locator('.formula-component-row input[maxlength="23"]').fill('2.500000');
  await dialog.locator('.formula-component-row input[maxlength="8"]').fill('1.2500');
  await dialog.getByRole('button', { name: 'Guardar como borrador' }).click();

  await expect(page.getByRole('row').filter({ hasText: `F-${base}` })).toBeVisible({ timeout: 20_000 });
  const lista = await getJson(`/fabricacion/formulas?buscar=F-${base}`);
  expect(lista.formulas.data).toHaveLength(1);
  expect(lista.formulas.data[0].version_actual).toBeNull();
  const formulaId = lista.formulas.data[0].id;
  let detalle = await getJson(`/fabricacion/formulas/${formulaId}`);
  expect(detalle.versiones).toHaveLength(1);
  expect(detalle.versiones[0]).toMatchObject({
    numero_version: 1,
    estado: 'borrador',
    rendimiento: '1.000000',
    componentes: [{ cantidad: '2.500000', merma_porcentaje: '1.2500' }],
  });

  await page.getByRole('row').filter({ hasText: `F-${base}` }).getByRole('button', { name: 'Ver versiones' }).click();
  await page.getByRole('button', { name: 'Publicar', exact: true }).click();
  await expect(page.getByText('Publicada', { exact: true })).toBeVisible();
  detalle = await getJson(`/fabricacion/formulas/${formulaId}`);
  const versionPublicada = detalle.versiones.find((version) => version.numero_version === 1);
  expect(versionPublicada.estado).toBe('publicada');
  expect(versionPublicada.publicada_por).toBeTruthy();

  await page.getByRole('button', { name: 'Crear nueva versión' }).click();
  await page.getByLabel('Unidad del rendimiento', { exact: true }).selectOption(String(unidad.unidad_medida.id));
  await page.getByLabel('Buscar producto componente 1').fill(materiaPrima.producto.codigo);
  await page.getByLabel('Producto componente 1', { exact: true }).selectOption(String(materiaPrima.producto.id));
  await page.locator('.formula-component-row input[maxlength="23"]').fill('3.000000');
  await page.getByRole('button', { name: 'Crear versión borrador' }).click();

  detalle = await getJson(`/fabricacion/formulas/${formulaId}`);
  expect(detalle.versiones).toHaveLength(2);
  expect(detalle.versiones.map((version) => [version.numero_version, version.estado])).toEqual([
    [2, 'borrador'],
    [1, 'publicada'],
  ]);
  expect(detalle.versiones[1].componentes[0].cantidad).toBe('2.500000');
});
