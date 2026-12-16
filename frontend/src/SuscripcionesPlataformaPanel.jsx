import { useEffect, useState } from 'react';
import { apiRequest, collectionFrom } from './api.js';

export default function SuscripcionesPlataformaPanel({ token, onMessage }) {
  const [planes, setPlanes] = useState([]);
  const [limitesTexto, setLimitesTexto] = useState({});
  const [configuracion, setConfiguracion] = useState(null);
  const [empresas, setEmpresas] = useState([]);
  const [busquedaEmpresa, setBusquedaEmpresa] = useState('');
  const [buscandoEmpresa, setBuscandoEmpresa] = useState(false);
  const [suscripcionesState, setSuscripcionesState] = useState({ empresaId: '', items: [] });
  const [empresaId, setEmpresaId] = useState('');
  const [planId, setPlanId] = useState('');
  const [periodicidad, setPeriodicidad] = useState('mensual');
  const [accion, setAccion] = useState('activar');
  const [motivo, setMotivo] = useState('');
  const [cargando, setCargando] = useState(true);
  const [procesando, setProcesando] = useState(false);
  const [error, setError] = useState('');

  async function cargarSuscripciones(id = empresaId) {
    if (!id) return;
    try {
      const respuesta = await apiRequest(`/plataforma/suscripciones?empresa_id=${encodeURIComponent(id)}&por_pagina=100`, { token, session: 'plataforma' });
      setSuscripcionesState({ empresaId: String(id), items: collectionFrom(respuesta, 'suscripciones') });
    } catch (fallo) {
      setError(fallo.message);
    }
  }

  async function buscarEmpresas(evento) {
    evento.preventDefault();
    setBuscandoEmpresa(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/plataforma/empresas?buscar=${encodeURIComponent(busquedaEmpresa.trim())}&por_pagina=100`, { token, session: 'plataforma' });
      const lista = collectionFrom(respuesta, 'empresas');
      setEmpresas(lista);
      setEmpresaId((actual) => lista.some((empresa) => String(empresa.id) === actual) ? actual : String(lista[0]?.id ?? ''));
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setBuscandoEmpresa(false);
    }
  }

  useEffect(() => {
    let vigente = true;
    Promise.all([
      apiRequest('/plataforma/planes', { token, session: 'plataforma' }),
      apiRequest('/plataforma/configuracion-saas', { token, session: 'plataforma' }),
      apiRequest('/plataforma/empresas?por_pagina=100', { token, session: 'plataforma' }),
    ]).then(([planesRespuesta, configuracionRespuesta, empresasRespuesta]) => {
      if (!vigente) return;
      const listaPlanes = Array.isArray(planesRespuesta.planes) ? planesRespuesta.planes : [];
      setPlanes(listaPlanes);
      setLimitesTexto(Object.fromEntries(listaPlanes.map((plan) => [plan.id, JSON.stringify(plan.limites ?? {}, null, 2)])));
      setConfiguracion(configuracionRespuesta.configuracion);
      const listaEmpresas = collectionFrom(empresasRespuesta, 'empresas');
      setEmpresas(listaEmpresas);
      setEmpresaId((actual) => actual || String(listaEmpresas[0]?.id ?? ''));
      setPlanId((actual) => actual || String(listaPlanes[0]?.id ?? ''));
    }).catch((fallo) => { if (vigente) setError(fallo.message); }).finally(() => { if (vigente) setCargando(false); });

    return () => { vigente = false; };
  }, [token]);

  useEffect(() => {
    if (!empresaId) return undefined;
    let vigente = true;
    apiRequest(`/plataforma/suscripciones?empresa_id=${encodeURIComponent(empresaId)}&por_pagina=100`, { token, session: 'plataforma' })
      .then((respuesta) => { if (vigente) setSuscripcionesState({ empresaId, items: collectionFrom(respuesta, 'suscripciones') }); })
      .catch((fallo) => { if (vigente) setError(fallo.message); });
    return () => { vigente = false; };
  }, [token, empresaId]);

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
      await cargarSuscripciones();
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  if (cargando) return <div className="plataforma-empty" role="status">Cargando planes y suscripciones…</div>;
  const suscripciones = suscripcionesState.empresaId === String(empresaId) ? suscripcionesState.items : [];

  return <div className="saas-management">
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
      <form className="saas-company-search" onSubmit={buscarEmpresas}>
        <label>Buscar empresa por nombre o documento
          <input value={busquedaEmpresa} onChange={(evento) => setBusquedaEmpresa(evento.target.value)} maxLength="100" />
        </label>
        <button className="plataforma-secondary" type="submit" disabled={buscandoEmpresa}>{buscandoEmpresa ? 'Buscando…' : 'Buscar empresa'}</button>
      </form>
      <form className="saas-subscription-form" onSubmit={guardarSuscripcion}>
        <label>Empresa<select required value={empresaId} onChange={(evento) => setEmpresaId(evento.target.value)}><option value="">Selecciona una empresa</option>{empresas.map((empresa) => <option key={empresa.id} value={empresa.id}>{empresa.nombre_comercial || empresa.razon_social} · #{empresa.id}</option>)}</select></label>
        <label>Plan<select required value={planId} onChange={(evento) => setPlanId(evento.target.value)}>{planes.filter((plan) => plan.activo).map((plan) => <option key={plan.id} value={plan.id}>{plan.nombre}</option>)}</select></label>
        <label>Operación<select value={accion} onChange={(evento) => setAccion(evento.target.value)}><option value="activar">Activar</option><option value="renovar">Renovar</option></select></label>
        <label>Periodicidad<select value={periodicidad} onChange={(evento) => setPeriodicidad(evento.target.value)}><option value="mensual">Mensual</option><option value="anual">Anual</option></select></label>
        <label className="saas-reason">Motivo obligatorio<textarea minLength="5" maxLength="500" required value={motivo} onChange={(evento) => setMotivo(evento.target.value)} /></label>
        <button className="plataforma-primary" type="submit" disabled={procesando || !empresaId || !planId}>{procesando ? 'Guardando…' : accion === 'renovar' ? 'Registrar renovación' : 'Activar suscripción'}</button>
      </form>
      <div className="plataforma-table-wrap"><table className="plataforma-table"><caption className="sr-only">Historial de suscripciones de la empresa seleccionada</caption><thead><tr><th>Plan</th><th>Estado</th><th>Periodicidad</th><th>Importe</th><th>Inicio</th><th>Vencimiento</th></tr></thead><tbody>
        {suscripciones.length === 0 && <tr><td colSpan="6" className="plataforma-empty">No hay suscripciones registradas. Las empresas existentes requieren activación manual.</td></tr>}
        {suscripciones.map((item) => <tr key={item.id}><td>{item.plan_nombre}</td><td>{item.fecha_fin && new Date(item.fecha_fin) <= new Date() ? 'Vencida' : item.estado}</td><td>{item.periodicidad ?? 'Prueba'}</td><td>{item.moneda} {item.precio}</td><td>{String(item.fecha_inicio).slice(0, 10)}</td><td>{String(item.fecha_fin).slice(0, 10)}</td></tr>)}
      </tbody></table></div>
    </section>
  </div>;
}
