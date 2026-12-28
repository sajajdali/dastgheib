import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

// Exercise the component's real methods without mounting the full calendar.
const source = readFileSync(new URL('../src/components/Time.vue', import.meta.url), 'utf8')
  .split('<script>')[1].split('</script>')[0]
  .replace(/^import[\s\S]*?from\s+['"][^'"]+['"];\s*$/gm, '')
  .replace(/^import\s+['"][^'"]+['"];\s*$/gm, '')
  .replace('export default', 'globalThis.component =');
function calendar(rows, post, http = {}) {
  const dialogs = [];
  let state;
  const context = vm.createContext({
    DatePicker: {}, Multiselect: {}, PatientAvatar: {},
    JalaliDateInput: {},
    FollowupPrompt: {},
    BufferedInput: {},
    LoadingImage: {},
    ElectronicPrescription: {},
    TableColumnFilterMenu: {},
    HorizontalScrollTrack: {},
    lockControls: {},
    access: () => true,
    columnAccess: () => ({ visible: true, editable: true }),
    APPOINTMENT_COLUMNS: [],
    appointmentIncome: () => 0,
    mergeConflictedRow: () => [],
    bookingDayCapacityFull: () => false,
    appointmentNeedsPhotos: () => false,
    inventoryShowsQuantity: () => false,
    firstRootSubsectionLabel: () => '',
    uniqueServiceSummaryLabels: () => [],
    sharedAppointmentStatusChartColor: () => '#000',
    appointmentStatusCssClass: () => '',
    isWaitingSlotStatus: () => false,
    normalizeAppointmentStatusName: value => value || '',
    WAITING_SLOT_STATUS: 'لیست انتظار',
    moduleOn: () => true,
    visibleCustomerLevel: value => value,
    subscribeAppointmentChanges: () => () => {},
    subscribeAppointmentNoteChanges: () => () => {},
    resolveActiveTableFilterDefaults: () => ({}),
    applyFilterDefaultsToNewTableRow() {},
    revertAutoAppliedTableRowDefaults() {},
    rowMatchesRootSectionFilter: () => true,
    axios: { post, ...http },
    Swal: { fire: async options => { dialogs.push(options); return { isConfirmed: Boolean(state?.__confirm) }; } },
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    setTimeout, clearTimeout, console: { error() {}, warn() {} },
  });
  vm.runInContext(source, context);
  state = {
    days: [{ dayNum: 15, rows }], months: ['1405-06'], currentMonth: 0,
    saveWaiters: [], saveRetryCount: 0, draftRevision: 0,
    isFetching: false, saveInProgress: false, saveQueued: false,
    monthAppointmentsCache: {}, monthDaysCache: {}, searchMonthDaysCache: {},
    failedSaveRowIds: {}, retryingRowIds: {}, pinnedFilterRowIds: {}, recentlyDeletedAppointmentIds: {},
  };
  for (const [name, method] of Object.entries(context.component.methods)) state[name] = method.bind(state);
  Object.assign(state, {
    expandedServices: () => [], calculateFinalAmount() {},
    normalizePaymentDetails: value => value,
    clearPendingDraft() {}, retrySave: () => false,
  });
  return { state, dialogs };
}
const row = (name = 'بیمار') => ({ lastname: name, time: '09:00', services: [], _rowId: name });

test('leaving an empty slot does not save or display an error', async () => {
  let requests = 0;
  const empty = row('');
  const { state, dialogs } = calendar([empty], async () => { requests++; });
  assert.equal(await state.persistDirectAppointment(empty), false);
  assert.equal(requests, 0);
  assert.equal(dialogs.length, 0);
});

test('simultaneous blur and submit share one confirmation and one write', async () => {
  let requests = 0;
  const booking = row();
  const { state, dialogs } = calendar([booking], async () => {
    requests++;
    return { data: { appointment: { id: 42, lock_version: 1 } } };
  });
  const first = state.persistDirectAppointment(booking);
  const second = state.persistDirectAppointment(booking);
  assert.equal(first, second);
  assert.equal(await first, true);
  assert.equal(requests, 1);
  assert.equal(booking.appointmentId, 42);
  assert.equal(dialogs.length, 0);
});

test('a different failing row does not lose the successful booking ID or resend it', async () => {
  const good = row('good'), bad = row('bad');
  const requests = [];
  const { state } = calendar([good, bad], async (_, payload) => {
    requests.push(payload.lastname);
    if (payload.lastname === 'bad') throw { response: { status: 409, data: { message: 'conflict' } } };
    return { data: { appointment: { id: 42, lock_version: 1 } } };
  });
  assert.equal(await state.persistDirectAppointment(good), true);
  assert.equal(good.appointmentId, 42);
  await state.saveData(0, true);
  assert.equal(requests.filter(name => name === 'good').length, 1);
});

test('validation failure displays the original error once without three retries', async () => {
  let requests = 0;
  const booking = row();
  const { state, dialogs } = calendar([booking], async () => {
    requests++;
    throw { response: { status: 422, data: { errors: { time: ['ساعت معتبر نیست'] } } } };
  });
  assert.equal(await state.persistDirectAppointment(booking), false);
  assert.equal(requests, 1);
  assert.equal(dialogs.length, 1);
  assert.equal(dialogs[0].text, 'ساعت معتبر نیست');
});

test('a row with only one user-entered field is saved alongside a named booking', async () => {
  const booking = row(), incomplete = row('');
  incomplete.phone = '09120000000';
  const requests = [];
  const { state } = calendar([incomplete, booking], async (_, payload) => {
    requests.push(payload);
    return { data: { appointment: { id: requests.length, lock_version: 1 } } };
  });
  assert.equal(await state.saveData(0, true), true);
  assert.equal(requests.length, 2);
  assert.ok(requests.some(payload => payload.phone === '09120000000' && payload.lastname === ''));
});

