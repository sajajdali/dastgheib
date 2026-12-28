<template>
  <div class="settings-page">

    <div class="top-tabs">
      <button
        v-if="canViewSettings && can('settings.internal.view')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'internal' }"
        @click="toggleSection('internal')"
      >
        تنظیمات داخلی
      </button>

      <button
        v-if="false"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'access' }"
        @click="toggleSection('access')"
      >
        دسترسی ها
      </button>
      <button
        v-if="canViewSettings && can('settings.sms.view')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'sms' }"
        @click="toggleSection('sms')"
      >
        پیامک
      </button>

      <button
        v-if="canViewSettings && can('settings.payment.view')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'payments' }"
        @click="toggleSection('payments')"
      >
        پرداخت
      </button>

      <button
        v-if="canViewSettings && can('settings.satisfaction.view') && featureEnabled('satisfaction')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'satisfaction' }"
        @click="toggleSection('satisfaction')"
      >
        رضایت‌مندی
      </button>

      <button
        v-if="canViewSettings && can('settings.voip.view')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'voip' }"
        @click="toggleSection('voip')"
      >
        ارتباط با VoIP
      </button>

      <button
        v-if="canViewSettings && can('roles.view')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'roles' }"
        @click="toggleSection('roles')"
      >
        نقش‌ها
      </button>

      <button
        v-if="canViewSettings && can('settings.storage.view')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'storage' }"
        @click="toggleSection('storage')"
      >
        فضای ذخیره‌سازی
      </button>

      <button
        v-if="canViewResources"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'resources' }"
        @click="toggleSection('resources')"
      >
        منابع
      </button>

      <button
        v-if="canOpenTab('ai_usage')"
        type="button"
        class="tab-btn"
        :class="{ active: activeSection === 'ai_usage' }"
        @click="toggleSection('ai_usage')"
      >
        مصرف هوش مصنوعی
      </button>
    </div>

    <div v-if="canViewSettings && can('settings.internal.view') && activeSection === 'internal'" class="content-wrapper">
      <div v-if="(featureEnabled('patients')) && canViewInternal('profile')" class="accordion">
        <div class="accordion-header" @click="toggleAccordion('profile')">
          پرونده
        </div>

        <div v-if="openAccordion === 'profile'" class="accordion-body" v-lock-controls="!canEditInternal('profile')">
          <div class="compact-checks">
            <div class="profile-optional-fields">
              <strong class="profile-setting-group-title">فیلدهای قابل نمایش در پرونده</strong>
              <div class="profile-optional-fields-grid">
                <label><input type="checkbox" v-model="profileFields.city" /> <span>شهر</span></label>
                <label><input type="checkbox" v-model="profileFields.national_id" /> <span>کد ملی</span></label>
                <label><input type="checkbox" v-model="profileFields.foreign_national_code" /> <span>کد اتباع</span></label>
                <label><input type="checkbox" v-model="profileFields.marriage_date" /> <span>تاریخ ازدواج</span></label>
                <label><input type="checkbox" v-model="profileFields.marital_status" /> <span>وضعیت تأهل</span></label>
                <label><input type="checkbox" v-model="profileFields.education" /> <span>تحصیلات</span></label>
                <label><input type="checkbox" v-model="profileFields.father_name" /> <span>نام پدر</span></label>
                <label><input type="checkbox" v-model="profileFields.second_phone" /> <span>شماره تماس دوم</span></label>
                <label><input type="checkbox" v-model="profileFields.address" /> <span>آدرس</span></label>
                <label><input type="checkbox" v-model="profileFields.weight" /> <span>وزن</span></label>
              </div>
            </div>
            <label class="lead-phone-privacy-setting" :class="{ active: patientFileLandingSuggestEnabled }">
              <input type="checkbox" v-model="patientFileLandingSuggestEnabled" />
              <span class="lead-phone-privacy-copy">
                <strong>پیشنهاد ارسال لینک تشکیل پرونده پس از «آمد»</strong>
                <small>با فعال بودن، وقتی پرونده کامل نیست پس از انتخاب وضعیت «آمد» مودال پیشنهاد ارسال لینک نمایش داده می‌شود.</small>
              </span>
            </label>
            <details class="landing-fields-settings">
              <summary>
                <strong>فرم پیامکی بیمار</strong>
                <small>کدام فیلدها در لینک تکمیل پرونده برای بیمار دیده شوند</small>
              </summary>
              <div class="landing-fields-grid">
                <label v-for="field in landingFieldOptions" :key="field.key">
                  <input type="checkbox" v-model="patientFileLandingFields[field.key]" />
                  <span>{{ field.label }}</span>
                </label>
              </div>
            </details>
            <section class="education-options-settings">
              <header>
                <span><strong>گزینه‌های تحصیلات</strong><small>این موارد در فرم تشکیل و ویرایش پرونده قابل انتخاب هستند.</small></span>
                <button type="button" @click="addEducationOption">+ افزودن گزینه</button>
              </header>
              <div class="education-options-list">
                <label v-for="(option, index) in educationOptions" :key="index">
                  <input v-model.trim="educationOptions[index]" class="green-input" type="text" maxlength="100" :placeholder="`گزینه ${index + 1}`" />
                  <button type="button" title="حذف گزینه" :disabled="educationOptions.length === 1" @click="removeEducationOption(index)">×</button>
                </label>
              </div>
            </section>
            <label class="lead-phone-privacy-setting" :class="{ active: followupConsultantPhoneRestricted }">
              <input type="checkbox" v-model="followupConsultantPhoneRestricted" />
              <span class="lead-phone-privacy-copy"><strong>محدودیت نمایش شماره لید</strong><small>شماره تماس فقط برای مشاور انتخاب‌شده نمایش داده شود.</small></span>
            </label>
            <label class="file-number-lock-setting" :class="{ active: appointmentFileNumberLocked }">
              <input type="checkbox" :checked="appointmentFileNumberLocked" @change="handleAppointmentFileNumberLockChange" />
              <span class="file-number-lock-switch" aria-hidden="true"><i></i></span>
              <span class="file-number-lock-setting-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
              </span>
              <span class="file-number-lock-setting-copy">
                <strong>قفل شماره پرونده در تشکیل و ویرایش پرونده</strong>
                <small>در حالت فعال، شماره خودکار است و در ویرایش قابل تغییر نیست.</small>
              </span>
            </label>
          </div>
          <div class="required-fields-settings">
            <div class="required-fields-head"><strong>اجباری یا اختیاری بودن اطلاعات تشکیل پرونده</strong><small>فیلد اجباری بدون تکمیل قابل ثبت نیست.</small></div>
            <label v-for="field in visiblePatientFieldOptions" :key="field.key">
              <span>{{ field.label }}</span>
              <select v-model="patientRequiredFields[field.key]">
                <option :value="false">اختیاری</option><option :value="true">اجباری</option>
              </select>
            </label>
            <small v-if="!visiblePatientFieldOptions.length" class="required-fields-empty">ابتدا حداقل یک فیلد را در فهرست بالا فعال کنید.</small>
          </div>
        </div>
      </div>

      <div v-if="canViewInternal('company')" class="accordion">
        <div class="accordion-header" @click="toggleAccordion('company')">
          اطلاعات مجموعه
        </div>

        <div v-if="openAccordion === 'company'" class="accordion-body" v-lock-controls="!canEditInternal('company')">
          <input v-model="company.name" class="green-input" type="text" placeholder="نام مجموعه" />
          <input v-model.trim="company.address" class="green-input" type="text" maxlength="500" placeholder="آدرس مرکز" />
          <input v-model.trim="company.instagram_url" class="green-input" type="url" maxlength="2000" dir="ltr" placeholder="لینک اینستاگرام" />
          <input v-model.trim="company.phone" class="green-input" type="text" maxlength="100" dir="ltr" placeholder="شماره تماس مرکز" />
          <section class="clinic-location-picker">
            <header><strong>موقعیت مرکز</strong><small>برای ثبت موقعیت، روی نقشه کلیک کنید.</small></header>
            <div ref="clinicMapElement" class="clinic-location-map" aria-label="نقشه انتخاب موقعیت مرکز"></div>
            <div v-if="company.latitude !== null && company.longitude !== null" class="clinic-location-result">
              <span dir="ltr">{{ Number(company.latitude).toFixed(6) }}, {{ Number(company.longitude).toFixed(6) }}</span>
              <a :href="company.location_url" target="_blank" rel="noopener">مشاهده در نقشه</a>
              <button type="button" @click="clearClinicLocation">حذف موقعیت</button>
            </div>
          </section>

          <div class="upload-box">
            <label>آپلود لوگو</label>
            <input class="green-input" type="file" @change="handleLogoUpload" />
            <small v-if="company.logoUrl" style="direction: ltr;">{{ company.logoUrl }}</small>
          </div>

          <textarea v-model="company.about" class="green-input" placeholder="درباره مجموعه"></textarea>

          <section v-if="canReopenClinicSetup" class="clinic-setup-reopen-card">
            <div class="clinic-setup-reopen-copy">
              <strong>تنظیمات اولیه مجموعه</strong>
              <small>ویزارد راه‌اندازی اولیه را برای تکمیل یا بازبینی مراحل دوباره باز کنید.</small>
            </div>
            <button
              type="button"
              class="clinic-setup-reopen-btn"
              @click="openClinicSetupWizard"
            >
              باز کردن ویزارد راه‌اندازی
            </button>
          </section>
        </div>
      </div>

      <div v-if="canViewInternal('birthday_sms')" class="accordion birthday-automation-accordion">
        <div class="accordion-header" @click="toggleAccordion('birthdaySmsAutomation')">
          پیامک تبریک تولد
        </div>

        <div v-if="openAccordion === 'birthdaySmsAutomation'" class="accordion-body birthday-automation-body" v-lock-controls="!canEditInternal('birthday_sms')">
          <section class="birthday-automation-card">
            <header class="birthday-automation-head">
              <span class="birthday-automation-icon" aria-hidden="true">✦</span>
              <div class="birthday-automation-intro">
                <strong>تبریک تولد خودکار</strong>
                <small>برای هر بیمار، سالی یک پیامک در ساعت ۹ صبح و بر اساس تاریخ تولد شمسی ارسال می‌شود.</small>
              </div>
              <label class="birthday-automation-switch">
                <input v-model="birthdaySmsAutomation.enabled" type="checkbox" @change="handleBirthdayAutomationToggle">
                <span class="birthday-switch-track" aria-hidden="true"></span>
                <span class="birthday-switch-label">{{ birthdaySmsAutomation.enabled ? 'فعال' : 'غیرفعال' }}</span>
              </label>
            </header>

            <div v-if="!birthdaySmsTemplateReady" class="birthday-template-warning">
              <span>!</span>
              <p><strong>ابتدا الگوی پیامک را فعال کنید.</strong><small>در بخش «پیامک»، الگوی تبریک تولد را فعال و نام الگوی SHSMS را وارد کنید.</small></p>
              <button type="button" @click="activeSection = 'sms'">رفتن به تنظیمات پیامک</button>
            </div>
            <div v-else class="birthday-template-ready">
              <span aria-hidden="true">✓</span>
              <span>الگوی پیامک آماده است <b dir="ltr">{{ smsSettings.birthday.content }}</b></span>
            </div>

            <fieldset :disabled="!birthdaySmsAutomation.enabled">
              <legend>زمان ارسال پیامک</legend>
              <div class="birthday-timing-options">
                <label :class="{ selected: birthdaySmsAutomation.timing === 'same_day' }">
                  <input v-model="birthdaySmsAutomation.timing" type="radio" value="same_day">
                  <span><strong>همان روز تولد</strong><small>ساعت ۹ صبح روز تولد</small></span>
                </label>
                <label :class="{ selected: birthdaySmsAutomation.timing === 'days_before' }">
                  <input v-model="birthdaySmsAutomation.timing" type="radio" value="days_before">
                  <span><strong>چند روز قبل از تولد</strong><small>ارسال زودتر برای یادآوری</small></span>
                </label>
              </div>
            </fieldset>

            <label v-if="birthdaySmsAutomation.enabled && birthdaySmsAutomation.timing === 'days_before'" class="birthday-days-before">
              <span><strong>فاصله تا روز تولد</strong><small>از ۱ تا ۳۰ روز قبل قابل تنظیم است.</small></span>
              <div><input v-model.number="birthdaySmsAutomation.days_before" type="number" min="1" max="30" aria-label="تعداد روز قبل از تولد"><b>روز قبل</b></div>
            </label>
          </section>
        </div>
      </div>

      <div v-if="canViewInternal('birthday_sms')" class="accordion">
        <div class="accordion-header" @click="toggleAccordion('noVisitSms')">
          پیامک عدم مراجعه
        </div>
        <div v-if="openAccordion === 'noVisitSms'" class="accordion-body">
          <NoVisitSmsSettings ref="noVisitSmsRef" :editable="canEditInternal('birthday_sms')" :clinic-name="company.name || ''" />
        </div>
      </div>

      <div v-if="(featureEnabled('patients')) && canViewInternal('wallet')" class="accordion wallet-settings-card">
        <div class="accordion-header" @click="toggleAccordion('customerWallet')">کیف پول مشتری</div>
        <div v-if="openAccordion === 'customerWallet'" class="accordion-body wallet-settings-body" v-lock-controls="!canEditInternal('wallet')">
          <header class="wallet-head">
            <div class="wallet-head-copy">
              <strong>فعال‌سازی پاداش معرفی</strong>
              <small>پاداش پس از انجام خدمت و تسویه کامل فرد معرفی‌شده به کیف پول معرف واریز می‌شود.</small>
            </div>
            <label class="wallet-switch">
              <input v-model="walletSettings.enabled" type="checkbox">
              <span class="wallet-switch-track" aria-hidden="true"></span>
              <span class="wallet-switch-label">{{ walletSettings.enabled ? 'فعال' : 'غیرفعال' }}</span>
            </label>
          </header>
          <div class="wallet-default-rule">
            <label>
              <span>نوع پاداش پیش‌فرض</span>
              <select v-model="walletSettings.default_type" class="wallet-control"><option value="percent">درصد از مبلغ دریافتی</option><option value="fixed">مبلغ ثابت</option></select>
            </label>
            <label>
              <span>{{ walletSettings.default_type === 'percent' ? 'درصد پاداش' : 'مبلغ ثابت (تومان)' }}</span>
              <input v-model.number="walletSettings.default_value" class="wallet-control" type="number" min="0" :max="walletSettings.default_type === 'percent' ? 100 : undefined">
            </label>
            <label>
              <span>مهلت استفاده</span>
              <span class="wallet-field">
                <input v-model.number="walletSettings.expiry_days" type="number" min="1" max="3650" aria-label="مهلت استفاده به روز">
                <em>روز</em>
              </span>
            </label>
          </div>
          <section class="wallet-service-rules">
            <header>
              <div><strong>قانون اختصاصی خدمات</strong><small>اگر خدمتی اینجا نباشد، قانون پیش‌فرض بالا اعمال می‌شود.</small></div>
              <button type="button" @click="addWalletServiceRule">+ افزودن خدمت</button>
            </header>
            <div v-for="(rule,index) in walletSettings.service_overrides" :key="`${rule.service_id}-${index}`" class="wallet-service-rule">
              <select v-model.number="rule.service_id" class="wallet-control" aria-label="خدمت" @change="syncWalletServiceName(rule)"><option :value="0" disabled>انتخاب خدمت</option><option v-for="service in walletServices" :key="service.id" :value="service.id">{{ service.name }}</option></select>
              <select v-model="rule.type" class="wallet-control" aria-label="نوع پاداش خدمت"><option value="percent">درصدی</option><option value="fixed">مبلغ ثابت</option></select>
              <input v-model.number="rule.value" class="wallet-control" type="number" min="0" placeholder="مقدار" aria-label="مقدار پاداش خدمت">
              <button type="button" class="wallet-rule-remove" title="حذف قانون" aria-label="حذف قانون" @click="walletSettings.service_overrides.splice(index,1)">×</button>
            </div>
          </section>
          <section class="wallet-sms-row" aria-label="پیامک واریز پاداش">
            <div class="wallet-head-copy">
              <strong>ارسال پیامک واریز پاداش</strong>
              <small>{{ walletSettings.sms_template_name ? `نام الگو: ${walletSettings.sms_template_name}` : 'نام الگو در تنظیمات پیامک وارد می‌شود.' }}</small>
            </div>
            <label class="wallet-switch">
              <input v-model="walletSettings.sms_enabled" type="checkbox">
              <span class="wallet-switch-track" aria-hidden="true"></span>
              <span class="wallet-switch-label">{{ walletSettings.sms_enabled ? 'فعال' : 'غیرفعال' }}</span>
            </label>
            <button type="button" class="wallet-sms-edit" @click="openWalletSmsSettings">تنظیم نام الگو</button>
          </section>
        </div>
      </div>

      <div v-if="(featureEnabled('booking')) && canViewInternal('schedule')" class="accordion">
        <div class="accordion-header" @click="toggleAccordion('clinicSchedule')">
          برنامه نوبت‌دهی
        </div>

        <div v-if="openAccordion === 'clinicSchedule'" class="accordion-body" v-lock-controls="!canEditInternal('schedule')">
          <label class="schedule-interval-field">
            فاصله هر نوبت
            <input v-model.number="clinicSchedule.interval_minutes" class="green-input" type="number" min="1" step="1" />
          </label>

          <div class="compact-checks" style="margin-bottom:12px;">
            <label><input type="checkbox" v-model="appointmentColumns.best_staff" /> <span>نمایش بهترین پرسنل ماه</span></label>
          </div>

          <p class="schedule-days-hint">فعال یا غیرفعال کردن روز فقط از همین‌جا روی نوبت‌دهی آینده اثر می‌گذارد. نوبت‌های ثبت‌شده (گذشته و آینده) حذف نمی‌شوند؛ برای روز غیرفعال فقط نوبت جدید بسته می‌شود.</p>
          <div class="schedule-days-grid">
            <label
              v-for="day in clinicWeekDays"
              :key="day.key"
              class="schedule-day-row"
            >
              <span class="schedule-day-active">
                <input v-model="clinicSchedule.active_days" type="checkbox" :value="day.key" />
                {{ day.label }}
              </span>
              <input v-model="clinicSchedule.day_times[day.key].start" type="time" class="green-input" />
              <input v-model="clinicSchedule.day_times[day.key].end" type="time" class="green-input" />
            </label>
          </div>
        </div>
      </div>

      <div v-if="canViewInternal('users')" class="accordion">
        <div class="accordion-header" @click="toggleAccordion('password')">
           تعریف کاربر
        </div>

        <div v-if="openAccordion === 'password'" class="accordion-body" v-lock-controls="!canEditInternal('users')">
          <p class="settings-users-architecture-note">
            اینجا فقط حساب‌های ورود به سامانه تعریف می‌شوند. فهرست پزشک و پرسنل/منشی (برای نوبت و پورسانت) در تب منابع است و موجودیت جداگانه‌ای دارد؛ پس از ساخت کاربر می‌توانید همان حساب را در منابع به ردیف پزشک یا پرسنل وصل کنید.
          </p>
          <div v-for="(item, index) in passwords" :key="item.id || index" class="user-definition-card">
            <div class="user-definition-head">
              <div class="user-photo-row">
                <label class="settings-user-avatar" :class="{ locked: item.is_project_owner }">
                  <img v-if="userAvatar(item)" :src="userAvatar(item)" alt="" />
                  <span v-else>{{ userInitial(item) }}</span>
                  <input type="file" accept="image/*" :disabled="item.is_project_owner" @change="uploadUserPhoto(item, index, $event)" />
                </label>
                <span>عکس کاربر</span>
              </div>
              <button
                type="button"
                class="user-delete-btn"
                :disabled="deletingUserId === item.id || isCurrentUserRow(item) || item.is_project_owner"
                :title="item.is_project_owner ? 'حذف مالک پروژه مجاز نیست' : (isCurrentUserRow(item) ? 'حذف حساب کاربری خودتان مجاز نیست' : 'حذف کاربر')"
                @click="deletePasswordUser(item, index)"
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M4 7h16" />
                  <path d="M9 7V5h6v2" />
                  <path d="M7 7l1 13h8l1-13" />
                  <path d="M10 11v5M14 11v5" />
                </svg>
              </button>
            </div>
            <span v-if="item.is_project_owner" class="project-owner-badge">مالک پروژه</span>
            <div class="user-two-line-form">
              <input class="green-input" type="text" placeholder="نام کاربر" v-model="item.user" :disabled="item.is_project_owner" />
              <input class="green-input" type="text" placeholder="نام مستعار" v-model="item.nickname" :disabled="item.is_project_owner" />
              <input class="green-input" type="text" placeholder="شماره موبایل" v-model="item.mobile" :disabled="item.is_project_owner" />
              <div class="user-control-column">
                <div class="gender-icon-picker" aria-label="انتخاب جنسیت">
                  <button
                    v-for="option in genderOptions"
                    :key="option.value"
                    type="button"
                    :class="{ active: item.gender === option.value }"
                    :title="option.label"
                    :disabled="item.is_project_owner"
                    @click="item.gender = item.gender === option.value ? '' : option.value"
                  >
                    <svg v-if="option.value === 'female'" viewBox="0 0 24 24" aria-hidden="true">
                      <circle cx="12" cy="8" r="4.2" />
                      <path d="M12 12.2v7.3" />
                      <path d="M8.7 16.5h6.6" />
                    </svg>
                    <svg v-else viewBox="0 0 24 24" aria-hidden="true">
                      <circle cx="9" cy="15" r="4.2" />
                      <path d="M12 12 19 5" />
                      <path d="M14.6 5H19v4.4" />
                    </svg>
                  </button>
                </div>
                <button
                  v-if="item.id"
                  type="button"
                  class="access-lock-btn"
                  :class="{ active: item.access_blocked }"
                  :disabled="isCurrentUserRow(item) || item.is_project_owner"
                  :title="item.access_blocked ? 'باز کردن دسترسی' : 'بستن دسترسی'"
                  @click="toggleAccessBlocked(item)"
                >
                  <svg v-if="item.access_blocked" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="5" y="10" width="14" height="10" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                    <path d="M12 14v2" />
                  </svg>
                  <svg v-else viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="5" y="10" width="14" height="10" rx="2" />
                    <path d="M8 10V7a4 4 0 0 1 7-2.65" />
                    <path d="M12 14v2" />
                  </svg>
                </button>
              </div>
              <label class="custom-password-toggle">
                <input v-model="item.custom_password" type="checkbox" @change="!item.custom_password && (item.pass = '')" />
                <span>{{ item.id ? 'تغییر کلمه عبور' : 'تعیین کلمه عبور' }}</span>
              </label>
              <div v-if="item.custom_password" class="password-eye-field">
                <input
                  class="green-input"
                  :type="item.showPassword ? 'text' : 'password'"
                  placeholder="رمز عبور"
                  v-model="item.pass"
                />
                <button type="button" :title="item.showPassword ? 'مخفی کردن رمز' : 'نمایش رمز'" @click="item.showPassword = !item.showPassword">
                  <svg v-if="!item.showPassword" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M2.25 12s3.5-6.25 9.75-6.25S21.75 12 21.75 12 18.25 18.25 12 18.25 2.25 12 2.25 12Z" />
                    <circle cx="12" cy="12" r="3" />
                  </svg>
                  <svg v-else viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M3 3l18 18" />
                    <path d="M10.6 5.9A9.7 9.7 0 0 1 12 5.75c6.25 0 9.75 6.25 9.75 6.25a17.6 17.6 0 0 1-3.08 3.86" />
                    <path d="M6.2 6.72C3.69 8.58 2.25 12 2.25 12S5.75 18.25 12 18.25c1.72 0 3.22-.47 4.48-1.13" />
                    <path d="M9.88 9.88A3 3 0 0 0 14.12 14.12" />
                  </svg>
                </button>
              </div>
              <label class="personal-report-toggle" title="دسترسی این کاربر به گزارش شخصی و اطلاعات مالی خودش">
                <input v-model="item.can_view_personal_report" type="checkbox" />
                <span>دسترسی به گزارش شخصی</span>
              </label>
            </div>

            <div class="user-role-title">نقش‌های کاربر</div>
            <div class="user-role-picker">
              <label v-for="role in roles" :key="role.id">
                <input v-model="item.role_ids" type="checkbox" :value="role.id" :disabled="item.is_project_owner" />
                <span>{{ role.name }}</span>
              </label>
              <small v-if="!roles.length">ابتدا از منوی نقش‌ها، یک نقش تعریف کنید.</small>
            </div>
          </div>

          <div class="btn-group">
            <button class="add-btn" @click="addPassword">+</button>
            <button class="remove-btn" @click="removePassword">-</button>
          </div>
        </div>
      </div>

      <div v-if="(featureEnabled('patients')) && canViewInternal('customer_levels')" class="accordion customer-level-settings">
        <div class="accordion-header" @click="toggleAccordion('customerLevels')">دسته‌بندی خودکار مشتری‌ها</div>
        <div v-if="openAccordion === 'customerLevels'" class="accordion-body" v-lock-controls="!canEditInternal('customer_levels')">
          <p class="level-settings-help">برای هر سطح، فقط معیارهایی را که می‌خواهید در محاسبه لحاظ شوند باز کنید؛ معیار بسته در محاسبه اثری ندارد. سطح‌ها از طلایی به آبی بررسی می‌شوند و رسیدن به یکی از معیارهای باز کافی است.</p>
          <div class="level-settings-columns">
            <section v-for="level in customerLevelColumns" :key="level.key" :class="['level-settings-card', level.key]">
              <h4>{{ level.label }}</h4>
              <p v-if="level.key === 'silver'" class="level-settings-help">سطح پیش‌فرض: هر مشتری‌ای که به معیارهای آبی یا طلایی نرسد، نقره‌ای است.</p>
              <template v-else>
              <div v-for="criterion in customerLevelCriteriaFields" :key="criterion.key" class="level-criterion">
                <button type="button" class="level-criterion-toggle" :class="{ active: customerLevelCriteria[level.key][criterion.key] }" @click="toggleCustomerLevelCriterion(level.key, criterion.key)">
                  <span>{{ criterion.toggle }}</span>
                  <b>{{ customerLevelCriteria[level.key][criterion.key] ? 'بستن' : 'تعیین' }}</b>
                </button>
                <label v-if="customerLevelCriteria[level.key][criterion.key]" class="level-criterion-input">
                  <span>
                    {{ criterion.label }}
                    <small v-if="criterion.type === 'amount'">تومان</small>
                    <em>در {{ customerLevels[`${level.key}_visit_period_months`].toLocaleString("fa-IR") }} ماه</em>
                  </span>
                  <input
                    v-if="criterion.type === 'amount'"
                    :value="customerLevels[`${level.key}_${criterion.setting}`] ? formatThousands(customerLevels[`${level.key}_${criterion.setting}`]) : ''"
                    class="green-input"
                    type="text"
                    inputmode="numeric"
                    dir="ltr"
                    placeholder="مبلغ را به تومان وارد کنید"
                    @input="setCustomerLevelAmount(`${level.key}_${criterion.setting}`, $event.target.value)"
                  >
                  <input v-else v-model.number="customerLevels[`${level.key}_${criterion.setting}`]" class="green-input" type="number" min="0" placeholder="تعداد را وارد کنید">
                </label>
              </div>
              <div class="level-period-control">
                <span>بازه پرداخت {{ customerLevels[`${level.key}_visit_period_months`].toLocaleString("fa-IR") }} ماه می‌باشد</span>
                <button type="button" @click="customerLevelPeriodModal = level.key">تغییر</button>
              </div>
              </template>
            </section>
          </div>
          <div v-if="customerLevelPeriodModal" class="level-period-modal-backdrop" @click.self="customerLevelPeriodModal = null">
            <section class="level-period-modal" role="dialog" aria-modal="true" aria-label="تغییر بازه پرداخت">
              <h4>تغییر بازه پرداخت</h4>
              <p>بازه محاسبهٔ پرداخت و مراجعه را انتخاب کنید.</p>
              <select v-model.number="customerLevels[`${customerLevelPeriodModal}_visit_period_months`]" class="green-input">
                <option v-for="month in customerLevelMonthOptions" :key="month" :value="month">{{ month.toLocaleString("fa-IR") }} ماه</option>
              </select>
              <div>
                <button type="button" class="level-period-cancel" @click="customerLevelPeriodModal = null">انصراف</button>
                <button type="button" class="level-period-save" @click="customerLevelPeriodModal = null">تأیید</button>
              </div>
            </section>
          </div>
        </div>
      </div>
      <button v-if="canEditAnyInternal" class="save-all-btn" @click="saveAllInternalSettings">ذخیره تنظیمات داخلی</button>

    </div>

    <div v-if="canViewSettings && can('settings.payment.view') && activeSection === 'payments'" v-lock-controls="!can('settings.payment.edit')" class="payment-settings-wrapper">
      <header class="payment-settings-head">
        <div>
          <span class="section-eyebrow">تنظیمات مالی مجموعه</span>
          <h2>روش‌های پرداخت و حساب‌های واریز</h2>
          <p>گزینه‌هایی که هنگام ثبت پرداخت در بخش‌های مختلف سیستم نمایش داده می‌شوند را مدیریت کنید.</p>
        </div>
        <span class="payment-settings-status">ذخیره در تنظیمات مرکزی</span>
      </header>

      <div class="payment-settings-grid">
        <section class="payment-option-card">
          <header>
            <span class="payment-option-icon method">⌁</span>
            <div>
              <h3>روش‌های پرداخت</h3>
              <p>مانند کارتخوان، کارت‌به‌کارت یا پرداخت نقدی</p>
            </div>
          </header>

          <div class="payment-option-list">
            <div v-for="(row, index) in paymentMethodRows" :key="`method-${index}`" class="payment-option-row has-cash">
              <span>{{ (index + 1).toLocaleString('fa-IR') }}</span>
              <input v-model.trim="row.name" type="text" placeholder="نام روش پرداخت">
              <label class="payment-cash-toggle" :class="{ active: row.cash }" title="روش نقدی حساب واریز نمی‌خواهد و به حساب صندوق ثبت می‌شود">
                <input v-model="row.cash" type="checkbox">
                <span>نقدی</span>
              </label>
              <button
                type="button"
                title="حذف"
                :disabled="paymentMethodRows.length === 1"
                @click="removePaymentMethodRow(index)"
              >×</button>
            </div>
          </div>

          <button type="button" class="add-payment-option" @click="addPaymentMethodRow">
            + افزودن روش پرداخت
          </button>
        </section>

        <section class="payment-option-card">
          <header>
            <span class="payment-option-icon account">⌂</span>
            <div>
              <h3>حساب‌های واریز</h3>
              <p>حساب یا صندوق مقصد برای ثبت مبالغ دریافتی</p>
            </div>
          </header>

          <div class="payment-option-list">
            <div v-for="(row, index) in paymentAccountRows" :key="`account-${index}`" class="payment-option-row">
              <span>{{ (index + 1).toLocaleString('fa-IR') }}</span>
              <input v-model.trim="row.name" type="text" placeholder="نام حساب واریز">
              <button
                type="button"
                title="حذف"
                :disabled="paymentAccountRows.length === 1"
                @click="removePaymentAccountRow(index)"
              >×</button>
            </div>
          </div>

          <button type="button" class="add-payment-option" @click="addPaymentAccountRow">
            + افزودن حساب واریز
          </button>

          <label class="payment-cash-account">
            <b>حساب صندوق (پرداخت‌های نقدی)</b>
            <small>روش‌هایی که «نقدی» علامت خورده‌اند هنگام ثبت پرداخت، حساب نمی‌خواهند و مبلغشان در این حساب ثبت می‌شود.</small>
            <select v-model="paymentCashAccount">
              <option v-for="name in paymentCashAccountChoices" :key="`cash-account-${name}`" :value="name">{{ name }}</option>
            </select>
          </label>
        </section>

      </div>

      <div class="payment-settings-actions">
        <span v-if="paymentSaveMessage" :class="{ error: paymentSaveError }">{{ paymentSaveMessage }}</span>
        <button type="button" :disabled="savingPayments" @click="savePaymentOptions">
          {{ savingPayments ? 'در حال ذخیره...' : 'ذخیره تنظیمات پرداخت' }}
        </button>
      </div>
    </div>

    <div v-if="canViewSettings && can('settings.sms.view') && activeSection === 'sms'" v-lock-controls="!can('settings.sms.edit')" class="sms-settings-wrapper">
      <section class="sms-provider-card">
        <div class="sms-provider-head">
          <span class="sms-provider-head-icon" aria-hidden="true">✦</span>
          <div>
          <span class="section-eyebrow">سامانه ارسال</span>
          <h3>اتصال پیامک</h3>
          <p>سامانه‌ای را مشخص کنید که پیامک‌های مجموعه از طریق آن ارسال شوند.</p>
          </div>
        </div>

        <div class="sms-provider-grid">
          <label class="provider-field provider-choice-card">
            <span class="provider-field-title">سامانه پیامکی</span>
            <select v-model="smsSettings.provider">
              <option value="shsms">SHSMS</option>
            </select>
            <small><i></i> سامانه فعال فعلی: SHSMS</small>
          </label>

          <label v-if="!smsSettings.account_configured || smsSettings.editing_api_token" class="provider-field provider-token-card">
            <span class="provider-field-title">کلید API حساب SHSMS این کلینیک</span>
            <input v-model.trim="smsSettings.api_token" type="password" autocomplete="new-password" placeholder="کلید API را از پنل SHSMS کپی و اینجا وارد کنید">
            <small><i></i> {{ smsSettings.editing_api_token ? 'کلید جدید را وارد و تنظیمات پیامک را ذخیره کنید.' : 'این رمز عبور یا کد تأیید نیست؛ در پنل SHSMS، بخش API، کلید/توکن API حساب را کپی و اینجا وارد کنید.' }}</small>
          </label>

          <section v-else class="provider-field provider-token-card api-token-saved">
            <span class="provider-field-title">کلید API حساب SHSMS این کلینیک</span>
            <div class="api-token-saved-status"><span>✓</span><div><strong>کلید API ذخیره شده است</strong><small>برای امنیت، مقدار کلید نمایش داده نمی‌شود.</small></div></div>
            <button type="button" @click="smsSettings.editing_api_token = true">تغییر کلید API <span>←</span></button>
          </section>
        </div>

        <p class="sms-clinic-info-note"><b>اطلاعات پیامک:</b> آدرس، اینستاگرام، تلفن و لوکیشن از «تنظیمات داخلی ← اطلاعات مجموعه» خوانده می‌شود. پارامتر ۱ نیز نام بیمار است.</p>
      </section>

      <section class="sms-provider-card sms-provision-card" aria-label="تعریف خودکار قالب‌ها در SHSMS">
        <div class="sms-provision-head">
          <div>
            <span class="section-eyebrow">راه‌اندازی سریع</span>
            <h3>تعریف خودکار قالب‌ها در SHSMS</h3>
            <p>همهٔ قالب‌های پیش‌فرض با متن پیشنهادی در حساب SHSMS همین کلینیک ساخته و نامشان خودکار در این صفحه ذخیره می‌شود. قالب‌هایی که از قبل وجود دارند دوباره ساخته نمی‌شوند و نام‌های سفارشی شما تغییر نمی‌کنند.</p>
          </div>
          <div class="sms-provision-actions">
            <button type="button" class="sms-provision-btn" :disabled="provisioningSmsTemplates || !smsSettings.account_configured || !can('settings.sms.edit')" @click="provisionSmsTemplates">
              {{ provisioningSmsTemplates ? 'در حال تعریف قالب‌ها…' : 'تعریف خودکار قالب‌ها' }}
            </button>
            <button type="button" class="sms-provision-refresh" :disabled="loadingSmsTemplateStatus" @click="loadSmsTemplateStatus">{{ loadingSmsTemplateStatus ? 'در حال بررسی…' : 'بررسی وضعیت' }}</button>
          </div>
        </div>
        <p v-if="!smsSettings.account_configured" class="sms-provision-warning">ابتدا کلید API حساب SHSMS را ذخیره کنید.</p>
        <p v-else-if="smsTemplateStatusError" class="sms-provision-warning">{{ smsTemplateStatusError }}</p>
        <div v-if="smsTemplateStatus.length" class="sms-provision-summary">
          <span class="is-approved">{{ smsTemplateStatusCounts.approved }} تأییدشده</span>
          <span class="is-pending">{{ smsTemplateStatusCounts.pending }} در انتظار تأیید</span>
          <span v-if="smsTemplateStatusCounts.rejected" class="is-rejected">{{ smsTemplateStatusCounts.rejected }} ردشده</span>
          <span class="is-missing">{{ smsTemplateStatusCounts.missing }} تعریف‌نشده</span>
        </div>
        <ul v-if="smsTemplateStatus.length" class="sms-provision-list">
          <li v-for="row in smsTemplateStatus" :key="row.key" :class="{ 'is-rejected': row.status === 'rejected' }">
            <div><strong>{{ row.title }}</strong><small>{{ row.group }}</small></div>
            <code dir="ltr">{{ row.name || row.remote_name || '—' }}</code>
            <span class="sms-provision-badge" :class="`is-${smsTemplateStatusTone(row.status)}`">{{ smsTemplateStatusLabel(row.status) }}</span>
            <div v-if="canDefineSmsTemplate(row) && can('settings.sms.edit')" class="sms-provision-send">
              <small>این قالب هنوز در SHSMS نیست.</small>
              <button type="button" :disabled="resubmittingSmsKey === row.key" @click="defineSmsTemplate(row)">
                {{ resubmittingSmsKey === row.key ? 'در حال ارسال…' : 'ارسال به SHSMS' }}
              </button>
            </div>
            <div v-if="row.status === 'rejected'" class="sms-provision-reject">
              <p><b>دلیل رد در SHSMS:</b> <span>{{ row.review_note || 'دلیلی ثبت نشده است.' }}</span></p>
              <button v-if="can('settings.sms.edit')" type="button" :disabled="resubmittingSmsKey === row.key" @click="resubmitSmsTemplate(row)">
                {{ resubmittingSmsKey === row.key ? 'در حال ارسال…' : 'ویرایش و ارسال مجدد' }}
              </button>
            </div>
          </li>
        </ul>
      </section>


      <article id="referral-reward-sms" class="birthday-sms-card">
        <div>
          <span class="section-eyebrow">کیف پول مشتری</span>
          <h3>واریز پاداش معرف</h3>
          <p>متن پیام در پنل SHSMS تعریف می‌شود. اینجا فقط نام الگو و ترتیب پارامترها ثبت می‌شود.</p>
        </div>
        <label class="active-switch"><input v-model="walletSettings.sms_enabled" type="checkbox"><span>{{ walletSettings.sms_enabled ? 'فعال' : 'غیرفعال' }}</span></label>
        <label class="template-message-field">نام الگوی SHSMS<input v-model.trim="walletSettings.sms_template_name" type="text" maxlength="190" placeholder="مثلاً referral_reward" aria-label="نام الگوی SHSMS برای واریز پاداش معرف"><small>متن پیام را در پنل SHSMS تعریف کنید؛ اینجا فقط نام الگو وارد می‌شود.</small></label>
        <section class="sms-template-parameter-list" aria-label="ترتیب پارامترهای واریز پاداش معرف">
          <header><strong>ترتیب پارامترهای ارسالی به SHSMS</strong><small>این ترتیب باید دقیقاً در الگوی پیامکی شما تعریف شده باشد.</small></header>
          <ol>
            <li><b>پارامتر ۱</b><span>مبلغ واریزی</span></li>
            <li><b>پارامتر ۲</b><span>موجودی فعلی</span></li>
            <li><b>پارامتر ۳</b><span>تاریخ انقضا</span></li>
            <li><b>پارامتر ۴</b><span>نام کلینیک</span></li>
          </ol>
        </section>
        <button type="button" class="sms-sample-text-btn birthday-sample-text-btn" @click="openSmsTemplateText('referral_reward', 'واریز پاداش معرف')">متن پیشنهادی SHSMS</button>
      </article>

      <section class="sms-templates-section">
        <article class="lead-alert-sms-card" :class="{ 'is-inactive': !smsSettings.lead_alerts.enabled }">
          <div class="lead-alert-head">
            <div>
              <span class="section-eyebrow">گزارش‌های مدیریتی خودکار</span>
              <h3>ارسال پیامک سرنخ</h3>
              <p>هشدارهای مهم مجموعه را برای شماره‌های مشخص‌شده ارسال کنید.</p>
            </div>
            <label class="active-switch"><input v-model="smsSettings.lead_alerts.enabled" type="checkbox"><span>{{ smsSettings.lead_alerts.enabled ? 'فعال' : 'غیرفعال' }}</span></label>
          </div>

          <label class="lead-recipient-field">
            <span>شماره‌های دریافت‌کننده</span>
            <div>
              <input v-model.trim="leadRecipientDraft" type="tel" maxlength="11" placeholder="مثلاً 09121234567" @keyup.enter="addLeadRecipient">
              <button type="button" @click="addLeadRecipient">افزودن شماره</button>
            </div>
            <small>پیامک‌ها برای تمام شماره‌های این فهرست ارسال می‌شوند.</small>
          </label>
          <div v-if="smsSettings.lead_alerts.recipients.length" class="lead-recipient-list">
            <span v-for="(number, index) in smsSettings.lead_alerts.recipients" :key="number">{{ number }}<button type="button" @click="smsSettings.lead_alerts.recipients.splice(index, 1)">×</button></span>
          </div>

          <div class="lead-alert-options-head">
            <div><strong>کدام سرنخ‌ها پیامک شوند؟</strong><small>موارد موردنظر را انتخاب کنید.</small></div>
            <label class="select-all-leads">
              <input type="checkbox" :checked="allLeadAlertsSelected" @change="toggleAllLeadAlerts($event.target.checked)">
              <span>{{ allLeadAlertsSelected ? 'همه انتخاب شده' : 'انتخاب همه' }}</span>
            </label>
          </div>
          <div class="lead-alert-options">
            <article v-for="alert in leadAlertDefinitions" :key="alert.key" class="lead-alert-template-card" :class="{ active: smsSettings.lead_alerts[alert.key], 'is-inactive': !smsSettings.lead_alerts.enabled || !smsSettings.lead_alerts[alert.key] }">
              <label><input v-model="smsSettings.lead_alerts[alert.key]" type="checkbox"><span><b>{{ alert.title }}</b><small>{{ alert.description }}</small></span></label>
              <template v-if="smsSettings.lead_alerts[alert.key]">
                <input v-model.trim="smsSettings.lead_alerts[alert.templateKey]" type="text" :placeholder="`نام الگوی SHSMS برای ${alert.title}`">
                <button type="button" class="sms-sample-text-btn" @click="openSmsTemplateText(alert.key, alert.title)">متن پیشنهادی SHSMS</button>
                <ol><li v-for="(parameter, index) in alert.parameters" :key="parameter"><b>پارامتر {{ index + 1 }}</b><span>{{ parameter }}</span></li></ol>
              </template>
            </article>
          </div>
        </article>
        <article class="birthday-sms-card" :class="{ 'is-inactive': !smsSettings.birthday.enabled }">
          <div><span class="section-eyebrow">تعریف الگوی SHSMS</span><h3>پیامک تبریک تولد</h3><p>فعال‌سازی ارسال خودکار و انتخاب زمان آن از بخش «تنظیمات داخلی» انجام می‌شود.</p></div>
          <label class="active-switch"><input v-model="smsSettings.birthday.enabled" type="checkbox"><span>{{ smsSettings.birthday.enabled ? 'فعال' : 'غیرفعال' }}</span></label>
          <label class="template-message-field">نام الگوی SHSMS<input v-model.trim="smsSettings.birthday.content" type="text" maxlength="190" placeholder="مثلاً birthday_message"><small>متن پیام را در پنل SHSMS تعریف کنید؛ اینجا فقط نام الگو وارد می‌شود.</small></label>
          <section class="sms-template-parameter-list" aria-label="ترتیب پارامترهای الگوی تبریک تولد">
            <header><strong>ترتیب پارامترهای ارسالی به SHSMS</strong><small>این ترتیب باید دقیقاً در الگوی پیامکی شما تعریف شده باشد.</small></header>
            <ol>
              <li><b>پارامتر ۱</b><span>نام و نام خانوادگی بیمار</span></li>
              <li><b>پارامتر ۲</b><span>نام کوچک بیمار</span></li>
              <li><b>پارامتر ۳</b><span>شماره پرونده بیمار</span></li>
              <li><b>پارامتر ۴</b><span>تاریخ تولد ثبت‌شده</span></li>
              <li><b>پارامتر ۵</b><span>نام کلینیک</span></li>
              <li><b>پارامتر ۶</b><span>تاریخ روز ارسال پیامک</span></li>
            </ol>
          </section>
          <button type="button" class="sms-sample-text-btn birthday-sample-text-btn" @click="openSmsTemplateText('birthday', 'پیامک تبریک تولد')">متن پیشنهادی SHSMS</button>
        </article>
        <div class="sms-section-head">
          <div>
            <span class="section-eyebrow">سناریوهای ثابت ارسال</span>
            <h3>الگوهای پیامک</h3>
            <p>متن پیام در SHSMS تعریف می‌شود؛ اینجا فقط نام الگو، وضعیت و ترتیب پارامترهای واقعی را می‌بینید.</p>
          </div>
        </div>

        <div v-if="smsSettings.templates.length" class="template-list">
          <section v-for="group in smsTemplateGroups" :key="group.title" class="sms-template-group">
            <header><span>سناریوهای {{ group.title }}</span><small>{{ group.templates.length }} الگو</small></header>
            <p v-if="group.title === 'پیامک‌های پس از انجام درمان'" class="sms-template-group-note">برای هر پیامک، نام الگو را وارد و گزینهٔ «فعال» را روشن کنید؛ فقط گزینه‌های فعال در پنجرهٔ پایان نوبت نمایش داده می‌شوند.</p>
            <article v-for="template in group.templates" :key="template.id" class="template-card" :class="{ 'is-inactive': template.category !== 'appointment_reminder' && !template.active }">
            <div class="template-card-head">
              <strong>{{ template.title }}</strong>
              <span v-if="template.category === 'appointment_reminder'" class="active-switch always-on"><span>همیشه فعال</span></span>
              <label v-else class="active-switch">
                <input v-model="template.active" type="checkbox">
                <span>{{ template.active ? 'فعال' : 'غیرفعال' }}</span>
              </label>
            </div>
            <p v-if="template.category === 'appointment_reminder'" class="sms-template-group-note">یادآوری یک روز قبل ساعت ۱۰ صبح برای همه کلینیک‌ها ارسال می‌شود؛ فقط نام الگوی SHSMS را وارد کنید.</p>

            <label class="template-message-field">
              <input
                v-model.trim="template.content"
                type="text"
                maxlength="190"
                placeholder="مثلاً appointment_reminder"
                :aria-label="`نام الگوی SHSMS برای ${template.title}`"
              >
              <small>نام دقیق template تعریف‌شده در پنل SHSMS را وارد کنید.</small>
            </label>
            <button type="button" class="sms-sample-text-btn" @click="openSmsTemplateText(template.category, template.title)">
              {{ template.category === 'welcome' ? 'مشاهده و کپی متن پیشنهادی' : 'متن پیشنهادی SHSMS' }}
            </button>
            <section class="sms-template-parameter-list" :aria-label="`ترتیب پارامترهای ${template.title}`">
              <header><strong>ترتیب پارامترهای ارسالی</strong><small>این موارد به‌ترتیب به الگوی SHSMS فرستاده می‌شوند.</small></header>
              <ol>
                <li v-for="(parameter, index) in template.parameters" :key="parameter"><b>پارامتر {{ index + 1 }}</b><span>{{ parameter }}</span></li>
              </ol>
            </section>
            </article>
          </section>
        </div>

        <div v-else class="empty-templates">
          سناریوهای پیامک در حال آماده‌سازی هستند.
        </div>

        <button class="save-sms-btn" type="button" :disabled="savingSms" @click="saveSmsSettings">
          {{ savingSms ? 'در حال ذخیره...' : 'ذخیره تنظیمات پیامک' }}
        </button>
      </section>
    </div>

    <div v-if="canViewSettings && can('roles.view') && activeSection === 'roles'" class="roles-settings-wrapper">
      <Roles embedded :enabled-features="props.enabledFeatures" :can-edit="can('roles.manage')" />
    </div>

    <div v-if="canViewSettings && can('settings.satisfaction.view') && featureEnabled('satisfaction') && activeSection === 'satisfaction'" v-lock-controls="!can('settings.satisfaction.edit')" class="satisfaction-settings-wrapper">
      <header class="satisfaction-settings-head">
        <div>
          <span>فرم‌ساز رضایت‌مندی</span>
          <h2>صفحه رضایت مندی</h2>
          <p>سوال‌ها را بسازید، نوع پاسخ را مشخص کنید و پیش‌نمایش وسط‌چین فرم را همانجا ببینید.</p>
        </div>
        <button type="button" @click="addSatisfactionQuestion">افزودن سوال</button>
      </header>

      <section class="satisfaction-builder">
        <div class="satisfaction-question-list">
          <article class="satisfaction-copy-editor">
            <label class="satisfaction-title-field">تیتر اول صفحه نظرسنجی<input v-model.trim="satisfactionTitle" type="text" maxlength="150" placeholder="نظرسنجی کلینیک"></label>
            <label>متن شروع فرم<textarea v-model.trim="satisfactionIntroText" rows="4" placeholder="متنی که پیش از شروع سؤال‌ها نمایش داده می‌شود"></textarea></label>
            <label>متن پایان فرم<textarea v-model.trim="satisfactionCompletionText" rows="4" placeholder="متنی که پس از ثبت پاسخ نمایش داده می‌شود"></textarea></label>
          </article>
          <article
            v-for="(question, index) in satisfactionQuestions"
            :key="question.id"
            class="satisfaction-question-editor"
            :class="{ dragging: draggedSatisfactionIndex === index }"
            draggable="true"
            @dragstart="startSatisfactionDrag(index, $event)"
            @dragover.prevent
            @drop="dropSatisfactionQuestion(index)"
            @dragend="draggedSatisfactionIndex = null"
          >
            <div class="question-editor-head">
              <span class="drag-handle" title="جابجایی">☰</span>
              <strong>سوال {{ Number(index + 1).toLocaleString('fa-IR') }}</strong>
              <div class="question-actions">
                <button type="button" title="بالا" :disabled="index === 0" @click="moveSatisfactionQuestion(index, -1)">↑</button>
                <button type="button" title="پایین" :disabled="index === satisfactionQuestions.length - 1" @click="moveSatisfactionQuestion(index, 1)">↓</button>
                <button type="button" title="حذف" :disabled="satisfactionQuestions.length === 1" @click="removeSatisfactionQuestion(index)">×</button>
              </div>
            </div>
            <label>
              متن سوال
              <input v-model.trim="question.title" type="text" placeholder="متن سوال را وارد کنید">
            </label>
            <label>
              نوع سوال
              <select v-model="question.type">
                <option value="rating">گزینه‌ای رنگی</option>
                <option value="textarea">توضیحات</option>
                <option value="text">متن کوتاه</option>
              </select>
            </label>
            <label class="satisfaction-required-toggle" :class="{ required: question.required }">
              <input v-model="question.required" type="checkbox">
              <span class="toggle-track"><i></i></span>
              <b>{{ question.required ? 'اجباری' : 'اختیاری' }}</b>
            </label>
            <div v-if="question.type === 'rating'" class="satisfaction-option-editor">
              <div class="satisfaction-option-editor-head">
                <strong>گزینه‌های پاسخ این سؤال</strong>
                <small>متن هر گزینه را تغییر دهید یا نمایش آن را خاموش کنید.</small>
              </div>
              <div class="satisfaction-option-editor-grid">
                <div
                  v-for="option in question.options"
                  :key="`${question.id}-editor-${option.value}`"
                  class="satisfaction-option-editor-row"
                  :class="{ disabled: !option.active }"
                >
                  <input v-model.trim="option.label" type="text" :placeholder="option.defaultLabel">
                  <label class="satisfaction-option-toggle" :class="{ active: option.active }">
                    <input v-model="option.active" type="checkbox">
                    <i></i>
                    <b>{{ option.active ? 'فعال' : 'غیرفعال' }}</b>
                  </label>
                </div>
              </div>
            </div>
          </article>
        </div>

        <aside class="satisfaction-preview">
          <h3>صفحه رضایت مندی</h3>
          <span class="satisfaction-preview-title">{{ satisfactionTitle || 'نظرسنجی کلینیک' }}</span>
          <p class="satisfaction-preview-copy">{{ satisfactionIntroText }}</p>
          <article v-for="question in satisfactionQuestions" :key="`preview-${question.id}`" class="satisfaction-preview-question">
            <strong>{{ question.title || 'سوال بدون عنوان' }}</strong>
            <div v-if="question.type === 'rating'" class="satisfaction-options">
              <button
                v-for="option in question.options.filter(item => item.active)"
                :key="`${question.id}-${option.value}`"
                type="button"
                :class="['satisfaction-option', option.value, { selected: question.previewValue === option.value }]"
                @click="question.previewValue = option.value"
              >
                {{ option.label || option.defaultLabel }}
              </button>
              <small v-if="!question.options.some(item => item.active)" class="satisfaction-no-options">هیچ گزینه‌ای برای این سؤال فعال نیست.</small>
            </div>
            <textarea v-else-if="question.type === 'textarea'" v-model="question.previewText" placeholder="توضیحات"></textarea>
            <input v-else v-model="question.previewText" type="text" placeholder="پاسخ کوتاه">
          </article>
          <p class="satisfaction-preview-completion">{{ satisfactionCompletionText }}</p>
        </aside>
      </section>

      <footer class="satisfaction-actions">
        <span v-if="satisfactionSaveMessage">{{ satisfactionSaveMessage }}</span>
        <button type="button" @click="resetSatisfactionDefaults">بازگشت به پیش‌فرض</button>
        <button type="button" class="primary" @click="saveSatisfactionSettings">ذخیره فرم رضایت‌مندی</button>
      </footer>
      <section class="satisfaction-integration-card" :class="{ 'is-active': satisfactionIntegration.enabled }">
        <div class="satisfaction-integration-top">
          <div class="satisfaction-integration-icon">↗</div>
          <div class="satisfaction-integration-heading">
            <span>اتصال به سایت شما</span>
            <h3>نمایش نظرسنجی در سایت خارجی</h3>
            <p>سؤال‌ها و گزارش‌ها در همین پنل می‌مانند؛ سایت شما فقط فرم را نمایش می‌دهد.</p>
          </div>
          <label class="satisfaction-integration-switch">
            <input v-model="satisfactionIntegration.enabled" type="checkbox">
            <i></i>
            <b>{{ satisfactionIntegration.enabled ? 'فعال' : 'غیرفعال' }}</b>
          </label>
        </div>
        <div v-if="satisfactionIntegration.enabled" class="satisfaction-integration-body">
          <label class="satisfaction-integration-url">آدرس صفحهٔ نظرسنجی در سایت شما
            <input v-model.trim="satisfactionIntegration.page_url" type="url" dir="ltr" placeholder="https://example.com/survey">
          </label>
          <p class="satisfaction-integration-hint">لینک پیامک نوبت‌های جدید به این صفحه می‌رود و پارامتر <code>satisfaction_token</code> به آن اضافه می‌شود. لینک‌های قبلی تغییر نمی‌کنند.</p>
          <div class="satisfaction-integration-docs">
            <div><strong>آدرس مستندات Swagger</strong><small>این لینک را به برنامه‌نویس سایت بدهید.</small></div>
            <a :href="satisfactionSwaggerUrl" target="_blank" rel="noopener" dir="ltr">{{ satisfactionSwaggerUrl }}</a>
          </div>
          <div class="satisfaction-integration-actions">
            <span v-if="satisfactionIntegrationMessage">{{ satisfactionIntegrationMessage }}</span>
            <a href="/api/public/satisfaction/integration/openapi.json" target="_blank" rel="noopener">دانلود OpenAPI JSON</a>
            <button type="button" :disabled="satisfactionIntegrationSaving" @click="saveSatisfactionIntegration">{{ satisfactionIntegrationSaving ? 'در حال ذخیره…' : 'ذخیره و فعال‌سازی' }}</button>
          </div>
        </div>
        <div v-else-if="satisfactionIntegrationMessage" class="satisfaction-integration-feedback">{{ satisfactionIntegrationMessage }}</div>
        <button v-if="!satisfactionIntegration.enabled && satisfactionIntegrationSaved.enabled" type="button" class="satisfaction-integration-disable-save" :disabled="satisfactionIntegrationSaving" @click="saveSatisfactionIntegration">{{ satisfactionIntegrationSaving ? 'در حال ذخیره…' : 'ذخیره غیرفعال‌سازی' }}</button>
      </section>
    </div>

    <div v-if="false && canViewSettings && activeSection === 'access'" class="content-wrapper">
      <div v-for="(section, sIndex) in accessSections" :key="sIndex" class="accordion">

        <div class="accordion-header" @click="toggleAccordion(section.title)">
          {{ section.title }}
        </div>

        <div v-if="openAccordion === section.title" class="accordion-body">
          <div v-for="(person, pIndex) in section.people" :key="pIndex" class="permission-box">

            <input class="green-input" type="text" placeholder="نام پرسنل" v-model="person.name" />

            <div class="compact-checks">
              <label v-for="(perm, permIndex) in section.permissions" :key="permIndex">
                <input
                  type="checkbox"
                  :value="perm"
                  v-model="person.selected_permissions"
                />
                <span>{{ perm }}</span>
              </label>
            </div>

          </div>

          <div class="btn-group">
            <button class="add-btn" @click="addPerson(sIndex)">+</button>
            <button class="remove-btn" @click="removePerson(sIndex)">-</button>
          </div>
        </div>

      </div>

      <button class="save-all-btn" @click="saveAccessSettings">ذخیره سطوح دسترسی</button>
    </div>

    <div v-if="canViewSettings && can('settings.voip.view') && activeSection === 'voip'" v-lock-controls="!can('settings.voip.edit')" class="voip-settings-wrapper">
      <section class="satisfaction-integration-card voip-card" :class="{ 'is-active': voip.enabled }">
        <div class="satisfaction-integration-top">
          <div class="satisfaction-integration-icon">☎</div>
          <div class="satisfaction-integration-heading">
            <span>مرکز تماس</span>
            <h3>ارتباط با VoIP</h3>
            <p>پنل مرکز تماس با این توکن، هنگام تماس پرونده بیمار همین مطب را از روی شماره تلفن می‌خواند.</p>
          </div>
          <label class="satisfaction-integration-switch">
            <input type="checkbox" :checked="voip.enabled" :disabled="voipSaving" @change="setVoipEnabled($event.target.checked)">
            <i></i>
            <b>{{ voip.enabled ? 'فعال' : 'غیرفعال' }}</b>
          </label>
        </div>
        <div v-if="voip.enabled || voip.token" class="satisfaction-integration-body">
          <div v-if="voip.token" class="voip-token">
            <label class="satisfaction-integration-url">توکن API این مطب
              <div class="voip-token-row">
                <input :value="voip.token" readonly dir="ltr" @focus="$event.target.select()">
                <button type="button" @click="copyVoip(voip.token)">کپی</button>
              </div>
            </label>
            <small v-if="voip.created_at">ساخته‌شده در {{ voipCreatedAt }}</small>
          </div>
          <p v-if="!voip.enabled" class="voip-off">ارتباط غیرفعال است؛ تا وقتی فعالش نکنید، پنل مرکز تماس با این توکن پاسخی نمی‌گیرد.</p>
          <div class="satisfaction-integration-docs">
            <div>
              <strong>در پنل مرکز تماس ← سامانه بیماران ← دستغیب وارد کنید</strong>
              <small>آدرس API: <b dir="ltr">{{ voipOrigin }}</b> — توکن: همین توکن بالا. مطب از روی توکن شناخته می‌شود و «دامنه مطب» لازم نیست.</small>
            </div>
            <a href="#" @click.prevent="copyVoip(voipOrigin)">کپی آدرس</a>
          </div>
          <div class="satisfaction-integration-actions">
            <span v-if="voipMessage">{{ voipMessage }}</span>
            <button v-if="voip.enabled" type="button" :disabled="voipSaving" @click="makeVoipToken">{{ voipSaving ? 'لطفاً صبر کنید…' : (voip.token ? 'ساخت توکن جدید' : 'ایجاد توکن') }}</button>
          </div>
        </div>
      </section>
      <section class="satisfaction-integration-card voip-recording-card" :class="{ 'is-active': voipRecording.url }">
        <div class="satisfaction-integration-top">
          <div class="satisfaction-integration-icon">▶</div>
          <div class="satisfaction-integration-heading">
            <span>مرکز تماس</span>
            <h3>مکالمات ضبط‌شده</h3>
            <p>فایل مکالمه از همین سرور (مثل Issabel) خوانده و در جدول پیگیری «مراکز» پخش می‌شود.</p>
          </div>
        </div>
        <form class="satisfaction-integration-body" @submit.prevent="saveVoipRecording">
          <label class="satisfaction-integration-url">آدرس پوشهٔ فایل‌های ضبط‌شده
            <input v-model.trim="voipRecording.url" dir="ltr" placeholder="https://pbx.example.com/monitor">
          </label>
          <label class="satisfaction-integration-url">نام کاربری (اگر لازم است)
            <input v-model.trim="voipRecording.username" dir="ltr" autocomplete="off">
          </label>
          <label class="satisfaction-integration-url">رمز
            <input v-model="voipRecording.password" type="password" dir="ltr" autocomplete="new-password" :placeholder="voipRecording.has_password ? 'رمز ذخیره شده است؛ برای تغییر، رمز تازه بنویسید' : ''">
          </label>
          <small>مرکز تماس باید در رویداد call.ended یا recording.ready، مسیر یا آدرس فایل را در data.recordingUrl بفرستد. فقط فایل‌های همین سرور پخش می‌شوند.</small>
          <div class="satisfaction-integration-actions">
            <span v-if="voipRecordingMessage">{{ voipRecordingMessage }}</span>
            <button type="submit" :disabled="voipRecordingSaving">{{ voipRecordingSaving ? 'در حال ذخیره…' : 'ذخیره' }}</button>
          </div>
        </form>
      </section>
      <section class="satisfaction-integration-card voip-incoming-card" :class="{ 'is-active': voip.enabled && voip.incoming_calls_enabled }">
        <div class="satisfaction-integration-top">
          <div class="satisfaction-integration-icon">↙</div>
          <div class="satisfaction-integration-heading">
            <span>مرکز تماس</span>
            <h3>نمایش تماس‌های ورودی</h3>
            <p>وضعیت تماس‌های ورودی این مطب با رویدادهای مرکز تماس به‌روز می‌شود.</p>
          </div>
          <label class="satisfaction-integration-switch">
            <input type="checkbox" :checked="voip.incoming_calls_enabled" :disabled="voipSaving || !voip.enabled" @change="setIncomingCallsEnabled($event.target.checked)">
            <i></i>
            <b>{{ voip.enabled && voip.incoming_calls_enabled ? 'فعال' : 'غیرفعال' }}</b>
          </label>
        </div>
        <div class="satisfaction-integration-body">
          <p v-if="!voip.enabled" class="voip-off">ابتدا «ارتباط با VoIP» را فعال کنید.</p>
          <p v-if="voipMessage" class="voip-incoming-feedback">{{ voipMessage }}</p>
          <template v-if="voip.enabled && voip.incoming_calls_enabled">
            <div v-if="voip.tenant_id" class="voip-incoming-endpoint">
              <label class="satisfaction-integration-url">آدرس دریافت رویدادهای تماس در مرکز تماس
                <div class="voip-token-row">
                  <input :value="voipIncomingUrl" readonly dir="ltr" @focus="$event.target.select()">
                  <button type="button" @click="copyVoip(voipIncomingUrl)">کپی</button>
                </div>
              </label>
              <p v-if="voipIncomingIsLocal" class="voip-off">این آدرس محلی است و مرکز تماس روی سرور دیگر به آن دسترسی ندارد. تنظیمات را از دامنهٔ عمومی سایت باز کنید و آدرس وب‌هوک همان‌جا را در مرکز تماس ثبت کنید.</p>
              <small>متد POST · بدنه JSON · برای این وب‌هوک توکن یا هدر Authorization لازم نیست. شناسهٔ مطب در آدرس قرار دارد.</small>
              <small>در مرکز تماس دست‌کم رویدادهای call.started و call.ended را فعال کنید؛ برای نمایش وضعیت لحظه‌ای، call.queued، call.ringing و call.answered را هم روشن کنید. رویداد آزمایشی پاسخ ۲۰۰ می‌گیرد و وارد فهرست تماس‌های واقعی نمی‌شود.</small>
            </div>
            <div class="voip-user-toggles">
              <div class="voip-incoming-list-head">
                <strong>نمایش تماس برای کاربران</strong>
                <small>به‌صورت پیش‌فرض برای همه روشن است؛ برای هر کاربری که نمی‌خواهید خاموشش کنید.</small>
              </div>
              <p v-if="voipUsersError" class="voip-off">{{ voipUsersError }}</p>
              <div v-if="voipUsers.length" class="voip-user-list">
                <label v-for="item in voipUsers" :key="item.id" class="voip-user-row" :class="{ off: !item.incoming_calls_enabled }">
                  <span class="voip-user-avatar">
                    <img v-if="item.avatar_url" :src="item.avatar_url" alt="">
                    <template v-else>{{ (item.nickname || item.name || '؟').charAt(0) }}</template>
                  </span>
                  <span class="voip-user-name">
                    <strong>{{ item.nickname || item.name }}</strong>
                    <small v-if="item.access_blocked">دسترسی بسته است</small>
                    <small v-else-if="!item.can_receive">به پرونده‌ها دسترسی ندارد؛ تماسی نمی‌بیند</small>
                    <small v-else-if="item.phone_hidden" class="voip-user-masked">نام را می‌بیند، شماره پوشیده است</small>
                  </span>
                  <span class="satisfaction-integration-switch voip-user-switch">
                    <input type="checkbox" :checked="item.incoming_calls_enabled" :disabled="voipUserSaving === item.id" @change="setVoipUserIncomingCalls(item, $event.target.checked)">
                    <i></i>
                    <b>{{ item.incoming_calls_enabled ? 'روشن' : 'خاموش' }}</b>
                  </span>
                </label>
              </div>
            </div>
            <div class="voip-incoming-list-head">
              <strong>تماس‌های ورودی اخیر</strong>
              <button type="button" :disabled="voipCallsLoading" @click="loadVoipCalls">به‌روزرسانی</button>
            </div>
            <p v-if="voipCallsError" class="voip-off">{{ voipCallsError }}</p>
            <div v-if="voipCalls.length" class="voip-incoming-list">
              <div v-for="call in voipCalls" :key="call.call_id" class="voip-incoming-row">
                <div><strong>{{ call.patient_name || call.phone || 'شماره ناشناس' }}</strong><small v-if="call.patient_name && call.phone" dir="ltr">{{ call.phone }}</small></div>
                <div><span class="voip-incoming-state" :class="{ missed: call.status === 'missed', live: !call.ended_at }">{{ call.state }}</span><small>{{ call.operator || call.queue || '—' }}</small></div>
                <time>{{ formatVoipCallTime(call.last_event_at) }}</time>
              </div>
            </div>
            <p v-else-if="!voipCallsLoading && !voipCallsError" class="voip-incoming-empty">هنوز تماس ورودی ثبت نشده است.</p>
          </template>
        </div>
      </section>
    </div>

    <AiUsageReport v-if="canOpenTab('ai_usage') && activeSection === 'ai_usage'" api-base="/api/assistant" />
    <StorageDashboard v-if="canViewSettings && can('settings.storage.view') && activeSection === 'storage'" :can-order="can('settings.storage.edit')" />
    <Manabe v-if="canViewResources && activeSection === 'resources'" v-lock-controls="!can('settings.resources.edit')" :initial-tab="initialResourceTab" :highlight-resource="highlightResource" />

  </div>
