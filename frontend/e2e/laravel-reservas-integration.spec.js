import { expect, test } from '@playwright/test';
import process from 'node:process';
import { navegarA } from './navegacion-erp.js';

test.afterEach(async ({ page }) => {
  const cerrarSesion = page.getByRole('button', { name: /Cerrar sesi/ });

  try {
    if (!(await cerrarSesion.isVisible())) return;
    const respuestaCierre = page.waitForResponse((respuesta) => {
      const url = new URL(respuesta.url());
      return url.pathname === '/api/auth/logout' && respuesta.request().method() === 'POST';
    }, { timeout: 5000 }).catch(() => null);
    await cerrarSesion.click({ timeout: 5000 });
    await respuestaCierre;
  } catch {
    // Preserve the original test failure when the UI/API is already unavailable.
  }
});

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_BASE || 'http://127.0.0.1:8000/api';

test('reservas: React registra, Laravel valida y MariaDB conserva la disponibilidad', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreEmpresa = `Empresa reservas E2E ${suffix}`;
  const correo = `reservas-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const digitos = String(Date.now()).slice(-9);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador reservas ${suffix}`);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel('Número de documento').fill(`20${digitos}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data, status = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data });
    expect(response.status(), path).toBe(status);
    return response;
  };
  const getJson = async (path, status = 200) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(status);
    return response.json();
  };

  const tercero = await post('/terceros', {
    tipo_documento: '6',
    numero_documento: `20${String(Number(digitos) + 1).padStart(9, '0').slice(-9)}`,
    razon_social: `Cliente reservas E2E ${suffix}`,
    es_cliente: true,
  }).then((response) => response.json());
  const unidad = await post('/unidades-medida', {
    codigo: `UR${suffix.replace(/\D/g, '').slice(-12)}`,
    descripcion: 'Unidad de reserva E2E',
    simbolo: 'und',
  }).then((response) => response.json());
  const producto = await post('/productos', {
    codigo: `RS${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Producto reservas E2E ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
    controla_lotes: true,
    controla_vencimientos: true,
  }).then((response) => response.json());
  const almacen = await post('/almacenes', {
    codigo: `AL${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Almacén reservas E2E ${suffix}`,
  }).then((response) => response.json());

  const codigoLoteFefo = `LOTE-FEFO-${suffix}`;
  await post('/inventario/saldos-iniciales', {
    almacen_id: almacen.almacen.id,
    producto_id: producto.producto.id,
    cantidad: '10.000000',
    costo_unitario: '4.0000000000',
    referencia: `RESERVAS-E2E-${suffix}`,
    lotes: [
      { codigo_lote: codigoLoteFefo, cantidad: '4.000000', fecha_vencimiento: new Date(Date.now() + 90 * 86_400_000).toISOString().slice(0, 10) },
      { codigo_lote: `LOTE-POSTERIOR-${suffix}`, cantidad: '6.000000', fecha_vencimiento: new Date(Date.now() + 180 * 86_400_000).toISOString().slice(0, 10) },
    ],
  });

  const pedidoRespuesta = await post('/ventas', {
    tercero_id: tercero.tercero.id,
    fecha: new Date().toISOString().slice(0, 10),
    condicion_pago: 'contado',
    detalles: [{ producto_id: producto.producto.id, cantidad: '5.000000' }],
  }).then((response) => response.json());
  const pedido = pedidoRespuesta.pedido;
  await post(`/ventas/${pedido.id}/aprobar`, {}, 200);

  await navegarA(page, /Ventas/);
  await expect(page.getByRole('heading', { name: 'Pedidos de venta' })).toBeVisible();
  await page.getByPlaceholder('Buscar registros…').fill(pedido.numero);
  const fila = page.getByRole('row').filter({ hasText: pedido.numero });
  await expect(fila).toBeVisible({ timeout: 20_000 });
  await fila.getByRole('button', { name: `Ver detalle de Pedido ${pedido.numero}` }).click();

  const detalle = page.getByRole('dialog').last();
  await expect(detalle.getByRole('heading', { name: pedido.numero })).toBeVisible();
  const formulario = detalle.locator('.reservation-create-form');
  await formulario.getByLabel(new RegExp(`Almacén para reservar ${producto.producto.nombre}`)).selectOption(String(almacen.almacen.id));
  await formulario.getByLabel(new RegExp(`Cantidad a reservar de ${producto.producto.nombre}`)).fill('3.000000');

  const respuestaReserva = page.waitForResponse((response) => (
    response.url().endsWith(`/api/ventas/${pedido.id}/detalles/${pedido.detalles[0].id}/reservas`)
    && response.request().method() === 'POST'
  ));
  await formulario.getByRole('button', { name: 'Registrar reserva' }).click();
  expect((await respuestaReserva).status()).toBe(201);
  const panel = detalle.locator('section[aria-labelledby="reservas-pedido-title"]');
  await expect(panel.getByRole('cell', { name: '3', exact: true })).toHaveCount(2);

  const reservas = await getJson(`/ventas/${pedido.id}/reservas`);
  expect(reservas.reservas.data).toHaveLength(1);
  expect(reservas.reservas.data[0].cantidad_reservada).toBe('3.000000');
  expect(reservas.reservas.data[0].asignaciones).toHaveLength(1);
  expect(reservas.reservas.data[0].asignaciones[0].lote.codigo_lote).toBe(codigoLoteFefo);
  expect(reservas.disponibilidades[0].cantidad_disponible).toBe('7.000000');

  await detalle.getByRole('button', { name: 'Actualizar reservas' }).click();
  await panel.getByText('Ver lotes y series').click();
  const identidadesRetenidas = panel.getByRole('list', { name: /Identidades retenidas en la reserva/ });
  const lotesRetenidos = identidadesRetenidas.locator(':scope > li');
  await expect(lotesRetenidos).toHaveCount(1);
  await expect(lotesRetenidos.first()).toContainText(`Lote ${codigoLoteFefo}`);

  const despachoRespuesta = await post(`/ventas/${pedido.id}/despachos`, {
    almacen_id: almacen.almacen.id,
    fecha: new Date().toISOString().slice(0, 10),
    numero: `DESP-RESERVA-${suffix}`,
    detalles: [{ detalle_id: pedido.detalles[0].id, cantidad: '2.000000' }],
  });
  expect(despachoRespuesta.status()).toBe(201);
  const reservasTrasDespacho = await getJson(`/ventas/${pedido.id}/reservas`);
  expect(reservasTrasDespacho.reservas.data[0].cantidad_reservada).toBe('3.000000');
  expect(reservasTrasDespacho.reservas.data[0].cantidad_consumida).toBe('2.000000');
  expect(reservasTrasDespacho.disponibilidades[0].cantidad_disponible).toBe('7.000000');
  expect(reservasTrasDespacho.reservas.data[0].eventos.some((evento) => (
    evento.tipo === 'consumida' && evento.asignaciones.some((asignacion) => asignacion.lote.codigo_lote === codigoLoteFefo)
  ))).toBe(true);
  await detalle.getByRole('button', { name: 'Actualizar reservas' }).click();
  await panel.getByText('Ver lotes y series').click();
  await expect(panel.getByText(/consumido 2/)).toBeVisible();

  const salidaExcesiva = await request.post(`${apiBase}/inventario/salidas`, {
    headers,
    data: {
      almacen_id: almacen.almacen.id,
      producto_id: producto.producto.id,
      cantidad: '8.000000',
      referencia: `SALIDA-RESERVA-E2E-${suffix}`,
      observacion: 'Prueba de disponibilidad protegida por reserva.',
    },
  });
  expect(salidaExcesiva.status()).toBe(409);
  const existencias = await getJson(`/inventario/existencias?almacen_id=${almacen.almacen.id}&producto_id=${producto.producto.id}`);
  expect(existencias.existencias.data[0].cantidad).toBe('8.000000');
});

