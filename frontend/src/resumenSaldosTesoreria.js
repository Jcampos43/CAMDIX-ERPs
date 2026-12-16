const formatoImporte = /^-?(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/;

function importeACentimos(valor) {
  const texto = String(valor ?? '').trim();
  if (!formatoImporte.test(texto)) return null;

  const negativo = texto.startsWith('-');
  const [entero, fraccion = ''] = (negativo ? texto.slice(1) : texto).split('.');
  const centimos = BigInt(entero) * 100n + BigInt(fraccion.padEnd(2, '0'));

  return negativo ? -centimos : centimos;
}

export function formatoCentimos(centimos) {
  const negativo = centimos < 0n;
  const absoluto = negativo ? -centimos : centimos;
  const importe = `${absoluto / 100n}.${String(absoluto % 100n).padStart(2, '0')}`;

  return negativo ? `-${importe}` : importe;
}

export function agruparSaldosPorMoneda(cajas = [], cuentasBancarias = []) {
  if (!Array.isArray(cajas) || !Array.isArray(cuentasBancarias)) return null;

  const grupos = new Map();
  const fuentes = [
    ...cajas.map((fila) => ({ fila, tipo: 'caja' })),
    ...cuentasBancarias.map((fila) => ({ fila, tipo: 'banco' })),
  ];

  for (const { fila, tipo } of fuentes) {
    if (!/^[A-Z]{3}$/.test(String(fila?.moneda ?? ''))) return null;

    const centimos = importeACentimos(fila?.saldo);
    if (centimos === null) return null;

    const moneda = fila.moneda;
    const grupo = grupos.get(moneda) ?? { moneda, saldoCentimos: 0n, cantidadFuentes: 0 };
    grupo.saldoCentimos += centimos;
    grupo.cantidadFuentes += 1;
    const campoCantidad = tipo === 'caja' ? 'cantidadCajas' : 'cantidadBancos';
    grupo[campoCantidad] = (grupo[campoCantidad] ?? 0) + 1;
    grupos.set(moneda, grupo);
  }

  return [...grupos.values()]
    .sort((a, b) => a.moneda.localeCompare(b.moneda))
    .map((grupo) => ({
      ...grupo,
      saldo: formatoCentimos(grupo.saldoCentimos),
    }));
}
