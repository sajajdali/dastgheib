import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

import {
  resolveActiveTableFilterDefaults,
  applyFilterDefaultsToNewTableRow,
  revertAutoAppliedTableRowDefaults,
  rowMatchesRootSectionFilter,
} from '../src/utils/tabularFilterBooking.js';

const timeSource = readFileSync(new URL('../src/components/Time.vue', import.meta.url), 'utf8');
const scriptSource = timeSource
  .split('<script>')[1]
  .split('</script>')[0]
  .replace(/^import[\s\S]*?from\s+['"][^'"]+['"];\s*$/gm, '')
  .replace(/^import\s+['"][^'"]+['"];\s*$/gm, '')
  .replace('export default', 'globalThis.component =');

function makeEmptyRow(overrides = {}) {
  return {
    _rowId: `row-${Math.random().toString(36).slice(2, 8)}`,
    appointmentId: null,
    lockVersion: 1,
    lastname: '',
    phone: '',
    gender: '',
    fileNumber: '',
    time: '09:00',
    durationMinutes: 0,
    status: '',
    doctor: '',
    consultant: '',
    source: '',
    description: '',
    doctorNote: '',
    done: '',
    amount: '',
    originalAmount: '',
    debt: '',
    paymentMethod: '',
    paymentAccount: '',
    paymentDetails: {},
    referrerPhone: '',
    referrerType: '',
    referrerId: '',
    referralScore: '',
    walletApplied: '',
    discount: '',
    newCustomer: false,
    appointmentSms: '',
    infoSms: '',
    arrivedAt: '',
    completedAt: '',
    waitMinutes: null,
    automaticSms: { items: [], total_count: 0, active_count: 0, sent_count: 0, failed_count: 0, has_active: false },
    serviceTypes: [],
    services: [{
      name: '',
      sectionId: '',
      rootSectionId: '',
      cc: '',
      doctor: '',
      consultant: '',
      discount: '',
      _lastSavedCc: 0,
      addons: [],
    }],
    ...overrides,
  };
}

