import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest } from './api.js';
import { fechaISOEnZona } from './fechasEmpresa.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';

function claveSegura() {
  if (!globalThis.crypto?.randomUUID) throw new Error('El navegador no pudo generar una clave segura para esta operacion.');
  return globalThis.crypto.randomUUID();
}

function cantidadValida(value) {
  const text = String(value).trim();
  return /^\d{1,16}(?:\.\d{1,6})?$/.test(text) && /[1-9]/.test(text);
}

function fechaMostrar(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value ?? '')) return '—';
  const [year, month, day] = value.split('-');
  return `${day}/${month}/${year}`;
}

export default function RecepcionesPreliminaresProduccionPanel({ token, company, orden, permissions = [], readOnly = false, onNotice }) {
  const [resultados, setResultados] = useState([]);
  const [resumen, setResumen] = useState(null);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [exportando, setExportando] = useState(false);
  const [errorExportacion, setErrorExportacion] = useState('');
  const [formulario, setFormulario] = useState(false);
  const [cantidad, setCantidad] = useState('');
  const [fecha, setFecha] = useState(() => fechaISOEnZona(new Date(), company?.zona_horaria));
  const [observacion, setObservacion] = useState('');
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [resultadoReversion, setResultadoReversion] = useState(null);
  const [motivoReversion, setMotivoReversion] = useState('');
  const [revirtiendo, setRevirtiendo] = useState(false);
  const [errorReversion, setErrorReversion] = useState('');
  const claveRegistro = useRef(null);
  const claveReversion = useRef(null);
  const solicitud = useRef(0);

  const puedeVer = permissions.includes('fabricacion.ordenes.ver');
  const puedeExportar = puedeVer && permissions.includes('reportes.exportar');
  const puedeRegistrar = !readOnly && permissions.includes('fabricacion.ordenes.registrar_resultados');
  const puedeRevertir = !readOnly && permissions.includes('fabricacion.ordenes.revertir_resultados');

  const cargar = useCallback(async () => {
    if (!puedeVer) return;
    const actual = ++solicitud.current;
    setCargando(true);
    setError('');
    try {
      const response = await apiRequest(`/fabricacion/ordenes/${orden.id}/resultados-preliminares`, { token });
      if (actual !== solicitud.current) return;
      setResultados(Array.isArray(response.resultados) ? response.resultados : []);
      setResumen(response.resumen ?? null);
    } catch (failure) {
      if (actual === solicitud.current) setError(failure.message || 'No se pudieron cargar los resultados preliminares.');
    } finally {
      if (actual === solicitud.current) setCargando(false);
    }
  }, [orden.id, puedeVer, token]);

  async function exportar() {
    setExportando(true);
    setErrorExportacion('');
    try {
      const archivo = await apiBlob(`/fabricacion/ordenes/${orden.id}/resultados-preliminares/exportar`, { token });
      const url = URL.createObjectURL(archivo);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `resultados_preliminares_orden_${orden.id}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (failure) {
      setErrorExportacion(failure.message || 'No se pudo exportar el historial de avances.');
    } finally {
      setExportando(false);
    }
  }

  useEffect(() => {
    const timer = window.setTimeout(() => { void cargar(); }, 0);
    return () => {
      window.clearTimeout(timer);
      solicitud.current += 1;
    };
  }, [cargar]);

  async function registrar(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (!cantidadValida(cantidad)) {
      setErrorFormulario('Indica una cantidad positiva con hasta seis decimales.');
      return;
    }
    if (!fecha) {
      setErrorFormulario('Indica la fecha de produccion.');
      return;
    }
    setGuardando(true);
    try {
      claveRegistro.current ??= claveSegura();
      const response = await apiRequest(`/fabricacion/ordenes/${orden.id}/resultados-preliminares`, {
        token,
        method: 'POST',
        body: {
          cantidad: cantidad.trim(),
          fecha_produccion: fecha,
          ...(observacion.trim() ? { observacion: observacion.trim() } : {}),
          clave_idempotencia: claveRegistro.current,
        },
      });
      claveRegistro.current = null;
      setFormulario(false);
      setCantidad('');
      setObservacion('');
      await cargar();
      onNotice?.({ type: 'success', text: response.message || 'Resultado preliminar registrado.' });
    } catch (failure) {
      setErrorFormulario(failure.message || 'No se pudo registrar el resultado. Puedes reintentar sin cambiar los datos.');
    } finally {
      setGuardando(false);
    }
  }

  async function revertir(event) {
    event.preventDefault();
    setErrorReversion('');
    if (!resultadoReversion || motivoReversion.trim().length < 3) {
      setErrorReversion('Indica un motivo de al menos tres caracteres.');
      return;
    }
    setRevirtiendo(true);
    try {
      claveReversion.current ??= claveSegura();
      const response = await apiRequest(`/fabricacion/ordenes/${orden.id}/resultados-preliminares/${resultadoReversion.id}/revertir`, {
        token,
        method: 'POST',
        body: { motivo: motivoReversion.trim(), clave_idempotencia: claveReversion.current },
      });
      claveReversion.current = null;
      setResultadoReversion(null);
      setMotivoReversion('');
      await cargar();
      onNotice?.({ type: 'success', text: response.message || 'Resultado preliminar revertido.' });
    } catch (failure) {
      setErrorReversion(failure.message || 'No se pudo revertir el resultado. Puedes reintentar sin cambiar los datos.');
    } finally {
      setRevirtiendo(false);
    }
  }

  return <section className="formula-detail-panel formula-reservation-panel" aria-labelledby="resultados-preliminares-title">
    <header className="formula-reservation-heading">
      <div><span className="eyebrow">AVANCE OPERATIVO · ORDEN {orden.codigo}</span><h2 id="resultados-preliminares-title">Resultados preliminares</h2></div>
      <div className="formula-inline-actions">
        {puedeExportar && <button type="button" className="secondary-button" onClick={exportar} disabled={exportando}>{exportando ? 'Preparando CSV...' : 'Exportar CSV'}</button>}
        <button type="button" className="secondary-button" onClick={() => void cargar()} disabled={cargando}>{cargando ? 'Actualizando...' : 'Actualizar'}</button>
        {puedeRegistrar && <button type="button" className="primary-button" onClick={() => { setErrorFormulario(''); setFecha(fechaISOEnZona(new Date(), company?.zona_horaria)); setFormulario(true); }}>Registrar avance</button>}
      </div>
    </header>
    <p className="formula-help">Este registro es informativo y queda pendiente de valorizacion contable. No ingresa producto al almacen, no mueve kardex, no calcula costos ni WIP y no cierra la orden.</p>
    {errorExportacion && <div className="formula-alert" role="alert" aria-live="assertive"><span>{errorExportacion}</span></div>}
    {resumen && <dl className="formula-cost-summary" aria-label="Resumen de produccion preliminar">
      <div><dt>Objetivo</dt><dd>{resumen.objetivo} {orden.version?.unidad_medida?.simbolo ?? ''}</dd></div>
      <div><dt>Avance vigente</dt><dd>{resumen.reportada} {orden.version?.unidad_medida?.simbolo ?? ''}</dd></div>
      <div><dt>Pendiente de reporte</dt><dd>{resumen.pendiente} {orden.version?.unidad_medida?.simbolo ?? ''}</dd></div>
    </dl>}
    {error && <div className="formula-alert" role="alert" aria-live="assertive"><span>{error}</span><button type="button" className="secondary-button" onClick={() => void cargar()}>Reintentar</button></div>}
    {cargando && resultados.length === 0 ? <p className="formula-loading" role="status" aria-live="polite">Consultando resultados preliminares...</p>
      : resultados.length === 0 ? <p className="formula-empty-version">Todavia no hay avances de produccion registrados.</p>
        : <div className="formula-table-scroll"><table className="formula-table" aria-label={`Resultados preliminares de ${orden.codigo}`}><thead><tr><th scope="col">Fecha</th><th scope="col">Cantidad</th><th scope="col">Estado</th><th scope="col">Observacion / motivo de reversion</th><th scope="col">Acciones</th></tr></thead><tbody>
          {resultados.map((resultado) => <tr key={resultado.id}>
            <td data-label="Fecha">{fechaMostrar(resultado.fecha_produccion)}</td>
            <td data-label="Cantidad">{resultado.cantidad} {orden.version?.unidad_medida?.simbolo ?? ''}</td>
            <td data-label="Estado"><span className={`formula-status ${resultado.estado === 'vigente' ? 'is-active' : 'is-inactive'}`}>{resultado.estado}</span></td>
            <td data-label="Observacion / motivo">{resultado.reversion?.motivo || resultado.observacion || '—'}</td>
            <td data-label="Acciones">{puedeRevertir && resultado.estado === 'vigente' && <button type="button" className="secondary-button" onClick={() => { setErrorReversion(''); setMotivoReversion(''); setResultadoReversion(resultado); }}>Revertir registro</button>}</td>
          </tr>)}
        </tbody></table></div>}

    {formulario && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardando) setFormulario(false); }}>
      <section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="resultado-preliminar-title">
        <header><div><span className="eyebrow">ORDEN {orden.codigo}</span><h2 id="resultado-preliminar-title">Registrar avance preliminar</h2></div><ModalMaximizeButton /><button type="button" className="text-button" onClick={() => setFormulario(false)} disabled={guardando}>Cerrar</button></header>
        {errorFormulario && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormulario}</p>}
        <form onSubmit={registrar}>
          <div className="formula-form-grid">
          <label>Cantidad reportada<input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={cantidad} onChange={(event) => setCantidad(event.target.value)} required disabled={guardando} aria-describedby="resultado-preliminar-alcance" /></label>
          <label>Fecha de produccion<input type="date" value={fecha} onChange={(event) => setFecha(event.target.value)} required disabled={guardando} /></label>
          <label>Observacion opcional<textarea rows={3} maxLength={1000} value={observacion} onChange={(event) => setObservacion(event.target.value)} disabled={guardando} /></label>
          </div>
          <p id="resultado-preliminar-alcance" className="formula-help">El servidor limita el acumulado al objetivo. Registrar el avance no es una recepcion de inventario ni una confirmacion contable.</p>
          <footer className="formula-dialog-actions"><button type="button" className="secondary-button" onClick={() => setFormulario(false)} disabled={guardando}>Cancelar</button><button type="submit" className="primary-button" disabled={guardando || !cantidadValida(cantidad) || !fecha}>{guardando ? 'Registrando...' : 'Guardar avance'}</button></footer>
        </form>
      </section>
    </div>}

    {resultadoReversion && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !revirtiendo) setResultadoReversion(null); }}>
      <section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="reversion-resultado-title">
        <header><div><span className="eyebrow">ORDEN {orden.codigo}</span><h2 id="reversion-resultado-title">Revertir avance preliminar</h2></div><ModalMaximizeButton /><button type="button" className="text-button" onClick={() => setResultadoReversion(null)} disabled={revirtiendo}>Cerrar</button></header>
        {errorReversion && <p className="formula-alert" role="alert" aria-live="assertive">{errorReversion}</p>}
        <form onSubmit={revertir}><p>Se conservaran el registro original y el motivo. Esta operacion no modifica inventario ni contabilidad.</p><div className="formula-form-grid"><label>Motivo<textarea rows={4} maxLength={500} value={motivoReversion} onChange={(event) => setMotivoReversion(event.target.value)} required disabled={revirtiendo} /></label></div><footer className="formula-dialog-actions"><button type="button" className="secondary-button" onClick={() => setResultadoReversion(null)} disabled={revirtiendo}>Cancelar</button><button type="submit" className="primary-button" disabled={revirtiendo || motivoReversion.trim().length < 3}>{revirtiendo ? 'Revirtiendo...' : 'Confirmar reversión'}</button></footer></form>
      </section>
    </div>}
  </section>;
}
