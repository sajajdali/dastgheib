<template>
  <div class="central-view central-stack">
    <header class="central-page-intro">
      <div>
        <div class="central-section-title">ماژول‌های نوبت‌دهی</div>
        <div class="central-section-subtitle">قیمت و نمایش هر ماژول در فروشگاه همهٔ مراکز از همین‌جا تعیین می‌شود؛ {{ storeCountLabel }}</div>
      </div>
      <div v-if="loaded" class="cm-head-actions">
        <label class="central-check">
          <input :checked="allVisible" type="checkbox" :disabled="saving" @change="toggleAllVisible" />
          نمایش همه در فروشگاه
        </label>
        <label class="central-check">
          <input :checked="allEnabled" type="checkbox" :disabled="saving" @change="toggleAll" />
          فعال‌سازی همه
        </label>
        <button class="central-button" type="button" :disabled="saving" @click="emitSave">
          {{ saving ? "در حال ذخیره..." : "ذخیره در دیتابیس مرکزی" }}
        </button>
      </div>
    </header>

    <p v-if="message" class="central-message">{{ message }}</p>
    <p v-if="error" class="central-error">{{ error }}</p>

    <section v-if="loaded" class="central-panel cm-editor">
      <div class="cm-editor-head">
        <div class="central-section-title">{{ editingModuleId ? "ویرایش امکان" : "افزودن امکان" }}</div>
        <div class="central-section-subtitle">نام، دوره‌های فروش و قیمت هر دوره را مشخص کنید</div>
      </div>

      <form class="cm-form" @submit.prevent="saveModule">
        <label class="central-form-label cm-name-field">
          نام امکان
          <input v-model.trim="moduleForm.name" class="central-input" placeholder="مثلا باشگاه مشتریان" required />
        </label>

        <div class="cm-period-grid">
          <label
            v-for="period in periodOptions"
            :key="period.key"
            class="cm-period-card"
            :class="{ active: moduleForm.periods[period.key].enabled }"
          >
            <span class="cm-period-top">
              <input v-model="moduleForm.periods[period.key].enabled" type="checkbox" />
              <strong>{{ period.label }}</strong>
            </span>
            <input
              v-model.number="moduleForm.periods[period.key].price"
              class="central-input"
              type="number"
              min="0"
              step="1000"
              :disabled="!moduleForm.periods[period.key].enabled"
              placeholder="قیمت تومان"
            />
          </label>
        </div>

        <div class="central-actions">
          <button class="central-button" type="submit">{{ editingModuleId ? "ذخیره تغییرات" : "افزودن امکان" }}</button>
          <button v-if="editingModuleId" class="central-button secondary" type="button" @click="resetForm">انصراف</button>
        </div>
      </form>
    </section>

    <section class="cm-list">
      <article v-for="module in visibleModules" :key="module.id" class="cm-row" :class="{ disabled: !module.enabled || !module.store_visible }">
        <div class="cm-row-main">
          <div class="cm-row-title">{{ module.name }}</div>
          <div class="cm-row-price">{{ primaryPriceLabel(module) }}</div>
          <div class="cm-row-meta">
            <span
              v-for="period in normalizedPeriods(module)"
              :key="`${module.id}-${period.key}`"
              class="cm-meta-chip"
            >
              {{ period.label }} · {{ formatMoney(period.price) }}
            </span>
            <span class="cm-meta-chip" :class="{ muted: !module.store_visible || !module.enabled }">{{ storeStatus(module) }}</span>
          </div>
        </div>
        <div class="cm-row-actions">
          <button class="central-button secondary compact" type="button" @click="editModule(module)">ویرایش</button>
          <button class="central-button danger compact" type="button" @click="removeModule(module)">حذف</button>
          <label class="cm-switch-field" :title="module.store_locked ? 'این ماژول فقط از بخش سایت‌ها برای هر مرکز روشن می‌شود' : 'نمایش ماژول در فروشگاه مراکز'">
            نمایش در فروشگاه
            <span class="central-switch">
              <input v-model="module.store_visible" type="checkbox" :disabled="saving || module.store_locked" @change="emitSave" />
              <span></span>
            </span>
          </label>
          <label class="cm-switch-field" title="خاموش: در فروشگاه «درحال پیاده‌سازی» دیده می‌شود و قابل خرید نیست">
            فعال
            <span class="central-switch">
              <input v-model="module.enabled" type="checkbox" :disabled="saving" @change="emitSave" />
              <span></span>
            </span>
          </label>
        </div>
      </article>
      <div v-if="!loaded" class="central-empty">
        قیمت‌ها از دیتابیس مرکزی دریافت نشده است.
        <button class="central-button secondary compact" type="button" @click="emit('reload')">دریافت دوباره</button>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from "vue";

