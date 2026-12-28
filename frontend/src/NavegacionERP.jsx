import { GRUPOS_ERP } from './navegacion.js';

const TRAZOS_ICONO = {
  home: <><path d="m3 10 9-7 9 7" /><path d="M5 9v12h14V9M9 21v-7h6v7" /></>,
  briefcase: <><rect x="3" y="7" width="18" height="14" rx="2" /><path d="M8 7V4h8v3M3 12h18m-12 0v2h6v-2" /></>,
  cart: <><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 1.9-1.4L21 9H6" /><circle cx="10" cy="20" r="1" /><circle cx="18" cy="20" r="1" /></>,
  boxes: <><path d="m12 3 9 5-9 5-9-5 9-5Z" /><path d="M3 8v9l9 5 9-5V8m-9 5v9" /></>,
  wallet: <><rect x="3" y="5" width="18" height="15" rx="2" /><path d="M3 9h18m-5 5h2" /><path d="M6 5V3h12v2" /></>,
  grid: <><rect x="3" y="3" width="8" height="8" rx="1" /><rect x="13" y="3" width="8" height="8" rx="1" /><rect x="3" y="13" width="8" height="8" rx="1" /><rect x="13" y="13" width="8" height="8" rx="1" /></>,
  settings: <><circle cx="12" cy="12" r="3" /><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /><circle cx="12" cy="12" r="8" /></>,
  quote: <><path d="M4 5h16v14H4z" /><path d="M8 9h8M8 13h5M8 16h3" /></>,
  document: <><path d="M6 3h9l4 4v14H6z" /><path d="M14 3v5h5M9 12h7m-7 4h7" /></>,
  receipt: <><path d="M5 3h14v18l-3-2-4 2-4-2-3 2z" /><path d="M8 8h8M8 12h8M8 16h4" /></>,
  chart: <><path d="M4 20V4m0 16h17" /><path d="m7 15 4-4 3 2 5-6" /><path d="M16 7h3v3" /></>,
  tag: <><path d="M3 12V4h8l10 10-7 7L3 12Z" /><circle cx="8" cy="8" r="1" /></>,
  layers: <><path d="m12 3 9 5-9 5-9-5 9-5Z" /><path d="m3 12 9 5 9-5m-18 5 9 5 9-5" /></>,
  'arrow-down': <><path d="M12 3v13m-5-5 5 5 5-5" /><path d="M5 19h14" /></>,
  'arrow-up': <><path d="M12 21V8m-5 5 5-5 5 5" /><path d="M5 4h14" /></>,
  cash: <><rect x="3" y="5" width="18" height="14" rx="2" /><circle cx="12" cy="12" r="3" /><path d="M6 9h.01M18 15h.01" /></>,
  clock: <><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></>,
  bank: <><path d="m3 9 9-6 9 6H3Zm2 2v8m5-8v8m4-8v8m5-8v8M3 21h18" /></>,
  check: <><path d="m5 12 4 4L19 6" /><circle cx="12" cy="12" r="9" /></>,
  card: <><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 10h18m-14 5h4" /></>,
  arrows: <><path d="M7 7h13l-3-3m3 3-3 3M17 17H4l3 3m-3-3 3-3" /></>,
  users: <><circle cx="9" cy="8" r="3" /><path d="M3 20v-1a6 6 0 0 1 12 0v1H3Zm12-9a3 3 0 1 0-1-5.8M17 14a5 5 0 0 1 4 5v1h-3" /></>,
  box: <><path d="m12 3 9 5v9l-9 5-9-5V8l9-5Z" /><path d="m3 8 9 5 9-5m-9 5v9" /></>,
  ruler: <><path d="M4 17 17 4l4 4L8 21l-4-4Z" /><path d="m14 7 3 3m-6 0 2 2m-6 0 3 3" /></>,
  warehouse: <><path d="m3 10 9-7 9 7v11H3z" /><path d="M7 21v-7h10v7M7 10h.01M12 10h.01M17 10h.01" /></>,
  building: <><path d="M4 21V4l8-2v19m0-14h8v14M2 21h20" /><path d="M7 6h2m-2 4h2m-2 4h2m7-3h2m-2 4h2" /></>,
  shield: <><path d="m12 3 8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6z" /><path d="m8.5 12 2.3 2.3 4.8-5" /></>,
  key: <><circle cx="8" cy="15" r="4" /><path d="m11 12 9-9m-4 4 3 3m-6-1 3 3" /></>,
  panel: <><rect x="3" y="4" width="18" height="16" rx="2" /><path d="M9 4v16m4-11h5m-5 4h5" /></>,
  menu: <><path d="M4 6h16M4 12h16M4 18h16" /></>,
  chevron: <path d="m9 18 6-6-6-6" />,
  close: <path d="m6 6 12 12M18 6 6 18" />,
};

export function IconoNavegacion({ nombre, className = '' }) {
  return <svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{TRAZOS_ICONO[nombre] ?? TRAZOS_ICONO.grid}</svg>;
}

function linkSeleccionado(event) {
  return event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
}

