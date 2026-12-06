import assert from "node:assert/strict";
import test from "node:test";
import { compareVersions, isForcedUpdate, isNewerBuild, isValidVersion, reachedTarget } from "../src/utils/appVersionCore.js";

test("versions compare numerically, not as text", () => {
  assert.equal(compareVersions("1.0.10", "1.0.9"), 1);
  assert.equal(compareVersions("1.2.0", "1.10.0"), -1);
  assert.equal(compareVersions("2.0.0", "2.0.0"), 0);
  assert.equal(isValidVersion("1.0.5"), true);
  assert.equal(isValidVersion("1.0"), false);
  assert.equal(isValidVersion(null), false);
});

test("a new build is detected by higher version or newer build time only", () => {
  const current = { version: "1.0.3", buildTime: "2026-12-06T06:30:00.000Z" };
  assert.equal(isNewerBuild({ version: "1.0.4", buildTime: "2026-12-06T06:29:00.000Z" }, current), true);
  assert.equal(isNewerBuild({ version: "1.0.3", buildTime: "2026-12-06T06:31:00.000Z" }, current), true);
  assert.equal(isNewerBuild({ version: "1.0.3", buildTime: "2026-12-06T06:30:00.000Z" }, current), false);
  // بیلد عمومی قدیمی‌تر از Vite محلی نباید آپدیت اجباری بسازد.
  assert.equal(isNewerBuild({ version: "1.0.3", buildTime: "2026-12-06T06:29:00.000Z" }, current), false);
  assert.equal(isNewerBuild({ version: "1.0.2", buildTime: "2026-12-06T07:00:00.000Z" }, current), false);
  assert.equal(isNewerBuild(null, current), false);
});

test("forced update only when enforced, below minimum, and the deployed build reaches the minimum", () => {
  const policy = { enforce: true, min_version: "1.0.4", latest: "1.0.4" };
  assert.equal(isForcedUpdate(policy, "1.0.3"), true);
  assert.equal(isForcedUpdate(policy, "1.0.4"), false);
  assert.equal(isForcedUpdate(policy, "1.0.10"), false);
  assert.equal(isForcedUpdate({ ...policy, enforce: false }, "1.0.3"), false);
  // حداقل بالاتر از نسخهٔ منتشرشده: رفرش هم کمکی نمی‌کند، پس اجبار نکن.
  assert.equal(isForcedUpdate({ ...policy, latest: "1.0.3", min_version: "1.0.5" }, "1.0.2"), false);
  // بیلد بدون نسخهٔ معتبر قدیمی حساب می‌شود.
  assert.equal(isForcedUpdate(policy, "0.0.0-dev"), true);
});

test("after reload the target build must really be open", () => {
  const current = { version: "1.0.4", buildTime: "2026-12-06T06:34:00.000Z" };
  assert.equal(reachedTarget({ version: "1.0.4", buildTime: "2026-12-06T06:34:00.000Z" }, current), true);
  // هدف قدیمی‌تر از بیلد فعلی (Vite محلی) یعنی آپدیت رسیده محسوب می‌شود.
  assert.equal(reachedTarget({ version: "1.0.4", buildTime: "2026-12-06T06:29:00.000Z" }, current), true);
  assert.equal(reachedTarget({ version: "1.0.4", buildTime: "2026-12-06T06:40:00.000Z" }, current), false);
  assert.equal(reachedTarget({ version: "1.0.5", buildTime: "2026-12-06T06:34:00.000Z" }, current), false);
  assert.equal(reachedTarget({ version: "1.0.4", buildTime: null }, current), true);
  assert.equal(reachedTarget({ version: null, buildTime: null }, current), true);
});
