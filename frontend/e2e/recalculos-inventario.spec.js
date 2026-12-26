import { expect, test } from '@playwright/test';

async function montar(page, properties) {
  await page.goto('/');
  await page.evaluate(async (props) => {
    const react = await import('/node_modules/.vite/deps/react.js');
    const dom = await import('/node_modules/.vite/deps/react-dom_client.js');
    const component = await import('/src/RecalculosInventarioPage.jsx');
    document.getElementById('root')?.remove();
    const container = document.createElement('div');
    container.id = 'recalculos-test-root';
    document.body.append(container);
    window.recalculosTestRoot = dom.default.createRoot(container);
    window.recalculosTestRoot.render(react.default.createElement(component.default, props));
  }, properties);
}

const candidate = {
  operacion_inventario_id: 81,
  fecha_efectiva_original: '2026-12-20T10:30:00Z',
  creado_at: '2026-12-21T12:00:00Z',
  movimientos_count: 2,
  almacenes: [{ id: 3, codigo: 'A-01', nombre: 'Central' }],
  productos: [{ id: 9, codigo: 'P-9', nombre: 'Producto de prueba' }],
  recalculo_version_actual: 1,
  ultimo_recalculo_at: null,
};

const simulation = {
  hash_proyeccion: 'proyeccion-abc123',
  hash_solicitud: 'solicitud-def456',
  requiere_regularizacion: true,
  movimientos: [{
    movimiento_id: 100,
    tipo: 'compra',
    fecha_efectiva: '2026-12-20T10:30:00Z',
    sentido: 'entrada',
    cantidad: '4.000000',
    cantidad_posterior: '14.000000',
    costo_unitario: '8.1250000000',
    costo_promedio_posterior: '7.9285714286',
    diferencia_valorizada: '2.5000000000',
  }],
  saldos_por_stream: { 'almacen:3/producto:9': { saldo_final: { cantidad: '14.000000', costo_promedio: '7.9285714286', valor: '111.0000000000' } } },
  documentos_afectados: { recepciones_compra: [{ id: 31, numero: 'RC-31' }] },
  asignaciones_fisicas: { lotes: [{ id: 14, codigo_lote: 'L-14', movimiento_id: 100, cantidad: '4.000000', fecha_vencimiento: '2027-04-30', seleccionado_por: null }], series: [{ id: 18, numero_serie: 'SR-18', movimiento_id: 100, sentido: 'entrada' }] },
  impactos_no_automaticos: ['Los asientos y snapshots de fabricación no se cambian.'],
};

function responder(route, body, status = 200) {
  return route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
}

async function mockApi(page, state) {
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname === '/api/inventario/recalculos/candidatos') {
      return responder(route, { data: state.applied ? [] : [candidate], current_page: 1, last_page: 1, total: state.applied ? 0 : 1 });
    }
    if (url.pathname === '/api/inventario/recalculos' && request.method() === 'GET') {
      const version = {
        id: 42,
        version: 1,
        estado: 'aplicado',
        operacion_inventario_id: 81,
        operacion: { tipo: 'entrada', referencia: 'RC-31' },
        usuario: { id: 5, name: 'Operador ficticio' },
        fecha_efectiva_anterior: '2026-12-20T10:30:00Z',
        fecha_efectiva_nueva: '2026-12-15T10:30:00Z',
        motivo: 'Corregir con soporte de recepción.',
        hash_proyeccion: 'hash-version-ficticia',
        documentos_afectados: { recepciones_compra: [{ id: 31, numero: 'RC-31' }] },
        movimientos_count: 2,
        streams_total: 1,
        streams_activos: 1,
        activo_en_todos_los_streams: true,
      };
      return responder(route, { data: state.applied ? [version] : [], current_page: 1, last_page: 1, total: state.applied ? 1 : 0 });
    }
    if (/^\/api\/inventario\/recalculos\/\d+$/.test(url.pathname) && request.method() === 'GET') {
      return responder(route, {
        recalculo: {
          id: 42,
          version: 1,
          motivo: 'Corregir con soporte de recepción.',
          hash_proyeccion: 'hash-version-ficticia',
          usuario: { id: 5, name: 'Operador ficticio' },
          documentos_afectados: { recepciones_compra: [{ id: 31, numero: 'RC-31' }] },
        },
        detalles: {
          data: [{
            id: 901,
            movimiento_id: 100,
            almacen_codigo: 'A-01',
            almacen_nombre: 'Central',
            producto_codigo: 'P-9',
            producto_nombre: 'Producto de prueba',
            tipo_movimiento: 'entrada',
            tipo_operacion: 'compra',
            referencia: 'RC-31',
            fecha_efectiva: '2026-12-15 10:30:00',
            sentido: 'entrada',
            cantidad: '4.000000',
            cantidad_anterior: '10.000000',
            cantidad_posterior: '14.000000',
            costo_promedio_anterior: '5.0000000000',
            costo_promedio_posterior: '7.0000000000',
            diferencia_valorizada: '8.0000000000',
          }],
          current_page: 1,
          last_page: 1,
          total: 1,
        },
      });
    }
    if (url.pathname === '/api/inventario/recalculos/simular' && request.method() === 'POST') {
      state.simular = request.postDataJSON();
      return responder(route, { simulacion: simulation });
    }
    if (url.pathname === '/api/inventario/recalculos/aplicar' && request.method() === 'POST') {
      state.aplicar = request.postDataJSON();
      state.applied = true;
      return responder(route, { recalculo: { message: 'Recálculo aplicado con trazabilidad.' } });
    }
    if (url.pathname === '/api/productos' || url.pathname === '/api/almacenes') {
      const collection = url.pathname.endsWith('productos') ? 'productos' : 'almacenes';
      return responder(route, { [collection]: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }
    return responder(route, { message: 'Ruta desconocida.' }, 404);
  });
}

