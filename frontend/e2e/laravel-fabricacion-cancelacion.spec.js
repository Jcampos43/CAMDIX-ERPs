import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';

test('integración real cancela una orden planificada con auditoría y sin mover inventario', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(120_000);

  const suffix = `${Date.now()}${Math.floor(Math.random() * 100_000)}`.slice(-12);
  const nombreUsuario = 'Operador E2E';
  const correo = `e2e-fabricacion-${suffix}@camdix.test`;
  const contrasena = `Camdix-Fabricacion-${suffix}-Segura`;
  const nombreEmpresa = `Fábrica E2E ${suffix}`;
  const numeroDocumento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(nombreUsuario);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel('Número de documento').fill(numeroDocumento);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.getByRole('heading', { name: `Hola, ${nombreUsuario.split(' ')[0]}` })).toBeVisible({ timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const postJson = async (path, body, expectedStatus = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data: body });
    expect(response.status(), path).toBe(expectedStatus);
    return response.json();
  };
  const getJson = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(200);
    return response.json();
  };

  const unidad = await postJson('/unidades-medida', {
    codigo: `UE2E${suffix}`,
    descripcion: 'Unidad de fabricación E2E',
    simbolo: 'und',
  });
  const productoSalida = await postJson('/productos', {
    codigo: `FIN${suffix}`,
    nombre: `Producto terminado ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const productoComponente = await postJson('/productos', {
    codigo: `MAT${suffix}`,
    nombre: `Material ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const formulaCreada = await postJson('/fabricacion/formulas', {
    codigo: `FORM${suffix}`,
    nombre: `Fórmula E2E ${suffix}`,
    producto_id: productoSalida.producto.id,
    version: {
      rendimiento: '1.000000',
      unidad_medida_id: unidad.unidad_medida.id,
      componentes: [{ producto_id: productoComponente.producto.id, cantidad: '1.000000' }],
    },
  });
  const detalleFormula = await getJson(`/fabricacion/formulas/${formulaCreada.formula.id}`);
  const versionId = detalleFormula.versiones[0].id;
  await postJson(`/fabricacion/formulas/${formulaCreada.formula.id}/versiones/${versionId}/publicar`, {}, 200);

  const codigoOrden = `OP${suffix}`;
  const ordenCreada = await postJson('/fabricacion/ordenes', {
    codigo: codigoOrden,
    formula_produccion_id: formulaCreada.formula.id,
    version_id: versionId,
    cantidad_objetivo: '2.000000',
  });
  const movimientosAntes = (await getJson('/inventario/existencias?por_pagina=100')).existencias.total;

  await navegarA(page, 'Órdenes de producción');
  await expect(page.getByRole('row').filter({ hasText: codigoOrden })).toBeVisible();
  await page.getByRole('row').filter({ hasText: codigoOrden }).getByRole('button', { name: 'Ver planificación' }).click();
  await expect(page.getByRole('heading', { name: codigoOrden })).toBeVisible();
  await page.getByRole('button', { name: 'Cancelar orden' }).click();
  const dialogo = page.getByRole('dialog', { name: `Cancelar ${codigoOrden}` });
  const motivo = 'La planificación se reemplazó antes de iniciar la producción.';
  await dialogo.getByLabel('Motivo de cancelación').fill(motivo);
  await dialogo.getByRole('button', { name: 'Confirmar cancelación' }).click();

  await expect(page.getByRole('row').filter({ hasText: codigoOrden }).getByText('cancelada')).toBeVisible();
  await expect(page.getByText(`Motivo de cancelación: ${motivo}`)).toBeVisible();
  const ordenConsultada = await getJson(`/fabricacion/ordenes/${ordenCreada.orden.id}`);
  expect(ordenConsultada.orden.estado).toBe('cancelada');
  expect(ordenConsultada.orden.cancelacion.motivo).toBe(motivo);
  expect(ordenConsultada.orden.cancelacion.usuario_id).toBeTruthy();
  expect((await getJson('/inventario/existencias?por_pagina=100')).existencias.total).toBe(movimientosAntes);
});
