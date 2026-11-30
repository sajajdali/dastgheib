import assert from "node:assert/strict";
import test from "node:test";
import { mergeConflictedRow } from "../src/utils/appointmentConflictMerge.js";

test("a description typed locally survives a concurrent server change to another field", () => {
  const base = { description: "", status: "وقت داده شد", debt: "2,000,000" };
  const local = { description: "بیمار حساسیت دارد", status: "وقت داده شد", debt: "2,000,000", _rowId: "r1", lockVersion: 3 };
  const server = { description: "", status: "وقت داده شد", debt: "", _rowId: "x" };
  const edited = mergeConflictedRow(local, base, server);
  assert.deepEqual(edited, ["description"]);
  assert.equal(local.description, "بیمار حساسیت دارد");
  assert.equal(local.debt, "", "server-side debt settlement is taken");
  assert.equal(local._rowId, "r1", "client-only keys stay");
});

test("fields the user did not touch always follow the server", () => {
  const base = { status: "وقت داده شد", services: [{ name: "a" }] };
  const local = { status: "وقت داده شد", services: [{ name: "a" }] };
  const server = { status: "آمد", services: [{ name: "a" }, { name: "b" }] };
  assert.deepEqual(mergeConflictedRow(local, base, server), []);
  assert.equal(local.status, "آمد");
  assert.equal(local.services.length, 2);
});
