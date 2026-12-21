import { expect, test } from '@playwright/test';

const usuario = { id: 941, name: 'Operador de fabricación', email: 'fabricacion@example.test' };
const empresa = { id: 92, razon_social: 'Fabricación de prueba S.A.C.', nombre_comercial: 'Fábrica demo', numero_documento: '20999999991', codigo_moneda: 'PEN' };
const productos = [
  { id: 1201, codigo: 'PROD-FIN', nombre: 'Producto terminado demo', tipo: 'producto', controla_existencias: true },
  { id: 1202, codigo: 'MAT-BASE', nombre: 'Material base demo', tipo: 'producto', controla_existencias: true },
];
const unidad = { id: 11, codigo: 'NIU', descripcion: 'Unidad', simbolo: 'und', activo: true };

function crearFormula(id, body, numeroVersion) {
  const version = {
    id: 2000 + numeroVersion,
    numero_version: numeroVersion,
    estado: 'borrador',
    rendimiento: body.version.rendimiento,
    unidad_medida: unidad,
    componentes: body.version.componentes.map((item, indice) => ({
      id: 3000 + (numeroVersion * 10) + indice,
      cantidad: item.cantidad,
      merma_porcentaje: item.merma_porcentaje || '0',
      producto: { ...productos.find((producto) => producto.id === item.producto_id), unidad_medida: unidad },
    })),
  };
  return {
    id,
    codigo: body.codigo,
    nombre: body.nombre,
    descripcion: body.descripcion,
    activo: true,
    producto: productos.find((producto) => producto.id === Number(body.producto_id)),
    version_actual: version,
    version,
  };
}

