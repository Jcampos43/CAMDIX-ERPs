import { expect, test } from '@playwright/test';
import { navegarA } from './navegacion-erp.js';

test('registra y revierte una nota de débito comercial interna sin crear cuenta duplicada', async ({ page }) => {
  const user = { id: 701, name: 'Contabilidad demo', email: 'contabilidad-notas@example.test' };
  const company = { id: 71, razon_social: 'Empresa demo S.A.C.', numero_documento: '20999999991', codigo_moneda: 'PEN', zona_horaria: 'America/Lima' };
  const fechaHoy = new Date().toLocaleDateString('en-CA', { timeZone: company.zona_horaria });
  const permissions = ['cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_ajustes', 'cuentas_por_cobrar.anular_ajustes'];
  const account = {
    id: 801,
    documento_financiero_venta_id: 901,
    moneda: 'PEN',
    tipo_cambio: '1.0000000000',
    importe_total: '100.00',
    saldo_pendiente: '40.00',
    cliente: { id: 88, razon_social: 'Cliente de prueba S.A.C.' },
    documento: { id: 901, numero: 'FV-0001-000901', naturaleza: 'comercial_no_fiscal', confirmado_at: `${fechaHoy}T10:00:00.000000Z`, cliente: { razon_social: 'Cliente de prueba S.A.C.' } },
  };
  const state = { active: false, create: null, reverse: null, notes: [] };
  const respond = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.setViewportSize({ width: 1366, height: 768 });
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const method = request.method();
    if (url.pathname === '/api/auth/login' && method === 'POST') return respond(route, 200, { token: 'pat-notas-debito-demo' });
    if (url.pathname === '/api/auth/me') return respond(route, 200, { user });
    if (url.pathname === '/api/empresas') return respond(route, 200, { empresas: [company] });
    if (url.pathname === '/api/empresa-activa' && method === 'GET') return state.active ? respond(route, 200, { empresa: company }) : respond(route, 409, { message: 'Selecciona una empresa.' });
    if (url.pathname === '/api/empresa-activa' && method === 'PUT') { state.active = true; return respond(route, 200, { empresa: company }); }
    if (url.pathname === '/api/suscripcion') return respond(route, 200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false, modulos_habilitados: ['ventas', 'cuentas_por_cobrar'] } });
    if (url.pathname === '/api/permisos/efectivos') return respond(route, 200, { empresa_id: company.id, permisos: permissions });
    if (url.pathname === '/api/notas-debito-venta' && method === 'GET') return respond(route, 200, { notas_debito: { data: state.notes, current_page: 1, last_page: 1, total: state.notes.length } });
    if (url.pathname === '/api/cuentas-por-cobrar' && method === 'GET') return respond(route, 200, { cuentas_por_cobrar: { data: [account], current_page: 1, last_page: 1, total: 1 } });
    if (url.pathname === '/api/notas-debito-venta' && method === 'POST') {
      state.create = request.postDataJSON();
      const note = {
        id: 1001,
        numero: 'ND-0001-000001',
        naturaleza: 'comercial_no_fiscal',
        documento_financiero_venta_id: account.documento_financiero_venta_id,
        fecha: state.create.fecha,
        moneda: 'PEN',
        tipo_cambio: '1.0000000000',
        motivo: state.create.motivo,
        importe_total: state.create.importe,
        importe_total_moneda_base: state.create.importe,
        documento: account.documento,
        cuenta_por_cobrar: account,
        cuota: { id: 1002, numero: 2, fecha_vencimiento: state.create.fecha, importe: state.create.importe, importe_moneda_base: state.create.importe },
        reversion: null,
      };
      state.notes = [note];
      return respond(route, 201, { message: 'Nota de débito comercial interna registrada.', nota_debito: note });
    }
    if (url.pathname === '/api/notas-debito-venta/1001/revertir' && method === 'POST') {
      state.reverse = request.postDataJSON();
      state.notes = state.notes.map((note) => ({ ...note, reversion: { id: 1003, motivo: state.reverse.motivo } }));
      return respond(route, 201, { message: 'Nota revertida.' });
    }
    return respond(route, 200, {});
  });

  await page.goto('/');
  await page.getByLabel('Correo electrónico').fill(user.email);
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();
  await page.getByRole('button', { name: 'Demo' }).click();
  await navegarA(page, 'Facturación');
  await page.getByRole('tab', { name: 'Notas de débito', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Notas de débito' })).toBeVisible();
  await page.getByRole('button', { name: 'Nueva nota de débito' }).click();
  const dialog = page.getByRole('dialog', { name: 'Nueva nota de débito' });
  await expect(dialog).toBeVisible();
  await dialog.getByLabel('Cuenta por cobrar / documento').selectOption(String(account.id));
  await dialog.getByLabel('Fecha').fill(fechaHoy);
  await dialog.getByLabel('Importe adicional').fill('25.00');
  await dialog.getByLabel('Motivo', { exact: true }).fill('Diferencia comercial acordada');
  await dialog.getByRole('button', { name: 'Confirmar nota interna' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'ND-0001-000001' })).toContainText('25.00');
  expect(state.create).toMatchObject({ documento_financiero_venta_id: 901, fecha: fechaHoy, motivo: 'Diferencia comercial acordada', importe: '25.00' });
  expect(state.create).not.toHaveProperty('empresa_id');
  expect(state.create.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);

  const row = page.getByRole('row').filter({ hasText: 'ND-0001-000001' });
  await row.getByLabel('Motivo de reversión').fill('Corrección acordada');
  await row.getByRole('button', { name: 'Revertir' }).click();
  await expect(row).toContainText('Revertida');
  expect(state.reverse).toMatchObject({ fecha: fechaHoy, motivo: 'Corrección acordada' });
  expect(state.reverse).not.toHaveProperty('empresa_id');
});