defineProps({
  saving: { type: Boolean, default: false },
  message: { type: String, default: "" },
  error: { type: String, default: "" },
});
const emit = defineEmits(["save", "reload"]);
const modules = defineModel({ type: Array, required: true });
const editingModuleId = ref("");
const periodOptions = [
  { key: "one_time", label: "یک‌باره" },
  { key: "monthly", label: "ماهانه" },
  { key: "quarterly", label: "۳ ماهه" },
  { key: "semiannual", label: "۶ ماهه" },
  { key: "annual", label: "۱ ساله" },
];
const moduleForm = reactive(defaultModuleForm());

const visibleModules = computed(() => Array.isArray(modules.value) ? modules.value : []);
const loaded = computed(() => visibleModules.value.length > 0);
const allEnabled = computed(() => visibleModules.value.length > 0 && visibleModules.value.every((module) => module.enabled));

const sellable = computed(() => visibleModules.value.filter((module) => !module.store_locked));
const allVisible = computed(() => sellable.value.length > 0 && sellable.value.every((module) => module.store_visible));
const storeCountLabel = computed(() => `${sellable.value.filter((module) => module.store_visible).length.toLocaleString("fa-IR")} ماژول در فروشگاه دیده می‌شود`);

function storeStatus(module) {
  if (module.store_locked) return "فروشگاهی نیست؛ از بخش سایت‌ها روشن می‌شود";
  if (!module.store_visible) return "پنهان از فروشگاه";
  return module.enabled ? "در فروشگاه، قابل خرید" : "در فروشگاه، درحال پیاده‌سازی";
}

function toggleAllVisible(event) {
  modules.value = visibleModules.value.map((module) => (module.store_locked ? module : { ...module, store_visible: event.target.checked }));
  emitSave();
}

function defaultModuleForm() {
  return {
    name: "",
    periods: defaultPeriods(),
  };
}

function defaultPeriods() {
  return Object.fromEntries(periodOptions.map((period) => [period.key, { enabled: period.key === "one_time", price: 0 }]));
}

function emitSave() {
  emit("save", visibleModules.value.map((module) => ({ ...module })));
}

function toggleAll(event) {
  modules.value = visibleModules.value.map((module) => ({ ...module, enabled: event.target.checked }));
  emitSave();
}

function saveModule() {
  const periods = formPeriods();
  if (!periods.length) {
    window.alert("حداقل یک دوره فروش را برای این امکان فعال کنید.");
    return;
  }

  const payload = {
    id: editingModuleId.value || moduleId(moduleForm.name),
    name: moduleForm.name.trim(),
    price: Number(periods.find((period) => period.key === "one_time")?.price ?? periods[0]?.price ?? 0),
    periods,
    enabled: true,
    store_visible: true,
  };

  if (editingModuleId.value) {
    modules.value = modules.value.map((module) => module.id === editingModuleId.value
      ? { ...module, name: payload.name, price: payload.price, periods: payload.periods }
      : module);
  } else {
    modules.value = [...modules.value, uniqueModule(payload)];
  }

  resetForm();
  emitSave();
}

function editModule(module) {
  editingModuleId.value = module.id;
  moduleForm.name = module.name;
  moduleForm.periods = periodsToForm(module);
}

function removeModule(module) {
  if (!window.confirm(`امکان ${module.name} حذف شود؟`)) return;
  modules.value = modules.value.filter((item) => item.id !== module.id);
  if (editingModuleId.value === module.id) resetForm();
  emitSave();
}

function resetForm() {
  editingModuleId.value = "";
  Object.assign(moduleForm, defaultModuleForm());
}

function formPeriods() {
  return periodOptions
    .filter((period) => moduleForm.periods[period.key]?.enabled)
    .map((period) => ({
      key: period.key,
      label: period.label,
      price: Number(moduleForm.periods[period.key]?.price || 0),
    }));
}

