<template>
  <div class="piw-root" role="dialog" aria-modal="true" aria-labelledby="piw-title">
    <div class="piw-backdrop" @click="onBackdrop"></div>
    <div class="piw-panel">
      <header class="piw-header">
        <div class="piw-brand">
          <span class="piw-mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.6"/><path d="M14 3v5h5M9 13h6M9 17h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          </span>
          <div>
            <h2 id="piw-title">ورود پرونده از اکسل</h2>
            <p>ستون‌های فایل را به فیلدهای کلینیک وصل کنید و یک‌جا وارد کنید.</p>
          </div>
        </div>
        <button type="button" class="piw-close" :disabled="importing" @click="close" aria-label="بستن">×</button>
      </header>

      <nav class="piw-steps" aria-label="مراحل ورود از اکسل">
        <button
          v-for="item in stepMeta"
          :key="item.id"
          type="button"
          class="piw-step"
          :class="{ active: step === item.id, done: step > item.id }"
          :disabled="importing || item.id > maxReachableStep"
          @click="step = item.id"
        >
          <span class="piw-step-index">{{ toFa(item.id) }}</span>
          <span class="piw-step-label">{{ item.label }}</span>
        </button>
      </nav>

      <div class="piw-body">
        <!-- Step 1: upload -->
        <section v-show="step === 1" class="piw-pane">
          <div
            class="piw-drop"
            :class="{ dragging: dragging, ready: !!analyzeResult }"
            @dragenter.prevent="dragging = true"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
            @click="pickFile"
          >
            <input ref="fileInput" type="file" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hidden @change="onFileInput" />
            <div class="piw-drop-visual" aria-hidden="true">
              <svg viewBox="0 0 64 64" fill="none"><rect x="10" y="8" width="44" height="48" rx="8" stroke="currentColor" stroke-width="2"/><path d="M22 28h20M22 36h14M32 18v20" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="46" cy="46" r="10" fill="#0f766e"/><path d="M46 41v10M41 46h10" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>
            </div>
            <strong>{{ analyzeResult ? analyzeResult.original_name : 'فایل Excel را اینجا رها کنید' }}</strong>
            <span>{{ analyzeResult ? `${toFa(analyzeResult.total_rows)} ردیف آمادهٔ نگاشت` : 'یا کلیک کنید و فایل .xlsx را انتخاب کنید' }}</span>
          </div>
          <p v-if="analyzeError" class="piw-error">{{ analyzeError }}</p>
          <p v-if="analyzing" class="piw-hint">در حال خواندن فایل…</p>
        </section>

        <!-- Step 2: mapping -->
        <section v-show="step === 2" class="piw-pane">
          <div class="piw-map-layout">
            <div class="piw-map-col">
              <h3>این‌ها در فایل بود</h3>
              <ul class="piw-source-list">
                <li v-for="header in analyzeResult?.headers || []" :key="header.index">
                  <b>{{ header.name }}</b>
                  <small v-if="header.sample">مثلاً «{{ header.sample }}»</small>
                  <small v-else>{{ toFa(header.non_empty) }} مقدار</small>
                </li>
              </ul>
            </div>
            <div class="piw-map-col piw-map-col--targets">
              <h3>این‌ها می‌روند اینجا</h3>
              <div class="piw-map-rows">
                <label v-for="field in targetFieldsOrdered" :key="field.key" class="piw-map-row">
                  <span class="piw-map-target">{{ field.label }}</span>
                  <span class="piw-map-arrow" aria-hidden="true">←</span>
                  <select v-model="mapping[field.key]">
                    <option value="">— نگاشت نشود —</option>
                    <option
                      v-for="header in analyzeResult?.headers || []"
                      :key="`${field.key}-${header.index}`"
                      :value="header.name"
                    >
                      {{ header.name }}
                    </option>
                  </select>
                </label>
              </div>
            </div>
          </div>
          <p class="piw-policy">{{ analyzeResult?.duplicate_policy }}</p>
        </section>

        <!-- Step 3: confirm + progress -->
        <section v-show="step === 3" class="piw-pane">
          <div v-if="!importing && !report" class="piw-confirm">
            <h3>تأیید ورود</h3>
            <p>
              {{ toFa(analyzeResult?.total_rows || 0) }} ردیف با نگاشت فعلی وارد می‌شوند.
              پرونده‌های هم‌شماره به‌روز می‌شوند؛ موبایل تکراری (با شماره پرونده متفاوت) رد می‌شود.
            </p>
            <ul class="piw-confirm-map">
              <li v-for="field in mappedFields" :key="field.key">
                <span>{{ field.source }}</span>
                <em>→</em>
                <strong>{{ field.label }}</strong>
              </li>
            </ul>
          </div>

          <div v-if="importing" class="piw-progress" aria-live="polite">
            <div class="piw-progress-ring">
              <svg viewBox="0 0 120 120">
                <circle cx="60" cy="60" r="52" class="piw-ring-bg" />
                <circle cx="60" cy="60" r="52" class="piw-ring-fg" :style="ringStyle" />
              </svg>
              <strong>{{ toFa(progressPercent) }}٪</strong>
            </div>
            <p>در حال ورود پرونده‌ها… {{ toFa(totals.processed) }} از {{ toFa(analyzeResult?.total_rows || 0) }}</p>
          </div>

          <div v-if="report" class="piw-report">
            <h3>گزارش ورود</h3>
            <div class="piw-report-grid">
              <article class="ok"><b>{{ toFa(totals.created) }}</b><span>ایجاد شده</span></article>
              <article class="upd"><b>{{ toFa(totals.updated) }}</b><span>به‌روزرسانی</span></article>
              <article class="skip"><b>{{ toFa(totals.skipped) }}</b><span>رد شده</span></article>
              <article class="err"><b>{{ toFa(totals.errors) }}</b><span>خطا</span></article>
            </div>
            <p class="piw-policy">{{ analyzeResult?.duplicate_policy }}</p>
            <div v-if="issueDetails.length" class="piw-issues">
              <h4>رد / خطا (نمونه)</h4>
              <ul>
                <li v-for="(item, idx) in issueDetails.slice(0, 40)" :key="idx">
                  ردیف {{ toFa(item.row) }} — {{ item.message || item.reason || item.status }}
                </li>
              </ul>
            </div>
          </div>
        </section>
      </div>

      <footer class="piw-footer">
        <button type="button" class="piw-btn ghost" :disabled="importing" @click="step === 1 || report ? close() : (step -= 1)">
          {{ report || step === 1 ? 'بستن' : 'قبلی' }}
        </button>
        <button
          v-if="step < 3"
          type="button"
          class="piw-btn primary"
          :disabled="!canContinue || analyzing || importing"
          @click="goNext"
        >
          ادامه
        </button>
        <button
          v-else-if="!report"
          type="button"
          class="piw-btn primary"
          :disabled="importing || !canContinue"
          @click="startImport"
        >
          شروع ورود
        </button>
        <button
          v-else
          type="button"
          class="piw-btn primary"
          @click="close(true)"
        >
          تمام
        </button>
      </footer>
    </div>
  </div>
