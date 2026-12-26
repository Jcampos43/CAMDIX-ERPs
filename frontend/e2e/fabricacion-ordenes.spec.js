import { expect, test } from '@playwright/test';

const usuario = { id: 951, name: 'Operador de producción', email: 'produccion@example.test' };
const empresa = { id: 93, razon_social: 'Producción demo S.A.C.', nombre_comercial: 'Fábrica demo', numero_documento: '20999999992', codigo_moneda: 'PEN' };
const empresaAlterna = { id: 94, razon_social: 'Ensamble demo S.A.C.', nombre_comercial: 'Ensamble demo', numero_documento: '20999999993', codigo_moneda: 'PEN' };
const unidad = { id: 12, codigo: 'NIU', descripcion: 'Unidad', simbolo: 'und' };
const formula = { id: 710, codigo: 'FORM-MEZCLA', nombre: 'Mezcla', activo: true, producto: { id: 1201, codigo: 'PROD-FIN', nombre: 'Producto final' }, version_actual: { id: 2101, numero_version: 2, estado: 'publicada', rendimiento: '10.000000', unidad_medida: unidad } };
const version = { ...formula.version_actual, formula_id: formula.id, componentes: [{ id: 3101, producto: { id: 1202, codigo: 'MAT-BASE', nombre: 'Material base' }, cantidad: '2.000000', merma_porcentaje: '5.0000' }] };

