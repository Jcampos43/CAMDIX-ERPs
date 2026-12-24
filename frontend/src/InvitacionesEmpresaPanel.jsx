import { useEffect, useState } from 'react';
import { apiRequest, collectionFrom } from './api.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import './invitaciones-empresa.css';

export default function InvitacionesEmpresaPanel({ token, onNotice = () => {} }) {
  const [invitaciones, setInvitaciones] = useState([]);
  const [roles, setRoles] = useState([]);
  const [email, setEmail] = useState('');
  const [rolId, setRolId] = useState('');
  const [cargando, setCargando] = useState(true);
  const [ocupado, setOcupado] = useState(false);
  const [error, setError] = useState('');
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    let vigente = true;
    Promise.all([
      apiRequest('/invitaciones-empresa?por_pagina=50', { token }),
      apiRequest('/roles?por_pagina=100', { token }),
    ])
      .then(([respuesta, catalogo]) => {
        if (!vigente) return;
        setInvitaciones(collectionFrom(respuesta, 'invitaciones'));
        setRoles(collectionFrom(catalogo, 'roles'));
        setError('');
      })
      .catch((requestError) => { if (vigente) setError(requestError.message); })
      .finally(() => { if (vigente) setCargando(false); });

    return () => { vigente = false; };
  }, [token, revision]);

  function actualizar() {
    setCargando(true);
    setRevision((actual) => actual + 1);
  }

  async function invitar(event) {
    event.preventDefault();
    setOcupado(true);
    setError('');
    try {
      await apiRequest('/invitaciones-empresa', {
        token,
        method: 'POST',
        body: { email: email.trim(), rol_id: Number(rolId) },
      });
      setEmail('');
      setRolId('');
      onNotice({ type: 'success', text: 'Invitación enviada. El enlace se remitió al correo indicado y vence en siete días.' });
      actualizar();
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setOcupado(false);
    }
  }

  async function revocar(invitacion) {
    if (!window.confirm(`¿Revocar la invitación dirigida a ${invitacion.email}?`)) return;
    setOcupado(true);
    setError('');
    try {
      await apiRequest(`/invitaciones-empresa/${invitacion.id}`, { token, method: 'DELETE' });
      onNotice({ type: 'success', text: 'Invitación revocada.' });
      actualizar();
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setOcupado(false);
    }
  }

  return <section className="invitaciones-empresa" aria-labelledby="invitaciones-empresa-titulo" aria-busy={cargando || ocupado}>
    <header className="invitaciones-empresa-head">
      <div><p className="eyebrow">ACCESO EMPRESARIAL</p><h2 id="invitaciones-empresa-titulo">Invitaciones</h2><p>El enlace se entrega por correo y se puede usar una sola vez durante siete días.</p></div>
      <button className="secondary-button" type="button" onClick={actualizar} disabled={cargando || ocupado}>Actualizar</button>
    </header>
    {error && <p className="notice error" role="alert">{error}</p>}
    <form className="invitaciones-empresa-form" onSubmit={invitar}>
      <label>Correo electrónico<input type="email" value={email} onChange={(event) => setEmail(event.target.value)} maxLength={255} required /></label>
      <label>Rol inicial<select value={rolId} onChange={(event) => setRolId(event.target.value)} required><option value="">Selecciona un rol</option>{roles.map((rol) => <option key={rol.id} value={rol.id}>{rol.name}</option>)}</select></label>
      <button className="primary-button" type="submit" disabled={ocupado || !email.trim() || !rolId}>{ocupado ? 'Enviando…' : 'Enviar invitación'}</button>
    </form>
    {cargando ? <p className="invitaciones-empresa-empty" role="status">Cargando invitaciones…</p> : invitaciones.length === 0 ? <p className="invitaciones-empresa-empty">No hay invitaciones registradas.</p> : <div className="invitaciones-empresa-table-wrap"><table><caption>Invitaciones de la empresa activa</caption><thead><tr><th scope="col">Correo</th><th scope="col">Rol</th><th scope="col">Vence</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead><tbody>{invitaciones.map((invitacion) => <tr key={invitacion.id}><td>{invitacion.email}</td><td>{invitacion.rol?.nombre}</td><td>{new Date(invitacion.expira_en).toLocaleString()}</td><td>{invitacion.pendiente ? 'Pendiente' : invitacion.aceptada_en ? 'Aceptada' : invitacion.revocada_en ? 'Revocada' : invitacion.rol_disponible === false ? 'Rol eliminado' : 'Vencida'}</td><td>{invitacion.pendiente && <button type="button" className="action-link danger-link" onClick={() => revocar(invitacion)} disabled={ocupado}>Revocar</button>}</td></tr>)}</tbody></table></div>}
  </section>;
}

export function InvitacionEmpresaModal({ open, onClose, children, title = 'Invitación' }) {
  if (!open) return null;
  return <div className="modal-backdrop"><section className="modal-card invitacion-empresa-modal" role="dialog" aria-modal="true" aria-labelledby="invitacion-empresa-modal-titulo"><header className="modal-head"><h2 id="invitacion-empresa-modal-titulo">{title}</h2><ModalMaximizeButton /><button className="icon-button" type="button" aria-label="Cerrar" onClick={onClose}>×</button></header>{children}</section></div>;
}
