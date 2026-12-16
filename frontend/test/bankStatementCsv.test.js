import assert from 'node:assert/strict';
import { test } from 'node:test';
import { BANK_STATEMENT_CSV_MAX_BYTES, parseBankStatementCsv } from '../src/bankStatementCsv.js';

test('parsea CSV UTF-8, BOM, CRLF, columnas en distinto orden y campos entrecomillados', () => {
  const contenido = '\uFEFFsentido,importe,descripcion,fecha,referencia\r\n'
    + 'ingreso,20.00,"Abono, cliente",2026-12-08,"DEP ""NORTE"""\r\n'
    + 'egreso,3.50,"Pago\nproveedor",2026-12-08,PG-001\r\n';

  assert.deepEqual(parseBankStatementCsv(contenido), [
    { fecha: '2026-12-08', referencia: 'DEP "NORTE"', descripcion: 'Abono, cliente', sentido: 'ingreso', importe: '20.00' },
    { fecha: '2026-12-08', referencia: 'PG-001', descripcion: 'Pago proveedor', sentido: 'egreso', importe: '3.50' },
  ]);
});

test('rechaza encabezados, comillas y cantidades de columnas inválidos', () => {
  assert.throws(() => parseBankStatementCsv('fecha,referencia,descripcion,sentido\n'), /encabezado debe contener/);
  assert.throws(() => parseBankStatementCsv('fecha,referencia,descripcion,sentido,importe\n2026-12-08,"DEP,abono,ingreso,1.00'), /comillas sin cerrar/);
  assert.throws(() => parseBankStatementCsv('fecha,referencia,descripcion,sentido,importe\n2026-12-08,DEP,Abono,ingreso'), /debe tener 5 columnas/);
});

test('valida fechas existentes, sentidos permitidos e importes monetarios positivos', () => {
  const encabezado = 'fecha,referencia,descripcion,sentido,importe\n';
  assert.throws(() => parseBankStatementCsv(`${encabezado}2026-02-30,DEP,Abono,ingreso,1.00`), /fecha de la fila 2/);
  assert.throws(() => parseBankStatementCsv(`${encabezado}2026-12-08,DEP,Abono,transferencia,1.00`), /sentido de la fila 2/);
  assert.throws(() => parseBankStatementCsv(`${encabezado}2026-12-08,DEP,Abono,ingreso,"1,000.00"`), /importe de la fila 2/);
  assert.throws(() => parseBankStatementCsv(`${encabezado}2026-12-08,DEP,Abono,ingreso,0.00`), /importe de la fila 2/);
});

test('admite una línea final vacía y rechaza archivos sobre 1 MB o más de 1,000 movimientos', () => {
  const encabezado = 'fecha,referencia,descripcion,sentido,importe\n';
  assert.equal(parseBankStatementCsv(`${encabezado}2026-12-08,DEP,Abono,ingreso,1.00\r\n`).length, 1);
  assert.throws(() => parseBankStatementCsv('x'.repeat(BANK_STATEMENT_CSV_MAX_BYTES + 1)), /límite de 1 MB/);

  const linea = '2026-12-08,DEP,Abono,ingreso,1.00\n';
  assert.throws(() => parseBankStatementCsv(encabezado + linea.repeat(1001)), /máximo de 1000 movimientos/);
});
