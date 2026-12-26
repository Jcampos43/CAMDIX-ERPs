import { execFileSync, spawn } from 'node:child_process';
import { access, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import process from 'node:process';
import { expect, test } from '@playwright/test';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';
const apiBaseAlterna = process.env.CAMDIX_E2E_API_URL_ALT;
const phpExecutable = process.env.CAMDIX_E2E_PHP || 'D:\\tools\\php83\\php.exe';
const mysqlExecutable = process.env.CAMDIX_E2E_MYSQL || 'C:\\xampp\\mysql\\bin\\mysql.exe';

async function esperarArchivo(filePath, coordinator, timeoutMs = 30_000) {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    try {
      await access(filePath);
      return;
    } catch {
      if (coordinator.exitCode !== null) throw new Error('El coordinador de prueba terminó antes de tomar el bloqueo InnoDB.');
      await new Promise((resolve) => setTimeout(resolve, 25));
    }
  }
  throw new Error('Se agotó el tiempo de espera del bloqueo InnoDB de la empresa.');
}

async function esperarSolicitudesEnEspera({ transactionId, directory, coordinator, timeoutMs = 20_000 }) {
  const database = process.env.DB_DATABASE || '';
  if (!/^(camdix_erp_demo_[a-z0-9_]+|camdix_erp_concurrency_test_[a-z0-9_]+|camdix_restoreverify_[a-z0-9_]+)$/i.test(database)
    || !/^\d+$/.test(transactionId)) {
    throw new Error('La carrera exige un esquema MariaDB aislado y un ID InnoDB verificado.');
  }

  const deadline = Date.now() + timeoutMs;
  let waiters = 0;
  const query = `SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS WHERE blocking_trx_id = '${transactionId}'`;
  while (Date.now() < deadline) {
    if (await access(path.join(directory, 'timeout')).then(() => true).catch(() => false)) {
      throw new Error('El coordinador agotó su ventana de contención.');
    }
    if (coordinator.exitCode !== null) throw new Error(`El coordinador InnoDB terminó con código ${coordinator.exitCode}.`);

    const output = execFileSync(mysqlExecutable, [
      '--connect-timeout=5', '-h', '127.0.0.1', '-P', '3306', '-u', 'root', '-D', database, '-N', '-B', '-e', query,
    ], { encoding: 'utf8', windowsHide: true, timeout: 5_000 }).trim();
    waiters = Number.parseInt(output, 10) || 0;
    if (waiters >= 2) return waiters;
    await new Promise((resolve) => setTimeout(resolve, 100));
  }

  throw new Error(`Solo se observaron ${waiters} solicitudes esperando el mismo bloqueo InnoDB.`);
}

test('tesorería real serializa apertura y desactivación de caja bajo bloqueo InnoDB', async ({ page, request }) => {
  test.skip(!enabled, 'Opt-in: requiere CAMDIX_E2E_LARAVEL=1 y un esquema MariaDB aislado.');
  test.skip(!apiBaseAlterna, 'La carrera requiere dos servidores Laravel independientes conectados al mismo esquema aislado.');
  test.setTimeout(120_000);

  const suffix = `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-12);
  const name = `Operador caja E2E ${suffix}`;
  const email = `caja-carrera-${suffix}@camdix.test`;
  const password = `Camdix-Caja-${suffix}-Segura`;
  const companyName = `Caja carrera E2E ${suffix}`;
  const documentNumber = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(name);
  await page.getByLabel('Correo electrónico').fill(email);
  await page.locator('input[type="password"]').nth(0).fill(password);
  await page.locator('input[type="password"]').nth(1).fill(password);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(companyName);
  await page.getByLabel('Nombre comercial').fill(companyName);
  await page.getByLabel('Número de documento').fill(documentNumber);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(companyName, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const create = async (path, body) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data: body });
    expect(response.status(), path).toBe(201);
    return response.json();
  };
  const get = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(200);
    return response.json();
  };

  const activeCompany = await get('/empresa-activa');
  expect(activeCompany.empresa.razon_social).toBe(companyName);
  const cash = await create('/cajas', { codigo: `CAJ${suffix}`, nombre: `Caja carrera ${suffix}`, moneda: 'PEN' });
  const companyId = activeCompany.empresa.id;
  const tempRoot = path.resolve(os.tmpdir());
  const directory = await mkdtemp(path.join(tempRoot, 'camdix-caja-carrera-'));
  const safeDirectory = path.resolve(directory);
  if (path.dirname(safeDirectory).toLowerCase() !== tempRoot.toLowerCase()
    || !path.basename(safeDirectory).startsWith('camdix-caja-carrera-')) {
    throw new Error('No se pudo validar el directorio temporal de coordinación.');
  }

  const backendRoot = path.resolve(process.cwd(), '..', 'backend');
  const coordinator = spawn(phpExecutable, [
    path.join(backendRoot, 'tests', 'Support', 'mariadb_bloquear_empresa_caja_carrera.php'),
    String(companyId), safeDirectory,
  ], { cwd: backendRoot, stdio: 'ignore' });
  let requests = [];
  let responses;

  try {
    await esperarArchivo(path.join(safeDirectory, 'locked'), coordinator);
    const transactionId = (await readFile(path.join(safeDirectory, 'locked'), 'utf8')).trim();
    requests = [
      request.post(`${apiBase}/cajas/${cash.caja.id}/sesiones`, {
        headers, data: { importe_apertura: '50.00', tipo_cambio: '1' }, timeout: 40_000,
      }),
      request.patch(`${apiBaseAlterna}/cajas/${cash.caja.id}`, {
        headers, data: { activo: false }, timeout: 40_000,
      }),
    ];

    const waiters = await esperarSolicitudesEnEspera({ transactionId, directory: safeDirectory, coordinator });
    expect(waiters).toBeGreaterThanOrEqual(2);
    await writeFile(path.join(safeDirectory, 'release'), '1');
    responses = await Promise.all(requests);
  } finally {
    await writeFile(path.join(safeDirectory, 'release'), '1').catch(() => {});
    await Promise.all(requests).catch(() => {});
    if (coordinator.exitCode === null) coordinator.kill();
    await new Promise((resolve) => {
      if (coordinator.exitCode !== null) return resolve();
      coordinator.once('exit', resolve);
    });
    if (path.dirname(safeDirectory).toLowerCase() === tempRoot.toLowerCase()
      && path.basename(safeDirectory).startsWith('camdix-caja-carrera-')) {
      await rm(safeDirectory, { recursive: true, force: true });
    }
  }

  expect(coordinator.exitCode).toBe(0);
  const [openResponse, deactivateResponse] = responses;
  const outcomes = [openResponse.status(), deactivateResponse.status()];
  expect(outcomes).not.toContain(500);
  expect([[201, 409], [409, 200]]).toContainEqual(outcomes);

  const finalCash = await get(`/cajas/${cash.caja.id}`);
  const openSessions = await get(`/sesiones-caja?caja_id=${cash.caja.id}&estado=abierta&por_pagina=100`);
  const sessions = openSessions.sesiones_caja?.data ?? openSessions.sesiones?.data ?? [];
  if (openResponse.status() === 201) {
    expect(finalCash.caja.activo).toBe(true);
    expect(sessions).toHaveLength(1);
    expect(sessions[0].estado).toBe('abierta');
  } else {
    expect(finalCash.caja.activo).toBe(false);
    expect(sessions).toHaveLength(0);
  }
});
