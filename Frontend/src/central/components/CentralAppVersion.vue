<template>
  <div class="central-view central-stack" dir="rtl">
    <header class="central-page-intro">
      <div>
        <div class="central-section-title">نسخهٔ نرم‌افزار</div>
        <div class="central-section-subtitle">
          عدد نسخه با هر commit خودکار بالا می‌رود. اینجا تعیین می‌کنید کاربرانِ کدام نسخه‌ها <b>باید</b> به‌روزرسانی کنند.
        </div>
      </div>
      <button class="central-button secondary" type="button" :disabled="loading" @click="load">بروزرسانی</button>
    </header>

    <p v-if="error" class="central-error">{{ error }}</p>
    <p v-if="message" class="central-message">{{ message }}</p>

    <section class="central-panel cav-summary">
      <article>
        <span>نسخهٔ منتشرشده روی سرور</span>
        <b dir="ltr">{{ deployed?.version || '—' }}</b>
        <small v-if="!deployed">version.json پیدا نشد؛ هنوز با اسکریپت جدید deploy نشده است.</small>
      </article>
      <article :class="{ active: effectiveMin }">
        <span>به‌روزرسانی اجباری</span>
        <b>{{ effectiveMin ? `برای نسخه‌های قبل از ${effectiveMin}` : 'خاموش' }}</b>
        <small v-if="settings.updated_by">آخرین تغییر: {{ settings.updated_by }}</small>
      </article>
      <article :class="{ warn: outdatedCount }">
        <span>کاربران با نسخهٔ قدیمی (۳۰ روز اخیر)</span>
        <b>{{ outdatedCount }} از {{ clients.length }}</b>
        <small v-if="failedCount">{{ failedCount }} کاربر به‌روزرسانی ناموفق داشته‌اند</small>
      </article>
    </section>

    <form class="central-panel central-stack cav-form" @submit.prevent="save">
      <div class="central-section-title">حداقل نسخهٔ لازم</div>
      <label class="central-form-label">
        حداقل نسخه
        <input v-model.trim="form.min_version" class="central-input" dir="ltr" placeholder="مثلاً 1.0.5" maxlength="20" />
      </label>
      <div class="cav-quick" v-if="deployed?.version">
        <button type="button" class="central-button secondary compact" @click="form.min_version = deployed.version">
          برابر نسخهٔ منتشرشده ({{ deployed.version }})
        </button>
      </div>
      <label class="cav-toggle">
        <input v-model="form.enforce" type="checkbox" />
        <span>
          <b>به‌روزرسانی اجباری</b>
          <small>کاربرانِ پایین‌تر از این نسخه تا به‌روزرسانی نکنند نمی‌توانند چیزی ذخیره کنند و پیامِ بدون «بعداً» می‌بینند. دیدن اطلاعات آزاد است.</small>
        </span>
      </label>
      <label class="central-form-label">
        توضیح برای کاربران (اختیاری)
        <textarea v-model="form.message" class="central-input" rows="2" maxlength="500" placeholder="مثلاً: مشکل ثبت پرداخت برطرف شد."></textarea>
      </label>
      <p class="cav-hint">
        حداقل نسخه هرگز بالاتر از نسخهٔ منتشرشده اعمال نمی‌شود تا کسی قفل نشود. برای به‌روزرسانی عادی (پیام با دکمهٔ «بعداً») لازم نیست کاری کنید؛ با هر انتشار خودکار نشان داده می‌شود.
      </p>
      <div>
        <button class="central-button" type="submit" :disabled="saving">{{ saving ? 'در حال ذخیره…' : 'ذخیره' }}</button>
      </div>
    </form>

    <section class="central-panel central-stack">
      <div class="central-section-title">نسخهٔ کاربران</div>
      <div class="cav-filters">
        <label><input v-model="onlyOutdated" type="checkbox" /> فقط نسخه‌های قدیمی</label>
      </div>
      <div class="cav-table-wrap">
        <table class="cav-table">
          <thead><tr><th>سایت</th><th>کاربر</th><th>نسخه</th><th>به‌روزرسانی ناموفق</th><th>آخرین بازدید</th></tr></thead>
          <tbody>
            <tr v-for="row in visibleClients" :key="`${row.tenant_id}-${row.user_name}`" :class="{ outdated: row.outdated }">
              <td><b>{{ row.tenant_name }}</b><small>{{ row.tenant_id }}</small></td>
              <td>{{ row.user_name || '—' }}</td>
              <td dir="ltr"><span class="central-badge" :class="{ danger: row.outdated }">{{ row.version }}</span></td>
              <td><span v-if="row.reload_failures" class="central-badge danger">{{ row.reload_failures }} بار</span><span v-else>—</span></td>
              <td>{{ dateLabel(row.last_seen_at) }}</td>
            </tr>
            <tr v-if="!visibleClients.length"><td colspan="5" class="cav-empty">موردی نیست.</td></tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import axios from "axios";

