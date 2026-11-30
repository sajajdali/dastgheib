import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";

const source = readFileSync(new URL("../src/components/Time.vue", import.meta.url), "utf8");

test("deposit and check date pickers open above the financial modal", () => {
  for (const model of ["financialDepositDate", "line.due_date"]) {
    const block = source.slice(source.indexOf(`v-model="${model}"`), source.indexOf("/>", source.indexOf(`v-model="${model}"`)));
    assert.match(block, /append-to="body"/);
    assert.match(block, /@open="raiseTimelineTimePicker"/);
  }
});

test("this appointment's deposit is applied automatically when a done visit is settled", () => {
  assert.match(source, /applyAppointmentDepositsToCheckout\(row\)/);
  assert.match(source, /Number\(item\.appointment_id\) === Number\(row\.appointmentId\)/);
  assert.match(source, /remaining_amount/);
});

test("wallet usage cap is not reduced by the prefilled debt lines", () => {
  assert.doesNotMatch(source, /financialOriginalRecordedPayment - this\.financialDebtLinesTotal\(\)\)\);/);
});

test("a visit that is not done never shows debt or a full prefilled payment", () => {
  assert.match(source, /if \(!this\.isCompletedAppointmentDone\(row\?\.done\)\) return 0;/);
  assert.match(source, /const initialPaymentAmount = this\.isCompletedAppointmentDone\(row\?\.done\)/);
});
