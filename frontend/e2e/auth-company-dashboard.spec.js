import { expect, test } from '@playwright/test';
import { Buffer } from 'node:buffer';
import { escanearContrasteVisible, escanearNombresAccesibles } from './accesibilidad.js';
import {
  enlaceNavegacion,
  enlaceNavegacionEnArbol,
  grupoNavegacion,
  mostrarEnlaceNavegacion,
  navegarA,
} from './navegacion-erp.js';

async function seleccionarPrimeraOpcionRemota(dialog, etiqueta) {
  const control = dialog.getByRole('combobox', { name: etiqueta, exact: true });
  await control.focus();
  const listboxId = await control.getAttribute('aria-controls');
  await expect(dialog.locator(`#${listboxId} [role="option"]`).first()).toBeVisible();
  await control.press('ArrowDown');
  await control.press('Enter');
  await expect(control).toHaveAttribute('aria-expanded', 'false');
  return control;
}

const usuario = {
  id: 41,
  name: 'Jorge Campos',
  email: 'jorge@example.test',
};

const empresa = {
  id: 7,
  razon_social: 'Empresa Demo S.A.C.',
  nombre_comercial: 'Empresa Demo',
  numero_documento: '20123456789',
  codigo_moneda: 'PEN',
};
const segundaEmpresa = {
  id: 8,
  razon_social: 'Empresa Segura S.A.C.',
  nombre_comercial: 'Empresa Segura',
  numero_documento: '20111111111',
  codigo_moneda: 'PEN',
};

const cuentaBancaria = {
  id: 9,
  codigo: 'BCP-001',
  nombre: 'Cuenta BCP',
  moneda: 'PEN',
  activo: true,
};

const cuentaBancariaUsd = {
  id: 10,
  codigo: 'BCP-USD',
  nombre: 'Cuenta BCP USD',
  moneda: 'USD',
  activo: true,
};

const documentoFinanciero = {
  id: 321,
  numero: 'DFV-000321',
  fecha: '2026-12-08',
  condicion_pago: 'credito',
  moneda: 'PEN',
  total: '118.00',
  cliente: { razon_social: 'Cliente de prueba' },
  pedido: { numero: 'PV-000321' },
  cuenta_por_cobrar: { id: 654, importe_total: '118.00', cuotas: [] },
  detalles: [{ id: 1, nombre_producto: 'Producto demo', cantidad: '1.000000', precio_unitario: '100.00', impuesto: '18.00', total: '118.00' }],
};

function aCentimos(valor) {
  const [enteros, decimales = ''] = String(valor).split('.');

  return BigInt(enteros) * 100n + BigInt(decimales.padEnd(2, '0'));
}

function desdeCentimos(valor) {
  return `${(valor / 100n).toString()}.${String(valor % 100n).padStart(2, '0')}`;
}
const cotizacionImprimible = {
  id: 71,
  numero: 'COT-000071',
  fecha: '2026-12-11',
  vigente_hasta: '2026-12-31',
  estado: 'borrador',
  moneda: 'PEN',
  tipo_cambio: '1.00000000',
  condicion_pago: 'contado',
  subtotal: '50.00',
  total_descuento: '0.00',
  base_imponible: '50.00',
  total_impuesto: '9.00',
  total: '59.00',
  cliente: { razon_social: 'Cliente de prueba' },
  detalles: [{ id: 711, codigo_producto: 'P-01', nombre_producto: 'Producto demo', tipo_producto: 'producto', cantidad: '1.000000', precio_unitario: '50.00', subtotal: '50.00', impuesto: '9.00', total: '59.00' }],
  cuotas: [],
};

async function interceptarApi(page, permisos, { politicaContableE2E = false, importacionesSelectorPaginasE2E = false, produccionSelectorPaginasE2E = false, demorarPrevisualizacionProduccionEmpresaAE2E = false, fallarPermisosUnaVez = false, simularFalloPerfilEmpresaHastaReintentar = false, simularFalloSeriesHastaReintentar = false, simularFalloAfectacionesTributariasHastaReintentar = false, simularFalloIndicadorProductos = false, demorarIndicadorEmpresaA = false, demorarReporteFinancieroEmpresaA = false, demorarFacturasProveedorEmpresaA = false, demorarSaldosFavorEmpresaA = false, notaCreditoDisponibleEnSaldos = false, anticiposAplicablesDesdeReporte = false, reembolsosCobro = false, reembolsoReabreCuota = false, demorarAplicacionAnticipo = false, demorarResumenOperativoEmpresaA = false, resumenOperativoPorEmpresa = false, demorarServiciosDashboardEmpresaA = false, serviciosDashboardPorEmpresa = false, demorarProductosDespachadosEmpresaA = false, productosDespachadosPorEmpresa = false, simularFalloServicios = false, simularFalloInventario = false, fallarCargaPermisosRol = false, datosRolesResponsive = false, datosUsuariosAcciones = false, notaVentaRelacionadaE2E = false, saldoCuotaPrecargada = '75.00', empresas = [empresa], permisosPorEmpresa = {}, suscripcion = { estado: 'activa', puede_escribir: true, solo_lectura: false } } = {}) {
  const solicitudes = [];
  const selecciones = [];
  let intentosPermisos = 0;
  let empresaActiva = null;
  const conciliacion = { extracto: null, body: null, matchBodies: [], unmatchBodies: [] };
  const creditos = { aplicaciones: [] };
  const devolucionesVenta = { registradas: [], creditos: [], reversionesCredito: [], reversionesDevolucion: [] };
  const tesoreria = { transferencia: null, cobro: null, pago: null, aplicacionesCobros: [], aplicacionesPagos: [], reembolsosCobros: [] };
  const controlAplicacionAnticipo = { pendiente: false, liberar: null };
  const documentosProveedor = { body: null, retrasarBorradores: false, anulacion: null };
  const parametrosConfiguracion = {
    valores: [{ id: 1, clave: 'zona_horaria', tipo: 'texto', valor: 'America/Bogota', updated_at: '2026-12-09 10:00:00' }],
    escrituras: [],
    eliminaciones: [],
  };
  const politicaContable = { escrituras: [], importaciones: [], importacionesDesdeEmbarque: [], producciones: [] };
  const controlPerfilEmpresa = { intentosCarga: 0, fallos: 0, permitirRecuperacion: false };
  const controlSeries = { intentosCarga: 0, fallos: 0, escrituras: 0, permitirRecuperacion: false };
  const controlAfectacionesTributarias = { intentosCarga: 0, fallos: 0, escrituras: 0, permitirRecuperacion: false };
  const controlIndicadorProductos = { fallos: 0, permitirRecuperacion: false, empresaAPendiente: false, liberarEmpresaA: null };
  const controlReporteFinanciero = { empresaAPendiente: false, liberarEmpresaA: null };
  const controlFacturasProveedor = { empresaAPendiente: false, liberarEmpresaA: null };
  const controlSaldosFavor = { empresaAPendiente: false, liberarEmpresaA: null };
  let liberarSaldosFavorEmpresaA;
  const esperaSaldosFavorEmpresaA = new Promise((resolve) => { liberarSaldosFavorEmpresaA = resolve; });
  controlSaldosFavor.liberarEmpresaA = liberarSaldosFavorEmpresaA;
  const controlResumenOperativo = { empresaAPendiente: false, liberarEmpresaA: null };
  let liberarResumenOperativoEmpresaA;
  const esperaResumenOperativoEmpresaA = new Promise((resolve) => { liberarResumenOperativoEmpresaA = resolve; });
  controlResumenOperativo.liberarEmpresaA = liberarResumenOperativoEmpresaA;
  const controlServiciosDashboard = { empresaAPendiente: false, liberarEmpresaA: null };
  const controlProductosDespachados = { empresaAPendiente: false, liberarEmpresaA: null };
  const controlReporteVentas = { fallarProximaConsulta: false, fallarResumenProximaConsulta: false, fallarVentasHastaReintentar: false, fallarResumenHastaReintentar: false };
  const controlTerceros = { consultaDemorada: '' };
  const controlApiConnection = { fallarSiguiente: false };
  const sucursales = {
    registros: [{ id: 11, codigo: 'CENTRAL', nombre: 'Sucursal central', direccion: 'Av. Principal 100', telefono: '111222333', correo: 'central@example.test', es_principal: true, activo: true }],
    creados: [],
    actualizados: [],
    eliminados: [],
  };
  const controlCargaOrdenesFactura = { fallarProximaCarga: false, fallos: 0 };
  const anulacionCompra = { cuerpo: null };
  const controlDetalleCompraFactura = { fallarProximaConsulta: false, fallos: 0 };
  const controlCargaPedidosDocumentoVenta = { fallarProximaCarga: false, fallos: 0 };
  const controlCargaDocumentosPedidoVenta = { fallarProximaConsulta: false, fallos: 0 };

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const metodo = request.method();
    const path = url.pathname;
    const autorizacion = request.headers().authorization;
    solicitudes.push({ path, metodo, autorizacion, query: url.searchParams.toString(), empresa_id_efectiva: empresaActiva?.id ?? null });

    const responder = (status, body) => route.fulfill({
      status,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/login' && metodo === 'POST') {
      return responder(200, { token: 'pat-ui-e2e' });
    }

    if (path === '/api/auth/me') {
      if (controlApiConnection.fallarSiguiente) {
        controlApiConnection.fallarSiguiente = false;
        return responder(503, { message: 'La API no esta disponible.' });
      }
      return responder(200, { user: usuario });
    }
    if (path === '/api/empresas') return responder(200, { empresas });

    if (path === '/api/empresa-activa' && metodo === 'GET') {
      return empresaActiva
        ? responder(200, { empresa: empresaActiva })
        : responder(409, { message: 'Selecciona una empresa para continuar.' });
    }

    if (path === '/api/empresa-activa' && metodo === 'PUT') {
      const body = request.postDataJSON();
      selecciones.push(body);
      empresaActiva = empresas.find((item) => Number(item.id) === Number(body.empresa_id)) ?? null;
      return empresaActiva
        ? responder(200, { empresa: empresaActiva })
        : responder(404, { message: 'Empresa no disponible.' });
    }

    if (path === '/api/suscripcion') return responder(200, { suscripcion });

    if (path === '/api/permisos/efectivos') {
      intentosPermisos += 1;
      if (fallarPermisosUnaVez && intentosPermisos === 1) {
        return responder(503, { message: 'Servicio de permisos no disponible.' });
      }
      return responder(200, {
        empresa_id: empresaActiva?.id,
        permisos: permisosPorEmpresa[empresaActiva?.id] ?? permisos,
      });
    }

    if (path === '/api/empresa' && metodo === 'GET') {
      controlPerfilEmpresa.intentosCarga += 1;
      if (simularFalloPerfilEmpresaHastaReintentar && !controlPerfilEmpresa.permitirRecuperacion) {
        controlPerfilEmpresa.fallos += 1;
        return responder(503, { message: 'Perfil temporalmente no disponible.' });
      }
      return responder(200, { empresa: {
        id: 7,
        razon_social: 'Empresa Demo S.A.C.',
        nombre_comercial: 'Empresa Demo',
        tipo_documento: 'RUC',
        numero_documento: '20123456789',
        correo: 'empresa@example.test',
        telefono: '010203040',
        direccion: 'Av. Principal 123',
        codigo_pais: 'PE',
        codigo_moneda: 'PEN',
        zona_horaria: 'America/Lima',
      } });
    }

    if (path === '/api/usuarios' && metodo === 'GET') {
      if (datosUsuariosAcciones) {
        return responder(200, {
          usuarios: [{ id: 55, usuario: { id: 55, nombre: 'Ana Torres', correo: 'ana@example.test' }, membresia: { activa: true } }],
          paginacion: { pagina_actual: 1, por_pagina: 25, total: 1, ultima_pagina: 1 },
        });
      }
      if (permisos.includes('test.pagination.usuarios')) {
        const pagina = Number(url.searchParams.get('page') || 1);
        return responder(200, {
          usuarios: [{ id: pagina, usuario: { nombre: `Miembro página ${pagina}`, correo: `miembro${pagina}@example.test` }, membresia: { activa: true } }],
          paginacion: { pagina_actual: pagina, por_pagina: 1, total: 2, ultima_pagina: 2 },
        });
      }
      return responder(200, { usuarios: [], paginacion: { pagina_actual: 1, por_pagina: 25, total: 0, ultima_pagina: 1 } });
    }

    if (datosUsuariosAcciones && path === '/api/usuarios/55/roles' && metodo === 'GET') {
      return responder(200, { roles: [{ id: 71, name: 'Vendedor', codigo_sistema: 'vendedor' }] });
    }

    if (datosUsuariosAcciones && path === '/api/roles' && metodo === 'GET') {
      return responder(200, { roles: [{ id: 71, name: 'Vendedor', codigo_sistema: 'vendedor' }] });
    }

    if (fallarCargaPermisosRol && path === '/api/roles' && metodo === 'GET') {
      return responder(200, { roles: [{ id: 17, name: 'Gerente E2E', descripcion: 'Rol de prueba', codigo_sistema: null }] });
    }

    if (fallarCargaPermisosRol && path === '/api/roles/17/permisos' && metodo === 'GET') {
      return responder(503, { message: 'Los permisos del rol no están disponibles.' });
    }

    if (fallarCargaPermisosRol && path === '/api/permisos' && metodo === 'GET') {
      return responder(200, { permisos: [] });
    }

    if (datosRolesResponsive && path === '/api/roles' && metodo === 'GET') {
      return responder(200, { roles: [{ id: 17, name: 'Gerente E2E', descripcion: 'Rol de prueba', codigo_sistema: null }] });
    }

    if (datosRolesResponsive && path === '/api/roles/17/permisos' && metodo === 'GET') {
      return responder(200, { permisos: [] });
    }

    if (datosRolesResponsive && path === '/api/permisos' && metodo === 'GET') {
      return responder(200, { permisos: [
        { id: 1, name: 'productos.ver', description: 'Consultar productos', guard_name: 'web' },
        { id: 2, name: 'ventas.ver', description: 'Consultar ventas', guard_name: 'web' },
        { id: 3, name: 'plataforma.empresas.gestionar', description: 'No empresarial', guard_name: 'web' },
      ] });
    }

    if (path === '/api/configuracion' && metodo === 'GET') {
      return responder(200, { configuraciones: parametrosConfiguracion.valores });
    }

    if (politicaContableE2E && path === '/api/configuracion/politica-contable' && metodo === 'GET') {
      return responder(200, { politica_contable: {
        version: politicaContable.escrituras.length || null,
        estado: 'borrador',
        contabilizacion_definitiva_habilitada: false,
        configuracion: {
          marco: { niif_version: '2026', mapeo_cuentas: [] },
          importaciones: { base_distribucion_por_defecto: 'valor', almacenamiento_necesario_proceso: false },
          moneda_funcional: { codigo: null },
        },
      } });
    }

    if (politicaContableE2E && path === '/api/configuracion/politica-contable' && metodo === 'PUT') {
      const body = request.postDataJSON();
      politicaContable.escrituras.push(body);
      return responder(201, { message: 'Nueva versión de borrador.', politica_contable: {
        version: politicaContable.escrituras.length,
        estado: 'borrador',
        contabilizacion_definitiva_habilitada: false,
        aprobada: false,
        configuracion: {
          marco: { niif_version: '2026', mapeo_cuentas: [] },
          importaciones: { base_distribucion_por_defecto: body.configuracion.importaciones.base_distribucion_por_defecto, almacenamiento_necesario_proceso: body.configuracion.importaciones.almacenamiento_necesario_proceso },
          moneda_funcional: { codigo: null },
        },
      } });
    }

    if (politicaContableE2E && path === '/api/fabricacion/ordenes' && metodo === 'GET') {
      if (produccionSelectorPaginasE2E) {
        const pagina = Number(url.searchParams.get('page') || 1);
        const buscar = url.searchParams.get('buscar') || '';
        const esSegundaEmpresa = Number(empresaActiva?.id) === Number(segundaEmpresa.id);
        const ordenDeLaOtraEmpresa = esSegundaEmpresa
          ? { id: 301, codigo: 'OP-EMPRESA-B', estado: 'en_proceso', producto_nombre_snapshot: 'Producto B' }
          : { id: 251, codigo: 'OP-E2E-26', estado: 'en_proceso', producto_nombre_snapshot: 'Producto demo' };
        const ordenes = buscar
          ? [ordenDeLaOtraEmpresa]
          : esSegundaEmpresa
            ? [ordenDeLaOtraEmpresa]
          : pagina === 1
            ? Array.from({ length: 25 }, (_, indice) => ({ id: 200 + indice, codigo: `OP-E2E-${String(indice + 1).padStart(2, '0')}`, estado: 'en_proceso', producto_nombre_snapshot: 'Producto demo' }))
            : [ordenDeLaOtraEmpresa];
        return responder(200, { ordenes: {
          data: ordenes,
          current_page: buscar ? 1 : pagina,
          last_page: buscar || esSegundaEmpresa ? 1 : 2,
          total: buscar || esSegundaEmpresa ? 1 : 26,
        } });
      }
      return responder(200, { ordenes: [{ id: 51, codigo: 'OP-E2E-51', estado: 'en_proceso', producto_nombre_snapshot: 'Producto demo' }] });
    }

    if (politicaContableE2E && path === '/api/compras/embarques' && metodo === 'GET') {
      if (importacionesSelectorPaginasE2E) {
        const pagina = Number(url.searchParams.get('page') || 1);
        const buscar = url.searchParams.get('buscar') || '';
        const embarques = buscar
          ? [{ id: 126, referencia_transporte: 'BL-IMPORTACION-26', proveedor: { razon_social: 'Proveedor demo' }, cantidad_recepciones: 1 }]
          : pagina === 1
            ? Array.from({ length: 25 }, (_, indice) => ({ id: 100 + indice, referencia_transporte: `BL-IMPORTACION-${String(indice + 1).padStart(2, '0')}`, proveedor: { razon_social: 'Proveedor demo' }, cantidad_recepciones: 1 }))
            : [{ id: 126, referencia_transporte: 'BL-IMPORTACION-26', proveedor: { razon_social: 'Proveedor demo' }, cantidad_recepciones: 1 }];
        return responder(200, { seguimientos_importacion: {
          data: embarques,
          current_page: buscar ? 1 : pagina,
          last_page: buscar ? 1 : 2,
          total: buscar ? 1 : 26,
        } });
      }
      const embarque = Number(empresaActiva?.id) === Number(segundaEmpresa.id)
        ? { id: 72, referencia_transporte: 'BL-EMPRESA-B', proveedor: { razon_social: 'Proveedor B' }, cantidad_recepciones: 1 }
        : { id: 71, referencia_transporte: 'BL-IMPORTACION-E2E', proveedor: { razon_social: 'Proveedor demo' }, cantidad_recepciones: 1 };
      return responder(200, { seguimientos_importacion: { data: [
        embarque,
      ], current_page: 1, total: 1 } });
    }

    if (politicaContableE2E && path === '/api/compras/costos-importacion/previsualizar' && metodo === 'POST') {
      const body = request.postDataJSON();
      politicaContable.importaciones.push(body);
      return responder(200, { previsualizacion: {
        estado: 'preliminar_no_contabilizado', moneda_base: 'PEN', total_capitalizable_preliminar: '10.0000000000',
        lineas_destino: [{ referencia: body.lineas_destino[0].referencia, importe_costos_asignado_preliminar: '10.0000000000' }],
        costos_excluidos: [], contabilizacion_definitiva_habilitada: false, advertencia: 'Solo vista previa.',
      } });
    }

    if (politicaContableE2E && /^\/api\/compras\/embarques\/\d+\/costos-importacion\/previsualizar$/.test(path) && metodo === 'POST') {
      const body = request.postDataJSON();
      politicaContable.importacionesDesdeEmbarque.push({ path, body });
      return responder(200, { previsualizacion: {
        estado: 'preliminar_no_contabilizado', moneda_base: 'PEN', total_capitalizable_preliminar: '24.0000000000',
        lineas_destino: [{ referencia: 'REC-701-DET-800', importe_costos_asignado_preliminar: '24.0000000000' }],
        costos_excluidos: [], contabilizacion_definitiva_habilitada: false,
        advertencia: 'Simulación basada en una recepción vinculada. No persiste importes.',
      } });
    }

    if (politicaContableE2E && /^\/api\/fabricacion\/ordenes\/\d+\/costos-preliminares$/.test(path) && metodo === 'POST') {
      const body = request.postDataJSON();
      politicaContable.producciones.push({ path, body });
      if (demorarPrevisualizacionProduccionEmpresaAE2E && Number(empresaActiva?.id) === Number(empresa.id)) {
        await new Promise((resolve) => setTimeout(resolve, 350));
      }
      const codigoOrden = path.endsWith('/251/costos-preliminares') ? 'OP-E2E-26'
        : path.endsWith('/301/costos-preliminares') ? 'OP-EMPRESA-B' : 'OP-E2E-51';
      return responder(200, { previsualizacion: {
        orden: { codigo: codigoOrden }, moneda: 'PEN', estado: 'preliminar_no_contabilizado', advertencia: 'Solo vista previa.',
        costos: {
          costo_elegible_preliminar: '12.0000000000', costo_produccion_terminada_preliminar: '10.0000000000',
          wip_final_declarado: '2.0000000000', costo_unitario_terminado_preliminar: '1.2500000000',
          indirectos_fijos_asignados_por_capacidad_normal: '5.0000000000', indirectos_fijos_no_asignados: '5.0000000000',
        },
      } });
    }

    if (path === '/api/ventas/series' && metodo === 'GET' && permisos.includes('test.series.accessibility')) {
      return responder(200, { series: [
        { id: 31, tipo_documento: 'pedido_venta', codigo_serie: 'PV01', ultimo_correlativo: 4, longitud_correlativo: 6, predeterminada: false, activo: false },
        { id: 32, tipo_documento: 'cotizacion_venta', codigo_serie: 'C001', ultimo_correlativo: 8, longitud_correlativo: 6, predeterminada: false, activo: true },
      ] });
    }

    if (path === '/api/configuracion/afectaciones-tributarias' && metodo === 'GET') {
      controlAfectacionesTributarias.intentosCarga += 1;
      if (simularFalloAfectacionesTributariasHastaReintentar && !controlAfectacionesTributarias.permitirRecuperacion) {
        controlAfectacionesTributarias.fallos += 1;
        return responder(503, { message: 'Servicio temporalmente no disponible.' });
      }
      return responder(200, { afectaciones: { 1001: { nombre: 'Gravado', porcentaje: '18.0000', activo: true } } });
    }

    if (path === '/api/configuracion/afectaciones-tributarias' && metodo === 'PUT') {
      controlAfectacionesTributarias.escrituras += 1;
      const body = request.postDataJSON();
      return responder(200, { message: 'Afectaciones tributarias guardadas.', afectaciones: body.afectaciones });
    }

    if (simularFalloSeriesHastaReintentar && path === '/api/ventas/series' && metodo === 'GET') {
      controlSeries.intentosCarga += 1;
      if (!controlSeries.permitirRecuperacion) {
        controlSeries.fallos += 1;
        return responder(503, { message: 'Series temporalmente no disponibles.' });
      }
      return responder(200, { series: [{ id: 31, tipo_documento: 'pedido_venta', codigo_serie: 'PV01', ultimo_correlativo: 4, longitud_correlativo: 6, predeterminada: true, activo: true }] });
    }

    if (simularFalloSeriesHastaReintentar && path === '/api/ventas/series' && metodo === 'POST') {
      controlSeries.escrituras += 1;
      return responder(201, { message: 'Serie creada.' });
    }

    const parametroConfiguracion = path.match(/^\/api\/configuracion\/([^/]+)$/);
    if (parametroConfiguracion && metodo === 'PUT') {
      const clave = decodeURIComponent(parametroConfiguracion[1]);
      const body = request.postDataJSON();
      parametrosConfiguracion.escrituras.push({ clave, ...body });
      const existente = parametrosConfiguracion.valores.find((item) => item.clave === clave);
      const valorGuardado = String(body.valor);
      if (existente) Object.assign(existente, { tipo: body.tipo, valor: valorGuardado, updated_at: '2026-12-09 11:00:00' });
      else parametrosConfiguracion.valores.push({ id: parametrosConfiguracion.valores.length + 1, clave, tipo: body.tipo, valor: valorGuardado, updated_at: '2026-12-09 11:00:00' });
      return responder(200, { message: 'Configuración guardada correctamente.', configuracion: { clave, ...body } });
    }

    if (parametroConfiguracion && metodo === 'DELETE') {
      const clave = decodeURIComponent(parametroConfiguracion[1]);
      parametrosConfiguracion.eliminaciones.push(clave);
      parametrosConfiguracion.valores = parametrosConfiguracion.valores.filter((item) => item.clave !== clave);
      return responder(200, { message: 'Configuración eliminada correctamente.' });
    }

    if (path === '/api/terceros' && metodo === 'GET') {
      const busqueda = url.searchParams.get('buscar');
      const tipo = url.searchParams.get('tipo');
      if (permisos.includes('test.treasury.party.search') && busqueda === 'Cliente fuera del límite de 100' && tipo === 'cliente') {
        return responder(200, { terceros: { data: [{ id: 178, razon_social: 'Cliente fuera del límite de 100', numero_documento: '20222222222', tipo: 'cliente' }], current_page: 1, last_page: 1, total: 1 } });
      }
      if (permisos.includes('test.treasury.party.search') && busqueda === 'Proveedor fuera del límite de 100' && tipo === 'proveedor') {
        return responder(200, { terceros: { data: [{ id: 182, razon_social: 'Proveedor fuera del límite de 100', numero_documento: '20333333333', tipo: 'proveedor' }], current_page: 1, last_page: 1, total: 1 } });
      }
      if (busqueda === controlTerceros.consultaDemorada) {
        await new Promise((resolve) => setTimeout(resolve, 600));
        return responder(200, { terceros: { data: [{ id: 91, razon_social: 'Cliente resultado antiguo', tipo: 'cliente' }], current_page: 1, total: 1 } });
      }
      if (busqueda === 'Cliente nuevo') {
        return responder(200, { terceros: { data: [{ id: 92, razon_social: 'Cliente resultado vigente', tipo: 'cliente' }], current_page: 1, total: 1 } });
      }
      if (permisos.includes('test.remote.selectors')) {
        const pagina = Number(url.searchParams.get('page') || 1);
        const tercero = pagina === 1
          ? { id: 77, razon_social: 'Cliente página 1', numero_documento: '20111111111', tipo: 'cliente' }
          : { id: 178, razon_social: 'Cliente fuera de los primeros 100', numero_documento: '20222222222', tipo: 'cliente' };
        return responder(200, { terceros: { data: [tercero], current_page: pagina, last_page: 5, per_page: 25, total: 101 } });
      }
      if (permisos.includes('test.pagination.terceros')) {
        const pagina = Number(url.searchParams.get('page') || 1);
        const item = pagina === 1
          ? { id: 77, razon_social: 'Cliente de prueba', numero_documento: '20123456789', tipo: 'cliente' }
          : { id: 78, razon_social: 'Cliente página 2', numero_documento: '20222222222', tipo: 'cliente' };
        return responder(200, { terceros: { data: [item], current_page: pagina, last_page: 2, per_page: 1, from: pagina, to: pagina, total: 2 } });
      }
      const item = tipo === 'proveedor'
        ? { id: 82, razon_social: 'Proveedor demo', numero_documento: '20111111111', tipo: 'proveedor' }
        : { id: 77, razon_social: 'Cliente de prueba', numero_documento: '20123456789', tipo: 'cliente' };
      return responder(200, { terceros: { data: [item], current_page: 1, total: 1 } });
    }

    if (path === '/api/almacenes' && metodo === 'GET') {
      const activo = url.searchParams.get('activo');
      const almacen = activo === '0'
        ? { id: 2, codigo: 'SEC-02', nombre: 'Almacén secundario', direccion: '', activo: false }
        : { id: 1, codigo: 'PRI-01', nombre: 'Almacén principal', direccion: '', activo: true };
      return responder(200, { almacenes: { data: [almacen], current_page: 1, last_page: 1, per_page: 50, from: 1, to: 1, total: 1 } });
    }

    if (path === '/api/sucursales' && metodo === 'GET') return responder(200, { sucursales: sucursales.registros });

    if (path === '/api/sucursales' && metodo === 'POST') {
      const body = request.postDataJSON();
      sucursales.creados.push(body);
      const registro = { id: 12, ...body };
      sucursales.registros.push(registro);
      return responder(201, { message: 'Sucursal registrada correctamente.', sucursal: registro });
    }

    const rutaSucursal = path.match(/^\/api\/sucursales\/(\d+)$/);
    if (rutaSucursal && metodo === 'GET') {
      const registro = sucursales.registros.find((item) => item.id === Number(rutaSucursal[1]));
      return registro ? responder(200, { sucursal: registro }) : responder(404, { message: 'No encontrada.' });
    }

    if (rutaSucursal && ['PUT', 'PATCH'].includes(metodo)) {
      const body = request.postDataJSON();
      sucursales.actualizados.push(body);
      const registro = sucursales.registros.find((item) => item.id === Number(rutaSucursal[1]));
      if (!registro) return responder(404, { message: 'No encontrada.' });
      Object.assign(registro, body);
      return responder(200, { message: 'Sucursal actualizada correctamente.', sucursal: registro });
    }

    if (rutaSucursal && metodo === 'DELETE') {
      sucursales.eliminados.push(Number(rutaSucursal[1]));
      sucursales.registros = sucursales.registros.filter((item) => item.id !== Number(rutaSucursal[1]));
      return responder(200, { message: 'Sucursal eliminada correctamente.' });
    }

    if (path === '/api/terceros' && metodo === 'POST' && permisos.includes('test.tercero.validation')) {
      return responder(422, { message: 'The given data was invalid.', errors: { numero_documento: ['El número de documento ya está registrado.'] } });
    }

    if (path === '/api/ventas' && metodo === 'POST' && permisos.includes('test.venta.validation')) {
      return responder(422, { message: 'The given data was invalid.', errors: { 'detalles.0.cantidad': ['La cantidad no está disponible.'] } });
    }

    if (path === '/api/medios-pago' && metodo === 'GET') {
      return responder(200, { medios_pago: { data: [{ id: 6, nombre: 'Transferencia', tipo: 'banco', activo: true }], current_page: 1, total: 1 } });
    }

    if (path === '/api/compras' && metodo === 'GET') {
      const estado = url.searchParams.get('estado');
      const buscar = url.searchParams.get('buscar');
      if (permisos.includes('test.factura.proveedor.orders.search') && estado === 'recibida' && buscar === 'OC-00999') {
        return responder(200, { compras: { data: [{ id: 999, numero: 'OC-00999', estado: 'recibida', tercero_id: 82, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' } }], current_page: 1, last_page: 1, total: 1 } });
      }
      if (estado === 'recibida' && controlCargaOrdenesFactura.fallarProximaCarga) {
        controlCargaOrdenesFactura.fallarProximaCarga = false;
        controlCargaOrdenesFactura.fallos += 1;
        return responder(503, { message: 'Las órdenes recibidas no están disponibles.' });
      }
      const ordenes = permisos.includes('test.compras.anular') && !estado
        ? [{ id: 503, numero: 'OC-00503', estado: 'borrador', tercero_id: 82, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' } }]
        : estado === 'recibida'
        ? [{ id: 501, numero: 'OC-00501', estado: 'recibida', tercero_id: 82, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' } }]
        : estado === 'recepcion_parcial'
          ? [{ id: 502, numero: 'OC-00502', estado: 'recepcion_parcial', tercero_id: 82, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' } }]
          : [];
      return responder(200, { compras: { data: ordenes, current_page: 1, total: ordenes.length } });
    }

    if (permisos.includes('test.compras.anular') && path === '/api/compras/503/anular' && metodo === 'POST') {
      anulacionCompra.cuerpo = request.postDataJSON();
      return responder(200, { message: 'Orden anulada y auditada.' });
    }

    if (path === '/api/compras/501' && metodo === 'GET') {
      if (controlDetalleCompraFactura.fallarProximaConsulta) {
        controlDetalleCompraFactura.fallarProximaConsulta = false;
        controlDetalleCompraFactura.fallos += 1;
        return responder(503, { message: 'El detalle de la orden no está disponible.' });
      }
      return responder(200, { compra: {
        id: 501, numero: 'OC-00501', estado: 'recibida', tercero_id: 82, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' },
        detalles: [
          { id: 900, producto: { nombre: 'Insumo inicial', codigo: 'INS-01' } },
          { id: 901, producto: { nombre: 'Insumo secundario', codigo: 'INS-02' } },
        ],
        recepciones: [{ id: 701, numero: 'REC-00701', detalles: [
          { id: 800, compra_detalle_id: 900, cantidad: '4.000000', detalle_compra: { producto: { nombre: 'Insumo inicial', codigo: 'INS-01' } } },
          { id: 801, compra_detalle_id: 901, cantidad: '3.000000', detalle_compra: { producto: { nombre: 'Insumo secundario', codigo: 'INS-02' } } },
        ] }],
      } });
    }

    if (path === '/api/compras/502' && metodo === 'GET') {
      return responder(200, { compra: {
        id: 502, numero: 'OC-00502', fecha: '2026-12-09', estado: 'recepcion_parcial', tercero_id: 82, moneda: 'PEN',
        proveedor: { razon_social: 'Proveedor demo' },
        detalles: [{ id: 902, producto: { codigo: 'INS-03', nombre: 'Insumo parcial' }, cantidad: '5.000000', cantidad_recibida: '2.000000', precio_unitario: '12.50' }],
        recepciones: [{ id: 702, numero: 'REC-00702', detalles: [
          { id: 802, compra_detalle_id: 902, cantidad: '2.000000', detalle_compra: { producto: { nombre: 'Insumo parcial', codigo: 'INS-03' } } },
        ] }],
      } });
    }

    if (path === '/api/compras/999' && metodo === 'GET') {
      return responder(200, { compra: {
        id: 999, numero: 'OC-00999', estado: 'recibida', tercero_id: 82, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' },
        detalles: [{ id: 990, producto: { codigo: 'INS-99', nombre: 'Insumo de orden antigua' } }],
        recepciones: [{ id: 799, numero: 'REC-00799', detalles: [
          { id: 899, compra_detalle_id: 990, cantidad: '3.000000', detalle_compra: { producto: { codigo: 'INS-99', nombre: 'Insumo de orden antigua' } } },
        ] }],
      } });
    }

    if (path === '/api/cotizaciones' && metodo === 'GET') {
      return responder(200, { cotizaciones: { data: [cotizacionImprimible], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/cotizaciones/71' && metodo === 'GET') {
      return responder(200, { cotizacion: cotizacionImprimible });
    }

    if (path === '/api/facturas-proveedor' && metodo === 'GET') {
      if (permisos.includes('test.facturas.anular')) {
        return responder(200, { facturas_proveedor: { data: [{
          id: 44, documento_tipo: '01', documento_serie: 'F001', documento_numero: 'ANUL-0001', fecha_documento: '2026-12-25',
          proveedor: { razon_social: 'Proveedor demo' }, orden_compra: { numero: 'OC-00501' }, condicion_pago: 'contado', moneda: 'PEN', total: '20.00', estado: 'borrador',
          detalles: [], cuotas: [],
        }], current_page: 1, last_page: 1, per_page: 25, total: 1 } });
      }
      if (permisos.includes('test.facturas.pagination')) {
        const estado = url.searchParams.get('estado');
        const pagina = Number(url.searchParams.get('page') || 1);
        const factura = (id, numero, estadoFactura) => ({
          id, documento_tipo: '01', documento_serie: 'F001', documento_numero: numero, fecha_documento: '2026-12-05',
          proveedor: { razon_social: 'Proveedor demo' }, orden_compra: null, condicion_pago: 'contado', moneda: 'PEN', total: '10.00', estado: estadoFactura,
        });
        if (documentosProveedor.retrasarBorradores && estado === 'borrador') {
          documentosProveedor.retrasarBorradores = false;
          await new Promise((resolve) => setTimeout(resolve, 600));
          return responder(200, { facturas_proveedor: { data: [factura(9, 'ANTIGUO', 'borrador')], current_page: 1, last_page: 1, per_page: 25, total: 1 } });
        }
        const datos = estado === 'confirmada'
          ? [factura(3, '0003', 'confirmada')]
          : [pagina === 1 ? factura(1, '0001', 'borrador') : factura(2, '0002', 'borrador')];
        return responder(200, { facturas_proveedor: { data: datos, current_page: estado === 'confirmada' ? 1 : pagina, last_page: estado === 'confirmada' ? 1 : 2, per_page: 25, total: estado === 'confirmada' ? 1 : 2 } });
      }
      return responder(200, { facturas_proveedor: { data: [], current_page: 1, total: 0 } });
    }

    if (path === '/api/facturas-proveedor' && metodo === 'POST' && permisos.includes('test.factura.proveedor.validation')) {
      documentosProveedor.body = request.postDataJSON();
      return responder(422, { message: 'The given data was invalid.', errors: { 'detalles.0.cantidad': ['La cantidad supera lo recibido.'] } });
    }

    if (path === '/api/facturas-proveedor/44/anular' && metodo === 'POST' && permisos.includes('test.facturas.anular')) {
      documentosProveedor.anulacion = request.postDataJSON();
      return responder(201, { message: 'Borrador anulado.', anulacion: { factura_proveedor_id: 44, motivo: documentosProveedor.anulacion.motivo } });
    }

    if (path === '/api/cobros' && metodo === 'POST' && permisos.includes('test.cobro.validation')) {
      tesoreria.cobro = request.postDataJSON();
      return responder(422, { message: 'The given data was invalid.', errors: {
        importe_total: ['El importe excede el saldo permitido.'],
        'aplicaciones.0.importe_operacion': ['La aplicación supera el saldo de la cuota.'],
      } });
    }

    if (path === '/api/cobros/501' && metodo === 'GET') {
      const aplicado = tesoreria.aplicacionesCobros.reduce((total, solicitud) => total + solicitud.aplicaciones.reduce((suma, linea) => suma + aCentimos(linea.importe_operacion), 0n), 0n);
      const reembolsado = tesoreria.reembolsosCobros.reduce((total, item) => total + aCentimos(item.importe), 0n);
      return responder(200, { cobro: {
        id: 501, fecha: '2026-12-12', cliente_id: 401, cliente: { id: 401, razon_social: 'Cliente saldos empresa A' },
        moneda: 'PEN', tipo_cambio: '1.00000000', importe_total: '40.00', saldo_no_aplicado: desdeCentimos(3000n - aplicado - reembolsado),
        saldo_reembolsable: desdeCentimos(4000n - reembolsado), caja_id: reembolsosCobro ? 5 : null, sesion_caja_id: reembolsosCobro ? 31 : null,
        caja: reembolsosCobro ? { id: 5, nombre: 'Caja PEN' } : null,
        medio_pago: { nombre: 'Transferencia' }, reversion: null, reembolsos: tesoreria.reembolsosCobros, aplicaciones: [], movimientos: [],
      } });
    }

    if (path === '/api/cobros' && metodo === 'GET' && reembolsosCobro) {
      return responder(200, { cobros: { data: [{
        id: 501, fecha: '2026-12-12', cliente_id: 401, cliente: { id: 401, razon_social: 'Cliente saldos empresa A' },
        moneda: 'PEN', importe_total: '40.00', saldo_no_aplicado: '40.00', saldo_reembolsable: '40.00',
        caja_id: 5, sesion_caja_id: 31, caja: { id: 5, nombre: 'Caja PEN' },
        medio_pago: { nombre: 'Transferencia' }, reversion: null,
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/cobros/501/reembolsos' && metodo === 'POST') {
      const body = request.postDataJSON();
      tesoreria.reembolsosCobros.push({
        id: tesoreria.reembolsosCobros.length + 1,
        fecha: body.fecha,
        importe: body.importe,
        tipo_cambio: body.tipo_cambio,
        diferencia_cambio: '0.00',
        motivo: body.motivo,
        reversiones_aplicaciones_cobros: reembolsoReabreCuota ? [{
          importe_cuenta: body.importe,
          aplicacion: { cuota: { numero: 1 }, cuenta: { moneda: 'PEN' } },
        }] : [],
      });
      return responder(201, { message: 'Reembolso registrado.', reembolso: tesoreria.reembolsosCobros.at(-1) });
    }

    if (path === '/api/cobros/501/aplicaciones' && metodo === 'POST') {
      if (demorarAplicacionAnticipo) {
        controlAplicacionAnticipo.pendiente = true;
        await new Promise((resolve) => { controlAplicacionAnticipo.liberar = resolve; });
        controlAplicacionAnticipo.pendiente = false;
        controlAplicacionAnticipo.liberar = null;
      }
      const body = request.postDataJSON();
      tesoreria.aplicacionesCobros.push(body);
      return responder(200, { message: 'Saldo aplicado.', aplicaciones: body.aplicaciones });
    }

    if (path === '/api/pagos/502' && metodo === 'GET') {
      const aplicado = tesoreria.aplicacionesPagos.reduce((total, solicitud) => total + solicitud.aplicaciones.reduce((suma, linea) => suma + aCentimos(linea.importe_operacion), 0n), 0n);
      return responder(200, { pago: {
        id: 502, fecha: '2026-12-12', proveedor_id: 402, proveedor: { id: 402, razon_social: 'Proveedor empresa B' },
        moneda: 'PEN', tipo_cambio: '1.00000000', importe_total: '50.00', saldo_no_aplicado: desdeCentimos(3500n - aplicado),
        medio_pago: { nombre: 'Transferencia' }, reversion: null, aplicaciones: [], movimientos: [],
      } });
    }

    if (path === '/api/pagos/883' && metodo === 'GET' && permisos.includes('test.fx.pago.reversion')) {
      return responder(200, { pago: {
        id: 883, fecha: '2026-12-07', proveedor_id: 403, proveedor: { id: 403, razon_social: 'Proveedor FX' },
        moneda: 'USD', tipo_cambio: '3.9000000000', importe_total: '10.00', importe_total_moneda_base: '39.00',
        saldo_no_aplicado: '0.00', medio_pago: { nombre: 'Transferencia USD' },
        reversion: {
          id: 977, fecha: '2026-12-08', tipo_cambio: '3.9500000000', importe: '10.00',
          importe_moneda_base: '39.50', diferencia_cambio: '-0.50', motivo: 'Corrección de pago del proveedor.',
        },
        aplicaciones: [{
          id: 984, importe_operacion: '10.00', importe_cuenta: '10.00', importe_moneda_base: '37.50', diferencia_cambio: '1.50',
          cuenta: { id: 985, moneda: 'USD', factura_proveedor: { documento_numero: 'F001-0883' } },
          cuota: { id: 986, numero: 1 },
        }],
        movimientos: [
          { id: 987, fecha: '2026-12-07', tipo: 'pago', sentido: 'egreso', moneda: 'USD', importe: '10.00', importe_moneda_base: '39.00', descripcion: 'Pago a proveedor' },
          { id: 988, fecha: '2026-12-08', tipo: 'reversion_pago', sentido: 'ingreso', moneda: 'USD', importe: '10.00', importe_moneda_base: '39.50', descripcion: 'Reversión de pago 883' },
        ],
      } });
    }

    if (path === '/api/pagos/502/aplicaciones' && metodo === 'POST') {
      const body = request.postDataJSON();
      tesoreria.aplicacionesPagos.push(body);
      return responder(200, { message: 'Saldo aplicado.', aplicaciones: body.aplicaciones });
    }

    if (path === '/api/cobros' && metodo === 'GET' && permisos.includes('test.mobile.cobro')) {
      return responder(200, { cobros: { data: [{
        id: 880,
        fecha: '2026-12-08',
        moneda: 'PEN',
        importe_total: '125.00',
        saldo_no_aplicado: '25.00',
        cliente: { razon_social: 'Cliente de prueba móvil' },
        caja: { nombre: 'Caja PEN' },
        medio_pago: { nombre: 'Efectivo' },
        reversion: null,
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/cobros' && metodo === 'GET' && permisos.includes('test.redacted.cobro')) {
      return responder(200, { cobros: { data: [{
        id: 881,
        fecha: '2026-12-09',
        moneda: 'PEN',
        importe_total: '80.00',
        saldo_no_aplicado: '80.00',
        cliente: { razon_social: 'Cliente con origen restringido' },
        medio_pago: { nombre: 'Transferencia' },
        reversion: null,
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/pagos' && metodo === 'POST' && permisos.includes('test.pago.validation')) {
      tesoreria.pago = request.postDataJSON();
      return responder(422, { message: 'The given data was invalid.', errors: { proveedor_id: ['El proveedor no está habilitado para pagos.'] } });
    }

    if (path === '/api/pagos' && metodo === 'POST' && permisos.includes('test.pago.multidoc')) {
      tesoreria.pago = request.postDataJSON();
      return responder(201, { pago: { id: 804, ...tesoreria.pago } });
    }

    if (path === '/api/pagos' && metodo === 'GET' && permisos.includes('test.mobile.pago')) {
      return responder(200, { pagos: { data: [{
        id: 882,
        fecha: '2026-12-09',
        moneda: 'PEN',
        importe_total: '95.00',
        saldo_no_aplicado: '15.00',
        proveedor: { razon_social: 'Proveedor móvil' },
        caja: { nombre: 'Caja PEN' },
        medio_pago: { nombre: 'Efectivo' },
        reversion: null,
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/pagos' && metodo === 'GET' && permisos.includes('test.fx.pago.reversion')) {
      return responder(200, { pagos: { data: [{
        id: 883, fecha: '2026-12-07', moneda: 'USD', importe_total: '10.00', saldo_no_aplicado: '0.00',
        proveedor: { razon_social: 'Proveedor FX' }, cuenta_bancaria: { nombre: 'Banco dólares' },
        medio_pago: { nombre: 'Transferencia USD' },
        reversion: { id: 977, fecha: '2026-12-08', tipo_cambio: '3.9500000000', diferencia_cambio: '-0.50' },
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/cuentas-bancarias') {
      return responder(200, { cuentas_bancarias: { data: [cuentaBancaria, cuentaBancariaUsd], current_page: 1, total: 2 } });
    }

    if (path === '/api/cajas' && metodo === 'GET') {
      return responder(200, { cajas: { data: [{ id: 5, codigo: 'CAJ-PEN', nombre: 'Caja PEN', moneda: 'PEN', activo: true }], current_page: 1, total: 1 } });
    }

    if (path === '/api/sesiones-caja' && metodo === 'GET') {
      return responder(200, { sesiones_caja: { data: [{ id: 31, caja_id: 5, abierta_at: '2026-12-08T09:00:00Z' }], current_page: 1, total: 1 } });
    }

    if (path === '/api/movimientos-tesoreria' && metodo === 'GET') {
      return responder(200, { movimientos_tesoreria: { data: [], current_page: 1, last_page: 1, total: 0 } });
    }

    if (path === '/api/tesoreria/transferencias' && metodo === 'POST') {
      tesoreria.transferencia = request.postDataJSON();
      return responder(201, { transferencia: { id: 101, ...tesoreria.transferencia } });
    }

    if (path === '/api/notas-credito-venta' && metodo === 'GET') {
      const importeAplicado = creditos.aplicaciones.reduce((total, body) => total + body.aplicaciones.reduce((suma, linea) => suma + Number(linea.importe), 0), 0);
      const saldo = (5 - importeAplicado).toFixed(2);
      const notas = Number(saldo) > 0 ? [{ id: 55, numero: 'NCV-000001', fecha: '2026-12-08', naturaleza: 'comercial_no_fiscal', tercero_id: 77, cliente: { razon_social: 'Cliente de prueba' }, moneda: 'PEN', importe_total: '5.00', importe_aplicado: (5 - Number(saldo)).toFixed(2), saldo_favor_disponible: saldo, reversion: null }] : [];
      return responder(200, { notas_credito: { data: notas, current_page: 1, last_page: 1, total: notas.length } });
    }

    if (path === '/api/cuentas-por-cobrar' && metodo === 'GET') {
      return responder(200, { cuentas_por_cobrar: { data: [{
        id: 90, moneda: 'PEN', cliente: { razon_social: 'Cliente de prueba' }, documento: { numero: 'VFV-0001' },
        cuotas: permisos.includes('test.precision.monetaria')
          ? [
              { id: 91, numero: 1, fecha_vencimiento: '2026-12-31', saldo_pendiente: '9007199254740993.01' },
              { id: 94, numero: 2, fecha_vencimiento: '2027-01-31', saldo_pendiente: '0.02' },
            ]
          : [{ id: 91, numero: 1, fecha_vencimiento: '2026-12-31', saldo_pendiente: '12.00' }],
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/cuentas-por-cobrar/52' && metodo === 'GET') {
      return responder(200, { cuenta_por_cobrar: {
        id: 52, cliente_id: 77, moneda: 'PEN', cliente: { id: 77, razon_social: 'Cliente de prueba', numero_documento: '20123456789' },
        cuotas: [{ id: 520, numero: 1, fecha_vencimiento: '2026-12-17', importe: '75.00', importe_aplicado: '0.00', saldo_pendiente: saldoCuotaPrecargada }],
      } });
    }

    if (path === '/api/cuentas-por-pagar/52' && metodo === 'GET') {
      return responder(200, { cuenta_por_pagar: {
        id: 52, proveedor_id: 82, moneda: 'PEN', proveedor: { id: 82, razon_social: 'Proveedor demo', numero_documento: '20111111111' },
        cuotas: [{ id: 520, numero: 1, fecha_vencimiento: '2026-12-17', importe: '75.00', importe_aplicado: '0.00', saldo_pendiente: '75.00' }],
      } });
    }

    if (path === '/api/cuentas-por-pagar' && metodo === 'GET') {
      if (permisos.includes('test.pago.multidoc')) {
        return responder(200, { cuentas_por_pagar: { data: [
          {
            id: 92, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' }, factura_proveedor: { documento_numero: 'F001-0092' },
            cuotas: [{ id: 93, numero: 1, fecha_vencimiento: '2026-12-31', saldo_pendiente: '40.00' }],
          },
          {
            id: 96, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' }, factura_proveedor: { documento_numero: 'F001-0096' },
            cuotas: [{ id: 97, numero: 1, fecha_vencimiento: '2027-01-31', saldo_pendiente: '50.00' }],
          },
        ], current_page: 1, last_page: 1, total: 2 } });
      }
      return responder(200, { cuentas_por_pagar: { data: [{
        id: 92, moneda: 'PEN', proveedor: { razon_social: 'Proveedor demo' }, factura_proveedor: { documento_numero: 'F001-0092' },
        cuotas: permisos.includes('test.precision.monetaria')
          ? [
              { id: 93, numero: 1, fecha_vencimiento: '2026-12-31', saldo_pendiente: '9007199254740993.01' },
              { id: 95, numero: 2, fecha_vencimiento: '2027-01-31', saldo_pendiente: '0.02' },
            ]
          : [{ id: 93, numero: 1, fecha_vencimiento: '2026-12-31', saldo_pendiente: '18.00' }],
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/notas-venta' && metodo === 'GET') {
      return responder(200, { notas_venta: { data: [{ id: 55, numero: 'NV-000055', emitida_at: '2026-12-08', pedido: { numero: 'PV-000055', cliente: { razon_social: 'Cliente demo' }, moneda: 'PEN', total: '10.00' } }], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/notas-venta/55' && metodo === 'GET') {
      return responder(200, { nota_venta: {
        id: 55, numero: 'NV-000055', emitida_at: '2026-12-08',
        pedido: {
          numero: 'PV-000055', estado: 'despachado', condicion_pago: 'contado', moneda: 'PEN',
          subtotal: '10.00', total_descuento: '0.00', base_imponible: '10.00', total_impuesto: '1.80', total: '11.80', cuotas: [],
          cliente: { razon_social: 'Cliente demo' },
          detalles: [{ id: 551, codigo_producto: 'P-55', nombre_producto: 'Artículo de nota', tipo_producto: 'producto', cantidad: '1.000000', precio_unitario: '10.00', subtotal: '10.00', impuesto: '1.80', total: '11.80' }],
        },
      } });
    }

    if (path === '/api/notas-credito-venta/55/aplicaciones' && metodo === 'POST') {
      creditos.aplicaciones.push({ nota_id: 55, ...request.postDataJSON() });
      return responder(201, { aplicaciones: [] });
    }

    if (path === '/api/conciliaciones-bancarias/extractos' && metodo === 'GET') {
      const extractos = conciliacion.extracto ? [conciliacion.extracto] : [];
      return responder(200, { extractos_bancarios: { data: extractos, current_page: 1, last_page: 1, total: extractos.length } });
    }

    if (path === '/api/conciliaciones-bancarias/extractos' && metodo === 'POST') {
      conciliacion.body = request.postDataJSON();
      conciliacion.extracto = {
        id: 78,
        ...conciliacion.body,
        estado: 'abierto',
        cuenta_bancaria: cuentaBancaria,
        lineas: conciliacion.body.lineas.map((linea, index) => ({ id: 781 + index, ...linea, conciliacion_actual: null })),
      };
      return responder(201, { extracto_bancario: conciliacion.extracto });
    }

    const detalleExtracto = path.match(/^\/api\/conciliaciones-bancarias\/extractos\/(\d+)$/);
    if (detalleExtracto && metodo === 'GET') return responder(200, { extracto_bancario: conciliacion.extracto });

    const candidatosLinea = path.match(/^\/api\/conciliaciones-bancarias\/extractos\/(\d+)\/lineas\/(\d+)\/candidatos$/);
    if (candidatosLinea && metodo === 'GET') {
      return responder(200, { movimientos_tesoreria: { data: [{
        id: 903,
        fecha: '2026-12-06',
        sentido: 'ingreso',
        importe: '50.00',
        moneda: 'PEN',
        cuenta_bancaria_id: cuentaBancaria.id,
        tipo: 'cobro',
        descripcion: 'Depósito registrado',
      }], current_page: 1, last_page: 1, total: 1 } });
    }

    const lineaConciliacion = path.match(/^\/api\/conciliaciones-bancarias\/extractos\/(\d+)\/lineas\/(\d+)\/conciliacion$/);
    if (lineaConciliacion && metodo === 'POST') {
      const body = request.postDataJSON();
      conciliacion.matchBodies.push(body);
      const linea = conciliacion.extracto.lineas.find((item) => item.id === Number(lineaConciliacion[2]));
      const movimiento = { id: body.movimiento_tesoreria_id, fecha: '2026-12-06', sentido: 'ingreso', importe: '50.00', moneda: 'PEN', cuenta_bancaria_id: cuentaBancaria.id, tipo: 'cobro' };
      linea.conciliacion_actual = { id: 991, movimiento_tesoreria_id: movimiento.id, movimiento_tesoreria: movimiento };
      return responder(201, { conciliacion_bancaria: linea.conciliacion_actual });
    }

    if (lineaConciliacion && metodo === 'DELETE') {
      conciliacion.unmatchBodies.push(request.postDataJSON());
      const linea = conciliacion.extracto.lineas.find((item) => item.id === Number(lineaConciliacion[2]));
      linea.conciliacion_actual = null;
      return route.fulfill({ status: 204 });
    }

    const cierreExtracto = path.match(/^\/api\/conciliaciones-bancarias\/extractos\/(\d+)\/cerrar$/);
    if (cierreExtracto && metodo === 'POST') {
      conciliacion.extracto.estado = 'cerrado';
      conciliacion.extracto.cerrado_at = '2026-12-07T12:00:00Z';
      return responder(200, { extracto_bancario: conciliacion.extracto });
    }

    if (path === '/api/ventas' && metodo === 'GET') {
      if (url.searchParams.get('estado') === 'despachado' && controlCargaPedidosDocumentoVenta.fallarProximaCarga) {
        controlCargaPedidosDocumentoVenta.fallarProximaCarga = false;
        controlCargaPedidosDocumentoVenta.fallos += 1;
        return responder(503, { message: 'Los pedidos disponibles para facturar no están disponibles.' });
      }
      const pedidoVenta = {
        id: 321,
        numero: 'PV-000321',
        estado: 'despachado',
        moneda: 'PEN',
        total: '118.00',
        cliente: { razon_social: 'Cliente de prueba' },
        detalles: [
          { id: 431, codigo_producto: 'P-00', nombre_producto: 'Producto secundario', tipo_producto: 'producto', cantidad: '1.000000', cantidad_despachada: '1.000000' },
          { id: 432, codigo_producto: 'P-01', nombre_producto: 'Producto demo', tipo_producto: 'producto', cantidad: '1.000000', cantidad_despachada: '1.000000' },
        ],
        devoluciones: [],
      };
      const estado = url.searchParams.get('estado');
      const pedidos = estado === 'despachado'
        ? [pedidoVenta]
        : estado === 'despacho_parcial'
          ? [{ id: 322, numero: 'PV-000322', estado: 'despacho_parcial', moneda: 'PEN', total: '59.00', cliente: { razon_social: 'Cliente parcial' } }]
          : [];
      return responder(200, { pedidos: { data: pedidos, current_page: 1, last_page: 1, total: pedidos.length } });
    }

    if (path === '/api/ventas/321' && metodo === 'GET') {
      return responder(200, { pedido: {
        id: 321, numero: 'PV-000321', estado: 'despachado', moneda: 'PEN', total: '118.00',
        cliente: { razon_social: 'Cliente de prueba' },
        detalles: [
          { id: 431, codigo_producto: 'P-00', nombre_producto: 'Producto secundario', tipo_producto: 'producto', simbolo_unidad: 'und', cantidad: '1.000000', cantidad_despachada: '1.000000' },
          { id: 432, codigo_producto: 'P-01', nombre_producto: 'Producto demo', tipo_producto: 'producto', simbolo_unidad: 'und', cantidad: '1.000000', cantidad_despachada: '1.000000' },
        ],
        despachos: [{
          id: 801, numero: 'DES-000801', fecha: '2026-12-08', almacen: { nombre: 'Almacén principal' },
          detalles: [
            { id: 990, pedido_venta_detalle_id: 431, cantidad: '1.000000' },
            { id: 991, pedido_venta_detalle_id: 432, cantidad: '1.000000' },
          ],
        }],
        devoluciones: [],
        ...(notaVentaRelacionadaE2E ? {
          nota_venta: { id: 55, numero: 'NV-000055', emitida_at: '2026-12-08' },
          documentos_financieros: [{ id: 56, numero: 'DFV-000056', fecha: '2026-12-08', moneda: 'PEN', total: '118.00', cuenta_por_cobrar: { id: 57 } }],
        } : { documentos_financieros: [] }),
      } });
    }

    if (path === '/api/ventas/322' && metodo === 'GET') {
      return responder(200, { pedido: {
        id: 322, numero: 'PV-000322', estado: 'despacho_parcial', moneda: 'PEN', total: '59.00',
        cliente: { razon_social: 'Cliente parcial' },
        detalles: [{ id: 433, producto: { codigo: 'P-02', nombre: 'Producto parcial' }, tipo_producto: 'producto', cantidad: '2.000000', cantidad_despachada: '1.000000' }],
        despachos: [],
      } });
    }

    const devolucionesVentaPath = path.match(/^\/api\/ventas\/321\/despachos\/801\/devoluciones$/);
    if (devolucionesVentaPath && metodo === 'GET') {
      const filas = devolucionesVenta.registradas.map((registro) => registro.devolucion);
      return responder(200, { devoluciones: { data: filas, current_page: 1, last_page: 1, total: filas.length } });
    }
    if (devolucionesVentaPath && metodo === 'POST') {
      const body = request.postDataJSON();
      const devolucion = {
        id: 901,
        numero: 'DEV-000901',
        fecha: body.fecha,
        usuario: { name: usuario.name },
        observacion: body.observacion ?? null,
        reversion: null,
        nota_credito_venta: null,
        detalles: body.detalles.map((linea, index) => ({
          id: 902 + index,
          despacho_venta_detalle_id: linea.detalle_origen_id,
          cantidad: linea.cantidad,
        })),
      };
      devolucionesVenta.registradas.push({ solicitud: body, devolucion });
      return responder(201, { message: 'Devolución de cliente registrada.', devolucion });
    }
    const emitirCreditoPath = path.match(/^\/api\/devoluciones-venta\/(\d+)\/nota-credito$/);
    if (emitirCreditoPath && metodo === 'POST') {
      const body = request.postDataJSON();
      devolucionesVenta.creditos.push({ devolucionId: Number(emitirCreditoPath[1]), body });
      const nota = {
        id: 951,
        numero: 'NCV-000951',
        naturaleza: 'comercial_no_fiscal',
        moneda: 'PEN',
        importe_total: '59.00',
        importe_aplicado: '59.00',
        saldo_favor_disponible: '0.00',
        reversion: null,
      };
      const registro = devolucionesVenta.registradas.find((item) => item.devolucion.id === Number(emitirCreditoPath[1]));
      if (registro) registro.devolucion.nota_credito_venta = nota;
      return responder(201, { message: 'Nota de crédito comercial no fiscal emitida.', nota_credito: nota });
    }
    const revertirCreditoPath = path.match(/^\/api\/notas-credito-venta\/(\d+)\/revertir$/);
    if (revertirCreditoPath && metodo === 'POST') {
      const body = request.postDataJSON();
      devolucionesVenta.reversionesCredito.push({ notaId: Number(revertirCreditoPath[1]), body });
      const registro = devolucionesVenta.registradas.find((item) => item.devolucion.nota_credito_venta?.id === Number(revertirCreditoPath[1]));
      if (registro) registro.devolucion.nota_credito_venta.reversion = { id: 952, numero: 'RNCV-000952', motivo: body.motivo };
      return responder(201, { message: 'Nota de crédito revertida.', reversion: { id: 952, numero: 'RNCV-000952' } });
    }
    const revertirDevolucionPath = path.match(/^\/api\/ventas\/321\/despachos\/801\/devoluciones\/(\d+)\/revertir$/);
    if (revertirDevolucionPath && metodo === 'POST') {
      const body = request.postDataJSON();
      devolucionesVenta.reversionesDevolucion.push({ devolucionId: Number(revertirDevolucionPath[1]), body });
      const registro = devolucionesVenta.registradas.find((item) => item.devolucion.id === Number(revertirDevolucionPath[1]));
      if (registro) registro.devolucion.reversion = { id: 953, numero: 'RDEV-000953' };
      return responder(201, { message: 'Devolución revertida.', reversion: { id: 953, numero: 'RDEV-000953' } });
    }

    if (path === '/api/ventas/321/documentos-financieros/confirmar' && metodo === 'POST') {
      return responder(422, { message: 'The given data was invalid.', errors: { 'detalles.0.cantidad': ['La cantidad no coincide con la entrega pendiente.'] } });
    }

    if (path === '/api/documentos-financieros-venta' && metodo === 'GET') {
      if (url.searchParams.has('pedido_venta_id')) {
        if (controlCargaDocumentosPedidoVenta.fallarProximaConsulta) {
          controlCargaDocumentosPedidoVenta.fallarProximaConsulta = false;
          controlCargaDocumentosPedidoVenta.fallos += 1;
          return responder(503, { message: 'Los documentos previos del pedido no están disponibles.' });
        }
        return responder(200, { documentos: { data: [], current_page: 1, last_page: 1, total: 0 } });
      }
      return responder(200, { documentos: { data: [documentoFinanciero], current_page: 1, last_page: 1, total: 1 } });
    }

    if (path === '/api/documentos-financieros-venta/321' && metodo === 'GET') {
      return responder(200, { documento: documentoFinanciero });
    }

    if (path === '/api/documentos-financieros-venta/321/preparacion-electronica' && metodo === 'GET') {
      return responder(200, {
        preparacion: {
          modo: 'solo_lectura',
          emision_fiscal_habilitada: false,
          estandar_referencial: 'UBL 2.1',
          fuente_financiera: { documento_id: 321, naturaleza: 'comercial_no_fiscal', cuenta_por_cobrar_id: 654 },
          bloqueos: [
            { codigo: 'serie_fiscal_no_configurada', detalle: 'Falta definir una serie fiscal.' },
            { codigo: 'catalogo_unidades_sunat_no_verificado', detalle: 'El Catálogo SUNAT 03 aplicable no está versionado ni verificado.' },
            { codigo: 'reglas_cpe_2027_pendientes_de_validacion', detalle: 'Las reglas CPE vigentes aún no se han validado.' },
          ],
        },
      });
    }

    if (path === '/api/documentos-financieros-venta/321/preparacion-electronica/validar-xml' && metodo === 'POST') {
      const cuerpo = request.postDataBuffer()?.toString('utf8') ?? '';
      const tipoDocumento = cuerpo.includes('debitnote.xml') ? 'DebitNote' : cuerpo.includes('creditnote.xml') ? 'CreditNote' : 'Invoice';
      return responder(200, {
        validacion_estructural: {
          valido: true,
          tipo_documento: tipoDocumento,
          esquema: tipoDocumento === 'Invoice'
            ? 'UBL 2.1 Invoice · esquema local del paquete SUNAT SFS 2.8'
            : `UBL 2.1 ${tipoDocumento} · XSD normativo local OASIS`,
          emision_fiscal_habilitada: false,
          xml_persistido: false,
          documento_financiero_id: 321,
          hallazgos: [],
        },
      });
    }

    if (path === '/api/productos') {
      if (simularFalloIndicadorProductos && !controlIndicadorProductos.permitirRecuperacion) {
        controlIndicadorProductos.fallos += 1;
        return responder(503, { message: 'Servicio temporalmente no disponible.' });
      }
      const empresaIdAlConsultar = empresaActiva?.id;
      if (demorarIndicadorEmpresaA && empresaIdAlConsultar === empresa.id) {
        controlIndicadorProductos.empresaAPendiente = true;
        await new Promise((resolve) => { controlIndicadorProductos.liberarEmpresaA = resolve; });
        controlIndicadorProductos.liberarEmpresaA = null;
      }
      const soloActivos = url.searchParams.get('activo') === '1';
      if (permisos.includes('test.remote.selectors')) {
        const busqueda = url.searchParams.get('buscar');
        if (busqueda === 'Servicio remoto') {
          return responder(200, { productos: {
            data: [{ id: 266, codigo: 'SRV-266', nombre: 'Servicio remoto', tipo: 'servicio', controla_existencias: false }],
            current_page: 1, last_page: 1, per_page: 25, total: 1,
          } });
        }
        const pagina = Number(url.searchParams.get('page') || 1);
        const producto = pagina === 1
          ? { id: 166, codigo: 'SKU-166', nombre: 'Producto página 1', tipo: 'producto', controla_existencias: true }
          : { id: 266, codigo: 'SKU-266', nombre: 'Producto fuera de los primeros 100', tipo: 'producto', controla_existencias: true };
        return responder(200, { productos: { data: [producto], current_page: pagina, last_page: 5, per_page: 25, total: 101 } });
      }
      const productos = permisos.includes('test.venta.validation')
        ? [{ id: 66, codigo: 'SKU-066', nombre: 'Producto de prueba', tipo: 'producto', controla_existencias: true }]
        : [];
      const productosActivos = empresaIdAlConsultar === segundaEmpresa.id ? 5 : 23;
      return responder(200, { productos: { data: productos, total: productos.length || (soloActivos ? productosActivos : productosActivos + 3) } });
    }

    if (path === '/api/listas-precios') {
      return responder(200, { listas_precios: { data: [], total: 4 } });
    }

    if (path === '/api/reportes/resumen') {
      if (controlReporteVentas.fallarResumenProximaConsulta || controlReporteVentas.fallarResumenHastaReintentar) {
        controlReporteVentas.fallarResumenProximaConsulta = false;
        return responder(503, { message: 'El resumen temporalmente no esta disponible.' });
      }
      const esSegundaEmpresa = empresaActiva?.id === segundaEmpresa.id;
      if (demorarResumenOperativoEmpresaA && !esSegundaEmpresa) {
        controlResumenOperativo.empresaAPendiente = true;
        await esperaResumenOperativoEmpresaA;
      }
      if (resumenOperativoPorEmpresa) {
        const moneda = esSegundaEmpresa ? 'USD' : 'PEN';
        const permisosEmpresa = permisosPorEmpresa[empresaActiva?.id] ?? permisos;
        return responder(200, {
          reporte: {
            moneda_base: moneda,
            ...(permisosEmpresa.includes('ventas.ver') ? { ventas_despachadas: {
              cantidad_despachos: esSegundaEmpresa ? 1 : 2,
              cantidad_unidades: esSegundaEmpresa ? '1' : '4',
              ingresos_moneda_base: esSegundaEmpresa ? '80.00' : '150.00',
              por_moneda: [{ moneda, importe: esSegundaEmpresa ? '80.00' : '150.00', cantidad: esSegundaEmpresa ? '1' : '4' }],
            } } : {}),
            ...(permisosEmpresa.includes('compras.ver') ? { compras_recibidas: {
              cantidad_recepciones: esSegundaEmpresa ? 3 : 1,
              por_moneda: [{ moneda, importe: esSegundaEmpresa ? '25.00' : '42.00' }],
            } } : {}),
            ...(permisosEmpresa.includes('inventario.ver') ? { inventario_actual: {
              productos_con_stock: esSegundaEmpresa ? 3 : 2,
              cantidad_unidades: esSegundaEmpresa ? '12.000000' : '10.000000',
              valoracion_moneda_base: esSegundaEmpresa ? '875.25' : '300.00',
            } } : {}),
          },
        });
      }
      return responder(200, {
        reporte: {
          moneda_base: 'PEN',
          ventas_despachadas: {
            cantidad_despachos: 2,
            cantidad_unidades: '4',
            ingresos_moneda_base: '150.00',
            utilidad_bruta_estimada_moneda_base: '35.00',
            por_moneda: [{ moneda: 'PEN', importe: '150.00', importe_moneda_base: '150.00', cantidad: '4' }],
          },
          compras_recibidas: { cantidad_recepciones: 1, por_moneda: [{ moneda: 'PEN', importe: '42.00' }] },
          inventario_actual: { valoracion_moneda_base: '300.00', productos_con_stock: 2, cantidad_unidades: '10' },
        },
      });
    }

    if (path === '/api/reportes/antiguedad-saldos') {
      const fechaCorte = url.searchParams.get('fecha_corte') || '2026-12-09';
      const tipo = url.searchParams.get('tipo') || 'cobrar';
      const totales = empresaActiva?.id === empresa.id
        ? { total: '15.00', no_vencido: '5.00', '1_30_dias': '10.00', '31_60_dias': '0.00', '61_90_dias': '0.00', mas_90_dias: '0.00' }
        : { total: '90.00', no_vencido: '60.00', '1_30_dias': '30.00', '31_60_dias': '0.00', '61_90_dias': '0.00', mas_90_dias: '0.00' };
      const moneda = empresaActiva?.id === empresa.id ? 'PEN' : 'USD';
      return responder(200, { reporte: {
        tipo,
        fecha_corte: fechaCorte,
        paginacion: { pagina: 1, ultima_pagina: 1, total: 1, por_pagina: 50 },
        totales_por_moneda: { [moneda]: totales },
        filas: [{ tercero: 'Cliente con saldo', cuenta_id: 42, cuota_id: 420, numero_cuota: 1, fecha_emision: '2026-12-01', fecha_vencimiento: '2026-12-08', moneda, importe: totales.total, importe_aplicado: '0.00', saldo_pendiente: totales.total, tramo_antiguedad: '1_30_dias', dias_vencidos: 1 }],
      } });
    }

    if (path === '/api/reportes/vencimientos') {
      const tipo = url.searchParams.get('tipo') || 'cobrar';
      const desde = url.searchParams.get('desde') || '2026-12-11';
      const hasta = url.searchParams.get('hasta') || '2027-01-10';
      const fechaCorte = url.searchParams.get('fecha_corte') || '2026-12-11';
      const moneda = empresaActiva?.id === empresa.id ? 'PEN' : 'USD';
      return responder(200, { reporte: {
        tipo,
        fecha_corte: fechaCorte,
        periodo: { desde, hasta },
        totales_por_moneda: { [moneda]: { cantidad_cuotas: 1, saldo_pendiente: '75.00' } },
        totales_por_vencimiento: [{ fecha_vencimiento: '2026-12-17', moneda, cantidad_cuotas: 1, saldo_pendiente: '75.00' }],
        paginacion: { pagina: Number(url.searchParams.get('pagina') || 1), ultima_pagina: 1, total: 1, por_pagina: Number(url.searchParams.get('por_pagina') || 50) },
        filas: [{ tercero: tipo === 'cobrar' ? 'Cliente con vencimiento' : 'Proveedor con vencimiento', tercero_id: tipo === 'cobrar' ? 77 : 82, cuenta_id: 52, cuota_id: 520, numero_cuota: 1, fecha_emision: '2026-12-01', fecha_vencimiento: '2026-12-17', moneda, importe: '75.00', importe_aplicado: '0.00', saldo_pendiente: '75.00' }],
      } });
    }

    if (path === '/api/reportes/ventas') {
      if (controlReporteVentas.fallarProximaConsulta || controlReporteVentas.fallarVentasHastaReintentar) {
        controlReporteVentas.fallarProximaConsulta = false;
        return responder(503, { message: 'Reporte temporalmente no disponible.' });
      }
      const esSegundaEmpresa = empresaActiva?.id === segundaEmpresa.id;
      if (demorarProductosDespachadosEmpresaA && !esSegundaEmpresa && !controlProductosDespachados.empresaAPendiente) {
        controlProductosDespachados.empresaAPendiente = true;
        await new Promise((resolve) => { controlProductosDespachados.liberarEmpresaA = resolve; });
        controlProductosDespachados.liberarEmpresaA = null;
      }
      if (productosDespachadosPorEmpresa) {
        const moneda = esSegundaEmpresa ? 'USD' : 'PEN';
        const producto = esSegundaEmpresa ? {
          producto_id: 202,
          codigo: 'SKU-BETA',
          nombre: 'Producto de empresa B',
          moneda,
          cantidad: '3.000000',
          importe: '210.00',
          importe_moneda_base: '210.00',
        } : {
          producto_id: 101,
          codigo: 'SKU-ALFA',
          nombre: 'Producto de empresa A',
          moneda,
          cantidad: '2.000000',
          importe: '100.00',
          importe_moneda_base: '100.00',
        };
        const filas = esSegundaEmpresa ? [producto] : [
          producto,
          { ...producto, moneda: 'USD', cantidad: '1.000000', importe: '30.00', importe_moneda_base: '30.00' },
        ];
        return responder(200, { reporte: { productos_mas_vendidos: filas } });
      }
      return responder(200, {
        reporte: {
          por_moneda: [{
            moneda: 'PEN', importe: '150.00', importe_moneda_base: '150.00', cantidad: '4',
            costo_moneda_base: '115.00', utilidad_bruta_estimada_moneda_base: '35.00',
          }],
          por_dia: [],
          productos_mas_vendidos: [],
        },
      });
    }

    if (path === '/api/reportes/documentos-financieros-venta') {
      const pagina = Number(url.searchParams.get('pagina') || 1);
      const esSegundaEmpresa = empresaActiva?.id === segundaEmpresa.id;
      if (demorarReporteFinancieroEmpresaA && !esSegundaEmpresa) {
        controlReporteFinanciero.empresaAPendiente = true;
        await new Promise((resolve) => { controlReporteFinanciero.liberarEmpresaA = resolve; });
        controlReporteFinanciero.liberarEmpresaA = null;
      }
      const moneda = esSegundaEmpresa ? 'USD' : 'PEN';
      const totalVentas = esSegundaEmpresa ? '450.00' : '112.10';
      return responder(200, {
        reporte: {
          periodo: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
          cantidad_documentos: esSegundaEmpresa ? 2 : 1,
          por_moneda: [{ moneda, cantidad_documentos: esSegundaEmpresa ? 2 : 1, subtotal: esSegundaEmpresa ? '400.00' : '100.00', total_descuento: esSegundaEmpresa ? '0.00' : '5.00', base_imponible: esSegundaEmpresa ? '400.00' : '95.00', total_impuesto: esSegundaEmpresa ? '50.00' : '17.10', total: totalVentas }],
          detalle: {
            pagina,
            por_pagina: 20,
            total: 1,
            datos: [{ numero: 'DFV-000001', fecha: '2026-12-07', naturaleza: 'comercial_no_fiscal', condicion_pago: 'credito', moneda, cliente: 'Cliente de demostración', subtotal: esSegundaEmpresa ? '400.00' : '100.00', total_descuento: esSegundaEmpresa ? '0.00' : '5.00', base_imponible: esSegundaEmpresa ? '400.00' : '95.00', total_impuesto: esSegundaEmpresa ? '50.00' : '17.10', total: totalVentas }],
          },
          naturaleza_informativa: 'Documento comercial no fiscal.',
        },
      });
    }

    if (path === '/api/reportes/facturas-proveedor-confirmadas') {
      const pagina = Number(url.searchParams.get('pagina') || 1);
      const esSegundaEmpresa = empresaActiva?.id === segundaEmpresa.id;
      if (demorarFacturasProveedorEmpresaA && !esSegundaEmpresa) {
        controlFacturasProveedor.empresaAPendiente = true;
        await new Promise((resolve) => { controlFacturasProveedor.liberarEmpresaA = resolve; });
        controlFacturasProveedor.liberarEmpresaA = null;
      }
      const moneda = esSegundaEmpresa ? 'USD' : 'PEN';
      const cantidadFacturas = esSegundaEmpresa ? 2 : 1;
      const importeTotal = esSegundaEmpresa ? '240.00' : '80.00';
      return responder(200, {
        reporte: {
          periodo_reconocimiento: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
          cantidad_facturas: cantidadFacturas,
          por_moneda: [{ moneda, cantidad_facturas: cantidadFacturas, importe_total: importeTotal, importe_total_moneda_base: importeTotal }],
          detalle: {
            pagina,
            por_pagina: 20,
            total: 1,
            datos: [{ documento_tipo: '01', documento_serie: 'F001', documento_numero: 'PROV-0001', fecha_documento: '2026-12-07', fecha_reconocimiento: '2026-12-07', condicion_pago: 'credito', moneda: 'PEN', tipo_cambio: '1.00000000', proveedor: 'Proveedor confirmado', orden_compra_numero: 'OC-0001', importe_total: '80.00', importe_total_moneda_base: '80.00' }],
          },
          naturaleza_informativa: 'Cuenta por pagar reconocida al confirmar la factura.',
        },
      });
    }

    if (path === '/api/reportes/notas-credito-venta') {
      const pagina = Number(url.searchParams.get('pagina') || 1);
      const esSegundaEmpresa = empresaActiva?.id === segundaEmpresa.id;
      const moneda = esSegundaEmpresa ? 'USD' : 'PEN';
      return responder(200, {
        reporte: {
          periodo: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
          cantidad_notas: 1,
          por_moneda: [{ moneda, cantidad_notas: 1, importe_emitido: '15.00', cantidad_vigentes: 1, importe_emitido_vigente: '15.00', cantidad_revertidas: 0, importe_emitido_revertido: '0.00' }],
          detalle: {
            pagina,
            por_pagina: 20,
            total: 1,
            datos: [{ numero: esSegundaEmpresa ? 'NCV-000002' : 'NCV-000001', fecha: '2026-12-08', naturaleza: 'comercial_no_fiscal', cliente: esSegundaEmpresa ? 'Cliente empresa B' : 'Cliente empresa A', moneda, importe_total: '15.00', estado: 'vigente', fecha_reversion: null }],
          },
          naturaleza_informativa: 'Notas comerciales no fiscales.',
        },
      });
    }

    if (path === '/api/reportes/saldos-favor') {
      const pagina = Number(url.searchParams.get('pagina') || 1);
      const esSegundaEmpresa = empresaActiva?.id === segundaEmpresa.id;
      if (demorarSaldosFavorEmpresaA && !esSegundaEmpresa) {
        controlSaldosFavor.empresaAPendiente = true;
        await esperaSaldosFavorEmpresaA;
      }
      const aplicadoCobro = tesoreria.aplicacionesCobros.reduce((total, solicitud) => total + solicitud.aplicaciones.reduce((suma, linea) => suma + aCentimos(linea.importe_operacion), 0n), 0n);
      const aplicadoPago = tesoreria.aplicacionesPagos.reduce((total, solicitud) => total + solicitud.aplicaciones.reduce((suma, linea) => suma + aCentimos(linea.importe_operacion), 0n), 0n);
      const anticipo = esSegundaEmpresa
        ? notaCreditoDisponibleEnSaldos
          ? { tipo_saldo: 'anticipo_cliente', referencia_id: 502, numero_documento: null, fecha: '2026-12-12', tercero_id: 402, tercero: 'Cliente empresa B', moneda: 'PEN', importe_original: '50.00', importe_aplicado: '15.00', saldo_disponible: '35.00' }
          : anticiposAplicablesDesdeReporte
            ? { tipo_saldo: 'anticipo_proveedor', referencia_id: 502, numero_documento: null, fecha: '2026-12-12', tercero_id: 402, tercero: 'Proveedor empresa B', moneda: 'PEN', importe_original: '50.00', importe_aplicado: desdeCentimos(1500n + aplicadoPago), saldo_disponible: desdeCentimos(3500n - aplicadoPago) }
            : { tipo_saldo: 'anticipo_proveedor', referencia_id: 502, numero_documento: null, fecha: '2026-12-12', tercero_id: 402, tercero: 'Proveedor empresa B', moneda: 'USD', importe_original: '50.00', importe_aplicado: '15.00', saldo_disponible: '35.00' }
        : anticiposAplicablesDesdeReporte
          ? { tipo_saldo: 'anticipo_cliente', referencia_id: 501, numero_documento: null, fecha: '2026-12-12', tercero_id: 401, tercero: 'Cliente saldos empresa A', moneda: 'PEN', importe_original: '40.00', importe_aplicado: desdeCentimos(1000n + aplicadoCobro), saldo_disponible: desdeCentimos(3000n - aplicadoCobro) }
          : { tipo_saldo: 'anticipo_cliente', referencia_id: 501, numero_documento: null, fecha: '2026-12-12', tercero_id: 401, tercero: 'Cliente saldos empresa A', moneda: 'PEN', importe_original: '40.00', importe_aplicado: '10.00', saldo_disponible: '30.00' };
      const creditApplied = creditos.aplicaciones
        .filter((aplicacion) => aplicacion.nota_id === 55)
        .flatMap((aplicacion) => aplicacion.aplicaciones)
        .reduce((sum, linea) => {
          const [whole, fraction = ''] = String(linea.importe).split('.');

          return sum + BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
        }, 0n);
      const creditAvailable = 500n - creditApplied;
      const datos = [anticipo];
      if (notaCreditoDisponibleEnSaldos && !esSegundaEmpresa && creditAvailable > 0n) {
        datos.push({
          tipo_saldo: 'nota_credito_venta', referencia_id: 55, numero_documento: 'NCV-000001', fecha: '2026-12-08',
          tercero_id: 77, tercero: 'Cliente de prueba', moneda: 'PEN', importe_original: '5.00',
          importe_aplicado: `${(creditApplied / 100n).toString()}.${String(creditApplied % 100n).padStart(2, '0')}`,
          saldo_disponible: `${(creditAvailable / 100n).toString()}.${String(creditAvailable % 100n).padStart(2, '0')}`,
        });
      }
      const resumen = datos.map((item) => ({
        tipo_saldo: item.tipo_saldo,
        moneda: item.moneda,
        cantidad_operaciones: 1,
        importe_original: item.importe_original,
        importe_aplicado: item.importe_aplicado,
        saldo_disponible: item.saldo_disponible,
      }));
      return responder(200, {
        reporte: {
          corte: 'actual',
          cantidad_operaciones: datos.length,
          por_tipo_y_moneda: resumen,
          detalle: { pagina, por_pagina: 20, total: datos.length, datos },
          naturaleza_informativa: 'Corte actual, separado por moneda original.',
        },
      });
    }

    if (path === '/api/reportes/servicios') {
      const empresaIdEnConsulta = empresaActiva?.id;
      if (demorarServiciosDashboardEmpresaA && empresaIdEnConsulta === empresa.id && !controlServiciosDashboard.empresaAPendiente) {
        controlServiciosDashboard.empresaAPendiente = true;
        await new Promise((resolve) => { controlServiciosDashboard.liberarEmpresaA = resolve; });
        controlServiciosDashboard.liberarEmpresaA = null;
      }
      if (serviciosDashboardPorEmpresa) {
        const esSegundaEmpresa = empresaIdEnConsulta === segundaEmpresa.id;
        const cantidadEntregas = esSegundaEmpresa ? 5 : 2;
        const cantidadLineas = esSegundaEmpresa ? 7 : 3;
        return responder(200, {
          reporte: {
            periodo: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
            resumen: { cantidad_entregas: cantidadEntregas, cantidad_lineas: cantidadLineas, por_unidad: [] },
            detalle: { pagina: 1, por_pagina: 1, total: cantidadLineas, datos: [] },
          },
        });
      }
      if (simularFalloServicios) return responder(503, { message: 'Servicios temporalmente no disponibles.' });
      return responder(200, {
        reporte: {
          periodo: { desde: '2026-12-01', hasta: '2026-12-07' },
          resumen: { cantidad_entregas: 1, cantidad_lineas: 1, por_unidad: [{ simbolo_unidad: 'h', cantidad: '2.000000' }] },
          detalle: {
            pagina: Number(url.searchParams.get('pagina') || 1),
            por_pagina: 20,
            total: 1,
            datos: [{ entrega_id: 721, numero_entrega: 'ESV-000721', fecha: '2026-12-07', pedido_numero: 'PV-000721', servicio_id: 99, codigo_servicio: 'SRV-001', servicio: 'Servicio de instalacion', simbolo_unidad: 'h', cantidad: '2.000000' }],
          },
        },
      });
    }

    if (path === '/api/reportes/servicios/exportar') {
      return route.fulfill({
        status: 200,
        headers: { 'content-type': 'text/csv; charset=UTF-8' },
        body: 'fecha,entrega_servicio,pedido,servicio_codigo,servicio,cantidad,unidad\n2026-12-07,ESV-000721,PV-000721,SRV-001,Servicio de instalacion,2.000000,h',
      });
    }

    if (path === '/api/reportes/inventario') {
      if (simularFalloInventario) return responder(503, { message: 'Inventario temporalmente no disponible.' });
      const pagina = Number(url.searchParams.get('pagina') || 1);
      const paginaTransito = Number(url.searchParams.get('pagina_transito') || 1);
      return responder(200, {
        reporte: {
          resumen: { productos_con_stock: 2, cantidad_unidades: '10.000000', valoracion_moneda_base: '300.0000000000' },
          existencias: {
            pagina,
            por_pagina: 20,
            total: 21,
            datos: [{ almacen_id: pagina, almacen: `Almacén ${pagina}`, producto_id: pagina, codigo: `SKU-STOCK-${pagina}`, producto: `Producto de stock ${pagina}`, cantidad: '5.000000', costo_promedio: '30.0000000000', valoracion: '150.0000000000' }],
          },
          transito: {
            moneda_base: 'PEN',
            cantidad_traslados_pendientes: 21,
            valoracion_moneda_base: '945.0000000000',
            pagina: paginaTransito,
            por_pagina: 20,
            total: 21,
            datos: [{ traslado_id: paginaTransito, referencia: `TR-DEMO-${paginaTransito}`, almacen_origen_id: 1, almacen_origen: 'Almacen Central', almacen_destino_id: 2, almacen_destino: 'Almacen Norte', producto_id: paginaTransito, codigo: `SKU-TRANSITO-${paginaTransito}`, producto: `Producto en transito ${paginaTransito}`, simbolo: 'und', cantidad_pendiente: '3.000000', costo_unitario: '15.0000000000', valoracion_moneda_base: '45.0000000000' }],
          },
        },
      });
    }

    if (path === '/api/reportes/inventario/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'almacen,producto_codigo,producto,cantidad,costo_promedio,valoracion\nAlmacén 1,SKU-STOCK-1,Producto de stock 1,5.000000,30.0000000000,150.0000000000\n',
      });
    }

    if (path === '/api/reportes/compras') {
      return responder(200, {
        reporte: {
          periodo: { desde: '2026-12-01', hasta: '2026-12-07' },
          por_moneda: [{ moneda: 'PEN', cantidad_recepciones: 1, importe_recibido: '80.00' }],
          detalle: {
            pagina: Number(url.searchParams.get('pagina') || 1),
            por_pagina: 20,
            total: 1,
            datos: [{
              recepcion_id: 42, numero_recepcion: 'REC-0001', fecha: '2026-12-07', numero_orden: 'OC-0001',
              moneda: 'PEN', proveedor: 'Proveedor demostración', proveedor_tipo_documento: 'RUC',
              proveedor_numero_documento: '20123456789', almacen: 'Principal', codigo_producto: 'SKU-001',
              producto: 'Producto de prueba', unidad: 'und', cantidad: '2.000000',
              costo_unitario: '40.0000000000', costo_total: '80.0000000000',
            }],
          },
        },
      });
    }

    if (path === '/api/reportes/compras/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'recepcion,proveedor,producto,cantidad,costo_total\nREC-0001,Proveedor demostración,SKU-001,2,80.00\n',
      });
    }

    if (path === '/api/reportes/ventas/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'fecha,numero,total\n2026-12-07,V-0001,100.00\n',
      });
    }

    if (path === '/api/reportes/documentos-financieros-venta/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'fecha,numero,naturaleza,condicion_pago,moneda,cliente,subtotal,total_descuento,base_imponible,total_impuesto,total\n2026-12-07,DFV-000001,comercial_no_fiscal,credito,PEN,Cliente,100.00,5.00,95.00,17.10,112.10\n',
      });
    }

    if (path === '/api/reportes/facturas-proveedor-confirmadas/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'fecha_reconocimiento,fecha_documento,documento_tipo,documento_serie,documento_numero,proveedor,orden_compra,condicion_pago,moneda,tipo_cambio,importe_total,importe_total_moneda_base\n2026-12-07,2026-12-07,01,F001,PROV-0001,Proveedor,OC-0001,credito,PEN,1.00000000,80.00,80.00\n',
      });
    }

    if (path === '/api/reportes/notas-credito-venta/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'fecha,numero,naturaleza,cliente,moneda,importe_total,estado,fecha_reversion\n2026-12-08,NCV-000001,comercial_no_fiscal,Cliente empresa A,PEN,15.00,vigente,\n',
      });
    }

    if (path === '/api/reportes/saldos-favor/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'tipo_saldo,referencia,fecha,tercero,tercero_id,moneda,importe_original,importe_aplicado,saldo_disponible\nanticipo_cliente,Cobro 501,2026-12-12,Cliente saldos empresa A,401,PEN,40.00,10.00,30.00\n',
      });
    }

    if (path === '/api/reportes/antiguedad-saldos/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'tipo_cartera,fecha_corte,tercero,saldo_pendiente\ncobrar,2026-12-09,Cliente con saldo,15.00\n',
      });
    }

    if (path === '/api/reportes/vencimientos/exportar') {
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'tipo_cartera,fecha_corte,tercero,cuenta_id,numero_cuota\ncobrar,2026-12-11,Cliente con vencimiento,52,1\n',
      });
    }

    return responder(200, {});
  });

  return { solicitudes, selecciones, conciliacion, creditos, devolucionesVenta, tesoreria, documentosProveedor, parametrosConfiguracion, politicaContable, controlPerfilEmpresa, controlSeries, controlAfectacionesTributarias, controlIndicadorProductos, controlReporteFinanciero, controlFacturasProveedor, controlSaldosFavor, controlResumenOperativo, controlServiciosDashboard, controlProductosDespachados, controlReporteVentas, controlTerceros, sucursales, controlApiConnection, controlAplicacionAnticipo, controlCargaOrdenesFactura, controlDetalleCompraFactura, controlCargaPedidosDocumentoVenta, controlCargaDocumentosPedidoVenta, anulacionCompra };
}

async function iniciarSesionYSeleccionarEmpresa(page) {
  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await page.locator('input[type="email"]').fill(usuario.email);
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();

  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  await page.getByRole('button', { name: /Empresa Demo/ }).click();
  await expect(page.getByRole('heading', { name: /Hola, Jorge/ })).toBeVisible();
}

async function prepararApiConteos(page, permisos, {
  producto = { id: 710, codigo: 'SKU-COUNT', nombre: 'Producto conteo', tipo: 'producto', controla_existencias: true, controla_lotes: false, controla_vencimientos: false, controla_series: false },
  lotes = [],
  series = [],
  ajustes = [],
  fallosLista = 0,
  fallarCreacion = false,
  fallarAprobacion = false,
} = {}) {
  const api = await interceptarApi(page, permisos);
  const state = { ajustes: [...ajustes], cuerpos: [], aprobaciones: [], rechazos: [], exportaciones: [], fallosLista, fallarCreacion, fallarAprobacion, producto, lotes, series, detalle: null };
  const ajusteDetalle = (cuerpo, id) => ({
    id, almacen_id: cuerpo?.almacen_id ?? 11, producto_id: cuerpo?.producto_id ?? producto.id,
    cantidad_sistema: '2.000000', cantidad_contada: cuerpo?.cantidad_contada ?? '0.000000', estado: 'pendiente',
    observacion: cuerpo?.observacion ?? 'Conteo físico de prueba', created_at: '2026-12-17T10:00:00Z',
    almacen: { id: cuerpo?.almacen_id ?? 11, codigo: 'ALM-01', nombre: 'Almacén principal' },
    producto, solicitante: { id: 41, name: 'Jorge Campos' }, lotes_contados: [], series_contadas: [],
  });
  const responder = (route, status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });

  await page.route('**/api/inventario/ajustes**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const detalleMatch = path.match(/\/api\/inventario\/ajustes\/(\d+)$/);
    const aprobarMatch = path.match(/\/api\/inventario\/ajustes\/(\d+)\/aprobar$/);
    const rechazarMatch = path.match(/\/api\/inventario\/ajustes\/(\d+)\/rechazar$/);
    if (path === '/api/inventario/ajustes/exportar' && request.method() === 'GET') {
      state.exportaciones.push(Object.fromEntries(url.searchParams.entries()));
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFconteo_id,estado\n911,pendiente\n' });
    }
    if (path === '/api/inventario/ajustes' && request.method() === 'GET') {
      if (state.fallosLista > 0) {
        state.fallosLista -= 1;
        return responder(route, 503, { message: 'Conteos temporalmente no disponibles.' });
      }
      const estado = url.searchParams.get('estado');
      const pageSize = 25;
      const filas = state.ajustes.filter((ajuste) => !estado || ajuste.estado === estado);
      return responder(route, 200, { ajustes: { data: filas, current_page: Number(url.searchParams.get('page') || 1), last_page: 1, per_page: pageSize, total: filas.length } });
    }
    if (path === '/api/inventario/ajustes' && request.method() === 'POST') {
      const body = request.postDataJSON();
      state.cuerpos.push(body);
      if (state.fallarCreacion) {
        state.fallarCreacion = false;
        return responder(route, 422, { message: 'Revisa las cantidades y la trazabilidad del conteo.' });
      }
      const ajuste = ajusteDetalle(body, 910 + state.cuerpos.length);
      ajuste.lotes_contados = (body.lotes ?? []).map((fila, index) => ({ id: 930 + index, codigo_lote: fila.codigo_lote, cantidad_sistema: '0.000000', cantidad_contada: fila.cantidad, fecha_ingreso: fila.fecha_ingreso, fecha_vencimiento: fila.fecha_vencimiento }));
      ajuste.series_contadas = (body.series ?? []).map((fila, index) => ({ id: 950 + index, numero_serie: fila.numero_serie, codigo_lote_contado: fila.codigo_lote ?? null, contada: true, estado_sistema: null }));
      state.detalle = ajuste;
      state.ajustes.unshift(ajuste);
      return responder(route, 201, { message: 'Conteo registrado y pendiente de aprobación.', ajuste });
    }
    if (detalleMatch && request.method() === 'GET') {
      const ajuste = state.ajustes.find((fila) => Number(fila.id) === Number(detalleMatch[1])) ?? state.detalle ?? ajusteDetalle(null, Number(detalleMatch[1]));
      return responder(route, 200, { ajuste });
    }
    if (aprobarMatch && request.method() === 'POST') {
      const body = request.postDataJSON();
      state.aprobaciones.push({ id: Number(aprobarMatch[1]), body });
      if (state.fallarAprobacion) return responder(route, 409, { message: 'El saldo cambió desde el conteo.' });
      return responder(route, 200, { message: 'Ajuste aprobado correctamente.', ajuste: { ...state.detalle, estado: 'aprobado' } });
    }
    if (rechazarMatch && request.method() === 'POST') {
      const body = request.postDataJSON();
      state.rechazos.push({ id: Number(rechazarMatch[1]), body });
      return responder(route, 200, { message: 'Conteo rechazado.', ajuste: { ...state.detalle, estado: 'rechazado', motivo_rechazo: body.motivo_rechazo } });
    }
    return route.fallback();
  });
  await page.route('**/api/almacenes**', async (route) => {
    if (route.request().method() !== 'GET') return route.fallback();
    return responder(route, 200, { almacenes: { data: [{ id: 11, codigo: 'ALM-01', nombre: 'Almacén principal', activo: true }], current_page: 1, last_page: 1, per_page: 25, total: 1 } });
  });
  await page.route('**/api/productos**', async (route) => {
    if (route.request().method() !== 'GET') return route.fallback();
    const url = new URL(route.request().url());
    const path = url.pathname;
    if (path === `/api/productos/${state.producto.id}`) return responder(route, 200, { producto: state.producto });
    if (path === '/api/productos') return responder(route, 200, { productos: { data: [state.producto], current_page: 1, last_page: 1, per_page: 25, total: 1 } });
    return route.fallback();
  });
  await page.route('**/api/inventario/existencias**', async (route) => {
    if (route.request().method() !== 'GET') return route.fallback();
    return responder(route, 200, { existencias: { data: [{ almacen_id: 11, producto_id: state.producto.id, cantidad: '2.000000', costo_promedio: '4.0000000000' }], current_page: 1, last_page: 1, total: 1 } });
  });
  await page.route('**/api/inventario/lotes**', async (route) => {
    if (route.request().method() !== 'GET' || new URL(route.request().url()).pathname !== '/api/inventario/lotes') return route.fallback();
    return responder(route, 200, { lotes: { data: state.lotes, current_page: 1, last_page: 1, per_page: 100, total: state.lotes.length } });
  });
  await page.route('**/api/inventario/series**', async (route) => {
    if (route.request().method() !== 'GET') return route.fallback();
    return responder(route, 200, { series: { data: state.series, current_page: 1, last_page: 1, per_page: 100, total: state.series.length } });
  });

  return { api, state };
}

test('permite iniciar sesión y seleccionar una empresa solo con teclado', async ({ page }) => {
  await interceptarApi(page, ['productos.ver']);
  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles de inicio de sesión').toEqual([]);

  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Saltar al contenido principal' })).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(page.locator('input[type="email"]')).toBeFocused();
  await page.keyboard.type(usuario.email);
  await page.keyboard.press('Tab');
  await expect(page.locator('input[type="password"]')).toBeFocused();
  await page.keyboard.type('password-de-prueba');
  await page.keyboard.press('Tab');
  await expect(page.getByRole('button', { name: /Iniciar sesión/ })).toBeFocused();
  await page.keyboard.press('Enter');

  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Opciones de selección de empresa').toEqual([]);
  const opcionEmpresa = page.getByRole('button', { name: /Empresa Demo/ });
  await opcionEmpresa.focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: /Hola, Jorge/ })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Navegación y dashboard').toEqual([]);
});

test('inicia sesión, selecciona empresa y muestra el dashboard desde la API', async ({ page }) => {
  const api = await interceptarApi(page, ['productos.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);

  await expect(await mostrarEnlaceNavegacion(page, /Productos y servicios/)).toBeVisible();
  await expect(page.locator('.stat-card').filter({ hasText: 'Productos' })).toContainText('23');
  expect(api.solicitudes.some(({ path, query }) => path === '/api/productos'
    && new URLSearchParams(query).get('activo') === '1'
    && new URLSearchParams(query).get('por_pagina') === '1')).toBe(true);
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(empresa.id));
  expect(api.selecciones).toEqual([{ empresa_id: empresa.id }]);

  expect(api.solicitudes.find(({ path, metodo }) => path === '/api/auth/login' && metodo === 'POST')?.autorizacion).toBeUndefined();
  expect(api.solicitudes.filter(({ path }) => path !== '/api/auth/login').every(({ autorizacion }) => autorizacion === 'Bearer pat-ui-e2e')).toBe(true);
});

test('la aplicacion empresarial no descarga el codigo del portal de plataforma', async ({ page }) => {
  const componentes = [];
  page.on('request', (request) => {
    const ruta = new URL(request.url()).pathname;
    if (ruta.endsWith('/src/App.jsx') || ruta.endsWith('/src/PlataformaApp.jsx')) componentes.push(ruta);
  });
  await interceptarApi(page, []);

  await iniciarSesionYSeleccionarEmpresa(page);

  expect(componentes.some((ruta) => ruta.endsWith('/src/App.jsx'))).toBe(true);
  expect(componentes.some((ruta) => ruta.endsWith('/src/PlataformaApp.jsx'))).toBe(false);

  await page.goto('/plataforma-extra');
  await expect(page.getByRole('heading', { name: /Hola, Jorge/ })).toBeVisible();
  expect(componentes.some((ruta) => ruta.endsWith('/src/App.jsx'))).toBe(true);
  expect(componentes.some((ruta) => ruta.endsWith('/src/PlataformaApp.jsx'))).toBe(false);
});

test('anuncia la carga diferida de la aplicacion empresarial y muestra el login al terminar', async ({ page }) => {
  let continuarCarga;
  let marcarSolicitud;
  const solicitudApp = new Promise((resolve) => { marcarSolicitud = resolve; });
  const cargaLiberada = new Promise((resolve) => { continuarCarga = resolve; });
  await page.route('**/src/App.jsx*', async (route) => {
    marcarSolicitud();
    await cargaLiberada;
    await route.continue();
  });
  await interceptarApi(page, []);

  await page.goto('/');
  try {
    await solicitudApp;
    await expect(page.getByRole('status')).toHaveText(/^Cargando CAMDIX ERP/);
  } finally {
    continuarCarga();
  }

  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await expect(page.getByRole('status')).toHaveCount(0);
});

test('el texto visible del dashboard y navegación cumple contraste AA en navegador', async ({ page }) => {
  await interceptarApi(page, [
    'productos.ver',
    'reportes.ver',
    'cuentas_por_pagar.ver',
    'compras.facturas.ver',
    'ventas.documentos_financieros.ver',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await expect(page.getByRole('heading', { name: /Hola, Jorge/ })).toBeVisible();
  await Promise.all([
    page.locator('.upcoming-due-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.financial-aging-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.financial-sales-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.supplier-invoice-summary .table-loading').waitFor({ state: 'detached' }),
  ]);

  const incumplimientos = await escanearContrasteVisible(page);
  expect(incumplimientos).toEqual([]);
});

test('el inicio usa superficies blancas y naranja accesible como acento', async ({ page }) => {
  await interceptarApi(page, ['productos.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  const tema = await page.locator('.app-shell').evaluate((shell) => {
    const sidebar = shell.querySelector('.erp-sidebar');
    const inicio = sidebar.querySelector('.erp-nav-link.selected');
    const tarjeta = shell.querySelector('.dashboard-page .stat-card');
    return {
      acento: getComputedStyle(shell).getPropertyValue('--blue').trim(),
      fondoMenu: getComputedStyle(sidebar).backgroundColor,
      fondoSeleccion: getComputedStyle(inicio).backgroundColor,
      bordeTarjeta: getComputedStyle(tarjeta).borderTopColor,
    };
  });

  expect(tema).toEqual({
    acento: '#c45100',
    fondoMenu: 'rgb(255, 255, 255)',
    fondoSeleccion: 'rgb(255, 240, 228)',
    bordeTarjeta: 'rgb(196, 81, 0)',
  });

  const enlaceModulo = page.locator('.quick-links button').first();
  await expect(enlaceModulo.locator('svg.quick-link-icon[aria-hidden="true"]')).toHaveCount(1);
  await expect(enlaceModulo.locator('span')).toHaveCount(0);
});

test('las gestiones empresariales conservan el mismo tema blanco y naranja de Inicio', async ({ page }) => {
  await interceptarApi(page, ['ventas.ver', 'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cotizaciones');
  await expect(page.getByRole('heading', { name: 'Cotizaciones de venta' })).toBeVisible();

  const tema = await page.locator('.app-shell').evaluate((shell) => {
    const sidebar = shell.querySelector('.erp-sidebar');
    const gestion = sidebar.querySelector('.erp-nav-link[aria-current="page"]');
    const accion = shell.querySelector('.content-page .primary-button');
    const pestana = shell.querySelector('.erp-route-tabs a[aria-current="page"]');
    return {
      acento: getComputedStyle(shell).getPropertyValue('--blue').trim(),
      fondoMenu: getComputedStyle(sidebar).backgroundColor,
      fondoTrabajo: getComputedStyle(shell.querySelector('.main-area')).backgroundColor,
      fondoSeleccion: getComputedStyle(gestion).backgroundColor,
      fondoAccion: getComputedStyle(accion).backgroundColor,
      colorPestana: getComputedStyle(pestana).color,
      bordePestana: getComputedStyle(pestana).borderBottomColor,
    };
  });

  expect(tema).toEqual({
    acento: '#c45100',
    fondoMenu: 'rgb(255, 255, 255)',
    fondoTrabajo: 'rgb(255, 255, 255)',
    fondoSeleccion: 'rgb(255, 240, 228)',
    fondoAccion: 'rgb(196, 81, 0)',
    colorPestana: 'rgb(159, 61, 0)',
    bordePestana: 'rgb(196, 81, 0)',
  });
});

test('el inicio carga primero los indicadores y después inicia los paneles detallados', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver', 'caja.ver']);
  let marcarConsultaPendiente;
  let liberarConsultaPendiente;
  let marcarTesoreriaIniciada;
  let tesoreriaIniciada = false;
  const consultaPendiente = new Promise((resolve) => { marcarConsultaPendiente = resolve; });
  const consultaTesoreria = new Promise((resolve) => { marcarTesoreriaIniciada = resolve; });
  const esperaParaLiberar = new Promise((resolve) => { liberarConsultaPendiente = resolve; });

  await page.route(
    (url) => url.pathname.endsWith('/api/terceros') && url.searchParams.get('por_pagina') === '1',
    async (route) => {
      marcarConsultaPendiente();
      await esperaParaLiberar;
      await route.fallback();
    },
  );
  await page.route('**/api/tesoreria/saldos', async (route) => {
    tesoreriaIniciada = true;
    marcarTesoreriaIniciada();
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ saldos_tesoreria: {
        cajas: [{ caja_id: 1, caja: 'Caja de prueba', sesion_caja_id: 1, moneda: 'PEN', saldo: '150.00' }],
        cuentas_bancarias: [],
      } }),
    });
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await consultaPendiente;
    expect(tesoreriaIniciada).toBe(false);
  } finally {
    liberarConsultaPendiente();
  }

  await expect(page.locator('.stat-card').first().locator('strong')).toHaveText('1');
  await consultaTesoreria;
  await expect(page.getByTestId('tesoreria-total-PEN')).toContainText('PEN 150.00');
});

test('los formularios y reportes visibles cumplen contraste AA', async ({ page }) => {
  test.setTimeout(120_000);
  const permisos = [
    'terceros.ver', 'terceros.crear', 'productos.ver', 'productos.crear',
    'reportes.ver', 'reportes.exportar', 'ventas.ver', 'ventas.devoluciones.ver', 'compras.ver', 'inventario.ver',
    'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver',
    'caja.ver', 'caja.configurar', 'bancos.ver', 'bancos.conciliar',
  ];
  await interceptarApi(page, permisos);
  await iniciarSesionYSeleccionarEmpresa(page);

  const comprobarPantalla = async (nombre) => {
    const incumplimientos = await escanearContrasteVisible(page);
    expect(incumplimientos, nombre).toEqual([]);
  };

  await navegarA(page, 'Clientes y proveedores');
  await expect(page.getByRole('heading', { name: 'Clientes y proveedores', exact: true })).toBeVisible();
  await comprobarPantalla('Lista de clientes y proveedores');
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await comprobarPantalla('Formulario de terceros');
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Productos y servicios');
  await expect(page.getByRole('heading', { name: 'Productos y servicios', exact: true })).toBeVisible();
  await comprobarPantalla('Lista de productos');
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await comprobarPantalla('Formulario de producto');
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Cajas');
  await expect(page.getByRole('heading', { name: 'Cajas', exact: true })).toBeVisible();
  await comprobarPantalla('Lista de cajas');
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await comprobarPantalla('Formulario de caja');
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Reportes');
  await expect(page.getByRole('heading', { name: 'Reportes', exact: true })).toBeVisible();
  await comprobarPantalla('Reportes comerciales e inventario');

  await navegarA(page, /Antig/);
  await expect(page.getByRole('heading', { name: 'Programación de vencimientos' })).toBeVisible({ timeout: 15_000 });
  await expect(page.getByRole('table', { name: 'Cuotas pendientes por vencimiento' })).toBeVisible({ timeout: 15_000 });
  await comprobarPantalla('Antigüedad y programación de vencimientos');
});

test('las listas operativas restantes cumplen contraste AA', async ({ page }) => {
  test.setTimeout(120_000);
  const permisos = [
    'usuarios.roles.ver', 'roles.ver', 'productos.ver', 'inventario.ver',
    'inventario.almacenes.ver', 'compras.ver', 'compras.facturas.ver',
    'ventas.ver', 'ventas.cotizaciones.ver', 'ventas.documentos_financieros.ver',
    'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'bancos.ver', 'caja.ver',
  ];
  await interceptarApi(page, permisos);
  await iniciarSesionYSeleccionarEmpresa(page);

  const pantallas = [
    'Usuarios', 'Roles y permisos', 'Categor', 'Unidades de medida', 'Listas de precios',
    'Almacenes', 'Existencias', 'Compras', 'Ventas', 'Cotizaciones',
    'Facturas de proveedor', 'Cuentas por cobrar', 'Cuentas por pagar',
    'Cuentas bancarias', 'Medios de pago',
  ];

  for (const nombre of pantallas) {
    const navegacion = await mostrarEnlaceNavegacion(page, new RegExp(nombre, 'i'));
    await navegarA(page, new RegExp(nombre, 'i'));
    await expect(navegacion).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('main .content-page')).toBeVisible({ timeout: 15_000 });
    await expect(page.locator('main .table-loading')).toHaveCount(0, { timeout: 15_000 });
    const incumplimientos = await escanearContrasteVisible(page);
    expect(incumplimientos, `Lista: ${nombre}`).toEqual([]);
    expect(await escanearNombresAccesibles(page), `Controles sin nombre en lista: ${nombre}`).toEqual([]);
  }
});

test('los formularios operativos representativos cumplen contraste AA', async ({ page }) => {
  const permisos = [
    'usuarios.roles.ver', 'usuarios.roles.gestionar', 'roles.ver', 'roles.crear',
    'productos.ver', 'productos.crear', 'productos.gestionar_precios',
    'inventario.almacenes.ver', 'inventario.almacenes.gestionar',
    'compras.ver', 'compras.crear', 'ventas.ver', 'ventas.crear', 'ventas.cotizaciones.ver',
    'ventas.cotizaciones.crear', 'bancos.ver', 'bancos.configurar', 'caja.ver', 'caja.configurar',
  ];
  await interceptarApi(page, permisos);
  await iniciarSesionYSeleccionarEmpresa(page);

  const formularios = [
    'Usuarios', 'Roles y permisos', 'Categor', 'Unidades de medida', 'Listas de precios',
    'Almacenes', 'Compras', 'Ventas', 'Cotizaciones', 'Cuentas bancarias', 'Medios de pago',
  ];

  for (const nombre of formularios) {
    const navegacion = await mostrarEnlaceNavegacion(page, new RegExp(nombre, 'i'));
    await navegarA(page, new RegExp(nombre, 'i'));
    await expect(navegacion).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('.table-loading')).toHaveCount(0);
    const crear = page.getByRole('button', { name: /Nuevo registro/ });
    await expect(crear, `Nuevo registro en ${nombre}`).toBeVisible();
    await crear.click();
    const dialogo = page.getByRole('dialog');
    await expect(dialogo).toBeVisible();
    await expect(dialogo.getByRole('button', { name: 'Guardar registro' })).toBeVisible();
    const incumplimientos = await escanearContrasteVisible(page);
    expect(incumplimientos, `Formulario: ${nombre}`).toEqual([]);
    expect(await escanearNombresAccesibles(page), `Controles sin nombre en formulario: ${nombre}`).toEqual([]);
    await dialogo.getByRole('button', { name: 'Cancelar' }).click();
  }
});

test('el dashboard extrae el conteo de pedidos desde la clave pedidos de la respuesta de ventas', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);

  const tarjetaVentas = page.locator('.stat-card').filter({ hasText: 'Pedidos de venta' });
  await expect(tarjetaVentas.locator('strong')).toHaveText('0');
  expect(api.solicitudes.some(({ path, query }) => path === '/api/ventas'
    && new URLSearchParams(query).get('por_pagina') === '1')).toBe(true);
});

test('al cambiar de empresa actualiza los indicadores aunque los permisos sean iguales', async ({ page }) => {
  const api = await interceptarApi(page, ['productos.ver'], {
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['productos.ver'],
      [segundaEmpresa.id]: ['productos.ver'],
    },
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  const tarjeta = page.locator('.stat-card').filter({ hasText: 'Productos' });
  await expect(tarjeta.locator('strong')).toHaveText('23');

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));

  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await expect(tarjeta.locator('strong')).toHaveText('5');
  expect(api.selecciones).toEqual([{ empresa_id: empresa.id }, { empresa_id: segundaEmpresa.id }]);
});

test('el dashboard restringe saldos y antiguedad por empresa y permiso activo', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['caja.ver', 'reportes.ver', 'cuentas_por_pagar.ver', 'compras.facturas.ver', 'ventas.documentos_financieros.ver'],
      [segundaEmpresa.id]: ['bancos.ver', 'reportes.ver', 'cuentas_por_cobrar.ver', 'ventas.documentos_financieros.ver'],
    },
  });
  const saldosSolicitados = [];

  await page.route('**/api/tesoreria/saldos', async (route) => {
    const empresaId = Number(await page.getByLabel('Empresa activa').inputValue());
    saldosSolicitados.push(empresaId);
    const datos = empresaId === empresa.id
      ? {
        cajas: [
          { caja_id: 1, caja: 'Caja Empresa Demo', sesion_caja_id: 11, moneda: 'PEN', saldo: '100.00', saldo_moneda_base: '100.00' },
          { caja_id: 5, caja: 'Caja Empresa Demo 2', sesion_caja_id: 12, moneda: 'PEN', saldo: '25.55', saldo_moneda_base: '25.55' },
        ],
        cuentas_bancarias: [{ cuenta_bancaria_id: 2, cuenta: 'Banco privado A', moneda: 'USD', saldo: '2.00', saldo_moneda_base: '7.00' }],
      }
      : {
        cajas: [{ caja_id: 3, caja: 'Caja privada B', sesion_caja_id: 33, moneda: 'PEN', saldo: '300.00', saldo_moneda_base: '300.00' }],
        cuentas_bancarias: [
          { cuenta_bancaria_id: 4, cuenta: 'Banco Empresa Segura', moneda: 'USD', saldo: '20.00', saldo_moneda_base: '70.00' },
          { cuenta_bancaria_id: 6, cuenta: 'Banco Empresa Segura 2', moneda: 'USD', saldo: '7.25', saldo_moneda_base: '25.00' },
        ],
      };

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ saldos_tesoreria: datos }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);

  let tarjeta = page.locator('.treasury-balance-card').first();
  await expect(tarjeta.locator('.balance-section')).toHaveCount(2);
  await expect(tarjeta.locator('.balance-section').nth(1).locator('.balance-row').nth(0)).toContainText('Caja Empresa Demo');
  await expect(tarjeta.getByText('Banco privado A')).toHaveCount(0);
  await expect(tarjeta.getByTestId('tesoreria-total-PEN')).toContainText('PEN 125.55');
  await expect(tarjeta.getByTestId('tesoreria-total-USD')).toHaveCount(0);
  let antiguedad = page.locator('.financial-aging-summary');
  await expect(antiguedad.locator('.balance-section')).toHaveCount(1);
  await expect(antiguedad.getByText('Por pagar', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('Por cobrar', { exact: true })).toHaveCount(0);
  await expect(antiguedad.getByText('PEN 15.00', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('PEN 5.00', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('PEN 10.00', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('No vencido', { exact: true })).toBeVisible();
  const graficoAntiguedad = antiguedad.getByRole('img', { name: /Distribución de antigüedad de cuentas por pagar en PEN/ });
  await expect(graficoAntiguedad).toBeVisible();
  await expect(graficoAntiguedad.locator('.dashboard-aging-segment')).toHaveCount(5);
  let proximosVencimientos = page.locator('.upcoming-due-summary');
  await expect(proximosVencimientos.getByText('Por pagar', { exact: true })).toBeVisible();
  await expect(proximosVencimientos.getByText('PEN 75.00', { exact: true })).toBeVisible();
  await expect(proximosVencimientos.getByTestId('dashboard-due-bars').getByRole('img', { name: 'Por pagar: PEN 75.00' })).toBeVisible();
  const filaVencimiento = proximosVencimientos.getByTestId('dashboard-due-bars').locator('.dashboard-mini-bar-row').first();
  const etiquetaVencimiento = await filaVencimiento.locator('.dashboard-mini-bar-label').boundingBox();
  const detalleVencimiento = await filaVencimiento.locator('small').boundingBox();
  expect(etiquetaVencimiento.y + etiquetaVencimiento.height).toBeLessThanOrEqual(detalleVencimiento.y + 1);
  await expect(proximosVencimientos.getByText('Por cobrar', { exact: true })).toHaveCount(0);
  const solicitudVencimientosA = api.solicitudes.find(({ path, query }) => path === '/api/reportes/vencimientos'
    && new URLSearchParams(query).get('tipo') === 'pagar');
  const consultaVencimientosA = new URLSearchParams(solicitudVencimientosA?.query);
  expect(consultaVencimientosA.get('fecha_corte')).toBe(consultaVencimientosA.get('desde'));
  expect(consultaVencimientosA.get('desde')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect(consultaVencimientosA.get('hasta')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect((Date.parse(`${consultaVencimientosA.get('hasta')}T00:00:00`) - Date.parse(`${consultaVencimientosA.get('desde')}T00:00:00`)) / 86400000).toBe(30);
  expect(consultaVencimientosA.get('por_pagina')).toBe('1');
  expect(consultaVencimientosA.has('empresa_id')).toBe(false);
  const ventasConfirmadas = page.locator('.financial-sales-summary');
  await expect(ventasConfirmadas.getByText('PEN 112.10', { exact: true })).toBeVisible();
  await expect(ventasConfirmadas.getByText(/1 documento/)).toBeVisible();
  const solicitudVentasA = api.solicitudes.find(({ path }) => path === '/api/reportes/documentos-financieros-venta');
  const consultaVentasA = new URLSearchParams(solicitudVentasA?.query);
  expect(consultaVentasA.get('desde')).toMatch(/^\d{4}-\d{2}-01$/);
  expect(consultaVentasA.get('hasta')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect(consultaVentasA.get('por_pagina')).toBe('1');
  expect(consultaVentasA.has('empresa_id')).toBe(false);
  const facturasProveedor = page.locator('.supplier-invoice-summary');
  await expect(facturasProveedor.getByText('PEN 80.00', { exact: true })).toBeVisible();
  await expect(facturasProveedor.getByText(/1 factura/)).toBeVisible();
  const solicitudFacturasProveedorA = api.solicitudes.find(({ path }) => path === '/api/reportes/facturas-proveedor-confirmadas');
  const consultaFacturasProveedorA = new URLSearchParams(solicitudFacturasProveedorA?.query);
  expect(consultaFacturasProveedorA.get('desde')).toMatch(/^\d{4}-\d{2}-01$/);
  expect(consultaFacturasProveedorA.get('hasta')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect(consultaFacturasProveedorA.get('por_pagina')).toBe('1');
  expect(consultaFacturasProveedorA.has('empresa_id')).toBe(false);
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'pagar')).toBe(true);
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'cobrar')).toBe(false);

  const solicitudesAntesDeCambiar = api.solicitudes.length;
  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));

  tarjeta = page.locator('.treasury-balance-card').first();
  await expect(tarjeta.locator('.balance-section').nth(1).locator('.balance-row').nth(0)).toContainText('Banco Empresa Segura');
  await expect(tarjeta.getByText('Caja privada B')).toHaveCount(0);
  await expect(tarjeta.getByTestId('tesoreria-total-USD')).toContainText('USD 27.25');
  await expect(tarjeta.getByTestId('tesoreria-total-PEN')).toHaveCount(0);
  antiguedad = page.locator('.financial-aging-summary');
  await expect(antiguedad.locator('.balance-section')).toHaveCount(1);
  await expect(antiguedad.getByText('Por cobrar', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('Por pagar', { exact: true })).toHaveCount(0);
  await expect(antiguedad.getByText('USD 90.00', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('USD 60.00', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('USD 30.00', { exact: true })).toBeVisible();
  await expect(antiguedad.getByText('PEN 15.00', { exact: true })).toHaveCount(0);
  proximosVencimientos = page.locator('.upcoming-due-summary');
  await expect(proximosVencimientos.getByText('Por cobrar', { exact: true })).toBeVisible();
  await expect(proximosVencimientos.getByText('USD 75.00', { exact: true })).toBeVisible();
  await expect(proximosVencimientos.getByText('Por pagar', { exact: true })).toHaveCount(0);
  await expect(ventasConfirmadas.getByText('USD 450.00', { exact: true })).toBeVisible();
  await expect(ventasConfirmadas.getByText(/2 documentos/)).toBeVisible();
  await expect(ventasConfirmadas.getByText('PEN 112.10', { exact: true })).toHaveCount(0);
  expect(saldosSolicitados[0]).toBe(empresa.id);
  expect(saldosSolicitados.at(-1)).toBe(segundaEmpresa.id);
  expect(saldosSolicitados.every((id) => id === empresa.id || id === segundaEmpresa.id)).toBe(true);
  const solicitudesNuevaEmpresa = api.solicitudes.slice(solicitudesAntesDeCambiar);
  await expect(page.locator('.supplier-invoice-summary')).toHaveCount(0);
  expect(solicitudesNuevaEmpresa.some(({ path }) => path === '/api/reportes/facturas-proveedor-confirmadas')).toBe(false);
  expect(solicitudesNuevaEmpresa.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'cobrar')).toBe(true);
  expect(solicitudesNuevaEmpresa.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'pagar')).toBe(false);
  expect(solicitudesNuevaEmpresa.some(({ path, query }) => path === '/api/reportes/vencimientos'
    && new URLSearchParams(query).get('tipo') === 'cobrar')).toBe(true);
  expect(solicitudesNuevaEmpresa.some(({ path, query }) => path === '/api/reportes/vencimientos'
    && new URLSearchParams(query).get('tipo') === 'pagar')).toBe(false);
  expect(solicitudesNuevaEmpresa.some(({ path, query }) => path === '/api/reportes/documentos-financieros-venta'
    && new URLSearchParams(query).get('desde') === consultaVentasA.get('desde'))).toBe(true);
});

test('el dashboard solo consulta ventas confirmadas con ambos permisos requeridos', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    permisosPorEmpresa: { [empresa.id]: ['reportes.ver'] },
  });

  await iniciarSesionYSeleccionarEmpresa(page);

  await expect(page.locator('.financial-sales-summary')).toHaveCount(0);
  await expect(page.locator('.supplier-invoice-summary')).toHaveCount(0);
  await expect(page.locator('.upcoming-due-summary')).toHaveCount(0);
  await expect(page.locator('.available-balances-summary')).toHaveCount(0);
  await expect(page.locator('.operational-flow-summary')).toHaveCount(0);
  await expect(page.locator('.services-attended-summary')).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/documentos-financieros-venta')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/facturas-proveedor-confirmadas')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/vencimientos')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/saldos-favor')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/resumen')).toBe(false);
});

test('el dashboard presenta saldos a favor por cartera y descarta respuestas de la empresa anterior', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    demorarSaldosFavorEmpresaA: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['reportes.ver', 'cuentas_por_cobrar.ver'],
      [segundaEmpresa.id]: ['reportes.ver', 'cuentas_por_pagar.ver'],
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlSaldosFavor.empresaAPendiente).toBe(true);

    const resumen = page.locator('.available-balances-summary');
    await expect(resumen).toBeVisible();
    await expect(resumen.getByText(/Anticipos de clientes/)).toHaveCount(0);
    await expect(resumen.getByText('PEN 30.00', { exact: true })).toHaveCount(0);
    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
    await expect(resumen.getByText(/Anticipos a proveedores/)).toBeVisible();
    await expect(resumen.getByText('USD 35.00', { exact: true })).toBeVisible();
    await expect(resumen.getByText(/Anticipos de clientes/)).toHaveCount(0);
    await expect(resumen.getByText('PEN 30.00', { exact: true })).toHaveCount(0);

    const respuestaEmpresaA = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/reportes/saldos-favor');
    api.controlSaldosFavor.liberarEmpresaA?.();
    await respuestaEmpresaA;
    await expect(resumen.getByText('USD 35.00', { exact: true })).toBeVisible();
    await expect(resumen.getByText('PEN 30.00', { exact: true })).toHaveCount(0);

    const solicitudes = api.solicitudes.filter(({ path }) => path === '/api/reportes/saldos-favor');
    expect(solicitudes.some(({ empresa_id_efectiva }) => empresa_id_efectiva === empresa.id)).toBe(true);
    expect(solicitudes.some(({ empresa_id_efectiva }) => empresa_id_efectiva === segundaEmpresa.id)).toBe(true);
    expect(solicitudes.every(({ empresa_id_efectiva }) => empresa_id_efectiva === empresa.id || empresa_id_efectiva === segundaEmpresa.id)).toBe(true);
    for (const solicitud of solicitudes) {
      const query = new URLSearchParams(solicitud.query);
      expect(solicitud.autorizacion).toBe('Bearer pat-ui-e2e');
      expect(query.has('empresa_id')).toBe(false);
      expect(query.has('desde')).toBe(false);
      expect(query.has('hasta')).toBe(false);
      expect(query.get('por_pagina')).toBe('1');
    }
  } finally {
    api.controlSaldosFavor.liberarEmpresaA?.();
  }
});

test('el dashboard distingue despachos y recepciones por empresa, permiso y moneda', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    demorarResumenOperativoEmpresaA: true,
    resumenOperativoPorEmpresa: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['reportes.ver', 'ventas.ver'],
      [segundaEmpresa.id]: ['reportes.ver', 'compras.ver', 'inventario.ver'],
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlResumenOperativo.empresaAPendiente).toBe(true);

    const resumen = page.locator('.operational-flow-summary');
    await expect(resumen.locator('.table-loading')).toContainText('Consultando actividad');
    await expect(resumen.getByText(/Despachos de venta/)).toHaveCount(0);
    await expect(resumen.getByText(/Recepciones de compra/)).toHaveCount(0);

    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
    const recepcionesCompra = resumen.locator('.dashboard-mini-bar-row').filter({ hasText: 'Recepciones de compra' });
    await expect(recepcionesCompra).toContainText('3 documentos');
    await expect(resumen.getByText('USD 25.00', { exact: true })).toBeVisible();
    await expect(resumen.getByText(/Despachos de venta/)).toHaveCount(0);
    await expect(resumen.getByText('PEN 150.00', { exact: true })).toHaveCount(0);
    const inventario = page.locator('.inventory-valuation-summary');
    const productosConStock = inventario.locator('.dashboard-metric-tile').filter({ hasText: 'Productos con stock' });
    await expect(productosConStock).toContainText('3');
    await expect(inventario.getByText('USD 875.25', { exact: true })).toBeVisible();

    const respuestaEmpresaA = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/reportes/resumen');
    api.controlResumenOperativo.liberarEmpresaA?.();
    await respuestaEmpresaA;
    await expect(resumen.getByText('USD 25.00', { exact: true })).toBeVisible();
    await expect(resumen.getByText('PEN 150.00', { exact: true })).toHaveCount(0);
    await expect(inventario.getByText('USD 875.25', { exact: true })).toBeVisible();
    await expect(inventario.getByText('PEN 300.00', { exact: true })).toHaveCount(0);

    const solicitudes = api.solicitudes.filter(({ path }) => path === '/api/reportes/resumen');
    expect(solicitudes.some(({ empresa_id_efectiva }) => empresa_id_efectiva === empresa.id)).toBe(true);
    expect(solicitudes.some(({ empresa_id_efectiva }) => empresa_id_efectiva === segundaEmpresa.id)).toBe(true);
    for (const solicitud of solicitudes) {
      const query = new URLSearchParams(solicitud.query);
      expect(solicitud.autorizacion).toBe('Bearer pat-ui-e2e');
      expect(query.has('empresa_id')).toBe(false);
      expect(query.get('desde')).toMatch(/^\d{4}-\d{2}-01$/);
      expect(query.get('hasta')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    }
  } finally {
    api.controlResumenOperativo.liberarEmpresaA?.();
  }
});

test('el dashboard resume productos despachados por empresa y moneda con permisos de ventas y reportes', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    productosDespachadosPorEmpresa: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['reportes.ver', 'ventas.ver'],
      [segundaEmpresa.id]: ['reportes.ver', 'ventas.ver'],
    },
  });

  await iniciarSesionYSeleccionarEmpresa(page);

  const resumen = page.locator('.dashboard-top-products');
  await expect(resumen.getByText(/Producto de empresa A/).first()).toBeVisible();
  await expect(resumen.getByText('PEN 100.00', { exact: true })).toBeVisible();
  await expect(resumen.getByText('USD 30.00', { exact: true })).toBeVisible();
  await expect(resumen.locator('[data-testid="producto-despachado-dashboard"]')).toHaveCount(2);
  await expect(resumen.getByTestId('dashboard-top-product-bars').locator('.dashboard-mini-bar-group')).toHaveCount(2);
  await expect(resumen.getByTestId('dashboard-top-product-bars').getByRole('img', { name: 'Producto de empresa A: PEN 100.00' })).toBeVisible();
  await expect(resumen.getByText(/no es ingreso confirmado/)).toBeVisible();
  await expect(resumen.getByTestId('dashboard-top-product-bars').getByRole('img', { name: 'Producto de empresa A: PEN 100.00' })).toBeVisible();

  const consultasA = api.solicitudes.filter(({ path, empresa_id_efectiva }) => path === '/api/reportes/ventas' && empresa_id_efectiva === empresa.id);
  expect(consultasA.length).toBeGreaterThan(0);
  for (const solicitud of consultasA) {
    const query = new URLSearchParams(solicitud.query);
    expect(solicitud.autorizacion).toBe('Bearer pat-ui-e2e');
    expect(query.has('empresa_id')).toBe(false);
    expect(query.get('desde')).toMatch(/^\d{4}-\d{2}-01$/);
    expect(query.get('hasta')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  }

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await expect(resumen.getByText(/Producto de empresa B/)).toBeVisible();
  await expect(resumen.getByText('USD 210.00', { exact: true })).toBeVisible();
  await expect(resumen.getByText(/Producto de empresa A/)).toHaveCount(0);
  await expect(resumen.locator('[data-testid="producto-despachado-dashboard"]')).toHaveCount(1);
});

test('el dashboard descarta el resumen tardío de productos de la empresa anterior', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    demorarProductosDespachadosEmpresaA: true,
    productosDespachadosPorEmpresa: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['reportes.ver', 'ventas.ver'],
      [segundaEmpresa.id]: ['reportes.ver', 'ventas.ver'],
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlProductosDespachados.empresaAPendiente).toBe(true);

    const resumen = page.locator('.dashboard-top-products');
    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
    await expect(resumen.getByText(/Producto de empresa B/)).toBeVisible();

    const respuestaEmpresaA = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/reportes/ventas');
    api.controlProductosDespachados.liberarEmpresaA?.();
    await respuestaEmpresaA;
    await expect(resumen.getByText(/Producto de empresa B/)).toBeVisible();
    await expect(resumen.getByText(/Producto de empresa A/)).toHaveCount(0);
    await expect(resumen.getByText('USD 210.00', { exact: true })).toBeVisible();
  } finally {
    api.controlProductosDespachados.liberarEmpresaA?.();
  }
});

test('el dashboard no consulta productos despachados sin ambos permisos requeridos', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    permisosPorEmpresa: { [empresa.id]: ['ventas.ver'] },
  });

  await iniciarSesionYSeleccionarEmpresa(page);

  await expect(page.locator('.dashboard-top-products')).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/ventas')).toBe(false);
});

test('el dashboard muestra existencias valorizadas con permiso de inventario sin exponer ventas ni compras', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    resumenOperativoPorEmpresa: true,
    permisosPorEmpresa: { [empresa.id]: ['reportes.ver', 'inventario.ver'] },
  });

  await iniciarSesionYSeleccionarEmpresa(page);

  const inventario = page.locator('.inventory-valuation-summary');
  await expect(inventario.getByTestId('dashboard-inventory-metrics').locator('.dashboard-metric-tile').first()).toContainText('Productos con stock');
  await expect(inventario.getByTestId('dashboard-inventory-metrics').locator('.dashboard-metric-tile').first().locator('strong')).toHaveText('2');
  await expect(inventario.getByText('PEN 300.00', { exact: true })).toBeVisible();
  await expect(page.locator('.operational-flow-summary')).toHaveCount(0);
  await expect(inventario.getByTestId('dashboard-inventory-metrics').getByText(/Costo promedio · preliminar/)).toBeVisible();
  const resumenes = api.solicitudes.filter(({ path }) => path === '/api/reportes/resumen');
  expect(resumenes.length).toBeGreaterThan(0);
  for (const solicitud of resumenes) {
    expect(solicitud.autorizacion).toBe('Bearer pat-ui-e2e');
    expect(solicitud.empresa_id_efectiva).toBe(empresa.id);
    expect(new URLSearchParams(solicitud.query).has('empresa_id')).toBe(false);
  }
});

test('el resumen de servicios atendidos cambia con la empresa y descarta su respuesta tardía', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    demorarServiciosDashboardEmpresaA: true,
    serviciosDashboardPorEmpresa: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['reportes.ver', 'ventas.ver'],
      [segundaEmpresa.id]: ['reportes.ver', 'ventas.ver'],
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlServiciosDashboard.empresaAPendiente).toBe(true);

    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
    const servicios = page.locator('.services-attended-summary');
    await expect(servicios.locator('.dashboard-metric-tile').filter({ hasText: 'Entregas' })).toContainText('5');
    await expect(servicios.locator('.dashboard-metric-tile').filter({ hasText: 'Líneas atendidas' })).toContainText('7');

    api.controlServiciosDashboard.liberarEmpresaA?.();
    await expect(servicios.locator('.dashboard-metric-tile').filter({ hasText: 'Entregas' })).toContainText('5');
    await expect(servicios.locator('.dashboard-metric-tile').filter({ hasText: 'Entregas' })).not.toContainText('2');

    const solicitudes = api.solicitudes.filter(({ path }) => path === '/api/reportes/servicios');
    expect(solicitudes.some(({ empresa_id_efectiva }) => empresa_id_efectiva === empresa.id)).toBe(true);
    expect(solicitudes.some(({ empresa_id_efectiva }) => empresa_id_efectiva === segundaEmpresa.id)).toBe(true);
    for (const solicitud of solicitudes) {
      const query = new URLSearchParams(solicitud.query);
      expect(solicitud.autorizacion).toBe('Bearer pat-ui-e2e');
      expect(query.has('empresa_id')).toBe(false);
      expect(query.get('por_pagina')).toBe('1');
    }
  } finally {
    api.controlServiciosDashboard.liberarEmpresaA?.();
  }
});

test('un reporte financiero tardio no muestra ventas de la empresa anterior', async ({ page }) => {
  const api = await interceptarApi(page, [], {
    demorarReporteFinancieroEmpresaA: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['reportes.ver', 'ventas.documentos_financieros.ver'],
      [segundaEmpresa.id]: ['reportes.ver', 'ventas.documentos_financieros.ver'],
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlReporteFinanciero.empresaAPendiente).toBe(true);

    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    const resumen = page.locator('.financial-sales-summary');
    await expect(resumen.getByText('USD 450.00', { exact: true })).toBeVisible();

    api.controlReporteFinanciero.liberarEmpresaA?.();
    await expect(resumen.getByText('USD 450.00', { exact: true })).toBeVisible();
    await expect(resumen.getByText('PEN 112.10', { exact: true })).toHaveCount(0);
  } finally {
    api.controlReporteFinanciero.liberarEmpresaA?.();
  }
});

test('una respuesta tardia de facturas de proveedor no expone montos de la empresa anterior', async ({ page }) => {
  const permisos = ['reportes.ver', 'compras.facturas.ver', 'cuentas_por_pagar.ver'];
  const api = await interceptarApi(page, [], {
    demorarFacturasProveedorEmpresaA: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: permisos,
      [segundaEmpresa.id]: permisos,
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlFacturasProveedor.empresaAPendiente).toBe(true);

    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    const tarjeta = page.locator('.supplier-invoice-summary');
    await expect(tarjeta.getByText('USD 240.00', { exact: true })).toBeVisible();

    api.controlFacturasProveedor.liberarEmpresaA?.();
    await expect(tarjeta.getByText('USD 240.00', { exact: true })).toBeVisible();
    await expect(tarjeta.getByText('PEN 80.00', { exact: true })).toHaveCount(0);
  } finally {
    api.controlFacturasProveedor.liberarEmpresaA?.();
  }
});

test('una respuesta tardia del dashboard no reemplaza los datos de la nueva empresa', async ({ page }) => {
  const api = await interceptarApi(page, ['productos.ver'], {
    demorarIndicadorEmpresaA: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['productos.ver'],
      [segundaEmpresa.id]: ['productos.ver'],
    },
  });

  try {
    await iniciarSesionYSeleccionarEmpresa(page);
    await expect.poll(() => api.controlIndicadorProductos.empresaAPendiente).toBe(true);

    await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
    const tarjeta = page.locator('.stat-card').filter({ hasText: 'Productos' });
    await expect(tarjeta.locator('strong')).toHaveText('5');
    api.controlIndicadorProductos.liberarEmpresaA?.();
    await expect(tarjeta.locator('strong')).toHaveText('5');
  } finally {
    api.controlIndicadorProductos.liberarEmpresaA?.();
  }
});

test('un indicador que falla queda no disponible y puede reintentarse sin mostrarse como cero', async ({ page }) => {
  const api = await interceptarApi(page, ['productos.ver'], { simularFalloIndicadorProductos: true });
  await iniciarSesionYSeleccionarEmpresa(page);

  const aviso = page.getByRole('alert').filter({ hasText: 'Se muestran como no disponibles, no como cero.' });
  const tarjeta = page.locator('.stat-card').filter({ hasText: 'Productos' });
  await expect(aviso).toBeVisible();
  expect(api.controlIndicadorProductos.fallos).toBeGreaterThan(0);
  await expect(tarjeta.locator('strong')).toHaveText('—');
  await expect(tarjeta.locator('small')).toHaveText('No disponible');

  api.controlIndicadorProductos.permitirRecuperacion = true;
  await aviso.getByRole('button', { name: 'Reintentar' }).click();
  await expect(aviso).toHaveCount(0);
  await expect(tarjeta.locator('strong')).toHaveText('23');
  expect(api.solicitudes.filter(({ path, query }) => path === '/api/productos' && query.includes('por_pagina=1')).length).toBe(api.controlIndicadorProductos.fallos + 1);
});

test('la navegación empresarial conserva sus módulos y se puede recorrer en móvil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'usuarios.roles.ver', 'empresas.ver', 'reportes.ver', 'roles.ver', 'terceros.ver', 'productos.ver',
    'inventario.almacenes.ver', 'inventario.ver', 'compras.ver', 'caja.ver', 'bancos.ver', 'bancos.conciliar',
    'ventas.ver', 'ventas.documentos_financieros.ver', 'compras.facturas.ver', 'cuentas_por_cobrar.ver',
    'cuentas_por_pagar.ver', 'ventas.cotizaciones.ver', 'configuracion.ver',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  await Promise.all([
    page.locator('.treasury-balance-card').filter({ hasText: 'Saldos por origen' }).locator('.table-loading').waitFor({ state: 'detached' }),
    page.locator('.financial-aging-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.upcoming-due-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.supplier-invoice-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.financial-sales-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.available-balances-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.operational-flow-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.inventory-valuation-summary .table-loading').waitFor({ state: 'detached' }),
    page.locator('.services-attended-summary .table-loading').waitFor({ state: 'detached' }),
  ]);
  await expect(page.locator('.upcoming-due-summary')).toContainText('Por pagar');
  await expect(page.locator('.supplier-invoice-summary')).toContainText('PEN 80.00');
  await expect(page.locator('.financial-sales-summary')).toContainText('PEN 112.10');
  await expect(page.locator('.financial-aging-summary')).toContainText('No vencido');
  await expect(page.locator('.available-balances-summary')).toContainText('PEN 30.00');
  await expect(page.locator('.operational-flow-summary')).toContainText('PEN 150.00');
  await expect(page.locator('.inventory-valuation-summary')).toContainText('PEN 300.00');
  await expect(page.locator('.services-attended-summary .dashboard-metric-tile').filter({ hasText: 'Entregas' })).toContainText('1');
  const medidasTarjetasFinancieras = await page.locator('.dashboard-page .treasury-balance-card').evaluateAll((tarjetas) => tarjetas.map((tarjeta) => {
    const rect = tarjeta.getBoundingClientRect();
    return { clase: tarjeta.className, derecha: rect.right, ancho: tarjeta.clientWidth, contenido: tarjeta.scrollWidth };
  }));
  expect(medidasTarjetasFinancieras.length).toBeGreaterThanOrEqual(5);
  for (const medida of medidasTarjetasFinancieras) {
    expect(medida.derecha, medida.clase).toBeLessThanOrEqual(375);
    expect(medida.contenido, medida.clase).toBeLessThanOrEqual(medida.ancho + 1);
  }
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

  await page.getByRole('button', { name: 'Abrir men\u00fa de navegaci\u00f3n' }).click();
  const menuMovil = page.getByRole('dialog', { name: 'Men\u00fa de navegaci\u00f3n' });
  await expect(menuMovil).toBeVisible();
  await expect(menuMovil).toHaveAttribute('aria-modal', 'true');
  const configuracion = await mostrarEnlaceNavegacion(page, 'Configuraci\u00f3n');
  await expect(configuracion).toBeVisible();
  await expect(grupoNavegacion(page, 'Administraci\u00f3n')).toHaveAttribute('aria-expanded', 'true');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

  await configuracion.focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: 'Configuraci\u00f3n' })).toBeVisible();
  await expect(menuMovil).toHaveCount(0);
  await expect(page.getByRole('main')).toBeFocused();
});

test('las gestiones comerciales unificadas conservan ruta, pestañas y permisos', async ({ page }) => {
  await interceptarApi(page, [
    'ventas.ver', 'ventas.cotizaciones.ver', 'ventas.documentos_financieros.ver', 'cuentas_por_cobrar.ver',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  const grupoComercial = grupoNavegacion(page, 'Comercial');
  await expect(grupoComercial).toHaveAttribute('aria-expanded', 'false');
  const panelId = await grupoComercial.getAttribute('aria-controls');
  const panelComercial = page.locator(`#${panelId}`);
  await expect(panelComercial).toBeHidden();

  await grupoComercial.click();
  await expect(grupoComercial).toHaveAttribute('aria-expanded', 'true');
  await expect(enlaceNavegacion(page, 'Cotizaciones')).toBeVisible();
  await grupoComercial.click();
  await expect(grupoComercial).toHaveAttribute('aria-expanded', 'false');
  await expect(panelComercial).toBeHidden();

  await page.evaluate(() => { window.location.hash = '#/comercial/cotizaciones'; });
  await expect(page).toHaveURL(/#\/comercial\/cotizaciones$/);
  await expect(grupoComercial).toHaveAttribute('aria-expanded', 'true');
  await expect(enlaceNavegacion(page, 'Cotizaciones')).toHaveAttribute('aria-current', 'page');

  const pestanas = page.getByRole('navigation', { name: 'Secciones de Comercial' });
  const pestanaPedidosNotas = pestanas.getByRole('link', { name: 'Pedidos y notas de venta', exact: true });
  await expect(pestanaPedidosNotas).toBeVisible();
  await pestanaPedidosNotas.click();
  await expect(page).toHaveURL(/#\/comercial\/pedidos-y-notas-de-venta$/);
  await expect(pestanaPedidosNotas).toHaveAttribute('aria-current', 'page');
  await expect(page.getByRole('button', { name: 'Pedidos', exact: true })).toHaveAttribute('aria-pressed', 'true');
  await page.getByRole('button', { name: 'Notas de venta generadas', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Notas de venta internas' })).toBeVisible();

  await navegarA(page, 'Facturación');
  const pestanaDocumentos = page.getByRole('tab', { name: 'Documentos de venta', exact: true });
  const pestanaCredito = page.getByRole('tab', { name: 'Notas de crédito', exact: true });
  const pestanaDebito = page.getByRole('tab', { name: 'Notas de débito', exact: true });
  await expect(pestanaDocumentos).toHaveAttribute('aria-selected', 'true');
  await pestanaCredito.click();
  await expect(pestanaCredito).toHaveAttribute('aria-selected', 'true');
  await pestanaCredito.focus();
  await page.keyboard.press('End');
  await expect(pestanaDebito).toHaveAttribute('aria-selected', 'true');
  await expect(pestanaDebito).toBeFocused();
  await page.keyboard.press('Home');
  await expect(pestanaDocumentos).toHaveAttribute('aria-selected', 'true');
});

test('el menú móvil mantiene las etiquetas en una línea y usa un fondo claro legible', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 780 });
  await interceptarApi(page, ['ventas.ver', 'ventas.cotizaciones.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  await page.getByRole('button', { name: 'Abrir menú de navegación' }).click();
  const sidebar = page.locator('#erp-sidebar');
  await expect(sidebar).toBeVisible();
  await expect(sidebar).toHaveCSS('background-color', 'rgb(255, 255, 255)');
  await expect(sidebar.locator('.erp-nav-link[aria-current="page"]')).toHaveCSS('background-color', 'rgb(255, 240, 228)');
  await grupoNavegacion(page, 'Comercial').click();

  const etiqueta = enlaceNavegacion(page, 'Notas de venta').locator('.erp-nav-label');
  await expect(etiqueta).toBeVisible();
  const medidas = await etiqueta.evaluate((elemento) => ({
    altura: elemento.getBoundingClientRect().height,
    altoMaximo: Number.parseFloat(getComputedStyle(elemento).fontSize) * 1.5,
    anchoContenido: elemento.scrollWidth,
    anchoDisponible: elemento.clientWidth,
    ajusteLinea: getComputedStyle(elemento).whiteSpace,
  }));

  expect(medidas.ajusteLinea).toBe('nowrap');
  expect(medidas.altura).toBeLessThanOrEqual(medidas.altoMaximo);
  expect(medidas.anchoContenido).toBeLessThanOrEqual(medidas.anchoDisponible + 1);
});

test('las acciones de cotizaciones son solo iconos y conservan nombres accesibles', async ({ page }) => {
  await interceptarApi(page, [
    'ventas.cotizaciones.ver',
    'ventas.cotizaciones.registrar_respuesta',
    'ventas.cotizaciones.anular',
    'ventas.cotizaciones.editar',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cotizaciones');

  for (const etiqueta of [
    'Aceptar Cotización COT-000071',
    'Rechazar Cotización COT-000071',
    'Anular Cotización COT-000071',
    'Ver detalle de Cotización COT-000071',
    'Editar Cotización COT-000071',
  ]) {
    const boton = page.getByRole('button', { name: etiqueta, exact: true });
    await expect(boton).toBeVisible();
    await expect(boton.locator('svg[aria-hidden="true"]')).toHaveCount(1);
    await expect(boton.locator('span')).toHaveCount(0);
    await expect(boton).toHaveAttribute('title', etiqueta);
  }

  await expect(page.getByRole('button', { name: 'Aceptar Cotización COT-000071', exact: true })).toHaveCSS('color', 'rgb(159, 61, 0)');
});

test('la navegación móvil funciona con teclado y cierra por backdrop o Escape devolviendo el foco', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, ['terceros.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  const trigger = page.getByRole('button', { name: 'Abrir menú de navegación' });
  await trigger.focus();
  await page.keyboard.press('Enter');
  const menu = page.getByRole('dialog', { name: 'Menú de navegación' });
  await expect(menu).toBeVisible();
  await expect(menu).toHaveAttribute('aria-modal', 'true');

  await enlaceNavegacion(page, 'Inicio').focus();
  await page.keyboard.press('Tab');
  const grupoMaestros = grupoNavegacion(page, 'Maestros');
  await expect(grupoMaestros).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(grupoMaestros).toHaveAttribute('aria-expanded', 'true');
  await page.keyboard.press('Tab');
  const enlaceTerceros = enlaceNavegacion(page, 'Clientes y proveedores');
  await expect(enlaceTerceros).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/#\/maestros\/terceros$/);
  await expect(menu).toHaveCount(0);
  await expect(page.getByRole('main')).toBeFocused();

  await trigger.focus();
  await page.keyboard.press('Enter');
  await expect(menu).toBeVisible();
  await page.mouse.click(350, 400);
  await expect(menu).toHaveCount(0);
  await expect(trigger).toBeFocused();

  await trigger.press('Enter');
  await expect(menu).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(menu).toHaveCount(0);
  await expect(trigger).toBeFocused();
});

test('las tablas y el formulario de cobros caben en el viewport móvil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos', 'test.mobile.cobro',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cobros');
  await expect(page.getByRole('heading', { name: 'Cobros', exact: true })).toBeVisible({ timeout: 15000 });
  await expect(page.getByText('Cliente de prueba móvil')).toBeVisible({ timeout: 10000 });
  await expect(page.getByRole('button', { name: 'Ver detalle de cobro #880 de Cliente de prueba móvil' })).toBeVisible();

  const tabla = page.locator('.treasury-page .table-scroll');
  const medidasTabla = await tabla.evaluate((elemento) => ({
    ancho: elemento.clientWidth,
    contenido: elemento.scrollWidth,
    derecha: elemento.getBoundingClientRect().right,
    overflow: getComputedStyle(elemento).overflowX,
  }));
  expect(medidasTabla.derecha).toBeLessThanOrEqual(375);
  expect(medidasTabla.contenido).toBeGreaterThan(medidasTabla.ancho);
  expect(medidasTabla.overflow).toBe('auto');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

  await page.getByRole('button', { name: 'Registrar cobro' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  const medidasDialogo = await dialog.evaluate((elemento) => ({
    izquierda: elemento.getBoundingClientRect().left,
    derecha: elemento.getBoundingClientRect().right,
    ancho: elemento.clientWidth,
    contenido: elemento.scrollWidth,
  }));
  expect(medidasDialogo.izquierda).toBeGreaterThanOrEqual(0);
  expect(medidasDialogo.derecha).toBeLessThanOrEqual(375);
  expect(medidasDialogo.contenido).toBeLessThanOrEqual(medidasDialogo.ancho);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

test('los formularios de compra y venta caben en un viewport movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'compras.ver', 'compras.crear', 'ventas.ver', 'ventas.crear', 'productos.ver', 'terceros.ver',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  for (const modulo of ['Compras', 'Ventas']) {
    await navegarA(page, modulo);
    await page.getByRole('button', { name: /Nuevo registro/ }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    const bounds = await dialog.boundingBox();
    expect(bounds).toBeTruthy();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    await dialog.getByRole('button', { name: 'Cancelar' }).click();
    await expect(dialog).toHaveCount(0);
  }
});

test('los formularios de tesoreria se pueden usar en un viewport movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'caja.ver', 'caja.configurar', 'caja.abrir', 'caja.registrar_ingresos', 'caja.registrar_egresos',
    'bancos.ver', 'bancos.configurar', 'bancos.registrar_movimientos', 'bancos.conciliar',
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  async function comprobarDialogo(dialog) {
    await expect(dialog).toBeVisible();
    const incumplimientos = await escanearContrasteVisible(page);
    expect(incumplimientos, 'Formulario de tesorería').toEqual([]);
    const bounds = await dialog.boundingBox();
    expect(bounds).toBeTruthy();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

    const acciones = dialog.locator('.form-actions');
    await acciones.scrollIntoViewIfNeeded();
    await expect(acciones.getByRole('button').last()).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
  }

  for (const modulo of ['Cajas', 'Cuentas bancarias']) {
    await navegarA(page, modulo);
    await page.getByRole('button', { name: 'Nuevo registro' }).click();
    const dialog = page.getByRole('dialog');
    await comprobarDialogo(dialog);
    await dialog.getByRole('button', { name: 'Cancelar' }).click();
  }

  await navegarA(page, 'Pagos');
  await page.getByRole('button', { name: 'Registrar pago', exact: true }).click();
  const dialogPago = page.getByRole('dialog');
  await comprobarDialogo(dialogPago);
  await dialogPago.getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Sesiones de caja');
  await page.getByRole('button', { name: 'Abrir caja' }).click();
  const dialogApertura = page.getByRole('dialog');
  await comprobarDialogo(dialogApertura);
  await dialogApertura.getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Movimientos de tesorería');
  await page.getByRole('button', { name: 'Transferir', exact: true }).click();
  const dialogTransferencia = page.getByRole('dialog');
  await comprobarDialogo(dialogTransferencia);
  await dialogTransferencia.getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Conciliación bancaria');
  await page.getByRole('button', { name: 'Nuevo extracto', exact: true }).click();
  const formularioExtracto = page.locator('.bank-reconciliation-card').filter({ has: page.getByRole('heading', { name: 'Registrar extracto' }) });
  await expect(formularioExtracto).toBeVisible();
  const incumplimientosExtracto = await escanearContrasteVisible(page);
  expect(incumplimientosExtracto, 'Formulario de extracto bancario').toEqual([]);
  const extractoBounds = await formularioExtracto.boundingBox();
  expect(extractoBounds).toBeTruthy();
  expect(extractoBounds.x).toBeGreaterThanOrEqual(0);
  expect(extractoBounds.x + extractoBounds.width).toBeLessThanOrEqual(375);
  const accionesExtracto = formularioExtracto.locator('.form-actions');
  await accionesExtracto.scrollIntoViewIfNeeded();
  await expect(accionesExtracto.getByRole('button', { name: 'Registrar extracto' })).toBeInViewport();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

test('los reportes mantienen las tablas dentro de contenedores desplazables en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'ventas.ver', 'compras.ver', 'inventario.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('heading', { name: 'Reportes' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Existencias actuales por almacén y producto' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Recepciones de compra por producto y costo' })).toBeVisible();

  const containers = page.locator('.reports-page .report-table-scroll');
  const count = await containers.count();
  expect(count).toBeGreaterThan(0);
  const measurements = await containers.evaluateAll((elements) => elements.map((element) => ({
    right: element.getBoundingClientRect().right,
    width: element.clientWidth,
    contentWidth: element.scrollWidth,
    overflowX: getComputedStyle(element).overflowX,
  })));

  expect(measurements.every((item) => item.right <= 375)).toBe(true);
  expect(measurements.some((item) => item.contentWidth > item.width && ['auto', 'scroll'].includes(item.overflowX))).toBe(true);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

test('inventario, terceros y miembros no ensanchan la pagina en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, ['usuarios.roles.ver', 'terceros.ver', 'productos.ver', 'inventario.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  const pantallas = [
    { modulo: 'Usuarios', titulo: 'Usuarios de la empresa' },
    { modulo: 'Clientes y proveedores', titulo: 'Clientes y proveedores' },
    { modulo: 'Existencias', titulo: 'Existencias por almacén' },
    { modulo: 'Kardex', titulo: 'Kardex' },
  ];

  for (const pantalla of pantallas) {
    await navegarA(page, pantalla.modulo);
    await expect(page.getByRole('heading', { name: pantalla.titulo, exact: true })).toBeVisible();
    const dimensions = await page.evaluate(() => ({
      width: document.documentElement.clientWidth,
      contentWidth: document.documentElement.scrollWidth,
      contentRight: Math.max(...Array.from(document.querySelectorAll('.content-page')).map((element) => element.getBoundingClientRect().right)),
      scrollAreas: Array.from(document.querySelectorAll('.content-page .table-scroll')).map((element) => ({
        right: element.getBoundingClientRect().right,
        overflowX: getComputedStyle(element).overflowX,
      })),
    }));

    expect(dimensions.width).toBe(375);
    expect(dimensions.contentWidth).toBeLessThanOrEqual(375);
    expect(dimensions.contentRight).toBeLessThanOrEqual(375);
    expect(dimensions.scrollAreas.every((area) => area.right <= 375 && ['auto', 'scroll'].includes(area.overflowX))).toBe(true);
  }
});

test('consulta, pagina, imprime y exporta el kardex del almacen y producto activos', async ({ page }) => {
  const api = await interceptarApi(page, ['inventario.ver', 'reportes.exportar']);
  const consultas = [];
  const exportaciones = [];
  const catalogos = { almacenes: [], productos: [] };
  await page.addInitScript(() => {
    window.__impresiones = 0;
    window.print = () => { window.__impresiones += 1; };
  });
  await page.route('**/api/almacenes**', (route) => {
    const request = route.request();
    catalogos.almacenes.push({ query: new URL(request.url()).searchParams, authorization: request.headers().authorization });
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ almacenes: { data: [{ id: 5, codigo: 'ALM-01', nombre: 'Almacén central', activo: true }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/productos**', (route) => {
    const request = route.request();
    catalogos.productos.push({ query: new URL(request.url()).searchParams, authorization: request.headers().authorization });
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ productos: { data: [{ id: 7, codigo: 'PROD-01', nombre: 'Producto demostrativo', controla_existencias: true, activo: true }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/inventario/kardex?**', (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    const pagina = Number(url.searchParams.get('page') ?? 1);
    consultas.push({ path: url.pathname, query: url.searchParams, autorizacion: solicitud.headers().authorization });
    api.solicitudes.push({ path: url.pathname, metodo: solicitud.method(), autorizacion: solicitud.headers().authorization, query: url.searchParams.toString() });
    const movimiento = {
      id: pagina,
      created_at: '2026-12-10T10:00:00Z',
      tipo: 'entrada',
      operacion: { tipo: 'entrada_manual', referencia: `REFERENCIA-${pagina}`, usuario: { name: 'Operador de prueba' } },
      cantidad: '5.000000',
      cantidad_anterior: '0.000000',
      cantidad_posterior: '5.000000',
      costo_unitario: '2.5000000000',
      costo_total: '12.5000000000',
    };
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ almacen: { id: 5 }, producto: { id: 7 }, movimientos: { data: [movimiento], current_page: pagina, last_page: 2, per_page: 50, total: 2, from: pagina, to: pagina } }),
    });
  });
  await page.route('**/api/inventario/kardex/exportar**', (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    exportaciones.push({ path: url.pathname, query: url.searchParams, autorizacion: solicitud.headers().authorization });
    return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFalmacen,producto,fecha_hora\r\nAlmacén central,Producto demostrativo,2026-12-10\r\n' });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Kardex');
  await page.getByLabel('Almacén', { exact: true }).selectOption('5');
  await page.getByLabel('Producto con control de existencias', { exact: true }).selectOption('7');
  expect(catalogos.almacenes.every(({ query, authorization }) => Number(query.get('por_pagina')) <= 25 && !query.has('empresa_id') && authorization === 'Bearer pat-ui-e2e')).toBe(true);
  expect(catalogos.productos.every(({ query, authorization }) => query.get('controla_existencias') === '1' && Number(query.get('por_pagina')) <= 25 && !query.has('empresa_id') && authorization === 'Bearer pat-ui-e2e')).toBe(true);
  await page.getByRole('button', { name: 'Consultar kardex', exact: true }).click();
  await expect(page.getByText('REFERENCIA-1', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Siguiente', exact: true }).click();
  await expect(page.getByText('REFERENCIA-2', { exact: true })).toBeVisible();
  expect(consultas).toHaveLength(2);
  expect(consultas[1].query.get('page')).toBe('2');
  expect(consultas[1].query.get('almacen_id')).toBe('5');
  expect(consultas[1].query.get('producto_id')).toBe('7');
  expect(consultas.every(({ query }) => !query.has('empresa_id'))).toBe(true);

  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar Kardex CSV', exact: true }).click();
  expect((await descarga).suggestedFilename()).toBe('kardex_almacen_5_producto_7.csv');
  expect(exportaciones).toHaveLength(1);
  expect(exportaciones[0].path).toBe('/api/inventario/kardex/exportar');
  expect(exportaciones[0].autorizacion).toBe('Bearer pat-ui-e2e');
  expect(exportaciones[0].query.get('almacen_id')).toBe('5');
  expect(exportaciones[0].query.get('producto_id')).toBe('7');
  expect(exportaciones[0].query.has('empresa_id')).toBe(false);
  expect(exportaciones[0].query.has('page')).toBe(false);
  expect(exportaciones[0].query.has('por_pagina')).toBe(false);

  await page.getByRole('button', { name: 'Imprimir página actual', exact: true }).click();
  expect(await page.evaluate(() => window.__impresiones)).toBe(1);
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.kardex-print-banner')).toBeVisible();
  await expect(page.getByText('ALM-01 · Almacén central · PROD-01 · Producto demostrativo', { exact: true })).toBeVisible();
  await expect(page.getByText('Se imprimen 1 de 2 movimientos · Página 2 de 2.', { exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Kardex', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Consultar kardex', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Exportar Kardex CSV', exact: true })).toBeHidden();
  await expect(page.getByText('REFERENCIA-2', { exact: true })).toBeVisible();
  await expect(page.getByText('REFERENCIA-1', { exact: true })).toHaveCount(0);
});

test('busca cajas con paginacion remota para filtrar y abrir sesiones sin enviar empresa', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver', 'caja.abrir']);
  const aperturas = [];
  await page.route('**/api/cajas/5/sesiones', async (route) => {
    const request = route.request();
    if (request.method() !== 'POST') return route.fallback();
    aperturas.push({ body: request.postDataJSON(), authorization: request.headers().authorization });
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Apertura registrada.' }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sesiones de caja');
  const filtroCaja = page.getByRole('combobox', { name: 'Caja', exact: true });
  await page.getByRole('searchbox', { name: 'Buscar caja' }).fill('Caja PEN');
  await filtroCaja.selectOption('5');
  await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/sesiones-caja'
    && new URLSearchParams(query).get('caja_id') === '5')).toBe(true);

  await page.getByRole('button', { name: 'Abrir caja', exact: true }).click();
  const dialog = page.getByRole('dialog', { name: 'Abrir sesión de caja' });
  await page.getByRole('searchbox', { name: 'Buscar caja activa' }).fill('Caja PEN');
  await dialog.getByLabel('Caja activa', { exact: true }).selectOption('5');
  await dialog.getByLabel('Importe de apertura').fill('100.00');
  await dialog.getByRole('button', { name: 'Registrar apertura', exact: true }).click();
  await expect(dialog).toBeHidden();

  const consultasCajas = api.solicitudes.filter(({ path }) => path === '/api/cajas');
  expect(consultasCajas.length).toBeGreaterThan(0);
  expect(consultasCajas.every(({ query }) => {
    const parametros = new URLSearchParams(query);
    return parametros.get('activo') === '1'
      && Number(parametros.get('por_pagina')) <= 25
      && !parametros.has('empresa_id');
  })).toBe(true);
  expect(aperturas).toHaveLength(1);
  expect(aperturas[0].body).toMatchObject({ importe_apertura: '100.00', tipo_cambio: '1' });
  expect('empresa_id' in aperturas[0].body).toBe(false);
  expect(aperturas[0].authorization).toBe('Bearer pat-ui-e2e');
});

test('configura niveles de stock desde la empresa activa y no envía un identificador de empresa', async ({ page }) => {
  const api = await interceptarApi(page, [
    'inventario.ver', 'inventario.almacenes.ver', 'inventario.niveles.gestionar', 'productos.ver',
  ]);
  const solicitudes = [];
  const nivel = {
    id: 17,
    almacen_id: 1,
    almacen_codigo: 'PRI-01',
    almacen_nombre: 'Almacén principal',
    producto_id: 7,
    producto_codigo: 'PROD-01',
    producto_nombre: 'Producto demostrativo',
    cantidad_actual: '3.000000',
    cantidad_minima: '5.000000',
    cantidad_maxima: null,
    estado_nivel: 'bajo',
  };
  let existente = { ...nivel };
  await page.route('**/api/inventario/niveles**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const solicitud = { path: url.pathname, method: request.method(), body: request.postDataJSON?.() ?? null };
    solicitudes.push(solicitud);
    api.solicitudes.push({ path: url.pathname, metodo: request.method(), autorizacion: request.headers().authorization, query: url.searchParams.toString() });
    if (request.method() === 'GET') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ niveles_stock: { data: existente ? [existente] : [], current_page: 1, last_page: 1, per_page: 25, total: existente ? 1 : 0 } }) });
    }
    if (request.method() === 'PUT') {
      existente = { ...nivel, cantidad_minima: solicitud.body.cantidad_minima, cantidad_maxima: solicitud.body.cantidad_maxima };
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ message: 'Niveles actualizados.', nivel_stock: existente }) });
    }
    if (request.method() === 'DELETE') {
      existente = null;
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ message: 'Configuración retirada.' }) });
    }

    return route.fulfill({ status: 405, contentType: 'application/json', body: JSON.stringify({ message: 'Método no permitido.' }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Niveles de stock');
  await expect(page.getByRole('heading', { name: 'Niveles de stock', exact: true })).toBeVisible();
  await expect(page.getByText('Bajo mínimo', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Editar', exact: true }).click();
  await page.getByLabel('Cantidad mínima').fill('4.500000');
  await page.getByLabel('Cantidad máxima').fill('12');
  await page.getByRole('button', { name: 'Guardar niveles' }).click();
  await expect(page.getByText('4.500000', { exact: true })).toBeVisible();
  expect(solicitudes.some(({ method, body }) => method === 'PUT' && body?.cantidad_minima === '4.500000' && body?.cantidad_maxima === '12' && !Object.hasOwn(body, 'empresa_id'))).toBe(true);

  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'Retirar', exact: true }).click();
  await expect(page.getByText('No hay niveles configurados', { exact: true })).toBeVisible();
  expect(solicitudes.some(({ method, path }) => method === 'DELETE' && path === '/api/inventario/niveles/1/7')).toBe(true);
  expect(api.solicitudes.filter(({ path }) => path === '/api/inventario/niveles').every(({ query }) => !query.includes('empresa_id'))).toBe(true);
});

test('registra y consulta traslados desde Almacenes con clave idempotente y contexto del token', async ({ page }) => {
  const api = await interceptarApi(page, ['inventario.ver', 'inventario.trasladar', 'inventario.almacenes.ver', 'productos.ver', 'reportes.exportar']);
  const solicitudes = [];
  let transferencias = [];
  const filtrosTransito = [];
  let filtrosExportacion = null;
  const operacion = {
    id: 708,
    tipo: 'transferencia',
    referencia: 'TRASLADO-UI-708',
    created_at: '2026-12-17T10:00:00Z',
    usuario: { name: 'Operador demo' },
    movimientos: [
      { tipo: 'transferencia_salida', cantidad: '2.000000', almacen: { codigo: 'ALM-A', nombre: 'Almacén A' }, producto: { codigo: 'SKU-01', nombre: 'Producto demo' }, asignacionesLotes: [{ cantidad: '2.000000', lote: { codigo_lote: 'LOTE-A' } }], asignacionesSeries: [] },
      { tipo: 'transferencia_entrada', cantidad: '2.000000', almacen: { codigo: 'ALM-B', nombre: 'Almacén B' }, producto: { codigo: 'SKU-01', nombre: 'Producto demo' }, asignacionesLotes: [], asignacionesSeries: [] },
    ],
  };

  await page.route('**/api/almacenes**', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ almacenes: { data: [{ id: 1, codigo: 'ALM-A', nombre: 'Almacén A' }, { id: 2, codigo: 'ALM-B', nombre: 'Almacén B' }], current_page: 1, last_page: 1, total: 2 } }),
  }));
  await page.route('**/api/productos**', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ productos: { data: [{ id: 7, codigo: 'SKU-01', nombre: 'Producto demo', tipo: 'producto', controla_existencias: true }], current_page: 1, last_page: 1, total: 1 } }),
  }));
  await page.route(/\/api\/inventario\/transferencias(?:\?.*)?$/, async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    solicitudes.push({ method: request.method(), path: url.pathname, query: url.searchParams.toString(), body: request.postDataJSON?.() ?? null, authorization: request.headers().authorization });
    api.solicitudes.push({ path: url.pathname, metodo: request.method(), query: url.searchParams.toString(), autorizacion: request.headers().authorization });
    if (request.method() === 'POST') {
      transferencias = [operacion, ...transferencias];
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Traslado registrado correctamente.', operacion, repetida: false }) });
    }

    const pagina = Number(url.searchParams.get('page') ?? 1);
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ transferencias: { data: transferencias, current_page: pagina, last_page: 1, per_page: 20, total: transferencias.length } }) });
  });
  const trasladoEnTransito = {
    id: 709,
    created_at: '2026-12-17T11:00:00Z',
    referencia: 'TRANSITO-UI-709',
    estado: 'en_transito',
    cantidad_enviada: '3.000000',
    cantidad_recibida: '1.000000',
    usuario: { id: 8, name: 'Operador demo' },
    almacen_origen: { id: 1, codigo: 'ALM-A', nombre: 'Almacén A' },
    almacen_destino: { id: 2, codigo: 'ALM-B', nombre: 'Almacén B' },
    producto: { id: 7, codigo: 'SKU-01', nombre: 'Producto demo' },
    movimiento_salida: { asignaciones_lotes: [], asignaciones_series: [] },
    recepciones: [],
  };
  await page.route(/\/api\/inventario\/transferencias-en-transito\/exportar(?:\?.*)?$/, async (route) => {
    const url = new URL(route.request().url());
    filtrosExportacion = url.searchParams;
    api.solicitudes.push({ path: url.pathname, metodo: route.request().method(), query: url.searchParams.toString(), autorizacion: route.request().headers().authorization });
    await route.fulfill({
      status: 200,
      contentType: 'text/csv; charset=UTF-8',
      headers: { 'content-disposition': 'attachment; filename="traslados_en_transito_20261217_110000.csv"' },
      body: '\uFEFFtraslado_id,referencia,estado\n709,TRANSITO-UI-709,en_transito\n',
    });
  });
  await page.route(/\/api\/inventario\/transferencias-en-transito(?:\?.*)?$/, async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    filtrosTransito.push({ query: url.searchParams, authorization: request.headers().authorization });
    api.solicitudes.push({ path: url.pathname, metodo: request.method(), query: url.searchParams.toString(), autorizacion: request.headers().authorization });
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ traslados: { data: [trasladoEnTransito], current_page: Number(url.searchParams.get('page') ?? 1), last_page: 1, per_page: 20, total: 1 } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await page.evaluate(() => { window.location.hash = '#/almacenes/traslados'; });
  await expect(page.getByRole('heading', { name: 'Traslados entre almacenes', exact: true })).toBeVisible();
  await page.getByLabel('Almacén de origen', { exact: true }).selectOption('1');
  await page.getByLabel('Almacén de destino', { exact: true }).selectOption('2');
  await page.getByLabel('Producto inventariable', { exact: true }).selectOption('7');
  await page.getByLabel(/Cantidad/).fill('2.000000');
  await page.getByLabel('Referencia', { exact: true }).fill('TRASLADO-UI-708');
  await page.getByRole('button', { name: 'Registrar traslado', exact: true }).click();

  await expect(page.getByText('TRASLADO-UI-708', { exact: true })).toBeVisible();
  await expect(page.getByText('ALM-A · Almacén A', { exact: true })).toBeVisible();
  await expect(page.getByText('ALM-B · Almacén B', { exact: true })).toBeVisible();
  await page.getByText('1 identidad(es)', { exact: true }).click();
  await expect(page.getByText('LOTE-A · 2.000000', { exact: true })).toBeVisible();
  expect(solicitudes.some(({ method, body }) => method === 'POST' && body?.almacen_origen_id === '1' && body?.almacen_destino_id === '2' && body?.producto_id === '7' && /^[0-9a-f-]{36}$/i.test(body?.clave_idempotencia ?? '') && !Object.hasOwn(body, 'empresa_id'))).toBe(true);
  expect(solicitudes.filter(({ path }) => path === '/api/inventario/transferencias').every(({ query }) => !query.includes('empresa_id'))).toBe(true);
  expect(solicitudes.every(({ authorization }) => authorization === 'Bearer pat-ui-e2e')).toBe(true);

  await page.getByRole('button', { name: 'En tránsito' }).click();
  const panelTransito = page.getByRole('region', { name: 'Historial de traslados en tránsito' });
  await expect(panelTransito.getByRole('row').filter({ hasText: 'TRANSITO-UI-709' })).toBeVisible();
  await panelTransito.getByLabel('Estado del traslado', { exact: true }).selectOption('en_transito');
  await panelTransito.locator('#filtro-traslado-almacen').selectOption('1');
  await panelTransito.locator('#filtro-traslado-producto').selectOption('7');
  await panelTransito.getByLabel('Buscar referencia, producto o almacén').fill('TRANSITO-UI-709');
  await panelTransito.getByRole('button', { name: 'Aplicar filtros' }).click();
  await expect.poll(() => filtrosTransito.at(-1)?.query.toString()).toContain('estado=en_transito');
  expect(filtrosTransito.at(-1).query.get('almacen_id')).toBe('1');
  expect(filtrosTransito.at(-1).query.get('producto_id')).toBe('7');
  expect(filtrosTransito.at(-1).query.get('buscar')).toBe('TRANSITO-UI-709');
  expect(filtrosTransito.every(({ authorization }) => authorization === 'Bearer pat-ui-e2e')).toBe(true);
  expect(filtrosTransito.every(({ query }) => !query.has('empresa_id'))).toBe(true);

  const descarga = page.waitForEvent('download');
  const respuestaExportacion = page.waitForResponse((response) => response.url().includes('/api/inventario/transferencias-en-transito/exportar?'));
  await panelTransito.getByRole('button', { name: 'Exportar CSV completo' }).click();
  expect((await respuestaExportacion).status()).toBe(200);
  expect(filtrosExportacion?.get('estado')).toBe('en_transito');
  expect(filtrosExportacion?.get('almacen_id')).toBe('1');
  expect(filtrosExportacion?.get('producto_id')).toBe('7');
  expect(filtrosExportacion?.get('buscar')).toBe('TRANSITO-UI-709');
  expect(filtrosExportacion?.has('empresa_id')).toBe(false);
  expect((await descarga).suggestedFilename()).toMatch(/^traslados_en_transito_\d{4}-\d{2}-\d{2}\.csv$/);
});

test('permite reintentar la carga de almacenes y productos para consultar el kardex', async ({ page }) => {
  await interceptarApi(page, ['inventario.ver']);
  const solicitudes = { almacenes: [], productos: [] };
  let intentoAlmacenes = 0;

  await page.route('**/api/almacenes**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    solicitudes.almacenes.push({ query: url.searchParams, autorizacion: solicitud.headers().authorization });
    intentoAlmacenes += 1;

    if (intentoAlmacenes === 1) {
      return route.fulfill({
        status: 503,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Almacenes temporalmente no disponibles.' }),
      });
    }

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ almacenes: { data: [{ id: 5, codigo: 'ALM-01', nombre: 'Almacén central', activo: true }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/productos**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    solicitudes.productos.push({ query: url.searchParams, autorizacion: solicitud.headers().authorization });

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ productos: { data: [{ id: 7, codigo: 'PROD-01', nombre: 'Producto demostrativo', controla_existencias: true, activo: true }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Kardex');
  const selectorAlmacen = page.locator('.selector-remoto').first();
  await expect(selectorAlmacen.getByRole('alert')).toContainText('No se pudieron cargar las opciones.');
  await expect(page.getByRole('combobox', { name: 'Almacén', exact: true })).toBeDisabled();
  await expect(page.getByRole('combobox', { name: 'Producto con control de existencias', exact: true })).toBeEnabled();

  await selectorAlmacen.getByRole('button', { name: 'Reintentar', exact: true }).click();
  await expect(page.getByRole('combobox', { name: 'Almacén', exact: true })).toBeEnabled();
  expect(solicitudes.almacenes).toHaveLength(2);
  expect(solicitudes.productos).toHaveLength(1);
  expect([...solicitudes.almacenes, ...solicitudes.productos].every(({ autorizacion }) => autorizacion === 'Bearer pat-ui-e2e')).toBe(true);
  expect([...solicitudes.almacenes, ...solicitudes.productos].every(({ query }) => !query.has('empresa_id'))).toBe(true);
  expect([...solicitudes.almacenes, ...solicitudes.productos].every(({ query }) => Number(query.get('por_pagina')) <= 25)).toBe(true);
  expect(solicitudes.productos.every(({ query }) => query.get('controla_existencias') === '1')).toBe(true);
});

test('los formularios de catalogos y almacenes caben en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, ['productos.ver', 'productos.crear', 'inventario.almacenes.ver', 'inventario.almacenes.gestionar']);
  await iniciarSesionYSeleccionarEmpresa(page);

  for (const pantalla of [
    { modulo: 'Categorías', titulo: 'Categorías de productos' },
    { modulo: 'Unidades de medida', titulo: 'Unidades de medida' },
    { modulo: 'Productos y servicios', titulo: 'Productos y servicios' },
    { modulo: 'Almacenes', titulo: 'Almacenes' },
  ]) {
    await navegarA(page, pantalla.modulo);
    await expect(page.getByRole('heading', { name: pantalla.titulo, exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

    await page.getByRole('button', { name: 'Nuevo registro' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    if (pantalla.modulo === 'Unidades de medida') {
      await expect(dialog.getByRole('textbox', { name: 'Código del Catálogo SUNAT' })).toHaveAttribute('maxlength', '3');
    }
    const bounds = await dialog.boundingBox();
    expect(bounds).toBeTruthy();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
    const actions = dialog.locator('.form-actions');
    await actions.scrollIntoViewIfNeeded();
    await expect(actions.getByRole('button').last()).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    await dialog.getByRole('button', { name: 'Cancelar' }).click();
  }
});

test('el producto busca unidades y categorias en un solo control y puede crear un maestro faltante con permiso', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 1080 });
  await interceptarApi(page, ['productos.ver', 'productos.crear']);
  const solicitudes = { unidad: [], categoria: [], producto: null };
  let rechazarPrimeraUnidad = true;
  await page.route('**/api/unidades-medida**', async (route) => {
    const request = route.request();
    if (request.method() === 'POST') {
      const body = request.postDataJSON();
      solicitudes.unidad.push(body);
      if (rechazarPrimeraUnidad) {
        rechazarPrimeraUnidad = false;
        return route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'Revisa la unidad.', errors: { codigo: ['Ese código ya existe.'] } }) });
      }
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ unidad_medida: { id: 301, ...body } }) });
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ unidades_medida: { data: [], current_page: 1, last_page: 1, total: 0 } }) });
  });
  await page.route('**/api/categorias-productos**', async (route) => {
    const request = route.request();
    if (request.method() === 'POST') {
      const body = request.postDataJSON();
      solicitudes.categoria.push(body);
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ categoria: { id: 302, ...body } }) });
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ categorias: { data: [], current_page: 1, last_page: 1, total: 0 } }) });
  });
  await page.route('**/api/productos', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    solicitudes.producto = route.request().postDataJSON();
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ producto: { id: 303, ...solicitudes.producto } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Productos y servicios');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.locator('.product-form-section')).toHaveCount(3);
  await expect(dialog.locator('.product-form-section').nth(0)).toContainText('Identificación');
  await expect(dialog.locator('.product-form-section').nth(1)).toContainText('Precios y características');
  await expect(dialog.locator('.product-form-section').nth(2)).toContainText('Inventario y estado');
  const unidad = dialog.getByRole('combobox', { name: 'Unidad', exact: true });
  await expect(dialog.locator('.selector-remoto-chosen')).toHaveCount(2);
  await expect(dialog.locator('.selector-remoto-chosen select')).toHaveCount(0);

  await unidad.fill('Unidad especial E2E');
  await dialog.getByRole('button', { name: 'Crear unidad personalizada' }).click();
  const unidadInline = dialog.locator('.inline-related-master');
  await unidadInline.getByLabel('Código interno').fill('UND-E2E');
  await unidadInline.getByLabel('Abreviatura visible').fill('UE');
  await unidadInline.getByRole('button', { name: 'Guardar y seleccionar' }).click();
  await expect(unidadInline.getByText('Ese código ya existe.')).toBeVisible();
  await expect(unidadInline.getByLabel('Descripción')).toHaveValue('Unidad especial E2E');
  await unidadInline.getByLabel('Código interno').fill('UND-E2E-2');
  await unidadInline.getByRole('button', { name: 'Guardar y seleccionar' }).click();
  await expect(unidad).toHaveValue('UND-E2E-2 — Unidad especial E2E');

  const categoria = dialog.getByRole('combobox', { name: 'Categoría', exact: true });
  await categoria.fill('Categoría especial E2E');
  await dialog.getByRole('button', { name: 'Crear categoría' }).click();
  const categoriaInline = dialog.locator('.inline-related-master');
  await categoriaInline.getByLabel('Código interno').fill('CAT-E2E');
  await categoriaInline.getByRole('button', { name: 'Guardar y seleccionar' }).click();
  await expect(categoria).toHaveValue('CAT-E2E — Categoría especial E2E');

  await dialog.getByRole('textbox', { name: /Código interno/ }).fill('PROD-E2E');
  await dialog.getByRole('textbox', { name: /^Nombre/ }).fill('Producto con maestros rápidos');
  await dialog.getByRole('combobox', { name: /^Tipo/ }).selectOption('producto');
  await dialog.getByRole('spinbutton', { name: /Precio de venta/ }).fill('12.50');
  await dialog.getByRole('button', { name: 'Guardar registro' }).click();
  await expect(dialog).toHaveCount(0);

  expect(solicitudes.unidad[0]).not.toHaveProperty('empresa_id');
  expect(solicitudes.unidad[1]).not.toHaveProperty('empresa_id');
  expect(solicitudes.categoria[0]).not.toHaveProperty('empresa_id');
  expect(solicitudes.producto).toMatchObject({ unidad_medida_id: '301', categoria_id: '302' });
  expect(solicitudes.producto).not.toHaveProperty('empresa_id');
});

test('el formulario comercial puede crear y seleccionar un cliente faltante si tiene el permiso de terceros', async ({ page }) => {
  await page.setViewportSize({ width: 1366, height: 768 });
  await interceptarApi(page, ['ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'terceros.ver', 'terceros.crear', 'productos.ver']);
  let cuerpoTercero = null;
  await page.route('**/api/terceros**', async (route) => {
    if (route.request().method() === 'POST') {
      cuerpoTercero = route.request().postDataJSON();
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ tercero: { id: 501, ...cuerpoTercero } }) });
    }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ terceros: { data: [], current_page: 1, last_page: 1, total: 0 } }) });
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cotizaciones');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialog = page.getByRole('dialog');
  const cliente = dialog.getByRole('combobox', { name: 'Cliente', exact: true });
  await cliente.fill('Cliente nuevo de la cotización');
  await dialog.getByRole('button', { name: 'Crear cliente' }).click();
  const inline = dialog.locator('.inline-related-master');
  await expect(inline.getByLabel('Razón social')).toHaveValue('Cliente nuevo de la cotización');
  await inline.getByRole('button', { name: 'Guardar y seleccionar' }).click();
  await expect(cliente).toHaveValue('Cliente nuevo de la cotización');
  expect(cuerpoTercero).toMatchObject({ razon_social: 'Cliente nuevo de la cotización', es_cliente: true, es_proveedor: false, activo: true });
  expect(cuerpoTercero).not.toHaveProperty('empresa_id');
});

test('los formularios de facturas de proveedor y cotizaciones son utilizables en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'compras.facturas.ver', 'compras.facturas.registrar', 'compras.ver',
    'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'terceros.ver', 'productos.ver',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('button', { name: /Nueva factura/ }).click();
  const formularioFactura = page.locator('.invoice-form-card');
  await expect(formularioFactura.getByRole('heading', { name: 'Registrar borrador' })).toBeVisible();
  let bounds = await formularioFactura.boundingBox();
  expect(bounds).toBeTruthy();
  expect(bounds.x).toBeGreaterThanOrEqual(0);
  expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
  await formularioFactura.locator('.form-actions').scrollIntoViewIfNeeded();
  await expect(formularioFactura.getByRole('button', { name: 'Guardar borrador' })).toBeInViewport();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
  await formularioFactura.getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, 'Cotizaciones');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialogCotizacion = page.getByRole('dialog');
  await expect(dialogCotizacion).toBeVisible();
  bounds = await dialogCotizacion.boundingBox();
  expect(bounds).toBeTruthy();
  expect(bounds.x).toBeGreaterThanOrEqual(0);
  expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
  await dialogCotizacion.locator('.form-actions').scrollIntoViewIfNeeded();
  await expect(dialogCotizacion.getByRole('button', { name: 'Guardar registro' })).toBeInViewport();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

test('la cotizacion separa cabecera y detalle, y usa selectores buscables compactos en escritorio', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 1080 });
  await interceptarApi(page, [
    'ventas.ver', 'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.descuentos.aplicar',
    'terceros.ver', 'productos.ver', 'test.remote.selectors',
  ]);
  await page.route('**/api/cotizaciones/previsualizar', async (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ previsualizacion: {
      moneda: 'PEN', subtotal: '20.0000000000', total_descuento: '0.0000000000', base_imponible: '20.0000000000', total_impuesto: '3.6000000000', total: '23.6000000000',
      detalles: [{ precio_unitario: '10.00', total: '23.60' }],
    } }),
  }));
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cotizaciones');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();

  const dialog = page.getByRole('dialog');
  await expect(dialog.locator('.document-header-fieldset > legend')).toHaveText('Cabecera del documento');
  await expect(dialog.locator('.line-items-fieldset > legend')).toHaveText('Productos y servicios cotizados');
  await expect(dialog.locator('.selector-remoto-chosen')).toHaveCount(3);
  await expect(dialog.locator('.selector-remoto-chosen select')).toHaveCount(0);
  await expect(dialog.getByRole('textbox', { name: 'Tipo de cambio SUNAT, venta, PEN por USD' })).toHaveCount(0);
  await expect(dialog.getByRole('textbox', { name: 'Cantidad de la línea 1' })).toHaveValue('');
  await expect(dialog.getByRole('textbox', { name: 'Descuento de línea 1 en porcentaje' })).toHaveValue('');
  await expect(dialog.getByRole('textbox', { name: 'Unidades bonificadas' })).toHaveValue('');

  const cliente = dialog.getByRole('combobox', { name: 'Cliente', exact: true });
  await cliente.fill('Cliente');
  await expect(dialog.getByRole('option', { name: /Cliente p/ }).first()).toBeVisible();
  await cliente.press('ArrowDown');
  await cliente.press('Enter');
  await expect(cliente).toHaveAttribute('aria-expanded', 'false');

  const producto = dialog.getByRole('combobox', { name: 'Producto de la línea 1', exact: true });
  await producto.fill('Servicio remoto');
  await expect(dialog.getByRole('option', { name: /SRV-266/ })).toBeVisible();
  await producto.press('ArrowDown');
  await producto.press('Enter');
  await dialog.getByLabel('Vigente hasta').fill('2026-12-31');
  await dialog.getByRole('textbox', { name: 'Cantidad de la línea 1' }).fill('2');
  await expect(dialog.getByText('Precio unitario · PEN')).toBeVisible();
  await expect(dialog.getByText('Base imponible', { exact: true })).toBeVisible();
  await expect(dialog.getByText('Impuestos configurados (IGV cuando corresponda)', { exact: true })).toBeVisible();
  await expect(dialog.getByText('10.00', { exact: true })).toBeVisible();
  await expect(dialog.locator('.quote-grand-total')).toContainText('PEN 23.60');

  for (const viewport of [{ width: 1366, height: 768 }, { width: 1920, height: 1080 }, { width: 2560, height: 1440 }]) {
    await page.setViewportSize(viewport);
    const medidas = await dialog.evaluate((modal) => ({
      alturaContenido: modal.scrollHeight,
      alturaVisible: modal.clientHeight,
    }));
    expect(medidas.alturaContenido - medidas.alturaVisible, `el desplazamiento residual se mantiene por debajo de 12px a ${viewport.width}x${viewport.height}`).toBeLessThanOrEqual(12);
  }
});

test('la gestión comercial muestra las notas de crédito y aclara qué documentos aún no son fiscales', async ({ page }) => {
  await interceptarApi(page, ['cuentas_por_cobrar.ver', 'ventas.documentos_financieros.ver']);
  await page.route('**/api/notas-credito-venta**', async (route) => {
    const url = new URL(route.request().url());
    const detalle = url.pathname.endsWith('/401');
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify(detalle ? { nota_credito: {
        id: 401, numero: 'NC-000401', fecha: '2026-12-27', naturaleza: 'comercial_no_fiscal', moneda: 'PEN',
        importe_total: '20.00', importe_aplicado: '15.00', saldo_favor_disponible: '5.00', devolucion_venta_id: 91,
        cliente: { razon_social: 'Cliente de prueba' }, devolucion: { numero: 'DEV-000091' }, usuario_registra: { name: 'Operador' },
        detalles: [{ id: 1, codigo_producto: 'SKU-1', nombre_producto: 'Producto devuelto', cantidad: '2.000000', importe_total: '20.00' }],
      } } : { notas_credito: { data: [{
        id: 401, numero: 'NC-000401', fecha: '2026-12-27', naturaleza: 'comercial_no_fiscal', moneda: 'PEN',
        importe_total: '20.00', importe_aplicado: '15.00', saldo_favor_disponible: '5.00', reversion: null,
        cliente: { razon_social: 'Cliente de prueba' },
      }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Notas de crédito comerciales');
  await expect(page.getByRole('heading', { name: 'Notas de crédito comerciales' })).toBeVisible();
  await page.getByRole('button', { name: /Ver nota de crédito/ }).click();
  await expect(page.getByRole('heading', { name: 'NC-000401' })).toBeVisible();
  await expect(page.getByRole('dialog')).toContainText('DEV-000091');
  await expect(page.getByRole('dialog')).toContainText('Saldo disponible');
  await page.locator('.quote-detail-modal').getByRole('button', { name: 'Cerrar', exact: true }).last().click();
  await navegarA(page, 'Documentos financieros (no fiscales)');
  await expect(page.getByRole('heading', { name: 'Documentos financieros (no fiscales)' })).toBeVisible();
  await expect(page.getByText(/Facturas y boletas electrónicas reales no están habilitadas/)).toBeVisible();
});

test('cotizacion en USD obtiene automaticamente la tasa venta oficial BCRPData SBS', async ({ page }) => {
  await interceptarApi(page, [
    'ventas.ver', 'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'terceros.ver', 'productos.ver',
  ]);
  const consultasTipoCambio = [];
  await page.route('**/api/listas-precios**', async (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ listas_precios: { data: [{ id: 44, nombre: 'Lista USD', moneda: 'USD', activo: true }], total: 1 } }),
  }));
  await page.route('**/api/ventas/tipo-cambio/sunat**', async (route) => {
    const url = new URL(route.request().url());
    const fecha = url.searchParams.get('fecha');
    consultasTipoCambio.push({ url: route.request().url(), authorization: route.request().headers().authorization });
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ tipo_cambio: {
        moneda_origen: 'USD', moneda_destino: 'PEN', fecha_solicitada: fecha, fecha_publicada: fecha === '2026-12-28' ? '2026-12-27' : '2026-12-26',
        compra: '3.4150', venta: '3.4250', fuente: 'BCRPData-SBS', estado: 'sin_publicacion', resolucion: 'ultima_publicacion_anterior_explicita',
      } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cotizaciones');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialog = page.getByRole('dialog');
  const lista = dialog.getByRole('combobox', { name: 'Lista de precios (opcional)', exact: true });
  await lista.fill('Lista USD');
  await expect(dialog.getByRole('option', { name: 'Lista USD' })).toBeVisible();
  await lista.press('ArrowDown');
  await lista.press('Enter');

  await dialog.getByLabel('Fecha').fill('2026-12-27');
  await expect(dialog.getByRole('combobox', { name: 'Moneda' })).toHaveValue('USD');
  const tasaAplicada = dialog.getByRole('textbox', { name: 'Tipo de cambio oficial de venta, PEN por USD' });
  await expect(tasaAplicada).toHaveValue('3.4250');
  await expect(dialog.getByRole('status')).toContainText('BCRPData');
  await expect(dialog.getByRole('status')).toContainText('última publicación anterior a 2026-12-27');
  await expect(dialog.getByRole('status')).toContainText('2026-12-26');
  await expect(tasaAplicada).toHaveAttribute('readonly', '');
  expect(consultasTipoCambio.length).toBeGreaterThan(0);
  const consulta = new URL(consultasTipoCambio.at(-1).url);
  expect(consulta.searchParams.get('fecha')).toBe('2026-12-27');
  expect(consulta.searchParams.get('moneda')).toBe('USD');
  expect(consulta.searchParams.has('empresa_id')).toBe(false);
  expect(consultasTipoCambio.at(-1).authorization).toBe('Bearer pat-ui-e2e');

  await dialog.getByLabel('Fecha').fill('2026-12-28');
  await expect(tasaAplicada).toHaveValue('3.4250');
  await expect(dialog.getByRole('status')).toContainText('última publicación anterior a 2026-12-28');
  await expect(dialog.getByRole('status')).toContainText('2026-12-27');
  await expect.poll(() => consultasTipoCambio.length).toBeGreaterThan(1);
  expect(new URL(consultasTipoCambio.at(-1).url).searchParams.get('fecha')).toBe('2026-12-28');
});

test('la gestion de tipos de cambio consulta el historial y actualiza solo desde la fuente oficial', async ({ page }) => {
  await interceptarApi(page, ['configuracion.ver', 'configuracion.gestionar']);
  const solicitudes = [];
  await page.route('**/api/tipos-cambio**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    solicitudes.push({ method: request.method(), url: request.url(), body: request.postDataJSON() });
    if (request.method() === 'POST') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Historial sincronizado.', actualizacion: { fuente: 'BCRPData-SBS', filas_publicadas: 20 } }),
      });
    }

    const fecha = url.searchParams.get('fecha');
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        consulta: fecha === '2026-12-28'
          ? { fecha_solicitada: fecha, moneda_origen: 'USD', moneda_destino: 'PEN', estado: 'sin_publicacion', tasa_compra: null, tasa_venta: null, fecha_publicada: null, fuente: 'BCRPData-SBS', publicacion_anterior: { fecha: '2026-12-26', tasa_compra: '3.4150000000', tasa_venta: '3.4250000000', fuente: 'BCRPData-SBS' } }
          : { fecha_solicitada: fecha, moneda_origen: 'USD', moneda_destino: 'PEN', estado: 'publicada', tasa_compra: '3.4150000000', tasa_venta: '3.4250000000', fecha_publicada: fecha, fuente: 'BCRPData-SBS' },
        historial: { data: [{ fecha: '2026-12-26', moneda_origen: 'USD', tasa_compra: '3.4150000000', tasa_venta: '3.4250000000', fuente: 'BCRPData-SBS', fecha_actualizacion: '2026-12-28T12:00:00-05:00', serie_compra: 'PD04639PD', serie_venta: 'PD04640PD' }] },
      }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Tipos de cambio');
  await expect(page.getByRole('heading', { name: 'Tipos de cambio' })).toBeVisible();
  const fecha = page.getByLabel('Fecha de consulta');
  await fecha.fill('2026-12-28');
  await page.getByRole('button', { name: 'Consultar fecha' }).click();
  await expect(page.getByText('SIN PUBLICACIÓN EN LA FECHA')).toBeVisible();
  await expect(page.getByText('2026-12-26', { exact: true }).first()).toBeVisible();
  await expect(page.getByText('Referencia anterior · publicada 2026-12-26')).toBeVisible();
  await expect(page.getByText('Venta: 3.4250000000')).toBeVisible();
  await expect(page.getByRole('table', { name: 'Historial oficial de tipos de cambio' })).toContainText('3.4250000000');

  await page.getByLabel('Actualizar periodo desde fuente oficial').fill('2026-12');
  await page.getByRole('button', { name: 'Actualizar publicación' }).click();
  await expect(page.locator('.notice.success')).toContainText('Historial sincronizado');
  const actualizacion = solicitudes.find((solicitud) => solicitud.method === 'POST');
  expect(actualizacion?.body).toEqual({ anio: 2026, mes: 12 });
  expect(actualizacion?.body).not.toHaveProperty('tasa_compra');
  expect(actualizacion?.body).not.toHaveProperty('tasa_venta');
  expect(actualizacion?.body).not.toHaveProperty('empresa_id');
});

test('cotizacion no permite una tasa manual cuando SUNAT no esta disponible', async ({ page }) => {
  const consultasFallidas = [];
  await interceptarApi(page, [
    'ventas.ver', 'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'terceros.ver', 'productos.ver',
  ]);
  await page.route('**/api/listas-precios**', async (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ listas_precios: { data: [{ id: 45, nombre: 'Lista USD manual', moneda: 'USD', activo: true }], total: 1 } }),
  }));
  await page.route('**/api/ventas/tipo-cambio/sunat**', async (route) => {
    consultasFallidas.push(route.request().url());
    return route.fulfill({
      status: 503,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'No se pudo consultar el tipo de cambio publicado por SUNAT.' }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cotizaciones');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const dialog = page.getByRole('dialog');
  const lista = dialog.getByRole('combobox', { name: 'Lista de precios (opcional)', exact: true });
  await lista.fill('Lista USD manual');
  await expect(dialog.getByRole('option', { name: 'Lista USD manual' })).toBeVisible();
  await lista.press('ArrowDown');
  await lista.press('Enter');

  const tasaAplicada = dialog.getByRole('textbox', { name: 'Tipo de cambio oficial de venta, PEN por USD' });
  await expect(dialog.getByRole('status')).toContainText('No se pudo consultar');
  const intentosAntesDeReintentar = consultasFallidas.length;
  await dialog.getByRole('button', { name: 'Reintentar consulta' }).click();
  await expect.poll(() => consultasFallidas.length).toBeGreaterThan(intentosAntesDeReintentar);
  await expect(dialog.getByRole('status')).toContainText('No se pudo consultar');
  await expect(tasaAplicada).toHaveAttribute('readonly', '');
  await expect(tasaAplicada).toBeDisabled();
});

test('la nota interna queda vinculada al detalle del pedido', async ({ page }) => {
  await interceptarApi(page, ['ventas.ver'], { notaVentaRelacionadaE2E: true });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Pedidos y notas de venta');
  await page.getByRole('combobox', { name: 'Filtrar ventas por estado' }).selectOption('despachado');
  await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000321' }).click();
  const pedidoDialog = page.getByRole('dialog');
  await expect(pedidoDialog.getByRole('heading', { name: /Nota de venta interna NV-000055/ })).toBeVisible();
  await expect(pedidoDialog.getByRole('heading', { name: 'Seguimiento de facturación' })).toBeVisible();
  await expect(pedidoDialog.getByText('DFV-000056')).toBeVisible();
  await pedidoDialog.getByRole('button', { name: 'Ver nota interna' }).click();
  await expect(page.getByRole('heading', { name: 'NV-000055' })).toBeVisible();
  await expect(page.getByRole('dialog')).toContainText('PV-000055');
});

test('las listas comerciales y financieras mantienen sus tablas en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'compras.ver', 'ventas.ver', 'ventas.documentos_financieros.ver', 'ventas.cotizaciones.ver',
    'compras.facturas.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'test.facturas.pagination',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  const pantallas = [
    { modulo: 'Compras', titulo: 'Órdenes de compra', filtro: ['Filtrar compras por estado', 'recepcion_parcial'], fila: 'OC-00502' },
    { modulo: 'Ventas', titulo: 'Pedidos de venta', filtro: ['Filtrar ventas por estado', 'despacho_parcial'], fila: 'PV-000322' },
    { modulo: 'Facturas de proveedor', titulo: 'Facturas de proveedor', tabla: 'Facturas de proveedor registradas' },
    { modulo: 'Documentos de venta', titulo: 'Documentos financieros (no fiscales)', fila: 'DFV-000321' },
    { modulo: 'Cuentas por cobrar', titulo: 'Cuentas por cobrar', fila: 'VFV-0001' },
    { modulo: 'Cuentas por pagar', titulo: 'Cuentas por pagar', fila: 'F001-0092' },
    { modulo: 'Notas de venta', titulo: 'Notas de venta internas', fila: 'NV-000055' },
  ];

  for (const pantalla of pantallas) {
    await navegarA(page, pantalla.modulo);
    await expect(page.getByRole('heading', { name: pantalla.titulo, exact: true })).toBeVisible();
    if (pantalla.filtro) {
      await page.getByRole('combobox', { name: pantalla.filtro[0] }).selectOption(pantalla.filtro[1]);
      await expect(page.getByRole('cell').filter({ hasText: pantalla.fila }).first()).toBeVisible();
    }
    if (pantalla.tabla) await expect(page.getByRole('table', { name: pantalla.tabla })).toBeVisible();
    if (pantalla.fila && !pantalla.filtro) await expect(page.getByRole('cell').filter({ hasText: pantalla.fila }).first()).toBeVisible();

    const dimensions = await page.evaluate(() => ({
      documentWidth: document.documentElement.scrollWidth,
      contentRight: Math.max(...Array.from(document.querySelectorAll('.content-page')).map((element) => element.getBoundingClientRect().right)),
      tables: Array.from(document.querySelectorAll('.content-page .table-scroll')).map((element) => ({
        right: element.getBoundingClientRect().right,
        width: element.clientWidth,
        contentWidth: element.scrollWidth,
        overflowX: getComputedStyle(element).overflowX,
      })),
    }));
    expect(dimensions.documentWidth).toBeLessThanOrEqual(375);
    expect(dimensions.contentRight).toBeLessThanOrEqual(375);
    expect(dimensions.tables.every((table) => table.right <= 375
      && (table.contentWidth <= table.width || ['auto', 'scroll'].includes(table.overflowX)))).toBe(true);
  }
});

test('pagos e ingresos/egresos manuales son utilizables en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'test.mobile.pago', 'caja.ver', 'bancos.ver',
    'caja.registrar_ingresos', 'caja.registrar_egresos', 'bancos.registrar_movimientos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Pagos');
  await expect(page.getByRole('heading', { name: 'Pagos', exact: true })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'Proveedor móvil' })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

  await navegarA(page, 'Movimientos de tesorería');
  await expect(page.getByRole('heading', { name: 'Movimientos de tesorería', exact: true })).toBeVisible();
  for (const tipo of ['ingreso', 'egreso']) {
    const trigger = tipo === 'ingreso' ? 'Registrar ingreso' : 'Registrar egreso';
    await page.getByRole('button', { name: trigger, exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    const bounds = await dialog.boundingBox();
    expect(bounds).toBeTruthy();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
    const actions = dialog.locator('.form-actions');
    await actions.scrollIntoViewIfNeeded();
    await expect(actions.getByRole('button').last()).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    await dialog.getByRole('button', { name: 'Cancelar' }).click();
  }
});

test('los movimientos manuales buscan cajas, sesiones y cuentas bancarias bajo demanda', async ({ page }) => {
  const api = await interceptarApi(page, [
    'caja.ver', 'caja.registrar_ingresos', 'bancos.ver', 'bancos.registrar_movimientos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  await page.getByRole('button', { name: 'Registrar ingreso', exact: true }).click();
  const dialog = page.getByRole('dialog');

  await dialog.getByRole('searchbox', { name: 'Buscar caja activa', exact: true }).fill('CAJ-PEN');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/cajas' && parametros.get('buscar') === 'CAJ-PEN'
      && parametros.get('activo') === '1' && parametros.get('por_pagina') === '25'
      && !parametros.has('empresa_id');
  })).toBe(true);
  await dialog.getByRole('combobox', { name: 'Caja activa', exact: true }).selectOption('5');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/sesiones-caja' && parametros.get('estado') === 'abierta'
      && parametros.get('caja_id') === '5' && parametros.get('por_pagina') === '25'
      && !parametros.has('empresa_id');
  })).toBe(true);
  await dialog.getByRole('combobox', { name: 'Sesión abierta', exact: true }).selectOption('31');

  await dialog.getByRole('combobox', { name: 'Origen *', exact: true }).selectOption('banco');
  await dialog.getByRole('searchbox', { name: 'Buscar cuenta bancaria activa', exact: true }).fill('Cuenta BCP');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/cuentas-bancarias' && parametros.get('buscar') === 'Cuenta BCP'
      && parametros.get('activo') === '1' && parametros.get('por_pagina') === '25'
      && !parametros.has('empresa_id');
  })).toBe(true);
  await dialog.getByRole('combobox', { name: 'Cuenta bancaria activa', exact: true }).selectOption('9');
  await expect(dialog.getByLabel('Tipo de cambio (PEN a PEN)')).toHaveValue('1');
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
});

test('el detalle del pago informa el tipo de cambio y la diferencia de la reversión', async ({ page }) => {
  await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos',
    'bancos.ver', 'bancos.registrar_movimientos', 'test.fx.pago.reversion',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Pagos');

  const row = page.getByRole('row').filter({ hasText: 'Proveedor FX' });
  await expect(row.getByText('Revertido')).toBeVisible();
  await row.getByRole('button', { name: /Ver detalle de pago #883/ }).click();

  const detail = page.getByRole('dialog', { name: 'Detalle de pago #883' });
  await expect(detail).toBeVisible();
  await expect(detail).toContainText('Diferencia cambiaria PEN -0.50');
  await expect(detail).toContainText('Tipo de cambio (USD a PEN): 3.9500000000');
  await expect(detail.getByRole('table', { name: 'Movimientos de tesorería vinculados a la operación' }))
    .toContainText('USD 10.00');
});

test('permite reintentar la carga de sesiones antes de revertir un movimiento de caja', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver', 'caja.registrar_egresos']);
  let intentosSesiones = 0;
  let reversiones = 0;
  await page.route('**/api/movimientos-tesoreria**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname !== '/api/movimientos-tesoreria' || request.method() !== 'GET') return route.fallback();
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ movimientos_tesoreria: { data: [{
        id: 901, fecha: '2026-12-12', tipo: 'ingreso_manual', sentido: 'ingreso', moneda: 'PEN', importe: '10.00',
        tipo_cambio: '1.0000000000', importe_moneda_base: '10.00', caja: { nombre: 'Caja PEN' }, caja_id: 5,
        sesion_caja_id: 34, movimiento_manual: { id: 901, tipo: 'ingreso', caja_id: 5, cuenta_bancaria_id: null, moneda: 'PEN', importe: '10.00', reversion: null },
      }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/sesiones-caja**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname !== '/api/sesiones-caja' || request.method() !== 'GET' || url.searchParams.get('caja_id') !== '5') return route.fallback();
    intentosSesiones += 1;
    if (intentosSesiones <= 1) {
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Sesiones temporalmente no disponibles.' }) });
    }
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ sesiones_caja: { data: [{ id: 44, caja_id: 5, abierta_at: '2026-12-12T09:00:00Z' }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/tesoreria/movimientos/901/revertir', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    reversiones += 1;
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ reversion: { id: 902 } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  const row = page.getByRole('row').filter({ hasText: '10.00' });
  await expect(row).toBeVisible();
  await row.getByRole('button', { name: 'Revertir movimiento manual #901' }).click();

  const dialog = page.getByRole('dialog', { name: 'Revertir movimiento manual #901' });
  const selectorSesion = dialog.locator('.selector-remoto');
  const sesion = dialog.getByRole('combobox', { name: 'Sesión abierta para la misma caja', exact: true });
  await expect(selectorSesion.getByRole('alert')).toContainText('No se pudieron cargar las opciones.');
  const confirm = dialog.getByRole('button', { name: 'Confirmar reversión' });
  await expect(confirm).toBeDisabled();
  expect(reversiones).toBe(0);

  await selectorSesion.getByRole('button', { name: 'Reintentar' }).click();
  await expect(sesion.getByRole('option', { name: /Sesión #44/ })).toBeAttached();
  await sesion.selectOption('44');
  await dialog.getByLabel('Motivo de reversión').fill('Corrección de movimiento manual');
  await expect(confirm).toBeEnabled();
  expect(intentosSesiones).toBe(2);
  expect(api.solicitudes.filter(({ path }) => path === '/api/sesiones-caja').every(({ query }) => {
    const parametros = new URLSearchParams(query);
    return parametros.get('caja_id') === '5' && parametros.get('por_pagina') === '25' && !parametros.has('empresa_id');
  })).toBe(true);
  expect(reversiones).toBe(0);
});

test('la reversión de transferencia busca sesiones por cada caja y permite reintentar el selector fallido', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver', 'caja.registrar_ingresos', 'caja.registrar_egresos']);
  let consultarSesionesDelDialogo = false;
  const intentosSesionesPorCaja = new Map();
  const reversiones = [];
  await page.route('**/api/movimientos-tesoreria**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname !== '/api/movimientos-tesoreria' || request.method() !== 'GET') return route.fallback();
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ movimientos_tesoreria: { data: [{
        id: 902, fecha: '2026-12-12', tipo: 'transferencia_salida', sentido: 'egreso', moneda: 'PEN', importe: '10.00',
        tipo_cambio: '1.0000000000', importe_moneda_base: '10.00', descripcion: 'Transferencia E2E',
        transferencia: { id: 902, caja_origen_id: 5, caja_destino_id: 6, cuenta_bancaria_origen_id: null, cuenta_bancaria_destino_id: null, moneda: 'PEN', importe: '10.00', moneda_destino: 'PEN', importe_destino: '10.00', diferencia_cambio: '0.00', reversion: null },
      }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/sesiones-caja**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (!consultarSesionesDelDialogo || url.pathname !== '/api/sesiones-caja' || request.method() !== 'GET') return route.fallback();
    const cajaId = url.searchParams.get('caja_id');
    const intento = (intentosSesionesPorCaja.get(cajaId) ?? 0) + 1;
    intentosSesionesPorCaja.set(cajaId, intento);
    if (cajaId === '6' && intento === 1) {
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Sesiones temporalmente no disponibles.' }) });
    }
    const sesion = cajaId === '6'
      ? { id: 55, caja_id: 6, abierta_at: '2026-12-12T09:00:00Z' }
      : { id: 56, caja_id: 5, abierta_at: '2026-12-12T09:10:00Z' };
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ sesiones_caja: { data: [sesion], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/tesoreria/transferencias/902/revertir', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    reversiones.push(route.request().postDataJSON());
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ reversion: { id: 903 } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  const row = page.getByRole('row').filter({ hasText: 'Transferencia E2E' });
  await expect(row).toBeVisible();
  consultarSesionesDelDialogo = true;
  await row.getByRole('button', { name: 'Revertir transferencia #902' }).click();

  const dialog = page.getByRole('dialog', { name: 'Revertir transferencia #902' });
  const sesionDestinoOriginal = dialog.getByRole('combobox', { name: 'Sesión nueva en la caja de destino original', exact: true });
  const sesionOrigenOriginal = dialog.getByRole('combobox', { name: 'Sesión nueva en la caja de origen original', exact: true });
  const selectorDestino = dialog.locator('.selector-remoto').first();
  await expect(selectorDestino.getByRole('alert')).toContainText('No se pudieron cargar las opciones.');
  const confirm = dialog.getByRole('button', { name: 'Confirmar reversión' });
  await expect(confirm).toBeDisabled();
  expect(reversiones).toHaveLength(0);

  await selectorDestino.getByRole('button', { name: 'Reintentar' }).click();
  await expect(sesionDestinoOriginal.getByRole('option', { name: /Sesión #55/ })).toBeAttached();
  await expect(sesionOrigenOriginal.getByRole('option', { name: /Sesión #56/ })).toBeAttached();
  await sesionDestinoOriginal.selectOption('55');
  await sesionOrigenOriginal.selectOption('56');
  await dialog.getByLabel('Motivo de reversión').fill('Corrección de transferencia');
  await expect(confirm).toBeEnabled();
  await confirm.click();
  await expect(dialog).toBeHidden();
  expect(intentosSesionesPorCaja.get('6')).toBe(2);
  expect(intentosSesionesPorCaja.get('5')).toBe(1);
  expect(api.solicitudes.filter(({ path }) => path === '/api/sesiones-caja').every(({ query }) => {
    const parametros = new URLSearchParams(query);
    return ['5', '6'].includes(parametros.get('caja_id'))
      && parametros.get('por_pagina') === '25' && !parametros.has('empresa_id');
  })).toBe(true);
  expect(reversiones).toHaveLength(1);
  expect(reversiones[0]).toMatchObject({ sesion_caja_origen_id: 55, sesion_caja_destino_id: 56 });
});

test('roles y configuracion se pueden consultar y editar en movil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, [
    'roles.ver', 'roles.editar', 'roles.permisos.gestionar',
    'configuracion.ver', 'configuracion.gestionar',
  ], { datosRolesResponsive: true });
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Roles y permisos');
  const roleRow = page.getByRole('row').filter({ hasText: 'Gerente E2E' });
  await expect(roleRow).toBeVisible();
  await roleRow.getByRole('button', { name: 'Ver permisos' }).click();
  const roleDialog = page.getByRole('dialog', { name: 'Gerente E2E' });
  await expect(roleDialog).toBeVisible();
  await expect(roleDialog.getByText('productos.ver')).toBeVisible();
  await expect(roleDialog.getByText('plataforma.empresas.gestionar')).toHaveCount(0);
  const roleBounds = await roleDialog.boundingBox();
  expect(roleBounds).toBeTruthy();
  expect(roleBounds.x).toBeGreaterThanOrEqual(0);
  expect(roleBounds.x + roleBounds.width).toBeLessThanOrEqual(375);
  const permissions = roleDialog.locator('.permission-list');
  await permissions.evaluate((element) => { element.scrollTop = element.scrollHeight; });
  const savePermissions = roleDialog.getByRole('button', { name: 'Guardar permisos' });
  await savePermissions.scrollIntoViewIfNeeded();
  await expect(savePermissions).toBeInViewport();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
  await roleDialog.getByRole('button', { name: 'Cerrar' }).click();

  await navegarA(page, 'Configuración');
  await expect(page.getByText('zona_horaria')).toBeVisible();
  await page.getByRole('button', { name: 'Nuevo parámetro' }).click();
  const form = page.locator('form.config-settings-form');
  const formBounds = await form.boundingBox();
  expect(formBounds).toBeTruthy();
  expect(formBounds.x).toBeGreaterThanOrEqual(0);
  expect(formBounds.x + formBounds.width).toBeLessThanOrEqual(375);
  const formActions = form.locator('.form-actions');
  await formActions.scrollIntoViewIfNeeded();
  await expect(formActions.getByRole('button', { name: 'Guardar parámetro' })).toBeInViewport();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
  await form.getByRole('button', { name: 'Cancelar' }).click();
});

test('indica cuando el origen de un cobro está restringido sin revelar su tipo', async ({ page }) => {
  await interceptarApi(page, ['cuentas_por_cobrar.ver', 'test.redacted.cobro']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cobros');

  const filtroOrigen = page.getByLabel('Origen');
  await expect(filtroOrigen.locator('option').filter({ hasText: 'Caja' })).toHaveCount(0);
  await expect(filtroOrigen.locator('option').filter({ hasText: 'Banco' })).toHaveCount(0);
  const fila = page.getByRole('row').filter({ hasText: 'Cliente con origen restringido' });
  await expect(fila).toBeVisible();
  await expect(fila).toContainText('Restringido o no disponible');
  await expect(fila).not.toContainText('Caja');
  await expect(fila).not.toContainText('Banco');
});

test('cambia la empresa con teclado y reemplaza los permisos del dashboard', async ({ page }) => {
  const api = await interceptarApi(page, ['productos.ver'], {
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: {
      [empresa.id]: ['productos.ver'],
      [segundaEmpresa.id]: ['terceros.ver'],
    },
  });
  await iniciarSesionYSeleccionarEmpresa(page);

  const productosEmpresaA = await mostrarEnlaceNavegacion(page, /Productos y servicios/);
  await expect(productosEmpresaA).toBeVisible();
  const selectorEmpresa = page.getByLabel('Empresa activa');
  await selectorEmpresa.focus();
  await selectorEmpresa.press('ArrowDown');

  await expect(selectorEmpresa).toHaveValue(String(segundaEmpresa.id));
  await expect(await mostrarEnlaceNavegacion(page, /Clientes y proveedores/)).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);
  expect(api.selecciones).toEqual([{ empresa_id: empresa.id }, { empresa_id: segundaEmpresa.id }]);
});

test('oculta módulos y consultas hasta cargar los permisos y permite reintentar', async ({ page }) => {
  const api = await interceptarApi(page, ['productos.ver'], { fallarPermisosUnaVez: true });
  await iniciarSesionYSeleccionarEmpresa(page);

  const alert = page.getByRole('alert').filter({ hasText: 'No se pudieron cargar los permisos' });
  await expect(alert).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);
  await expect(page.locator('.stat-card')).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path.startsWith('/api/productos'))).toBe(false);

  await alert.getByRole('button', { name: 'Reintentar' }).click();
  await expect(alert).toHaveCount(0);
  await expect(await mostrarEnlaceNavegacion(page, /Productos y servicios/)).toBeVisible();
  await expect(page.locator('.stat-card').filter({ hasText: 'Productos' })).toBeVisible();
  expect(api.solicitudes.filter(({ path }) => path === '/api/permisos/efectivos')).toHaveLength(2);
});

test('anuncia errores de tesorería y antigüedad en el dashboard', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver', 'reportes.ver', 'cuentas_por_cobrar.ver']);
  const recuperado = { tesoreria: false, antiguedad: false, vencimientos: false };
  const intentos = { tesoreria: 0, antiguedad: 0, vencimientos: 0 };
  await page.route('**/api/tesoreria/saldos', async (route) => {
    intentos.tesoreria += 1;
    if (!recuperado.tesoreria) return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Servicio de tesorería no disponible.' }) });
    return route.fallback();
  });
  await page.route('**/api/reportes/antiguedad-saldos**', async (route) => {
    intentos.antiguedad += 1;
    if (!recuperado.antiguedad) return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Servicio de saldos no disponible.' }) });
    return route.fallback();
  });
  await page.route('**/api/reportes/vencimientos**', async (route) => {
    intentos.vencimientos += 1;
    if (!recuperado.vencimientos) return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Servicio de vencimientos no disponible.' }) });
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  const avisos = page.getByRole('alert');
  const errorTesoreria = avisos.filter({ hasText: 'No se pudieron consultar los saldos' });
  const errorAntiguedad = avisos.filter({ hasText: 'CxC: Servicio de saldos no disponible.' });
  const errorVencimientos = page.locator('.upcoming-due-summary .aging-inline-error').filter({ hasText: 'CxC: Servicio de vencimientos no disponible.' });
  await expect(errorTesoreria).toBeVisible();
  await expect(errorAntiguedad).toBeVisible();
  await expect(errorVencimientos).toBeVisible();

  recuperado.tesoreria = true;
  await errorTesoreria.getByRole('button', { name: 'Reintentar saldos de tesorería' }).click();
  await expect(errorTesoreria).toHaveCount(0);
  await expect(page.locator('.treasury-balance-card').filter({ has: page.getByRole('heading', { name: 'Saldos por origen' }) })).toContainText('No hay sesiones de caja abiertas.');

  recuperado.antiguedad = true;
  await errorAntiguedad.getByRole('button', { name: 'Reintentar antigüedad por cobrar' }).click();
  await expect(errorAntiguedad).toHaveCount(0);
  await expect(page.locator('.financial-aging-summary')).toContainText('No vencido');

  recuperado.vencimientos = true;
  await errorVencimientos.getByRole('button', { name: 'Reintentar vencimientos por cobrar' }).click();
  await expect(errorVencimientos).toHaveCount(0);
  await expect(page.locator('.upcoming-due-summary')).toContainText('Por cobrar');
  expect(intentos.tesoreria).toBeGreaterThan(1);
  expect(intentos.antiguedad).toBeGreaterThan(1);
  expect(intentos.vencimientos).toBeGreaterThan(1);
  expect(api.solicitudes.some(({ path }) => path === '/api/tesoreria/saldos')).toBe(true);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/antiguedad-saldos')).toBe(true);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/vencimientos')).toBe(true);
});

test('la navegación por teclado permite saltar al contenido y anuncia la página actual', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  await page.evaluate(() => document.activeElement?.blur());
  await page.keyboard.press('Tab');
  const skipLink = page.getByRole('link', { name: 'Saltar al contenido principal' });
  await expect(skipLink).toBeFocused();
  const focoVisible = await skipLink.evaluate((element) => ({
    estilo: getComputedStyle(element).outlineStyle,
    ancho: getComputedStyle(element).outlineWidth,
  }));
  expect(focoVisible).toEqual({ estilo: 'solid', ancho: '3px' });

  await page.keyboard.press('Tab');
  const botonColapsar = page.getByRole('button', { name: 'Contraer menú lateral' });
  await expect(botonColapsar).toBeFocused();
  const focoVisibleColapso = await botonColapsar.evaluate((element) => ({
    estilo: getComputedStyle(element).outlineStyle,
    ancho: getComputedStyle(element).outlineWidth,
  }));
  expect(focoVisibleColapso).toEqual({ estilo: 'solid', ancho: '3px' });

  await page.keyboard.press('Tab');
  const botonInicio = enlaceNavegacion(page, /Inicio/);
  await expect(botonInicio).toBeFocused();
  const estiloFocoNavegacion = await botonInicio.evaluate((element) => ({
    estilo: getComputedStyle(element).outlineStyle,
    ancho: getComputedStyle(element).outlineWidth,
  }));
  expect(estiloFocoNavegacion).toEqual({ estilo: 'solid', ancho: '3px' });
  await page.keyboard.press('Shift+Tab');
  await expect(botonColapsar).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(skipLink).toBeFocused();

  await page.emulateMedia({ reducedMotion: 'reduce' });
  const transicionReducida = await page.locator('#erp-sidebar .erp-nav-link').first().evaluate((element) => getComputedStyle(element).transitionDuration);
  expect(Number.parseFloat(transicionReducida)).toBeLessThanOrEqual(0.0001);

  await page.keyboard.press('Enter');
  await expect(page.getByRole('main')).toBeFocused();
  await expect(enlaceNavegacion(page, /Inicio/)).toHaveAttribute('aria-current', 'page');
  const anuncioPagina = page.locator('span.sr-only[aria-live="polite"]');
  await expect(anuncioPagina).toHaveText('Inicio cargado');
  const botonTerceros = await mostrarEnlaceNavegacion(page, /Clientes y proveedores/);
  await navegarA(page, /Clientes y proveedores/);
  await expect(anuncioPagina).toHaveText('Clientes y proveedores cargado');
  await expect(botonTerceros).toHaveAttribute('aria-current', 'page');
});

test('los diálogos contienen el foco y Escape lo devuelve al botón de apertura', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver', 'terceros.crear']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Clientes y proveedores/);

  const abrirDialogo = page.getByRole('button', { name: /Nuevo registro/ });
  await abrirDialogo.click();
  const dialogo = page.getByRole('dialog');
  await expect(dialogo).toBeVisible();
  await expect(dialogo.getByRole('button', { name: 'Cerrar' })).toBeFocused();
  await expect(page.locator('.app-shell > .sidebar')).toHaveAttribute('inert', '');

  await page.keyboard.press('Shift+Tab');
  expect(await dialogo.evaluate((element) => element.contains(document.activeElement))).toBe(true);
  await page.keyboard.press('Escape');

  await expect(dialogo).toHaveCount(0);
  await expect(page.locator('.app-shell > .sidebar')).not.toHaveAttribute('inert');
  await expect(abrirDialogo).toBeFocused();
});

test('restaura el foco en cascada al cerrar diálogos anidados', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver', 'terceros.crear']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Clientes y proveedores/);

  const abrirDialogo = page.getByRole('button', { name: /Nuevo registro/ });
  await abrirDialogo.click();
  const dialogoPrincipal = page.getByRole('dialog').first();
  const disparadorAnidado = dialogoPrincipal.getByRole('button', { name: 'Cerrar' });
  await disparadorAnidado.focus();

  await page.evaluate(() => {
    const dialogo = document.createElement('section');
    dialogo.id = 'dialogo-anidado-prueba';
    dialogo.setAttribute('role', 'dialog');
    dialogo.setAttribute('aria-modal', 'true');
    dialogo.setAttribute('aria-labelledby', 'dialogo-anidado-titulo');
    dialogo.innerHTML = '<h2 id="dialogo-anidado-titulo">Confirmación anidada</h2><button type="button" aria-label="Cerrar diálogo anidado">Cerrar</button>';
    document.body.append(dialogo);
  });

  const dialogoAnidado = page.getByRole('dialog').nth(1);
  await expect(dialogoAnidado.getByRole('button', { name: 'Cerrar diálogo anidado' })).toBeFocused();
  await page.evaluate(() => document.getElementById('dialogo-anidado-prueba')?.remove());

  await expect(page.getByRole('dialog')).toHaveCount(1);
  await expect(disparadorAnidado).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(abrirDialogo).toBeFocused();
});

test('asocia errores 422 de formularios genéricos al campo y los limpia al corregirlo', async ({ page }) => {
  const api = await interceptarApi(page, ['terceros.ver', 'terceros.crear', 'test.tercero.validation']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Clientes y proveedores/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByRole('textbox', { name: 'Razón social *', exact: true }).fill('Cliente duplicado');
  const documento = dialog.getByLabel('Número de documento');
  await documento.fill('20123456789');
  await dialog.getByRole('button', { name: 'Guardar registro' }).click();

  await expect(documento).toHaveAttribute('aria-invalid', 'true');
  const errorId = await documento.getAttribute('aria-describedby');
  expect(errorId).toBeTruthy();
  await expect(dialog.locator(`#${errorId}`)).toHaveText('El número de documento ya está registrado.');
  await expect(dialog.getByRole('alert')).toContainText('El número de documento ya está registrado.');
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/terceros' && metodo === 'POST')).toBe(true);

  await documento.fill('20111111111');
  await expect(documento).not.toHaveAttribute('aria-invalid');
  await expect(dialog.locator(`#${errorId}`)).toHaveCount(0);
  await expect(dialog.getByRole('alert')).toHaveCount(0);
});

test('los formularios comerciales buscan y paginan clientes y productos fuera de los primeros 100', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'ventas.crear', 'terceros.ver', 'productos.ver', 'test.remote.selectors']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();

  const dialog = page.getByRole('dialog');
  const cliente = dialog.getByRole('combobox', { name: 'Cliente', exact: true });
  await cliente.focus();
  const siguienteCliente = dialog.getByRole('button', { name: 'Página siguiente de cliente' });
  for (let pagina = 1; pagina < 5; pagina += 1) await siguienteCliente.click();
  const clienteFueraPagina = dialog.getByRole('option', { name: /Cliente fuera de los primeros 100/ });
  await expect(clienteFueraPagina).toBeVisible();
  await clienteFueraPagina.click();

  const producto = dialog.getByRole('combobox', { name: 'Producto de la línea 1', exact: true });
  await producto.fill('Servicio remoto');
  const servicioRemoto = dialog.getByRole('option', { name: /SRV-266 — Servicio remoto · Servicio/ });
  await expect(servicioRemoto).toBeVisible();
  await servicioRemoto.click();

  const solicitudCliente = api.solicitudes.find(({ path, query }) => path === '/api/terceros'
    && new URLSearchParams(query).get('page') === '2');
  expect(solicitudCliente).toBeTruthy();
  expect(new URLSearchParams(solicitudCliente.query).has('empresa_id')).toBe(false);
  expect(solicitudCliente.autorizacion).toBe('Bearer pat-ui-e2e');

  const solicitudProducto = api.solicitudes.find(({ path, query }) => path === '/api/productos'
    && new URLSearchParams(query).get('buscar') === 'Servicio remoto');
  expect(solicitudProducto).toBeTruthy();
  expect(new URLSearchParams(solicitudProducto.query).has('empresa_id')).toBe(false);
  expect(solicitudProducto.autorizacion).toBe('Bearer pat-ui-e2e');
});

test('asocia errores 422 de líneas comerciales al renglón enviado por la API', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'ventas.crear', 'test.venta.validation']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();

  const dialog = page.getByRole('dialog');
  await seleccionarPrimeraOpcionRemota(dialog, 'Cliente');
  await dialog.getByLabel('Fecha').fill('2026-12-08');
  await seleccionarPrimeraOpcionRemota(dialog, 'Producto de la línea 1');
  const cantidad = dialog.getByLabel('Cantidad de la línea 1');
  await cantidad.fill('1');
  await dialog.getByRole('button', { name: 'Guardar registro' }).click();

  await expect(cantidad).toHaveAttribute('aria-invalid', 'true');
  const errorId = await cantidad.getAttribute('aria-describedby');
  expect(errorId).toBeTruthy();
  await expect(dialog.locator(`#${errorId}`)).toHaveText('La cantidad no está disponible.');
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/ventas' && metodo === 'POST')).toBe(true);
});

test('envía la cantidad bonificada explícita en el pedido y conserva las unidades totales físicas', async ({ page }) => {
  await interceptarApi(page, ['ventas.ver', 'ventas.crear', 'ventas.descuentos.aplicar', 'test.remote.selectors']);
  const cuerpos = [];
  await page.route('**/api/ventas', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    cuerpos.push(route.request().postDataJSON());
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Pedido interno creado.' }) });
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();

  const dialog = page.getByRole('dialog');
  await seleccionarPrimeraOpcionRemota(dialog, 'Cliente');
  await dialog.getByLabel('Fecha').fill('2026-12-08');
  await seleccionarPrimeraOpcionRemota(dialog, 'Producto de la línea 1');
  await dialog.getByLabel('Cantidad de la línea 1').fill('5');
  await dialog.getByLabel('Unidades bonificadas').fill('2');
  await dialog.getByRole('button', { name: 'Guardar registro' }).click();

  await expect.poll(() => cuerpos).toHaveLength(1);
  expect(cuerpos[0].detalles).toEqual([{ producto_id: 166, cantidad: '5', cantidad_bonificada: '2', porcentaje_descuento: '0' }]);
  expect(cuerpos[0]).not.toHaveProperty('empresa_id');
});

test('gestiona reservas explícitas por línea con reintentos idempotentes usando el contrato API mockeado', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'inventario.ver', 'inventario.reservas.crear', 'inventario.reservas.liberar']);
  const operacionesReserva = [];
  const operacionesLiberacion = [];
  let fallosConsulta = 2;
  let fallarReserva = true;
  let fallarLiberacion = true;
  let disponible = '3.500000';
  const reservas = [{
    id: 551, pedido_venta_id: 322, pedido_venta_detalle_id: 433, almacen_id: 1, producto_id: 702,
    cantidad_reservada: '1.000000', cantidad_consumida: '0.000000', cantidad_liberada: '0.000000', estado: 'activa',
    almacen: { id: 1, codigo: 'PRI-01', nombre: 'Almacén principal' },
    asignaciones: [{ id: 881, lote_id: 771, serie_id: null, cantidad_reservada: '1.000000', cantidad_consumida: '0.000000', cantidad_liberada: '0.000000', seleccion_manual: false, lote: { id: 771, codigo_lote: 'LOTE-MOCK-FEFO', fecha_vencimiento: '2027-01-01' } }],
  }];
  const pedido = {
    id: 322, numero: 'PV-000322', estado: 'despacho_parcial', fecha: '2026-12-16', moneda: 'PEN', total: '59.00',
    cliente: { razon_social: 'Cliente de prueba' },
    detalles: [{
      id: 433, producto_id: 702, codigo_producto: 'P-01', nombre_producto: 'Producto demo', tipo_producto: 'producto', simbolo_unidad: 'und',
      cantidad: '5.000000', cantidad_despachada: '1.000000', producto: { id: 702, tipo: 'producto', controla_existencias: true, controla_lotes: true, controla_series: false, controla_vencimientos: true },
    }],
  };
  await page.route('**/api/ventas/322', async (route) => {
    if (route.request().method() !== 'GET') return route.fallback();
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ pedido }) });
  });
  await page.route('**/api/ventas/322/reservas**', async (route) => {
    const request = route.request();
    if (request.method() === 'GET') {
      if (fallosConsulta > 0) {
        fallosConsulta -= 1;
        return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Reservas temporalmente no disponibles.' }) });
      }
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({
        reservas: { data: reservas, current_page: 1, last_page: 1, per_page: 50, total: reservas.length },
        disponibilidades: [{ detalle_id: 433, almacen_id: 1, almacen_nombre: 'Almacén principal', cantidad_disponible: disponible }],
      }) });
    }
    return route.fallback();
  });
  await page.route('**/api/ventas/322/detalles/433/reservas', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    const body = route.request().postDataJSON();
    operacionesReserva.push({ body, authorization: route.request().headers().authorization });
    if (fallarReserva) {
      fallarReserva = false;
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Reserva temporalmente no disponible.' }) });
    }
    const reserva = {
      id: 552, pedido_venta_id: 322, pedido_venta_detalle_id: 433, almacen_id: body.almacen_id, producto_id: 702,
      cantidad_reservada: body.cantidad, cantidad_consumida: '0.000000', cantidad_liberada: '0.000000', estado: 'activa',
      almacen: { id: 1, codigo: 'PRI-01', nombre: 'Almacén principal' },
      asignaciones: [{ id: 882, lote_id: 771, serie_id: null, cantidad_reservada: body.cantidad, cantidad_consumida: '0.000000', cantidad_liberada: '0.000000', seleccion_manual: false, lote: { id: 771, codigo_lote: 'LOTE-MOCK-FEFO', fecha_vencimiento: '2027-01-01' } }],
    };
    reservas.push(reserva);
    disponible = '1.000000';
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ reserva, repetida: false }) });
  });
  await page.route('**/api/ventas/322/reservas/551/liberar', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    const body = route.request().postDataJSON();
    operacionesLiberacion.push({ body, authorization: route.request().headers().authorization });
    if (fallarLiberacion) {
      fallarLiberacion = false;
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Liberación temporalmente no disponible.' }) });
    }
    const reserva = reservas.find((item) => item.id === 551);
    reserva.cantidad_liberada = body.cantidad;
    reserva.estado = 'parcial';
    disponible = '1.500000';
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ reserva, repetida: false }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByLabel('Filtrar ventas por estado').selectOption('despacho_parcial');
  await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000322' }).click();

  const panel = page.locator('section[aria-labelledby="reservas-pedido-title"]');
  await expect(panel.getByRole('alert')).toContainText('Reservas temporalmente no disponibles.');
  await panel.getByRole('button', { name: 'Reintentar' }).click();
  await expect(panel.getByRole('cell', { name: 'Almacén principal' })).toHaveCount(2);
  await expect(panel.getByText('La aprobación del pedido no reserva existencias.')).toBeVisible();
  await expect(panel.getByText(/La API asigna las identidades físicas automáticamente/)).toBeVisible();
  const detalleFisico = panel.locator('details.reservation-physical-details').first();
  await detalleFisico.locator('summary').click();
  await expect(detalleFisico.getByText(/Lote LOTE-MOCK-FEFO/)).toBeVisible();

  await panel.getByLabel('Almacén para reservar Producto demo', { exact: true }).selectOption('1');
  await expect(panel.getByRole('cell', { name: '3.5', exact: true })).toBeVisible();
  await panel.getByLabel('Cantidad a reservar de Producto demo').fill('2.500000');
  await panel.getByRole('button', { name: 'Registrar reserva' }).click();
  await expect(panel.getByRole('alert')).toContainText('Reserva temporalmente no disponible.');
  await expect(panel.getByLabel('Cantidad a reservar de Producto demo')).toBeDisabled();
  await panel.getByRole('button', { name: 'Reintentar operación' }).click();
  await expect(panel.getByRole('cell', { name: '2.5', exact: true })).toHaveCount(2);
  expect(operacionesReserva).toHaveLength(2);
  expect(operacionesReserva[0].body).toEqual({ almacen_id: 1, cantidad: '2.500000', clave_idempotencia: operacionesReserva[0].body.clave_idempotencia });
  expect(operacionesReserva[1].body).toEqual(operacionesReserva[0].body);
  expect(operacionesReserva[0].body.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect('empresa_id' in operacionesReserva[0].body).toBe(false);
  expect(operacionesReserva[0].authorization).toMatch(/^Bearer /);
  const solicitudesAlmacenes = api.solicitudes.filter(({ path }) => path === '/api/almacenes');
  expect(solicitudesAlmacenes.length).toBeGreaterThan(0);
  expect(solicitudesAlmacenes.every(({ query }) => {
    const parametros = new URLSearchParams(query);
    return parametros.get('activo') === '1'
      && Number(parametros.get('por_pagina')) <= 25
      && !parametros.has('empresa_id');
  })).toBe(true);

  await panel.getByLabel('Cantidad a liberar de la reserva 551').fill('0.500000');
  await panel.getByLabel('Motivo de liberación de la reserva 551').fill('Reasignación de existencias autorizada');
  await panel.getByRole('button', { name: 'Liberar', exact: true }).first().click();
  await expect(panel.getByRole('alert')).toContainText('Liberación temporalmente no disponible.');
  await expect(panel.getByLabel('Cantidad a liberar de la reserva 551')).toBeDisabled();
  await panel.getByRole('button', { name: 'Reintentar operación' }).click();
  await expect(panel.getByRole('cell', { name: '1.5', exact: true })).toBeVisible();
  expect(operacionesLiberacion).toHaveLength(2);
  expect(operacionesLiberacion[0].body).toEqual({
    cantidad: '0.500000', motivo: 'Reasignación de existencias autorizada', clave_idempotencia: operacionesLiberacion[0].body.clave_idempotencia,
  });
  expect(operacionesLiberacion[1].body).toEqual(operacionesLiberacion[0].body);
  expect(operacionesLiberacion[0].body.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect('empresa_id' in operacionesLiberacion[0].body).toBe(false);
  expect(operacionesLiberacion[0].authorization).toMatch(/^Bearer /);
});

test('oculta las reservas y no consulta su API sin permiso de inventario.ver', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'inventario.reservas.crear']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByLabel('Filtrar ventas por estado').selectOption('despacho_parcial');
  await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000322' }).click();
  await expect(page.getByRole('heading', { name: 'PV-000322' })).toBeVisible();
  await expect(page.locator('section[aria-labelledby="reservas-pedido-title"]')).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/ventas/322/reservas')).toBe(false);
});

test('registra una devolución parcial y emite el crédito comercial desde el detalle de venta', async ({ page }) => {
  const api = await interceptarApi(page, [
    'ventas.ver', 'ventas.devoluciones.ver', 'ventas.devoluciones.registrar', 'ventas.devoluciones.revertir',
    'cuentas_por_cobrar.registrar_ajustes', 'cuentas_por_cobrar.anular_ajustes', 'inventario.lotes.seleccion_manual',
  ]);
  await page.route('**/api/ventas/321', async (route) => {
    if (route.request().method() !== 'GET') return route.fallback();
    const pedido = {
      id: 321, numero: 'PV-000321', estado: 'despachado', moneda: 'PEN', total: '118.00', cliente: { razon_social: 'Cliente de prueba' },
      detalles: [
        { id: 431, codigo_producto: 'P-00', nombre_producto: 'Producto secundario', tipo_producto: 'producto', simbolo_unidad: 'und', cantidad: '1.000000', cantidad_despachada: '1.000000' },
        { id: 432, producto_id: 702, codigo_producto: 'P-01', nombre_producto: 'Producto demo', producto: { id: 702, tipo: 'producto', controla_lotes: true, controla_series: false }, tipo_producto: 'producto', simbolo_unidad: 'und', cantidad: '1.000000', cantidad_despachada: '1.000000' },
      ],
      despachos: [{ id: 801, numero: 'DES-000801', fecha: '2026-12-08', almacen: { nombre: 'Almacen principal' }, detalles: [
        { id: 990, pedido_venta_detalle_id: 431, cantidad: '1.000000', operacion_inventario: { movimientos: [{ id: 880, producto_id: 701 }] } },
        { id: 991, pedido_venta_detalle_id: 432, cantidad: '1.000000', operacion_inventario: { movimientos: [{ id: 9901, producto_id: 702 }] } },
      ] }], devoluciones: [],
    };
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ pedido }) });
  });
  await page.route('**/api/inventario/movimientos/9901/trazabilidad', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ movimiento: { id: 9901 }, lotes: [
      { id: 1, sentido: 'salida', lote_id: 41, cantidad: '0.600000', lote: { id: 41, codigo_lote: 'LOTE-A' } },
      { id: 2, sentido: 'salida', lote_id: 42, cantidad: '0.400000', lote: { id: 42, codigo_lote: 'LOTE-B' } },
    ], series: [] }),
  }));
  page.on('dialog', (dialog) => dialog.accept('Reversión autorizada con sustento'));
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByLabel('Filtrar ventas por estado').selectOption('despachado');
  await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000321' }).click();
  await expect(page.getByRole('heading', { name: 'PV-000321' })).toBeVisible();

  const panel = page.locator('.return-origin-card');
  await panel.getByRole('button', { name: 'Registrar devolución' }).click();
  await expect(panel.getByLabel('Cantidad a devolver del lote LOTE-A de Producto demo')).toBeVisible();
  await panel.getByLabel('Cantidad a devolver de Producto demo').fill('0.500000');
  await panel.getByLabel('Cantidad a devolver del lote LOTE-A de Producto demo').fill('0.250000');
  await panel.getByLabel('Cantidad a devolver del lote LOTE-B de Producto demo').fill('0.250000');
  await panel.getByLabel('Motivo de selección manual').fill('Trazabilidad de la devolución parcial');
  await panel.getByLabel('Observación (opcional)').fill('Producto recibido con defecto');
  await panel.getByRole('button', { name: 'Confirmar devolución' }).click();
  await expect(panel.getByText('DEV-000901')).toBeVisible();

  const solicitudDevolucion = api.devolucionesVenta.registradas[0].solicitud;
  expect(solicitudDevolucion).toMatchObject({
    observacion: 'Producto recibido con defecto',
    detalles: [{ detalle_origen_id: 991, cantidad: '0.500000', lotes: [{ lote_id: 41, cantidad: '0.250000' }, { lote_id: 42, cantidad: '0.250000' }], motivo_seleccion_lote: 'Trazabilidad de la devolución parcial' }],
  });
  expect(solicitudDevolucion.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect('empresa_id' in solicitudDevolucion).toBe(false);

  const devolucion = panel.locator('.return-history-item').filter({ hasText: 'DEV-000901' });
  await devolucion.getByRole('button', { name: 'Emitir crédito comercial' }).click();
  await expect(devolucion.getByText('Nota de crédito NCV-000951')).toBeVisible();
  await expect(devolucion).toContainText('Total: PEN 59.00');

  expect(api.devolucionesVenta.creditos).toHaveLength(1);
  expect(api.devolucionesVenta.creditos[0].devolucionId).toBe(901);
  expect(api.devolucionesVenta.creditos[0].body.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(api.devolucionesVenta.creditos[0].body.fecha).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  expect('empresa_id' in api.devolucionesVenta.creditos[0].body).toBe(false);

  const botonRevertirDevolucion = devolucion.getByRole('button', { name: 'Revertir devolución' });
  await expect(botonRevertirDevolucion).toBeDisabled();
  await expect(devolucion.getByText('Revierte primero la nota de crédito asociada.')).toBeVisible();
  await devolucion.getByRole('button', { name: 'Revertir nota de crédito' }).click();
  await expect(devolucion.getByText('Crédito revertido')).toBeVisible();
  expect(api.devolucionesVenta.reversionesCredito).toHaveLength(1);
  expect(api.devolucionesVenta.reversionesCredito[0].body.motivo).toBe('Reversión autorizada con sustento');
  expect('empresa_id' in api.devolucionesVenta.reversionesCredito[0].body).toBe(false);

  await expect(botonRevertirDevolucion).toBeEnabled();
  await botonRevertirDevolucion.click();
  await expect(devolucion.getByText('Reversión RDEV-000953')).toBeVisible();
  expect(api.devolucionesVenta.reversionesDevolucion).toHaveLength(1);
  expect(api.devolucionesVenta.reversionesDevolucion[0].devolucionId).toBe(901);
  expect('empresa_id' in api.devolucionesVenta.reversionesDevolucion[0].body).toBe(false);
});

test('no permite registrar devoluciones desde la interfaz sin permiso de consulta del historial', async ({ page }) => {
  const api = await interceptarApi(page, [
    'ventas.ver', 'ventas.devoluciones.registrar', 'cuentas_por_cobrar.registrar_ajustes',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Ventas$/);
  await page.getByLabel('Filtrar ventas por estado').selectOption('despachado');
  await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000321' }).click();

  await expect(page.getByText('Para calcular el saldo disponible también se requiere ventas.devoluciones.ver.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Registrar devolución' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Emitir crédito comercial' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/ventas/321/despachos/801/devoluciones')).toBe(false);
});

test('una respuesta 401 borra el token y anuncia que la sesión expiró', async ({ page }) => {
  await page.addInitScript(() => window.sessionStorage.setItem('camdix_token', 'pat-expirado'));
  await page.route('**/api/**', async (route) => {
    const path = new URL(route.request().url()).pathname;
    const responder = (status, body) => route.fulfill({
      status,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/me') return responder(200, { user: usuario });
    if (path === '/api/empresas') return responder(200, { empresas: [empresa] });
    if (path === '/api/empresa-activa') return responder(200, { empresa });
    if (path === '/api/permisos/efectivos') return responder(200, { empresa_id: empresa.id, permisos: ['terceros.ver'] });
    if (path === '/api/terceros') return responder(401, { message: 'Unauthenticated.' });
    return responder(200, {});
  });

  await page.goto('/');

  await expect(page.getByRole('heading', { name: 'Inicia sesión' })).toBeVisible();
  await expect(page.getByRole('alert')).toContainText('La sesión expiró. Vuelve a iniciar sesión.');
  expect(await page.evaluate(() => window.sessionStorage.getItem('camdix_token'))).toBeNull();
});

test('una exportación CSV con 401 cierra la sesión y anuncia el vencimiento del PAT', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'ventas.ver']);
  await page.route('**/api/reportes/ventas/exportar**', (route) => route.fulfill({
    status: 401,
    contentType: 'application/json',
    body: JSON.stringify({ message: 'Unauthenticated.' }),
  }));

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);
  await page.getByRole('button', { name: 'Descargar ventas CSV' }).click();

  await expect(page.getByRole('heading', { name: 'Inicia sesión' })).toBeVisible();
  await expect(page.getByRole('alert')).toContainText('La sesión expiró. Vuelve a iniciar sesión.');
  expect(await page.evaluate(() => window.sessionStorage.getItem('camdix_token'))).toBeNull();
});

test('oculta módulos y consultas para permisos empresariales no concedidos', async ({ page }) => {
  const api = await interceptarApi(page, []);

  await iniciarSesionYSeleccionarEmpresa(page);

  const navegacion = page.locator('#erp-sidebar .erp-navigation');
  await expect(navegacion.getByRole('link')).toHaveCount(1);
  await expect(enlaceNavegacion(page, /Inicio/)).toBeVisible();
  await expect(navegacion.getByRole('button')).toHaveCount(0);
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);
  await expect(enlaceNavegacionEnArbol(page, /Usuarios/)).toHaveCount(0);
  await expect(enlaceNavegacionEnArbol(page, /Roles y permisos/)).toHaveCount(0);
  await expect(enlaceNavegacionEnArbol(page, /^Reportes$/)).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => /^\/api\/(productos|listas-precios)(\?|$)/.test(path))).toBe(false);
});

test('permite exportar reportes autorizados sin consultar sus filas cuando falta reportes.ver', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.exportar', 'ventas.ver', 'ventas.documentos_financieros.ver',
    'compras.ver', 'inventario.ver', 'compras.facturas.ver', 'cuentas_por_pagar.ver',
    'ventas.devoluciones.ver', 'cuentas_por_cobrar.ver',
  ]);

  await iniciarSesionYSeleccionarEmpresa(page);
  const botonReportes = await mostrarEnlaceNavegacion(page, /^Reportes$/);
  await expect(botonReportes).toBeVisible();
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('heading', { name: 'Reportes' })).toBeVisible();
  await expect(page.getByText('Permiso de solo exportación')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Actualizar reporte' })).toHaveCount(0);
  const exportaciones = [
    ['Descargar ventas CSV', '/api/reportes/ventas/exportar'],
    ['Descargar documentos confirmados CSV', '/api/reportes/documentos-financieros-venta/exportar'],
    ['Descargar facturas confirmadas CSV', '/api/reportes/facturas-proveedor-confirmadas/exportar'],
    ['Descargar notas de crédito CSV', '/api/reportes/notas-credito-venta/exportar'],
    ['Descargar servicios CSV', '/api/reportes/servicios/exportar'],
    ['Descargar compras CSV', '/api/reportes/compras/exportar'],
    ['Descargar inventario CSV', '/api/reportes/inventario/exportar'],
    ['Descargar saldos a favor CSV', '/api/reportes/saldos-favor/exportar'],
  ];
  for (const [nombre] of exportaciones) await expect(page.getByRole('button', { name: nombre })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Descargar facturas confirmadas CSV' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Descargar notas de crédito CSV' })).toBeVisible();
  expect(api.solicitudes.some(({ path }) => path.startsWith('/api/reportes/'))).toBe(false);

  for (const [nombre, ruta] of exportaciones) {
    const descarga = page.waitForEvent('download');
    await page.getByRole('button', { name: nombre }).click();
    await descarga;
    expect(api.solicitudes.some(({ path }) => path === ruta)).toBe(true);
  }
  expect(api.solicitudes.some(({ path }) => /^\/api\/reportes\/(resumen|ventas|saldos-favor)$/.test(path))).toBe(false);
});

test('presenta reportes, activa el formato de impresión y descarga CSV', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'ventas.ver', 'ventas.documentos_financieros.ver', 'compras.facturas.ver', 'cuentas_por_pagar.ver', 'compras.ver', 'inventario.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);
  await expect(page.getByRole('heading', { name: 'Reportes' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Documentos confirmados' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Cliente de demostración' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Facturas de proveedor confirmadas' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Proveedor confirmado' })).toBeVisible();
  await expect(page.getByText('Utilidad bruta estimada')).toBeVisible();
  await expect(page.getByText('Proveedor demostración')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de cumplimiento' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Servicio de instalacion' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Existencias valorizadas por almacén' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Producto de stock 1' })).toBeVisible();
  await expect(page.getByRole('heading', { name: /Mercader/ })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'TR-DEMO-1' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Existencias actuales por almacén y producto' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Servicios atendidos por entrega y unidad' })).toBeVisible();
  await expect(page.getByText('El cumplimiento del servicio no genera deuda; la cuenta por cobrar nace al confirmar el documento financiero.')).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/servicios'
    && new URLSearchParams(query).get('por_pagina') === '20')).toBe(true);
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/inventario'
    && new URLSearchParams(query).get('por_pagina') === '20')).toBe(true);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/compras')).toBe(true);
  expect(api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/documentos-financieros-venta'
    && autorizacion === 'Bearer pat-ui-e2e'
    && new URLSearchParams(query).get('por_pagina') === '20')).toBe(true);
  expect(api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/facturas-proveedor-confirmadas'
    && autorizacion === 'Bearer pat-ui-e2e'
    && new URLSearchParams(query).get('por_pagina') === '20')).toBe(true);

  await page.evaluate(() => {
    window.__camdixPrintCalls = 0;
    window.print = () => { window.__camdixPrintCalls += 1; };
  });
  await page.getByRole('button', { name: 'Imprimir reporte' }).click();
  expect(await page.evaluate(() => window.__camdixPrintCalls)).toBe(1);

  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.report-actions')).toBeHidden();
  await expect(page.locator('.reports-page')).toBeVisible();
  await page.emulateMedia({ media: 'screen' });

  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar ventas CSV' }).click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toMatch(/^ventas-despachadas_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(api.solicitudes.some(({ path, autorizacion }) => path === '/api/reportes/ventas/exportar' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);

  const financialDownloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar documentos confirmados CSV' }).click();
  const financialDownload = await financialDownloadPromise;
  expect(financialDownload.suggestedFilename()).toMatch(/^documentos-venta-confirmados_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(api.solicitudes.some(({ path, autorizacion }) => path === '/api/reportes/documentos-financieros-venta/exportar' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);

  const payablesDownloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar facturas confirmadas CSV' }).click();
  const payablesDownload = await payablesDownloadPromise;
  expect(payablesDownload.suggestedFilename()).toMatch(/^facturas-proveedor-confirmadas_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(api.solicitudes.some(({ path, autorizacion }) => path === '/api/reportes/facturas-proveedor-confirmadas/exportar' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);

  const servicesDownloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar servicios CSV' }).click();
  const servicesDownload = await servicesDownloadPromise;
  expect(servicesDownload.suggestedFilename()).toMatch(/^servicios-atendidos_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(api.solicitudes.some(({ path, autorizacion }) => path === '/api/reportes/servicios/exportar' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);

  const comprasDownloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar compras CSV' }).click();
  const comprasDownload = await comprasDownloadPromise;
  expect(comprasDownload.suggestedFilename()).toMatch(/^recepciones-compra_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(api.solicitudes.some(({ path, autorizacion }) => path === '/api/reportes/compras/exportar' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);

  const inventoryPanel = page.locator('.report-panel').filter({ has: page.getByRole('heading', { name: 'Existencias valorizadas por almacén' }) });
  await inventoryPanel.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByRole('cell', { name: 'Producto de stock 2' })).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/inventario'
    && new URLSearchParams(query).get('pagina') === '2')).toBe(true);

  const transitPanel = page.locator('.report-panel').filter({ has: page.getByRole('heading', { name: /Mercader/ }) });
  await transitPanel.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByRole('cell', { name: 'TR-DEMO-2' })).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/inventario'
    && new URLSearchParams(query).get('pagina_transito') === '2')).toBe(true);

  const inventoryDownloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar inventario CSV' }).click();
  const inventoryDownload = await inventoryDownloadPromise;
  expect(inventoryDownload.suggestedFilename()).toBe('existencias-actuales.csv');
  expect(api.solicitudes.some(({ path, autorizacion }) => path === '/api/reportes/inventario/exportar' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);
});

test('consulta notas de credito comerciales por empresa y exporta el periodo activo', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver', 'reportes.exportar', 'ventas.devoluciones.ver', 'cuentas_por_cobrar.ver',
  ], { empresas: [empresa, segundaEmpresa] });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('heading', { name: 'Notas de crédito comerciales' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Cliente empresa A' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'NCV-000001' })).toBeVisible();
  await expect(page.getByText('Importes de notas comerciales no fiscales.')).toBeVisible();

  const descargaPendiente = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar notas de crédito CSV' }).click();
  const descarga = await descargaPendiente;
  expect(descarga.suggestedFilename()).toMatch(/^notas-credito-venta_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/);

  const solicitudA = api.solicitudes.find(({ path }) => path === '/api/reportes/notas-credito-venta');
  expect(solicitudA?.autorizacion).toBe('Bearer pat-ui-e2e');
  expect(new URLSearchParams(solicitudA?.query).get('por_pagina')).toBe('20');
  expect(new URLSearchParams(solicitudA?.query).has('empresa_id')).toBe(false);
  expect(api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/notas-credito-venta/exportar'
    && autorizacion === 'Bearer pat-ui-e2e'
    && new URLSearchParams(query).has('desde')
    && new URLSearchParams(query).has('hasta'))).toBe(true);

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('cell', { name: 'Cliente empresa B' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Cliente empresa A' })).toHaveCount(0);
  const solicitudesB = api.solicitudes.filter(({ path }) => path === '/api/reportes/notas-credito-venta');
  expect(solicitudesB.length).toBeGreaterThan(1);
  expect(solicitudesB.every(({ query }) => !new URLSearchParams(query).has('empresa_id'))).toBe(true);
});

test('no consulta notas de credito sin permisos de devoluciones y cartera', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);

  await expect(page.getByRole('heading', { name: 'Notas de crédito comerciales' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar notas de crédito CSV' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/notas-credito-venta'
    || path === '/api/reportes/notas-credito-venta/exportar')).toBe(false);
});

test('consulta anticipos y saldos a favor por empresa sin fecha de periodo y exporta todo el corte', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver',
  ], { empresas: [empresa, segundaEmpresa] });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('heading', { name: 'Anticipos y saldos a favor' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Cliente saldos empresa A' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'PEN', exact: true }).first()).toBeVisible();
  await expect(page.getByText(/Corte actual, no histórico/)).toBeVisible();

  const solicitudA = api.solicitudes.find(({ path }) => path === '/api/reportes/saldos-favor');
  expect(solicitudA?.autorizacion).toBe('Bearer pat-ui-e2e');
  expect(new URLSearchParams(solicitudA?.query).has('empresa_id')).toBe(false);
  expect(new URLSearchParams(solicitudA?.query).has('desde')).toBe(false);
  expect(new URLSearchParams(solicitudA?.query).has('hasta')).toBe(false);

  const descargaPendiente = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar saldos a favor CSV' }).click();
  const descarga = await descargaPendiente;
  expect(descarga.suggestedFilename()).toBe('saldos-a-favor-actuales.csv');
  expect(api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/saldos-favor/exportar'
    && autorizacion === 'Bearer pat-ui-e2e'
    && !new URLSearchParams(query).has('empresa_id')
    && !new URLSearchParams(query).has('pagina'))).toBe(true);

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('cell', { name: 'Proveedor empresa B' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Cliente saldos empresa A' })).toHaveCount(0);
  const solicitudes = api.solicitudes.filter(({ path }) => path === '/api/reportes/saldos-favor');
  expect(solicitudes.length).toBeGreaterThan(1);
  expect(solicitudes.every(({ query }) => !new URLSearchParams(query).has('empresa_id'))).toBe(true);
});

test('aplica desde el reporte un crédito de nota a cuotas del mismo cliente y no conserva la acción en otra empresa', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_ajustes',
  ], { empresas: [empresa, segundaEmpresa], notaCreditoDisponibleEnSaldos: true });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);

  const filaAnticipo = page.getByRole('row').filter({ hasText: 'Cobro #501' });
  const filaNota = page.getByRole('row').filter({ hasText: 'NCV-000001' });
  await expect(filaAnticipo).toBeVisible();
  await expect(filaAnticipo.getByRole('button')).toHaveCount(0);
  await expect(filaNota.getByRole('button', { name: 'Aplicar saldo de nota de crédito NCV-000001' })).toBeVisible();

  await filaNota.getByRole('button', { name: 'Aplicar saldo de nota de crédito NCV-000001' }).click();
  const formulario = page.locator('.credit-application-form');
  await expect(formulario.getByRole('heading', { name: 'Aplicar saldo a cuotas pendientes' })).toHaveCount(0);
  await expect(formulario.getByText('Aplicar saldo a cuotas pendientes')).toBeVisible();
  await expect(formulario.locator('select')).toBeVisible();

  const consultaCuentas = api.solicitudes.find(({ path, metodo, empresa_id_efectiva, query }) => path === '/api/cuentas-por-cobrar'
    && metodo === 'GET' && empresa_id_efectiva === empresa.id && new URLSearchParams(query).get('tercero_id') === '77');
  expect(consultaCuentas).toBeDefined();
  const filtrosCuentas = new URLSearchParams(consultaCuentas.query);
  expect(filtrosCuentas.get('tercero_id')).toBe('77');
  expect(filtrosCuentas.get('moneda')).toBe('PEN');
  expect(filtrosCuentas.has('empresa_id')).toBe(false);

  await formulario.locator('select').selectOption('91');
  await formulario.getByRole('button', { name: 'Agregar' }).click();
  await expect(formulario.locator('.credit-application-line input')).toHaveValue('5.00');
  const aplicacionPendiente = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/notas-credito-venta/55/aplicaciones' && response.request().method() === 'POST');
  await formulario.getByRole('button', { name: 'Confirmar aplicaciones' }).click();
  expect((await aplicacionPendiente).status()).toBe(201);

  expect(api.creditos.aplicaciones).toHaveLength(1);
  expect(api.creditos.aplicaciones[0].nota_id).toBe(55);
  expect(api.creditos.aplicaciones[0].aplicaciones).toEqual([{ cuenta_id: 90, cuota_id: 91, importe: '5.00' }]);
  expect('empresa_id' in api.creditos.aplicaciones[0]).toBe(false);
  await expect(page.getByRole('row').filter({ hasText: 'NCV-000001' })).toHaveCount(0);
  await expect(page.getByRole('row').filter({ hasText: 'Cobro #501' })).toBeVisible();

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await navegarA(page, /^Reportes$/);
  await expect(page.getByRole('cell', { name: 'Cliente empresa B' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Cliente de prueba' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: /Aplicar saldo de nota de crédito/ })).toHaveCount(0);
  expect(api.solicitudes.filter(({ path }) => path === '/api/notas-credito-venta/55/aplicaciones')).toHaveLength(1);
});

test('aplica anticipos desde el reporte dentro de cada empresa activa y no permite cambiar de contexto durante el envío', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver',
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros',
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos',
  ], { empresas: [empresa, segundaEmpresa], anticiposAplicablesDesdeReporte: true, demorarAplicacionAnticipo: true });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);

  const filaCliente = page.getByRole('row').filter({ hasText: 'Cobro #501' });
  const accionAnticipoCliente = filaCliente.getByRole('button', { name: /Ver y aplicar anticipo de cliente/ });
  await expect(accionAnticipoCliente).toBeVisible();
  await accionAnticipoCliente.focus();
  await page.keyboard.press('Enter');

  const detalleCobro = page.getByRole('dialog');
  await expect(detalleCobro.getByRole('heading', { name: 'Detalle de cobro #501' })).toBeVisible();
  expect(await escanearNombresAccesibles(page), 'Controles del detalle de anticipo').toEqual([]);
  await page.keyboard.press('Escape');
  await expect(detalleCobro).toHaveCount(0);
  await expect(accionAnticipoCliente).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(detalleCobro.getByRole('heading', { name: 'Detalle de cobro #501' })).toBeVisible();
  await expect(detalleCobro.getByRole('button', { name: /Revertir cobro/ })).toHaveCount(0);
  await expect(detalleCobro.getByText('Restringido o no disponible')).toHaveCount(2);
  await expect(detalleCobro.getByText('Transferencia')).toHaveCount(0);
  await detalleCobro.getByRole('button', { name: 'Aplicar saldo disponible' }).click();

  const formularioCobro = detalleCobro.locator('.apply-balance-form');
  expect(await escanearNombresAccesibles(page), 'Controles del formulario para aplicar anticipo').toEqual([]);
  await formularioCobro.getByLabel('Vencimiento pendiente para aplicar saldo disponible').selectOption('90:91');
  await formularioCobro.getByRole('button', { name: 'Agregar' }).click();
  await formularioCobro.getByLabel('Importe operación cuota 1').fill('5.00');
  await formularioCobro.getByLabel('Importe deuda cuota 1').fill('5.00');
  const aplicacionCobroPendiente = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/cobros/501/aplicaciones' && response.request().method() === 'POST');
  await formularioCobro.getByRole('button', { name: 'Confirmar aplicaciones' }).click();
  await expect.poll(() => api.controlAplicacionAnticipo.pendiente).toBe(true);
  await expect(detalleCobro.getByRole('button', { name: 'Cerrar' }).first()).toBeDisabled();
  await expect(detalleCobro.getByRole('button', { name: 'Cerrar' }).last()).toBeDisabled();
  api.controlAplicacionAnticipo.liberar();
  expect((await aplicacionCobroPendiente).status()).toBe(200);

  expect(api.tesoreria.aplicacionesCobros).toHaveLength(1);
  expect(api.tesoreria.aplicacionesCobros[0].aplicaciones).toEqual([{ cuenta_id: 90, cuota_id: 91, importe_operacion: '5.00', importe_cuenta: '5.00' }]);
  expect('empresa_id' in api.tesoreria.aplicacionesCobros[0]).toBe(false);
  expect(api.solicitudes.some(({ path, metodo, empresa_id_efectiva }) => path === '/api/cobros/501/aplicaciones'
    && metodo === 'POST' && empresa_id_efectiva === empresa.id)).toBe(true);
  await expect(filaCliente).toContainText('25.00');
  await expect(detalleCobro.getByRole('status').filter({ hasText: 'Saldo aplicado.' })).toBeVisible();
  await detalleCobro.getByRole('button', { name: 'Cerrar' }).last().click();

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await navegarA(page, /^Reportes$/);
  const filaProveedor = page.getByRole('row').filter({ hasText: 'Pago #502' });
  await expect(filaProveedor).toBeVisible();
  await expect(filaProveedor.getByRole('button', { name: /Ver y aplicar anticipo de proveedor/ })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'Cliente saldos empresa A' })).toHaveCount(0);
  await filaProveedor.getByRole('button', { name: /Ver y aplicar anticipo de proveedor/ }).click();

  const detallePago = page.getByRole('dialog');
  await expect(detallePago.getByRole('heading', { name: 'Detalle de pago #502' })).toBeVisible();
  await detallePago.getByRole('button', { name: 'Aplicar saldo disponible' }).click();
  const formularioPago = detallePago.locator('.apply-balance-form');
  await formularioPago.getByLabel('Vencimiento pendiente para aplicar saldo disponible').selectOption('92:93');
  await formularioPago.getByRole('button', { name: 'Agregar' }).click();
  await formularioPago.getByLabel('Importe operación cuota 1').fill('7.00');
  await formularioPago.getByLabel('Importe deuda cuota 1').fill('7.00');
  const aplicacionPagoPendiente = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/pagos/502/aplicaciones' && response.request().method() === 'POST');
  await formularioPago.getByRole('button', { name: 'Confirmar aplicaciones' }).click();
  expect((await aplicacionPagoPendiente).status()).toBe(200);

  expect(api.tesoreria.aplicacionesPagos).toHaveLength(1);
  expect(api.tesoreria.aplicacionesPagos[0].aplicaciones).toEqual([{ cuenta_id: 92, cuota_id: 93, importe_operacion: '7.00', importe_cuenta: '7.00' }]);
  expect('empresa_id' in api.tesoreria.aplicacionesPagos[0]).toBe(false);
  expect(api.solicitudes.some(({ path, metodo, empresa_id_efectiva }) => path === '/api/pagos/502/aplicaciones'
    && metodo === 'POST' && empresa_id_efectiva === segundaEmpresa.id)).toBe(true);
  await expect(filaProveedor).toContainText('28.00');
  await expect(detallePago.getByRole('status').filter({ hasText: 'Saldo aplicado.' })).toBeVisible();
  await detallePago.getByRole('button', { name: 'Cerrar' }).last().click();
});

test('muestra anticipos sin acciones a usuarios que solo tienen permisos de lectura', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver',
  ], { anticiposAplicablesDesdeReporte: true });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);

  const filaCliente = page.getByRole('row').filter({ hasText: 'Cobro #501' });
  await expect(filaCliente).toBeVisible();
  await expect(filaCliente.getByRole('button')).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/cobros/501')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/cobros/501/aplicaciones')).toBe(false);
});

test('permite registrar reembolsos parciales y completar el total desde el detalle del cobro', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'cuentas_por_cobrar.anular_cobros',
    'caja.ver', 'caja.anular_movimientos',
  ], { anticiposAplicablesDesdeReporte: true, reembolsosCobro: true, reembolsoReabreCuota: true });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Cobros$/);
  const filaCobro = page.getByRole('row').filter({ hasText: 'Cliente saldos empresa A' });
  await filaCobro.getByRole('button', { name: /Ver detalle de cobro #501/ }).click();

  const detalle = page.getByRole('dialog', { name: 'Detalle de cobro #501' });
  await detalle.getByRole('button', { name: 'Registrar reembolso financiero' }).click();
  const formulario = detalle.locator('.treasury-reversal-form');
  await formulario.getByLabel(/Sesión abierta para el reembolso/).selectOption('31');
  await formulario.getByLabel(/Importe máximo/).fill('15.00');
  await formulario.getByLabel('Motivo').fill('Devolución parcial.');
  const primerReembolso = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/cobros/501/reembolsos' && response.request().method() === 'POST');
  await formulario.getByRole('button', { name: 'Confirmar reembolso' }).click();
  expect((await primerReembolso).status()).toBe(201);
  expect(api.tesoreria.reembolsosCobros[0]).toMatchObject({ importe: '15.00', motivo: 'Devolución parcial.' });
  await expect(detalle.getByRole('cell', { name: 'Cuota 1: PEN 15.00' })).toBeVisible();
  expect('empresa_id' in api.solicitudes.find(({ path, metodo }) => path === '/api/cobros/501/reembolsos' && metodo === 'POST')).toBe(false);

  await detalle.getByRole('button', { name: 'Registrar reembolso financiero' }).click();
  const segundoFormulario = detalle.locator('.treasury-reversal-form');
  await segundoFormulario.getByLabel(/Sesión abierta para el reembolso/).selectOption('31');
  await segundoFormulario.getByLabel(/Importe máximo/).fill('25.00');
  await segundoFormulario.getByLabel('Motivo').fill('Devolución final.');
  const segundoReembolso = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/cobros/501/reembolsos' && response.request().method() === 'POST');
  await segundoFormulario.getByRole('button', { name: 'Confirmar reembolso' }).click();
  expect((await segundoReembolso).status()).toBe(201);
  expect(api.tesoreria.reembolsosCobros.map(({ importe }) => importe)).toEqual(['15.00', '25.00']);
  const saldoReembolsable = detalle.locator('.treasury-detail-value').filter({ hasText: 'Saldo reembolsable' });
  await expect(saldoReembolsable.locator('strong')).toHaveText('PEN 0.00');
  await expect(detalle.getByRole('button', { name: 'Registrar reembolso financiero' })).toHaveCount(0);
  expect(api.solicitudes.filter(({ path, metodo }) => path === '/api/cobros/501/reembolsos' && metodo === 'POST')).toHaveLength(2);
});

test('no ofrece aplicar créditos del reporte a usuarios sin permiso de ajustes de cartera', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'cuentas_por_cobrar.ver'], { notaCreditoDisponibleEnSaldos: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);

  await expect(page.getByRole('row').filter({ hasText: 'NCV-000001' })).toBeVisible();
  await expect(page.getByRole('button', { name: /Aplicar saldo de nota de crédito/ })).toHaveCount(0);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/notas-credito-venta/55/aplicaciones' && metodo === 'POST')).toBe(false);
});

test('no consulta anticipos ni saldos a favor sin permiso de una cartera', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /^Reportes$/);

  await expect(page.getByRole('heading', { name: 'Anticipos y saldos a favor' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar saldos a favor CSV' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/saldos-favor'
    || path === '/api/reportes/saldos-favor/exportar')).toBe(false);
});

test('envía el periodo seleccionado a las consultas de reportes', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'ventas.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);

  await page.getByRole('textbox', { name: 'Hasta' }).fill('2026-12-07');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/reportes/resumen'
    && new URLSearchParams(query).get('desde') === '2026-12-01'
    && new URLSearchParams(query).get('hasta') === '2026-12-07')).toBe(true);
});

test.describe('fechas operativas según la zona horaria de la empresa', () => {
  test.use({ timezoneId: 'America/Los_Angeles' });

  test('los reportes y la antigüedad usan el día local de la empresa al cruzar medianoche', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    const api = await interceptarApi(page, ['reportes.ver', 'cuentas_por_cobrar.ver'], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, /Antigüedad de saldos/);
    await expect(page.getByRole('textbox', { name: 'Fecha de corte' })).toHaveValue('2027-01-01');

    await navegarA(page, /Reportes/);
    await expect(page.getByRole('textbox', { name: 'Desde' })).toHaveValue('2027-01-01');
    await expect(page.getByRole('textbox', { name: 'Hasta' })).toHaveValue('2027-01-01');
    await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/reportes/resumen'
      && new URLSearchParams(query).get('desde') === '2027-01-01'
      && new URLSearchParams(query).get('hasta') === '2027-01-01')).toBe(true);
  });

  test('los cobros inicializan la fecha de operación con el día local de la empresa', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    await interceptarApi(page, [
      'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos',
    ], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, /Cobros/);
    await page.getByRole('button', { name: 'Registrar cobro' }).click();

    await expect(page.getByRole('dialog').getByLabel('Fecha de operación')).toHaveValue('2027-01-01');
  });

  test('las órdenes de compra inicializan su fecha con el día local de la empresa', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    await interceptarApi(page, ['compras.ver', 'compras.crear'], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, 'Compras');
    await page.getByRole('button', { name: 'Nuevo registro' }).click();

    await expect(page.getByRole('dialog').getByLabel('Fecha')).toHaveValue('2027-01-01');
  });

  test('las recepciones, despachos y devoluciones usan la fecha local de la empresa', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    await interceptarApi(page, [
      'compras.ver', 'compras.recibir', 'inventario.ver', 'ventas.ver', 'ventas.despachar',
      'ventas.devoluciones.ver', 'ventas.devoluciones.registrar',
    ], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, 'Compras');
    await page.getByLabel('Filtrar compras por estado').selectOption('recepcion_parcial');
    await page.getByRole('button', { name: 'Registrar recepción de Orden OC-00502' }).click();
    const dialogRecepcion = page.getByRole('dialog');
    await expect(dialogRecepcion.getByRole('heading', { name: 'Registrar recepción' })).toBeVisible();
    await expect(dialogRecepcion.getByLabel('Fecha')).toHaveValue('2027-01-01');
    await dialogRecepcion.getByRole('button', { name: 'Cerrar' }).click();

    await navegarA(page, 'Ventas');
    await page.getByLabel('Filtrar ventas por estado').selectOption('despacho_parcial');
    await page.getByRole('button', { name: 'Registrar despacho de Pedido PV-000322' }).click();
    const dialogDespacho = page.getByRole('dialog');
    await expect(dialogDespacho.getByRole('heading', { name: 'Registrar despacho' })).toBeVisible();
    await expect(dialogDespacho.getByLabel('Fecha')).toHaveValue('2027-01-01');
    await dialogDespacho.getByRole('button', { name: 'Cerrar' }).click();

    await page.getByLabel('Filtrar ventas por estado').selectOption('despachado');
    await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000321' }).click();
    const panelDevolucion = page.locator('.return-origin-card');
    await panelDevolucion.getByRole('button', { name: 'Registrar devolución' }).click();
    await expect(panelDevolucion.getByLabel('Fecha de devolución')).toHaveValue('2027-01-01');
  });

  test('los movimientos manuales, transferencias y extractos usan la fecha local de la empresa', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    await interceptarApi(page, [
      'caja.ver', 'caja.registrar_ingresos', 'caja.registrar_egresos', 'bancos.ver',
      'bancos.registrar_movimientos', 'bancos.conciliar',
    ], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, 'Movimientos de tesorería');
    await page.getByRole('button', { name: 'Registrar ingreso', exact: true }).click();
    const dialogIngreso = page.getByRole('dialog');
    await expect(dialogIngreso.getByLabel('Fecha')).toHaveValue('2027-01-01');
    await dialogIngreso.getByRole('button', { name: 'Cancelar' }).click();

    await page.getByRole('button', { name: 'Transferir', exact: true }).click();
    const dialogTransferencia = page.getByRole('dialog');
    await expect(dialogTransferencia.getByLabel('Fecha')).toHaveValue('2027-01-01');
    await dialogTransferencia.getByRole('button', { name: 'Cancelar' }).click();

    await navegarA(page, 'Conciliación bancaria');
    await page.getByRole('button', { name: 'Nuevo extracto', exact: true }).click();
    const formularioExtracto = page.locator('.bank-reconciliation-card').filter({ has: page.getByRole('heading', { name: 'Registrar extracto' }) });
    await expect(formularioExtracto.getByLabel('Desde')).toHaveValue('2027-01-01');
    await expect(formularioExtracto.getByLabel('Hasta')).toHaveValue('2027-01-01');
    await expect(formularioExtracto.getByLabel('Fecha de línea 1')).toHaveValue('2027-01-01');
  });

  test('las facturas de proveedor inicializan la fecha según el calendario de la empresa', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    await interceptarApi(page, [
      'compras.ver', 'compras.facturas.ver', 'compras.facturas.registrar',
    ], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, 'Facturas de proveedor');
    await page.getByRole('button', { name: /Nueva factura/ }).click();
    const form = page.locator('.invoice-form-card');
    await expect(form.getByLabel('Fecha del documento')).toHaveValue('2027-01-01');
  });

  test('los documentos de venta inicializan fecha y vencimiento según el calendario de la empresa', async ({ page }) => {
    const empresaKiritimati = { ...empresa, zona_horaria: 'Pacific/Kiritimati' };
    await interceptarApi(page, [
      'ventas.ver', 'ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar',
    ], { empresas: [empresaKiritimati] });
    await page.clock.install({ time: new Date('2026-12-31T10:30:00.000Z') });
    await iniciarSesionYSeleccionarEmpresa(page);

    await navegarA(page, /Documentos de venta/);
    await page.getByRole('button', { name: /Emitir documento/ }).click();
    await page.getByLabel('Pedido para facturar').selectOption('321');
    const form = page.locator('.invoice-form-card');
    await expect(form.getByLabel('Fecha del documento')).toHaveValue('2027-01-01');
    await form.getByLabel('Condición de pago').selectOption('credito');

    await expect(form.getByLabel('Vencimiento cuota 1')).toHaveValue('2027-01-31');
  });
});

test('reinicia páginas de compras y servicios al cambiar el periodo de reportes', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'ventas.ver', 'compras.ver']);
  const solicitudesPeriodo = [];

  await page.route(/\/api\/reportes\/servicios(?:\?.*)?$/, async (route) => {
    const url = new URL(route.request().url());
    const pagina = Number(url.searchParams.get('pagina') || 1);
    const periodoReducido = url.searchParams.get('hasta') === '2026-12-07';
    solicitudesPeriodo.push({ tipo: 'servicios', pagina, hasta: url.searchParams.get('hasta') });
    const datos = periodoReducido
      ? pagina === 1 ? [{ entrega_id: 1, numero_entrega: 'ESV-CORTO', fecha: '2026-12-07', pedido_numero: 'PV-CORTO', servicio_id: 1, codigo_servicio: 'SRV-CORTO', servicio: 'Servicio periodo corto', simbolo_unidad: 'h', cantidad: '1.000000' }] : []
      : [{ entrega_id: pagina, numero_entrega: `ESV-PAG-${pagina}`, fecha: '2026-12-10', pedido_numero: `PV-PAG-${pagina}`, servicio_id: pagina, codigo_servicio: `SRV-PAG-${pagina}`, servicio: `Servicio pagina ${pagina}`, simbolo_unidad: 'h', cantidad: '1.000000' }];

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ reporte: {
        periodo: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
        resumen: { cantidad_entregas: periodoReducido ? 1 : 41, cantidad_lineas: periodoReducido ? 5 : 41, por_unidad: [{ simbolo_unidad: 'h', cantidad: '41.000000' }] },
        detalle: { pagina, por_pagina: 20, total: periodoReducido ? 5 : 41, datos },
      } }),
    });
  });

  await page.route(/\/api\/reportes\/compras(?:\?.*)?$/, async (route) => {
    const url = new URL(route.request().url());
    const pagina = Number(url.searchParams.get('pagina') || 1);
    const periodoReducido = url.searchParams.get('hasta') === '2026-12-07';
    solicitudesPeriodo.push({ tipo: 'compras', pagina, hasta: url.searchParams.get('hasta') });
    const datos = periodoReducido
      ? pagina === 1 ? [{ recepcion_id: 1, numero_recepcion: 'REC-CORTA', fecha: '2026-12-07', numero_orden: 'OC-CORTA', moneda: 'PEN', proveedor: 'Proveedor periodo corto', proveedor_tipo_documento: 'RUC', proveedor_numero_documento: '20123456789', almacen: 'Principal', codigo_producto: 'SKU-CORTO', producto: 'Compra periodo corto', unidad: 'und', cantidad: '1.000000', costo_unitario: '10.0000000000', costo_total: '10.0000000000' }] : []
      : [{ recepcion_id: pagina, numero_recepcion: `REC-PAG-${pagina}`, fecha: '2026-12-10', numero_orden: `OC-PAG-${pagina}`, moneda: 'PEN', proveedor: `Proveedor pagina ${pagina}`, proveedor_tipo_documento: 'RUC', proveedor_numero_documento: '20123456789', almacen: 'Principal', codigo_producto: `SKU-PAG-${pagina}`, producto: `Compra pagina ${pagina}`, unidad: 'und', cantidad: '1.000000', costo_unitario: '10.0000000000', costo_total: '10.0000000000' }];

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ reporte: {
        periodo: { desde: url.searchParams.get('desde'), hasta: url.searchParams.get('hasta') },
        por_moneda: [{ moneda: 'PEN', cantidad_recepciones: periodoReducido ? 1 : 41, importe_recibido: '10.00' }],
        detalle: { pagina, por_pagina: 20, total: periodoReducido ? 5 : 41, datos },
      } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);
  const servicios = page.locator('.report-panel').filter({ has: page.getByRole('heading', { name: 'Detalle de cumplimiento' }) });
  const compras = page.locator('.report-panel').filter({ has: page.getByRole('heading', { name: 'Detalle de recepciones' }) });

  await expect(page.getByRole('cell', { name: 'Servicio pagina 1' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Compra pagina 1' })).toBeVisible();
  await servicios.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByRole('cell', { name: 'Servicio pagina 2' })).toBeVisible();
  await compras.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByRole('cell', { name: 'Compra pagina 2' })).toBeVisible();

  await page.getByRole('textbox', { name: 'Hasta' }).fill('2026-12-07');
  await expect(page.getByRole('cell', { name: 'Servicio periodo corto' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Compra periodo corto' })).toBeVisible();
  expect(solicitudesPeriodo.some(({ tipo, pagina, hasta }) => tipo === 'servicios' && pagina === 1 && hasta === '2026-12-07')).toBe(true);
  expect(solicitudesPeriodo.some(({ tipo, pagina, hasta }) => tipo === 'compras' && pagina === 1 && hasta === '2026-12-07')).toBe(true);
});

test('antigüedad envía cartera y fecha de corte a la API', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);

  await page.getByRole('combobox', { name: 'Cartera' }).selectOption('pagar');
  await page.getByRole('textbox', { name: 'Fecha de corte' }).fill('2026-12-05');
  await page.getByRole('button', { name: 'Consultar' }).click();
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'pagar'
    && new URLSearchParams(query).get('fecha_corte') === '2026-12-05')).toBe(true);
  await expect(page.getByRole('table', { name: 'Cuentas por pagar por cuota y antigüedad' })).toBeVisible();
});

test('imprime la página visible de antigüedad y conserva el CSV de la cartera completa', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver']);
  await page.addInitScript(() => {
    window.__impresionesAntiguedad = 0;
    window.print = () => { window.__impresionesAntiguedad += 1; };
  });
  const consultas = [];
  const exportaciones = [];
  const fila = (numero) => ({
    tercero: `Cliente ${numero}`,
    cuenta_id: numero,
    cuota_id: numero * 10,
    numero_cuota: 1,
    fecha_emision: '2026-12-01',
    fecha_vencimiento: '2026-12-08',
    moneda: 'PEN',
    importe: '100.00',
    importe_aplicado: '0.00',
    saldo_pendiente: '100.00',
    tramo_antiguedad: '1_30_dias',
    dias_vencidos: 3,
  });
  await page.route('**/api/reportes/antiguedad-saldos**', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname.endsWith('/exportar')) {
      exportaciones.push(url.searchParams);
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: `tercero,saldo_pendiente\n${Array.from({ length: 26 }, (_, index) => `Cliente ${index + 1},100.00`).join('\n')}\n`,
      });
    }
    const pagina = Number(url.searchParams.get('pagina') || 1);
    consultas.push({ pagina, porPagina: Number(url.searchParams.get('por_pagina')) });
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ reporte: {
        tipo: 'cobrar',
        fecha_corte: '2026-12-11',
        paginacion: { pagina, ultima_pagina: 2, total: 26, por_pagina: 25 },
        totales_por_moneda: { PEN: { total: '2600.00', no_vencido: '0.00', '1_30_dias': '2600.00', '31_60_dias': '0.00', '61_90_dias': '0.00', mas_90_dias: '0.00' } },
        filas: pagina === 1 ? Array.from({ length: 25 }, (_, index) => fila(index + 1)) : [fila(26)],
      } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);
  await page.getByRole('combobox', { name: 'Filas por página' }).selectOption('25');
  await page.getByRole('button', { name: 'Consultar' }).click();
  await expect(page.getByText('Cliente 1', { exact: true })).toBeVisible();
  expect(consultas.at(-1)).toEqual({ pagina: 1, porPagina: 25 });

  await page.getByRole('button', { name: 'Siguiente', exact: true }).click();
  await expect(page.getByText('Cliente 26', { exact: true })).toBeVisible();
  await expect(page.getByText('Cliente 1', { exact: true })).toHaveCount(0);
  expect(consultas.at(-1)).toEqual({ pagina: 2, porPagina: 25 });

  await page.getByRole('button', { name: 'Imprimir página actual', exact: true }).click();
  expect(await page.evaluate(() => window.__impresionesAntiguedad)).toBe(1);
  await page.emulateMedia({ media: 'print' });
  const banner = page.locator('.treasury-print-banner');
  await expect(banner).toContainText('Se imprimen 1 de 26 cuotas con saldo');
  await expect(banner).toContainText('de 2.');
  await expect(banner).toContainText('El detalle impreso contiene solo la');
  await expect(page.locator('.aging-currency-card')).toContainText('PEN');
  await expect(page.getByText('Cliente 26', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Consultar', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Siguiente', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Imprimir página actual', exact: true })).toBeHidden();

  await page.emulateMedia({ media: 'screen' });
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar antigüedad CSV', exact: true }).click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toBe('antiguedad-cobrar_2026-12-11.csv');
  expect(exportaciones).toHaveLength(1);
  expect(exportaciones[0].get('tipo')).toBe('cobrar');
  expect(exportaciones[0].get('fecha_corte')).toBe('2026-12-11');
  expect(exportaciones[0].has('pagina')).toBe(false);
  expect(exportaciones[0].has('por_pagina')).toBe(false);
});

test('antigüedad selecciona y ofrece solo la cartera autorizada', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'cuentas_por_pagar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);

  const selectorCartera = page.getByRole('combobox', { name: 'Cartera' });
  await expect(selectorCartera).toHaveValue('pagar');
  await expect(selectorCartera.locator('option')).toHaveCount(1);
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'pagar')).toBe(true);
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/antiguedad-saldos'
    && new URLSearchParams(query).get('tipo') === 'cobrar')).toBe(false);
});

test('descarga antigüedad CSV solo con permiso de exportación y lectura de la cartera', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);
  await expect(page.getByText('Cliente con saldo')).toBeVisible();

  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar antigüedad CSV' }).click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toMatch(/^antiguedad-cobrar_\d{4}-\d{2}-\d{2}\.csv$/);
  expect(api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/antiguedad-saldos/exportar'
    && autorizacion === 'Bearer pat-ui-e2e'
    && new URLSearchParams(query).get('tipo') === 'cobrar')).toBe(true);
});

test('oculta la exportación de antigüedad cuando falta reportes.exportar', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'cuentas_por_cobrar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);
  await expect(page.getByText('Cliente con saldo')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Descargar antigüedad CSV' })).toHaveCount(0);
});

test('permite exportar antigüedad sin reportes.ver y no consulta el JSON de cartera', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.exportar', 'cuentas_por_cobrar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);

  await expect(page.getByText(/La consulta en pantalla requiere el permiso reportes\.ver/)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Consultar' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar antigüedad CSV' })).toBeVisible();
  await expect(page.getByRole('table')).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/antiguedad-saldos')).toBe(false);

  await page.getByRole('textbox', { name: 'Fecha de corte' }).fill('2026-12-05');
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar antigüedad CSV' }).click();
  const download = await downloadPromise;

  expect(download.suggestedFilename()).toBe('antiguedad-cobrar_2026-12-05.csv');
  expect(api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/antiguedad-saldos/exportar'
    && autorizacion === 'Bearer pat-ui-e2e'
    && new URLSearchParams(query).get('tipo') === 'cobrar'
    && new URLSearchParams(query).get('fecha_corte') === '2026-12-05')).toBe(true);
});

test('antigüedad no conserva saldos del corte anterior mientras consulta otra fecha', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver']);
  let fallarProximaConsulta = false;
  await page.route('**/api/reportes/antiguedad-saldos**', async (route) => {
    const fechaCorte = new URL(route.request().url()).searchParams.get('fecha_corte');
    if (fallarProximaConsulta) {
      fallarProximaConsulta = false;
      await new Promise((resolve) => setTimeout(resolve, 600));
      return route.fulfill({
        status: 503,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'No se pudo consultar la cartera al nuevo corte.' }),
      });
    }

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ reporte: {
        tipo: 'cobrar',
        fecha_corte: fechaCorte,
        paginacion: { pagina: 1, ultima_pagina: 1, total: 1, por_pagina: 50 },
        totales_por_moneda: { PEN: { total: '15.00', no_vencido: '15.00', '1_30_dias': '0.00', '31_60_dias': '0.00', '61_90_dias': '0.00', mas_90_dias: '0.00' } },
        filas: [{ tercero: 'Cliente del corte anterior', cuenta_id: 1, cuota_id: 2, numero_cuota: 1, fecha_emision: '2026-12-01', fecha_vencimiento: fechaCorte, moneda: 'PEN', importe: '15.00', importe_aplicado: '0.00', saldo_pendiente: '15.00', tramo_antiguedad: 'no_vencido', dias_vencidos: 0 }],
      } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antigüedad de saldos/);
  const inputFecha = page.getByRole('textbox', { name: 'Fecha de corte' });
  const fechaAnterior = await inputFecha.inputValue();
  await expect(page.locator('.aging-report-heading')).toContainText(`Corte: ${fechaAnterior}`);
  await expect(page.getByText('Cliente del corte anterior')).toBeVisible();

  const fechaNueva = new Date(`${fechaAnterior}T12:00:00`);
  fechaNueva.setDate(fechaNueva.getDate() - 1);
  const nuevoCorte = `${fechaNueva.getFullYear()}-${String(fechaNueva.getMonth() + 1).padStart(2, '0')}-${String(fechaNueva.getDate()).padStart(2, '0')}`;
  fallarProximaConsulta = true;
  await inputFecha.fill(nuevoCorte);
  await page.getByRole('button', { name: 'Consultar' }).click();

  await expect(page.getByText('Calculando saldos al corte…')).toBeVisible();
  await expect(page.getByText('Cliente del corte anterior')).toHaveCount(0);
  await expect(page.getByText('No se pudo generar la antigüedad')).toBeVisible();
  await expect(page.getByText('No se pudo consultar la cartera al nuevo corte.')).toBeVisible();
});

test('no presenta reportes ni descarga CSV con permiso general sin permisos de módulo', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await expect(enlaceNavegacionEnArbol(page, /Antigüedad de saldos/)).toHaveCount(0);
  await navegarA(page, /Reportes/);
  await expect(page.getByText('Sin módulos autorizados para reportes')).toBeVisible();
  await expect(page.getByText('Ventas despachadas')).toHaveCount(0);
  await expect(page.getByText('Inventario actual')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar ventas CSV' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar compras CSV' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar facturas confirmadas CSV' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/resumen')).toBe(true);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/ventas')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/compras')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/facturas-proveedor-confirmadas')).toBe(false);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/antiguedad-saldos')).toBe(false);
});

test('no conserva cifras del periodo anterior si falla la consulta del nuevo periodo', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'ventas.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);
  await expect(page.getByText('Ventas despachadas', { exact: true })).toBeVisible();
  await expect(page.locator('.report-metric').filter({ hasText: 'Ventas despachadas' })).toContainText('2');

  api.controlReporteVentas.fallarProximaConsulta = true;
  api.controlReporteVentas.fallarResumenProximaConsulta = true;
  await page.getByRole('textbox', { name: 'Desde' }).fill('2026-12-02');

  await expect(page.getByRole('alert')).toContainText('Reporte temporalmente no disponible.');
  await expect(page.getByRole('alert')).toContainText('El resumen temporalmente no esta disponible.');
  await expect(page.getByText('Ventas despachadas', { exact: true })).toHaveCount(0);
  expect(api.solicitudes.some(({ path, query }) => path === '/api/reportes/ventas'
    && new URLSearchParams(query).get('desde') === '2026-12-02')).toBe(true);
});

test('mantiene resumen y compras disponibles si falla el detalle de ventas y permite reintentar', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'ventas.ver', 'compras.ver', 'inventario.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  api.controlReporteVentas.fallarVentasHastaReintentar = true;
  await navegarA(page, /Reportes/);

  await expect.poll(() => api.solicitudes.some(({ path }) => path === '/api/reportes/ventas')).toBe(true);
  expect(api.controlReporteVentas.fallarVentasHastaReintentar).toBe(true);
  const aviso = page.getByRole('alert');
  await expect(aviso).toContainText('Detalle de ventas');
  await expect(page.locator('.report-metric').filter({ hasText: 'Ventas despachadas' })).toContainText('2');
  await expect(page.getByText(/Proveedor demostraci/)).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de ventas no disponible' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de compras no disponible' })).toHaveCount(0);

  api.controlReporteVentas.fallarVentasHastaReintentar = false;
  await aviso.getByRole('button', { name: 'Reintentar' }).click();
  await expect(page.getByRole('alert')).toHaveCount(0);
  await expect(page.getByRole('heading', { name: /Ventas por/ })).toBeVisible();
  await expect(page.getByText(/Proveedor demostraci/)).toBeVisible();
});

test('mantiene ventas y compras disponibles si falla el resumen general', async ({ page }) => {
  const empresaUsd = { ...empresa, codigo_moneda: 'USD' };
  const api = await interceptarApi(page, ['reportes.ver', 'ventas.ver', 'compras.ver', 'inventario.ver'], { empresas: [empresaUsd] });
  await iniciarSesionYSeleccionarEmpresa(page);
  api.controlReporteVentas.fallarResumenHastaReintentar = true;
  await navegarA(page, /Reportes/);

  const aviso = page.getByRole('alert');
  await expect(aviso).toContainText('Resumen general');
  await expect(page.getByRole('heading', { name: 'Detalle por moneda' })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'USD 150.00', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de recepciones' })).toBeVisible();
  await expect(page.getByText(/Proveedor demostraci/)).toBeVisible();
  await expect(page.getByText('Inventario actual', { exact: true })).toHaveCount(0);

  api.controlReporteVentas.fallarResumenHastaReintentar = false;
  await aviso.getByRole('button', { name: 'Reintentar' }).click();
  await expect(page.getByRole('alert')).toHaveCount(0);
  await expect(page.locator('.report-metric').filter({ hasText: 'Inventario actual' })).toBeVisible();
});

test('el dashboard no etiqueta saldos base cuando la empresa no informa su moneda', async ({ page }) => {
  const empresaSinMonedaBase = { ...empresa, codigo_moneda: null };
  await interceptarApi(page, ['caja.ver', 'bancos.ver'], { empresas: [empresaSinMonedaBase] });
  await page.route('**/api/tesoreria/saldos', (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ saldos_tesoreria: {
      cajas: [{ caja_id: 1, caja: 'Caja local', sesion_caja_id: 11, moneda: 'PEN', saldo: '20.00', saldo_moneda_base: '20.00' }],
      cuentas_bancarias: [{ cuenta_bancaria_id: 2, cuenta: 'Banco local', moneda: 'USD', saldo: '2.00', saldo_moneda_base: '8.00' }],
    } }),
  }));

  await iniciarSesionYSeleccionarEmpresa(page);

  const tarjeta = page.locator('.treasury-balance-card').first();
  await expect(tarjeta.getByTestId('tesoreria-total-PEN')).toContainText('PEN 20.00');
  await expect(tarjeta.getByTestId('tesoreria-total-USD')).toContainText('USD 2.00');
  await expect(tarjeta.getByText('Equivalente base no disponible')).toHaveCount(2);
  await expect(tarjeta).not.toContainText(/Base (null|undefined)/);
});

test('no inventa moneda base cuando falla el resumen y la empresa no la informa', async ({ page }) => {
  const empresaSinMonedaBase = { ...empresa, codigo_moneda: null };
  const api = await interceptarApi(page, ['reportes.ver', 'ventas.ver', 'inventario.ver'], { empresas: [empresaSinMonedaBase] });
  api.controlReporteVentas.fallarResumenHastaReintentar = true;
  await page.route(/\/api\/reportes\/ventas(?:\?.*)?$/, (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ reporte: {
      por_moneda: [{ moneda: 'USD', importe: '150.00', importe_moneda_base: '150.00', cantidad: '4', costo_moneda_base: '115.00', utilidad_bruta_estimada_moneda_base: '35.00' }],
      por_dia: [],
      productos_mas_vendidos: [],
    } }),
  }));

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);
  await expect.poll(() => api.solicitudes.some(({ path }) => path === '/api/reportes/resumen')).toBe(true);
  await expect(page.getByRole('alert')).toContainText('Resumen general');

  const tablaVentas = page.getByRole('table', { name: 'Ventas despachadas por moneda' });
  const fila = tablaVentas.getByRole('row').nth(1);
  await expect(fila.getByRole('cell').nth(1)).toHaveText('USD 150.00');
  await expect(fila.getByRole('cell').nth(2)).toHaveText('—');
  await expect(fila.getByRole('cell').nth(3)).toHaveText('—');
  await expect(fila.getByRole('cell').nth(4)).toHaveText('—');
  await expect(tablaVentas).not.toContainText('PEN');
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/resumen')).toBe(true);
});

test('conserva las demas secciones de reportes si falla la consulta de servicios atendidos', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'ventas.ver', 'compras.ver', 'inventario.ver'], { simularFalloServicios: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);

  const alert = page.getByRole('alert').filter({ hasText: 'Servicios atendidos: Servicios temporalmente no disponibles.' });
  await expect(alert).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de servicios no disponible' })).toBeVisible();
  await expect(page.getByText('Utilidad bruta estimada')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Costos por moneda' })).toBeVisible();
  await expect(page.getByText('No hay servicios atendidos en este periodo.')).toHaveCount(0);
});

test('conserva ventas y compras si falla el detalle de inventario', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'ventas.ver', 'compras.ver', 'inventario.ver'], { simularFalloInventario: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);

  await expect(page.getByRole('alert')).toContainText('Inventario actual');
  await expect(page.getByRole('heading', { name: 'Detalle por moneda' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de recepciones' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Detalle de existencias no disponible' })).toBeVisible();
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/ventas')).toBe(true);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/compras')).toBe(true);
});

test('consulta solo recepciones cuando el rol tiene lectura de compras', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'compras.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);
  await expect(page.getByRole('heading', { name: 'Detalle de recepciones' })).toBeVisible();
  await expect(page.getByText('Proveedor demostración')).toBeVisible();
  await expect(page.getByText('Ventas despachadas', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Inventario actual')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar compras CSV' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/compras')).toBe(true);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/ventas')).toBe(false);
});

test('oculta costos y margenes en reportes de ventas sin permiso de inventario', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'ventas.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Reportes/);
  await expect(page.getByRole('heading', { name: 'Reportes' })).toBeVisible();
  await expect(page.getByText('Ventas despachadas', { exact: true })).toBeVisible();
  await expect(page.getByRole('columnheader', { name: 'Costo base' })).toHaveCount(0);
  await expect(page.getByText('Utilidad bruta estimada', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Inventario actual')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Descargar inventario CSV' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/inventario')).toBe(false);
});

test('registra extracto, concilia coincidencia exacta aunque la fecha difiera, permite retiro y cierre', async ({ page }) => {
  const api = await interceptarApi(page, ['bancos.conciliar']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliación bancaria/);
  await expect(page.getByRole('heading', { name: 'Conciliación bancaria' })).toBeVisible({ timeout: 15_000 });
  await page.getByRole('button', { name: 'Nuevo extracto' }).click();
  await page.getByRole('searchbox', { name: 'Buscar cuenta bancaria' }).fill('Banco PEN');
  const selectorCuenta = page.getByRole('combobox', { name: 'Cuenta bancaria', exact: true });
  await expect(selectorCuenta).toBeEnabled();
  await selectorCuenta.selectOption(String(cuentaBancaria.id));
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/cuentas-bancarias'
    && new URLSearchParams(query).get('buscar') === 'Banco PEN'
    && new URLSearchParams(query).get('activo') === '1'
    && !new URLSearchParams(query).has('empresa_id'))).toBe(true);
  await page.getByLabel('Desde').fill('2026-12-07');
  await page.getByLabel('Hasta').fill('2026-12-07');
  await page.getByLabel('Saldo inicial').fill('100.00');
  await page.getByLabel('Saldo final del banco').fill('150.00');
  await page.getByLabel('Fecha de línea 1').fill('2026-12-07');
  await page.getByLabel('Importe de línea 1').fill('50.00');
  await page.getByLabel('Referencia de línea 1').fill('DEP-001');
  await page.getByLabel('Descripción de línea 1').fill('Depósito de cliente');
  await expect(page.locator('.bank-statement-balance')).toContainText('Coincide con el saldo bancario');
  await page.getByRole('button', { name: 'Registrar extracto' }).click();

  await expect(page.getByRole('heading', { name: /al/ })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Líneas del extracto bancario #78' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Buscar coincidencias para línea de extracto 781' })).toBeVisible();
  expect(api.conciliacion.body).toMatchObject({
    cuenta_bancaria_id: cuentaBancaria.id,
    fecha_desde: '2026-12-07',
    fecha_hasta: '2026-12-07',
    saldo_inicial: '100.00',
    saldo_final: '150.00',
    lineas: [{ fecha: '2026-12-07', referencia: 'DEP-001', sentido: 'ingreso', importe: '50.00' }],
  });
  expect(api.conciliacion.body.clave_idempotencia).toBeTruthy();
  expect(api.conciliacion.body.empresa_id).toBeUndefined();

  await page.getByRole('button', { name: /^Buscar coincidencias para línea de extracto/ }).click();
  await expect(page.getByText('Se exige coincidencia exacta de cuenta, moneda, sentido e importe. Verifica manualmente la fecha del movimiento.')).toBeVisible();
  await expect(page.getByText('2026-12-06', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: /^Conciliar movimiento #903 con línea de extracto 781$/ })).toBeEnabled();
  await page.getByRole('button', { name: /^Conciliar movimiento #903 con línea de extracto 781$/ }).click();
  await expect(page.getByText('Conciliado')).toBeVisible();
  expect(api.conciliacion.matchBodies[0]).toMatchObject({ movimiento_tesoreria_id: 903 });
  expect(api.conciliacion.matchBodies[0].clave_idempotencia).toBeTruthy();

  await page.getByRole('button', { name: 'Desconciliar línea de extracto 781' }).click();
  await page.getByLabel('Motivo para retirar línea 781').fill('Se vinculó a un registro incorrecto');
  await page.getByRole('button', { name: 'Confirmar desconciliación' }).click();
  await expect(page.getByText('Pendiente', { exact: true })).toBeVisible();
  expect(api.conciliacion.unmatchBodies[0]).toMatchObject({ motivo: 'Se vinculó a un registro incorrecto' });
  expect(api.conciliacion.unmatchBodies[0].clave_idempotencia).toBeTruthy();

  await page.getByRole('button', { name: /^Buscar coincidencias para línea de extracto/ }).click();
  await page.getByRole('button', { name: /^Conciliar movimiento #903 con línea de extracto 781$/ }).click();
  await expect(page.getByText('Conciliado')).toBeVisible();
  expect(api.conciliacion.matchBodies[1].clave_idempotencia).not.toBe(api.conciliacion.matchBodies[0].clave_idempotencia);
  await page.getByRole('button', { name: 'Cerrar extracto' }).first().click();
  await expect(page.getByText('Cerrado', { exact: true })).toBeVisible();

  const rutasConciliacion = api.solicitudes.filter(({ path }) => path.includes('/api/conciliaciones-bancarias/'));
  expect(rutasConciliacion.every(({ autorizacion }) => autorizacion === 'Bearer pat-ui-e2e')).toBe(true);
});

test('importa movimientos desde CSV normalizado, los permite revisar y mantiene la validación del saldo', async ({ page }) => {
  const api = await interceptarApi(page, ['bancos.conciliar']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliación bancaria/);
  await expect(page.getByRole('heading', { name: 'Conciliación bancaria' })).toBeVisible({ timeout: 15_000 });
  await page.getByRole('button', { name: 'Nuevo extracto' }).click();
  await page.getByRole('combobox', { name: 'Cuenta bancaria', exact: true }).selectOption(String(cuentaBancaria.id));
  await page.getByLabel('Desde').fill('2026-12-07');
  await page.getByLabel('Hasta').fill('2026-12-07');
  await page.getByLabel('Saldo inicial').fill('100.00');
  await page.getByLabel('Saldo final del banco').fill('140.00');
  await page.getByLabel('Archivo CSV de extracto').setInputFiles({
    name: 'extracto-normalizado.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from('sentido,importe,descripcion,fecha,referencia\r\n'
      + 'ingreso,50.00,"Depósito, cliente",2026-12-07,DEP-001\r\n'
      + 'egreso,10.00,"Pago proveedor",2026-12-07,PAG-001\r\n', 'utf8'),
  });

  await expect(page.locator('.bank-statement-csv-loaded')).toContainText('extracto-normalizado.csv');
  await expect(page.getByLabel('Descripción de línea 1')).toHaveValue('Depósito, cliente');
  await expect(page.getByLabel('Referencia de línea 2')).toHaveValue('PAG-001');
  await expect(page.locator('.bank-statement-balance')).toContainText('Coincide con el saldo bancario');

  const descargaPlantilla = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar plantilla CSV' }).click();
  expect((await descargaPlantilla).suggestedFilename()).toBe('plantilla-extracto-bancario.csv');

  await page.getByRole('button', { name: 'Registrar extracto' }).click();
  await expect(page.getByRole('heading', { name: /al/ })).toBeVisible();
  expect(api.conciliacion.body).toMatchObject({
    cuenta_bancaria_id: cuentaBancaria.id,
    fecha_desde: '2026-12-07',
    fecha_hasta: '2026-12-07',
    saldo_inicial: '100.00',
    saldo_final: '140.00',
    lineas: [
      { fecha: '2026-12-07', referencia: 'DEP-001', descripcion: 'Depósito, cliente', sentido: 'ingreso', importe: '50.00' },
      { fecha: '2026-12-07', referencia: 'PAG-001', descripcion: 'Pago proveedor', sentido: 'egreso', importe: '10.00' },
    ],
  });
  expect(api.conciliacion.body.empresa_id).toBeUndefined();
});

test('la carga inicial retrasada de extractos no oculta uno recién registrado', async ({ page }) => {
  await interceptarApi(page, ['bancos.conciliar']);
  let cargaInicialIniciada = false;
  let completarCargaInicial;
  let cargaInicialCompletada = false;
  const esperaInicial = new Promise((resolve) => { completarCargaInicial = resolve; });

  await page.route('**/api/conciliaciones-bancarias/extractos**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (url.pathname !== '/api/conciliaciones-bancarias/extractos' || solicitud.method() !== 'GET') return route.fallback();
    if (!cargaInicialIniciada) {
      cargaInicialIniciada = true;
      await esperaInicial;
      cargaInicialCompletada = true;
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extractos_bancarios: { data: [], current_page: 1, last_page: 1, total: 0 } }) });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliación bancaria/);
  await expect(page.getByRole('button', { name: 'Nuevo extracto' })).toBeEnabled();
  await expect.poll(() => cargaInicialIniciada).toBe(true);
  await page.getByRole('button', { name: 'Nuevo extracto' }).click();
  await page.getByRole('combobox', { name: 'Cuenta bancaria', exact: true }).selectOption(String(cuentaBancaria.id));
  await page.getByLabel('Desde').fill('2026-12-07');
  await page.getByLabel('Hasta').fill('2026-12-07');
  await page.getByLabel('Saldo inicial').fill('100.00');
  await page.getByLabel('Saldo final del banco').fill('150.00');
  await page.getByLabel('Fecha de línea 1').fill('2026-12-07');
  await page.getByLabel('Importe de línea 1').fill('50.00');
  await page.getByRole('button', { name: 'Registrar extracto' }).click();
  await expect(page.getByRole('heading', { name: '2026-12-07 al 2026-12-07' })).toBeVisible();

  completarCargaInicial();
  await expect.poll(() => cargaInicialCompletada).toBe(true);
  await page.getByRole('button', { name: 'Volver a extractos' }).click();
  await expect(page.getByText('#78', { exact: true })).toBeVisible();
});

test('conciliacion deja abrir el formulario sin cuentas y bloquea el registro hasta seleccionar una', async ({ page }) => {
  const api = await interceptarApi(page, ['bancos.conciliar']);
  await page.route('**/api/cuentas-bancarias**', async (route) => {
    const requestUrl = new URL(route.request().url());
    if (route.request().method() !== 'GET' || requestUrl.pathname !== '/api/cuentas-bancarias') return route.fallback();
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ cuentas_bancarias: { data: [], current_page: 1, last_page: 1, total: 0 } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliaci/);
  await page.getByRole('button', { name: 'Nuevo extracto' }).click();
  const selector = page.getByRole('combobox', { name: 'Cuenta bancaria', exact: true });
  await expect(selector).toBeEnabled();
  await expect(page.getByRole('status').filter({ hasText: 'Sin coincidencias' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Registrar extracto' })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Cancelar', exact: true })).toBeVisible();
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/conciliaciones-bancarias/extractos' && metodo === 'POST')).toBe(false);
});

test('un detalle retrasado no reemplaza el extracto que se seleccionó después', async ({ page }) => {
  await interceptarApi(page, ['bancos.conciliar']);
  let detalleAnteriorIniciado = false;
  let completarDetalleAnterior;
  let detalleAnteriorCompletado = false;
  const esperaDetalleAnterior = new Promise((resolve) => { completarDetalleAnterior = resolve; });
  const extracto = (id, fecha) => ({
    id,
    cuenta_bancaria_id: cuentaBancaria.id,
    cuenta_bancaria: cuentaBancaria,
    fecha_desde: fecha,
    fecha_hasta: fecha,
    saldo_inicial: '0.00',
    saldo_final: '0.00',
    estado: 'abierto',
    lineas: [],
  });

  await page.route('**/api/conciliaciones-bancarias/extractos**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (solicitud.method() !== 'GET') return route.fallback();
    if (url.pathname === '/api/conciliaciones-bancarias/extractos') {
      const extractos = [extracto(78, '2026-12-06'), extracto(79, '2026-12-07')];
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extractos_bancarios: { data: extractos, current_page: 1, last_page: 1, total: 2 } }) });
    }
    if (url.pathname === '/api/conciliaciones-bancarias/extractos/78') {
      detalleAnteriorIniciado = true;
      await esperaDetalleAnterior;
      detalleAnteriorCompletado = true;
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extracto_bancario: extracto(78, '2026-12-06') }) });
    }
    if (url.pathname === '/api/conciliaciones-bancarias/extractos/79') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extracto_bancario: extracto(79, '2026-12-07') }) });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliación bancaria/);
  const filaAnterior = page.getByRole('row').filter({ hasText: '2026-12-06' });
  const filaVigente = page.getByRole('row').filter({ hasText: '2026-12-07' });
  await filaAnterior.getByRole('button', { name: /^Revisar extracto/ }).click();
  await expect.poll(() => detalleAnteriorIniciado).toBe(true);
  await filaVigente.getByRole('button', { name: /^Revisar extracto/ }).click();
  await expect(page.getByRole('heading', { name: '2026-12-07 al 2026-12-07' })).toBeVisible();

  completarDetalleAnterior();
  await expect.poll(() => detalleAnteriorCompletado).toBe(true);
  await expect(page.getByRole('heading', { name: '2026-12-07 al 2026-12-07' })).toBeVisible();
  await expect(page.getByRole('heading', { name: '2026-12-06 al 2026-12-06' })).toHaveCount(0);
});

test('candidatos de un extracto anterior no aparecen en la línea vigente', async ({ page }) => {
  await interceptarApi(page, ['bancos.conciliar']);
  let candidatoAnteriorIniciado = false;
  let completarCandidatoAnterior;
  let candidatoAnteriorCompletado = false;
  const esperaCandidatoAnterior = new Promise((resolve) => { completarCandidatoAnterior = resolve; });
  const extracto = {
    id: 88,
    cuenta_bancaria_id: cuentaBancaria.id,
    cuenta_bancaria: cuentaBancaria,
    fecha_desde: '2026-12-07',
    fecha_hasta: '2026-12-07',
    saldo_inicial: '100.00',
    saldo_final: '180.00',
    estado: 'abierto',
    lineas: [
      { id: 781, fecha: '2026-12-07', referencia: 'LÍNEA ANTERIOR', sentido: 'ingreso', importe: '50.00' },
      { id: 782, fecha: '2026-12-07', referencia: 'LÍNEA VIGENTE', sentido: 'ingreso', importe: '30.00' },
    ],
  };
  const movimiento = (id, referencia, importe) => ({
    id,
    fecha: '2026-12-07',
    sentido: 'ingreso',
    importe,
    moneda: 'PEN',
    cuenta_bancaria_id: cuentaBancaria.id,
    referencia,
  });

  await page.route('**/api/conciliaciones-bancarias/extractos**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (solicitud.method() !== 'GET') return route.fallback();
    if (url.pathname === '/api/conciliaciones-bancarias/extractos') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extractos_bancarios: { data: [extracto], current_page: 1, last_page: 1, total: 1 } }) });
    }
    if (url.pathname === '/api/conciliaciones-bancarias/extractos/88') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extracto_bancario: extracto }) });
    }
    if (url.pathname === '/api/conciliaciones-bancarias/extractos/88/lineas/781/candidatos') {
      candidatoAnteriorIniciado = true;
      await esperaCandidatoAnterior;
      candidatoAnteriorCompletado = true;
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ movimientos_tesoreria: { data: [movimiento(901, 'MOVIMIENTO ANTERIOR', '50.00')], current_page: 1, last_page: 1, total: 1 } }) });
    }
    if (url.pathname === '/api/conciliaciones-bancarias/extractos/88/lineas/782/candidatos') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ movimientos_tesoreria: { data: [movimiento(902, 'MOVIMIENTO VIGENTE', '30.00')], current_page: 1, last_page: 1, total: 1 } }) });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliación bancaria/);
  await page.getByRole('button', { name: /^Revisar extracto/ }).click();
  const filaAnterior = page.getByRole('row').filter({ hasText: 'LÍNEA ANTERIOR' });
  await filaAnterior.getByRole('button', { name: /^Buscar coincidencias para línea de extracto/ }).click();
  await expect.poll(() => candidatoAnteriorIniciado).toBe(true);

  await page.getByRole('button', { name: 'Volver a extractos' }).click();
  await page.getByRole('button', { name: /^Revisar extracto/ }).click();
  const filaVigente = page.getByRole('row').filter({ hasText: 'LÍNEA VIGENTE' });
  await filaVigente.getByRole('button', { name: /^Buscar coincidencias para línea de extracto/ }).click();
  await expect(page.getByText('MOVIMIENTO VIGENTE')).toBeVisible();

  completarCandidatoAnterior();
  await expect.poll(() => candidatoAnteriorCompletado).toBe(true);
  await expect(page.getByText('MOVIMIENTO VIGENTE')).toBeVisible();
  await expect(page.getByText('MOVIMIENTO ANTERIOR')).toHaveCount(0);
});

test('permite paginar candidatos de conciliación hasta encontrar el movimiento exacto', async ({ page }) => {
  await interceptarApi(page, ['bancos.conciliar']);
  let conciliado = false;
  const movimientoExacto = {
    id: 1051,
    fecha: '2026-12-07',
    sentido: 'ingreso',
    importe: '40.00',
    moneda: 'PEN',
    cuenta_bancaria_id: cuentaBancaria.id,
    referencia: 'CANDIDATO PÁGINA 2',
  };
  const extracto = {
    id: 89,
    cuenta_bancaria_id: cuentaBancaria.id,
    cuenta_bancaria: cuentaBancaria,
    fecha_desde: '2026-12-07',
    fecha_hasta: '2026-12-07',
    saldo_inicial: '100.00',
    saldo_final: '140.00',
    estado: 'abierto',
    lineas: [{
      id: 783,
      fecha: '2026-12-07',
      referencia: 'DEPÓSITO PAGINADO',
      sentido: 'ingreso',
      importe: '40.00',
      ...(conciliado ? { conciliacion_actual: { evento: 'conciliar', movimiento_tesoreria: movimientoExacto } } : {}),
    }],
  };
  const candidatosPaginaInicial = Array.from({ length: 50 }, (_, indice) => ({
    id: 1001 + indice,
    fecha: '2026-12-07',
    sentido: 'ingreso',
    importe: '39.00',
    moneda: 'PEN',
    cuenta_bancaria_id: cuentaBancaria.id,
    referencia: `CANDIDATO PÁGINA 1 #${indice + 1}`,
  }));

  await page.route('**/api/conciliaciones-bancarias/extractos**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    const ruta = url.pathname;
    if (solicitud.method() === 'GET' && ruta === '/api/conciliaciones-bancarias/extractos') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extractos_bancarios: { data: [extracto], current_page: 1, last_page: 1, total: 1 } }) });
    }
    if (solicitud.method() === 'GET' && ruta === '/api/conciliaciones-bancarias/extractos/89') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ extracto_bancario: extracto }) });
    }
    if (ruta === '/api/conciliaciones-bancarias/extractos/89/lineas/783/candidatos' && solicitud.method() === 'GET') {
      const pagina = Number(url.searchParams.get('page'));
      const datos = pagina === 2 ? [movimientoExacto] : candidatosPaginaInicial;
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ movimientos_tesoreria: { data: datos, current_page: pagina, last_page: 2, total: 51 } }),
      });
    }
    if (ruta === '/api/conciliaciones-bancarias/extractos/89/lineas/783/conciliacion' && solicitud.method() === 'POST') {
      conciliado = true;
      extracto.lineas[0].conciliacion_actual = { evento: 'conciliar', movimiento_tesoreria: movimientoExacto };
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ conciliacion_bancaria: { evento: 'conciliar', movimiento_tesoreria_id: movimientoExacto.id } }) });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Conciliación bancaria/);
  await page.getByRole('button', { name: /^Revisar extracto/ }).click();
  const fila = page.getByRole('row').filter({ hasText: 'DEPÓSITO PAGINADO' });
  await fila.getByRole('button', { name: /^Buscar coincidencias para línea de extracto/ }).click();

  const candidatos = page.locator('.bank-candidate-list');
  await expect(candidatos.getByText('Página 1 de 2 · 51 movimientos')).toBeVisible();
  await candidatos.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByText('CANDIDATO PÁGINA 2')).toBeVisible();
  await candidatos.getByRole('button', { name: /^Conciliar movimiento/ }).click();
  await expect(fila.getByText('Conciliado')).toBeVisible();
  await expect(fila.getByRole('button', { name: /^Desconciliar línea/ })).toBeVisible();
});

test('aplica un saldo de nota de credito a una cuota pendiente del mismo cliente', async ({ page }) => {
  const api = await interceptarApi(page, ['cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'cuentas_por_cobrar.registrar_ajustes']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Cobros/);

  await expect(page.locator('.credit-balance-card').getByText('Saldos a favor de clientes', { exact: true })).toBeVisible({ timeout: 10000 });
  await expect(page.getByText('NCV-000001')).toBeVisible();
  await page.getByRole('button', { name: 'Aplicar saldo de nota de crédito NCV-000001' }).click();
  await page.locator('.credit-application-form select').selectOption('91');
  await page.getByRole('button', { name: 'Agregar' }).click();
  await expect(page.getByRole('button', { name: 'Quitar aplicación a VFV-0001, cuota 1 de nota de crédito NCV-000001' })).toBeVisible();
  await page.locator('.credit-application-line input').fill('5.00');
  await page.getByRole('button', { name: 'Confirmar aplicaciones' }).click();

  await expect(page.getByText('No hay saldos a favor disponibles')).toBeVisible();
  expect(api.creditos.aplicaciones).toHaveLength(1);
  expect(api.creditos.aplicaciones[0].aplicaciones).toEqual([{ cuenta_id: 90, cuota_id: 91, importe: '5.00' }]);
  expect('empresa_id' in api.creditos.aplicaciones[0]).toBe(false);
});

test('asocia errores 422 del documento de venta al campo que debe corregirse', async ({ page }) => {
  await interceptarApi(page, ['ventas.ver', 'ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Documentos de venta/);
  await page.getByRole('button', { name: /Emitir documento/ }).click();
  await page.getByLabel('Pedido para facturar').selectOption('321');

  const cantidadInicial = page.getByLabel('Cantidad a facturar Producto secundario');
  const cantidad = page.getByLabel('Cantidad a facturar Producto demo');
  await expect(cantidad).toBeVisible();
  await cantidad.fill('1');
  await page.getByRole('button', { name: 'Confirmar y generar CxC' }).click();

  await expect(cantidad).toHaveAttribute('aria-invalid', 'true');
  await expect(cantidadInicial).not.toHaveAttribute('aria-invalid');
  const idMensaje = await cantidad.getAttribute('aria-describedby');
  expect(idMensaje).toBeTruthy();
  await expect(page.locator(`#${idMensaje}`)).toHaveText('La cantidad no coincide con la entrega pendiente.');
});

test('invalida las cantidades de una venta anterior si falla la carga de pedidos facturables', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Documentos de venta/);

  await page.getByRole('button', { name: /Emitir documento/ }).click();
  const formulario = page.locator('.invoice-form-card');
  await formulario.getByLabel('Pedido para facturar').selectOption('321');
  await expect(formulario.getByLabel('Cantidad a facturar Producto demo')).toBeVisible();
  await formulario.getByRole('button', { name: 'Cancelar' }).click();

  api.controlCargaPedidosDocumentoVenta.fallarProximaCarga = true;
  await page.getByRole('button', { name: /Emitir documento/ }).click();
  await expect(page.getByRole('alert')).toContainText('Los pedidos disponibles para facturar no están disponibles.');
  await expect(formulario.locator('form')).toHaveCount(0);
  await expect(formulario.getByLabel('Pedido para facturar')).toHaveCount(0);
  await expect(formulario.getByRole('button', { name: 'Reintentar carga' })).toBeVisible();
  expect(api.controlCargaPedidosDocumentoVenta.fallos).toBe(1);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/ventas/321/documentos-financieros/confirmar' && metodo === 'POST')).toBe(false);

  await formulario.getByRole('button', { name: 'Reintentar carga' }).click();
  await expect(formulario.getByRole('heading', { name: 'Confirmar documento y generar CxC' })).toBeVisible();
  await expect(formulario.getByLabel('Pedido para facturar')).toHaveValue('');
  await expect(formulario.getByLabel('Cantidad a facturar Producto demo')).toHaveCount(0);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/ventas/321/documentos-financieros/confirmar' && metodo === 'POST')).toBe(false);
});

test('permite reintentar la consulta conjunta del pedido y documentos ya emitidos', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Documentos de venta/);
  await page.getByRole('button', { name: /Emitir documento/ }).click();

  const formulario = page.locator('.invoice-form-card');
  await formulario.getByLabel('Pedido para facturar').selectOption('321');
  await expect(formulario.getByLabel('Cantidad a facturar Producto demo')).toBeVisible();
  api.controlCargaDocumentosPedidoVenta.fallarProximaConsulta = true;

  await formulario.getByLabel('Pedido para facturar').selectOption('');
  await formulario.getByLabel('Pedido para facturar').selectOption('321');
  await expect(page.getByRole('alert')).toContainText('Los documentos previos del pedido no están disponibles.');
  await expect(formulario.getByLabel('Cantidad a facturar Producto demo')).toHaveCount(0);
  await expect(formulario.getByLabel('Pedido para facturar')).toHaveValue('321');
  await expect(formulario.getByRole('button', { name: 'Reintentar carga del pedido' })).toBeVisible();
  await expect(formulario.getByRole('button', { name: 'Confirmar y generar CxC' })).toHaveCount(0);
  expect(api.controlCargaDocumentosPedidoVenta.fallos).toBe(1);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/ventas/321/documentos-financieros/confirmar' && metodo === 'POST')).toBe(false);

  await formulario.getByRole('button', { name: 'Reintentar carga del pedido' }).click();
  await expect(formulario.getByLabel('Cantidad a facturar Producto demo')).toBeVisible();
  await expect(page.getByRole('alert')).toHaveCount(0);
  expect(api.solicitudes.filter(({ path, query }) => path === '/api/documentos-financieros-venta'
    && new URLSearchParams(query).has('pedido_venta_id'))).toHaveLength(3);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/ventas/321/documentos-financieros/confirmar' && metodo === 'POST')).toBe(false);
});

test('asocia errores 422 de facturas de proveedor al producto correcto después de omitir líneas vacías', async ({ page }) => {
  const api = await interceptarApi(page, [
    'compras.ver', 'compras.facturas.ver', 'compras.facturas.registrar', 'test.factura.proveedor.validation',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('button', { name: /Nueva factura/ }).click();
  await page.getByLabel('Orden de compra recibida').selectOption('501');
  await page.getByLabel('Número del comprobante').fill('FV-422');

  const primeraLinea = page.getByLabel('Cantidad a facturar Insumo inicial');
  const segundaLinea = page.getByLabel('Cantidad a facturar Insumo secundario');
  await expect(segundaLinea).toBeVisible();
  await segundaLinea.fill('1');
  await page.getByLabel('Importe de línea Insumo secundario').fill('12.00');
  await page.getByRole('button', { name: 'Guardar borrador' }).click();

  await expect(segundaLinea).toHaveAttribute('aria-invalid', 'true');
  await expect(primeraLinea).not.toHaveAttribute('aria-invalid');
  const idMensaje = await segundaLinea.getAttribute('aria-describedby');
  expect(idMensaje).toBeTruthy();
  await expect(page.locator(`#${idMensaje}`)).toHaveText('La cantidad supera lo recibido.');
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/facturas-proveedor' && metodo === 'POST')).toBe(true);
  expect(api.documentosProveedor.body.detalles).toHaveLength(1);
});

test('consolida en el formulario recepciones de órdenes del mismo proveedor', async ({ page }) => {
  const api = await interceptarApi(page, [
    'compras.ver', 'compras.facturas.ver', 'compras.facturas.registrar', 'test.factura.proveedor.validation',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('button', { name: /Nueva factura/ }).click();
  const formulario = page.locator('.invoice-form-card');
  await formulario.getByLabel('Orden de compra recibida').selectOption('501');
  await formulario.getByLabel('Orden de compra recibida').focus();
  await formulario.getByRole('checkbox', { name: 'OC-00502 · Proveedor demo' }).check();
  await formulario.getByLabel('Cantidad a facturar Insumo inicial').fill('1');
  await formulario.getByLabel('Importe de línea Insumo inicial').fill('20.00');
  await formulario.getByLabel('Cantidad a facturar Insumo parcial').fill('1');
  await formulario.getByLabel('Importe de línea Insumo parcial').fill('12.50');
  await formulario.getByLabel('Número del comprobante').fill('FV-CONSOLIDADA');
  await formulario.getByRole('button', { name: 'Guardar borrador' }).click();

  await expect(page.getByRole('alert')).toContainText('La cantidad supera lo recibido.');
  expect(api.documentosProveedor.body.ordenes_compra_ids).toEqual([501, 502]);
  expect(api.documentosProveedor.body.detalles).toHaveLength(2);
  expect(api.documentosProveedor.body.detalles.map((linea) => linea.recepcion_compra_id)).toEqual([701, 702]);
});

test('permite localizar y consolidar una orden antigua fuera de la primera página', async ({ page }) => {
  const api = await interceptarApi(page, [
    'compras.ver', 'compras.facturas.ver', 'compras.facturas.registrar', 'test.factura.proveedor.orders.search', 'test.factura.proveedor.validation',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('button', { name: /Nueva factura/ }).click();

  const formulario = page.locator('.invoice-form-card');
  await formulario.getByLabel('Orden de compra recibida').selectOption('501');
  await formulario.getByLabel('Buscar órdenes por número o proveedor').fill('OC-00999');
  const ordenAntigua = formulario.getByRole('checkbox', { name: 'OC-00999 · Proveedor demo' });
  await expect(ordenAntigua).toBeVisible();
  await ordenAntigua.check();
  await formulario.getByLabel('Cantidad a facturar Insumo inicial').fill('1');
  await formulario.getByLabel('Importe de línea Insumo inicial').fill('20.00');
  await formulario.getByLabel('Cantidad a facturar Insumo de orden antigua').fill('1');
  await formulario.getByLabel('Importe de línea Insumo de orden antigua').fill('15.00');
  await formulario.getByLabel('Número del comprobante').fill('FV-ORDEN-ANTIGUA');
  await formulario.getByRole('button', { name: 'Guardar borrador' }).click();

  await expect(page.getByRole('alert')).toContainText('La cantidad supera lo recibido.');
  expect(api.documentosProveedor.body.ordenes_compra_ids).toEqual([501, 999]);
  expect(api.documentosProveedor.body.detalles.map((linea) => linea.recepcion_compra_id)).toEqual([701, 799]);
});

test('no conserva una orden anterior ni permite guardar una factura si falla la carga inicial', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.facturas.ver', 'compras.facturas.registrar', 'compras.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');

  await page.getByRole('button', { name: /Nueva factura/ }).click();
  const formulario = page.locator('.invoice-form-card');
  await formulario.getByLabel('Orden de compra recibida').selectOption('501');
  await expect(formulario.getByLabel('Cantidad a facturar Insumo inicial')).toBeVisible();
  await formulario.getByRole('button', { name: 'Cancelar' }).click();

  api.controlCargaOrdenesFactura.fallarProximaCarga = true;
  await page.getByRole('button', { name: /Nueva factura/ }).click();
  await expect(page.getByRole('alert')).toContainText('Las órdenes recibidas no están disponibles.');
  await expect(formulario.locator('form')).toHaveCount(0);
  await expect(formulario.getByLabel('Orden de compra recibida')).toHaveCount(0);
  await expect(formulario.getByRole('button', { name: 'Reintentar carga' })).toBeVisible();
  expect(api.controlCargaOrdenesFactura.fallos).toBe(1);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/facturas-proveedor' && metodo === 'POST')).toBe(false);

  await formulario.getByRole('button', { name: 'Reintentar carga' }).click();
  await expect(formulario.getByRole('heading', { name: 'Registrar borrador' })).toBeVisible();
  await expect(formulario.getByLabel('Orden de compra recibida')).toHaveValue('');
  await expect(formulario.getByLabel('Cantidad a facturar Insumo inicial')).toHaveCount(0);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/facturas-proveedor' && metodo === 'POST')).toBe(false);
});

test('permite reintentar la carga del detalle de la orden antes de registrar una factura', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.facturas.ver', 'compras.facturas.registrar', 'compras.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('button', { name: /Nueva factura/ }).click();

  const formulario = page.locator('.invoice-form-card');
  await formulario.getByLabel('Orden de compra recibida').selectOption('501');
  await expect(formulario.getByLabel('Cantidad a facturar Insumo inicial')).toBeVisible();
  api.controlDetalleCompraFactura.fallarProximaConsulta = true;
  await formulario.getByLabel('Orden de compra recibida').selectOption('');
  await formulario.getByLabel('Orden de compra recibida').selectOption('501');

  await expect(page.getByRole('alert')).toContainText('El detalle de la orden no está disponible.');
  await expect(formulario.getByLabel('Cantidad a facturar Insumo inicial')).toHaveCount(0);
  await expect(formulario.getByRole('button', { name: 'Reintentar carga de la orden' })).toBeVisible();
  expect(api.controlDetalleCompraFactura.fallos).toBe(1);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/facturas-proveedor' && metodo === 'POST')).toBe(false);

  await formulario.getByRole('button', { name: 'Reintentar carga de la orden' }).click();
  await expect(formulario.getByLabel('Cantidad a facturar Insumo inicial')).toBeVisible();
  await expect(page.getByRole('alert')).toHaveCount(0);
  expect(api.solicitudes.filter(({ path }) => path === '/api/compras/501')).toHaveLength(3);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/facturas-proveedor' && metodo === 'POST')).toBe(false);
});

test('asocia errores 422 del cobro a su campo de importe', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos', 'test.cobro.validation',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Cobros/);
  await page.getByRole('button', { name: 'Registrar cobro' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Cliente', { exact: true }).selectOption('77');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  const importe = dialog.getByLabel('Importe total');
  await importe.fill('15.00');
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('90:91');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  const importeAplicacion = dialog.getByLabel('Importe en PEN para cuota 1');
  await dialog.getByRole('button', { name: 'Registrar cobro' }).click();

  await expect(importe).toHaveAttribute('aria-invalid', 'true');
  const idMensaje = await importe.getAttribute('aria-describedby');
  expect(idMensaje).toBeTruthy();
  await expect(dialog.locator(`#${idMensaje}`)).toHaveText('El importe excede el saldo permitido.');
  await expect(importeAplicacion).toHaveAttribute('aria-invalid', 'true');
  const idMensajeAplicacion = await importeAplicacion.getAttribute('aria-describedby');
  expect(idMensajeAplicacion).toBeTruthy();
  await expect(dialog.locator(`#${idMensajeAplicacion}`)).toHaveText('La aplicación supera el saldo de la cuota.');
  expect(api.tesoreria.cobro.importe_total).toBe('15.00');
});

test('cobros y pagos buscan clientes y proveedores más allá del primer límite local', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos',
    'caja.ver', 'caja.registrar_ingresos', 'caja.registrar_egresos', 'test.treasury.party.search',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  for (const escenario of [
    { modulo: /Cobros/, accion: 'Registrar cobro', parte: 'Cliente', termino: 'Cliente fuera del límite de 100', id: '178', endpoint: '/api/cuentas-por-cobrar', parametro: 'tercero_id' },
    { modulo: /Pagos/, accion: 'Registrar pago', parte: 'Proveedor', termino: 'Proveedor fuera del límite de 100', id: '182', endpoint: '/api/cuentas-por-pagar', parametro: 'proveedor_id' },
  ]) {
    await navegarA(page, escenario.modulo);
    await page.getByRole('button', { name: escenario.accion }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('searchbox', { name: `Buscar ${escenario.parte.toLowerCase()}` }).fill(escenario.termino);
    const selector = dialog.getByRole('combobox', { name: escenario.parte, exact: true });
    await expect(selector).toBeEnabled();
    await selector.selectOption(escenario.id);

    await expect.poll(() => api.solicitudes.some(({ path, query }) => path === escenario.endpoint
      && new URLSearchParams(query).get(escenario.parametro) === escenario.id
      && !new URLSearchParams(query).has('empresa_id'))).toBe(true);
    await dialog.getByRole('button', { name: 'Cerrar' }).click();
  }
});

test('cobros consulta cajas, sesiones, bancos y medios de pago con filtros del servidor', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros',
    'caja.ver', 'caja.registrar_ingresos', 'bancos.ver', 'bancos.registrar_movimientos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Cobros/);
  await page.getByRole('button', { name: 'Registrar cobro' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByRole('searchbox', { name: 'Buscar caja' }).fill('Caja buscada');
  const caja = dialog.getByRole('combobox', { name: 'Caja', exact: true });
  await expect(caja).toBeEnabled();
  await caja.selectOption('5');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/cajas'
    && new URLSearchParams(query).get('buscar') === 'Caja buscada'
    && new URLSearchParams(query).get('por_pagina') === '25'
    && !new URLSearchParams(query).has('empresa_id'))).toBe(true);
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/sesiones-caja'
    && new URLSearchParams(query).get('caja_id') === '5'
    && !new URLSearchParams(query).has('empresa_id'))).toBe(true);

  const sesion = dialog.getByRole('combobox', { name: 'Sesión abierta', exact: true });
  await expect(sesion).toBeEnabled();
  await sesion.selectOption('31');
  await dialog.getByRole('searchbox', { name: 'Buscar medio de pago' }).fill('Efectivo buscado');
  const medio = dialog.getByRole('combobox', { name: 'Medio de pago', exact: true });
  await expect(medio).toBeEnabled();
  await medio.selectOption('6');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/medios-pago'
    && new URLSearchParams(query).get('buscar') === 'Efectivo buscado'
    && new URLSearchParams(query).get('activo') === '1'
    && !new URLSearchParams(query).has('empresa_id'))).toBe(true);

  await dialog.getByLabel('Origen del dinero').selectOption('banco');
  await dialog.getByRole('searchbox', { name: 'Buscar cuenta bancaria' }).fill('Banco buscado');
  const banco = dialog.getByRole('combobox', { name: 'Cuenta bancaria', exact: true });
  await expect(banco).toBeEnabled();
  await banco.selectOption(String(cuentaBancaria.id));
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/cuentas-bancarias'
    && new URLSearchParams(query).get('buscar') === 'Banco buscado'
    && new URLSearchParams(query).get('activo') === '1'
    && !new URLSearchParams(query).has('empresa_id'))).toBe(true);
  await expect(dialog.getByLabel('Moneda de operación')).toBeDisabled();
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
});

test('cobros suma varias aplicaciones conservando importes mayores al entero seguro de JavaScript', async ({ page }) => {
  const importeAplicacion = '9007199254740993.01';
  const importeExacto = '9007199254740993.03';
  const api = await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos',
    'test.cobro.validation', 'test.precision.monetaria',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Cobros/);
  await page.getByRole('button', { name: 'Registrar cobro' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Cliente', { exact: true }).selectOption('77');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill(importeExacto);
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('90:91');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('90:94');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();

  await expect(dialog.locator('.application-total')).toContainText(importeExacto);
  await expect(dialog.getByLabel('Importe en PEN para cuota 1')).toHaveValue(importeAplicacion);
  await expect(dialog.getByLabel('Importe en PEN para cuota 2')).toHaveValue('0.02');
  await dialog.getByRole('button', { name: 'Registrar cobro' }).click();
  await expect.poll(() => api.tesoreria.cobro?.importe_total).toBe(importeExacto);
  expect(api.tesoreria.cobro.aplicaciones).toEqual([
    { cuenta_id: 90, cuota_id: 91, importe_operacion: importeAplicacion, importe_cuenta: importeAplicacion },
    { cuenta_id: 90, cuota_id: 94, importe_operacion: '0.02', importe_cuenta: '0.02' },
  ]);
});

test('pagos suma varias aplicaciones conservando importes mayores al entero seguro de JavaScript', async ({ page }) => {
  const importeAplicacion = '9007199254740993.01';
  const importeExacto = '9007199254740993.03';
  const api = await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'caja.ver', 'caja.registrar_egresos',
    'test.pago.validation', 'test.precision.monetaria',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Pagos/);
  await page.getByRole('button', { name: 'Registrar pago' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Proveedor', { exact: true }).selectOption('82');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill(importeExacto);
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('92:93');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('92:95');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();

  await expect(dialog.locator('.application-total')).toContainText(importeExacto);
  await expect(dialog.getByLabel('Importe en PEN para cuota 1')).toHaveValue(importeAplicacion);
  await expect(dialog.getByLabel('Importe en PEN para cuota 2')).toHaveValue('0.02');
  await dialog.getByRole('button', { name: 'Registrar pago' }).click();
  await expect.poll(() => api.tesoreria.pago?.importe_total).toBe(importeExacto);
  expect(api.tesoreria.pago.aplicaciones).toEqual([
    { cuenta_id: 92, cuota_id: 93, importe_operacion: importeAplicacion, importe_cuenta: importeAplicacion },
    { cuenta_id: 92, cuota_id: 95, importe_operacion: '0.02', importe_cuenta: '0.02' },
  ]);
});

test('pagos aplica una sola operación a varias facturas del mismo proveedor', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'caja.ver', 'caja.registrar_egresos', 'test.pago.multidoc',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Pagos/);
  await page.getByRole('button', { name: 'Registrar pago' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Proveedor', { exact: true }).selectOption('82');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill('60.00');
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('92:93');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialog.locator('.application-line:not(.application-line-heading)').nth(0).locator('input').first().fill('30.00');
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('96:97');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialog.locator('.application-line:not(.application-line-heading)').nth(1).locator('input').first().fill('30.00');
  await expect(dialog.locator('.application-total')).toContainText('60.00');

  await dialog.getByRole('button', { name: 'Registrar pago' }).click();
  await expect.poll(() => api.tesoreria.pago?.importe_total).toBe('60.00');
  expect(api.tesoreria.pago.proveedor_id).toBe(82);
  expect(api.tesoreria.pago.aplicaciones).toEqual([
    { cuenta_id: 92, cuota_id: 93, importe_operacion: '30.00', importe_cuenta: '30.00' },
    { cuenta_id: 96, cuota_id: 97, importe_operacion: '30.00', importe_cuenta: '30.00' },
  ]);
  expect(api.tesoreria.pago).not.toHaveProperty('empresa_id');
  const consultaCuentas = api.solicitudes.find(({ path, query }) => path === '/api/cuentas-por-pagar'
    && new URLSearchParams(query).get('proveedor_id') === '82');
  expect(consultaCuentas).toBeDefined();
  expect(new URLSearchParams(consultaCuentas.query).has('empresa_id')).toBe(false);
});

test('permite reintentar la carga de cuotas en el formulario de pagos', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'caja.ver', 'caja.registrar_egresos',
  ]);
  let recuperado = false;
  let intentos = 0;
  await page.route('**/api/cuentas-por-pagar**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (request.method() === 'GET' && url.pathname === '/api/cuentas-por-pagar' && url.searchParams.get('proveedor_id') === '82') {
      intentos += 1;
      if (!recuperado) return route.fulfill({
        status: 503,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Servicio de vencimientos temporalmente no disponible.' }),
      });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Pagos/);
  await page.getByRole('button', { name: 'Registrar pago' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Proveedor', { exact: true }).selectOption('82');
  const error = dialog.getByRole('alert').filter({ hasText: 'No se pudieron consultar los vencimientos' });
  await expect(error).toBeVisible();
  expect(intentos).toBeGreaterThan(0);
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill('18.00');
  const registrarPago = dialog.getByRole('button', { name: 'Registrar pago' });
  await expect(registrarPago).toBeDisabled();
  expect(api.tesoreria.pago).toBeNull();

  recuperado = true;
  await error.getByRole('button', { name: 'Reintentar' }).click();
  await expect(error).toHaveCount(0);
  const cuotas = dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago');
  await expect(cuotas.locator('option')).toHaveCount(2);
  await cuotas.selectOption('92:93');
  await expect(registrarPago).toBeEnabled();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/cuentas-por-pagar'
    && new URLSearchParams(query).get('proveedor_id') === '82'
    && !new URLSearchParams(query).has('empresa_id'))).toBe(true);
  expect(intentos).toBeGreaterThan(1);
});

test('bloquea el registro de cobros si falla la consulta de vencimientos', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos',
  ]);
  let recuperado = false;
  await page.route('**/api/cuentas-por-cobrar**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (request.method() === 'GET' && url.pathname === '/api/cuentas-por-cobrar' && url.searchParams.get('tercero_id') === '77' && !recuperado) {
      return route.fulfill({
        status: 503,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Servicio de vencimientos temporalmente no disponible.' }),
      });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Cobros/);
  await page.getByRole('button', { name: 'Registrar cobro' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Cliente', { exact: true }).selectOption('77');
  const error = dialog.getByRole('alert').filter({ hasText: 'No se pudieron consultar los vencimientos' });
  await expect(error).toBeVisible();

  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill('12.00');
  const registrarCobro = dialog.getByRole('button', { name: 'Registrar cobro' });
  await expect(registrarCobro).toBeDisabled();
  expect(api.tesoreria.cobro).toBeNull();

  recuperado = true;
  await error.getByRole('button', { name: 'Reintentar' }).click();
  await expect(error).toHaveCount(0);
  await expect(dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').locator('option')).toHaveCount(2);
  await expect(registrarCobro).toBeEnabled();
  expect(api.tesoreria.cobro).toBeNull();
});

test('cobros impide enviar aplicaciones que superan el importe recibido', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros', 'caja.ver', 'caja.registrar_ingresos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Cobros/);
  await page.getByRole('button', { name: 'Registrar cobro' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Cliente', { exact: true }).selectOption('77');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill('10.00');
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('90:91');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialog.getByRole('button', { name: 'Registrar cobro' }).click();

  await expect(dialog.getByText('La suma aplicada no puede superar el importe total recibido o pagado.')).toBeVisible();
  expect(api.tesoreria.cobro).toBeNull();
});

test('pagos impide enviar aplicaciones que superan el importe pagado', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'caja.ver', 'caja.registrar_egresos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Pagos/);
  await page.getByRole('button', { name: 'Registrar pago' }).click();

  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Proveedor', { exact: true }).selectOption('82');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill('10.00');
  await dialog.getByLabel('Cuota pendiente para aplicar al cobro o pago').selectOption('92:93');
  await dialog.getByRole('button', { name: 'Agregar aplicación' }).click();
  await dialog.getByRole('button', { name: 'Registrar pago' }).click();

  await expect(dialog.getByText('La suma aplicada no puede superar el importe total recibido o pagado.')).toBeVisible();
  expect(api.tesoreria.pago).toBeNull();
});

test('cobros descarta respuestas atrasadas de un filtro anterior', async ({ page }) => {
  const api = await interceptarApi(page, ['cuentas_por_cobrar.ver']);
  let filtroAnteriorResuelto = false;
  await page.route('**/api/cobros**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (url.pathname !== '/api/cobros' || solicitud.method() !== 'GET') return route.fallback();

    const query = url.searchParams.toString();
    api.solicitudes.push({ path: url.pathname, metodo: solicitud.method(), autorizacion: solicitud.headers().authorization, query });
    const desde = url.searchParams.get('desde');
    if (desde === '2026-12-01') {
      await new Promise((resolve) => setTimeout(resolve, 700));
      filtroAnteriorResuelto = true;
    }
    const tercero = desde === '2026-12-01' ? 'Cliente filtro anterior' : desde === '2026-12-02' ? 'Cliente filtro vigente' : 'Cliente inicial';
    const cobro = { id: desde === '2026-12-01' ? 1 : 2, fecha: '2026-12-07', moneda: 'PEN', importe_total: '15.00', saldo_no_aplicado: '0.00', cliente: { razon_social: tercero }, caja: { nombre: 'Caja PEN' }, medio_pago: { nombre: 'Efectivo' }, reversion: null };
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ cobros: { data: [cobro], current_page: 1, last_page: 1, total: 1 } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Cobros');
  await expect(page.getByText('Cliente inicial')).toBeVisible();

  const desde = page.getByRole('textbox', { name: 'Desde' });
  await desde.fill('2026-12-01');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/cobros'
    && new URLSearchParams(query).get('desde') === '2026-12-01')).toBe(true);

  await desde.fill('2026-12-02');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect(page.getByText('Cliente filtro vigente')).toBeVisible();
  await expect.poll(() => filtroAnteriorResuelto).toBe(true);
  await expect(page.getByText('Cliente filtro vigente')).toBeVisible();
  await expect(page.getByText('Cliente filtro anterior')).toHaveCount(0);
});

test('sesiones de caja descarta respuestas atrasadas de un filtro anterior', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver']);
  let filtroAnteriorResuelto = false;
  await page.route('**/api/sesiones-caja**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (url.pathname !== '/api/sesiones-caja' || solicitud.method() !== 'GET') return route.fallback();

    const query = url.searchParams.toString();
    api.solicitudes.push({ path: url.pathname, metodo: solicitud.method(), autorizacion: solicitud.headers().authorization, query });
    const desde = url.searchParams.get('desde');
    if (desde === '2026-12-01') {
      await new Promise((resolve) => setTimeout(resolve, 700));
      filtroAnteriorResuelto = true;
    }
    const codigo = desde === '2026-12-01' ? 'CAJA-FILTRO-ANTERIOR' : desde === '2026-12-02' ? 'CAJA-FILTRO-VIGENTE' : 'CAJA-INICIAL';
    const sesion = { id: codigo, caja_id: 5, caja: { codigo, nombre: codigo, moneda: 'PEN' }, estado: 'cerrada', abierta_at: '2026-12-07', usuario_apertura: { name: 'Operador' }, importe_apertura: '10.00', importe_esperado_cierre: '10.00', importe_declarado_cierre: '10.00', diferencia_cierre: '0.00' };
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ sesiones_caja: { data: [sesion], current_page: 1, last_page: 1, total: 1 } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sesiones de caja');
  await expect(page.getByText('CAJA-INICIAL')).toBeVisible();

  const desde = page.getByRole('textbox', { name: 'Desde' });
  await desde.fill('2026-12-01');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/sesiones-caja'
    && new URLSearchParams(query).get('desde') === '2026-12-01')).toBe(true);

  await desde.fill('2026-12-02');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect(page.getByText('CAJA-FILTRO-VIGENTE')).toBeVisible();
  await expect.poll(() => filtroAnteriorResuelto).toBe(true);
  await expect(page.getByText('CAJA-FILTRO-VIGENTE')).toBeVisible();
  await expect(page.getByText('CAJA-FILTRO-ANTERIOR')).toHaveCount(0);
});

test('movimientos de tesorería descarta respuestas atrasadas de un filtro anterior', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver', 'bancos.ver']);
  let filtroAnteriorResuelto = false;
  await page.route('**/api/movimientos-tesoreria**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (url.pathname !== '/api/movimientos-tesoreria' || solicitud.method() !== 'GET') return route.fallback();

    const query = url.searchParams.toString();
    api.solicitudes.push({ path: url.pathname, metodo: solicitud.method(), autorizacion: solicitud.headers().authorization, query });
    const desde = url.searchParams.get('desde');
    if (desde === '2026-12-01') {
      await new Promise((resolve) => setTimeout(resolve, 700));
      filtroAnteriorResuelto = true;
    }
    const tipo = desde === '2026-12-01' ? 'cobro filtro anterior' : desde === '2026-12-02' ? 'pago filtro vigente' : 'apertura inicial';
    const movimiento = { id: tipo, fecha: '2026-12-07', tipo, sentido: 'ingreso', caja: { nombre: 'Caja PEN' }, moneda: 'PEN', importe: '15.00', importe_moneda_base: '15.00', tipo_cambio: '1.0000000000', descripcion: `detalle de ${tipo}` };
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ movimientos_tesoreria: { data: [movimiento], current_page: 1, last_page: 1, total: 1 } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  await expect(page.getByRole('cell', { name: 'apertura inicial', exact: true })).toBeVisible();

  const desde = page.getByRole('textbox', { name: 'Desde' });
  await desde.fill('2026-12-01');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/movimientos-tesoreria'
    && new URLSearchParams(query).get('desde') === '2026-12-01')).toBe(true);

  await desde.fill('2026-12-02');
  await page.getByRole('button', { name: 'Filtrar' }).click();
  await expect(page.getByRole('cell', { name: 'pago filtro vigente', exact: true })).toBeVisible();
  await expect.poll(() => filtroAnteriorResuelto).toBe(true);
  await expect(page.getByRole('cell', { name: 'pago filtro vigente', exact: true })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'cobro filtro anterior', exact: true })).toHaveCount(0);
});

test('imprime el historial y arqueo de caja de la página visible sin acciones operativas', async ({ page }) => {
  await interceptarApi(page, ['caja.ver', 'caja.cerrar']);
  await page.addInitScript(() => {
    window.__impresiones = 0;
    window.print = () => { window.__impresiones += 1; };
  });
  await page.route('**/api/sesiones-caja**', (route) => {
    const sesiones = Array.from({ length: 25 }, (_, index) => ({
      id: index + 44,
      caja_id: 5,
      caja: { id: 5, codigo: 'CAJ-PEN', nombre: 'Caja PEN', moneda: 'PEN' },
      estado: 'abierta',
      abierta_at: '2026-12-10T09:00:00Z',
      cerrada_at: null,
      usuario_apertura: { name: 'Operador de prueba' },
      importe_apertura: index === 0 ? '100.00' : '25.00',
      importe_esperado_cierre: null,
      importe_esperado_cierre_actual: index === 0 ? '132.00' : '25.00',
      importe_declarado_cierre: null,
      diferencia_cierre: null,
    }));
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ sesiones_caja: { data: sesiones, current_page: 1, last_page: 2, per_page: 25, total: 26 } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sesiones de caja');
  await expect(page.getByRole('table', { name: 'Sesiones de caja de la empresa activa' })).toBeVisible();
  await expect(page.getByRole('cell', { name: '132.00', exact: true })).toBeVisible();
  await expect(page.getByRole('cell', { name: '100.00', exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Cerrar sesión de Caja PEN número 44', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Imprimir página actual', exact: true }).click();
  expect(await page.evaluate(() => window.__impresiones)).toBe(1);

  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.treasury-print-banner')).toBeVisible();
  await expect(page.getByText('Se imprimen 25 de 26 sesiones · Página 1 de 2.', { exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Sesiones de caja', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Filtrar', exact: true })).toBeHidden();
  await expect(page.getByRole('columnheader', { name: 'Acción', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Cerrar sesión de Caja PEN número 44', exact: true })).toBeHidden();
  await expect(page.getByRole('cell', { name: 'Operador de prueba', exact: true }).first()).toBeVisible();
});

test('consulta y exporta los movimientos completos de una sesión de caja', async ({ page }) => {
  await interceptarApi(page, ['caja.ver', 'reportes.exportar']);
  await page.addInitScript(() => {
    window.__impresionesSesion = 0;
    window.print = () => { window.__impresionesSesion += 1; };
  });
  const consultas = [];
  await page.route('**/api/sesiones-caja**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    if (url.pathname === '/api/sesiones-caja' && solicitud.method() === 'GET') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ sesiones_caja: { data: [{
          id: 44,
          caja_id: 5,
          caja: { id: 5, codigo: 'CAJ-PEN', nombre: 'Caja PEN', moneda: 'PEN' },
          estado: 'cerrada',
          abierta_at: '2026-12-10T09:00:00Z',
          cerrada_at: '2026-12-10T18:00:00Z',
          usuario_apertura: { name: 'Operador de prueba' },
          importe_apertura: '100.00',
          importe_esperado_cierre: '120.00',
          importe_declarado_cierre: '120.00',
          diferencia_cierre: '0.00',
        }], current_page: 1, last_page: 1, per_page: 25, total: 1 } }),
      });
    }
    if (url.pathname === '/api/sesiones-caja/44/movimientos/exportar' && solicitud.method() === 'GET') {
      consultas.push({ path: url.pathname, query: url.searchParams, authorization: solicitud.headers().authorization });
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        headers: { 'content-disposition': 'attachment; filename="movimientos-sesion-caja_44.csv"' },
        body: '\uFEFFfecha,tipo,sentido,moneda,importe\r\n2026-12-10,ingreso_manual,ingreso,PEN,20.00\r\n',
      });
    }
    if (url.pathname === '/api/sesiones-caja/44/movimientos' && solicitud.method() === 'GET') {
      consultas.push({ path: url.pathname, query: url.searchParams, authorization: solicitud.headers().authorization });
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ movimientos_tesoreria: {
          data: [{ id: 91, fecha: '2026-12-10T12:00:00Z', tipo: 'ingreso_manual', sentido: 'ingreso', moneda: 'PEN', importe: '20.00', tipo_cambio: '1.0000000000', importe_moneda_base: '20.00', descripcion: 'Reposición de fondo' }],
          current_page: Number(url.searchParams.get('page') || 1), last_page: 1, per_page: 25, total: 1,
        } }),
      });
    }

    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sesiones de caja');
  await page.getByRole('button', { name: 'Ver movimientos de Caja PEN número 44', exact: true }).click();
  const dialogo = page.getByRole('dialog', { name: 'Movimientos de la sesión #44' });
  await expect(dialogo).toBeVisible();
  await expect(dialogo.getByRole('table', { name: 'Movimientos de la sesión de caja #44' })).toBeVisible();
  await expect(dialogo.getByText('Reposición de fondo', { exact: true })).toBeVisible();
  await expect(dialogo.locator('.treasury-detail-grid')).toContainText('120.00 PEN');

  await dialogo.getByRole('button', { name: 'Imprimir página actual', exact: true }).click();
  expect(await page.evaluate(() => window.__impresionesSesion)).toBe(1);
  await page.emulateMedia({ media: 'print' });
  await expect(dialogo.locator('.treasury-print-banner')).toContainText('Se imprimen 1 de 1 movimientos · Página 1 de 1.');
  await expect(dialogo.getByRole('heading', { name: 'Movimientos de la sesión #44' })).toBeHidden();
  await expect(dialogo.getByRole('button', { name: 'Exportar CSV completo', exact: true })).toBeHidden();
  await expect(dialogo.getByRole('button', { name: 'Cerrar detalle', exact: true })).toBeHidden();
  await expect(dialogo.getByText('Reposición de fondo', { exact: true })).toBeVisible();
  await page.emulateMedia({ media: 'screen' });

  const descarga = page.waitForEvent('download');
  await dialogo.getByRole('button', { name: 'Exportar CSV completo', exact: true }).click();
  expect((await descarga).suggestedFilename()).toBe('movimientos_sesion_caja_44.csv');
  const consultaDetalle = consultas.find(({ path }) => path === '/api/sesiones-caja/44/movimientos');
  const consultaCsv = consultas.find(({ path }) => path === '/api/sesiones-caja/44/movimientos/exportar');
  expect(consultaDetalle?.authorization).toBe('Bearer pat-ui-e2e');
  expect(consultaDetalle?.query.get('por_pagina')).toBe('25');
  expect(consultaDetalle?.query.get('page')).toBe('1');
  expect(consultaCsv?.authorization).toBe('Bearer pat-ui-e2e');
  expect(consultaCsv?.query.size).toBe(0);
  await dialogo.getByRole('button', { name: 'Cerrar detalle', exact: true }).click();
  await expect(dialogo).toBeHidden();
});

test('el detalle de arqueo es utilizable en un viewport móvil', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await interceptarApi(page, ['caja.ver', 'reportes.exportar']);
  await page.route('**/api/sesiones-caja**', async (route) => {
    const url = new URL(route.request().url());
    if (url.pathname === '/api/sesiones-caja' && route.request().method() === 'GET') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ sesiones_caja: { data: [{
          id: 44,
          caja_id: 5,
          caja: { id: 5, codigo: 'CAJ-PEN', nombre: 'Caja PEN', moneda: 'PEN' },
          estado: 'cerrada',
          abierta_at: '2026-12-10T09:00:00Z',
          cerrada_at: '2026-12-10T18:00:00Z',
          usuario_apertura: { name: 'Operadora móvil' },
          importe_apertura: '100.00',
          importe_esperado_cierre: '120.00',
          importe_declarado_cierre: '120.00',
          diferencia_cierre: '0.00',
        }], current_page: 1, last_page: 1, per_page: 25, total: 1 } }),
      });
    }
    if (url.pathname === '/api/sesiones-caja/44/movimientos' && route.request().method() === 'GET') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ movimientos_tesoreria: {
          data: [{
            id: 91,
            fecha: '2026-12-10T12:00:00Z',
            tipo: 'ingreso_manual',
            sentido: 'ingreso',
            moneda: 'PEN',
            importe: '20.00',
            tipo_cambio: '1.0000000000',
            importe_moneda_base: '20.00',
            descripcion: 'Reposición de fondo para la jornada de ventas',
          }],
          current_page: 1,
          last_page: 1,
          per_page: 25,
          total: 1,
        } }),
      });
    }

    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sesiones de caja');
  await page.getByRole('button', { name: 'Ver movimientos de Caja PEN número 44', exact: true }).click();
  const dialogo = page.getByRole('dialog', { name: 'Movimientos de la sesión #44' });
  await expect(dialogo).toBeVisible();
  await expect(dialogo.getByText('Reposición de fondo para la jornada de ventas', { exact: true })).toBeVisible();

  const bounds = await dialogo.boundingBox();
  expect(bounds).toBeTruthy();
  expect(bounds.x).toBeGreaterThanOrEqual(0);
  expect(bounds.x + bounds.width).toBeLessThanOrEqual(375);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);

  const tabla = dialogo.locator('.table-scroll');
  const medidasTabla = await tabla.evaluate((elemento) => ({
    ancho: elemento.clientWidth,
    contenido: elemento.scrollWidth,
    overflow: getComputedStyle(elemento).overflowX,
  }));
  expect(medidasTabla.contenido).toBeGreaterThan(medidasTabla.ancho);
  expect(medidasTabla.overflow).toBe('auto');

  const cerrar = dialogo.getByRole('button', { name: 'Cerrar detalle', exact: true });
  await cerrar.scrollIntoViewIfNeeded();
  await expect(cerrar).toBeInViewport();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

test('exporta el libro de tesorería con período aplicado y sin contexto enviado por el cliente', async ({ page }) => {
  await interceptarApi(page, ['caja.ver', 'reportes.exportar']);
  const exportaciones = [];
  await page.route('**/api/reportes/tesoreria/movimientos/exportar**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    exportaciones.push({ path: url.pathname, query: url.searchParams, autorizacion: solicitud.headers().authorization });
    return route.fulfill({
      status: 200,
      contentType: 'text/csv; charset=UTF-8',
      headers: { 'content-disposition': 'attachment; filename="movimientos-tesoreria_2026-12-01_2026-12-10.csv"' },
      body: '\uFEFFfecha,tipo,sentido,origen\r\n2026-12-10,ingreso,ingreso,Caja PEN\r\n',
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  const exportar = page.getByRole('button', { name: 'Exportar movimientos', exact: true });
  await expect(exportar).toBeDisabled();

  await page.getByRole('textbox', { name: 'Desde' }).fill('2026-12-01');
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2026-12-10');
  await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
  await expect(exportar).toBeEnabled();

  const descarga = page.waitForEvent('download');
  await exportar.click();
  expect((await descarga).suggestedFilename()).toBe('movimientos-tesoreria_2026-12-01_2026-12-10.csv');
  expect(exportaciones).toHaveLength(1);
  expect(exportaciones[0].path).toBe('/api/reportes/tesoreria/movimientos/exportar');
  expect(exportaciones[0].autorizacion).toBe('Bearer pat-ui-e2e');
  expect(exportaciones[0].query.get('desde')).toBe('2026-12-01');
  expect(exportaciones[0].query.get('hasta')).toBe('2026-12-10');
  expect(exportaciones[0].query.get('origen_tipo')).toBe('caja');
  expect(exportaciones[0].query.has('empresa_id')).toBe(false);
  expect(exportaciones[0].query.has('page')).toBe(false);
  expect(exportaciones[0].query.has('por_pagina')).toBe(false);

  await page.getByRole('textbox', { name: 'Desde' }).fill('2024-01-01');
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2025-01-01');
  await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
  await expect(exportar).toBeDisabled();
  await expect(page.getByText('Aplica un período completo de hasta 366 días para exportar el libro.', { exact: true })).toBeVisible();
  expect(exportaciones).toHaveLength(1);

  await page.getByRole('textbox', { name: 'Hasta' }).fill('2024-12-31');
  await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
  await expect(exportar).toBeEnabled();
});

test('oculta la exportación del libro de tesorería sin permiso de reporte', async ({ page }) => {
  await interceptarApi(page, ['caja.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  await expect(page.getByRole('button', { name: 'Exportar movimientos', exact: true })).toHaveCount(0);
});

test('busca cajas y cuentas bancarias del libro de tesorería con filtros remotos paginados', async ({ page }) => {
  const api = await interceptarApi(page, ['caja.ver', 'bancos.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');

  const buscarCaja = page.getByRole('searchbox', { name: 'Buscar caja', exact: true });
  await buscarCaja.fill('CAJ-PEN');
  await expect.poll(() => api.solicitudes.some(({ path, query, autorizacion }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/cajas' && parametros.get('buscar') === 'CAJ-PEN'
      && parametros.get('activo') === '1' && parametros.get('por_pagina') === '25'
      && !parametros.has('empresa_id') && autorizacion === 'Bearer pat-ui-e2e';
  })).toBe(true);
  await page.getByRole('combobox', { name: 'Caja', exact: true }).selectOption('5');

  const buscarCuenta = page.getByRole('searchbox', { name: 'Buscar cuenta bancaria', exact: true });
  await buscarCuenta.fill('Cuenta BCP');
  await expect.poll(() => api.solicitudes.some(({ path, query, autorizacion }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/cuentas-bancarias' && parametros.get('buscar') === 'Cuenta BCP'
      && parametros.get('activo') === '1' && parametros.get('por_pagina') === '25'
      && !parametros.has('empresa_id') && autorizacion === 'Bearer pat-ui-e2e';
  })).toBe(true);
  await page.getByRole('combobox', { name: 'Cuenta bancaria', exact: true }).selectOption('9');
  await page.getByRole('button', { name: 'Filtrar', exact: true }).click();

  await expect.poll(() => api.solicitudes.some(({ path, query }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/movimientos-tesoreria' && parametros.get('caja_id') === '5'
      && parametros.get('cuenta_bancaria_id') === '9' && !parametros.has('empresa_id');
  })).toBe(true);
});

test('imprime solo la página visible del libro de tesorería y oculta controles', async ({ page }) => {
  await interceptarApi(page, ['caja.ver']);
  await page.addInitScript(() => {
    window.__impresiones = 0;
    window.print = () => { window.__impresiones += 1; };
  });
  await page.route('**/api/movimientos-tesoreria**', (route) => {
    const movimientos = Array.from({ length: 50 }, (_, index) => ({
      id: index + 1,
      fecha: '2026-12-10',
      tipo: 'ingreso_manual',
      sentido: 'ingreso',
      caja: { nombre: 'Caja de prueba' },
      moneda: 'PEN',
      importe: '22.00',
      importe_moneda_base: '22.00',
      tipo_cambio: '1.0000000000',
      descripcion: index === 0 ? 'Movimiento que debe imprimirse' : `Movimiento ${index + 1}`,
    }));
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ movimientos_tesoreria: { data: movimientos, current_page: 1, last_page: 2, per_page: 50, total: 51 } }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  await expect(page.getByRole('cell', { name: 'Movimiento que debe imprimirse', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Imprimir página actual', exact: true }).click();
  expect(await page.evaluate(() => window.__impresiones)).toBe(1);

  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.treasury-print-banner')).toBeVisible();
  await expect(page.getByText('Se imprimen 50 de 51 movimientos · Página 1 de 2.', { exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Movimientos de tesorería', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Filtrar', exact: true })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Imprimir página actual', exact: true })).toBeHidden();
  await expect(page.getByRole('columnheader', { name: 'Acción', exact: true })).toBeHidden();
  await expect(page.getByRole('cell', { name: 'Movimiento que debe imprimirse', exact: true })).toBeVisible();
});

test('asocia errores 422 del pago al proveedor seleccionado', async ({ page }) => {
  const api = await interceptarApi(page, [
    'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos', 'caja.ver', 'caja.registrar_egresos', 'test.pago.validation',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Pagos/);
  await page.getByRole('button', { name: 'Registrar pago' }).click();

  const dialog = page.getByRole('dialog');
  const proveedor = dialog.getByLabel('Proveedor', { exact: true });
  await proveedor.selectOption('82');
  await dialog.locator('.treasury-form-grid .form-field').nth(2).locator('select').selectOption('5');
  await dialog.getByLabel('Sesión abierta', { exact: true }).selectOption('31');
  await dialog.getByLabel('Medio de pago', { exact: true }).selectOption('6');
  await dialog.getByLabel('Importe total').fill('10.00');
  await dialog.getByRole('button', { name: 'Registrar pago' }).click();

  await expect(proveedor).toHaveAttribute('aria-invalid', 'true');
  const idMensaje = await proveedor.getAttribute('aria-describedby');
  expect(idMensaje).toBeTruthy();
  await expect(dialog.locator(`#${idMensaje}`)).toHaveText('El proveedor no está habilitado para pagos.');
  expect(api.tesoreria.pago.proveedor_id).toBe(82);
});

test('navega páginas de resultados y vuelve a la primera página al buscar', async ({ page }) => {
  const api = await interceptarApi(page, ['terceros.ver', 'test.pagination.terceros']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Clientes y proveedores');

  await expect(page.getByText('Cliente de prueba')).toBeVisible();
  const paginacion = page.getByRole('group', { name: 'Paginación de resultados' });
  await expect(paginacion).toContainText('Página 1 de 2');
  await paginacion.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByText('Cliente página 2')).toBeVisible();
  await expect(paginacion).toContainText('Página 2 de 2');
  expect(api.solicitudes.some(({ path, query }) => path === '/api/terceros' && new URLSearchParams(query).get('page') === '2')).toBe(true);

  await page.getByRole('textbox', { name: 'Buscar registros' }).fill('Cliente filtrado');
  await expect(paginacion).toContainText('Página 1 de 2');
  expect(api.solicitudes.some(({ path, query }) => path === '/api/terceros'
    && new URLSearchParams(query).get('page') === '1'
    && new URLSearchParams(query).get('buscar') === 'Cliente filtrado')).toBe(true);
});

test('una respuesta tardia de una busqueda anterior no reemplaza los resultados vigentes', async ({ page }) => {
  const api = await interceptarApi(page, ['terceros.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Clientes y proveedores');
  await expect(page.getByText('Cliente de prueba')).toBeVisible();

  api.controlTerceros.consultaDemorada = 'Cliente lento';
  const search = page.getByRole('textbox', { name: 'Buscar registros' });
  await search.fill('Cliente lento');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/terceros'
    && new URLSearchParams(query).get('buscar') === 'Cliente lento')).toBe(true);
  await search.fill('Cliente nuevo');
  await expect(page.getByText('Cliente resultado vigente')).toBeVisible();
  await page.waitForTimeout(700);
  await expect(page.getByText('Cliente resultado vigente')).toBeVisible();
  await expect(page.getByText('Cliente resultado antiguo')).toHaveCount(0);
});

test('página miembros con el metadato de paginación propio de la API', async ({ page }) => {
  const api = await interceptarApi(page, ['usuarios.roles.ver', 'test.pagination.usuarios']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Usuarios');

  await expect(page.getByText('Miembro página 1')).toBeVisible();
  const paginacion = page.getByRole('group', { name: 'Paginación de resultados' });
  await expect(paginacion).toContainText('Página 1 de 2');
  await paginacion.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByText('Miembro página 2')).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/usuarios' && new URLSearchParams(query).get('page') === '2')).toBe(true);
  await expect(page.getByRole('textbox', { name: 'Buscar registros' })).toHaveCount(0);
});

test('las acciones repetidas de membresia y roles identifican al usuario y el rol', async ({ page }) => {
  await interceptarApi(page, ['usuarios.roles.ver', 'usuarios.roles.gestionar'], { datosUsuariosAcciones: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Usuarios');

  const fila = page.getByRole('row').filter({ hasText: 'Ana Torres' });
  await expect(fila.getByRole('button', { name: 'Administrar roles de Ana Torres' })).toBeVisible();
  await expect(fila.getByRole('button', { name: 'Desactivar membresía de Ana Torres' })).toBeVisible();

  await fila.getByRole('button', { name: 'Administrar roles de Ana Torres' }).click();
  const dialogo = page.getByRole('dialog', { name: 'Roles de Ana Torres' });
  await expect(dialogo.getByRole('button', { name: 'Retirar rol Vendedor de Ana Torres' })).toBeVisible();
});

test('anuncia los errores al cargar permisos de un rol como alerta accesible', async ({ page }) => {
  await interceptarApi(page, ['roles.ver', 'roles.permisos.gestionar'], { fallarCargaPermisosRol: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Roles y permisos');

  const fila = page.getByRole('row').filter({ hasText: 'Gerente E2E' });
  await fila.getByRole('button', { name: 'Ver permisos' }).click();
  const dialogo = page.getByRole('dialog', { name: 'Gerente E2E' });
  await expect(dialogo.getByRole('alert')).toContainText('Los permisos del rol no están disponibles.');
});

test('filtra almacenes activos e inactivos usando el parámetro validado por la API', async ({ page }) => {
  const api = await interceptarApi(page, ['inventario.almacenes.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Almacenes');

  await expect(page.getByText('Almacén principal')).toBeVisible();
  await page.getByRole('combobox', { name: 'Filtrar registros por estado' }).selectOption('0');
  await expect(page.getByText('Almacén secundario')).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/almacenes' && new URLSearchParams(query).get('activo') === '0')).toBe(true);
});

test('filtra compras y ventas con estados admitidos sin mezclar los filtros entre módulos', async ({ page }) => {
  const api = await interceptarApi(page, [
    'compras.ver', 'compras.aprobar', 'compras.anular', 'compras.recibir',
    'ventas.ver', 'ventas.aprobar', 'ventas.anular', 'ventas.despachar',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Compras');
  await page.getByRole('combobox', { name: 'Filtrar compras por estado' }).selectOption('recepcion_parcial');
  await expect(page.getByText('OC-00502')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Registrar recepción de Orden OC-00502' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Ver detalle de Orden OC-00502' })).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/compras' && new URLSearchParams(query).get('estado') === 'recepcion_parcial')).toBe(true);

  await navegarA(page, 'Ventas');
  const ventasIniciales = api.solicitudes.filter(({ path }) => path === '/api/ventas');
  expect(ventasIniciales.some(({ query }) => !new URLSearchParams(query).has('estado'))).toBe(true);
  await page.getByRole('combobox', { name: 'Filtrar ventas por estado' }).selectOption('despacho_parcial');
  await expect(page.getByText('PV-000322')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Registrar despacho de Pedido PV-000322' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Ver detalle de Pedido PV-000322' })).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/ventas' && new URLSearchParams(query).get('estado') === 'despacho_parcial')).toBe(true);
});

test('mantiene la recepción disponible y permite reintentar la búsqueda remota de almacenes', async ({ page }) => {
  await interceptarApi(page, ['compras.ver', 'compras.recibir']);
  let consultarAlmacenesDelFormulario = false;
  let permitirRecuperacion = false;
  let intentosAlmacenes = 0;
  const solicitudesAlmacenes = [];
  const recepciones = [];
  await page.route('**/api/almacenes**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (!consultarAlmacenesDelFormulario || url.pathname !== '/api/almacenes' || request.method() !== 'GET') return route.fallback();
    intentosAlmacenes += 1;
    solicitudesAlmacenes.push(url.searchParams);
    if (!permitirRecuperacion) {
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Almacenes temporalmente no disponibles.' }) });
    }
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ almacenes: { data: [{ id: 1, codigo: 'PRI-01', nombre: 'Almacén principal', activo: true }], current_page: 1, last_page: 1, total: 1 } }),
    });
  });
  await page.route('**/api/compras/502/recepciones', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    recepciones.push(route.request().postDataJSON());
    return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Recepción registrada.' }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Compras');
  await page.getByLabel('Filtrar compras por estado').selectOption('recepcion_parcial');
  const trigger = page.getByRole('button', { name: 'Registrar recepción de Orden OC-00502' });
  await expect(trigger).toBeVisible();
  consultarAlmacenesDelFormulario = true;
  await trigger.click();

  const dialog = page.getByRole('dialog', { name: 'Registrar recepción' });
  await expect(dialog.getByLabel('Almacén de destino', { exact: true })).toBeDisabled();
  await expect(dialog.getByRole('alert')).toContainText('No se pudieron cargar las opciones.');
  await expect(dialog.locator('form')).toBeVisible();
  expect(recepciones).toHaveLength(0);

  permitirRecuperacion = true;
  await dialog.getByRole('button', { name: 'Reintentar' }).click();
  await expect(dialog.getByLabel('Almacén de destino', { exact: true })).toContainText('Almacén principal');
  const line = dialog.locator('.movement-line').filter({ hasText: 'Insumo parcial' });
  await line.getByRole('textbox').nth(0).fill('1.5');
  await line.getByRole('textbox').nth(1).fill('12.50');
  await dialog.getByLabel('Almacén de destino', { exact: true }).selectOption('1');
  await dialog.getByRole('button', { name: 'Registrar recepción' }).click();
  await expect(dialog.getByRole('heading', { name: /confirmada/ })).toBeVisible();
  await expect(dialog.getByRole('button', { name: /Registrar recepci/ })).toHaveCount(0);
  expect(recepciones).toHaveLength(1);
  await dialog.getByRole('button', { name: 'Cerrar', exact: true }).last().click();
  await expect(dialog).toBeHidden();
  expect(intentosAlmacenes).toBeGreaterThan(1);
  expect(recepciones).toHaveLength(1);
  expect(recepciones[0]).toMatchObject({ almacen_id: 1, detalles: [{ detalle_id: 902, cantidad: '1.5', costo_unitario: '12.50' }] });
  expect(solicitudesAlmacenes.length).toBeGreaterThan(0);
  expect(solicitudesAlmacenes.every((parametros) => {
    return parametros.get('activo') === '1'
      && Number(parametros.get('por_pagina')) <= 25
      && !parametros.has('empresa_id');
  })).toBe(true);
});

test('bloquea el cumplimiento del servicio y permite reintentar la carga del pedido', async ({ page }) => {
  await interceptarApi(page, ['ventas.ver', 'ventas.despachar', 'ventas.servicios.registrar']);
  let interceptarCargaDelDialogo = false;
  let permitirRecuperacion = false;
  let intentosEntregas = 0;
  let registros = 0;
  let cumplimientoRegistrado = false;
  let fallarLecturaPosteriorUnaVez = false;
  await page.route('**/api/ventas/322**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (!interceptarCargaDelDialogo) return route.fallback();
    if (url.pathname === '/api/ventas/322' && request.method() === 'GET') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ pedido: {
        id: 322, numero: 'PV-000322', estado: 'aprobado', detalles: [{
          id: 433, tipo_producto: 'servicio', codigo_producto: 'SRV-02', nombre_producto: 'Servicio de soporte', cantidad: '2.000000', cantidad_atendida: cumplimientoRegistrado ? '2.000000' : '0.000000',
        }],
      } }) });
    }
    if (url.pathname === '/api/ventas/322/servicios' && request.method() === 'GET') {
      intentosEntregas += 1;
      if (!permitirRecuperacion) {
        return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Historial de servicios temporalmente no disponible.' }) });
      }
      if (fallarLecturaPosteriorUnaVez) {
        fallarLecturaPosteriorUnaVez = false;
        return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'Actualización del historial temporalmente no disponible.' }) });
      }
      const entregas = cumplimientoRegistrado ? [{
        id: 801, numero: 'ESV-000801', fecha: '2026-12-14', usuario: { name: 'Jorge Campos' },
        detalles: [{ id: 802, cantidad: '2.000000', detalle_pedido: { nombre_producto: 'Servicio de soporte' } }],
      }] : [];
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ entregas_servicio: { data: entregas, current_page: 1, last_page: 1, total: entregas.length } }) });
    }
    if (url.pathname === '/api/ventas/322/servicios' && request.method() === 'POST') {
      registros += 1;
      cumplimientoRegistrado = true;
      fallarLecturaPosteriorUnaVez = true;
      return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ message: 'Cumplimiento registrado.' }) });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Ventas');
  await page.getByLabel('Filtrar ventas por estado').selectOption('despacho_parcial');
  const trigger = page.getByRole('button', { name: 'Registrar servicios de Pedido PV-000322' });
  await expect(trigger).toBeVisible();
  interceptarCargaDelDialogo = true;
  await trigger.click();

  const dialog = page.getByRole('dialog', { name: 'Pedido PV-000322' });
  await expect(dialog.getByRole('alert')).toContainText('No se pudo cargar el pedido y su historial de servicios.');
  await expect(dialog.locator('form')).toHaveCount(0);
  expect(registros).toBe(0);

  permitirRecuperacion = true;
  await dialog.getByRole('button', { name: 'Reintentar carga' }).click();
  const cantidad = dialog.getByLabel('Cantidad atendida de Servicio de soporte');
  await expect(cantidad).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Registrar cumplimiento' })).toBeEnabled();
  expect(intentosEntregas).toBeGreaterThan(1);
  expect(registros).toBe(0);

  await cantidad.fill('2');
  await dialog.getByRole('button', { name: 'Registrar cumplimiento' }).click();
  await expect(dialog.getByRole('alert')).toContainText('No se pudo cargar el pedido y su historial de servicios.');
  await expect(dialog.locator('form')).toHaveCount(0);
  expect(registros).toBe(1);

  await dialog.getByRole('button', { name: 'Reintentar carga' }).click();
  await expect(dialog.getByText('Todos los servicios de este pedido ya fueron atendidos.')).toBeVisible();
  expect(registros).toBe(1);
});

test('filtra notas de venta y vencimientos de cuentas con nombres de parámetros validados', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Notas de venta');
  await expect(page.getByText('NV-000055')).toBeVisible();
  await page.getByRole('textbox', { name: 'Fecha desde' }).fill('2026-12-01');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/notas-venta' && new URLSearchParams(query).get('desde') === '2026-12-01')).toBe(true);

  await navegarA(page, 'Cuentas por cobrar');
  await expect(page.getByText('VFV-0001')).toBeVisible();
  await page.getByRole('textbox', { name: 'Vencimiento desde' }).fill('2026-12-01');
  await page.getByRole('textbox', { name: 'Vencimiento hasta' }).fill('2026-12-31');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/cuentas-por-cobrar'
    && new URLSearchParams(query).get('vencimiento_desde') === '2026-12-01'
    && new URLSearchParams(query).get('vencimiento_hasta') === '2026-12-31')).toBe(true);

  await navegarA(page, 'Cuentas por pagar');
  await expect(page.getByText('F001-0092')).toBeVisible();
  await page.getByRole('textbox', { name: 'Vencimiento desde' }).fill('2026-12-01');
  await page.getByRole('textbox', { name: 'Vencimiento hasta' }).fill('2026-12-31');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/cuentas-por-pagar'
    && new URLSearchParams(query).get('vencimiento_desde') === '2026-12-01'
    && new URLSearchParams(query).get('vencimiento_hasta') === '2026-12-31')).toBe(true);
});

test('aplica rangos de fecha en las listas especializadas de facturas y documentos financieros', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.facturas.ver', 'ventas.documentos_financieros.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('textbox', { name: 'Fecha desde' }).fill('2026-12-01');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/facturas-proveedor'
    && new URLSearchParams(query).get('desde') === '2026-12-01')).toBe(true);

  await navegarA(page, 'Facturación');
  await page.getByRole('tab', { name: 'Documentos de venta', exact: true }).click();
  await page.getByRole('textbox', { name: 'Fecha hasta' }).fill('2026-12-31');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/documentos-financieros-venta'
    && new URLSearchParams(query).get('hasta') === '2026-12-31')).toBe(true);
});

test('pagina facturas de proveedor y delega el estado al filtro del servidor', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.facturas.ver', 'compras.facturas.registrar', 'test.facturas.pagination']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');

  await expect(page.getByText('01-F001-0001')).toBeVisible();
  await expect(page.getByRole('table', { name: 'Facturas de proveedor registradas' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Ver detalle de factura 01-F001-0001' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Editar borrador de factura 01-F001-0001' })).toBeVisible();
  const paginacion = page.getByRole('group', { name: 'Paginación de facturas' });
  await expect(paginacion).toContainText('Página 1 de 2');
  await paginacion.getByRole('button', { name: 'Siguiente' }).click();
  await expect(page.getByText('01-F001-0002')).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/facturas-proveedor' && new URLSearchParams(query).get('page') === '2')).toBe(true);

  await page.getByRole('combobox', { name: 'Filtrar facturas por estado' }).selectOption('confirmada');
  await expect(page.getByText('01-F001-0003')).toBeVisible();
  expect(api.solicitudes.some(({ path, query }) => path === '/api/facturas-proveedor'
    && new URLSearchParams(query).get('estado') === 'confirmada'
    && new URLSearchParams(query).get('page') === '1')).toBe(true);
});

test('imprime cotización, nota interna, orden de compra y pedido con advertencias correctas', async ({ page }) => {
  await interceptarApi(page, ['ventas.cotizaciones.ver', 'ventas.ver', 'compras.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  const imprimirDetalle = async (nombreBoton, advertencia) => {
    await page.evaluate(() => {
      window.__camdixPrintCalls = 0;
      window.print = () => { window.__camdixPrintCalls += 1; };
    });
    await page.getByRole('button', { name: nombreBoton }).click();
    expect(await page.evaluate(() => window.__camdixPrintCalls)).toBe(1);
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('.print-document')).toBeVisible();
    await expect(page.locator('.document-print-banner')).toContainText(advertencia);
    const controlesSoloPantalla = page.locator('.print-document .print-screen-only');
    for (let indice = 0; indice < await controlesSoloPantalla.count(); indice += 1) {
      await expect(controlesSoloPantalla.nth(indice)).toBeHidden();
    }
    const botonesDocumento = page.locator('.print-document button');
    for (let indice = 0; indice < await botonesDocumento.count(); indice += 1) {
      await expect(botonesDocumento.nth(indice)).toBeHidden();
    }
    await page.emulateMedia({ media: 'screen' });
    await page.locator('.print-document').getByLabel('Cerrar', { exact: true }).click();
  };

  await navegarA(page, 'Cotizaciones');
  await expect(page.getByText('COT-000071')).toBeVisible();
  await page.getByRole('button', { name: /Ver detalle de Cotización COT-000071/ }).click();
  await imprimirDetalle('Imprimir cotización', 'No genera una cuenta por cobrar ni sustituye un comprobante fiscal.');

  await navegarA(page, 'Notas de venta');
  await page.getByRole('button', { name: /Ver nota de venta Nota NV-000055/ }).click();
  await imprimirDetalle('Imprimir nota', 'No sustituye comprobante fiscal ni genera deuda o movimientos de inventario.');

  await navegarA(page, 'Compras');
  await page.getByRole('combobox', { name: 'Filtrar compras por estado' }).selectOption('recepcion_parcial');
  await expect(page.getByText('OC-00502')).toBeVisible();
  await page.getByRole('button', { name: /Ver detalle de Orden OC-00502/ }).click();
  await imprimirDetalle('Imprimir orden de compra', 'No es factura de proveedor, comprobante fiscal ni genera cuenta por pagar.');

  await navegarA(page, 'Ventas');
  await page.getByLabel('Filtrar ventas por estado').selectOption('despachado');
  await expect(page.getByText('PV-000321')).toBeVisible();
  await page.getByRole('button', { name: 'Ver detalle de Pedido PV-000321' }).click();
  await imprimirDetalle('Imprimir pedido', 'No es comprobante fiscal y no genera cuenta por cobrar hasta confirmar el documento financiero.');
});

test('imprime la ficha como registro interno del comprobante del proveedor', async ({ page }) => {
  await interceptarApi(page, ['compras.facturas.ver', 'test.facturas.pagination']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');
  await page.getByRole('button', { name: 'Ver detalle de factura 01-F001-0001' }).click();

  await page.evaluate(() => {
    window.__camdixPrintCalls = 0;
    window.print = () => { window.__camdixPrintCalls += 1; };
  });
  await page.getByRole('button', { name: 'Imprimir registro' }).click();
  expect(await page.evaluate(() => window.__camdixPrintCalls)).toBe(1);

  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.print-document')).toBeVisible();
  await expect(page.locator('.document-print-banner')).toContainText('No es una factura emitida por CAMDIX ERP.');
  const controlesSoloPantalla = page.locator('.print-document .print-screen-only');
  for (let indice = 0; indice < await controlesSoloPantalla.count(); indice += 1) {
    await expect(controlesSoloPantalla.nth(indice)).toBeHidden();
  }
  const botonesDocumento = page.locator('.print-document button');
  for (let indice = 0; indice < await botonesDocumento.count(); indice += 1) {
    await expect(botonesDocumento.nth(indice)).toBeHidden();
  }
  await page.emulateMedia({ media: 'screen' });
});

test('facturas de proveedor ignora una respuesta tardia de un filtro anterior', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.facturas.ver', 'test.facturas.pagination']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');
  await expect(page.getByText('01-F001-0001')).toBeVisible();

  api.documentosProveedor.retrasarBorradores = true;
  const filtroEstado = page.getByRole('combobox', { name: 'Filtrar facturas por estado' });
  await filtroEstado.selectOption('borrador');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/facturas-proveedor'
    && new URLSearchParams(query).get('estado') === 'borrador')).toBe(true);
  await filtroEstado.selectOption('confirmada');

  await expect(page.getByText('01-F001-0003')).toBeVisible();
  await page.waitForTimeout(700);
  await expect(page.getByText('01-F001-0003')).toBeVisible();
  await expect(page.getByText('01-F001-ANTIGUO')).toHaveCount(0);
});

test('anula un borrador de factura de proveedor con motivo e idempotencia desde la interfaz', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.facturas.ver', 'compras.facturas.anular', 'test.facturas.anular']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturas de proveedor');

  const fila = page.getByRole('row').filter({ hasText: 'ANUL-0001' });
  await expect(fila).toBeVisible();
  await fila.getByRole('button', { name: 'Anular borrador de factura 01-F001-ANUL-0001' }).click();
  const dialogo = page.getByRole('dialog', { name: 'Anular borrador de factura' });
  await dialogo.getByLabel('Motivo').fill('Borrador reemplazado por el proveedor.');
  await dialogo.getByRole('button', { name: 'Confirmar anulaci\u00f3n' }).click();

  await expect.poll(() => api.documentosProveedor.anulacion).not.toBeNull();
  expect(api.documentosProveedor.anulacion.motivo).toBe('Borrador reemplazado por el proveedor.');
  expect(api.documentosProveedor.anulacion.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(api.documentosProveedor.anulacion).not.toHaveProperty('empresa_id');
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/facturas-proveedor/44/anular' && metodo === 'POST')).toBe(true);
});

test('prepara una transferencia entre PEN y USD con importe y tipo de cambio del destino', async ({ page }) => {
  const api = await interceptarApi(page, [
    'caja.ver', 'caja.registrar_ingresos', 'caja.registrar_egresos',
    'bancos.ver', 'bancos.registrar_movimientos',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Movimientos de tesorería');
  await page.getByRole('button', { name: 'Transferir' }).click();

  const dialog = page.getByRole('dialog');
  const buscarCaja = dialog.getByRole('searchbox', { name: 'Buscar caja de origen', exact: true });
  await buscarCaja.fill('CAJ-PEN');
  await expect.poll(() => api.solicitudes.some(({ path, query, autorizacion }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/cajas' && parametros.get('buscar') === 'CAJ-PEN'
      && parametros.get('por_pagina') === '25' && !parametros.has('empresa_id')
      && autorizacion === 'Bearer pat-ui-e2e';
  })).toBe(true);
  await dialog.getByRole('combobox', { name: 'Caja de origen', exact: true }).selectOption('5');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/sesiones-caja' && parametros.get('estado') === 'abierta'
      && parametros.get('caja_id') === '5' && parametros.get('por_pagina') === '25'
      && !parametros.has('empresa_id');
  })).toBe(true);
  await dialog.getByRole('combobox', { name: 'Sesión de origen', exact: true }).selectOption('31');
  const buscarCuenta = dialog.getByRole('searchbox', { name: 'Buscar cuenta bancaria de destino', exact: true });
  await buscarCuenta.fill('Cuenta BCP USD');
  await expect.poll(() => api.solicitudes.some(({ path, query, autorizacion }) => {
    const parametros = new URLSearchParams(query);
    return path === '/api/cuentas-bancarias' && parametros.get('buscar') === 'Cuenta BCP USD'
      && parametros.get('por_pagina') === '25' && !parametros.has('empresa_id')
      && autorizacion === 'Bearer pat-ui-e2e';
  })).toBe(true);
  await dialog.getByRole('combobox', { name: 'Cuenta bancaria de destino', exact: true }).selectOption(String(cuentaBancariaUsd.id));
  await dialog.getByLabel('Tipo de cambio (PEN a PEN)').fill('1');
  await dialog.getByRole('textbox', { name: 'Importe *', exact: true }).fill('375.00');
  await dialog.getByLabel('Tipo de cambio (USD a PEN)').fill('3.70');
  await dialog.getByRole('textbox', { name: 'Importe recibido en USD *', exact: true }).fill('100.00');
  await dialog.getByRole('button', { name: 'Confirmar transferencia' }).click();

  await expect(dialog).toHaveCount(0);
  expect(api.tesoreria.transferencia).toMatchObject({
    origen_tipo: 'caja',
    caja_origen_id: 5,
    sesion_caja_origen_id: 31,
    destino_tipo: 'banco',
    cuenta_bancaria_destino_id: cuentaBancariaUsd.id,
    tipo_cambio: '1',
    importe: '375.00',
    tipo_cambio_destino: '3.70',
    importe_destino: '100.00',
  });
  expect('empresa_id' in api.tesoreria.transferencia).toBe(false);
});

test('consulta la preparacion electronica sin emitir ni duplicar la cuenta por cobrar', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.documentos_financieros.ver']);

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturación');
  await page.getByRole('tab', { name: 'Documentos de venta', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Documentos financieros (no fiscales)' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Documentos de venta comerciales no fiscales' })).toBeVisible();
  await page.getByRole('button', { name: 'Ver detalle del documento de venta DFV-000321' }).click();
  await expect(page.getByRole('table', { name: 'Artículos del documento comercial de venta' })).toBeVisible();
  await page.evaluate(() => {
    window.__camdixPrintCalls = 0;
    window.print = () => { window.__camdixPrintCalls += 1; };
  });
  await page.getByRole('button', { name: 'Imprimir documento' }).click();
  expect(await page.evaluate(() => window.__camdixPrintCalls)).toBe(1);

  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.print-document')).toBeVisible();
  await expect(page.locator('.document-print-banner')).toContainText('No es factura, boleta ni comprobante fiscal.');
  const controlesSoloPantalla = page.locator('.print-document .print-screen-only');
  for (let indice = 0; indice < await controlesSoloPantalla.count(); indice += 1) {
    await expect(controlesSoloPantalla.nth(indice)).toBeHidden();
  }
  const botonesDocumento = page.locator('.print-document button');
  for (let indice = 0; indice < await botonesDocumento.count(); indice += 1) {
    await expect(botonesDocumento.nth(indice)).toBeHidden();
  }
  await page.emulateMedia({ media: 'screen' });

  await page.getByRole('button', { name: /Revisar preparaci/ }).click();

  await expect(page.getByText(/Solo lectura · sin emisi/)).toBeVisible();
  await expect(page.getByText('Falta definir una serie fiscal.')).toBeVisible();
  await expect(page.getByText('El Catálogo SUNAT 03 aplicable no está versionado ni verificado.')).toBeVisible();
  await expect(page.getByText(/obligaci.n existente: 654/)).toBeVisible();
  await page.getByLabel('Archivo XML para validar').setInputFiles({
    name: 'invoice.xml',
    mimeType: 'application/xml',
    buffer: Buffer.from('<Invoice/>'),
  });
  await page.getByRole('button', { name: 'Validar XML localmente' }).click();
  await expect(page.getByText('Estructura UBL 2.1 válida')).toBeVisible();
  await expect(page.getByText(/Invoice · esquema local del paquete SUNAT SFS 2.8/)).toBeVisible();
  await expect(page.getByText(/emisión fiscal: no habilitada · XML persistido: no/)).toBeVisible();

  for (const documento of [
    { nombre: 'creditnote.xml', xml: '<CreditNote/>', esquema: /CreditNote · XSD normativo local OASIS/ },
    { nombre: 'debitnote.xml', xml: '<DebitNote/>', esquema: /DebitNote · XSD normativo local OASIS/ },
  ]) {
    await page.getByLabel('Archivo XML para validar').setInputFiles({
      name: documento.nombre,
      mimeType: 'application/xml',
      buffer: Buffer.from(documento.xml),
    });
    await page.getByRole('button', { name: 'Validar XML localmente' }).click();
    await expect(page.getByText(documento.esquema)).toBeVisible();
    await expect(page.getByText(/emisión fiscal: no habilitada · XML persistido: no/)).toBeVisible();
  }
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/documentos-financieros-venta/321/preparacion-electronica' && metodo === 'GET')).toBe(true);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/documentos-financieros-venta/321/preparacion-electronica/validar-xml' && metodo === 'POST')).toBe(true);
  expect(api.solicitudes.some(({ path, metodo }) => path.includes('/preparacion-electronica') && metodo !== 'GET' && !path.endsWith('/validar-xml'))).toBe(false);
});

test('envia XML ficticio al panel opcional de SUNAT Beta y lo identifica como prueba no fiscal', async ({ page }) => {
  await interceptarApi(page, ['ventas.documentos_financieros.ver', 'ventas.documentos_financieros.confirmar']);
  const solicitudesBeta = [];
  await page.route('**/api/documentos-financieros-venta/321/preparacion-electronica', async (route) => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({
      preparacion: {
        modo: 'solo_lectura',
        emision_fiscal_habilitada: false,
        validacion_sunat_beta_habilitada: true,
        estandar_referencial: 'UBL 2.1',
        fuente_financiera: { documento_id: 321, naturaleza: 'comercial_no_fiscal', cuenta_por_cobrar_id: 654 },
        bloqueos: [],
      },
    }),
  }));
  await page.route('**/api/documentos-financieros-venta/321/validacion-sunat-beta', async (route) => {
    solicitudesBeta.push(route.request().method());
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        validacion_beta: {
          modo: 'sunat_beta_estructural',
          es_prueba_beta: true,
          emision_fiscal_habilitada: false,
          xml_persistido: false,
          cdr_fiscal: false,
          resultado: 'aceptado_en_beta',
          codigo_respuesta: '0',
          descripcion: 'Prueba estructural recibida.',
        },
      }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Facturación');
  await page.getByRole('tab', { name: 'Documentos de venta', exact: true }).click();
  await page.getByRole('button', { name: 'Ver detalle del documento de venta DFV-000321' }).click();
  await page.getByRole('button', { name: /Revisar preparaci/ }).click();
  await expect(page.getByRole('heading', { name: 'Validar XML en SUNAT Beta' })).toBeVisible();
  await page.getByLabel('XML UBL de prueba (máximo 5 MB)').setInputFiles({
    name: 'prueba-ficticia.xml',
    mimeType: 'application/xml',
    buffer: Buffer.from('<Invoice/>'),
  });
  await page.getByRole('button', { name: 'Enviar XML de prueba' }).click();

  await expect(page.locator('.sunat-beta-result')).toContainText('Prueba Beta');
  await expect(page.locator('.sunat-beta-result')).toContainText('emisión fiscal deshabilitada');
  expect(solicitudesBeta).toEqual(['POST']);
});

test('administra parámetros generales con permisos y API de empresa activa', async ({ page }) => {
  const api = await interceptarApi(page, ['configuracion.ver', 'configuracion.gestionar']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Configuración');

  await expect(page.getByText(/Par.metros generales/).first()).toBeVisible();
  await expect(page.getByText('zona_horaria')).toBeVisible();
  await expect(page.getByRole('table', { name: 'Parámetros generales de la empresa activa' })).toBeVisible();
  await page.getByRole('button', { name: 'Editar parámetro zona_horaria' }).click();
  await page.locator('#configuracion-valor').fill('America/Lima');
  const guardarZonaHoraria = page.waitForResponse((response) => response.request().method() === 'PUT'
    && new URL(response.url()).pathname === '/api/configuracion/zona_horaria');
  await page.getByRole('button', { name: /Guardar par.metro/ }).click();
  expect((await guardarZonaHoraria).status()).toBe(200);
  await expect(page.getByRole('cell', { name: 'America/Lima' })).toBeVisible();
  expect(api.parametrosConfiguracion.escrituras[0]).toEqual({ clave: 'zona_horaria', tipo: 'texto', valor: 'America/Lima' });

  await page.getByRole('button', { name: /Nuevo par.metro/ }).click();
  await page.getByLabel('Clave').fill('avisar_stock_bajo');
  await page.getByLabel('Tipo de valor').selectOption('booleano');
  await page.locator('#configuracion-valor').selectOption('true');
  const guardarAvisoStock = page.waitForResponse((response) => response.request().method() === 'PUT'
    && new URL(response.url()).pathname === '/api/configuracion/avisar_stock_bajo');
  await page.getByRole('button', { name: /Guardar par.metro/ }).click();
  expect((await guardarAvisoStock).status()).toBe(200);
  await expect(page.getByRole('cell', { name: 'avisar_stock_bajo', exact: true })).toBeVisible();
  expect(api.parametrosConfiguracion.escrituras[1]).toEqual({ clave: 'avisar_stock_bajo', tipo: 'booleano', valor: true });

  page.once('dialog', (dialog) => dialog.accept());
  const parametro = page.locator('tr').filter({ hasText: 'avisar_stock_bajo' });
  await parametro.getByRole('button', { name: 'Eliminar parámetro avisar_stock_bajo' }).click();
  await expect(parametro).toHaveCount(0);
  expect(api.parametrosConfiguracion.eliminaciones).toEqual(['avisar_stock_bajo']);
  expect(api.solicitudes.filter(({ path }) => path.startsWith('/api/configuracion/')).every(({ autorizacion }) => autorizacion === 'Bearer pat-ui-e2e')).toBe(true);
});

test('permite reintentar la consulta fallida del perfil de la empresa activa', async ({ page }) => {
  const api = await interceptarApi(page, ['empresas.ver', 'empresas.editar'], { simularFalloPerfilEmpresaHastaReintentar: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Perfil de empresa');

  await expect(page.getByRole('heading', { name: 'Perfil de empresa' })).toBeVisible();
  await expect(page.getByRole('alert')).toContainText('Perfil temporalmente no disponible.');
  await expect(page.getByRole('button', { name: 'Guardar cambios' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Reintentar carga' })).toBeEnabled();
  expect(api.controlPerfilEmpresa.fallos).toBeGreaterThan(0);

  api.controlPerfilEmpresa.permitirRecuperacion = true;
  await page.getByRole('button', { name: 'Reintentar carga' }).click();
  await expect(page.getByLabel('Razón social')).toHaveValue('Empresa Demo S.A.C.');
  await expect(page.getByRole('button', { name: 'Guardar cambios' })).toBeEnabled();
  expect(api.controlPerfilEmpresa.intentosCarga).toBeGreaterThan(api.controlPerfilEmpresa.fallos);
});

test('bloquea la edición del catálogo tributario hasta cargarlo y permite reintentar', async ({ page }) => {
  const api = await interceptarApi(page, ['configuracion.ver', 'configuracion.gestionar'], { simularFalloAfectacionesTributariasHastaReintentar: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Configuración');
  await expect(page.getByRole('heading', { name: 'Afectaciones tributarias' })).toBeVisible();
  expect(api.controlAfectacionesTributarias.fallos).toBeGreaterThan(0);
  await expect(page.getByRole('alert')).toContainText('No puedes editarlo hasta completar la carga.');
  await expect(page.getByRole('button', { name: 'Agregar código' })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Guardar afectaciones' })).toHaveCount(0);
  expect(api.controlAfectacionesTributarias.escrituras).toBe(0);

  api.controlAfectacionesTributarias.permitirRecuperacion = true;
  await page.getByRole('button', { name: 'Reintentar carga' }).click();
  await expect(page.getByLabel('Código de afectación')).toHaveValue('1001');
  await expect(page.getByRole('button', { name: 'Agregar código' })).toBeEnabled();
  await expect(page.getByRole('button', { name: 'Guardar afectaciones' })).toBeEnabled();
  expect(api.controlAfectacionesTributarias.intentosCarga).toBeGreaterThan(api.controlAfectacionesTributarias.fallos);
  expect(api.controlAfectacionesTributarias.escrituras).toBe(0);
});

test('permite consultar parámetros sin mostrar controles de modificación', async ({ page }) => {
  await interceptarApi(page, ['configuracion.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Configuración');

  await expect(page.getByText('zona_horaria')).toBeVisible();
  await expect(page.getByRole('button', { name: /Nuevo par.metro/ })).toHaveCount(0);
  await expect(page.getByRole('button', { name: /Editar parámetro/ })).toHaveCount(0);
  await expect(page.getByRole('button', { name: /Eliminar parámetro/ })).toHaveCount(0);
  await expect(page.getByText(/No guardes contrase.as, tokens ni claves secretas/)).toBeVisible();
});

test('una respuesta tardia de permisos del PAT anterior no reemplaza la sesion nueva', async ({ page }) => {
  const empresaActivaPorToken = new Map();
  let intentosPermisosA = 0;
  let loginCount = 0;
  let notificarPermisoAIniciado;
  let liberarPermisoA;
  let notificarPermisoARespondido;
  const permisoAIniciado = new Promise((resolve) => { notificarPermisoAIniciado = resolve; });
  const permisoAEnEspera = new Promise((resolve) => { liberarPermisoA = resolve; });
  const permisoARespondido = new Promise((resolve) => { notificarPermisoARespondido = resolve; });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const metodo = request.method();
    const token = request.headers().authorization?.replace(/^Bearer /, '');
    const responder = (status, body) => route.fulfill({
      status,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/login' && metodo === 'POST') {
      loginCount += 1;
      return responder(200, { token: loginCount === 1 ? 'pat-sesion-anterior' : 'pat-sesion-nueva' });
    }
    if (path === '/api/auth/me') {
      const user = token === 'pat-sesion-nueva'
        ? { id: 42, name: 'Ana Campos', email: 'ana@example.test' }
        : usuario;
      return responder(200, { user });
    }
    if (path === '/api/empresas') return responder(200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && metodo === 'GET') {
      const activa = empresaActivaPorToken.get(token);
      return activa
        ? responder(200, { empresa: activa })
        : responder(409, { message: 'Selecciona una empresa para continuar.' });
    }
    if (path === '/api/empresa-activa' && metodo === 'PUT') {
      const body = request.postDataJSON();
      const seleccionada = Number(body.empresa_id) === Number(empresa.id) ? empresa : null;
      if (seleccionada) empresaActivaPorToken.set(token, seleccionada);
      return seleccionada
        ? responder(200, { empresa: seleccionada })
        : responder(404, { message: 'Empresa no disponible.' });
    }
    if (path === '/api/permisos/efectivos') {
      if (token === 'pat-sesion-anterior') {
        intentosPermisosA += 1;
        if (intentosPermisosA === 1) return responder(503, { message: 'Servicio temporalmente no disponible.' });
        notificarPermisoAIniciado();
        await permisoAEnEspera;
        const response = await responder(200, { empresa_id: empresa.id, permisos: ['productos.ver'] });
        notificarPermisoARespondido();
        return response;
      }
      return responder(200, { empresa_id: empresa.id, permisos: ['terceros.ver'] });
    }
    if (path === '/api/auth/logout' && token === 'pat-sesion-anterior') {
      return responder(401, { message: 'Token vencido.' });
    }

    return responder(200, {});
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  const avisoPermisos = page.getByRole('alert').filter({ hasText: 'No se pudieron cargar los permisos' });
  await avisoPermisos.getByRole('button', { name: 'Reintentar' }).click();
  await permisoAIniciado;

  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await page.locator('input[type="email"]').fill('ana@example.test');
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();

  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  await page.getByRole('button', { name: /Empresa Demo/ }).click();
  await expect(page.getByRole('heading', { name: /Hola, Ana/ })).toBeVisible();
  await expect(await mostrarEnlaceNavegacion(page, /Clientes y proveedores/)).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);

  liberarPermisoA();
  await permisoARespondido;
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  await expect(await mostrarEnlaceNavegacion(page, /Clientes y proveedores/)).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);
});

test('una lista empresarial pendiente no filtra datos al usuario de una sesion nueva', async ({ page }) => {
  const empresaActivaPorToken = new Map();
  let loginCount = 0;
  let notificarListaAIniciada;
  let liberarListaA;
  let notificarListaARespondida;
  const listaAIniciada = new Promise((resolve) => { notificarListaAIniciada = resolve; });
  const listaAEnEspera = new Promise((resolve) => { liberarListaA = resolve; });
  const listaARespondida = new Promise((resolve) => { notificarListaARespondida = resolve; });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const metodo = request.method();
    const token = request.headers().authorization?.replace(/^Bearer /, '');
    const responder = (status, body) => route.fulfill({
      status,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/login' && metodo === 'POST') {
      loginCount += 1;
      return responder(200, { token: loginCount === 1 ? 'pat-lista-anterior' : 'pat-lista-nueva' });
    }
    if (path === '/api/auth/me') {
      const user = token === 'pat-lista-nueva'
        ? { id: 42, name: 'Ana Campos', email: 'ana@example.test' }
        : usuario;
      return responder(200, { user });
    }
    if (path === '/api/empresas') return responder(200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && metodo === 'GET') {
      const activa = empresaActivaPorToken.get(token);
      return activa
        ? responder(200, { empresa: activa })
        : responder(409, { message: 'Selecciona una empresa para continuar.' });
    }
    if (path === '/api/empresa-activa' && metodo === 'PUT') {
      const body = request.postDataJSON();
      if (Number(body.empresa_id) !== Number(empresa.id)) return responder(404, { message: 'Empresa no disponible.' });
      empresaActivaPorToken.set(token, empresa);
      return responder(200, { empresa });
    }
    if (path === '/api/permisos/efectivos') {
      const permisos = token === 'pat-lista-nueva' ? ['productos.ver'] : ['terceros.ver', 'productos.ver'];
      return responder(200, { empresa_id: empresa.id, permisos });
    }
    if (path === '/api/terceros' && metodo === 'GET'
      && token === 'pat-lista-anterior' && url.searchParams.get('por_pagina') !== '1') {
      notificarListaAIniciada();
      await listaAEnEspera;
      const response = await responder(200, {
        terceros: [{ id: 987, razon_social: 'Dato de la sesion anterior', numero_documento: '20999999999', tipo: 'cliente', activo: true }],
      });
      notificarListaARespondida();
      return response;
    }
    if (path === '/api/auth/logout' && token === 'pat-lista-anterior') {
      return responder(401, { message: 'Token vencido.' });
    }

    return responder(200, {});
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Clientes y proveedores/);
  await listaAIniciada;

  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await page.locator('input[type="email"]').fill('ana@example.test');
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();

  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  await page.getByRole('button', { name: /Empresa Demo/ }).click();
  await expect(page.getByRole('heading', { name: /Hola, Ana/ })).toBeVisible();
  await expect(await mostrarEnlaceNavegacion(page, /Productos y servicios/)).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Clientes y proveedores/)).toHaveCount(0);

  liberarListaA();
  await listaARespondida;
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  await expect(page.getByText('Dato de la sesion anterior')).toHaveCount(0);
  await expect(page.getByRole('heading', { name: /Hola, Ana/ })).toBeVisible();
});

test('una operacion pendiente no muestra avisos de la sesion anterior a otro usuario', async ({ page }) => {
  const empresaActivaPorToken = new Map();
  let loginCount = 0;
  let notificarAltaIniciada;
  let liberarAlta;
  let notificarAltaRespondida;
  const altaIniciada = new Promise((resolve) => { notificarAltaIniciada = resolve; });
  const altaEnEspera = new Promise((resolve) => { liberarAlta = resolve; });
  const altaRespondida = new Promise((resolve) => { notificarAltaRespondida = resolve; });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const metodo = request.method();
    const token = request.headers().authorization?.replace(/^Bearer /, '');
    const responder = (status, body) => route.fulfill({
      status,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/login' && metodo === 'POST') {
      loginCount += 1;
      return responder(200, { token: loginCount === 1 ? 'pat-operacion-anterior' : 'pat-operacion-nueva' });
    }
    if (path === '/api/auth/me') {
      const user = token === 'pat-operacion-nueva'
        ? { id: 42, name: 'Ana Campos', email: 'ana@example.test' }
        : usuario;
      return responder(200, { user });
    }
    if (path === '/api/empresas') return responder(200, { empresas: [empresa] });
    if (path === '/api/empresa-activa' && metodo === 'GET') {
      const activa = empresaActivaPorToken.get(token);
      return activa
        ? responder(200, { empresa: activa })
        : responder(409, { message: 'Selecciona una empresa para continuar.' });
    }
    if (path === '/api/empresa-activa' && metodo === 'PUT') {
      empresaActivaPorToken.set(token, empresa);
      return responder(200, { empresa });
    }
    if (path === '/api/permisos/efectivos') {
      const permisos = token === 'pat-operacion-nueva'
        ? ['productos.ver']
        : ['terceros.ver', 'terceros.crear'];
      return responder(200, { empresa_id: empresa.id, permisos });
    }
    if (path === '/api/terceros' && metodo === 'POST' && token === 'pat-operacion-anterior') {
      notificarAltaIniciada();
      await altaEnEspera;
      const response = await responder(201, { message: 'Registro creado correctamente.' });
      notificarAltaRespondida();
      return response;
    }

    return responder(200, {});
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Clientes y proveedores/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  const dialogo = page.getByRole('dialog');
  await dialogo.getByRole('textbox', { name: /Raz.n social/ }).fill('Cliente de la primera sesion');
  await dialogo.getByRole('textbox', { name: /N.mero de documento/ }).fill('20999999999');
  await dialogo.getByRole('button', { name: 'Guardar registro' }).click();
  await altaIniciada;

  await page.evaluate(() => window.dispatchEvent(new Event('camdix:unauthorized')));
  await expect(page.getByRole('heading', { name: /Inicia/ })).toBeVisible();
  await page.locator('input[type="email"]').fill('ana@example.test');
  await page.locator('input[type="password"]').fill('password-de-prueba');
  await page.getByRole('button', { name: /Iniciar/ }).click();
  await expect(page.getByRole('heading', { name: /Elige una empresa/ })).toBeVisible();
  await page.getByRole('button', { name: /Empresa Demo/ }).click();
  await expect(page.getByRole('heading', { name: /Hola, Ana/ })).toBeVisible();

  liberarAlta();
  await altaRespondida;
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  await expect(page.getByRole('status').filter({ hasText: 'Registro creado correctamente.' })).toHaveCount(0);
});

test('una operacion pendiente de la empresa anterior no avisa en la empresa seleccionada despues', async ({ page }) => {
  const empresaActivaPorToken = new Map();
  let notificarAltaIniciada;
  let liberarAlta;
  let notificarAltaRespondida;
  const altaIniciada = new Promise((resolve) => { notificarAltaIniciada = resolve; });
  const altaEnEspera = new Promise((resolve) => { liberarAlta = resolve; });
  const altaRespondida = new Promise((resolve) => { notificarAltaRespondida = resolve; });

  await page.route('**/api/**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    const path = url.pathname;
    const metodo = request.method();
    const token = request.headers().authorization?.replace(/^Bearer /, '');
    const responder = (status, body) => route.fulfill({
      status,
      contentType: 'application/json',
      body: JSON.stringify(body),
    });

    if (path === '/api/auth/login' && metodo === 'POST') return responder(200, { token: 'pat-dos-empresas' });
    if (path === '/api/auth/me') return responder(200, { user: usuario });
    if (path === '/api/empresas') return responder(200, { empresas: [empresa, segundaEmpresa] });
    if (path === '/api/empresa-activa' && metodo === 'GET') {
      const activa = empresaActivaPorToken.get(token);
      return activa
        ? responder(200, { empresa: activa })
        : responder(409, { message: 'Selecciona una empresa para continuar.' });
    }
    if (path === '/api/empresa-activa' && metodo === 'PUT') {
      const id = Number(request.postDataJSON().empresa_id);
      const seleccionada = [empresa, segundaEmpresa].find((item) => Number(item.id) === id);
      if (!seleccionada) return responder(404, { message: 'Empresa no disponible.' });
      empresaActivaPorToken.set(token, seleccionada);
      return responder(200, { empresa: seleccionada });
    }
    if (path === '/api/permisos/efectivos') {
      const activa = empresaActivaPorToken.get(token);
      const permisos = Number(activa?.id) === Number(segundaEmpresa.id)
        ? ['productos.ver']
        : ['terceros.ver', 'terceros.crear'];
      return responder(200, { empresa_id: activa?.id, permisos });
    }
    if (path === '/api/terceros' && metodo === 'POST') {
      notificarAltaIniciada();
      await altaEnEspera;
      const response = await responder(201, { message: 'Registro creado correctamente.' });
      notificarAltaRespondida();
      return response;
    }

    return responder(200, {});
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Clientes y proveedores/);
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  const dialogo = page.getByRole('dialog');
  await dialogo.getByRole('textbox', { name: /Raz.n social/ }).fill('Cliente pendiente en A');
  await dialogo.getByRole('textbox', { name: /N.mero de documento/ }).fill('20888888888');
  await dialogo.getByRole('button', { name: 'Guardar registro' }).click();
  await altaIniciada;
  await dialogo.getByRole('button', { name: 'Cerrar' }).click();

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(await mostrarEnlaceNavegacion(page, /Productos y servicios/)).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Clientes y proveedores/)).toHaveCount(0);

  liberarAlta();
  await altaRespondida;
  await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  await expect(page.getByRole('status').filter({ hasText: 'Registro creado correctamente.' })).toHaveCount(0);
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
});

test('el formulario propone un nombre comercial corto y ordena el tipo de relación', async ({ page }) => {
  await page.setViewportSize({ width: 1366, height: 768 });
  await interceptarApi(page, ['terceros.ver', 'terceros.crear']);
  const consultas = [];
  await page.route('**/api/terceros/consulta-ruc', async (route) => {
    const cuerpo = route.request().postDataJSON();
    consultas.push(cuerpo);
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        consulta: {
          tipo_documento: '6',
          numero_documento: '20601234567',
          razon_social: 'EMPRESA DEMOSTRATIVA S.A.C.',
          estado_ruc: 'ACTIVO',
          direccion: 'AV. PRUEBA NRO. 10, URB. LOS PINOS',
          ubigeo_padron: '150140',
          fecha_corte_padron: '2026-12-28',
          fuente_direccion: 'Padrón reducido RUC de SUNAT',
          fuente: 'SUNAT · Servicio oficial de consulta RUC',
          consultado_en: '2026-12-28T12:00:00Z',
        },
      }),
    });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Clientes y proveedores');
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  const dialogo = page.getByRole('dialog');
  await dialogo.getByRole('textbox', { name: /N.mero de documento/ }).fill('20601234567');
  await dialogo.getByRole('button', { name: 'Consultar SUNAT' }).click();

  await expect.poll(() => dialogo.locator('.tercero-form-grid').evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(3);
  await expect.poll(() => dialogo.locator('.tercero-form-layout').evaluate((element) => element.clientWidth)).toBeGreaterThan(900);
  await expect(dialogo.locator('.tercero-flags-grid')).toHaveCSS('display', 'flex');
  await expect(dialogo.getByRole('combobox', { name: 'Tipo de documento' })).toHaveValue('6');
  await expect(dialogo.locator('#record-terceros-razon_social')).toHaveValue('EMPRESA DEMOSTRATIVA S.A.C.');
  await expect(dialogo.getByRole('textbox', { name: /N.mero de documento/ })).toHaveValue('20601234567');
  await expect(dialogo.locator('#record-terceros-nombre_comercial')).toHaveValue('EMPRESA DEMOSTRATIVA');
  await expect(dialogo.locator('#record-terceros-direccion')).toHaveValue('AV. PRUEBA NRO. 10, URB. LOS PINOS');
  await expect(dialogo.locator('.tercero-form-grid .field-control-group').nth(1).locator('small')).toContainText(/Nombre corto sugerido desde la raz.n social/i);
  await expect(dialogo.getByRole('group', { name: 'Tipo de relación' }).getByLabel('Cliente')).toBeVisible();
  await expect(dialogo.getByRole('group', { name: 'Tipo de relación' }).getByLabel('Proveedor')).toBeVisible();
  await expect(dialogo.getByRole('group', { name: 'Estado' }).getByLabel('Activo')).toBeVisible();
  await expect(dialogo.getByRole('status')).toContainText('Domicilio sugerido del padrón SUNAT al 28/12/2026');
  await expect(dialogo.getByRole('status')).toContainText(/nombre comercial corto a partir de la raz.n social/);
  await dialogo.getByRole('textbox', { name: /N.mero de documento/ }).fill('20123456789');
  await expect(dialogo.locator('#record-terceros-razon_social')).toHaveValue('');
  await expect(dialogo.locator('#record-terceros-nombre_comercial')).toHaveValue('');
  await expect(dialogo.locator('#record-terceros-direccion')).toHaveValue('');
  await dialogo.locator('#record-terceros-razon_social').fill('Nombre Empresa S.A.C.');
  await expect(dialogo.locator('#record-terceros-nombre_comercial')).toHaveValue('Nombre Empresa');
  await dialogo.locator('#record-terceros-nombre_comercial').fill('Marca elegida');
  await dialogo.getByRole('textbox', { name: /N.mero de documento/ }).fill('20999999999');
  await expect(dialogo.locator('#record-terceros-nombre_comercial')).toHaveValue('Marca elegida');
  await expect(dialogo.getByRole('status')).toHaveCount(0);
  await page.setViewportSize({ width: 768, height: 1024 });
  await expect.poll(() => dialogo.locator('.tercero-form-grid').evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(2);
  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(() => dialogo.locator('.tercero-form-grid').evaluate((element) => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(1);
  await expect(dialogo.locator('.tercero-flags-grid')).toHaveCSS('display', 'flex');
  expect(consultas).toEqual([{ numero_documento: '20601234567' }]);
  expect(consultas[0]).not.toHaveProperty('empresa_id');
});

test('la consulta de DNI explica que RENIEC requiere habilitacion y deja el formulario editable', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver', 'terceros.crear']);
  let consultaRucEnviada = false;
  await page.route('**/api/terceros/consulta-ruc', async (route) => {
    consultaRucEnviada = true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ consulta: {} }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Clientes y proveedores');
  await page.getByRole('button', { name: /Nuevo registro/ }).click();
  const dialogo = page.getByRole('dialog');
  await dialogo.getByRole('combobox', { name: 'Tipo de documento' }).selectOption('1');
  await dialogo.getByRole('textbox', { name: /N.mero de documento/ }).fill('12345678');
  await expect(dialogo.getByRole('button', { name: 'Consultar RENIEC' })).toHaveCount(0);
  await expect(dialogo.getByText(/consulta autom.tica de DNI no est. habilitada/i)).toBeVisible();
  await expect(dialogo.getByRole('textbox', { name: /Raz.n social/ })).toBeEditable();
  await dialogo.getByRole('textbox', { name: /Raz.n social/ }).fill('Persona de prueba');
  await expect(dialogo.getByRole('textbox', { name: /Raz.n social/ })).toHaveValue('Persona de prueba');
  expect(consultaRucEnviada).toBe(false);
});

test('nombra las acciones de cada serie de documentos y expone la tabla a lectores de pantalla', async ({ page }) => {
  await interceptarApi(page, ['ventas.ver', 'ventas.series.ver', 'ventas.series.gestionar', 'test.series.accessibility']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Ventas');

  const table = page.getByRole('table', { name: 'Series de numeración de documentos de venta' });
  await expect(table).toBeVisible();
  await expect(table.getByRole('button', { name: 'Activar serie PV01' })).toBeVisible();
  await expect(table.getByRole('button', { name: 'Usar por defecto la serie C001' })).toBeVisible();
  await expect(table.getByRole('button', { name: 'Desactivar serie C001' })).toBeVisible();
  const acciones = [
    table.getByRole('button', { name: 'Activar serie PV01' }),
    table.getByRole('button', { name: 'Usar por defecto la serie C001' }),
    table.getByRole('button', { name: 'Desactivar serie C001' }),
    table.getByRole('button', { name: 'Guardar dígitos de serie C001' }),
  ];
  for (const boton of acciones) {
    await expect(boton.locator('svg[aria-hidden="true"]')).toHaveCount(1);
    await expect(boton.locator('span')).toHaveCount(0);
    await expect(boton).toHaveAttribute('title', await boton.getAttribute('aria-label'));
  }
  await expect(acciones[3]).toBeDisabled();
});

test('bloquea la administración de series si falla la carga inicial y permite recuperarla', async ({ page }) => {
  const api = await interceptarApi(page, ['ventas.ver', 'ventas.series.ver', 'ventas.series.gestionar'], { simularFalloSeriesHastaReintentar: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Ventas');

  const panel = page.locator('.document-series-panel');
  await expect(panel.getByRole('alert')).toContainText('Series temporalmente no disponibles.');
  await expect(panel.getByRole('button', { name: 'Reintentar' })).toBeEnabled();
  await expect(panel.getByRole('button', { name: 'Crear serie' })).toHaveCount(0);
  await expect(panel.getByLabel('Código de serie')).toHaveCount(0);
  expect(api.controlSeries.escrituras).toBe(0);
  expect(api.controlSeries.fallos).toBeGreaterThan(0);

  api.controlSeries.permitirRecuperacion = true;
  await panel.getByRole('button', { name: 'Reintentar' }).click();
  await expect(panel.getByRole('cell', { name: 'PV01', exact: true })).toBeVisible();
  await panel.getByLabel('Código de serie').fill('PV02');
  await expect(panel.getByRole('button', { name: 'Crear serie' })).toBeEnabled();
  expect(api.controlSeries.intentosCarga).toBeGreaterThan(api.controlSeries.fallos);
  expect(api.controlSeries.escrituras).toBe(0);
});

test('queries and exports due schedules using the selected permitted portfolio', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antig/);

  await expect(page.getByRole('heading', { name: /Programaci/ })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Cuotas pendientes por vencimiento' })).toBeVisible();
  await expect(page.getByText('Cliente con vencimiento')).toBeVisible();
  await expect(page.getByRole('button', { name: /Preparar (cobro|pago)/ })).toHaveCount(0);

  await page.getByRole('combobox', { name: 'Tipo de vencimiento' }).selectOption('pagar');
  await page.getByRole('textbox', { name: 'Desde' }).fill('2026-12-15');
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2027-01-15');
  await page.getByRole('textbox', { name: 'Saldo de cartera al corte' }).fill('2026-12-12');
  await page.getByRole('button', { name: 'Aplicar filtros de vencimiento' }).click();

  await expect(page.getByText('Proveedor con vencimiento')).toBeVisible();
  await expect.poll(() => api.solicitudes.some(({ path, autorizacion, query }) => path === '/api/reportes/vencimientos'
    && autorizacion === 'Bearer pat-ui-e2e'
    && new URLSearchParams(query).get('tipo') === 'pagar'
    && new URLSearchParams(query).get('desde') === '2026-12-15'
    && new URLSearchParams(query).get('hasta') === '2027-01-15'
    && new URLSearchParams(query).get('fecha_corte') === '2026-12-12')).toBe(true);

  const descargaCsv = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar CSV completo' }).click();
  const descarga = await descargaCsv;
  expect(descarga.suggestedFilename()).toBe('vencimientos-pagar_2026-12-15_2027-01-15.csv');
  const exportacion = api.solicitudes.findLast(({ path }) => path === '/api/reportes/vencimientos/exportar');
  expect(exportacion?.autorizacion).toBe('Bearer pat-ui-e2e');
  expect(new URLSearchParams(exportacion.query).get('tipo')).toBe('pagar');
  expect(new URLSearchParams(exportacion.query).has('pagina')).toBe(false);
  expect(new URLSearchParams(exportacion.query).has('por_pagina')).toBe(false);
});

test('limita a 366 dias los reportes y vencimientos antes de consultar o exportar', async ({ page }) => {
  const api = await interceptarApi(page, [
    'reportes.ver', 'reportes.exportar', 'ventas.ver',
    'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver',
  ]);
  await iniciarSesionYSeleccionarEmpresa(page);

  await navegarA(page, 'Reportes');
  await expect(page.getByRole('heading', { name: 'Reportes', exact: true })).toBeVisible();
  await page.getByRole('textbox', { name: 'Desde' }).fill('2026-01-01');
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2027-01-01');
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/reportes/resumen'
    && new URLSearchParams(query).get('desde') === '2026-01-01'
    && new URLSearchParams(query).get('hasta') === '2027-01-01')).toBe(true);
  await expect(page.getByRole('button', { name: 'Descargar ventas CSV' })).toBeEnabled();

  const resumenesValidos = api.solicitudes.filter(({ path }) => path === '/api/reportes/resumen').length;
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2027-01-02');
  await expect(page.getByRole('alert')).toContainText('no puede superar 366 días calendario');
  await expect(page.getByRole('button', { name: 'Actualizar reporte' })).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Descargar ventas CSV' })).toBeDisabled();
  expect(api.solicitudes.filter(({ path }) => path === '/api/reportes/resumen')).toHaveLength(resumenesValidos);

  await navegarA(page, /Antig/);
  await expect(page.getByRole('heading', { name: /Programaci/ })).toBeVisible();
  await page.getByRole('textbox', { name: 'Desde' }).fill('2026-01-01');
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2027-01-01');
  await page.getByRole('button', { name: 'Aplicar filtros de vencimiento' }).click();
  await expect.poll(() => api.solicitudes.some(({ path, query }) => path === '/api/reportes/vencimientos'
    && new URLSearchParams(query).get('desde') === '2026-01-01'
    && new URLSearchParams(query).get('hasta') === '2027-01-01')).toBe(true);

  const vencimientosValidos = api.solicitudes.filter(({ path }) => path === '/api/reportes/vencimientos').length;
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2027-01-02');
  await expect(page.getByRole('alert')).toContainText('no puede superar 366 días calendario');
  await expect(page.getByRole('button', { name: 'Aplicar filtros de vencimiento' })).toBeDisabled();
  expect(api.solicitudes.filter(({ path }) => path === '/api/reportes/vencimientos')).toHaveLength(vencimientosValidos);
});

test('medios de pago esta disponible con permiso exclusivo de lectura bancaria', async ({ page }) => {
  const api = await interceptarApi(page, ['bancos.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  const modulo = await mostrarEnlaceNavegacion(page, 'Medios de pago');
  await expect(modulo).toBeVisible();
  await navegarA(page, 'Medios de pago');
  await expect(page.getByRole('heading', { name: 'Medios de pago', exact: true })).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Transferencia', exact: true })).toBeVisible();
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/medios-pago' && metodo === 'GET')).toBe(true);
});

test('prepara cobros y pagos desde el cronograma, vuelve a validar la cuota y exige cerrar el borrador antes de cambiar empresa', async ({ page }) => {
  const permisos = [
    'reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver',
    'cuentas_por_cobrar.registrar_cobros', 'cuentas_por_pagar.registrar_pagos',
    'bancos.ver', 'bancos.registrar_movimientos',
  ];
  const api = await interceptarApi(page, permisos, {
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: { [empresa.id]: permisos, [segundaEmpresa.id]: permisos },
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antig/);

  await page.getByRole('button', { name: /Preparar cobro para Cliente con vencimiento/ }).click();
  let dialog = page.getByRole('dialog', { name: 'Registrar cobro' });
  await expect(dialog.getByLabel('Cliente', { exact: true })).toHaveValue('77');
  await expect(dialog.getByLabel('Importe total')).toHaveValue('75.00');
  await expect(dialog.getByLabel('Importe en PEN para cuota 1')).toHaveValue('75.00');
  for (const [width, height, expectedColumns] of [[1366, 768, 3], [1920, 1080, 4], [2560, 1440, 4]]) {
    await page.setViewportSize({ width, height });
    const layout = await dialog.evaluate((element) => ({
      width: element.getBoundingClientRect().width,
      viewportWidth: window.innerWidth,
      columns: getComputedStyle(element.querySelector('.treasury-form-grid')).gridTemplateColumns.split(' ').length,
      header: getComputedStyle(element.querySelector('.modal-head')).position,
      actions: getComputedStyle(element.querySelector('.form-actions')).position,
    }));
    expect(layout.width / layout.viewportWidth).toBeGreaterThanOrEqual(0.8);
    expect(layout.width / layout.viewportWidth).toBeLessThanOrEqual(0.95);
    expect(layout.columns).toBe(expectedColumns);
    expect(layout.header).toBe('sticky');
    expect(layout.actions).toBe('sticky');
  }
  await page.setViewportSize({ width: 1366, height: 768 });
  await dialog.getByRole('button', { name: 'Maximizar diálogo' }).click();
  expect(await dialog.evaluate((element) => element.getBoundingClientRect().width / window.innerWidth)).toBeGreaterThan(0.97);
  await dialog.getByRole('button', { name: 'Restaurar tamaño del diálogo' }).click();
  await page.screenshot({ path: 'test-results/terceros-form-layout.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  const layoutMovil = await dialog.evaluate((element) => ({
    width: element.getBoundingClientRect().width,
    height: element.getBoundingClientRect().height,
    columns: getComputedStyle(element.querySelector('.treasury-form-grid')).gridTemplateColumns.split(' ').length,
  }));
  expect(layoutMovil).toMatchObject({ width: 390, height: 844, columns: 1 });
  await page.setViewportSize({ width: 1280, height: 720 });
  await expect.poll(() => api.solicitudes.some(({ path, metodo }) => path === '/api/cuentas-por-cobrar/52' && metodo === 'GET')).toBe(true);
  await expect.poll(() => api.solicitudes.some(({ path, metodo }) => path === '/api/cobros' && metodo === 'POST')).toBe(false);
  await dialog.getByRole('button', { name: 'Cancelar' }).click();

  await navegarA(page, /Antig/);
  await page.getByRole('combobox', { name: 'Tipo de vencimiento' }).selectOption('pagar');
  await page.getByRole('button', { name: 'Aplicar filtros de vencimiento' }).click();
  await expect(page.getByText('Proveedor con vencimiento')).toBeVisible();
  await page.getByRole('button', { name: /Preparar pago para Proveedor con vencimiento/ }).click();
  dialog = page.getByRole('dialog', { name: 'Registrar pago' });
  await expect(dialog.getByLabel('Proveedor', { exact: true })).toHaveValue('82');
  await expect(dialog.getByLabel('Importe total')).toHaveValue('75.00');
  await expect(dialog.getByLabel('Importe en PEN para cuota 1')).toHaveValue('75.00');
  await expect.poll(() => api.solicitudes.some(({ path, metodo }) => path === '/api/cuentas-por-pagar/52' && metodo === 'GET')).toBe(true);
  await expect.poll(() => api.solicitudes.some(({ path, metodo }) => path === '/api/pagos' && metodo === 'POST')).toBe(false);

  await expect(page.locator('.topbar')).toHaveAttribute('inert', '');
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
  await expect(page.locator('.topbar')).not.toHaveAttribute('inert');
  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await page.getByLabel('Empresa activa').selectOption(String(empresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(empresa.id));
  await expect(page.getByRole('dialog')).toHaveCount(0);
  expect(api.solicitudes.some(({ path, metodo }) => ['/api/cobros', '/api/pagos'].includes(path) && metodo === 'POST')).toBe(false);
});

test('permite revalidar una cuota precargada si la consulta inicial falla', async ({ page }) => {
  const permisos = [
    'reportes.ver', 'cuentas_por_pagar.ver', 'cuentas_por_pagar.registrar_pagos',
    'bancos.ver', 'bancos.registrar_movimientos',
  ];
  const api = await interceptarApi(page, permisos);
  let recuperado = false;
  let intentos = 0;
  await page.route('**/api/cuentas-por-pagar/52', async (route) => {
    if (route.request().method() === 'GET') {
      intentos += 1;
      if (!recuperado) return route.fulfill({
        status: 503,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Servicio de cuenta temporalmente no disponible.' }),
      });
    }
    return route.fallback();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antig/);
  await page.getByRole('combobox', { name: 'Tipo de vencimiento' }).selectOption('pagar');
  await page.getByRole('button', { name: 'Aplicar filtros de vencimiento' }).click();
  await expect(page.getByText('Proveedor con vencimiento')).toBeVisible();
  await page.getByRole('button', { name: /Preparar pago para Proveedor con vencimiento/ }).click();

  const dialog = page.getByRole('dialog', { name: 'Registrar pago' });
  const error = dialog.getByRole('alert').filter({ hasText: 'No se pudo volver a validar la cuota.' });
  await expect(error).toBeVisible();
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/pagos' && metodo === 'POST')).toBe(false);

  recuperado = true;
  await error.getByRole('button', { name: 'Reintentar' }).click();
  await expect(error).toHaveCount(0);
  await expect(dialog.getByLabel('Importe total')).toHaveValue('75.00');
  await expect(dialog.getByLabel('Importe en PEN para cuota 1')).toHaveValue('75.00');
  expect(intentos).toBeGreaterThan(1);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/cuentas-por-pagar/52' && metodo === 'GET')).toBe(true);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/pagos' && metodo === 'POST')).toBe(false);
});

test('bloquea el borrador cuando la cuota ya fue saldada desde la consulta del cronograma', async ({ page }) => {
  const permisos = [
    'reportes.ver', 'cuentas_por_cobrar.ver', 'cuentas_por_cobrar.registrar_cobros',
    'bancos.ver', 'bancos.registrar_movimientos',
  ];
  const api = await interceptarApi(page, permisos, { saldoCuotaPrecargada: '0.00' });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antig/);
  await page.getByRole('button', { name: /Preparar cobro para Cliente con vencimiento/ }).click();

  const dialog = page.getByRole('dialog', { name: 'Registrar cobro' });
  await expect(dialog.getByText(/cuota ya no tiene saldo pendiente/)).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Registrar cobro' })).toBeDisabled();
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/cobros' && metodo === 'POST')).toBe(false);
});

test('permite exportar vencimientos sin reportes.ver y no consulta JSON de cartera', async ({ page }) => {
  const api = await interceptarApi(page, ['reportes.exportar', 'cuentas_por_cobrar.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, /Antig/);

  await expect(page.getByText(/La consulta de vencimientos en pantalla requiere reportes\.ver/)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Aplicar filtros de vencimiento' })).toHaveCount(0);
  await page.getByRole('textbox', { name: 'Desde' }).fill('2026-12-15');
  await page.getByRole('textbox', { name: 'Hasta' }).fill('2027-01-15');
  await page.getByRole('textbox', { name: 'Saldo de cartera al corte' }).fill('2026-12-12');
  await expect(page.getByRole('button', { name: 'Descargar CSV completo' })).toBeVisible();
  expect(api.solicitudes.some(({ path }) => path === '/api/reportes/vencimientos')).toBe(false);

  const descargaCsv = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar CSV completo' }).click();
  const descarga = await descargaCsv;
  expect(descarga.suggestedFilename()).toBe('vencimientos-cobrar_2026-12-15_2027-01-15.csv');
  const exportacion = api.solicitudes.findLast(({ path }) => path === '/api/reportes/vencimientos/exportar');
  expect(exportacion?.autorizacion).toBe('Bearer pat-ui-e2e');
  expect(new URLSearchParams(exportacion.query).get('fecha_corte')).toBe('2026-12-12');
});

test('administra sucursales mediante el API de la empresa activa sin enviar empresa_id', async ({ page }) => {
  const api = await interceptarApi(page, ['sucursales.ver', 'sucursales.crear', 'sucursales.editar', 'sucursales.eliminar']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sucursales');

  await expect(page.getByRole('row').filter({ hasText: 'Sucursal central' })).toBeVisible();
  await page.getByRole('button', { name: 'Nuevo registro' }).click();
  const crear = page.getByRole('dialog', { name: /Crear en sucursales/ });
  await crear.getByLabel('Código').fill('NORTE');
  await crear.getByLabel('Nombre').fill('Sucursal Norte');
  await crear.getByLabel('Dirección').fill('Av. Norte 200');
  await crear.getByLabel('Correo').fill('norte@example.test');
  await crear.getByLabel('Sucursal principal').check();
  await crear.getByRole('button', { name: 'Guardar registro' }).click();

  await expect(page.getByRole('row').filter({ hasText: 'Sucursal Norte' })).toBeVisible();
  expect(api.sucursales.creados).toHaveLength(1);
  expect(api.sucursales.creados[0]).toMatchObject({ codigo: 'NORTE', nombre: 'Sucursal Norte', es_principal: true, activo: true });
  expect(api.sucursales.creados[0]).not.toHaveProperty('empresa_id');

  const fila = page.getByRole('row').filter({ hasText: 'Sucursal Norte' });
  await fila.getByRole('button', { name: 'Editar Código NORTE' }).click();
  const editar = page.getByRole('dialog', { name: /Editar sucursales/ });
  await editar.getByLabel('Nombre').fill('Sucursal Norte Actualizada');
  await editar.getByLabel('Activa').uncheck();
  await editar.getByRole('button', { name: 'Guardar registro' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Sucursal Norte Actualizada' })).toBeVisible();
  expect(api.sucursales.actualizados[0]).toMatchObject({ nombre: 'Sucursal Norte Actualizada', activo: false });
  expect(api.sucursales.actualizados[0]).not.toHaveProperty('empresa_id');

  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('row').filter({ hasText: 'Sucursal Norte Actualizada' }).getByRole('button', { name: 'Eliminar Código NORTE' }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Sucursal Norte Actualizada' })).toHaveCount(0);
  expect(api.sucursales.eliminados).toEqual([12]);
  expect(api.solicitudes.some(({ path, empresa_id_efectiva }) => path === '/api/sucursales' && empresa_id_efectiva === empresa.id)).toBe(true);
});

test('adapta el formulario de sucursal a escritorio, maximización y móvil', async ({ page }) => {
  await page.setViewportSize({ width: 1366, height: 768 });
  await interceptarApi(page, ['sucursales.ver', 'sucursales.crear']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sucursales');
  await page.getByRole('button', { name: 'Nuevo registro' }).click();

  const dialog = page.getByRole('dialog', { name: /Crear en sucursales/ });
  await expect(dialog).toBeVisible();

  for (const [width, height, expectedColumns] of [
    [1366, 768, 3],
    [1920, 1080, 4],
    [2560, 1440, 4],
  ]) {
    await page.setViewportSize({ width, height });
    const layout = await dialog.evaluate((element) => {
      const bounds = element.getBoundingClientRect();
      const columns = getComputedStyle(element.querySelector('form.modal-form')).gridTemplateColumns.split(' ').length;
      return { width: bounds.width, viewportWidth: window.innerWidth, columns, head: getComputedStyle(element.querySelector('.modal-head')).position, footer: getComputedStyle(element.querySelector('.form-actions')).position, overflowX: element.scrollWidth - element.clientWidth };
    });
    expect(layout.width / layout.viewportWidth).toBeGreaterThanOrEqual(0.8);
    expect(layout.width / layout.viewportWidth).toBeLessThanOrEqual(0.95);
    expect(layout.columns).toBe(expectedColumns);
    expect(layout.head).toBe('sticky');
    expect(layout.footer).toBe('sticky');
    expect(layout.overflowX).toBeLessThanOrEqual(1);
  }

  await page.setViewportSize({ width: 1366, height: 768 });
  await dialog.getByRole('button', { name: 'Maximizar diálogo' }).click();
  await expect(dialog.getByRole('button', { name: 'Restaurar tamaño del diálogo' })).toHaveAttribute('aria-pressed', 'true');
  const maximized = await dialog.evaluate((element) => element.getBoundingClientRect().width / window.innerWidth);
  expect(maximized).toBeGreaterThan(0.97);
  await dialog.getByRole('button', { name: 'Restaurar tamaño del diálogo' }).click();

  await page.screenshot({ path: 'test-results/terceros-form-layout.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  const mobile = await dialog.evaluate((element) => ({
    width: element.getBoundingClientRect().width,
    height: element.getBoundingClientRect().height,
    viewportWidth: window.innerWidth,
    viewportHeight: window.innerHeight,
    columns: getComputedStyle(element.querySelector('form.modal-form')).gridTemplateColumns.split(' ').length,
  }));
  expect(mobile.width).toBe(mobile.viewportWidth);
  expect(mobile.height).toBe(mobile.viewportHeight);
  expect(mobile.columns).toBe(1);
  await expect(dialog.getByRole('button', { name: 'Guardar registro' })).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Cancelar' })).toBeVisible();
});

test('un usuario con permiso de solo lectura de sucursales no ve acciones de escritura', async ({ page }) => {
  const api = await interceptarApi(page, ['sucursales.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Sucursales');

  await expect(page.getByRole('row').filter({ hasText: 'Sucursal central' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Nuevo registro' })).toHaveCount(0);
  const fila = page.getByRole('row').filter({ hasText: 'Sucursal central' });
  await expect(fila.getByRole('cell', { name: 'Acciones' })).toHaveCount(0);
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/sucursales' && !['GET'].includes(metodo))).toBe(false);
});

test('el indicador de API refleja desconexion y permite verificar la recuperacion', async ({ page }) => {
  const api = await interceptarApi(page, ['empresas.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);

  const estado = page.locator('.api-connectivity [role="status"]');
  await expect(estado).toHaveText('Conectada a la API');
  api.controlApiConnection.fallarSiguiente = true;
  await page.getByRole('button', { name: 'Verificar conexión con la API' }).click();
  await expect(estado).toHaveText('API no disponible');

  await page.getByRole('button', { name: 'Reintentar conexión con la API' }).click();
  await expect(estado).toHaveText('Conectada a la API');
  expect(api.solicitudes.filter(({ path }) => path === '/api/auth/me')).toHaveLength(3);
});

test('la suscripcion vencida anuncia solo lectura y oculta las acciones de escritura', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver', 'terceros.crear'], {
    suscripcion: { estado: 'vencida', puede_escribir: false, solo_lectura: true },
  });

  await iniciarSesionYSeleccionarEmpresa(page);

  await expect(page.getByRole('status').filter({ hasText: 'Acceso de solo lectura' })).toBeVisible();
  await navegarA(page, /Clientes y proveedores/);
  await expect(page.getByRole('heading', { name: 'Clientes y proveedores' })).toBeVisible();
  await expect(page.getByRole('button', { name: /Nuevo registro/ })).toHaveCount(0);
});

test('oculta módulos mientras consulta la suscripción y vuelve a mostrarlos tras reintentar', async ({ page }) => {
  await interceptarApi(page, ['productos.ver', 'ventas.ver']);
  let liberarRespuestaInicial;
  let notificarSuscripcionIniciada;
  let notificarPermisosCargados;
  let intentosSuscripcion = 0;
  let fallarSuscripcion = true;
  const respuestaInicialLiberada = new Promise((resolve) => { liberarRespuestaInicial = resolve; });
  const suscripcionIniciada = new Promise((resolve) => { notificarSuscripcionIniciada = resolve; });
  const permisosCargados = new Promise((resolve) => { notificarPermisosCargados = resolve; });

  await page.route('**/api/suscripcion', async (route) => {
    intentosSuscripcion += 1;
    if (fallarSuscripcion) {
      notificarSuscripcionIniciada();
      await respuestaInicialLiberada;
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'No disponible.' }) });
    }
    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ suscripcion: { estado: 'activa', puede_escribir: true, solo_lectura: false } }),
    });
  });
  page.on('response', (response) => {
    if (new URL(response.url()).pathname === '/api/permisos/efectivos' && response.status() === 200) notificarPermisosCargados();
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await suscripcionIniciada;
  await permisosCargados;
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);
  await expect(enlaceNavegacionEnArbol(page, 'Ventas')).toHaveCount(0);
  await expect(page.locator('#erp-sidebar .erp-navigation').getByRole('button')).toHaveCount(0);

  liberarRespuestaInicial();
  const aviso = page.getByRole('status').filter({ hasText: 'No se pudo consultar el estado de la suscripción' });
  await expect(aviso).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, /Productos y servicios/)).toHaveCount(0);

  const intentosAntesDeReintentar = intentosSuscripcion;
  fallarSuscripcion = false;
  await aviso.getByRole('button', { name: 'Reintentar' }).click();
  await expect(aviso).toHaveCount(0);
  await expect(await mostrarEnlaceNavegacion(page, /Productos y servicios/)).toBeVisible();
  await expect(await mostrarEnlaceNavegacion(page, 'Ventas')).toBeVisible();
  expect(intentosSuscripcion).toBeGreaterThan(intentosAntesDeReintentar);
});

test('el menú oculta los módulos que no están habilitados en el plan activo', async ({ page }) => {
  await interceptarApi(page, ['productos.ver', 'ventas.ver'], {
    suscripcion: {
      estado: 'activa',
      puede_escribir: true,
      solo_lectura: false,
      modulos_habilitados: ['productos'],
    },
  });
  const suscripcionConsultada = page.waitForResponse((response) => response.url().endsWith('/api/suscripcion'));

  await iniciarSesionYSeleccionarEmpresa(page);
  await suscripcionConsultada;

  await expect(await mostrarEnlaceNavegacion(page, /Productos y servicios/)).toBeVisible();
  await expect(enlaceNavegacionEnArbol(page, 'Ventas')).toHaveCount(0);
  await expect(page.locator('.quick-links').getByRole('button', { name: /Productos y servicios/ })).toBeVisible();
  await expect(page.locator('.quick-links').getByRole('button', { name: 'Ventas' })).toHaveCount(0);
});

test('filtra y exporta el historial de conteos solo con permisos de consulta y exportación', async ({ page }) => {
  const producto = { id: 719, codigo: 'SKU-CSV', nombre: 'Producto exportable', tipo: 'producto', controla_existencias: true, controla_lotes: false, controla_vencimientos: false, controla_series: false };
  const ajuste = { id: 911, almacen_id: 11, producto_id: 719, cantidad_sistema: '5.000000', cantidad_contada: '4.000000', estado: 'pendiente', created_at: '2026-12-20T10:00:00Z', almacen: { id: 11, codigo: 'ALM-01', nombre: 'Almacén principal' }, producto, solicitante: { id: 41, name: 'Jorge Campos' } };
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'reportes.exportar'], { producto, ajustes: [ajuste] });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');

  await expect(page.getByRole('button', { name: 'Exportar conteos CSV' })).toBeVisible();
  await page.getByLabel('Filtrar conteos desde').fill('2026-12-20');
  await page.getByLabel('Filtrar conteos hasta').fill('2026-12-24');
  await page.getByLabel('Filtrar conteos por estado').selectOption('pendiente');
  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar conteos CSV' }).click();
  expect((await descarga).suggestedFilename()).toBe('conteos_inventario.csv');
  expect(state.exportaciones).toEqual([{ estado: 'pendiente', desde: '2026-12-20', hasta: '2026-12-24' }]);
  expect(page.url()).not.toContain('empresa_id');
});

test('registra un conteo con lotes existentes y nuevos e incluye fechas trazables en el contrato mockeado', async ({ page }) => {
  const producto = { id: 720, codigo: 'SKU-LOTE', nombre: 'Producto con lotes', tipo: 'producto', controla_existencias: true, controla_lotes: true, controla_vencimientos: true, controla_series: false };
  const lotes = [{ id: 801, codigo_lote: 'LOTE-A', fecha_ingreso: '2026-12-01', fecha_vencimiento: '2027-12-01', saldos: [{ almacen_id: 11, cantidad: '2.000000' }] }];
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'inventario.contar', 'productos.ver', 'inventario.almacenes.ver'], { producto, lotes });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');
  await page.getByRole('button', { name: 'Registrar conteo' }).click();
  await page.getByLabel('Almacén', { exact: true }).selectOption('11');
  await page.getByLabel('Producto inventariable', { exact: true }).selectOption('720');
  await expect(page.getByText('Saldo del sistema en este almacén')).toBeVisible();
  await expect(page.getByLabel('Fecha de vencimiento del lote LOTE-A')).toHaveValue('2027-12-01');
  await page.getByLabel('Cantidad contada del lote LOTE-A').fill('2.000000');
  await page.getByRole('button', { name: 'Agregar lote observado' }).click();
  await page.getByLabel('Código de lote nuevo').fill('LOTE-B');
  await page.getByLabel('Cantidad contada del lote LOTE-B').fill('1.000000');
  await page.getByLabel('Fecha de ingreso del lote LOTE-B').fill('2026-12-17');
  await page.getByLabel('Fecha de vencimiento del lote LOTE-B').fill('2028-01-31');
  await page.getByLabel('Observación del conteo').fill('Conteo cíclico del pasillo A.');
  await page.getByRole('button', { name: 'Registrar conteo pendiente' }).click();
  await expect(page.getByRole('button', { name: 'Revisar' })).toBeVisible();
  expect(state.cuerpos).toHaveLength(1);
  expect(state.cuerpos[0]).toEqual({
    almacen_id: 11, producto_id: 720, cantidad_contada: '3', observacion: 'Conteo cíclico del pasillo A.',
    lotes: [
      { codigo_lote: 'LOTE-A', cantidad: '2.000000', fecha_ingreso: '2026-12-01', fecha_vencimiento: '2027-12-01' },
      { codigo_lote: 'LOTE-B', cantidad: '1.000000', fecha_ingreso: '2026-12-17', fecha_vencimiento: '2028-01-31' },
    ],
  });
  expect('empresa_id' in state.cuerpos[0]).toBe(false);
  await page.getByRole('button', { name: 'Revisar' }).click();
  await expect(page.getByRole('heading', { name: 'Ajuste #911' })).toBeVisible();
  await expect(page.getByRole('table', { name: 'Lotes contados del ajuste 911' })).toContainText('LOTE-B');
});

test('cuenta solo series observadas y deriva la cantidad entera desde ellas', async ({ page }) => {
  const producto = { id: 721, codigo: 'SKU-SER', nombre: 'Producto serializado', tipo: 'producto', controla_existencias: true, controla_lotes: false, controla_vencimientos: false, controla_series: true };
  const series = [
    { id: 811, producto_id: 721, almacen_id: 11, numero_serie: 'SER-A', estado: 'disponible' },
    { id: 812, producto_id: 721, almacen_id: 11, numero_serie: 'SER-B', estado: 'cuarentena' },
  ];
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'inventario.contar', 'productos.ver'], { producto, series });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');
  await page.getByRole('button', { name: 'Registrar conteo' }).click();
  await page.getByLabel('Almacén', { exact: true }).selectOption('11');
  await page.getByLabel('Producto inventariable', { exact: true }).selectOption('721');
  await page.getByLabel('Serie SER-A observada').check();
  await page.getByRole('button', { name: 'Agregar serie observada' }).click();
  await page.getByLabel('Número de serie nueva').fill('SER-C');
  await expect(page.locator('.inventory-count-total').last()).toContainText('2');
  await page.getByRole('button', { name: 'Registrar conteo pendiente' }).click();
  expect(state.cuerpos).toHaveLength(1);
  expect(state.cuerpos[0]).toMatchObject({ almacen_id: 11, producto_id: 721, cantidad_contada: '2', series: [{ numero_serie: 'SER-A' }, { numero_serie: 'SER-C' }] });
  expect(state.cuerpos[0].series.some((serie) => serie.numero_serie === 'SER-B')).toBe(false);
  expect('codigo_lote' in state.cuerpos[0].series[0]).toBe(false);
  expect('empresa_id' in state.cuerpos[0]).toBe(false);
});

test('valida que las series contadas por lote coincidan con el conteo de cada lote', async ({ page }) => {
  const producto = { id: 722, codigo: 'SKU-LOT-SER', nombre: 'Producto por lote y serie', tipo: 'producto', controla_existencias: true, controla_lotes: true, controla_vencimientos: false, controla_series: true };
  const lotes = [
    { id: 821, codigo_lote: 'LOTE-1', fecha_ingreso: '2026-12-01', saldos: [{ almacen_id: 11, cantidad: '1.000000' }] },
    { id: 822, codigo_lote: 'LOTE-2', fecha_ingreso: '2026-12-02', saldos: [{ almacen_id: 11, cantidad: '1.000000' }] },
  ];
  const series = [
    { id: 831, producto_id: 722, almacen_id: 11, numero_serie: 'SER-1', estado: 'disponible', lote: { codigo_lote: 'LOTE-1' } },
    { id: 832, producto_id: 722, almacen_id: 11, numero_serie: 'SER-2', estado: 'disponible', lote: { codigo_lote: 'LOTE-2' } },
  ];
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'inventario.contar', 'productos.ver'], { producto, lotes, series });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');
  await page.getByRole('button', { name: 'Registrar conteo' }).click();
  await page.getByLabel('Almacén', { exact: true }).selectOption('11');
  await page.getByLabel('Producto inventariable', { exact: true }).selectOption('722');
  await page.getByLabel('Cantidad contada del lote LOTE-1').fill('2');
  await page.getByLabel('Cantidad contada del lote LOTE-2').fill('1');
  await page.getByLabel('Serie SER-1 observada').check();
  await page.getByLabel('Serie SER-2 observada').check();
  await page.getByRole('button', { name: 'Registrar conteo pendiente' }).click();
  await expect(page.getByRole('alert')).toContainText('La cantidad de series del lote LOTE-1 debe coincidir');
  expect(state.cuerpos).toHaveLength(0);
  await page.getByLabel('Cantidad contada del lote LOTE-1').fill('1');
  await page.getByRole('button', { name: 'Registrar conteo pendiente' }).click();
  expect(state.cuerpos).toHaveLength(1);
  expect(state.cuerpos[0]).toMatchObject({
    cantidad_contada: '2',
    lotes: [{ codigo_lote: 'LOTE-1', cantidad: '1' }, { codigo_lote: 'LOTE-2', cantidad: '1' }],
    series: [{ numero_serie: 'SER-1', codigo_lote: 'LOTE-1' }, { numero_serie: 'SER-2', codigo_lote: 'LOTE-2' }],
  });
});

test('oculta captura y aprobación cuando faltan permisos y conserva la consulta autorizada', async ({ page }) => {
  const pendiente = {
    id: 981, almacen_id: 11, producto_id: 710, cantidad_sistema: '2.000000', cantidad_contada: '3.000000', estado: 'pendiente',
    created_at: '2026-12-17T10:00:00Z', almacen: { id: 11, codigo: 'ALM-01', nombre: 'Almacén principal' },
    producto: { id: 710, codigo: 'SKU-COUNT', nombre: 'Producto conteo' }, solicitante: { id: 99, name: 'Otra persona' },
    observacion: 'Conteo validado por otra persona', lotes_contados: [], series_contadas: [],
  };
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'inventario.ajustar'], { ajustes: [pendiente] });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');
  await expect(page.getByRole('button', { name: 'Registrar conteo' })).toHaveCount(0);
  await page.getByRole('button', { name: 'Revisar' }).click();
  await expect(page.getByRole('heading', { name: 'Ajuste #981' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Aprobar y aplicar ajuste' })).toHaveCount(0);
  await expect(page.getByText('No tienes los permisos efectivos necesarios para aprobar o rechazar este conteo.')).toBeVisible();
  expect(state.cuerpos).toHaveLength(0);
  expect(state.aprobaciones).toHaveLength(0);
});

test('permite reintentar carga y muestra validación del API al registrar un conteo', async ({ page }) => {
  const producto = { id: 723, codigo: 'SKU-ERR', nombre: 'Producto sin trazabilidad', tipo: 'producto', controla_existencias: true, controla_lotes: false, controla_vencimientos: false, controla_series: false };
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'inventario.contar', 'productos.ver'], { producto, fallosLista: 2, fallarCreacion: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');
  await expect(page.getByRole('alert')).toContainText('Conteos temporalmente no disponibles.');
  await page.getByRole('button', { name: 'Reintentar' }).click();
  await page.getByRole('button', { name: 'Registrar conteo' }).click();
  await page.getByLabel('Almacén', { exact: true }).selectOption('11');
  await page.getByLabel('Producto inventariable', { exact: true }).selectOption('723');
  await expect(page.getByText('Saldo del sistema en este almacén')).toBeVisible();
  await page.getByLabel('Cantidad contada').fill('4.000000');
  await page.getByRole('button', { name: 'Registrar conteo pendiente' }).click();
  await expect(page.locator('.inventory-adjustments-error')).toContainText('Revisa las cantidades y la trazabilidad del conteo.');
  expect(state.cuerpos).toHaveLength(1);
  expect(state.cuerpos[0]).toMatchObject({ almacen_id: 11, producto_id: 723, cantidad_contada: '4.000000' });
  expect('empresa_id' in state.cuerpos[0]).toBe(false);
});

test('muestra el conflicto retornado al aprobar un conteo pendiente', async ({ page }) => {
  const pendiente = {
    id: 982, almacen_id: 11, producto_id: 710, cantidad_sistema: '2.000000', cantidad_contada: '3.000000', estado: 'pendiente',
    created_at: '2026-12-17T10:00:00Z', almacen: { id: 11, codigo: 'ALM-01', nombre: 'Almacén principal' },
    producto: { id: 710, codigo: 'SKU-COUNT', nombre: 'Producto conteo' }, solicitante: { id: 99, name: 'Otra persona' },
    observacion: 'Conteo de turno', lotes_contados: [], series_contadas: [],
  };
  const { state } = await prepararApiConteos(page, ['inventario.ver', 'inventario.ajustar', 'inventario.aprobar_ajustes'], { ajustes: [pendiente], fallarAprobacion: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Conteos y ajustes');
  await page.getByRole('button', { name: 'Revisar' }).click();
  await expect(page.getByRole('heading', { name: 'Ajuste #982' })).toBeVisible();
  await page.getByRole('button', { name: 'Aprobar y aplicar ajuste' }).click();
  await expect(page.getByRole('alert')).toContainText('El saldo cambió desde el conteo.');
  expect(state.aprobaciones).toEqual([{ id: 982, body: {} }]);
});

test('exige y envía el motivo al anular una orden de compra', async ({ page }) => {
  const api = await interceptarApi(page, ['compras.ver', 'compras.anular', 'test.compras.anular']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Compras');

  await page.getByRole('button', { name: 'Anular Orden OC-00503' }).click();
  const dialogo = page.getByRole('dialog', { name: 'Anular Orden OC-00503' });
  const confirmar = dialogo.getByRole('button', { name: 'Confirmar anulación' });
  await expect(confirmar).toBeDisabled();
  await dialogo.getByLabel('Motivo de anulación').fill('Orden duplicada por error de registro.');
  await expect(confirmar).toBeEnabled();
  await confirmar.click();

  await expect(dialogo).toHaveCount(0);
  expect(api.anulacionCompra.cuerpo).toEqual({ motivo: 'Orden duplicada por error de registro.' });
  expect(api.solicitudes.some(({ path, metodo }) => path === '/api/compras/503/anular' && metodo === 'POST')).toBe(true);
  expect(api.anulacionCompra.cuerpo).not.toHaveProperty('empresa_id');
});

test('configura borradores contables y previsualiza costos sin enviarlos como empresa', async ({ page }) => {
  const api = await interceptarApi(page, [
    'configuracion.ver', 'configuracion.gestionar', 'compras.ver', 'compras.facturas.ver',
    'fabricacion.ordenes.ver', 'fabricacion.ordenes.costos.ver',
  ], { politicaContableE2E: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  await expect(page.getByText('Contabilización definitiva deshabilitada')).toBeVisible();
  await expect(page.getByLabel('Fuente verificable de recepción (opcional)')).toHaveCount(0);
  expect(await escanearContrasteVisible(page), 'Política contable').toEqual([]);
  expect(await escanearNombresAccesibles(page), 'Controles de política contable').toEqual([]);
  await page.getByLabel('Base de distribución predeterminada').selectOption('peso');
  await page.getByLabel(/Permitir almacenamiento necesario para la siguiente etapa/).check();
  const politicaProduccion = page.locator('fieldset.accounting-production-policy-grid');
  await politicaProduccion.getByLabel(/Método de escenario/).selectOption('variable_solo_analisis');
  await politicaProduccion.getByLabel('Indirectos fijos').selectOption('actividad_real_solo_analisis');
  await politicaProduccion.getByLabel('Merma normal').selectOption('excluir_solo_analisis');
  await politicaProduccion.getByLabel('Merma anormal').selectOption('separar_para_revision');
  await politicaProduccion.getByLabel('WIP').selectOption('sin_wip_declarado');
  await politicaProduccion.getByLabel('Variaciones').selectOption('comparacion_estandar_solo_analisis');
  await page.getByRole('button', { name: 'Guardar nueva versión en borrador' }).click();
  await expect(page.getByRole('heading', { name: 'Borrador v1' })).toBeVisible();

  await page.getByLabel('Referencia', { exact: true }).fill('LOTE-IMPORTADO');
  await page.getByLabel('Base: Valor').fill('100');
  await page.getByLabel('Importe', { exact: true }).fill('10');
  await page.getByRole('button', { name: 'Calcular vista previa' }).nth(0).click();
  await expect(page.getByText('10.0000000000', { exact: true }).first()).toBeVisible();

  await page.getByLabel('Orden de producción', { exact: true }).selectOption('51');
  await page.getByLabel('Unidades procesadas').fill('10');
  await page.getByLabel('Unidades conformes').fill('8');
  await page.getByLabel('Capacidad normal', { exact: true }).fill('20');
  await page.getByLabel(/estándar unitario declarado/).fill('10');
  await page.getByRole('button', { name: 'Calcular vista previa' }).nth(1).click();
  await expect(page.getByRole('heading', { name: 'Resultado preliminar · OP-E2E-51' })).toBeVisible();

  expect(api.politicaContable.escrituras).toEqual([{
    configuracion: {
      importaciones: {
        base_distribucion_por_defecto: 'peso',
        bases_distribucion_disponibles: ['valor', 'cantidad', 'peso', 'volumen'],
        tributo_no_recuperable: 'incluir_si_directamente_atribuible',
        costos_directamente_atribuibles: ['flete', 'seguro', 'derechos_arancelarios', 'manipulacion'],
        otros_costos: 'requiere_evidencia_de_atribucion_directa',
        almacenamiento_necesario_proceso: true,
      },
      produccion: {
        metodo_costeo: 'variable_solo_analisis',
        indirectos_fijos: 'actividad_real_solo_analisis',
        merma_normal: 'excluir_solo_analisis',
        merma_anormal: 'separar_para_revision',
        wip: 'sin_wip_declarado',
        variaciones: 'comparacion_estandar_solo_analisis',
      },
    },
  }]);
  expect(api.politicaContable.importaciones[0]).not.toHaveProperty('empresa_id');
  expect(api.politicaContable.producciones[0].body).not.toHaveProperty('empresa_id');
  expect(api.solicitudes.some(({ path, metodo, autorizacion }) => path === '/api/configuracion/politica-contable' && metodo === 'PUT' && autorizacion === 'Bearer pat-ui-e2e')).toBe(true);
});

test('busca y pagina ordenes de produccion para la vista previa sin enviar empresa_id', async ({ page }) => {
  const api = await interceptarApi(page, [
    'configuracion.ver', 'fabricacion.ordenes.ver', 'fabricacion.ordenes.costos.ver',
  ], { politicaContableE2E: true, produccionSelectorPaginasE2E: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  const orden = page.getByLabel('Orden de producción', { exact: true });
  const busqueda = page.getByLabel('Buscar orden de producción', { exact: true });
  await expect(page.getByText('26 resultados · página 1 de 2')).toBeVisible();
  await page.getByRole('button', { name: 'Página siguiente de orden de producción' }).click();
  await expect(orden).toContainText('OP-E2E-26');
  await orden.selectOption('251');
  await busqueda.fill('OP-E2E-26');
  await expect(page.getByText('1 resultados · página 1 de 1')).toBeVisible();
  await expect(orden).toHaveValue('251');

  await page.getByLabel('Unidades procesadas').fill('10');
  await page.getByLabel('Unidades conformes').fill('8');
  await page.getByLabel('Capacidad normal', { exact: true }).fill('20');
  await page.getByRole('button', { name: 'Calcular vista previa' }).last().click();
  await expect(page.getByRole('heading', { name: 'Resultado preliminar · OP-E2E-26' })).toBeVisible();

  const consultas = api.solicitudes.filter(({ path }) => path === '/api/fabricacion/ordenes');
  expect(consultas.some(({ query }) => new URLSearchParams(query).get('page') === '2')).toBe(true);
  expect(consultas.some(({ query }) => new URLSearchParams(query).get('buscar') === 'OP-E2E-26')).toBe(true);
  expect(consultas.every(({ query }) => !new URLSearchParams(query).has('empresa_id'))).toBe(true);
  const escritura = api.politicaContable.producciones.find(({ path }) => path.endsWith('/251/costos-preliminares'));
  expect(escritura).toBeDefined();
  expect(escritura.body).not.toHaveProperty('empresa_id');
});

test('al cambiar empresa oculta la orden seleccionada y el resultado preliminar anterior', async ({ page }) => {
  const permisos = ['configuracion.ver', 'fabricacion.ordenes.ver', 'fabricacion.ordenes.costos.ver'];
  await interceptarApi(page, permisos, {
    politicaContableE2E: true,
    produccionSelectorPaginasE2E: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: { [empresa.id]: permisos, [segundaEmpresa.id]: permisos },
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  const orden = page.getByLabel('Orden de producción', { exact: true });
  await page.getByRole('button', { name: 'Página siguiente de orden de producción' }).click();
  await orden.selectOption('251');
  await page.getByLabel('Unidades procesadas').fill('10');
  await page.getByLabel('Unidades conformes').fill('8');
  await page.getByLabel('Capacidad normal', { exact: true }).fill('20');
  await page.getByRole('button', { name: 'Calcular vista previa' }).click();
  await expect(page.getByRole('heading', { name: 'Resultado preliminar · OP-E2E-26' })).toBeVisible();

  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await navegarA(page, 'Política contable');
  await expect(orden).toHaveValue('');
  await expect(orden).toContainText('OP-EMPRESA-B');
  await expect(orden).not.toContainText('OP-E2E-26');
  await expect(page.getByRole('heading', { name: 'Resultado preliminar · OP-E2E-26' })).toHaveCount(0);
});

test('descarta una vista preliminar que responde después de cambiar de empresa', async ({ page }) => {
  const permisos = ['configuracion.ver', 'fabricacion.ordenes.ver', 'fabricacion.ordenes.costos.ver'];
  await interceptarApi(page, permisos, {
    politicaContableE2E: true,
    produccionSelectorPaginasE2E: true,
    demorarPrevisualizacionProduccionEmpresaAE2E: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: { [empresa.id]: permisos, [segundaEmpresa.id]: permisos },
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');
  const orden = page.getByLabel('Orden de producción', { exact: true });
  await page.getByRole('button', { name: 'Página siguiente de orden de producción' }).click();
  await orden.selectOption('251');
  await page.getByLabel('Unidades procesadas').fill('10');
  await page.getByLabel('Unidades conformes').fill('8');
  await page.getByLabel('Capacidad normal', { exact: true }).fill('20');

  const respuestaPrevia = page.waitForResponse((respuesta) => respuesta.url().endsWith('/fabricacion/ordenes/251/costos-preliminares'));
  await page.getByRole('button', { name: 'Calcular vista previa' }).click();
  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));
  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await respuestaPrevia;

  await navegarA(page, 'Política contable');
  await expect(orden).toHaveValue('');
  await expect(orden).toContainText('OP-EMPRESA-B');
  await expect(page.getByRole('heading', { name: 'Resultado preliminar · OP-E2E-26' })).toHaveCount(0);
});

test('previsualiza costos usando recepciones vinculadas sin enviar empresas ni líneas manuales', async ({ page }) => {
  const api = await interceptarApi(page, [
    'configuracion.ver', 'compras.ver', 'compras.facturas.ver', 'compras.importaciones.ver',
  ], { politicaContableE2E: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  const fuente = page.getByLabel('Fuente de recepción para la vista previa de importación', { exact: true });
  await expect(fuente).toBeVisible();
  await expect(fuente).toContainText('BL-IMPORTACION-E2E');
  await fuente.selectOption('71');
  await page.getByLabel('Importe', { exact: true }).fill('24.00');
  await page.getByRole('button', { name: 'Calcular vista previa' }).first().click();

  await expect(page.getByRole('heading', { name: 'Resultado · preliminar no contabilizado' })).toBeVisible();
  await expect(page.getByText('REC-701-DET-800')).toBeVisible();
  expect(api.politicaContable.importacionesDesdeEmbarque).toEqual([{
    path: '/api/compras/embarques/71/costos-importacion/previsualizar',
    body: { conceptos_costos: [{
      tipo: 'flete', importe: '24.00', moneda: 'PEN', fecha_reconocimiento: expect.any(String),
      base_distribucion: 'cantidad', directamente_atribuible: true, necesario_para_proceso_siguiente: false,
    }] },
  }]);
  expect(api.politicaContable.importacionesDesdeEmbarque[0].body).not.toHaveProperty('empresa_id');
  expect(api.politicaContable.importacionesDesdeEmbarque[0].body).not.toHaveProperty('lineas_destino');
});

test('al cambiar empresa se descarta el embarque de importación seleccionado y su resultado', async ({ page }) => {
  const permisos = ['configuracion.ver', 'compras.ver', 'compras.facturas.ver', 'compras.importaciones.ver'];
  const api = await interceptarApi(page, permisos, {
    politicaContableE2E: true,
    empresas: [empresa, segundaEmpresa],
    permisosPorEmpresa: { [empresa.id]: permisos, [segundaEmpresa.id]: permisos },
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  const fuente = page.getByLabel('Fuente de recepción para la vista previa de importación', { exact: true });
  await expect(fuente).toContainText('BL-IMPORTACION-E2E');
  await fuente.selectOption('71');
  await page.getByLabel('Empresa activa').selectOption(String(segundaEmpresa.id));

  await expect(page.getByLabel('Empresa activa')).toHaveValue(String(segundaEmpresa.id));
  await navegarA(page, 'Política contable');
  await expect(fuente).toHaveValue('');
  await expect(fuente).toContainText('BL-EMPRESA-B');
  await expect(fuente).not.toContainText('BL-IMPORTACION-E2E');
  expect([...new Set(api.solicitudes.filter(({ path }) => path === '/api/compras/embarques').map(({ empresa_id_efectiva }) => empresa_id_efectiva))]).toEqual([empresa.id, segundaEmpresa.id]);
});

test('busca y pagina embarques con el selector remoto sin enviar empresa_id', async ({ page }) => {
  const api = await interceptarApi(page, [
    'configuracion.ver', 'compras.ver', 'compras.facturas.ver', 'compras.importaciones.ver',
  ], { politicaContableE2E: true, importacionesSelectorPaginasE2E: true });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  const fuente = page.getByLabel('Fuente de recepción para la vista previa de importación', { exact: true });
  const busqueda = page.getByLabel('Buscar fuente de recepción para la vista previa de importación', { exact: true });
  await expect(page.getByText('26 resultados · página 1 de 2')).toBeVisible();
  await page.getByRole('button', { name: 'Página siguiente de fuente de recepción para la vista previa de importación' }).click();
  await expect(fuente).toContainText('BL-IMPORTACION-26');
  await fuente.selectOption('126');

  await busqueda.fill('BL-IMPORTACION-26');
  await expect(page.getByText('1 resultados · página 1 de 1')).toBeVisible();
  await expect(fuente).toHaveValue('126');
  const consultas = api.solicitudes.filter(({ path }) => path === '/api/compras/embarques');
  expect(consultas.some(({ query }) => new URLSearchParams(query).get('page') === '2')).toBe(true);
  expect(consultas.some(({ query }) => new URLSearchParams(query).get('buscar') === 'BL-IMPORTACION-26')).toBe(true);
  expect(consultas.every(({ query }) => !new URLSearchParams(query).has('empresa_id'))).toBe(true);
});

test('suscripcion de solo lectura bloquea cambios y simulaciones de politica contable', async ({ page }) => {
  await interceptarApi(page, ['configuracion.ver', 'configuracion.gestionar', 'compras.ver', 'compras.facturas.ver'], {
    politicaContableE2E: true,
    suscripcion: { estado: 'vencida', puede_escribir: false, solo_lectura: true },
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Política contable');

  await expect(page.getByRole('button', { name: 'Guardar nueva versión en borrador' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Calcular vista previa' })).toHaveCount(0);
  await expect(page.getByText('Tu rol no puede editar la configuración contable de esta empresa.')).toBeVisible();
});

test('política contable conserva sus formularios dentro de un viewport móvil', async ({ page }) => {
  await interceptarApi(page, ['configuracion.ver', 'configuracion.gestionar', 'compras.ver', 'compras.facturas.ver'], {
    politicaContableE2E: true,
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await page.screenshot({ path: 'test-results/terceros-form-layout.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await navegarA(page, 'Política contable');
  await expect(page.getByRole('heading', { name: 'Política contable' })).toBeVisible();

  const dimensiones = await page.evaluate(() => ({ anchoContenido: document.documentElement.scrollWidth, anchoViewport: window.innerWidth }));
  expect(dimensiones.anchoContenido).toBeLessThanOrEqual(dimensiones.anchoViewport);
  await expect(page.getByLabel('Base de distribución predeterminada')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Calcular vista previa' })).toBeVisible();
});


test('exporta el catalogo completo de terceros con los filtros visibles y permisos', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver', 'reportes.exportar']);
  const exportaciones = [];
  await page.route('**/api/terceros/exportar**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    exportaciones.push({ path: url.pathname, query: url.searchParams, autorizacion: solicitud.headers().authorization });
    await route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFtercero_id,razon_social\r\n91,Cliente exportado\r\n' });
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Clientes y proveedores');
  await expect(page.getByRole('button', { name: 'Exportar terceros CSV' })).toBeVisible();

  await page.getByRole('textbox', { name: 'Buscar registros' }).fill('Cliente exportado');
  await page.getByRole('combobox', { name: 'Filtrar registros por estado' }).selectOption('0');
  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar terceros CSV' }).click();
  expect((await descarga).suggestedFilename()).toMatch(/^terceros_\d{4}-\d{2}-\d{2}\.csv$/);

  expect(exportaciones).toHaveLength(1);
  expect(exportaciones[0].path).toBe('/api/terceros/exportar');
  expect(exportaciones[0].autorizacion).toBe('Bearer pat-ui-e2e');
  expect(exportaciones[0].query.get('buscar')).toBe('Cliente exportado');
  expect(exportaciones[0].query.get('activo')).toBe('0');
  expect(exportaciones[0].query.has('empresa_id')).toBe(false);
  expect(exportaciones[0].query.has('page')).toBe(false);
  expect(exportaciones[0].query.has('por_pagina')).toBe(false);
});


test('oculta exportacion de terceros sin permiso de reporte', async ({ page }) => {
  await interceptarApi(page, ['terceros.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Clientes y proveedores');
  await expect(page.getByRole('button', { name: 'Exportar terceros CSV' })).toHaveCount(0);
});


test('exporta el catalogo de productos y servicios con filtros visibles', async ({ page }) => {
  await interceptarApi(page, ['productos.ver', 'reportes.exportar']);
  const exportaciones = [];
  await page.route('**/api/productos/exportar**', async (route) => {
    const solicitud = route.request();
    const url = new URL(solicitud.url());
    exportaciones.push({ path: url.pathname, query: url.searchParams, autorizacion: solicitud.headers().authorization });
    await route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFproducto_id,codigo_interno,nombre\r\n7,SKU-01,Servicio demo\r\n' });
  });
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Productos y servicios');
  await expect(page.getByRole('button', { name: 'Exportar catálogo CSV' })).toBeVisible();

  await page.getByRole('textbox', { name: 'Buscar registros' }).fill('Servicio demo');
  await page.getByRole('combobox', { name: 'Filtrar productos por tipo' }).selectOption('servicio');
  await page.getByRole('combobox', { name: 'Filtrar registros por estado' }).selectOption('1');
  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar catálogo CSV' }).click();
  expect((await descarga).suggestedFilename()).toMatch(/^catalogo_productos_\d{4}-\d{2}-\d{2}\.csv$/);

  expect(exportaciones).toHaveLength(1);
  expect(exportaciones[0].path).toBe('/api/productos/exportar');
  expect(exportaciones[0].autorizacion).toBe('Bearer pat-ui-e2e');
  expect(exportaciones[0].query.get('buscar')).toBe('Servicio demo');
  expect(exportaciones[0].query.get('tipo')).toBe('servicio');
  expect(exportaciones[0].query.get('activo')).toBe('1');
  expect(exportaciones[0].query.has('empresa_id')).toBe(false);
  expect(exportaciones[0].query.has('page')).toBe(false);
  expect(exportaciones[0].query.has('por_pagina')).toBe(false);
});

test('oculta la exportacion del catalogo sin permiso de reportes', async ({ page }) => {
  await interceptarApi(page, ['productos.ver']);
  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Productos y servicios');
  await expect(page.getByRole('button', { name: 'Exportar catálogo CSV' })).toHaveCount(0);
});

test('prepara un comprobante contable preliminar desde el flujo empresarial', async ({ page }) => {
  const api = await interceptarApi(page, [
    'contabilidad.cuentas.ver', 'contabilidad.periodos.ver', 'contabilidad.comprobantes.ver',
    'contabilidad.comprobantes.borrador.crear', 'contabilidad.comprobantes.borrador.editar',
    'contabilidad.comprobantes.borrador.cancelar', 'contabilidad.reglas_integracion.ver',
    'contabilidad.reglas_integracion.gestionar', 'reportes.exportar',
  ]);
  const cuentas = [
    { id: 901, codigo: '6101', nombre: 'Gastos operativos', activo: true },
    { id: 902, codigo: '4211', nombre: 'Obligaciones preliminares', activo: true },
  ];
  const periodo = { id: 903, anio: 2026, mes: 12, estado: 'abierto', fecha_inicio: '2026-12-01', fecha_fin: '2026-12-31' };
  const estado = { cuerpo: null, actualizacion: null, cancelacion: null, comprobantes: [], regla: null, reglaCuerpo: null, consultasBalanza: [], exportacionesBalanza: [] };
  const paginada = (datos) => ({ data: datos, current_page: 1, last_page: 1, per_page: 25, total: datos.length });
  await page.route('**/api/contabilidad/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const responder = (status, body) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
    if (path === '/api/contabilidad/cuentas' && request.method() === 'GET') return responder(200, { cuentas_contables: paginada(cuentas) });
    if (path === '/api/contabilidad/periodos' && request.method() === 'GET') return responder(200, { periodos_contables: paginada([periodo]) });
    if (path === '/api/contabilidad/comprobantes-borrador' && request.method() === 'GET') return responder(200, { comprobantes_contables_borrador: paginada(estado.comprobantes) });
    const detalleBorrador = path.match(/^\/api\/contabilidad\/comprobantes-borrador\/(\d+)$/);
    if (detalleBorrador && request.method() === 'GET') {
      const comprobante = estado.comprobantes.find((item) => Number(item.id) === Number(detalleBorrador[1]));
      return comprobante ? responder(200, { comprobante_contable_borrador: comprobante }) : responder(404, { message: 'No encontrado.' });
    }
    if (path === '/api/contabilidad/reglas-integracion' && request.method() === 'GET') return responder(200, { reglas_integracion_contable_preliminares: paginada(estado.regla ? [estado.regla] : []) });
    if (path === '/api/contabilidad/reglas-integracion' && request.method() === 'POST') {
      estado.reglaCuerpo = request.postDataJSON();
      estado.regla = { id: 905, codigo: estado.reglaCuerpo.codigo, nombre: estado.reglaCuerpo.nombre, descripcion: estado.reglaCuerpo.descripcion, modulo_origen: estado.reglaCuerpo.modulo_origen, evento_origen: estado.reglaCuerpo.evento_origen, cuenta_debe: { id: 901, codigo: '6101', nombre: 'Gastos operativos', activo: true }, cuenta_haber: { id: 902, codigo: '4211', nombre: 'Obligaciones preliminares', activo: true }, estado_revision: 'pendiente_validacion_profesional', activada: false };
      return responder(201, { message: 'Regla pendiente de validación.', regla_integracion_contable_preliminar: estado.regla });
    }
    if (path === '/api/contabilidad/reportes/balanza-preliminar' && request.method() === 'GET') {
      const url = new URL(request.url());
      estado.consultasBalanza.push(url);
      const vigentes = estado.comprobantes.filter((comprobante) => comprobante.estado === 'borrador');
      return responder(200, { balanza_preliminar: {
        periodo: { id: 903, anio: 2026, mes: 12, estado: 'abierto' }, solo_borradores: true, oficial: false,
        monedas: vigentes.length ? [{ codigo_moneda: 'PEN', cantidad_comprobantes: vigentes.length, total_debe: '125.50', total_haber: '125.49', descuadre: '0.01', cuadrada: false, cuentas: [{ cuenta_contable_id: 901, codigo: '6101', nombre: 'Gastos operativos', debe: '125.50', haber: '0.00', saldo_neto: '125.50' }, { cuenta_contable_id: 902, codigo: '4211', nombre: 'Obligaciones preliminares', debe: '0.00', haber: '125.49', saldo_neto: '-125.49' }] }] : [],
      } });
    }
    if (path === '/api/contabilidad/reportes/balanza-preliminar/exportar' && request.method() === 'GET') {
      estado.exportacionesBalanza.push(new URL(request.url()));
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFFperiodo,moneda,codigo_cuenta,cuenta,debe,haber\\r\\n' });
    }
    if (path === '/api/contabilidad/periodos/903/comprobantes-borrador' && request.method() === 'POST') {
      estado.cuerpo = request.postDataJSON();
      estado.comprobantes = [{ id: 904, periodo_contable_id: 903, fecha: estado.cuerpo.fecha, glosa: estado.cuerpo.glosa, codigo_moneda: estado.cuerpo.codigo_moneda, total_debe: '125.50', total_haber: '125.50', descuadre: '0.00', estado: 'borrador', cancelacion: null, lineas: [{ id: 906, cuenta_contable_id: 901, centro_costo_id: null, glosa: 'Debe', debe: '125.50', haber: '0.00' }, { id: 907, cuenta_contable_id: 902, centro_costo_id: null, glosa: 'Haber', debe: '0.00', haber: '125.50' }], periodo }];
      return responder(201, { message: 'Comprobante preliminar guardado.', comprobante_contable_borrador: estado.comprobantes[0] });
    }
    if (path === '/api/contabilidad/comprobantes-borrador/904' && request.method() === 'PUT') {
      estado.actualizacion = request.postDataJSON();
      estado.comprobantes[0] = { ...estado.comprobantes[0], ...estado.actualizacion, lineas: estado.actualizacion.lineas.map((linea, index) => ({ ...linea, id: 906 + index })), total_debe: '130.00', total_haber: '130.00', descuadre: '0.00', periodo };
      return responder(200, { message: 'Borrador actualizado.', comprobante_contable_borrador: estado.comprobantes[0] });
    }
    if (path === '/api/contabilidad/comprobantes-borrador/904/cancelar' && request.method() === 'POST') {
      estado.cancelacion = request.postDataJSON();
      estado.comprobantes[0] = { ...estado.comprobantes[0], estado: 'cancelado', cancelacion: { id: 908, motivo: estado.cancelacion.motivo, usuario: { id: usuario.id, nombre: usuario.name } } };
      return responder(200, { message: 'Borrador cancelado con auditoría.', repetida: false, comprobante_contable_borrador: estado.comprobantes[0] });
    }
    return responder(200, {});
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Contabilidad preliminar');
  await expect(page.getByRole('heading', { name: /Preparaci/ })).toBeVisible();
  await expect(page.getByRole('note').filter({ hasText: 'No se publican' })).toBeVisible();
  const reglas = page.getByRole('region', { name: 'Reglas de integración preliminares' });
  await reglas.getByLabel('Código de referencia').fill('VENTA-PRELIMINAR');
  await reglas.getByLabel('Nombre').fill('Documento de venta confirmado');
  await reglas.getByLabel('Módulo de origen').selectOption('ventas');
  await reglas.getByLabel('Evento de referencia').fill('documento.confirmado');
  await reglas.getByLabel('Cuenta de debe').selectOption('901');
  await reglas.getByLabel('Cuenta de haber').selectOption('902');
  await reglas.getByRole('button', { name: 'Guardar para revisión' }).click();
  await expect(reglas.getByText('VENTA-PRELIMINAR')).toBeVisible();
  await expect(reglas.getByText('Pendiente profesional')).toBeVisible();
  expect(estado.reglaCuerpo).not.toHaveProperty('empresa_id');
  expect(estado.reglaCuerpo).not.toHaveProperty('activar');
  expect(estado.reglaCuerpo).toMatchObject({ modulo_origen: 'ventas', evento_origen: 'documento.confirmado', cuenta_debe_id: 901, cuenta_haber_id: 902 });
  await page.getByLabel('Periodo abierto').selectOption('903');
  await page.getByLabel('Fecha', { exact: true }).fill('2026-12-23');
  await page.getByLabel('Glosa', { exact: true }).fill('Registro preliminar de prueba');
  await page.getByLabel('Cuenta de línea 1').selectOption('901');
  await page.getByLabel('Importe de línea 1').fill('125.50');
  await page.getByLabel('Cuenta de línea 2').selectOption('902');
  await page.getByLabel('Importe de línea 2').fill('125.50');
  await page.getByRole('button', { name: 'Guardar borrador' }).click();
  await expect(page.getByText('Registro preliminar de prueba')).toBeVisible();
  expect(estado.cuerpo).not.toHaveProperty('empresa_id');
  expect(estado.cuerpo).toMatchObject({ fecha: '2026-12-23', codigo_moneda: 'PEN', glosa: 'Registro preliminar de prueba' });
  expect(estado.cuerpo.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  expect(estado.cuerpo.lineas).toHaveLength(2);
  expect(estado.cuerpo.lineas[0]).toMatchObject({ cuenta_contable_id: 901, debe: '125.50', haber: '0' });
  expect(estado.cuerpo.lineas[1]).toMatchObject({ cuenta_contable_id: 902, debe: '0', haber: '125.50' });
  await page.getByRole('button', { name: 'Editar borrador 904' }).click();
  await expect(page.getByRole('heading', { name: 'Editar borrador 904' })).toBeVisible();
  await page.locator('.accounting-draft-form').getByLabel('Glosa', { exact: true }).fill('Registro preliminar corregido');
  await page.getByRole('button', { name: 'Guardar cambios' }).click();
  await expect(page.getByText('Registro preliminar corregido')).toBeVisible();
  expect(estado.actualizacion).toMatchObject({ fecha: '2026-12-23', codigo_moneda: 'PEN', glosa: 'Registro preliminar corregido' });
  expect(estado.actualizacion).not.toHaveProperty('empresa_id');
  expect(estado.actualizacion).not.toHaveProperty('clave_idempotencia');
  await page.getByRole('button', { name: 'Cancelar borrador 904' }).click();
  await page.getByLabel('Motivo para cancelar el borrador 904').fill('Documento preliminar duplicado');
  await page.getByRole('button', { name: 'Confirmar cancelación' }).click();
  await expect(page.getByText(/cancelado.*Motivo: Documento preliminar duplicado/)).toBeVisible();
  expect(estado.cancelacion).toMatchObject({ motivo: 'Documento preliminar duplicado' });
  expect(estado.cancelacion).not.toHaveProperty('empresa_id');
  expect(estado.cancelacion.clave_idempotencia).toMatch(/^[0-9a-f-]{36}$/i);
  await page.getByLabel('Periodo de borradores').selectOption('903');
  await page.getByRole('button', { name: 'Consultar balanza' }).click();
  await expect(page.getByRole('heading', { name: 'Balanza preliminar por borradores' })).toBeVisible();
  await expect(page.getByText('Sin líneas de borrador')).toBeVisible();
  const exportacion = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar balanza CSV' }).click();
  expect((await exportacion).suggestedFilename()).toBe('balanza_preliminar_2026_12.csv');
  expect(estado.consultasBalanza).toHaveLength(1);
  expect(estado.consultasBalanza[0].searchParams.get('periodo_contable_id')).toBe('903');
  expect(estado.consultasBalanza[0].searchParams.has('empresa_id')).toBe(false);
  expect(estado.exportacionesBalanza).toHaveLength(1);
  expect(estado.exportacionesBalanza[0].searchParams.has('empresa_id')).toBe(false);
  expect(api.selecciones).toEqual([{ empresa_id: empresa.id }]);
});

test('consulta y exporta avance operativo de fabricación sin asumir costo o inventario terminado', async ({ page }) => {
  await interceptarApi(page, ['reportes.ver', 'reportes.exportar', 'fabricacion.ordenes.ver']);
  const consultas = [];
  const exportaciones = [];
  const orden = { codigo: 'OF-E2E-01', estado: 'en_proceso', fecha_programada: '2026-12-23', producto_codigo: 'P-E2E', producto_nombre: 'Producto en proceso', unidad: 'UND', cantidad_objetivo: '10.000000', cantidad_reportada_preliminar: '4.000000', cantidad_pendiente_preliminar: '6.000000', cantidad_reserva_pendiente: '2.000000', cantidad_consumida_material: '3.500000', cantidad_mermada_material: '0.500000' };
  await page.route('**/api/reportes/fabricacion/ordenes**', async (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname.endsWith('/exportar')) {
      exportaciones.push(url);
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=UTF-8', body: '\uFEFForden,estado,cantidad_reportada_preliminar\\r\\nOF-E2E-01,en_proceso,4.000000\\r\\n' });
    }
    consultas.push(url);
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ reporte: { ordenes: { data: [orden], current_page: 1, last_page: 1, per_page: 25, total: 1 } } }) });
  });

  await iniciarSesionYSeleccionarEmpresa(page);
  await navegarA(page, 'Reporte de fabricacion');
  await expect(page.getByRole('heading', { name: /Avance de/ })).toBeVisible();
  await expect(page.getByText(/No representa recepci/i)).toBeVisible();
  await expect(page.getByText('OF-E2E-01')).toBeVisible();
  const descarga = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Exportar CSV' }).click();
  expect((await descarga).suggestedFilename()).toBe('reporte_fabricacion_operativa.csv');
  expect(consultas.length).toBeGreaterThan(0);
  expect(consultas[0].searchParams.has('empresa_id')).toBe(false);
  expect(exportaciones).toHaveLength(1);
  expect(exportaciones[0].searchParams.has('empresa_id')).toBe(false);
  expect(exportaciones[0].searchParams.has('desde')).toBe(true);
  expect(exportaciones[0].searchParams.has('hasta')).toBe(true);
});
