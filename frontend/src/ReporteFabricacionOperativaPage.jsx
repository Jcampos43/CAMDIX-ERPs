import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import { fechaISOEnZona, primerDiaDelMesISO, rangoFechasDentroDeLimite } from './fechasEmpresa.js';

const ESTADOS = [
  { valor: '', etiqueta: 'Todos los estados' },
  { valor: 'planificada', etiqueta: 'Planificada' },
  { valor: 'en_proceso', etiqueta: 'En proceso' },
  { valor: 'cancelada', etiqueta: 'Cancelada' },
];

function montoCantidad(valor) {
  const numero = Number(valor ?? 0);
  return Number.isFinite(numero) ? numero.toLocaleString('es-PE', { minimumFractionDigits: 0, maximumFractionDigits: 6 }) : '—';
}

export default function ReporteFabricacionOperativaPage({ token, company, permissions = [] }) {
  const permisoLectura = permissions.includes('reportes.ver') && permissions.includes('fabricacion.ordenes.ver');
  const permisoExportar = permisoLectura && permissions.includes('reportes.exportar');
  const zona = company?.zona_horaria || 'America/Lima';
  const hoy = fechaISOEnZona(new Date(), zona);
  const [filtros, setFiltros] = useState({ desde: primerDiaDelMesISO(hoy), hasta: hoy, estado: '' });
  const [aplicados, setAplicados] = useState({ desde: primerDiaDelMesISO(hoy), hasta: hoy, estado: '' });
  const [ordenes, setOrdenes] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [empresaDatosId, setEmpresaDatosId] = useState(null);
  const [cargando, setCargando] = useState(false);
  const [exportando, setExportando] = useState(false);
  const [error, setError] = useState('');
  const [pagina, setPagina] = useState(1);
  const solicitud = useRef(null);
  const idEmpresa = company?.id;

  const cargar = useCallback(async (paginaSolicitada, rango) => {
    if (!permisoLectura || !idEmpresa) return;
    solicitud.current?.abort();
    const controlador = new AbortController();
    solicitud.current = controlador;
    setCargando(true);
    setError('');
    try {
      const query = new URLSearchParams({ ...rango, pagina: String(paginaSolicitada), por_pagina: '25' });
      const resultado = await apiRequest(`/reportes/fabricacion/ordenes?${query}`, { token, signal: controlador.signal });
      if (controlador.signal.aborted) return;
      setOrdenes(collectionFrom(resultado?.reporte, 'ordenes'));
      setPaginacion(paginationFrom(resultado?.reporte, 'ordenes'));
      setEmpresaDatosId(idEmpresa);
      setPagina(paginaSolicitada);
    } catch (fallo) {
      if (!controlador.signal.aborted) {
        setOrdenes([]);
        setPaginacion(null);
        setEmpresaDatosId(null);
        setError(fallo.message || 'No se pudo consultar el reporte de fabricación.');
      }
    } finally {
      if (!controlador.signal.aborted) setCargando(false);
    }
  }, [idEmpresa, permisoLectura, token]);

  useEffect(() => {
    if (!permisoLectura || !idEmpresa) return undefined;
    const temporizador = window.setTimeout(() => cargar(1, aplicados), 0);
    return () => {
      window.clearTimeout(temporizador);
      solicitud.current?.abort();
    };
  }, [aplicados, cargar, idEmpresa, permisoLectura]);

  function aplicar(evento) {
    evento.preventDefault();
    if (!rangoFechasDentroDeLimite(filtros.desde, filtros.hasta)) {
      setError('Indica un rango válido de hasta 366 días.');
      return;
    }
    const nuevo = { ...filtros };
    setAplicados(nuevo);
    cargar(1, nuevo);
  }

  async function exportar() {
    if (!permisoExportar || !rangoFechasDentroDeLimite(aplicados.desde, aplicados.hasta)) return;
    const query = new URLSearchParams(aplicados);
    setExportando(true);
    setError('');
    try {
      const blob = await apiBlob(`/reportes/fabricacion/ordenes/exportar?${query}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = 'reporte_fabricacion_operativa.csv';
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (fallo) {
      setError(fallo.message || 'No se pudo exportar el reporte.');
    } finally {
      setExportando(false);
    }
  }

  if (!permisoLectura) return <section className="content-page resource-page"><div className="permission-footnote" role="status">No tienes permiso para consultar avance operativo de fabricación.</div></section>;
  const datosActuales = Number(empresaDatosId) === Number(idEmpresa);
  const ordenesActuales = datosActuales ? ordenes : [];
  const paginacionActual = datosActuales ? paginacion : null;

  return <section className="content-page resource-page">
    <header className="page-heading"><div><span className="eyebrow">FABRICACIÓN · REPORTE OPERATIVO</span><h1>Avance de órdenes</h1><p>Consulta producción preliminar, reservas pendientes, consumo y mermas de materiales. No representa recepción de producto terminado, WIP ni costo contable.</p></div></header>
    <form className="filter-bar report-filter-bar" onSubmit={aplicar} aria-label="Filtros del reporte de fabricación">
      <label>Desde<input type="date" value={filtros.desde} onChange={(event) => setFiltros((actual) => ({ ...actual, desde: event.target.value }))} required /></label>
      <label>Hasta<input type="date" value={filtros.hasta} onChange={(event) => setFiltros((actual) => ({ ...actual, hasta: event.target.value }))} required /></label>
      <label>Estado<select value={filtros.estado} onChange={(event) => setFiltros((actual) => ({ ...actual, estado: event.target.value }))}>{ESTADOS.map((estado) => <option key={estado.valor || 'todos'} value={estado.valor}>{estado.etiqueta}</option>)}</select></label>
      <div className="filter-actions"><button className="primary-button" type="submit" disabled={cargando}>Consultar</button>{permisoExportar && <button className="secondary-button" type="button" onClick={exportar} disabled={cargando || exportando}>{exportando ? 'Exportando…' : 'Exportar CSV'}</button>}</div>
    </form>
    {error && <div className="error-banner" role="alert"><span>{error}</span><button className="secondary-button" type="button" onClick={() => cargar(pagina, aplicados)} disabled={cargando}>Reintentar consulta</button></div>}
    <div className="table-card">
      <div className="table-toolbar"><div><strong>{paginacionActual?.total ?? ordenesActuales.length} órdenes</strong><small>{cargando ? 'Consultando…' : 'Cantidades operativas; la exportación incluye todas las filas del periodo.'}</small></div></div>
      {cargando || !datosActuales ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Cargando reporte…</div> : ordenesActuales.length === 0 ? <div className="empty-state"><strong>No hay órdenes para estos filtros</strong><p>Prueba con otro periodo o estado.</p></div> : <div className="table-scroll"><table>
        <caption className="sr-only">Avance operativo de órdenes de fabricación</caption>
        <thead><tr><th>Orden</th><th>Estado</th><th>Programada</th><th>Producto</th><th>Objetivo</th><th>Avance preliminar</th><th>Pendiente</th><th>Reserva material pendiente</th><th>Material consumido</th><th>Merma</th></tr></thead>
        <tbody>{ordenesActuales.map((orden) => <tr key={orden.id}><td><strong>{orden.codigo}</strong></td><td>{ESTADOS.find((estado) => estado.valor === orden.estado)?.etiqueta || orden.estado}</td><td>{orden.fecha_programada || '—'}</td><td><span>{orden.producto_codigo}</span><br />{orden.producto_nombre}</td><td>{montoCantidad(orden.cantidad_objetivo)} {orden.unidad}</td><td>{montoCantidad(orden.cantidad_reportada_preliminar)} {orden.unidad}</td><td>{montoCantidad(orden.cantidad_pendiente_preliminar)} {orden.unidad}</td><td>{montoCantidad(orden.cantidad_reserva_pendiente)}</td><td>{montoCantidad(orden.cantidad_consumida_material)}</td><td>{montoCantidad(orden.cantidad_mermada_material)}</td></tr>)}</tbody>
      </table></div>}
      {paginacionActual?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de órdenes"><button className="secondary-button" type="button" onClick={() => cargar(pagina - 1, aplicados)} disabled={cargando || pagina <= 1}>Anterior</button><span aria-live="polite">Página {paginacionActual.current_page} de {paginacionActual.last_page}</span><button className="secondary-button" type="button" onClick={() => cargar(pagina + 1, aplicados)} disabled={cargando || pagina >= paginacionActual.last_page}>Siguiente</button></div>}
    </div>
  </section>;
}
