const TRAZOS_ACCION = {
  aceptar: <path d="m5 12 4 4L19 6" />,
  rechazar: <path d="m6 6 12 12M18 6 6 18" />,
  anular: <><circle cx="12" cy="12" r="9" /><path d="m6 6 12 12" /></>,
  detalle: <><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z" /><circle cx="12" cy="12" r="2.7" /></>,
  editar: <><path d="m4 16.5-.8 4.3 4.3-.8L19 8.5 15.5 5 4 16.5Z" /><path d="m13.8 6.7 3.5 3.5" /></>,
  eliminar: <><path d="M4 7h16M9 7V4h6v3m3 0-.8 13H6.8L6 7m4 4v5m4-5v5" /></>,
  convertir: <><path d="M4 12h15m-6-6 6 6-6 6" /></>,
  recibir: <><path d="M12 3v11m-5-5 5 5 5-5" /><path d="M4 17v4h16v-4" /></>,
  guardar: <><path d="M4 3h13l4 4v14H3V3h1Z" /><path d="M7 3v6h10V3M7 21v-8h10v8" /></>,
  predeterminar: <path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z" />,
  habilitar: <><circle cx="12" cy="12" r="9" /><path d="m7.5 12 3 3 6-6" /></>,
  despachar: <><path d="M3 6h11v11H3zM14 10h4l3 3v4h-7" /><circle cx="7" cy="19" r="1.5" /><circle cx="18" cy="19" r="1.5" /></>,
  servicios: <><rect x="4" y="4" width="16" height="17" rx="2" /><path d="M9 4V2h6v2m-8 5h10m-10 4h5m1 4 2 2 4-4" /></>,
  roles: <><circle cx="8" cy="15" r="4" /><path d="m11 12 9-9m-4 4 3 3m-6-1 3 3" /></>,
  activar: <><circle cx="10" cy="8" r="3" /><path d="M3 20v-1a7 7 0 0 1 12-4.9M18 14v7m-3.5-3.5h7" /></>,
  desactivar: <><circle cx="10" cy="8" r="3" /><path d="M3 20v-1a7 7 0 0 1 12-4.9m-1 3.4h7" /></>,
};

export default function BotonAccion({ icono, etiqueta, ariaLabel, onClick, disabled = false, danger = false }) {
  const nombreAccesible = ariaLabel || etiqueta;

  return <button
    type="button"
    className={`action-link action-button${danger ? ' danger-link' : ''}`}
    aria-label={nombreAccesible}
    title={nombreAccesible}
    onClick={onClick}
    disabled={disabled}
  >
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {TRAZOS_ACCION[icono] ?? TRAZOS_ACCION.detalle}
    </svg>
  </button>;
}
