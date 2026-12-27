import { expect, test } from '@playwright/test';

test('activos fijos: UI usa la API aislada, simula depreciación y se adapta a móvil', async ({ page }) => {
  const permissions = [
    'activos_fijos.ver', 'activos_fijos.crear', 'activos_fijos.editar', 'activos_fijos.transferir',
    'activos_fijos.dar_baja', 'activos_fijos.gestionar_depreciacion', 'activos_fijos.simular_depreciacion',
    'reportes.exportar',
  ];
  const state = { asset: null, created: null, policy: { id: 81, version: 1, metodo: 'lineal', vida_util_meses: 12, tasa_periodica_porcentaje: null, valor_residual: '0.00', inicio_periodo: 'mes_siguiente', vigente_desde: '2025-01-15' }, policyCreated: null };
  const present = (id, data = state.created ?? {}) => ({
    id, codigo: data.codigo ?? 'EQ-01', nombre: data.nombre ?? 'Equipo de prueba', descripcion: data.descripcion ?? null,
    categoria: data.categoria ?? 'Equipos', fecha_adquisicion: data.fecha_adquisicion ?? '2025-01-15',
    moneda: data.moneda ?? 'PEN', valor_adquisicion: data.valor_adquisicion ?? '1200.00', estado: 'activo',
    sucursal: null, almacen: null, fecha_baja: null, motivo_baja: null, politica_depreciacion: state.policy,
    politicas_depreciacion: [state.policy], movimientos: [],
  });
  const respond = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.route('**/api/activos-fijos**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    if (path === '/api/activos-fijos/ubicaciones') return respond(route, 200, { sucursales: [], almacenes: [{ id: 4, codigo: 'A-01', nombre: 'Almacén central' }] });
    if (path === '/api/activos-fijos' && request.method() === 'GET') {
      return respond(route, 200, { activos_fijos: { data: state.asset ? [state.asset] : [], current_page: 1, last_page: 1, total: state.asset ? 1 : 0 } });
    }
    if (path === '/api/activos-fijos' && request.method() === 'POST') {
      state.created = request.postDataJSON();
      state.asset = present(501);
      return respond(route, 201, { message: 'Activo registrado.', activo_fijo: state.asset });
    }
    if (path === '/api/activos-fijos/501' && request.method() === 'GET') return respond(route, 200, { activo_fijo: state.asset });
    if (path === '/api/activos-fijos/501/politicas-depreciacion' && request.method() === 'POST') {
      const payload = request.postDataJSON();
      state.policyCreated = payload;
      state.policy = { ...payload, id: 82, version: 2, metodo: payload.metodo_depreciacion };
      state.asset = present(501);
      return respond(route, 201, { politica_depreciacion: state.policy });
    }
    if (path === '/api/activos-fijos/depreciacion/simulacion' && request.method() === 'GET') {
      return respond(route, 200, { alcance: 'Escenario matemático preliminar. No genera asientos.', simulaciones: {
        data: [{ activo: { id: 501, codigo: 'EQ-01', nombre: 'Equipo de prueba', moneda: 'PEN' }, politica_id: state.policy.id, simulacion: {
          activo: { id: 501, codigo: 'EQ-01', moneda: 'PEN' }, politica: state.policy,
          depreciacion_acumulada_preliminar: '200.00', valor_libros_preliminar: '1000.00',
        } }], current_page: Number(url.searchParams.get('page') || 1), last_page: 1, total: 1,
      } });
    }
    if (path === '/api/activos-fijos/depreciacion/simulacion/exportar' && request.method() === 'GET') {
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFfecha_corte,codigo_activo,activo,moneda\n2025-03-31,EQ-01,Equipo de prueba,PEN\n' });
    }
    if (path === '/api/activos-fijos/501/depreciacion/simulacion') {
      const decreasing = url.searchParams.get('politica_id') === '82';
      const selectedPolicy = decreasing ? state.policy : { ...state.policy, id: 81, version: 1, metodo: 'lineal', tasa_periodica_porcentaje: null };
      return respond(route, 200, { simulacion: {
        activo: { id: 501, codigo: 'EQ-01', moneda: 'PEN' }, politica: selectedPolicy,
        fecha_corte: url.searchParams.get('fecha_corte'), valor_adquisicion: '1200.00', base_depreciable_preliminar: '1200.00',
        depreciacion_acumulada_preliminar: decreasing ? '228.00' : '200.00', valor_libros_preliminar: decreasing ? '972.00' : '1000.00',
        periodos: decreasing
          ? [{ periodo: '2025-02', fecha: '2025-02-28', depreciacion_preliminar: '120.00', acumulada_preliminar: '120.00' }, { periodo: '2025-03', fecha: '2025-03-31', depreciacion_preliminar: '108.00', acumulada_preliminar: '228.00' }]
          : [{ periodo: '2025-02', fecha: '2025-02-28', depreciacion_preliminar: '100.00', acumulada_preliminar: '100.00' }, { periodo: '2025-03', fecha: '2025-03-31', depreciacion_preliminar: '100.00', acumulada_preliminar: '200.00' }],
        alcance: 'Simulación preliminar. No genera asientos.',
      } });
    }
    return respond(route, 404, { message: 'Ruta de prueba desconocida.' });
  });

  await page.goto('/');
  await page.evaluate(async ({ permissions: allowed }) => {
    const reactModule = await import('/node_modules/.vite/deps/react.js');
    const domModule = await import('/node_modules/.vite/deps/react-dom_client.js');
    const componentModule = await import('/src/ActivosFijosPage.jsx');
    document.getElementById('root')?.remove();
    const container = document.createElement('div');
    container.id = 'activos-fijos-e2e-root';
    document.body.append(container);
    window.activosFijosRoot = domModule.default.createRoot(container);
    window.activosFijosRoot.render(reactModule.default.createElement(componentModule.default, {
      token: 'pat-activos-fijos-e2e', company: { id: 901, codigo_moneda: 'PEN' }, permissions: allowed,
    }));
  }, { permissions });

  await expect(page.getByRole('heading', { name: 'Activos fijos' })).toBeVisible();
  await expect(page.getByText('No hay activos para mostrar')).toBeVisible();
  await page.getByRole('button', { name: 'Registrar activo' }).click();
  const dialog = page.getByRole('dialog', { name: 'Registrar activo' });
  await expect(dialog).toBeVisible();
  await dialog.getByLabel('Código interno').fill('EQ-01');
  await dialog.getByLabel('Nombre').fill('Equipo de prueba');
  await dialog.getByLabel('Categoría').fill('Equipos');
  await dialog.getByLabel('Valor de adquisición').fill('1200.00');
  await dialog.getByRole('button', { name: 'Registrar activo' }).click();
  await expect(page.getByText('Equipo de prueba')).toBeVisible();
  expect(state.created.empresa_id).toBeUndefined();
  expect(state.created.metodo_depreciacion).toBe('lineal');

  const portfolio = page.getByRole('region', { name: 'Simulación de depreciación por activos' });
  await portfolio.getByLabel('Fecha de corte').fill('2025-03-31');
  await portfolio.getByRole('button', { name: 'Simular activos' }).click();
  await expect(portfolio.getByRole('cell', { name: 'EQ-01' })).toBeVisible();
  await expect(portfolio.getByRole('cell', { name: '200.00' })).toBeVisible();
  const descarga = page.waitForEvent('download');
  await portfolio.getByRole('button', { name: 'Exportar CSV' }).click();
  expect((await descarga).suggestedFilename()).toBe('simulacion_depreciacion_activos_2025-03-31.csv');

  await page.getByRole('button', { name: 'Ver detalle' }).click();
  const detail = page.getByRole('dialog', { name: 'Activo EQ-01' });
  await expect(detail).toBeVisible();
  await detail.getByRole('button', { name: 'Simular' }).click();
  await expect(detail.getByText(/valor libro preliminar 1000.00/)).toBeVisible();
  await expect(detail.getByText('No genera asientos.')).toBeVisible();

  await detail.getByRole('button', { name: 'Crear versión de simulación' }).click();
  const policyDialog = page.getByRole('dialog', { name: 'Nueva política · EQ-01' });
  await policyDialog.getByLabel('Método').selectOption('saldo_decreciente');
  await policyDialog.getByLabel('Tasa por período (%)').fill('10.00');
  await policyDialog.getByRole('button', { name: 'Guardar versión' }).click();
  await expect(page.getByRole('dialog', { name: 'Activo EQ-01' })).toBeVisible();
  expect(state.policyCreated.metodo_depreciacion).toBe('saldo_decreciente');
  expect(state.policyCreated.tasa_periodica_porcentaje).toBe('10.00');
  const updatedDetail = page.getByRole('dialog', { name: 'Activo EQ-01' });
  await updatedDetail.getByLabel('Versión').selectOption('82');
  await updatedDetail.getByLabel('Fecha de corte').fill('2025-03-31');
  await updatedDetail.getByRole('button', { name: 'Simular' }).click();
  await expect(updatedDetail.getByText(/valor libro preliminar 972.00/)).toBeVisible();
  await expect(updatedDetail.getByText(/Depreciación acumulada preliminar: 228.00/)).toBeVisible();
  await expect(updatedDetail.getByText('No genera asientos.')).toBeVisible();

  await page.setViewportSize({ width: 375, height: 812 });
  const dimensions = await updatedDetail.evaluate((element) => ({ width: element.getBoundingClientRect().width, viewport: window.innerWidth, page: (() => { const node = document.querySelector('.fixed-assets-page'); return { width: node.getBoundingClientRect().width, scrollWidth: node.scrollWidth }; })(), tableScroll: (() => { const node = document.querySelector('.fixed-assets-page .table-scroll'); return { width: node.getBoundingClientRect().width, scrollWidth: node.scrollWidth, overflow: getComputedStyle(node).overflowX }; })() }));
  expect(dimensions.width).toBe(dimensions.viewport);
  expect(dimensions.page.scrollWidth).toBeLessThanOrEqual(dimensions.page.width);
  expect(dimensions.tableScroll.scrollWidth).toBeGreaterThan(dimensions.tableScroll.width);
  expect(dimensions.tableScroll.overflow).toBe('auto');
});
