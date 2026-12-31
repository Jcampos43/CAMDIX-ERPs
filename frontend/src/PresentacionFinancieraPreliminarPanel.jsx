import { useEffect, useMemo, useState } from 'react';
import { apiBlob, apiRequest } from './api.js';
import './presentacion-financiera-preliminar.css';

function claveSegura() {
  if (!globalThis.crypto?.randomUUID) throw new Error('No se pudo crear una clave segura de reintento.');
  return globalThis.crypto.randomUUID();
}

function decimalVisible(value) {
  return typeof value === 'string' && /^-?\d+(?:\.\d{1,2})?$/.test(value) ? value : '—';
}

export default function PresentacionFinancieraPreliminarPanel({ token, periods = [], canView, canManage, canExport, onNotice }) {
  const [version, setVersion] = useState(null);
  const [groups, setGroups] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [accountSearch, setAccountSearch] = useState('');
  const [accounts, setAccounts] = useState([]);
  const [accountsLoading, setAccountsLoading] = useState(false);
  const [selectedGroup, setSelectedGroup] = useState('');
  const [groupForm, setGroupForm] = useState({ codigo: '', nombre: '', descripcion: '', orden: '10' });
  const [periodId, setPeriodId] = useState('');
  const [report, setReport] = useState(null);
  const [reportLoading, setReportLoading] = useState(false);
  const [reportError, setReportError] = useState('');
  const [exporting, setExporting] = useState(false);
  const [retryKey, setRetryKey] = useState('');

  useEffect(() => {
    let vigente = true;
    apiRequest('/contabilidad/presentacion-financiera-preliminar', { token })
      .then((payload) => {
        if (!vigente) return;
        const current = payload?.presentacion_financiera_preliminar ?? null;
        setVersion(current);
        const loadedGroups = (current?.configuracion?.grupos ?? []).map((group) => ({
          codigo: group.codigo,
          nombre: group.nombre,
          descripcion: group.descripcion ?? '',
          orden: Number(group.orden ?? 0),
          cuentas: (group.cuentas ?? []).map((account) => ({ ...account, id: Number(account.id) })),
        }));
        setGroups(loadedGroups);
        setSelectedGroup((loadedGroups[0]?.codigo) || '');
      })
      .catch((failure) => { if (vigente) setError(failure.message || 'No se pudo cargar la presentación preliminar.'); })
      .finally(() => { if (vigente) setLoading(false); });
    return () => { vigente = false; };
  }, [token]);

  useEffect(() => {
    if (!periodId && periods.length) {
      // The user chooses the period; this is only a convenient initial selection.
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setPeriodId(String(periods[0].id));
    }
  }, [periodId, periods]);

  const mappedIds = useMemo(() => new Set(groups.flatMap((group) => group.cuentas.map((account) => Number(account.id)))), [groups]);

  async function searchAccounts(event) {
    event.preventDefault();
    setAccountsLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({ por_pagina: '100' });
      if (accountSearch.trim()) params.set('buscar', accountSearch.trim());
      const response = await apiRequest(`/contabilidad/presentacion-financiera-preliminar/cuentas?${params.toString()}`, { token });
      setAccounts(response?.cuentas_contables?.data ?? []);
    } catch (failure) {
      setAccounts([]);
      setError(failure.message || 'No se pudieron buscar cuentas.');
    } finally { setAccountsLoading(false); }
  }

  function cambiarGrupo(codigo, transform) {
    setRetryKey('');
    setGroups((current) => current.map((group) => group.codigo === codigo ? transform(group) : group));
  }

  function addGroup(event) {
    event.preventDefault();
    const codigo = groupForm.codigo.trim().toUpperCase();
    const nombre = groupForm.nombre.trim();
    if (!codigo || !nombre) return;
    if (groups.some((group) => group.codigo.toLowerCase() === codigo.toLowerCase())) {
      setError('Ya existe una sección con ese código en el borrador.');
      return;
    }
    const next = [...groups, { ...groupForm, codigo, nombre, orden: Number(groupForm.orden), cuentas: [] }];
    setGroups(next);
    setSelectedGroup(codigo);
    setGroupForm({ codigo: '', nombre: '', descripcion: '', orden: String((next.length + 1) * 10) });
    setError('');
  }

  function assignAccount(account) {
    if (!selectedGroup || mappedIds.has(Number(account.id))) return;
    cambiarGrupo(selectedGroup, (group) => ({ ...group, cuentas: [...group.cuentas, { id: Number(account.id), codigo: account.codigo, nombre: account.nombre }] }));
  }

  function removeAccount(groupCode, accountId) {
    cambiarGrupo(groupCode, (group) => ({ ...group, cuentas: group.cuentas.filter((account) => Number(account.id) !== Number(accountId)) }));
  }

  function removeGroup(groupCode) {
    const next = groups.filter((group) => group.codigo !== groupCode);
    setGroups(next);
    setSelectedGroup(next[0]?.codigo ?? '');
    setRetryKey('');
  }

  async function savePresentation() {
    setError('');
    if (!groups.length || groups.some((group) => group.cuentas.length === 0)) {
      setError('Agrega al menos una sección y asigna al menos una cuenta a cada sección.');
      return;
    }
    setSaving(true);
    const clave = retryKey || claveSegura();
    setRetryKey(clave);
    try {
      const response = await apiRequest('/contabilidad/presentacion-financiera-preliminar', {
        token,
        method: 'POST',
        body: {
          clave_idempotencia: clave,
          grupos: groups.map((group) => ({
            codigo: group.codigo,
            nombre: group.nombre,
            descripcion: group.descripcion.trim() || null,
            orden: group.orden,
            cuenta_ids: group.cuentas.map((account) => Number(account.id)),
          })),
        },
      });
      const created = response?.presentacion_financiera_preliminar ?? null;
      setVersion(created);
      setGroups((created?.configuracion?.grupos ?? []).map((group) => ({
        codigo: group.codigo,
        nombre: group.nombre,
        descripcion: group.descripcion ?? '',
        orden: Number(group.orden ?? 0),
        cuentas: group.cuentas ?? [],
      })));
      setRetryKey('');
      setReport(null);
      onNotice?.({ type: 'success', text: response?.message || 'Versión preliminar guardada.' });
    } catch (failure) {
      setError(failure.message || 'No se pudo guardar la versión preliminar.');
    } finally { setSaving(false); }
  }

  async function simulate(event) {
    event.preventDefault();
    if (!periodId) return;
    setReportError('');
    setReportLoading(true);
    try {
      const response = await apiRequest(`/contabilidad/reportes/presentacion-financiera-preliminar?periodo_contable_id=${encodeURIComponent(periodId)}`, { token });
      setReport(response?.presentacion_financiera_preliminar ?? null);
    } catch (failure) {
      setReport(null);
      setReportError(failure.message || 'No se pudo generar la presentación preliminar.');
    } finally { setReportLoading(false); }
  }

  async function exportReport() {
    if (!canExport || !canView || !report?.periodo) return;
    setReportError('');
    setExporting(true);
    try {
      const blob = await apiBlob(`/contabilidad/reportes/presentacion-financiera-preliminar/exportar?periodo_contable_id=${encodeURIComponent(periodId)}`, { token });
      const url = URL.createObjectURL(blob);
      const enlace = document.createElement('a');
      enlace.href = url;
      enlace.download = `presentacion_financiera_preliminar_${report.periodo.anio}_${String(report.periodo.mes).padStart(2, '0')}.csv`;
      document.body.appendChild(enlace);
      enlace.click();
      enlace.remove();
      URL.revokeObjectURL(url);
    } catch (failure) {
      setReportError(failure.message || 'No se pudo exportar la presentaciÃ³n preliminar.');
    } finally { setExporting(false); }
  }

  if (!canView && !canManage) return null;

  return <section className="table-card accounting-drafts-section preliminary-financial-presentation" aria-labelledby="financial-presentation-title">
    <header className="accounting-section-heading"><div><h2 id="financial-presentation-title" tabIndex="-1">Presentación financiera preliminar por secciones</h2><p>Clasifica cuentas con nombres internos elegidos por la empresa; no asigna naturaleza contable.</p></div></header>
    <div className="inline-info" role="note">Vista no oficial y no publicable. Solo agrupa débitos y créditos brutos de vouchers en borrador, separando cada moneda. No calcula activos, pasivos, patrimonio, ingresos, gastos ni saldos netos.</div>
    {error && <div className="inline-error" role="alert">{error}</div>}
    {loading ? <div className="table-loading" role="status">Cargando configuración de presentación…</div> : <>
      <p className="preliminary-presentation-version">{version ? `Configuración versión ${version.version} · snapshot ${String(version.hash_configuracion ?? '').slice(0, 12)}` : 'Todavía no hay una configuración versionada.'}</p>
      {canManage && <div className="preliminary-presentation-editor">
        <form className="accounting-inline-form preliminary-presentation-group-form" onSubmit={addGroup}>
          <label><span>Código interno de sección</span><input required maxLength="50" pattern="[A-Za-z0-9._-]+" value={groupForm.codigo} onChange={(event) => setGroupForm((current) => ({ ...current, codigo: event.target.value }))} /></label>
          <label><span>Nombre interno de sección</span><input required maxLength="160" value={groupForm.nombre} onChange={(event) => setGroupForm((current) => ({ ...current, nombre: event.target.value }))} /></label>
          <label><span>Descripción</span><input maxLength="500" value={groupForm.descripcion} onChange={(event) => setGroupForm((current) => ({ ...current, descripcion: event.target.value }))} /></label>
          <label><span>Orden</span><input type="number" min="0" max="10000" value={groupForm.orden} onChange={(event) => setGroupForm((current) => ({ ...current, orden: event.target.value }))} /></label>
          <button type="submit" className="secondary-button">Agregar sección</button>
        </form>
        <form className="accounting-inline-form preliminary-presentation-account-search" onSubmit={searchAccounts}>
          <label><span>Buscar cuenta por código o nombre</span><input value={accountSearch} onChange={(event) => setAccountSearch(event.target.value)} maxLength="100" /></label>
          <label><span>Asignar resultado a sección</span><select required value={selectedGroup} onChange={(event) => setSelectedGroup(event.target.value)}><option value="">Selecciona sección</option>{groups.map((group) => <option key={group.codigo} value={group.codigo}>{group.codigo} · {group.nombre}</option>)}</select></label>
          <button type="submit" className="secondary-button" disabled={accountsLoading}>{accountsLoading ? 'Buscando…' : 'Buscar cuentas'}</button>
        </form>
        {accounts.length > 0 && <div className="table-scroll"><table><caption className="sr-only">Resultados de cuentas disponibles para asignación explícita</caption><thead><tr><th>Código</th><th>Cuenta</th><th>Estado</th><th>Acción</th></tr></thead><tbody>{accounts.map((account) => <tr key={account.id}><td>{account.codigo}</td><td>{account.nombre}</td><td>{account.activo ? 'Activa' : 'Inactiva'}</td><td><button type="button" className="action-link" disabled={!selectedGroup || mappedIds.has(Number(account.id))} onClick={() => assignAccount(account)}>{mappedIds.has(Number(account.id)) ? 'Asignada' : 'Asignar'}</button></td></tr>)}</tbody></table></div>}
        {groups.length > 0 && <div className="preliminary-presentation-groups">{groups.map((group) => <section className="preliminary-presentation-group" key={group.codigo} aria-label={`Sección ${group.nombre}`}>
          <header><div><strong>{group.codigo} · {group.nombre}</strong>{group.descripcion && <small>{group.descripcion}</small>}</div><button type="button" className="action-link danger-link" onClick={() => removeGroup(group.codigo)}>Quitar sección</button></header>
          {group.cuentas.length ? <ul>{group.cuentas.map((account) => <li key={account.id}><span>{account.codigo} · {account.nombre}</span><button type="button" className="action-link danger-link" onClick={() => removeAccount(group.codigo, account.id)}>Retirar</button></li>)}</ul> : <p>Asigna cuentas a esta sección antes de guardar la versión.</p>}
        </section>)}</div>}
        <button type="button" className="primary-button" disabled={saving || groups.length === 0 || groups.some((group) => group.cuentas.length === 0)} onClick={() => void savePresentation()}>
          {saving ? 'Guardando versión…' : 'Guardar nueva versión'}</button>
      </div>}
      {!canManage && <div className="preliminary-presentation-groups">{groups.map((group) => <section className="preliminary-presentation-group" key={group.codigo}><strong>{group.codigo} · {group.nombre}</strong><ul>{group.cuentas.map((account) => <li key={account.id}>{account.codigo} · {account.nombre}</li>)}</ul></section>)}</div>}
    </>}
    {canView && <>
      <form className="accounting-inline-form preliminary-presentation-report-form" onSubmit={simulate}>
        <label><span>Periodo de vouchers en borrador</span><select required value={periodId} onChange={(event) => { setPeriodId(event.target.value); setReport(null); }}><option value="">Selecciona periodo</option>{periods.map((period) => <option key={period.id} value={period.id}>{period.anio}-{String(period.mes).padStart(2, '0')} · {period.estado}</option>)}</select></label>
        <button type="submit" className="primary-button" disabled={reportLoading || !periodId}>{reportLoading ? 'Preparando vista…' : 'Consultar presentación preliminar'}</button>
      </form>
      {reportError && <div className="inline-error" role="alert">{reportError}</div>}
      {reportLoading && <div className="table-loading" role="status">Agrupando solo vouchers en borrador…</div>}
      {report && <div className="preliminary-presentation-results" aria-live="polite">
      {canExport && <button type="button" className="secondary-button" disabled={exporting} onClick={() => void exportReport()}>{exporting ? 'Exportando…' : 'Exportar CSV preliminar'}</button>}
      <p className="muted">Periodo {report.periodo.anio}-{String(report.periodo.mes).padStart(2, '0')} · solo borradores · {report.presentacion ? `configuración versión ${report.presentacion.version}` : 'sin configuración guardada'}</p>
      <div className="inline-info" role="note">{report.alcance}</div>
      {report.monedas.length === 0 ? <div className="empty-state"><strong>Sin líneas de borrador</strong><p>No hay importes que agrupar para ese periodo.</p></div> : report.monedas.map((currency) => <section className="preliminary-presentation-currency" key={currency.codigo_moneda} aria-label={`Presentación preliminar en ${currency.codigo_moneda}`}>
        <h3>{currency.codigo_moneda} · {currency.cantidad_comprobantes} comprobantes</h3>
        <div className="table-scroll"><table><caption className="sr-only">Debe y haber brutos por sección en {currency.codigo_moneda}; no oficial</caption><thead><tr><th>Sección explícita</th><th>Código</th><th>Cuenta</th><th>Debe bruto</th><th>Haber bruto</th></tr></thead><tbody>
          {currency.secciones.flatMap((section) => [
            ...section.cuentas.map((account) => <tr key={`${section.codigo}-${account.cuenta_contable_id}`}><td>{section.codigo} · {section.nombre}</td><td>{account.codigo}</td><td>{account.nombre}</td><td>{decimalVisible(account.debe)}</td><td>{decimalVisible(account.haber)}</td></tr>),
            <tr className="preliminary-presentation-section-total" key={`total-${section.codigo}`}><td colSpan="3">Total sección · {section.codigo}</td><td>{decimalVisible(section.total_debe)}</td><td>{decimalVisible(section.total_haber)}</td></tr>,
          ])}
          {currency.sin_clasificar.map((account) => <tr key={`sin-${account.cuenta_contable_id}`}><td>Sin clasificar</td><td>{account.codigo}</td><td>{account.nombre}</td><td>{decimalVisible(account.debe)}</td><td>{decimalVisible(account.haber)}</td></tr>)}
          <tr className="preliminary-presentation-total"><th colSpan="3">Total bruto {currency.codigo_moneda}</th><td>{decimalVisible(currency.total_debe)}</td><td>{decimalVisible(currency.total_haber)}</td></tr>
        </tbody></table></div>
      </section>)}
      </div>}
    </>}
  </section>;
}
