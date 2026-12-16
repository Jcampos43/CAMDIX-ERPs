import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import { BANK_STATEMENT_CSV_MAX_BYTES, parseBankStatementCsv } from './bankStatementCsv.js';
import { fechaISOEnZona } from './fechasEmpresa.js';

const hoy = (zonaHoraria) => fechaISOEnZona(new Date(), zonaHoraria);

const nuevoIdempotencyKey = () => globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
const centimos = (valor) => {
  const texto = String(valor ?? '').trim();
  if (!/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/.test(texto)) return null;
  const [entero, decimal = ''] = texto.split('.');
  return BigInt(entero) * 100n + BigInt(decimal.padEnd(2, '0'));
};
const decimal = (valor) => (valor === null || valor === undefined || valor === '' ? '0.00' : String(valor));
const lineasDe = (extracto) => extracto?.lineas ?? extracto?.lineas_bancarias ?? [];
const conciliacionDe = (linea) => linea?.conciliacion_actual ?? linea?.conciliacion_bancaria ?? linea?.conciliacion ?? null;
const lineaConciliada = (linea) => Boolean(conciliacionDe(linea) || linea?.movimiento_tesoreria_id || linea?.conciliado_at);
const fechaMovimiento = (movimiento) => String(movimiento?.fecha ?? movimiento?.fecha_operacion ?? '').slice(0, 10);
const importeMovimiento = (movimiento) => movimiento?.importe ?? movimiento?.importe_operacion ?? movimiento?.importe_cuenta ?? null;
const formatoCsv = 'fecha,referencia,descripcion,sentido,importe';
const sentidoMovimiento = (movimiento) => {
  const sentido = movimiento?.sentido ?? movimiento?.direccion ?? movimiento?.tipo_movimiento;
  if (sentido === 'ingreso' || sentido === 'egreso') return sentido;
  return movimiento?.tipo === 'ingreso' || movimiento?.tipo === 'egreso' ? movimiento.tipo : '';
};

function coincidenciaExacta(linea, movimiento, extracto) {
  const esperado = centimos(linea.importe);
  const encontrado = centimos(importeMovimiento(movimiento));
  const cuentaMovimiento = movimiento?.cuenta_bancaria_id;
  const cuentaExtracto = extracto?.cuenta_bancaria_id;
  const monedaExtracto = extracto?.cuenta_bancaria?.moneda ?? extracto?.moneda;

  return esperado !== null
    && encontrado === esperado
    && sentidoMovimiento(movimiento) === linea.sentido
    && (cuentaMovimiento === undefined || Number(cuentaMovimiento) === Number(cuentaExtracto))
    && (!monedaExtracto || !movimiento?.moneda || monedaExtracto === movimiento.moneda);
}

function saldoFinalEsperado(saldoInicial, lineas) {
  const inicial = centimos(saldoInicial);
  if (inicial === null) return null;
  return lineas.reduce((saldo, linea) => {
    const importe = centimos(linea.importe);
    if (saldo === null || importe === null) return null;
    return saldo + (linea.sentido === 'ingreso' ? importe : -importe);
  }, inicial);
}

function fechaDentroDeRango(fecha, desde, hasta) {
  return Boolean(fecha && desde && hasta && fecha >= desde && fecha <= hasta);
}