function createTimeHarness({
  rows = [],
  bookingRootSectionFilter = '',
  bookingServiceFilter = '',
  bookingResourceFilter = '',
  selectedServiceSections = [],
  selectedServiceSubsections = [],
  selectedServiceDoctors = [],
  selectedServiceConsultants = [],
  selectedStatuses = [],
  post = async () => ({ data: { appointment: { id: 101, lock_version: 1 } } }),
  del = async () => { throw new Error('Unexpected DELETE request'); },
} = {}) {
  const dialogs = [];
  const postCalls = [];
  const deleteCalls = [];
  const context = vm.createContext({
    DatePicker: {},
    JalaliDateInput: {},
    Multiselect: {},
    PatientAvatar: {},
    BufferedInput: {},
    LoadingImage: {},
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
    resolveActiveTableFilterDefaults,
    applyFilterDefaultsToNewTableRow,
    revertAutoAppliedTableRowDefaults,
    rowMatchesRootSectionFilter,
    axios: {
      post: async (url, payload) => {
        postCalls.push({ url, payload });
        return await post(url, payload);
      },
      delete: async (url, config) => {
        deleteCalls.push({ url, config });
        return await del(url, config);
      },
      get: async () => ({ data: [] }),
    },
    Swal: { fire: async options => { dialogs.push(options); return { isConfirmed: true }; } },
    setTimeout,
    clearTimeout,
    console: { error() {}, warn() {} },
  });
  vm.runInContext(scriptSource, context);

  const sectionTree = {
    'root-laser': { id: 'root-laser', parent_id: null, name: 'لیزر' },
    'sub-alex': { id: 'sub-alex', parent_id: 'root-laser', name: 'الکساندرایت' },
    'root-inject': { id: 'root-inject', parent_id: null, name: 'تزریقات' },
    'sub-botox': { id: 'sub-botox', parent_id: 'root-inject', name: 'بوتاکس' },
  };

  const day = { id: 1, dayNum: 12, collapsed: false, rows };
  const state = {
    days: [day],
    months: ['1405-09'],
    currentMonth: 0,
    appointmentView: 'table',
    appliedSearchQuery: '',
    searchAppointmentId: null,
    searchEntireYear: false,
    searchResults: [],
    pinnedFilterRowIds: {},
    failedSaveRowIds: {},
    editingPatientNameRowId: null,
    activeServicePopup: null,
    tablePatientSearchRowId: null,
    tablePhoneSearchRowId: null,
    activeFinancialRow: null,
    activeRowActionMenu: null,
    tablePatientSearchRequest: 0,
    tablePatientSearchTimer: null,
    tablePatientSearchResults: [],
    tablePatientSearchLoading: false,
    saveWaiters: [],
    saveRetryCount: 0,
    draftRevision: 0,
    isFetching: false,
    saveInProgress: false,
    saveQueued: false,
    suspendScheduleAutosave: false,
    _autosaveSuspendCount: 0,
    allCollapsed: false,
    clinicSchedule: { interval_minutes: 15 },
    selectedStatuses,
    selectedSources: [],
    selectedDone: [],
    selectedGenders: [],
    selectedCustomerLevels: [],
    selectedAppointmentSms: [],
    selectedInfoSms: [],
    selectedBeforePhotoStates: [],
    selectedAfterPhotoStates: [],
    selectedServiceSections,
    selectedServiceSubsections,
    selectedServiceDoctors,
    selectedServiceConsultants,
    amountFilterMin: '',
    amountFilterMax: '',
    amountFilterCardOnly: false,
    amountFilterDebtorsOnly: false,
    bookingRootSectionFilter,
    bookingServiceFilter,
    bookingResourceFilter,
    bookingResourceOptions: [
      { value: 'doctor:7', type: 'doctor', id: 7, name: 'دکتر زرگنج' },
      { value: 'staff:3', type: 'staff', id: 3, name: 'اپراتور سارا' },
    ],
    doctors: [{ id: 7, name: 'دکتر زرگنج' }, { id: 8, name: 'دکتر رضایی' }],
    staff: [{ id: 3, name: 'اپراتور سارا' }],
    timelineSlotFilter: 'all',
    emptyTimeFilterActive: false,
    emptyTimeFilterFrom: '',
    emptyTimeFilterTo: '',
    monthDaysCache: {},
    monthAppointmentsCache: {},
    searchMonthDaysCache: {},
    $nextTick: fn => Promise.resolve().then(() => (fn ? fn() : undefined)),
  };

  for (const [name, method] of Object.entries(context.component.methods)) {
    state[name] = method.bind(state);
  }

  // Lightweight deterministic helpers matching clinic section hierarchy.
  Object.assign(state, {
    createEmptyAppointmentRow: () => makeEmptyRow(),
    rootSectionIdFor: sectionId => {
      const node = sectionTree[String(sectionId || '')];
      if (!node) return String(sectionId || '');
      return node.parent_id ? String(node.parent_id) : String(node.id);
    },
    serviceBranchIds: sectionId => {
      const id = String(sectionId || '');
      const children = Object.values(sectionTree)
        .filter(node => String(node.parent_id || '') === id)
        .map(node => String(node.id));
      return [id, ...children];
    },
    serviceSectionScopeIds: ids => (ids || []).flatMap(id => state.serviceBranchIds(id)),
    bookingSectionsForFilters: (_rootId, subsectionId) => (subsectionId ? [{ id: String(subsectionId) }] : []),
    normalizeServiceSectionIds: values => [...new Set((Array.isArray(values) ? values : []).map(v => String(v || '').trim()).filter(Boolean))],
    sectionIdForService: () => '',
    stableInventoryIdForService: () => null,
    serviceMeta: () => ({}),
    expandedServices: () => [],
    calculateFinalAmount() {},
    hideAvatarPreview() {},
    normalizePaymentDetails: value => value || {},
    recordedPaymentAmount: () => 0,
    moneyToNumber: value => Number(String(value || '').replace(/[^\d.-]/g, '')) || 0,
    isDebtor: () => false,
    bookingScheduleAllowsRow: () => true,
    bookingSlotIsOccupied: () => false,
    manualDurationSlotIsOccupied: () => false,
    bookingRowMatchesSelectedResource: row => {
      const [type, id] = String(state.bookingResourceFilter || '').split(':');
      if (!type || !id) return true;
      const expected = state.bookingResourceOptions.find(o => o.value === state.bookingResourceFilter)?.name || '';
      if (!expected) return true;
      if (type === 'doctor') {
        return String(row.doctor || '').trim() === expected
          || (row.services || []).some(s => String(s.doctor || '').trim() === expected);
      }
      return String(row.consultant || '').trim() === expected
        || (row.services || []).some(s => String(s.consultant || '').trim() === expected);
    },
    persistPendingDraft() {},
    clearPendingDraft() {},
    applySavedServiceMeta() {},
    retrySave: () => false,
    hasActiveTableFilters: true,
    searchTablePatients() {},
  });

  return { state, day, dialogs, postCalls, deleteCalls };
}

