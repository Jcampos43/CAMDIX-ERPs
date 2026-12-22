import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import { ApiError, API_BASE, apiBlob, apiRequest, collectionFrom, paginationFrom } from '../src/api.js';

const fetchOriginal = globalThis.fetch;
const windowOriginal = globalThis.window;
const sessionStorageOriginal = globalThis.sessionStorage;

afterEach(() => {
  globalThis.fetch = fetchOriginal;

  if (windowOriginal === undefined) delete globalThis.window;
  else globalThis.window = windowOriginal;

  if (sessionStorageOriginal === undefined) delete globalThis.sessionStorage;
  else globalThis.sessionStorage = sessionStorageOriginal;
});

test('usa la ruta API por defecto cuando no existe configuración de Vite', () => {
  assert.equal(API_BASE, '/api');
});

test('envía el Bearer token y el cuerpo sin aceptar un contexto de empresa del cliente', async () => {
  let request;
  globalThis.fetch = async (url, options) => {
    request = { url, ...options };

    return new Response(JSON.stringify({ data: { id: 12 } }), {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    });
  };

  const result = await apiRequest('terceros', {
    token: 'pat-de-prueba',
    method: 'POST',
    body: { nombre: 'Cliente de prueba' },
  });

  assert.equal(request.url, '/api/terceros');
  assert.equal(request.method, 'POST');
  assert.equal(request.headers.Authorization, 'Bearer pat-de-prueba');
  assert.equal(request.headers['Content-Type'], 'application/json');
  assert.equal(request.headers['X-Empresa-Id'], undefined);
  assert.deepEqual(JSON.parse(request.body), { nombre: 'Cliente de prueba' });
  assert.deepEqual(result, { data: { id: 12 } });
});

test('devuelve null para respuestas exitosas sin contenido', async () => {
  globalThis.fetch = async () => new Response(null, { status: 204 });

  assert.equal(await apiRequest('/sesion'), null);
});

test('convierte errores HTTP y errores de validación a ApiError', async () => {
  globalThis.fetch = async () => new Response(JSON.stringify({
    message: 'Los datos no son válidos.',
    errors: { nombre: ['El nombre es obligatorio.'] },
  }), {
    status: 422,
    headers: { 'Content-Type': 'application/json' },
  });

  await assert.rejects(apiRequest('/terceros'), (error) => {
    assert.ok(error instanceof ApiError);
    assert.equal(error.status, 422);
    assert.equal(error.message, 'El nombre es obligatorio.');
    assert.equal(error.payload.message, 'Los datos no son válidos.');

    return true;
  });
});

test('limpia el PAT y notifica cuando la API devuelve 401', async () => {
  const removidos = [];
  const eventos = [];
  let tokenActual = 'pat-expirado';
  globalThis.sessionStorage = {
    getItem: () => tokenActual,
    removeItem: (clave) => { removidos.push(clave); tokenActual = null; },
  };
  globalThis.window = { dispatchEvent: (evento) => eventos.push(evento.type) };
  globalThis.fetch = async () => new Response(JSON.stringify({ message: 'No autenticado.' }), {
    status: 401,
    headers: { 'Content-Type': 'application/json' },
  });

  await assert.rejects(apiRequest('/usuario', { token: 'pat-expirado' }), (error) => error.status === 401);

  assert.deepEqual(removidos, ['camdix_token']);
  assert.deepEqual(eventos, ['camdix:unauthorized']);
});

test('un 401 del portal limpia solo su PAT y conserva la sesión empresarial', async () => {
  const removidos = [];
  const eventos = [];
  let tokenActual = 'pat-plataforma';
  globalThis.sessionStorage = {
    getItem: () => tokenActual,
    removeItem: (clave) => { removidos.push(clave); tokenActual = null; },
  };
  globalThis.window = { dispatchEvent: (evento) => eventos.push(evento.type) };
  globalThis.fetch = async () => new Response(JSON.stringify({ message: 'Token expirado.' }), {
    status: 401,
    headers: { 'Content-Type': 'application/json' },
  });

  await assert.rejects(apiRequest('/plataforma/auth/me', { token: 'pat-plataforma', session: 'plataforma' }), (error) => error.status === 401);

  assert.deepEqual(removidos, ['camdix_plataforma_token']);
  assert.deepEqual(eventos, ['camdix:plataforma:unauthorized']);
});

