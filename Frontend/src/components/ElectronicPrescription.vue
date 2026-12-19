<template>
  <div class="epx" dir="rtl">
    <header class="epx-head">
      <div>
        <span class="epx-eyebrow">نسخهٔ الکترونیک</span>
        <h3>{{ patientName || 'مراجعه‌کننده' }}</h3>
        <p>
          <span v-if="patientAgeLabel !== '-'">سن {{ patientAgeLabel }}</span>
          <span v-if="patient?.file_number"> · پرونده {{ patient.file_number }}</span>
        </p>
      </div>
      <button
        v-if="canWrite"
        type="button"
        class="epx-primary"
        :disabled="busy || !patient?.id"
        @click="startCreate"
      >نسخه جدید</button>
    </header>

    <div v-if="!patient?.id" class="epx-empty">
      <b>پرونده بیمار مشخص نیست</b>
      <span>برای ثبت یا مشاهده نسخه، ابتدا پرونده این مراجعه‌کننده را تشکیل یا انتخاب کنید.</span>
    </div>

    <div v-else-if="loading" class="epx-empty">در حال دریافت نسخه‌ها...</div>

    <div v-else-if="error" class="epx-error">{{ error }}</div>

    <template v-else>
      <section class="epx-history-box">
        <div class="epx-history-label">سوابق پزشکی پرونده</div>
        <p>{{ patient.medical_history?.trim() || 'سابقه پزشکی ثبت نشده است.' }}</p>
      </section>

      <div v-if="mode === 'list'" class="epx-list">
        <article v-for="row in prescriptions" :key="row.id" class="epx-card" @click="openView(row)">
          <header>
            <strong>{{ formatDate(row.created_at) }}</strong>
            <small>{{ row.doctor_name || 'پزشک' }}</small>
          </header>
          <p>{{ summary(row) }}</p>
          <footer>
            <span>{{ (row.items || []).length.toLocaleString('fa-IR') }} دارو</span>
            <em>مشاهده</em>
          </footer>
        </article>
        <div v-if="!prescriptions.length" class="epx-empty soft">
          <b>هنوز نسخه‌ای ثبت نشده</b>
          <span>{{ canWrite ? 'اولین نسخه را برای این بیمار بنویسید.' : 'نسخه‌ای برای نمایش وجود ندارد.' }}</span>
        </div>
      </div>

      <form v-else class="epx-form" @submit.prevent="save">
        <div class="epx-form-toolbar">
          <button type="button" class="epx-ghost" @click="backToList">بازگشت به فهرست</button>
          <strong>{{ mode === 'create' ? 'ثبت نسخه جدید' : (canWrite ? 'ویرایش نسخه' : 'مشاهده نسخه') }}</strong>
        </div>

        <div class="epx-grid two">
          <label>حساسیت دارویی
            <textarea v-model="form.drug_allergy" rows="2" :readonly="!canWrite" placeholder="در صورت وجود بنویسید"></textarea>
          </label>
          <label>توصیه‌ها
            <textarea v-model="form.recommendations" rows="2" :readonly="!canWrite" placeholder="توصیه‌های پزشک"></textarea>
          </label>
        </div>

        <div class="epx-grid metrics">
          <label>وزن (کیلوگرم)
            <input v-model="form.weight" type="text" inputmode="decimal" :readonly="!canWrite" placeholder="مثلاً ۶۸">
          </label>
          <label>قد (سانتی‌متر)
            <input v-model="form.height" type="text" inputmode="decimal" :readonly="!canWrite" placeholder="مثلاً ۱۷۰">
          </label>
        </div>

        <div class="epx-drugs-head">
          <h4>داروها</h4>
          <button v-if="canWrite" type="button" class="epx-ghost" @click="addItem">+ افزودن دارو</button>
        </div>

        <div v-for="(item, index) in form.items" :key="index" class="epx-drug-row">
          <label>نام دارو
            <input v-model="item.drug_name" :readonly="!canWrite" required placeholder="نام دارو">
          </label>
          <label>دوز دارو
            <input v-model="item.dose" :readonly="!canWrite" placeholder="مثلاً ۵۰۰ میلی‌گرم">
          </label>
          <label>مقدار مصرف
            <input v-model="item.quantity" :readonly="!canWrite" placeholder="مثلاً روزی ۲ عدد">
          </label>
          <label>روش مصرف
            <input v-model="item.usage_method" :readonly="!canWrite" placeholder="مثلاً خوراکی بعد از غذا">
          </label>
          <button
            v-if="canSendSms"
            type="button"
            class="epx-sms"
            :class="{ sent: item.smsSent }"
            :disabled="!itemReadyForSms(item) || item.smsSending"
            :title="itemReadyForSms(item) ? (item.smsSent ? 'ارسال شد؛ ارسال دوباره' : 'پیامک این دارو برای بیمار') : 'ابتدا نام دارو و دوز یا مصرف را بنویسید'"
            :aria-label="`پیامک ${item.drug_name || 'دارو'} برای بیمار`"
            @click="sendItemSms(item)"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-7l-5 4v-4H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/><path v-if="item.smsSent" d="m8.5 11 2.5 2.5 4.5-5"/><path v-else d="M8 9.5h8M8 12.5h5"/></svg>
          </button>
          <small v-if="item.smsMessage" class="epx-sms-note" :class="{ ok: item.smsSent }" role="status">{{ item.smsMessage }}</small>
          <button
            v-if="canWrite && form.items.length > 1"
            type="button"
            class="epx-remove"
            title="حذف دارو"
            @click="removeItem(index)"
          >×</button>
        </div>

        <div v-if="canWrite" class="epx-actions">
          <button type="button" class="epx-ghost" :disabled="busy" @click="backToList">انصراف</button>
          <button type="submit" class="epx-primary" :disabled="busy || !canSubmit">
            {{ busy ? 'در حال ذخیره...' : (mode === 'create' ? 'ثبت نسخه' : 'ذخیره تغییرات') }}
          </button>
        </div>
      </form>
    </template>
  </div>
