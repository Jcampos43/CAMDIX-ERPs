import { useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import { useAccessibleDialogs } from './useAccessibleDialogs.js';
import SuscripcionesPlataformaPanel from './SuscripcionesPlataformaPanel.jsx';
import './plataforma.css';

const tokenAlmacenado = () => sessionStorage.getItem('camdix_plataforma_token');
const fechaAuditoriaUtc = (valor) => valor
  ? `${new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' }).format(new Date(valor))} UTC`
  : '—';

export default function PlataformaApp() {
  useAccessibleDialogs();
  const [token, setToken] = useState(tokenAlmacenado);
  const [administrador, setAdministrador] = useState(null);
  const [credenciales, setCredenciales] = useState({ email: '', password: '' });
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');
  const [empresas, setEmpresas] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [busqueda, setBusqueda] = useState('');
  const [filtroActivo, setFiltroActivo] = useState('');
  const [consulta, setConsulta] = useState({ buscar: '', activo: '' });
  const [pagina, setPagina] = useState(1);
  const [revisionLista, setRevisionLista] = useState(0);
  const [claveListaCompletada, setClaveListaCompletada] = useState('');
  const [procesando, setProcesando] = useState(false);
  const [objetivoEstado, setObjetivoEstado] = useState(null);
  const [motivo, setMotivo] = useState('');
  const [vista, setVista] = useState('empresas');
  const [auditorias, setAuditorias] = useState([]);
  const [paginacionAuditorias, setPaginacionAuditorias] = useState(null);
  const [filtrosAuditoria, setFiltrosAuditoria] = useState({ empresa_id: '', accion: '', desde: '', hasta: '' });
  const [consultaAuditoria, setConsultaAuditoria] = useState({ empresa_id: '', accion: '', desde: '', hasta: '' });
  const [cargandoAuditorias, setCargandoAuditorias] = useState(false);
  const [sesiones, setSesiones] = useState([]);
  const [paginacionSesiones, setPaginacionSesiones] = useState(null);
  const [cargandoSesiones, setCargandoSesiones] = useState(false);
  const [objetivoSesion, setObjetivoSesion] = useState(null);
  const [confirmarCerrarOtrasSesiones, setConfirmarCerrarOtrasSesiones] = useState(false);
  const solicitudAuditoria = useRef(0);
  const solicitudSesiones = useRef(0);
  const claveLista = token ? `${token}:${pagina}:${consulta.buscar}:${consulta.activo}:${revisionLista}` : '';
  const cargando = Boolean(token && claveLista !== claveListaCompletada);

  useEffect(() => {
    const cerrarPorExpiracion = () => {
      solicitudAuditoria.current += 1;
      solicitudSesiones.current += 1;
      sessionStorage.removeItem('camdix_plataforma_token');
      setToken(null);
      setAdministrador(null);
      setEmpresas([]);
      setSesiones([]);
      setPaginacionSesiones(null);
      setError('La sesión de plataforma expiró. Inicia sesión nuevamente.');
    };

    window.addEventListener('camdix:plataforma:unauthorized', cerrarPorExpiracion);
    return () => window.removeEventListener('camdix:plataforma:unauthorized', cerrarPorExpiracion);
  }, []);

  useEffect(() => {
    if (!token) return undefined;

    let vigente = true;
    apiRequest('/plataforma/auth/me', { token, session: 'plataforma' })
      .then((respuesta) => { if (vigente) setAdministrador(respuesta.administrador); })
      .catch((fallo) => { if (vigente) setError(fallo.message); });

    return () => { vigente = false; };
  }, [token]);

  useEffect(() => {
    if (!token) return undefined;

    let vigente = true;
    const parametros = new URLSearchParams({ page: String(pagina), por_pagina: '25' });
    if (consulta.buscar) parametros.set('buscar', consulta.buscar);
    if (consulta.activo !== '') parametros.set('activo', consulta.activo);
    apiRequest(`/plataforma/empresas?${parametros.toString()}`, { token, session: 'plataforma' })
      .then((respuesta) => {
        if (!vigente) return;
        setEmpresas(collectionFrom(respuesta, 'empresas'));
        setPaginacion(paginationFrom(respuesta, 'empresas'));
        setError('');
      })
      .catch((fallo) => { if (vigente) setError(fallo.message); })
      .finally(() => { if (vigente) setClaveListaCompletada(claveLista); });

    return () => { vigente = false; };
  }, [token, pagina, consulta, claveLista]);

  async function iniciarSesion(evento) {
    evento.preventDefault();
    setError('');
    setProcesando(true);
    try {
      const respuesta = await apiRequest('/plataforma/auth/login', {
        method: 'POST',
        body: { ...credenciales, device_name: 'portal-web' },
        session: 'plataforma',
      });
      sessionStorage.setItem('camdix_plataforma_token', respuesta.token);
      setAdministrador(respuesta.administrador);
      setToken(respuesta.token);
      setCredenciales({ email: '', password: '' });
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function cerrarSesion() {
    setProcesando(true);
    try {
      await apiRequest('/plataforma/auth/logout', { token, method: 'POST', session: 'plataforma' });
    } catch (fallo) {
      if (fallo.status !== 401) setError(fallo.message);
    } finally {
      solicitudAuditoria.current += 1;
      solicitudSesiones.current += 1;
      sessionStorage.removeItem('camdix_plataforma_token');
      setToken(null);
      setAdministrador(null);
      setEmpresas([]);
      setSesiones([]);
      setPaginacionSesiones(null);
      setProcesando(false);
    }
  }

  function buscarEmpresas(evento) {
    evento.preventDefault();
    setPagina(1);
    setConsulta({ buscar: busqueda.trim(), activo: filtroActivo });
  }

  async function guardarEstado(evento) {
    evento.preventDefault();
    if (!objetivoEstado) return;
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/plataforma/empresas/${objetivoEstado.id}/estado`, {
        token,
        method: 'PATCH',
        body: { activo: !objetivoEstado.activo, motivo: motivo.trim() },
        session: 'plataforma',
      });
      setMensaje(respuesta.message);
      setObjetivoEstado(null);
      setMotivo('');
      setRevisionLista((revision) => revision + 1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function mostrarAuditorias(numeroPagina = 1, filtros = consultaAuditoria) {
    const idSolicitud = ++solicitudAuditoria.current;
    setVista('auditoria');
    setCargandoAuditorias(true);
    setError('');
    setAuditorias([]);
    setPaginacionAuditorias(null);
    try {
      const parametros = new URLSearchParams({ por_pagina: '25', page: String(numeroPagina) });
      for (const [campo, valor] of Object.entries(filtros)) {
        if (valor !== '') parametros.set(campo, valor);
      }
      const respuesta = await apiRequest(`/plataforma/auditorias?${parametros.toString()}`, { token, session: 'plataforma' });
      if (idSolicitud !== solicitudAuditoria.current) return;
      setAuditorias(collectionFrom(respuesta, 'auditorias'));
      setPaginacionAuditorias(paginationFrom(respuesta, 'auditorias'));
    } catch (fallo) {
      if (idSolicitud === solicitudAuditoria.current) setError(fallo.message);
    } finally {
      if (idSolicitud === solicitudAuditoria.current) setCargandoAuditorias(false);
    }
  }

  async function mostrarSesiones(numeroPagina = 1) {
    const idSolicitud = ++solicitudSesiones.current;
    setVista('sesiones');
    setCargandoSesiones(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/plataforma/auth/sesiones?page=${numeroPagina}`, { token, session: 'plataforma' });
      if (idSolicitud !== solicitudSesiones.current) return;
      setSesiones(collectionFrom(respuesta, 'sesiones'));
      setPaginacionSesiones(paginationFrom(respuesta, 'sesiones'));
    } catch (fallo) {
      if (idSolicitud === solicitudSesiones.current) setError(fallo.message);
    } finally {
      if (idSolicitud === solicitudSesiones.current) setCargandoSesiones(false);
    }
  }

  async function revocarSesion(evento) {
    evento.preventDefault();
    if (!objetivoSesion) return;
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/plataforma/auth/sesiones/${objetivoSesion.id}`, {
        token,
        method: 'DELETE',
        session: 'plataforma',
      });
      setMensaje(respuesta.message);
      setObjetivoSesion(null);
      const paginaActual = paginacionSesiones?.current_page ?? 1;
      await mostrarSesiones(paginaActual);
      if (paginaActual > 1 && sesiones.length <= 1) await mostrarSesiones(paginaActual - 1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function cerrarOtrasSesiones(evento) {
    evento.preventDefault();
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest('/plataforma/auth/sesiones', {
        token,
        method: 'DELETE',
        session: 'plataforma',
      });
      setMensaje(respuesta.message);
      setConfirmarCerrarOtrasSesiones(false);
      await mostrarSesiones(1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  function buscarAuditorias(evento) {
    evento.preventDefault();
    const consultaNueva = Object.fromEntries(Object.entries(filtrosAuditoria).map(([campo, valor]) => [campo, valor.trim()]));
    setConsultaAuditoria(consultaNueva);
    mostrarAuditorias(1, consultaNueva);
  }

  function limpiarFiltrosAuditoria() {
    const vacios = { empresa_id: '', accion: '', desde: '', hasta: '' };
    setFiltrosAuditoria(vacios);
    setConsultaAuditoria(vacios);
    mostrarAuditorias(1, vacios);
  }

  const paginacionVista = vista === 'auditoria' ? paginacionAuditorias : vista === 'sesiones' ? paginacionSesiones : paginacion;
  const cargandoVista = cargando || (vista === 'auditoria' && cargandoAuditorias) || (vista === 'sesiones' && cargandoSesiones);

  if (!token) {
    return (
      <main className="plataforma-login-shell">
        <section className="plataforma-login-card" aria-labelledby="plataforma-login-title">
          <div className="plataforma-mark" aria-hidden="true">C</div>
          <p className="plataforma-eyebrow">CAMDIX · OPERACIONES SAAS</p>
          <h1 id="plataforma-login-title">Administración de plataforma</h1>
          <p className="plataforma-subtitle">Ingresa con una cuenta de operador de plataforma.</p>
          {error && <div className="plataforma-alert error" role="alert">{error}</div>}
          <form className="plataforma-login-form" onSubmit={iniciarSesion}>
            <label>Correo electrónico
              <input type="email" autoComplete="username" required value={credenciales.email} onChange={(evento) => setCredenciales({ ...credenciales, email: evento.target.value })} />
            </label>
            <label>Contraseña
              <input type="password" autoComplete="current-password" required value={credenciales.password} onChange={(evento) => setCredenciales({ ...credenciales, password: evento.target.value })} />
            </label>
            <button className="plataforma-primary" type="submit" disabled={procesando}>{procesando ? 'Validando…' : 'Iniciar sesión'}</button>
          </form>
          <p className="plataforma-login-foot">Acceso exclusivo para operadores autorizados.</p>
        </section>
      </main>
    );
  }

  return (
    <div className="plataforma-shell">
      <a className="skip-link" href="#empresas">Saltar al contenido principal</a>
      <aside className="plataforma-sidebar">
        <a href="/plataforma" className="plataforma-brand"><span className="plataforma-mark">C</span><span>CAMDIX <small>PLATAFORMA</small></span></a>
        <div className="plataforma-nav-label">ADMINISTRACIÓN</div>
        <nav className="plataforma-nav" aria-label="Navegación de plataforma">
          <button type="button" aria-pressed={vista === 'empresas'} className={`plataforma-nav-link ${vista === 'empresas' ? 'active' : ''}`} onClick={() => setVista('empresas')}><span aria-hidden="true">&#9638;</span> Empresas</button>
          <button type="button" aria-pressed={vista === 'suscripciones'} className={`plataforma-nav-link ${vista === 'suscripciones' ? 'active' : ''}`} onClick={() => setVista('suscripciones')}><span aria-hidden="true">&#9672;</span> Planes y suscripciones</button>
          <button type="button" aria-pressed={vista === 'sesiones'} className={`plataforma-nav-link ${vista === 'sesiones' ? 'active' : ''}`} onClick={() => mostrarSesiones(1)}><span aria-hidden="true">&#9673;</span> Sesiones</button>
          <button type="button" aria-pressed={vista === 'auditoria'} className={`plataforma-nav-link ${vista === 'auditoria' ? 'active' : ''}`} onClick={() => mostrarAuditorias(1)}><span aria-hidden="true">&#9687;</span> Auditoría</button>
        </nav>
        <div className="plataforma-sidebar-note"><span className="plataforma-status-dot" /> Consola segura</div>
      </aside>
      <div className="plataforma-main">
        <header className="plataforma-topbar">
          <div><span className="plataforma-breadcrumb">Plataforma <span aria-hidden="true">/</span> {vista === 'auditoria' ? 'Auditoría' : vista === 'sesiones' ? 'Sesiones' : vista === 'suscripciones' ? 'Planes y suscripciones' : 'Empresas'}</span><strong>Consola de administración</strong></div>
          <div className="plataforma-profile"><div className="plataforma-avatar">{administrador?.name?.slice(0, 1)?.toUpperCase() || 'A'}</div><div><strong>{administrador?.name || 'Operador'}</strong><small>{administrador?.email}</small></div><button type="button" onClick={cerrarSesion} disabled={procesando}>Cerrar sesión</button></div>
        </header>
        <main className="plataforma-content" id="empresas" tabIndex={-1}>
          <section className="plataforma-page-heading"><div><p className="plataforma-eyebrow">{vista === 'auditoria' ? 'TRAZABILIDAD DE OPERACIONES' : vista === 'sesiones' ? 'ACCESO DE TU CUENTA' : vista === 'suscripciones' ? 'CONFIGURACIÓN SAAS' : 'GESTIÓN DE CLIENTES SAAS'}</p><h1>{vista === 'auditoria' ? 'Auditoría de plataforma' : vista === 'sesiones' ? 'Sesiones de plataforma' : vista === 'suscripciones' ? 'Planes y suscripciones' : 'Empresas'}</h1><p>{vista === 'auditoria' ? 'Consulta los cambios administrativos con su operador y motivo.' : vista === 'sesiones' ? 'Revisa los dispositivos conectados y revoca los accesos que ya no utilizas.' : vista === 'suscripciones' ? 'Configura precios, límites y periodos; activa o renueva manualmente.' : 'Consulta el estado de las cuentas y administra su disponibilidad.'}</p></div><div className="plataforma-total"><strong>{vista === 'suscripciones' ? '—' : (vista === 'auditoria' ? paginacionAuditorias : vista === 'sesiones' ? paginacionSesiones : paginacion)?.total ?? '—'}</strong><span>{vista === 'auditoria' ? 'eventos auditados' : vista === 'sesiones' ? 'sesiones de plataforma' : vista === 'suscripciones' ? 'administración de planes' : 'empresas registradas'}</span></div></section>
          {error && <div className="plataforma-alert error" role="alert">{error}</div>}
          {mensaje && <div className="plataforma-alert success" role="status">{mensaje}<button type="button" aria-label="Cerrar mensaje" onClick={() => setMensaje('')}>×</button></div>}
          <section className="plataforma-card">
            {vista === 'empresas' && <form className="plataforma-filters" onSubmit={buscarEmpresas}>
              <label className="plataforma-search">Buscar empresa
                <input value={busqueda} onChange={(evento) => setBusqueda(evento.target.value)} placeholder="Razón social o RUC" />
              </label>
              <label>Estado
                <select value={filtroActivo} onChange={(evento) => setFiltroActivo(evento.target.value)}>
                  <option value="">Todos</option><option value="1">Activas</option><option value="0">Suspendidas</option>
                </select>
              </label>
              <button className="plataforma-primary" type="submit">Buscar</button>
              <button className="plataforma-secondary" type="button" onClick={() => { setBusqueda(''); setFiltroActivo(''); setConsulta({ buscar: '', activo: '' }); setPagina(1); }}>Limpiar</button>
            </form>}
            {vista === 'auditoria' && <form className="plataforma-filters" onSubmit={buscarAuditorias}>
              <label>Empresa ID
                <input inputMode="numeric" pattern="[0-9]*" value={filtrosAuditoria.empresa_id} onChange={(evento) => setFiltrosAuditoria({ ...filtrosAuditoria, empresa_id: evento.target.value })} />
              </label>
              <label>Acción
                <select value={filtrosAuditoria.accion} onChange={(evento) => setFiltrosAuditoria({ ...filtrosAuditoria, accion: evento.target.value })}>
                  <option value="">Todas</option><option value="desactivar_empresa">Suspensión</option><option value="activar_empresa">Activación</option>
                </select>
              </label>
              <label>Desde (UTC)
                <input type="date" value={filtrosAuditoria.desde} max={filtrosAuditoria.hasta || undefined} onChange={(evento) => setFiltrosAuditoria({ ...filtrosAuditoria, desde: evento.target.value })} />
              </label>
              <label>Hasta (UTC)
                <input type="date" value={filtrosAuditoria.hasta} min={filtrosAuditoria.desde || undefined} onChange={(evento) => setFiltrosAuditoria({ ...filtrosAuditoria, hasta: evento.target.value })} />
              </label>
              <button className="plataforma-primary" type="submit">Buscar</button>
              <button className="plataforma-secondary" type="button" onClick={limpiarFiltrosAuditoria}>Limpiar</button>
            </form>}
            {vista === 'sesiones' && (paginacionSesiones?.total ?? 0) > 1 && <div className="plataforma-session-actions"><button type="button" className="plataforma-danger" onClick={() => setConfirmarCerrarOtrasSesiones(true)} disabled={procesando || cargandoSesiones}>Cerrar otras sesiones</button></div>}
            {vista === 'suscripciones' ? <SuscripcionesPlataformaPanel token={token} onMessage={setMensaje} /> : <div className="plataforma-table-wrap" aria-busy={cargandoVista}>
              {vista === 'empresas' ? <table className="plataforma-table"><caption className="sr-only">Empresas administradas en el portal de plataforma</caption>
                <thead><tr><th>Empresa</th><th>Documento</th><th>Usuarios</th><th>Sucursales</th><th>Estado</th><th><span className="sr-only">Acciones</span></th></tr></thead>
                <tbody>
                  {cargandoVista && <tr><td className="plataforma-empty" colSpan="6"><span role="status" aria-live="polite">Cargando empresas…</span></td></tr>}
                  {!cargandoVista && empresas.length === 0 && <tr><td className="plataforma-empty" colSpan="6">No se encontraron empresas para estos filtros.</td></tr>}
                  {!cargandoVista && empresas.map((empresa) => (
                    <tr key={empresa.id}>
                      <td><strong>{empresa.nombre_comercial || empresa.razon_social}</strong><small>{empresa.razon_social}</small></td>
                      <td><span className="plataforma-doc-type">{empresa.tipo_documento || 'DOC'}</span>{empresa.numero_documento}</td>
                      <td>{empresa.usuarios_activos_count ?? 0}</td>
                      <td>{empresa.sucursales_count ?? 0}</td>
                      <td><span className={`plataforma-badge ${empresa.activo ? 'is-active' : 'is-paused'}`}><i />{empresa.activo ? 'Activa' : 'Suspendida'}</span></td>
                      <td className="plataforma-row-actions"><button type="button" className={empresa.activo ? 'plataforma-danger-link' : 'plataforma-enable-link'} onClick={() => { setObjetivoEstado(empresa); setMotivo(''); }}>{empresa.activo ? 'Suspender' : 'Activar'}</button></td>
                    </tr>
                  ))}
                </tbody>
              </table> : vista === 'sesiones' ? <table className="plataforma-table"><caption className="sr-only">Sesiones API de operadores de plataforma</caption>
                <thead><tr><th>Dispositivo</th><th>Creada</th><th>Último uso</th><th>Vencimiento</th><th>Estado</th><th><span className="sr-only">Acciones</span></th></tr></thead>
                <tbody>
                  {cargandoSesiones && <tr><td className="plataforma-empty" colSpan="6"><span role="status" aria-live="polite">Cargando sesiones…</span></td></tr>}
                  {!cargandoSesiones && sesiones.length === 0 && <tr><td className="plataforma-empty" colSpan="6">No hay sesiones de plataforma registradas.</td></tr>}
                  {!cargandoSesiones && sesiones.map((sesion) => {
                    const fecha = (valor) => valor ? new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(valor)) : '—';
                    return <tr key={sesion.id}>
                      <td><strong>{sesion.name || 'Dispositivo sin nombre'}</strong></td>
                      <td>{fecha(sesion.created_at)}</td>
                      <td>{fecha(sesion.last_used_at)}</td>
                      <td>{fecha(sesion.expires_at)}</td>
                      <td><span className="plataforma-badge is-active"><i />{sesion.actual ? 'Esta sesión' : 'Otra sesión activa'}</span></td>
                      <td className="plataforma-row-actions">{sesion.actual ? <span>Sesión actual</span> : <button type="button" className="plataforma-danger-link" onClick={() => setObjetivoSesion(sesion)}>Revocar</button>}</td>
                    </tr>;
                  })}
                </tbody>
              </table> : <table className="plataforma-table plataforma-audit-table"><caption className="sr-only">Registro de auditoría de la plataforma</caption>
                <thead><tr><th>Fecha (UTC)</th><th>Empresa</th><th>Operador</th><th>Acción</th><th>Estado</th><th>Motivo</th></tr></thead>
                <tbody>
                  {cargandoAuditorias && <tr><td className="plataforma-empty" colSpan="6"><span role="status" aria-live="polite">Cargando auditoría…</span></td></tr>}
                  {!cargandoAuditorias && auditorias.length === 0 && <tr><td className="plataforma-empty" colSpan="6">No hay eventos de auditoría.</td></tr>}
                  {!cargandoAuditorias && auditorias.map((evento) => (
                    <tr key={evento.id}>
                      <td><time dateTime={evento.created_at}>{fechaAuditoriaUtc(evento.created_at)}</time></td>
                      <td><strong>{evento.empresa?.nombre_comercial || evento.empresa?.razon_social || `Empresa #${evento.empresa_id}`}</strong><small>{evento.empresa?.razon_social}</small></td>
                      <td><strong>{evento.administrador?.name}</strong><small>{evento.administrador?.email}</small></td>
                      <td>{evento.accion === 'desactivar_empresa' ? 'Suspensión' : 'Activación'}</td>
                      <td>{evento.estado_anterior ? 'Activa' : 'Suspendida'} → {evento.estado_nuevo ? 'Activa' : 'Suspendida'}</td>
                      <td className="plataforma-audit-reason">{evento.motivo}</td>
                    </tr>
                  ))}
                </tbody>
              </table>}
            </div>}
            {vista !== 'suscripciones' && <footer className="plataforma-pagination"><span>{paginacionVista?.total ? `Página ${paginacionVista.current_page} de ${paginacionVista.last_page} · ${paginacionVista.total} ${vista === 'auditoria' ? 'eventos' : vista === 'sesiones' ? 'sesiones' : 'empresas'}` : 'Sin resultados'}</span><div><button type="button" disabled={!paginacionVista || paginacionVista.current_page <= 1 || cargandoVista} onClick={() => vista === 'auditoria' ? mostrarAuditorias(paginacionVista.current_page - 1) : vista === 'sesiones' ? mostrarSesiones(paginacionVista.current_page - 1) : setPagina((valor) => Math.max(1, valor - 1))}>Anterior</button><button type="button" disabled={!paginacionVista || paginacionVista.current_page >= paginacionVista.last_page || cargandoVista} onClick={() => vista === 'auditoria' ? mostrarAuditorias(paginacionVista.current_page + 1) : vista === 'sesiones' ? mostrarSesiones(paginacionVista.current_page + 1) : setPagina((valor) => valor + 1)}>Siguiente</button></div></footer>}
          </section>
          {vista === 'empresas' && <p className="plataforma-footnote">Cada cambio de estado requiere motivo y queda registrado en la auditoría de plataforma.</p>}
        </main>
      </div>
      {objetivoEstado && <div className="plataforma-modal-backdrop" role="presentation"><section className="plataforma-modal" role="dialog" aria-modal="true" aria-labelledby="estado-modal-titulo"><button className="plataforma-modal-close" type="button" aria-label="Cerrar" onClick={() => setObjetivoEstado(null)}>×</button><p className="plataforma-eyebrow">ACCIÓN AUDITADA</p><h2 id="estado-modal-titulo">{objetivoEstado.activo ? 'Suspender empresa' : 'Activar empresa'}</h2><p>{objetivoEstado.razon_social}</p><form onSubmit={guardarEstado}><label>Motivo (obligatorio)
        <textarea rows="4" minLength="5" maxLength="500" required value={motivo} onChange={(evento) => setMotivo(evento.target.value)} placeholder="Describe la razón de este cambio" />
      </label><div className="plataforma-modal-actions"><button className="plataforma-secondary" type="button" onClick={() => setObjetivoEstado(null)}>Cancelar</button><button className={objetivoEstado.activo ? 'plataforma-danger' : 'plataforma-primary'} type="submit" disabled={procesando || motivo.trim().length < 5}>{procesando ? 'Guardando…' : objetivoEstado.activo ? 'Confirmar suspensión' : 'Confirmar activación'}</button></div></form></section></div>}
      {objetivoSesion && <div className="plataforma-modal-backdrop" role="presentation"><section className="plataforma-modal" role="dialog" aria-modal="true" aria-labelledby="sesion-modal-titulo"><button className="plataforma-modal-close" type="button" aria-label="Cerrar" onClick={() => setObjetivoSesion(null)}>×</button><p className="plataforma-eyebrow">CONTROL DE ACCESO</p><h2 id="sesion-modal-titulo">Revocar sesión</h2><p>Se cerrará el acceso de <strong>{objetivoSesion.name || 'este dispositivo'}</strong>. Tendrá que iniciar sesión nuevamente para volver a usarlo.</p><form onSubmit={revocarSesion}><div className="plataforma-modal-actions"><button className="plataforma-secondary" type="button" onClick={() => setObjetivoSesion(null)}>Cancelar</button><button className="plataforma-danger" type="submit" disabled={procesando}>{procesando ? 'Revocando…' : 'Confirmar revocación'}</button></div></form></section></div>}
      {confirmarCerrarOtrasSesiones && <div className="plataforma-modal-backdrop" role="presentation"><section className="plataforma-modal" role="dialog" aria-modal="true" aria-labelledby="cerrar-sesiones-modal-titulo"><button className="plataforma-modal-close" type="button" aria-label="Cerrar" onClick={() => setConfirmarCerrarOtrasSesiones(false)}>×</button><p className="plataforma-eyebrow">CONTROL DE ACCESO</p><h2 id="cerrar-sesiones-modal-titulo">Cerrar otras sesiones</h2><p>Se revocarán todas las demás sesiones de plataforma de este operador. La sesión actual seguirá activa y las sesiones empresariales no serán afectadas.</p><form onSubmit={cerrarOtrasSesiones}><div className="plataforma-modal-actions"><button className="plataforma-secondary" type="button" onClick={() => setConfirmarCerrarOtrasSesiones(false)} disabled={procesando}>Cancelar</button><button className="plataforma-danger" type="submit" disabled={procesando}>{procesando ? 'Revocando…' : 'Confirmar cierre'}</button></div></form></section></div>}
    </div>
  );
}
