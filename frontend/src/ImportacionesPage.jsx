import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import GastosImportacionPreliminaresPanel from './GastosImportacionPreliminaresPanel.jsx';
import DocumentosSeguimientoImportacionPanel from './DocumentosSeguimientoImportacionPanel.jsx';
import './importaciones.css';
import './operaciones-compactas.css';

const ESTADOS = ['planificado', 'en_transito', 'arribado', 'finalizado', 'cancelado'];
const NUEVO_EVENTO = { estado: '', nota: '' };

function claveIdempotencia() {
  if (!globalThis.crypto?.randomUUID) throw new Error('El navegador no pudo generar una clave segura para esta operación.');
  return globalThis.crypto.randomUUID();
}

function ApiError({ error, onRetry }) {
  if (!error) return null;
  return <div className="import-alert" role="alert" aria-live="assertive"><span>{error}</span>{onRetry && <button type="button" className="secondary-button" onClick={onRetry}>Reintentar</button>}</div>;
}

function dateText(value) {
  if (!value) return 'Sin fecha estimada';
  return new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString('es-PE');
}

export default function ImportacionesPage({ token, permissions = [], readOnly = false, onNotice }) {
  const [rows, setRows] = useState([]);
  const [pageInfo, setPageInfo] = useState(null);
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [orders, setOrders] = useState([]);
  const [orderSearch, setOrderSearch] = useState('');
  const [orderPage, setOrderPage] = useState(1);
  const [orderPageInfo, setOrderPageInfo] = useState(null);
  const [selectedOrderRecords, setSelectedOrderRecords] = useState({});
  const [ordersLoading, setOrdersLoading] = useState(false);
  const [ordersError, setOrdersError] = useState('');
  const [values, setValues] = useState({ referencia_transporte: '', transportista: '', fecha_estimada_arribo: '', ordenes_compra_ids: [] });
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState('');
  const [detail, setDetail] = useState(null);
  const [detailTarget, setDetailTarget] = useState(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState('');
  const [eventOpen, setEventOpen] = useState(false);
  const [event, setEvent] = useState(NUEVO_EVENTO);
  const [eventSaving, setEventSaving] = useState(false);
  const [eventError, setEventError] = useState('');
  const [receiptOpen, setReceiptOpen] = useState(false);
  const [receiptCandidates, setReceiptCandidates] = useState([]);
  const [receiptIds, setReceiptIds] = useState([]);
  const [receiptLoading, setReceiptLoading] = useState(false);
  const [receiptSaving, setReceiptSaving] = useState(false);
  const [receiptError, setReceiptError] = useState('');
  const listRequest = useRef(0);
  const orderRequest = useRef(0);
  const detailRequest = useRef(0);
  const idempotency = useRef(null);
  const eventIdempotency = useRef(null);
  const receiptIdempotency = useRef(null);
  const puedeVer = permissions.includes('compras.importaciones.ver');
  const puedeGestionar = !readOnly && permissions.includes('compras.importaciones.gestionar');
  const puedeExportar = puedeVer && permissions.includes('reportes.exportar');

  const load = useCallback(async () => {
    const request = ++listRequest.current;
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({ page: String(page), por_pagina: '25' });
      if (query.trim()) params.set('buscar', query.trim());
      if (status) params.set('estado', status);
      const result = await apiRequest(`/compras/embarques?${params}`, { token });
      if (request !== listRequest.current) return;
      setRows(collectionFrom(result, 'seguimientos_importacion'));
      setPageInfo(paginationFrom(result, 'seguimientos_importacion'));
    } catch (requestError) {
      if (request === listRequest.current) {
        setError(requestError.message);
        setRows([]);
        setPageInfo(null);
      }
    } finally {
      if (request === listRequest.current) setLoading(false);
    }
  }, [page, query, status, token]);

  const exportar = async () => {
    const params = new URLSearchParams();
    if (query.trim()) params.set('buscar', query.trim());
    if (status) params.set('estado', status);
    setExporting(true);
    setExportError('');
    try {
      const consulta = params.toString();
      const sufijo = consulta ? `?${consulta}` : '';
      const blob = await apiBlob(`/compras/embarques/exportar${sufijo}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = 'seguimientos_importacion.csv';
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setExportError(requestError.message);
    } finally {
      setExporting(false);
    }
  };

  useEffect(() => {
    // load() starts asynchronous API work; its state updates follow the response.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
  }, [load]);

  const availableOrders = useMemo(() => {
    return orders.filter((order) => ['aprobada', 'recepcion_parcial'].includes(order.estado));
  }, [orders]);

  const loadOrders = useCallback(async (searchTerm = '', pageNumber = orderPage) => {
    const request = ++orderRequest.current;
    setOrdersLoading(true);
    setOrdersError('');
    try {
      const parametros = (estado) => {
        const query = new URLSearchParams({ estado, page: String(pageNumber), por_pagina: '25' });
        if (searchTerm.trim()) query.set('buscar', searchTerm.trim());
        return query.toString();
      };
      const [approved, partial] = await Promise.all([
        apiRequest(`/compras?${parametros('aprobada')}`, { token }),
        apiRequest(`/compras?${parametros('recepcion_parcial')}`, { token }),
      ]);
      if (request !== orderRequest.current) return;
      const ordersApproved = collectionFrom(approved, 'compras');
      const ordersPartial = collectionFrom(partial, 'compras');
      const unique = new Map([...ordersApproved, ...ordersPartial].map((order) => [Number(order.id), order]));
      const approvedPagination = paginationFrom(approved, 'compras');
      const partialPagination = paginationFrom(partial, 'compras');
      setOrders([...unique.values()]);
      setOrderPageInfo({
        current_page: pageNumber,
        last_page: Math.max(1, Number(approvedPagination?.last_page ?? 1), Number(partialPagination?.last_page ?? 1)),
        total: Number(approvedPagination?.total ?? ordersApproved.length) + Number(partialPagination?.total ?? ordersPartial.length),
      });
    } catch (requestError) {
      if (request === orderRequest.current) {
        setOrdersError(requestError.message);
        setOrders([]);
        setOrderPageInfo(null);
      }
    } finally {
      if (request === orderRequest.current) setOrdersLoading(false);
    }
  }, [orderPage, token]);

  useEffect(() => {
    if (!createOpen) return undefined;
    const timer = window.setTimeout(() => {
      // This starts a debounced API request; state changes follow its response.
      loadOrders(orderSearch);
    }, 250);
    return () => window.clearTimeout(timer);
  }, [createOpen, loadOrders, orderSearch]);

  function startCreate() {
    setValues({ referencia_transporte: '', transportista: '', fecha_estimada_arribo: '', ordenes_compra_ids: [] });
    setOrderSearch('');
    setOrderPage(1);
    setOrders([]);
    setOrdersError('');
    setOrderPageInfo(null);
    setSelectedOrderRecords({});
    setSaveError('');
    idempotency.current = null;
    setCreateOpen(true);
  }

  const selectedOrders = useMemo(() => values.ordenes_compra_ids
    .map((id) => selectedOrderRecords[id])
    .filter(Boolean), [selectedOrderRecords, values.ordenes_compra_ids]);
  const selectedSupplier = selectedOrders[0]?.tercero_id ?? selectedOrders[0]?.proveedor?.id;

  function toggleOrder(order) {
    const current = values.ordenes_compra_ids;
    const alreadySelected = current.includes(Number(order.id));
    const supplierId = order.tercero_id ?? order.proveedor?.id;
    if (!alreadySelected && selectedSupplier && Number(selectedSupplier) !== Number(supplierId)) {
      setSaveError('Un embarque solo puede reunir órdenes del mismo proveedor.');
      return;
    }
    setSaveError('');
    setValues((previous) => ({
      ...previous,
      ordenes_compra_ids: alreadySelected ? previous.ordenes_compra_ids.filter((id) => id !== Number(order.id)) : [...previous.ordenes_compra_ids, Number(order.id)],
    }));
    setSelectedOrderRecords((previous) => {
      const records = { ...previous };
      if (alreadySelected) delete records[Number(order.id)];
      else records[Number(order.id)] = order;
      return records;
    });
  }

  async function createShipment(formEvent) {
    formEvent.preventDefault();
    setSaving(true);
    setSaveError('');
    const body = {
      referencia_transporte: values.referencia_transporte.trim(),
      transportista: values.transportista.trim() || null,
      fecha_estimada_arribo: values.fecha_estimada_arribo || null,
      ordenes_compra_ids: values.ordenes_compra_ids,
    };
    try {
      const signature = JSON.stringify(body);
      if (idempotency.current?.signature !== signature) idempotency.current = { signature, key: claveIdempotencia() };
      const result = await apiRequest('/compras/embarques', { token, method: 'POST', body: { ...body, clave_idempotencia: idempotency.current.key } });
      idempotency.current = null;
      setCreateOpen(false);
      setPage(1);
      onNotice?.({ type: 'success', text: 'Seguimiento de importación registrado.' });
      setDetail(result?.seguimiento_importacion ?? null);
      load();
    } catch (requestError) {
      setSaveError(requestError.message);
    } finally {
      setSaving(false);
    }
  }

  async function openDetail(row) {
    const request = ++detailRequest.current;
    setDetailLoading(true);
    setDetailError('');
    setDetail(null);
    setDetailTarget(row);
    try {
      const result = await apiRequest(`/compras/embarques/${row.id}`, { token });
      if (request === detailRequest.current) setDetail(result?.seguimiento_importacion ?? null);
    } catch (requestError) {
      if (request === detailRequest.current) setDetailError(requestError.message);
    } finally {
      if (request === detailRequest.current) setDetailLoading(false);
    }
  }

  async function addEvent(formEvent) {
    formEvent.preventDefault();
    if (!detail) return;
    setEventSaving(true);
    setEventError('');
    try {
      const body = { estado: event.estado || null, nota: event.nota.trim() || null };
      const signature = JSON.stringify([detail.id, body]);
      if (eventIdempotency.current?.signature !== signature) eventIdempotency.current = { signature, key: claveIdempotencia() };
      const result = await apiRequest(`/compras/embarques/${detail.id}/eventos`, {
        token,
        method: 'POST',
        body: { ...body, clave_idempotencia: eventIdempotency.current.key },
      });
      eventIdempotency.current = null;
      setDetail(result?.seguimiento_importacion ?? detail);
      setEventOpen(false);
      setEvent(NUEVO_EVENTO);
      onNotice?.({ type: 'success', text: 'Evento de tránsito agregado al historial.' });
      load();
    } catch (requestError) {
      setEventError(requestError.message);
    } finally {
      setEventSaving(false);
    }
  }

  async function openReceipts() {
    if (!detail) return;
    setReceiptOpen(true);
    setReceiptCandidates([]);
    setReceiptIds([]);
    setReceiptLoading(true);
    setReceiptError('');
    try {
      const details = await Promise.all((detail.ordenes ?? []).map((order) => apiRequest(`/compras/${order.id}`, { token })));
      const currentIds = new Set((detail.recepciones ?? []).map((receipt) => Number(receipt.id)));
      const candidates = details.flatMap((result) => result?.compra?.recepciones ?? [])
        .filter((receipt) => !currentIds.has(Number(receipt.id)));
      setReceiptCandidates(candidates);
    } catch (requestError) {
      setReceiptError(requestError.message);
    } finally {
      setReceiptLoading(false);
    }
  }

  async function linkReceipts(formEvent) {
    formEvent.preventDefault();
    if (!detail || receiptIds.length === 0) return;
    setReceiptSaving(true);
    setReceiptError('');
    try {
      const result = await apiRequest(`/compras/embarques/${detail.id}/recepciones`, {
        token,
        method: 'POST',
        body: (() => {
          const ids = [...receiptIds].sort((a, b) => a - b);
          const signature = JSON.stringify([detail.id, ids]);
          if (receiptIdempotency.current?.signature !== signature) receiptIdempotency.current = { signature, key: claveIdempotencia() };
          return { recepcion_compra_ids: ids, clave_idempotencia: receiptIdempotency.current.key };
        })(),
      });
      receiptIdempotency.current = null;
      setDetail(result?.seguimiento_importacion ?? detail);
      setReceiptOpen(false);
      onNotice?.({ type: 'success', text: 'Recepciones vinculadas al seguimiento.' });
      load();
    } catch (requestError) {
      setReceiptError(requestError.message);
    } finally {
      setReceiptSaving(false);
    }
  }

  const shipmentForm = createOpen && <div className="modal-backdrop"><section className="modal-card import-shipment-modal" role="dialog" aria-modal="true" aria-labelledby="shipment-create-title">
    <header className="modal-head"><div><span className="eyebrow">COMPRAS · TRÁNSITO</span><h2 id="shipment-create-title">Nuevo seguimiento de importación</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setCreateOpen(false)} disabled={saving}>×</button></header>
    <form className="modal-form" onSubmit={createShipment}>
      <div className="form-field"><label htmlFor="shipment-reference">Referencia de transporte *</label><input id="shipment-reference" value={values.referencia_transporte} onChange={(event) => setValues((previous) => ({ ...previous, referencia_transporte: event.target.value }))} maxLength={120} required disabled={saving} /></div>
      <div className="form-field"><label htmlFor="shipment-carrier">Transportista</label><input id="shipment-carrier" value={values.transportista} onChange={(event) => setValues((previous) => ({ ...previous, transportista: event.target.value }))} maxLength={180} disabled={saving} /></div>
      <div className="form-field"><label htmlFor="shipment-eta">Arribo estimado</label><input id="shipment-eta" type="date" value={values.fecha_estimada_arribo} onChange={(event) => setValues((previous) => ({ ...previous, fecha_estimada_arribo: event.target.value }))} disabled={saving} /></div>
      <fieldset className="import-order-picker"><legend>Órdenes aprobadas o con recepción parcial *</legend><label className="search-box"><span className="sr-only">Buscar órdenes y proveedores</span><input value={orderSearch} onChange={(event) => { setOrderSearch(event.target.value); setOrderPage(1); }} placeholder="Buscar orden o proveedor" /></label>
        {selectedOrders.length > 0 && <p className="muted import-selected-summary" role="status">{selectedOrders.length} {selectedOrders.length === 1 ? 'orden seleccionada' : 'órdenes seleccionadas'}: {selectedOrders.slice(0, 3).map((order) => order.numero).join(', ')}{selectedOrders.length > 3 ? ` y ${selectedOrders.length - 3} más` : ''}</p>}
        {ordersLoading ? <div className="table-loading" role="status">Cargando órdenes…</div> : <>
          {ordersError && <ApiError error={ordersError} onRetry={() => loadOrders(orderSearch, orderPage)} />}
          <div className="import-order-options">{availableOrders.map((order) => <label className="import-order-option" key={order.id}><input type="checkbox" checked={values.ordenes_compra_ids.includes(Number(order.id))} onChange={() => toggleOrder(order)} disabled={saving || (!values.ordenes_compra_ids.includes(Number(order.id)) && Boolean(selectedSupplier) && Number(selectedSupplier) !== Number(order.tercero_id ?? order.proveedor?.id))} /><span><strong>{order.numero}</strong><small>{order.proveedor?.razon_social ?? 'Proveedor'} · {order.estado} · {order.fecha}</small></span></label>)}{availableOrders.length === 0 && <p className="muted">No hay órdenes disponibles para el filtro actual.</p>}</div>
          {orderPageInfo && <div className="table-pagination quote-pagination" role="group" aria-label="Paginación de órdenes de compra"><button type="button" className="secondary-button" onClick={() => setOrderPage((current) => Math.max(1, current - 1))} disabled={ordersLoading || orderPageInfo.current_page <= 1}>Anterior</button><span aria-live="polite">Página {orderPageInfo.current_page} de {orderPageInfo.last_page} · {orderPageInfo.total} órdenes</span><button type="button" className="secondary-button" onClick={() => setOrderPage((current) => Math.min(orderPageInfo.last_page, current + 1))} disabled={ordersLoading || orderPageInfo.current_page >= orderPageInfo.last_page}>Siguiente</button></div>}
        </>}
      </fieldset>
      {saveError && <div className="form-error" role="alert">{saveError}</div>}
      <div className="form-actions"><button type="button" className="secondary-button" onClick={() => setCreateOpen(false)} disabled={saving}>Cancelar</button><button type="submit" className="primary-button" disabled={saving || ordersLoading || values.referencia_transporte.trim() === '' || values.ordenes_compra_ids.length === 0}>{saving ? 'Guardando…' : 'Registrar seguimiento'}</button></div>
    </form>
  </section></div>;

  const detailDialog = detail && <div className="modal-backdrop"><section className="modal-card import-shipment-modal" role="dialog" aria-modal="true" aria-labelledby="shipment-detail-title">
    <header className="modal-head"><div><span className="eyebrow">SEGUIMIENTO OPERATIVO</span><h2 id="shipment-detail-title">{detail.referencia_transporte}</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setDetail(null)}>×</button></header>
    <div className="import-shipment-detail">
      <div className="import-shipment-summary detail-grid"><div><small>Proveedor</small><strong>{detail.proveedor?.razon_social ?? '—'}</strong></div><div><small>Transportista</small><strong>{detail.transportista || 'No informado'}</strong></div><div><small>Arribo estimado</small><strong>{dateText(detail.fecha_estimada_arribo)}</strong></div><div><small>Estado</small><strong><span className="badge badge-neutral">{detail.estado_actual}</span></strong></div></div>
      <section className="import-detail-section"><header><div><span className="eyebrow">ÓRDENES</span><h3>Compras vinculadas</h3></div></header><ul className="import-linked-list">{(detail.ordenes ?? []).map((order) => <li key={order.id}><strong>{order.numero}</strong><span>{order.estado} · {order.fecha} · {order.moneda}</span></li>)}</ul></section>
      <section className="import-detail-section"><header><div><span className="eyebrow">RECEPCIONES</span><h3>Recepciones relacionadas</h3></div>{puedeGestionar && <button type="button" className="secondary-button" onClick={openReceipts}>Vincular recepciones</button>}</header>{(detail.recepciones ?? []).length ? <ul className="import-linked-list">{detail.recepciones.map((receipt) => <li key={receipt.id}><strong>{receipt.numero}</strong><span>{receipt.orden_compra_numero} · {receipt.fecha}</span></li>)}</ul> : <p className="muted">Aún no hay recepciones vinculadas. Este seguimiento no altera inventario ni cuentas por pagar.</p>}</section>
      <DocumentosSeguimientoImportacionPanel token={token} embarqueId={detail.id} puedeGestionar={puedeGestionar} onNotice={onNotice} />
      <GastosImportacionPreliminaresPanel token={token} embarqueId={detail.id} puedeGestionar={puedeGestionar} puedeExportar={puedeExportar} onNotice={onNotice} />
      <section className="import-detail-section"><header><div><span className="eyebrow">HISTORIAL INMUTABLE</span><h3>Eventos de tránsito</h3></div>{puedeGestionar && <button type="button" className="primary-button" onClick={() => { setEvent(NUEVO_EVENTO); setEventError(''); setEventOpen(true); }}>Agregar evento</button>}</header>{(detail.eventos ?? []).length ? <ol className="import-event-timeline">{detail.eventos.map((item) => <li key={item.id}><div><strong>{item.estado || 'Nota'}</strong><time>{item.created_at}</time></div>{item.nota && <p>{item.nota}</p>}<small>{item.usuario?.nombre ?? 'Usuario'}</small></li>)}</ol> : <p className="muted">Sin eventos registrados.</p>}</section>
      <p className="import-scope-note">Seguimiento logístico interno. No constituye declaración aduanera ni calcula costos capitalizables, inventario o deuda.</p>
    </div>
  </section></div>;

  const estadoTerminal = detail?.estado_actual === 'finalizado' || detail?.estado_actual === 'cancelado';
  const eventDialog = eventOpen && detail && <div className="modal-backdrop"><section className="modal-card import-event-modal" role="dialog" aria-modal="true" aria-labelledby="shipment-event-title"><header className="modal-head"><div><span className="eyebrow">HISTORIAL APPEND-ONLY</span><h2 id="shipment-event-title">Agregar evento de tránsito</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setEventOpen(false)} disabled={eventSaving}>×</button></header><form className="modal-form" onSubmit={addEvent}>{estadoTerminal && <p className="permission-footnote">El expediente está {detail.estado_actual}; puedes agregar una nota, pero su estado ya no cambia.</p>}<div className="form-field"><label htmlFor="shipment-event-status">Nuevo estado (opcional)</label><select id="shipment-event-status" value={event.estado} onChange={(input) => setEvent((previous) => ({ ...previous, estado: input.target.value }))} disabled={eventSaving || estadoTerminal}><option value="">Sin cambio de estado</option>{ESTADOS.map((value) => <option key={value} value={value}>{value.replace('_', ' ')}</option>)}</select></div><div className="form-field"><label htmlFor="shipment-event-note">Nota operativa (opcional)</label><textarea id="shipment-event-note" rows="4" maxLength={1000} value={event.nota} onChange={(input) => setEvent((previous) => ({ ...previous, nota: input.target.value }))} disabled={eventSaving} /></div>{eventError && <div className="form-error" role="alert">{eventError}</div>}<div className="form-actions"><button type="button" className="secondary-button" onClick={() => setEventOpen(false)} disabled={eventSaving}>Cancelar</button><button type="submit" className="primary-button" disabled={eventSaving || (!event.estado && event.nota.trim() === '')}>{eventSaving ? 'Guardando…' : 'Agregar al historial'}</button></div></form></section></div>;

  const receiptDialog = receiptOpen && detail && <div className="modal-backdrop"><section className="modal-card import-event-modal" role="dialog" aria-modal="true" aria-labelledby="shipment-receipts-title"><header className="modal-head"><div><span className="eyebrow">VÍNCULO DOCUMENTAL</span><h2 id="shipment-receipts-title">Vincular recepciones</h2></div><ModalMaximizeButton /><button type="button" className="icon-button" aria-label="Cerrar" onClick={() => setReceiptOpen(false)} disabled={receiptSaving}>×</button></header><form className="modal-form" onSubmit={linkReceipts}>{receiptLoading ? <div className="table-loading" role="status">Consultando recepciones…</div> : receiptError && receiptCandidates.length === 0 ? <ApiError error={receiptError} onRetry={openReceipts} /> : <fieldset className="import-order-picker"><legend>Recepciones de las órdenes vinculadas</legend><div className="import-order-options">{receiptCandidates.map((receipt) => <label className="import-order-option" key={receipt.id}><input type="checkbox" checked={receiptIds.includes(Number(receipt.id))} onChange={() => setReceiptIds((previous) => previous.includes(Number(receipt.id)) ? previous.filter((id) => id !== Number(receipt.id)) : [...previous, Number(receipt.id)])} disabled={receiptSaving} /><span><strong>{receipt.numero}</strong><small>{receipt.orden_compra?.numero ?? 'Orden'} · {receipt.fecha}</small></span></label>)}{receiptCandidates.length === 0 && <p className="muted">No se encontraron recepciones pendientes para vincular.</p>}</div></fieldset>}{receiptError && <div className="form-error" role="alert">{receiptError}</div>}<div className="form-actions"><button type="button" className="secondary-button" onClick={() => setReceiptOpen(false)} disabled={receiptSaving}>Cancelar</button><button type="submit" className="primary-button" disabled={receiptSaving || receiptLoading || receiptIds.length === 0}>{receiptSaving ? 'Vinculando…' : 'Vincular recepciones'}</button></div></form></section></div>;

  if (!puedeVer) return <section className="import-page"><div className="permission-note" role="status">Tu usuario no tiene permiso para consultar seguimientos de importación.</div></section>;

  return <section className="import-page">
    <header className="page-heading"><div><span className="eyebrow">COMPRAS · LOGÍSTICA</span><h1>Seguimiento de importaciones</h1><p>Control operativo de embarques enlazados a órdenes y recepciones. Sin efectos contables o de inventario.</p></div>{puedeGestionar && <button type="button" className="primary-button" onClick={startCreate}>Nuevo seguimiento</button>}</header>
    <div className="import-toolbar"><label className="search-box"><span className="sr-only">Buscar seguimiento</span><span aria-hidden="true">⌕</span><input value={query} onChange={(input) => { setQuery(input.target.value); setPage(1); }} placeholder="Buscar referencia o proveedor" /></label><label className="quote-filter"><span>Estado</span><select aria-label="Filtrar seguimientos por estado" value={status} onChange={(input) => { setStatus(input.target.value); setPage(1); }}><option value="">Todos</option>{ESTADOS.map((value) => <option key={value} value={value}>{value.replace('_', ' ')}</option>)}</select></label><button type="button" className="secondary-button" onClick={load} disabled={loading}>{loading ? 'Actualizando…' : 'Actualizar'}</button></div>
    {puedeExportar && <div className="import-export-action"><button type="button" className="secondary-button" onClick={exportar} disabled={exporting}>{exporting ? 'Preparando CSV…' : 'Exportar CSV'}</button></div>}
    {exportError && <ApiError error={exportError} />}
    {error && <ApiError error={error} onRetry={load} />}
    {loading && rows.length === 0 ? <div className="table-loading" role="status">Cargando seguimientos…</div> : rows.length === 0 ? <div className="empty-state"><strong>No hay seguimientos para mostrar</strong><p>Registra un embarque desde una orden de compra aprobada o parcialmente recibida.</p></div> : <div className="table-scroll import-table-wrap"><table><caption className="sr-only">Seguimientos de importación de la empresa activa</caption><thead><tr><th>Referencia</th><th>Proveedor</th><th>Órdenes</th><th>Transportista</th><th>Arribo estimado</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>{rows.map((row) => <tr key={row.id}><td><strong>{row.referencia_transporte}</strong></td><td>{row.proveedor?.razon_social ?? '—'}</td><td>{(row.ordenes ?? []).map((order) => order.numero).join(', ') || '—'}</td><td>{row.transportista || '—'}</td><td>{dateText(row.fecha_estimada_arribo)}</td><td><span className="badge badge-neutral">{row.estado_actual}</span></td><td><button type="button" className="action-link" onClick={() => openDetail(row)}>Ver detalle</button></td></tr>)}</tbody></table></div>}
    {pageInfo?.last_page > 1 && <div className="table-pagination quote-pagination" role="group" aria-label="Paginación de seguimientos"><button type="button" className="secondary-button" onClick={() => setPage((current) => Math.max(1, current - 1))} disabled={loading || pageInfo.current_page <= 1}>Anterior</button><span aria-live="polite">Página {pageInfo.current_page} de {pageInfo.last_page} · {pageInfo.total} seguimientos</span><button type="button" className="secondary-button" onClick={() => setPage((current) => Math.min(pageInfo.last_page, current + 1))} disabled={loading || pageInfo.current_page >= pageInfo.last_page}>Siguiente</button></div>}
    {detailLoading && <div className="modal-backdrop"><section className="modal-card import-event-modal" role="dialog" aria-modal="true" aria-label="Cargando seguimiento"><div className="table-loading" role="status">Cargando detalle…</div><button type="button" className="secondary-button" onClick={() => { detailRequest.current += 1; setDetailLoading(false); }}>Cancelar</button></section></div>}
    {detailError && <div className="modal-backdrop"><section className="modal-card import-event-modal" role="dialog" aria-modal="true" aria-labelledby="shipment-detail-error"><header className="modal-head"><h2 id="shipment-detail-error">No se pudo consultar el seguimiento</h2><button type="button" className="icon-button" onClick={() => setDetailError('')} aria-label="Cerrar">×</button></header><ApiError error={detailError} onRetry={() => detailTarget && openDetail(detailTarget)} /></section></div>}
    {shipmentForm}{detailDialog}{eventDialog}{receiptDialog}
  </section>;
}
