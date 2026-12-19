import test from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { CENTRAL_MODULES, STORE_MODULES } from '../src/central/data/store-modules.js'

const read = path => readFile(new URL(`../src/${path}`, import.meta.url), 'utf8')

test('static module metadata carries no price', () => {
  assert.ok(STORE_MODULES.length > 10)
  for (const module of [...STORE_MODULES, ...CENTRAL_MODULES]) {
    assert.ok(!('price' in module) && !('periods' in module), module.key || module.id)
  }
})

test('store, service page and central panel never fall back to static modules', async () => {
  const [store, app, central, manager, catalog] = await Promise.all(['components/Store.vue', 'App.vue', 'components/CentralAdmin.vue', 'central/components/CentralTenantManager.vue', 'central/components/CentralModules.vue'].map(read))
  assert.doesNotMatch(store, /withStoreImages\(STORE_MODULES\)/)
  assert.match(store, /this\.items = \[\]/)
  assert.match(app, /return this\.storeCatalog\.filter/)
  for (const source of [central, manager, catalog]) assert.doesNotMatch(source, /CENTRAL_MODULES/)
})
