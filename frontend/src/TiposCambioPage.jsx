import { useCallback, useEffect, useMemo, useState } from 'react';
import { apiRequest } from './api.js';
import './tipos-cambio.css';

function fechaLocal() {
  const ahora = new Date();
  const zona = ahora.getTimezoneOffset() * 60_000;
  return new Date(ahora.getTime() - zona).toISOString().slice(0, 10);
}

function mesLocal(fecha) {
  return fecha.slice(0, 7);
}

function etiquetaMoneda(codigo) {
  return codigo === 'USD' ? 'USD → PEN' : `${codigo || '—'}`;
}

export default function TiposCambioPage({ token, canManage = false, onNotice }) {
  const [fecha, setFecha] = useState(fechaLocal);
  const [mes, setMes] = useState(() => mesLocal(fechaLocal()));
  const [consulta, setConsulta] = useState(null);
  const [historial, setHistorial] = useState([]);
  const [cargando, setCargando] = useState(false);
  const [actualizando, setActualizando] = useState(false);
  const [error, setError] = useState(null);
  const [intento, setIntento] = useState(0);
  const fechaHasta = useMemo(() => fecha || fechaLocal(), [fecha]);
  const fechaDesde = useMemo(() => `${fechaHasta.slice(0, 7)}-01`, [fechaHasta]);

  const consultar = useCallback(async (signal) => {
    await Promise.resolve();
    if (signal?.aborted) return;
    setCargando(true);
    setError('');
    try {
      const params = new URLSearchParams({ fecha: fechaHasta, desde: fechaDesde, hasta: fechaHasta, moneda_origen: 'USD', moneda_destino: 'PEN' });
      const respuesta = await apiRequest(`/tipos-cambio?${params.toString()}`, { token, signal });
      setConsulta(respuesta.consulta ?? null);
      setHistorial(respuesta.historial?.data ?? []);
    } catch (requestError) {
      if (!signal?.aborted) {
        setError({
          code: requestError.payload?.code ?? null,
          message: requestError.payload?.message || requestError.message || 'No se pudo consultar el historial oficial.',
          status: requestError.status ?? null,
        });
        setConsulta(null);
      }
    } finally {
      if (!signal?.aborted) setCargando(false);
    }
  }, [fechaDesde, fechaHasta, token]);

  useEffect(() => {
    const controller = new AbortController();
    const timer = window.setTimeout(() => { void consultar(controller.signal); }, 0);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [consultar, intento]);

  async function actualizar(event) {
    event.preventDefault();
    if (!canManage || !/^\d{4}-\d{2}$/.test(mes)) return;
    const [anio, mesNumero] = mes.split('-').map(Number);
    setActualizando(true);
    setError('');
    try {
      const respuesta = await apiRequest('/tipos-cambio/actualizar', {
        token,
        method: 'POST',
        body: { anio, mes: mesNumero },
      });
      onNotice?.({ type: 'success', text: `${respuesta.message} Publicaciones: ${respuesta.actualizacion?.filas_publicadas ?? 0}.` });
      setIntento((valor) => valor + 1);
    } catch (requestError) {
      setError({
        code: requestError.payload?.code ?? null,
        message: requestError.payload?.message || requestError.message || 'No se pudo actualizar desde BCRPData.',
        status: requestError.status ?? null,
      });
    } finally {
      setActualizando(false);
    }
  }

  return <section className="tipos-cambio-page">
    <header className="page-heading">
      <div><span className="eyebrow">MAESTROS · FUENTES OFICIALES</span><h1>Tipos de cambio</h1><p>Historial de compra y venta USD/PEN publicado en BCRPData a partir de las series del sistema bancario SBS.</p></div>
    </header>

    <div className="tipo-cambio-controls">
      <form className="tipo-cambio-query" onSubmit={(event) => { event.preventDefault(); setIntento((valor) => valor + 1); }}>
        <label>Fecha de consulta<input type="date" value={fecha} max={fechaLocal()} onChange={(event) => setFecha(event.target.value)} required /></label>
        <button className="secondary-button" type="submit" disabled={cargando}>{cargando ? 'Consultando…' : 'Consultar fecha'}</button>
      </form>
      {canManage && <form className="tipo-cambio-refresh" onSubmit={actualizar}>
        <label>Actualizar periodo desde fuente oficial<input type="month" value={mes} max={mesLocal(fechaLocal())} onChange={(event) => setMes(event.target.value)} required /></label>
        <button className="primary-button" type="submit" disabled={actualizando || !mes}>{actualizando ? 'Actualizando…' : 'Actualizar publicación'}</button>
      </form>}
    </div>

    {error && <div className="tipo-cambio-error" role="alert"><strong>{error.code === 'tipo_cambio_esquema_no_disponible' ? 'Historial no instalado en este entorno.' : error.code === 'fuente_tipo_cambio_no_disponible' || error.code === 'tipo_cambio_sunat_no_disponible' ? 'No se pudo verificar la fuente oficial.' : error.status === 0 ? 'No se pudo conectar con la API.' : 'No se pudo cargar el historial.'}</strong><span>{error.message}</span><button type="button" className="secondary-button" onClick={() => setIntento((valor) => valor + 1)}>Reintentar consulta</button></div>}

    {!error && consulta && <section className={`tipo-cambio-result ${consulta.estado === 'publicada' ? 'is-published' : 'is-unpublished'}`} aria-live="polite">
      <div><span className="eyebrow">{consulta.estado === 'publicada' ? 'PUBLICACIÓN OFICIAL' : 'SIN PUBLICACIÓN EN LA FECHA'}</span><h2>{fecha}</h2></div>
      {consulta.estado === 'publicada' ? <>
        <div><span>Moneda</span><strong>{etiquetaMoneda(consulta.moneda_origen)}</strong></div>
        <div><span>Compra</span><strong>{consulta.tasa_compra}</strong></div>
        <div><span>Venta</span><strong>{consulta.tasa_venta}</strong></div>
        <div><span>Fecha publicada</span><strong>{consulta.fecha_publicada}</strong></div>
      </> : <div className="tipo-cambio-unpublished-details">
        <p>No hay una tasa publicada para ese día. Una publicación previa solo sirve como referencia con su fecha real; no se presenta como cotización de la fecha consultada.</p>
        {consulta.publicacion_anterior && <div className="tipo-cambio-previous-quote">
          <strong>Referencia anterior · publicada {consulta.publicacion_anterior.fecha}</strong>
          <span>Compra: {consulta.publicacion_anterior.tasa_compra}</span>
          <span>Venta: {consulta.publicacion_anterior.tasa_venta}</span>
        </div>}
      </div>}
    </section>}

    <section className="tipo-cambio-history card">
      <header><div><h2>Historial oficial</h2><p>Las fechas sin publicación no generan una fila ni una tasa inventada.</p></div><button type="button" className="secondary-button" onClick={() => setIntento((valor) => valor + 1)} disabled={cargando} aria-label="Actualizar vista del historial">↻</button></header>
      {cargando && <div className="table-loading" role="status"><span className="spinner" aria-hidden="true" /> Consultando historial…</div>}
      {!cargando && historial.length === 0 && <p className="muted">No hay publicaciones guardadas para el periodo.</p>}
      {historial.length > 0 && <div className="tipo-cambio-table-wrap"><table><caption className="sr-only">Historial oficial de tipos de cambio</caption><thead><tr><th>Fecha publicada</th><th>Moneda</th><th>Compra</th><th>Venta</th><th>Fuente</th><th>Actualizada</th></tr></thead><tbody>{historial.map((fila) => <tr key={`${fila.fecha}-${fila.fuente}`}><td>{fila.fecha}</td><td>{etiquetaMoneda(fila.moneda_origen)}</td><td>{fila.tasa_compra}</td><td>{fila.tasa_venta}</td><td>{fila.fuente}</td><td>{fila.fecha_actualizacion}</td></tr>)}</tbody></table></div>}
    </section>

    <p className="tipo-cambio-footnote">La gestión no permite editar tasas. La actualización consulta BCRPData; una falla de conexión se informa por separado de una fecha sin publicación. Los documentos conservan sus valores históricos y una consulta nueva no los recalcula.</p>
  </section>;
}
