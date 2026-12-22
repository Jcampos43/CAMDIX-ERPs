import { cloneElement, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import { fechaISOEnZona, formatearFechaEnZona, rangoFechasDentroDeLimite, sumarDiasISO } from './fechasEmpresa.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import SelectorRemoto from './SelectorRemoto.jsx';

const fechaHoy = (zonaHoraria) => fechaISOEnZona(new Date(), zonaHoraria);

const dineroEnCentimos = (valor) => {
  const texto = String(valor ?? '').trim();
  if (!/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/.test(texto)) return null;
  const [entero, decimal = ''] = texto.split('.');
  return BigInt(entero) * 100n + BigInt(decimal.padEnd(2, '0'));
};

const decimalPositivo = (valor, escala = 10) => {
  const texto = String(valor ?? '').trim();
  if (!/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/.test(texto)) return false;
  const [entero, decimal = ''] = texto.split('.');
  return BigInt(entero + decimal.padEnd(escala, '0')) > 0n;
};

const formatearDinero = (centimos) => `${centimos / 100n}.${String(centimos % 100n).padStart(2, '0')}`;
const claveOperacion = (tipo) => `${tipo}-${globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`}`;
const origenOperacionVisible = (operacion) => operacion.caja?.nombre ?? operacion.cuenta_bancaria?.nombre ?? 'Restringido o no disponible';
const marcaFecha = (valor, zonaHoraria) => {
  if (!valor) return '—';
  const fecha = new Date(valor);
  return Number.isNaN(fecha.getTime()) ? String(valor) : formatearFechaEnZona(fecha, zonaHoraria, { dateStyle: 'medium', timeStyle: 'short' });
};
const monto = (valor) => (valor === null || valor === undefined || valor === '' ? '0.00' : String(valor));
const importeEsperadoSesion = (session) => {
  const importe = session?.estado === 'abierta'
    ? session.importe_esperado_cierre_actual
    : session?.importe_esperado_cierre;

  return importe === null || importe === undefined ? null : monto(importe);
};
function origenPermitido(origen, permissions) {
  return (origen === 'caja' && permissions?.includes('caja.ver'))
    || (origen === 'banco' && permissions?.includes('bancos.ver'));
}

function erroresValidacion(error) {
  const errores = error?.payload?.errors ?? error?.errors;
  return errores && typeof errores === 'object' ? errores : {};
}

function idErrorCampo(campo) {
  return `tesoreria-error-${campo.replace(/[^a-zA-Z0-9_-]/g, '-')}`;
}

export function SesionesCajaPage({ token, company, permissions }) {
  const [sessions, setSessions] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [boxes, setBoxes] = useState([]);
  const [filters, setFilters] = useState({ estado: '', caja_id: '', desde: '', hasta: '', por_pagina: '25' });
  const [appliedFilters, setAppliedFilters] = useState({});
  const [loading, setLoading] = useState(true);
  const [optionsLoading, setOptionsLoading] = useState(true);
  const [error, setError] = useState('');
  const [optionsError, setOptionsError] = useState('');
  const [busy, setBusy] = useState(false);
  const [modal, setModal] = useState(null);
  const [detalleSesion, setDetalleSesion] = useState(null);
  const [exportandoDetalle, setExportandoDetalle] = useState(false);
  const [errorExportacionDetalle, setErrorExportacionDetalle] = useState('');
  const [values, setValues] = useState({ caja_id: '', importe_apertura: '', tipo_cambio: '1', importe_declarado_cierre: '', tipo_cambio_cierre: '1' });
  const requestId = useRef(0);
  const detalleRequestId = useRef(0);

  const loadOptions = useCallback(async () => {
    setOptionsLoading(true);
    setOptionsError('');
    try {
      const result = await apiRequest('/cajas?activo=1&por_pagina=100', { token });
      setBoxes(collectionFrom(result, 'cajas'));
    } catch (requestError) {
      setOptionsError(requestError.message);
    } finally {
      setOptionsLoading(false);
    }
  }, [token]);

  const loadSessions = useCallback(async (query = {}, page = 1) => {
    const currentRequestId = ++requestId.current;
    const params = new URLSearchParams({ por_pagina: String(query.por_pagina ?? '25'), page: String(page) });
    for (const field of ['estado', 'caja_id', 'desde', 'hasta']) {
      if (query[field]) params.set(field, String(query[field]));
    }
    setLoading(true);
    setError('');
    setSessions([]);
    setPagination(null);
    try {
      const result = await apiRequest(`/sesiones-caja?${params.toString()}`, { token });
      if (currentRequestId !== requestId.current) return;
      setSessions(collectionFrom(result, 'sesiones_caja'));
      setPagination(paginationFrom(result, 'sesiones_caja'));
    } catch (requestError) {
      if (currentRequestId !== requestId.current) return;
      setError(requestError.message);
      setSessions([]);
      setPagination(null);
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    // Carga asíncrona de los catálogos y sesiones; actualiza el estado al responder la API.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadOptions();
    loadSessions();
    return () => {
      requestId.current += 1;
      detalleRequestId.current += 1;
    };
  }, [loadOptions, loadSessions]);

  const canOpen = permissions?.includes('caja.abrir');
  const canClose = permissions?.includes('caja.cerrar');
  const filtrosImpresion = [
    appliedFilters.estado && `Estado: ${appliedFilters.estado}`,
    appliedFilters.caja_id && `Caja: ${boxes.find((item) => String(item.id) === String(appliedFilters.caja_id))?.nombre ?? `#${appliedFilters.caja_id}`}`,
    appliedFilters.desde && `Desde: ${appliedFilters.desde}`,
    appliedFilters.hasta && `Hasta: ${appliedFilters.hasta}`,
  ].filter(Boolean);

  function applyFilters(event) {
    event.preventDefault();
    const applied = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
    setAppliedFilters(applied);
    loadSessions(applied, 1);
  }

  function startOpening() {
    const caja = boxes.find((item) => item.activo);
    setValues({
      caja_id: caja ? String(caja.id) : '',
      importe_apertura: '',
      tipo_cambio: caja?.moneda === company.codigo_moneda ? '1' : '',
      importe_declarado_cierre: '',
      tipo_cambio_cierre: '1',
    });
    setModal({ tipo: 'abrir' });
  }

  function startClosing(session) {
    setValues({
      caja_id: String(session.caja_id),
      importe_apertura: '',
      tipo_cambio: '1',
      importe_declarado_cierre: '',
      tipo_cambio_cierre: session.caja?.moneda === company.codigo_moneda ? '1' : '',
    });
    setModal({ tipo: 'cerrar', session });
  }

  async function cargarMovimientosSesion(session, page = 1) {
    const currentRequestId = ++detalleRequestId.current;
    setDetalleSesion({ session, movements: [], pagination: null, loading: true, error: '' });
    const params = new URLSearchParams({ page: String(page), por_pagina: '25' });
    try {
      const result = await apiRequest(`/sesiones-caja/${session.id}/movimientos?${params.toString()}`, { token });
      if (currentRequestId !== detalleRequestId.current) return;
      setDetalleSesion({
        session,
        movements: collectionFrom(result, 'movimientos_tesoreria'),
        pagination: paginationFrom(result, 'movimientos_tesoreria'),
        loading: false,
        error: '',
      });
    } catch (requestError) {
      if (currentRequestId !== detalleRequestId.current) return;
      setDetalleSesion({ session, movements: [], pagination: null, loading: false, error: requestError.message });
    }
  }

  function cerrarDetalleSesion() {
    detalleRequestId.current += 1;
    setDetalleSesion(null);
    setErrorExportacionDetalle('');
    setExportandoDetalle(false);
  }

  async function exportarMovimientosSesion() {
    if (!detalleSesion || !permissions?.includes('reportes.exportar') || exportandoDetalle) return;

    const session = detalleSesion.session;
    setExportandoDetalle(true);
    setErrorExportacionDetalle('');
    try {
      const blob = await apiBlob(`/sesiones-caja/${session.id}/movimientos/exportar`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `movimientos_sesion_caja_${session.id}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setErrorExportacionDetalle(requestError.message);
    } finally {
      setExportandoDetalle(false);
    }
  }

  async function submitSession(event) {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      if (modal.tipo === 'abrir') {
        await apiRequest(`/cajas/${values.caja_id}/sesiones`, {
          token,
          method: 'POST',
          body: { importe_apertura: values.importe_apertura, tipo_cambio: values.tipo_cambio },
        });
      } else {
        await apiRequest(`/sesiones-caja/${modal.session.id}/cerrar`, {
          token,
          method: 'POST',
          body: { importe_declarado_cierre: values.importe_declarado_cierre, tipo_cambio: values.tipo_cambio_cierre },
        });
      }
      setModal(null);
      await Promise.all([loadOptions(), loadSessions(appliedFilters, pagination?.current_page ?? 1)]);
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  const selectedCaja = boxes.find((item) => String(item.id) === values.caja_id);

  return <section className="content-page treasury-page">
    <div className="page-heading"><div><span className="eyebrow">CAJA · ARQUEO E HISTORIAL</span><h1>Sesiones de caja</h1><p>Consulta aperturas y cierres. Cada caja puede tener una sesión abierta a la vez.</p></div><div className="treasury-heading-actions">{!loading && !error && sessions.length > 0 && <button className="secondary-button" onClick={() => window.print()}>Imprimir página actual</button>}{canOpen && <button className="primary-button" onClick={startOpening} disabled={optionsLoading || boxes.length === 0}>Abrir caja</button>}</div></div>
    {optionsError && <Notice type="error" text={optionsError} onRetry={loadOptions} />}
    {error && !modal && <Notice type="error" text={error} />}
    <form className="treasury-filters" onSubmit={applyFilters}>
      <Field label="Estado"><select value={filters.estado} onChange={(event) => setFilters({ ...filters, estado: event.target.value })}><option value="">Todas</option><option value="abierta">Abiertas</option><option value="cerrada">Cerradas</option></select></Field>
      <Field label="Caja"><select value={filters.caja_id} onChange={(event) => setFilters({ ...filters, caja_id: event.target.value })}><option value="">Todas las cajas</option>{boxes.map((box) => <option key={box.id} value={box.id}>{box.codigo} · {box.nombre}</option>)}</select></Field>
      <Field label="Desde"><input type="date" value={filters.desde} onChange={(event) => setFilters({ ...filters, desde: event.target.value })} /></Field>
      <Field label="Hasta"><input type="date" value={filters.hasta} min={filters.desde || undefined} onChange={(event) => setFilters({ ...filters, hasta: event.target.value })} /></Field>
      <Field label="Por página"><select value={filters.por_pagina} onChange={(event) => setFilters({ ...filters, por_pagina: event.target.value })}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></Field>
      <button className="secondary-button" disabled={loading}>Filtrar</button>
    </form>
    <div className="table-card treasury-print-document">
      <div className="print-only treasury-print-banner"><strong>ARQUEO E HISTORIAL DE CAJA · PÁGINA ACTUAL</strong><p>Se imprimen {sessions.length} de {pagination?.total ?? sessions.length} sesiones · Página {pagination?.current_page ?? 1} de {pagination?.last_page ?? 1}.</p><p>Filtros aplicados: {filtrosImpresion.length ? filtrosImpresion.join(' · ') : 'ninguno'}.</p><small>Este impreso contiene únicamente la página visible.</small></div>
      <div className="table-toolbar"><div><strong>{pagination?.total ?? sessions.length} sesiones</strong><small>{loading ? 'Actualizando…' : 'Registro financiero de aperturas y cierres'}</small></div><button className="icon-button refresh-button print-screen-only" aria-label="Actualizar sesiones" onClick={() => loadSessions(appliedFilters, pagination?.current_page ?? 1)} disabled={loading}>↻</button></div>
      {error ? <EmptyState title="No se pudieron cargar las sesiones" text={error} onRetry={() => loadSessions(appliedFilters, pagination?.current_page ?? 1)} />
        : loading ? <Loading text="Cargando sesiones de caja…" />
          : sessions.length === 0 ? <EmptyState title="No hay sesiones" text="Abre una sesión desde una caja activa para comenzar a registrar efectivo." />
            : <><div className="table-scroll"><table><caption className="sr-only">Sesiones de caja de la empresa activa</caption><thead><tr><th>Caja</th><th>Estado</th><th>Abierta</th><th>Usuario</th><th>Fondo</th><th>Esperado al cierre</th><th>Arqueado</th><th>Diferencia</th><th className="print-screen-only">Acción</th></tr></thead><tbody>
              {sessions.map((session) => <tr key={session.id}>
                <td>{session.caja?.codigo} · {session.caja?.nombre}<small className="treasury-subline">{session.caja?.moneda}</small></td>
                <td><span className={`badge ${session.estado === 'abierta' ? 'badge-positive' : 'badge-neutral'}`}>{session.estado}</span></td>
                <td>{fecha(session.abierta_at, company.zona_horaria)}<small className="treasury-subline">{session.cerrada_at ? `Cerrada ${fecha(session.cerrada_at, company.zona_horaria)}` : 'En curso'}</small></td>
                <td>{session.usuario_apertura?.name ?? session.usuario_apertura?.email ?? '—'}</td>
                <td>{monto(session.importe_apertura)}</td>
                <td>{importeEsperadoSesion(session) ?? '—'}</td>
                <td>{session.importe_declarado_cierre === null ? '—' : monto(session.importe_declarado_cierre)}</td>
                <td>{session.diferencia_cierre === null ? '—' : monto(session.diferencia_cierre)}</td>
                <td className="print-screen-only"><div className="row-actions"><button className="action-link" aria-label={`Ver movimientos de ${session.caja?.nombre ?? 'caja'} número ${session.id}`} onClick={() => cargarMovimientosSesion(session)}>Movimientos</button>{session.estado === 'abierta' && canClose ? <button className="action-link" aria-label={`Cerrar sesión de ${session.caja?.nombre ?? 'caja'} número ${session.id}`} onClick={() => startClosing(session)}>Cerrar sesión</button> : null}</div></td>
              </tr>)}
            </tbody></table></div><div className="print-screen-only"><Pagination pagination={pagination} loading={loading} onPage={(page) => loadSessions(appliedFilters, page)} noun="sesiones" /></div></>}
    </div>

    {detalleSesion && <div className="modal-backdrop print-document-backdrop"><section className="modal-card invoice-detail-modal treasury-session-detail-modal treasury-print-document print-document" role="dialog" aria-modal="true" aria-labelledby="session-movements-title">
      <div className="print-only treasury-print-banner"><strong>DETALLE DE MOVIMIENTOS DE CAJA · PÁGINA ACTUAL</strong><p>{detalleSesion.session.caja?.nombre} · Sesión #{detalleSesion.session.id} · {detalleSesion.session.caja?.moneda}</p><p>Se imprimen {detalleSesion.movements.length} de {detalleSesion.pagination?.total ?? detalleSesion.movements.length} movimientos · Página {detalleSesion.pagination?.current_page ?? 1} de {detalleSesion.pagination?.last_page ?? 1}.</p><small>Este impreso contiene únicamente la página visible. El CSV contiene todos los movimientos de la sesión.</small></div>
      <header className="modal-head print-screen-only"><div><span className="eyebrow">CAJA · DETALLE DE ARQUEO</span><h2 id="session-movements-title">Movimientos de la sesión #{detalleSesion.session.id}</h2><p>{detalleSesion.session.caja?.nombre} · {detalleSesion.session.caja?.moneda} · {detalleSesion.session.estado}</p></div><button className="icon-button" onClick={cerrarDetalleSesion} aria-label="Cerrar detalle de movimientos">×</button></header>
      <div className="detail-grid treasury-detail-grid">
        <div><span>Fondo de apertura</span><strong>{monto(detalleSesion.session.importe_apertura)} {detalleSesion.session.caja?.moneda}</strong></div>
        <div><span>Esperado al cierre</span><strong>{importeEsperadoSesion(detalleSesion.session) === null ? 'En curso' : `${importeEsperadoSesion(detalleSesion.session)} ${detalleSesion.session.caja?.moneda}`}</strong></div>
        <div><span>Declarado</span><strong>{detalleSesion.session.importe_declarado_cierre === null ? '—' : `${monto(detalleSesion.session.importe_declarado_cierre)} ${detalleSesion.session.caja?.moneda}`}</strong></div>
        <div><span>Diferencia</span><strong>{detalleSesion.session.diferencia_cierre === null ? '—' : `${monto(detalleSesion.session.diferencia_cierre)} ${detalleSesion.session.caja?.moneda}`}</strong></div>
      </div>
      <div className="treasury-heading-actions print-screen-only"><strong>{detalleSesion.pagination?.total ?? detalleSesion.movements.length} movimientos de caja</strong>{!detalleSesion.loading && !detalleSesion.error && detalleSesion.movements.length > 0 && <button className="secondary-button" onClick={() => window.print()}>Imprimir página actual</button>}{permissions?.includes('reportes.exportar') && <button className="secondary-button" onClick={exportarMovimientosSesion} disabled={exportandoDetalle}>{exportandoDetalle ? 'Exportando…' : 'Exportar CSV completo'}</button>}</div>
      {errorExportacionDetalle && <Notice type="error" text={`No se pudo exportar la sesión. ${errorExportacionDetalle}`} />}
      {detalleSesion.error ? <EmptyState title="No se pudieron cargar los movimientos" text={detalleSesion.error} onRetry={() => cargarMovimientosSesion(detalleSesion.session, detalleSesion.pagination?.current_page ?? 1)} />
        : detalleSesion.loading ? <Loading text="Cargando movimientos de la sesión…" />
          : detalleSesion.movements.length === 0 ? <EmptyState title="Sesión sin movimientos" text="El fondo de apertura no tiene movimientos asociados." />
            : <><div className="table-scroll" aria-busy={detalleSesion.loading}><table><caption className="sr-only">Movimientos de la sesión de caja #{detalleSesion.session.id}</caption><thead><tr><th>Fecha</th><th>Tipo</th><th>Sentido</th><th>Importe</th><th>Tipo de cambio</th><th>Equivalente base</th><th>Descripción</th></tr></thead><tbody>
              {detalleSesion.movements.map((movement) => <tr key={movement.id}>
                <td>{fecha(movement.fecha, company.zona_horaria)}</td>
                <td>{String(movement.tipo ?? '').replaceAll('_', ' ')}</td>
                <td>{movement.sentido}</td>
                <td>{movement.moneda} {monto(movement.importe)}</td>
                <td>{monto(movement.tipo_cambio)}</td>
                <td>{monto(movement.importe_moneda_base)}</td>
                <td>{movement.descripcion ?? '—'}</td>
              </tr>)}
            </tbody></table></div><div className="print-screen-only"><Pagination pagination={detalleSesion.pagination} loading={detalleSesion.loading} onPage={(page) => cargarMovimientosSesion(detalleSesion.session, page)} noun="movimientos" /></div></>}
      <div className="form-actions print-screen-only"><button type="button" className="secondary-button" onClick={cerrarDetalleSesion}>Cerrar detalle</button></div>
    </section></div>}

    {modal && <div className="modal-backdrop"><section className="modal-card treasury-modal" role="dialog" aria-modal="true" aria-labelledby="session-modal-title"><header className="modal-head"><div><span className="eyebrow">CAJA · OPERACIÓN CONTROLADA</span><h2 id="session-modal-title">{modal.tipo === 'abrir' ? 'Abrir sesión de caja' : 'Cerrar y arquear sesión'}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={() => setModal(null)} aria-label="Cerrar">×</button></header>
      {error && <Notice type="error" text={error} />}
      <form className="treasury-form" onSubmit={submitSession}>
        {modal.tipo === 'abrir'
          ? <><Field label="Caja activa" required><select value={values.caja_id} required onChange={(event) => { const caja = boxes.find((item) => String(item.id) === event.target.value); setValues({ ...values, caja_id: event.target.value, tipo_cambio: caja?.moneda === company.codigo_moneda ? '1' : '' }); }}><option value="">Selecciona una caja</option>{boxes.filter((box) => box.activo).map((box) => <option key={box.id} value={box.id}>{box.codigo} · {box.nombre} ({box.moneda})</option>)}</select></Field><Field label="Importe de apertura" required><input inputMode="decimal" value={values.importe_apertura} onChange={(event) => setValues({ ...values, importe_apertura: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field><Field label={`Tipo de cambio ${selectedCaja ? `(${selectedCaja.moneda} a ${company.codigo_moneda})` : ''}`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field></>
          : <><div className="inline-info">{modal.session.caja?.nombre} · {modal.session.caja?.moneda} · Fondo de apertura {monto(modal.session.importe_apertura)}. Importe esperado según la última consulta: {importeEsperadoSesion(modal.session) ?? 'No disponible'} {modal.session.caja?.moneda}. Esta estimación puede cambiar; al confirmar, el servidor vuelve a calcularla con los movimientos vigentes.</div><Field label="Efectivo declarado en arqueo" required><input inputMode="decimal" value={values.importe_declarado_cierre} onChange={(event) => setValues({ ...values, importe_declarado_cierre: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field><Field label={`Tipo de cambio de cierre (${modal.session.caja?.moneda} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio_cierre} onChange={(event) => setValues({ ...values, tipo_cambio_cierre: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field></>}
        <div className="form-actions"><button type="button" className="secondary-button" onClick={() => setModal(null)} disabled={busy}>Cancelar</button><button className="primary-button" disabled={busy || optionsLoading}>{busy ? 'Guardando…' : modal.tipo === 'abrir' ? 'Registrar apertura' : 'Confirmar cierre'}</button></div>
      </form>
    </section></div>}
  </section>;
}

export function OperacionesFinancierasPage({ token, company, permissions, tipo, initialTarget = null, onInitialTargetConsumed }) {
  const esCobro = tipo === 'cobro';
  const endpoint = esCobro ? '/cobros' : '/pagos';
  const titulo = esCobro ? 'Cobros' : 'Pagos';
  const partyLabel = esCobro ? 'Cliente' : 'Proveedor';
  const [records, setRecords] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [filters, setFilters] = useState({ moneda: '', origen_tipo: '', desde: '', hasta: '', por_pagina: '25' });
  const [appliedFilters, setAppliedFilters] = useState({});
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [modal, setModal] = useState(null);
  const requestId = useRef(0);

  const load = useCallback(async (query = {}, page = 1) => {
    const currentRequestId = ++requestId.current;
    const filtrosAutorizados = query.origen_tipo && !origenPermitido(query.origen_tipo, permissions)
      ? { ...query, origen_tipo: '' }
      : query;
    const params = new URLSearchParams({ por_pagina: String(query.por_pagina ?? '25'), page: String(page) });
    for (const field of ['moneda', 'origen_tipo', 'desde', 'hasta']) {
      if (filtrosAutorizados[field]) params.set(field, String(filtrosAutorizados[field]));
    }
    setLoading(true);
    setError('');
    setRecords([]);
    setPagination(null);
    try {
      const result = await apiRequest(`${endpoint}?${params.toString()}`, { token });
      if (currentRequestId !== requestId.current) return;
      setRecords(collectionFrom(result, esCobro ? 'cobros' : 'pagos'));
      setPagination(paginationFrom(result, esCobro ? 'cobros' : 'pagos'));
    } catch (requestError) {
      if (currentRequestId !== requestId.current) return;
      setError(requestError.message);
      setRecords([]);
      setPagination(null);
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [endpoint, esCobro, permissions, token]);

  useEffect(() => {
    // Carga asíncrona; actualiza el estado al resolverse la solicitud.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  function applyFilters(event) {
    event.preventDefault();
    const applied = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
    if (applied.origen_tipo && !origenPermitido(applied.origen_tipo, permissions)) {
      delete applied.origen_tipo;
      setFilters((current) => ({ ...current, origen_tipo: '' }));
    }
    setAppliedFilters(applied);
    load(applied, 1);
  }

  const canRegister = permissions?.includes(esCobro ? 'cuentas_por_cobrar.registrar_cobros' : 'cuentas_por_pagar.registrar_pagos');
  const rows = useMemo(() => records, [records]);
  const targetForCreate = initialTarget?.tipo === tipo && canRegister ? initialTarget : null;

  return <section className="content-page treasury-page">
    <div className="page-heading"><div><span className="eyebrow">TESORERÍA · {esCobro ? 'INGRESOS' : 'EGRESOS'}</span><h1>{titulo}</h1><p>{esCobro ? 'Registra ingresos de clientes, aplicaciones a cuotas y anticipos.' : 'Registra pagos a proveedores, aplicaciones a cuotas y saldos a favor.'}</p></div>{canRegister && <button className="primary-button" onClick={() => setModal({ tipo: 'crear' })}>Registrar {esCobro ? 'cobro' : 'pago'}</button>}</div>
    <div className="inline-info">Los importes son históricos y los saldos se calculan con aplicaciones vigentes. Los movimientos revertidos permanecen en el historial.</div>
    <form className="treasury-filters" onSubmit={applyFilters}>
      <Field label="Moneda"><select value={filters.moneda} onChange={(event) => setFilters({ ...filters, moneda: event.target.value })}><option value="">Todas</option><option value="PEN">PEN</option><option value="USD">USD</option></select></Field>
      <Field label="Origen"><select value={origenPermitido(filters.origen_tipo, permissions) ? filters.origen_tipo : ''} onChange={(event) => setFilters({ ...filters, origen_tipo: event.target.value })}><option value="">Todos</option>{permissions?.includes('caja.ver') && <option value="caja">Caja</option>}{permissions?.includes('bancos.ver') && <option value="banco">Banco</option>}</select></Field>
      <Field label="Desde"><input type="date" value={filters.desde} onChange={(event) => setFilters({ ...filters, desde: event.target.value })} /></Field>
      <Field label="Hasta"><input type="date" value={filters.hasta} min={filters.desde || undefined} onChange={(event) => setFilters({ ...filters, hasta: event.target.value })} /></Field>
      <Field label="Por página"><select value={filters.por_pagina} onChange={(event) => setFilters({ ...filters, por_pagina: event.target.value })}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></Field>
      <button className="secondary-button" disabled={loading}>Filtrar</button>
    </form>
    <div className="table-card">
      <div className="table-toolbar"><div><strong>{pagination?.total ?? rows.length} {titulo.toLocaleLowerCase()}</strong><small>{loading ? 'Actualizando…' : 'Consulta paginada de la empresa activa'}</small></div><button className="icon-button refresh-button" aria-label={`Actualizar ${titulo.toLowerCase()}`} onClick={() => load(appliedFilters, pagination?.current_page ?? 1)} disabled={loading}>↻</button></div>
      {error ? <EmptyState title={`No se pudieron cargar ${titulo.toLowerCase()}`} text={error} onRetry={() => load(appliedFilters, pagination?.current_page ?? 1)} />
        : loading ? <Loading text={`Cargando ${titulo.toLowerCase()}…`} />
          : rows.length === 0 ? <EmptyState title={`No hay ${titulo.toLowerCase()} registrados`} text={canRegister ? `Registra un ${esCobro ? 'cobro de cliente' : 'pago a proveedor'} para que aparezca en este historial.` : 'Cuando existan operaciones financieras, aparecerán en este historial.'} />
            : <><div className="table-scroll"><table><caption className="sr-only">{esCobro ? 'Cobros de clientes' : 'Pagos a proveedores'}</caption><thead><tr><th>Fecha</th><th>{partyLabel}</th><th>Origen</th><th>Moneda</th><th>Importe</th><th>Saldo no aplicado</th><th>Medio de pago</th><th>Estado</th><th>Detalle</th></tr></thead><tbody>
              {rows.map((record) => <tr key={record.id}>
                <td>{record.fecha}</td>
                <td>{(esCobro ? record.cliente : record.proveedor)?.razon_social ?? '—'}</td>
                <td>{origenOperacionVisible(record)}</td>
                <td>{record.moneda}</td>
                <td>{monto(record.importe_total)}</td>
                <td>{monto(record.saldo_no_aplicado)}</td>
                <td>{record.medio_pago?.nombre ?? '—'}</td>
                <td>{record.reversion ? <span className="badge badge-neutral">Revertido</span> : <span className="badge badge-positive">Vigente</span>}</td>
                <td><button className="action-link" aria-label={`Ver detalle de ${esCobro ? 'cobro' : 'pago'} #${record.id} de ${(esCobro ? record.cliente : record.proveedor)?.razon_social ?? 'tercero'}`} onClick={() => setModal({ tipo: 'detalle', record })}>Ver detalle</button></td>
              </tr>)}
            </tbody></table></div><Pagination pagination={pagination} loading={loading} onPage={(page) => load(appliedFilters, page)} noun={titulo.toLowerCase()} /></>}
    </div>
    {esCobro && permissions?.includes('cuentas_por_cobrar.ver') && permissions?.includes('cuentas_por_cobrar.registrar_ajustes') && <SaldosFavorNotasCredito token={token} />}
    {(modal?.tipo === 'crear' || targetForCreate) && <OperacionFormulario token={token} company={company} permissions={permissions} tipo={tipo} initialTarget={targetForCreate ?? modal?.initialTarget ?? null} onClose={() => { setModal(null); if (targetForCreate) onInitialTargetConsumed?.(targetForCreate); }} onSaved={() => { setModal(null); if (targetForCreate) onInitialTargetConsumed?.(targetForCreate); load(appliedFilters, pagination?.current_page ?? 1); }} />}
    {modal?.tipo === 'detalle' && <OperacionDetalle token={token} company={company} tipo={tipo} record={modal.record} permissions={permissions} onClose={() => setModal(null)} onUpdated={() => load(appliedFilters, pagination?.current_page ?? 1)} />}
  </section>;
}

function SaldosFavorNotasCredito({ token }) {
  const [notes, setNotes] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [expandedId, setExpandedId] = useState(null);

  const load = useCallback(async (page = 1) => {
    setLoading(true);
    setError('');
    try {
      const result = await apiRequest(`/notas-credito-venta?por_pagina=100&page=${page}`, { token });
      setNotes(collectionFrom(result, 'notas_credito'));
      setPagination(paginationFrom(result, 'notas_credito'));
    } catch (requestError) {
      setError(requestError.message);
      setNotes([]);
      setPagination(null);
    } finally { setLoading(false); }
  }, [token]);

  useEffect(() => {
    // Carga asíncrona de saldos de clientes.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  const notesWithBalance = notes.filter((note) => !note.reversion && (dineroEnCentimos(note.saldo_favor_disponible) ?? 0n) > 0n);

  return <section className="table-card credit-balance-card">
    <div className="table-toolbar"><div><strong>Saldos a favor de clientes</strong><small>Créditos comerciales vigentes disponibles para aplicar a otra cuenta del mismo cliente y moneda.</small></div><button className="icon-button refresh-button" aria-label="Actualizar saldos a favor" onClick={() => load(pagination?.current_page ?? 1)} disabled={loading}>↻</button></div>
    {error ? <EmptyState title="No se pudieron cargar las notas de crédito" text={error} onRetry={() => load(pagination?.current_page ?? 1)} />
      : loading ? <Loading text="Cargando saldos a favor…" />
        : notesWithBalance.length === 0 ? <EmptyState title="No hay saldos a favor disponibles" text="Las notas con saldo aplicado íntegramente o revertidas no aparecen aquí." />
          : <div className="credit-balance-list">{notesWithBalance.map((note) => <article className="credit-balance-item" key={note.id}>
            <header><div><strong>{note.numero}</strong><small>{note.cliente?.razon_social ?? `Cliente ${note.tercero_id}`} · {note.fecha} · {note.naturaleza === 'comercial_no_fiscal' ? 'Comercial no fiscal' : note.naturaleza}</small></div><strong>{note.moneda} {monto(note.saldo_favor_disponible)}</strong></header>
            <div className="credit-balance-actions"><span>Importe {note.moneda} {monto(note.importe_total)} · Aplicado {monto(note.importe_aplicado)}</span><button type="button" className="secondary-button" aria-label={expandedId === note.id ? `Cerrar aplicación del saldo de nota de crédito ${note.numero}` : `Aplicar saldo de nota de crédito ${note.numero}`} onClick={() => setExpandedId(expandedId === note.id ? null : note.id)}>{expandedId === note.id ? 'Cerrar' : 'Aplicar a cuenta'}</button></div>
            {expandedId === note.id && <AplicarSaldoNotaCredito token={token} nota={note} onApplied={() => { setExpandedId(null); load(pagination?.current_page ?? 1); }} />}
          </article>)}</div>}
    {!error && <Pagination pagination={pagination} loading={loading} onPage={load} noun="notas de crédito" />}
  </section>;
}

export function AplicarSaldoNotaCredito({ token, nota, onApplied }) {
  const [accounts, setAccounts] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [applications, setApplications] = useState([]);
  const [candidate, setCandidate] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [key, setKey] = useState(() => claveOperacion('nota-saldo'));
  const [page, setPage] = useState(1);

  const loadAccounts = useCallback(async (currentPage = 1) => {
    setLoading(true);
    setLoadError('');
    try {
      const params = new URLSearchParams({ tercero_id: String(nota.tercero_id), moneda: nota.moneda, por_pagina: '100', page: String(currentPage) });
      const result = await apiRequest(`/cuentas-por-cobrar?${params.toString()}`, { token });
      setAccounts(collectionFrom(result, 'cuentas_por_cobrar'));
      setPagination(paginationFrom(result, 'cuentas_por_cobrar'));
      setPage(currentPage);
    } catch (requestError) {
      setLoadError(requestError.message);
      setAccounts([]);
      setPagination(null);
    } finally { setLoading(false); }
  }, [nota.moneda, nota.tercero_id, token]);

  useEffect(() => {
    // Carga asíncrona de vencimientos del cliente.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadAccounts();
  }, [loadAccounts]);

  const dueItems = accounts.flatMap((account) => (account.cuotas ?? [])
    .filter((quota) => (dineroEnCentimos(quota.saldo_pendiente) ?? 0n) > 0n)
    .map((quota) => ({ account, quota, id: String(quota.id) })));

  function addApplication() {
    const item = dueItems.find((current) => current.id === candidate);
    if (!item || applications.some((line) => line.cuota_id === Number(item.quota.id))) return;
    const available = dineroEnCentimos(nota.saldo_favor_disponible) ?? 0n;
    const alreadySelected = applications.reduce((sum, line) => sum + (dineroEnCentimos(line.importe) ?? 0n), 0n);
    const balance = dineroEnCentimos(item.quota.saldo_pendiente) ?? 0n;
    const initial = balance < available - alreadySelected ? balance : available - alreadySelected;
    setApplications((current) => [...current, {
      cuenta_id: Number(item.account.id), cuota_id: Number(item.quota.id), numero: item.quota.numero,
      document: documentoCuenta(item.account), fecha_vencimiento: item.quota.fecha_vencimiento,
      saldo: String(item.quota.saldo_pendiente), importe: initial > 0n ? formatearDinero(initial) : '0.00',
    }]);
    setCandidate('');
    setKey(claveOperacion('nota-saldo'));
  }

  function updateApplication(index, value) {
    setApplications((current) => current.map((line, lineIndex) => lineIndex === index ? { ...line, importe: value } : line));
    setKey(claveOperacion('nota-saldo'));
  }

  async function submit(event) {
    event.preventDefault();
    setError('');
    const available = dineroEnCentimos(nota.saldo_favor_disponible) ?? 0n;
    const total = applications.reduce((sum, line) => sum + (dineroEnCentimos(line.importe) ?? 0n), 0n);
    if (!applications.length || applications.some((line) => {
      const value = dineroEnCentimos(line.importe);
      return value === null || value <= 0n || value > (dineroEnCentimos(line.saldo) ?? 0n);
    })) { setError('Indica un importe positivo que no supere el saldo de cada cuota.'); return; }
    if (total > available) { setError('Las aplicaciones superan el saldo a favor disponible.'); return; }
    setBusy(true);
    try {
      await apiRequest(`/notas-credito-venta/${nota.id}/aplicaciones`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: key, aplicaciones: applications.map(({ cuenta_id, cuota_id, importe }) => ({ cuenta_id, cuota_id, importe })) },
      });
      onApplied();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <form className="credit-application-form" onSubmit={submit}>
    <header><strong>Aplicar saldo a cuotas pendientes</strong><small>Disponible: {nota.moneda} {monto(nota.saldo_favor_disponible)}</small></header>
    {loadError ? <Notice type="error" text={loadError} onRetry={() => loadAccounts(page)} /> : loading ? <Loading text="Cargando cuentas por cobrar del cliente…" /> : <>
      <div className="application-add-row"><select aria-label="Cuota pendiente para aplicar saldo de nota de crédito" value={candidate} onChange={(event) => setCandidate(event.target.value)}><option value="">Selecciona una cuota pendiente</option>{dueItems.filter((item) => !applications.some((line) => line.cuota_id === Number(item.quota.id))).map((item) => <option key={item.id} value={item.id}>{item.document} · Cuota {item.quota.numero} · {item.quota.fecha_vencimiento} · Saldo {nota.moneda} {monto(item.quota.saldo_pendiente)}</option>)}</select><button type="button" className="secondary-button" onClick={addApplication} disabled={!candidate}>Agregar</button></div>
      <Pagination pagination={pagination} loading={loading} onPage={(nextPage) => loadAccounts(nextPage)} noun="cuentas" />
      {applications.map((line, index) => <div className="application-line credit-application-line" key={line.cuota_id}><span>{line.document} · Cuota {line.numero}<small>Vence {line.fecha_vencimiento} · Saldo {nota.moneda} {monto(line.saldo)}</small></span><input aria-label={`Importe nota de crédito cuota ${line.numero}`} inputMode="decimal" value={line.importe} onChange={(event) => updateApplication(index, event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /><button type="button" className="action-link danger-link" aria-label={`Quitar aplicación a ${line.document}, cuota ${line.numero} de nota de crédito ${nota.numero}`} onClick={() => { setApplications((current) => current.filter((_, lineIndex) => lineIndex !== index)); setKey(claveOperacion('nota-saldo')); }}>Quitar</button></div>)}
    </>}
    {error && <Notice type="error" text={error} />}
    {applications.length > 0 && <div className="form-actions"><button type="submit" className="primary-button" disabled={busy || loading}>{busy ? 'Aplicando…' : 'Confirmar aplicaciones'}</button></div>}
  </form>;
}

function OperacionFormulario({ token, company, permissions, tipo, initialTarget = null, onClose, onSaved }) {
  const esCobro = tipo === 'cobro';
  const endpoint = esCobro ? '/cobros' : '/pagos';
  const [options, setOptions] = useState({ cajas: [], sesiones: [], bancos: [], medios: [] });
  const [initialPartyLabel, setInitialPartyLabel] = useState('');
  const [optionsLoading, setOptionsLoading] = useState(true);
  const [optionsError, setOptionsError] = useState('');
  const [accounts, setAccounts] = useState([]);
  const [accountsPagination, setAccountsPagination] = useState(null);
  const accountsRequest = useRef(0);
  const [accountsLoading, setAccountsLoading] = useState(Boolean(initialTarget));
  const [accountsError, setAccountsError] = useState('');
  const [initialTargetError, setInitialTargetError] = useState('');
  const [initialTargetRetry, setInitialTargetRetry] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [erroresCampos, setErroresCampos] = useState({});
  const [candidate, setCandidate] = useState('');
  const [applications, setApplications] = useState([]);
  const [values, setValues] = useState(() => ({
    origen_tipo: permissions?.includes('caja.ver') ? 'caja' : 'banco',
    caja_id: '', sesion_caja_id: '', cuenta_bancaria_id: '', medio_pago_id: '', tercero_id: initialTarget ? String(initialTarget.terceroId) : '',
    fecha: fechaHoy(company.zona_horaria), moneda: initialTarget?.moneda ?? company.codigo_moneda ?? 'PEN', tipo_cambio: '1', importe_total: initialTarget?.saldoPendiente ?? '',
    descripcion: '', clave_idempotencia: claveOperacion(tipo),
  }));
  const canUseCash = permissions?.includes('caja.ver') && permissions?.includes(esCobro ? 'caja.registrar_ingresos' : 'caja.registrar_egresos');
  const canUseBank = permissions?.includes('bancos.ver') && permissions?.includes('bancos.registrar_movimientos');

  function buscarErrorCampo(...campos) {
    for (const campo of campos) {
      const mensajes = erroresCampos[campo];
      const mensaje = Array.isArray(mensajes) ? mensajes.find(Boolean) : mensajes;
      if (mensaje) return { campo, mensaje };
    }
    return null;
  }

  function atributosErrorCampo(...campos) {
    const encontrado = buscarErrorCampo(...campos);
    return encontrado ? { 'aria-invalid': true, 'aria-describedby': idErrorCampo(encontrado.campo) } : {};
  }

  function renderErrorCampo(...campos) {
    const encontrado = buscarErrorCampo(...campos);
    return encontrado ? <span className="field-validation-error" id={idErrorCampo(encontrado.campo)}>{encontrado.mensaje}</span> : null;
  }

  function limpiarErroresCampos(...prefijos) {
    const activos = prefijos.filter(Boolean);
    if (!activos.length) return;
    const restantes = Object.fromEntries(Object.entries(erroresCampos).filter(([campo]) =>
      !activos.some((prefijo) => campo === prefijo || campo.startsWith(`${prefijo}.`))));
    setErroresCampos(restantes);
    setError(Object.values(restantes).flat().filter(Boolean).join(' '));
  }

  const loadOptions = useCallback(async () => {
    setOptionsLoading(true);
    setOptionsError('');
    const requests = {
      medios: '/medios-pago?por_pagina=100',
    };
    if (permissions?.includes('caja.ver')) {
      requests.cajas = '/cajas?activo=1&por_pagina=100';
      requests.sesiones = '/sesiones-caja?estado=abierta&por_pagina=100';
    }
    if (permissions?.includes('bancos.ver')) requests.bancos = '/cuentas-bancarias?activo=1&por_pagina=100';
    const result = {};
    const errors = [];
    await Promise.all(Object.entries(requests).map(async ([key, path]) => {
      try { result[key] = await apiRequest(path, { token }); }
      catch (requestError) { errors.push(`${key}: ${requestError.message}`); }
    }));
    setOptions({
      cajas: collectionFrom(result.cajas, 'cajas'),
      sesiones: collectionFrom(result.sesiones, 'sesiones_caja'),
      bancos: collectionFrom(result.bancos, 'cuentas_bancarias'),
      medios: collectionFrom(result.medios, 'medios_pago'),
    });
    setOptionsError(errors.join(' '));
    setOptionsLoading(false);
  }, [permissions, token]);

  useEffect(() => {
    // Carga asíncrona de catálogos; actualiza el estado al responder la API.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadOptions();
  }, [loadOptions]);

  const loadAccounts = useCallback(async (terceroId, page = 1) => {
    if (!terceroId) return;
    const request = ++accountsRequest.current;
    const key = esCobro ? 'cuentas_por_cobrar' : 'cuentas_por_pagar';
    const params = new URLSearchParams({ [esCobro ? 'tercero_id' : 'proveedor_id']: terceroId, por_pagina: '100', page: String(page) });
    setAccountsLoading(true);
    setAccountsError('');
    try {
      const result = await apiRequest(`${esCobro ? '/cuentas-por-cobrar' : '/cuentas-por-pagar'}?${params.toString()}`, { token });
      if (request !== accountsRequest.current) return;
      setAccounts(collectionFrom(result, key));
      setAccountsPagination(paginationFrom(result, key));
    } catch (requestError) {
      if (request !== accountsRequest.current) return;
      setAccounts([]);
      setAccountsPagination(null);
      setAccountsError(requestError.message);
    } finally { if (request === accountsRequest.current) setAccountsLoading(false); }
  }, [esCobro, token]);

  useEffect(() => {
    if (!initialTarget) return undefined;
    let active = true;
    const request = ++accountsRequest.current;
    const key = esCobro ? 'cuenta_por_cobrar' : 'cuenta_por_pagar';
    apiRequest(`/${esCobro ? 'cuentas-por-cobrar' : 'cuentas-por-pagar'}/${initialTarget.cuentaId}`, { token })
      .then((result) => {
        if (!active || request !== accountsRequest.current) return;
        const account = result?.[key];
        const partyId = esCobro ? account?.cliente_id : account?.proveedor_id;
        const quota = account?.cuotas?.find((item) => Number(item.id) === Number(initialTarget.cuotaId));
        const balance = quota?.saldo_pendiente;
        if (!account || String(account.id) !== String(initialTarget.cuentaId)
          || String(partyId) !== String(initialTarget.terceroId)
          || String(account.moneda) !== String(initialTarget.moneda)
          || !quota || (dineroEnCentimos(balance) ?? 0n) <= 0n) {
          setAccounts([]);
          setApplications([]);
          setValues((current) => ({ ...current, importe_total: '' }));
          setInitialTargetError('La cuota ya no tiene saldo pendiente o no corresponde a este tercero. Consulta el cronograma actualizado.');
          return;
        }

        const saldo = String(balance);
        const sameCurrency = account.moneda === initialTarget.moneda;
        const party = esCobro ? account.cliente : account.proveedor;
        if (party) setInitialPartyLabel(`${party.razon_social}${party.numero_documento ? ` · ${party.numero_documento}` : ''}`);
        setAccounts([account]);
        setAccountsPagination(null);
        setApplications([{
          cuenta_id: Number(account.id),
          cuota_id: Number(quota.id),
          moneda_cuenta: account.moneda,
          documento: documentoCuenta(account),
          numero_cuota: quota.numero,
          fecha_vencimiento: quota.fecha_vencimiento,
          saldo_disponible: saldo,
          importe_operacion: sameCurrency ? saldo : '',
          importe_cuenta: saldo,
        }]);
        setValues((current) => ({ ...current, tercero_id: String(initialTarget.terceroId), moneda: initialTarget.moneda, importe_total: sameCurrency ? saldo : '' }));
      })
      .catch((requestError) => {
        if (!active || request !== accountsRequest.current) return;
        setAccounts([]);
        setApplications([]);
        setInitialTargetError(`No se pudo volver a validar la cuota. ${requestError.message}`);
      })
      .finally(() => {
        if (active && request === accountsRequest.current) setAccountsLoading(false);
      });
    return () => {
      active = false;
      if (accountsRequest.current === request) accountsRequest.current += 1;
    };
  }, [esCobro, initialTarget, initialTargetRetry, token]);

  function retryInitialTarget() {
    setAccountsLoading(true);
    setInitialTargetError('');
    setInitialTargetRetry((current) => current + 1);
  }

  const source = values.origen_tipo === 'caja'
    ? options.cajas.find((item) => String(item.id) === values.caja_id)
    : options.bancos.find((item) => String(item.id) === values.cuenta_bancaria_id);
  const cuotasDisponibles = accounts.flatMap((account) => (account.cuotas ?? []).filter((quota) => (dineroEnCentimos(quota.saldo_pendiente) ?? 0n) > 0n).map((quota) => ({
    account,
    quota,
    key: `${account.id}:${quota.id}`,
    currency: account.moneda,
    document: documentoCuenta(account),
  })));

  function update(field, value) {
    limpiarErroresCampos(field, field === 'tercero_id' ? (esCobro ? 'cliente_id' : 'proveedor_id') : null);
    setValues((current) => ({ ...current, [field]: value }));
  }

  function actualizarMonedaOperacion(moneda) {
    setValues((current) => ({
      ...current,
      moneda,
      tipo_cambio: moneda === company.codigo_moneda ? '1' : '',
      ...(initialTarget && moneda !== initialTarget.moneda ? { importe_total: '' } : {}),
    }));
    setApplications((current) => current.map((application) => ({
      ...application,
      importe_operacion: moneda === application.moneda_cuenta ? application.importe_cuenta : '',
    })));
  }

  function updateOriginType(value) {
    limpiarErroresCampos('origen_tipo', 'caja_id', 'sesion_caja_id', 'cuenta_bancaria_id');
    setValues((current) => ({
      ...current,
      origen_tipo: value,
      caja_id: '',
      sesion_caja_id: '',
      cuenta_bancaria_id: '',
      moneda: company.codigo_moneda || 'PEN',
      tipo_cambio: '1',
      ...(initialTarget && initialTarget.moneda !== (company.codigo_moneda || 'PEN') ? { importe_total: '' } : {}),
    }));
    setApplications((current) => current.map((application) => ({
      ...application,
      importe_operacion: (company.codigo_moneda || 'PEN') === application.moneda_cuenta ? application.importe_cuenta : '',
    })));
  }

  function addApplication() {
    const item = cuotasDisponibles.find((quota) => quota.key === candidate);
    if (!item || applications.some((application) => application.cuota_id === item.quota.id)) return;
    const saldo = String(item.quota.saldo_pendiente);
    const sameCurrency = item.currency === values.moneda;
    setApplications([...applications, {
      cuenta_id: Number(item.account.id),
      cuota_id: Number(item.quota.id),
      moneda_cuenta: item.currency,
      documento: item.document,
      numero_cuota: item.quota.numero,
      fecha_vencimiento: item.quota.fecha_vencimiento,
      saldo_disponible: saldo,
      importe_operacion: sameCurrency ? saldo : '',
      importe_cuenta: saldo,
    }]);
    limpiarErroresCampos('aplicaciones');
    setCandidate('');
  }

  function updateApplication(index, field, value) {
    limpiarErroresCampos(`aplicaciones.${index}.${field}`);
    setApplications((current) => current.map((application, currentIndex) => {
      if (currentIndex !== index) return application;
      const updated = { ...application, [field]: value };
      if (application.moneda_cuenta === values.moneda && field === 'importe_operacion') updated.importe_cuenta = value;
      if (application.moneda_cuenta === values.moneda && field === 'importe_cuenta') updated.importe_operacion = value;
      return updated;
    }));
  }

  const totalAplicadoCentimos = applications.reduce((total, application) => total + (dineroEnCentimos(application.importe_operacion) ?? 0n), 0n);

  async function submit(event) {
    event.preventDefault();
    if (accountsError) {
      setError('Vuelve a consultar los vencimientos antes de registrar el cobro o pago.');
      return;
    }
    setBusy(true);
    setError('');
    setErroresCampos({});
    const total = dineroEnCentimos(values.importe_total);
    if (total === null || total <= 0n) {
      setBusy(false);
      setError('El importe total debe ser mayor que cero y tener hasta dos decimales.');
      return;
    }
    if (applications.some((application) => [application.importe_operacion, application.importe_cuenta].some((value) => {
      const cents = dineroEnCentimos(value);
      return cents === null || cents <= 0n;
    }))) {
      setBusy(false);
      setError('Cada aplicación debe tener importes positivos y con hasta dos decimales.');
      return;
    }
    if (totalAplicadoCentimos > total) {
      setBusy(false);
      setError('La suma aplicada no puede superar el importe total recibido o pagado.');
      return;
    }

    const body = {
      [esCobro ? 'cliente_id' : 'proveedor_id']: Number(values.tercero_id),
      origen_tipo: values.origen_tipo,
      ...(values.origen_tipo === 'caja'
        ? { caja_id: Number(values.caja_id), sesion_caja_id: Number(values.sesion_caja_id) }
        : { cuenta_bancaria_id: Number(values.cuenta_bancaria_id) }),
      medio_pago_id: Number(values.medio_pago_id),
      fecha: values.fecha,
      moneda: values.moneda,
      tipo_cambio: values.tipo_cambio,
      importe_total: values.importe_total,
      clave_idempotencia: values.clave_idempotencia,
      descripcion: values.descripcion || null,
      aplicaciones: applications.map(({ cuenta_id, cuota_id, importe_operacion, importe_cuenta }) => ({ cuenta_id, cuota_id, importe_operacion, importe_cuenta })),
    };

    try {
      await apiRequest(endpoint, { token, method: 'POST', body });
      onSaved();
    } catch (requestError) {
      setErroresCampos(erroresValidacion(requestError));
      setError(requestError.message);
    } finally {
      setBusy(false);
    }
  }

  return <div className="modal-backdrop"><section className="modal-card treasury-modal treasury-operation-modal" role="dialog" aria-modal="true" aria-labelledby="operation-form-title"><header className="modal-head"><div><span className="eyebrow">TESORERÍA · REGISTRO IDEMPOTENTE</span><h2 id="operation-form-title">Registrar {esCobro ? 'cobro' : 'pago'}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {optionsError && <Notice type="error" text={`No se pudieron cargar todos los catálogos. ${optionsError}`} onRetry={loadOptions} />}
    {error && <Notice type="error" text={error} />}
    <form className="treasury-form" onSubmit={submit}>
      {optionsLoading ? <Loading text="Cargando cajas, cuentas y medios de pago…" /> : <>
        <div className="treasury-form-grid">
          <div className="form-field"><span>{partyLabel(esCobro)} <b>*</b></span><SelectorRemoto
            id={`operacion-${tipo}-tercero`}
            token={token}
            endpoint={`/terceros?tipo=${esCobro ? 'cliente' : 'proveedor'}`}
            collectionKey="terceros"
            optionLabel="razon_social"
            label={partyLabel(esCobro)}
            value={values.tercero_id}
            initialLabel={initialPartyLabel}
            contextKey={company?.id ?? ''}
            required
            disabled={Boolean(initialTarget)}
            attributes={atributosErrorCampo('cliente_id', 'proveedor_id')}
            onChange={(id) => {
              setInitialPartyLabel('');
              accountsRequest.current += 1;
              update('tercero_id', id);
              setApplications([]);
              limpiarErroresCampos('aplicaciones');
              setAccounts([]);
              setAccountsPagination(null);
              setAccountsError('');
              setAccountsLoading(false);
              if (id) loadAccounts(id, 1);
            }}
          />{renderErrorCampo('cliente_id', 'proveedor_id')}</div>
          <Field label="Origen del dinero" required error={buscarErrorCampo('origen_tipo')}><select value={values.origen_tipo} onChange={(event) => updateOriginType(event.target.value)}><option value="caja" disabled={!canUseCash}>Caja</option><option value="banco" disabled={!canUseBank}>Banco</option></select></Field>
          {values.origen_tipo === 'caja' ? <>
            <Field label="Caja" required error={buscarErrorCampo('caja_id')}><select value={values.caja_id} onChange={(event) => { limpiarErroresCampos('caja_id', 'sesion_caja_id'); const caja = options.cajas.find((item) => String(item.id) === event.target.value); const moneda = caja?.moneda ?? values.moneda; setValues((current) => ({ ...current, caja_id: event.target.value, sesion_caja_id: '', moneda, tipo_cambio: moneda === company.codigo_moneda ? '1' : '', ...(initialTarget && moneda !== initialTarget.moneda ? { importe_total: '' } : {}) })); setApplications((current) => current.map((application) => ({ ...application, importe_operacion: moneda === application.moneda_cuenta ? application.importe_cuenta : '' }))); }} required><option value="">Selecciona una caja</option>{options.cajas.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre} ({item.moneda})</option>)}</select></Field>
            <Field label="Sesión abierta" required error={buscarErrorCampo('sesion_caja_id')}><select value={values.sesion_caja_id} onChange={(event) => update('sesion_caja_id', event.target.value)} required disabled={!values.caja_id}><option value="">Selecciona una sesión</option>{options.sesiones.filter((item) => String(item.caja_id) === values.caja_id).map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>
          </> : <Field label="Cuenta bancaria" required error={buscarErrorCampo('cuenta_bancaria_id')}><select value={values.cuenta_bancaria_id} onChange={(event) => { limpiarErroresCampos('cuenta_bancaria_id'); const cuenta = options.bancos.find((item) => String(item.id) === event.target.value); const moneda = cuenta?.moneda ?? values.moneda; setValues((current) => ({ ...current, cuenta_bancaria_id: event.target.value, moneda, tipo_cambio: moneda === company.codigo_moneda ? '1' : '', ...(initialTarget && moneda !== initialTarget.moneda ? { importe_total: '' } : {}) })); setApplications((current) => current.map((application) => ({ ...application, importe_operacion: moneda === application.moneda_cuenta ? application.importe_cuenta : '' }))); }} required><option value="">Selecciona una cuenta</option>{options.bancos.map((item) => <option key={item.id} value={item.id}>{item.nombre} · {item.entidad_financiera} ({item.moneda})</option>)}</select></Field>}
          <Field label="Medio de pago" required error={buscarErrorCampo('medio_pago_id')}><select value={values.medio_pago_id} onChange={(event) => update('medio_pago_id', event.target.value)} required><option value="">Selecciona un medio</option>{options.medios.filter((item) => item.activo).map((item) => <option key={item.id} value={item.id}>{item.nombre} · {item.tipo}</option>)}</select></Field>
          <Field label="Fecha de operación" required error={buscarErrorCampo('fecha')}><input type="date" value={values.fecha} onChange={(event) => update('fecha', event.target.value)} required /></Field>
          <Field label="Moneda de operación" required error={buscarErrorCampo('moneda')}><select value={values.moneda} disabled={Boolean(source)} onChange={(event) => actualizarMonedaOperacion(event.target.value)}><option value="PEN">PEN</option><option value="USD">USD</option></select></Field>
          <Field label={`Tipo de cambio (${values.moneda} a ${company.codigo_moneda})`} required error={buscarErrorCampo('tipo_cambio')}><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => update('tipo_cambio', event.target.value)} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
          <Field label="Importe total" required error={buscarErrorCampo('importe_total')}><input inputMode="decimal" value={values.importe_total} onChange={(event) => update('importe_total', event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
          <Field label="Descripción" error={buscarErrorCampo('descripcion')}><input maxLength="250" value={values.descripcion} onChange={(event) => update('descripcion', event.target.value)} /></Field>
        </div>
        {accountsError && <Notice type="error" text={`No se pudieron consultar los vencimientos: ${accountsError}`} onRetry={() => loadAccounts(values.tercero_id, 1)} />} {initialTargetError && <Notice type="error" text={initialTargetError} onRetry={retryInitialTarget} />} {initialTarget && !initialTargetError && <div className="inline-info">Borrador precargado desde la cuota seleccionada. No se registra ningún movimiento hasta que confirmes el formulario; la API volverá a validar empresa, tercero y saldo.</div>}
        <section className="application-editor"><header><div><strong>Aplicar a vencimientos</strong><small>Opcional. Si dejas saldo sin aplicar, se conserva como anticipo o saldo a favor.</small></div><span>{applications.length} aplicación(es)</span></header>
          <div className="application-add-row"><select aria-label="Cuota pendiente para aplicar al cobro o pago" value={candidate} onChange={(event) => setCandidate(event.target.value)} disabled={!values.tercero_id || accountsLoading || cuotasDisponibles.length === 0}><option value="">{accountsLoading ? 'Cargando vencimientos…' : cuotasDisponibles.length ? 'Selecciona una cuota pendiente' : 'Sin cuotas con saldo'}</option>{cuotasDisponibles.filter((item) => !applications.some((application) => application.cuota_id === item.quota.id)).map((item) => <option key={item.key} value={item.key}>{item.document} · Cuota {item.quota.numero} · {item.quota.fecha_vencimiento} · {item.currency} {item.quota.saldo_pendiente}</option>)}</select><button type="button" className="secondary-button" onClick={addApplication} disabled={!candidate}>Agregar aplicación</button></div>
          {applications.length > 0 && <div className="application-lines"><div className="application-line application-line-heading"><span>Documento / vencimiento</span><span>Importe en {values.moneda}</span><span>Importe en cuenta</span><span /></div>{applications.map((application, index) => <div className="application-line" key={application.cuota_id}>
            <span>{application.document} · Cuota {application.numero_cuota}<small>Vence {application.fecha_vencimiento} · Saldo {application.moneda_cuenta} {application.saldo_disponible}</small></span>
            <div><input inputMode="decimal" aria-label={`Importe en ${values.moneda} para cuota ${application.numero_cuota}`} value={application.importe_operacion} onChange={(event) => updateApplication(index, 'importe_operacion', event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" {...atributosErrorCampo(`aplicaciones.${index}.importe_operacion`)} />{renderErrorCampo(`aplicaciones.${index}.importe_operacion`)}</div>
            <div><input inputMode="decimal" aria-label={`Importe aplicado en ${application.moneda_cuenta} para cuota ${application.numero_cuota}`} value={application.importe_cuenta} onChange={(event) => updateApplication(index, 'importe_cuenta', event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" {...atributosErrorCampo(`aplicaciones.${index}.importe_cuenta`)} />{renderErrorCampo(`aplicaciones.${index}.importe_cuenta`)}</div>
            <button type="button" className="action-link danger-link" aria-label={`Quitar aplicación a ${application.document}, cuota ${application.numero_cuota}`} onClick={() => { setApplications((current) => current.filter((_, currentIndex) => currentIndex !== index)); limpiarErroresCampos('aplicaciones'); }}>Quitar</button>
          </div>)}<div className="application-total">Total aplicado en {values.moneda}: <strong>{formatearDinero(totalAplicadoCentimos)}</strong>{dineroEnCentimos(values.importe_total) !== null && totalAplicadoCentimos <= dineroEnCentimos(values.importe_total) ? <span> · Sin aplicar {formatearDinero(dineroEnCentimos(values.importe_total) - totalAplicadoCentimos)}</span> : null}</div></div>}
          {accountsLoading && <small className="treasury-subline">Consultando cuentas del tercero seleccionado…</small>}
          <Pagination pagination={accountsPagination} loading={accountsLoading} onPage={(page) => loadAccounts(values.tercero_id, page)} noun="documentos con saldo" />
          {!accountsLoading && values.tercero_id && !accountsError && cuotasDisponibles.length === 0 && <small className="treasury-subline">No hay cuotas pendientes. Puedes registrar el importe como anticipo.</small>}
        </section>
        <div className="inline-info">La solicitud usa una clave idempotente generada en esta pantalla. Caja, sesión, medio de pago, tercero, cuentas y cuotas se vuelven a validar en el servidor.</div>
        <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose} disabled={busy}>Cancelar</button><button className="primary-button" disabled={busy || accountsLoading || Boolean(accountsError) || Boolean(initialTargetError) || !values.tercero_id || !values.medio_pago_id || (values.origen_tipo === 'caja' ? !values.caja_id || !values.sesion_caja_id : !values.cuenta_bancaria_id)}>{busy ? 'Registrando…' : `Registrar ${esCobro ? 'cobro' : 'pago'}`}</button></div>
      </>}
    </form>
  </section></div>;
}

export function OperacionDetalle({ token, company, tipo, record, permissions, onClose, onUpdated, ocultarReversion = false }) {
  const esCobro = tipo === 'cobro';
  const endpoint = esCobro ? `/cobros/${record.id}` : `/pagos/${record.id}`;
  const [detail, setDetail] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [applying, setApplying] = useState(false);
  const [reversing, setReversing] = useState(false);
  const [refunding, setRefunding] = useState(false);
  const [aplicacionEnCurso, setAplicacionEnCurso] = useState(false);
  const canApply = permissions?.includes(esCobro ? 'cuentas_por_cobrar.registrar_cobros' : 'cuentas_por_pagar.registrar_pagos');
  const origenVisible = detail ? origenOperacionVisible(detail) : 'Restringido o no disponible';
  const medioPagoVisible = origenVisible === 'Restringido o no disponible' ? 'Restringido o no disponible' : detail?.medio_pago?.nombre;

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await apiRequest(endpoint, { token });
      setDetail(result?.[esCobro ? 'cobro' : 'pago'] ?? null);
    } catch (requestError) { setError(requestError.message); }
    finally { setLoading(false); }
  }, [endpoint, esCobro, token]);

  useEffect(() => {
    // Carga asíncrona del detalle; el estado se actualiza cuando responde la API.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  return <div className="modal-backdrop"><section className="modal-card treasury-modal" role="dialog" aria-modal="true" aria-labelledby="operation-detail-title"><header className="modal-head"><div><span className="eyebrow">TESORERÍA · HISTORIAL INMUTABLE</span><h2 id="operation-detail-title">Detalle de {esCobro ? 'cobro' : 'pago'} #{record.id}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar" disabled={aplicacionEnCurso}>×</button></header>
    {success && <Notice type="success" text={success} />}
    {error ? <Notice type="error" text={error} onRetry={load} /> : loading || !detail ? <Loading text="Cargando detalle…" /> : <>
      <div className="treasury-detail-grid"><DetailValue label={esCobro ? 'Cliente' : 'Proveedor'} value={(esCobro ? detail.cliente : detail.proveedor)?.razon_social} /><DetailValue label="Fecha" value={detail.fecha} /><DetailValue label="Origen" value={origenVisible} /><DetailValue label="Medio de pago" value={medioPagoVisible} /><DetailValue label="Moneda / cambio" value={`${detail.moneda} · ${detail.tipo_cambio}`} /><DetailValue label="Importe total" value={`${detail.moneda} ${detail.importe_total}`} /><DetailValue label="Saldo sin aplicar" value={`${detail.moneda} ${detail.saldo_no_aplicado}`} /><DetailValue label="Saldo reembolsable" value={`${detail.moneda} ${detail.saldo_reembolsable ?? detail.importe_total}`} /><DetailValue label="Estado" value={detail.reversion ? 'Revertido' : detail.reembolsos?.length ? 'Con reembolsos' : 'Vigente'} /></div>
      {detail.descripcion && <p className="muted treasury-description">{detail.descripcion}</p>}
      <h3 className="treasury-section-title">Aplicaciones</h3>
      {detail.aplicaciones?.length ? <div className="table-scroll"><table><caption className="sr-only">Aplicaciones de la operación financiera</caption><thead><tr><th>Cuenta</th><th>Cuota</th><th>Aplicado en operación</th><th>Aplicado en cuenta</th><th>Diferencia cambio</th></tr></thead><tbody>{detail.aplicaciones.map((application) => <tr key={application.id}><td>{documentoCuenta(application.cuenta)}</td><td>{application.cuota?.numero ?? application.cuota_id}</td><td>{detail.moneda} {application.importe_operacion}</td><td>{application.cuenta?.moneda ?? detail.moneda} {application.importe_cuenta}</td><td>{application.diferencia_cambio}</td></tr>)}</tbody></table></div> : <EmptyState title="Sin aplicaciones" text="El importe completo está disponible para aplicarse posteriormente como anticipo o saldo a favor." />}
      <h3 className="treasury-section-title">Movimientos de tesorería</h3>
      {detail.movimientos?.length ? <div className="table-scroll"><table><caption className="sr-only">Movimientos de tesorería vinculados a la operación</caption><thead><tr><th>Fecha</th><th>Tipo</th><th>Sentido</th><th>Importe</th><th>Moneda base</th><th>Descripción</th></tr></thead><tbody>{detail.movimientos.map((movement) => <tr key={movement.id}><td>{movement.fecha}</td><td>{movement.tipo}</td><td>{movement.sentido}</td><td>{movement.moneda} {movement.importe}</td><td>{movement.importe_moneda_base}</td><td>{movement.descripcion ?? '—'}</td></tr>)}</tbody></table></div> : <EmptyState title="Sin movimientos asociados" text="La API no devolvió movimientos para esta operación." />}
      {detail.reversion && <div className="inline-info">
        Reversión #{detail.reversion.id} · Fecha {detail.reversion.fecha} · Tipo de cambio ({detail.moneda} a {company.codigo_moneda ?? 'moneda base'}): {detail.reversion.tipo_cambio}
        {detail.reversion.diferencia_cambio !== undefined && ` · Diferencia cambiaria ${company.codigo_moneda ?? 'moneda base'} ${monto(detail.reversion.diferencia_cambio)}`}
        {' · '}{detail.reversion.motivo ?? 'Movimiento compensatorio'}
      </div>}
      <h3 className="treasury-section-title">Reembolsos financieros</h3>
      {detail.reembolsos?.length ? <div className="table-scroll"><table><caption className="sr-only">Reembolsos financieros vinculados a la operación</caption><thead><tr><th>Fecha</th><th>Importe</th><th>Tipo de cambio</th><th>Diferencia cambiaria</th><th>Cuotas reabiertas</th><th>Motivo</th></tr></thead><tbody>{detail.reembolsos.map((item) => <tr key={item.id}><td>{item.fecha}</td><td>{detail.moneda} {item.importe}</td><td>{item.tipo_cambio}</td><td>{company.codigo_moneda ?? 'Moneda base'} {monto(item.diferencia_cambio)}</td><td>{cuotasReabiertasDeReembolso(item, esCobro, detail.moneda)}</td><td>{item.motivo}</td></tr>)}</tbody></table></div> : <EmptyState title="Sin reembolsos" text="Los reembolsos quedan vinculados al movimiento y generan un asiento compensatorio. Si revierten una aplicación, reabren el saldo de la cuota." />}
      {canApply && Number(detail.saldo_no_aplicado) > 0 && <button className="secondary-button" onClick={() => { setSuccess(''); setApplying(true); }} disabled={applying}>Aplicar saldo disponible</button>}
      {!ocultarReversion && puedeReembolsar(tipo, detail, permissions) && <button className="secondary-button" onClick={() => { setSuccess(''); setRefunding(true); }} disabled={refunding}>Registrar reembolso financiero</button>}
      {!ocultarReversion && !detail.reversion && puedeRevertirLiquidacion(tipo, detail, permissions) && <button className="secondary-button danger-button" onClick={() => { setApplying(false); setReversing(true); }} disabled={reversing}>Revertir {esCobro ? 'cobro' : 'pago'}</button>}
      {applying && <AplicarSaldoFormulario token={token} tipo={tipo} operacion={detail} onBusyChange={setAplicacionEnCurso} onCancel={() => setApplying(false)} onSaved={(result) => { setApplying(false); setSuccess(result?.message || `Saldo aplicado a ${esCobro ? 'cuentas por cobrar' : 'cuentas por pagar'}.`); onUpdated(); load(); }} />}
      {reversing && <ReversionLiquidacionFormulario token={token} company={company} tipo={tipo} operacion={detail} permissions={permissions} onCancel={() => setReversing(false)} onSaved={() => { setReversing(false); onUpdated(); load(); }} />}
      {refunding && <ReembolsoFinancieroFormulario token={token} company={company} tipo={tipo} operacion={detail} permissions={permissions} onCancel={() => setRefunding(false)} onSaved={() => { setRefunding(false); onUpdated(); load(); }} />}
    </>}
    <div className="form-actions"><button className="secondary-button" onClick={onClose} disabled={aplicacionEnCurso}>Cerrar</button></div>
  </section></div>;
}

function AplicarSaldoFormulario({ token, tipo, operacion, onCancel, onSaved, onBusyChange }) {
  const esCobro = tipo === 'cobro';
  const [accounts, setAccounts] = useState([]);
  const [accountsPagination, setAccountsPagination] = useState(null);
  const accountsRequest = useRef(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [candidate, setCandidate] = useState('');
  const [applications, setApplications] = useState([]);
  const [busy, setBusy] = useState(false);
  const [key] = useState(() => claveOperacion(`${tipo}-aplica`));
  const partyId = esCobro ? operacion.cliente_id : operacion.proveedor_id;

  const loadAccounts = useCallback(async (page = 1) => {
    const request = ++accountsRequest.current;
    const key = esCobro ? 'cuentas_por_cobrar' : 'cuentas_por_pagar';
    const params = new URLSearchParams({ [esCobro ? 'tercero_id' : 'proveedor_id']: String(partyId), por_pagina: '100', page: String(page) });
    setLoading(true);
    setError('');
    try {
      const result = await apiRequest(`${esCobro ? '/cuentas-por-cobrar' : '/cuentas-por-pagar'}?${params.toString()}`, { token });
      if (request !== accountsRequest.current) return;
      setAccounts(collectionFrom(result, key));
      setAccountsPagination(paginationFrom(result, key));
    } catch (requestError) {
      if (request !== accountsRequest.current) return;
      setError(requestError.message);
      setAccounts([]);
      setAccountsPagination(null);
    } finally { if (request === accountsRequest.current) setLoading(false); }
  }, [esCobro, partyId, token]);

  useEffect(() => {
    // Carga asíncrona de cuentas; los cambios de estado se aplican al llegar la respuesta.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadAccounts(1);
  }, [loadAccounts]);

  const dueItems = accounts.flatMap((account) => (account.cuotas ?? []).filter((quota) => (dineroEnCentimos(quota.saldo_pendiente) ?? 0n) > 0n).map((quota) => ({
    account,
    quota,
    key: `${account.id}:${quota.id}`,
    document: documentoCuenta(account),
  })));

  function addApplication() {
    const item = dueItems.find((due) => due.key === candidate);
    if (!item || applications.some((line) => line.cuota_id === item.quota.id)) return;
    const sameCurrency = item.account.moneda === operacion.moneda;
    const balance = String(item.quota.saldo_pendiente);
    setApplications([...applications, { cuenta_id: Number(item.account.id), cuota_id: Number(item.quota.id), numero: item.quota.numero, document: item.document, moneda: item.account.moneda, balance, importe_operacion: sameCurrency ? balance : '', importe_cuenta: balance }]);
    setCandidate('');
  }

  function changeLine(index, field, value) {
    setApplications((current) => current.map((line, lineIndex) => {
      if (lineIndex !== index) return line;
      const updated = { ...line, [field]: value };
      if (line.moneda === operacion.moneda && field === 'importe_operacion') updated.importe_cuenta = value;
      if (line.moneda === operacion.moneda && field === 'importe_cuenta') updated.importe_operacion = value;
      return updated;
    }));
  }

  const appliedTotal = applications.reduce((sum, line) => sum + (dineroEnCentimos(line.importe_operacion) ?? 0n), 0n);

  async function submit(event) {
    event.preventDefault();
    if (!applications.length) { setError('Agrega al menos un vencimiento.'); return; }
    if (appliedTotal > (dineroEnCentimos(operacion.saldo_no_aplicado) ?? 0n)) { setError('Las aplicaciones superan el saldo disponible.'); return; }
    if (applications.some((line) => [line.importe_operacion, line.importe_cuenta].some((value) => {
      const cents = dineroEnCentimos(value);
      return cents === null || cents <= 0n;
    }))) { setError('Cada aplicación debe tener importes positivos y con hasta dos decimales.'); return; }
    setBusy(true);
    onBusyChange?.(true);
    setError('');
    try {
      const result = await apiRequest(`/${esCobro ? 'cobros' : 'pagos'}/${operacion.id}/aplicaciones`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: key, aplicaciones: applications.map(({ cuenta_id, cuota_id, importe_operacion, importe_cuenta }) => ({ cuenta_id, cuota_id, importe_operacion, importe_cuenta })) },
      });
      onSaved(result);
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); onBusyChange?.(false); }
  }

  return <form className="apply-balance-form" onSubmit={submit}><header><strong>Aplicar saldo disponible</strong><small>Disponible: {operacion.moneda} {operacion.saldo_no_aplicado}</small></header>
    {error && <Notice type="error" text={error} />}
    {loading ? <Loading text="Cargando vencimientos…" /> : <>
      <div className="application-add-row"><select aria-label="Vencimiento pendiente para aplicar saldo disponible" value={candidate} onChange={(event) => setCandidate(event.target.value)}><option value="">Selecciona un vencimiento pendiente</option>{dueItems.filter((item) => !applications.some((line) => line.cuota_id === item.quota.id)).map((item) => <option key={item.key} value={item.key}>{item.document} · Cuota {item.quota.numero} · {item.quota.fecha_vencimiento} · {item.account.moneda} {item.quota.saldo_pendiente}</option>)}</select><button type="button" className="secondary-button" onClick={addApplication} disabled={!candidate}>Agregar</button></div>
      <Pagination pagination={accountsPagination} loading={loading} onPage={(page) => loadAccounts(page)} noun="documentos con saldo" />
      {applications.map((line, index) => <div className="application-line" key={line.cuota_id}><span>{line.document} · Cuota {line.numero}<small>Saldo {line.moneda} {line.balance}</small></span><input aria-label={`Importe operación cuota ${line.numero}`} inputMode="decimal" value={line.importe_operacion} onChange={(event) => changeLine(index, 'importe_operacion', event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /><input aria-label={`Importe deuda cuota ${line.numero}`} inputMode="decimal" value={line.importe_cuenta} onChange={(event) => changeLine(index, 'importe_cuenta', event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /><button type="button" className="action-link danger-link" aria-label={`Quitar aplicación a ${line.document}, cuota ${line.numero}`} onClick={() => setApplications((current) => current.filter((_, currentIndex) => currentIndex !== index))}>Quitar</button></div>)}
      <p className="treasury-subline">Total en {operacion.moneda}: {formatearDinero(appliedTotal)}</p>
    </>}
    <div className="form-actions"><button type="button" className="secondary-button" onClick={onCancel} disabled={busy}>Cancelar</button><button className="primary-button" disabled={busy || loading || !applications.length}>{busy ? 'Aplicando…' : 'Confirmar aplicaciones'}</button></div>
  </form>;
}

function ReversionLiquidacionFormulario({ token, company, tipo, operacion, permissions, onCancel, onSaved }) {
  const esCaja = operacion.caja_id !== null;
  const permisoOrigen = esCaja ? 'caja.anular_movimientos' : 'bancos.registrar_movimientos';
  const permisoOperacion = tipo === 'cobro' ? 'cuentas_por_cobrar.anular_cobros' : 'cuentas_por_pagar.registrar_pagos';
  const [sessions, setSessions] = useState([]);
  const [loading, setLoading] = useState(esCaja);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [values, setValues] = useState(() => ({ sesion_caja_id: '', fecha: fechaHoy(company.zona_horaria), tipo_cambio: operacion.moneda === company.codigo_moneda ? '1' : '', clave_idempotencia: claveOperacion(`reversion-${tipo}`), motivo: '' }));

  useEffect(() => {
    if (!esCaja) return undefined;
    let active = true;
    apiRequest(`/sesiones-caja?estado=abierta&caja_id=${operacion.caja_id}&por_pagina=100`, { token })
      .then((result) => { if (active) setSessions(collectionFrom(result, 'sesiones_caja')); })
      .catch((requestError) => { if (active) setError(requestError.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [esCaja, operacion.caja_id, token]);

  async function submit(event) {
    event.preventDefault();
    if (!permissions?.includes(permisoOperacion) || !permissions?.includes(permisoOrigen)) { setError('No tienes permisos para revertir esta operación y su origen.'); return; }
    if (values.motivo.trim().length < 5) { setError('El motivo debe tener al menos cinco caracteres.'); return; }
    if (esCaja && !sessions.some((item) => String(item.id) === values.sesion_caja_id)) { setError('Selecciona una sesión abierta de la misma caja.'); return; }
    setBusy(true);
    setError('');
    const body = {
      origen_tipo: esCaja ? 'caja' : 'banco',
      ...(esCaja ? { caja_id: operacion.caja_id, sesion_caja_id: Number(values.sesion_caja_id) } : { cuenta_bancaria_id: operacion.cuenta_bancaria_id }),
      fecha: values.fecha,
      tipo_cambio: values.tipo_cambio,
      clave_idempotencia: values.clave_idempotencia,
      motivo: values.motivo.trim(),
    };
    try {
      await apiRequest(`/${tipo === 'cobro' ? 'cobros' : 'pagos'}/${operacion.id}/revertir`, { token, method: 'POST', body });
      onSaved();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <form className="apply-balance-form treasury-reversal-form" onSubmit={submit}><header><strong>Revertir {tipo} #{operacion.id}</strong><small>Se creará un movimiento compensatorio por {operacion.moneda} {operacion.importe_total}; la deuda quedará pendiente nuevamente.</small></header>
    {error && <Notice type="error" text={error} />}
    {loading ? <Loading text="Consultando sesiones abiertas…" /> : <>
      <div className="treasury-form-grid">
        {esCaja && <Field label="Sesión abierta para el reembolso" required><select value={values.sesion_caja_id} onChange={(event) => setValues({ ...values, sesion_caja_id: event.target.value })} required><option value="">Selecciona una sesión de la caja #{operacion.caja_id}</option>{sessions.map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>}
        <Field label="Fecha de reversión" required><input type="date" value={values.fecha} onChange={(event) => setValues({ ...values, fecha: event.target.value })} required /></Field>
        <Field label={`Tipo de cambio (${operacion.moneda} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
        <Field label="Motivo" required><input minLength="5" maxLength="500" value={values.motivo} onChange={(event) => setValues({ ...values, motivo: event.target.value })} required /></Field>
      </div>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onCancel} disabled={busy}>Cancelar reversión</button><button className="primary-button danger-button" disabled={busy || (esCaja && !values.sesion_caja_id)}>{busy ? 'Revirtiendo…' : 'Confirmar reversión'}</button></div>
    </>}
  </form>;
}

function cuotasReabiertasDeReembolso(reembolso, esCobro, monedaOperacion) {
  const reversiones = esCobro
    ? reembolso.reversiones_aplicaciones_cobros
    : reembolso.reversiones_aplicaciones_pagos;

  if (!Array.isArray(reversiones) || reversiones.length === 0) return 'Sin cuotas reabiertas';

  return reversiones.map((reversion) => {
    const aplicacion = reversion.aplicacion;
    const cuota = aplicacion?.cuota?.numero ?? aplicacion?.cuota_id;
    const moneda = aplicacion?.cuenta?.moneda ?? monedaOperacion;

    return `Cuota ${cuota}: ${moneda} ${reversion.importe_cuenta}`;
  }).join('; ');
}

function puedeReembolsar(tipo, operacion, permissions) {
  const saldoReembolsable = dineroEnCentimos(operacion.saldo_reembolsable);
  if (!Array.isArray(permissions) || operacion.reversion || saldoReembolsable === null || saldoReembolsable <= 0n) return false;
  if (operacion.caja_id === null && operacion.cuenta_bancaria_id == null) return false;
  const permisoOperacion = tipo === 'cobro' ? 'cuentas_por_cobrar.anular_cobros' : 'cuentas_por_pagar.registrar_pagos';
  const permisoOrigen = operacion.caja_id !== null
    ? (tipo === 'cobro' ? 'caja.anular_movimientos' : 'caja.registrar_ingresos')
    : 'bancos.registrar_movimientos';

  return permissions.includes(permisoOperacion) && permissions.includes(permisoOrigen);
}

function ReembolsoFinancieroFormulario({ token, company, tipo, operacion, permissions, onCancel, onSaved }) {
  const esCobro = tipo === 'cobro';
  const esCaja = operacion.caja_id !== null;
  const permisoOperacion = esCobro ? 'cuentas_por_cobrar.anular_cobros' : 'cuentas_por_pagar.registrar_pagos';
  const permisoOrigen = esCaja
    ? (esCobro ? 'caja.anular_movimientos' : 'caja.registrar_ingresos')
    : 'bancos.registrar_movimientos';
  const [sessions, setSessions] = useState([]);
  const [loading, setLoading] = useState(esCaja);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [values, setValues] = useState(() => ({
    sesion_caja_id: '',
    fecha: fechaHoy(company.zona_horaria),
    tipo_cambio: operacion.moneda === company.codigo_moneda ? '1' : '',
    importe: '',
    clave_idempotencia: claveOperacion(`reembolso-${tipo}`),
    motivo: '',
  }));
  const disponibleCentimos = dineroEnCentimos(operacion.saldo_reembolsable) ?? 0n;
  const importeCentimos = dineroEnCentimos(values.importe);

  useEffect(() => {
    if (!esCaja) return undefined;
    let active = true;
    apiRequest(`/sesiones-caja?estado=abierta&caja_id=${operacion.caja_id}&por_pagina=100`, { token })
      .then((result) => { if (active) setSessions(collectionFrom(result, 'sesiones_caja')); })
      .catch((requestError) => { if (active) setError(requestError.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [esCaja, operacion.caja_id, token]);

  async function submit(event) {
    event.preventDefault();
    if (!permissions?.includes(permisoOperacion) || !permissions?.includes(permisoOrigen)) { setError('No tienes permiso para reembolsar esta operación y registrar el movimiento de tesorería.'); return; }
    if (importeCentimos === null || importeCentimos <= 0n || importeCentimos > disponibleCentimos) { setError('Ingresa un importe positivo que no supere el saldo reembolsable.'); return; }
    if (values.motivo.trim().length < 5) { setError('El motivo debe tener al menos cinco caracteres.'); return; }
    if (esCaja && !sessions.some((item) => String(item.id) === values.sesion_caja_id)) { setError('Selecciona una sesión abierta de la misma caja.'); return; }
    setBusy(true);
    setError('');
    const body = {
      origen_tipo: esCaja ? 'caja' : 'banco',
      ...(esCaja ? { caja_id: operacion.caja_id, sesion_caja_id: Number(values.sesion_caja_id) } : { cuenta_bancaria_id: operacion.cuenta_bancaria_id }),
      fecha: values.fecha,
      tipo_cambio: values.tipo_cambio,
      importe: values.importe,
      clave_idempotencia: values.clave_idempotencia,
      motivo: values.motivo.trim(),
    };
    try {
      await apiRequest(`/${esCobro ? 'cobros' : 'pagos'}/${operacion.id}/reembolsos`, { token, method: 'POST', body });
      onSaved();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <form className="apply-balance-form treasury-reversal-form" onSubmit={submit}><header><strong>Reembolsar {esCobro ? 'cobro' : 'pago'} #{operacion.id}</strong><small>Disponible para reembolsar: {operacion.moneda} {operacion.saldo_reembolsable}. El sistema usa primero el saldo sin aplicar y luego revierte aplicaciones para reabrir las cuotas correspondientes. El reembolso genera un movimiento financiero y no equivale a una devolución de inventario.</small></header>
    {error && <Notice type="error" text={error} />}
    {loading ? <Loading text="Consultando sesiones abiertas…" /> : <>
      <div className="treasury-form-grid">
        {esCaja && <Field label="Sesión abierta para el reembolso" required><select value={values.sesion_caja_id} onChange={(event) => setValues({ ...values, sesion_caja_id: event.target.value })} required><option value="">Selecciona una sesión de la caja #{operacion.caja_id}</option>{sessions.map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>}
        <Field label="Fecha del reembolso" required><input type="date" value={values.fecha} onChange={(event) => setValues({ ...values, fecha: event.target.value })} required /></Field>
        <Field label={`Tipo de cambio (${operacion.moneda} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
        <Field label={`Importe máximo ${operacion.moneda} ${operacion.saldo_reembolsable}`} required><input inputMode="decimal" value={values.importe} onChange={(event) => setValues({ ...values, importe: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
        <Field label="Motivo" required><input minLength="5" maxLength="500" value={values.motivo} onChange={(event) => setValues({ ...values, motivo: event.target.value })} required /></Field>
      </div>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onCancel} disabled={busy}>Cancelar reembolso</button><button className="primary-button danger-button" disabled={busy || (esCaja && !values.sesion_caja_id) || importeCentimos === null || importeCentimos <= 0n || importeCentimos > disponibleCentimos}>{busy ? 'Registrando…' : 'Confirmar reembolso'}</button></div>
    </>}
  </form>;
}

export function MovimientosTesoreriaPage({ token, company, permissions }) {
  const [records, setRecords] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [boxes, setBoxes] = useState([]);
  const [banks, setBanks] = useState([]);
  const canCash = permissions?.includes('caja.ver');
  const canBank = permissions?.includes('bancos.ver');
  const origenInicial = canCash && canBank ? '' : canCash ? 'caja' : canBank ? 'banco' : '';
  const [filters, setFilters] = useState(() => ({ origen_tipo: origenInicial, caja_id: '', cuenta_bancaria_id: '', tipo: '', sentido: '', desde: '', hasta: '', por_pagina: '50' }));
  const [appliedFilters, setAppliedFilters] = useState(() => (origenInicial ? { origen_tipo: origenInicial } : {}));
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [exportError, setExportError] = useState('');
  const [exporting, setExporting] = useState(false);
  const [optionsError, setOptionsError] = useState('');
  const [modal, setModal] = useState(null);
  const requestId = useRef(0);
  const canCreateIncome = permissions?.includes('caja.registrar_ingresos') || permissions?.includes('bancos.registrar_movimientos');
  const canCreateExpense = permissions?.includes('caja.registrar_egresos') || permissions?.includes('bancos.registrar_movimientos');
  const canCreateTransfer = (permissions?.includes('caja.registrar_egresos') || permissions?.includes('bancos.registrar_movimientos'))
    && (permissions?.includes('caja.registrar_ingresos') || permissions?.includes('bancos.registrar_movimientos'));
  const canExport = permissions?.includes('reportes.exportar') && (canCash || canBank);
  const desdeExportacion = appliedFilters.desde ? Date.parse(`${appliedFilters.desde}T00:00:00Z`) : NaN;
  const hastaExportacion = appliedFilters.hasta ? Date.parse(`${appliedFilters.hasta}T00:00:00Z`) : NaN;
  // El límite incluye ambos días: 366 fechas calendario permiten una diferencia de hasta 365 días.
  const periodoExportable = Number.isFinite(desdeExportacion) && Number.isFinite(hastaExportacion)
    && hastaExportacion >= desdeExportacion
    && hastaExportacion - desdeExportacion < 366 * 24 * 60 * 60 * 1000;
  const filtrosImpresion = [
    appliedFilters.origen_tipo && `Origen: ${appliedFilters.origen_tipo === 'caja' ? 'caja' : 'banco'}`,
    appliedFilters.caja_id && `Caja: ${boxes.find((item) => String(item.id) === String(appliedFilters.caja_id))?.nombre ?? `#${appliedFilters.caja_id}`}`,
    appliedFilters.cuenta_bancaria_id && `Cuenta: ${banks.find((item) => String(item.id) === String(appliedFilters.cuenta_bancaria_id))?.nombre ?? `#${appliedFilters.cuenta_bancaria_id}`}`,
    appliedFilters.tipo && `Tipo: ${appliedFilters.tipo}`,
    appliedFilters.sentido && `Sentido: ${appliedFilters.sentido}`,
    appliedFilters.desde && `Desde: ${appliedFilters.desde}`,
    appliedFilters.hasta && `Hasta: ${appliedFilters.hasta}`,
  ].filter(Boolean);

  const loadOptions = useCallback(async () => {
    const errors = [];
    const [cashResult, bankResult] = await Promise.all([
      canCash ? apiRequest('/cajas?por_pagina=100', { token }).catch((requestError) => { errors.push(requestError.message); return null; }) : Promise.resolve(null),
      canBank ? apiRequest('/cuentas-bancarias?por_pagina=100', { token }).catch((requestError) => { errors.push(requestError.message); return null; }) : Promise.resolve(null),
    ]);
    setBoxes(collectionFrom(cashResult, 'cajas'));
    setBanks(collectionFrom(bankResult, 'cuentas_bancarias'));
    setOptionsError(errors.join(' '));
  }, [canBank, canCash, token]);

  const load = useCallback(async (query = {}, page = 1) => {
    const currentRequestId = ++requestId.current;
    const params = new URLSearchParams({ por_pagina: String(query.por_pagina ?? '50'), page: String(page) });
    for (const field of ['origen_tipo', 'caja_id', 'cuenta_bancaria_id', 'tipo', 'sentido', 'desde', 'hasta']) {
      if (query[field]) params.set(field, String(query[field]));
    }
    setLoading(true);
    setError('');
    setRecords([]);
    setPagination(null);
    try {
      const result = await apiRequest(`/movimientos-tesoreria?${params.toString()}`, { token });
      if (currentRequestId !== requestId.current) return;
      setRecords(collectionFrom(result, 'movimientos_tesoreria'));
      setPagination(paginationFrom(result, 'movimientos_tesoreria'));
    } catch (requestError) {
      if (currentRequestId !== requestId.current) return;
      setError(requestError.message);
      setRecords([]);
      setPagination(null);
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    // Carga asíncrona de filtros y movimientos; actualiza el estado tras las respuestas.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadOptions();
    load();
  }, [load, loadOptions]);

  function applyFilters(event) {
    event.preventDefault();
    const applied = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
    setAppliedFilters(applied);
    load(applied, 1);
  }

  function finishMutation() {
    setModal(null);
    load(appliedFilters, pagination?.current_page ?? 1);
  }

  async function exportarMovimientos() {
    if (!canExport || !periodoExportable) return;

    const params = new URLSearchParams();
    for (const field of ['origen_tipo', 'caja_id', 'cuenta_bancaria_id', 'tipo', 'sentido', 'desde', 'hasta']) {
      if (appliedFilters[field]) params.set(field, String(appliedFilters[field]));
    }

    setExporting(true);
    setExportError('');
    try {
      const blob = await apiBlob(`/reportes/tesoreria/movimientos/exportar?${params.toString()}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `movimientos-tesoreria_${appliedFilters.desde}_${appliedFilters.hasta}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setExportError(requestError.message);
    } finally {
      setExporting(false);
    }
  }

  return <section className="content-page treasury-page">
    <div className="page-heading"><div><span className="eyebrow">TESORERÍA · LIBRO DE MOVIMIENTOS</span><h1>Movimientos de tesorería</h1><p>Ingresos, egresos, aperturas, cierres y reversiones de cajas y bancos.</p></div><div className="treasury-heading-actions">{canExport && <button className="secondary-button" onClick={exportarMovimientos} disabled={exporting || !periodoExportable}>{exporting ? 'Exportando…' : 'Exportar movimientos'}</button>}{!loading && !error && records.length > 0 && <button className="secondary-button" onClick={() => window.print()}>Imprimir página actual</button>}{canCreateIncome && <button className="secondary-button" onClick={() => setModal({ tipo: 'manual', operacion: 'ingreso' })}>Registrar ingreso</button>}{canCreateExpense && <button className="secondary-button" onClick={() => setModal({ tipo: 'manual', operacion: 'egreso' })}>Registrar egreso</button>}{canCreateTransfer && <button className="primary-button" onClick={() => setModal({ tipo: 'transferencia' })}>Transferir</button>}<button className="icon-button refresh-button" aria-label="Actualizar movimientos" onClick={() => load(appliedFilters, pagination?.current_page ?? 1)} disabled={loading}>↻</button></div></div>
    {optionsError && <Notice type="error" text={`No se pudieron cargar algunos filtros. ${optionsError}`} />}
    {canExport && !periodoExportable && <p className="form-hint">Aplica un período completo de hasta 366 días para exportar el libro.</p>}
    {exportError && <Notice type="error" text={`No se pudo exportar el libro. ${exportError}`} />}
    <form className="treasury-filters treasury-movement-filters" onSubmit={applyFilters}>
  <Field label="Origen"><select value={filters.origen_tipo} onChange={(event) => setFilters({ ...filters, origen_tipo: event.target.value, caja_id: '', cuenta_bancaria_id: '' })}><option value="" disabled={!(canCash && canBank)}>Caja y banco</option><option value="caja" disabled={!canCash}>Caja</option><option value="banco" disabled={!canBank}>Banco</option></select></Field>
      {(filters.origen_tipo === '' || filters.origen_tipo === 'caja') && canCash && <Field label="Caja"><select value={filters.caja_id} onChange={(event) => setFilters({ ...filters, caja_id: event.target.value })}><option value="">Todas</option>{boxes.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre}</option>)}</select></Field>}
      {(filters.origen_tipo === '' || filters.origen_tipo === 'banco') && canBank && <Field label="Cuenta bancaria"><select value={filters.cuenta_bancaria_id} onChange={(event) => setFilters({ ...filters, cuenta_bancaria_id: event.target.value })}><option value="">Todas</option>{banks.map((item) => <option key={item.id} value={item.id}>{item.nombre}</option>)}</select></Field>}
      <Field label="Tipo de movimiento"><input value={filters.tipo} onChange={(event) => setFilters({ ...filters, tipo: event.target.value })} maxLength="24" placeholder="cobro, pago…" /></Field>
      <Field label="Sentido"><select value={filters.sentido} onChange={(event) => setFilters({ ...filters, sentido: event.target.value })}><option value="">Todos</option><option value="ingreso">Ingreso</option><option value="egreso">Egreso</option></select></Field>
      <Field label="Desde"><input type="date" value={filters.desde} onChange={(event) => setFilters({ ...filters, desde: event.target.value })} /></Field>
      <Field label="Hasta"><input type="date" value={filters.hasta} min={filters.desde || undefined} onChange={(event) => setFilters({ ...filters, hasta: event.target.value })} /></Field>
      <Field label="Por página"><select value={filters.por_pagina} onChange={(event) => setFilters({ ...filters, por_pagina: event.target.value })}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></Field>
      <button className="secondary-button" disabled={loading}>Filtrar</button>
    </form>
    <div className="table-card treasury-print-document"><div className="print-only treasury-print-banner"><strong>LIBRO DE MOVIMIENTOS DE TESORERÍA · PÁGINA ACTUAL</strong><p>Se imprimen {records.length} de {pagination?.total ?? records.length} movimientos · Página {pagination?.current_page ?? 1} de {pagination?.last_page ?? 1}.</p><p>Filtros aplicados: {filtrosImpresion.length ? filtrosImpresion.join(' · ') : 'ninguno'}.</p><small>Este impreso contiene únicamente la página visible. Usa la exportación CSV para obtener el rango completo.</small></div><div className="table-toolbar"><div><strong>{pagination?.total ?? records.length} movimientos</strong><small>{loading ? 'Actualizando…' : 'Movimientos inmutables de la empresa activa'}</small></div></div>
      {error ? <EmptyState title="No se pudieron cargar los movimientos" text={error} onRetry={() => load(appliedFilters, pagination?.current_page ?? 1)} />
        : loading ? <Loading text="Cargando movimientos de tesorería…" />
          : records.length === 0 ? <EmptyState title="No hay movimientos" text="Las aperturas, cierres, cobros, pagos y reversiones aparecerán aquí." />
            : <><div className="table-scroll"><table><caption className="sr-only">Movimientos de tesorería de la empresa activa</caption><thead><tr><th>Fecha</th><th>Operación</th><th>Sentido</th><th>Origen</th><th>Tercero</th><th>Moneda</th><th>Importe</th><th>Equivalente base</th><th>Tipo de cambio</th><th>Descripción</th><th className="print-screen-only">Acción</th></tr></thead><tbody>{records.map((movement) => {
              const manual = movement.movimiento_manual;
              const transfer = movement.transferencia;
              const puedeRevertirManual = manual && puedeRevertirMovimientoManual(manual, permissions);
              const puedeRevertirTransferencia = transfer && movement.tipo === 'transferencia_salida' && puedeRevertirTransferenciaTesoreria(transfer, permissions);
              return <tr key={movement.id}>
              <td>{movement.fecha}</td><td>{movement.tipo}</td><td><span className={`badge ${movement.sentido === 'ingreso' ? 'badge-positive' : 'badge-neutral'}`}>{movement.sentido}</span></td>
              <td>{movement.caja?.nombre ?? movement.cuenta_bancaria?.nombre ?? '—'}{movement.sesion_caja_id ? <small className="treasury-subline">Sesión #{movement.sesion_caja_id}</small> : null}</td>
              <td>{movement.cobro?.cliente?.razon_social ?? movement.pago?.proveedor?.razon_social ?? movement.reembolso?.cobro?.cliente?.razon_social ?? movement.reembolso?.pago?.proveedor?.razon_social ?? '—'}</td><td>{movement.moneda}</td><td>{monto(movement.importe)}</td><td>{monto(movement.importe_moneda_base)}</td><td>{movement.tipo_cambio}</td><td>{movement.reembolso?.motivo ?? movement.descripcion ?? '—'}{transfer && <small className="treasury-subline">{transfer.moneda} {monto(transfer.importe)} → {transfer.moneda_destino ?? transfer.moneda} {monto(transfer.importe_destino ?? transfer.importe)} · Diferencia {company.codigo_moneda} {monto(transfer.diferencia_cambio)}</small>}</td>
              <td className="print-screen-only">{manual && puedeRevertirManual ? manual.reversion ? <span className="badge badge-neutral">Revertido</span> : <button className="action-link danger-link" aria-label={`Revertir movimiento manual #${manual.id}`} onClick={() => setModal({ tipo: 'revertir_manual', record: manual })}>Revertir</button> : null}{puedeRevertirTransferencia ? transfer.reversion ? <span className="badge badge-neutral">Revertida</span> : <button className="action-link danger-link" aria-label={`Revertir transferencia #${transfer.id}`} onClick={() => setModal({ tipo: 'revertir_transferencia', record: transfer })}>Revertir</button> : null}</td>
            </tr>;
            })}</tbody></table></div><div className="print-screen-only"><Pagination pagination={pagination} loading={loading} onPage={(page) => load(appliedFilters, page)} noun="movimientos" /></div></>}
    </div>
    {modal?.tipo === 'manual' && <MovimientoManualFormulario token={token} company={company} permissions={permissions} tipo={modal.operacion} onClose={() => setModal(null)} onSaved={() => { setModal(null); load(appliedFilters, pagination?.current_page ?? 1); }} />}
    {modal?.tipo === 'transferencia' && <TransferenciaFormulario token={token} company={company} permissions={permissions} onClose={() => setModal(null)} onSaved={() => { setModal(null); load(appliedFilters, pagination?.current_page ?? 1); }} />}
    {modal?.tipo === 'revertir_manual' && <ReversionManualFormulario token={token} company={company} permissions={permissions} record={modal.record} onClose={() => setModal(null)} onSaved={finishMutation} />}
    {modal?.tipo === 'revertir_transferencia' && <ReversionTransferenciaFormulario token={token} company={company} record={modal.record} onClose={() => setModal(null)} onSaved={finishMutation} />}
  </section>;
}

async function cargarCatalogosOrigen(token, permissions) {
  const peticiones = {};
  if (permissions?.includes('caja.ver')) {
    peticiones.cajas = '/cajas?activo=1&por_pagina=100';
    peticiones.sesiones = '/sesiones-caja?estado=abierta&por_pagina=100';
  }
  if (permissions?.includes('bancos.ver')) peticiones.bancos = '/cuentas-bancarias?activo=1&por_pagina=100';
  const respuestas = {};
  const errores = [];
  await Promise.all(Object.entries(peticiones).map(async ([clave, ruta]) => {
    try { respuestas[clave] = await apiRequest(ruta, { token }); }
    catch (error) { errores.push(`${clave}: ${error.message}`); }
  }));

  return {
    cajas: collectionFrom(respuestas.cajas, 'cajas'),
    sesiones: collectionFrom(respuestas.sesiones, 'sesiones_caja'),
    bancos: collectionFrom(respuestas.bancos, 'cuentas_bancarias'),
    error: errores.join(' '),
  };
}

function puedeRevertirMovimientoManual(movimiento, permissions) {
  if (!movimiento || !Array.isArray(permissions)) return false;
  if (movimiento.caja_id === null) return permissions.includes('bancos.registrar_movimientos');
  return permissions.includes(movimiento.tipo === 'ingreso' ? 'caja.registrar_egresos' : 'caja.registrar_ingresos');
}

function puedeRevertirTransferenciaTesoreria(transferencia, permissions) {
  if (!transferencia || !Array.isArray(permissions)) return false;
  const puedeReponerDestino = transferencia.caja_destino_id !== null
    ? permissions.includes('caja.registrar_egresos')
    : permissions.includes('bancos.registrar_movimientos');
  const puedeRetirarOrigen = transferencia.caja_origen_id !== null
    ? permissions.includes('caja.registrar_ingresos')
    : permissions.includes('bancos.registrar_movimientos');

  return puedeReponerDestino && puedeRetirarOrigen;
}

function MovimientoManualFormulario({ token, company, permissions, tipo, onClose, onSaved }) {
  const puedeCaja = permissions?.includes(tipo === 'ingreso' ? 'caja.registrar_ingresos' : 'caja.registrar_egresos');
  const puedeBanco = permissions?.includes('bancos.registrar_movimientos');
  const [options, setOptions] = useState({ cajas: [], sesiones: [], bancos: [], error: '' });
  const [optionsLoading, setOptionsLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [values, setValues] = useState(() => ({
    origen_tipo: puedeCaja ? 'caja' : 'banco', caja_id: '', sesion_caja_id: '', cuenta_bancaria_id: '',
    fecha: fechaHoy(company.zona_horaria), tipo_cambio: '1', importe: '', descripcion: '', clave_idempotencia: claveOperacion(`manual-${tipo}`),
  }));

  useEffect(() => {
    let active = true;
    cargarCatalogosOrigen(token, permissions).then((result) => {
      if (active) setOptions(result);
    }).finally(() => {
      if (active) setOptionsLoading(false);
    });
    return () => { active = false; };
  }, [permissions, token]);

  const source = values.origen_tipo === 'caja'
    ? options.cajas.find((item) => String(item.id) === values.caja_id)
    : options.bancos.find((item) => String(item.id) === values.cuenta_bancaria_id);
  const sessions = options.sesiones.filter((item) => String(item.caja_id) === values.caja_id);

  function chooseOriginType(value) {
    setValues((current) => ({ ...current, origen_tipo: value, caja_id: '', sesion_caja_id: '', cuenta_bancaria_id: '', tipo_cambio: '1' }));
  }

  async function submit(event) {
    event.preventDefault();
    const importe = dineroEnCentimos(values.importe);
    if (importe === null || importe <= 0n) { setError('El importe debe ser mayor que cero y tener hasta dos decimales.'); return; }
    if (values.descripcion.trim().length < 3) { setError('La descripción debe tener al menos tres caracteres.'); return; }
    if (values.origen_tipo === 'caja' && !sessions.some((item) => String(item.id) === values.sesion_caja_id)) { setError('Selecciona una sesión de caja abierta para esa caja.'); return; }
    setBusy(true);
    setError('');
    const body = {
      origen_tipo: values.origen_tipo,
      ...(values.origen_tipo === 'caja'
        ? { caja_id: Number(values.caja_id), sesion_caja_id: Number(values.sesion_caja_id) }
        : { cuenta_bancaria_id: Number(values.cuenta_bancaria_id) }),
      fecha: values.fecha,
      tipo_cambio: values.tipo_cambio,
      importe: values.importe,
      clave_idempotencia: values.clave_idempotencia,
      descripcion: values.descripcion.trim(),
    };
    try {
      await apiRequest(`/tesoreria/movimientos/${tipo === 'ingreso' ? 'ingresos' : 'egresos'}`, { token, method: 'POST', body });
      onSaved();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card treasury-modal" role="dialog" aria-modal="true" aria-labelledby="manual-form-title"><header className="modal-head"><div><span className="eyebrow">TESORERÍA · ASIENTO MANUAL</span><h2 id="manual-form-title">Registrar {tipo}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {options.error && <Notice type="error" text={`No se pudieron cargar los orígenes. ${options.error}`} />}
    {error && <Notice type="error" text={error} />}
    {optionsLoading ? <Loading text="Cargando cajas, sesiones y cuentas bancarias…" /> : <form className="treasury-form" onSubmit={submit}>
      <div className="treasury-form-grid">
        <Field label="Origen" required><select value={values.origen_tipo} onChange={(event) => chooseOriginType(event.target.value)}><option value="caja" disabled={!puedeCaja}>Caja</option><option value="banco" disabled={!puedeBanco}>Banco</option></select></Field>
        {values.origen_tipo === 'caja' ? <>
          <Field label="Caja activa" required><select value={values.caja_id} onChange={(event) => { const caja = options.cajas.find((item) => String(item.id) === event.target.value); setValues((current) => ({ ...current, caja_id: event.target.value, sesion_caja_id: '', tipo_cambio: caja?.moneda === company.codigo_moneda ? '1' : '' })); }} required><option value="">Selecciona una caja</option>{options.cajas.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre} ({item.moneda})</option>)}</select></Field>
          <Field label="Sesión abierta" required><select value={values.sesion_caja_id} onChange={(event) => setValues({ ...values, sesion_caja_id: event.target.value })} required disabled={!values.caja_id}><option value="">Selecciona una sesión</option>{sessions.map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>
        </> : <Field label="Cuenta bancaria activa" required><select value={values.cuenta_bancaria_id} onChange={(event) => { const bank = options.bancos.find((item) => String(item.id) === event.target.value); setValues((current) => ({ ...current, cuenta_bancaria_id: event.target.value, tipo_cambio: bank?.moneda === company.codigo_moneda ? '1' : '' })); }} required><option value="">Selecciona una cuenta</option>{options.bancos.map((item) => <option key={item.id} value={item.id}>{item.nombre} · {item.entidad_financiera} ({item.moneda})</option>)}</select></Field>}
        <Field label="Fecha" required><input type="date" value={values.fecha} onChange={(event) => setValues({ ...values, fecha: event.target.value })} required /></Field>
        <Field label={`Tipo de cambio${source ? ` (${source.moneda} a ${company.codigo_moneda})` : ''}`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
        <Field label="Importe" required><input inputMode="decimal" value={values.importe} onChange={(event) => setValues({ ...values, importe: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
        <Field label="Descripción" required><input maxLength="250" minLength="3" value={values.descripcion} onChange={(event) => setValues({ ...values, descripcion: event.target.value })} required /></Field>
      </div>
      <div className="inline-info">El {tipo} genera un movimiento inmutable. Para corregirlo se registra una reversión compensatoria.</div>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose} disabled={busy}>Cancelar</button><button className="primary-button" disabled={busy || !source || (values.origen_tipo === 'caja' && !values.sesion_caja_id)}>{busy ? 'Registrando…' : `Registrar ${tipo}`}</button></div>
    </form>}
  </section></div>;
}

function TransferenciaFormulario({ token, company, permissions, onClose, onSaved }) {
  const puedeSalida = (tipo) => permissions?.includes(tipo === 'caja' ? 'caja.registrar_egresos' : 'bancos.registrar_movimientos');
  const puedeEntrada = (tipo) => permissions?.includes(tipo === 'caja' ? 'caja.registrar_ingresos' : 'bancos.registrar_movimientos');
  const origenInicial = puedeSalida('caja') ? 'caja' : 'banco';
  const destinoInicial = puedeEntrada('banco') ? 'banco' : 'caja';
  const [options, setOptions] = useState({ cajas: [], sesiones: [], bancos: [], error: '' });
  const [optionsLoading, setOptionsLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [values, setValues] = useState(() => ({
    origen_tipo: origenInicial, caja_origen_id: '', sesion_caja_origen_id: '', cuenta_bancaria_origen_id: '',
    destino_tipo: destinoInicial, caja_destino_id: '', sesion_caja_destino_id: '', cuenta_bancaria_destino_id: '',
    fecha: fechaHoy(company.zona_horaria), tipo_cambio: '1', importe: '', tipo_cambio_destino: '1', importe_destino: '', descripcion: '', clave_idempotencia: claveOperacion('transferencia'),
  }));

  useEffect(() => {
    let active = true;
    cargarCatalogosOrigen(token, permissions).then((result) => { if (active) setOptions(result); })
      .finally(() => { if (active) setOptionsLoading(false); });
    return () => { active = false; };
  }, [permissions, token]);

  const source = values.origen_tipo === 'caja'
    ? options.cajas.find((item) => String(item.id) === values.caja_origen_id)
    : options.bancos.find((item) => String(item.id) === values.cuenta_bancaria_origen_id);
  const sourceSessions = options.sesiones.filter((item) => String(item.caja_id) === values.caja_origen_id);
  const destinationBoxes = options.cajas;
  const destinationBanks = options.bancos;
  const destination = values.destino_tipo === 'caja'
    ? destinationBoxes.find((item) => String(item.id) === values.caja_destino_id)
    : destinationBanks.find((item) => String(item.id) === values.cuenta_bancaria_destino_id);
  const monedasDistintas = Boolean(source && destination && source.moneda !== destination.moneda);
  const destinationSessions = options.sesiones.filter((item) => String(item.caja_id) === values.caja_destino_id);

  function updateOriginType(tipo) {
    setValues((current) => ({ ...current, origen_tipo: tipo, caja_origen_id: '', sesion_caja_origen_id: '', cuenta_bancaria_origen_id: '', caja_destino_id: '', sesion_caja_destino_id: '', cuenta_bancaria_destino_id: '', tipo_cambio: '1', tipo_cambio_destino: '1', importe_destino: '' }));
  }

  function updateDestinationType(tipo) {
    setValues((current) => ({ ...current, destino_tipo: tipo, caja_destino_id: '', sesion_caja_destino_id: '', cuenta_bancaria_destino_id: '', tipo_cambio_destino: '1', importe_destino: '' }));
  }

  async function submit(event) {
    event.preventDefault();
    const importe = dineroEnCentimos(values.importe);
    if (importe === null || importe <= 0n) { setError('El importe debe ser mayor que cero y tener hasta dos decimales.'); return; }
    if (values.descripcion.trim().length > 250) { setError('La descripción no puede superar 250 caracteres.'); return; }
    if (!source || !destination || !decimalPositivo(values.tipo_cambio)) { setError('Selecciona orígenes y destinos e indica un tipo de cambio de origen positivo.'); return; }
    const importeDestino = monedasDistintas ? dineroEnCentimos(values.importe_destino) : importe;
    if (importeDestino === null || importeDestino <= 0n) { setError('El importe recibido debe ser mayor que cero y tener hasta dos decimales.'); return; }
    if (monedasDistintas && !decimalPositivo(values.tipo_cambio_destino)) { setError('Indica un tipo de cambio positivo para la moneda de destino.'); return; }
    if (values.origen_tipo === 'caja' && !sourceSessions.some((item) => String(item.id) === values.sesion_caja_origen_id)) { setError('Selecciona una sesión de caja abierta para el origen.'); return; }
    if (values.destino_tipo === 'caja' && !destinationSessions.some((item) => String(item.id) === values.sesion_caja_destino_id)) { setError('Selecciona una sesión de caja abierta para el destino.'); return; }
    setBusy(true);
    setError('');
    const body = {
      origen_tipo: values.origen_tipo,
      ...(values.origen_tipo === 'caja' ? { caja_origen_id: Number(values.caja_origen_id), sesion_caja_origen_id: Number(values.sesion_caja_origen_id) } : { cuenta_bancaria_origen_id: Number(values.cuenta_bancaria_origen_id) }),
      destino_tipo: values.destino_tipo,
      ...(values.destino_tipo === 'caja' ? { caja_destino_id: Number(values.caja_destino_id), sesion_caja_destino_id: Number(values.sesion_caja_destino_id) } : { cuenta_bancaria_destino_id: Number(values.cuenta_bancaria_destino_id) }),
      fecha: values.fecha, tipo_cambio: values.tipo_cambio, importe: values.importe,
      ...(monedasDistintas ? { tipo_cambio_destino: values.tipo_cambio_destino, importe_destino: values.importe_destino } : {}),
      descripcion: values.descripcion.trim() || null, clave_idempotencia: values.clave_idempotencia,
    };
    try {
      await apiRequest('/tesoreria/transferencias', { token, method: 'POST', body });
      onSaved();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card treasury-modal treasury-operation-modal" role="dialog" aria-modal="true" aria-labelledby="transfer-form-title"><header className="modal-head"><div><span className="eyebrow">TESORERÍA · MOVIMIENTO COMPENSADO</span><h2 id="transfer-form-title">Transferir entre cuentas</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {options.error && <Notice type="error" text={`No se pudieron cargar los orígenes. ${options.error}`} />}
    {error && <Notice type="error" text={error} />}
    {optionsLoading ? <Loading text="Cargando cajas, sesiones y cuentas bancarias…" /> : <form className="treasury-form" onSubmit={submit}>
      <div className="treasury-form-grid">
        <Field label="Tipo de origen" required><select value={values.origen_tipo} onChange={(event) => updateOriginType(event.target.value)}><option value="caja" disabled={!puedeSalida('caja')}>Caja</option><option value="banco" disabled={!puedeSalida('banco')}>Banco</option></select></Field>
        {values.origen_tipo === 'caja' ? <>
          <Field label="Caja de origen" required><select value={values.caja_origen_id} onChange={(event) => { const box = options.cajas.find((item) => String(item.id) === event.target.value); setValues((current) => ({ ...current, caja_origen_id: event.target.value, sesion_caja_origen_id: '', caja_destino_id: '', sesion_caja_destino_id: '', cuenta_bancaria_destino_id: '', tipo_cambio: box?.moneda === company.codigo_moneda ? '1' : '', tipo_cambio_destino: '1', importe_destino: '' })); }} required><option value="">Selecciona una caja</option>{options.cajas.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre} ({item.moneda})</option>)}</select></Field>
          <Field label="Sesión de origen" required><select value={values.sesion_caja_origen_id} onChange={(event) => setValues({ ...values, sesion_caja_origen_id: event.target.value })} required disabled={!values.caja_origen_id}><option value="">Selecciona una sesión abierta</option>{sourceSessions.map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>
        </> : <Field label="Cuenta bancaria de origen" required><select value={values.cuenta_bancaria_origen_id} onChange={(event) => { const bank = options.bancos.find((item) => String(item.id) === event.target.value); setValues((current) => ({ ...current, cuenta_bancaria_origen_id: event.target.value, caja_destino_id: '', sesion_caja_destino_id: '', cuenta_bancaria_destino_id: '', tipo_cambio: bank?.moneda === company.codigo_moneda ? '1' : '', tipo_cambio_destino: '1', importe_destino: '' })); }} required><option value="">Selecciona una cuenta</option>{options.bancos.map((item) => <option key={item.id} value={item.id}>{item.nombre} · {item.moneda}</option>)}</select></Field>}
        <Field label="Tipo de destino" required><select value={values.destino_tipo} onChange={(event) => updateDestinationType(event.target.value)}><option value="caja" disabled={!puedeEntrada('caja')}>Caja</option><option value="banco" disabled={!puedeEntrada('banco')}>Banco</option></select></Field>
        {values.destino_tipo === 'caja' ? <>
          <Field label="Caja de destino" required><select value={values.caja_destino_id} onChange={(event) => { const box = destinationBoxes.find((item) => String(item.id) === event.target.value); setValues((current) => ({ ...current, caja_destino_id: event.target.value, sesion_caja_destino_id: '', tipo_cambio_destino: box?.moneda === company.codigo_moneda ? '1' : '', importe_destino: box?.moneda === source?.moneda ? current.importe : '' })); }} required disabled={!source}><option value="">Selecciona una caja de destino</option>{destinationBoxes.filter((item) => puedeEntrada('caja') && !(values.origen_tipo === 'caja' && String(item.id) === values.caja_origen_id)).map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre} ({item.moneda})</option>)}</select></Field>
          <Field label="Sesión de destino" required><select value={values.sesion_caja_destino_id} onChange={(event) => setValues({ ...values, sesion_caja_destino_id: event.target.value })} required disabled={!values.caja_destino_id}><option value="">Selecciona una sesión abierta</option>{destinationSessions.map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>
        </> : <Field label="Cuenta bancaria de destino" required><select value={values.cuenta_bancaria_destino_id} onChange={(event) => { const bank = destinationBanks.find((item) => String(item.id) === event.target.value); setValues((current) => ({ ...current, cuenta_bancaria_destino_id: event.target.value, tipo_cambio_destino: bank?.moneda === company.codigo_moneda ? '1' : '', importe_destino: bank?.moneda === source?.moneda ? current.importe : '' })); }} required disabled={!source}><option value="">Selecciona una cuenta de destino</option>{destinationBanks.filter((item) => puedeEntrada('banco') && !(values.origen_tipo === 'banco' && String(item.id) === values.cuenta_bancaria_origen_id)).map((item) => <option key={item.id} value={item.id}>{item.nombre} · {item.moneda}</option>)}</select></Field>}
        <Field label="Fecha" required><input type="date" value={values.fecha} onChange={(event) => setValues({ ...values, fecha: event.target.value })} required /></Field>
        <Field label={`Tipo de cambio (${source?.moneda ?? 'moneda origen'} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
        <Field label="Importe" required><input inputMode="decimal" value={values.importe} onChange={(event) => setValues({ ...values, importe: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
        {monedasDistintas && <>
          <Field label={`Tipo de cambio (${destination.moneda} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio_destino} onChange={(event) => setValues({ ...values, tipo_cambio_destino: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
          <Field label={`Importe recibido en ${destination.moneda}`} required><input inputMode="decimal" value={values.importe_destino} onChange={(event) => setValues({ ...values, importe_destino: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
        </>}
        <Field label="Descripción"><input maxLength="250" value={values.descripcion} onChange={(event) => setValues({ ...values, descripcion: event.target.value })} /></Field>
      </div>
      <div className="inline-info">La salida y la entrada registran su moneda y tipo de cambio histórico. Si las monedas difieren, indica el importe recibido; el servidor calcula la diferencia cambiaria. Ambas líneas quedan inmutables y se pueden compensar con una reversión.</div>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose} disabled={busy}>Cancelar</button><button className="primary-button" disabled={busy || !source || !destination}>{busy ? 'Registrando…' : 'Confirmar transferencia'}</button></div>
    </form>}
  </section></div>;
}

function ReversionManualFormulario({ token, company, permissions, record, onClose, onSaved }) {
  const esCaja = record.caja_id !== null;
  const permisoOrigen = esCaja ? (record.tipo === 'ingreso' ? 'caja.registrar_egresos' : 'caja.registrar_ingresos') : 'bancos.registrar_movimientos';
  const [sessions, setSessions] = useState([]);
  const [loading, setLoading] = useState(esCaja);
  const [retrySessions, setRetrySessions] = useState(0);
  const [sessionsError, setSessionsError] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [values, setValues] = useState(() => ({ sesion_caja_id: '', fecha: fechaHoy(company.zona_horaria), tipo_cambio: record.moneda === company.codigo_moneda ? '1' : '', clave_idempotencia: claveOperacion('reversion-manual'), motivo: '' }));

  useEffect(() => {
    if (!esCaja) return undefined;
    let active = true;
    apiRequest(`/sesiones-caja?estado=abierta&caja_id=${record.caja_id}&por_pagina=100`, { token })
      .then((result) => { if (active) setSessions(collectionFrom(result, 'sesiones_caja')); })
      .catch((requestError) => { if (active) setSessionsError(requestError.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [esCaja, record.caja_id, retrySessions, token]);

  function reintentarConsultaSesiones() {
    setLoading(true);
    setSessions([]);
    setSessionsError('');
    setRetrySessions((current) => current + 1);
  }

  async function submit(event) {
    event.preventDefault();
    if (esCaja && (loading || sessionsError)) { setError('Vuelve a consultar las sesiones abiertas antes de revertir el movimiento.'); return; }
    if (!permissions?.includes(permisoOrigen)) { setError('No tienes permiso para revertir este movimiento.'); return; }
    if (values.motivo.trim().length < 5) { setError('El motivo debe tener al menos cinco caracteres.'); return; }
    if (esCaja && !sessions.some((item) => String(item.id) === values.sesion_caja_id)) { setError('Selecciona una sesión abierta de la misma caja.'); return; }
    setBusy(true);
    setError('');
    const body = {
      origen_tipo: esCaja ? 'caja' : 'banco',
      ...(esCaja ? { caja_id: record.caja_id, sesion_caja_id: Number(values.sesion_caja_id) } : { cuenta_bancaria_id: record.cuenta_bancaria_id }),
      fecha: values.fecha, tipo_cambio: values.tipo_cambio, clave_idempotencia: values.clave_idempotencia, motivo: values.motivo.trim(),
    };
    try {
      await apiRequest(`/tesoreria/movimientos/${record.id}/revertir`, { token, method: 'POST', body });
      onSaved();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card treasury-modal" role="dialog" aria-modal="true" aria-labelledby="reverse-manual-title"><header className="modal-head"><div><span className="eyebrow">TESORERÍA · REVERSIÓN COMPENSATORIA</span><h2 id="reverse-manual-title">Revertir movimiento manual #{record.id}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {sessionsError && <Notice type="error" text={`No se pudieron consultar las sesiones abiertas. ${sessionsError}`} onRetry={!loading ? reintentarConsultaSesiones : undefined} />}
    {error && <Notice type="error" text={error} />}
    {loading ? <Loading text="Consultando sesiones abiertas…" /> : <form className="treasury-form" onSubmit={submit}>
      <div className="inline-info">Se generará un movimiento inverso por {record.moneda} {record.importe}. La operación puede ser rechazada si la caja o cuenta ya no tiene saldo suficiente.</div>
      {esCaja && <Field label="Sesión abierta para la misma caja" required><select value={values.sesion_caja_id} onChange={(event) => setValues({ ...values, sesion_caja_id: event.target.value })} required><option value="">Selecciona una sesión</option>{sessions.map((item) => <option key={item.id} value={item.id}>#{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>}
      <div className="treasury-form-grid"><Field label="Fecha" required><input type="date" value={values.fecha} onChange={(event) => setValues({ ...values, fecha: event.target.value })} required /></Field><Field label={`Tipo de cambio (${record.moneda} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field><Field label="Motivo de reversión" required><input minLength="5" maxLength="500" value={values.motivo} onChange={(event) => setValues({ ...values, motivo: event.target.value })} required /></Field></div>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose} disabled={busy}>Cancelar</button><button className="primary-button danger-button" disabled={busy || loading || Boolean(sessionsError) || (esCaja && !values.sesion_caja_id)}>{busy ? 'Revirtiendo…' : 'Confirmar reversión'}</button></div>
    </form>}
  </section></div>;
}

function ReversionTransferenciaFormulario({ token, company, record, onClose, onSaved }) {
  const requiereOrigen = record.caja_destino_id !== null;
  const requiereDestino = record.caja_origen_id !== null;
  const monedaOrigenReversion = record.moneda_destino ?? record.moneda;
  const monedaDestinoReversion = record.moneda;
  const monedasDistintas = monedaOrigenReversion !== monedaDestinoReversion;
  const [sessions, setSessions] = useState([]);
  const [loading, setLoading] = useState(requiereOrigen || requiereDestino);
  const [retrySessions, setRetrySessions] = useState(0);
  const [sessionsError, setSessionsError] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [values, setValues] = useState(() => ({ sesion_caja_origen_id: '', sesion_caja_destino_id: '', fecha: fechaHoy(company.zona_horaria), tipo_cambio: monedaOrigenReversion === company.codigo_moneda ? '1' : '', tipo_cambio_destino: monedaDestinoReversion === company.codigo_moneda ? '1' : '', clave_idempotencia: claveOperacion('reversion-transferencia'), motivo: '' }));

  useEffect(() => {
    if (!requiereOrigen && !requiereDestino) return undefined;
    let active = true;
    apiRequest('/sesiones-caja?estado=abierta&por_pagina=100', { token })
      .then((result) => { if (active) setSessions(collectionFrom(result, 'sesiones_caja')); })
      .catch((requestError) => { if (active) setSessionsError(requestError.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [requiereDestino, requiereOrigen, retrySessions, token]);

  const sessionsForOriginalDestination = sessions.filter((item) => String(item.caja_id) === String(record.caja_destino_id));
  const sessionsForOriginalOrigin = sessions.filter((item) => String(item.caja_id) === String(record.caja_origen_id));

  function reintentarConsultaSesiones() {
    setLoading(true);
    setSessions([]);
    setSessionsError('');
    setRetrySessions((current) => current + 1);
  }

  async function submit(event) {
    event.preventDefault();
    if ((requiereOrigen || requiereDestino) && (loading || sessionsError)) { setError('Vuelve a consultar las sesiones abiertas antes de revertir la transferencia.'); return; }
    if (values.motivo.trim().length < 5) { setError('El motivo debe tener al menos cinco caracteres.'); return; }
    if (!decimalPositivo(values.tipo_cambio)) { setError('Indica un tipo de cambio positivo para el origen de la reversión.'); return; }
    if (monedasDistintas && !decimalPositivo(values.tipo_cambio_destino)) { setError('Indica un tipo de cambio positivo para el destino de la reversión.'); return; }
    if (requiereOrigen && !sessionsForOriginalDestination.some((item) => String(item.id) === values.sesion_caja_origen_id)) { setError('Selecciona una sesión abierta en la caja de destino original.'); return; }
    if (requiereDestino && !sessionsForOriginalOrigin.some((item) => String(item.id) === values.sesion_caja_destino_id)) { setError('Selecciona una sesión abierta en la caja de origen original.'); return; }
    setBusy(true);
    setError('');
    const body = {
      ...(requiereOrigen ? { sesion_caja_origen_id: Number(values.sesion_caja_origen_id) } : {}),
      ...(requiereDestino ? { sesion_caja_destino_id: Number(values.sesion_caja_destino_id) } : {}),
      fecha: values.fecha, tipo_cambio: values.tipo_cambio,
      ...(monedasDistintas ? { tipo_cambio_destino: values.tipo_cambio_destino } : {}),
      clave_idempotencia: values.clave_idempotencia, motivo: values.motivo.trim(),
    };
    try {
      await apiRequest(`/tesoreria/transferencias/${record.id}/revertir`, { token, method: 'POST', body });
      onSaved();
    } catch (requestError) { setError(requestError.message); }
    finally { setBusy(false); }
  }

  return <div className="modal-backdrop"><section className="modal-card treasury-modal" role="dialog" aria-modal="true" aria-labelledby="reverse-transfer-title"><header className="modal-head"><div><span className="eyebrow">TESORERÍA · REVERSIÓN COMPENSATORIA</span><h2 id="reverse-transfer-title">Revertir transferencia #{record.id}</h2></div><ModalMaximizeButton /><button className="icon-button" onClick={onClose} aria-label="Cerrar">×</button></header>
    {sessionsError && <Notice type="error" text={`No se pudieron consultar las sesiones abiertas. ${sessionsError}`} onRetry={!loading ? reintentarConsultaSesiones : undefined} />}
    {error && <Notice type="error" text={error} />}
    {loading ? <Loading text="Consultando sesiones abiertas…" /> : <form className="treasury-form" onSubmit={submit}>
      <div className="inline-info">La reversión retira {record.moneda_destino ?? record.moneda} {record.importe_destino ?? record.importe} del destino y repone {record.moneda} {record.importe} al origen. Se registra con los tipos de cambio históricos de la fecha de reversión y exige saldo suficiente.</div>
      <div className="treasury-form-grid">
        {requiereOrigen && <Field label="Sesión nueva en la caja de destino original" required><select value={values.sesion_caja_origen_id} onChange={(event) => setValues({ ...values, sesion_caja_origen_id: event.target.value })} required><option value="">Selecciona una sesión</option>{sessionsForOriginalDestination.map((item) => <option key={item.id} value={item.id}>Caja {item.caja?.codigo} · Sesión #{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>}
        {requiereDestino && <Field label="Sesión nueva en la caja de origen original" required><select value={values.sesion_caja_destino_id} onChange={(event) => setValues({ ...values, sesion_caja_destino_id: event.target.value })} required><option value="">Selecciona una sesión</option>{sessionsForOriginalOrigin.map((item) => <option key={item.id} value={item.id}>Caja {item.caja?.codigo} · Sesión #{item.id} · {marcaFecha(item.abierta_at, company.zona_horaria)}</option>)}</select></Field>}
        <Field label="Fecha" required><input type="date" value={values.fecha} onChange={(event) => setValues({ ...values, fecha: event.target.value })} required /></Field>
        <Field label={`Tipo de cambio (${monedaOrigenReversion} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => setValues({ ...values, tipo_cambio: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>
        {monedasDistintas && <Field label={`Tipo de cambio (${monedaDestinoReversion} a ${company.codigo_moneda})`} required><input inputMode="decimal" value={values.tipo_cambio_destino} onChange={(event) => setValues({ ...values, tipo_cambio_destino: event.target.value })} required pattern="^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$" /></Field>}
        <Field label="Motivo de reversión" required><input minLength="5" maxLength="500" value={values.motivo} onChange={(event) => setValues({ ...values, motivo: event.target.value })} required /></Field>
      </div>
      <div className="form-actions"><button type="button" className="secondary-button" onClick={onClose} disabled={busy}>Cancelar</button><button className="primary-button danger-button" disabled={busy || loading || Boolean(sessionsError) || (requiereOrigen && !values.sesion_caja_origen_id) || (requiereDestino && !values.sesion_caja_destino_id)}>{busy ? 'Revirtiendo…' : 'Confirmar reversión'}</button></div>
    </form>}
  </section></div>;
}

export function AntiguedadSaldosPage({ token, company, permissions, onPrepareSettlement }) {
  const puedeConsultarReporte = permissions?.includes('reportes.ver') ?? false;
  const puedeConsultarCobrar = permissions?.includes('cuentas_por_cobrar.ver') ?? false;
  const puedeConsultarPagar = permissions?.includes('cuentas_por_pagar.ver') ?? false;
  const [initialFilters] = useState(() => ({ tipo: puedeConsultarCobrar ? 'cobrar' : 'pagar', fecha_corte: fechaHoy(company.zona_horaria), por_pagina: '50' }));
  const [filters, setFilters] = useState(initialFilters);
  const [appliedFilters, setAppliedFilters] = useState(initialFilters);
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [error, setError] = useState('');
  const [exportError, setExportError] = useState('');
  const requestId = useRef(0);

  const load = useCallback(async (query, page = 1) => {
    if (!query || !puedeConsultarReporte) return;
    const currentRequestId = ++requestId.current;
    const permisoCartera = { cobrar: 'cuentas_por_cobrar.ver', pagar: 'cuentas_por_pagar.ver' }[query.tipo];
    if (!permisoCartera || !permissions?.includes(permisoCartera)) {
      setReport(null);
      setError('No tienes permiso para consultar esta cartera.');
      setLoading(false);
      return;
    }
    const params = new URLSearchParams({ tipo: query.tipo, fecha_corte: query.fecha_corte, pagina: String(page), por_pagina: query.por_pagina });
    setLoading(true);
    setError('');
    setExportError('');
    setReport(null);
    try {
      const result = await apiRequest(`/reportes/antiguedad-saldos?${params.toString()}`, { token });
      if (currentRequestId === requestId.current) setReport(result?.reporte ?? null);
    } catch (requestError) {
      if (currentRequestId === requestId.current) {
        setError(requestError.message);
        setReport(null);
      }
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [permissions, puedeConsultarReporte, token]);

  useEffect(() => {
    // El efecto inicia una petición; los cambios de estado ocurren cuando responde la API.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    if (puedeConsultarReporte) load(initialFilters, 1);
  }, [initialFilters, load, puedeConsultarReporte]);

  function applyFilters(event) {
    event.preventDefault();
    setAppliedFilters({ ...filters });
    if (puedeConsultarReporte) load(filters, 1);
  }

  async function exportar() {
    const filtro = puedeConsultarReporte ? report : filters;
    if (!filtro) return;
    setExporting(true);
    setExportError('');
    try {
      const params = new URLSearchParams({ tipo: filtro.tipo, fecha_corte: filtro.fecha_corte });
      const blob = await apiBlob(`/reportes/antiguedad-saldos/exportar?${params.toString()}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `antiguedad-${filtro.tipo}_${filtro.fecha_corte}.csv`;
      enlace.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (errorExportacion) {
      if (errorExportacion.status !== 401) setExportError(errorExportacion.message);
    } finally {
      setExporting(false);
    }
  }

  const pagination = report?.paginacion ? {
    ...report.paginacion,
    current_page: report.paginacion.pagina,
    last_page: report.paginacion.ultima_pagina,
  } : null;
  const filtroExportacion = puedeConsultarReporte ? report : filters;
  const permisoCartera = filtroExportacion?.tipo === 'pagar' ? 'cuentas_por_pagar.ver' : 'cuentas_por_cobrar.ver';
  const puedeExportar = Boolean(filtroExportacion
    && permissions?.includes('reportes.exportar')
    && permissions?.includes(permisoCartera));
  const tramoLabels = [['no_vencido', 'No vencido'], ['1_30_dias', '1–30 días'], ['31_60_dias', '31–60 días'], ['61_90_dias', '61–90 días'], ['mas_90_dias', 'Más de 90 días']];

  return <><section className="content-page treasury-page aging-page treasury-print-document">
    {report && <div className="print-only treasury-print-banner"><strong>ANTIGÜEDAD DE SALDOS · PÁGINA ACTUAL</strong><p>{report.tipo === 'cobrar' ? 'Cuentas por cobrar' : 'Cuentas por pagar'} · Fecha de corte: {report.fecha_corte}</p><p>Se imprimen {report.filas.length} de {report.paginacion.total} cuotas con saldo · Página {pagination.current_page} de {pagination.last_page}.</p><small>Los totales por moneda cubren la cartera completa al corte. El detalle impreso contiene solo la página visible; descarga CSV para obtener el detalle completo.</small></div>}
    <div className="page-heading print-screen-only"><div><span className="eyebrow">TESORERÍA · CARTERA</span><h1>Antigüedad de saldos</h1><p>Consulta vencimientos de clientes o proveedores al corte seleccionado.</p></div><div className="report-actions">{report && <button className="secondary-button" onClick={() => window.print()} disabled={loading}>Imprimir página actual</button>}{puedeExportar && <button className="secondary-button" onClick={exportar} disabled={loading || exporting}>{exporting ? 'Generando…' : 'Descargar antigüedad CSV'}</button>}{puedeConsultarReporte && <button className="icon-button refresh-button" aria-label="Actualizar reporte" onClick={() => load(appliedFilters, pagination?.current_page ?? 1)} disabled={loading}>↻</button>}</div></div>
    {exportError && <div className="print-screen-only"><Notice type="error" text={exportError} /></div>}
    <form className="treasury-filters aging-filters print-screen-only" onSubmit={applyFilters}>
      <Field label="Cartera"><select value={filters.tipo} onChange={(event) => setFilters({ ...filters, tipo: event.target.value })}>{puedeConsultarCobrar && <option value="cobrar">Cuentas por cobrar</option>}{puedeConsultarPagar && <option value="pagar">Cuentas por pagar</option>}</select></Field>
      <Field label="Fecha de corte"><input type="date" value={filters.fecha_corte} onChange={(event) => setFilters({ ...filters, fecha_corte: event.target.value })} required /></Field>
      {puedeConsultarReporte && <Field label="Filas por página"><select value={filters.por_pagina} onChange={(event) => setFilters({ ...filters, por_pagina: event.target.value })}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></Field>}
      {puedeConsultarReporte && <button className="secondary-button" disabled={loading}>Consultar</button>}
    </form>
    {!puedeConsultarReporte ? <div className="permission-note" role="status"><p>Tu permiso permite descargar el detalle CSV de la cartera seleccionada. La consulta en pantalla requiere el permiso reportes.ver.</p></div>
      : error ? <EmptyState title="No se pudo generar la antigüedad" text={error} onRetry={() => load(appliedFilters, pagination?.current_page ?? 1)} />
      : loading && !report ? <Loading text="Calculando saldos al corte…" />
        : report ? <>
          <div className="aging-report-heading print-screen-only"><strong>{report.tipo === 'cobrar' ? 'Cuentas por cobrar' : 'Cuentas por pagar'}</strong><span>Corte: {report.fecha_corte}</span><span>{report.paginacion.total} cuotas pendientes</span></div>
          <div className="aging-currency-groups">{Object.entries(report.totales_por_moneda ?? {}).map(([currency, totals]) => <article className="aging-currency-card" key={currency}>
            <header><strong>{currency}</strong><span>Total {currency} {monto(totals.total)}</span></header>
            <div className="aging-bucket-grid">{tramoLabels.map(([key, label]) => <div key={key}><small>{label}</small><strong>{monto(totals[key])}</strong></div>)}</div>
          </article>)}</div>
          <div className="table-card"><div className="table-toolbar"><div><strong>{report.paginacion.total} vencimientos con saldo</strong><small>{loading ? 'Actualizando…' : 'Los totales cubren la cartera completa; las filas se paginan.'}</small></div></div>
            {report.filas.length === 0 ? <EmptyState title="No hay cuotas pendientes" text="No se encontraron saldos abiertos con la fecha de corte seleccionada." />
              : <><div className="table-scroll"><table><caption className="sr-only">{report.tipo === 'cobrar' ? 'Cuentas por cobrar' : 'Cuentas por pagar'} por cuota y antigüedad</caption><thead><tr><th>Tercero</th><th>Cuenta</th><th>Cuota</th><th>Emisión</th><th>Vencimiento</th><th>Moneda</th><th>Importe</th><th>Aplicado</th><th>Saldo</th><th>Antigüedad</th></tr></thead><tbody>{report.filas.map((row) => <tr key={`${row.cuenta_id}:${row.cuota_id}`}>
                <td>{row.tercero}</td><td>#{row.cuenta_id}</td><td>#{row.numero_cuota}</td><td>{row.fecha_emision}</td><td>{row.fecha_vencimiento}</td><td>{row.moneda}</td><td>{monto(row.importe)}</td><td>{monto(row.importe_aplicado)}</td><td><strong>{monto(row.saldo_pendiente)}</strong></td><td><span className={`badge ${row.dias_vencidos > 0 ? 'badge-neutral' : 'badge-positive'}`}>{row.tramo_antiguedad.replaceAll('_', ' ')} · {row.dias_vencidos} d</span></td>
              </tr>)}</tbody></table></div><div className="print-screen-only"><Pagination pagination={pagination} loading={loading} onPage={(page) => load(appliedFilters, page)} noun="cuotas" /></div></>}
          </div>
        </>
        : <EmptyState title="Selecciona los filtros" text="Indica cartera y fecha de corte para consultar los saldos." />}
  </section><ProgramacionVencimientos token={token} company={company} permissions={permissions} onPrepareSettlement={onPrepareSettlement} /></>;
}

function ProgramacionVencimientos({ token, company, permissions, onPrepareSettlement }) {
  const puedeConsultarReporte = permissions?.includes('reportes.ver') ?? false;
  const puedeConsultarCobrar = permissions?.includes('cuentas_por_cobrar.ver') ?? false;
  const puedeConsultarPagar = permissions?.includes('cuentas_por_pagar.ver') ?? false;
  const puedeConsultar = puedeConsultarReporte && (puedeConsultarCobrar || puedeConsultarPagar);
  const puedeExportarAlgunaCartera = Boolean(permissions?.includes('reportes.exportar') && (puedeConsultarCobrar || puedeConsultarPagar));
  const visible = puedeConsultar || puedeExportarAlgunaCartera;
  const [filters, setFilters] = useState(() => {
    const desde = fechaHoy(company.zona_horaria);
    return { tipo: puedeConsultarCobrar ? 'cobrar' : 'pagar', desde, hasta: sumarDiasISO(desde, 30), fecha_corte: desde, por_pagina: '50' };
  });
  const rangoFormularioValido = rangoFechasDentroDeLimite(filters.desde, filters.hasta);
  const [appliedFilters, setAppliedFilters] = useState(filters);
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [error, setError] = useState('');
  const requestId = useRef(0);

  const load = useCallback(async (query, page = 1) => {
    if (!query || !puedeConsultar) return;
    const currentRequestId = ++requestId.current;
    const permiso = query.tipo === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver';
    if (!permissions?.includes(permiso)) {
      setReport(null);
      setError('No tienes permiso para consultar esta cartera.');
      setLoading(false);
      return;
    }
    const params = new URLSearchParams({
      tipo: query.tipo,
      desde: query.desde,
      hasta: query.hasta,
      fecha_corte: query.fecha_corte,
      pagina: String(page),
      por_pagina: query.por_pagina,
    });
    setLoading(true);
    setError('');
    setReport(null);
    try {
      const result = await apiRequest(`/reportes/vencimientos?${params.toString()}`, { token });
      if (currentRequestId === requestId.current) setReport(result?.reporte ?? null);
    } catch (requestError) {
      if (currentRequestId === requestId.current) {
        setError(requestError.message);
        setReport(null);
      }
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [permissions, puedeConsultar, token]);

  useEffect(() => {
    // El efecto inicia una consulta al montar el panel; el estado cambia al recibir la respuesta.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    if (puedeConsultar) load(appliedFilters, 1);
  }, [appliedFilters, load, puedeConsultar]);

  function applyFilters(event) {
    event.preventDefault();
    if (!rangoFechasDentroDeLimite(filters.desde, filters.hasta)) return;
    setAppliedFilters({ ...filters });
  }

  async function exportar() {
    const filtrosExportacion = puedeConsultar ? appliedFilters : filters;
    if (!filtrosExportacion || !permissions?.includes('reportes.exportar')
      || !rangoFechasDentroDeLimite(filtrosExportacion.desde, filtrosExportacion.hasta)) return;
    const permiso = filtrosExportacion.tipo === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver';
    if (!permissions?.includes(permiso)) return;
    setExporting(true);
    setError('');
    try {
      const params = new URLSearchParams({
        tipo: filtrosExportacion.tipo,
        desde: filtrosExportacion.desde,
        hasta: filtrosExportacion.hasta,
        fecha_corte: filtrosExportacion.fecha_corte,
      });
      const blob = await apiBlob(`/reportes/vencimientos/exportar?${params.toString()}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `vencimientos-${filtrosExportacion.tipo}_${filtrosExportacion.desde}_${filtrosExportacion.hasta}.csv`;
      enlace.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (requestError) {
      if (requestError.status !== 401) setError(requestError.message);
    } finally {
      setExporting(false);
    }
  }

  if (!visible) return null;

  const pagination = report?.paginacion ? {
    ...report.paginacion,
    current_page: report.paginacion.pagina,
    last_page: report.paginacion.ultima_pagina,
  } : null;
  const filtrosExportacion = puedeConsultar ? appliedFilters : filters;
  const permisoExportacion = filtrosExportacion.tipo === 'cobrar' ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver';
  const puedeExportar = Boolean(permissions?.includes('reportes.exportar') && permissions?.includes(permisoExportacion)
    && rangoFechasDentroDeLimite(filtrosExportacion.desde, filtrosExportacion.hasta));
  const cartera = report?.tipo === 'pagar' ? 'Cuentas por pagar' : 'Cuentas por cobrar';
  const puedePreparar = report?.tipo === 'cobrar'
    ? permissions?.includes('cuentas_por_cobrar.registrar_cobros')
      && ((permissions?.includes('caja.ver') && permissions?.includes('caja.registrar_ingresos'))
        || (permissions?.includes('bancos.ver') && permissions?.includes('bancos.registrar_movimientos')))
    : report?.tipo === 'pagar'
      ? permissions?.includes('cuentas_por_pagar.registrar_pagos')
        && ((permissions?.includes('caja.ver') && permissions?.includes('caja.registrar_egresos'))
          || (permissions?.includes('bancos.ver') && permissions?.includes('bancos.registrar_movimientos')))
      : false;

  function prepararLiquidacion(row) {
    if (!puedePreparar || !onPrepareSettlement || !row?.cuenta_id || !row?.cuota_id || !row?.tercero_id) return;
    onPrepareSettlement({
      tipo: report.tipo,
      empresaId: String(company.id),
      terceroId: String(row.tercero_id),
      cuentaId: String(row.cuenta_id),
      cuotaId: String(row.cuota_id),
      moneda: row.moneda,
      saldoPendiente: String(row.saldo_pendiente),
    });
  }

  return <section className="content-page treasury-page aging-page due-schedule-page treasury-print-document">
    {report && <div className="print-only due-print-banner"><strong>VENCIMIENTOS · PÁGINA ACTUAL</strong><p>{cartera} · Saldo al corte: {report.fecha_corte} · Periodo: {report.periodo.desde} a {report.periodo.hasta}</p><p>Se imprimen {report.filas.length} de {report.paginacion.total} cuotas · Página {pagination.current_page} de {pagination.last_page}.</p><small>Los totales cubren el periodo completo por moneda; el detalle impreso corresponde a la página visible. Descarga CSV para obtener el detalle completo.</small></div>}
    <div className="page-heading print-screen-only"><div><span className="eyebrow">TESORERÍA · PROYECCIÓN</span><h1>Programación de vencimientos</h1><p>Cuotas con saldo pendiente según el cronograma registrado, sin mezclar monedas.</p></div><div className="report-actions">{report && <button className="secondary-button" onClick={() => window.print()} disabled={loading}>Imprimir vencimientos</button>}{puedeExportar && <button className="secondary-button" onClick={exportar} disabled={loading || exporting}>{exporting ? 'Generando…' : 'Descargar CSV completo'}</button>}{report && <button className="icon-button refresh-button" aria-label="Actualizar vencimientos" onClick={() => load(appliedFilters, pagination?.current_page ?? 1)} disabled={loading}>↻</button>}</div></div>
    <form className="treasury-filters aging-filters print-screen-only" onSubmit={applyFilters}>
      <Field label="Tipo de vencimiento"><select value={filters.tipo} onChange={(event) => setFilters({ ...filters, tipo: event.target.value })}>{puedeConsultarCobrar && <option value="cobrar">Cuentas por cobrar</option>}{puedeConsultarPagar && <option value="pagar">Cuentas por pagar</option>}</select></Field>
      <Field label="Desde"><input type="date" value={filters.desde} max={filters.hasta} onChange={(event) => setFilters({ ...filters, desde: event.target.value })} required /></Field>
      <Field label="Hasta"><input type="date" value={filters.hasta} min={filters.desde} onChange={(event) => setFilters({ ...filters, hasta: event.target.value })} required /></Field>
      <Field label="Saldo de cartera al corte"><input type="date" value={filters.fecha_corte} onChange={(event) => setFilters({ ...filters, fecha_corte: event.target.value })} required /></Field>
      {puedeConsultar && <Field label="Vencimientos por página"><select value={filters.por_pagina} onChange={(event) => setFilters({ ...filters, por_pagina: event.target.value })}><option value="25">25</option><option value="50">50</option><option value="100">100</option></select></Field>}
      {!rangoFormularioValido && <p className="form-hint" role="alert">El período no puede superar 366 días calendario. Ajusta las fechas antes de consultar o exportar.</p>}
      {puedeConsultar && <button className="secondary-button" disabled={loading || !rangoFormularioValido}>{loading ? 'Calculando vencimientos…' : 'Aplicar filtros de vencimiento'}</button>}
    </form>
    {!puedeConsultar ? <div className="permission-note print-screen-only" role="status"><p>La consulta de vencimientos en pantalla requiere reportes.ver; la descarga completa requiere reportes.exportar y lectura de la cartera.</p></div>
      : error ? <div className="print-screen-only"><Notice type="error" text={error} onRetry={() => load(appliedFilters, pagination?.current_page ?? 1)} /></div>
      : loading && !report ? <Loading text="Calculando vencimientos abiertos…" />
        : report ? <>
          <div className="due-schedule-heading print-screen-only"><strong>{cartera}</strong><span>Saldo al corte: {report.fecha_corte}</span><span>Periodo: {report.periodo.desde} a {report.periodo.hasta}</span><span>{report.paginacion.total} cuotas pendientes</span></div>
          <div className="due-currency-groups">{Object.entries(report.totales_por_moneda ?? {}).map(([currency, totals]) => <article className="due-currency-card" key={currency}><header><strong>{currency}</strong><span>{currency} {monto(totals.saldo_pendiente)}</span></header><small>{totals.cantidad_cuotas} cuotas abiertas en el periodo</small></article>)}</div>
          {report.totales_por_vencimiento?.length > 0 && <div className="table-card due-date-summary"><div className="table-toolbar"><div><strong>Totales por fecha y moneda</strong><small>Importes agregados por vencimiento.</small></div></div><div className="table-scroll"><table><caption className="sr-only">Totales por fecha de vencimiento y moneda</caption><thead><tr><th>Vencimiento</th><th>Moneda</th><th>Cuotas</th><th>Saldo pendiente</th></tr></thead><tbody>{report.totales_por_vencimiento.map((row) => <tr key={`${row.fecha_vencimiento}:${row.moneda}`}><td>{row.fecha_vencimiento}</td><td>{row.moneda}</td><td>{row.cantidad_cuotas}</td><td><strong>{monto(row.saldo_pendiente)}</strong></td></tr>)}</tbody></table></div></div>}
          <div className="table-card"><div className="table-toolbar"><div><strong>{report.paginacion.total} cuotas con saldo</strong><small>{loading ? 'Actualizando…' : 'El detalle se pagina; la exportación contiene todas las filas del periodo.'}</small></div></div>
            {report.filas.length === 0 ? <EmptyState title="No hay vencimientos abiertos en el periodo" text="No se encontraron cuotas con saldo para la cartera, corte y rango seleccionados." />
              : <><div className="table-scroll"><table><caption className="sr-only">Cuotas pendientes por vencimiento</caption><thead><tr><th>{report.tipo === 'cobrar' ? 'Cliente' : 'Proveedor'}</th><th>Cuenta</th><th>Cuota</th><th>Emisión</th><th>Vencimiento</th><th>Moneda</th><th>Importe</th><th>Aplicado</th><th>Saldo pendiente</th>{puedePreparar && <th>Acción</th>}</tr></thead><tbody>{report.filas.map((row) => <tr key={`${row.cuenta_id}:${row.cuota_id}`}><td>{row.tercero}</td><td>#{row.cuenta_id}</td><td>#{row.numero_cuota}</td><td>{row.fecha_emision}</td><td>{row.fecha_vencimiento}</td><td>{row.moneda}</td><td>{monto(row.importe)}</td><td>{monto(row.importe_aplicado)}</td><td><strong>{monto(row.saldo_pendiente)}</strong></td>{puedePreparar && <td className="print-screen-only"><button type="button" className="action-link" aria-label={`Preparar ${report.tipo === 'cobrar' ? 'cobro' : 'pago'} para ${row.tercero}, cuenta ${row.cuenta_id}, cuota ${row.numero_cuota}`} onClick={() => prepararLiquidacion(row)}>Preparar {report.tipo === 'cobrar' ? 'cobro' : 'pago'}</button></td>}</tr>)}</tbody></table></div><div className="print-screen-only"><Pagination pagination={pagination} loading={loading} onPage={(page) => load(appliedFilters, page)} noun="cuotas" /></div></>}
          </div>
        </>
        : <EmptyState title="Consulta los vencimientos" text="Selecciona cartera, periodo y fecha de corte para calcular cuotas pendientes." />}
  </section>;
}

function Field({ label, required, children, error = null }) {
  if (!error) {
    return <label className="form-field"><span>{label}{required && <b> *</b>}</span>{children}</label>;
  }

  const errorId = error ? idErrorCampo(error.campo) : null;
  const inputId = errorId ? `${errorId}-input` : undefined;
  const control = error
    ? cloneElement(children, { id: inputId, 'aria-invalid': true, 'aria-describedby': errorId })
    : children;

  return <div className="form-field">
    <span><label htmlFor={inputId}>{label}{required && <b> *</b>}</label></span>
    {control}
    <span className="field-validation-error" id={errorId}>{error.mensaje}</span>
  </div>;
}

function Notice({ type, text, onRetry }) {
  return <div role={type === 'error' ? 'alert' : 'status'} aria-live={type === 'error' ? 'assertive' : 'polite'} aria-atomic="true" className={`notice ${type === 'success' ? 'success' : 'error'}`}><span>{type === 'success' ? '✓' : '!'}</span><p>{text}</p>{onRetry && <button className="text-button" onClick={onRetry}>Reintentar</button>}</div>;
}

function Loading({ text }) {
  return <div className="table-loading"><span className="spinner" /> {text}</div>;
}

function EmptyState({ title, text, onRetry }) {
  return <div className={`empty-state ${onRetry ? 'error-state' : ''}`}><span>{onRetry ? '!' : '⌕'}</span><strong>{title}</strong><p>{text}</p>{onRetry && <button className="secondary-button" onClick={onRetry}>Reintentar</button>}</div>;
}

function Pagination({ pagination, loading, onPage, noun }) {
  if (!pagination || pagination.last_page <= 1) return null;
  return <div className="table-pagination"><button className="secondary-button" disabled={loading || pagination.current_page <= 1} onClick={() => onPage(pagination.current_page - 1)}>Anterior</button><span>Página {pagination.current_page} de {pagination.last_page} · {pagination.total} {noun}</span><button className="secondary-button" disabled={loading || pagination.current_page >= pagination.last_page} onClick={() => onPage(pagination.current_page + 1)}>Siguiente</button></div>;
}

function DetailValue({ label, value }) {
  return <div className="treasury-detail-value"><small>{label}</small><strong>{value ?? '—'}</strong></div>;
}

function partyLabel(esCobro) {
  return esCobro ? 'Cliente' : 'Proveedor';
}

function puedeRevertirLiquidacion(tipo, operacion, permissions) {
  if (!Array.isArray(permissions) || operacion.reversion) return false;
  const permisoOperacion = tipo === 'cobro' ? 'cuentas_por_cobrar.anular_cobros' : 'cuentas_por_pagar.registrar_pagos';
  const permisoOrigen = operacion.caja_id !== null ? 'caja.anular_movimientos' : 'bancos.registrar_movimientos';
  return permissions.includes(permisoOperacion) && permissions.includes(permisoOrigen);
}

function documentoCuenta(cuenta) {
  const facturaProveedor = [cuenta?.factura_proveedor?.documento_tipo, cuenta?.factura_proveedor?.documento_serie, cuenta?.factura_proveedor?.documento_numero].filter(Boolean).join('-');
  return cuenta?.documento?.numero || facturaProveedor || `Cuenta ${cuenta?.id ?? '—'}`;
}

function fecha(value, zonaHoraria) {
  return marcaFecha(value, zonaHoraria);
}
