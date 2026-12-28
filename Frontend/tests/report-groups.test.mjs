import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

const script = readFileSync(new URL('../src/components/NativeStaticReports.vue', import.meta.url), 'utf8')
  .split('<script>')[1].split('</script>')[0];
const importedNames = [...script.matchAll(/^import (.*) from/gm)].flatMap(match => match[1].match(/\w+/g));
const source = script
  .replace(/^import .*$/gm, '').replace('export default', 'globalThis.component =');

function setup(financeKeys = null) {
  const store = {};
  const localStorage = { getItem: key => store[key] ?? null, setItem: (key, value) => { store[key] = value; } };
  const context = vm.createContext({ axios: { get: async () => ({ data: {} }) }, console: { warn() {} }, setTimeout, clearTimeout, localStorage });
  for (const name of importedNames) if (!(name in context)) context[name] = () => ({});
  const code = financeKeys
    ? source.replace(/(id: 'finance', title: 'مالی', keys: )\[[^\]]*\]/, `$1${JSON.stringify(financeKeys)}`)
    : source;
  vm.runInContext(code, context);
  const component = context.component;
  const open = () => {
    const state = component.data.call({});
    for (const [key, value] of Object.entries(component.methods)) state[key] = value.bind(state);
    return { state, view: () => component.computed.v.call(state) };
  };
  return { ...open(), reopen: open };
}

test('reports page has the five groups in the requested order', () => {
  const titles = Array.from(setup().view().dashGroups, group => group.title);
  assert.deepEqual(titles, ['مالی', 'منابع انسانی', 'رسانه', 'عملکرد فروش', 'غیره']);
});

test('grouped dashboards follow their group arrow while ungrouped ones stay visible', () => {
  const { state, view, reopen } = setup(['sales', 'bills']);
  assert.equal(view().dsp.sales, 'none');
  assert.equal(view().dsp.city, 'flex');

  state.toggleReportGroup('finance');
  const opened = view();
  assert.equal(opened.dsp.sales, 'flex');
  assert.equal(opened.dsp.bills, 'flex');
  assert.ok(opened.o.sales > opened.dashGroups[0].order && opened.o.bills < opened.dashGroups[1].order);
  assert.ok(opened.o.city > opened.ungroupedOrder);
  assert.equal(opened.keyByOrder[opened.o.bills], 'bills');
  assert.equal(reopen().view().dashGroups[0].open, true);

  state.toggleReportGroup('finance');
  assert.equal(view().dsp.bills, 'none');
});

test('a dashboard hidden by the user stays hidden in an open group', () => {
  const { state, view } = setup(['sales']);
  state.toggleReportGroup('finance');
  view().hide.sales();
  assert.equal(view().dsp.sales, 'none');
  assert.equal(view().dashGroups[0].count, 0);
});

test('module dashboards exist only with the purchased module and its report permission', () => {
  const titles = view => Array.from(view().dashList, item => item.t);
  const { state, view } = setup();
  assert.ok(!titles(view).includes('تسک‌ها') && !titles(view).includes('لندینگ‌ها'));

  state.modules = ['staff_tasks', 'service_landing'];
  state.permissions = ['staff_tasks.report'];
  assert.ok(titles(view).includes('تسک‌ها'));
  assert.ok(!titles(view).includes('لندینگ‌ها'));

  state.permissions = ['staff_tasks.report', 'landing.report'];
  state.toggleReportGroup('hr');
  assert.equal(view().dsp.tasks, 'flex');
  assert.equal(view().dsp.landings, 'none');
  state.toggleReportGroup('media');
  assert.equal(view().dsp.landings, 'flex');
  assert.ok(view().o.tasks < view().dashGroups[2].order && view().o.landings > view().dashGroups[2].order);

  state.modules = [];
  assert.equal(view().dsp.tasks, 'none');
  assert.equal(view().dsp.landings, 'none');
});
