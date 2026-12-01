<template>
  <section class="roles-page" :class="{ embedded }" dir="rtl">
    <header class="roles-header">
      <button v-if="canEdit" class="primary-btn" type="button" @click="startCreateRole">+ نقش جدید</button>
    </header>

    <div v-if="loading" class="roles-loading">
      <span class="loader"></span>
      در حال دریافت نقش‌ها...
    </div>

    <template v-else>
      <div class="roles-layout">
        <aside class="role-list panel">
          <div class="panel-title">نقش‌های سیستم</div>
          <div
            v-for="role in roles"
            :key="role.id"
            class="role-list-item"
            :class="{ active: draft.id === role.id }"
          >
            <button type="button" class="role-list-select" @click="selectRole(role)">
              <span>{{ role.name }}</span>
              <small>{{ role.users_count }} کاربر</small>
            </button>
            <button
              v-if="canEdit"
              type="button"
              class="role-list-delete"
              title="حذف نقش"
              aria-label="حذف نقش"
              :disabled="role.protected || role.users_count > 0"
              @click.stop="removeListedRole(role)"
            >🗑</button>
          </div>
          <div v-if="!roles.length" class="empty-state">هنوز نقشی تعریف نشده است.</div>
        </aside>

        <main class="role-editor panel" v-lock-controls="!canEdit">
          <div class="editor-head">
            <div>
              <div class="panel-title">{{ draft.id ? 'ویرایش نقش' : 'تعریف نقش جدید' }}</div>
              <small v-if="draft.protected" class="protected-badge">نقش سیستمی</small>
            </div>
            <button
              v-if="draft.id"
              class="danger-link"
              type="button"
              :disabled="draft.protected || draft.users_count > 0"
              @click="removeRole"
            >حذف نقش</button>
          </div>

          <label class="field-label" for="role-name">نام نقش</label>
          <input id="role-name" v-model.trim="draft.name" class="text-input" type="text" placeholder="مثلاً مسئول پذیرش" :disabled="draft.protected" />

          <div class="permissions-title">
            <span>مجوزهای این نقش</span>
            <button class="text-btn" type="button" @click="toggleAllPermissions">
              {{ allPermissionsSelected ? 'لغو انتخاب همه' : 'انتخاب همه' }}
            </button>
          </div>

          <p class="section-help">برای هر ماژول ابتدا دسترسی اصلی را روشن کنید؛ سپس کنار هر مورد «فقط مشاهده» یا «مشاهده و ویرایش» را انتخاب کنید.</p>

          <div class="permission-groups">
            <article
              v-for="module in visibleModules"
              :key="module.key"
              class="permission-group"
              :class="{ 'is-off': module.permission && !hasPermission(module.permission) }"
            >
              <header class="group-title">
                <label v-if="module.permission" class="module-switch" :title="hasPermission(module.permission) ? 'غیرفعال کردن ماژول' : 'فعال کردن ماژول'">
                  <input type="checkbox" :checked="hasPermission(module.permission)" @change="setModule(module, $event.target.checked)" />
                  <span aria-hidden="true"></span>
                </label>
                <button type="button" class="module-toggle" data-keep-enabled :aria-expanded="isExpanded(module)" @click="toggleExpanded(module)">
                  <span>{{ module.label }}</span>
                  <small>{{ moduleSummary(module) }}</small>
                  <i :class="{ open: isExpanded(module) }" aria-hidden="true">⌄</i>
                </button>
              </header>
              <RolePermissionItems
                v-if="isExpanded(module) && module.items.length"
                :items="module.items"
                :disabled="Boolean(module.permission) && !hasPermission(module.permission)"
              />
            </article>
          </div>

          <p v-if="!canEdit" class="readonly-note">نقش‌ها برای شما فقط قابل مشاهده است.</p>
          <div v-if="canEdit" class="editor-actions">
            <button class="primary-btn" type="button" :disabled="saving" @click="saveRole">
              {{ saving ? 'در حال ذخیره...' : 'ذخیره نقش' }}
            </button>
          </div>
        </main>
      </div>

    </template>
  </section>
</template>

<script setup>
import { computed, onMounted, provide, ref } from "vue";
import axios from "axios";
import Swal from "sweetalert2";
import RolePermissionItems from "./RolePermissionItems.vue";
import { lockControls as vLockControls } from "@/utils/lockControls";
import { filterRolePermissionModules, itemPermissionNames, levelItems, modulePermissionNames, replaceVisiblePermissions } from "@/utils/rolePermissionModules";

