import { useCallback, useEffect, useRef, useState } from 'react';
import { apiBlob, apiRequest } from './api.js';
import ModalMaximizeButton from './ModalMaximizeButton.jsx';
import './activos-fijos.css';

const hoy = () => new Date().toISOString().slice(0, 10);
const ENDPOINT = '/activos-fijos';

function errorLegible(error) {
  const errores = error?.payload?.errors ?? error?.errors;
  const primero = errores && Object.values(errores).flat().find(Boolean);
  return primero || error?.message || 'No se pudo completar la operación.';
}

function tienePermiso(permisos, nombre) {
  return Array.isArray(permisos) && permisos.some((permiso) => (typeof permiso === 'string' ? permiso : permiso?.name) === nombre);
}

function claveIdempotencia() {
  return globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

const formularioInicial = (company) => ({
  codigo: '', nombre: '', descripcion: '', categoria: '', fecha_adquisicion: hoy(),
  moneda: company?.codigo_moneda === 'USD' ? 'USD' : 'PEN', valor_adquisicion: '',
  sucursal_id: '', almacen_id: '', metodo_depreciacion: 'lineal', vida_util_meses: '60',
  tasa_periodica_porcentaje: '', valor_residual: '0.00', inicio_periodo: 'mes_siguiente',
});

export default function ActivosFijosPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const [assets, setAssets] = useState([]);
  const [assetsCompanyId, setAssetsCompanyId] = useState(null);
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1 });
  const [locations, setLocations] = useState({ sucursales: [], almacenes: [] });
  const [locationsCompanyId, setLocationsCompanyId] = useState(null);
  const [filters, setFilters] = useState({ buscar: '', estado: '' });
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [dialog, setDialog] = useState(null);
  const [dialogCompanyId, setDialogCompanyId] = useState(null);
  const [record, setRecord] = useState(null);
  const [form, setForm] = useState(() => formularioInicial(company));
  const [operation, setOperation] = useState({ fecha: hoy(), motivo: '', destino: '', clave: '' });
  const [policy, setPolicy] = useState({ metodo_depreciacion: 'lineal', vida_util_meses: '60', tasa_periodica_porcentaje: '', valor_residual: '0.00', inicio_periodo: 'mes_siguiente', vigente_desde: hoy() });
  const [simulation, setSimulation] = useState(null);
  const [simulationDate, setSimulationDate] = useState(hoy());
  const [simulationPolicy, setSimulationPolicy] = useState('');
  const [portfolioDate, setPortfolioDate] = useState(hoy());
  const [portfolioReport, setPortfolioReport] = useState(null);
  const [portfolioCompanyId, setPortfolioCompanyId] = useState(null);
  const [portfolioPage, setPortfolioPage] = useState(1);
  const [portfolioLoading, setPortfolioLoading] = useState(false);
  const [portfolioExporting, setPortfolioExporting] = useState(false);
  const [portfolioError, setPortfolioError] = useState('');
  const version = useRef(0);
  const canView = tienePermiso(permissions, 'activos_fijos.ver');
  const canCreate = !readOnly && tienePermiso(permissions, 'activos_fijos.crear');
  const canEdit = !readOnly && tienePermiso(permissions, 'activos_fijos.editar');
  const canTransfer = !readOnly && tienePermiso(permissions, 'activos_fijos.transferir');
  const canDispose = !readOnly && tienePermiso(permissions, 'activos_fijos.dar_baja');
  const canManageDepreciation = !readOnly && tienePermiso(permissions, 'activos_fijos.gestionar_depreciacion');
  const canSimulate = tienePermiso(permissions, 'activos_fijos.simular_depreciacion');
  const canExportPortfolio = canSimulate && tienePermiso(permissions, 'reportes.exportar');
  const endpoint = ENDPOINT;
  const currentCompanyId = company?.id ?? null;
  const currentAssets = assetsCompanyId === currentCompanyId ? assets : [];
  const currentPagination = assetsCompanyId === currentCompanyId ? pagination : { current_page: 1, last_page: 1 };
  const currentLocations = locationsCompanyId === currentCompanyId ? locations : { sucursales: [], almacenes: [] };
  const currentLoading = loading || assetsCompanyId !== currentCompanyId;

  const load = useCallback(async (page = 1, search = filters.buscar, state = filters.estado) => {
    const requestVersion = ++version.current;
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({ page: String(page), por_pagina: '25' });
      if (search.trim()) params.set('buscar', search.trim());
      if (state) params.set('estado', state);
      const result = await apiRequest(`${endpoint}?${params}`, { token });
      if (requestVersion !== version.current) return;
      setError('');
      setAssets(result.activos_fijos?.data ?? []);
      setAssetsCompanyId(currentCompanyId);
      setPagination({ current_page: result.activos_fijos?.current_page ?? 1, last_page: result.activos_fijos?.last_page ?? 1 });
    } catch (requestError) {
      if (requestVersion === version.current) setError(errorLegible(requestError));
    } finally {
      if (requestVersion === version.current) setLoading(false);
    }
  }, [currentCompanyId, endpoint, filters.buscar, filters.estado, token]);

  useEffect(() => {
    let activa = true;
    if (canView) {
      const requestVersion = ++version.current;
      const params = new URLSearchParams({ page: '1', por_pagina: '25' });
      apiRequest(`${endpoint}?${params}`, { token })
        .then((result) => {
          if (!activa || requestVersion !== version.current) return;
          setError('');
          setAssets(result.activos_fijos?.data ?? []);
          setAssetsCompanyId(currentCompanyId);
          setPagination({ current_page: result.activos_fijos?.current_page ?? 1, last_page: result.activos_fijos?.last_page ?? 1 });
        })
        .catch((requestError) => { if (activa) setError(errorLegible(requestError)); })
        .finally(() => { if (activa) setLoading(false); });
      apiRequest(`${endpoint}/ubicaciones`, { token })
        .then((result) => {
          if (!activa) return;
          setLocations({ sucursales: result.sucursales ?? [], almacenes: result.almacenes ?? [] });
          setLocationsCompanyId(currentCompanyId);
        })
        .catch(() => { if (activa) setLocations({ sucursales: [], almacenes: [] }); });
    }
    return () => { activa = false; version.current += 1; };
  }, [canView, currentCompanyId, endpoint, token]);

  function abrirNuevo() {
    setForm(formularioInicial(company));
    setError('');
    setDialogCompanyId(currentCompanyId);
    setDialog('crear');
  }

  async function guardarActivo(event) {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      const payload = { ...form, sucursal_id: form.sucursal_id || null, almacen_id: form.almacen_id || null };
      const result = await apiRequest(endpoint, { token, method: 'POST', body: payload });
      setDialog(null);
      await load(1);
      onNotice?.(result.message ?? 'Activo registrado.');
    } catch (requestError) {
      setError(errorLegible(requestError));
    } finally {
      setSaving(false);
    }
  }

  async function abrirDetalle(asset) {
    setDialog('detalle');
    setDialogCompanyId(currentCompanyId);
    setRecord(null);
    setSimulation(null);
    setError('');
    try {
      const result = await apiRequest(`${endpoint}/${asset.id}`, { token });
      setRecord(result.activo_fijo);
      const latestPolicy = result.activo_fijo?.politica_depreciacion;
      setSimulationPolicy(latestPolicy ? String(latestPolicy.id) : '');
    } catch (requestError) {
      setDialog(null);
      setError(errorLegible(requestError));
    }
  }

  async function guardarEdicion(event) {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      const result = await apiRequest(`${endpoint}/${record.id}`, {
        token, method: 'PATCH', body: { nombre: form.nombre, descripcion: form.descripcion || null, categoria: form.categoria },
      });
      setRecord(result.activo_fijo);
      setDialog('detalle');
      await load(pagination.current_page);
      onNotice?.('Datos del activo actualizados.');
    } catch (requestError) {
      setError(errorLegible(requestError));
    } finally {
      setSaving(false);
    }
  }

  function iniciarOperacion(tipo, asset) {
    setRecord(asset);
    setOperation({ fecha: hoy(), motivo: '', destino: '', destino_tipo: 'almacen', clave: claveIdempotencia() });
    setError('');
    setDialogCompanyId(currentCompanyId);
    setDialog(tipo);
  }

  async function guardarOperacion(event) {
    event.preventDefault();
    setSaving(true);
    setError('');
    const transfer = dialog === 'transferir';
    const reverse = dialog === 'revertir';
    const path = transfer ? `${endpoint}/${record.id}/transferencias` : `${endpoint}/${record.id}/bajas${reverse ? '/revertir' : ''}`;
    const body = {
      fecha: operation.fecha,
      motivo: operation.motivo,
      clave_idempotencia: operation.clave,
      ...(transfer ? { [`${operation.destino_tipo}_destino_id`]: operation.destino ? Number(operation.destino) : null } : {}),
    };
    try {
      const result = await apiRequest(path, { token, method: 'POST', body });
      setDialog(null);
      setDialogCompanyId(null);
      await load(pagination.current_page);
      onNotice?.(result.repetido ? 'La operación ya había sido registrada.' : 'Historial del activo actualizado.');
    } catch (requestError) {
      setError(errorLegible(requestError));
    } finally {
      setSaving(false);
    }
  }

  async function guardarPolitica(event) {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      await apiRequest(`${endpoint}/${record.id}/politicas-depreciacion`, { token, method: 'POST', body: policy });
      const refreshed = await apiRequest(`${endpoint}/${record.id}`, { token });
      setRecord(refreshed.activo_fijo);
      setSimulationPolicy(String(refreshed.activo_fijo.politica_depreciacion.id));
      setDialog('detalle');
      onNotice?.('Nueva versión de simulación guardada. No genera asientos.');
    } catch (requestError) {
      setError(errorLegible(requestError));
    } finally {
      setSaving(false);
    }
  }

  async function ejecutarSimulacion(event) {
    event.preventDefault();
    setSaving(true);
    setError('');
    try {
      const result = await apiRequest(`${endpoint}/${record.id}/depreciacion/simulacion?politica_id=${simulationPolicy}&fecha_corte=${simulationDate}`, { token });
      setSimulation(result.simulacion);
    } catch (requestError) {
      setError(errorLegible(requestError));
    } finally {
      setSaving(false);
    }
  }

  async function ejecutarSimulacionPortafolio(event, page = 1) {
    event?.preventDefault();
    setPortfolioLoading(true);
    setPortfolioError('');
    try {
      const params = new URLSearchParams({ fecha_corte: portfolioDate, por_pagina: '25', page: String(page) });
      const result = await apiRequest(`${endpoint}/depreciacion/simulacion?${params}`, { token });
      setPortfolioReport(result.simulaciones ?? null);
      setPortfolioCompanyId(currentCompanyId);
      setPortfolioPage(result.simulaciones?.current_page ?? page);
    } catch (requestError) {
      setPortfolioError(errorLegible(requestError));
      setPortfolioReport(null);
    } finally {
      setPortfolioLoading(false);
    }
  }

  async function exportarSimulacionPortafolio() {
    setPortfolioExporting(true);
    setPortfolioError('');
    try {
      const blob = await apiBlob(`${endpoint}/depreciacion/simulacion/exportar?fecha_corte=${encodeURIComponent(portfolioDate)}`, { token });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `simulacion_depreciacion_activos_${portfolioDate}.csv`;
      document.body.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      onNotice?.('Se descargó la simulación preliminar del portafolio.');
    } catch (requestError) {
      setPortfolioError(errorLegible(requestError));
    } finally {
      setPortfolioExporting(false);
    }
  }

  function editar(asset) {
    setRecord(asset);
    setForm({ nombre: asset.nombre, descripcion: asset.descripcion ?? '', categoria: asset.categoria });
    setError('');
    setDialogCompanyId(currentCompanyId);
    setDialog('editar');
  }

  const close = () => { if (!saving) { setDialog(null); setError(''); } };

  return (
      <main className="fixed-assets-page">
      <header className="fixed-assets-heading">
        <div><span className="eyebrow">ADMINISTRACIÓN · CONTABILIDAD</span><h1>Activos fijos</h1><p>Registro patrimonial, ubicaciones e historial de movimientos. La depreciación disponible es solo una simulación.</p></div>
        {canCreate && <button className="primary-button" type="button" onClick={abrirNuevo}>Registrar activo</button>}
      </header>

      {!canView && <section className="empty-state" role="status"><h2>Acceso de consulta no disponible</h2><p>Tu usuario no cuenta con el permiso para consultar activos fijos.</p></section>}
      {canView && <>
        <section className="fixed-assets-toolbar" aria-label="Filtros de activos fijos">
          <label>Buscar<input value={filters.buscar} onChange={(event) => setFilters((current) => ({ ...current, buscar: event.target.value }))} onKeyDown={(event) => { if (event.key === 'Enter') load(1); }} placeholder="Código, nombre o categoría" /></label>
          <label>Estado<select value={filters.estado} onChange={(event) => { const state = event.target.value; setFilters((current) => ({ ...current, estado: state })); load(1, filters.buscar, state); }}><option value="">Todos</option><option value="activo">Activo</option><option value="dado_baja">Dado de baja</option></select></label>
          <button className="secondary-button" type="button" onClick={() => load(1)} disabled={loading}>Buscar</button>
        </section>

        {canSimulate && <section className="fixed-assets-portfolio" aria-label="Simulación de depreciación por activos">
          <div className="fixed-assets-portfolio-heading"><div><h2>Simulación preliminar del portafolio</h2><p>Proyecta cada activo con la última política vigente a la fecha indicada. Una nueva versión no acumula el cálculo de versiones anteriores. No registra depreciación ni genera asientos.</p></div>
            <form className="fixed-assets-portfolio-controls" onSubmit={ejecutarSimulacionPortafolio}>
              <label>Fecha de corte<input required type="date" value={portfolioDate} onChange={(event) => setPortfolioDate(event.target.value)} /></label>
              <button className="secondary-button" type="submit" disabled={portfolioLoading}>{portfolioLoading ? 'Simulando…' : 'Simular activos'}</button>
              {canExportPortfolio && <button className="secondary-button" type="button" onClick={exportarSimulacionPortafolio} disabled={portfolioExporting || portfolioLoading} aria-busy={portfolioExporting}>{portfolioExporting ? 'Exportando…' : 'Exportar CSV'}</button>}
            </form>
          </div>
          {portfolioError && <p className="form-error" role="alert">{portfolioError}</p>}
          {portfolioCompanyId === currentCompanyId && portfolioReport && <>
            <p className="fixed-assets-note" role="status">{portfolioReport.total ?? portfolioReport.data?.length ?? 0} activos vigentes en el resultado. Los importes permanecen en la moneda de cada activo.</p>
            <div className="table-scroll"><table className="fixed-assets-table"><caption>Simulación de depreciación por activo</caption><thead><tr><th>Código</th><th>Activo</th><th>Moneda</th><th>Política</th><th>Depreciación acumulada preliminar</th><th>Valor en libros preliminar</th></tr></thead><tbody>
              {(portfolioReport.data ?? []).map((item) => <tr key={item.activo.id}><td>{item.activo.codigo}</td><td>{item.activo.nombre}</td><td>{item.activo.moneda}</td><td>{item.simulacion ? `v${item.simulacion.politica.version} · ${item.simulacion.politica.metodo}` : 'Sin política vigente'}</td><td>{item.simulacion ? item.simulacion.depreciacion_acumulada_preliminar : '—'}</td><td>{item.simulacion ? item.simulacion.valor_libros_preliminar : '—'}</td></tr>)}
            </tbody></table></div>
            {portfolioReport.last_page > 1 && <nav className="fixed-assets-pagination" aria-label="Paginación de simulación de depreciación"><button className="secondary-button" type="button" disabled={portfolioLoading || portfolioPage <= 1} onClick={(event) => ejecutarSimulacionPortafolio(event, portfolioPage - 1)}>Anterior</button><span>Página {portfolioPage} de {portfolioReport.last_page}</span><button className="secondary-button" type="button" disabled={portfolioLoading || portfolioPage >= portfolioReport.last_page} onClick={(event) => ejecutarSimulacionPortafolio(event, portfolioPage + 1)}>Siguiente</button></nav>}
          </>}
        </section>}

        {error && !dialog && <div className="fixed-assets-error" role="alert"><span>{error}</span><button className="secondary-button" type="button" onClick={() => load(currentPagination.current_page)}>Reintentar</button></div>}
        <section className="fixed-assets-table-wrap" aria-label="Listado de activos fijos">
          {currentLoading ? <p role="status" className="table-loading">Cargando activos fijos…</p> : currentAssets.length === 0 ? <div className="empty-state"><h2>No hay activos para mostrar</h2><p>Registra el primer activo o cambia los filtros.</p></div> : <div className="table-scroll"><table className="fixed-assets-table"><caption className="sr-only">Activos fijos de la empresa activa</caption><thead><tr><th>Código</th><th>Descripción</th><th>Adquisición</th><th>Valor</th><th>Ubicación</th><th>Estado</th><th><span className="sr-only">Acciones</span></th></tr></thead><tbody>{currentAssets.map((asset) => <tr key={asset.id}>
            <td><strong>{asset.codigo}</strong></td><td>{asset.nombre}<small>{asset.categoria}</small></td><td>{asset.fecha_adquisicion}</td><td>{asset.moneda} {asset.valor_adquisicion}</td><td>{asset.almacen?.nombre ?? asset.sucursal?.nombre ?? 'Sin ubicación'}</td><td><span className={`fixed-assets-status fixed-assets-status--${asset.estado}`}>{asset.estado === 'activo' ? 'Activo' : 'Dado de baja'}</span></td><td className="fixed-assets-actions">
              <button className="table-action" type="button" onClick={() => abrirDetalle(asset)}>Ver detalle</button>
              {canEdit && asset.estado === 'activo' && <button className="table-action" type="button" onClick={() => editar(asset)}>Editar</button>}
              {canTransfer && asset.estado === 'activo' && <button className="table-action" type="button" onClick={() => iniciarOperacion('transferir', asset)}>Transferir</button>}
              {canDispose && asset.estado === 'activo' && <button className="table-action table-action--danger" type="button" onClick={() => iniciarOperacion('baja', asset)}>Dar de baja</button>}
              {canDispose && asset.estado === 'dado_baja' && <button className="table-action" type="button" onClick={() => iniciarOperacion('revertir', asset)}>Revertir baja</button>}
            </td></tr>)}</tbody></table></div>}
          {currentPagination.last_page > 1 && <nav className="fixed-assets-pagination" aria-label="Paginación de activos"><button className="secondary-button" type="button" disabled={currentLoading || currentPagination.current_page <= 1} onClick={() => load(currentPagination.current_page - 1)}>Anterior</button><span>Página {currentPagination.current_page} de {currentPagination.last_page}</span><button className="secondary-button" type="button" disabled={currentLoading || currentPagination.current_page >= currentPagination.last_page} onClick={() => load(currentPagination.current_page + 1)}>Siguiente</button></nav>}
        </section>
      </>}

      {dialog && dialogCompanyId === currentCompanyId && <div className="modal-backdrop fixed-assets-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) close(); }}><section className="modal-card fixed-assets-modal" role="dialog" aria-modal="true" aria-labelledby="fixed-assets-dialog-title" aria-busy={saving}>
        <header className="modal-head"><div><span className="eyebrow">ACTIVOS FIJOS · EMPRESA ACTIVA</span><h2 id="fixed-assets-dialog-title">{dialog === 'crear' ? 'Registrar activo' : dialog === 'editar' ? `Editar ${record?.codigo ?? ''}` : dialog === 'detalle' ? `Activo ${record?.codigo ?? ''}` : dialog === 'transferir' ? `Transferir ${record?.codigo ?? ''}` : dialog === 'baja' ? `Dar de baja ${record?.codigo ?? ''}` : dialog === 'revertir' ? `Revertir baja ${record?.codigo ?? ''}` : `Nueva política · ${record?.codigo ?? ''}`}</h2></div><ModalMaximizeButton /><button className="icon-button" type="button" aria-label="Cerrar diálogo" onClick={close} disabled={saving}>×</button></header>
        {error && <div className="form-error" role="alert">{error}</div>}

        {(dialog === 'crear' || dialog === 'editar') && <form className="modal-form" onSubmit={dialog === 'crear' ? guardarActivo : guardarEdicion}>
          <fieldset className="fixed-assets-fieldset"><legend>Identificación y adquisición</legend><div className="fixed-assets-form-grid">
            {dialog === 'crear' && <label>Código interno<input required maxLength="50" pattern="[A-Za-z0-9._-]+" value={form.codigo} onChange={(event) => setForm({ ...form, codigo: event.target.value })} autoFocus /></label>}
            <label>Nombre<input required maxLength="180" value={form.nombre} onChange={(event) => setForm({ ...form, nombre: event.target.value })} /></label>
            <label>Categoría<input required maxLength="100" value={form.categoria} onChange={(event) => setForm({ ...form, categoria: event.target.value })} /></label>
            {dialog === 'crear' && <><label>Fecha de adquisición<input required type="date" value={form.fecha_adquisicion} onChange={(event) => setForm({ ...form, fecha_adquisicion: event.target.value })} /></label><label>Moneda<select value={form.moneda} onChange={(event) => setForm({ ...form, moneda: event.target.value })}><option value="PEN">PEN</option><option value="USD">USD</option></select></label><label>Valor de adquisición<input required inputMode="decimal" pattern="\d+(\.\d{1,2})?" value={form.valor_adquisicion} onChange={(event) => setForm({ ...form, valor_adquisicion: event.target.value })} /></label>
              <label>Sucursal<select value={form.sucursal_id} onChange={(event) => setForm({ ...form, sucursal_id: event.target.value })}><option value="">Sin sucursal</option>{currentLocations.sucursales.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre}</option>)}</select></label><label>Almacén<select value={form.almacen_id} onChange={(event) => setForm({ ...form, almacen_id: event.target.value })}><option value="">Sin almacén</option>{currentLocations.almacenes.map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre}</option>)}</select></label></>}
          </div><label className="fixed-assets-description">Descripción<textarea rows="2" maxLength="500" value={form.descripcion} onChange={(event) => setForm({ ...form, descripcion: event.target.value })} /></label></fieldset>
          {dialog === 'crear' && <fieldset className="fixed-assets-fieldset"><legend>Parámetros explícitos de simulación</legend><p className="fixed-assets-note">Estos valores solo generan un calendario preliminar. No contabilizan ni representan una política fiscal aprobada.</p><div className="fixed-assets-form-grid"><label>Método<select value={form.metodo_depreciacion} onChange={(event) => { const metodo = event.target.value; setForm({ ...form, metodo_depreciacion: metodo, vida_util_meses: metodo === 'sin_depreciacion' ? '0' : form.vida_util_meses === '0' ? '60' : form.vida_util_meses }); }}><option value="lineal">Lineal · simulación</option><option value="saldo_decreciente">Porcentaje del saldo restante · escenario</option><option value="sin_depreciacion">Sin depreciación</option></select></label><label>Vida útil (meses)<input required type="number" min={form.metodo_depreciacion === 'sin_depreciacion' ? '0' : '1'} max="600" value={form.metodo_depreciacion === 'sin_depreciacion' ? '0' : form.vida_util_meses} disabled={form.metodo_depreciacion === 'sin_depreciacion'} onChange={(event) => setForm({ ...form, vida_util_meses: event.target.value })} /></label>{form.metodo_depreciacion === 'saldo_decreciente' && <label>Tasa por período (%)<input required type="number" min="0.01" max="100" step="0.01" inputMode="decimal" value={form.tasa_periodica_porcentaje} onChange={(event) => setForm({ ...form, tasa_periodica_porcentaje: event.target.value })} /><small>Tasa matemática mensual ingresada por el usuario; no es una regla aprobada.</small></label>}<label>Valor residual<input required inputMode="decimal" pattern="\d+(\.\d{1,2})?" value={form.valor_residual} onChange={(event) => setForm({ ...form, valor_residual: event.target.value })} /></label><label>Inicio<input value={form.inicio_periodo === 'mes_siguiente' ? 'Mes siguiente' : 'Mes de adquisición'} readOnly /></label></div><label>Inicio de periodo<select value={form.inicio_periodo} onChange={(event) => setForm({ ...form, inicio_periodo: event.target.value })}><option value="mes_adquisicion">Mes de adquisición</option><option value="mes_siguiente">Mes siguiente</option></select></label></fieldset>}
          <div className="form-actions"><button className="secondary-button" type="button" onClick={close} disabled={saving}>Cancelar</button><button className="primary-button" type="submit" disabled={saving}>{saving ? 'Guardando…' : dialog === 'crear' ? 'Registrar activo' : 'Guardar cambios'}</button></div>
        </form>}

        {dialog === 'detalle' && record && <div className="fixed-assets-detail"><div className="fixed-assets-detail-grid"><div><span>Nombre</span><strong>{record.nombre}</strong></div><div><span>Categoría</span><strong>{record.categoria}</strong></div><div><span>Fecha de adquisición</span><strong>{record.fecha_adquisicion}</strong></div><div><span>Valor inicial</span><strong>{record.moneda} {record.valor_adquisicion}</strong></div><div><span>Ubicación</span><strong>{record.almacen?.nombre ?? record.sucursal?.nombre ?? 'Sin ubicación'}</strong></div><div><span>Estado</span><strong>{record.estado === 'activo' ? 'Activo' : 'Dado de baja'}</strong></div></div>
          {record.descripcion && <p>{record.descripcion}</p>}
          {canManageDepreciation && record.estado === 'activo' && <button className="secondary-button" type="button" onClick={() => { const latest = record.politica_depreciacion; setPolicy({ metodo_depreciacion: latest?.metodo ?? 'lineal', vida_util_meses: String(latest?.vida_util_meses ?? 60), tasa_periodica_porcentaje: latest?.tasa_periodica_porcentaje ?? '', valor_residual: String(latest?.valor_residual ?? '0.00'), inicio_periodo: latest?.inicio_periodo ?? 'mes_siguiente', vigente_desde: hoy() }); setDialog('politica'); }}>Crear versión de simulación</button>}
          {canSimulate && (record.politicas_depreciacion ?? []).length > 0 && <form className="fixed-assets-simulation" onSubmit={ejecutarSimulacion}><h3>Simulación preliminar</h3><div className="fixed-assets-inline-fields"><label>Versión<select value={simulationPolicy} onChange={(event) => setSimulationPolicy(event.target.value)}>{record.politicas_depreciacion.map((item) => <option key={item.id} value={item.id}>v{item.version} · {item.metodo} · desde {item.vigente_desde}</option>)}</select></label><label>Fecha de corte<input required type="date" value={simulationDate} onChange={(event) => setSimulationDate(event.target.value)} /></label><button className="secondary-button" type="submit" disabled={saving}>Simular</button></div>{simulation && <div className="fixed-assets-simulation-result" aria-live="polite"><strong>{simulation.moneda ?? record.moneda} · valor libro preliminar {simulation.valor_libros_preliminar}</strong><p>Depreciación acumulada preliminar: {simulation.depreciacion_acumulada_preliminar}. {simulation.alcance}</p><div className="table-scroll"><table><caption>Calendario de simulación</caption><thead><tr><th>Periodo</th><th>Cuota preliminar</th><th>Acumulada</th></tr></thead><tbody>{simulation.periodos.map((item) => <tr key={item.periodo}><td>{item.periodo}</td><td>{item.depreciacion_preliminar}</td><td>{item.acumulada_preliminar}</td></tr>)}</tbody></table></div></div>}</form>}
          <section className="fixed-assets-history"><h3>Historial inmutable</h3>{record.movimientos?.length ? <ol>{record.movimientos.map((item) => <li key={item.id}><strong>{item.tipo.replaceAll('_', ' ')}</strong><span>{item.fecha} · {item.motivo ?? 'Sin detalle'}</span></li>)}</ol> : <p>Sin movimientos registrados.</p>}</section>
          <div className="form-actions"><button className="secondary-button" type="button" onClick={close}>Cerrar</button></div>
        </div>}

        {(dialog === 'transferir' || dialog === 'baja' || dialog === 'revertir') && <form className="modal-form" onSubmit={guardarOperacion}><div className="fixed-assets-form-grid">{dialog === 'transferir' && <><label>Tipo de destino<select value={operation.destino_tipo} onChange={(event) => setOperation({ ...operation, destino_tipo: event.target.value, destino: '' })}><option value="almacen">Almacén</option><option value="sucursal">Sucursal</option></select></label><label>{operation.destino_tipo === 'almacen' ? 'Almacén' : 'Sucursal'} de destino<select required value={operation.destino} onChange={(event) => setOperation({ ...operation, destino: event.target.value })}><option value="">Selecciona una ubicación</option>{(operation.destino_tipo === 'almacen' ? currentLocations.almacenes : currentLocations.sucursales).filter((item) => Number(item.id) !== Number(record?.[operation.destino_tipo]?.id)).map((item) => <option key={item.id} value={item.id}>{item.codigo} · {item.nombre}</option>)}</select></label></>}<label>Fecha<input required type="date" value={operation.fecha} onChange={(event) => setOperation({ ...operation, fecha: event.target.value })} /></label><label className="fixed-assets-description">Motivo<textarea required minLength="5" maxLength="500" rows="3" value={operation.motivo} onChange={(event) => setOperation({ ...operation, motivo: event.target.value })} /></label></div><p className="fixed-assets-note">El registro se agrega al historial. La reversión crea un evento compensatorio y no elimina movimientos.</p><div className="form-actions"><button className="secondary-button" type="button" onClick={close} disabled={saving}>Cancelar</button><button className="primary-button" type="submit" disabled={saving}>{saving ? 'Guardando…' : dialog === 'transferir' ? 'Registrar transferencia' : dialog === 'baja' ? 'Registrar baja' : 'Revertir baja'}</button></div></form>}

        {dialog === 'politica' && <form className="modal-form" onSubmit={guardarPolitica}><p className="fixed-assets-note">Nueva versión solo para simulaciones. No realiza asientos ni afecta obligaciones o impuestos.</p><div className="fixed-assets-form-grid"><label>Método<select value={policy.metodo_depreciacion} onChange={(event) => { const metodo = event.target.value; setPolicy({ ...policy, metodo_depreciacion: metodo, vida_util_meses: metodo === 'sin_depreciacion' ? '0' : policy.vida_util_meses === '0' ? '60' : policy.vida_util_meses }); }}><option value="lineal">Lineal</option><option value="saldo_decreciente">Porcentaje del saldo restante · escenario</option><option value="sin_depreciacion">Sin depreciación</option></select></label><label>Vida útil (meses)<input type="number" min={policy.metodo_depreciacion === 'sin_depreciacion' ? '0' : '1'} max="600" required value={policy.vida_util_meses} disabled={policy.metodo_depreciacion === 'sin_depreciacion'} onChange={(event) => setPolicy({ ...policy, vida_util_meses: event.target.value })} /></label>{policy.metodo_depreciacion === 'saldo_decreciente' && <label>Tasa por período (%)<input required type="number" min="0.01" max="100" step="0.01" inputMode="decimal" value={policy.tasa_periodica_porcentaje} onChange={(event) => setPolicy({ ...policy, tasa_periodica_porcentaje: event.target.value })} /><small>Tasa matemática mensual ingresada por el usuario; no es una regla aprobada.</small></label>}<label>Valor residual<input inputMode="decimal" pattern="\d+(\.\d{1,2})?" required value={policy.valor_residual} onChange={(event) => setPolicy({ ...policy, valor_residual: event.target.value })} /></label><label>Inicio de periodo<select value={policy.inicio_periodo} onChange={(event) => setPolicy({ ...policy, inicio_periodo: event.target.value })}><option value="mes_adquisicion">Mes de adquisición</option><option value="mes_siguiente">Mes siguiente</option></select></label><label>Vigente desde<input required type="date" value={policy.vigente_desde} onChange={(event) => setPolicy({ ...policy, vigente_desde: event.target.value })} /></label></div><div className="form-actions"><button className="secondary-button" type="button" onClick={close} disabled={saving}>Cancelar</button><button className="primary-button" type="submit" disabled={saving}>{saving ? 'Guardando…' : 'Guardar versión'}</button></div></form>}
      </section></div>}
    </main>
  );
}