test('traslados: React registra y consulta la operación en Laravel y MariaDB', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreEmpresa = `Empresa traslado E2E ${suffix}`;
  const correo = `traslado-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const digitos = String(Date.now()).slice(-9);

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesión/ })).toBeVisible();
  await page.getByRole('button', { name: /Crea una cuenta/ }).click();
  await page.getByLabel('Nombre completo').fill(`Operador traslados ${suffix}`);
  await page.getByLabel('Correo electrónico').fill(correo);
  await page.locator('input[type="password"]').nth(0).fill(contrasena);
  await page.locator('input[type="password"]').nth(1).fill(contrasena);
  await page.getByRole('button', { name: /Crear cuenta/ }).click();
  await expect(page.getByRole('heading', { name: 'Registra tu empresa' })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Razón social').fill(nombreEmpresa);
  await page.getByLabel('Nombre comercial').fill(nombreEmpresa);
  await page.getByLabel('Número de documento').fill(`20${digitos}`);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const post = async (path, data) => {
    const response = await request.post(`${apiBase}${path}`, { headers, data });
    expect(response.status(), path).toBe(201);
    return response.json();
  };
  const getJson = async (path, status = 200) => {
    const response = await request.get(`${apiBase}${path}`, { headers });
    expect(response.status(), path).toBe(status);
    return response.json();
  };
  const unidad = await post('/unidades-medida', {
    codigo: `TU${suffix.replace(/\D/g, '').slice(-12)}`,
    descripcion: 'Unidad de traslado E2E',
    simbolo: 'und',
  });
  const producto = await post('/productos', {
    codigo: `TP${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Producto traslado ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
  });
  const almacenOrigen = await post('/almacenes', {
    codigo: `TO${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Origen traslado ${suffix}`,
  });
  const almacenDestino = await post('/almacenes', {
    codigo: `TD${suffix.replace(/\D/g, '').slice(-12)}`,
    nombre: `Destino traslado ${suffix}`,
  });
  await post('/inventario/saldos-iniciales', {
    almacen_id: almacenOrigen.almacen.id,
    producto_id: producto.producto.id,
    cantidad: '5.000000',
    costo_unitario: '4.2500000000',
    referencia: `SALDO-TRASLADO-${suffix}`,
  });

  let cargaTraslado;
  page.on('request', (solicitud) => {
    if (solicitud.url().endsWith('/api/inventario/transferencias') && solicitud.method() === 'POST') {
      cargaTraslado = solicitud.postDataJSON();
    }
  });
  await page.evaluate(() => { window.location.hash = '#/almacenes/traslados'; });
  await expect(page.getByRole('heading', { name: 'Traslados entre almacenes', exact: true })).toBeVisible({ timeout: 20_000 });
  await page.getByLabel('Almacén de origen', { exact: true }).selectOption(String(almacenOrigen.almacen.id));
  await page.getByLabel('Almacén de destino', { exact: true }).selectOption(String(almacenDestino.almacen.id));
  const formularioInmediato = page.locator('.inventory-transfer-form-card');
  await expect(formularioInmediato).toBeVisible();
  await formularioInmediato.getByRole('searchbox', { name: 'Buscar producto inventariable' }).fill(producto.producto.codigo);
  await expect(page.locator('#traslado-producto').locator(`option[value="${producto.producto.id}"]`)).toBeAttached();
  await page.locator('#traslado-producto').selectOption(String(producto.producto.id));
  await page.getByLabel(/Cantidad/).fill('2.000000');
  await page.getByLabel('Referencia', { exact: true }).fill(`TRASLADO-REAL-${suffix}`);
  await page.getByRole('button', { name: 'Registrar traslado', exact: true }).click();
  await expect(page.getByText(`TRASLADO-REAL-${suffix}`, { exact: true })).toBeVisible({ timeout: 30_000 });
  expect(cargaTraslado).toMatchObject({
    almacen_origen_id: String(almacenOrigen.almacen.id),
    almacen_destino_id: String(almacenDestino.almacen.id),
    producto_id: String(producto.producto.id),
  });
  expect(cargaTraslado.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(cargaTraslado).not.toHaveProperty('empresa_id');

  const repetida = await request.post(`${apiBase}/inventario/transferencias`, { headers, data: cargaTraslado });
  expect(repetida.status()).toBe(200);
  expect((await repetida.json()).repetida).toBe(true);
  const historial = await request.get(`${apiBase}/inventario/transferencias?buscar=TRASLADO-REAL-${suffix}`, { headers });
  expect(historial.status()).toBe(200);
  const listado = await historial.json();
  expect(listado.transferencias.data).toHaveLength(1);
  expect(listado.transferencias.data[0].tipo).toBe('transferencia');
  expect(listado.transferencias.data[0].movimientos).toHaveLength(2);

  await page.getByRole('button', { name: 'En tránsito' }).click();
  await expect(page.getByRole('heading', { name: 'Traslados en tránsito' })).toBeVisible();
  await page.getByLabel('Almacén de origen', { exact: true }).selectOption(String(almacenOrigen.almacen.id));
  await page.getByLabel('Almacén de destino', { exact: true }).selectOption(String(almacenDestino.almacen.id));
  const formularioEnTransito = page.locator('.inventory-transfer-form-card');
  await expect(formularioEnTransito).toBeVisible();
  await formularioEnTransito.getByRole('searchbox', { name: 'Buscar producto inventariable' }).fill(producto.producto.codigo);
  await expect(page.locator('#transito-producto').locator(`option[value="${producto.producto.id}"]`)).toBeAttached();
  await page.locator('#transito-producto').selectOption(String(producto.producto.id));
  await page.getByLabel('Cantidad a enviar').fill('2.000000');
  await page.getByLabel('Referencia', { exact: true }).fill(`TRANSITO-REAL-${suffix}`);
  await page.getByRole('button', { name: 'Enviar a tránsito', exact: true }).click();

  const filaTransito = page.getByRole('row').filter({ hasText: `TRANSITO-REAL-${suffix}` });
  await expect(filaTransito).toBeVisible({ timeout: 30_000 });
  await expect(filaTransito.locator('td').nth(4)).toHaveText('en transito');
  await expect(filaTransito.locator('td').nth(6)).toHaveText('0.000000');
  await expect(filaTransito.locator('td').nth(7)).toHaveText('2.000000');

  await page.getByLabel('Estado del traslado', { exact: true }).selectOption('en_transito');
  await page.locator('#filtro-traslado-almacen').selectOption(String(almacenOrigen.almacen.id));
  await page.locator('#filtro-traslado-producto').selectOption(String(producto.producto.id));
  await page.getByLabel('Buscar referencia, producto o almacén').fill(`TRANSITO-REAL-${suffix}`);
  const respuestaFiltros = page.waitForResponse((response) => (
    response.url().includes('/api/inventario/transferencias-en-transito?')
    && response.url().includes('estado=en_transito')
    && response.url().includes(`almacen_id=${almacenOrigen.almacen.id}`)
    && response.url().includes(`producto_id=${producto.producto.id}`)
    && response.url().includes(encodeURIComponent(`TRANSITO-REAL-${suffix}`))
  ));
  await page.getByRole('button', { name: 'Aplicar filtros' }).click();
  expect((await respuestaFiltros).status()).toBe(200);
  await expect(filaTransito).toBeVisible();

  const respuestaExportacion = page.waitForResponse((response) => (
    response.url().includes('/api/inventario/transferencias-en-transito/exportar?')
    && response.url().includes('estado=en_transito')
    && response.url().includes(`almacen_id=${almacenOrigen.almacen.id}`)
    && response.url().includes(`producto_id=${producto.producto.id}`)
    && response.url().includes(encodeURIComponent(`TRANSITO-REAL-${suffix}`))
  ));
  const descargaTraslados = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar CSV completo' }).click();
  const respuestaCsv = await respuestaExportacion;
  expect(respuestaCsv.status()).toBe(200);
  expect(await respuestaCsv.headerValue('content-type')).toContain('text/csv');
  expect((await respuestaCsv.text())).toContain(`TRANSITO-REAL-${suffix}`);
  expect((await descargaTraslados).suggestedFilename()).toMatch(/^traslados_en_transito_\d{4}-\d{2}-\d{2}\.csv$/);

  const reporteAntesDeRecibir = await getJson('/reportes/inventario?pagina_transito=1&por_pagina=100');
  const posicionEnTransito = reporteAntesDeRecibir.reporte.transito.datos.find((item) => item.referencia === `TRANSITO-REAL-${suffix}`);
  expect(posicionEnTransito?.cantidad_pendiente).toBe('2.000000');
  expect(posicionEnTransito?.valoracion_moneda_base).toBe('8.5000000000');

  const destinoAntesDeRecibir = await getJson(`/inventario/existencias?almacen_id=${almacenDestino.almacen.id}&producto_id=${producto.producto.id}`);
  expect(destinoAntesDeRecibir.existencias.data[0].cantidad).toBe('2.000000');

  await page.getByLabel('Estado del traslado', { exact: true }).selectOption('');
  await page.getByRole('button', { name: 'Aplicar filtros' }).click();
  await expect(filaTransito).toBeVisible();
  await filaTransito.getByRole('button', { name: 'Registrar recepción' }).click();
  await filaTransito.getByLabel('Cantidad recibida').fill('1.000000');
  await filaTransito.getByRole('button', { name: 'Confirmar recepción' }).click();
  await expect(filaTransito.locator('td').nth(4)).toHaveText('recibido parcial');
  await expect(filaTransito.locator('td').nth(6)).toHaveText('1.000000');
  await expect(filaTransito.locator('td').nth(7)).toHaveText('1.000000');

  await filaTransito.getByRole('button', { name: 'Registrar recepción' }).click();
  await filaTransito.getByLabel('Cantidad recibida').fill('1.000000');
  await filaTransito.getByRole('button', { name: 'Confirmar recepción' }).click();
  await expect(filaTransito.locator('td').nth(4)).toHaveText('recibido');
  await expect(filaTransito.locator('td').nth(6)).toHaveText('2.000000');
  await expect(filaTransito.locator('td').nth(7)).toHaveText('0.000000');

  const trasladosEnTransito = await getJson(`/inventario/transferencias-en-transito?buscar=TRANSITO-REAL-${suffix}`);
  expect(trasladosEnTransito.traslados.data).toHaveLength(1);
  expect(trasladosEnTransito.traslados.data[0].recepciones).toHaveLength(2);
  const reporteDespuesDeRecibir = await getJson('/reportes/inventario?pagina_transito=1&por_pagina=100');
  expect(reporteDespuesDeRecibir.reporte.transito.total).toBe(reporteAntesDeRecibir.reporte.transito.total - 1);
});
