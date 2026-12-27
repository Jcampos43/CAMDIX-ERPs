import { useEffect, useRef, useState } from 'react';
import { apiRequest } from './api.js';
import './simulacion-cpe-prueba.css';

function errorLegible(error) {
  const errores = error?.payload?.errors;
  if (errores && typeof errores === 'object') {
    const primero = Object.values(errores).flat().find(Boolean);
    if (primero) return primero;
  }
  return error?.message || 'No se pudo completar la simulación.';
}

function claveTemporal() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
  const bytes = new Uint8Array(16);
  globalThis.crypto.getRandomValues(bytes);
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

function etiquetaEstado(estado) {
  const etiquetas = {
    aceptado_simulado: 'Respuesta aceptada simulada',
    rechazado_simulado: 'Respuesta rechazada simulada',
    reintento_simulado: 'Reintento disponible en simulación',
    pendiente_simulado: 'Trabajo en cola',
    procesando_simulado: 'Procesando simulación local',
    error_simulado: 'Error de simulación; se puede reintentar',
  };
  return etiquetas[estado] || 'Estado sintético';
}

function SimulacionCpePruebaPanelContenido({ documentoId, token, permisos = [], simulacionHabilitada = false }) {
  const [archivo, setArchivo] = useState(null);
  const [simulaciones, setSimulaciones] = useState([]);
  const [cargando, setCargando] = useState(true);
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState('');
  const [aviso, setAviso] = useState('');
  const claveInicialRef = useRef(null);
  const clavesReintentoRef = useRef(new Map());
  const puedeVer = permisos.includes('ventas.documentos_financieros.ver');
  const puedeSimular = permisos.includes('ventas.documentos_financieros.confirmar');
  const base = `/documentos-financieros-venta/${documentoId}/simulaciones-cpe-prueba`;

  async function cargarHistorial() {
    if (!token || !documentoId || !puedeVer || !simulacionHabilitada) return;
    setCargando(true);
    setError('');
    try {
      const resultado = await apiRequest(base, { token });
      setSimulaciones(Array.isArray(resultado?.simulaciones) ? resultado.simulaciones : []);
    } catch (solicitudError) {
      setError(errorLegible(solicitudError));
    } finally {
      setCargando(false);
    }
  }

  useEffect(() => {
    if (!token || !documentoId || !puedeVer || !simulacionHabilitada) return undefined;

    let vigente = true;
    apiRequest(base, { token })
      .then((resultado) => {
        if (vigente) setSimulaciones(Array.isArray(resultado?.simulaciones) ? resultado.simulaciones : []);
      })
      .catch((solicitudError) => {
        if (vigente) setError(errorLegible(solicitudError));
      })
      .finally(() => {
        if (vigente) setCargando(false);
      });

    return () => {
      vigente = false;
    };
  }, [base, documentoId, puedeVer, simulacionHabilitada, token]);

  const tieneTrabajoPendiente = simulaciones.some((simulacion) =>
    ['pendiente_simulado', 'procesando_simulado'].includes(simulacion.estado));

  useEffect(() => {
    if (!token || !documentoId || !puedeVer || !simulacionHabilitada || !tieneTrabajoPendiente) return undefined;

    let vigente = true;
    const temporizador = window.setInterval(() => {
      apiRequest(base, { token })
        .then((resultado) => {
          if (vigente) setSimulaciones(Array.isArray(resultado?.simulaciones) ? resultado.simulaciones : []);
        })
        .catch((solicitudError) => {
          if (vigente) setError(errorLegible(solicitudError));
        });
    }, 2000);

    return () => {
      vigente = false;
      window.clearInterval(temporizador);
    };
  }, [base, documentoId, puedeVer, simulacionHabilitada, tieneTrabajoPendiente, token]);

  async function simular(event) {
    event.preventDefault();
    if (!archivo || enviando || !puedeSimular || !simulacionHabilitada) return;

    const formulario = event.currentTarget;
    claveInicialRef.current ||= claveTemporal();
    const cuerpo = new FormData();
    cuerpo.append('archivo_xml', archivo);
    cuerpo.append('clave_idempotencia', claveInicialRef.current);
    setEnviando(true);
    setError('');
    setAviso('');
    try {
      const resultado = await apiRequest(`${base}/`, { token, method: 'POST', body: cuerpo });
      const simulacion = resultado?.simulacion;
      if (simulacion) {
        setSimulaciones((actuales) => [simulacion, ...actuales.filter((item) => item.id !== simulacion.id)]
          .sort((a, b) => Number(b.version) - Number(a.version)));
      }
      claveInicialRef.current = null;
      setArchivo(null);
      formulario.reset();
      setAviso('Simulación local guardada. No se emitió un comprobante fiscal ni se contactó SUNAT.');
    } catch (solicitudError) {
      setError(errorLegible(solicitudError));
    } finally {
      setEnviando(false);
    }
  }

  async function reintentar(simulacionId) {
    if (enviando || !puedeSimular || !simulacionHabilitada) return;
    const clave = clavesReintentoRef.current.get(simulacionId) || claveTemporal();
    clavesReintentoRef.current.set(simulacionId, clave);
    setEnviando(true);
    setError('');
    setAviso('');
    try {
      const resultado = await apiRequest(`${base}/${simulacionId}/reintentar`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: clave },
      });
      if (resultado?.simulacion) {
        setSimulaciones((actuales) => actuales.map((item) => (item.id === simulacionId ? resultado.simulacion : item)));
      }
      clavesReintentoRef.current.delete(simulacionId);
      setAviso('Intento de simulación registrado. No se contactó un proveedor ni SUNAT.');
    } catch (solicitudError) {
      setError(errorLegible(solicitudError));
    } finally {
      setEnviando(false);
    }
  }

  if (!puedeVer || !simulacionHabilitada) return null;

  return (
    <section className="simulacion-cpe-panel" aria-labelledby="simulacion-cpe-title">
      <div className="simulacion-cpe-alerta" role="note">
        <span className="simulacion-cpe-alerta-etiqueta">SIMULACIÓN · NO FISCAL</span>
        <p>Este módulo genera respuestas sintéticas locales. No crea, firma ni transmite un CPE válido y no produce un CDR SUNAT.</p>
      </div>

      <header className="simulacion-cpe-encabezado">
        <div>
          <h2 id="simulacion-cpe-title">Pruebas de preparación electrónica</h2>
          <p>Se conserva únicamente el hash del XML y metadatos sintéticos. El archivo se procesa en memoria.</p>
        </div>
        <button className="secondary-button" type="button" disabled={cargando || enviando} onClick={() => void cargarHistorial()}>
          Actualizar historial
        </button>
      </header>

      {puedeSimular && (
        <form className="simulacion-cpe-formulario" onSubmit={simular}>
          <label htmlFor={`simulacion-cpe-xml-${documentoId}`}>XML de prueba
            <input
              id={`simulacion-cpe-xml-${documentoId}`}
              type="file"
              accept=".xml,application/xml,text/xml"
              required
              disabled={enviando}
              onChange={(event) => {
                setArchivo(event.target.files?.[0] || null);
                claveInicialRef.current = null;
                setAviso('');
              }}
            />
          </label>
          <button className="primary-button" type="submit" disabled={!archivo || enviando}>
            {enviando ? 'Procesando…' : 'Ejecutar simulación local'}
          </button>
        </form>
      )}

      {error && <p className="simulacion-cpe-mensaje simulacion-cpe-mensaje--error" role="alert">{error}</p>}
      {aviso && <p className="simulacion-cpe-mensaje simulacion-cpe-mensaje--aviso" role="status">{aviso}</p>}
      {cargando && <p className="simulacion-cpe-cargando" role="status">Cargando historial…</p>}

      <div className="simulacion-cpe-historial">
        <h3>Historial de simulaciones</h3>
        {simulaciones.length === 0 && !cargando
          ? <p className="simulacion-cpe-vacio">Todavía no hay simulaciones locales para este documento.</p>
          : simulaciones.map((simulacion) => (
            <article className="simulacion-cpe-registro" key={simulacion.id}>
              <div className="simulacion-cpe-registro-resumen">
                <div>
                  <strong>Versión {simulacion.version}</strong>
                  <span className="simulacion-cpe-estado">{etiquetaEstado(simulacion.estado)}</span>
                </div>
                <span>Intentos: {simulacion.cantidad_intentos}</span>
              </div>
              <p className="simulacion-cpe-referencia">Referencia sintética: {simulacion.referencia_simulada || 'pendiente'}</p>
              <ol className="simulacion-cpe-intentos" aria-label={`Intentos de la versión ${simulacion.version}`}>
                {(simulacion.intentos || []).map((intento) => (
                  <li key={`${simulacion.id}-${intento.numero_intento}`}>
                    <span>Intento {intento.numero_intento}: {etiquetaEstado(intento.estado)}</span>
                    <small>{intento.codigo_simulado} · {intento.mensaje_simulado}</small>
                  </li>
                ))}
              </ol>
              {puedeSimular && ['reintento_simulado', 'error_simulado'].includes(simulacion.estado) && (
                <button className="secondary-button" type="button" disabled={enviando} onClick={() => void reintentar(simulacion.id)}>
                  Reintentar simulación
                </button>
              )}
            </article>
          ))}
      </div>
    </section>
  );
}

export default function SimulacionCpePruebaPanel(props) {
  const clave = `${props.documentoId}:${props.permisos?.join(',') || ''}:${props.simulacionHabilitada ? 'activa' : 'apagada'}`;

  return <SimulacionCpePruebaPanelContenido key={clave} {...props} />;
}
