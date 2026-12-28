import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const admin = readFileSync(new URL('../src/components/CentralAdmin.vue', import.meta.url), 'utf8');
const manager = readFileSync(new URL('../src/central/components/CentralTenantManager.vue', import.meta.url), 'utf8');

test('central site creation polls provision progress instead of waiting on one request', () => {
  assert.match(admin, /\/central-api\/tenants\/provisions\/\$\{id\}/);
  assert.match(admin, /data\.provision\.status === "completed"/);
  assert.match(admin, /watchProvision\(data\.provision\.id\)/);
  assert.match(manager, /ساخت سایت در پس‌زمینه ادامه دارد/);
  assert.match(manager, /retry-provision/);
});
