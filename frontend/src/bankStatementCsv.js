export const BANK_STATEMENT_CSV_MAX_BYTES = 1_000_000;
export const BANK_STATEMENT_CSV_MAX_LINES = 1000;

const HEADERS = ['fecha', 'referencia', 'descripcion', 'sentido', 'importe'];
const AMOUNT_PATTERN = /^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/;

function fechaValida(fecha) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) return false;
  const [anio, mes, dia] = fecha.split('-').map(Number);
  if (anio < 1) return false;
  const fechaUtc = new Date(0);
  fechaUtc.setUTCHours(0, 0, 0, 0);
  fechaUtc.setUTCFullYear(anio, mes - 1, dia);

  return fechaUtc.getUTCFullYear() === anio
    && fechaUtc.getUTCMonth() === mes - 1
    && fechaUtc.getUTCDate() === dia;
}

function leerFilas(texto) {
  const filas = [];
  let fila = [];
  let campo = '';
  let enComillas = false;
  let comillasCerradas = false;

  for (let indice = 0; indice < texto.length; indice += 1) {
    const caracter = texto[indice];

    if (enComillas) {
      if (caracter === '"') {
        if (texto[indice + 1] === '"') {
          campo += '"';
          indice += 1;
        } else {
          enComillas = false;
          comillasCerradas = true;
        }
      } else {
        campo += caracter;
      }

      continue;
    }

    if (caracter === '"') {
      if (campo.length > 0 || comillasCerradas) throw new Error('El CSV contiene comillas fuera de lugar.');
      enComillas = true;
      continue;
    }

    if (comillasCerradas && ![',', '\r', '\n'].includes(caracter)) {
      throw new Error('Hay caracteres después de cerrar un campo entre comillas.');
    }

    if (caracter === ',') {
      fila.push(campo);
      campo = '';
      comillasCerradas = false;
      continue;
    }

    if (caracter === '\r' || caracter === '\n') {
      fila.push(campo);
      filas.push(fila);
      fila = [];
      campo = '';
      comillasCerradas = false;
      if (caracter === '\r' && texto[indice + 1] === '\n') indice += 1;
      continue;
    }

    campo += caracter;
  }

  if (enComillas) throw new Error('El CSV termina con un campo entre comillas sin cerrar.');
  if (fila.length > 0 || campo.length > 0 || comillasCerradas) {
    fila.push(campo);
    filas.push(fila);
  }

  return filas;
}

export function parseBankStatementCsv(contenido) {
  if (typeof contenido !== 'string') throw new Error('El contenido del CSV no es texto.');
  if (new TextEncoder().encode(contenido).byteLength > BANK_STATEMENT_CSV_MAX_BYTES) {
    throw new Error('El archivo supera el límite de 1 MB.');
  }

  const texto = contenido.replace(/^\uFEFF/, '');
  if (!texto.trim()) throw new Error('El CSV está vacío.');

  const filas = leerFilas(texto);
  const encabezados = filas.shift()?.map((valor) => valor.trim().toLowerCase()) ?? [];
  if (encabezados.length !== HEADERS.length
    || new Set(encabezados).size !== HEADERS.length
    || HEADERS.some((nombre) => !encabezados.includes(nombre))) {
    throw new Error(`El encabezado debe contener una vez estas columnas: ${HEADERS.join(', ')}.`);
  }

  const posiciones = Object.fromEntries(HEADERS.map((nombre) => [nombre, encabezados.indexOf(nombre)]));
  const filasConDatos = filas.filter((actual) => actual.some((valor) => valor.trim() !== ''));
  if (filasConDatos.length === 0) throw new Error('El CSV no contiene movimientos.');
  if (filasConDatos.length > BANK_STATEMENT_CSV_MAX_LINES) {
    throw new Error(`El CSV supera el máximo de ${BANK_STATEMENT_CSV_MAX_LINES} movimientos.`);
  }

  return filasConDatos.map((actual, indice) => {
    const numeroFila = indice + 2;
    if (actual.length !== encabezados.length) {
      throw new Error(`La fila ${numeroFila} debe tener ${encabezados.length} columnas.`);
    }

    const valor = (nombre) => actual[posiciones[nombre]].trim();
    const fecha = valor('fecha');
    const referencia = valor('referencia').replace(/[\r\n]+/g, ' ');
    const descripcion = valor('descripcion').replace(/[\r\n]+/g, ' ');
    const sentido = valor('sentido').toLowerCase();
    const importe = valor('importe');

    if (!fechaValida(fecha)) throw new Error(`La fecha de la fila ${numeroFila} debe tener formato YYYY-MM-DD y existir.`);
    if (referencia.length > 120) throw new Error(`La referencia de la fila ${numeroFila} supera 120 caracteres.`);
    if (descripcion.length > 250) throw new Error(`La descripción de la fila ${numeroFila} supera 250 caracteres.`);
    if (!['ingreso', 'egreso'].includes(sentido)) throw new Error(`El sentido de la fila ${numeroFila} debe ser ingreso o egreso.`);
    if (!AMOUNT_PATTERN.test(importe) || BigInt(importe.split('.')[0]) * 100n + BigInt((importe.split('.')[1] ?? '').padEnd(2, '0')) <= 0n) {
      throw new Error(`El importe de la fila ${numeroFila} debe ser positivo y tener hasta dos decimales, sin separadores de miles.`);
    }

    return { fecha, referencia, descripcion, sentido, importe };
  });
}
