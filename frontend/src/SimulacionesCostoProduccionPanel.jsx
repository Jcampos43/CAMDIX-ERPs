import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import './simulaciones-costo-produccion.css';

const ENTRADAS_INICIALES = {
  unidades_procesadas: '0.000000',
  unidades_buenas: '0.000000',
  capacidad_normal_unidades: '1.000000',
  mano_obra_directa_importe: '0.0000000000',
  indirectos_variables_importe: '0.0000000000',
  indirectos_fijos_incurridos_importe: '0.0000000000',
  merma_normal_importe: '0.0000000000',
  merma_anormal_importe: '0.0000000000',
  otros_costos_anormales_importe: '0.0000000000',
  wip_inicial_importe: '0.0000000000',
  wip_final_importe: '0.0000000000',
};

function nuevaClave() {
  if (!globalThis.crypto?.randomUUID) throw new Error('No se pudo generar una clave segura de idempotencia.');
  return globalThis.crypto.randomUUID();
}

function decimalValido(valor, escala) {
  const patron = escala === 6 ? /^\d{1,16}(?:\.\d{1,6})?$/ : /^\d{1,20}(?:\.\d{1,10})?$/;
  return patron.test(String(valor).trim());
}

function fechaLegible(valor) {
  if (!valor) return '—';
  const fecha = new Date(valor);
  return Number.isNaN(fecha.getTime()) ? '—' : fecha.toLocaleString();
}

