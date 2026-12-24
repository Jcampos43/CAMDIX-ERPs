import { expect, test } from '@playwright/test';
import process from 'node:process';


const apiBase = process.env.CAMDIX_E2E_API_URL?.replace(/\/$/, '');
const enabled = process.env.CAMDIX_E2E_LARAVEL === '1' && Boolean(apiBase);

// The test carries a PAT in requests; do not retain traces with authorization headers.
test.use({ trace: 'off' });

function fechaLocal() {
  const hoy = new Date();
  return `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;
}

test('integración real de solicitudes de compra: crear, aprobar, convertir idempotentemente y no alterar inventario/CxP', async ({ page, request }) => {
  test.skip(!enabled, 'Requiere CAMDIX_E2E_LARAVEL=1 y CAMDIX_E2E_API_URL apuntando al Laravel del esquema MariaDB aislado.');
  test.setTimeout(180_000);
  page.setDefaultTimeout(20_000);

  const suffix = `${Date.now()}-${Math.floor(Math.random() * 1_000_000)}`;
  const nombreUsuario = 'Usuario Solicitudes E2E';
  const correo = `solicitud-e2e-${suffix}@camdix.test`;
  const contrasena = `Camdix-E2E-${suffix}-Seguro`;
  const nombreEmpresa = `Empresa Solicitudes E2E ${suffix}`;
  const numeroDocumento = `20${String(Date.now()).slice(-9)}`;

  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia sesi[oó]n/ })).toBeVisible();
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

  const token = await page.evaluate(() => sessionStorage.getItem('camdix_token'));
  expect(token).toBeTruthy();
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const enviarJson = async (ruta, datos, estado = 201) => {
    const respuesta = await request.post(`${apiBase}${ruta}`, { headers, data: datos });
    expect(respuesta.status(), ruta).toBe(estado);
    return respuesta.json();
  };
  const consultarJson = async (ruta) => {
    const respuesta = await request.get(`${apiBase}${ruta}`, { headers });
    expect(respuesta.status(), ruta).toBe(200);
    return respuesta.json();
  };

  const codigo = suffix.replace(/\D/g, '').slice(-12);
  const digitosProveedor = `${Date.now()}${Math.floor(Math.random() * 1_000_000)}`.slice(-9);
  const proveedor = await enviarJson('/terceros', {
    tipo_documento: '6',
    numero_documento: `20${digitosProveedor}`,
    razon_social: `Proveedor Solicitud E2E ${codigo}`,
    es_proveedor: true,
  });
  const unidad = await enviarJson('/unidades-medida', {
    codigo: `UND-SOL-${codigo}`,
    descripcion: 'Unidad para solicitud E2E',
    simbolo: 'und',
  });
  const producto = await enviarJson('/productos', {
    codigo: `SKU-SOL-${codigo}`,
    nombre: `Producto solicitud E2E ${codigo}`,
    tipo: 'producto',
    unidad_medida_id: unidad.unidad_medida.id,
    precio_venta: '10.00',
    controla_existencias: true,
  });

  const motivo = `Reabastecimiento de prueba ${codigo}`;
  await page.goto('/#/compras/solicitudes');
  await expect(page.getByRole('heading', { name: 'Solicitudes de compra' })).toBeVisible();
  await page.getByRole('button', { name: 'Nueva solicitud' }).click();
  const dialogo = page.getByRole('dialog');
  await expect(dialogo.getByRole('heading', { name: 'Nueva solicitud de compra' })).toBeVisible();
  await dialogo.getByLabel('Motivo').fill(motivo);
  await dialogo.getByLabel('Producto línea 1').selectOption(String(producto.producto.id));
  await dialogo.getByLabel('Cantidad línea 1').fill('2.000006');
  await dialogo.getByRole('button', { name: 'Guardar borrador' }).click();

  let fila = page.getByRole('row').filter({ hasText: motivo });
  await expect(fila).toBeVisible();
  await fila.getByRole('button', { name: 'Enviar' }).click();
  await expect(fila.getByText('Pendiente')).toBeVisible();
  await fila.getByRole('button', { name: 'Aprobar' }).click();
  await expect(fila.getByText('Aprobada')).toBeVisible();

  const listada = await consultarJson(`/solicitudes-compra?buscar=${encodeURIComponent(motivo)}&por_pagina=10`);
  const solicitud = listada.solicitudes.data.find((item) => item.motivo === motivo);
  expect(solicitud?.estado).toBe('aprobada');
  expect(solicitud?.detalles[0]?.cantidad_requerida).toBe('2.000006');

  const existenciasAntes = await consultarJson(`/inventario/existencias?producto_id=${producto.producto.id}&por_pagina=100`);
  const cuentasAntes = await consultarJson(`/cuentas-por-pagar?proveedor_id=${proveedor.tercero.id}&por_pagina=100`);
  expect(existenciasAntes.existencias.total).toBe(0);
  expect(cuentasAntes.cuentas_por_pagar.total).toBe(0);

  await fila.getByRole('button', { name: 'Crear orden' }).click();
  const conversion = page.getByRole('dialog');
  await conversion.getByLabel('Proveedor').selectOption(String(proveedor.tercero.id));
  const numeroOrden = `OC-SOL-${solicitud.id}`;
  await conversion.getByLabel('Número de orden').fill(numeroOrden);
  await conversion.getByLabel('Fecha').fill(fechaLocal());
  await conversion.getByRole('spinbutton', { name: /Precio unitario de/ }).fill('4.2500000000');
  await conversion.getByRole('button', { name: 'Crear orden borrador' }).click();

  fila = page.getByRole('row').filter({ hasText: motivo });
  await expect(fila.getByText('Convertida')).toBeVisible();
  const ordenListado = await consultarJson(`/compras?buscar=${encodeURIComponent(numeroOrden)}&por_pagina=10`);
  expect(ordenListado.compras.total).toBe(1);
  const orden = ordenListado.compras.data.find((item) => item.numero === numeroOrden);
  expect(orden?.estado).toBe('borrador');

  // Una repetición sin cuerpo devuelve la misma orden ligada a la solicitud.
  const repeticion = await enviarJson(`/solicitudes-compra/${solicitud.id}/convertir`, {}, 200);
  expect(repeticion.compra.id).toBe(orden.id);
  const ordenesTrasRepetir = await consultarJson(`/compras?buscar=${encodeURIComponent(numeroOrden)}&por_pagina=10`);
  expect(ordenesTrasRepetir.compras.total).toBe(1);

  const existenciasDespues = await consultarJson(`/inventario/existencias?producto_id=${producto.producto.id}&por_pagina=100`);
  const cuentasDespues = await consultarJson(`/cuentas-por-pagar?proveedor_id=${proveedor.tercero.id}&por_pagina=100`);
  expect(existenciasDespues.existencias.total).toBe(0);
  expect(cuentasDespues.cuentas_por_pagar.total).toBe(0);
});
