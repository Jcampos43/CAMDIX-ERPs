import { useEffect } from 'react';

export function useAccessibleDialogs() {
  useEffect(() => {
    let activeDialog = null;
    const returnFocusTargets = new WeakMap();
    const backgroundInertStates = new Map();

    const restoreBackground = () => {
      for (const [element, wasInert] of backgroundInertStates) {
        if (element.isConnected) element.inert = wasInert;
      }

      backgroundInertStates.clear();
    };

    const isolateBackground = (dialog) => {
      restoreBackground();
      if (!dialog?.isConnected) return;

      let branch = dialog;
      while (branch.parentElement) {
        for (const sibling of branch.parentElement.children) {
          if (sibling === branch || !(sibling instanceof HTMLElement)) continue;
          if (!backgroundInertStates.has(sibling)) backgroundInertStates.set(sibling, sibling.inert);
          sibling.inert = true;
        }

        branch = branch.parentElement;
      }
    };

    const focusableElements = (dialog) => Array.from(dialog.querySelectorAll(
      'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    )).filter((element) => element.getClientRects().length > 0 && window.getComputedStyle(element).visibility !== 'hidden');

    const focusInitialControl = (dialog) => {
      const focusable = focusableElements(dialog);
      const closeButton = focusable.find((element) => element.tagName === 'BUTTON'
        && (element.getAttribute('aria-label')?.toLowerCase().startsWith('cerrar')
          || element.textContent.trim().toLowerCase() === 'cerrar'));
      (closeButton ?? focusable[0] ?? dialog).focus();
    };

    const syncDialog = () => {
      const dialogs = Array.from(document.querySelectorAll('[role="dialog"][aria-modal="true"]'));
      const nextDialog = dialogs.at(-1) ?? null;
      if (nextDialog === activeDialog) {
        isolateBackground(activeDialog);
        return;
      }

      if (activeDialog && !dialogs.includes(activeDialog)) {
        const closedDialog = activeDialog;
        const restoreTarget = returnFocusTargets.get(closedDialog);
        activeDialog = nextDialog;

        if (nextDialog) {
          isolateBackground(nextDialog);
          if (!returnFocusTargets.has(nextDialog)) {
            returnFocusTargets.set(nextDialog, restoreTarget?.isConnected ? restoreTarget : document.activeElement);
          }

          if (restoreTarget?.isConnected && nextDialog.contains(restoreTarget)) {
            restoreTarget.focus();
          } else {
            focusInitialControl(nextDialog);
          }

          return;
        }

        isolateBackground(null);
        if (restoreTarget?.isConnected) restoreTarget.focus();
        return;
      }

      if (nextDialog) {
        if (!returnFocusTargets.has(nextDialog)) {
          returnFocusTargets.set(nextDialog, document.activeElement);
        }

        activeDialog = nextDialog;
        isolateBackground(activeDialog);
        if (!activeDialog.hasAttribute('tabindex')) activeDialog.setAttribute('tabindex', '-1');
        focusInitialControl(activeDialog);
      }
    };

    const onKeyDown = (event) => {
      if (!activeDialog) return;

      if (event.key === 'Escape') {
        const closeButton = Array.from(activeDialog.querySelectorAll('button')).find((button) => {
          const label = button.getAttribute('aria-label')?.toLowerCase() ?? '';
          return label.startsWith('cerrar') || button.textContent.trim().toLowerCase() === 'cerrar';
        });
        if (closeButton && !closeButton.disabled) {
          event.preventDefault();
          event.stopPropagation();
          closeButton.click();
        }
        return;
      }

      if (event.key !== 'Tab') return;
      const focusable = focusableElements(activeDialog);
      if (focusable.length === 0) {
        event.preventDefault();
        activeDialog.focus();
        return;
      }

      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && (document.activeElement === first || !activeDialog.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (document.activeElement === last || !activeDialog.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
      }
    };

    const onFocusIn = (event) => {
      if (!activeDialog || activeDialog.contains(event.target)) return;
      focusInitialControl(activeDialog);
    };

    const observer = new MutationObserver(syncDialog);
    observer.observe(document.body, { childList: true, subtree: true });
    document.addEventListener('keydown', onKeyDown, true);
    document.addEventListener('focusin', onFocusIn, true);
    syncDialog();

    return () => {
      observer.disconnect();
      isolateBackground(null);
      document.removeEventListener('keydown', onKeyDown, true);
      document.removeEventListener('focusin', onFocusIn, true);
    };
  }, []);
}
