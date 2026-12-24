import { useEffect, useState } from 'react';
import { apiRequest } from './api.js';
import './invitaciones-empresa.css';

function tokenDeUrl() {
  return new URLSearchParams(window.location.search).get('token') ?? '';
}

export default function InvitacionEmpresaPage({ tokenInicial = tokenDeUrl(), tokenSesion = sessionStorage.getItem('camdix_token') ?? '', onLogin }) {
  const token = tokenInicial;
  const [invitacion, setInvitacion] = useState(null);
  const [nombre, setNombre] = useState('');
  const [password, setPassword] = useState('');
  const [confirmacion, setConfirmacion] = useState('');
  const [error, setError] = useState(token ? '' : 'El enlace de invitación no contiene un token válido.');
  const [mensaje, setMensaje] = useState('');
  const [cargando, setCargando] = useState(Boolean(token));
  const [ocupado, setOcupado] = useState(false);

  useEffect(() => {
    let vigente = true;
    if (!token) {
      return () => { vigente = false; };
    }
    apiRequest(`/invitaciones-empresa/consultar?token=${encodeURIComponent(token)}`)
      .then((respuesta) => { if (vigente) setInvitacion(respuesta.invitacion); })
      .catch((requestError) => { if (vigente) setError(requestError.message); })
      .finally(() => { if (vigente) setCargando(false); });
    return () => { vigente = false; };
  }, [token]);

  async function aceptar(event) {
    event.preventDefault();
    setOcupado(true);
    setError('');
    setMensaje('');
    try {
      if (tokenSesion) {
        await apiRequest('/invitaciones-empresa/aceptar-cuenta', { token: tokenSesion, method: 'POST', body: { token } });
        setMensaje('Invitación aceptada. Ya puedes iniciar sesión o cambiar a la empresa invitante.');
      } else {
        await apiRequest('/invitaciones-empresa/aceptar', { method: 'POST', body: { token, nombre: nombre.trim(), password, password_confirmation: confirmacion } });
        setMensaje('Cuenta creada y membresía aceptada. Inicia sesión para entrar a la empresa.');
      }
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setOcupado(false);
    }
  }

  return <main className="invitacion-empresa-page"><section className="invitacion-empresa-card" aria-busy={cargando || ocupado}>
    <p className="eyebrow">CAMDIX ERP · ACCESO EMPRESARIAL</p>
    <h1>Aceptar invitación</h1>
    {cargando ? <p role="status">Verificando enlace…</p> : invitacion && <><p><strong>{invitacion.empresa.nombre}</strong> te invita con el rol <strong>{invitacion.rol.nombre}</strong>.</p><p className="muted">Enlace dirigido a {invitacion.correo}. Vence {new Date(invitacion.expira_en).toLocaleString()}.</p>{mensaje ? <div className="notice success" role="status">{mensaje}</div> : <form onSubmit={aceptar}>
      {!tokenSesion && <label>Nombre completo<input value={nombre} onChange={(event) => setNombre(event.target.value)} maxLength={160} autoComplete="name" required /></label>}
      {!tokenSesion && <label>Contraseña<input type="password" value={password} onChange={(event) => setPassword(event.target.value)} minLength={12} autoComplete="new-password" required /></label>}
      {!tokenSesion && <label>Confirmar contraseña<input type="password" value={confirmacion} onChange={(event) => setConfirmacion(event.target.value)} minLength={12} autoComplete="new-password" required /></label>}
      {error && <div className="notice error" role="alert">{error}</div>}
      {!tokenSesion && <p className="muted">Si ya tienes una cuenta, inicia sesión con el correo invitado y vuelve a abrir este enlace.</p>}
      {tokenSesion && <p className="muted">La invitación solo se aceptará si la sesión corresponde al correo invitado.</p>}
      <button className="primary-button" type="submit" disabled={ocupado}>{ocupado ? 'Aceptando…' : 'Aceptar invitación'}</button>
      {onLogin && !tokenSesion && <button className="secondary-button" type="button" onClick={() => onLogin(token)}>Ya tengo cuenta: iniciar sesión</button>}
    </form>}</>}
    {!cargando && error && !invitacion && <div className="notice error" role="alert">{error}</div>}
  </section></main>;
}
