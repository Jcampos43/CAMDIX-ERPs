import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';

const LINEA_VACIA = { cuenta_contable_id: '', glosa: '', lado: 'debe', importe: '' };

function idempotencyKey() {
  if (!globalThis.crypto?.randomUUID) throw new Error('No se pudo generar una clave segura para guardar el borrador.');
  return globalThis.crypto.randomUUID();
}

function ApiError({ error, retry }) {
  if (!error) return null;
  return <div className="inline-error" role="alert"><span>{error}</span>{retry && <button type="button" className="secondary-button" onClick={retry}>Reintentar</button>}</div>;
}

export default function ContabilidadPreliminarPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const [pagina, setPagina] = useState(1);
  const [cuentasResult, setCuentasResult] = useState(null);
  const [periodosResult, setPeriodosResult] = useState(null);
  const [borradoresResult, setBorradoresResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [cuentaForm, setCuentaForm] = useState({ codigo: '', nombre: '', descripcion: '' });
  const [periodForm, setPeriodForm] = useState({ anio: String(new Date().getFullYear()), mes: String(new Date().getMonth() + 1) });
  const [borradorForm, setBorradorForm] = useState({ periodo_contable_id: '', fecha: new Date().toISOString().slice(0, 10), codigo_moneda: 'PEN', glosa: '', lineas: [{ ...LINEA_VACIA }, { ...LINEA_VACIA, lado: 'haber' }] });
  const [saving, setSaving] = useState('');
  const [formError, setFormError] = useState('');
  const [periodoBalanzaId, setPeriodoBalanzaId] = useState('');
  const [balanza, setBalanza] = useState(null);
  const [balanzaLoading, setBalanzaLoading] = useState(false);
  const [balanzaExportando, setBalanzaExportando] = useState(false);
  const [balanzaError, setBalanzaError] = useState('');
  const sequence = useRef(0);
  const idempotency = useRef(null);
  const canSeeAccounts = permissions.includes('contabilidad.cuentas.ver');
  const canManageAccounts = !readOnly && permissions.includes('contabilidad.cuentas.gestionar');
  const canSeePeriods = permissions.includes('contabilidad.periodos.ver');
  const canManagePeriods = !readOnly && permissions.includes('contabilidad.periodos.gestionar');
  const canSeeDrafts = permissions.includes('contabilidad.comprobantes.ver');
  const canExport = permissions.includes('reportes.exportar');
  const canCreateDrafts = !readOnly && permissions.includes('contabilidad.comprobantes.borrador.crear');
  const accounts = collectionFrom(cuentasResult, 'cuentas_contables');
  const periods = collectionFrom(periodosResult, 'periodos_contables');
  const drafts = collectionFrom(borradoresResult, 'comprobantes_contables_borrador');
  const pagination = paginationFrom(borradoresResult, 'comprobantes_contables_borrador');
  const activeAccounts = useMemo(() => accounts.filter((account) => account.activo), [accounts]);
  const openPeriods = useMemo(() => periods.filter((period) => period.estado === 'abierto'), [periods]);

  const load = useCallback(async () => {
    const current = ++sequence.current;
    setLoading(true);
    setError('');
    try {
      const [accountResult, periodResult, draftResult] = await Promise.all([
        canSeeAccounts ? apiRequest(`/contabilidad/cuentas?page=${pagina}&por_pagina=25`, { token }) : Promise.resolve(null),
        canSeePeriods ? apiRequest(`/contabilidad/periodos?page=${pagina}&por_pagina=25`, { token }) : Promise.resolve(null),
        canSeeDrafts ? apiRequest(`/contabilidad/comprobantes-borrador?page=${pagina}&por_pagina=25`, { token }) : Promise.resolve(null),
      ]);
      if (current !== sequence.current) return;
      setCuentasResult(accountResult);
      setPeriodosResult(periodResult);
      setBorradoresResult(draftResult);
      setBorradorForm((actual) => ({ ...actual, periodo_contable_id: actual.periodo_contable_id || String(collectionFrom(periodResult, 'periodos_contables').find((period) => period.estado === 'abierto')?.id || '') }));
      setPeriodoBalanzaId((actual) => actual || String(collectionFrom(periodResult, 'periodos_contables')[0]?.id || ''));
    } catch (failure) {
      if (current === sequence.current) setError(failure.message);
    } finally {
      if (current === sequence.current) setLoading(false);
    }
  }, [canSeeAccounts, canSeeDrafts, canSeePeriods, pagina, token]);

  useEffect(() => {
    // load() synchronizes permitted collections with the current company context.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    load();
    return () => { sequence.current += 1; };
  }, [company?.id, load]);

  async function saveAccount(event) {
    event.preventDefault();
    setFormError('');
    setSaving('cuenta');
    try {
      const response = await apiRequest('/contabilidad/cuentas', { token, method: 'POST', body: cuentaForm });
      setCuentaForm({ codigo: '', nombre: '', descripcion: '' });
      onNotice?.({ type: 'success', text: response?.message || 'Cuenta manual creada.' });
      await load();
    } catch (failure) { setFormError(failure.message); } finally { setSaving(''); }
  }

  async function savePeriod(event) {
    event.preventDefault();
    setFormError('');
    setSaving('periodo');
    try {
      const response = await apiRequest('/contabilidad/periodos', { token, method: 'POST', body: { anio: Number(periodForm.anio), mes: Number(periodForm.mes) } });
      onNotice?.({ type: 'success', text: response?.message || 'Periodo preliminar creado.' });
      await load();
    } catch (failure) { setFormError(failure.message); } finally { setSaving(''); }
  }

  function changeLine(index, field, value) {
    setBorradorForm((actual) => ({ ...actual, lineas: actual.lineas.map((line, position) => position === index ? { ...line, [field]: value } : line) }));
    idempotency.current = null;
  }

  async function saveDraft(event) {
    event.preventDefault();
    setFormError('');
    if (!borradorForm.periodo_contable_id) { setFormError('Selecciona un periodo abierto.'); return; }
    if (borradorForm.lineas.some((line) => !line.cuenta_contable_id || !line.importe || Number(line.importe) <= 0)) { setFormError('Completa la cuenta y un importe positivo en cada línea.'); return; }
    const body = {
      fecha: borradorForm.fecha, codigo_moneda: borradorForm.codigo_moneda, glosa: borradorForm.glosa.trim(),
      lineas: borradorForm.lineas.map((line) => ({
        cuenta_contable_id: Number(line.cuenta_contable_id), glosa: line.glosa.trim() || null,
        debe: line.lado === 'debe' ? line.importe : '0', haber: line.lado === 'haber' ? line.importe : '0',
      })),
    };
    const fingerprint = JSON.stringify([borradorForm.periodo_contable_id, body]);
    if (!idempotency.current || idempotency.current.fingerprint !== fingerprint) idempotency.current = { fingerprint, key: idempotencyKey() };
    setSaving('borrador');
    try {
      const response = await apiRequest(`/contabilidad/periodos/${borradorForm.periodo_contable_id}/comprobantes-borrador`, {
        token, method: 'POST', body: { ...body, clave_idempotencia: idempotency.current.key },
      });
      idempotency.current = null;
      setBorradorForm((actual) => ({ ...actual, glosa: '', lineas: [{ ...LINEA_VACIA }, { ...LINEA_VACIA, lado: 'haber' }] }));
      onNotice?.({ type: 'success', text: response?.message || 'Comprobante preliminar guardado.' });
      await load();
    } catch (failure) { setFormError(failure.message); } finally { setSaving(''); }
  }

  async function loadBalanza(event) {
    event.preventDefault();
    setBalanzaError('');
    setBalanzaLoading(true);
    try {
      const response = await apiRequest(`/contabilidad/reportes/balanza-preliminar?periodo_contable_id=${encodeURIComponent(periodoBalanzaId)}`, { token });
      setBalanza(response?.balanza_preliminar ?? null);
    } catch (failure) {
      setBalanza(null);
      setBalanzaError(failure.message || 'No se pudo consultar la balanza preliminar.');
    } finally { setBalanzaLoading(false); }
  }

  async function exportarBalanza() {
    if (!canExport || !periodoBalanzaId) return;
    setBalanzaError('');
    setBalanzaExportando(true);
    try {
      const blob = await apiBlob(`/contabilidad/reportes/balanza-preliminar/exportar?periodo_contable_id=${encodeURIComponent(periodoBalanzaId)}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `balanza_preliminar_${balanza?.periodo?.anio ?? 'periodo'}_${String(balanza?.periodo?.mes ?? '').padStart(2, '0')}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (failure) {
      setBalanzaError(failure.message || 'No se pudo exportar la balanza preliminar.');
    } finally { setBalanzaExportando(false); }
  }

  const balanceSection = canSeeDrafts && <section className="table-card accounting-drafts-section" aria-labelledby="accounting-balance-title">
    <header className="accounting-section-heading"><div><h2 id="accounting-balance-title">Balanza preliminar por borradores</h2><p>Los importes se separan por moneda y solo incluyen comprobantes no publicados.</p></div></header>
    <div className="inline-info" role="note">Este resumen no es una balanza oficial ni genera saldos contables. Puede mostrar descuadres de comprobantes en preparaciÃ³n.</div>
    <form className="accounting-inline-form" onSubmit={loadBalanza}>
      <label><span>Periodo de borradores</span><select required value={periodoBalanzaId} onChange={(event) => { setPeriodoBalanzaId(event.target.value); setBalanza(null); setBalanzaError(''); }}><option value="">Selecciona periodo</option>{periods.map((period) => <option key={period.id} value={period.id}>{period.anio}-{String(period.mes).padStart(2, '0')} Â· {period.estado}</option>)}</select></label>
      <button className="primary-button" type="submit" disabled={balanzaLoading || !periodoBalanzaId}>{balanzaLoading ? 'Consultando…' : 'Consultar balanza'}</button>
      {canExport && balanza && <button className="secondary-button" type="button" onClick={exportarBalanza} disabled={balanzaExportando}>{balanzaExportando ? 'Exportando…' : 'Exportar balanza CSV'}</button>}
    </form>
    {balanzaError && <ApiError error={balanzaError} />}
    {balanzaLoading && <div className="table-loading" role="status">Consultando importes de borradores…</div>}
    {balanza && <div className="accounting-balance-results" aria-live="polite">
      <p className="muted">Periodo {balanza.periodo.anio}-{String(balanza.periodo.mes).padStart(2, '0')} · {balanza.periodo.estado} · Solo borradores</p>
      {balanza.monedas.length === 0 ? <div className="empty-state"><strong>Sin líneas de borrador</strong><p>El periodo seleccionado no tiene vouchers para resumir.</p></div> : balanza.monedas.map((moneda) => <section className="accounting-balance-currency" key={moneda.codigo_moneda} aria-label={`Balanza en ${moneda.codigo_moneda}`}>
        <h3>{moneda.codigo_moneda} · {moneda.cantidad_comprobantes} comprobantes</h3>
        <div className="table-scroll"><table><caption className="sr-only">Balanza preliminar de {moneda.codigo_moneda}; no oficial</caption><thead><tr><th>Código</th><th>Cuenta</th><th>Debe</th><th>Haber</th><th>Saldo neto</th></tr></thead><tbody>{moneda.cuentas.map((cuenta) => <tr key={cuenta.cuenta_contable_id}><td>{cuenta.codigo}</td><td>{cuenta.nombre}</td><td>{cuenta.debe}</td><td>{cuenta.haber}</td><td>{cuenta.saldo_neto}</td></tr>)}</tbody><tfoot><tr><th colSpan="2">Total {moneda.codigo_moneda}</th><th>{moneda.total_debe}</th><th>{moneda.total_haber}</th><th>{moneda.descuadre === '0.00' ? 'Cuadrada' : `Descuadre ${moneda.descuadre}`}</th></tr></tfoot></table></div>
      </section>)}
    </div>}
  </section>;

  return <section className="content-page accounting-preliminary-page" aria-labelledby="accounting-preliminary-title">
    <header className="page-heading"><div><span className="eyebrow">CONTABILIDAD · PRELIMINAR</span><h1 id="accounting-preliminary-title">Preparación contable</h1><p>Cuentas manuales, periodos de trabajo y comprobantes en borrador para {company?.nombre_comercial || company?.razon_social || 'la empresa activa'}.</p></div><button type="button" className="icon-button refresh-button" aria-label="Actualizar contabilidad" onClick={load} disabled={loading}>↻</button></header>
    <div className="inline-info" role="note">Los comprobantes permanecen en borrador. No se publican, no contabilizan y no cambian inventario, cuentas por cobrar ni cuentas por pagar.</div>
    <ApiError error={error} retry={load} />
    {formError && <ApiError error={formError} />}

    <div className="accounting-preliminary-grid">
      {canSeeAccounts && <section className="table-card" aria-labelledby="accounting-accounts-title">
        <header className="accounting-section-heading"><div><h2 id="accounting-accounts-title">Cuentas manuales</h2><p>No contienen un mapeo PCGE verificado.</p></div></header>
        {canManageAccounts && <form className="accounting-inline-form" onSubmit={saveAccount}>
          <label><span>Código</span><input required maxLength="50" value={cuentaForm.codigo} onChange={(event) => setCuentaForm((actual) => ({ ...actual, codigo: event.target.value }))} /></label>
          <label><span>Nombre</span><input required maxLength="160" value={cuentaForm.nombre} onChange={(event) => setCuentaForm((actual) => ({ ...actual, nombre: event.target.value }))} /></label>
          <label><span>Descripción</span><input maxLength="2000" value={cuentaForm.descripcion} onChange={(event) => setCuentaForm((actual) => ({ ...actual, descripcion: event.target.value }))} /></label>
          <button type="submit" className="primary-button" disabled={saving === 'cuenta'}>{saving === 'cuenta' ? 'Guardando…' : 'Crear cuenta'}</button>
        </form>}
        {loading ? <div className="table-loading" role="status">Cargando cuentas…</div> : accounts.length === 0 ? <div className="empty-state"><strong>Sin cuentas manuales</strong><p>Agrega códigos internos autorizados por tu responsable contable.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Cuentas contables manuales de la empresa</caption><thead><tr><th>Código</th><th>Nombre</th><th>Estado</th></tr></thead><tbody>{accounts.map((account) => <tr key={account.id}><td>{account.codigo}</td><td>{account.nombre}</td><td>{account.activo ? 'Activa' : 'Inactiva'}</td></tr>)}</tbody></table></div>}
      </section>}

      {canSeePeriods && <section className="table-card" aria-labelledby="accounting-periods-title">
        <header className="accounting-section-heading"><div><h2 id="accounting-periods-title">Periodos mensuales</h2><p>Un periodo cerrado bloquea nuevos borradores y cambios.</p></div></header>
        {canManagePeriods && <form className="accounting-inline-form" onSubmit={savePeriod}>
          <label><span>Año</span><input type="number" min="1900" max="2200" required value={periodForm.anio} onChange={(event) => setPeriodForm((actual) => ({ ...actual, anio: event.target.value }))} /></label>
          <label><span>Mes</span><select required value={periodForm.mes} onChange={(event) => setPeriodForm((actual) => ({ ...actual, mes: event.target.value }))}>{Array.from({ length: 12 }, (_, index) => <option key={index + 1} value={index + 1}>{String(index + 1).padStart(2, '0')}</option>)}</select></label>
          <button type="submit" className="primary-button" disabled={saving === 'periodo'}>{saving === 'periodo' ? 'Guardando…' : 'Crear periodo'}</button>
        </form>}
        {loading ? <div className="table-loading" role="status">Cargando periodos…</div> : periods.length === 0 ? <div className="empty-state"><strong>Sin periodos contables</strong><p>Crea un periodo para preparar borradores.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Periodos contables mensuales de la empresa</caption><thead><tr><th>Periodo</th><th>Desde</th><th>Hasta</th><th>Estado</th></tr></thead><tbody>{periods.map((period) => <tr key={period.id}><td>{period.anio}-{String(period.mes).padStart(2, '0')}</td><td>{period.fecha_inicio}</td><td>{period.fecha_fin}</td><td>{period.estado}</td></tr>)}</tbody></table></div>}
      </section>}
    </div>

    {canSeeDrafts && <section className="table-card accounting-drafts-section" aria-labelledby="accounting-drafts-title">
      <header className="accounting-section-heading"><div><h2 id="accounting-drafts-title">Comprobantes preliminares</h2><p>El descuadre se muestra, no genera un asiento definitivo.</p></div></header>
      {canCreateDrafts && <form className="accounting-draft-form" onSubmit={saveDraft}>
        <div className="accounting-draft-fields">
          <label><span>Periodo abierto</span><select required value={borradorForm.periodo_contable_id} onChange={(event) => setBorradorForm((actual) => ({ ...actual, periodo_contable_id: event.target.value }))}><option value="">Selecciona periodo</option>{openPeriods.map((period) => <option key={period.id} value={period.id}>{period.anio}-{String(period.mes).padStart(2, '0')}</option>)}</select></label>
          <label><span>Fecha</span><input type="date" required value={borradorForm.fecha} onChange={(event) => setBorradorForm((actual) => ({ ...actual, fecha: event.target.value }))} /></label>
          <label><span>Moneda del borrador</span><input required pattern="[A-Z]{3}" maxLength="3" value={borradorForm.codigo_moneda} onChange={(event) => setBorradorForm((actual) => ({ ...actual, codigo_moneda: event.target.value.toUpperCase() }))} /></label>
          <label><span>Glosa</span><input required minLength="3" maxLength="2000" value={borradorForm.glosa} onChange={(event) => setBorradorForm((actual) => ({ ...actual, glosa: event.target.value }))} /></label>
        </div>
        <div className="table-scroll"><table><caption className="sr-only">Líneas del comprobante preliminar</caption><thead><tr><th>Cuenta</th><th>Glosa</th><th>Lado</th><th>Importe</th><th>Acción</th></tr></thead><tbody>{borradorForm.lineas.map((line, index) => <tr key={index}>
          <td><select required aria-label={`Cuenta de línea ${index + 1}`} value={line.cuenta_contable_id} onChange={(event) => changeLine(index, 'cuenta_contable_id', event.target.value)}><option value="">Selecciona cuenta</option>{activeAccounts.map((account) => <option key={account.id} value={account.id}>{account.codigo} · {account.nombre}</option>)}</select></td>
          <td><input aria-label={`Glosa de línea ${index + 1}`} maxLength="255" value={line.glosa} onChange={(event) => changeLine(index, 'glosa', event.target.value)} /></td>
          <td><select aria-label={`Lado de línea ${index + 1}`} value={line.lado} onChange={(event) => changeLine(index, 'lado', event.target.value)}><option value="debe">Debe</option><option value="haber">Haber</option></select></td>
          <td><input aria-label={`Importe de línea ${index + 1}`} required inputMode="decimal" pattern="\d{1,14}(\.\d{1,2})?" value={line.importe} onChange={(event) => changeLine(index, 'importe', event.target.value)} /></td>
          <td><button type="button" className="action-link danger-link" aria-label={`Quitar línea ${index + 1}`} disabled={borradorForm.lineas.length <= 2} onClick={() => setBorradorForm((actual) => ({ ...actual, lineas: actual.lineas.filter((_, position) => position !== index) }))}>Quitar</button></td>
        </tr>)}</tbody></table></div>
        <div className="accounting-draft-actions"><button type="button" className="secondary-button" onClick={() => setBorradorForm((actual) => ({ ...actual, lineas: [...actual.lineas, { ...LINEA_VACIA }] }))}>Añadir línea</button><button type="submit" className="primary-button" disabled={saving === 'borrador' || !openPeriods.length || !activeAccounts.length}>{saving === 'borrador' ? 'Guardando…' : 'Guardar borrador'}</button></div>
      </form>}
      {loading ? <div className="table-loading" role="status">Cargando borradores…</div> : drafts.length === 0 ? <div className="empty-state"><strong>Sin comprobantes preliminares</strong><p>Los borradores no crean saldos ni movimientos oficiales.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Comprobantes contables preliminares</caption><thead><tr><th>Fecha</th><th>Periodo</th><th>Glosa</th><th>Moneda</th><th>Debe</th><th>Haber</th><th>Descuadre</th><th>Estado</th></tr></thead><tbody>{drafts.map((draft) => <tr key={draft.id}><td>{draft.fecha}</td><td>{draft.periodo?.anio}-{String(draft.periodo?.mes ?? '').padStart(2, '0')}</td><td>{draft.glosa}</td><td>{draft.codigo_moneda}</td><td>{draft.total_debe ?? '—'}</td><td>{draft.total_haber ?? '—'}</td><td>{draft.descuadre ?? '—'}</td><td>{draft.estado}</td></tr>)}</tbody></table></div>}
      {pagination?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de comprobantes preliminares"><button type="button" className="secondary-button" disabled={loading || pagina <= 1} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button><span aria-live="polite">Página {pagination.current_page} de {pagination.last_page}</span><button type="button" className="secondary-button" disabled={loading || pagina >= pagination.last_page} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></div>}
    </section>}
    {balanceSection}
  </section>;
}
