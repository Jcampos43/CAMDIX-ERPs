import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import { fechaISOEnZona } from './fechasEmpresa.js';
import './notas-debito-venta.css';

function claveIdempotencia() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
  throw new Error('El navegador no pudo generar una clave segura para esta solicitud.');
}

function mensajeError(error) {
  const errores = error?.payload?.errors ?? error?.errors;
  if (errores && typeof errores === 'object') {
    const primero = Object.values(errores).flat().find(Boolean);
    if (primero) return primero;
  }
  return error?.message || 'No se pudo completar la operación.';
}

export default function NotasDebitoVentaPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const puedeVer = permissions.includes('cuentas_por_cobrar.ver');
  const puedeRegistrar = !readOnly && permissions.includes('cuentas_por_cobrar.registrar_ajustes');
  const puedeRevertir = !readOnly && permissions.includes('cuentas_por_cobrar.anular_ajustes');
  const [notasResponse, setNotasResponse] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState('');
  const [crear, setCrear] = useState(false);
  const [cuentas, setCuentas] = useState([]);
  const [paginaCuentas, setPaginaCuentas] = useState(1);
  const [paginacionCuentas, setPaginacionCuentas] = useState(null);
  const [cargandoCuentas, setCargandoCuentas] = useState(false);
  const [cuentaId, setCuentaId] = useState('');
  const [datos, setDatos] = useState({ fecha: fechaISOEnZona(new Date(), company?.zona_horaria), motivo: '', importe: '' });
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [motivos, setMotivos] = useState({});
  const [fechaReversion, setFechaReversion] = useState(() => fechaISOEnZona(new Date(), company?.zona_horaria));
  const [revirtiendo, setRevirtiendo] = useState(null);
  const solicitud = useRef(0);
  const notas = collectionFrom(notasResponse, 'notas_debito');
  const paginacion = paginationFrom(notasResponse, 'notas_debito');
  const documentosElegibles = useMemo(() => cuentas.filter((cuenta) => (
    cuenta.documento
    && cuenta.documento.naturaleza === 'comercial_no_fiscal'
    && cuenta.documento.confirmado_at
    && !cuenta.documento.reversion
  )), [cuentas]);
  const cuentaSeleccionada = documentosElegibles.find((cuenta) => String(cuenta.id) === cuentaId);

  const cargar = useCallback(async () => {
    const actual = ++solicitud.current;
    setCargando(true);
    setError('');
    try {
      const response = await apiRequest(`/notas-debito-venta?page=${pagina}&por_pagina=25`, { token });
      if (solicitud.current === actual) setNotasResponse(response);
    } catch (cause) {
      if (solicitud.current === actual) {
        setNotasResponse(null);
        setError(mensajeError(cause));
      }
    } finally {
      if (solicitud.current === actual) setCargando(false);
    }
  }, [pagina, token]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void cargar();
    return () => { solicitud.current += 1; };
  }, [cargar]);

  const cargarCuentas = useCallback(async (numeroPagina = 1) => {
    setCargandoCuentas(true);
    setErrorFormulario('');
    try {
      const response = await apiRequest(`/cuentas-por-cobrar?page=${numeroPagina}&por_pagina=100`, { token });
      setCuentas(collectionFrom(response, 'cuentas_por_cobrar'));
      setPaginacionCuentas(paginationFrom(response, 'cuentas_por_cobrar'));
      setPaginaCuentas(numeroPagina);
    } catch (cause) {
      setErrorFormulario(mensajeError(cause));
    } finally {
      setCargandoCuentas(false);
    }
  }, [token]);

  async function registrar(event) {
    event.preventDefault();
    if (!puedeRegistrar || !cuentaSeleccionada || guardando) return;
    setGuardando(true);
    setErrorFormulario('');
    try {
      const response = await apiRequest('/notas-debito-venta', {
        token,
        method: 'POST',
        body: {
          documento_financiero_venta_id: Number(cuentaSeleccionada.documento_financiero_venta_id),
          fecha: datos.fecha,
          motivo: datos.motivo.trim(),
          importe: datos.importe,
          clave_idempotencia: claveIdempotencia(),
        },
      });
      onNotice?.(response?.message || 'Nota de débito comercial interna registrada.');
      setCrear(false);
      setCuentaId('');
      setDatos({ fecha: fechaISOEnZona(new Date(), company?.zona_horaria), motivo: '', importe: '' });
      await cargar();
    } catch (cause) {
      setErrorFormulario(mensajeError(cause));
    } finally {
      setGuardando(false);
    }
  }

  async function revertir(nota) {
    const motivo = (motivos[nota.id] || '').trim();
    if (!puedeRevertir || motivo.length < 5 || revirtiendo !== null) return;
    setRevirtiendo(nota.id);
    setError('');
    try {
      await apiRequest(`/notas-debito-venta/${nota.id}/revertir`, {
        token,
        method: 'POST',
        body: { fecha: fechaReversion, motivo, clave_idempotencia: claveIdempotencia() },
      });
      setMotivos((actual) => ({ ...actual, [nota.id]: '' }));
      onNotice?.('Nota de débito revertida con trazabilidad; no se eliminó el documento.');
      await cargar();
    } catch (cause) {
      setError(mensajeError(cause));
    } finally {
      setRevirtiendo(null);
    }
  }

  if (!puedeVer) return <section className="page-content"><div className="permission-note" role="alert">No tienes permiso para consultar notas de débito de esta empresa.</div></section>;

  return <section className="page-content notas-debito-page">
    <header className="page-heading"><div><span className="eyebrow">COMERCIAL · CUENTAS POR COBRAR</span><h1>Notas de débito</h1><p>Documentos comerciales internos asociados a una venta confirmada. No son comprobantes fiscales ni crean una cuenta por cobrar duplicada.</p></div>{puedeRegistrar && <button className="primary-button" type="button" onClick={() => { setCrear(true); void cargarCuentas(1); }}>Nueva nota de débito</button>}</header>

    {error && <div className="form-error" role="alert">{error}<button className="secondary-button" type="button" onClick={cargar}>Reintentar</button></div>}
    {readOnly && <p className="accounting-policy-note" role="status">La suscripción está en modo de solo lectura. Puedes consultar documentos y saldos, pero no registrar ni revertir notas.</p>}
    {cargando && <div className="table-loading" role="status">Consultando notas de débito…</div>}
    {!cargando && !error && notas.length === 0 && <div className="empty-state"><strong>No hay notas de débito registradas</strong><p>Las notas se vinculan a documentos internos confirmados y conservan su historial.</p></div>}
    {!cargando && !error && notas.length > 0 && <div className="table-scroll"><table className="notas-debito-table"><caption className="sr-only">Notas de débito comerciales de la empresa activa</caption><thead><tr><th>Número y fecha</th><th>Documento de venta</th><th>Cliente</th><th>Motivo</th><th>Importe</th><th>Vencimiento agregado</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>{notas.map((nota) => <tr key={nota.id}>
      <td>{nota.numero}<small>{nota.fecha}</small></td>
      <td>{nota.documento?.numero || `Documento #${nota.documento_financiero_venta_id}`}<small>{nota.naturaleza === 'comercial_no_fiscal' ? 'Comercial no fiscal' : nota.naturaleza}</small></td>
      <td>{nota.documento?.cliente?.razon_social || nota.documento?.cliente?.nombre_comercial || 'Cliente'}</td>
      <td>{nota.motivo}</td>
      <td>{nota.moneda} {nota.importe_total}<small>Base {nota.importe_total_moneda_base}</small></td>
      <td>Cuota #{nota.cuota?.numero}<small>Vence {nota.cuota?.fecha_vencimiento}</small></td>
      <td>{nota.reversion ? 'Revertida' : 'Confirmada'}</td>
      <td>{puedeRevertir && !nota.reversion && <div className="nota-debito-reversion"><label htmlFor={`nota-debito-fecha-reversion-${nota.id}`}>Fecha de reversión<input id={`nota-debito-fecha-reversion-${nota.id}`} type="date" value={fechaReversion} onChange={(event) => setFechaReversion(event.target.value)} /></label><label htmlFor={`nota-debito-motivo-${nota.id}`}>Motivo de reversión<input id={`nota-debito-motivo-${nota.id}`} minLength="5" maxLength="500" value={motivos[nota.id] || ''} onChange={(event) => setMotivos((actual) => ({ ...actual, [nota.id]: event.target.value }))} /></label><button className="text-button danger-text" type="button" disabled={revirtiendo !== null || (motivos[nota.id] || '').trim().length < 5} onClick={() => void revertir(nota)}>{revirtiendo === nota.id ? 'Revirtiendo…' : 'Revertir'}</button></div>}{!puedeRevertir && nota.reversion && '—'}</td>
    </tr>)}</tbody></table></div>}
    {paginacion?.last_page > 1 && <nav className="table-pagination" aria-label="Paginación de notas de débito"><button className="secondary-button" type="button" disabled={pagina <= 1 || cargando} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button><span>Página {paginacion.current_page} de {paginacion.last_page} · {paginacion.total} notas</span><button className="secondary-button" type="button" disabled={pagina >= paginacion.last_page || cargando} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></nav>}

    {crear && <div className="modal-backdrop"><section className="modal-card nota-debito-modal" role="dialog" aria-modal="true" aria-labelledby="nota-debito-titulo"><header className="modal-head"><div><span className="eyebrow">COMERCIAL · DOCUMENTO INTERNO</span><h2 id="nota-debito-titulo">Nueva nota de débito</h2></div><button className="icon-button" type="button" aria-label="Cerrar" onClick={() => { if (!guardando) setCrear(false); }} disabled={guardando}>×</button></header><form onSubmit={registrar}>
      {errorFormulario && <div className="form-error" role="alert">{errorFormulario}</div>}
      <p className="accounting-policy-note">Solo se admiten documentos comerciales no fiscales confirmados. La nota agrega un vencimiento a la cuenta existente, con la misma moneda y tipo de cambio.</p>
      <div className="nota-debito-form-grid">
        <label htmlFor="nota-debito-cuenta">Cuenta por cobrar / documento<select id="nota-debito-cuenta" value={cuentaId} onChange={(event) => setCuentaId(event.target.value)} required disabled={cargandoCuentas || guardando}><option value="">{cargandoCuentas ? 'Consultando cuentas…' : 'Selecciona un documento confirmado'}</option>{documentosElegibles.map((cuenta) => <option key={cuenta.id} value={cuenta.id}>#{cuenta.documento?.numero || cuenta.documento_financiero_venta_id} · {cuenta.cliente?.razon_social || cuenta.cliente?.nombre_comercial || 'Cliente'} · saldo {cuenta.moneda} {cuenta.saldo_pendiente}</option>)}</select></label>
        {cuentaSeleccionada && <div className="nota-debito-cuenta-resumen"><strong>Cuenta #{cuentaSeleccionada.id}</strong><span>{cuentaSeleccionada.moneda} · tipo de cambio {cuentaSeleccionada.tipo_cambio}</span><span>Saldo actual {cuentaSeleccionada.moneda} {cuentaSeleccionada.saldo_pendiente}</span></div>}
        <label htmlFor="nota-debito-fecha">Fecha<input id="nota-debito-fecha" type="date" value={datos.fecha} onChange={(event) => setDatos((actual) => ({ ...actual, fecha: event.target.value }))} required disabled={guardando} /></label>
        <label htmlFor="nota-debito-importe">Importe adicional<input id="nota-debito-importe" inputMode="decimal" pattern="^(?:0|[1-9][0-9]*)(?:[.][0-9]{1,2})?$" value={datos.importe} onChange={(event) => setDatos((actual) => ({ ...actual, importe: event.target.value }))} required disabled={guardando} /></label>
        <label className="nota-debito-motivo" htmlFor="nota-debito-motivo">Motivo<textarea id="nota-debito-motivo" minLength="5" maxLength="500" rows="3" value={datos.motivo} onChange={(event) => setDatos((actual) => ({ ...actual, motivo: event.target.value }))} required disabled={guardando} /></label>
      </div>
      {paginacionCuentas?.last_page > 1 && <nav className="table-pagination" aria-label="Paginación de cuentas por cobrar para notas"><button className="secondary-button" type="button" disabled={paginaCuentas <= 1 || cargandoCuentas} onClick={() => void cargarCuentas(paginaCuentas - 1)}>Cuentas anteriores</button><span>Página {paginaCuentas} de {paginacionCuentas.last_page}</span><button className="secondary-button" type="button" disabled={paginaCuentas >= paginacionCuentas.last_page || cargandoCuentas} onClick={() => void cargarCuentas(paginaCuentas + 1)}>Más cuentas</button></nav>}
      {!cargandoCuentas && documentosElegibles.length === 0 && <p className="empty-state">No hay documentos comerciales confirmados en esta página.</p>}
      <footer className="form-actions"><button className="secondary-button" type="button" onClick={() => setCrear(false)} disabled={guardando}>Cancelar</button><button className="primary-button" type="submit" disabled={guardando || cargandoCuentas || !cuentaSeleccionada}>{guardando ? 'Guardando…' : 'Confirmar nota interna'}</button></footer>
    </form></section></div>}
  </section>;
}
