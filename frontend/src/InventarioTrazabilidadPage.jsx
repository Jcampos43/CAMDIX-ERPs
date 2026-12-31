import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import './inventario-trazabilidad.css';
import './operaciones-compactas.css';

const SECCIONES = [
  ['lotes', 'Lotes'],
  ['series', 'Series'],
  ['vencimientos', 'Vencimientos'],
  ['transicion', 'Saldos históricos'],
];

function crearClave() {
  if (!globalThis.crypto?.randomUUID) throw new Error('El navegador no pudo generar una clave segura para esta operación.');
  return globalThis.crypto.randomUUID();
}

function idDeFormulario(value, label) {
  const text = String(value ?? '').trim();
  if (!/^\d+$/.test(text) || Number(text) < 1) throw new Error(`Indica un ${label} válido.`);
  return Number(text);
}

function listarLineas(text) {
  return String(text ?? '').split(/\r?\n/).map((value) => value.trim()).filter(Boolean);
}

function nuevaFilaLote() {
  return { codigo_lote: '', cantidad: '', fecha_ingreso: '', fecha_vencimiento: '', seriesTexto: '' };
}

export default function InventarioTrazabilidadPage({ token, company, permissions, readOnly = false, onNotice }) {
  const [seccion, setSeccion] = useState('lotes');
  const [resultado, setResultado] = useState(null);
  const [filtros, setFiltros] = useState({ producto_id: '', almacen_id: '', estado: '' });
  const [filtrosAplicados, setFiltrosAplicados] = useState({});
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState('');
  const [pagina, setPagina] = useState(1);
  const [detalleLote, setDetalleLote] = useState(null);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [dias, setDias] = useState('30, 60, 90');
  const [guardando, setGuardando] = useState(false);
  const [accionError, setAccionError] = useState('');
  const [baja, setBaja] = useState(null);
  const [bajaValores, setBajaValores] = useState({ almacen_id: '', cantidad: '', motivo: '', series: [] });
  const [paginacionSeriesBaja, setPaginacionSeriesBaja] = useState(null);
  const [cargandoSeriesBaja, setCargandoSeriesBaja] = useState(false);
  const [transicionProducto, setTransicionProducto] = useState('');
  const [opcionesTransicion, setOpcionesTransicion] = useState({ lotes: true, vencimientos: false, series: false });
  const [motivoTransicion, setMotivoTransicion] = useState('');
  const [lineasTransicion, setLineasTransicion] = useState([]);
  const [cargandoExistencias, setCargandoExistencias] = useState(false);
  const [serieOpciones, setSerieOpciones] = useState([]);
  const secuencia = useRef(0);
  const secuenciaSeriesBaja = useRef(0);
  const claveTransicion = useRef(null);

  const puedeVer = permissions?.includes('inventario.ver');
  const puedeGestionarLotes = !readOnly && permissions?.includes('inventario.lotes.gestionar');
  const puedeDarBaja = !readOnly && permissions?.includes('inventario.lotes.dar_baja');
  const puedeConfigurarAlertas = !readOnly && permissions?.includes('inventario.vencimientos.configurar');
  const puedeTransicionar = !readOnly && permissions?.includes('inventario.trazabilidad.transicionar');
  const claveLectura = seccion === 'lotes' ? 'lotes' : seccion === 'series' ? 'series' : 'vencimientos';
  const filas = collectionFrom(resultado, claveLectura);
  const paginacion = paginationFrom(resultado, claveLectura);

  const cargar = useCallback(async (paginaSolicitada = 1, filtrosConsulta = filtrosAplicados) => {
    if (!puedeVer || seccion === 'transicion') return;
    const solicitud = ++secuencia.current;
    setCargando(true);
    setError('');
    try {
      let respuesta;
      if (seccion === 'vencimientos') {
        respuesta = await apiRequest('/inventario/vencimientos', { token });
        if (solicitud !== secuencia.current) return;
        setDias((respuesta?.dias_anticipacion ?? [30, 60, 90]).join(', '));
      } else {
        const parametros = new URLSearchParams({ page: String(paginaSolicitada), por_pagina: '25' });
        Object.entries(filtrosConsulta).forEach(([campo, valor]) => { if (valor !== '') parametros.set(campo, String(valor)); });
        const endpoint = seccion === 'lotes' ? '/inventario/lotes' : '/inventario/series';
        respuesta = await apiRequest(`${endpoint}?${parametros}`, { token });
      }
      if (solicitud === secuencia.current) {
        setResultado(respuesta);
        setPagina(paginaSolicitada);
      }
    } catch (fallo) {
      if (solicitud === secuencia.current) setError(fallo.message);
    } finally {
      if (solicitud === secuencia.current) setCargando(false);
    }
  }, [filtrosAplicados, puedeVer, seccion, token]);

  useEffect(() => {
    // cargar() obtiene datos únicamente de la empresa asociada al token vigente.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setResultado(null);
    setError('');
    if (seccion === 'transicion') return undefined;
    cargar(1, {});
    return () => { secuencia.current += 1; };
  }, [cargar, company.id, seccion]);

  async function abrirLote(lote) {
    setDetalleLote(null);
    setCargandoDetalle(true);
    setAccionError('');
    try {
      setDetalleLote(await apiRequest(`/inventario/lotes/${lote.id}`, { token }));
    } catch (fallo) {
      setAccionError(fallo.message);
    } finally {
      setCargandoDetalle(false);
    }
  }

  async function cambiarEstadoLote(lote, estado) {
    if (!lote || readOnly) return;
    const motivo = window.prompt(estado === 'cuarentena' ? 'Motivo para poner el lote en cuarentena:' : 'Motivo para liberar el lote:');
    if (!motivo?.trim()) return;
    setGuardando(true);
    setAccionError('');
    try {
      await apiRequest(`/inventario/lotes/${lote.id}/estado`, { token, method: 'PATCH', body: { estado, motivo: motivo.trim() } });
      onNotice?.({ type: 'success', text: 'El estado del lote quedó registrado en el historial.' });
      await abrirLote(lote);
      await cargar(pagina);
    } catch (fallo) {
      setAccionError(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  async function cargarSeriesBaja(lote, almacenId, pagina = 1) {
    const solicitud = ++secuenciaSeriesBaja.current;
    if (!lote?.producto?.controla_series || !almacenId) {
      setSerieOpciones([]);
      setPaginacionSeriesBaja(null);
      setCargandoSeriesBaja(false);
      return;
    }

    setCargandoSeriesBaja(true);
    setAccionError('');
    try {
      const respuesta = await apiRequest(`/inventario/series?producto_id=${lote.producto_id}&lote_id=${lote.id}&almacen_id=${almacenId}&estado=disponible&por_pagina=100&page=${pagina}`, { token });
      if (solicitud !== secuenciaSeriesBaja.current) return;
      setSerieOpciones(collectionFrom(respuesta, 'series'));
      setPaginacionSeriesBaja(paginationFrom(respuesta, 'series'));
    } catch (fallo) {
      if (solicitud === secuenciaSeriesBaja.current) setAccionError(fallo.message);
    } finally {
      if (solicitud === secuenciaSeriesBaja.current) setCargandoSeriesBaja(false);
    }
  }

  function abrirBaja(lote) {
    setBaja(lote);
    setBajaValores({ almacen_id: '', cantidad: '', motivo: '', series: [] });
    setSerieOpciones([]);
    setPaginacionSeriesBaja(null);
    secuenciaSeriesBaja.current += 1;
    setAccionError('');
  }

  async function registrarBaja(event) {
    event.preventDefault();
    if (!baja || readOnly) return;
    setGuardando(true);
    setAccionError('');
    try {
      const resultado = await apiRequest(`/inventario/lotes/${baja.id}/bajas`, {
        token,
        method: 'POST',
        body: {
          almacen_id: idDeFormulario(bajaValores.almacen_id, 'almacén'),
          cantidad: String(bajaValores.cantidad),
          motivo: bajaValores.motivo.trim(),
          clave_idempotencia: crearClave(),
          ...(bajaValores.series.length ? { series: bajaValores.series.map(Number) } : {}),
        },
      });
      onNotice?.({ type: 'success', text: resultado?.message || 'Baja registrada en el kardex.' });
      setBaja(null);
      await cargar(pagina);
    } catch (fallo) {
      setAccionError(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  async function guardarAlertas(event) {
    event.preventDefault();
    const valores = dias.split(',').map((valor) => valor.trim()).filter(Boolean);
    const numeros = valores.map(Number);
    if (!numeros.length || numeros.some((valor) => !Number.isInteger(valor) || valor < 1 || valor > 365) || new Set(numeros).size !== numeros.length) {
      setError('Indica entre 1 y 12 días enteros, sin duplicados y dentro del rango 1–365.');
      return;
    }
    setGuardando(true);
    setError('');
    try {
      const respuesta = await apiRequest('/inventario/vencimientos/alertas', { token, method: 'PUT', body: { dias_anticipacion: numeros } });
      setDias(respuesta.dias_anticipacion.join(', '));
      onNotice?.({ type: 'success', text: 'Alertas de vencimiento actualizadas.' });
      await cargar(1, {});
    } catch (fallo) {
      setError(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  async function cargarExistencias(event) {
    event?.preventDefault();
    setCargandoExistencias(true);
    setAccionError('');
    setLineasTransicion([]);
    try {
      const productoId = idDeFormulario(transicionProducto, 'producto');
      const primera = await apiRequest(`/inventario/existencias?producto_id=${productoId}&solo_con_saldo=1&por_pagina=100`, { token });
      const filasExistencias = collectionFrom(primera, 'existencias');
      const ultimaPagina = paginationFrom(primera, 'existencias')?.last_page ?? 1;
      for (let numero = 2; numero <= ultimaPagina; numero += 1) {
        const paginaSiguiente = await apiRequest(`/inventario/existencias?producto_id=${productoId}&solo_con_saldo=1&por_pagina=100&page=${numero}`, { token });
        filasExistencias.push(...collectionFrom(paginaSiguiente, 'existencias'));
      }
      if (!filasExistencias.length) throw new Error('El producto no tiene saldos positivos que requieran transición.');
      setLineasTransicion(filasExistencias.map((fila) => ({
        almacen_id: Number(fila.almacen_id), almacen_codigo: fila.almacen?.codigo, almacen_nombre: fila.almacen?.nombre,
        cantidad_sistema: String(fila.cantidad), cantidad_contada: '', lotes: [nuevaFilaLote()], seriesTexto: '',
      })));
      claveTransicion.current = null;
    } catch (fallo) {
      setAccionError(fallo.message);
    } finally {
      setCargandoExistencias(false);
    }
  }

  function editarTransicion(actualizar) {
    claveTransicion.current = null;
    actualizar();
  }

  function cambiarLinea(indice, campo, valor) {
    editarTransicion(() => setLineasTransicion((actuales) => actuales.map((linea, i) => i === indice ? { ...linea, [campo]: valor } : linea)));
  }

  function cambiarLote(indiceLinea, indiceLote, campo, valor) {
    editarTransicion(() => setLineasTransicion((actuales) => actuales.map((linea, i) => i !== indiceLinea ? linea : {
      ...linea,
      lotes: linea.lotes.map((lote, j) => j === indiceLote ? { ...lote, [campo]: valor } : lote),
    })));
  }

  async function ejecutarTransicion(event) {
    event.preventDefault();
    if (!puedeTransicionar || readOnly) return;
    setGuardando(true);
    setAccionError('');
    try {
      const productoId = idDeFormulario(transicionProducto, 'producto');
      const detalles = lineasTransicion.map((linea) => ({
        almacen_id: linea.almacen_id,
        cantidad_contada: linea.cantidad_contada,
        ...(opcionesTransicion.lotes ? { lotes: linea.lotes.map((lote) => ({
          codigo_lote: lote.codigo_lote.trim(),
          cantidad: lote.cantidad,
          fecha_ingreso: lote.fecha_ingreso,
          ...(opcionesTransicion.vencimientos ? { fecha_vencimiento: lote.fecha_vencimiento } : {}),
          ...(opcionesTransicion.series ? { series: listarLineas(lote.seriesTexto) } : {}),
        })) } : {}),
        ...(!opcionesTransicion.lotes && opcionesTransicion.series ? { series: listarLineas(linea.seriesTexto) } : {}),
      }));
      const payload = {
        producto_id: productoId,
        controla_lotes: opcionesTransicion.lotes,
        controla_vencimientos: opcionesTransicion.vencimientos,
        controla_series: opcionesTransicion.series,
        clave_idempotencia: claveTransicion.current ?? crearClave(),
        motivo: motivoTransicion.trim(),
        detalles,
      };
      claveTransicion.current = payload.clave_idempotencia;
      const respuesta = await apiRequest('/inventario/trazabilidad/transiciones', { token, method: 'POST', body: payload });
      onNotice?.({ type: 'success', text: respuesta?.message || 'Saldos históricos conciliados con su identificación física.' });
      setLineasTransicion([]);
      setMotivoTransicion('');
      claveTransicion.current = null;
    } catch (fallo) {
      setAccionError(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  if (!puedeVer) return <section className="page-shell"><div className="empty-state"><strong>Consulta de inventario no autorizada</strong><p>Solicita el permiso inventario.ver para revisar la trazabilidad.</p></div></section>;

  return <section className="page-shell inventario-trazabilidad-page">
    <div className="page-heading"><div><span className="eyebrow">ALMACENES · IDENTIDAD FÍSICA</span><h1>Trazabilidad de inventario</h1><p>Lotes, series, vencimientos y transición contada de saldos históricos. El stock físico y el kardex permanecen bajo los movimientos originales.</p></div></div>
    {readOnly && <p className="permission-note" role="status">Modo de solo lectura: puedes consultar lotes, series y vencimientos; las operaciones de escritura están deshabilitadas.</p>}
    <nav className="trace-tabs" aria-label="Secciones de trazabilidad">{SECCIONES.map(([id, etiqueta]) => <button type="button" key={id} className={seccion === id ? 'selected' : ''} aria-current={seccion === id ? 'page' : undefined} onClick={() => { setSeccion(id); setPagina(1); }}>{etiqueta}</button>)}</nav>

    {seccion === 'transicion' ? <section className="trace-card">
      <h2>Identificar saldos históricos</h2>
      <p>La transición exige contar y explicar cada saldo positivo de todos los almacenes. No crea existencias ni movimientos de kardex y no inventa lotes o series.</p>
      {!puedeTransicionar || readOnly ? <p className="permission-footnote">Se requiere inventario.trazabilidad.transicionar para ejecutar la transición.</p> : <>
        <form className="trace-form-row" onSubmit={cargarExistencias}><label>Producto ID<input inputMode="numeric" value={transicionProducto} onChange={(event) => { setTransicionProducto(event.target.value); setLineasTransicion([]); }} required /></label><button className="secondary-button" disabled={cargandoExistencias}>{cargandoExistencias ? 'Consultando…' : 'Consultar saldos'}</button></form>
        <div className="trace-options"><label><input type="checkbox" checked={opcionesTransicion.lotes} onChange={(event) => editarTransicion(() => setOpcionesTransicion((actual) => ({ ...actual, lotes: event.target.checked, vencimientos: event.target.checked && actual.vencimientos })))} /> Controlar lotes</label><label><input type="checkbox" checked={opcionesTransicion.vencimientos} disabled={!opcionesTransicion.lotes} onChange={(event) => editarTransicion(() => setOpcionesTransicion((actual) => ({ ...actual, vencimientos: event.target.checked })))} /> Controlar vencimientos</label><label><input type="checkbox" checked={opcionesTransicion.series} onChange={(event) => editarTransicion(() => setOpcionesTransicion((actual) => ({ ...actual, series: event.target.checked })))} /> Controlar series individuales</label></div>
        {!opcionesTransicion.lotes && !opcionesTransicion.series && <p className="trace-warning" role="alert">Activa el control de lotes o series para continuar.</p>}
        {lineasTransicion.length > 0 && <form className="trace-transition-form" onSubmit={ejecutarTransicion}>
          {lineasTransicion.map((linea, indice) => <fieldset className="trace-warehouse-count" key={linea.almacen_id}><legend>{linea.almacen_codigo} · {linea.almacen_nombre}</legend><p>Saldo de sistema: <strong>{linea.cantidad_sistema}</strong></p><label>Cantidad contada<input inputMode="decimal" value={linea.cantidad_contada} onChange={(event) => cambiarLinea(indice, 'cantidad_contada', event.target.value)} required /></label>
            {opcionesTransicion.lotes && <div className="trace-lots-editor"><div className="trace-section-title"><strong>Lotes físicos</strong><button type="button" className="text-button" onClick={() => editarTransicion(() => setLineasTransicion((actuales) => actuales.map((actual, i) => i === indice ? { ...actual, lotes: [...actual.lotes, nuevaFilaLote()] } : actual)))}>Agregar lote</button></div>
              {linea.lotes.map((lote, indiceLote) => <div className="trace-lot-inputs" key={`${indice}-${indiceLote}`}><label>Código<input value={lote.codigo_lote} onChange={(event) => cambiarLote(indice, indiceLote, 'codigo_lote', event.target.value)} maxLength="100" required /></label><label>Cantidad<input inputMode="decimal" value={lote.cantidad} onChange={(event) => cambiarLote(indice, indiceLote, 'cantidad', event.target.value)} required /></label><label>Ingreso real<input type="date" value={lote.fecha_ingreso} onChange={(event) => cambiarLote(indice, indiceLote, 'fecha_ingreso', event.target.value)} required /></label>{opcionesTransicion.vencimientos && <label>Vencimiento real<input type="date" value={lote.fecha_vencimiento} onChange={(event) => cambiarLote(indice, indiceLote, 'fecha_vencimiento', event.target.value)} required /></label>}{opcionesTransicion.series && <label className="trace-wide-field">Números de serie, uno por línea<textarea rows="3" value={lote.seriesTexto} onChange={(event) => cambiarLote(indice, indiceLote, 'seriesTexto', event.target.value)} required /></label>}{linea.lotes.length > 1 && <button type="button" className="text-button danger-link" onClick={() => editarTransicion(() => setLineasTransicion((actuales) => actuales.map((actual, i) => i === indice ? { ...actual, lotes: actual.lotes.filter((_, j) => j !== indiceLote) } : actual)))}>Quitar</button>}</div>)}
            </div>}
            {!opcionesTransicion.lotes && opcionesTransicion.series && <label>Números de serie, uno por línea<textarea rows="4" value={linea.seriesTexto} onChange={(event) => cambiarLinea(indice, 'seriesTexto', event.target.value)} required /></label>}
          </fieldset>)}
          <label>Motivo y referencia del conteo<textarea rows="3" value={motivoTransicion} onChange={(event) => { setMotivoTransicion(event.target.value); claveTransicion.current = null; }} maxLength="1000" required /></label>
          <button className="primary-button" disabled={guardando || !lineasTransicion.length || (!opcionesTransicion.lotes && !opcionesTransicion.series)}>{guardando ? 'Registrando…' : 'Registrar transición auditada'}</button>
        </form>}
      </>}
      {accionError && <p className="trace-error" role="alert">{accionError}</p>}
    </section> : <>
      <form className="trace-filters" onSubmit={(event) => { event.preventDefault(); const nuevos = { ...filtros }; setFiltrosAplicados(nuevos); cargar(1, nuevos); }}>
        {seccion !== 'vencimientos' && <><label>Producto ID<input inputMode="numeric" value={filtros.producto_id} onChange={(event) => setFiltros((actual) => ({ ...actual, producto_id: event.target.value }))} /></label><label>Almacén ID<input inputMode="numeric" value={filtros.almacen_id} onChange={(event) => setFiltros((actual) => ({ ...actual, almacen_id: event.target.value }))} /></label>{seccion === 'lotes' && <label>Estado<select value={filtros.estado} onChange={(event) => setFiltros((actual) => ({ ...actual, estado: event.target.value }))}><option value="">Todos</option><option value="disponible">Disponible</option><option value="cuarentena">Cuarentena</option><option value="baja">Baja</option></select></label>}</>}
        <button className="secondary-button" disabled={cargando}>{cargando ? 'Consultando…' : 'Buscar'}</button>
        <button type="button" className="text-button" disabled={cargando} onClick={() => { setFiltros({ producto_id: '', almacen_id: '', estado: '' }); setFiltrosAplicados({}); cargar(1, {}); }}>Limpiar</button>
      </form>
      {seccion === 'vencimientos' && <div className="trace-alert-settings"><p>Anticipaciones activas: <strong>{dias} días</strong></p>{puedeConfigurarAlertas && !readOnly && <form onSubmit={guardarAlertas}><label>Días de anticipación, separados por coma<input value={dias} onChange={(event) => setDias(event.target.value)} aria-describedby="trace-alert-hint" /></label><small id="trace-alert-hint">Por ejemplo: 30, 60, 90. Cada valor debe estar entre 1 y 365.</small><button className="secondary-button" disabled={guardando}>{guardando ? 'Guardando…' : 'Guardar alertas'}</button></form>}</div>}
      {error && <div className="notice error" role="alert"><p>{error}</p><button type="button" className="secondary-button" onClick={() => cargar(pagina)} disabled={cargando}>Reintentar</button></div>}
      {cargando && <div className="table-loading" role="status">Consultando trazabilidad…</div>}
      {!cargando && !error && seccion === 'lotes' && <div className="table-card"><div className="table-scroll"><table><caption className="sr-only">Lotes de la empresa activa</caption><thead><tr><th>Producto</th><th>Lote</th><th>Ingreso</th><th>Vencimiento</th><th>Estado</th><th>Saldo</th><th>Acciones</th></tr></thead><tbody>{filas.map((lote) => <tr key={lote.id}><td>{lote.producto?.codigo} · {lote.producto?.nombre}</td><td><button type="button" className="action-link" onClick={() => abrirLote(lote)}>{lote.codigo_lote}</button></td><td>{lote.fecha_ingreso}</td><td>{lote.fecha_vencimiento || 'Sin vencimiento'}</td><td>{lote.estado}</td><td>{lote.saldo_total}</td><td><div className="table-actions">{puedeGestionarLotes && !readOnly && lote.estado !== 'baja' && <button type="button" className="action-link" disabled={guardando} onClick={() => cambiarEstadoLote(lote, lote.estado === 'cuarentena' ? 'disponible' : 'cuarentena')}>{lote.estado === 'cuarentena' ? 'Liberar' : 'Cuarentena'}</button>}{puedeDarBaja && !readOnly && Number(lote.saldo_total) > 0 && lote.estado !== 'baja' && <button type="button" className="action-link danger-link" onClick={() => abrirBaja(lote)}>Dar de baja</button>}</div></td></tr>)}{!filas.length && <tr><td colSpan="7">No se encontraron lotes con estos filtros.</td></tr>}</tbody></table></div>{paginacion?.last_page > 1 && <div className="table-pagination"><button className="secondary-button" disabled={pagina <= 1 || cargando} onClick={() => cargar(pagina - 1)}>Anterior</button><span>Página {pagina} de {paginacion.last_page} · {paginacion.total} lotes</span><button className="secondary-button" disabled={pagina >= paginacion.last_page || cargando} onClick={() => cargar(pagina + 1)}>Siguiente</button></div>}</div>}
      {!cargando && !error && seccion === 'series' && <div className="table-card"><div className="table-scroll"><table><caption className="sr-only">Números de serie de la empresa activa</caption><thead><tr><th>Producto</th><th>Serie</th><th>Lote</th><th>Almacén</th><th>Estado</th></tr></thead><tbody>{filas.map((serie) => <tr key={serie.id}><td>{serie.producto?.codigo} · {serie.producto?.nombre}</td><td>{serie.numero_serie}</td><td>{serie.lote?.codigo_lote || '—'}</td><td>{serie.almacen?.codigo || 'Sin almacén'}</td><td>{serie.estado}</td></tr>)}{!filas.length && <tr><td colSpan="5">No se encontraron números de serie.</td></tr>}</tbody></table></div>{paginacion?.last_page > 1 && <div className="table-pagination"><button className="secondary-button" disabled={pagina <= 1 || cargando} onClick={() => cargar(pagina - 1)}>Anterior</button><span>Página {pagina} de {paginacion.last_page} · {paginacion.total} series</span><button className="secondary-button" disabled={pagina >= paginacion.last_page || cargando} onClick={() => cargar(pagina + 1)}>Siguiente</button></div>}</div>}
      {!cargando && !error && seccion === 'vencimientos' && <div className="table-card"><div className="table-scroll"><table><caption className="sr-only">Lotes próximos a vencer</caption><thead><tr><th>Producto</th><th>Lote</th><th>Vence</th><th>Días</th><th>Almacenes y saldos</th><th>Estado</th></tr></thead><tbody>{filas.map((fila) => <tr key={fila.lote.id}><td>{fila.lote.producto?.codigo} · {fila.lote.producto?.nombre}</td><td><button type="button" className="action-link" onClick={() => abrirLote(fila.lote)}>{fila.lote.codigo_lote}</button></td><td>{fila.lote.fecha_vencimiento}</td><td>{fila.dias_para_vencer}</td><td>{(fila.lote.saldos ?? []).filter((saldo) => Number(saldo.cantidad) > 0).map((saldo) => `${saldo.almacen?.codigo}: ${saldo.cantidad}`).join(' · ') || fila.saldo_total}</td><td>{fila.lote.estado}</td></tr>)}{!filas.length && <tr><td colSpan="6">No hay lotes con vencimiento dentro de las anticipaciones configuradas.</td></tr>}</tbody></table></div></div>}
    </>}

    {detalleLote && <div className="modal-backdrop"><section className="modal-card trace-detail-modal" role="dialog" aria-modal="true" aria-labelledby="trace-detail-title"><header className="modal-head"><div><span className="eyebrow">HISTORIAL INMUTABLE</span><h2 id="trace-detail-title">Lote {detalleLote.lote?.codigo_lote}</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" onClick={() => setDetalleLote(null)} aria-label="Cerrar detalle del lote">×</button></header>{cargandoDetalle ? <p role="status">Cargando historial…</p> : <><p>{detalleLote.lote?.producto?.nombre} · {detalleLote.lote?.estado}</p><h3>Saldos por almacén</h3><ul>{(detalleLote.lote?.saldos ?? []).map((saldo) => <li key={saldo.id}>{saldo.almacen?.codigo} · {saldo.cantidad}</li>)}</ul><h3>Eventos</h3><ul>{collectionFrom(detalleLote, 'eventos').map((evento) => <li key={evento.id}>{evento.tipo} · {evento.created_at} · {evento.motivo}</li>)}</ul><h3>Movimientos</h3><ul>{collectionFrom(detalleLote, 'movimientos').map((fila) => <li key={fila.id}>{fila.movimiento?.tipo} · {fila.movimiento?.created_at} · {fila.cantidad} · {fila.sentido}{fila.seleccion_manual ? ` · selección manual (${fila.motivo_seleccion})` : ''}</li>)}</ul></>}{accionError && <p className="trace-error" role="alert">{accionError}</p>}</section></div>}
    {baja && <div className="modal-backdrop"><section className="modal-card" role="dialog" aria-modal="true" aria-labelledby="trace-writeoff-title"><header className="modal-head"><div><span className="eyebrow">MOVIMIENTO COMPENSATORIO</span><h2 id="trace-writeoff-title">Baja del lote {baja.codigo_lote}</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" onClick={() => { secuenciaSeriesBaja.current += 1; setBaja(null); }} aria-label="Cerrar baja">×</button></header><form className="stack-form" onSubmit={registrarBaja}><label>Almacén<select required value={bajaValores.almacen_id} onChange={(event) => {
    const almacenId = event.target.value;
    setBajaValores((actual) => ({ ...actual, almacen_id: almacenId, series: [] }));
    setSerieOpciones([]);
    setPaginacionSeriesBaja(null);
    setAccionError('');
    if (almacenId) cargarSeriesBaja(baja, almacenId, 1);
  }}><option value="">Selecciona almacén</option>{(baja.saldos ?? []).filter((saldo) => Number(saldo.cantidad) > 0).map((saldo) => <option key={saldo.almacen_id} value={saldo.almacen_id}>{saldo.almacen?.codigo} · {saldo.cantidad}</option>)}</select></label><label>Cantidad a dar de baja<input inputMode="decimal" required value={bajaValores.cantidad} onChange={(event) => setBajaValores((actual) => ({ ...actual, cantidad: event.target.value }))} /></label>{baja.producto?.controla_series && <label>Series individuales<select multiple value={bajaValores.series} onChange={(event) => {
      const idsDeLaPagina = new Set(serieOpciones.map((serie) => String(serie.id)));
      const seleccionPagina = Array.from(event.target.selectedOptions, (option) => option.value);
      setBajaValores((actual) => ({ ...actual, series: [...actual.series.filter((id) => !idsDeLaPagina.has(String(id))), ...seleccionPagina] }));
    }}>{serieOpciones.filter((serie) => serie.lote_id === baja.id && (!bajaValores.almacen_id || String(serie.almacen_id) === bajaValores.almacen_id)).map((serie) => <option key={serie.id} value={serie.id}>{serie.numero_serie}</option>)}</select></label>}{cargandoSeriesBaja && <p role="status">Consultando series del almacén…</p>}{baja.producto?.controla_series && <><p>{bajaValores.series.length} series seleccionadas.</p>{paginacionSeriesBaja?.last_page > 1 && <div className="table-pagination"><button type="button" className="secondary-button" disabled={cargandoSeriesBaja || paginacionSeriesBaja.current_page <= 1} onClick={() => cargarSeriesBaja(baja, bajaValores.almacen_id, paginacionSeriesBaja.current_page - 1)}>Anterior</button><span>Página {paginacionSeriesBaja.current_page} de {paginacionSeriesBaja.last_page} · {paginacionSeriesBaja.total} series</span><button type="button" className="secondary-button" disabled={cargandoSeriesBaja || paginacionSeriesBaja.current_page >= paginacionSeriesBaja.last_page} onClick={() => cargarSeriesBaja(baja, bajaValores.almacen_id, paginacionSeriesBaja.current_page + 1)}>Siguiente</button></div>}</>}<label>Motivo<textarea rows="3" required value={bajaValores.motivo} onChange={(event) => setBajaValores((actual) => ({ ...actual, motivo: event.target.value }))} /></label>{accionError && <p className="trace-error" role="alert">{accionError}</p>}<div className="form-actions"><button type="button" className="secondary-button" onClick={() => { secuenciaSeriesBaja.current += 1; setBaja(null); }}>Cancelar</button><button className="primary-button" disabled={guardando}>{guardando ? 'Registrando…' : 'Registrar baja'}</button></div></form></section></div>}
  </section>;
}
