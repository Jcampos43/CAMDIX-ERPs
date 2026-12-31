import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import './inventario-ajustes.css';
import './inventario-ajustes-export.css';
import './operaciones-compactas.css';

const FORMULARIO_VACIO = { almacen_id: '', producto_id: '', cantidad_contada: '', observacion: '' };
const FORMATO_CANTIDAD = /^\d{1,16}(?:\.\d{1,6})?$/;

function unidades(value) {
  const texto = String(value ?? '').trim();
  if (!FORMATO_CANTIDAD.test(texto)) return null;
  const [entero = '0', decimal = ''] = texto.split('.');
  return BigInt(entero || '0') * 1000000n + BigInt((decimal + '000000').slice(0, 6));
}

function textoUnidades(valor) {
  const entero = valor / 1000000n;
  const decimal = (valor % 1000000n).toString().padStart(6, '0').replace(/0+$/, '');
  return decimal ? `${entero}.${decimal}` : String(entero);
}

function fechaISO(valor) {
  return /^\d{4}-\d{2}-\d{2}$/.test(String(valor ?? ''));
}

function nuevaFilaLote() {
  return { codigo_lote: '', cantidad: '', fecha_ingreso: '', fecha_vencimiento: '', existente: false, clave: crypto.randomUUID() };
}

function nuevaFilaSerie() {
  return { numero_serie: '', codigo_lote: '', observada: true, existente: false, clave: crypto.randomUUID() };
}

async function consultarColeccionCompleta(endpoint, token, clave) {
  const filas = [];
  let pagina = 1;
  let ultimaPagina = 1;
  do {
    const separador = endpoint.includes('?') ? '&' : '?';
    const resultado = await apiRequest(`${endpoint}${separador}por_pagina=100&page=${pagina}`, { token });
    filas.push(...collectionFrom(resultado, clave));
    ultimaPagina = Math.max(1, Number(paginationFrom(resultado, clave)?.last_page ?? 1));
    pagina += 1;
    if (pagina > 501) throw new Error('El conteo excede el límite de registros que la pantalla puede cargar de una vez. Aplica filtros más específicos.');
  } while (pagina <= ultimaPagina);

  return filas;
}

function mensajeDeAjuste(ajuste) {
  return `${ajuste.almacen?.codigo ? `${ajuste.almacen.codigo} · ` : ''}${ajuste.almacen?.nombre || `Almacén ${ajuste.almacen_id}`} · ${ajuste.producto?.codigo ? `${ajuste.producto.codigo} · ` : ''}${ajuste.producto?.nombre || `Producto ${ajuste.producto_id}`}`;
}