const API_URL = "/api";
const props = defineProps({
  embedded: { type: Boolean, default: false },
  enabledFeatures: { type: Array, default: null },
  canEdit: { type: Boolean, default: true },
});
const loading = ref(true);
const saving = ref(false);
const roles = ref([]);
const permissionModules = ref([]);
const draft = ref(emptyDraft());
const expanded = ref(new Set());

function emptyDraft() {
  return { id: null, name: "", permissions: [], users_count: 0, protected: false };
}

const visibleModules = computed(() =>
  filterRolePermissionModules(permissionModules.value, props.enabledFeatures)
);
const allPermissionNames = computed(() => [...new Set(visibleModules.value.flatMap(modulePermissionNames))]);
const allPermissionsSelected = computed(() =>
  allPermissionNames.value.length > 0 && allPermissionNames.value.every(name => draft.value.permissions.includes(name))
);
const permissionSet = computed(() => new Set(draft.value.permissions));
const labels = computed(() => {
  const map = {};
  const walk = items => (items || []).forEach(item => {
    if (item.type === "toggle") map[item.name] = item.label;
    if (item.type === "section") walk(item.items);
  });
  permissionModules.value.forEach(module => {
    if (module.permission) map[module.permission] = module.label;
    walk(module.items);
  });
  return map;
});

function hasPermission(name) { return permissionSet.value.has(name); }
function setPermissions(add = [], remove = []) {
  const next = new Set(draft.value.permissions);
  remove.forEach(name => next.delete(name));
  add.forEach(name => next.add(name));
  draft.value.permissions = [...next];
}
function levelOf(item) {
  if (hasPermission(item.edit)) return "edit";
  return hasPermission(item.view) ? "view" : "none";
}
function setLevel(item, value) {
  if (value === "edit") setPermissions([item.view, item.edit]);
  else if (value === "view") setPermissions([item.view], [item.edit]);
  else setPermissions([], [item.view, item.edit]);
}
function choiceIndex(choice) {
  const all = new Set(choice.options.flatMap(option => option.permissions));
  const selected = draft.value.permissions.filter(name => all.has(name)).sort().join("|");
  const index = choice.options.findIndex(option => [...option.permissions].sort().join("|") === selected);
  if (index >= 0) return index;
  const empty = choice.options.findIndex(option => !option.permissions.length);
  return empty >= 0 ? empty : choice.options.length - 1;
}
function selectChoice(choice, index) {
  const option = choice.options[index];
  if (!option) return;
  setPermissions(option.permissions, choice.options.flatMap(item => item.permissions));
}
function sectionEnabled(section) { return !section.requires || hasPermission(section.requires); }
function setSectionLevel(section, value) { levelItems(section.items).forEach(item => setLevel(item, value)); }
// روشن‌کردن ماژول: دسترسی اصلی + «فقط مشاهده» برای اجزای سطح‌دار؛ بقیهٔ عملیات خاموش می‌ماند تا مدیر انتخاب کند.
function defaultModuleGrants(items) {
  return (items || []).flatMap(item => {
    if (item.type === "level") return [item.view];
    if (item.type === "section") return [...(item.requires ? [item.requires] : []), ...defaultModuleGrants(item.items)];
    return [];
  });
}
function setModule(module, checked) {
  if (checked) {
    const alreadyConfigured = modulePermissionNames(module).some(name => name !== module.permission && hasPermission(name));
    setPermissions([module.permission, ...(alreadyConfigured ? [] : defaultModuleGrants(module.items))]);
    expanded.value = new Set([...expanded.value, module.key]);
  } else {
    setPermissions([], modulePermissionNames(module));
  }
}
function isExpanded(module) { return expanded.value.has(module.key); }
function toggleExpanded(module) {
  const next = new Set(expanded.value);
  next.has(module.key) ? next.delete(module.key) : next.add(module.key);
  expanded.value = next;
}
function moduleSummary(module) {
  if (module.permission && !hasPermission(module.permission)) return "غیرفعال";
  const names = module.items.flatMap(itemPermissionNames);
  const granted = names.filter(hasPermission).length;
  return names.length ? `${granted.toLocaleString("fa-IR")} از ${names.length.toLocaleString("fa-IR")} مجوز` : "فعال";
}

provide("rolePermissionContext", {
  has: hasPermission,
  set: (name, checked) => checked ? setPermissions([name]) : setPermissions([], [name]),
  level: levelOf,
  setLevel,
  choiceIndex,
  selectChoice,
  sectionEnabled,
  setSectionLevel,
  labelFor: name => labels.value[name] || name,
});

