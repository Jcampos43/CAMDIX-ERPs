import { expect, test } from '@playwright/test';

const usuario = { id: 955, name: 'Planificador de producción', email: 'ordenes-fabricacion@example.test' };
const empresa = { id: 93, razon_social: 'Manufactura de prueba S.A.C.', nombre_comercial: 'Planta demo', numero_documento: '20999999992', codigo_moneda: 'PEN' };
const almacen = { id: 14, codigo: 'ALM-ENS', nombre: 'Almacén de ensayo', activo: true };
const componente = {
  id: 801,
  producto: { id: 1202, codigo: 'MAT-BASE', nombre: 'Material base demo' },
  unidad_medida: { codigo: 'KGM', simbolo: 'kg' },
  cantidad_base: '2.000000',
  merma_porcentaje: '0.0000',
  cantidad_requerida: '10.000000',
};
const orden = {
  id: 77,
  codigo: 'OP-077',
  estado: 'planificada',
  cantidad_objetivo: '5.000000',
  formula: { id: 20, codigo: 'FORM-20', nombre: 'Mezcla demo' },
  version: { id: 30, numero_version: 1, unidad_medida: { codigo: 'NIU', simbolo: 'und' }, componentes: [componente] },
  componentes: [componente],
};

function crearReserva({ cantidad = '5.000000', cantidadConsumida = '0.000000', cantidadMermada = '0.000000', cantidadLiberada = '0.000000', estado = 'activa', eventos = [], controlaLotes = false, controlaSeries = false } = {}) {
  return {
    id: 990,
    orden_produccion_id: orden.id,
    componente: { id: componente.id, producto_codigo: componente.producto.codigo, producto_nombre: componente.producto.nombre, cantidad_requerida: componente.cantidad_requerida },
    producto_id: componente.producto.id,
    controla_lotes: controlaLotes,
    controla_series: controlaSeries,
    producto_codigo: componente.producto.codigo,
    producto_nombre: componente.producto.nombre,
    almacen: { ...almacen },
    cantidad_reservada: cantidad,
    cantidad_consumida: cantidadConsumida,
    cantidad_mermada: cantidadMermada,
    cantidad_liberada: cantidadLiberada,
    cantidad_activa: (Number(cantidad) - Number(cantidadConsumida) - Number(cantidadMermada) - Number(cantidadLiberada)).toFixed(6),
    estado,
    eventos,
  };
}

async function iniciarEmpresa(page, permisos, { soloLectura = false, reservasIniciales = [], prepararOrden } = {}) {
  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const method = request.method();
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

    if (path === '/api/auth/login' && method === 'POST') return responder(200, { token: 'pat-fabricacion-ordenes' });
    if (path === '/api/auth/me') return responder(200, { user: usuario });
    if (path === '/api/empresas') return responder(200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && method === 'GET') return responder(409, { message: 'Selecciona una empresa.' });
    if (path === '/api/empresa-activa' && method === 'PUT') return responder(200, { empresa });
    if (path === '/api/suscripcion') return responder(200, { suscripcion: { estado: 'activa', puede_escribir: !soloLectura, solo_lectura: soloLectura, modulos_habilitados: ['inventario', 'reportes'] } });
    if (path === '/api/permisos/efectivos') return responder(200, { empresa_id: empresa.id, permisos });
    if (path === '/api/fabricacion/ordenes' && method === 'GET') return responder(200, { ordenes: { data: [orden], current_page: 1, last_page: 1, per_page: 20, total: 1 } });
    if (path === `/api/fabricacion/ordenes/${orden.id}` && method === 'GET') return responder(200, { orden });
    if (path === `/api/fabricacion/ordenes/${orden.id}/reservas` && method === 'GET') return responder(200, { reservas: reservasIniciales });
    if (path === '/api/almacenes') return responder(200, { almacenes: { data: [almacen], current_page: 1, last_page: 1, per_page: 25, total: 1 } });
    return responder(200, {});
  });

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await page.getByLabel('Correo electrónico').fill(usuario.email);
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();
  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  await page.getByRole('button', { name: /Planta demo/ }).click();
  await expect(page.getByRole('heading', { name: /Hola/ })).toBeVisible();
  const accesoOrdenesInicio = page.getByRole('button', { name: /rdenes de producci/ });
  const accesoOrdenesMenu = page.locator('.erp-sidebar a[href="#/almacenes/ordenes-de-produccion"]');
  if (await accesoOrdenesInicio.isVisible()) await accesoOrdenesInicio.click();
  else {
    if (!(await accesoOrdenesMenu.isVisible())) await page.locator('.erp-sidebar button[aria-label="Almacenes"]').click();
    await accesoOrdenesMenu.click();
  }
  await expect(page.locator('#ordenes-produccion-title')).toBeVisible();
  if (prepararOrden) await prepararOrden();
  await page.getByRole('row').filter({ hasText: orden.codigo }).getByRole('button', { name: /Ver planificaci/ }).click();
  await expect(page.getByRole('heading', { name: orden.codigo })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Reservas de materiales' })).toBeVisible();
  await expect(page.getByText(/La planificacion no reserva materiales automaticamente/i)).toBeVisible();
  await expect(page.getByText(/reservas manuales reducen la disponibilidad, sin mover el stock fisico ni registrar movimientos de kardex/i)).toBeVisible();
}