test('simula primero y aplica solo tras confirmar el hash de la proyección', async ({ page }) => {
  const state = { simular: null, aplicar: null, applied: false };
  await mockApi(page, state);
  await montar(page, { token: 'pat-ficticio', permissions: ['inventario.recalculos.simular', 'inventario.recalculos.ejecutar'] });

  await expect(page.getByRole('heading', { name: 'Recálculo retroactivo' })).toBeVisible();
  await page.getByRole('button', { name: 'Seleccionar' }).click();
  await page.getByPlaceholder(/Explica por qué/).fill('Corregir la fecha efectiva del ingreso recibido.');
  await page.getByRole('button', { name: 'Simular recálculo' }).click();

  await expect(page.getByRole('heading', { name: 'Resultado de simulación' })).toBeVisible();
  await expect(page.getByText(/Ningún saldo, movimiento o documento se ha cambiado todavía/i)).toBeVisible();
  await expect(page.getByText('L-14')).toBeVisible();
  await expect(page.getByText('SR-18')).toBeVisible();
  await expect(page.getByText(/asientos y snapshots de fabricación no se cambian/i)).toBeVisible();
  expect(state.simular).not.toHaveProperty('hash_proyeccion');
  expect(state.simular.operacion_inventario_id).toBe(81);

  await page.getByRole('button', { name: 'Aplicar versión simulada' }).click();
  await expect(page.getByRole('dialog', { name: 'Aplicar recálculo operativo' })).toBeVisible();
  await expect(page.getByText('proyeccion-abc123')).toBeVisible();
  await page.getByRole('button', { name: 'Confirmar aplicación' }).click();

  await expect(page.getByRole('heading', { name: 'Recálculo aplicado' })).toBeVisible();
  expect(state.aplicar.operacion_inventario_id).toBe(81);
  expect(state.aplicar.hash_proyeccion).toBe('proyeccion-abc123');
  expect(state.aplicar.clave_idempotencia).toBe(state.simular.clave_idempotencia);
  await expect(page.getByRole('heading', { name: /Historial de versiones aplicadas/ })).toBeVisible();
  await page.getByRole('button', { name: /Ver detalle de la versi.n 1/ }).click();
  await expect(page.getByRole('heading', { name: /Detalle de la versi.n #1/ })).toBeVisible();
  await expect(page.getByText('hash-version-ficticia')).toBeVisible();
  await expect(page.getByText('Producto de prueba')).toBeVisible();
  await expect(page.getByText(/Los asientos contables definitivos y snapshots de fabricación se mantienen intactos/i)).toBeVisible();
});

test('en solo lectura permite simular pero no muestra aplicación', async ({ page }) => {
  await mockApi(page, { simular: null, aplicar: null, applied: false });
  await montar(page, { token: 'pat-ficticio', permissions: ['inventario.recalculos.simular', 'inventario.recalculos.ejecutar'], readOnly: true });

  await page.getByRole('button', { name: 'Seleccionar' }).click();
  await page.getByPlaceholder(/Explica por qué/).fill('Simulación permitida para revisión interna.');
  await page.getByRole('button', { name: 'Simular recálculo' }).click();
  await expect(page.getByRole('heading', { name: 'Resultado de simulación' })).toBeVisible();
  await expect(page.getByText(/modo de solo lectura/i)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Aplicar versión simulada' })).toHaveCount(0);
});
