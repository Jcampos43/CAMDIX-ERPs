import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import { formatearFechaEnZona } from './fechasEmpresa.js';

const FORMULARIO_VACIO = {
  almacen_origen_id: '',
  almacen_destino_id: '',
  producto_id: '',
  cantidad: '',
  referencia: '',
  observacion: '',
};

function claveSegura() {
  if (!globalThis.crypto?.randomUUID) throw new Error('El navegador no pudo generar una clave segura para esta operación.');
  return globalThis.crypto.randomUUID();
}

function unidadesDe(valor) {
  const [entero, fraccion = ''] = String(valor ?? '0').split('.');
  return (BigInt(entero || '0') * 1_000_000n) + BigInt(fraccion.padEnd(6, '0').slice(0, 6) || '0');
}

function cantidadPendiente(traslado) {
  const pendiente = unidadesDe(traslado.cantidad_enviada) - unidadesDe(traslado.cantidad_recibida);
  const entero = pendiente / 1_000_000n;
  const fraccion = String(pendiente % 1_000_000n).padStart(6, '0');
  return `${entero}.${fraccion}`;
}

function mostrarFecha(valor, zonaHoraria) {
  if (!valor) return '—';
  const fecha = new Date(valor);
  if (Number.isNaN(fecha.getTime())) return '—';
  return formatearFechaEnZona(fecha, zonaHoraria, { dateStyle: 'short', timeStyle: 'short' });
}

function identidadesDe(movimiento) {
  if (!movimiento) return [];
  return [
    ...(movimiento.asignacionesLotes ?? []).map((fila) => `${fila.lote?.codigo_lote ?? 'Lote'} · ${fila.cantidad}`),
    ...(movimiento.asignacionesSeries ?? []).map((fila) => fila.serie?.numero_serie ?? 'Serie'),
  ];
}