export function ConciliacionBancariaPage({ token, company }) {
  const [extractos, setExtractos] = useState([]);
  const [paginacion, setPaginacion] = useState(null);
  const [cuentas, setCuentas] = useState([]);
  const [extractoActual, setExtractoActual] = useState(null);
  const [crearVisible, setCrearVisible] = useState(false);
  const [lineaCandidatos, setLineaCandidatos] = useState(null);
  const [candidatos, setCandidatos] = useState([]);
  const [paginacionCandidatos, setPaginacionCandidatos] = useState(null);
  const [cargandoCandidatos, setCargandoCandidatos] = useState(false);
  const [lineaDesconciliar, setLineaDesconciliar] = useState(null);
  const [motivo, setMotivo] = useState('');
  const [valores, setValores] = useState(() => valoresIniciales());
  const [archivoCsv, setArchivoCsv] = useState('');
  const [cargando, setCargando] = useState(true);
  const [cargandoCuentas, setCargandoCuentas] = useState(true);
  const [ocupado, setOcupado] = useState(false);
  const [error, setError] = useState('');
  const [aviso, setAviso] = useState('');
  const idempotencyKey = useRef('');
  const huellaPayload = useRef('');
  const clavesAcciones = useRef(new Map());
  const solicitudes = useRef({ extractos: 0, cuentas: 0, detalle: 0, candidatos: 0 });

  function claveDeAccion(tipo, lineaId, payload) {
    const llave = `${tipo}:${extractoActual?.id}:${lineaId}`;
    const huella = JSON.stringify(payload);
    const existente = clavesAcciones.current.get(llave);
    if (!existente || existente.huella !== huella) {
      clavesAcciones.current.set(llave, { huella, clave: nuevoIdempotencyKey() });
    }
    return [llave, clavesAcciones.current.get(llave).clave];
  }

  function valoresIniciales() {
    const fecha = hoy(company.zona_horaria);
    return {
      cuenta_bancaria_id: '',
      fecha_desde: fecha,
      fecha_hasta: fecha,
      saldo_inicial: '',
      saldo_final: '',
      lineas: [{ fecha, referencia: '', descripcion: '', sentido: 'ingreso', importe: '' }],
    };
  }

  const cargarExtractos = useCallback(async (pagina = 1) => {
    const solicitudActual = ++solicitudes.current.extractos;
    setCargando(true);
    setError('');
    setExtractos([]);
    setPaginacion(null);
    try {
      const respuesta = await apiRequest(`/conciliaciones-bancarias/extractos?por_pagina=25&page=${pagina}`, { token });
      if (solicitudActual !== solicitudes.current.extractos) return;
      setExtractos(collectionFrom(respuesta, 'extractos_bancarios'));
      setPaginacion(paginationFrom(respuesta, 'extractos_bancarios'));
    } catch (solicitudError) {
      if (solicitudActual !== solicitudes.current.extractos) return;
      setError(solicitudError.message);
      setExtractos([]);
      setPaginacion(null);
    } finally {
      if (solicitudActual === solicitudes.current.extractos) setCargando(false);
    }
  }, [token]);

  const cargarCuentas = useCallback(async () => {
    const solicitudActual = ++solicitudes.current.cuentas;
    setCargandoCuentas(true);
    setCuentas([]);
    try {
      const respuesta = await apiRequest('/cuentas-bancarias?activo=1&por_pagina=100', { token });
      if (solicitudActual !== solicitudes.current.cuentas) return;
      setCuentas(collectionFrom(respuesta, 'cuentas_bancarias'));
    } catch (solicitudError) {
      if (solicitudActual !== solicitudes.current.cuentas) return;
      setError(solicitudError.message);
    } finally {
      if (solicitudActual === solicitudes.current.cuentas) setCargandoCuentas(false);
    }
  }, [token]);

  const cargarDetalle = useCallback(async (id) => {
    const solicitudActual = ++solicitudes.current.detalle;
    solicitudes.current.candidatos += 1;
    setExtractoActual(null);
    setLineaCandidatos(null);
    setCandidatos([]);
    setPaginacionCandidatos(null);
    setCargandoCandidatos(false);
    setLineaDesconciliar(null);
    setError('');
    try {
      const respuesta = await apiRequest(`/conciliaciones-bancarias/extractos/${id}`, { token });
      if (solicitudActual !== solicitudes.current.detalle) return null;
      const extracto = respuesta?.extracto_bancario;
      if (!extracto) throw new Error('La API no devolvió el extracto bancario solicitado.');
      setExtractoActual(extracto);
      return extracto;
    } catch (solicitudError) {
      if (solicitudActual !== solicitudes.current.detalle) return null;
      setError(solicitudError.message);
      return null;
    }
  }, [token]);

  useEffect(() => {
    // Carga la lista y las cuentas bancarias; el estado cambia al resolverse las solicitudes.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    cargarExtractos();
    cargarCuentas();
    const secuencias = solicitudes.current;
    return () => {
      secuencias.extractos += 1;
      secuencias.cuentas += 1;
      secuencias.detalle += 1;
      secuencias.candidatos += 1;
    };
  }, [cargarCuentas, cargarExtractos]);

  const lineas = lineasDe(extractoActual);
  const cerrado = Boolean(extractoActual?.cerrado_at || extractoActual?.estado === 'cerrado');
  const faltanConciliar = lineas.filter((linea) => !lineaConciliada(linea)).length;
  const moneda = extractoActual?.cuenta_bancaria?.moneda ?? extractoActual?.moneda ?? '';
  const resumen = useMemo(() => {
    if (!extractoActual) return null;
    const saldo = saldoFinalEsperado(extractoActual.saldo_inicial, lineasDe(extractoActual));
    const final = centimos(extractoActual.saldo_final);
    return { coincide: saldo !== null && final !== null && saldo === final, esperado: saldo };
  }, [extractoActual]);

  function iniciarCreacion() {
    setValores(valoresIniciales());
    setArchivoCsv('');
    idempotencyKey.current = nuevoIdempotencyKey();
    huellaPayload.current = '';
    setExtractoActual(null);
    setLineaCandidatos(null);
    setCrearVisible(true);
    setAviso('');
    setError('');
  }

  async function importarCsv(event) {
    const selector = event.currentTarget;
    const archivo = selector.files?.[0];
    selector.value = '';
    if (!archivo) return;

    setError('');
    setAviso('');
    if (!archivo.name.toLowerCase().endsWith('.csv')) {
      setError('Selecciona un archivo con extensión .csv.');
      return;
    }
    if (archivo.size > BANK_STATEMENT_CSV_MAX_BYTES) {
      setError('El archivo CSV supera el límite de 1 MB.');
      return;
    }

    try {
      const lineas = parseBankStatementCsv(await archivo.text());
      setValores((actual) => ({ ...actual, lineas }));
      setArchivoCsv(archivo.name);
      setAviso(`Se cargaron ${lineas.length} movimientos desde ${archivo.name}. Revisa las líneas y los saldos antes de registrar.`);
    } catch (errorCsv) {
      setError(`No se pudo cargar el CSV: ${errorCsv.message}`);
    }
  }

  function descargarPlantillaCsv() {
    const archivo = new Blob([`\uFEFF${formatoCsv}\r\n`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(archivo);
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = 'plantilla-extracto-bancario.csv';
    document.body.append(enlace);
    enlace.click();
    enlace.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 0);
  }

  function cambiarLinea(indice, campo, valor) {
    setValores((actual) => ({
      ...actual,
      lineas: actual.lineas.map((linea, posicion) => posicion === indice ? { ...linea, [campo]: valor } : linea),
    }));
  }

  function agregarLinea() {
    setValores((actual) => ({
      ...actual,
      lineas: [...actual.lineas, { fecha: actual.fecha_desde || hoy(company.zona_horaria), referencia: '', descripcion: '', sentido: 'ingreso', importe: '' }],
    }));
  }

  function quitarLinea(indice) {
    setValores((actual) => ({ ...actual, lineas: actual.lineas.filter((_, posicion) => posicion !== indice) }));
  }

  function validarExtracto() {
    if (!valores.cuenta_bancaria_id) return 'Selecciona una cuenta bancaria.';
    if (!valores.fecha_desde || !valores.fecha_hasta || valores.fecha_desde > valores.fecha_hasta) return 'El rango de fechas del extracto no es válido.';
    if (centimos(valores.saldo_inicial) === null || centimos(valores.saldo_final) === null) return 'Ingresa saldos inicial y final válidos, con hasta dos decimales.';
    if (valores.lineas.length === 0) return 'Agrega al menos una línea al extracto.';
    if (valores.lineas.length > 1000) return 'Un extracto admite hasta 1,000 líneas.';
    for (const [indice, linea] of valores.lineas.entries()) {
      if (!fechaDentroDeRango(linea.fecha, valores.fecha_desde, valores.fecha_hasta)) return `La fecha de la línea ${indice + 1} debe estar dentro del rango del extracto.`;
      if (centimos(linea.importe) === null || centimos(linea.importe) <= 0n) return `El importe de la línea ${indice + 1} debe ser positivo y tener hasta dos decimales.`;
      if (!['ingreso', 'egreso'].includes(linea.sentido)) return `El sentido de la línea ${indice + 1} no es válido.`;
      if ((linea.referencia || '').length > 120) return `La referencia de la línea ${indice + 1} supera 120 caracteres.`;
      if ((linea.descripcion || '').length > 250) return `La descripción de la línea ${indice + 1} supera 250 caracteres.`;
    }
    const esperado = saldoFinalEsperado(valores.saldo_inicial, valores.lineas);
    if (esperado !== centimos(valores.saldo_final)) return 'El saldo final no coincide con saldo inicial más ingresos menos egresos.';
    return '';
  }

  async function crearExtracto(event) {
    event.preventDefault();
    const problema = validarExtracto();
    if (problema) {
      setError(problema);
      return;
    }
    setOcupado(true);
    setError('');
    setAviso('');
    try {
      const payload = {
        cuenta_bancaria_id: Number(valores.cuenta_bancaria_id),
        fecha_desde: valores.fecha_desde,
        fecha_hasta: valores.fecha_hasta,
        saldo_inicial: valores.saldo_inicial,
        saldo_final: valores.saldo_final,
        lineas: valores.lineas.map((linea) => ({
          fecha: linea.fecha,
          referencia: linea.referencia || null,
          descripcion: linea.descripcion || null,
          sentido: linea.sentido,
          importe: linea.importe,
        })),
      };
      const huellaActual = JSON.stringify(payload);
      if (huellaPayload.current && huellaPayload.current !== huellaActual) idempotencyKey.current = nuevoIdempotencyKey();
      huellaPayload.current = huellaActual;
      const respuesta = await apiRequest('/conciliaciones-bancarias/extractos', {
        token,
        method: 'POST',
        body: { ...payload, clave_idempotencia: idempotencyKey.current || nuevoIdempotencyKey() },
      });
      const creado = respuesta?.extracto_bancario;
      if (!creado?.id) throw new Error('La API no devolvió el extracto creado.');
      setCrearVisible(false);
      setAviso('Extracto normalizado registrado. Revisa y concilia sus líneas.');
      idempotencyKey.current = '';
      huellaPayload.current = '';
      await cargarExtractos();
      await cargarDetalle(creado.id);
    } catch (solicitudError) {
      setError(solicitudError.message);
    } finally {
      setOcupado(false);
    }
  }

  async function buscarCandidatos(linea, pagina = 1) {
    if (!extractoActual?.id || !linea?.id) return;
    const solicitudActual = ++solicitudes.current.candidatos;
    const extractoId = extractoActual.id;
    setLineaCandidatos(linea.id);
    setCandidatos([]);
    setPaginacionCandidatos(null);
    setCargandoCandidatos(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/conciliaciones-bancarias/extractos/${extractoId}/lineas/${linea.id}/candidatos?por_pagina=50&page=${pagina}`, { token });
      if (solicitudActual !== solicitudes.current.candidatos) return;
      setCandidatos(collectionFrom(respuesta, 'movimientos_tesoreria'));
      setPaginacionCandidatos(paginationFrom(respuesta, 'movimientos_tesoreria'));
    } catch (solicitudError) {
      if (solicitudActual !== solicitudes.current.candidatos) return;
      setError(solicitudError.message);
    } finally {
      if (solicitudActual === solicitudes.current.candidatos) setCargandoCandidatos(false);
    }
  }

  async function conciliar(linea, movimiento) {
    if (!coincidenciaExacta(linea, movimiento, extractoActual)) return;
    const cuerpo = { movimiento_tesoreria_id: Number(movimiento.id) };
    const [llaveIdempotencia, claveIdempotencia] = claveDeAccion('conciliar', linea.id, cuerpo);
    setOcupado(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/conciliaciones-bancarias/extractos/${extractoActual.id}/lineas/${linea.id}/conciliacion`, {
        token,
        method: 'POST',
        body: { ...cuerpo, clave_idempotencia: claveIdempotencia },
      });
      if (!respuesta?.conciliacion_bancaria) throw new Error('La API no confirmó la conciliación.');
      clavesAcciones.current.delete(llaveIdempotencia);
      setAviso('Línea conciliada con el movimiento seleccionado.');
      await cargarDetalle(extractoActual.id);
    } catch (solicitudError) {
      setError(solicitudError.message);
    } finally {
      setOcupado(false);
    }
  }

  async function desconciliar(linea) {
    if (!motivo.trim() || motivo.trim().length < 5) {
      setError('Indica un motivo de al menos cinco caracteres para retirar la conciliación.');
      return;
    }
    const cuerpo = { motivo: motivo.trim() };
    const [llaveIdempotencia, claveIdempotencia] = claveDeAccion('desconciliar', linea.id, cuerpo);
    setOcupado(true);
    setError('');
    try {
      await apiRequest(`/conciliaciones-bancarias/extractos/${extractoActual.id}/lineas/${linea.id}/conciliacion`, {
        token,
        method: 'DELETE',
        body: { ...cuerpo, clave_idempotencia: claveIdempotencia },
      });
      clavesAcciones.current.delete(llaveIdempotencia);
      setLineaDesconciliar(null);
      setMotivo('');
      setAviso('Conciliación retirada con el motivo registrado.');
      await cargarDetalle(extractoActual.id);
    } catch (solicitudError) {
      setError(solicitudError.message);
    } finally {
      setOcupado(false);
    }
  }

  async function cerrarExtracto() {
    if (!extractoActual?.id || cerrado || lineas.length === 0 || faltanConciliar > 0 || !resumen?.coincide) return;
    setOcupado(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/conciliaciones-bancarias/extractos/${extractoActual.id}/cerrar`, { token, method: 'POST' });
      const cerradoPorApi = respuesta?.extracto_bancario;
      if (!cerradoPorApi) throw new Error('La API no devolvió el extracto cerrado.');
      setExtractoActual({ ...extractoActual, ...cerradoPorApi });
      setAviso('Extracto cerrado. Las líneas ya no se pueden cambiar.');
      await cargarExtractos();
    } catch (solicitudError) {
      setError(solicitudError.message);
    } finally {
      setOcupado(false);
    }
  }

  const saldoCalculado = saldoFinalEsperado(valores.saldo_inicial, valores.lineas);
  const saldoIngresado = centimos(valores.saldo_final);
  const totalCoincide = saldoCalculado !== null && saldoIngresado !== null && saldoCalculado === saldoIngresado;

  return <section className="content-page treasury-page bank-reconciliation-page">
    <div className="page-heading"><div><span className="eyebrow">BANCOS Â· CONTROL DE EXTRACTOS</span><h1>Conciliación bancaria</h1><p>Importa líneas normalizadas del estado bancario, vincula cada una con un movimiento exacto y cierra el período revisado.</p></div>
      <div className="treasury-heading-actions">
        {extractoActual && <button className="secondary-button" onClick={() => { solicitudes.current.detalle += 1; solicitudes.current.candidatos += 1; setExtractoActual(null); setLineaCandidatos(null); setCandidatos([]); setPaginacionCandidatos(null); setCargandoCandidatos(false); setAviso(''); setError(''); }}>Volver a extractos</button>}
        {!extractoActual && <button className="primary-button" onClick={iniciarCreacion} disabled={cargandoCuentas || cuentas.length === 0}>Nuevo extracto</button>}
        {extractoActual && <button className="primary-button" onClick={cerrarExtracto} disabled={ocupado || cerrado || lineas.length === 0 || faltanConciliar > 0 || !resumen?.coincide}>Cerrar extracto</button>}
      </div>
    </div>
    {error && <Notice type="error" text={error} />}
    {aviso && <Notice type="success" text={aviso} />}

    {crearVisible && <section className="bank-reconciliation-card" aria-labelledby="new-bank-statement-title">
      <header className="bank-reconciliation-card-header"><div><span className="eyebrow">BANCO Â· CARGA NORMALIZADA</span><h2 id="new-bank-statement-title">Registrar extracto</h2></div><button className="icon-button" aria-label="Cancelar nuevo extracto" onClick={() => setCrearVisible(false)} disabled={ocupado}>Ã—</button></header>
      {cargandoCuentas ? <Loading text="Cargando cuentas bancarias…" /> : cuentas.length === 0 ? <EmptyState title="No hay cuentas disponibles" text="Registra primero una cuenta bancaria activa." /> : <form onSubmit={crearExtracto}>
        <div className="treasury-form-grid bank-reconciliation-fields">
          <Field label="Cuenta bancaria" required><select aria-label="Cuenta bancaria" value={valores.cuenta_bancaria_id} onChange={(event) => setValores({ ...valores, cuenta_bancaria_id: event.target.value })} required><option value="">Selecciona una cuenta</option>{cuentas.filter((cuenta) => cuenta.activo !== false).map((cuenta) => <option key={cuenta.id} value={cuenta.id}>{cuenta.codigo} · {cuenta.nombre} ({cuenta.moneda})</option>)}</select></Field>
          <Field label="Desde" required><input type="date" value={valores.fecha_desde} onChange={(event) => setValores({ ...valores, fecha_desde: event.target.value })} required /></Field>
          <Field label="Hasta" required><input type="date" min={valores.fecha_desde} value={valores.fecha_hasta} onChange={(event) => setValores({ ...valores, fecha_hasta: event.target.value })} required /></Field>
          <Field label="Saldo inicial" required><input inputMode="decimal" aria-label="Saldo inicial" value={valores.saldo_inicial} onChange={(event) => setValores({ ...valores, saldo_inicial: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
          <Field label="Saldo final del banco" required><input inputMode="decimal" aria-label="Saldo final del banco" value={valores.saldo_final} onChange={(event) => setValores({ ...valores, saldo_final: event.target.value })} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
        </div>
        <div className="bank-statement-csv-import">
          <Field label="Cargar archivo CSV"><input type="file" aria-label="Archivo CSV de extracto" accept=".csv,text/csv" onChange={(event) => { void importarCsv(event); }} /></Field>
          <button type="button" className="secondary-button" onClick={descargarPlantillaCsv}>Descargar plantilla CSV</button>
        </div>
        <p id="bank-statement-csv-help" className="bank-statement-csv-help">CSV UTF-8 separado por comas. Encabezados exactos: <code>{formatoCsv}</code>. La fecha usa YYYY-MM-DD; el sentido es ingreso o egreso y el importe usa punto decimal, sin símbolo ni separador de miles. El archivo reemplaza las líneas editables; revisa todo antes de registrar.</p>
        {archivoCsv && <p className="bank-statement-csv-loaded" role="status" aria-live="polite">Archivo cargado: {archivoCsv}. Puedes corregir cada línea antes de guardar.</p>}
        <div className="bank-statement-lines-header"><div><h3>Movimientos del extracto</h3><p>Registra cada importe una sola vez. El saldo final debe coincidir con saldo inicial + ingresos − egresos.</p></div><button type="button" className="secondary-button" onClick={agregarLinea}>Agregar línea</button></div>
        <div className="bank-statement-lines">
          {valores.lineas.map((linea, indice) => <div className="bank-statement-entry" key={indice}>
            <Field label={`Fecha ${indice + 1}`} required><input type="date" aria-label={`Fecha de línea ${indice + 1}`} min={valores.fecha_desde} max={valores.fecha_hasta} value={linea.fecha} onChange={(event) => cambiarLinea(indice, 'fecha', event.target.value)} required /></Field>
            <Field label="Sentido" required><select aria-label={`Sentido de línea ${indice + 1}`} value={linea.sentido} onChange={(event) => cambiarLinea(indice, 'sentido', event.target.value)}><option value="ingreso">Ingreso</option><option value="egreso">Egreso</option></select></Field>
            <Field label="Importe" required><input inputMode="decimal" aria-label={`Importe de línea ${indice + 1}`} value={linea.importe} onChange={(event) => cambiarLinea(indice, 'importe', event.target.value)} required pattern="^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$" /></Field>
            <Field label="Referencia"><input aria-label={`Referencia de línea ${indice + 1}`} maxLength={120} value={linea.referencia} onChange={(event) => cambiarLinea(indice, 'referencia', event.target.value)} /></Field>
            <Field label="Descripción"><input aria-label={`Descripción de línea ${indice + 1}`} maxLength={250} value={linea.descripcion} onChange={(event) => cambiarLinea(indice, 'descripcion', event.target.value)} /></Field>
            <button type="button" className="icon-button bank-statement-remove" aria-label={`Eliminar línea ${indice + 1}`} onClick={() => quitarLinea(indice)} disabled={valores.lineas.length <= 1}>Ã—</button>
          </div>)}
        </div>
        <div className={`bank-statement-balance ${totalCoincide ? 'matches' : 'mismatch'}`} role="status">
          Saldo final calculado: {saldoCalculado === null ? '—' : decimal(`${saldoCalculado / 100n}.${String(saldoCalculado % 100n).padStart(2, '0')}`)}
          {valores.saldo_final && (totalCoincide ? ' · Coincide con el saldo bancario.' : ' · Revisa los saldos y movimientos.')}
        </div>
        <div className="form-actions"><button type="button" className="secondary-button" onClick={() => setCrearVisible(false)} disabled={ocupado}>Cancelar</button><button className="primary-button" disabled={ocupado || cuentas.length === 0}>{ocupado ? 'Guardando extracto…' : 'Registrar extracto'}</button></div>
      </form>}
    </section>}

    {extractoActual ? <section className="bank-reconciliation-card" aria-labelledby="bank-statement-detail-title">
      <header className="bank-reconciliation-card-header"><div><span className="eyebrow">EXTRACTO #{extractoActual.id} Â· {extractoActual.cuenta_bancaria?.nombre ?? cuentas.find((cuenta) => Number(cuenta.id) === Number(extractoActual.cuenta_bancaria_id))?.nombre ?? 'Cuenta bancaria'}</span><h2 id="bank-statement-detail-title">{extractoActual.fecha_desde} al {extractoActual.fecha_hasta}</h2></div><span className={`badge ${cerrado ? 'badge-positive' : 'badge-neutral'}`}>{cerrado ? 'Cerrado' : 'En revisión'}</span></header>
      <div className="treasury-detail-grid bank-statement-summary">
        <Detail label="Saldo inicial" value={`${moneda} ${decimal(extractoActual.saldo_inicial)}`} />
        <Detail label="Saldo final bancario" value={`${moneda} ${decimal(extractoActual.saldo_final)}`} />
        <Detail label="Saldo según líneas" value={resumen?.esperado === null || resumen?.esperado === undefined ? 'No disponible' : `${moneda} ${`${resumen.esperado / 100n}.${String(resumen.esperado % 100n).padStart(2, '0')}`}`} />
        <Detail label="Líneas pendientes" value={`${faltanConciliar} de ${lineas.length}`} />
      </div>
      {lineas.length === 0 ? <EmptyState title="El extracto no contiene líneas" text="No se recibieron movimientos normalizados para este extracto." /> : <div className="table-scroll"><table className="bank-reconciliation-table"><caption className="sr-only">Líneas del extracto bancario #{extractoActual.id}</caption><thead><tr><th>Fecha</th><th>Referencia / descripción</th><th>Sentido</th><th>Importe</th><th>Movimiento ERP</th><th>Estado / acción</th></tr></thead><tbody>{lineas.map((linea) => {
        const conciliacion = conciliacionDe(linea);
        const movimientoAsociado = conciliacion?.movimiento_tesoreria ?? linea.movimiento_tesoreria ?? null;
        const matched = lineaConciliada(linea);
        return <tr key={linea.id}>
          <td>{linea.fecha}</td>
          <td><strong>{linea.referencia || 'Sin referencia'}</strong><small className="treasury-subline">{linea.descripcion || '—'}</small></td>
          <td><span className={`badge ${linea.sentido === 'ingreso' ? 'badge-positive' : 'badge-neutral'}`}>{linea.sentido}</span></td>
          <td>{moneda} {decimal(linea.importe)}</td>
          <td>{movimientoAsociado ? <>#{movimientoAsociado.id ?? conciliacion?.movimiento_tesoreria_id ?? linea.movimiento_tesoreria_id}<small className="treasury-subline">{movimientoAsociado.tipo ?? movimientoAsociado.descripcion ?? 'Movimiento vinculado'}</small></> : 'Sin asociar'}</td>
          <td>{matched ? <div className="bank-reconciliation-actions"><span className="badge badge-positive">Conciliado</span>{!cerrado && <button className="action-link danger-link" aria-label={`Desconciliar línea de extracto ${linea.id}`} onClick={() => { setLineaDesconciliar(linea.id); setMotivo(''); setError(''); }}>Desconciliar</button>}</div>
            : <div className="bank-reconciliation-actions"><span className="badge badge-neutral">Pendiente</span>{!cerrado && <button className="action-link" aria-label={`${lineaCandidatos === linea.id ? 'Actualizar' : 'Buscar'} coincidencias para línea de extracto ${linea.id}`} onClick={() => buscarCandidatos(linea)} disabled={cargandoCandidatos}>{lineaCandidatos === linea.id ? 'Actualizar coincidencias' : 'Buscar coincidencias'}</button>}</div>}
            {lineaDesconciliar === linea.id && <div className="bank-unmatch-form"><Field label="Motivo para retirar la conciliación" required><input aria-label={`Motivo para retirar línea ${linea.id}`} minLength={5} maxLength={500} value={motivo} onChange={(event) => setMotivo(event.target.value)} required /></Field><button className="primary-button danger-button" onClick={() => desconciliar(linea)} disabled={ocupado || motivo.trim().length < 5}>Confirmar desconciliación</button><button className="secondary-button" onClick={() => setLineaDesconciliar(null)} disabled={ocupado}>Cancelar</button></div>}
            {lineaCandidatos === linea.id && !matched && <><CandidateList linea={linea} extracto={extractoActual} candidates={candidatos} pagination={paginacionCandidatos} loading={cargandoCandidatos || ocupado} onPage={(pagina) => buscarCandidatos(linea, pagina)} onChoose={(movimiento) => conciliar(linea, movimiento)} />{error && <p role="alert" aria-live="assertive" aria-atomic="true" className="bank-reconciliation-inline-error">{error}</p>}</>}
          </td>
        </tr>;
      })}</tbody></table></div>}
      <footer className="bank-reconciliation-footer"><span>{resumen?.coincide ? 'El saldo final coincide con los movimientos del extracto.' : 'El saldo final todavía no coincide con el movimiento neto del extracto.'}</span><button className="primary-button" onClick={cerrarExtracto} disabled={ocupado || cerrado || lineas.length === 0 || faltanConciliar > 0 || !resumen?.coincide}>{cerrado ? 'Extracto cerrado' : ocupado ? 'Procesando…' : 'Cerrar extracto'}</button></footer>
    </section> : !crearVisible && <section className="table-card">
      <div className="table-toolbar"><div><strong>{paginacion?.total ?? extractos.length} extractos</strong><small>{cargando ? 'Actualizando…' : 'Importaciones bancarias por cuenta y período'}</small></div><button className="icon-button refresh-button" aria-label="Actualizar extractos" onClick={() => cargarExtractos(paginacion?.current_page ?? 1)} disabled={cargando}>↻</button></div>
      {cargando ? <Loading text="Cargando extractos bancarios…" /> : extractos.length === 0 ? <EmptyState title="No hay extractos" text="Registra el saldo y las líneas de un extracto bancario para iniciar una conciliación." /> : <><div className="table-scroll"><table><caption className="sr-only">Extractos bancarios de la empresa activa</caption><thead><tr><th>Período</th><th>Cuenta bancaria</th><th>Saldos</th><th>Estado</th><th>Registrado</th><th>Acción</th></tr></thead><tbody>{extractos.map((extracto) => <tr key={extracto.id}>
        <td>{extracto.fecha_desde} al {extracto.fecha_hasta}<small className="treasury-subline">#{extracto.id}</small></td>
        <td>{extracto.cuenta_bancaria?.nombre ?? cuentas.find((cuenta) => Number(cuenta.id) === Number(extracto.cuenta_bancaria_id))?.nombre ?? `Cuenta #${extracto.cuenta_bancaria_id}`}<small className="treasury-subline">{extracto.cuenta_bancaria?.moneda ?? extracto.moneda ?? ''}</small></td>
        <td>Inicial {decimal(extracto.saldo_inicial)}<small className="treasury-subline">Final {decimal(extracto.saldo_final)}</small></td>
        <td><span className={`badge ${extracto.estado === 'cerrado' ? 'badge-positive' : 'badge-neutral'}`}>{extracto.estado ?? 'En revisión'}</span></td>
        <td>{extracto.created_at ?? '—'}</td>
        <td><button className="action-link" aria-label={`Revisar extracto ${extracto.fecha_desde} al ${extracto.fecha_hasta}, ID ${extracto.id}`} onClick={() => cargarDetalle(extracto.id)}>Revisar extracto</button></td>
      </tr>)}</tbody></table></div><Pagination pagination={paginacion} loading={cargando} onPage={(page) => cargarExtractos(page)} noun="extractos" /></>}
    </section>}
  </section>;
}

