import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import { formatearFechaEnZona } from './fechasEmpresa.js';
import InventarioTransferenciasTransitoPanel from './InventarioTransferenciasTransitoPanel.jsx';
import SelectorRemoto from './SelectorRemoto.jsx';
import './inventario-transferencias.css';
import './operaciones-compactas.css';

const FORMULARIO_VACIO = {
  almacen_origen_id: '',
  almacen_destino_id: '',
  producto_id: '',
  cantidad: '',
  referencia: '',
  observacion: '',
};

function obtenerClaveSegura() {
  if (!globalThis.crypto?.randomUUID) {
    throw new Error('El navegador no pudo generar una clave segura para este traslado.');
  }

  return globalThis.crypto.randomUUID();
}

function movimientoDe(operacion, tipo) {
  return operacion.movimientos?.find((movimiento) => movimiento.tipo === tipo);
}

function identidadesDe(movimiento) {
  if (!movimiento) return [];

  return [
    ...(movimiento.asignacionesLotes ?? []).map((fila) => `${fila.lote?.codigo_lote ?? 'Lote'} · ${fila.cantidad}`),
    ...(movimiento.asignacionesSeries ?? []).map((fila) => fila.serie?.numero_serie ?? 'Serie'),
  ];
}

export default function InventarioTransferenciasPage({ token, company, permissions, readOnly = false, onNotice }) {
  const [operaciones, setOperaciones] = useState(null);
  const [vista, setVista] = useState('inmediatos');
  const [pagina, setPagina] = useState(1);
  const [filtros, setFiltros] = useState({ buscar: '', desde: '', hasta: '' });
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [formulario, setFormulario] = useState({ ...FORMULARIO_VACIO });
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const secuencia = useRef(0);
  const claveIdempotencia = useRef(null);
  const filtrosAplicadosRef = useRef({});

  const puedeVer = permissions?.includes('inventario.ver');
  const puedeTrasladar = !readOnly && permissions?.includes('inventario.trasladar');
  const filas = collectionFrom(operaciones, 'transferencias');
  const paginacion = paginationFrom(operaciones, 'transferencias');

  const cargar = useCallback(async (paginaSolicitada = 1, filtrosConsulta = filtrosAplicadosRef.current) => {
    if (!puedeVer) return;
    const solicitud = ++secuencia.current;
    const parametros = new URLSearchParams({ page: String(paginaSolicitada), por_pagina: '20' });
    Object.entries(filtrosConsulta).forEach(([campo, valor]) => {
      if (valor !== '') parametros.set(campo, String(valor));
    });
    setCargando(true);
    setError('');

    try {
      const respuesta = await apiRequest(`/inventario/transferencias?${parametros}`, { token });
      if (solicitud === secuencia.current) {
        setOperaciones(respuesta);
        setPagina(paginaSolicitada);
      }
    } catch (fallo) {
      if (solicitud === secuencia.current) setError(fallo.message);
    } finally {
      if (solicitud === secuencia.current) setCargando(false);
    }
  }, [puedeVer, token]);

  useEffect(() => {
    // La consulta se acota en servidor al contexto empresarial del token activo.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setOperaciones(null);
    filtrosAplicadosRef.current = {};
    cargar(1, {});
    return () => { secuencia.current += 1; };
  }, [cargar, company.id]);

  function aplicarFiltros(event) {
    event.preventDefault();
    const nuevos = {
      buscar: filtros.buscar.trim(),
      desde: filtros.desde,
      hasta: filtros.hasta,
    };
    filtrosAplicadosRef.current = nuevos;
    cargar(1, nuevos);
  }

  async function registrar(event) {
    event.preventDefault();
    setErrorFormulario('');
    if (formulario.almacen_origen_id === formulario.almacen_destino_id) {
      setErrorFormulario('El almacén de origen debe ser distinto al de destino.');
      return;
    }

    setGuardando(true);
    try {
      claveIdempotencia.current ??= obtenerClaveSegura();
      const respuesta = await apiRequest('/inventario/transferencias', {
        token,
        method: 'POST',
        body: {
          ...formulario,
          cantidad: String(formulario.cantidad).trim(),
          referencia: formulario.referencia.trim() || null,
          observacion: formulario.observacion.trim() || null,
          clave_idempotencia: claveIdempotencia.current,
        },
      });
      claveIdempotencia.current = null;
      setFormulario({ ...FORMULARIO_VACIO });
      onNotice?.({ type: 'success', text: respuesta?.message || 'Traslado registrado.' });
      await cargar(1, filtrosAplicadosRef.current);
    } catch (fallo) {
      // Si se perdió la respuesta HTTP, la clave se conserva para que el reintento sea idempotente.
      setErrorFormulario(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  return <section className="content-page inventory-transfers-page" aria-labelledby="inventory-transfers-title">
    <header className="page-heading">
      <div><span className="eyebrow">ALMACENES</span><h1 id="inventory-transfers-title">Traslados entre almacenes</h1><p>Movimientos inmediatos de {company?.nombre_comercial || company?.razon_social}, con trazabilidad de lotes y series.</p></div>
    </header>

    <nav className="inventory-transfer-tabs" aria-label="Tipo de traslado">
      <button type="button" aria-pressed={vista === 'inmediatos'} onClick={() => setVista('inmediatos')}>Inmediatos</button>
      <button type="button" aria-pressed={vista === 'transito'} onClick={() => setVista('transito')}>En tránsito</button>
    </nav>

    {vista === 'inmediatos' ? <>
    {puedeTrasladar && <section className="table-card inventory-transfer-form-card" aria-labelledby="inventory-transfer-form-title">
      <header><div><h2 id="inventory-transfer-form-title">Registrar traslado</h2><p>La operación se guarda de forma atómica y el servidor asigna la empresa activa.</p></div></header>
      <form className="inventory-transfer-form" onSubmit={registrar}>
        <label className="form-field"><span>Almacén de origen <b aria-hidden="true">*</b></span><SelectorRemoto id="traslado-almacen-origen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacén de origen" value={formulario.almacen_origen_id} required disabled={guardando} onChange={(value) => setFormulario((actual) => ({ ...actual, almacen_origen_id: value }))} /></label>
        <label className="form-field"><span>Almacén de destino <b aria-hidden="true">*</b></span><SelectorRemoto id="traslado-almacen-destino" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre" label="Almacén de destino" value={formulario.almacen_destino_id} required disabled={guardando} onChange={(value) => setFormulario((actual) => ({ ...actual, almacen_destino_id: value }))} /></label>
        <label className="form-field"><span>Producto inventariable <b aria-hidden="true">*</b></span><SelectorRemoto id="traslado-producto" token={token} endpoint="/productos?tipo=producto&controla_existencias=1&activo=1" collectionKey="productos" optionLabel="nombre" label="Producto inventariable" value={formulario.producto_id} required disabled={guardando} onChange={(value) => setFormulario((actual) => ({ ...actual, producto_id: value }))} /></label>
        <label className="form-field"><span>Cantidad <b aria-hidden="true">*</b></span><input type="text" inputMode="decimal" autoComplete="off" maxLength={23} value={formulario.cantidad} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad: event.target.value }))} required disabled={guardando} /></label>
        <label className="form-field"><span>Referencia</span><input type="text" maxLength={100} value={formulario.referencia} onChange={(event) => setFormulario((actual) => ({ ...actual, referencia: event.target.value }))} disabled={guardando} /></label>
        <label className="form-field inventory-transfer-observation"><span>Observación</span><textarea maxLength={5000} rows={2} value={formulario.observacion} onChange={(event) => setFormulario((actual) => ({ ...actual, observacion: event.target.value }))} disabled={guardando} /></label>
        {errorFormulario && <p className="inventory-transfer-error" role="alert">{errorFormulario}</p>}
        <div className="inventory-transfer-actions"><button type="submit" className="primary-button" disabled={guardando || !formulario.almacen_origen_id || !formulario.almacen_destino_id || !formulario.producto_id || !formulario.cantidad}>{guardando ? 'Registrando…' : 'Registrar traslado'}</button></div>
      </form>
    </section>}

    <section className="table-card" aria-label="Historial de traslados">
      <form className="inventory-transfer-filters" onSubmit={aplicarFiltros}>
        <label className="form-field"><span>Buscar referencia o producto</span><input type="search" maxLength={100} value={filtros.buscar} onChange={(event) => setFiltros((actual) => ({ ...actual, buscar: event.target.value }))} /></label>
        <label className="form-field"><span>Desde</span><input type="date" value={filtros.desde} onChange={(event) => setFiltros((actual) => ({ ...actual, desde: event.target.value }))} /></label>
        <label className="form-field"><span>Hasta</span><input type="date" value={filtros.hasta} onChange={(event) => setFiltros((actual) => ({ ...actual, hasta: event.target.value }))} /></label>
        <button type="submit" className="secondary-button" disabled={cargando}>Filtrar</button>
      </form>
      <div className="table-toolbar"><div><strong>{paginacion?.total ?? filas.length} traslados</strong><small>{cargando ? 'Actualizando…' : 'Historial de la empresa activa'}</small></div><button className="icon-button refresh-button" type="button" aria-label="Actualizar traslados" onClick={() => cargar(pagina)} disabled={cargando}>↻</button></div>
      {!puedeVer ? <div className="permission-note" role="status">Tu usuario no tiene permiso para consultar traslados.</div>
        : error ? <div className="empty-state error-state"><span aria-hidden="true">!</span><strong>No se pudo cargar el historial</strong><p>{error}</p><button className="secondary-button" type="button" onClick={() => cargar(pagina)}>Reintentar</button></div>
          : cargando ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando traslados…</div>
            : filas.length === 0 ? <div className="empty-state"><span aria-hidden="true">⇄</span><strong>No hay traslados para mostrar</strong><p>Los traslados completados aparecerán aquí con sus almacenes de origen y destino.</p></div>
              : <div className="table-scroll"><table><caption className="sr-only">Traslados registrados entre almacenes</caption><thead><tr><th>Fecha</th><th>Producto</th><th>Origen</th><th>Destino</th><th>Cantidad</th><th>Referencia</th><th>Registrado por</th><th>Trazabilidad</th></tr></thead><tbody>{filas.map((operacion) => {
                const salida = movimientoDe(operacion, 'transferencia_salida');
                const entrada = movimientoDe(operacion, 'transferencia_entrada');
                const identidades = identidadesDe(salida);

                return <tr key={operacion.id}><td>{operacion.created_at ? formatearFechaEnZona(new Date(operacion.created_at), company?.zona_horaria, { dateStyle: 'short', timeStyle: 'short' }) : '—'}</td><td>{salida?.producto?.codigo} · {salida?.producto?.nombre}</td><td>{salida?.almacen?.codigo} · {salida?.almacen?.nombre}</td><td>{entrada?.almacen?.codigo} · {entrada?.almacen?.nombre}</td><td>{salida?.cantidad}</td><td>{operacion.referencia || '—'}</td><td>{operacion.usuario?.name || '—'}</td><td>{identidades.length ? <details><summary>{identidades.length} identidad(es)</summary><ul>{identidades.map((identidad, indice) => <li key={`${operacion.id}-${indice}`}>{identidad}</li>)}</ul></details> : 'Sin lotes o series'}</td></tr>;
              })}</tbody></table></div>}
      {paginacion?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de traslados"><button className="secondary-button" type="button" disabled={cargando || pagina <= 1} onClick={() => cargar(Math.max(1, pagina - 1))}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page}</span><button className="secondary-button" type="button" disabled={cargando || pagina >= paginacion.last_page} onClick={() => cargar(pagina + 1)}>Siguiente</button></div>}
    </section>
    </> : <InventarioTransferenciasTransitoPanel token={token} company={company} permissions={permissions} readOnly={readOnly} onNotice={onNotice} />}
  </section>;
}
