<template>
  <Teleport to="body">
    <div class="pfr" dir="rtl" @click.self="$emit('close')">
      <section class="pfr-panel" role="dialog" aria-modal="true" aria-labelledby="pfr-title">
        <header>
          <button v-if="open" type="button" class="pfr-ib" aria-label="بازگشت به فهرست فرم‌ها" @click="open = null"><LIcon name="back" :size="18" /></button>
          <div>
            <b id="pfr-title">{{ open ? open.title : 'فرم‌ها و پاسخ‌ها' }}</b>
            <small>{{ open ? when(open.created_at) : patientName }}</small>
          </div>
          <span v-if="open && open.max_score" class="pfr-score">{{ fa(open.score) }} از {{ fa(open.max_score) }}</span>
          <button ref="close" type="button" class="pfr-ib" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </header>

        <div class="pfr-body">
          <p v-if="loading" class="pfr-empty">در حال دریافت فرم‌ها…</p>
          <p v-else-if="error" class="pfr-empty err">{{ error }} <button type="button" @click="load">تلاش دوباره</button></p>
          <p v-else-if="!rows.length" class="pfr-empty">این مشتری هنوز فرمی را پاسخ نداده است.<br><small>پاسخ‌ها با شمارهٔ موبایل پرونده یا لینک پیامکی فرم به اینجا وصل می‌شوند.</small></p>

          <ul v-else-if="!open" class="pfr-list">
            <li v-for="r in rows" :key="r.id">
              <button type="button" @click="open = r">
                <LIcon name="list" :size="20" />
                <span>
                  <b>{{ r.title }}</b>
                  <small>{{ when(r.created_at) }} · {{ fa(answered(r).length) }} پاسخ</small>
                  <em v-if="r.shared_phone">این شماره در چند پرونده ثبت است{{ r.name ? `؛ نام نوشته‌شده: ${r.name}` : '' }}</em>
                </span>
                <i aria-hidden="true">‹</i>
              </button>
            </li>
          </ul>

          <dl v-else class="pfr-answers">
            <div v-for="a in open.answers" :key="a.id" :class="{ good: a.is_correct === true, bad: a.is_correct === false }">
              <dt>{{ a.label || 'سؤال بدون عنوان' }}</dt>
              <dd>
                <span v-if="blank(a)" class="muted">بدون پاسخ</span>
                <template v-else-if="a.type === 'choice'"><span v-for="(label, i) in a.labels" :key="i" class="chip">{{ label }}</span></template>
                <span v-else-if="a.type === 'rating'">{{ fa(a.value) }} از {{ fa(a.max || 5) }} ستاره</span>
                <template v-else-if="a.files">
                  <template v-for="(f, i) in a.files" :key="i">
                    <a v-if="(f.mime || '').startsWith('image/')" :href="f.url" target="_blank" rel="noopener"><img :src="f.url" :alt="f.name || 'تصویر'"></a>
                    <audio v-else-if="a.type === 'audio' || (f.mime || '').startsWith('audio/')" :src="f.url" controls preload="none"></audio>
                    <a v-else :href="f.url" target="_blank" rel="noopener">{{ f.name || 'دانلود فایل' }}</a>
                  </template>
                </template>
                <span v-else :dir="a.type === 'phone' ? 'ltr' : undefined">{{ a.value }}</span>
              </dd>
            </div>
          </dl>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import LIcon from './landing/LIcon.vue'

export default {
  name: 'PatientFormResponses',
  components: { LIcon },
  props: { patient: { type: Object, required: true } },
  emits: ['close'],
  data: () => ({ rows: [], open: null, loading: true, error: '' }),
  computed: {
    patientName() { return `${this.patient.first_name || ''} ${this.patient.last_name || ''}`.trim() },
  },
  mounted() {
    this.load()
    window.addEventListener('keydown', this.onKey)
    this.$nextTick(() => this.$refs.close?.focus())
  },
  beforeUnmount() { window.removeEventListener('keydown', this.onKey) },
  methods: {
    async load() {
      this.loading = true
      this.error = ''
      try {
        const res = await fetch(`/api/patients/${this.patient.id}/form-responses`, { headers: { Accept: 'application/json' } })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message || 'دریافت فرم‌ها انجام نشد.')
        this.rows = data.responses || []
      } catch (e) {
        this.error = e.message || 'دریافت فرم‌ها انجام نشد.'
      } finally {
        this.loading = false
      }
    },
    onKey(e) {
      if (e.key !== 'Escape') return
      if (this.open) this.open = null
      else this.$emit('close')
    },
    fa(v) { return Number(v || 0).toLocaleString('fa-IR', { maximumFractionDigits: 2 }) },
    when(iso) { return iso ? new Date(iso).toLocaleString('fa-IR', { dateStyle: 'medium', timeStyle: 'short' }) : '' },
    answered(r) { return (r.answers || []).filter((a) => !this.blank(a)) },
    blank(a) {
      if (a.files) return !a.files.length
      if (Array.isArray(a.value)) return !a.value.length
      return a.value === null || a.value === undefined || a.value === ''
    },
  },
}
</script>

