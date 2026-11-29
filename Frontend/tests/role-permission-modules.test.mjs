import assert from "node:assert/strict";
import test from "node:test";
import {
  filterRolePermissionModules,
  modulePermissionNames,
  replaceVisiblePermissions,
} from "../src/utils/rolePermissionModules.js";
import { access } from "../src/utils/access.js";

const modules = [
  { key: "patients", feature: "patients", permission: "patients.view", items: [
    { type: "toggle", name: "patients.create", label: "تشکیل" },
    { type: "section", label: "پروفایل", requires: "patients.open", items: [
      { type: "level", view: "patients.wallet.view", edit: "patients.wallet", feature: "wallet", label: "کیف پول" },
      { type: "level", view: "patients.profile.photos.view", edit: "patients.profile.photos.edit", label: "عکس‌ها" },
    ] },
  ] },
  { key: "booking", feature: "booking", permission: "appointments.view", items: [] },
  { key: "gallery", feature: "gallery", permission: "photos.view", items: [] },
  { key: "leads", feature: null, permission: null, items: [
    { type: "choice", key: "leads_scope", options: [
      { label: "همه", permissions: ["leads.view", "leads.view_all"] },
      { label: "خود", permissions: ["leads.view"] },
      { label: "غیرفعال", permissions: [] },
    ] },
  ] },
];

test("modules and items whose features are not enabled are hidden", () => {
  const filtered = filterRolePermissionModules(modules, ["patients", "booking"]);
  assert.deepEqual(filtered.map(module => module.key), ["patients", "booking", "leads"]);
  const profile = filtered[0].items[1];
  assert.deepEqual(profile.items.map(item => item.view), ["patients.profile.photos.view"]);
});

test("without a feature list every module stays visible", () => {
  assert.equal(filterRolePermissionModules(modules, null).length, modules.length);
});

test("module permission names include nested sections and choices", () => {
  assert.deepEqual(modulePermissionNames(modules[0]), [
    "patients.view", "patients.create", "patients.open", "patients.wallet.view", "patients.wallet",
    "patients.profile.photos.view", "patients.profile.photos.edit",
  ]);
  assert.deepEqual(modulePermissionNames(modules[3]), ["leads.view", "leads.view_all"]);
});

test("select all preserves permissions hidden by disabled modules", () => {
  assert.deepEqual(
    replaceVisiblePermissions(["patients.view", "photos.view"], ["patients.view"], []),
    ["photos.view"],
  );
});

test("access helper reads levels and edit implies view", () => {
  const can = access(["appointments.columns.phone.edit", "patients.view"]);
  assert.equal(can.has("patients.view"), true);
  assert.equal(can.level("appointments.columns.phone"), "edit");
  assert.equal(can.view("appointments.columns.phone"), true);
  assert.equal(can.level("appointments.columns.services"), "none");
  assert.equal(can.any("x", "patients.view"), true);
});
