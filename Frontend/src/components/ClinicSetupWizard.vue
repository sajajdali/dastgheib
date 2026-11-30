<template>
  <section class="clinic-setup" :class="{ dark: isDark }" dir="rtl">
    <div class="clinic-setup__shell">
      <header class="clinic-setup__header">
        <div>
          <p class="clinic-setup__eyebrow">راه‌اندازی اولیه مجموعه</p>
          <h1>{{ currentStepMeta.title }}</h1>
          <p>{{ currentStepMeta.subtitle }}</p>
        </div>
        <div class="clinic-setup__progress" aria-label="پیشرفت راه‌اندازی">
          <span>{{ stepLabel }}</span>
          <div class="clinic-setup__bar"><i :style="{ width: progressPercent + '%' }"></i></div>
        </div>
      </header>

      <nav class="clinic-setup__steps" aria-label="مراحل">
        <button
          v-for="(step, index) in visibleSteps"
          :key="step.id"
          type="button"
          class="clinic-setup__step-dot"
          :class="{ active: index === stepIndex, done: index < stepIndex }"
          :title="step.title"
          @click="goToStep(index)"
        >
          {{ (index + 1).toLocaleString('fa-IR') }}
        </button>
      </nav>

      <div v-if="loading" class="clinic-setup__state">در حال بارگذاری تنظیمات…</div>
      <div v-else class="clinic-setup__body">
        <!-- 1. Welcome + theme -->
        <section v-if="currentStepId === 'welcome'" class="clinic-setup__panel">
          <p class="clinic-setup__lead">
            چند دقیقه کافی است تا اطلاعات پایه مجموعه را بگذارید. همهٔ این موارد بعداً از همان صفحات تنظیمات قابل ویرایش هستند.
          </p>
          <div class="theme-picker">
            <button type="button" :class="{ active: !isDark }" @click="setTheme(false)">
              <strong>حالت روشن</strong>
              <span>پس‌زمینه روشن برای کار روزانه</span>
            </button>
            <button type="button" :class="{ active: isDark }" @click="setTheme(true)">
              <strong>حالت شب</strong>
              <span>کم‌نور برای محیط‌های تاریک</span>
            </button>
          </div>
        </section>

        <!-- 2. Clinic info -->
        <section v-else-if="currentStepId === 'company'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → اطلاعات مجموعه</p>
          <label>نام مجموعه<input v-model.trim="company.name" type="text" maxlength="255" placeholder="نام مرکز"></label>
          <label>درباره مجموعه<textarea v-model.trim="company.about" rows="4" maxlength="2000" placeholder="معرفی کوتاه مجموعه"></textarea></label>
          <label>آدرس<input v-model.trim="company.address" type="text" maxlength="500" placeholder="آدرس مرکز"></label>
          <label>شماره تماس<input v-model.trim="company.phone" type="text" maxlength="100" dir="ltr" placeholder="021..."></label>
          <label class="logo-upload">
            <span>لوگو</span>
            <input type="file" accept="image/jpeg,image/png,image/webp" @change="onLogoChange">
            <img v-if="company.logo" :src="company.logo" alt="لوگو">
          </label>
        </section>

        <!-- 3. Schedule -->
        <section v-else-if="currentStepId === 'schedule'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → برنامه نوبت‌دهی</p>
          <label>فاصله هر نوبت (دقیقه)
            <input v-model.number="clinicSchedule.interval_minutes" type="number" min="1" step="1">
          </label>
          <div class="day-grid">
            <label v-for="day in weekDays" :key="day.key" class="day-row">
              <input v-model="clinicSchedule.active_days" type="checkbox" :value="day.key">
              <span>{{ day.label }}</span>
              <input v-model="clinicSchedule.day_times[day.key].start" type="time">
              <input v-model="clinicSchedule.day_times[day.key].end" type="time">
            </label>
          </div>
        </section>

        <!-- 4. Doctors -->
        <section v-else-if="currentStepId === 'doctors'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → منابع → پزشک — این مرحله اختیاری است.</p>
          <div v-for="(doc, index) in doctors" :key="'d'+index" class="entity-card">
            <input v-model.trim="doc.name" type="text" placeholder="نام پزشک">
            <input v-model.number="doc.bonus" type="number" min="0" max="100" placeholder="پورسانت ٪">
            <div class="chip-row">
              <label v-for="day in weekDays" :key="day.key" class="chip" :class="{ on: doc.available_days.includes(day.key) }">
                <input v-model="doc.available_days" type="checkbox" :value="day.key" hidden>
                {{ day.label }}
              </label>
            </div>
            <button type="button" class="ghost" @click="doctors.splice(index, 1)">حذف</button>
          </div>
          <button type="button" class="add-row" @click="doctors.push(emptyDoctor())">+ افزودن پزشک</button>
        </section>

        <!-- 5. Staff -->
        <section v-else-if="currentStepId === 'staff'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">
            ویرایش بعدی: تنظیمات → منابع → پرسنل؛ حساب کاربری و نقش‌ها از «تعریف کاربر» و تب «نقش‌ها».
          </p>
          <div v-for="(row, index) in staff" :key="'s'+index" class="entity-card">
            <input v-model.trim="row.name" type="text" placeholder="نام پرسنل">
            <input v-model.number="row.salary" type="number" min="0" placeholder="حقوق ثابت">
            <input v-model.number="row.bonus" type="number" min="0" max="100" placeholder="پورسانت پایه ٪">
            <button type="button" class="ghost" @click="staff.splice(index, 1)">حذف</button>
          </div>
          <button type="button" class="add-row" @click="staff.push(emptyStaff())">+ افزودن پرسنل</button>
          <div v-if="roles.length" class="roles-note">
            <strong>نقش‌های فعلی:</strong>
            <span v-for="role in roles" :key="role.id">{{ role.name }}</span>
          </div>
          <p class="clinic-setup__note">پس از ورود به سامانه می‌توانید از تنظیمات → نقش‌ها و تعریف کاربر، حساب و نقش بسازید.</p>
        </section>

        <!-- 6. Channels -->
        <section v-else-if="currentStepId === 'channels'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → منابع → کانال‌ها (نحوه آشنایی)</p>
          <div class="suggest-grid">
            <label v-for="ch in suggestedChannels" :key="ch.name" class="suggest-item" :class="{ on: selectedChannelNames.includes(ch.name) }">
              <input v-model="selectedChannelNames" type="checkbox" :value="ch.name">
              <span>{{ ch.name }}</span>
            </label>
          </div>
          <div class="custom-row">
            <input v-model.trim="customChannel" type="text" placeholder="کانال سفارشی">
            <button type="button" @click="addCustomChannel">افزودن</button>
          </div>
          <div class="chip-row wrap">
            <span v-for="name in selectedChannelNames" :key="name" class="chip on">{{ name }}</span>
          </div>
        </section>

        <!-- 7. Services -->
        <section v-else-if="currentStepId === 'services'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: منوی خدمات (انبار)</p>
          <div v-for="section in suggestedServices" :key="section.name" class="service-tree">
            <label class="suggest-item" :class="{ on: selectedServiceRoots.includes(section.name) }">
              <input v-model="selectedServiceRoots" type="checkbox" :value="section.name">
              <strong>{{ section.name }}</strong>
            </label>
            <ul v-if="selectedServiceRoots.includes(section.name)">
              <li v-for="child in section.children" :key="child.name">
                {{ child.name }}
                <small>{{ (child.services || []).join('، ') }}</small>
              </li>
            </ul>
          </div>
          <div class="custom-row">
            <input v-model.trim="customSectionName" type="text" placeholder="بخش سفارشی">
            <button type="button" @click="addCustomSection">افزودن بخش</button>
          </div>
        </section>

        <!-- 8. Patient fields -->
        <section v-else-if="currentStepId === 'profile'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → پرونده</p>
          <strong class="group-title">فیلدهای قابل نمایش</strong>
          <div class="check-grid">
            <label v-for="field in profileToggleFields" :key="field.key">
              <input v-model="profileFields[field.key]" type="checkbox">
              <span>{{ field.label }}</span>
            </label>
          </div>
          <strong class="group-title">اجباری / اختیاری</strong>
          <div class="required-grid">
            <label v-for="field in visibleRequiredFields" :key="field.key">
              <span>{{ field.label }}</span>
              <select v-model="patientRequiredFields[field.key]">
                <option :value="false">اختیاری</option>
                <option :value="true">اجباری</option>
              </select>
            </label>
          </div>
        </section>

        <!-- 9. Customer levels -->
        <section v-else-if="currentStepId === 'levels'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → دسته‌بندی خودکار مشتری‌ها</p>
          <p class="clinic-setup__note">نقره‌ای سطح پیش‌فرض است. برای آبی و طلایی حداقل پرداخت یا مراجعه را تنظیم کنید.</p>
          <div class="level-cards">
            <article v-for="level in levelColumns" :key="level.key" :class="['level-card', level.key]">
              <h3>{{ level.label }}</h3>
              <template v-if="level.key === 'silver'">
                <p>مشتریانی که به آبی یا طلایی نرسند نقره‌ای می‌مانند.</p>
              </template>
              <template v-else>
                <label>حداقل پرداخت (تومان)
                  <input v-model.number="customerLevels[`${level.key}_min_period_amount`]" type="number" min="0">
                </label>
                <label>حداقل مراجعه
                  <input v-model.number="customerLevels[`${level.key}_visit_count`]" type="number" min="0">
                </label>
                <label>بازه (ماه)
                  <input v-model.number="customerLevels[`${level.key}_visit_period_months`]" type="number" min="1" max="60">
                </label>
              </template>
            </article>
          </div>
        </section>

        <!-- 10. Wallet -->
        <section v-else-if="currentStepId === 'wallet'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → کیف پول مشتری و پاداش معرف</p>
          <label class="switch-row">
            <input v-model="walletSettings.enabled" type="checkbox">
            <span>فعال‌سازی پاداش معرفی</span>
          </label>
          <label>نوع پاداش
            <select v-model="walletSettings.default_type">
              <option value="percent">درصد از مبلغ دریافتی</option>
              <option value="fixed">مبلغ ثابت</option>
            </select>
          </label>
          <label>{{ walletSettings.default_type === 'percent' ? 'درصد پاداش' : 'مبلغ ثابت (تومان)' }}
            <input v-model.number="walletSettings.default_value" type="number" min="0" :max="walletSettings.default_type === 'percent' ? 100 : undefined">
          </label>
          <label>مهلت استفاده (روز)
            <input v-model.number="walletSettings.expiry_days" type="number" min="1" max="3650">
          </label>
        </section>

        <!-- 11. Payments -->
        <section v-else-if="currentStepId === 'payments'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → پرداخت</p>
          <div class="two-col">
            <div>
              <strong>روش‌های پرداخت</strong>
              <div v-for="(row, index) in paymentMethods" :key="'pm'+index" class="custom-row">
                <input v-model.trim="row.name" type="text" placeholder="مثلاً کارتخوان">
                <button type="button" class="ghost" @click="paymentMethods.splice(index, 1)">×</button>
              </div>
              <button type="button" class="add-row" @click="paymentMethods.push({ name: '' })">+ روش</button>
            </div>
            <div>
              <strong>حساب‌های واریز</strong>
              <div v-for="(row, index) in paymentAccounts" :key="'pa'+index" class="custom-row">
                <input v-model.trim="row.name" type="text" placeholder="مثلاً حساب اصلی">
                <button type="button" class="ghost" @click="paymentAccounts.splice(index, 1)">×</button>
              </div>
              <button type="button" class="add-row" @click="paymentAccounts.push({ name: '' })">+ حساب</button>
            </div>
          </div>
        </section>
      </div>

      <p v-if="error" class="clinic-setup__error">{{ error }}</p>
      <p v-if="message" class="clinic-setup__message">{{ message }}</p>

      <footer class="clinic-setup__footer">
        <button type="button" class="ghost" :disabled="saving || stepIndex === 0" @click="prev">قبلی</button>
        <div class="clinic-setup__footer-actions">
          <button v-if="currentStepMeta.skippable" type="button" class="ghost" :disabled="saving" @click="skip">رد کردن</button>
          <button type="button" class="primary" :disabled="saving || loading" @click="next">
            {{ saving ? 'در حال ذخیره…' : (isLastStep ? 'پایان و ورود به سامانه' : 'بعدی') }}
          </button>
        </div>
      </footer>
    </div>
  </section>
