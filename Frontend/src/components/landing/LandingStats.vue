<template>
  <Teleport to="body">
    <div class="lm" dir="rtl" @click.self="$emit('close')">
      <section class="lm__panel" :class="{ dark }">
        <header class="lm__head">
          <div>
            <small>گزارش صفحه</small>
            <h3>{{ page.title }}</h3>
          </div>
          <button type="button" class="lm__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </header>

        <div class="lm__days">
          <button v-for="d in [7, 30, 90, 365]" :key="d" type="button" :class="{ on: days === d }" @click="days = d; load()">{{ d === 365 ? 'یک سال' : `${d.toLocaleString('fa-IR')} روز` }}</button>
        </div>

        <div v-if="loading" class="lm__loading">در حال بارگذاری…</div>
        <p v-else-if="error" class="lm__err">{{ error }}</p>
        <template v-else-if="data">
          <div class="lm__hero">
            <div><b>{{ fa(m.visitors) }}</b><span>بازدیدکنندهٔ یکتا</span></div>
            <div><b>{{ fa(m.leads) }}</b><span>شماره ثبت کردند</span></div>
            <div><b>٪{{ Number(m.conversion || 0).toLocaleString('fa-IR') }}</b><span>نرخ تبدیل</span></div>
          </div>

          <div class="lm__grid">
            <div v-for="item in cards" :key="item.key" class="lm__card">
              <span :style="{ color: item.color, background: `${item.color}14` }"><LIcon :name="item.icon" :size="18" /></span>
              <div><b>{{ fa(m[item.key]) }}</b><small>{{ item.label }}</small></div>
            </div>
          </div>

          <div class="lm__chart">
            <div class="lm__chart-head"><b>بازدید روزانه</b><small>{{ fa(m.views) }} بازدید در کل بازه</small></div>
            <div v-if="bars.length" class="lm__bars">
              <div v-for="bar in bars" :key="bar.date" class="lm__bar" :title="`${bar.label}: ${fa(bar.value)}`">
                <i :style="{ height: `${bar.pct}%` }"></i>
              </div>
            </div>
            <p v-else class="lm__empty">هنوز بازدیدی ثبت نشده است.</p>
          </div>
        </template>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import LIcon from './LIcon.vue'
import { hideAppChrome, showAppChrome } from './chrome'
import { fa } from './schema'

