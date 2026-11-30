<template>
  <div class="central-view">
    <section v-if="mode === 'newsite'" class="central-layout-grid">
      <form class="central-panel central-form-panel" @submit.prevent="submitTenant">
        <div class="central-section-title">اطلاعات سایت جدید</div>
        <label class="central-form-label">
          نام شعبه
          <input v-model.trim="form.name" class="central-input" placeholder="مثلا کلینیک سعادت" required />
        </label>
        <label class="central-form-label">
          شناسه سیستم
          <input v-model.trim="form.id" class="central-input central-ltr" placeholder="clinic7" pattern="[a-z0-9][a-z0-9_-]*" required />
        </label>
        <label class="central-form-label">
          دامنه
          <input v-model.trim="form.domain" class="central-input central-ltr" placeholder="clinic7.localhost" required />
        </label>
        <label class="central-form-label">
          بسته زمانی
          <select v-model="form.planId" class="central-select">
            <option value="">بدون بسته</option>
            <option v-for="plan in plans" :key="plan.id" :value="plan.id">
              {{ plan.name }} - {{ formatMoney(plan.base_price) }}
            </option>
          </select>
        </label>
        <label class="central-form-label">
          تعداد کاربران سیستم
          <input v-model.number="form.userCount" class="central-input" type="number" min="1" required />
        </label>
        <label class="central-form-label">
          فضای پایه سایت (گیگابایت)
          <input v-model.number="form.storageQuotaGb" class="central-input" type="number" min="0" max="10000" required />
        </label>
        <div class="central-section-title" style="margin-top:8px;">حساب مالک سایت</div>
        <label class="central-form-label">
          نام نمایشی مالک
          <input v-model.trim="form.ownerName" class="central-input" placeholder="مثلاً مدیر کل" />
        </label>
        <label class="central-form-label">
          نام کاربری مالک
          <input v-model.trim="form.ownerUsername" class="central-input central-ltr" placeholder="موبایل، ایمیل یا نام کاربری" required autocomplete="off" />
        </label>
        <label class="central-form-label">
          رمز عبور مالک
          <input v-model="form.ownerPassword" class="central-input central-ltr" type="password" placeholder="حداقل ۴ کاراکتر" required minlength="4" autocomplete="new-password" />
        </label>
        <label class="central-check">
          <input v-model="form.seed" type="checkbox" />
          نقش‌ها و دسترسی‌های اولیه را هم بساز
        </label>
        <p v-if="error" class="central-error">{{ error }}</p>
        <p v-if="message" class="central-message">{{ message }}</p>
        <div class="central-cost-summary">
          <div class="central-small"><span>هزینه بسته زمانی</span><span>{{ formatMoney(selectedPlanPrice) }}</span></div>
          <div class="central-small"><span>هزینه کاربران اضافه</span><span>{{ formatMoney(extraUsersTotal) }}</span></div>
          <div class="central-small"><span>تعداد امکانات انتخابی</span><span>{{ formatNumber(selectedModules.length) }}</span></div>
          <div class="central-small"><span>هزینه امکانات یک‌باره</span><span>{{ formatMoney(estimatedModuleTotal) }}</span></div>
          <div class="central-card-price"><span>جمع تخمینی</span><span>{{ formatMoney(estimatedTotal) }}</span></div>
        </div>
        <button class="central-button" type="submit" :disabled="saving">
          {{ saving ? "در حال ایجاد..." : "ثبت سایت جدید" }}
        </button>
      </form>

      <section class="central-panel">
        <div class="central-panel-head">
          <div>
            <div class="central-section-title">امکانات سایت</div>
            <div class="central-section-subtitle">امکانات خرید اولیه سایت را انتخاب کنید</div>
          </div>
          <label class="central-check">
            <input :checked="allSelectableModulesSelected" type="checkbox" @change="toggleAllSelectableModules" />
            انتخاب همه
          </label>
        </div>
        <div class="central-module-select-grid">
          <label
            v-for="module in enabledModules"
            :key="module.id"
            class="central-module-option"
            :class="{ active: selectedModules.includes(module.id) }"
          >
            <input v-model="selectedModules" :value="module.id" type="checkbox" />
            <span style="flex:1;">{{ module.name }}</span>
            <span class="central-small">{{ formatMoney(module.price) }}</span>
          </label>
        </div>
      </section>
    </section>

    <section v-else class="central-panel central-stack">
      <div class="central-panel-head">
        <div>
          <div class="central-section-title">مدیریت سایت‌ها</div>
          <div class="central-section-subtitle">فهرست سایت‌ها به ترتیب نزدیک‌ترین موعد اشتراک</div>
        </div>
        <div class="central-tenant-toolbar">
          <div class="central-filters">
            <button
              v-for="filter in expiryFilters"
              :key="filter.key"
              class="central-filter"
              :class="{ active: expiryFilter === filter.key }"
              type="button"
              @click="expiryFilter = filter.key"
            >
              {{ filter.label }}
            </button>
          </div>
          <input v-model.trim="siteSearch" class="central-input" style="max-width:260px;" placeholder="جستجوی نام یا دامنه..." />
        </div>
      </div>

      <div class="central-card central-table">
        <div class="central-table-head">
          <span>نام شعبه</span>
          <span>دامنه</span>
          <span>دیتابیس</span>
          <span>فضای فایل‌ها</span>
          <span>موعد اشتراک</span>
          <span>وضعیت</span>
          <span>دامنه جدید</span>
          <span>عملیات</span>
        </div>
        <div v-for="tenant in filteredTenants" :key="tenant.id" class="central-table-row">
          <div>
            <strong>{{ tenant.name || tenant.id }}</strong>
            <div class="central-small">{{ tenant.id }}</div>
            <div class="central-small">
              {{ tenant.subscription?.plan_name || 'بدون اشتراک زمان‌دار' }} ·
              {{ formatNumber(tenant.subscription?.actual_users || 0) }} از {{ formatNumber(tenant.subscription?.licensed_users || tenant.user_count || 1) }} کاربر
            </div>
            <div class="central-small">دستیار هوش مصنوعی: {{ tenant.ai_assistant_enabled ? 'فعال' : 'غیرفعال' }}</div>
            <div v-if="tenant.subscription?.pending_renewal" class="central-pending-renewal">
              <strong>درخواست تمدید:</strong>
              {{ tenant.subscription.pending_renewal.plan_name }} ·
              {{ formatNumber(tenant.subscription.pending_renewal.licensed_users) }} کاربر ·
              {{ formatMoney(tenant.subscription.pending_renewal.price) }}
              <div class="central-actions">
                <button class="central-button compact" type="button" :disabled="saving" @click="$emit('approve-subscription', tenant)">تأیید پرداخت</button>
                <button class="central-button danger compact" type="button" :disabled="saving" @click="$emit('reject-subscription', tenant)">رد درخواست</button>
              </div>
            </div>
          </div>
          <div class="central-domain-list">
            <a
              v-for="domain in tenant.domains"
              :key="domain.id"
              class="central-domain-pill"
              :href="domain.url"
              target="_blank"
              rel="noreferrer"
            >
              {{ domain.domain }}
              <button type="button" title="حذف دامنه" @click.prevent="$emit('remove-domain', { tenant, domain })">×</button>
            </a>
          </div>
          <span class="central-small central-ltr">{{ tenant.database }}</span>
          <div class="central-small"><strong>{{ formatStorage(tenant.storage?.used_bytes) }} / {{ formatStorage(tenant.storage?.quota_bytes) }}</strong><div>{{ tenant.storage?.percentage || 0 }}٪ مصرف</div></div>
          <div class="central-small">
            <strong>{{ subscriptionRemainingLabel(tenant) }}</strong>
            <div v-if="subscriptionExpiresLabel(tenant)">{{ subscriptionExpiresLabel(tenant) }}</div>
          </div>
          <select class="central-select" :value="tenant.status" @change="$emit('update-tenant', { tenant, payload: { status: $event.target.value } })">
            <option value="active">فعال</option>
            <option value="inactive">غیرفعال</option>
          </select>
          <form class="central-inline-form" @submit.prevent="addDomain(tenant)">
            <input v-model.trim="domainDrafts[tenant.id]" class="central-input central-ltr" placeholder="new-domain.localhost" />
            <button class="central-button secondary" type="submit">افزودن</button>
          </form>
          <div class="central-actions">
            <button class="central-button secondary compact" type="button" :disabled="saving" @click="$emit('seed-demo-data', tenant)">دیتای تستی</button>
            <button class="central-button secondary compact" type="button" :disabled="saving" @click="$emit('reconcile-storage', tenant)">بازشماری فضا</button>
            <button class="central-button secondary compact" type="button" @click="startEditTenant(tenant)">ویرایش</button>
            <button class="central-button danger compact" type="button" @click="$emit('delete-tenant', tenant)">حذف</button>
          </div>
        </div>
        <div v-if="!filteredTenants.length" class="central-empty">سایتی یافت نشد.</div>
      </div>
    </section>

    <div v-if="editingTenant" class="central-modal-backdrop" @click.self="resetTenantEditor">
      <form class="central-modal" @submit.prevent="saveTenantSettings">
        <header class="central-panel-head">
          <div>
            <div class="central-section-title">ویرایش امکانات سایت</div>
            <div class="central-section-subtitle">{{ editingTenant.name || editingTenant.id }}</div>
          </div>
          <button class="central-icon-button" type="button" @click="resetTenantEditor">×</button>
        </header>

        <label class="central-form-label">
          تعداد کاربران سیستم
          <input v-model.number="tenantEditor.userCount" class="central-input" type="number" :min="editingTenant?.subscription?.actual_users || 1" required />
          <small>کمتر از تعداد کاربران فعال فعلی قابل ثبت نیست.</small>
        </label>
        <label class="central-form-label">
          فضای پایه سایت (گیگابایت)
          <input v-model.number="tenantEditor.storageQuotaGb" class="central-input" type="number" min="0" max="10000" required />
          <small>فضای بسته‌های خریداری‌شده به این مقدار افزوده می‌شود.</small>
        </label>

        <label class="central-form-label">
          بسته زمانی
          <select v-model="tenantEditor.planId" class="central-select">
            <option value="">بدون بسته</option>
            <option v-for="plan in plans" :key="plan.id" :value="plan.id">
              {{ plan.name }} - {{ formatMoney(plan.base_price) }}
            </option>
          </select>
        </label>

        <div class="central-panel-head compact-head">
          <div class="central-section-title">امکانات فعال</div>
          <label class="central-check">
            <input :checked="allEditedModulesSelected" type="checkbox" @change="toggleEditedModules" />
            انتخاب همه
          </label>
        </div>

        <div class="central-module-select-grid">
          <label
            v-for="module in enabledModules"
            :key="module.id"
            class="central-module-option"
            :class="{ active: tenantEditor.moduleIds.includes(module.id) }"
          >
            <input v-model="tenantEditor.moduleIds" :value="module.id" type="checkbox" />
            <span style="flex:1;">{{ module.name }}</span>
            <span class="central-small">{{ formatMoney(module.price) }}</span>
          </label>
        </div>

        <div class="central-actions">
          <button class="central-button" type="submit" :disabled="saving">ذخیره تغییرات</button>
          <button class="central-button secondary" type="button" @click="resetTenantEditor">انصراف</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from "vue";