function selectRole(role) {
  draft.value = {
    id: role.id,
    name: role.name,
    permissions: [...role.permissions],
    users_count: role.users_count,
    protected: role.protected,
  };
}
function startCreateRole() { draft.value = emptyDraft(); }
function toggleAllPermissions() {
  draft.value.permissions = replaceVisiblePermissions(
    draft.value.permissions,
    allPermissionNames.value,
    allPermissionsSelected.value ? [] : allPermissionNames.value
  );
}
function errorMessage(error, fallback) {
  const errors = error.response?.data?.errors;
  if (errors) return Object.values(errors).flat()[0] || fallback;
  return error.response?.data?.message || fallback;
}

async function loadData(preferredRoleId = null) {
  loading.value = true;
  try {
    const { data } = await axios.get(`${API_URL}/roles`);
    roles.value = data.roles || [];
    permissionModules.value = data.permission_modules || [];
    const role = roles.value.find(item => item.id === preferredRoleId) || roles.value[0];
    draft.value = role ? {
      id: role.id,
      name: role.name,
      permissions: [...role.permissions],
      users_count: role.users_count,
      protected: role.protected,
    } : emptyDraft();
  } catch (error) {
    Swal.fire({ icon: "error", title: "خطا", text: errorMessage(error, "دریافت نقش‌ها انجام نشد.") });
  } finally {
    loading.value = false;
  }
}

async function saveRole() {
  if (!draft.value.name) {
    Swal.fire({ icon: "warning", title: "نام نقش را وارد کنید" });
    return;
  }
  saving.value = true;
  try {
    const payload = { name: draft.value.name, permissions: draft.value.permissions };
    const response = draft.value.id
      ? await axios.put(`${API_URL}/roles/${draft.value.id}`, payload)
      : await axios.post(`${API_URL}/roles`, payload);
    await loadData(response.data.id);
    Swal.fire({ icon: "success", title: "نقش ذخیره شد", timer: 1400, showConfirmButton: false });
  } catch (error) {
    Swal.fire({ icon: "error", title: "خطا", text: errorMessage(error, "ذخیره نقش انجام نشد.") });
  } finally {
    saving.value = false;
  }
}

async function deleteRoleById(role) {
  if (!role?.id || role.protected || role.users_count > 0) return;
  const result = await Swal.fire({
    icon: "warning",
    title: `حذف نقش «${role.name}»؟`,
    text: "این عملیات قابل بازگشت نیست.",
    showCancelButton: true,
    confirmButtonText: "حذف",
    cancelButtonText: "انصراف",
  });
  if (!result.isConfirmed) return;
  try {
    await axios.delete(`${API_URL}/roles/${role.id}`);
    await loadData(draft.value.id === role.id ? null : draft.value.id);
    Swal.fire({ icon: "success", title: "نقش حذف شد", timer: 1200, showConfirmButton: false });
  } catch (error) {
    Swal.fire({ icon: "error", title: "خطا", text: errorMessage(error, "حذف نقش انجام نشد.") });
  }
}

async function removeRole() {
  if (!draft.value.id) return;
  await deleteRoleById({
    id: draft.value.id,
    name: draft.value.name,
    protected: draft.value.protected,
    users_count: draft.value.users_count,
  });
}

async function removeListedRole(role) {
  await deleteRoleById(role);
}

onMounted(() => loadData());
</script>

