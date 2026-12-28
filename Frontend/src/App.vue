<template>
  <SatisfactionPublicPage v-if="surveyToken" :token="surveyToken" />
  <PatientFilePublicPage v-else-if="patientFileToken" :token="patientFileToken" />
  <template v-else-if="isCentralApp">
    <CentralAdmin />
    <a v-if="showLocalClinicShortcut" class="central-clinic-shortcut" :href="localClinicUrl">
      ورود به محیط کلینیک
    </a>
  </template>

  <div v-else-if="authLoading" class="auth-boot" dir="rtl">
    <span class="auth-boot-spinner"></span>
    در حال بررسی ورود...
  </div>

  <Login
    v-else-if="!user"
    :default-brand="guestDefaultBrand"
    :brand-logo="guestBrandLogo"
    :clinic-logo="guestClinicLogo"
    @authenticated="handleAuthenticated"
  />

  <SubscriptionRenewal
    v-else-if="subscriptionExpired"
    :initial-subscription="tenantSubscription"
    :manager="isClinicManager"
    fullscreen
    @renewed="handleSubscriptionRenewed"
    @logout="logout"
  />

  <StorageFullScreen v-else-if="storageFull" :manager="isClinicManager" :initial-storage="storageFullData" @available="handleStorageAvailable" @logout="logout" />

  <ClinicSetupWizard
    v-else-if="showClinicSetup"
    :is-dark="isDark"
    :enabled-features="tenantEnabledFeatures"
    :reopened="clinicSetupManualOpen && !needsClinicSetup"
    :default-brand="user?.tenant?.default_brand || guestDefaultBrand"
    @theme="setClinicSetupTheme"
    @completed="handleClinicSetupCompleted"
    @close="handleClinicSetupClosed"
  />

  <div
    v-else
    id="app"
    :class="{
      dark: isDark,
      'booking-page-active': currentPage === 'Vaghtdahi',
      'has-subscription-warning': subscriptionWarningDays !== null,
      'has-portal-bell': showPortalBell
    }"
  >

    <div class="status-indicators">
      <button
        v-if="can('settings.storage.view') && storageWarningLevel"
        type="button"
        class="storage-status-alert"
        :class="`is-${storageWarningLevel}`"
        :aria-label="`هشدار فضای ذخیره‌سازی؛ ${storageWarningPercent.toLocaleString('fa-IR')} درصد مصرف شده. مشاهده وضعیت فضا`"
        :title="`فضای ذخیره‌سازی: ${storageWarningPercent.toLocaleString('fa-IR')}٪ مصرف شده — مشاهده فضا`"
        @click="openStorageSettings"
      >
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2.7 19a1.5 1.5 0 0 0 1.3 2.2h16a1.5 1.5 0 0 0 1.3-2.2L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg>
        <span>{{ storageWarningPercent.toLocaleString('fa-IR') }}٪ از فضای شما پر شده است</span>
      </button>
    </div>

    <button
      class="utility-menu-toggle"
      type="button"
      :class="{ active: uiMenuOpen }"
      :aria-expanded="uiMenuOpen"
      aria-controls="utility-menu-panel"
      aria-label="منوی کاربری"
      title="منوی کاربری"
      @click="uiMenuOpen = !uiMenuOpen"
    >
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M4 7h16M4 12h16M4 17h16"/>
      </svg>
      <i v-if="appVersion.outdated" class="utility-update-dot" title="نسخهٔ جدید آماده است"></i>
    </button>

    <button v-if="uiMenuOpen" class="utility-menu-backdrop" type="button" aria-label="بستن منوی کاربری" @click="uiMenuOpen = false"></button>

    <EmployeePortalNotifications
      v-if="showPortalBell"
      :manager="canManageEmployeePortal"
      @open-personal-report="openMyReport"
      @open-payroll="openEmployeePortalNotification"
    />

    <button
      v-if="subscriptionWarningDays !== null"
      type="button"
      class="subscription-status-alert"
      :class="{ today: subscriptionWarningDays === 0 }"
      :title="subscriptionWarningText"
      :aria-label="subscriptionWarningText"
      @click="subscriptionWarningOpen = true"
    >
      <span class="subscription-status-alert__full">{{ subscriptionWarningText }}</span>
      <span class="subscription-status-alert__short" aria-hidden="true">{{ subscriptionWarningShortText }}</span>
    </button>

    <aside v-if="uiMenuOpen" id="utility-menu-panel" class="utility-menu-panel" dir="rtl">
      <header>
        <button class="auth-avatar" type="button" :style="{ background: userAvatarUrl ? '#fff' : menuAvatarColor }" :title="can('profile.edit') ? 'ویرایش پروفایل' : user.name" :disabled="!can('profile.edit')" @click="openProfileEditor">
          <img v-if="userAvatarUrl" :src="userAvatarUrl" :alt="user.name || 'کاربر'">
          <span v-else>{{ userInitial }}</span>
        </button>
        <div class="auth-user-info">
          <strong>{{ user.name }}</strong>
          <small>{{ userContactText }}</small>
          <em>{{ user.roles?.join('، ') || 'بدون نقش' }}</em>
        </div>
      </header>

      <button v-if="can('profile.edit')" type="button" @click="openProfileEditor">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/><path d="M4 20a8 8 0 0 1 16 0"/></svg>
        <span>ویرایش پروفایل</span>
      </button>
      <button v-if="canViewPersonalReport" type="button" @click="uiMenuOpen = false; openMyReport()">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20V10M12 20V4M19 20v-7"/><path d="M3 20h18"/></svg>
        <span>گزارش شخصی</span>
      </button>
      <button type="button" @click="uiMenuOpen = false; toggleDark()">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M18.4 5.6 17 7M7 17l-1.4 1.4"/><circle cx="12" cy="12" r="4"/></svg>
        <span>{{ isDark ? 'حالت روشن' : 'حالت شب' }}</span>
      </button>
      <button v-if="can('service_status.view')" type="button" @click="openServiceStatusPage">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/><path d="M7 5v4M12 10v4M17 15v4"/></svg>
        <span>سرویس‌ها</span>
      </button>
      <button v-if="canViewActivityLogs" type="button" @click="uiMenuOpen = false; changePage('ActivityLogs')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h12a1.5 1.5 0 0 1 1.5 1.5v13A1.5 1.5 0 0 1 18 20H6a1.5 1.5 0 0 1-1.5-1.5v-13A1.5 1.5 0 0 1 6 4Z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
        <span>سوابق</span>
      </button>
      <button v-if="can('service_status.view')" type="button" @click="openSupportPage('')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5a7.5 7.5 0 0 1-11 6.6L4 20l1.7-4.6A7.5 7.5 0 1 1 20 11.5Z"/><path d="M10.2 9.6a2.1 2.1 0 1 1 3 1.9c-.7.35-1.1.8-1.1 1.6M12.1 15.4v.1"/></svg>
        <span>سؤالات و پشتیبانی</span>
      </button>
      <button v-if="can('store.view')" type="button" @click="uiMenuOpen = false; changePage('Store')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8a3 3 0 0 1 6 0"/><path d="M9 13h6"/></svg>
        <span>فروشگاه</span>
      </button>
      <button v-if="can('settings.view')" type="button" @click="uiMenuOpen = false; changePage('Setting')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.8 1.8 0 0 0 .36 1.98l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06A1.8 1.8 0 0 0 15 19.4a1.8 1.8 0 0 0-1 .6l-.04.08a2 2 0 0 1-3.84 0L10.08 20A1.8 1.8 0 0 0 9 19.4a1.8 1.8 0 0 0-1.98.36l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.8 1.8 0 0 0 4.6 15a1.8 1.8 0 0 0-.6-1l-.08-.04a2 2 0 0 1 0-3.84L4 10.08A1.8 1.8 0 0 0 4.6 9a1.8 1.8 0 0 0-.36-1.98l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.8 1.8 0 0 0 9 4.6a1.8 1.8 0 0 0 1-.6l.04-.08a2 2 0 0 1 3.84 0L13.92 4A1.8 1.8 0 0 0 15 4.6a1.8 1.8 0 0 0 1.98-.36l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.8 1.8 0 0 0 19.4 9a1.8 1.8 0 0 0 .6 1l.08.04a2 2 0 0 1 0 3.84L20 13.92a1.8 1.8 0 0 0-.6 1.08Z"/></svg>
        <span>تنظیمات</span>
      </button>
      <button class="utility-logout" type="button" @click="uiMenuOpen = false; logout()">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 5H6.8A1.8 1.8 0 0 0 5 6.8v10.4A1.8 1.8 0 0 0 6.8 19H10"/><path d="M14 8l4 4-4 4M9 12h9"/></svg>
        <span>خروج از حساب</span>
      </button>
      <div class="utility-version" :class="{ 'is-outdated': appVersion.outdated }">
        <span>نسخهٔ نرم‌افزار</span>
        <b dir="ltr">{{ appVersionText }} <small>Beta</small></b>
        <button v-if="appVersion.outdated" type="button" class="utility-version-update" @click="uiMenuOpen = false; updateAppNow()">
          نسخهٔ قدیمی — به‌روزرسانی به {{ appVersionLabel(appVersion.latest || appVersion.minVersion || '') }}
        </button>
      </div>
    </aside>

    <PersonalReport
      v-if="myReportOpen && canViewPersonalReport"
      :current-month="currentJalaliMonth"
      :current-user-id="Number(user?.id || 0)"
      :initial-tab="personalReportInitialTab"
      @close="myReportOpen = false"
      @open-staff-task="openStaffTaskFromNotification"
    />

    <Menu
      :currentPage="currentPage"
      :permissions="user.permissions || []"
      :roles="user.roles || []"
      :attendance-enabled="attendanceEnabled"
      :podcast-enabled="podcastModuleEnabled"
      :enabled-features="tenantEnabledFeatures"
      :connection-status="connectionStatus"
      @check-connection="checkConnection"
      @select="changePage"
      @close-all="closeAllPages"
    />

    <!-- بنر زمان‌دار اطلاع‌رسانی؛ در فضای خالی بالای سمت چپ -->
    <PodcastBanner v-if="podcastModuleEnabled && can('podcast.view')" @open-episode="openPodcastEpisode" />

    <!-- صفحات -->
    <div class="page-container">

      <!-- پیشفرض -->
      <StorageWidget v-if="can('settings.storage.view') && currentPage === null" @open="openStorageSettings" />
      <Saranj v-if="currentPage === null" :current-user="user" :permissions="user.permissions || []" :leads-module-enabled="featureEnabledForTenant('leads')" @open-lead="openLead" />

      <!-- صفحات -->
      <section v-if="currentPage === 'Profile' && can('profile.edit')" class="profile-page" dir="rtl">
        <PatientProfilePhotoUploader
          ref="userProfileUploader"
          mode="user"
          @uploaded="onCurrentUserPhotoUploaded"
          @error="onCurrentUserPhotoError"
        />
        <section class="profile-editor-modal">
          <header>
            <div><small>پروفایل کاربری</small><h2>ویرایش پروفایل</h2></div>
          </header>
          <div class="profile-editor-body">
            <button type="button" class="profile-editor-avatar" :style="{ background: userAvatarUrl ? '#fff' : menuAvatarColor }" title="تغییر عکس پروفایل" @click="pickCurrentUserPhoto">
              <img v-if="userAvatarUrl" :src="userAvatarUrl" :alt="user.name || 'کاربر'">
              <span v-else>{{ userInitial }}</span>
            </button>
            <div>
              <strong>{{ user.name }}</strong>
              <small>{{ userContactText || 'بدون اطلاعات تماس' }}</small>
            </div>
          </div>
          <div class="profile-editor-fields">
            <label><span>نام کاربر</span><input v-model.trim="profileForm.name" type="text"></label>
            <label><span>نام مستعار</span><input v-model.trim="profileForm.nickname" type="text"></label>
            <label><span>موبایل</span><input v-model.trim="profileForm.mobile" type="text" inputmode="tel"></label>
            <label>
              <span>جنسیت</span>
              <div class="profile-gender-picker">
                <button type="button" :class="{ active: profileForm.gender === 'female' }" @click="profileForm.gender = profileForm.gender === 'female' ? '' : 'female'">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4.2"/><path d="M12 12.2v7.3"/><path d="M8.7 16.5h6.6"/></svg>
                </button>
                <button type="button" :class="{ active: profileForm.gender === 'male' }" @click="profileForm.gender = profileForm.gender === 'male' ? '' : 'male'">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="15" r="4.2"/><path d="M12 12 19 5"/><path d="M14.6 5H19v4.4"/></svg>
                </button>
              </div>
            </label>
            <label class="profile-password-field">
              <span>رمز عبور جدید</span>
              <input :type="profilePasswordVisible ? 'text' : 'password'" v-model="profileForm.password" placeholder="برای تغییر رمز وارد کنید">
              <button type="button" @click="profilePasswordVisible = !profilePasswordVisible">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.25 12s3.5-6.25 9.75-6.25S21.75 12 21.75 12 18.25 18.25 12 18.25 2.25 12 2.25 12Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </label>
          </div>
          <footer>
            <button type="button" class="profile-upload-btn" @click="pickCurrentUserPhoto">تغییر عکس</button>
            <button type="button" class="profile-remove-btn" :disabled="!userAvatarUrl" @click="removeCurrentUserPhoto">حذف عکس</button>
            <button type="button" class="profile-save-btn" :disabled="profileSaving" @click="saveProfile">
              {{ profileSaving ? 'در حال ذخیره...' : 'ذخیره پروفایل' }}
            </button>
          </footer>
        </section>
      </section>

      <Parvande
        v-if="currentPage === 'Parvande'"
        :permissions="user.permissions || []"
        :open-patient-request="pendingPatientProfileRequest"
        :enabled-features="tenantEnabledFeatures"
        @open-page="changePage"
        @open-beauty-record="openBeautyRecordFromPatient"
        @open-followups="openFollowupsFromPatient"
        @patient-file-created="rememberCreatedPatientFile"
      />

      <Photos v-if="currentPage === 'Photos'" :permissions="user.permissions || []" />

      <Time
        v-if="appointmentPageOpened"
        v-show="currentPage === 'Vaghtdahi'"
        :permissions="user.permissions || []"
        :roles="user.roles || []"
        :current-user-name="user.name || ''"
        :open-view-request="pendingAppointmentViewRequest"
        :linked-patient-file="pendingLinkedPatientFile"
        @open-patient-profile="openPatientProfileFromAppointment"
        @followup-appointment-created="handleFollowupAppointmentCreated"
        @open-schedule-settings="openBookingScheduleSettings"
        @open-sms-settings="openSmsSettings"
      />

      <FlwUp
        v-if="currentPage === 'Peygiri'"
        :permissions="user.permissions || []"
        :current-user="user"
        :voip-enabled="voipModuleEnabled"
        :enabled-features="tenantEnabledFeatures"
        :appointment-result="pendingFollowupAppointmentResult"
        :open-followup-request="pendingFollowupOpenRequest"
        :open-service-followups-request="pendingOpenServiceFollowupsRequest"
        @open-appointments-timeline="openAppointmentsTimeline"
        @open-appointment="openAppointmentInTable"
        @open-sms-settings="openSmsSettings"
      />

      <Notif
        v-if="legacyLeadsEnabled && currentPage === 'Notif'"
        @open-beauty-record="openBeautyRecordFromNotification"
        @open-inventory="openInventoryFromNotification"
        @open-ticket="openTicketFromNotification"
        @open-appointments="openAppointmentsFromNotification"
        @open-patient-profile="openPatientProfileFromNotification"
        @open-followups="openFollowupsFromNotification"
        @open-attendance="openAttendanceFromNotification"
        @open-reports="openReportsFromNotification"
        @open-photos="openPhotosFromNotification"
      />

      <Gozaresh v-if="currentPage === 'Gozaresh'" :permissions="user.permissions || []" :modules="user.tenant?.module_ids || []" :initial-view="reportInitialView" :assistant-report="pendingAssistantReport" @open-bills="changePage('Bills')" @open-patient-profile="openPatientProfileFromNotification" />
      <ActivityLogs v-if="currentPage === 'ActivityLogs'" :permissions="user.permissions || []" />
      <AiUsageReport v-if="currentPage === 'AiUsage' && canViewAiUsage" api-base="/api/assistant" />

      <Anbar ref="inventory" v-if="currentPage === 'Anbar'" :permissions="user.permissions || []" :initial-search="pendingInventorySearch" />

      <AutomaticSmsScenarios v-if="currentPage === 'AutomaticSms' && can('automatic_sms.view')" :can-manage="can('automatic_sms.manage')" />

      <Dermatracker
        v-if="currentPage === 'dermatracker'"
        :permissions="user.permissions || []"
        :open-patient-request="pendingBeautyRecordRequest"
        @back-to-patient-profile="openPatientProfileFromBeauty"
        @open-patient-media="openPatientMediaFromBeauty"
      />

      <Ticket v-if="currentPage === 'Ticket'" :permissions="user.permissions || []" :focus-ticket-id="pendingTicketId" />

      <Products v-if="currentPage === 'Products'" />

      <!-- هزینه‌ها -->
      <Bills v-if="currentPage === 'Bills'" />

      <!-- حضور غیاب -->
      <HRtimes
        v-if="currentPage === 'HRtimes' && attendanceEnabled && user.permissions?.includes('attendance.view')"
        :permissions="user.permissions || []"
        :current-user="user"
      />

      <PayrollSettlement
        v-if="currentPage === 'Payroll' && featureEnabledForTenant('payroll') && user.permissions?.includes('payroll.view')"
        :current-user-id="Number(user?.id || 0)"
        :initial-resource="pendingPayrollResource"
        :can-manage-employee-portal="canManageEmployeePortal"
      />

      <!-- لندینگ‌ساز -->
      <LandingBuilder
        v-if="currentPage === 'Landing' && can('landing.view')"
        :permissions="user.permissions || []"
        :dark="isDark"
        @open-store="buyServiceModule"
      />

      <!-- مراقبت‌ها: همان لندینگ‌ساز با نوع «care»، ابزارهای محدود و ماژول جدا -->
      <LandingBuilder
        v-if="currentPage === 'Care' && can('care.view')"
        key="care-builder"
        kind="care"
        :permissions="user.permissions || []"
        :dark="isDark"
        @open-store="buyServiceModule"
      />

      <!-- فرم‌ساز: همان موتور لندینگ با نوع «form»؛ رایگان، دسترسی هر فرم جدا -->
      <LandingBuilder
        v-if="currentPage === 'Forms' && featureEnabledForTenant('forms') && can('forms.view')"
        key="form-builder"
        kind="form"
        :permissions="user.permissions || []"
        :dark="isDark"
        @open-store="buyServiceModule"
      />

      <!-- وکیل‌یار: پرسش حقوقی و مشاورهٔ تلفنی -->
      <LawyerAssistant v-if="currentPage === 'LawyerAssistant' && can('lawyer_assistant.use')" :dark="isDark" />

      <!-- پادکست پزشکی: محتوای مشترک مجموعه -->
      <PodcastPage v-if="currentPage === 'Podcast' && podcastModuleEnabled && can('podcast.view')" :dark="isDark" :open-request="pendingPodcastEpisode" />

      <!-- وظایف پرسنل (قالب استاتیک) -->
      <StaffTasks v-if="currentPage === 'StaffTasks' && can('staff_tasks.view')" />

      <!-- تنظیمات -->
      <Setting v-if="currentPage === 'Setting' || currentPage === 'Satisfaction'" :current-user="user" :enabled-features="tenantEnabledFeatures" :initial-section="currentPage === 'Satisfaction' ? 'satisfaction' : settingsInitialSection" :initial-accordion="settingsInitialAccordion" :initial-resource-tab="settingsInitialResourceTab" :highlight-resource="settingsHighlightResource" @open-clinic-setup="openClinicSetupWizard" />
      <Store
        v-if="currentPage === 'Store'"
        :enabled-features="tenantEnabledFeatures"
        :initial-module-key="pendingStoreModuleKey"
      />
      <ServiceTickets v-if="currentPage === 'ServiceTickets'" :back-label="supportReturnPage ? 'بازگشت به سرویس‌ها' : ''" @back="currentPage = supportReturnPage || 'ServiceStatus'" />

      <section v-if="currentPage === 'ServiceStatus'" class="service-status-page" dir="rtl">
        <header class="service-page-hero">
          <div>
            <small>وضعیت سرویس کلینیک</small>
            <h1>{{ serviceTenantName }}</h1>
            <p>جزئیات سرویس، ماژول‌های فعال، زمان باقی‌مانده و شارژ پیامک در این صفحه دیده می‌شود.</p>
          </div>
          <button type="button" @click="currentPage = null">بازگشت</button>
        </header>

        <div class="service-page-grid">
          <section class="service-status-card service-status-card-main">
            <div>
              <span>سرویس فعال</span>
              <strong>{{ servicePlanName }}</strong>
              <small>{{ serviceStatusLabel }}</small>
            </div>
            <b>{{ serviceDaysRemainingLabel }}</b>
          </section>

          <article class="service-metric-card">
            <span>تاریخ اتمام</span>
            <strong>{{ serviceExpiresAtLabel }}</strong>
          </article>
          <article class="service-metric-card">
            <span>شارژ پنل پیامک</span>
            <strong>{{ smsBalanceLabel }}</strong>
          </article>
          <article class="service-metric-card">
            <span>ماژول‌های فعال</span>
            <strong>{{ activeModuleNames.length.toLocaleString('fa-IR') }} مورد</strong>
          </article>
          <article class="service-metric-card">
            <span>کاربران اشتراک</span>
            <strong>{{ Number(tenantSubscription.actual_users || 0).toLocaleString('fa-IR') }} از {{ Number(tenantSubscription.licensed_users || 0).toLocaleString('fa-IR') }}</strong>
          </article>
        </div>

        <button v-if="isClinicManager" type="button" class="service-renew-button" @click="subscriptionRenewalOpen = true">تمدید اشتراک</button>

        <section class="service-modules-card service-page-card">
          <div class="service-card-head">
            <strong>امکانات فعال برای این کلینیک</strong>
            <span>{{ activeModuleNames.length.toLocaleString('fa-IR') }} ماژول</span>
          </div>
          <div v-if="activeModuleNames.length" class="service-module-list">
            <span v-for="module in activeModuleNames" :key="module">{{ module }}</span>
          </div>
          <p v-else>هیچ ماژول خریداری‌شده‌ای برای این کلینیک فعال نیست.</p>
        </section>

        <section class="service-modules-card service-page-card">
          <div class="service-card-head">
            <strong>ماژول‌های قابل خرید</strong>
            <span v-if="storeCatalogStatus === 'ready'">{{ purchasableModules.length.toLocaleString('fa-IR') }} مورد</span>
          </div>
          <p v-if="storeCatalogStatus === 'loading'" role="status">در حال دریافت قیمت‌ها از سرور…</p>
          <p v-else-if="storeCatalogStatus === 'error'" role="alert">
            {{ storeCatalogError }}
            <button type="button" class="service-catalog-retry" @click="loadStoreCatalog">تلاش دوباره</button>
          </p>
          <div v-else-if="purchasableModules.length" class="service-purchase-list">
            <article v-for="module in purchasableModules" :key="module.key">
              <div>
                <strong>{{ module.title }}</strong>
                <small>{{ formatServicePrice(module.price) }}<template v-if="module.price && module.billing"> · {{ module.billing }}</template></small>
              </div>
              <button type="button" @click="buyServiceModule(module.key)">خرید ماژول</button>
            </article>
          </div>
          <p v-else>ماژول دیگری برای خرید وجود ندارد.</p>
        </section>

        <section class="service-question-card">
          <div>
            <small>ارتباط با مدیر کل سیستم</small>
            <h2>سوالات و پشتیبانی سرویس</h2>
            <p>سوال‌ها، پاسخ‌ها، وضعیت پیگیری و فایل‌های ضمیمه را از صفحه پشتیبانی سرویس مدیریت کن.</p>
          </div>
          <footer>
            <span>برای ثبت سوال جدید یا دیدن جواب‌ها وارد پشتیبانی سرویس شو.</span>
            <button type="button" @click="openSupportPage('ServiceStatus')">ورود به پشتیبانی</button>
          </footer>
        </section>
      </section>

      <div v-if="subscriptionWarningOpen" class="subscription-warning-overlay" @click.self="subscriptionWarningOpen = false">
        <section class="subscription-warning-modal" role="dialog" aria-modal="true">
          <span>!</span>
          <h2>{{ subscriptionWarningText }}</h2>
          <p>تاریخ پایان اشتراک: {{ serviceExpiresAtLabel }}</p>
          <div>
            <button type="button" @click="subscriptionWarningOpen = false">بعداً</button>
            <button v-if="isClinicManager" type="button" @click="subscriptionWarningOpen = false; subscriptionRenewalOpen = true">تمدید اشتراک</button>
          </div>
        </section>
      </div>

      <SubscriptionRenewal
        v-if="subscriptionRenewalOpen"
        :initial-subscription="tenantSubscription"
        :manager="isClinicManager"
        closable
        @renewed="handleSubscriptionRenewed"
        @close="subscriptionRenewalOpen = false"
      />

    </div>

    <AiAssistant :dark="isDark" :user="user" @navigate="openAssistantPage" />
    <GroupChat v-if="user && groupChatModuleEnabled" :dark="isDark" :user="user" />
    <!-- VoIP stack: kept at app shell; component Teleports to body above campaign/modals. -->
    <IncomingCallStack
      v-if="can('voip.incoming.view') && featureEnabledForTenant('patients')"
      :can-open="can('patients.open')"
      :can-create="can('patients.create') && can('patients.view_phone')"
      @open-file="openIncomingCallPatient"
      @create-file="createIncomingCallPatient"
    />

  </div>