</template>

<script>
import axios from 'axios'

const WEEK_DAYS = [
  { key: 'saturday', label: 'شنبه' },
  { key: 'sunday', label: 'یکشنبه' },
  { key: 'monday', label: 'دوشنبه' },
  { key: 'tuesday', label: 'سه‌شنبه' },
  { key: 'wednesday', label: 'چهارشنبه' },
  { key: 'thursday', label: 'پنجشنبه' },
  { key: 'friday', label: 'جمعه' },
]

const defaultDayTimes = () => Object.fromEntries(WEEK_DAYS.map(day => [day.key, { start: '09:00', end: '17:00' }]))

const PROFILE_TOGGLE_FIELDS = [
  { key: 'city', label: 'شهر' },
  { key: 'national_id', label: 'کد ملی' },
  { key: 'foreign_national_code', label: 'کد اتباع' },
  { key: 'marriage_date', label: 'تاریخ ازدواج' },
  { key: 'marital_status', label: 'وضعیت تأهل' },
  { key: 'education', label: 'تحصیلات' },
  { key: 'father_name', label: 'نام پدر' },
  { key: 'second_phone', label: 'شماره تماس دوم' },
  { key: 'address', label: 'آدرس' },
  { key: 'weight', label: 'وزن' },
]

const PATIENT_FIELD_OPTIONS = [
  ['first_name', 'نام'], ['last_name', 'نام خانوادگی'], ['phone', 'شماره تماس'], ['file_number', 'شماره پرونده'],
  ['gender', 'جنسیت'], ['birth_date', 'تاریخ تولد'], ['area', 'محدوده سکونت'], ['city', 'شهر'],
  ['financial_status', 'وضعیت مالی'], ['national_id', 'کد ملی'], ['foreign_national_code', 'کد اتباع'],
  ['father_name', 'نام پدر'], ['marital_status', 'وضعیت تأهل'], ['marriage_date', 'تاریخ ازدواج'],
  ['education', 'تحصیلات'], ['weight', 'وزن'], ['second_phone', 'شماره تماس دوم'],
  ['patient_history', 'تیپ شخصیتی'], ['medical_history', 'سوابق پزشکی'], ['address', 'آدرس'],
].map(([key, label]) => ({ key, label }))