test('resolveActiveTableFilterDefaults resolves top booking filters and single column filters', () => {
  const topDefaults = resolveActiveTableFilterDefaults({
    bookingRootSectionFilter: 'root-laser',
    bookingServiceFilter: 'sub-alex',
    bookingResourceFilter: 'doctor:7',
    bookingResourceOptions: [{ value: 'doctor:7', name: 'دکتر زرگنج' }],
    rootSectionIdFor: id => (id === 'sub-alex' ? 'root-laser' : id),
  });
  assert.deepEqual(topDefaults, {
    rootSectionId: 'root-laser',
    subsectionId: 'sub-alex',
    doctorName: 'دکتر زرگنج',
    consultantName: '',
  });

  const operatorDefaults = resolveActiveTableFilterDefaults({
    bookingRootSectionFilter: 'root-laser',
    bookingResourceFilter: 'staff:3',
    staff: [{ id: 3, name: 'اپراتور سارا' }],
  });
  assert.deepEqual(operatorDefaults, {
    rootSectionId: 'root-laser',
    subsectionId: '',
    doctorName: '',
    consultantName: 'اپراتور سارا',
  });

  const multiColumnDefaults = resolveActiveTableFilterDefaults({
    selectedServiceSections: ['root-laser', 'root-inject'],
    selectedServiceDoctors: ['دکتر زرگنج', 'دکتر رضایی'],
  });
  assert.deepEqual(multiColumnDefaults, {
    rootSectionId: '',
    subsectionId: '',
    doctorName: '',
    consultantName: '',
  });
});

test('applyFilterDefaultsToNewTableRow never overwrites values the user already set', () => {
  const row = makeEmptyRow({
    doctor: 'دکتر رضایی',
    serviceTypes: ['root-inject'],
    services: [{
      name: '',
      sectionId: 'sub-botox',
      rootSectionId: 'root-inject',
      cc: '',
      doctor: 'دکتر رضایی',
      consultant: '',
      discount: '',
      addons: [],
    }],
  });

  const applied = applyFilterDefaultsToNewTableRow(row, {
    rootSectionId: 'root-laser',
    subsectionId: 'sub-alex',
    doctorName: 'دکتر زرگنج',
    consultantName: 'اپراتور سارا',
  });

  assert.deepEqual(row.serviceTypes, ['root-inject']);
  assert.equal(row.services[0].sectionId, 'sub-botox');
  assert.equal(row.doctor, 'دکتر رضایی');
  assert.equal(row.consultant, 'اپراتور سارا');
  assert.equal(row.services[0].consultant, 'اپراتور سارا');
  assert.deepEqual(applied, { consultant: 'اپراتور سارا', serviceConsultant: 'اپراتور سارا' });
});