import { CENTRAL_MODULES, EXPIRY_FILTERS } from "../data/modules";

const props = defineProps({
  mode: { type: String, required: true },
  tenants: { type: Array, default: () => [] },
  plans: { type: Array, default: () => [] },
  userPricing: { type: Object, default: () => ({ included_users: 1, extra_user_price: 0 }) },
  modules: { type: Array, default: () => [] },
  saving: { type: Boolean, default: false },
  error: { type: String, default: "" },
  message: { type: String, default: "" },
});

const emit = defineEmits(["create-tenant", "update-tenant", "add-domain", "remove-domain", "delete-tenant", "seed-demo-data", "reconcile-storage", "approve-subscription", "reject-subscription"]);

const SOON_LIMIT = 7;
const form = reactive({
  id: "",
  name: "",
  domain: "",
  planId: "",
  userCount: 1,
  storageQuotaGb: 2,
  ownerName: "مدیر کل",
  ownerUsername: "",
  ownerPassword: "",
  seed: true,
});
const selectedModules = ref([]);
const selectedModulesInitialized = ref(false);
const siteSearch = ref("");
const expiryFilter = ref("all");
const expiryFilters = EXPIRY_FILTERS;
const domainDrafts = reactive({});
const editingTenant = ref(null);
const tenantEditor = reactive({
  planId: "",
  userCount: 1,
  storageQuotaGb: 2,
  moduleIds: [],
});