</template>

<script>

import axios from "axios";
import Swal from "sweetalert2";
import { CENTRAL_MODULES } from "./central/data/modules";
import { canOpenPage } from "./utils/access";

import Login from "./components/Login.vue";
import CentralAdmin from "./components/CentralAdmin.vue";

import Menu from "./components/menu.vue";
import { connectionState } from "./utils/connectionStatus";
import { appVersionLabel, startVersionWatcher, stopVersionWatcher, setVersionUser, versionState, reloadToLatest } from "./utils/appVersion";

import Notif from "./components/Notif.vue";

import Saranj from "./components/saranj.vue";

import Parvande from "./components/parvande.vue";
import Photos from "./components/Photos.vue";

import Time from "./components/Time.vue";

import Anbar from "./components/anbar.vue";
import AutomaticSmsScenarios from "./components/AutomaticSmsScenarios.vue";

import FlwUp from "./components/flwup.vue";

import Gozaresh from "./components/gozaresh.vue";
import ActivityLogs from "./components/ActivityLogs.vue";

import Dermatracker from "./components/dermatracker.vue";

import Ticket from "./components/ticket.vue";

import Products from "./components/products.vue";

import Bills from "./components/Bills.vue";

import Setting from "./components/Setting.vue";
import Store from "./components/Store.vue";
import StorageWidget from "./components/StorageWidget.vue";
import StorageFullScreen from "./components/StorageFullScreen.vue";
import ServiceTickets from "./components/ServiceTickets.vue";
import LawyerAssistant from "./components/LawyerAssistant.vue";
import PodcastPage from "./components/podcast/PodcastPage.vue";
import PodcastBanner from "./components/podcast/PodcastBanner.vue";
import SatisfactionPublicPage from "./components/SatisfactionPublicPage.vue";
import PatientFilePublicPage from "./components/PatientFilePublicPage.vue";
import LandingBuilder from "./components/landing/LandingBuilder.vue";
import SubscriptionRenewal from "./components/SubscriptionRenewal.vue";
import { setTenantModules } from "./utils/tenantModules";
import ClinicSetupWizard from "./components/ClinicSetupWizard.vue";

import HRtimes from "./components/HRtimes.vue";
import PayrollSettlement from "./components/PayrollSettlement.vue";
import PersonalReport from "./components/PersonalReport.vue";
import EmployeePortalNotifications from "./components/EmployeePortalNotifications.vue";
import StaffTasks from "./components/staff-tasks/StaffTasks.vue";
import AiAssistant from "./components/AiAssistant.vue";
import GroupChat from "./components/GroupChat.vue";
import AiUsageReport from "./components/AiUsageReport.vue";
import IncomingCallStack from "./components/incoming-call/IncomingCallStack.vue";
import PatientProfilePhotoUploader from "./components/PatientProfilePhotoUploader.vue";
import { startPresence, stopPresence } from "./services/presence";
import { DEFAULT_BRAND, normalizeBrand, resolveBrandLogo } from "./utils/branding";

const DEFAULT_DOCUMENT_TITLE = "نرم افزار مدیریت فرمان سلاک طب";

const clearFaviconLinks = () => {
  document.head
    .querySelectorAll('link[rel="icon"], link[rel="apple-touch-icon"], link[data-app-favicon]')
    .forEach((link) => { link.remove(); });
};

const ensureFaviconLink = (rel, attrs = {}) => {
  let link = document.head.querySelector(`link[data-app-favicon="${rel}"]`);
  if (!link) {
    link = document.createElement("link");
    link.setAttribute("data-app-favicon", rel);
    link.rel = rel;
    document.head.appendChild(link);
  }
  Object.entries(attrs).forEach(([key, value]) => {
    if (value == null || value === "") link.removeAttribute(key);
    else link.setAttribute(key, value);
  });
  return link;
};

const centralDomains = (import.meta.env.VITE_CENTRAL_DOMAINS || "localhost,127.0.0.1,admin.s8n.ir")
  .split(",")
  .map((domain) => domain.trim().toLowerCase())
  .filter(Boolean);
const LAST_CLINIC_PAGE_KEY = "clinic:last-active-page:v1";

