import { cloneElement, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import { fechaISOEnZona } from './fechasEmpresa.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';

const formatoCantidad = /^(?:0|[1-9]\d{0,15})(?:\.\d{1,6})?$/;
const formatoImporte = /^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/;

const fechaActual = (zonaHoraria) => fechaISOEnZona(new Date(), zonaHoraria);

function convertirCentimos(valor) {
  const texto = String(valor ?? '').trim();
  if (!formatoImporte.test(texto)) return null;
  const [entero, fraccion = ''] = texto.split('.');
  return BigInt(entero) * 100n + BigInt((fraccion + '00').slice(0, 2));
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
  return `factura-proveedor-error-${campo.replace(/[^a-zA-Z0-9_-]/g, '-')}`;
}

function convertirMicrounidades(valor) {
  const texto = String(valor ?? '').trim();
  if (!formatoCantidad.test(texto)) return null;
  const [entero, fraccion = ''] = texto.split('.');
  return BigInt(entero) * 1_000_000n + BigInt((fraccion + '000000').slice(0, 6));
}

function formatearCentimos(centimos) {
  const unidades = centimos / 100n;
  const decimales = String(centimos % 100n).padStart(2, '0');
  return `${unidades}.${decimales}`;
}

function porcentajeValido(valor) {
  const texto = String(valor ?? '').trim();
  if (!/^\d{1,3}(?:\.\d{1,4})?$/.test(texto)) return false;
  const [entero, fraccion = ''] = texto.split('.');
  const puntos = BigInt(entero) * 10_000n + BigInt((fraccion + '0000').slice(0, 4));
  return puntos > 0n && puntos <= 1_000_000n;
}

function porcentajeEnPuntos(valor) {
  const [entero, fraccion = ''] = String(valor).split('.');
  return BigInt(entero) * 10_000n + BigInt((fraccion + '0000').slice(0, 4));
}

function Campo({ label, required = false, children, error = null }) {
  if (!error) {
    return <label className="form-field"><span>{label}{required && <> <b>*</b></>}</span>{children}</label>;
  }

  const errorId = error ? idErrorCampo(error.campo) : null;
  const inputId = errorId ? `${errorId}-input` : undefined;
  const control = error
    ? cloneElement(children, { id: inputId, 'aria-invalid': true, 'aria-describedby': errorId })
    : children;

  return <div className="form-field">
    <span><label htmlFor={inputId}>{label}{required && <> <b>*</b></>}</label></span>
    {control}
    <span className="field-validation-error" id={errorId}>{error.mensaje}</span>
  </div>;
}

export function FacturasProveedorPage({ token, permissions, company, onNotice }) {
  const [facturas, setFacturas] = useState([]);
  const requestId = useRef(0);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [confirmingId, setConfirmingId] = useState(null);
  const [anulandoId, setAnulandoId] = useState(null);
  const [anulacionPendiente, setAnulacionPendiente] = useState(null);
  const [motivoAnulacion, setMotivoAnulacion] = useState('');
  const [error, setError] = useState('');
  const [erroresCampos, setErroresCampos] = useState({});
  const [estadoFiltro, setEstadoFiltro] = useState('');
  const [busqueda, setBusqueda] = useState('');
  const [rangoFechas, setRangoFechas] = useState({ desde: '', hasta: '' });
  const [pagina, setPagina] = useState(1);
  const [paginacion, setPaginacion] = useState(null);
  const [formularioAbierto, setFormularioAbierto] = useState(false);
  const [facturaEnEdicion, setFacturaEnEdicion] = useState(null);
  const [detalleFactura, setDetalleFactura] = useState(null);
  const ordenesRequest = useRef(0);
  const [cargandoOrdenes, setCargandoOrdenes] = useState(false);
  const [busquedaOrdenes, setBusquedaOrdenes] = useState('');
  const [busquedaOrdenesActiva, setBusquedaOrdenesActiva] = useState(false);
  const [paginaOrdenes, setPaginaOrdenes] = useState(1);
  const [paginacionOrdenes, setPaginacionOrdenes] = useState(null);
  const [errorCargaOrdenes, setErrorCargaOrdenes] = useState('');
  const [formularioListo, setFormularioListo] = useState(false);
  const [ordenes, setOrdenes] = useState([]);
  const [ordenId, setOrdenId] = useState('');
  const [ordenSeleccionada, setOrdenSeleccionada] = useState(null);
  const [ordenesAdicionalesIds, setOrdenesAdicionalesIds] = useState([]);
  const [ordenesAdicionalesDetalle, setOrdenesAdicionalesDetalle] = useState([]);
  const [lineas, setLineas] = useState([]);
  const [cargandoLineas, setCargandoLineas] = useState(false);
  const [values, setValues] = useState({
    documento_tipo: '01',
    documento_serie: 'F001',
    documento_numero: '',
    fecha_documento: fechaActual(company.zona_horaria),
    moneda: company?.codigo_moneda || 'PEN',
    tipo_cambio: '1',
    condicion_pago: 'contado',
  });
  const [cuotas, setCuotas] = useState([{ fecha_vencimiento: '', porcentaje: '100' }]);

  const puedeRegistrar = permissions === null || Boolean(permissions?.includes('compras.facturas.registrar'));
  const puedeConfirmar = permissions === null || Boolean(permissions?.includes('compras.facturas.confirmar'));
  const puedeAnular = permissions === null || Boolean(permissions?.includes('compras.facturas.anular'));
  const puedeVer = permissions === null || Boolean(permissions?.includes('compras.facturas.ver'));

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

  const cargarFacturas = useCallback(async (paginaSolicitada = 1) => {
    const currentRequestId = ++requestId.current;
    setLoading(true);
    setError('');
    setFacturas([]);
    setPaginacion(null);
    try {
      const parametros = new URLSearchParams({ por_pagina: '25', page: String(paginaSolicitada) });
      if (estadoFiltro) parametros.set('estado', estadoFiltro);
      if (rangoFechas.desde) parametros.set('desde', rangoFechas.desde);
      if (rangoFechas.hasta) parametros.set('hasta', rangoFechas.hasta);
      const resultado = await apiRequest(`/facturas-proveedor?${parametros.toString()}`, { token });
      if (currentRequestId === requestId.current) {
        setFacturas(resultado?.facturas_proveedor?.data ?? []);
        setPaginacion(resultado?.facturas_proveedor ?? null);
        setPagina(resultado?.facturas_proveedor?.current_page ?? paginaSolicitada);
      }
    } catch (requestError) {
      if (currentRequestId === requestId.current) {
        setError(requestError.message);
        setFacturas([]);
        setPaginacion(null);
      }
    } finally {
      if (currentRequestId === requestId.current) setLoading(false);
    }
  }, [estadoFiltro, rangoFechas, token]);

  useEffect(() => {
    cargarFacturas(1);
  }, [cargarFacturas]);

  const totalCentimos = useMemo(() => lineas.reduce((total, linea) => {
    const valor = convertirCentimos(linea.importe);
    return valor === null ? total : total + valor;
  }, 0n), [lineas]);

  const facturasVisibles = useMemo(() => facturas.filter((factura) => {
    const texto = [factura.documento_numero, factura.documento_serie, factura.proveedor?.razon_social]
      .filter(Boolean).join(' ').toLocaleLowerCase();
    return !busqueda.trim() || texto.includes(busqueda.trim().toLocaleLowerCase());
  }), [busqueda, facturas]);

  function cambiarValor(campo, valor) {
    limpiarErroresCampos(campo);
    setValues((actuales) => ({ ...actuales, [campo]: valor }));
  }

  function cambiarLinea(indice, campo, valor) {
    limpiarErroresCampos(`detalles.${indice}`);
    setLineas((actuales) => actuales.map((linea, actual) => actual === indice ? { ...linea, [campo]: valor } : linea));
  }

  function lineasDeOrden(ordenesActuales, detallesFactura = []) {
    const listaOrdenes = Array.isArray(ordenesActuales) ? ordenesActuales : (ordenesActuales ? [ordenesActuales] : []);
    const productosCompra = new Map(listaOrdenes.flatMap((orden) => (orden?.detalles ?? []).map((detalle) => [Number(detalle.id), detalle.producto])));
    const detallePorRecepcionYCompra = new Map(detallesFactura.map((detalle) => [`${detalle.recepcion_compra_id}:${detalle.compra_detalle_id}`, detalle]));

    return listaOrdenes.flatMap((orden) => (orden?.recepciones ?? []).flatMap((recepcion) => (recepcion.detalles ?? []).map((detalle) => {
      const anterior = detallePorRecepcionYCompra.get(`${recepcion.id}:${detalle.compra_detalle_id}`);
      const producto = detalle.detalle_compra?.producto ?? productosCompra.get(Number(detalle.compra_detalle_id));

      return {
        key: `${recepcion.id}-${detalle.id}`,
        orden_compra_id: Number(orden.id),
        orden_numero: orden.numero,
        recepcion_compra_id: recepcion.id,
        compra_detalle_id: detalle.compra_detalle_id,
        recepcion_numero: recepcion.numero,
        producto: producto?.nombre ?? `Detalle ${detalle.compra_detalle_id}`,
        codigo_producto: producto?.codigo ?? '',
        cantidad_recibida: String(detalle.cantidad),
        cantidad: anterior?.cantidad ?? '',
        importe: anterior?.importe ?? '',
      };
    })));
  }

  const cargarOrdenesDisponibles = useCallback(async (termino = '', paginaSolicitada = 1, acumular = false) => {
    const solicitud = ++ordenesRequest.current;
    setCargandoOrdenes(true);
    setErrorCargaOrdenes('');
    try {
      const parametros = (estado) => {
        const query = new URLSearchParams({ estado, page: String(paginaSolicitada), por_pagina: '25' });
        if (termino.trim()) query.set('buscar', termino.trim());
        return query.toString();
      };
      const [recibidas, parciales] = await Promise.all([
        apiRequest(`/compras?${parametros('recibida')}`, { token }),
        apiRequest(`/compras?${parametros('recepcion_parcial')}`, { token }),
      ]);
      if (solicitud !== ordenesRequest.current) return false;

      const recibidasActuales = collectionFrom(recibidas, 'compras');
      const parcialesActuales = collectionFrom(parciales, 'compras');
      const filas = [...recibidasActuales, ...parcialesActuales];
      const paginacionRecibidas = paginationFrom(recibidas, 'compras');
      const paginacionParciales = paginationFrom(parciales, 'compras');
      setOrdenes((actuales) => {
        const base = acumular ? actuales : [];
        return [...new Map([...base, ...filas].map((orden) => [Number(orden.id), orden])).values()];
      });
      setPaginaOrdenes(paginaSolicitada);
      setPaginacionOrdenes({
        last_page: Math.max(1, Number(paginacionRecibidas?.last_page ?? 1), Number(paginacionParciales?.last_page ?? 1)),
        total: Number(paginacionRecibidas?.total ?? recibidasActuales.length) + Number(paginacionParciales?.total ?? parcialesActuales.length),
      });
      return true;
    } catch (requestError) {
      if (solicitud === ordenesRequest.current) {
        setErrorCargaOrdenes(requestError.message);
        if (!acumular) setOrdenes([]);
      }
      throw requestError;
    } finally {
      if (solicitud === ordenesRequest.current) setCargandoOrdenes(false);
    }
  }, [token]);

  useEffect(() => {
    if (!formularioAbierto || !formularioListo || !busquedaOrdenesActiva) return undefined;
    const temporizador = window.setTimeout(() => {
      cargarOrdenesDisponibles(busquedaOrdenes, 1).catch(() => {});
    }, 250);
    return () => window.clearTimeout(temporizador);
  }, [busquedaOrdenes, busquedaOrdenesActiva, cargarOrdenesDisponibles, formularioAbierto, formularioListo]);

  async function abrirFormulario(facturaParaEditar = null) {
    setFormularioAbierto(true);
    setFormularioListo(false);
    setError('');
    setErroresCampos({});
    setFacturaEnEdicion(facturaParaEditar?.id ?? null);
    setOrdenes([]);
    setOrdenId('');
    setOrdenSeleccionada(null);
    setOrdenesAdicionalesIds([]);
    setOrdenesAdicionalesDetalle([]);
    setBusquedaOrdenes('');
    setBusquedaOrdenesActiva(false);
    setPaginaOrdenes(1);
    setPaginacionOrdenes(null);
    setErrorCargaOrdenes('');
    setLineas([]);
    setDetalleFactura(null);
    try {
      const cargada = await cargarOrdenesDisponibles('', 1);
      if (!cargada) return;
      setDetalleFactura(null);

      if (facturaParaEditar) {
        const respuesta = await apiRequest(`/facturas-proveedor/${facturaParaEditar.id}`, { token });
        const factura = respuesta?.factura_proveedor;
        if (!factura || factura.estado !== 'borrador') throw new Error('Solo se pueden editar borradores de factura.');
        setFacturaEnEdicion(factura.id);
        setValues({
          documento_tipo: factura.documento_tipo,
          documento_serie: factura.documento_serie,
          documento_numero: factura.documento_numero,
          fecha_documento: String(factura.fecha_documento).slice(0, 10),
          moneda: factura.moneda,
          tipo_cambio: factura.tipo_cambio ?? '1',
          condicion_pago: factura.condicion_pago,
        });
        setCuotas((factura.cuotas ?? []).map((cuota) => ({
          fecha_vencimiento: String(cuota.fecha_vencimiento).slice(0, 10),
          porcentaje: String(cuota.porcentaje),
        })));
        const idsOrdenesFactura = [...new Set((factura.detalles ?? []).map((detalle) => Number(detalle.recepcion?.orden_compra_id)).filter(Boolean))];
        const idsOrdenesCargar = idsOrdenesFactura.length ? idsOrdenesFactura : [Number(factura.orden_compra_id)];
        const ordenesCargadas = await Promise.all(idsOrdenesCargar.map(async (id) => {
          const ordenRespuesta = await apiRequest(`/compras/${id}`, { token });
          return ordenRespuesta?.compra;
        }));
        const ordenPrincipal = ordenesCargadas.find((orden) => Number(orden?.id) === Number(factura.orden_compra_id)) ?? ordenesCargadas[0];
        if (!ordenPrincipal) throw new Error('No se pudieron cargar las órdenes vinculadas a la factura.');
        setOrdenId(String(ordenPrincipal.id));
        setOrdenSeleccionada(ordenPrincipal);
        setOrdenesAdicionalesIds(idsOrdenesCargar.filter((id) => Number(id) !== Number(ordenPrincipal.id)).map(String));
        setOrdenesAdicionalesDetalle(ordenesCargadas.filter((orden) => Number(orden?.id) !== Number(ordenPrincipal.id)).filter(Boolean));
        setCargandoLineas(true);
        setLineas(lineasDeOrden(ordenesCargadas, factura.detalles ?? []));
      } else {
        setFacturaEnEdicion(null);
        setOrdenId('');
        setOrdenSeleccionada(null);
        setOrdenesAdicionalesIds([]);
        setLineas([]);
        setValues({
          documento_tipo: '01',
          documento_serie: 'F001',
          documento_numero: '',
          fecha_documento: fechaActual(company.zona_horaria),
          moneda: company?.codigo_moneda || 'PEN',
          tipo_cambio: '1',
          condicion_pago: 'contado',
        });
        setCuotas([{ fecha_vencimiento: '', porcentaje: '100' }]);
      }
      setFormularioListo(true);
    } catch (requestError) {
      setError(requestError.message);
      setOrdenes([]);
      setOrdenId('');
      setOrdenSeleccionada(null);
      setOrdenesAdicionalesIds([]);
      setLineas([]);
    } finally {
      setCargandoLineas(false);
    }
  }

  function cerrarFormulario() {
    if (saving) return;
    ordenesRequest.current += 1;
    setFormularioAbierto(false);
    setFormularioListo(false);
    setCargandoOrdenes(false);
    setFacturaEnEdicion(null);
    setErroresCampos({});
    setError('');
  }

  async function seleccionarOrden(id) {
    limpiarErroresCampos('orden_compra_id', 'proveedor_id', 'detalles');
    setOrdenId(id);
    setOrdenSeleccionada(null);
    setOrdenesAdicionalesIds([]);
    setOrdenesAdicionalesDetalle([]);
    setLineas([]);
    if (!id) return;

    setCargandoLineas(true);
    setError('');
    try {
      const resultado = await apiRequest(`/compras/${id}`, { token });
      const orden = resultado?.compra;
      const recibos = lineasDeOrden(orden);
      setOrdenSeleccionada(orden ?? null);
      setLineas(recibos);
      if (!recibos.length) setError('La orden seleccionada no tiene líneas recibidas disponibles para facturar.');
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setCargandoLineas(false);
    }
  }

  async function seleccionarOrdenesAdicionales(ids) {
    limpiarErroresCampos('ordenes_compra_ids', 'detalles');
    setOrdenesAdicionalesIds(ids);
    if (!ordenSeleccionada) return;

    setCargandoLineas(true);
    setError('');
    try {
      const adicionales = await Promise.all(ids.map(async (id) => {
        const respuesta = await apiRequest(`/compras/${id}`, { token });
        return respuesta?.compra;
      }));
      const todas = [ordenSeleccionada, ...adicionales].filter(Boolean);
      if (todas.some((orden) => Number(orden.tercero_id) !== Number(ordenSeleccionada.tercero_id))) {
        throw new Error('Solo puedes consolidar órdenes del mismo proveedor.');
      }
      if (todas.some((orden) => orden.moneda !== ordenSeleccionada.moneda)) {
        throw new Error('Solo puedes consolidar órdenes que tengan la misma moneda.');
      }
      const recibos = lineasDeOrden(todas);
      setOrdenesAdicionalesDetalle(adicionales.filter(Boolean));
      setLineas(recibos);
      if (!recibos.length) setError('Las órdenes seleccionadas no tienen líneas recibidas disponibles para facturar.');
    } catch (requestError) {
      setOrdenesAdicionalesIds([]);
      setOrdenesAdicionalesDetalle([]);
      setLineas(lineasDeOrden(ordenSeleccionada));
      setError(requestError.message);
    } finally {
      setCargandoLineas(false);
    }
  }

  function cambiarCuota(indice, campo, valor) {
    limpiarErroresCampos(`cuotas.${indice}.${campo}`);
    setCuotas((actuales) => actuales.map((cuota, actual) => actual === indice ? { ...cuota, [campo]: valor } : cuota));
  }

  function agregarCuota() {
    limpiarErroresCampos('cuotas');
    setCuotas((actuales) => [...actuales, { fecha_vencimiento: '', porcentaje: '' }]);
  }

  function quitarCuota(indice) {
    limpiarErroresCampos('cuotas');
    setCuotas((actuales) => actuales.filter((_, actual) => actual !== indice));
  }

  async function guardarBorrador(event) {
    event.preventDefault();
    setError('');
    setErroresCampos({});
    if (!formularioListo || cargandoOrdenes || cargandoLineas) {
      setError('Espera a que se carguen las órdenes y recepciones antes de guardar.');
      return;
    }
    if (!ordenSeleccionada) {
      setError('Selecciona una orden de compra con recepciones.');
      return;
    }
    const detalles = lineas.map((linea, indice) => ({ linea, indice })).filter(({ linea }) => linea.cantidad.trim() || linea.importe.trim());
    if (!detalles.length || detalles.some(({ linea }) => convertirMicrounidades(linea.cantidad) === null || convertirMicrounidades(linea.cantidad) <= 0n || convertirCentimos(linea.importe) === null || convertirCentimos(linea.importe) <= 0n)) {
      setError('Completa cantidades e importes positivos, con hasta seis decimales para cantidad y dos para importes.');
      return;
    }
    if (totalCentimos <= 0n) {
      setError('El total de la factura debe ser mayor que cero.');
      return;
    }
    if (values.moneda !== company?.codigo_moneda && (!/^\d{1,10}(?:\.\d{1,8})?$/.test(values.tipo_cambio) || Number(values.tipo_cambio) <= 0)) {
      setError('Indica un tipo de cambio positivo para una moneda diferente a la moneda base de la empresa.');
      return;
    }

    let cronograma = [];
    if (values.condicion_pago === 'credito') {
      if (!cuotas.length || cuotas.some((cuota) => !cuota.fecha_vencimiento || !porcentajeValido(cuota.porcentaje) || cuota.fecha_vencimiento <= values.fecha_documento)) {
        setError('Cada cuota de crédito requiere vencimiento posterior a la factura y porcentaje positivo hasta 100%.');
        return;
      }
      for (let indice = 1; indice < cuotas.length; indice++) {
        if (cuotas[indice].fecha_vencimiento <= cuotas[indice - 1].fecha_vencimiento) {
          setError('Las fechas de vencimiento deben ser únicas y cronológicas.');
          return;
        }
      }
      const sumaPorcentajes = cuotas.reduce((total, cuota) => total + porcentajeEnPuntos(cuota.porcentaje), 0n);
      if (sumaPorcentajes !== 1_000_000n) {
        setError('Los porcentajes del cronograma deben sumar exactamente 100%.');
        return;
      }
      cronograma = cuotas;
    }

    setSaving(true);
    const indicesLineasEnviadas = detalles.map(({ indice }) => indice);
    const ordenesConLineas = [...new Set(detalles.map(({ linea }) => Number(linea.orden_compra_id)))];
    try {
      await apiRequest(facturaEnEdicion ? `/facturas-proveedor/${facturaEnEdicion}` : '/facturas-proveedor', {
        token,
        method: facturaEnEdicion ? 'PATCH' : 'POST',
        body: {
          proveedor_id: ordenSeleccionada.tercero_id,
          orden_compra_id: ordenesConLineas[0],
          ordenes_compra_ids: ordenesConLineas,
          documento_tipo: values.documento_tipo,
          documento_serie: values.documento_serie,
          documento_numero: values.documento_numero.trim(),
          fecha_documento: values.fecha_documento,
          moneda: values.moneda,
          ...(values.moneda !== company?.codigo_moneda ? { tipo_cambio: values.tipo_cambio } : {}),
          condicion_pago: values.condicion_pago,
          total: formatearCentimos(totalCentimos),
          ...(values.condicion_pago === 'credito' ? { cuotas: cronograma } : {}),
          detalles: detalles.map(({ linea }) => ({
            recepcion_compra_id: linea.recepcion_compra_id,
            compra_detalle_id: linea.compra_detalle_id,
            cantidad: linea.cantidad,
            importe: formatearCentimos(convertirCentimos(linea.importe)),
          })),
        },
      });
      setFormularioAbierto(false);
      setFacturaEnEdicion(null);
      await cargarFacturas(pagina);
      onNotice?.({ type: 'success', text: facturaEnEdicion ? 'Borrador de factura de proveedor actualizado.' : 'Borrador de factura de proveedor registrado.' });
    } catch (requestError) {
      setErroresCampos(erroresValidacion(requestError, indicesLineasEnviadas));
      setError(requestError.message);
    } finally {
      setSaving(false);
    }
  }

  async function confirmar(factura) {
    setConfirmingId(factura.id);
    setError('');
    try {
      const resultado = await apiRequest(`/facturas-proveedor/${factura.id}/confirmar`, { token, method: 'POST', body: {} });
      await cargarFacturas(pagina);
      onNotice?.({ type: 'success', text: resultado?.message || 'Factura confirmada y cuenta por pagar reconocida.' });
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setConfirmingId(null);
    }
  }

  function abrirAnulacion(factura) {
    const claveIdempotencia = globalThis.crypto?.randomUUID?.()
      ?? `${Date.now()}-${Math.random().toString(36).slice(2)}-${factura.id}`;
    setAnulacionPendiente({ factura, claveIdempotencia });
    setMotivoAnulacion('');
  }

  async function anularBorrador(event) {
    event.preventDefault();
    if (!anulacionPendiente || !motivoAnulacion.trim()) return;
    const { factura, claveIdempotencia } = anulacionPendiente;
    setAnulandoId(factura.id);
    setError('');
    try {
      const resultado = await apiRequest(`/facturas-proveedor/${factura.id}/anular`, {
        token,
        method: 'POST',
        body: { motivo: motivoAnulacion.trim(), clave_idempotencia: claveIdempotencia },
      });
      setAnulacionPendiente(null);
      setMotivoAnulacion('');
      await cargarFacturas(pagina);
      onNotice?.({ type: 'success', text: resultado?.message || 'Borrador anulado.' });
    } catch (requestError) {
      setError(requestError.message);
    } finally {
      setAnulandoId(null);
    }
  }

  if (!puedeVer) {
    return <section className="content-page"><div className="empty-state"><span>◇</span><strong>Acceso de consulta no disponible</strong><p>Esta sección requiere el permiso de lectura de facturas de proveedor.</p></div></section>;
  }

  return <section className="content-page resource-page">
    <div className="page-heading"><div><span className="eyebrow">COMPRAS Y CUENTAS POR PAGAR</span><h1>Facturas de proveedor</h1><p>Registra documentos vinculados a recepciones y confirma el reconocimiento de la obligación.</p></div>{puedeRegistrar && !formularioAbierto && <button className="primary-button" onClick={() => abrirFormulario()}>＋ Nueva factura</button>}</div>
    <div className="inline-info"><span>◇</span> La orden y la recepción no generan deuda. Solo una factura confirmada crea la cuenta por pagar; los documentos confirmados permanecen en el historial.</div>
    {error && <div className="empty-state error-state" role="alert"><span>!</span><strong>No se pudo completar la operación</strong><p>{error}</p></div>}

    {formularioAbierto && <div className="profile-card invoice-form-card">
      {!formularioListo ? <div className="profile-form">
        <header><span className="eyebrow">{facturaEnEdicion ? 'EDITAR BORRADOR' : 'NUEVO DOCUMENTO DEL PROVEEDOR'}</span><h2>{facturaEnEdicion ? 'Editar borrador' : 'Registrar borrador'}</h2><p>La obligación se reconocerá después de revisar y confirmar este documento.</p></header>
        {cargandoOrdenes ? <div className="table-loading" role="status"><span className="spinner" /> Cargando órdenes y recepciones…</div> : <div className="form-actions"><button type="button" className="secondary-button" onClick={cerrarFormulario} disabled={saving}>Cancelar</button><button type="button" className="primary-button" onClick={() => abrirFormulario(facturaEnEdicion ? { id: facturaEnEdicion } : null)} disabled={saving}>Reintentar carga</button></div>}
      </div> : <form className="profile-form" onSubmit={guardarBorrador}>
        <header><span className="eyebrow">{facturaEnEdicion ? 'EDITAR BORRADOR' : 'NUEVO DOCUMENTO DEL PROVEEDOR'}</span><h2>{facturaEnEdicion ? 'Editar borrador' : 'Registrar borrador'}</h2><p>La obligación se reconocerá después de revisar y confirmar este documento.</p></header>
        <Campo label="Orden de compra recibida" required error={buscarErrorCampo('orden_compra_id', 'proveedor_id')}><select value={ordenId} onChange={(event) => seleccionarOrden(event.target.value)} required disabled={cargandoOrdenes || saving || cargandoLineas}><option value="">Selecciona una orden con recepciones</option>{ordenSeleccionada && !ordenes.some((orden) => Number(orden.id) === Number(ordenSeleccionada.id)) && <option value={ordenSeleccionada.id}>{ordenSeleccionada.numero} · {ordenSeleccionada.proveedor?.razon_social ?? `Proveedor ${ordenSeleccionada.tercero_id}`}</option>}{ordenes.map((orden) => <option key={orden.id} value={orden.id}>{orden.numero} · {orden.proveedor?.razon_social ?? `Proveedor ${orden.tercero_id}`}</option>)}</select></Campo>
        <label className="form-field invoice-order-search"><span>Buscar órdenes por número o proveedor</span><input type="search" value={busquedaOrdenes} onChange={(event) => { ordenesRequest.current += 1; setCargandoOrdenes(true); setErrorCargaOrdenes(''); setBusquedaOrdenes(event.target.value); setBusquedaOrdenesActiva(true); setPaginaOrdenes(1); }} placeholder="Escribe un número o proveedor" disabled={saving || cargandoLineas} /></label>
        {formularioListo && ordenId && !ordenSeleccionada && !cargandoLineas && <div className="form-actions"><button type="button" className="secondary-button" onClick={() => seleccionarOrden(ordenId)}>Reintentar carga de la orden</button></div>}
        {ordenSeleccionada && <div className="inline-info"><span>↙</span> Proveedor: {ordenSeleccionada.proveedor?.razon_social}. La API validará que las cantidades e importes no superen lo recibido ni estén duplicados.</div>}
        {ordenSeleccionada && <fieldset className="invoice-extra-orders" disabled={cargandoLineas || cargandoOrdenes || saving}>
          <legend>Consolidar otras órdenes</legend>
          <p>Solo se permiten órdenes del mismo proveedor y moneda. Cada línea conserva su recepción y orden de origen.</p>
          {ordenesAdicionalesDetalle.length > 0 && <div className="invoice-selected-orders" aria-label="Órdenes adicionales seleccionadas">{ordenesAdicionalesDetalle.map((orden) => <button type="button" key={orden.id} className="invoice-selected-order" aria-label={`Retirar orden ${orden.numero}`} onClick={() => seleccionarOrdenesAdicionales(ordenesAdicionalesIds.filter((id) => id !== String(orden.id)))}>{orden.numero} ×</button>)}</div>}
          {ordenes.filter((orden) => Number(orden.id) !== Number(ordenSeleccionada.id)).map((orden) => {
            const compatible = Number(orden.tercero_id) === Number(ordenSeleccionada.tercero_id) && orden.moneda === ordenSeleccionada.moneda;
            const checked = ordenesAdicionalesIds.includes(String(orden.id));
            return <label className="invoice-extra-order" key={orden.id}>
              <input type="checkbox" checked={checked} disabled={!compatible} onChange={(event) => seleccionarOrdenesAdicionales(
                event.target.checked
                  ? [...ordenesAdicionalesIds, String(orden.id)]
                  : ordenesAdicionalesIds.filter((id) => id !== String(orden.id)),
              )} />
              <span>{orden.numero} · {orden.proveedor?.razon_social ?? `Proveedor ${orden.tercero_id}`}{!compatible && <small>Proveedor o moneda diferente</small>}</span>
            </label>;
          })}
          {cargandoOrdenes && <span className="table-loading" role="status">Buscando órdenes…</span>}
          {errorCargaOrdenes && <span className="field-validation-error" role="alert">{errorCargaOrdenes}</span>}
          {!cargandoOrdenes && !errorCargaOrdenes && ordenes.length === 0 && <span className="invoice-orders-empty">No hay órdenes que coincidan con la búsqueda.</span>}
          {paginacionOrdenes && paginaOrdenes < paginacionOrdenes.last_page && <button type="button" className="secondary-button invoice-orders-more" onClick={() => cargarOrdenesDisponibles(busquedaOrdenes, paginaOrdenes + 1, true).catch(() => {})} disabled={cargandoOrdenes || saving}>Cargar más órdenes</button>}
          {renderErrorCampo('ordenes_compra_ids')}
        </fieldset>}
        <div className="form-row invoice-form-grid">
          <Campo label="Tipo de documento" required error={buscarErrorCampo('documento_tipo')}><select value={values.documento_tipo} onChange={(event) => cambiarValor('documento_tipo', event.target.value)}><option value="01">Factura</option><option value="03">Boleta</option><option value="00">Otro documento</option></select></Campo>
          <Campo label="Serie" required error={buscarErrorCampo('documento_serie')}><input value={values.documento_serie} onChange={(event) => cambiarValor('documento_serie', event.target.value.toUpperCase())} maxLength="20" required /></Campo>
          <Campo label="Número del comprobante" required error={buscarErrorCampo('documento_numero')}><input value={values.documento_numero} onChange={(event) => cambiarValor('documento_numero', event.target.value.toUpperCase())} maxLength="30" required /></Campo>
          <Campo label="Fecha del documento" required error={buscarErrorCampo('fecha_documento')}><input type="date" value={values.fecha_documento} onChange={(event) => cambiarValor('fecha_documento', event.target.value)} required /></Campo>
          <Campo label="Moneda" required error={buscarErrorCampo('moneda')}><select value={values.moneda} onChange={(event) => cambiarValor('moneda', event.target.value)}><option value="PEN">PEN — Sol</option><option value="USD">USD — Dólar</option></select></Campo>
          {values.moneda !== company?.codigo_moneda && <Campo label="Tipo de cambio histórico" required error={buscarErrorCampo('tipo_cambio')}><input inputMode="decimal" value={values.tipo_cambio} onChange={(event) => cambiarValor('tipo_cambio', event.target.value)} required pattern="^\d{1,10}(?:\.\d{1,8})?$" /></Campo>}
          <Campo label="Condición de pago" required error={buscarErrorCampo('condicion_pago')}><select value={values.condicion_pago} onChange={(event) => cambiarValor('condicion_pago', event.target.value)}><option value="contado">Contado</option><option value="credito">Crédito</option></select></Campo>
        </div>

        {cargandoLineas ? <div className="table-loading"><span className="spinner" /> Cargando recepciones…</div> : lineas.length > 0 && <fieldset className="line-items-fieldset">
          <legend>Líneas recibidas que se facturarán</legend>
          <div className="table-scroll"><table className="invoice-lines-table"><caption className="sr-only">Líneas de recepción disponibles para facturar</caption><thead><tr><th>Orden</th><th>Recepción</th><th>Producto</th><th>Cantidad recibida</th><th>Cantidad a facturar</th><th>Importe de línea</th></tr></thead><tbody>{lineas.map((linea, indice) => <tr key={linea.key}>
            <td>{linea.orden_numero}</td><td>{linea.recepcion_numero}</td><td>{linea.codigo_producto ? `${linea.codigo_producto} · ` : ''}{linea.producto}</td><td>{linea.cantidad_recibida}</td>
            <td><input aria-label={`Cantidad a facturar ${linea.producto}`} inputMode="decimal" value={linea.cantidad} onChange={(event) => cambiarLinea(indice, 'cantidad', event.target.value)} placeholder="0.000000" {...atributosErrorCampo(`detalles.${indice}.cantidad`)} />{renderErrorCampo(`detalles.${indice}.cantidad`)}</td>
            <td><input aria-label={`Importe de línea ${linea.producto}`} inputMode="decimal" value={linea.importe} onChange={(event) => cambiarLinea(indice, 'importe', event.target.value)} placeholder="0.00" {...atributosErrorCampo(`detalles.${indice}.importe`)} />{renderErrorCampo(`detalles.${indice}.importe`)}</td>
          </tr>)}</tbody></table></div>
          <div className="invoice-total"><span>Total del documento</span><strong>{values.moneda} {formatearCentimos(totalCentimos)}</strong></div>
        </fieldset>}

        {values.condicion_pago === 'credito' && <fieldset className="installments-fieldset"><legend>Cronograma de vencimientos</legend><p className="installments-help">Las cuotas deben sumar 100% y vencer después de la fecha del comprobante.</p>{cuotas.map((cuota, indice) => <div className="installment-edit-row invoice-installment-row" key={`cuota-${indice}`}>
          <span className="installment-number">Cuota {indice + 1}</span>
          <Campo label="Vencimiento" required error={buscarErrorCampo(`cuotas.${indice}.fecha_vencimiento`)}><input type="date" value={cuota.fecha_vencimiento} onChange={(event) => cambiarCuota(indice, 'fecha_vencimiento', event.target.value)} required /></Campo>
          <Campo label="Porcentaje" required error={buscarErrorCampo(`cuotas.${indice}.porcentaje`)}><input inputMode="decimal" value={cuota.porcentaje} onChange={(event) => cambiarCuota(indice, 'porcentaje', event.target.value)} required pattern="^\d{1,3}(?:\.\d{1,4})?$" /></Campo>
          {cuotas.length > 1 && <button type="button" className="action-link danger-link" onClick={() => quitarCuota(indice)} aria-label={`Retirar cuota ${indice + 1}`}>×</button>}
        </div>)}<button type="button" className="action-link" onClick={agregarCuota}>＋ Agregar cuota</button></fieldset>}

        <div className="form-actions"><button type="button" className="secondary-button" onClick={cerrarFormulario} disabled={saving}>Cancelar</button><button type="submit" className="primary-button" disabled={saving || cargandoLineas || (values.condicion_pago === 'credito' && !cuotas.length)}>{saving ? 'Guardando…' : 'Guardar borrador'}</button></div>
      </form>}
    </div>}

    <div className="table-card invoice-table-card">
      <div className="table-toolbar"><div><strong>{busqueda.trim() ? `${facturasVisibles.length} coincidencias en esta página` : `${paginacion?.total ?? facturas.length} facturas`}</strong><small>{loading ? 'Actualizando…' : 'Datos de la empresa activa'}</small></div><div className="toolbar-controls"><label className="quote-filter"><span>Estado</span><select aria-label="Filtrar facturas por estado" value={estadoFiltro} onChange={(event) => { setEstadoFiltro(event.target.value); setPagina(1); }}><option value="">Todos</option><option value="borrador">Borrador</option><option value="confirmada">Confirmada</option><option value="anulada">Anulada</option></select></label><label className="quote-filter"><span>Desde</span><input type="date" aria-label="Fecha desde" value={rangoFechas.desde} max={rangoFechas.hasta || undefined} onChange={(event) => { const desde = event.target.value; setRangoFechas((actual) => ({ desde, hasta: actual.hasta && actual.hasta < desde ? '' : actual.hasta })); setPagina(1); }} /></label><label className="quote-filter"><span>Hasta</span><input type="date" aria-label="Fecha hasta" value={rangoFechas.hasta} min={rangoFechas.desde || undefined} onChange={(event) => { setRangoFechas((actual) => ({ ...actual, hasta: event.target.value })); setPagina(1); }} /></label><label className="search-box"><span className="sr-only">Buscar facturas de esta página</span><span aria-hidden="true">⌕</span><input value={busqueda} onChange={(event) => setBusqueda(event.target.value)} placeholder="Buscar en la página…" /></label><button className="icon-button refresh-button" aria-label="Actualizar facturas" onClick={() => cargarFacturas(pagina)} disabled={loading}>↻</button></div></div>
      {loading ? <div className="table-loading"><span className="spinner" /> Cargando facturas…</div> : facturasVisibles.length === 0 ? <div className="empty-state"><span>▤</span><strong>No hay facturas de proveedor</strong><p>Registra un borrador para una compra que tenga recepciones.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Facturas de proveedor registradas</caption><thead><tr><th>Comprobante</th><th>Fecha</th><th>Proveedor</th><th>Orden</th><th>Pago</th><th>Moneda</th><th>Total</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>{facturasVisibles.map((factura) => <tr key={factura.id}>
        <td>{factura.documento_tipo}-{factura.documento_serie}-{factura.documento_numero}</td><td>{factura.fecha_documento}</td><td>{factura.proveedor?.razon_social ?? '—'}</td><td>{[...new Set((factura.detalles ?? []).map((linea) => linea.recepcion?.orden_compra?.numero).filter(Boolean))].join(', ') || factura.orden_compra?.numero || '—'}</td><td>{factura.condicion_pago}</td><td>{factura.moneda}</td><td>{factura.total}</td><td><span className={`badge ${factura.estado === 'confirmada' ? 'badge-positive' : 'badge-neutral'}`}>{factura.estado}</span></td><td><div className="row-actions"><button className="action-link" aria-label={`Ver detalle de factura ${factura.documento_tipo}-${factura.documento_serie}-${factura.documento_numero}`} onClick={() => setDetalleFactura(factura)}>Detalle</button>{factura.estado === 'borrador' && puedeRegistrar && <button className="action-link" aria-label={`Editar borrador de factura ${factura.documento_tipo}-${factura.documento_serie}-${factura.documento_numero}`} onClick={() => abrirFormulario(factura)}>Editar</button>}{factura.estado === 'borrador' && puedeConfirmar && <button className="action-link" aria-label={`${confirmingId === factura.id ? 'Confirmando' : 'Confirmar'} factura ${factura.documento_tipo}-${factura.documento_serie}-${factura.documento_numero}`} onClick={() => confirmar(factura)} disabled={confirmingId === factura.id}>{confirmingId === factura.id ? 'Confirmando…' : 'Confirmar'}</button>}{factura.estado === 'borrador' && puedeAnular && <button className="action-link danger-link" aria-label={`Anular borrador de factura ${factura.documento_tipo}-${factura.documento_serie}-${factura.documento_numero}`} onClick={() => abrirAnulacion(factura)} disabled={anulandoId === factura.id}>{anulandoId === factura.id ? 'Anulando&hellip;' : 'Anular borrador'}</button>}</div></td>
      </tr>)}</tbody></table></div>}
      {paginacion?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de facturas"><button className="secondary-button" disabled={loading || pagina <= 1} onClick={() => cargarFacturas(pagina - 1)}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page} · {paginacion.total} facturas</span><button className="secondary-button" disabled={loading || pagina >= paginacion.last_page} onClick={() => cargarFacturas(pagina + 1)}>Siguiente</button></div>}
    </div>
    {detalleFactura && <div className="modal-backdrop print-document-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setDetalleFactura(null); }}><section className="modal-card treasury-modal print-document" role="dialog" aria-modal="true" aria-labelledby="supplier-invoice-detail-title">
      <header className="modal-head"><div><span className="eyebrow">COMPRAS · DOCUMENTO INMUTABLE AL CONFIRMAR</span><h2 id="supplier-invoice-detail-title">Factura {detalleFactura.documento_serie}-{detalleFactura.documento_numero}</h2></div><ModalMaximizeButton /><button className="icon-button print-screen-only" aria-label="Cerrar detalle de factura" onClick={() => setDetalleFactura(null)}>×</button></header>
      <div className="print-only document-print-banner"><span>REGISTRO INTERNO DE FACTURA DE PROVEEDOR</span><strong>No es una factura emitida por CAMDIX ERP.</strong></div><div className="treasury-detail-grid"><div><small>Proveedor</small><strong>{detalleFactura.proveedor?.razon_social ?? '—'}</strong></div><div><small>Órdenes de compra</small><strong>{[...new Set((detalleFactura.detalles ?? []).map((linea) => linea.recepcion?.orden_compra?.numero).filter(Boolean))].join(', ') || detalleFactura.orden_compra?.numero || '—'}</strong></div><div><small>Fecha</small><strong>{detalleFactura.fecha_documento}</strong></div><div><small>Condición</small><strong>{detalleFactura.condicion_pago}</strong></div><div><small>Estado</small><strong>{detalleFactura.estado}</strong></div><div><small>Total</small><strong>{detalleFactura.moneda} {detalleFactura.total}</strong></div>{detalleFactura.cuenta_por_pagar && <div><small>Cuenta por pagar</small><strong>#{detalleFactura.cuenta_por_pagar.id}</strong></div>}</div>
      <h3 className="treasury-section-title">Recepciones facturadas</h3>
       <div className="table-scroll"><table><caption className="sr-only">Recepciones incluidas en la factura del proveedor</caption><thead><tr><th>Orden</th><th>Recepción</th><th>Detalle de compra</th><th>Cantidad</th><th>Importe</th></tr></thead><tbody>{(detalleFactura.detalles ?? []).map((detalle) => <tr key={detalle.id}><td>{detalle.recepcion?.orden_compra?.numero ?? `#${detalle.recepcion?.orden_compra_id ?? detalleFactura.orden_compra_id}`}</td><td>{detalle.recepcion?.numero ?? `#${detalle.recepcion_compra_id}`}</td><td>#{detalle.compra_detalle_id}</td><td>{detalle.cantidad}</td><td>{detalleFactura.moneda} {detalle.importe}</td></tr>)}</tbody></table></div>
      {(detalleFactura.cuotas ?? []).length > 0 && <><h3 className="treasury-section-title">Vencimientos</h3><div className="table-scroll"><table><caption className="sr-only">Cronograma de vencimientos de la factura del proveedor</caption><thead><tr><th>Cuota</th><th>Vence</th><th>Porcentaje</th><th>Importe</th></tr></thead><tbody>{detalleFactura.cuotas.map((cuota) => <tr key={cuota.id}><td>{cuota.numero}</td><td>{String(cuota.fecha_vencimiento).slice(0, 10)}</td><td>{cuota.porcentaje}%</td><td>{detalleFactura.moneda} {cuota.importe}</td></tr>)}</tbody></table></div></>}
      <div className="form-actions print-screen-only"><button className="secondary-button" onClick={() => window.print()}>Imprimir registro</button><button className="secondary-button" onClick={() => setDetalleFactura(null)}>Cerrar</button>{detalleFactura.estado === 'borrador' && puedeRegistrar && <button className="primary-button" onClick={() => { setDetalleFactura(null); abrirFormulario(detalleFactura); }}>Editar borrador</button>}</div>
    </section></div>}
    {anulacionPendiente && <div className="modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !anulandoId) setAnulacionPendiente(null); }}><section className="modal-card treasury-modal" role="dialog" aria-modal="true" aria-labelledby="supplier-invoice-cancel-title"><header className="modal-head"><div><span className="eyebrow">COMPRAS - BORRADOR</span><h2 id="supplier-invoice-cancel-title">Anular borrador de factura</h2></div><button type="button" className="icon-button" aria-label="Cerrar anulaci&oacute;n" onClick={() => setAnulacionPendiente(null)} disabled={Boolean(anulandoId)}>&times;</button></header><p>La anulaci&oacute;n conserva el documento y su motivo. No crea una cuenta por pagar ni modifica existencias.</p><form onSubmit={anularBorrador}><label className="form-field"><span>Motivo <b>*</b></span><textarea value={motivoAnulacion} onChange={(event) => setMotivoAnulacion(event.target.value)} rows="4" maxLength="500" required autoFocus /></label><div className="form-actions"><button type="button" className="secondary-button" onClick={() => setAnulacionPendiente(null)} disabled={Boolean(anulandoId)}>Cancelar</button><button type="submit" className="primary-button danger-button" disabled={Boolean(anulandoId) || !motivoAnulacion.trim()}>{anulandoId ? 'Anulando...' : 'Confirmar anulaci\u00f3n'}</button></div></form></section></div>}
  </section>;
}
