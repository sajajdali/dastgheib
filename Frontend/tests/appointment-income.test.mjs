import assert from "node:assert/strict";
import test from "node:test";
import { appointmentIncome } from "../src/utils/appointmentIncome.js";

test("done but unpaid appointment is not income", () => {
  assert.equal(appointmentIncome({ done: true, value: 5_300_000, paid: 0 }), 0);
});

test("only the paid part of a done appointment is income", () => {
  assert.equal(appointmentIncome({ done: true, value: 5_000_000, paid: 2_000_000 }), 2_000_000);
  assert.equal(appointmentIncome({ done: true, value: 5_000_000, paid: 5_000_000 }), 5_000_000);
});

test("overpayment never raises income above the appointment amount", () => {
  assert.equal(appointmentIncome({ done: true, value: 5_000_000, paid: 7_000_000 }), 5_000_000);
});

test("a paid but not done appointment (deposit) is not income yet", () => {
  assert.equal(appointmentIncome({ done: false, value: 5_000_000, paid: 1_000_000 }), 0);
});
