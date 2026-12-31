import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import './cierres-inventario.css';
import './operaciones-compactas.css';

const fechaHoy = () => {
  const fecha = new Date();
  fecha.setMinutes(fecha.getMinutes() - fecha.getTimezoneOffset());
  return fecha.toISOString().slice(0, 10);
};
const fechaAyer = () => {
  const fecha = new Date();
  fecha.setMinutes(fecha.getMinutes() - fecha.getTimezoneOffset());
  fecha.setDate(fecha.getDate() - 1);
  return fecha.toISOString().slice(0, 10);
};

function importe(value) {
  if (value === null || value === undefined) return '—';
  return Number(value).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 6 });
}

export default function CierresInventarioPage({ token, permissions = [], readOnly = false, onNotice }) {
  const [resultado, setResultado] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [estado, setEstado] = useState('');
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [rango, setRango] = useState({ periodo_inicio: '', periodo_fin: fechaAyer() });
  const [cerrando, setCerrando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [detalle, setDetalle] = useState(null);
  const [detalleFilas, setDetalleFilas] = useState([]);
  const [detallePaginacion, setDetallePaginacion] = useState(null);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [errorDetalle, setErrorDetalle] = useState('');
  const [motivos, setMotivos] = useState({});
  const [reabriendo, setReabriendo] = useState(null);
  const [guardandoReapertura, setGuardandoReapertura] = useState(false);
  const [errorReapertura, setErrorReapertura] = useState('');
  const secuencia = useRef(0);
  const secuenciaDetalle = useRef(0);
  const cierres = collectionFrom(resultado, 'cierres');
  const paginacion = paginationFrom(resultado, 'cierres');
  const puedeVer = permissions.includes('inventario.cierres.ver');
  const puedeCerrar = !readOnly && permissions.includes('inventario.cierres.cerrar');
  const puedeReabrir = !readOnly && permissions.includes('inventario.cierres.reabrir');

  const cargar = useCallback(async () => {
    const actual = ++secuencia.current;
    setCargando(true);
    setError('');
    try {
      const parametros = new URLSearchParams({ por_pagina: '20', page: String(pagina) });
      if (estado) parametros.set('estado', estado);
      const response = await apiRequest(`/inventario/cierres?${parametros}`, { token });
      if (secuencia.current === actual) setResultado(response);
    } catch (cause) {
      if (secuencia.current === actual) {
        setResultado(null);
        setError(cause?.message || 'No se pudieron consultar los cierres.');
      }
    } finally {
      if (secuencia.current === actual) setCargando(false);
    }
  }, [pagina, estado, token]);

  useEffect(() => {
    // La carga es una sincronización API, y su respuesta tiene control de secuencia.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void cargar();
    return () => { secuencia.current += 1; };
  }, [cargar]);

  const cargarDetalles = async (cierre, paginaDetalle = 1) => {
    const actual = ++secuenciaDetalle.current;
    setDetalle(cierre);
    setCargandoDetalle(true);
    setErrorDetalle('');
    try {
      const response = await apiRequest(`/inventario/cierres/${cierre.id}/detalles?version=${cierre.version}&page=${paginaDetalle}&por_pagina=50`, { token });
      if (secuenciaDetalle.current !== actual) return;
      setDetalleFilas(collectionFrom(response, 'detalles'));
      setDetallePaginacion(paginationFrom(response, 'detalles'));
    } catch (cause) {
      if (secuenciaDetalle.current === actual) {
        setDetalleFilas([]);
        setDetallePaginacion(null);
        setErrorDetalle(cause?.message || 'No se pudo consultar el snapshot.');
      }
    } finally {
      if (secuenciaDetalle.current === actual) setCargandoDetalle(false);
    }
  };

  const cerrarPeriodo = async (event) => {
    event.preventDefault();
    if (!puedeCerrar || cerrando) return;
    setCerrando(true);
    setErrorFormulario('');
    try {
      const response = await apiRequest('/inventario/cierres', {
        token,
        method: 'POST',
        body: rango,
      });
      onNotice?.(response?.message || 'Periodo de inventario cerrado.');
      await cargar();
      if (response?.cierre) void cargarDetalles(response.cierre);
    } catch (cause) {
      setErrorFormulario(cause?.message || 'No se pudo cerrar el periodo.');
    } finally {
      setCerrando(false);
    }
  };

  const reabrir = async (cierre) => {
    const motivo = (motivos[cierre.id] || '').trim();
    if (!puedeReabrir || motivo.length < 10 || guardandoReapertura) return;
    setGuardandoReapertura(true);
    setReabriendo(cierre.id);
    setErrorReapertura('');
    try {
      const response = await apiRequest(`/inventario/cierres/${cierre.id}/reabrir`, {
        token,
        method: 'POST',
        body: { motivo },
      });
      onNotice?.(response?.message || 'Periodo reabierto con trazabilidad.');
      setMotivos((actual) => ({ ...actual, [cierre.id]: '' }));
      await cargar();
      setReabriendo(null);
    } catch (cause) {
      setErrorReapertura(cause?.message || 'No se pudo reabrir el periodo.');
    } finally {
      setGuardandoReapertura(false);
    }
  };

  if (!puedeVer) return <section className="page-content"><div className="permission-note" role="alert">No tienes permiso para consultar cierres de inventario.</div></section>;

  return <section className="page-content cierres-inventario-page">
    <header className="page-heading"><div><span className="eyebrow">ALMACENES · CONTROL DE PERIODOS</span><h1>Cierres de inventario</h1><p>Snapshots operativos inmutables de existencias y costos al final de cada periodo. No publican asientos ni cambian el kardex.</p></div></header>

    {puedeCerrar && <form className="ci-close-form" onSubmit={cerrarPeriodo}>
      <div className="ci-section-heading"><div><h2>Nuevo cierre</h2><p>Solo se admiten periodos totalmente finalizados.</p></div></div>
      <div className="ci-fields">
        <label className="form-field" htmlFor="ci-periodo-inicio">Desde<input id="ci-periodo-inicio" type="date" value={rango.periodo_inicio} max={fechaHoy()} required onChange={(event) => setRango((actual) => ({ ...actual, periodo_inicio: event.target.value }))} /></label>
        <label className="form-field" htmlFor="ci-periodo-fin">Hasta<input id="ci-periodo-fin" type="date" value={rango.periodo_fin} max={fechaAyer()} required onChange={(event) => setRango((actual) => ({ ...actual, periodo_fin: event.target.value }))} /></label>
        <button className="primary-button" type="submit" disabled={cerrando || !rango.periodo_inicio || !rango.periodo_fin}>{cerrando ? 'Cerrando…' : 'Cerrar periodo'}</button>
      </div>
      {errorFormulario && <p className="ci-error" role="alert">{errorFormulario}</p>}
    </form>}

    <div className="ci-list-heading"><div><h2>Historial</h2><p>Las reaperturas conservan cada versión del snapshot y su motivo.</p></div><label className="form-field ci-filter" htmlFor="ci-estado">Estado<select id="ci-estado" value={estado} onChange={(event) => { setPagina(1); setEstado(event.target.value); }}><option value="">Todos</option><option value="cerrado">Cerrado</option><option value="reabierto">Reabierto</option></select></label></div>
    {error && <div className="ci-error" role="alert">{error} <button className="secondary-button" type="button" onClick={cargar}>Reintentar</button></div>}
    {cargando && <div className="table-loading" role="status">Consultando cierres…</div>}
    {!cargando && !error && cierres.length === 0 && <div className="empty-state"><strong>No hay cierres registrados</strong><p>Al cerrar un periodo se guardará un snapshot trazable, sin afectar las existencias.</p></div>}
    {!cargando && cierres.length > 0 && <div className="table-scroll"><table className="ci-table"><caption className="sr-only">Cierres de inventario de la empresa activa</caption><thead><tr><th>Periodo</th><th>Versión</th><th>Estado</th><th>Cierre registrado</th><th>Huella del snapshot</th><th>Acciones</th></tr></thead><tbody>{cierres.map((cierre) => <tr key={cierre.id}>
      <td>{cierre.periodo_inicio} – {cierre.periodo_fin}</td><td>{cierre.version}</td><td><span className={`ci-status ci-status-${cierre.estado}`}>{cierre.estado === 'cerrado' ? 'Cerrado' : 'Reabierto'}</span></td><td>{cierre.cerrado_at ? new Date(cierre.cerrado_at).toLocaleString('es-PE') : '—'}</td><td><code title={cierre.snapshot_sha256}>{cierre.snapshot_sha256?.slice(0, 14) || '—'}…</code></td>
      <td><div className="ci-row-actions"><button className="secondary-button" type="button" onClick={() => void cargarDetalles(cierre)}>Ver snapshot</button>{puedeReabrir && cierre.estado === 'cerrado' && <button className="text-button" type="button" onClick={() => setReabriendo(cierre.id)}>Reabrir</button>}</div></td>
    </tr>)}</tbody></table></div>}
    {paginacion?.last_page > 1 && <nav className="ci-pagination" aria-label="Paginación de cierres"><button className="secondary-button" type="button" disabled={pagina <= 1} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button><span>Página {pagina} de {paginacion.last_page}</span><button className="secondary-button" type="button" disabled={pagina >= paginacion.last_page} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></nav>}

    {reabriendo !== null && <div className="modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardandoReapertura) setReabriendo(null); }}><section className="modal-card ci-reopen-dialog" role="dialog" aria-modal="true" aria-labelledby="ci-reopen-title"><header><div><h2 id="ci-reopen-title">Reabrir periodo</h2><p>El snapshot actual se conservará y la siguiente captura recibirá otra versión.</p></div></header><label className="form-field" htmlFor="ci-reopen-reason">Motivo obligatorio<input id="ci-reopen-reason" maxLength="1000" minLength="10" value={motivos[reabriendo] || ''} onChange={(event) => setMotivos((actual) => ({ ...actual, [reabriendo]: event.target.value }))} disabled={guardandoReapertura} /></label>{errorReapertura && <p className="ci-error" role="alert">{errorReapertura}</p>}<footer><button className="secondary-button" type="button" onClick={() => setReabriendo(null)} disabled={guardandoReapertura}>Cancelar</button><button className="primary-button" type="button" onClick={() => { const cierre = cierres.find((item) => Number(item.id) === Number(reabriendo)); if (cierre) void reabrir(cierre); }} disabled={guardandoReapertura || (motivos[reabriendo] || '').trim().length < 10 || typeof reabriendo !== 'number'}>{guardandoReapertura ? 'Reabriendo…' : 'Confirmar reapertura'}</button></footer></section></div>}

    {detalle && <div className="modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) { setDetalle(null); secuenciaDetalle.current += 1; } }}><section className="modal-card ci-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="ci-detail-title"><header><div><span className="eyebrow">SNAPSHOT OPERATIVO · VERSIÓN {detalle.version}</span><h2 id="ci-detail-title">Inventario al {detalle.periodo_fin}</h2><p>SHA-256: <code>{detalle.snapshot_sha256}</code></p></div><button className="modal-close-button" type="button" onClick={() => setDetalle(null)} aria-label="Cerrar detalle">×</button></header>{errorDetalle && <p className="ci-error" role="alert">{errorDetalle}</p>}{cargandoDetalle ? <div className="table-loading" role="status">Cargando snapshot…</div> : <div className="table-scroll"><table className="ci-table"><caption className="sr-only">Detalle del snapshot de inventario</caption><thead><tr><th>Almacén</th><th>Producto</th><th>Saldo</th><th>Costo promedio</th><th>Valor estimado</th><th>Moneda</th></tr></thead><tbody>{detalleFilas.map((fila) => <tr key={fila.id}><td>{fila.almacen_codigo} · {fila.almacen_nombre}</td><td>{fila.producto_codigo} · {fila.producto_nombre}</td><td>{fila.cantidad}</td><td>{importe(fila.costo_promedio)}</td><td>{importe(fila.valor_total)}</td><td>{fila.codigo_moneda || '—'}</td></tr>)}</tbody></table>{detalleFilas.length === 0 && <p className="ci-empty">Este snapshot no contiene posiciones con movimientos previos al corte.</p>}</div>}{detallePaginacion?.last_page > 1 && <nav className="ci-pagination" aria-label="Paginación del snapshot"><button className="secondary-button" type="button" disabled={(detallePaginacion.current_page || 1) <= 1} onClick={() => void cargarDetalles(detalle, detallePaginacion.current_page - 1)}>Anterior</button><span>Página {detallePaginacion.current_page} de {detallePaginacion.last_page}</span><button className="secondary-button" type="button" disabled={detallePaginacion.current_page >= detallePaginacion.last_page} onClick={() => void cargarDetalles(detalle, detallePaginacion.current_page + 1)}>Siguiente</button></nav>}</section></div>}
  </section>;
}
