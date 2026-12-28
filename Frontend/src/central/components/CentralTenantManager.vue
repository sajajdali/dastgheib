<template>
  <div class="central-view">
    <!-- ——— New site ——— -->
    <section v-if="mode === 'newsite'" class="central-stack ctm-newsite">
      <header class="central-page-intro">
        <div>
          <div class="central-section-title">ثبت سایت جدید</div>
          <div class="central-section-subtitle">شعبه، دامنه، بسته زمانی و امکانات اولیه را یکجا تنظیم کنید</div>
        </div>
      </header>

      <div class="ctm-newsite-layout">
        <form class="central-panel ctm-newsite-form" @submit.prevent="submitTenant">
          <div class="ctm-form-block">
            <div class="ctm-form-block-title">اطلاعات شعبه</div>
            <div class="ctm-form-grid">
              <label class="central-form-label">
                نام شعبه
                <input v-model.trim="form.name" class="central-input" placeholder="مثلا کلینیک سعادت" required />
              </label>
              <label class="central-form-label">
                شناسه سیستم
                <input v-model.trim="form.id" class="central-input central-ltr" placeholder="clinic7" pattern="[a-z0-9][a-z0-9_-]*" required />
              </label>
              <label class="central-form-label ctm-span-2">
                دامنه
                <input v-model.trim="form.domain" class="central-input central-ltr" placeholder="clinic7.localhost" required />
              </label>
            </div>
          </div>

          <div class="ctm-form-block">
            <div class="ctm-form-block-title">بسته و ظرفیت</div>
            <div class="ctm-form-grid">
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
            </div>
          </div>

          <div class="ctm-form-block">
            <div class="ctm-form-block-title">لوگوی پیش‌فرض برند</div>
            <p class="central-section-subtitle">تا وقتی سایت لوگوی اختصاصی آپلود نکرده، این برند در ورود، favicon و ویزارد دیده می‌شود.</p>
            <div class="ctm-brand-grid">
              <label
                v-for="option in brandOptions"
                :key="option.id"
                class="ctm-brand-option"
                :class="{ active: form.defaultBrand === option.id }"
              >
                <input v-model="form.defaultBrand" type="radio" :value="option.id" />
                <img :src="option.preview" :alt="option.label" />
                <span>{{ option.label }}</span>
              </label>
            </div>
          </div>

          <div class="ctm-form-block">
            <div class="ctm-form-block-title">حساب مالک سایت</div>
            <div class="ctm-form-grid">
              <label class="central-form-label">
                نام نمایشی مالک
                <input v-model.trim="form.ownerName" class="central-input" placeholder="مثلاً مدیر کل" />
              </label>
              <label class="central-form-label">
                نام کاربری مالک
                <input v-model.trim="form.ownerUsername" class="central-input central-ltr" placeholder="موبایل، ایمیل یا نام کاربری" required autocomplete="off" />
              </label>
              <label class="central-form-label ctm-span-2">
                رمز عبور مالک
                <input v-model="form.ownerPassword" class="central-input central-ltr" type="password" placeholder="حداقل ۴ کاراکتر" required minlength="4" autocomplete="new-password" />
              </label>
            </div>
            <label class="central-check ctm-seed-check">
              <input v-model="form.seed" type="checkbox" />
              نقش‌ها و دسترسی‌های اولیه را هم بساز
            </label>
          </div>

          <div v-if="provision" class="ctm-provision" :class="provision.status">
            <div class="ctm-provision-head">
              <strong>{{ provision.stage_label || "در حال ساخت سایت" }}</strong>
              <span>{{ formatNumber(provision.progress || 0) }}٪</span>
            </div>
            <div class="ctm-provision-bar"><i :style="{ width: `${Math.max(4, provision.progress || 0)}%` }" /></div>
            <p class="central-small">ساخت سایت در پس‌زمینه ادامه دارد و به زمان پاسخ سرور وابسته نیست.</p>
            <button
              v-if="provision.status === 'failed'"
              class="central-button"
              type="button"
              :disabled="saving"
              @click="$emit('retry-provision')"
            >
              تلاش دوباره
            </button>
          </div>

          <p v-if="error" class="central-error">{{ error }}</p>
          <p v-if="message" class="central-message">{{ message }}</p>

          <div class="ctm-cost-card">
            <div class="ctm-cost-row"><span>هزینه بسته زمانی</span><span>{{ formatMoney(selectedPlanPrice) }}</span></div>
            <div class="ctm-cost-row"><span>هزینه کاربران اضافه</span><span>{{ formatMoney(extraUsersTotal) }}</span></div>
            <div class="ctm-cost-row"><span>تعداد امکانات انتخابی</span><span>{{ formatNumber(selectedModules.length) }}</span></div>
            <div class="ctm-cost-row"><span>هزینه امکانات یک‌باره</span><span>{{ catalogLoaded ? formatMoney(estimatedModuleTotal) : '—' }}</span></div>
            <div class="ctm-cost-total"><span>جمع تخمینی</span><strong>{{ catalogLoaded ? formatMoney(estimatedTotal) : '—' }}</strong></div>
          </div>

          <button class="central-button ctm-submit" type="submit" :disabled="saving || !catalogLoaded || provision?.status === 'queued' || provision?.status === 'running'">
            {{ saving || provision?.status === "queued" || provision?.status === "running" ? (provision?.stage_label || "در حال ایجاد...") : "ثبت سایت جدید" }}
          </button>
        </form>

        <aside class="central-panel ctm-modules-panel">
          <div class="central-panel-head">
            <div>
              <div class="central-section-title">امکانات سایت</div>
              <div class="central-section-subtitle">امکانات خرید اولیه را انتخاب کنید</div>
            </div>
            <label class="central-check">
              <input :checked="allSelectableModulesSelected" type="checkbox" @change="toggleAllSelectableModules" />
              انتخاب همه
            </label>
          </div>
          <p v-if="!catalogLoaded" class="central-error">قیمت امکانات از سرور دریافت نشده است؛ صفحه را تازه کنید.</p>
          <div v-else class="central-module-select-grid">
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
        </aside>
      </div>
    </section>

    <!-- ——— Sites list ——— -->
    <section v-else class="central-stack ctm-sites">
      <header class="ctm-sites-toolbar">
        <div class="ctm-sites-heading">
          <div class="central-section-title">مدیریت سایت‌ها</div>
          <div class="central-section-subtitle">فهرست شعب به ترتیب نزدیک‌ترین موعد اشتراک</div>
        </div>
        <div class="ctm-sites-controls">
          <div class="central-filters ctm-sites-filters">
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
          <label class="ctm-search">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input v-model="siteSearch" type="search" placeholder="جستجوی نام یا دامنه..." />
          </label>
        </div>
      </header>

      <div class="ctm-table-wrap">
        <div class="ctm-table-head">
          <span>نام شعبه</span>
          <span>دامنه‌ها</span>
          <span>دیتابیس</span>
          <span>فضای مصرفی</span>
          <span>موعد اشتراک</span>
          <span>وضعیت</span>
          <span>عملیات</span>
        </div>

        <article v-for="tenant in filteredTenants" :key="tenant.id" class="ctm-row">
          <button type="button" class="ctm-name-cell" @click="openModal('name', tenant)">
            <span class="ctm-name-abbr">{{ shortName(tenant) }}</span>
            <span class="central-small central-ltr">{{ tenant.id }}</span>
            <span v-if="tenant.subscription?.pending_renewal" class="ctm-renewal-dot" title="درخواست تمدید">تمدید</span>
          </button>

          <button type="button" class="ctm-domains-chip" @click="openModal('domains', tenant)">
            <span class="ctm-domains-count">{{ formatNumber((tenant.domains || []).length) }}</span>
            <span>دامنه</span>
          </button>

          <span class="central-small central-ltr ctm-db">{{ tenant.database }}</span>

          <button type="button" class="ctm-storage-cell" @click="openModal('storage', tenant)">
            <div class="ctm-storage-bar" :class="storageTone(tenant)">
              <i :style="{ width: `${storagePercent(tenant)}%` }" />
            </div>
            <span class="central-small">{{ formatStorage(tenant.storage?.used_bytes) }} / {{ formatStorage(tenant.storage?.quota_bytes) }}</span>
          </button>

          <div class="ctm-expiry" :class="expiryTone(tenant)">
            <strong>{{ subscriptionRemainingLabel(tenant) }}</strong>
            <span v-if="subscriptionExpiresLabel(tenant)">{{ subscriptionExpiresLabel(tenant) }}</span>
          </div>

          <span v-if="tenant.provisioning || tenant.provision" class="central-small">{{ tenant.provision?.stage_label || "در حال ساخت" }}</span>
          <select
            v-else
            class="central-select ctm-status"
            :value="tenant.status"
            @change="$emit('update-tenant', { tenant, payload: { status: $event.target.value } })"
          >
            <option value="active">فعال</option>
            <option value="inactive">غیرفعال</option>
          </select>

          <div class="ctm-menu" :class="{ open: openMenuId === tenant.id }">
            <button type="button" class="ctm-menu-trigger" :disabled="saving" @click.stop="toggleMenu(tenant.id)">
              عملیات
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div v-if="openMenuId === tenant.id" class="ctm-menu-panel" @click.stop>
              <button type="button" @click="openModal('add-domain', tenant); closeMenu()">افزودن دامنه</button>
              <button type="button" @click="startEditTenant(tenant); closeMenu()">ویرایش امکانات</button>
              <button type="button" :disabled="saving" @click="$emit('reconcile-storage', tenant); closeMenu()">بازشماری فضا</button>
              <button type="button" :disabled="saving" @click="$emit('seed-demo-data', tenant); closeMenu()">دیتای تستی</button>
              <button
                v-if="tenant.subscription?.pending_renewal"
                type="button"
                :disabled="saving"
                @click="$emit('approve-subscription', tenant); closeMenu()"
              >تأیید تمدید</button>
              <button
                v-if="tenant.subscription?.pending_renewal"
                type="button"
                class="danger"
                :disabled="saving"
                @click="$emit('reject-subscription', tenant); closeMenu()"
              >رد تمدید</button>
              <button type="button" class="danger" @click="$emit('delete-tenant', tenant); closeMenu()">حذف سایت</button>
            </div>
          </div>
        </article>

        <div v-if="!filteredTenants.length" class="central-empty">سایتی یافت نشد.</div>
      </div>
    </section>

    <!-- ——— Name detail modal ——— -->
    <div v-if="modal?.type === 'name'" class="central-modal-backdrop" @click.self="closeModal">
      <div class="central-modal ctm-modal-sm">
        <header class="central-panel-head">
          <div>
            <div class="central-section-title">جزئیات شعبه</div>
            <div class="central-section-subtitle central-ltr">{{ modal.tenant.id }}</div>
          </div>
          <button class="central-icon-button" type="button" @click="closeModal">×</button>
        </header>
        <div class="ctm-detail-stack">
          <div><span class="central-small">نام کامل</span><strong>{{ modal.tenant.name || modal.tenant.id }}</strong></div>
          <div><span class="central-small">بسته</span><strong>{{ modal.tenant.subscription?.plan_name || 'بدون اشتراک زمان‌دار' }}</strong></div>
          <div>
            <span class="central-small">کاربران</span>
            <strong>
              {{ formatNumber(modal.tenant.subscription?.actual_users || 0) }}
              از
              {{ formatNumber(modal.tenant.subscription?.licensed_users || modal.tenant.user_count || 1) }}
            </strong>
          </div>
          <div>
            <span class="central-small">دستیار هوش مصنوعی</span>
            <strong>{{ modal.tenant.ai_assistant_enabled ? 'فعال' : 'غیرفعال' }}</strong>
          </div>
          <div>
            <span class="central-small">لوگوی پیش‌فرض برند</span>
            <strong>{{ brandLabel(modal.tenant.default_brand) }}</strong>
          </div>
          <div v-if="modal.tenant.subscription?.pending_renewal" class="central-pending-renewal">
            <strong>درخواست تمدید:</strong>
            {{ modal.tenant.subscription.pending_renewal.plan_name }} ·
            {{ formatNumber(modal.tenant.subscription.pending_renewal.licensed_users) }} کاربر ·
            {{ formatMoney(modal.tenant.subscription.pending_renewal.price) }}
            <div class="central-actions" style="margin-top:8px;">
              <button class="central-button compact" type="button" :disabled="saving" @click="$emit('approve-subscription', modal.tenant)">تأیید پرداخت</button>
              <button class="central-button danger compact" type="button" :disabled="saving" @click="$emit('reject-subscription', modal.tenant)">رد درخواست</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ——— Domains modal ——— -->
    <div v-if="modal?.type === 'domains'" class="central-modal-backdrop" @click.self="closeModal">
      <div class="central-modal ctm-modal-sm">
        <header class="central-panel-head">
          <div>
            <div class="central-section-title">دامنه‌های {{ shortName(modal.tenant) }}</div>
            <div class="central-section-subtitle">{{ formatNumber((modal.tenant.domains || []).length) }} دامنه ثبت‌شده</div>
          </div>
          <button class="central-icon-button" type="button" @click="closeModal">×</button>
        </header>
        <div v-if="(modal.tenant.domains || []).length" class="ctm-domain-list">
          <div v-for="domain in modal.tenant.domains" :key="domain.id" class="ctm-domain-row">
            <a class="central-ltr" :href="domain.url" target="_blank" rel="noreferrer">{{ domain.domain }}</a>
            <button class="central-button danger compact" type="button" @click="$emit('remove-domain', { tenant: modal.tenant, domain })">حذف</button>
          </div>
        </div>
        <div v-else class="central-empty" style="min-height:80px;">دامنه‌ای ثبت نشده است.</div>
        <button class="central-button" type="button" @click="openModal('add-domain', modal.tenant)">افزودن دامنه</button>
      </div>
    </div>

    <!-- ——— Add domain modal ——— -->
    <div v-if="modal?.type === 'add-domain'" class="central-modal-backdrop" @click.self="closeModal">
      <form class="central-modal ctm-modal-sm" @submit.prevent="submitAddDomain">
        <header class="central-panel-head">
          <div>
            <div class="central-section-title">افزودن دامنه</div>
            <div class="central-section-subtitle">{{ modal.tenant.name || modal.tenant.id }}</div>
          </div>
          <button class="central-icon-button" type="button" @click="closeModal">×</button>
        </header>
        <label class="central-form-label">
          دامنه جدید
          <input v-model.trim="domainDraft" class="central-input central-ltr" placeholder="new-domain.localhost" required />
        </label>
        <div class="central-actions">
          <button class="central-button" type="submit" :disabled="saving || !domainDraft">افزودن</button>
          <button class="central-button secondary" type="button" @click="closeModal">انصراف</button>
        </div>
      </form>
    </div>

    <!-- ——— Storage breakdown modal ——— -->
    <div v-if="modal?.type === 'storage'" class="central-modal-backdrop" @click.self="closeModal">
      <div class="central-modal ctm-modal-sm">
        <header class="central-panel-head">
          <div>
            <div class="central-section-title">فضای مصرفی</div>
            <div class="central-section-subtitle">{{ modal.tenant.name || modal.tenant.id }}</div>
          </div>
          <button class="central-icon-button" type="button" @click="closeModal">×</button>
        </header>
        <div class="ctm-storage-summary">
          <div class="ctm-storage-bar lg" :class="storageTone(modal.tenant)">
            <i :style="{ width: `${storagePercent(modal.tenant)}%` }" />
          </div>
          <div class="ctm-storage-meta">
            <strong>{{ formatStorage(modal.tenant.storage?.used_bytes) }}</strong>
            <span>از {{ formatStorage(modal.tenant.storage?.quota_bytes) }} · {{ formatNumber(storagePercent(modal.tenant)) }}٪</span>
          </div>
        </div>
        <div class="ctm-breakdown">
          <div v-for="item in storageBreakdown(modal.tenant)" :key="item.key" class="ctm-breakdown-row">
            <span>{{ item.label }}</span>
            <div class="ctm-breakdown-track"><i :style="{ width: `${item.share}%`, background: item.color }" /></div>
            <strong>{{ formatStorage(item.bytes) }}</strong>
          </div>
          <div v-if="!storageBreakdown(modal.tenant).length" class="central-empty" style="min-height:72px;">جزئیات مصرف هنوز اسکن نشده است.</div>
        </div>
      </div>
    </div>

    <!-- ——— Edit tenant modal ——— -->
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

        <div class="ctm-form-block" style="padding:0; border:0; background:transparent; box-shadow:none;">
          <div class="ctm-form-block-title">لوگوی پیش‌فرض برند</div>
          <p class="central-section-subtitle">تغییر به نئون، برند پیش‌فرض همین سایت را عوض می‌کند؛ لوگوی آپلودشدهٔ کلینیک همچنان اولویت دارد.</p>
          <div class="ctm-brand-grid">
            <label
              v-for="option in brandOptions"
              :key="`edit-${option.id}`"
              class="ctm-brand-option"
              :class="{ active: tenantEditor.defaultBrand === option.id }"
            >
              <input v-model="tenantEditor.defaultBrand" type="radio" :value="option.id" />
              <img :src="option.preview" :alt="option.label" />
              <span>{{ option.label }}</span>
            </label>
          </div>
        </div>

        <div class="central-panel-head compact-head">
          <div class="central-section-title">امکانات فعال</div>
          <label class="central-check">
            <input :checked="allEditedModulesSelected" type="checkbox" @change="toggleEditedModules" />
            انتخاب همه
          </label>
        </div>

        <p v-if="!catalogLoaded" class="central-error">قیمت امکانات از سرور دریافت نشده است؛ صفحه را تازه کنید.</p>
        <div v-else class="central-module-select-grid">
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
          <button class="central-button" type="submit" :disabled="saving || !catalogLoaded">ذخیره تغییرات</button>
          <button class="central-button secondary" type="button" @click="resetTenantEditor">انصراف</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue";
