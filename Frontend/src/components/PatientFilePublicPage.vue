<template>
  <main class="pf-root" dir="rtl">
    <section v-if="loading" class="pf-shell pf-state">
      <div class="pf-spinner" aria-hidden="true"></div>
      <p>در حال بارگذاری فرم پرونده…</p>
    </section>

    <section v-else-if="error" class="pf-shell pf-state pf-error">
      <div class="pf-status-badge pf-status-badge--error">!</div>
      <h1>فرم در دسترس نیست</h1>
      <p>{{ error }}</p>
    </section>

    <section v-else class="pf-shell">
      <header class="pf-brand">
        <div class="pf-logo">
          <img v-if="clinicLogoUrl" :src="clinicLogoUrl" :alt="clinicName" />
          <span v-else class="pf-logo-fallback">{{ clinicInitial }}</span>
        </div>
        <div class="pf-brand-text">
          <h1>{{ clinicName }}</h1>
          <span class="pf-chip">تکمیل پرونده مراجعه‌کننده</span>
        </div>
      </header>

      <div v-if="screen === 'done' || screen === 'already'" class="pf-result">
        <div class="pf-done-icon" aria-hidden="true">✓</div>
        <h2>
          {{ screen === 'already' ? 'اطلاعات پروندهٔ شما قبلاً ثبت شده است' : 'اطلاعات شما با موفقیت ثبت شد' }}
        </h2>
        <p class="pf-result-desc">
          {{
            screen === 'already'
              ? 'تشکیل پروندهٔ شما برای این نوبت پیش‌تر تکمیل شده است و نیازی به ثبت مجدد نیست.'
              : (successMessage || 'اطلاعات شما ذخیره و تشکیل پروندهٔ شما تکمیل شد.')
          }}
        </p>

        <div v-if="fileNumber || patientName" class="pf-summary-card">
          <div v-if="patientName" class="pf-summary-row">
            <span>نام مراجعه‌کننده</span>
            <strong>{{ patientName }}</strong>
          </div>
          <div v-if="fileNumber" class="pf-summary-row">
            <span>شماره پرونده</span>
            <strong class="pf-file-number">{{ fa(fileNumber) }}</strong>
          </div>
        </div>
      </div>

      <form v-else class="pf-form" novalidate @submit.prevent="submitForm">
        <p class="pf-intro">
          لطفاً اطلاعات زیر را جهت تکمیل پروندهٔ خود در <b>{{ clinicName }}</b> وارد کنید.
          فیلدهای ستاره‌دار (<em class="pf-req-mark">*</em>) الزامی هستند.
        </p>

        <div class="pf-fields">
          <div
            v-for="field in fields"
            :key="field.key"
            :ref="el => setFieldRef(field.key, el)"
            class="pf-field"
            :class="{ 'is-error': Boolean(fieldErrors[field.key]) }"
          >
            <label :for="`pf-${field.key}`" class="pf-label">
              <span>
                {{ field.label }}
                <em v-if="field.required" class="pf-req-mark">*</em>
              </span>
              <small v-if="!field.required" class="pf-optional">اختیاری</small>
            </label>

            <div
              v-if="field.type === 'select' && (field.options || []).length === 2"
              class="pf-choice-group"
              role="radiogroup"
              :aria-label="field.label"
            >
              <button
                v-for="option in field.options"
                :key="option"
                type="button"
                class="pf-choice-btn"
                :class="{ active: values[field.key] === option }"
                @click="selectChoice(field.key, option)"
              >
                {{ option === 'متاهل' ? 'متأهل' : option }}
              </button>
            </div>

            <select
              v-else-if="field.type === 'select'"
              :id="`pf-${field.key}`"
              v-model="values[field.key]"
              class="pf-input"
              @change="clearFieldError(field.key)"
            >
              <option value="">انتخاب کنید…</option>
              <option v-for="option in field.options || []" :key="option" :value="option">
                {{ option === 'متاهل' ? 'متأهل' : option }}
              </option>
            </select>

            <Multiselect
              v-else-if="field.type === 'city'"
              :id="`pf-${field.key}`"
              :model-value="selectedCityOption(field.key)"
              class="pf-city-select"
              :options="cityOptions"
              track-by="value"
              label="label"
              placeholder="جستجو و انتخاب شهر…"
              select-label=""
              selected-label="انتخاب‌شده"
              deselect-label="حذف"
              :allow-empty="!field.required"
              :searchable="true"
              :custom-label="cityCustomLabel"
              @update:model-value="onCitySelected(field.key, $event)"
            >
              <template #noResult>شهری با این نام پیدا نشد</template>
              <template #noOptions>لیست شهرها خالی است</template>
            </Multiselect>

            <JalaliDateInput
              v-else-if="field.type === 'jalali_date'"
              :id="`pf-${field.key}`"
              v-model="values[field.key]"
              format="jYYYY-jMM-jDD"
              display-format="jYYYY/jMM/jDD"
              :view="field.key === 'birth_date' ? 'year' : 'day'"
              input-class="pf-input pf-date-input"
              :placeholder="field.key === 'birth_date' ? 'مثلاً ۱۳۷۰/۰۵/۱۲' : 'انتخاب تاریخ'"
              auto-submit
              color="#1f6f54"
              @update:model-value="clearFieldError(field.key)"
            />

            <textarea
              v-else-if="field.type === 'textarea'"
              :id="`pf-${field.key}`"
              v-model.trim="values[field.key]"
              class="pf-input pf-textarea"
              rows="3"
              :placeholder="`${field.label} را وارد کنید`"
              @input="clearFieldError(field.key)"
            ></textarea>

            <input
              v-else-if="field.type === 'tel'"
              :id="`pf-${field.key}`"
              v-model.trim="values[field.key]"
              class="pf-input pf-ltr"
              type="tel"
              inputmode="numeric"
              :maxlength="field.maxlength || 11"
              :placeholder="telPlaceholder(field.key)"
              @input="clearFieldError(field.key)"
            />

            <input
              v-else-if="field.type === 'decimal'"
              :id="`pf-${field.key}`"
              v-model.trim="values[field.key]"
              class="pf-input pf-ltr"
              type="text"
              inputmode="decimal"
              :maxlength="field.maxlength || 6"
              placeholder="مثلاً ۶۸"
              @input="clearFieldError(field.key)"
            />

            <input
              v-else
              :id="`pf-${field.key}`"
              v-model.trim="values[field.key]"
              class="pf-input"
              type="text"
              :placeholder="`${field.label} را وارد کنید`"
              @input="clearFieldError(field.key)"
            />

            <p v-if="fieldErrors[field.key]" class="pf-field-error">{{ fieldErrors[field.key] }}</p>
          </div>
        </div>

        <p v-if="submitError" class="pf-submit-error">{{ submitError }}</p>

        <button class="pf-primary" type="submit" :disabled="submitting">
          {{ submitting ? 'در حال ثبت اطلاعات…' : 'ثبت' }}
        </button>
      </form>
    </section>
  </main>
