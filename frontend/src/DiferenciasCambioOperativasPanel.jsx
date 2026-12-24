import { useCallback, useEffect, useState } from 'react';
import { apiBlob, apiRequest } from './api.js';
import { fechaISOEnZona, rangoFechasDentroDeLimite } from './fechasEmpresa.js';
import './diferencias-cambio-operativas.css';

function primerDiaMes(fecha) {
  return `${fecha.slice(0, 7)}-01`;
}

function extraerEventos(respuesta) {
  const pagina = respuesta?.reporte?.eventos;
  if (Array.isArray(pagina?.data)) return pagina;
  if (Array.isArray(pagina)) return { data: pagina, current_page: 1, last_page: 1, total: pagina.length };
  return { data: [], current_page: 1, last_page: 1, total: 0 };
}

function descargar(blob, nombre) {
  const url = URL.createObjectURL(blob);
  const enlace = document.createElement('a');
  enlace.href = url;
  enlace.download = nombre;
  enlace.click();
  URL.revokeObjectURL(url);
}

export default function DiferenciasCambioOperativasPanel({ token, company, permissions = [] }) {
  const hoy = fechaISOEnZona(new Date(), company.zona_horaria);
  const [desde, setDesde] = useState(primerDiaMes(hoy));
  const [hasta, setHasta] = useState(hoy);
  const [pagina, setPagina] = useState(1);
  const [reporte, setReporte] = useState(null);
  const [loading, setLoading] = useState(false);
  const [exportando, setExportando] = useState(false);
  const [error, setError] = useState('');
  const puedeConsultar = permissions.includes('reportes.ver');
  const puedeExportar = permissions.includes('reportes.exportar');
  const puedeVerFuente = ['cuentas_por_cobrar.ver', 'cuentas_por_pagar.ver', 'caja.ver', 'bancos.ver']
    .some((permiso) => permissions.includes(permiso));
  const valido = rangoFechasDentroDeLimite(desde, hasta);

  const cargar = useCallback(async () => {
    if (!puedeConsultar || !puedeVerFuente || !valido) return;
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({ desde, hasta, pagina: String(pagina), por_pagina: '20' });
      const resultado = await apiRequest(`/reportes/diferencias-cambio-operativas?${params.toString()}`, { token });
      setReporte(resultado.reporte);
    } catch (requestError) {
      setError(requestError.message || 'No se pudieron consultar las diferencias cambiarias.');
      setReporte(null);
    } finally {
      setLoading(false);
    }
  }, [desde, hasta, pagina, puedeConsultar, puedeVerFuente, token, valido]);

  useEffect(() => {
    const consulta = window.setTimeout(() => { void cargar(); }, 0);
    return () => window.clearTimeout(consulta);
  }, [cargar]);

  const exportar = async () => {
    if (!puedeExportar || !puedeVerFuente || !valido || exportando) return;
    setExportando(true);
    setError('');
    try {
      const params = new URLSearchParams({ desde, hasta });
      const archivo = await apiBlob(`/reportes/diferencias-cambio-operativas/exportar?${params.toString()}`, { token });
      descargar(archivo, `diferencias-cambio-operativas-${desde}-${hasta}.csv`);
    } catch (requestError) {
      setError(requestError.message || 'No se pudo exportar el reporte.');
    } finally {
      setExportando(false);
    }
  };

  if (!puedeVerFuente || (!puedeConsultar && !puedeExportar)) return null;

  const eventos = extraerEventos({ reporte });
  const resumen = Array.isArray(reporte?.resumen_por_fuente) ? reporte.resumen_por_fuente : [];

  return (
    <section className="report-section fx-operational-report" aria-labelledby="fx-operational-report-title">
      <header className="report-section-heading">
        <div>
          <span className="eyebrow">TESORERÍA · REPORTE OPERATIVO</span>
          <h2 id="fx-operational-report-title">Diferencias cambiarias operativas</h2>
          <p>Consulta diferencias registradas por aplicaciones y transferencias. No es un reporte contable ni genera asientos.</p>
        </div>
        {puedeExportar && <button className="secondary-button" type="button" onClick={() => void exportar()} disabled={!valido || exportando} aria-busy={exportando}>{exportando ? 'Exportando…' : 'Exportar CSV completo'}</button>}
      </header>

      <div className="report-period-filter" aria-label="Filtros de período de diferencias cambiarias">
        <label>Desde<input aria-label="Fecha inicial del reporte cambiario" type="date" value={desde} max={hasta || undefined} onChange={(event) => { setDesde(event.target.value); setPagina(1); }} /></label>
        <label>Hasta<input aria-label="Fecha final del reporte cambiario" type="date" value={hasta} min={desde || undefined} onChange={(event) => { setHasta(event.target.value); setPagina(1); }} /></label>
        {!valido && desde && hasta && <p className="form-hint" role="alert">El período no puede superar 366 días calendario. Ajusta las fechas antes de consultar o exportar.</p>}
        {puedeConsultar && <button className="secondary-button" type="button" onClick={() => void cargar()} disabled={!valido || loading}>{loading ? 'Consultando…' : 'Actualizar'}</button>}
      </div>

      {error && <div className="notice notice-error" role="alert">{error}</div>}
      {!puedeConsultar && puedeExportar && <p className="permission-note" role="status">La consulta en pantalla requiere reportes.ver. Puedes descargar el CSV autorizado.</p>}
      {puedeConsultar && (loading ? <div className="table-loading" role="status">Cargando diferencias cambiarias…</div> : (
        <>
          {reporte?.clasificacion === 'operativa_no_contable' && <p className="inline-info">Valores operativos almacenados en la moneda de referencia configurada para {company?.nombre_comercial || company?.razon_social || 'la empresa activa'}. Las reversiones aparecen como eventos separados.</p>}
          {resumen.length > 0 && <div className="fx-operational-summary" aria-label="Conteos de eventos por fuente y moneda">
            {resumen.map((fila) => <article className="summary-card compact" key={`${fila.fuente}-${fila.moneda}`}><span>{fila.fuente} · {fila.moneda}</span><strong>{fila.eventos}</strong><small>eventos</small></article>)}
          </div>}
          {eventos.data.length === 0 ? <div className="empty-state"><strong>Sin diferencias registradas</strong><p>El período no contiene eventos con diferencia cambiaria distinta de cero.</p></div> : (
            <div className="table-scroll"><table>
              <caption className="sr-only">Diferencias cambiarias operativas para la empresa activa</caption>
              <thead><tr><th>Fecha</th><th>Fuente</th><th>ID del evento</th><th>ID de origen</th><th>Moneda operativa</th><th>Diferencia registrada</th></tr></thead>
              <tbody>{eventos.data.map((evento) => <tr key={`${evento.fuente}-${evento.id}`}><td>{evento.fecha}</td><td>{evento.fuente}</td><td>{evento.id}</td><td>{evento.origen_id}</td><td>{evento.moneda || '—'}</td><td>{evento.diferencia_cambio}</td></tr>)}</tbody>
            </table></div>
          )}
          {eventos.last_page > 1 && <nav className="pagination-controls" aria-label="Paginación de diferencias cambiarias">
            <button type="button" className="secondary-button" disabled={pagina <= 1} onClick={() => setPagina((actual) => Math.max(1, actual - 1))}>Anterior</button>
            <span>Página {eventos.current_page} de {eventos.last_page} · {eventos.total} eventos</span>
            <button type="button" className="secondary-button" disabled={pagina >= eventos.last_page} onClick={() => setPagina((actual) => Math.min(eventos.last_page, actual + 1))}>Siguiente</button>
          </nav>}
        </>
      ))}
    </section>
  );
}
