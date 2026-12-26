import { Buffer } from 'node:buffer';
import { expect, test } from '@playwright/test';
import process from 'node:process';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = (process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api').replace(/\/$/, '');

test('Laravel real: regla contable preliminar e importación con documento privado dentro de un tenant nuevo', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);

  const suffix = `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-14);
  const nombreUsuario = `Operador E2E ${suffix}`;
  const correo = `e2e-contabilidad-importacion-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Segura`;
  const nombreEmpresa = `Empresa preliminar E2E ${suffix}`;
  const numeroDocumentoEmpresa = `20${String(Date.now()).slice(-9)}`;
  const authorization = { Accept: 'application/json' };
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
  await page.getByLabel(/N.mero de documento/).fill(numeroDocumentoEmpresa);
  await page.getByRole('button', { name: /Crear empresa/ }).click();
  await expect(page.locator('.welcome-block strong')).toHaveText(nombreEmpresa, { timeout: 30_000 });

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  authorization.Authorization = `Bearer ${token}`;

  const getJson = async (path, expectedStatus = 200) => {
    const response = await request.get(`${apiBase}${path}`, { headers: authorization });
    expect(response.status(), `GET ${path}`).toBe(expectedStatus);
    return response.json();
  };
  const postJson = async (path, body, expectedStatus = 201) => {
    const response = await request.post(`${apiBase}${path}`, { headers: authorization, data: body });
    expect(response.status(), `POST ${path}`).toBe(expectedStatus);
    return response.json();
  };

  const contexto = await getJson('/empresa-activa');
  expect(contexto.empresa.razon_social).toBe(nombreEmpresa);
  expect(contexto.empresa.id).toBeTruthy();

  const politicaRespuesta = await request.put(`${apiBase}/configuracion/politica-contable`, {
    headers: authorization,
    data: { configuracion: { importaciones: {
      base_distribucion_por_defecto: 'cantidad',
      bases_distribucion_disponibles: ['cantidad', 'valor'],
      tributo_no_recuperable: 'excluir_solo_analisis',
      costos_directamente_atribuibles: ['flete'],
      almacenamiento_necesario_proceso: false,
      otros_costos: 'excluir_solo_analisis',
    } } },
  });
  expect(politicaRespuesta.status(), 'guardar escenario de importación').toBe(201);
  expect((await politicaRespuesta.json()).politica_contable.configuracion.importaciones).toMatchObject({
    base_distribucion_por_defecto: 'cantidad',
    bases_distribucion_disponibles: ['cantidad', 'valor'],
    tributo_no_recuperable: 'excluir_solo_analisis',
    costos_directamente_atribuibles: ['flete'],
    tributo_recuperable: 'excluir',
    tipo_cambio: 'snapshot_historico_en_fecha_de_reconocimiento',
  });
  const politicaLeida = await getJson('/configuracion/politica-contable');
  expect(politicaLeida.politica_contable.version).toBe(1);

  const previsualizacionRespuesta = await request.post(`${apiBase}/compras/costos-importacion/previsualizar`, {
    headers: authorization,
    data: {
      lineas_destino: [{ referencia: `ITEM-${suffix}`, base_valor: '8.00', base_cantidad: '2' }],
      conceptos_costos: [
        { tipo: 'flete', importe: '18.75', moneda: 'PEN', fecha_reconocimiento: fecha, base_distribucion: 'cantidad', directamente_atribuible: true },
        { tipo: 'tributo_no_recuperable', importe: '8.00', moneda: 'PEN', fecha_reconocimiento: fecha, base_distribucion: 'cantidad', directamente_atribuible: true },
        { tipo: 'tributo_recuperable', importe: '4.00', moneda: 'PEN', fecha_reconocimiento: fecha, base_distribucion: 'cantidad', directamente_atribuible: true },
      ],
    },
  });
  expect(previsualizacionRespuesta.status(), 'previsualización de importación configurada').toBe(200);
  const previsualizacionImportacion = (await previsualizacionRespuesta.json()).previsualizacion;
  expect(previsualizacionImportacion.total_capitalizable_preliminar).toBe('18.7500000000');
  expect(previsualizacionImportacion.costos_incluidos).toHaveLength(1);
  expect(previsualizacionImportacion.costos_excluidos).toHaveLength(2);
  expect(previsualizacionImportacion).toMatchObject({
    contabilizacion_definitiva_habilitada: false,
    factura_cxp_creada: false,
    inventario_actualizado: false,
    asiento_generado: false,
    politica: { version: 1, configuracion_importaciones_snapshot: { tributo_recuperable: 'excluir' } },
  });

  const codigoDebe = `E2E-${suffix}-D`;
  const codigoHaber = `E2E-${suffix}-H`;
  const cuentaDebe = await postJson('/contabilidad/cuentas', {
    codigo: codigoDebe,
    nombre: `Cuenta debe preliminar ${suffix}`,
    descripcion: 'Cuenta ficticia exclusiva de prueba de integración.',
  });
  const cuentaHaber = await postJson('/contabilidad/cuentas', {
    codigo: codigoHaber,
    nombre: `Cuenta haber preliminar ${suffix}`,
    descripcion: 'Cuenta ficticia exclusiva de prueba de integración.',
  });
  const comprobantesAntes = (await getJson('/contabilidad/comprobantes-borrador?por_pagina=1')).comprobantes_contables_borrador.total;
  const codigoRegla = `IMP-${suffix}`;
  const reglaCreada = await postJson('/contabilidad/reglas-integracion', {
    codigo: codigoRegla,
    nombre: `Importación preliminar ${suffix}`,
    descripcion: 'Regla E2E ficticia. Pendiente de validación profesional.',
    modulo_origen: 'importaciones',
    evento_origen: 'gasto.referencia_registrado',
    cuenta_debe_id: cuentaDebe.cuenta_contable.id,
    cuenta_haber_id: cuentaHaber.cuenta_contable.id,
  });
  const regla = reglaCreada.regla_integracion_contable_preliminar;
  expect(regla).toMatchObject({
    codigo: codigoRegla,
    estado_revision: 'pendiente_validacion_profesional',
    activada: false,
    cuenta_debe: { id: cuentaDebe.cuenta_contable.id },
    cuenta_haber: { id: cuentaHaber.cuenta_contable.id },
  });
  const listadoReglas = await getJson('/contabilidad/reglas-integracion?por_pagina=100');
  expect(listadoReglas.reglas_integracion_contable_preliminares.data.some((fila) => fila.id === regla.id)).toBe(true);
  expect(listadoReglas.reglas_integracion_contable_preliminares.data.find((fila) => fila.id === regla.id)).toMatchObject({
    cuenta_debe: { id: cuentaDebe.cuenta_contable.id },
    cuenta_haber: { id: cuentaHaber.cuenta_contable.id },
    estado_revision: 'pendiente_validacion_profesional',
    activada: false,
  });
  const comprobantesDespuesRegla = (await getJson('/contabilidad/comprobantes-borrador?por_pagina=1')).comprobantes_contables_borrador.total;
  expect(comprobantesDespuesRegla).toBe(comprobantesAntes);

  const proveedorRuc = `20${String(Date.now() + 1).slice(-9)}`;
  const proveedor = await postJson('/terceros', {
    tipo_documento: '6',
    numero_documento: proveedorRuc,
    razon_social: `Proveedor ficticio E2E ${suffix}`,
    es_proveedor: true,
  });
  const unidad = await postJson('/unidades-medida', {
    codigo: `UE2E${suffix}`,
    descripcion: 'Unidad ficticia de importación E2E',
    simbolo: 'und',
  });
  const producto = await postJson('/productos', {
    codigo: `PE2E${suffix}`,
    nombre: `Producto ficticio importado ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '8.00',
    precio_compra_referencial: '4.00',
    controla_existencias: true,
  });
  const almacen = await postJson('/almacenes', {
    codigo: `AE2E${suffix}`,
    nombre: `Almacén ficticio E2E ${suffix}`,
  });
  const orden = await postJson('/compras', {
    numero: `OCE2E${suffix}`,
    tercero_id: proveedor.tercero.id,
    fecha,
    detalles: [{ producto_id: producto.producto.id, cantidad: '2', precio_unitario: '4.00' }],
  });
  await postJson(`/compras/${orden.compra.id}/aprobar`, {}, 200);
  const compraCompleta = (await getJson(`/compras/${orden.compra.id}`)).compra;
  const recepcion = await postJson(`/compras/${orden.compra.id}/recepciones`, {
    numero: `RECE2E${suffix}`,
    almacen_id: almacen.almacen.id,
    fecha,
    detalles: [{ detalle_id: compraCompleta.detalles[0].id, cantidad: '2', costo_unitario: '4.00' }],
  });

  const seguimiento = await postJson('/compras/embarques', {
    clave_idempotencia: globalThis.crypto.randomUUID(),
    referencia_transporte: `BL-E2E-${suffix}`,
    transportista: 'Transportista ficticio E2E',
    fecha_estimada_arribo: fecha,
    ordenes_compra_ids: [orden.compra.id],
  });
  const embarqueId = seguimiento.seguimiento_importacion.id;
  await postJson(`/compras/embarques/${embarqueId}/recepciones`, {
    clave_idempotencia: globalThis.crypto.randomUUID(),
    recepcion_compra_ids: [recepcion.recepcion.id],
  });
  const gasto = await postJson(`/compras/embarques/${embarqueId}/gastos-preliminares`, {
    clave_idempotencia: globalThis.crypto.randomUUID(),
    concepto: 'Flete internacional ficticio',
    referencia_documental: `COT-E2E-${suffix}`,
    fecha_referencia: fecha,
    moneda: 'USD',
    importe_referencial: '18.75',
  });
  expect(gasto.gasto_importacion_preliminar).toMatchObject({
    estado: 'preliminar_no_contabilizado',
    cuenta_por_pagar_creada: false,
    inventario_actualizado: false,
    asiento_generado: false,
  });

  const rutaDocumentos = `/compras/embarques/${embarqueId}/gastos-preliminares/${gasto.gasto_importacion_preliminar.id}/documentos`;
  const archivo = {
    name: `soporte-flete-${suffix}.pdf`,
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\nFictional CAMDIX E2E supporting document\n%%EOF'),
  };
  const carga = await request.post(`${apiBase}${rutaDocumentos}`, { headers: authorization, multipart: { archivo } });
  expect(carga.status(), 'subir documento privado').toBe(201);
  const documento = (await carga.json()).documento;
  expect(documento.nombre_original).toBe(archivo.name);
  expect(documento.tipo_mime).toBe('application/pdf');
  expect(documento).not.toHaveProperty('ruta_privada');
  expect(documento).not.toHaveProperty('sha256');

  const documentos = await getJson(rutaDocumentos);
  expect(documentos.documentos.total).toBe(1);
  expect(documentos.documentos.data[0]).toMatchObject({ id: documento.id, nombre_original: archivo.name });
  const descarga = await request.get(`${apiBase}${rutaDocumentos}/${documento.id}/descargar`, { headers: authorization });
  expect(descarga.status(), 'descargar documento privado').toBe(200);
  expect(descarga.headers()['content-disposition']).toContain(archivo.name);
  expect(Buffer.from(await descarga.body()).toString()).toBe(archivo.buffer.toString());

  const cargaRepetida = await request.post(`${apiBase}${rutaDocumentos}`, { headers: authorization, multipart: { archivo } });
  expect(cargaRepetida.status(), 'repetir carga con el mismo SHA-256').toBe(200);
  const repetido = await cargaRepetida.json();
  expect(repetido).toMatchObject({ repetido: true, documento: { id: documento.id } });
  expect((await getJson(rutaDocumentos)).documentos.total).toBe(1);

  const rutaDocumentosExpediente = `/compras/embarques/${embarqueId}/documentos`;
  const archivoExpediente = {
    name: `lista-empaque-${suffix}.pdf`,
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\nFictional shipment packing list\n%%EOF'),
  };
  const cargaExpediente = await request.post(`${apiBase}${rutaDocumentosExpediente}`, {
    headers: authorization,
    multipart: { tipo_documento: 'lista_empaque', archivo: archivoExpediente },
  });
  expect(cargaExpediente.status(), 'adjuntar documento operativo al expediente').toBe(201);
  const documentoExpediente = (await cargaExpediente.json()).documento;
  expect(documentoExpediente).toMatchObject({
    seguimiento_importacion_id: embarqueId,
    tipo_documento: 'lista_empaque',
    nombre_original: archivoExpediente.name,
    tipo_mime: 'application/pdf',
  });
  expect(documentoExpediente).not.toHaveProperty('ruta_privada');
  expect(documentoExpediente).not.toHaveProperty('sha256');
  const documentosExpediente = await getJson(rutaDocumentosExpediente);
  expect(documentosExpediente.documentos_seguimiento_importacion.total).toBe(1);
  const descargaExpediente = await request.get(`${apiBase}${rutaDocumentosExpediente}/${documentoExpediente.id}/descargar`, { headers: authorization });
  expect(descargaExpediente.status(), 'descargar documento operativo del expediente').toBe(200);
  expect(descargaExpediente.headers()['x-content-type-options']).toBe('nosniff');
  expect(Buffer.from(await descargaExpediente.body()).toString()).toBe(archivoExpediente.buffer.toString());

  expect((await getJson('/contabilidad/comprobantes-borrador?por_pagina=1')).comprobantes_contables_borrador.total).toBe(comprobantesAntes);
});