<style scoped>
.roles-page { min-height:100vh; padding:24px; color:#1f2937; background:#f6f8fc; font-family:"Vazir",sans-serif; }
.roles-page.embedded { min-height:auto; padding:0; background:transparent; }
.roles-header,.editor-head,.permissions-title { display:flex; align-items:center; justify-content:space-between; gap:16px; }
.roles-header { margin-bottom:22px; }
.section-help { margin:0; color:#6b7280; }
.roles-layout { display:grid; grid-template-columns:minmax(210px,260px) minmax(0,1fr); gap:18px; align-items:start; }
.panel { border:1px solid #e5e7eb; border-radius:18px; background:#fff; box-shadow:0 10px 30px rgba(31,41,55,.06); }
.role-list,.role-editor { padding:18px; }
.panel-title { font-size:17px; font-weight:800; margin-bottom:14px; }
.role-list-item { width:100%; display:flex; align-items:center; gap:6px; margin-bottom:7px; border-radius:12px; background:#f8fafc; color:#374151; }
.role-list-item.active { background:#eaf2ff; color:#1769d2; }
.role-list-select { flex:1; min-width:0; display:flex; justify-content:space-between; align-items:center; border:0; border-radius:12px; padding:11px 12px; background:transparent; color:inherit; font-family:inherit; cursor:pointer; }
.role-list-select small { color:#94a3b8; }
.role-list-delete { width:30px; height:30px; flex:0 0 30px; display:grid; place-items:center; margin-left:6px; border:0; border-radius:8px; background:transparent; color:#94a3b8; font-size:13px; cursor:pointer; }
.role-list-delete:hover:not(:disabled) { background:#fee2e2; color:#dc2626; }
.role-list-delete:disabled { opacity:.35; cursor:not-allowed; }
.field-label { display:block; margin:18px 0 7px; font-weight:700; }
.text-input { width:100%; border:1px solid #d7dee8; border-radius:11px; padding:11px 13px; font-family:inherit; outline:none; }
.text-input:focus { border-color:#3b82f6; box-shadow:0 0 0 3px rgba(59,130,246,.12); }
.permissions-title { margin:22px 0 12px; font-weight:800; }
.permission-groups { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; align-items:start; }
.permission-group { border:1px solid #e8edf4; border-radius:14px; padding:10px 12px; }
.permission-group.is-off { background:#fbfcfe; }
.group-title { display:flex; gap:10px; align-items:center; font-weight:800; }
.module-toggle { flex:1; display:flex; align-items:center; gap:8px; border:0; padding:4px 0; background:transparent; color:inherit; font:inherit; font-weight:800; text-align:right; cursor:pointer; }
.module-toggle small { margin-right:auto; color:#94a3b8; font-size:11px; font-weight:600; }
.module-toggle i { font-style:normal; color:#94a3b8; transition:transform .15s; }
.module-toggle i.open { transform:rotate(180deg); }
.module-switch { position:relative; flex:0 0 auto; width:36px; height:20px; cursor:pointer; }
.module-switch input { position:absolute; inset:0; opacity:0; margin:0; cursor:inherit; }
.module-switch span { position:absolute; inset:0; border-radius:999px; background:#cbd5e1; transition:background .15s; }
.module-switch span::after { content:""; position:absolute; top:2px; right:2px; width:16px; height:16px; border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.2); transition:transform .15s; }
.module-switch input:checked + span { background:#16a34a; }
.module-switch input:checked + span::after { transform:translateX(-16px); }
.module-switch input:focus-visible + span { box-shadow:0 0 0 3px rgba(22,163,74,.2); }
.permission-group :deep(.rp-items) { margin-top:8px; padding-top:8px; border-top:1px solid #eef2f7; }
.section-help { margin:-4px 0 12px !important; font-size:12.5px; }
.permission-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:9px; }
.permission-item,.user-role-list label { display:flex; gap:7px; align-items:center; font-size:13px; }
.primary-btn,.secondary-btn { border:0; border-radius:11px; padding:10px 16px; font-family:inherit; font-weight:700; cursor:pointer; }
.primary-btn { color:#fff; background:#2563eb; }
.secondary-btn { color:#1d4ed8; background:#eaf2ff; }
.primary-btn:disabled,.danger-link:disabled { opacity:.5; cursor:not-allowed; }
.text-btn,.danger-link { border:0; background:transparent; font-family:inherit; cursor:pointer; }
.text-btn { color:#2563eb; }
.danger-link { color:#dc2626; }
.readonly-note { margin:16px 0 0; color:#92400e; background:#fffbeb; border-radius:10px; padding:9px 12px; font-size:12.5px; }
.editor-actions { display:flex; justify-content:flex-end; margin-top:18px; }
.protected-badge { display:inline-block; color:#92400e; background:#fef3c7; border-radius:999px; padding:4px 9px; }
.roles-loading { min-height:260px; display:flex; align-items:center; justify-content:center; gap:10px; }
.loader { width:22px; height:22px; border:3px solid #dbe3ef; border-top-color:#2563eb; border-radius:50%; animation:spin .7s linear infinite; }
.empty-state { color:#94a3b8; padding:16px 4px; text-align:center; }
@keyframes spin { to { transform:rotate(360deg); } }
@media (max-width:1000px) { .permission-groups { grid-template-columns:1fr; } }
@media (max-width:700px) { .roles-page{padding:14px}.roles-layout{grid-template-columns:1fr}.permission-grid{grid-template-columns:1fr}.roles-header{align-items:flex-start;flex-direction:column} }
.permission-choice{margin:10px 0 0;padding:9px 11px;border:1px solid #fde68a;border-radius:10px;background:#fffbeb}
.permission-choice legend{padding:0 6px;color:#92400e;font-size:12px;font-weight:900}
.permission-choice-option{display:flex;align-items:center;gap:7px;padding:5px 2px;font-size:12px;cursor:pointer}
.permission-choice-option input{width:16px;height:16px;accent-color:#d97706}
</style>

<style>
/* Dark charcoal: roles-page */
html body.dark .roles-page,
html #app.dark .roles-page {
  background: #121316 !important;
  color: #e8eaed !important;
}
html body.dark .roles-page.embedded,
html #app.dark .roles-page.embedded {
  background: transparent !important;
}
html body.dark .roles-page .roles-header h1,
html body.dark .roles-page .panel-title,
html body.dark .roles-page .group-title,
html body.dark .roles-page .permissions-title,
html #app.dark .roles-page .roles-header h1,
html #app.dark .roles-page .panel-title,
html #app.dark .roles-page .group-title,
html #app.dark .roles-page .permissions-title {
  color: #f1f3f4 !important;
}
html body.dark .roles-page .roles-header p,
html body.dark .roles-page .section-help,
html body.dark .roles-page .role-list-item small,
html body.dark .roles-page .empty-state,
html body.dark .roles-page .field-label,
html #app.dark .roles-page .roles-header p,
html #app.dark .roles-page .section-help,
html #app.dark .roles-page .role-list-item small,
html #app.dark .roles-page .empty-state,
html #app.dark .roles-page .field-label {
  color: #9aa0a6 !important;
}
html body.dark .roles-page .panel,
html body.dark .roles-page .permission-group,
html body.dark .roles-page .permission-choice,
html #app.dark .roles-page .permission-group.is-off,
html body.dark .roles-page .permission-group.is-off,
html #app.dark .roles-page .panel,
html #app.dark .roles-page .permission-group,
html #app.dark .roles-page .permission-choice {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 10px 28px rgba(0,0,0,.32) !important;
  color: #e8eaed !important;
}
html body.dark .roles-page .role-list-item,
html #app.dark .roles-page .role-list-item {
  background: #22252d !important;
  color: #e8eaed !important;
}
html body.dark .roles-page .role-list-select,
html #app.dark .roles-page .role-list-select {
  color: inherit !important;
}
html body.dark .roles-page .role-list-item:hover,
html #app.dark .roles-page .role-list-item:hover {
  background: #2a2f3a !important;
}
html body.dark .roles-page .role-list-item.active,
html #app.dark .roles-page .role-list-item.active {
  background: #2a3a52 !important;
  color: #93c5fd !important;
}
html body.dark .roles-page .role-list-delete,
html #app.dark .roles-page .role-list-delete {
  color: #9aa0a6 !important;
}
html body.dark .roles-page .text-input,
html #app.dark .roles-page .text-input {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .roles-page .secondary-btn,
html body.dark .roles-page .text-btn,
html #app.dark .roles-page .secondary-btn,
html #app.dark .roles-page .text-btn {
  background: #22252d !important;
  color: #93c5fd !important;
}
html body.dark .roles-page .primary-btn,
html #app.dark .roles-page .primary-btn {
  background: #4f8cff !important;
  color: #fff !important;
}
html body.dark .roles-page .protected-badge,
html body.dark .roles-page .permission-choice legend,
html #app.dark .roles-page .protected-badge,
html #app.dark .roles-page .permission-choice legend {
  background: #3a3220 !important;
  color: #fbbf24 !important;
}
html body.dark .roles-page .permission-choice,
html #app.dark .roles-page .permission-choice {
  background: #2a2618 !important;
  border-color: #6b5a2e !important;
}
html body.dark .roles-page .permission-item,
html body.dark .roles-page .user-role-list label,
html body.dark .roles-page .permission-choice-option,
html #app.dark .roles-page .permission-item,
html #app.dark .roles-page .user-role-list label,
html #app.dark .roles-page .permission-choice-option {
  color: #e8eaed !important;
}
html body.dark .roles-page .danger-link,
html #app.dark .roles-page .danger-link {
  color: #f5a8a0 !important;
}
html body.dark .roles-page .loader,
html #app.dark .roles-page .loader {
  border-color: #3a3f4a !important;
  border-top-color: #4f8cff !important;
}
</style>
