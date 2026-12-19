<template>
  <Teleport to="body">
    <div class="dam" :class="{ 'dam--dark': dark }" dir="rtl" @mousedown="pressed = $event.target === $event.currentTarget" @click.self="pressed && $emit('close')">
      <section ref="panel" class="dam-panel" role="dialog" aria-modal="true" :aria-label="`${title}، ${label}`" tabindex="-1" @keydown.esc.stop="$emit('close')">
        <header class="dam-head">
          <div class="dam-title">
            <strong>{{ label }}</strong>
            <small>{{ title }} · {{ summary }}</small>
          </div>
          <ExcelIconButton v-if="canExport && rows.length" :busy="exporting" title="خروجی اکسل این فهرست" @click="exportList" />
          <button type="button" class="dam-close" aria-label="بستن" @click="$emit('close')">✕</button>
        </header>
        <p v-if="exportError" class="dam-error" role="alert">{{ exportError }}</p>
        <div v-if="loading" class="dam-state" aria-live="polite"><span class="dam-spin"></span>در حال دریافت فهرست…</div>
        <div v-else-if="error" class="dam-state dam-error" role="alert">{{ error }} <button type="button" class="dam-more" @click="load">تلاش دوباره</button></div>
        <div v-else-if="!rows.length" class="dam-state">در این بازه کسی در این گروه نیست.</div>
        <ol v-else class="dam-list">
          <li v-for="(row, index) in shown" :key="index">
            <span class="dam-index">{{ fa(index + 1) }}</span>
            <span class="dam-name">{{ row.name }}</span>
            <a v-if="isDialable(row.phone)" class="dam-phone" dir="ltr" :href="`tel:${row.phone}`">{{ row.phone }}</a>
            <span v-else class="dam-phone dam-phone--none" :dir="row.phone ? 'ltr' : 'rtl'">{{ row.phone || 'بدون شماره' }}</span>
          </li>
          <li v-if="shown.length < rows.length" class="dam-rest"><button type="button" class="dam-more" @click="limit += 200">نمایش بیشتر ({{ fa(rows.length - shown.length) }} نفر دیگر)</button></li>
        </ol>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import ExcelIconButton from './ExcelIconButton.vue'
import { downloadReportExcel } from '../../services/reportExcel'

export default {
  name: 'DashboardAudienceModal',
  components: { ExcelIconButton },
  props: {
    dashboard: { type: String, required: true },
    group: { type: String, required: true },
    label: { type: String, required: true },
    title: { type: String, required: true },
    from: { type: String, required: true },
    to: { type: String, required: true },
    canExport: { type: Boolean, default: false },
    dark: { type: Boolean, default: false },
  },
  emits: ['close'],
  data: () => ({ rows: [], visits: 0, loading: true, error: '', exporting: false, exportError: '', limit: 200, pressed: false }),
  computed: {
    shown() { return this.rows.slice(0, this.limit) },
    params() { return { group: this.group, from: this.from, to: this.to } },
    summary() {
      const range = `${this.from} تا ${this.to}`
      if (this.loading || this.error) return range
      const people = `${this.fa(this.rows.length)} ${this.dashboard === 'reasons' ? 'لید' : 'مشتری'}`
      return this.visits > this.rows.length ? `${people} (${this.fa(this.visits)} نوبت) · ${range}` : `${people} · ${range}`
    },
  },
  mounted() {
    this.previousFocus = document.activeElement
    this.$refs.panel.focus()
    this.load()
  },
  beforeUnmount() { this.previousFocus?.focus?.() },
  methods: {
    fa(value) { return Number(value || 0).toLocaleString('fa-IR') },
    isDialable(phone) { return /^[+\d\s-]{5,}$/.test(String(phone || '')) },
    async load() {
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get(`/api/reports/dashboards/${this.dashboard}/customers`, { params: this.params })
        this.rows = data.rows || []
        this.visits = Number(data.visits || 0)
      } catch (error) {
        this.error = error.response?.data?.message || 'دریافت فهرست مشتریان انجام نشد.'
      } finally {
        this.loading = false
      }
    },
    async exportList() {
      if (this.exporting) return
      this.exporting = true
      this.exportError = ''
      try {
        await downloadReportExcel(`/api/reports/dashboards/${this.dashboard}/customers/export`, this.params, `${this.title} - ${this.label}`)
      } catch (error) {
        this.exportError = error.message
      } finally {
        this.exporting = false
      }
    },
  },
}
</script>

