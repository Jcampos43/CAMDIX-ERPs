import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import './fabricacion-formulas.css';
import './operaciones-compactas.css';

const VACIA = { codigo: '', nombre: '', descripcion: '', producto_id: '', rendimiento: '1.000000', unidad_medida_id: '', componentes: [{ producto_id: '', cantidad: '', merma_porcentaje: '0' }] };

function nuevaFilaComponente() {
  return { producto_id: '', cantidad: '', merma_porcentaje: '0' };
}

function decimalValido(valor) {
  return /^\d{1,16}(?:\.\d{1,6})?$/.test(String(valor).trim()) && Number(valor) > 0;
}

function rutaLista(buscar, pagina) {
  const params = new URLSearchParams({ por_pagina: '20', page: String(pagina) });
  if (buscar.trim()) params.set('buscar', buscar.trim());
  return `/fabricacion/formulas?${params.toString()}`;
}

function ErrorApi({ error, onRetry }) {
  if (!error) return null;
  return <div className="formula-alert" role="alert" aria-live="assertive" aria-atomic="true"><span>{error}</span>{onRetry && <button type="button" className="secondary-button" onClick={onRetry}>Reintentar</button>}</div>;
}

export default function FabricacionFormulasPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const [formulas, setFormulas] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [buscar, setBuscar] = useState('');
  const [buscarAplicado, setBuscarAplicado] = useState('');
  const [pagina, setPagina] = useState(1);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [detalle, setDetalle] = useState(null);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [formulario, setFormulario] = useState(null);
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [mensaje, setMensaje] = useState('');
  const [publicando, setPublicando] = useState(null);
  const solicitudLista = useRef(0);
  const solicitudDetalle = useRef(0);

  const puedeVer = permissions.includes('fabricacion.formulas.ver');
  const puedeGestionar = puedeVer && !readOnly && permissions.includes('fabricacion.formulas.gestionar');

  const cargar = useCallback(async (paginaSolicitada = pagina, termino = buscarAplicado) => {
    if (!puedeVer) {
      setCargando(false);
      return;
    }
    const actual = ++solicitudLista.current;
    setCargando(true);
    setError('');
    try {
      const respuesta = await apiRequest(rutaLista(termino, paginaSolicitada), { token });
      if (actual !== solicitudLista.current) return;
      setFormulas(collectionFrom(respuesta, 'formulas'));
      setPaginacion(paginationFrom(respuesta, 'formulas'));
    } catch (fallo) {
      if (actual === solicitudLista.current) setError(fallo.message || 'No se pudieron cargar las fórmulas.');
    } finally {
      if (actual === solicitudLista.current) setCargando(false);
    }
  }, [pagina, buscarAplicado, puedeVer, token]);

  useEffect(() => {
    let vigente = true;
    const temporizador = window.setTimeout(() => { if (vigente) cargar(); }, 0);
    return () => {
      vigente = false;
      window.clearTimeout(temporizador);
      solicitudLista.current += 1;
      solicitudDetalle.current += 1;
    };
  }, [cargar]);

  const abrirDetalle = useCallback(async (formula) => {
    const actual = ++solicitudDetalle.current;
    setCargandoDetalle(true);
    setDetalle(null);
    setError('');
    try {
      const respuesta = await apiRequest(`/fabricacion/formulas/${formula.id}`, { token });
      if (actual === solicitudDetalle.current) setDetalle(respuesta);
    } catch (fallo) {
      if (actual === solicitudDetalle.current) setError(fallo.message || 'No se pudo consultar la fórmula.');
    } finally {
      if (actual === solicitudDetalle.current) setCargandoDetalle(false);
    }
  }, [token]);

  function actualizar(campo, valor) {
    setFormulario((actual) => ({ ...actual, [campo]: valor }));
  }

  function actualizarComponente(indice, campo, valor) {
    setFormulario((actual) => ({
      ...actual,
      componentes: actual.componentes.map((fila, posicion) => posicion === indice ? { ...fila, [campo]: valor } : fila),
    }));
  }

  function cerrarFormulario() {
    if (guardando) return;
    setFormulario(null);
    setErrorFormulario('');
  }

  async function guardar(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (!decimalValido(formulario.rendimiento)) {
      setErrorFormulario('El rendimiento debe ser un número positivo con hasta seis decimales.');
      return;
    }
    if (formulario.componentes.some((fila) => !fila.producto_id || !decimalValido(fila.cantidad))) {
      setErrorFormulario('Selecciona cada componente e indica su cantidad positiva.');
      return;
    }
    if (formulario.componentes.some((fila) => !/^\d{1,3}(?:\.\d{1,4})?$/.test(fila.merma_porcentaje) || Number(fila.merma_porcentaje) > 100)) {
      setErrorFormulario('La merma planificada debe estar entre 0 y 100 %.');
      return;
    }
    setGuardando(true);
    try {
      const version = {
        rendimiento: String(formulario.rendimiento).trim(),
        unidad_medida_id: Number(formulario.unidad_medida_id),
        componentes: formulario.componentes.map((fila) => ({
          producto_id: Number(fila.producto_id),
          cantidad: String(fila.cantidad).trim(),
          merma_porcentaje: String(fila.merma_porcentaje || '0').trim(),
        })),
      };
      let respuesta;
      if (formulario.tipo === 'nueva') {
        respuesta = await apiRequest('/fabricacion/formulas', {
          token,
          method: 'POST',
          body: {
            codigo: formulario.codigo.trim(),
            nombre: formulario.nombre.trim(),
            descripcion: formulario.descripcion.trim() || null,
            producto_id: Number(formulario.producto_id),
            version,
          },
        });
        setMensaje(respuesta.message || 'Fórmula creada como borrador.');
        setDetalle({ formula: respuesta.formula, versiones: respuesta.formula?.version_actual ? [respuesta.formula.version_actual] : [] });
      } else {
        respuesta = await apiRequest(`/fabricacion/formulas/${formulario.formula.id}/versiones`, {
          token, method: 'POST', body: { version },
        });
        setMensaje(respuesta.message || 'Nueva versión creada como borrador.');
        await abrirDetalle(formulario.formula);
      }
      setFormulario(null);
      setPagina(1);
      await cargar(1, buscarAplicado);
      onNotice?.({ type: 'success', text: respuesta.message || 'La fórmula se guardó correctamente.' });
    } catch (fallo) {
      setErrorFormulario(fallo.message || 'No se pudo guardar la fórmula.');
    } finally {
      setGuardando(false);
    }
  }

  async function publicar(formulaId, versionId) {
    setPublicando(versionId);
    setError('');
    try {
      const respuesta = await apiRequest(`/fabricacion/formulas/${formulaId}/versiones/${versionId}/publicar`, { token, method: 'POST', body: {} });
      setMensaje(respuesta.message || 'Versión publicada.');
      await Promise.all([cargar(), abrirDetalle({ id: formulaId })]);
      onNotice?.({ type: 'success', text: respuesta.message || 'Versión publicada.' });
    } catch (fallo) {
      setError(fallo.message || 'No se pudo publicar la versión.');
    } finally {
      setPublicando(null);
    }
  }

  const productoEndpoint = '/productos?tipo=producto&controla_existencias=1&activo=1';
  const unidadEndpoint = '/unidades-medida?activo=1';
  const formula = detalle?.formula;
  const versiones = detalle?.versiones ?? [];

  if (!puedeVer) return <section className="formula-page"><div className="empty-state"><strong>No tienes permiso para consultar fórmulas</strong><p>Solicita acceso a un administrador de la empresa.</p></div></section>;

  return <section className="formula-page" aria-labelledby="formulas-title">
    <header className="formula-page-header">
      <div><span className="eyebrow">FABRICACIÓN · {company?.nombre_comercial || company?.razon_social || 'EMPRESA ACTIVA'}</span><h1 id="formulas-title">Fórmulas de producción</h1><p>Versiones inmutables que definen el rendimiento y sus componentes. Publicar una versión habilita su uso en órdenes.</p></div>
      {puedeGestionar && <button type="button" className="primary-button" onClick={() => { setMensaje(''); setFormulario({ ...VACIA, tipo: 'nueva' }); }} disabled={cargandoDetalle}>Crear fórmula</button>}
    </header>

    {mensaje && <p className="formula-success" role="status" aria-live="polite">{mensaje}</p>}
    <ErrorApi error={error} onRetry={() => cargar()} />

    <div className="formula-layout">
      <div className="formula-list-panel">
        <form className="formula-search" onSubmit={(event) => { event.preventDefault(); setPagina(1); setBuscarAplicado(buscar.trim()); }} role="search">
          <label htmlFor="formula-search-input">Buscar fórmula</label>
          <div><input id="formula-search-input" type="search" value={buscar} maxLength={100} onChange={(event) => setBuscar(event.target.value)} placeholder="Código o nombre" /><button type="submit" className="secondary-button">Buscar</button></div>
        </form>
        {cargando ? <p className="formula-loading" role="status" aria-live="polite">Cargando fórmulas…</p>
          : formulas.length === 0 ? <div className="formula-empty"><strong>No hay fórmulas para mostrar</strong><p>Las fórmulas de esta empresa aparecerán aquí.</p></div>
            : <div className="formula-table-scroll"><table className="formula-table" aria-label="Fórmulas de producción"><thead><tr><th scope="col">Código</th><th scope="col">Fórmula / producto</th><th scope="col">Versión vigente</th><th scope="col">Estado</th><th scope="col"><span className="sr-only">Acciones</span></th></tr></thead><tbody>
              {formulas.map((fila) => <tr key={fila.id}>
                <td data-label="Código">{fila.codigo}</td>
                <td data-label="Fórmula"><strong>{fila.nombre}</strong><small>{fila.producto?.codigo} · {fila.producto?.nombre}</small></td>
                <td data-label="Versión">{fila.version_actual ? `v${fila.version_actual.numero_version}` : 'Sin publicar'}</td>
                <td data-label="Estado"><span className={`formula-status ${fila.activo ? 'is-active' : 'is-inactive'}`}>{fila.activo ? 'Activa' : 'Inactiva'}</span></td>
                <td data-label="Acciones"><button type="button" className="secondary-button formula-view-button" onClick={() => abrirDetalle(fila)}>Ver versiones</button></td>
              </tr>)}
            </tbody></table></div>}
        {paginacion?.last_page > 1 && <div className="formula-pagination" role="group" aria-label="Paginación de fórmulas"><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.max(1, actual - 1))} disabled={cargando || pagina <= 1}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page} · {paginacion.total} fórmulas</span><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.min(paginacion.last_page, actual + 1))} disabled={cargando || pagina >= paginacion.last_page}>Siguiente</button></div>}
      </div>

      <aside className="formula-detail-panel" aria-label="Detalle de fórmula">
        {cargandoDetalle ? <p className="formula-loading" role="status">Consultando versiones…</p>
          : !detalle ? <div className="formula-detail-empty"><strong>Selecciona una fórmula</strong><p>Consulta su historial, sus componentes y el estado de publicación.</p></div>
            : <>
              <div className="formula-detail-heading"><div><span className="eyebrow">{formula?.codigo}</span><h2>{formula?.nombre}</h2><p>{formula?.producto?.codigo} · {formula?.producto?.nombre}</p></div><button type="button" className="icon-button" aria-label="Cerrar detalle" onClick={() => setDetalle(null)}>×</button></div>
              {formula?.descripcion && <p className="formula-description">{formula.descripcion}</p>}
              {puedeGestionar && <button type="button" className="secondary-button formula-add-version" onClick={() => { setErrorFormulario(''); setFormulario({ ...VACIA, tipo: 'version', formula }); }}>Crear nueva versión</button>}
              {versiones.length === 0 ? <p className="formula-empty-version">Esta fórmula aún no tiene versiones.</p>
                : <ol className="formula-version-list">{[...versiones].sort((a, b) => Number(b.numero_version) - Number(a.numero_version)).map((version) => <li key={version.id} className="formula-version-card">
                  <header><div><strong>Versión {version.numero_version}</strong><span className={`formula-status ${version.estado === 'publicada' ? 'is-active' : 'is-draft'}`}>{version.estado === 'publicada' ? 'Publicada' : 'Borrador'}</span></div>{version.estado === 'borrador' && puedeGestionar && <button type="button" className="secondary-button" onClick={() => publicar(formula.id, version.id)} disabled={publicando === version.id}>{publicando === version.id ? 'Publicando…' : 'Publicar'}</button>}</header>
                  <p>Rendimiento: <strong>{version.rendimiento} {version.unidad_medida?.simbolo || version.unidad_medida?.codigo || ''}</strong></p>
                  <div className="formula-components"><strong>Componentes</strong><ul>{(version.componentes ?? []).map((componente) => <li key={componente.id}><span>{componente.producto?.codigo} · {componente.producto?.nombre}</span><span>{componente.cantidad} {componente.producto?.unidad_medida?.simbolo || ''}{Number(componente.merma_porcentaje) > 0 ? ` · merma ${componente.merma_porcentaje}%` : ''}</span></li>)}</ul></div>
                </li>)}</ol>}
            </>}
      </aside>
    </div>

    {formulario && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) cerrarFormulario(); }}>
      <section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="formula-dialog-title">
        <header><div><span className="eyebrow">{formulario.tipo === 'nueva' ? 'NUEVA FÓRMULA' : `${formulario.formula.codigo} · NUEVA VERSIÓN`}</span><h2 id="formula-dialog-title">{formulario.tipo === 'nueva' ? 'Crear fórmula' : 'Nueva versión de fórmula'}</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar formulario" onClick={cerrarFormulario} disabled={guardando}>×</button></header>
        <form onSubmit={guardar} noValidate>
          <ErrorApi error={errorFormulario} />
          {formulario.tipo === 'nueva' && <div className="formula-form-grid">
            <label className="form-field"><span>Código <b aria-hidden="true">*</b></span><input value={formulario.codigo} onChange={(event) => actualizar('codigo', event.target.value)} maxLength={50} required autoComplete="off" disabled={guardando} /></label>
            <label className="form-field"><span>Nombre <b aria-hidden="true">*</b></span><input value={formulario.nombre} onChange={(event) => actualizar('nombre', event.target.value)} maxLength={150} required disabled={guardando} /></label>
            <label className="form-field"><span>Producto resultado <b aria-hidden="true">*</b></span><SelectorRemoto id="formula-producto-resultado" token={token} endpoint={productoEndpoint} collectionKey="productos" optionLabel="nombre" label="Producto resultado" value={formulario.producto_id} required disabled={guardando} onChange={(value) => actualizar('producto_id', value)} /></label>
            <label className="form-field"><span>Descripción</span><textarea value={formulario.descripcion} onChange={(event) => actualizar('descripcion', event.target.value)} maxLength={1000} rows={2} disabled={guardando} /></label>
          </div>}
          <fieldset className="formula-version-fields"><legend>Versión inicial y rendimiento</legend>
            <div className="formula-form-grid formula-yield-grid"><label className="form-field"><span>Rendimiento por lote <b aria-hidden="true">*</b></span><input type="text" inputMode="decimal" value={formulario.rendimiento} onChange={(event) => actualizar('rendimiento', event.target.value)} maxLength={23} required disabled={guardando} /></label>
              <label className="form-field"><span>Unidad del rendimiento <b aria-hidden="true">*</b></span><SelectorRemoto id="formula-unidad" token={token} endpoint={unidadEndpoint} collectionKey="unidades_medida" optionLabel="descripcion" label="Unidad del rendimiento" value={formulario.unidad_medida_id} required disabled={guardando} onChange={(value) => actualizar('unidad_medida_id', value)} /></label></div>
            <div className="formula-component-editor"><div className="formula-component-title"><div><strong>Materiales requeridos</strong><p>Las cantidades corresponden al rendimiento indicado.</p></div><button type="button" className="secondary-button" onClick={() => setFormulario((actual) => ({ ...actual, componentes: [...actual.componentes, nuevaFilaComponente()] }))} disabled={guardando}>Agregar material</button></div>
              {formulario.componentes.map((componente, indice) => <div className="formula-component-row" key={`componente-${indice}`}>
                <label className="form-field formula-component-product"><span>Producto componente <b aria-hidden="true">*</b></span><SelectorRemoto id={`formula-componente-${indice}`} token={token} endpoint={productoEndpoint} collectionKey="productos" optionLabel="nombre" label={`Producto componente ${indice + 1}`} value={componente.producto_id} required disabled={guardando} onChange={(value) => actualizarComponente(indice, 'producto_id', value)} /></label>
                <label className="form-field"><span>Cantidad <b aria-hidden="true">*</b></span><input type="text" inputMode="decimal" value={componente.cantidad} onChange={(event) => actualizarComponente(indice, 'cantidad', event.target.value)} maxLength={23} required disabled={guardando} /></label>
                <label className="form-field"><span>Merma planificada (%)</span><input type="text" inputMode="decimal" value={componente.merma_porcentaje} onChange={(event) => actualizarComponente(indice, 'merma_porcentaje', event.target.value)} maxLength={8} disabled={guardando} /></label>
                <button type="button" className="formula-remove-line" aria-label={`Quitar material ${indice + 1}`} onClick={() => setFormulario((actual) => ({ ...actual, componentes: actual.componentes.filter((_, posicion) => posicion !== indice) }))} disabled={guardando || formulario.componentes.length <= 1}>Quitar</button>
              </div>)}
            </div>
          </fieldset>
          <div className="formula-dialog-actions"><button type="button" className="secondary-button" onClick={cerrarFormulario} disabled={guardando}>Cancelar</button><button type="submit" className="primary-button" disabled={guardando}>{guardando ? 'Guardando…' : formulario.tipo === 'nueva' ? 'Guardar como borrador' : 'Crear versión borrador'}</button></div>
        </form>
      </section>
    </div>}
  </section>;
}
