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
  appearance = 'native',
  onCreateMissing = null,
  createMissingLabel = 'Crear registro',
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
  const inputRef = useRef(null);
  const [abierto, setAbierto] = useState(false);
  const [indiceActivo, setIndiceActivo] = useState(0);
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
        setIndiceActivo(0);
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
  const etiquetaSeleccionada = opcionActual ? etiquetaOpcion(opcionActual, optionLabel) : guardada?.label ?? '';
  const opcionesSelect = [...visibles];
  const listboxId = `${id ?? `selector-${label.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`}-opciones`;

  if (valorSeleccionado && !opcionActual && guardada) {
    opcionesSelect.unshift({
      [optionValue]: guardada.value,
      __etiqueta_guardada: guardada.label,
    });
  }

  function seleccionarValor(siguienteValor) {
    const fila = opcionesSelect.find((row) => String(row[optionValue]) === String(siguienteValor));
    const etiqueta = fila?.__etiqueta_guardada ?? (fila ? etiquetaOpcion(fila, optionLabel) : '');
    setSeleccion(siguienteValor ? { value: String(siguienteValor), label: etiqueta } : null);
    setBuscar('');
    setPagina(1);
    setAbierto(false);
    setIndiceActivo(0);
    onChange(String(siguienteValor ?? ''), fila && !fila.__etiqueta_guardada ? fila : null);
  }

  function limpiarSeleccion() {
    seleccionarValor('');
    setAbierto(true);
    window.requestAnimationFrame(() => inputRef.current?.focus());
  }

  function manejarTeclado(event) {
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setAbierto(true);
      setIndiceActivo((actual) => {
        if (!visibles.length) return 0;
        let siguiente = Math.min(actual + 1, visibles.length - 1);
        while (siguiente < visibles.length - 1 && optionDisabled(visibles[siguiente])) siguiente += 1;
        return siguiente;
      });
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setAbierto(true);
      setIndiceActivo((actual) => {
        if (!visibles.length) return 0;
        let siguiente = Math.max(actual - 1, 0);
        while (siguiente > 0 && optionDisabled(visibles[siguiente])) siguiente -= 1;
        return siguiente;
      });
    } else if (event.key === 'Enter' && abierto && visibles[indiceActivo] && !optionDisabled(visibles[indiceActivo])) {
      event.preventDefault();
      seleccionarValor(visibles[indiceActivo][optionValue]);
    } else if (event.key === 'Escape' && abierto) {
      event.preventDefault();
      setAbierto(false);
      setBuscar('');
      setPagina(1);
    }
  }

  useEffect(() => {
    if (appearance !== 'chosen' || !inputRef.current) return;
    inputRef.current.setCustomValidity(required && !valorSeleccionado ? `Selecciona ${label.toLowerCase()}.` : '');
  }, [appearance, label, required, valorSeleccionado]);

  if (appearance === 'chosen') {
    return <div className="selector-remoto selector-remoto-chosen">
      <div className="selector-remoto-chosen-control">
        <input
          id={id}
          ref={inputRef}
          className="selector-remoto-chosen-input"
          type="search"
          role="combobox"
          aria-label={label}
          aria-autocomplete="list"
          aria-haspopup="listbox"
          aria-expanded={abierto}
          aria-controls={listboxId}
          aria-activedescendant={abierto && visibles[indiceActivo] ? `${listboxId}-${String(visibles[indiceActivo][optionValue])}` : undefined}
          aria-required={required || undefined}
          {...attributes}
          value={abierto ? buscar : etiquetaSeleccionada}
          onFocus={() => {
            setAbierto(true);
            setBuscar('');
            setPagina(1);
            setIndiceActivo(0);
          }}
          onBlur={(event) => {
            if (!event.currentTarget.parentElement?.parentElement?.contains(event.relatedTarget)) setAbierto(false);
          }}
          onChange={(event) => {
            const termino = event.target.value;
            setAbierto(true);
            setBuscar(termino);
            setPagina(1);
            setIndiceActivo(0);
            setCargando(true);
            setError(false);
            setOpciones([]);
            if (valorSeleccionado) {
              setSeleccion(null);
              onChange('', null);
            }
          }}
          onKeyDown={manejarTeclado}
          placeholder={valorSeleccionado ? `Buscar o cambiar ${label.toLowerCase()}…` : `Buscar ${label.toLowerCase()}…`}
          disabled={disabled}
          required={required}
          maxLength={100}
          aria-busy={cargandoActual}
        />
        {valorSeleccionado && <button type="button" className="selector-remoto-limpiar" aria-label={`Quitar ${label.toLowerCase()} seleccionado`} onMouseDown={(event) => event.preventDefault()} onClick={limpiarSeleccion} disabled={disabled}>×</button>}
      </div>
      {abierto && <div className="selector-remoto-menu">
        <div className="selector-remoto-opciones" id={listboxId} role="listbox" aria-label={`Opciones de ${label.toLowerCase()}`}>
          {cargandoActual ? <div className="selector-remoto-sin-opciones" role="status">Buscando opciones…</div>
            : errorActual ? <div className="selector-remoto-sin-opciones" role="alert">No se pudieron cargar las opciones.</div>
              : visibles.length === 0 ? <div className="selector-remoto-sin-opciones" role="status">Sin coincidencias en esta búsqueda.</div>
                : visibles.map((row, index) => {
                  const opcionValue = String(row[optionValue]);
                  const texto = etiquetaOpcion(row, optionLabel);
                  const deshabilitada = Boolean(optionDisabled(row));
                  return <div
                    id={`${listboxId}-${opcionValue}`}
                    key={opcionValue}
                    role="option"
                    aria-selected={valorSeleccionado === opcionValue}
                    aria-disabled={deshabilitada || undefined}
                    className={`selector-remoto-opcion${indiceActivo === index ? ' is-active' : ''}${deshabilitada ? ' is-disabled' : ''}`}
                    onMouseDown={(event) => event.preventDefault()}
                    onMouseEnter={() => setIndiceActivo(index)}
                    onClick={() => { if (!deshabilitada) seleccionarValor(opcionValue); }}
                  >{texto}</div>;
                })}
        </div>
        {onCreateMissing && buscar.trim() && !cargandoActual && !errorActual && visibles.length === 0 && <button
          type="button"
          className="selector-remoto-crear"
          onMouseDown={(event) => event.preventDefault()}
          onClick={() => { setAbierto(false); onCreateMissing(buscar.trim()); }}
        >{createMissingLabel}</button>}
        {errorActual && <button type="button" className="selector-remoto-reintentar" onClick={() => { setCargando(true); setError(false); setReintento((actual) => actual + 1); }} disabled={disabled}>Reintentar</button>}
        <div className="selector-remoto-pie">
          <span role={errorActual ? 'alert' : 'status'} aria-live={errorActual ? 'assertive' : 'polite'}>
            {cargandoActual ? 'Buscando opciones…' : errorActual ? 'Consulta fallida' : `${total} resultados · página ${pagina} de ${ultimaPagina}`}
          </span>
          {ultimaPagina > 1 && !errorActual && <div className="selector-remoto-paginacion">
            <button type="button" aria-label={`Página anterior de ${label.toLowerCase()}`} onClick={() => { setCargando(true); setOpciones([]); setPagina((actual) => Math.max(1, actual - 1)); }} disabled={disabled || cargandoActual || pagina <= 1}>Anterior</button>
            <button type="button" aria-label={`Página siguiente de ${label.toLowerCase()}`} onClick={() => { setCargando(true); setOpciones([]); setPagina((actual) => Math.min(ultimaPagina, actual + 1)); }} disabled={disabled || cargandoActual || pagina >= ultimaPagina}>Siguiente</button>
          </div>}
        </div>
      </div>}
    </div>;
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
      onChange={(event) => seleccionarValor(event.target.value)}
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
