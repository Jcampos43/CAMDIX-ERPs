import { expect, test } from '@playwright/test';

function respuestaDePagina(numeroPagina) {
  const evento = numeroPagina === 1
    ? { fecha: '2026-12-20', fuente: 'transferencia', id: 31, origen_id: 31, moneda: 'USD', diferencia_cambio: '-5.00' }
    : { fecha: '2026-12-21', fuente: 'reversion_transferencia', id: 8, origen_id: 31, moneda: 'PEN', diferencia_cambio: '-5.00' };

  return {
    reporte: {
      clasificacion: 'operativa_no_contable',
      moneda_referencia_empresa: 'PEN',
      desde: '2026-12-01',
      hasta: '2026-12-24',
      resumen_por_fuente: [{ fuente: evento.fuente, moneda: evento.moneda, eventos: 1 }],
      eventos: { data: [evento], current_page: numeroPagina, last_page: 2, total: 2 },
    },
  };
}

test('consulta, pagina y exporta el reporte operativo con respuestas API simuladas', async ({ page }) => {
  const consultas = [];
  await page.route('**/api/reportes/diferencias-cambio-operativas*', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname.endsWith('/exportar')) {
      await route.fulfill({
        status: 200,
        headers: { 'Content-Type': 'text/csv; charset=UTF-8', 'X-Report-Classification': 'operativa-no-contable' },
        body: '\uFEFFFecha,Fuente,ID del evento,ID de origen,Moneda operativa,Diferencia registrada por operación\r\n2026-12-20,transferencia,31,31,USD,-5.00\r\n',
      });
      return;
    }

    const pagina = Number(url.searchParams.get('pagina') || 1);
    consultas.push(pagina);
    await route.fulfill({ status: 200, contentType: 'application/json', json: respuestaDePagina(pagina) });
  });
  await page.route('**/diferencias-cambio-operativas/exportar**', async (route) => {
    await route.fulfill({
      status: 200,
      headers: { 'Content-Type': 'text/csv; charset=UTF-8', 'X-Report-Classification': 'operativa-no-contable' },
      body: '\uFEFFFecha,Fuente,ID del evento,ID de origen,Moneda operativa,Diferencia registrada por operación\r\n2026-12-20,transferencia,31,31,USD,-5.00\r\n',
    });
  });

  await page.goto('/e2e/diferencias-cambio-operativas-harness.html');
  await expect(page.getByRole('heading', { name: 'Diferencias cambiarias operativas' })).toBeVisible();
  await expect(page.getByText('Empresa demostrativa')).toBeVisible();
  await expect(page.getByRole('cell', { name: 'transferencia' })).toBeVisible();
  await expect(page.getByRole('cell', { name: '-5.00' })).toBeVisible();
  await expect(page.getByText(/No es un reporte contable ni genera asientos/)).toBeVisible();

  await page.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByRole('cell', { name: 'reversion_transferencia' })).toBeVisible();
  await expect.poll(() => consultas).toContain(2);

  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar CSV completo' }).click();
  expect((await descarga).suggestedFilename()).toMatch(/^diferencias-cambio-operativas-\d{4}-\d{2}-\d{2}-\d{4}-\d{2}-\d{2}\.csv$/);
});

test('diferencia de cambio limita filtros a 366 días y usa fechas por separado de otros reportes', async ({ page }) => {
  const consultas = [];
  await page.route('**/api/reportes/diferencias-cambio-operativas*', async (route) => {
    const url = new URL(route.request().url());
    const periodo = { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') };
    consultas.push(periodo);
    await route.fulfill({ status: 200, contentType: 'application/json', json: respuestaDePagina(1) });
  });

  await page.goto('/e2e/diferencias-cambio-operativas-harness.html');
  const desde = page.getByRole('textbox', { name: 'Fecha inicial del reporte cambiario' });
  const hasta = page.getByRole('textbox', { name: 'Fecha final del reporte cambiario' });
  await expect(desde).toBeVisible();
  await expect(hasta).toBeVisible();
  await desde.fill('2026-01-01');
  await hasta.fill('2027-01-02');
  await expect(page.getByRole('alert')).toContainText('no puede superar 366 días calendario');
  await expect(page.getByRole('button', { name: 'Actualizar' })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Exportar CSV completo' })).toBeDisabled();
  expect(consultas.some((periodo) => periodo.desde === '2026-01-01' && periodo.hasta === '2027-01-02')).toBe(false);
});
