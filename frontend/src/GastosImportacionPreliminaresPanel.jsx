import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest } from './api';
import './gastos-importacion-preliminares.css';

const collectionFrom = (response, key) => response?.[key]?.data ?? [];
const formularioInicial = { concepto: '', referencia_documental: '', fecha_referencia: '', moneda: 'USD', importe_referencial: '', base_distribucion: 'cantidad' };

const etiquetaBase = (base) => ({ cantidad: 'cantidad recibida', valor: 'valor recibido', peso: 'peso recibido', volumen: 'volumen recibido' }[base] ?? 'base recibida');
const baseDistribuida = (linea, base) => ({
  cantidad: linea.base_cantidad,
  valor: linea.base_valor_referencial,
  peso: linea.base_peso_kg,
  volumen: linea.base_volumen_m3,
}[base] ?? linea.base_cantidad);

function idempotencyKey() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
  const bytes = new Uint8Array(16);
  if (globalThis.crypto?.getRandomValues) globalThis.crypto.getRandomValues(bytes);
  else bytes.forEach((_, index) => { bytes[index] = Math.floor(Math.random() * 256); });
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export default function GastosImportacionPreliminaresPanel({ token, embarqueId, puedeGestionar = false, puedeExportar = false, onNotice }) {
  const [pagina, setPagina] = useState(1);
  const [lista, setLista] = useState({ embarqueId: null, gastos: [], paginacion: null });
  const [estadoCarga, setEstadoCarga] = useState({ embarqueId: null, cargando: false, error: '' });
  const [guardando, setGuardando] = useState(false);
  const [resumenEstado, setResumenEstado] = useState({ embarqueId: null, cargando: false, error: '', resumen: null });
  const [liquidacionesEstado, setLiquidacionesEstado] = useState({ embarqueId: null, cargando: false, error: '', registros: [] });
  const [simulandoLiquidacion, setSimulandoLiquidacion] = useState(false);
  const [exportandoResumen, setExportandoResumen] = useState(false);
  const [errorExportacion, setErrorExportacion] = useState('');
  const [documentos, setDocumentos] = useState({});
  const [cargandoDocumentos, setCargandoDocumentos] = useState({});
  const [subiendoDocumento, setSubiendoDocumento] = useState({});
  const [erroresDocumentos, setErroresDocumentos] = useState({});
  const solicitud = useRef(0);
  const solicitudResumen = useRef(0);
  const solicitudLiquidaciones = useRef(0);
  const [borradorFormulario, setBorradorFormulario] = useState({ embarqueId: null, campos: formularioInicial });
  const formulario = borradorFormulario.embarqueId === embarqueId ? borradorFormulario.campos : formularioInicial;
  const listaVigente = lista.embarqueId === embarqueId;
  const gastos = listaVigente ? lista.gastos : [];
  const paginacion = listaVigente ? lista.paginacion : null;
  const estadoCargaVigente = estadoCarga.embarqueId === embarqueId;
  const cargando = estadoCargaVigente && estadoCarga.cargando;
  const error = estadoCargaVigente ? estadoCarga.error : '';
  const resumenVigente = resumenEstado.embarqueId === embarqueId;
  const resumen = resumenVigente ? resumenEstado.resumen : null;
  const cargandoResumen = resumenVigente && resumenEstado.cargando;
  const errorResumen = resumenVigente ? resumenEstado.error : '';
  const liquidacionesVigentes = liquidacionesEstado.embarqueId === embarqueId;
  const liquidaciones = liquidacionesVigentes ? liquidacionesEstado.registros : [];
  const cargandoLiquidaciones = liquidacionesVigentes && liquidacionesEstado.cargando;
  const errorLiquidaciones = liquidacionesVigentes ? liquidacionesEstado.error : '';

  const cargar = useCallback(async (paginaSolicitada = 1) => {
    if (!embarqueId) {
      return;
    }
    const actual = ++solicitud.current;
    setEstadoCarga({ embarqueId, cargando: true, error: '' });
    try {
      const result = await apiRequest(`/compras/embarques/${embarqueId}/gastos-preliminares?por_pagina=20&page=${paginaSolicitada}`, { token });
      if (solicitud.current !== actual) return;
      const collection = result?.gastos_importacion_preliminares;
      setLista({ embarqueId, gastos: collectionFrom(result, 'gastos_importacion_preliminares'), paginacion: collection ? {
        actual: Number(collection.current_page ?? paginaSolicitada),
        ultima: Number(collection.last_page ?? 1),
        total: Number(collection.total ?? 0),
      } : null });
      setPagina(paginaSolicitada);
      setEstadoCarga({ embarqueId, cargando: false, error: '' });
    } catch (cause) {
      if (solicitud.current !== actual) return;
      setEstadoCarga({ embarqueId, cargando: false, error: cause?.message || 'No se pudieron consultar los gastos preliminares.' });
      setLista({ embarqueId, gastos: [], paginacion: null });
    } finally {
      if (solicitud.current === actual) setEstadoCarga((actualEstado) => actualEstado.embarqueId === embarqueId
        ? { ...actualEstado, cargando: false }
        : actualEstado);
    }
  }, [embarqueId, token]);

  const cargarResumen = useCallback(async () => {
    if (!embarqueId) return;
    const actual = ++solicitudResumen.current;
    setResumenEstado((anterior) => ({ embarqueId, cargando: true, error: '', resumen: anterior.embarqueId === embarqueId ? anterior.resumen : null }));
    try {
      const response = await apiRequest(`/compras/embarques/${embarqueId}/gastos-preliminares/resumen`, { token });
      if (solicitudResumen.current === actual) {
        setResumenEstado({ embarqueId, cargando: false, error: '', resumen: response?.resumen_gastos_importacion_preliminares ?? null });
      }
    } catch (cause) {
      if (solicitudResumen.current === actual) {
        setResumenEstado({ embarqueId, cargando: false, error: cause?.message || 'No se pudo calcular el resumen preliminar.', resumen: null });
      }
    }
  }, [embarqueId, token]);

  const cargarLiquidaciones = useCallback(async () => {
    if (!embarqueId) return;
    const actual = ++solicitudLiquidaciones.current;
    setLiquidacionesEstado((anterior) => ({
      embarqueId,
      cargando: true,
      error: '',
      registros: anterior.embarqueId === embarqueId ? anterior.registros : [],
    }));
    try {
      const response = await apiRequest(`/compras/embarques/${embarqueId}/liquidaciones-preliminares?por_pagina=20`, { token });
      if (solicitudLiquidaciones.current === actual) {
        setLiquidacionesEstado({
          embarqueId,
          cargando: false,
          error: '',
          registros: collectionFrom(response, 'liquidaciones_importacion_preliminares'),
        });
      }
    } catch (cause) {
      if (solicitudLiquidaciones.current === actual) {
        setLiquidacionesEstado({
          embarqueId,
          cargando: false,
          error: cause?.message || 'No se pudieron consultar las simulaciones de liquidación.',
          registros: [],
        });
      }
    }
  }, [embarqueId, token]);

  useEffect(() => {
    const temporizador = window.setTimeout(() => {
      if (embarqueId) {
        void cargar(1);
        void cargarResumen();
        void cargarLiquidaciones();
      }
    }, 0);
    return () => {
      window.clearTimeout(temporizador);
      solicitud.current += 1;
      solicitudResumen.current += 1;
      solicitudLiquidaciones.current += 1;
    };
  }, [embarqueId, cargar, cargarResumen, cargarLiquidaciones]);

  const actualizar = (campo) => (event) => setBorradorFormulario((actual) => ({
    embarqueId,
    campos: { ...(actual.embarqueId === embarqueId ? actual.campos : formularioInicial), [campo]: event.target.value },
  }));

  const registrar = async (event) => {
    event.preventDefault();
    if (!embarqueId || guardando) return;
    setGuardando(true);
    setEstadoCarga({ embarqueId, cargando: false, error: '' });
    try {
      const response = await apiRequest(`/compras/embarques/${embarqueId}/gastos-preliminares`, {
        token,
        method: 'POST',
        body: {
          ...formulario,
          referencia_documental: formulario.referencia_documental.trim() || null,
          clave_idempotencia: idempotencyKey(),
        },
      });
      onNotice?.(response?.message || 'Gasto preliminar registrado.');
      setBorradorFormulario({ embarqueId, campos: formularioInicial });
      await Promise.all([cargar(1), cargarResumen()]);
    } catch (cause) {
      setEstadoCarga({ embarqueId, cargando: false, error: cause?.message || 'No se pudo registrar el gasto preliminar.' });
    } finally {
      setGuardando(false);
    }
  };

  const exportarResumen = async () => {
    if (!embarqueId || !puedeExportar || exportandoResumen) return;
    setExportandoResumen(true);
    setErrorExportacion('');
    try {
      const blob = await apiBlob(`/compras/embarques/${embarqueId}/gastos-preliminares/resumen/exportar`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `gastos_importacion_preliminares_${embarqueId}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (cause) {
      setErrorExportacion(cause?.message || 'No se pudo exportar el resumen preliminar.');
    } finally {
      setExportandoResumen(false);
    }
  };

  const simularLiquidacion = async () => {
    if (!embarqueId || !puedeGestionar || simulandoLiquidacion) return;
    setSimulandoLiquidacion(true);
    setLiquidacionesEstado((actual) => ({
      embarqueId,
      cargando: actual.embarqueId === embarqueId && actual.cargando,
      error: '',
      registros: actual.embarqueId === embarqueId ? actual.registros : [],
    }));
    try {
      const response = await apiRequest(`/compras/embarques/${embarqueId}/liquidaciones-preliminares/simular`, {
        token,
        method: 'POST',
        body: { clave_idempotencia: idempotencyKey() },
      });
      onNotice?.(response?.message || 'Simulación preliminar guardada.');
      await cargarLiquidaciones();
    } catch (cause) {
      setLiquidacionesEstado((actual) => ({
        embarqueId,
        cargando: false,
        error: cause?.message || 'No se pudo guardar la simulación preliminar.',
        registros: actual.embarqueId === embarqueId ? actual.registros : [],
      }));
    } finally {
      setSimulandoLiquidacion(false);
    }
  };

  const cargarDocumentos = async (gastoId) => {
    if (!embarqueId || cargandoDocumentos[gastoId]) return;
    setCargandoDocumentos((actual) => ({ ...actual, [gastoId]: true }));
    setErroresDocumentos((actual) => ({ ...actual, [gastoId]: '' }));
    try {
      const response = await apiRequest(`/compras/embarques/${embarqueId}/gastos-preliminares/${gastoId}/documentos?por_pagina=20`, { token });
      setDocumentos((actual) => ({ ...actual, [gastoId]: collectionFrom(response, 'documentos') }));
    } catch (cause) {
      setErroresDocumentos((actual) => ({ ...actual, [gastoId]: cause?.message || 'No se pudieron consultar los documentos.' }));
    } finally {
      setCargandoDocumentos((actual) => ({ ...actual, [gastoId]: false }));
    }
  };

  const subirDocumento = async (gastoId, event) => {
    const archivo = event.target.files?.[0];
    event.target.value = '';
    if (!archivo || !embarqueId || !puedeGestionar || subiendoDocumento[gastoId]) return;
    const formularioArchivo = new FormData();
    formularioArchivo.append('archivo', archivo);
    setSubiendoDocumento((actual) => ({ ...actual, [gastoId]: true }));
    setErroresDocumentos((actual) => ({ ...actual, [gastoId]: '' }));
    try {
      const response = await apiRequest(`/compras/embarques/${embarqueId}/gastos-preliminares/${gastoId}/documentos`, {
        token,
        method: 'POST',
        body: formularioArchivo,
      });
      onNotice?.(response?.message || 'Documento registrado.');
      await cargarDocumentos(gastoId);
    } catch (cause) {
      setErroresDocumentos((actual) => ({ ...actual, [gastoId]: cause?.message || 'No se pudo adjuntar el documento.' }));
    } finally {
      setSubiendoDocumento((actual) => ({ ...actual, [gastoId]: false }));
    }
  };

  const descargarDocumento = async (gastoId, documento) => {
    try {
      const blob = await apiBlob(`/compras/embarques/${embarqueId}/gastos-preliminares/${gastoId}/documentos/${documento.id}/descargar`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = documento.nombre_original;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (cause) {
      setErroresDocumentos((actual) => ({ ...actual, [gastoId]: cause?.message || 'No se pudo descargar el documento.' }));
    }
  };

  if (!embarqueId) return null;

  return (
    <section className="importacion-preliminar-panel" aria-labelledby="gastos-importacion-preliminares-titulo">
      <div className="section-heading">
        <div>
          <h3 id="gastos-importacion-preliminares-titulo">Gastos y documentos de referencia</h3>
          <p>Registro operativo preliminar. No registra facturas, CxP, inventario ni asientos.</p>
        </div>
        <button className="secondary-button" type="button" onClick={() => cargar(pagina)} disabled={cargando}>
          {cargando ? 'Actualizando…' : 'Actualizar'}
        </button>
      </div>

      {puedeGestionar && (
        <form className="importacion-preliminar-form" onSubmit={registrar}>
          <label>Concepto
            <input value={formulario.concepto} onChange={actualizar('concepto')} maxLength={200} required disabled={guardando} />
          </label>
          <label>Referencia de soporte
            <input value={formulario.referencia_documental} onChange={actualizar('referencia_documental')} maxLength={120} placeholder="Cotización o documento logístico" disabled={guardando} />
          </label>
          <label>Fecha de referencia
            <input type="date" value={formulario.fecha_referencia} onChange={actualizar('fecha_referencia')} required disabled={guardando} />
          </label>
          <label>Moneda
            <select value={formulario.moneda} onChange={actualizar('moneda')} required disabled={guardando}>
              <option value="PEN">PEN</option>
              <option value="USD">USD</option>
            </select>
          </label>
          <label>Importe referencial
            <input type="number" min="0.01" step="0.01" value={formulario.importe_referencial} onChange={actualizar('importe_referencial')} required disabled={guardando} />
          </label>
          <label>Distribuir el importe por
            <select value={formulario.base_distribucion} onChange={actualizar('base_distribucion')} disabled={guardando}>
              <option value="cantidad">Cantidad recibida</option>
              <option value="valor">Valor recibido</option>
              <option value="peso">Peso recibido (kg)</option>
              <option value="volumen">Volumen recibido (m³)</option>
            </select>
            <small>El reparto es preliminar y no capitaliza costos. Peso y volumen requieren mediciones unitarias explícitas en el catálogo de productos.</small>
          </label>
          <button className="primary-button" type="submit" disabled={guardando}>{guardando ? 'Registrando…' : 'Registrar referencia'}</button>
        </form>
      )}

      {error && <div className="form-error" role="alert">{error}<button type="button" className="secondary-button" onClick={() => cargar(pagina)}>Reintentar</button></div>}
      <section className="importacion-preliminar-resumen" aria-labelledby="resumen-gastos-importacion-titulo">
        <div className="section-heading">
          <div><h4 id="resumen-gastos-importacion-titulo">Resumen referencial por moneda</h4><p>No convierte monedas ni capitaliza costos.</p></div>
          <div className="button-row">
            <button className="secondary-button" type="button" onClick={cargarResumen} disabled={cargandoResumen}>Actualizar resumen</button>
            {puedeExportar && <button className="secondary-button" type="button" onClick={exportarResumen} disabled={exportandoResumen || cargandoResumen}>{exportandoResumen ? 'Preparando CSV…' : 'Exportar resumen CSV'}</button>}
          </div>
        </div>
        {errorResumen && <div className="form-error" role="alert">{errorResumen}<button type="button" className="secondary-button" onClick={cargarResumen}>Reintentar</button></div>}
        {errorExportacion && <div className="form-error" role="alert">{errorExportacion}</div>}
        {cargandoResumen && <div className="table-loading" role="status">Calculando resumen…</div>}
        {!cargandoResumen && !errorResumen && resumen && (resumen.monedas.length === 0 ? <p className="empty-state">Sin importes referenciales registrados.</p> : <div className="table-scroll"><table>
          <caption className="sr-only">Resumen de gastos de importación por moneda, sin conversión ni capitalización</caption>
          <thead><tr><th>Moneda</th><th>Referencias</th><th>Importe</th><th>Distribuido</th><th>Diferencia</th><th>Recepciones</th><th>Distribución</th></tr></thead>
          <tbody>{resumen.monedas.map((moneda) => <tr key={moneda.moneda}><th scope="row">{moneda.moneda}</th><td>{moneda.cantidad_referencias}</td><td>{moneda.importe_referencial}</td><td>{moneda.importe_distribuido}</td><td>{moneda.diferencia_referencial}</td><td>{moneda.cantidad_recepciones}</td><td>{moneda.distribucion_completa ? 'Completa' : 'Revisar'}</td></tr>)}</tbody>
        </table></div>)}
      </section>
      <section className="importacion-liquidaciones" aria-labelledby="liquidaciones-importacion-titulo">
        <div className="section-heading">
          <div>
            <h4 id="liquidaciones-importacion-titulo">Simulaciones de liquidación</h4>
            <p>Snapshots versionados de gastos distribuidos y recepciones. No capitalizan inventario ni crean CxP o asientos.</p>
          </div>
          {puedeGestionar && <button className="primary-button" type="button" onClick={simularLiquidacion} disabled={simulandoLiquidacion}>
            {simulandoLiquidacion ? 'Calculando…' : 'Guardar nueva simulación'}
          </button>}
        </div>
        {errorLiquidaciones && <div className="form-error" role="alert">{errorLiquidaciones}<button className="secondary-button" type="button" onClick={cargarLiquidaciones}>Reintentar</button></div>}
        {cargandoLiquidaciones && <div className="table-loading" role="status">Consultando simulaciones…</div>}
        {!cargandoLiquidaciones && !errorLiquidaciones && liquidaciones.length === 0 && <p className="empty-state">Todavía no hay simulaciones guardadas para este expediente.</p>}
        {!cargandoLiquidaciones && !errorLiquidaciones && liquidaciones.length > 0 && <div className="importacion-liquidaciones-lista">
          {liquidaciones.map((liquidacion) => {
            const simulacion = liquidacion.simulacion || {};
            return <details className="importacion-liquidacion" key={liquidacion.id}>
              <summary>
                <span><strong>Versión {liquidacion.version}</strong><small>{liquidacion.creado_en ? new Date(liquidacion.creado_en).toLocaleString() : 'Fecha no disponible'}</small></span>
                <span className="importacion-liquidacion-estado">{liquidacion.estado}</span>
              </summary>
              <div className="importacion-liquidacion-contenido">
                <div className="importacion-liquidacion-totales">
                  {(simulacion.monedas_separadas || []).map((moneda) => <article key={moneda.moneda}>
                    <strong>{moneda.moneda}</strong>
                    <span>Referencial {moneda.importe_referencial}</span>
                    <span>Distribuido {moneda.importe_distribuido}</span>
                    <span>Pendiente {moneda.importe_no_distribuido}</span>
                  </article>)}
                  {(simulacion.monedas_separadas || []).length === 0 && <p className="empty-state">Sin importes referenciales por moneda.</p>}
                </div>
                {(simulacion.inconsistencias || []).length > 0 && <div className="form-error" role="status">Hay {simulacion.inconsistencias.length} inconsistencia(s) que requieren revisión antes de cualquier reconocimiento contable.</div>}
                {(simulacion.lineas_recepcion_snapshot || []).length > 0 && <div className="table-scroll">
                  <table>
                    <caption className="sr-only">Líneas de recepción y costos importados de la versión {liquidacion.version}</caption>
                    <thead><tr><th>Recepción</th><th>Producto</th><th>Cantidad</th><th>Costo recibido</th><th>Gastos referenciales por moneda</th></tr></thead>
                    <tbody>{simulacion.lineas_recepcion_snapshot.map((linea, indice) => <tr key={`${linea.recepcion_compra_id}-${linea.compra_detalle_id}-${indice}`}>
                      <td>{linea.numero_recepcion}</td>
                      <td>{linea.codigo_producto} · {linea.producto}</td>
                      <td>{linea.cantidad_recibida} {linea.unidad_medida}</td>
                      <td>{linea.moneda_costo_recibido} {linea.costo_recibido}</td>
                      <td>{Object.entries(linea.costos_referenciales_por_moneda || {}).map(([moneda, importe]) => `${moneda} ${importe}`).join(' · ') || 'Sin distribución'}</td>
                    </tr>)}</tbody>
                  </table>
                </div>}
                <p className="accounting-policy-note">Simulación inmutable; los importes de monedas distintas permanecen separados y no se suman ni convierten.</p>
              </div>
            </details>;
          })}
        </div>}
      </section>
      {cargando && <div className="table-loading" role="status" aria-live="polite">Consultando gastos de referencia…</div>}
      {!cargando && !error && gastos.length === 0 && <p className="empty-state">No hay gastos preliminares registrados para este expediente.</p>}
      {!cargando && !error && gastos.length > 0 && (
        <div className="table-scroll">
          <table>
            <caption className="sr-only">Gastos de importación preliminares</caption>
            <thead><tr><th>Concepto</th><th>Referencia</th><th>Fecha</th><th>Importe</th><th>Distribución por recepciones</th></tr></thead>
            <tbody>{gastos.map((gasto) => (
              <tr key={gasto.id}>
                <td>{gasto.concepto}<small>{gasto.advertencia}</small></td>
                <td>{gasto.referencia_documental || '—'}</td>
                <td>{gasto.fecha_referencia}</td>
                <td>{gasto.moneda} {gasto.importe_referencial}</td>
                <td>
                  <small>Base: {etiquetaBase(gasto.base_distribucion)}{gasto.base_distribucion === 'valor' ? ` (${gasto.base_valor_moneda || 'moneda de compra'})` : gasto.unidad_base_distribucion ? ` (${gasto.unidad_base_distribucion})` : ''}</small>
                  <ul>{(gasto.distribuciones || []).map((linea) => <li key={linea.id}>{linea.codigo_producto} · {linea.producto}: {baseDistribuida(linea, gasto.base_distribucion) ?? '0'} {linea.unidad_base_distribucion || gasto.unidad_base_distribucion || ''} → {gasto.moneda} {linea.importe_referencial_distribuido}</li>)}</ul>
                  <details onToggle={(event) => { if (event.currentTarget.open) void cargarDocumentos(gasto.id); }}>
                    <summary>Documentos adjuntos</summary>
                    {cargandoDocumentos[gasto.id] && <p role="status">Consultando documentos…</p>}
                    {erroresDocumentos[gasto.id] && <p className="form-error" role="alert">{erroresDocumentos[gasto.id]}</p>}
                    {(documentos[gasto.id] || []).length === 0 && !cargandoDocumentos[gasto.id] && <p className="empty-state">Sin documentos adjuntos.</p>}
                    {(documentos[gasto.id] || []).map((documento) => <div className="importacion-documento-adjunto" key={documento.id}>
                      <span>{documento.nombre_original} ({Math.ceil(documento.tamano_bytes / 1024)} KB)</span>
                      <button className="secondary-button" type="button" onClick={() => descargarDocumento(gasto.id, documento)}>Descargar</button>
                    </div>)}
                    {puedeGestionar && <label className="importacion-adjuntar-documento">
                      <span>{subiendoDocumento[gasto.id] ? 'Subiendo…' : 'Adjuntar PDF, JPG o PNG (máx. 10 MB)'}</span>
                      <input aria-label="Adjuntar soporte" type="file" accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png" disabled={subiendoDocumento[gasto.id]} onChange={(event) => subirDocumento(gasto.id, event)} />
                    </label>}
                  </details>
                </td>
              </tr>
            ))}</tbody>
          </table>
        </div>
      )}
      {!cargando && !error && paginacion?.ultima > 1 && <div className="table-pagination" role="group" aria-label="Paginación de gastos preliminares">
        <button className="secondary-button" type="button" disabled={cargando || pagina <= 1} onClick={() => cargar(pagina - 1)}>Anterior</button>
        <span aria-live="polite">Página {paginacion.actual} de {paginacion.ultima} · {paginacion.total} referencias</span>
        <button className="secondary-button" type="button" disabled={cargando || pagina >= paginacion.ultima} onClick={() => cargar(pagina + 1)}>Siguiente</button>
      </div>}
      <p className="accounting-policy-note">La distribución usa únicamente cantidades de recepciones vinculadas con unidad común; no equivale a costo capitalizable.</p>
    </section>
  );
}