test('reservas de fabricación: crea con clave idempotente, muestra estado y libera parcialmente', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.planificar', 'inventario.reservas.crear', 'inventario.reservas.liberar', 'inventario.almacenes.ver'];
  const reservas = [];
  const creaciones = [];
  const liberaciones = [];
  let primerEnvio = true;

  const prepararOrden = async () => {
    await page.route('**/api/fabricacion/ordenes/77/reservas**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
    if (path === '/api/fabricacion/ordenes/77/reservas' && request.method() === 'GET') return responder(200, { reservas });
    if (path === '/api/fabricacion/ordenes/77/reservas' && request.method() === 'POST') {
      const body = request.postDataJSON();
      creaciones.push(body);
      if (primerEnvio) {
        primerEnvio = false;
        reservas.push(crearReserva());
        return responder(503, { message: 'Respuesta temporalmente no disponible.' });
      }
      return responder(200, { message: 'La reserva ya habia sido registrada.', repetida: true, reserva: reservas[0] });
    }
    const liberar = path.match(/^\/api\/fabricacion\/ordenes\/77\/reservas\/(\d+)\/liberar$/);
    if (liberar && request.method() === 'POST') {
      const body = request.postDataJSON();
      liberaciones.push(body);
      const cantidadLiberada = (Number(reservas[0].cantidad_liberada) + Number(body.cantidad)).toFixed(6);
      reservas[0] = crearReserva({ cantidadLiberada, estado: cantidadLiberada === reservas[0].cantidad_reservada ? 'liberada' : 'parcial', eventos: [{ tipo: 'liberada', cantidad: body.cantidad, motivo: body.motivo, created_at: '2026-12-18 10:00:00' }] });
      return responder(200, { message: 'Reserva de material liberada.', repetida: false, reserva: reservas[0] });
    }
    return responder(200, {});
    });
    await page.route('**/api/almacenes**', async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ almacenes: { data: [almacen], current_page: 1, last_page: 1, per_page: 25, total: 1 } }) }));
  };
  await iniciarEmpresa(page, permisos, { prepararOrden });
  await page.getByRole('button', { name: 'Reservar material' }).click();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  await page.getByLabel('Buscar almacen activo').fill(almacen.codigo);
  await page.getByLabel('Almacen activo', { exact: true }).selectOption(String(almacen.id));
  await page.getByLabel('Cantidad a reservar').fill('5.000000');
  await page.getByRole('button', { name: 'Confirmar reserva' }).click();
  await expect(page.getByRole('alert')).toContainText('Respuesta temporalmente no disponible.');
  const clavePrimerIntento = creaciones[0]?.clave_idempotencia;
  expect(clavePrimerIntento).toMatch(/^[0-9a-f-]{36}$/i);
  await page.getByRole('button', { name: 'Confirmar reserva' }).click();
  await expect(page.getByText('5.000000').first()).toBeVisible();
  expect(creaciones).toHaveLength(2);
  expect(creaciones[1]).toEqual(creaciones[0]);
  expect(creaciones[0]).toMatchObject({ componente_id: componente.id, almacen_id: almacen.id, cantidad: '5.000000' });
  expect(creaciones[0]).not.toHaveProperty('empresa_id');
  await expect(page.getByText('activa', { exact: true })).toBeVisible();

  await page.getByRole('button', { name: 'Liberar', exact: true }).click();
  await page.getByLabel('Cantidad a liberar').fill('2.000000');
  await page.getByLabel('Motivo').fill('Ajuste de planificación del lote');
  await page.getByRole('button', { name: 'Confirmar liberacion' }).click();
  await expect(page.getByText('3.000000').first()).toBeVisible();
  await expect(page.getByText('parcial', { exact: true })).toBeVisible();
  expect(liberaciones).toHaveLength(1);
  expect(liberaciones[0]).toMatchObject({ cantidad: '2.000000', motivo: 'Ajuste de planificación del lote' });
  expect(liberaciones[0].clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(liberaciones[0]).not.toHaveProperty('empresa_id');
});