test('filter -> type name -> row stays visible, gets defaults, saves, and stays visible after reload', async () => {
  const slot = makeEmptyRow({ time: '10:00' });
  const { state, day, postCalls, deleteCalls } = createTimeHarness({
    rows: [slot],
    bookingRootSectionFilter: 'root-laser',
    bookingServiceFilter: 'sub-alex',
    bookingResourceFilter: 'doctor:7',
    post: async (_url, payload) => ({
      data: {
        appointment: {
          id: 501,
          lock_version: 1,
          time: payload.time,
        },
      },
    }),
  });

  assert.equal(state.getFilteredRows(day).length, 1);

  slot.lastname = 'مریم تست';
  state.onPatientNameFocus(slot);
  state.onPatientNameInput(slot);

  assert.deepEqual(slot.serviceTypes, ['root-laser']);
  assert.equal(slot.services[0].rootSectionId, 'root-laser');
  assert.equal(slot.services[0].sectionId, 'sub-alex');
  assert.equal(slot.doctor, 'دکتر زرگنج');
  assert.equal(slot.services[0].doctor, 'دکتر زرگنج');

  // Row MUST remain visible right while typing and after blur/save.
  assert.equal(state.getFilteredRows(day).length, 1);
  assert.equal(state.getFilteredRows(day)[0], slot);

  assert.equal(await state.persistDirectAppointment(slot), true);
  assert.equal(slot.appointmentId, 501);
  assert.equal(postCalls.length, 1);
  assert.deepEqual(Array.from(postCalls[0].payload.service_types), ['root-laser']);
  assert.equal(postCalls[0].payload.services[0].root_section_id, 'root-laser');
  assert.equal(postCalls[0].payload.services[0].section_id, 'sub-alex');
  assert.equal(postCalls[0].payload.doctor, 'دکتر زرگنج');
  assert.equal(deleteCalls.length, 0);

  // Simulate page reload: clear all transient pinning/focus state and keep the same filters active.
  state.editingPatientNameRowId = null;
  state.resetTableFilterVisibilityTracking();
  assert.equal(state.getFilteredRows(day).length, 1);
  assert.equal(state.getFilteredRows(day)[0].appointmentId, 501);
});

test('root-section-only filter keeps saved row visible both live and after reload', async () => {
  const slot = makeEmptyRow({ time: '11:00' });
  const { state, day } = createTimeHarness({
    rows: [slot],
    bookingRootSectionFilter: 'root-laser',
    post: async (_url, payload) => ({
      data: { appointment: { id: 601, lock_version: 1, time: payload.time } },
    }),
  });

  slot.lastname = 'سارا تست';
  state.onPatientNameInput(slot);
  assert.deepEqual(slot.serviceTypes, ['root-laser']);
  assert.equal(slot.services[0].rootSectionId, 'root-laser');
  assert.equal(slot.services[0].sectionId, '');
  assert.equal(state.getFilteredRows(day).length, 1);

  assert.equal(await state.persistDirectAppointment(slot), true);

  // Simulate full reload with root-section-only filter active.
  state.resetTableFilterVisibilityTracking();
  assert.equal(state.getFilteredRows(day).length, 1);
  assert.equal(state.bookingFilledRowMatchesFilters(slot), true);
});

test('row stays visible while completing even under non-defaultable active filter', () => {
  const slot = makeEmptyRow({ time: '12:00' });
  const { state, day } = createTimeHarness({
    rows: [slot],
    selectedStatuses: ['وقت داده شد'],
  });

  slot.lastname = 'حسین تست';
  state.onPatientNameInput(slot);
  assert.equal(state.getFilteredRows(day).length, 1);
  assert.equal(state.getFilteredRows(day)[0], slot);
});

