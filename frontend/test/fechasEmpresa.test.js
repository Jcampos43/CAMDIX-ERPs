import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fechaISOEnZona, formatearFechaEnZona, primerDiaDelMesISO, rangoFechasDentroDeLimite, sumarDiasISO } from '../src/fechasEmpresa.js';

test('fecha ISO usa la zona horaria de la empresa y respeta el cambio de día', () => {
  const instante = new Date('2026-12-31T10:30:00.000Z');

  assert.equal(fechaISOEnZona(instante, 'Pacific/Kiritimati'), '2027-01-01');
  assert.equal(fechaISOEnZona(instante, 'America/Los_Angeles'), '2026-12-31');
});

test('periodos mensuales y vencimientos se calculan como fechas de calendario', () => {
  assert.equal(primerDiaDelMesISO('2027-01-01'), '2027-01-01');
  assert.equal(sumarDiasISO('2026-12-31', 1), '2027-01-01');
  assert.equal(sumarDiasISO('2027-02-28', 1), '2027-03-01');
});

test('el rango inclusivo admite 366 dias y rechaza 367 y fechas invalidas', () => {
  assert.equal(rangoFechasDentroDeLimite('2026-01-01', '2027-01-01'), true);
  assert.equal(rangoFechasDentroDeLimite('2026-01-01', '2027-01-02'), false);
  assert.equal(rangoFechasDentroDeLimite('2024-02-29', '2024-02-29'), true);
  assert.equal(rangoFechasDentroDeLimite('2026-02-30', '2026-03-01'), false);
  assert.equal(rangoFechasDentroDeLimite('2026-12-02', '2026-12-01'), false);
  assert.equal(rangoFechasDentroDeLimite('', '2026-12-01'), false);
});

test('zona no reconocida cae en la zona empresarial predeterminada', () => {
  const instante = new Date('2026-12-11T02:00:00.000Z');

  assert.equal(fechaISOEnZona(instante, 'Zona/No-Valida'), '2026-12-10');
  assert.equal(
    formatearFechaEnZona(instante, 'Zona/No-Valida', { dateStyle: 'short', timeStyle: 'short' }),
    formatearFechaEnZona(instante, 'America/Lima', { dateStyle: 'short', timeStyle: 'short' }),
  );
});

test('las funciones de fecha rechazan entradas que no son fechas ISO o días enteros', () => {
  assert.throws(() => primerDiaDelMesISO('2026-2-01'), RangeError);
  assert.throws(() => sumarDiasISO('2026-12-11', 1.5), RangeError);
});
