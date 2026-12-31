import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import './recalculos-inventario.css';
import './operaciones-compactas.css';

const fechaActual = () => {
  const fecha = new Date();
  fecha.setMinutes(fecha.getMinutes() - fecha.getTimezoneOffset());
  return fecha.toISOString().slice(0, 10);
};

function nuevaClave() {
  if (!globalThis.crypto?.randomUUID) throw new Error('El navegador no pudo generar una clave segura para esta operación.');
  return globalThis.crypto.randomUUID();
}

function importe(valor) {
  if (valor === null || valor === undefined || valor === '') return '—';
  const numero = Number(valor);
  return Number.isFinite(numero) ? numero.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 10 }) : String(valor);
}

function listaDeObjeto(valor) {
  if (Array.isArray(valor)) return valor;
  if (valor && typeof valor === 'object') return Object.entries(valor).flatMap(([tipo, filas]) => (
    Array.isArray(filas) ? filas.map((fila) => ({ ...fila, _tipo: tipo })) : []
  ));
  return [];
}

function etiquetaDocumento(fila) {
  if (typeof fila === 'string' || typeof fila === 'number') return String(fila);
  return fila?.numero || fila?.codigo || fila?.referencia || fila?.tipo || fila?.id || 'Documento relacionado';
}

function nombreMovimiento(fila) {
  return fila?.tipo || fila?.operacion?.tipo || `Movimiento ${fila?.movimiento_id ?? fila?.id ?? ''}`;
}

function textoSaldo(saldo) {
  if (!saldo || typeof saldo !== 'object') return String(saldo ?? '—');
  const cantidad = saldo.cantidad ?? saldo.cantidad_posterior ?? '—';
  const costo = saldo.costo_promedio ?? saldo.costo_promedio_posterior ?? '—';
  const valor = saldo.valor ?? saldo.valor_total;
  return `Cantidad ${cantidad} · costo promedio ${importe(costo)}${valor === undefined ? '' : ` · valor ${importe(valor)}`}`;
}