import { EXPIRY_FILTERS } from "../data/modules";
import { brandEmblemUrl, brandMeta, DEFAULT_BRAND, normalizeBrand } from "../../utils/branding";

const brandOptions = [
  { id: "salak", label: "لوگوی سلاک طب", preview: brandEmblemUrl("salak"), alt: brandMeta("salak").alt },
  { id: "neon", label: "لوگوی نئون", preview: brandEmblemUrl("neon"), alt: brandMeta("neon").alt },
];

const props = defineProps({
  mode: { type: String, required: true },
  tenants: { type: Array, default: () => [] },
  plans: { type: Array, default: () => [] },
  userPricing: { type: Object, default: () => ({ included_users: 1, extra_user_price: 0 }) },
  modules: { type: Array, default: () => [] },
  saving: { type: Boolean, default: false },
  error: { type: String, default: "" },
  message: { type: String, default: "" },
  provision: { type: Object, default: null },
});

const emit = defineEmits(["create-tenant", "retry-provision", "update-tenant", "add-domain", "remove-domain", "delete-tenant", "seed-demo-data", "reconcile-storage", "approve-subscription", "reject-subscription"]);

const SOON_LIMIT = 7;
const NAME_LIMIT = 18;
const STORAGE_LABELS = {
  patient_photos: { label: "عکس بیماران", color: "#0d9488" },
  patient_videos: { label: "ویدیو بیماران", color: "#0891b2" },
  patient_profiles: { label: "پروفایل بیماران", color: "#059669" },
  staff_and_users: { label: "پرسنل و کاربران", color: "#ca8a04" },
  audio_and_notes: { label: "صوت و یادداشت", color: "#d97706" },
  other: { label: "سایر", color: "#64748b" },
};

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
  defaultBrand: DEFAULT_BRAND,
});
const selectedModules = ref([]);
const selectedModulesInitialized = ref(false);
const siteSearch = ref("");
const expiryFilter = ref("all");
const expiryFilters = EXPIRY_FILTERS;
const domainDraft = ref("");
const openMenuId = ref(null);
const modal = ref(null);
const editingTenant = ref(null);
const tenantEditor = reactive({
  planId: "",
  userCount: 1,
  storageQuotaGb: 2,
  moduleIds: [],
  defaultBrand: DEFAULT_BRAND,
});

