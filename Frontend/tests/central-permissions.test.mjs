import test from 'node:test';
import assert from 'node:assert/strict';
import { adminCan, canOpenTab } from '../src/central/data/permissions.js';

test('podcast-only user opens nothing but the podcast tab', () => {
  const user = { is_super: false, permissions: ['podcast'] };
  const tabs = ['dashboard', 'packages', 'storage', 'modules', 'ai', 'newsite', 'sites', 'users', 'podcast'];
  assert.deepEqual(tabs.filter((tab) => canOpenTab(user, tab)), ['podcast']);
  assert.equal(adminCan(user, 'podcast_settings'), false);
});

test('super admin opens every tab and nobody is allowed when signed out', () => {
  assert.equal(canOpenTab({ is_super: true, permissions: [] }, 'users'), true);
  assert.equal(canOpenTab(null, 'podcast'), false);
});
