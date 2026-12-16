export async function escanearNombresAccesibles(page) {
  return page.locator('button, a[href], input:not([type="hidden"]), select, textarea, [role="button"], [role="link"]').evaluateAll((elementos) => {
    const normalizar = (texto) => texto?.replace(/\s+/g, ' ').trim() ?? '';
    const incumplimientos = [];

    for (const elemento of elementos) {
      if (!elemento.getClientRects().length || elemento.closest('[aria-hidden="true"], [inert]')) continue;

      const estilo = window.getComputedStyle(elemento);
      if (estilo.display === 'none' || estilo.visibility === 'hidden') continue;

      const idsReferenciados = elemento.getAttribute('aria-labelledby')?.split(/\s+/).filter(Boolean) ?? [];
      let nombre = normalizar(idsReferenciados.map((id) => document.getElementById(id)?.textContent).join(' '));

      if (!nombre) nombre = normalizar(elemento.getAttribute('aria-label'));
      if (!nombre && elemento.labels?.length) {
        nombre = normalizar([...elemento.labels].map((label) => label.textContent).join(' '));
      }
      if (!nombre && ['BUTTON', 'A'].includes(elemento.tagName)) {
        nombre = normalizar(elemento.innerText)
          || normalizar(elemento.querySelector('img[alt]')?.getAttribute('alt'))
          || normalizar(elemento.querySelector('svg title')?.textContent);
      }
      if (!nombre && elemento.tagName === 'INPUT' && ['button', 'submit', 'reset'].includes(elemento.type)) {
        nombre = normalizar(elemento.value);
      }
      if (!nombre) nombre = normalizar(elemento.getAttribute('title'));

      if (!nombre) {
        incumplimientos.push({
          elemento: elemento.tagName.toLowerCase(),
          tipo: elemento.getAttribute('type'),
          rol: elemento.getAttribute('role'),
          id: elemento.id || null,
          clases: typeof elemento.className === 'string' ? elemento.className : null,
        });
      }
    }

    return incumplimientos;
  });
}

export async function escanearContrasteVisible(page) {
  return page.locator('body *').evaluateAll((elementos) => {
    const rgba = (color) => {
      const canales = color.match(/[\d.]+/g)?.map(Number) ?? [];
      if (canales.length < 3) return null;

      return [canales[0], canales[1], canales[2], canales[3] ?? 1];
    };
    const componer = (frente, fondo) => [0, 1, 2]
      .map((canal) => frente[canal] * frente[3] + fondo[canal] * (1 - frente[3]))
      .concat(1);
    const luminancia = ([red, green, blue]) => {
      const linear = (canal) => {
        const normalizado = canal / 255;

        return normalizado <= 0.04045 ? normalizado / 12.92 : ((normalizado + 0.055) / 1.055) ** 2.4;
      };

      return 0.2126 * linear(red) + 0.7152 * linear(green) + 0.0722 * linear(blue);
    };
    const incumplimientos = [];

    for (const elemento of elementos) {
      const tieneTextoDirecto = [...elemento.childNodes]
        .some((nodo) => nodo.nodeType === Node.TEXT_NODE && nodo.textContent.trim());
      if (!tieneTextoDirecto || elemento.closest('[aria-hidden="true"],.sr-only,:disabled') || elemento.getClientRects().length === 0) continue;

      const estilo = window.getComputedStyle(elemento);
      if (estilo.display === 'none' || estilo.visibility === 'hidden') continue;

      const ancestros = [];
      for (let ancestro = elemento; ancestro; ancestro = ancestro.parentElement) {
        const estiloAncestro = window.getComputedStyle(ancestro);
        if (estiloAncestro.backgroundImage !== 'none') {
          ancestros.length = 0;
          break;
        }
        ancestros.push(ancestro);
      }
      if (!ancestros.length) continue;

      let fondo = [255, 255, 255, 1];
      for (const ancestro of ancestros.reverse()) {
        const color = rgba(window.getComputedStyle(ancestro).backgroundColor);
        if (color && color[3] > 0) fondo = componer(color, fondo);
      }

      let frente = rgba(estilo.color);
      if (!frente) continue;
      if (frente[3] < 1) frente = componer(frente, fondo);

      const luminanciaFrente = luminancia(frente);
      const luminanciaFondo = luminancia(fondo);
      const contraste = (Math.max(luminanciaFrente, luminanciaFondo) + 0.05)
        / (Math.min(luminanciaFrente, luminanciaFondo) + 0.05);
      const tamano = Number.parseFloat(estilo.fontSize);
      const peso = Number.parseInt(estilo.fontWeight, 10);
      const minimo = tamano >= 24 || (tamano >= 18.66 && peso >= 700) ? 3 : 4.5;

      if (contraste < minimo) {
        incumplimientos.push({
          clase: elemento.className?.toString() ?? elemento.tagName,
          texto: elemento.textContent.trim().slice(0, 50),
          frente: estilo.color,
          fondo: `rgb(${fondo.slice(0, 3).join(', ')})`,
          contraste: Number(contraste.toFixed(2)),
          minimo,
        });
      }
    }

    return incumplimientos;
  });
}