</template>

<script>
const FIELD_ORDER = [
  'file_number',
  'first_name',
  'last_name',
  'phone',
  'second_phone',
  'birth_date',
  'father_name',
  'gender',
  'source',
  'created_at',
  'notes',
  'national_id',
  'address',
  'city',
  'marital_status',
  'marriage_date',
]

export default {
  name: 'PatientImportWizard',
  emits: ['close', 'done'],
  data() {
    return {
      step: 1,
      dragging: false,
      analyzing: false,
      analyzeError: '',
      analyzeResult: null,
      mapping: {},
      importing: false,
      report: false,
      totals: { created: 0, updated: 0, skipped: 0, errors: 0, processed: 0 },
      issueDetails: [],
      stepMeta: [
        { id: 1, label: 'بارگذاری' },
        { id: 2, label: 'نگاشت' },
        { id: 3, label: 'ورود و گزارش' },
      ],
    }
  },
  computed: {
    maxReachableStep() {
      if (!this.analyzeResult) return 1
      if (this.report) return 3
      return 3
    },
    targetFieldsOrdered() {
      const fields = this.analyzeResult?.target_fields || []
      const byKey = Object.fromEntries(fields.map(field => [field.key, field]))
      return FIELD_ORDER.map(key => byKey[key]).filter(Boolean)
    },
    mappedFields() {
      return this.targetFieldsOrdered
        .filter(field => this.mapping[field.key])
        .map(field => ({
          key: field.key,
          label: field.label,
          source: this.mapping[field.key],
        }))
    },
    canContinue() {
      if (this.step === 1) return !!this.analyzeResult && !this.analyzing
      if (this.step === 2) return this.mappedFields.length > 0
      return !!this.analyzeResult
    },
    progressPercent() {
      const total = Number(this.analyzeResult?.total_rows || 0)
      if (!total) return 0
      return Math.min(100, Math.round((this.totals.processed / total) * 100))
    },
    ringStyle() {
      const length = 2 * Math.PI * 52
      const offset = length - (length * this.progressPercent) / 100
      return {
        strokeDasharray: `${length}`,
        strokeDashoffset: `${offset}`,
      }
    },
  },
  methods: {
    toFa(value) {
      return String(value ?? 0).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d])
    },
    pickFile() {
      if (this.analyzing || this.importing) return
      this.$refs.fileInput?.click()
    },
    onDrop(event) {
      this.dragging = false
      const file = event.dataTransfer?.files?.[0]
      if (file) this.uploadFile(file)
    },
    onFileInput(event) {
      const file = event.target.files?.[0]
      if (file) this.uploadFile(file)
      event.target.value = ''
    },
    async uploadFile(file) {
      this.analyzeError = ''
      this.analyzing = true
      this.analyzeResult = null
      this.report = false
      this.issueDetails = []
      this.totals = { created: 0, updated: 0, skipped: 0, errors: 0, processed: 0 }
      try {
        const body = new FormData()
        body.append('file', file)
        const res = await fetch('/api/patients/import/analyze', {
          method: 'POST',
          body,
          headers: { Accept: 'application/json' },
        })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) {
          throw new Error(data?.message || data?.errors?.file?.[0] || 'خواندن فایل ناموفق بود')
        }
        this.analyzeResult = data
        this.mapping = { ...(data.suggested_mapping || {}) }
        Object.keys(this.mapping).forEach((key) => {
          if (this.mapping[key] == null) this.mapping[key] = ''
        })
        this.step = 2
      } catch (error) {
        this.analyzeError = error?.message || 'خطا در بارگذاری فایل'
      } finally {
        this.analyzing = false
      }
    },
    goNext() {
      if (!this.canContinue) return
      this.step = Math.min(3, this.step + 1)
    },
    async startImport() {
      if (!this.analyzeResult || this.importing) return
      this.importing = true
      this.report = false
      this.issueDetails = []
      this.totals = { created: 0, updated: 0, skipped: 0, errors: 0, processed: 0 }
      const chunk = 100
      let offset = 0
      const total = Number(this.analyzeResult.total_rows || 0)
      try {
        while (offset < total) {
          const res = await fetch('/api/patients/import/execute', {
            method: 'POST',
            headers: {
              Accept: 'application/json',
              'Content-Type': 'application/json',
            },
            body: JSON.stringify({
              import_id: this.analyzeResult.import_id,
              mapping: this.mapping,
              offset,
              limit: chunk,
            }),
          })
          const data = await res.json().catch(() => ({}))
          if (!res.ok) {
            throw new Error(data?.message || data?.errors?.import_id?.[0] || 'ورود پرونده‌ها متوقف شد')
          }
          this.totals.created += Number(data.created || 0)
          this.totals.updated += Number(data.updated || 0)
          this.totals.skipped += Number(data.skipped || 0)
          this.totals.errors += Number(data.errors || 0)
          this.totals.processed = Number(data.processed_through || offset)
          const details = Array.isArray(data.details) ? data.details : []
          details.forEach((item) => {
            if (item.status === 'error' || item.status === 'skipped') {
              this.issueDetails.push(item)
            }
          })
          offset = Number(data.processed_through || offset + chunk)
          if (data.done) break
        }
        this.report = true
        this.$emit('done', { ...this.totals })
      } catch (error) {
        this.analyzeError = error?.message || 'خطا در ورود'
        this.report = true
      } finally {
        this.importing = false
      }
    },
    onBackdrop() {
      if (!this.importing) this.close()
    },
    close(refresh = false) {
      if (this.importing) return
      this.$emit('close', { refresh: refresh || this.totals.created + this.totals.updated > 0 })
    },
  },
}
</script>

