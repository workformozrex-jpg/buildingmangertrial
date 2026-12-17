import test from 'node:test';
import assert from 'node:assert/strict';
import { inr, fmtDate, fmtMonth, today, daysFromToday, opts } from '../../src/utils.js';

test('Indian currency uses lakh grouping, a separate negative sign and requested precision', () => {
  assert.equal(inr('-1234567.5', 2), '−₹12,34,567.50');
  assert.equal(inr(null), '₹0');
  assert.equal(inr('99999.50'), '₹1,00,000');
});

test('date-only strings from Laravel keep their local calendar day', () => {
  assert.equal(fmtDate('2028-02-29 00:00:00'), '29-02-2028');
  assert.equal(fmtMonth('2028-02-29'), 'Feb 2028');
  assert.equal(fmtDate(null), '—');
  assert.equal(fmtMonth(''), '—');
});

test('the local day rolls over at midnight in India even while UTC is still in February', (t) => {
  const previous = process.env.TZ;
  process.env.TZ = 'Asia/Kolkata';
  t.after(() => {
    if (previous === undefined) delete process.env.TZ;
    else process.env.TZ = previous;
  });
  t.mock.timers.enable({ apis: ['Date'], now: Date.parse('2028-02-29T18:31:00Z') });
  assert.equal(today(), '2028-03-01');
  assert.equal(daysFromToday('2028-02-29'), -1);
  assert.equal(daysFromToday('2028-03-01 00:00:00'), 0);
  assert.equal(daysFromToday('2028-03-02'), 1);
});

test('mixed status choices preserve custom labels and unknown server values', () => {
  const manual = { value: 'all', label: 'Every invoice' };
  assert.deepEqual(opts([manual, 'partly_paid', 'future']), [
    manual, { value: 'partly_paid', label: 'Partly paid' }, { value: 'future', label: 'future' },
  ]);
});
