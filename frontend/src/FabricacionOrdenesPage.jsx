import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import './fabricacion-formulas.css';

const FORMULARIO_VACIO = { codigo: '', formula_produccion_id: '', version_id: '', cantidad_objetivo: '', fecha_programada: '' };

function cantidadPositiva(valor) {
  const texto = String(valor).trim();
  return /^\d{1,16}(?:\.\d{1,6})?$/.test(texto) && /[1-9]/.test(texto);
}

function ErrorApi({ error, onRetry }) {
  if (!error) return null;
  return <div className="formula-alert" role="alert" aria-live="assertive" aria-atomic="true"><span>{error}</span>{onRetry && <button type="button" className="secondary-button" onClick={onRetry}>Reintentar</button>}</div>;
}

export default function FabricacionOrdenesPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const [ordenes, setOrdenes] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [buscar, setBuscar] = useState('');
  const [buscarAplicado, setBuscarAplicado] = useState('');
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [formulario, setFormulario] = useState(null);
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [formulas, setFormulas] = useState([]);
  const [versiones, setVersiones] = useState([]);
  const [cargandoFormulas, setCargandoFormulas] = useState(false);
  const [cargandoVersiones, setCargandoVersiones] = useState(false);
  const [detalle, setDetalle] = useState(null);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [ordenParaCancelar, setOrdenParaCancelar] = useState(null);
  const [motivoCancelacion, setMotivoCancelacion] = useState('');
  const [cancelando, setCancelando] = useState(false);
  const [errorCancelacion, setErrorCancelacion] = useState('');
  const solicitudes = useRef({ lista: 0, detalle: 0, formulas: 0, versiones: 0 });

  const puedeVer = permissions.includes('fabricacion.ordenes.ver');
  const puedePlanificar = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.planificar') && permissions.includes('fabricacion.formulas.ver');
  const puedeCancelar = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.cancelar');

  const cargar = useCallback(async (paginaSolicitada = pagina, termino = buscarAplicado) => {
    if (!puedeVer) { setCargando(false); return; }
    const actual = ++solicitudes.current.lista;
    setCargando(true);
    setError('');
    const params = new URLSearchParams({ por_pagina: '20', page: String(paginaSolicitada) });
    if (termino.trim()) params.set('buscar', termino.trim());
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes?${params.toString()}`, { token });
      if (actual !== solicitudes.current.lista) return;
      setOrdenes(collectionFrom(respuesta, 'ordenes'));
      setPaginacion(paginationFrom(respuesta, 'ordenes'));
    } catch (fallo) {
      if (actual === solicitudes.current.lista) setError(fallo.message || 'No se pudieron cargar las órdenes de producción.');
    } finally {
      if (actual === solicitudes.current.lista) setCargando(false);
    }
  }, [pagina, buscarAplicado, puedeVer, token]);

  useEffect(() => {
    const actuales = solicitudes.current;
    const timer = window.setTimeout(() => cargar(), 0);
    return () => {
      window.clearTimeout(timer);
      Object.keys(actuales).forEach((key) => { actuales[key] += 1; });
    };
  }, [cargar]);

  const cargarFormulas = useCallback(async () => {
    const actual = ++solicitudes.current.formulas;
    setCargandoFormulas(true);
    setErrorFormulario('');
    try {
      const respuesta = await apiRequest('/fabricacion/formulas?activo=1&por_pagina=100', { token });
      if (actual === solicitudes.current.formulas) setFormulas(collectionFrom(respuesta, 'formulas'));
    } catch (fallo) {
      if (actual === solicitudes.current.formulas) setErrorFormulario(fallo.message || 'No se pudieron cargar las fórmulas. Reintenta antes de crear la orden.');
    } finally {
      if (actual === solicitudes.current.formulas) setCargandoFormulas(false);
    }
  }, [token]);

  const seleccionarFormula = useCallback(async (formulaId) => {
    setFormulario((actual) => ({ ...actual, formula_produccion_id: formulaId, version_id: '' }));
    setVersiones([]);
    if (!formulaId) return;
    const actual = ++solicitudes.current.versiones;
    setCargandoVersiones(true);
    setErrorFormulario('');
    try {
      const respuesta = await apiRequest(`/fabricacion/formulas/${formulaId}`, { token });
      if (actual === solicitudes.current.versiones) setVersiones((respuesta.versiones ?? []).filter((version) => version.estado === 'publicada'));
    } catch (fallo) {
      if (actual === solicitudes.current.versiones) setErrorFormulario(fallo.message || 'No se pudieron cargar las versiones publicadas. Reintenta.');
    } finally {
      if (actual === solicitudes.current.versiones) setCargandoVersiones(false);
    }
  }, [token]);

  const abrirDetalle = useCallback(async (id) => {
    const actual = ++solicitudes.current.detalle;
    setDetalle(null);
    setCargandoDetalle(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${id}`, { token });
      if (actual === solicitudes.current.detalle) setDetalle(respuesta.orden);
    } catch (fallo) {
      if (actual === solicitudes.current.detalle) setError(fallo.message || 'No se pudo consultar la orden.');
    } finally {
      if (actual === solicitudes.current.detalle) setCargandoDetalle(false);
    }
  }, [token]);

  async function crear(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (!formulario.codigo.trim()) { setErrorFormulario('Indica un código para la orden.'); return; }
    if (!formulario.formula_produccion_id || !formulario.version_id) { setErrorFormulario('Selecciona una fórmula y una versión publicada.'); return; }
    if (!cantidadPositiva(formulario.cantidad_objetivo)) { setErrorFormulario('La cantidad objetivo debe ser positiva y tener hasta seis decimales.'); return; }
    setGuardando(true);
    try {
      const respuesta = await apiRequest('/fabricacion/ordenes', {
        token, method: 'POST',
        body: {
          codigo: formulario.codigo.trim(),
          formula_produccion_id: Number(formulario.formula_produccion_id),
          version_id: Number(formulario.version_id),
          cantidad_objetivo: formulario.cantidad_objetivo.trim(),
          ...(formulario.fecha_programada ? { fecha_programada: formulario.fecha_programada } : {}),
        },
      });
      setFormulario(null);
      setPagina(1);
      await cargar(1, buscarAplicado);
      if (respuesta.orden?.id) await abrirDetalle(respuesta.orden.id);
      onNotice?.({ type: 'success', text: respuesta.message || 'Orden de producción planificada.' });
    } catch (fallo) {
      setErrorFormulario(fallo.message || 'No se pudo planificar la orden.');
    } finally {
      setGuardando(false);
    }
  }

  async function cancelar(event) {
    event.preventDefault();
    setErrorCancelacion('');
    if (!ordenParaCancelar || !motivoCancelacion.trim()) {
      setErrorCancelacion('Indica el motivo de cancelación.');
      return;
    }
    setCancelando(true);
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${ordenParaCancelar.id}/cancelar`, {
        token,
        method: 'POST',
        body: { motivo: motivoCancelacion.trim() },
      });
      setDetalle(respuesta.orden);
      setOrdenParaCancelar(null);
      setMotivoCancelacion('');
      setPagina(1);
      await cargar(1, buscarAplicado);
      onNotice?.({ type: 'success', text: respuesta.message || 'Orden de producción cancelada.' });
    } catch (fallo) {
      setErrorCancelacion(fallo.message || 'No se pudo cancelar la orden.');
    } finally {
      setCancelando(false);
    }
  }

  if (!puedeVer) return <section className="formula-page"><div className="empty-state"><strong>No tienes permiso para consultar órdenes de producción</strong><p>Solicita acceso a un administrador de la empresa.</p></div></section>;
  const componentes = detalle?.version?.componentes ?? [];

  return <section className="formula-page" aria-labelledby="ordenes-produccion-title">
    <header className="formula-page-header">
      <div><span className="eyebrow">FABRICACIÓN · {company?.nombre_comercial || company?.razon_social || 'EMPRESA ACTIVA'}</span><h1 id="ordenes-produccion-title">Órdenes de producción</h1><p>Planifica cantidades a partir de fórmulas publicadas. Esta etapa no reserva ni mueve existencias.</p></div>
      {puedePlanificar && <button type="button" className="primary-button" onClick={() => { setErrorFormulario(''); setFormulario({ ...FORMULARIO_VACIO }); cargarFormulas(); }} disabled={cargandoFormulas}>Planificar producción</button>}
    </header>
    <ErrorApi error={error} onRetry={() => cargar()} />
    <div className="formula-layout">
      <div className="formula-list-panel">
        <form className="formula-search" role="search" onSubmit={(event) => { event.preventDefault(); setPagina(1); setBuscarAplicado(buscar.trim()); }}>
          <label htmlFor="orden-produccion-search">Buscar orden</label><div><input id="orden-produccion-search" type="search" maxLength={100} value={buscar} onChange={(event) => setBuscar(event.target.value)} placeholder="Código o fórmula" /><button className="secondary-button" type="submit">Buscar</button></div>
        </form>
        {cargando ? <p className="formula-loading" role="status" aria-live="polite">Cargando órdenes…</p>
          : ordenes.length === 0 ? <div className="formula-empty"><strong>No hay órdenes para mostrar</strong><p>Planifica una orden desde una versión publicada de una fórmula.</p></div>
            : <div className="formula-table-scroll"><table className="formula-table" aria-label="Órdenes de producción"><thead><tr><th scope="col">Código</th><th scope="col">Fórmula</th><th scope="col">Cantidad objetivo</th><th scope="col">Fecha programada</th><th scope="col">Estado</th><th scope="col"><span className="sr-only">Acciones</span></th></tr></thead><tbody>
              {ordenes.map((orden) => <tr key={orden.id}><td data-label="Código">{orden.codigo}</td><td data-label="Fórmula"><strong>{orden.formula?.nombre ?? 'Fórmula'}</strong><small>{orden.formula?.codigo ?? ''} · v{orden.version?.numero_version ?? ''}</small></td><td data-label="Cantidad objetivo">{orden.cantidad_objetivo} {orden.version?.unidad_medida?.simbolo ?? ''}</td><td data-label="Fecha programada">{orden.fecha_programada || 'Sin programar'}</td><td data-label="Estado"><span className="formula-status is-active">{orden.estado}</span></td><td data-label="Acciones"><button type="button" className="secondary-button formula-view-button" onClick={() => abrirDetalle(orden.id)}>Ver planificación</button></td></tr>)}
            </tbody></table></div>}
        {paginacion?.last_page > 1 && <div className="formula-pagination" role="group" aria-label="Paginación de órdenes de producción"><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.max(1, actual - 1))} disabled={cargando || pagina <= 1}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page} · {paginacion.total} órdenes</span><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.min(paginacion.last_page, actual + 1))} disabled={cargando || pagina >= paginacion.last_page}>Siguiente</button></div>}
      </div>
      {cargandoDetalle && <aside className="formula-detail-panel" role="status" aria-live="polite">Cargando planificación…</aside>}
      {!cargandoDetalle && detalle && <aside className="formula-detail-panel" aria-labelledby="orden-produccion-detail-title"><header><div><span className="eyebrow">PLANIFICACIÓN INMUTABLE</span><h2 id="orden-produccion-detail-title">{detalle.codigo}</h2></div><div className="formula-inline-actions">{puedeCancelar && detalle.estado === 'planificada' && <button type="button" className="secondary-button" onClick={() => { setErrorCancelacion(''); setMotivoCancelacion(''); setOrdenParaCancelar(detalle); }}>Cancelar orden</button>}<button type="button" className="text-button" onClick={() => setDetalle(null)} aria-label="Cerrar detalle">Cerrar</button></div></header><p><strong>{detalle.formula?.nombre}</strong> · versión {detalle.version?.numero_version}</p><p>Cantidad objetivo: <strong>{detalle.cantidad_objetivo} {detalle.version?.unidad_medida?.simbolo ?? ''}</strong></p><p>Estado: {detalle.estado}{detalle.fecha_programada ? ` · Programada para ${detalle.fecha_programada}` : ''}</p>{detalle.cancelacion && <p className="formula-help">Motivo de cancelación: {detalle.cancelacion.motivo} · {detalle.cancelacion.cancelada_at}</p>}<p className="formula-help">El requerimiento es una estimación guardada al planificar. El consumo real y los movimientos de inventario se registrarán en una fase posterior.</p><h3>Componentes previstos</h3>{componentes.length === 0 ? <p>No se recibieron componentes en el snapshot.</p> : <div className="formula-table-scroll"><table className="formula-table" aria-label="Componentes previstos de la orden"><thead><tr><th scope="col">Componente</th><th scope="col">Base por rendimiento</th><th scope="col">Merma prevista</th><th scope="col">Requerido estimado</th></tr></thead><tbody>{componentes.map((item) => <tr key={item.id ?? `${item.producto_id}-${item.numero_linea}`}><td data-label="Componente">{item.producto?.codigo} · {item.producto?.nombre}</td><td data-label="Base por rendimiento">{item.cantidad_base ?? item.cantidad}</td><td data-label="Merma prevista">{item.merma_porcentaje}%</td><td data-label="Requerido estimado">{item.cantidad_requerida ?? '—'}</td></tr>)}</tbody></table></div>}</aside>}
    </div>
    {formulario && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardando) setFormulario(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="orden-produccion-form-title"><header><div><span className="eyebrow">FABRICACIÓN</span><h2 id="orden-produccion-form-title">Planificar orden</h2></div><button className="text-button" type="button" onClick={() => setFormulario(null)} disabled={guardando}>Cerrar</button></header>{errorFormulario && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormulario}</p>}<form onSubmit={crear}>
      <label>Código de orden<input required maxLength={50} value={formulario.codigo} onChange={(event) => setFormulario((actual) => ({ ...actual, codigo: event.target.value }))} /></label>
      <label>Fórmula<select required value={formulario.formula_produccion_id} onChange={(event) => seleccionarFormula(event.target.value)} disabled={cargandoFormulas}><option value="">Selecciona una fórmula activa</option>{formulas.map((formula) => <option key={formula.id} value={formula.id}>{formula.codigo} · {formula.nombre}</option>)}</select></label>
      {cargandoFormulas && <p role="status" aria-live="polite">Cargando fórmulas…</p>}
      {formulario.formula_produccion_id && <label>Versión publicada<select required value={formulario.version_id} onChange={(event) => setFormulario((actual) => ({ ...actual, version_id: event.target.value }))} disabled={cargandoVersiones}><option value="">Selecciona una versión publicada</option>{versiones.map((version) => <option key={version.id} value={version.id}>v{version.numero_version} · rendimiento {version.rendimiento} {version.unidad_medida?.simbolo ?? ''}</option>)}</select></label>}
      {cargandoVersiones && <p role="status" aria-live="polite">Cargando versiones publicadas…</p>}
      <label>Cantidad objetivo<input required inputMode="decimal" maxLength={23} value={formulario.cantidad_objetivo} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad_objetivo: event.target.value }))} aria-describedby="orden-cantidad-ayuda" /></label><small id="orden-cantidad-ayuda">Usa hasta seis decimales. La cantidad debe ser mayor que cero.</small>
      <label>Fecha programada<input type="date" value={formulario.fecha_programada} onChange={(event) => setFormulario((actual) => ({ ...actual, fecha_programada: event.target.value }))} /></label>
      <p className="formula-help">Planificar no reserva inventario ni registra consumos o costos. Solo guarda una previsión basada en la versión seleccionada.</p><footer><button type="button" className="secondary-button" onClick={() => setFormulario(null)} disabled={guardando}>Cancelar</button><button type="submit" className="primary-button" disabled={guardando || cargandoFormulas || cargandoVersiones}>{guardando ? 'Planificando…' : 'Guardar planificación'}</button></footer>
    </form></section></div>}
    {ordenParaCancelar && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !cancelando) setOrdenParaCancelar(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="orden-produccion-cancel-title"><header><div><span className="eyebrow">FABRICACIÓN</span><h2 id="orden-produccion-cancel-title">Cancelar {ordenParaCancelar.codigo}</h2></div><button className="text-button" type="button" onClick={() => setOrdenParaCancelar(null)} disabled={cancelando}>Cerrar</button></header>{errorCancelacion && <p className="formula-alert" role="alert" aria-live="assertive">{errorCancelacion}</p>}<form onSubmit={cancelar}><label>Motivo de cancelación<textarea required maxLength={500} rows={4} value={motivoCancelacion} onChange={(event) => setMotivoCancelacion(event.target.value)} /></label><p className="formula-help">Solo se pueden cancelar órdenes planificadas. Esta acción no mueve ni elimina existencias.</p><footer><button type="button" className="secondary-button" onClick={() => setOrdenParaCancelar(null)} disabled={cancelando}>Volver</button><button type="submit" className="primary-button" disabled={cancelando || !motivoCancelacion.trim()}>{cancelando ? 'Cancelando…' : 'Confirmar cancelación'}</button></footer></form></section></div>}
  </section>;
}
