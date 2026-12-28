import test from 'node:test';
import assert from 'node:assert/strict';
import { MAX_OUTPUT_SIDE, clampOffset, coverScale, cropOutput } from '../src/components/landing/controls/cropMath.js';

const frame = { w: 400, h: 500 };
const size = { w: 2000, h: 1000 };

test('the default zoom fills the frame', () => {
  assert.equal(coverScale(size, frame), 0.5);
});

test('dragging never leaves an empty edge on a photo larger than the frame', () => {
  assert.equal(clampOffset(9999, 1000, 400), 300);
  assert.equal(clampOffset(-9999, 1000, 400), -300);
});

test('a zoomed-out photo stays inside the frame', () => {
  assert.equal(clampOffset(9999, 200, 400), 100);
});

test('the saved image is exactly the framed area at source resolution', () => {
  const out = cropOutput({ size, frame, scale: 0.5, x: 300, y: 0 });
  assert.deepEqual([out.width, out.height], [800, 1000]);
  assert.equal(out.dx, 0);
  assert.equal(out.dy, 0);
  assert.equal(out.dw, 2000);
});

test('output size is capped and keeps the frame ratio', () => {
  const out = cropOutput({ size: { w: 9000, h: 9000 }, frame, scale: 0.0556, x: 0, y: 0 });
  assert.equal(Math.max(out.width, out.height), MAX_OUTPUT_SIDE);
  assert.ok(Math.abs(out.width / out.height - 0.8) < 0.002);
});
