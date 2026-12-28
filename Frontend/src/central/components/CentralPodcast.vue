<template>
  <div class="central-view central-stack" dir="rtl">
    <nav class="cpo-tabs" aria-label="بخش‌های پادکست">
      <button type="button" :aria-pressed="tab === 'content'" @click="tab = 'content'">محتوا و بنرها</button>
      <button type="button" :aria-pressed="tab === 'settings'" @click="tab = 'settings'">دسترسی مراکز و انتشار عمومی</button>
    </nav>

    <section v-if="tab === 'content'" class="central-panel"><PodcastManager api="/central-api/podcast" /></section>

    <template v-else>
      <p v-if="error" class="central-error" role="alert">{{ error }}</p>
      <p v-if="message" class="central-message" role="status">{{ message }}</p>
      <form v-if="settings" class="central-stack" @submit.prevent="save">
        <section class="central-panel cpo-grid">
          <h2>چه مراکزی پادکست را می‌بینند؟</h2>
          <label class="cpo-check"><input v-model="settings.audience" type="radio" value="selected">فقط مراکز انتخاب‌شده</label>
          <label class="cpo-check"><input v-model="settings.audience" type="radio" value="all">همهٔ مراکز</label>
          <div class="wide cpo-tenants">
            <table>
              <thead><tr><th>مرکز</th><th>دیدن پادکست</th><th>مدیریت محتوا</th></tr></thead>
              <tbody>
                <tr v-for="tenant in tenants" :key="tenant.id">
                  <td>{{ tenant.name }} <small dir="ltr">{{ tenant.id }}</small></td>
                  <td><input v-if="settings.audience === 'selected'" v-model="settings.tenant_ids" type="checkbox" :value="tenant.id" :aria-label="`دیدن پادکست در ${tenant.name}`"><span v-else>فعال</span></td>
                  <td><input v-model="settings.editor_tenant_ids" type="checkbox" :value="tenant.id" :disabled="settings.audience === 'selected' && !settings.tenant_ids.includes(tenant.id)" :aria-label="`مدیریت محتوا در ${tenant.name}`"></td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="wide central-field-note">محتوا بین همهٔ مراکز مشترک است. «مدیریت محتوا» را فقط برای مرکزی روشن کنید که تیم خودتان در آن کار می‌کند؛ پس از انتشار می‌توانید آن را خاموش و محتوا را فقط از همین پنل مدیریت کنید.</p>
        </section>

        <section class="central-panel cpo-grid">
          <h2>صفحه‌های عمومی و جست‌وجوی گوگل</h2>
          <label class="cpo-check wide"><input v-model="settings.public_enabled" type="checkbox">انتشار عمومی روشن باشد</label>
          <label class="central-form-label wide">دامنهٔ مجموعه
            <input v-model.trim="settings.public_origin" class="central-input cpo-ltr" maxlength="200" placeholder="https://example.ir">
            <small>صفحه‌ها در مسیر <bdi dir="ltr">/podcast</bdi> همین دامنه منتشر می‌شوند. دامنه باید به همین سرور وصل باشد. دامنهٔ اصلی برند از زیردامنه بهتر است، چون اعتبار جست‌وجو همان‌جا جمع می‌شود.</small>
          </label>
          <p v-if="settings.public_origin" class="wide cpo-links">
            <a :href="`${settings.public_origin}/podcast`" target="_blank" rel="noopener">صفحهٔ عمومی</a>
            <a :href="`${settings.public_origin}/podcast-sitemap.xml`" target="_blank" rel="noopener">نقشهٔ سایت برای سرچ کنسول</a>
          </p>
          <label class="central-form-label">نام پادکست<input v-model="settings.series_title" class="central-input" maxlength="120" required></label>
          <label class="central-form-label">نام مجموعه یا برند<input v-model="settings.publisher_name" class="central-input" maxlength="120"></label>
          <label class="central-form-label wide">معرفی پادکست<textarea v-model="settings.series_description" class="central-input" rows="3" maxlength="500" required></textarea></label>
        </section>

        <section class="central-panel cpo-grid">
          <h2>معرفی نرم‌افزار در صفحه‌های عمومی</h2>
          <label class="central-form-label">تیتر<input v-model="settings.cta_title" class="central-input" maxlength="120"></label>
          <label class="central-form-label">متن دکمه<input v-model="settings.cta_label" class="central-input" maxlength="60"></label>
          <label class="central-form-label wide">توضیح<textarea v-model="settings.cta_text" class="central-input" rows="2" maxlength="500"></textarea></label>
          <label class="central-form-label wide">نشانی صفحهٔ معرفی یا فروش
            <input v-model.trim="settings.cta_url" class="central-input cpo-ltr" type="url" maxlength="500" placeholder="https://">
            <small>تا وقتی خالی باشد، این بخش در صفحه‌های عمومی دیده نمی‌شود.</small>
          </label>
        </section>
        <div><button class="central-button" type="submit" :disabled="busy">{{ busy ? 'در حال ذخیره…' : 'ذخیرهٔ تنظیمات' }}</button></div>
      </form>
    </template>
  </div>
