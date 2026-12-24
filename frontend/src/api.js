const configuredBase = import.meta.env?.VITE_API_URL || '/api';
export const API_BASE = configuredBase.replace(/\/$/, '');

export class ApiError extends Error {
  constructor(message, status, payload) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.payload = payload;
  }
}

async function fetchResponse(path, { token, method = 'GET', body, signal, accept = 'application/json' } = {}) {
  const headers = { Accept: accept };
  if (token) headers.Authorization = `Bearer ${token}`;
  const multipart = typeof FormData !== 'undefined' && body instanceof FormData;
  if (body !== undefined && !multipart) headers['Content-Type'] = 'application/json';

  try {
    return await fetch(`${API_BASE}${path.startsWith('/') ? path : `/${path}`}`, {
      method,
      headers,
      body: body === undefined ? undefined : multipart ? body : JSON.stringify(body),
      signal,
    });
  } catch {
    throw new ApiError('No se pudo conectar con la API. Comprueba que Laravel esté iniciado.', 0, null);
  }
}

async function payloadDesdeRespuesta(response) {
  const text = response.status === 204 ? '' : await response.text();
  let payload = null;
  if (text) {
    try {
      payload = JSON.parse(text);
    } catch {
      payload = { message: text.slice(0, 240) };
    }
  }
  return payload;
}

function lanzarErrorRespuesta(response, payload, session, requestToken) {
  if (response.status === 401 && typeof window !== 'undefined') {
    const plataforma = session === 'plataforma';
    const tokenKey = plataforma ? 'camdix_plataforma_token' : 'camdix_token';
    const unauthorizedEvent = plataforma ? 'camdix:plataforma:unauthorized' : 'camdix:unauthorized';

    if (requestToken && sessionStorage.getItem(tokenKey) === requestToken) {
      sessionStorage.removeItem(tokenKey);
      window.dispatchEvent(new Event(unauthorizedEvent));
    }
  }

  const validation = payload?.errors ? Object.values(payload.errors).flat().join(' ') : '';
  return new ApiError(validation || payload?.message || `La solicitud falló (${response.status}).`, response.status, payload);
}

export async function apiRequest(path, { token, method = 'GET', body, signal, session = 'empresa' } = {}) {
  const response = await fetchResponse(path, { token, method, body, signal });
  if (!response.ok) throw lanzarErrorRespuesta(response, await payloadDesdeRespuesta(response), session, token);

  const payload = await payloadDesdeRespuesta(response);
  return payload;
}

export async function apiBlob(path, { token, signal, session = 'empresa' } = {}) {
  const response = await fetchResponse(path, { token, signal, accept: 'application/json, text/csv' });
  if (!response.ok) throw lanzarErrorRespuesta(response, await payloadDesdeRespuesta(response), session, token);

  return response.blob();
}

export function collectionFrom(payload, key) {
  const value = key ? payload?.[key] : payload;
  if (Array.isArray(value)) return value;
  if (Array.isArray(value?.data)) return value.data;
  return [];
}

export function paginationFrom(payload, key) {
  const value = key ? payload?.[key] : payload;
  return value && !Array.isArray(value) ? value : null;
}
