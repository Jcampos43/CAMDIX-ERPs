import { useEffect, useMemo, useRef, useState } from 'react';
import { apiRequest } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import './politica-contable.css';

const BASES = [
  ['valor', 'Valor'],
  ['cantidad', 'Cantidad'],
  ['peso', 'Peso'],
  ['volumen', 'Volumen'],
];

const CONCEPTOS = [
  ['flete', 'Flete'],
  ['seguro', 'Seguro'],
  ['derechos_arancelarios', 'Derechos arancelarios'],
  ['tributo_recuperable', 'Tributo recuperable'],
  ['tributo_no_recuperable', 'Tributo no recuperable'],
  ['manipulacion', 'Manipulación'],
  ['almacenamiento', 'Almacenamiento'],
  ['administrativo', 'Administrativo'],
  ['financiero', 'Financiero'],
  ['venta', 'Venta'],
  ['diferencia_cambio', 'Diferencia de cambio'],
  ['otro', 'Otro costo'],
];

const initialLines = () => [{ referencia: '', base_valor: '', base_cantidad: '', base_peso: '', base_volumen: '' }];
const initialCosts = (currency) => [{
  tipo: 'flete', importe: '', moneda: currency || 'PEN', tipo_cambio: '', fecha_reconocimiento: new Date().toISOString().slice(0, 10),
  base_distribucion: '', directamente_atribuible: true, necesario_para_proceso_siguiente: false,
}];
const initialProduction = () => ({
  unidades_procesadas: '', unidades_buenas: '', capacidad_normal_unidades: '', mano_obra_directa_importe: '0',
  indirectos_variables_importe: '0', indirectos_fijos_incurridos_importe: '0', merma_normal_importe: '0',
  merma_anormal_importe: '0', otros_costos_anormales_importe: '0', wip_inicial_importe: '0', wip_final_importe: '0',
  costo_estandar_unitario_importe: '',
});

const initialProductionPolicy = () => ({
  metodo_costeo: 'absorcion',
  indirectos_fijos: 'capacidad_normal',
  merma_normal: 'distribuir_en_produccion_conforme',
  merma_anormal: 'excluir_del_costo_de_inventario',
  wip: 'costos_reales_por_etapa_documentada',
  variaciones: 'revision_manual_sin_ajuste_automatico',
});

const initialImportPolicy = () => ({
  base_distribucion_por_defecto: 'valor',
  bases_distribucion_disponibles: ['valor', 'cantidad', 'peso', 'volumen'],
  tributo_no_recuperable: 'incluir_si_directamente_atribuible',
  costos_directamente_atribuibles: ['flete', 'seguro', 'derechos_arancelarios', 'manipulacion'],
  almacenamiento_necesario_proceso: false,
  otros_costos: 'requiere_evidencia_de_atribucion_directa',
});

function cambiarFila(filas, setFilas, indice, campo, valor) {
  setFilas((actuales) => actuales.map((fila, i) => (i === indice ? { ...fila, [campo]: valor } : fila)));
}

function cuerpoDeLineas(lineas) {
  return lineas.map((linea) => Object.fromEntries(
    Object.entries(linea).filter(([, valor]) => valor !== '' && valor !== undefined),
  ));
}