<style scoped>
.piw-root {
  position: fixed;
  inset: 0;
  z-index: 12000;
  display: grid;
  place-items: center;
  padding: 18px;
  font-family: "Vazir", Tahoma, sans-serif;
}
.piw-backdrop {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(1200px 600px at 85% -10%, rgba(8, 145, 178, 0.22), transparent 55%),
    radial-gradient(900px 500px at 10% 110%, rgba(15, 118, 110, 0.18), transparent 50%),
    rgba(15, 23, 42, 0.48);
  animation: piw-fade 220ms ease;
}
.piw-panel {
  position: relative;
  width: min(980px, 100%);
  max-height: min(92vh, 860px);
  display: flex;
  flex-direction: column;
  background:
    linear-gradient(180deg, rgba(255, 255, 255, 0.96), #fff 28%),
    repeating-linear-gradient(-18deg, rgba(15, 118, 110, 0.035) 0 12px, transparent 12px 24px);
  border: 1px solid #d7e4df;
  border-radius: 22px;
  box-shadow: 0 28px 70px rgba(15, 23, 42, 0.22);
  overflow: hidden;
  animation: piw-rise 280ms cubic-bezier(0.2, 0.8, 0.2, 1);
}
.piw-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 20px 10px;
}
.piw-brand {
  display: flex;
  gap: 12px;
  align-items: center;
}
.piw-mark {
  width: 46px;
  height: 46px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  color: #0f766e;
  background: linear-gradient(145deg, #ecfeff, #ccfbf1);
  box-shadow: inset 0 0 0 1px rgba(15, 118, 110, 0.14);
}
.piw-mark svg { width: 24px; height: 24px; }
.piw-brand h2 {
  margin: 0;
  font-size: 18px;
  color: #0f172a;
  font-weight: 900;
}
.piw-brand p {
  margin: 4px 0 0;
  font-size: 12px;
  color: #64748b;
  line-height: 1.7;
}
.piw-close {
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 999px;
  background: #f1f5f9;
  color: #334155;
  font-size: 22px;
  cursor: pointer;
}
.piw-steps {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  padding: 0 18px 12px;
}
.piw-step {
  display: flex;
  align-items: center;
  gap: 8px;
  border: 1px solid #e2e8f0;
  background: rgba(255, 255, 255, 0.7);
  border-radius: 14px;
  padding: 10px 12px;
  cursor: pointer;
  transition: transform 160ms ease, border-color 160ms ease, background 160ms ease;
}
.piw-step.active {
  border-color: #0f766e;
  background: linear-gradient(135deg, rgba(15, 118, 110, 0.1), rgba(8, 145, 178, 0.08));
  transform: translateY(-1px);
}
.piw-step.done { border-color: #99f6e4; }
.piw-step-index {
  width: 24px;
  height: 24px;
  border-radius: 999px;
  display: grid;
  place-items: center;
  background: #0f766e;
  color: #fff;
  font-size: 12px;
  font-weight: 800;
}
.piw-step-label {
  font-size: 12px;
  font-weight: 800;
  color: #0f172a;
}
.piw-body {
  padding: 4px 18px 8px;
  overflow: auto;
  flex: 1;
}
.piw-pane { animation: piw-fade 220ms ease; }
.piw-drop {
  min-height: 240px;
  border: 1.5px dashed #94b8b0;
  border-radius: 18px;
  background:
    linear-gradient(160deg, rgba(204, 251, 241, 0.45), rgba(255, 255, 255, 0.9)),
    radial-gradient(circle at 20% 20%, rgba(8, 145, 178, 0.12), transparent 45%);
  display: grid;
  place-items: center;
  gap: 8px;
  text-align: center;
  cursor: pointer;
  padding: 28px 18px;
  transition: border-color 160ms ease, transform 160ms ease, box-shadow 160ms ease;
}
.piw-drop.dragging,
.piw-drop:hover {
  border-color: #0f766e;
  transform: translateY(-2px);
  box-shadow: 0 16px 30px rgba(15, 118, 110, 0.12);
}
.piw-drop.ready { border-style: solid; border-color: #0f766e; }
.piw-drop-visual {
  width: 72px;
  height: 72px;
  color: #0f766e;
  animation: piw-float 2.8s ease-in-out infinite;
}
.piw-drop-visual svg { width: 100%; height: 100%; }
.piw-drop strong { color: #0f172a; font-size: 15px; }
.piw-drop span { color: #64748b; font-size: 12px; }
.piw-error { color: #b91c1c; font-size: 12px; margin: 10px 2px 0; }
.piw-hint { color: #0f766e; font-size: 12px; margin: 10px 2px 0; }
.piw-map-layout {
  display: grid;
  grid-template-columns: minmax(220px, 0.9fr) minmax(280px, 1.3fr);
  gap: 14px;
}
.piw-map-col {
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  background: rgba(255, 255, 255, 0.85);
  padding: 12px;
  max-height: 420px;
  overflow: auto;
}
.piw-map-col h3 {
  margin: 0 0 10px;
  font-size: 13px;
  color: #0f766e;
  font-weight: 900;
}
.piw-source-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 8px;
}
.piw-source-list li {
  display: grid;
  gap: 2px;
  padding: 8px 10px;
  border-radius: 12px;
  background: #f8fafc;
  border: 1px solid #eef2f7;
}
.piw-source-list b { font-size: 12px; color: #0f172a; }
.piw-source-list small { font-size: 11px; color: #64748b; }
.piw-map-rows { display: grid; gap: 8px; }
.piw-map-row {
  display: grid;
  grid-template-columns: 1.1fr auto 1.3fr;
  gap: 8px;
  align-items: center;
}
.piw-map-target {
  font-size: 12px;
  font-weight: 800;
  color: #134e4a;
  background: #ecfdf5;
  border-radius: 10px;
  padding: 9px 10px;
}
.piw-map-arrow { color: #0f766e; font-weight: 900; }
.piw-map-row select {
  width: 100%;
  height: 40px;
  border: 1px solid #dbe3ea;
  border-radius: 10px;
  padding: 0 10px;
  background: #fff;
  font-family: inherit;
  font-size: 12px;
}
.piw-policy {
  margin: 12px 2px 0;
  font-size: 11px;
  color: #64748b;
  line-height: 1.8;
}
.piw-confirm h3,
.piw-report h3 {
  margin: 0 0 8px;
  font-size: 15px;
  color: #0f172a;
}
.piw-confirm p { margin: 0; color: #475569; font-size: 13px; line-height: 1.9; }
.piw-confirm-map {
  list-style: none;
  margin: 14px 0 0;
  padding: 0;
  display: grid;
  gap: 6px;
}
.piw-confirm-map li {
  display: flex;
  gap: 8px;
  align-items: center;
  font-size: 12px;
  padding: 8px 10px;
  border-radius: 10px;
  background: #f8fafc;
}
.piw-confirm-map em { color: #0f766e; font-style: normal; font-weight: 900; }
.piw-progress {
  display: grid;
  place-items: center;
  gap: 12px;
  min-height: 260px;
}
.piw-progress-ring {
  position: relative;
  width: 140px;
  height: 140px;
}
.piw-progress-ring svg {
  width: 100%;
  height: 100%;
  transform: rotate(-90deg);
}
.piw-ring-bg { fill: none; stroke: #e2e8f0; stroke-width: 10; }
.piw-ring-fg {
  fill: none;
  stroke: #0f766e;
  stroke-width: 10;
  stroke-linecap: round;
  transition: stroke-dashoffset 220ms ease;
}
.piw-progress-ring strong {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  font-size: 22px;
  color: #0f766e;
}
.piw-progress p { margin: 0; color: #475569; font-size: 13px; }
.piw-report-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 10px;
  margin-top: 10px;
}
.piw-report-grid article {
  border-radius: 14px;
  padding: 14px 10px;
  text-align: center;
  border: 1px solid #e2e8f0;
  background: #fff;
}
.piw-report-grid b { display: block; font-size: 22px; color: #0f172a; }
.piw-report-grid span { font-size: 11px; color: #64748b; }
.piw-report-grid .ok { background: #ecfdf5; border-color: #a7f3d0; }
.piw-report-grid .upd { background: #ecfeff; border-color: #a5f3fc; }
.piw-report-grid .skip { background: #fffbeb; border-color: #fde68a; }
.piw-report-grid .err { background: #fef2f2; border-color: #fecaca; }
.piw-issues {
  margin-top: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  padding: 10px 12px;
  max-height: 180px;
  overflow: auto;
  background: #fff;
}
.piw-issues h4 { margin: 0 0 8px; font-size: 12px; color: #334155; }
.piw-issues ul { margin: 0; padding: 0 16px 0 0; color: #64748b; font-size: 11px; line-height: 1.8; }
.piw-footer {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  padding: 12px 18px 16px;
  border-top: 1px solid #eef2f7;
  background: rgba(248, 250, 252, 0.85);
}
.piw-btn {
  min-width: 110px;
  height: 42px;
  border-radius: 12px;
  border: 0;
  font-family: inherit;
  font-size: 13px;
  font-weight: 800;
  cursor: pointer;
  transition: transform 140ms ease, opacity 140ms ease;
}
.piw-btn:disabled { opacity: 0.55; cursor: not-allowed; }
.piw-btn:not(:disabled):hover { transform: translateY(-1px); }
.piw-btn.primary {
  background: linear-gradient(135deg, #0f766e, #0e7490);
  color: #fff;
  box-shadow: 0 10px 20px rgba(15, 118, 110, 0.22);
}
.piw-btn.ghost {
  background: #fff;
  border: 1px solid #dbe3ea;
  color: #334155;
}
@keyframes piw-fade {
  from { opacity: 0; }
  to { opacity: 1; }
}
@keyframes piw-rise {
  from { opacity: 0; transform: translateY(14px) scale(0.98); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}
@keyframes piw-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-6px); }
}
@media (max-width: 760px) {
  .piw-map-layout { grid-template-columns: 1fr; }
  .piw-map-row { grid-template-columns: 1fr; }
  .piw-map-arrow { display: none; }
  .piw-report-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .piw-steps { grid-template-columns: 1fr; }
}
</style>