</template>

<script>
import axios from 'axios'
import moment from 'moment-jalaali'

const emptyItem = () => ({ drug_name: '', dose: '', quantity: '', usage_method: '' })
const emptyForm = () => ({
  drug_allergy: '',
  recommendations: '',
  weight: '',
  height: '',
  items: [emptyItem()],
})

export default {
  name: 'ElectronicPrescription',
  props: {
    patientId: { type: [Number, String], default: null },
    appointmentId: { type: [Number, String], default: null },
    fileNumber: { type: String, default: '' },
    phone: { type: String, default: '' },
    permissions: { type: Array, default: () => [] },
  },
  data() {
    return {
      loading: false,
      busy: false,
      error: '',
      patient: null,
      prescriptions: [],
      mode: 'list', // list | create | edit | view
      activeId: null,
      form: emptyForm(),
      serverCanWrite: false,
    }
  },
  computed: {
    canWrite() {
      return this.serverCanWrite || this.permissions.includes('patients.profile.prescriptions.edit')
    },
    canSendSms() {
      return this.canWrite || this.can('appointments.sms')
    },
    patientName() {
      return this.patient?.full_name
        || `${this.patient?.first_name || ''} ${this.patient?.last_name || ''}`.trim()
        || ''
    },
    patientAgeLabel() {
      return this.ageFromBirth(this.patient?.birth_date)
    },
    canSubmit() {
      return (this.form.items || []).some((item) => String(item.drug_name || '').trim())
    },
  },
  watch: {
    patientId: { immediate: true, handler() { this.reload() } },
    appointmentId() { this.reload() },
    fileNumber() { this.reload() },
    phone() { this.reload() },
  },
  methods: {
    can(permission) {
      return this.permissions.includes(permission)
    },
    queryParams() {
      const params = {}
      if (this.patientId) params.patient_id = Number(this.patientId)
      if (this.appointmentId) params.appointment_id = Number(this.appointmentId)
      if (this.fileNumber) params.file_number = String(this.fileNumber).trim()
      if (this.phone) params.phone = String(this.phone).trim()
      return params
    },
    async reload() {
      const params = this.queryParams()
      if (!params.patient_id && !params.appointment_id && !params.file_number && !params.phone) {
        this.patient = null
        this.prescriptions = []
        this.mode = 'list'
        return
      }
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get('/api/patient-prescriptions', { params })
        this.patient = data.patient || null
        this.prescriptions = Array.isArray(data.prescriptions) ? data.prescriptions : []
        this.serverCanWrite = Boolean(data.can_write)
        if (this.mode !== 'list' && this.activeId) {
          const current = this.prescriptions.find((row) => Number(row.id) === Number(this.activeId))
          if (current) this.fillForm(current)
          else this.backToList()
        }
      } catch (error) {
        this.error = error.response?.data?.message || 'دریافت نسخه‌ها انجام نشد.'
        this.prescriptions = []
      } finally {
        this.loading = false
      }
    },
    startCreate() {
      if (!this.canWrite || !this.patient?.id) return
      this.mode = 'create'
      this.activeId = null
      this.form = emptyForm()
      this.form.weight = this.patient.weight != null ? String(this.patient.weight) : ''
      this.form.height = this.patient.height != null ? String(this.patient.height) : ''
    },
    openView(row) {
      this.activeId = row.id
      this.mode = this.canWrite ? 'edit' : 'view'
      this.fillForm(row)
    },
    fillForm(row) {
      this.form = {
        drug_allergy: row.drug_allergy || '',
        recommendations: row.recommendations || '',
        weight: row.weight != null ? String(row.weight) : '',
        height: row.height != null ? String(row.height) : '',
        items: (row.items || []).length
          ? row.items.map((item) => ({
              drug_name: item.drug_name || '',
              dose: item.dose || '',
              quantity: item.quantity || '',
              usage_method: item.usage_method || '',
            }))
          : [emptyItem()],
      }
    },
    backToList() {
      this.mode = 'list'
      this.activeId = null
      this.form = emptyForm()
    },
    itemReadyForSms(item) {
      const filled = (key) => Boolean(String(item[key] || '').trim())
      return filled('drug_name') && (filled('dose') || filled('quantity') || filled('usage_method'))
    },
    async sendItemSms(item) {
      if (!this.itemReadyForSms(item) || item.smsSending) return
      item.smsSending = true
      item.smsMessage = ''
      item.smsSent = false
      try {
        await axios.post('/api/patient-prescriptions/item-sms', {
          patient_id: this.patient.id,
          drug_name: item.drug_name,
          dose: item.dose,
          quantity: item.quantity,
          usage_method: item.usage_method,
        })
        item.smsSent = true
        item.smsMessage = 'برای بیمار ارسال شد.'
      } catch (error) {
        item.smsMessage = error.response?.data?.message || 'ارسال پیامک انجام نشد.'
      } finally {
        item.smsSending = false
      }
    },
    addItem() {
      this.form.items.push(emptyItem())
    },
    removeItem(index) {
      if (this.form.items.length <= 1) return
      this.form.items.splice(index, 1)
    },
    payload() {
      const toNumber = (value) => {
        const text = String(value ?? '').trim().replace(/[^\d.]/g, '')
        if (!text) return null
        const num = Number(text)
        return Number.isFinite(num) ? num : null
      }
      return {
        ...this.queryParams(),
        patient_id: this.patient?.id || this.queryParams().patient_id || null,
        drug_allergy: String(this.form.drug_allergy || '').trim() || null,
        recommendations: String(this.form.recommendations || '').trim() || null,
        weight: toNumber(this.form.weight),
        height: toNumber(this.form.height),
        items: (this.form.items || [])
          .map((item) => ({
            drug_name: String(item.drug_name || '').trim(),
            dose: String(item.dose || '').trim() || null,
            quantity: String(item.quantity || '').trim() || null,
            usage_method: String(item.usage_method || '').trim() || null,
          }))
          .filter((item) => item.drug_name),
      }
    },
    async save() {
      if (!this.canWrite || !this.canSubmit) return
      this.busy = true
      this.error = ''
      try {
        const body = this.payload()
        if (this.mode === 'create') {
          await axios.post('/api/patient-prescriptions', body)
        } else if (this.activeId) {
          await axios.patch(`/api/patient-prescriptions/${this.activeId}`, body)
        }
        await this.reload()
        this.backToList()
      } catch (error) {
        this.error = error.response?.data?.message
          || Object.values(error.response?.data?.errors || {}).flat()[0]
          || 'ذخیره نسخه انجام نشد.'
      } finally {
        this.busy = false
      }
    },
    summary(row) {
      const names = (row.items || []).map((item) => item.drug_name).filter(Boolean)
      if (!names.length) return 'بدون دارو'
      if (names.length <= 2) return names.join('، ')
      return `${names.slice(0, 2).join('، ')} و ${String(names.length - 2).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d])} مورد دیگر`
    },
    formatDate(value) {
      if (!value) return '-'
      const m = moment(value)
      return m.isValid() ? m.format('jYYYY/jMM/jDD — HH:mm') : '-'
    },
    ageFromBirth(birthDate) {
      const normalized = String(birthDate ?? '').trim().replace(/-/g, '/')
      const parts = normalized.match(/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/)
      if (!parts) return '-'
      const year = Number(parts[1])
      const month = Number(parts[2])
      const day = Number(parts[3])
      const padded = `${String(year).padStart(4, '0')}/${String(month).padStart(2, '0')}/${String(day).padStart(2, '0')}`
      let parsed
      try {
        parsed = year >= 1700
          ? moment(padded, 'YYYY/MM/DD', true)
          : moment(padded, 'jYYYY/jMM/jDD', true)
      } catch {
        return '-'
      }
      if (!parsed?.isValid?.()) return '-'
      const years = moment().diff(parsed, 'years')
      if (!Number.isFinite(years) || years < 0 || years > 120) return '-'
      return String(years).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d])
    },
  },
}
</script>