</template>

<script setup>
import { avatarInitial, avatarUrl } from '@/utils/avatar'
import { computed, ref, onMounted, onBeforeUnmount, watch, nextTick } from "vue";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import Swal from "sweetalert2";
import Roles from "./Roles.vue";
import { lockControls as vLockControls } from "@/utils/lockControls";
import Manabe from "./manabe.vue";
import NoVisitSmsSettings from "./NoVisitSmsSettings.vue";
import StorageDashboard from "./StorageDashboard.vue";
import AiUsageReport from "./AiUsageReport.vue";
import axios from "axios";

const props = defineProps({
  currentUser: { type: Object, default: null },
  enabledFeatures: { type: Array, default: null },
  initialSection: { type: String, default: "internal" },
  initialAccordion: { type: String, default: "" },
  initialResourceTab: { type: String, default: "doctor" },
  highlightResource: { type: Object, default: null }
});
const emit = defineEmits(['open-clinic-setup']);
// دسترسی هر تب و هر بخش داخلی تنظیمات از نقش کاربر می‌آید (config/roles.php → تنظیمات سامانه).
const userPermissions = computed(() => Array.isArray(props.currentUser?.permissions) ? props.currentUser.permissions : []);
const can = (permission) => userPermissions.value.includes(permission);
const INTERNAL_SECTION_PERMISSIONS = { users: ['settings.users.view', 'settings.users'] };
const internalPermission = (section, mode) => INTERNAL_SECTION_PERMISSIONS[section]?.[mode === 'view' ? 0 : 1] || `settings.internal.${section}.${mode}`;
const canViewInternal = (section) => can('settings.internal.view') && can(internalPermission(section, 'view'));
const canEditInternal = (section) => can('settings.internal.edit') && can(internalPermission(section, 'edit'));
const isClinicManager = computed(() => {
  const allowed = ['مدیر کل', 'مدیر سیستم', 'super admin', 'super-admin'];
  return (props.currentUser?.roles || []).some((role) => allowed.includes(String(role).trim().toLowerCase()));
});
const canReopenClinicSetup = computed(() => isClinicManager.value && canEditInternal('company'));
const openClinicSetupWizard = () => {
  if (!canReopenClinicSetup.value) return;
  emit('open-clinic-setup');
};
const canEditAnyInternal = computed(() => ['profile', 'company', 'appointment_columns', 'birthday_sms', 'wallet', 'schedule', 'users', 'customer_levels'].some(canEditInternal));
const canViewSettings = computed(() => can('settings.view'));
const canViewResources = computed(() => can('settings.view') && can('settings.resources.view'));
const SETTINGS_TABS = [
  ['internal', 'settings.internal.view'], ['sms', 'settings.sms.view'], ['payments', 'settings.payment.view'],
  ['satisfaction', 'settings.satisfaction.view'], ['voip', 'settings.voip.view'], ['roles', 'roles.view'],
  ['storage', 'settings.storage.view'], ['resources', 'settings.resources.view'],
  ['ai_usage', 'assistant.usage_report'],
];
const canOpenTab = (tab) => canViewSettings.value && SETTINGS_TABS.some(([key, permission]) => key === tab && can(permission))
  && (tab !== 'satisfaction' || featureEnabled('satisfaction'))
  && (tab !== 'ai_usage' || props.currentUser?.tenant?.ai_assistant_enabled === true);
