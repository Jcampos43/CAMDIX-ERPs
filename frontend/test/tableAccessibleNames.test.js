import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';
import path from 'node:path';

const sourceRoot = fileURLToPath(new URL('../src/', import.meta.url));

async function archivosReact(directorio) {
  const entradas = await readdir(directorio, { withFileTypes: true });
  const archivos = await Promise.all(entradas.map(async (entrada) => {
    const ruta = path.join(directorio, entrada.name);
    if (entrada.isDirectory()) return archivosReact(ruta);
    return /\.(jsx|js)$/.test(entrada.name) ? [ruta] : [];
  }));

  return archivos.flat();
}

test('todas las tablas React tienen un nombre accesible', async () => {
  const problemas = [];

  for (const archivo of await archivosReact(sourceRoot)) {
    const contenido = await readFile(archivo, 'utf8');
    const tablas = /<table\b[^>]*>/g;
    let coincidencia;

    while ((coincidencia = tablas.exec(contenido)) !== null) {
      const cierre = contenido.indexOf('</table>', tablas.lastIndex);
      assert.notEqual(cierre, -1, `Falta cerrar una tabla en ${archivo}`);

      const tabla = contenido.slice(coincidencia.index, cierre + '</table>'.length);
      const apertura = coincidencia[0];
      const contenidoTabla = tabla.slice(apertura.length);
      const tieneCaption = /^\s*<caption\b/.test(contenidoTabla);
      const tieneNombreAria = /\baria-label\s*=|\baria-labelledby\s*=/.test(apertura);

      if (!tieneCaption && !tieneNombreAria) {
        const linea = contenido.slice(0, coincidencia.index).split('\n').length;
        problemas.push(`${path.relative(sourceRoot, archivo)}:${linea}`);
      }

      tablas.lastIndex = cierre + '</table>'.length;
    }
  }

  assert.deepEqual(problemas, [], `Tablas sin nombre accesible: ${problemas.join(', ')}`);
});
