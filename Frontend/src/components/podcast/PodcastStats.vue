<template>
  <section>
    <div class="pc-toolbar pc-stats-bar">
      <div class="pc-tabs" role="group" aria-label="بازهٔ آمار">
        <button v-for="item in RANGES" :key="item.days" type="button" :aria-pressed="days === item.days" @click="days = item.days">{{ item.label }}</button>
      </div>
      <button type="button" class="pc-secondary" :disabled="loading" @click="refresh">{{ loading ? 'در حال دریافت…' : 'به‌روزرسانی' }}</button>
    </div>
    <p v-if="error" class="pc-error" role="alert">{{ error }} <button type="button" class="pc-link" @click="refresh">تلاش دوباره</button></p>

    <!-- شنونده‌های یک اپیزود -->
    <template v-if="selected">
      <button type="button" class="pc-back" @click="close">بازگشت به آمار همهٔ اپیزودها</button>
      <h2>{{ faNumber(selected.number) }}. {{ selected.title }}</h2>
      <p v-if="selected.guest_plays" class="pc-note-small">{{ faNumber(selected.guest_plays) }} پخش هم از صفحهٔ عمومی بوده که نام شنونده ندارد.</p>
      <div v-if="listeners.length" class="pc-table-wrap">
        <table class="pc-table">
          <thead><tr><th>شنونده</th><th>مرکز</th><th>تعداد پخش</th><th>زمان شنیدن</th><th>چقدر شنیده</th><th>آخرین بار</th></tr></thead>
          <tbody>
            <tr v-for="row in listeners" :key="row.key">
              <td><strong>{{ row.name }}</strong></td>
              <td>{{ row.clinic }}</td>
              <td>{{ faNumber(row.plays) }}</td>
              <td>{{ clock(row.seconds) }}</td>
              <td><span class="pc-heard"><i><b :style="{ width: `${row.percent}%` }"></b></i>{{ faNumber(row.percent) }}٪<span v-if="row.finished" class="pc-state is-published">تا آخر</span></span></td>
              <td>{{ faDateTime(row.last_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else-if="!loading && !error" class="pc-note">در این بازه کسی از مراکز این اپیزود را گوش نکرده است.</p>
    </template>

    <template v-else-if="stats">
      <dl class="pc-totals">
        <div><dt>تعداد پخش</dt><dd>{{ faNumber(stats.totals.plays) }}</dd></div>
        <div><dt>شنوندهٔ یکتا</dt><dd>{{ faNumber(stats.totals.listeners) }}</dd></div>
        <div><dt>زمان شنیدن</dt><dd>{{ clock(stats.totals.seconds) }}</dd></div>
        <div v-if="stats.totals.guest_plays"><dt>پخش از صفحهٔ عمومی</dt><dd>{{ faNumber(stats.totals.guest_plays) }}</dd></div>
      </dl>
      <h2>اپیزودها</h2>
      <div v-if="stats.episodes.length" class="pc-table-wrap">
        <table class="pc-table">
          <thead><tr><th>اپیزود</th><th>تعداد پخش</th><th>شنوندهٔ یکتا</th><th>میانگین شنیدن</th><th>تا آخر شنیده‌اند</th><th><span class="pc-sr">شنونده‌ها</span></th></tr></thead>
          <tbody>
            <tr v-for="row in stats.episodes" :key="row.id">
              <td><strong>{{ faNumber(row.number) }}. {{ row.title }}</strong></td>
              <td>{{ faNumber(row.plays) }}</td>
              <td>{{ faNumber(row.listeners) }}</td>
              <td>{{ row.average_percent === null ? '—' : `${faNumber(row.average_percent)}٪` }}</td>
              <td>{{ faNumber(row.finished) }} نفر</td>
              <td><button type="button" class="pc-secondary" :disabled="!row.plays" @click="open(row)">چه کسانی؟</button></td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="pc-note">هنوز اپیزودی منتشر نشده است.</p>
      <template v-if="stats.clinics.length">
        <h2>مراکز</h2>
        <div class="pc-table-wrap">
          <table class="pc-table">
            <thead><tr><th>مرکز</th><th>تعداد پخش</th><th>شنوندهٔ یکتا</th><th>زمان شنیدن</th></tr></thead>
            <tbody><tr v-for="row in stats.clinics" :key="row.id"><td><strong>{{ row.name }}</strong></td><td>{{ faNumber(row.plays) }}</td><td>{{ faNumber(row.listeners) }}</td><td>{{ clock(row.seconds) }}</td></tr></tbody>
          </table>
        </div>
      </template>
      <p class="pc-note-small">هر پخش پس از ۵ ثانیه شنیدن شمرده می‌شود و بخش‌های جلو زده‌شده جزو «چقدر شنیده» نیست. شنیدن ۹۰٪ به بالا «تا آخر» حساب می‌شود.</p>
    </template>
  </section>
</template>

<script setup>
import axios from "axios";
import { ref, watch } from "vue";
import { clock, faDateTime, faNumber, requestMessage } from "../../utils/podcast";

const props = defineProps({ api: { type: String, required: true } });

const RANGES = [{ days: 7, label: "۷ روز اخیر" }, { days: 30, label: "۳۰ روز اخیر" }, { days: 90, label: "۹۰ روز اخیر" }, { days: 0, label: "همه" }];
const days = ref(30);
const stats = ref(null);
const selected = ref(null);
const listeners = ref([]);
const loading = ref(false);
const error = ref("");
let request = 0;

async function refresh() {
  const id = ++request;
  const episode = selected.value;
  loading.value = true;
  error.value = "";
  try {
    const { data } = await axios.get(`${props.api}/stats${episode ? `/${episode.id}` : ""}`, { params: { days: days.value || undefined } });
    if (id !== request) return;
    if (episode) listeners.value = data.listeners;
    else stats.value = data;
  } catch (e) {
    if (id === request) error.value = requestMessage(e, "دریافت آمار پادکست انجام نشد.");
  } finally {
    if (id === request) loading.value = false;
  }
}

function open(row) {
  selected.value = row;
  listeners.value = [];
  refresh();
}

function close() {
  selected.value = null;
  refresh();
}

watch(days, refresh);
refresh();
</script>
