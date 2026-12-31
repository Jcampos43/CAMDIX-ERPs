import { useState } from 'react';
import { apiRequest } from './api.js';

export default function ValidacionSunatBetaPanel({ documentoId, token, permissions = [] }) {
  const [archivo, setArchivo] = useState(null);
  const [resultado, setResultado] = useState(null);
  const [error, setError] = useState('');
  const [enviando, setEnviando] = useState(false);
  const puedeValidar = permissions.includes('ventas.documentos_financieros.confirmar');

  async function validar(event) {
    event.preventDefault();
    if (!archivo || enviando || !puedeValidar) return;

    const cuerpo = new FormData();
    cuerpo.append('archivo_xml', archivo);
    setEnviando(true);
    setError('');
    setResultado(null);
    try {
      const respuesta = await apiRequest(`/documentos-financieros-venta/${documentoId}/validacion-sunat-beta`, {
        token,
        method: 'POST',
        body: cuerpo,
      });
      setResultado(respuesta?.validacion_beta ?? null);
    } catch (solicitudError) {
      setError(solicitudError?.message || 'No se pudo consultar SUNAT Beta.');
    } finally {
      setEnviando(false);
    }
  }

  return <section className="sunat-beta-panel" aria-labelledby={`sunat-beta-title-${documentoId}`}>
    <div className="sunat-beta-notice" role="note">
      <strong>SUNAT BETA · servicio oficial de pruebas</strong>
      <p>Envía únicamente XML ficticio al entorno de pruebas. SUNAT Beta revisa la estructura; el resultado no tiene validez tributaria, no se guarda en CAMDIX y no es un CDR fiscal.</p>
    </div>
    <h3 id={`sunat-beta-title-${documentoId}`}>Validar XML en SUNAT Beta</h3>
    {puedeValidar ? <form className="sunat-beta-form" onSubmit={validar}>
      <label className="form-field" htmlFor={`sunat-beta-xml-${documentoId}`}>
        <span>XML UBL de prueba (máximo 5 MB)</span>
        <input
          id={`sunat-beta-xml-${documentoId}`}
          type="file"
          accept=".xml,text/xml,application/xml"
          required
          disabled={enviando}
          onChange={(event) => { setArchivo(event.target.files?.[0] ?? null); setResultado(null); setError(''); }}
        />
      </label>
      <button className="secondary-button" type="submit" disabled={!archivo || enviando}>
        {enviando ? 'Consultando SUNAT Beta…' : 'Enviar XML de prueba'}
      </button>
    </form> : <p>Tu usuario necesita permiso para confirmar documentos financieros para ejecutar esta prueba.</p>}
    {error && <p className="field-validation-error" role="alert">{error}</p>}
    {resultado && <div className="sunat-beta-result" role="status" aria-live="polite">
      <strong>{resultado.resultado === 'aceptado_en_beta' ? 'Respuesta aceptada en Beta' : 'Respuesta de validación Beta'}</strong>
      <span>Código {resultado.codigo_respuesta} · {resultado.descripcion || 'SUNAT Beta no devolvió una descripción.'}</span>
      <small>Prueba Beta · emisión fiscal deshabilitada · XML no persistido · no es CDR fiscal.</small>
    </div>}
  </section>;
}
