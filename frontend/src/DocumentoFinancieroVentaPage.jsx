import { useCallback, useEffect, useMemo, useState } from 'react';
import { apiRequest } from './api.js';
import { fechaISOEnZona, sumarDiasISO } from './fechasEmpresa.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import SimulacionCpePruebaPanel from './SimulacionCpePruebaPanel.jsx';
import ValidacionSunatBetaPanel from './ValidacionSunatBetaPanel.jsx';

const CANTIDAD = /^(?:0|[1-9]\d{0,15})(?:\.\d{1,6})?$/;

function unidadesCantidad(valor) {
  const texto = String(valor ?? '').trim();
  if (!CANTIDAD.test(texto)) return null;
  const [entero, fraccion = ''] = texto.split('.');
  return BigInt(entero) * 1_000_000n + BigInt((fraccion + '000000').slice(0, 6));
}

function porcentajeEnPuntos(valor) {
  const texto = String(valor ?? '').trim();
  if (!/^(?:\d{1,2}(?:\.\d{1,4})?|100(?:\.0{1,4})?)$/.test(texto)) return null;
  const [entero, fraccion = ''] = texto.split('.');
  const unidades = BigInt(entero) * 10_000n + BigInt((fraccion + '0000').slice(0, 4));
  return unidades > 0n && unidades <= 1_000_000n ? unidades : null;
}

function formatoCantidad(unidades) {
  const entero = unidades / 1_000_000n;
  const fraccion = (unidades % 1_000_000n).toString().padStart(6, '0').replace(/0+$/, '');
  return fraccion ? `${entero}.${fraccion}` : String(entero);
}

function nombreCliente(registro) {
  return registro?.razon_social || registro?.nombre_comercial || 'Cliente';
}

async function cargarColeccionCompleta(url, clave, token) {
  const elementos = [];
  let pagina = 1;
  let ultimaPagina = 1;
  do {
    const resultado = await apiRequest(`${url}${url.includes('?') ? '&' : '?'}page=${pagina}`, { token });
    const coleccion = resultado?.[clave];
    elementos.push(...(coleccion?.data ?? []));
    ultimaPagina = coleccion?.last_page ?? 1;
    pagina += 1;
  } while (pagina <= ultimaPagina);
  return elementos;
}

function mensajeError(error) {
  const errores = error?.payload?.errors ?? error?.errors;
  if (errores && typeof errores === 'object') {
    const primero = Object.values(errores).flat().find(Boolean);
    if (primero) return primero;
  }
  return error?.message || 'No se pudo completar la operación.';
}

function erroresValidacion(error, indicesLineasEnviadas = []) {
  const errores = error?.payload?.errors ?? error?.errors;
  if (!errores || typeof errores !== 'object') return {};
  return Object.fromEntries(Object.entries(errores).map(([campo, mensajes]) => {
    const detalle = campo.match(/^detalles\.(\d+)\.(.+)$/);
    if (!detalle) return [campo, mensajes];
    const indice = indicesLineasEnviadas[Number(detalle[1])];
    return [indice === undefined ? campo : `detalles.${indice}.${detalle[2]}`, mensajes];
  }));
}

function idErrorCampo(campo) {
  return `documento-error-${campo.replace(/[^a-zA-Z0-9_-]/g, '-')}`;
}

function lineasPendientes(pedido, documentos) {
  const facturado = new Map();
  const devuelto = new Map();
  for (const documento of documentos) {
    for (const detalle of documento.detalles ?? []) {
      const id = Number(detalle.pedido_venta_detalle_id);
      const cantidad = unidadesCantidad(detalle.cantidad) ?? 0n;
      facturado.set(id, (facturado.get(id) ?? 0n) + cantidad);
    }
  }

  for (const devolucion of pedido.devoluciones ?? []) {
    if (devolucion.reversion) continue;
    for (const detalle of devolucion.detalles ?? []) {
      const pedidoDetalleId = Number(detalle.detalle_despacho?.pedido_venta_detalle_id);
      if (!pedidoDetalleId) continue;
      const cantidad = unidadesCantidad(detalle.cantidad) ?? 0n;
      devuelto.set(pedidoDetalleId, (devuelto.get(pedidoDetalleId) ?? 0n) + cantidad);
    }
  }

  return (pedido.detalles ?? []).map((detalle) => {
    const entregadoBruto = unidadesCantidad(detalle.tipo_producto === 'servicio' ? detalle.cantidad_atendida : detalle.cantidad_despachada) ?? 0n;
    const devueltoVigente = detalle.tipo_producto === 'servicio' ? 0n : devuelto.get(Number(detalle.id)) ?? 0n;
    const entregado = entregadoBruto > devueltoVigente ? entregadoBruto - devueltoVigente : 0n;
    const yaFacturado = facturado.get(Number(detalle.id)) ?? 0n;
    const pendiente = entregado > yaFacturado ? entregado - yaFacturado : 0n;
    return {
      id: detalle.id,
      codigo: detalle.codigo_producto,
      nombre: detalle.nombre_producto,
      simbolo: detalle.simbolo_unidad,
      tipo: detalle.tipo_producto,
      cantidad_pedida: String(detalle.cantidad),
      cantidad_entregada: formatoCantidad(entregadoBruto),
      cantidad_devuelta: formatoCantidad(devueltoVigente),
      cantidad_neta_entregada: formatoCantidad(entregado),
      cantidad_facturada: formatoCantidad(yaFacturado),
      cantidad_pendiente: formatoCantidad(pendiente),
      pendiente_unidades: pendiente,
      cantidad: '',
    };
  }).filter((linea) => linea.pendiente_unidades > 0n);
}