export default {

  name: "App",

  components: {

    Login,
    CentralAdmin,

    Menu,

    Notif,

    Saranj,

    Parvande,
    Photos,

    Time,

    Anbar,
    AutomaticSmsScenarios,

    FlwUp,

    Gozaresh,
    ActivityLogs,

    Dermatracker,

    Ticket,

    Products,

    Bills,

    Setting,
    Store,
    StorageWidget,
    StorageFullScreen,
    ServiceTickets,
    LawyerAssistant,
    PodcastPage,
    PodcastBanner,
    SatisfactionPublicPage,
    PatientFilePublicPage,
    LandingBuilder,
    SubscriptionRenewal,
    ClinicSetupWizard,

    HRtimes,
    PayrollSettlement,
    PersonalReport,
    EmployeePortalNotifications,
    StaffTasks,
    AiAssistant,
    GroupChat,
    AiUsageReport,
    IncomingCallStack,
    PatientProfilePhotoUploader

  },

  data() {

    return {

      currentPage: null,

      appointmentPageOpened: false,

      // حالت شب از همان رندر اول؛ اگر بعد از mounted خوانده شود، منو و صفحه یک لحظه روشن دیده می‌شوند.
      isDark: (() => { try { return localStorage.getItem("darkMode") === "true"; } catch (e) { return false; } })(),

      authLoading: true,

      user: null,
      guestDefaultBrand: DEFAULT_BRAND,
      guestBrandLogo: "",
      guestClinicLogo: "",

      pendingPatientProfileRequest: null
      ,pendingLinkedPatientFile: null
      ,pendingBeautyRecordRequest: null
      ,pendingAppointmentViewRequest: null
      ,reportInitialView: 'reports'
      ,pendingAssistantReport: null
      ,pendingFollowupAppointmentResult: null
      ,pendingFollowupOpenRequest: null
      ,pendingTicketId: null
      ,pendingInventorySearch: ''
      ,pendingOpenServiceFollowupsRequest: null
      ,authNoticeOpen: false
      ,profileSaving: false
      ,profilePasswordVisible: false
      ,profileForm: { name: "", nickname: "", mobile: "", gender: "", password: "" }
      ,myReportOpen: false
      ,personalReportInitialTab: "summary"
      ,pendingPayrollResource: null
      ,myReportLoading: false
      ,myReport: null
      ,myReportError: ""
      ,reportMonth: ""
      ,pendingStoreModuleKey: ""
      ,pendingPodcastEpisode: null
      ,storeCatalog: []
      ,storeCatalogStatus: "loading"
      ,storeCatalogError: ""
      ,settingsInitialAccordion: ""
      ,settingsInitialSection: "internal"
      ,settingsInitialResourceTab: "doctor"
      ,settingsHighlightResource: null
      // حضور و غیاب فقط بر اساس ماژول اشتراک مجموعه کنترل می‌شود.
      ,attendanceEnabled: true
      ,uiMenuOpen: false
      ,supportReturnPage: ''
      ,storageFull: false
      ,storageFullData: null
      ,storageStatusTimer: null
      ,subscriptionWarningOpen: false
      ,subscriptionRenewalOpen: false
      ,clinicSetupManualOpen: false
      ,legacyLeadsEnabled: false
      ,isCentralApp: centralDomains.includes(window.location.hostname.toLowerCase())
      ,backGuardActive: false
      ,allowBrowserBack: false
      ,connectionStatus: navigator.onLine ? "checking" : "offline"
      ,connectionTimer: null
      ,appVersionText: appVersionLabel()
      ,appVersion: versionState

      ,connectionAbortController: null
      ,surveyToken: window.location.pathname.match(/^\/r\/([A-Za-z0-9]+)\/?$/)?.[1] || ""
      ,patientFileToken: window.location.pathname.match(/^\/p\/([A-Za-z0-9]{1,8})\/?$/)?.[1] || ""

    };

  },

  mounted() {

    window.addEventListener("app:auth-expired", this.handleAuthExpired);
    window.addEventListener("app:storage-full", this.handleStorageFull);
    window.addEventListener("app:subscription-expired", this.handleSubscriptionExpired);
    window.addEventListener("app:open-appointments-timeline", this.handleOpenAppointmentsTimelineEvent);
    window.addEventListener("app:clinic-branding", this.handleClinicBranding);
    window.addEventListener("storage", this.handleLinkedPatientFileStorage);
    this.syncDocumentBranding();
    if (this.surveyToken || this.patientFileToken) {
      this.authLoading = false;
      return;
    }
    if (this.isCentralApp) {
      document.body.classList.add("central-host");
      this.authLoading = false;
      return;
    }
    this.installBrowserBackGuard();
    this.startConnectionMonitor();
    startVersionWatcher();
    this.checkAuth();
    this.storageStatusTimer = window.setInterval(() => {
      if (this.user && !this.storageFull && !this.subscriptionExpired) this.refreshStorageStatus();
    }, 30000);

    const saved = localStorage.getItem("darkMode");

    if (saved === "true") {

      this.isDark = true;

      document.body.classList.add("dark");

    }

  },

  beforeUnmount() {
    stopPresence();
    document.body.classList.remove("central-host");
    window.removeEventListener("app:auth-expired", this.handleAuthExpired);
    window.removeEventListener("app:storage-full", this.handleStorageFull);
    window.removeEventListener("app:subscription-expired", this.handleSubscriptionExpired);
    window.removeEventListener("app:open-appointments-timeline", this.handleOpenAppointmentsTimelineEvent);
    window.removeEventListener("app:clinic-branding", this.handleClinicBranding);
    window.removeEventListener("storage", this.handleLinkedPatientFileStorage);
    window.removeEventListener("popstate", this.handleBrowserBack);
    window.removeEventListener("beforeunload", this.handleBeforeUnload);
    window.removeEventListener("online", this.handleBrowserOnline);
    window.removeEventListener("offline", this.handleBrowserOffline);
    clearInterval(this.connectionTimer);
    stopVersionWatcher();
    clearInterval(this.storageStatusTimer);
    this.connectionAbortController?.abort();
  },

  watch: {
    // نسخهٔ برنامهٔ هر کاربر (بعد از ورود) برای پنل مرکزی ثبت می‌شود.
    'user.id': {
      immediate: true,
      handler(id) { setVersionUser(Boolean(id)); }
    },
    'user.tenant.module_ids': {
      immediate: true,
      handler(ids) { setTenantModules(ids); }
    },
    // وضعیت اتصال برای منو (چراغ) و نگهبان ذخیرهٔ main.js مشترک است.
    connectionStatus: {
      immediate: true,
      handler(status) { connectionState.status = status; }
    },

    isDark(newVal) {

      localStorage.setItem("darkMode", newVal);

      if (newVal) {

        document.body.classList.add("dark");

      }

      else {

        document.body.classList.remove("dark");
        document.documentElement.classList.remove("dark-boot");

      }

    },

    user: {
      deep: true,
      handler() {
        this.syncDocumentBranding();
      },
    },

    currentPage(newPage) {
      if (newPage === "ServiceStatus") this.loadStoreCatalog();
      if (newPage === "Vaghtdahi") {
        this.appointmentPageOpened = true;
      }
      this.rememberLastClinicPage(newPage);
    }

  },

  computed: {
    tenantSubscription() {
      return this.user?.tenant?.subscription || {};
    },

    subscriptionExpired() {
      return Boolean(this.user && this.tenantSubscription.is_expired);
    },

    subscriptionWarningDays() {
      if (!this.tenantSubscription.managed || this.tenantSubscription.is_expired) return null;
      const days = Number(this.tenantSubscription.days_remaining);
      return Number.isFinite(days) && days >= 0 && days <= 3 ? days : null;
    },

    subscriptionWarningText() {
      const days = this.subscriptionWarningDays;
      if (days === 0) return "اشتراک امروز به پایان می‌رسد";
      return `${Number(days || 0).toLocaleString("fa-IR")} روز تا پایان اشتراک مانده است`;
    },

    subscriptionWarningShortText() {
      const days = this.subscriptionWarningDays;
      if (days === 0) return "امروز پایان";
      return `${Number(days || 0).toLocaleString("fa-IR")} روز مانده`;
    },

    showPortalBell() {
      return this.canViewPersonalReport || this.canManageEmployeePortal;
    },


    storageWarningPercent() {
      return Number(this.storageFullData?.percentage || 0);
    },

    storageWarningLevel() {
      const percentage = this.storageWarningPercent;
      if (percentage >= 100) return null;
      if (percentage >= 90) return 'critical';
      if (percentage >= 80) return 'warning';
      return null;
    },

    showLocalClinicShortcut() {
      return ["localhost", "127.0.0.1"].includes(window.location.hostname.toLowerCase());
    },

    localClinicUrl() {
      const port = window.location.port ? `:${window.location.port}` : "";
      return `${window.location.protocol}//clinic1.localhost${port}/`;
    },

    tenantEnabledFeatures() {
      // روی لوکال هم همان ماژول‌های واقعی مرکز؛ برای دیدن همهٔ امکانات، ماژول‌ها را در پنل مرکزی روشن کنید.
      const features = this.user?.tenant?.module_ids;
      if (!Array.isArray(features)) return null;
      const aliases = {
        chat: 'patients',
        staffEval: 'resources',
        tasks: 'followups',
        campaign: 'automation',
        aiReport: 'beauty',
        appointments: 'booking',
        appointment: 'booking',
        time: 'booking',
        Vaghtdahi: 'booking',
        shop: 'online_store',
        store: 'online_store',
      };
      return features.map((feature) => aliases[feature] || feature);
    },

    voipModuleEnabled() {
      return (this.user?.tenant?.module_ids || []).includes('voip');
    },

    // فعلاً فقط مراکزی که در پنل مرکزی انتخاب شده‌اند.
    podcastModuleEnabled() {
      return (this.user?.tenant?.module_ids || []).includes('medical_podcast');
    },

    attendanceModuleEnabled() {
      return !Array.isArray(this.tenantEnabledFeatures) || this.tenantEnabledFeatures.includes('attendance');
    },

    // چت گروهی فقط با ماژول group_chat فعال روی همان سایت؛ بدون استثنای دمؤ محلی.
    groupChatModuleEnabled() {
      const modules = this.user?.tenant?.module_ids;
      return Array.isArray(modules) && modules.includes('group_chat');
    },

    isClinicManager() {
      const allowed = ["مدیر کل", "مدیر سیستم", "super admin", "super-admin"];
      return (this.user?.roles || []).some(role => allowed.includes(String(role).trim().toLowerCase()));
    },

    needsClinicSetup() {
      if (!this.user || !this.isClinicManager || this.subscriptionExpired || this.storageFull) return false;
      return this.user?.tenant?.clinic_setup_completed === false;
    },

    showClinicSetup() {
      if (!this.user || !this.isClinicManager || this.subscriptionExpired || this.storageFull) return false;
      return this.needsClinicSetup || this.clinicSetupManualOpen;
    },

    canViewAiUsage() {
      return this.user?.tenant?.ai_assistant_enabled === true && this.can("assistant.usage_report");
    },

    canUseAssistant() {
      return this.user?.tenant?.ai_assistant_enabled === true && (this.user?.permissions || []).includes("assistant.use");
    },

    canViewActivityLogs() {
      return this.user?.permissions?.includes("activity_logs.view");
    },

    canViewPersonalReport() {
      return this.featureEnabledForTenant("payroll")
        && this.user?.has_personal_report_resource === true
        && this.user?.can_view_personal_report !== false
        && this.user?.permissions?.includes("personal_report.view");
    },

    canManageEmployeePortal() {
      return this.featureEnabledForTenant("payroll")
        && this.user?.permissions?.includes("employee_portal.manage");
    },

    userAvatarUrl() {
      return this.user?.profile_photo_url || this.user?.avatar_url || this.user?.profile_thumbnail_url || "";
    },

    userInitial() {
      return String(this.user?.name || "کاربر").trim().slice(0, 1) || "ک";
    },

    userContactText() {
      return this.user?.email || this.user?.mobile || this.user?.phone || "";
    },

    userAvatarColor() {
      const colors = ["#1a73e8", "#d93025", "#188038", "#f29900", "#9334e6", "#00897b", "#c5221f", "#5f6368"];
      const name = String(this.user?.name || "کاربر");
      const sum = [...name].reduce((total, char) => total + char.charCodeAt(0), 0);
      return colors[sum % colors.length];
    },

    menuAvatarColor() {
      return "#d11f1f";
    },

    currentJalaliMonth() {
      const parts = Object.fromEntries(new Intl.DateTimeFormat("en-US-u-ca-persian-nu-latn", { year: "numeric", month: "2-digit" })
        .formatToParts(new Date()).filter(part => part.type === "year" || part.type === "month").map(part => [part.type, part.value]));
      return `${parts.year}-${String(parts.month).padStart(2, "0")}`;
    },
    personalReportMonthLabel() {
      if (!this.reportMonth) return "";
      const names = ["فروردین","اردیبهشت","خرداد","تیر","مرداد","شهریور","مهر","آبان","آذر","دی","بهمن","اسفند"];
      const [year, month] = this.reportMonth.split("-").map(Number);
      return `${names[month - 1]} ${Number(year).toLocaleString("fa-IR", { useGrouping: false })}`;
    },

    serviceTenantName() {
      return this.user?.tenant?.name || this.user?.tenant?.id || "کلینیک";
    },

    servicePlanName() {
      return this.tenantSubscription.plan_name || this.user?.tenant?.plan?.name || "بدون پلن ثبت‌شده";
    },

    serviceStatusLabel() {
      if (this.tenantSubscription.is_expired) return "منقضی شده";
      if (!this.tenantSubscription.managed) return "بدون محدودیت زمانی";
      return (this.user?.tenant?.status || "active") === "active" ? "فعال" : "غیرفعال";
    },

    serviceDaysRemainingLabel() {
      const days = this.tenantSubscription.days_remaining ?? this.user?.tenant?.plan?.days_remaining;
      if (days === null || days === undefined) return "نامشخص";
      if (this.tenantSubscription.is_expired) return "منقضی شده";
      return days > 0 ? `${Number(days).toLocaleString("fa-IR")} روز مانده` : "امروز پایان می‌یابد";
    },

    serviceExpiresAtLabel() {
      const value = this.tenantSubscription.expires_at || this.user?.tenant?.plan?.expires_at;
      if (!value) return "ثبت نشده";
      const normalized = String(value).includes('T') ? value : String(value).replace(' ', 'T');
      return new Date(normalized).toLocaleDateString("fa-IR-u-ca-persian", {
        year: "numeric",
        month: "long",
        day: "numeric",
      });
    },

    smsBalanceLabel() {
      const value = this.user?.tenant?.sms_balance;
      if (value === null || value === undefined || value === "") return "ثبت نشده";
      const amount = Number(value);
      return Number.isFinite(amount) ? `${amount.toLocaleString("fa-IR")} تومان` : String(value);
    },

    activeModuleNames() {
      const ids = Array.isArray(this.tenantEnabledFeatures) ? this.tenantEnabledFeatures : [];
      return ids.map((id) => this.storeCatalog.find((module) => module.key === id)?.title
        || CENTRAL_MODULES.find((module) => module.id === id)?.name || { medical_podcast: 'پادکست پزشکی' }[id] || id);
    },

    purchasableModules() {
      const activeIds = Array.isArray(this.tenantEnabledFeatures) ? this.tenantEnabledFeatures : [];
      return this.storeCatalog.filter((module) => !module.comingSoon && !activeIds.includes(module.key));
    }
  },

  methods: {
    appVersionLabel,
    updateAppNow() {
      reloadToLatest();
    },

    startConnectionMonitor() {
      window.addEventListener("online", this.handleBrowserOnline);
      window.addEventListener("offline", this.handleBrowserOffline);
      this.checkConnection();
      this.connectionTimer = window.setInterval(this.checkConnection, 15000);
    },

    handleBrowserOnline() {
      this.connectionStatus = "checking";
      this.checkConnection();
    },

    handleBrowserOffline() {
      this.connectionAbortController?.abort();
      this.connectionStatus = "offline";
    },

    async checkConnection() {
      if (!navigator.onLine) {
        this.connectionStatus = "offline";
        return;
      }

      this.connectionAbortController?.abort();
      const controller = new AbortController();
      this.connectionAbortController = controller;
      const timeout = window.setTimeout(() => controller.abort(), 5000);

      try {
        const response = await fetch(`/api/connectivity?_=${Date.now()}`, {
          method: "GET",
          cache: "no-store",
          credentials: "same-origin",
          headers: { Accept: "application/json" },
          signal: controller.signal
        });
        this.connectionStatus = response.ok ? "online" : "server";
      } catch {
        this.connectionStatus = navigator.onLine ? "server" : "offline";
      } finally {
        window.clearTimeout(timeout);
        if (this.connectionAbortController === controller) this.connectionAbortController = null;
      }
    },

    installBrowserBackGuard() {
      if (this.backGuardActive) return;
      this.backGuardActive = true;
      window.history.replaceState({ appGuard: true }, "", window.location.href);
      window.history.pushState({ appGuard: true }, "", window.location.href);
      window.addEventListener("popstate", this.handleBrowserBack);
      window.addEventListener("beforeunload", this.handleBeforeUnload);
    },

    handleBrowserBack() {
      if (!this.user || this.allowBrowserBack) return;
      const hasUnsavedInventoryChanges = this.currentPage === 'Anbar' && this.$refs.inventory?.hasUnsavedChanges;
      const confirmed = window.confirm(hasUnsavedInventoryChanges
        ? "تغییرات خدمات ذخیره نشده است. مطمئنی می‌خواهی صفحه را ترک کنی؟"
        : "مطمئنی می‌خواهی از سیستم خارج شوی یا صفحه را ترک کنی؟");
      if (confirmed) {
        this.allowBrowserBack = true;
        window.history.back();
        return;
      }
      window.history.pushState({ appGuard: true }, "", window.location.href);
    },

    handleBeforeUnload(event) {
      if (!this.user || window.__intentionalLogout || this.allowBrowserBack) return;
      event.preventDefault();
      event.returnValue = "";
    },

    can(permission) {
      return Array.isArray(this.user?.permissions) && this.user.permissions.includes(permission);
    },

    // از «سرویس‌ها» دکمهٔ بازگشت دارد؛ از منوی همبرگری مستقیم باز می‌شود و بازگشت لازم ندارد.
    openSupportPage(returnPage = '') {
      if (!this.can('service_status.view')) return;
      this.uiMenuOpen = false;
      this.supportReturnPage = returnPage;
      this.currentPage = 'ServiceTickets';
    },

    openServiceStatusPage() {
      if (!this.can('service_status.view')) return;
      this.uiMenuOpen = false;
      this.currentPage = "ServiceStatus";
    },

    // قیمت ماژول‌ها فقط از دیتابیس مرکزی؛ اگر نرسد قیمتی نشان داده نمی‌شود.
    async loadStoreCatalog() {
      this.storeCatalogStatus = "loading";
      try {
        const { data } = await axios.get("/api/store/modules");
        if (!Array.isArray(data.modules)) throw new Error("invalid catalog");
        this.storeCatalog = data.modules;
        this.storeCatalogStatus = "ready";
      } catch (error) {
        this.storeCatalog = [];
        this.storeCatalogError = error.response?.status === 403
          ? "برای دیدن ماژول‌های قابل خرید، دسترسی فروشگاه لازم است."
          : "دریافت قیمت‌ها از سرور انجام نشد.";
        this.storeCatalogStatus = "error";
      }
    },

    formatServicePrice(value) {
      if (!Number(value)) return "رایگان";
      return `${Number(value).toLocaleString("fa-IR")} تومان`;
    },

    buyServiceModule(moduleId) {
      this.pendingStoreModuleKey = moduleId;
      this.currentPage = "Store";
      window.setTimeout(() => {
        this.pendingStoreModuleKey = "";
      }, 500);
    },

    openMyReport(item = null) {
      if (!this.canViewPersonalReport) return;
      this.personalReportInitialTab = item?.action_tab || "summary";
      this.myReportOpen = true;
    },

    openEmployeePortalNotification(item) {
      this.pendingPayrollResource = item?.resource_type && item?.resource_id
        ? { type: item.resource_type, id: Number(item.resource_id) }
        : null;
      this.changePage('Payroll');
    },

    openStaffTaskFromNotification({ taskId } = {}) {
      this.myReportOpen = false;
      if (taskId) {
        window.dispatchEvent(new CustomEvent('app:open-staff-task', { detail: { taskId } }));
      }
      if (this.can('staff_tasks.view')) this.changePage('StaffTasks');
    },

    async loadMyReport() {
      this.myReportLoading = true;
      this.myReportError = "";
      try {
        const { data } = await axios.get("/api/personal-report", { params: { month: this.reportMonth } });
        this.myReport = data;
      } catch (error) {
        this.myReport = null;
        this.myReportError = error.response?.data?.message || "این قسمت برای پزشکان و کارمندان می‌باشد؛ با حساب آن‌ها وارد شوید تا بتوانید گزارش را مشاهده کنید.";
      } finally {
        this.myReportLoading = false;
      }
    },

    shiftReportMonth(delta) {
      const [year, month] = this.reportMonth.split("-").map(Number);
      let nextYear = year;
      let nextMonth = month + delta;
      if (nextMonth < 1) { nextMonth = 12; nextYear -= 1; }
      if (nextMonth > 12) { nextMonth = 1; nextYear += 1; }
      const next = `${nextYear}-${String(nextMonth).padStart(2, "0")}`;
      if (next > this.currentJalaliMonth) return;
      this.reportMonth = next;
      this.loadMyReport();
    },

    formatReportMoney(value) {
      return Number(value || 0).toLocaleString("fa-IR");
    },

    handleClinicBranding(event) {
      const detail = event?.detail || {};
      if (!this.user?.tenant) {
        this.syncDocumentBranding({
          clinic_name: detail.clinic_name,
          clinic_logo: detail.clinic_logo,
          default_brand: detail.default_brand,
        });
        return;
      }
      this.user = {
        ...this.user,
        tenant: {
          ...this.user.tenant,
          clinic_name: detail.clinic_name != null ? String(detail.clinic_name).trim() : this.user.tenant.clinic_name,
          clinic_logo: detail.clinic_logo != null
            ? (String(detail.clinic_logo).trim() || null)
            : this.user.tenant.clinic_logo,
          default_brand: detail.default_brand != null
            ? normalizeBrand(detail.default_brand)
            : this.user.tenant.default_brand,
        },
      };
      this.syncDocumentBranding();
    },

    syncDocumentBranding(override = null) {
      if (this.surveyToken || this.patientFileToken) return;

      if (this.isCentralApp) {
        document.title = DEFAULT_DOCUMENT_TITLE;
        this.syncFavicon(null);
        return;
      }

      const tenant = this.user?.tenant || {};
      const clinicName = String(override?.clinic_name ?? tenant.clinic_name ?? "").trim();
      const clinicLogo = String(override?.clinic_logo ?? tenant.clinic_logo ?? this.guestClinicLogo ?? "").trim();
      const defaultBrand = normalizeBrand(
        override?.default_brand ?? tenant.default_brand ?? this.guestDefaultBrand,
      );
      const effectiveLogo = resolveBrandLogo({ clinicLogo, defaultBrand });

      document.title = clinicName || DEFAULT_DOCUMENT_TITLE;
      this.syncFavicon(effectiveLogo || null);
    },

    syncFavicon(logoUrl) {
      // لوگوی آپلودشده یا برند پیش‌فرض انتخاب‌شده (سلاک / نئون)؛ بدون لوگو تب خالی می‌ماند.
      clearFaviconLinks();
      if (!logoUrl) return;

      ensureFaviconLink("icon", {
        rel: "icon",
        href: logoUrl,
      });
      ensureFaviconLink("apple-touch-icon", {
        rel: "apple-touch-icon",
        href: logoUrl,
      });
    },

    async loadGuestBranding() {
      if (this.isCentralApp || this.surveyToken || this.patientFileToken) return;
      try {
        const { data } = await axios.get("/api/public/branding");
        this.guestDefaultBrand = normalizeBrand(data?.default_brand);
        this.guestBrandLogo = String(data?.brand_logo || "").trim();
        this.guestClinicLogo = String(data?.clinic_logo || "").trim();
        if (!this.user) this.syncDocumentBranding({
          clinic_name: data?.clinic_name,
          clinic_logo: this.guestClinicLogo,
          default_brand: this.guestDefaultBrand,
        });
      } catch (error) {
        // برند مهمان اختیاری است؛ بدون آن سلاک پیش‌فرض می‌ماند.
      }
    },

    async checkAuth() {
      try {
        const { data } = await axios.get("/api/auth/user");
        this.user = data.user;
        this.syncDocumentBranding();
        if (this.subscriptionExpired) {
          stopPresence();
          return;
        }
        this.openDailySubscriptionWarning();
        await this.refreshStorageStatus();
        if (this.storageFull) return;
        await this.maybeForceClinicSetupRestart();
        if (this.needsClinicSetup) {
          stopPresence();
          return;
        }
        startPresence(this.user);
        await this.loadAttendanceStatus();
        this.restoreLastClinicPage();
        this.consumePatientProfileIntent();
        this.consumeCreatePatientFileIntent();
        this.consumeBeautyRecordIntent();
        this.consumeFollowupAppointmentIntent();
      } catch (error) {
        if (error.response?.status !== 401) {
          console.error("خطا در بررسی ورود", error);
        }
        this.user = null;
        await this.loadGuestBranding();
        this.syncDocumentBranding();
      } finally {
        this.authLoading = false;
      }
    },

    async handleAuthenticated(user) {
      this.user = user;
      this.syncDocumentBranding();
      if (this.subscriptionExpired) {
        this.authLoading = false;
        stopPresence();
        return;
      }
      this.openDailySubscriptionWarning();
      this.authLoading = true;
      await this.refreshStorageStatus();
      this.authLoading = false;
      if (this.storageFull) return;
      await this.maybeForceClinicSetupRestart();
      if (this.needsClinicSetup) {
        stopPresence();
        this.currentPage = null;
        window.__intentionalLogout = false;
        return;
      }
      startPresence(user);
      this.currentPage = null;
      window.__intentionalLogout = false;
      this.loadAttendanceStatus();
      this.restoreLastClinicPage();
      this.consumePatientProfileIntent();
      this.consumeCreatePatientFileIntent();
      this.consumeBeautyRecordIntent();
      this.consumeFollowupAppointmentIntent();
    },

    async maybeForceClinicSetupRestart() {
      if (!this.isClinicManager) return;
      const params = new URLSearchParams(window.location.search || "");
      if (params.get("clinic_setup") !== "1") return;
      try {
        await axios.post("/api/settings/clinic-setup/reset");
        if (this.user?.tenant) {
          this.user = {
            ...this.user,
            tenant: { ...this.user.tenant, clinic_setup_completed: false },
          };
        }
        params.delete("clinic_setup");
        const next = `${window.location.pathname}${params.toString() ? `?${params}` : ""}${window.location.hash || ""}`;
        window.history.replaceState({}, "", next);
      } catch (error) {
        console.error("فعال‌سازی دوباره ویزارد راه‌اندازی انجام نشد.", error);
      }
    },

    setClinicSetupTheme(dark) {
      this.isDark = Boolean(dark);
    },

    openClinicSetupWizard() {
      if (!this.user || !this.isClinicManager || this.subscriptionExpired || this.storageFull) return;
      this.uiMenuOpen = false;
      this.clinicSetupManualOpen = true;
    },

    async handleClinicSetupCompleted() {
      const wasManual = this.clinicSetupManualOpen && !this.needsClinicSetup;
      this.clinicSetupManualOpen = false;
      if (this.user?.tenant) {
        this.user = {
          ...this.user,
          tenant: { ...this.user.tenant, clinic_setup_completed: true },
        };
      }
      try {
        const { data } = await axios.get("/api/auth/user");
        if (data?.user) this.user = data.user;
      } catch (error) {
        console.error("به‌روزرسانی عنوان پس از نصب اولیه انجام نشد.", error);
      }
      this.syncDocumentBranding();
      if (wasManual) {
        this.settingsInitialSection = "internal";
        this.settingsInitialAccordion = "company";
        this.currentPage = "Setting";
      } else {
        this.currentPage = null;
        startPresence(this.user);
        this.loadAttendanceStatus();
      }
    },

    async handleClinicSetupClosed() {
      if (!this.clinicSetupManualOpen) return;
      this.clinicSetupManualOpen = false;
      try {
        const { data } = await axios.get("/api/auth/user");
        if (data?.user) this.user = data.user;
      } catch (error) {
        console.error("به‌روزرسانی اطلاعات پس از بستن ویزارد انجام نشد.", error);
      }
      this.syncDocumentBranding();
      this.settingsInitialSection = "internal";
      this.settingsInitialAccordion = "company";
      this.currentPage = "Setting";
    },

    async refreshStorageStatus() {
      try {
        const { data } = await axios.get('/api/storage/status');
        this.storageFullData = data.storage;
        if (Number(data.storage?.used_bytes) >= Number(data.storage?.quota_bytes)) {
          this.handleStorageFull({ detail: { storage: data.storage } });
        } else {
          this.storageFull = false;
        }
      } catch (error) {
        console.error('بررسی وضعیت فضای ذخیره‌سازی انجام نشد.', error);
      }
    },

    handleStorageFull(event) {
      if (!this.user || this.storageFull) return;
      this.storageFullData = event.detail?.storage || null;
      this.storageFull = true;
      this.clinicSetupManualOpen = false;
      this.currentPage = null;
      this.uiMenuOpen = false;
      stopPresence();
    },

    handleSubscriptionExpired(event) {
      if (!this.user) return;
      const subscription = event.detail?.subscription || {};
      this.user = {
        ...this.user,
        tenant: { ...(this.user.tenant || {}), subscription },
      };
      this.clinicSetupManualOpen = false;
      this.currentPage = null;
      this.uiMenuOpen = false;
      this.subscriptionRenewalOpen = false;
      stopPresence();
    },

    openDailySubscriptionWarning() {
      if (this.subscriptionWarningDays === null) return;
      const today = new Date().toISOString().slice(0, 10);
      const key = `subscription-warning:${this.user?.tenant?.id}:${today}:${this.subscriptionWarningDays}`;
      if (sessionStorage.getItem(key)) return;
      sessionStorage.setItem(key, '1');
      this.subscriptionWarningOpen = true;
    },

    handleSubscriptionRenewed(subscription) {
      this.subscriptionWarningOpen = false;
      this.subscriptionRenewalOpen = false;
      if (this.user?.tenant) {
        this.user.tenant.subscription = subscription;
        this.user.tenant.plan_id = subscription.plan_id;
        this.user.tenant.plan = {
          id: subscription.plan_id,
          name: subscription.plan_name,
          duration_days: subscription.duration_days,
          expires_at: subscription.expires_at,
          days_remaining: subscription.days_remaining,
        };
      }
      window.location.reload();
    },

    handleStorageAvailable() {
      this.storageFull = false;
      this.storageFullData = null;
      this.currentPage = null;
      startPresence(this.user);
      this.loadAttendanceStatus();
    },

    lastClinicPageStorageKey() {
      const host = window.location.hostname.toLowerCase();
      return `${LAST_CLINIC_PAGE_KEY}:${host}:${this.user?.id || 'guest'}`;
    },

    rememberLastClinicPage(page) {
      if (this.isCentralApp || !this.user) return;
      try {
        localStorage.setItem(this.lastClinicPageStorageKey(), page || '__home__');
      } catch {
        // در صورت محدود بودن فضای مرورگر، نمایش صفحه مختل نشود.
      }
    },

    canRestoreClinicPage(page) {
      if (!page || page === '__home__') return true;

      const featureMap = {
        Parvande: 'patients', Vaghtdahi: 'booking', Peygiri: 'followups', ServiceFollowups: 'service_followups',
        dermatracker: 'beauty', Photos: 'gallery', Gozaresh: 'report',
        Anbar: 'inventory', Ticket: 'tickets', Products: 'finder',
        Automation: 'automation', Bills: 'bills', HRtimes: 'attendance', Setting: 'settings', Satisfaction: 'satisfaction', AutomaticSms: 'auto_sms',
        StaffTasks: 'staff_tasks', Landing: 'service_landing', Care: 'care_sms', Forms: 'forms', Payroll: 'payroll', Notif: 'followups', LawyerAssistant: 'lawyer_assistant'
      };
      const feature = featureMap[page];
      if (Array.isArray(this.tenantEnabledFeatures) && feature && !this.tenantEnabledFeatures.includes(feature)) return false;
      if (page === 'HRtimes' && !this.attendanceEnabled) return false;
      if (page === 'Podcast' && !this.podcastModuleEnabled) return false;
      return canOpenPage(this.user?.permissions, page);
    },

    restoreLastClinicPage() {
      if (this.isCentralApp || !this.user) return;
      try {
        const savedPage = localStorage.getItem(this.lastClinicPageStorageKey());
        if (savedPage && savedPage !== '__home__' && this.canRestoreClinicPage(savedPage)) {
          if (savedPage === 'Storage') {
            this.settingsInitialSection = 'storage';
            this.currentPage = 'Setting';
          } else {
            this.currentPage = savedPage;
          }
        }
      } catch {
        // نبودن دسترسی localStorage نباید جلوی ورود به سامانه را بگیرد.
      }
    },

    consumeFollowupAppointmentIntent() {
      const url = new URL(window.location.href);
      const token = url.searchParams.get('followupAppointment');
      if (!token || !this.user?.permissions?.includes('appointments.view')) return;
      try {
        const raw = localStorage.getItem(token);
        const payload = raw ? JSON.parse(raw) : null;
        if (!payload?.followup) return;
        localStorage.removeItem(token);
        this.pendingAppointmentViewRequest = {
          view: 'timeline',
          date: payload.date || '',
          followup: payload.followup,
          requestedAt: Date.now()
        };
        this.currentPage = 'Vaghtdahi';
        url.searchParams.delete('followupAppointment');
        window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
      } catch (error) {
        console.warn('دریافت درخواست نوبت‌دهی پیگیری انجام نشد.', error);
      }
    },

    consumePatientProfileIntent() {
      const url = new URL(window.location.href);
      if (url.searchParams.get('openPatientProfile') !== '1') return;
      if (!this.user?.permissions?.includes('patients.view')) return;

      const fileNumber = String(url.searchParams.get('file_number') || '').trim();
      const phone = String(url.searchParams.get('phone') || '').trim();
      if (!fileNumber && !phone) return;

      this.pendingPatientProfileRequest = {
        file_number: fileNumber,
        phone,
        requestedAt: Date.now()
      };
      this.currentPage = 'Parvande';

      url.searchParams.delete('openPatientProfile');
      url.searchParams.delete('file_number');
      url.searchParams.delete('phone');
      window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
    },

    consumeCreatePatientFileIntent() {
      const url = new URL(window.location.href);
      if (url.searchParams.get('createPatientFile') !== '1') return;
      if (!this.user?.permissions?.includes('patients.create') && !this.user?.permissions?.includes('patients.view')) return;

      const appointmentId = Number(url.searchParams.get('appointment_id') || 0) || null;
      this.pendingPatientProfileRequest = {
        create: true,
        appointmentId,
        first_name: String(url.searchParams.get('first_name') || '').trim(),
        last_name: String(url.searchParams.get('last_name') || '').trim(),
        gender: String(url.searchParams.get('gender') || '').trim(),
        phone: String(url.searchParams.get('phone') || '').trim(),
        source: String(url.searchParams.get('source') || '').trim(),
        requestedAt: Date.now(),
      };
      this.currentPage = 'Parvande';

      ['createPatientFile', 'appointment_id', 'first_name', 'last_name', 'gender', 'phone', 'source'].forEach((key) => {
        url.searchParams.delete(key);
      });
      window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
    },

    consumeBeautyRecordIntent() {
      const url = new URL(window.location.href);
      if (url.searchParams.get('openBeautyRecord') !== '1') return;
      if (
        !this.user?.permissions?.includes('beauty.view')
        || !this.featureEnabledForTenant('beauty')
      ) return;

      const patientId = Number(url.searchParams.get('patient_id'));
      if (!Number.isInteger(patientId) || patientId <= 0) return;

      this.pendingBeautyRecordRequest = {
        id: patientId,
        requestedAt: Date.now()
      };
      this.currentPage = 'dermatracker';

      url.searchParams.delete('openBeautyRecord');
      url.searchParams.delete('patient_id');
      window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
    },

    async loadAttendanceStatus() {
      this.attendanceEnabled = this.attendanceModuleEnabled;
      if (!this.attendanceEnabled && this.currentPage === "HRtimes") this.currentPage = null;
    },

    pickCurrentUserPhoto() {
      this.$refs.userProfileUploader?.pick();
    },

    async onCurrentUserPhotoUploaded(data) {
      if (data?.user) this.user = { ...this.user, ...data.user };
      await Swal.fire({ icon: "success", title: "عکس ذخیره شد", timer: 1300, showConfirmButton: false });
    },

    async onCurrentUserPhotoError(message) {
      await Swal.fire({ icon: "error", title: "خطا", text: message || "آپلود عکس انجام نشد." });
    },

    openProfileEditor() {
      this.uiMenuOpen = false;
      this.profileForm = {
        name: this.user?.name || "",
        nickname: this.user?.nickname || "",
        mobile: this.user?.mobile || "",
        gender: this.user?.gender || "",
        password: ""
      };
      this.profilePasswordVisible = false;
      this.currentPage = "Profile";
    },

    async saveProfile() {
      if (this.profileSaving) return;
      this.profileSaving = true;
      try {
        const payload = {
          name: this.profileForm.name || "",
          nickname: this.profileForm.nickname || "",
          mobile: this.profileForm.mobile || "",
          gender: this.profileForm.gender || "",
          password: this.profileForm.password || ""
        };
        const { data } = await axios.put("/api/auth/user", payload, {
          headers: { "Accept": "application/json" }
        });
        if (data.user) this.user = { ...this.user, ...data.user };
        this.profileForm.password = "";
        await Swal.fire({ icon: "success", title: "پروفایل ذخیره شد", timer: 1400, showConfirmButton: false });
      } catch (error) {
        const errors = error.response?.data?.errors;
        const firstError = errors ? Object.values(errors).flat()[0] : null;
        await Swal.fire({ icon: "error", title: "خطا", text: firstError || error.response?.data?.message || "ذخیره پروفایل انجام نشد." });
      } finally {
        this.profileSaving = false;
      }
    },

    async removeCurrentUserPhoto() {
      if (!this.userAvatarUrl) return;
      const result = await Swal.fire({
        icon: "warning",
        title: "حذف عکس پروفایل؟",
        text: "بعد از حذف، آواتار پیش‌فرض با حرف اول نام نمایش داده می‌شود.",
        showCancelButton: true,
        confirmButtonText: "بله، حذف شود",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        cancelButtonColor: "#64748b"
      });
      if (!result.isConfirmed) return;
      try {
        const { data } = await axios.delete("/api/auth/user/photo", { headers: { "Accept": "application/json" } });
        if (data.user) this.user = { ...this.user, ...data.user };
      } catch (error) {
        await Swal.fire({ icon: "error", title: "خطا", text: error.response?.data?.message || "حذف عکس انجام نشد." });
      }
    },

    async handleAuthExpired() {
      if (this.authNoticeOpen || !this.user) return;
      this.authNoticeOpen = true;
      stopPresence();
      this.user = null;
      this.currentPage = null;
      this.storageFull = false;
      this.clinicSetupManualOpen = false;
      await Swal.fire({
        icon: "info",
        title: "از حساب خارج شدید",
        text: "نشست شما پایان یافته است. برای ادامه دوباره وارد حساب شوید.",
        confirmButtonText: "متوجه شدم",
        allowOutsideClick: false,
        allowEscapeKey: false
      });
      this.authNoticeOpen = false;
    },

    async logout() {
      window.__intentionalLogout = true;
      stopPresence();
      this.user = null;
      this.currentPage = null;
      this.storageFull = false;
      this.clinicSetupManualOpen = false;
      try {
        await axios.post("/logout");
      } catch (error) {
        if (![401, 419].includes(error.response?.status)) console.error("خطا در خروج", error);
      }
      await Swal.fire({
        icon: "success",
        title: "با موفقیت خارج شدید",
        text: "برای ورود دوباره از فرم ورود استفاده کنید.",
        confirmButtonText: "متوجه شدم",
        timer: 2200,
        timerProgressBar: true
      });
      window.__intentionalLogout = false;
    },

    toggleDark() {

      this.isDark = !this.isDark;

    },

    async confirmLeavingInventory(nextPage) {
      if (this.currentPage !== 'Anbar' || nextPage === 'Anbar' || !this.$refs.inventory?.hasUnsavedChanges) return true;
      const result = await Swal.fire({
        icon: 'warning',
        title: 'تغییرات خدمات ذخیره نشده است',
        text: 'اگر ادامه دهید، تغییرات ثبت‌نشده از بین می‌روند.',
        showCancelButton: true,
        confirmButtonText: 'خروج بدون ذخیره',
        cancelButtonText: 'بازگشت و ذخیره',
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#0f766e'
      });
      return result.isConfirmed;
    },

    openAssistantPage({ page, date, file_number, media_id, report, resource_type, resource_id, search }) {
      if ((page === 'patient_profile' || page === 'patient_photo') && file_number) {
        this.changePage('Parvande').then(() => {
          if (this.currentPage === 'Parvande') this.pendingPatientProfileRequest = { file_number, open_media: page === 'patient_photo', media_id: page === 'patient_photo' ? media_id : null, requestedAt: Date.now() };
        });
        return;
      }
      const internalAccordions = {
        settings_profile: 'profile', settings_company: 'company',
        settings_appointment_columns: 'appointmentColumns', settings_birthday_sms: 'birthdaySmsAutomation', settings_no_visit_sms: 'noVisitSms',
        settings_wallet: 'customerWallet',
        settings_clinic_schedule: 'clinicSchedule', settings_password: 'password',
        settings_customer_levels: 'customerLevels',
      };
      const settingsSections = {
        settings_sms: 'sms', settings_payments: 'payments', settings_voip: 'voip',
        settings_roles: 'roles', settings_storage: 'storage',
        settings_resources: 'resources', settings_doctors: 'resources',
        settings_staff: 'resources', settings_offices: 'resources', settings_channels: 'resources',
      };
      if (page === 'settings_report_target') {
        this.reportInitialView = 'reports';
        this.changePage('Gozaresh');
        return;
      }
      if (internalAccordions[page] || settingsSections[page]) {
        const section = settingsSections[page] || 'internal';
        this.settingsInitialResourceTab = page === 'settings_staff' ? 'staff'
          : page === 'settings_offices' ? 'offices'
          : page === 'settings_channels' ? 'channels'
          : 'doctor';
        this.settingsHighlightResource = resource_id ? { type: resource_type === 'staff' ? 'staff' : 'doctor', id: resource_id, requestedAt: Date.now() } : null;
        this.changePage('Setting', section).then(() => {
          if (this.currentPage === 'Setting') this.settingsInitialAccordion = internalAccordions[page] || '';
        });
        return;
      }
      const pages = { landing: 'Landing', care: 'Care', forms: 'Forms', appointments: 'Vaghtdahi', followups: 'Peygiri', service_followups: 'Peygiri', reports: 'Gozaresh', report_builder: 'Gozaresh', activity_logs: 'ActivityLogs', ai_usage: 'AiUsage', patients: 'Parvande', inventory: 'Anbar', expenses: 'Bills', photos: 'Photos', beauty: 'dermatracker', services: 'Products', tickets: 'Ticket', attendance: 'HRtimes', payroll: 'Payroll', settings: 'Setting', satisfaction: 'Satisfaction', automation: 'Automation', automatic_sms: 'AutomaticSms', store: 'Store' };
      if (page === 'reports' || page === 'report_builder') this.reportInitialView = page === 'report_builder' ? 'builder' : 'reports';
      if (page === 'report_builder' && report) this.pendingAssistantReport = { ...report, requestedAt: Date.now() };
      if (page === 'service_followups') this.pendingOpenServiceFollowupsRequest = { requestedAt: Date.now() };
      if (pages[page]) this.changePage(pages[page]).then(() => {
        if (page === 'appointments' && search && this.currentPage === 'Vaghtdahi') {
          this.pendingAppointmentViewRequest = { view: 'table', search, date: date || '', requestedAt: Date.now() };
        } else if (page === 'appointments' && date && this.currentPage === 'Vaghtdahi') {
          this.pendingAppointmentViewRequest = { view: 'timeline', date, requestedAt: Date.now() };
        }
      });
    },

    async changePage(menuValue, settingsSection = 'internal') {
      if (menuValue === 'Storage') {
        settingsSection = 'storage';
        menuValue = 'Setting';
      }
      // مصرف هوش مصنوعی یک تب تنظیمات است؛ کسی که به تنظیمات دسترسی ندارد همان گزارش را جدا می‌بیند.
      if (menuValue === 'AiUsage' && this.canViewAiUsage && canOpenPage(this.user?.permissions, 'Setting')) {
        settingsSection = 'ai_usage';
        menuValue = 'Setting';
      }
      if (menuValue === "Notif") {
        menuValue = "Peygiri";
      }
      // پیگیری نوبت‌ها دیگر صفحهٔ جدا نیست؛ زیر همان نوار ابزار پیگیری باز می‌شود.
      if (menuValue === "ServiceFollowups") {
        this.pendingOpenServiceFollowupsRequest = { requestedAt: Date.now() };
        menuValue = "Peygiri";
      }
      const featureMap = {
        Parvande: 'patients',
        Vaghtdahi: 'booking',
        Peygiri: 'followups',
        ServiceFollowups: 'service_followups',
        Notif: 'followups',
        dermatracker: 'beauty',
        Photos: 'gallery',
        Gozaresh: 'report',
        ActivityLogs: null,
        AiUsage: null,
        Anbar: 'inventory',
        Ticket: 'tickets',
        Products: 'finder',
        Automation: 'automation',
        AutomaticSms: 'auto_sms',
        Bills: 'bills',
        HRtimes: 'attendance',
        Payroll: 'payroll',
        StaffTasks: 'staff_tasks',
        Landing: 'service_landing',
        Care: 'care_sms',
        Forms: 'forms',
        LawyerAssistant: 'lawyer_assistant',
        Store: null,
        Setting: 'settings',
        Satisfaction: 'satisfaction',
      };
      const feature = featureMap[menuValue];
      if (menuValue === "Setting" || menuValue === "Satisfaction" || menuValue === "AutomaticSms") {
        if (menuValue !== 'Setting' && !this.featureEnabledForTenant(feature)) return;
        if (canOpenPage(this.user?.permissions, menuValue) && await this.confirmLeavingInventory(menuValue)) {
          if (menuValue === 'Setting') {
            this.settingsInitialSection = settingsSection;
            this.settingsInitialAccordion = '';
          }
          this.currentPage = menuValue;
        }
        return;
      }
      if (Array.isArray(this.tenantEnabledFeatures) && feature && !this.tenantEnabledFeatures.includes(feature)) return;

      if (!canOpenPage(this.user?.permissions, menuValue)) return;

      if (menuValue === "HRtimes" && !this.attendanceEnabled) return;

      if (menuValue === "Podcast") {
        if (!this.podcastModuleEnabled) return;
        this.pendingPodcastEpisode = null;
      }

      if (menuValue === "Vaghtdahi") {
        this.pendingAppointmentViewRequest = null;
      }

      if (!await this.confirmLeavingInventory(menuValue)) return;

      // رفتن با منو یعنی خود صفحه؛ مورد بازشده از سرنخ‌ها دوباره باز نمی‌شود.
      this.pendingTicketId = null;
      this.pendingInventorySearch = '';
      if (this.pendingFollowupOpenRequest?.lead) this.pendingFollowupOpenRequest = null;

      this.currentPage = menuValue;

      if (menuValue === "Peygiri") {

        this.$root.$emit("toggleFlwupOptions");

      }

    },

    async openPodcastEpisode(id) {
      await this.changePage('Podcast');
      if (this.currentPage === 'Podcast') this.pendingPodcastEpisode = { id, requestedAt: Date.now() };
    },

    openStorageSettings() {
      this.changePage('Setting', 'storage');
    },

    openPatientProfileFromAppointment(payload) {
      if (payload?.create && !this.user?.permissions?.includes('patients.view') && !this.user?.permissions?.includes('patients.create')) return;
      this.pendingPatientProfileRequest = {
        ...(payload || {}),
        requestedAt: Date.now()
      };
      this.currentPage = "Parvande";
    },

    rememberCreatedPatientFile(payload) {
      const linked = {
        ...(payload || {}),
        requestedAt: Date.now()
      };
      this.pendingLinkedPatientFile = linked;
      try {
        localStorage.setItem('dastgheib:linked-patient-file', JSON.stringify(linked));
      } catch (error) {
        console.warn('ثبت پیوند پرونده جدید برای تب نوبت‌دهی انجام نشد.', error);
      }
    },

    handleLinkedPatientFileStorage(event) {
      if (event.key !== 'dastgheib:linked-patient-file' || !event.newValue) return;
      try {
        const linked = JSON.parse(event.newValue);
        if (!linked?.appointmentId || !linked?.patient) return;
        this.pendingLinkedPatientFile = {
          ...linked,
          requestedAt: linked.requestedAt || Date.now(),
        };
      } catch (error) {
        console.warn('خواندن پیوند پرونده از تب دیگر انجام نشد.', error);
      }
    },

    openIncomingCallPatient(call) {
      // شمارهٔ پوشیده (برای کاربر بدون دسترسی به شماره) برای جست‌وجوی پرونده به کار نمی‌آید.
      const phone = /[•*]/.test(String(call?.phone || '')) ? '' : (call?.phone || '');
      if (!call?.patient || (!call.patient.fileNo && !phone)) return;
      this.changePage('Parvande').then(() => {
        if (this.currentPage === 'Parvande') {
          this.pendingPatientProfileRequest = {
            file_number: String(call.patient.fileNo || ''),
            phone,
            requestedAt: Date.now(),
          };
        }
      });
    },

    createIncomingCallPatient(call) {
      if (!this.user?.permissions?.includes('patients.create')) return;
      this.changePage('Parvande').then(() => {
        if (this.currentPage === 'Parvande') {
          this.pendingPatientProfileRequest = { create: true, phone: call.phone || '', requestedAt: Date.now() };
        }
      });
    },

    openBeautyRecordFromPatient(patient) {
      if (
        !this.user?.permissions?.includes('beauty.view')
        || !this.featureEnabledForTenant('beauty')
        || !patient?.id
      ) return;
      const url = new URL(window.location.href);
      url.search = '';
      url.hash = '';
      url.searchParams.set('openBeautyRecord', '1');
      url.searchParams.set('patient_id', String(patient.id));
      window.open(url.toString(), '_blank', 'noopener,noreferrer');
    },

    openBeautyRecordFromNotification(patient) {
      if (
        !this.user?.permissions?.includes('beauty.view')
        || !this.featureEnabledForTenant('beauty')
        || !patient?.id
      ) return;
      this.pendingBeautyRecordRequest = {
        ...patient,
        requestedAt: Date.now()
      };
      this.currentPage = 'dermatracker';
    },

    featureEnabledForTenant(feature) {
      return !Array.isArray(this.tenantEnabledFeatures) || this.tenantEnabledFeatures.includes(feature);
    },

    // هر کارت «سرنخ‌ها» همان مورد را در بخش خودش باز می‌کند.
    openLead({ target, payload = {} }) {
      const allowed = (permission, feature) => this.user?.permissions?.includes(permission) && this.featureEnabledForTenant(feature);
      if (target === 'followup' && allowed('followups.view', 'followups')) {
        this.pendingFollowupOpenRequest = { lead: payload, requestedAt: Date.now() };
        this.currentPage = 'Peygiri';
      } else if (target === 'ticket' && allowed('tickets.view', 'tickets')) {
        this.pendingTicketId = payload.id;
        this.currentPage = 'Ticket';
      } else if (target === 'inventory' && allowed('inventory.view', 'inventory')) {
        this.pendingInventorySearch = String(payload.name || '');
        this.currentPage = 'Anbar';
      } else if (target === 'beauty') {
        this.openBeautyRecordFromNotification({ id: payload.patient_id });
      } else if (target === 'satisfaction') {
        this.openPatientProfileFromNotification({ id: payload.patient_id, section: 'satisfaction' });
      }
    },

    openInventoryFromNotification() {
      if (!this.user?.permissions?.includes('inventory.view')) return;
      this.currentPage = 'Anbar';
    },

    openTicketFromNotification() {
      if (!this.user?.permissions?.includes('tickets.view')) return;
      this.currentPage = 'Ticket';
    },

    openAppointmentsFromNotification() {
      if (!this.user?.permissions?.includes('appointments.view')) return;
      this.currentPage = 'Vaghtdahi';
    },

    openPatientProfileFromNotification(patient) {
      if (!this.user?.permissions?.includes('patients.view') || !patient?.id) return;
      this.pendingPatientProfileRequest = {
        ...patient,
        requestedAt: Date.now()
      };
      this.currentPage = 'Parvande';
    },

    openFollowupsFromNotification() {
      if (!this.user?.permissions?.includes('followups.view')) return;
      this.currentPage = 'Peygiri';
    },

    openFollowupsFromPatient(patient) {
      if (!this.user?.permissions?.includes('followups.view') || !patient) return;
      this.pendingFollowupOpenRequest = {
        id: patient.id || null,
        fullName: [patient.first_name, patient.last_name].filter(Boolean).join(" ").trim(),
        phone: patient.phone || "",
        fileNumber: patient.file_number || "",
        requestedAt: Date.now()
      };
      this.currentPage = "Peygiri";
    },

    openAttendanceFromNotification() {
      if (!this.user?.permissions?.includes('attendance.view')) return;
      if (!this.attendanceEnabled) return;
      this.currentPage = 'HRtimes';
    },

    openReportsFromNotification() {
      if (!this.user?.permissions?.includes('reports.view')) return;
      this.currentPage = 'Gozaresh';
    },

    openPhotosFromNotification() {
      if (!this.user?.permissions?.includes('photos.view')) return;
      this.currentPage = 'Photos';
    },

    openPatientProfileFromBeauty(patient) {
      if (!patient?.id) return;
      this.pendingPatientProfileRequest = {
        ...patient,
        requestedAt: Date.now()
      };
      this.currentPage = "Parvande";
    },

    openPatientMediaFromBeauty(patient) {
      if (!patient?.id) return;
      this.pendingPatientProfileRequest = {
        ...patient,
        open_media: true,
        requestedAt: Date.now()
      };
      this.currentPage = "Parvande";
    },

    openAppointmentsTimeline(payload = {}) {
      this.pendingAppointmentViewRequest = {
        view: "timeline",
        date: payload.date || "",
        followup: payload.followup || null,
        requestedAt: Date.now()
      };
      this.currentPage = "Vaghtdahi";
    },

    // باز کردن یک نوبت مشخص در نوبت‌دهی جدولی؛ مثل جستجوی دستی، ردیفش زرد می‌شود.
    openAppointmentInTable(payload = {}) {
      this.pendingAppointmentViewRequest = {
        view: "table",
        search: payload.search || "",
        date: payload.date || "",
        appointmentId: payload.appointmentId || null,
        requestedAt: Date.now()
      };
      this.currentPage = "Vaghtdahi";
    },

    openBookingScheduleSettings() {
      this.settingsInitialAccordion = 'clinicSchedule';
      this.settingsInitialSection = 'internal';
      this.currentPage = 'Setting';
    },

    openSmsSettings() {
      this.settingsInitialAccordion = '';
      this.settingsInitialSection = 'sms';
      this.currentPage = 'Setting';
    },

    handleOpenAppointmentsTimelineEvent(event) {
      this.openAppointmentsTimeline(event?.detail || {});
    },

    handleFollowupAppointmentCreated(payload = {}) {
      if (!payload?.followup?.campaignId || !payload?.followup?.rowId) return;
      this.pendingFollowupAppointmentResult = {
        ...payload,
        requestedAt: Date.now()
      };
      this.currentPage = "Peygiri";
    },

    closeAllPages() {

      this.currentPage = null;

    }

  }

};