export default function PoliticaContablePage({ token, company, permissions, readOnly = false, onNotice }) {
  const [politica, setPolitica] = useState(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [policyError, setPolicyError] = useState('');
  const [importPolicy, setImportPolicy] = useState(initialImportPolicy);
  const [productionPolicy, setProductionPolicy] = useState(initialProductionPolicy);
  const [lineas, setLineas] = useState(initialLines);
  const [costos, setCostos] = useState(() => initialCosts(company.codigo_moneda));
  const [importBusy, setImportBusy] = useState(false);
  const [importBusyCompanyId, setImportBusyCompanyId] = useState(null);
  const [importResult, setImportResult] = useState(null);
  const [importResultCompanyId, setImportResultCompanyId] = useState(null);
  const [importError, setImportError] = useState('');
  const [importErrorCompanyId, setImportErrorCompanyId] = useState(null);
  const [importShipmentsCompanyId, setImportShipmentsCompanyId] = useState(null);
  const [selectedImportShipment, setSelectedImportShipment] = useState('');
  const [selectedOrder, setSelectedOrder] = useState('');
  const [selectedOrderCompanyId, setSelectedOrderCompanyId] = useState(null);
  const [production, setProduction] = useState(initialProduction);
  const [productionBusy, setProductionBusy] = useState(false);
  const [productionBusyCompanyId, setProductionBusyCompanyId] = useState(null);
  const [productionResult, setProductionResult] = useState(null);
  const [productionResultCompanyId, setProductionResultCompanyId] = useState(null);
  const [productionError, setProductionError] = useState('');
  const [productionErrorCompanyId, setProductionErrorCompanyId] = useState(null);
  const vistaImportacionRequestRef = useRef(0);
  const vistaProduccionRequestRef = useRef(0);

  const canManage = !readOnly && permissions?.includes('configuracion.gestionar');
  const canPreviewImport = !readOnly && permissions?.includes('compras.ver') && permissions?.includes('compras.facturas.ver');
  const canPreviewImportFromShipment = canPreviewImport && permissions?.includes('compras.importaciones.ver');
  const selectedImportShipmentForCompany = importShipmentsCompanyId === company.id ? selectedImportShipment : '';
  const importResultForCompany = importResultCompanyId === company.id ? importResult : null;
  const importErrorForCompany = importErrorCompanyId === company.id ? importError : '';
  const canPreviewProduction = !readOnly && permissions?.includes('fabricacion.ordenes.ver') && permissions?.includes('fabricacion.ordenes.costos.ver');
  const selectedOrderForCompany = selectedOrderCompanyId === company.id ? selectedOrder : '';
  const importBusyForCompany = importBusy && importBusyCompanyId === company.id;
  const productionBusyForCompany = productionBusy && productionBusyCompanyId === company.id;
  const productionResultForCompany = productionResultCompanyId === company.id ? productionResult : null;
  const productionErrorForCompany = productionErrorCompanyId === company.id ? productionError : '';
  const configuration = politica?.configuracion;
  const accountMap = useMemo(() => configuration?.marco?.mapeo_cuentas ?? [], [configuration]);

  useEffect(() => {
    const controller = new AbortController();
    apiRequest('/configuracion/politica-contable', { token, signal: controller.signal })
      .then((payload) => {
        const value = payload?.politica_contable ?? null;
        setPolitica(value);
        setImportPolicy({ ...initialImportPolicy(), ...value?.configuracion?.importaciones });
        setProductionPolicy({ ...initialProductionPolicy(), ...value?.configuracion?.produccion });
      })
      .catch((requestError) => {
        if (!controller.signal.aborted) setPolicyError(requestError.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [token, company.id]);

  useEffect(() => {
    return () => {
      vistaImportacionRequestRef.current += 1;
      vistaProduccionRequestRef.current += 1;
    };
  }, []);

  async function guardarPolitica(event) {
    event.preventDefault();
    setSaving(true);
    setPolicyError('');
    try {
      const payload = await apiRequest('/configuracion/politica-contable', {
        token,
        method: 'PUT',
        body: { configuracion: {
          importaciones: {
            ...importPolicy,
          },
          produccion: productionPolicy,
        } },
      });
      setPolitica(payload?.politica_contable ?? null);
      onNotice?.({ type: 'success', text: payload?.message ?? 'Nueva versión de borrador guardada.' });
    } catch (requestError) {
      setPolicyError(requestError.message);
    } finally {
      setSaving(false);
    }
  }

  async function previsualizarImportacion(event) {
    event.preventDefault();
    const empresaId = company.id;
    const solicitud = ++vistaImportacionRequestRef.current;
    setImportBusy(true);
    setImportBusyCompanyId(empresaId);
    setImportError('');
    setImportErrorCompanyId(null);
    setImportResultCompanyId(null);
    setImportResult(null);
    try {
      const conceptos = cuerpoDeLineas(costos).map((costo) => selectedImportShipmentForCompany
        ? { ...costo, base_distribucion: costo.base_distribucion || 'cantidad' }
        : costo);
      const body = {
        ...(!selectedImportShipmentForCompany ? { lineas_destino: cuerpoDeLineas(lineas) } : {}),
        conceptos_costos: conceptos,
      };
      const endpoint = selectedImportShipmentForCompany
        ? `/compras/embarques/${selectedImportShipmentForCompany}/costos-importacion/previsualizar`
        : '/compras/costos-importacion/previsualizar';
      const payload = await apiRequest(endpoint, { token, method: 'POST', body });
      if (solicitud !== vistaImportacionRequestRef.current) return;
      setImportResult(payload?.previsualizacion ?? null);
      setImportResultCompanyId(empresaId);
    } catch (requestError) {
      if (solicitud !== vistaImportacionRequestRef.current) return;
      setImportError(requestError.message);
      setImportErrorCompanyId(empresaId);
    } finally {
      if (solicitud === vistaImportacionRequestRef.current) {
        setImportBusy(false);
      }
    }
  }

  async function previsualizarProduccion(event) {
    event.preventDefault();
    const empresaId = company.id;
    const solicitud = ++vistaProduccionRequestRef.current;
    setProductionBusy(true);
    setProductionBusyCompanyId(empresaId);
    setProductionError('');
    setProductionErrorCompanyId(null);
    setProductionResult(null);
    try {
      const payload = await apiRequest(`/fabricacion/ordenes/${selectedOrderForCompany}/costos-preliminares`, {
        token,
        method: 'POST',
        body: Object.fromEntries(Object.entries(production).filter(([, value]) => value !== '')),
      });
      if (solicitud !== vistaProduccionRequestRef.current) return;
      setProductionResult(payload?.previsualizacion ?? null);
      setProductionResultCompanyId(empresaId);
    } catch (requestError) {
      if (solicitud !== vistaProduccionRequestRef.current) return;
      setProductionError(requestError.message);
      setProductionErrorCompanyId(empresaId);
    } finally {
      if (solicitud === vistaProduccionRequestRef.current) {
        setProductionBusy(false);
      }
    }
  }

  return <section className="content-page accounting-policy-page">
    <div className="page-heading">
      <div><span className="eyebrow">ADMINISTRACIÓN · PROPUESTA EN BORRADOR</span><h1>Política contable</h1><p>Configuración versionada y cálculos preliminares de esta empresa.</p></div>
    </div>

    <div className="accounting-policy-alert" role="status">
      <strong>Contabilización definitiva deshabilitada</strong>
      <span>Esta propuesta y sus cálculos no crean asientos, WIP persistido, cuentas por pagar ni movimientos de inventario. Requiere revisión y aprobación contable.</span>
    </div>

    {policyError && <div className="form-error" role="alert"><p>{policyError}</p><button type="button" className="secondary-button" onClick={() => window.location.reload()}>Reintentar</button></div>}
    {loading ? <div className="table-loading" role="status">Cargando política de la empresa…</div> : !policyError && <>
      <section className="accounting-policy-card" aria-labelledby="accounting-policy-summary-title">
        <header><div><span className="eyebrow">MARCO DE REFERENCIA</span><h2 id="accounting-policy-summary-title">Borrador v{politica?.version ?? '—'}</h2></div><span className="badge badge-neutral">{politica?.estado ?? 'borrador'}</span></header>
        <div className="accounting-policy-grid">
          <div><span>NIIF considerada</span><strong>{configuration?.marco?.niif_version ?? '2026'}</strong></div>
          <div><span>PCGE objetivo</span><strong>2026 · vigencia obligatoria 2028</strong></div>
          <div><span>Moneda funcional</span><strong>{configuration?.moneda_funcional?.codigo ?? 'Pendiente de validación'}</strong></div>
          <div><span>Mapeo de cuentas</span><strong>{accountMap.length ? 'Pendiente de revisión' : 'No configurado'}</strong></div>
          <div><span>Costeo de inventario</span><strong>Promedio ponderado móvil</strong></div>
          <div><span>Costeo de producción propuesto</span><strong>Absorción con costos reales documentados</strong></div>
        </div>
        <p className="accounting-policy-note">La fecha de aplicación PCGE y la moneda base operativa no determinan automáticamente la moneda funcional ni autorizan asientos. No se muestran códigos de cuenta sin verificar el catálogo oficial completo.</p>
      </section>

      <section className="accounting-policy-card" aria-labelledby="accounting-policy-edit-title">
        <header><div><span className="eyebrow">CONFIGURACIÓN EMPRESARIAL</span><h2 id="accounting-policy-edit-title">Costos de importación y producción</h2></div></header>
        <form className="accounting-policy-form" onSubmit={guardarPolitica}>
          <fieldset className="accounting-repeatable-fieldset accounting-import-policy-grid"><legend>Escenario preliminar de costos de importación</legend>
            <label><span>Base de distribución predeterminada</span><select value={importPolicy.base_distribucion_por_defecto} onChange={(event) => setImportPolicy((actual) => ({ ...actual, base_distribucion_por_defecto: event.target.value }))} disabled={!canManage || saving}>{BASES.filter(([key]) => importPolicy.bases_distribucion_disponibles.includes(key)).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
            <fieldset className="accounting-policy-choice-list"><legend>Bases habilitadas</legend>{BASES.map(([key, label]) => <label className="accounting-policy-checkbox" key={key}><input type="checkbox" checked={importPolicy.bases_distribucion_disponibles.includes(key)} disabled={!canManage || saving || (importPolicy.bases_distribucion_disponibles.length === 1 && importPolicy.bases_distribucion_disponibles.includes(key))} onChange={(event) => setImportPolicy((actual) => {
              const bases = event.target.checked ? [...actual.bases_distribucion_disponibles, key] : actual.bases_distribucion_disponibles.filter((base) => base !== key);
              return { ...actual, bases_distribucion_disponibles: bases, base_distribucion_por_defecto: bases.includes(actual.base_distribucion_por_defecto) ? actual.base_distribucion_por_defecto : bases[0] };
            })} /><span>{label}</span></label>)}</fieldset>
            <label><span>Tributo no recuperable (escenario)</span><select value={importPolicy.tributo_no_recuperable} onChange={(event) => setImportPolicy((actual) => ({ ...actual, tributo_no_recuperable: event.target.value }))} disabled={!canManage || saving}><option value="incluir_si_directamente_atribuible">Incluir si es directamente atribuible</option><option value="excluir_solo_analisis">Excluir, solo análisis</option></select></label>
            <fieldset className="accounting-policy-choice-list"><legend>Conceptos directos permitidos</legend>{CONCEPTOS.filter(([key]) => ['flete', 'seguro', 'derechos_arancelarios', 'manipulacion'].includes(key)).map(([key, label]) => <label className="accounting-policy-checkbox" key={key}><input type="checkbox" checked={importPolicy.costos_directamente_atribuibles.includes(key)} disabled={!canManage || saving} onChange={(event) => setImportPolicy((actual) => ({ ...actual, costos_directamente_atribuibles: event.target.checked ? [...actual.costos_directamente_atribuibles, key] : actual.costos_directamente_atribuibles.filter((concepto) => concepto !== key) }))} /><span>{label}</span></label>)}</fieldset>
            <label><span>Otros costos (escenario)</span><select value={importPolicy.otros_costos} onChange={(event) => setImportPolicy((actual) => ({ ...actual, otros_costos: event.target.value }))} disabled={!canManage || saving}><option value="requiere_evidencia_de_atribucion_directa">Exigir evidencia directa</option><option value="excluir_solo_analisis">Excluir, solo análisis</option></select></label>
            <label className="accounting-policy-checkbox"><input type="checkbox" checked={importPolicy.almacenamiento_necesario_proceso} onChange={(event) => setImportPolicy((actual) => ({ ...actual, almacenamiento_necesario_proceso: event.target.checked }))} disabled={!canManage || saving} /><span>Permitir almacenamiento necesario para la siguiente etapa, con evidencia</span></label>
          </fieldset>
          <p>El tributo recuperable siempre se excluye. Se conserva el tipo de cambio histórico de cada operación. Las variantes de tributo no recuperable, costos directos y otros cargos son escenarios de análisis, no reglas contables adoptadas.</p>
          <fieldset className="accounting-repeatable-fieldset accounting-production-policy-grid"><legend>Escenario preliminar de producción</legend>
            <label><span>Método de escenario</span><select value={productionPolicy.metodo_costeo} onChange={(event) => setProductionPolicy((actual) => ({ ...actual, metodo_costeo: event.target.value }))} disabled={!canManage || saving}><option value="absorcion">Absorción propuesta</option><option value="variable_solo_analisis">Variable, solo análisis</option></select></label>
            <label><span>Indirectos fijos</span><select value={productionPolicy.indirectos_fijos} onChange={(event) => setProductionPolicy((actual) => ({ ...actual, indirectos_fijos: event.target.value }))} disabled={!canManage || saving}><option value="capacidad_normal">Capacidad normal</option><option value="actividad_real_solo_analisis">Actividad real, solo análisis</option></select></label>
            <label><span>Merma normal</span><select value={productionPolicy.merma_normal} onChange={(event) => setProductionPolicy((actual) => ({ ...actual, merma_normal: event.target.value }))} disabled={!canManage || saving}><option value="distribuir_en_produccion_conforme">Distribuir en producción conforme</option><option value="excluir_solo_analisis">Excluir, solo análisis</option></select></label>
            <label><span>Merma anormal</span><select value={productionPolicy.merma_anormal} onChange={(event) => setProductionPolicy((actual) => ({ ...actual, merma_anormal: event.target.value }))} disabled={!canManage || saving}><option value="excluir_del_costo_de_inventario">Excluir del costo inventariable</option><option value="separar_para_revision">Separar para revisión</option></select></label>
            <label><span>WIP</span><select value={productionPolicy.wip} onChange={(event) => {
              const wip = event.target.value;
              setProductionPolicy((actual) => ({ ...actual, wip }));
              if (wip === 'sin_wip_declarado') setProduction((actual) => ({ ...actual, wip_inicial_importe: '0', wip_final_importe: '0' }));
            }} disabled={!canManage || saving}><option value="costos_reales_por_etapa_documentada">Importes por etapa documentada</option><option value="sin_wip_declarado">Sin WIP declarado</option></select></label>
            <label><span>Variaciones</span><select value={productionPolicy.variaciones} onChange={(event) => setProductionPolicy((actual) => ({ ...actual, variaciones: event.target.value }))} disabled={!canManage || saving}><option value="revision_manual_sin_ajuste_automatico">Revisión manual, sin ajuste</option><option value="comparacion_estandar_solo_analisis">Comparar estándar, solo análisis</option></select></label>
          </fieldset>
          <p>Las alternativas marcadas “solo análisis” no son una política aprobada ni pueden cambiar inventario o contabilizarse.</p>
          {canManage ? <button className="primary-button" type="submit" disabled={saving}>{saving ? 'Guardando…' : 'Guardar nueva versión en borrador'}</button> : <p className="accounting-policy-readonly">Tu rol no puede editar la configuración contable de esta empresa.</p>}
        </form>
      </section>

      {canPreviewImport && <section className="accounting-policy-card" aria-labelledby="import-preview-title">
        <header><div><span className="eyebrow">SIMULACIÓN · SIN REGISTRO</span><h2 id="import-preview-title">Previsualizar costos de importación</h2></div><span className="policy-chip">Moneda base: {company.codigo_moneda}</span></header>
        <p className="accounting-policy-note">Ingresa bases de asignación de las líneas y cargos reales del expediente. Esta pantalla no guarda compras ni actualiza existencias.</p>
        <form className="accounting-preview-form" onSubmit={previsualizarImportacion}>
          {canPreviewImportFromShipment && <label><span>Fuente verificable de recepción (opcional)</span><SelectorRemoto
            key={company.id}
            id="fuente-recepcion-importacion"
            token={token}
            endpoint="/compras/embarques"
            collectionKey="seguimientos_importacion"
            optionLabel="referencia_transporte"
            label="Fuente de recepción para la vista previa de importación"
            emptyLabel="Simulación manual sin fuente vinculada"
            value={selectedImportShipmentForCompany}
            contextKey={company.id}
            optionDisabled={(embarque) => !embarque.cantidad_recepciones}
            optional
            onChange={(value) => {
              vistaImportacionRequestRef.current += 1;
              setSelectedImportShipment(value);
              setImportShipmentsCompanyId(company.id);
              setImportBusy(false);
              setImportResult(null);
              setImportResultCompanyId(null);
              setImportError('');
              setImportErrorCompanyId(null);
              if (value) setCostos((actuales) => actuales.map((costo) => ({ ...costo, base_distribucion: 'cantidad' })));
            }} /></label>}
          {selectedImportShipmentForCompany && <p className="accounting-policy-note">Las líneas y cantidades provienen de recepciones vinculadas a este embarque. Solo se distribuye por cantidad cuando todas las líneas usan la misma unidad; peso, volumen y valor requieren datos de origen verificados. Esta vista sigue siendo preliminar.</p>}
          {!selectedImportShipmentForCompany && <fieldset className="accounting-repeatable-fieldset"><legend>Líneas de destino</legend>
            {lineas.map((linea, index) => <div className="accounting-line-row" key={`linea-${index}`}>
              <label><span>Referencia</span><input value={linea.referencia} onChange={(event) => cambiarFila(lineas, setLineas, index, 'referencia', event.target.value)} maxLength={80} required /></label>
              {BASES.map(([key, label]) => <label key={key}><span>Base: {label}</span><input inputMode="decimal" value={linea[`base_${key}`]} onChange={(event) => cambiarFila(lineas, setLineas, index, `base_${key}`, event.target.value)} placeholder="0" /></label>)}
              {lineas.length > 1 && <button className="secondary-button accounting-remove-button" type="button" onClick={() => setLineas((actuales) => actuales.filter((_, i) => i !== index))} aria-label={`Retirar línea ${index + 1}`}>Retirar</button>}
            </div>)}
            <button className="secondary-button" type="button" onClick={() => setLineas((actuales) => [...actuales, { referencia: '', base_valor: '', base_cantidad: '', base_peso: '', base_volumen: '' }])}>Añadir línea de destino</button>
          </fieldset>
          }
          <fieldset className="accounting-repeatable-fieldset"><legend>Cargos y tipo de cambio</legend>
            {costos.map((costo, index) => <div className="accounting-cost-row" key={`costo-${index}`}>
              <label><span>Concepto</span><select value={costo.tipo} onChange={(event) => cambiarFila(costos, setCostos, index, 'tipo', event.target.value)}>{CONCEPTOS.map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
              <label><span>Importe</span><input inputMode="decimal" value={costo.importe} onChange={(event) => cambiarFila(costos, setCostos, index, 'importe', event.target.value)} required /></label>
              <label><span>Moneda</span><input value={costo.moneda} onChange={(event) => cambiarFila(costos, setCostos, index, 'moneda', event.target.value.toUpperCase())} maxLength={3} required /></label>
              <label><span>Tipo de cambio histórico</span><input inputMode="decimal" value={costo.tipo_cambio} onChange={(event) => cambiarFila(costos, setCostos, index, 'tipo_cambio', event.target.value)} placeholder={company.codigo_moneda} /></label>
              <label><span>Fecha de reconocimiento</span><input type="date" value={costo.fecha_reconocimiento} onChange={(event) => cambiarFila(costos, setCostos, index, 'fecha_reconocimiento', event.target.value)} required /></label>
              <label><span>Base</span><select value={costo.base_distribucion} onChange={(event) => cambiarFila(costos, setCostos, index, 'base_distribucion', event.target.value)} disabled={Boolean(selectedImportShipmentForCompany)}>{selectedImportShipmentForCompany ? <option value="cantidad">Cantidad · recepción verificada</option> : <><option value="">Predeterminada ({importPolicy.base_distribucion_por_defecto})</option>{BASES.filter(([key]) => importPolicy.bases_distribucion_disponibles.includes(key)).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</>}</select></label>
              <label className="accounting-policy-checkbox"><input type="checkbox" checked={costo.directamente_atribuible} onChange={(event) => cambiarFila(costos, setCostos, index, 'directamente_atribuible', event.target.checked)} /><span>Directamente atribuible</span></label>
              {costo.tipo === 'almacenamiento' && <label className="accounting-policy-checkbox"><input type="checkbox" checked={costo.necesario_para_proceso_siguiente} onChange={(event) => cambiarFila(costos, setCostos, index, 'necesario_para_proceso_siguiente', event.target.checked)} /><span>Necesario antes de siguiente etapa</span></label>}
              {costos.length > 1 && <button className="secondary-button accounting-remove-button" type="button" onClick={() => setCostos((actuales) => actuales.filter((_, i) => i !== index))} aria-label={`Retirar costo ${index + 1}`}>Retirar</button>}
            </div>)}
            <button className="secondary-button" type="button" onClick={() => setCostos((actuales) => [...actuales, ...initialCosts(company.codigo_moneda)])}>Añadir cargo</button>
          </fieldset>
          {importErrorForCompany && <div className="form-error" role="alert">{importErrorForCompany}</div>}
          <button className="primary-button" type="submit" disabled={importBusyForCompany}>{importBusyForCompany ? 'Calculando…' : 'Calcular vista previa'}</button>
        </form>
        {importResultForCompany && <ResultadoImportacion resultado={importResultForCompany} />}
      </section>}

      {canPreviewProduction && <section className="accounting-policy-card" aria-labelledby="production-preview-title">
        <header><div><span className="eyebrow">SIMULACIÓN · SIN LIQUIDACIÓN</span><h2 id="production-preview-title">Previsualizar producción parcial</h2></div></header>
        <p className="accounting-policy-note">La mano de obra, los indirectos, capacidad y WIP son entradas declaradas. Los materiales provienen del snapshot operativo de la orden seleccionada.</p>
        <form className="accounting-preview-form" onSubmit={previsualizarProduccion}>
          <label><span>Orden de producción</span><SelectorRemoto
            key={company.id}
            id="orden-produccion-preview"
            token={token}
            endpoint="/fabricacion/ordenes"
            collectionKey="ordenes"
            optionLabel={(orden) => `${orden.codigo} · ${orden.producto?.nombre ?? orden.producto_nombre_snapshot ?? orden.estado}`}
            label="Orden de producción"
            emptyLabel="Seleccionar orden de producción"
            value={selectedOrderForCompany}
            contextKey={company.id}
            required
            onChange={(value) => {
              vistaProduccionRequestRef.current += 1;
              setSelectedOrder(value);
              setSelectedOrderCompanyId(company.id);
              setProductionBusy(false);
              setProductionResult(null);
              setProductionResultCompanyId(null);
              setProductionError('');
              setProductionErrorCompanyId(null);
            }}
          /></label>
          <div className="accounting-line-row accounting-production-grid">
            {[
              ['unidades_procesadas', 'Unidades procesadas'], ['unidades_buenas', 'Unidades conformes'], ['capacidad_normal_unidades', 'Capacidad normal'],
              ['mano_obra_directa_importe', 'Mano de obra directa'], ['indirectos_variables_importe', 'Indirectos variables'], ['indirectos_fijos_incurridos_importe', 'Indirectos fijos incurridos'],
              ['merma_normal_importe', 'Merma normal (importe)'], ['merma_anormal_importe', 'Merma anormal (importe)'], ['otros_costos_anormales_importe', 'Otros costos anormales'],
              ['wip_inicial_importe', 'WIP inicial declarado'], ['wip_final_importe', 'WIP final declarado'],
            ].map(([key, label]) => <label key={key}><span>{label}</span><input inputMode="decimal" value={production[key]} onChange={(event) => setProduction((current) => ({ ...current, [key]: event.target.value }))} disabled={productionPolicy.wip === 'sin_wip_declarado' && key.startsWith('wip_')} required={!key.endsWith('_importe')} /></label>)}
            {productionPolicy.variaciones === 'comparacion_estandar_solo_analisis' && <label><span>Costo estándar unitario declarado</span><input inputMode="decimal" value={production.costo_estandar_unitario_importe} onChange={(event) => setProduction((current) => ({ ...current, costo_estandar_unitario_importe: event.target.value }))} required /></label>}
          </div>
          {productionErrorForCompany && <div className="form-error" role="alert">{productionErrorForCompany}<button className="text-button" type="button" onClick={() => { setProductionError(''); setProductionErrorCompanyId(null); }}>Cerrar</button></div>}
          <button className="primary-button" type="submit" disabled={productionBusyForCompany || !selectedOrderForCompany}>{productionBusyForCompany ? 'Calculando…' : 'Calcular vista previa'}</button>
        </form>
        {productionResultForCompany && <ResultadoProduccion resultado={productionResultForCompany} />}
      </section>}
    </>}
  </section>;
}

function ResultadoImportacion({ resultado }) {
  return <div className="accounting-result" aria-live="polite">
    <h3>Resultado · {resultado.estado.replaceAll('_', ' ')}</h3>
    <p><strong>Total preliminar capitalizable:</strong> {resultado.total_capitalizable_preliminar} {resultado.moneda_base}</p>
    <div className="table-scroll"><table><caption className="sr-only">Distribución preliminar por línea de destino</caption><thead><tr><th>Referencia</th><th>Costo asignado</th></tr></thead><tbody>{resultado.lineas_destino.map((linea) => <tr key={linea.referencia}><td>{linea.referencia}</td><td>{linea.importe_costos_asignado_preliminar}</td></tr>)}</tbody></table></div>
    {resultado.costos_excluidos.length > 0 && <ul className="accounting-excluded-list">{resultado.costos_excluidos.map((item, index) => <li key={`${item.tipo}-${index}`}>{item.tipo}: {item.importe_moneda_base} {resultado.moneda_base} · {item.motivo.replaceAll('_', ' ')}</li>)}</ul>}
    <p className="accounting-policy-note">{resultado.advertencia}</p>
  </div>;
}

function ResultadoProduccion({ resultado }) {
  const datos = resultado.costos;
  return <div className="accounting-result" aria-live="polite">
    <h3>Resultado preliminar · {resultado.orden.codigo}</h3>
    <div className="accounting-policy-grid">
      <div><span>Costo elegible</span><strong>{datos.costo_elegible_preliminar} {resultado.moneda}</strong></div>
      <div><span>Costo terminado</span><strong>{datos.costo_produccion_terminada_preliminar} {resultado.moneda}</strong></div>
      <div><span>WIP final declarado</span><strong>{datos.wip_final_declarado} {resultado.moneda}</strong></div>
      <div><span>Costo unitario</span><strong>{datos.costo_unitario_terminado_preliminar ?? 'No disponible'} {datos.costo_unitario_terminado_preliminar ? resultado.moneda : ''}</strong></div>
      <div><span>Fijo asignado</span><strong>{datos.indirectos_fijos_asignados_por_capacidad_normal} {resultado.moneda}</strong></div>
      <div><span>Fijo no asignado</span><strong>{datos.indirectos_fijos_no_asignados} {resultado.moneda}</strong></div>
    </div>
    {datos.variacion_sin_ajuste && <p className="accounting-policy-note">Comparación declarada: diferencia {datos.variacion_sin_ajuste.diferencia_vs_costo_terminado_preliminar} {resultado.moneda}. No se registra ajuste.</p>}
    {resultado.politica?.revision_manual_merma_anormal_requerida && <p className="accounting-policy-note">La merma anormal queda separada para revisión manual.</p>}
    <p className="accounting-policy-note">{resultado.advertencia}</p>
  </div>;
}