</template>

<script>
import axios from 'axios'
import moment from 'moment-jalaali'
import Multiselect from 'vue-multiselect'
import 'vue-multiselect/dist/vue-multiselect.css'
import JalaliDateInput from './JalaliDateInput.vue'
import iranCitiesData from '@/data/iran-cities.json'

const normalizePersianText = value => String(value || '')
  .replace(/ي/g, 'ی')
  .replace(/ك/g, 'ک')
  .trim()

const toEnglishDigits = value => String(value ?? '')
  .replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
  .replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit))
  .trim()

const buildCityOptions = () => {
  const seen = new Set()
  const list = []
  ;(iranCitiesData || []).forEach(item => {
    const name = normalizePersianText(item.cityName)
    const province = normalizePersianText(item.provinceName)
    if (!name || seen.has(name)) return
    seen.add(name)
    list.push({
      value: name,
      label: province && province !== name ? `${name} (${province})` : name
    })
  })
  return list
}

export default {
  name: 'PatientFilePublicPage',
  components: { JalaliDateInput, Multiselect },
  props: {
    token: {
      type: String,
      required: true
    }
  },
  data() {
    return {
      loading: true,
      error: '',
      screen: 'form',
      clinicName: 'کلینیک',
      clinicLogoUrl: '',
      patientName: '',
      fileNumber: '',
      successMessage: '',
      fields: [],
      values: {},
      fieldErrors: {},
      submitError: '',
      submitting: false,
      fieldRefs: {},
      cityOptions: buildCityOptions()
    }
  },
  computed: {
    clinicInitial() {
      const name = String(this.clinicName || 'ک').trim()
      return name ? name.slice(0, 1) : 'ک'
    }
  },
  async mounted() {
    await this.loadForm()
  },
  methods: {
    fa(value) {
      return String(value ?? '').replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d])
    },
    setFieldRef(key, el) {
      if (el) this.fieldRefs[key] = el
    },
    cityCustomLabel(option) {
      return option?.label || option?.value || ''
    },
    selectedCityOption(key) {
      const current = normalizePersianText(this.values[key] || '')
      if (!current) return null
      return this.cityOptions.find(opt => opt.value === current) || { value: current, label: current }
    },
    onCitySelected(key, option) {
      this.values[key] = option ? option.value : ''
      this.clearFieldError(key)
    },
    selectChoice(key, option) {
      this.values[key] = this.values[key] === option ? '' : option
      this.clearFieldError(key)
    },
    clearFieldError(key) {
      if (this.fieldErrors[key]) {
        const next = { ...this.fieldErrors }
        delete next[key]
        this.fieldErrors = next
      }
      if (this.submitError) this.submitError = ''
    },
    telPlaceholder(key) {
      if (key === 'phone' || key === 'second_phone') return '09123456789'
      if (key === 'national_id') return 'کد ملی ۱۰ رقمی'
      return 'وارد کنید'
    },
    formatDateForPicker(value) {
      if (!value) return ''
      const normalized = toEnglishDigits(value).replace(/\//g, '-')
      const gregorian = moment(normalized, 'YYYY-MM-DD', true)
      if (/^(19|20)\d{2}-/.test(normalized) && gregorian.isValid()) {
        return gregorian.format('jYYYY-jMM-jDD')
      }
      return normalized
    },
    async loadForm() {
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get(`/api/public/patient-file/${this.token}`)
        this.clinicName = data.clinic_name || 'کلینیک'
        this.clinicLogoUrl = data.logo_url || ''
        this.patientName = data.patient_name || ''
        this.fileNumber = data.file_number || ''
        this.fields = Array.isArray(data.fields) ? data.fields : []

        const incoming = data.values && typeof data.values === 'object' ? data.values : {}
        const nextValues = {}
        this.fields.forEach(field => {
          const raw = incoming[field.key] ?? ''
          if (field.type === 'jalali_date') {
            nextValues[field.key] = this.formatDateForPicker(raw)
          } else if (field.type === 'city') {
            nextValues[field.key] = normalizePersianText(raw)
          } else {
            nextValues[field.key] = String(raw ?? '')
          }
        })
        this.values = nextValues

        document.title = `تکمیل پرونده — ${this.clinicName}`
        this.screen = data.submitted ? 'already' : 'form'
      } catch (e) {
        document.title = 'تکمیل پرونده'
        this.error = e.response?.data?.message || 'لینک تکمیل پرونده معتبر نیست یا منقضی شده است.'
      } finally {
        this.loading = false
      }
    },
    validateClient() {
      const errors = {}
      this.fields.forEach(field => {
        const raw = this.values[field.key]
        const text = String(raw ?? '').trim()
        if (field.required && text === '') {
          errors[field.key] = `تکمیل فیلد «${field.label}» الزامی است.`
          return
        }
        if (text !== '' && (field.key === 'phone' || field.key === 'second_phone')) {
          const digits = toEnglishDigits(text)
          if (!/^09\d{9}$/.test(digits)) {
            errors[field.key] = 'شماره تماس باید ۱۱ رقم و با ۰۹ شروع شود.'
          }
        }
        if (text !== '' && field.key === 'weight') {
          const num = Number(toEnglishDigits(text).replace(/[٫/,]/g, '.'))
          if (!Number.isFinite(num) || num < 1 || num > 500) {
            errors[field.key] = 'وزن باید عددی بین ۱ تا ۵۰۰ کیلوگرم باشد.'
          }
        }
      })
      this.fieldErrors = errors
      const firstKey = Object.keys(errors)[0]
      if (firstKey) {
        this.submitError = 'لطفاً فیلدهای مشخص‌شده را تکمیل یا اصلاح کنید.'
        this.$nextTick(() => {
          this.fieldRefs[firstKey]?.scrollIntoView?.({ behavior: 'smooth', block: 'center' })
        })
        return false
      }
      return true
    },
    async submitForm() {
      if (this.submitting) return
      this.submitError = ''
      if (!this.validateClient()) return

      this.submitting = true
      try {
        await axios.get('/csrf-cookie')
        const payload = {}
        this.fields.forEach(field => {
          const val = this.values[field.key]
          payload[field.key] = val === undefined || val === null ? '' : String(val).trim()
        })

        const { data } = await axios.post(`/api/public/patient-file/${this.token}`, payload)
        this.fileNumber = data.file_number || this.fileNumber
        this.patientName = data.patient_name || this.patientName
        this.successMessage = data.message || 'اطلاعات شما با موفقیت ثبت و پروندهٔ شما تکمیل شد.'
        this.screen = 'done'
        window.scrollTo({ top: 0, behavior: 'smooth' })
      } catch (e) {
        const resp = e.response?.data || {}
        if (resp.errors && typeof resp.errors === 'object') {
          const mapped = {}
          Object.entries(resp.errors).forEach(([key, messages]) => {
            mapped[key] = Array.isArray(messages) ? messages[0] : String(messages)
          })
          this.fieldErrors = mapped
          const firstKey = Object.keys(mapped)[0]
          if (firstKey) {
            this.$nextTick(() => {
              this.fieldRefs[firstKey]?.scrollIntoView?.({ behavior: 'smooth', block: 'center' })
            })
          }
          this.submitError = resp.message || 'لطفاً خطاهای مشخص‌شده را بررسی کنید.'
        } else {
          this.submitError = resp.message || 'ثبت اطلاعات انجام نشد. لطفاً دوباره تلاش کنید.'
        }
      } finally {
        this.submitting = false
      }
    }
  }
}
</script>