</script>

<style>
/* واحد پول کنار عنوان‌ها: کوچک و کم‌رنگ تا معلوم باشد مبالغ به تومان است. */
.toman-unit{display:inline;margin-inline-start:3px;font-size:.78em!important;font-weight:500!important;opacity:.72;white-space:nowrap;letter-spacing:0;text-transform:none}

/* هشدار انقضای اشتراک: چسبیده به زنگوله در سمت چپ، نه گوشهٔ راست */
.subscription-status-alert {
  position: fixed;
  top: 23px;
  left: 76px;
  z-index: 2147483008;
  box-sizing: border-box;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 46px;
  max-width: min(230px, calc(100vw - 160px));
  padding: 0 13px;
  border: 1px solid #fdba74;
  border-radius: 15px;
  background: rgba(255, 247, 237, .96);
  color: #c2410c;
  font-family: inherit;
  font-size: 11px;
  font-weight: 1000;
  line-height: 1.35;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  box-shadow: 0 8px 22px rgba(15, 23, 42, .09);
  cursor: pointer;
  transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
}
#app.has-portal-bell .subscription-status-alert {
  left: 132px;
}
.subscription-status-alert:hover {
  transform: translateY(-1px);
  border-color: #fb923c;
  box-shadow: 0 10px 28px rgba(194, 65, 12, .18);
}
.subscription-status-alert.today {
  border-color: #fca5a5;
  background: rgba(254, 242, 242, .96);
  color: #b91c1c;
}
.subscription-status-alert__short { display: none; }
.subscription-status-alert__full { display: inline; overflow: hidden; text-overflow: ellipsis; }

