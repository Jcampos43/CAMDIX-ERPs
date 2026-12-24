import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';

function fechaLocal() {
  const hoy = new Date();
  return [hoy.getFullYear(), String(hoy.getMonth() + 1).padStart(2, '0'), String(hoy.getDate()).padStart(2, '0')].join('-');
}

// The authenticated API calls below carry a PAT. Do not retain a trace containing request headers.
test.use({ trace: 'off' });

test('Laravel y MariaDB: onboarding, alta, consulta, traslado y simulación de un activo fijo', async ({ page, request }) => {
  test.skip(!enabled, 'Opt-in: requiere CAMDIX_E2E_LARAVEL=1 y Laravel conectado a un esquema MariaDB aislado con migraciones aplicadas.');
  test.setTimeout(180_000);
  page.setDefaultTimeout(25_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const digits = suffix.replace(/\D/g, '').slice(-12);
  const nombreUsuario = `Usuario E2E Activo ${digits}`;
  const correo = `activo-fijo-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Seguro`;
  const nombreEmpresa = `Empresa E2E Activos ${digits}`;
  const numeroDocumento = `20${`${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-9)}`;
  const codigoActivo = `AF-${digits}`;
  const nombreActivo = `Equipo E2E ${digits}`;
  const codigoOrigen = `AO-${digits}`;
  const codigoDestino = `AD-${digits}`;
  const nombreOrigen = `Origen E2E ${digits}`;
  const nombreDestino = `Destino E2E ${digits}`;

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
  await expect(page.getByRole('heading', { name: new RegExp(`Hola, ${nombreUsuario.split(' ')[0]}`) })).toBeVisible({ timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const authorization = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const getJson = async (path) => {
    const response = await request.get(`${apiBase}${path}`, { headers: authorization });
    expect(response.status(), `GET ${path}`).toBe(200);
    return response.json();
  };
  const postJson = async (path, data) => {
    const response = await request.post(`${apiBase}${path}`, { headers: authorization, data });
    expect(response.status(), `POST ${path}`).toBe(201);
    return response.json();
  };

  const empresaActiva = await getJson('/empresa-activa');
  expect(empresaActiva.empresa.razon_social).toBe(nombreEmpresa);
  const permisosResponse = await getJson('/permisos/efectivos');
  for (const permiso of [
    'activos_fijos.ver', 'activos_fijos.crear', 'activos_fijos.transferir', 'activos_fijos.simular_depreciacion',
    'inventario.almacenes.gestionar',
  ]) {
    expect(permisosResponse.permisos, `Permiso requerido: ${permiso}`).toContain(permiso);
  }

  await postJson('/almacenes', {
    codigo: codigoOrigen,
    nombre: nombreOrigen,
  });
  const almacenDestino = (await postJson('/almacenes', {
    codigo: codigoDestino,
    nombre: nombreDestino,
  })).almacen;

  await page.goto('/#/contabilidad/activos-fijos');
  await expect(page.getByRole('heading', { name: 'Activos fijos' })).toBeVisible({ timeout: 30_000 });
  const ubicaciones = await getJson('/activos-fijos/ubicaciones');
  expect(ubicaciones.almacenes.map((almacen) => almacen.nombre)).toContain(nombreOrigen);

  const fechaAdquisicion = new Date();
  fechaAdquisicion.setMonth(fechaAdquisicion.getMonth() - 3);
  const fechaAdquisicionTexto = [
    fechaAdquisicion.getFullYear(),
    String(fechaAdquisicion.getMonth() + 1).padStart(2, '0'),
    String(fechaAdquisicion.getDate()).padStart(2, '0'),
  ].join('-');

  await page.getByRole('button', { name: 'Registrar activo' }).click();
  const formulario = page.getByRole('dialog', { name: 'Registrar activo' });
  await formulario.getByLabel('Código interno').fill(codigoActivo);
  await formulario.getByLabel('Nombre').fill(nombreActivo);
  await formulario.getByLabel('Categoría').fill('Equipos E2E');
  await formulario.getByLabel('Fecha de adquisición').fill(fechaAdquisicionTexto);
  await formulario.getByLabel('Valor de adquisición').fill('1200.00');
  const altaResponse = page.waitForResponse((response) => (
    new URL(response.url()).pathname === '/api/activos-fijos' && response.request().method() === 'POST'
  ));
  await formulario.getByRole('button', { name: 'Registrar activo' }).click();
  const alta = await altaResponse;
  expect(alta.status()).toBe(201);
  await expect(formulario).toHaveCount(0);

  const listado = await getJson(`/activos-fijos?buscar=${encodeURIComponent(codigoActivo)}`);
  const activos = listado.activos_fijos.data.filter((item) => item.codigo === codigoActivo);
  expect(activos).toHaveLength(1);
  const activo = activos[0];
  expect(activo.nombre).toBe(nombreActivo);
  expect(activo.almacen).toBeNull();
  expect(activo).not.toHaveProperty('empresa_id');

  const filaActivo = page.getByRole('row').filter({ hasText: codigoActivo });
  await expect(filaActivo).toBeVisible();
  const traslado = await request.post(`${apiBase}/activos-fijos/${activo.id}/transferencias`, {
    headers: authorization,
    data: {
      almacen_destino_id: almacenDestino.id,
      fecha: fechaLocal(),
      motivo: 'Traslado E2E entre almacenes de la misma empresa.',
      clave_idempotencia: `activo-e2e-${digits}-traslado`,
    },
  });
  expect(traslado.status()).toBe(201);
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Activos fijos' })).toBeVisible({ timeout: 30_000 });
  const filaActualizada = page.getByRole('row').filter({ hasText: codigoActivo });
  await expect(filaActualizada).toBeVisible();
  const detalleTrasladado = await getJson(`/activos-fijos/${activo.id}`);
  expect(detalleTrasladado.activo_fijo.almacen.id).toBe(almacenDestino.id);
  expect(detalleTrasladado.activo_fijo.movimientos.map((movimiento) => movimiento.tipo)).toContain('transferencia');
  const movimientoTraslado = detalleTrasladado.activo_fijo.movimientos.find((movimiento) => movimiento.tipo === 'transferencia');
  expect(movimientoTraslado.almacen_origen_id).toBeNull();
  expect(movimientoTraslado.almacen_destino_id).toBe(almacenDestino.id);

  await page.getByRole('row').filter({ hasText: codigoActivo }).getByRole('button', { name: 'Ver detalle' }).click();
  const detalle = page.getByRole('dialog', { name: `Activo ${codigoActivo}` });
  await expect(detalle).toBeVisible();
  const simulacionResponse = page.waitForResponse((response) => (
    new URL(response.url()).pathname === `/api/activos-fijos/${activo.id}/depreciacion/simulacion`
      && response.request().method() === 'GET'
  ));
  await detalle.getByRole('button', { name: 'Simular' }).click();
  const response = await simulacionResponse;
  expect(response.status()).toBe(200);
  const simulacion = (await response.json()).simulacion;
  expect(simulacion.periodos.length).toBeGreaterThan(0);
  expect(simulacion.depreciacion_acumulada_preliminar).not.toBe('0.00');
  expect(simulacion.alcance).toContain('No es depreciación contable/fiscal');
  await expect(detalle).toContainText(simulacion.valor_libros_preliminar);

  const estadoFinal = await getJson(`/activos-fijos/${activo.id}`);
  expect(estadoFinal.activo_fijo.movimientos.map((movimiento) => movimiento.tipo)).toEqual(['transferencia', 'alta']);
  expect(estadoFinal.activo_fijo.almacen.nombre).toBe(nombreDestino);
});
