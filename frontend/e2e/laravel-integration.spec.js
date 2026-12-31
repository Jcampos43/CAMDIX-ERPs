import { expect, test } from '@playwright/test';
import { mostrarEnlaceNavegacion, navegarA } from './navegacion-erp.js';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api';

async function elegirOpcionRemota(page, label, searchTerm) {
  const selector = page.getByRole('combobox', { name: label, exact: true });
  await selector.fill(searchTerm);
  await expect(page.getByRole('option').first()).toBeVisible();
  await selector.press('ArrowDown');
  await selector.press('Enter');
}

test('integración real Laravel recorre onboarding, compras, ventas, obligaciones, tesorería y conciliación', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere el servidor Laravel conectado al esquema MariaDB aislado autorizado.');
  test.setTimeout(600_000);
  page.setDefaultTimeout(30_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreUsuario = 'Usuario E2E';
  const correo = `e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Seguro`;
  const nombreEmpresa = `Empresa E2E ${suffix}`;
  const numeroDocumento = `20${String(Date.now()).slice(-9)}`;
  const respuestasPermisosEfectivos = [];
  page.on('response', (respuesta) => {
    if (new URL(respuesta.url()).pathname === '/api/permisos/efectivos') {
      respuestasPermisosEfectivos.push(respuesta.status());
    }
  });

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
  await expect(page.getByRole('heading', { name: `Hola, ${nombreUsuario.split(' ')[0]}` })).toBeVisible({ timeout: 30_000 });
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa);
  await expect(await mostrarEnlaceNavegacion(page, /Conciliación bancaria/)).toBeVisible();

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const authorization = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const enviarJson = async (ruta, datos, estado = 201) => {
    const respuesta = await request.post(`${apiBase}${ruta}`, { headers: authorization, data: datos });
    expect(respuesta.status(), ruta).toBe(estado);
    return respuesta.json();
  };
  const consultarJson = async (ruta) => {
    const respuesta = await request.get(`${apiBase}${ruta}`, { headers: authorization });
    expect(respuesta.status(), ruta).toBe(200);
    expect(respuesta.headers()['content-type'] ?? '', `${ruta} content type`).toContain('application/json');
    return respuesta.json();
  };
  const codigoCuenta = `E2E-${suffix}`;
  const crearCuenta = await request.post(`${apiBase}/cuentas-bancarias`, {
    headers: authorization,
    data: {
      codigo: codigoCuenta,
      nombre: 'Cuenta integración E2E',
      entidad_financiera: 'Banco de pruebas',
      moneda: 'PEN',
    },
  });
  expect(crearCuenta.status()).toBe(201);
  const cuentaId = (await crearCuenta.json()).cuenta_bancaria.id;

  const ahora = new Date();
  const fecha = `${ahora.getFullYear()}-${String(ahora.getMonth() + 1).padStart(2, '0')}-${String(ahora.getDate()).padStart(2, '0')}`;
  const ingreso = await request.post(`${apiBase}/tesoreria/movimientos/ingresos`, {
    headers: authorization,
    data: {
      origen_tipo: 'banco',
      cuenta_bancaria_id: cuentaId,
      fecha,
      tipo_cambio: '1',
      importe: '37.25',
      clave_idempotencia: `e2e-ingreso-${suffix}`,
      descripcion: 'Depósito para integración Playwright con Laravel.',
    },
  });
  expect(ingreso.status()).toBe(201);

  const cuentaUsd = await enviarJson('/cuentas-bancarias', {
    codigo: `USD-${suffix}`,
    nombre: 'Cuenta USD de integración',
    entidad_financiera: 'Banco de pruebas',
    moneda: 'USD',
  });
  await enviarJson('/tesoreria/movimientos/ingresos', {
    origen_tipo: 'banco',
    cuenta_bancaria_id: cuentaUsd.cuenta_bancaria.id,
    fecha,
    tipo_cambio: '3.50',
    importe: '10.00',
    clave_idempotencia: `e2e-ingreso-usd-${suffix}`,
    descripcion: 'Depósito USD para verificar saldos multimoneda del dashboard.',
  });

  await page.reload();
  await expect(page.getByRole('heading', { name: new RegExp(`Hola, ${nombreUsuario.split(' ')[0]}`) })).toBeVisible({ timeout: 30_000 });

  await navegarA(page, /Conciliación bancaria/);
  await expect(page.getByRole('heading', { name: 'Conciliación bancaria' })).toBeVisible({ timeout: 30_000 });
  await page.getByRole('button', { name: 'Nuevo extracto' }).click();
  await page.getByLabel('Cuenta bancaria', { exact: true }).selectOption(String(cuentaId));
  await page.getByLabel('Desde').fill(fecha);
  await page.getByLabel('Hasta').fill(fecha);
  await page.getByLabel('Saldo inicial').fill('0.00');
  await page.getByLabel('Saldo final del banco').fill('37.25');
  await page.getByLabel('Fecha de línea 1').fill(fecha);
  await page.getByLabel('Importe de línea 1').fill('37.25');
  await page.getByLabel('Referencia de línea 1').fill(`E2E-${suffix}`);
  await page.getByLabel('Descripción de línea 1').fill('Depósito de integración');
  await expect(page.locator('.bank-statement-balance')).toContainText('Coincide con el saldo bancario');
  await page.getByRole('button', { name: 'Registrar extracto' }).click();

  await expect(page.getByRole('heading', { name: `${fecha} al ${fecha}` })).toBeVisible({ timeout: 20_000 });
  await page.getByRole('button', { name: /^Buscar coincidencias para l[ií]nea de extracto/ }).click();
  await expect(page.getByText('Depósito para integración Playwright con Laravel.')).toBeVisible({ timeout: 15_000 });
  await page.getByRole('button', { name: /^Conciliar movimiento/ }).click();
  await expect(page.getByText('Conciliado')).toBeVisible();
  await page.locator('.bank-reconciliation-footer').getByRole('button', { name: 'Cerrar extracto' }).click();
  await expect(page.getByText('Cerrado', { exact: true })).toBeVisible();

  const sufijoCodigo = suffix.replace(/\D/g, '').slice(-12);
  const digitosProveedor = `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-9);
  const digitosCliente = `${Date.now() + 1}${Math.floor(Math.random() * 1_000_000)}`.slice(-9);
  const proveedor = await enviarJson('/terceros', {
    tipo_documento: '6',
    numero_documento: `20${digitosProveedor}`,
    razon_social: `Proveedor E2E ${sufijoCodigo}`,
    es_proveedor: true,
  });
  const cliente = await enviarJson('/terceros', {
    tipo_documento: '6',
    numero_documento: `20${digitosCliente}`,
    razon_social: `Cliente E2E ${sufijoCodigo}`,
    es_cliente: true,
  });
  const unidad = await enviarJson('/unidades-medida', {
    codigo: `UND${sufijoCodigo}`,
    descripcion: 'Unidad de integración',
    simbolo: 'und',
  });
  const producto = await enviarJson('/productos', {
    codigo: `SKU${sufijoCodigo}`,
    nombre: `Producto E2E ${sufijoCodigo}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    precio_compra_referencial: '4.00',
    controla_existencias: true,
  });
  const almacen = await enviarJson('/almacenes', {
    codigo: `ALM${sufijoCodigo}`,
    nombre: `Almacén E2E ${sufijoCodigo}`,
  });

  const numeroOrden = `OC${sufijoCodigo}`;
  await navegarA(page, /Compras/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  await expect(page.getByRole('heading', { name: 'Crear en órdenes y recepciones' })).toBeVisible();
  await page.getByLabel('Número de orden').fill(numeroOrden);
  await elegirOpcionRemota(page, 'Proveedor', proveedor.tercero.razon_social);
  await page.getByLabel('Fecha').fill(fecha);
  await elegirOpcionRemota(page, 'Producto de la línea 1', producto.producto.nombre);
  await page.getByLabel('Cantidad de la línea 1').fill('3');
  await page.getByLabel('Precio unitario').fill('4.00');
  await page.getByRole('button', { name: 'Guardar registro' }).click();
  let filaCompra = page.getByRole('row').filter({ hasText: numeroOrden });
  await expect(filaCompra).toBeVisible();
  page.once('dialog', (dialog) => dialog.accept());
  await filaCompra.getByRole('button', { name: `Aprobar Orden ${numeroOrden}` }).click();
  await expect(filaCompra.getByText('aprobada')).toBeVisible();
  await filaCompra.getByRole('button', { name: `Registrar recepción de Orden ${numeroOrden}` }).click();
  await expect(page.getByRole('heading', { name: 'Registrar recepción' })).toBeVisible();
  await page.getByLabel('Almacén de destino', { exact: true }).selectOption(String(almacen.almacen.id));
  await page.getByLabel(`Cantidad Producto E2E ${sufijoCodigo}`).fill('3');
  await page.getByLabel(`Costo Producto E2E ${sufijoCodigo}`).fill('4.00');
  await page.getByRole('button', { name: 'Registrar recepción', exact: true }).click();
  const confirmacionRecepcion = page.getByRole('dialog');
  await expect(confirmacionRecepcion.getByRole('heading', { name: 'Recepción confirmada' })).toBeVisible();
  await confirmacionRecepcion.locator('.movement-trace-results').getByRole('button', { name: 'Cerrar' }).click();
  await expect(page.getByRole('heading', { name: 'Órdenes de compra' })).toBeVisible();
  filaCompra = page.getByRole('row').filter({ hasText: numeroOrden });
  await expect(filaCompra.getByText('recibida')).toBeVisible();
  const comprasEncontradas = await consultarJson(`/compras?buscar=${encodeURIComponent(numeroOrden)}&por_pagina=10`);
  const compraId = comprasEncontradas.compras.data.find((item) => item.numero === numeroOrden)?.id;
  expect(compraId).toBeTruthy();
  const recepcionesOrden = await consultarJson(`/compras/${compraId}/recepciones`);
  const recepcionImportada = recepcionesOrden.recepciones.data[0];
  expect(recepcionImportada?.id).toBeTruthy();
  const embarqueImportacion = (await enviarJson('/compras/embarques', {
    clave_idempotencia: crypto.randomUUID(),
    referencia_transporte: `BL-E2E-${sufijoCodigo}`,
    transportista: 'Transportista ficticio E2E',
    ordenes_compra_ids: [compraId],
  })).seguimiento_importacion;
  await enviarJson(`/compras/embarques/${embarqueImportacion.id}/recepciones`, {
    clave_idempotencia: crypto.randomUUID(),
    recepcion_compra_ids: [recepcionImportada.id],
  });
  const gastoDistribuido = await enviarJson(`/compras/embarques/${embarqueImportacion.id}/gastos-preliminares`, {
    clave_idempotencia: crypto.randomUUID(),
    concepto: 'Gasto logístico de prueba',
    referencia_documental: `REF-${sufijoCodigo}`,
    fecha_referencia: fecha,
    moneda: 'PEN',
    importe_referencial: '3.00',
    base_distribucion: 'valor',
  });
  const gastoImportacion = gastoDistribuido.gasto_importacion_preliminar;
  expect(gastoImportacion.base_distribucion).toBe('valor');
  expect(gastoImportacion.distribuciones).toHaveLength(1);
  expect(gastoImportacion.distribuciones[0].base_valor_referencial).toBe('12.0000000000');
  expect(gastoImportacion.distribuciones[0].importe_referencial_distribuido).toBe('3.00');
  expect(gastoImportacion.costo_capitalizado).toBe(false);
  const resumenGasto = await consultarJson(`/compras/embarques/${embarqueImportacion.id}/gastos-preliminares/resumen`);
  expect(resumenGasto.resumen_gastos_importacion_preliminares.monedas[0].importe_distribuido).toBe('3.00');
  const simulacionImportacion = await enviarJson(`/compras/embarques/${embarqueImportacion.id}/liquidaciones-preliminares/simular`, {
    clave_idempotencia: crypto.randomUUID(),
  });
  expect(simulacionImportacion.liquidacion_importacion_preliminar.version).toBe(1);
  expect(simulacionImportacion.liquidacion_importacion_preliminar.estado).toBe('completa_preliminar');
  expect(simulacionImportacion.liquidacion_importacion_preliminar.capitalizacion_inventario_habilitada).toBe(false);
  expect(simulacionImportacion.liquidacion_importacion_preliminar.cuenta_por_pagar_creada).toBe(false);
  expect(simulacionImportacion.liquidacion_importacion_preliminar.asiento_generado).toBe(false);
  const liquidacionesImportacion = await consultarJson(`/compras/embarques/${embarqueImportacion.id}/liquidaciones-preliminares`);
  expect(liquidacionesImportacion.liquidaciones_importacion_preliminares.data).toHaveLength(1);

  await filaCompra.getByRole('button', { name: `Ver detalle de Orden ${numeroOrden}` }).click();
  const detalleCompra = page.getByRole('dialog').last();
  await expect(detalleCompra.getByRole('heading', { name: numeroOrden })).toBeVisible();
  const recepcionParaDevolver = detalleCompra.locator('.return-origin-card');
  await expect(recepcionParaDevolver.getByRole('button', { name: 'Registrar devolución' })).toBeVisible();
  await recepcionParaDevolver.getByRole('button', { name: 'Registrar devolución' }).click();
  await recepcionParaDevolver.getByLabel(`Cantidad a devolver de Producto E2E ${sufijoCodigo}`).fill('1');
  await recepcionParaDevolver.getByRole('button', { name: 'Confirmar devolución' }).click();
  await expect(recepcionParaDevolver.locator('.return-source-table tbody tr td').nth(3)).toHaveText('2');
  page.once('dialog', (dialog) => dialog.accept());
  await recepcionParaDevolver.getByRole('button', { name: 'Revertir devolución' }).click();
  await expect(recepcionParaDevolver.getByText('Revertida')).toBeVisible();
  await expect(recepcionParaDevolver.locator('.return-source-table tbody tr td').nth(3)).toHaveText('3');
  await detalleCompra.locator('.form-actions').getByRole('button', { name: 'Cerrar' }).click();

  const fechaVencimiento = new Date(ahora);
  fechaVencimiento.setDate(fechaVencimiento.getDate() + 30);
  const fechaVencimientoTexto = `${fechaVencimiento.getFullYear()}-${String(fechaVencimiento.getMonth() + 1).padStart(2, '0')}-${String(fechaVencimiento.getDate()).padStart(2, '0')}`;
  await navegarA(page, /Facturas de proveedor/);
  await expect(page.getByRole('heading', { name: 'Facturas de proveedor' })).toBeVisible();
  await page.getByRole('button', { name: '＋ Nueva factura' }).click();
  await expect(page.getByRole('heading', { name: 'Registrar borrador' })).toBeVisible();
  await page.getByRole('combobox', { name: /Orden de compra recibida/ }).selectOption(String(compraId));
  await expect(page.getByText(`Producto E2E ${sufijoCodigo}`)).toBeVisible();
  await page.getByLabel('Número del comprobante').fill(`E2E-${sufijoCodigo}`);
  await page.getByLabel('Fecha del documento').fill(fecha);
  await page.getByLabel('Condición de pago').selectOption('credito');
  await page.getByRole('textbox', { name: 'Vencimiento *' }).fill(fechaVencimientoTexto);
  await page.getByLabel('Cantidad a facturar').fill('3.000000');
  await page.getByLabel('Importe de línea').fill('12.00');
  await page.getByRole('button', { name: 'Guardar borrador' }).click();
  let numeroFactura = `E2E-${sufijoCodigo}`;
  let filaFactura = page.getByRole('row').filter({ hasText: numeroFactura });
  await expect(filaFactura).toBeVisible({ timeout: 15_000 });
  await filaFactura.getByRole('button', { name: /^Ver detalle de factura / }).click();
  const detalleFacturaDialogo = page.getByRole('dialog');
  await expect(detalleFacturaDialogo.getByRole('heading', { name: `Factura F001-${numeroFactura}` })).toBeVisible();
  await detalleFacturaDialogo.getByRole('button', { name: 'Cerrar', exact: true }).click();
  await filaFactura.getByRole('button', { name: /^Editar borrador de factura / }).click();
  await expect(page.getByRole('heading', { name: 'Editar borrador' })).toBeVisible();
  numeroFactura = `${numeroFactura}-R1`;
  await page.getByLabel('Número del comprobante').fill(numeroFactura);
  await page.getByRole('button', { name: 'Guardar borrador' }).click();
  filaFactura = page.getByRole('row').filter({ hasText: numeroFactura });
  await expect(filaFactura).toBeVisible({ timeout: 15_000 });
  await filaFactura.getByRole('button', { name: /^Confirmar factura / }).click();
  await expect(filaFactura.getByText('confirmada')).toBeVisible({ timeout: 15_000 });

  const cuentasPorPagarListado = await consultarJson('/cuentas-por-pagar?por_pagina=100');
  const cuentaPorPagar = cuentasPorPagarListado.cuentas_por_pagar.data.find((cuenta) => cuenta.factura_proveedor?.documento_numero === numeroFactura);
  expect(cuentaPorPagar?.total).toBe('12.00');
  const cuotaPorPagar = cuentaPorPagar.cuotas[0];
  const cuentaPorPagarInicial = await consultarJson(`/cuentas-por-pagar/${cuentaPorPagar.id}`);
  expect(cuentaPorPagarInicial.cuenta_por_pagar.saldo_pendiente).toBe('12.00');
  const vencimientosCxPInicial = (await consultarJson(`/reportes/vencimientos?tipo=pagar&desde=${fecha}&hasta=${fechaVencimientoTexto}&fecha_corte=${fecha}&por_pagina=100`)).reporte;
  const vencimientoCxPInicial = vencimientosCxPInicial.filas.find((fila) => Number(fila.cuenta_id) === Number(cuentaPorPagar.id));
  expect(vencimientoCxPInicial?.fecha_vencimiento).toBe(fechaVencimientoTexto);
  expect(vencimientoCxPInicial?.saldo_pendiente).toBe('12.00');
  const csvVencimientosCxP = await request.get(`${apiBase}/reportes/vencimientos/exportar?tipo=pagar&desde=${fecha}&hasta=${fechaVencimientoTexto}&fecha_corte=${fecha}`, {
    headers: authorization,
  });
  expect(csvVencimientosCxP.status()).toBe(200);
  expect(csvVencimientosCxP.headers()['content-type'] ?? '').toContain('text/csv');
  const contenidoCsvCxP = await csvVencimientosCxP.text();
  expect(contenidoCsvCxP).toContain('tipo_cartera,fecha_corte,tercero,cuenta_id,numero_cuota');
  expect(contenidoCsvCxP).toContain(fechaVencimientoTexto);
  expect(contenidoCsvCxP).toContain('12.00');

  const ordenesConsolidadas = [];
  for (const numero of [1, 2]) {
    const numeroOrdenConsolidada = `OCC${sufijoCodigo}-${numero}`;
    const ordenCreada = await enviarJson('/compras', {
      numero: numeroOrdenConsolidada,
      tercero_id: proveedor.tercero.id,
      fecha,
      detalles: [{ producto_id: producto.producto.id, cantidad: '1', precio_unitario: '4.00' }],
    });
    const idOrdenConsolidada = ordenCreada.compra.id;
    const aprobacion = await request.post(`${apiBase}/compras/${idOrdenConsolidada}/aprobar`, { headers: authorization });
    expect(aprobacion.status(), 'aprobar orden consolidada').toBe(200);
    const ordenCompleta = (await consultarJson(`/compras/${idOrdenConsolidada}`)).compra;
    const recepcion = await request.post(`${apiBase}/compras/${idOrdenConsolidada}/recepciones`, {
      headers: authorization,
      data: {
        numero: `RECC${sufijoCodigo}-${numero}`,
        almacen_id: almacen.almacen.id,
        fecha,
        detalles: [{ detalle_id: ordenCompleta.detalles[0].id, cantidad: '1', costo_unitario: '4.00' }],
      },
    });
    expect(recepcion.status(), 'recibir orden consolidada').toBe(201);
    ordenesConsolidadas.push({ id: idOrdenConsolidada, numero: numeroOrdenConsolidada });
  }

  await navegarA(page, /Facturas de proveedor/);
  await page.getByRole('button', { name: /Nueva factura/ }).click();
  await page.getByRole('combobox', { name: /Orden de compra recibida/ }).selectOption(String(ordenesConsolidadas[0].id));
  await page.getByLabel(`Cantidad a facturar Producto E2E ${sufijoCodigo}`).fill('1.000000');
  await page.getByLabel(`Importe de línea Producto E2E ${sufijoCodigo}`).fill('4.00');
  const numeroFacturaAnulada = `ANU-${sufijoCodigo}`;
  await page.getByLabel('Número del comprobante').fill(numeroFacturaAnulada);
  await page.getByLabel('Fecha del documento').fill(fecha);
  await page.getByRole('button', { name: 'Guardar borrador' }).click();
  const filaFacturaAnulada = page.getByRole('row').filter({ hasText: numeroFacturaAnulada });
  await expect(filaFacturaAnulada).toBeVisible({ timeout: 15_000 });
  await filaFacturaAnulada.getByRole('button', { name: `Anular borrador de factura 01-F001-${numeroFacturaAnulada}` }).click();
  const dialogoAnulacionFactura = page.getByRole('dialog', { name: 'Anular borrador de factura' });
  await dialogoAnulacionFactura.getByLabel('Motivo').fill('Borrador reemplazado antes del reconocimiento de la obligación.');
  const respuestaAnulacionFacturaPromise = page.waitForResponse((response) => (
    response.url().endsWith(`/api/facturas-proveedor/${response.request().url().split('/').at(-2)}/anular`)
      && response.request().method() === 'POST'
  ));
  await dialogoAnulacionFactura.getByRole('button', { name: 'Confirmar anulación' }).click();
  const respuestaAnulacionFactura = await respuestaAnulacionFacturaPromise;
  expect(respuestaAnulacionFactura.status()).toBe(201);
  const cuerpoAnulacionFactura = respuestaAnulacionFactura.request().postDataJSON();
  expect(cuerpoAnulacionFactura.motivo).toBe('Borrador reemplazado antes del reconocimiento de la obligación.');
  expect(cuerpoAnulacionFactura.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(cuerpoAnulacionFactura).not.toHaveProperty('empresa_id');
  await expect(filaFacturaAnulada.getByText('anulada')).toBeVisible();
  const cuentasTrasAnularFactura = await consultarJson('/cuentas-por-pagar?por_pagina=100');
  expect(cuentasTrasAnularFactura.cuentas_por_pagar.data.some((cuenta) => cuenta.factura_proveedor?.documento_numero === numeroFacturaAnulada)).toBe(false);

  await navegarA(page, /Facturas de proveedor/);
  await page.getByRole('button', { name: '＋ Nueva factura' }).click();
  await page.getByRole('combobox', { name: /Orden de compra recibida/ }).selectOption(String(ordenesConsolidadas[0].id));
  const etiquetaOrdenAdicional = `${ordenesConsolidadas[1].numero} · Proveedor E2E ${sufijoCodigo}`;
  const opcionOrdenAdicional = page.getByRole('checkbox', { name: etiquetaOrdenAdicional });
  await expect(opcionOrdenAdicional).toBeVisible();
  await opcionOrdenAdicional.check();
  const cantidadesConsolidadas = page.getByLabel(`Cantidad a facturar Producto E2E ${sufijoCodigo}`);
  const importesConsolidados = page.getByLabel(`Importe de línea Producto E2E ${sufijoCodigo}`);
  await expect(cantidadesConsolidadas).toHaveCount(2);
  await cantidadesConsolidadas.nth(0).fill('1.000000');
  await cantidadesConsolidadas.nth(1).fill('1.000000');
  await importesConsolidados.nth(0).fill('4.00');
  await importesConsolidados.nth(1).fill('4.00');
  const numeroFacturaConsolidada = `CNS-${sufijoCodigo}`;
  await page.getByLabel('Número del comprobante').fill(numeroFacturaConsolidada);
  await page.getByLabel('Fecha del documento').fill(fecha);
  await page.getByRole('button', { name: 'Guardar borrador' }).click();
  const filaFacturaConsolidada = page.getByRole('row').filter({ hasText: numeroFacturaConsolidada });
  await expect(filaFacturaConsolidada).toBeVisible({ timeout: 15_000 });
  await filaFacturaConsolidada.getByRole('button', { name: /^Confirmar factura / }).click();
  await expect(filaFacturaConsolidada.getByText('confirmada')).toBeVisible({ timeout: 15_000 });

  const facturasConsolidadas = await consultarJson('/facturas-proveedor?por_pagina=100');
  const facturaConsolidada = facturasConsolidadas.facturas_proveedor.data.find((factura) => factura.documento_numero === numeroFacturaConsolidada);
  expect(facturaConsolidada?.total).toBe('8.00');
  expect(facturaConsolidada?.detalles.map((detalle) => Number(detalle.recepcion.orden_compra_id)).sort()).toEqual(
    ordenesConsolidadas.map((orden) => orden.id).sort(),
  );
  const cuentasConsolidadas = await consultarJson('/cuentas-por-pagar?por_pagina=100');
  const cuentasDeFacturaConsolidada = cuentasConsolidadas.cuentas_por_pagar.data.filter(
    (cuenta) => cuenta.factura_proveedor?.documento_numero === numeroFacturaConsolidada,
  );
  expect(cuentasDeFacturaConsolidada).toHaveLength(1);
  expect(cuentasDeFacturaConsolidada[0].total).toBe('8.00');

  await navegarA(page, /Ventas/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  await expect(page.getByRole('heading', { name: 'Crear en pedidos' })).toBeVisible();
  await elegirOpcionRemota(page, 'Cliente', cliente.tercero.razon_social);
  await page.getByLabel('Fecha').fill(fecha);
  await elegirOpcionRemota(page, 'Producto de la línea 1', producto.producto.nombre);
  await page.getByLabel('Cantidad de la línea 1').fill('2');
  await page.getByRole('button', { name: 'Guardar registro' }).click();
  const pedidosCreados = await consultarJson(`/ventas?tercero_id=${cliente.tercero.id}&por_pagina=100`);
  const pedidoCreado = pedidosCreados.pedidos.data.find((item) => item.cliente?.id === cliente.tercero.id);
  const pedidoId = pedidoCreado?.id;
  expect(pedidoId).toBeTruthy();
  let filaPedido = page.getByRole('row').filter({ hasText: cliente.tercero.razon_social }).first();
  await expect(filaPedido).toBeVisible();
  page.once('dialog', (dialog) => dialog.accept());
  await filaPedido.getByRole('button', { name: `Aprobar Pedido ${pedidoCreado.numero}` }).click();
  await expect(filaPedido.getByText('aprobado')).toBeVisible();
  await filaPedido.getByRole('button', { name: `Registrar despacho de Pedido ${pedidoCreado.numero}` }).click();
  await expect(page.getByRole('heading', { name: 'Registrar despacho' })).toBeVisible();
  await page.getByLabel('Almacén de destino', { exact: true }).selectOption(String(almacen.almacen.id));
  await page.getByLabel(`Cantidad Producto E2E ${sufijoCodigo}`).fill('2');
  const despachoCreadoPromise = page.waitForResponse((response) => response.url().endsWith(`/api/ventas/${pedidoId}/despachos`) && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Registrar despacho', exact: true }).click();
  const respuestaDespacho = await despachoCreadoPromise;
  expect(respuestaDespacho.status()).toBe(201);
  const { despacho: despachoE2E } = await respuestaDespacho.json();
  const confirmacionDespacho = page.getByRole('dialog');
  await expect(confirmacionDespacho.getByRole('heading', { name: 'Despacho confirmado' })).toBeVisible();
  await confirmacionDespacho.locator('.movement-trace-results').getByRole('button', { name: 'Cerrar' }).click();
  await expect(page.getByRole('heading', { name: 'Pedidos de venta' })).toBeVisible();
  filaPedido = page.getByRole('row').filter({ hasText: cliente.tercero.razon_social }).first();
  await expect(filaPedido.getByText('despachado')).toBeVisible();
  await filaPedido.getByRole('button', { name: `Ver detalle de Pedido ${pedidoCreado.numero}` }).click();
  const detalleVenta = page.getByRole('dialog').last();
  await expect(detalleVenta.getByRole('heading', { name: pedidoCreado.numero })).toBeVisible();
  const despachoParaDevolver = detalleVenta.locator('.return-origin-card');
  await expect(despachoParaDevolver.getByRole('button', { name: 'Registrar devolución' })).toBeVisible({ timeout: 30_000 });
  await despachoParaDevolver.getByRole('button', { name: 'Registrar devolución' }).click();
  await despachoParaDevolver.getByLabel(`Cantidad a devolver de Producto E2E ${sufijoCodigo}`).fill('1');
  const devolucionCreadaPromise = page.waitForResponse((response) => response.url().endsWith(`/api/ventas/${pedidoId}/despachos/${despachoE2E.id}/devoluciones`) && response.request().method() === 'POST');
  const historialDevolucionesActualizadoPromise = page.waitForResponse(async (response) => {
    if (!new URL(response.url()).pathname.endsWith(`/api/ventas/${pedidoId}/despachos/${despachoE2E.id}/devoluciones`) || response.request().method() !== 'GET' || response.status() !== 200) return false;
    const historial = await response.json();
    return historial.devoluciones?.data?.length === 1;
  });
  await despachoParaDevolver.getByRole('button', { name: 'Confirmar devolución' }).click();
  const respuestaDevolucionInicial = await devolucionCreadaPromise;
  expect(respuestaDevolucionInicial.status()).toBe(201);
  const respuestaHistorialDevoluciones = await historialDevolucionesActualizadoPromise;
  expect(respuestaHistorialDevoluciones.status()).toBe(200);
  const devolucionesConfirmadas = await respuestaHistorialDevoluciones.json();
  expect(devolucionesConfirmadas.devoluciones.data).toHaveLength(1);
  expect(Number(devolucionesConfirmadas.devoluciones.data[0].detalles[0].despacho_venta_detalle_id)).toBe(Number(despachoE2E.detalles[0].id));
  await expect(despachoParaDevolver.locator('.return-source-scroll .return-source-table tbody tr td').nth(3)).toHaveText('1', { timeout: 10_000 });

  await detalleVenta.locator('.form-actions').getByRole('button', { name: 'Cerrar' }).click();
  await navegarA(page, /Documentos de venta/);
  await page.getByRole('button', { name: '＋ Emitir documento' }).click();
  await page.getByLabel('Pedido para facturar', { exact: true }).selectOption(String(pedidoId));
  const cantidadesNetas = page.locator('.invoice-lines-table tbody tr').filter({ hasText: `Producto E2E ${sufijoCodigo}` });
  await expect(cantidadesNetas.locator('td').nth(2)).toHaveText('2');
  await expect(cantidadesNetas.locator('td').nth(3)).toHaveText('1');
  await expect(cantidadesNetas.locator('td').nth(4)).toHaveText('1');
  await expect(cantidadesNetas.locator('td').nth(6)).toHaveText('1');
  await page.getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, /Ventas/);
  filaPedido = page.getByRole('row').filter({ hasText: cliente.tercero.razon_social }).first();
  await filaPedido.getByRole('button', { name: `Ver detalle de Pedido ${pedidoCreado.numero}` }).click();
  const detalleVentaParaReversion = page.getByRole('dialog').last();
  const devolucionActiva = detalleVentaParaReversion.locator('.return-origin-card');
  page.once('dialog', (dialog) => dialog.accept());
  await devolucionActiva.getByRole('button', { name: 'Revertir devolución' }).click();
  await expect(devolucionActiva.getByText('Revertida')).toBeVisible();
  await expect(devolucionActiva.locator('.return-source-scroll .return-source-table tbody tr td').nth(3)).toHaveText('2');

  await detalleVentaParaReversion.locator('.form-actions').getByRole('button', { name: 'Cerrar' }).click();
  await navegarA(page, /Documentos de venta/);
  await expect(page.getByRole('heading', { name: 'Documentos de venta' })).toBeVisible();
  await page.getByRole('button', { name: '＋ Emitir documento' }).click();
  await expect(page.getByRole('heading', { name: 'Confirmar documento y generar CxC' })).toBeVisible();
  await page.getByLabel('Pedido para facturar', { exact: true }).selectOption(String(pedidoId));
  await expect(page.getByText(`Producto E2E ${sufijoCodigo}`)).toBeVisible();
  await page.getByLabel(`Cantidad a facturar Producto E2E ${sufijoCodigo}`).fill('2');
  await page.getByRole('button', { name: 'Confirmar y generar CxC' }).click();
  const documentoListado = await consultarJson(`/documentos-financieros-venta?pedido_venta_id=${pedidoId}&por_pagina=100`);
  const documento = { documento: documentoListado.documentos.data[0] };
  const cuentaPorCobrar = documento.documento.cuenta_por_cobrar;
  const cuota = cuentaPorCobrar.cuotas[0];
  expect(cuentaPorCobrar.importe_total).toBe('20.00');

  await navegarA(page, /Ventas/);
  filaPedido = page.getByRole('row').filter({ hasText: cliente.tercero.razon_social }).first();
  await filaPedido.getByRole('button', { name: `Ver detalle de Pedido ${pedidoCreado.numero}` }).click();
  const detalleVentaParaCredito = page.getByRole('dialog').last();
  const devolucionParaCredito = detalleVentaParaCredito.locator('.return-origin-card');
  await devolucionParaCredito.getByRole('button', { name: 'Registrar devolución' }).click();
  await page.getByLabel(`Cantidad a devolver de Producto E2E ${sufijoCodigo}`).fill('0.5');
  const respuestaDevolucionPromise = page.waitForResponse((response) => response.url().includes(`/api/ventas/${pedidoId}/despachos/`) && response.url().endsWith('/devoluciones') && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Confirmar devolución' }).click();
  const respuestaDevolucion = await respuestaDevolucionPromise;
  expect(respuestaDevolucion.status()).toBe(201);
  const { devolucion: devolucionConCredito } = await respuestaDevolucion.json();
  const respuestaNotaCreditoPromise = page.waitForResponse((response) => response.url().endsWith(`/api/devoluciones-venta/${devolucionConCredito.id}/nota-credito`) && response.request().method() === 'POST');
  page.once('dialog', (dialog) => dialog.accept());
  await devolucionParaCredito.getByRole('button', { name: 'Emitir crédito comercial' }).click();
  const respuestaNotaCredito = await respuestaNotaCreditoPromise;
  const cuerpoNotaCredito = await respuestaNotaCredito.json();
  expect(respuestaNotaCredito.status(), JSON.stringify(cuerpoNotaCredito)).toBe(201);
  const { nota_credito: notaCredito } = cuerpoNotaCredito;
  expect(notaCredito.importe_total).toBe('5.00');
  expect(notaCredito.importe_aplicado).toBe('5.00');
  expect(notaCredito.saldo_favor_disponible).toBe('0.00');
  const cuentaConCreditoAplicado = await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`);
  expect(cuentaConCreditoAplicado.cuenta_por_cobrar.saldo_pendiente).toBe('15.00');
  const cuotaParaLetra = cuentaConCreditoAplicado.cuenta_por_cobrar.cuotas.find((item) => Number(item.saldo_pendiente) > 0);
  expect(cuotaParaLetra?.saldo_pendiente).toBeTruthy();
  const numeroLetra = `LE-E2E-${sufijoCodigo}`;
  const letraCreada = await enviarJson('/letras-por-cobrar', {
    cuota_id: cuotaParaLetra.id,
    numero: numeroLetra,
    fecha_emision: fecha,
    fecha_vencimiento: cuotaParaLetra.fecha_vencimiento,
    importe: cuotaParaLetra.saldo_pendiente,
    clave_idempotencia: `letra-e2e-${suffix}`,
  });
  expect(letraCreada.letra_por_cobrar.estado).toBe('registrada');
  const aceptarLetra = await request.post(`${apiBase}/letras-por-cobrar/${letraCreada.letra_por_cobrar.id}/aceptar`, {
    headers: authorization,
    data: {},
  });
  expect(aceptarLetra.status()).toBe(200);
  expect((await aceptarLetra.json()).letra_por_cobrar.estado).toBe('aceptada');
  const saldoTrasLetra = await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`);
  expect(saldoTrasLetra.cuenta_por_cobrar.saldo_pendiente).toBe('15.00');
  const fechaHastaReporte = new Date(ahora);
  fechaHastaReporte.setDate(fechaHastaReporte.getDate() + 365);
  const fechaHastaReporteTexto = `${fechaHastaReporte.getFullYear()}-${String(fechaHastaReporte.getMonth() + 1).padStart(2, '0')}-${String(fechaHastaReporte.getDate()).padStart(2, '0')}`;
  const rangoVencimientosCxC = `desde=${fecha}&hasta=${fechaHastaReporteTexto}&fecha_corte=${fecha}`;
  const vencimientosCxCInicial = (await consultarJson(`/reportes/vencimientos?tipo=cobrar&${rangoVencimientosCxC}&por_pagina=100`)).reporte;
  const vencimientoCxCInicial = vencimientosCxCInicial.filas.find((fila) => Number(fila.cuenta_id) === Number(cuentaPorCobrar.id));
  expect(vencimientoCxCInicial?.saldo_pendiente).toBe('15.00');
  await detalleVentaParaCredito.locator('.form-actions').getByRole('button', { name: 'Cerrar' }).click();
  await page.goto('/#/tesoreria/letras-por-cobrar');
  await expect(page.getByRole('heading', { name: 'Letras por cobrar' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: numeroLetra })).toContainText('aceptada');

  const caja = await enviarJson('/cajas', {
    codigo: `CAJ${sufijoCodigo}`,
    nombre: `Caja E2E ${sufijoCodigo}`,
    moneda: 'PEN',
  });
  const medioPago = await enviarJson('/medios-pago', {
    codigo: `EFE${sufijoCodigo}`,
    nombre: 'Efectivo E2E',
    tipo: 'efectivo',
  });
  await navegarA(page, 'Sesiones de caja');
  await expect(page.getByRole('heading', { name: 'Sesiones de caja' })).toBeVisible();
  const botonAbrirCaja = page.getByRole('button', { name: 'Abrir caja', exact: true });
  await botonAbrirCaja.click();
  const dialogoAperturaCaja = page.getByRole('dialog').last();
  await expect(dialogoAperturaCaja.getByRole('heading', { name: 'Abrir sesión de caja' })).toBeVisible();
  await expect(dialogoAperturaCaja.getByRole('button', { name: 'Cerrar' })).toBeFocused();
  await expect(page.locator('.app-shell > .sidebar')).toHaveAttribute('inert', '');
  await page.keyboard.press('Shift+Tab');
  await expect(dialogoAperturaCaja.getByRole('button', { name: 'Maximizar diálogo' })).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(dialogoAperturaCaja.getByRole('button', { name: 'Cancelar' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(dialogoAperturaCaja).toHaveCount(0);
  await expect(page.locator('.app-shell > .sidebar')).not.toHaveAttribute('inert');
  await expect(botonAbrirCaja).toBeFocused();
  await botonAbrirCaja.click();
  await dialogoAperturaCaja.getByLabel('Caja activa', { exact: true }).selectOption(String(caja.caja.id));
  await dialogoAperturaCaja.getByLabel('Importe de apertura').fill('100.00');
  await dialogoAperturaCaja.getByLabel(/Tipo de cambio/).fill('1');
  await dialogoAperturaCaja.getByRole('button', { name: 'Registrar apertura' }).click();
  await expect(dialogoAperturaCaja).toHaveCount(0, { timeout: 15_000 });
  await expect(page.getByRole('row').filter({ hasText: `Caja E2E ${sufijoCodigo}` }).getByText('abierta')).toBeVisible();
  const sesionesAbiertas = await consultarJson('/sesiones-caja?estado=abierta&por_pagina=100');
  const sesionAbierta = sesionesAbiertas.sesiones_caja.data.find((item) => Number(item.caja_id) === Number(caja.caja.id));
  expect(sesionAbierta?.id).toBeTruthy();
  const sesion = { sesion_caja: { id: sesionAbierta.id } };
  await navegarA(page, /Cobros/);
  await expect(page.getByRole('heading', { name: 'Cobros' })).toBeVisible();
  await page.getByRole('button', { name: 'Registrar cobro' }).click();
  const dialogCobro = page.getByRole('dialog');
  await dialogCobro.getByLabel('Cliente', { exact: true }).selectOption(String(cliente.tercero.id));
  await dialogCobro.getByLabel('Origen del dinero').selectOption('caja');
  await dialogCobro.locator('.treasury-form-grid select').nth(2).selectOption(String(caja.caja.id));
  await dialogCobro.getByLabel('Sesión abierta', { exact: true }).selectOption(String(sesion.sesion_caja.id));
  await dialogCobro.getByLabel('Medio de pago', { exact: true }).selectOption(String(medioPago.medio_pago.id));
  await dialogCobro.getByLabel('Fecha de operación').fill(fecha);
  await dialogCobro.getByLabel('Importe total').fill('10.00');
  await expect(dialogCobro.locator('.application-add-row select')).not.toBeDisabled({ timeout: 15_000 });
  await dialogCobro.locator('.application-add-row select').selectOption(`${cuentaPorCobrar.id}:${cuota.id}`);
  await dialogCobro.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialogCobro.getByLabel('Importe en PEN para cuota 1').fill('10.00');
  await dialogCobro.getByLabel('Importe aplicado en PEN para cuota 1').fill('10.00');
  await dialogCobro.getByRole('button', { name: 'Registrar cobro' }).click();
  await expect(dialogCobro).toHaveCount(0, { timeout: 15_000 });
  const cuentaSaldada = await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`);
  expect(cuentaSaldada.cuenta_por_cobrar.saldo_pendiente).toBe('5.00');
  const vencimientosCxCDespuesDelCobro = (await consultarJson(`/reportes/vencimientos?tipo=cobrar&${rangoVencimientosCxC}&por_pagina=100`)).reporte;
  const vencimientoCxCDespuesDelCobro = vencimientosCxCDespuesDelCobro.filas.find((fila) => Number(fila.cuenta_id) === Number(cuentaPorCobrar.id));
  expect(vencimientoCxCDespuesDelCobro?.saldo_pendiente).toBe('5.00');

  const registrarPagoDesdePantalla = async (importe) => {
    await navegarA(page, /Pagos/);
    await expect(page.getByRole('heading', { name: 'Pagos' })).toBeVisible();
    await page.getByRole('button', { name: 'Registrar pago' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Proveedor', { exact: true }).selectOption(String(proveedor.tercero.id));
    await dialog.getByLabel('Origen del dinero').selectOption('caja');
    await dialog.locator('.treasury-form-grid select').nth(2).selectOption(String(caja.caja.id));
    await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption(String(sesion.sesion_caja.id));
    await dialog.getByLabel('Medio de pago', { exact: true }).selectOption(String(medioPago.medio_pago.id));
    await dialog.getByLabel('Fecha de operación').fill(fecha);
    await dialog.getByLabel('Importe total').fill(importe);
    await expect(dialog.locator('.application-add-row select')).not.toBeDisabled({ timeout: 15_000 });
    await dialog.locator('.application-add-row select').selectOption(`${cuentaPorPagar.id}:${cuotaPorPagar.id}`);
    await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
    await dialog.getByLabel('Importe en PEN para cuota 1').fill(importe);
    await dialog.getByLabel('Importe aplicado en PEN para cuota 1').fill(importe);
    const respuestaPago = page.waitForResponse((respuesta) => (
      new URL(respuesta.url()).pathname.endsWith('/api/pagos') && respuesta.request().method() === 'POST'
    ));
    await dialog.getByRole('button', { name: 'Registrar pago' }).click();
    const respuesta = await respuestaPago;
    expect(respuesta.status(), `Pago ${importe}: ${await respuesta.text()}`).toBe(201);
    await expect(dialog).toHaveCount(0, { timeout: 15_000 });
  };

  await registrarPagoDesdePantalla('5.00');
  const cuentaPorPagarParcial = await consultarJson(`/cuentas-por-pagar/${cuentaPorPagar.id}`);
  expect(cuentaPorPagarParcial.cuenta_por_pagar.saldo_pendiente).toBe('7.00');
  await registrarPagoDesdePantalla('7.00');
  const cuentaPorPagarSaldada = await consultarJson(`/cuentas-por-pagar/${cuentaPorPagar.id}`);
  expect(cuentaPorPagarSaldada.cuenta_por_pagar.saldo_pendiente).toBe('0.00');

  const cobrosCliente = await consultarJson(`/cobros?cliente_id=${cliente.tercero.id}&por_pagina=100`);
  const cobroE2E = cobrosCliente.cobros.data.find((item) => Number(item.cliente_id) === Number(cliente.tercero.id));
  expect(cobroE2E?.saldo_reembolsable).toBe('10.00');
  const reembolsoE2E = await enviarJson(`/cobros/${cobroE2E.id}/reembolsos`, {
    origen_tipo: 'caja',
    caja_id: caja.caja.id,
    sesion_caja_id: sesion.sesion_caja.id,
    fecha,
    tipo_cambio: '1',
    importe: '4.00',
    clave_idempotencia: `refund-e2e-${suffix}`,
    motivo: 'Reembolso parcial sobre cuota aplicada E2E.',
  });
  expect(reembolsoE2E.reembolso.importe).toBe('4.00');
  const detalleCobroReembolsado = await consultarJson(`/cobros/${cobroE2E.id}`);
  expect(detalleCobroReembolsado.cobro.reembolsos[0].reversiones_aplicaciones_cobros).toHaveLength(1);
  expect(detalleCobroReembolsado.cobro.reembolsos[0].reversiones_aplicaciones_cobros[0].importe_cuenta).toBe('4.00');
  const cuentaReabierta = await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`);
  expect(cuentaReabierta.cuenta_por_cobrar.saldo_pendiente).toBe('9.00');
  const vencimientosCxCReembolsados = (await consultarJson(`/reportes/vencimientos?tipo=cobrar&${rangoVencimientosCxC}&por_pagina=100`)).reporte;
  const vencimientoCxCReembolsado = vencimientosCxCReembolsados.filas.find((fila) => Number(fila.cuenta_id) === Number(cuentaPorCobrar.id));
  expect(vencimientoCxCReembolsado?.saldo_pendiente).toBe('9.00');

  await navegarA(page, /^Cobros$/);
  const filaCobroE2E = page.getByRole('row').filter({ hasText: cliente.tercero.razon_social });
  await filaCobroE2E.getByRole('button', { name: `Ver detalle de cobro #${cobroE2E.id}` }).click();
  const detalleCobroDialogo = page.getByRole('dialog', { name: `Detalle de cobro #${cobroE2E.id}` });
  await expect(detalleCobroDialogo.getByRole('cell', { name: 'Cuota 1: PEN 4.00' })).toBeVisible();
  await detalleCobroDialogo.getByRole('button', { name: 'Cerrar' }).last().click();

  const movimientosSesion = await consultarJson(`/sesiones-caja/${sesion.sesion_caja.id}/movimientos?por_pagina=100`);
  expect(movimientosSesion.movimientos_tesoreria.total).toBe(5);
  expect(movimientosSesion.movimientos_tesoreria.data.map((movimiento) => movimiento.tipo)).toEqual([
    'apertura_caja', 'cobro', 'pago', 'pago', 'reembolso_cobro',
  ]);
  await navegarA(page, 'Sesiones de caja');
  const filaSesion = page.getByRole('row').filter({ hasText: `Caja E2E ${sufijoCodigo}` });
  await expect(filaSesion).toBeVisible();
  await filaSesion.getByRole('button', {
    name: `Ver movimientos de Caja E2E ${sufijoCodigo} número ${sesion.sesion_caja.id}`,
  }).click();
  const detalleSesion = page.getByRole('dialog', { name: `Movimientos de la sesión #${sesion.sesion_caja.id}` });
  await expect(detalleSesion).toBeVisible();
  await expect(detalleSesion.locator('tbody tr')).toHaveCount(5);
  await expect(detalleSesion).toContainText('apertura caja');
  const descargaSesion = page.waitForEvent('download');
  await detalleSesion.getByRole('button', { name: 'Exportar CSV completo' }).click();
  expect((await descargaSesion).suggestedFilename()).toBe(`movimientos_sesion_caja_${sesion.sesion_caja.id}.csv`);
  await detalleSesion.getByRole('button', { name: 'Cerrar detalle', exact: true }).click();

  const resumen = await consultarJson(`/reportes/resumen?desde=${despachoE2E.fecha}&hasta=${despachoE2E.fecha}`);
  expect(resumen.reporte.ventas_despachadas.cantidad_despachos).toBeGreaterThan(0);
  await navegarA(page, /Reportes/);
  await expect(page.getByRole('heading', { name: 'Reportes' })).toBeVisible();

  await navegarA(page, /Cobros/);
  await expect(page.getByRole('heading', { name: 'Cobros' })).toBeVisible();
  await expect(page.getByRole('cell', { name: cliente.tercero.razon_social, exact: true })).toBeVisible({ timeout: 30_000 });

  await navegarA(page, 'Cuentas por pagar');
  await expect(page.getByRole('heading', { name: 'Cuentas por pagar' })).toBeVisible();
  await expect(page.getByRole('cell', { name: `E2E-${sufijoCodigo}` })).toBeVisible();
  await navegarA(page, /Pagos/);
  await expect(page.getByRole('heading', { name: 'Pagos' })).toBeVisible();
  await expect(page.getByRole('cell', { name: `Proveedor E2E ${sufijoCodigo}`, exact: true })).toHaveCount(2);

  const respuestaDetalle = await request.get(`${apiBase}/conciliaciones-bancarias/extractos?por_pagina=100`, {
    headers: authorization,
  });
  expect(respuestaDetalle.status()).toBe(200);
  const extractos = (await respuestaDetalle.json()).extractos_bancarios.data;
  expect(extractos.some((extracto) => Number(extracto.cuenta_bancaria_id) === Number(cuentaId) && extracto.cerrado_at !== null)).toBe(true);

  await page.reload();
  await navegarA(page, /Inicio/);
  await expect(page.getByRole('heading', { name: new RegExp(`Hola, ${nombreUsuario.split(' ')[0]}`) })).toBeVisible({ timeout: 30_000 });
  const tarjetaVencimientosProximos = page.locator('.upcoming-due-summary');
  await expect(tarjetaVencimientosProximos.getByText('Por cobrar', { exact: true })).toBeVisible({ timeout: 30_000 });
  await expect(tarjetaVencimientosProximos.getByText('Por pagar', { exact: true })).toBeVisible({ timeout: 30_000 });
  await expect(tarjetaVencimientosProximos.locator('.table-loading')).toHaveCount(0, { timeout: 30_000 });
  await expect(tarjetaVencimientosProximos).not.toContainText('No se pudieron consultar');
  const tarjetaFacturasProveedor = page.locator('.supplier-invoice-summary');
  await expect(tarjetaFacturasProveedor.locator('.table-loading')).toHaveCount(0, { timeout: 30_000 });
  await expect(tarjetaFacturasProveedor.getByText('PEN 20.00', { exact: true })).toBeVisible();
  await expect(tarjetaFacturasProveedor.getByText('2 facturas', { exact: false })).toBeVisible();
  await expect(tarjetaFacturasProveedor).not.toContainText('No se pudo consultar el resumen');
  for (const etiqueta of ['Pedidos de venta', 'Órdenes de compra', 'Cuentas por cobrar', 'Cuentas por pagar']) {
    await expect(page.getByRole('button', { name: new RegExp(etiqueta) }).locator('strong')).toHaveText(/^[1-9]\d*$/, { timeout: 30_000 });
  }

  const empresaActiva = (await consultarJson('/empresa-activa')).empresa;
  const saldosApi = (await consultarJson('/tesoreria/saldos')).saldos_tesoreria;
  const saldoCaja = saldosApi.cajas.find((item) => Number(item.caja_id) === Number(caja.caja.id));
  const cuentaPen = saldosApi.cuentas_bancarias.find((item) => Number(item.cuenta_bancaria_id) === Number(cuentaId));
  const cuentaUsdSaldo = saldosApi.cuentas_bancarias.find((item) => Number(item.cuenta_bancaria_id) === Number(cuentaUsd.cuenta_bancaria.id));
  expect(saldoCaja).toBeTruthy();
  expect(cuentaPen).toBeTruthy();
  expect(cuentaUsdSaldo).toBeTruthy();
  expect(cuentaUsdSaldo.saldo).toBe('10.00');
  expect(cuentaUsdSaldo.saldo_moneda_base).toBe('35.00');

  const tarjetaTesoreria = page.locator('.treasury-balance-card').first();
  await expect(tarjetaTesoreria.locator('.balance-row').filter({ hasText: saldoCaja.caja }))
    .toContainText(`${saldoCaja.moneda} ${saldoCaja.saldo}`);
  await expect(tarjetaTesoreria.locator('.balance-row').filter({ hasText: saldoCaja.caja }))
    .toContainText(`Base ${empresaActiva.codigo_moneda} ${saldoCaja.saldo_moneda_base}`);
  for (const cuenta of [cuentaPen, cuentaUsdSaldo]) {
    const fila = tarjetaTesoreria.locator('.balance-row').filter({ hasText: cuenta.cuenta });
    await expect(fila).toContainText(`${cuenta.moneda} ${cuenta.saldo}`);
    await expect(fila).toContainText(`Base ${empresaActiva.codigo_moneda} ${cuenta.saldo_moneda_base}`);
  }

  const antiguedadCxC = (await consultarJson('/reportes/antiguedad-saldos?tipo=cobrar')).reporte;
  const antiguedadCxP = (await consultarJson('/reportes/antiguedad-saldos?tipo=pagar')).reporte;
  const tarjetaAntiguedad = page.locator('.financial-aging-summary');
  for (const [indice, reporte] of [antiguedadCxC, antiguedadCxP].entries()) {
    const seccion = tarjetaAntiguedad.locator('.balance-section').nth(indice);
    const totales = Object.entries(reporte.totales_por_moneda ?? {});
    if (totales.length === 0) {
      await expect(seccion.getByText('Sin saldos pendientes.')).toBeVisible();
    } else {
      for (const [moneda, total] of totales) {
        await expect(seccion.locator('.dashboard-aging-total').filter({ hasText: moneda })).toContainText(total.total);
      }
    }
  }

  await navegarA(page, 'Sesiones de caja');
  const filaSesionCaja = page.getByRole('row').filter({ hasText: `Caja E2E ${sufijoCodigo}` });
  await expect(filaSesionCaja.getByRole('cell').nth(5)).toContainText('94.00');
  await filaSesionCaja.getByRole('button', {
    name: `Cerrar sesión de Caja E2E ${sufijoCodigo} número ${sesion.sesion_caja.id}`,
  }).click();
  const dialogoCierreCaja = page.getByRole('dialog').last();
  await expect(dialogoCierreCaja.getByRole('heading', { name: 'Cerrar y arquear sesión' })).toBeVisible();
  await expect(dialogoCierreCaja.getByText(/Importe esperado según la última consulta: 94\.00 PEN/)).toBeVisible();
  await dialogoCierreCaja.getByLabel('Efectivo declarado en arqueo').fill('93.50');
  await dialogoCierreCaja.getByLabel(/Tipo de cambio de cierre/).fill('1');
  await dialogoCierreCaja.getByRole('button', { name: 'Confirmar cierre' }).click();
  await expect(dialogoCierreCaja).toHaveCount(0, { timeout: 15_000 });
  await expect(filaSesionCaja.getByRole('cell').nth(1)).toHaveText('cerrada', { timeout: 15_000 });
  await expect(filaSesionCaja.getByRole('cell').nth(5)).toContainText('94.00');
  await expect(filaSesionCaja.getByRole('cell').nth(6)).toContainText('93.50');
  await expect(filaSesionCaja.getByRole('cell').nth(7)).toContainText('-0.50');
  await expect(filaSesionCaja.getByRole('button', { name: /Cerrar sesión de Caja E2E/ })).toHaveCount(0);
  const saldosDespuesDelCierre = (await consultarJson('/tesoreria/saldos')).saldos_tesoreria;
  expect(saldosDespuesDelCierre.cajas.some((item) => Number(item.sesion_caja_id) === Number(sesion.sesion_caja.id))).toBe(false);
  await navegarA(page, /Seguimiento de importaciones/);
  const filaEmbarque = page.getByRole('row').filter({ hasText: embarqueImportacion.referencia_transporte });
  await filaEmbarque.getByRole('button', { name: 'Ver detalle' }).click();
  const detalleEmbarque = page.getByRole('dialog', { name: embarqueImportacion.referencia_transporte });
  await expect(detalleEmbarque.getByText('Versión 1', { exact: true })).toBeVisible({ timeout: 10_000 });
  await detalleEmbarque.getByText('Versión 1', { exact: true }).click();
  await expect(detalleEmbarque.getByRole('table', { name: /Líneas de recepción y costos importados de la versión 1/ })).toContainText('PEN 3.00');
  await detalleEmbarque.getByRole('button', { name: 'Cerrar' }).click();

  const cuentaAntesNotaDebito = (await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`)).cuenta_por_cobrar;
  const saldoAntesNotaDebito = cuentaAntesNotaDebito.saldo_pendiente;
  const cuotasAntesNotaDebito = cuentaAntesNotaDebito.cuotas.length;
  await navegarA(page, 'Notas de débito');
  await page.getByRole('button', { name: 'Nueva nota de débito' }).click();
  const dialogoNotaDebito = page.getByRole('dialog', { name: 'Nueva nota de débito' });
  await dialogoNotaDebito.getByLabel('Cuenta por cobrar / documento').selectOption(String(cuentaPorCobrar.id));
  await dialogoNotaDebito.getByLabel('Fecha').fill(fecha);
  await dialogoNotaDebito.getByLabel('Importe adicional').fill('4.00');
  await dialogoNotaDebito.getByLabel('Motivo', { exact: true }).fill('Ajuste comercial validado');
  const respuestaNotaDebitoPromise = page.waitForResponse((response) => (
    response.url().endsWith('/api/notas-debito-venta') && response.request().method() === 'POST'
  ));
  await dialogoNotaDebito.getByRole('button', { name: 'Confirmar nota interna' }).click();
  const respuestaNotaDebito = await respuestaNotaDebitoPromise;
  expect(respuestaNotaDebito.status()).toBe(201);
  const { nota_debito: notaDebito } = await respuestaNotaDebito.json();
  expect(notaDebito.cuenta_por_cobrar_id).toBe(cuentaPorCobrar.id);
  await expect(page.getByRole('row').filter({ hasText: notaDebito.numero })).toContainText('4.00');
  const cuentaConNotaDebito = (await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`)).cuenta_por_cobrar;
  expect(cuentaConNotaDebito.importe_total).toBe(cuentaAntesNotaDebito.importe_total);
  expect(cuentaConNotaDebito.cuotas).toHaveLength(cuotasAntesNotaDebito + 1);
  expect(cuentaConNotaDebito.saldo_pendiente).toBe((Number(saldoAntesNotaDebito) + 4).toFixed(2));

  const filaNotaDebito = page.getByRole('row').filter({ hasText: notaDebito.numero });
  await filaNotaDebito.getByLabel('Fecha de reversión').fill(fecha);
  await filaNotaDebito.getByLabel('Motivo de reversión').fill('Reversión de aceptación E2E');
  const respuestaReversionNotaDebitoPromise = page.waitForResponse((response) => (
    response.url().endsWith(`/api/notas-debito-venta/${notaDebito.id}/revertir`) && response.request().method() === 'POST'
  ));
  await filaNotaDebito.getByRole('button', { name: 'Revertir' }).click();
  const respuestaReversionNotaDebito = await respuestaReversionNotaDebitoPromise;
  expect(respuestaReversionNotaDebito.status()).toBe(201);
  await expect(filaNotaDebito).toContainText('Revertida');
  const cuentaTrasReversionNotaDebito = (await consultarJson(`/cuentas-por-cobrar/${cuentaPorCobrar.id}`)).cuenta_por_cobrar;
  expect(cuentaTrasReversionNotaDebito.saldo_pendiente).toBe(saldoAntesNotaDebito);

  expect(respuestasPermisosEfectivos.length).toBeGreaterThan(0);
  expect(respuestasPermisosEfectivos).toEqual(respuestasPermisosEfectivos.map(() => 200));
  const cierreSesion = await request.post(`${apiBase}/auth/logout`, { headers: authorization });
  expect(cierreSesion.status()).toBe(200);
});