const firstAllowedTab = () => SETTINGS_TABS.map(([key]) => key).find(canOpenTab) || '';
const featureEnabled = (feature) => {
  if (!feature || !Array.isArray(props.enabledFeatures)) return true;
  const aliases = {
    chat: "patients",
    staffEval: "resources",
    tasks: "followups",
    campaign: "automation",
    aiReport: "beauty",
  };
  const normalized = props.enabledFeatures.map(item => aliases[item] || item);
  return normalized.includes(feature);
};
const activeSection = ref(firstAllowedTab());
const openAccordion = ref("");
watch(() => props.initialSection, (section) => {
  if (canOpenTab(section)) activeSection.value = section;
}, { immediate: true });
watch(() => props.initialAccordion, (accordion) => {
  if (accordion && canOpenTab('internal')) {
    activeSection.value = 'internal';
    openAccordion.value = accordion;
    revealOpenAccordion();
  }
}, { immediate: true });

// بخشی که دستیار باز کرده: صفحه تا همان بخش پایین می‌رود و چند لحظه برجسته می‌شود.
function revealOpenAccordion() {
  const reveal = () => {
    const body = document.querySelector('.accordion-body');
    const item = body?.parentElement;
    if (!item) return false;
    item.classList.remove('accordion--flash');
    void item.offsetWidth;
    item.classList.add('accordion--flash');
    item.scrollIntoView({ behavior: 'smooth', block: 'start' });
    setTimeout(() => item.classList.remove('accordion--flash'), 2600);
    return true;
  };
  // بدنهٔ بخش بعد از بارگذاری تنظیمات رندر می‌شود؛ چند بار کوتاه تلاش می‌کنیم.
  let attempts = 0;
  const tryReveal = () => { if (!reveal() && ++attempts < 10) setTimeout(tryReveal, 200); };
  nextTick(() => setTimeout(tryReveal, 150));
}
const paymentMethodRows = ref([{ name: "کارتخوان" }, { name: "کارت به کارت" }, { name: "شبا" }]);
const paymentAccountRows = ref([{ name: "حساب اصلی" }]);
const DEFAULT_CASH_ACCOUNT = "صندوق نقدی";
const paymentCashAccount = ref(DEFAULT_CASH_ACCOUNT);
const paymentCashAccountChoices = computed(() => [...new Set([
  ...paymentAccountRows.value.map(row => String(row.name || "").trim()).filter(Boolean),
  DEFAULT_CASH_ACCOUNT,
  paymentCashAccount.value,
].filter(Boolean))]);
// تا وقتی مرکز روش‌های نقدی را ذخیره نکرده، روشی که «نقد» در نامش دارد نقدی است (همان قاعدهٔ گزارش‌ها).
const isAutoCashMethod = (name) => String(name || "").includes("نقد");
const serviceCategoryRows = ref([{ name: "زیبایی" }, { name: "درمانی" }, { name: "لیزر" }, { name: "پوست و مو" }]);
const serviceTypeRows = ref([{ name: "خدمت اصلی" }, { name: "خدمت جانبی" }, { name: "مشاوره" }]);
const serviceStatusRows = ref([{ name: "فعال" }, { name: "غیرفعال" }, { name: "نیازمند بررسی" }]);
const savingPayments = ref(false);
const paymentSaveMessage = ref("");
const paymentSaveError = ref(false);
const serviceFinderPaymentGroups = computed(() => [
  {
    key: "service-category",
    icon: "◫",
    title: "دسته‌بندی خدمت‌یاب",
    shortTitle: "دسته‌بندی",
    description: "لیست دسته‌بندی‌های قابل انتخاب در خدمت‌یاب",
    placeholder: "نام دسته‌بندی",
    rows: serviceCategoryRows
  },
  {
    key: "service-type",
    icon: "◈",
    title: "نوع خدمت‌یاب",
    shortTitle: "نوع",
    description: "نوع خدمت یا ردیف قابل انتخاب در خدمت‌یاب",
    placeholder: "نام نوع",
    rows: serviceTypeRows
  },
  {
    key: "service-status",
    icon: "●",
    title: "وضعیت خدمت‌یاب",
    shortTitle: "وضعیت",
    description: "وضعیت‌های قابل انتخاب برای ردیف‌های خدمت‌یاب",
    placeholder: "نام وضعیت",
    rows: serviceStatusRows
  }
]);

