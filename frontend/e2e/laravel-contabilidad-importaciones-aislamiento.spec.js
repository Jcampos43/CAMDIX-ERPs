import { Buffer } from 'node:buffer';
import process from 'node:process';
import { expect, test } from '@playwright/test';

const enabled = process.env.CAMDIX_E2E_LARAVEL === '1';
const apiBase = (process.env.CAMDIX_E2E_API_URL || 'http://127.0.0.1:8000/api').replace(/\/$/, '');

test('Laravel real: reglas y documentos preliminares quedan aislados por token y empresa activa', async ({ request }) => {
  test.skip(!enabled, 'Requiere Laravel conectado a un esquema MariaDB aislado autorizado.');
  test.setTimeout(180_000);

  const suffix = `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-14);
  const fecha = new Date().toISOString().slice(0, 10);
  const headersDe = (token) => ({ Authorization: `Bearer ${token}`, Accept: 'application/json' });
  const crearTenant = async (identificador) => {
    const correo = `aislamiento-${identificador}-${suffix}@camdix.test`;
    const registro = await request.post(`${apiBase}/auth/register`, {
      headers: { Accept: 'application/json' },
      data: {
        name: `Usuario ficticio ${identificador} ${suffix}`,
        email: correo,
        password: `Camdix-E2E-${identificador}-${suffix}-Segura`,
        password_confirmation: `Camdix-E2E-${identificador}-${suffix}-Segura`,
        device_name: `playwright-aislamiento-${identificador}`,
      },
    });
    expect(registro.status(), `registro de tenant ${identificador}`).toBe(201);
    const { token } = await registro.json();
    expect(token).toBeTruthy();
    const headers = headersDe(token);
    const numeroDocumento = `20${String(Date.now() + (identificador === 'a' ? 1 : 2)).slice(-9)}`;
    const empresaResponse = await request.post(`${apiBase}/empresas`, {
      headers,
      data: {
        razon_social: `Empresa ficticia ${identificador.toUpperCase()} ${suffix}`,
        nombre_comercial: `E2E ${identificador.toUpperCase()} ${suffix}`,
        numero_documento: numeroDocumento,
        codigo_moneda: 'PEN',
      },
    });
    expect(empresaResponse.status(), `crear empresa ${identificador}`).toBe(201);
    const { empresa } = await empresaResponse.json();
    const seleccion = await request.put(`${apiBase}/empresa-activa`, { headers, data: { empresa_id: empresa.id } });
    expect(seleccion.status(), `seleccionar empresa ${identificador}`).toBe(200);
    const contextoResponse = await request.get(`${apiBase}/empresa-activa`, { headers });
    expect(contextoResponse.status(), `contexto activo ${identificador}`).toBe(200);
    expect((await contextoResponse.json()).empresa.id).toBe(empresa.id);

    return { token, empresa };
  };
  const crearJson = async (token, ruta, datos, estado = 201) => {
    const response = await request.post(`${apiBase}${ruta}`, { headers: headersDe(token), data: datos });
    expect(response.status(), `POST ${ruta}`).toBe(estado);
    return response.json();
  };
  const consultarJson = async (token, ruta, estado = 200) => {
    const response = await request.get(`${apiBase}${ruta}`, { headers: headersDe(token) });
    expect(response.status(), `GET ${ruta}`).toBe(estado);
    return { response, body: estado === 200 ? await response.json() : null };
  };

  const tenantA = await crearTenant('a');
  const tenantB = await crearTenant('b');

  const cuentaDebe = await crearJson(tenantA.token, '/contabilidad/cuentas', {
    codigo: `AIS-${suffix}-D`,
    nombre: `Debe ficticio ${suffix}`,
  });
  const cuentaHaber = await crearJson(tenantA.token, '/contabilidad/cuentas', {
    codigo: `AIS-${suffix}-H`,
    nombre: `Haber ficticio ${suffix}`,
  });
  const regla = await crearJson(tenantA.token, '/contabilidad/reglas-integracion', {
    codigo: `AIS-IMP-${suffix}`,
    nombre: `Regla ficticia de importación ${suffix}`,
    descripcion: 'Regla ficticia pendiente; no contabiliza.',
    modulo_origen: 'importaciones',
    evento_origen: 'gasto.referencia_registrado',
    cuenta_debe_id: cuentaDebe.cuenta_contable.id,
    cuenta_haber_id: cuentaHaber.cuenta_contable.id,
  });
  const reglaId = regla.regla_integracion_contable_preliminar.id;
  expect(regla.regla_integracion_contable_preliminar).toMatchObject({
    estado_revision: 'pendiente_validacion_profesional',
    activada: false,
    cuenta_debe: { id: cuentaDebe.cuenta_contable.id },
    cuenta_haber: { id: cuentaHaber.cuenta_contable.id },
  });

  const proveedor = await crearJson(tenantA.token, '/terceros', {
    tipo_documento: '6',
    numero_documento: `20${String(Date.now() + 3).slice(-9)}`,
    razon_social: `Proveedor ficticio de importación ${suffix}`,
    es_proveedor: true,
  });
  const unidad = await crearJson(tenantA.token, '/unidades-medida', {
    codigo: `UAIS${suffix}`,
    descripcion: 'Unidad ficticia de aislamiento E2E',
    simbolo: 'und',
  });
  const producto = await crearJson(tenantA.token, '/productos', {
    codigo: `PAIS${suffix}`,
    nombre: `Producto ficticio A ${suffix}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '3.00',
    precio_compra_referencial: '1.50',
    controla_existencias: true,
  });
  const almacen = await crearJson(tenantA.token, '/almacenes', {
    codigo: `AAIS${suffix}`,
    nombre: `Almacén ficticio A ${suffix}`,
  });
  const orden = await crearJson(tenantA.token, '/compras', {
    numero: `OCAIS${suffix}`,
    tercero_id: proveedor.tercero.id,
    fecha,
    detalles: [{ producto_id: producto.producto.id, cantidad: '2', precio_unitario: '1.50' }],
  });
  await crearJson(tenantA.token, `/compras/${orden.compra.id}/aprobar`, {}, 200);
  const detalleOrden = (await consultarJson(tenantA.token, `/compras/${orden.compra.id}`)).body.compra;
  const recepcion = await crearJson(tenantA.token, `/compras/${orden.compra.id}/recepciones`, {
    numero: `RCAIS${suffix}`,
    almacen_id: almacen.almacen.id,
    fecha,
    detalles: [{ detalle_id: detalleOrden.detalles[0].id, cantidad: '2', costo_unitario: '1.50' }],
  });
  const embarque = await crearJson(tenantA.token, '/compras/embarques', {
    clave_idempotencia: globalThis.crypto.randomUUID(),
    referencia_transporte: `BLAIS-${suffix}`,
    transportista: 'Transportista ficticio A',
    fecha_estimada_arribo: fecha,
    ordenes_compra_ids: [orden.compra.id],
  });
  const embarqueId = embarque.seguimiento_importacion.id;
  await crearJson(tenantA.token, `/compras/embarques/${embarqueId}/recepciones`, {
    clave_idempotencia: globalThis.crypto.randomUUID(),
    recepcion_compra_ids: [recepcion.recepcion.id],
  });
  const gasto = await crearJson(tenantA.token, `/compras/embarques/${embarqueId}/gastos-preliminares`, {
    clave_idempotencia: globalThis.crypto.randomUUID(),
    concepto: 'Flete ficticio de prueba',
    referencia_documental: `COT-AIS-${suffix}`,
    fecha_referencia: fecha,
    moneda: 'USD',
    importe_referencial: '12.50',
  });
  const gastoId = gasto.gasto_importacion_preliminar.id;
  expect(gasto.gasto_importacion_preliminar).toMatchObject({
    estado: 'preliminar_no_contabilizado',
    cuenta_por_pagar_creada: false,
    inventario_actualizado: false,
    asiento_generado: false,
  });

  const rutaDocs = `/compras/embarques/${embarqueId}/gastos-preliminares/${gastoId}/documentos`;
  const contenidoArchivo = Buffer.from(`%PDF-1.4\nFictional tenant A import support ${suffix}\n%%EOF`);
  const archivo = { name: `soporte-privado-${suffix}.pdf`, mimeType: 'application/pdf', buffer: contenidoArchivo };
  const carga = await request.post(`${apiBase}${rutaDocs}`, {
    headers: headersDe(tenantA.token),
    multipart: { archivo },
  });
  expect(carga.status(), 'tenant A carga documento').toBe(201);
  const documento = (await carga.json()).documento;
  expect(documento).not.toHaveProperty('ruta_privada');
  expect(documento).not.toHaveProperty('sha256');

  const listadoA = (await consultarJson(tenantA.token, rutaDocs)).body;
  expect(listadoA.documentos.total).toBe(1);
  expect(listadoA.documentos.data[0].id).toBe(documento.id);
  const descargaA = await request.get(`${apiBase}${rutaDocs}/${documento.id}/descargar`, { headers: headersDe(tenantA.token) });
  expect(descargaA.status(), 'tenant A descarga su documento').toBe(200);
  expect(Buffer.from(await descargaA.body()).equals(contenidoArchivo)).toBe(true);

  const repeticion = await request.post(`${apiBase}${rutaDocs}`, {
    headers: headersDe(tenantA.token),
    multipart: { archivo },
  });
  expect(repeticion.status(), 'tenant A repite el mismo soporte').toBe(200);
  expect(await repeticion.json()).toMatchObject({ repetido: true, documento: { id: documento.id } });

  const listadoReglasB = (await consultarJson(tenantB.token, '/contabilidad/reglas-integracion?por_pagina=100')).body;
  expect(listadoReglasB.reglas_integracion_contable_preliminares.total).toBe(0);
  const listadoEmbarquesB = (await consultarJson(tenantB.token, '/compras/embarques?por_pagina=100')).body;
  expect(listadoEmbarquesB.seguimientos_importacion.total).toBe(0);

  await consultarJson(tenantB.token, `/contabilidad/reglas-integracion/${reglaId}`, 404);
  await consultarJson(tenantB.token, `/compras/embarques/${embarqueId}/gastos-preliminares`, 404);
  await consultarJson(tenantB.token, rutaDocs, 404);
  const descargaAjena = await request.get(`${apiBase}${rutaDocs}/${documento.id}/descargar`, { headers: headersDe(tenantB.token) });
  expect(descargaAjena.status(), 'tenant B no puede descargar documento del tenant A').toBe(404);
});