<style scoped>
.pf-root {
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  justify-content: center;
  align-items: flex-start;
  padding: 24px 16px 40px;
  background: #f4f2ee;
  color: #1b2a26;
  font-family: Vazirmatn, sans-serif;
}

.pf-shell {
  width: min(520px, 100%);
  background: #ffffff;
  border-radius: 26px;
  padding: 24px 20px 28px;
  box-shadow: 0 18px 48px -24px rgba(27, 42, 38, 0.2);
}

.pf-state {
  margin-top: 12vh;
  min-height: 240px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 14px;
  text-align: center;
}

.pf-state h1 {
  margin: 0;
  font-size: 20px;
}

.pf-state p {
  margin: 0;
  color: #5b6763;
  line-height: 1.9;
  font-size: 14px;
}

.pf-error p {
  color: #b91c1c;
  font-weight: 600;
}

.pf-status-badge {
  width: 58px;
  height: 58px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-size: 26px;
  font-weight: 800;
}

.pf-status-badge--error {
  background: #fee2e2;
  color: #b91c1c;
}

.pf-spinner {
  width: 36px;
  height: 36px;
  border: 3px solid #dce6e1;
  border-top-color: #1f6f54;
  border-radius: 50%;
  animation: pf-spin 0.8s linear infinite;
}