const catalogModules = computed(() => props.modules.map((module) => ({ ...module, enabled: module.enabled !== false })));
const catalogLoaded = computed(() => catalogModules.value.length > 0);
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
  const search = siteSearch.value.trim().toLowerCase();
  const selected = expiryFilters.find((filter) => filter.key === expiryFilter.value);
  const match = selected?.match || "all";

  return props.tenants
    .filter((tenant) => !search || `${tenant.name || ""} ${tenant.id} ${(tenant.domains || []).map((domain) => domain.domain).join(" ")}`.toLowerCase().includes(search))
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

function expiryTone(tenant) {
  const { managed, isExpired, daysLeft } = subscriptionMeta(tenant);
  if (!managed) return "muted";
  if (isExpired || daysLeft === 0) return "expired";
  if (daysLeft !== null && daysLeft <= 3) return "critical";
  if (daysLeft !== null && daysLeft <= 7) return "soon";
  return "ok";
}

function shortName(tenant) {
  const name = String(tenant?.name || tenant?.id || "");
  if (name.length <= NAME_LIMIT) return name;
  return `${name.slice(0, NAME_LIMIT - 1)}…`;
}

function storagePercent(tenant) {
  const pct = Number(tenant?.storage?.percentage);
  if (Number.isFinite(pct)) return Math.max(0, Math.min(100, pct));
  const used = Number(tenant?.storage?.used_bytes || 0);
  const quota = Number(tenant?.storage?.quota_bytes || 0);
  if (!quota) return used > 0 ? 100 : 0;
  return Math.max(0, Math.min(100, Math.round((used * 100) / quota)));
}