export default function InventarioTransferenciasTransitoPanel({ token, company, permissions, readOnly = false, onNotice }) {
  const [datos, setDatos] = useState(null);
  const [pagina, setPagina] = useState(1);
  const [buscar, setBuscar] = useState('');
  const [estado, setEstado] = useState('');
  const [almacenId, setAlmacenId] = useState('');
  const [productoId, setProductoId] = useState('');
  const [cargando, setCargando] = useState(true);
  const [exportando, setExportando] = useState(false);
  const [error, setError] = useState('');
  const [formulario, setFormulario] = useState({ ...FORMULARIO_VACIO });
  const [cantidadesRecepcion, setCantidadesRecepcion] = useState({});
  const [formularioAbierto, setFormularioAbierto] = useState(null);
  const [erroresRecepcion, setErroresRecepcion] = useState({});
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const solicitudActual = useRef(0);
  const clavesEnvio = useRef(new Map());
  const clavesRecepcion = useRef(new Map());
  const filtrosAplicados = useRef({ buscar: '', estado: '', almacen_id: '', producto_id: '' });

  const puedeVer = permissions?.includes('inventario.ver');
  const puedeTrasladar = !readOnly && permissions?.includes('inventario.trasladar');
  const puedeExportar = Boolean(puedeVer && permissions?.includes('reportes.exportar'));
  const filas = collectionFrom(datos, 'traslados');
  const paginacion = paginationFrom(datos, 'traslados');

  const cargar = useCallback(async (paginaSolicitada = 1, filtros = filtrosAplicados.current) => {
    if (!puedeVer) return;
    const solicitud = ++solicitudActual.current;
    const parametros = new URLSearchParams({ page: String(paginaSolicitada), por_pagina: '20' });
    Object.entries(filtros).forEach(([campo, valor]) => {
      if (valor) parametros.set(campo, valor);
    });
    setCargando(true);
    setError('');

    try {
      const respuesta = await apiRequest(`/inventario/transferencias-en-transito?${parametros}`, { token });
      if (solicitud === solicitudActual.current) {
        setDatos(respuesta);
        setPagina(paginaSolicitada);
      }
    } catch (fallo) {
      if (solicitud === solicitudActual.current) setError(fallo.message);
    } finally {
      if (solicitud === solicitudActual.current) setCargando(false);
    }
  }, [puedeVer, token]);

  useEffect(() => {
    setDatos(null);
    const filtrosIniciales = { buscar: '', estado: '', almacen_id: '', producto_id: '' };
    filtrosAplicados.current = filtrosIniciales;
    setBuscar('');
    setEstado('');
    setAlmacenId('');
    setProductoId('');
    cargar(1, filtrosIniciales);
    return () => { solicitudActual.current += 1; };
  }, [cargar, company?.id]);

  async function registrar(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (formulario.almacen_origen_id === formulario.almacen_destino_id) {
      setErrorFormulario('El almacén de origen debe ser distinto al de destino.');
      return;
    }

    setGuardando(true);
    try {
      clavesEnvio.current ??= new Map();
      const key = 'envio';
      const claveIdempotencia = clavesEnvio.current.get(key) ?? claveSegura();
      clavesEnvio.current.set(key, claveIdempotencia);
      const respuesta = await apiRequest('/inventario/transferencias-en-transito', {
        token,
        method: 'POST',
        body: {
          almacen_origen_id: formulario.almacen_origen_id,
          almacen_destino_id: formulario.almacen_destino_id,
          producto_id: formulario.producto_id,
          cantidad: String(formulario.cantidad).trim(),
          referencia: formulario.referencia.trim() || null,
          observacion: formulario.observacion.trim() || null,
          clave_idempotencia: claveIdempotencia,
        },
      });
      clavesEnvio.current.delete(key);
      setFormulario({ ...FORMULARIO_VACIO });
      onNotice?.({ type: 'success', text: respuesta?.message || 'Existencias enviadas a tránsito.' });
      await cargar(1, filtrosAplicados.current);
    } catch (fallo) {
      setErrorFormulario(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  async function registrarRecepcion(traslado) {
    const cantidad = String(cantidadesRecepcion[traslado.id] ?? '').trim();
    const claveIdempotencia = clavesRecepcion.current.get(traslado.id) ?? claveSegura();
    clavesRecepcion.current.set(traslado.id, claveIdempotencia);
    setErroresRecepcion((actual) => ({ ...actual, [traslado.id]: '' }));
    setGuardando(true);

    try {
      const respuesta = await apiRequest(`/inventario/transferencias-en-transito/${traslado.id}/recepciones`, {
        token,
        method: 'POST',
        body: { cantidad, clave_idempotencia: claveIdempotencia },
      });
      clavesRecepcion.current.delete(traslado.id);
      setCantidadesRecepcion((actual) => ({ ...actual, [traslado.id]: '' }));
      setFormularioAbierto(null);
      onNotice?.({ type: 'success', text: respuesta?.message || 'Recepción registrada.' });
      await cargar(pagina);
    } catch (fallo) {
      setErroresRecepcion((actual) => ({ ...actual, [traslado.id]: fallo.message }));
    } finally {
      setGuardando(false);
    }
  }

  function aplicarBusqueda(event) {
    event.preventDefault();
    const filtros = filtrosDelFormulario();
    filtrosAplicados.current = filtros;
    cargar(1, filtros);
  }

  function filtrosDelFormulario() {
    return {
      buscar: buscar.trim(),
      estado,
      almacen_id: almacenId,
      producto_id: productoId,
    };
  }

  async function exportar() {
    if (!puedeExportar || exportando) return;

    const filtros = filtrosDelFormulario();
    filtrosAplicados.current = filtros;
    void cargar(1, filtros);
    const parametros = new URLSearchParams();
    Object.entries(filtros).forEach(([campo, valor]) => {
      if (valor) parametros.set(campo, valor);
    });
    setExportando(true);

    try {
      const sufijo = parametros.toString();
      const archivo = await apiBlob(`/inventario/transferencias-en-transito/exportar${sufijo ? `?${sufijo}` : ''}`, { token });
      const url = URL.createObjectURL(archivo);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `traslados_en_transito_${new Date().toISOString().slice(0, 10)}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      onNotice?.({ type: 'success', text: 'Historial de traslados descargado.' });
    } catch (fallo) {
      onNotice?.({ type: 'error', text: `No se pudo exportar el historial de traslados. ${fallo.message}` });
    } finally {
      setExportando(false);
    }
  }

  return <section className="inventory-transit-panel" aria-labelledby="inventory-transit-title">
    <header className="inventory-transit-heading">
      <div>
        <h2 id="inventory-transit-title">Traslados en tránsito</h2>
        <p>Las existencias salen del origen al despacharse y se incorporan al destino conforme se reciben.</p>
      </div>
    </header>

    {puedeTrasladar && <section className="table-card inventory-transfer-form-card" aria-labelledby="inventory-transit-form-title">
      <header><div><h3 id="inventory-transit-form-title">Enviar existencias a otro almacén</h3><p>La cantidad quedará pendiente de recepción y conservará el lote o las series originales.</p></div></header>
      <form className="inventory-transfer-form" onSubmit={registrar}>
        <label className="form-field"><span>Almacén de origen <b aria-hidden="true">*</b></span><SelectorRemoto id="transito-almacen-origen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacén de origen" value={formulario.almacen_origen_id} required disabled={guardando} onChange={(value) => setFormulario((actual) => ({ ...actual, almacen_origen_id: value }))} /></label>
        <label className="form-field"><span>Almacén de destino <b aria-hidden="true">*</b></span><SelectorRemoto id="transito-almacen-destino" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacén de destino" value={formulario.almacen_destino_id} required disabled={guardando} onChange={(value) => setFormulario((actual) => ({ ...actual, almacen_destino_id: value }))} /></label>
        <label className="form-field"><span>Producto inventariable <b aria-hidden="true">*</b></span><SelectorRemoto id="transito-producto" token={token} endpoint="/productos?tipo=producto&controla_existencias=1&activo=1" collectionKey="productos" optionLabel="nombre" label="Producto inventariable" value={formulario.producto_id} required disabled={guardando} onChange={(value) => setFormulario((actual) => ({ ...actual, producto_id: value }))} /></label>
        <label className="form-field"><span>Cantidad a enviar <b aria-hidden="true">*</b></span><input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={formulario.cantidad} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad: event.target.value }))} required disabled={guardando} /></label>
        <label className="form-field"><span>Referencia</span><input type="text" maxLength={100} value={formulario.referencia} onChange={(event) => setFormulario((actual) => ({ ...actual, referencia: event.target.value }))} disabled={guardando} /></label>
        <label className="form-field inventory-transfer-observation"><span>Observación</span><textarea maxLength={5000} rows={2} value={formulario.observacion} onChange={(event) => setFormulario((actual) => ({ ...actual, observacion: event.target.value }))} disabled={guardando} /></label>
        {errorFormulario && <p className="inventory-transfer-error" role="alert">{errorFormulario}</p>}
        <div className="inventory-transfer-actions"><button type="submit" className="primary-button" disabled={guardando || !formulario.almacen_origen_id || !formulario.almacen_destino_id || !formulario.producto_id || !formulario.cantidad}>{guardando ? 'Enviando…' : 'Enviar a tránsito'}</button></div>
      </form>
    </section>}

    <section className="table-card" aria-label="Historial de traslados en tránsito">
      {puedeVer && <form className="inventory-transit-filters" onSubmit={aplicarBusqueda}>
        <label className="form-field"><span>Buscar referencia, producto o almacén</span><input type="search" maxLength={100} value={buscar} onChange={(event) => setBuscar(event.target.value)} /></label>
        <label className="form-field"><span>Estado del traslado</span><select aria-label="Estado del traslado" value={estado} onChange={(event) => setEstado(event.target.value)}><option value="">Todos</option><option value="en_transito">En tránsito</option><option value="recibido_parcial">Recibido parcial</option><option value="recibido">Recibido</option></select></label>
        <label className="form-field"><span>Almacén</span><SelectorRemoto id="filtro-traslado-almacen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacén" value={almacenId} optional onChange={setAlmacenId} /></label>
        <label className="form-field"><span>Producto inventariable</span><SelectorRemoto id="filtro-traslado-producto" token={token} endpoint="/productos?tipo=producto&controla_existencias=1&activo=1" collectionKey="productos" optionLabel="nombre" label="Producto inventariable" value={productoId} optional onChange={setProductoId} /></label>
        <div className="inventory-transit-filter-actions"><button type="submit" className="secondary-button" disabled={cargando}>Aplicar filtros</button>{puedeExportar && <button type="button" className="secondary-button" onClick={exportar} disabled={exportando}>{exportando ? 'Exportando…' : 'Exportar CSV completo'}</button>}</div>
      </form>}
      <div className="table-toolbar"><div><strong>{paginacion?.total ?? filas.length} traslados</strong><small>{cargando ? 'Actualizando…' : 'Empresa activa'}</small></div><button className="icon-button refresh-button" type="button" aria-label="Actualizar traslados en tránsito" onClick={() => cargar(pagina)} disabled={cargando}>↻</button></div>
      {!puedeVer ? <div className="permission-note" role="status">Tu usuario no tiene permiso para consultar traslados.</div>
        : error ? <div className="empty-state error-state"><span aria-hidden="true">!</span><strong>No se pudo cargar el historial</strong><p>{error}</p><button className="secondary-button" type="button" onClick={() => cargar(pagina)}>Reintentar</button></div>
          : cargando ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando traslados…</div>
            : filas.length === 0 ? <div className="empty-state"><span aria-hidden="true">⇄</span><strong>No hay traslados en tránsito</strong><p>Los envíos y sus recepciones parciales aparecerán aquí.</p></div>
              : <div className="table-scroll"><table><caption className="sr-only">Traslados, cantidades pendientes y recepciones</caption><thead><tr><th>Enviado</th><th>Producto</th><th>Origen</th><th>Destino</th><th>Estado</th><th>Enviado</th><th>Recibido</th><th>Pendiente</th><th>Referencia</th><th>Acciones</th></tr></thead><tbody>{filas.map((traslado) => {
                const pendiente = cantidadPendiente(traslado);
                const identidades = identidadesDe(traslado.movimientoSalida);
                const abierto = formularioAbierto === traslado.id;

                return <tr key={traslado.id}>
                  <td>{mostrarFecha(traslado.created_at, company?.zona_horaria)}</td>
                  <td>{traslado.producto?.codigo} · {traslado.producto?.nombre}</td>
                  <td>{traslado.almacen_origen?.codigo} · {traslado.almacen_origen?.nombre}</td>
                  <td>{traslado.almacen_destino?.codigo} · {traslado.almacen_destino?.nombre}</td>
                  <td><span className={`inventory-transit-status inventory-transit-status-${traslado.estado}`}>{traslado.estado.replaceAll('_', ' ')}</span></td>
                  <td>{traslado.cantidad_enviada}</td><td>{traslado.cantidad_recibida}</td><td>{pendiente}</td>
                  <td>{traslado.referencia || '—'}</td>
                  <td className="inventory-transit-actions">
                    <details>
                      <summary>Ver trazabilidad</summary>
                      <ul>{identidades.length ? identidades.map((identidad, indice) => <li key={`${traslado.id}-salida-${indice}`}>{identidad}</li>) : <li>Producto sin lote o serie controlados</li>}</ul>
                      {(traslado.recepciones ?? []).map((recepcion) => <p key={recepcion.id}>Recepción {recepcion.cantidad} · {mostrarFecha(recepcion.created_at, company?.zona_horaria)}</p>)}
                    </details>
                    {pendiente !== '0.000000' && puedeTrasladar && <div className="inventory-transit-receive">
                      {!abierto ? <button className="secondary-button" type="button" onClick={() => setFormularioAbierto(traslado.id)}>Registrar recepción</button> : <form onSubmit={(event) => { event.preventDefault(); registrarRecepcion(traslado); }}>
                        <label className="form-field"><span>Cantidad recibida</span><input type="text" inputMode="decimal" maxLength={23} value={cantidadesRecepcion[traslado.id] ?? ''} onChange={(event) => setCantidadesRecepcion((actual) => ({ ...actual, [traslado.id]: event.target.value }))} required disabled={guardando} /></label>
                        {erroresRecepcion[traslado.id] && <p role="alert">{erroresRecepcion[traslado.id]}</p>}
                        <button type="submit" className="primary-button" disabled={guardando || !cantidadesRecepcion[traslado.id]}>{guardando ? 'Registrando…' : 'Confirmar recepción'}</button>
                        <button type="button" className="secondary-button" disabled={guardando} onClick={() => setFormularioAbierto(null)}>Cancelar</button>
                      </form>}
                    </div>}
                  </td>
                </tr>;
              })}</tbody></table></div>}
      {paginacion?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de traslados en tránsito"><button className="secondary-button" type="button" disabled={cargando || pagina <= 1} onClick={() => cargar(Math.max(1, pagina - 1))}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page}</span><button className="secondary-button" type="button" disabled={cargando || pagina >= paginacion.last_page} onClick={() => cargar(pagina + 1)}>Siguiente</button></div>}
    </section>
  </section>;
}