const PROFILE_TOGGLE_KEYS = new Set(PROFILE_TOGGLE_FIELDS.map(f => f.key))

export default {
  name: 'ClinicSetupWizard',
  props: {
    isDark: { type: Boolean, default: false },
    enabledFeatures: { type: Array, default: () => [] },
  },
  emits: ['completed', 'theme'],
  data() {
    return {
      loading: true,
      saving: false,
      error: '',
      message: '',
      stepIndex: 0,
      weekDays: WEEK_DAYS,
      profileToggleFields: PROFILE_TOGGLE_FIELDS,
      company: { name: '', about: '', logo: '', address: '', phone: '', instagram_url: '', location_url: '', latitude: null, longitude: null },
      clinicSchedule: { active_days: ['saturday', 'monday', 'wednesday'], interval_minutes: 15, day_times: defaultDayTimes() },
      doctors: [],
      staff: [],
      roles: [],
      suggestedChannels: [],
      selectedChannelNames: [],
      customChannel: '',
      existingChannels: [],
      suggestedServices: [],
      selectedServiceRoots: [],
      customSections: [],
      customSectionName: '',
      existingInventory: { sections: [], items: [] },
      profileFields: Object.fromEntries(PROFILE_TOGGLE_FIELDS.map(f => [f.key, false])),
      patientRequiredFields: Object.fromEntries(PATIENT_FIELD_OPTIONS.map(f => [f.key, false])),
      educationOptions: [],
      followupConsultantPhoneRestricted: false,
      appointmentFileNumberLocked: true,
      customerLevels: {
        blue_min_period_amount: 10000000,
        blue_max_period_amount: 30000000,
        blue_visit_count: 2,
        blue_visit_period_months: 3,
        silver_min_period_amount: 0,
        silver_max_period_amount: 0,
        silver_visit_count: 0,
        silver_visit_period_months: 3,
        gold_min_period_amount: 100000000,
        gold_max_period_amount: 200000000,
        gold_visit_count: 3,
        gold_visit_period_months: 3,
      },
      walletSettings: { enabled: false, default_type: 'percent', default_value: 0, expiry_days: 30, sms_enabled: false, sms_template_name: '', service_overrides: [] },
      paymentMethods: [{ name: 'کارتخوان' }, { name: 'کارت به کارت' }, { name: 'شبا' }],
      paymentAccounts: [{ name: 'حساب اصلی' }],
      levelColumns: [
        { key: 'silver', label: 'نقره‌ای' },
        { key: 'blue', label: 'آبی' },
        { key: 'gold', label: 'طلایی' },
      ],
    }
  },
  computed: {
    walletEnabled() {
      return (this.enabledFeatures || []).includes('wallet')
    },
    allSteps() {
      return [
        { id: 'welcome', title: 'خوش آمدید', subtitle: 'تم ظاهر سامانه را انتخاب کنید', skippable: false },
        { id: 'company', title: 'اطلاعات مجموعه', subtitle: 'نام، لوگو و معرفی مرکز', skippable: false },
        { id: 'schedule', title: 'برنامه کاری', subtitle: 'روزهای حضور و فاصله نوبت', skippable: false },
        { id: 'doctors', title: 'پزشکان', subtitle: 'حضور و پورسانت پزشکان', skippable: true },
        { id: 'staff', title: 'پرسنل و نقش‌ها', subtitle: 'پرسنل، حقوق و لینک به حساب کاربری', skippable: true },
        { id: 'channels', title: 'کانال‌های جذب', subtitle: 'گزینه‌های نحوه آشنایی', skippable: true },
        { id: 'services', title: 'خدمات', subtitle: 'بخش‌ها، زیربخش‌ها و خدمات پیشنهادی', skippable: true },
        { id: 'profile', title: 'فیلدهای پرونده', subtitle: 'نمایش و اجباری بودن فیلدها', skippable: true },
        { id: 'levels', title: 'سطوح مشتری', subtitle: 'معیار نقره‌ای، آبی و طلایی', skippable: true },
        { id: 'wallet', title: 'کیف پول و معرف', subtitle: 'درصد پاداش معرفی', skippable: true, requiresWallet: true },
        { id: 'payments', title: 'پرداخت', subtitle: 'روش‌های پرداخت و حساب واریز', skippable: false },
      ].filter(step => !step.requiresWallet || this.walletEnabled)
    },
    visibleSteps() {
      return this.allSteps
    },
    currentStepMeta() {
      return this.visibleSteps[this.stepIndex] || this.visibleSteps[0]
    },
    currentStepId() {
      return this.currentStepMeta?.id
    },
    isLastStep() {
      return this.stepIndex >= this.visibleSteps.length - 1
    },
    progressPercent() {
      if (!this.visibleSteps.length) return 0
      return Math.round(((this.stepIndex + 1) / this.visibleSteps.length) * 100)
    },
    stepLabel() {
      return `گام ${(this.stepIndex + 1).toLocaleString('fa-IR')} از ${this.visibleSteps.length.toLocaleString('fa-IR')}`
    },
    visibleRequiredFields() {
      return PATIENT_FIELD_OPTIONS.filter(field => !PROFILE_TOGGLE_KEYS.has(field.key) || this.profileFields[field.key])
    },
  },
  async mounted() {
    await this.bootstrap()
  },
  methods: {
    emptyDoctor() {
      return { name: '', bonus: 0, available_days: ['saturday', 'monday', 'wednesday'], salary: 0 }
    },
    emptyStaff() {
      return { name: '', salary: 0, bonus: 0 }
    },
    setTheme(dark) {
      this.$emit('theme', dark)
    },
    feature(name) {
      return (this.enabledFeatures || []).includes(name)
    },
    async bootstrap() {
      this.loading = true
      this.error = ''
      try {
        const [settingsRes, setupRes, doctorsRes, staffRes, channelsRes, paymentRes, inventoryRes] = await Promise.all([
          axios.get('/api/settings'),
          axios.get('/api/settings/clinic-setup'),
          axios.get('/api/doctors').catch(() => ({ data: [] })),
          axios.get('/api/staff').catch(() => ({ data: [] })),
          axios.get('/api/channels').catch(() => ({ data: [] })),
          axios.get('/api/payment-options').catch(() => ({ data: {} })),
          axios.get('/api/inventory/context').catch(() => ({ data: { sections: [] } })),
        ])
        const data = settingsRes.data || {}
        if (data.company) {
          this.company = {
            name: data.company.name || '',
            about: data.company.about || '',
            logo: data.company.logo || '',
            address: data.company.address || '',
            phone: data.company.phone || '',
            instagram_url: data.company.instagram_url || '',
            location_url: data.company.location_url || '',
            latitude: data.company.latitude === '' || data.company.latitude == null ? null : Number(data.company.latitude),
            longitude: data.company.longitude === '' || data.company.longitude == null ? null : Number(data.company.longitude),
          }
        }
        if (data.clinic_schedule) {
          this.clinicSchedule = {
            active_days: [...(data.clinic_schedule.active_days || this.clinicSchedule.active_days)],
            interval_minutes: data.clinic_schedule.interval_minutes || 15,
            day_times: { ...defaultDayTimes(), ...(data.clinic_schedule.day_times || {}) },
          }
        }
        if (data.profile_fields) this.profileFields = { ...this.profileFields, ...data.profile_fields }
        if (data.patient_required_fields) this.patientRequiredFields = { ...this.patientRequiredFields, ...data.patient_required_fields }
        this.educationOptions = Array.isArray(data.education_options) && data.education_options.length
          ? [...data.education_options]
          : ['سیکل', 'دیپلم', 'کاردانی', 'لیسانس', 'فوق لیسانس', 'دکتری', 'تحصیلات تکمیلی']
        this.followupConsultantPhoneRestricted = Boolean(data.followup_consultant_phone_restricted)
        this.appointmentFileNumberLocked = data.appointment_file_number_locked !== false
        if (data.customer_levels) this.customerLevels = { ...this.customerLevels, ...data.customer_levels }
        if (data.wallet_settings) this.walletSettings = { ...this.walletSettings, ...data.wallet_settings, service_overrides: data.wallet_settings.service_overrides || [] }
        this.roles = Array.isArray(data.roles) ? data.roles : []

        const setup = setupRes.data || {}
        this.suggestedChannels = setup.suggested_channels || []
        this.suggestedServices = setup.suggested_services || []
        this.existingChannels = Array.isArray(channelsRes.data) ? channelsRes.data : []
        this.selectedChannelNames = this.existingChannels.length
          ? this.existingChannels.map(ch => ch.name).filter(Boolean)
          : this.suggestedChannels.map(ch => ch.name)

        const docs = Array.isArray(doctorsRes.data) ? doctorsRes.data : []
        this.doctors = docs.length
          ? docs.map(d => ({
            id: d.id,
            name: d.name || '',
            bonus: Number(d.bonus || 0),
            salary: Number(d.salary || 0),
            available_days: Array.isArray(d.available_days) ? [...d.available_days] : [],
            save_version: d.save_version,
          }))
          : []
        const staffRows = Array.isArray(staffRes.data) ? staffRes.data : []
        this.staff = staffRows.length
          ? staffRows.map(s => ({
            id: s.id,
            name: s.name || '',
            salary: Number(s.salary || 0),
            bonus: Number(s.bonus || 0),
            save_version: s.save_version,
          }))
          : []

        const pay = paymentRes.data || {}
        if (Array.isArray(pay.methods) && pay.methods.length) this.paymentMethods = pay.methods.map(name => ({ name }))
        if (Array.isArray(pay.accounts) && pay.accounts.length) this.paymentAccounts = pay.accounts.map(name => ({ name }))

        const inv = inventoryRes.data || {}
        this.existingInventory = {
          sections: Array.isArray(inv.sections) ? inv.sections : [],
          items: [],
        }
        if (this.existingInventory.sections.length) {
          this.selectedServiceRoots = this.existingInventory.sections
            .filter(s => !s.parent_id && !s.parentId)
            .map(s => s.name)
            .filter(Boolean)
        } else {
          this.selectedServiceRoots = this.suggestedServices.map(s => s.name)
        }
      } catch (error) {
        console.error(error)
        this.error = error.response?.data?.message || 'بارگذاری تنظیمات راه‌اندازی انجام نشد.'
      } finally {
        this.loading = false
      }
    },
    goToStep(index) {
      if (index < 0 || index >= this.visibleSteps.length || index > this.stepIndex) return
      this.stepIndex = index
      this.error = ''
      this.message = ''
    },
    prev() {
      if (this.stepIndex > 0) this.stepIndex -= 1
      this.error = ''
      this.message = ''
    },
    async skip() {
      if (!this.currentStepMeta.skippable) return
      if (this.isLastStep) await this.finish()
      else {
        this.stepIndex += 1
        this.error = ''
        this.message = ''
      }
    },
    async next() {
      try {
        this.saving = true
        this.error = ''
        this.message = ''
        await this.saveCurrentStep()
        if (this.isLastStep) await this.finish()
        else this.stepIndex += 1
      } catch (error) {
        console.error(error)
        const data = error.response?.data
        this.error = data?.message
          || (data?.errors && Object.values(data.errors).flat()[0])
          || error.message
          || 'ذخیره این مرحله انجام نشد.'
      } finally {
        this.saving = false
      }
    },
    async finish() {
      await axios.post('/api/settings/clinic-setup/complete')
      this.$emit('completed')
    },
    companyPayload() {
      return {
        name: this.company.name || '',
        about: this.company.about || '',
        address: this.company.address || '',
        phone: this.company.phone || '',
        instagram_url: this.company.instagram_url || '',
        location_url: this.company.location_url || '',
        latitude: this.company.latitude,
        longitude: this.company.longitude,
      }
    },
    baseInternalPayload(extra = {}) {
      // saveInternalSettings همیشه company/profile را برای مدیر دارای مجوز بازنویسی می‌کند؛
      // بنابراین وضعیت فعلی را همراه هر ذخیره جزئی می‌فرستیم تا پاک نشوند.
      return {
        company: this.companyPayload(),
        profile_fields: this.profileFields,
        patient_required_fields: this.patientRequiredFields,
        education_options: this.educationOptions,
        followup_consultant_phone_restricted: this.followupConsultantPhoneRestricted,
        appointment_file_number_locked: this.appointmentFileNumberLocked,
        ...extra,
      }
    },
    async saveInternal(extra = {}) {
      await axios.post('/api/settings/internal', this.baseInternalPayload(extra))
    },
    async onLogoChange(event) {
      const file = event.target.files?.[0]
      if (!file) return
      const form = new FormData()
      form.append('logo', file)
      try {
        const { data } = await axios.post('/api/settings/company-logo', form)
        this.company.logo = data.logo || this.company.logo
        this.message = 'لوگو ذخیره شد.'
      } catch (error) {
        this.error = error.response?.data?.message || 'آپلود لوگو انجام نشد.'
      } finally {
        event.target.value = ''
      }
    },
    addCustomChannel() {
      const name = this.customChannel.trim()
      if (!name) return
      if (!this.selectedChannelNames.includes(name)) this.selectedChannelNames.push(name)
      this.customChannel = ''
    },
    addCustomSection() {
      const name = this.customSectionName.trim()
      if (!name) return
      if (!this.selectedServiceRoots.includes(name)) {
        this.selectedServiceRoots.push(name)
        this.customSections.push({ name, children: [] })
      }
      this.customSectionName = ''
    },
    async saveCurrentStep() {
      const id = this.currentStepId
      if (id === 'welcome') return
      if (id === 'company') {
        if (!this.company.name.trim()) throw new Error('نام مجموعه را وارد کنید.')
        await this.saveInternal()
        return
      }
      if (id === 'schedule') {
        if (!(this.clinicSchedule.active_days || []).length) throw new Error('حداقل یک روز کاری را انتخاب کنید.')
        await this.saveInternal({ clinic_schedule: this.clinicSchedule })
        return
      }
      if (id === 'doctors') {
        const items = this.doctors.filter(d => d.name.trim())
        await axios.post('/api/doctors', { items, deleted_ids: [] })
        return
      }
      if (id === 'staff') {
        const items = this.staff.filter(s => s.name.trim())
        await axios.post('/api/staff', { items, deleted_ids: [] })
        return
      }
      if (id === 'channels') {
        const byName = new Map(this.existingChannels.map(ch => [ch.name, ch]))
        const payload = this.selectedChannelNames.map(name => {
          const existing = byName.get(name)
          return existing
            ? { id: existing.id, name: existing.name, icon: existing.icon || null }
            : { name, icon: this.suggestedChannels.find(ch => ch.name === name)?.icon || null }
        })
        if (payload.length) {
          const { data } = await axios.post('/api/channels', payload)
          this.existingChannels = Array.isArray(data) ? data : this.existingChannels
        }
        return
      }
      if (id === 'services') {
        await this.saveSuggestedServices()
        return
      }
      if (id === 'profile') {
        await this.saveInternal()
        return
      }
      if (id === 'levels') {
        await this.saveInternal({ customer_levels: this.customerLevels })
        return
      }
      if (id === 'wallet') {
        await this.saveInternal({
          wallet_settings: {
            ...this.walletSettings,
            service_overrides: (this.walletSettings.service_overrides || []).filter(rule => rule.service_id && rule.service_name),
          },
        })
        return
      }
      if (id === 'payments') {
        const methods = this.paymentMethods.map(r => r.name.trim()).filter(Boolean)
        const accounts = this.paymentAccounts.map(r => r.name.trim()).filter(Boolean)
        if (!methods.length || !accounts.length) throw new Error('حداقل یک روش پرداخت و یک حساب واریز وارد کنید.')
        await axios.post('/api/payment-options', { methods, accounts })
      }
    },
    async saveSuggestedServices() {
      if (this.existingInventory.sections.length) {
        // از بازنویسی ساختار موجود انبار خودداری می‌کنیم؛ فقط بخش‌های سفارشی خالی اضافه می‌شود.
        const existingNames = new Set(this.existingInventory.sections.map(s => s.name))
        const newCustom = this.customSections.filter(s => this.selectedServiceRoots.includes(s.name) && !existingNames.has(s.name))
        if (!newCustom.length) return
        const sections = newCustom.map((section, index) => ({
          client_id: `custom-${index}`,
          name: section.name,
          parent_id: null,
          sort_order: this.existingInventory.sections.length + index,
        }))
        await axios.post('/api/inventory', { sections, items: [], deleted_item_ids: [], deleted_section_ids: [] })
        return
      }

      const sections = []
      const items = []
      let sectionSeq = 0
      let itemSeq = 0
      const pushSection = (name, parentClientId = null) => {
        const client_id = `sec-${++sectionSeq}`
        sections.push({
          client_id,
          name,
          parent_id: parentClientId,
          sort_order: sections.length,
          photos_required: true,
        })
        return client_id
      }

      for (const root of this.suggestedServices) {
        if (!this.selectedServiceRoots.includes(root.name)) continue
        const rootId = pushSection(root.name)
        for (const child of root.children || []) {
          const childId = pushSection(child.name, rootId)
          for (const serviceName of child.services || []) {
            items.push({
              client_id: `item-${++itemSeq}`,
              name: serviceName,
              section_id: childId,
              amount: 0,
              price: 0,
              stock: 0,
              track_stock: false,
            })
          }
        }
      }
      for (const custom of this.customSections) {
        if (!this.selectedServiceRoots.includes(custom.name)) continue
        pushSection(custom.name)
      }
      if (!sections.length) return
      await axios.post('/api/inventory', { sections, items, deleted_item_ids: [], deleted_section_ids: [] })
    },
  },
}
</script>

