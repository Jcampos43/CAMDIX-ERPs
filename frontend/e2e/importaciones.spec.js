import { Buffer } from 'node:buffer';
import { expect, test } from '@playwright/test';

test('registra y actualiza seguimiento de importacion sin confundirlo con inventario o deuda', async ({ page }) => {
  const user = { id: 450, name: 'Compras demo', email: 'compras-importaciones@example.test' };
  const company = { id: 45, razon_social: 'Empresa demo S.A.C.', nombre_comercial: 'Demo', numero_documento: '20999999991', codigo_moneda: 'PEN' };
  const permissions = ['compras.ver', 'compras.importaciones.ver', 'compras.importaciones.gestionar', 'reportes.exportar'];
  const purchase = { id: 601, numero: 'OC-0601', estado: 'aprobada', fecha: '2026-12-21', moneda: 'USD', tercero_id: 88, proveedor: { id: 88, razon_social: 'Proveedor demo S.A.C.' }, recepciones: [{ id: 711, numero: 'REC-0711', fecha: '2026-12-21', orden_compra_id: 601, orden_compra_numero: 'OC-0601' }] };
  const secondPurchase = { ...purchase, id: 602, numero: 'OC-0602', recepciones: [] };
  const state = { activa: false, shipments: [], createPayload: null, eventPayload: null, receiptPayload: null, expensePayload: null, expenses: [], liquidationPayload: null, liquidations: [], expenseSummaryRequests: [], expenseSummaryExports: [], expenseDocumentUpload: null, expenseDocuments: [], shipmentDocumentUpload: null, shipmentDocuments: [], exportUrl: null, orderRequests: [] };
  const respond = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.setViewportSize({ width: 1366, height: 768 });
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const method = request.method();
    if (url.pathname === '/api/auth/login' && method === 'POST') return respond(route, 200, { token: 'pat-importaciones-demo' });
    if (url.pathname === '/api/auth/me') return respond(route, 200, { user });
    if (url.pathname === '/api/empresas') return respond(route, 200, { empresas: [company] });
    if (url.pathname === '/api/empresa-activa' && method === 'GET') return state.activa ? respond(route, 200, { empresa: company }) : respond(route, 409, { message: 'Selecciona una empresa.' });
    if (url.pathname === '/api/empresa-activa' && method === 'PUT') { state.activa = true; return respond(route, 200, { empresa: company }); }
    if (url.pathname === '/api/suscripcion') return respond(route, 200, { suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false, modulos_habilitados: ['compras', 'reportes'] } });
    if (url.pathname === '/api/permisos/efectivos') return respond(route, 200, { empresa_id: company.id, permisos: permissions });
    if (url.pathname === '/api/compras' && method === 'GET') {
      const estado = url.searchParams.get('estado');
      const page = Number(url.searchParams.get('page') || 1);
      const buscar = url.searchParams.get('buscar') || '';
      state.orderRequests.push({ estado, page, buscar, porPagina: url.searchParams.get('por_pagina') });
      const isApproved = estado === 'aprobada';
      const matchingSearch = buscar.toLocaleLowerCase('es-PE').includes('0602');
      const orders = !isApproved ? [] : matchingSearch ? [secondPurchase] : page === 1 ? [purchase] : [secondPurchase];
      const total = !isApproved ? 0 : matchingSearch ? 1 : 26;
      return respond(route, 200, { compras: {
        data: orders,
        current_page: page,
        last_page: matchingSearch || !isApproved ? 1 : 2,
        per_page: 25,
        total,
      } });
    }
    if (url.pathname === '/api/compras/601' && method === 'GET') return respond(route, 200, { compra: purchase });
    if (url.pathname === '/api/compras/embarques' && method === 'GET') return respond(route, 200, { seguimientos_importacion: { data: state.shipments, current_page: 1, last_page: 1, per_page: 25, total: state.shipments.length } });
    if (url.pathname === '/api/compras/embarques/exportar' && method === 'GET') {
      state.exportUrl = url;
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFreferencia_transporte\nBL-EXP-2026-101\n' });
    }
    if (url.pathname === '/api/compras/embarques' && method === 'POST') {
      state.createPayload = request.postDataJSON();
      const shipment = { id: 801, referencia_transporte: state.createPayload.referencia_transporte, transportista: state.createPayload.transportista, fecha_estimada_arribo: state.createPayload.fecha_estimada_arribo, estado_actual: 'planificado', proveedor: purchase.proveedor, ordenes: [purchase], recepciones: [], eventos: [] };
      state.shipments = [shipment];
      return respond(route, 201, { seguimiento_importacion: shipment });
    }
    if (url.pathname === '/api/compras/embarques/801' && method === 'GET') return respond(route, 200, { seguimiento_importacion: state.shipments[0] });
    if (url.pathname === '/api/compras/embarques/801/documentos' && method === 'GET') return respond(route, 200, { documentos_seguimiento_importacion: { data: state.shipmentDocuments, current_page: 1, last_page: 1, total: state.shipmentDocuments.length } });
    if (url.pathname === '/api/compras/embarques/801/documentos' && method === 'POST') {
      state.shipmentDocumentUpload = { contentType: request.headers()['content-type'], body: request.postData() };
      state.shipmentDocuments = [{ id: 811, seguimiento_importacion_id: 801, tipo_documento: 'lista_empaque', nombre_original: 'lista-empaque.pdf', tipo_mime: 'application/pdf', tamano_bytes: 128, usuario: user, creado_en: '2026-12-24T12:00:00.000Z' }];
      return respond(route, 201, { message: 'Documento del expediente registrado.', documento: state.shipmentDocuments[0], repetido: false });
    }
    if (url.pathname === '/api/compras/embarques/801/documentos/811/descargar' && method === 'GET') return route.fulfill({ status: 200, contentType: 'application/pdf', headers: { 'content-disposition': 'attachment; filename="lista-empaque.pdf"', 'x-content-type-options': 'nosniff' }, body: '%PDF-1.4 fixture' });
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares/resumen' && method === 'GET') {
      state.expenseSummaryRequests.push(url);
      return respond(route, 200, { resumen_gastos_importacion_preliminares: {
        seguimiento_importacion_id: 801, referencia_transporte: 'BL-EXP-2026-101', estado: 'preliminar_no_contabilizado',
        conversion_moneda: false, costo_capitalizado: false, inventario_actualizado: false, asiento_generado: false,
        monedas: state.expenses.length ? [{ moneda: 'USD', cantidad_referencias: 1, importe_referencial: '125.50', importe_distribuido: '125.50', diferencia_referencial: '0.00', lineas_distribuidas: 1, cantidad_recepciones: 1, distribucion_completa: true }] : [],
      } });
    }
    if (url.pathname === '/api/compras/embarques/801/liquidaciones-preliminares' && method === 'GET') {
      return respond(route, 200, { liquidaciones_importacion_preliminares: { data: state.liquidations, current_page: 1, last_page: 1, total: state.liquidations.length } });
    }
    if (url.pathname === '/api/compras/embarques/801/liquidaciones-preliminares/simular' && method === 'POST') {
      state.liquidationPayload = request.postDataJSON();
      const simulation = {
        estado: 'completa_preliminar',
        monedas_separadas: [{ moneda: 'USD', importe_referencial: '125.50', importe_distribuido: '125.50', importe_no_distribuido: '0.00' }],
        gastos_snapshot: [],
        lineas_recepcion_snapshot: [{ recepcion_compra_id: 711, compra_detalle_id: 1, numero_recepcion: 'REC-0711', codigo_producto: 'PR-01', producto: 'Producto demo', cantidad_recibida: '1.000000', unidad_medida: 'UND', moneda_costo_recibido: 'USD', costo_recibido: '12.00', costos_referenciales_por_moneda: { USD: '125.50' } }],
        inconsistencias: [],
      };
      const liquidacion = { id: 1001, version: 1, estado: simulation.estado, creado_en: '2026-12-24T18:30:00.000Z', simulacion: simulation };
      state.liquidations = [liquidacion];
      return respond(route, 201, { message: 'Simulación preliminar guardada.', liquidacion_importacion_preliminar: liquidacion });
    }
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares/resumen/exportar' && method === 'GET') {
      state.expenseSummaryExports.push(url);
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFmoneda,importe_referencial,importe_distribuido\\r\\nUSD,125.50,125.50\\r\\n' });
    }
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares' && method === 'GET') return respond(route, 200, { gastos_importacion_preliminares: { data: state.expenses, current_page: 1, last_page: 1, total: state.expenses.length } });
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares' && method === 'POST') {
      state.expensePayload = request.postDataJSON();
      state.expenses = [{ id: 901, ...state.expensePayload, unidad_base_distribucion: 'kg', advertencia: 'Distribución preliminar por medición física; no capitalizable.', distribuciones: [{ id: 903, recepcion_compra_id: 711, compra_detalle_id: 1, codigo_producto: 'PR-01', producto: 'Producto demo', base_cantidad: '1.0000', base_peso_kg: '2.500000000000', base_volumen_m3: null, unidad_base_distribucion: 'kg', importe_referencial_distribuido: '125.50' }] }];
      return respond(route, 201, { message: 'Gasto de referencia registrado.', gasto_importacion_preliminar: state.expenses[0] });
    }
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares/901/documentos' && method === 'GET') {
      return respond(route, 200, { documentos: { data: state.expenseDocuments, current_page: 1, last_page: 1, total: state.expenseDocuments.length } });
    }
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares/901/documentos' && method === 'POST') {
      state.expenseDocumentUpload = { contentType: request.headers()['content-type'], body: request.postData() };
      state.expenseDocuments = [{ id: 902, nombre_original: 'factura-flete.pdf', tipo_mime: 'application/pdf', tamano_bytes: 128, usuario: user }];
      return respond(route, 201, { message: 'Documento privado registrado.', documento: state.expenseDocuments[0], repetido: false });
    }
    if (url.pathname === '/api/compras/embarques/801/gastos-preliminares/901/documentos/902/descargar' && method === 'GET') {
      return route.fulfill({ status: 200, contentType: 'application/pdf', headers: { 'content-disposition': 'attachment; filename="factura-flete.pdf"', 'x-content-type-options': 'nosniff' }, body: '%PDF-1.4 fixture' });
    }
    if (url.pathname === '/api/compras/embarques/801/eventos' && method === 'POST') {
      state.eventPayload = request.postDataJSON();
      const shipment = { ...state.shipments[0], estado_actual: state.eventPayload.estado, eventos: [{ id: 802, estado: state.eventPayload.estado, nota: state.eventPayload.nota, created_at: '2026-12-21T12:00:00.000000Z', usuario: { id: user.id, nombre: user.name } }] };
      state.shipments = [shipment];
      return respond(route, 201, { seguimiento_importacion: shipment });
    }
    if (url.pathname === '/api/compras/embarques/801/recepciones' && method === 'POST') {
      state.receiptPayload = request.postDataJSON();
      const shipment = { ...state.shipments[0], recepciones: [purchase.recepciones[0]] };
      state.shipments = [shipment];
      return respond(route, 201, { seguimiento_importacion: shipment });
    }
    return respond(route, 200, {});
  });

  await page.goto('/');
  await page.getByLabel('Correo electrónico').fill(user.email);
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();
  await page.getByRole('button', { name: 'Demo' }).click();
  await page.getByRole('button', { name: 'Seguimiento de importaciones' }).click();
  await expect(page.getByRole('heading', { name: 'Seguimiento de importaciones' })).toBeVisible();
  await page.getByRole('button', { name: 'Nuevo seguimiento' }).click();
  const createDialog = page.getByRole('dialog', { name: 'Nuevo seguimiento de importación' });
  for (const [width, height] of [[1366, 768], [1920, 1080], [2560, 1440], [390, 844]]) {
    await page.setViewportSize({ width, height });
    const dialogBox = await createDialog.boundingBox();
    expect(dialogBox?.width).toBeGreaterThan(width * 0.8);
    await expect(page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).resolves.toBe(true);
  }
  await page.setViewportSize({ width: 1366, height: 768 });
  await createDialog.getByLabel('Referencia de transporte').fill('BL-EXP-2026-101');
  await createDialog.getByLabel('Transportista').fill('Transporte oceánico demo');
  await createDialog.getByLabel('Arribo estimado').fill('2027-01-15');
  await createDialog.getByRole('checkbox', { name: /OC-0601/ }).check();
  await createDialog.getByRole('button', { name: 'Siguiente' }).click();
  await expect(createDialog.getByText('Página 2 de 2 · 26 órdenes')).toBeVisible();
  await createDialog.getByRole('checkbox', { name: /OC-0602/ }).check();
  await createDialog.getByLabel('Buscar órdenes y proveedores').fill('OC-0602');
  await expect(createDialog.getByText('Página 1 de 1 · 1 órdenes')).toBeVisible();
  await expect(createDialog.getByRole('checkbox', { name: /OC-0602/ })).toBeChecked();
  await createDialog.getByRole('button', { name: 'Registrar seguimiento' }).click();
  const detailDialog = page.getByRole('dialog', { name: 'BL-EXP-2026-101' });
  await expect(detailDialog).toBeVisible();
  for (const [width, height] of [[1366, 768], [1920, 1080], [2560, 1440], [390, 844]]) {
    await page.setViewportSize({ width, height });
    const dialogBox = await detailDialog.boundingBox();
    expect(dialogBox?.width).toBeGreaterThan(width * 0.8);
    await expect(page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).resolves.toBe(true);
  }
  await page.setViewportSize({ width: 1366, height: 768 });
  await expect(detailDialog.getByText('Sin documentos adjuntos al expediente.')).toBeVisible();
  await detailDialog.getByLabel('Tipo de documento').selectOption('lista_empaque');
  await detailDialog.getByLabel('Adjuntar documento al expediente').setInputFiles({ name: 'lista-empaque.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 fixture') });
  await expect(detailDialog.getByText('lista-empaque.pdf')).toBeVisible();
  expect(state.shipmentDocumentUpload.contentType).toContain('multipart/form-data; boundary=');
  expect(state.shipmentDocumentUpload.body).toContain('tipo_documento');
  expect(state.shipmentDocumentUpload.body).toContain('lista_empaque');
  expect(state.shipmentDocumentUpload.body).not.toContain('empresa_id');
  const descargaDocumentoExpediente = page.waitForEvent('download');
  await detailDialog.getByRole('button', { name: 'Descargar' }).first().click();
  expect((await descargaDocumentoExpediente).suggestedFilename()).toBe('lista-empaque.pdf');
  await detailDialog.getByLabel('Concepto').fill('Flete internacional de referencia');
  await detailDialog.getByLabel('Referencia de soporte').fill('COT-FLETE-01');
  await detailDialog.getByLabel('Fecha de referencia').fill('2026-12-21');
  await detailDialog.locator('.importacion-preliminar-form select').first().selectOption('USD');
  await detailDialog.getByLabel('Distribuir el importe por').selectOption('peso');
  await detailDialog.getByLabel('Importe referencial').fill('125.50');
  await detailDialog.getByRole('button', { name: 'Registrar referencia' }).click();
  await expect(detailDialog.getByText('Flete internacional de referencia')).toBeVisible();
  expect(state.expensePayload).toMatchObject({ concepto: 'Flete internacional de referencia', referencia_documental: 'COT-FLETE-01', moneda: 'USD', importe_referencial: '125.50', base_distribucion: 'peso' });
  await expect(detailDialog.getByText(/2\.500000000000 kg/)).toBeVisible();
  expect(state.expensePayload).not.toHaveProperty('empresa_id');
  expect(state.expensePayload.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  await detailDialog.getByRole('button', { name: 'Guardar nueva simulación' }).click();
  await expect(detailDialog.getByText('Versión 1', { exact: true })).toBeVisible();
  await detailDialog.getByText('Versión 1', { exact: true }).click();
  await expect(detailDialog.getByRole('table', { name: /Líneas de recepción y costos importados de la versión 1/ })).toContainText('USD 125.50');
  expect(state.liquidationPayload).toMatchObject({ clave_idempotencia: expect.stringMatching(/^[0-9a-f-]{36}$/i) });
  expect(state.liquidationPayload).not.toHaveProperty('empresa_id');
  await detailDialog.getByText('Documentos adjuntos', { exact: true }).click();
  await expect(detailDialog.getByText('Sin documentos adjuntos.')).toBeVisible();
  await detailDialog.getByLabel('Adjuntar soporte').setInputFiles({ name: 'factura-flete.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 fixture') });
  await expect(detailDialog.getByText('factura-flete.pdf (1 KB)')).toBeVisible();
  expect(state.expenseDocumentUpload.contentType).toContain('multipart/form-data; boundary=');
  expect(state.expenseDocumentUpload.body).toContain('factura-flete.pdf');
  expect(state.expenseDocumentUpload.body).not.toContain('empresa_id');
  const descargaDocumento = page.waitForEvent('download');
  await detailDialog.getByRole('button', { name: 'Descargar' }).last().click();
  expect((await descargaDocumento).suggestedFilename()).toBe('factura-flete.pdf');
  const tablaResumen = detailDialog.getByRole('table', { name: /Resumen de gastos de importación por moneda/ });
  await expect(tablaResumen).toContainText('125.50');
  await expect(tablaResumen).toContainText('Completa');
  const descargaResumen = page.waitForEvent('download');
  await detailDialog.getByRole('button', { name: 'Exportar resumen CSV' }).click();
  expect((await descargaResumen).suggestedFilename()).toBe('gastos_importacion_preliminares_801.csv');
  expect(state.expenseSummaryRequests.length).toBeGreaterThanOrEqual(1);
  expect(state.expenseSummaryRequests.every((url) => !url.searchParams.has('empresa_id'))).toBe(true);
  expect(state.expenseSummaryExports).toHaveLength(1);
  expect(state.expenseSummaryExports[0].searchParams.has('empresa_id')).toBe(false);

  expect(state.createPayload).not.toHaveProperty('empresa_id');
  expect(state.createPayload.ordenes_compra_ids).toEqual([purchase.id, secondPurchase.id]);
  expect(state.orderRequests.some(({ page }) => page === 2)).toBe(true);
  expect(state.orderRequests.some(({ buscar }) => buscar === 'OC-0602')).toBe(true);
  expect(state.orderRequests.filter(({ estado }) => ['aprobada', 'recepcion_parcial'].includes(estado)).every(({ porPagina }) => porPagina === '25')).toBe(true);
  expect(state.createPayload.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);

  await page.getByRole('button', { name: 'Agregar evento' }).click();
  const eventDialog = page.getByRole('dialog', { name: 'Agregar evento de tránsito' });
  await eventDialog.getByLabel('Nuevo estado (opcional)').selectOption('en_transito');
  await eventDialog.getByLabel('Nota operativa (opcional)').fill('Salida confirmada por el transportista.');
  await eventDialog.getByRole('button', { name: 'Agregar al historial' }).click();
  await expect(page.getByText('Salida confirmada por el transportista.')).toBeVisible();
  expect(state.eventPayload).not.toHaveProperty('empresa_id');

  await page.getByRole('button', { name: 'Vincular recepciones' }).click();
  const receiptDialog = page.getByRole('dialog', { name: 'Vincular recepciones' });
  await receiptDialog.getByRole('checkbox', { name: /REC-0711/ }).check();
  await receiptDialog.getByRole('button', { name: 'Vincular recepciones' }).click();
  await expect(page.getByText('REC-0711', { exact: true }).last()).toBeVisible();
  expect(state.receiptPayload).toMatchObject({ recepcion_compra_ids: [711] });
  expect(state.receiptPayload).not.toHaveProperty('empresa_id');
  await detailDialog.getByRole('button', { name: 'Cerrar' }).click();
  await page.getByLabel('Buscar seguimiento').fill('BL-EXP-2026');
  await page.getByLabel('Filtrar seguimientos por estado').selectOption('planificado');
  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar CSV' }).click();
  expect((await descarga).suggestedFilename()).toBe('seguimientos_importacion.csv');
  expect(state.exportUrl.searchParams.get('buscar')).toBe('BL-EXP-2026');
  expect(state.exportUrl.searchParams.get('estado')).toBe('planificado');
});