// داده‌های بخش تنظیمات داخلی
const sms = ref({ appointment: "", info: "", welcome: "" });
const smsSettings = ref({ provider: "shsms", api_token: "", account_configured: false, editing_api_token: false, clinic_info: { address: "", instagram_url: "", phone: "", location_url: "" }, templates: [], birthday: { enabled: false, content: "", guide_text: "پارامترها: {name}، {clinic}" }, lead_alerts: { enabled: false, recipients: [], inventory_empty: true, active_tickets: true, daily_appointments: true, daily_financial: true, inventory_empty_template: "", active_tickets_template: "", daily_appointments_template: "", daily_financial_template: "" } });
const birthdaySmsAutomation = ref({ enabled: false, timing: "same_day", days_before: 1 });
const birthdaySmsTemplateReady = computed(() => Boolean(smsSettings.value.birthday?.enabled && smsSettings.value.birthday?.content?.trim()));
const leadRecipientDraft = ref("");
const leadAlertKeys = ["inventory_empty", "active_tickets", "daily_appointments", "daily_financial"];
const leadAlertDefinitions = [
  { key: "inventory_empty", templateKey: "inventory_empty_template", title: "اتمام موجودی انبار", description: "یک پیامک روزانه برای همهٔ کالاهای تمام‌شده‌ای که موجودی‌شان پیگیری می‌شود", parameters: ["نام کالاها (حداکثر سه نام و تعداد بقیه)", "تعداد کالاهای تمام‌شده", "نام کلینیک"] },
  { key: "active_tickets", templateKey: "active_tickets_template", title: "تیکت فعال", description: "اعلام تعداد تیکت‌های فعال", parameters: ["تعداد تیکت فعال", "نام کلینیک"] },
  { key: "daily_appointments", templateKey: "daily_appointments_template", title: "نوبت‌های امروز، ساعت ۹ صبح", description: "فقط اگر نوبتی وجود داشته باشد، تعداد کل ارسال می‌شود", parameters: ["تعداد نوبت‌های امروز", "تاریخ روز", "نام کلینیک"] },
  { key: "daily_financial", templateKey: "daily_financial_template", title: "درآمد و سود روزانه، هر شب", description: "فقط اگر درآمدی ثبت شده باشد", parameters: ["درآمد روز", "سود تقریبی روز", "تاریخ روز", "نام کلینیک"] }
];
const smsTemplateTextSamples = {
  appointment: "سلام %param1%\nنوبت شما در تاریخ %param2% ساعت %param3% با پزشک %param4% در کلینیک %param5% ثبت شد.",
  info: "%param3%\n%param5%\nسلام %param1%\nآدرس مرکز: %param2%\nشماره تماس: %param4%\nبا تشکر",
  appointment_reminder: "خانم/آقای %param1%، جهت یادآوری، فردا در تاریخ %param2% ساعت %param3% در خدمت شما هستیم.",
  cancel: "خانم/آقای %param1%، نوبت شما در تاریخ %param2% ساعت %param3% لغو شده است.",
  // URL first: Persian+https UCS-2 SMS is multipart (67 chars/seg). A trailing URL
  // often straddles the boundary and Google Messages / IR-MCI never linkifies it.
  patient_file_landing: "%param3%\n%param1% عزیز، جهت تکمیل پرونده در %param2% از لینک بالا استفاده کنید.",
  landing_page: "%param3%\n%param1% عزیز، برای مشاهده «%param2%» از لینک بالا استفاده کنید.",
  welcome: "%param3%\n%param1% عزیز، نظر شما برای %param2% ارزشمند است.",
  referral_credit: "%param1% عزیز\nمبلغ %param2% تومان به اعتبار شما واریز شد.\nمانده اعتبار: %param3% تومان",
  treatment_care: "%param2%\n%param1% عزیز، راهنمای مراقبت پس از درمان.",
  payment_link: "%param2%\n%param1% عزیز، برای پرداخت مبلغ %param3% تومان از لینک بالا استفاده کنید.",
  prescription_item: "%param1% عزیز\nدارو: %param2%\nدوز: %param3%\nمصرف: %param4%\nکلینیک %param5%",
  referral_reward: "مبلغ %param1% تومان واریز شد.\nموجودی فعلی %param2% تومان\nتاریخ استفاده تا %param3%\nبا تشکر کلینیک %param4%",
  birthday: "%param1% عزیز، روز تولدتان مبارک.\n%param2% جان، کلینیک %param5% این روز زیبا را به شما تبریک می‌گوید.",
  inventory_empty: "موجودی %param1% تمام شده است\nتعداد کالاهای تمام‌شده: %param2%\nکلینیک %param3%",
  active_tickets: "تعداد تیکت‌های فعال: %param1%\nکلینیک %param2%",
  daily_appointments: "امروز شما %param1% نوبت در تاریخ %param2% در کلینیک %param3% دارید.",
  daily_financial: "گزارش مالی %param3%\nدرآمد: %param1% تومان\nسود تقریبی: %param2% تومان\nکلینیک %param4%"
};
const openSmsTemplateText = async (key, title) => {
  const sample = smsTemplateTextSamples[key] || "";
  const result = await Swal.fire({
    title: `متن پیشنهادی «${title}»`,
    input: "textarea",
    inputValue: sample.replace(/%param\d+%/g, token => `\u2066${token}\u2069`),
    inputAttributes: { readonly: "readonly", "aria-label": "متن پیشنهادی برای SHSMS" },
    html: "<p class=\"swal-sms-template-note\">شما می‌توانید از هرکدام از پارامترهایی که دوست دارید استفاده کنید. پارامتر لینک را در یک خط جدا بگذارید و متن یا نقطه به آن نچسبانید تا در پیامک قابل لمس باشد.</p>",
    showCancelButton: true,
    confirmButtonText: "کپی متن",
    cancelButtonText: "بستن",
    customClass: { input: "swal-sms-template-input" }
  });
  if (!result.isConfirmed) return;

  try {
    await navigator.clipboard.writeText(sample);
    await Swal.fire({ icon: "success", title: "متن کپی شد", timer: 1300, showConfirmButton: false });
  } catch {
    await Swal.fire({ icon: "info", title: "متن آماده است", text: "متن را از کادر انتخاب و کپی کنید." });
  }
};
const allLeadAlertsSelected = computed(() => leadAlertKeys.every(key => smsSettings.value.lead_alerts[key]));
const smsTemplateGroups = computed(() => {
  const groups = new Map();
  smsSettings.value.templates.forEach(template => {
    const title = template.group || "سایر پیامک‌ها";
    if (!groups.has(title)) groups.set(title, []);
    groups.get(title).push(template);
  });
  return [...groups.entries()].map(([title, templates]) => ({ title, templates }));
});
const smsVariables = ["{name}", "{date}", "{time}", "{doctor}", "{clinic}", "{code}", "{amount}", "{balance}", "{link}"];
const savingSms = ref(false);
const provisioningSmsTemplates = ref(false);
const loadingSmsTemplateStatus = ref(false);
const smsTemplateStatus = ref([]);
const smsTemplateStatusError = ref("");
const smsTemplateStatusLabels = { approved: "تأییدشده", pending: "در انتظار تأیید", rejected: "ردشده", missing: "در SHSMS تعریف نشده", unset: "تعریف‌نشده" };
const smsTemplateStatusLabel = status => smsTemplateStatusLabels[status] || "نامشخص";
const smsTemplateStatusTone = status => status === "approved" ? "approved" : status === "pending" ? "pending" : status === "rejected" ? "rejected" : status ? "missing" : "unknown";
const smsTemplateStatusCounts = computed(() => smsTemplateStatus.value.reduce((counts, row) => {
  const tone = row.status === "rejected" ? "rejected" : smsTemplateStatusTone(row.status);
  if (tone in counts) counts[tone] += 1;
  return counts;
}, { approved: 0, pending: 0, rejected: 0, missing: 0 }));
// نام‌هایی که بک‌اند ذخیره کرده در فرم هم اعمال می‌شود تا «ذخیره تنظیمات» بعدی آن‌ها را پاک نکند.
const applyProvisionedSmsNames = rows => {
  rows.forEach(row => {
    if (!row.name) return;
    const [scope, sub] = String(row.key).split(".");
    if (scope === "sms") {
      const template = smsSettings.value.templates.find(item => item.category === sub);
      if (template) template.content = row.name;
    } else if (scope === "birthday") {
      smsSettings.value.birthday.content = row.name;
    } else if (scope === "referral_reward") {
      walletSettings.value.sms_template_name = row.name;
    } else if (scope === "lead_alerts") {
      smsSettings.value.lead_alerts[`${sub}_template`] = row.name;
    }
  });
};
const loadSmsTemplateStatus = async () => {
  if (!can("settings.sms.view")) return;
  loadingSmsTemplateStatus.value = true;
  try {
    const { data } = await axios.get("/api/settings/sms/templates-status");
    smsTemplateStatus.value = data.templates || [];
    smsTemplateStatusError.value = data.error || "";
  } catch {
    smsTemplateStatusError.value = "وضعیت قالب‌ها دریافت نشد.";
  } finally {
    loadingSmsTemplateStatus.value = false;
  }
};
const escapeSmsHtml = value => String(value ?? "").replace(/[&<>"']/g, ch => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch]));
// قالب‌هایی که در SHSMS هستند (تأییدشده، در انتظار یا ردشده) دوباره ساخته نمی‌شوند؛
// پس فقط تعریف‌نشده‌ها قابل انتخاب‌اند و همه از ابتدا تیک دارند.
const SMS_DEFINED_STATUSES = ["approved", "pending", "rejected"];
const smsPickIcon = {
  check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
  cross: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>',
  sms: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.6 3.6c-.5.4-1.4.1-1.4-.6V5.5Z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/><path d="M8 8.5h8M8 12h5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>'
};
const pickSmsTemplatesToProvision = async () => {
  await loadSmsTemplateStatus();
  const rows = smsTemplateStatus.value;
  if (!rows.length) {
    await Swal.fire({ icon: "error", title: "خطا", text: smsTemplateStatusError.value || "فهرست قالب‌ها دریافت نشد." });
    return null;
  }
  // قالبی که در SHSMS هست ولی نامش در کلینیک ذخیره نشده، قابل انتخاب می‌ماند تا فقط نامش ثبت شود.
  const isDefined = row => row.status === "rejected" || (SMS_DEFINED_STATUSES.includes(row.status) && !!row.name);
  const onlySavesName = row => !isDefined(row) && !!row.remote_name;
  const selectable = rows.filter(row => !isDefined(row));
  if (!selectable.length) {
    await Swal.fire({ icon: "success", title: "همه تعریف شده‌اند", text: "همهٔ قالب‌ها از قبل در SHSMS تعریف شده‌اند و نیازی به تعریف دوباره نیست." });
    return null;
  }
  const definedCount = rows.length - selectable.length;
  const rejectedCount = rows.filter(row => row.status === "rejected").length;
  const groups = new Map();
  rows.forEach(row => {
    if (!groups.has(row.group)) groups.set(row.group, []);
    groups.get(row.group).push(row);
  });
  const pill = row => isDefined(row)
    ? `<em class="is-${smsTemplateStatusTone(row.status)}">${escapeSmsHtml(smsTemplateStatusLabel(row.status))}</em>`
    : onlySavesName(row) ? `<em class="is-link">موجود در SHSMS · ثبت نام</em>` : `<em class="is-new">جدید</em>`;
  const html = `
    <div class="sms-pick">
      <header class="sms-pick-head">
        <span class="sms-pick-logo">${smsPickIcon.sms}</span>
        <div>
          <h2>تعریف قالب‌ها در SHSMS</h2>
          <p>قالب‌های انتخاب‌شده با متن پیش‌فرض ساخته و همان لحظه تأیید می‌شوند.</p>
        </div>
      </header>
      <div class="sms-pick-stats">
        <span class="is-new"><b>${selectable.length}</b> آمادهٔ تعریف</span>
        <span class="is-done"><b>${definedCount - rejectedCount}</b> از قبل تعریف‌شده</span>
        ${rejectedCount ? `<span class="is-rejected"><b>${rejectedCount}</b> ردشده در SHSMS</span>` : ""}
      </div>
      <label class="sms-pick-all">
        <input type="checkbox" id="sms-pick-all" checked><i class="sms-pick-box">${smsPickIcon.check}</i>
        <span>انتخاب همهٔ تعریف‌نشده‌ها</span>
        <b id="sms-pick-count">${selectable.length} از ${selectable.length}</b>
      </label>
      <div class="sms-pick-scroll">
        ${[...groups.entries()].map(([group, items]) => `
          <section class="sms-pick-group">
            <h3>${escapeSmsHtml(group)}</h3>
            ${items.map(row => isDefined(row) ? `
              <div class="sms-pick-row is-defined${row.status === "rejected" ? " is-rejected" : ""}">
                <i class="sms-pick-done">${row.status === "rejected" ? smsPickIcon.cross : smsPickIcon.check}</i>
                <span><strong>${escapeSmsHtml(row.title)}</strong><code dir="ltr">${escapeSmsHtml(row.name || row.remote_name || row.default_name)}</code></span>
                ${pill(row)}
                ${row.status === "rejected" ? `<p class="sms-pick-reject"><b>دلیل رد:</b> ${escapeSmsHtml(row.review_note || "دلیلی ثبت نشده است.")}<br><small>برای اصلاح، در فهرست وضعیت «ویرایش و ارسال مجدد» را بزنید.</small></p>` : ""}
              </div>` : `
              <label class="sms-pick-row">
                <input type="checkbox" class="sms-pick-item" value="${escapeSmsHtml(row.key)}" checked><i class="sms-pick-box">${smsPickIcon.check}</i>
                <span><strong>${escapeSmsHtml(row.title)}</strong><code dir="ltr">${escapeSmsHtml(row.default_name || row.name)}</code></span>
                ${pill(row)}
              </label>`).join("")}
          </section>`).join("")}
      </div>
    </div>`;
  const result = await Swal.fire({
    html,
    width: 600,
    padding: 0,
    showCloseButton: true,
    showCancelButton: true,
    reverseButtons: false,
    buttonsStyling: false,
    confirmButtonText: `تعریف ${selectable.length} قالب`,
    cancelButtonText: "انصراف",
    customClass: {
      popup: "sms-pick-popup",
      htmlContainer: "sms-pick-container",
      actions: "sms-pick-actions",
      confirmButton: "sms-pick-confirm",
      cancelButton: "sms-pick-cancel",
      closeButton: "sms-pick-close"
    },
    didOpen: popup => {
      const all = popup.querySelector("#sms-pick-all");
      const items = [...popup.querySelectorAll(".sms-pick-item")];
      const count = popup.querySelector("#sms-pick-count");
      const confirmBtn = Swal.getConfirmButton();
      const sync = () => {
        const checked = items.filter(item => item.checked).length;
        all.checked = checked === items.length;
        all.indeterminate = checked > 0 && checked < items.length;
        count.textContent = `${checked} از ${items.length}`;
        confirmBtn.textContent = checked ? `تعریف ${checked} قالب` : "قالبی انتخاب نشده";
        confirmBtn.disabled = !checked;
      };
      all.addEventListener("change", () => { items.forEach(item => { item.checked = all.checked; }); sync(); });
      items.forEach(item => item.addEventListener("change", sync));
    },
    preConfirm: () => {
      const keys = [...Swal.getPopup().querySelectorAll(".sms-pick-item:checked")].map(item => item.value);
      if (!keys.length) {
        Swal.showValidationMessage("دست‌کم یک قالب را انتخاب کنید.");
        return false;
      }
      return keys;
    }
  });
  return result.isConfirmed ? result.value : null;
};
const resubmittingSmsKey = ref("");
// همان قواعد بک‌اند (ShsmsTemplateProvisioner::bodyErrors): متغیر بدقواره یا خارج از بازه خطاست؛
// متغیری که استفاده نشده فقط هشدار است.
const smsTemplateBodyCheck = (body, row) => {
  const max = Number(row.max_param) || 0;
  const errors = [];
  const used = new Set();
  for (const [, number] of body.matchAll(/%param(\d+)%/g)) {
    used.add(Number(number));
    if (Number(number) < 1 || Number(number) > max) errors.push(`متغیر %param${number}% برای این قالب وجود ندارد؛ فقط %param1% تا %param${max}% مجاز است.`);
  }
  const rest = body.replace(/%param\d+%/g, " ");
  for (const match of rest.matchAll(/%?\s*param\s*[0-9۰-۹٠-٩]*\s*%?|%\s*[0-9۰-۹٠-٩]+\s*%|%/giu)) {
    const fragment = match[0].trim();
    if (fragment === "%") errors.push("علامت «%» تنها مجاز نیست؛ برای درصد از «٪» یا کلمهٔ «درصد» استفاده کنید.");
    else if (/[۰-۹٠-٩]/u.test(fragment)) errors.push(`در «${fragment}» عدد متغیر باید انگلیسی باشد (مثل %param1%).`);
    else errors.push(`«${fragment}» درست نوشته نشده؛ متغیر باید به شکل %param1% باشد.`);
  }
  const curly = rest.match(/\{[^}]*\}/u);
  if (curly) errors.push(`«${curly[0]}» در SHSMS کار نمی‌کند؛ به جای آن از %param1%… استفاده کنید.`);
  const expected = [...new Set([...(row.default_body || "").matchAll(/%param(\d+)%/g)].map(m => Number(m[1])))];
  const missing = expected.filter(number => !used.has(number)).map(number => `%param${number}%`);
  return { errors: [...new Set(errors)], missing };
};
// ویرایشگر قالب: «define» برای قالب تعریف‌نشده، «resubmit» برای قالب ردشده.
const openSmsTemplateEditor = async (row, mode) => {
  const isResubmit = mode === "resubmit";
  const max = Number(row.max_param) || 0;
  const result = await Swal.fire({
    html: `
      <div class="sms-resend">
        <header class="sms-pick-head${isResubmit ? " is-rejected" : ""}">
          <span class="sms-pick-logo">${smsPickIcon.sms}</span>
          <div>
            <h2>${isResubmit ? "ارسال مجدد" : "ارسال به SHSMS"} «${escapeSmsHtml(row.title)}»</h2>
            <p dir="ltr">${escapeSmsHtml(row.remote_name || row.name || row.default_name)}</p>
          </div>
        </header>
        <div class="sms-resend-body">
          ${isResubmit ? `<p class="sms-pick-reject"><b>دلیل رد:</b> ${escapeSmsHtml(row.review_note || "دلیلی ثبت نشده است.")}</p>` : ""}
          <label for="sms-resend-text">${isResubmit ? "متن اصلاح‌شدهٔ قالب" : "متن قالب"}</label>
          <textarea id="sms-resend-text" rows="6" maxlength="1000"></textarea>
          <div class="sms-resend-tools">
            <small>متغیرهای مجاز: ${Array.from({ length: max }, (_, i) => `<code dir="ltr">%param${i + 1}%</code>`).join(" ")}</small>
            <button type="button" id="sms-resend-default">متن پیش‌فرض</button>
          </div>
          <ul class="sms-resend-errors" id="sms-resend-errors" hidden></ul>
          <p class="sms-resend-warn" id="sms-resend-warn" hidden></p>
          <div class="sms-resend-preview"><small>پیش‌نمایش</small><p id="sms-resend-preview"></p></div>
          <p class="sms-resend-note">${isResubmit ? "بعد از ارسال، قالب در SHSMS «در انتظار تأیید» می‌شود." : "قالب در حساب SHSMS همین کلینیک ساخته و همان لحظه تأیید می‌شود."}</p>
        </div>
      </div>`,
    width: 600,
    padding: 0,
    showCloseButton: true,
    showCancelButton: true,
    buttonsStyling: false,
    confirmButtonText: isResubmit ? "ارسال برای تأیید" : "ارسال به SHSMS",
    cancelButtonText: "انصراف",
    customClass: {
      popup: "sms-pick-popup",
      htmlContainer: "sms-pick-container",
      actions: "sms-pick-actions",
      confirmButton: "sms-pick-confirm",
      cancelButton: "sms-pick-cancel",
      closeButton: "sms-pick-close"
    },
    didOpen: popup => {
      const text = popup.querySelector("#sms-resend-text");
      const preview = popup.querySelector("#sms-resend-preview");
      const errorsBox = popup.querySelector("#sms-resend-errors");
      const warnBox = popup.querySelector("#sms-resend-warn");
      const confirmBtn = Swal.getConfirmButton();
      // متغیرها در پیش‌نمایش جدا (bdi) نشان داده می‌شوند تا ترتیب % و متن فارسی به‌هم نریزد.
      const render = () => {
        const { errors, missing } = smsTemplateBodyCheck(text.value, row);
        preview.innerHTML = escapeSmsHtml(text.value)
          .replace(/%param(\d+)%/g, (token, number) => `<bdi class="sms-var${Number(number) > max || Number(number) < 1 ? " is-bad" : ""}" dir="ltr">${token}</bdi>`)
          .replace(/\n/g, "<br>") || "—";
        errorsBox.hidden = !errors.length;
        const isolate = message => escapeSmsHtml(message).replace(/«([^»]+)»|(%param\d+%)/g, (all, quoted, token) => quoted ? `«<bdi dir="ltr">${quoted}</bdi>»` : `<bdi class="sms-var" dir="ltr">${token}</bdi>`);
        errorsBox.innerHTML = errors.map(error => `<li>${isolate(error)}</li>`).join("");
        warnBox.hidden = !missing.length || !!errors.length;
        warnBox.innerHTML = missing.length ? `این متغیرها در متن نیستند و در پیامک نمی‌آیند: ${missing.map(token => `<bdi class="sms-var" dir="ltr">${token}</bdi>`).join(" ")}` : "";
        text.classList.toggle("is-invalid", !!errors.length);
        confirmBtn.disabled = !text.value.trim() || !!errors.length;
      };
      text.value = (isResubmit ? row.remote_body : "") || row.default_body || "";
      render();
      text.addEventListener("input", render);
      popup.querySelector("#sms-resend-default").addEventListener("click", () => { text.value = row.default_body || ""; render(); text.focus(); });
      text.focus();
    },
    preConfirm: () => {
      const body = Swal.getPopup().querySelector("#sms-resend-text").value.trim();
      const { errors } = smsTemplateBodyCheck(body, row);
      if (!body || errors.length) {
        Swal.showValidationMessage(errors[0] || "متن قالب را وارد کنید.");
        return false;
      }
      return body;
    }
  });
  if (!result.isConfirmed) return;

  resubmittingSmsKey.value = row.key;
  try {
    const url = isResubmit ? "/api/settings/sms/resubmit-template" : "/api/settings/sms/define-template";
    const { data } = await axios.post(url, { key: row.key, body: result.value });
    smsTemplateStatus.value = data.templates || smsTemplateStatus.value;
    if (!isResubmit) applyProvisionedSmsNames(smsTemplateStatus.value.filter(item => item.key === row.key));
    await Swal.fire({ icon: "success", title: "ارسال شد", text: data.message });
  } catch (error) {
    await Swal.fire({ icon: "error", title: "خطا", text: error.response?.data?.message || "ارسال قالب انجام نشد." });
  } finally {
    resubmittingSmsKey.value = "";
  }
};
const resubmitSmsTemplate = row => openSmsTemplateEditor(row, "resubmit");
const defineSmsTemplate = row => openSmsTemplateEditor(row, "define");
const canDefineSmsTemplate = row => ["unset", "missing"].includes(row.status) && (!row.name || row.name === row.default_name);
const provisionSmsTemplates = async () => {
  const keys = await pickSmsTemplatesToProvision();
  if (!keys) return;

  provisioningSmsTemplates.value = true;
  try {
    const { data } = await axios.post("/api/settings/sms/provision-templates", { keys });
    smsTemplateStatus.value = data.templates || [];
    smsTemplateStatusError.value = "";
    applyProvisionedSmsNames(smsTemplateStatus.value);
    await Swal.fire({ icon: "success", title: "انجام شد", text: data.message });
  } catch (error) {
    await Swal.fire({ icon: "error", title: "خطا", text: error.response?.data?.message || "تعریف قالب‌ها در SHSMS انجام نشد." });
  } finally {
    provisioningSmsTemplates.value = false;
  }
};
const profileFields = ref({ national_id: false, foreign_national_code: false, marriage_date: false, marital_status: false, education: false, father_name: false, second_phone: false, address: false, city: false, weight: false });
const educationOptions = ref(["سیکل", "دیپلم", "کاردانی", "لیسانس", "فوق لیسانس", "دکتری", "تحصیلات تکمیلی"]);
const addEducationOption = () => educationOptions.value.push("");
const removeEducationOption = index => {
  if (educationOptions.value.length > 1) educationOptions.value.splice(index, 1);
};
const followupConsultantPhoneRestricted = ref(false);
const patientFileLandingSuggestEnabled = ref(true);
const appointmentFileNumberLocked = ref(true);
const handleAppointmentFileNumberLockChange = async event => {
  const wantsLocked = Boolean(event?.target?.checked);
  if (wantsLocked) {
    appointmentFileNumberLocked.value = true;
    return;
  }

  const result = await Swal.fire({
    icon: 'warning',
    title: 'قفل شماره پرونده باز شود؟',
    html: '<p style="line-height:2;text-align:right">با بازکردن قفل، شماره پرونده به‌صورت دستی وارد می‌شود. مسئولیت انتخاب شماره صحیح و جلوگیری از تکرار یا تداخل شماره پرونده‌ها با شماست و سامانه ترتیب و هماهنگی شماره‌های دستی را تضمین نمی‌کند.</p>',
    showCancelButton: true,
    confirmButtonText: 'بله، قفل باز شود',
    cancelButtonText: 'انصراف؛ قفل بماند',
    confirmButtonColor: '#dc2626',
    reverseButtons: true
  });

  appointmentFileNumberLocked.value = !result.isConfirmed;
  if (event?.target) event.target.checked = appointmentFileNumberLocked.value;
};
const patientFieldOptions = [
  ['first_name','نام'],['last_name','نام خانوادگی'],['phone','شماره تماس'],['file_number','شماره پرونده'],['gender','جنسیت'],['birth_date','تاریخ تولد'],['area','محدوده سکونت'],['city','شهر'],['financial_status','وضعیت مالی'],['national_id','کد ملی'],['foreign_national_code','کد اتباع'],['father_name','نام پدر'],['marital_status','وضعیت تأهل'],['marriage_date','تاریخ ازدواج'],['education','تحصیلات'],['weight','وزن'],['second_phone','شماره تماس دوم'],['patient_history','تیپ شخصیتی'],['medical_history','سوابق پزشکی'],['address','آدرس']
].map(([key,label]) => ({ key,label }));
const landingFieldOptions = patientFieldOptions.filter(field => field.key !== 'file_number');
const patientFileLandingFields = ref(Object.fromEntries(landingFieldOptions.map(field => [field.key, true])));
const profileToggleFieldKeys = new Set(Object.keys(profileFields.value));
const alwaysVisiblePatientFieldKeys = new Set(
  patientFieldOptions.map(field => field.key).filter(key => !profileToggleFieldKeys.has(key))
);
const patientRequiredFields = ref(Object.fromEntries(patientFieldOptions.map(field => [field.key, false])));
const visiblePatientFieldOptions = computed(() => patientFieldOptions.filter(field => (
  alwaysVisiblePatientFieldKeys.has(field.key) || Boolean(profileFields.value[field.key])
)));
const syncRequiredFieldsWithProfile = () => {
  const next = { ...patientRequiredFields.value };
  for (const key of profileToggleFieldKeys) {
    if (profileFields.value[key]) {
      if (!(key in next)) next[key] = false;
    } else {
      next[key] = false;
    }
  }
  patientRequiredFields.value = next;
};
watch(profileFields, syncRequiredFieldsWithProfile, { deep: true });
const patientRequiredFieldsPayload = () => {
  const payload = {};
  for (const field of patientFieldOptions) {
    if (alwaysVisiblePatientFieldKeys.has(field.key) || profileFields.value[field.key]) {
      payload[field.key] = Boolean(patientRequiredFields.value[field.key]);
    } else {
      payload[field.key] = false;
    }
  }
  return payload;
};
const customerLevelColumns = [
  { key: "silver", label: "نقره‌ای" },
  { key: "blue", label: "آبی" },
  { key: "gold", label: "طلایی" }
];
const customerLevelCriteriaFields = [
  { key: "minPayment", toggle: "تعیین حداقل پرداخت", label: "حداقل پرداخت", setting: "min_period_amount", type: "amount" },
  { key: "visits", toggle: "تعیین حداقل مراجعه", label: "حداقل مراجعه", setting: "visit_count", type: "number" }
];
const customerLevelMonthOptions = Array.from({ length: 12 }, (_, index) => index + 1);
const makeCustomerLevelCriteria = () => Object.fromEntries(
  customerLevelColumns.map(level => [level.key, Object.fromEntries(customerLevelCriteriaFields.map(criterion => [
    criterion.key,
    Number(customerLevels.value?.[`${level.key}_${criterion.setting}`] || 0) > 0
  ]))])
);
const customerLevelPeriodModal = ref(null);
const customerLevels = ref({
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
  gold_visit_period_months: 3
});
const customerLevelCriteria = ref(makeCustomerLevelCriteria());
const appointmentColumns = ref({ payment_method: true, payment_account: true, payment_link: false, best_staff: false, photo_status: true });
const walletServices = ref([]);
const walletSettings = ref({ enabled: false, default_type: "percent", default_value: 0, expiry_days: 30, sms_enabled: true, sms_template_name: "", service_overrides: [] });
const openWalletSmsSettings = async () => {
  activeSection.value = "sms";
  await nextTick();
  document.getElementById("referral-reward-sms")?.scrollIntoView({ behavior: "smooth", block: "start" });
};
const addWalletServiceRule = () => walletSettings.value.service_overrides.push({ service_id: 0, service_name: "", type: "percent", value: 0 });
const syncWalletServiceName = rule => { rule.service_name = walletServices.value.find(item => Number(item.id) === Number(rule.service_id))?.name || ""; };
const clinicWeekDays = [
  { key: "saturday", label: "شنبه" },
  { key: "sunday", label: "یکشنبه" },
  { key: "monday", label: "دوشنبه" },
  { key: "tuesday", label: "سه‌شنبه" },
  { key: "wednesday", label: "چهارشنبه" },
  { key: "thursday", label: "پنجشنبه" },
  { key: "friday", label: "جمعه" }
];
const defaultDayTimes = () => Object.fromEntries(clinicWeekDays.map(day => [day.key, { start: "09:00", end: "17:00" }]));
const clinicSchedule = ref({
  active_days: ["saturday", "monday", "wednesday"],
  interval_minutes: 15,
  day_times: defaultDayTimes()
});
const savedClinicActiveDays = ref(["saturday", "monday", "wednesday"]);
const company = ref({ name: "", about: "", logoFile: null, logoUrl: "", address: "", instagram_url: "", phone: "", location_url: "", latitude: null, longitude: null });
const clinicMapElement = ref(null);
let clinicMap = null;
let clinicMapMarker = null;
const defaultClinicCoordinates = [35.6892, 51.3890];
const updateClinicLocation = (latitude, longitude) => {
  company.value.latitude = Number(latitude.toFixed(6));
  company.value.longitude = Number(longitude.toFixed(6));
  company.value.location_url = `https://www.google.com/maps?q=${company.value.latitude},${company.value.longitude}`;
  if (clinicMapMarker) clinicMapMarker.setLatLng([company.value.latitude, company.value.longitude]);
  else if (clinicMap) clinicMapMarker = L.marker([company.value.latitude, company.value.longitude]).addTo(clinicMap);
};
const ensureClinicMap = async () => {
  await nextTick();
  if (!clinicMapElement.value || clinicMap) return;
  const latitude = Number(company.value.latitude);
  const longitude = Number(company.value.longitude);
  const hasCoordinates = company.value.latitude !== null
    && company.value.longitude !== null
    && company.value.latitude !== ''
    && company.value.longitude !== ''
    && Number.isFinite(latitude)
    && Number.isFinite(longitude);
  const coordinates = hasCoordinates ? [latitude, longitude] : defaultClinicCoordinates;
  clinicMap = L.map(clinicMapElement.value).setView(coordinates, hasCoordinates ? 15 : 11);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(clinicMap);
  clinicMap.on('click', (event) => updateClinicLocation(event.latlng.lat, event.latlng.lng));
  if (hasCoordinates) updateClinicLocation(latitude, longitude);
};
const clearClinicLocation = () => {
  company.value.latitude = null;
  company.value.longitude = null;
  company.value.location_url = '';
  if (clinicMapMarker && clinicMap) clinicMap.removeLayer(clinicMapMarker);
  clinicMapMarker = null;
};
const destroyClinicMap = () => {
  if (clinicMap) {
    clinicMap.remove();
    clinicMap = null;
  }
  clinicMapMarker = null;
};
watch(openAccordion, (accordion) => {
  if (accordion === 'company') ensureClinicMap();
  else destroyClinicMap();
});
onBeforeUnmount(destroyClinicMap);
const makePasswordRow = () => ({
  id: null,
  user: "",
  nickname: "",
  mobile: "",
  pass: "",
  gender: "female",
  access_blocked: false,
  can_view_personal_report: true,
  is_project_owner: false,
  custom_password: false,
  showPassword: false,
  role_ids: [],
  profile_photo_path: null,
  profile_thumbnail_path: null,
  profile_photo_url: null,
  profile_thumbnail_url: null,
  avatar_url: null
});
const passwords = ref([makePasswordRow()]);
const roles = ref([]);
const deletingUserId = ref(null);
const genderOptions = [
  { value: "female", label: "زن" },
  { value: "male", label: "مرد" }
];
const normalizeDigits = (value) => String(value ?? "")
  .replace(/[۰-۹]/g, digit => String("۰۱۲۳۴۵۶۷۸۹".indexOf(digit)))
  .replace(/[٠-٩]/g, digit => String("٠١٢٣٤٥٦٧٨٩".indexOf(digit)));
const plainNumber = (value) => {
  const normalized = normalizeDigits(value).replace(/[^\d]/g, "");
  return normalized ? Number(normalized) : 0;
};
const formatThousands = (value) => plainNumber(value).toLocaleString("en-US");
const setCustomerLevelAmount = (key, value) => {
  customerLevels.value[key] = plainNumber(value);
};
const toggleCustomerLevelCriterion = (level, criterion) => {
  const open = !customerLevelCriteria.value[level][criterion];
  customerLevelCriteria.value[level][criterion] = open;
  // معیار بسته نباید پنهانی در محاسبه بماند.
  if (!open) {
    const field = customerLevelCriteriaFields.find(item => item.key === criterion);
    if (field) customerLevels.value[`${level}_${field.setting}`] = 0;
  }
};

const defaultSatisfactionOptions = [
  { value: "excellent", label: "عالی", score: 5 },
  { value: "good", label: "خوب", score: 4 },
  { value: "average", label: "متوسط", score: 3 },
  { value: "bad", label: "بد", score: 2 },
  { value: "weak", label: "ضعیف", score: 1 }
];
const makeSatisfactionOptions = (savedOptions = []) => defaultSatisfactionOptions.map(defaultOption => {
  const savedOption = Array.isArray(savedOptions)
    ? savedOptions.find(option => option?.value === defaultOption.value)
    : null;
  return {
    value: defaultOption.value,
    defaultLabel: defaultOption.label,
    label: typeof savedOption?.label === "string" ? savedOption.label : defaultOption.label,
    active: savedOption?.active !== false,
    score: Number(savedOption?.score || defaultOption.score)
  };
});
const makeSatisfactionQuestion = (title = "", type = "rating") => ({
  id: `satisfaction-${Date.now()}-${Math.random().toString(16).slice(2)}`,
  title,
  type,
  required: type !== "textarea",
  options: makeSatisfactionOptions(),
  previewValue: "",
  previewText: ""
});
const defaultSatisfactionQuestions = () => [
  makeSatisfactionQuestion("طرز برخورد پرسنل چطور بود ؟"),
  makeSatisfactionQuestion("طرز برخورد پزشک چطور بود ؟"),
  makeSatisfactionQuestion("نظافت مجموعه چطور بود ؟"),
  makeSatisfactionQuestion("آیا محیط مجموعه آرامبخش بود ؟"),
  makeSatisfactionQuestion("آیا مجدد ما را انتخاب میکنید ؟"),
  makeSatisfactionQuestion("توضیحات:", "textarea")
];
const satisfactionQuestions = ref(defaultSatisfactionQuestions());
const satisfactionTitle = ref("نظرسنجی کلینیک");
const satisfactionIntroText = ref("از اینکه ما را برای مراقبت از سلامتتان انتخاب کردید، صمیمانه سپاسگزاریم. با پاسخ به چند سؤال کوتاه به ما کمک می‌کنید بهتر شویم.");
const satisfactionCompletionText = ref("پاسخ‌های شما با موفقیت ثبت شد. از همراهی شما سپاسگزاریم.");
const satisfactionSaveMessage = ref("");
const satisfactionIntegration = ref({ enabled: false, page_url: "" });
const satisfactionIntegrationSaved = ref({ enabled: false, page_url: "" });
const satisfactionIntegrationMessage = ref("");
const satisfactionIntegrationSaving = ref(false);
const satisfactionSwaggerUrl = `${window.location.origin}/api/public/satisfaction/integration/swagger`;
const draggedSatisfactionIndex = ref(null);

const satisfactionPayload = () => {
  const payload = satisfactionQuestions.value.map(({ id, title, type, required, options }) => ({
    id,
    title,
    type,
    required,
    options: makeSatisfactionOptions(options).map(({ value, label, active, score }) => ({ value, label, active, score }))
  }));
  return { title: satisfactionTitle.value || "نظرسنجی کلینیک", intro_text: satisfactionIntroText.value, completion_text: satisfactionCompletionText.value, questions: payload };
};
const addSatisfactionQuestion = () => {
  satisfactionQuestions.value.push(makeSatisfactionQuestion("سوال جدید", "rating"));
};
const removeSatisfactionQuestion = (index) => {
  if (satisfactionQuestions.value.length === 1) return;
  satisfactionQuestions.value.splice(index, 1);
};
const moveSatisfactionQuestion = (index, direction) => {
  const nextIndex = index + direction;
  if (nextIndex < 0 || nextIndex >= satisfactionQuestions.value.length) return;
  const rows = [...satisfactionQuestions.value];
  const [item] = rows.splice(index, 1);
  rows.splice(nextIndex, 0, item);
  satisfactionQuestions.value = rows;
};
const startSatisfactionDrag = (index, event) => {
  draggedSatisfactionIndex.value = index;
  if (event?.dataTransfer) {
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", String(index));
  }
};
const dropSatisfactionQuestion = (targetIndex) => {
  const fromIndex = draggedSatisfactionIndex.value;
  if (fromIndex === null || fromIndex === targetIndex) return;
  const rows = [...satisfactionQuestions.value];
  const [item] = rows.splice(fromIndex, 1);
  rows.splice(targetIndex, 0, item);
  satisfactionQuestions.value = rows;
  draggedSatisfactionIndex.value = null;
};
const resetSatisfactionDefaults = () => {
  satisfactionQuestions.value = defaultSatisfactionQuestions();
  satisfactionTitle.value = "نظرسنجی کلینیک";
  satisfactionIntroText.value = "از اینکه ما را برای مراقبت از سلامتتان انتخاب کردید، صمیمانه سپاسگزاریم. با پاسخ به چند سؤال کوتاه به ما کمک می‌کنید بهتر شویم.";
  satisfactionCompletionText.value = "پاسخ‌های شما با موفقیت ثبت شد. از همراهی شما سپاسگزاریم.";
  satisfactionSaveMessage.value = "فرم به سوال‌های پیش‌فرض برگشت.";
};
const saveSatisfactionSettings = async () => {
  try {
    const { data } = await axios.put('/api/settings/satisfaction', satisfactionPayload());
    satisfactionSaveMessage.value = data.message || "فرم رضایت‌مندی ذخیره شد.";
  } catch (error) {
    satisfactionSaveMessage.value = error.response?.data?.message || "ذخیره فرم انجام نشد.";
  }
};
const saveSatisfactionIntegration = async () => {
  satisfactionIntegrationSaving.value = true;
  satisfactionIntegrationMessage.value = "";
  try {
    const { data } = await axios.put('/api/settings/satisfaction/integration', satisfactionIntegration.value);
    satisfactionIntegration.value = data.integration;
    satisfactionIntegrationSaved.value = { ...data.integration };
    satisfactionIntegrationMessage.value = data.message;
  } catch (error) {
    satisfactionIntegrationMessage.value = error.response?.data?.message || "ذخیره تنظیمات اتصال انجام نشد.";
  } finally {
    satisfactionIntegrationSaving.value = false;
  }
};

// «ارتباط با VoIP»: token the call-center panel uses to read this clinic's patient files
const voip = ref({ tenant_id: "", enabled: false, incoming_calls_enabled: false, token: "", created_at: "" });
const voipRecording = ref({ url: "", username: "", password: "", has_password: false });
const voipRecordingSaving = ref(false);
const voipRecordingMessage = ref("");
async function loadVoipRecording() {
  try {
    const { data } = await axios.get("/api/settings/voip/recordings");
    voipRecording.value = { ...data, password: "" };
  } catch {
    voipRecordingMessage.value = "دریافت تنظیمات مکالمات ضبط‌شده انجام نشد.";
  }
}
async function saveVoipRecording() {
  voipRecordingSaving.value = true;
  voipRecordingMessage.value = "";
  try {
    const { url, username, password } = voipRecording.value;
    const { data } = await axios.put("/api/settings/voip/recordings", { url, username, password });
    voipRecording.value = { ...data, password: "" };
    voipRecordingMessage.value = "ذخیره شد.";
  } catch (error) {
    voipRecordingMessage.value = Object.values(error.response?.data?.errors || {})[0]?.[0] || error.response?.data?.message || "ذخیره انجام نشد.";
  } finally {
    voipRecordingSaving.value = false;
  }
}
const voipSaving = ref(false);
const voipMessage = ref("");
const voipOrigin = window.location.origin;
const voipIncomingUrl = computed(() => voip.value.tenant_id
  ? `${voipOrigin}/external-api/voip/v1/call-events/${encodeURIComponent(voip.value.tenant_id)}`
  : '');
const voipIncomingIsLocal = ['localhost', '127.0.0.1', '::1'].includes(window.location.hostname) || window.location.hostname.endsWith('.localhost');
const voipCalls = ref([]);
const voipCallsLoading = ref(false);
const voipCallsError = ref("");
const voipUsers = ref([]);
const voipUsersError = ref("");
const voipUserSaving = ref(null);
const loadVoipUsers = async () => {
  voipUsersError.value = "";
  try {
    const { data } = await axios.get('/api/settings/voip/incoming-calls/users');
    voipUsers.value = data.users || [];
  } catch (error) {
    voipUsersError.value = error.response?.data?.message || "فهرست کاربران خوانده نشد.";
  }
};
const setVoipUserIncomingCalls = async (item, enabled) => {
  const previous = item.incoming_calls_enabled;
  item.incoming_calls_enabled = enabled;
  voipUserSaving.value = item.id;
  voipMessage.value = "";
  try {
    const { data } = await axios.put(`/api/settings/voip/incoming-calls/users/${item.id}`, { enabled });
    item.incoming_calls_enabled = Boolean(data.incoming_calls_enabled);
    voipMessage.value = data.message;
  } catch (error) {
    item.incoming_calls_enabled = previous;
    voipMessage.value = error.response?.data?.message || "ذخیرهٔ تنظیم این کاربر انجام نشد.";
  } finally {
    voipUserSaving.value = null;
  }
};
const formatVoipCallTime = (value) => value ? new Date(value).toLocaleString("fa-IR", { dateStyle: "short", timeStyle: "short" }) : "—";
let voipCallsTimer;
const voipCreatedAt = computed(() => voip.value.created_at ? new Date(voip.value.created_at).toLocaleString("fa-IR", { dateStyle: "medium", timeStyle: "short" }) : "");
const loadVoip = async () => {
  try {
    const { data } = await axios.get('/api/settings/voip');
    voip.value = data.voip;
    if (voip.value.incoming_calls_enabled) {
      loadVoipCalls();
      loadVoipUsers();
    }
  } catch {
    voipMessage.value = "تنظیمات ارتباط با VoIP خوانده نشد.";
  }
};
const setVoipEnabled = async (enabled) => {
  voipSaving.value = true;
  voipMessage.value = "";
  try {
    const { data } = await axios.put('/api/settings/voip', { enabled });
    voip.value = data.voip;
    voipMessage.value = data.message;
  } catch (error) {
    voipMessage.value = error.response?.data?.message || "ذخیره انجام نشد.";
  } finally {
    voipSaving.value = false;
  }
};
const setIncomingCallsEnabled = async (enabled) => {
  voipSaving.value = true;
  voipMessage.value = "";
  try {
    const { data } = await axios.put('/api/settings/voip/incoming-calls', { enabled });
    voip.value = data.voip;
    voipMessage.value = data.message;
    if (enabled) {
      loadVoipCalls();
      loadVoipUsers();
    } else voipCalls.value = [];
  } catch (error) {
    voipMessage.value = error.response?.data?.message || "ذخیره تنظیمات تماس‌های ورودی انجام نشد.";
  } finally {
    voipSaving.value = false;
  }
};
const loadVoipCalls = async () => {
  if (activeSection.value !== 'voip' || !voip.value.incoming_calls_enabled) return;
  voipCallsLoading.value = true;
  voipCallsError.value = "";
  try {
    const { data } = await axios.get('/api/settings/voip/incoming-calls');
    voipCalls.value = data.calls || [];
  } catch (error) {
    voipCallsError.value = error.response?.data?.message || "فهرست تماس‌ها خوانده نشد.";
  } finally {
    voipCallsLoading.value = false;
  }
};
const makeVoipToken = async () => {
  if (voip.value.token) {
    const result = await Swal.fire({
      icon: "warning",
      title: "ساخت توکن جدید؟",
      text: "توکن فعلی دیگر کار نمی‌کند و باید توکن جدید را در پنل مرکز تماس وارد کنید.",
      showCancelButton: true,
      confirmButtonText: "بله، بساز",
      cancelButtonText: "انصراف"
    });
    if (!result.isConfirmed) return;
  }
  voipSaving.value = true;
  voipMessage.value = "";
  try {
    const { data } = await axios.post('/api/settings/voip/token');
    voip.value = data.voip;
    voipMessage.value = data.message;
  } catch (error) {
    voipMessage.value = error.response?.data?.message || "ساخت توکن انجام نشد.";
  } finally {
    voipSaving.value = false;
  }
};
const copyVoip = async (text) => {
  try {
    await navigator.clipboard.writeText(text);
    await Swal.fire({ icon: "success", title: "کپی شد", timer: 1100, showConfirmButton: false });
  } catch {
    await Swal.fire({ icon: "info", title: "کپی نشد", text: "متن را از کادر انتخاب و کپی کنید." });
  }
};
watch(activeSection, (section) => { if (section === "voip") { loadVoip(); loadVoipRecording(); } }, { immediate: true });
watch(activeSection, (section) => { if (section === "sms") loadSmsTemplateStatus(); }, { immediate: true });
onMounted(() => { voipCallsTimer = window.setInterval(() => {
  if (activeSection.value === 'voip' && voip.value.incoming_calls_enabled && !voipCallsLoading.value) loadVoipCalls();
}, 5000); });
onBeforeUnmount(() => window.clearInterval(voipCallsTimer));

// بخش دسترسی‌ها
const accessSections = ref([
  { title: "پرونده ها", permissions: ["کل پرونده", "تشکیل پرونده", "ثبت خدمات", "جستجو"], people: [{ name: "", selected_permissions: [] }] },
  { title: "وقت دهی", permissions: ["کل وقت دهی", "گزارش درآمد", "مشاور", "پیامک", "خدمات", "افزودن روز"], people: [{ name: "", selected_permissions: [] }] },
  { title: "پیگیری", permissions: ["کل پیگیری", "ایجاد کمپین", "مشاهده جدول"], people: [{ name: "", selected_permissions: [] }] },
  { title: "گزارش", permissions: ["کل گزارش", "سود و هزینه ها", "وقت دهی", "تبلیغات", "پرسنل", "پزشک", "مجموعه", "بدهکاران"], people: [{ name: "", selected_permissions: [] }] },
  { title: "خدمات", permissions: ["کل خدمات", "هزینه", "قیمت", "تعداد", "حداقل موجودی", "موجودی", "جدول"], people: [{ name: "", selected_permissions: [] }] },
  { title: "زیبایار", permissions: ["کل زیبایار", "ایجاد برنامه زیبایی", "فیلتر تاریخ", "مشاهده پرونده"], people: [{ name: "", selected_permissions: [] }] },
  { title: "منابع", permissions: ["کل منابع", "پزشک", "پرسنل", "مطب ها", "کانال ها"], people: [{ name: "", selected_permissions: [] }] },
  { title: "تیکت", permissions: ["کل تیکت", "افزودن تیکت", "تیکت های فعال", "تیکت های انجام شده", "تیکت های انجام نشده", "حذف تیکت"], people: [{ name: "", selected_permissions: [] }] },
  { title: "هزینه‌ها", permissions: [" کل هزینه‌ها"], people: [{ name: "", selected_permissions: [] }] },
  { title: "حضور غیاب", permissions: [" کل حضور غیاب", " افزودن پرسنل", " افزودن ماه", " تنظیمات ماه", " حذف ماه", " حذف مبلغ"], people: [{ name: "", selected_permissions: [] }] },
  { title: "تنظیمات", permissions: ["کل تنظیمات"], people: [{ name: "", selected_permissions: [] }] }
]);

const toggleSection = (section) => {
  if (!canOpenTab(section)) return;
  activeSection.value = activeSection.value === section ? "" : section;
  openAccordion.value = "";
};

const toggleAccordion = (name) => {
  openAccordion.value = openAccordion.value === name ? "" : name;
};

const addPassword = () => { passwords.value.push(makePasswordRow()); };
const removePassword = () => { if (passwords.value.length > 1) passwords.value.pop(); };
const isCurrentUserRow = (item) => !!item?.id && Number(item.id) === Number(props.currentUser?.id);
const toggleAccessBlocked = async (item) => {
  if (item.is_project_owner) {
    await Swal.fire({ icon: "warning", title: "مجاز نیست", text: "دسترسی مالک پروژه را نمی‌توان بست." });
    return;
  }
  if (isCurrentUserRow(item)) {
    await Swal.fire({ icon: "warning", title: "مجاز نیست", text: "نمی‌توانید دسترسی حساب خودتان را ببندید." });
    return;
  }

  if (item.access_blocked) {
    item.access_blocked = false;
    await saveInternalSettings(false);
    await Swal.fire({ icon: "success", title: "دسترسی باز شد", timer: 1300, showConfirmButton: false });
    return;
  }

  const result = await Swal.fire({
    icon: "warning",
    title: "آیا از بستن دسترسی کاربر اطمینان دارید؟",
    text: "با بستن دسترسی، این کاربر امکان ورود به سیستم را ندارد و اگر وارد باشد از حساب خارج می‌شود.",
    showCancelButton: true,
    confirmButtonText: "بله، دسترسی بسته شود",
    cancelButtonText: "انصراف",
    confirmButtonColor: "#dc2626",
    cancelButtonColor: "#64748b"
  });

  if (!result.isConfirmed) return;
  item.access_blocked = true;
  const saved = await saveInternalSettings(false);
  if (saved) {
    await Swal.fire({ icon: "success", title: "دسترسی بسته شد", timer: 1500, showConfirmButton: false });
  } else {
    item.access_blocked = false;
  }
};
const customerLevelPayload = () => Object.fromEntries(
  Object.entries(customerLevels.value).map(([key, value]) => [
    key,
    key.endsWith("_amount") ? plainNumber(value) : Number(value || 0)
  ])
);

watch(
  () => props.enabledFeatures,
  () => {
    if (activeSection.value === "satisfaction" && !featureEnabled("satisfaction")) {
      activeSection.value = firstAllowedTab();
    }
  },
  { deep: true },
);

const addPaymentMethodRow = () => paymentMethodRows.value.push({ name: "", cash: false });
const removePaymentMethodRow = (index) => {
  if (paymentMethodRows.value.length > 1) paymentMethodRows.value.splice(index, 1);
};
const addPaymentAccountRow = () => paymentAccountRows.value.push({ name: "" });
const removePaymentAccountRow = (index) => {
  if (paymentAccountRows.value.length > 1) paymentAccountRows.value.splice(index, 1);
};
const addPaymentOptionRow = (rows) => rows.push({ name: "" });
const removePaymentOptionRow = (rows, index) => {
  if (rows.length > 1) rows.splice(index, 1);
};
const paymentRowNames = (rows) => rows.map(row => row.name.trim()).filter(Boolean);

const fetchPaymentOptions = async () => {
  try {
    const response = await fetch("/api/payment-options");
    if (!response.ok) throw new Error();
    const data = await response.json();
    if (Array.isArray(data.methods) && data.methods.length) {
      const cashMethods = Array.isArray(data.cash_methods) ? data.cash_methods : null;
      paymentMethodRows.value = data.methods.map(name => ({ name, cash: cashMethods ? cashMethods.includes(name) : isAutoCashMethod(name) }));
    }
    if (data.cash_account) paymentCashAccount.value = data.cash_account;
    if (Array.isArray(data.accounts) && data.accounts.length) {
      paymentAccountRows.value = data.accounts.map(name => ({ name }));
    }
    if (Array.isArray(data.service_categories) && data.service_categories.length) {
      serviceCategoryRows.value = data.service_categories.map(name => ({ name }));
    }
    if (Array.isArray(data.service_types) && data.service_types.length) {
      serviceTypeRows.value = data.service_types.map(name => ({ name }));
    }
    if (Array.isArray(data.service_statuses) && data.service_statuses.length) {
      serviceStatusRows.value = data.service_statuses.map(name => ({ name }));
    }
  } catch {
    paymentSaveError.value = true;
    paymentSaveMessage.value = "دریافت تنظیمات پرداخت انجام نشد.";
  }
};

const savePaymentOptions = async () => {
  const methods = paymentRowNames(paymentMethodRows.value);
  const accounts = paymentRowNames(paymentAccountRows.value);
  const service_categories = paymentRowNames(serviceCategoryRows.value);
  const service_types = paymentRowNames(serviceTypeRows.value);
  const service_statuses = paymentRowNames(serviceStatusRows.value);
  if (!methods.length || !accounts.length) {
    paymentSaveError.value = true;
    paymentSaveMessage.value = "حداقل یک روش پرداخت و یک حساب واریز وارد کنید.";
    return;
  }

  savingPayments.value = true;
  paymentSaveMessage.value = "";
  paymentSaveError.value = false;
  try {
    const response = await fetch("/api/payment-options", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({
        methods, accounts, service_categories, service_types, service_statuses,
        cash_methods: paymentMethodRows.value.filter(row => row.cash && row.name.trim()).map(row => row.name.trim()),
        cash_account: String(paymentCashAccount.value || "").trim() || DEFAULT_CASH_ACCOUNT,
      })
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || "ذخیره انجام نشد.");
    paymentSaveMessage.value = "تنظیمات پرداخت با موفقیت ذخیره شد.";
    await fetchPaymentOptions();
  } catch (error) {
    paymentSaveError.value = true;
    paymentSaveMessage.value = error.message || "ذخیره تنظیمات پرداخت انجام نشد.";
  } finally {
    savingPayments.value = false;
  }
};

const addPerson = (index) => { accessSections.value[index].people.push({ name: "", selected_permissions: [] }); };
const removePerson = (index) => { if (accessSections.value[index].people.length > 1) accessSections.value[index].people.pop(); };

const handleLogoUpload = async (event) => {
  const file = event.target.files[0];
  if (file) {
    company.value.logoFile = file;
    const formData = new FormData();
    formData.append('logo', file);
    try {
      const { data } = await axios.post('/api/settings/company-logo', formData);
      company.value.logoUrl = data.logo || '';
      satisfactionSaveMessage.value = data.message || 'لوگوی مجموعه ذخیره شد.';
      window.dispatchEvent(new CustomEvent('app:clinic-branding', {
        detail: {
          clinic_name: company.value.name || '',
          clinic_logo: company.value.logoUrl || '',
        },
      }));
    } catch (error) {
      await Swal.fire({ icon:'error', title:'آپلود لوگو انجام نشد', text:error.response?.data?.message || 'فایل لوگو معتبر نیست.' });
    }
  }
};

const userAvatar = avatarUrl;
const userInitial = (item) => avatarInitial(item);

const makeSquareWebp = async (file, size, quality, fileName) => {
  const imageUrl = URL.createObjectURL(file);
  const image = new Image();
  image.src = imageUrl;
  await new Promise((resolve, reject) => {
    image.onload = resolve;
    image.onerror = reject;
  });

  const canvas = document.createElement("canvas");
  canvas.width = size;
  canvas.height = size;
  const context = canvas.getContext("2d");
  const side = Math.min(image.width, image.height);
  const sourceX = (image.width - side) / 2;
  const sourceY = (image.height - side) / 2;
  context.drawImage(image, sourceX, sourceY, side, side, 0, 0, size, size);
  URL.revokeObjectURL(imageUrl);

  const blob = await new Promise(resolve => canvas.toBlob(resolve, "image/webp", quality));
  return new File([blob], fileName, { type: "image/webp" });
};

const makeSmsTemplate = () => ({
  id: `template-${Date.now()}-${Math.random().toString(16).slice(2)}`,
  title: "",
  category: "general",
  content: "",
  guide_text: "",
  active: true
});

const addSmsTemplate = () => {
  smsSettings.value.templates.push(makeSmsTemplate());
};
const addLeadRecipient = () => {
  const number = leadRecipientDraft.value.replace(/\D/g, "");
  if (!/^09\d{9}$/.test(number)) {
    Swal.fire({ icon: "warning", title: "شماره معتبر نیست", text: "شماره موبایل را به‌صورت 11 رقمی و با 09 وارد کنید." });
    return;
  }
  if (!smsSettings.value.lead_alerts.recipients.includes(number)) smsSettings.value.lead_alerts.recipients.push(number);
  leadRecipientDraft.value = "";
};
const toggleAllLeadAlerts = (checked) => {
  leadAlertKeys.forEach(key => {
    smsSettings.value.lead_alerts[key] = checked;
  });
};
const handleBirthdayAutomationToggle = async () => {
  if (!birthdaySmsAutomation.value.enabled || birthdaySmsTemplateReady.value) return;
  birthdaySmsAutomation.value.enabled = false;
  const result = await Swal.fire({
    icon: "warning",
    title: "الگوی پیامک فعال نیست",
    text: "ابتدا در بخش پیامک، الگوی تبریک تولد را فعال و نام الگوی SHSMS را وارد کنید.",
    showCancelButton: true,
    confirmButtonText: "رفتن به تنظیمات پیامک",
    cancelButtonText: "بستن"
  });
  if (result.isConfirmed) activeSection.value = "sms";
};

const removeSmsTemplate = async (index) => {
  const template = smsSettings.value.templates[index];
  const result = await Swal.fire({
    icon: "warning",
    title: "حذف الگوی پیامک",
    text: `الگوی «${template.title || "بدون عنوان"}» حذف شود؟`,
    showCancelButton: true,
    confirmButtonText: "بله، حذف شود",
    cancelButtonText: "انصراف",
    confirmButtonColor: "#dc2626",
    reverseButtons: true
  });

  if (result.isConfirmed) smsSettings.value.templates.splice(index, 1);
};

const appendSmsVariable = (template, variable) => {
  const guide = template.guide_text || "";
  const separator = guide && !guide.endsWith(" ") ? " " : "";
  template.guide_text = `${guide}${separator}${variable}`;
};

// ۱. دریافت اطلاعات از لاراول هنگام لود صفحه
const fetchSettings = async () => {
  try {
    const res = await fetch(`/api/settings?_fresh=${Date.now()}`, {
      cache: "no-store",
      headers: { "Accept": "application/json" }
    });
    if (!res.ok) throw new Error();
    const data = await res.json();

    if (data.sms) sms.value = data.sms;
    if (data.sms_settings) {
      smsSettings.value.provider = data.sms_settings.provider || "shsms";
      smsSettings.value.api_token = "";
      smsSettings.value.account_configured = Boolean(data.sms_settings.account_configured);
      smsSettings.value.editing_api_token = false;
      smsSettings.value.clinic_info = { address: "", instagram_url: "", phone: "", location_url: "", ...(data.sms_settings.clinic_info || {}) };
      smsSettings.value.birthday = data.sms_settings.birthday || { enabled: false, content: "", guide_text: "پارامترها: {name}، {clinic}" };
      smsSettings.value.lead_alerts = { ...smsSettings.value.lead_alerts, ...(data.sms_settings.lead_alerts || {}) };
      smsSettings.value.templates = (data.sms_settings.templates || []).map((template, index) => ({
        id: template.id || `template-loaded-${index}`,
        title: template.title || "",
        group: template.group || "سایر پیامک‌ها",
        category: template.category || "general",
        content: template.content || "",
        parameters: Array.isArray(template.parameters) ? template.parameters : [],
        active: template.active !== false
      }));
    }
    if (data.birthday_sms_automation) {
      birthdaySmsAutomation.value = {
        enabled: Boolean(data.birthday_sms_automation.enabled),
        timing: data.birthday_sms_automation.timing === "days_before" ? "days_before" : "same_day",
        days_before: Math.max(1, Number(data.birthday_sms_automation.days_before || 1))
      };
    }
    if (data.profile_fields) profileFields.value = data.profile_fields;
    if (Array.isArray(data.education_options) && data.education_options.length) educationOptions.value = [...data.education_options];
    followupConsultantPhoneRestricted.value = Boolean(data.followup_consultant_phone_restricted);
    patientFileLandingSuggestEnabled.value = data.patient_file_landing_suggest_enabled !== false;
    appointmentFileNumberLocked.value = data.appointment_file_number_locked !== false;
    if (data.patient_required_fields) patientRequiredFields.value = { ...patientRequiredFields.value, ...data.patient_required_fields };
    if (data.patient_file_landing_fields && typeof data.patient_file_landing_fields === 'object') {
      patientFileLandingFields.value = {
        ...Object.fromEntries(landingFieldOptions.map(field => [field.key, true])),
        ...Object.fromEntries(
          Object.entries(data.patient_file_landing_fields).map(([key, value]) => [key, Boolean(value)])
        ),
      };
    }
    syncRequiredFieldsWithProfile();
    if (data.customer_levels) customerLevels.value = { ...customerLevels.value, ...data.customer_levels };
    customerLevels.value = customerLevelPayload();
    customerLevelCriteria.value = makeCustomerLevelCriteria();
    if (data.appointment_columns) appointmentColumns.value = { ...appointmentColumns.value, ...data.appointment_columns };
    if (data.wallet_settings) {
      const stored = data.wallet_settings;
      walletSettings.value = {
        ...walletSettings.value,
        ...stored,
        sms_template_name: String(stored.sms_template_name || "").trim(),
        sms_enabled: Object.prototype.hasOwnProperty.call(stored, "sms_enabled") ? Boolean(stored.sms_enabled) : Boolean(String(stored.sms_template_name || "").trim()),
        service_overrides: Array.isArray(stored.service_overrides) ? stored.service_overrides : []
      };
    }
    walletServices.value = Array.isArray(data.wallet_services) ? data.wallet_services : [];
    if (data.clinic_schedule) {
      clinicSchedule.value = {
        ...clinicSchedule.value,
        ...data.clinic_schedule,
        day_times: { ...defaultDayTimes(), ...(data.clinic_schedule.day_times || {}) }
      };
      savedClinicActiveDays.value = [...(clinicSchedule.value.active_days || [])];
    }
    if (data.company) {
      company.value.name = data.company.name;
      company.value.about = data.company.about;
      company.value.logoUrl = data.company.logo;
      company.value.address = data.company.address || '';
      company.value.instagram_url = data.company.instagram_url || '';
      company.value.phone = data.company.phone || '';
      company.value.location_url = data.company.location_url || '';
      company.value.latitude = data.company.latitude === '' || data.company.latitude === null ? null : Number(data.company.latitude);
      company.value.longitude = data.company.longitude === '' || data.company.longitude === null ? null : Number(data.company.longitude);
      if (openAccordion.value === 'company') ensureClinicMap();
    }
    if (data.users && data.users.length) {
      passwords.value = data.users.map(u => ({
        id: u.id,
        user: u.user,
        nickname: u.nickname || "",
        mobile: u.mobile || "",
        pass: "",
        // رمز فعلی قابل بازیابی نیست و تنها با انتخاب «تغییر کلمه عبور» نمایش داده می‌شود.
        custom_password: false,
        gender: u.gender || "",
        access_blocked: Boolean(u.access_blocked),
        can_view_personal_report: u.can_view_personal_report !== false,
        is_project_owner: Boolean(u.is_project_owner),
        showPassword: false,
        role_ids: [...(u.role_ids || [])],
        profile_photo_path: u.profile_photo_path || null,
        profile_thumbnail_path: u.profile_thumbnail_path || null,
        profile_photo_url: u.profile_photo_url || null,
        profile_thumbnail_url: u.profile_thumbnail_url || null,
        avatar_url: u.avatar_url || null
      }));
    }
    if (data.satisfaction_form?.questions?.length) {
      satisfactionTitle.value = data.satisfaction_form.title || "نظرسنجی کلینیک";
      satisfactionIntroText.value = data.satisfaction_form.intro_text || "";
      satisfactionCompletionText.value = data.satisfaction_form.completion_text || "";
      satisfactionQuestions.value = data.satisfaction_form.questions.map(question => ({
        ...makeSatisfactionQuestion(), ...question,
        type: ["rating", "textarea", "text"].includes(question.type) ? question.type : "rating",
        options: makeSatisfactionOptions(question.options)
      }));
    }
    if (data.satisfaction_integration) {
      satisfactionIntegration.value = { ...data.satisfaction_integration };
      satisfactionIntegrationSaved.value = { ...data.satisfaction_integration };
    }
    if (data.roles) roles.value = data.roles;
    if (data.access_sections && data.access_sections.length) {
      accessSections.value = data.access_sections;
    }
  } catch (e) {
    console.error("خطا در دریافت تنظیمات:", e);
  }
};

const warnDisabledWeekdaysWithFutureAppointments = async () => {
  const previous = new Set(savedClinicActiveDays.value || []);
  const next = new Set(clinicSchedule.value.active_days || []);
  const removed = [...previous].filter(day => !next.has(day));
  if (!removed.length) return true;

  try {
    const { data } = await axios.post('/api/settings/clinic-schedule/disable-preview', { weekdays: removed });
    if (!data?.has_future_appointments) return true;

    const dayLines = (data.days || [])
      .map(item => `${item.label}: ${Number(item.future_appointments || 0).toLocaleString('fa-IR')} نوبت آینده`)
      .join('<br>');
    const result = await Swal.fire({
      icon: 'warning',
      title: 'نوبت‌های آینده روی روزهای غیرفعال',
      html: `${dayLines}<br><br>${data.message || 'نوبت‌های آینده حذف نمی‌شوند؛ فقط نوبت‌دهی جدید از این لحظه بسته می‌شود.'}`,
      showCancelButton: true,
      confirmButtonText: 'ذخیره با آگاهی',
      cancelButtonText: 'انصراف',
      confirmButtonColor: '#d97706',
      reverseButtons: true
    });
    return result.isConfirmed;
  } catch (error) {
    const result = await Swal.fire({
      icon: 'warning',
      title: 'بررسی نوبت‌های آینده انجام نشد',
      text: error?.response?.data?.message || 'می‌توانید ذخیره را ادامه دهید؛ نوبت‌های آینده حذف نمی‌شوند.',
      showCancelButton: true,
      confirmButtonText: 'ادامه ذخیره',
      cancelButtonText: 'انصراف',
      reverseButtons: true
    });
    return result.isConfirmed;
  }
};

// کارت «پیامک عدم مراجعه» ذخیرهٔ جدا دارد؛ دکمهٔ کلی هم تغییر ذخیره‌نشدهٔ آن را جا نمی‌گذارد.
const noVisitSmsRef = ref(null);
const saveAllInternalSettings = async () => {
  if (noVisitSmsRef.value?.dirty && !(await noVisitSmsRef.value.save())) return;
  await saveInternalSettings();
};

// ۲. ذخیره تنظیمات داخلی به لاراول
const saveInternalSettings = async (showMessage = true) => {
  try {
    if (birthdaySmsAutomation.value.enabled && !birthdaySmsTemplateReady.value) {
      throw new Error("ابتدا الگوی «پیامک تبریک تولد» را در بخش پیامک فعال و نام الگوی SHSMS را ثبت کنید.");
    }
    if (!(await warnDisabledWeekdaysWithFutureAppointments())) {
      return false;
    }
    if (birthdaySmsAutomation.value.enabled && birthdaySmsAutomation.value.timing === "days_before"
      && (!Number.isInteger(Number(birthdaySmsAutomation.value.days_before)) || Number(birthdaySmsAutomation.value.days_before) < 1 || Number(birthdaySmsAutomation.value.days_before) > 30)) {
      throw new Error("تعداد روز قبل از تولد باید عددی بین ۱ تا ۳۰ باشد.");
    }
    // پpayload کاملاً تمیز و ساختاریافته به صورت JSON
    const payload = {
      profile_fields: profileFields.value,
      education_options: educationOptions.value.map(option => option.trim()).filter(Boolean),
      followup_consultant_phone_restricted: followupConsultantPhoneRestricted.value,
      patient_file_landing_suggest_enabled: patientFileLandingSuggestEnabled.value,
      appointment_file_number_locked: appointmentFileNumberLocked.value,
      patient_required_fields: patientRequiredFieldsPayload(),
      patient_file_landing_fields: Object.fromEntries(
        landingFieldOptions.map(field => [field.key, patientFileLandingFields.value[field.key] !== false])
      ),
      customer_levels: customerLevelPayload(),
      appointment_columns: appointmentColumns.value,
      birthday_sms_automation: {
        enabled: birthdaySmsAutomation.value.enabled,
        timing: birthdaySmsAutomation.value.timing,
        days_before: birthdaySmsAutomation.value.timing === "days_before" ? Number(birthdaySmsAutomation.value.days_before) : 0
      },
      wallet_settings: { ...walletSettings.value, service_overrides: walletSettings.value.service_overrides.filter(rule => rule.service_id && rule.service_name) },
      clinic_schedule: clinicSchedule.value,
      company: {
        name: company.value.name || "",
        about: company.value.about || "",
        address: company.value.address || "",
        instagram_url: company.value.instagram_url || "",
        phone: company.value.phone || "",
        location_url: company.value.location_url || "",
        latitude: company.value.latitude,
        longitude: company.value.longitude
      },
      passwords: passwords.value.map(({ showPassword, ...row }) => row)
    };

    const res = await fetch("/api/settings/internal", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "Accept": "application/json"
      },
      body: JSON.stringify(payload)
    });

    const data = await res.json();

    if (res.ok) {
      if (showMessage) {
        Swal.fire({ icon: "success", title: "موفقیت آمیز", text: data.message, timer: 2000, showConfirmButton: false });
      }
      window.dispatchEvent(new CustomEvent('app:clinic-branding', {
        detail: {
          clinic_name: company.value.name || '',
          clinic_logo: company.value.logoUrl || '',
        },
      }));
      await fetchSettings();
      return true;
    } else {
      const validationMessage = data.errors
        ? Object.values(data.errors).flat()[0]
        : data.message;
      throw new Error(validationMessage || 'ذخیره اطلاعات انجام نشد.');
    }
  } catch (e) {
    if (showMessage) {
      Swal.fire({ icon: 'error', title: 'خطا', text: e.message || 'ذخیره اطلاعات انجام نشد.' });
      return false;
      Swal.fire({ icon: "error", title: "خطا", text: "ذخیره اطلاعات انجام نشد." });
    }
    return false;
  }
};

