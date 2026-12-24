import { useState } from 'react';
import { apiRequest } from './api.js';
import './restablecer-contrasena.css';

export default function RestablecerContrasenaPage({ tokenInicial = '', correoInicial = '' }) {
  const [valores, setValores] = useState({ password: '', password_confirmation: '' });
  const [estado, setEstado] = useState({ cargando: false, error: '', correcto: false });
  const enlaceCompleto = Boolean(tokenInicial && correoInicial);

  async function enviar(event) {
    event.preventDefault();
    if (!enlaceCompleto || estado.cargando) return;
    setEstado({ cargando: true, error: '', correcto: false });
    try {
      await apiRequest('/auth/reset-password', {
        method: 'POST',
        body: {
          token: tokenInicial,
          email: correoInicial,
          ...valores,
        },
      });
      setEstado({ cargando: false, error: '', correcto: true });
      setValores({ password: '', password_confirmation: '' });
    } catch (error) {
      setEstado({ cargando: false, error: error.message, correcto: false });
    }
  }

  return (
    <main className="reset-password-layout">
      <a className="skip-link" href="#reset-password-main">Saltar al formulario</a>
      <section className="reset-password-card" id="reset-password-main" aria-labelledby="reset-password-title" tabIndex={-1}>
        <div className="mobile-brand"><span className="brand-mark">C</span> CAMDIX ERP</div>
        <span className="eyebrow">SEGURIDAD DE LA CUENTA</span>
        <h1 id="reset-password-title">Restablecer contraseña</h1>
        <p>Elige una contraseña nueva de al menos 12 caracteres para proteger tu cuenta.</p>
        {!enlaceCompleto && <div className="notice error" role="alert">El enlace de restablecimiento está incompleto. Solicita uno nuevo desde el inicio de sesión.</div>}
        {estado.error && <div className="notice error" role="alert">{estado.error}</div>}
        {estado.correcto ? <div className="reset-password-success" role="status" aria-live="polite">
          <p>La contraseña se actualizó y se cerraron las sesiones API anteriores.</p>
          <a className="primary-button full-button" href={window.location.pathname}>Volver al inicio de sesión</a>
        </div> : <form className="stack-form" onSubmit={enviar}>
          <label className="form-field" htmlFor="reset-password-new">Nueva contraseña
            <input id="reset-password-new" type="password" autoComplete="new-password" minLength="12" maxLength="255" required value={valores.password} onChange={(event) => setValores((actual) => ({ ...actual, password: event.target.value }))} disabled={!enlaceCompleto || estado.cargando} />
          </label>
          <label className="form-field" htmlFor="reset-password-confirm">Confirmar contraseña
            <input id="reset-password-confirm" type="password" autoComplete="new-password" minLength="12" maxLength="255" required value={valores.password_confirmation} onChange={(event) => setValores((actual) => ({ ...actual, password_confirmation: event.target.value }))} disabled={!enlaceCompleto || estado.cargando} />
          </label>
          <button className="primary-button full-button" type="submit" disabled={!enlaceCompleto || estado.cargando}>
            {estado.cargando ? 'Actualizando…' : 'Actualizar contraseña'} <span aria-hidden="true">→</span>
          </button>
        </form>}
        {!estado.correcto && <p className="auth-toggle"><a href={window.location.pathname}>Volver al inicio de sesión</a></p>}
      </section>
    </main>
  );
}