test('descarga CSV con Bearer y Accept apropiados', async () => {
  let request;
  globalThis.fetch = async (url, options) => {
    request = { url, ...options };
    return new Response('fecha,total\n2026-12-09,20.00\n', {
      status: 200,
      headers: { 'Content-Type': 'text/csv' },
    });
  };

  const blob = await apiBlob('/reportes/ventas/exportar', { token: 'pat-exportacion' });

  assert.equal(request.url, '/api/reportes/ventas/exportar');
  assert.equal(request.headers.Authorization, 'Bearer pat-exportacion');
  assert.equal(request.headers.Accept, 'application/json, text/csv');
  assert.equal(await blob.text(), 'fecha,total\n2026-12-09,20.00\n');
});

test('una descarga CSV con 401 limpia el PAT y notifica el vencimiento', async () => {
  const removidos = [];
  const eventos = [];
  let tokenActual = 'pat-expirado';
  globalThis.sessionStorage = {
    getItem: () => tokenActual,
    removeItem: (clave) => { removidos.push(clave); tokenActual = null; },
  };
  globalThis.window = { dispatchEvent: (evento) => eventos.push(evento.type) };
  globalThis.fetch = async () => new Response(JSON.stringify({ message: 'Token expirado.' }), {
    status: 401,
    headers: { 'Content-Type': 'application/json' },
  });

  await assert.rejects(apiBlob('/reportes/ventas/exportar', { token: 'pat-expirado' }), (error) => {
    assert.ok(error instanceof ApiError);
    assert.equal(error.status, 401);
    assert.equal(error.message, 'Token expirado.');
    return true;
  });

  assert.deepEqual(removidos, ['camdix_token']);
  assert.deepEqual(eventos, ['camdix:unauthorized']);
});

test('un 401 tardío de un PAT anterior no elimina ni cierra la sesión reemplazante', async () => {
  const removidos = [];
  const eventos = [];
  const tokenPorClave = new Map([
    ['camdix_token', 'pat-empresa-nuevo'],
    ['camdix_plataforma_token', 'pat-plataforma-nuevo'],
  ]);
  globalThis.sessionStorage = {
    getItem: (clave) => tokenPorClave.get(clave) ?? null,
    removeItem: (clave) => { removidos.push(clave); tokenPorClave.delete(clave); },
  };
  globalThis.window = { dispatchEvent: (evento) => eventos.push(evento.type) };
  globalThis.fetch = async () => new Response(JSON.stringify({ message: 'Token anterior expirado.' }), {
    status: 401,
    headers: { 'Content-Type': 'application/json' },
  });

  await assert.rejects(apiRequest('/empresas', { token: 'pat-empresa-anterior' }), (error) => error.status === 401);
  await assert.rejects(apiRequest('/plataforma/auth/me', { token: 'pat-plataforma-anterior', session: 'plataforma' }), (error) => error.status === 401);

  assert.deepEqual(removidos, []);
  assert.deepEqual(eventos, []);
  assert.equal(tokenPorClave.get('camdix_token'), 'pat-empresa-nuevo');
  assert.equal(tokenPorClave.get('camdix_plataforma_token'), 'pat-plataforma-nuevo');
});

test('normaliza colecciones y metadatos paginados', () => {
  const payload = { usuarios: { data: [{ id: 1 }], current_page: 1, total: 1 } };

  assert.deepEqual(collectionFrom(payload, 'usuarios'), [{ id: 1 }]);
  assert.deepEqual(collectionFrom([{ id: 2 }]), [{ id: 2 }]);
  assert.deepEqual(collectionFrom({ usuarios: null }, 'usuarios'), []);
  assert.deepEqual(paginationFrom(payload, 'usuarios'), payload.usuarios);
  assert.equal(paginationFrom([{ id: 2 }]), null);
});

test('representa una falla de red sin exponer la excepción nativa', async () => {
  globalThis.fetch = async () => {
    throw new Error('fallo interno de transporte');
  };

  await assert.rejects(apiRequest('/empresas'), (error) => {
    assert.ok(error instanceof ApiError);
    assert.equal(error.status, 0);
    assert.equal(error.message, 'No se pudo conectar con la API. Comprueba que Laravel esté iniciado.');
    assert.equal(error.message.includes('fallo interno de transporte'), false);

    return true;
  });
});