export default {
  name: 'LandingStats',
  components: { LIcon },
  props: { page: { type: Object, required: true }, dark: Boolean },
  emits: ['close'],
  data: () => ({ days: 30, data: null, loading: true, error: '' }),
  computed: {
    m() {
      const m = { ...(this.data?.metrics || {}) }
      if (this.data && this.data.responses !== undefined) {
        m.responses = this.data.responses
        m.completion = m.visitors ? Math.min(100, Math.round((this.data.responses * 100) / m.visitors)) : 0
      }
      return m
    },
    cards() {
      // فرم: بازدید و تکمیل جدا نشان داده می‌شود.
      if (this.data && this.data.responses !== undefined) {
        return [
          { key: 'views', label: 'بازدید فرم', icon: 'eye', color: '#2563eb' },
          { key: 'visitors', label: 'بازدیدکنندهٔ یکتا', icon: 'users', color: '#7c3aed' },
          { key: 'responses', label: 'تکمیل و ارسال', icon: 'check', color: '#16a34a' },
          { key: 'completion', label: 'درصد تکمیل', icon: 'chart', color: '#ea580c' },
        ]
      }
      return [
        { key: 'views', label: 'کل بازدیدها', icon: 'eye', color: '#2563eb' },
        { key: 'video_plays', label: 'پخش ویدیو', icon: 'video', color: '#7c3aed' },
        { key: 'audio_plays', label: 'پخش ویس', icon: 'audio', color: '#0d9488' },
        { key: 'button_clicks', label: 'کلیک دکمه‌ها', icon: 'button', color: '#ea580c' },
        { key: 'call_clicks', label: 'کلیک تماس', icon: 'phone', color: '#16a34a' },
        { key: 'social_clicks', label: 'کلیک شبکه‌های اجتماعی', icon: 'social', color: '#db2777' },
        { key: 'location_clicks', label: 'مسیریابی', icon: 'location', color: '#f59e0b' },
        { key: 'wheel_spins', label: 'چرخش گردونه', icon: 'wheel', color: '#0ea5e9' },
      ]
    },
    bars() {
      const daily = this.data?.daily || {}
      const out = []
      const max = Math.max(1, ...Object.values(daily).map(Number))
      for (let i = this.days - 1; i >= 0; i--) {
        const d = new Date(Date.now() - i * 86400000)
        const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` // تاریخ محلی، هم‌خوان با منطقهٔ زمانی سرور
        const value = Number(daily[key] || 0)
        out.push({ date: key, value, pct: Math.max(value ? 6 : 2, (value / max) * 100), label: d.toLocaleDateString('fa-IR') })
      }
      return this.days > 90 ? out.filter((_, i) => i % 7 === 0) : out
    },
  },
  mounted() { hideAppChrome(); this.load() },
  beforeUnmount() { showAppChrome() },
  methods: {
    fa,
    async load() {
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get(`/api/landing-pages/${this.page.id}/stats`, { params: { days: this.days } })
        this.data = data
      } catch (e) {
        this.error = e.response?.data?.message || 'گزارش بارگذاری نشد.'
      } finally {
        this.loading = false
      }
    },
  },
}
</script>

<style scoped>
.lm { position: fixed; inset: 0; z-index: 10020; background: rgba(15,23,42,.45); display: flex; align-items: flex-end; justify-content: center; font-family: Vazir, sans-serif; }
.lm__panel { --bg: #fff; --soft: #f1f5f9; --border: #e5e9f0; --text: #0f172a; --muted: #64748b;
  width: 100%; max-width: 640px; max-height: 92vh; overflow-y: auto; box-sizing: border-box; background: var(--bg); color: var(--text); border-radius: 24px 24px 0 0; padding: 16px 16px calc(20px + env(safe-area-inset-bottom)); display: grid; gap: 14px; }
.lm__panel.dark { --bg: #1a1c22; --soft: #22252d; --border: #2c3038; --text: #e8eaed; --muted: #a3aab5; }
@media (min-width: 700px) { .lm { align-items: center; } .lm__panel { border-radius: 24px; } }
.lm__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
.lm__head small { color: var(--muted); font-size: 12px; }
.lm__head h3 { margin: 2px 0 0; font-size: 18px; }
.lm__x { width: 36px; height: 36px; border: 0; border-radius: 50%; background: var(--soft); color: var(--muted); display: grid; place-items: center; cursor: pointer; }
.lm__days { display: flex; gap: 6px; overflow-x: auto; }
.lm__days button { border: 1px solid var(--border); border-radius: 99px; padding: 7px 14px; background: var(--bg); color: var(--muted); font: inherit; font-size: 12.5px; cursor: pointer; white-space: nowrap; }
.lm__days button.on { background: #2563eb; border-color: #2563eb; color: #fff; }
.lm__hero { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; padding: 14px 10px; border-radius: 18px; background: linear-gradient(135deg, #2563eb, #4f46e5); color: #fff; text-align: center; }
.lm__hero b { display: block; font-size: 22px; font-weight: 900; }
.lm__hero span { font-size: 11.5px; opacity: .9; }
.lm__grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
@media (min-width: 560px) { .lm__grid { grid-template-columns: repeat(4, 1fr); } }
.lm__card { display: flex; align-items: center; gap: 8px; padding: 10px; border-radius: 14px; border: 1px solid var(--border); }
.lm__card > span { width: 36px; height: 36px; flex: 0 0 36px; border-radius: 11px; display: grid; place-items: center; }
.lm__card b { display: block; font-size: 16px; }
.lm__card small { display: block; font-size: 11px; color: var(--muted); line-height: 1.6; }
.lm__chart { padding: 12px; border-radius: 16px; background: var(--soft); }
.lm__chart-head { display: flex; justify-content: space-between; align-items: baseline; font-size: 13px; margin-bottom: 10px; }
.lm__chart-head small { color: var(--muted); font-size: 11.5px; }
.lm__bars { height: 120px; display: flex; align-items: flex-end; gap: 2px; direction: ltr; }
.lm__bar { flex: 1; height: 100%; display: flex; align-items: flex-end; }
.lm__bar i { display: block; width: 100%; border-radius: 4px 4px 0 0; background: #3b82f6; }
.lm__loading, .lm__empty { text-align: center; color: var(--muted); font-size: 13px; padding: 20px; }
.lm__err { color: #dc2626; text-align: center; }
</style>