function storageTone(tenant) {
  const pct = storagePercent(tenant);
  if (pct >= 95) return "full";
  if (pct >= 80) return "high";
  if (pct >= 50) return "mid";
  return "low";
}

function storageBreakdown(tenant) {
  const raw = tenant?.storage?.breakdown || {};
  const used = Number(tenant?.storage?.used_bytes || 0) || Object.values(raw).reduce((sum, n) => sum + Number(n || 0), 0);
  return Object.entries(STORAGE_LABELS)
    .map(([key, meta]) => {
      const bytes = Number(raw[key] || 0);
      return {
        key,
        label: meta.label,
        color: meta.color,
        bytes,
        share: used > 0 ? Math.max(2, Math.round((bytes * 100) / used)) : 0,
      };
    })
    .filter((item) => item.bytes > 0);
}

watch(
  enabledModules,
  (modules) => {
    if (modules.length && !selectedModulesInitialized.value) {
      selectedModules.value = modules.filter((module) => module.id !== "ai_assistant" && module.store_visible !== false).map((module) => module.id);
      selectedModulesInitialized.value = true;
    }
  },
  { immediate: true },
);

watch(
  () => props.tenants,
  (tenants) => {
    if (!modal.value) return;
    const next = tenants.find((tenant) => tenant.id === modal.value.tenant.id);
    if (next) modal.value = { ...modal.value, tenant: next };
  },
  { deep: true },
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
    default_brand: normalizeBrand(form.defaultBrand),
  });
}