test('reservas de fabricación: advierte cuando falta acceso al catálogo de almacenes', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.planificar', 'inventario.reservas.crear', 'inventario.reservas.liberar'];
  const solicitudesAlmacenes = [];
  page.on('request', (request) => {
    if (new URL(request.url()).pathname.startsWith('/api/almacenes')) solicitudesAlmacenes.push(request.url());
  });
  await iniciarEmpresa(page, permisos);
  await expect(page.locator('.formula-permission-note')).toContainText('no consultar el catálogo de almacenes');
  await expect(page.getByRole('button', { name: 'Reservar material' })).toHaveCount(0);
  expect(solicitudesAlmacenes).toHaveLength(0);
});

test('reservas de fabricación: solo lectura permite consultar, pero no reservar ni liberar', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.planificar', 'inventario.reservas.crear', 'inventario.reservas.liberar', 'inventario.almacenes.ver'];
  await iniciarEmpresa(page, permisos, { soloLectura: true, reservasIniciales: [crearReserva()] });
  await expect(page.locator('.formula-reservation-panel tbody tr').filter({ hasText: 'MAT-BASE' })).toContainText('5.000000');
  await expect(page.getByRole('button', { name: 'Reservar material' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Liberar', exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Registrar merma', exact: true })).toHaveCount(0);
});

test('fabricacion: registra consumo parcial con clave idempotente y refresca saldo activo', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.consumir'];
  let reserva = crearReserva();
  let estadoOrden = 'planificada';
  const consumos = [];
  const prepararOrden = async () => {
    await page.route('**/api/fabricacion/ordenes/77/reservas**', async (route) => {
      const request = route.request();
      const path = new URL(request.url()).pathname;
      const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
      if (path.endsWith('/reservas') && request.method() === 'GET') return responder(200, { reservas: [reserva] });
      const consumir = path.match(/\/reservas\/(\d+)\/consumir$/);
      if (consumir && request.method() === 'POST') {
        const body = request.postDataJSON();
        consumos.push(body);
        estadoOrden = 'en_proceso';
        reserva = crearReserva({ cantidadConsumida: body.cantidad, estado: 'parcial', eventos: [{ tipo: 'consumida', cantidad: body.cantidad }] });
        return responder(201, { message: 'Consumo de material registrado en inventario.', repetida: false, consumo: { id: 45, cantidad: body.cantidad } });
      }
      return responder(200, {});
    });
    await page.route(`**/api/fabricacion/ordenes/${orden.id}`, async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ orden: { ...orden, estado: estadoOrden } }) }));
  };

  await iniciarEmpresa(page, permisos, { prepararOrden });
  await page.getByRole('button', { name: 'Consumir', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Registrar consumo real' })).toBeVisible();
  await page.getByLabel('Cantidad consumida').fill('2.000000');
  await page.getByRole('button', { name: 'Confirmar consumo' }).click();
  await expect(page.getByText('3.000000').first()).toBeVisible();
  expect(consumos).toHaveLength(1);
  expect(consumos[0]).toMatchObject({ cantidad: '2.000000' });
  expect(consumos[0].clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(consumos[0]).not.toHaveProperty('empresa_id');
  await expect(page.getByRole('button', { name: 'Consumir', exact: true })).toBeVisible();
});

test('fabricacion: seleccion manual de lote registra motivo y no envia empresa_id', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.consumir', 'inventario.ver', 'inventario.lotes.seleccion_manual'];
  let reserva = crearReserva({ controlaLotes: true });
  let estadoOrden = 'planificada';
  const consumos = [];
  const lote = { id: 501, codigo_lote: 'LOTE-OP-MANUAL', fecha_vencimiento: '2027-12-31', saldos: [{ almacen_id: almacen.id, cantidad: '5.000000' }] };
  const prepararOrden = async () => {
    await page.route('**/api/inventario/lotes**', async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ lotes: { data: [lote], current_page: 1, last_page: 1, per_page: 100, total: 1 } }) }));
    await page.route('**/api/fabricacion/ordenes/77/reservas**', async (route) => {
      const request = route.request();
      const path = new URL(request.url()).pathname;
      const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
      if (path.endsWith('/reservas') && request.method() === 'GET') return responder(200, { reservas: [reserva] });
      if (path.endsWith('/consumir') && request.method() === 'POST') {
        const body = request.postDataJSON();
        consumos.push(body);
        estadoOrden = 'en_proceso';
        reserva = crearReserva({ cantidadConsumida: body.cantidad, estado: 'parcial', controlaLotes: true, eventos: [{ tipo: 'consumida', cantidad: body.cantidad, motivo: `Selección manual: ${body.motivo_seleccion_lote}` }] });
        return responder(201, { message: 'Consumo de material registrado en inventario.', repetida: false, consumo: { id: 46, cantidad: body.cantidad } });
      }
      return responder(200, {});
    });
    await page.route(`**/api/fabricacion/ordenes/${orden.id}`, async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ orden: { ...orden, estado: estadoOrden } }) }));
  };

  await iniciarEmpresa(page, permisos, { prepararOrden });
  await page.getByRole('button', { name: 'Consumir', exact: true }).click();
  await page.getByRole('button', { name: 'Elegir lote o series manualmente' }).click();
  await page.locator('.formula-manual-trace-row select').selectOption(String(lote.id));
  await page.getByLabel('Motivo de selección manual').fill('Uso del lote identificado para esta orden.');
  await page.getByRole('button', { name: 'Confirmar consumo' }).click();
  expect(consumos).toHaveLength(1);
  expect(consumos[0]).toMatchObject({
    cantidad: '5.000000',
    lotes: [{ lote_id: lote.id, cantidad: '5.000000' }],
    motivo_seleccion_lote: 'Uso del lote identificado para esta orden.',
  });
  expect(consumos[0].clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(consumos[0]).not.toHaveProperty('empresa_id');
});