export function DocumentoFinancieroVentaPage({ token, company, permissions, onNotice }) {
  const [documentos, setDocumentos] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [erroresCampos, setErroresCampos] = useState({});
  const [query, setQuery] = useState('');
  const [rangoFechas, setRangoFechas] = useState({ desde: '', hasta: '' });
  const [page, setPage] = useState(1);
  const [pageInfo, setPageInfo] = useState(null);
  const [formulario, setFormulario] = useState(false);
  const [formularioListo, setFormularioListo] = useState(false);
  const [pedidos, setPedidos] = useState([]);
  const [pedidoId, setPedidoId] = useState('');
  const [pedido, setPedido] = useState(null);
  const [lineas, setLineas] = useState([]);
  const [loadingPedido, setLoadingPedido] = useState(false);
  const [condicion, setCondicion] = useState('contado');
  const [fecha, setFecha] = useState(() => fechaISOEnZona(new Date(), company.zona_horaria));
  const [cuotas, setCuotas] = useState(() => [{ fecha_vencimiento: sumarDiasISO(fechaISOEnZona(new Date(), company.zona_horaria), 30), porcentaje: '100' }]);
  const [idempotencyKey, setIdempotencyKey] = useState(null);
  const [detalle, setDetalle] = useState(null);
  const [loadingDetalle, setLoadingDetalle] = useState(false);
  const [preparacionElectronica, setPreparacionElectronica] = useState(null);
  const [cargandoPreparacionElectronica, setCargandoPreparacionElectronica] = useState(false);
  const [errorPreparacionElectronica, setErrorPreparacionElectronica] = useState('');
  const [archivoXml, setArchivoXml] = useState(null);
  const [validandoXml, setValidandoXml] = useState(false);
  const [validacionXml, setValidacionXml] = useState(null);
  const [errorValidacionXml, setErrorValidacionXml] = useState('');

  const puedeVer = permissions === null || Boolean(permissions?.includes('ventas.documentos_financieros.ver'));
  const puedeConfirmar = permissions === null || Boolean(permissions?.includes('ventas.documentos_financieros.confirmar'));
  const puedeVerPedidos = permissions === null || Boolean(permissions?.includes('ventas.ver'));
  const puedeEmitir = puedeConfirmar && puedeVerPedidos;

  function buscarErrorCampo(...campos) {
    for (const campo of campos) {
      const mensajes = erroresCampos[campo];
      const mensaje = Array.isArray(mensajes) ? mensajes.find(Boolean) : mensajes;
      if (mensaje) return { campo, mensaje };
    }
    return null;
  }

  function atributosErrorCampo(...campos) {
    const encontrado = buscarErrorCampo(...campos);
    return encontrado ? { 'aria-invalid': true, 'aria-describedby': idErrorCampo(encontrado.campo) } : {};
  }

  function renderErrorCampo(...campos) {
    const encontrado = buscarErrorCampo(...campos);
    return encontrado ? <span className="field-validation-error" id={idErrorCampo(encontrado.campo)}>{encontrado.mensaje}</span> : null;
  }

  function limpiarErroresCampos(...prefijos) {
    const restantes = Object.fromEntries(Object.entries(erroresCampos).filter(([campo]) =>
      !prefijos.some((prefijo) => campo === prefijo || campo.startsWith(`${prefijo}.`))));
    setErroresCampos(restantes);
    setError(Object.values(restantes).flat().filter(Boolean).join(' '));
  }

  const cargarDocumentos = useCallback(async (pagina = 1) => {
    setLoading(true);
    setError('');
    try {
      const parametros = new URLSearchParams({ por_pagina: '20', page: String(pagina) });
      if (rangoFechas.desde) parametros.set('desde', rangoFechas.desde);
      if (rangoFechas.hasta) parametros.set('hasta', rangoFechas.hasta);
      const resultado = await apiRequest(`/documentos-financieros-venta?${parametros.toString()}`, { token });
      setDocumentos(resultado?.documentos?.data ?? []);
      setPageInfo(resultado?.documentos ?? null);
      setPage(resultado?.documentos?.current_page ?? pagina);
    } catch (requestError) {
      setError(mensajeError(requestError));
      setDocumentos([]);
      setPageInfo(null);
    } finally {
      setLoading(false);
    }
  }, [rangoFechas, token]);

  useEffect(() => {
    cargarDocumentos(1);
  }, [cargarDocumentos]);

  const documentosVisibles = useMemo(() => {
    const termino = query.trim().toLocaleLowerCase();
    if (!termino) return documentos;
    return documentos.filter((documento) => [documento.numero, nombreCliente(documento.cliente), documento.pedido?.numero]
      .filter(Boolean).join(' ').toLocaleLowerCase().includes(termino));
  }, [documentos, query]);

  async function abrirFormulario() {
    setFormulario(true);
    setFormularioListo(false);
    setError('');
    setErroresCampos({});
    setPedidos([]);
    setPedidoId('');
    setPedido(null);
    setLineas([]);
    setIdempotencyKey(null);
    setLoadingPedido(true);
    try {
      const estados = await Promise.all(['aprobado', 'despacho_parcial', 'despachado'].map((estado) =>
        cargarColeccionCompleta(`/ventas?estado=${estado}&por_pagina=100`, 'pedidos', token)));
      const opciones = estados.flat();
      setPedidos(opciones);
      setPedidoId('');
      setPedido(null);
      setLineas([]);
      const fechaLocal = fechaISOEnZona(new Date(), company.zona_horaria);
      setFecha(fechaLocal);
      setCondicion('contado');
      setCuotas([{ fecha_vencimiento: sumarDiasISO(fechaLocal, 30), porcentaje: '100' }]);
      setIdempotencyKey(null);
      setFormularioListo(true);
    } catch (requestError) {
      setError(mensajeError(requestError));
      setPedidos([]);
      setPedidoId('');
      setPedido(null);
      setLineas([]);
    } finally {
      setLoadingPedido(false);
    }
  }

  async function seleccionarPedido(id) {
    limpiarErroresCampos('detalles');
    setPedidoId(id);
    setPedido(null);
    setLineas([]);
    setIdempotencyKey(null);
    if (!id) return;
    setLoadingPedido(true);
    setError('');
    try {
      const [pedidoRespuesta, documentosAnteriores] = await Promise.all([
        apiRequest(`/ventas/${id}`, { token }),
        cargarColeccionCompleta(`/documentos-financieros-venta?pedido_venta_id=${id}&por_pagina=100`, 'documentos', token),
      ]);
      const pedidoCargado = pedidoRespuesta?.pedido;
      if (!pedidoCargado) throw new Error('No se pudo consultar el pedido seleccionado.');
      setPedido(pedidoCargado);
      setLineas(lineasPendientes(pedidoCargado, documentosAnteriores));
    } catch (requestError) {
      setError(mensajeError(requestError));
      setPedido(null);
      setLineas([]);
    } finally {
      setLoadingPedido(false);
    }
  }

  function cambiarCantidad(indice, valor) {
    limpiarErroresCampos(`detalles.${indice}`);
    setLineas((actuales) => actuales.map((linea, actual) => actual === indice ? { ...linea, cantidad: valor } : linea));
    setIdempotencyKey(null);
  }

  function cambiarFecha(valor) {
    limpiarErroresCampos('fecha');
    setFecha(valor);
    setIdempotencyKey(null);
  }

  function cambiarCondicion(valor) {
    limpiarErroresCampos('condicion_pago', 'cuotas');
    setCondicion(valor);
    setIdempotencyKey(null);
    if (valor === 'credito' && cuotas.length === 0) {
      setCuotas([{ fecha_vencimiento: sumarDiasISO(fecha, 30), porcentaje: '100' }]);
    }
  }

  function cambiarCuota(indice, campo, valor) {
    limpiarErroresCampos(`cuotas.${indice}.${campo}`);
    setCuotas((actuales) => actuales.map((cuota, actual) => actual === indice ? { ...cuota, [campo]: valor } : cuota));
    setIdempotencyKey(null);
  }

  function agregarCuota() {
    limpiarErroresCampos('cuotas');
    setCuotas((actuales) => [...actuales, { fecha_vencimiento: '', porcentaje: '' }]);
    setIdempotencyKey(null);
  }

  function quitarCuota(indice) {
    limpiarErroresCampos('cuotas');
    setCuotas((actuales) => actuales.filter((_, actual) => actual !== indice));
    setIdempotencyKey(null);
  }

  function validarFormulario() {
    if (!pedido) return 'Selecciona un pedido válido.';
    if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) return 'Indica la fecha del documento.';
    const seleccionadas = lineas.filter((linea) => linea.cantidad.trim() !== '');
    if (!seleccionadas.length) return 'Indica una cantidad entregada o atendida para facturar.';
    for (const linea of seleccionadas) {
      const solicitada = unidadesCantidad(linea.cantidad);
      if (solicitada === null || solicitada <= 0n) return 'Las cantidades deben ser positivas y admitir hasta seis decimales.';
      if (solicitada > linea.pendiente_unidades) return `La cantidad de ${linea.nombre} supera lo entregado pendiente de facturar.`;
    }
    if (condicion === 'credito') {
      if (!cuotas.length || cuotas.length > 60) return 'El crédito requiere entre 1 y 60 cuotas.';
      let suma = 0n;
      let vencimientoAnterior = fecha;
      for (const [indice, cuota] of cuotas.entries()) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(cuota.fecha_vencimiento) || cuota.fecha_vencimiento <= fecha) return `La fecha de vencimiento de la cuota ${indice + 1} debe ser posterior al documento.`;
        if (cuota.fecha_vencimiento <= vencimientoAnterior) return 'Las fechas de vencimiento deben ser únicas y cronológicas.';
        const porcentaje = porcentajeEnPuntos(cuota.porcentaje);
        if (porcentaje === null) return `El porcentaje de la cuota ${indice + 1} debe ser positivo y no superar 100.`;
        suma += porcentaje;
        vencimientoAnterior = cuota.fecha_vencimiento;
      }
      if (suma !== 1_000_000n) return 'Los porcentajes de las cuotas deben sumar exactamente 100%.';
    }
    return '';
  }

  async function confirmarDocumento(event) {
    event.preventDefault();
    setError('');
    setErroresCampos({});
    if (!formularioListo || loadingPedido) {
      setError('Espera a que se carguen los pedidos y el estado facturable antes de confirmar.');
      return;
    }
    const problema = validarFormulario();
    if (problema) {
      setError(problema);
      return;
    }
    const clave = idempotencyKey ?? globalThis.crypto.randomUUID();
    setIdempotencyKey(clave);
    const lineasSeleccionadas = lineas.map((linea, indice) => ({ linea, indice }))
      .filter(({ linea }) => linea.cantidad.trim() !== '');
    const indicesLineasEnviadas = lineasSeleccionadas.map(({ indice }) => indice);
    const cuerpo = {
      idempotency_key: clave,
      fecha,
      condicion_pago: condicion,
      detalles: lineasSeleccionadas.map(({ linea }) => ({
        pedido_venta_detalle_id: linea.id,
        cantidad: linea.cantidad,
      })),
      ...(condicion === 'credito' ? { cuotas } : {}),
    };
    setSaving(true);
    try {
      const respuesta = await apiRequest(`/ventas/${pedido.id}/documentos-financieros/confirmar`, { token, method: 'POST', body: cuerpo });
      setFormulario(false);
      setIdempotencyKey(null);
      await cargarDocumentos(1);
      onNotice?.({ type: 'success', text: `${respuesta?.documento?.numero ?? 'Documento'} confirmado. Se reconoció la cuenta por cobrar; registra el cobro en Cobranzas cuando el cliente pague.` });
    } catch (requestError) {
      setErroresCampos(erroresValidacion(requestError, indicesLineasEnviadas));
      setError(mensajeError(requestError));
    } finally {
      setSaving(false);
    }
  }

  async function abrirDetalle(documento) {
    setLoadingDetalle(true);
    setError('');
    setPreparacionElectronica(null);
    setErrorPreparacionElectronica('');
    setArchivoXml(null);
    setValidacionXml(null);
    setErrorValidacionXml('');
    try {
      const respuesta = await apiRequest(`/documentos-financieros-venta/${documento.id}`, { token });
      setDetalle(respuesta?.documento ?? null);
    } catch (requestError) {
      setError(mensajeError(requestError));
    } finally {
      setLoadingDetalle(false);
    }
  }

  async function cargarPreparacionElectronica() {
    if (!detalle) return;
    setCargandoPreparacionElectronica(true);
    setErrorPreparacionElectronica('');
    try {
      const respuesta = await apiRequest(`/documentos-financieros-venta/${detalle.id}/preparacion-electronica`, { token });
      setPreparacionElectronica(respuesta?.preparacion ?? null);
    } catch (requestError) {
      setErrorPreparacionElectronica(mensajeError(requestError));
    } finally {
      setCargandoPreparacionElectronica(false);
    }
  }

  async function validarXmlUbl() {
    if (!detalle || !archivoXml) return;
    setValidandoXml(true);
    setErrorValidacionXml('');
    setValidacionXml(null);
    try {
      const cuerpo = new FormData();
      cuerpo.append('archivo_xml', archivoXml);
      const respuesta = await apiRequest(`/documentos-financieros-venta/${detalle.id}/preparacion-electronica/validar-xml`, {
        token,
        method: 'POST',
        body: cuerpo,
      });
      setValidacionXml(respuesta?.validacion_estructural ?? null);
    } catch (requestError) {
      setErrorValidacionXml(mensajeError(requestError));
    } finally {
      setValidandoXml(false);
    }
  }

  if (!puedeVer) {
    return <section className="content-page"><div className="empty-state"><span>◇</span><strong>Acceso no disponible</strong><p>Esta sección requiere el permiso de consulta de documentos financieros de venta.</p></div></section>;
  }

  return <section className="content-page resource-page">
    <div className="page-heading"><div><span className="eyebrow">VENTAS Y CUENTAS POR COBRAR</span><h1>Documentos financieros (no fiscales)</h1><p>Confirma documentos comerciales por cantidades entregadas o servicios atendidos; generan la cuenta por cobrar.</p></div>{puedeEmitir && !formulario && <button className="primary-button" onClick={abrirFormulario}>＋ Emitir documento</button>}</div>
    <div className="inline-info fiscal-availability-note" role="note"><strong>Facturas y boletas electrónicas reales no están habilitadas.</strong> Desde el detalle de un documento puedes revisar la preparación electrónica y ejecutar validaciones de prueba; esas acciones no emiten un comprobante fiscal.</div>
    <div className="inline-info"><span>◇</span> Confirmar un documento reconoce una cuenta por cobrar inmediatamente. El cobro se registra por separado cuando el cliente paga. Los importes y precios se calculan desde el pedido en el servidor.</div>
    {puedeConfirmar && !puedeVerPedidos && <div className="inline-info"><span>i</span> Para emitir documentos también se requiere permiso de consulta de pedidos de venta.</div>}
    {error && <div className="empty-state error-state" role="alert"><span>!</span><strong>No se pudo completar la operación</strong><p>{error}</p></div>}

    {formulario && <div className="profile-card invoice-form-card">
      {!formularioListo ? <div className="profile-form">
        <header><span className="eyebrow">DOCUMENTO COMERCIAL NO FISCAL</span><h2>Confirmar documento y generar CxC</h2><p>La confirmación es inmediata y no se puede editar ni eliminar. Revisa las cantidades y condiciones antes de continuar.</p></header>
        {loadingPedido ? <div className="table-loading" role="status"><span className="spinner" /> Cargando pedidos y documentos previos…</div> : <div className="form-actions"><button type="button" className="secondary-button" onClick={() => { setFormulario(false); setFormularioListo(false); setError(''); }}>Cancelar</button><button type="button" className="primary-button" onClick={abrirFormulario}>Reintentar carga</button></div>}
      </div> : <form className="profile-form" onSubmit={confirmarDocumento}>
        <header><span className="eyebrow">DOCUMENTO COMERCIAL NO FISCAL</span><h2>Confirmar documento y generar CxC</h2><p>La confirmación es inmediata y no se puede editar ni eliminar. Revisa las cantidades y condiciones antes de continuar.</p></header>
        <label className="form-field"><span>Pedido aprobado con entregas</span><select aria-label="Pedido para facturar" value={pedidoId} onChange={(event) => seleccionarPedido(event.target.value)} disabled={loadingPedido || saving} required><option value="">Selecciona un pedido</option>{pedidos.map((opcion) => <option key={opcion.id} value={opcion.id}>{opcion.numero} · {nombreCliente(opcion.cliente)} · {opcion.estado}</option>)}</select></label>
        {loadingPedido && <div className="table-loading"><span className="spinner" /> Cargando pedido y documentos previos…</div>}
        {!loadingPedido && pedidoId && !pedido && <div className="form-actions"><button type="button" className="secondary-button" onClick={() => seleccionarPedido(pedidoId)}>Reintentar carga del pedido</button></div>}
        {pedido && <>
          <div className="inline-info"><span>↗</span> Pedido {pedido.numero} · {nombreCliente(pedido.cliente)} · {pedido.moneda} · Total original {pedido.total}. Las líneas muestran solo cantidades ya entregadas o atendidas que faltan facturar.</div>
          {lineas.length ? <fieldset className="line-items-fieldset"><legend>Cantidades pendientes</legend><div className="table-scroll"><table className="invoice-lines-table"><caption className="sr-only">Cantidades entregadas o atendidas disponibles para facturar</caption><thead><tr><th>Artículo</th><th>Pedido</th><th>Entregado / atendido</th><th>Devuelto vigente</th><th>Neto a facturar</th><th>Ya facturado</th><th>Pendiente</th><th>A facturar</th></tr></thead><tbody>{lineas.map((linea, indice) => <tr key={linea.id}><td>{linea.codigo ? `${linea.codigo} · ` : ''}{linea.nombre}<small>{linea.tipo === 'servicio' ? 'Servicio' : 'Producto'}{linea.simbolo ? ` · ${linea.simbolo}` : ''}</small></td><td>{linea.cantidad_pedida}</td><td>{linea.cantidad_entregada}</td><td>{linea.cantidad_devuelta}</td><td>{linea.cantidad_neta_entregada}</td><td>{linea.cantidad_facturada}</td><td>{linea.cantidad_pendiente}</td><td><input {...atributosErrorCampo(`detalles.${indice}.cantidad`, `detalles.${indice}.pedido_venta_detalle_id`)} aria-label={`Cantidad a facturar ${linea.nombre}`} inputMode="decimal" value={linea.cantidad} onChange={(event) => cambiarCantidad(indice, event.target.value)} placeholder="0.000000" disabled={saving} />{renderErrorCampo(`detalles.${indice}.cantidad`, `detalles.${indice}.pedido_venta_detalle_id`)}</td></tr>)}</tbody></table></div></fieldset> : <div className="empty-state"><strong>Sin cantidades pendientes</strong><p>El pedido todavía no tiene entregas netas por facturar o ya fue facturado por completo.</p></div>}
          <div className="form-row invoice-form-grid">
            <label className="form-field"><span>Fecha del documento</span><input type="date" aria-label="Fecha del documento" {...atributosErrorCampo('fecha')} value={fecha} onChange={(event) => cambiarFecha(event.target.value)} disabled={saving} required />{renderErrorCampo('fecha')}</label>
            <label className="form-field"><span>Condición de pago</span><select aria-label="Condición de pago" {...atributosErrorCampo('condicion_pago')} value={condicion} onChange={(event) => cambiarCondicion(event.target.value)} disabled={saving}><option value="contado">Contado</option><option value="credito">Crédito</option></select>{renderErrorCampo('condicion_pago')}</label>
          </div>
          {condicion === 'credito' && <fieldset className="installments-fieldset"><legend>Cronograma de vencimientos</legend><p className="installments-help">Los porcentajes deben sumar 100%; el servidor calcula el importe de cada cuota.</p>{cuotas.map((cuota, indice) => <div className="installment-edit-row invoice-installment-row" key={`cuota-${indice}`}><span className="installment-number">Cuota {indice + 1}</span><label className="form-field"><span>Vencimiento</span><input {...atributosErrorCampo(`cuotas.${indice}.fecha_vencimiento`)} aria-label={`Vencimiento cuota ${indice + 1}`} type="date" value={cuota.fecha_vencimiento} onChange={(event) => cambiarCuota(indice, 'fecha_vencimiento', event.target.value)} disabled={saving} required />{renderErrorCampo(`cuotas.${indice}.fecha_vencimiento`)}</label><label className="form-field"><span>Porcentaje</span><input {...atributosErrorCampo(`cuotas.${indice}.porcentaje`)} aria-label={`Porcentaje cuota ${indice + 1}`} inputMode="decimal" value={cuota.porcentaje} onChange={(event) => cambiarCuota(indice, 'porcentaje', event.target.value)} disabled={saving} required />{renderErrorCampo(`cuotas.${indice}.porcentaje`)}</label>{cuotas.length > 1 && <button type="button" className="icon-button" aria-label={`Quitar cuota ${indice + 1}`} onClick={() => quitarCuota(indice)} disabled={saving}>×</button>}</div>)}<button type="button" className="secondary-button" onClick={agregarCuota} disabled={saving || cuotas.length >= 60}>＋ Agregar cuota</button></fieldset>}
          <div className="form-actions"><button type="button" className="secondary-button" onClick={() => { if (!saving) { setFormulario(false); setFormularioListo(false); setError(''); } }} disabled={saving}>Cancelar</button><button type="submit" className="primary-button" disabled={saving || loadingPedido || lineas.length === 0}>{saving ? 'Confirmando…' : 'Confirmar y generar CxC'}</button></div>
        </>}
      </form>}
    </div>}

    <div className="table-toolbar"><div><strong>{pageInfo?.total ?? documentos.length} documentos</strong><small>{loading ? 'Actualizando…' : 'Datos sincronizados con la API'}</small></div><div className="toolbar-controls"><label className="quote-filter"><span>Desde</span><input type="date" aria-label="Fecha desde" value={rangoFechas.desde} max={rangoFechas.hasta || undefined} onChange={(event) => { const desde = event.target.value; setRangoFechas((actual) => ({ desde, hasta: actual.hasta && actual.hasta < desde ? "" : actual.hasta })); }} /></label><label className="quote-filter"><span>Hasta</span><input type="date" aria-label="Fecha hasta" value={rangoFechas.hasta} min={rangoFechas.desde || undefined} onChange={(event) => setRangoFechas((actual) => ({ ...actual, hasta: event.target.value }))} /></label><label className="search-box"><span className="sr-only">Buscar documentos financieros de venta</span><span aria-hidden="true">⌕</span><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar por documento, pedido o cliente…" /></label><button className="icon-button refresh-button" aria-label="Actualizar" onClick={() => cargarDocumentos(page)} disabled={loading}>↻</button></div></div>
    {loading && documentos.length === 0 ? <div className="table-loading"><span className="spinner" /> Consultando documentos…</div> : documentosVisibles.length === 0 ? <div className="empty-state"><span>▧</span><strong>No hay documentos de venta</strong><p>Al confirmar un documento comercial se registrará la cuenta por cobrar correspondiente.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Documentos de venta comerciales no fiscales</caption><thead><tr><th>Documento</th><th>Fecha</th><th>Cliente</th><th>Pedido</th><th>Pago</th><th>Moneda</th><th>Total</th><th>CxC reconocida</th><th /></tr></thead><tbody>{documentosVisibles.map((documento) => <tr key={documento.id}><td>{documento.numero}<small>Comercial no fiscal</small></td><td>{documento.fecha}</td><td>{nombreCliente(documento.cliente)}</td><td>{documento.pedido?.numero ?? '—'}</td><td>{documento.condicion_pago}</td><td>{documento.moneda}</td><td>{documento.total}</td><td>{documento.cuenta_por_cobrar?.importe_total ?? '—'}</td><td><button className="action-link" aria-label={`Ver detalle del documento de venta ${documento.numero}`} onClick={() => abrirDetalle(documento)} disabled={loadingDetalle}>Detalle</button></td></tr>)}</tbody></table></div>}
    {pageInfo?.last_page > 1 && <div className="table-pagination"><button className="secondary-button" disabled={loading || page <= 1} onClick={() => cargarDocumentos(page - 1)}>Anterior</button><span>Página {pageInfo.current_page} de {pageInfo.last_page}</span><button className="secondary-button" disabled={loading || page >= pageInfo.last_page} onClick={() => cargarDocumentos(page + 1)}>Siguiente</button></div>}

    {loadingDetalle && <div className="table-loading"><span className="spinner" /> Cargando documento…</div>}
    {detalle && (
      <div
        className="modal-backdrop print-document-backdrop"
        role="presentation"
        onMouseDown={(event) => {
          if (event.target === event.currentTarget) setDetalle(null);
        }}
      >
        <section
          className="modal-card invoice-detail-modal print-document"
          role="dialog"
          aria-modal="true"
          aria-labelledby="documento-financiero-titulo"
        >
          <header className="modal-head">
            <div>
              <span className="eyebrow">DOCUMENTO COMERCIAL NO FISCAL</span>
              <h2 id="documento-financiero-titulo">{detalle.numero}</h2>
            </div>
            <ModalMaximizeButton />
            <button className="icon-button print-screen-only" onClick={() => setDetalle(null)} aria-label="Cerrar">×</button>
          </header>
          <div className="print-only document-print-banner">
            <span>DOCUMENTO COMERCIAL NO FISCAL</span>
            <strong>No es factura, boleta ni comprobante fiscal.</strong>
          </div>
          <div className="form-actions print-screen-only">
            <button className="secondary-button" onClick={() => window.print()}>Imprimir documento</button>
            <button className="secondary-button" onClick={cargarPreparacionElectronica} disabled={cargandoPreparacionElectronica}>
              {cargandoPreparacionElectronica ? 'Revisando…' : 'Revisar preparación electrónica'}
            </button>
          </div>
          {errorPreparacionElectronica && (
            <div className="empty-state error-state print-screen-only" role="alert"><p>{errorPreparacionElectronica}</p></div>
          )}
          {preparacionElectronica && (
            <div className="inline-info print-screen-only" aria-live="polite">
              <span>i</span>
              <div>
                <strong>Solo lectura · sin emisión fiscal</strong>
                <p>Referencia técnica: {preparacionElectronica.estandar_referencial}. No se genera un comprobante fiscal ni una nueva cuenta por cobrar.</p>
                <p>Documento financiero {preparacionElectronica.fuente_financiera.documento_id} · obligación existente: {preparacionElectronica.fuente_financiera.cuenta_por_cobrar_id ?? 'sin vínculo'}.</p>
                {preparacionElectronica.bloqueos.length > 0 && (
                  <div>
                    <strong>Requisitos pendientes</strong>
                    <ul>{preparacionElectronica.bloqueos.map((bloqueo) => <li key={bloqueo.codigo}>{bloqueo.detalle}</li>)}</ul>
                  </div>
                )}
              </div>
            </div>
          )}
          {preparacionElectronica?.simulacion_prueba_habilitada === true && (
            <div className="print-screen-only">
              <SimulacionCpePruebaPanel
                key={detalle.id}
                documentoId={detalle.id}
                token={token}
                permisos={permissions}
                simulacionHabilitada
              />
            </div>
          )}
          {preparacionElectronica?.validacion_sunat_beta_habilitada === true && (
            <div className="print-screen-only">
              <ValidacionSunatBetaPanel
                key={`beta-${detalle.id}`}
                documentoId={detalle.id}
                token={token}
                permissions={permissions}
              />
            </div>
          )}
          <section className="inline-info print-screen-only xml-validation-panel" aria-labelledby="validacion-xml-titulo">
            <span>UBL</span>
            <div>
              <h3 id="validacion-xml-titulo">Validación estructural local UBL 2.1</h3>
              <p>Validación XSD local para Invoice, CreditNote y DebitNote. Invoice usa el esquema retenido de SUNAT SFS 2.8; las notas usan el esquema normativo UBL 2.1 de OASIS. El XML permanece en memoria y no se guarda. Esto no valida el perfil SUNAT, datos tributarios, firma ni habilita emisión fiscal.</p>
              <div className="form-actions">
                <label className="form-field">
                  <span>Archivo XML (máximo 5 MB)</span>
                  <input
                    type="file"
                    accept=".xml,text/xml,application/xml"
                    aria-label="Archivo XML para validar"
                    onChange={(event) => {
                      setArchivoXml(event.target.files?.[0] ?? null);
                      setValidacionXml(null);
                      setErrorValidacionXml('');
                    }}
                  />
                </label>
                <button className="secondary-button" type="button" onClick={validarXmlUbl} disabled={!archivoXml || validandoXml}>
                  {validandoXml ? 'Validando estructura…' : 'Validar XML localmente'}
                </button>
              </div>
              {errorValidacionXml && <p className="field-validation-error" role="alert">{errorValidacionXml}</p>}
              {validacionXml && (
                <div role="status" aria-live="polite">
                  <strong>{validacionXml.valido ? 'Estructura UBL 2.1 válida' : 'Estructura UBL 2.1 no válida'}</strong>
                  <p>{validacionXml.esquema} · emisión fiscal: no habilitada · XML persistido: no.</p>
                  {validacionXml.hallazgos?.length > 0 && (
                    <ul>
                      {validacionXml.hallazgos.map((hallazgo, indice) => (
                        <li key={hallazgo.codigo + '-' + indice}>
                          {hallazgo.mensaje}
                          {hallazgo.linea ? ' (línea ' + hallazgo.linea + (hallazgo.columna ? ', columna ' + hallazgo.columna : '') + ')' : ''}
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              )}
            </div>
          </section>
          <div className="detail-grid">
            <div><span>Cliente</span><strong>{nombreCliente(detalle.cliente)}</strong></div>
            <div><span>Pedido</span><strong>{detalle.pedido?.numero ?? '—'}</strong></div>
            <div><span>Fecha</span><strong>{detalle.fecha}</strong></div>
            <div><span>Pago</span><strong>{detalle.condicion_pago}</strong></div>
            <div><span>Total</span><strong>{detalle.moneda} {detalle.total}</strong></div>
            <div><span>CxC reconocida</span><strong>{detalle.cuenta_por_cobrar?.importe_total ?? '—'}</strong></div>
          </div>
          <div className="table-scroll">
            <table>
              <caption className="sr-only">Artículos del documento comercial de venta</caption>
              <thead><tr><th>Artículo</th><th>Cantidad</th><th>Precio</th><th>Impuesto</th><th>Total</th></tr></thead>
              <tbody>
                {(detalle.detalles ?? []).map((linea) => (
                  <tr key={linea.id}>
                    <td>{linea.codigo_producto ? linea.codigo_producto + ' · ' : ''}{linea.nombre_producto}</td>
                    <td>{linea.cantidad}</td>
                    <td>{linea.precio_unitario}</td>
                    <td>{linea.impuesto}</td>
                    <td>{linea.total}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {detalle.cuenta_por_cobrar?.cuotas?.length > 0 && (
            <div className="table-scroll">
              <h3>Cronograma CxC</h3>
              <table>
                <caption className="sr-only">Cronograma de cuentas por cobrar del documento</caption>
                <thead><tr><th>Cuota</th><th>Vencimiento</th><th>Importe original</th></tr></thead>
                <tbody>
                  {detalle.cuenta_por_cobrar.cuotas.map((cuota) => (
                    <tr key={cuota.id}>
                      <td>{cuota.numero}</td>
                      <td>{cuota.fecha_vencimiento}</td>
                      <td>{cuota.importe}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <p className="installments-help">El saldo pendiente actualizado se consulta en Cuentas por cobrar.</p>
        </section>
      </div>
    )}

  </section>;
}