<style scoped>
.pfr { --card: #fff; --soft: #f4f7fb; --line: #e3e9f1; --text: #0f172a; --muted: #64748b;
  position: fixed; inset: 0; z-index: 10040; display: grid; place-items: center; padding: 16px; background: rgba(15,23,42,.45); font-family: Vazir, sans-serif; }
:global(body.dark .pfr) { --card: #1a1c22; --soft: #22252d; --line: #2c3038; --text: #e8eaed; --muted: #a3aab5; }
.pfr-panel { width: min(620px, 100%); max-height: min(82vh, 820px); display: flex; flex-direction: column; border-radius: 20px; background: var(--card); color: var(--text); box-shadow: 0 24px 60px rgba(15,23,42,.28); overflow: hidden; }
header { display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-bottom: 1px solid var(--line); }
header > div { flex: 1; min-width: 0; display: grid; gap: 2px; }
header b { font-size: 16px; }
small { color: var(--muted); font-size: 12px; }
.pfr-ib { width: 38px; height: 38px; display: grid; place-items: center; border: 1px solid var(--line); border-radius: 11px; background: var(--card); color: var(--muted); cursor: pointer; }
.pfr-score { padding: 4px 10px; border-radius: 9px; background: var(--soft); font-size: 13px; font-weight: 700; }
.pfr-body { overflow-y: auto; padding: 14px 16px 18px; }
.pfr-empty { margin: 0; padding: 34px 10px; text-align: center; color: var(--muted); line-height: 2; font-size: 14px; }
.pfr-empty.err { color: #dc2626; }
.pfr-empty button { border: 0; background: transparent; color: #2563eb; font: inherit; cursor: pointer; }
.pfr-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.pfr-list button { width: 100%; display: flex; align-items: center; gap: 12px; padding: 12px; border: 1px solid var(--line); border-radius: 14px; background: var(--card); color: #2563eb; font: inherit; text-align: right; cursor: pointer; }
.pfr-list button:hover { border-color: #93c5fd; background: var(--soft); }
.pfr-list span { flex: 1; min-width: 0; display: grid; gap: 3px; color: var(--text); }
.pfr-list b { font-size: 14px; }
.pfr-list em { font-style: normal; font-size: 12px; color: #b45309; }
.pfr-list i { font-style: normal; font-size: 20px; color: var(--muted); }
.pfr-answers { margin: 0; display: grid; gap: 8px; }
.pfr-answers > div { padding: 10px 12px; border-radius: 12px; background: var(--soft); }
.pfr-answers .good { box-shadow: inset -3px 0 #16a34a; }
.pfr-answers .bad { box-shadow: inset -3px 0 #dc2626; }
dt { font-size: 12.5px; color: var(--muted); margin-bottom: 4px; }
dd { margin: 0; display: flex; flex-wrap: wrap; gap: 6px; font-size: 14px; font-weight: 700; line-height: 1.9; white-space: pre-line; overflow-wrap: anywhere; }
dd .muted { color: var(--muted); font-weight: 400; }
.chip { padding: 2px 10px; border-radius: 99px; background: #dbeafe; color: #1e40af; font-size: 13px; }
dd img { width: 110px; height: 90px; object-fit: contain; border-radius: 10px; background: #fff; border: 1px solid var(--line); }
dd audio { width: 100%; }
@media (max-width: 640px) { .pfr { padding: 0; place-items: end stretch; } .pfr-panel { width: 100%; max-height: 90vh; border-radius: 20px 20px 0 0; } }
</style>