const deletePasswordUser = async (item, index) => {
  if (isCurrentUserRow(item)) {
    await Swal.fire({ icon: "warning", title: "حذف مجاز نیست", text: "نمی‌توانید حساب کاربری خودتان را حذف کنید." });
    return;
  }

  const userName = item.user?.trim() || "این کاربر";
  const result = await Swal.fire({
    icon: "warning",
    title: `حذف ${userName}؟`,
    html: "فقط دسترسی ورود این کاربر حذف می‌شود.<br>نوبت‌ها، پرونده‌ها، گزارش‌ها و اطلاعاتی که قبلاً ثبت کرده باقی می‌مانند.",
    showCancelButton: true,
    confirmButtonText: "بله، حذف شود",
    cancelButtonText: "انصراف",
    confirmButtonColor: "#dc2626",
    cancelButtonColor: "#64748b"
  });

  if (!result.isConfirmed) return;

  if (!item.id) {
    if (passwords.value.length > 1) {
      passwords.value.splice(index, 1);
    } else {
      passwords.value = [makePasswordRow()];
    }
    return;
  }

  deletingUserId.value = item.id;
  try {
    const response = await fetch(`/api/settings/users/${item.id}`, {
      method: "DELETE",
      headers: { "Accept": "application/json" }
    });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
      throw new Error(data.message || "حذف کاربر انجام نشد.");
    }

    passwords.value.splice(index, 1);
    if (!passwords.value.length) passwords.value = [makePasswordRow()];
    await fetchSettings();
    await Swal.fire({ icon: "success", title: "کاربر حذف شد", text: data.message, timer: 1800, showConfirmButton: false });
  } catch (error) {
    await Swal.fire({ icon: "error", title: "خطا", text: error.message || "حذف کاربر انجام نشد." });
  } finally {
    deletingUserId.value = null;
  }
};

const uploadUserPhoto = async (item, index, event) => {
  const file = event.target.files?.[0];
  event.target.value = "";
  if (!file) return;

  if (!item.user || !item.user.trim()) {
    await Swal.fire({ icon: "warning", title: "نام کاربر را وارد کنید" });
    return;
  }

  const requestedName = item.user.trim();
  const requestedMobile = item.mobile || "";

  if (!item.id) {
    const saved = await saveInternalSettings(false);
    if (!saved) {
      await Swal.fire({ icon: "error", title: "خطا", text: "اول ذخیره کاربر انجام نشد." });
      return;
    }
    item = passwords.value.find(row => row.user === requestedName && (row.mobile || "") === requestedMobile)
      || passwords.value.find(row => row.user === requestedName)
      || passwords.value[index];
    index = passwords.value.findIndex(row => row.id === item?.id);
  }

  if (!item?.id) {
    await Swal.fire({ icon: "error", title: "خطا", text: "کاربر ذخیره نشد. دوباره تلاش کنید." });
    return;
  }

  try {
    const formData = new FormData();
    formData.append("photo", await makeSquareWebp(file, 512, 0.72, "photo.webp"));
    formData.append("thumbnail", await makeSquareWebp(file, 50, 0.48, "thumbnail.webp"));

    const { data } = await axios.post(
      `/api/settings/users/${item.id}/photo`,
      formData,
      { headers: { "Accept": "application/json" } }
    );

    if (data.user) {
      const targetIndex = index >= 0 ? index : passwords.value.findIndex(row => row.id === data.user.id);
      if (targetIndex >= 0) {
        passwords.value[targetIndex] = {
          ...passwords.value[targetIndex],
          profile_photo_path: data.user.profile_photo_path,
          profile_thumbnail_path: data.user.profile_thumbnail_path,
          profile_photo_url: data.user.profile_photo_url,
          profile_thumbnail_url: data.user.profile_thumbnail_url,
          avatar_url: data.user.avatar_url
        };
      }
    }

    await Swal.fire({ icon: "success", title: "عکس ذخیره شد", timer: 1400, showConfirmButton: false });
  } catch (error) {
    await Swal.fire({ icon: "error", title: "خطا", text: "ذخیره عکس انجام نشد." });
  }
};

const saveSmsSettings = async () => {
  const invalidTemplate = smsSettings.value.templates.find(template => template.active && !template.content.trim());

  if (invalidTemplate) {
    await Swal.fire({
      icon: "warning",
      title: "الگوی ناقص",
      text: "نام الگوی SHSMS را برای همهٔ سناریوهای فعال وارد کنید."
    });
    return;
  }

  if (smsSettings.value.birthday.enabled && !smsSettings.value.birthday.content.trim()) {
    await Swal.fire({ icon: "warning", title: "الگوی ناقص", text: "نام الگوی SHSMS برای پیامک تبریک تولد را وارد کنید." });
    return;
  }

  if (walletSettings.value.sms_enabled && !String(walletSettings.value.sms_template_name || "").trim()) {
    await Swal.fire({ icon: "warning", title: "الگوی ناقص", text: "نام الگوی SHSMS برای «واریز پاداش معرف» را وارد کنید." });
    return;
  }

  const invalidLeadAlert = smsSettings.value.lead_alerts.enabled && leadAlertDefinitions
    .find(alert => smsSettings.value.lead_alerts[alert.key] && !smsSettings.value.lead_alerts[alert.templateKey]?.trim());
  if (invalidLeadAlert) {
    await Swal.fire({ icon: "warning", title: "الگوی ناقص", text: `نام الگوی SHSMS برای «${invalidLeadAlert.title}» را وارد کنید.` });
    return;
  }

  savingSms.value = true;
  try {
    const { data } = await axios.post("/api/settings/sms", {
      provider: smsSettings.value.provider,
      api_token: smsSettings.value.api_token,
      templates: smsSettings.value.templates
      ,birthday: smsSettings.value.birthday
      ,lead_alerts: smsSettings.value.lead_alerts
      ,referral_reward_template_name: walletSettings.value.sms_template_name
      ,referral_reward_sms_enabled: walletSettings.value.sms_enabled
    });

    if (data.sms_settings) {
      smsSettings.value = { ...data.sms_settings, api_token: "", editing_api_token: false };
    }

    await Swal.fire({
      icon: "success",
      title: "ذخیره شد",
      text: data.message,
      timer: 2000,
      showConfirmButton: false
    });
  } catch (error) {
    const validationErrors = error.response?.data?.errors;
    const message = validationErrors
      ? Object.values(validationErrors).flat()[0]
      : "ذخیره تنظیمات پیامک انجام نشد.";
    await Swal.fire({ icon: "error", title: "خطا", text: message });
  } finally {
    savingSms.value = false;
  }
};

// ۳. ذخیره کاربران و سطوح دسترسی به لاراول
const saveAccessSettings = async () => {
  try {
    const res = await fetch("/api/settings/access", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        passwords: passwords.value,
        access_sections: accessSections.value
      })
    });
    const data = await res.json();

    if (res.ok) {
      await fetchSettings();
      Swal.fire({ icon: "success", title: "موفقیت آمیز", text: data.message, timer: 2000, showConfirmButton: false });
    } else {
      throw new Error(data.message || "ذخیره دسترسی‌ها انجام نشد.");
    }
  } catch (e) {
    Swal.fire({ icon: "error", title: "خطا", text: e.message || "ذخیره دسترسی‌ها انجام نشد." });
  }
};

onMounted(() => {
  const requestedSection = localStorage.getItem("settings-open-section");
  if (requestedSection === "resources" && canViewResources.value) {
    activeSection.value = "resources";
    localStorage.removeItem("settings-open-section");
  }
  fetchSettings();
  fetchPaymentOptions();
});
</script>

