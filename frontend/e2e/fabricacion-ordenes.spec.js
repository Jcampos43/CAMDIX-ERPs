import { expect, test } from '@playwright/test';

const usuario = { id: 951, name: 'Operador de producción', email: 'produccion@example.test' };
const empresa = { id: 93, razon_social: 'Producción demo S.A.C.', nombre_comercial: 'Fábrica demo', numero_documento: '20999999992', codigo_moneda: 'PEN' };
const unidad = { id: 12, codigo: 'NIU', descripcion: 'Unidad', simbolo: 'und' };
const formula = { id: 710, codigo: 'FORM-MEZCLA', nombre: 'Mezcla', activo: true, producto: { id: 1201, codigo: 'PROD-FIN', nombre: 'Producto final' }, version_actual: { id: 2101, numero_version: 2, estado: 'publicada', rendimiento: '10.000000', unidad_medida: unidad } };
const version = { ...formula.version_actual, formula_id: formula.id, componentes: [{ id: 3101, producto: { id: 1202, codigo: 'MAT-BASE', nombre: 'Material base' }, cantidad: '2.000000', merma_porcentaje: '5.0000' }] };

test('órdenes de producción: planifica desde una versión publicada y conserva el requerimiento estimado', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.planificar', 'fabricacion.ordenes.cancelar', 'fabricacion.formulas.ver', 'fabricacion.ordenes.costos.ver'];
  const state = { empresaSeleccionada: false, payload: null, cancelPayload: null, orden: null };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const method = request.method();
    if (path === '/api/auth/login' && method === 'POST') return responder(route, 200, { token: 'pat-ordenes-demo' });
    if (path === '/api/auth/me') return responder(route, 200, { user: usuario });
    if (path === '/api/empresas') return responder(route, 200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && method === 'GET') return state.empresaSeleccionada ? responder(route, 200, { empresa }) : responder(route, 409, { message: 'Selecciona una empresa.' });
    if (path === '/api/empresa-activa' && method === 'PUT') { state.empresaSeleccionada = true; return responder(route, 200, { empresa }); }
    if (path === '/api/suscripcion') return responder(route, 200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false, modulos_habilitados: ['inventario'] } });
    if (path === '/api/permisos/efectivos') return responder(route, 200, { empresa_id: empresa.id, permisos });
    if (path === '/api/fabricacion/ordenes' && method === 'GET') {
      const data = state.orden ? [state.orden] : [];
      return responder(route, 200, { ordenes: { data, current_page: 1, last_page: 1, per_page: 20, total: data.length } });
    }
    if (path === '/api/fabricacion/formulas' && method === 'GET') return responder(route, 200, { formulas: { data: [formula], current_page: 1, last_page: 1, per_page: 100, total: 1 } });
    if (path === '/api/fabricacion/formulas/710' && method === 'GET') return responder(route, 200, { formula, versiones: [version] });
    if (path === '/api/fabricacion/ordenes' && method === 'POST') {
      state.payload = request.postDataJSON();
      state.orden = {
        id: 880,
        ...state.payload,
        estado: 'planificada',
        formula: { id: formula.id, codigo: formula.codigo, nombre: formula.nombre },
        version: { ...version, cantidad_objetivo: state.payload.cantidad_objetivo, componentes: [{ ...version.componentes[0], cantidad_base: '2.000000', cantidad_requerida: '2.100000' }] },
      };
      return responder(route, 201, { message: 'Orden planificada.', orden: state.orden });
    }
    if (path === '/api/fabricacion/ordenes/880' && method === 'GET') return responder(route, 200, { orden: state.orden });
    if (path === '/api/fabricacion/ordenes/880/costos-operativos' && method === 'GET') return responder(route, 200, { reporte: {
      orden: { id: 880, codigo: 'OP-001' }, moneda: 'PEN',
      cantidad_consumida: '2.000000', costo_snapshot_consumido: '5.2500000000',
      cantidad_mermada: '0.250000', costo_snapshot_merma: '0.6562500000',
      componentes: [{ componente_id: 3101, codigo_producto: 'MAT-BASE', producto: 'Material base', unidad: 'NIU und', cantidad_consumida: '2.000000', costo_snapshot_consumido: '5.2500000000', cantidad_mermada: '0.250000', costo_snapshot_merma: '0.6562500000' }],
      alcance: 'Snapshots operativos de costos de materiales efectivamente consumidos y mermados. No son costo de producto terminado ni resultado contable; no incluyen WIP, mano de obra, costos indirectos, variaciones o asientos.',
    } });
    if (path === '/api/fabricacion/ordenes/880/cancelar' && method === 'POST') {
      state.cancelPayload = request.postDataJSON();
      state.orden = {
        ...state.orden,
        estado: 'cancelada',
        cancelacion: { motivo: state.cancelPayload.motivo, cancelada_at: '2026-12-18T12:00:00.000000Z', usuario_id: usuario.id },
      };
      return responder(route, 200, { message: 'Orden de producción cancelada.', orden: state.orden });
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
  await page.getByRole('button', { name: 'Órdenes de producción' }).click();
  await expect(page.getByRole('heading', { name: 'Órdenes de producción' })).toBeVisible();
  await page.getByRole('button', { name: 'Planificar producción' }).click();
  const dialog = page.getByRole('dialog', { name: 'Planificar orden' });
  await dialog.getByLabel('Código de orden').fill('OP-001');
  await dialog.getByLabel('Fórmula').selectOption('710');
  await dialog.getByLabel('Versión publicada').selectOption('2101');
  await dialog.getByLabel('Cantidad objetivo').fill('25.000000');
  await dialog.getByLabel('Fecha programada').fill('2026-12-19');
  await dialog.getByRole('button', { name: 'Guardar planificación' }).click();

  await expect(page.getByRole('row').filter({ hasText: 'OP-001' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'OP-001' })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Requerido estimado 2\.100000/ })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Costo operativo de materiales' })).toBeVisible();
  await expect(page.getByRole('cell', { name: /5\.2500000000 PEN/ })).toBeVisible();
  await expect(page.getByText(/No son costo de producto terminado/)).toBeVisible();
  expect(state.payload).toEqual({ codigo: 'OP-001', formula_produccion_id: 710, version_id: 2101, cantidad_objetivo: '25.000000', fecha_programada: '2026-12-19' });
  expect(state.payload).not.toHaveProperty('empresa_id');
  await expect(page.getByText(/La planificacion no reserva materiales automaticamente/i)).toBeVisible();

  await page.getByRole('button', { name: 'Cancelar orden' }).click();
  const cancelDialog = page.getByRole('dialog', { name: 'Cancelar OP-001' });
  await cancelDialog.getByLabel('Motivo de cancelación').fill('Programación reemplazada por una nueva versión.');
  await cancelDialog.getByRole('button', { name: 'Confirmar cancelación' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'OP-001' }).getByText('cancelada')).toBeVisible();
  await expect(page.getByText(/Motivo de cancelación: Programación reemplazada/)).toBeVisible();
  expect(state.cancelPayload).toEqual({ motivo: 'Programación reemplazada por una nueva versión.' });
  expect(state.cancelPayload).not.toHaveProperty('empresa_id');
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