/* فضای اختصاصی تا آیتم‌های منو زیر همبرگری / زنگوله / هشدار اشتراک نروند */
/* همبرگری ۲۰–۶۶، زنگوله ۷۶–۱۲۲، هشدار تا ۲۳۰ پیکسل؛ همه با فاصلهٔ ۱۰ از هم و ۱۲ از منو. */
#app { --menu-gutter: 58px; }
#app.has-portal-bell { --menu-gutter: 114px; }
#app.has-subscription-warning { --menu-gutter: 298px; }
#app.has-subscription-warning.has-portal-bell { --menu-gutter: 354px; }

/* هنگام پیمایش، نوشته‌های صفحه از لابه‌لای منو و دکمه‌ها دیده نشوند. */
#app:not(.booking-page-active)::before {
  content: '';
  position: fixed;
  inset: 0 0 auto;
  height: 96px;
  z-index: 40;
  pointer-events: none;
  background: linear-gradient(#f4f7fb 78%, rgba(244, 247, 251, 0));
}
body.dark #app:not(.booking-page-active)::before { background: linear-gradient(#121417 78%, rgba(18, 20, 23, 0)); }

body.dark .subscription-status-alert,
#app.dark .subscription-status-alert {
  background: rgba(73, 57, 20, .96);
  border-color: #a16207;
  color: #fde68a;
  box-shadow: 0 8px 22px rgba(0, 0, 0, .35);
}
body.dark .subscription-status-alert:hover,
#app.dark .subscription-status-alert:hover {
  border-color: #ca8a04;
  color: #fef3c7;
}
body.dark .subscription-status-alert.today,
#app.dark .subscription-status-alert.today {
  background: rgba(76, 31, 44, .96);
  border-color: #be123c;
  color: #fecdd3;
}

.subscription-warning-overlay{position:fixed;inset:0;z-index:2147483644;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.6);backdrop-filter:blur(6px);direction:rtl}.subscription-warning-modal{width:min(480px,94vw);padding:26px;border-radius:22px;background:#fff;box-shadow:0 30px 90px rgba(15,23,42,.3);text-align:center}.subscription-warning-modal>span{width:58px;height:58px;display:grid;place-items:center;margin:0 auto 12px;border-radius:50%;background:#fff7ed;color:#ea580c;font-size:30px;font-weight:1000}.subscription-warning-modal h2{margin:0 0 8px;color:#0f172a;font-size:21px}.subscription-warning-modal p{margin:0 0 20px;color:#64748b}.subscription-warning-modal>div{display:flex;justify-content:center;gap:9px}.subscription-warning-modal button,.service-renew-button{height:42px;padding:0 17px;border:0;border-radius:10px;font-family:inherit;font-weight:1000;cursor:pointer}.subscription-warning-modal button:first-child{background:#e2e8f0;color:#475569}.subscription-warning-modal button:last-child,.service-renew-button{background:#2563eb;color:#fff}.service-renew-button{margin:0 0 18px;box-shadow:0 8px 22px rgba(37,99,235,.2)}

* {

  margin: 0;

  padding: 0;

  box-sizing: border-box;

}

body {

  font-family: tahoma;

  background: #f4f7fb;

  transition: 0.3s;

}

body.dark {

  background: #121417;

  color: #e8eaed;

}

#app {

  min-height: 100vh;

  padding: 20px;

  transition: 0.3s;

}

body.central-host {

  background: #0c2723;

}

body.central-host #app {

  padding: 0;

}

.page-container {

  margin-top: 24px;

}

/* جدول نوبت‌دهی: شل اپ بدون gutter خاکستری — فقط وقتی صفحهٔ نوبت‌دهی فعال است.
   Time با v-show در DOM می‌ماند؛ :has بدون booking-page-active بعد از خروج
   padding را صفر نگه می‌داشت و منوی بالای صفحات دیگر می‌شکست.
   منوی نوبت‌دهی relative است؛ #app را ستون flex صددرصد viewport می‌کنیم تا
   page-container/time-page باقی‌مانده را پر کند (نه 100dvh جدا که زیر منو جا بماند). */
#app.booking-page-active:has(.time-page.table-view-active) {
  padding: 0;
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
  height: 100dvh;
  max-height: 100dvh;
  min-height: 0;
  overflow: hidden;
}

#app.booking-page-active:has(.time-page.table-view-active) > .menu {
  flex: 0 0 auto;
}

#app.booking-page-active:has(.time-page.table-view-active) .page-container {
  margin: 0;
  padding: 0;
  flex: 1 1 auto;
  min-height: 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

/* دکمه دارک مود */

.dark-toggle {

  position: fixed;

  top: 30px;

  left: 274px;

  width: 52px;

  height: 52px;

  border: none;

  border-radius: 18px;

  background: white;

  color: #333;

  font-size: 22px;

  cursor: pointer;

  z-index: 999;

  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);

  transition: 0.3s;

}

