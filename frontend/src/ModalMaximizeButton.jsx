import { useState } from 'react';

/** A shared, keyboard-accessible size control for complex ERP dialogs. */
export default function ModalMaximizeButton() {
  const [maximized, setMaximized] = useState(false);

  function toggleSize(event) {
    const dialog = event.currentTarget.closest('[role="dialog"]');
    if (!dialog) return;

    const nextState = !maximized;
    dialog.classList.toggle('modal-card--maximized', nextState);
    dialog.classList.toggle('formula-dialog--maximized', nextState);
    setMaximized(nextState);
  }

  return (
    <button
      className="modal-maximize-button"
      type="button"
      aria-label={maximized ? 'Restaurar tamaño del diálogo' : 'Maximizar diálogo'}
      aria-pressed={maximized}
      title={maximized ? 'Restaurar tamaño' : 'Maximizar'}
      onClick={toggleSize}
    >
      <span aria-hidden="true">{maximized ? '↙' : '⛶'}</span>
    </button>
  );
}