test('simulated save failure shows error, keeps row visible for retry, and retry succeeds', async () => {
  const slot = makeEmptyRow({ time: '13:00' });
  let shouldFail = true;
  const { state, day, dialogs, postCalls } = createTimeHarness({
    rows: [slot],
    bookingRootSectionFilter: 'root-laser',
    selectedStatuses: ['وقت داده شد'], // Row does not match status filter yet
    post: async (_url, payload) => {
      if (shouldFail) {
        const err = new Error('Server error');
        err.response = { status: 500, data: { message: 'cache permission denied' } };
        throw err;
      }
      return { data: { appointment: { id: 777, lock_version: 1, time: payload.time } } };
    },
  });

  slot.lastname = 'علی خطا';
  state.onPatientNameFocus(slot);
  state.onPatientNameInput(slot);
  state.editingPatientNameRowId = null;

  const firstAttempt = await state.persistDirectAppointment(slot);
  assert.equal(firstAttempt, false);
  assert.equal(slot.appointmentId, null);
  assert.equal(state.isRowSaveFailed(slot), true);
  assert.equal(dialogs.some(d => d.title === 'ذخیره نوبت‌ها انجام نشد'), true);

  // Even if user changes filter to another section, failed row MUST stay visible for retry!
  state.bookingRootSectionFilter = 'root-inject';
  state.prunePinnedFilterRows();
  assert.equal(state.getFilteredRows(day).length, 1);
  assert.equal(state.getFilteredRows(day)[0], slot);

  // Now retry succeeds.
  shouldFail = false;
  const retryAttempt = await state.retryFailedRowSave(slot);
  assert.equal(retryAttempt, true);
  assert.equal(slot.appointmentId, 777);
  assert.equal(state.isRowSaveFailed(slot), false);
  assert.equal(postCalls.length, 2);
});

test('clearing the patient name reverts auto-applied defaults and does NOT create a nameless appointment', async () => {
  const slot = makeEmptyRow({ time: '14:00' });
  const { state, postCalls } = createTimeHarness({
    rows: [slot],
    bookingRootSectionFilter: 'root-laser',
    bookingServiceFilter: 'sub-alex',
    bookingResourceFilter: 'doctor:7',
  });

  slot.lastname = 'ن';
  state.onPatientNameInput(slot);
  assert.deepEqual(slot.serviceTypes, ['root-laser']);
  assert.equal(slot.doctor, 'دکتر زرگنج');

  // User clears the name before save fires.
  slot.lastname = '';
  state.onPatientNameInput(slot);

  assert.deepEqual(slot.serviceTypes, []);
  assert.equal(slot.services[0].rootSectionId, '');
  assert.equal(slot.services[0].sectionId, '');
  assert.equal(slot.doctor, '');
  assert.equal(slot.services[0].doctor, '');
  assert.equal(state.rowHasAppointment(slot), false);

  const saved = await state.persistDirectAppointment(slot);
  assert.equal(saved, false);
  assert.equal(postCalls.length, 0);
});

test('changing filters and expanding/toggling days never mutates rows or triggers delete/wipe writes', async () => {
  const existing = makeEmptyRow({
    appointmentId: 901,
    lastname: 'مراجع قبلی',
    time: '09:30',
    serviceTypes: ['root-laser'],
    services: [{
      name: 'لیزر صورت',
      sectionId: 'sub-alex',
      rootSectionId: 'root-laser',
      cc: '',
      doctor: 'دکتر زرگنج',
      consultant: '',
      discount: '',
      addons: [],
    }],
  });
  const emptySlot = makeEmptyRow({ time: '10:00' });
  const { state, day, postCalls, deleteCalls } = createTimeHarness({
    rows: [existing, emptySlot],
    bookingRootSectionFilter: 'root-laser',
  });
  day.collapsed = true;
  let saveCalls = 0;
  const origSaveData = state.saveData;
  state.saveData = (...args) => {
    saveCalls += 1;
    return origSaveData(...args);
  };

  // getFilteredRows must NOT mutate _visibleIndex onto reactive rows.
  const visible = state.getFilteredRows(day);
  assert.equal(visible.length, 2);
  assert.equal('_visibleIndex' in existing, false);
  assert.equal('_visibleIndex' in emptySlot, false);

  // Expanding days for filter changes must suspend autosave.
  state.expandMatchingFilteredDays();
  assert.equal(day.collapsed, false);
  assert.equal(state.suspendScheduleAutosave, true);
  await state.$nextTick();
  assert.equal(state.suspendScheduleAutosave, false);

  // Switching filters and pruning never triggers writes or deletes.
  state.bookingRootSectionFilter = 'root-inject';
  state.prunePinnedFilterRows();
  assert.equal(state.getFilteredRows(day).length, 1); // Only emptySlot remains for root-inject
  assert.equal(saveCalls, 0);
  assert.equal(postCalls.length, 0);
  assert.equal(deleteCalls.length, 0);
});
