<template>
  <div class="rp-items">
    <template v-for="(item, index) in items" :key="itemKey(item, index)">
      <section v-if="item.type === 'section'" class="rp-section" :class="{ locked: !ctx.sectionEnabled(item) }">
        <header class="rp-section-head">
          <span>{{ item.label }}</span>
          <small v-if="!ctx.sectionEnabled(item)">ابتدا «{{ ctx.labelFor(item.requires) }}» را فعال کنید</small>
          <div v-else-if="hasLevels(item)" class="rp-bulk" role="group" :aria-label="`تنظیم گروهی ${item.label}`">
            <button type="button" :disabled="disabled" @click="ctx.setSectionLevel(item, 'none')">هیچ</button>
            <button type="button" :disabled="disabled" @click="ctx.setSectionLevel(item, 'view')">همه مشاهده</button>
            <button type="button" :disabled="disabled" @click="ctx.setSectionLevel(item, 'edit')">همه ویرایش</button>
          </div>
        </header>
        <RolePermissionItems :items="item.items" :disabled="disabled || !ctx.sectionEnabled(item)" />
      </section>

      <div v-else class="rp-row" :class="{ muted: disabled }">
        <span class="rp-label">{{ item.label }}</span>

        <label v-if="item.type === 'toggle'" class="rp-switch" :title="ctx.has(item.name) ? 'فعال' : 'غیرفعال'">
          <input type="checkbox" :checked="ctx.has(item.name)" :disabled="disabled" @change="ctx.set(item.name, $event.target.checked)">
          <span aria-hidden="true"></span>
        </label>

        <select
          v-else-if="item.type === 'level'"
          class="rp-level"
          :class="`is-${ctx.level(item)}`"
          :value="ctx.level(item)"
          :disabled="disabled"
          :aria-label="`سطح دسترسی ${item.label}`"
          @change="ctx.setLevel(item, $event.target.value)"
        >
          <option value="none">بدون دسترسی</option>
          <option value="view">فقط مشاهده</option>
          <option value="edit">مشاهده و ویرایش</option>
        </select>

        <select
          v-else-if="item.type === 'choice'"
          class="rp-level rp-choice"
          :value="ctx.choiceIndex(item)"
          :disabled="disabled"
          :aria-label="item.label"
          @change="ctx.selectChoice(item, Number($event.target.value))"
        >
          <option v-for="(option, optionIndex) in item.options" :key="optionIndex" :value="optionIndex">{{ option.label }}</option>
        </select>
      </div>
    </template>
  </div>
</template>

<script setup>
import { inject } from "vue";
import { levelItems } from "@/utils/rolePermissionModules";

defineOptions({ name: "RolePermissionItems" });
defineProps({
  items: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
});

const ctx = inject("rolePermissionContext");
const hasLevels = (section) => levelItems(section.items).length > 1;
const itemKey = (item, index) => item.name || item.view || item.key || `${item.type}-${item.label}-${index}`;
</script>

<style scoped>
.rp-items { display:grid; gap:2px; }
.rp-row { display:flex; align-items:center; justify-content:space-between; gap:10px; min-height:34px; padding:3px 6px; border-radius:8px; }
.rp-row:hover { background:#f8fafc; }
.rp-row.muted { opacity:.55; }
.rp-label { font-size:12.5px; color:#334155; line-height:1.6; }
.rp-level { flex:0 0 auto; min-width:118px; height:26px; padding:0 8px; border:1px solid #e2e8f0; border-radius:999px; background:#f8fafc; color:#64748b; font:inherit; font-size:11.5px; cursor:pointer; outline:none; }
.rp-level:focus-visible { border-color:#93c5fd; box-shadow:0 0 0 3px rgba(59,130,246,.12); }
.rp-level.is-view { color:#1d4ed8; background:#eff6ff; border-color:#bfdbfe; }
.rp-level.is-edit { color:#047857; background:#ecfdf5; border-color:#a7f3d0; }
.rp-choice { min-width:170px; max-width:58%; color:#334155; }
.rp-level:disabled { cursor:not-allowed; }
.rp-switch { position:relative; flex:0 0 auto; width:32px; height:18px; cursor:pointer; }
.rp-switch input { position:absolute; inset:0; opacity:0; margin:0; cursor:inherit; }
.rp-switch span { position:absolute; inset:0; border-radius:999px; background:#cbd5e1; transition:background .15s; }
.rp-switch span::after { content:""; position:absolute; top:2px; right:2px; width:14px; height:14px; border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.2); transition:transform .15s; }
.rp-switch input:checked + span { background:#2563eb; }
.rp-switch input:checked + span::after { transform:translateX(-14px); }
.rp-switch input:focus-visible + span { box-shadow:0 0 0 3px rgba(59,130,246,.2); }
.rp-switch input:disabled + span { opacity:.6; }
.rp-section { margin:6px 0 4px; padding:8px; border:1px dashed #e2e8f0; border-radius:10px; }
.rp-section.locked { opacity:.6; }
.rp-section-head { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:4px; padding:0 4px; }
.rp-section-head > span { font-size:12px; font-weight:800; color:#475569; }
.rp-section-head small { font-size:11px; color:#94a3b8; }
.rp-bulk { display:inline-flex; gap:4px; }
.rp-bulk button { border:0; border-radius:999px; padding:3px 9px; background:#f1f5f9; color:#475569; font:inherit; font-size:11px; cursor:pointer; }
.rp-bulk button:hover:not(:disabled) { background:#e2e8f0; }
.rp-bulk button:disabled { opacity:.5; cursor:not-allowed; }
@media (max-width:700px) { .rp-row { flex-wrap:wrap; } .rp-choice { max-width:100%; } }
</style>

<style>
html body.dark .rp-row:hover, html #app.dark .rp-row:hover { background:#22252d !important; }
html body.dark .rp-label, html #app.dark .rp-label { color:#e8eaed !important; }
html body.dark .rp-section, html #app.dark .rp-section { border-color:#3a3f4a !important; }
html body.dark .rp-section-head > span, html #app.dark .rp-section-head > span { color:#c5cad3 !important; }
html body.dark .rp-level, html #app.dark .rp-level,
html body.dark .rp-bulk button, html #app.dark .rp-bulk button { background:#22252d !important; border-color:#3a3f4a !important; color:#c5cad3 !important; }
html body.dark .rp-level.is-view, html #app.dark .rp-level.is-view { background:#1e2a44 !important; border-color:#2f4a7a !important; color:#93c5fd !important; }
html body.dark .rp-level.is-edit, html #app.dark .rp-level.is-edit { background:#14352a !important; border-color:#1f5c45 !important; color:#86efac !important; }
html body.dark .rp-switch span, html #app.dark .rp-switch span { background:#3a3f4a !important; }
html body.dark .rp-switch input:checked + span, html #app.dark .rp-switch input:checked + span { background:#4f8cff !important; }
</style>
