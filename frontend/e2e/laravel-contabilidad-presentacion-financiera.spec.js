import { expect, test } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = (process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api').replace(/\/$/, '');
const apiBaseSecundaria = (process.env.CAMDIX_E2E_API_BASE_SECONDARY || process.env.CAMDIX_E2E_API_URL_ALT || apiBase).replace(/\/$/, '');

// The registration credential and PAT are generated per run and must not be retained in a failure trace.
test.use({ trace: 'off' });

test('Laravel real: configura y consulta presentación financiera preliminar por empresa', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(120_000);

  const suffix = `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-14);
  const nombreUsuario = `Operador contable E2E ${suffix}`;
  const correo = `e2e-presentacion-financiera-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const nombreEmpresa = `Empresa presentación financiera E2E ${suffix}`;
  const documentoEmpresa = `20${String(Date.now()).slice(-9)}`;
  const fecha = new Date().toISOString().slice(0, 10);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi.n/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(nombreUsuario);
  await page.locator('input[type="email"]').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();

  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel(/Raz.n social/).fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel(/N.mero de documento/).fill(documentoEmpresa);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Accept: 'application/json', Authorization: `Bearer ${token}` };
  const postJson = async (path, body, expectedStatus = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data: body });
    expect(response.status(), `POST ${path}`).toBe(expectedStatus);
    return response.json();
  };

  const periodo = await postJson('/contabilidad/periodos', { anio: 2026, mes: 12 });
  const periodoId = periodo.periodo_contable.id;
  const periodoParaReabrir = await postJson('/contabilidad/periodos', { anio: 2026, mes: 11 });
  const periodoParaReabrirId = periodoParaReabrir.periodo_contable.id;
  await postJson(`/contabilidad/periodos/${periodoParaReabrirId}/cerrar`, {}, 200);
  const cuentaDebe = await postJson('/contabilidad/cuentas', {
    codigo: `E2E-${suffix}-D`,
    nombre: `Caja preliminar ${suffix}`,
    descripcion: 'Cuenta ficticia de prueba de integración.',
  });
  const cuentaHaber = await postJson('/contabilidad/cuentas', {
    codigo: `E2E-${suffix}-H`,
    nombre: `Ingreso preliminar ${suffix}`,
    descripcion: 'Cuenta ficticia de prueba de integración.',
  });
  const comprobante = await postJson(`/contabilidad/periodos/${periodoId}/comprobantes-borrador`, {
    fecha,
    codigo_moneda: 'PEN',
    glosa: `Borrador ficticio para presentación financiera ${suffix}`,
    clave_idempotencia: `e2e-presentacion-${suffix}`,
    lineas: [
      { cuenta_contable_id: cuentaDebe.cuenta_contable.id, debe: '125.50', haber: '0' },
      { cuenta_contable_id: cuentaHaber.cuenta_contable.id, debe: '0', haber: '125.50' },
    ],
  });

  await page.getByRole('button', { name: 'Contabilidad', exact: true }).click();
  await page.getByRole('link', { name: 'Contabilidad preliminar' }).click();
  await expect(page.getByRole('heading', { name: 'Presentación financiera preliminar por secciones' })).toBeVisible();

  await page.getByLabel('Código interno de sección').fill('caja');
  await page.getByLabel('Nombre interno de sección').fill('Disponibles');
  await page.getByRole('button', { name: 'Agregar sección' }).click();
  await page.getByLabel('Código interno de sección').fill('ingreso');
  await page.getByLabel('Nombre interno de sección').fill('Ingresos');
  await page.getByRole('button', { name: 'Agregar sección' }).click();

  await page.getByLabel('Asignar resultado a sección').selectOption('CAJA');
  await page.getByLabel('Buscar cuenta por código o nombre').fill(cuentaDebe.cuenta_contable.codigo);
  await page.getByRole('button', { name: 'Buscar cuentas' }).click();
  await page.getByRole('row').filter({ hasText: cuentaDebe.cuenta_contable.codigo }).getByRole('button', { name: 'Asignar' }).click();
  await page.getByLabel('Asignar resultado a sección').selectOption('INGRESO');
  await page.getByLabel('Buscar cuenta por código o nombre').fill(cuentaHaber.cuenta_contable.codigo);
  await page.getByRole('button', { name: 'Buscar cuentas' }).click();
  await page.getByRole('row').filter({ hasText: cuentaHaber.cuenta_contable.codigo }).getByRole('button', { name: 'Asignar' }).click();
  await page.getByRole('button', { name: 'Guardar nueva versión' }).click();
  await expect(page.getByText(/Configuración versión 1/)).toBeVisible();

  await page.getByLabel('Periodo de vouchers en borrador').selectOption(String(periodoId));
  await page.getByRole('button', { name: 'Consultar presentación preliminar' }).click();
  await expect(page.getByRole('heading', { name: 'PEN · 1 comprobantes' })).toBeVisible();
  await expect(page.getByRole('cell', { name: /CAJA · Disponibles/ }).first()).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: cuentaDebe.cuenta_contable.codigo }).getByRole('cell', { name: '125.50' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: cuentaHaber.cuenta_contable.codigo }).getByRole('cell', { name: '125.50' })).toBeVisible();
  await expect(page.getByText(/no es estado financiero oficial ni se puede publicar/i)).toBeVisible();

  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar CSV preliminar' }).click();
  const archivo = await descarga;
  expect(archivo.suggestedFilename()).toBe('presentacion_financiera_preliminar_2026_12.csv');
  const rutaTemporal = await archivo.path();
  expect(rutaTemporal).toBeTruthy();
  const contenido = await readFile(rutaTemporal, 'utf8');
  expect(contenido).toContain(cuentaDebe.cuenta_contable.codigo);
  expect(contenido).toContain(cuentaHaber.cuenta_contable.codigo);
  expect(contenido).toContain('125.50');

  const filaPeriodo = page.getByRole('row').filter({ hasText: '2026-11' });
  await expect(filaPeriodo.getByRole('cell', { name: 'cerrado' })).toBeVisible();
  await filaPeriodo.getByRole('button', { name: 'Reabrir 2026-11' }).click();
  await page.getByLabel('Motivo de reapertura del periodo 2026-11').fill('Corregir el cierre preliminar de integración.');
  await page.getByRole('button', { name: 'Confirmar reapertura preliminar' }).click();
  await expect(filaPeriodo.getByRole('cell', { name: 'abierto' })).toBeVisible();
  await filaPeriodo.getByRole('button', { name: 'Historial de reaperturas (1)' }).click();
  await expect(page.getByText('Corregir el cierre preliminar de integración.')).toBeVisible();
  await expect(page.getByRole('cell', { name: nombreUsuario })).toBeVisible();

  const periodoConcurrente = await postJson('/contabilidad/periodos', { anio: 2026, mes: 10 });
  const periodoConcurrenteId = periodoConcurrente.periodo_contable.id;
  await postJson(`/contabilidad/periodos/${periodoConcurrenteId}/cerrar`, {}, 200);
  const solicitudReapertura = {
    motivo: 'Reapertura concurrente idempotente de integración.',
    clave_idempotencia: `e2e-reapertura-${suffix}`,
  };
  const respuestasReapertura = await Promise.all([
    request.post(`${apiBase}/contabilidad/periodos/${periodoConcurrenteId}/reabrir`, { headers, data: solicitudReapertura }),
    request.post(`${apiBaseSecundaria}/contabilidad/periodos/${periodoConcurrenteId}/reabrir`, { headers, data: solicitudReapertura }),
  ]);
  expect(respuestasReapertura.map((respuesta) => respuesta.status())).toEqual([200, 200]);
  const cuerposReapertura = await Promise.all(respuestasReapertura.map((respuesta) => respuesta.json()));
  expect(cuerposReapertura.map((cuerpo) => cuerpo.repetida).sort()).toEqual([false, true]);
  expect(cuerposReapertura.every((cuerpo) => cuerpo.periodo_contable.estado === 'abierto')).toBe(true);
  const historialConcurrente = await request.get(`${apiBase}/contabilidad/periodos/${periodoConcurrenteId}/reaperturas`, { headers });
  expect(historialConcurrente.status()).toBe(200);
  expect((await historialConcurrente.json()).reaperturas.total).toBe(1);

  const comprobanteId = comprobante.comprobante_contable_borrador.id;
  const solicitudCancelacion = {
    motivo: 'Cancelación concurrente idempotente de comprobante preliminar.',
    clave_idempotencia: `e2e-cancelacion-${suffix}`,
  };
  const respuestasCancelacion = await Promise.all([
    request.post(`${apiBase}/contabilidad/comprobantes-borrador/${comprobanteId}/cancelar`, { headers, data: solicitudCancelacion }),
    request.post(`${apiBaseSecundaria}/contabilidad/comprobantes-borrador/${comprobanteId}/cancelar`, { headers, data: solicitudCancelacion }),
  ]);
  expect(respuestasCancelacion.map((respuesta) => respuesta.status())).toEqual([200, 200]);
  const cuerposCancelacion = await Promise.all(respuestasCancelacion.map((respuesta) => respuesta.json()));
  expect(cuerposCancelacion.map((cuerpo) => cuerpo.repetida).sort()).toEqual([false, true]);
  expect(cuerposCancelacion.every((cuerpo) => cuerpo.comprobante_contable_borrador.estado === 'cancelado')).toBe(true);
  expect(new Set(cuerposCancelacion.map((cuerpo) => cuerpo.comprobante_contable_borrador.cancelacion.id)).size).toBe(1);
  const comprobanteCancelado = await request.get(`${apiBase}/contabilidad/comprobantes-borrador/${comprobanteId}`, { headers });
  expect(comprobanteCancelado.status()).toBe(200);
  const auditoriaCancelacion = (await comprobanteCancelado.json()).comprobante_contable_borrador;
  expect(auditoriaCancelacion.estado).toBe('cancelado');
  expect(auditoriaCancelacion.cancelacion.motivo).toBe(solicitudCancelacion.motivo);
  expect(auditoriaCancelacion.cancelacion.id).toBe(cuerposCancelacion[0].comprobante_contable_borrador.cancelacion.id);
});