const catalogModules = computed(() => {
  const source = Array.isArray(props.modules) && props.modules.length ? props.modules : CENTRAL_MODULES;
  return source.map((module) => ({
    ...module,
    enabled: module.enabled !== false,
  }));
});
const enabledModules = computed(() => catalogModules.value.filter((module) => module.enabled));
const selectedPlan = computed(() => props.plans.find((plan) => String(plan.id) === String(form.planId)));
const selectedPlanPrice = computed(() => Number(selectedPlan.value?.base_price || 0));
const includedUsers = computed(() => Number(props.userPricing?.included_users || 1));
const extraUsers = computed(() => Math.max(0, Number(form.userCount || 1) - includedUsers.value));
const extraUsersTotal = computed(() => extraUsers.value * Number(props.userPricing?.extra_user_price || 0));
const estimatedModuleTotal = computed(() => selectedModules.value.reduce((sum, id) => {
  const module = catalogModules.value.find((item) => item.id === id);
  return sum + Number(module?.price || 0);
}, 0));
const estimatedTotal = computed(() => selectedPlanPrice.value + extraUsersTotal.value + estimatedModuleTotal.value);
const allSelectableModulesSelected = computed(() => enabledModules.value.length > 0 && enabledModules.value.every((module) => selectedModules.value.includes(module.id)));
const allEditedModulesSelected = computed(() => enabledModules.value.length > 0 && enabledModules.value.every((module) => tenantEditor.moduleIds.includes(module.id)));
const filteredTenants = computed(() => {
  const search = siteSearch.value.toLowerCase();
  const selected = expiryFilters.find((filter) => filter.key === expiryFilter.value);
  const match = selected?.match || "all";

  return props.tenants
    .filter((tenant) => `${tenant.name || ""} ${tenant.id} ${(tenant.domains || []).map((domain) => domain.domain).join(" ")}`.toLowerCase().includes(search))
    .filter((tenant) => matchesExpiryFilter(tenant, match, selected?.limit ?? SOON_LIMIT))
    .slice()
    .sort(compareBySoonestExpiry);
});