<style scoped>
.dam { position:fixed; inset:0; z-index:2147483600; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.45); }
.dam-panel { width:100%; max-width:520px; max-height:min(85vh,760px); display:flex; flex-direction:column; overflow:hidden; border-radius:18px; background:#fff; color:#0f172a; box-shadow:0 24px 64px rgba(15,23,42,.3); outline:none; }
.dam-head { display:flex; align-items:center; gap:8px; padding:16px 18px; border-bottom:1px solid #e2e8f0; }
.dam-title { flex:1; min-width:0; display:flex; flex-direction:column; gap:4px; }
.dam-title strong { font-size:16px; font-weight:800; overflow-wrap:anywhere; }
.dam-title small { font-size:11.5px; line-height:1.8; color:#64748b; }
.dam-close { width:34px; height:34px; flex-shrink:0; border:0; border-radius:10px; background:#f1f5f9; color:#475569; font-size:14px; cursor:pointer; }
.dam-close:focus-visible, .dam-more:focus-visible { outline:2px solid #2563eb; outline-offset:2px; }
.dam-state { display:flex; align-items:center; justify-content:center; flex-wrap:wrap; gap:10px; padding:44px 20px; font-size:13px; color:#64748b; }
.dam-error { color:#b91c1c; font-size:12.5px; }
p.dam-error { margin:0; padding:10px 18px 0; }
.dam-spin { width:18px; height:18px; border:2px solid #cbd5e1; border-top-color:#2563eb; border-radius:50%; animation:dam-spin .8s linear infinite; }
@keyframes dam-spin { to { transform:rotate(360deg) } }
.dam-list { list-style:none; margin:0; padding:6px 18px 14px; overflow:auto; }
.dam-list li { display:flex; align-items:center; gap:10px; padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:13px; }
.dam-list li:last-child { border-bottom:0; }
.dam-index { width:34px; flex-shrink:0; color:#94a3b8; font-size:11.5px; }
.dam-name { flex:1; min-width:0; font-weight:700; overflow-wrap:anywhere; }
.dam-phone { color:#1d4ed8; text-decoration:none; font-variant-numeric:tabular-nums; white-space:nowrap; }
.dam-phone--none { color:#94a3b8; }
.dam-list .dam-rest { justify-content:center; }
.dam-more { border:1px solid #bfdbfe; border-radius:10px; background:#eff6ff; color:#1d4ed8; padding:8px 14px; font:inherit; font-size:12px; font-weight:700; cursor:pointer; }
.dam--dark .dam-panel { background:#1a1c22; color:#e8eaed; }
.dam--dark .dam-head { border-color:#2c3038; }
.dam--dark .dam-title small { color:#9aa0a6; }
.dam--dark .dam-close { background:#2a2f3a; color:#c5cad3; }
.dam--dark .dam-list li { border-color:#262a33; }
.dam--dark .dam-phone { color:#93c5fd; }
.dam--dark .dam-phone--none { color:#7b818b; }
.dam--dark .dam-error { color:#fca5a5; }
.dam--dark .dam-more { background:#1e3a5f; border-color:#2f5d92; color:#bfdbfe; }
@media (max-width:600px) { .dam { padding:10px; } .dam-head { padding:14px; } .dam-list { padding:4px 14px 12px; } }
@media (prefers-reduced-motion:reduce) { .dam-spin { animation-duration:2.4s; } }
</style>