@keyframes pf-spin {
  to {
    transform: rotate(360deg);
  }
}

.pf-brand {
  display: flex;
  align-items: center;
  gap: 14px;
  padding-bottom: 18px;
  border-bottom: 1px solid #ece9e3;
}

.pf-logo {
  width: 64px;
  height: 64px;
  flex: none;
  border-radius: 18px;
  background: #f4f2ee;
  border: 1px solid #e7e3dc;
  display: grid;
  place-items: center;
  overflow: hidden;
}

.pf-logo img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.pf-logo-fallback {
  font-size: 24px;
  font-weight: 800;
  color: #1f6f54;
}

.pf-brand-text {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}

.pf-brand-text h1 {
  margin: 0;
  font-size: 19px;
  line-height: 1.45;
  color: #1b2a26;
}

.pf-chip {
  align-self: flex-start;
  padding: 4px 11px;
  border-radius: 999px;
  background: #e3efe9;
  color: #1f6f54;
  font-size: 12px;
  font-weight: 700;
}

.pf-intro {
  margin: 16px 0 18px;
  font-size: 13.5px;
  line-height: 1.9;
  color: #54615d;
}

.pf-req-mark {
  color: #dc2626;
  font-style: normal;
  font-weight: 700;
}

.pf-fields {
  display: flex;
  flex-direction: column;
  gap: 15px;
}

.pf-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.pf-label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 13.5px;
  font-weight: 600;
  color: #243530;
}

.pf-optional {
  font-size: 11.5px;
  font-weight: 500;
  color: #8c9692;
}

.pf-input {
  width: 100%;
  min-height: 48px;
  padding: 11px 14px;
  border: 1.5px solid #dfdCD6;
  border-radius: 14px;
  background: #fbfaf8;
  color: #1b2a26;
  font: 500 15px/1.6 Vazirmatn, sans-serif;
  outline: none;
  transition: border-color 0.2s, background-color 0.2s, box-shadow 0.2s;
  box-sizing: border-box;
}

.pf-input:focus {
  border-color: #1f6f54;
  background: #ffffff;
  box-shadow: 0 0 0 3px rgba(31, 111, 84, 0.12);
}

.pf-ltr {
  direction: ltr;
  text-align: left;
}