test('órdenes de producción: planifica desde una versión publicada y conserva el requerimiento estimado', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.planificar', 'fabricacion.ordenes.cancelar', 'fabricacion.formulas.ver', 'fabricacion.ordenes.costos.ver'];
  const state = { empresaActualId: null, payload: null, cancelPayload: null, orden: null, formulaQueries: [], creaciones: 0, simulacionPayload: null, simulaciones: [] };
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const method = request.method();
    if (path === '/api/auth/login' && method === 'POST') return responder(route, 200, { token: 'pat-ordenes-demo' });
    if (path === '/api/auth/me') return responder(route, 200, { user: usuario });
    if (path === '/api/empresas') return responder(route, 200, { empresas: [empresa, empresaAlterna] });
    if (path === '/api/empresa-activa' && method === 'GET') {
      const empresaActual = [empresa, empresaAlterna].find((item) => item.id === state.empresaActualId);
      return empresaActual ? responder(route, 200, { empresa: empresaActual }) : responder(route, 409, { message: 'Selecciona una empresa.' });
    }
    if (path === '/api/empresa-activa' && method === 'PUT') {
      state.empresaActualId = Number(request.postDataJSON().empresa_id);
      return responder(route, 200, { empresa: [empresa, empresaAlterna].find((item) => item.id === state.empresaActualId) });
    }
    if (path === '/api/suscripcion') return responder(route, 200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false, modulos_habilitados: ['inventario'] } });
    if (path === '/api/permisos/efectivos') return responder(route, 200, { empresa_id: state.empresaActualId ?? empresa.id, permisos });
    if (path === '/api/fabricacion/ordenes' && method === 'GET') {
      const data = state.orden ? [state.orden] : [];
      return responder(route, 200, { ordenes: { data, current_page: 1, last_page: 1, per_page: 20, total: data.length } });
    }
    if (path === '/api/fabricacion/formulas' && method === 'GET') {
      const termino = url.searchParams.get('buscar') ?? '';
      const pagina = Number(url.searchParams.get('page') ?? 1);
      state.formulaQueries.push({ termino, pagina, porPagina: url.searchParams.get('por_pagina'), empresaId: url.searchParams.get('empresa_id'), empresaActualId: state.empresaActualId });
      const filas = termino ? [formula] : pagina === 1
        ? Array.from({ length: 25 }, (_, indice) => ({ id: 800 + indice, codigo: `FORM-${indice + 1}`, nombre: `Formula ${indice + 1}`, activo: true }))
        : [formula];
      return responder(route, 200, { formulas: { data: filas, current_page: pagina, last_page: termino ? 1 : 2, per_page: 25, total: termino ? 1 : 26 } });
    }
    if (path === '/api/fabricacion/formulas/710' && method === 'GET') return responder(route, 200, { formula, versiones: [version] });
    if (path === '/api/fabricacion/ordenes' && method === 'POST') {
      state.creaciones += 1;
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
      componentes: [{ componente_id: 3101, codigo_producto: 'MAT-BASE', producto: 'Material base', unidad: 'NIU und', cantidad_requerida: '2.100000', cantidad_consumida: '2.000000', diferencia_vs_requerido: '0.150000', costo_snapshot_consumido: '5.2500000000', cantidad_mermada: '0.250000', costo_snapshot_merma: '0.6562500000' }],
      alcance: 'Snapshots operativos de costos de materiales efectivamente consumidos y mermados. No son costo de producto terminado ni resultado contable; no incluyen WIP, mano de obra, costos indirectos, variaciones o asientos.',
    } });
    if (path === '/api/fabricacion/ordenes/880/costos-preliminares/simulaciones' && method === 'GET') {
      return responder(route, 200, { simulaciones: { data: state.simulaciones, current_page: 1, last_page: 1, per_page: 10, total: state.simulaciones.length } });
    }
    if (path === '/api/fabricacion/ordenes/880/costos-preliminares/simulaciones' && method === 'POST') {
      state.simulacionPayload = request.postDataJSON();
      const version = state.simulaciones.length + 1;
      const simulacion = {
        id: 980 + version,
        orden_produccion_id: 880,
        version,
        estado: 'preliminar_no_contabilizado',
        created_at: '2026-12-24T15:30:00.000000Z',
        snapshot: { previsualizacion: { costos: {
          wip_final_declarado: state.simulacionPayload.wip_final_importe,
          costo_elegible_preliminar: '120.0000000000',
          costo_produccion_terminada_preliminar: '100.0000000000',
          costo_unitario_terminado_preliminar: '12.5000000000',
        } } },
      };
      state.simulaciones = [simulacion, ...state.simulaciones];
      return responder(route, 201, { message: 'Simulación preliminar guardada.', repetida: false, simulacion });
    }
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
  const selectorFormula = dialog.locator('#orden-produccion-formula');
  await expect(selectorFormula.locator('option[value="801"]')).toBeAttached();
  await dialog.getByRole('button', { name: 'Página siguiente de fórmula' }).click();
  await expect(selectorFormula.locator('option[value="710"]')).toBeAttached();
  await dialog.getByRole('searchbox', { name: 'Buscar fórmula' }).fill('Mezcla');
  await expect(selectorFormula.locator('option[value="710"]')).toBeAttached();
  await selectorFormula.selectOption('710');
  await dialog.getByLabel('Versión publicada').selectOption('2101');
  await dialog.getByLabel('Cantidad objetivo').fill('25.000000');
  await dialog.getByLabel('Fecha programada').fill('2026-12-19');
  await dialog.getByRole('button', { name: 'Guardar planificación' }).click();

  await expect(page.getByRole('row').filter({ hasText: 'OP-001' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'OP-001' })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Requerido estimado 2\.100000/ })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Costo operativo de materiales' })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Requerido 2\.100000/ })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Diferencia vs\. requerido 0\.150000/ })).toBeVisible();
  await expect(page.getByRole('cell', { name: /5\.2500000000 PEN/ })).toBeVisible();
  await expect(page.getByText(/No son costo de producto terminado/)).toBeVisible();
  expect(state.payload).toEqual({ codigo: 'OP-001', formula_produccion_id: 710, version_id: 2101, cantidad_objetivo: '25.000000', fecha_programada: '2026-12-19' });
  expect(state.formulaQueries.some(({ pagina, porPagina, empresaId }) => pagina === 2 && porPagina === '25' && empresaId === null)).toBe(true);
  expect(state.formulaQueries.some(({ termino, porPagina, empresaId }) => termino === 'Mezcla' && porPagina === '25' && empresaId === null)).toBe(true);
  expect(state.payload).not.toHaveProperty('empresa_id');
  await expect(page.getByText(/La planificacion no reserva materiales automaticamente/i)).toBeVisible();

  await page.getByRole('button', { name: 'Consultar simulaciones' }).click();
  await expect(page.getByRole('heading', { name: 'Simulaciones versionadas' })).toBeVisible();
  await page.getByLabel('Unidades procesadas').fill('10.000000');
  await page.getByLabel('Unidades conformes').fill('8.000000');
  await page.getByLabel('Capacidad normal (unidades)').fill('20.000000');
  await page.getByLabel('Mano de obra directa').fill('100.0000000000');
  await page.getByLabel('Indirectos variables').fill('20.0000000000');
  await page.getByLabel('Indirectos fijos incurridos').fill('50.0000000000');
  await page.getByLabel('WIP final declarado').fill('20.0000000000');
  await page.getByRole('button', { name: 'Guardar nueva versión preliminar' }).click();
  await expect(page.getByRole('heading', { name: 'Versión 1 guardada' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'preliminar_no_contabilizado' })).toBeVisible();
  expect(state.simulacionPayload.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(state.simulacionPayload).not.toHaveProperty('empresa_id');

  await page.getByRole('button', { name: 'Cancelar orden' }).click();
  const cancelDialog = page.getByRole('dialog', { name: 'Cancelar OP-001' });
  await cancelDialog.getByLabel('Motivo de cancelación').fill('Programación reemplazada por una nueva versión.');
  await cancelDialog.getByRole('button', { name: 'Confirmar cancelación' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'OP-001' }).getByText('cancelada')).toBeVisible();
  await expect(page.getByText(/Motivo de cancelación: Programación reemplazada/)).toBeVisible();
  expect(state.cancelPayload).toEqual({ motivo: 'Programación reemplazada por una nueva versión.' });
  expect(state.cancelPayload).not.toHaveProperty('empresa_id');
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

  await page.getByRole('button', { name: 'Planificar producción' }).click();
  const dialogCambioEmpresa = page.getByRole('dialog', { name: 'Planificar orden' });
  await expect(dialogCambioEmpresa).toBeVisible();
  await dialogCambioEmpresa.getByRole('button', { name: 'Cerrar' }).click();
  await page.getByLabel('Empresa activa').selectOption(String(empresaAlterna.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(empresaAlterna.id));
  await page.getByRole('button', { name: 'Órdenes de producción' }).click();
  await expect(page.getByRole('heading', { name: 'Órdenes de producción' })).toBeVisible();
  await page.getByRole('button', { name: 'Planificar producción' }).click();
  const dialogNuevaEmpresa = page.getByRole('dialog', { name: 'Planificar orden' });
  await dialogNuevaEmpresa.getByRole('searchbox', { name: 'Buscar fórmula' }).fill('Mezcla');
  await expect(dialogNuevaEmpresa.locator('#orden-produccion-formula option[value="710"]')).toBeAttached();
  expect(state.creaciones).toBe(1);
  expect(state.formulaQueries.at(-1).empresaActualId).toBe(empresaAlterna.id);
});