export default function SimulacionesCostoProduccionPanel({ token, orden, permissions = [], readOnly = false, onNotice }) {
  const [abierto, setAbierto] = useState(false);
  const [entradas, setEntradas] = useState(ENTRADAS_INICIALES);
  const [historial, setHistorial] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [resultado, setResultado] = useState(null);
  const [cargando, setCargando] = useState(false);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [errorFormulario, setErrorFormulario] = useState('');
  const clave = useRef(null);
  const solicitud = useRef(0);
  const puedeVer = permissions.includes('fabricacion.ordenes.ver') && permissions.includes('fabricacion.ordenes.costos.ver');
  const puedeGuardar = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.planificar');

  const cargar = useCallback(async (pagina = 1) => {
    if (!puedeVer) return;
    const actual = ++solicitud.current;
    setCargando(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${orden.id}/costos-preliminares/simulaciones?por_pagina=10&page=${pagina}`, { token });
      if (actual !== solicitud.current) return;
      setHistorial(collectionFrom(respuesta, 'simulaciones'));
      setPaginacion(paginationFrom(respuesta, 'simulaciones'));
    } catch (fallo) {
      if (actual === solicitud.current) setError(fallo.message || 'No se pudo cargar el historial de simulaciones.');
    } finally {
      if (actual === solicitud.current) setCargando(false);
    }
  }, [orden.id, puedeVer, token]);

  useEffect(() => () => { solicitud.current += 1; }, [orden.id, token]);

  if (!puedeVer) return null;

  function cambiar(campo, valor) {
    clave.current = null;
    setEntradas((actuales) => ({ ...actuales, [campo]: valor }));
  }

  async function guardar(evento) {
    evento.preventDefault();
    setErrorFormulario('');
    if (!decimalValido(entradas.unidades_procesadas, 6)
      || !decimalValido(entradas.unidades_buenas, 6)
      || !decimalValido(entradas.capacidad_normal_unidades, 6)
      || Object.entries(entradas).some(([campo, valor]) => campo.endsWith('_importe') && !decimalValido(valor, 10))) {
      setErrorFormulario('Revisa las cantidades (hasta 6 decimales) y los importes (hasta 10 decimales).');
      return;
    }
    if (!/[1-9]/.test(entradas.capacidad_normal_unidades)) {
      setErrorFormulario('La capacidad normal debe ser mayor que cero.');
      return;
    }
    if (!clave.current) clave.current = nuevaClave();
    setGuardando(true);
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${orden.id}/costos-preliminares/simulaciones`, {
        token,
        method: 'POST',
        body: { ...entradas, clave_idempotencia: clave.current },
      });
      setResultado(respuesta.simulacion ?? null);
      await cargar(1);
      onNotice?.({ type: 'success', text: respuesta.message || 'Simulación preliminar guardada.' });
    } catch (fallo) {
      setErrorFormulario(fallo.message || 'No se pudo guardar la simulación. Puedes reintentar sin cambiar los datos.');
    } finally {
      setGuardando(false);
    }
  }

  return <section className="formula-detail-panel formula-reservation-panel simulation-panel" aria-labelledby={`sim-costo-title-${orden.id}`}>
    <header className="formula-reservation-heading">
      <div><span className="eyebrow">WIP Y COSTEO PRELIMINAR</span><h2 id={`sim-costo-title-${orden.id}`}>Simulaciones versionadas</h2></div>
      <button type="button" className="secondary-button" aria-expanded={abierto} onClick={() => {
        const siguiente = !abierto;
        setAbierto(siguiente);
        if (siguiente) cargar(1);
      }}>{abierto ? 'Ocultar simulaciones' : 'Consultar simulaciones'}</button>
    </header>
    <p className="formula-help">Cada versión conserva los snapshots reales de materiales y los supuestos que declares. No liquida la orden, no genera asientos y no ingresa producto terminado al inventario valorizado.</p>
    {abierto && <div className="simulation-content">
      {puedeGuardar ? <form className="simulation-form" onSubmit={guardar}>
        <h3>Nuevo escenario</h3>
        <p className="formula-help">Registra solo importes respaldados. Las mermas declaradas deben cuadrar con el snapshot operativo de la orden.</p>
        <div className="simulation-grid">
          <label>Unidades procesadas<input inputMode="decimal" value={entradas.unidades_procesadas} onChange={(e) => cambiar('unidades_procesadas', e.target.value)} /></label>
          <label>Unidades conformes<input inputMode="decimal" value={entradas.unidades_buenas} onChange={(e) => cambiar('unidades_buenas', e.target.value)} /></label>
          <label>Capacidad normal (unidades)<input inputMode="decimal" value={entradas.capacidad_normal_unidades} onChange={(e) => cambiar('capacidad_normal_unidades', e.target.value)} /></label>
          <label>Mano de obra directa<input inputMode="decimal" value={entradas.mano_obra_directa_importe} onChange={(e) => cambiar('mano_obra_directa_importe', e.target.value)} /></label>
          <label>Indirectos variables<input inputMode="decimal" value={entradas.indirectos_variables_importe} onChange={(e) => cambiar('indirectos_variables_importe', e.target.value)} /></label>
          <label>Indirectos fijos incurridos<input inputMode="decimal" value={entradas.indirectos_fijos_incurridos_importe} onChange={(e) => cambiar('indirectos_fijos_incurridos_importe', e.target.value)} /></label>
          <label>Merma normal<input inputMode="decimal" value={entradas.merma_normal_importe} onChange={(e) => cambiar('merma_normal_importe', e.target.value)} /></label>
          <label>Merma anormal<input inputMode="decimal" value={entradas.merma_anormal_importe} onChange={(e) => cambiar('merma_anormal_importe', e.target.value)} /></label>
          <label>Otros costos anormales<input inputMode="decimal" value={entradas.otros_costos_anormales_importe} onChange={(e) => cambiar('otros_costos_anormales_importe', e.target.value)} /></label>
          <label>WIP inicial declarado<input inputMode="decimal" value={entradas.wip_inicial_importe} onChange={(e) => cambiar('wip_inicial_importe', e.target.value)} /></label>
          <label>WIP final declarado<input inputMode="decimal" value={entradas.wip_final_importe} onChange={(e) => cambiar('wip_final_importe', e.target.value)} /></label>
        </div>
        {errorFormulario && <p className="simulation-error" role="alert">{errorFormulario}</p>}
        <button className="primary-button" type="submit" disabled={guardando}>{guardando ? 'Guardando snapshot...' : 'Guardar nueva versión preliminar'}</button>
      </form> : <p className="formula-help" role="status">Tu rol solo puede consultar las versiones existentes.</p>}
      {resultado && <article className="simulation-result" aria-live="polite"><h3>Versión {resultado.version} guardada</h3><dl className="formula-cost-summary">
        <div><dt>Costo elegible preliminar</dt><dd>{resultado.snapshot?.previsualizacion?.costos?.costo_elegible_preliminar ?? '—'}</dd></div>
        <div><dt>WIP final declarado</dt><dd>{resultado.snapshot?.previsualizacion?.costos?.wip_final_declarado ?? '—'}</dd></div>
        <div><dt>Producción terminada preliminar</dt><dd>{resultado.snapshot?.previsualizacion?.costos?.costo_produccion_terminada_preliminar ?? '—'}</dd></div>
        <div><dt>Costo unitario preliminar</dt><dd>{resultado.snapshot?.previsualizacion?.costos?.costo_unitario_terminado_preliminar ?? '—'}</dd></div>
      </dl><p className="formula-help">Solo simulación. La política contable no está aprobada; inventario y contabilidad no fueron modificados.</p></article>}
      {error && <p className="simulation-error" role="alert">{error}<button type="button" className="secondary-button" onClick={() => cargar(1)}>Reintentar historial</button></p>}
      {cargando && historial.length === 0 ? <p className="formula-loading" role="status">Consultando versiones...</p> : <div className="formula-table-scroll"><table className="formula-table" aria-label={`Versiones de simulación de costo de ${orden.codigo}`}><thead><tr><th scope="col">Versión</th><th scope="col">Fecha</th><th scope="col">WIP final</th><th scope="col">Costo terminado preliminar</th><th scope="col">Estado</th></tr></thead><tbody>{historial.map((fila) => <tr key={fila.id}><td data-label="Versión">{fila.version}</td><td data-label="Fecha">{fechaLegible(fila.created_at)}</td><td data-label="WIP final">{fila.snapshot?.previsualizacion?.costos?.wip_final_declarado ?? '—'}</td><td data-label="Costo terminado preliminar">{fila.snapshot?.previsualizacion?.costos?.costo_produccion_terminada_preliminar ?? '—'}</td><td data-label="Estado">{fila.estado}</td></tr>)}{historial.length === 0 && !cargando && <tr><td colSpan="5">Todavía no hay simulaciones guardadas.</td></tr>}</tbody></table></div>}
      {paginacion?.last_page > 1 && <div className="formula-pagination" role="group" aria-label="Paginación de simulaciones"><button type="button" className="secondary-button" onClick={() => cargar(paginacion.current_page - 1)} disabled={cargando || paginacion.current_page <= 1}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page}</span><button type="button" className="secondary-button" onClick={() => cargar(paginacion.current_page + 1)} disabled={cargando || paginacion.current_page >= paginacion.last_page}>Siguiente</button></div>}
    </div>}
  </section>;
}
