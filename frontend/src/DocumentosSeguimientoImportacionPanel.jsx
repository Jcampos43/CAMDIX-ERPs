import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom } from './api.js';
import './documentos-seguimiento-importacion.css';

const TIPOS_DOCUMENTO = [
  ['conocimiento_embarque', 'Conocimiento de embarque'],
  ['factura_comercial', 'Factura comercial'],
  ['lista_empaque', 'Lista de empaque'],
  ['declaracion_aduanera', 'Documento aduanero'],
  ['seguro', 'Seguro'],
  ['certificado_origen', 'Certificado de origen'],
  ['otro', 'Otro'],
];

export default function DocumentosSeguimientoImportacionPanel({ token, embarqueId, puedeGestionar = false, onNotice }) {
  const [lista, setLista] = useState({ embarqueId: null, documentos: [] });
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState('');
  const [tipo, setTipo] = useState('conocimiento_embarque');
  const [subiendo, setSubiendo] = useState(false);
  const [descargando, setDescargando] = useState(null);
  const solicitud = useRef(0);

  const cargar = useCallback(async () => {
    if (!embarqueId) return;
    const actual = ++solicitud.current;
    setCargando(true);
    setError('');
    try {
      const resultado = await apiRequest(`/compras/embarques/${embarqueId}/documentos?por_pagina=100`, { token });
      if (solicitud.current === actual) {
        setLista({ embarqueId, documentos: collectionFrom(resultado, 'documentos_seguimiento_importacion') });
      }
    } catch (cause) {
      if (solicitud.current === actual) {
        setError(cause?.message || 'No se pudieron consultar los documentos del expediente.');
        setLista({ embarqueId, documentos: [] });
      }
    } finally {
      if (solicitud.current === actual) setCargando(false);
    }
  }, [embarqueId, token]);

  useEffect(() => {
    // cargar() inicia la consulta asíncrona y actualiza estado con la respuesta.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void cargar();
    return () => { solicitud.current += 1; };
  }, [cargar]);

  const adjuntar = async (event) => {
    const archivo = event.target.files?.[0];
    event.target.value = '';
    if (!archivo || !embarqueId || !puedeGestionar || subiendo) return;
    const formulario = new FormData();
    formulario.append('tipo_documento', tipo);
    formulario.append('archivo', archivo);
    setSubiendo(true);
    setError('');
    try {
      const resultado = await apiRequest(`/compras/embarques/${embarqueId}/documentos`, {
        token,
        method: 'POST',
        body: formulario,
      });
      onNotice?.(resultado?.message || 'Documento agregado al expediente.');
      await cargar();
    } catch (cause) {
      setError(cause?.message || 'No se pudo adjuntar el documento.');
    } finally {
      setSubiendo(false);
    }
  };

  const descargar = async (documento) => {
    setDescargando(documento.id);
    setError('');
    try {
      const blob = await apiBlob(`/compras/embarques/${embarqueId}/documentos/${documento.id}/descargar`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = documento.nombre_original;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (cause) {
      setError(cause?.message || 'No se pudo descargar el documento.');
    } finally {
      setDescargando(null);
    }
  };

  const documentos = lista.embarqueId === embarqueId ? lista.documentos : [];

  if (!embarqueId) return null;

  return <section className="documentos-seguimiento" aria-labelledby="documentos-seguimiento-titulo">
    <header className="section-heading">
      <div><span className="eyebrow">ARCHIVO PRIVADO</span><h3 id="documentos-seguimiento-titulo">Documentos del expediente</h3><p>Adjuntos operativos del embarque; no validan requisitos aduaneros ni fiscales.</p></div>
      <button type="button" className="secondary-button" onClick={cargar} disabled={cargando}>{cargando ? 'Actualizando…' : 'Actualizar'}</button>
    </header>
    {puedeGestionar && <div className="documentos-seguimiento-form">
      <label htmlFor={`tipo-documento-seguimiento-${embarqueId}`}>Tipo de documento</label>
      <select id={`tipo-documento-seguimiento-${embarqueId}`} value={tipo} onChange={(event) => setTipo(event.target.value)} disabled={subiendo}>
        {TIPOS_DOCUMENTO.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
      </select>
      <label className="secondary-button documentos-seguimiento-adjuntar">
        {subiendo ? 'Adjuntando…' : 'Adjuntar archivo'}
        <input aria-label="Adjuntar documento al expediente" type="file" accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png" onChange={adjuntar} disabled={subiendo} />
      </label>
      <small>PDF, JPG o PNG · máximo 10 MB. Los archivos se conservan privados e inmutables.</small>
    </div>}
    {error && <div className="form-error" role="alert">{error}<button className="secondary-button" type="button" onClick={cargar}>Reintentar consulta</button></div>}
    {cargando && documentos.length === 0 ? <div className="table-loading" role="status">Consultando documentos…</div>
      : documentos.length === 0 ? <p className="empty-state">Sin documentos adjuntos al expediente.</p>
        : <div className="table-scroll"><table>
          <caption className="sr-only">Documentos operativos privados del expediente de importación</caption>
          <thead><tr><th>Tipo</th><th>Documento</th><th>Registrado por</th><th>Fecha</th><th>Acción</th></tr></thead>
          <tbody>{documentos.map((documento) => <tr key={documento.id}>
            <td>{TIPOS_DOCUMENTO.find(([valor]) => valor === documento.tipo_documento)?.[1] ?? 'Otro'}</td>
            <td><strong>{documento.nombre_original}</strong><small className="documentos-seguimiento-meta">{documento.tipo_mime} · {Math.max(1, Math.ceil(documento.tamano_bytes / 1024))} KB</small></td>
            <td>{documento.usuario?.name ?? 'Usuario'}</td>
            <td>{documento.creado_en ? new Date(documento.creado_en).toLocaleString() : '—'}</td>
            <td><button className="action-link" type="button" onClick={() => descargar(documento)} disabled={descargando === documento.id}>{descargando === documento.id ? 'Descargando…' : 'Descargar'}</button></td>
          </tr>)}</tbody>
        </table></div>}
  </section>;
}
