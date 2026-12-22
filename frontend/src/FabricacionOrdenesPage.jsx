import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import { fechaISOEnZona, formatearFechaEnZona, primerDiaDelMesISO } from './fechasEmpresa.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import SelectorRemoto from './SelectorRemoto.jsx';
import RecepcionesPreliminaresProduccionPanel from './RecepcionesPreliminaresProduccionPanel.jsx';
import './fabricacion-formulas.css';

const FORMULARIO_VACIO = { codigo: '', formula_produccion_id: '', version_id: '', cantidad_objetivo: '', fecha_programada: '' };

function cantidadPositiva(valor) {
  const texto = String(valor).trim();
  return /^\d{1,16}(?:\.\d{1,6})?$/.test(texto) && /[1-9]/.test(texto);
}

function claveSegura() {
  if (!globalThis.crypto?.randomUUID) throw new Error('El navegador no pudo generar una clave segura para esta operaciÃ³n.');
  return globalThis.crypto.randomUUID();
}

function clavePara(referencia, datos) {
  const firma = JSON.stringify(datos);
  if (referencia.current?.firma !== firma) referencia.current = { firma, clave: claveSegura() };
  return referencia.current.clave;
}

function aMicros(valor) {
  const [entero, fraccion = ''] = String(valor ?? '0').split('.');
  if (!/^\d+$/.test(entero) || !/^\d{0,6}$/.test(fraccion)) return 0n;
  return (BigInt(entero) * 1_000_000n) + BigInt(fraccion.padEnd(6, '0') || '0');
}

function deMicros(valor) {
  const unidades = valor < 0n ? 0n : valor;
  return `${unidades / 1_000_000n}.${String(unidades % 1_000_000n).padStart(6, '0')}`;
}

async function consultarColeccionCompleta(endpoint, token, clave) {
  const primera = await apiRequest(`${endpoint}${endpoint.includes('?') ? '&' : '?'}por_pagina=100&page=1`, { token });
  const filas = [...collectionFrom(primera, clave)];
  const ultima = Number(paginationFrom(primera, clave)?.last_page ?? 1);
  for (let pagina = 2; pagina <= ultima; pagina += 1) {
    const respuesta = await apiRequest(`${endpoint}${endpoint.includes('?') ? '&' : '?'}por_pagina=100&page=${pagina}`, { token });
    filas.push(...collectionFrom(respuesta, clave));
  }
  return filas;
}

function ErrorApi({ error, onRetry }) {
  if (!error) return null;
  return <div className="formula-alert" role="alert" aria-live="assertive" aria-atomic="true"><span>{error}</span>{onRetry && <button type="button" className="secondary-button" onClick={onRetry}>Reintentar</button>}</div>;
}