export default function InventarioAjustesPage({ token, company, permissions, readOnly = false, onNotice }) {
  const puedeContar = !readOnly && permissions?.includes('inventario.contar');
  const puedeResolver = !readOnly && permissions?.includes('inventario.ajustar') && permissions?.includes('inventario.aprobar_ajustes');
  const puedeExportar = permissions?.includes('inventario.ver') && permissions?.includes('reportes.exportar');
  const [filtro, setFiltro] = useState('');
  const [desde, setDesde] = useState('');
  const [hasta, setHasta] = useState('');
  const [pagina, setPagina] = useState(1);
  const [resultado, setResultado] = useState(null);
  const [cargando, setCargando] = useState(true);
  const [errorCarga, setErrorCarga] = useState('');
  const [errorExportacion, setErrorExportacion] = useState('');
  const [exportando, setExportando] = useState(false);
  const [formularioAbierto, setFormularioAbierto] = useState(false);
  const [formulario, setFormulario] = useState(FORMULARIO_VACIO);
  const [producto, setProducto] = useState(null);
  const [existencia, setExistencia] = useState(null);
  const [filasLotes, setFilasLotes] = useState([]);
  const [filasSeries, setFilasSeries] = useState([]);
  const [cargandoFuentes, setCargandoFuentes] = useState(false);
  const [errorFuentes, setErrorFuentes] = useState('');
  const [errorFormulario, setErrorFormulario] = useState('');
  const [guardando, setGuardando] = useState(false);
  const [observacionRechazo, setObservacionRechazo] = useState('');
  const [accionAjuste, setAccionAjuste] = useState('');
  const [errorAccion, setErrorAccion] = useState('');
  const [detalle, setDetalle] = useState(null);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [errorDetalle, setErrorDetalle] = useState('');
  const [stockActualDetalle, setStockActualDetalle] = useState(null);
  const [costoAprobacion, setCostoAprobacion] = useState('');
  const secuenciaLista = useRef(0);
  const secuenciaFuentes = useRef(0);
  const secuenciaDetalle = useRef(0);

  const ajustes = collectionFrom(resultado, 'ajustes');
  const paginacion = paginationFrom(resultado, 'ajustes');

  const cargar = useCallback(async () => {
    const solicitud = ++secuenciaLista.current;
    setCargando(true);
    setErrorCarga('');
    try {
      const parametros = new URLSearchParams({ page: String(pagina), por_pagina: '25' });
      if (filtro) parametros.set('estado', filtro);
      if (desde) parametros.set('desde', desde);
      if (hasta) parametros.set('hasta', hasta);
      const respuesta = await apiRequest(`/inventario/ajustes?${parametros}`, { token });
      if (solicitud === secuenciaLista.current) setResultado(respuesta);
    } catch (fallo) {
      if (solicitud === secuenciaLista.current) setErrorCarga(fallo.message);
    } finally {
      if (solicitud === secuenciaLista.current) setCargando(false);
    }
  }, [desde, hasta, filtro, pagina, token]);

  useEffect(() => {
    // La lista se sincroniza con la API cuando cambian filtros, empresa o página.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    cargar();
    return () => { secuenciaLista.current += 1; };
  }, [cargar, company?.id]);

  async function exportarConteos() {
    if (!puedeExportar || exportando) return;
    setExportando(true);
    setErrorExportacion('');
    try {
      const parametros = new URLSearchParams();
      if (filtro) parametros.set('estado', filtro);
      if (desde) parametros.set('desde', desde);
      if (hasta) parametros.set('hasta', hasta);
      const sufijo = parametros.size > 0 ? `?${parametros.toString()}` : '';
      const archivo = await apiBlob(`/inventario/ajustes/exportar${sufijo}`, { token });
      const url = URL.createObjectURL(archivo);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = 'conteos_inventario.csv';
      enlace.click();
      URL.revokeObjectURL(url);
    } catch (fallo) {
      setErrorExportacion(fallo.message || 'No se pudo exportar el historial de conteos.');
    } finally {
      setExportando(false);
    }
  }

  async function cargarFuentes(almacenId, productoId) {
    const solicitud = ++secuenciaFuentes.current;
    if (!almacenId || !productoId) {
      setProducto(null);
      setExistencia(null);
      setFilasLotes([]);
      setFilasSeries([]);
      setErrorFuentes('');
      return;
    }
    setCargandoFuentes(true);
    setErrorFuentes('');
    setProducto(null);
    setExistencia(null);
    setFilasLotes([]);
    setFilasSeries([]);
    try {
      const [productoResultado, existenciasResultado] = await Promise.all([
        apiRequest(`/productos/${productoId}`, { token }),
        apiRequest(`/inventario/existencias?almacen_id=${almacenId}&producto_id=${productoId}&por_pagina=1`, { token }),
      ]);
      if (solicitud !== secuenciaFuentes.current) return;
      const actual = productoResultado?.producto ?? null;
      const saldo = collectionFrom(existenciasResultado, 'existencias').find((fila) => String(fila.almacen_id) === String(almacenId) && String(fila.producto_id) === String(productoId)) ?? null;
      let lotes = [];
      let series = [];
      if (actual?.controla_lotes) {
        const filas = await consultarColeccionCompleta(`/inventario/lotes?producto_id=${productoId}&almacen_id=${almacenId}`, token, 'lotes');
        lotes = filas.map((fila) => ({
          codigo_lote: fila.codigo_lote,
          cantidad: '',
          fecha_ingreso: fila.fecha_ingreso || '',
          fecha_vencimiento: fila.fecha_vencimiento || '',
          existente: true,
          saldoSistema: String(fila.saldos?.find((item) => String(item.almacen_id) === String(almacenId))?.cantidad ?? '0.000000'),
          clave: `lote-${fila.id}`,
        }));
      }
      if (actual?.controla_series) {
        const filas = await consultarColeccionCompleta(`/inventario/series?producto_id=${productoId}&almacen_id=${almacenId}`, token, 'series');
        series = filas.map((fila) => ({
          numero_serie: fila.numero_serie,
          codigo_lote: fila.lote?.codigo_lote || '',
          observada: false,
          existente: true,
          estado: fila.estado,
          clave: `serie-${fila.id}`,
        }));
      }
      if (solicitud !== secuenciaFuentes.current) return;
      setProducto(actual);
      setExistencia(saldo ?? { cantidad: '0.000000', costo_promedio: '0.0000000000' });
      setFilasLotes(lotes);
      setFilasSeries(series);
    } catch (fallo) {
      if (solicitud === secuenciaFuentes.current) setErrorFuentes(fallo.message);
    } finally {
      if (solicitud === secuenciaFuentes.current) setCargandoFuentes(false);
    }
  }

  function abrirFormulario() {
    setFormulario({ ...FORMULARIO_VACIO });
    setProducto(null);
    setExistencia(null);
    setFilasLotes([]);
    setFilasSeries([]);
    setErrorFormulario('');
    setErrorFuentes('');
    setFormularioAbierto(true);
  }

  function cerrarFormulario() {
    secuenciaFuentes.current += 1;
    setFormularioAbierto(false);
    setErrorFormulario('');
  }

  function actualizarSeleccion(campo, valor) {
    const siguiente = { ...formulario, [campo]: valor };
    setFormulario(siguiente);
    setErrorFormulario('');
    if (siguiente.almacen_id && siguiente.producto_id) cargarFuentes(siguiente.almacen_id, siguiente.producto_id);
    else {
      secuenciaFuentes.current += 1;
      setProducto(null);
      setExistencia(null);
      setFilasLotes([]);
      setFilasSeries([]);
      setErrorFuentes('');
    }
  }

  function cambiarFilaLote(clave, campo, valor) {
    setFilasLotes((actuales) => actuales.map((fila) => fila.clave === clave ? { ...fila, [campo]: valor } : fila));
    setErrorFormulario('');
  }

  function cambiarFilaSerie(clave, campo, valor) {
    setFilasSeries((actuales) => actuales.map((fila) => fila.clave === clave ? { ...fila, [campo]: valor } : fila));
    setErrorFormulario('');
  }

  function formarCaptura() {
    if (!producto) throw new Error('Carga primero el producto y sus datos de inventario.');
    const lotesActivos = filasLotes.filter((fila) => fila.codigo_lote.trim() !== '');
    const seriesObservadas = filasSeries.filter((fila) => fila.observada && fila.numero_serie.trim() !== '');
    const controlaLotes = Boolean(producto.controla_lotes);
    const controlaSeries = Boolean(producto.controla_series);
    let cantidadContada = formulario.cantidad_contada.trim();

    if (controlaLotes) {
      if (lotesActivos.length !== filasLotes.length) throw new Error('Completa el código de cada lote o elimina la fila nueva vacía.');
      const codigos = lotesActivos.map((fila) => fila.codigo_lote.trim());
      if (new Set(codigos).size !== codigos.length) throw new Error('No repitas códigos de lote en el mismo conteo.');
      let suma = 0n;
      for (const fila of lotesActivos) {
        const valor = unidades(fila.cantidad);
        if (valor === null) throw new Error(`Ingresa una cantidad válida para el lote ${fila.codigo_lote}.`);
        if (!fila.existente && valor === 0n) throw new Error(`El lote nuevo ${fila.codigo_lote} requiere unidades contadas.`);
        if (!fila.existente && !fechaISO(fila.fecha_ingreso)) throw new Error(`Indica una fecha de ingreso válida para el lote nuevo ${fila.codigo_lote}.`);
        if (producto.controla_vencimientos && !fechaISO(fila.fecha_vencimiento)) throw new Error(`Indica el vencimiento de ${fila.codigo_lote}.`);
        if (fila.fecha_ingreso && !fechaISO(fila.fecha_ingreso)) throw new Error(`La fecha de ingreso del lote ${fila.codigo_lote} no es válida.`);
        if (fila.fecha_vencimiento && !fechaISO(fila.fecha_vencimiento)) throw new Error(`La fecha de vencimiento del lote ${fila.codigo_lote} no es válida.`);
        if (fila.fecha_ingreso && fila.fecha_vencimiento && fila.fecha_vencimiento < fila.fecha_ingreso) throw new Error(`El vencimiento de ${fila.codigo_lote} no puede ser anterior a su ingreso.`);
        if (controlaSeries && valor % 1000000n !== 0n) throw new Error(`El lote ${fila.codigo_lote} requiere una cantidad entera porque el producto controla series.`);
        suma += valor;
      }
      cantidadContada = textoUnidades(suma);
    }

    if (controlaSeries) {
      const seriales = seriesObservadas.map((fila) => fila.numero_serie.trim());
      if (new Set(seriales).size !== seriales.length) throw new Error('No repitas números de serie en el conteo.');
      if (filasSeries.some((fila) => fila.observada && fila.numero_serie.trim() === '')) throw new Error('Completa o desmarca cada serie observada sin número.');
      if (controlaLotes) {
        const codigosConSaldo = new Set(lotesActivos.filter((fila) => unidades(fila.cantidad) > 0n).map((fila) => fila.codigo_lote.trim()));
        const conteos = new Map();
        for (const serie of seriesObservadas) {
          const codigo = serie.codigo_lote.trim();
          if (!codigosConSaldo.has(codigo)) throw new Error(`Asigna la serie ${serie.numero_serie} a un lote con saldo contado.`);
          conteos.set(codigo, (conteos.get(codigo) ?? 0) + 1);
        }
        for (const lote of lotesActivos) {
          const cantidad = unidades(lote.cantidad);
          if (cantidad % 1000000n !== 0n) throw new Error(`El conteo del lote ${lote.codigo_lote} debe ser entero al controlar series.`);
          if ((conteos.get(lote.codigo_lote.trim()) ?? 0) !== Number(cantidad / 1000000n)) throw new Error(`La cantidad de series del lote ${lote.codigo_lote} debe coincidir con su cantidad contada.`);
        }
      }
      cantidadContada = String(seriesObservadas.length);
      const esperado = unidades(controlaLotes ? cantidadContada : String(seriesObservadas.length));
      if (esperado === null || esperado % 1000000n !== 0n) throw new Error('Las series requieren cantidades enteras.');
    } else if (!controlaLotes && unidades(cantidadContada) === null) {
      throw new Error('Indica una cantidad contada válida con hasta seis decimales.');
    }

    const total = unidades(cantidadContada);
    if (total === null) throw new Error('La cantidad contada no es válida.');

    const cuerpo = {
      almacen_id: Number(formulario.almacen_id),
      producto_id: Number(formulario.producto_id),
      cantidad_contada: cantidadContada,
      observacion: formulario.observacion.trim() || null,
    };
    if (controlaLotes) {
      cuerpo.lotes = lotesActivos.map((fila) => ({
        codigo_lote: fila.codigo_lote.trim(),
        cantidad: fila.cantidad.trim(),
        ...(fila.fecha_ingreso ? { fecha_ingreso: fila.fecha_ingreso } : {}),
        ...(fila.fecha_vencimiento ? { fecha_vencimiento: fila.fecha_vencimiento } : {}),
      }));
    }
    if (controlaSeries) {
      cuerpo.series = seriesObservadas.map((fila) => ({
        numero_serie: fila.numero_serie.trim(),
        ...(controlaLotes ? { codigo_lote: fila.codigo_lote.trim() } : {}),
      }));
    }
    return cuerpo;
  }

  async function registrarConteo(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (!puedeContar) return;
    let cuerpo;
    try {
      if (!formulario.almacen_id || !formulario.producto_id) throw new Error('Selecciona el almacén y el producto inventariable.');
      if (cargandoFuentes || errorFuentes || !producto) throw new Error('Carga de nuevo el producto y sus lotes o series antes de guardar.');
      cuerpo = formarCaptura();
    } catch (fallo) {
      setErrorFormulario(fallo.message);
      return;
    }

    setGuardando(true);
    try {
      const respuesta = await apiRequest('/inventario/ajustes', { token, method: 'POST', body: cuerpo });
      setFormularioAbierto(false);
      onNotice?.({ type: 'success', text: respuesta?.message || 'Conteo registrado y pendiente de aprobación.' });
      await cargar();
    } catch (fallo) {
      setErrorFormulario(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  async function abrirDetalle(ajuste) {
    const solicitud = ++secuenciaDetalle.current;
    setDetalle(null);
    setStockActualDetalle(null);
    setErrorDetalle('');
    setCostoAprobacion('');
    setCargandoDetalle(true);
    try {
      const [detalleRespuesta, existenciaRespuesta] = await Promise.all([
        apiRequest(`/inventario/ajustes/${ajuste.id}`, { token }),
        apiRequest(`/inventario/existencias?almacen_id=${ajuste.almacen_id}&producto_id=${ajuste.producto_id}&por_pagina=1`, { token }),
      ]);
      if (solicitud !== secuenciaDetalle.current) return;
      const ajusteCompleto = detalleRespuesta?.ajuste ?? null;
      const saldo = collectionFrom(existenciaRespuesta, 'existencias').find((fila) => String(fila.almacen_id) === String(ajuste.almacen_id) && String(fila.producto_id) === String(ajuste.producto_id)) ?? null;
      setDetalle(ajusteCompleto);
      setStockActualDetalle(saldo ?? { cantidad: '0.000000', costo_promedio: '0.0000000000' });
    } catch (fallo) {
      if (solicitud === secuenciaDetalle.current) setErrorDetalle(fallo.message);
    } finally {
      if (solicitud === secuenciaDetalle.current) setCargandoDetalle(false);
    }
  }

  async function resolverAjuste(modo) {
    if (!detalle || !puedeResolver) return;
    setAccionAjuste(modo);
    setErrorAccion('');
    try {
      const body = modo === 'aprobar'
        ? (requiereCostoAprobacion ? { costo_unitario: costoAprobacion.trim() } : {})
        : { motivo_rechazo: observacionRechazo.trim() };
      if (modo === 'aprobar' && requiereCostoAprobacion && !/^(?:\d{1,14})(?:\.\d{1,10})?$/.test(costoAprobacion.trim())) {
        throw new Error('Indica el costo unitario con hasta diez decimales para este ingreso de existencias.');
      }
      if (modo === 'rechazar' && observacionRechazo.trim().length < 3) throw new Error('Indica el motivo del rechazo (mínimo 3 caracteres).');
      const respuesta = await apiRequest(`/inventario/ajustes/${detalle.id}/${modo}`, { token, method: 'POST', body });
      onNotice?.({ type: 'success', text: respuesta?.message || (modo === 'aprobar' ? 'Ajuste aplicado correctamente.' : 'Conteo rechazado.') });
      setDetalle(null);
      setObservacionRechazo('');
      await cargar();
    } catch (fallo) {
      setErrorAccion(fallo.message);
    } finally {
      setAccionAjuste('');
    }
  }

  const cantidadLotes = filasLotes.reduce((suma, fila) => suma + (unidades(fila.cantidad) ?? 0n), 0n);
  const cantidadSeries = filasSeries.filter((fila) => fila.observada && fila.numero_serie.trim() !== '').length;
  const tieneLotes = Boolean(producto?.controla_lotes);
  const tieneSeries = Boolean(producto?.controla_series);
  const codigosLoteConSaldo = filasLotes.filter((fila) => (unidades(fila.cantidad) ?? 0n) > 0n).map((fila) => fila.codigo_lote.trim()).filter(Boolean);
  const cantidadActual = unidades(stockActualDetalle?.cantidad ?? detalle?.cantidad_sistema ?? '0') ?? 0n;
  const cantidadContadaDetalle = unidades(detalle?.cantidad_contada ?? '0') ?? 0n;
  const requiereCostoAprobacion = Boolean(stockActualDetalle
    && String(stockActualDetalle.costo_promedio ?? '0') === '0.0000000000'
    && cantidadContadaDetalle > cantidadActual);

  return <section className="content-page inventory-adjustments-page" aria-labelledby="inventory-adjustments-title">
    <header className="page-heading"><div><span className="eyebrow">ALMACENES</span><h1 id="inventory-adjustments-title">Conteos y ajustes</h1><p>Registra el conteo físico por almacén. El inventario solo cambia cuando otra persona autorizada aprueba el ajuste.</p></div>{puedeContar && <button type="button" className="primary-button" onClick={abrirFormulario}>Registrar conteo</button>}</header>
    {puedeExportar && <div className="inventory-adjustments-export"><button type="button" className="secondary-button" onClick={exportarConteos} disabled={exportando} aria-busy={exportando}>{exportando ? 'Exportando…' : 'Exportar conteos CSV'}</button>{errorExportacion && <p role="alert">{errorExportacion}</p>}</div>}
    {!puedeContar && <div className="inline-info" role="status">Tienes permiso de consulta, pero no `inventario.contar`; por eso no puedes registrar conteos.</div>}
    {!puedeResolver && <div className="inline-info" role="status">Para resolver conteos se requieren `inventario.ajustar` e `inventario.aprobar_ajustes`. La API vuelve a validar ambos permisos.</div>}

    {formularioAbierto && <section className="table-card inventory-adjustments-form" aria-labelledby="inventory-adjustments-form-title">
      <header className="inventory-adjustments-form-heading"><div><h2 id="inventory-adjustments-form-title">Nuevo conteo físico</h2><p>El conteo crea una solicitud pendiente; no modifica existencias ni kardex hasta que otra persona la apruebe.</p></div><button type="button" className="icon-button" aria-label="Cerrar formulario de conteo" onClick={cerrarFormulario} disabled={guardando}>×</button></header>
      <form className="inventory-adjustments-form-body" onSubmit={registrarConteo}>
        <div className="inventory-adjustments-selectors">
          <label className="form-field"><span>Almacén <b aria-hidden="true">*</b></span><SelectorRemoto id="ajuste-almacen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacén" value={formulario.almacen_id} required disabled={guardando} onChange={(valor) => actualizarSeleccion('almacen_id', valor)} /></label>
          <label className="form-field"><span>Producto inventariable <b aria-hidden="true">*</b></span><SelectorRemoto id="ajuste-producto" token={token} endpoint="/productos?tipo=producto&controla_existencias=1&activo=1" collectionKey="productos" optionLabel="nombre" label="Producto inventariable" value={formulario.producto_id} required disabled={guardando} onChange={(valor) => actualizarSeleccion('producto_id', valor)} /></label>
        </div>
        {cargandoFuentes && <div className="table-loading" role="status"><span className="spinner" /> Consultando saldo y trazabilidad actual…</div>}
        {errorFuentes && <div className="inventory-adjustments-error" role="alert"><span>{errorFuentes}</span><button type="button" className="secondary-button" onClick={() => cargarFuentes(formulario.almacen_id, formulario.producto_id)} disabled={cargandoFuentes}>Reintentar carga</button></div>}
        {producto && !cargandoFuentes && !errorFuentes && <>
          <div className="inventory-count-context"><span>Saldo del sistema en este almacén</span><strong>{existencia?.cantidad ?? '0.000000'}</strong><span>Costo promedio ponderado</span><strong>{existencia?.costo_promedio ?? '0.0000000000'}</strong></div>
          {!tieneLotes && !tieneSeries && <label className="form-field"><span>Cantidad contada <b aria-hidden="true">*</b></span><input aria-label="Cantidad contada" inputMode="decimal" value={formulario.cantidad_contada} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad_contada: event.target.value }))} placeholder="0" disabled={guardando} required /></label>}
          {tieneLotes && <fieldset className="inventory-count-trace"><legend>Lotes observados</legend><p>Se incluyen los lotes con saldo del sistema y los lotes nuevos encontrados. Asigna cero a los que no se encontraron. Las fechas de lotes existentes se conservan.</p><div className="inventory-count-lot-list">
            {filasLotes.map((fila) => <div className="inventory-count-lot" key={fila.clave}>
              <label><span>Código de lote{!fila.existente && <b aria-hidden="true"> *</b>}</span><input aria-label={`Código de lote ${fila.existente ? 'existente' : 'nuevo'}`} value={fila.codigo_lote} onChange={(event) => cambiarFilaLote(fila.clave, 'codigo_lote', event.target.value)} maxLength="100" disabled={guardando || fila.existente} required /></label>
              <label><span>Saldo sistema</span><input value={fila.saldoSistema ?? '0.000000'} readOnly aria-label={`Saldo del lote ${fila.codigo_lote || 'nuevo'}`} /></label>
              <label><span>Cantidad contada <b aria-hidden="true">*</b></span><input aria-label={`Cantidad contada del lote ${fila.codigo_lote || (fila.existente ? 'existente' : 'nuevo')}`} inputMode="decimal" value={fila.cantidad} onChange={(event) => cambiarFilaLote(fila.clave, 'cantidad', event.target.value)} placeholder="0" disabled={guardando} required /></label>
              <label><span>Ingreso real{!fila.existente && <b aria-hidden="true"> *</b>}</span><input type="date" aria-label={`Fecha de ingreso del lote ${fila.codigo_lote || (fila.existente ? 'existente' : 'nuevo')}`} value={fila.fecha_ingreso} onChange={(event) => cambiarFilaLote(fila.clave, 'fecha_ingreso', event.target.value)} disabled={guardando || fila.existente} required={!fila.existente} /></label>
              {producto.controla_vencimientos && <label><span>Vencimiento real <b aria-hidden="true">*</b></span><input type="date" aria-label={`Fecha de vencimiento del lote ${fila.codigo_lote || (fila.existente ? 'existente' : 'nuevo')}`} value={fila.fecha_vencimiento} onChange={(event) => cambiarFilaLote(fila.clave, 'fecha_vencimiento', event.target.value)} disabled={guardando || fila.existente} required /></label>}
              {!fila.existente && <button type="button" className="action-link danger-link" aria-label={`Quitar lote nuevo ${fila.codigo_lote || 'sin código'}`} onClick={() => setFilasLotes((actuales) => actuales.filter((actual) => actual.clave !== fila.clave))} disabled={guardando}>Quitar lote</button>}
            </div>)}
          </div><button type="button" className="secondary-button" onClick={() => setFilasLotes((actuales) => [...actuales, nuevaFilaLote()])} disabled={guardando}>Agregar lote observado</button>
          <p className="inventory-count-total">Cantidad contada total <strong>{textoUnidades(cantidadLotes)}</strong></p></fieldset>}
          {tieneSeries && <fieldset className="inventory-count-trace"><legend>Series observadas</legend><p>Marca únicamente las series que se encontraron físicamente. Las series no observadas se registran como faltantes en la propuesta del ajuste.</p>
            {filasSeries.filter((fila) => fila.existente).length > 0 && <div className="inventory-count-series-list"><div className="inventory-count-series-head"><span>Serie existente</span><span>Estado del sistema</span>{tieneLotes && <span>Lote</span>}<span>Observada</span></div>{filasSeries.filter((fila) => fila.existente).map((fila) => <div className="inventory-count-series-row" key={fila.clave}>
              <span>{fila.numero_serie}</span><span>{fila.estado}</span>{tieneLotes && <span>{fila.codigo_lote || 'Sin lote'}</span>}
              <label><span className="sr-only">Serie {fila.numero_serie} observada</span><input type="checkbox" checked={fila.observada} onChange={(event) => cambiarFilaSerie(fila.clave, 'observada', event.target.checked)} disabled={guardando || !['disponible', 'cuarentena'].includes(fila.estado)} /></label>
            </div>)}</div>}
            {filasSeries.filter((fila) => !fila.existente).map((fila) => <div className="inventory-count-new-series" key={fila.clave}>
              <label><span>Número de serie <b aria-hidden="true">*</b></span><input aria-label="Número de serie nueva" value={fila.numero_serie} onChange={(event) => cambiarFilaSerie(fila.clave, 'numero_serie', event.target.value)} maxLength="120" required disabled={guardando} /></label>
              {tieneLotes && <label><span>Lote de la serie <b aria-hidden="true">*</b></span><select aria-label={`Lote de la serie ${fila.numero_serie || 'nueva'}`} value={fila.codigo_lote} onChange={(event) => cambiarFilaSerie(fila.clave, 'codigo_lote', event.target.value)} disabled={guardando} required><option value="">Selecciona un lote con saldo</option>{codigosLoteConSaldo.map((codigo) => <option key={codigo} value={codigo}>{codigo}</option>)}</select></label>}
              <button type="button" className="action-link danger-link" onClick={() => setFilasSeries((actuales) => actuales.filter((actual) => actual.clave !== fila.clave))} disabled={guardando}>Quitar serie</button>
            </div>)}
            <button type="button" className="secondary-button" onClick={() => setFilasSeries((actuales) => [...actuales, nuevaFilaSerie()])} disabled={guardando}>Agregar serie observada</button>
            <p className="inventory-count-total">Unidades contadas por serie <strong>{cantidadSeries}</strong></p>
          </fieldset>}
          {(tieneLotes || tieneSeries) && <div className="inventory-count-total">Cantidad contada total <strong>{tieneLotes ? textoUnidades(cantidadLotes) : cantidadSeries}</strong></div>}
          <label className="form-field"><span>Observación</span><textarea aria-label="Observación del conteo" rows="3" maxLength="5000" value={formulario.observacion} onChange={(event) => setFormulario((actual) => ({ ...actual, observacion: event.target.value }))} disabled={guardando} /></label>
        </>}
        {errorFormulario && <div className="inventory-adjustments-error" role="alert"><span>{errorFormulario}</span></div>}
        <div className="inventory-adjustments-actions"><button type="button" className="secondary-button" onClick={cerrarFormulario} disabled={guardando}>Cancelar</button><button type="submit" className="primary-button" disabled={guardando || cargandoFuentes || Boolean(errorFuentes) || !producto}>{guardando ? 'Registrando…' : 'Registrar conteo pendiente'}</button></div>
      </form>
    </section>}

    {errorCarga ? <div className="empty-state error-state" role="alert"><strong>No se pudieron cargar los conteos</strong><p>{errorCarga}</p><button type="button" className="secondary-button" onClick={cargar} disabled={cargando}>Reintentar</button></div> : <section className="table-card" aria-label="Conteos y ajustes de inventario">
      <div className="inventory-adjustments-filters"><label><span>Desde</span><input aria-label="Filtrar conteos desde" type="date" value={desde} max={hasta || undefined} onChange={(event) => { setPagina(1); setDesde(event.target.value); }} disabled={cargando} /></label><label><span>Hasta</span><input aria-label="Filtrar conteos hasta" type="date" value={hasta} min={desde || undefined} onChange={(event) => { setPagina(1); setHasta(event.target.value); }} disabled={cargando} /></label></div>
      <div className="table-toolbar"><div><strong>{paginacion?.total ?? ajustes.length} conteos</strong><small>{cargando ? 'Actualizando…' : 'Datos sincronizados con la API'}</small></div><div className="inventory-adjustments-toolbar"><label><span>Filtrar por estado</span><select aria-label="Filtrar conteos por estado" value={filtro} onChange={(event) => { setPagina(1); setFiltro(event.target.value); }} disabled={cargando}><option value="">Todos</option><option value="pendiente">Pendientes</option><option value="aprobado">Aprobados</option><option value="rechazado">Rechazados</option></select></label><button className="icon-button refresh-button" type="button" aria-label="Actualizar conteos" onClick={cargar} disabled={cargando}>↻</button></div></div>
      {cargando ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando conteos…</div>
        : ajustes.length === 0 ? <div className="empty-state"><strong>No hay conteos para este filtro</strong><p>Los conteos aprobados registran cambios trazables; los rechazados conservan su historial.</p></div>
          : <div className="table-scroll"><table><caption className="sr-only">Solicitudes de conteo físico y ajustes de inventario de la empresa activa</caption><thead><tr><th>Registrado</th><th>Almacén y producto</th><th>Sistema</th><th>Contado</th><th>Diferencia</th><th>Estado</th><th>Solicitante</th><th>Acción</th></tr></thead><tbody>{ajustes.map((ajuste) => {
            const diferencia = (unidades(ajuste.cantidad_contada) ?? 0n) - (unidades(ajuste.cantidad_sistema) ?? 0n);
            return <tr key={ajuste.id}><td>{ajuste.created_at ? new Date(ajuste.created_at).toLocaleString() : '—'}</td><td>{mensajeDeAjuste(ajuste)}</td><td>{ajuste.cantidad_sistema}</td><td>{ajuste.cantidad_contada}</td><td>{diferencia > 0n ? '+' : ''}{textoUnidades(diferencia)}</td><td><span className={`badge ${ajuste.estado === 'aprobado' ? 'badge-positive' : ajuste.estado === 'rechazado' ? 'badge-neutral' : 'badge-warning'}`}>{ajuste.estado}</span></td><td>{ajuste.solicitante?.name || '—'}</td><td><button type="button" className="action-link" onClick={() => abrirDetalle(ajuste)} disabled={cargandoDetalle}>Revisar</button></td></tr>;
          })}</tbody></table></div>}
      {paginacion?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de conteos"><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.max(1, actual - 1))} disabled={cargando || pagina <= 1}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page}</span><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.min(Number(paginacion.last_page), actual + 1))} disabled={cargando || pagina >= paginacion.last_page}>Siguiente</button></div>}
    </section>}

    {detalle && <section className="table-card inventory-adjustment-detail" aria-labelledby="inventory-adjustment-detail-title">
      <header className="inventory-adjustments-form-heading"><div><span className="eyebrow">REVISIÓN DE CONTEO</span><h2 id="inventory-adjustment-detail-title">Ajuste #{detalle.id}</h2><p>{mensajeDeAjuste(detalle)} · Estado: {detalle.estado}</p></div><button type="button" className="icon-button" aria-label="Cerrar detalle de ajuste" onClick={() => setDetalle(null)}>×</button></header>
      {errorDetalle && <div className="inventory-adjustments-error" role="alert"><span>{errorDetalle}</span><button type="button" className="secondary-button" onClick={() => abrirDetalle(detalle)} disabled={cargandoDetalle}>Reintentar detalle</button></div>}
      {cargandoDetalle ? <div className="table-loading" role="status"><span className="spinner" /> Consultando detalle y costo actual…</div> : <>
        <div className="inventory-count-context"><span>Saldo al contar</span><strong>{detalle.cantidad_sistema}</strong><span>Conteo físico</span><strong>{detalle.cantidad_contada}</strong><span>Saldo actual</span><strong>{stockActualDetalle?.cantidad ?? 'No disponible'}</strong><span>Costo promedio actual</span><strong>{stockActualDetalle?.costo_promedio ?? 'No disponible'}</strong></div>
        <p className="inventory-adjustment-reference">Solicitante: {detalle.solicitante?.name || '—'} · {detalle.observacion || 'Sin observación'}</p>
        {(detalle.lotes_contados ?? []).length > 0 && <div className="table-scroll"><table><caption className="sr-only">Lotes contados del ajuste {detalle.id}</caption><thead><tr><th>Lote</th><th>Saldo previo</th><th>Contado</th><th>Ingreso</th><th>Vencimiento</th></tr></thead><tbody>{detalle.lotes_contados.map((lote) => <tr key={lote.id}><td>{lote.codigo_lote}</td><td>{lote.cantidad_sistema}</td><td>{lote.cantidad_contada}</td><td>{lote.fecha_ingreso || '—'}</td><td>{lote.fecha_vencimiento || '—'}</td></tr>)}</tbody></table></div>}
        {(detalle.series_contadas ?? []).length > 0 && <div className="table-scroll"><table><caption className="sr-only">Series contadas del ajuste {detalle.id}</caption><thead><tr><th>Número de serie</th><th>Ubicación anterior</th><th>Lote contado</th><th>Observada</th></tr></thead><tbody>{detalle.series_contadas.map((serie) => <tr key={serie.id}><td>{serie.numero_serie}</td><td>{serie.estado_sistema || 'Nueva'}{serie.almacen_sistema_id ? ` · almacén ${serie.almacen_sistema_id}` : ''}</td><td>{serie.codigo_lote_contado || '—'}</td><td>{serie.contada ? 'Sí' : 'No'}</td></tr>)}</tbody></table></div>}
        {detalle.estado === 'rechazado' && <div className="inline-info">Rechazado: {detalle.motivo_rechazo || '—'}</div>}
        {detalle.estado === 'aprobado' && <div className="inline-info">Aprobado por {detalle.aprobador?.name || '—'} · {detalle.aprobado_at || '—'}</div>}
        {detalle.estado === 'pendiente' && puedeResolver && <div className="inventory-adjustment-resolution">
          {requiereCostoAprobacion && <label className="form-field"><span>Costo unitario para el ingreso neto <b aria-hidden="true">*</b></span><input aria-label="Costo unitario del ingreso" inputMode="decimal" value={costoAprobacion} onChange={(event) => setCostoAprobacion(event.target.value)} placeholder="0.0000000000" disabled={Boolean(accionAjuste)} required /><small>El costo promedio actual es cero y el conteo agrega existencias. El costo se usa solo para la diferencia positiva.</small></label>}
          {errorAccion && <div className="inventory-adjustments-error" role="alert"><span>{errorAccion}</span></div>}
          <div className="inventory-adjustment-reject"><label className="form-field"><span>Motivo de rechazo</span><input aria-label="Motivo de rechazo" maxLength="1000" value={observacionRechazo} onChange={(event) => setObservacionRechazo(event.target.value)} disabled={Boolean(accionAjuste)} /></label><button type="button" className="secondary-button" onClick={() => resolverAjuste('rechazar')} disabled={Boolean(accionAjuste) || observacionRechazo.trim().length < 3}>{accionAjuste === 'rechazar' ? 'Rechazando…' : 'Rechazar conteo'}</button></div>
          <div className="inventory-adjustments-actions"><button type="button" className="primary-button" onClick={() => resolverAjuste('aprobar')} disabled={Boolean(accionAjuste) || (requiereCostoAprobacion && costoAprobacion.trim() === '')}>{accionAjuste === 'aprobar' ? 'Aprobando…' : 'Aprobar y aplicar ajuste'}</button><small>La solicitud debe ser resuelta por una persona distinta de quien realizó el conteo. El API vuelve a comprobar existencias, permisos y diferencias.</small></div>
        </div>}
        {detalle.estado === 'pendiente' && !puedeResolver && <div className="permission-footnote">No tienes los permisos efectivos necesarios para aprobar o rechazar este conteo.</div>}
      </>}
    </section>}
  </section>;
}