<style scoped>
/* کدهای استایل قبلی شما پابرجا بماند... فقط این استایل دکمه ذخیره را ته استایلت اضافه کن */
.save-all-btn {
  background: #22c55e;
  color: white;
  border: none;
  padding: 12px 24px;
  border-radius: 14px;
  font-weight: bold;
  cursor: pointer;
  margin-top: 10px;
  align-self: flex-start;
  transition: 0.3s;
}
.save-all-btn:hover {
  background: #16a34a;
  transform: translateY(-2px);
}
.settings-page{ direction:rtl; padding:24px; }
.report-target-help{display:block;margin-top:8px;color:#64748b;font-size:11px;line-height:1.8}
.top-tabs{ display:flex; justify-content:flex-start; flex-wrap:wrap; gap:8px; margin-bottom:18px; }
.tab-btn{ min-height:36px; display:flex; align-items:center; justify-content:center; background:#eef5ff; color:#2563eb; padding:8px 15px; border-radius:11px; font-size:11px; font-weight:800; cursor:pointer; transition:0.3s; border:1px solid #dbeafe; }
.tab-btn:hover{ transform:translateY(-2px); }
.tab-btn.active{ background:#2563eb; color:white; box-shadow:0 6px 14px rgba(37,99,235,.2); }
.content-wrapper{ background:#eef5ff; border-radius:28px; padding:22px; display:flex; flex-direction:column; gap:18px; align-items:flex-end; }
.roles-settings-wrapper{ width:100%; }
.payment-settings-wrapper{width:100%;box-sizing:border-box;padding:24px;border:1px solid #dbeafe;border-radius:26px;background:linear-gradient(145deg,#f8fbff,#eef5ff);box-shadow:0 14px 38px rgba(37,99,235,.08)}
.payment-settings-head{display:flex;align-items:center;justify-content:space-between;gap:20px;margin-bottom:20px;padding:0 3px}.payment-settings-head h2{margin:5px 0;color:#172033;font-size:21px}.payment-settings-head p{margin:0;color:#64748b;font-size:12px}.payment-settings-status{padding:8px 12px;border:1px solid #bbf7d0;border-radius:999px;background:#f0fdf4;color:#15803d;font-size:10px;font-weight:900;white-space:nowrap}
.payment-settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.payment-option-card{padding:18px;border:1px solid #e2e8f0;border-radius:20px;background:#fff;box-shadow:0 8px 24px rgba(15,23,42,.05)}.payment-option-card>header{display:flex;align-items:center;gap:11px;padding-bottom:14px;border-bottom:1px solid #edf2f7}.payment-option-card h3{margin:0 0 4px;color:#1e293b;font-size:15px}.payment-option-card p{margin:0;color:#94a3b8;font-size:10px}.payment-option-icon{width:42px;height:42px;flex:0 0 42px;display:grid;place-items:center;border-radius:13px;color:#fff;font-size:22px;font-weight:900}.payment-option-icon.method{background:linear-gradient(135deg,#2563eb,#60a5fa)}.payment-option-icon.account{background:linear-gradient(135deg,#059669,#34d399)}.payment-option-icon.service{background:linear-gradient(135deg,#7c3aed,#06b6d4)}
.payment-option-list{display:grid;gap:9px;margin:15px 0}.payment-option-row{display:grid;grid-template-columns:28px 1fr 34px;align-items:center;gap:8px}.payment-option-row>span{width:26px;height:26px;display:grid;place-items:center;border-radius:8px;background:#f1f5f9;color:#64748b;font-size:10px;font-weight:900}.payment-option-row input{box-sizing:border-box;height:42px;padding:0 12px;border:1px solid #dbe3ed;border-radius:11px;background:#f8fafc}.payment-option-row input:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.13)}.payment-option-row button{width:34px;height:34px;border:0;border-radius:9px;background:#fee2e2;color:#dc2626;font-size:20px;cursor:pointer}.payment-option-row button:disabled{cursor:not-allowed;opacity:.35}.payment-option-row.has-cash{grid-template-columns:28px 1fr auto 34px}.payment-cash-toggle{height:34px;display:flex;align-items:center;gap:5px;padding:0 10px;border:1px solid #dbe3ed;border-radius:9px;background:#f8fafc;color:#64748b;font-size:11px;font-weight:900;cursor:pointer;white-space:nowrap}.payment-option-row .payment-cash-toggle input{width:15px;height:15px;margin:0;padding:0;border:0;box-shadow:none;accent-color:#16a34a}.payment-cash-toggle.active{border-color:#86efac;background:#f0fdf4;color:#15803d}.payment-cash-account{display:grid;gap:6px;margin-top:14px;padding:12px;border:1px dashed #86efac;border-radius:12px;background:#f0fdf4}.payment-cash-account b{color:#15803d;font-size:12px}.payment-cash-account small{color:#64748b;font-size:10px;line-height:1.8}.payment-cash-account select{height:40px;padding:0 10px;border:1px solid #bbf7d0;border-radius:10px;background:#fff;font-family:inherit}
.add-payment-option{width:100%;height:40px;border:1px dashed #93c5fd;border-radius:11px;background:#eff6ff;color:#1d4ed8;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.add-payment-option:hover{border-style:solid;background:#dbeafe}
.payment-settings-actions{display:flex;align-items:center;justify-content:flex-end;gap:14px;margin-top:18px}.payment-settings-actions span{margin-left:auto;color:#15803d;font-size:11px;font-weight:800}.payment-settings-actions span.error{color:#dc2626}.payment-settings-actions button{min-width:190px;height:44px;border:0;border-radius:12px;background:#2563eb;color:#fff;font-family:inherit;font-weight:900;cursor:pointer;box-shadow:0 8px 18px rgba(37,99,235,.2)}.payment-settings-actions button:disabled{cursor:wait;opacity:.65}
.accordion{ background:white; border-radius:22px; overflow:hidden; border:1px solid #e8eefc; box-shadow: 0 4px 18px rgba(0,0,0,0.03); width:50%; margin-right:0; margin-left:auto; }
.accordion--flash{ scroll-margin-top:96px; animation:accordion-flash 2.6s ease; }
@keyframes accordion-flash{ 0%,60%{ box-shadow:0 0 0 3px rgba(37,99,235,.45), 0 12px 30px rgba(37,99,235,.18); } 100%{ box-shadow:none; } }
.accordion-header{ padding:18px 22px; font-weight:700; text-align:right; cursor:pointer; transition:0.3s; }
.accordion-header:hover{ background:#f8fbff; }
.accordion-body{ padding:20px; display:flex; flex-direction:column; gap:14px; border-top:1px solid #eef2ff; }
.level-settings-help{ margin:0; color:#64748b; font-size:13px; line-height:1.9; }
.level-settings-columns{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:start}
.level-settings-card{display:grid;align-content:start;gap:8px;padding:13px;border:1px solid #dbe3ed;border-radius:14px;background:#fff}
.level-settings-card h4{margin:0;padding-bottom:8px;border-bottom:1px solid #edf2f7;font-size:14px;font-weight:900}
.level-criterion{display:grid;gap:7px}.level-criterion-toggle{width:100%;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px 10px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;color:#475569;font-family:inherit;font-size:11px;font-weight:800;cursor:pointer}.level-criterion-toggle b{padding:3px 7px;border-radius:999px;background:#f1f5f9;color:#64748b;font-size:9px}.level-criterion-toggle.active{border-color:#93c5fd;background:#eff6ff;color:#1d4ed8}.level-criterion-toggle.active b{background:#dbeafe;color:#1d4ed8}.level-criterion-input{display:grid;gap:7px;padding:9px 10px;border:1px dashed #bfdbfe;border-radius:10px;background:#fff;color:#334155;font-size:11px;font-weight:800}.level-criterion-input>span{display:flex;align-items:center;justify-content:space-between;gap:7px}.level-criterion-input em{padding:3px 7px;border-radius:999px;background:#e0f2fe;color:#0369a1;font-size:9px;font-style:normal;font-weight:800}.level-criterion-input input{height:40px!important}
.level-period-control{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:3px;padding-top:9px;border-top:1px solid #edf2f7;color:#64748b;font-size:10px;font-weight:700}.level-period-control button{border:0;border-radius:8px;background:#eff6ff;color:#2563eb;padding:5px 9px;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.level-period-modal-backdrop{position:fixed;inset:0;z-index:1000005;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.45);backdrop-filter:blur(3px)}.level-period-modal{width:min(340px,100%);display:grid;gap:13px;padding:19px;border-radius:17px;background:#fff;box-shadow:0 22px 55px rgba(15,23,42,.25)}.level-period-modal h4{margin:0;color:#1e293b;font-size:16px}.level-period-modal p{margin:0;color:#64748b;font-size:11px;line-height:1.8}.level-period-modal select{height:43px}.level-period-modal>div{display:flex;justify-content:flex-end;gap:8px}.level-period-modal button{height:37px;padding:0 13px;border-radius:10px;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.level-period-cancel{border:1px solid #e2e8f0;background:#fff;color:#64748b}.level-period-save{border:0;background:#2563eb;color:#fff}
.level-settings-card input{direction:ltr;text-align:left}
.level-criterion-input small{margin-right:3px;color:#94a3b8;font-size:9px;font-weight:700}
.level-settings-card.blue{border-color:#bfdbfe;background:#f8fbff}.level-settings-card.blue h4{color:#1d4ed8}
.level-settings-card.silver{border-color:#cbd5e1;background:#f8fafc}.level-settings-card.silver h4{color:#475569}
.level-settings-card.gold{border-color:#fde68a;background:#fffdf3}.level-settings-card.gold h4{color:#92400e}
input, textarea{ width:100%; border:none; padding:14px 16px; border-radius:16px; outline:none; transition:0.3s; font-size:14px; text-align:right; }
.green-input{ background:#effcf3 !important; }
.green-input:focus{ background:#e3f9e8 !important; box-shadow: 0 0 0 4px rgba(34,197,94,0.12) !important; }
textarea{ min-height:120px; resize:none; }
.compact-checks{ display:flex; flex-wrap:wrap; justify-content:flex-start; direction:rtl; gap:6px 10px; align-items:center; }
.compact-checks label{ display:flex; flex-direction:row-reverse; align-items:center; gap:5px; background:#f8fbff; padding:7px 10px; border-radius:12px; font-size:13px; width:fit-content; white-space:nowrap; }
.compact-checks span{ white-space:nowrap; }
.compact-checks .profile-optional-fields { flex:1 1 100%; width:100%; display:grid; gap:9px; padding:12px; border:1px solid #e2e8f0; border-radius:15px; background:#fff; }
.compact-checks .landing-fields-settings { flex:1 1 100%; width:100%; margin-top:2px; border:1px solid #e8edf4; border-radius:12px; background:#fbfcfe; }
.landing-fields-settings > summary { list-style:none; display:flex; flex-wrap:wrap; align-items:baseline; gap:6px 10px; padding:9px 11px; cursor:pointer; color:#475569; }
.landing-fields-settings > summary::-webkit-details-marker { display:none; }
.landing-fields-settings > summary strong { font-size:12px; font-weight:800; }
.landing-fields-settings > summary small { color:#94a3b8; font-size:10px; }
.landing-fields-settings[open] > summary { border-bottom:1px solid #eef2f7; }
.landing-fields-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:5px; padding:8px 10px 10px; }
.compact-checks .landing-fields-grid label { width:auto; min-width:0; flex-direction:row; justify-content:flex-start; padding:6px 8px; border:1px solid #edf2f7; border-radius:8px; background:#fff; color:#64748b; font-size:10px; cursor:pointer; }
.landing-fields-grid label:has(input:checked) { border-color:#bbf7d0; background:#f0fdf4; color:#166534; }
.landing-fields-grid input { flex:0 0 auto; width:13px; height:13px; accent-color:#16a34a; }
@media (max-width:800px){ .landing-fields-grid{ grid-template-columns:repeat(2,minmax(0,1fr)); } }
.profile-setting-group-title { color:#334155; font-size:11px; font-weight:900; }
.profile-optional-fields-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:7px; }
.compact-checks .profile-optional-fields-grid label { width:auto; min-width:0; flex-direction:row; justify-content:flex-start; padding:8px 9px; border:1px solid #edf2f7; border-radius:10px; background:#f8fafc; color:#475569; font-size:11px; cursor:pointer; }
.profile-optional-fields-grid label:has(input:checked) { border-color:#bfdbfe; background:#eff6ff; color:#1d4ed8; }
.profile-optional-fields-grid input { flex:0 0 auto; width:15px; height:15px; accent-color:#2563eb; }
.compact-checks .lead-phone-privacy-setting { flex:1 1 100%; width:100%; display:flex; flex-direction:row; justify-content:flex-start; gap:10px; padding:11px 12px; border:1px solid #e2e8f0; background:#fff; cursor:pointer; }
.compact-checks .lead-phone-privacy-setting.active { border-color:#c4b5fd; background:#f5f3ff; }
.lead-phone-privacy-setting>input { flex:0 0 auto; width:17px; height:17px; accent-color:#7c3aed; }
.compact-checks .lead-phone-privacy-copy { min-width:0; display:grid; gap:2px; white-space:normal; }
.lead-phone-privacy-copy strong { color:#334155; font-size:11px; }
.lead-phone-privacy-copy small { color:#64748b; font-size:9px; font-weight:600; white-space:normal; }
.compact-checks .file-number-lock-setting { display:flex; flex:1 1 100%; flex-direction:row; align-items:center; gap:10px; width:100%; margin-top:5px; padding:11px 12px; border:1px solid #dbe5f1; background:linear-gradient(135deg,#f8fafc,#fff); cursor:pointer; transition:.18s ease; }
.compact-checks .file-number-lock-setting.active { border-color:#93c5fd; background:linear-gradient(135deg,#eff6ff,#f8fbff); box-shadow:0 5px 16px rgba(37,99,235,.08); }
.file-number-lock-setting>input { position:absolute; width:1px; height:1px; opacity:0; pointer-events:none; }
.file-number-lock-switch { position:relative; flex:0 0 36px; width:36px; height:20px; border-radius:999px; background:#cbd5e1; transition:.18s ease; }
.file-number-lock-switch i { position:absolute; top:3px; right:3px; width:14px; height:14px; border-radius:50%; background:#fff; box-shadow:0 1px 4px rgba(15,23,42,.22); transition:.18s ease; }
.file-number-lock-setting.active .file-number-lock-switch { background:#2563eb; }
.file-number-lock-setting.active .file-number-lock-switch i { transform:translateX(-16px); }
.compact-checks .file-number-lock-setting-icon { display:grid; flex:0 0 34px; width:34px; height:34px; place-items:center; border-radius:10px; background:#e2e8f0; color:#64748b; }
.compact-checks .file-number-lock-setting.active .file-number-lock-setting-icon { background:#dbeafe; color:#2563eb; }
.file-number-lock-setting-icon svg { width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
.compact-checks .file-number-lock-setting-copy { min-width:0; display:grid; gap:2px; white-space:normal; }
.file-number-lock-setting-copy strong { color:#1e293b; font-size:12px; }
.file-number-lock-setting-copy small { color:#64748b; font-size:10px; font-weight:600; white-space:normal; }
.row-box{ display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.settings-users-architecture-note{ margin:0 0 4px; padding:12px 14px; border:1px solid #dbeafe; border-radius:14px; background:#eff6ff; color:#1e3a8a; font-size:12.5px; line-height:1.9; }
.user-definition-card{ display:flex; flex-direction:column; gap:12px; padding:16px; border:1px solid #dcfce7; border-radius:18px; background:#fbfffc; }
.user-definition-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; }
.user-photo-row{ display:flex; align-items:center; justify-content:flex-start; gap:10px; color:#334155; font-size:13px; font-weight:800; }
.settings-user-avatar{ width:58px; height:58px; border-radius:14px; border:1px solid #dbeafe; background:#eef5ff; color:#2563eb; display:flex; align-items:center; justify-content:center; overflow:hidden; cursor:pointer; font-weight:900; }
.settings-user-avatar img{ width:100%; height:100%; object-fit:cover; display:block; }
.settings-user-avatar input{ display:none; }
.user-delete-btn{ width:40px; height:40px; min-width:40px; display:grid; place-items:center; border:1px solid #fecaca; border-radius:12px; background:#fff7f7; color:#dc2626; padding:0; cursor:pointer; transition:0.2s; }
.user-delete-btn svg{ width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
.user-delete-btn:hover:not(:disabled){ background:#ffe4e6; transform:translateY(-1px); }
.user-delete-btn:disabled{ cursor:not-allowed; opacity:0.55; transform:none; }
.project-owner-badge{ align-self:flex-start; border:1px solid #f59e0b; border-radius:9px; background:#fef3c7; color:#92400e; padding:5px 9px; font-size:10px; font-weight:800; }
.settings-user-avatar.locked{ cursor:default; opacity:.8; }
.user-definition-card input:disabled{ cursor:not-allowed; opacity:.7; }
.user-two-line-form{ display:grid; grid-template-columns:minmax(180px,1fr) 150px minmax(180px,1fr); gap:10px; align-items:center; }
.user-two-line-form .green-input{ min-width:0; height:46px; border-radius:14px; padding:0 14px; }
.password-eye-field{ grid-column:1; grid-row:2; position:relative; min-width:0; }
.password-eye-field input{ width:100%; padding-left:42px; }
.password-eye-field button{ position:absolute; top:50%; left:9px; transform:translateY(-50%); width:28px; height:28px; border:0; border-radius:9px; background:transparent; color:#2563eb; display:flex; align-items:center; justify-content:center; cursor:pointer; }
.password-eye-field button:hover{ background:rgba(37,99,235,.08); }
.password-eye-field svg{ width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
.custom-password-toggle{ grid-column:1; grid-row:2; width:fit-content; align-self:center; display:flex; align-items:center; gap:5px; padding:4px 7px; border-radius:8px; color:#64748b; font-size:10px; font-weight:600; cursor:pointer; }
.custom-password-toggle:hover{ background:#f8fafc; color:#475569; }
.custom-password-toggle input{ width:auto; padding:0; margin:0; accent-color:#2563eb; }
.personal-report-toggle{ grid-column:3; grid-row:2; width:fit-content; justify-self:end; align-self:center; display:flex; align-items:center; gap:5px; padding:4px 7px; border-radius:8px; color:#64748b; font-size:10px; font-weight:600; cursor:pointer; }
.personal-report-toggle:hover{ background:#f8fafc; color:#475569; }
.personal-report-toggle input{ width:auto; padding:0; margin:0; accent-color:#2563eb; }
.user-control-column{ grid-column:2; grid-row:2; display:grid; grid-template-columns:1fr 42px; gap:8px; align-items:center; min-width:0; }
.gender-icon-picker{ height:46px; box-sizing:border-box; display:grid; grid-template-columns:1fr 1fr; gap:6px; padding:4px; border:1px solid #dbeafe; border-radius:14px; background:#f8fbff; }
.gender-icon-picker button{ min-width:0; width:100%; height:36px; border:0; border-radius:11px; background:#fff; color:#64748b; display:flex; align-items:center; justify-content:center; cursor:pointer; transition:.2s; box-shadow:0 0 0 1px #e2e8f0 inset; }
.gender-icon-picker button.active{ background:#2563eb; color:#fff; box-shadow:0 10px 22px rgba(37,99,235,.22); }
.gender-icon-picker svg{ width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
.access-lock-btn{ width:42px; height:42px; display:grid; place-items:center; border:1px solid #fecaca; border-radius:13px; background:#fff7f7; color:#dc2626; cursor:pointer; transition:.2s; }
.access-lock-btn svg{ width:19px; height:19px; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; }
.access-lock-btn.active{ background:#dc2626; color:#fff; border-color:#dc2626; box-shadow:0 10px 22px rgba(220,38,38,.18); }
.access-lock-btn:disabled{ opacity:.45; cursor:not-allowed; box-shadow:none; }
.user-role-title{ color:#374151; font-size:13px; font-weight:800; }
.user-role-picker{ display:flex; flex-wrap:wrap; gap:8px; }
.user-role-picker label{ display:flex; align-items:center; gap:6px; padding:8px 11px; border:1px solid #dbeafe; border-radius:11px; background:#f8fbff; cursor:pointer; font-size:12px; }
.user-role-picker input{ width:auto; padding:0; accent-color:#2563eb; }
.user-role-picker small{ color:#94a3b8; }
.permission-box{ display:flex; flex-direction:column; gap:10px; background:#fcfdff; padding:14px; border-radius:18px; border:1px solid #edf2ff; }
.btn-group{ display:flex; justify-content:flex-end; gap:10px; }
.add-btn, .remove-btn{ width:44px; height:44px; border:none; border-radius:14px; cursor:pointer; color:white; font-size:22px; transition:0.3s; }
.add-btn{ background:#2563eb; } .remove-btn{ background:#ef4444; }
.add-btn:hover, .remove-btn:hover{ transform:translateY(-2px); }
.upload-box{ display:flex; flex-direction:column; gap:10px; background:#f8fbff; padding:16px; border-radius:16px; }
.clinic-setup-reopen-card{ display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; padding:14px 16px; border:1px solid #99f6e4; border-radius:16px; background:linear-gradient(135deg,#f0fdfa,#f8fafc); }
.clinic-setup-reopen-copy{ display:grid; gap:4px; min-width:0; }
.clinic-setup-reopen-copy strong{ color:#0f766e; font-size:13px; font-weight:800; }
.clinic-setup-reopen-copy small{ color:#475569; font-size:11px; line-height:1.7; }
.clinic-setup-reopen-btn{ flex:0 0 auto; border:0; border-radius:12px; padding:10px 16px; background:linear-gradient(135deg,#0f766e,#0e7490); color:#fff; font-family:inherit; font-size:12px; font-weight:800; cursor:pointer; box-shadow:0 8px 18px rgba(15,118,110,.22); transition:transform .16s ease, box-shadow .16s ease, filter .16s ease; }
.clinic-setup-reopen-btn:hover:not(:disabled){ filter:brightness(1.04); transform:translateY(-1px); box-shadow:0 10px 22px rgba(15,118,110,.28); }
.clinic-setup-reopen-btn:disabled{ opacity:.55; cursor:not-allowed; transform:none; box-shadow:none; }
.schedule-interval-field{ display:flex; flex-direction:column; gap:7px; color:#334155; font-size:12px; font-weight:800; }
.schedule-interval-field input{ max-width:170px; }
.schedule-days-hint{margin:0 0 12px;color:#64748b;font-size:12px;line-height:1.7}.schedule-days-grid{ display:grid; gap:10px; }
.schedule-day-row{ display:grid; grid-template-columns:120px 1fr 1fr; gap:10px; align-items:center; padding:10px; border:1px solid #e2e8f0; border-radius:14px; background:#f8fbff; }
.schedule-day-active{ display:flex; align-items:center; gap:7px; font-size:13px; font-weight:800; color:#334155; white-space:nowrap; }
.schedule-day-active input{ width:auto; padding:0; accent-color:#2563eb; }
.schedule-day-row input[type="time"]{ min-width:0; padding:10px 12px; }

.sms-settings-wrapper {
  display: flex;
  flex-direction: column;
  gap: 18px;
  width: 100%;
}

.sms-provider-card,
.sms-templates-section {
  box-sizing: border-box;
  border: 1px solid #dfe8f5;
  border-radius: 22px;
  background: #fff;
  box-shadow: 0 12px 32px rgba(15, 23, 42, .06);
}

.sms-template-group { display: grid; gap: 12px; padding: 18px 20px 20px; border-top: 1px solid #e7eef7; }
.sms-template-group > header { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.sms-template-group > header span { color: #1e3a8a; font-size: 14px; font-weight: 1000; }
.sms-template-group > header small { padding: 4px 8px; border-radius: 999px; background: #eff6ff; color: #2563eb; font-size: 10px; font-weight: 900; }
.sms-template-group-note { margin: 0; padding: 10px 12px; border: 1px solid #bfdbfe; border-radius: 11px; background: #f8fbff; color: #475569; font-size: 11px; font-weight: 700; line-height: 1.9; }

.birthday-sms-card{display:grid;grid-template-columns:1fr auto;gap:14px;margin-bottom:20px;padding:20px;border:1px solid #fde68a;border-radius:18px;background:linear-gradient(135deg,#fffbeb,#fff7ed);box-shadow:0 10px 30px rgba(245,158,11,.08)}.birthday-sms-card h3{margin:4px 0;color:#92400e}.birthday-sms-card p{margin:0;color:#78716c;font-size:12px}.birthday-sms-card .template-message-field,.birthday-sms-card .template-variables{grid-column:1/-1}
.sms-template-parameter-list{grid-column:1/-1;margin-top:2px;padding:14px 15px;border:1px solid #fde68a;border-radius:13px;background:rgba(255,255,255,.72)}.sms-template-parameter-list header{display:grid;gap:4px}.sms-template-parameter-list header strong{color:#92400e;font-size:12px}.sms-template-parameter-list header small{color:#78716c;font-size:10px}.sms-template-parameter-list ol{display:grid;gap:7px;margin:12px 0 0;padding:0;list-style:none;counter-reset:sms-param}.sms-template-parameter-list li{display:flex;align-items:center;gap:9px;color:#334155;font-size:11px;font-weight:800}.sms-template-parameter-list li b{min-width:77px;padding:5px 8px;border-radius:7px;background:#fef3c7;color:#92400e;font-size:10px;text-align:center}.sms-template-parameter-list li span{color:#475569}
.sms-sample-text-btn{justify-self:start;padding:8px 12px;border:1px solid #93c5fd;border-radius:9px;background:#eff6ff;color:#1d4ed8;font:900 10px inherit;cursor:pointer;transition:.2s}.sms-sample-text-btn:hover{border-color:#2563eb;background:#dbeafe;transform:translateY(-1px)}.birthday-sample-text-btn{grid-column:1/-1;border-color:#fbbf24;background:#fffbeb;color:#92400e}.birthday-sample-text-btn:hover{border-color:#d97706;background:#fef3c7}
.lead-alert-sms-card{margin-bottom:20px;padding:20px;border:1px solid #bfdbfe;border-radius:18px;background:linear-gradient(135deg,#eff6ff,#f8fafc);box-shadow:0 10px 30px rgba(37,99,235,.08)}.lead-alert-head{display:flex;align-items:flex-start;justify-content:space-between;gap:15px}.lead-alert-head h3{margin:4px 0;color:#1e3a8a}.lead-alert-head p{margin:0;color:#64748b;font-size:12px}.lead-recipient-field{display:grid;gap:7px;margin-top:18px;color:#334155;font-size:12px;font-weight:900}.lead-recipient-field>div{display:flex;gap:8px}.lead-recipient-field input{flex:1;height:44px;padding:0 13px;border:1px solid #bfdbfe;border-radius:11px;background:#fff;font-family:inherit}.lead-recipient-field button{padding:0 16px;border:0;border-radius:11px;background:#2563eb;color:#fff;font-family:inherit;font-weight:900;cursor:pointer}.lead-recipient-field small{color:#64748b;font-weight:500}.lead-recipient-list{display:flex;flex-wrap:wrap;gap:7px;margin-top:10px}.lead-recipient-list>span{display:flex;align-items:center;gap:8px;padding:6px 10px;border-radius:20px;background:#dbeafe;color:#1d4ed8;font-size:11px;font-weight:900;direction:ltr}.lead-recipient-list button{width:20px;height:20px;padding:0;border:0;border-radius:50%;background:#fff;color:#dc2626;cursor:pointer}.lead-alert-options{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:18px}.lead-alert-options>label{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid #dbeafe;border-radius:13px;background:#fff;cursor:pointer}.lead-alert-options input{width:18px;height:18px;accent-color:#2563eb}.lead-alert-options span{display:grid;gap:3px}.lead-alert-options b{color:#1e293b;font-size:11px}.lead-alert-options small{color:#64748b;font-size:9px}
.lead-alert-options-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:20px;padding-top:16px;border-top:1px solid #dbeafe}.lead-alert-options-head>div{display:grid;gap:3px}.lead-alert-options-head strong{color:#1e3a8a;font-size:12px}.lead-alert-options-head small{color:#64748b;font-size:10px}.select-all-leads{display:flex;align-items:center;gap:7px;padding:8px 11px;border:1px solid #93c5fd;border-radius:10px;background:#fff;color:#1d4ed8;font-size:10px;font-weight:900;cursor:pointer}.select-all-leads input{width:17px;height:17px;accent-color:#2563eb}
.lead-alert-template-card{display:grid;gap:10px;padding:12px;border:1px solid #dbeafe;border-radius:13px;background:#fff}.lead-alert-template-card.active{border-color:#93c5fd;background:#f8fbff}.lead-alert-template-card>label{display:flex;align-items:center;gap:10px;cursor:pointer}.lead-alert-template-card>label input{width:18px;height:18px;accent-color:#2563eb}.lead-alert-template-card>label span{display:grid;gap:3px}.lead-alert-template-card>label b{color:#1e293b;font-size:11px}.lead-alert-template-card>label small{color:#64748b;font-size:9px}.lead-alert-template-card>input{width:100%;height:40px;padding:0 10px;border:1px solid #bfdbfe;border-radius:9px;background:#fff;color:#172033;font:800 11px inherit;outline:0}.lead-alert-template-card>input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.1)}.lead-alert-template-card ol{display:grid;gap:5px;margin:0;padding:0;list-style:none}.lead-alert-template-card li{display:flex;align-items:center;gap:7px;color:#475569;font-size:10px;font-weight:800}.lead-alert-template-card li b{min-width:62px;padding:4px 5px;border-radius:6px;background:#dbeafe;color:#1d4ed8;font-size:9px;text-align:center}
.required-fields-settings{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;margin-top:16px;padding:16px;border:1px solid #dbeafe;border-radius:16px;background:#f8fbff}.required-fields-head{grid-column:1/-1;display:flex;justify-content:space-between;align-items:center}.required-fields-head small{color:#64748b}.required-fields-empty{grid-column:1/-1;color:#64748b;font-size:11px;line-height:1.8}.required-fields-settings label{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px;border-radius:10px;background:#fff;color:#334155;font-size:11px;font-weight:800}.required-fields-settings select{height:34px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;font-family:inherit}@media(max-width:800px){.required-fields-settings{grid-template-columns:1fr}.required-fields-head{align-items:flex-start;flex-direction:column}}
.education-options-settings{flex:1 1 100%;display:grid;gap:12px;padding:14px;border:1px solid #dbeafe;border-radius:15px;background:#f8fbff}.education-options-settings header{display:flex;align-items:center;justify-content:space-between;gap:12px}.education-options-settings header span{display:grid;gap:4px}.education-options-settings header small{color:#64748b;font-size:10px}.education-options-settings header button{border:0;border-radius:9px;padding:8px 12px;background:#dbeafe;color:#1d4ed8;font-family:inherit;font-weight:900;cursor:pointer}.education-options-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.education-options-list label{display:grid;grid-template-columns:minmax(0,1fr) 36px;gap:6px}.education-options-list input{width:100%;height:40px}.education-options-list label button{border:0;border-radius:9px;background:#fee2e2;color:#b91c1c;font-size:20px;cursor:pointer}.education-options-list label button:disabled{opacity:.4;cursor:not-allowed}@media(max-width:800px){.education-options-settings header{align-items:flex-start;flex-direction:column}.education-options-list{grid-template-columns:1fr}}

.sms-provision-card{margin-bottom:20px}.sms-provision-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}.sms-provision-actions{display:flex;flex-wrap:wrap;gap:8px;flex:0 0 auto}.sms-provision-btn{padding:11px 16px;border:0;border-radius:11px;background:linear-gradient(135deg,#2563eb,#3b82f6);color:#fff;font:900 12px inherit;cursor:pointer;box-shadow:0 8px 18px rgba(37,99,235,.2);transition:.18s}.sms-provision-btn:hover:not(:disabled){transform:translateY(-1px)}.sms-provision-btn:disabled,.sms-provision-refresh:disabled{opacity:.55;cursor:not-allowed}.sms-provision-refresh{padding:11px 14px;border:1px solid #93c5fd;border-radius:11px;background:#eff6ff;color:#1d4ed8;font:900 11px inherit;cursor:pointer}
.sms-provision-warning{margin:0!important;padding:10px 12px;border:1px solid #fde68a;border-radius:11px;background:#fffbeb;color:#92400e!important;font-size:11px!important;font-weight:800}
.sms-provision-summary{display:flex;flex-wrap:wrap;gap:8px}.sms-provision-summary span{padding:5px 10px;border-radius:999px;font-size:10px;font-weight:900}
.sms-provision-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:0;padding:0;list-style:none}.sms-provision-list li{display:grid;grid-template-columns:minmax(0,1fr) auto auto;align-items:center;gap:10px;padding:10px 12px;border:1px solid #e7eef7;border-radius:12px;background:#f8fbff}.sms-provision-list li div{display:grid;gap:2px;min-width:0}.sms-provision-list strong{color:#1e293b;font-size:11px}.sms-provision-list small{color:#64748b;font-size:9px}.sms-provision-list code{max-width:170px;overflow:hidden;color:#475569;font-size:10px;text-overflow:ellipsis;white-space:nowrap}
.sms-provision-badge{padding:4px 9px;border-radius:999px;font-size:10px;font-weight:900;white-space:nowrap}
.sms-provision-list li.is-rejected{border-color:#fca5a5;background:#fff7f7}
.sms-provision-list li.is-rejected strong{color:#991b1b}
.sms-provision-reject{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-top:2px;padding:8px 11px;border-radius:10px;background:#fee2e2}
.sms-provision-reject p{margin:0!important;color:#7f1d1d!important;font-size:11px!important;font-weight:700;line-height:1.8}
.sms-provision-reject b{color:#b91c1c;font-weight:900}
.sms-provision-reject button{width:auto!important;flex:0 0 auto;margin-inline-start:auto;padding:6px 12px;border:0;border-radius:9px;background:#dc2626;color:#fff;font:900 11px inherit;cursor:pointer;box-shadow:0 6px 14px rgba(220,38,38,.22);white-space:nowrap}
.sms-provision-reject button:disabled,.sms-provision-send button:disabled{opacity:.6;cursor:wait}
.sms-provision-list li .sms-provision-send,.sms-provision-list li .sms-provision-reject{display:flex}
.sms-provision-send{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:2px;padding:7px 11px;border-radius:10px;background:#f1f5f9}
.sms-provision-send small{color:#475569!important;font-size:10.5px!important;font-weight:800}
.sms-provision-send button{width:auto!important;flex:0 0 auto;padding:6px 12px;border:0;border-radius:9px;background:#2563eb;color:#fff;font:900 11px inherit;cursor:pointer;box-shadow:0 6px 14px rgba(37,99,235,.2);white-space:nowrap}
.sms-provision-badge.is-rejected,.sms-provision-summary .is-rejected{background:#fee2e2;color:#b91c1c}
.is-approved{background:#dcfce7;color:#166534}.is-pending{background:#fef3c7;color:#92400e}.is-missing{background:#e2e8f0;color:#334155}.is-unknown{background:#f1f5f9;color:#94a3b8}
@media(max-width:800px){.sms-provision-head{flex-direction:column}.sms-provision-list{grid-template-columns:1fr}}

.sms-provider-card {
  display: grid;
  gap: 18px;
  padding: 22px;
}
.sms-provider-head { display:flex; align-items:center; gap:12px; padding-bottom:16px; border-bottom:1px solid #e7eef7; }
.sms-provider-head-icon { display:grid; flex:0 0 42px; width:42px; height:42px; place-items:center; border-radius:13px; background:linear-gradient(135deg,#2563eb,#60a5fa); color:#fff; font-size:20px; box-shadow:0 8px 18px rgba(37,99,235,.2); }
.sms-provider-grid { display:grid; grid-template-columns:minmax(220px,.75fr) minmax(320px,1.25fr); gap:14px; align-items:stretch; }

.sms-provider-card h3,
.sms-section-head h3 {
  margin: 5px 0 0;
  color: #172033;
  font-size: 19px;
}

.sms-provider-card p,
.sms-section-head p {
  margin: 7px 0 0;
  color: #64748b;
  font-size: 12px;
}

.section-eyebrow {
  color: #2563eb;
  font-size: 11px;
  font-weight: 900;
}

.provider-field {
  box-sizing:border-box;
  display: grid;
  align-content:start;
  gap: 7px;
  width: 100%;
  min-width:0;
  padding:14px;
  border:1px solid #e2e8f0;
  border-radius:15px;
  background:#f8fafc;
  color: #475569;
  font-size: 12px;
  font-weight: 800;
}
.provider-field-title { color:#334155; font-size:11px; font-weight:900; }

.provider-field select,
.provider-field input,
.template-fields select {
  min-height: 44px;
  padding: 0 13px;
  border: 1px solid #bfcee0;
  border-radius: 12px;
  background: #f8fbff;
  color: #172033;
  font-family: inherit;
  outline: none;
}

.provider-field input {
  box-sizing: border-box;
  width: 100%;
}
.sms-clinic-info-note{display:flex;align-items:flex-start;gap:6px;margin:0;padding:12px 14px;border:1px solid #bfdbfe;border-radius:12px;background:#eff6ff;color:#1e40af;font-size:10px;font-weight:700;line-height:1.9}.sms-clinic-info-note b{flex:0 0 auto;color:#1d4ed8;font-size:10px}.clinic-location-picker{display:grid;gap:9px;width:min(680px,100%);margin-top:4px;padding:14px;border:1px solid #dbeafe;border-radius:14px;background:#f8fbff}.clinic-location-picker header{display:grid;gap:3px}.clinic-location-picker strong{color:#1e3a8a;font-size:13px}.clinic-location-picker small{color:#64748b;font-size:11px}.clinic-location-map{height:280px;border:1px solid #bfdbfe;border-radius:11px;overflow:hidden;z-index:0}.clinic-location-result{display:flex;align-items:center;flex-wrap:wrap;gap:9px;color:#475569;font-size:11px;font-weight:800}.clinic-location-result a,.clinic-location-result button{padding:6px 9px;border:1px solid #93c5fd;border-radius:8px;background:#fff;color:#1d4ed8;font:800 10px inherit;text-decoration:none;cursor:pointer}.clinic-location-result button{border-color:#fecaca;color:#b91c1c}

.provider-field input:focus,
.provider-field select:focus {
  border-color: #2563eb;
  background: #fff;
  box-shadow: 0 0 0 4px rgba(37, 99, 235, .12);
}

.provider-field small {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #16a34a;
  font-weight: 700;
}

.provider-field small i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #22c55e;
  box-shadow: 0 0 0 4px rgba(34, 197, 94, .12);
}

.api-token-saved { gap: 9px; }
.api-token-saved-status { display: flex; align-items: center; gap: 9px; padding: 10px 12px; border: 1px solid #bbf7d0; border-radius: 12px; background: #f0fdf4; }
.api-token-saved-status > span { display: grid; width: 23px; height: 23px; place-items: center; border-radius: 50%; background: #16a34a; color: #fff; font-size: 13px; }
.api-token-saved-status div { display: grid; gap: 2px; }.api-token-saved-status strong { color: #166534; font-size: 12px; }.api-token-saved-status small { color: #4b7c59; font-size: 10px; font-weight: 600; }
.api-token-saved button { justify-self:start; display: inline-flex; align-items: center; gap: 7px; padding: 9px 12px; border: 1px solid #93c5fd; border-radius: 10px; background: #eff6ff; color: #1d4ed8; font: 900 11px inherit; cursor: pointer; transition: .18s; }.api-token-saved button:hover { border-color: #2563eb; background: #dbeafe; transform: translateY(-1px); }
@media(max-width:800px){.sms-provider-grid{grid-template-columns:1fr}.sms-provider-head{align-items:flex-start}.sms-clinic-info-note{display:block}.sms-clinic-info-note b{display:block;margin-bottom:2px}}

.sms-templates-section {
  padding: 22px;
}

.sms-section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding-bottom: 18px;
  border-bottom: 1px solid #e8eef6;
}

.add-template-btn,
.save-sms-btn {
  min-height: 42px;
  padding: 0 16px;
  border: 0;
  border-radius: 12px;
  background: #2563eb;
  color: #fff;
  cursor: pointer;
  font-family: inherit;
  font-weight: 900;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .2);
}

.template-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
  margin-top: 18px;
}

.template-card {
  padding: 16px;
  border: 1px solid #dfe8f5;
  border-radius: 16px;
  background: #fbfdff;
}

.birthday-sms-card.is-inactive > :not(.active-switch),
.lead-alert-sms-card.is-inactive > :not(.lead-alert-head),
.lead-alert-sms-card.is-inactive .lead-alert-head > div,
.template-card.is-inactive > :not(.template-card-head) {
  opacity: .46;
  filter: saturate(.55);
}

.lead-alert-template-card.is-inactive > label > span {
  opacity: .46;
  filter: saturate(.55);
}

.template-card.is-inactive .template-card-head > strong {
  opacity: .46;
  filter: saturate(.55);
}

.template-card-head {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 14px;
}

.template-card-head > strong {
  margin-left: auto;
  color: #334155;
  font-size: 13px;
}

.active-switch {
  display: flex;
  align-items: center;
  gap: 5px;
  min-width: 88px;
  justify-content: center;
  padding: 7px 10px;
  border: 1px solid #fecaca;
  border-radius: 10px;
  background: #fff1f2;
  color: #be123c;
  font-size: 11px;
  font-weight: 800;
  cursor: pointer;
  transition: .2s;
}

.active-switch input {
  width: auto;
  accent-color: #22c55e;
  transform: scale(1.15);
}

.active-switch:has(input:checked) {
  border-color: #86efac;
  background: #f0fdf4;
  color: #15803d;
}

.active-switch.always-on {
  border-color: #86efac;
  background: #f0fdf4;
  color: #15803d;
  cursor: default;
}

.delete-template-btn {
  padding: 6px 10px;
  border: 1px solid #fecaca;
  border-radius: 8px;
  background: #fff1f2;
  color: #dc2626;
  cursor: pointer;
  font-family: inherit;
  font-size: 11px;
  font-weight: 800;
}

.template-fields {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.template-fields label,
.template-message-field {
  display: flex;
  flex-direction: column;
  gap: 7px;
  color: #475569;
  font-size: 12px;
  font-weight: 800;
}

.template-fields input,
.template-message-field input,
.template-message-field textarea {
  box-sizing: border-box;
  border: 1px solid #cbd8e8;
  border-radius: 12px;
  background: #fff;
}

.template-message-field input {
  width: 100%;
  height: 46px;
  padding: 0 13px;
  color: #172033;
  font-family: inherit;
  font-size: 13px;
  font-weight: 800;
  outline: 0;
  box-shadow: inset 0 1px 2px rgba(15, 23, 42, .03);
}

.template-message-field input::placeholder { color: #94a3b8; font-weight: 700; }
.template-message-field input:focus { border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59, 130, 246, .12); }

.template-message-field {
  position: relative;
  margin-top: 11px;
}

.template-message-field textarea {
  min-height: 105px;
  padding-bottom: 27px;
}

.template-message-field > small {
  position: absolute;
  bottom: 8px;
  left: 10px;
  color: #94a3b8;
  font-size: 9px;
}

:global(.swal-sms-template-note) { margin: 2px 0 12px; color: #64748b; font: 700 12px inherit; line-height: 1.8; }
:global(.swal-sms-template-input) { min-height: 180px !important; direction: rtl; text-align: right; line-height: 2; font-family: inherit !important; }

.template-variables {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 10px;
}

.template-variables span {
  color: #64748b;
  font-size: 10px;
}

.template-variables button {
  padding: 4px 7px;
  border: 1px solid #bfdbfe;
  border-radius: 7px;
  background: #eff6ff;
  color: #1d4ed8;
  cursor: pointer;
  direction: ltr;
  font-size: 10px;
}

.empty-templates {
  margin-top: 18px;
  padding: 32px;
  border: 1px dashed #bfcee0;
  border-radius: 14px;
  background: #f8fbff;
  color: #64748b;
  text-align: center;
  font-size: 12px;
}

.save-sms-btn {
  display: block;
  margin: 18px 0 0 auto;
  background: #16a34a;
  box-shadow: 0 8px 18px rgba(22, 163, 74, .2);
}

.save-sms-btn:disabled {
  cursor: wait;
  opacity: .65;
}

@media(max-width:900px){ .template-list{ grid-template-columns:1fr; } }
@media(max-width:900px){.payment-settings-grid{grid-template-columns:1fr}}

.satisfaction-settings-wrapper{width:100%;box-sizing:border-box;display:grid;gap:18px;padding:24px;border:1px solid #dbeafe;border-radius:26px;background:#f8fbff;box-shadow:0 14px 38px rgba(37,99,235,.08);text-align:center}.satisfaction-settings-head{display:flex;align-items:center;justify-content:space-between;gap:18px;text-align:right}.satisfaction-settings-head span{color:#2563eb;font-size:11px;font-weight:900}.satisfaction-settings-head h2{margin:5px 0;color:#172033}.satisfaction-settings-head p{margin:0;color:#64748b;font-size:12px;line-height:1.9}.satisfaction-settings-head button,.satisfaction-actions button{height:42px;padding:0 16px;border:0;border-radius:12px;background:#2563eb;color:#fff;font-family:inherit;font-weight:900;cursor:pointer}.satisfaction-builder{display:grid;grid-template-columns:minmax(0,1fr) minmax(360px,.9fr);gap:16px;align-items:start}.satisfaction-question-list{display:grid;gap:10px}.satisfaction-question-editor{display:grid;grid-template-columns:1.2fr .7fr auto;align-items:end;gap:10px;padding:14px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;text-align:right}.question-editor-head{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between}.question-editor-head strong{color:#1e293b}.question-editor-head button{width:32px;height:32px;border:0;border-radius:9px;background:#fee2e2;color:#dc2626;font-size:19px;cursor:pointer}.question-editor-head button:disabled{opacity:.35;cursor:not-allowed}.satisfaction-question-editor label{display:grid;gap:7px;color:#334155;font-size:11px;font-weight:900}.satisfaction-question-editor input,.satisfaction-question-editor select,.satisfaction-preview input,.satisfaction-preview textarea{box-sizing:border-box;width:100%;min-height:40px;padding:0 11px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;font-family:inherit;text-align:center}.satisfaction-switch{align-self:center;justify-self:center}.satisfaction-preview{display:grid;gap:15px;padding:20px;border:1px solid #e2e8f0;border-radius:22px;background:#fff;text-align:center}.satisfaction-preview h3{margin:0;color:#0f172a;font-size:22px}.satisfaction-preview-question{display:grid;gap:10px;justify-items:center;padding:15px;border:1px solid #eef2f7;border-radius:16px;background:#fbfdff}.satisfaction-preview-question strong{color:#1e293b;font-size:14px}.satisfaction-options{display:flex;justify-content:center;gap:7px;flex-wrap:wrap}.satisfaction-option{min-width:72px;height:36px;padding:0 12px;border:2px solid transparent;border-radius:999px;background:#f8fafc;font-family:inherit;font-size:11px;font-weight:1000;cursor:pointer;transition:.18s}.satisfaction-option.excellent{color:#166534;background:#dcfce7}.satisfaction-option.good{color:#15803d;background:#f0fdf4}.satisfaction-option.average{color:#475569;background:#f1f5f9}.satisfaction-option.bad{color:#b91c1c;background:#fee2e2}.satisfaction-option.weak{color:#fff;background:#dc2626}.satisfaction-option.selected{transform:translateY(-2px);box-shadow:0 8px 18px rgba(15,23,42,.16)}.satisfaction-option.excellent.selected{border-color:#166534;background:#15803d;color:#fff}.satisfaction-option.good.selected{border-color:#22c55e;background:#bbf7d0;color:#14532d}.satisfaction-option.average.selected{border-color:#64748b;background:#cbd5e1;color:#1e293b}.satisfaction-option.bad.selected{border-color:#f87171;background:#fecaca;color:#7f1d1d}.satisfaction-option.weak.selected{border-color:#7f1d1d;background:#991b1b;color:#fff}.satisfaction-preview textarea{min-height:92px;padding:12px;resize:vertical}.satisfaction-actions{display:flex;align-items:center;justify-content:flex-end;gap:10px}.satisfaction-actions span{margin-left:auto;color:#15803d;font-size:12px;font-weight:900}.satisfaction-actions button{background:#64748b}.satisfaction-actions button.primary{background:#16a34a}
.satisfaction-integration-card{position:relative;display:grid;gap:0;margin-top:18px;padding:20px 22px;border:1px solid #dbe4ef;border-radius:22px;background:linear-gradient(135deg,#fff 0%,#f7faff 100%);box-shadow:0 12px 28px rgba(30,64,175,.06);text-align:right;overflow:hidden}
.satisfaction-integration-card.is-active{border-color:#bfdbfe}
.satisfaction-integration-top{display:flex;align-items:center;gap:15px;min-width:0}
.satisfaction-integration-icon{flex:none;display:grid;place-items:center;width:48px;height:48px;border-radius:15px;background:#eaf2ff;color:#2563eb;font-size:25px;font-weight:800}
.satisfaction-integration-heading{min-width:0;flex:1}
.satisfaction-integration-heading span{color:#2563eb;font-size:10px;font-weight:900}
.satisfaction-integration-heading h3{margin:3px 0;color:#172033;font-size:16px}
.satisfaction-integration-heading p{margin:0;color:#64748b;font-size:11px;line-height:1.8}
.satisfaction-integration-switch{position:relative;display:flex;align-items:center;gap:9px;flex:none;cursor:pointer;color:#64748b;font-size:12px}
.satisfaction-integration-switch input{position:absolute;opacity:0;pointer-events:none}
.satisfaction-integration-switch i{position:relative;width:40px;height:23px;border-radius:999px;background:#cbd5e1;transition:background .2s}
.satisfaction-integration-switch i:after{content:'';position:absolute;top:3px;right:3px;width:17px;height:17px;border-radius:50%;background:#fff;box-shadow:0 1px 4px #0f172a33;transition:transform .2s}
.satisfaction-integration-switch input:checked+i{background:#2563eb}
.satisfaction-integration-switch input:checked+i:after{transform:translateX(-17px)}
.satisfaction-integration-switch input:focus-visible+i{outline:3px solid #93c5fd;outline-offset:2px}
.satisfaction-integration-switch b{min-width:40px}
.satisfaction-integration-body{display:grid;gap:14px;margin-top:20px;padding-top:19px;border-top:1px solid #e2e8f0}
.satisfaction-integration-url{display:grid;gap:8px;color:#334155;font-size:12px;font-weight:900}
.satisfaction-integration-url input{width:100%;box-sizing:border-box;padding:12px 14px;border:1px solid #cbd5e1;border-radius:12px;background:#fff;color:#172033;font:inherit;text-align:left;outline:none;direction:ltr}
.satisfaction-integration-url input:focus{border-color:#60a5fa;box-shadow:0 0 0 3px #dbeafe}
.satisfaction-integration-hint{margin:0;color:#64748b;font-size:11px;line-height:1.9}
.satisfaction-integration-hint code{padding:2px 5px;border-radius:5px;background:#eff6ff;color:#1d4ed8}
.satisfaction-integration-docs{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:14px;border:1px solid #dbeafe;border-radius:14px;background:#eff6ff}
.satisfaction-integration-docs>div{display:grid;gap:4px}
.satisfaction-integration-docs strong{color:#1e3a8a;font-size:12px}
.satisfaction-integration-docs small{color:#64748b;font-size:10px}
.satisfaction-integration-docs>a{max-width:100%;overflow-wrap:anywhere;color:#1d4ed8;font-size:11px;font-weight:800;text-decoration:underline;text-underline-offset:3px}
.satisfaction-integration-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.satisfaction-integration-actions span,.satisfaction-integration-feedback{color:#15803d;font-size:11px;font-weight:800}
.satisfaction-integration-actions a{color:#2563eb;font-size:11px;font-weight:800}
.satisfaction-integration-actions button,.satisfaction-integration-disable-save{margin-right:auto;padding:11px 16px;border:0;border-radius:11px;background:#2563eb;color:#fff;font:inherit;font-size:12px;font-weight:800;cursor:pointer}
.satisfaction-integration-disable-save{margin-top:14px;background:#64748b}
.satisfaction-integration-actions button:disabled,.satisfaction-integration-disable-save:disabled{opacity:.6}
.voip-settings-wrapper{max-width:900px;margin:0 auto}
.voip-card{margin-top:0}
.voip-token{display:grid;gap:6px}
.voip-token small{color:#64748b;font-size:10.5px}
.voip-token-row{display:flex;gap:8px;align-items:stretch}
.voip-token-row input{flex:1;min-width:0;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;letter-spacing:.2px;background:#f8fafc!important}
.voip-token-row button{flex:none;padding:0 16px;border:1px solid #bfdbfe;border-radius:12px;background:#eff6ff;color:#1d4ed8;font:inherit;font-size:12px;font-weight:800;cursor:pointer}
.voip-off{margin:0;padding:10px 12px;border-radius:12px;background:#fef3c7;color:#92400e;font-size:11.5px;line-height:1.8}
.voip-incoming-card{margin-top:18px}
.voip-incoming-endpoint{display:grid;gap:8px}
.voip-incoming-endpoint>small{color:#64748b;font-size:11px;line-height:1.8}
.voip-user-toggles{margin-top:14px}
.voip-user-toggles .voip-incoming-list-head{flex-direction:column;align-items:flex-start;gap:3px;margin-top:0}
.voip-user-toggles .voip-incoming-list-head small{color:#64748b;font-size:11px}
.voip-user-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:8px;margin-top:10px}
.voip-user-row{display:flex;align-items:center;gap:10px;padding:9px 11px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;cursor:pointer}
.voip-user-row.off{background:#f8fafc}
.voip-user-row.off .voip-user-name strong{color:#94a3b8}
.voip-user-avatar{width:32px;height:32px;flex:0 0 32px;display:grid;place-items:center;overflow:hidden;border-radius:50%;background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;font-size:12px;font-weight:900}
.voip-user-avatar img{width:100%;height:100%;object-fit:cover}
.voip-user-name{min-width:0;flex:1;display:grid;gap:2px}
.voip-user-name strong{overflow:hidden;color:#1e293b;font-size:12px;text-overflow:ellipsis;white-space:nowrap}
.voip-user-name small{color:#b45309;font-size:10px}
.voip-user-name small.voip-user-masked{color:#64748b}
.voip-user-switch{flex:0 0 auto}
.voip-incoming-list-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px;color:#243b5b}
.voip-incoming-list-head button{border:1px solid #bfdbfe;border-radius:9px;background:#eff6ff;color:#1d4ed8;padding:7px 11px;font:inherit;font-size:11px;cursor:pointer}
.voip-incoming-list{display:grid;gap:8px;max-height:380px;overflow:auto;margin-top:10px}
.voip-incoming-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) auto;align-items:center;gap:14px;padding:11px 13px;border:1px solid #e2e8f0;border-radius:12px;background:#fff}
.voip-incoming-row>div{display:grid;gap:4px;min-width:0}
.voip-incoming-row strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#1e293b;font-size:12px}
.voip-incoming-row small,.voip-incoming-row time{color:#64748b;font-size:10.5px}
.voip-incoming-state{width:fit-content;padding:3px 8px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:10.5px;font-weight:800}
.voip-incoming-state.live{background:#dcfce7;color:#15803d}
.voip-incoming-state.missed{background:#fef2f2;color:#dc2626}
.voip-incoming-empty{margin:12px 0 0;color:#64748b;font-size:12px}
.voip-incoming-feedback{margin:0;color:#1d4ed8;font-size:11.5px;font-weight:700}
@media(max-width:640px){.voip-incoming-row{grid-template-columns:1fr auto}.voip-incoming-row>div:nth-child(2){grid-column:1}.voip-incoming-row time{grid-column:2;grid-row:1}}
@media(max-width:640px){.satisfaction-integration-card{padding:16px}.satisfaction-integration-top{align-items:flex-start;flex-wrap:wrap}.satisfaction-integration-icon{width:42px;height:42px}.satisfaction-integration-switch{width:100%;justify-content:flex-start;margin-top:5px}.satisfaction-integration-actions button{width:100%;margin-right:0}}
.satisfaction-question-editor{cursor:grab}.satisfaction-question-editor.dragging{opacity:.55;border-color:#60a5fa;background:#eff6ff;cursor:grabbing}.drag-handle{width:30px;height:30px;display:grid;place-items:center;border-radius:9px;background:#f1f5f9;color:#64748b;font-size:16px;cursor:grab}.question-actions{display:flex;align-items:center;gap:6px}.question-actions button{background:#f1f5f9!important;color:#475569!important;font-size:14px!important}.question-actions button:last-child{background:#fee2e2!important;color:#dc2626!important;font-size:19px!important}
.satisfaction-required-toggle{height:40px;align-self:end;justify-self:start;display:inline-flex!important;grid-template-columns:none!important;align-items:center;gap:8px;padding:0 10px!important;border:1px solid #e2e8f0;border-radius:999px;background:#f8fafc;color:#64748b;font-size:11px;font-weight:900;cursor:pointer;transition:border-color .18s ease,background-color .18s ease,color .18s ease,box-shadow .18s ease}.satisfaction-required-toggle input{position:absolute;opacity:0;pointer-events:none}.satisfaction-required-toggle .toggle-track{position:relative;width:30px;height:18px;flex:0 0 30px;border-radius:999px;background:#cbd5e1;transition:background-color .18s ease}.satisfaction-required-toggle .toggle-track i{position:absolute;top:3px;right:3px;width:12px;height:12px;border-radius:999px;background:#fff;box-shadow:0 1px 4px rgba(15,23,42,.18);transition:transform .18s ease}.satisfaction-required-toggle b{line-height:1;color:inherit}.satisfaction-required-toggle.required{border-color:#bbf7d0;background:#f0fdf4;color:#15803d;box-shadow:0 8px 18px rgba(34,197,94,.08)}.satisfaction-required-toggle.required .toggle-track{background:#22c55e}.satisfaction-required-toggle.required .toggle-track i{transform:translateX(-12px)}.satisfaction-required-toggle:hover{border-color:#bfdbfe;background:#fff}
.satisfaction-option-editor{grid-column:1/-1;display:grid;gap:10px;padding:13px;border:1px solid #dbeafe;border-radius:14px;background:#f8fbff}.satisfaction-option-editor-head{display:flex;align-items:center;justify-content:space-between;gap:10px}.satisfaction-option-editor-head strong{color:#1e3a8a;font-size:12px}.satisfaction-option-editor-head small{color:#64748b;font-size:10px}.satisfaction-option-editor-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px}.satisfaction-option-editor-row{display:grid!important;gap:7px!important;padding:9px;border:1px solid #dbeafe;border-radius:12px;background:#fff;transition:.18s}.satisfaction-option-editor-row.disabled{opacity:.58;background:#f1f5f9}.satisfaction-option-editor-row>input{min-width:0!important;height:36px!important;min-height:36px!important;padding:0 8px!important}.satisfaction-option-toggle{position:relative;display:flex;align-items:center;justify-content:center;gap:6px;color:#64748b;font-size:10px;font-weight:900;cursor:pointer}.satisfaction-option-toggle>input{position:absolute!important;width:1px!important;min-height:1px!important;opacity:0;pointer-events:none}.satisfaction-option-toggle i{position:relative;width:28px;height:17px;border-radius:999px;background:#cbd5e1;transition:.18s}.satisfaction-option-toggle i:after{content:'';position:absolute;top:3px;right:3px;width:11px;height:11px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.2);transition:.18s}.satisfaction-option-toggle.active{color:#15803d}.satisfaction-option-toggle.active i{background:#22c55e}.satisfaction-option-toggle.active i:after{transform:translateX(-11px)}.satisfaction-no-options{color:#b91c1c;font-size:11px;font-weight:900}
.satisfaction-copy-editor{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:14px;border:1px solid #dbeafe;border-radius:16px;background:#fff;text-align:right}.satisfaction-copy-editor label{display:grid;gap:7px;color:#334155;font-size:11px;font-weight:900}.satisfaction-copy-editor .satisfaction-title-field{grid-column:1/-1}.satisfaction-copy-editor input,.satisfaction-copy-editor textarea{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;line-height:1.8}.satisfaction-copy-editor textarea{resize:vertical}.satisfaction-preview-title{display:inline-flex;justify-self:center;padding:6px 14px;border-radius:999px;background:#e3efe9;color:#1f6f54;font-size:12px;font-weight:900}.satisfaction-preview-copy,.satisfaction-preview-completion{margin:0;color:#64748b;font-size:12px;line-height:1.9}.satisfaction-preview-completion{padding:10px;border-radius:10px;background:#f0fdf4;color:#15803d}

.satisfaction-question-editor .satisfaction-option-toggle{display:flex!important;grid-template-columns:none!important;align-items:center;justify-content:center;gap:6px!important;color:#64748b;font-size:10px}
.satisfaction-question-editor .satisfaction-option-toggle.active{color:#15803d}
@media(max-width:768px){ .top-tabs{ align-items:center; gap:6px; } .tab-btn{flex:0 0 auto;padding:7px 12px;text-align:center}.row-box,.user-two-line-form,.template-fields,.lead-alert-options{ grid-template-columns:1fr; } .password-eye-field,.user-control-column,.personal-report-toggle{ grid-column:auto; grid-row:auto; }.personal-report-toggle{ justify-self:start; }.user-control-column{ grid-template-columns:1fr 42px; } .accordion{ width:100%; } .sms-provider-card,.sms-section-head,.lead-alert-head,.satisfaction-settings-head,.satisfaction-option-editor-head{ align-items:stretch; flex-direction:column; } .provider-field{ width:100%; }.payment-settings-wrapper,.satisfaction-settings-wrapper{padding:16px}.payment-settings-head{align-items:flex-start;flex-direction:column}.payment-settings-actions,.satisfaction-actions{align-items:stretch;flex-direction:column}.payment-settings-actions button,.satisfaction-actions button{width:100%}.lead-recipient-field>div{flex-direction:column}.lead-recipient-field button{height:42px}.satisfaction-builder,.satisfaction-question-editor,.satisfaction-option-editor-grid,.satisfaction-copy-editor{grid-template-columns:1fr}.satisfaction-preview{padding:14px}.satisfaction-actions span{margin-left:0} }
@media(min-width:769px) and (max-width:1180px){.satisfaction-option-editor-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(min-width:769px) and (max-width:1180px){ .user-two-line-form{ grid-template-columns:1fr 150px 1fr; }.password-eye-field{ grid-column:1; }.user-control-column{ grid-column:2; } }

/* Unified settings actions */
.tab-btn,
.save-all-btn,
.add-payment-option,
.payment-settings-actions button,
.lead-recipient-field button,
.add-template-btn,
.save-sms-btn,
.delete-template-btn {
  min-height: var(--ui-action-height);
  border-radius: var(--ui-action-radius);
  font-size: var(--ui-action-font-size);
  font-weight: 900;
  transition: transform 160ms ease, background-color 160ms ease, border-color 160ms ease, box-shadow 160ms ease;
}

.tab-btn {
  height: var(--ui-action-height);
  padding: 0 15px;
  border: 1px solid var(--ui-action-primary-border);
  background: var(--ui-action-primary-soft);
  color: var(--ui-action-primary);
}

.tab-btn:hover,
.save-all-btn:hover,
.payment-settings-actions button:hover,
.lead-recipient-field button:hover,
.add-template-btn:hover,
.save-sms-btn:hover {
  transform: translateY(-1px);
}

.tab-btn.active {
  background: var(--ui-action-primary);
  color: #fff;
  box-shadow: var(--ui-action-shadow);
}

.save-all-btn,
.payment-settings-actions button,
.lead-recipient-field button,
.add-template-btn,
.save-sms-btn {
  min-width: 150px;
  height: var(--ui-action-height);
  padding: 0 16px;
  border: 1px solid var(--ui-action-primary);
  background: var(--ui-action-primary);
  color: #fff;
  box-shadow: var(--ui-action-shadow);
}

.save-all-btn:hover,
.payment-settings-actions button:hover,
.lead-recipient-field button:hover,
.add-template-btn:hover,
.save-sms-btn:hover {
  background: var(--ui-action-primary-hover);
  border-color: var(--ui-action-primary-hover);
}

.add-payment-option {
  height: var(--ui-action-height);
  border: 1px solid var(--ui-action-primary-border);
  background: var(--ui-action-primary-soft);
  color: var(--ui-action-primary);
}

.delete-template-btn {
  height: var(--ui-action-height);
  padding: 0 13px;
  border: 1px solid var(--ui-action-danger-border);
  background: var(--ui-action-danger-soft);
  color: var(--ui-action-danger);
}

.add-btn,
.remove-btn,
.payment-option-row button {
  width: var(--ui-action-height);
  height: var(--ui-action-height);
  border-radius: var(--ui-action-radius);
}
.accordion-body.wallet-settings-body{gap:0;padding:0;direction:rtl}
.wallet-head,.wallet-sms-row{display:flex;align-items:center;gap:12px;padding:16px 18px}
.wallet-head{background:#f8fbff;border-bottom:1px solid #eef2ff}
.wallet-head-copy{display:grid;flex:1;min-width:0;gap:3px;text-align:right}
.wallet-head-copy strong{color:#17243b;font-size:14px;line-height:1.6}
.wallet-head-copy small,.wallet-service-rules small{color:#61718b;font-size:11px;font-weight:600;line-height:1.7}
.wallet-switch{position:relative;display:inline-flex;align-items:center;flex:0 0 auto;gap:8px;margin:0;cursor:pointer;color:#6b778c;font-size:12px;font-weight:800}
.wallet-switch input{position:absolute;width:1px!important;height:1px!important;min-height:0;margin:0;padding:0;opacity:0}
.wallet-switch-track{position:relative;flex:0 0 38px;width:38px;height:22px;border-radius:999px;background:#bdc8d8;transition:background .2s}
.wallet-switch-track::after{content:'';position:absolute;top:3px;right:3px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 4px #26334833;transition:transform .2s}
.wallet-switch input:checked + .wallet-switch-track{background:#359a78}
.wallet-switch input:checked + .wallet-switch-track::after{transform:translateX(-16px)}
.wallet-switch input:checked ~ .wallet-switch-label{color:#167354}
.wallet-switch input:focus-visible + .wallet-switch-track{outline:3px solid #a9c7ff;outline-offset:3px}
.wallet-default-rule{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;padding:16px 18px 4px}
.wallet-default-rule>label{display:grid;gap:7px;min-width:0;color:#334155;font-size:12px;font-weight:800;text-align:right}
.wallet-control{box-sizing:border-box;width:100%;height:46px;min-height:46px;margin:0;padding:0 12px;border:1px solid #dbe3ed;border-radius:12px;background:#fff;color:#1e293b;font:inherit;font-size:13px;font-weight:700;text-align:right}
select.wallet-control{appearance:none;padding-left:32px;background-color:#fff;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 8'%3E%3Cpath fill='none' stroke='%2364758b' stroke-width='1.6' stroke-linecap='round' d='M1 1.5 6 6.5 11 1.5'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:left 12px center;background-size:12px}
.wallet-field{display:flex;align-items:center;gap:8px;box-sizing:border-box;width:100%;height:46px;padding:0 12px;border:1px solid #dbe3ed;border-radius:12px;background:#fff}
.wallet-field input{flex:1;width:auto!important;min-width:0;height:auto!important;min-height:0!important;margin:0;padding:0!important;border:0!important;border-radius:0;background:transparent!important;box-shadow:none!important}
.wallet-field em{flex:0 0 auto;color:#64748b;font-style:normal;font-size:12px;font-weight:800}
.wallet-service-rules{display:grid;gap:10px;margin:14px 18px 0;padding:14px;border:1px solid #e8eefc;border-radius:16px;background:#f8fbff}
.wallet-service-rules header{display:flex;align-items:center;gap:12px}
.wallet-service-rules header div{display:grid;flex:1;gap:3px;min-width:0;text-align:right}
.wallet-service-rules header strong{color:#17243b;font-size:13px}
.wallet-service-rules header button{flex:0 0 auto;width:auto;height:36px;margin:0;border:0;border-radius:10px;padding:0 12px;background:#dbeafe;color:#1d4ed8;font-family:inherit;font-size:12px;font-weight:800;cursor:pointer;white-space:nowrap}
.wallet-service-rule{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,.8fr) minmax(0,.7fr) 36px;gap:8px;align-items:center}
.wallet-rule-remove{width:36px;height:36px;padding:0;border:0;border-radius:10px;background:#fee2e2;color:#b91c1c;font-size:18px;cursor:pointer}
.wallet-sms-row{margin-top:14px;border-top:1px solid #eef2ff}
.wallet-sms-edit{flex:0 0 auto;width:auto;height:36px;margin:0;padding:0 12px;border:1px solid #86efac;border-radius:10px;background:#f0fdf4;color:#166534;font-family:inherit;font-size:12px;font-weight:800;cursor:pointer;white-space:nowrap}
#referral-reward-sms{scroll-margin-top:88px}
#referral-reward-sms .template-message-field,#referral-reward-sms .sms-template-parameter-list,#referral-reward-sms>.sms-sample-text-btn{grid-column:1/-1}
.sms-template-parameter-list bdi{display:inline-block;min-width:77px;padding:5px 8px;border-radius:7px;background:#fef3c7;color:#92400e;direction:ltr;font-size:10px;font-weight:900;text-align:center;unicode-bidi:isolate}
@media(max-width:760px){.wallet-default-rule,.wallet-service-rule{grid-template-columns:1fr}.wallet-head,.wallet-sms-row{align-items:flex-start;flex-wrap:wrap}.wallet-rule-remove{height:36px}}
.birthday-automation-body { padding: 0; }
.birthday-automation-card { display: grid; gap: 0; color: #17243b; }
.birthday-automation-head { display: flex; align-items: center; gap: 14px; padding: 24px; background: #f8fbff; }
.birthday-automation-icon { display: grid; flex: 0 0 46px; place-items: center; width: 46px; height: 46px; border-radius: 15px; background: #e8efff; color: #4967d5; font-size: 27px; }
.birthday-automation-intro { display: grid; flex: 1; min-width: 0; gap: 4px; }
.birthday-automation-intro strong { font-size: 16px; line-height: 1.6; }
.birthday-automation-intro small { color: #61718b; font-size: 12px; line-height: 1.8; }
.birthday-automation-switch { display: inline-flex; align-items: center; flex: 0 0 auto; gap: 8px; cursor: pointer; color: #6b778c; font-size: 12px; font-weight: 800; }
.birthday-automation-switch input { position: absolute; width: 1px; height: 1px; padding: 0; opacity: 0; }
.birthday-switch-track { position: relative; width: 38px; height: 22px; border-radius: 999px; background: #bdc8d8; transition: background .2s; }
.birthday-switch-track::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 4px #26334833; transition: transform .2s; }
.birthday-automation-switch input:checked + .birthday-switch-track { background: #359a78; }
.birthday-automation-switch input:checked + .birthday-switch-track::after { transform: translateX(-16px); }
.birthday-automation-switch input:checked ~ .birthday-switch-label { color: #167354; }
.birthday-automation-switch input:focus-visible + .birthday-switch-track { outline: 3px solid #a9c7ff; outline-offset: 3px; }
.birthday-template-ready, .birthday-template-warning { display: flex; align-items: center; gap: 10px; margin: 18px 24px 0; padding: 12px 14px; border-radius: 12px; font-size: 12px; line-height: 1.8; }
.birthday-template-ready { background: #edf9f2; color: #176648; }
.birthday-template-ready > span:first-child { display: grid; flex: 0 0 20px; place-items: center; width: 20px; height: 20px; border-radius: 50%; background: #ccefd9; font-weight: 900; }
.birthday-template-ready b { display: inline-block; max-width: 100%; margin-right: 5px; overflow-wrap: anywhere; font-size: 11px; }
.birthday-template-warning { border: 1px solid #f7d9a5; background: #fffbf1; color: #8d5d11; }
.birthday-template-warning > span { display: grid; flex: 0 0 22px; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: #fff0cc; font-weight: 900; }
.birthday-template-warning p { display: grid; flex: 1; gap: 2px; margin: 0; }
.birthday-template-warning small { color: #957346; font-size: 11px; }
.birthday-template-warning button { border: 1px solid #edcf91; border-radius: 9px; padding: 8px 11px; background: #fff; color: #825512; font: inherit; font-size: 11px; font-weight: 800; cursor: pointer; }
.birthday-automation-card fieldset { min-width: 0; margin: 20px 24px 0; padding: 0; border: 0; }
.birthday-automation-card legend { margin-bottom: 12px; color: #243550; font-size: 13px; font-weight: 800; }
.birthday-timing-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.birthday-timing-options label { display: flex; align-items: flex-start; gap: 11px; min-width: 0; min-height: 88px; box-sizing: border-box; padding: 16px; border: 1px solid #dce5f0; border-radius: 13px; background: #fff; cursor: pointer; transition: border-color .2s, background .2s, box-shadow .2s; }
.birthday-timing-options label.selected { border-color: #83a6ec; background: #f3f7ff; box-shadow: 0 0 0 2px #eaf1ff; }
.birthday-timing-options input { flex: 0 0 auto; box-sizing: border-box; width: 17px; height: 17px; margin: 3px 0 0; padding: 0; accent-color: #5279db; }
.birthday-timing-options label span { display: grid; min-width: 0; gap: 4px; }
.birthday-timing-options strong { color: #243550; font-size: 13px; line-height: 1.6; }
.birthday-timing-options small { color: #718099; font-size: 11px; line-height: 1.7; }
.birthday-automation-card fieldset:disabled .birthday-timing-options { opacity: .65; }
.birthday-automation-card fieldset:disabled .birthday-timing-options label { cursor: default; }
.birthday-days-before { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin: 14px 24px 0; padding: 15px 16px; border: 1px solid #e1e9f5; border-radius: 12px; background: #f8fbff; }
.birthday-days-before > span { display: grid; gap: 3px; }
.birthday-days-before strong { color: #243550; font-size: 12px; }
.birthday-days-before small { color: #718099; font-size: 11px; }
.birthday-days-before > div { display: flex; align-items: center; flex: 0 0 auto; gap: 8px; color: #586980; }
.birthday-days-before input { width: 70px; height: 38px; box-sizing: border-box; padding: 0 5px; border: 1px solid #ccd9eb; border-radius: 9px; background: #fff; color: #243550; text-align: center; font: inherit; }
.birthday-days-before b { font-size: 11px; }
.birthday-automation-card::after { content: ''; display: block; height: 24px; }
@media (max-width: 680px) {
  .birthday-automation-head { flex-wrap: wrap; padding: 18px; }
  .birthday-automation-switch { margin-right: auto; }
  .birthday-template-ready, .birthday-template-warning { margin: 16px 18px 0; }
  .birthday-template-warning { flex-wrap: wrap; }
  .birthday-template-warning button { width: 100%; }
  .birthday-automation-card fieldset { margin: 20px 18px 0; }
  .birthday-timing-options { grid-template-columns: 1fr; }
  .birthday-timing-options label { min-height: 70px; }
  .birthday-days-before { margin-right: 18px; margin-left: 18px; }
}
@media (max-width: 440px) { .birthday-days-before { align-items: flex-start; flex-direction: column; } }
</style>

<style>
/* پنجرهٔ انتخاب قالب‌های SHSMS؛ Swal بیرون از scope کامپوننت رندر می‌شود. */
.sms-pick-popup{overflow:hidden;border-radius:22px!important;box-shadow:0 30px 80px rgba(15,23,42,.28)!important}
.sms-pick-popup .sms-pick-container{margin:0!important;padding:0!important;text-align:right;overflow:visible}
.sms-pick{display:flex;flex-direction:column;max-height:min(78vh,720px);direction:rtl;background:#fff}
.sms-pick-head{display:flex;align-items:center;gap:14px;padding:22px 22px 16px;background:linear-gradient(135deg,#eff6ff 0%,#f8fafc 70%);border-bottom:1px solid #e2e8f0}
.sms-pick-logo{display:grid;place-items:center;flex:0 0 46px;height:46px;border-radius:14px;background:linear-gradient(135deg,#2563eb,#60a5fa);color:#fff;box-shadow:0 10px 22px rgba(37,99,235,.28)}
.sms-pick-logo svg{width:24px;height:24px}
.sms-pick-head h2{margin:0 0 4px;color:#0f172a;font-size:16px;font-weight:900}
.sms-pick-head p{margin:0;color:#64748b;font-size:11.5px;font-weight:700;line-height:1.7}
.sms-pick-stats{display:flex;gap:8px;padding:14px 22px 0}
.sms-pick-stats span{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;font-size:11px;font-weight:800}
.sms-pick-stats b{font-size:13px;font-weight:900}
.sms-pick-stats .is-new{background:#eff6ff;color:#1d4ed8}
.sms-pick-stats .is-done{background:#f0fdf4;color:#15803d}
.sms-pick-all{display:flex;align-items:center;gap:10px;margin:12px 22px 0;padding:11px 14px;border:1.5px solid #bfdbfe;border-radius:14px;background:#f8fbff;color:#1e3a8a;font-size:12.5px;font-weight:900;cursor:pointer;user-select:none}
.sms-pick-all b{margin-inline-start:auto;padding:3px 10px;border-radius:999px;background:#dbeafe;color:#1d4ed8;font-size:11px}
.sms-pick-scroll{flex:1 1 auto;min-height:0;overflow:auto;padding:6px 22px 18px;overscroll-behavior:contain}
.sms-pick-group{margin-top:14px}
.sms-pick-group h3{margin:0 0 8px;padding-inline-start:4px;color:#94a3b8;font-size:10.5px;font-weight:900;letter-spacing:.02em}
.sms-pick-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:12px;margin-bottom:7px;padding:11px 13px;border:1.5px solid #e2e8f0;border-radius:14px;background:#fff;cursor:pointer;transition:border-color .15s,background .15s,box-shadow .15s;user-select:none}
.sms-pick-row:hover{border-color:#93c5fd}
.sms-pick-row:has(input:checked){border-color:#60a5fa;background:#f5f9ff;box-shadow:0 4px 14px rgba(37,99,235,.08)}
.sms-pick-row>span{display:grid;gap:3px;min-width:0}
.sms-pick-row strong{color:#0f172a;font-size:12.5px;font-weight:900}
.sms-pick-row code{overflow:hidden;color:#64748b;font:600 10.5px ui-monospace,Menlo,monospace!important;text-overflow:ellipsis;white-space:nowrap;text-align:right}
.sms-pick-row.is-defined{cursor:default;border-style:dashed;background:#fafafa}
.sms-pick-row.is-defined:hover{border-color:#e2e8f0}
.sms-pick-row.is-defined strong{color:#64748b}
.sms-pick input{position:absolute;opacity:0;pointer-events:none}
.sms-pick-box,.sms-pick-done{display:grid;place-items:center;width:22px;height:22px;border-radius:7px;font-style:normal}
.sms-pick-box{border:2px solid #cbd5e1;background:#fff;color:transparent;transition:.15s}
.sms-pick-box svg,.sms-pick-done svg{width:14px;height:14px}
.sms-pick input:checked+.sms-pick-box{border-color:#2563eb;background:#2563eb;color:#fff}
.sms-pick input:indeterminate+.sms-pick-box{border-color:#2563eb;background:#2563eb;color:transparent;background-image:linear-gradient(#fff,#fff);background-size:10px 2.5px;background-position:center;background-repeat:no-repeat}
.sms-pick input:focus-visible+.sms-pick-box{outline:3px solid rgba(37,99,235,.3);outline-offset:2px}
.sms-pick-done{background:#dcfce7;color:#16a34a}
.sms-pick-row em{padding:4px 10px;border-radius:999px;font-size:10px;font-style:normal;font-weight:900;white-space:nowrap}
.sms-pick-row em.is-new{background:#dbeafe;color:#1d4ed8}
.sms-pick-row em.is-approved{background:#dcfce7;color:#15803d}
.sms-pick-row em.is-pending{background:#fef3c7;color:#b45309}
.sms-pick-row em.is-rejected{background:#fee2e2;color:#b91c1c}
.sms-pick-row em.is-missing{background:#e2e8f0;color:#334155}
.sms-pick-row em.is-link{background:#ede9fe;color:#6d28d9}
.sms-pick-head.is-rejected{background:linear-gradient(135deg,#fef2f2 0%,#f8fafc 70%)}
.sms-pick-head.is-rejected .sms-pick-logo{background:linear-gradient(135deg,#dc2626,#f87171);box-shadow:0 10px 22px rgba(220,38,38,.25)}
.sms-pick-head p[dir=ltr]{font:600 11px ui-monospace,Menlo,monospace!important;text-align:right}
.sms-resend{direction:rtl;background:#fff}
.sms-resend-body{display:grid;gap:10px;padding:16px 22px 18px}
.sms-resend-body label{color:#0f172a;font-size:12px;font-weight:900}
.sms-resend-body textarea{width:100%;box-sizing:border-box;padding:12px 14px;border:1.5px solid #cbd5e1;border-radius:12px;background:#f8fafc;color:#0f172a;font-size:13px;line-height:1.9;resize:vertical;outline:none;transition:.15s}
.sms-resend-body textarea:focus{border-color:#3b82f6;background:#fff;box-shadow:0 0 0 4px rgba(59,130,246,.12)}
.sms-resend-tools{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.sms-resend-tools small{color:#64748b;font-size:11px;font-weight:700}
.sms-resend-tools code{padding:1px 5px;border-radius:5px;background:#eef2ff;color:#4338ca;font:700 10.5px ui-monospace,Menlo,monospace!important}
.sms-resend-tools button{padding:6px 12px;border:1.5px solid #bfdbfe;border-radius:9px;background:#eff6ff;color:#1d4ed8;font:900 11px Vazir,sans-serif;cursor:pointer}
.sms-resend-preview{padding:10px 12px;border:1px dashed #cbd5e1;border-radius:12px;background:#fcfdff}
.sms-resend-preview small{display:block;margin-bottom:4px;color:#94a3b8;font-size:10px;font-weight:900}
.sms-resend-preview p{margin:0;color:#1e293b;font-size:12.5px;font-weight:700;line-height:2.1}
.sms-resend-body textarea.is-invalid{border-color:#f87171;background:#fff7f7}
.sms-resend-errors{display:grid;gap:4px;margin:0;padding:9px 12px 9px 12px;padding-inline-start:26px;border-radius:10px;background:#fee2e2;color:#991b1b;font-size:11.5px;font-weight:800;line-height:1.8}
.sms-resend-errors[hidden],.sms-resend-warn[hidden]{display:none}
.sms-resend-warn{margin:0;padding:8px 11px;border-radius:10px;background:#fef9c3;color:#854d0e;font-size:11px;font-weight:800}
.sms-var.is-bad{background:#fee2e2;color:#b91c1c}
.sms-var{display:inline-block;margin:0 2px;padding:0 7px;border-radius:7px;background:#eef2ff;color:#4338ca;font:700 11px/1.9 ui-monospace,Menlo,monospace!important}
body.dark .sms-resend-preview{background:#25282f;border-color:#33373f}
body.dark .sms-resend-preview p{color:#e2e8f0}
.sms-resend-note{margin:0;padding:8px 11px;border-radius:10px;background:#fffbeb;color:#92400e;font-size:11px;font-weight:800}
body.dark .sms-resend{background:#1f2228}
body.dark .sms-resend-body label{color:#f1f5f9}
body.dark .sms-resend-body textarea{background:#25282f;border-color:#33373f;color:#f1f5f9}
.sms-pick-stats .is-rejected{background:#fef2f2;color:#b91c1c}
.sms-pick-row.is-rejected{border:1.5px solid #fca5a5;background:#fff7f7}
.sms-pick-row.is-rejected .sms-pick-done{background:#fee2e2;color:#dc2626}
.sms-pick-row.is-rejected strong{color:#991b1b}
.sms-pick-reject{grid-column:1/-1;margin:2px 0 0;padding:8px 11px;border-radius:10px;background:#fee2e2;color:#7f1d1d;font-size:11.5px;font-weight:700;line-height:1.8}
.sms-pick-reject b{color:#b91c1c;font-weight:900}
body.dark .sms-pick-row.is-rejected{background:#2a1d1f;border-color:#7f1d1d}
body.dark .sms-pick-reject{background:#3b1d1f;color:#fecaca}
.sms-pick-actions{width:100%;margin:0!important;padding:14px 22px 18px!important;gap:10px;justify-content:flex-start!important;border-top:1px solid #e2e8f0;background:#fff}
.sms-pick-confirm,.sms-pick-cancel{padding:12px 20px;border-radius:12px;font:900 12.5px Vazir,sans-serif;cursor:pointer;transition:.15s}
.sms-pick-confirm{flex:1 1 auto;border:0;background:linear-gradient(135deg,#2563eb,#3b82f6);color:#fff;box-shadow:0 10px 20px rgba(37,99,235,.25)}
.sms-pick-confirm:hover:not(:disabled){transform:translateY(-1px)}
.sms-pick-confirm:disabled{opacity:.5;cursor:not-allowed;box-shadow:none}
.sms-pick-cancel{border:1.5px solid #e2e8f0;background:#fff;color:#475569}
.sms-pick-cancel:hover{background:#f8fafc}
.sms-pick-close{top:14px!important;left:14px!important;right:auto!important;color:#94a3b8!important}
.sms-pick-popup .swal2-validation-message{margin:0 22px 10px;border-radius:10px}
body.dark .sms-pick,body.dark .sms-pick-row,body.dark .sms-pick-actions{background:#1f2228;border-color:#33373f}
body.dark .sms-pick-head{background:linear-gradient(135deg,#1e293b,#1f2228);border-color:#33373f}
body.dark .sms-pick-head h2,body.dark .sms-pick-row strong{color:#f1f5f9}
body.dark .sms-pick-all{background:#18202e;border-color:#1e40af;color:#bfdbfe}
body.dark .sms-pick-row:has(input:checked){background:#18202e;border-color:#3b82f6}
body.dark .sms-pick-row.is-defined{background:#25282f}
body.dark .sms-pick-cancel{background:#25282f;border-color:#33373f;color:#cbd5e1}
@media(max-width:560px){
  .sms-pick-popup{width:100%!important;margin:auto 0 0!important;border-radius:22px 22px 0 0!important}
  .sms-pick{max-height:86dvh}
  .sms-pick-head,.sms-pick-stats,.sms-pick-scroll,.sms-pick-actions{padding-inline:16px!important}
  .sms-pick-all{margin-inline:16px}
  .sms-pick-row{grid-template-columns:auto minmax(0,1fr)}
  .sms-pick-row em{grid-column:2;justify-self:start}
}

/* Setting dark mode — charcoal for all sections/accordions/modals (forced reload) */
html body.dark .settings-page,
html #app.dark .settings-page {
  background: transparent !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .content-wrapper,
html body.dark .settings-page .accordion,
html body.dark .settings-page .payment-settings-wrapper,
html body.dark .settings-page .payment-option-card,
html body.dark .settings-page .sms-provider-card,
html body.dark .settings-page .sms-templates-section,
html body.dark .settings-page .sms-settings-wrapper,
html body.dark .settings-page .voip-settings-wrapper,
html body.dark .settings-page .voip-card,
html body.dark .settings-page .voip-incoming-card,
html body.dark .settings-page .birthday-sms-card,
html body.dark .settings-page .birthday-automation-card,
html body.dark .settings-page .lead-alert-sms-card,
html body.dark .settings-page .lead-alert-template-card,
html body.dark .settings-page .satisfaction-settings-wrapper,
html body.dark .settings-page .satisfaction-integration-card,
html body.dark .settings-page .roles-settings-wrapper,
html body.dark .settings-page .user-definition-card,
html body.dark .settings-page .permission-box,
html body.dark .settings-page .upload-box,
html body.dark .settings-page .template-card,
html body.dark .settings-page .level-settings-card,
html body.dark .settings-page .level-period-modal,
html body.dark .settings-page .wallet-service-rules,
html #app.dark .settings-page .content-wrapper,
html #app.dark .settings-page .accordion,
html #app.dark .settings-page .payment-settings-wrapper,
html #app.dark .settings-page .payment-option-card,
html #app.dark .settings-page .sms-provider-card,
html #app.dark .settings-page .sms-templates-section,
html #app.dark .settings-page .sms-settings-wrapper,
html #app.dark .settings-page .voip-settings-wrapper,
html #app.dark .settings-page .voip-card,
html #app.dark .settings-page .voip-incoming-card,
html #app.dark .settings-page .birthday-sms-card,
html #app.dark .settings-page .birthday-automation-card,
html #app.dark .settings-page .lead-alert-sms-card,
html #app.dark .settings-page .lead-alert-template-card,
html #app.dark .settings-page .satisfaction-settings-wrapper,
html #app.dark .settings-page .satisfaction-integration-card,
html #app.dark .settings-page .roles-settings-wrapper,
html #app.dark .settings-page .user-definition-card,
html #app.dark .settings-page .permission-box,
html #app.dark .settings-page .upload-box,
html #app.dark .settings-page .template-card,
html #app.dark .settings-page .level-settings-card,
html #app.dark .settings-page .level-period-modal,
html #app.dark .settings-page .wallet-service-rules {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 8px 24px rgba(0,0,0,.32) !important;
}
html body.dark .settings-page h2,
html body.dark .settings-page h3,
html body.dark .settings-page h4,
html body.dark .settings-page .payment-settings-head h2,
html body.dark .settings-page .payment-option-card h3,
html body.dark .settings-page .profile-setting-group-title,
html body.dark .settings-page .birthday-automation-intro strong,
html body.dark .settings-page .birthday-timing-options strong,
html body.dark .settings-page .birthday-days-before strong,
html body.dark .settings-page .lead-phone-privacy-copy strong,
html body.dark .settings-page .file-number-lock-setting-copy strong,
html body.dark .settings-page .level-period-modal h4,
html #app.dark .settings-page h2,
html #app.dark .settings-page h3,
html #app.dark .settings-page h4,
html #app.dark .settings-page .payment-settings-head h2,
html #app.dark .settings-page .payment-option-card h3,
html #app.dark .settings-page .profile-setting-group-title,
html #app.dark .settings-page .birthday-automation-intro strong,
html #app.dark .settings-page .birthday-timing-options strong,
html #app.dark .settings-page .birthday-days-before strong,
html #app.dark .settings-page .lead-phone-privacy-copy strong,
html #app.dark .settings-page .file-number-lock-setting-copy strong,
html #app.dark .settings-page .level-period-modal h4 {
  color: #f1f3f4 !important;
}
html body.dark .settings-page .report-target-help,
html body.dark .settings-page .payment-settings-head p,
html body.dark .settings-page .payment-option-card p,
html body.dark .settings-page .level-settings-help,
html body.dark .settings-page .sms-template-group-note,
html body.dark .settings-page .sms-clinic-info-note,
html body.dark .settings-page .section-eyebrow,
html body.dark .settings-page .birthday-automation-intro small,
html body.dark .settings-page .birthday-timing-options small,
html body.dark .settings-page .birthday-days-before small,
html body.dark .settings-page .lead-phone-privacy-copy small,
html body.dark .settings-page .file-number-lock-setting-copy small,
html body.dark .settings-page .wallet-head-copy small,
html body.dark .settings-page .wallet-service-rules small,
html body.dark .settings-page .level-period-modal p,
html body.dark .settings-page .voip-incoming-empty,
html body.dark .settings-page .empty-templates,
html #app.dark .settings-page .report-target-help,
html #app.dark .settings-page .payment-settings-head p,
html #app.dark .settings-page .payment-option-card p,
html #app.dark .settings-page .level-settings-help,
html #app.dark .settings-page .sms-template-group-note,
html #app.dark .settings-page .sms-clinic-info-note,
html #app.dark .settings-page .section-eyebrow,
html #app.dark .settings-page .birthday-automation-intro small,
html #app.dark .settings-page .birthday-timing-options small,
html #app.dark .settings-page .birthday-days-before small,
html #app.dark .settings-page .lead-phone-privacy-copy small,
html #app.dark .settings-page .file-number-lock-setting-copy small,
html #app.dark .settings-page .wallet-head-copy small,
html #app.dark .settings-page .wallet-service-rules small,
html #app.dark .settings-page .level-period-modal p,
html #app.dark .settings-page .voip-incoming-empty,
html #app.dark .settings-page .empty-templates {
  color: #9aa0a6 !important;
}
html body.dark .settings-page .tab-btn,
html #app.dark .settings-page .tab-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
  box-shadow: none !important;
}
html body.dark .settings-page .tab-btn:hover,
html #app.dark .settings-page .tab-btn:hover {
  background: #2a2f3a !important;
  color: #f1f3f4 !important;
}
html body.dark .settings-page .tab-btn.active,
html #app.dark .settings-page .tab-btn.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .settings-page .accordion-header:hover,
html #app.dark .settings-page .accordion-header:hover {
  background: #22252d !important;
}
html body.dark .settings-page .accordion-body,
html body.dark .settings-page .payment-option-card > header,
html body.dark .settings-page .level-settings-card h4,
html body.dark .settings-page .level-period-control,
html #app.dark .settings-page .accordion-body,
html #app.dark .settings-page .payment-option-card > header,
html #app.dark .settings-page .level-settings-card h4,
html #app.dark .settings-page .level-period-control {
  border-color: #2c3038 !important;
}
html body.dark .settings-page input,
html body.dark .settings-page textarea,
html body.dark .settings-page select,
html body.dark .settings-page .payment-option-row input,
html body.dark .settings-page .level-criterion-input input,
html body.dark .settings-page .green-input,
html body.dark .settings-page .birthday-days-before input,
html #app.dark .settings-page input,
html #app.dark .settings-page textarea,
html #app.dark .settings-page select,
html #app.dark .settings-page .payment-option-row input,
html #app.dark .settings-page .level-criterion-input input,
html #app.dark .settings-page .green-input,
html #app.dark .settings-page .birthday-days-before input {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  box-shadow: none !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .settings-page .green-input:focus,
html #app.dark .settings-page .green-input:focus {
  background: #1e2a28 !important;
  box-shadow: 0 0 0 3px rgba(61,107,95,.25) !important;
}
html body.dark .settings-page .compact-checks label,
html body.dark .settings-page .compact-checks .profile-optional-fields,
html body.dark .settings-page .compact-checks .profile-optional-fields-grid label,
html body.dark .settings-page .compact-checks .landing-fields-settings,
html body.dark .settings-page .compact-checks .landing-fields-grid label,
html body.dark .settings-page .compact-checks .lead-phone-privacy-setting,
html body.dark .settings-page .compact-checks .file-number-lock-setting,
html body.dark .settings-page .user-role-picker label,
html body.dark .settings-page .schedule-day-row,
html body.dark .settings-page .level-criterion-toggle,
html body.dark .settings-page .level-criterion-input,
html body.dark .settings-page .birthday-automation-head,
html body.dark .settings-page .birthday-timing-options label,
html body.dark .settings-page .birthday-days-before,
html body.dark .settings-page .wallet-head,
html body.dark .settings-page .wallet-sms-row,
html body.dark .settings-page .gender-icon-picker,
html body.dark .settings-page .gender-icon-picker button,
html body.dark .settings-page .settings-user-avatar,
html body.dark .settings-page .payment-option-row > span,
html body.dark .settings-page .add-payment-option,
html body.dark .settings-page .level-period-control button,
html body.dark .settings-page .level-period-cancel,
html #app.dark .settings-page .compact-checks label,
html #app.dark .settings-page .compact-checks .profile-optional-fields,
html #app.dark .settings-page .compact-checks .profile-optional-fields-grid label,
html #app.dark .settings-page .compact-checks .landing-fields-settings,
html #app.dark .settings-page .compact-checks .landing-fields-grid label,
html #app.dark .settings-page .compact-checks .lead-phone-privacy-setting,
html #app.dark .settings-page .compact-checks .file-number-lock-setting,
html #app.dark .settings-page .user-role-picker label,
html #app.dark .settings-page .schedule-day-row,
html #app.dark .settings-page .level-criterion-toggle,
html #app.dark .settings-page .level-criterion-input,
html #app.dark .settings-page .birthday-automation-head,
html #app.dark .settings-page .birthday-timing-options label,
html #app.dark .settings-page .birthday-days-before,
html #app.dark .settings-page .wallet-head,
html #app.dark .settings-page .wallet-sms-row,
html #app.dark .settings-page .gender-icon-picker,
html #app.dark .settings-page .gender-icon-picker button,
html #app.dark .settings-page .settings-user-avatar,
html #app.dark .settings-page .payment-option-row > span,
html #app.dark .settings-page .add-payment-option,
html #app.dark .settings-page .level-period-control button,
html #app.dark .settings-page .level-period-cancel {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .settings-page .compact-checks label:hover,
html body.dark .settings-page .level-criterion-toggle:hover,
html body.dark .settings-page .birthday-timing-options label:hover,
html body.dark .settings-page .add-payment-option:hover,
html body.dark .settings-page .custom-password-toggle:hover,
html #app.dark .settings-page .compact-checks label:hover,
html #app.dark .settings-page .level-criterion-toggle:hover,
html #app.dark .settings-page .birthday-timing-options label:hover,
html #app.dark .settings-page .add-payment-option:hover,
html #app.dark .settings-page .custom-password-toggle:hover {
  background: #2a2f3a !important;
  border-color: #5b6472 !important;
}
html body.dark .settings-page .level-criterion-toggle.active,
html body.dark .settings-page .profile-optional-fields-grid label:has(input:checked),
html body.dark .settings-page .birthday-timing-options label.selected,
html body.dark .settings-page .compact-checks .lead-phone-privacy-setting.active,
html body.dark .settings-page .compact-checks .file-number-lock-setting.active,
html body.dark .settings-page .gender-icon-picker button.active,
html #app.dark .settings-page .level-criterion-toggle.active,
html #app.dark .settings-page .profile-optional-fields-grid label:has(input:checked),
html #app.dark .settings-page .birthday-timing-options label.selected,
html #app.dark .settings-page .compact-checks .lead-phone-privacy-setting.active,
html #app.dark .settings-page .compact-checks .file-number-lock-setting.active,
html #app.dark .settings-page .gender-icon-picker button.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
  box-shadow: none !important;
}
html body.dark .settings-page .level-criterion-toggle b,
html body.dark .settings-page .level-criterion-toggle.active b,
html body.dark .settings-page .level-criterion-input em,
html #app.dark .settings-page .level-criterion-toggle b,
html #app.dark .settings-page .level-criterion-toggle.active b,
html #app.dark .settings-page .level-criterion-input em {
  background: #121417 !important;
  color: #9aa0a6 !important;
}
/* level cards keep muted semantic tint */
html body.dark .settings-page .level-settings-card.blue,
html #app.dark .settings-page .level-settings-card.blue {
  background: #1a2230 !important;
  border-color: #2f4668 !important;
}
html body.dark .settings-page .level-settings-card.blue h4,
html #app.dark .settings-page .level-settings-card.blue h4 {
  color: #93c5fd !important;
}
html body.dark .settings-page .level-settings-card.silver,
html #app.dark .settings-page .level-settings-card.silver {
  background: #1c1e24 !important;
  border-color: #3a3f4a !important;
}
html body.dark .settings-page .level-settings-card.silver h4,
html #app.dark .settings-page .level-settings-card.silver h4 {
  color: #c5cad3 !important;
}
html body.dark .settings-page .level-settings-card.gold,
html #app.dark .settings-page .level-settings-card.gold {
  background: #2a2618 !important;
  border-color: #6b5a2e !important;
}
html body.dark .settings-page .level-settings-card.gold h4,
html #app.dark .settings-page .level-settings-card.gold h4 {
  color: #fbbf24 !important;
}
html body.dark .settings-page .payment-settings-status,
html body.dark .settings-page .birthday-template-ready,
html body.dark .settings-page .api-token-saved-status,
html #app.dark .settings-page .payment-settings-status,
html #app.dark .settings-page .birthday-template-ready,
html #app.dark .settings-page .api-token-saved-status {
  background: #1e2a28 !important;
  border-color: #3d6b5f !important;
  color: #86efac !important;
}
html body.dark .settings-page .birthday-template-warning,
html body.dark .settings-page .project-owner-badge,
html #app.dark .settings-page .birthday-template-warning,
html #app.dark .settings-page .project-owner-badge {
  background: #3a3220 !important;
  border-color: #6b5a2e !important;
  color: #fbbf24 !important;
}
html body.dark .settings-page .birthday-template-warning button,
html #app.dark .settings-page .birthday-template-warning button {
  background: #22252d !important;
  border-color: #6b5a2e !important;
  color: #fbbf24 !important;
}
html body.dark .settings-page .payment-option-row button,
html body.dark .settings-page .user-delete-btn,
html body.dark .settings-page .delete-template-btn,
html body.dark .settings-page .access-lock-btn,
html body.dark .settings-page .wallet-rule-remove,
html body.dark .settings-page .remove-btn,
html #app.dark .settings-page .payment-option-row button,
html #app.dark .settings-page .user-delete-btn,
html #app.dark .settings-page .delete-template-btn,
html #app.dark .settings-page .access-lock-btn,
html #app.dark .settings-page .wallet-rule-remove,
html #app.dark .settings-page .remove-btn {
  background: #3a2426 !important;
  border-color: #6b3a3a !important;
  color: #f5a8a0 !important;
}
html body.dark .settings-page .user-delete-btn:hover:not(:disabled),
html #app.dark .settings-page .user-delete-btn:hover:not(:disabled) {
  background: #4a2e30 !important;
}
html body.dark .settings-page .level-period-modal-backdrop,
html #app.dark .settings-page .level-period-modal-backdrop {
  background: rgba(0,0,0,.62) !important;
}
html body.dark .settings-page .birthday-automation-icon,
html body.dark .settings-page .file-number-lock-setting-icon,
html body.dark .settings-page .compact-checks .file-number-lock-setting.active .file-number-lock-setting-icon,
html #app.dark .settings-page .birthday-automation-icon,
html #app.dark .settings-page .file-number-lock-setting-icon,
html #app.dark .settings-page .compact-checks .file-number-lock-setting.active .file-number-lock-setting-icon {
  background: #2a2f3a !important;
  color: #4f8cff !important;
}
html body.dark .settings-page .file-number-lock-switch,
html body.dark .settings-page .birthday-switch-track,
html body.dark .settings-page .wallet-switch-track,
html #app.dark .settings-page .file-number-lock-switch,
html #app.dark .settings-page .birthday-switch-track,
html #app.dark .settings-page .wallet-switch-track {
  background: #3a3f4a !important;
}
html body.dark .settings-page .wallet-switch input:checked + .wallet-switch-track,
html #app.dark .settings-page .wallet-switch input:checked + .wallet-switch-track {
  background: #359a78 !important;
}
html body.dark .settings-page .wallet-field,
html body.dark .settings-page .wallet-control,
html #app.dark .settings-page .wallet-field,
html #app.dark .settings-page .wallet-control {
  background-color: #121417 !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .wallet-field input,
html #app.dark .settings-page .wallet-field input {
  background: transparent !important;
  border: 0 !important;
  box-shadow: none !important;
}
html body.dark .settings-page .wallet-service-rules header button,
html body.dark .settings-page .sms-sample-text-btn,
html body.dark .settings-page .birthday-sample-text-btn,
html #app.dark .settings-page .wallet-service-rules header button,
html #app.dark .settings-page .sms-sample-text-btn,
html #app.dark .settings-page .birthday-sample-text-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #4f8cff !important;
}
html body.dark .settings-page .payment-settings-actions span.error,
html #app.dark .settings-page .payment-settings-actions span.error {
  color: #f5a8a0 !important;
}
</style>

<style>
/* Setting dark mode extras */
html body.dark .settings-page .required-fields-settings,
html body.dark .settings-page .education-options-settings,
html body.dark .settings-page .provider-choice-card,
html body.dark .settings-page .wallet-settings-card,
html body.dark .settings-page .required-fields-settings label,
html body.dark .settings-page .voip-incoming-row,
html body.dark .settings-page .voip-incoming-list,
html body.dark .settings-page .lead-recipient-field,
html body.dark .settings-page .template-card-head,
html body.dark .settings-page .sms-section-head,
html body.dark .settings-page .sms-provider-head,
html #app.dark .settings-page .required-fields-settings,
html #app.dark .settings-page .education-options-settings,
html #app.dark .settings-page .provider-choice-card,
html #app.dark .settings-page .wallet-settings-card,
html #app.dark .settings-page .required-fields-settings label,
html #app.dark .settings-page .voip-incoming-row,
html #app.dark .settings-page .voip-incoming-list,
html #app.dark .settings-page .lead-recipient-field,
html #app.dark .settings-page .template-card-head,
html #app.dark .settings-page .sms-section-head,
html #app.dark .settings-page .sms-provider-head {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .required-fields-head small,
html body.dark .settings-page .education-options-settings header small,
html body.dark .settings-page .sms-section-head p,
html body.dark .settings-page .template-card-head > strong,
html #app.dark .settings-page .required-fields-head small,
html #app.dark .settings-page .education-options-settings header small,
html #app.dark .settings-page .sms-section-head p,
html #app.dark .settings-page .template-card-head > strong {
  color: #9aa0a6 !important;
}
html body.dark .settings-page .education-options-settings header button,
html body.dark .settings-page .lead-alert-template-card.active,
html #app.dark .settings-page .education-options-settings header button,
html #app.dark .settings-page .lead-alert-template-card.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .settings-page .education-options-list label button,
html #app.dark .settings-page .education-options-list label button {
  background: #3a2426 !important;
  color: #f5a8a0 !important;
}
html body.dark .settings-page .level-period-save,
html #app.dark .settings-page .level-period-save {
  background: #2a3a52 !important;
  color: #93c5fd !important;
  border-color: #4f8cff !important;
}
</style>

<style>
/* Setting dark: satisfaction + all tabs polish */
html body.dark .settings-page .content-wrapper,
html #app.dark .settings-page .content-wrapper {
  background: #121316 !important;
  border-color: #2c3038 !important;
}
html body.dark .settings-page .satisfaction-settings-wrapper,
html body.dark .settings-page .satisfaction-settings-wrapper *,
html #app.dark .settings-page .satisfaction-settings-wrapper {
  color: #e8eaed;
}
html body.dark .settings-page .satisfaction-settings-wrapper,
html body.dark .settings-page .satisfaction-question-editor,
html body.dark .settings-page .satisfaction-copy-editor,
html body.dark .settings-page .satisfaction-preview,
html body.dark .settings-page .satisfaction-option-editor,
html body.dark .settings-page .satisfaction-preview-question,
html body.dark .settings-page .satisfaction-integration-docs,
html body.dark .settings-page .clinic-location-picker,
html body.dark .settings-page .select-all-leads,
html body.dark .settings-page .lead-alert-template-card,
html body.dark .settings-page .sms-clinic-info-note,
html body.dark .settings-page .sms-template-parameter-list,
html body.dark .settings-page .provider-choice-card,
html #app.dark .settings-page .satisfaction-settings-wrapper,
html #app.dark .settings-page .satisfaction-question-editor,
html #app.dark .settings-page .satisfaction-copy-editor,
html #app.dark .settings-page .satisfaction-preview,
html #app.dark .settings-page .satisfaction-option-editor,
html #app.dark .settings-page .satisfaction-preview-question,
html #app.dark .settings-page .satisfaction-integration-docs,
html #app.dark .settings-page .clinic-location-picker,
html #app.dark .settings-page .select-all-leads,
html #app.dark .settings-page .lead-alert-template-card,
html #app.dark .settings-page .sms-clinic-info-note,
html #app.dark .settings-page .sms-template-parameter-list,
html #app.dark .settings-page .provider-choice-card {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 10px 28px rgba(0,0,0,.32) !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .satisfaction-settings-head span,
html body.dark .settings-page .satisfaction-integration-heading span,
html body.dark .settings-page .satisfaction-preview-title,
html body.dark .settings-page .clinic-location-picker strong,
html body.dark .settings-page .lead-alert-options-head strong,
html body.dark .settings-page .satisfaction-integration-docs strong,
html #app.dark .settings-page .satisfaction-settings-head span,
html #app.dark .settings-page .satisfaction-integration-heading span,
html #app.dark .settings-page .satisfaction-preview-title,
html #app.dark .settings-page .clinic-location-picker strong,
html #app.dark .settings-page .lead-alert-options-head strong,
html #app.dark .settings-page .satisfaction-integration-docs strong {
  color: #93c5fd !important;
}
html body.dark .settings-page .satisfaction-settings-head h2,
html body.dark .settings-page .satisfaction-integration-heading h3,
html body.dark .settings-page .satisfaction-preview h3,
html body.dark .settings-page .lead-alert-head h3,
html body.dark .settings-page .birthday-sms-card h3,
html body.dark .settings-page .sms-provider-card h3,
html #app.dark .settings-page .satisfaction-settings-head h2,
html #app.dark .settings-page .satisfaction-integration-heading h3,
html #app.dark .settings-page .satisfaction-preview h3,
html #app.dark .settings-page .lead-alert-head h3,
html #app.dark .settings-page .birthday-sms-card h3,
html #app.dark .settings-page .sms-provider-card h3 {
  color: #f1f3f4 !important;
}
html body.dark .settings-page .satisfaction-settings-head p,
html body.dark .settings-page .satisfaction-preview-copy,
html body.dark .settings-page .satisfaction-preview-completion,
html body.dark .settings-page .satisfaction-integration-heading p,
html body.dark .settings-page .satisfaction-integration-hint,
html body.dark .settings-page .satisfaction-no-options,
html body.dark .settings-page .clinic-location-picker small,
html body.dark .settings-page .lead-alert-head p,
html body.dark .settings-page .birthday-sms-card p,
html body.dark .settings-page .sms-provider-card p,
html body.dark .settings-page .satisfaction-integration-docs small,
html #app.dark .settings-page .satisfaction-settings-head p,
html #app.dark .settings-page .satisfaction-preview-copy,
html #app.dark .settings-page .satisfaction-preview-completion,
html #app.dark .settings-page .satisfaction-integration-heading p,
html #app.dark .settings-page .satisfaction-integration-hint,
html #app.dark .settings-page .satisfaction-no-options,
html #app.dark .settings-page .clinic-location-picker small,
html #app.dark .settings-page .lead-alert-head p,
html #app.dark .settings-page .birthday-sms-card p,
html #app.dark .settings-page .sms-provider-card p,
html #app.dark .settings-page .satisfaction-integration-docs small {
  color: #9aa0a6 !important;
}
html body.dark .settings-page .satisfaction-title-field,
html body.dark .settings-page .satisfaction-integration-url,
html body.dark .settings-page .satisfaction-question-editor label,
html body.dark .settings-page .satisfaction-option-editor-row,
html body.dark .settings-page .satisfaction-required-toggle,
html body.dark .settings-page .satisfaction-option-toggle,
html #app.dark .settings-page .satisfaction-title-field,
html #app.dark .settings-page .satisfaction-integration-url,
html #app.dark .settings-page .satisfaction-question-editor label,
html #app.dark .settings-page .satisfaction-option-editor-row,
html #app.dark .settings-page .satisfaction-required-toggle,
html #app.dark .settings-page .satisfaction-option-toggle {
  color: #c5cad3 !important;
}
html body.dark .settings-page .satisfaction-option,
html body.dark .settings-page .satisfaction-required-toggle,
html body.dark .settings-page .satisfaction-option-toggle,
html body.dark .settings-page .satisfaction-switch,
html body.dark .settings-page .clinic-location-result a,
html body.dark .settings-page .clinic-location-result button,
html #app.dark .settings-page .satisfaction-option,
html #app.dark .settings-page .satisfaction-required-toggle,
html #app.dark .settings-page .satisfaction-option-toggle,
html #app.dark .settings-page .satisfaction-switch,
html #app.dark .settings-page .clinic-location-result a,
html #app.dark .settings-page .clinic-location-result button {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .satisfaction-option.selected,
html body.dark .settings-page .satisfaction-required-toggle.required,
html body.dark .settings-page .satisfaction-option-toggle.active,
html #app.dark .settings-page .satisfaction-option.selected,
html #app.dark .settings-page .satisfaction-required-toggle.required,
html #app.dark .settings-page .satisfaction-option-toggle.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .settings-page .satisfaction-integration-icon,
html #app.dark .settings-page .satisfaction-integration-icon {
  background: #2a2f3a !important;
  color: #4f8cff !important;
}
html body.dark .settings-page .satisfaction-integration-switch i,
html #app.dark .settings-page .satisfaction-integration-switch i {
  background: #3a3f4a !important;
}
html body.dark .settings-page .satisfaction-integration-hint code,
html body.dark .settings-page .sms-template-parameter-list li b,
html #app.dark .settings-page .satisfaction-integration-hint code,
html #app.dark .settings-page .sms-template-parameter-list li b {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .settings-page .satisfaction-integration-body,
html body.dark .settings-page .satisfaction-option-editor-head,
html body.dark .settings-page .lead-alert-options-head,
html body.dark .settings-page .sms-provider-head,
html #app.dark .settings-page .satisfaction-integration-body,
html #app.dark .settings-page .satisfaction-option-editor-head,
html #app.dark .settings-page .lead-alert-options-head,
html #app.dark .settings-page .sms-provider-head {
  border-color: #2c3038 !important;
}
html body.dark .settings-page .lead-alert-sms-card,
html #app.dark .settings-page .lead-alert-sms-card {
  background: linear-gradient(135deg,#1a2230,#1a1c22) !important;
  border-color: #2f4668 !important;
}
html body.dark .settings-page .birthday-sms-card,
html #app.dark .settings-page .birthday-sms-card {
  background: linear-gradient(135deg,#2a2618,#1a1c22) !important;
  border-color: #6b5a2e !important;
}
html body.dark .settings-page .roles-settings-wrapper,
html #app.dark .settings-page .roles-settings-wrapper {
  background: transparent !important;
  box-shadow: none !important;
  border: 0 !important;
}
html body.dark .settings-page .payment-settings-wrapper,
html body.dark .settings-page .sms-settings-wrapper,
html body.dark .settings-page .voip-settings-wrapper,
html #app.dark .settings-page .payment-settings-wrapper,
html #app.dark .settings-page .sms-settings-wrapper,
html #app.dark .settings-page .voip-settings-wrapper {
  background: transparent !important;
}
html body.dark .settings-page .voip-token-row button,
html body.dark .settings-page .voip-user-toggles label,
html body.dark .settings-page .voip-incoming-row,
html #app.dark .settings-page .voip-token-row button,
html #app.dark .settings-page .voip-user-toggles label,
html #app.dark .settings-page .voip-incoming-row {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .voip-off,
html body.dark .settings-page .voip-incoming-feedback,
html #app.dark .settings-page .voip-off,
html #app.dark .settings-page .voip-incoming-feedback {
  color: #9aa0a6 !important;
}
html body.dark .settings-page .accordion-header,
html #app.dark .settings-page .accordion-header {
  color: #f1f3f4 !important;
}
html body.dark .settings-page .lead-recipient-list > span,
html #app.dark .settings-page .lead-recipient-list > span {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
</style>

<style>
/* Setting dark: satisfaction semantic + voip polish */
html body.dark .settings-page .satisfaction-question-editor,
html body.dark .settings-page .satisfaction-copy-editor,
html body.dark .settings-page .satisfaction-option-editor-row,
html body.dark .settings-page .satisfaction-preview,
html body.dark .settings-page .satisfaction-preview-question,
html body.dark .settings-page .satisfaction-option-editor,
html body.dark .settings-page .satisfaction-integration-card,
html body.dark .settings-page .voip-user-row,
html body.dark .settings-page .voip-incoming-row,
html body.dark .settings-page .drag-handle,
html #app.dark .settings-page .satisfaction-question-editor,
html #app.dark .settings-page .satisfaction-copy-editor,
html #app.dark .settings-page .satisfaction-option-editor-row,
html #app.dark .settings-page .satisfaction-preview,
html #app.dark .settings-page .satisfaction-preview-question,
html #app.dark .settings-page .satisfaction-option-editor,
html #app.dark .settings-page .satisfaction-integration-card,
html #app.dark .settings-page .voip-user-row,
html #app.dark .settings-page .voip-incoming-row,
html #app.dark .settings-page .drag-handle {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .satisfaction-question-editor.dragging,
html #app.dark .settings-page .satisfaction-question-editor.dragging {
  background: #22252d !important;
  border-color: #4f8cff !important;
}
html body.dark .settings-page .question-editor-head strong,
html body.dark .settings-page .satisfaction-preview-question strong,
html body.dark .settings-page .satisfaction-option-editor-head strong,
html body.dark .settings-page .voip-user-name strong,
html body.dark .settings-page .voip-incoming-row strong,
html body.dark .settings-page .voip-incoming-list-head,
html #app.dark .settings-page .question-editor-head strong,
html #app.dark .settings-page .satisfaction-preview-question strong,
html #app.dark .settings-page .satisfaction-option-editor-head strong,
html #app.dark .settings-page .voip-user-name strong,
html #app.dark .settings-page .voip-incoming-row strong,
html #app.dark .settings-page .voip-incoming-list-head {
  color: #f1f3f4 !important;
}
html body.dark .settings-page .question-actions button,
html #app.dark .settings-page .question-actions button {
  background: #22252d !important;
  color: #c5cad3 !important;
}
html body.dark .settings-page .question-actions button:last-child,
html body.dark .settings-page .question-editor-head button,
html #app.dark .settings-page .question-actions button:last-child,
html #app.dark .settings-page .question-editor-head button {
  background: #3a2426 !important;
  color: #f5a8a0 !important;
}
html body.dark .settings-page .satisfaction-option.excellent,
html #app.dark .settings-page .satisfaction-option.excellent {
  background: #14352a !important;
  color: #86efac !important;
}
html body.dark .settings-page .satisfaction-option.good,
html #app.dark .settings-page .satisfaction-option.good {
  background: #1a2e24 !important;
  color: #86efac !important;
}
html body.dark .settings-page .satisfaction-option.average,
html #app.dark .settings-page .satisfaction-option.average {
  background: #22252d !important;
  color: #c5cad3 !important;
}
html body.dark .settings-page .satisfaction-option.bad,
html #app.dark .settings-page .satisfaction-option.bad {
  background: #3a2426 !important;
  color: #f5a8a0 !important;
}
html body.dark .settings-page .satisfaction-option.weak,
html #app.dark .settings-page .satisfaction-option.weak {
  background: #7f1d1d !important;
  color: #fff !important;
}
html body.dark .settings-page .satisfaction-option.excellent.selected,
html #app.dark .settings-page .satisfaction-option.excellent.selected {
  background: #166534 !important;
  border-color: #86efac !important;
  color: #fff !important;
}
html body.dark .settings-page .satisfaction-option.good.selected,
html #app.dark .settings-page .satisfaction-option.good.selected {
  background: #14532d !important;
  border-color: #4ade80 !important;
  color: #bbf7d0 !important;
}
html body.dark .settings-page .satisfaction-option.average.selected,
html #app.dark .settings-page .satisfaction-option.average.selected {
  background: #3a3f4a !important;
  border-color: #9aa0a6 !important;
  color: #f1f3f4 !important;
}
html body.dark .settings-page .satisfaction-option.bad.selected,
html #app.dark .settings-page .satisfaction-option.bad.selected {
  background: #7f1d1d !important;
  border-color: #f87171 !important;
  color: #fecaca !important;
}
html body.dark .settings-page .satisfaction-option.weak.selected,
html #app.dark .settings-page .satisfaction-option.weak.selected {
  background: #991b1b !important;
  border-color: #fecaca !important;
  color: #fff !important;
}
html body.dark .settings-page .satisfaction-preview-title,
html #app.dark .settings-page .satisfaction-preview-title {
  background: #1e2a28 !important;
  color: #86efac !important;
}
html body.dark .settings-page .satisfaction-preview-completion,
html body.dark .settings-page .satisfaction-actions span,
html body.dark .settings-page .satisfaction-integration-actions span,
html body.dark .settings-page .satisfaction-integration-feedback,
html #app.dark .settings-page .satisfaction-preview-completion,
html #app.dark .settings-page .satisfaction-actions span,
html #app.dark .settings-page .satisfaction-integration-actions span,
html #app.dark .settings-page .satisfaction-integration-feedback {
  background: #1e2a28 !important;
  color: #86efac !important;
}
html body.dark .settings-page .satisfaction-required-toggle.required,
html #app.dark .settings-page .satisfaction-required-toggle.required {
  background: #1e2a28 !important;
  border-color: #3d6b5f !important;
  color: #86efac !important;
}
html body.dark .settings-page .satisfaction-option-editor-row.disabled,
html body.dark .settings-page .voip-user-row.off,
html #app.dark .settings-page .satisfaction-option-editor-row.disabled,
html #app.dark .settings-page .voip-user-row.off {
  background: #121417 !important;
  opacity: .7 !important;
}
html body.dark .settings-page .voip-off,
html #app.dark .settings-page .voip-off {
  background: #3a3220 !important;
  color: #fbbf24 !important;
}
html body.dark .settings-page .voip-token-row input,
html #app.dark .settings-page .voip-token-row input {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .settings-page .voip-token-row button,
html body.dark .settings-page .voip-incoming-list-head button,
html #app.dark .settings-page .voip-token-row button,
html #app.dark .settings-page .voip-incoming-list-head button {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .settings-page .voip-incoming-state,
html #app.dark .settings-page .voip-incoming-state {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .settings-page .voip-incoming-state.live,
html #app.dark .settings-page .voip-incoming-state.live {
  background: #1e2a28 !important;
  color: #86efac !important;
}
html body.dark .settings-page .voip-incoming-state.missed,
html #app.dark .settings-page .voip-incoming-state.missed {
  background: #3a2426 !important;
  color: #f5a8a0 !important;
}
html body.dark .settings-page .satisfaction-integration-docs > a,
html body.dark .settings-page .satisfaction-integration-actions a,
html #app.dark .settings-page .satisfaction-integration-docs > a,
html #app.dark .settings-page .satisfaction-integration-actions a {
  color: #93c5fd !important;
}
html body.dark .settings-page .provider-field,
html body.dark .settings-page .provider-token-card,
html body.dark .settings-page .api-token-saved,
html body.dark .settings-page .sms-clinic-info-note,
html body.dark .settings-page .lead-alert-template-card,
html body.dark .settings-page .lead-alert-options label,
html #app.dark .settings-page .provider-field,
html #app.dark .settings-page .provider-token-card,
html #app.dark .settings-page .api-token-saved,
html #app.dark .settings-page .sms-clinic-info-note,
html #app.dark .settings-page .lead-alert-template-card,
html #app.dark .settings-page .lead-alert-options label {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .provider-field-title,
html body.dark .settings-page .sms-provider-card h3,
html body.dark .settings-page .lead-alert-head h3,
html body.dark .settings-page .birthday-sms-card h3,
html body.dark .settings-page .lead-alert-template-card b,
html body.dark .settings-page .sms-clinic-info-note,
html body.dark .settings-page .sms-clinic-info-note b,
html #app.dark .settings-page .provider-field-title,
html #app.dark .settings-page .sms-provider-card h3,
html #app.dark .settings-page .lead-alert-head h3,
html #app.dark .settings-page .birthday-sms-card h3,
html #app.dark .settings-page .lead-alert-template-card b,
html #app.dark .settings-page .sms-clinic-info-note,
html #app.dark .settings-page .sms-clinic-info-note b { color: #f1f3f4 !important; }
html body.dark .settings-page .sms-provider-card p,
html body.dark .settings-page .lead-alert-head p,
html body.dark .settings-page .birthday-sms-card p,
html body.dark .settings-page .provider-field small,
html body.dark .settings-page .lead-alert-template-card small,
html body.dark .settings-page .lead-alert-template-card li,
html body.dark .settings-page .lead-recipient-field,
html body.dark .settings-page .lead-recipient-field small,
html #app.dark .settings-page .sms-provider-card p,
html #app.dark .settings-page .lead-alert-head p,
html #app.dark .settings-page .birthday-sms-card p,
html #app.dark .settings-page .provider-field small,
html #app.dark .settings-page .lead-alert-template-card small,
html #app.dark .settings-page .lead-alert-template-card li,
html #app.dark .settings-page .lead-recipient-field,
html #app.dark .settings-page .lead-recipient-field small { color: #9aa0a6 !important; }
html body.dark .settings-page .api-token-saved-status,
html #app.dark .settings-page .api-token-saved-status {
  background: #14352a !important;
  border-color: #166534 !important;
}
html body.dark .settings-page .api-token-saved-status strong,
html #app.dark .settings-page .api-token-saved-status strong { color: #86efac !important; }
html body.dark .settings-page .api-token-saved-status small,
html #app.dark .settings-page .api-token-saved-status small { color: #9aa0a6 !important; }
html body.dark .settings-page .api-token-saved button,
html #app.dark .settings-page .api-token-saved button {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .active-switch,
html #app.dark .settings-page .active-switch {
  background: #3a2426 !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}
html body.dark .settings-page .active-switch:has(input:checked),
html #app.dark .settings-page .active-switch:has(input:checked) {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .settings-page .lead-recipient-list > span,
html #app.dark .settings-page .lead-recipient-list > span {
  background: #2a2f3a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .lead-alert-template-card > input,
html body.dark .settings-page .lead-alert-template-card > input:focus,
html #app.dark .settings-page .lead-alert-template-card > input,
html #app.dark .settings-page .lead-alert-template-card > input:focus {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .settings-page .lead-alert-template-card > input::placeholder,
html #app.dark .settings-page .lead-alert-template-card > input::placeholder {
  color: #9aa0a6 !important;
  -webkit-text-fill-color: #9aa0a6 !important;
  opacity: 1 !important;
}
html body.dark .settings-page .lead-alert-template-card li,
html body.dark .settings-page .lead-alert-template-card li span,
html #app.dark .settings-page .lead-alert-template-card li,
html #app.dark .settings-page .lead-alert-template-card li span {
  color: #c5cad3 !important;
}
html body.dark .settings-page .lead-alert-template-card li b,
html #app.dark .settings-page .lead-alert-template-card li b {
  background: #2a2f3a !important;
  color: #e8eaed !important;
}
html body.dark .settings-page .clinic-setup-reopen-card,
html #app.dark .settings-page .clinic-setup-reopen-card {
  background: linear-gradient(135deg, #132726, #181d25) !important;
  border-color: #1f4f4b !important;
}
html body.dark .settings-page .clinic-setup-reopen-copy strong,
html #app.dark .settings-page .clinic-setup-reopen-copy strong {
  color: #5eead4 !important;
}
html body.dark .settings-page .clinic-setup-reopen-copy small,
html #app.dark .settings-page .clinic-setup-reopen-copy small {
  color: #b8c2cf !important;
}
html body.dark .settings-page .clinic-setup-reopen-btn,
html #app.dark .settings-page .clinic-setup-reopen-btn {
  background: linear-gradient(135deg, #2dd4bf, #22d3ee) !important;
  color: #042f2e !important;
  box-shadow: 0 8px 18px rgba(45, 212, 191, 0.22) !important;
}
</style>