function periodsToForm(module) {
  const next = defaultPeriods();
  normalizedPeriods(module).forEach((period) => {
    if (!next[period.key]) return;
    next[period.key] = { enabled: true, price: Number(period.price || 0) };
  });
  return next;
}

function normalizedPeriods(module) {
  if (Array.isArray(module.periods) && module.periods.length) {
    return module.periods.map((period) => ({
      key: period.key,
      label: period.label || periodOptions.find((item) => item.key === period.key)?.label || period.key,
      price: Number(period.price || 0),
    }));
  }

  return [{ key: "one_time", label: "یک‌باره", price: Number(module.price || 0) }];
}

function primaryPriceLabel(module) {
  const periods = normalizedPeriods(module);
  const oneTime = periods.find((period) => period.key === "one_time");
  const primary = oneTime || periods[0];
  if (!primary) return "بدون قیمت";
  return `${primary.label}: ${formatMoney(primary.price)}`;
}

function moduleId(name) {
  const base = String(name || "")
    .trim()
    .toLowerCase()
    .replace(/\s+/g, "-")
    .replace(/[^a-z0-9آ-ی_-]/g, "");

  return base || `feature-${Date.now()}`;
}

function uniqueModule(module) {
  if (!modules.value.some((item) => item.id === module.id)) return module;
  return { ...module, id: `${module.id}-${Date.now()}` };
}

function formatMoney(value) {
  const amount = Number(value || 0);
  return amount === 0 ? "رایگان" : `${amount.toLocaleString("fa-IR")} تومان`;
}
</script>

<style scoped>
.cm-head-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.cm-editor {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.cm-editor-head .central-section-subtitle {
  margin-top: 4px;
}
.cm-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.cm-name-field {
  max-width: 420px;
}
.cm-period-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 10px;
}
.cm-period-card {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 12px;
  background: #f8fbfb;
  cursor: pointer;
}
.cm-period-card.active {
  border-color: #9fd5cb;
  background: #ecfdf9;
}
.cm-period-top {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
}
.cm-period-top strong {
  font-weight: 900;
  color: var(--central-ink, #14221f);
}
.cm-period-card input[type="checkbox"] {
  accent-color: var(--central-green, #0d6b63);
}
.cm-period-card .central-input {
  min-height: 38px;
}

.cm-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.cm-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 16px 18px;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 14px;
  background: #fff;
  box-shadow: var(--central-shadow, 0 1px 0 rgba(20, 34, 31, 0.04));
}
.cm-row.disabled {
  opacity: 0.72;
}
.cm-row-main {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
  flex: 1;
}
.cm-row-title {
  font-size: 15px;
  font-weight: 900;
  color: var(--central-ink, #14221f);
  letter-spacing: -0.01em;
}
.cm-row-price {
  font-size: 14px;
  font-weight: 900;
  color: var(--central-green, #0d6b63);
}
.cm-row-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 4px;
}
.cm-meta-chip {
  display: inline-flex;
  align-items: center;
  min-height: 26px;
  padding: 0 10px;
  border-radius: 8px;
  background: #eef5f3;
  color: #3d5c56;
  font-size: 11.5px;
  font-weight: 800;
}
.cm-meta-chip.muted {
  background: #f1f5f4;
  color: var(--central-muted, #6f8480);
}
.cm-row-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: none;
}
.cm-switch-field {
  display: inline-flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-inline-start: 6px;
  color: #3d5c56;
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
}
.cm-switch-field:focus-within .central-switch > span {
  outline: 2px solid #5eead4;
  outline-offset: 2px;
}
.cm-switch-field:has(input:disabled) {
  opacity: 0.5;
  cursor: default;
}

@media (max-width: 1000px) {
  .cm-period-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
@media (max-width: 700px) {
  .cm-period-grid {
    grid-template-columns: 1fr 1fr;
  }
  .cm-row,
  .cm-row-actions {
    flex-direction: column;
    align-items: stretch;
  }
  .central-page-intro {
    align-items: stretch;
  }
}
@media (max-width: 480px) {
  .cm-period-grid {
    grid-template-columns: 1fr;
  }
}
</style>