test('fórmulas versionadas: UI crea, publica y presenta historial sin alterar versiones', async ({ page }) => {
  const permisos = ['fabricacion.formulas.ver', 'fabricacion.formulas.gestionar'];
  const state = { formulas: [], versiones: [], empresaSeleccionada: false, creado: null, cambios: [], consultasProducto: [] };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.setViewportSize({ width: 375, height: 812 });
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const metodo = request.method();

    if (path === '/api/auth/login' && metodo === 'POST') return responder(route, 200, { token: 'pat-formulas-e2e' });
    if (path === '/api/auth/me') return responder(route, 200, { user: usuario });
    if (path === '/api/empresas') return responder(route, 200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && metodo === 'GET') {
      return state.empresaSeleccionada ? responder(route, 200, { empresa }) : responder(route, 409, { message: 'Selecciona una empresa.' });
    }
    if (path === '/api/empresa-activa' && metodo === 'PUT') {
      state.empresaSeleccionada = true;
      return responder(route, 200, { empresa });
    }
    if (path === '/api/suscripcion') return responder(route, 200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false, modulos_habilitados: ['inventario'] } });
    if (path === '/api/permisos/efectivos') return responder(route, 200, { empresa_id: empresa.id, permisos });
    if (path === '/api/productos') {
      state.consultasProducto.push(Object.fromEntries(url.searchParams.entries()));
      return responder(route, 200, { productos: { data: productos, current_page: 1, last_page: 1, per_page: 25, total: productos.length } });
    }
    if (path === '/api/unidades-medida') return responder(route, 200, { unidades_medida: { data: [unidad], current_page: 1, last_page: 1, per_page: 25, total: 1 } });

    if (path === '/api/fabricacion/formulas' && metodo === 'GET') {
      return responder(route, 200, { formulas: { data: state.formulas, current_page: 1, last_page: 1, per_page: 20, total: state.formulas.length } });
    }
    if (path === '/api/fabricacion/formulas' && metodo === 'POST') {
      const body = request.postDataJSON();
      state.creado = body;
      const formula = crearFormula(701, body, 1);
      state.formulas = [formula];
      state.versiones = [formula.version];
      return responder(route, 201, { message: 'Fórmula creada como borrador.', formula });
    }
    if (path === '/api/fabricacion/formulas/701' && metodo === 'GET') {
      const formula = state.formulas[0];
      return responder(route, 200, { formula, versiones: state.versiones });
    }
    if (path === '/api/fabricacion/formulas/701/versiones/2001/publicar' && metodo === 'POST') {
      state.versiones[0].estado = 'publicada';
      state.formulas[0].version_actual = state.versiones[0];
      state.cambios.push({ tipo: 'publicar', id: 2001 });
      return responder(route, 200, { message: 'Versión publicada.', version: state.versiones[0] });
    }
    if (path === '/api/fabricacion/formulas/701/versiones' && metodo === 'POST') {
      const body = request.postDataJSON();
      const formula = crearFormula(701, { ...state.creado, version: body.version }, 2);
      state.versiones.unshift(formula.version);
      state.cambios.push({ tipo: 'version', body });
      return responder(route, 201, { message: 'Nueva versión creada como borrador.', version: formula.version });
    }
    return responder(route, 200, {});
  });

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await page.getByLabel('Correo electrónico').fill(usuario.email);
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();
  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  await page.getByRole('button', { name: /Fábrica demo/ }).click();
  await expect(page.getByRole('heading', { name: /Hola/ })).toBeVisible();
  await page.getByRole('button', { name: 'Fórmulas de producción' }).click();
  await expect(page.getByRole('heading', { name: 'Fórmulas de producción' })).toBeVisible();
  await page.getByRole('button', { name: 'Crear fórmula' }).click();
  const dialog = page.getByRole('dialog', { name: 'Crear fórmula' });
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('form')).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

  for (const [width, height, expectedColumns] of [[1366, 768, 3], [1920, 1080, 4], [2560, 1440, 4]]) {
    await page.setViewportSize({ width, height });
    const layout = await dialog.evaluate((element) => ({
      width: element.getBoundingClientRect().width,
      viewportWidth: window.innerWidth,
      columns: getComputedStyle(element.querySelector('.formula-form-grid')).gridTemplateColumns.split(' ').length,
      header: getComputedStyle(element.querySelector(':scope > header')).position,
      actions: getComputedStyle(element.querySelector('.formula-dialog-actions')).position,
    }));
    expect(layout.width / layout.viewportWidth).toBeGreaterThanOrEqual(0.8);
    expect(layout.width / layout.viewportWidth).toBeLessThanOrEqual(0.95);
    expect(layout.columns).toBe(expectedColumns);
    expect(layout.header).toBe('sticky');
    expect(layout.actions).toBe('sticky');
  }
  await dialog.getByRole('button', { name: 'Maximizar diálogo' }).click();
  const formulaMaximized = await dialog.evaluate((element) => element.getBoundingClientRect().width / window.innerWidth);
  expect(formulaMaximized).toBeGreaterThan(0.97);
  await dialog.getByRole('button', { name: 'Restaurar tamaño del diálogo' }).click();
  await page.setViewportSize({ width: 375, height: 812 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

  const codigoFormula = 'F'.repeat(50);
  await page.locator('.formula-dialog input[maxlength="50"]').fill(codigoFormula);
  await page.locator('.formula-dialog input[maxlength="150"]').fill('Mezcla de prueba');
  await page.getByLabel('Buscar producto resultado').fill('PROD-FIN');
  await page.getByLabel('Producto resultado', { exact: true }).selectOption('1201');
  await page.getByLabel('Unidad del rendimiento', { exact: true }).selectOption('11');
  await page.getByLabel('Buscar producto componente 1').fill('MAT-BASE');
  await page.getByLabel('Producto componente 1', { exact: true }).selectOption('1202');
  await page.locator('.formula-component-row input[maxlength="23"]').fill('2.500000');
  await page.locator('.formula-component-row input[maxlength="8"]').fill('1.5');
  await page.getByRole('button', { name: 'Guardar como borrador' }).click();
  await expect(page.getByText('Mezcla de prueba', { exact: true }).first()).toBeVisible();
  expect(state.creado).toMatchObject({
    codigo: codigoFormula,
    producto_id: 1201,
    version: { unidad_medida_id: 11, componentes: [{ producto_id: 1202, cantidad: '2.500000', merma_porcentaje: '1.5' }] },
  });
  expect(state.creado).not.toHaveProperty('empresa_id');
  expect(state.consultasProducto.length).toBeGreaterThanOrEqual(2);
  for (const consulta of state.consultasProducto) {
    expect(consulta).toMatchObject({ tipo: 'producto', controla_existencias: '1', activo: '1' });
  }
  await page.getByRole('row').filter({ hasText: codigoFormula }).getByRole('button', { name: 'Ver versiones' }).click();
  await expect(page.getByText('Versión 1')).toBeVisible();

  await page.getByRole('button', { name: 'Publicar', exact: true }).click();
  await expect(page.getByText('Publicada', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Crear nueva versión' }).click();
  await page.getByLabel('Unidad del rendimiento', { exact: true }).selectOption('11');
  await page.getByLabel('Buscar producto componente 1').fill('MAT-BASE');
  await page.getByLabel('Producto componente 1', { exact: true }).selectOption('1202');
  await page.locator('.formula-component-row input[maxlength="23"]').fill('3.000000');
  await page.getByRole('button', { name: 'Crear versión borrador' }).click();
  await expect(page.getByText('Versión 2')).toBeVisible();
  await expect(page.getByText('Versión 1')).toBeVisible();
  await expect(page.getByText('Publicada', { exact: true })).toBeVisible();
  await expect(page.getByText('Borrador', { exact: true })).toBeVisible();
  expect(state.cambios.map((cambio) => cambio.tipo)).toEqual(['publicar', 'version']);
});
