import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest } from './api.js';
import { fechaISOEnZona, primerDiaDelMesISO, rangoFechasDentroDeLimite } from './fechasEmpresa.js';

const DIMENSIONES = [
  ['cliente', 'Cliente'],
  ['vendedor', 'Solicitante operativo'],
  ['producto', 'Producto'],
  ['sucursal', 'Sucursal de despacho'],
];

export default function ReportesEmpresarialesPanel({ token, company, permissions = [] }) {
  const puedeVerReportes = permissions.includes('reportes.ver');
  const puedeVerVentas = permissions.includes('ventas.ver');
  const puedeVerDocumentos = permissions.includes('ventas.documentos_financieros.ver');
  const puedeVerCompras = permissions.includes('compras.ver');
  const puedeVerInventario = permissions.includes('inventario.ver');
  const puedeVerTesoreria = permissions.includes('caja.ver') || permissions.includes('bancos.ver');
  const puedeCargar = puedeVerReportes && (puedeVerVentas || puedeVerCompras || puedeVerTesoreria || puedeVerInventario);
  const [desde, setDesde] = useState(() => primerDiaDelMesISO(fechaISOEnZona(new Date(), company?.zona_horaria)));
  const [hasta, setHasta] = useState(() => fechaISOEnZona(new Date(), company?.zona_horaria));
  const [moneda, setMoneda] = useState('');
  const [dimension, setDimension] = useState(puedeVerDocumentos ? 'cliente' : 'sucursal');
  const [vista, setVista] = useState(() => puedeVerVentas ? 'dimensiones' : puedeVerCompras ? 'pendientes' : puedeVerTesoreria ? 'tesoreria' : 'rotacion');
  const [reporte, setReporte] = useState(null);
  const [pendientes, setPendientes] = useState(null);
  const [flujo, setFlujo] = useState(null);
  const [compras, setCompras] = useState(null);
  const [rotacion, setRotacion] = useState(null);
  const [fechaCorte, setFechaCorte] = useState(() => fechaISOEnZona(new Date(), company?.zona_horaria));
  const [almacenId, setAlmacenId] = useState('');
  const [productoId, setProductoId] = useState('');
  const [loading, setLoading] = useState(false);
  const [exportando, setExportando] = useState(false);
  const [error, setError] = useState('');
  const [errorExportacion, setErrorExportacion] = useState('');
  const requestId = useRef(0);
  const dimensionEfectiva = !puedeVerDocumentos && dimension !== 'sucursal' ? 'sucursal' : dimension;
  const puedeExportar = permissions.includes('reportes.exportar') && (
    vista === 'dimensiones'
      ? puedeVerVentas && (dimensionEfectiva === 'sucursal' || puedeVerDocumentos)
      : vista === 'pendientes'
        ? puedeVerVentas || puedeVerCompras
        : vista === 'tesoreria'
          ? puedeVerTesoreria
          : vista === 'rotacion'
            ? puedeVerInventario
            : puedeVerCompras
  );

  const cargar = useCallback(async () => {
    if (!puedeCargar) return;
    const id = ++requestId.current;
    setLoading(true);
    setError('');
    setReporte(null);
    setPendientes(null);
    setFlujo(null);
    setCompras(null);
    setRotacion(null);
    if (!rangoFechasDentroDeLimite(desde, hasta)) {
      setError('Selecciona un periodo válido de hasta 366 días.');
      setLoading(false);
      return;
    }
    const filtros = new URLSearchParams({ desde, hasta, por_pagina: '100' });
    if (moneda && vista !== 'rotacion') filtros.set('moneda', moneda);
    try {
      if (vista === 'dimensiones') {
        if (!puedeVerVentas || (dimensionEfectiva !== 'sucursal' && !puedeVerDocumentos)) {
          setLoading(false);
          return;
        }
        filtros.set('dimension', dimensionEfectiva);
        const resultado = await apiRequest(`/reportes/ventas/dimensiones?${filtros}`, { token });
        if (id === requestId.current) setReporte(resultado?.reporte ?? null);
      } else if (vista === 'pendientes') {
        if (!puedeVerVentas && !puedeVerCompras) {
          setLoading(false);
          return;
        }
        const resultado = await apiRequest(`/reportes/pendientes-operativos?${filtros}`, { token });
        if (id === requestId.current) setPendientes(resultado?.reporte ?? null);
      } else if (vista === 'tesoreria') {
        if (!puedeVerTesoreria) {
          setLoading(false);
          return;
        }
        const resultado = await apiRequest(`/reportes/tesoreria/flujo?${filtros}`, { token });
        if (id === requestId.current) setFlujo(resultado?.reporte ?? null);
      } else if (vista === 'rotacion') {
        if (!puedeVerInventario) return;
        if (fechaCorte) filtros.set('fecha_corte', fechaCorte);
        if (almacenId) filtros.set('almacen_id', almacenId);
        if (productoId) filtros.set('producto_id', productoId);
        const resultado = await apiRequest(`/reportes/inventario/rotacion-reposicion?${filtros}`, { token });
        if (id === requestId.current) setRotacion(resultado?.reporte ?? null);
      } else {
        if (!puedeVerCompras) return;
        filtros.set('dimension', vista === 'compras_producto' ? 'producto' : 'proveedor');
        const resultado = await apiRequest(`/reportes/compras/dimensiones?${filtros}`, { token });
        if (id === requestId.current) setCompras(resultado?.reporte ?? null);
      }
    } catch (requestError) {
      if (id === requestId.current && requestError.status !== 401) setError(requestError.message || 'No se pudo cargar el reporte.');
    } finally {
      if (id === requestId.current) setLoading(false);
    }
  }, [desde, hasta, moneda, vista, dimensionEfectiva, puedeCargar, puedeVerVentas, puedeVerCompras, puedeVerDocumentos, puedeVerTesoreria, puedeVerInventario, fechaCorte, almacenId, productoId, token]);

  async function exportar() {
    if (!puedeExportar || !rangoFechasDentroDeLimite(desde, hasta) || exportando) return;
    setExportando(true);
    setErrorExportacion('');
    const filtros = new URLSearchParams({ desde, hasta });
    if (moneda) filtros.set('moneda', moneda);
    let ruta;
    if (vista === 'dimensiones') {
      filtros.set('dimension', dimensionEfectiva);
      ruta = `/reportes/ventas/dimensiones/exportar?${filtros}`;
    } else if (vista === 'pendientes') {
      ruta = `/reportes/pendientes-operativos/exportar?${filtros}`;
    } else if (vista === 'tesoreria') {
      ruta = `/reportes/tesoreria/flujo/exportar?${filtros}`;
    } else if (vista === 'rotacion') {
      if (fechaCorte) filtros.set('fecha_corte', fechaCorte);
      if (almacenId) filtros.set('almacen_id', almacenId);
      if (productoId) filtros.set('producto_id', productoId);
      ruta = `/reportes/inventario/rotacion-reposicion/exportar?${filtros}`;
    } else {
      filtros.set('dimension', vista === 'compras_producto' ? 'producto' : 'proveedor');
      ruta = `/reportes/compras/dimensiones/exportar?${filtros}`;
    }

    try {
      const blob = await apiBlob(ruta, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `camdix_${vista}_${desde}_${hasta}.csv`;
      enlace.style.display = 'none';
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (requestError) {
      if (requestError.status !== 401) setErrorExportacion(requestError.message || 'No se pudo exportar el reporte.');
    } finally {
      setExportando(false);
    }
  }

  useEffect(() => {
    // El reporte se actualiza al cambiar los filtros o el contexto de permisos.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    cargar();
    return () => { requestId.current += 1; };
  }, [cargar, company?.id]);

  if (!puedeCargar) return null;

  return <section className="report-panel report-wide" aria-labelledby="reportes-empresariales-titulo">
    <header>
      <div><span className="eyebrow">CONSULTAS POR DIMENSIÓN Y PENDIENTES</span><h2 id="reportes-empresariales-titulo">Consultas comerciales operativas</h2></div>
      <div className="page-heading-actions">
        {puedeExportar && <button type="button" className="secondary-button" onClick={exportar} disabled={loading || exportando || !rangoFechasDentroDeLimite(desde, hasta)} aria-busy={exportando}>{exportando ? 'Exportando…' : 'Exportar CSV'}</button>}
        <button type="button" className="secondary-button" onClick={cargar} disabled={loading}>{loading ? 'Actualizando…' : 'Actualizar'}</button>
      </div>
    </header>
    <div className="report-filters" aria-label="Filtros de reportes comerciales">
      <label className="form-field">Desde<input aria-label="Inicio de consulta comercial" type="date" value={desde} onChange={(event) => setDesde(event.target.value)} /></label>
      <label className="form-field">Hasta<input aria-label="Fin de consulta comercial" type="date" value={hasta} onChange={(event) => setHasta(event.target.value)} /></label>
      {vista !== 'rotacion' && <label className="form-field">Moneda<select value={moneda} onChange={(event) => setMoneda(event.target.value)}><option value="">Todas, separadas</option><option value="PEN">PEN</option><option value="USD">USD</option></select></label>}
      <label className="form-field">Consulta<select value={vista} onChange={(event) => setVista(event.target.value)}>{puedeVerVentas && <option value="dimensiones">Ventas por dimension</option>}{(puedeVerVentas || puedeVerCompras) && <option value="pendientes">Despachos y recepciones pendientes</option>}{puedeVerTesoreria && <option value="tesoreria">Flujo operativo de tesoreria</option>}{puedeVerCompras && <><option value="compras_proveedor">Compras recibidas por proveedor</option><option value="compras_producto">Compras recibidas por producto</option></>}{puedeVerInventario && <option value="rotacion">Rotacion y reposicion</option>}</select></label>
      {vista === 'dimensiones' && <label className="form-field">Dimensión<select value={dimensionEfectiva} onChange={(event) => setDimension(event.target.value)}>{DIMENSIONES.filter(([clave]) => clave === 'sucursal' || puedeVerDocumentos).map(([clave, etiqueta]) => <option value={clave} key={clave}>{etiqueta}</option>)}</select></label>}
      {vista === 'rotacion' && <><label className="form-field">Corte de existencias<input type="date" value={fechaCorte} onChange={(event) => setFechaCorte(event.target.value)} /></label><label className="form-field">Almacen ID opcional<input inputMode="numeric" pattern="[0-9]*" value={almacenId} onChange={(event) => setAlmacenId(event.target.value.replace(/\D/g, ''))} /></label><label className="form-field">Producto ID opcional<input inputMode="numeric" pattern="[0-9]*" value={productoId} onChange={(event) => setProductoId(event.target.value.replace(/\D/g, ''))} /></label></>}
    </div>
    {error && <p className="form-error" role="alert">{error}</p>}
    {errorExportacion && <p className="form-error" role="alert">{errorExportacion}</p>}
    {loading && <p role="status" aria-live="polite">Cargando reporte…</p>}

    {vista === 'dimensiones' && reporte && <>
      <p className="installments-help">Periodo {reporte.periodo?.desde ?? desde} a {reporte.periodo?.hasta ?? hasta}. {reporte.naturaleza}</p>
      {reporte.atribucion_vendedor && <p className="report-caveat">{reporte.atribucion_vendedor}</p>}
      {dimensionEfectiva === 'sucursal' ? <>
        {(reporte.datos ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Despachos físicos agrupados por sucursal de snapshot y moneda</caption><thead><tr><th>Sucursal</th><th>Moneda</th><th>Despachos</th><th>Cantidad física</th><th>Cobrable</th><th>Bonificada</th><th>Referencia sin impuestos</th></tr></thead><tbody>{reporte.datos.map((fila) => <tr key={`${fila.sucursal_id ?? 'sin-sucursal'}-${fila.moneda}`}><td>{fila.sucursal}</td><td>{fila.moneda}</td><td>{fila.cantidad_despachos}</td><td>{fila.cantidad_despachada}</td><td>{fila.cantidad_cobrable}</td><td>{fila.cantidad_bonificada}</td><td>{fila.importe_referencial_sin_impuestos}</td></tr>)}</tbody></table></div> : <Empty text="No hay despachos físicos en el periodo." />}
        {(reporte.servicios_sin_sucursal ?? []).length > 0 && <div className="report-table-scroll"><table><caption className="sr-only">Servicios atendidos que no tienen sucursal física</caption><thead><tr><th>Servicios sin sucursal</th><th>Moneda del pedido</th><th>Entregas</th><th>Cantidad atendida</th></tr></thead><tbody>{reporte.servicios_sin_sucursal.map((fila) => <tr key={fila.moneda}><td>Sin sucursal</td><td>{fila.moneda}</td><td>{fila.entregas_servicio}</td><td>{fila.cantidad_atendida}</td></tr>)}</tbody></table></div>}
      </> : (reporte.datos ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Importes de documentos comerciales no fiscales confirmados agrupados por dimensión y moneda</caption><thead><tr><th>{dimension === 'vendedor' ? 'Solicitante operativo' : dimension === 'producto' ? 'Código producto' : 'Cliente'}</th><th>Moneda</th><th>Documentos</th><th>Subtotal</th><th>Descuento</th><th>Impuesto registrado</th><th>Notas de crédito</th><th>Notas de débito</th><th>Neto operativo</th><th>Bonificado físico</th></tr></thead><tbody>{reporte.datos.map((fila) => <tr key={`${fila.dimension_id}-${fila.moneda}`}><td>{fila.dimension}</td><td>{fila.moneda}</td><td>{fila.cantidad_documentos}</td><td>{fila.subtotal}</td><td>{fila.descuento}</td><td>{fila.impuesto_registrado}</td><td>{fila.importe_notas_credito_no_revertidas ?? '—'}</td><td>{fila.importe_notas_debito_no_revertidas ?? '—'}</td><td><strong>{fila.venta_neta_operativa ?? (dimensionEfectiva === 'producto' ? 'No asignable por producto' : 'Requiere lectura CxC')}</strong></td><td>{fila.cantidad_bonificada_despachada}</td></tr>)}</tbody></table></div> : <Empty text="No hay documentos confirmados en el periodo." />}
      <p className="report-caveat">Fuente: {reporte.fuente}. Los importes nunca se suman entre monedas; el catálogo tributario interno no convierte este documento comercial en comprobante fiscal.</p>
    </>}

    {vista === 'pendientes' && pendientes && <>
      <p className="installments-help">{pendientes.naturaleza} Los filtros de fecha aplican a la fecha de la orden, no a una fecha de vencimiento.</p>
      {pendientes.despachos_pendientes && <article><h3>Despachos de venta pendientes</h3>{pendientes.despachos_pendientes.datos.length ? <div className="report-table-scroll"><table><caption className="sr-only">Líneas de pedidos aprobados con cantidad pendiente de despacho</caption><thead><tr><th>Pedido</th><th>Fecha</th><th>Cliente</th><th>Código</th><th>Producto o servicio</th><th>Moneda</th><th>Pendiente</th></tr></thead><tbody>{pendientes.despachos_pendientes.datos.map((fila) => <tr key={`${fila.pedido_id}-${fila.codigo_producto}`}><td>{fila.pedido}</td><td>{fila.fecha}</td><td>{fila.cliente}</td><td>{fila.codigo_producto}</td><td>{fila.nombre_producto}</td><td>{fila.moneda}</td><td>{fila.cantidad_pendiente} {fila.simbolo_unidad}</td></tr>)}</tbody></table></div> : <Empty text="No hay líneas pendientes de despacho." />}</article>}
      {pendientes.recepciones_pendientes && <article><h3>Recepciones de compra pendientes</h3>{pendientes.recepciones_pendientes.datos.length ? <div className="report-table-scroll"><table><caption className="sr-only">Líneas de órdenes aprobadas con cantidad pendiente de recepción</caption><thead><tr><th>Orden</th><th>Fecha</th><th>Proveedor</th><th>Código</th><th>Producto</th><th>Moneda</th><th>Pendiente</th></tr></thead><tbody>{pendientes.recepciones_pendientes.datos.map((fila) => <tr key={`${fila.orden_compra_id}-${fila.codigo_producto}`}><td>{fila.orden_compra}</td><td>{fila.fecha}</td><td>{fila.proveedor}</td><td>{fila.codigo_producto}</td><td>{fila.nombre_producto}</td><td>{fila.moneda}</td><td>{fila.cantidad_pendiente} {fila.simbolo_unidad}</td></tr>)}</tbody></table></div> : <Empty text="No hay líneas pendientes de recepción." />}</article>}
      {pendientes.servicios_pendientes && <article><h3>Servicios pendientes de atención</h3>{pendientes.servicios_pendientes.datos.length ? <div className="report-table-scroll"><table><caption className="sr-only">Servicios de pedido pendientes de atención</caption><thead><tr><th>Pedido</th><th>Fecha</th><th>Cliente</th><th>Código</th><th>Servicio</th><th>Moneda</th><th>Pendiente</th></tr></thead><tbody>{pendientes.servicios_pendientes.datos.map((fila) => <tr key={`${fila.pedido_id}-${fila.codigo_producto}`}><td>{fila.pedido}</td><td>{fila.fecha}</td><td>{fila.cliente}</td><td>{fila.codigo_producto}</td><td>{fila.nombre_producto}</td><td>{fila.moneda}</td><td>{fila.cantidad_pendiente} {fila.simbolo_unidad}</td></tr>)}</tbody></table></div> : <Empty text="No hay servicios pendientes de atención." />}</article>}
    </>}

    {vista === 'tesoreria' && flujo && <>
      <p className="installments-help">{flujo.naturaleza} Periodo: {flujo.periodo.desde} a {flujo.periodo.hasta}.</p>
      {(flujo.por_moneda ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Entradas, salidas y neto de movimientos de tesorería por moneda</caption><thead><tr><th>Moneda</th><th>Entradas</th><th>Salidas</th><th>Neto registrado</th><th>Entradas base registradas</th><th>Salidas base registradas</th><th>Neto base</th></tr></thead><tbody>{flujo.por_moneda.map((fila) => <tr key={fila.moneda}><td>{fila.moneda}</td><td>{fila.entradas}</td><td>{fila.salidas}</td><td><strong>{fila.movimiento_neto_registrado}</strong></td><td>{fila.entradas_moneda_base_registrada}</td><td>{fila.salidas_moneda_base_registrada}</td><td>{fila.neto_moneda_base_registrado}</td></tr>)}</tbody></table></div> : <Empty text="No hay movimientos de tesorería en el periodo." />}
      <p className="report-caveat">Fuente: {flujo.fuente}. Los reversos y transferencias forman parte del libro operativo y no se reinterpretan como flujo de efectivo contable.</p>
    </>}
    {(vista === 'compras_proveedor' || vista === 'compras_producto') && compras && <><p className="installments-help">{compras.naturaleza} Periodo de recepcion: {compras.periodo.desde} a {compras.periodo.hasta}.</p>{(compras.datos ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Compras recibidas agrupadas por {compras.dimension} y moneda</caption><thead><tr><th>{compras.dimension === 'producto' ? 'Producto' : 'Proveedor'}</th>{compras.dimension === 'producto' && <><th>Codigo</th><th>Unidad</th><th>Cantidad</th></>}<th>Moneda</th><th>Recepciones</th><th>Lineas</th><th>Importe recibido operativo</th></tr></thead><tbody>{compras.datos.map((fila) => <tr key={`${fila.dimension_id}-${fila.moneda}`}><td>{fila.dimension}</td>{compras.dimension === 'producto' && <><td>{fila.codigo_producto}</td><td>{fila.unidad}</td><td>{fila.cantidad_recibida}</td></>}<td>{fila.moneda}</td><td>{fila.cantidad_recepciones}</td><td>{fila.cantidad_lineas}</td><td>{fila.importe_recibido_operativo}</td></tr>)}</tbody></table></div> : <Empty text="No hay recepciones registradas en el periodo." />}</>}
    {vista === 'rotacion' && rotacion && <><p className="installments-help">{rotacion.naturaleza} Periodo: {rotacion.periodo.desde} a {rotacion.periodo.hasta}. Reposicion al corte {rotacion.fecha_corte_reposicion}.</p>{(rotacion.datos ?? []).length ? <div className="report-table-scroll"><table><caption className="sr-only">Rotacion por cantidades y sugerencia de reposicion por almacen y producto</caption><thead><tr><th>Almacen</th><th>Producto</th><th>Salidas</th><th>Existencia inicial</th><th>Existencia final</th><th>Promedio</th><th>Rotacion</th><th>Fisico al corte</th><th>Reservado</th><th>Disponible</th><th>Minimo</th><th>Maximo</th><th>Estado</th><th>Sugerencia</th></tr></thead><tbody>{rotacion.datos.map((fila) => <tr key={`${fila.almacen_id}-${fila.producto_id}`}><td>{fila.almacen_codigo} / {fila.almacen}</td><td>{fila.producto_codigo} / {fila.producto}</td><td>{fila.salidas_rotacion_operativa}</td><td>{fila.cantidad_inicial_periodo}</td><td>{fila.cantidad_final_periodo}</td><td>{fila.cantidad_promedio_periodo}</td><td>{fila.rotacion_operativa_por_cantidad ?? 'Sin base promedio'}</td><td>{fila.cantidad_fisica_corte}</td><td>{fila.cantidad_reservada_corte}</td><td>{fila.cantidad_disponible_corte}</td><td>{fila.cantidad_minima ?? '-'}</td><td>{fila.cantidad_maxima ?? '-'}</td><td>{fila.estado_reposicion}</td><td>{fila.cantidad_reposicion_sugerida}</td></tr>)}</tbody></table></div> : <Empty text="No hay movimientos ni niveles de reposicion para los filtros seleccionados." />}</>}
  </section>;
}

function Empty({ text }) {
  return <div className="report-empty">{text}</div>;
}
