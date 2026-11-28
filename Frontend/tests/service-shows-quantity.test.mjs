import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { serviceShowsQuantity } from '../src/utils/serviceShowsQuantity.js';

const anbar = readFileSync(new URL('../src/components/anbar.vue', import.meta.url), 'utf8');
const time = readFileSync(new URL('../src/components/Time.vue', import.meta.url), 'utf8');

test('service quantity defaults to shown', () => {
  assert.equal(serviceShowsQuantity(undefined), true);
  assert.equal(serviceShowsQuantity({ id: 1 }), true);
  assert.equal(serviceShowsQuantity({ id: 1, show_quantity: true }), true);
  assert.equal(serviceShowsQuantity({ id: 1, show_quantity: false }), false);
  assert.equal(serviceShowsQuantity({ id: 1, showQuantity: false }), false);
});

test('inventory table exposes a quantity toggle for each service', () => {
  assert.match(anbar, /row-qty-btn/);
  assert.match(anbar, /toggleRowShowQuantity/);
  assert.match(anbar, /show_quantity/);
  assert.match(anbar, /showQuantity/);
});

test('booking hides تعداد / سی‌سی when service quantity is disabled', () => {
  assert.match(time, /serviceShowsQuantity/);
  assert.match(time, /v-if="serviceShowsQuantity\(service\)"/);
  assert.match(time, /ensureServiceQuantityDefault/);
});