export default function NavegacionERP({
  empresa,
  grupos,
  elementos,
  paginaActiva,
  grupoActivo,
  grupoAbierto,
  colapsada,
  movilAbierto,
  onAlternarGrupo,
  onAlternarColapso,
  onNavegar,
  onCerrarMovil,
  apiConnectivity,
  onVerificarApi,
}) {
  const inicio = elementos.find((item) => item.page === 'dashboard');

  const navegar = (event, item) => {
    if (linkSeleccionado(event)) return;
    event.preventDefault();
    onNavegar(item);
  };

  const sidebar = <aside
    id="erp-sidebar"
    className={`sidebar erp-sidebar${colapsada ? ' is-collapsed' : ''}${movilAbierto ? ' mobile-open' : ''}`}
    aria-label="Navegación del ERP"
  >
      <div className="erp-sidebar-brand-row">
        <div className="brand"><span className="brand-mark">C</span><span className="erp-sidebar-wordmark">CAMDIX<span className="brand-light"> ERP</span></span></div>
        <button type="button" className="erp-collapse-button" onClick={onAlternarColapso} aria-label={colapsada ? 'Expandir menú lateral' : 'Contraer menú lateral'} title={colapsada ? 'Expandir menú' : 'Contraer menú'}>
          <IconoNavegacion nombre="panel" />
        </button>
        {movilAbierto && <button type="button" className="erp-close-mobile-button" onClick={onCerrarMovil} aria-label="Cerrar menú de navegación"><IconoNavegacion nombre="close" /></button>}
      </div>
      <div className="company-mini erp-company-mini"><small>EMPRESA ACTIVA</small><strong title={empresa.razon_social}>{empresa.nombre_comercial || empresa.razon_social}</strong></div>
      <nav className="erp-navigation" aria-label="Módulos de la empresa">
        {inicio && <a
          className={`nav-item erp-nav-link${paginaActiva === 'dashboard' ? ' selected' : ''}`}
          href={`#/${inicio.route}`}
          aria-label="Inicio"
          aria-current={paginaActiva === 'dashboard' ? 'page' : undefined}
          title={colapsada ? 'Inicio' : undefined}
          onClick={(event) => navegar(event, inicio)}
        ><IconoNavegacion nombre={inicio.icon} /><span className="erp-nav-label">Inicio</span></a>}
        {grupos.map((grupo) => {
          const items = elementos.filter((item) => item.group === grupo.id && !item.hidden);
          if (!items.length) return null;
          const abierto = grupoAbierto === grupo.id;
          const contieneActivo = grupoActivo === grupo.id;
          const panelId = `erp-nav-group-${grupo.id}`;
          return <section key={grupo.id} className={`erp-nav-group${contieneActivo ? ' has-active' : ''}`}>
            <button
              type="button"
              className={`erp-nav-group-button${abierto ? ' expanded' : ''}`}
              onClick={() => onAlternarGrupo(grupo.id)}
              aria-expanded={abierto}
              aria-controls={panelId}
              aria-label={grupo.label}
              title={colapsada ? grupo.label : undefined}
            >
              <IconoNavegacion nombre={grupo.icon} />
              <span className="erp-nav-label">{grupo.label}</span>
              <IconoNavegacion nombre="chevron" className="erp-nav-chevron" />
            </button>
            <div id={panelId} className="erp-nav-group-items" hidden={!abierto}>
              {items.map((item) => <a
                key={item.key}
                className={`nav-item erp-nav-link${paginaActiva === item.page ? ' selected' : ''}`}
                href={`#/${item.route}`}
                aria-label={item.label}
                aria-current={paginaActiva === item.page ? 'page' : undefined}
                title={colapsada ? item.label : undefined}
                onClick={(event) => navegar(event, item)}
              ><IconoNavegacion nombre={item.icon} /><span className="erp-nav-label">{item.label}</span></a>)}
            </div>
          </section>;
        })}
      </nav>
      <div className={`sidebar-foot api-connectivity api-connectivity-${apiConnectivity} erp-api-status`}>
        <span className={`online-dot ${apiConnectivity}`} aria-hidden="true" />
        <span className="erp-api-status-label" role="status" aria-live="polite" aria-atomic="true">
          {apiConnectivity === 'connected' ? 'Conectada a la API'
            : apiConnectivity === 'disconnected' ? 'API no disponible'
              : apiConnectivity === 'checking' ? 'Verificando API…' : 'Estado de API desconocido'}
        </span>
        <button type="button" className="api-check-button" onClick={onVerificarApi} disabled={apiConnectivity === 'checking'} aria-label={apiConnectivity === 'disconnected' ? 'Reintentar conexión con la API' : 'Verificar conexión con la API'}>
          {apiConnectivity === 'disconnected' ? 'Reintentar' : apiConnectivity === 'checking' ? '…' : 'Verificar'}
        </button>
      </div>
    </aside>;

  if (!movilAbierto) return sidebar;
  return <div className="erp-mobile-dialog" role="dialog" aria-modal="true" aria-label="Menú de navegación">
    {sidebar}
    <button type="button" className="erp-sidebar-backdrop" aria-label="Cerrar menú desde el fondo" onClick={onCerrarMovil} />
  </div>;
}

export { GRUPOS_ERP };