test('fabricacion: seleccion manual exige una serie por unidad', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.consumir', 'inventario.ver', 'inventario.lotes.seleccion_manual'];
  let reserva = crearReserva({ controlaSeries: true });
  let estadoOrden = 'planificada';
  const consumos = [];
  const series = Array.from({ length: 5 }, (_, indice) => ({ id: 601 + indice, numero_serie: `SERIE-OP-${indice + 1}` }));
  const prepararOrden = async () => {
    await page.route('**/api/inventario/series**', async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ series: { data: series, current_page: 1, last_page: 1, per_page: 100, total: series.length } }) }));
    await page.route('**/api/fabricacion/ordenes/77/reservas**', async (route) => {
      const request = route.request();
      const path = new URL(request.url()).pathname;
      const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
      if (path.endsWith('/reservas') && request.method() === 'GET') return responder(200, { reservas: [reserva] });
      if (path.endsWith('/consumir') && request.method() === 'POST') {
        const body = request.postDataJSON();
        consumos.push(body);
        estadoOrden = 'en_proceso';
        reserva = crearReserva({ cantidadConsumida: body.cantidad, estado: 'parcial', controlaSeries: true });
        return responder(201, { message: 'Consumo de material registrado en inventario.', repetida: false, consumo: { id: 47, cantidad: body.cantidad } });
      }
      return responder(200, {});
    });
    await page.route(`**/api/fabricacion/ordenes/${orden.id}`, async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ orden: { ...orden, estado: estadoOrden } }) }));
  };

  await iniciarEmpresa(page, permisos, { prepararOrden });
  await page.getByRole('button', { name: 'Consumir', exact: true }).click();
  await page.getByRole('button', { name: 'Elegir lote o series manualmente' }).click();
  await page.locator('.formula-dialog select[multiple]').selectOption(series.slice(0, 4).map((serie) => String(serie.id)));
  await page.getByLabel('Motivo de selección manual').fill('Identificación individual requerida para producción.');
  await page.getByRole('button', { name: 'Confirmar consumo' }).click();
  await expect(page.getByRole('alert')).toContainText('Selecciona una serie distinta por cada unidad entera');
  await page.locator('.formula-dialog select[multiple]').selectOption(series.map((serie) => String(serie.id)));
  await page.getByRole('button', { name: 'Confirmar consumo' }).click();
  expect(consumos).toHaveLength(1);
  expect(consumos[0].series).toEqual(series.map((serie) => ({ serie_id: serie.id })));
  expect(consumos[0]).not.toHaveProperty('empresa_id');
});

