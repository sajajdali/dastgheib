import test from 'node:test';
import assert from 'node:assert/strict';
import { scrollFraction, scrollLeftFor, thumbSize } from '../src/utils/horizontalScroll.js';

test('rtl scroll starts at the physical right and ends at the left', () => {
  assert.equal(scrollFraction(0, 1000, true), 1);
  assert.equal(scrollFraction(-1000, 1000, true), 0);
  assert.equal(scrollFraction(0, 1000, false), 0);
  assert.equal(scrollFraction(0, 0, true), 0);
});

test('thumb position converts back to the same scroll offset', () => {
  for (const rtl of [true, false]) {
    const left = rtl ? -250 : 250;
    assert.equal(scrollLeftFor(scrollFraction(left, 1000, rtl), 1000, rtl), left);
  }
});

test('thumb stays large enough to grab', () => {
  assert.equal(thumbSize(240, 4044), 16);
  assert.equal(thumbSize(500, 1000), 50);
  assert.equal(thumbSize(500, 400), 100);
});