const loading = ref(false);
const saving = ref(false);
const error = ref("");
const message = ref("");
const deployed = ref(null);
const effectiveMin = ref(null);
const clients = ref([]);
const onlyOutdated = ref(false);
const settings = reactive({ min_version: null, enforce: false, message: null, updated_by: null });
const form = reactive({ min_version: "", enforce: false, message: "" });

const outdatedCount = computed(() => clients.value.filter((row) => row.outdated).length);
const failedCount = computed(() => clients.value.filter((row) => row.reload_failures > 0).length);
const visibleClients = computed(() => (onlyOutdated.value ? clients.value.filter((row) => row.outdated) : clients.value));

function apply(data) {
  deployed.value = data.deployed || null;
  effectiveMin.value = data.effective_min_version || null;
  clients.value = data.clients || [];
  Object.assign(settings, data.settings || {});
  form.min_version = settings.min_version || "";
  form.enforce = Boolean(settings.enforce);
  form.message = settings.message || "";
}

async function load() {
  loading.value = true;
  error.value = "";
  try {
    const { data } = await axios.get("/central-api/app-version");
    apply(data);
  } catch (e) {
    error.value = e.response?.data?.message || "دریافت اطلاعات نسخه ممکن نشد.";
  } finally {
    loading.value = false;
  }
}

async function save() {
  saving.value = true;
  error.value = "";
  message.value = "";
  try {
    const { data } = await axios.put("/central-api/app-version", {
      min_version: form.min_version || null,
      enforce: form.enforce,
      message: form.message || null,
    });
    apply(data);
    message.value = data.message || "ذخیره شد.";
  } catch (e) {
    error.value = e.response?.data?.message || "ذخیره ممکن نشد.";
  } finally {
    saving.value = false;
  }
}

function dateLabel(value) {
  if (!value) return "—";
  const date = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return value;
  try {
    return new Intl.DateTimeFormat("fa-IR-u-ca-persian", { month: "long", day: "numeric", hour: "2-digit", minute: "2-digit" }).format(date);
  } catch {
    return date.toLocaleString("fa-IR");
  }
}

onMounted(load);
</script>

<style scoped>
.cav-summary { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.cav-summary article { display: grid; gap: 4px; padding: 14px; border: 1px solid #e2e8f0; border-radius: 16px; background: #f8fafc; }
.cav-summary article span { color: #64748b; font-size: 11px; font-weight: 800; }
.cav-summary article b { font-size: 20px; color: #0f172a; }
.cav-summary article small { color: #94a3b8; font-size: 10px; }
.cav-summary article.active { border-color: #fecaca; background: #fef2f2; }
.cav-summary article.active b { color: #dc2626; }
.cav-summary article.warn b { color: #d97706; }
.cav-form { max-width: 640px; }
.cav-quick { margin-top: -4px; }
.cav-toggle { display: flex; align-items: flex-start; gap: 10px; padding: 12px; border: 1px solid #e2e8f0; border-radius: 14px; cursor: pointer; }
.cav-toggle input { margin-top: 4px; width: 18px; height: 18px; }
.cav-toggle span { display: grid; gap: 3px; }
.cav-toggle small { color: #64748b; font-size: 11px; line-height: 1.8; }
.cav-hint { margin: 0; color: #64748b; font-size: 11px; line-height: 1.9; }
.cav-filters { font-size: 12px; color: #475569; }
.cav-table-wrap { overflow-x: auto; }
.cav-table { width: 100%; border-collapse: collapse; font-size: 12px; }
.cav-table th, .cav-table td { padding: 9px 10px; border-bottom: 1px solid #eef2f7; text-align: right; white-space: nowrap; }
.cav-table th { color: #64748b; font-weight: 800; }
.cav-table td small { display: block; color: #94a3b8; font-size: 10px; }
.cav-table tr.outdated td { background: #fffafa; }
.cav-empty { text-align: center !important; color: #94a3b8; padding: 22px !important; }
@media (max-width: 760px) { .cav-summary { grid-template-columns: 1fr; } }
</style>
