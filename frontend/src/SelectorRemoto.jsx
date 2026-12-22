import { useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';

function etiquetaOpcion(row, labelKey) {
  if (row?.razon_social) {
    const documento = row.numero_documento ? ` · ${row.numero_documento}` : '';
    return `${row.razon_social}${documento}`;
  }

  if (row?.codigo && row?.nombre) {
    const tipo = row.tipo === 'servicio' ? ' · Servicio'
      : row.tipo === 'producto' && row.controla_existencias ? ' · Inventariable' : '';
    return `${row.codigo} — ${row.nombre}${tipo}`;
  }

  if (row?.codigo && row?.descripcion) return `${row.codigo} — ${row.descripcion}`;

  if (typeof labelKey === 'function') return String(labelKey(row) ?? '');

  return String(row?.[labelKey] ?? row?.nombre ?? row?.descripcion ?? row?.id ?? '');
}

function construirRuta(endpoint, buscar, pagina, porPagina) {
  const [ruta, query = ''] = endpoint.split('?', 2);
  const parametros = new URLSearchParams(query);
  parametros.set('por_pagina', String(porPagina));
  parametros.set('page', String(pagina));

  if (buscar) parametros.set('buscar', buscar);
  else parametros.delete('buscar');

  return `${ruta}?${parametros.toString()}`;
}

export default function SelectorRemoto({
  id,
  token,
  endpoint,
  collectionKey,
  optionLabel,
  optionValue = 'id',
  label,
  emptyLabel,
  value,
  onChange,
  initialLabel = '',
  required = false,
  optional = false,
  disabled = false,
  attributes = {},
  filtrarProductosComerciales = false,
  porPagina = 25,
  contextKey = '',
  session = 'empresa',
  optionDisabled = () => false,
}) {
  const [buscar, setBuscar] = useState('');
  const [pagina, setPagina] = useState(1);
  const [opciones, setOpciones] = useState([]);
  const [seleccion, setSeleccion] = useState(null);
  const [ultimaPagina, setUltimaPagina] = useState(1);
  const [total, setTotal] = useState(0);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState(false);
  const [criterioCargado, setCriterioCargado] = useState('');
  const [reintento, setReintento] = useState(0);
  const solicitudActual = useRef(0);
  const criterio = `${endpoint}|${contextKey}|${token}|${buscar}|${pagina}|${reintento}`;

  useEffect(() => {
    const solicitud = ++solicitudActual.current;
    let vigente = true;

    const timeout = window.setTimeout(async () => {
      try {
        const termino = buscar.trim();
        const resultado = await apiRequest(
          construirRuta(endpoint, termino, pagina, porPagina),
          { token, session },
        );
        if (!vigente || solicitudActual.current !== solicitud) return;

        const paginacion = paginationFrom(resultado, collectionKey);
        setOpciones(collectionFrom(resultado, collectionKey));
        setUltimaPagina(Math.max(1, Number(paginacion?.last_page ?? paginacion?.ultima_pagina ?? 1)));
        setTotal(Number(paginacion?.total ?? collectionFrom(resultado, collectionKey).length));
        setError(false);
        setCriterioCargado(criterio);
      } catch {
        if (vigente && solicitudActual.current === solicitud) {
          setError(true);
          setCriterioCargado(criterio);
        }
      } finally {
        if (vigente && solicitudActual.current === solicitud) setCargando(false);
      }
    }, 250);

    return () => {
      vigente = false;
      window.clearTimeout(timeout);
    };
  }, [buscar, collectionKey, contextKey, criterio, endpoint, pagina, porPagina, reintento, session, token]);

  const datosVigentes = criterioCargado === criterio;
  const visibles = !datosVigentes ? [] : filtrarProductosComerciales
    ? opciones.filter((row) => (row.tipo === 'producto' && Boolean(row.controla_existencias))
      || (row.tipo === 'servicio' && !row.controla_existencias))
    : opciones;
  const valorSeleccionado = value === null || value === undefined ? '' : String(value);
  const cargandoActual = cargando || !datosVigentes;
  const errorActual = error && datosVigentes;
  const opcionActual = visibles.find((row) => String(row[optionValue]) === valorSeleccionado);
  const guardada = seleccion?.value === valorSeleccionado
    ? seleccion
    : initialLabel ? { value: valorSeleccionado, label: initialLabel } : null;
  const opcionesSelect = [...visibles];

  if (valorSeleccionado && !opcionActual && guardada) {
    opcionesSelect.unshift({
      [optionValue]: guardada.value,
      __etiqueta_guardada: guardada.label,
    });
  }

  function seleccionar(event) {
    const siguienteValor = event.target.value;
    const fila = opcionesSelect.find((row) => String(row[optionValue]) === siguienteValor);
    const etiqueta = fila?.__etiqueta_guardada ?? (fila ? etiquetaOpcion(fila, optionLabel) : '');
    setSeleccion(siguienteValor ? { value: siguienteValor, label: etiqueta } : null);
    onChange(siguienteValor, fila && !fila.__etiqueta_guardada ? fila : null);
  }

  return <div className="selector-remoto">
    <input
      className="selector-remoto-busqueda"
      type="search"
      aria-label={`Buscar ${label.toLowerCase()}`}
      value={buscar}
      onChange={(event) => {
        setBuscar(event.target.value);
        setPagina(1);
        setCargando(true);
        setError(false);
        setOpciones([]);
      }}
      placeholder={`Buscar ${label.toLowerCase()}…`}
      disabled={disabled}
      maxLength={100}
    />
    <select
      id={id}
      aria-label={label}
      {...attributes}
      value={valorSeleccionado}
      onChange={seleccionar}
      required={required}
      disabled={disabled || cargandoActual || errorActual}
      aria-busy={cargandoActual}
    >
      <option value="">{emptyLabel ?? (optional ? 'Sin asignar' : 'Selecciona una opción')}</option>
      {opcionesSelect.map((row) => {
        const opcionValue = String(row[optionValue]);
        const texto = row.__etiqueta_guardada ?? etiquetaOpcion(row, optionLabel);
        return <option key={opcionValue} value={opcionValue} disabled={optionDisabled(row)}>{texto}</option>;
      })}
    </select>
    <div className="selector-remoto-pie">
      <span role={errorActual ? 'alert' : 'status'} aria-live={errorActual ? 'assertive' : 'polite'}>
        {cargandoActual ? 'Buscando opciones…'
          : errorActual ? 'No se pudieron cargar las opciones.'
            : visibles.length === 0 ? 'Sin coincidencias en esta página.'
              : `${total} resultados · página ${pagina} de ${ultimaPagina}`}
      </span>
      {errorActual
        ? <button type="button" className="selector-remoto-reintentar" onClick={() => { setCargando(true); setError(false); setReintento((actual) => actual + 1); }} disabled={disabled}>Reintentar</button>
        : ultimaPagina > 1 && <div className="selector-remoto-paginacion">
          <button type="button" aria-label={`Página anterior de ${label.toLowerCase()}`} onClick={() => { setCargando(true); setOpciones([]); setPagina((actual) => Math.max(1, actual - 1)); }} disabled={disabled || cargandoActual || pagina <= 1}>Anterior</button>
          <button type="button" aria-label={`Página siguiente de ${label.toLowerCase()}`} onClick={() => { setCargando(true); setOpciones([]); setPagina((actual) => Math.min(ultimaPagina, actual + 1)); }} disabled={disabled || cargandoActual || pagina >= ultimaPagina}>Siguiente</button>
        </div>}
    </div>
  </div>;
}
