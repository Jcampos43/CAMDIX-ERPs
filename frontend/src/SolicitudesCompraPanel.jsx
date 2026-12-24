import { useCallback, useEffect, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import './solicitudes-compra.css';

const NUEVA_LINEA = { producto_id: '', unidad_medida_id: '', cantidad_requerida: '1', observacion: '' };

function estadoNombre(estado) {
  return ({ borrador: 'Borrador', pendiente: 'Pendiente', aprobada: 'Aprobada', rechazada: 'Rechazada', convertida: 'Convertida' })[estado] ?? estado;
}

export default function SolicitudesCompraPanel({ token, permissions = [], readOnly = false, onNotice }) {
  const [rows, setRows] = useState([]);
  const [pageInfo, setPageInfo] = useState(null);
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [catalogs, setCatalogs] = useState({ productos: [], proveedores: [] });
  const [catalogError, setCatalogError] = useState('');
  const [form, setForm] = useState(null);
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');
  const [detail, setDetail] = useState(null);
  const [rejecting, setRejecting] = useState(null);
  const [rejectReason, setRejectReason] = useState('');
  const [rejectError, setRejectError] = useState('');
  const [conversion, setConversion] = useState(null);

  const puedeVer = permissions.includes('compras.ver');
  const puedeCrear = !readOnly && permissions.includes('compras.crear');
  const puedeEditar = !readOnly && permissions.includes('compras.editar');
  const puedeAprobar = !readOnly && permissions.includes('compras.aprobar');

  const cargar = useCallback(async () => {
    if (!puedeVer) {
      setRows([]);
      setLoading(false);
      return;
    }
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({ page: String(page), por_pagina: '20' });
      if (status) params.set('estado', status);
      if (query.trim()) params.set('buscar', query.trim());
      const respuesta = await apiRequest(`/solicitudes-compra?${params}`, { token });
      setRows(collectionFrom(respuesta, 'solicitudes'));
      setPageInfo(paginationFrom(respuesta, 'solicitudes'));
    } catch (requestError) {
      setRows([]);
      setPageInfo(null);
      setError(requestError.message);
    } finally {
      setLoading(false);
    }
  }, [page, puedeVer, query, status, token]);

  useEffect(() => {
    // La consulta se inicia al cambiar filtros, página o empresa/token.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    cargar();
  }, [cargar]);

  async function cargarCatalogos() {
    if (catalogs.productos.length && catalogs.proveedores.length) return true;
    setCatalogError('');
    try {
      const [productosRespuesta, proveedoresRespuesta] = await Promise.all([
        apiRequest('/productos?tipo=producto&activo=1&controla_existencias=1&por_pagina=100', { token }),
        apiRequest('/terceros?tipo=proveedor&activo=1&por_pagina=100', { token }),
      ]);
      const productos = collectionFrom(productosRespuesta, 'productos');
      const proveedores = collectionFrom(proveedoresRespuesta, 'terceros');
      setCatalogs({ productos, proveedores });
      if (productos.length === 0) setCatalogError('No hay productos activos con control de existencias disponibles.');
      return productos.length > 0;
    } catch (requestError) {
      setCatalogError(requestError.message);
      return false;
    }
  }

  async function nuevaSolicitud() {
    const disponible = await cargarCatalogos();
    if (!disponible) return;
    setForm({ id: null, motivo: '', detalles: [{ ...NUEVA_LINEA }] });
    setFormError('');
  }

  async function editarSolicitud(solicitud) {
    const disponible = await cargarCatalogos();
    if (!disponible) return;
    setForm({
      id: solicitud.id,
      motivo: solicitud.motivo,
      detalles: solicitud.detalles.map((linea) => ({
        producto_id: String(linea.producto_id),
        unidad_medida_id: String(linea.unidad_medida_id),
        cantidad_requerida: linea.cantidad_requerida,
        observacion: linea.observacion ?? '',
      })),
    });
    setFormError('');
  }

  function seleccionarProducto(index, productoId) {
    const producto = catalogs.productos.find((item) => String(item.id) === productoId);
    setForm((current) => ({
      ...current,
      detalles: current.detalles.map((linea, position) => position === index
        ? { ...linea, producto_id: productoId, unidad_medida_id: producto ? String(producto.unidad_medida_id) : '' }
        : linea),
    }));
  }

  async function guardar(event) {
    event.preventDefault();
    setSaving(true);
    setFormError('');
    try {
      const body = {
        motivo: form.motivo,
        detalles: form.detalles.map((linea) => ({ ...linea, producto_id: Number(linea.producto_id), unidad_medida_id: Number(linea.unidad_medida_id) })),
      };
      await apiRequest(form.id ? `/solicitudes-compra/${form.id}` : '/solicitudes-compra', {
        token, method: form.id ? 'PUT' : 'POST', body,
      });
      setForm(null);
      onNotice?.(form.id ? 'Solicitud actualizada.' : 'Solicitud creada en borrador.');
      await cargar();
    } catch (requestError) {
      setFormError(requestError.message);
    } finally {
      setSaving(false);
    }
  }

  async function ejecutar(solicitud, accion, body = {}) {
    setError('');
    try {
      await apiRequest(`/solicitudes-compra/${solicitud.id}/${accion}`, { token, method: 'POST', body });
      onNotice?.({ enviar: 'Solicitud enviada para aprobación.', aprobar: 'Solicitud aprobada.', convertir: 'Orden de compra borrador generada.' }[accion] ?? 'Operación completada.');
      setRejecting(null);
      setConversion(null);
      await cargar();
    } catch (requestError) {
      if (accion === 'rechazar') setRejectError(requestError.message);
      else if (accion === 'convertir') setFormError(requestError.message);
      else setError(requestError.message);
    }
  }

  async function retirar(solicitud) {
    if (!window.confirm('¿Retirar esta solicitud en borrador?')) return;
    try {
      await apiRequest(`/solicitudes-compra/${solicitud.id}`, { token, method: 'DELETE' });
      onNotice?.('Borrador retirado.');
      await cargar();
    } catch (requestError) {
      setError(requestError.message);
    }
  }

  async function abrirConversion(solicitud) {
    const disponible = await cargarCatalogos();
    if (!disponible) return;
    setConversion({
      solicitud,
      tercero_id: '',
      numero: `OC-SOL-${solicitud.id}`,
      fecha: new Date().toISOString().slice(0, 10),
      precios: Object.fromEntries(solicitud.detalles.map((linea) => [linea.id, '0.00'])),
    });
    setFormError('');
  }

  async function convertir(event) {
    event.preventDefault();
    setSaving(true);
    const payload = {
      tercero_id: Number(conversion.tercero_id),
      numero: conversion.numero,
      fecha: conversion.fecha,
      detalles: conversion.solicitud.detalles.map((linea) => ({
        solicitud_detalle_id: linea.id,
        precio_unitario: conversion.precios[linea.id],
      })),
    };
    try {
      await ejecutar(conversion.solicitud, 'convertir', payload);
    } finally {
      setSaving(false);
    }
  }

  if (!puedeVer) return <section className="solicitud-compra-panel"><p className="notice">No tienes permiso para consultar solicitudes de compra.</p></section>;

  return <section className="solicitud-compra-panel" aria-labelledby="solicitudes-compra-title">
    <header className="solicitud-compra-heading"><div><span className="eyebrow">ABASTECIMIENTO INTERNO</span><h1 id="solicitudes-compra-title">Solicitudes de compra</h1><p>Planifica necesidades y conviértelas en órdenes aprobadas. Las solicitudes no reservan stock ni generan obligaciones.</p></div>{puedeCrear && <button type="button" className="primary-button" onClick={nuevaSolicitud}>Nueva solicitud</button>}</header>
    {catalogError && <p className="form-error" role="alert">{catalogError}</p>}
    <div className="solicitud-compra-toolbar"><label>Buscar<input value={query} onChange={(event) => { setPage(1); setQuery(event.target.value); }} placeholder="Motivo o producto" /></label><label>Estado<select value={status} onChange={(event) => { setPage(1); setStatus(event.target.value); }}><option value="">Todos</option>{['borrador', 'pendiente', 'aprobada', 'rechazada', 'convertida'].map((value) => <option key={value} value={value}>{estadoNombre(value)}</option>)}</select></label></div>
    {error && <div className="form-error" role="alert">{error} <button type="button" className="secondary-button" onClick={cargar}>Reintentar</button></div>}
    {loading ? <p className="solicitud-compra-status" role="status">Consultando solicitudes…</p> : <div className="solicitud-compra-table-wrap"><table className="solicitud-compra-table"><caption className="sr-only">Solicitudes de compra de la empresa activa</caption><thead><tr><th>Solicitud</th><th>Motivo</th><th>Productos</th><th>Estado</th><th>Solicitante</th><th>Fecha</th><th>Acciones</th></tr></thead><tbody>{rows.map((row) => <tr key={row.id}><td>SC-{String(row.id).padStart(5, '0')}</td><td>{row.motivo}</td><td>{row.detalles?.length ?? 0}</td><td><span className={`solicitud-compra-state solicitud-compra-state--${row.estado}`}>{estadoNombre(row.estado)}</span></td><td>{row.solicitante?.name ?? '—'}</td><td>{row.created_at?.slice(0, 10) ?? '—'}</td><td><div className="solicitud-compra-actions"><button type="button" className="text-button" onClick={() => setDetail(row)}>Detalle</button>{puedeEditar && row.estado === 'borrador' && <><button type="button" className="text-button" onClick={() => editarSolicitud(row)}>Editar</button><button type="button" className="text-button" onClick={() => ejecutar(row, 'enviar')}>Enviar</button><button type="button" className="text-button danger" onClick={() => retirar(row)}>Retirar</button></>}{puedeAprobar && row.estado === 'pendiente' && <><button type="button" className="text-button" onClick={() => ejecutar(row, 'aprobar')}>Aprobar</button><button type="button" className="text-button danger" onClick={() => { setRejecting(row); setRejectReason(''); setRejectError(''); }}>Rechazar</button></>}{puedeCrear && row.estado === 'aprobada' && <button type="button" className="text-button" onClick={() => abrirConversion(row)}>Crear orden</button>}{row.estado === 'convertida' && row.orden_compra && <span>OC #{row.orden_compra.id}</span>}</div></td></tr>)}{rows.length === 0 && <tr><td colSpan="7">No hay solicitudes para estos filtros.</td></tr>}</tbody></table></div>}
    <footer className="solicitud-compra-pagination"><span>{pageInfo?.total ?? rows.length} solicitudes</span><div><button type="button" className="secondary-button" disabled={loading || page <= 1} onClick={() => setPage((current) => current - 1)}>Anterior</button><span>Página {pageInfo?.current_page ?? page} de {pageInfo?.last_page ?? 1}</span><button type="button" className="secondary-button" disabled={loading || page >= (pageInfo?.last_page ?? 1)} onClick={() => setPage((current) => current + 1)}>Siguiente</button></div></footer>

    {form && <div className="modal-backdrop"><section className="modal-card solicitud-compra-modal" role="dialog" aria-modal="true" aria-labelledby="solicitud-form-title"><header className="modal-head"><div><span className="eyebrow">COMPRAS · REQUERIMIENTO</span><h2 id="solicitud-form-title">{form.id ? 'Editar solicitud' : 'Nueva solicitud de compra'}</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setForm(null)} disabled={saving}>×</button></header><form className="modal-form solicitud-compra-form" onSubmit={guardar}><label className="solicitud-compra-wide">Motivo<textarea required minLength="3" maxLength="2000" value={form.motivo} onChange={(event) => setForm((current) => ({ ...current, motivo: event.target.value }))} /></label><fieldset className="solicitud-compra-lines"><legend>Productos solicitados</legend><div className="solicitud-compra-line-head"><span>Producto</span><span>Unidad</span><span>Cantidad</span><span>Observación</span><span></span></div>{form.detalles.map((linea, index) => { const producto = catalogs.productos.find((item) => String(item.id) === String(linea.producto_id)); return <div className="solicitud-compra-line" key={`${index}-${linea.producto_id}`}><select aria-label={`Producto línea ${index + 1}`} required value={linea.producto_id} onChange={(event) => seleccionarProducto(index, event.target.value)}><option value="">Seleccionar producto</option>{catalogs.productos.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre}</option>)}</select><span>{producto?.unidad_medida?.simbolo ?? '—'}</span><input aria-label={`Cantidad línea ${index + 1}`} required type="number" min="0.000001" step="0.000001" value={linea.cantidad_requerida} onChange={(event) => setForm((current) => ({ ...current, detalles: current.detalles.map((item, position) => position === index ? { ...item, cantidad_requerida: event.target.value } : item) }))} /><input aria-label={`Observación línea ${index + 1}`} value={linea.observacion} maxLength="1000" onChange={(event) => setForm((current) => ({ ...current, detalles: current.detalles.map((item, position) => position === index ? { ...item, observacion: event.target.value } : item) }))} /><button type="button" className="text-button danger" aria-label={`Quitar línea ${index + 1}`} disabled={form.detalles.length === 1} onClick={() => setForm((current) => ({ ...current, detalles: current.detalles.filter((_, position) => position !== index) }))}>Quitar</button></div>; })}<button type="button" className="secondary-button" onClick={() => setForm((current) => ({ ...current, detalles: [...current.detalles, { ...NUEVA_LINEA }] }))}>Agregar producto</button></fieldset>{formError && <div className="form-error solicitud-compra-wide" role="alert">{formError}</div>}<div className="form-actions"><button type="button" className="secondary-button" onClick={() => setForm(null)} disabled={saving}>Cancelar</button><button type="submit" className="primary-button" disabled={saving}>{saving ? 'Guardando…' : 'Guardar borrador'}</button></div></form></section></div>}

    {detail && <div className="modal-backdrop"><section className="modal-card solicitud-compra-modal" role="dialog" aria-modal="true" aria-labelledby="solicitud-detail-title"><header className="modal-head"><div><span className="eyebrow">SOLICITUD SC-{String(detail.id).padStart(5, '0')}</span><h2 id="solicitud-detail-title">{estadoNombre(detail.estado)}</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setDetail(null)}>×</button></header><p><strong>Motivo:</strong> {detail.motivo}</p><p><strong>Solicitante:</strong> {detail.solicitante?.name ?? '—'} · <strong>Enviada:</strong> {detail.enviado_at ?? '—'} · <strong>Aprobada por:</strong> {detail.aprobador?.name ?? '—'}</p>{detail.motivo_rechazo && <p><strong>Motivo de rechazo:</strong> {detail.motivo_rechazo}</p>}<div className="solicitud-compra-table-wrap"><table className="solicitud-compra-table"><caption className="sr-only">Detalle de productos de la solicitud</caption><thead><tr><th>Código</th><th>Producto</th><th>Unidad</th><th>Cantidad requerida</th><th>Observación</th></tr></thead><tbody>{detail.detalles.map((linea) => <tr key={linea.id}><td>{linea.producto?.codigo}</td><td>{linea.producto?.nombre}</td><td>{linea.unidad_medida?.simbolo}</td><td>{linea.cantidad_requerida}</td><td>{linea.observacion || '—'}</td></tr>)}</tbody></table></div></section></div>}

    {rejecting && <div className="modal-backdrop"><section className="modal-card solicitud-compra-modal" role="dialog" aria-modal="true" aria-labelledby="solicitud-reject-title"><header className="modal-head"><h2 id="solicitud-reject-title">Rechazar solicitud</h2><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setRejecting(null)}>×</button></header><form className="modal-form" onSubmit={(event) => { event.preventDefault(); ejecutar(rejecting, 'rechazar', { motivo_rechazo: rejectReason }); }}><label className="solicitud-compra-wide">Motivo de rechazo<textarea required minLength="3" maxLength="2000" value={rejectReason} onChange={(event) => setRejectReason(event.target.value)} /></label>{rejectError && <p role="alert" className="form-error solicitud-compra-wide">{rejectError}</p>}<div className="form-actions"><button type="button" className="secondary-button" onClick={() => setRejecting(null)}>Cancelar</button><button type="submit" className="primary-button">Confirmar rechazo</button></div></form></section></div>}

    {conversion && <div className="modal-backdrop"><section className="modal-card solicitud-compra-modal" role="dialog" aria-modal="true" aria-labelledby="solicitud-convert-title"><header className="modal-head"><div><span className="eyebrow">CONVERSIÓN SEGURA</span><h2 id="solicitud-convert-title">Crear orden de compra borrador</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setConversion(null)} disabled={saving}>×</button></header><form className="modal-form" onSubmit={convertir}><label>Proveedor<select required value={conversion.tercero_id} onChange={(event) => setConversion((current) => ({ ...current, tercero_id: event.target.value }))}><option value="">Seleccionar proveedor</option>{catalogs.proveedores.map((item) => <option key={item.id} value={item.id}>{item.razon_social}</option>)}</select></label><label>Número de orden<input required maxLength="40" value={conversion.numero} onChange={(event) => setConversion((current) => ({ ...current, numero: event.target.value }))} /></label><label>Fecha<input required type="date" value={conversion.fecha} onChange={(event) => setConversion((current) => ({ ...current, fecha: event.target.value }))} /></label><fieldset className="solicitud-compra-lines"><legend>Precios de la orden</legend>{conversion.solicitud.detalles.map((linea) => <label className="solicitud-compra-price" key={linea.id}><span>{linea.producto?.codigo} · {linea.producto?.nombre} · {linea.cantidad_requerida} {linea.unidad_medida?.simbolo}</span><input required type="number" min="0" step="0.0000000001" value={conversion.precios[linea.id]} onChange={(event) => setConversion((current) => ({ ...current, precios: { ...current.precios, [linea.id]: event.target.value } }))} aria-label={`Precio unitario de ${linea.producto?.nombre}`} /></label>)}</fieldset>{formError && <p className="form-error solicitud-compra-wide" role="alert">{formError}</p>}<p className="solicitud-compra-wide muted">La conversión crea una orden borrador. No registra recepción, inventario ni cuenta por pagar.</p><div className="form-actions"><button type="button" className="secondary-button" onClick={() => setConversion(null)} disabled={saving}>Cancelar</button><button type="submit" className="primary-button" disabled={saving}>{saving ? 'Creando…' : 'Crear orden borrador'}</button></div></form></section></div>}
  </section>;
}
