import assert from 'node:assert/strict';
import { test } from 'node:test';
import { agruparSaldosPorMoneda, formatoCentimos } from '../src/resumenSaldosTesoreria.js';

test('agrupa saldos por moneda sin mezclar cajas y bancos', () => {
  const resultado = agruparSaldosPorMoneda(
    [
      { moneda: 'PEN', saldo: '100.20' },
      { moneda: 'PEN', saldo: '25.35' },
      { moneda: 'USD', saldo: '7.00' },
    ],
    [
      { moneda: 'PEN', saldo: '10.45' },
      { moneda: 'USD', saldo: '12.50' },
    ],
  );

  assert.deepEqual(resultado.map(({ moneda, saldo, cantidadFuentes, cantidadCajas, cantidadBancos }) => ({
    moneda, saldo, cantidadFuentes, cantidadCajas, cantidadBancos,
  })), [
    { moneda: 'PEN', saldo: '136.00', cantidadFuentes: 3, cantidadCajas: 2, cantidadBancos: 1 },
    { moneda: 'USD', saldo: '19.50', cantidadFuentes: 2, cantidadCajas: 1, cantidadBancos: 1 },
  ]);
});

test('suma importes mayores al entero seguro de JavaScript con precisión exacta', () => {
  const resultado = agruparSaldosPorMoneda(
    [{ moneda: 'PEN', saldo: '9007199254740993.45' }],
    [{ moneda: 'PEN', saldo: '0.55' }],
  );

  assert.equal(resultado[0].saldo, '9007199254740994.00');
  assert.equal(formatoCentimos(-123n), '-1.23');
});

test('rechaza respuestas incompletas o importes que no son decimales monetarios', () => {
  assert.equal(agruparSaldosPorMoneda([{ moneda: 'PEN', saldo: '1.239' }], []), null);
  assert.equal(agruparSaldosPorMoneda([{ moneda: 'soles', saldo: '1.00' }], []), null);
  assert.equal(agruparSaldosPorMoneda(null, []), null);
});

test('devuelve una colección vacía cuando no hay fuentes visibles', () => {
  assert.deepEqual(agruparSaldosPorMoneda(), []);
});
