import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import './letras-financieras.css';

function idempotencyKey() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
  throw new Error('El navegador no pudo generar una clave segura para esta solicitud.');
}

function fechaHoy() {
  const actual = new Date();
  actual.setMinutes(actual.getMinutes() - actual.getTimezoneOffset());
  return actual.toISOString().slice(0, 10);
}

export default function LetrasFinancierasPage({ token, permissions = [], tipo, readOnly = false, onNotice }) {
  const cobrar = tipo === 'cobrar';
  const segmento = cobrar ? 'cobrar' : 'pagar';
  const ruta = cobrar ? 'letras-por-cobrar' : 'letras-por-pagar';
  const permisoVer = cobrar ? 'cuentas_por_cobrar.ver' : 'cuentas_por_pagar.ver';
  const permisoRegistrar = cobrar ? 'cuentas_por_cobrar.registrar_letras' : 'cuentas_por_pagar.registrar_letras';
  const permisoAnular = cobrar ? 'cuentas_por_cobrar.anular_letras' : 'cuentas_por_pagar.anular_letras';
  const [resultado, setResultado] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [filtros, setFiltros] = useState({ numero: '', estado: '' });
  const [filtrosAplicados, setFiltrosAplicados] = useState({ numero: '', estado: '' });
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState('');
  const [cuentas, setCuentas] = useState([]);
  const [paginacionCuentas, setPaginacionCuentas] = useState(null);
  const [paginaCuentas, setPaginaCuentas] = useState(1);
  const [cargandoCuentas, setCargandoCuentas] = useState(false);
  const [cuentaSeleccionada, setCuentaSeleccionada] = useState(null);
  const [cuentaId, setCuentaId] = useState('');
  const [cuotaId, setCuotaId] = useState('');
  const [valores, setValores] = useState({ numero: '', fecha_emision: fechaHoy(), fecha_vencimiento: fechaHoy(), importe: '' });
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [motivoPorLetra, setMotivoPorLetra] = useState({});
  const [transicionando, setTransicionando] = useState(null);
  const request = useRef(0);
  const requestCuentas = useRef(0);
  const idempotencia = useRef(null);
  const letras = collectionFrom(resultado, cobrar ? 'letras_por_cobrar' : 'letras_por_pagar');
  const paginacion = paginationFrom(resultado, cobrar ? 'letras_por_cobrar' : 'letras_por_pagar');
  const puedeVer = permissions.includes(permisoVer);
  const puedeRegistrar = !readOnly && permissions.includes(permisoRegistrar);
  const puedeAnular = !readOnly && permissions.includes(permisoAnular);

  const cargar = useCallback(async () => {
    const actual = ++request.current;
    setCargando(true);
    setError('');
    try {
      const parametros = new URLSearchParams({ page: String(pagina), por_pagina: '25' });
      if (filtrosAplicados.numero.trim()) parametros.set('numero', filtrosAplicados.numero.trim());
      if (filtrosAplicados.estado) parametros.set('estado', filtrosAplicados.estado);
      const response = await apiRequest(`/${ruta}?${parametros}`, { token });
      if (request.current === actual) setResultado(response);
    } catch (cause) {
      if (request.current === actual) {
        setResultado(null);
        setError(cause?.message || 'No se pudieron consultar las letras.');
      }
    } finally {
      if (request.current === actual) setCargando(false);
    }
  }, [filtrosAplicados, pagina, ruta, token]);

  useEffect(() => {
    // La respuesta se identifica por secuencia para descartar solicitudes anteriores.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void cargar();
    return () => { request.current += 1; };
  }, [cargar]);

  const cargarCuentas = useCallback(async (numeroPagina = 1) => {
    const actual = ++requestCuentas.current;
    setCargandoCuentas(true);
    try {
      const response = await apiRequest(`/cuentas-por-${segmento}?page=${numeroPagina}&por_pagina=100`, { token });
      if (requestCuentas.current !== actual) return;
      const clave = cobrar ? 'cuentas_por_cobrar' : 'cuentas_por_pagar';
      setCuentas(collectionFrom(response, clave));
      setPaginacionCuentas(paginationFrom(response, clave));
      setPaginaCuentas(numeroPagina);
    } catch (cause) {
      if (requestCuentas.current === actual) setErrorFormulario(cause?.message || 'No se pudieron consultar las obligaciones abiertas.');
    } finally {
      if (requestCuentas.current === actual) setCargandoCuentas(false);
    }
  }, [cobrar, segmento, token]);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      if (puedeRegistrar) void cargarCuentas();
    }, 0);
    return () => {
      window.clearTimeout(timer);
      requestCuentas.current += 1;
    };
  }, [cargarCuentas, puedeRegistrar]);

  async function elegirCuenta(id) {
    setCuentaId(id);
    setCuentaSeleccionada(null);
    setCuotaId('');
    setValores((actual) => ({ ...actual, importe: '' }));
    idempotencia.current = null;
    if (!id) return;
    setErrorFormulario('');
    try {
      const response = await apiRequest(`/cuentas-por-${segmento}/${id}`, { token });
      setCuentaSeleccionada(response?.[cobrar ? 'cuenta_por_cobrar' : 'cuenta_por_pagar'] ?? null);
    } catch (cause) {
      setErrorFormulario(cause?.message || 'No se pudieron consultar los vencimientos de la obligación.');
    }
  }

  function elegirCuota(id) {
    setCuotaId(id);
    idempotencia.current = null;
    const cuota = cuentaSeleccionada?.cuotas?.find((item) => String(item.id) === String(id));
    setValores((actual) => ({ ...actual, importe: cuota?.saldo_pendiente ?? '' }));
  }

  async function registrar(event) {
    event.preventDefault();
    if (!puedeRegistrar || guardando) return;
    setGuardando(true);
    setErrorFormulario('');
    try {
      idempotencia.current ??= idempotencyKey();
      await apiRequest(`/${ruta}`, {
        token,
        method: 'POST',
        body: { cuota_id: Number(cuotaId), ...valores, clave_idempotencia: idempotencia.current },
      });
      idempotencia.current = null;
      setCuentaId('');
      setCuentaSeleccionada(null);
      setCuotaId('');
      setValores({ numero: '', fecha_emision: fechaHoy(), fecha_vencimiento: fechaHoy(), importe: '' });
      onNotice?.('Letra registrada; no se creó deuda ni movimiento de tesorería.');
      await cargar();
    } catch (cause) {
      setErrorFormulario(cause?.message || 'No se pudo registrar la letra.');
    } finally {
      setGuardando(false);
    }
  }

  async function transicionar(letra, evento) {
    const motivo = (motivoPorLetra[letra.id] || '').trim();
    if (evento === 'anular' && motivo.length < 10) return;
    if (transicionando !== null) return;
    setTransicionando(`${letra.id}:${evento}`);
    try {
      await apiRequest(`/${ruta}/${letra.id}/${evento}`, {
        token,
        method: 'POST',
        body: evento === 'anular' ? { motivo } : {},
      });
      setMotivoPorLetra((actual) => ({ ...actual, [letra.id]: '' }));
      onNotice?.(evento === 'anular' ? 'Letra anulada con trazabilidad.' : `Letra ${evento === 'aceptar' ? 'aceptada' : 'protestada'}.`);
      await cargar();
    } catch (cause) {
      setError(cause?.message || 'No se pudo actualizar el estado de la letra.');
    } finally {
      setTransicionando(null);
    }
  }

  if (!puedeVer) return <section className="page-content"><div className="permission-note" role="alert">No tienes permiso para consultar esta cartera.</div></section>;

  return <section className="page-content letras-page">
    <header className="page-heading"><div><span className="eyebrow">TESORERÍA · {cobrar ? 'CUENTAS POR COBRAR' : 'CUENTAS POR PAGAR'}</span><h1>{cobrar ? 'Letras por cobrar' : 'Letras por pagar'}</h1><p>Documentos asociados a un vencimiento existente. Registrar una letra no duplica obligaciones ni crea movimientos de caja o banco.</p></div></header>

    {puedeRegistrar && <form className="letra-create-form" onSubmit={registrar}>
      <div className="letra-form-heading"><div><h2>Registrar letra</h2><p>Se vincula a una cuota y debe cubrir exactamente su saldo pendiente.</p></div></div>
      {errorFormulario && <p className="letra-error" role="alert">{errorFormulario}</p>}
      <div className="letra-form-grid">
        <label className="form-field" htmlFor="letra-cuenta">{cobrar ? 'Cuenta de cliente' : 'Cuenta de proveedor'}<select id="letra-cuenta" value={cuentaId} disabled={cargandoCuentas || guardando} onChange={(event) => void elegirCuenta(event.target.value)} required><option value="">{cargandoCuentas ? 'Consultando…' : 'Selecciona una cuenta'}</option>{cuentas.map((cuenta) => { const tercero = cobrar ? cuenta.cliente : cuenta.proveedor; return <option key={cuenta.id} value={cuenta.id}>#{cuenta.id} · {tercero?.razon_social || tercero?.nombre_comercial || 'Tercero'} · {cuenta.moneda} {cuenta.saldo_pendiente ?? cuenta.importe_total}</option>; })}</select></label>
        {paginacionCuentas?.last_page > 1 && <div className="letra-account-pages"><button type="button" className="secondary-button" disabled={paginaCuentas <= 1 || cargandoCuentas} onClick={() => void cargarCuentas(paginaCuentas - 1)}>Cuentas anteriores</button><span>Página {paginaCuentas} de {paginacionCuentas.last_page}</span><button type="button" className="secondary-button" disabled={paginaCuentas >= paginacionCuentas.last_page || cargandoCuentas} onClick={() => void cargarCuentas(paginaCuentas + 1)}>Más cuentas</button></div>}
        {cuentaSeleccionada && <label className="form-field" htmlFor="letra-cuota">Vencimiento con saldo<select id="letra-cuota" value={cuotaId} disabled={guardando} onChange={(event) => elegirCuota(event.target.value)} required><option value="">Selecciona un vencimiento</option>{(cuentaSeleccionada.cuotas || []).filter((cuota) => Number(cuota.saldo_pendiente) > 0).map((cuota) => <option key={cuota.id} value={cuota.id}>#{cuota.numero_cuota ?? cuota.id} · vence {cuota.fecha_vencimiento} · pendiente {cuentaSeleccionada.moneda} {cuota.saldo_pendiente}</option>)}</select></label>}
        <label className="form-field" htmlFor="letra-numero">Número<input id="letra-numero" maxLength="50" value={valores.numero} onChange={(event) => { idempotencia.current = null; setValores((actual) => ({ ...actual, numero: event.target.value })); }} required disabled={guardando} /></label>
        <label className="form-field" htmlFor="letra-emision">Fecha de emisión<input id="letra-emision" type="date" value={valores.fecha_emision} onChange={(event) => { idempotencia.current = null; setValores((actual) => ({ ...actual, fecha_emision: event.target.value })); }} required disabled={guardando} /></label>
        <label className="form-field" htmlFor="letra-vencimiento">Fecha de vencimiento<input id="letra-vencimiento" type="date" min={valores.fecha_emision} value={valores.fecha_vencimiento} onChange={(event) => { idempotencia.current = null; setValores((actual) => ({ ...actual, fecha_vencimiento: event.target.value })); }} required disabled={guardando} /></label>
        <label className="form-field" htmlFor="letra-importe">Importe exacto de la cuota<input id="letra-importe" inputMode="decimal" pattern="^(?:0|[1-9][0-9]*)(?:[.][0-9]{1,2})?$" value={valores.importe} onChange={(event) => { idempotencia.current = null; setValores((actual) => ({ ...actual, importe: event.target.value })); }} required disabled={!cuotaId || guardando} /></label>
      </div>
      <div className="letra-actions"><button className="primary-button" type="submit" disabled={guardando || !cuentaId || !cuotaId}>{guardando ? 'Registrando…' : 'Registrar letra'}</button></div>
    </form>}

    <div className="letra-list-heading"><div><h2>Documentos</h2><p>Las cuotas y sus saldos siguen siendo la fuente de deuda.</p></div><form className="letra-filters" onSubmit={(event) => { event.preventDefault(); setPagina(1); setFiltrosAplicados({ ...filtros }); }}><label className="form-field" htmlFor="letra-filtro-numero">Número<input id="letra-filtro-numero" maxLength="50" value={filtros.numero} onChange={(event) => setFiltros((actual) => ({ ...actual, numero: event.target.value }))} /></label><label className="form-field" htmlFor="letra-filtro-estado">Estado<select id="letra-filtro-estado" value={filtros.estado} onChange={(event) => setFiltros((actual) => ({ ...actual, estado: event.target.value }))}><option value="">Todos</option><option value="registrada">Registrada</option><option value="aceptada">Aceptada</option><option value="protestada">Protestada</option><option value="anulada">Anulada</option></select></label><button className="secondary-button" type="submit">Filtrar</button></form></div>
    {error && <p className="letra-error" role="alert">{error} <button className="secondary-button" type="button" onClick={cargar}>Reintentar</button></p>}
    {cargando && <div className="table-loading" role="status">Consultando letras…</div>}
    {!cargando && !error && letras.length === 0 && <div className="empty-state"><strong>No hay letras registradas</strong><p>Registra una letra desde un vencimiento con saldo pendiente.</p></div>}
    {!cargando && letras.length > 0 && <div className="table-scroll"><table className="letra-table"><caption className="sr-only">Letras financieras de la empresa activa</caption><thead><tr><th>Número</th><th>Cuenta / cuota</th><th>Fechas</th><th>Importe</th><th>Saldo de letra</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>{letras.map((letra) => <tr key={letra.id}><td>{letra.numero}<small>Tipo cambio {letra.tipo_cambio}</small></td><td>Cuenta #{letra.cuenta_id} · cuota #{letra.cuota_id}<small>{cobrar ? letra.cuenta?.cliente?.razon_social : letra.cuenta?.proveedor?.razon_social}</small></td><td>Emisión {letra.fecha_emision}<small>Vence {letra.fecha_vencimiento}</small></td><td>{letra.moneda} {letra.importe}<small>Base {letra.importe_moneda_base}</small></td><td>{letra.moneda} {letra.saldo_letra}</td><td>{letra.estado} · {letra.estado_financiero}</td><td><div className="letra-row-actions">{puedeRegistrar && letra.estado === 'registrada' && <button className="text-button" type="button" disabled={Boolean(transicionando)} onClick={() => void transicionar(letra, 'aceptar')}>Aceptar</button>}{puedeRegistrar && ['registrada', 'aceptada'].includes(letra.estado) && <button className="text-button" type="button" disabled={Boolean(transicionando)} onClick={() => void transicionar(letra, 'protestar')}>Protestar</button>}{puedeAnular && letra.estado !== 'anulada' && <><label className="sr-only" htmlFor={`letra-motivo-${letra.id}`}>Motivo para anular letra {letra.numero}</label><input id={`letra-motivo-${letra.id}`} className="letra-cancel-reason" minLength="10" maxLength="500" placeholder="Motivo de anulación" value={motivoPorLetra[letra.id] || ''} onChange={(event) => setMotivoPorLetra((actual) => ({ ...actual, [letra.id]: event.target.value }))} /><button className="text-button danger-text" type="button" disabled={Boolean(transicionando) || (motivoPorLetra[letra.id] || '').trim().length < 10} onClick={() => void transicionar(letra, 'anular')}>{transicionando === `${letra.id}:anular` ? 'Anulando…' : 'Anular'}</button></>}</div></td></tr>)}</tbody></table></div>}
    {paginacion?.last_page > 1 && <nav className="letra-pagination" aria-label="Paginación de letras"><button className="secondary-button" type="button" disabled={pagina <= 1} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button><span>Página {pagina} de {paginacion.last_page}</span><button className="secondary-button" type="button" disabled={pagina >= paginacion.last_page} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></nav>}
  </section>;
}
