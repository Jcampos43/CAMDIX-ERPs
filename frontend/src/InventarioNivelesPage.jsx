import { useCallback, useEffect, useRef, useState } from 'react';
import { apiRequest, collectionFrom, paginationFrom } from './api.js';
import SelectorRemoto from './SelectorRemoto.jsx';
import './inventario-niveles.css';
import './operaciones-compactas.css';

const VACIO = { almacen_id: '', producto_id: '', cantidad_minima: '', cantidad_maxima: '' };

function unidadesCantidad(value) {
  const [entero = '0', decimal = ''] = String(value).split('.');

  return BigInt(entero || '0') * 1000000n + BigInt((decimal + '000000').slice(0, 6));
}

function etiquetaFila(fila) {
  return `${fila.producto_codigo} · ${fila.producto_nombre} · ${fila.almacen_codigo}`;
}

export default function InventarioNivelesPage({ token, company, permissions, readOnly = false, onNotice }) {
  const [resultado, setResultado] = useState(null);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');
  const [pagina, setPagina] = useState(1);
  const [formulario, setFormulario] = useState(null);
  const [guardando, setGuardando] = useState(false);
  const [errorFormulario, setErrorFormulario] = useState('');
  const secuencia = useRef(0);
  const rows = collectionFrom(resultado, 'niveles_stock');
  const paginacion = paginationFrom(resultado, 'niveles_stock');
  const puedeGestionar = !readOnly && permissions?.includes('inventario.niveles.gestionar');
  const tieneCatalogos = permissions?.includes('inventario.almacenes.ver') && permissions?.includes('productos.ver');

  const cargar = useCallback(async () => {
    const solicitud = ++secuencia.current;
    setCargando(true);
    setError('');
    try {
      const respuesta = await apiRequest(`/inventario/niveles?page=${pagina}&por_pagina=25`, { token });
      if (solicitud === secuencia.current) setResultado(respuesta);
    } catch (fallo) {
      if (solicitud === secuencia.current) setError(fallo.message);
    } finally {
      if (solicitud === secuencia.current) setCargando(false);
    }
  }, [pagina, token]);

  useEffect(() => {
    // cargar() sincroniza la lista con la API al cambiar empresa o paginación.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    cargar();
    return () => { secuencia.current += 1; };
  }, [cargar]);

  function nuevo() {
    setErrorFormulario('');
    setFormulario({ ...VACIO, modo: 'crear' });
  }

  function editar(fila) {
    setErrorFormulario('');
    setFormulario({
      ...VACIO,
      modo: 'editar',
      almacen_id: String(fila.almacen_id),
      producto_id: String(fila.producto_id),
      cantidad_minima: fila.cantidad_minima ?? '',
      cantidad_maxima: fila.cantidad_maxima ?? '',
      almacen_label: `${fila.almacen_codigo} · ${fila.almacen_nombre}`,
      producto_label: `${fila.producto_codigo} · ${fila.producto_nombre}`,
    });
  }

  async function guardar(event) {
    event.preventDefault();
    if (!formulario) return;
    setErrorFormulario('');
    const minimo = formulario.cantidad_minima.trim();
    const maximo = formulario.cantidad_maxima.trim();
    if (!minimo && !maximo) {
      setErrorFormulario('Indica una cantidad mínima o máxima.');
      return;
    }
    if (minimo && maximo && unidadesCantidad(minimo) > unidadesCantidad(maximo)) {
      setErrorFormulario('La cantidad máxima debe ser igual o superior a la mínima.');
      return;
    }

    setGuardando(true);
    try {
      const ruta = `/inventario/niveles/${formulario.almacen_id}/${formulario.producto_id}`;
      const respuesta = await apiRequest(ruta, {
        token,
        method: 'PUT',
        body: { cantidad_minima: minimo || null, cantidad_maxima: maximo || null },
      });
      setFormulario(null);
      onNotice({ type: 'success', text: respuesta?.message || 'Niveles de stock guardados.' });
      await cargar();
    } catch (fallo) {
      setErrorFormulario(fallo.message);
    } finally {
      setGuardando(false);
    }
  }

  async function retirar(fila) {
    if (!window.confirm(`¿Retirar los niveles configurados para ${etiquetaFila(fila)}?`)) return;
    try {
      const ruta = `/inventario/niveles/${fila.almacen_id}/${fila.producto_id}`;
      const respuesta = await apiRequest(ruta, { token, method: 'DELETE' });
      onNotice({ type: 'success', text: respuesta?.message || 'Configuración retirada.' });
      await cargar();
    } catch (fallo) {
      onNotice({ type: 'error', text: fallo.message });
    }
  }

  return <section className="content-page inventory-levels-page" aria-labelledby="inventory-levels-title">
    <header className="page-heading">
      <div><span className="eyebrow">ALMACENES</span><h1 id="inventory-levels-title">Niveles de stock</h1><p>Alertas mínimas y máximas para {company?.nombre_comercial || company?.razon_social}.</p></div>
      {puedeGestionar && <button type="button" className="primary-button" onClick={nuevo}>＋ Configurar nivel</button>}
    </header>
    <div className="inline-info"><span aria-hidden="true">▧</span> Los límites generan alertas informativas. No ajustan existencias ni bloquean movimientos de inventario.</div>

    {formulario && <section className="table-card inventory-levels-form-card" aria-labelledby="inventory-levels-form-title">
      <header className="inventory-levels-form-heading"><div><h2 id="inventory-levels-form-title">{formulario.modo === 'editar' ? 'Editar niveles' : 'Nueva configuración'}</h2><p>Define al menos un límite. La empresa se obtiene del contexto activo.</p></div></header>
      <form className="inventory-levels-form" onSubmit={guardar}>
        <label className="form-field"><span>Almacén <b aria-hidden="true">*</b></span><SelectorRemoto
          id="nivel-stock-almacen" token={token} endpoint="/almacenes?activo=1" collectionKey="almacenes" optionLabel="nombre"
          label="Almacén" value={formulario.almacen_id} initialLabel={formulario.almacen_label ?? ''} required disabled={guardando || formulario.modo === 'editar'}
          onChange={(value) => setFormulario((actual) => ({ ...actual, almacen_id: value }))}
        /></label>
        <label className="form-field"><span>Producto inventariable <b aria-hidden="true">*</b></span><SelectorRemoto
          id="nivel-stock-producto" token={token} endpoint="/productos?tipo=producto&controla_existencias=1&activo=1" collectionKey="productos" optionLabel="nombre"
          label="Producto inventariable" value={formulario.producto_id} initialLabel={formulario.producto_label ?? ''} required disabled={guardando || formulario.modo === 'editar'}
          onChange={(value) => setFormulario((actual) => ({ ...actual, producto_id: value }))}
        /></label>
        <label className="form-field"><span>Cantidad mínima</span><input type="text" inputMode="decimal" autoComplete="off" aria-label="Cantidad mínima" placeholder="Sin mínimo" maxLength={23} value={formulario.cantidad_minima} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad_minima: event.target.value }))} disabled={guardando} /></label>
        <label className="form-field"><span>Cantidad máxima</span><input type="text" inputMode="decimal" autoComplete="off" aria-label="Cantidad máxima" placeholder="Sin máximo" maxLength={23} value={formulario.cantidad_maxima} onChange={(event) => setFormulario((actual) => ({ ...actual, cantidad_maxima: event.target.value }))} disabled={guardando} /></label>
        {!tieneCatalogos && <p className="permission-footnote">Para configurar niveles se requiere acceso de consulta a almacenes y productos.</p>}
        {errorFormulario && <p className="inventory-levels-error" role="alert">{errorFormulario}</p>}
        <div className="inventory-levels-form-actions"><button type="button" className="secondary-button" onClick={() => setFormulario(null)} disabled={guardando}>Cancelar</button><button type="submit" className="primary-button" disabled={guardando || !tieneCatalogos}>{guardando ? 'Guardando…' : 'Guardar niveles'}</button></div>
      </form>
    </section>}

    <section className="table-card" aria-label="Configuración de niveles de stock">
      <div className="table-toolbar"><div><strong>{paginacion?.total ?? rows.length} configuraciones</strong><small>{cargando ? 'Actualizando…' : 'Datos sincronizados con la API'}</small></div><button className="icon-button refresh-button" type="button" aria-label="Actualizar niveles de stock" onClick={cargar} disabled={cargando}>↻</button></div>
      {error ? <div className="empty-state error-state"><span aria-hidden="true">!</span><strong>No se pudieron cargar los niveles</strong><p>{error}</p><button className="secondary-button" type="button" onClick={cargar}>Reintentar</button></div>
        : cargando ? <div className="table-loading" role="status" aria-live="polite"><span className="spinner" /> Consultando niveles de stock…</div>
          : rows.length === 0 ? <div className="empty-state"><span aria-hidden="true">▧</span><strong>No hay niveles configurados</strong><p>Configura mínimos o máximos para recibir alertas cuando cambie el stock.</p></div>
            : <div className="table-scroll"><table><caption className="sr-only">Niveles mínimos y máximos por almacén y producto</caption><thead><tr><th>Almacén</th><th>Producto</th><th>Stock actual</th><th>Mínimo</th><th>Máximo</th><th>Estado</th>{puedeGestionar && <th>Acciones</th>}</tr></thead><tbody>{rows.map((fila) => <tr key={fila.id}><td>{fila.almacen_codigo} · {fila.almacen_nombre}</td><td>{fila.producto_codigo} · {fila.producto_nombre}</td><td>{fila.cantidad_actual}</td><td>{fila.cantidad_minima ?? '—'}</td><td>{fila.cantidad_maxima ?? '—'}</td><td><span className={`badge ${fila.estado_nivel === 'bajo' ? 'badge-warning' : fila.estado_nivel === 'sobre' ? 'badge-neutral' : 'badge-positive'}`}>{fila.estado_nivel === 'bajo' ? 'Bajo mínimo' : fila.estado_nivel === 'sobre' ? 'Sobre máximo' : 'Dentro del rango'}</span></td>{puedeGestionar && <td><div className="row-actions"><button type="button" className="action-link" onClick={() => editar(fila)}>Editar</button><button type="button" className="action-link danger-link" onClick={() => retirar(fila)}>Retirar</button></div></td>}</tr>)}</tbody></table></div>}
      {paginacion?.last_page > 1 && <div className="table-pagination" role="group" aria-label="Paginación de niveles de stock"><button className="secondary-button" type="button" disabled={cargando || pagina <= 1} onClick={() => setPagina((actual) => Math.max(1, actual - 1))}>Anterior</button><span aria-live="polite">Página {paginacion.current_page} de {paginacion.last_page}</span><button className="secondary-button" type="button" disabled={cargando || pagina >= paginacion.last_page} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></div>}
    </section>
  </section>;
}