</template>

<script setup>
import axios from "axios";
import { onMounted, ref } from "vue";
import PodcastManager from "../../components/podcast/PodcastManager.vue";
import { requestMessage } from "../../utils/podcast";

const tab = ref("content");
const settings = ref(null);
const tenants = ref([]);
const busy = ref(false);
const error = ref("");
const message = ref("");

async function load() {
  try {
    const { data } = await axios.get("/central-api/podcast/settings");
    settings.value = data.settings;
    tenants.value = data.tenants;
  } catch (e) {
    error.value = requestMessage(e, "دریافت تنظیمات پادکست انجام نشد.");
  }
}

async function save() {
  busy.value = true; error.value = ""; message.value = "";
  try {
    const { data } = await axios.put("/central-api/podcast/settings", settings.value);
    settings.value = data.settings;
    message.value = data.message;
  } catch (e) {
    error.value = requestMessage(e, "ذخیرهٔ تنظیمات انجام نشد.");
  } finally {
    busy.value = false;
    window.scrollTo(0, 0);
    document.querySelector(".central-content")?.scrollTo(0, 0);
  }
}

onMounted(load);
</script>

<style scoped>
.cpo-tabs{display:flex;gap:6px;flex-wrap:wrap}
.cpo-tabs button{min-height:42px;padding:8px 16px;border:1px solid var(--central-line);border-radius:10px;background:var(--central-paper);color:var(--central-ink-soft);font-weight:700;cursor:pointer}
.cpo-tabs button[aria-pressed="true"]{background:var(--central-green);border-color:var(--central-green);color:#fff}
.cpo-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.cpo-grid h2{grid-column:1/-1;margin:0;font-size:17px}
.cpo-grid .wide{grid-column:1/-1;margin:0}
.cpo-grid textarea.central-input{height:auto;padding:10px 12px;line-height:1.8;resize:vertical}
.cpo-grid small{line-height:1.8}
.cpo-check{display:flex;align-items:center;gap:9px;min-height:36px;cursor:pointer}
.cpo-grid input:is([type="checkbox"],[type="radio"]){width:18px;height:18px;accent-color:var(--central-green)}
.cpo-ltr{direction:ltr!important;text-align:left!important}
.cpo-tenants{overflow-x:auto}
.cpo-tenants table{width:100%;border-collapse:collapse;font-size:14px}
.cpo-tenants :is(th,td){padding:9px 6px;border-bottom:1px solid var(--central-line);text-align:right}
.cpo-tenants th{color:var(--central-muted);font-size:12.5px}
.cpo-tenants small{color:var(--central-muted)}
.cpo-links{display:flex;gap:20px;flex-wrap:wrap}.cpo-links a{color:var(--central-green);text-decoration:underline;text-underline-offset:5px}
@media(max-width:800px){.cpo-grid{grid-template-columns:1fr}}
</style>
