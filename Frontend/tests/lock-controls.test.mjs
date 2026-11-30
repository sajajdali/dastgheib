import assert from "node:assert/strict";
import test from "node:test";
import { applyControlLock } from "../src/utils/lockControls.js";

// یک DOM خیلی ساده برای سنجش رفتار قفل بدون مرورگر.
function control(keepEnabled = false) {
  return {
    disabled: false,
    dataset: {},
    hasAttribute: name => keepEnabled && name === "data-keep-enabled",
    closest: () => null,
  };
}
function element(controls) {
  let queries = 0;
  return {
    classList: { toggle() {} },
    querySelectorAll() { queries += 1; return controls; },
    get queries() { return queries; },
  };
}

test("an element that was never locked is skipped without querying controls", () => {
  const el = element([control()]);
  applyControlLock(el, false);
  applyControlLock(el, false);
  assert.equal(el.queries, 0);
});

test("locking disables controls and unlocking releases them once", () => {
  const input = control();
  const keep = control(true);
  const el = element([input, keep]);
  applyControlLock(el, true);
  assert.equal(input.disabled, true);
  assert.equal(keep.disabled, false);
  applyControlLock(el, false);
  assert.equal(input.disabled, false);
  const afterUnlock = el.queries;
  applyControlLock(el, false);
  assert.equal(el.queries, afterUnlock);
});

test("an inner unlocked lock never releases an outer lock", () => {
  const input = control();
  const outer = element([input]);
  const inner = element([input]);
  applyControlLock(outer, true);
  applyControlLock(inner, true);
  applyControlLock(inner, false);
  assert.equal(input.disabled, true);
  applyControlLock(outer, false);
  assert.equal(input.disabled, false);
});

test("a control that was already disabled stays disabled after unlock", () => {
  const input = control();
  input.disabled = true;
  const el = element([input]);
  applyControlLock(el, true);
  applyControlLock(el, false);
  assert.equal(input.disabled, true);
});
