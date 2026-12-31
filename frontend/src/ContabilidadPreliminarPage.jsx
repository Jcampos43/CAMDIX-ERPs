import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiBlob, apiRequest, collectionFrom, paginationFrom } from './api.js';
import PresentacionFinancieraPreliminarPanel from './PresentacionFinancieraPreliminarPanel.jsx';
import './contabilidad-preliminar.css';

const LINEA_VACIA = { cuenta_contable_id: '', centro_costo_id: '', glosa: '', lado: 'debe', importe: '' };

function importeEnCentimos(valor) {
  const coincidencia = String(valor ?? '').trim().match(/^(\d{1,14})(?:\.(\d{1,2}))?$/);
  if (!coincidencia) return 0n;
  return BigInt(coincidencia[1]) * 100n + BigInt((coincidencia[2] || '').padEnd(2, '0'));
}

function centimosVisibles(valor) {
  return `${valor / 100n}.${String(valor % 100n).padStart(2, '0')}`;
}

function idempotencyKey() {
  if (!globalThis.crypto?.randomUUID) throw new Error('No se pudo generar una clave segura para la operación.');
  return globalThis.crypto.randomUUID();
}

function ApiError({ error, retry }) {
  if (!error) return null;
  return <div className="inline-error" role="alert"><span>{error}</span>{retry && <button type="button" className="secondary-button" onClick={retry}>Reintentar</button>}</div>;
}