export default function RecalculosInventarioPage({ token, permissions = [], readOnly = false, onNotice }) {
  const [filtros, setFiltros] = useState({ producto_id: '', almacen_id: '', desde: '', hasta: '' });
  const [filtrosAplicados, setFiltrosAplicados] = useState({});
  const [pagina, setPagina] = useState(1);
  const [respuestaCandidatos, setRespuestaCandidatos] = useState(null);
  const [respuestaHistorial, setRespuestaHistorial] = useState(null);
  const [cargando, setCargando] = useState(true);
  const [cargandoHistorial, setCargandoHistorial] = useState(true);
  const [error, setError] = useState('');
  const [errorHistorial, setErrorHistorial] = useState('');
  const [paginaHistorial, setPaginaHistorial] = useState(1);
  const [detalleHistorial, setDetalleHistorial] = useState(null);
  const [idDetalleHistorial, setIdDetalleHistorial] = useState(null);
  const [paginaDetalle, setPaginaDetalle] = useState(1);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [errorDetalle, setErrorDetalle] = useState('');
  const [solicitud, setSolicitud] = useState(null);
  const [claveIdempotencia, setClaveIdempotencia] = useState('');
  const [simulacion, setSimulacion] = useState(null);
  const [aplicado, setAplicado] = useState(false);
  const [simulando, setSimulando] = useState(false);
  const [aplicando, setAplicando] = useState(false);
  const [errorAccion, setErrorAccion] = useState('');
  const [confirmarAplicacion, setConfirmarAplicacion] = useState(false);
  const secuencia = useRef(0);
  const secuenciaHistorial = useRef(0);
  const secuenciaDetalle = useRef(0);

  const candidatos = collectionFrom(respuestaCandidatos);
  const paginacion = paginationFrom(respuestaCandidatos);
  const versiones = collectionFrom(respuestaHistorial);
  const paginacionHistorial = paginationFrom(respuestaHistorial);
  const detallesVersion = collectionFrom(detalleHistorial?.detalles);
  const paginacionDetalle = paginationFrom(detalleHistorial?.detalles);
  const puedeSimular = permissions.includes('inventario.recalculos.simular');
  const puedeEjecutar = !readOnly && permissions.includes('inventario.recalculos.ejecutar');

  const cargarCandidatos = useCallback(async (paginaSolicitada = pagina, consulta = filtrosAplicados) => {
    if (!puedeSimular) return;
    const actual = ++secuencia.current;
    const parametros = new URLSearchParams({ page: String(paginaSolicitada), por_pagina: '20' });
    Object.entries(consulta).forEach(([clave, valor]) => {
      if (valor !== '' && valor !== null && valor !== undefined) parametros.set(clave, String(valor));
    });
    setCargando(true);
    setError('');
    try {
      const resultado = await apiRequest(`/inventario/recalculos/candidatos?${parametros}`, { token });
      if (secuencia.current === actual) setRespuestaCandidatos(resultado);
    } catch (fallo) {
      if (secuencia.current === actual) {
        setRespuestaCandidatos(null);
        setError(fallo.message || 'No se pudieron consultar los movimientos candidatos.');
      }
    } finally {
      if (secuencia.current === actual) setCargando(false);
    }
  }, [filtrosAplicados, pagina, puedeSimular, token]);

  const cargarHistorial = useCallback(async (paginaSolicitada = paginaHistorial, consulta = filtrosAplicados) => {
    if (!puedeSimular) return;
    const actual = ++secuenciaHistorial.current;
    const parametros = new URLSearchParams({ page: String(paginaSolicitada), por_pagina: '20' });
    Object.entries(consulta).forEach(([clave, valor]) => {
      if (valor !== '' && valor !== null && valor !== undefined) parametros.set(clave, String(valor));
    });
    setCargandoHistorial(true);
    setErrorHistorial('');
    try {
      const resultado = await apiRequest(`/inventario/recalculos?${parametros}`, { token });
      if (secuenciaHistorial.current === actual) setRespuestaHistorial(resultado);
    } catch (fallo) {
      if (secuenciaHistorial.current === actual) {
        setRespuestaHistorial(null);
        setErrorHistorial(fallo.message || 'No se pudo consultar el historial de versiones.');
      }
    } finally {
      if (secuenciaHistorial.current === actual) setCargandoHistorial(false);
    }
  }, [filtrosAplicados, paginaHistorial, puedeSimular, token]);

  useEffect(() => {
    // Sincroniza la tabla con los filtros y la página solicitados.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void cargarCandidatos();
    return () => {
      secuencia.current += 1;
    };
  }, [cargarCandidatos]);

  useEffect(() => {
    // Mantiene el historial paginado independiente de la lista de candidatos.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void cargarHistorial();
    return () => {
      secuenciaHistorial.current += 1;
    };
  }, [cargarHistorial]);

  function filtrar(event) {
    event.preventDefault();
    setPagina(1);
    setPaginaHistorial(1);
    setFiltrosAplicados({ ...filtros });
    setSolicitud(null);
    setSimulacion(null);
    setAplicado(false);
    setDetalleHistorial(null);
    setIdDetalleHistorial(null);
  }

  async function verDetalleHistorial(versionId, paginaSolicitada = 1) {
    const actual = ++secuenciaDetalle.current;
    setCargandoDetalle(true);
    setErrorDetalle('');
    setIdDetalleHistorial(versionId);
    setPaginaDetalle(paginaSolicitada);
    setDetalleHistorial(null);
    try {
      const resultado = await apiRequest(`/inventario/recalculos/${versionId}?page=${paginaSolicitada}&por_pagina=100`, { token });
      if (secuenciaDetalle.current === actual) setDetalleHistorial(resultado);
    } catch (fallo) {
      if (secuenciaDetalle.current === actual) setErrorDetalle(fallo.message || 'No se pudo cargar el detalle de esta versión.');
    } finally {
      if (secuenciaDetalle.current === actual) setCargandoDetalle(false);
    }
  }

  function seleccionar(candidato) {
    const operacionId = candidato.operacion_inventario_id ?? candidato.id;
    if (!operacionId) {
      setErrorAccion('El movimiento seleccionado no incluye operacion_inventario_id.');
      return;
    }
    const vigente = candidato.fecha_efectiva_vigente || candidato.fecha_efectiva_original || candidato.creado_at || fechaActual();
    setSolicitud({ operacion_inventario_id: Number(operacionId), fecha_efectiva: String(vigente).slice(0, 10), motivo: '' });
    setClaveIdempotencia(nuevaClave());
    setSimulacion(null);
    setAplicado(false);
    setErrorAccion('');
  }

  function cambiarSolicitud(campo, valor) {
    setSolicitud((actual) => actual ? { ...actual, [campo]: valor } : actual);
    setClaveIdempotencia(nuevaClave());
    setSimulacion(null);
    setAplicado(false);
    setErrorAccion('');
  }

  async function simular(event) {
    event.preventDefault();
    if (!puedeSimular || !solicitud || simulando || solicitud.motivo.trim().length < 10) return;
    setSimulando(true);
    setErrorAccion('');
    setSimulacion(null);
    setAplicado(false);
    try {
      const resultado = await apiRequest('/inventario/recalculos/simular', {
        token,
        method: 'POST',
        body: { ...solicitud, motivo: solicitud.motivo.trim(), clave_idempotencia: claveIdempotencia },
      });
      setSimulacion(resultado?.simulacion ?? resultado);
      onNotice?.({ type: 'success', text: 'Simulación calculada. No se aplicó ningún cambio a los saldos.' });
    } catch (fallo) {
      setErrorAccion(fallo.message || 'No se pudo simular el recálculo.');
    } finally {
      setSimulando(false);
    }
  }

  async function aplicar() {
    if (!puedeEjecutar || !simulacion || aplicando) return;
    setAplicando(true);
    setErrorAccion('');
    try {
      const resultado = await apiRequest('/inventario/recalculos/aplicar', {
        token,
        method: 'POST',
        body: {
          ...solicitud,
          motivo: solicitud.motivo.trim(),
          clave_idempotencia: claveIdempotencia,
          hash_proyeccion: simulacion.hash_proyeccion,
        },
      });
      setAplicado(true);
      setConfirmarAplicacion(false);
      onNotice?.({ type: 'success', text: resultado?.recalculo?.message || resultado?.message || 'Recálculo aplicado con trazabilidad.' });
      await cargarCandidatos(pagina, filtrosAplicados);
      await cargarHistorial(paginaHistorial, filtrosAplicados);
    } catch (fallo) {
      setErrorAccion(fallo.message || 'No se pudo aplicar el recálculo.');
    } finally {
      setAplicando(false);
    }
  }

  const movimientos = Array.isArray(simulacion?.movimientos) ? simulacion.movimientos : [];
  const saldos = simulacion?.saldos_por_stream && typeof simulacion.saldos_por_stream === 'object'
    ? Object.entries(simulacion.saldos_por_stream) : [];
  const documentos = listaDeObjeto(simulacion?.documentos_afectados);
  const asignacionesLotes = Array.isArray(simulacion?.asignaciones_fisicas?.lotes) ? simulacion.asignaciones_fisicas.lotes : [];
  const asignacionesSeries = Array.isArray(simulacion?.asignaciones_fisicas?.series) ? simulacion.asignaciones_fisicas.series : [];
  const impactosNoAutomaticos = Array.isArray(simulacion?.impactos_no_automaticos) ? simulacion.impactos_no_automaticos : [];

  if (!puedeSimular) return <section className="page-content"><div className="permission-note" role="alert">No tienes permiso para consultar ni simular recálculos retroactivos de inventario.</div></section>;

  return <section className="content-page inventory-recalculation-page" aria-labelledby="inventory-recalculation-title">
    <header className="page-heading"><div><span className="eyebrow">ALMACENES · COSTO Y TRAZABILIDAD</span><h1 id="inventory-recalculation-title">Recálculo retroactivo</h1><p>Simula el orden efectivo de movimientos, el costo promedio móvil y sus impactos antes de aplicar una nueva versión del kardex.</p></div></header>

    <aside className="recalculation-notice" role="note"><strong>La simulación no modifica existencias.</strong><span>La aplicación versiona el resultado operativo. No actualiza asientos contables definitivos ni snapshots de fabricación; esos impactos requieren regularización independiente.</span></aside>

    <section className="table-card recalculation-filter-card" aria-labelledby="recalculation-filter-title">
      <header className="recalculation-section-heading"><div><h2 id="recalculation-filter-title">Buscar movimientos</h2><p>Filtra por producto, almacén o fecha efectiva original.</p></div><button className="icon-button refresh-button" type="button" aria-label="Actualizar movimientos candidatos" onClick={() => void cargarCandidatos()} disabled={cargando}>↻</button></header>
      <form className="recalculation-filter-grid" onSubmit={filtrar}>
        <label className="form-field"><span>Producto</span><SelectorRemoto id="recalculo-filtro-producto" token={token} endpoint="/productos?activo=1" collectionKey="productos" optionLabel="nombre" label="producto" value={filtros.producto_id} onChange={(value) => setFiltros((actual) => ({ ...actual, producto_id: value }))} /></label>
        <label className="form-field"><span>Almacén</span><SelectorRemoto id="recalculo-filtro-almacen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="almacén" value={filtros.almacen_id} onChange={(value) => setFiltros((actual) => ({ ...actual, almacen_id: value }))} /></label>
        <label className="form-field"><span>Desde</span><input type="date" value={filtros.desde} onChange={(event) => setFiltros((actual) => ({ ...actual, desde: event.target.value }))} /></label>
        <label className="form-field"><span>Hasta</span><input type="date" value={filtros.hasta} min={filtros.desde || undefined} onChange={(event) => setFiltros((actual) => ({ ...actual, hasta: event.target.value }))} /></label>
        <button className="primary-button" type="submit" disabled={cargando || Boolean(filtros.desde && filtros.hasta && filtros.hasta < filtros.desde)}>Aplicar filtros</button>
      </form>
    </section>

    <section className="table-card recalculation-candidates-card" aria-labelledby="recalculation-candidates-title">
      <div className="table-toolbar"><div><h2 id="recalculation-candidates-title">Operaciones candidatas</h2><small>{paginacion?.total ?? candidatos.length} operaciones · la empresa se determina en la API</small></div><button className="secondary-button" type="button" onClick={() => void cargarCandidatos()} disabled={cargando}>Actualizar</button></div>
      {error && <div className="empty-state error-state" role="alert"><strong>No se pudieron cargar los movimientos</strong><p>{error}</p><button className="secondary-button" type="button" onClick={() => void cargarCandidatos()} disabled={cargando}>Reintentar</button></div>}
      {cargando && <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando movimientos candidatos…</div>}
      {!cargando && !error && candidatos.length === 0 && <div className="empty-state"><strong>No hay operaciones para los filtros indicados</strong><p>Prueba otro rango de fecha o selecciona un producto o almacén distinto.</p></div>}
      {!cargando && !error && candidatos.length > 0 && <div className="table-scroll"><table><caption className="sr-only">Operaciones de inventario disponibles para simular recálculo</caption><thead><tr><th>Operación</th><th>Fecha efectiva</th><th>Registrada</th><th>Productos</th><th>Almacenes</th><th>Versión actual</th><th>Último recálculo</th><th>Acción</th></tr></thead><tbody>{candidatos.map((fila) => {
        const id = fila.operacion_inventario_id ?? fila.id;
        const productos = Array.isArray(fila.productos) ? fila.productos : [];
        const almacenes = Array.isArray(fila.almacenes) ? fila.almacenes : [];
        return <tr key={id}><td><strong>#{id}</strong><small>{fila.movimientos_count ?? '—'} movimientos</small></td><td>{fila.fecha_efectiva_vigente || fila.fecha_efectiva_original || '—'}</td><td>{fila.creado_at || '—'}</td><td>{productos.length ? productos.map((item) => `${item.codigo ?? ''} ${item.nombre ?? item.id ?? ''}`.trim()).join(', ') : '—'}</td><td>{almacenes.length ? almacenes.map((item) => `${item.codigo ?? ''} ${item.nombre ?? item.id ?? ''}`.trim()).join(', ') : '—'}</td><td>{fila.recalculo_version_actual ?? 'Sin versión'}</td><td>{fila.ultimo_recalculo_at ? new Date(fila.ultimo_recalculo_at).toLocaleString('es-PE') : '—'}</td><td><button className="action-link" type="button" onClick={() => seleccionar(fila)}>Seleccionar</button></td></tr>;
      })}</tbody></table></div>}
      {Number(paginacion?.last_page ?? 1) > 1 && <nav className="table-pagination" aria-label="Paginación de operaciones candidatas"><button className="secondary-button" type="button" disabled={cargando || pagina <= 1} onClick={() => setPagina((actual) => Math.max(1, actual - 1))}>Anterior</button><span aria-live="polite">Página {paginacion?.current_page ?? pagina} de {paginacion?.last_page}</span><button className="secondary-button" type="button" disabled={cargando || pagina >= Number(paginacion?.last_page)} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></nav>}
    </section>

    <section className="table-card recalculation-history-card" aria-labelledby="recalculation-history-title">
      <div className="table-toolbar"><div><h2 id="recalculation-history-title">Historial de versiones aplicadas</h2><small>{paginacionHistorial?.total ?? versiones.length} versiones · solo lectura y aislado por empresa</small></div><button className="secondary-button" type="button" onClick={() => void cargarHistorial()} disabled={cargandoHistorial}>Actualizar historial</button></div>
      {errorHistorial && <div className="empty-state error-state" role="alert"><strong>No se pudo cargar el historial</strong><p>{errorHistorial}</p><button className="secondary-button" type="button" onClick={() => void cargarHistorial()} disabled={cargandoHistorial}>Reintentar</button></div>}
      {cargandoHistorial && <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando versiones aplicadas…</div>}
      {!cargandoHistorial && !errorHistorial && versiones.length === 0 && <div className="empty-state"><strong>Aún no hay versiones aplicadas</strong><p>Las simulaciones no aparecen aquí hasta que un usuario autorizado confirma su aplicación.</p></div>}
      {!cargandoHistorial && !errorHistorial && versiones.length > 0 && <div className="table-scroll"><table><caption className="sr-only">Versiones inmutables de recálculos aplicados</caption><thead><tr><th>Versión</th><th>Operación</th><th>Fecha efectiva</th><th>Usuario y motivo</th><th>Streams vigentes</th><th>Documentos afectados</th><th>Detalle</th></tr></thead><tbody>{versiones.map((version) => {
        const docs = listaDeObjeto(version.documentos_afectados);
        return <tr key={version.id}><td><strong>#{version.version}</strong><small>{version.estado}</small></td><td>#{version.operacion_inventario_id}<small>{version.operacion?.tipo || 'Operación de inventario'}</small></td><td><small>Anterior: {version.fecha_efectiva_anterior || '—'}</small><strong>Nueva: {version.fecha_efectiva_nueva || '—'}</strong></td><td>{version.usuario?.name || 'Usuario' }<small>{version.motivo}</small></td><td>{version.streams_activos}/{version.streams_total}{version.activo_en_todos_los_streams ? ' · activa' : ' · histórica o parcial'}</td><td>{docs.length}{docs.length > 0 && <small>{docs.slice(0, 2).map(etiquetaDocumento).join(', ')}</small>}</td><td><button className="action-link" type="button" onClick={() => void verDetalleHistorial(version.id)} aria-label={`Ver detalle de la versión ${version.version}`}>Ver detalle</button></td></tr>;
      })}</tbody></table></div>}
      {Number(paginacionHistorial?.last_page ?? 1) > 1 && <nav className="table-pagination" aria-label="Paginación del historial de recálculos"><button className="secondary-button" type="button" disabled={cargandoHistorial || paginaHistorial <= 1} onClick={() => setPaginaHistorial((actual) => Math.max(1, actual - 1))}>Anterior</button><span aria-live="polite">Página {paginacionHistorial?.current_page ?? paginaHistorial} de {paginacionHistorial?.last_page}</span><button className="secondary-button" type="button" disabled={cargandoHistorial || paginaHistorial >= Number(paginacionHistorial?.last_page)} onClick={() => setPaginaHistorial((actual) => actual + 1)}>Siguiente</button></nav>}
      {idDetalleHistorial !== null && <section className="recalculation-history-detail" aria-labelledby="recalculation-history-detail-title" aria-live="polite">
        <header className="recalculation-section-heading"><div><h3 id="recalculation-history-detail-title">Detalle de la versión #{detalleHistorial?.recalculo?.version ?? ''}</h3><p>Snapshot histórico; no cambia al aplicar una versión posterior.</p></div><button className="secondary-button" type="button" onClick={() => { setIdDetalleHistorial(null); setDetalleHistorial(null); setErrorDetalle(''); }} disabled={cargandoDetalle}>Cerrar detalle</button></header>
        {cargandoDetalle && <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Cargando líneas del snapshot…</div>}
        {errorDetalle && <p className="recalculation-error" role="alert">{errorDetalle}</p>}
        {detalleHistorial?.recalculo && <><dl className="recalculation-history-metadata"><div><dt>Usuario</dt><dd>{detalleHistorial.recalculo.usuario?.name || '—'}</dd></div><div><dt>Motivo</dt><dd>{detalleHistorial.recalculo.motivo}</dd></div><div><dt>Hash de proyección</dt><dd><code>{detalleHistorial.recalculo.hash_proyeccion}</code></dd></div><div><dt>Documentos</dt><dd>{listaDeObjeto(detalleHistorial.recalculo.documentos_afectados).map(etiquetaDocumento).join(', ') || 'Ninguno detectado'}</dd></div></dl>
          {detallesVersion.length > 0 && <div className="table-scroll"><table><caption className="sr-only">Movimientos guardados en la versión histórica</caption><thead><tr><th>Fecha efectiva</th><th>Movimiento</th><th>Almacén / producto</th><th>Cantidad y saldo</th><th>Promedio anterior / nuevo</th><th>Diferencia valorizada</th></tr></thead><tbody>{detallesVersion.map((fila) => <tr key={fila.id}><td>{fila.fecha_efectiva}</td><td>#{fila.movimiento_id}<small>{fila.tipo_movimiento} · {fila.tipo_operacion}{fila.referencia ? ` · ${fila.referencia}` : ''}</small></td><td>{fila.almacen_codigo} {fila.almacen_nombre}<small>{fila.producto_codigo} {fila.producto_nombre}</small></td><td>{fila.sentido} {fila.cantidad}<small>Saldo: {fila.cantidad_anterior} → {fila.cantidad_posterior}</small></td><td>{importe(fila.costo_promedio_anterior)} → {importe(fila.costo_promedio_posterior)}</td><td className={Number(fila.diferencia_valorizada) === 0 ? '' : 'recalculation-difference'}>{importe(fila.diferencia_valorizada)}</td></tr>)}</tbody></table></div>}
          {Number(paginacionDetalle?.last_page ?? 1) > 1 && <nav className="table-pagination" aria-label="Paginación del detalle de versión"><button className="secondary-button" type="button" disabled={cargandoDetalle || paginaDetalle <= 1} onClick={() => void verDetalleHistorial(idDetalleHistorial, paginaDetalle - 1)}>Anterior</button><span aria-live="polite">Página {paginacionDetalle?.current_page ?? paginaDetalle} de {paginacionDetalle?.last_page}</span><button className="secondary-button" type="button" disabled={cargandoDetalle || paginaDetalle >= Number(paginacionDetalle?.last_page)} onClick={() => void verDetalleHistorial(idDetalleHistorial, paginaDetalle + 1)}>Siguiente</button></nav>}
        </>}
      </section>}
    </section>

    {solicitud && <section className="table-card recalculation-request-card" aria-labelledby="recalculation-request-title">
      <header className="recalculation-section-heading"><div><h2 id="recalculation-request-title">Preparar recálculo de operación #{solicitud.operacion_inventario_id}</h2><p>Un cambio en la fecha o el motivo invalida la simulación anterior.</p></div><button className="secondary-button" type="button" onClick={() => { setSolicitud(null); setSimulacion(null); setAplicado(false); }} disabled={simulando || aplicando}>Cerrar</button></header>
      <form className="recalculation-request-grid" onSubmit={simular}>
        <label className="form-field"><span>Nueva fecha efectiva <b aria-hidden="true">*</b></span><input type="date" required value={solicitud.fecha_efectiva} onChange={(event) => cambiarSolicitud('fecha_efectiva', event.target.value)} disabled={simulando || aplicando} /></label>
        <label className="form-field recalculation-reason"><span>Motivo <b aria-hidden="true">*</b></span><textarea required minLength={10} maxLength={500} rows={3} value={solicitud.motivo} onChange={(event) => cambiarSolicitud('motivo', event.target.value)} placeholder="Explica por qué debe cambiar la fecha efectiva (10 a 500 caracteres)." disabled={simulando || aplicando} /></label>
        <div className="recalculation-request-actions"><button className="primary-button" type="submit" disabled={simulando || aplicando || solicitud.motivo.trim().length < 10}>{simulando ? 'Calculando simulación…' : 'Simular recálculo'}</button>{puedeEjecutar && <button className="danger-button" type="button" onClick={() => setConfirmarAplicacion(true)} disabled={!simulacion?.hash_proyeccion || aplicado || simulando || aplicando}>Aplicar versión simulada</button>}</div>
        {readOnly && <p className="permission-footnote">La empresa está en modo de solo lectura. Puedes consultar y simular según tus permisos, pero no aplicar cambios.</p>}
      </form>
      {errorAccion && <p className="recalculation-error" role="alert">{errorAccion}</p>}
      {simulacion && <section className="recalculation-preview" aria-labelledby="recalculation-preview-title" aria-live="polite">
        <header className={`recalculation-preview-banner${aplicado ? ' is-applied' : ''}`}><div><span className="eyebrow">{aplicado ? 'VERSIÓN OPERATIVA APLICADA' : 'VISTA PREVIA · SIN CAMBIOS AÚN'}</span><h3 id="recalculation-preview-title">{aplicado ? 'Recálculo aplicado' : 'Resultado de simulación'}</h3><p>{aplicado ? 'Se aplicó la proyección operativa indicada. Las regularizaciones contables y snapshots de fabricación no se actualizan automáticamente.' : 'Este resultado es una proyección. Ningún saldo, movimiento o documento se ha cambiado todavía.'}</p></div>{simulacion.requiere_regularizacion && <span className="recalculation-status-warning">Requiere regularización</span>}</header>

        {simulacion.hash_solicitud && <p className="recalculation-hashes"><span>Solicitud <code>{simulacion.hash_solicitud}</code></span>{simulacion.hash_proyeccion && <span>Proyección <code>{simulacion.hash_proyeccion}</code></span>}</p>}

        <div className="recalculation-result-grid">
          <section className="recalculation-result-section"><h4>Movimientos proyectados y diferencias valorizadas</h4>{movimientos.length ? <div className="table-scroll"><table><caption className="sr-only">Movimientos y diferencia de costo calculados</caption><thead><tr><th>Fecha efectiva</th><th>Movimiento</th><th>Sentido</th><th>Cantidad</th><th>Costo unitario</th><th>Saldo posterior</th><th>Diferencia valorizada</th></tr></thead><tbody>{movimientos.map((fila, index) => <tr key={fila.movimiento_id ?? fila.id ?? index}><td>{fila.fecha_efectiva ? String(fila.fecha_efectiva).replace('T', ' ').slice(0, 19) : '—'}</td><td>{nombreMovimiento(fila)}{fila.stream && <small>{fila.stream}</small>}</td><td>{fila.sentido || '—'}</td><td>{fila.cantidad ?? '—'}</td><td>{importe(fila.costo_unitario)}</td><td>{fila.cantidad_posterior ?? '—'} · promedio {importe(fila.costo_promedio_posterior)}</td><td className={Number(fila.diferencia_valorizada) === 0 ? '' : 'recalculation-difference'}>{importe(fila.diferencia_valorizada)}</td></tr>)}</tbody></table></div> : <p className="recalculation-empty">La respuesta no incluye movimientos proyectados.</p>}</section>

          <section className="recalculation-result-section"><h4>Saldos finales por almacén y producto</h4>{saldos.length ? <div className="recalculation-stream-list">{saldos.map(([clave, saldo]) => <article key={clave}><strong>{clave}</strong><span>{textoSaldo(saldo?.saldo_final ?? saldo)}</span></article>)}</div> : <p className="recalculation-empty">Sin saldos por stream en la respuesta.</p>}</section>

          <section className="recalculation-result-section"><h4>Documentos afectados</h4>{documentos.length ? <ul className="recalculation-chip-list">{documentos.map((fila, index) => <li key={`${fila?._tipo ?? 'documento'}-${fila?.id ?? index}`}><strong>{fila?._tipo?.replaceAll('_', ' ') || 'Documento'}</strong><span>{etiquetaDocumento(fila)}</span></li>)}</ul> : <p className="recalculation-empty">No se identificaron documentos relacionados.</p>}</section>

          <section className="recalculation-result-section"><h4>Asignaciones físicas originales</h4><p>La proyección conserva la referencia de lotes y series; no reasigna lotes ni números de serie.</p>{asignacionesLotes.length > 0 && <div className="table-scroll"><table><caption className="sr-only">Asignaciones físicas de lotes</caption><thead><tr><th>Lote</th><th>Movimiento</th><th>Cantidad</th><th>Vencimiento</th><th>Selección</th></tr></thead><tbody>{asignacionesLotes.map((fila, index) => <tr key={fila.id ?? index}><td>{fila.codigo_lote ?? fila.lote ?? fila.lote_id ?? '—'}</td><td>{fila.movimiento_id ?? '—'}</td><td>{fila.cantidad ?? '—'}</td><td>{fila.fecha_vencimiento ?? '—'}</td><td>{fila.seleccionado_por ? 'Manual' : 'Automática'}{fila.motivo_seleccion ? ` · ${fila.motivo_seleccion}` : ''}</td></tr>)}</tbody></table></div>}{asignacionesSeries.length > 0 && <div className="table-scroll"><table><caption className="sr-only">Asignaciones físicas de series</caption><thead><tr><th>Número de serie</th><th>Movimiento</th><th>Sentido</th></tr></thead><tbody>{asignacionesSeries.map((fila, index) => <tr key={fila.id ?? index}><td>{fila.numero_serie ?? fila.serie_id ?? '—'}</td><td>{fila.movimiento_id ?? '—'}</td><td>{fila.sentido ?? '—'}</td></tr>)}</tbody></table></div>}{!asignacionesLotes.length && !asignacionesSeries.length && <p className="recalculation-empty">Esta respuesta no contiene asignaciones de lotes o series.</p>}</section>

          <section className="recalculation-result-section recalculation-nonautomatic"><h4>Impactos que requieren acción independiente</h4><p>No se modifican de forma automática durante el recálculo:</p>{impactosNoAutomaticos.length ? <ul>{impactosNoAutomaticos.map((impacto, index) => <li key={index}>{typeof impacto === 'string' ? impacto : impacto.descripcion ?? impacto.mensaje ?? 'Impacto pendiente de regularización'}</li>)}</ul> : <p className="recalculation-empty">La respuesta no reportó impactos no automáticos.</p>}<strong>Los asientos contables definitivos y snapshots de fabricación se mantienen intactos.</strong></section>
        </div>
      </section>}
    </section>}

    {confirmarAplicacion && <div className="modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !aplicando) setConfirmarAplicacion(false); }}><section className="modal-card recalculation-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="recalculation-confirm-title" tabIndex="-1"><header><div><span className="eyebrow">CONFIRMACIÓN</span><h2 id="recalculation-confirm-title">Aplicar recálculo operativo</h2></div><button className="modal-close-button" type="button" aria-label="Cerrar confirmación" onClick={() => setConfirmarAplicacion(false)} disabled={aplicando}>×</button></header><p>Se aplicará la proyección para la operación <strong>#{solicitud?.operacion_inventario_id}</strong> usando la clave de idempotencia mostrada abajo. Verifica que la simulación sea la que deseas aplicar.</p><p className="recalculation-confirm-key"><span>Clave idempotente</span><code>{claveIdempotencia}</code></p><div className="recalculation-confirm-warning" role="note"><strong>No se aplicarán regularizaciones contables ni snapshots de fabricación.</strong><span>Esos datos requieren un procedimiento independiente y autorización profesional.</span></div>{errorAccion && <p className="recalculation-error" role="alert">{errorAccion}</p>}<footer><button className="secondary-button" type="button" onClick={() => setConfirmarAplicacion(false)} disabled={aplicando}>Cancelar</button><button className="danger-button" type="button" onClick={() => void aplicar()} disabled={aplicando}>{aplicando ? 'Aplicando versión…' : 'Confirmar aplicación'}</button></footer></section></div>}
  </section>;
}
