import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('../src/components/Time.vue', import.meta.url), 'utf8');

function timelineServiceText(row) {
  const expandedServices = (row.services || []).flatMap(service => [
    service,
    ...(service.addons || []).map(addon => ({ ...addon, isAddon: true })),
  ]);
  const names = [...new Set(
    expandedServices
      .map(service => String(service?.name || '').trim())
      .filter(Boolean)
  )];
  return names.length ? names.slice(0, 2).join('، ') : (row?.description || 'بدون خدمت');
}

test('timeline cards render registered service names, not inventory tags', () => {
  assert.match(
    source,
    /timelineServiceText\(row\)[\s\S]*?map\(service => String\(service\?\.name \|\| ''\)\.trim\(\)\)/
  );
  assert.doesNotMatch(
    source,
    /timelineServiceText\(row\)[\s\S]*?flatMap\(service => this\.serviceTagsFor\(service\.name\)\)/
  );
});

test('timelineServiceText joins unique service names and falls back when empty', () => {
  assert.equal(
    timelineServiceText({
      services: [
        { name: 'بوتاکس پیشانی', addons: [{ name: 'مزوتراپی' }] },
        { name: 'بوتاکس پیشانی' },
        { name: '  ' },
      ],
    }),
    'بوتاکس پیشانی، مزوتراپی'
  );

  assert.equal(
    timelineServiceText({ services: [{ name: '' }], description: 'یادداشت نوبت' }),
    'یادداشت نوبت'
  );

  assert.equal(
    timelineServiceText({ services: [] }),
    'بدون خدمت'
  );
});