test('fabricacion: registra merma autorizada con motivo y clave idempotente', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'fabricacion.ordenes.registrar_mermas'];
  let reserva = crearReserva();
  let estadoOrden = 'planificada';
  const mermas = [];
  const prepararOrden = async () => {
    await page.route('**/api/fabricacion/ordenes/77/reservas**', async (route) => {
      const request = route.request();
      const path = new URL(request.url()).pathname;
      const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
      if (path.endsWith('/reservas') && request.method() === 'GET') return responder(200, { reservas: [reserva] });
      const registrar = path.match(/\/reservas\/(\d+)\/mermas$/);
      if (registrar && request.method() === 'POST') {
        const body = request.postDataJSON();
        mermas.push(body);
        estadoOrden = 'en_proceso';
        reserva = crearReserva({ cantidadMermada: body.cantidad, estado: 'parcial', eventos: [{ tipo: 'mermada', cantidad: body.cantidad, motivo: body.motivo }] });
        return responder(201, { message: 'Merma de material registrada en el kardex.', repetida: false, merma: { id: 51, cantidad: body.cantidad, motivo: body.motivo } });
      }
      return responder(200, {});
    });
    await page.route(`**/api/fabricacion/ordenes/${orden.id}`, async (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ orden: { ...orden, estado: estadoOrden } }) }));
  };

  await iniciarEmpresa(page, permisos, { prepararOrden });
  await page.getByRole('button', { name: 'Registrar merma', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Registrar merma autorizada' })).toBeVisible();
  await page.getByLabel('Cantidad mermada').fill('2.000000');
  await page.getByLabel('Motivo de la merma').fill('Material danado durante preparacion');
  await page.getByRole('button', { name: 'Confirmar merma' }).click();
  await expect(page.locator('.formula-reservation-panel tbody tr').filter({ hasText: 'MAT-BASE' })).toContainText('3.000000');
  await expect(page.locator('.formula-reservation-panel tbody tr').filter({ hasText: 'MAT-BASE' })).toContainText('2.000000');
  expect(mermas).toHaveLength(1);
  expect(mermas[0]).toMatchObject({ cantidad: '2.000000', motivo: 'Material danado durante preparacion' });
  expect(mermas[0].clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(mermas[0]).not.toHaveProperty('empresa_id');
});

test('fabricacion: consulta y exporta el historial paginado de mermas sin exponer costos ni empresa_id', async ({ page }) => {
  const permisos = ['fabricacion.ordenes.ver', 'reportes.exportar'];
  const consultas = [];
  const prepararOrden = async () => {
    await page.route('**/api/fabricacion/mermas**', async (route) => {
      const request = route.request();
      const url = new URL(request.url());
      consultas.push({ method: request.method(), params: Object.fromEntries(url.searchParams.entries()) });
      if (url.pathname.endsWith('/exportar')) {
        return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFForden,cantidad\nOP-MERMA,0.500000\n' });
      }
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({
        reporte: {
          periodo: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
          paginacion: { pagina: Number(url.searchParams.get('pagina') || 1), por_pagina: 20, total: 1, ultima_pagina: 1 },
          datos: [{
            id: 21,
            orden_codigo: orden.codigo,
            producto_codigo: 'MAT-BASE',
            producto_nombre: 'Material base demo',
            almacen_codigo: almacen.codigo,
            almacen_nombre: almacen.nombre,
            cantidad: '0.500000',
            motivo: 'Daño documentado en preparación',
            usuario_nombre: usuario.name,
            movimiento_id: 88,
            tipo_movimiento: 'merma_produccion',
            registrada_at: '2026-12-19T10:30:00-05:00',
          }],
        },
      }) });
    });
  };

  await iniciarEmpresa(page, permisos, { prepararOrden });
  await page.getByRole('button', { name: 'Historial de mermas' }).click();
  await expect(page.getByRole('heading', { name: 'Historial de mermas de producción' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Historial de mermas de producción' })).toContainText('Daño documentado en preparación');
  await expect(page.getByRole('table', { name: 'Historial de mermas de producción' })).toContainText('0.500000');
  expect(consultas).toHaveLength(1);
  expect(consultas[0].method).toBe('GET');
  expect(consultas[0].params).toMatchObject({ pagina: '1', por_pagina: '20' });
  expect(consultas[0].params).not.toHaveProperty('empresa_id');
  const descarga = page.waitForEvent('download');
  await page.locator('#fabricacion-historial-mermas').getByRole('button', { name: 'Exportar CSV' }).click();
  expect((await descarga).suggestedFilename()).toMatch(/^mermas_produccion_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(consultas).toHaveLength(2);
  expect(consultas[1].params).toHaveProperty('desde');
  expect(consultas[1].params).toHaveProperty('hasta');
  expect(consultas[1].params).not.toHaveProperty('pagina');
  expect(consultas[1].params).not.toHaveProperty('empresa_id');
  await expect(page.getByRole('table', { name: 'Historial de mermas de producción' })).not.toContainText('costo_total_snapshot');
});
