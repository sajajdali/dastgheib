import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

const timeSource = readFileSync(new URL('../src/components/Time.vue', import.meta.url), 'utf8');
const scriptSource = timeSource
  .split('<script>')[1]
  .split('</script>')[0]
  .replace(/^import[\s\S]*?from\s+['"][^'"]+['"];\s*$/gm, '')
  .replace(/^import\s+['"][^'"]+['"];\s*$/gm, '')
  .replace('export default', 'globalThis.component =');

function createHarness(post) {
  const dialogs = [];
  const postCalls = [];
  const storage = new Map();
  const context = vm.createContext({
    DatePicker: {},
    JalaliDateInput: {},
    Multiselect: {},
    PatientAvatar: {},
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
    axios: {
      post: async (url, payload) => {
        postCalls.push({ url, payload });
        return await post(url, payload);
      },
    },
    Swal: { fire: async options => { dialogs.push(options); return { isConfirmed: true }; } },
    setTimeout,
    clearTimeout,
    console: { error() {}, warn() {} },
    sessionStorage: {
      getItem: key => (storage.has(key) ? storage.get(key) : null),
      setItem: (key, value) => storage.set(key, String(value)),
      removeItem: key => storage.delete(key),
    },
    localStorage: {
      getItem: key => (storage.has(`local:${key}`) ? storage.get(`local:${key}`) : null),
      setItem: (key, value) => storage.set(`local:${key}`, String(value)),
      removeItem: key => storage.delete(`local:${key}`),
    },
    WeakMap,
    Map,
    Set,
    JSON,
    Date,
    Math,
    Number,
    String,
    Boolean,
    Array,
    Object,
    Promise,
    Error,
  });
  vm.runInContext(scriptSource, context);

  const booking = {
    _rowId: 'row-deleted',
    appointmentId: 4242,
    lockVersion: 1,
    lastname: 'حذف‌شده',
    phone: '',
    time: '11:00',
    services: [],
    _persistedStateFingerprint: 'stale',
  };
  const day = { id: 1, dayNum: 12, collapsed: false, rows: [booking] };
  const state = {
    days: [day],
    months: ['1405-09'],
    currentMonth: 0,
    saveWaiters: [],
    saveRetryCount: 0,
    draftRevision: 0,
    isFetching: false,
    saveInProgress: false,
    saveQueued: false,
    recentlyDeletedAppointmentIds: {},
    _saveErrorDialogShown: false,
    _saveErrorDialogKey: '',
    _queuedSaveTargets: {},
    lastPersistedScheduleFingerprint: 'before',
    monthDaysCache: {},
    monthAppointmentsCache: {},
    searchMonthDaysCache: {},
  };
  for (const [name, method] of Object.entries(context.component.methods)) {
    state[name] = method.bind(state);
  }
  Object.assign(state, {
    $nextTick: fn => Promise.resolve().then(() => fn && fn()),
    expandedServices: () => [],
    calculateFinalAmount() {},
    normalizePaymentDetails: value => value || {},
    confirmOccupiedSlots: async () => {},
    markRowSaveFailed() {},
    clearRowSaveFailed() {},
    clearTableRowAutoDefaults() {},
    applySavedServiceMeta() {},
    queueSaveTarget() {},
    retrySave: () => false,
    formatDisplayMoney: value => String(value ?? ''),
    moneyToNumber: value => Number(String(value || '').replace(/,/g, '')) || 0,
    getServiceData: () => null,
    createEmptyAppointmentRow: () => ({
      _rowId: 'empty',
      appointmentId: null,
      lastname: '',
      time: '',
      services: [],
    }),
    appointmentRowStateFingerprint: () => 'empty-fp',
    rowNeedsServerWrite(row) {
      return Boolean(row?.appointmentId || row?.lastname);
    },
    rowHasAppointment(row) {
      return Boolean(row?.lastname || row?.appointmentId);
    },
    hasDirtyRowsInDays(days) {
      return (days || []).some(d => (d.rows || []).some(row => this.rowNeedsServerWrite(row)
        && (!row.appointmentId || row._persistedStateFingerprint !== this.appointmentRowStateFingerprint(d, row))));
    },
    scheduleFingerprint: () => 'after-drop',
  });
  return { state, dialogs, postCalls, booking, day };
}

test('cross-device delete: missing appointment_id drops row, tombstones id, no toast loop', async () => {
  const { state, dialogs, postCalls, booking, day } = createHarness(async () => {
    const err = new Error('missing');
    err.response = {
      status: 409,
      data: {
        code: 'appointment_missing',
        appointment_id: 4242,
        message: 'این نوبت دیگر وجود ندارد. لطفاً صفحه را تازه‌سازی کنید.',
      },
    };
    throw err;
  });

  assert.equal(await state.saveData(0, true), true);
  assert.equal(postCalls.length, 1);
  assert.equal(state.isRecentlyDeletedAppointment(4242), true);
  assert.equal(day.rows.some(row => Number(row.appointmentId) === 4242), false);
  assert.equal(dialogs.filter(dialog => String(dialog.title || '').includes('ذخیره')).length, 0);

  // Second autosave must not POST the tombstoned id or toast again.
  assert.equal(await state.saveData(0, true), true);
  assert.equal(postCalls.length, 1);
  assert.equal(dialogs.length, 0);
  assert.ok(!booking.appointmentId || !day.rows.includes(booking) || Number(booking.appointmentId) !== 4242 || state.isRecentlyDeletedAppointment(4242));
});

test('remote deleted event clears dirty deleted row without recreating a draft', () => {
  const { state, day, booking } = createHarness(async () => ({ data: { appointment: { id: 1 } } }));
  booking._persistedStateFingerprint = 'local-edit';
  state.lastPersistedScheduleFingerprint = 'not-matching';

  state.applyRealtimeAppointmentChange({
    action: 'deleted',
    appointment_id: 4242,
    month: '1405-09',
    appointment: { id: 4242, time: '11:00' },
  });

  assert.equal(state.isRecentlyDeletedAppointment(4242), true);
  assert.equal(day.rows.some(row => Number(row.appointmentId) === 4242), false);
  assert.equal(day.rows.some(row => row.lastname === 'حذف‌شده' && !row.appointmentId), false);
  assert.equal(state.hasDirtyRowsInDays(state.days), false);
});
