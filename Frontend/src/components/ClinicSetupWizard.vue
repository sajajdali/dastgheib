<template>
  <section
    class="clinic-setup"
    :class="{ dark: isDark, 'is-splashing': splashActive }"
    dir="rtl"
  >
    <div
      v-if="splashActive"
      class="clinic-setup__splash"
      :class="`phase-${splashPhase}`"
      aria-live="polite"
      aria-busy="true"
    >
      <div class="splash-atmosphere" aria-hidden="true"></div>
      <div class="splash-atmosphere__veil" aria-hidden="true"></div>
      <div
        ref="splashLogo"
        class="splash-logo"
        :style="splashLogoStyle"
      >
        <img
          src="/assets/salak-teb-emblem.png"
          alt="سلاک طب پیشرو"
          width="1038"
          height="1035"
          draggable="false"
        >
      </div>
      <div class="splash-welcome" :class="splashWelcomeClass" dir="rtl">
        <p class="splash-welcome__line splash-welcome__line--title">خوش آمدید</p>
        <p class="splash-welcome__line splash-welcome__line--sub">سامانه مرکز خود را راه اندازی کنید</p>
      </div>
    </div>

    <div class="clinic-setup__stage">
      <!-- Parked emblem sits directly above the white wizard card (not viewport-top). -->
      <div
        ref="parkEmblem"
        class="clinic-setup__park-emblem"
        :class="{ visible: parkEmblemVisible }"
        aria-hidden="true"
      >
        <img
          src="/assets/salak-teb-emblem.png"
          alt=""
          width="1038"
          height="1035"
          draggable="false"
        >
      </div>

      <div
        class="clinic-setup__shell"
        :class="{ 'shell-entering': splashPhase === 'settle', 'shell-ready': splashPhase === 'done' }"
        :aria-hidden="splashActive ? 'true' : undefined"
      >
      <header class="clinic-setup__header">
        <div class="clinic-setup__intro">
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
          :aria-current="index === stepIndex ? 'step' : undefined"
          @click="goToStep(index)"
        >
          <span v-if="index < stepIndex" aria-hidden="true">✓</span>
          <span v-else>{{ (index + 1).toLocaleString('fa-IR') }}</span>
        </button>
      </nav>

      <div v-if="loading" class="clinic-setup__state" role="status">
        <span class="clinic-setup__spinner" aria-hidden="true"></span>
        <strong>در حال آماده‌سازی راه‌اندازی</strong>
        <small>تنظیمات فعلی مجموعه در حال بارگذاری است…</small>
      </div>

      <div v-else class="clinic-setup__body">
        <!-- 1. Welcome + theme -->
        <section v-if="currentStepId === 'welcome'" class="clinic-setup__panel">
          <div class="welcome-hero">
            <div class="welcome-hero__mark" aria-hidden="true">✦</div>
            <p class="clinic-setup__lead">
              چند دقیقه کافی است تا اطلاعات پایه مجموعه را بگذارید. همهٔ این موارد بعداً از همان صفحات تنظیمات قابل ویرایش هستند.
            </p>
          </div>
          <div class="theme-picker">
            <button type="button" :class="{ active: !isDark }" @click="setTheme(false)">
              <span class="theme-picker__swatch light" aria-hidden="true"></span>
              <strong>حالت روشن</strong>
              <span>پس‌زمینه روشن برای کار روزانه</span>
            </button>
            <button type="button" :class="{ active: isDark }" @click="setTheme(true)">
              <span class="theme-picker__swatch dark" aria-hidden="true"></span>
              <strong>حالت شب</strong>
              <span>کم‌نور برای محیط‌های تاریک</span>
            </button>
          </div>
        </section>

        <!-- 2. Clinic info -->
        <section v-else-if="currentStepId === 'company'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → اطلاعات مجموعه</p>
          <div class="form-stack">
            <label class="field">
              <span class="field__title">نام مجموعه</span>
              <input v-model.trim="company.name" type="text" maxlength="255" placeholder="نام مرکز">
            </label>
            <label class="field">
              <span class="field__title">درباره مجموعه</span>
              <textarea v-model.trim="company.about" rows="4" maxlength="2000" placeholder="معرفی کوتاه مجموعه"></textarea>
            </label>
            <label class="field">
              <span class="field__title">آدرس</span>
              <textarea v-model.trim="company.address" rows="3" maxlength="500" placeholder="آدرس مرکز"></textarea>
            </label>
            <label class="field">
              <span class="field__title">شماره تماس</span>
              <input
                v-model.trim="company.phone"
                class="ltr-input"
                type="text"
                inputmode="tel"
                maxlength="100"
                dir="ltr"
                placeholder="021..."
                @blur="company.phone = normalizeDigits(company.phone)"
              >
            </label>
            <label class="logo-upload">
              <span class="field__title">لوگو</span>
              <div class="logo-upload__row">
                <input type="file" accept="image/jpeg,image/png,image/webp" @change="onLogoChange">
                <img v-if="company.logo" :src="company.logo" alt="لوگو">
              </div>
            </label>
          </div>
        </section>

        <!-- 3. Schedule -->
        <section v-else-if="currentStepId === 'schedule'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → برنامه نوبت‌دهی</p>
          <label class="field field--narrow">
            <span class="field__title">فاصله هر نوبت (دقیقه)</span>
            <input
              :value="displayNumeric(clinicSchedule.interval_minutes)"
              class="ltr-input"
              type="text"
              inputmode="numeric"
              dir="ltr"
              @input="clinicSchedule.interval_minutes = parseNumericInput($event.target.value, 1)"
            >
          </label>
          <div class="day-grid">
            <label v-for="day in weekDays" :key="day.key" class="day-row">
              <input v-model="clinicSchedule.active_days" type="checkbox" :value="day.key">
              <span>{{ day.label }}</span>
              <input v-model="clinicSchedule.day_times[day.key].start" class="ltr-input" type="time" dir="ltr">
              <input v-model="clinicSchedule.day_times[day.key].end" class="ltr-input" type="time" dir="ltr">
            </label>
          </div>
        </section>

        <!-- 4. Doctors -->
        <section v-else-if="currentStepId === 'doctors'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → منابع → پزشک — این مرحله اختیاری است.</p>
          <div v-if="!doctors.length" class="empty-hint">هنوز پزشکی اضافه نشده؛ می‌توانید رد کنید یا یکی اضافه کنید.</div>
          <div v-for="(doc, index) in doctors" :key="'d'+index" class="entity-card">
            <div class="entity-card__head">
              <strong>پزشک {{ (index + 1).toLocaleString('fa-IR') }}</strong>
              <button type="button" class="btn-delete" @click="doctors.splice(index, 1)">حذف</button>
            </div>
            <div class="entity-grid">
              <label class="field">
                <span class="field__title">نام پزشک</span>
                <input v-model.trim="doc.name" type="text" placeholder="مثلاً دکتر رضایی">
              </label>
              <label class="field">
                <span class="field__title">پورسانت (٪) <span class="field__optional">(اختیاری)</span></span>
                <input
                  :value="displayOptionalNumber(doc.bonus)"
                  class="ltr-input"
                  type="text"
                  inputmode="decimal"
                  dir="ltr"
                  placeholder="مثلا 10"
                  @input="doc.bonus = parseOptionalNumber($event.target.value)"
                >
              </label>
            </div>
            <div class="field">
              <span class="field__title">روزهای حضور</span>
              <div class="chip-row">
                <label v-for="day in weekDays" :key="day.key" class="chip" :class="{ on: doc.available_days.includes(day.key) }">
                  <input v-model="doc.available_days" type="checkbox" :value="day.key" hidden>
                  {{ day.label }}
                </label>
              </div>
            </div>
          </div>
          <button type="button" class="add-row" @click="doctors.push(emptyDoctor())">+ افزودن پزشک</button>
        </section>

        <!-- 5. Staff -->
        <section v-else-if="currentStepId === 'staff'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">
            ویرایش بعدی: تنظیمات → منابع → پرسنل؛ حساب کاربری و نقش‌ها از «تعریف کاربر» و تب «نقش‌ها».
          </p>
          <div v-if="!staff.length" class="empty-hint">هنوز پرسنلی اضافه نشده؛ می‌توانید رد کنید یا یکی اضافه کنید.</div>
          <div v-for="(row, index) in staff" :key="'s'+index" class="entity-card">
            <div class="entity-card__head">
              <strong>پرسنل {{ (index + 1).toLocaleString('fa-IR') }}</strong>
              <button type="button" class="btn-delete" @click="staff.splice(index, 1)">حذف</button>
            </div>
            <div class="entity-grid entity-grid--3">
              <label class="field">
                <span class="field__title">نام</span>
                <input v-model.trim="row.name" type="text" placeholder="نام پرسنل">
              </label>
              <label class="field">
                <span class="field__title">پورسانت (٪) <span class="field__optional">(اختیاری)</span></span>
                <input
                  :value="displayOptionalNumber(row.bonus)"
                  class="ltr-input"
                  type="text"
                  inputmode="decimal"
                  dir="ltr"
                  placeholder="مثلا 5"
                  @input="row.bonus = parseOptionalNumber($event.target.value)"
                >
              </label>
              <label class="field">
                <span class="field__title">حقوق ثابت <span class="field__optional">(اختیاری)</span></span>
                <input
                  :value="formatMoney(row.salary)"
                  class="ltr-input"
                  type="text"
                  inputmode="numeric"
                  dir="ltr"
                  placeholder="مثلا 12,000,000"
                  @input="row.salary = parseMoney($event.target.value)"
                >
              </label>
            </div>
          </div>
          <button type="button" class="add-row" @click="staff.push(emptyStaff())">+ افزودن پرسنل</button>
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
            <button type="button" class="btn-soft" @click="addCustomChannel">افزودن</button>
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
            <button type="button" class="btn-soft" @click="addCustomSection">افزودن بخش</button>
          </div>
        </section>

        <!-- 8. Patient fields -->
        <section v-else-if="currentStepId === 'profile'" class="clinic-setup__panel profile-step">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → تنظیمات داخلی → پرونده</p>

          <article class="profile-block">
            <header class="profile-block__head">
              <strong>فیلدهای قابل نمایش</strong>
              <small>فقط فیلدهایی که برای تشکیل پرونده لازم دارید را روشن کنید</small>
            </header>
            <div class="profile-toggles">
              <label
                v-for="field in profileToggleFields"
                :key="field.key"
                class="profile-toggle"
                :class="{ on: profileFields[field.key] }"
              >
                <input v-model="profileFields[field.key]" type="checkbox">
                <span>{{ field.label }}</span>
              </label>
            </div>
          </article>

          <article class="profile-block">
            <header class="profile-block__head">
              <strong>اجباری یا اختیاری</strong>
              <small>فیلد اجباری بدون تکمیل قابل ثبت نیست</small>
            </header>
            <div class="required-list">
              <div v-for="field in visibleRequiredFields" :key="field.key" class="required-row">
                <span>{{ field.label }}</span>
                <div class="required-seg" role="group" :aria-label="`وضعیت ${field.label}`">
                  <button
                    type="button"
                    :class="{ active: !patientRequiredFields[field.key] }"
                    @click="patientRequiredFields[field.key] = false"
                  >اختیاری</button>
                  <button
                    type="button"
                    :class="{ active: patientRequiredFields[field.key] }"
                    @click="patientRequiredFields[field.key] = true"
                  >اجباری</button>
                </div>
              </div>
            </div>
          </article>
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
                <label class="field">
                  <span class="field__title">حداقل پرداخت (تومان)</span>
                  <input
                    :value="formatMoney(customerLevels[`${level.key}_min_period_amount`])"
                    class="ltr-input"
                    type="text"
                    inputmode="numeric"
                    dir="ltr"
                    @input="customerLevels[`${level.key}_min_period_amount`] = parseMoney($event.target.value) ?? 0"
                  >
                </label>
                <label class="field">
                  <span class="field__title">حداقل مراجعه</span>
                  <input
                    :value="displayOptionalNumber(customerLevels[`${level.key}_visit_count`])"
                    class="ltr-input"
                    type="text"
                    inputmode="numeric"
                    dir="ltr"
                    @input="customerLevels[`${level.key}_visit_count`] = parseOptionalNumber($event.target.value) ?? 0"
                  >
                </label>
                <label class="field">
                  <span class="field__title">بازه (ماه)</span>
                  <input
                    :value="displayOptionalNumber(customerLevels[`${level.key}_visit_period_months`])"
                    class="ltr-input"
                    type="text"
                    inputmode="numeric"
                    dir="ltr"
                    @input="customerLevels[`${level.key}_visit_period_months`] = parseOptionalNumber($event.target.value) ?? 1"
                  >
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
          <label class="field">
            <span class="field__title">نوع پاداش</span>
            <select v-model="walletSettings.default_type">
              <option value="percent">درصد از مبلغ دریافتی</option>
              <option value="fixed">مبلغ ثابت</option>
            </select>
          </label>
          <label class="field">
            <span class="field__title">{{ walletSettings.default_type === 'percent' ? 'درصد پاداش' : 'مبلغ ثابت (تومان)' }}</span>
            <input
              :value="walletSettings.default_type === 'percent' ? displayOptionalNumber(walletSettings.default_value) : formatMoney(walletSettings.default_value)"
              class="ltr-input"
              type="text"
              inputmode="decimal"
              dir="ltr"
              @input="walletSettings.default_value = (walletSettings.default_type === 'percent' ? parseOptionalNumber($event.target.value) : parseMoney($event.target.value)) ?? 0"
            >
          </label>
          <label class="field">
            <span class="field__title">مهلت استفاده (روز)</span>
            <input
              :value="displayOptionalNumber(walletSettings.expiry_days)"
              class="ltr-input"
              type="text"
              inputmode="numeric"
              dir="ltr"
              @input="walletSettings.expiry_days = parseOptionalNumber($event.target.value) ?? 30"
            >
          </label>
        </section>

        <!-- 11. Payments -->
        <section v-else-if="currentStepId === 'payments'" class="clinic-setup__panel">
          <p class="clinic-setup__hint">ویرایش بعدی: تنظیمات → پرداخت</p>
          <div class="payment-grid">
            <article class="payment-card">
              <header class="payment-card__head">
                <strong>روش‌های پرداخت</strong>
                <small>مثل کارتخوان، کارت‌به‌کارت یا نقد</small>
              </header>
              <div v-for="(row, index) in paymentMethods" :key="'pm'+index" class="payment-row">
                <label class="field grow">
                  <span class="field__title">روش {{ (index + 1).toLocaleString('fa-IR') }}</span>
                  <input v-model.trim="row.name" type="text" placeholder="مثلاً کارتخوان">
                </label>
                <button type="button" class="btn-delete" :disabled="paymentMethods.length <= 1" @click="paymentMethods.splice(index, 1)">حذف</button>
              </div>
              <button type="button" class="add-row" @click="paymentMethods.push({ name: '' })">+ افزودن روش</button>
            </article>

            <article class="payment-card">
              <header class="payment-card__head">
                <strong>حساب‌های واریز</strong>
                <small>حساب‌هایی که در ثبت پرداخت انتخاب می‌شوند</small>
              </header>
              <div v-for="(row, index) in paymentAccounts" :key="'pa'+index" class="payment-row">
                <label class="field grow">
                  <span class="field__title">حساب {{ (index + 1).toLocaleString('fa-IR') }}</span>
                  <input v-model.trim="row.name" type="text" placeholder="مثلاً حساب اصلی">
                </label>
                <button type="button" class="btn-delete" :disabled="paymentAccounts.length <= 1" @click="paymentAccounts.splice(index, 1)">حذف</button>
              </div>
              <button type="button" class="add-row" @click="paymentAccounts.push({ name: '' })">+ افزودن حساب</button>
            </article>
          </div>
        </section>
      </div>

      <p v-if="error" class="clinic-setup__error">{{ error }}</p>
      <p v-if="message" class="clinic-setup__message">{{ message }}</p>

      <footer class="clinic-setup__footer">
        <button type="button" class="btn-ghost" :disabled="saving || stepIndex === 0" @click="prev">قبلی</button>
        <div class="clinic-setup__footer-actions">
          <button v-if="currentStepMeta.skippable" type="button" class="btn-ghost" :disabled="saving" @click="skip">رد کردن</button>
          <button type="button" class="btn-primary" :disabled="saving || loading" @click="next">
            {{ saving ? 'در حال ذخیره…' : (isLastStep ? 'پایان و ورود به سامانه' : 'بعدی') }}
          </button>
        </div>
      </footer>
      </div>
    </div>

    <button
      v-if="!splashActive && !loading && currentStepId === 'welcome'"
      type="button"
      class="wizard-skip-link"
      :disabled="saving"
      @click="declineWizard"
    >
      نیازی به نصب اولیه ندارم
    </button>
  </section>