<style scoped>
.clinic-setup {
  min-height: 100vh;
  display: grid;
  place-items: center;
  padding: 24px;
  background:
    radial-gradient(1200px 500px at 100% -10%, rgba(14, 116, 144, 0.18), transparent 55%),
    radial-gradient(900px 420px at 0% 100%, rgba(15, 118, 110, 0.14), transparent 50%),
    linear-gradient(160deg, #f4f7fb 0%, #eef3f8 45%, #e8eef5 100%);
  color: #0f172a;
}
.clinic-setup.dark {
  background:
    radial-gradient(1200px 500px at 100% -10%, rgba(34, 211, 238, 0.12), transparent 55%),
    linear-gradient(160deg, #0b1220 0%, #111827 55%, #0f172a 100%);
  color: #e5eef7;
}
.clinic-setup__shell {
  width: min(920px, 100%);
  background: rgba(255, 255, 255, 0.92);
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 22px;
  box-shadow: 0 24px 60px rgba(15, 23, 42, 0.12);
  padding: 22px 22px 16px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.clinic-setup.dark .clinic-setup__shell {
  background: rgba(17, 24, 39, 0.92);
  border-color: rgba(148, 163, 184, 0.18);
}
.clinic-setup__header {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: flex-start;
}
.clinic-setup__eyebrow {
  margin: 0 0 4px;
  color: #0f766e;
  font-size: 12px;
  font-weight: 700;
}
.clinic-setup__header h1 {
  margin: 0;
  font-size: 1.55rem;
}
.clinic-setup__header p {
  margin: 6px 0 0;
  color: #64748b;
  font-size: 0.92rem;
}
.clinic-setup.dark .clinic-setup__header p { color: #94a3b8; }
.clinic-setup__progress { min-width: 160px; text-align: left; }
.clinic-setup__progress span { font-size: 12px; color: #64748b; }
.clinic-setup__bar {
  margin-top: 6px;
  height: 8px;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.08);
  overflow: hidden;
}
.clinic-setup__bar i {
  display: block;
  height: 100%;
  background: linear-gradient(90deg, #0f766e, #0891b2);
}
.clinic-setup__steps {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.clinic-setup__step-dot {
  width: 28px;
  height: 28px;
  border-radius: 999px;
  border: 1px solid rgba(15, 23, 42, 0.12);
  background: transparent;
  color: inherit;
  font-size: 11px;
  cursor: pointer;
}
.clinic-setup__step-dot.active {
  background: #0f766e;
  border-color: #0f766e;
  color: #fff;
}
.clinic-setup__step-dot.done {
  background: rgba(15, 118, 110, 0.15);
  border-color: rgba(15, 118, 110, 0.35);
}
.clinic-setup__body {
  min-height: 320px;
  max-height: min(58vh, 560px);
  overflow: auto;
  padding: 4px 2px 8px;
}
.clinic-setup__panel {
  display: grid;
  gap: 12px;
}
.clinic-setup__lead, .clinic-setup__hint, .clinic-setup__note {
  margin: 0;
  color: #64748b;
  font-size: 0.9rem;
  line-height: 1.7;
}
.clinic-setup__hint { color: #0f766e; }
.clinic-setup label {
  display: grid;
  gap: 6px;
  font-size: 0.88rem;
}
.clinic-setup input[type="text"],
.clinic-setup input[type="number"],
.clinic-setup input[type="time"],
.clinic-setup input[type="url"],
.clinic-setup textarea,
.clinic-setup select {
  width: 100%;
  border: 1px solid rgba(15, 23, 42, 0.12);
  border-radius: 12px;
  padding: 10px 12px;
  background: #fff;
  color: inherit;
  font: inherit;
}
.clinic-setup.dark input[type="text"],
.clinic-setup.dark input[type="number"],
.clinic-setup.dark input[type="time"],
.clinic-setup.dark input[type="url"],
.clinic-setup.dark textarea,
.clinic-setup.dark select {
  background: #0b1220;
  border-color: rgba(148, 163, 184, 0.22);
}
.theme-picker {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.theme-picker button {
  text-align: right;
  border-radius: 16px;
  border: 1px solid rgba(15, 23, 42, 0.1);
  background: rgba(255, 255, 255, 0.7);
  padding: 18px;
  cursor: pointer;
  color: inherit;
}
.theme-picker button.active {
  border-color: #0f766e;
  box-shadow: inset 0 0 0 1px #0f766e;
}
.theme-picker strong { display: block; margin-bottom: 6px; }
.theme-picker span { color: #64748b; font-size: 0.85rem; }
.day-grid { display: grid; gap: 8px; }
.day-row {
  display: grid !important;
  grid-template-columns: 18px 72px 1fr 1fr;
  align-items: center;
  gap: 8px;
}
.entity-card, .service-tree, .level-card {
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  padding: 12px;
  display: grid;
  gap: 8px;
  background: rgba(248, 250, 252, 0.7);
}
.clinic-setup.dark .entity-card,
.clinic-setup.dark .service-tree,
.clinic-setup.dark .level-card {
  background: rgba(15, 23, 42, 0.45);
  border-color: rgba(148, 163, 184, 0.16);
}
.chip-row { display: flex; flex-wrap: wrap; gap: 6px; }
.chip {
  border: 1px solid rgba(15, 23, 42, 0.12);
  border-radius: 999px;
  padding: 4px 10px;
  font-size: 12px;
  cursor: pointer;
}
.chip.on { background: rgba(15, 118, 110, 0.14); border-color: rgba(15, 118, 110, 0.4); }
.suggest-grid, .check-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 8px;
}
.suggest-item {
  display: flex !important;
  align-items: center;
  gap: 8px;
  border: 1px solid rgba(15, 23, 42, 0.1);
  border-radius: 12px;
  padding: 10px 12px;
}
.suggest-item.on { border-color: #0f766e; background: rgba(15, 118, 110, 0.08); }
.custom-row { display: flex; gap: 8px; }
.custom-row input { flex: 1; }
.custom-row button, .add-row, .clinic-setup__footer button, .logo-upload {
  border-radius: 12px;
  border: 1px solid rgba(15, 23, 42, 0.12);
  background: #fff;
  padding: 10px 14px;
  cursor: pointer;
  font: inherit;
  color: inherit;
}
.clinic-setup.dark .custom-row button,
.clinic-setup.dark .add-row,
.clinic-setup.dark .clinic-setup__footer button {
  background: #0b1220;
  border-color: rgba(148, 163, 184, 0.22);
}
.add-row { justify-self: start; }
.ghost { background: transparent !important; }
.primary {
  background: linear-gradient(135deg, #0f766e, #0e7490) !important;
  color: #fff !important;
  border: none !important;
}
.group-title { margin-top: 8px; }
.required-grid, .level-cards, .two-col {
  display: grid;
  gap: 10px;
}
.required-grid label {
  grid-template-columns: 1fr 120px;
  align-items: center;
}
.level-cards, .two-col { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); }
.level-card.silver { border-top: 3px solid #94a3b8; }
.level-card.blue { border-top: 3px solid #2563eb; }
.level-card.gold { border-top: 3px solid #ca8a04; }
.switch-row {
  display: flex !important;
  align-items: center;
  gap: 10px;
}
.roles-note {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}
.roles-note span {
  background: rgba(15, 118, 110, 0.1);
  border-radius: 999px;
  padding: 4px 10px;
  font-size: 12px;
}
.logo-upload {
  display: grid;
  gap: 8px;
}
.logo-upload img {
  width: 88px;
  height: 88px;
  object-fit: contain;
  border-radius: 12px;
  background: #fff;
  border: 1px solid rgba(15, 23, 42, 0.08);
}
.clinic-setup__footer {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding-top: 8px;
  border-top: 1px solid rgba(15, 23, 42, 0.08);
}
.clinic-setup__footer-actions { display: flex; gap: 8px; }
.clinic-setup__error { color: #b91c1c; margin: 0; }
.clinic-setup__message { color: #0f766e; margin: 0; }
.clinic-setup__state { padding: 40px; text-align: center; color: #64748b; }
.service-tree ul { margin: 0; padding: 0 18px; color: #64748b; font-size: 0.88rem; }
.service-tree small { display: block; margin-top: 2px; }
@media (max-width: 720px) {
  .clinic-setup { padding: 12px; }
  .clinic-setup__header { flex-direction: column; }
  .theme-picker { grid-template-columns: 1fr; }
  .day-row { grid-template-columns: 18px 1fr; }
  .day-row input[type="time"] { grid-column: 1 / -1; }
}
</style>