export default function ContabilidadPreliminarPage({ token, company, permissions = [], readOnly = false, onNotice }) {
  const [pagina, setPagina] = useState(1);
  const [cuentasResult, setCuentasResult] = useState(null);
  const [centrosResult, setCentrosResult] = useState(null);
  const [periodosResult, setPeriodosResult] = useState(null);
  const [borradoresResult, setBorradoresResult] = useState(null);
  const [reglasResult, setReglasResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [cuentaForm, setCuentaForm] = useState({ codigo: '', nombre: '', descripcion: '' });
  const [centroForm, setCentroForm] = useState({ codigo: '', nombre: '', descripcion: '' });
  const [centroEditandoId, setCentroEditandoId] = useState(null);
  const [periodForm, setPeriodForm] = useState({ anio: String(new Date().getFullYear()), mes: String(new Date().getMonth() + 1) });
  const [periodReopenForm, setPeriodReopenForm] = useState(null);
  const [periodReopenHistory, setPeriodReopenHistory] = useState(null);
  const [periodHistoryLoading, setPeriodHistoryLoading] = useState(false);
  const [borradorForm, setBorradorForm] = useState({ periodo_contable_id: '', fecha: new Date().toISOString().slice(0, 10), codigo_moneda: 'PEN', glosa: '', lineas: [{ ...LINEA_VACIA }, { ...LINEA_VACIA, lado: 'haber' }] });
  const [borradorEditandoId, setBorradorEditandoId] = useState(null);
  const [cancelacionBorrador, setCancelacionBorrador] = useState(null);
  const [saving, setSaving] = useState('');
  const [formError, setFormError] = useState('');
  const [periodoBalanzaId, setPeriodoBalanzaId] = useState('');
  const [balanza, setBalanza] = useState(null);
  const [balanzaLoading, setBalanzaLoading] = useState(false);
  const [balanzaExportando, setBalanzaExportando] = useState(false);
  const [balanzaError, setBalanzaError] = useState('');
  const [reglaForm, setReglaForm] = useState({ codigo: '', nombre: '', descripcion: '', modulo_origen: 'ventas', evento_origen: '', cuenta_debe_id: '', cuenta_haber_id: '' });
  const [reglaEditandoId, setReglaEditandoId] = useState(null);
  const [simulacionRegla, setSimulacionRegla] = useState(null);
  const [simulacionForm, setSimulacionForm] = useState({ fecha_supuesto: new Date().toISOString().slice(0, 10), codigo_moneda: company?.codigo_moneda || 'PEN', importe_referencia: '1.00', descripcion_hipotetica: 'Escenario demostrativo' });
  const [simulacionClave, setSimulacionClave] = useState('');
  const [simulacionesResult, setSimulacionesResult] = useState(null);
  const [simulacionResultado, setSimulacionResultado] = useState(null);
  const [simulacionError, setSimulacionError] = useState('');
  const [simulacionCargando, setSimulacionCargando] = useState(false);
  const [seleccionLibroSimulado, setSeleccionLibroSimulado] = useState({ empresaId: null, items: [] });
  const [tipoLibroSimulado, setTipoLibroSimulado] = useState('diario');
  const [cuentaLibroSimuladoId, setCuentaLibroSimuladoId] = useState('');
  const [estadoLibroSimulado, setEstadoLibroSimulado] = useState({ empresaId: null, resultado: null, error: '' });
  const [libroSimuladoCargando, setLibroSimuladoCargando] = useState(false);
  const sequence = useRef(0);
  const idempotency = useRef(null);
  const canSeeAccounts = permissions.includes('contabilidad.cuentas.ver');
  const canManageAccounts = !readOnly && permissions.includes('contabilidad.cuentas.gestionar');
  const canSeeCostCenters = permissions.includes('contabilidad.centros_costo.ver');
  const canManageCostCenters = !readOnly && permissions.includes('contabilidad.centros_costo.gestionar');
  const canSeePeriods = permissions.includes('contabilidad.periodos.ver');
  const canManagePeriods = !readOnly && permissions.includes('contabilidad.periodos.gestionar');
  const canSeeDrafts = permissions.includes('contabilidad.comprobantes.ver');
  const canSeeIntegrationRules = permissions.includes('contabilidad.reglas_integracion.ver');
  const canManageIntegrationRules = !readOnly && permissions.includes('contabilidad.reglas_integracion.gestionar');
  const canExport = permissions.includes('reportes.exportar');
  const canCreateDrafts = !readOnly && permissions.includes('contabilidad.comprobantes.borrador.crear');
  const canEditDrafts = !readOnly && permissions.includes('contabilidad.comprobantes.borrador.editar');
  const canCancelDrafts = !readOnly && permissions.includes('contabilidad.comprobantes.borrador.cancelar');
  const accounts = collectionFrom(cuentasResult, 'cuentas_contables');
  const costCenters = collectionFrom(centrosResult, 'centros_costo_preliminares');
  const periods = collectionFrom(periodosResult, 'periodos_contables');
  const drafts = collectionFrom(borradoresResult, 'comprobantes_contables_borrador');
  const integrationRules = collectionFrom(reglasResult, 'reglas_integracion_contable_preliminares');
  const pagination = paginationFrom(borradoresResult, 'comprobantes_contables_borrador');
  const empresaSimulacionId = company?.id == null ? null : Number(company.id);
  const simulacionesSeleccionadas = useMemo(
    () => seleccionLibroSimulado.empresaId === empresaSimulacionId ? seleccionLibroSimulado.items : [],
    [empresaSimulacionId, seleccionLibroSimulado],
  );
  const libroSimulado = estadoLibroSimulado.empresaId === empresaSimulacionId ? estadoLibroSimulado.resultado : null;
  const libroSimuladoError = estadoLibroSimulado.empresaId === empresaSimulacionId ? estadoLibroSimulado.error : '';
  const activeAccounts = useMemo(() => accounts.filter((account) => account.activo), [accounts]);
  const activeCostCenters = useMemo(() => costCenters.filter((center) => center.activo), [costCenters]);
  const openPeriods = useMemo(() => periods.filter((period) => period.estado === 'abierto'), [periods]);

  const load = useCallback(async () => {
    const current = ++sequence.current;
    setLoading(true);
    setError('');
    try {
      const [accountResult, centerResult, periodResult, draftResult, rulesResult] = await Promise.all([
        canSeeAccounts ? apiRequest(`/contabilidad/cuentas?page=${pagina}&por_pagina=25`, { token }) : Promise.resolve(null),
        canSeeCostCenters ? apiRequest(`/contabilidad/centros-costo${canManageCostCenters ? '?incluir_inactivos=1' : ''}`, { token }) : Promise.resolve(null),
        canSeePeriods ? apiRequest(`/contabilidad/periodos?page=${pagina}&por_pagina=25`, { token }) : Promise.resolve(null),
        canSeeDrafts ? apiRequest(`/contabilidad/comprobantes-borrador?page=${pagina}&por_pagina=25`, { token }) : Promise.resolve(null),
        canSeeIntegrationRules ? apiRequest('/contabilidad/reglas-integracion?page=1&por_pagina=25', { token }) : Promise.resolve(null),
      ]);
      if (current !== sequence.current) return;
      setCuentasResult(accountResult);
      setCentrosResult(centerResult);
      setPeriodosResult(periodResult);
      setBorradoresResult(draftResult);
      setReglasResult(rulesResult);
      setBorradorForm((actual) => ({ ...actual, periodo_contable_id: actual.periodo_contable_id || String(collectionFrom(periodResult, 'periodos_contables').find((period) => period.estado === 'abierto')?.id || '') }));
      setPeriodoBalanzaId((actual) => actual || String(collectionFrom(periodResult, 'periodos_contables')[0]?.id || ''));
    } catch (failure) {
      if (current === sequence.current) setError(failure.message);
    } finally {
      if (current === sequence.current) setLoading(false);
    }
  }, [canManageCostCenters, canSeeAccounts, canSeeCostCenters, canSeeDrafts, canSeeIntegrationRules, canSeePeriods, pagina, token]);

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

  async function saveCostCenter(event) {
    event.preventDefault();
    setFormError('');
    setSaving('centro-costo');
    try {
      const body = { nombre: centroForm.nombre.trim(), descripcion: centroForm.descripcion.trim() || null };
      const response = await apiRequest(centroEditandoId ? `/contabilidad/centros-costo/${centroEditandoId}` : '/contabilidad/centros-costo', {
        token,
        method: centroEditandoId ? 'PATCH' : 'POST',
        body: centroEditandoId ? body : { codigo: centroForm.codigo.trim(), ...body },
      });
      setCentroForm({ codigo: '', nombre: '', descripcion: '' });
      setCentroEditandoId(null);
      onNotice?.({ type: 'success', text: response?.message || 'Centro de costo preliminar guardado.' });
      await load();
    } catch (failure) { setFormError(failure.message); } finally { setSaving(''); }
  }

  async function toggleCostCenter(center) {
    setFormError('');
    setSaving(`centro-costo-${center.id}`);
    try {
      await apiRequest(`/contabilidad/centros-costo/${center.id}`, {
        token,
        method: 'PATCH',
        body: { nombre: center.nombre, descripcion: center.descripcion, activo: !center.activo },
      });
      onNotice?.({ type: 'success', text: center.activo ? 'Centro de costo inactivado.' : 'Centro de costo activado.' });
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

  function beginPeriodReopen(period) {
    try {
      setFormError('');
      setPeriodReopenForm({ periodoId: Number(period.id), motivo: '', claveIdempotencia: idempotencyKey() });
    } catch (failure) {
      setFormError(failure.message);
    }
  }

  async function savePeriodReopen(event) {
    event.preventDefault();
    if (!periodReopenForm) return;
    setFormError('');
    setSaving(`reabrir-periodo-${periodReopenForm.periodoId}`);
    try {
      const response = await apiRequest(`/contabilidad/periodos/${periodReopenForm.periodoId}/reabrir`, {
        token,
        method: 'POST',
        body: { motivo: periodReopenForm.motivo.trim(), clave_idempotencia: periodReopenForm.claveIdempotencia },
      });
      setPeriodReopenForm(null);
      setPeriodReopenHistory(null);
      onNotice?.({ type: 'success', text: response?.message || 'Periodo preliminar reabierto.' });
      await load();
    } catch (failure) { setFormError(failure.message); } finally { setSaving(''); }
  }

  async function showPeriodReopenHistory(period) {
    if (Number(periodReopenHistory?.periodoId) === Number(period.id)) {
      setPeriodReopenHistory(null);
      return;
    }

    setPeriodHistoryLoading(true);
    setFormError('');
    try {
      const response = await apiRequest(`/contabilidad/periodos/${period.id}/reaperturas?por_pagina=25`, { token });
      setPeriodReopenHistory({ periodoId: Number(period.id), result: response });
    } catch (failure) { setFormError(failure.message); } finally { setPeriodHistoryLoading(false); }
  }

  async function saveIntegrationRule(event) {
    event.preventDefault();
    setFormError('');
    setSaving('regla-integracion');
    try {
      const body = {
        ...(reglaEditandoId ? {} : { codigo: reglaForm.codigo.trim() }),
        nombre: reglaForm.nombre.trim(), descripcion: reglaForm.descripcion.trim() || null,
        modulo_origen: reglaForm.modulo_origen, evento_origen: reglaForm.evento_origen.trim(),
        cuenta_debe_id: Number(reglaForm.cuenta_debe_id), cuenta_haber_id: Number(reglaForm.cuenta_haber_id),
      };
      const response = await apiRequest(reglaEditandoId ? `/contabilidad/reglas-integracion/${reglaEditandoId}` : '/contabilidad/reglas-integracion', {
        token, method: reglaEditandoId ? 'PUT' : 'POST', body,
      });
      setReglaForm({ codigo: '', nombre: '', descripcion: '', modulo_origen: 'ventas', evento_origen: '', cuenta_debe_id: '', cuenta_haber_id: '' });
      setReglaEditandoId(null);
      onNotice?.({ type: 'success', text: response?.message || 'Borrador de regla guardado para revisión.' });
      await load();
    } catch (failure) { setFormError(failure.message); } finally { setSaving(''); }
  }

  function editIntegrationRule(rule) {
    setReglaEditandoId(rule.id);
    setReglaForm({
      codigo: rule.codigo, nombre: rule.nombre, descripcion: rule.descripcion || '', modulo_origen: rule.modulo_origen,
      evento_origen: rule.evento_origen, cuenta_debe_id: String(rule.cuenta_debe.id), cuenta_haber_id: String(rule.cuenta_haber.id),
    });
    setFormError('');
  }

  async function openRuleSimulation(rule) {
    setSimulacionRegla(rule);
    setSimulacionForm({ fecha_supuesto: new Date().toISOString().slice(0, 10), codigo_moneda: company?.codigo_moneda || 'PEN', importe_referencia: '1.00', descripcion_hipotetica: 'Escenario demostrativo' });
    setSimulacionClave('');
    setSimulacionResultado(null);
    setSimulacionError('');
    setSimulacionesResult(null);
    setSimulacionCargando(true);
    try {
      const response = await apiRequest(`/contabilidad/reglas-integracion/${rule.id}/simulaciones?por_pagina=25`, { token });
      setSimulacionesResult(response?.simulaciones_integracion_contable_preliminares || null);
    } catch (failure) { setSimulacionError(failure.message || 'No se pudo consultar el historial de simulaciones.'); }
    finally { setSimulacionCargando(false); }
  }

  function changeSimulationField(field, value) {
    setSimulacionForm((actual) => ({ ...actual, [field]: value }));
    setSimulacionClave('');
    setSimulacionResultado(null);
    setSimulacionError('');
  }

  async function createRuleSimulation(event) {
    event.preventDefault();
    if (!simulacionRegla) return;
    setSimulacionError('');
    setSimulacionCargando(true);
    const clave = simulacionClave || idempotencyKey();
    setSimulacionClave(clave);
    try {
      const response = await apiRequest(`/contabilidad/reglas-integracion/${simulacionRegla.id}/simulaciones`, {
        token,
        method: 'POST',
        body: { ...simulacionForm, importe_referencia: simulacionForm.importe_referencia.trim(), descripcion_hipotetica: simulacionForm.descripcion_hipotetica.trim() || null, clave_idempotencia: clave },
      });
      setSimulacionResultado(response?.simulacion_integracion_contable_preliminar || null);
      const historial = await apiRequest(`/contabilidad/reglas-integracion/${simulacionRegla.id}/simulaciones?por_pagina=25`, { token });
      setSimulacionesResult(historial?.simulaciones_integracion_contable_preliminares || null);
      onNotice?.({ type: 'success', text: response?.message || 'Simulación hipotética guardada.' });
    } catch (failure) { setSimulacionError(failure.message || 'No se pudo guardar la simulación.'); }
    finally { setSimulacionCargando(false); }
  }

  function toggleBookSimulation(simulation) {
    const simulationId = Number(simulation.id);
    const isSelected = simulacionesSeleccionadas.some((item) => item.id === simulationId);
    if (isSelected) {
      setSeleccionLibroSimulado({ empresaId: empresaSimulacionId, items: simulacionesSeleccionadas.filter((item) => item.id !== simulationId) });
    } else {
      const cuentas = (simulation.lineas || []).map((line, index) => {
        const fallback = line.lado === 'haber' || index === 1 ? simulacionRegla?.cuenta_haber : simulacionRegla?.cuenta_debe;
        return {
          id: Number(line.cuenta_contable_id || fallback?.id),
          codigo: line.cuenta_codigo || fallback?.codigo || `Cuenta ${line.cuenta_contable_id || fallback?.id || ''}`,
          nombre: line.cuenta_nombre || fallback?.nombre || 'Cuenta de simulación',
        };
      }).filter((account) => Number.isInteger(account.id) && account.id > 0);
      setSeleccionLibroSimulado({ empresaId: empresaSimulacionId, items: [...simulacionesSeleccionadas, {
        id: simulationId,
        version: Number(simulation.version),
        fecha: simulation.fecha_supuesto,
        importe: simulation.importe_referencia,
        moneda: simulation.codigo_moneda,
        regla: simulacionRegla?.codigo || '',
        cuentas,
      }] });
    }
    setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: null, error: '' });
  }

  async function consultarLibroSimulado(event) {
    event?.preventDefault?.();
    if (!simulacionesSeleccionadas.length || (tipoLibroSimulado === 'mayor' && !cuentaLibroSimuladoId)) return;
    const parametros = new URLSearchParams({ tipo: tipoLibroSimulado });
    simulacionesSeleccionadas.forEach((simulation) => parametros.append('simulacion_ids[]', String(simulation.id)));
    if (tipoLibroSimulado === 'mayor') parametros.set('cuenta_contable_id', cuentaLibroSimuladoId);
    setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: null, error: '' });
    setLibroSimuladoCargando(true);
    try {
      const response = await apiRequest(`/contabilidad/reportes/libro-simulado?${parametros.toString()}`, { token });
      setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: response?.libro_simulado || null, error: '' });
    } catch (failure) {
      setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: null, error: failure.message || 'No se pudo consultar el libro simulado.' });
    } finally { setLibroSimuladoCargando(false); }
  }

  const cuentasLibroSimulado = useMemo(() => {
    const cuentas = new Map();
    simulacionesSeleccionadas.forEach((simulation) => simulation.cuentas.forEach((account) => cuentas.set(account.id, account)));
    return [...cuentas.values()].sort((left, right) => left.codigo.localeCompare(right.codigo));
  }, [simulacionesSeleccionadas]);

  const totalBorradorCentimos = useMemo(() => borradorForm.lineas.reduce((totales, linea) => {
    const importe = importeEnCentimos(linea.importe);
    if (linea.lado === 'haber') totales.haber += importe;
    else totales.debe += importe;
    return totales;
  }, { debe: 0n, haber: 0n }), [borradorForm.lineas]);

  function enfocarSeccion(id) {
    const destino = document.getElementById(id);
    destino?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    destino?.focus({ preventScroll: true });
  }

  function changeLine(index, field, value) {
    setBorradorForm((actual) => ({ ...actual, lineas: actual.lineas.map((line, position) => position === index ? { ...line, [field]: value } : line) }));
    idempotency.current = null;
  }

  function resetDraftForm() {
    idempotency.current = null;
    setBorradorEditandoId(null);
    setFormError('');
    setBorradorForm({
      periodo_contable_id: String(openPeriods[0]?.id || ''),
      fecha: new Date().toISOString().slice(0, 10),
      codigo_moneda: company?.codigo_moneda || 'PEN',
      glosa: '',
      lineas: [{ ...LINEA_VACIA }, { ...LINEA_VACIA, lado: 'haber' }],
    });
  }

  async function beginEditDraft(draft) {
    setFormError('');
    setSaving(`cargando-borrador-${draft.id}`);
    try {
      const response = await apiRequest(`/contabilidad/comprobantes-borrador/${draft.id}`, { token });
      const comprobante = response?.comprobante_contable_borrador;
      if (!comprobante || comprobante.estado !== 'borrador' || comprobante.periodo?.estado !== 'abierto') {
        throw new Error('Solo se pueden editar comprobantes preliminares que siguen en borrador dentro de un periodo abierto.');
      }
      setBorradorEditandoId(Number(comprobante.id));
      setBorradorForm({
        periodo_contable_id: String(comprobante.periodo_contable_id),
        fecha: comprobante.fecha,
        codigo_moneda: comprobante.codigo_moneda,
        glosa: comprobante.glosa,
        lineas: (comprobante.lineas ?? []).map((linea) => ({
          cuenta_contable_id: String(linea.cuenta_contable_id),
          centro_costo_id: linea.centro_costo_id === null ? '' : String(linea.centro_costo_id),
          glosa: linea.glosa ?? '',
          lado: Number(linea.debe) > 0 ? 'debe' : 'haber',
          importe: Number(linea.debe) > 0 ? String(linea.debe) : String(linea.haber),
        })),
      });
      idempotency.current = null;
      document.getElementById('accounting-draft-form-title')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    } catch (failure) {
      setFormError(failure.message || 'No se pudo cargar el comprobante preliminar.');
    } finally { setSaving(''); }
  }

  function beginCancelDraft(draft) {
    try {
      setCancelacionBorrador({ id: Number(draft.id), motivo: '', clave_idempotencia: idempotencyKey() });
      setFormError('');
    } catch (failure) {
      setFormError(failure.message);
    }
  }

  async function cancelDraft(event) {
    event.preventDefault();
    if (!cancelacionBorrador || cancelacionBorrador.motivo.trim().length < 3) return;
    setFormError('');
    setSaving(`cancelar-borrador-${cancelacionBorrador.id}`);
    try {
      const response = await apiRequest(`/contabilidad/comprobantes-borrador/${cancelacionBorrador.id}/cancelar`, {
        token,
        method: 'POST',
        body: { motivo: cancelacionBorrador.motivo.trim(), clave_idempotencia: cancelacionBorrador.clave_idempotencia },
      });
      setCancelacionBorrador(null);
      onNotice?.({ type: 'success', text: response?.message || 'Borrador cancelado con auditoría.' });
      await load();
    } catch (failure) {
      setFormError(failure.message || 'No se pudo cancelar el borrador. Puedes reintentar sin cambiar los datos.');
    } finally { setSaving(''); }
  }

  async function saveDraft(event) {
    event.preventDefault();
    setFormError('');
    if (!borradorForm.periodo_contable_id || !openPeriods.some((periodo) => Number(periodo.id) === Number(borradorForm.periodo_contable_id))) { setFormError('Selecciona un periodo abierto.'); return; }
    if (borradorForm.lineas.some((line) => !line.cuenta_contable_id || !line.importe || Number(line.importe) <= 0)) { setFormError('Completa la cuenta y un importe positivo en cada línea.'); return; }
    const body = {
      fecha: borradorForm.fecha, codigo_moneda: borradorForm.codigo_moneda, glosa: borradorForm.glosa.trim(),
      lineas: borradorForm.lineas.map((line) => ({
        cuenta_contable_id: Number(line.cuenta_contable_id), centro_costo_id: line.centro_costo_id ? Number(line.centro_costo_id) : null,
        glosa: line.glosa.trim() || null,
        debe: line.lado === 'debe' ? line.importe : '0', haber: line.lado === 'haber' ? line.importe : '0',
      })),
    };
    const fingerprint = JSON.stringify([borradorForm.periodo_contable_id, body]);
    if (!borradorEditandoId && (!idempotency.current || idempotency.current.fingerprint !== fingerprint)) idempotency.current = { fingerprint, key: idempotencyKey() };
    setSaving('borrador');
    try {
      const response = borradorEditandoId
        ? await apiRequest(`/contabilidad/comprobantes-borrador/${borradorEditandoId}`, { token, method: 'PUT', body })
        : await apiRequest(`/contabilidad/periodos/${borradorForm.periodo_contable_id}/comprobantes-borrador`, {
          token, method: 'POST', body: { ...body, clave_idempotencia: idempotency.current.key },
        });
      idempotency.current = null;
      resetDraftForm();
      onNotice?.({ type: 'success', text: response?.message || (borradorEditandoId ? 'Borrador actualizado.' : 'Comprobante preliminar guardado.') });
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
    <header className="accounting-section-heading"><div><h2 id="accounting-balance-title" tabIndex="-1">Balanza preliminar por borradores</h2><p>Los importes se separan por moneda y solo incluyen comprobantes no publicados.</p></div></header>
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

  const integrationRulesSection = canSeeIntegrationRules && <section className="table-card accounting-drafts-section" aria-labelledby="accounting-rules-title">
    <header className="accounting-section-heading"><div><h2 id="accounting-rules-title" tabIndex="-1">Reglas de integración preliminares</h2><p>Referencias configurables para revisión; no están conectadas a eventos operativos.</p></div></header>
    <div className="inline-info" role="note">Todas permanecen pendientes de validación profesional. No activan reglas, no crean vouchers y no contabilizan movimientos.</div>
    {canManageIntegrationRules && <form className="accounting-inline-form" onSubmit={saveIntegrationRule}>
      {!reglaEditandoId && <label><span>Código de referencia</span><input required maxLength="60" pattern="[A-Za-z0-9._-]+" value={reglaForm.codigo} onChange={(event) => setReglaForm((actual) => ({ ...actual, codigo: event.target.value }))} /></label>}
      {reglaEditandoId && <p className="muted">Código {reglaForm.codigo} (estable)</p>}
      <label><span>Nombre</span><input required maxLength="160" value={reglaForm.nombre} onChange={(event) => setReglaForm((actual) => ({ ...actual, nombre: event.target.value }))} /></label>
      <label><span>Descripción</span><input maxLength="500" value={reglaForm.descripcion} onChange={(event) => setReglaForm((actual) => ({ ...actual, descripcion: event.target.value }))} /></label>
      <label><span>Módulo de origen</span><select required value={reglaForm.modulo_origen} onChange={(event) => setReglaForm((actual) => ({ ...actual, modulo_origen: event.target.value }))}>{[['ventas', 'Ventas'], ['compras', 'Compras'], ['importaciones', 'Importaciones'], ['inventario', 'Inventario'], ['fabricacion', 'Fabricación'], ['tesoreria', 'Tesorería'], ['manual', 'Manual']].map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
      <label><span>Evento de referencia</span><input required maxLength="100" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" placeholder="ejemplo.documento.confirmado" value={reglaForm.evento_origen} onChange={(event) => setReglaForm((actual) => ({ ...actual, evento_origen: event.target.value }))} /></label>
      <label><span>Cuenta de debe</span><select required value={reglaForm.cuenta_debe_id} onChange={(event) => setReglaForm((actual) => ({ ...actual, cuenta_debe_id: event.target.value }))}><option value="">Selecciona cuenta activa</option>{activeAccounts.map((account) => <option key={account.id} value={account.id}>{account.codigo} · {account.nombre}</option>)}</select></label>
      <label><span>Cuenta de haber</span><select required value={reglaForm.cuenta_haber_id} onChange={(event) => setReglaForm((actual) => ({ ...actual, cuenta_haber_id: event.target.value }))}><option value="">Selecciona cuenta activa</option>{activeAccounts.map((account) => <option key={account.id} value={account.id}>{account.codigo} · {account.nombre}</option>)}</select></label>
      <button type="submit" className="primary-button" disabled={saving === 'regla-integracion' || activeAccounts.length < 2}>{saving === 'regla-integracion' ? 'Guardando…' : reglaEditandoId ? 'Guardar cambios' : 'Guardar para revisión'}</button>
      {reglaEditandoId && <button type="button" className="secondary-button" onClick={() => { setReglaEditandoId(null); setReglaForm({ codigo: '', nombre: '', descripcion: '', modulo_origen: 'ventas', evento_origen: '', cuenta_debe_id: '', cuenta_haber_id: '' }); }}>Cancelar edición</button>}
      {activeAccounts.length < 2 && <span className="muted">Se necesitan dos cuentas activas distintas de esta empresa.</span>}
    </form>}
    {loading ? <div className="table-loading" role="status">Cargando reglas…</div> : integrationRules.length === 0 ? <div className="empty-state"><strong>Sin reglas preliminares</strong><p>Configura una referencia solo cuando sus cuentas y evento puedan revisarse.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Reglas de integración contable preliminares de la empresa</caption><thead><tr><th>Código</th><th>Origen</th><th>Debe</th><th>Haber</th><th>Revisión</th>{canManageIntegrationRules && <th>Acciones</th>}</tr></thead><tbody>{integrationRules.map((rule) => <tr key={rule.id}><td>{rule.codigo}<br />{rule.nombre}</td><td>{rule.modulo_origen} · {rule.evento_origen}</td><td>{rule.cuenta_debe.codigo} · {rule.cuenta_debe.nombre}</td><td>{rule.cuenta_haber.codigo} · {rule.cuenta_haber.nombre}</td><td>Pendiente profesional</td>{canManageIntegrationRules && <td><div className="accounting-cost-center-actions"><button type="button" className="action-link" onClick={() => editIntegrationRule(rule)}>Editar borrador</button><button type="button" className="action-link" onClick={() => void openRuleSimulation(rule)}>Simular</button></div></td>}</tr>)}</tbody></table></div>}
    {simulacionRegla && <section className="accounting-drafts-section" aria-labelledby="accounting-simulation-title">
      <header className="accounting-section-heading"><div><h3 id="accounting-simulation-title">Simulación hipotética · {simulacionRegla.codigo}</h3><p>Regla actualizada: {simulacionRegla.actualizada_en || 'sin fecha de edición'} · Las cuentas se validan de nuevo en la empresa activa.</p></div><button type="button" className="secondary-button" onClick={() => { setSimulacionRegla(null); setSimulacionResultado(null); setSimulacionError(''); }}>Cerrar simulación</button></header>
      <div className="inline-info" role="note">Datos ficticios. El resultado es preliminar, no oficial y no contabilizable. No crea vouchers, asientos, saldos ni modifica documentos o estados contables.</div>
      <form className="accounting-inline-form" onSubmit={createRuleSimulation}>
        <label><span>Fecha supuesta</span><input type="date" required value={simulacionForm.fecha_supuesto} onChange={(event) => changeSimulationField('fecha_supuesto', event.target.value)} /></label>
        <label><span>Moneda del supuesto</span><input required maxLength="3" pattern="[A-Z]{3}" value={simulacionForm.codigo_moneda} onChange={(event) => changeSimulationField('codigo_moneda', event.target.value.toUpperCase())} /></label>
        <label><span>Importe hipotético</span><input type="text" inputMode="decimal" required pattern="[0-9]{1,16}(\.[0-9]{1,2})?" value={simulacionForm.importe_referencia} onChange={(event) => changeSimulationField('importe_referencia', event.target.value)} /></label>
        <label><span>Descripción ficticia</span><input maxLength="255" value={simulacionForm.descripcion_hipotetica} onChange={(event) => changeSimulationField('descripcion_hipotetica', event.target.value)} /></label>
        <button type="submit" className="primary-button" disabled={simulacionCargando}>{simulacionCargando ? 'Simulando…' : 'Guardar snapshot hipotético'}</button>
        <button type="button" className="secondary-button" onClick={() => { setSimulacionClave(''); setSimulacionResultado(null); setSimulacionError(''); }}>Nueva clave de simulación</button>
      </form>
      {simulacionError && <ApiError error={simulacionError} />}
      {simulacionCargando && <div className="table-loading" role="status">Procesando la simulación hipotética…</div>}
      {simulacionResultado && <div className="inline-info" role="status">Snapshot {simulacionResultado.id}, versión {simulacionResultado.version}. Debe {simulacionResultado.lineas?.[0]?.debe} {simulacionResultado.codigo_moneda}; haber {simulacionResultado.lineas?.[1]?.haber} {simulacionResultado.codigo_moneda}. No oficial · no contabilizable.</div>}
      {collectionFrom(simulacionesResult, 'data').length > 0 && <div className="table-scroll"><table><caption className="sr-only">Snapshots de simulación hipotética de la regla seleccionada</caption><thead><tr><th>Versión</th><th>Fecha supuesta</th><th>Importe</th><th>Huella de regla</th><th>Estado</th><th>Seleccionar</th></tr></thead><tbody>{collectionFrom(simulacionesResult, 'data').map((simulacion) => {
        const seleccionado = simulacionesSeleccionadas.some((item) => item.id === Number(simulacion.id));
        return <tr key={simulacion.id}><td>{simulacion.version}</td><td>{simulacion.fecha_supuesto}</td><td>{simulacion.importe_referencia} {simulacion.codigo_moneda}</td><td><code>{simulacion.hash_regla?.slice(0, 12)}</code></td><td>No oficial · no contabilizable</td><td><label className="accounting-simulation-check"><input type="checkbox" aria-label={`${seleccionado ? 'Retirar' : 'Incluir'} snapshot ${simulacion.id} en libro simulado`} checked={seleccionado} disabled={!seleccionado && simulacionesSeleccionadas.length >= 100} onChange={() => toggleBookSimulation(simulacion)} /><span>{seleccionado ? 'Incluido' : 'Incluir'}</span></label></td></tr>;
      })}</tbody></table></div>}
    </section>}
    <section className="accounting-drafts-section accounting-simulated-book" aria-labelledby="accounting-simulated-book-title">
      <header className="accounting-section-heading"><div><h3 id="accounting-simulated-book-title">Libro diario, mayor y balanza simulados</h3><p>La consulta utiliza exclusivamente snapshots hipotéticos que selecciones arriba.</p></div></header>
      <div className="inline-info" role="note"><strong>SIMULACIÓN · NO OFICIAL.</strong> No es libro legal, no publica asientos, no genera saldos de apertura ni habilita contabilización definitiva.</div>
      {simulacionesSeleccionadas.length === 0 ? <div className="empty-state"><strong>Sin snapshots seleccionados</strong><p>Abre una regla, carga su historial y marca uno o más snapshots para formar el escenario de consulta.</p></div> : <>
        <p className="muted" aria-live="polite">{simulacionesSeleccionadas.length} snapshot{simulacionesSeleccionadas.length === 1 ? '' : 's'} seleccionado{simulacionesSeleccionadas.length === 1 ? '' : 's'}.</p>
        <form className="accounting-inline-form" onSubmit={consultarLibroSimulado}>
          <label><span>Informe simulado</span><select value={tipoLibroSimulado} onChange={(event) => { setTipoLibroSimulado(event.target.value); setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: null, error: '' }); }}><option value="diario">Libro diario simulado</option><option value="mayor">Mayor de una cuenta simulado</option><option value="balanza">Balanza simulada</option></select></label>
          {tipoLibroSimulado === 'mayor' && <label><span>Cuenta incluida en snapshots</span><select required value={cuentaLibroSimuladoId} onChange={(event) => { setCuentaLibroSimuladoId(event.target.value); setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: null, error: '' }); }}><option value="">Selecciona cuenta</option>{cuentasLibroSimulado.map((account) => <option key={account.id} value={account.id}>{account.codigo} · {account.nombre}</option>)}</select></label>}
          <button type="submit" className="primary-button" disabled={libroSimuladoCargando || !simulacionesSeleccionadas.length || (tipoLibroSimulado === 'mayor' && !cuentasLibroSimulado.some((account) => String(account.id) === cuentaLibroSimuladoId))}>{libroSimuladoCargando ? 'Consultando…' : 'Consultar libro simulado'}</button>
          <button type="button" className="secondary-button" onClick={() => { setSeleccionLibroSimulado({ empresaId: empresaSimulacionId, items: [] }); setEstadoLibroSimulado({ empresaId: empresaSimulacionId, resultado: null, error: '' }); }}>Quitar snapshots seleccionados</button>
        </form>
        {libroSimuladoError && <ApiError error={libroSimuladoError} retry={() => void consultarLibroSimulado()} />}
        {libroSimuladoCargando && <div className="table-loading" role="status">Consultando snapshots seleccionados…</div>}
        {libroSimulado && <div className="accounting-simulated-book-results" aria-live="polite">
          <p className="inline-info" role="note">{libroSimulado.advertencia}</p>
          {libroSimulado.totales_por_moneda?.map((total) => <p className="accounting-simulated-book-total" key={total.codigo_moneda}><strong>{total.codigo_moneda}</strong> · Debe {total.debe} · Haber {total.haber} · {total.balanceado ? 'Balanceado para los snapshots seleccionados' : 'Descuadrado'}</p>)}
          {tipoLibroSimulado === 'balanza' ? <div className="table-scroll"><table><caption className="sr-only">Balanza contable simulada por cuenta y moneda; no oficial</caption><thead><tr><th>Código</th><th>Cuenta</th><th>Moneda</th><th>Debe</th><th>Haber</th><th>Movimiento neto debe menos haber</th></tr></thead><tbody>{libroSimulado.balanza_por_cuenta_y_moneda?.map((line) => <tr key={`${line.codigo_moneda}-${line.cuenta_contable_id}`}><td>{line.cuenta_codigo}</td><td>{line.cuenta_nombre}</td><td>{line.codigo_moneda}</td><td>{line.debe}</td><td>{line.haber}</td><td>{line.movimiento_neto_debe_menos_haber}</td></tr>)}</tbody></table></div> : <div className="table-scroll"><table><caption className="sr-only">{tipoLibroSimulado === 'mayor' ? 'Movimientos hipotéticos de mayor por cuenta' : 'Líneas del diario hipotético'}, no oficial</caption><thead><tr><th>Fecha supuesta</th><th>Snapshot / regla</th><th>Cuenta</th><th>Moneda</th><th>Debe</th><th>Haber</th><th>Descripción ficticia</th></tr></thead><tbody>{libroSimulado.lineas?.map((line) => <tr key={`${line.simulacion_id}-${line.linea}`}><td>{line.fecha_supuesto}</td><td>{line.simulacion_id} · {line.regla_codigo} v{line.version_simulacion}</td><td>{line.cuenta_codigo} · {line.cuenta_nombre}</td><td>{line.codigo_moneda}</td><td>{line.debe}</td><td>{line.haber}</td><td>{line.descripcion_hipotetica || '—'}</td></tr>)}</tbody></table></div>}
        </div>}
      </>}
    </section>
  </section>;

  return <section className="content-page accounting-preliminary-page" aria-labelledby="accounting-preliminary-title">
    <header className="page-heading"><div><span className="eyebrow">CONTABILIDAD · PRELIMINAR</span><h1 id="accounting-preliminary-title">Preparación contable</h1><p>Cuentas manuales, periodos de trabajo y comprobantes en borrador para {company?.nombre_comercial || company?.razon_social || 'la empresa activa'}.</p></div><button type="button" className="icon-button refresh-button" aria-label="Actualizar contabilidad" onClick={load} disabled={loading}>↻</button></header>
    <div className="inline-info" role="note">Los comprobantes permanecen en borrador. No se publican, no contabilizan y no cambian inventario, cuentas por cobrar ni cuentas por pagar.</div>
    <ApiError error={error} retry={load} />
    {formError && <ApiError error={formError} />}

    <nav className="accounting-section-nav" aria-label="Accesos de contabilidad preliminar">
      {canSeeAccounts && <button type="button" onClick={() => enfocarSeccion('accounting-accounts-title')}>Cuentas</button>}
      {canSeeCostCenters && <button type="button" onClick={() => enfocarSeccion('accounting-cost-centers-title')}>Centros de costo</button>}
      {canSeePeriods && <button type="button" onClick={() => enfocarSeccion('accounting-periods-title')}>Periodos</button>}
      {canSeeDrafts && <button type="button" onClick={() => enfocarSeccion('accounting-drafts-title')}>Comprobantes</button>}
      {canSeeDrafts && <button type="button" onClick={() => enfocarSeccion('accounting-balance-title')}>Balanza</button>}
      {(canSeeAccounts || canManageAccounts) && (canSeeDrafts || canManageAccounts) && <button type="button" onClick={() => enfocarSeccion('financial-presentation-title')}>Presentación</button>}
      {canSeeIntegrationRules && <button type="button" onClick={() => enfocarSeccion('accounting-rules-title')}>Reglas</button>}
    </nav>

    <div className="accounting-preliminary-grid">
      {canSeeAccounts && <section className="table-card" aria-labelledby="accounting-accounts-title">
        <header className="accounting-section-heading"><div><h2 id="accounting-accounts-title" tabIndex="-1">Cuentas manuales</h2><p>No contienen un mapeo PCGE verificado.</p></div></header>
        {canManageAccounts && <form className="accounting-inline-form" onSubmit={saveAccount}>
          <label><span>Código</span><input required maxLength="50" value={cuentaForm.codigo} onChange={(event) => setCuentaForm((actual) => ({ ...actual, codigo: event.target.value }))} /></label>
          <label><span>Nombre</span><input required maxLength="160" value={cuentaForm.nombre} onChange={(event) => setCuentaForm((actual) => ({ ...actual, nombre: event.target.value }))} /></label>
          <label><span>Descripción</span><input maxLength="2000" value={cuentaForm.descripcion} onChange={(event) => setCuentaForm((actual) => ({ ...actual, descripcion: event.target.value }))} /></label>
          <button type="submit" className="primary-button" disabled={saving === 'cuenta'}>{saving === 'cuenta' ? 'Guardando…' : 'Crear cuenta'}</button>
        </form>}
        {loading ? <div className="table-loading" role="status">Cargando cuentas…</div> : accounts.length === 0 ? <div className="empty-state"><strong>Sin cuentas manuales</strong><p>Agrega códigos internos autorizados por tu responsable contable.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Cuentas contables manuales de la empresa</caption><thead><tr><th>Código</th><th>Nombre</th><th>Estado</th></tr></thead><tbody>{accounts.map((account) => <tr key={account.id}><td>{account.codigo}</td><td>{account.nombre}</td><td>{account.activo ? 'Activa' : 'Inactiva'}</td></tr>)}</tbody></table></div>}
      </section>}

      {canSeeCostCenters && <section className="table-card" aria-labelledby="accounting-cost-centers-title">
        <header className="accounting-section-heading"><div><h2 id="accounting-cost-centers-title" tabIndex="-1">Centros de costo</h2><p>Clasificación preliminar por empresa; no activa ni determina asientos.</p></div></header>
        {canManageCostCenters && <form className="accounting-inline-form accounting-cost-center-form" onSubmit={saveCostCenter}>
          {!centroEditandoId && <label><span>Código</span><input required maxLength="50" pattern="[A-Za-z0-9._-]+" value={centroForm.codigo} onChange={(event) => setCentroForm((actual) => ({ ...actual, codigo: event.target.value }))} /></label>}
          {centroEditandoId && <p className="muted">Código estable {costCenters.find((center) => Number(center.id) === Number(centroEditandoId))?.codigo}</p>}
          <label><span>Nombre</span><input required maxLength="160" value={centroForm.nombre} onChange={(event) => setCentroForm((actual) => ({ ...actual, nombre: event.target.value }))} /></label>
          <label><span>Descripción</span><input maxLength="2000" value={centroForm.descripcion} onChange={(event) => setCentroForm((actual) => ({ ...actual, descripcion: event.target.value }))} /></label>
          <button type="submit" className="primary-button" disabled={saving === 'centro-costo' || !centroForm.nombre.trim()}>{saving === 'centro-costo' ? 'Guardando…' : centroEditandoId ? 'Guardar cambios' : 'Crear centro'}</button>
          {centroEditandoId && <button type="button" className="secondary-button" onClick={() => { setCentroEditandoId(null); setCentroForm({ codigo: '', nombre: '', descripcion: '' }); }}>Cancelar edición</button>}
        </form>}
        {loading ? <div className="table-loading" role="status">Cargando centros de costo…</div> : costCenters.length === 0 ? <div className="empty-state"><strong>Sin centros de costo</strong><p>La asignación es opcional y se conserva como referencia en cada línea preliminar.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Centros de costo preliminares de la empresa activa</caption><thead><tr><th>Código</th><th>Nombre</th><th>Estado</th>{canManageCostCenters && <th>Acciones</th>}</tr></thead><tbody>{costCenters.map((center) => <tr key={center.id}><td>{center.codigo}</td><td>{center.nombre}</td><td>{center.activo ? 'Activo' : 'Inactivo'}</td>{canManageCostCenters && <td><div className="accounting-cost-center-actions"><button type="button" className="action-link" onClick={() => { setCentroEditandoId(Number(center.id)); setCentroForm({ codigo: center.codigo, nombre: center.nombre, descripcion: center.descripcion || '' }); }}>Editar</button><button type="button" className="action-link" disabled={saving.startsWith('centro-costo-')} onClick={() => void toggleCostCenter(center)}>{saving === `centro-costo-${center.id}` ? 'Guardando…' : center.activo ? 'Inactivar' : 'Activar'}</button></div></td>}</tr>)}</tbody></table></div>}
      </section>}

      {canSeePeriods && <section className="table-card" aria-labelledby="accounting-periods-title">
        <header className="accounting-section-heading"><div><h2 id="accounting-periods-title" tabIndex="-1">Periodos mensuales</h2><p>Un periodo cerrado bloquea nuevos borradores y cambios.</p></div></header>
        {canManagePeriods && <form className="accounting-inline-form" onSubmit={savePeriod}>
          <label><span>Año</span><input type="number" min="1900" max="2200" required value={periodForm.anio} onChange={(event) => setPeriodForm((actual) => ({ ...actual, anio: event.target.value }))} /></label>
          <label><span>Mes</span><select required value={periodForm.mes} onChange={(event) => setPeriodForm((actual) => ({ ...actual, mes: event.target.value }))}>{Array.from({ length: 12 }, (_, index) => <option key={index + 1} value={index + 1}>{String(index + 1).padStart(2, '0')}</option>)}</select></label>
          <button type="submit" className="primary-button" disabled={saving === 'periodo'}>{saving === 'periodo' ? 'Guardando…' : 'Crear periodo'}</button>
        </form>}
        {loading ? <div className="table-loading" role="status">Cargando periodos…</div> : periods.length === 0 ? <div className="empty-state"><strong>Sin periodos contables</strong><p>Crea un periodo para preparar borradores.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Periodos contables mensuales de la empresa</caption><thead><tr><th>Periodo</th><th>Desde</th><th>Hasta</th><th>Estado</th>{(canManagePeriods || periods.some((period) => Number(period.reaperturas_count) > 0)) && <th>Acciones</th>}</tr></thead><tbody>{periods.map((period) => <tr key={period.id}><td>{period.anio}-{String(period.mes).padStart(2, '0')}</td><td>{period.fecha_inicio}</td><td>{period.fecha_fin}</td><td>{period.estado}</td>{(canManagePeriods || Number(period.reaperturas_count) > 0) && <td>{period.estado === 'cerrado' && canManagePeriods && <button type="button" className="action-link" disabled={saving.startsWith('reabrir-periodo-')} onClick={() => beginPeriodReopen(period)}>Reabrir {period.anio}-{String(period.mes).padStart(2, '0')}</button>}{Number(period.reaperturas_count) > 0 && <button type="button" className="action-link" aria-expanded={Number(periodReopenHistory?.periodoId) === Number(period.id)} disabled={periodHistoryLoading} onClick={() => void showPeriodReopenHistory(period)}>{periodHistoryLoading && Number(periodReopenHistory?.periodoId) === Number(period.id) ? 'Cargando historial…' : `Historial de reaperturas (${period.reaperturas_count})`}</button>}</td>}</tr>)}</tbody></table></div>}
        {periodReopenForm && <form className="accounting-inline-form" aria-label="Reapertura de periodo preliminar" onSubmit={savePeriodReopen}>
          <label><span>Motivo de reapertura del periodo {periods.find((period) => Number(period.id) === periodReopenForm.periodoId)?.anio}-{String(periods.find((period) => Number(period.id) === periodReopenForm.periodoId)?.mes ?? '').padStart(2, '0')}</span><textarea required minLength="3" maxLength="500" rows="2" value={periodReopenForm.motivo} onChange={(event) => setPeriodReopenForm((actual) => ({ ...actual, motivo: event.target.value }))} /></label>
          <button type="button" className="secondary-button" onClick={() => setPeriodReopenForm(null)} disabled={saving === `reabrir-periodo-${periodReopenForm.periodoId}`}>Cancelar</button>
          <button type="submit" className="primary-button" disabled={saving === `reabrir-periodo-${periodReopenForm.periodoId}` || periodReopenForm.motivo.trim().length < 3}>{saving === `reabrir-periodo-${periodReopenForm.periodoId}` ? 'Reabriendo…' : 'Confirmar reapertura preliminar'}</button>
        </form>}
        {periodReopenHistory && <section className="accounting-drafts-section" aria-labelledby="period-reopen-history-title">
          <header className="accounting-section-heading"><div><h3 id="period-reopen-history-title">Historial de reaperturas · {periods.find((period) => Number(period.id) === periodReopenHistory.periodoId)?.anio}-{String(periods.find((period) => Number(period.id) === periodReopenHistory.periodoId)?.mes ?? '').padStart(2, '0')}</h3><p>Eventos inmutables de periodos preliminares; no son asientos contables.</p></div></header>
          {collectionFrom(periodReopenHistory.result, 'reaperturas').length === 0 ? <p className="muted">Sin eventos de reapertura.</p> : <div className="table-scroll"><table><caption className="sr-only">Historial de reaperturas preliminares</caption><thead><tr><th>Fecha</th><th>Usuario</th><th>Motivo</th></tr></thead><tbody>{collectionFrom(periodReopenHistory.result, 'reaperturas').map((item) => <tr key={item.id}><td>{item.created_at}</td><td>{item.usuario?.name || 'Usuario no disponible'}</td><td>{item.motivo}</td></tr>)}</tbody></table></div>}
        </section>}
      </section>}
    </div>

    {canSeeDrafts && <section className="table-card accounting-drafts-section" aria-labelledby="accounting-drafts-title">
      <header className="accounting-section-heading"><div><h2 id="accounting-drafts-title" tabIndex="-1">Comprobantes preliminares</h2><p>El descuadre se muestra, no genera un asiento definitivo.</p></div></header>
      {(canCreateDrafts || borradorEditandoId !== null) && <form className="accounting-draft-form" aria-labelledby="accounting-draft-form-title" onSubmit={saveDraft}>
        <h3 id="accounting-draft-form-title">{borradorEditandoId ? `Editar borrador ${borradorEditandoId}` : 'Nuevo comprobante preliminar'}</h3>
        <div className="accounting-draft-fields">
          <label><span>Periodo abierto</span><select required disabled={borradorEditandoId !== null} value={borradorForm.periodo_contable_id} onChange={(event) => setBorradorForm((actual) => ({ ...actual, periodo_contable_id: event.target.value }))}><option value="">Selecciona periodo</option>{openPeriods.map((period) => <option key={period.id} value={period.id}>{period.anio}-{String(period.mes).padStart(2, '0')}</option>)}</select></label>
          <label><span>Fecha</span><input type="date" required value={borradorForm.fecha} onChange={(event) => setBorradorForm((actual) => ({ ...actual, fecha: event.target.value }))} /></label>
          <label><span>Moneda del borrador</span><input required pattern="[A-Z]{3}" maxLength="3" value={borradorForm.codigo_moneda} onChange={(event) => setBorradorForm((actual) => ({ ...actual, codigo_moneda: event.target.value.toUpperCase() }))} /></label>
          <label><span>Glosa</span><input required minLength="3" maxLength="2000" value={borradorForm.glosa} onChange={(event) => setBorradorForm((actual) => ({ ...actual, glosa: event.target.value }))} /></label>
        </div>
        <div className="table-scroll"><table><caption className="sr-only">Líneas del comprobante preliminar</caption><thead><tr><th>Cuenta</th>{canSeeCostCenters && <th>Centro de costo</th>}<th>Glosa</th><th>Lado</th><th>Importe</th><th>Acción</th></tr></thead><tbody>{borradorForm.lineas.map((line, index) => <tr key={index}>
          <td><select required aria-label={`Cuenta de línea ${index + 1}`} value={line.cuenta_contable_id} onChange={(event) => changeLine(index, 'cuenta_contable_id', event.target.value)}><option value="">Selecciona cuenta</option>{activeAccounts.map((account) => <option key={account.id} value={account.id}>{account.codigo} · {account.nombre}</option>)}</select></td>
          {canSeeCostCenters && <td><select aria-label={`Centro de costo de línea ${index + 1}`} value={line.centro_costo_id} onChange={(event) => changeLine(index, 'centro_costo_id', event.target.value)}><option value="">Sin centro</option>{activeCostCenters.map((center) => <option key={center.id} value={center.id}>{center.codigo} · {center.nombre}</option>)}</select></td>}
          <td><input aria-label={`Glosa de línea ${index + 1}`} maxLength="255" value={line.glosa} onChange={(event) => changeLine(index, 'glosa', event.target.value)} /></td>
          <td><select aria-label={`Lado de línea ${index + 1}`} value={line.lado} onChange={(event) => changeLine(index, 'lado', event.target.value)}><option value="debe">Debe</option><option value="haber">Haber</option></select></td>
          <td><input aria-label={`Importe de línea ${index + 1}`} required inputMode="decimal" pattern="\d{1,14}(\.\d{1,2})?" value={line.importe} onChange={(event) => changeLine(index, 'importe', event.target.value)} /></td>
          <td><button type="button" className="action-link danger-link" aria-label={`Quitar línea ${index + 1}`} disabled={borradorForm.lineas.length <= 2} onClick={() => setBorradorForm((actual) => ({ ...actual, lineas: actual.lineas.filter((_, position) => position !== index) }))}>Quitar</button></td>
        </tr>)}</tbody></table></div>
        <div className="accounting-draft-totals" aria-live="polite" aria-label="Totales preliminares del comprobante">
          <div><span>Debe preliminar</span><strong>{centimosVisibles(totalBorradorCentimos.debe)} {borradorForm.codigo_moneda}</strong></div>
          <div><span>Haber preliminar</span><strong>{centimosVisibles(totalBorradorCentimos.haber)} {borradorForm.codigo_moneda}</strong></div>
          <div className={totalBorradorCentimos.debe === totalBorradorCentimos.haber ? 'is-balanced' : 'is-unbalanced'}><span>Diferencia</span><strong>{centimosVisibles(totalBorradorCentimos.debe >= totalBorradorCentimos.haber ? totalBorradorCentimos.debe - totalBorradorCentimos.haber : totalBorradorCentimos.haber - totalBorradorCentimos.debe)} {borradorForm.codigo_moneda}</strong></div>
          <small>Resumen local del borrador; el servidor valida los importes y no se genera un asiento definitivo.</small>
        </div>
        <div className="accounting-draft-actions"><button type="button" className="secondary-button" onClick={() => setBorradorForm((actual) => ({ ...actual, lineas: [...actual.lineas, { ...LINEA_VACIA }] }))}>Añadir línea</button>{borradorEditandoId !== null && <button type="button" className="secondary-button" onClick={resetDraftForm} disabled={saving !== ''}>Cancelar edición</button>}<button type="submit" className="primary-button" disabled={saving === 'borrador' || !openPeriods.some((periodo) => Number(periodo.id) === Number(borradorForm.periodo_contable_id)) || !activeAccounts.length}>{saving === 'borrador' ? 'Guardando…' : borradorEditandoId ? 'Guardar cambios' : 'Guardar borrador'}</button></div>
      </form>}
      {cancelacionBorrador && <form className="accounting-inline-form" aria-label={`Cancelar borrador ${cancelacionBorrador.id}`} onSubmit={cancelDraft}>
        <label><span>Motivo para cancelar el borrador {cancelacionBorrador.id}</span><textarea required minLength="3" maxLength="500" rows="2" value={cancelacionBorrador.motivo} onChange={(event) => setCancelacionBorrador((actual) => ({ ...actual, motivo: event.target.value }))} /></label>
        <p className="inline-info" role="note">La cancelación conserva el comprobante y sus líneas para consulta. No crea ni elimina asientos definitivos.</p>
        <button type="button" className="secondary-button" onClick={() => setCancelacionBorrador(null)} disabled={saving === `cancelar-borrador-${cancelacionBorrador.id}`}>Volver</button>
        <button type="submit" className="primary-button" disabled={saving === `cancelar-borrador-${cancelacionBorrador.id}` || cancelacionBorrador.motivo.trim().length < 3}>{saving === `cancelar-borrador-${cancelacionBorrador.id}` ? 'Cancelando…' : 'Confirmar cancelación'}</button>
      </form>}
      {loading ? <div className="table-loading" role="status">Cargando borradores…</div> : drafts.length === 0 ? <div className="empty-state"><strong>Sin comprobantes preliminares</strong><p>Los borradores no crean saldos ni movimientos oficiales.</p></div> : <div className="table-scroll"><table><caption className="sr-only">Comprobantes contables preliminares</caption><thead><tr><th>Fecha</th><th>Periodo</th><th>Glosa</th><th>Moneda</th><th>Debe</th><th>Haber</th><th>Descuadre</th><th>Estado y auditoría</th>{(canEditDrafts || canCancelDrafts) && <th>Acciones</th>}</tr></thead><tbody>{drafts.map((draft) => <tr key={draft.id}><td>{draft.fecha}</td><td>{draft.periodo?.anio}-{String(draft.periodo?.mes ?? '').padStart(2, '0')}</td><td>{draft.glosa}</td><td>{draft.codigo_moneda}</td><td>{draft.total_debe ?? '—'}</td><td>{draft.total_haber ?? '—'}</td><td>{draft.descuadre ?? '—'}</td><td>{draft.estado}{draft.cancelacion && <small>Motivo: {draft.cancelacion.motivo}{draft.cancelacion.usuario?.nombre ? ` · ${draft.cancelacion.usuario.nombre}` : ''}</small>}</td>{(canEditDrafts || canCancelDrafts) && <td><div className="accounting-cost-center-actions">{canEditDrafts && draft.estado === 'borrador' && draft.periodo?.estado === 'abierto' && <button type="button" className="action-link" aria-label={`Editar borrador ${draft.id}`} disabled={saving.startsWith('cargando-borrador-')} onClick={() => void beginEditDraft(draft)}>Editar</button>}{canCancelDrafts && draft.estado === 'borrador' && draft.periodo?.estado === 'abierto' && <button type="button" className="action-link danger-link" aria-label={`Cancelar borrador ${draft.id}`} disabled={saving.startsWith('cancelar-borrador-')} onClick={() => beginCancelDraft(draft)}>Cancelar</button>}</div></td>}</tr>)}</tbody></table></div>}
      {pagination?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de comprobantes preliminares"><button type="button" className="secondary-button" disabled={loading || pagina <= 1} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button><span aria-live="polite">Página {pagination.current_page} de {pagination.last_page}</span><button type="button" className="secondary-button" disabled={loading || pagina >= pagination.last_page} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></div>}
    </section>}
    {balanceSection}
    {(canSeeAccounts || canManageAccounts) && (canSeeDrafts || canManageAccounts) && <PresentacionFinancieraPreliminarPanel
      token={token}
      periods={periods}
      canView={canSeeDrafts}
      canManage={canManageAccounts}
      canExport={canExport && canSeeDrafts}
      onNotice={onNotice}
    />}
    {integrationRulesSection}
  </section>;
}