<style scoped>
.epx { display: flex; flex-direction: column; gap: 14px; min-height: 0; height: 100%; }
.epx-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.epx-eyebrow { color: #0f766e; font-size: 11px; font-weight: 900; }
.epx-head h3 { margin: 4px 0; color: #0f172a; font-size: 20px; }
.epx-head p { margin: 0; color: #64748b; font-size: 12px; }
.epx-primary, .epx-ghost, .epx-remove {
  border: 0; border-radius: 10px; font: inherit; font-weight: 800; cursor: pointer;
}
.epx-primary { padding: 10px 14px; background: #0f766e; color: #fff; }
.epx-primary:disabled { opacity: .55; cursor: default; }
.epx-ghost { padding: 8px 12px; background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; }
.epx-empty, .epx-error {
  display: grid; gap: 6px; padding: 22px; border-radius: 16px; text-align: center;
}
.epx-empty { background: #f8fafc; border: 1px dashed #cbd5e1; color: #64748b; }
.epx-empty.soft { background: #fff; }
.epx-empty b { color: #0f172a; }
.epx-error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
.epx-history-box {
  padding: 12px 14px; border-radius: 14px; background: linear-gradient(135deg, #f0fdfa, #eff6ff);
  border: 1px solid #ccfbf1;
}
.epx-history-label { color: #0f766e; font-size: 11px; font-weight: 900; margin-bottom: 4px; }
.epx-history-box p { margin: 0; color: #334155; font-size: 13px; line-height: 1.9; white-space: pre-wrap; }
.epx-list { display: grid; gap: 10px; overflow: auto; padding-bottom: 8px; }
.epx-card {
  padding: 14px; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; cursor: pointer;
  box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
}
.epx-card:hover { border-color: #99f6e4; background: #f0fdfa; }
.epx-card header { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
.epx-card strong { color: #0f172a; }
.epx-card small, .epx-card footer span { color: #64748b; font-size: 12px; }
.epx-card p { margin: 0 0 10px; color: #334155; font-size: 13px; }
.epx-card footer { display: flex; justify-content: space-between; align-items: center; }
.epx-card em { color: #0f766e; font-style: normal; font-weight: 800; font-size: 12px; }
.epx-form { display: grid; gap: 12px; overflow: auto; padding-bottom: 8px; }
.epx-form-toolbar { display: flex; align-items: center; gap: 10px; }
.epx-grid { display: grid; gap: 10px; }
.epx-grid.two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.epx-grid.metrics { grid-template-columns: repeat(2, minmax(0, 180px)); }
.epx-form label { display: grid; gap: 6px; color: #475569; font-size: 12px; font-weight: 800; }
.epx-form input, .epx-form textarea {
  width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #dbe3ef;
  border-radius: 11px; background: #fff; color: #0f172a; font: inherit; font-weight: 600;
}
.epx-form input:read-only, .epx-form textarea:read-only { background: #f8fafc; color: #334155; }
.epx-drugs-head { display: flex; align-items: center; justify-content: space-between; }
.epx-drugs-head h4 { margin: 0; color: #0f172a; }
.epx-drug-row {
  position: relative; display: grid; grid-template-columns: 1.4fr 1fr 1fr 1.2fr auto; gap: 8px; align-items: end;
  padding: 12px; border: 1px solid #e2e8f0; border-radius: 14px; background: #fbfdff;
}
.epx-sms {
  width: 42px; height: 42px; display: grid; place-items: center; padding: 0; border: 1px solid #99f6e4;
  border-radius: 11px; background: #f0fdfa; color: #0f766e; cursor: pointer;
}
.epx-sms svg { width: 21px; height: 21px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
.epx-sms:hover:not(:disabled), .epx-sms.sent { background: #0f766e; color: #fff; }
.epx-sms:disabled { opacity: .45; cursor: not-allowed; }
.epx-sms-note { grid-column: 1 / -1; color: #b91c1c; font-size: 12px; font-weight: 700; }
.epx-sms-note.ok { color: #0f766e; }
.epx-remove {
  position: absolute; top: 5px; left: 16px; width: 22px; height: 22px; border-radius: 8px;
  background: #fee2e2; color: #b91c1c; font-size: 18px;
}
.epx-actions { display: flex; justify-content: flex-end; gap: 8px; }
@media (max-width: 820px) {
  .epx-grid.two, .epx-grid.metrics, .epx-drug-row { grid-template-columns: 1fr; }
}
</style>