function CandidateList({ linea, extracto, candidates, pagination, loading, onPage, onChoose }) {
  return <div className="bank-candidate-list">
    <header><div><strong>Movimientos candidatos</strong><small>Se exige coincidencia exacta de cuenta, moneda, sentido e importe. Verifica manualmente la fecha del movimiento.</small></div><span>{pagination?.total ?? candidates.length} movimientos</span></header>
    {loading ? <Loading text="Buscando movimientos…" /> : candidates.length === 0 ? <EmptyState title="No se encontraron candidatos" text="Revisa el libro de la cuenta o verifica la línea del extracto." /> : <><div className="table-scroll"><table><caption className="sr-only">Movimientos candidatos para la línea del extracto {linea.id}</caption><thead><tr><th>Fecha</th><th>Detalle</th><th>Sentido</th><th>Importe</th><th>Acción</th></tr></thead><tbody>{candidates.map((movimiento) => {
      const exacto = coincidenciaExacta(linea, movimiento, extracto);
      return <tr key={movimiento.id}>
        <td>{fechaMovimiento(movimiento)}</td>
        <td>#{movimiento.id}<small className="treasury-subline">{movimiento.referencia ?? movimiento.descripcion ?? movimiento.tipo ?? 'Movimiento de tesorería'}</small></td>
        <td>{sentidoMovimiento(movimiento) || '—'}</td>
        <td>{movimiento.moneda ?? extracto.moneda ?? ''} {decimal(importeMovimiento(movimiento))}</td>
        <td>{exacto ? <button className="action-link" aria-label={`Conciliar movimiento #${movimiento.id} con línea de extracto ${linea.id}`} onClick={() => onChoose(movimiento)}>Conciliar movimiento</button> : <span className="bank-candidate-mismatch">No coincide exactamente</span>}</td>
      </tr>;
    })}</tbody></table></div><Pagination pagination={pagination} loading={loading} onPage={onPage} noun="movimientos" /></>}
  </div>;
}