function subscriptionMeta(tenant) {
  const subscription = tenant?.subscription || {};
  const managed = Boolean(subscription.managed);
  const isExpired = Boolean(subscription.is_expired);
  const daysRaw = subscription.days_remaining;
  const daysLeft = daysRaw === null || daysRaw === undefined || daysRaw === ""
    ? null
    : Math.max(0, Number(daysRaw));
  const expiresAt = subscription.expires_at || null;
  const expiresMs = expiresAt ? Date.parse(expiresAt) : Number.POSITIVE_INFINITY;
  return {
    managed,
    isExpired,
    daysLeft,
    expiresAt,
    expiresMs: Number.isFinite(expiresMs) ? expiresMs : Number.POSITIVE_INFINITY,
  };
}

function matchesExpiryFilter(tenant, match, soonLimit = SOON_LIMIT) {
  const meta = subscriptionMeta(tenant);
  if (match === "all") return true;
  if (match === "expired") return meta.isExpired;
  if (match === "soon") return meta.managed && !meta.isExpired && meta.daysLeft !== null && meta.daysLeft <= soonLimit;
  if (match === "active") return meta.managed && !meta.isExpired && (meta.daysLeft === null || meta.daysLeft > soonLimit);
  return true;
}

function compareBySoonestExpiry(a, b) {
  const left = subscriptionMeta(a);
  const right = subscriptionMeta(b);
  const aRank = left.managed && left.expiresAt ? 0 : 1;
  const bRank = right.managed && right.expiresAt ? 0 : 1;
  if (aRank !== bRank) return aRank - bRank;
  if (left.expiresMs !== right.expiresMs) return left.expiresMs - right.expiresMs;
  return String(a.name || a.id).localeCompare(String(b.name || b.id), "fa");
}