.dark-toggle:hover {

  transform: translateY(-2px);

}

.my-report-toggle{position:fixed;top:20px;left:214px;z-index:999;width:52px;height:52px;display:grid;place-items:center;border:0;border-radius:18px;background:#fff;color:#2563eb;cursor:pointer;box-shadow:0 10px 25px rgba(0,0,0,.08);transition:.3s}.my-report-toggle:hover{transform:translateY(-2px)}.my-report-toggle svg{width:23px;height:23px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}.my-report-overlay{position:fixed;z-index:1000001;inset:0;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.55);backdrop-filter:blur(5px)}.my-report-modal{width:min(620px,96vw);max-height:92vh;overflow:auto;padding:22px;border:1px solid rgba(255,255,255,.7);border-radius:24px;background:#fff;color:#0f172a;box-shadow:0 28px 80px rgba(15,23,42,.35)}.my-report-modal>header{display:flex;align-items:flex-start;justify-content:space-between}.my-report-modal header small{color:#2563eb;font-weight:900}.my-report-modal h2{margin:4px 0 0;font-size:22px}.my-report-modal>header>button{width:36px;height:36px;border:0;border-radius:11px;background:#f1f5f9;color:#64748b;font-size:24px;cursor:pointer}.my-report-month-nav{display:flex;align-items:center;justify-content:center;gap:14px;margin:18px 0;padding:10px;border-radius:14px;background:#f8fafc}.my-report-month-nav button{width:34px;height:34px;border:1px solid #dbe3ed;border-radius:9px;background:#fff;color:#2563eb;font-size:23px;cursor:pointer}.my-report-month-nav button:disabled{opacity:.35;cursor:not-allowed}.my-report-month-nav strong{min-width:150px;text-align:center}.my-report-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px}.my-report-grid article{display:grid;gap:5px;padding:15px;border:1px solid #e2e8f0;border-radius:15px;background:#f8fafc}.my-report-grid article.earned{grid-column:1/-1;background:linear-gradient(135deg,#eff6ff,#ecfdf5);border-color:#bfdbfe}.my-report-grid span{color:#64748b;font-size:11px;font-weight:800}.my-report-grid strong{color:#1e293b;font-size:22px}.my-report-grid .earned strong{color:#047857;font-size:28px}.my-report-grid small{color:#94a3b8;font-size:9px}.my-report-loading,.my-report-error{min-height:210px;display:flex;align-items:center;justify-content:center;gap:9px;color:#64748b}.my-report-loading i{width:28px;height:28px;border:4px solid #dbeafe;border-top-color:#2563eb;border-radius:50%;animation:reportSpin .8s linear infinite}.my-report-error{color:#b91c1c}@keyframes reportSpin{to{transform:rotate(360deg)}}.dark .my-report-toggle{background:#1e293b;color:#93c5fd}.dark .my-report-modal{background:#172033;color:#f8fafc}.dark .my-report-modal h2,.dark .my-report-grid strong{color:#f8fafc}.dark .my-report-grid article,.dark .my-report-month-nav{background:#1e293b;border-color:#334155}@media(max-width:600px){.my-report-grid{grid-template-columns:1fr}.my-report-grid article.earned{grid-column:auto}.my-report-toggle{left:190px;width:46px;height:46px}.dark-toggle{left:244px;width:46px;height:46px}}

#app.dark {

  background: #121417;

  color: #e8eaed;

}

/* حالت شب: کل صفحه یک رنگ زمینه دارد تا دور صفحه (فاصلهٔ #app تا محتوا) قاب یا خط روشن‌تر دیده نشود */
html.dark-boot,
html body.dark,
html body.dark > #app,
html body.dark #app.dark,
html body.dark .page-container {
  background: #121316 !important;
  border: 0 !important;
  outline: 0 !important;
  box-shadow: none !important;
}

/* استایل‌های دارک مود */

.dark .content-card,
.dark .settings-sidebar,
.dark .accordion,
.dark .permission-box,
.dark .table-wrapper,
.dark .modern-table {

  background: #1a1c22 !important;

  color: #e8eaed !important;

  border-color: #2c3038 !important;

}

.dark input,
.dark textarea,
.dark select {

  background: #22252d !important;

  color: #e8eaed !important;

  border-color: #3a3f4a !important;

}

/* منو: متن روشن و خوانا روی پس‌زمینه تیره */
.dark .menu-item {

  background: transparent !important;

  color: #f1f3f4 !important;

}

.dark .menu-item:hover {

  background: #2a2f3a !important;

  color: #fff !important;

}

.dark .menu-item.active {

  background: #2f3542 !important;

  color: #fff !important;

  box-shadow: inset 0 0 0 1px #5b6472;

}

.dark table th {

  background: #22252d !important;

  color: #c5cad3 !important;

}

.dark table td {

  background: #1a1c22 !important;

  color: #e8eaed !important;

}

.dark .row-control button,
.dark .add-option button {

  background: #2563eb !important;

}

/* سطوح مشترک — پالت خنثی (بدون پس‌زمینه آبی) */
.dark .dark-toggle {
  background: #22252d;
  color: #e8eaed;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.35);
}

.dark .page-container,
.dark .content-area,
.dark .main-content {
  color: #e8eaed;
}

.dark .card,
.dark .panel,
.dark .modal,
.dark .modal-content,
.dark .dialog,
.dark .drawer,
.dark .sidebar,
.dark .sheet,
.dark .popover,
.dark .dropdown-menu,
.dark .swal2-popup {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}

.dark .swal2-title,
.dark .swal2-html-container,
.dark .swal2-content {
  color: #e8eaed !important;
}

.dark .multiselect__tags,
.dark .multiselect__content-wrapper,
.dark .multiselect__single,
.dark .multiselect__input {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}

.dark .multiselect__option--highlight {
  background: #3b82f6 !important;
  color: #fff !important;
}

.dark .vpd-input-group input {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}

.dark .muted,
.dark .hint,
.dark .subtitle,
.dark .empty-state,
.dark .placeholder {
  color: #9aa0a6;
}

.dark hr,
.dark .divider {
  border-color: #2c3038 !important;
}

.dark .manabe-container,
.dark .payroll-layout,
.dark .payroll-sidebar,
.dark .payroll-content,
.dark .bills-page,
.dark .inventory-page,
.dark .ticket-page,
.dark .epa,
.dark .epn,
.dark .pr-shell,
.dark .pr-card,
.dark .create-card,
.dark .edit-card,
.dark .result-card,
.dark .section-panel,
.dark .table-section,
.dark .commission-panel,
.dark .inventory-toolbar,
.dark .table-wrap,
.dark .beauty-flow-card,
.dark .beauty-flow-create-panel,
.dark .beauty-flow-record,
.dark .beauty-flow-sidebar,
.dark .beauty-flow-photo-panel,
.dark .beauty-compare,
.dark .beauty-folders,
.dark .beauty-flow-editor,
.dark .beauty-problems-modal,
.dark .patient-page,
.dark .patient-page .card,
.dark .search-card,
.dark .profile-shell,
.dark .profile-main-card,
.dark .profile-extra-card,
.dark .profile-report-card,
.dark .profile-history-card,
.dark .profile-rating-card,
.dark .profile-satisfaction-card,
.dark .profile-automatic-sms-card,
.dark .edit-modal,
.dark .customer-level-modal,
.dark .wallet-modal,
.dark .media-modal,
.dark .compare-modal,
.dark .media-edit-modal,
.dark .profile-crop-modal,
.dark .flwup-root,
.dark .page-shell,
.dark .campaign-card,
.dark .campaign-modal,
.dark .campaign-table-modal,
.dark .missed-followups-panel,
.dark .chart-card,
.dark .table-panel,
.dark .fu,
.dark .fu-wrap,
.dark .fu-cal,
.dark .fu-item,
.dark .fu-profile-modal,
.dark .hr-page,
.dark .month-card,
.dark .summary-card,
.dark .staff-card,
.dark .staff-sidebar,
.dark .leave-modal,
.dark .reports-page,
.dark .reports,
.dark .nsr,
.dark .photos-page,
.dark .advanced-search,
.dark .comparison-viewer,
.dark .rb-card,
.dark .rb-modal,
.dark .report-card,
.dark .automatic-sms-page,
.dark .project-panel,
.dark .scenario-card,
.dark .guide-modal,
.dark .roles-page,
.dark .storage-dashboard,
.dark .satisfaction-settings-wrapper,
.dark .settings-page,
.dark .payment-settings-wrapper,
.dark .sms-provider-card,
.dark .level-settings-card,
.dark .level-period-modal,
.dark .accordion,
.dark .appointment-timeline,
.dark .timeline-modal,
.dark .tracking-modal,
.dark .sms-queue-modal,
.dark .completion-sms-modal,
.dark .automatic-sms-modal,
.dark .time-profile-modal,
.dark .financial-panel {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}

.dark .payroll-sidebar,
.dark .settings-sidebar,
.dark .manabe-tabs,
.dark .epa > nav,
.dark .epn-tabs {
  background: #121417 !important;
  border-color: #2c3038 !important;
}

.dark .epa-form,
.dark .epa-list article,
.dark .epa-messages,
.dark .epa-modal form,
.dark .epn-card,
.dark .pr-list article {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}

.dark .epa-form input,
.dark .epa-form select,
.dark .epa-form textarea,
.dark .epa-modal input,
.dark .epa-modal select,
.dark .epa-modal textarea,
.dark .epa-send textarea {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}

.dark .epa-date-field .vpd-input-group {
  background: #121417 !important;
  border-color: #3a3f4a !important;
}

.dark .my-report-modal > header > button,
.dark .epa > header button,
.dark .epa-list button:not(.danger):not(.approve) {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
}

.dark .menu {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 10px 28px rgba(0, 0, 0, .35) !important;
}

/* موبایل */

@media (max-width: 768px) {

  #app {

    padding: 14px;

  }

  body.central-host #app {

    padding: 0;

  }

  .page-container {

    margin-top: 18px;

  }

}

.auth-boot {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #475569;
  background: #f4f7fb;
  font-family: "Vazir", sans-serif;
}

body.dark .auth-boot,
html.dark-boot .auth-boot {
  color: #9aa0a6;
  background: #121417;
}

body.dark .auth-boot-spinner,
html.dark-boot .auth-boot-spinner {
  border-color: #2c3038;
  border-top-color: #4f8cff;
}

.auth-boot-spinner {
  width: 22px;
  height: 22px;
  border: 3px solid #dbe3ef;
  border-top-color: #2563eb;
  border-radius: 50%;
  animation: auth-spin .7s linear infinite;
}

.auth-toolbar {
  position: fixed;
  top: 12px;
  left: 16px;
  z-index: 1000;
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 7px 9px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: rgba(255, 255, 255, .94);
  box-shadow: 0 8px 22px rgba(15, 23, 42, .08);
  font-family: "Vazir", sans-serif;
  width: 190px;
  box-sizing: border-box;
}

