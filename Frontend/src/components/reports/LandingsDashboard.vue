<template>
  <div class="mdb mdb-landings" :aria-busy="loading">
    <p v-if="error" class="mdb-note mdb-error" role="alert">{{ error }} <button type="button" @click="load">تلاش دوباره</button></p>
    <p v-else-if="!data" class="mdb-note" role="status">در حال دریافت آمار لندینگ‌ها…</p>
    <p v-else-if="!data.pages.length" class="mdb-note">هنوز لندینگی ساخته نشده است.</p>
    <template v-else>
      <div class="mdb-tiles">
        <div v-for="item in winners" :key="item.key">
          <span>{{ item.title }}</span>
          <b class="name">{{ item.page ? item.page.title : '—' }}</b>
          <small>{{ item.page ? `${value(item.page, item.key)} ${item.unit}` : 'در این بازه آماری ثبت نشده' }}</small>
        </div>
      </div>
      <div class="mdb-table" tabindex="0" role="region" aria-label="مقایسهٔ لندینگ‌ها">
        <table>
          <thead>
            <tr>
              <th>لندینگ</th>
              <th v-for="column in COLUMNS" :key="column.key" :aria-sort="sort === column.key ? 'descending' : 'none'">
                <button type="button" class="mdb-sort" :title="`مرتب‌سازی بر اساس ${column.label}`" @click="sort = column.key">{{ column.label }}{{ sort === column.key ? ' ↓' : '' }}</button>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="page in rows" :key="page.id">
              <th class="wrap" scope="row">
                {{ page.title }} <span v-if="!page.is_active" class="mdb-pill">غیرفعال</span>
                <span class="mdb-track"><i :style="{ width: `${best[sort] ? page.metrics[sort] * 100 / best[sort] : 0}%` }"></i></span>
              </th>
              <td v-for="column in COLUMNS" :key="column.key" :class="{ 'mdb-best': rows.length > 1 && best[column.key] > 0 && page.metrics[column.key] === best[column.key] }">{{ value(page, column.key) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <small class="mdb-hint">برای مقایسه با هر معیار روی عنوان ستون بزنید؛ بهترین عدد هر ستون سبز است.</small>
    </template>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useModuleDashboard } from './useModuleDashboard'
import './moduleDashboards.css'

const props = defineProps({ from: { type: String, required: true }, to: { type: String, required: true } })
const { data, error, loading, load } = useModuleDashboard('/api/reports/modules/landings', props)
defineExpose({ load })

// همان معیارهای گزارش هر صفحه در لندینگ‌ساز
const COLUMNS = [
  { key: 'views', label: 'کل بازدیدها' },
  { key: 'visitors', label: 'بازدیدکنندهٔ یکتا' },
  { key: 'leads', label: 'شماره ثبت‌شده' },
  { key: 'conversion', label: 'نرخ تبدیل' },
  { key: 'button_clicks', label: 'کلیک دکمه‌ها' },
  { key: 'call_clicks', label: 'کلیک تماس' },
  { key: 'social_clicks', label: 'شبکه‌های اجتماعی' },
  { key: 'location_clicks', label: 'مسیریابی' },
  { key: 'video_plays', label: 'پخش ویدیو' },
  { key: 'audio_plays', label: 'پخش ویس' },
  { key: 'wheel_spins', label: 'چرخش گردونه' },
]
const sort = ref('views')
const by = (key) => [...data.value.pages].sort((a, b) => b.metrics[key] - a.metrics[key] || b.metrics.views - a.metrics.views)
const rows = computed(() => by(sort.value))
const best = computed(() => Object.fromEntries(COLUMNS.map(({ key }) => [key, Math.max(...data.value.pages.map((page) => page.metrics[key]))])))
const winners = computed(() => [
  { key: 'views', title: 'بیشترین بازدید', unit: 'بازدید' },
  { key: 'leads', title: 'بیشترین شمارهٔ ثبت‌شده', unit: 'شماره' },
  { key: 'conversion', title: 'بهترین نرخ تبدیل', unit: 'تبدیل' },
].map((item) => ({ ...item, page: best.value[item.key] > 0 ? by(item.key)[0] : null })))
const value = (page, key) => `${Number(page.metrics[key]).toLocaleString('fa-IR')}${key === 'conversion' ? '٪' : ''}`
</script>
