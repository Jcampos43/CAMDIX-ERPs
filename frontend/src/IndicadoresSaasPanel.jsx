import { useEffect, useState } from 'react';
import { apiRequest } from './api.js';

export default function IndicadoresSaasPanel({ token }) {
  const [consulta, setConsulta] = useState({ indicadores: null, error: '', cargando: true });
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    let vigente = true;
    apiRequest('/plataforma/indicadores-saas', { token, session: 'plataforma' })
      .then((respuesta) => { if (vigente) setConsulta({ indicadores: respuesta.indicadores, error: '', cargando: false }); })
      .catch((fallo) => { if (vigente) setConsulta({ indicadores: null, error: fallo.message, cargando: false }); });

    return () => { vigente = false; };
  }, [token, revision]);

  if (consulta.error) {
    return <section className="plataforma-saas-indicadores" aria-labelledby="indicadores-saas-titulo">
      <div><h3 id="indicadores-saas-titulo">Indicadores SaaS de plataforma</h3><p role="alert">{consulta.error}</p></div>
      <button type="button" className="plataforma-secondary" onClick={() => { setConsulta({ indicadores: null, error: '', cargando: true }); setRevision((actual) => actual + 1); }}>Reintentar</button>
    </section>;
  }

  if (consulta.cargando || !consulta.indicadores) {
    return <section className="plataforma-saas-indicadores" aria-labelledby="indicadores-saas-titulo" aria-busy="true">
      <h3 id="indicadores-saas-titulo">Indicadores SaaS de plataforma</h3><p role="status">Cargando indicadores…</p>
    </section>;
  }

  const { indicadores } = consulta;
  const estados = indicadores.suscripciones.por_estado;

  return <section className="plataforma-saas-indicadores" aria-labelledby="indicadores-saas-titulo">
    <div className="plataforma-saas-indicadores-head">
      <div><h3 id="indicadores-saas-titulo">Indicadores SaaS de plataforma</h3><p>Corte: {indicadores.corte_utc} UTC · Datos operativos, sin ingresos ni cobros reales.</p></div>
      <button type="button" className="plataforma-secondary" onClick={() => setRevision((actual) => actual + 1)}>Actualizar</button>
    </div>
    <dl className="plataforma-saas-indicadores-grid">
      <div><dt>Empresas activas</dt><dd>{indicadores.empresas.activas}</dd></div>
      <div><dt>Empresas suspendidas</dt><dd>{indicadores.empresas.suspendidas}</dd></div>
      <div><dt>En prueba</dt><dd>{estados.prueba}</dd></div>
      <div><dt>Suscripciones activas</dt><dd>{estados.activa}</dd></div>
      <div><dt>Cancelación pendiente</dt><dd>{estados.cancelacion_pendiente}</dd></div>
      <div><dt>Vencidas</dt><dd>{estados.vencida}</dd></div>
      <div><dt>Vencen en 7 días</dt><dd>{indicadores.suscripciones.vencen_en_7_dias}</dd></div>
      <div><dt>Vencen en 30 días</dt><dd>{indicadores.suscripciones.vencen_en_30_dias}</dd></div>
      <div><dt>Sin suscripción</dt><dd>{indicadores.empresas.sin_suscripcion}</dd></div>
    </dl>
    <details className="plataforma-saas-plan-breakdown">
      <summary>Distribución por plan</summary>
      {indicadores.suscripciones.por_plan.length === 0 ? <p>No hay suscripciones registradas.</p> : <ul>
        {indicadores.suscripciones.por_plan.map((plan) => <li key={plan.plan}>{plan.plan}: {plan.total}</li>)}
      </ul>}
    </details>
    <p className="plataforma-footnote">{indicadores.naturaleza}</p>
  </section>;
}
