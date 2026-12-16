import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import './user-sessions.css';
import './user-password.css';
import './user-password-validation.css';

const fecha = (valor) => valor
  ? new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(valor))
  : '—';

export default function UserSessionsPage({ token, onBack }) {
  const [sesiones, setSesiones] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [cargando, setCargando] = useState(true);
  const [procesando, setProcesando] = useState(false);
  const [error, setError] = useState('');
  const [erroresContrasena, setErroresContrasena] = useState({});
  const [mensaje, setMensaje] = useState('');
  const [objetivo, setObjetivo] = useState(null);
  const [confirmarOtras, setConfirmarOtras] = useState(false);
  const [contrasenas, setContrasenas] = useState({ actual: '', nueva: '', confirmacion: '' });
  const solicitud = useRef(0);

  const cargarSesiones = useCallback(async (numeroPagina = 1) => {
    const id = ++solicitud.current;
    setCargando(true);
    setError('');
    try {
      const resultado = await apiRequest(`/auth/sesiones?page=${numeroPagina}&por_pagina=25`, { token });
      if (id !== solicitud.current) return;
      setSesiones(collectionFrom(resultado, 'sesiones'));
      setPaginacion(paginationFrom(resultado, 'sesiones'));
      setPagina(numeroPagina);
    } catch (fallo) {
      if (id === solicitud.current) setError(fallo.message);
    } finally {
      if (id === solicitud.current) setCargando(false);
    }
  }, [token]);

  useEffect(() => {
    let activa = true;
    queueMicrotask(() => {
      if (activa) cargarSesiones(1);
    });
    return () => {
      activa = false;
      solicitud.current += 1;
    };
  }, [cargarSesiones]);

  async function revocarSesion(evento) {
    evento.preventDefault();
    if (!objetivo || procesando) return;
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/auth/sesiones/${objetivo.id}`, { token, method: 'DELETE' });
      setMensaje(respuesta.message);
      setObjetivo(null);
      const paginaActual = paginacion?.current_page ?? pagina;
      await cargarSesiones(paginaActual);
      if (paginaActual > 1 && sesiones.length === 1) await cargarSesiones(paginaActual - 1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function revocarOtrasSesiones(evento) {
    evento.preventDefault();
    if (procesando) return;
    setProcesando(true);
    setError('');
    try {
      const respuesta = await apiRequest('/auth/sesiones', { token, method: 'DELETE' });
      setMensaje(respuesta.message);
      setConfirmarOtras(false);
      await cargarSesiones(1);
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  async function actualizarContrasena(evento) {
    evento.preventDefault();
    if (procesando) return;
    setProcesando(true);
    setError('');
    setMensaje('');
    setErroresContrasena({});
    try {
      const respuesta = await apiRequest('/auth/password', {
        token,
        method: 'PUT',
        body: {
          contrasena_actual: contrasenas.actual,
          contrasena_nueva: contrasenas.nueva,
          contrasena_nueva_confirmation: contrasenas.confirmacion,
        },
      });
      setContrasenas({ actual: '', nueva: '', confirmacion: '' });
      setMensaje(respuesta.message);
      await cargarSesiones(1);
    } catch (fallo) {
      const camposApi = {
        contrasena_actual: 'contrasena_actual',
        contrasena_nueva: 'contrasena_nueva',
        contrasena_nueva_confirmation: 'contrasena_nueva_confirmation',
      };
      const errores = Object.fromEntries(Object.entries(fallo.payload?.errors ?? {})
        .filter(([campo]) => Object.hasOwn(camposApi, campo))
        .map(([campo, mensajes]) => [campo, Array.isArray(mensajes) ? mensajes[0] : mensajes]));
      setErroresContrasena(errores);
      setError(Object.keys(errores).length ? '' : fallo.message);
    } finally {
      setProcesando(false);
    }
  }

  function actualizarCampoContrasena(campo, campoApi) {
    return (evento) => {
      setContrasenas((actual) => ({ ...actual, [campo]: evento.target.value }));
      setErroresContrasena((actual) => {
        const siguientes = { ...actual };
        delete siguientes[campoApi];
        return siguientes;
      });
      setError('');
    };
  }

  return (
    <section className="user-sessions-page" aria-labelledby="user-sessions-title">
      <header className="page-heading user-sessions-heading">
        <div>
          <span className="eyebrow">SEGURIDAD DE LA CUENTA</span>
          <h1 id="user-sessions-title">Sesiones API</h1>
          <p>Revisa los dispositivos con acceso a tu cuenta y revoca los que ya no reconozcas.</p>
        </div>
        <div className="user-sessions-actions">
          <button className="secondary-button" type="button" onClick={() => cargarSesiones(pagina)} disabled={cargando}>Actualizar</button>
          <button className="secondary-button user-session-danger" type="button" onClick={() => setConfirmarOtras(true)} disabled={cargando || sesiones.every((sesion) => sesion.actual)}>
            Cerrar otras sesiones
          </button>
        </div>
      </header>

      {error && <div className="session-alert session-alert-error" role="alert">{error}</div>}
      {mensaje && <div className="session-alert session-alert-success" role="status">{mensaje}</div>}

      <div className="user-sessions-card">
        <div className="user-sessions-card-heading">
          <div><strong>Dispositivos conectados</strong><small>La sesión actual permanece activa al cerrar las demás.</small></div>
          <span>{paginacion?.total ?? '—'} sesiones</span>
        </div>
        <div className="user-sessions-table-wrap">
          <table className="user-sessions-table">
            <caption className="sr-only">Sesiones API de esta cuenta</caption>
            <thead><tr><th>Dispositivo</th><th>Creada</th><th>Último uso</th><th>Vencimiento</th><th>Estado</th><th><span className="sr-only">Acciones</span></th></tr></thead>
            <tbody>
              {cargando && <tr><td colSpan="6" className="user-sessions-empty" role="status">Cargando sesiones…</td></tr>}
              {!cargando && sesiones.length === 0 && <tr><td colSpan="6" className="user-sessions-empty">No hay sesiones API vigentes.</td></tr>}
              {!cargando && sesiones.map((sesion) => (
                <tr key={sesion.id}>
                  <td><strong>{sesion.name || 'Dispositivo sin nombre'}</strong></td>
                  <td>{fecha(sesion.created_at)}</td>
                  <td>{fecha(sesion.last_used_at)}</td>
                  <td>{fecha(sesion.expires_at)}</td>
                  <td><span className={`user-session-state ${sesion.actual ? 'is-current' : ''}`}>{sesion.actual ? 'Esta sesión' : 'Otra sesión activa'}</span></td>
                  <td>{sesion.actual ? <span>Sesión actual</span> : <button type="button" className="user-session-revoke" onClick={() => setObjetivo(sesion)}>Revocar</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <footer className="user-sessions-pagination">
          <span>{paginacion?.total ? `Página ${paginacion.current_page} de ${paginacion.last_page} · ${paginacion.total} sesiones` : 'Sin resultados'}</span>
          <div>
            <button type="button" className="secondary-button" disabled={!paginacion || paginacion.current_page <= 1 || cargando} onClick={() => cargarSesiones(paginacion.current_page - 1)}>Anterior</button>
            <button type="button" className="secondary-button" disabled={!paginacion || paginacion.current_page >= paginacion.last_page || cargando} onClick={() => cargarSesiones(paginacion.current_page + 1)}>Siguiente</button>
          </div>
        </footer>
      </div>

      <section className="user-password-card" aria-labelledby="user-password-title">
        <div><span className="eyebrow">ACCESO A LA CUENTA</span><h2 id="user-password-title">Cambiar contraseña</h2><p>Se conservará esta sesión y se cerrarán las demás al completar el cambio.</p></div>
        <form className="user-password-form" onSubmit={actualizarContrasena}>
          <div className="form-field"><label htmlFor="contrasena-actual">Contraseña actual</label><input id="contrasena-actual" type="password" autoComplete="current-password" value={contrasenas.actual} onChange={actualizarCampoContrasena('actual', 'contrasena_actual')} aria-invalid={erroresContrasena.contrasena_actual ? 'true' : undefined} aria-describedby={erroresContrasena.contrasena_actual ? 'error-contrasena-actual' : undefined} required />{erroresContrasena.contrasena_actual && <small id="error-contrasena-actual" className="field-validation-error">{erroresContrasena.contrasena_actual}</small>}</div>
          <div className="form-field"><label htmlFor="contrasena-nueva">Nueva contraseña</label><input id="contrasena-nueva" type="password" autoComplete="new-password" minLength="12" maxLength="255" aria-describedby={erroresContrasena.contrasena_nueva ? 'error-contrasena-nueva' : 'contrasena-ayuda'} aria-invalid={erroresContrasena.contrasena_nueva ? 'true' : undefined} value={contrasenas.nueva} onChange={actualizarCampoContrasena('nueva', 'contrasena_nueva')} required />{erroresContrasena.contrasena_nueva ? <small id="error-contrasena-nueva" className="field-validation-error">{erroresContrasena.contrasena_nueva}</small> : <small id="contrasena-ayuda">Usa al menos 12 caracteres.</small>}</div>
          <div className="form-field"><label htmlFor="contrasena-confirmacion">Confirma la nueva contraseña</label><input id="contrasena-confirmacion" type="password" autoComplete="new-password" minLength="12" maxLength="255" value={contrasenas.confirmacion} onChange={actualizarCampoContrasena('confirmacion', 'contrasena_nueva_confirmation')} aria-invalid={erroresContrasena.contrasena_nueva_confirmation ? 'true' : undefined} aria-describedby={erroresContrasena.contrasena_nueva_confirmation ? 'error-contrasena-confirmacion' : undefined} required />{erroresContrasena.contrasena_nueva_confirmation && <small id="error-contrasena-confirmacion" className="field-validation-error">{erroresContrasena.contrasena_nueva_confirmation}</small>}</div>
          <button className="primary-button" type="submit" disabled={procesando || !contrasenas.actual || !contrasenas.nueva || !contrasenas.confirmacion}>{procesando ? 'Actualizando…' : 'Actualizar contraseña'}</button>
        </form>
      </section>

      {objetivo && <div className="user-session-dialog-backdrop" role="presentation"><section className="user-session-dialog" role="dialog" aria-modal="true" aria-labelledby="revoke-session-title">
        <button className="user-session-dialog-close" type="button" aria-label="Cerrar" onClick={() => setObjetivo(null)}>×</button>
        <span className="eyebrow">CONTROL DE ACCESO</span><h2 id="revoke-session-title">Revocar sesión</h2>
        <p>Se cerrará el acceso de <strong>{objetivo.name || 'este dispositivo'}</strong>. Para volver a utilizarlo será necesario iniciar sesión nuevamente.</p>
        <form onSubmit={revocarSesion}><div className="user-session-dialog-actions"><button type="button" className="secondary-button" onClick={() => setObjetivo(null)} disabled={procesando}>Cancelar</button><button type="submit" className="secondary-button user-session-danger" disabled={procesando}>{procesando ? 'Revocando…' : 'Confirmar revocación'}</button></div></form>
      </section></div>}

      {confirmarOtras && <div className="user-session-dialog-backdrop" role="presentation"><section className="user-session-dialog" role="dialog" aria-modal="true" aria-labelledby="revoke-other-sessions-title">
        <button className="user-session-dialog-close" type="button" aria-label="Cerrar" onClick={() => setConfirmarOtras(false)}>×</button>
        <span className="eyebrow">CONTROL DE ACCESO</span><h2 id="revoke-other-sessions-title">Cerrar otras sesiones</h2>
        <p>Se revocarán las demás sesiones API de esta cuenta. La sesión actual permanecerá activa.</p>
        <form onSubmit={revocarOtrasSesiones}><div className="user-session-dialog-actions"><button type="button" className="secondary-button" onClick={() => setConfirmarOtras(false)} disabled={procesando}>Cancelar</button><button type="submit" className="secondary-button user-session-danger" disabled={procesando}>{procesando ? 'Revocando…' : 'Confirmar cierre'}</button></div></form>
      </section></div>}

      <button className="text-button user-sessions-back" type="button" onClick={onBack}>← Volver al inicio</button>
    </section>
  );
}
