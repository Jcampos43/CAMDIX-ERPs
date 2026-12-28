import { useEffect, useState } from 'react';
import { apiRequest } from './api.js';

export default function TipoCambioSunatField({ id, attributes = {}, token, fecha, value, onChange, disabled = false }) {
  const [consulta, setConsulta] = useState(null);
  const [intento, setIntento] = useState(0);
  const claveConsulta = `${token}:${fecha}`;

  useEffect(() => {
    if (!fecha) return undefined;

    const controller = new AbortController();
    apiRequest(`/ventas/tipo-cambio/sunat?fecha=${encodeURIComponent(fecha)}&moneda=USD`, {
      token,
      signal: controller.signal,
    }).then((respuesta) => {
      setConsulta({ clave: claveConsulta, estado: 'ready', resultado: respuesta.tipo_cambio });
    }).catch((requestError) => {
      if (controller.signal.aborted) return;
      setConsulta({
        clave: claveConsulta,
        estado: 'error',
        error: requestError.message || 'No se pudo consultar la tasa oficial.',
      });
    });

    return () => controller.abort();
  }, [claveConsulta, fecha, intento, token]);

  const vigente = consulta?.clave === claveConsulta ? consulta : null;
  const resultado = vigente?.resultado;
  const estado = !fecha ? 'idle' : vigente?.estado ?? 'loading';
  const error = vigente?.error ?? '';

  useEffect(() => {
    if (estado === 'ready' && resultado?.venta && value !== resultado.venta) onChange(resultado.venta);
  }, [estado, onChange, resultado?.venta, value]);

  return <div className="tipo-cambio-sunat">
    <input
      id={id}
      {...attributes}
      aria-label="Tipo de cambio oficial de venta, PEN por USD"
      inputMode="decimal"
      value={estado === 'ready' ? resultado.venta : ''}
      readOnly
      disabled={disabled || estado !== 'ready'}
      required
      aria-busy={estado === 'loading'}
      placeholder={estado === 'loading' ? 'Consultando fuente oficial…' : 'Elige una fecha para consultar'}
    />
    <div className="tipo-cambio-sunat-status" role="status" aria-live="polite">
      {estado === 'loading' && 'Consultando BCRPData · serie del sistema bancario SBS…'}
      {estado === 'ready' && `Fuente: BCRPData · serie SBS · tasa de venta publicada ${resultado.fecha_publicada}${resultado.estado === 'sin_publicacion' ? ` (última publicación anterior a ${resultado.fecha_solicitada})` : ''}.`}
      {estado === 'error' && <>{error} <button type="button" className="action-link tipo-cambio-reintentar" onClick={() => setIntento((actual) => actual + 1)}>Reintentar consulta oficial</button></>}
      {estado === 'idle' && 'Elige una fecha para consultar la publicación oficial.'}
    </div>
  </div>;
}