// ثبت نوبت و سپس پاک کردن همهٔ اطلاعات آن
function clearedBooking(remove, get) {
  const calls = { post: 0, delete: 0 };
  const booking = { ...row('مراجع'), appointmentId: 42, lockVersion: 3 };
  const { state, dialogs } = calendar([booking], async () => { calls.post++; return { data: {} }; }, {
    get: get || (async url => ({ data: url.includes('delete-preview') ? { total: 0 } : {} })),
    delete: async (...args) => { calls.delete++; return remove(...args); },
  });
  Object.assign(state, {
    can: { has: () => true },
    persistDeletedAppointmentTombstones() {}, hideAvatarPreview() {},
    createEmptyAppointmentRow: () => row(''),
  });
  booking._persistedStateFingerprint = state.appointmentRowStateFingerprint(state.days[0], booking, 0);
  booking.lastname = '';
  return { state, dialogs, booking, calls };
}

test('autosave never posts a saved booking whose data was just cleared', async () => {
  const { state, booking, dialogs, calls } = clearedBooking(async () => ({}));
  await state.saveData(0, true);
  assert.equal(calls.post, 0);
  assert.equal(dialogs.length, 0);
  assert.equal(state.isRowSaveFailed(booking), true);
});

test('clearing a saved booking asks to delete it and deletes on confirm', async () => {
  const { state, booking, calls } = clearedBooking(async () => ({}));
  state.__confirm = true;
  await state.persistDirectAppointment(booking);
  assert.equal(calls.post, 0);
  assert.equal(calls.delete, 1);
  assert.equal(state.days[0].rows.some(item => item.appointmentId === 42), false);
});

test('cancelling the delete brings the booking data back', async () => {
  const { state, booking, calls } = clearedBooking(async () => ({}));
  state.__confirm = false;
  await state.persistDirectAppointment(booking);
  assert.equal(calls.post + calls.delete, 0);
  assert.equal(booking.lastname, 'مراجع');
  assert.equal(state.hasDirtyRowsInDays(state.days), false);
});

test('retry on a cleared booking runs the delete flow', async () => {
  const { state, booking, calls } = clearedBooking(async () => ({}));
  await state.saveData(0, true);
  state.__confirm = true;
  await state.retryFailedRowSave(booking);
  assert.equal(calls.delete, 1);
});

test('retry shows the same server error again instead of staying silent', async () => {
  let requests = 0;
  const booking = row();
  const { state, dialogs } = calendar([booking], async () => {
    requests++;
    throw Object.assign(new Error('x'), { response: { status: 422, data: { message: 'خطای سرور' } } });
  });
  await state.persistDirectAppointment(booking);
  const before = dialogs.filter(item => item.text === 'خطای سرور').length;
  await state.retryFailedRowSave(booking);
  assert.equal(requests, 2);
  assert.equal(before, 1);
  assert.equal(dialogs.filter(item => item.text === 'خطای سرور').length, 2);
  assert.equal(state.isRowRetrying(booking), false);
});

// حذف صریح نوبت ثبت‌شده: نتیجهٔ حذف نباید به‌جای خود حذف، خطا نشان دهد
const httpError = (status, message = 'x') => Object.assign(new Error(message), { response: { status, data: { message } } });
const serverCopy = overrides => ({ id: 42, lock_version: 9, month: '1405-03', day_num: 1, lastname: 'مراجع', time: '09:00', services: [], ...overrides });
function deleteBooking(remove, latest) {
  const fixture = clearedBooking(remove, async url => ({ data: url.includes('delete-preview') ? { total: 0 } : { appointment: latest() } }));
  const { state, booking } = fixture;
  booking.lastname = 'مراجع';
  state.__confirm = true;
  state.fetchData = async () => {};
  state.realtimeAppointmentRow = item => ({ ...booking, lastname: item.lastname, time: item.time, lockVersion: item.lock_version });
  return { ...fixture, month: state.months[state.currentMonth], run: () => state.deleteAppointmentRow(state.days[0], booking) };
}

test('deleting a booking that is already gone removes the row without an error', async () => {
  const { state, dialogs, run } = deleteBooking(async () => { throw httpError(404); }, () => null);
  assert.equal(await run(), true);
  assert.equal(state.days[0].rows.some(item => item.appointmentId === 42), false);
  assert.equal(dialogs.some(item => item.icon === 'error'), false);
});

test('a stale version is refreshed and the confirmed delete goes through', async () => {
  const versions = [];
  const fixture = deleteBooking(async (_, options) => {
    versions.push(options.data.lock_version);
    if (versions.length === 1) throw httpError(409);
    return {};
  }, () => serverCopy({ month: fixture.month, day_num: fixture.state.days[0].dayNum, time: fixture.booking.time }));
  assert.equal(await fixture.run(), true);
  assert.deepEqual(versions, [3, 9]);
  assert.equal(fixture.dialogs.some(item => item.icon === 'error'), false);
});

test('a booking someone else changed is not deleted silently', async () => {
  const fixture = deleteBooking(async () => { throw httpError(409, 'تغییر کرده'); },
    () => serverCopy({ month: fixture.month, day_num: fixture.state.days[0].dayNum, time: fixture.booking.time, lastname: 'نام تازه' }));
  assert.equal(await fixture.run(), false);
  assert.equal(fixture.calls.delete, 1);
  assert.equal(fixture.dialogs.at(-1).icon, 'error');
});