function openModal(type, tenant) {
  closeMenu();
  domainDraft.value = "";
  modal.value = { type, tenant };
}

function closeModal() {
  modal.value = null;
  domainDraft.value = "";
}

function submitAddDomain() {
  if (!modal.value?.tenant) return;
  const domain = normalizeDomain(domainDraft.value);
  if (!domain) return;
  emit("add-domain", {
    tenant: modal.value.tenant,
    domain,
    done: () => {
      domainDraft.value = "";
      closeModal();
    },
  });
}

function toggleMenu(id) {
  openMenuId.value = openMenuId.value === id ? null : id;
}

function closeMenu() {
  openMenuId.value = null;
}

function onDocClick() {
  closeMenu();
}

onMounted(() => document.addEventListener("click", onDocClick));
onBeforeUnmount(() => document.removeEventListener("click", onDocClick));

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
  tenantEditor.defaultBrand = normalizeBrand(tenant.default_brand);
}

function resetTenantEditor() {
  editingTenant.value = null;
  tenantEditor.planId = "";
  tenantEditor.userCount = 1;
  tenantEditor.storageQuotaGb = 2;
  tenantEditor.moduleIds = [];
  tenantEditor.defaultBrand = DEFAULT_BRAND;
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
      default_brand: normalizeBrand(tenantEditor.defaultBrand),
    },
  });

  resetTenantEditor();
}

