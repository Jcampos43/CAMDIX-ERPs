import { expect, test } from '@playwright/test';
import { execFileSync, spawn } from 'node:child_process';
import { access, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
import os from 'node:os';
import path from 'node:path';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';
const apiBaseAlterna = process.env.CAMDIX_E2E_API_URL_ALT;
const phpExecutable = process.env.CAMDIX_E2E_PHP || 'D:\\tools\\php83\\php.exe';
const mysqlExecutable = process.env.CAMDIX_E2E_MYSQL || 'C:\\xampp\\mysql\\bin\\mysql.exe';

async function esperarArchivo(ruta, proceso, timeoutMs = 30_000) {
  const limite = Date.now() + timeoutMs;
  while (Date.now() < limite) {
    try {
      await access(ruta);
      return;
    } catch {
      if (proceso.exitCode !== null) throw new Error('El coordinador InnoDB terminó antes de confirmar la contención.');
      await new Promise((resolve) => setTimeout(resolve, 25));
    }
  }
  const diagnostic = await readFile(path.join(path.dirname(ruta), 'timeout'), 'utf8').catch(() => 'sin diagnóstico');
  throw new Error(`Se agotó el tiempo de espera de la contención InnoDB (${diagnostic}).`);
}

async function esperarContencionInnoDb({ transactionId, directorio, coordinador, timeoutMs = 20_000 }) {
  const database = process.env.DB_DATABASE || '';
  if (!/^(camdix_erp_demo_[a-z0-9_]+|camdix_erp_concurrency_test_[a-z0-9_]+|camdix_restoreverify_[a-z0-9_]+)$/i.test(database) || !/^\d+$/.test(transactionId)) {
    throw new Error('El observador requiere el ID de transaccion y el esquema demo local verificados.');
  }

  const deadline = Date.now() + timeoutMs;
  let lastWaiters = 0;
  const query = `SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS WHERE blocking_trx_id = '${transactionId}'`;
  while (Date.now() < deadline) {
    if (await access(path.join(directorio, 'timeout')).then(() => true).catch(() => false)) {
      throw new Error('El coordinador InnoDB agotó su espera de liberación.');
    }
    if (coordinador.exitCode !== null) throw new Error(`El coordinador terminó con código ${coordinador.exitCode}.`);

    const salida = execFileSync(mysqlExecutable, [
      '--connect-timeout=5', '-h', '127.0.0.1', '-P', '3306', '-u', 'root', '-D', database, '-N', '-B', '-e', query,
    ], { encoding: 'utf8', windowsHide: true, timeout: 5_000 }).trim();
    lastWaiters = Number.parseInt(salida, 10) || 0;
    if (lastWaiters >= 2) return lastWaiters;
    await new Promise((resolve) => setTimeout(resolve, 100));
  }

  throw new Error(`MariaDB solo mostró ${lastWaiters} solicitudes esperando el bloqueo de empresa.`);
}

async function ejecutarConContencionInnoDb({ empresaId, crearSolicitudes }) {
  if (!apiBaseAlterna) throw new Error('La E2E concurrente requiere dos servidores API independientes.');

  const tempRoot = path.resolve(os.tmpdir());
  const directorio = await mkdtemp(path.join(tempRoot, 'camdix-fabricacion-reservas-'));
  const directorioResuelto = path.resolve(directorio);
  if (path.dirname(directorioResuelto).toLowerCase() !== tempRoot.toLowerCase()
    || !path.basename(directorioResuelto).startsWith('camdix-fabricacion-reservas-')) {
    throw new Error('No se pudo validar el directorio temporal único de coordinación.');
  }

  const backendRoot = path.resolve(process.cwd(), '..', 'backend');
  const coordinador = spawn(phpExecutable, [
    path.join(backendRoot, 'tests', 'Support', 'mariadb_bloquear_reserva_produccion.php'),
    String(empresaId),
    directorioResuelto,
  ], { cwd: backendRoot, stdio: 'ignore' });
  const solicitudes = [];

  try {
    await esperarArchivo(path.join(directorioResuelto, 'locked'), coordinador);
    const transactionId = (await readFile(path.join(directorioResuelto, 'locked'), 'utf8')).trim();
    solicitudes.push(...crearSolicitudes());

    const waiters = await esperarContencionInnoDb({ transactionId, directorio: directorioResuelto, coordinador });
    await writeFile(path.join(directorioResuelto, 'release'), '1');
    return { respuestas: await Promise.all(solicitudes), waiters };
  } finally {
    await writeFile(path.join(directorioResuelto, 'release'), '1').catch(() => {});
    await Promise.all(solicitudes).catch(() => {});
    if (coordinador.exitCode === null) coordinador.kill();
    await new Promise((resolve) => {
      if (coordinador.exitCode !== null) return resolve();
      coordinador.once('exit', resolve);
    });
    if (path.dirname(directorioResuelto).toLowerCase() === tempRoot.toLowerCase()
      && path.basename(directorioResuelto).startsWith('camdix-fabricacion-reservas-')) {
      await rm(directorioResuelto, { recursive: true, force: true });
    }
  }
}

async function reservarConContencionInnoDb({ request, headers, empresaId, ordenes, almacenId }) {
  const payload = (orden) => ({
    componente_id: orden.componentes[0].id,
    almacen_id: almacenId,
    cantidad: '8.000000',
    clave_idempotencia: randomUUID(),
  });

  return ejecutarConContencionInnoDb({
    empresaId,
    crearSolicitudes: () => [
      request.post(`${apiBase}/fabricacion/ordenes/${ordenes[0].id}/reservas`, { headers, data: payload(ordenes[0]), timeout: 40_000 }),
      request.post(`${apiBaseAlterna}/fabricacion/ordenes/${ordenes[1].id}/reservas`, { headers, data: payload(ordenes[1]), timeout: 40_000 }),
    ],
  });
}

async function consumirConContencionInnoDb({ request, headers, empresaId, ordenId, reservaId }) {
  const payload = () => ({ cantidad: '2.000000', clave_idempotencia: randomUUID() });

  return ejecutarConContencionInnoDb({
    empresaId,
    crearSolicitudes: () => [
      request.post(`${apiBase}/fabricacion/ordenes/${ordenId}/reservas/${reservaId}/consumir`, { headers, data: payload(), timeout: 40_000 }),
      request.post(`${apiBaseAlterna}/fabricacion/ordenes/${ordenId}/reservas/${reservaId}/consumir`, { headers, data: payload(), timeout: 40_000 }),
    ],
  });
}

async function mermarConContencionInnoDb({ request, headers, empresaId, ordenId, reservaId }) {
  const payload = () => ({
    cantidad: '0.750000',
    motivo: 'Merma autorizada de prueba concurrente',
    clave_idempotencia: randomUUID(),
  });

  return ejecutarConContencionInnoDb({
    empresaId,
    crearSolicitudes: () => [
      request.post(`${apiBase}/fabricacion/ordenes/${ordenId}/reservas/${reservaId}/mermas`, { headers, data: payload(), timeout: 40_000 }),
      request.post(`${apiBaseAlterna}/fabricacion/ordenes/${ordenId}/reservas/${reservaId}/mermas`, { headers, data: payload(), timeout: 40_000 }),
    ],
  });
}

test('fabricación real: React reserva y consume materiales con contención InnoDB y merma concurrente', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel y un esquema MariaDB demo local preparado.');
  test.skip(!apiBaseAlterna, 'La prueba de concurrencia requiere un segundo servidor API independiente.');
  test.setTimeout(240_000);
  page.setDefaultTimeout(30_000);
  await page.setViewportSize({ width: 1440, height: 900 });

  const suffix = `${Date.now()}${Math.floor(Math.random() * 100_000)}`.slice(-12);
  const nombreEmpresa = `CAMDIX E2E RESERVAS PRODUCCION ${suffix}`;
  const correo = `reservas-produccion-${suffix}@camdix.test`;
  const contrasena = `Camdix-Reservas-${suffix}-Segura`;
  const base = suffix.replace(/\D/g, '').slice(-12);
  const numeroDocumento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi.n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador reservas ${suffix}`);
  await page.getByLabel(/Correo electr.nico/).fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel(/Raz.n social/).fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel(/N.mero de documento/).fill(numeroDocumento);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (ruta, datos, estado = 201) => {
    const respuesta = await request.post(`${apiBase}${ruta}`, { headers, data: datos });
    expect(respuesta.status(), ruta).toBe(estado);
    return respuesta.json();
  };
  const getJson = async (ruta, estado = 200) => {
    const respuesta = await request.get(`${apiBase}${ruta}`, { headers });
    expect(respuesta.status(), ruta).toBe(estado);
    return respuesta.json();
  };

  const unidad = await post('/unidades-medida', {
    codigo: `UP${base}`,
    descripcion: `Unidad de reserva de produccion ${suffix}`,
    simbolo: 'und',
  });
  const salida = await post('/productos', {
    codigo: `FP${base}`,
    nombre: `Producto final reservas ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
  });
  const material = await post('/productos', {
    codigo: `MP${base}`,
    nombre: `Material reservas ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '1.00',
    controla_existencias: true,
  });
  const almacenUi = await post('/almacenes', { codigo: `AUI${base}`, nombre: `Almacen interfaz ${suffix}` });
  const almacenCarrera = await post('/almacenes', { codigo: `ACR${base}`, nombre: `Almacen carrera ${suffix}` });
  const saldoUi = await post('/inventario/saldos-iniciales', {
    almacen_id: almacenUi.almacen.id,
    producto_id: material.producto.id,
    cantidad: '20.000000',
    costo_unitario: '1.0000000000',
    referencia: `SALDO-RES-PROD-UI-${suffix}`,
  });
  expect(saldoUi.operacion).toBeTruthy();
  await post('/inventario/saldos-iniciales', {
    almacen_id: almacenCarrera.almacen.id,
    producto_id: material.producto.id,
    cantidad: '10.000000',
    costo_unitario: '1.0000000000',
    referencia: `SALDO-RES-PROD-CARRERA-${suffix}`,
  });

  const formulaCreada = await post('/fabricacion/formulas', {
    codigo: `FR${base}`,
    nombre: `Formula reservas produccion ${suffix}`,
    producto_id: salida.producto.id,
    version: {
      rendimiento: '10.000000',
      unidad_medida_id: unidad.unidad_medida.id,
      componentes: [{ producto_id: material.producto.id, cantidad: '2.500000', merma_porcentaje: '1.2500' }],
    },
  });
  const formulaId = formulaCreada.formula.id;
  const formula = await getJson(`/fabricacion/formulas/${formulaId}`);
  const version = formula.versiones[0];
  await post(`/fabricacion/formulas/${formulaId}/versiones/${version.id}/publicar`, {}, 200);

  await page.evaluate(() => { window.location.hash = '#/almacenes/ordenes-de-produccion'; });
  await expect(page.getByRole('heading', { name: /rdenes de producci.n/ })).toBeVisible({ timeout: 20_000 });
  await page.getByRole('button', { name: /Planificar producci.n/ }).click();
  const dialogo = page.getByRole('dialog', { name: 'Planificar orden' });
  const codigoOrdenUi = `OPUIRES${base}`;
  await dialogo.getByLabel(/C.digo de orden/).fill(codigoOrdenUi);
  await dialogo.getByLabel(/F.rmula/).selectOption(String(formulaId));
  await dialogo.getByLabel(/Versi.n publicada/).selectOption(String(version.id));
  await dialogo.getByLabel('Cantidad objetivo').fill('20.000000');
  await dialogo.getByLabel('Fecha programada').fill(new Date(Date.now() + 86_400_000).toISOString().slice(0, 10));
  await dialogo.getByRole('button', { name: /Guardar planificaci.n/ }).click();

  const filaUi = page.getByRole('row').filter({ hasText: codigoOrdenUi });
  await expect(filaUi).toBeVisible({ timeout: 30_000 });
  const ordenUi = (await getJson(`/fabricacion/ordenes?buscar=${encodeURIComponent(codigoOrdenUi)}`)).ordenes.data[0];
  await filaUi.getByRole('button', { name: /Ver planificaci.n/ }).click();
  const panel = page.locator('.formula-reservation-panel');
  await expect(panel.getByRole('heading', { name: 'Reservas de materiales' })).toBeVisible();
  const kardexAntes = await getJson(`/inventario/kardex?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  const fisicoAntes = await getJson(`/inventario/existencias?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  expect(fisicoAntes.existencias.data[0].cantidad).toBe('20.000000');

  const componenteUi = panel.locator('.formula-reservation-component').filter({ hasText: material.producto.codigo });
  await componenteUi.getByRole('button', { name: 'Reservar material' }).click();
  const dialogoReserva = page.getByRole('dialog', { name: 'Reservar material' });
  await dialogoReserva.getByLabel('Almacen activo', { exact: true }).selectOption(String(almacenUi.almacen.id));
  await dialogoReserva.getByLabel('Cantidad a reservar').fill('5.062500');
  const solicitudReserva = page.waitForRequest((solicitud) => (
    solicitud.url().endsWith(`/api/fabricacion/ordenes/${ordenUi.id}/reservas`)
    && solicitud.method() === 'POST'
  ));
  const respuestaReserva = page.waitForResponse((respuesta) => (
    respuesta.url().includes('/api/fabricacion/ordenes/')
    && respuesta.url().endsWith('/reservas')
    && respuesta.request().method() === 'POST'
  ));
  await dialogoReserva.getByRole('button', { name: 'Confirmar reserva' }).click();
  expect((await respuestaReserva).status()).toBe(201);
  const cuerpoReserva = (await solicitudReserva).postDataJSON();
  expect(cuerpoReserva).not.toHaveProperty('empresa_id');
  expect(cuerpoReserva.cantidad).toBe('5.062500');
  const filaReservaCreada = panel.getByRole('table', { name: /Reservas de materiales/ })
    .getByRole('row')
    .filter({ hasText: material.producto.codigo })
    .filter({ hasText: almacenUi.almacen.nombre });
  await expect(filaReservaCreada).toContainText('5.062500');

  const reservasUi = await getJson(`/fabricacion/ordenes/${ordenUi.id}/reservas`);
  expect(reservasUi.reservas).toHaveLength(1);
  expect(reservasUi.reservas[0]).toMatchObject({ cantidad_reservada: '5.062500', cantidad_liberada: '0.000000', cantidad_activa: '5.062500' });
  const fisicoDespues = await getJson(`/inventario/existencias?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  const kardexDespues = await getJson(`/inventario/kardex?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  expect(fisicoDespues.existencias.data[0].cantidad).toBe('20.000000');
  expect(kardexDespues.movimientos.data).toHaveLength(kardexAntes.movimientos.data.length);

  const filaReservaUi = panel.getByRole('table', { name: /Reservas de materiales/ })
    .getByRole('row')
    .filter({ hasText: material.producto.codigo });
  await filaReservaUi.getByRole('button', { name: 'Consumir', exact: true }).click();
  const dialogoConsumo = page.getByRole('dialog', { name: 'Registrar consumo real' });
  await dialogoConsumo.getByLabel('Cantidad consumida').fill('2.000000');
  const solicitudConsumo = page.waitForRequest((solicitud) => (
    solicitud.url().endsWith(`/api/fabricacion/ordenes/${ordenUi.id}/reservas/${reservasUi.reservas[0].id}/consumir`)
    && solicitud.method() === 'POST'
  ));
  const respuestaConsumo = page.waitForResponse((respuesta) => (
    respuesta.url().includes('/consumir') && respuesta.request().method() === 'POST'
  ));
  await dialogoConsumo.getByRole('button', { name: 'Confirmar consumo' }).click();
  expect((await respuestaConsumo).status()).toBe(201);
  const cuerpoConsumo = (await solicitudConsumo).postDataJSON();
  expect(cuerpoConsumo).not.toHaveProperty('empresa_id');
  expect(cuerpoConsumo).toMatchObject({ cantidad: '2.000000' });
  expect(cuerpoConsumo.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  await expect(filaReservaCreada).toContainText('2.000000');

  const repeticionConsumo = await request.post(
    `${apiBase}/fabricacion/ordenes/${ordenUi.id}/reservas/${reservasUi.reservas[0].id}/consumir`,
    { headers, data: cuerpoConsumo },
  );
  expect(repeticionConsumo.status()).toBe(200);
  expect((await repeticionConsumo.json()).repetida).toBe(true);
  const consumos = await getJson(`/fabricacion/ordenes/${ordenUi.id}/reservas`);
  expect(consumos.reservas[0]).toMatchObject({ cantidad_consumida: '2.000000', cantidad_activa: '3.062500' });
  const fisicoConsumido = await getJson(`/inventario/existencias?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  const kardexConsumido = await getJson(`/inventario/kardex?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  expect(fisicoConsumido.existencias.data[0].cantidad).toBe('18.000000');
  expect(kardexConsumido.movimientos.data).toHaveLength(kardexAntes.movimientos.data.length + 1);
  expect(kardexConsumido.movimientos.data.at(-1).tipo).toBe('consumo_produccion');

  const empresaActiva = await getJson('/empresa-activa');
  const carreraConsumo = await consumirConContencionInnoDb({
    request,
    headers,
    empresaId: empresaActiva.empresa.id,
    ordenId: ordenUi.id,
    reservaId: reservasUi.reservas[0].id,
  });
  expect(carreraConsumo.waiters).toBeGreaterThanOrEqual(2);
  expect(carreraConsumo.respuestas.map((respuesta) => respuesta.status()).sort()).toEqual([201, 409]);
  const consumoConcurrido = await getJson(`/fabricacion/ordenes/${ordenUi.id}/reservas`);
  expect(consumoConcurrido.reservas[0]).toMatchObject({ cantidad_consumida: '4.000000', cantidad_activa: '1.062500' });
  const fisicoConcurrido = await getJson(`/inventario/existencias?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  const kardexConcurrido = await getJson(`/inventario/kardex?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  expect(fisicoConcurrido.existencias.data[0].cantidad).toBe('16.000000');
  expect(kardexConcurrido.movimientos.data).toHaveLength(kardexAntes.movimientos.data.length + 2);
  expect(kardexConcurrido.movimientos.data.at(-1).tipo).toBe('consumo_produccion');

  const carreraMerma = await mermarConContencionInnoDb({
    request,
    headers,
    empresaId: empresaActiva.empresa.id,
    ordenId: ordenUi.id,
    reservaId: reservasUi.reservas[0].id,
  });
  expect(carreraMerma.waiters).toBeGreaterThanOrEqual(2);
  expect(carreraMerma.respuestas.map((respuesta) => respuesta.status()).sort()).toEqual([201, 409]);
  const mermaConcurrida = await getJson(`/fabricacion/ordenes/${ordenUi.id}/reservas`);
  expect(mermaConcurrida.reservas[0]).toMatchObject({ cantidad_consumida: '4.000000', cantidad_mermada: '0.750000', cantidad_activa: '0.312500' });
  const fisicoMermaConcurrida = await getJson(`/inventario/existencias?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  const kardexMermaConcurrida = await getJson(`/inventario/kardex?almacen_id=${almacenUi.almacen.id}&producto_id=${material.producto.id}`);
  expect(fisicoMermaConcurrida.existencias.data[0].cantidad).toBe('15.250000');
  expect(kardexMermaConcurrida.movimientos.data).toHaveLength(kardexAntes.movimientos.data.length + 3);
  expect(kardexMermaConcurrida.movimientos.data.at(-1).tipo).toBe('merma_produccion');

  const ordenesCarrera = [];
  for (const lado of ['A', 'B']) {
    const creada = await post('/fabricacion/ordenes', {
      codigo: `OPR${lado}${base}`,
      formula_produccion_id: formulaId,
      version_id: version.id,
      cantidad_objetivo: '40.000000',
    });
    ordenesCarrera.push(creada.orden);
  }
  const carrera = await reservarConContencionInnoDb({
    request,
    headers,
    empresaId: empresaActiva.empresa.id,
    ordenes: ordenesCarrera,
    almacenId: almacenCarrera.almacen.id,
  });
  expect(carrera.waiters).toBeGreaterThanOrEqual(2);
  expect(carrera.respuestas.map((respuesta) => respuesta.status()).sort()).toEqual([201, 409]);

  const estados = await Promise.all(ordenesCarrera.map(async (orden) => {
    const resultado = await getJson(`/fabricacion/ordenes/${orden.id}/reservas`);
    return resultado.reservas.reduce((suma, reserva) => suma + Number(reserva.cantidad_activa), 0);
  }));
  expect(estados.sort((a, b) => a - b)).toEqual([0, 8]);
  const saldoCarrera = await getJson(`/inventario/existencias?almacen_id=${almacenCarrera.almacen.id}&producto_id=${material.producto.id}`);
  expect(saldoCarrera.existencias.data[0].cantidad).toBe('10.000000');
});