export default function FabricacionOrdenesPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const hoyEmpresa = fechaISOEnZona(new Date(), company?.zona_horaria);
  const [ordenes, setOrdenes] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [buscar, setBuscar] = useState('');
  const [buscarAplicado, setBuscarAplicado] = useState('');
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [formulario, setFormulario] = useState(null);
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const [formulas, setFormulas] = useState([]);
  const [versiones, setVersiones] = useState([]);
  const [cargandoFormulas, setCargandoFormulas] = useState(false);
  const [cargandoVersiones, setCargandoVersiones] = useState(false);
  const [detalle, setDetalle] = useState(null);
  const [cargandoDetalle, setCargandoDetalle] = useState(false);
  const [reporteCostos, setReporteCostos] = useState(null);
  const [cargandoCostos, setCargandoCostos] = useState(false);
  const [errorCostos, setErrorCostos] = useState('');
  const [ordenParaCancelar, setOrdenParaCancelar] = useState(null);
  const [motivoCancelacion, setMotivoCancelacion] = useState('');
  const [cancelando, setCancelando] = useState(false);
  const [errorCancelacion, setErrorCancelacion] = useState('');
  const [reservas, setReservas] = useState([]);
  const [cargandoReservas, setCargandoReservas] = useState(false);
  const [errorReservas, setErrorReservas] = useState('');
  const [formularioReserva, setFormularioReserva] = useState(null);
  const [cantidadReserva, setCantidadReserva] = useState('');
  const [almacenReservaId, setAlmacenReservaId] = useState('');
  const [guardandoReserva, setGuardandoReserva] = useState(false);
  const [errorFormularioReserva, setErrorFormularioReserva] = useState('');
  const [formularioLiberacion, setFormularioLiberacion] = useState(null);
  const [cantidadLiberacion, setCantidadLiberacion] = useState('');
  const [motivoLiberacion, setMotivoLiberacion] = useState('');
  const [guardandoLiberacion, setGuardandoLiberacion] = useState(false);
  const [errorFormularioLiberacion, setErrorFormularioLiberacion] = useState('');
  const [formularioConsumo, setFormularioConsumo] = useState(null);
  const [cantidadConsumo, setCantidadConsumo] = useState('');
  const [guardandoConsumo, setGuardandoConsumo] = useState(false);
  const [errorFormularioConsumo, setErrorFormularioConsumo] = useState('');
  const [seleccionManualConsumo, setSeleccionManualConsumo] = useState(false);
  const [cargandoIdentidadesConsumo, setCargandoIdentidadesConsumo] = useState(false);
  const [lotesDisponiblesConsumo, setLotesDisponiblesConsumo] = useState([]);
  const [seriesDisponiblesConsumo, setSeriesDisponiblesConsumo] = useState([]);
  const [seriesPorLoteConsumo, setSeriesPorLoteConsumo] = useState({});
  const [lotesConsumo, setLotesConsumo] = useState([]);
  const [seriesSeleccionadasConsumo, setSeriesSeleccionadasConsumo] = useState([]);
  const [motivoSeleccionConsumo, setMotivoSeleccionConsumo] = useState('');
  const [formularioMerma, setFormularioMerma] = useState(null);
  const [cantidadMerma, setCantidadMerma] = useState('');
  const [motivoMerma, setMotivoMerma] = useState('');
  const [guardandoMerma, setGuardandoMerma] = useState(false);
  const [errorFormularioMerma, setErrorFormularioMerma] = useState('');
  const [mostrarHistorialMermas, setMostrarHistorialMermas] = useState(false);
  const [mermas, setMermas] = useState([]);
  const [paginaMermas, setPaginaMermas] = useState(1);
  const [paginacionMermas, setPaginacionMermas] = useState(null);
  const [desdeMermas, setDesdeMermas] = useState(() => primerDiaDelMesISO(hoyEmpresa));
  const [hastaMermas, setHastaMermas] = useState(hoyEmpresa);
  const [cargandoMermas, setCargandoMermas] = useState(false);
  const [errorMermas, setErrorMermas] = useState('');
  const [exportandoMermas, setExportandoMermas] = useState(false);
  const [errorExportacionMermas, setErrorExportacionMermas] = useState('');
  const claveReserva = useRef(null);
  const claveLiberacion = useRef(null);
  const claveConsumo = useRef(null);
  const claveMerma = useRef(null);
  const solicitudes = useRef({ lista: 0, detalle: 0, formulas: 0, versiones: 0, reservas: 0, mermas: 0, costos: 0 });

  const puedeVer = permissions.includes('fabricacion.ordenes.ver');
  const puedeExportarMermas = puedeVer && permissions.includes('reportes.exportar');
  const puedeVerCostos = puedeVer && permissions.includes('fabricacion.ordenes.costos.ver');
  const puedePlanificar = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.planificar') && permissions.includes('fabricacion.formulas.ver');
  const puedeCancelar = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.cancelar');
  const puedeReservar = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.planificar') && permissions.includes('inventario.reservas.crear');
  const puedeLiberarReserva = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.planificar') && permissions.includes('inventario.reservas.liberar');
  const puedeConsumirReserva = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.consumir');
  const puedeSeleccionManualConsumo = permissions.includes('inventario.ver') && permissions.includes('inventario.lotes.seleccion_manual');
  const puedeRegistrarMerma = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.registrar_mermas');
  const puedePlanificarOrdenes = puedeVer && !readOnly && permissions.includes('fabricacion.ordenes.planificar');
  const puedeConsultarAlmacenes = permissions.includes('inventario.almacenes.ver');

  const cargarMermas = useCallback(async (paginaSolicitada = paginaMermas) => {
    if (!puedeVer) { setCargandoMermas(false); return; }
    const actual = ++solicitudes.current.mermas;
    setCargandoMermas(true);
    setErrorMermas('');
    const parametros = new URLSearchParams({
      desde: desdeMermas,
      hasta: hastaMermas,
      pagina: String(paginaSolicitada),
      por_pagina: '20',
    });
    try {
      const respuesta = await apiRequest(`/fabricacion/mermas?${parametros.toString()}`, { token });
      if (actual !== solicitudes.current.mermas) return;
      setMermas(Array.isArray(respuesta.reporte?.datos) ? respuesta.reporte.datos : []);
      setPaginacionMermas(respuesta.reporte?.paginacion ?? null);
      setPaginaMermas(paginaSolicitada);
    } catch (fallo) {
      if (actual === solicitudes.current.mermas) setErrorMermas(fallo.message || 'No se pudo cargar el historial de mermas.');
    } finally {
      if (actual === solicitudes.current.mermas) setCargandoMermas(false);
    }
  }, [desdeMermas, hastaMermas, paginaMermas, puedeVer, token]);

  const exportarMermas = async () => {
    const parametros = new URLSearchParams({ desde: desdeMermas, hasta: hastaMermas });
    setExportandoMermas(true);
    setErrorExportacionMermas('');
    try {
      const archivo = await apiBlob(`/fabricacion/mermas/exportar?${parametros.toString()}`, { token });
      const url = URL.createObjectURL(archivo);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `mermas_produccion_${desdeMermas}_${hastaMermas}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (fallo) {
      setErrorExportacionMermas(fallo.message || 'No se pudo exportar el historial de mermas.');
    } finally {
      setExportandoMermas(false);
    }
  };

  const cargar = useCallback(async (paginaSolicitada = pagina, termino = buscarAplicado) => {
    if (!puedeVer) { setCargando(false); return; }
    const actual = ++solicitudes.current.lista;
    setCargando(true);
    setError('');
    const params = new URLSearchParams({ por_pagina: '20', page: String(paginaSolicitada) });
    if (termino.trim()) params.set('buscar', termino.trim());
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes?${params.toString()}`, { token });
      if (actual !== solicitudes.current.lista) return;
      setOrdenes(collectionFrom(respuesta, 'ordenes'));
      setPaginacion(paginationFrom(respuesta, 'ordenes'));
    } catch (fallo) {
      if (actual === solicitudes.current.lista) setError(fallo.message || 'No se pudieron cargar las órdenes de producción.');
    } finally {
      if (actual === solicitudes.current.lista) setCargando(false);
    }
  }, [pagina, buscarAplicado, puedeVer, token]);

  useEffect(() => {
    const actuales = solicitudes.current;
    const timer = window.setTimeout(() => cargar(), 0);
    return () => {
      window.clearTimeout(timer);
      Object.keys(actuales).forEach((key) => { actuales[key] += 1; });
    };
  }, [cargar]);

  useEffect(() => {
    solicitudes.current.detalle += 1;
    solicitudes.current.reservas += 1;
    solicitudes.current.costos += 1;
    setDetalle(null);
    setReservas([]);
    setReporteCostos(null);
    setCargandoCostos(false);
    setErrorCostos('');
  }, [company?.id, token]);

  const cargarFormulas = useCallback(async () => {
    const actual = ++solicitudes.current.formulas;
    setCargandoFormulas(true);
    setErrorFormulario('');
    try {
      const respuesta = await apiRequest('/fabricacion/formulas?activo=1&por_pagina=100', { token });
      if (actual === solicitudes.current.formulas) setFormulas(collectionFrom(respuesta, 'formulas'));
    } catch (fallo) {
      if (actual === solicitudes.current.formulas) setErrorFormulario(fallo.message || 'No se pudieron cargar las fórmulas. Reintenta antes de crear la orden.');
    } finally {
      if (actual === solicitudes.current.formulas) setCargandoFormulas(false);
    }
  }, [token]);

  const seleccionarFormula = useCallback(async (formulaId) => {
    setFormulario((actual) => ({ ...actual, formula_produccion_id: formulaId, version_id: '' }));
    setVersiones([]);
    if (!formulaId) return;
    const actual = ++solicitudes.current.versiones;
    setCargandoVersiones(true);
    setErrorFormulario('');
    try {
      const respuesta = await apiRequest(`/fabricacion/formulas/${formulaId}`, { token });
      if (actual === solicitudes.current.versiones) setVersiones((respuesta.versiones ?? []).filter((version) => version.estado === 'publicada'));
    } catch (fallo) {
      if (actual === solicitudes.current.versiones) setErrorFormulario(fallo.message || 'No se pudieron cargar las versiones publicadas. Reintenta.');
    } finally {
      if (actual === solicitudes.current.versiones) setCargandoVersiones(false);
    }
  }, [token]);

  const cargarReservas = useCallback(async (ordenId) => {
    const actual = ++solicitudes.current.reservas;
    setCargandoReservas(true);
    setErrorReservas('');
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${ordenId}/reservas`, { token });
      if (actual === solicitudes.current.reservas) setReservas(Array.isArray(respuesta.reservas) ? respuesta.reservas : []);
    } catch (fallo) {
      if (actual === solicitudes.current.reservas) setErrorReservas(fallo.message || 'No se pudieron cargar las reservas de materiales.');
    } finally {
      if (actual === solicitudes.current.reservas) setCargandoReservas(false);
    }
  }, [token]);

  const cargarCostosOperativos = useCallback(async (ordenId) => {
    if (!puedeVerCostos) { setCargandoCostos(false); return; }
    const actual = ++solicitudes.current.costos;
    setCargandoCostos(true);
    setErrorCostos('');
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${ordenId}/costos-operativos`, { token });
      if (actual === solicitudes.current.costos) setReporteCostos(respuesta.reporte ?? null);
    } catch (fallo) {
      if (actual === solicitudes.current.costos) setErrorCostos(fallo.message || 'No se pudo consultar el costo operativo de materiales.');
    } finally {
      if (actual === solicitudes.current.costos) setCargandoCostos(false);
    }
  }, [puedeVerCostos, token]);

  const abrirDetalle = useCallback(async (id) => {
    const actual = ++solicitudes.current.detalle;
    setDetalle(null);
    setReporteCostos(null);
    setReservas([]);
    setErrorReservas('');
    setErrorCostos('');
    setCargandoDetalle(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${id}`, { token });
      if (actual === solicitudes.current.detalle) {
        setDetalle(respuesta.orden);
        await Promise.all([
          cargarReservas(id),
          puedeVerCostos ? cargarCostosOperativos(id) : Promise.resolve(),
        ]);
      }
    } catch (fallo) {
      if (actual === solicitudes.current.detalle) setError(fallo.message || 'No se pudo consultar la orden.');
    } finally {
      if (actual === solicitudes.current.detalle) setCargandoDetalle(false);
    }
  }, [cargarCostosOperativos, cargarReservas, puedeVerCostos, token]);

  async function crear(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (!formulario.codigo.trim()) { setErrorFormulario('Indica un código para la orden.'); return; }
    if (!formulario.formula_produccion_id || !formulario.version_id) { setErrorFormulario('Selecciona una fórmula y una versión publicada.'); return; }
    if (!cantidadPositiva(formulario.cantidad_objetivo)) { setErrorFormulario('La cantidad objetivo debe ser positiva y tener hasta seis decimales.'); return; }
    setGuardando(true);
    try {
      const respuesta = await apiRequest('/fabricacion/ordenes', {
        token, method: 'POST',
        body: {
          codigo: formulario.codigo.trim(),
          formula_produccion_id: Number(formulario.formula_produccion_id),
          version_id: Number(formulario.version_id),
          cantidad_objetivo: formulario.cantidad_objetivo.trim(),
          ...(formulario.fecha_programada ? { fecha_programada: formulario.fecha_programada } : {}),
        },
      });
      setFormulario(null);
      setPagina(1);
      await cargar(1, buscarAplicado);
      if (respuesta.orden?.id) await abrirDetalle(respuesta.orden.id);
      onNotice?.({ type: 'success', text: respuesta.message || 'Orden de producción planificada.' });
    } catch (fallo) {
      setErrorFormulario(fallo.message || 'No se pudo planificar la orden.');
    } finally {
      setGuardando(false);
    }
  }

  async function reservar(event) {
    event.preventDefault();
    setErrorFormularioReserva('');
    if (!formularioReserva || !almacenReservaId || !cantidadPositiva(cantidadReserva)) {
      setErrorFormularioReserva('Selecciona un almacÃ©n e indica una cantidad positiva de hasta seis decimales.');
      return;
    }
    setGuardandoReserva(true);
    const datos = {
      componente_id: Number(formularioReserva.id),
      almacen_id: Number(almacenReservaId),
      cantidad: cantidadReserva.trim(),
    };
    try {
      const clave = clavePara(claveReserva, datos);
      const respuesta = await apiRequest(`/fabricacion/ordenes/${detalle.id}/reservas`, {
        token,
        method: 'POST',
        body: { ...datos, clave_idempotencia: clave },
      });
      claveReserva.current = null;
      setFormularioReserva(null);
      setCantidadReserva('');
      setAlmacenReservaId('');
      await cargarReservas(detalle.id);
      onNotice?.({ type: 'success', text: respuesta.message || 'Material reservado para la orden.' });
    } catch (fallo) {
      setErrorFormularioReserva(fallo.message || 'No se pudo reservar el material. Puedes reintentar sin cambiar los datos para conservar la misma clave.');
    } finally {
      setGuardandoReserva(false);
    }
  }

  async function liberarReserva(event) {
    event.preventDefault();
    setErrorFormularioLiberacion('');
    if (!formularioLiberacion || !cantidadPositiva(cantidadLiberacion) || !motivoLiberacion.trim()) {
      setErrorFormularioLiberacion('Indica una cantidad positiva y el motivo de liberaciÃ³n.');
      return;
    }
    setGuardandoLiberacion(true);
    const datos = {
      reserva_id: Number(formularioLiberacion.id),
      cantidad: cantidadLiberacion.trim(),
      motivo: motivoLiberacion.trim(),
    };
    try {
      const clave = clavePara(claveLiberacion, datos);
      const respuesta = await apiRequest(`/fabricacion/ordenes/${detalle.id}/reservas/${formularioLiberacion.id}/liberar`, {
        token,
        method: 'POST',
        body: { cantidad: datos.cantidad, motivo: datos.motivo, clave_idempotencia: clave },
      });
      claveLiberacion.current = null;
      setFormularioLiberacion(null);
      setCantidadLiberacion('');
      setMotivoLiberacion('');
      await cargarReservas(detalle.id);
      onNotice?.({ type: 'success', text: respuesta.message || 'Reserva de material liberada.' });
    } catch (fallo) {
      setErrorFormularioLiberacion(fallo.message || 'No se pudo liberar el material. Puedes reintentar sin cambiar los datos para conservar la misma clave.');
    } finally {
      setGuardandoLiberacion(false);
    }
  }

  async function consumirReserva(event) {
    event.preventDefault();
    setErrorFormularioConsumo('');
    if (!formularioConsumo || !cantidadPositiva(cantidadConsumo)) {
      setErrorFormularioConsumo('Indica una cantidad positiva para el consumo.');
      return;
    }
    const cantidadSolicitada = aMicros(cantidadConsumo);
    let seleccion = {};
    if (seleccionManualConsumo) {
      if (!puedeSeleccionManualConsumo) {
        setErrorFormularioConsumo('Se requieren los permisos de consulta de inventario y selección manual.');
        return;
      }
      if (!motivoSeleccionConsumo.trim()) {
        setErrorFormularioConsumo('Indica el motivo de la selección manual.');
        return;
      }
      if (formularioConsumo.controla_lotes) {
        const ids = lotesConsumo.map((fila) => String(fila.lote_id));
        const sumaLotes = lotesConsumo.reduce((suma, fila) => suma + aMicros(fila.cantidad), 0n);
        if (lotesConsumo.length === 0 || ids.some((id) => !id || id === 'undefined') || new Set(ids).size !== ids.length || sumaLotes !== cantidadSolicitada) {
          setErrorFormularioConsumo('Selecciona lotes únicos y distribuye exactamente la cantidad que vas a consumir.');
          return;
        }
        if (formularioConsumo.controla_series && lotesConsumo.some((fila) => fila.series?.length > 0 && fila.series.length !== Number(aMicros(fila.cantidad) / 1_000_000n))) {
          setErrorFormularioConsumo('Si eliges series, selecciona una por cada unidad del lote.');
          return;
        }
        seleccion = {
          lotes: lotesConsumo.map((fila) => ({
            lote_id: Number(fila.lote_id),
            cantidad: String(fila.cantidad).trim(),
            ...(formularioConsumo.controla_series && fila.series?.length ? { series: fila.series.map((serieId) => ({ serie_id: Number(serieId) })) } : {}),
          })),
          motivo_seleccion_lote: motivoSeleccionConsumo.trim(),
        };
      } else if (formularioConsumo.controla_series) {
        if (cantidadSolicitada % 1_000_000n !== 0n || seriesSeleccionadasConsumo.length !== Number(cantidadSolicitada / 1_000_000n)) {
          setErrorFormularioConsumo('Selecciona una serie distinta por cada unidad entera que vas a consumir.');
          return;
        }
        seleccion = {
          series: seriesSeleccionadasConsumo.map((serieId) => ({ serie_id: Number(serieId) })),
          motivo_seleccion_lote: motivoSeleccionConsumo.trim(),
        };
      } else {
        setErrorFormularioConsumo('Este producto no controla lotes ni series para seleccionar manualmente.');
        return;
      }
    }
    setGuardandoConsumo(true);
    const datos = { reserva_id: Number(formularioConsumo.id), cantidad: cantidadConsumo.trim(), ...seleccion };
    try {
      const clave = clavePara(claveConsumo, datos);
      const respuesta = await apiRequest(`/fabricacion/ordenes/${detalle.id}/reservas/${formularioConsumo.id}/consumir`, {
        token,
        method: 'POST',
        body: { cantidad: datos.cantidad, clave_idempotencia: clave, ...seleccion },
      });
      claveConsumo.current = null;
      setFormularioConsumo(null);
      setCantidadConsumo('');
      setSeleccionManualConsumo(false);
      setLotesConsumo([]);
      setSeriesSeleccionadasConsumo([]);
      setMotivoSeleccionConsumo('');
      await abrirDetalle(detalle.id);
      onNotice?.({ type: 'success', text: respuesta.message || 'Consumo de material registrado en inventario.' });
    } catch (fallo) {
      setErrorFormularioConsumo(fallo.message || 'No se pudo registrar el consumo. Puedes reintentar sin cambiar los datos para conservar la misma clave.');
    } finally {
      setGuardandoConsumo(false);
    }
  }

  async function iniciarSeleccionManualConsumo() {
    if (!formularioConsumo || !puedeSeleccionManualConsumo || cargandoIdentidadesConsumo) return;
    if (seleccionManualConsumo) {
      setSeleccionManualConsumo(false);
      setLotesConsumo([]);
      setSeriesSeleccionadasConsumo([]);
      setMotivoSeleccionConsumo('');
      claveConsumo.current = null;
      return;
    }
    setCargandoIdentidadesConsumo(true);
    setErrorFormularioConsumo('');
    try {
      const productoId = Number(formularioConsumo.producto_id);
      const almacenId = Number(formularioConsumo.almacen?.id);
      if (!productoId || !almacenId) throw new Error('No se pudo determinar el producto y almacén de la reserva.');
      if (formularioConsumo.controla_lotes) {
        const filas = await consultarColeccionCompleta(`/inventario/lotes?producto_id=${productoId}&almacen_id=${almacenId}&estado=disponible`, token, 'lotes');
        const hoy = fechaISOEnZona(new Date(), company?.zona_horaria);
        const disponibles = filas.filter((lote) => (!lote.fecha_vencimiento || lote.fecha_vencimiento >= hoy)
          && (lote.saldos ?? []).some((saldo) => Number(saldo.almacen_id) === almacenId && Number(saldo.cantidad) > 0));
        if (disponibles.length === 0) throw new Error('No hay lotes disponibles y vigentes para esta reserva.');
        setLotesDisponiblesConsumo(disponibles);
        setLotesConsumo([{ lote_id: '', cantidad: cantidadConsumo, series: [] }]);
      } else if (formularioConsumo.controla_series) {
        const filas = await consultarColeccionCompleta(`/inventario/series?producto_id=${productoId}&almacen_id=${almacenId}&estado=disponible`, token, 'series');
        if (filas.length === 0) throw new Error('No hay series disponibles para esta reserva.');
        setSeriesDisponiblesConsumo(filas);
        setSeriesSeleccionadasConsumo([]);
      }
      setSeleccionManualConsumo(true);
      setMotivoSeleccionConsumo('');
      claveConsumo.current = null;
    } catch (fallo) {
      setErrorFormularioConsumo(fallo.message || 'No se pudieron cargar las identidades disponibles.');
    } finally {
      setCargandoIdentidadesConsumo(false);
    }
  }

  async function cambiarLoteConsumo(indice, loteId) {
    setLotesConsumo((actuales) => actuales.map((fila, i) => i === indice ? { ...fila, lote_id: loteId, series: [] } : fila));
    claveConsumo.current = null;
    if (!formularioConsumo?.controla_series || !loteId) return;
    setCargandoIdentidadesConsumo(true);
    setErrorFormularioConsumo('');
    try {
      const filas = await consultarColeccionCompleta(`/inventario/series?producto_id=${Number(formularioConsumo.producto_id)}&almacen_id=${Number(formularioConsumo.almacen?.id)}&lote_id=${Number(loteId)}&estado=disponible`, token, 'series');
      setSeriesPorLoteConsumo((actuales) => ({ ...actuales, [loteId]: filas }));
    } catch (fallo) {
      setErrorFormularioConsumo(fallo.message || 'No se pudieron consultar las series del lote.');
    } finally {
      setCargandoIdentidadesConsumo(false);
    }
  }

  async function registrarMerma(event) {
    event.preventDefault();
    setErrorFormularioMerma('');
    if (!formularioMerma || !cantidadPositiva(cantidadMerma) || !motivoMerma.trim()) {
      setErrorFormularioMerma('Indica una cantidad positiva y el motivo de la merma.');
      return;
    }
    setGuardandoMerma(true);
    const datos = {
      reserva_id: Number(formularioMerma.id),
      cantidad: cantidadMerma.trim(),
      motivo: motivoMerma.trim(),
    };
    try {
      const clave = clavePara(claveMerma, datos);
      const respuesta = await apiRequest(`/fabricacion/ordenes/${detalle.id}/reservas/${formularioMerma.id}/mermas`, {
        token,
        method: 'POST',
        body: { cantidad: datos.cantidad, motivo: datos.motivo, clave_idempotencia: clave },
      });
      claveMerma.current = null;
      setFormularioMerma(null);
      setCantidadMerma('');
      setMotivoMerma('');
      await abrirDetalle(detalle.id);
      onNotice?.({ type: 'success', text: respuesta.message || 'Merma de material registrada en inventario.' });
    } catch (fallo) {
      setErrorFormularioMerma(fallo.message || 'No se pudo registrar la merma. Puedes reintentar sin cambiar los datos para conservar la misma clave.');
    } finally {
      setGuardandoMerma(false);
    }
  }

  async function cancelar(event) {
    event.preventDefault();
    setErrorCancelacion('');
    if (!ordenParaCancelar || !motivoCancelacion.trim()) {
      setErrorCancelacion('Indica el motivo de cancelación.');
      return;
    }
    setCancelando(true);
    try {
      const respuesta = await apiRequest(`/fabricacion/ordenes/${ordenParaCancelar.id}/cancelar`, {
        token,
        method: 'POST',
        body: { motivo: motivoCancelacion.trim() },
      });
      setDetalle(respuesta.orden);
      setOrdenParaCancelar(null);
      setMotivoCancelacion('');
      setPagina(1);
      await cargar(1, buscarAplicado);
      onNotice?.({ type: 'success', text: respuesta.message || 'Orden de producción cancelada.' });
    } catch (fallo) {
      setErrorCancelacion(fallo.message || 'No se pudo cancelar la orden.');
    } finally {
      setCancelando(false);
    }
  }

  if (!puedeVer) return <section className="formula-page"><div className="empty-state"><strong>No tienes permiso para consultar órdenes de producción</strong><p>Solicita acceso a un administrador de la empresa.</p></div></section>;
  const componentes = detalle?.version?.componentes ?? [];
  const resumenComponente = (componente) => {
    const reservasComponente = reservas.filter((reserva) => Number(reserva.componente?.id) === Number(componente.id));
    const cantidadActiva = reservasComponente.reduce((total, reserva) => total + aMicros(reserva.cantidad_activa ?? '0'), 0n);
    const requerida = aMicros(componente.cantidad_requerida ?? '0');

    return {
      reservas: reservasComponente,
      activa: deMicros(cantidadActiva),
      pendiente: deMicros(requerida > cantidadActiva ? requerida - cantidadActiva : 0n),
    };
  };

  return <section className="formula-page" aria-labelledby="ordenes-produccion-title">
    <header className="formula-page-header">
      <div><span className="eyebrow">FABRICACIÓN · {company?.nombre_comercial || company?.razon_social || 'EMPRESA ACTIVA'}</span><h1 id="ordenes-produccion-title">Órdenes de producción</h1><p>Planifica cantidades a partir de fórmulas publicadas. La planificacion no reserva materiales automaticamente. Las reservas manuales reducen la disponibilidad, sin mover el stock fisico ni registrar movimientos de kardex.</p></div>
      {puedePlanificar && <button type="button" className="primary-button" onClick={() => { setErrorFormulario(''); setFormulario({ ...FORMULARIO_VACIO }); cargarFormulas(); }} disabled={cargandoFormulas}>Planificar producción</button>}
    </header>
    <ErrorApi error={error} onRetry={() => cargar()} />
    <div className="formula-inline-actions formula-history-toggle"><button type="button" className="secondary-button" aria-expanded={mostrarHistorialMermas} aria-controls="fabricacion-historial-mermas" onClick={() => { const mostrar = !mostrarHistorialMermas; setMostrarHistorialMermas(mostrar); if (mostrar) cargarMermas(1); }} disabled={cargandoMermas}>Historial de mermas</button></div>
    {mostrarHistorialMermas && <section id="fabricacion-historial-mermas" className="formula-detail-panel formula-reservation-panel" aria-labelledby="fabricacion-historial-mermas-title">
      <header className="formula-reservation-heading"><div><span className="eyebrow">TRAZABILIDAD OPERATIVA</span><h2 id="fabricacion-historial-mermas-title">Historial de mermas de producción</h2></div><div className="formula-inline-actions">{puedeExportarMermas && <button type="button" className="secondary-button" onClick={exportarMermas} disabled={exportandoMermas || !desdeMermas || !hastaMermas}>{exportandoMermas ? 'Preparando CSV...' : 'Exportar CSV'}</button>}<button type="button" className="secondary-button" onClick={() => cargarMermas()} disabled={cargandoMermas}>{cargandoMermas ? 'Actualizando...' : 'Actualizar'}</button></div></header>
      <form className="formula-search" role="search" onSubmit={(event) => { event.preventDefault(); cargarMermas(1); }}>
        <label htmlFor="mermas-produccion-desde">Desde</label><input id="mermas-produccion-desde" type="date" value={desdeMermas} max={hastaMermas} onChange={(event) => setDesdeMermas(event.target.value)} required />
        <label htmlFor="mermas-produccion-hasta">Hasta</label><input id="mermas-produccion-hasta" type="date" value={hastaMermas} min={desdeMermas} onChange={(event) => setHastaMermas(event.target.value)} required />
        <button type="submit" className="secondary-button" disabled={cargandoMermas || !desdeMermas || !hastaMermas}>{cargandoMermas ? 'Consultando...' : 'Consultar'}</button>
      </form>
      <p className="formula-help">Consulta cantidades, motivos, orden, almacén y movimiento asociado. Este historial no presenta costos como resultado contable.</p>
      <ErrorApi error={errorExportacionMermas} />
      <ErrorApi error={errorMermas} onRetry={() => cargarMermas()} />
      {cargandoMermas && mermas.length === 0 ? <p className="formula-loading" role="status" aria-live="polite">Consultando historial de mermas...</p>
        : mermas.length === 0 ? <p className="formula-empty-version">No hay mermas registradas para el período seleccionado.</p>
          : <div className="formula-table-scroll"><table className="formula-table" aria-label="Historial de mermas de producción"><thead><tr><th scope="col">Registrada</th><th scope="col">Orden</th><th scope="col">Material</th><th scope="col">Almacén</th><th scope="col">Cantidad</th><th scope="col">Motivo</th><th scope="col">Usuario</th><th scope="col">Movimiento</th></tr></thead><tbody>
            {mermas.map((merma) => <tr key={merma.id}><td data-label="Registrada">{formatearFechaEnZona(new Date(merma.registrada_at), company?.zona_horaria, { dateStyle: 'short', timeStyle: 'short' })}</td><td data-label="Orden">{merma.orden_codigo}</td><td data-label="Material">{merma.producto_codigo} · {merma.producto_nombre}</td><td data-label="Almacén">{merma.almacen_codigo} · {merma.almacen_nombre}</td><td data-label="Cantidad">{merma.cantidad}</td><td data-label="Motivo">{merma.motivo}</td><td data-label="Usuario">{merma.usuario_nombre}</td><td data-label="Movimiento">#{merma.movimiento_id} · {merma.tipo_movimiento}</td></tr>)}
          </tbody></table></div>}
      {paginacionMermas?.ultima_pagina > 1 && <div className="formula-pagination" role="group" aria-label="Paginación del historial de mermas"><button type="button" className="secondary-button" onClick={() => cargarMermas(Math.max(1, paginaMermas - 1))} disabled={cargandoMermas || paginaMermas <= 1}>Anterior</button><span aria-live="polite">Página {paginaMermas} de {paginacionMermas.ultima_pagina} · {paginacionMermas.total} registros</span><button type="button" className="secondary-button" onClick={() => cargarMermas(Math.min(paginacionMermas.ultima_pagina, paginaMermas + 1))} disabled={cargandoMermas || paginaMermas >= paginacionMermas.ultima_pagina}>Siguiente</button></div>}
    </section>}
    <div className="formula-layout">
      <div className="formula-list-panel">
        <form className="formula-search" role="search" onSubmit={(event) => { event.preventDefault(); setPagina(1); setBuscarAplicado(buscar.trim()); }}>
          <label htmlFor="orden-produccion-search">Buscar orden</label><div><input id="orden-produccion-search" type="search" maxLength={100} value={buscar} onChange={(event) => setBuscar(event.target.value)} placeholder="Código o fórmula" /><button className="secondary-button" type="submit">Buscar</button></div>
        </form>
        {cargando ? <p className="formula-loading" role="status" aria-live="polite">Cargando órdenes…</p>
          : ordenes.length === 0 ? <div className="formula-empty"><strong>No hay órdenes para mostrar</strong><p>Planifica una orden desde una versión publicada de una fórmula.</p></div>
            : <div className="formula-table-scroll"><table className="formula-table" aria-label="Órdenes de producción"><thead><tr><th scope="col">Código</th><th scope="col">Fórmula</th><th scope="col">Cantidad objetivo</th><th scope="col">Fecha programada</th><th scope="col">Estado</th><th scope="col"><span className="sr-only">Acciones</span></th></tr></thead><tbody>
              {ordenes.map((orden) => <tr key={orden.id}><td data-label="Código">{orden.codigo}</td><td data-label="Fórmula"><strong>{orden.formula?.nombre ?? 'Fórmula'}</strong><small>{orden.formula?.codigo ?? ''} · v{orden.version?.numero_version ?? ''}</small></td><td data-label="Cantidad objetivo">{orden.cantidad_objetivo} {orden.version?.unidad_medida?.simbolo ?? ''}</td><td data-label="Fecha programada">{orden.fecha_programada || 'Sin programar'}</td><td data-label="Estado"><span className="formula-status is-active">{orden.estado}</span></td><td data-label="Acciones"><button type="button" className="secondary-button formula-view-button" onClick={() => abrirDetalle(orden.id)}>Ver planificación</button></td></tr>)}
            </tbody></table></div>}
        {paginacion?.last_page > 1 && <div className="formula-pagination" role="group" aria-label="Paginación de órdenes de producción"><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.max(1, actual - 1))} disabled={cargando || pagina <= 1}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page} · {paginacion.total} órdenes</span><button type="button" className="secondary-button" onClick={() => setPagina((actual) => Math.min(paginacion.last_page, actual + 1))} disabled={cargando || pagina >= paginacion.last_page}>Siguiente</button></div>}
      </div>
      {cargandoDetalle && <aside className="formula-detail-panel" role="status" aria-live="polite">Cargando planificación…</aside>}
      {!cargandoDetalle && detalle && <aside className="formula-detail-panel" aria-labelledby="orden-produccion-detail-title"><header><div><span className="eyebrow">PLANIFICACIÓN INMUTABLE</span><h2 id="orden-produccion-detail-title">{detalle.codigo}</h2></div><div className="formula-inline-actions">{puedeCancelar && detalle.estado === 'planificada' && <button type="button" className="secondary-button" onClick={() => { setErrorCancelacion(''); setMotivoCancelacion(''); setOrdenParaCancelar(detalle); }}>Cancelar orden</button>}<button type="button" className="text-button" onClick={() => setDetalle(null)} aria-label="Cerrar detalle">Cerrar</button></div></header><p><strong>{detalle.formula?.nombre}</strong> · versión {detalle.version?.numero_version}</p><p>Cantidad objetivo: <strong>{detalle.cantidad_objetivo} {detalle.version?.unidad_medida?.simbolo ?? ''}</strong></p><p>Estado: {detalle.estado}{detalle.fecha_programada ? ` · Programada para ${detalle.fecha_programada}` : ''}</p>{detalle.cancelacion && <p className="formula-help">Motivo de cancelación: {detalle.cancelacion.motivo} · {detalle.cancelacion.cancelada_at}</p>}<p className="formula-help">El requerimiento es una estimación guardada al planificar. Registra los consumos reales desde las reservas de materiales.</p><h3>Componentes previstos</h3>{componentes.length === 0 ? <p>No se recibieron componentes en el snapshot.</p> : <div className="formula-table-scroll"><table className="formula-table" aria-label="Componentes previstos de la orden"><thead><tr><th scope="col">Componente</th><th scope="col">Base por rendimiento</th><th scope="col">Merma prevista</th><th scope="col">Requerido estimado</th></tr></thead><tbody>{componentes.map((item) => <tr key={item.id ?? `${item.producto_id}-${item.numero_linea}`}><td data-label="Componente">{item.producto?.codigo} · {item.producto?.nombre}</td><td data-label="Base por rendimiento">{item.cantidad_base ?? item.cantidad}</td><td data-label="Merma prevista">{item.merma_porcentaje}%</td><td data-label="Requerido estimado">{item.cantidad_requerida ?? '—'}</td></tr>)}</tbody></table></div>}</aside>}
    {!cargandoDetalle && detalle && <RecepcionesPreliminaresProduccionPanel key={`${company?.id}-${token}-${detalle.id}`} token={token} company={company} orden={detalle} permissions={permissions} readOnly={readOnly} onNotice={onNotice} />}
    </div>
    {!cargandoDetalle && detalle && puedeVerCostos && <section className="formula-detail-panel formula-reservation-panel" aria-labelledby="costos-operativos-title" aria-live="polite">
      <header className="formula-reservation-heading"><div><span className="eyebrow">TRAZABILIDAD DE COSTOS</span><h2 id="costos-operativos-title">Costo operativo de materiales</h2></div><button type="button" className="secondary-button" onClick={() => cargarCostosOperativos(detalle.id)} disabled={cargandoCostos}>{cargandoCostos ? 'Actualizando...' : 'Actualizar'}</button></header>
      {cargandoCostos && !reporteCostos && <p className="formula-loading" role="status">Consultando snapshots de materiales...</p>}
      {errorCostos && <ErrorApi error={errorCostos} onRetry={() => cargarCostosOperativos(detalle.id)} />}
      {reporteCostos && <>
        <dl className="formula-cost-summary">
          <div><dt>Material consumido</dt><dd>{reporteCostos.cantidad_consumida} · {reporteCostos.costo_snapshot_consumido} {reporteCostos.moneda}</dd></div>
          <div><dt>Merma de material</dt><dd>{reporteCostos.cantidad_mermada} · {reporteCostos.costo_snapshot_merma} {reporteCostos.moneda}</dd></div>
        </dl>
        <div className="formula-table-scroll"><table className="formula-table" aria-label={`Costo operativo de materiales de ${reporteCostos.orden.codigo}`}><thead><tr><th scope="col">Material</th><th scope="col">Consumido</th><th scope="col">Snapshot consumido</th><th scope="col">Mermado</th><th scope="col">Snapshot merma</th></tr></thead><tbody>
          {reporteCostos.componentes.map((componente) => <tr key={componente.componente_id}><td data-label="Material">{componente.codigo_producto} · {componente.producto}<small>{componente.unidad}</small></td><td data-label="Consumido">{componente.cantidad_consumida}</td><td data-label="Snapshot consumido">{componente.costo_snapshot_consumido} {reporteCostos.moneda}</td><td data-label="Mermado">{componente.cantidad_mermada}</td><td data-label="Snapshot merma">{componente.costo_snapshot_merma} {reporteCostos.moneda}</td></tr>)}
        </tbody></table></div>
        <p className="formula-help">{reporteCostos.alcance}</p>
      </>}
    </section>}
    {!cargandoDetalle && detalle && <section className="formula-detail-panel formula-reservation-panel" aria-labelledby="reservas-materiales-title">
      <header className="formula-reservation-heading"><div><span className="eyebrow">ORDEN {detalle.codigo}</span><h2 id="reservas-materiales-title">Reservas de materiales</h2></div><div className="formula-inline-actions"><span>{cargandoReservas ? 'Actualizando...' : `${reservas.length} reservas`}</span><button type="button" className="secondary-button" onClick={() => cargarReservas(detalle.id)} disabled={cargandoReservas}>Actualizar</button></div></header>
      <p className="formula-help">La planificacion no reserva automaticamente. Las reservas explicitas reducen la disponibilidad, no el stock fisico ni el kardex; la API valida el saldo del almacen al confirmar.</p>
      {puedePlanificarOrdenes && !puedeConsultarAlmacenes && <p className="formula-permission-note" role="status">Tu rol puede planificar, pero no consultar el catálogo de almacenes. Solicita el permiso de consulta de almacenes para seleccionar el destino de una reserva.</p>}
      {errorReservas && <ErrorApi error={errorReservas} onRetry={() => cargarReservas(detalle.id)} />}
      {componentes.length === 0 ? <p>La orden no contiene componentes reservables.</p> : <div className="formula-reservation-components">
        {componentes.map((componente) => {
          const resumen = resumenComponente(componente);
          const unidad = componente.unidad_medida?.simbolo || componente.unidad_medida?.codigo || '';
          const admiteConsumo = ['planificada', 'en_proceso'].includes(detalle.estado);
          const puedeCrearEnComponente = puedeReservar && puedeConsultarAlmacenes && admiteConsumo && aMicros(resumen.pendiente) > 0n;

          return <article className="formula-reservation-component" key={componente.id}>
            <div><h3>{componente.producto?.codigo} · {componente.producto?.nombre}</h3><p>Requerido: <strong>{componente.cantidad_requerida} {unidad}</strong> · Activo en esta orden: <strong>{resumen.activa} {unidad}</strong> · Pendiente de reservar: <strong>{resumen.pendiente} {unidad}</strong></p></div>
            {puedeCrearEnComponente && <button type="button" className="secondary-button" onClick={() => { setFormularioReserva(componente); setAlmacenReservaId(''); setCantidadReserva(resumen.pendiente); setErrorFormularioReserva(''); }}>Reservar material</button>}
          </article>;
        })}
      </div>}
      <h3>Historial de reservas</h3>
      {cargandoReservas && reservas.length === 0 ? <p className="formula-loading" role="status" aria-live="polite">Consultando reservas...</p>
        : reservas.length === 0 ? <p className="formula-empty-version">Esta orden todavia no tiene reservas de materiales.</p>
          : <div className="formula-table-scroll"><table className="formula-table" aria-label={`Reservas de materiales de ${detalle.codigo}`}><thead><tr><th scope="col">Componente</th><th scope="col">Almacen</th><th scope="col">Reservada</th><th scope="col">Consumida</th><th scope="col">Mermada</th><th scope="col">Activa</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead><tbody>{reservas.map((reserva) => <tr key={reserva.id}>
            <td data-label="Componente">{reserva.producto_codigo} · {reserva.producto_nombre}</td><td data-label="Almacen">{reserva.almacen?.codigo} · {reserva.almacen?.nombre}</td><td data-label="Reservada">{reserva.cantidad_reservada}</td><td data-label="Consumida">{reserva.cantidad_consumida}</td><td data-label="Mermada">{reserva.cantidad_mermada || '0.000000'}</td><td data-label="Activa">{reserva.cantidad_activa}</td><td data-label="Estado"><span className={`formula-status ${reserva.estado === 'activa' || reserva.estado === 'parcial' ? 'is-active' : 'is-inactive'}`}>{reserva.estado}</span></td>
            <td data-label="Acciones"><div className="formula-inline-actions">{puedeConsumirReserva && ['planificada', 'en_proceso'].includes(detalle.estado) && aMicros(reserva.cantidad_activa) > 0n && <button type="button" className="secondary-button" onClick={() => { setFormularioConsumo(reserva); setCantidadConsumo(reserva.cantidad_activa); setErrorFormularioConsumo(''); setSeleccionManualConsumo(false); setLotesConsumo([]); setSeriesSeleccionadasConsumo([]); setMotivoSeleccionConsumo(''); setSeriesPorLoteConsumo({}); claveConsumo.current = null; }}>Consumir</button>}{puedeRegistrarMerma && ['planificada', 'en_proceso'].includes(detalle.estado) && aMicros(reserva.cantidad_activa) > 0n && <button type="button" className="secondary-button" onClick={() => { setFormularioMerma(reserva); setCantidadMerma(reserva.cantidad_activa); setMotivoMerma(''); setErrorFormularioMerma(''); }}>Registrar merma</button>}{puedeLiberarReserva && ['planificada', 'en_proceso'].includes(detalle.estado) && aMicros(reserva.cantidad_activa) > 0n && <button type="button" className="secondary-button" onClick={() => { setFormularioLiberacion(reserva); setCantidadLiberacion(reserva.cantidad_activa); setMotivoLiberacion(''); setErrorFormularioLiberacion(''); }}>Liberar</button>}</div></td>
          </tr>)}</tbody></table></div>}
      {reservas.some((reserva) => Array.isArray(reserva.eventos) && reserva.eventos.length > 0) && <details className="formula-reservation-events"><summary>Ver trazabilidad de eventos</summary><ul>{reservas.flatMap((reserva) => (reserva.eventos ?? []).map((evento, indice) => <li key={`${reserva.id}-${indice}`}><strong>{reserva.producto_codigo}</strong> · {evento.tipo} {evento.cantidad} · {evento.motivo || 'sin motivo'} · {evento.created_at}</li>))}</ul></details>}
    </section>}    {formulario && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardando) setFormulario(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="orden-produccion-form-title"><header><div><span className="eyebrow">FABRICACIÓN</span><h2 id="orden-produccion-form-title">Planificar orden</h2></div><button className="text-button" type="button" onClick={() => setFormulario(null)} disabled={guardando}>Cerrar</button></header>{errorFormulario && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormulario}</p>}<form onSubmit={crear}>
      <label>Código de orden<input required maxLength={50} value={formulario.codigo} onChange={(event) => setFormulario((actual) => ({ ...actual, codigo: event.target.value }))} /></label>
      <label>Fórmula<select required value={formulario.formula_produccion_id} onChange={(event) => seleccionarFormula(event.target.value)} disabled={cargandoFormulas}><option value="">Selecciona una fórmula activa</option>{formulas.map((formula) => <option key={formula.id} value={formula.id}>{formula.codigo} · {formula.nombre}</option>)}</select></label>
      {cargandoFormulas && <p role="status" aria-live="polite">Cargando fórmulas…</p>}
      {formulario.formula_produccion_id && <label>Versión publicada<select required value={formulario.version_id} onChange={(event) => setFormulario((actual) => ({ ...actual, version_id: event.target.value }))} disabled={cargandoVersiones}><option value="">Selecciona una versión publicada</option>{versiones.map((version) => <option key={version.id} value={version.id}>v{version.numero_version} · rendimiento {version.rendimiento} {version.unidad_medida?.simbolo ?? ''}</option>)}</select></label>}
      {cargandoVersiones && <p role="status" aria-live="polite">Cargando versiones publicadas…</p>}
      <label>Cantidad objetivo<input required inputMode="decimal" maxLength={23} value={formulario.cantidad_objetivo} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad_objetivo: event.target.value }))} aria-describedby="orden-cantidad-ayuda" /></label><small id="orden-cantidad-ayuda">Usa hasta seis decimales. La cantidad debe ser mayor que cero.</small>
      <label>Fecha programada<input type="date" value={formulario.fecha_programada} onChange={(event) => setFormulario((actual) => ({ ...actual, fecha_programada: event.target.value }))} /></label>
      <p className="formula-help">Planificar no reserva inventario ni registra consumos o costos. Solo guarda una previsión basada en la versión seleccionada.</p><footer><button type="button" className="secondary-button" onClick={() => setFormulario(null)} disabled={guardando}>Cancelar</button><button type="submit" className="primary-button" disabled={guardando || cargandoFormulas || cargandoVersiones}>{guardando ? 'Planificando…' : 'Guardar planificación'}</button></footer>
    </form></section></div>}
    {formularioReserva && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardandoReserva) setFormularioReserva(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="reserva-material-title"><header><div><span className="eyebrow">ORDEN {detalle?.codigo}</span><h2 id="reserva-material-title">Reservar material</h2></div><button type="button" className="text-button" onClick={() => setFormularioReserva(null)} disabled={guardandoReserva}>Cerrar</button></header>{errorFormularioReserva && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormularioReserva}</p>}<form onSubmit={reservar}>
      <p><strong>{formularioReserva.producto?.codigo} · {formularioReserva.producto?.nombre}</strong></p><p>Requerimiento pendiente: {resumenComponente(formularioReserva).pendiente} {formularioReserva.unidad_medida?.simbolo || formularioReserva.unidad_medida?.codigo || ''}</p>
      <div className="reservation-warehouse-selector"><SelectorRemoto id="reserva-material-almacen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacen activo" value={almacenReservaId} required disabled={guardandoReserva} onChange={setAlmacenReservaId} /></div>
      <label>Cantidad a reservar<input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={cantidadReserva} onChange={(event) => setCantidadReserva(event.target.value)} required disabled={guardandoReserva} /></label>
      <p className="formula-help">La cantidad disponible se vuelve a validar en el servidor. El saldo fisico no se modifica.</p><footer><button type="button" className="secondary-button" onClick={() => setFormularioReserva(null)} disabled={guardandoReserva}>Cancelar</button><button type="submit" className="primary-button" disabled={guardandoReserva || !almacenReservaId || !cantidadPositiva(cantidadReserva)}>{guardandoReserva ? 'Reservando...' : 'Confirmar reserva'}</button></footer>
    </form></section></div>}
    {formularioConsumo && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardandoConsumo) setFormularioConsumo(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="consumo-material-title"><header><div><span className="eyebrow">ORDEN {detalle?.codigo}</span><h2 id="consumo-material-title">Registrar consumo real</h2></div><ModalMaximizeButton /><button type="button" className="text-button" onClick={() => setFormularioConsumo(null)} disabled={guardandoConsumo}>Cerrar</button></header>{errorFormularioConsumo && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormularioConsumo}</p>}<form onSubmit={consumirReserva}>
      <p><strong>{formularioConsumo.producto_codigo} · {formularioConsumo.producto_nombre}</strong></p><p>Almacén: {formularioConsumo.almacen?.codigo} · {formularioConsumo.almacen?.nombre} · Saldo reservado: {formularioConsumo.cantidad_activa}</p>
      <label>Cantidad consumida<input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={cantidadConsumo} onChange={(event) => setCantidadConsumo(event.target.value)} required disabled={guardandoConsumo} /></label>
      {(formularioConsumo.controla_lotes || formularioConsumo.controla_series) && (puedeSeleccionManualConsumo ? <button type="button" className="text-button" onClick={iniciarSeleccionManualConsumo} disabled={guardandoConsumo || cargandoIdentidadesConsumo}>{cargandoIdentidadesConsumo ? 'Consultando identidades…' : seleccionManualConsumo ? 'Volver a selección automática FEFO/FIFO' : 'Elegir lote o series manualmente'}</button> : <p className="permission-footnote">La selección manual requiere inventario.ver e inventario.lotes.seleccion_manual.</p>)}
      {seleccionManualConsumo && formularioConsumo.controla_lotes && <section className="formula-manual-trace" aria-label="Selección manual de lotes para consumo"><p className="formula-help">La selección manual queda registrada con tu usuario y el motivo. El servidor vuelve a validar estado, vencimiento y saldo.</p>{lotesConsumo.map((fila, indice) => <div className="formula-manual-trace-row" key={`lote-consumo-${indice}`}>
        <label>Lote<select value={fila.lote_id} onChange={(event) => cambiarLoteConsumo(indice, event.target.value)} required disabled={guardandoConsumo || cargandoIdentidadesConsumo}><option value="">Selecciona lote disponible</option>{lotesDisponiblesConsumo.filter((opcion) => !lotesConsumo.some((otro, otroIndice) => otroIndice !== indice && String(otro.lote_id) === String(opcion.id))).map((opcion) => <option key={opcion.id} value={opcion.id}>{opcion.codigo_lote} · {opcion.fecha_vencimiento || 'sin vencimiento'} · saldo {opcion.saldos?.find((saldo) => Number(saldo.almacen_id) === Number(formularioConsumo.almacen?.id))?.cantidad ?? '0'}</option>)}</select></label>
        <label>Cantidad del lote<input type="text" inputMode="decimal" value={fila.cantidad} onChange={(event) => { setLotesConsumo((actuales) => actuales.map((actual, i) => i === indice ? { ...actual, cantidad: event.target.value } : actual)); claveConsumo.current = null; }} required disabled={guardandoConsumo} /></label>
        {formularioConsumo.controla_series && fila.lote_id && <label className="formula-manual-trace-wide">Series del lote (opcional; vacío aplica la selección automática dentro del lote)<select multiple size="4" value={(fila.series ?? []).map(String)} onChange={(event) => { const series = Array.from(event.currentTarget.selectedOptions, (opcion) => opcion.value); setLotesConsumo((actuales) => actuales.map((actual, i) => i === indice ? { ...actual, series } : actual)); claveConsumo.current = null; }} disabled={guardandoConsumo || cargandoIdentidadesConsumo}><option value="" disabled>{cargandoIdentidadesConsumo ? 'Consultando series…' : 'Selecciona series disponibles'}</option>{(seriesPorLoteConsumo[fila.lote_id] ?? []).map((serie) => <option key={serie.id} value={serie.id}>{serie.numero_serie}</option>)}</select></label>}
        {lotesConsumo.length > 1 && <button type="button" className="text-button danger-link" onClick={() => { setLotesConsumo((actuales) => actuales.filter((_, i) => i !== indice)); claveConsumo.current = null; }} disabled={guardandoConsumo}>Quitar lote</button>}
      </div>)}<button type="button" className="text-button" onClick={() => { setLotesConsumo((actuales) => [...actuales, { lote_id: '', cantidad: '', series: [] }]); claveConsumo.current = null; }} disabled={guardandoConsumo}>Agregar otro lote</button></section>}
      {seleccionManualConsumo && !formularioConsumo.controla_lotes && formularioConsumo.controla_series && <label>Series a consumir<select multiple size="6" value={seriesSeleccionadasConsumo.map(String)} onChange={(event) => { setSeriesSeleccionadasConsumo(Array.from(event.currentTarget.selectedOptions, (opcion) => opcion.value)); claveConsumo.current = null; }} required disabled={guardandoConsumo || cargandoIdentidadesConsumo}>{seriesDisponiblesConsumo.map((serie) => <option key={serie.id} value={serie.id}>{serie.numero_serie}</option>)}</select><small>Selecciona una serie por cada unidad entera consumida.</small></label>}
      {seleccionManualConsumo && <label>Motivo de selección manual<textarea rows="2" maxLength={500} value={motivoSeleccionConsumo} onChange={(event) => { setMotivoSeleccionConsumo(event.target.value); claveConsumo.current = null; }} required disabled={guardandoConsumo} /></label>}
      <p className="formula-help">Sin selección manual, el servidor aplica FEFO/FIFO. El kardex usa el costo promedio vigente; este consumo no confirma producto terminado ni crea asientos contables.</p><footer className="formula-dialog-actions"><button type="button" className="secondary-button" onClick={() => setFormularioConsumo(null)} disabled={guardandoConsumo}>Cancelar</button><button type="submit" className="primary-button" disabled={guardandoConsumo || cargandoIdentidadesConsumo || !cantidadPositiva(cantidadConsumo)}>{guardandoConsumo ? 'Registrando…' : 'Confirmar consumo'}</button></footer>
    </form></section></div>}
    {formularioMerma && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardandoMerma) setFormularioMerma(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="merma-material-title"><header><div><span className="eyebrow">ORDEN {detalle?.codigo}</span><h2 id="merma-material-title">Registrar merma autorizada</h2></div><button type="button" className="text-button" onClick={() => setFormularioMerma(null)} disabled={guardandoMerma}>Cerrar</button></header>{errorFormularioMerma && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormularioMerma}</p>}<form onSubmit={registrarMerma}>
      <p><strong>{formularioMerma.producto_codigo} · {formularioMerma.producto_nombre}</strong></p><p>Almacen: {formularioMerma.almacen?.codigo} · {formularioMerma.almacen?.nombre} · Saldo reservado: {formularioMerma.cantidad_activa}</p>
      <label>Cantidad mermada<input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={cantidadMerma} onChange={(event) => setCantidadMerma(event.target.value)} required disabled={guardandoMerma} /></label>
      <label>Motivo de la merma<textarea maxLength={500} value={motivoMerma} onChange={(event) => setMotivoMerma(event.target.value)} required disabled={guardandoMerma} /></label>
      <p className="formula-help">La autorización se valida en el servidor. La operación reduce stock, registra el kardex y conserva un costo histórico; no genera asientos ni valoriza producto terminado.</p><footer><button type="button" className="secondary-button" onClick={() => setFormularioMerma(null)} disabled={guardandoMerma}>Cancelar</button><button type="submit" className="primary-button" disabled={guardandoMerma || !cantidadPositiva(cantidadMerma) || !motivoMerma.trim()}>{guardandoMerma ? 'Registrando...' : 'Confirmar merma'}</button></footer>
    </form></section></div>}
    {formularioLiberacion && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !guardandoLiberacion) setFormularioLiberacion(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="liberar-reserva-title"><header><div><span className="eyebrow">ORDEN {detalle?.codigo}</span><h2 id="liberar-reserva-title">Liberar reserva</h2></div><button type="button" className="text-button" onClick={() => setFormularioLiberacion(null)} disabled={guardandoLiberacion}>Cerrar</button></header>{errorFormularioLiberacion && <p className="formula-alert" role="alert" aria-live="assertive">{errorFormularioLiberacion}</p>}<form onSubmit={liberarReserva}>
      <p><strong>{formularioLiberacion.producto_codigo} · {formularioLiberacion.producto_nombre}</strong></p><p>Almacen: {formularioLiberacion.almacen?.codigo} · {formularioLiberacion.almacen?.nombre} · Saldo activo: {formularioLiberacion.cantidad_activa}</p>
      <label>Cantidad a liberar<input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={cantidadLiberacion} onChange={(event) => setCantidadLiberacion(event.target.value)} required disabled={guardandoLiberacion} /></label>
      <label>Motivo<textarea maxLength={500} rows={3} value={motivoLiberacion} onChange={(event) => setMotivoLiberacion(event.target.value)} required disabled={guardandoLiberacion} /></label>
      <footer><button type="button" className="secondary-button" onClick={() => setFormularioLiberacion(null)} disabled={guardandoLiberacion}>Cancelar</button><button type="submit" className="primary-button" disabled={guardandoLiberacion || !cantidadPositiva(cantidadLiberacion) || !motivoLiberacion.trim()}>{guardandoLiberacion ? 'Liberando...' : 'Confirmar liberacion'}</button></footer>
    </form></section></div>}    {ordenParaCancelar && <div className="formula-dialog-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget && !cancelando) setOrdenParaCancelar(null); }}><section className="formula-dialog" role="dialog" aria-modal="true" aria-labelledby="orden-produccion-cancel-title"><header><div><span className="eyebrow">FABRICACIÓN</span><h2 id="orden-produccion-cancel-title">Cancelar {ordenParaCancelar.codigo}</h2></div><button className="text-button" type="button" onClick={() => setOrdenParaCancelar(null)} disabled={cancelando}>Cerrar</button></header>{errorCancelacion && <p className="formula-alert" role="alert" aria-live="assertive">{errorCancelacion}</p>}<form onSubmit={cancelar}><label>Motivo de cancelación<textarea required maxLength={500} rows={4} value={motivoCancelacion} onChange={(event) => setMotivoCancelacion(event.target.value)} /></label><p className="formula-help">Solo se pueden cancelar órdenes planificadas. Esta acción no mueve ni elimina existencias.</p><footer><button type="button" className="secondary-button" onClick={() => setOrdenParaCancelar(null)} disabled={cancelando}>Volver</button><button type="submit" className="primary-button" disabled={cancelando || !motivoCancelacion.trim()}>{cancelando ? 'Cancelando…' : 'Confirmar cancelación'}</button></footer></form></section></div>}
  </section>;
}