function subscriptionRemainingLabel(tenant) {
  const { managed, isExpired, daysLeft } = subscriptionMeta(tenant);
  if (!managed) return "بدون اشتراک زمان‌دار";
  if (isExpired) return "منقضی شده";
  if (daysLeft === null) return "بدون تاریخ پایان";
  if (daysLeft === 0) return "امروز پایان";
  if (daysLeft === 1) return "۱ روز مانده";
  return `${formatNumber(daysLeft)} روز مانده`;
}

function subscriptionExpiresLabel(tenant) {
  const { expiresAt } = subscriptionMeta(tenant);
  if (!expiresAt) return "";
  const date = new Date(expiresAt);
  if (Number.isNaN(date.getTime())) return "";
  return date.toLocaleDateString("fa-IR-u-ca-persian", { year: "numeric", month: "long", day: "numeric" });
}

watch(
  enabledModules,
  (modules) => {
    if (!selectedModulesInitialized.value) {
      selectedModules.value = modules.filter((module) => module.id !== "ai_assistant").map((module) => module.id);
      selectedModulesInitialized.value = true;
    }
  },
  { immediate: true },
);

function submitTenant() {
  if (!form.ownerUsername.trim() || !form.ownerPassword) {
    return;
  }
  emit("create-tenant", {
    id: form.id.trim().toLowerCase(),
    name: form.name.trim(),
    domain: normalizeDomain(form.domain),
    seed: form.seed,
    owner_name: form.ownerName.trim() || "مدیر کل",
    owner_username: form.ownerUsername.trim(),
    owner_password: form.ownerPassword,
    plan_id: form.planId || null,
    user_count: Number(form.userCount || 1),
    storage_quota_gb: Number(form.storageQuotaGb),
    module_ids: selectedModules.value,
  });
}

function addDomain(tenant) {
  const domain = normalizeDomain(domainDrafts[tenant.id]);
  if (!domain) return;
  emit("add-domain", { tenant, domain, done: () => { domainDrafts[tenant.id] = ""; } });
}

function toggleAllSelectableModules(event) {
  selectedModules.value = event.target.checked ? enabledModules.value.map((module) => module.id) : [];
}

function startEditTenant(tenant) {
  editingTenant.value = tenant;
  tenantEditor.planId = tenant.plan_id || "";
  tenantEditor.userCount = Math.max(Number(tenant.user_count || 1), Number(tenant.subscription?.actual_users || 0));
  tenantEditor.storageQuotaGb = Number(tenant.storage?.base_quota_bytes || 0) / 1073741824;
  tenantEditor.moduleIds = Array.isArray(tenant.module_ids)
    ? [...tenant.module_ids]
    : enabledModules.value.filter((module) => module.id !== "ai_assistant").map((module) => module.id);
  if (tenant.ai_assistant_enabled === true && !tenantEditor.moduleIds.includes("ai_assistant")) {
    tenantEditor.moduleIds.push("ai_assistant");
  }
}

function resetTenantEditor() {
  editingTenant.value = null;
  tenantEditor.planId = "";
  tenantEditor.userCount = 1;
  tenantEditor.storageQuotaGb = 2;
  tenantEditor.moduleIds = [];
}

function toggleEditedModules(event) {
  tenantEditor.moduleIds = event.target.checked ? enabledModules.value.map((module) => module.id) : [];
}

function saveTenantSettings() {
  if (!editingTenant.value) return;

  emit("update-tenant", {
    tenant: editingTenant.value,
    payload: {
      plan_id: tenantEditor.planId || null,
      user_count: Number(tenantEditor.userCount || 1),
      storage_quota_gb: Number(tenantEditor.storageQuotaGb),
      module_ids: tenantEditor.moduleIds,
    },
  });

  resetTenantEditor();
}

function normalizeDomain(value) {
  return String(value || "").trim().toLowerCase();
}

function formatMoney(value) {
  const amount = Number(value || 0);
  return amount === 0 ? "رایگان" : `${amount.toLocaleString("fa-IR")} تومان`;
}

function formatNumber(value) {
  return Number(value || 0).toLocaleString("fa-IR");
}
function formatStorage(value) {
  const bytes = Number(value || 0);
  return bytes >= 1073741824
    ? `${(bytes / 1073741824).toLocaleString('fa-IR', { maximumFractionDigits: 2 })} گیگ`
    : `${(bytes / 1048576).toLocaleString('fa-IR', { maximumFractionDigits: 1 })} مگ`;
}
</script>