</template>

<script>
import axios from 'axios'
import Swal from 'sweetalert2'

const SPLASH_REDUCED_MOTION_MS = 120
const SPLASH_REVEAL_MS = 1180
const SPLASH_HOLD_MS = 320
const SPLASH_LINE1_IN_MS = 520
const SPLASH_LINE2_IN_MS = 560
const SPLASH_WELCOME_HOLD_MS = 900
const SPLASH_WELCOME_OUT_MS = 520
const SPLASH_FLY_MS = 1150
const SPLASH_SETTLE_MS = 520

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
const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹'
const ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩'

function normalizeDigits(value) {
  return String(value ?? '')
    .replace(/[۰-۹]/g, digit => String(PERSIAN_DIGITS.indexOf(digit)))
    .replace(/[٠-٩]/g, digit => String(ARABIC_DIGITS.indexOf(digit)))
}

function deepNormalizeDigits(value) {
  if (typeof value === 'string') return normalizeDigits(value)
  if (typeof value === 'number' || typeof value === 'boolean' || value == null) return value
  if (Array.isArray(value)) return value.map(deepNormalizeDigits)
  if (typeof value === 'object') {
    return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, deepNormalizeDigits(item)]))
  }
  return value
}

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
      // Splash plays once per wizard mount (first-run open). Step navigation does not remount, so it never replays mid-wizard.
      // welcome (line1→line2→out) → reveal emblem → hold → fly (park above card) → settle → done
      splashPhase: 'welcome',
      splashLogoStyle: {},
      splashWelcomeStage: 'idle', // idle | line1 | both | out
      parkHandoff: false, // true in the same frame splash overlay is removed
      splashTimers: [],
      weekDays: WEEK_DAYS,
      profileToggleFields: PROFILE_TOGGLE_FIELDS,
      company: { name: '', about: '', logo: '', address: '', phone: '', instagram_url: '', location_url: '', latitude: null, longitude: null },
      clinicSchedule: { active_days: ['saturday', 'monday', 'wednesday'], interval_minutes: 15, day_times: defaultDayTimes() },
      doctors: [],
      staff: [],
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
    splashActive() {
      return this.splashPhase !== 'done'
    },
    parkEmblemVisible() {
      // Show only when the flying splash logo is gone — same Vue tick as overlay removal.
      return this.parkHandoff || this.splashPhase === 'done'
    },
    splashWelcomeClass() {
      return {
        'is-line1': this.splashWelcomeStage === 'line1',
        'is-both': this.splashWelcomeStage === 'both',
        'is-out': this.splashWelcomeStage === 'out',
      }
    },
    walletEnabled() {
      return (this.enabledFeatures || []).includes('wallet')
    },
    allSteps() {
      return [
        { id: 'welcome', title: 'خوش آمدید', subtitle: 'تم ظاهر سامانه را انتخاب کنید', skippable: true },
        { id: 'company', title: 'اطلاعات مجموعه', subtitle: 'نام، لوگو و معرفی مرکز', skippable: true },
        { id: 'schedule', title: 'برنامه کاری', subtitle: 'روزهای حضور و فاصله نوبت', skippable: true },
        { id: 'doctors', title: 'پزشکان', subtitle: 'حضور و پورسانت پزشکان', skippable: true },
        { id: 'staff', title: 'پرسنل و نقش‌ها', subtitle: 'پرسنل، حقوق و لینک به حساب کاربری', skippable: true },
        { id: 'channels', title: 'کانال‌های جذب', subtitle: 'گزینه‌های نحوه آشنایی', skippable: true },
        { id: 'services', title: 'خدمات', subtitle: 'بخش‌ها، زیربخش‌ها و خدمات پیشنهادی', skippable: true },
        { id: 'profile', title: 'فیلدهای پرونده', subtitle: 'نمایش و اجباری بودن فیلدها', skippable: true },
        { id: 'levels', title: 'سطوح مشتری', subtitle: 'معیار نقره‌ای، آبی و طلایی', skippable: true },
        { id: 'wallet', title: 'کیف پول و معرف', subtitle: 'درصد پاداش معرفی', skippable: true, requiresWallet: true },
        { id: 'payments', title: 'پرداخت', subtitle: 'روش‌های پرداخت و حساب واریز', skippable: true },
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
    this.startSplashSequence()
    await this.bootstrap()
  },
  beforeUnmount() {
    this.clearSplashTimers()
  },
  methods: {
    normalizeDigits,
    prefersReducedMotion() {
      return typeof window !== 'undefined'
        && window.matchMedia
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    },
    clearSplashTimers() {
      this.splashTimers.forEach(id => clearTimeout(id))
      this.splashTimers = []
    },
    scheduleSplash(fn, ms) {
      const id = setTimeout(fn, ms)
      this.splashTimers.push(id)
      return id
    },
    finishSplash() {
      this.clearSplashTimers()
      this.splashWelcomeStage = 'idle'
      // Instant handoff: park becomes visible in the same render that removes the flying logo.
      this.parkHandoff = true
      this.splashLogoStyle = {}
      this.splashPhase = 'done'
    },
    canPlaySplashSound() {
      if (this.prefersReducedMotion()) return false
      try {
        if (typeof document !== 'undefined' && document.hidden) return false
      } catch (_) { /* ignore */ }
      return true
    },
    playSplashChime() {
      if (!this.canPlaySplashSound()) return
      try {
        const Ctx = window.AudioContext || window.webkitAudioContext
        if (!Ctx) return
        const ctx = new Ctx()
        const resume = ctx.state === 'suspended' ? ctx.resume() : Promise.resolve()
        resume.then(() => {
          const now = ctx.currentTime
          const master = ctx.createGain()
          master.gain.setValueAtTime(0.0001, now)
          master.gain.exponentialRampToValueAtTime(0.055, now + 0.04)
          master.gain.exponentialRampToValueAtTime(0.0001, now + 1.05)
          master.connect(ctx.destination)

          // Soft warm chime with a quiet low bed — short and pleasant.
          const bed = ctx.createOscillator()
          const bedGain = ctx.createGain()
          bed.type = 'sine'
          bed.frequency.setValueAtTime(196, now)
          bedGain.gain.setValueAtTime(0.0001, now)
          bedGain.gain.exponentialRampToValueAtTime(0.08, now + 0.06)
          bedGain.gain.exponentialRampToValueAtTime(0.0001, now + 0.95)
          bed.connect(bedGain)
          bedGain.connect(master)
          bed.start(now)
          bed.stop(now + 1)

          ;[
            { f: 523.25, t: 0.02, d: 0.62 },
            { f: 659.25, t: 0.12, d: 0.7 },
            { f: 830.61, t: 0.24, d: 0.78 },
          ].forEach(({ f, t, d }) => {
            const osc = ctx.createOscillator()
            const gain = ctx.createGain()
            osc.type = 'triangle'
            osc.frequency.setValueAtTime(f, now + t)
            gain.gain.setValueAtTime(0.0001, now + t)
            gain.gain.exponentialRampToValueAtTime(0.2, now + t + 0.05)
            gain.gain.exponentialRampToValueAtTime(0.0001, now + t + d)
            osc.connect(gain)
            gain.connect(master)
            osc.start(now + t)
            osc.stop(now + t + d + 0.05)
          })

          this.scheduleSplash(() => {
            ctx.close().catch(() => {})
          }, 1200)
        }).catch(() => {
          ctx.close().catch(() => {})
        })
      } catch (_) {
        // Autoplay / AudioContext failures are fine — silent splash.
      }
    },
    measureSplashFlyMetrics() {
      const fromEl = this.$refs.splashLogo
      const toEl = this.$refs.parkEmblem
      if (!fromEl || !toEl) return null
      const from = fromEl.getBoundingClientRect()
      const to = toEl.getBoundingClientRect()
      if (!from.width || !to.width) return null
      const scale = Math.min(to.width / from.width, to.height / from.height)
      const dx = (to.left + to.width / 2) - (from.left + from.width / 2)
      const dy = (to.top + to.height / 2) - (from.top + from.height / 2)
      return { dx, dy, scale }
    },
    runSplashFlyThenSettle() {
      this.splashPhase = 'fly'
      this.$nextTick(() => {
        requestAnimationFrame(() => {
          requestAnimationFrame(() => {
            const metrics = this.measureSplashFlyMetrics()
            const logo = this.$refs.splashLogo
            const finishFly = () => {
              this.splashPhase = 'settle'
              this.scheduleSplash(() => this.finishSplash(), SPLASH_SETTLE_MS)
            }

            if (metrics && logo && typeof logo.animate === 'function') {
              const { dx, dy, scale } = metrics
              // Smooth ease-out arc into the park slot (logo stays visible through card reveal).
              const anim = logo.animate(
                [
                  { transform: 'translate3d(0, 0, 0) scale(1)', offset: 0 },
                  {
                    transform: `translate3d(${dx * 0.38}px, ${dy * 0.58 - 12}px, 0) scale(${1 - (1 - scale) * 0.48})`,
                    offset: 0.58,
                  },
                  {
                    transform: `translate3d(${dx}px, ${dy}px, 0) scale(${scale})`,
                    offset: 1,
                  },
                ],
                {
                  duration: SPLASH_FLY_MS,
                  easing: 'cubic-bezier(0.16, 1, 0.3, 1)',
                  fill: 'forwards',
                },
              )
              anim.onfinish = () => {
                this.splashLogoStyle = {
                  transform: `translate3d(${dx}px, ${dy}px, 0) scale(${scale})`,
                  transition: 'none',
                }
                finishFly()
              }
              anim.oncancel = finishFly
            } else if (metrics) {
              this.splashLogoStyle = {
                transform: `translate3d(${metrics.dx}px, ${metrics.dy}px, 0) scale(${metrics.scale})`,
                transition: 'none',
              }
              this.scheduleSplash(finishFly, SPLASH_FLY_MS)
            } else {
              finishFly()
            }
          })
        })
      })
    },
    startSplashSequence() {
      this.clearSplashTimers()
      this.splashWelcomeStage = 'idle'
      this.splashLogoStyle = {}
      this.parkHandoff = false

      if (this.prefersReducedMotion()) {
        this.splashPhase = 'welcome'
        this.splashWelcomeStage = 'both'
        this.scheduleSplash(() => {
          this.splashPhase = 'settle'
          this.scheduleSplash(() => this.finishSplash(), SPLASH_REDUCED_MOTION_MS)
        }, SPLASH_REDUCED_MOTION_MS)
        return
      }

      // 1) Centered welcome lines first, then emblem/sound/fly.
      this.splashPhase = 'welcome'
      this.splashWelcomeStage = 'line1'
      this.scheduleSplash(() => {
        this.splashWelcomeStage = 'both'
        this.scheduleSplash(() => {
          this.splashWelcomeStage = 'out'
          this.scheduleSplash(() => {
            this.splashWelcomeStage = 'idle'
            this.splashPhase = 'reveal'
            this.playSplashChime()
            this.scheduleSplash(() => {
              this.splashPhase = 'hold'
              this.scheduleSplash(() => {
                this.runSplashFlyThenSettle()
              }, SPLASH_HOLD_MS)
            }, SPLASH_REVEAL_MS)
          }, SPLASH_WELCOME_OUT_MS)
        }, SPLASH_WELCOME_HOLD_MS)
      }, SPLASH_LINE1_IN_MS)
    },
    emptyDoctor() {
      return { name: '', bonus: null, available_days: ['saturday', 'monday', 'wednesday'], salary: null }
    },
    emptyStaff() {
      return { name: '', salary: null, bonus: null }
    },
    displayOptionalNumber(value) {
      if (value === null || value === undefined || value === '') return ''
      return String(value)
    },
    displayNumeric(value) {
      if (value === null || value === undefined || value === '') return ''
      return String(value)
    },
    parseOptionalNumber(raw) {
      const normalized = normalizeDigits(raw).replace(/[^\d.]/g, '')
      if (!normalized) return null
      const num = Number(normalized)
      return Number.isFinite(num) ? num : null
    },
    parseNumericInput(raw, fallback = 0) {
      const num = this.parseOptionalNumber(raw)
      return num == null ? fallback : num
    },
    // مبلغ‌ها در UI با کاما؛ برای ذخیره فقط عدد خام (بدون جداکننده).
    formatMoney(value) {
      if (value === null || value === undefined || value === '') return ''
      const num = this.parseMoney(value)
      if (num == null) return ''
      return Math.trunc(num).toLocaleString('en-US')
    },
    parseMoney(raw) {
      const normalized = normalizeDigits(raw).replace(/[^\d]/g, '')
      if (!normalized) return null
      const num = Number(normalized)
      return Number.isFinite(num) ? num : null
    },
    setTheme(dark) {
      this.$emit('theme', dark)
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
            phone: normalizeDigits(data.company.phone || ''),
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

        const setup = setupRes.data || {}
        this.suggestedChannels = setup.suggested_channels || []
        this.suggestedServices = setup.suggested_services || []
        this.existingChannels = Array.isArray(channelsRes.data) ? channelsRes.data : []
        this.selectedChannelNames = this.existingChannels.length
          ? this.existingChannels.map(ch => ch.name).filter(Boolean)
          : this.suggestedChannels.map(ch => ch.name)

        const docs = Array.isArray(doctorsRes.data) ? doctorsRes.data : []
        this.doctors = docs.map(d => ({
          id: d.id,
          name: d.name || '',
          bonus: d.bonus == null || d.bonus === '' ? null : Number(d.bonus),
          salary: d.salary == null || d.salary === '' ? null : Number(d.salary),
          available_days: Array.isArray(d.available_days) ? [...d.available_days] : [],
          save_version: d.save_version,
        }))
        const staffRows = Array.isArray(staffRes.data) ? staffRes.data : []
        this.staff = staffRows.map(s => ({
          id: s.id,
          name: s.name || '',
          salary: s.salary == null || s.salary === '' ? null : Number(s.salary),
          bonus: s.bonus == null || s.bonus === '' ? null : Number(s.bonus),
          save_version: s.save_version,
        }))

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
    async declineWizard() {
      const result = await Swal.fire({
        icon: 'question',
        title: 'مطمئن هستید نیازی ندارید؟',
        text: 'می‌توانید تنظیمات را بعداً از منوی تنظیمات کامل کنید.',
        showCancelButton: true,
        confirmButtonText: 'بله، ورود به سامانه',
        cancelButtonText: 'انصراف',
        reverseButtons: true,
        confirmButtonColor: '#0f766e',
      })
      if (!result.isConfirmed) return
      try {
        this.saving = true
        this.error = ''
        await this.finish()
      } catch (error) {
        console.error(error)
        this.error = error.response?.data?.message || error.message || 'رد کردن ویزارد انجام نشد.'
      } finally {
        this.saving = false
      }
    },
    companyPayload() {
      return deepNormalizeDigits({
        name: this.company.name || '',
        about: this.company.about || '',
        address: this.company.address || '',
        phone: this.company.phone || '',
        instagram_url: this.company.instagram_url || '',
        location_url: this.company.location_url || '',
        latitude: this.company.latitude,
        longitude: this.company.longitude,
      })
    },
    baseInternalPayload(extra = {}) {
      const payload = {
        company: this.companyPayload(),
        profile_fields: this.profileFields,
        patient_required_fields: this.patientRequiredFields,
        followup_consultant_phone_restricted: this.followupConsultantPhoneRestricted,
        appointment_file_number_locked: this.appointmentFileNumberLocked,
        ...extra,
      }
      // Backend requires min:1 when education_options is present — omit if empty so wizard Next never blocks.
      if (Array.isArray(this.educationOptions) && this.educationOptions.length) {
        payload.education_options = this.educationOptions
      }
      return deepNormalizeDigits(payload)
    },
    emitClinicBranding() {
      window.dispatchEvent(new CustomEvent('app:clinic-branding', {
        detail: {
          clinic_name: this.company.name || '',
          clinic_logo: this.company.logo || '',
        },
      }))
    },
    async saveInternal(extra = {}) {
      await axios.post('/api/settings/internal', this.baseInternalPayload(extra))
      this.emitClinicBranding()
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
        this.emitClinicBranding()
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
    doctorPayload(doc) {
      return deepNormalizeDigits({
        ...(doc.id ? { id: doc.id, save_version: doc.save_version } : {}),
        name: String(doc.name || '').trim(),
        bonus: doc.bonus == null || doc.bonus === '' ? 0 : Number(doc.bonus),
        salary: doc.salary == null || doc.salary === '' ? 0 : Number(doc.salary),
        available_days: Array.isArray(doc.available_days) ? doc.available_days : [],
      })
    },
    staffPayload(row) {
      return deepNormalizeDigits({
        ...(row.id ? { id: row.id, save_version: row.save_version } : {}),
        name: String(row.name || '').trim(),
        bonus: row.bonus == null || row.bonus === '' ? 0 : Number(row.bonus),
        salary: row.salary == null || row.salary === '' ? 0 : Number(row.salary),
      })
    },
    async saveCurrentStep() {
      const id = this.currentStepId
      if (id === 'welcome') return
      if (id === 'company') {
        this.company.phone = normalizeDigits(this.company.phone)
        await this.saveInternal()
        return
      }
      if (id === 'schedule') {
        await this.saveInternal({
          clinic_schedule: deepNormalizeDigits({
            ...this.clinicSchedule,
            active_days: Array.isArray(this.clinicSchedule.active_days) ? this.clinicSchedule.active_days : [],
            interval_minutes: Math.max(1, Number(this.clinicSchedule.interval_minutes) || 15),
          }),
        })
        return
      }
      if (id === 'doctors') {
        const items = this.doctors.filter(d => String(d.name || '').trim()).map(this.doctorPayload)
        await axios.post('/api/doctors', { items, deleted_ids: [] })
        return
      }
      if (id === 'staff') {
        const items = this.staff.filter(s => String(s.name || '').trim()).map(this.staffPayload)
        await axios.post('/api/staff', { items, deleted_ids: [] })
        return
      }
      if (id === 'channels') {
        const byName = new Map(this.existingChannels.map(ch => [ch.name, ch]))
        const payload = deepNormalizeDigits(this.selectedChannelNames.map(name => {
          const existing = byName.get(name)
          return existing
            ? { id: existing.id, name: existing.name, icon: existing.icon || null }
            : { name, icon: this.suggestedChannels.find(ch => ch.name === name)?.icon || null }
        }))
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
        await this.saveInternal({ customer_levels: deepNormalizeDigits(this.customerLevels) })
        return
      }
      if (id === 'wallet') {
        await this.saveInternal({
          wallet_settings: deepNormalizeDigits({
            ...this.walletSettings,
            service_overrides: (this.walletSettings.service_overrides || []).filter(rule => rule.service_id && rule.service_name),
          }),
        })
        return
      }
      if (id === 'payments') {
        const methods = this.paymentMethods.map(r => normalizeDigits(r.name).trim()).filter(Boolean)
        const accounts = this.paymentAccounts.map(r => normalizeDigits(r.name).trim()).filter(Boolean)
        await axios.post('/api/payment-options', { methods, accounts })
      }
    },
    async saveSuggestedServices() {
      if (this.existingInventory.sections.length) {
        const existingNames = new Set(this.existingInventory.sections.map(s => s.name))
        const newCustom = this.customSections.filter(s => this.selectedServiceRoots.includes(s.name) && !existingNames.has(s.name))
        if (!newCustom.length) return
        const sections = newCustom.map((section, index) => ({
          client_id: `custom-${index}`,
          name: section.name,
          parent_id: null,
          sort_order: this.existingInventory.sections.length + index,
        }))
        await axios.post('/api/inventory', deepNormalizeDigits({ sections, items: [], deleted_item_ids: [], deleted_section_ids: [] }))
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
      await axios.post('/api/inventory', deepNormalizeDigits({ sections, items, deleted_item_ids: [], deleted_section_ids: [] }))
    },
  },
}
</script>

<style scoped>
.clinic-setup {
  --cs-accent: #0f766e;
  --cs-accent-2: #0e7490;
  --cs-ink: #0f172a;
  --cs-muted: #64748b;
  --cs-line: rgba(15, 23, 42, 0.1);
  --cs-soft: rgba(15, 118, 110, 0.1);
  --cs-shell: rgba(255, 255, 255, 0.96);
  --cs-card: #ffffff;
  --cs-surface: #f8fafc;
  --cs-input: #ffffff;
  --cs-danger: #b91c1c;
  --cs-danger-soft: rgba(185, 28, 28, 0.08);
  --cs-shadow: 0 28px 70px rgba(15, 23, 42, 0.12);
  --cs-bar-track: rgba(15, 23, 42, 0.08);
  --cs-placeholder: #94a3b8;
  color-scheme: light;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 24px;
  background:
    radial-gradient(1100px 480px at 100% -8%, rgba(14, 116, 144, 0.16), transparent 55%),
    radial-gradient(900px 420px at 0% 110%, rgba(15, 118, 110, 0.12), transparent 50%),
    linear-gradient(160deg, #f5f8fc 0%, #eef3f8 48%, #e8eef5 100%);
  color: var(--cs-ink);
  font-family: Vazirmatn, "IRANSansX", Tahoma, sans-serif;
}
.clinic-setup.dark {
  --cs-accent: #2dd4bf;
  --cs-accent-2: #22d3ee;
  --cs-ink: #e8eef7;
  --cs-muted: #9fb0c3;
  --cs-line: rgba(148, 163, 184, 0.22);
  --cs-soft: rgba(45, 212, 191, 0.14);
  --cs-shell: #111827;
  --cs-card: #1a2333;
  --cs-surface: #151c2b;
  --cs-input: #0f172a;
  --cs-danger: #f87171;
  --cs-danger-soft: rgba(248, 113, 113, 0.14);
  --cs-shadow: 0 28px 70px rgba(0, 0, 0, 0.45);
  --cs-bar-track: rgba(148, 163, 184, 0.18);
  --cs-placeholder: #7c8ea3;
  color-scheme: dark;
  background:
    radial-gradient(1100px 480px at 100% -8%, rgba(34, 211, 238, 0.12), transparent 55%),
    radial-gradient(800px 420px at 0% 100%, rgba(45, 212, 191, 0.08), transparent 50%),
    linear-gradient(160deg, #070b14 0%, #0b1220 48%, #111827 100%);
}
.clinic-setup__stage {
  width: min(960px, 100%);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  position: relative;
}
.clinic-setup__shell {
  width: 100%;
  background: var(--cs-shell);
  border: 1px solid var(--cs-line);
  border-radius: 24px;
  box-shadow: var(--cs-shadow);
  padding: 22px 22px 16px;
  display: flex;
  flex-direction: column;
  gap: 14px;
  backdrop-filter: blur(10px);
  position: relative;
  z-index: 1;
  transition: opacity 0.45s ease, transform 0.45s cubic-bezier(0.22, 1, 0.36, 1);
}
.clinic-setup.is-splashing .clinic-setup__shell {
  opacity: 0;
  pointer-events: none;
  /* opacity-only reveal — no translate/scale so park slot stays put */
  transition: opacity 0.55s ease;
}
.clinic-setup.is-splashing .clinic-setup__shell.shell-entering {
  opacity: 1;
}
.clinic-setup__park-emblem {
  position: relative;
  z-index: 2;
  width: min(76px, 16vw);
  margin: 0;
  opacity: 0;
  pointer-events: none;
  /* Instant swap with flying logo — no fade/scale entrance */
  transition: none;
}
.clinic-setup__park-emblem.visible {
  opacity: 1;
}
.clinic-setup__park-emblem img {
  display: block;
  width: 100%;
  height: auto;
  background: transparent;
  filter: drop-shadow(0 10px 22px rgba(15, 23, 42, 0.2));
}
.clinic-setup.dark .clinic-setup__park-emblem img {
  filter: drop-shadow(0 12px 26px rgba(0, 0, 0, 0.48));
}
.clinic-setup__header {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: flex-start;
}
.clinic-setup__eyebrow {
  margin: 0 0 4px;
  color: var(--cs-accent);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.02em;
}

/* —— First-run brand splash (once per wizard mount) —— */
.clinic-setup__splash {
  position: fixed;
  inset: 0;
  z-index: 40;
  display: grid;
  place-items: center;
  pointer-events: none;
  overflow: hidden;
}
.splash-atmosphere,
.splash-atmosphere__veil {
  position: absolute;
  inset: 0;
}
.splash-atmosphere {
  background:
    radial-gradient(900px 520px at 72% 28%, rgba(180, 40, 45, 0.18), transparent 58%),
    radial-gradient(760px 480px at 18% 78%, rgba(15, 118, 110, 0.14), transparent 55%),
    radial-gradient(1200px 700px at 50% 110%, rgba(15, 23, 42, 0.08), transparent 60%),
    linear-gradient(165deg, #0b1220 0%, #121a28 42%, #1a2333 100%);
  opacity: 1;
  transition: opacity 0.45s ease;
}
.clinic-setup:not(.dark) .splash-atmosphere {
  background:
    radial-gradient(900px 520px at 78% 22%, rgba(180, 40, 45, 0.1), transparent 58%),
    radial-gradient(760px 480px at 12% 82%, rgba(15, 118, 110, 0.12), transparent 55%),
    linear-gradient(165deg, #eef2f7 0%, #e7edf4 45%, #dde6ef 100%);
}
.splash-atmosphere__veil {
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.03) 1px, transparent 1px);
  background-size: 48px 48px;
  mask-image: radial-gradient(ellipse at center, #000 18%, transparent 72%);
  opacity: 0.45;
}
.clinic-setup:not(.dark) .splash-atmosphere__veil {
  background-image:
    linear-gradient(rgba(15, 23, 42, 0.035) 1px, transparent 1px),
    linear-gradient(90deg, rgba(15, 23, 42, 0.035) 1px, transparent 1px);
}
.splash-logo {
  position: relative;
  z-index: 2;
  width: min(280px, 58vw);
  transform: translate3d(0, 28px, 0) scale(0.82);
  opacity: 0;
  filter: blur(10px);
  will-change: transform, opacity, filter;
  transition:
    transform 1.15s cubic-bezier(0.22, 1, 0.36, 1),
    opacity 1.05s cubic-bezier(0.22, 1, 0.36, 1),
    filter 1.05s ease;
}
.clinic-setup__splash.phase-welcome .splash-logo {
  opacity: 0;
  pointer-events: none;
}
.clinic-setup__splash.phase-reveal .splash-logo,
.clinic-setup__splash.phase-hold .splash-logo {
  opacity: 1;
  transform: translate3d(0, 0, 0) scale(1);
  filter: blur(0);
}
.clinic-setup__splash.phase-fly .splash-logo,
.clinic-setup__splash.phase-settle .splash-logo {
  /* Keep flying logo solid through card reveal; hand off instantly when overlay unmounts */
  opacity: 1;
  filter: blur(0);
  transition: none;
}
.splash-logo img {
  display: block;
  width: 100%;
  height: auto;
  background: transparent;
  border-radius: 0;
  filter: drop-shadow(0 28px 60px rgba(15, 23, 42, 0.28));
}
.clinic-setup.dark .splash-logo img {
  filter: drop-shadow(0 28px 70px rgba(0, 0, 0, 0.55));
}
.splash-welcome {
  position: absolute;
  z-index: 3;
  inset: 0;
  display: grid;
  place-content: center;
  justify-items: center;
  width: 100%;
  margin: 0;
  padding: 0 24px;
  text-align: center;
  pointer-events: none;
}
.splash-welcome__line {
  margin: 0;
  width: min(760px, 92vw);
  text-align: center;
  opacity: 0;
  transform: translate3d(0, 22px, 0);
  filter: blur(5px);
  transition:
    opacity 0.6s cubic-bezier(0.22, 1, 0.36, 1),
    transform 0.6s cubic-bezier(0.22, 1, 0.36, 1),
    filter 0.6s ease;
}
.splash-welcome__line--title {
  color: rgba(248, 250, 252, 0.96);
  font-size: clamp(2.35rem, 6.2vw, 3.55rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: 1.3;
}
.splash-welcome__line--sub {
  margin-top: 14px;
  color: rgba(226, 232, 240, 0.84);
  font-size: clamp(1.08rem, 2.7vw, 1.5rem);
  font-weight: 500;
  letter-spacing: 0.01em;
  line-height: 1.8;
  transition-delay: 0.08s;
}
.clinic-setup:not(.dark) .splash-welcome__line--title {
  color: rgba(15, 23, 42, 0.92);
}
.clinic-setup:not(.dark) .splash-welcome__line--sub {
  color: rgba(51, 65, 85, 0.8);
}
.splash-welcome.is-line1 .splash-welcome__line--title,
.splash-welcome.is-both .splash-welcome__line--title,
.splash-welcome.is-both .splash-welcome__line--sub {
  opacity: 1;
  transform: translate3d(0, 0, 0);
  filter: blur(0);
}
.splash-welcome.is-out .splash-welcome__line {
  opacity: 0;
  transform: translate3d(0, -16px, 0);
  filter: blur(4px);
  transition-duration: 0.48s;
}
.splash-welcome.is-out .splash-welcome__line--sub {
  transition-delay: 0.05s;
}
.clinic-setup__splash.phase-settle .splash-atmosphere,
.clinic-setup__splash.phase-settle .splash-atmosphere__veil,
.clinic-setup__splash.phase-settle .splash-welcome {
  opacity: 0;
  transition: opacity 0.45s ease;
}

@media (prefers-reduced-motion: reduce) {
  .splash-logo,
  .splash-welcome__line,
  .clinic-setup__shell,
  .clinic-setup__park-emblem,
  .clinic-setup__splash.phase-settle .splash-atmosphere {
    transition: opacity 0.12s ease !important;
    transform: none !important;
    filter: none !important;
  }
}
.clinic-setup__header h1 {
  margin: 0;
  font-size: clamp(1.35rem, 2vw, 1.7rem);
  letter-spacing: -0.02em;
}
.clinic-setup__header p,
.clinic-setup__lead,
.clinic-setup__hint,
.clinic-setup__note {
  margin: 6px 0 0;
  color: var(--cs-muted);
  font-size: 0.92rem;
  line-height: 1.7;
}
.clinic-setup__hint { color: var(--cs-accent); }
.clinic-setup__progress { min-width: 168px; text-align: left; }
.clinic-setup__progress span { font-size: 12px; color: var(--cs-muted); }
.clinic-setup__bar {
  margin-top: 7px;
  height: 8px;
  border-radius: 999px;
  background: var(--cs-bar-track);
  overflow: hidden;
}
.clinic-setup__bar i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--cs-accent), var(--cs-accent-2));
  transition: width 0.25s ease;
}
.clinic-setup.dark .clinic-setup__step-dot.active,
.clinic-setup.dark .btn-primary {
  color: #042f2e;
}
.clinic-setup.dark .clinic-setup__step-dot.done {
  color: var(--cs-accent);
  border-color: rgba(45, 212, 191, 0.35);
}
.clinic-setup__steps {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
  padding: 2px 0 4px;
}
.clinic-setup__step-dot {
  width: 30px;
  height: 30px;
  border-radius: 999px;
  border: 1px solid var(--cs-line);
  background: transparent;
  color: inherit;
  font-size: 11px;
  cursor: pointer;
  display: inline-grid;
  place-items: center;
  transition: 0.15s ease;
}
.clinic-setup__step-dot.active {
  background: linear-gradient(135deg, var(--cs-accent), var(--cs-accent-2));
  border-color: transparent;
  color: #fff;
  box-shadow: 0 8px 18px rgba(15, 118, 110, 0.28);
  transform: translateY(-1px);
}
.clinic-setup__step-dot.done {
  background: var(--cs-soft);
  border-color: rgba(15, 118, 110, 0.28);
  color: var(--cs-accent);
}
.clinic-setup__body {
  min-height: 340px;
  max-height: min(60vh, 600px);
  overflow: auto;
  padding: 2px 4px 8px;
}
.clinic-setup__panel { display: grid; gap: 14px; }
.clinic-setup__state {
  min-height: 280px;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 8px;
  text-align: center;
  color: var(--cs-muted);
}
.clinic-setup__state strong { color: var(--cs-ink); font-size: 1.05rem; }
.clinic-setup__spinner {
  width: 42px;
  height: 42px;
  border-radius: 999px;
  border: 3px solid color-mix(in srgb, var(--cs-accent) 22%, transparent);
  border-top-color: var(--cs-accent);
  animation: cs-spin 0.8s linear infinite;
  margin-bottom: 6px;
}
@keyframes cs-spin { to { transform: rotate(360deg); } }

.welcome-hero {
  display: grid;
  gap: 10px;
  padding: 16px;
  border-radius: 18px;
  background: var(--cs-surface);
  border: 1px solid var(--cs-line);
}
.clinic-setup:not(.dark) .welcome-hero {
  background: linear-gradient(135deg, rgba(15, 118, 110, 0.08), rgba(14, 116, 144, 0.05));
}
.wizard-skip-link {
  border: 0;
  background: transparent;
  color: var(--cs-muted);
  font: inherit;
  font-size: 0.72rem;
  font-weight: 400;
  letter-spacing: 0.01em;
  opacity: 0.38;
  cursor: pointer;
  text-decoration: none;
  padding: 4px 6px;
  line-height: 1.4;
}
.wizard-skip-link:hover {
  opacity: 0.62;
  color: var(--cs-muted);
  text-decoration: underline;
  text-underline-offset: 3px;
}
.wizard-skip-link:disabled {
  opacity: 0.22;
  cursor: not-allowed;
}
.welcome-hero__mark {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  background: linear-gradient(135deg, var(--cs-accent), var(--cs-accent-2));
  color: #fff;
  font-size: 18px;
}
.theme-picker {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.theme-picker button {
  text-align: right;
  border-radius: 18px;
  border: 1px solid var(--cs-line);
  background: var(--cs-card);
  padding: 16px;
  cursor: pointer;
  color: inherit;
  display: grid;
  gap: 6px;
  justify-items: start;
}
.theme-picker button.active {
  border-color: var(--cs-accent);
  box-shadow: inset 0 0 0 1px var(--cs-accent), 0 10px 24px rgba(15, 118, 110, 0.12);
}
.theme-picker__swatch {
  width: 42px;
  height: 28px;
  border-radius: 8px;
  border: 1px solid var(--cs-line);
}
.theme-picker__swatch.light { background: linear-gradient(135deg, #fff, #e2e8f0); }
.theme-picker__swatch.dark { background: linear-gradient(135deg, #0f172a, #334155); }
.theme-picker span:last-child { color: var(--cs-muted); font-size: 0.85rem; }

.form-stack, .field { display: grid; gap: 7px; }
.field__title {
  font-size: 0.84rem;
  font-weight: 700;
  color: var(--cs-ink);
}
.field__optional {
  font-size: 0.72em;
  font-weight: 400;
  color: var(--cs-muted);
  opacity: 0.7;
}
.field--narrow { max-width: 220px; }
.clinic-setup input[type="text"],
.clinic-setup input[type="number"],
.clinic-setup input[type="time"],
.clinic-setup input[type="tel"],
.clinic-setup input[type="url"],
.clinic-setup input[type="file"],
.clinic-setup textarea,
.clinic-setup select {
  width: 100%;
  border: 1px solid var(--cs-line);
  border-radius: 12px;
  padding: 11px 12px;
  background: var(--cs-input);
  color: var(--cs-ink);
  font: inherit;
  caret-color: var(--cs-accent);
}
.clinic-setup input::placeholder,
.clinic-setup textarea::placeholder {
  color: var(--cs-placeholder);
  opacity: 1;
}
.clinic-setup input[type="file"] {
  color: var(--cs-muted);
  background: var(--cs-surface);
}
.clinic-setup select option {
  background: var(--cs-input);
  color: var(--cs-ink);
}
.clinic-setup input:-webkit-autofill,
.clinic-setup textarea:-webkit-autofill,
.clinic-setup select:-webkit-autofill {
  -webkit-text-fill-color: var(--cs-ink);
  box-shadow: 0 0 0 1000px var(--cs-input) inset;
  transition: background-color 99999s ease-out;
}
.clinic-setup textarea { resize: vertical; min-height: 84px; }
.ltr-input {
  direction: ltr !important;
  text-align: left !important;
  font-variant-numeric: lining-nums tabular-nums;
  unicode-bidi: isolate;
}
.day-grid { display: grid; gap: 8px; }
.day-row {
  display: grid !important;
  grid-template-columns: 18px 78px 1fr 1fr;
  align-items: center;
  gap: 8px;
  padding: 8px 10px;
  border: 1px solid var(--cs-line);
  border-radius: 12px;
  background: var(--cs-surface);
}

.entity-card,
.service-tree,
.level-card,
.payment-card,
.profile-block {
  border: 1px solid var(--cs-line);
  border-radius: 16px;
  padding: 14px;
  display: grid;
  gap: 12px;
  background: var(--cs-card);
}
.entity-card__head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 10px;
}
.profile-block__head,
.payment-card__head {
  display: grid;
  grid-auto-flow: row;
  gap: 10px;
  align-content: start;
}
.entity-card__head strong,
.profile-block__head strong,
.payment-card__head strong {
  display: block;
  font-size: 1rem;
  font-weight: 700;
  line-height: 1.35;
  color: var(--cs-ink);
}
.entity-card__head small,
.profile-block__head small,
.payment-card__head small,
.empty-hint {
  display: block;
  color: var(--cs-muted);
  font-size: 0.84rem;
  font-weight: 400;
  line-height: 1.6;
  margin: 0;
}
.payment-card__head {
  padding-bottom: 12px;
  border-bottom: 1px solid var(--cs-line);
  margin-bottom: 4px;
}
.entity-grid {
  display: grid;
  grid-template-columns: 1.4fr 0.8fr;
  gap: 10px;
}
.entity-grid--3 { grid-template-columns: 1.2fr 0.7fr 0.9fr; }
.chip-row { display: flex; flex-wrap: wrap; gap: 6px; }
.chip {
  border: 1px solid var(--cs-line);
  border-radius: 999px;
  padding: 5px 11px;
  font-size: 12px;
  cursor: pointer;
  background: transparent;
  user-select: none;
}
.chip.on {
  background: var(--cs-soft);
  border-color: color-mix(in srgb, var(--cs-accent) 40%, transparent);
  color: var(--cs-accent);
}
.suggest-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 8px;
}
.suggest-item {
  display: flex !important;
  align-items: center;
  gap: 8px;
  border: 1px solid var(--cs-line);
  border-radius: 12px;
  padding: 11px 12px;
  background: var(--cs-card);
}
.suggest-item.on {
  border-color: var(--cs-accent);
  background: var(--cs-soft);
}
.custom-row, .payment-row {
  display: flex;
  gap: 8px;
  align-items: end;
}
.custom-row input, .grow { flex: 1; }
.btn-delete,
.btn-soft,
.add-row,
.btn-ghost,
.btn-primary {
  border-radius: 12px;
  border: 1px solid var(--cs-line);
  background: var(--cs-card);
  padding: 10px 14px;
  cursor: pointer;
  font: inherit;
  color: inherit;
}
.btn-delete {
  border: none;
  background: transparent;
  color: var(--cs-danger);
  padding: 6px 8px;
  font-size: 0.85rem;
  font-weight: 600;
  align-self: end;
  min-height: 42px;
}
.btn-delete:hover { background: var(--cs-danger-soft); }
.btn-delete:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-soft {
  background: var(--cs-soft);
  border-color: color-mix(in srgb, var(--cs-accent) 28%, transparent);
  color: var(--cs-accent);
}
.add-row {
  justify-self: start;
  border-style: dashed;
  color: var(--cs-accent);
  background: var(--cs-surface);
}
.btn-ghost {
  background: transparent;
  color: var(--cs-ink);
}
.btn-ghost:hover { background: var(--cs-surface); }
.btn-primary {
  background: linear-gradient(135deg, var(--cs-accent), var(--cs-accent-2));
  color: #fff;
  border: none;
  box-shadow: 0 10px 22px color-mix(in srgb, var(--cs-accent) 28%, transparent);
}
.btn-primary:disabled, .btn-ghost:disabled { opacity: 0.5; cursor: not-allowed; box-shadow: none; }

.profile-step { gap: 16px; }
.profile-toggles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 8px;
}
.profile-toggle {
  display: flex !important;
  flex-direction: row;
  align-items: center;
  gap: 10px;
  margin: 0;
  padding: 11px 12px;
  border-radius: 12px;
  border: 1px solid var(--cs-line);
  background: var(--cs-surface);
  color: var(--cs-ink);
  cursor: pointer;
}
.profile-toggle.on {
  border-color: color-mix(in srgb, var(--cs-accent) 45%, transparent);
  background: var(--cs-soft);
}
.profile-toggle input { width: 16px; height: 16px; margin: 0; flex: 0 0 auto; accent-color: var(--cs-accent); }
.profile-toggle span { font-size: 0.9rem; line-height: 1.3; color: var(--cs-ink); }
.required-list { display: grid; gap: 8px; }
.required-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 12px;
  align-items: center;
  padding: 10px 12px;
  border-radius: 12px;
  border: 1px solid var(--cs-line);
  background: var(--cs-surface);
  color: var(--cs-ink);
}
.required-seg {
  display: inline-flex;
  border: 1px solid var(--cs-line);
  border-radius: 999px;
  overflow: hidden;
  background: var(--cs-input);
}
.required-seg button {
  border: 0;
  background: transparent;
  color: var(--cs-muted);
  padding: 7px 12px;
  font: inherit;
  font-size: 0.82rem;
  cursor: pointer;
}
.required-seg button.active {
  background: var(--cs-accent);
  color: #fff;
}
.clinic-setup.dark .required-seg button.active {
  color: #042f2e;
}

.level-cards,
.payment-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 12px;
}
.level-card.silver { border-top: 3px solid #94a3b8; }
.level-card.blue { border-top: 3px solid #2563eb; }
.level-card.gold { border-top: 3px solid #ca8a04; }
.switch-row {
  display: flex !important;
  align-items: center;
  gap: 10px;
}
.logo-upload__row {
  display: flex;
  gap: 12px;
  align-items: center;
}
.logo-upload img {
  width: 72px;
  height: 72px;
  object-fit: contain;
  border-radius: 12px;
  background: var(--cs-input);
  border: 1px solid var(--cs-line);
}
.service-tree ul { margin: 0; padding: 0 18px; color: var(--cs-muted); font-size: 0.88rem; }
.service-tree small { display: block; margin-top: 2px; }
.switch-row input { accent-color: var(--cs-accent); }
.day-row input[type="checkbox"],
.suggest-item input { accent-color: var(--cs-accent); }

.clinic-setup__body::-webkit-scrollbar { width: 10px; }
.clinic-setup__body::-webkit-scrollbar-thumb {
  background: color-mix(in srgb, var(--cs-muted) 45%, transparent);
  border-radius: 999px;
}
.clinic-setup__body::-webkit-scrollbar-track { background: transparent; }

.clinic-setup__footer {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding-top: 10px;
  border-top: 1px solid var(--cs-line);
}
.clinic-setup__footer-actions { display: flex; gap: 8px; }
.clinic-setup__error { color: var(--cs-danger); margin: 0; }
.clinic-setup__message { color: var(--cs-accent); margin: 0; }
.clinic-setup.dark .level-card.blue { border-top-color: #60a5fa; }
.clinic-setup.dark .level-card.gold { border-top-color: #fbbf24; }
.clinic-setup.dark .theme-picker button.active {
  box-shadow: inset 0 0 0 1px var(--cs-accent), 0 10px 24px rgba(45, 212, 191, 0.12);
}

@media (max-width: 760px) {
  .clinic-setup { padding: 12px; }
  .clinic-setup__header { flex-direction: column; }
  .theme-picker,
  .entity-grid,
  .entity-grid--3,
  .payment-grid { grid-template-columns: 1fr; }
  .day-row { grid-template-columns: 18px 1fr; }
  .day-row input[type="time"] { grid-column: 1 / -1; }
  .required-row { grid-template-columns: 1fr; }
  .payment-row { align-items: stretch; flex-direction: column; }
  .btn-delete { align-self: start; min-height: auto; }
}
</style>