.pf-textarea {
  min-height: 92px;
  resize: vertical;
}

.pf-choice-group {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 10px;
}

.pf-choice-btn {
  min-height: 48px;
  border: 1.5px solid #dfdcd6;
  border-radius: 14px;
  background: #fbfaf8;
  color: #2c3e38;
  font: 600 14.5px Vazirmatn, sans-serif;
  cursor: pointer;
  transition: border-color 0.2s, background-color 0.2s, color 0.2s;
}

.pf-choice-btn.active {
  border-color: #1f6f54;
  background: #e4f4ea;
  color: #145e45;
}

.pf-field.is-error .pf-input,
.pf-field.is-error .pf-choice-btn {
  border-color: #dc2626;
  background: #fff7f7;
}

.pf-field-error {
  margin: 0;
  font-size: 12px;
  color: #b91c1c;
}

.pf-submit-error {
  margin: 16px 0 0;
  padding: 11px 14px;
  border-radius: 12px;
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #b91c1c;
  font-size: 13px;
  line-height: 1.7;
  text-align: center;
}

.pf-primary {
  width: 100%;
  height: 54px;
  margin-top: 22px;
  border: 0;
  border-radius: 16px;
  background: #1f6f54;
  color: #ffffff;
  font: 700 16px Vazirmatn, sans-serif;
  cursor: pointer;
  box-shadow: 0 10px 24px -10px rgba(31, 111, 84, 0.7);
  transition: opacity 0.2s, transform 0.15s;
}

.pf-primary:active:not(:disabled) {
  transform: scale(0.99);
}

.pf-primary:disabled {
  background: #b5c6bf;
  box-shadow: none;
  cursor: not-allowed;
}

.pf-result {
  padding: 28px 6px 12px;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 14px;
}

.pf-done-icon {
  width: 68px;
  height: 68px;
  border-radius: 50%;
  background: #1f6f54;
  color: #ffffff;
  display: grid;
  place-items: center;
  font-size: 32px;
  box-shadow: 0 0 0 12px #e3efe9;
  margin-bottom: 6px;
}

.pf-result h2 {
  margin: 0;
  font-size: 20px;
  line-height: 1.5;
  color: #1b2a26;
}

.pf-result-desc {
  margin: 0;
  max-width: 380px;
  color: #5b6763;
  font-size: 14px;
  line-height: 1.9;
}

.pf-summary-card {
  width: 100%;
  margin-top: 8px;
  padding: 14px 16px;
  border-radius: 16px;
  background: #f6f8f7;
  border: 1px solid #e2ebe6;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.pf-summary-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 14px;
  color: #51615c;
}

.pf-summary-row strong {
  color: #1b2a26;
  font-weight: 700;
}

.pf-file-number {
  font-size: 17px;
  color: #1f6f54 !important;
}

:deep(.vpd-input-group) {
  display: flex;
  align-items: stretch;
  width: 100%;
}

:deep(.vpd-input-group > input) {
  flex: 1;
  min-height: 48px;
  padding: 11px 14px;
  border: 1.5px solid #dfdcd6;
  border-radius: 14px 0 0 14px;
  background: #fbfaf8;
  color: #1b2a26;
  font: 500 15px/1.6 Vazirmatn, sans-serif;
  outline: none;
}

:deep(.vpd-input-group > label) {
  display: flex;
  align-items: center;
  justify-content: center;
  min-width: 46px;
  border-radius: 0 14px 14px 0;
  background: #1f6f54 !important;
}

:deep(.pf-city-select .multiselect__tags) {
  min-height: 48px;
  padding: 10px 14px 0 36px;
  border: 1.5px solid #dfdcd6;
  border-radius: 14px;
  background: #fbfaf8;
  font-family: Vazirmatn, sans-serif;
}

:deep(.pf-city-select .multiselect__select) {
  height: 46px;
  left: 4px;
  right: auto;
}

:deep(.pf-city-select .multiselect__input),
:deep(.pf-city-select .multiselect__single) {
  background: transparent;
  font-family: Vazirmatn, sans-serif;
  font-size: 15px;
  color: #1b2a26;
}

:deep(.pf-city-select .multiselect__option--highlight) {
  background: #1f6f54;
}

@media (max-width: 520px) {
  .pf-root {
    padding: 0;
    background: #ffffff;
  }

  .pf-shell {
    width: 100%;
    min-height: 100vh;
    min-height: 100dvh;
    border-radius: 0;
    box-shadow: none;
    padding: 18px 16px calc(24px + env(safe-area-inset-bottom));
  }
}
</style>