function Detail({ label, value }) {
  return <div className="treasury-detail-value"><small>{label}</small><strong>{value}</strong></div>;
}

function Field({ label, required, children }) {
  return <label className="form-field"><span>{label}{required && <b> *</b>}</span>{children}</label>;
}

function Loading({ text }) {
  return <div className="table-loading"><span className="spinner" /> {text}</div>;
}

function EmptyState({ title, text }) {
  return <div className="empty-state"><strong>{title}</strong><p>{text}</p></div>;
}

function Notice({ type, text }) {
  return <div role={type === 'error' ? 'alert' : 'status'} aria-live={type === 'error' ? 'assertive' : 'polite'} aria-atomic="true" className={`notice ${type === 'success' ? 'success' : 'error'}`}><span>{type === 'success' ? '✓' : '!'}</span><p>{text}</p></div>;
}

function Pagination({ pagination, loading, onPage, noun }) {
  if (!pagination || pagination.last_page <= 1) return null;
  return <div className="table-pagination"><button className="secondary-button" onClick={() => onPage(pagination.current_page - 1)} disabled={loading || pagination.current_page <= 1}>Anterior</button><span>Página {pagination.current_page} de {pagination.last_page} · {pagination.total} {noun}</span><button className="secondary-button" onClick={() => onPage(pagination.current_page + 1)} disabled={loading || pagination.current_page >= pagination.last_page}>Siguiente</button></div>;
}