.auth-avatar { width: 64px; height: 64px; overflow: hidden; display: grid; place-items: center; border-radius: 50%; color: #fff; background: #2563eb; font-weight: 900; box-shadow: 0 10px 24px rgba(15, 23, 42, .14); cursor:pointer; }
.auth-avatar img { width: 100%; height: 100%; display: block; object-fit: cover; }
.auth-avatar span { color: #fff; font-size: 27px; line-height: 1; }
.auth-avatar{border:0;padding:0}
.auth-user-info { min-width: 0; width: 100%; display: flex; flex-direction: column; align-items: center; gap: 2px; }
.auth-user-info strong,
.auth-user-info small,
.auth-user-info em { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.auth-user-info strong { color: #1f2937; font-size: 15px; font-weight: 900; }
.auth-user-info small { color: #64748b; font-size: 11px; direction: ltr; }
.auth-user-info em { margin-top: 4px; padding: 4px 10px; border-radius: 999px; background: #f1f5f9; color: #64748b; font-size: 9px; font-style: normal; font-weight: 900; }
.auth-toolbar .auth-logout {
  width: 34px;
  height: 34px;
  flex: 0 0 34px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 1px solid #fecaca;
  border-radius: 10px;
  color: #dc2626;
  background: #fff7f7;
  transition: color 160ms ease, background-color 160ms ease, border-color 160ms ease, transform 160ms ease;
}
.auth-toolbar .auth-logout svg {
  width: 18px;
  height: 18px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.9;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.auth-toolbar .auth-logout:hover {
  color: #fff;
  border-color: #dc2626;
  background: #dc2626;
  transform: translateY(-1px);
}
.auth-toolbar .auth-logout:active { transform: scale(.95); }

.profile-page{min-height:calc(100vh - 150px);padding:24px;border-radius:18px;background:#f1f4f9;color:#0f172a}
.profile-editor-modal{width:min(820px,100%);margin:0 auto;padding:22px;border:1px solid #dbe3ef;border-radius:22px;background:#fff;color:#0f172a;box-shadow:0 18px 48px rgba(15,23,42,.08)}
.profile-editor-modal>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:18px}.profile-editor-modal header small{color:#2563eb;font-weight:900}.profile-editor-modal h2{margin:3px 0 0;font-size:20px}.profile-editor-modal header button{width:36px;height:36px;border:0;border-radius:11px;background:#f1f5f9;color:#64748b;font-size:24px;cursor:pointer}
.profile-editor-body{display:flex;align-items:center;gap:14px;padding:16px;border:1px solid #eef2f7;border-radius:18px;background:#f8fafc}.profile-editor-body>div{display:grid;gap:4px}.profile-editor-body strong{font-size:16px}.profile-editor-body small{color:#64748b;direction:ltr}
.profile-editor-avatar{width:76px;height:76px;flex:0 0 76px;display:grid;place-items:center;overflow:hidden;border:0;padding:0;border-radius:50%;box-shadow:0 10px 24px rgba(15,23,42,.12);cursor:pointer;font:inherit}.profile-editor-avatar img{width:100%;height:100%;object-fit:cover;display:block}.profile-editor-avatar span{color:#fff;font-size:31px;font-weight:900}
.profile-editor-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:16px}.profile-editor-fields label{display:grid;gap:7px;color:#334155;font-size:12px;font-weight:900}.profile-editor-fields input{height:46px;border:1px solid #dbe3ef;border-radius:13px;background:#f8fafc;padding:0 13px;font-family:inherit;outline:none}.profile-editor-fields input:focus{border-color:#bfdbfe;box-shadow:0 0 0 4px rgba(37,99,235,.08)}
.profile-gender-picker{height:46px;display:grid;grid-template-columns:1fr 1fr;gap:6px;padding:4px;border:1px solid #dbeafe;border-radius:13px;background:#f8fbff}.profile-gender-picker button{border:0;border-radius:10px;background:#fff;color:#64748b;cursor:pointer;box-shadow:0 0 0 1px #e2e8f0 inset}.profile-gender-picker button.active{background:#2563eb;color:#fff}.profile-gender-picker svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.profile-password-field{position:relative}.profile-password-field input{padding-left:42px}.profile-password-field button{position:absolute;left:8px;bottom:9px;width:28px;height:28px;border:0;border-radius:9px;background:transparent;color:#2563eb;display:grid;place-items:center;cursor:pointer}.profile-password-field svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.profile-editor-modal footer{display:flex;gap:10px;margin-top:16px}.profile-upload-btn,.profile-remove-btn,.profile-save-btn{height:42px;flex:1;display:grid;place-items:center;border:0;border-radius:12px;font-family:inherit;font-weight:900;cursor:pointer}.profile-upload-btn{background:#2563eb;color:#fff}.profile-remove-btn{background:#fff1f2;color:#dc2626;border:1px solid #fecaca}.profile-save-btn{background:#16a34a;color:#fff}.profile-remove-btn:disabled,.profile-save-btn:disabled{opacity:.45;cursor:not-allowed}

.utility-menu-toggle {
  position: fixed;
  top: 20px;
  left: 20px;
  /* بالاتر از فیلدهای تقویم که در Time.vue لایهٔ 2147483004 دارند */
  z-index: 2147483007;
  width: 46px;
  height: 46px;
  display: grid;
  place-items: center;
  padding: 0;
  /* قاب بیرونی حذف شد؛ فقط یک کنترل واحد */
  border: 0;
  outline: 0;
  border-radius: 14px;
  background: rgba(255, 255, 255, .96);
  color: #334155;
  box-shadow: 0 10px 24px rgba(15, 23, 42, .14);
  transition: transform 160ms ease, box-shadow 160ms ease, color 160ms ease, background-color 160ms ease;
}

.status-indicators {
  position: fixed;
  top: 20px;
  right: 20px;
  z-index: 2147483002;
  display: flex;
  align-items: center;
  gap: 9px;
  direction: rtl;
}
.storage-status-alert {
  position: fixed;
  right: 20px;
  bottom: 20px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 42px;
  padding: 8px 12px;
  border: 1px solid #e9bd62;
  border-radius: 14px;
  background: #fff7df;
  color: #93600c;
  box-shadow: 0 8px 24px #9a681b29;
  direction: rtl;
  font: inherit;
  font-size: 12px;
  font-weight: 900;
  cursor: pointer;
  animation: storageAlertPulse 2.4s ease-in-out infinite;
}
.storage-status-alert svg { width: 17px; height: 17px; flex: none; fill: currentColor; stroke: #fff; stroke-width: 1.6; stroke-linecap: round; }
.storage-status-alert.is-critical { border-color: #f6a5b3; background: #fff0f2; color: #c1244f; box-shadow: 0 4px 14px #c1244f29; }
.storage-status-alert:hover,
.storage-status-alert:focus-visible { animation-play-state: paused; outline: 2px solid currentColor; outline-offset: 2px; }
.dark .storage-status-alert { background: #493914; color: #ffe29d; }
.dark .storage-status-alert.is-critical { background: #4c1f2c; color: #ffc1d0; }
@keyframes storageAlertPulse { 50% { opacity: .6; transform: scale(.97); } }
@media (prefers-reduced-motion: reduce) { .storage-status-alert { animation: none; } }

.utility-menu-toggle svg {
  width: 24px;
  height: 24px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.4;
  stroke-linecap: round;
}
.utility-menu-toggle:hover,
.utility-menu-toggle.active {
  outline: 0;
  color: #2563eb;
  background: #fff;
  box-shadow: 0 14px 30px rgba(15, 23, 42, .18);
}

.utility-menu-backdrop {
  position: fixed;
  inset: 0;
  z-index: 2147483005;
  width: 100%;
  height: 100%;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
}

.utility-menu-panel {
  position: fixed;
  top: 62px;
  left: 18px;
  z-index: 2147483006;
  width: 304px;
  box-sizing: border-box;
  display: grid;
  gap: 8px;
  padding: 14px;
  border: 1px solid #dbe3ef;
  border-radius: 22px;
  background: #fff;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
}
.utility-menu-panel header {
  display: grid;
  justify-items: center;
  gap: 10px;
  margin: -4px -4px 7px;
  padding: 16px 14px 18px;
  border-bottom: 1px solid #eef2f7;
  border-radius: 18px 18px 8px 8px;
  background: linear-gradient(180deg, #f8fafc 0%, #ffffff 78%);
  text-align: center;
}
.utility-menu-panel > button {
  width: 100%;
  height: 40px;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 10px;
  padding: 0 13px;
  border: 1px solid transparent;
  border-radius: 999px;
  background: transparent;
  color: #334155;
  font-size: 12px;
  font-weight: 900;
  transition: color 160ms ease, background-color 160ms ease, border-color 160ms ease, transform 160ms ease;
}
.utility-menu-panel > button:hover {
  border-color: #e2e8f0;
  background: #f1f5f9;
  color: #1d4ed8;
}
.utility-menu-panel > button svg {
  width: 18px;
  height: 18px;
  flex: 0 0 18px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.9;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.utility-menu-panel > .utility-logout {
  margin-top: 3px;
  border-color: transparent;
  background: #fff7f7;
  color: #dc2626;
}
.utility-version {
  display: grid;
  justify-items: center;
  gap: 2px;
  margin-top: 4px;
  padding: 10px 8px 2px;
  border-top: 1px dashed #e2e8f0;
  color: #64748b;
  text-align: center;
}
.utility-version span { font-size: 10px; font-weight: 800; }
.utility-version b { color: #1d4ed8; font-size: 15px; font-weight: 900; letter-spacing: .5px; }
.utility-version b small { color: #64748b; font-size: 10px; font-weight: 700; letter-spacing: 0; }
.dark .utility-version b small { color: #9aa0a6; }
.utility-update-dot {
  position: absolute;
  top: 7px;
  right: 7px;
  width: 10px;
  height: 10px;
  border: 2px solid #fff;
  border-radius: 50%;
  background: #dc2626;
  box-shadow: 0 0 8px rgba(220, 38, 38, .6);
}
.utility-version-update {
  margin-top: 6px;
  padding: 6px 12px;
  border: 1px solid #fecaca;
  border-radius: 999px;
  background: #fef2f2;
  color: #dc2626;
  font: inherit;
  font-size: 10px;
  font-weight: 900;
  cursor: pointer;
  animation: utilityVersionPulse 1.6s ease-in-out infinite;
}
.utility-version-update:hover { background: #fee2e2; }
.utility-version.is-outdated b { color: #dc2626; }
@keyframes utilityVersionPulse { 50% { box-shadow: 0 0 0 4px rgba(220, 38, 38, .14); } }
@media (prefers-reduced-motion: reduce) { .utility-version-update { animation: none; } }
.dark .utility-version { border-top-color: #2c3038; color: #9aa0a6; }
.dark .utility-version-update { border-color: #7f1d1d; background: #2a1414; color: #fca5a5; }
.dark .utility-version b { color: #8ab4f8; }
.utility-menu-panel > .utility-logout:hover {
  border-color: #fecaca;
  background: #fff1f2;
  color: #b91c1c;
}
.service-status-page {
  width: min(1180px, 100%);
  margin: 0 auto;
  display: grid;
  gap: 18px;
  color: #0f172a;
}
.service-page-hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  padding: 22px;
  border: 1px solid #dbeafe;
  border-radius: 20px;
  background:
    linear-gradient(135deg, rgba(239, 246, 255, .96), rgba(236, 253, 245, .94)),
    #fff;
  box-shadow: 0 18px 45px rgba(15, 23, 42, .08);
}
.service-page-hero small,
.service-question-card small {
  color: #2563eb;
  font-size: 11px;
  font-weight: 900;
}
.service-page-hero h1,
.service-question-card h2 {
  margin: 4px 0 0;
  color: #0f172a;
  font-size: 24px;
}
.service-page-hero p {
  margin: 8px 0 0;
  color: #64748b;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.9;
}
.service-page-hero button {
  flex: 0 0 auto;
  min-width: 92px;
  height: 40px;
  border: 1px solid #cbd5e1;
  border-radius: 12px;
  background: #fff;
  color: #334155;
  font-size: 12px;
  font-weight: 900;
  cursor: pointer;
}
.service-page-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) repeat(3, minmax(0, 1fr));
  gap: 12px;
  min-width: 0;
}

@media (max-width: 1100px) {
  .service-page-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .service-status-card-main {
    grid-column: 1 / -1;
  }
}
.service-status-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  padding: 18px;
  border: 1px solid #bfdbfe;
  border-radius: 18px;
  background: linear-gradient(135deg, #eff6ff, #ecfdf5);
}
.service-status-card-main {
  min-height: 142px;
  border-radius: 20px;
}
.service-status-card div {
  display: grid;
  gap: 5px;
}
.service-status-card span,
.service-metric-card span {
  color: #64748b;
  font-size: 11px;
  font-weight: 900;
}
.service-status-card strong {
  color: #1e293b;
  font-size: 20px;
}
.service-status-card small {
  width: max-content;
  padding: 4px 9px;
  border-radius: 999px;
  background: #dcfce7;
  color: #15803d;
  font-size: 10px;
  font-weight: 900;
}
.service-status-card b {
  flex: 0 0 auto;
  padding: 10px 12px;
  border-radius: 14px;
  background: #0f172a;
  color: #fff;
  font-size: 13px;
}
.service-metric-card,
.service-modules-card,
.service-question-card {
  display: grid;
  gap: 7px;
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  background: #f8fafc;
}
.service-metric-card {
  align-content: center;
  min-height: 142px;
}
.service-metric-card strong {
  color: #1e293b;
  font-size: 15px;
}
.service-page-card {
  padding: 18px;
  border-radius: 18px;
  background: #fff;
}
.service-card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}
.service-card-head strong {
  color: #1e293b;
}
.service-card-head span {
  color: #2563eb;
  font-size: 11px;
  font-weight: 900;
}
.service-module-list {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
}
.service-purchase-list {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
  gap: 10px;
  min-width: 0;
}
.service-purchase-list article {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 68px;
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #f8fafc;
}
.service-purchase-list article div {
  display: grid;
  gap: 4px;
  min-width: 0;
}
.service-purchase-list article strong {
  color: #0f172a;
  font-size: 13px;
  font-weight: 1000;
}
.service-purchase-list article small {
  color: #64748b;
  font-size: 11px;
  font-weight: 900;
}
.service-purchase-list article button {
  flex: 0 0 auto;
  height: 38px;
  padding: 0 12px;
  border: 0;
  border-radius: 11px;
  background: #16a34a;
  color: #fff;
  font-size: 12px;
  font-weight: 900;
  cursor: pointer;
}
.service-module-list span {
  padding: 7px 10px;
  border: 1px solid #dbeafe;
  border-radius: 999px;
  background: #fff;
  color: #1d4ed8;
  font-size: 11px;
  font-weight: 900;
}
.service-modules-card p {
  margin: 0;
  color: #64748b;
  font-size: 12px;
  font-weight: 800;
}
.service-catalog-retry {
  margin-inline-start: 8px;
  padding: 6px 12px;
  border: 1px solid #bfdbfe;
  border-radius: 10px;
  background: #eff6ff;
  color: #1d4ed8;
  font: inherit;
  cursor: pointer;
}
.service-question-card {
  padding: 20px;
  border-radius: 20px;
  background: #fff;
  box-shadow: 0 14px 34px rgba(15, 23, 42, .07);
}
.service-question-card textarea {
  width: 100%;
  resize: vertical;
  min-height: 132px;
  padding: 14px;
  border: 1px solid #cbd5e1;
  border-radius: 14px;
  outline: 0;
  background: #f8fafc;
  color: #0f172a;
  font: 800 13px/2 tahoma;
}
.service-question-card textarea:focus {
  border-color: #2563eb;
  box-shadow: 0 0 0 4px rgba(37, 99, 235, .12);
}
.service-question-card footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.service-question-card footer span {
  min-height: 22px;
  color: #15803d;
  font-size: 12px;
  font-weight: 900;
}
.service-question-card footer button {
  width: 118px;
  height: 42px;
  border: 0;
  border-radius: 12px;
  background: #2563eb;
  color: #fff;
  font-size: 13px;
  font-weight: 900;
  cursor: pointer;
}
.service-question-card footer button:disabled {
  background: #cbd5e1;
  cursor: not-allowed;
}
.dark .utility-menu-toggle,
.dark .utility-menu-panel {
  background: rgba(23, 32, 51, .98);
}
.dark .utility-menu-panel {
  border-color: #334155;
}
.dark .utility-menu-toggle {
  background: #1a1c22;
}
.dark .utility-menu-panel header {
  background: #1a1c22;
  border-color: #2c3038;
  color: #e8eaed;
}
.dark .utility-menu-panel header .auth-user-info strong { color: #f1f3f4; }
.dark .utility-menu-panel header .auth-user-info small { color: #9aa0a6; }
.dark .utility-menu-panel header .auth-user-info em {
  background: #2a2f3a;
  color: #e8eaed;
}
.dark .utility-menu-panel > button { background: #1e293b; color: #e2e8f0; }

/* منوی اصلی، زنگوله و دکمهٔ همبرگری روی یک خط: صفحهٔ داخلی دیگر فاصلهٔ بالای دوبرابر نمی‌گیرد،
   منو همیشه در همان ارتفاع می‌ماند و دو دکمه وسطِ ارتفاع منو (۵۸ پیکسل) قرار می‌گیرند. */
@media (min-width: 601px) {
  #app #app { padding-top: 0; }
  #app .menu:not(.menu-unpinned) { top: 20px; }
  .utility-menu-toggle { top: 26px; }
  #app .epn { top: 26px; }
  .subscription-status-alert { top: 26px; }
  /* جدول نوبت‌دهی حاشیهٔ صفحه ندارد و منو به لبهٔ بالا چسبیده است؛ دکمه‌ها هم هم‌تراز آن می‌شوند. */
  #app.booking-page-active:has(.time-page.table-view-active) { --menu-gutter: 78px; }
  #app.booking-page-active.has-portal-bell:has(.time-page.table-view-active) { --menu-gutter: 134px; }
  #app.booking-page-active.has-subscription-warning:has(.time-page.table-view-active) { --menu-gutter: 318px; }
  #app.booking-page-active.has-subscription-warning.has-portal-bell:has(.time-page.table-view-active) { --menu-gutter: 374px; }
  #app.booking-page-active:has(.time-page.table-view-active) :is(.utility-menu-toggle, .epn, .subscription-status-alert) { top: 7px; }
}
@media (min-width: 601px) and (max-width: 768px) {
  #app .menu:not(.menu-unpinned) { top: 14px; }
  .utility-menu-toggle { top: 20px; }
  #app .epn { top: 20px; }
  .subscription-status-alert { top: 20px; max-width: min(200px, calc(100vw - 150px)); }
  #app.has-subscription-warning { --menu-gutter: 268px; }
  #app.has-subscription-warning.has-portal-bell { --menu-gutter: 324px; }
}

/* حالت شب: دکمهٔ همبرگری و زنگوله هم‌رنگ منوی اصلی */
body.dark .utility-menu-toggle {
  background: #1a1c22;
  color: #e8eaed;
  box-shadow: 0 10px 28px rgba(0, 0, 0, .35);
}
body.dark .utility-menu-toggle:hover,
body.dark .utility-menu-toggle.active {
  background: #22252d;
  color: #7fb0ff;
}
body.dark .epn-bell {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 10px 28px rgba(0, 0, 0, .35) !important;
}
body.dark .epn-bell:hover {
  border-color: #3a3f4a !important;
  color: #7fb0ff !important;
}
body.dark .epn-bell b { border-color: #1a1c22 !important; }
.central-clinic-shortcut {
  position: fixed;
  z-index: 10000;
  left: 18px;
  bottom: 18px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 148px;
  height: 42px;
  padding: 0 16px;
  border-radius: 12px;
  background: #0f172a;
  color: #fff;
  box-shadow: 0 14px 34px rgba(15, 23, 42, .18);
  font-size: 13px;
  font-weight: 900;
  text-decoration: none;
}
.central-clinic-shortcut:hover {
  background: #2563eb;
}

@media (max-width: 600px) {
  .utility-menu-toggle { top: 21px; left: 14px; width: 42px; height: 42px; }
  .status-indicators { top: 9px; right: 12px; }
  .storage-status-alert { right: 12px; bottom: 12px; max-width: calc(100vw - 24px); }
  .utility-menu-panel { top: 60px; left: 12px; width: min(230px, calc(100vw - 24px)); }
  .subscription-status-alert {
    top: 21px;
    left: 64px;
    min-height: 42px;
    max-width: min(132px, calc(100vw - 120px));
    padding: 0 10px;
    border-radius: 13px;
    font-size: 10px;
  }
  #app.has-portal-bell .subscription-status-alert { left: 114px; }
  .subscription-status-alert__full { display: none; }
  .subscription-status-alert__short { display: inline; }
  #app { --menu-gutter: 46px; }
  #app.has-portal-bell { --menu-gutter: 96px; }
  #app.has-subscription-warning { --menu-gutter: 186px; }
  #app.has-subscription-warning.has-portal-bell { --menu-gutter: 236px; }
  .service-page-grid { grid-template-columns: 1fr; }
  .service-purchase-list { grid-template-columns: 1fr; }
  .service-page-hero,
  .service-question-card footer { align-items: stretch; flex-direction: column; }
  .service-status-card { align-items: stretch; flex-direction: column; }
  .service-question-card footer button { width: 100%; }
}

@keyframes auth-spin { to { transform: rotate(360deg); } }



/* NUCLEAR settings/roles/storage dark */
body.dark .settings-page,
#app.dark .settings-page {
  color: #e8eaed !important;
}
body.dark .settings-page .content-wrapper,
body.dark .settings-page .accordion,
body.dark .settings-page .accordion-body,
body.dark .settings-page .payment-settings-wrapper,
body.dark .settings-page .payment-option-card,
body.dark .settings-page .sms-settings-wrapper,
body.dark .settings-page .sms-provider-card,
body.dark .settings-page .sms-templates-section,
body.dark .settings-page .voip-settings-wrapper,
body.dark .settings-page .voip-card,
body.dark .settings-page .voip-incoming-card,
body.dark .settings-page .voip-user-row,
body.dark .settings-page .voip-incoming-row,
body.dark .settings-page .birthday-sms-card,
body.dark .settings-page .birthday-automation-card,
body.dark .settings-page .birthday-automation-head,
body.dark .settings-page .birthday-timing-options label,
body.dark .settings-page .birthday-days-before,
body.dark .settings-page .lead-alert-sms-card,
body.dark .settings-page .lead-alert-template-card,
body.dark .settings-page .select-all-leads,
body.dark .settings-page .roles-settings-wrapper,
body.dark .settings-page .satisfaction-settings-wrapper,
body.dark .settings-page .satisfaction-question-editor,
body.dark .settings-page .satisfaction-copy-editor,
body.dark .settings-page .satisfaction-preview,
body.dark .settings-page .satisfaction-preview-question,
body.dark .settings-page .satisfaction-option-editor,
body.dark .settings-page .satisfaction-option-editor-row,
body.dark .settings-page .satisfaction-integration-card,
body.dark .settings-page .satisfaction-integration-docs,
body.dark .settings-page .user-definition-card,
body.dark .settings-page .permission-box,
body.dark .settings-page .upload-box,
body.dark .settings-page .template-card,
body.dark .settings-page .level-settings-card,
body.dark .settings-page .level-period-modal,
body.dark .settings-page .wallet-service-rules,
body.dark .settings-page .wallet-enable-row,
body.dark .settings-page .wallet-settings-card,
body.dark .settings-page .clinic-location-picker,
body.dark .settings-page .required-fields-settings,
body.dark .settings-page .education-options-settings,
body.dark .settings-page .provider-choice-card,
body.dark .settings-page .compact-checks label,
body.dark .settings-page .compact-checks .profile-optional-fields,
body.dark .settings-page .compact-checks .profile-optional-fields-grid label,
body.dark .settings-page .schedule-day-row,
body.dark .settings-page .user-role-picker label,
body.dark .settings-page .gender-icon-picker,
body.dark .settings-page .gender-icon-picker button,
body.dark .settings-page .sms-clinic-info-note,
body.dark .settings-page .sms-template-parameter-list,
body.dark .settings-page .tab-btn,
#app.dark .settings-page .content-wrapper,
#app.dark .settings-page .accordion,
#app.dark .settings-page .payment-option-card,
#app.dark .settings-page .sms-provider-card,
#app.dark .settings-page .sms-templates-section,
#app.dark .settings-page .voip-card,
#app.dark .settings-page .voip-incoming-card,
#app.dark .settings-page .voip-user-row,
#app.dark .settings-page .voip-incoming-row,
#app.dark .settings-page .birthday-sms-card,
#app.dark .settings-page .birthday-automation-card,
#app.dark .settings-page .lead-alert-sms-card,
#app.dark .settings-page .lead-alert-template-card,
#app.dark .settings-page .satisfaction-settings-wrapper,
#app.dark .settings-page .satisfaction-question-editor,
#app.dark .settings-page .satisfaction-copy-editor,
#app.dark .settings-page .satisfaction-preview,
#app.dark .settings-page .satisfaction-preview-question,
#app.dark .settings-page .satisfaction-option-editor,
#app.dark .settings-page .satisfaction-option-editor-row,
#app.dark .settings-page .satisfaction-integration-card,
#app.dark .settings-page .satisfaction-integration-docs,
#app.dark .settings-page .user-definition-card,
#app.dark .settings-page .permission-box,
#app.dark .settings-page .upload-box,
#app.dark .settings-page .template-card,
#app.dark .settings-page .level-settings-card,
#app.dark .settings-page .wallet-service-rules,
#app.dark .settings-page .clinic-location-picker,
#app.dark .settings-page .tab-btn {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
body.dark .settings-page .content-wrapper,
#app.dark .settings-page .content-wrapper {
  background: #121316 !important;
}
body.dark .settings-page h2,
body.dark .settings-page h3,
body.dark .settings-page h4,
body.dark .settings-page .accordion-header,
body.dark .settings-page .question-editor-head strong,
body.dark .settings-page .satisfaction-preview-question strong,
body.dark .roles-page h1,
body.dark .roles-page .panel-title,
body.dark .roles-page .group-title,
body.dark .storage-dashboard h1,
body.dark .storage-dashboard h2,
body.dark .storage-dashboard h3,
#app.dark .settings-page h2,
#app.dark .settings-page h3,
#app.dark .settings-page h4,
#app.dark .settings-page .accordion-header,
#app.dark .roles-page h1,
#app.dark .storage-dashboard h1 {
  color: #f1f3f4 !important;
}
body.dark .settings-page p,
body.dark .settings-page small,
body.dark .settings-page .section-eyebrow,
body.dark .roles-page p,
body.dark .roles-page .section-help,
body.dark .storage-dashboard p,
body.dark .storage-dashboard small,
#app.dark .settings-page p,
#app.dark .settings-page small,
#app.dark .roles-page p,
#app.dark .storage-dashboard p {
  color: #9aa0a6 !important;
}
body.dark .settings-page input,
body.dark .settings-page textarea,
body.dark .settings-page select,
body.dark .roles-page .text-input,
body.dark .storage-dashboard input,
body.dark .storage-dashboard select,
#app.dark .settings-page input,
#app.dark .settings-page textarea,
#app.dark .settings-page select,
#app.dark .roles-page .text-input,
#app.dark .storage-dashboard input {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
  box-shadow: none !important;
}
body.dark .settings-page .tab-btn.active,
#app.dark .settings-page .tab-btn.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
body.dark .settings-page .satisfaction-option.excellent,
#app.dark .settings-page .satisfaction-option.excellent { background:#14352a !important; color:#86efac !important; }
body.dark .settings-page .satisfaction-option.good,
#app.dark .settings-page .satisfaction-option.good { background:#1a2e24 !important; color:#86efac !important; }
body.dark .settings-page .satisfaction-option.average,
#app.dark .settings-page .satisfaction-option.average { background:#22252d !important; color:#c5cad3 !important; }
body.dark .settings-page .satisfaction-option.bad,
#app.dark .settings-page .satisfaction-option.bad { background:#3a2426 !important; color:#f5a8a0 !important; }
body.dark .settings-page .satisfaction-option.weak,
#app.dark .settings-page .satisfaction-option.weak { background:#7f1d1d !important; color:#fff !important; }
body.dark .settings-page .lead-alert-sms-card,
#app.dark .settings-page .lead-alert-sms-card { background:linear-gradient(135deg,#1a2230,#1a1c22) !important; border-color:#2f4668 !important; }
body.dark .settings-page .birthday-sms-card,
#app.dark .settings-page .birthday-sms-card { background:linear-gradient(135deg,#2a2618,#1a1c22) !important; border-color:#6b5a2e !important; }
body.dark .settings-page .voip-off,
#app.dark .settings-page .voip-off { background:#3a3220 !important; color:#fbbf24 !important; }
body.dark .settings-page .question-actions button,
#app.dark .settings-page .question-actions button { background:#22252d !important; color:#c5cad3 !important; }
body.dark .settings-page .question-actions button:last-child,
body.dark .settings-page .question-editor-head button,
#app.dark .settings-page .question-actions button:last-child,
#app.dark .settings-page .question-editor-head button { background:#3a2426 !important; color:#f5a8a0 !important; }

/* Roles */
body.dark .roles-page,
#app.dark .roles-page { background:#121316 !important; color:#e8eaed !important; }
body.dark .roles-page.embedded,
#app.dark .roles-page.embedded { background:transparent !important; }
body.dark .roles-page .panel,
body.dark .roles-page .permission-group,
body.dark .roles-page .permission-choice,
body.dark .roles-page .role-list-item,
#app.dark .roles-page .panel,
#app.dark .roles-page .permission-group,
#app.dark .roles-page .permission-choice,
#app.dark .roles-page .role-list-item {
  background:#1a1c22 !important;
  border-color:#2c3038 !important;
  color:#e8eaed !important;
  box-shadow:none !important;
}
body.dark .roles-page .role-list-item.active,
#app.dark .roles-page .role-list-item.active {
  background:#2a3a52 !important;
  color:#93c5fd !important;
}
body.dark .roles-page .secondary-btn,
body.dark .roles-page .text-btn,
#app.dark .roles-page .secondary-btn,
#app.dark .roles-page .text-btn {
  background:#22252d !important;
  color:#93c5fd !important;
}
body.dark .roles-page .protected-badge,
#app.dark .roles-page .protected-badge {
  background:#3a3220 !important;
  color:#fbbf24 !important;
}

/* Storage */
body.dark .storage-dashboard .storage-card,
body.dark .storage-dashboard .storage-metrics article,
body.dark .storage-dashboard .package-grid > article,
body.dark .storage-dashboard .storage-overview:not(.full),
#app.dark .storage-dashboard .storage-card,
#app.dark .storage-dashboard .storage-metrics article,
#app.dark .storage-dashboard .package-grid > article,
#app.dark .storage-dashboard .storage-overview:not(.full) {
  background:#1a1c22 !important;
  border-color:#2c3038 !important;
  color:#e8eaed !important;
  box-shadow:none !important;
}
body.dark .storage-dashboard .storage-overview.warning,
#app.dark .storage-dashboard .storage-overview.warning {
  background:linear-gradient(120deg,#3a3220,#1a1c22) !important;
  border-color:#6b5a2e !important;
}
body.dark .storage-dashboard .storage-overview.critical,
#app.dark .storage-dashboard .storage-overview.critical {
  background:linear-gradient(120deg,#3a1d1d,#1a1c22) !important;
  border-color:#7f1d1d !important;
}



/* NUCLEAR service-popup booking dark */
body.dark .service-popup,
body.dark .timeline-service-panel,
#app.dark .service-popup,
#app.dark .timeline-service-panel {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 18px 48px rgba(0,0,0,.55) !important;
}
body.dark .service-popup input,
body.dark .service-popup select,
body.dark .service-popup textarea,
body.dark .service-select,
body.dark .timeline-service-panel input,
body.dark .timeline-service-panel select,
body.dark .multiselect__tags,
body.dark .multiselect__content-wrapper,
body.dark .service-tag-trigger,
body.dark .service-tag-menu,
#app.dark .service-popup input,
#app.dark .service-popup select,
#app.dark .service-popup textarea,
#app.dark .service-select,
#app.dark .timeline-service-panel input,
#app.dark .timeline-service-panel select,
#app.dark .multiselect__tags,
#app.dark .multiselect__content-wrapper {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
body.dark .service-main-row,
body.dark .service-prerequisite,
body.dark .timeline-service-details,
body.dark .timeline-addon-box,
#app.dark .service-main-row,
#app.dark .service-prerequisite,
#app.dark .timeline-service-details,
#app.dark .timeline-addon-box {
  background: #121417 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
body.dark .service-mini-btn.service-active,
#app.dark .service-mini-btn.service-active {
  background: linear-gradient(135deg,#14352a,#1a2e24) !important;
  border-color: #3d6b5f !important;
  color: #86efac !important;
}
body.dark .fixed-bottom-bar,
#app.dark .fixed-bottom-bar {
  background: rgba(26,28,34,.96) !important;
  border: 1px solid #2c3038 !important;
}
body.dark .month-pill,
#app.dark .month-pill { background:#22252d !important; color:#c5cad3 !important; }
body.dark .month-pill.active,
#app.dark .month-pill.active { background:#2a3a52 !important; color:#93c5fd !important; }
body.dark .day-separator-row.today-day td,
#app.dark .day-separator-row.today-day td { background: linear-gradient(135deg,#1e3a5f,#16324f) !important; }
body.dark .day-separator-row.holiday-day td,
#app.dark .day-separator-row.holiday-day td { background: linear-gradient(135deg,#3a1d28,#2a141c) !important; }
body.dark .main-schedule-table td.st-given,
body.dark .main-schedule-table td.st-given select,
body.dark .st-given,
body.dark select.st-given,
#app.dark .main-schedule-table td.st-given,
#app.dark .main-schedule-table td.st-given select,
#app.dark .st-given,
#app.dark select.st-given { background-color:transparent !important; color:#bfdbfe !important; }
body.dark .main-schedule-table td.st-arrived,
body.dark .main-schedule-table td.st-arrived select,
body.dark .st-arrived,
body.dark select.st-arrived,
#app.dark .main-schedule-table td.st-arrived,
#app.dark .main-schedule-table td.st-arrived select,
#app.dark .st-arrived,
#app.dark select.st-arrived { background-color:transparent !important; color:#86efac !important; }
body.dark .main-schedule-table td.dn-yes,
body.dark .main-schedule-table td.dn-yes select,
body.dark .dn-yes,
body.dark select.dn-yes,
#app.dark .main-schedule-table td.dn-yes,
#app.dark .main-schedule-table td.dn-yes select,
#app.dark .dn-yes,
#app.dark select.dn-yes { background-color:transparent !important; color:#bbf7d0 !important; }
body.dark .main-schedule-table td.dn-no,
body.dark .main-schedule-table td.dn-no select,
body.dark .dn-no,
body.dark select.dn-no,
#app.dark .main-schedule-table td.dn-no,
#app.dark .main-schedule-table td.dn-no select,
#app.dark .dn-no,
#app.dark select.dn-no { background-color:transparent !important; color:#fecaca !important; }
body.dark .main-schedule-table td.dn-rep,
body.dark .main-schedule-table td.dn-rep select,
body.dark .dn-rep,
body.dark select.dn-rep,
#app.dark .main-schedule-table td.dn-rep,
#app.dark .main-schedule-table td.dn-rep select,
#app.dark .dn-rep,
#app.dark select.dn-rep { background-color:transparent !important; color:#e9d5ff !important; }
body.dark .main-schedule-table td.dn-trans,
body.dark .main-schedule-table td.dn-trans select,
body.dark .dn-trans,
body.dark select.dn-trans,
#app.dark .main-schedule-table td.dn-trans,
#app.dark .main-schedule-table td.dn-trans select,
#app.dark .dn-trans,
#app.dark select.dn-trans { background-color:transparent !important; color:#bfdbfe !important; }
body.dark .main-schedule-table td.dn-cons,
body.dark .main-schedule-table td.dn-cons select,
body.dark .dn-cons,
body.dark select.dn-cons,
#app.dark .main-schedule-table td.dn-cons,
#app.dark .main-schedule-table td.dn-cons select,
#app.dark .dn-cons,
#app.dark select.dn-cons { background-color:transparent !important; color:#e2e8f0 !important; }
body.dark .sms-sent,
body.dark select.sms-sent,
body.dark td.sms-sent,
body.dark td.sms-sent select,
#app.dark .sms-sent,
#app.dark select.sms-sent,
#app.dark td.sms-sent,
#app.dark td.sms-sent select { background-color:transparent !important; color:#86efac !important; }
body.dark .sms-wait,
body.dark select.sms-wait,
body.dark td.sms-wait,
body.dark td.sms-wait select,
#app.dark .sms-wait,
#app.dark select.sms-wait,
#app.dark td.sms-wait,
#app.dark td.sms-wait select { background-color:transparent !important; color:#fecaca !important; }
body.dark .add-service-line-btn,
#app.dark .add-service-line-btn {
  background:#2a3a52 !important;
  color:#93c5fd !important;
  border:1px solid #4f8cff !important;
}



/* NUCLEAR timeline-service-sections */
body.dark .timeline-service-sections,
#app.dark .timeline-service-sections {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
body.dark .timeline-service-sections-head strong,
#app.dark .timeline-service-sections-head strong { color: #93c5fd !important; }
body.dark .timeline-service-sections-head small,
#app.dark .timeline-service-sections-head small { color: #9aa0a6 !important; }
body.dark .timeline-modal-date,
#app.dark .timeline-modal-date {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
body.dark .timeline-modal input,
body.dark .timeline-modal select,
body.dark .timeline-modal textarea,
body.dark input.timeline-modal-input,
#app.dark .timeline-modal input,
#app.dark .timeline-modal select,
#app.dark .timeline-modal textarea,
#app.dark input.timeline-modal-input {
  background: #121417 !important;
  border: 1px solid #3a3f4a !important;
  color: #f1f3f4 !important;
}
body.dark .timeline-patient-results,
body.dark .timeline-patient-result,
#app.dark .timeline-patient-results,
#app.dark .timeline-patient-result {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}


/* Dark fix: timeline title + sms keys */
body.dark .timeline-modal-header .timeline-modal-date,
#app.dark .timeline-modal-header .timeline-modal-date {
  background: #22252d !important;
  border: 1px solid #3a3f4a !important;
  color: #e8eaed !important;
}
body.dark .timeline-modal-header h3,
#app.dark .timeline-modal-header h3 { color: #f1f3f4 !important; }
body.dark .timeline-modal .timeline-sms-options > label,
body.dark .timeline-modal .timeline-sms-options > label b,
body.dark .timeline-modal .timeline-sms-options > label span,
#app.dark .timeline-modal .timeline-sms-options > label,
#app.dark .timeline-modal .timeline-sms-options > label b,
#app.dark .timeline-modal .timeline-sms-options > label span {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
body.dark .timeline-modal .timeline-sms-options > label.active,
body.dark .timeline-modal .timeline-sms-options > label.active b,
#app.dark .timeline-modal .timeline-sms-options > label.active,
#app.dark .timeline-modal .timeline-sms-options > label.active b {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #dbeafe !important;
}
body.dark .top-actions .icon-sms-btn,
body.dark .timeline-actions .icon-sms-btn,
#app.dark .top-actions .icon-sms-btn,
#app.dark .timeline-actions .icon-sms-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .service-status-page,
html #app.dark .service-status-page { color: #e8eaed !important; }
html body.dark .service-page-hero,
html body.dark .service-status-card,
html body.dark .service-metric-card,
html body.dark .service-modules-card,
html body.dark .service-page-card,
html body.dark .service-question-card,
html body.dark .service-purchase-list article,
html #app.dark .service-page-hero,
html #app.dark .service-status-card,
html #app.dark .service-metric-card,
html #app.dark .service-modules-card,
html #app.dark .service-page-card,
html #app.dark .service-question-card,
html #app.dark .service-purchase-list article {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .service-page-hero h1,
html body.dark .service-question-card h2,
html body.dark .service-status-card strong,
html body.dark .service-metric-card strong,
html body.dark .service-card-head strong,
html body.dark .service-purchase-list article strong,
html #app.dark .service-page-hero h1,
html #app.dark .service-question-card h2,
html #app.dark .service-status-card strong,
html #app.dark .service-metric-card strong,
html #app.dark .service-card-head strong,
html #app.dark .service-purchase-list article strong { color: #f1f3f4 !important; }
html body.dark .service-page-hero p,
html body.dark .service-page-hero small,
html body.dark .service-status-card span,
html body.dark .service-metric-card span,
html body.dark .service-purchase-list article small,
html body.dark .service-modules-card p,
html body.dark .service-question-card small,
html #app.dark .service-page-hero p,
html #app.dark .service-page-hero small,
html #app.dark .service-status-card span,
html #app.dark .service-metric-card span,
html #app.dark .service-purchase-list article small,
html #app.dark .service-modules-card p,
html #app.dark .service-question-card small { color: #9aa0a6 !important; }
html body.dark .service-page-hero button,
html body.dark .service-module-list span,
html #app.dark .service-page-hero button,
html #app.dark .service-module-list span {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .service-status-card small,
html #app.dark .service-status-card small { background: #14352a !important; color: #86efac !important; }
html body.dark .service-question-card textarea,
html #app.dark .service-question-card textarea {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .service-question-card footer button,
html #app.dark .service-question-card footer button { background: #4f8cff !important; color: #fff !important; }
html body.dark .service-purchase-list article button,
html #app.dark .service-purchase-list article button { background: #16a34a !important; color: #fff !important; }
html body.dark .service-question-card footer span,
html #app.dark .service-question-card footer span { color: #86efac !important; }
html body.dark .service-status-card b,
html #app.dark .service-status-card b { background: #2a2f3a !important; color: #f1f3f4 !important; }
html body.dark .service-card-head span,
html body.dark .service-page-hero small,
html body.dark .service-question-card small,
html #app.dark .service-card-head span,
html #app.dark .service-page-hero small,
html #app.dark .service-question-card small { color: #93c5fd !important; }
html body.dark .service-question-card footer button:disabled,
html #app.dark .service-question-card footer button:disabled { background: #2a2f3a !important; color: #9aa0a6 !important; }
html body.dark .profile-page,
html #app.dark .profile-page { background: transparent !important; color: #e8eaed !important; }
html body.dark .profile-editor-modal,
html #app.dark .profile-editor-modal {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .profile-editor-modal h2,
html body.dark .profile-editor-body strong,
html #app.dark .profile-editor-modal h2,
html #app.dark .profile-editor-body strong { color: #f1f3f4 !important; }
html body.dark .profile-editor-modal header small,
html #app.dark .profile-editor-modal header small { color: #93c5fd !important; }
html body.dark .profile-editor-body,
html #app.dark .profile-editor-body { background: #22252d !important; border-color: #3a3f4a !important; }
html body.dark .profile-editor-body small,
html #app.dark .profile-editor-body small { color: #9aa0a6 !important; }
html body.dark .profile-editor-fields label,
html #app.dark .profile-editor-fields label { color: #e8eaed !important; }
html body.dark .profile-editor-fields input,
html #app.dark .profile-editor-fields input {
  background: #121417 !important;
  border: 1px solid #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
  box-shadow: none !important;
}
html body.dark .profile-editor-fields input::placeholder,
html #app.dark .profile-editor-fields input::placeholder {
  color: #9aa0a6 !important;
  -webkit-text-fill-color: #9aa0a6 !important;
  opacity: 1 !important;
}
html body.dark .profile-gender-picker,
html #app.dark .profile-gender-picker { background: #121417 !important; border-color: #3a3f4a !important; }
html body.dark .profile-gender-picker button,
html #app.dark .profile-gender-picker button { background: #22252d !important; color: #c5cad3 !important; box-shadow: none !important; }
html body.dark .profile-gender-picker button.active,
html #app.dark .profile-gender-picker button.active { background: #4f8cff !important; color: #fff !important; }
html body.dark .profile-remove-btn,
html #app.dark .profile-remove-btn { background: #3a2426 !important; border-color: #7f1d1d !important; color: #fca5a5 !important; }
html body.dark .profile-editor-modal header button,
html #app.dark .profile-editor-modal header button { background: #2a2f3a !important; color: #e8eaed !important; }
</style>