function normalizeDomain(value) {
  return String(value || "").trim().toLowerCase();
}

function brandLabel(brand) {
  return brandMeta(normalizeBrand(brand)).label;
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
    ? `${(bytes / 1073741824).toLocaleString("fa-IR", { maximumFractionDigits: 2 })} گیگ`
    : `${(bytes / 1048576).toLocaleString("fa-IR", { maximumFractionDigits: 1 })} مگ`;
}
</script>

<style scoped>
.ctm-newsite-layout {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(280px, 0.85fr);
  gap: 18px;
  align-items: start;
}
.ctm-newsite-form,
.ctm-modules-panel {
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.ctm-brand-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.ctm-brand-option {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border: 1px solid #dbe3ee;
  border-radius: 14px;
  background: #fff;
  cursor: pointer;
}
.ctm-brand-option.active {
  border-color: #0f766e;
  box-shadow: 0 0 0 2px rgba(15, 118, 110, .12);
  background: #f0fdfa;
}
.ctm-brand-option img {
  width: 44px;
  height: 44px;
  object-fit: contain;
  border-radius: 10px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  flex: 0 0 auto;
}
.ctm-brand-option span {
  font-weight: 800;
  color: #0f172a;
}
.ctm-form-block {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding-bottom: 4px;
  border-bottom: 1px solid var(--central-line, #dce6e3);
}
.ctm-form-block:last-of-type {
  border-bottom: 0;
}
.ctm-form-block-title {
  font-size: 13px;
  font-weight: 900;
  color: var(--central-green, #0d6b63);
}
.ctm-form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.ctm-span-2 { grid-column: 1 / -1; }
.ctm-seed-check { margin-top: 4px; }
.ctm-cost-card {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border-radius: 12px;
  background: linear-gradient(180deg, #f3f8f6, #eef4f2);
  border: 1px solid var(--central-line, #dce6e3);
}
.ctm-cost-row,
.ctm-cost-total {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  font-size: 13px;
  font-weight: 700;
  color: var(--central-muted, #6f8480);
}
.ctm-cost-total {
  margin-top: 4px;
  padding-top: 10px;
  border-top: 1px solid #d5e4df;
  color: var(--central-ink, #14221f);
  font-size: 15px;
}
.ctm-cost-total strong { color: var(--central-green, #0d6b63); font-weight: 900; }
.ctm-submit { width: 100%; min-height: 46px; font-size: 15px; }
.ctm-provision {
  display: grid;
  gap: 8px;
  padding: 12px 14px;
  border-radius: 12px;
  border: 1px solid var(--central-line, #dce6e3);
  background: #f7fbfa;
}
.ctm-provision.failed { background: #fff6f6; border-color: #f0c9c9; }
.ctm-provision-head {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  font-size: 13px;
}
.ctm-provision-bar {
  height: 8px;
  border-radius: 999px;
  background: #e4eeeb;
  overflow: hidden;
}
.ctm-provision-bar i {
  display: block;
  height: 100%;
  background: var(--central-green, #0d6b63);
}

.ctm-sites-toolbar {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: end;
  gap: 16px;
}
.ctm-sites-heading {
  min-width: 0;
}
.ctm-sites-controls {
  display: flex;
  flex-wrap: nowrap;
  align-items: center;
  gap: 10px;
}
.ctm-sites-filters {
  flex: none;
}
.ctm-search {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 240px;
  height: 42px;
  padding: 0 14px;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.92);
  color: var(--central-muted, #6f8480);
  flex: none;
}
.ctm-search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  outline: none;
  font: inherit;
  font-size: 13.5px;
  font-weight: 700;
  color: var(--central-ink, #14221f);
}

.ctm-table-wrap {
  overflow: visible;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 14px;
  background: #fff;
  box-shadow: var(--central-shadow, 0 1px 0 rgba(20, 34, 31, 0.04));
}
.ctm-table-head,
.ctm-row {
  display: grid;
  grid-template-columns: 1.2fr 0.7fr 0.85fr 1.15fr 1fr 0.7fr 0.7fr;
  gap: 12px;
  align-items: center;
  padding: 14px 18px;
}
.ctm-table-head {
  background: linear-gradient(180deg, #f3f8f6, #eef4f2);
  color: var(--central-muted, #6f8480);
  font-size: 12px;
  font-weight: 800;
  border-bottom: 1px solid var(--central-line, #dce6e3);
}
.ctm-row {
  border-top: 1px solid #eef2f2;
  position: relative;
}
.ctm-row:first-of-type { border-top: 0; }
.ctm-row:hover { background: #f9fcfb; }

.ctm-name-cell,
.ctm-domains-chip,
.ctm-storage-cell {
  border: 0;
  background: transparent;
  cursor: pointer;
  text-align: right;
  font: inherit;
  padding: 0;
}
.ctm-name-cell {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  min-width: 0;
}
.ctm-name-abbr {
  font-size: 14px;
  font-weight: 900;
  color: var(--central-ink, #14221f);
}
.ctm-name-cell:hover .ctm-name-abbr { color: var(--central-green, #0d6b63); }
.ctm-renewal-dot {
  display: inline-flex;
  margin-top: 4px;
  padding: 2px 8px;
  border-radius: 6px;
  background: #fff7ed;
  color: #c2410c;
  font-size: 11px;
  font-weight: 800;
}

.ctm-domains-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  width: fit-content;
  min-height: 34px;
  padding: 0 12px;
  border-radius: 10px;
  background: #ecfdf9;
  color: var(--central-green, #0d6b63);
  font-size: 12.5px;
  font-weight: 800;
  border: 1px solid #c5e8e0 !important;
}
.ctm-domains-count {
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 22px;
  padding: 0 5px;
  border-radius: 7px;
  background: #0d6b63;
  color: #fff;
  font-size: 11px;
}

.ctm-storage-cell {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.ctm-storage-bar {
  position: relative;
  height: 8px;
  border-radius: 999px;
  background: #e8efed;
  overflow: hidden;
}
.ctm-storage-bar.lg { height: 12px; }
.ctm-storage-bar i {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  border-radius: inherit;
  background: linear-gradient(90deg, #2dd4bf, #0d6b63);
}
.ctm-storage-bar.mid i { background: linear-gradient(90deg, #fbbf24, #d97706); }
.ctm-storage-bar.high i { background: linear-gradient(90deg, #fb923c, #ea580c); }
.ctm-storage-bar.full i { background: linear-gradient(90deg, #f87171, #dc2626); }

.ctm-expiry {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 8px 10px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 800;
}
.ctm-expiry strong { font-size: 13px; font-weight: 900; }
.ctm-expiry.ok { background: #ecfdf5; color: #15803d; }
.ctm-expiry.soon { background: #fffbeb; color: #b45309; }
.ctm-expiry.critical { background: #fff7ed; color: #c2410c; }
.ctm-expiry.expired { background: #fef2f2; color: #dc2626; }
.ctm-expiry.muted { background: #f8fafc; color: #64748b; }

.ctm-status { min-height: 38px; font-size: 13px; }

.ctm-menu { position: relative; justify-self: stretch; }
.ctm-menu-trigger {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  width: 100%;
  min-height: 38px;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 10px;
  background: #f3f8f6;
  color: var(--central-ink, #14221f);
  cursor: pointer;
  font: inherit;
  font-size: 13px;
  font-weight: 800;
}
.ctm-menu.open .ctm-menu-trigger,
.ctm-menu-trigger:hover {
  border-color: #9fd5cb;
  background: #ecfdf9;
  color: var(--central-green, #0d6b63);
}
.ctm-menu-panel {
  position: absolute;
  top: calc(100% + 6px);
  inset-inline-end: 0;
  z-index: 20;
  display: flex;
  flex-direction: column;
  min-width: 180px;
  padding: 6px;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 12px 28px -12px rgba(20, 34, 31, 0.28);
}
.ctm-menu-panel button {
  border: 0;
  background: transparent;
  text-align: right;
  padding: 10px 12px;
  border-radius: 8px;
  cursor: pointer;
  font: inherit;
  font-size: 13px;
  font-weight: 800;
  color: var(--central-ink, #14221f);
}
.ctm-menu-panel button:hover { background: #f3f8f6; }
.ctm-menu-panel button.danger { color: #dc2626; }
.ctm-menu-panel button.danger:hover { background: #fef2f2; }

.ctm-modal-sm { width: min(440px, 100%); }
.ctm-detail-stack {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.ctm-detail-stack > div {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.ctm-domain-list { display: flex; flex-direction: column; gap: 8px; }
.ctm-domain-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid var(--central-line, #dce6e3);
  border-radius: 10px;
  background: #f8fbfb;
}
.ctm-domain-row a {
  color: var(--central-green, #0d6b63);
  font-weight: 800;
  text-decoration: none;
}
.ctm-storage-summary { display: flex; flex-direction: column; gap: 10px; }
.ctm-storage-meta {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  font-size: 13px;
  color: var(--central-muted, #6f8480);
}
.ctm-breakdown { display: flex; flex-direction: column; gap: 10px; margin-top: 8px; }
.ctm-breakdown-row {
  display: grid;
  grid-template-columns: 1.1fr 1.4fr auto;
  gap: 10px;
  align-items: center;
  font-size: 12.5px;
  font-weight: 700;
}
.ctm-breakdown-track {
  height: 8px;
  border-radius: 999px;
  background: #e8efed;
  overflow: hidden;
}
.ctm-breakdown-track i {
  display: block;
  height: 100%;
  border-radius: inherit;
}

@media (max-width: 1100px) {
  .ctm-newsite-layout { grid-template-columns: 1fr; }
  .ctm-table-head { display: none; }
  .ctm-row {
    grid-template-columns: 1fr 1fr;
    gap: 14px;
  }
  .ctm-name-cell,
  .ctm-storage-cell,
  .ctm-menu { grid-column: 1 / -1; }
}
@media (max-width: 900px) {
  .ctm-sites-toolbar {
    grid-template-columns: 1fr;
  }
  .ctm-sites-controls {
    justify-self: stretch;
    flex-wrap: wrap;
    justify-content: flex-start;
  }
  .ctm-search {
    width: min(280px, 100%);
    flex: 1 1 200px;
  }
}
@media (max-width: 700px) {
  .ctm-form-grid { grid-template-columns: 1fr; }
  .ctm-span-2 { grid-column: auto; }
  .ctm-sites-controls { flex-direction: column; align-items: stretch; }
  .ctm-search { width: 100%; }
  .ctm-row { grid-template-columns: 1fr; }
  .ctm-breakdown-row { grid-template-columns: 1fr; }
}
</style>
