import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';

const cssPath = fileURLToPath(new URL('../src/styles.css', import.meta.url));
const treasuryCssPath = fileURLToPath(new URL('../src/tesoreria.css', import.meta.url));
const bankCssPath = fileURLToPath(new URL('../src/conciliacion-bancaria.css', import.meta.url));

function colorFromRule(css, selector, property) {
  const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const rule = css.match(new RegExp(`(?:^|})\\s*${escaped}\\s*\\{([^}]*)\\}`));
  assert.ok(rule, `No se encontró la regla CSS ${selector}`);

  const declaration = rule[1].match(new RegExp(`(?:^|;)\\s*${property}\\s*:\\s*([^;]+)`));
  assert.ok(declaration, `Falta ${property} en ${selector}`);

  return declaration[1].trim();
}

function expandColor(css, color) {
  if (!color.startsWith('var(')) return color;

  const variable = color.match(/^var\((--[\w-]+)\)$/)?.[1];
  assert.ok(variable, `Variable CSS no reconocida: ${color}`);
  const declaration = css.match(new RegExp(`${variable}\\s*:\\s*(#[0-9a-fA-F]{3,8})`));
  assert.ok(declaration, `No se encontró el valor de ${variable}`);

  return declaration[1];
}

function luminancia(hex) {
  let digits = hex.slice(1);
  if (digits.length === 3) digits = [...digits].map((digit) => digit.repeat(2)).join('');
  assert.match(digits, /^[0-9a-fA-F]{6}$/);

  const [red, green, blue] = [0, 2, 4].map((offset) => Number.parseInt(digits.slice(offset, offset + 2), 16) / 255);
  const linear = (channel) => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);

  return 0.2126 * linear(red) + 0.7152 * linear(green) + 0.0722 * linear(blue);
}

function ratio(foreground, background) {
  const first = luminancia(foreground);
  const second = luminancia(background);

  return (Math.max(first, second) + 0.05) / (Math.min(first, second) + 0.05);
}

test('los textos secundarios de uso frecuente cumplen contraste WCAG AA', async () => {
  const [css, treasuryCss, bankCss] = await Promise.all([
    readFile(cssPath, 'utf8'),
    readFile(treasuryCssPath, 'utf8'),
    readFile(bankCssPath, 'utf8'),
  ]);
  const pageBackground = colorFromRule(css, ':root', 'background');
  const muted = expandColor(css, colorFromRule(css, ':root', '--muted'));
  const lightPairs = [
    ['.eyebrow', '#ffffff'],
    ['.muted', '#ffffff'],
    ['.company-switch', '#ffffff'],
    ['.icon-button', '#ffffff'],
    ['.date-pill', '#ffffff'],
    ['.page-footer', pageBackground],
    ['.welcome-block p,.page-heading p', pageBackground],
    ['.stat-label', '#ffffff'],
    ['.stat-card small', '#ffffff'],
    ['.table-toolbar small', '#ffffff'],
    ['th', '#fcfcfd'],
    ['.badge-neutral', '#f1f3f6'],
    ['.quote-filter', '#ffffff'],
    ['.sale-snapshot-totals span', '#ffffff'],
    ['.form-field b', '#ffffff'],
    ['.form-field', '#ffffff'],
    ['.decimal-note', '#ffffff'],
    ['.remove-line', '#fff5f4'],
    ['.permission-footnote', '#ffffff'],
    ['.empty-state>span', '#f2f5fb'],
    ['.empty-state p', '#ffffff'],
    ['.report-metric>span', '#ffffff'],
    ['.report-metric small', '#ffffff'],
    ['.report-chip', '#f4f6fa'],
    ['.table-pagination', '#f5f7fa'],
    ['.installments-help', '#ffffff'],
    ['.currency-tag', '#eff3ff'],
    ['.report-empty', '#ffffff'],
    ['.report-caveat', '#ffffff'],
    ['.inline-info', '#edf3ff'],
    ['.badge-positive', '#e7f6ef'],
  ];

  for (const [selector, background] of lightPairs) {
    const color = expandColor(css, colorFromRule(css, selector, 'color'));
    assert.ok(ratio(color, background) >= 4.5, `${selector}: ${color} sobre ${background} no alcanza 4.5:1`);
  }

  const treasuryPairs = [
    ['.application-editor>header small,.apply-balance-form>header small', '#fcfcfd'],
    ['.treasury-subline', '#ffffff'],
    ['.aging-report-heading', '#ffffff'],
    ['.aging-bucket-grid small', '#ffffff'],
    ['.due-schedule-heading', '#ffffff'],
    ['.due-currency-card>small', '#ffffff'],
  ];
  for (const [selector, background] of treasuryPairs) {
    const color = expandColor(css, colorFromRule(treasuryCss, selector, 'color'));
    assert.ok(ratio(color, background) >= 4.5, `${selector}: ${color} sobre ${background} no alcanza 4.5:1`);
  }

  const dashboardPairs = [
    ['.balance-section>strong', '#ffffff'],
    ['.balance-row small,.balance-empty', '#ffffff'],
    ['.dashboard-aging-total small', '#ffffff'],
    ['.dashboard-aging-buckets small', '#ffffff'],
    ['.dashboard-page .treasury-balance-card>header .text-button,.dashboard-page .financial-aging-summary>header .text-button,.dashboard-page .financial-sales-summary>header .text-button,.dashboard-page .supplier-invoice-summary>header .text-button,.dashboard-page .available-balances-summary>header .text-button,.dashboard-page .operational-flow-summary>header .text-button,.dashboard-page .inventory-valuation-summary>header .text-button,.dashboard-page .services-attended-summary>header .text-button', '#ffffff'],
  ];
  for (const [selector, background] of dashboardPairs) {
    const color = expandColor(treasuryCss, colorFromRule(treasuryCss, selector, 'color'));
    assert.ok(ratio(color, background) >= 4.5, `${selector}: ${color} sobre ${background} no alcanza 4.5:1`);
  }

  const bankPairs = [
    ['.bank-reconciliation-card-header .eyebrow', '#ffffff'],
    ['.bank-statement-csv-help,.bank-statement-csv-loaded', '#ffffff'],
    ['.bank-statement-lines-header p', '#ffffff'],
    ['.bank-reconciliation-footer', '#ffffff'],
  ];
  for (const [selector, background] of bankPairs) {
    const color = expandColor(css, colorFromRule(bankCss, selector, 'color'));
    assert.ok(ratio(color, background) >= 4.5, `${selector}: ${color} sobre ${background} no alcanza 4.5:1`);
  }

  assert.ok(ratio(muted, pageBackground) >= 4.5, `--muted: ${muted} sobre ${pageBackground} no alcanza 4.5:1`);

  for (const selector of ['.nav-caption', '.nav-item.disabled', '.nav-item.disabled small']) {
    const color = colorFromRule(css, selector, 'color');
    assert.ok(ratio(color, '#101d31') >= 4.5, `${selector}: ${color} sobre #101d31 no alcanza 4.5:1`);
  }
});
