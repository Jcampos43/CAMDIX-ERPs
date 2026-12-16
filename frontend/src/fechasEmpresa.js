export const ZONA_HORARIA_EMPRESA_PREDETERMINADA = 'America/Lima';

function zonaHorariaValida(zonaHoraria) {
  const solicitada = typeof zonaHoraria === 'string' && zonaHoraria.trim()
    ? zonaHoraria.trim()
    : ZONA_HORARIA_EMPRESA_PREDETERMINADA;

  try {
    new Intl.DateTimeFormat('en', { timeZone: solicitada }).format(0);
    return solicitada;
  } catch {
    return ZONA_HORARIA_EMPRESA_PREDETERMINADA;
  }
}

export function fechaISOEnZona(instante = new Date(), zonaHoraria = ZONA_HORARIA_EMPRESA_PREDETERMINADA) {
  const partes = new Intl.DateTimeFormat('en', {
    timeZone: zonaHorariaValida(zonaHoraria),
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(instante);
  const valores = Object.fromEntries(partes.map(({ type, value }) => [type, value]));

  return `${valores.year}-${valores.month}-${valores.day}`;
}

export function primerDiaDelMesISO(fecha) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) throw new RangeError('La fecha debe usar el formato AAAA-MM-DD.');

  return `${fecha.slice(0, 7)}-01`;
}

export function sumarDiasISO(fecha, dias) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha) || !Number.isInteger(dias)) {
    throw new RangeError('Indica una fecha ISO y una cantidad entera de días.');
  }

  const [anio, mes, dia] = fecha.split('-').map(Number);
  const resultado = new Date(Date.UTC(anio, mes - 1, dia + dias));

  return [resultado.getUTCFullYear(), String(resultado.getUTCMonth() + 1).padStart(2, '0'), String(resultado.getUTCDate()).padStart(2, '0')].join('-');
}

export function rangoFechasDentroDeLimite(desde, hasta, maximoDias = 366) {
  if (!Number.isInteger(maximoDias) || maximoDias < 1) return false;

  const fechaUTC = (valor) => {
    if (typeof valor !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(valor)) return null;
    const [anio, mes, dia] = valor.split('-').map(Number);
    const fecha = new Date(Date.UTC(anio, mes - 1, dia));
    if (fecha.toISOString().slice(0, 10) !== valor) return null;

    return fecha.getTime();
  };
  const inicio = fechaUTC(desde);
  const fin = fechaUTC(hasta);
  if (inicio === null || fin === null || fin < inicio) return false;

  const diasInclusivos = Math.floor((fin - inicio) / 86_400_000) + 1;

  return diasInclusivos <= maximoDias;
}

export function formatearFechaEnZona(instante, zonaHoraria, opciones) {
  return new Intl.DateTimeFormat('es-PE', {
    ...opciones,
    timeZone: zonaHorariaValida(zonaHoraria),
  }).format(instante);
}
