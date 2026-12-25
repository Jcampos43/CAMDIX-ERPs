import { expect, test } from '@playwright/test';
import { spawn } from 'node:child_process';
import { access, mkdtemp, rm, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';
const apiBaseAlterna = process.env.CAMDIX_E2E_API_URL_ALT || 'http://127.0.0.1:8020/api';
const phpExecutable = process.env.CAMDIX_E2E_PHP || 'D:\\tools\\php83\\php.exe';

async function esperarArchivo(ruta, proceso, timeoutMs = 25_000) {
  const limite = Date.now() + timeoutMs;
  while (Date.now() < limite) {
    try {
      await access(ruta);
      return;
    } catch {
      if (proceso.exitCode !== null) throw new Error('El coordinador de bloqueo terminó antes de confirmar el estado.');
      await new Promise((resolve) => setTimeout(resolve, 25));
    }
  }
  throw new Error('Se agotó el tiempo de espera del coordinador de bloqueo InnoDB.');
}

async function cancelarConContencionInnoDb({ request, headers, ordenId, empresaId, suffix }) {
  const tempRoot = await mkdtemp(path.join(os.tmpdir(), 'camdix-cancelacion-'));
  const resolvedTemp = path.resolve(os.tmpdir());
  const resolvedDirectory = path.resolve(tempRoot);
  if (path.dirname(resolvedDirectory).toLowerCase() !== resolvedTemp.toLowerCase()
    || !path.basename(resolvedDirectory).startsWith('camdix-cancelacion-')) {
    throw new Error('No se pudo validar el directorio temporal de coordinación.');
  }
  const backendRoot = path.resolve(process.cwd(), '..', 'backend');
  let coordinatorOutput = '';
  let coordinatorError = '';
  const coordinador = spawn(phpExecutable, [
    path.join(backendRoot, 'tests', 'Support', 'mariadb_bloquear_empresa_cancelacion.php'),
    String(empresaId),
    tempRoot,
  ], { cwd: backendRoot, stdio: ['ignore', 'pipe', 'pipe'] });
  coordinador.stdout.on('data', (chunk) => { coordinatorOutput += chunk.toString(); });
  coordinador.stderr.on('data', (chunk) => { coordinatorError += chunk.toString(); });
  const apiA = `${apiBase}/fabricacion/ordenes/${ordenId}/cancelar`;
  const apiB = `${apiBaseAlterna}/fabricacion/ordenes/${ordenId}/cancelar`;
  let respuestas;
  let solicitudes;

  try {
    try {
      await esperarArchivo(path.join(tempRoot, 'locked'), coordinador);
    } catch (error) {
      throw new Error(`${error.message} ${coordinatorOutput}${coordinatorError}`);
    }
    solicitudes = Promise.all([
      request.post(apiA, { headers, data: { motivo: `Cancelación concurrente A ${suffix}` }, timeout: 30_000 }),
      request.post(apiB, { headers, data: { motivo: `Cancelación concurrente B ${suffix}` }, timeout: 30_000 }),
    ]);

    let contencion;
    try {
      contencion = await Promise.race([
        esperarArchivo(path.join(tempRoot, 'contended'), coordinador, 25_000).then(() => ({ contended: true })),
        solicitudes.then((respuestasTempranas) => ({ contended: false, respuestas: respuestasTempranas })),
      ]);
    } catch (error) {
      throw new Error(`${error.message} ${coordinatorOutput}${coordinatorError}`);
    }
    if (!contencion.contended) {
      const estados = contencion.respuestas.map((respuesta) => respuesta.status());
      throw new Error(`Las solicitudes de cancelación no esperaron el bloqueo InnoDB (HTTP ${estados.join(', ')}).`);
    }
    await writeFile(path.join(tempRoot, 'release'), '1');
    respuestas = await solicitudes;
  } finally {
    await writeFile(path.join(tempRoot, 'release'), '1').catch(() => {});
    if (solicitudes) await solicitudes.catch(() => {});
    if (coordinador.exitCode === null) coordinador.kill();
    await new Promise((resolve) => {
      if (coordinador.exitCode !== null) return resolve();
      coordinador.once('exit', resolve);
    });
    await rm(resolvedDirectory, { recursive: true, force: true });
  }

  if (coordinador.exitCode !== 0) {
    throw new Error(`El coordinador InnoDB terminó con código ${coordinador.exitCode}. ${coordinatorOutput}${coordinatorError}`);
  }

  for (const respuesta of respuestas) expect(respuesta.status()).toBe(200);
  const resultados = await Promise.all(respuestas.map((respuesta) => respuesta.json()));
  expect(resultados[0].orden.cancelacion).toEqual(resultados[1].orden.cancelacion);
  expect(resultados[0].orden.cancelacion.motivo).toMatch(/^Cancelación concurrente [AB] /);

  return resultados[0].orden.cancelacion;
}

test('integración real serializa cancelaciones concurrentes y la UI conserva la auditoría sin mover inventario', async ({ page, request }) => {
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
  const codigoOrdenInterfaz = `OPUI${suffix}`;
  const ordenInterfaz = await postJson('/fabricacion/ordenes', {
    codigo: codigoOrdenInterfaz,
    formula_produccion_id: formulaCreada.formula.id,
    version_id: versionId,
    cantidad_objetivo: '1.000000',
  });
  const empresaActiva = await getJson('/empresa-activa');
  const movimientosAntes = (await getJson('/inventario/existencias?por_pagina=100')).existencias.total;
  const cancelacionConcurrente = await cancelarConContencionInnoDb({
    request,
    headers,
    ordenId: ordenCreada.orden.id,
    empresaId: empresaActiva.empresa.id,
    suffix,
  });

  await navegarA(page, 'Órdenes de producción');
  const filaConcurrente = page.getByRole('row').filter({ hasText: codigoOrden });
  await expect(filaConcurrente).toBeVisible();
  await expect(filaConcurrente.getByText('cancelada')).toBeVisible();
  await filaConcurrente.getByRole('button', { name: 'Ver planificación' }).click();
  await expect(page.getByRole('heading', { name: codigoOrden })).toBeVisible();
  await expect(page.getByText(`Motivo de cancelación: ${cancelacionConcurrente.motivo}`)).toBeVisible();

  await page.getByRole('row').filter({ hasText: codigoOrdenInterfaz }).getByRole('button', { name: 'Ver planificación' }).click();
  await expect(page.getByRole('heading', { name: codigoOrdenInterfaz })).toBeVisible();
  await page.getByRole('button', { name: 'Cancelar orden' }).click();
  const dialogo = page.getByRole('dialog', { name: `Cancelar ${codigoOrdenInterfaz}` });
  const motivo = 'La planificación se reemplazó antes de iniciar la producción.';
  await dialogo.getByLabel('Motivo de cancelación').fill(motivo);
  await dialogo.getByRole('button', { name: 'Confirmar cancelación' }).click();

  await expect(page.getByRole('row').filter({ hasText: codigoOrdenInterfaz }).getByText('cancelada')).toBeVisible();
  await expect(page.getByText(`Motivo de cancelación: ${motivo}`)).toBeVisible();
  const ordenConsultada = await getJson(`/fabricacion/ordenes/${ordenCreada.orden.id}`);
  expect(ordenConsultada.orden.estado).toBe('cancelada');
  expect(ordenConsultada.orden.cancelacion.motivo).toBe(cancelacionConcurrente.motivo);
  expect(ordenConsultada.orden.cancelacion.usuario_id).toBeTruthy();
  const ordenInterfazConsultada = await getJson(`/fabricacion/ordenes/${ordenInterfaz.orden.id}`);
  expect(ordenInterfazConsultada.orden.estado).toBe('cancelada');
  expect(ordenInterfazConsultada.orden.cancelacion.motivo).toBe(motivo);
  expect((await getJson('/inventario/existencias?por_pagina=100')).existencias.total).toBe(movimientosAntes);
});
