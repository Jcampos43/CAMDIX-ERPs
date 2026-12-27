import { useEffect, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import IndicadoresSaasPanel from './IndicadoresSaasPanel.jsx';

export default function SuscripcionesPlataformaPanel({ token, onMessage }) {
  const [planes, setPlanes] = useState([]);
  const [limitesTexto, setLimitesTexto] = useState({});
  const [configuracion, setConfiguracion] = useState(null);
  const [suscripcionesState, setSuscripcionesState] = useState({ empresaId: '', items: [], pagina: 1, ultimaPagina: 1, total: 0, revision: 0 });
  const [empresaId, setEmpresaId] = useState('');
  const [paginaSuscripciones, setPaginaSuscripciones] = useState(1);
  const [revisionSuscripciones, setRevisionSuscripciones] = useState(0);
  const [planId, setPlanId] = useState('');
  const [periodicidad, setPeriodicidad] = useState('mensual');
  const [accion, setAccion] = useState('activar');
  const [motivo, setMotivo] = useState('');
  const [tipoSimulacion, setTipoSimulacion] = useState('suscripcion.renovada');
  const [modoCancelacion, setModoCancelacion] = useState('fin_periodo');
  const [suscripcionCancelacionId, setSuscripcionCancelacionId] = useState('');
  const [eventoSimulacionId, setEventoSimulacionId] = useState(() => crypto.randomUUID());
  const [eventosSimulados, setEventosSimulados] = useState({ empresaId: '', items: [] });
  const [simuladorHabilitado, setSimuladorHabilitado] = useState(false);
  const [cargando, setCargando] = useState(true);
  const [procesando, setProcesando] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let vigente = true;
    Promise.all([
      apiRequest('/plataforma/planes', { token, session: 'plataforma' }),
      apiRequest('/plataforma/configuracion-saas', { token, session: 'plataforma' }),
      apiRequest('/plataforma/pasarela-prueba/estado', { token, session: 'plataforma' }),
    ]).then(([planesRespuesta, configuracionRespuesta, simuladorRespuesta]) => {
      if (!vigente) return;
      const listaPlanes = Array.isArray(planesRespuesta.planes) ? planesRespuesta.planes : [];
      setPlanes(listaPlanes);
      setLimitesTexto(Object.fromEntries(listaPlanes.map((plan) => [plan.id, JSON.stringify(plan.limites ?? {}, null, 2)])));
      setConfiguracion(configuracionRespuesta.configuracion);
      setSimuladorHabilitado(Boolean(simuladorRespuesta.simulador?.habilitado));
      setPlanId((actual) => actual || String(listaPlanes[0]?.id ?? ''));
    }).catch((fallo) => { if (vigente) setError(fallo.message); }).finally(() => { if (vigente) setCargando(false); });

    return () => { vigente = false; };
  }, [token]);

  useEffect(() => {
    if (!empresaId) return undefined;
    let vigente = true;
    apiRequest(`/plataforma/suscripciones?empresa_id=${encodeURIComponent(empresaId)}&por_pagina=25&page=${paginaSuscripciones}`, { token, session: 'plataforma' })
      .then((respuesta) => {
        if (!vigente) return;
        const paginacion = paginationFrom(respuesta, 'suscripciones');
        setSuscripcionesState({
          empresaId,
          items: collectionFrom(respuesta, 'suscripciones'),
          pagina: Number(paginacion?.current_page ?? paginaSuscripciones),
          ultimaPagina: Math.max(1, Number(paginacion?.last_page ?? 1)),
          total: Number(paginacion?.total ?? 0),
          revision: revisionSuscripciones,
        });
      })
      .catch((fallo) => {
        if (!vigente) return;
        setSuscripcionesState({ empresaId, items: [], pagina: paginaSuscripciones, ultimaPagina: 1, total: 0, revision: revisionSuscripciones });
        setError(fallo.message);
      });
    if (simuladorHabilitado) {
      apiRequest(`/plataforma/pasarela-prueba/eventos?empresa_id=${encodeURIComponent(empresaId)}&por_pagina=10`, { token, session: 'plataforma' })
        .then((respuesta) => { if (vigente) setEventosSimulados({ empresaId: String(empresaId), items: collectionFrom(respuesta, 'eventos') }); })
        .catch((fallo) => { if (vigente) setError(fallo.message); });
    }
    return () => { vigente = false; };
  }, [token, empresaId, paginaSuscripciones, revisionSuscripciones, simuladorHabilitado]);

  async function guardarPlan(evento, plan) {
    evento.preventDefault();
    setError('');
    let limites;
    try {
      limites = JSON.parse(limitesTexto[plan.id] || '{}');
      if (!limites || Array.isArray(limites) || typeof limites !== 'object') throw new Error('Los límites deben ser un objeto JSON.');
    } catch (fallo) {
      setError(fallo.message || 'El JSON de límites no es válido.');
      return;
    }
    setProcesando(true);
    try {
      const respuesta = await apiRequest(`/plataforma/planes/${plan.id}`, {
        token,
        method: 'PATCH',
        session: 'plataforma',
        body: { ...plan, limites, motivo: plan.motivo ?? 'Edición de plan desde el portal.' },
      });
      setPlanes((anteriores) => anteriores.map((item) => item.id === plan.id ? respuesta.plan : item));
      setLimitesTexto((anteriores) => ({ ...anteriores, [plan.id]: JSON.stringify(respuesta.plan.limites ?? {}, null, 2) }));
      onMessage(respuesta.message);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function guardarConfiguracion(evento) {
    evento.preventDefault();
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest('/plataforma/configuracion-saas', {
        token,
        method: 'PATCH',
        session: 'plataforma',
        body: { dias_prueba: Number(configuracion.dias_prueba), motivo: 'Actualización del periodo de prueba desde el portal.' },
      });
      setConfiguracion(respuesta.configuracion);
      onMessage(respuesta.message);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function guardarSuscripcion(evento) {
    evento.preventDefault();
    if (!empresaId || !planId || motivo.trim().length < 5) return;
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/plataforma/empresas/${empresaId}/suscripciones/${accion}`, {
        token,
        method: 'POST',
        session: 'plataforma',
        body: {
          plan_id: Number(planId),
          periodicidad,
          clave_idempotencia: crypto.randomUUID(),
          motivo: motivo.trim(),
        },
      });
      setMotivo('');
      onMessage(respuesta.message);
      setPaginaSuscripciones(1);
      setRevisionSuscripciones((actual) => actual + 1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function simularEvento(evento) {
    evento.preventDefault();
    if (!empresaId) return;
    const body = {
      evento_id: eventoSimulacionId,
      tipo_evento: tipoSimulacion,
      empresa_id: Number(empresaId),
      ...(tipoSimulacion === 'suscripcion.renovada'
        ? { plan_id: Number(planId), periodicidad }
        : { suscripcion_empresa_id: Number(suscripcionCancelacionId), modo_cancelacion: modoCancelacion }),
    };
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest('/plataforma/pasarela-prueba/simular', {
        token,
        method: 'POST',
        session: 'plataforma',
        body,
      });
      onMessage(`Simulación local: ${respuesta.message}`);
      setEventoSimulacionId(crypto.randomUUID());
      setPaginaSuscripciones(1);
      setRevisionSuscripciones((actual) => actual + 1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  if (cargando) return <div className="plataforma-empty" role="status">Cargando planes y suscripciones…</div>;
  const estadoSuscripcionesVigente = suscripcionesState.empresaId === String(empresaId)
    && suscripcionesState.pagina === paginaSuscripciones
    && suscripcionesState.revision === revisionSuscripciones;
  const suscripciones = estadoSuscripcionesVigente ? suscripcionesState.items : [];
  const cargandoSuscripciones = Boolean(empresaId) && !estadoSuscripcionesVigente;
  const eventosSimuladosActuales = eventosSimulados.empresaId === String(empresaId) ? eventosSimulados.items : [];

  return <div className="saas-management">
    <IndicadoresSaasPanel token={token} />
    {error && <div className="plataforma-alert error" role="alert">{error}</div>}
    <section className="plataforma-saas-section" aria-labelledby="saas-prueba-titulo">
      <h2 id="saas-prueba-titulo">Periodo de prueba</h2>
      <form className="plataforma-filters" onSubmit={guardarConfiguracion}>
        <label>Días configurados
          <input type="number" min="1" max="365" required value={configuracion?.dias_prueba ?? ''} onChange={(evento) => setConfiguracion({ ...configuracion, dias_prueba: evento.target.value })} />
        </label>
        <button className="plataforma-primary" type="submit" disabled={procesando}>Guardar y auditar</button>
      </form>
      <p className="plataforma-footnote">El cambio afecta a empresas nuevas. Las pruebas existentes conservan las fechas que recibieron al registrarse.</p>
    </section>

    <section className="plataforma-saas-section" aria-labelledby="saas-planes-titulo">
      <h2 id="saas-planes-titulo">Planes y precios</h2>
      <div className="saas-plan-grid">{planes.map((plan) => <form className="saas-plan-card" key={plan.id} onSubmit={(evento) => guardarPlan(evento, plan)}>
        <header><strong>{plan.nombre}</strong><small>Código protegido: {plan.codigo}</small></header>
        <label>Nombre visible<input required maxLength="100" value={plan.nombre} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, nombre: evento.target.value } : item))} /></label>
        <label>Descripción<textarea maxLength="500" value={plan.descripcion ?? ''} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, descripcion: evento.target.value } : item))} /></label>
        <div className="saas-price-row"><label>Mensual<input type="number" min="0" step="0.01" value={plan.precio_mensual ?? ''} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, precio_mensual: evento.target.value === '' ? null : evento.target.value } : item))} /></label><label>Anual<input type="number" min="0" step="0.01" value={plan.precio_anual ?? ''} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, precio_anual: evento.target.value === '' ? null : evento.target.value } : item))} /></label></div>
        <label>Moneda<select value={plan.moneda} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, moneda: evento.target.value } : item))}><option value="PEN">PEN</option><option value="USD">USD</option></select></label>
        <label>Límites configurables (JSON)<textarea rows="4" spellCheck="false" value={limitesTexto[plan.id] ?? '{}'} onChange={(evento) => setLimitesTexto((items) => ({ ...items, [plan.id]: evento.target.value }))} /></label>
        <label className="saas-plan-active"><input type="checkbox" checked={Boolean(plan.activo)} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, activo: evento.target.checked } : item))} /> Plan disponible</label>
        <label>Motivo de auditoría<input minLength="5" maxLength="500" required value={plan.motivo ?? ''} onChange={(evento) => setPlanes((items) => items.map((item) => item.id === plan.id ? { ...item, motivo: evento.target.value } : item))} /></label>
        <button className="plataforma-primary" type="submit" disabled={procesando}>Guardar plan</button>
      </form>)}</div>
      <p className="plataforma-footnote">No se procesa ningún pago. Los límites quedan configurados en el snapshot de cada suscripción.</p>
    </section>

    <section className="plataforma-saas-section" aria-labelledby="saas-activar-titulo">
      <h2 id="saas-activar-titulo">Activar o renovar una empresa</h2>
      <form className="saas-subscription-form" onSubmit={guardarSuscripcion}>
        <label>Empresa<SelectorRemoto id="suscripcion-empresa" token={token} session="plataforma" endpoint="/plataforma/empresas" collectionKey="empresas" optionLabel={(empresa) => `${empresa.nombre_comercial || empresa.razon_social} · #${empresa.id}`} label="Empresa" value={empresaId} required disabled={procesando} contextKey="plataforma" onChange={(id) => { setError(''); setEmpresaId(id); setPaginaSuscripciones(1); }} /></label>
        <label>Plan<select required value={planId} onChange={(evento) => setPlanId(evento.target.value)}>{planes.filter((plan) => plan.activo).map((plan) => <option key={plan.id} value={plan.id}>{plan.nombre}</option>)}</select></label>
        <label>Operación<select value={accion} onChange={(evento) => setAccion(evento.target.value)}><option value="activar">Activar</option><option value="renovar">Renovar</option></select></label>
        <label>Periodicidad<select value={periodicidad} onChange={(evento) => setPeriodicidad(evento.target.value)}><option value="mensual">Mensual</option><option value="anual">Anual</option></select></label>
        <label className="saas-reason">Motivo obligatorio<textarea minLength="5" maxLength="500" required value={motivo} onChange={(evento) => setMotivo(evento.target.value)} /></label>
        <button className="plataforma-primary" type="submit" disabled={procesando || !empresaId || !planId}>{procesando ? 'Guardando…' : accion === 'renovar' ? 'Registrar renovación' : 'Activar suscripción'}</button>
      </form>
      <section className="saas-simulator" aria-labelledby="saas-simulador-titulo">
        <header>
          <div><span className="saas-simulator-badge">SOLO LOCAL · SIN COBROS</span><h3 id="saas-simulador-titulo">Sandbox de eventos de pasarela</h3></div>
          <p>El servidor firma y verifica eventos HMAC de prueba. No se conecta a proveedores ni mueve dinero.</p>
        </header>
        {!simuladorHabilitado ? <p className="plataforma-footnote" role="status">Sandbox deshabilitado en esta instancia. Solo puede habilitarse explícitamente en desarrollo local o pruebas; no se realiza ningún cobro.</p> : <>
        <form className="saas-subscription-form" onSubmit={simularEvento}>
          <label>Evento de prueba<select value={tipoSimulacion} onChange={(evento) => setTipoSimulacion(evento.target.value)} disabled={procesando}>
            <option value="suscripcion.renovada">Renovación simulada</option>
            <option value="suscripcion.cancelada">Cancelación simulada</option>
          </select></label>
          {tipoSimulacion === 'suscripcion.renovada' ? <>
            <label>Plan configurable<select required value={planId} onChange={(evento) => setPlanId(evento.target.value)} disabled={procesando}>{planes.filter((plan) => plan.activo).map((plan) => <option key={plan.id} value={plan.id}>{plan.nombre}</option>)}</select></label>
            <label>Periodicidad<select value={periodicidad} onChange={(evento) => setPeriodicidad(evento.target.value)} disabled={procesando}><option value="mensual">Mensual</option><option value="anual">Anual</option></select></label>
          </> : <>
            <label>Suscripción<select required value={suscripcionCancelacionId} onChange={(evento) => setSuscripcionCancelacionId(evento.target.value)} disabled={procesando || !empresaId}>
              <option value="">Selecciona una suscripción</option>
              {suscripciones.filter((item) => ['prueba', 'activa', 'cancelacion_pendiente'].includes(item.estado)).map((item) => <option key={item.id} value={item.id}>{item.plan_nombre} · vence {String(item.fecha_fin).slice(0, 10)} · {item.estado}</option>)}
            </select></label>
            <label>Aplicación<select value={modoCancelacion} onChange={(evento) => setModoCancelacion(evento.target.value)} disabled={procesando}><option value="fin_periodo">Al final del periodo (predeterminado)</option><option value="inmediata">Inmediata (simulación explícita)</option></select></label>
          </>}
          <div className="saas-simulator-actions">
            <small>Evento idempotente: {eventoSimulacionId}</small>
            <button className="plataforma-primary" type="submit" disabled={procesando || !empresaId || (tipoSimulacion === 'suscripcion.renovada' ? !planId : !suscripcionCancelacionId)}>{procesando ? 'Procesando simulación…' : 'Enviar evento de prueba'}</button>
          </div>
        </form>
        {tipoSimulacion === 'suscripcion.cancelada' && modoCancelacion === 'fin_periodo' && <p className="plataforma-footnote">La empresa conserva escritura hasta la fecha de fin registrada. No se eliminan datos.</p>}
        <div className="plataforma-table-wrap"><table className="plataforma-table saas-events-table"><caption className="sr-only">Eventos de pasarela simulados para la empresa</caption><thead><tr><th>Tipo</th><th>Resultado</th><th>Evento</th><th>Procesado</th></tr></thead><tbody>
          {eventosSimuladosActuales.length === 0 && <tr><td colSpan="4" className="plataforma-empty">Sin eventos simulados para esta empresa.</td></tr>}
          {eventosSimuladosActuales.map((evento) => <tr key={evento.id}><td>{evento.tipo_evento}</td><td>{evento.resultado?.suscripcion?.estado ?? 'Registrado'}</td><td><code>{evento.evento_id}</code></td><td>{String(evento.procesado_en).slice(0, 16).replace('T', ' ')}</td></tr>)}
        </tbody></table></div>
        </>}
      </section>
      <div className="plataforma-table-wrap"><table className="plataforma-table"><caption className="sr-only">Historial de suscripciones de la empresa seleccionada</caption><thead><tr><th>Plan</th><th>Estado</th><th>Periodicidad</th><th>Importe</th><th>Inicio</th><th>Vencimiento</th></tr></thead><tbody>
        {cargandoSuscripciones && <tr><td colSpan="6" className="plataforma-empty" role="status">Cargando suscripciones…</td></tr>}
        {!cargandoSuscripciones && suscripciones.length === 0 && <tr><td colSpan="6" className="plataforma-empty">No hay suscripciones registradas. Las empresas existentes requieren activación manual.</td></tr>}
        {suscripciones.map((item) => <tr key={item.id}><td>{item.plan_nombre}</td><td>{item.fecha_fin && new Date(item.fecha_fin) <= new Date() ? 'Vencida' : item.estado}</td><td>{item.periodicidad ?? 'Prueba'}</td><td>{item.moneda} {item.precio}</td><td>{String(item.fecha_inicio).slice(0, 10)}</td><td>{String(item.fecha_fin).slice(0, 10)}</td></tr>)}
      </tbody></table></div>
      {estadoSuscripcionesVigente && suscripcionesState.total > 0 && <nav className="selector-remoto-paginacion" aria-label="Paginación del historial de suscripciones">
        <span role="status">{suscripcionesState.total} registros · página {suscripcionesState.pagina} de {suscripcionesState.ultimaPagina}</span>
        <button type="button" onClick={() => setPaginaSuscripciones((pagina) => Math.max(1, pagina - 1))} disabled={cargandoSuscripciones || suscripcionesState.pagina <= 1}>Anterior</button>
        <button type="button" onClick={() => setPaginaSuscripciones((pagina) => Math.min(suscripcionesState.ultimaPagina, pagina + 1))} disabled={cargandoSuscripciones || suscripcionesState.pagina >= suscripcionesState.ultimaPagina}>Siguiente</button>
      </nav>}
    </section>
  </div>;
}
